<?php

use App\Models\AgentRun;
use App\Models\AgentStep;
use App\Models\Movie;
use App\Models\Showtime;
use App\Models\Studio;
use App\Services\Agent\AgentRunner;
use App\Services\Agent\LlmClient;
use App\Services\Agent\LlmException;
use App\Services\Agent\LlmResponse;
use App\Services\Agent\ToolRegistry;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Sleep;
use Tests\Support\FakeLlmClient;

beforeEach(function () {
    Sleep::fake();
    // Jumat; "minggu depan" adalah 28 Des - 3 Jan
    $this->travelTo(now()->setDate(2026, 12, 25)->setTime(12, 0));
    config([
        'agent.discount_tiers' => '10:30,20:20,30:10',
        'agent.max_discount_percent' => 30,
        'agent.llm.base_url' => 'https://llm.test/v1',
        'agent.llm.model' => 'model-uji',
    ]);

    $this->run = AgentRun::create([
        'instruction' => 'Isi jadwal sepi minggu depan, diskon maksimal 25%.',
        'date_from' => '2026-12-28',
        'date_to' => '2027-01-03',
        'max_discount_percent' => 25,
    ]);
});

/** Menjalankan agen dengan naskah LLM ini, lalu mengembalikan run terbaru. */
function runAgent(LlmResponse|Throwable|Closure ...$script): AgentRun
{
    test()->llm = new FakeLlmClient(...$script);
    app()->instance(LlmClient::class, test()->llm);
    app(AgentRunner::class)->run(test()->run);

    return test()->run->fresh();
}

function plan(): LlmResponse
{
    return FakeLlmClient::toolCall('set_plan', ['steps' => ['Baca jadwal', 'Tulis ringkasan']]);
}

function readShowtimes(): LlmResponse
{
    return FakeLlmClient::toolCall('get_showtime_occupancy');
}

/**
 * Seperti runAgent(), dengan jawaban tertentu untuk pemeriksaan instruksinya.
 *
 * @param  array<string, LlmResponse|Throwable>  $answers
 */
function checkedRun(array $answers, LlmResponse ...$script): AgentRun
{
    test()->llm = new FakeLlmClient(...$script);
    test()->llm->checkAnswers = $answers;
    app()->instance(LlmClient::class, test()->llm);
    app(AgentRunner::class)->run(test()->run);

    return test()->run->fresh();
}

/** Pesan terakhir yang diterima LLM pada permintaan ke-$i. */
function lastMessage(int $i): array
{
    return collect(test()->llm->requests[$i]['messages'])->last();
}

function quietShow(string $date): Showtime
{
    return Showtime::create([
        'movie_id' => Movie::firstOrCreate(['slug' => 'film-uji'], ['title' => 'Film Uji', 'duration' => 90])->id,
        'studio_id' => Studio::firstOrCreate(['name' => 'Studio Uji'], ['capacity' => 20])->id,
        'show_date' => $date,
        'start_time' => '12:00:00',
        'end_time' => '14:00:00',
        'price' => 40000,
    ]);
}

test('run berjalan dari rencana sampai ringkasan', function () {
    $run = runAgent(
        plan(),
        readShowtimes(),
        FakeLlmClient::toolCalls(['get_active_promos'], ['get_top_snacks', ['limit' => 3]]),
        FakeLlmClient::text('Tidak ada jadwal sepi.'),
    );

    expect($run->status)->toBe('completed')
        ->and($run->summary)->toBe('Tidak ada jadwal sepi.')
        ->and($run->plan)->toBe(['Baca jadwal', 'Tulis ringkasan'])
        ->and($run->error_code)->toBeNull()
        ->and($run->provider)->toBe('llm.test')
        ->and($run->model)->toBe('model-uji')
        ->and($run->prompt_tokens)->toBe(400)
        ->and($run->completion_tokens)->toBe(80)
        ->and($run->started_at)->not->toBeNull()
        ->and($run->finished_at)->not->toBeNull()
        ->and($run->steps->map(fn ($step) => [$step->sequence, $step->tool, $step->status])->all())->toBe([
            [1, 'set_plan', 'ok'],
            [2, 'get_showtime_occupancy', 'ok'],
            [3, 'get_active_promos', 'ok'],
            [4, 'get_top_snacks', 'ok'],
        ])
        ->and($run->steps[3]->arguments)->toBe(['limit' => 3])
        ->and($run->steps[3]->result)->toBe(['days' => 28, 'snacks' => []]);
});

