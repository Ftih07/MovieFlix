<?php

use App\Filament\Pages\Assistant;
use App\Models\AgentProposal;
use App\Models\AgentRun;
use App\Models\Booking;
use App\Models\Movie;
use App\Models\Promo;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;
use App\Services\Agent\PromoResults;
use App\Services\Agent\ProposalExecutor;
use App\Services\PromoService;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 12, 25)->setTime(12, 0));
    config(['agent.enabled' => true, 'agent.discount_tiers' => '10:30,20:20,30:10', 'agent.max_discount_percent' => 30, 'agent.max_discount_tickets' => 4]);

    $this->admin = User::factory()->create(['role' => 'admin', 'name' => 'Admin Uji']);
    $this->actingAs($this->admin);
    $studio = Studio::create(['name' => 'Studio Uji', 'capacity' => 20]);
    $this->shows = collect([['Film Satu', '2026-12-28', 40000], ['Film Dua', '2026-12-29', 50000], ['Film Tiga', '2026-12-30', 60000]])
        ->map(fn (array $show) => Showtime::create([
            'movie_id' => Movie::create(['title' => $show[0], 'slug' => str($show[0])->slug(), 'duration' => 90])->id,
            'studio_id' => $studio->id,
            'show_date' => $show[1],
            'start_time' => '12:00:00',
            'end_time' => '14:00:00',
            'price' => $show[2],
        ]));
    $this->ids = $this->shows->pluck('id')->all();
    $this->proposal = editableProposal();
});

/** Usulan kelompok A untuk ketiga jadwal, dalam bentuk yang disimpan propose_promo. */
function editableProposal(array $payload = []): AgentProposal
{
    $run = AgentRun::create(['user_id' => test()->admin->id, 'instruction' => 'Isi jadwal sepi minggu depan.', 'status' => 'completed',
        'date_from' => '2026-12-28', 'date_to' => '2027-01-03', 'max_discount_percent' => 30]);

    return $run->proposals()->create([
        'type' => AgentProposal::TYPE_PROMO,
        'payload' => $payload + [
            'group' => 'A', 'name' => 'Nonton Santai 30%', 'code' => null, 'discount_type' => 'percentage', 'discount_value' => 30,
            'max_discount' => 72000, 'quota' => 50, 'end_date' => '2026-12-30 12:00:00', 'showtime_ids' => test()->ids,
        ],
        'evidence' => ['showtimes' => test()->shows->map(fn (Showtime $show) => [
            'id' => $show->id, 'movie' => $show->movie->title, 'studio' => 'Studio Uji', 'starts_at' => "{$show->show_date} 12:00:00",
            'price' => (int) $show->price, 'capacity' => 20, 'sold' => 2, 'occupancy' => 10.0, 'baseline' => 7.5, 'history_count' => 4,
        ])->all()],
        'reason' => 'Jam 12 biasanya kosong.',
        'expires_at' => now()->addHours(48),
    ]);
}

/** Isi formulir Ubah: usulan aslinya, kecuali yang disebut. */
function editForm(array $changes = []): array
{
    return $changes + ['name' => 'Nonton Santai', 'discount_value' => 20, 'quota' => 10, 'showtime_ids' => [test()->ids[0], test()->ids[1]]];
}

/** Diisi per kolom, karena setActionData() menggabungkan daftar centang dan tidak bisa melepas jadwal. */
function openEdit(array $changes = [])
{
    $page = Livewire::test(Assistant::class)->mountAction('edit', ['proposal' => test()->proposal->id]);
    foreach (editForm($changes) as $field => $value) {
        $page->set("mountedActions.0.data.{$field}", $value);
    }

    return $page;
}

function pressEdit(array $changes = [])
{
    return openEdit($changes)->callMountedAction();
}

function expectStillPending(): void
{
    $proposal = test()->proposal->fresh();

    expect($proposal->status)->toBe('pending')
        ->and($proposal->final_payload)->toBeNull()
        ->and($proposal->decided_by)->toBeNull()
        ->and(Promo::count())->toBe(0);
}

