<?php

use App\Filament\Pages\Assistant;
use App\Models\AgentProposal;
use App\Models\AgentRun;
use App\Models\Booking;
use App\Models\Movie;
use App\Models\Promo;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Agent\LlmClient;
use App\Services\Agent\LlmException;
use Illuminate\Support\Sleep;
use Livewire\Livewire;
use Tests\Support\FakeLlmClient;

beforeEach(function () {
    // Jumat; minggu depan adalah 28 Des - 3 Jan
    $this->travelTo(now()->setDate(2026, 12, 25)->setTime(12, 0));
    config(['agent.enabled' => true, 'agent.discount_tiers' => '10:30,20:20,30:10', 'agent.max_discount_percent' => 30]);

    $this->admin = User::factory()->create(['role' => 'admin']);
    $this->actingAs($this->admin);

    // Riwayat Studio Kosong 0% (kelompok A) dan Studio Lengang 10% (kelompok B)
    $this->empty = Studio::create(['name' => 'Studio Kosong', 'capacity' => 10]);
    $this->slow = Studio::create(['name' => 'Studio Lengang', 'capacity' => 10]);
    foreach (['2026-12-21', '2026-12-22', '2026-12-23'] as $date) {
        listedShow('Film Lama', $this->empty, $date);
        listedShow('Film Lama', $this->slow, $date, sold: 1);
    }

    $this->first = listedShow('Film Satu', $this->empty, '2026-12-28');
    $this->second = listedShow('Film Dua', $this->empty, '2026-12-29');
    $this->third = listedShow('Film Tiga', $this->slow, '2026-12-30');
});

function listedShow(string $title, Studio $studio, string $date, int $sold = 0): Showtime
{
    $show = Showtime::create([
        'movie_id' => Movie::firstOrCreate(['title' => $title], ['slug' => str($title)->slug(), 'duration' => 90])->id,
        'studio_id' => $studio->id,
        'show_date' => $date,
        'start_time' => '12:00:00',
        'end_time' => '14:00:00',
        'price' => 40000,
    ]);

    if ($sold > 0) {
        sellListedSeats($show, $sold);
    }

    return $show;
}

function sellListedSeats(Showtime $show, int $count): void
{
    $booking = Booking::create([
        'user_id' => test()->admin->id,
        'showtime_id' => $show->id,
        'booking_code' => "MVX-UJI-{$show->id}",
        'subtotal_amount' => 0,
        'total_amount' => 0,
        'status' => 'paid',
    ]);
    Ticket::insert(array_map(fn (int $i) => ['booking_id' => $booking->id, 'seat_code' => "A{$i}", 'ticket_code' => "TKT-{$show->id}-{$i}"], range(1, $count)));
}

function listedRun(array $values = []): AgentRun
{
    return AgentRun::create($values + [
        'user_id' => test()->admin->id,
        'instruction' => 'Isi jadwal sepi minggu depan.',
        'status' => 'completed',
        'summary' => 'Semua jadwal sudah diusulkan.',
        'date_from' => '2026-12-28',
        'date_to' => '2027-01-03',
        'max_discount_percent' => 30,
    ]);
}

/** Hitungan server untuk run yang sudah selesai. */
function missedCoverage(Showtime ...$missed): array
{
    return ['proposed' => [], 'missed' => array_map(fn (Showtime $show) => $show->id, $missed), 'targeted' => [], 'insufficient' => []];
}

test('jadwal yang dilewatkan AI tampil per kelompok sebelum ringkasannya', function () {
    listedRun(['coverage' => missedCoverage($this->first, $this->third)]);

    Livewire::test(Assistant::class)
        ->assertSeeInOrder([
            '2 belum diusulkan',
            'Jadwal sepi yang belum diusulkan',
            'Diskon 30%: 1 jadwal, 1 film',
            'Film Satu', 'Studio Kosong', 'Senin, 28 Des 2026 12:00', 'Rp40.000', '0 dari 10', '0%',
            'Diskon 20%: 1 jadwal, 1 film',
            'Film Tiga', 'Studio Lengang', 'Rabu, 30 Des 2026 12:00', '10%',
            'Semua jadwal sudah diusulkan.',
        ])
        ->assertDontSee('Film Dua')
        ->assertDontSee('tidak perlu promo lagi');
});

test('jadwal yang sudah ditangani sejak run selesai tidak ditawarkan lagi', function (Closure $handle) {
    listedRun(['coverage' => missedCoverage($this->first, $this->second)]);
    $handle();

    Livewire::test(Assistant::class)
        ->assertSeeInOrder(['2 belum diusulkan', 'Diskon 30%: 1 jadwal, 1 film', 'Film Dua', '1 jadwal lainnya tidak perlu promo lagi'])
        ->assertDontSee('Film Satu');
})->with([
    'sudah diusulkan' => [function () {
        AgentRun::create(['user_id' => null, 'instruction' => 'Uji', 'status' => 'completed', 'date_from' => '2026-12-28', 'date_to' => '2027-01-03', 'max_discount_percent' => 30])
            ->proposals()->create([
                'type' => 'promo',
                'payload' => ['name' => 'Nonton Hemat', 'discount_value' => 30, 'max_discount' => 48000, 'quota' => 10, 'end_date' => '2026-12-28 12:00:00', 'showtime_ids' => [test()->first->id]],
                'evidence' => ['showtimes' => []],
                'reason' => 'Uji',
                'expires_at' => now()->addDay(),
            ]);
    }],
    'sudah terisi' => [fn () => sellListedSeats(test()->first, 5)],
    'sudah mulai' => [fn () => test()->travelTo(now()->setDate(2026, 12, 28)->setTime(12, 1))],
    'sudah dihapus' => [fn () => test()->first->delete()],
]);

