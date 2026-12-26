<?php

use App\Models\Booking;
use App\Models\Movie;
use App\Models\PointTransaction;
use App\Models\Promo;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;
use App\Services\BookingPaymentService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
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
    $this->buyer = memberWithPoints(30);
});

afterEach(fn () => MT_Tests::reset());

function memberWithPoints(int $points): User
{
    $user = User::factory()->create();
    $user->forceFill(['point_balance' => $points])->save();
    PointTransaction::create(['user_id' => $user->id, 'type' => 'earned', 'amount' => $points, 'balance' => $points, 'expired_at' => now()->addMonth()]);

    return $user;
}

function order(string $seat, array $data = [], ?User $user = null, string $route = 'booking.checkout'): TestResponse
{
    return test()->actingAs(($user ?? test()->buyer)->fresh())
        ->postJson(route($route, test()->showtime), $data + ['seats' => [$seat]]);
}

function orderWithPoints(string $seat, ?User $user = null): Booking
{
    order($seat, ['use_points' => true], $user)->assertOk();

    return Booking::latest('id')->firstOrFail();
}

function limitedPromo(array $values = []): Promo
{
    return Promo::create($values + [
        'name' => 'Promo Terbatas', 'discount_type' => 'fixed', 'discount_value' => 10000, 'quota' => 1,
        'start_date' => now()->subDay(), 'end_date' => now()->addDay(),
    ]);
}

function settle(Booking $booking): void
{
    app(BookingPaymentService::class)->applyStatus($booking, (object) [
        'order_id' => $booking->booking_code, 'transaction_status' => 'settlement', 'gross_amount' => $booking->total_amount,
    ]);
}

// ---------- S-15: poin ----------

test('poin yang dipakai pesanan belum dibayar tidak bisa dipakai lagi', function () {
    $first = orderWithPoints('A1');
    $second = orderWithPoints('A2');

    expect([$first->points_used, $first->total_amount])->toBe([30, 20000])
        ->and([$second->points_used, $second->total_amount])->toBe([0, 50000]);

    settle($first);
    settle($second);

    // Pesanan kedua dibayar penuh, jadi memberi 1 poin baru
    expect($this->buyer->fresh()->point_balance)->toBe(1)
        ->and(PointTransaction::where('type', 'redeemed')->sum('amount'))->toEqual(30);
});

test('sisa poin yang tidak tertahan tetap bisa dipakai', function () {
    $member = memberWithPoints(70);

    expect(orderWithPoints('A1', $member)->points_used)->toBe(50)
        ->and(orderWithPoints('A2', $member)->points_used)->toBe(20);
});

test('pratinjau memberi tahu poin yang sedang tertahan', function () {
    orderWithPoints('A1');

    order('A2', ['use_points' => true], route: 'booking.calculate')->assertOk()
        ->assertJson(['points_used' => 0, 'points_discount' => 0, 'points_held' => 30, 'total_amount' => 50000]);
});

test('poin kembali bisa dipakai setelah pesanannya gagal atau kedaluwarsa', function (Closure $release) {
    $release(orderWithPoints('A1'));

    expect(orderWithPoints('A2')->points_used)->toBe(30);
})->with([
    'gagal' => [fn (Booking $booking) => $booking->update(['status' => 'failed'])],
    'kedaluwarsa' => [fn () => test()->travel(20)->minutes()],
]);

test('poin yang tertahan milik satu akun saja', function () {
    orderWithPoints('A1');

    expect(orderWithPoints('A2', memberWithPoints(30))->points_used)->toBe(30);
});

test('saldo poin tidak pernah minus walaupun pembayaran datang setelah poinnya terpakai', function () {
    Log::spy();
    $late = orderWithPoints('A1');
    $this->travel(20)->minutes();
    settle(orderWithPoints('A2'));

    settle($late);

    expect($late->fresh()->status)->toBe('paid')
        ->and($this->buyer->fresh()->point_balance)->toBe(0)
        ->and(PointTransaction::where('type', 'redeemed')->sum('amount'))->toEqual(30);
    Log::shouldHaveReceived('warning')->once();
});