test('promo dibuat dari isi yang diubah admin, dan usulan aslinya tetap utuh', function () {
    $original = $this->proposal->payload;

    pressEdit()->assertHasNoActionErrors()->assertNotified('Promo sudah dibuat')->assertDontSee('Usulan menunggu keputusan');

    $promo = Promo::sole();
    $proposal = $this->proposal->fresh();

    expect($promo->name)->toBe('Nonton Santai')
        ->and((int) $promo->discount_value)->toBe(20)
        ->and($promo->quota)->toBe(10)
        // 20% dari 4 tiket termahal yang masih dipilih
        ->and((int) $promo->max_discount)->toBe(40000)
        ->and($promo->end_date->toDateTimeString())->toBe('2026-12-29 12:00:00')
        ->and($promo->targets_showtimes)->toBeTrue()
        ->and($promo->showtimes()->orderBy('showtimes.id')->pluck('showtimes.id')->all())->toBe([$this->ids[0], $this->ids[1]])
        ->and($proposal->status)->toBe('executed')
        ->and($proposal->decided_by)->toBe($this->admin->id)
        ->and($proposal->payload)->toBe($original)
        ->and($proposal->final_payload['discount_value'])->toBe(20)
        ->and($proposal->final_payload['showtime_ids'])->toBe([$this->ids[0], $this->ids[1]]);
});

test('harga penonton mengikuti isi yang diubah, dan jadwal yang dilepas tidak mendapat diskon', function () {
    pressEdit();
    $discount = fn (Showtime $show) => (int) app(PromoService::class)->calculate(100000, 2, null, false, $this->admin, $show->fresh())['discount_amount'];

    expect($discount($this->shows[0]))->toBe(20000)->and($discount($this->shows[2]))->toBe(0);
});

test('formulir berisi usulan aslinya', function () {
    Livewire::test(Assistant::class)
        ->mountAction('edit', ['proposal' => $this->proposal->id])
        ->assertActionDataSet(['name' => 'Nonton Santai 30%', 'discount_value' => 30, 'quota' => 50])
        ->assertMountedActionModalSee(['Film Satu', 'Senin, 28 Des 2026 12:00', 'Rp72.000', 'Rabu, 30 Des 2026 12:00']);
});

test('menyetujui lewat Ubah tanpa mengubah apa pun sama dengan Setujui', function () {
    pressEdit(['name' => 'Nonton Santai 30%', 'discount_value' => 30, 'quota' => 50, 'showtime_ids' => $this->ids])->assertNotified('Promo sudah dibuat');

    expect($this->proposal->fresh()->final_payload)->toBeNull()->and((int) Promo::sole()->max_discount)->toBe(72000);
});

test('isian yang salah ditolak di kolomnya dan usulannya tetap menunggu', function (Closure $changes, string $field, string $message) {
    pressEdit($changes())->assertHasActionErrors([$field])->assertDispatched('form-validation-error')->assertMountedActionModalSee($message);

    expectStillPending();
})->with([
    'nama kosong' => [fn () => ['name' => ' '], 'name', 'Isi nama promonya.'],
    'nama terlalu panjang' => [fn () => ['name' => str_repeat('a', 101)], 'name', 'maksimal 100'],
    'nama menyebut diskon lama' => [fn () => ['name' => 'Nonton Santai 30%'], 'name', 'Diskonnya 20%'],
    'nama menyebut satu film' => [fn () => ['name' => 'Nonton Film Satu'], 'name', 'Film Satu'],
    'nama menyebut film yang dilepas' => [fn () => ['name' => 'Nonton Film Tiga'], 'name', 'Film Tiga'],
    'diskon dinaikkan' => [fn () => ['discount_value' => 31], 'discount_value', '1 sampai 30'],
    'diskon nol' => [fn () => ['discount_value' => 0], 'discount_value', '1 sampai 30'],
    'diskon pecahan' => [fn () => ['discount_value' => 12.5], 'discount_value', '1 sampai 30'],
    'kuota nol' => [fn () => ['quota' => 0], 'quota', '1 sampai 36'],
    // 18 kursi kosong di masing-masing dari 2 jadwal
    'kuota melebihi kursi kosong' => [fn () => ['quota' => 37], 'quota', '1 sampai 36'],
    'kuota melebihi usulan' => [fn () => ['quota' => 51, 'showtime_ids' => test()->ids], 'quota', '1 sampai 50'],
    'tanpa jadwal' => [fn () => ['showtime_ids' => []], 'showtime_ids', 'Pilih minimal satu jadwal.'],
]);

test('jadwal di luar usulan tidak bisa ditambahkan lewat service', function () {
    $other = $this->shows[0]->replicate();
    $other->fill(['show_date' => '2026-12-31'])->save();

    expect(fn () => app(ProposalExecutor::class)->approve($this->proposal, $this->admin, editForm(['showtime_ids' => [$this->ids[0], $other->id]])))
        ->toThrow(DomainException::class);
    expectStillPending();
});