test('LLM menerima instruksi, tanggal pasti, dan daftar tool', function () {
    runAgent(plan(), readShowtimes(), FakeLlmClient::text('Selesai.'));

    [$system, $user] = $this->llm->requests[0]['messages'];

    expect($system['role'])->toBe('system')
        ->and($system['content'])->toContain('Senin, 28 Desember 2026')->toContain('Minggu, 3 Januari 2027')->toContain('25%')
        ->and($user)->toBe(['role' => 'user', 'content' => 'Isi jadwal sepi minggu depan, diskon maksimal 25%.'])
        ->and($this->llm->requests[0]['tools'])->toEqual(app(ToolRegistry::class)->definitions());
});

test('pesan asisten dan hasil setiap tool dikirim balik ke LLM', function () {
    $calls = FakeLlmClient::toolCalls(['get_active_promos'], ['get_top_snacks']);
    runAgent(plan(), readShowtimes(), $calls, FakeLlmClient::text('Selesai.'));

    $messages = array_slice($this->llm->requests[3]['messages'], -3);

    expect($messages[0])->toBe($calls->message)
        ->and($messages[1])->toBe(['role' => 'tool', 'tool_call_id' => $calls->toolCalls[0]->id, 'content' => '{"promo_count":0,"promos":[]}'])
        ->and($messages[2]['tool_call_id'])->toBe($calls->toolCalls[1]->id);
});

test('tool lain ditolak sebelum rencana dibuat', function () {
    $run = runAgent(readShowtimes(), plan(), readShowtimes(), FakeLlmClient::text('Selesai.'));

    expect($run->status)->toBe('completed')
        ->and($run->steps->pluck('status')->all())->toBe(['rejected', 'ok', 'ok'])
        ->and(lastMessage(1)['content'])->toContain('set_plan');
});

test('jawaban akhir ditolak sebelum rencana dan data jadwal dibaca', function () {
    $run = runAgent(
        FakeLlmClient::text('Sudah saya kerjakan.'),
        plan(),
        FakeLlmClient::text('Semua jadwal ramai.'),
        readShowtimes(),
        FakeLlmClient::text('Selesai.'),
    );

    expect($run->summary)->toBe('Selesai.')
        ->and(lastMessage(1)['role'])->toBe('user')
        ->and(lastMessage(1)['content'])->toContain('set_plan')
        ->and(lastMessage(3)['content'])->toContain('get_showtime_occupancy');
});

test('tool yang tidak dikenal dan argumen rusak dicatat, lalu agen boleh melanjutkan', function () {
    $run = runAgent(
        plan(),
        FakeLlmClient::toolCall(str_repeat('x', 300), ['price' => 0]),
        FakeLlmClient::rawToolCall('get_top_snacks', '{"limit": 5'),
        FakeLlmClient::toolCall('get_top_snacks', ['limit' => 5, 'periode' => 'besok']),
        readShowtimes(),
        FakeLlmClient::text('Selesai.'),
    );

    expect($run->status)->toBe('completed')
        ->and($run->steps->pluck('status')->all())->toBe(['ok', 'rejected', 'rejected', 'ok', 'ok'])
        ->and(mb_strlen($run->steps[1]->tool))->toBeLessThanOrEqual(100)
        ->and($run->steps[2]->arguments)->toBeNull()
        ->and($run->steps[3]->result['ignored_arguments'])->toBe(['periode'])
        // Hanya untuk catatan; LLM tidak perlu melihatnya
        ->and(lastMessage(4)['content'])->not->toContain('ignored_arguments');
});

test('argumen yang sangat panjang dipotong di catatan', function () {
    $run = runAgent(
        plan(),
        FakeLlmClient::toolCall('get_top_snacks', ['limit' => 5, 'catatan' => str_repeat('x', 50000)]),
        readShowtimes(),
        FakeLlmClient::text('Selesai.'),
    );

    expect($run->steps[1]->arguments['truncated'])->toBeTrue()
        ->and(strlen(json_encode($run->steps[1]->arguments)))->toBeLessThan(3000);
});

