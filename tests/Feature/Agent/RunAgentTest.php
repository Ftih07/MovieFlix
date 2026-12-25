<?php

use App\Jobs\RunAgent;
use App\Models\AgentRun;
use App\Services\Agent\AgentRunner;
use App\Services\Agent\LlmClient;
use Illuminate\Queue\TimeoutExceededException;
use Illuminate\Support\Facades\DB;
use Tests\Support\FakeLlmClient;

beforeEach(function () {
    config(['queue.default' => 'database']);
    $this->run = AgentRun::create([
        'instruction' => 'Isi jadwal sepi minggu depan.',
        'date_from' => now()->addDays(3)->toDateString(),
        'date_to' => now()->addDays(9)->toDateString(),
        'max_discount_percent' => 30,
    ]);
    $this->llm = new FakeLlmClient(
        FakeLlmClient::toolCall('set_plan', ['steps' => ['Baca jadwal', 'Tulis ringkasan']]),
        FakeLlmClient::toolCall('get_showtime_occupancy'),
        FakeLlmClient::text('Selesai.'),
    );
    $this->app->instance(LlmClient::class, $this->llm);
});

test('run menunggu giliran sampai worker mengerjakannya', function () {
    RunAgent::dispatch($this->run);

    expect($this->run->fresh()->status)->toBe('queued')->and($this->llm->requests)->toBe([]);

    $this->artisan('queue:work', ['--once' => true])->assertSuccessful();

    expect($this->run->fresh()->status)->toBe('completed')
        ->and($this->run->fresh()->summary)->toBe('Selesai.')
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0);
});

test('job hanya dicoba sekali dan langsung gagal bila kehabisan waktu', function () {
    RunAgent::dispatch($this->run);
    $payload = json_decode(DB::table('jobs')->value('payload'), true);

    expect($payload['maxTries'])->toBe(1)
        ->and($payload['timeout'])->toBe(270)
        ->and($payload['failOnTimeout'])->toBeTrue();
});

test('urutan batas waktu mencegah satu run dikerjakan dua worker', function () {
    preg_match('/queue:listen [^"]*--timeout=(\d+)/', file_get_contents(base_path('composer.json')), $listen);
    $job = (new RunAgent($this->run))->timeout;

    // Run berhenti sendiri, lalu job, lalu worker lokal, dan terakhir job boleh diambil worker lain
    expect(AgentRunner::MAX_SECONDS)->toBeLessThan($job)
        ->and($job)->toBeLessThan((int) ($listen[1] ?? 60))
        ->and($job)->toBeLessThan(config('queue.connections.database.retry_after'));
});

test('run ditandai gagal bila worker dihentikan', function (string $status) {
    $this->run->update(['status' => $status]);

    (new RunAgent($this->run))->failed(new TimeoutExceededException);

    expect($this->run->fresh()->status)->toBe('failed')
        ->and($this->run->fresh()->error_code)->toBe('worker_timeout')
        ->and($this->run->fresh()->finished_at)->not->toBeNull();
})->with(['queued', 'running']);

test('run yang sudah selesai tidak berubah walaupun job-nya gagal', function (string $status) {
    $this->run->update(['status' => $status, 'error_code' => null]);

    (new RunAgent($this->run))->failed(null);

    expect($this->run->fresh()->status)->toBe($status)->and($this->run->fresh()->error_code)->toBeNull();
})->with(['completed', 'failed']);

test('job untuk run yang sudah dihapus dibuang tanpa kesalahan', function () {
    RunAgent::dispatch($this->run);
    $this->run->delete();

    $this->artisan('queue:work', ['--once' => true])->assertSuccessful();

    expect(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0)
        ->and($this->llm->requests)->toBe([]);
});
