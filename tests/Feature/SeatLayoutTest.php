<?php

use App\Filament\Resources\SeatLayouts\Pages\CreateSeatLayout;
use App\Filament\Resources\SeatLayouts\Pages\EditSeatLayout;
use App\Filament\Resources\SeatLayouts\Pages\ListSeatLayouts;
use App\Filament\Resources\Studios\Pages\CreateStudio;
use App\Filament\Resources\Studios\Pages\EditStudio;
use App\Models\Booking;
use App\Models\Movie;
use App\Models\SeatLayout;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Livewire\Livewire;
use Midtrans\MT_Tests;

require_once __DIR__.'/../Support/MT_Tests.php';

beforeEach(function () {
    MT_Tests::fakeSnapToken();
    $this->travelTo(now()->setDate(2026, 12, 25)->setTime(12, 0));
    // 9 kursi: A1-A4, lorong mendatar, lalu B1-B5
    $this->layout = SeatLayout::create(['name' => 'Kecil', 'map' => ['11011', '00000', '11111']]);
    $this->admin = User::factory()->create(['role' => 'admin']);
});

afterEach(fn () => MT_Tests::reset());

function layoutStudio(array $data = []): Studio
{
    return Studio::create(['name' => 'Studio Uji', 'seat_layout_id' => test()->layout->id, ...$data]);
}

function layoutShowtime(Studio $studio, string $date = '2026-12-26', array $data = []): Showtime
{
    return Showtime::create([
        'movie_id' => Movie::firstOrCreate(['slug' => 'film-uji'], ['title' => 'Film Uji', 'duration' => 90])->id,
        'studio_id' => $studio->id, 'show_date' => $date, 'start_time' => '14:00:00', 'end_time' => '16:00:00', 'price' => 40000, ...$data,
    ]);
}

function layoutTicket(Showtime $showtime, string $seat, string $status = 'paid'): void
{
    Booking::create([
        'user_id' => User::factory()->create()->id, 'showtime_id' => $showtime->id, 'booking_code' => Str::random(12),
        'subtotal_amount' => 40000, 'total_amount' => 40000, 'status' => $status,
    ])->tickets()->create(['ticket_code' => Str::random(12), 'seat_code' => $seat]);
}

function editLayout(array $map)
{
    return Livewire::actingAs(test()->admin)->test(EditSeatLayout::class, ['record' => test()->layout->id])
        ->set('data.map', $map)->call('save');
}

test('nomor kursi melewati lorong, dan baris tanpa kursi tidak memakai huruf', function () {
    expect($this->layout->rows())->toBe([
        ['A1', 'A2', null, 'A3', 'A4'],
        [null, null, null, null, null],
        ['B1', 'B2', 'B3', 'B4', 'B5'],
    ]);
});

test('studio tanpa template tetap memakai 10 kursi per baris', function () {
    $studio = Studio::create(['name' => 'Lama', 'capacity' => 23]);

    expect($studio->seatRows())->toHaveCount(3)->and($studio->seatRows()[2])->toBe(['C1', 'C2', 'C3'])
        ->and($studio->seatCodes())->toHaveCount(23);
});

test('kapasitas studio mengikuti templatenya', function () {
    $studio = layoutStudio();
    expect($studio->fresh()->capacity)->toBe(9);

    editLayout(['11011', '00000', '11111', '11111'])->assertHasNoFormErrors();
    expect($studio->fresh()->capacity)->toBe(14);
});

test('admin memilih template di formulir studio tanpa mengisi kapasitas', function () {
    Livewire::actingAs($this->admin)->test(CreateStudio::class)
        ->fillForm(['name' => 'Studio Baru', 'type' => 'Reguler', 'seat_layout_id' => $this->layout->id])
        ->assertFormFieldHidden('capacity')
        ->call('create')->assertHasNoFormErrors();

    expect(Studio::sole())->capacity->toBe(9)->seat_layout_id->toBe($this->layout->id);
});

test('tanpa template, kapasitas tetap wajib diisi', function () {
    Livewire::actingAs($this->admin)->test(CreateStudio::class)
        ->fillForm(['name' => 'Studio Baru', 'type' => 'Reguler'])
        ->call('create')->assertHasFormErrors(['capacity']);
});