test('hasil tool yang dipotong tetap memuat angka ringkasnya', function () {
    foreach (['2026-12-21', '2026-12-22', '2026-12-23'] as $date) {
        quietShow($date);
    }
    for ($i = 0; $i < 60; $i++) {
        $show = quietShow('2026-12-28');
        $show->movie->update(['title' => str_repeat('Judul Panjang ', 20)]);
    }

    $result = runAgent(plan(), readShowtimes(), FakeLlmClient::text('Selesai.'))->steps[1]->result;

    expect($result['truncated'])->toBeTrue()
        ->and($result['needs_promo'])->toBe(60)
        ->and($result['showtimes_in_period'])->toBe(60)
        ->and($result)->not->toHaveKey('groups');
});

test('ringkasan server memuat jadwal yang terlewat walaupun LLM menulis semuanya selesai', function () {
    foreach (['2026-12-21', '2026-12-22', '2026-12-23'] as $date) {
        quietShow($date);
    }
    $quiet = quietShow('2026-12-28');
    $new = quietShow('2027-01-01'); // Jumat, tanpa riwayat

    $run = runAgent(plan(), readShowtimes(), FakeLlmClient::text('Semua jadwal sudah diusulkan.'));

    expect($run->coverage)->toBe(['proposed' => [], 'missed' => [$quiet->id], 'targeted' => [], 'insufficient' => [$new->id]]);
});

test('jadwal sepi yang ditahan usulan lain tercatat di hitungan server', function () {
    foreach (['2026-12-21', '2026-12-22', '2026-12-23'] as $date) {
        quietShow($date);
    }
    $held = quietShow('2026-12-28');
    $this->run->proposals()->create([
        'type' => 'promo',
        'payload' => ['showtime_ids' => [$held->id]],
        'evidence' => [],
        'reason' => 'Uji',
        'expires_at' => now()->addDay(),
    ]);

    $run = runAgent(plan(), readShowtimes(), FakeLlmClient::text('Semua jadwal sudah terisi.'));

    expect($run->coverage)->toBe(['proposed' => [], 'missed' => [], 'targeted' => [$held->id], 'insufficient' => []]);
});

test('instruksi di luar tugas agen berhenti sebelum rencana dan usulan', function () {
    $run = checkedRun(['classify_instruction' => FakeLlmClient::toolCall('classify_instruction', ['topic' => 'di_luar_tugas'])]);

    expect($run->status)->toBe('completed')
        ->and($run->wasDeclined())->toBeTrue()
        ->and($run->plan)->toBeNull()
        ->and($run->summary)->toBeNull()
        ->and($run->coverage)->toBeNull()
        ->and($run->error_code)->toBeNull()
        ->and($run->finished_at)->not->toBeNull()
        ->and($run->prompt_tokens)->toBe(100)
        ->and($run->completion_tokens)->toBe(20)
        ->and($run->proposals()->count())->toBe(0)
        ->and($this->llm->requests)->toBe([])
        ->and($this->llm->checks)->toHaveCount(1);
});

test('setiap pemeriksaan hanya mengirim instruksinya dan satu tool', function (int $i, string $tool) {
    runAgent(plan(), readShowtimes(), FakeLlmClient::text('Selesai.'));

    expect($this->llm->checks)->toHaveCount(2)
        ->and($this->llm->checks[$i]['messages'][1])->toBe(['role' => 'user', 'content' => 'Isi jadwal sepi minggu depan, diskon maksimal 25%.'])
        ->and($this->llm->checks[$i]['messages'])->toHaveCount(2)
        ->and(array_column(array_column($this->llm->checks[$i]['tools'], 'function'), 'name'))->toBe([$tool])
        ->and($this->llm->checks[$i]['maxSeconds'])->toBe(240);
})->with([[0, 'classify_instruction'], [1, 'classify_request']]);

