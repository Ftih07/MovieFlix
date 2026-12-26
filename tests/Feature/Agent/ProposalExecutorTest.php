<?php

use App\Models\AgentProposal;
use App\Models\AgentRun;
use App\Models\Booking;
use App\Models\Movie;
use App\Models\Promo;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;
use App\Services\Agent\ProposalExecutor;
use App\Services\PromoService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 12, 25)->setTime(12, 0));
    config(['agent.discount_tiers' => '10:30,20:20,30:10', 'agent.max_discount_percent' => 30]);

    $this->admin = User::factory()->create(['role' => 'admin']);
    $this->movie = Movie::create(['title' => 'Film Uji', 'slug' => 'film-uji', 'duration' => 90]);
    $this->studio = Studio::create(['name' => 'Studio Uji', 'capacity' => 20]);
    $this->first = proposedShow('2026-12-28');
    $this->second = proposedShow('2026-12-29');
    $this->other = proposedShow('2026-12-30');
    $this->run = AgentRun::create([
        'instruction' => 'Isi jadwal sepi minggu depan.',
        'date_from' => '2026-12-28',
        'date_to' => '2027-01-03',
        'max_discount_percent' => 30,
    ]);
    $this->proposal = pendingProposal();
});

function proposedShow(string $date): Showtime
{
    return Showtime::create([
        'movie_id' => test()->movie->id,
        'studio_id' => test()->studio->id,
        'show_date' => $date,
        'start_time' => '12:00:00',
        'end_time' => '14:00:00',
        'price' => 40000,
    ]);
}

/** Usulan kelompok A untuk dua jadwal pertama, dalam bentuk yang disimpan propose_promo. */
function pendingProposal(array $payload = [], array $values = []): AgentProposal
{
    $shows = [test()->first, test()->second];

    return test()->run->proposals()->create($values + [
        'type' => AgentProposal::TYPE_PROMO,
        'payload' => $payload + [
            'group' => 'A',
            'name' => 'Senin Santai',
            'code' => null,
            'discount_type' => 'percentage',
            'discount_value' => 30,
            'max_discount' => 48000,
            'quota' => 40,
            'end_date' => '2026-12-29 12:00:00',
            'showtime_ids' => array_column($shows, 'id'),
        ],
        'evidence' => ['showtimes' => array_map(fn (Showtime $show) => [
            'id' => $show->id,
            'movie' => 'Film Uji',
            'studio' => 'Studio Uji',
            'starts_at' => "{$show->show_date} 12:00:00",
            'price' => 40000,
            'capacity' => 20,
            'sold' => 0,
            'occupancy' => 0.0,
            'baseline' => 5.0,
            'history_count' => 4,
        ], $shows)],
        'reason' => 'Jam 12 biasanya kosong.',
        'expires_at' => now()->addHours(48),
    ]);
}

function approve(?AgentProposal $proposal = null, ?User $admin = null): AgentProposal
{
    return app(ProposalExecutor::class)->approve($proposal ?? test()->proposal, $admin ?? test()->admin);
}

function sellSeats(Showtime $showtime, int $count, string $status = 'paid'): void
{
    $booking = Booking::create([
        'user_id' => User::factory()->create()->id,
        'showtime_id' => $showtime->id,
        'booking_code' => 'CNP-UJI-'.fake()->unique()->numerify('######'),
        'total_amount' => 0,
        'status' => $status,
    ]);
    foreach (range(1, $count) as $i) {
        $booking->tickets()->create(['seat_code' => "A{$i}", 'ticket_code' => "TKT-{$booking->id}-{$i}"]);
    }
}

function promoFor(Showtime $showtime, array $values = []): Promo
{
    $promo = Promo::create($values + [
        'name' => 'Promo Lain',
        'discount_type' => 'percentage',
        'discount_value' => 10,
        'start_date' => now(),
        'end_date' => now()->addWeek(),
        'targets_showtimes' => true,
    ]);
    $promo->showtimes()->attach($showtime);

    return $promo;
}

/** Usulan gagal dengan alasan ini, dan tidak ada promo baru. */
function expectNotApproved(string $reason, string $status = 'failed', int $promos = 0): void
{
    $proposal = approve();

    expect($proposal->status)->toBe($status)
        ->and($proposal->failure_reason)->toContain($reason)
        ->and($proposal->result_id)->toBeNull()
        ->and($proposal->decided_by)->toBe(test()->admin->id)
        ->and(Promo::count())->toBe($promos);
}

