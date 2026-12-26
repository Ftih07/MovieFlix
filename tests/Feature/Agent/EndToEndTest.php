<?php

use App\Filament\Pages\Assistant;
use App\Models\AgentProposal;
use App\Models\AgentRun;
use App\Models\Booking;
use App\Models\Movie;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;
use App\Services\Agent\LlmClient;
use App\Services\Agent\LlmException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Livewire\Livewire;
use Midtrans\MT_Tests;
use Tests\Support\FakeLlmClient;

require_once __DIR__.'/../../Support/MT_Tests.php';

/*
 * Alur lengkap lewat pintu yang sama dengan pengguna: formulir di halaman Asisten, worker antrean,
 * tombol Setujui, lalu pratinjau harga, checkout, dan notifikasi Midtrans di sisi penonton.
 * Hanya LLM dan HTTP Midtrans yang palsu.
 */
beforeEach(function () {
    // Jumat; "minggu depan" adalah 28 Des - 3 Jan
    $this->travelTo(now()->setDate(2026, 12, 25)->setTime(12, 0));
    config([
        'queue.default' => 'database',
        'agent.enabled' => true,
        'agent.discount_tiers' => '10:30,20:20,30:10',
        'agent.max_discount_percent' => 30,
        'agent.max_discount_tickets' => 4,
        'agent.max_quota' => 100,
    ]);
    MT_Tests::fakeSnapToken();
    Sleep::fake();

    $this->admin = User::factory()->create(['role' => 'admin']);
    $this->viewer = User::factory()->create();
    $movie = Movie::create(['title' => 'Film Uji', 'slug' => 'film-uji', 'duration' => 90]);
    $studio = Studio::create(['name' => 'Studio Uji', 'capacity' => 20]);

    // Terjual rata-rata 5%, 25%, dan 60% selama empat hari kerja terakhir
    foreach (['12:00:00' => 1, '15:00:00' => 5, '19:00:00' => 12] as $time => $sold) {
        foreach (['2026-12-21', '2026-12-22', '2026-12-23', '2026-12-24', '2026-12-28', '2026-12-29'] as $date) {
            $show = Showtime::create([
                'movie_id' => $movie->id, 'studio_id' => $studio->id, 'show_date' => $date,
                'start_time' => $time, 'end_time' => '23:00:00', 'price' => 40000,
            ]);
            if ($date < '2026-12-25') {
                $booking = Booking::create(['user_id' => $this->viewer->id, 'showtime_id' => $show->id,
                    'booking_code' => "CNP-LAMA-{$show->id}", 'total_amount' => 40000 * $sold, 'status' => 'paid']);
                foreach (range(1, $sold) as $seat) {
                    $booking->tickets()->create(['seat_code' => 'A'.$seat, 'ticket_code' => "TKT-{$show->id}-{$seat}"]);
                }
            }
        }
    }
    $upcoming = fn (string $time) => Showtime::where('show_date', '2026-12-28')->where('start_time', $time)->sole();
    [$this->quiet, $this->medium, $this->busy] = [$upcoming('12:00:00'), $upcoming('15:00:00'), $upcoming('19:00:00')];
});

afterEach(fn () => MT_Tests::reset());

/** Kirim instruksi lewat formulir, lalu biarkan worker mengerjakannya dengan jawaban LLM ini. */
function runInstruction(mixed ...$script): AgentRun
{
    app()->instance(LlmClient::class, $llm = new FakeLlmClient(...$script));
    test()->actingAs(test()->admin);

    Livewire::test(Assistant::class)
        ->fillForm(['instruction' => 'Isi jadwal sepi minggu depan, diskon maksimal 30%.', 'period' => 'next_week', 'max_discount_percent' => 30])
        ->call('start')
        ->assertHasNoFormErrors();
    // Halaman tidak menunggu LLM; pekerjaannya baru dimulai oleh worker
    expect(AgentRun::latest('id')->first()->status)->toBe('queued')->and($llm->requests)->toBe([]);

    test()->artisan('queue:work', ['--once' => true])->assertSuccessful();

    return AgentRun::latest('id')->first();
}

/** @return array<int, mixed> Naskah LLM yang mengusulkan promo untuk kelompok A dan C */
function proposingScript(): array
{
    return [
        FakeLlmClient::toolCall('set_plan', ['steps' => ['Baca jadwal sepi', 'Usulkan promo']]),
        FakeLlmClient::toolCalls(['get_showtime_occupancy'], ['get_active_promos'], ['get_top_snacks', ['limit' => 3]]),
        // Angka dan jadwal kiriman LLM harus diabaikan
        FakeLlmClient::toolCall('propose_promo', ['group' => 'A', 'name' => 'Nonton Siang Hemat', 'reason' => 'Jam 12 biasanya kosong.',
            'discount_percent' => 90, 'quota' => 9999, 'showtime_ids' => [test()->busy->id]]),
        FakeLlmClient::toolCall('propose_promo', ['group' => 'C', 'name' => 'Sore Lebih Hemat', 'reason' => 'Jam 15 belum ramai.']),
        // Klaim LLM tidak boleh berpengaruh
        FakeLlmClient::text('Semua promo sudah aktif untuk penonton.'),
        FakeLlmClient::text('Dua usulan menunggu persetujuan.'),
    ];
}

/** Harga yang dilihat penonton sebelum membayar. */
function priceFor(Showtime $showtime, array $seats = ['B1', 'B2']): int
{
    test()->actingAs(test()->viewer);

    return test()->postJson(route('booking.calculate', $showtime), ['seats' => $seats])->assertOk()->json('total_amount');
}