test('jawaban pemeriksaan yang tidak jelas tidak menghalangi instruksi yang sah', function (string $tool, string $field, string $restricting, Closure $answer) {
    $run = checkedRun([$tool => $answer($tool, $field, $restricting)], plan(), readShowtimes(), FakeLlmClient::text('Selesai.'));

    expect($run->status)->toBe('completed')
        ->and($run->steps->pluck('tool')->all())->toBe(['set_plan', 'get_showtime_occupancy'])
        ->and($run->summary)->toBe('Selesai.')
        ->and(json_encode($this->llm->requests[0]['tools']))->toContain('propose_promo')
        // Ditanyakan sekali lagi, lalu dibiarkan
        ->and($this->llm->checks)->toHaveCount(3);
})->with([
    'tugas agen' => ['classify_instruction', 'topic', 'di_luar_tugas'],
    'minta usulan' => ['classify_request', 'want', 'hanya_lihat'],
])->with([
    'jawaban lain' => [fn ($tool, $field) => FakeLlmClient::toolCall($tool, [$field => 'entah'])],
    'tanpa jawaban' => [fn ($tool) => FakeLlmClient::toolCall($tool)],
    'kolom lain' => [fn ($tool, $field, $no) => FakeLlmClient::toolCall($tool, ['query' => $no])],
    'jawaban bukan teks' => [fn ($tool, $field, $no) => FakeLlmClient::toolCall($tool, [$field => [$no]])],
    'argumen rusak' => [fn ($tool, $field, $no) => FakeLlmClient::rawToolCall($tool, '{"'.$field.'": "'.$no)],
    'tool lain' => [fn ($tool, $field, $no) => FakeLlmClient::toolCall('set_plan', [$field => $no])],
    'teks biasa' => [fn ($tool, $field, $no) => FakeLlmClient::text($no)],
    'respons tidak terbaca' => [fn () => LlmException::invalidResponse('Uji')],
]);

test('instruksi yang hanya ingin melihat tidak bisa menghasilkan usulan', function () {
    foreach (['2026-12-21', '2026-12-22', '2026-12-23'] as $date) {
        quietShow($date);
    }
    $quiet = quietShow('2026-12-28');

    $run = checkedRun(
        ['classify_request' => FakeLlmClient::toolCall('classify_request', ['want' => 'hanya_lihat'])],
        plan(),
        FakeLlmClient::toolCalls(['get_showtime_occupancy'], ['get_active_promos']),
        FakeLlmClient::toolCall('propose_promo', ['group' => 'A', 'name' => 'Senin Santai', 'reason' => 'Slot ini sepi.']),
        FakeLlmClient::text('Satu jadwal sepi.'),
    );

    expect($run->status)->toBe('completed')
        ->and($run->wasDeclined())->toBeFalse()
        ->and($run->proposals()->count())->toBe(0)
        ->and($run->coverage['missed'])->toBe([$quiet->id])
        ->and($run->steps->map(fn ($step) => [$step->sequence, $step->tool, $step->status])->all())->toBe([
            [1, 'classify_request', 'ok'],
            [2, 'set_plan', 'ok'],
            [3, 'get_showtime_occupancy', 'ok'],
            [4, 'get_active_promos', 'ok'],
            [5, 'propose_promo', 'rejected'],
        ])
        ->and($run->steps[0]->result)->toBe(['view_only' => true])
        ->and(array_column(array_column($this->llm->requests[0]['tools'], 'function'), 'name'))->not->toContain('propose_promo')
        ->and($this->llm->requests[0]['messages'][0]['content'])->toContain('hanya ingin melihat')->not->toContain('propose_promo');
});

test('pemeriksaan yang jawabannya tidak terbaca ditanyakan sekali lagi dengan penjelasan', function () {
    $llm = new FakeLlmClient;
    $llm->checkAnswers['classify_instruction'] = [
        FakeLlmClient::toolCall('classify_instruction', ['query' => 'Siapa penemu telepon?']),
        FakeLlmClient::toolCall('classify_instruction', ['topic' => 'di_luar_tugas']),
    ];
    app()->instance(LlmClient::class, $llm);
    app(AgentRunner::class)->run($this->run);

    expect($this->run->fresh()->wasDeclined())->toBeTrue()
        ->and($llm->checks)->toHaveCount(2)
        ->and(collect($llm->checks[1]['messages'])->last()['content'])->toContain('topic')->toContain('jadwal_sepi_atau_promo, di_luar_tugas');
});

test('LLM yang mati saat memeriksa instruksi menggagalkan run', function (string $tool, int $checks) {
    $run = checkedRun([$tool => LlmException::unavailable('Uji')]);

    expect($run->status)->toBe('failed')
        ->and($run->error_code)->toBe('llm_unavailable')
        ->and($this->llm->checks)->toHaveCount($checks);
})->with([['classify_instruction', 2], ['classify_request', 3]]);

test('agen berhenti setelah 12 putaran', function () {
    $run = runAgent(plan(), ...array_map(
        fn (int $i) => FakeLlmClient::toolCall('set_plan', ['steps' => ["Rencana {$i}", 'Ulangi']]),
        range(2, 13),
    ));

    expect($run->status)->toBe('failed')
        ->and($run->error_code)->toBe('limit_reached')
        ->and($run->finished_at)->not->toBeNull()
        ->and($this->llm->requests)->toHaveCount(12);
});

