<?php

use App\Filament\Pages\Assistant;
use App\Jobs\RunAgent;
use App\Models\AgentRun;
use App\Models\User;
use App\Services\Agent\AgentRunner;
use App\Services\Agent\LlmClient;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\FakeLlmClient;

beforeEach(function () {
    Queue::fake();
    $this->travelTo(now()->setDate(2026, 12, 25)->setTime(12, 0));
    config([
        'agent.enabled' => true,
        'agent.discount_tiers' => '10:30,20:20,30:10',
        'agent.max_discount_percent' => 30,
        'agent.run_limit' => 5,
        'agent.daily_token_limit' => 1000,
    ]);

    $this->admin = User::factory()->create(['role' => 'admin']);
    $this->actingAs($this->admin);
    $this->llm = new FakeLlmClient(
        FakeLlmClient::toolCall('set_plan', ['steps' => ['Baca jadwal', 'Tulis ringkasan']]),
        FakeLlmClient::toolCall('get_showtime_occupancy'),
        FakeLlmClient::text('Selesai.'),
    );
    $this->app->instance(LlmClient::class, $this->llm);
});

/** @param string|null $age Umur run, misalnya "3 minutes" */
function limitedRun(array $values = [], ?string $age = null): AgentRun
{
    $run = new AgentRun($values + [
        'user_id' => test()->admin->id,
        'instruction' => 'Isi jadwal sepi minggu depan.',
        'date_from' => '2026-12-28',
        'date_to' => '2027-01-03',
        'max_discount_percent' => 30,
    ]);
    $run->created_at = $age === null ? now() : now()->sub($age);
    $run->save();

    return $run;
}

function submitLimited(): Testable
{
    return Livewire::test(Assistant::class)->fillForm(['instruction' => 'Isi jadwal sepi minggu depan.'])->call('start');
}

test('run yang macet lebih dari 6 menit ditandai gagal saat halaman dibuka', function (string $status, ?int $startedSecondsAgo, string $text) {
    $run = limitedRun(['status' => $status, 'started_at' => $startedSecondsAgo ? now()->subSeconds($startedSecondsAgo) : null], '361 seconds');

    Livewire::test(Assistant::class)
        ->assertSeeInOrder(['Gagal', $text, 'Laporan cadangan tanpa AI'])
        ->assertDontSeeHtml('wire:poll');

    expect($run->fresh()->status)->toBe('failed')->and($run->fresh()->error_code)->toBe('worker_timeout');
})->with([
    'belum dikerjakan' => ['queued', null, 'Antrean di server tidak berjalan'],
    'berhenti di tengah' => ['running', 361, 'terhenti di server sebelum selesai'],
]);

test('run yang masih wajar tidak ditandai gagal', function (string $status, string $age, ?int $startedSecondsAgo) {
    $run = limitedRun(['status' => $status, 'started_at' => $startedSecondsAgo ? now()->subSeconds($startedSecondsAgo) : null], $age);

    Livewire::test(Assistant::class)->assertSeeHtml('wire:poll');

    expect($run->fresh()->status)->toBe($status);
})->with([
    'menunggu 6 menit' => ['queued', '360 seconds', null],
    // Waktu menunggu giliran tidak mengurangi waktu kerjanya
    'lama menunggu lalu bekerja' => ['running', '600 seconds', 270],
]);

test('run lama yang sudah selesai tidak berubah', function (string $status) {
    $run = limitedRun(['status' => $status, 'started_at' => now()->subHour(), 'error_code' => null], '1 hour');

    Livewire::test(Assistant::class)->assertOk();

    expect($run->fresh()->status)->toBe($status)->and($run->fresh()->error_code)->toBeNull();
})->with(['completed', 'failed']);

test('run macet tidak menghalangi instruksi baru dan tidak dikerjakan saat worker hidup lagi', function () {
    $stuck = limitedRun(age: '7 minutes');

    submitLimited()->assertHasNoFormErrors();
    expect(AgentRun::count())->toBe(2);
    Queue::assertPushed(RunAgent::class, 1);

    app(AgentRunner::class)->run($stuck);
    expect($stuck->fresh()->status)->toBe('failed')->and($this->llm->checks)->toBe([])->and($this->llm->requests)->toBe([]);
});

test('admin dibatasi 5 instruksi per 10 menit', function () {
    foreach (['9 minutes', '4 minutes', '3 minutes', '2 minutes', '1 minute'] as $age) {
        limitedRun(['status' => 'completed'], $age);
    }

    submitLimited()->assertNotified('Terlalu banyak instruksi');
    expect(AgentRun::count())->toBe(5);
    Queue::assertNothingPushed();

    $this->travel(61)->seconds();
    submitLimited();
    expect(AgentRun::count())->toBe(6);
});

test('batas instruksi dihitung per admin dan bisa diubah', function () {
    limitedRun(['status' => 'completed']);
    limitedRun(['status' => 'completed', 'user_id' => User::factory()->create(['role' => 'admin'])->id]);

    config(['agent.run_limit' => 2]);
    submitLimited();
    expect(AgentRun::count())->toBe(3);

    AgentRun::query()->update(['status' => 'completed']);
    submitLimited()->assertNotified('Terlalu banyak instruksi');
    expect(AgentRun::count())->toBe(3);
});

test('run ditolak sebelum memanggil LLM bila batas token hari ini habis', function (int $limit, int $prompt, int $completion) {
    config(['agent.daily_token_limit' => $limit]);
    limitedRun(['status' => 'failed', 'user_id' => null, 'prompt_tokens' => $prompt, 'completion_tokens' => $completion], '11 hours');
    $run = limitedRun();

    app(AgentRunner::class)->run($run);

    expect($run->fresh()->status)->toBe('failed')
        ->and($run->fresh()->error_code)->toBe('budget_exceeded')
        ->and($this->llm->checks)->toBe([])
        ->and($this->llm->requests)->toBe([]);
    Livewire::test(Assistant::class)->assertSeeInOrder(['Batas pemakaian AI hari ini sudah habis', 'Laporan cadangan tanpa AI']);
})->with([
    'tepat di batas' => [1000, 900, 100],
    'melewati batas' => [1000, 5000, 100],
    'batas nol' => [0, 0, 0],
]);

test('run tetap berjalan selama batas token belum tercapai', function (string $age, int $tokens) {
    limitedRun(['status' => 'completed', 'prompt_tokens' => $tokens], $age);
    $run = limitedRun();

    app(AgentRunner::class)->run($run);

    expect($run->fresh()->status)->toBe('completed');
})->with([
    'masih tersisa' => ['1 hour', 999],
    'habis kemarin' => ['721 minutes', 5000],
]);