test('halaman pilih kursi menerima denahnya, dan hanya kursi di denah itu yang bisa dibeli', function () {
    $showtime = layoutShowtime(layoutStudio());

    $this->actingAs(User::factory()->create())->get(route('booking.show', $showtime))
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Booking/SeatSelection', false)
            ->where('seatRows', $this->layout->rows())->missing('showtime.studio.seat_layout'));

    $this->postJson(route('booking.checkout', $showtime), ['seats' => ['A5']])->assertJsonValidationErrors('seats.0');
    $this->postJson(route('booking.checkout', $showtime), ['seats' => ['A4', 'B5']])->assertOk();
    expect(Booking::sole()->tickets->pluck('seat_code')->all())->toBe(['A4', 'B5']);
});

test('template baru disimpan dari formulir', function () {
    Livewire::actingAs($this->admin)->test(CreateSeatLayout::class)
        ->fillForm(['name' => 'Lorong Tengah'])->set('data.map', ['11011', '11011'])
        ->call('create')->assertHasNoFormErrors();

    expect(SeatLayout::where('name', 'Lorong Tengah')->sole()->map)->toBe(['11011', '11011']);
});

test('denah yang tidak masuk akal ditolak', function (mixed $map) {
    Livewire::actingAs($this->admin)->test(CreateSeatLayout::class)
        ->fillForm(['name' => 'Aneh'])->set('data.map', $map)
        ->call('create')->assertHasFormErrors(['map']);

    expect(SeatLayout::count())->toBe(1);
})->with([
    'kosong' => [[]],
    'bukan daftar' => ['111'],
    'isi baris bukan teks' => [[['1', '1']]],
    'tanpa kursi' => [['000', '000']],
    'panjang baris berbeda' => [['111', '11']],
    'huruf lain' => [['11x']],
    'baris terlalu banyak' => [array_fill(0, 27, '1')],
    'kolom terlalu banyak' => [[str_repeat('1', 21)]],
]);

test('kursi yang sudah dipesan tidak boleh hilang dari denah', function (string $status) {
    $studio = layoutStudio();
    layoutTicket(layoutShowtime($studio), 'B5', $status);

    editLayout(['11011', '00000', '11110'])->assertHasFormErrors(['map'])->assertSee('Studio Uji: B5');

    expect($this->layout->fresh()->map)->toBe(['11011', '00000', '11111'])->and($studio->fresh()->capacity)->toBe(9);
})->with(['paid', 'pending']);

test('mengganti template atau mengecilkan kapasitas juga tidak boleh menghilangkan kursi yang dipesan', function () {
    $small = SeatLayout::create(['name' => 'Mini', 'map' => ['11']]);
    $studio = layoutStudio();
    layoutTicket(layoutShowtime($studio), 'A3');
    $plain = Studio::create(['name' => 'Tanpa Template', 'capacity' => 20]);
    layoutTicket(layoutShowtime($plain), 'B10');

    Livewire::actingAs($this->admin)->test(EditStudio::class, ['record' => $studio->id])
        ->fillForm(['seat_layout_id' => $small->id])->call('save')->assertHasFormErrors(['seat_layout_id']);
    Livewire::test(EditStudio::class, ['record' => $plain->id])
        ->fillForm(['capacity' => 19])->call('save')->assertHasFormErrors(['capacity']);

    expect($studio->fresh()->capacity)->toBe(9)->and($plain->fresh()->capacity)->toBe(20);
});

test('denah bebas diubah bila kursi yang dipesan tetap ada, atau jadwalnya sudah lewat atau dibatalkan', function () {
    $studio = layoutStudio();
    layoutTicket(layoutShowtime($studio), 'B2');
    layoutTicket(layoutShowtime($studio, '2026-12-20'), 'B5');
    layoutTicket(layoutShowtime($studio, '2026-12-27', ['canceled_at' => now()]), 'B5');
    layoutTicket(layoutShowtime($studio, '2026-12-28'), 'B5', 'failed');

    editLayout(['11011', '00000', '11000'])->assertHasNoFormErrors();

    expect($studio->fresh()->capacity)->toBe(6);
});

test('template bisa diduplikat, dan yang masih dipakai studio tidak bisa dihapus', function () {
    layoutStudio();
    $page = Livewire::actingAs($this->admin)->test(ListSeatLayouts::class)->callTableAction('replicate', $this->layout);
    $copy = SeatLayout::latest('id')->first();

    expect($copy)->name->toBe('Kecil (salinan)')->map->toBe($this->layout->map);

    $page->callTableBulkAction('delete', [$this->layout, $copy]);
    expect(SeatLayout::pluck('id')->all())->toBe([$this->layout->id]);
});