test('usulan yang disetujui menjadi satu promo untuk jadwal targetnya', function () {
    expect(Promo::count())->toBe(0);

    $proposal = approve();
    $promo = Promo::sole();

    expect($proposal->status)->toBe('executed')
        ->and($proposal->result->is($promo))->toBeTrue()
        ->and($proposal->decided_by)->toBe($this->admin->id)
        ->and($proposal->decided_at->toDateTimeString())->toBe('2026-12-25 12:00:00')
        ->and($proposal->failure_reason)->toBeNull()
        ->and($promo->name)->toBe('Senin Santai')
        ->and($promo->code)->toBeNull()
        ->and($promo->discount_type)->toBe('percentage')
        ->and((float) $promo->discount_value)->toBe(30.0)
        ->and((float) $promo->max_discount)->toBe(48000.0)
        ->and($promo->quota)->toBe(40)
        ->and($promo->start_date->toDateTimeString())->toBe('2026-12-25 12:00:00')
        ->and($promo->end_date->toDateTimeString())->toBe('2026-12-29 12:00:00')
        ->and($promo->is_active)->toBeTrue()
        ->and($promo->targets_showtimes)->toBeTrue()
        ->and($promo->showtimes->modelKeys())->toBe([$this->first->id, $this->second->id]);
});

test('promo hasil persetujuan langsung berlaku, hanya di jadwal target', function () {
    $total = fn (Showtime $showtime) => app(PromoService::class)->calculate(80000, 2, null, false, $this->admin, $showtime)['total_amount'];
    expect($total($this->first))->toEqual(80000);

    approve();

    expect($total($this->first))->toEqual(56000)->and($total($this->other))->toEqual(80000);
});

test('persetujuan kedua tidak membuat promo kedua', function () {
    // Kedua tab memuat usulan saat masih menunggu
    $secondTab = AgentProposal::find($this->proposal->id);
    $otherAdmin = User::factory()->create(['role' => 'admin']);

    $first = approve();
    $second = approve($secondTab, $otherAdmin);

    expect(Promo::count())->toBe(1)
        ->and($second->status)->toBe('executed')
        ->and($second->result_id)->toBe($first->result_id)
        ->and($second->decided_by)->toBe($this->admin->id);
});

test('usulan yang sudah diputuskan tidak bisa disetujui', function (string $status) {
    $this->proposal->update(['status' => $status]);

    expect(approve()->status)->toBe($status)->and(Promo::count())->toBe(0);
})->with(['executing', 'executed', 'rejected', 'expired', 'failed']);

test('usulan yang ditolak tidak bisa disetujui, dan sebaliknya', function () {
    $executor = app(ProposalExecutor::class);
    $rejected = $executor->reject($this->proposal, $this->admin, 'Sudah ada acara lain.');

    expect($rejected->status)->toBe('rejected')
        ->and($rejected->decided_by)->toBe($this->admin->id)
        ->and($rejected->decided_at)->not->toBeNull()
        ->and($rejected->decision_note)->toBe('Sudah ada acara lain.')
        ->and(approve()->status)->toBe('rejected')
        ->and(Promo::count())->toBe(0);

    $approved = approve(pendingProposal());

    expect($executor->reject($approved, $this->admin)->status)->toBe('executed');
});

test('hanya admin yang boleh memutuskan', function (string $method) {
    // Model di memori masih admin, tetapi perannya sudah dicabut
    User::whereKey($this->admin->id)->update(['role' => 'customer']);

    expect(fn () => app(ProposalExecutor::class)->$method($this->proposal, $this->admin))->toThrow(AuthorizationException::class)
        ->and($this->proposal->fresh()->status)->toBe('pending')
        ->and(Promo::count())->toBe(0);
})->with(['approve', 'reject']);

test('usulan yang lewat batas waktu menjadi kedaluwarsa', function () {
    $this->travelTo('2026-12-27 12:00:00');

    expectNotApproved('kedaluwarsa', 'expired');
});

test('usulan masih bisa disetujui tepat sebelum batas waktunya', function () {
    $this->travelTo('2026-12-27 11:59:59');

    expect(approve()->status)->toBe('executed');
});

test('jadwal yang sudah dihapus menggagalkan seluruh usulan', function () {
    $this->second->delete();

    expectNotApproved('sudah dihapus: Film Uji, Selasa 29 Des 12:00');
});

test('jadwal yang dibatalkan menggagalkan seluruh usulan', function () {
    $this->second->update(['canceled_at' => now()]);

    expectNotApproved('sudah dibatalkan: Film Uji, Selasa 29 Des 12:00');
});

