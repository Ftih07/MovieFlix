<?php

use App\Filament\Pages\ScanTicket;
use App\Models\Booking;
use App\Models\BookingProduct;
use App\Models\Movie;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 12, 25)->setTime(18, 45));

    $this->actingAs(User::factory()->create(['role' => 'admin']));
    $this->movie = Movie::create(['title' => 'Film Uji', 'slug' => 'film-uji', 'duration' => 90]);
    $this->studio = Studio::create(['name' => 'Studio Uji', 'capacity' => 40]);
    $category = ProductCategory::create(['name' => 'Camilan', 'slug' => 'camilan']);
    $this->popcorn = Product::create(['product_category_id' => $category->id, 'name' => 'Popcorn Uji', 'slug' => 'popcorn-uji', 'price' => 30000]);
});

function scanBooking(string $code = 'TRX-UJI', array $show = [], string $status = 'paid', bool $snack = true): Booking
{
    $showtime = Showtime::create($show + [
        'movie_id' => test()->movie->id, 'studio_id' => test()->studio->id,
        'show_date' => '2026-12-25', 'start_time' => '19:00:00', 'end_time' => '20:30:00', 'price' => 40000,
    ]);
    $booking = Booking::create([
        'user_id' => User::factory()->create(['name' => 'Penonton Uji'])->id, 'showtime_id' => $showtime->id,
        'booking_code' => $code, 'subtotal_amount' => 80000, 'total_amount' => 80000, 'status' => $status,
    ]);
    foreach (['A1', 'A2'] as $seat) {
        $booking->tickets()->create(['seat_code' => $seat, 'ticket_code' => $code.'-'.$seat, 'status' => 'valid']);
    }
    if ($snack) {
        scanSnack($booking);
    }

    return $booking;
}

function scanSnack(Booking $booking): BookingProduct
{
    return $booking->bookingProducts()->create(['product_id' => test()->popcorn->id, 'quantity' => 1, 'price' => 30000]);
}

/** @return array<int, string> */
function scanStatuses(Booking $booking): array
{
    return $booking->tickets()->pluck('status')->unique()->values()->all();
}

test('halaman hanya bisa dibuka admin', function () {
    $this->get('/admin/scan-ticket')->assertOk();

    $this->actingAs(User::factory()->create(['role' => 'customer']))->get('/admin/scan-ticket')->assertForbidden();
});

test('halaman yang sudah terbuka menolak pengguna yang bukan admin lagi', function () {
    $booking = scanBooking();
    $page = Livewire::test(ScanTicket::class);
    auth()->user()->update(['role' => 'customer']);

    $page->call('processScan', 'TRX-UJI')->assertForbidden();
    expect(scanStatuses($booking))->toBe(['valid']);
});

test('tiket hari ini diterima dan semua kursinya ditandai terpakai', function () {
    $booking = scanBooking();

    Livewire::test(ScanTicket::class)->call('processScan', ' TRX-UJI ')
        ->assertSet('scanStatus', 'success')
        ->assertSee(['Akses Diberikan!', 'Film Uji', 'Studio Uji', 'A1, A2', 'Penonton Uji', '19.00', 'Popcorn Uji', 'Serahkan']);
    expect(scanStatuses($booking))->toBe(['used']);
});

test('tiket untuk hari lain ditolak tanpa ditandai terpakai', function (string $date, string $message, string $shown) {
    $booking = scanBooking(show: ['show_date' => $date]);

    Livewire::test(ScanTicket::class)->call('processScan', 'TRX-UJI')
        ->assertSet('scanStatus', 'error')
        ->assertSee([$message, $shown, 'Film Uji'])
        ->assertDontSee('Serahkan');
    expect(scanStatuses($booking))->toBe(['valid']);
})->with([
    'besok' => ['2026-12-26', 'Belum Hari Tayangnya!', 'Sabtu, 26 Desember 2026'],
    'minggu depan' => ['2027-01-01', 'Belum Hari Tayangnya!', 'Jumat, 1 Januari 2027'],
    'kemarin' => ['2026-12-24', 'Jadwalnya Sudah Lewat!', 'Kamis, 24 Desember 2026'],
]);

