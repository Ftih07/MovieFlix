<?php

use App\Models\Booking;
use App\Models\Movie;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Midtrans\MT_Tests;

require_once __DIR__.'/../Support/MT_Tests.php';

beforeEach(function () {
    MT_Tests::fakeSnapToken();

    // 25 kursi: A1-A10, B1-B10, C1-C5
    $this->showtime = newShowtime();
    $this->buyer = User::factory()->create();
});

afterEach(fn () => MT_Tests::reset());

function newShowtime(): Showtime
{
    return Showtime::create([
        'movie_id' => Movie::firstOrCreate(['slug' => 'film-uji'], ['title' => 'Film Uji', 'duration' => 90])->id,
        'studio_id' => Studio::firstOrCreate(['name' => 'Studio Uji'], ['capacity' => 25])->id,
        'show_date' => now()->addDay()->toDateString(),
        'start_time' => '12:00:00',
        'end_time' => '14:00:00',
        'price' => 40000,
    ]);
}

function bookSeats(Showtime $showtime, array $seats, string $status): Booking
{
    $booking = Booking::create([
        'user_id' => User::factory()->create()->id,
        'showtime_id' => $showtime->id,
        'booking_code' => 'MVX-UJI-'.fake()->unique()->numerify('######'),
        'subtotal_amount' => 40000,
        'total_amount' => 40000,
        'status' => $status,
    ]);

    foreach ($seats as $seat) {
        $booking->tickets()->create(['seat_code' => $seat, 'ticket_code' => 'TKT-'.fake()->unique()->numerify('######')]);
    }

    return $booking;
}

function buySeats(mixed $seats): TestResponse
{
    return test()->actingAs(test()->buyer)
        ->postJson(route('booking.checkout', test()->showtime), ['seats' => $seats]);
}

test('kursi yang sudah lunas atau menunggu pembayaran tidak bisa dibeli lagi', function (string $status) {
    bookSeats($this->showtime, ['A1'], $status);

    buySeats(['A1', 'A2'])
        ->assertConflict()
        ->assertJsonPath('message', 'Kursi A1 sudah dipesan. Silakan pilih kursi lain.');

    // Seluruh pesanan ditolak, termasuk kursi A2 yang masih kosong
    expect(Booking::where('user_id', $this->buyer->id)->exists())->toBeFalse()
        ->and(Ticket::count())->toBe(1)
        ->and(MT_Tests::$lastHttpRequest)->toBeNull();
})->with(['paid', 'pending']);

test('pembeli yang sama tidak bisa memesan kursi yang sama dua kali', function () {
    buySeats(['B3'])->assertOk();
    buySeats(['B3'])->assertConflict();

    expect(Ticket::where('seat_code', 'B3')->count())->toBe(1);
});

test('pesaing yang selesai lebih dulu tetap terdeteksi', function () {
    // Meniru pesanan lain yang tersimpan tepat sebelum checkout ini mendapat giliran
    $rival = null;
    Event::listen(TransactionBeginning::class, function () use (&$rival) {
        $rival ??= bookSeats($this->showtime, ['A1'], 'pending');
    });

    buySeats(['A1'])->assertConflict();

    expect($rival)->not->toBeNull()
        ->and(Booking::where('user_id', $this->buyer->id)->exists())->toBeFalse()
        ->and(MT_Tests::$lastHttpRequest)->toBeNull();
});

test('kursi dari booking yang gagal bisa dibeli lagi', function (string $status) {
    bookSeats($this->showtime, ['A1'], $status);

    buySeats(['A1'])->assertOk();
})->with(['failed', 'expired', 'canceled']);

test('kursi yang sama di jadwal lain tidak terpengaruh', function () {
    bookSeats(newShowtime(), ['A1'], 'paid');

    buySeats(['A1'])->assertOk();
});

test('semua kursi di denah bisa dibeli', function () {
    $seats = collect(range(0, 24))->map(fn (int $i) => 'ABC'[intdiv($i, 10)].($i % 10 + 1))->all();

    // Paling banyak 10 kursi per transaksi, jadi dibeli bertahap oleh orang yang berbeda
    foreach (array_chunk($seats, 10) as $chunk) {
        $this->buyer = User::factory()->create();
        buySeats($chunk)->assertOk();
    }

    expect(Ticket::pluck('seat_code')->all())->toBe($seats);
    buySeats(['C5'])->assertConflict();
});

test('kursi yang tidak ada di denah atau ganda ditolak', function (mixed $seats) {
    buySeats($seats)->assertUnprocessable();
    $this->postJson(route('booking.calculate', $this->showtime), ['seats' => $seats])->assertUnprocessable();

    expect(Booking::count())->toBe(0)->and(Ticket::count())->toBe(0);
})->with([
    'baris tidak ada' => [['Z99']],
    'kolom nol' => [['A0']],
    'kolom kesebelas' => [['A11']],
    'di luar baris terakhir' => [['C6']],
    'huruf kecil' => [['a1']],
    'nol di depan' => [['A01']],
    'kosong' => [['']],
    'null' => [[null]],
    'angka' => [[1]],
    'larik bersarang' => [[['A1']]],
    'ganda' => [['A1', 'A1']],
    'bukan larik' => ['A1'],
    'tanpa kursi' => [[]],
]);

test('booking tidak tersimpan bila pembuatan tiketnya gagal di tengah jalan', function () {
    Ticket::creating(function (Ticket $ticket) {
        throw_if($ticket->seat_code === 'A2', RuntimeException::class, 'gagal');
    });

    buySeats(['A1', 'A2'])->assertServerError();

    expect(Booking::count())->toBe(0)->and(Ticket::count())->toBe(0);
});