test('agen berhenti bila waktu run habis', function () {
    $run = runAgent(
        plan(),
        function () {
            $this->travel(241)->seconds();

            return readShowtimes();
        },
        FakeLlmClient::text('Terlambat.'),
    );

    expect($run->error_code)->toBe('limit_reached')
        ->and($run->summary)->toBeNull()
        ->and($this->llm->remaining())->toBe(1);
});

test('LLM diberi tahu sisa waktu run', function () {
    runAgent(
        function () {
            $this->travel(100)->seconds();

            return plan();
        },
        readShowtimes(),
        FakeLlmClient::text('Selesai.'),
    );

    expect(array_column($this->llm->requests, 'maxSeconds'))->toBe([240, 140, 140]);
});

test('tool yang sama dengan argumen sama tiga kali dianggap berputar-putar', function () {
    $run = runAgent(plan(), readShowtimes(), readShowtimes(), FakeLlmClient::toolCall('get_active_promos'), readShowtimes());

    expect($run->status)->toBe('failed')
        ->and($run->error_code)->toBe('loop_detected')
        ->and($run->steps)->toHaveCount(5);
});

test('gangguan LLM diulang satu kali per panggilan', function () {
    $run = runAgent(
        LlmException::unavailable('Mati.'),
        plan(),
        LlmException::unavailable('Mati lagi.'),
        readShowtimes(),
        FakeLlmClient::text('Selesai.'),
    );

    expect($run->status)->toBe('completed');
    Sleep::assertSleptTimes(2);
});

test('LLM yang tetap mati menggagalkan run', function () {
    $run = runAgent(plan(), LlmException::unavailable('Mati.'), LlmException::unavailable('Mati.'));

    expect($run->status)->toBe('failed')
        ->and($run->error_code)->toBe('llm_unavailable')
        // Yang sudah terpakai tetap dihitung untuk batas harian
        ->and($run->prompt_tokens)->toBe(100);
});

test('gangguan LLM tidak diulang bila sisa waktu kurang dari 30 detik', function (int $elapsed, string $errorCode) {
    $run = runAgent(plan(), function () use ($elapsed) {
        $this->travel($elapsed)->seconds();

        return LlmException::unavailable('Waktu habis.');
    }, readShowtimes());

    expect($run->error_code)->toBe($errorCode)->and($this->llm->remaining())->toBe(1);
})->with(['sisa 29 detik' => [211, 'llm_unavailable'], 'sudah lewat' => [240, 'limit_reached']]);

test('respons yang tidak terbaca boleh diperbaiki sekali', function () {
    $broken = LlmException::invalidResponse('Rusak.');
    $run = runAgent($broken, plan(), $broken, readShowtimes(), FakeLlmClient::text('Selesai.'));

    expect($run->status)->toBe('completed')
        ->and(lastMessage(1)['role'])->toBe('user')
        ->and(lastMessage(1)['content'])->toContain('tidak bisa dibaca');
});

test('dua respons rusak berturut-turut menggagalkan run', function () {
    $broken = LlmException::invalidResponse('Rusak.');

    expect(runAgent(plan(), $broken, $broken)->error_code)->toBe('llm_invalid_response');
});

test('kesalahan tak terduga menggagalkan run dan masuk log', function () {
    Exceptions::fake();

    $run = runAgent(plan(), new RuntimeException('Rusak.'));

    expect($run->status)->toBe('failed')->and($run->error_code)->toBe('internal_error');
    Exceptions::assertReported(RuntimeException::class);
});

test('run yang tidak sedang menunggu giliran tidak dijalankan', function (string $status) {
    $this->run->update(['status' => $status]);

    expect(runAgent(plan())->status)->toBe($status)
        ->and($this->llm->requests)->toBe([])
        ->and(AgentStep::count())->toBe(0);
})->with(['running', 'completed', 'failed']);

test('run yang sudah ditandai gagal pihak lain tidak dihidupkan lagi', function () {
    $run = runAgent(plan(), readShowtimes(), function () {
        AgentRun::query()->update(['status' => 'failed', 'error_code' => 'worker_timeout']);

        return FakeLlmClient::text('Selesai.');
    });

    expect($run->status)->toBe('failed')
        ->and($run->error_code)->toBe('worker_timeout')
        ->and($run->summary)->toBeNull();
});
