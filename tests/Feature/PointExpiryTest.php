<?php

use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\Booking;
use App\Models\Movie;
use App\Models\PointTransaction;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;
use App\Services\BookingPaymentService;
use App\Services\PromoService;
use Inertia\Testing\AssertableInertia as Assert;
use Livewire\Livewire;
use Midtrans\MT_Tests;

require_once __DIR__.'/../Support/MT_Tests.php';

beforeEach(function () {
    MT_Tests::fakeSnapToken();
    $this->travelTo(now()->setDate(2026, 12, 25)->setTime(12, 0));
    $this->showtime = Showtime::create([
        'movie_id' => Movie::create(['title' => 'Film Uji', 'slug' => 'film-uji', 'duration' => 90])->id,
        'studio_id' => Studio::create(['name' => 'Studio Uji', 'capacity' => 40])->id,
        'show_date' => '2026-12-26', 'start_time' => '12:00:00', 'end_time' => '14:00:00', 'price' => 50000,
    ]);
    $this->buyer = User::factory()->create();
});

afterEach(fn () => MT_Tests::reset());

function givePoints(int $points, string $expiredAt, ?User $user = null): PointTransaction
{
    $user ??= test()->buyer;
    $user->increment('point_balance', $points);

    return PointTransaction::create(['user_id' => $user->id, 'type' => 'earned', 'amount' => $points, 'balance' => $points, 'expired_at' => $expiredAt]);
}

function payWithPoints(): Booking
{
    test()->actingAs(test()->buyer->fresh())
        ->postJson(route('booking.checkout', test()->showtime), ['seats' => ['A1'], 'use_points' => true])->assertOk();

    return Booking::latest('id')->firstOrFail();
}

/** Saldo harus selalu sama dengan jumlah sisa di riwayatnya. */
function expectBalance(int $points): void
{
    expect(test()->buyer->fresh()->point_balance)->toBe($points)
        ->and((int) test()->buyer->pointTransactions()->where('type', 'earned')->sum('balance'))->toBe($points);
}

test('halaman poin tidak menghitung poin yang kedaluwarsa', function () {
    givePoints(10, '2026-12-25 11:59:00');
    givePoints(5, '2026-12-25 12:01:00');

    $this->actingAs($this->buyer->fresh())->get('/settings/points')
        ->assertInertia(fn (Assert $page) => $page->component('settings/points', false)
            ->where('point_balance', 5)->where('auth.user.point_balance', 5)
            ->where('transactions.0.type', 'expired')->where('transactions.0.amount', 10)->has('transactions', 3));
    expectBalance(5);
});

test('poin yang sama hanya hangus sekali', function () {
    givePoints(10, '2026-12-25 11:00:00');

    $this->actingAs($this->buyer->fresh())->get('/settings/points');
    $this->get('/settings/points');

    expectBalance(0);
    expect(PointTransaction::where('type', 'expired')->count())->toBe(1);
});

test('halaman snack menampilkan saldo tanpa poin yang kedaluwarsa', function () {
    givePoints(10, '2026-12-25 11:00:00');

    $this->actingAs($this->buyer->fresh())->get(route('booking.snacks', ['showtime' => $this->showtime, 'seats' => 'A1']))
        ->assertInertia(fn (Assert $page) => $page->component('Booking/SnackSelection', false)->where('auth.user.point_balance', 0));
});

test('poin yang kedaluwarsa tidak bisa dipakai membayar', function () {
    givePoints(40, '2026-12-25 11:00:00');
    givePoints(3, '2027-01-25 12:00:00');

    $booking = payWithPoints();

    expect($booking->points_used)->toBe(3)->and((int) $booking->total_amount)->toBe(47000);
    expectBalance(3);
});

test('poin yang sudah ditahan pesanan tidak hangus sebelum dibayar', function () {
    givePoints(20, '2026-12-25 12:10:00');
    $booking = payWithPoints();
    givePoints(10, '2026-12-25 12:11:00');
    $this->travelTo('2026-12-25 12:14:00');

    $this->get('/settings/points');
    expectBalance(20);

    app(BookingPaymentService::class)->markPaid($booking);
    expect($booking->fresh()->status)->toBe('paid')
        ->and((int) PointTransaction::where('type', 'redeemed')->sum('amount'))->toBe(20)
        ->and((int) PointTransaction::where('type', 'expired')->sum('amount'))->toBe(10);
    expectBalance(0);
});

test('poin yang ditahan ikut hangus bila pesanannya tidak dibayar', function () {
    givePoints(20, '2026-12-25 12:10:00');
    payWithPoints();
    $this->travelTo('2026-12-25 12:30:00');
    app(BookingPaymentService::class)->expireStale();

    $this->get('/settings/points');

    expectBalance(0);
});

test('saldo lama tanpa riwayat tidak menjadi minus', function () {
    givePoints(10, '2026-12-25 11:00:00');
    $this->buyer->forceFill(['point_balance' => 4])->save();

    app(PromoService::class)->expirePoints($this->buyer);

    expect($this->buyer->point_balance)->toBe(0)->and($this->buyer->fresh()->point_balance)->toBe(0)->and($this->buyer->isDirty())->toBeFalse();
});

test('daftar pengguna di panel menghanguskan poin semua akun', function () {
    $other = User::factory()->create();
    givePoints(10, '2026-12-25 11:00:00');
    givePoints(7, '2026-12-25 11:00:00', $other);
    givePoints(2, '2027-01-25 11:00:00', $other);

    Livewire::actingAs(User::factory()->create(['role' => 'admin']))->test(ListUsers::class);

    expect($this->buyer->fresh()->point_balance)->toBe(0)->and($other->fresh()->point_balance)->toBe(2);
});
