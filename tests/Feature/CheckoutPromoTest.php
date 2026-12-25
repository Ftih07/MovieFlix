<?php

use App\Models\Booking;
use App\Models\Movie;
use App\Models\Promo;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Midtrans\MT_Tests;

require_once __DIR__.'/../Support/MT_Tests.php';

beforeEach(function () {
    MT_Tests::fakeSnapToken();
    $this->actingAs($this->user = User::factory()->create());
    [$this->quiet, $this->busy] = [checkoutShow('12:00:00'), checkoutShow('19:00:00')];
});

afterEach(fn () => MT_Tests::reset());

function checkoutShow(string $startTime): Showtime
{
    return Showtime::create([
        'movie_id' => Movie::firstOrCreate(['slug' => 'film-uji'], ['title' => 'Film Uji', 'duration' => 90])->id,
        'studio_id' => Studio::firstOrCreate(['name' => 'Studio Uji'], ['capacity' => 20])->id,
        'show_date' => now()->addDays(2)->toDateString(),
        'start_time' => $startTime,
        'end_time' => '23:00:00',
        'price' => 50000,
    ]);
}

/** Promo 30% yang hanya berlaku di jadwal sepi. */
function quietPromo(?string $code = null): Promo
{
    $promo = Promo::create([
        'code' => $code,
        'name' => 'Promo Sepi',
        'discount_type' => 'percentage',
        'discount_value' => 30,
        'start_date' => now()->subDay(),
        'end_date' => now()->addDays(2),
        'targets_showtimes' => true,
    ]);
    $promo->showtimes()->attach(test()->quiet->id);

    return $promo;
}

function preview(Showtime $showtime, array $data = []): TestResponse
{
    return test()->postJson(route('booking.calculate', $showtime), $data + ['seats' => ['A1', 'A2']]);
}

function pay(Showtime $showtime, array $data = []): TestResponse
{
    return test()->postJson(route('booking.checkout', $showtime), $data + ['seats' => ['A1', 'A2']]);
}

test('pratinjau, booking, dan tagihan Midtrans memakai promo khusus di jadwal targetnya', function () {
    $promo = quietPromo();

    preview($this->quiet)->assertOk()->assertJson(['promo_id' => $promo->id, 'discount_amount' => 30000, 'total_amount' => 70000]);
    pay($this->quiet)->assertOk();

    $booking = Booking::sole();
    expect($booking->promo_id)->toBe($promo->id)
        ->and((int) $booking->discount_amount)->toBe(30000)
        ->and($booking->total_amount)->toBe(70000)
        ->and(MT_Tests::$lastHttpRequest['data_hash']['transaction_details']['gross_amount'])->toEqual(70000);
});

test('jadwal lain tetap membayar harga penuh', function () {
    quietPromo();

    preview($this->busy)->assertOk()->assertJson(['promo_id' => null, 'total_amount' => 100000]);
    pay($this->busy)->assertOk();

    expect(Booking::sole()->promo_id)->toBeNull()->and(Booking::sole()->total_amount)->toBe(100000);
});

test('kode promo khusus hanya diterima di jadwal targetnya', function () {
    $promo = quietPromo('SEPI');

    preview($this->busy, ['promo_code' => 'SEPI'])->assertUnprocessable();
    pay($this->busy, ['promo_code' => 'SEPI'])->assertUnprocessable();
    expect(Booking::count())->toBe(0);

    preview($this->quiet, ['promo_code' => 'SEPI'])->assertOk()->assertJson(['promo_id' => $promo->id]);
    pay($this->quiet, ['promo_code' => 'SEPI'])->assertOk();
    expect(Booking::sole()->promo_id)->toBe($promo->id);
});

test('jadwal dari alamat halaman yang dipakai, bukan kiriman browser', function () {
    quietPromo();

    pay($this->busy, ['showtime_id' => $this->quiet->id, 'promo_id' => 1])->assertOk();

    expect(Booking::sole()->promo_id)->toBeNull();
});

test('pilihan kode promo hanya memuat yang berlaku di jadwal ini', function () {
    quietPromo('SEPI');
    Promo::create([
        'code' => 'UMUM', 'name' => 'Promo Umum', 'discount_type' => 'fixed', 'discount_value' => 10000,
        'start_date' => now()->subDay(), 'end_date' => now()->addDay(),
    ]);
    $page = fn (Showtime $showtime) => $this->get(route('booking.snacks', ['showtime' => $showtime, 'seats' => ['A1']]))->assertOk();

    $page($this->quiet)->assertInertia(fn (Assert $page) => $page->has('activePromos', 2));
    // Harus tetap daftar di JSON, bukan objek dengan kunci angka
    $page($this->busy)->assertInertia(fn (Assert $page) => $page->has('activePromos', 1)->where('activePromos.0.code', 'UMUM'));
});

test('kuota promo khusus berkurang setelah lunas', function () {
    $promo = quietPromo();
    $promo->update(['quota' => 1]);
    pay($this->quiet)->assertOk();

    Booking::sole()->update(['status' => 'paid']);

    expect($promo->fresh()->quota)->toBe(0);
    preview($this->quiet, ['seats' => ['A3']])->assertOk()->assertJson(['promo_id' => null]);
});
