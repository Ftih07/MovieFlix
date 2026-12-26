<?php

use App\Filament\Resources\Showtimes\Pages\CreateShowtime;
use App\Filament\Resources\Showtimes\Pages\EditShowtime;
use App\Models\Movie;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 12, 25)->setTime(12, 0));
    $this->movie = Movie::create(['title' => 'Film Lama', 'slug' => 'film-lama', 'duration' => 120]);
    $this->studio = Studio::create(['name' => 'Studio 1', 'capacity' => 40]);
    $this->other = Studio::create(['name' => 'Studio 2', 'capacity' => 40]);
    $this->existing = Showtime::create(conflictData());
    $this->actingAs(User::factory()->create(['role' => 'admin']));
});

function conflictData(array $override = []): array
{
    return [
        'movie_id' => test()->movie->id, 'studio_id' => test()->studio->id,
        'show_date' => '2026-12-26', 'start_time' => '14:00:00', 'end_time' => '16:00:00', 'price' => 40000, ...$override,
    ];
}

function createShowtime(array $override): Testable
{
    return Livewire::test(CreateShowtime::class)->fillForm(conflictData($override))->call('create');
}

test('jadwal yang bertabrakan di studio yang sama ditolak dan menyebut jadwal lamanya', function (string $start, string $end) {
    createShowtime(['start_time' => $start, 'end_time' => $end])
        ->assertHasFormErrors(['start_time'])
        ->assertSee('Studio ini sudah dipakai Film Lama pukul 14.00 - 16.00.');

    expect(Showtime::count())->toBe(1);
})->with([
    'sama persis' => ['14:00', '16:00'],
    'mulai sebelum selesai' => ['15:59', '18:00'],
    'selesai setelah mulai' => ['12:00', '14:01'],
    'di dalam' => ['14:30', '15:30'],
    'mengapit' => ['13:00', '17:00'],
]);

test('jadwal yang tidak bertabrakan diterima', function (array $override) {
    createShowtime($override)->assertHasNoFormErrors();

    expect(Showtime::count())->toBe(2);
})->with([
    'tepat sesudahnya' => [['start_time' => '16:00', 'end_time' => '18:00']],
    'tepat sebelumnya' => [['start_time' => '12:00', 'end_time' => '14:00']],
    'hari lain' => [['show_date' => '2026-12-27']],
    'studio lain' => [fn () => ['studio_id' => test()->other->id]],
]);

test('jadwal bisa diubah tanpa dianggap bertabrakan dengan dirinya sendiri', function () {
    Livewire::test(EditShowtime::class, ['record' => $this->existing->id])
        ->fillForm(['start_time' => '14:30', 'end_time' => '16:30', 'price' => 45000])
        ->call('save')->assertHasNoFormErrors();

    expect($this->existing->fresh()->price)->toEqual(45000);
});

test('mengubah jadwal ke jam atau studio yang sudah dipakai ditolak', function () {
    $moved = Showtime::create(conflictData(['studio_id' => $this->other->id]));

    Livewire::test(EditShowtime::class, ['record' => $moved->id])
        ->fillForm(['studio_id' => $this->studio->id])
        ->call('save')->assertHasFormErrors(['start_time']);

    expect($moved->fresh()->studio_id)->toBe($this->other->id);
});

test('jadwal yang tepat berdampingan diterima walaupun jam lamanya tersimpan tanpa detik', function (string $start, string $end) {
    // SQLite menyimpan jam persis seperti kiriman formulir
    $this->existing->update(['start_time' => '14:00', 'end_time' => '16:00']);

    createShowtime(['start_time' => $start, 'end_time' => $end])->assertHasNoFormErrors();
})->with([['12:00', '14:00'], ['16:00', '18:00']]);