test('jadwal yang sudah mulai menggagalkan seluruh usulan', function () {
    $this->proposal = pendingProposal(values: ['expires_at' => '2026-12-31 00:00:00']);
    $this->travelTo('2026-12-28 12:00:00');

    expectNotApproved('sudah mulai: Film Uji, Senin 28 Des 12:00');
});

test('jadwal yang berubah sejak diusulkan menggagalkan seluruh usulan', function (array $values) {
    $this->first->update($values);

    expectNotApproved('berubah sejak diusulkan: Film Uji, Senin 28 Des 12:00');
})->with([
    'tanggal' => [['show_date' => '2026-12-31']],
    'jam' => [['start_time' => '15:00:00']],
    'harga' => [['price' => 50000]],
    'studio' => [fn () => ['studio_id' => Studio::create(['name' => 'Studio Lain', 'capacity' => 20])->id]],
]);

test('jadwal yang sudah terisi menggagalkan seluruh usulan', function () {
    sellSeats($this->first, 5); // 25%, masih sepi
    sellSeats($this->second, 6); // Tepat 30%

    expectNotApproved('sudah tidak sepi: Film Uji, Selasa 29 Des 12:00.');
});

test('booking yang belum lunas tidak dihitung saat validasi ulang', function () {
    sellSeats($this->first, 10, 'pending');

    expect(approve()->status)->toBe('executed');
});

test('jadwal yang sudah punya promo khusus menggagalkan seluruh usulan', function () {
    promoFor($this->second);

    expectNotApproved('sudah punya promo lain: Film Uji, Selasa 29 Des 12:00', promos: 1);
});

test('promo lain yang sudah selesai atau untuk jadwal lain tidak menghalangi', function () {
    promoFor($this->first, ['end_date' => now()->subMinute()]);
    promoFor($this->other);

    expect(approve()->status)->toBe('executed');
});

test('dua usulan untuk jadwal yang sama hanya menghasilkan satu promo', function () {
    $duplicate = pendingProposal();

    expect(approve()->status)->toBe('executed')
        ->and(approve($duplicate)->status)->toBe('failed')
        ->and(Promo::count())->toBe(1);
});

test('diskon yang tidak sesuai aturan ditolak', function (Closure $change) {
    $change();

    expectNotApproved('Diskon');
})->with([
    'lebih besar dari aturan' => [fn () => test()->proposal = pendingProposal(['discount_value' => 31])],
    'jauh lebih besar' => [fn () => test()->proposal = pendingProposal(['discount_value' => 90])],
    'kelompok tidak cocok dengan baseline' => [fn () => test()->proposal = pendingProposal(['group' => 'B', 'discount_value' => 20])],
    'melebihi batas run' => [fn () => test()->run->update(['max_discount_percent' => 25])],
    'aturan diperketat' => [fn () => config(['agent.max_discount_percent' => 20])],
    'batas kelompok berubah' => [fn () => config(['agent.discount_tiers' => '5:30,20:20,30:10'])],
]);

test('pengaturan diskon yang salah menggagalkan usulan dengan alasannya', function () {
    config(['agent.discount_tiers' => 'rusak']);

    expectNotApproved('AGENT_DISCOUNT_TIERS');
});

test('jenis usulan yang belum didukung tidak dijalankan', function () {
    $this->proposal = pendingProposal(values: ['type' => 'article']);

    expectNotApproved('belum didukung');
});

test('kesalahan tak terduga membatalkan semuanya dan usulan bisa disetujui lagi', function () {
    $fail = true;
    // Setelah promo dan targetnya tersimpan
    AgentProposal::updating(function () use (&$fail) {
        if ($fail) {
            throw new RuntimeException('Koneksi putus.');
        }
    });

    expect(fn () => approve())->toThrow(RuntimeException::class)
        ->and($this->proposal->fresh()->status)->toBe('pending')
        ->and($this->proposal->fresh()->decided_by)->toBeNull()
        ->and(Promo::count())->toBe(0)
        ->and(DB::table('promo_showtime')->count())->toBe(0);

    $fail = false;

    expect(approve()->status)->toBe('executed');
});

test('usulan diklaim dan jadwalnya dikunci sebelum data lain dibaca', function () {
    $queries = [];
    $level = DB::transactionLevel();
    DB::listen(function ($query) use (&$queries, $level) {
        if (DB::transactionLevel() > $level) {
            $queries[] = $query->sql;
        }
    });

    approve();

    // Di MySQL, SELECT biasa sebelum kunci didapat membuat promo yang baru dibuat admin lain tidak terlihat
    expect($queries[0])->toStartWith('update "agent_proposals"')
        ->and($queries[1])->toStartWith('select * from "showtimes"')->toContain('order by "id"');
});
