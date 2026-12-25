<?php

use App\Models\AgentProposal;
use App\Models\AgentRun;
use App\Models\AgentStep;
use App\Models\Promo;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->run = AgentRun::create([
        'user_id' => $this->admin->id,
        'instruction' => 'Isi jadwal sepi minggu depan, diskon maksimal 30%.',
        'date_from' => '2026-12-28',
        'date_to' => '2027-01-03',
        'max_discount_percent' => 30,
    ]);
});

function agentStep(AgentRun $run, int $sequence, array $values = []): AgentStep
{
    return $run->steps()->create($values + [
        'sequence' => $sequence,
        'tool' => 'get_active_promos',
        'arguments' => [],
        'result' => ['promos' => []],
        'status' => AgentStep::OK,
        'duration_ms' => 12,
    ]);
}

function agentProposal(AgentRun $run, array $values = []): AgentProposal
{
    return $run->proposals()->create($values + [
        'type' => AgentProposal::TYPE_PROMO,
        'payload' => ['name' => 'Promo Uji', 'discount_value' => 30, 'showtime_ids' => [3, 1, 2]],
        'evidence' => ['showtimes' => [['id' => 3, 'baseline' => 8.5]]],
        'reason' => 'Slot ini biasanya sepi.',
        'expires_at' => now()->addHours(48),
    ]);
}

test('run baru menunggu giliran dan isinya terbaca dengan tipe yang benar', function () {
    // Nilai bawaan harus sudah ada di model tanpa membaca ulang basis data
    expect($this->run->status)->toBe('queued')
        ->and($this->run->prompt_tokens)->toBe(0)
        ->and($this->run->completion_tokens)->toBe(0);

    $this->run->update([
        'status' => AgentRun::COMPLETED,
        'plan' => ['Baca jadwal', 'Usulkan promo'],
        'coverage' => ['proposed' => [1], 'missed' => []],
        'started_at' => now()->subSeconds(20),
        'finished_at' => now(),
    ]);
    $run = $this->run->fresh();

    expect($run->plan)->toBe(['Baca jadwal', 'Usulkan promo'])
        ->and($run->coverage)->toBe(['proposed' => [1], 'missed' => []])
        ->and($run->date_from->toDateString())->toBe('2026-12-28')
        ->and($run->date_to->toDateString())->toBe('2027-01-03')
        ->and($run->max_discount_percent)->toBe(30)
        ->and((int) $run->started_at->diffInSeconds($run->finished_at))->toBe(20)
        ->and($run->user->is($this->admin))->toBeTrue();
});

test('langkah terbaca sesuai urutan, bukan waktu disimpan', function () {
    agentStep($this->run, 2);
    agentStep($this->run, 1, ['tool' => 'set_plan']);
    // Argumen dari LLM bisa saja tidak terbaca sama sekali
    agentStep($this->run, 3, ['arguments' => null, 'result' => null, 'status' => AgentStep::REJECTED]);

    expect($this->run->steps->pluck('sequence')->all())->toBe([1, 2, 3])
        ->and($this->run->steps[1]->result)->toBe(['promos' => []])
        ->and($this->run->steps[2]->arguments)->toBeNull();
});

test('nomor langkah unik di dalam satu run', function () {
    agentStep($this->run, 1);
    agentStep(AgentRun::create($this->run->only(['instruction', 'date_from', 'date_to', 'max_discount_percent'])), 1);

    expect(fn () => agentStep($this->run, 1))->toThrow(UniqueConstraintViolationException::class);
});

test('usulan baru menunggu keputusan dan bisa dihubungkan ke promo hasilnya', function () {
    $proposal = agentProposal($this->run);

    expect($proposal->status)->toBe('pending')->and($proposal->fresh()->result)->toBeNull();

    $promo = Promo::create([
        'name' => 'Promo Uji',
        'discount_type' => 'percentage',
        'discount_value' => 30,
        'start_date' => now(),
        'end_date' => now()->addWeek(),
    ]);
    $proposal->result()->associate($promo);
    $proposal->fill(['status' => AgentProposal::EXECUTED, 'decided_by' => $this->admin->id, 'decided_at' => now()])->save();
    $proposal = $proposal->fresh();

    expect($proposal->result->is($promo))->toBeTrue()
        ->and($proposal->decidedBy->is($this->admin))->toBeTrue()
        ->and($proposal->run->is($this->run))->toBeTrue()
        ->and($proposal->payload['showtime_ids'])->toBe([3, 1, 2])
        ->and($proposal->expires_at->isFuture())->toBeTrue();
});

test('isi dan bukti usulan tidak bisa diubah setelah dibuat', function (string $column) {
    $proposal = agentProposal($this->run)->fresh();
    $before = $proposal->$column;

    expect(fn () => $proposal->update([$column => ['discount_value' => 90]]))->toThrow(LogicException::class)
        ->and($proposal->fresh()->$column)->toBe($before);
})->with(['payload', 'evidence']);

test('menghapus akun admin tidak menghapus riwayat agen', function () {
    $proposal = agentProposal($this->run, ['decided_by' => $this->admin->id]);

    $this->admin->delete();

    expect($this->run->fresh()->user_id)->toBeNull()
        ->and($proposal->fresh()->decided_by)->toBeNull();
});

test('langkah dan usulan ikut terhapus bersama run-nya', function () {
    agentStep($this->run, 1);
    agentProposal($this->run);

    $this->run->delete();

    expect(AgentStep::count())->toBe(0)->and(AgentProposal::count())->toBe(0);
});