test('pesanan yang lunas dengan poin langsung selesai dan memotong saldo sekali', function () {
    $member = memberWithPoints(60);

    order('A1', ['use_points' => true], $member)->assertOk()->assertJson(['redirect' => route('history.index')]);

    expect(Booking::sole()->status)->toBe('paid')
        ->and($member->fresh()->point_balance)->toBe(10)
        ->and(MT_Tests::$lastHttpRequest)->toBeNull();
});

test('jadwal, akun, dan promo dikunci sebelum saldo dan kuota dibaca', function () {
    limitedPromo();
    DB::enableQueryLog();

    orderWithPoints('A1');

    // SQLite membuang "for update", jadi yang diperiksa urutan tabelnya
    $tables = collect(DB::getQueryLog())->pluck('query')
        ->skipUntil(fn (string $sql) => str_starts_with($sql, 'select * from "showtimes" where "showtimes"."id"') && str_ends_with($sql, 'limit 1'))
        ->map(fn (string $sql) => preg_match('/^select .*? from "(\w+)"/', $sql, $match) ? $match[1] : null)
        ->filter()->values();

    expect($tables->implode(','))->toContain('showtimes,users,promos,tickets');
});

// ---------- S-15: kuota promo ----------

test('kuota promo yang dipakai pesanan belum dibayar tidak bisa dipakai pembeli lain', function () {
    $promo = limitedPromo();
    order('A1')->assertOk();
    order('A2', user: memberWithPoints(0))->assertOk();

    [$first, $second] = Booking::orderBy('id')->get();
    expect([$first->promo_id, $first->total_amount])->toBe([$promo->id, 40000])
        ->and([$second->promo_id, $second->total_amount])->toBe([null, 50000]);

    settle($first);
    expect($promo->fresh()->quota)->toBe(0);
});

test('kuota promo kembali setelah pesanannya kedaluwarsa', function () {
    $promo = limitedPromo();
    order('A1')->assertOk();
    $this->travel(20)->minutes();

    order('A2')->assertOk();

    expect(Booking::latest('id')->first()->promo_id)->toBe($promo->id);
});

test('kode promo yang kuotanya tertahan ditolak dan tidak ditawarkan', function () {
    limitedPromo(['code' => 'SATU']);
    order('A1', ['promo_code' => 'SATU'])->assertOk();
    $offered = fn (int $count) => $this->get(route('booking.snacks', ['showtime' => $this->showtime, 'seats' => ['A2']]))
        ->assertInertia(fn (Assert $page) => $page->has('activePromos', $count));

    $offered(0);
    foreach (['booking.calculate', 'booking.checkout'] as $route) {
        order('A2', ['promo_code' => 'SATU'], route: $route)->assertUnprocessable()
            ->assertJsonPath('message', 'Kuota promo SATU sedang habis. Coba lagi beberapa saat lagi.');
    }
    expect(Booking::count())->toBe(1);

    // Pesanan yang ditinggalkan dilepas saat halaman ini dibuka lagi
    $this->travel(20)->minutes();
    $offered(1);
});

// ---------- S-16 dan B-22 ----------

test('potongan melebihi harga tidak membuat poin menjadi minus', function () {
    limitedPromo(['discount_value' => 90000, 'quota' => null]);

    order('A1', ['use_points' => true])->assertOk()->assertJsonStructure(['redirect']);

    $booking = Booking::sole();
    expect([$booking->points_used, $booking->total_amount, (int) $booking->discount_amount])->toBe([0, 0, 50000])
        ->and($this->buyer->fresh()->point_balance)->toBe(30);
});

test('tagihan Midtrans selalu rupiah bulat dan sama dengan booking', function () {
    $this->showtime->update(['price' => 33333]);
    limitedPromo(['discount_type' => 'percentage', 'discount_value' => 10]);

    order('A1')->assertOk();

    expect(Booking::sole()->total_amount)->toBe(30000)
        ->and((int) Booking::sole()->discount_amount)->toBe(3333)
        ->and(MT_Tests::$lastHttpRequest['data_hash']['transaction_details']['gross_amount'])->toBe(30000);
});