test('daftar yang seluruhnya sudah ditangani diganti dengan keterangan', function () {
    listedRun(['coverage' => missedCoverage($this->first)]);
    sellListedSeats($this->first, 5);

    Livewire::test(Assistant::class)
        ->assertSee('Semuanya tidak perlu promo lagi')
        ->assertDontSee('Film Satu');
});

test('daftar tidak tampil bila tidak ada yang terlewat', function (array $values) {
    listedRun($values);

    Livewire::test(Assistant::class)
        ->assertDontSee('Jadwal sepi yang belum diusulkan')
        ->assertDontSee('Film Satu');
})->with([
    'semua diusulkan' => [['coverage' => ['proposed' => [1], 'missed' => [], 'targeted' => [], 'insufficient' => []]]],
    'tanpa hitungan' => [['coverage' => null]],
]);

test('kegagalan menghitung daftar tidak merusak halaman', function () {
    listedRun(['coverage' => missedCoverage($this->first)]);
    config(['agent.discount_tiers' => 'salah']);

    Livewire::test(Assistant::class)
        ->assertOk()
        ->assertSeeInOrder(['1 belum diusulkan', 'Daftarnya tidak bisa dihitung', 'Semua jadwal sudah diusulkan.']);
});

test('run yang gagal menampilkan laporan cadangan dari server', function (string $code) {
    listedRun(['status' => 'failed', 'error_code' => $code, 'summary' => null]);

    Livewire::test(Assistant::class)->assertSeeInOrder([
        'Pekerjaan tidak selesai',
        'Laporan cadangan tanpa AI',
        '3 jadwal sepi perlu promo', '0 sudah punya promo atau usulan', '0 riwayatnya kurang',
        'Diskon 30%: 2 jadwal, 2 film', 'Film Satu', 'Film Dua',
        'Diskon 20%: 1 jadwal, 1 film', 'Film Tiga',
    ]);
})->with(['llm_unavailable', 'llm_invalid_response', 'loop_detected', 'limit_reached', 'worker_timeout', 'internal_error']);

test('laporan cadangan memakai periode dan batas diskon dari run yang gagal', function () {
    listedRun(['status' => 'failed', 'error_code' => 'llm_unavailable', 'date_from' => '2026-12-29', 'date_to' => '2026-12-29', 'max_discount_percent' => 15]);

    Livewire::test(Assistant::class)
        ->assertSeeInOrder(['1 jadwal sepi perlu promo', 'Diskon 15%: 1 jadwal, 1 film', 'Film Dua'])
        ->assertDontSee('Film Satu');
});

test('laporan cadangan menjelaskan bila tidak ada yang perlu promo', function (Closure $prepare, string $text) {
    listedRun(['status' => 'failed', 'error_code' => 'llm_unavailable']);
    $prepare();

    Livewire::test(Assistant::class)->assertSeeInOrder(['Laporan cadangan tanpa AI', $text])->assertDontSee('Diskon 30%:');
})->with([
    'semua terisi' => [fn () => collect([test()->first, test()->second, test()->third])->each(fn (Showtime $show) => sellListedSeats($show, 5)), 'Tidak ada jadwal lain yang perlu promo di periode ini.'],
    'tanpa jadwal' => [fn () => Showtime::whereDate('show_date', '>=', '2026-12-28')->delete(), 'Tidak ada jadwal mendatang di periode ini.'],
]);

test('laporan cadangan hanya untuk run yang gagal', function (string $status) {
    listedRun(['status' => $status]);

    Livewire::test(Assistant::class)->assertDontSee('Laporan cadangan')->assertDontSee('Film Satu');
})->with(['queued', 'running', 'completed']);

test('kartu usulan tetap bisa dipakai saat laporan cadangan gagal dihitung', function () {
    listedRun(['status' => 'failed', 'error_code' => 'internal_error']);
    config(['agent.discount_tiers' => 'salah']);

    Livewire::test(Assistant::class)->assertOk()->assertSee('Laporannya tidak bisa dihitung. Rinciannya ada di log server.');
});

test('LLM yang mati berakhir dengan laporan cadangan tanpa usulan', function () {
    $this->app->instance(LlmClient::class, new FakeLlmClient(
        LlmException::unavailable('mati'),
        LlmException::unavailable('mati'),
    ));
    Sleep::fake();

    Livewire::test(Assistant::class)
        ->fillForm(['instruction' => 'Isi jadwal sepi minggu depan.'])
        ->call('start')
        ->assertSeeInOrder(['Layanan AI tidak bisa dihubungi', 'Tidak ada usulan yang disimpan.', 'Laporan cadangan tanpa AI', '3 jadwal sepi perlu promo', 'Film Satu']);

    expect(AgentProposal::count())->toBe(0)->and(Promo::count())->toBe(0);
});
