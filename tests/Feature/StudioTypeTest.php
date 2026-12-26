<?php

use App\Filament\Resources\Showtimes\Pages\ListShowtimes;
use App\Filament\Resources\Studios\Pages\CreateStudio;
use App\Filament\Resources\Studios\Pages\ListStudios;
use App\Models\Booking;
use App\Models\Movie;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 12, 25)->setTime(12, 0));
    $this->movie = Movie::create(['title' => 'Film Uji', 'slug' => 'film-uji', 'duration' => 120]);
    $this->regular = Studio::create(['name' => 'Studio 1', 'capacity' => 40]);
    $this->premiere = Studio::create(['name' => 'Studio 2', 'capacity' => 20, 'type' => 'Premiere']);
    $this->admin = User::factory()->create(['role' => 'admin']);
});

function typedShowtime(Studio $studio, string $start = '14:00:00'): Showtime
{
    return Showtime::create([
        'movie_id' => test()->movie->id, 'studio_id' => $studio->id, 'show_date' => '2026-12-26',
        'start_time' => $start, 'end_time' => '23:00:00', 'price' => 40000,
    ]);
}

function holdSeats(Showtime $showtime, array $seats, string $status, ?string $createdAt = null): Booking
{
    $booking = Booking::create([
        'user_id' => User::factory()->create()->id, 'showtime_id' => $showtime->id, 'booking_code' => Str::random(12),
        'subtotal_amount' => 40000, 'total_amount' => 40000, 'status' => $status, 'created_at' => $createdAt ?? now(),
    ]);
    foreach ($seats as $seat) {
        $booking->tickets()->create(['ticket_code' => Str::random(12), 'seat_code' => $seat]);
    }

    return $booking;
}

function moviePage()
{
    return test()->get(route('movies.show', 'film-uji'));
}

test('studio tanpa pilihan tipe menjadi Reguler', function () {
    expect($this->regular->fresh()->type)->toBe('Reguler');
});

test('admin memilih tipe studio, dan ejaan yang sudah ada dipakai lagi', function (string $typed, string $saved) {
    Livewire::actingAs($this->admin)->test(CreateStudio::class)
        ->fillForm(['name' => 'Studio 3', 'capacity' => 30, 'type' => $typed])
        ->call('create')->assertHasNoFormErrors();

    expect(Studio::where('name', 'Studio 3')->value('type'))->toBe($saved);
})->with([
    'tipe baru' => ['Layar Besar', 'Layar Besar'],
    'beda huruf besar dan spasi' => ['  premiere ', 'Premiere'],
]);

test('tipe studio wajib diisi dan panjangnya dibatasi', function (string $type) {
    Livewire::actingAs($this->admin)->test(CreateStudio::class)
        ->fillForm(['name' => 'Studio 3', 'capacity' => 30, 'type' => $type])
        ->call('create')->assertHasFormErrors(['type']);
})->with(['kosong' => [''], 'terlalu panjang' => [str_repeat('a', 31)]]);

test('halaman film mengirim tipe studio dan sisa kursi setiap jadwal', function () {
    $sold = typedShowtime($this->regular);
    typedShowtime($this->premiere, '15:00:00');
    holdSeats($sold, ['A1', 'A2'], 'paid');
    holdSeats($sold, ['A3'], 'pending');
    holdSeats($sold, ['A4'], 'canceled');
    holdSeats($sold, ['A5'], 'failed');

    moviePage()->assertInertia(fn (AssertableInertia $page) => $page->component('Movies/Show', false)
        ->has('groupedShowtimes.2026-12-26', 2)
        ->where('groupedShowtimes.2026-12-26.0.seats_left', 37)
        ->where('groupedShowtimes.2026-12-26.0.studio.type', 'Reguler')
        ->where('groupedShowtimes.2026-12-26.1.seats_left', 20)
        ->where('groupedShowtimes.2026-12-26.1.studio.type', 'Premiere'));
});

test('kursi yang batas bayarnya sudah lewat dihitung kosong lagi', function () {
    holdSeats(typedShowtime($this->regular), ['A1'], 'pending', '2026-12-25 11:30:00');

    moviePage()->assertInertia(fn (AssertableInertia $page) => $page->component('Movies/Show', false)
        ->where('groupedShowtimes.2026-12-26.0.seats_left', 40));
});

test('sisa kursi tidak pernah minus bila kapasitas studio dikecilkan', function () {
    holdSeats(typedShowtime($this->regular), ['A1', 'A2', 'A3'], 'paid');
    $this->regular->update(['capacity' => 2]);

    moviePage()->assertInertia(fn (AssertableInertia $page) => $page->component('Movies/Show', false)
        ->where('groupedShowtimes.2026-12-26.0.seats_left', 0));
});

test('jumlah kueri halaman film tidak bertambah mengikuti jumlah jadwal', function () {
    $count = function (): int {
        DB::enableQueryLog();
        DB::flushQueryLog();
        moviePage()->assertOk();

        return count(DB::getQueryLog());
    };
    typedShowtime($this->regular);
    $one = $count();
    foreach (range(10, 20) as $hour) {
        typedShowtime($this->premiere, "{$hour}:00:00");
    }

    expect($count())->toBe($one);
});

test('admin bisa menyaring studio dan jadwal menurut tipe dan studionya', function () {
    [$first, $second] = [typedShowtime($this->regular), typedShowtime($this->premiere)];

    Livewire::actingAs($this->admin)->test(ListStudios::class)->filterTable('type', 'Premiere')
        ->assertCanSeeTableRecords([$this->premiere])->assertCanNotSeeTableRecords([$this->regular]);
    Livewire::test(ListShowtimes::class)->filterTable('type', 'Premiere')
        ->assertCanSeeTableRecords([$second])->assertCanNotSeeTableRecords([$first]);
    Livewire::test(ListShowtimes::class)->filterTable('studio', $this->regular->id)
        ->assertCanSeeTableRecords([$first])->assertCanNotSeeTableRecords([$second]);
});
