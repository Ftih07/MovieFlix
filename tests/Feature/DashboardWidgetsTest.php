<?php

use App\Filament\Widgets\LatestBookings;
use App\Filament\Widgets\RevenueChart;
use App\Filament\Widgets\StatsOverview;
use App\Models\Booking;
use App\Models\Movie;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;
use Carbon\CarbonInterface;
use Livewire\Livewire;

const UNPAID_STATUSES = ['pending', 'failed', 'expired', 'canceled'];

beforeEach(function () {
    // Waktu dikunci supaya test tidak bergantung pada tanggal dan jam dijalankan
    $this->travelTo(now()->setDate(2026, 12, 25)->setTime(12, 0));

    $this->showtime = Showtime::create([
        'movie_id' => Movie::create(['title' => 'Film Uji', 'slug' => 'film-uji', 'duration' => 90])->id,
        'studio_id' => Studio::create(['name' => 'Studio Uji', 'capacity' => 50])->id,
        'show_date' => now()->toDateString(),
        'start_time' => '19:00:00',
        'end_time' => '21:00:00',
        'price' => 40000,
    ]);
    $this->customer = User::factory()->create();
});

function dashboardBooking(string $status, int $total, ?CarbonInterface $at = null, int $tickets = 0): Booking
{
    $at ??= now();
    $booking = Booking::create([
        'user_id' => test()->customer->id,
        'showtime_id' => test()->showtime->id,
        'booking_code' => 'CNP-UJI-'.fake()->unique()->numerify('######'),
        'subtotal_amount' => $total,
        'total_amount' => $total,
        'status' => $status,
        'created_at' => $at,
    ]);

    for ($i = 1; $i <= $tickets; $i++) {
        $booking->tickets()->create([
            'seat_code' => "A{$i}",
            'ticket_code' => 'TKT-'.fake()->unique()->numerify('######'),
            'created_at' => $at,
        ]);
    }

    return $booking;
}

/** Nilai tiap kartu ringkasan, dengan label kartu sebagai kuncinya. */
function dashboardStats(): array
{
    $stats = (fn () => $this->getStats())->call(new StatsOverview);

    return collect($stats)->mapWithKeys(fn ($stat) => [$stat->getLabel() => $stat->getValue()])->all();
}

/** Titik grafik, dengan label sumbu X sebagai kuncinya. */
function revenueChart(?string $filter): array
{
    $chart = new RevenueChart;
    $chart->filter = $filter;
    $data = (fn () => $this->getData())->call($chart);

    return array_combine($data['labels'], $data['datasets'][0]['data']);
}

test('omzet dan tiket hari ini hanya dihitung dari booking lunas', function () {
    dashboardBooking('paid', 80000, tickets: 2);
    dashboardBooking('paid', 40000, tickets: 1);
    dashboardBooking('paid', 500000, now()->subDay(), tickets: 4);

    foreach (UNPAID_STATUSES as $status) {
        dashboardBooking($status, 1000000, tickets: 5);
    }

    expect(dashboardStats())->toMatchArray([
        'Omset Hari Ini' => 'Rp 120.000',
        'Tiket Terjual (Hari Ini)' => 3,
        'Jadwal Tayang (Hari Ini)' => 1,
    ]);
});

test('ringkasan bernilai nol bila belum ada booking lunas', function () {
    foreach (UNPAID_STATUSES as $status) {
        dashboardBooking($status, 1000000, tickets: 5);
    }

    expect(dashboardStats())->toMatchArray([
        'Omset Hari Ini' => 'Rp 0',
        'Tiket Terjual (Hari Ini)' => 0,
    ]);
});

test('booking mulai dihitung begitu lunas', function () {
    $booking = dashboardBooking('pending', 80000, tickets: 2);

    $booking->update(['status' => 'paid']);

    expect(dashboardStats())->toMatchArray([
        'Omset Hari Ini' => 'Rp 80.000',
        'Tiket Terjual (Hari Ini)' => 2,
    ]);
});

test('grafik pendapatan hanya menghitung booking lunas', function (?string $filter, string $previous, array $expected) {
    foreach ([now(), now()->sub($previous)] as $at) {
        dashboardBooking('paid', 80000, $at);

        foreach (UNPAID_STATUSES as $status) {
            dashboardBooking($status, 1000000, $at);
        }
    }

    // Titik lain harus tetap nol
    expect(array_filter(revenueChart($filter)))->toEqual($expected);
})->with([
    'tanpa filter' => [null, '1 day', ['24 Dec' => 80000, '25 Dec' => 80000]],
    'harian' => ['today', '1 day', ['24 Dec' => 80000, '25 Dec' => 80000]],
    'bulanan' => ['month', '1 month', ['Nov 2026' => 80000, 'Dec 2026' => 80000]],
    'tahunan' => ['year', '1 year', ['2025' => 80000, '2026' => 80000]],
]);

test('daftar transaksi terakhir tetap menampilkan semua status', function () {
    $bookings = collect(['paid', ...UNPAID_STATUSES])->map(fn (string $status) => dashboardBooking($status, 40000));

    Livewire::test(LatestBookings::class)->assertCanSeeTableRecords($bookings);
});

test('dasbor admin menampilkan angka booking lunas', function () {
    dashboardBooking('paid', 80000, tickets: 2);
    dashboardBooking('failed', 1000000, tickets: 5);

    Livewire::test(StatsOverview::class)->assertSee('Rp 80.000')->assertDontSee('Rp 1.080.000');
});
