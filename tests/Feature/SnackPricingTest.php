<?php

use App\Models\Booking;
use App\Models\BookingProduct;
use App\Models\Movie;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;
use Midtrans\MT_Tests;

require_once __DIR__.'/../Support/MT_Tests.php';

beforeEach(function () {
    MT_Tests::fakeSnapToken();

    $movie = Movie::create(['title' => 'Film Uji', 'slug' => 'film-uji', 'duration' => 90]);
    $studio = Studio::create(['name' => 'Studio Uji', 'capacity' => 20]);
    $this->showtime = Showtime::create([
        'movie_id' => $movie->id,
        'studio_id' => $studio->id,
        'show_date' => now()->addDay()->toDateString(),
        'start_time' => '12:00:00',
        'end_time' => '14:00:00',
        'price' => 40000,
    ]);
    $category = ProductCategory::create(['name' => 'Camilan']);
    $this->product = Product::create(['product_category_id' => $category->id, 'name' => 'Popcorn Uji', 'price' => 30000]);
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

afterEach(fn () => MT_Tests::reset());

function paidBooking(User $user, Showtime $showtime): Booking
{
    return Booking::create([
        'user_id' => $user->id,
        'showtime_id' => $showtime->id,
        'booking_code' => 'MVX-UJI-1',
        'subtotal_amount' => 40000,
        'total_amount' => 40000,
        'status' => 'paid',
    ]);
}

dataset('harga kiriman browser', [
    'negatif' => [-40000],
    'nol' => [0],
    'terlalu murah' => [1],
    'tidak dikirim' => [null],
]);

dataset('snack tidak sah', [
    'jumlah nol' => [fn () => [['id' => $this->product->id, 'quantity' => 0]]],
    'jumlah negatif' => [fn () => [['id' => $this->product->id, 'quantity' => -2]]],
    'jumlah pecahan' => [fn () => [['id' => $this->product->id, 'quantity' => 1.5]]],
    'jumlah bukan angka' => [fn () => [['id' => $this->product->id, 'quantity' => 'banyak']]],
    'jumlah di atas batas' => [fn () => [['id' => $this->product->id, 'quantity' => 21]]],
    'tanpa jumlah' => [fn () => [['id' => $this->product->id]]],
    'produk tidak ada' => [fn () => [['id' => 999999, 'quantity' => 1]]],
    'tanpa id' => [fn () => [['quantity' => 1]]],
    'produk ganda' => [fn () => [['id' => $this->product->id, 'quantity' => 20], ['id' => $this->product->id, 'quantity' => 20]]],
    'bukan daftar objek' => [fn () => ['popcorn']],
]);

test('checkout memakai harga snack dari basis data', function (?int $price) {
    $this->postJson(route('booking.checkout', $this->showtime), [
        'seats' => ['A1'],
        'snacks' => [['id' => $this->product->id, 'quantity' => 2, 'price' => $price]],
    ])->assertOk()->assertJson(['snap_token' => 'token-uji']);

    $booking = Booking::sole();
    expect($booking->status)->toBe('pending')
        ->and((int) $booking->total_amount)->toBe(100000)
        ->and((int) BookingProduct::sole()->price)->toBe(30000)
        ->and(MT_Tests::$lastHttpRequest['data_hash']['transaction_details']['gross_amount'])->toEqual(100000);
})->with('harga kiriman browser');

test('pratinjau harga memakai harga snack dari basis data', function (?int $price) {
    $this->postJson(route('booking.calculate', $this->showtime), [
        'seats' => ['A1'],
        'snacks' => [['id' => $this->product->id, 'quantity' => 2, 'price' => $price]],
    ])->assertOk()->assertJson(['subtotal' => 100000, 'total_amount' => 100000]);
})->with('harga kiriman browser');

test('snack yang tidak sah ditolak tanpa membuat booking', function (array $snacks) {
    foreach (['booking.checkout', 'booking.calculate'] as $name) {
        $this->postJson(route($name, $this->showtime), ['seats' => ['A1'], 'snacks' => $snacks])
            ->assertUnprocessable();
    }

    expect(Booking::count())->toBe(0)
        ->and(BookingProduct::count())->toBe(0)
        ->and(MT_Tests::$lastHttpRequest)->toBeNull();
})->with('snack tidak sah');

test('checkout tanpa snack tetap berjalan', function (?array $snacks) {
    $this->postJson(route('booking.checkout', $this->showtime), ['seats' => ['A1', 'A2'], 'snacks' => $snacks])
        ->assertOk();

    expect((int) Booking::sole()->total_amount)->toBe(80000)
        ->and(BookingProduct::count())->toBe(0);
})->with(['null' => [null], 'daftar kosong' => [[]]]);

test('jumlah tepat di batas atas diterima', function () {
    $this->postJson(route('booking.checkout', $this->showtime), [
        'seats' => ['A1'],
        'snacks' => [['id' => $this->product->id, 'quantity' => 20]],
    ])->assertOk();

    expect((int) Booking::sole()->total_amount)->toBe(640000);
});

test('snack menyusul memakai harga dari basis data', function (?int $price) {
    $booking = paidBooking($this->user, $this->showtime);
    $snacks = [['id' => $this->product->id, 'quantity' => 2, 'price' => $price]];

    $this->postJson(route('history.checkout-snacks', $booking), ['snacks' => $snacks])->assertOk();
    expect(MT_Tests::$lastHttpRequest['data_hash']['transaction_details']['gross_amount'])->toEqual(60000);

    $this->postJson(route('history.save-snacks', $booking), ['snacks' => $snacks])->assertOk();
    expect((int) $booking->fresh()->total_amount)->toBe(100000)
        ->and((int) BookingProduct::sole()->price)->toBe(30000);
})->with('harga kiriman browser');

test('snack menyusul yang tidak sah ditolak', function (array $snacks) {
    $booking = paidBooking($this->user, $this->showtime);

    foreach (['history.checkout-snacks', 'history.save-snacks'] as $name) {
        $this->postJson(route($name, $booking), ['snacks' => $snacks])->assertUnprocessable();
    }

    expect((int) $booking->fresh()->total_amount)->toBe(40000)
        ->and(BookingProduct::count())->toBe(0)
        ->and(MT_Tests::$lastHttpRequest)->toBeNull();
})->with('snack tidak sah');