test('data yang berubah dijelaskan, lalu usulan bisa disetujui tanpa jadwal yang bermasalah', function () {
    $this->shows[1]->update(['price' => 90000]);

    pressEdit()->assertHasActionErrors(['showtime_ids'])->assertMountedActionModalSee('Jadwal target berubah sejak diusulkan: Film Dua');
    expectStillPending();

    pressEdit(['showtime_ids' => [$this->ids[0]]])->assertNotified('Promo sudah dibuat');
    expect(Promo::sole()->showtimes()->pluck('showtimes.id')->all())->toBe([$this->ids[0]]);
});

test('aturan diskon yang menjadi lebih ketat tetap membatasi hasil ubahan', function () {
    config(['agent.max_discount_percent' => 15]);

    pressEdit()->assertHasActionErrors(['discount_value']);
    expectStillPending();

    pressEdit(['discount_value' => 15])->assertNotified('Promo sudah dibuat');
    expect((int) Promo::sole()->discount_value)->toBe(15);
});

test('batas potongan mengikuti pengaturan, tetapi tidak pernah melebihi usulan', function (int $tickets, int $expected) {
    config(['agent.max_discount_tickets' => $tickets]);
    pressEdit();

    expect((int) Promo::sole()->max_discount)->toBe($expected);
})->with([[2, 20000], [50, 72000]]);

test('usulan yang lewat waktu tidak bisa diubah', function () {
    $page = openEdit();
    $this->travel(49)->hours();

    $page->callMountedAction()->assertNotified('Promo tidak dibuat');

    expect($this->proposal->fresh()->status)->toBe('expired')->and(Promo::count())->toBe(0);
});

test('perubahan tidak dipakai bila usulannya sudah diputuskan lebih dulu', function (string $first, int $promos) {
    $page = openEdit();
    // Admin yang sama, dari tab lain
    app(ProposalExecutor::class)->$first($this->proposal, $this->admin);

    $page->callMountedAction()->assertNotified('Usulan sudah diputuskan lebih dulu')->assertActionNotMounted();

    expect($this->proposal->fresh()->final_payload)->toBeNull()->and(Promo::count())->toBe($promos);
})->with(['disetujui' => ['approve', 1], 'ditolak' => ['reject', 0]]);

test('hanya admin yang bisa mengubah', function () {
    $page = Livewire::test(Assistant::class)->mountAction('edit', ['proposal' => $this->proposal->id]);
    $this->admin->forceFill(['role' => 'customer'])->save();

    $page->call('callMountedAction')->assertForbidden();
    expect(fn () => app(ProposalExecutor::class)->approve($this->proposal, $this->admin, editForm()))->toThrow(AuthorizationException::class);
    expectStillPending();
});

test('hasil ubahan tidak bisa ditulis di luar persetujuan atau diganti sesudahnya', function () {
    expect(fn () => $this->proposal->update(['final_payload' => ['discount_value' => 90]]))->toThrow(LogicException::class);
    pressEdit();
    expect(fn () => $this->proposal->fresh()->update(['final_payload' => ['discount_value' => 90]]))->toThrow(LogicException::class)
        ->and($this->proposal->fresh()->final_payload['discount_value'])->toBe(20);
});

test('keputusan dan hasil promo menampilkan isi yang berlaku beserta perubahannya', function () {
    pressEdit()->assertSeeInOrder([
        'Hasil promo', 'Nonton Santai', 'Diskon 20%',
        'Keputusan terakhir', 'Nonton Santai', 'Disetujui dengan perubahan', 'Admin Uji',
        'Nama: Nonton Santai 30% menjadi Nonton Santai', 'Diskon: 30% menjadi 20%', 'Kuota: 50 menjadi 10 transaksi',
        '1 jadwal dilepas: Film Tiga, Rabu 30 Des 12:00', '2 jadwal, 2 film',
    ]);

    // Jadwal yang dilepas bukan bagian dari hasil promonya
    expect(app(PromoResults::class)->latest()->sole()->shows->pluck('id')->all())->toBe([$this->ids[0], $this->ids[1]]);
});

test('jadwal yang dilepas tidak dihitung sebagai penjualan promo', function () {
    pressEdit();
    $booking = Booking::create(['user_id' => $this->admin->id, 'showtime_id' => $this->ids[2], 'booking_code' => 'CNP-UJI', 'total_amount' => 60000, 'status' => 'paid']);
    $booking->tickets()->create(['seat_code' => 'A1', 'ticket_code' => 'TKT-UJI']);

    expect(app(PromoResults::class)->latest()->sole()->sold())->toBe(0);
});