function decideInPage(string $action, string $group): void
{
    test()->actingAs(test()->admin);
    $proposal = AgentProposal::latest('id')->get()->firstWhere('payload.group', $group);

    Livewire::test(Assistant::class)
        ->assertSee($proposal->payload['name'])
        ->callAction($action, arguments: ['proposal' => $proposal->id]);
}

test('instruksi admin berakhir sebagai harga baru di checkout, hanya setelah disetujui', function () {
    expect(priceFor($this->quiet))->toBe(80000);

    $run = runInstruction(...proposingScript());

    // Agen selesai dan mengusulkan, tetapi belum ada yang berubah untuk penonton
    expect($run->status)->toBe('completed')
        ->and($run->plan)->toHaveCount(2)
        ->and($run->proposals()->pluck('status')->all())->toBe(['pending', 'pending'])
        ->and(DB::table('promos')->count())->toBe(0)
        ->and(priceFor($this->quiet))->toBe(80000)
        ->and(priceFor($this->medium))->toBe(80000);

    decideInPage('approve', 'A');

    // Diskon 30% dari server, hanya di jadwal kelompok A
    expect(DB::table('promos')->count())->toBe(1)
        ->and(priceFor($this->quiet))->toBe(56000)
        ->and(priceFor($this->medium))->toBe(80000)
        ->and(priceFor($this->busy))->toBe(80000);
    // Potongannya berhenti di setara 4 tiket: 240.000 - 48.000, bukan 240.000 - 72.000
    expect(priceFor($this->quiet, ['B1', 'B2', 'B3', 'B4', 'B5', 'B6']))->toBe(192000);

    $this->postJson(route('booking.checkout', $this->quiet), ['seats' => ['B1', 'B2']])->assertOk()->assertJson(['snap_token' => 'token-uji']);

    $promo = DB::table('promos')->first();
    $booking = Booking::latest('id')->first();
    expect($booking->promo_id)->toBe($promo->id)
        ->and((int) $booking->discount_amount)->toBe(24000)
        ->and($booking->total_amount)->toBe(56000)
        ->and(MT_Tests::$lastHttpRequest['data_hash']['transaction_details']['gross_amount'])->toEqual(56000)
        ->and($promo->quota)->toBe(40);

    MT_Tests::$stubHttpStatus = 200;
    MT_Tests::$stubHttpResponse = json_encode(['status_code' => '200', 'transaction_status' => 'settlement',
        'order_id' => $booking->booking_code, 'transaction_id' => 'trx-uji', 'payment_type' => 'qris', 'gross_amount' => '56000.00']);
    $this->postJson('/midtrans/webhook', ['transaction_id' => 'trx-uji'])->assertOk();

    expect($booking->fresh()->status)->toBe('paid')
        ->and(DB::table('promos')->value('quota'))->toBe(39);
});

test('usulan yang ditolak tidak mengubah harga dan jadwalnya bisa diusulkan lagi', function () {
    runInstruction(...proposingScript());

    decideInPage('reject', 'A');
    decideInPage('approve', 'C');

    expect(DB::table('promos')->pluck('name')->all())->toBe(['Sore Lebih Hemat'])
        ->and(priceFor($this->quiet))->toBe(80000)
        ->and(priceFor($this->medium))->toBe(72000);

    $second = runInstruction(
        FakeLlmClient::toolCall('set_plan', ['steps' => ['Baca jadwal sepi', 'Usulkan promo']]),
        FakeLlmClient::toolCalls(['get_showtime_occupancy'], ['get_active_promos']),
        FakeLlmClient::toolCall('propose_promo', ['group' => 'C', 'name' => 'Sore Hemat Lagi', 'reason' => 'Coba lagi.']),
        FakeLlmClient::toolCall('propose_promo', ['group' => 'A', 'name' => 'Siang Lebih Murah', 'reason' => 'Masih kosong.']),
        FakeLlmClient::text('Satu usulan menunggu persetujuan.'),
    );

    // Kelompok C sudah punya promo, jadi hanya A yang diterima
    expect($second->steps()->where('tool', 'propose_promo')->orderBy('sequence')->pluck('status')->all())->toBe(['rejected', 'ok'])
        ->and($second->proposals()->get()->pluck('payload.group')->all())->toBe(['A']);

    decideInPage('approve', 'A');
    expect(priceFor($this->quiet))->toBe(56000);
});

test('usulan yang sudah tidak sesuai keadaan tidak mengubah harga walaupun disetujui', function () {
    runInstruction(...proposingScript());
    $this->quiet->update(['price' => 50000]);

    decideInPage('approve', 'A');

    expect(AgentProposal::orderBy('id')->first()->status)->toBe('failed')
        ->and(DB::table('promos')->count())->toBe(0)
        ->and(priceFor($this->quiet))->toBe(100000);
});

test('LLM yang mati di tengah jalan tidak meninggalkan usulan atau harga baru', function () {
    $down = fn () => LlmException::unavailable('Mati.');

    $run = runInstruction(...[...array_slice(proposingScript(), 0, 3), $down(), $down()]);

    expect($run->status)->toBe('failed')
        ->and($run->error_code)->toBe('llm_unavailable')
        ->and(AgentProposal::count())->toBe(0)
        ->and(DB::table('promos')->count())->toBe(0);

    // Admin tetap mendapat laporan jadwal sepi dari server
    Livewire::test(Assistant::class)->assertSee('Layanan AI tidak bisa dihubungi')->assertSee('Film Uji');
    expect(priceFor($this->quiet))->toBe(80000);
});