test('tiket diterima sepanjang hari tayangnya', function (string $time) {
    $booking = scanBooking();
    $this->travelTo("2026-12-25 $time");

    Livewire::test(ScanTicket::class)->call('processScan', 'TRX-UJI')->assertSet('scanStatus', 'success');
    expect(scanStatuses($booking))->toBe(['used']);
})->with(['00:00:00', '19:40:00', '23:59:59']);

test('film yang selesai lewat tengah malam masih bisa dimasuki sampai selesai', function (string $now, string $status) {
    scanBooking(show: ['show_date' => '2026-12-24', 'start_time' => '22:30:00', 'end_time' => '00:30:00']);
    $this->travelTo($now);

    Livewire::test(ScanTicket::class)->call('processScan', 'TRX-UJI')->assertSet('scanStatus', $status);
})->with([
    'masih tayang' => ['2026-12-25 00:10:00', 'success'],
    'sudah selesai' => ['2026-12-25 00:30:00', 'error'],
]);

test('snack tetap bisa diserahkan saat tiketnya dipindai ulang', function () {
    $booking = scanBooking();
    $snack = $booking->bookingProducts()->first();

    $page = Livewire::test(ScanTicket::class)
        ->call('processScan', 'TRX-UJI')
        ->call('processScan', 'TRX-UJI')
        ->assertSet('scanStatus', 'error')
        ->assertSee(['Tiket Sudah Digunakan!', 'Popcorn Uji', 'Serahkan']);

    $page->call('claimSingleSnack', $snack->id)->assertDontSee('Serahkan')->assertSee('Sudah diserahkan');
    expect($snack->refresh()->status)->toBe('claimed');
});

test('snack yang dibeli menyusul muncul saat tiketnya dipindai lagi', function () {
    $booking = scanBooking(snack: false);
    $page = Livewire::test(ScanTicket::class)->call('processScan', 'TRX-UJI')->assertDontSee('Serahkan');
    scanSnack($booking);

    $page->call('processScan', 'TRX-UJI')->assertSee(['Popcorn Uji', 'Serahkan']);
});

test('snack milik booking lain tidak bisa diserahkan', function () {
    scanBooking();
    $other = scanBooking('TRX-LAIN')->bookingProducts()->first();

    Livewire::test(ScanTicket::class)->call('processScan', 'TRX-UJI')->call('claimSingleSnack', $other->id);
    expect($other->refresh()->status)->toBe('unclaimed');
});

test('snack tidak bisa diserahkan lewat tiket yang ditolak', function (array $show, string $status) {
    $snack = scanBooking(show: $show, status: $status)->bookingProducts()->first();

    Livewire::test(ScanTicket::class)->call('processScan', 'TRX-UJI')->assertSet('scanStatus', 'error')->call('claimSingleSnack', $snack->id);
    expect($snack->refresh()->status)->toBe('unclaimed');
})->with([
    'hari lain' => [['show_date' => '2026-12-26'], 'paid'],
    'belum dibayar' => [[], 'pending'],
]);

test('tiket yang tidak ada atau belum lunas ditolak', function (string $code, string $status, string $message) {
    $booking = scanBooking(status: $status);

    Livewire::test(ScanTicket::class)->call('processScan', $code)
        ->assertSet('scanStatus', 'error')
        ->assertSee($message)
        ->assertDontSee('Serahkan');
    expect(scanStatuses($booking))->toBe(['valid']);
})->with([
    'kode asing' => ['https://contoh.test', 'paid', 'Tiket Tidak Ditemukan!'],
    'belum dibayar' => ['TRX-UJI', 'pending', 'Tiket Belum Lunas!'],
    'kedaluwarsa' => ['TRX-UJI', 'expired', 'Tiket Tidak Berlaku!'],
    'dibatalkan' => ['TRX-UJI', 'canceled', 'Tiket Tidak Berlaku!'],
]);

test('hasil pindaian sebelumnya hilang saat tiket berikutnya ditolak', function () {
    scanBooking();

    Livewire::test(ScanTicket::class)
        ->call('processScan', 'TRX-UJI')->assertSee('Popcorn Uji')
        ->call('processScan', 'TIDAK-ADA')->assertDontSee('Popcorn Uji')->assertDontSee('Penonton Uji');
});
