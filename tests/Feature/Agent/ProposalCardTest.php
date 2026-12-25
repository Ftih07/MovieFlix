<?php

use App\Filament\Pages\Assistant;
use App\Models\AgentProposal;
use App\Models\AgentRun;
use App\Models\Movie;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Promo;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;
use App\Services\Agent\ProposalExecutor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 12, 25)->setTime(12, 0));
    config(['agent.enabled' => true, 'agent.discount_tiers' => '10:30,20:20,30:10', 'agent.max_discount_percent' => 30]);

    $this->admin = User::factory()->create(['role' => 'admin', 'name' => 'Admin Uji']);
    $this->actingAs($this->admin);
    $studio = Studio::create(['name' => 'Studio Uji', 'capacity' => 20]);
    $this->shows = collect(['Film Satu' => '2026-12-28', 'Film Dua' => '2026-12-29'])->map(fn (string $date, string $title) => Showtime::create([
        'movie_id' => Movie::create(['title' => $title, 'slug' => str($title)->slug(), 'duration' => 90])->id,
        'studio_id' => $studio->id,
        'show_date' => $date,
        'start_time' => '12:00:00',
        'end_time' => '14:00:00',
        'price' => 40000,
    ]));
});

function cardProposal(array $payload = [], array $values = []): AgentProposal
{
    $run = AgentRun::create([
        'user_id' => test()->admin->id,
        'instruction' => 'Isi jadwal sepi minggu depan.',
        'status' => 'completed',
        'date_from' => '2026-12-28',
        'date_to' => '2027-01-03',
        'max_discount_percent' => 30,
    ]);

    return $run->proposals()->create($values + [
        'type' => AgentProposal::TYPE_PROMO,
        'payload' => $payload + [
            'group' => 'A',
            'name' => 'Nonton Santai',
            'code' => null,
            'discount_type' => 'percentage',
            'discount_value' => 30,
            'max_discount' => 48000,
            'quota' => 40,
            'end_date' => '2026-12-29 12:00:00',
            'showtime_ids' => test()->shows->pluck('id')->values()->all(),
        ],
        'evidence' => ['showtimes' => test()->shows->map(fn (Showtime $show, string $title) => [
            'id' => $show->id,
            'movie' => $title,
            'studio' => 'Studio Uji',
            'starts_at' => "{$show->show_date} 12:00:00",
            'price' => 40000,
            'capacity' => 20,
            'sold' => 1,
            'occupancy' => 5.0,
            'baseline' => 7.5,
            'history_count' => 4,
        ])->values()->all()],
        'reason' => 'Jam 12 biasanya kosong.',
        'expires_at' => now()->addHours(48),
    ]);
}

test('usulan lama dengan nama produk diberi peringatan', function () {
    Product::create(['product_category_id' => ProductCategory::create(['name' => 'Camilan'])->id, 'name' => 'Nachos Keju', 'price' => 30000]);
    cardProposal(['name' => 'Nonton Nachos Keju 30%']);

    Livewire::test(Assistant::class)->assertSee('Periksa nama promonya')->assertSee('Nachos');
});

function pressCard(string $action, AgentProposal $proposal, array $data = [])
{
    return Livewire::test(Assistant::class)->callAction($action, $data, ['proposal' => $proposal->id]);
}

test('kartu memuat semua yang perlu dibaca admin sebelum memutuskan', function () {
    cardProposal();

    Livewire::test(Assistant::class)
        ->assertSeeInOrder([
            'Usulan menunggu keputusan',
            'Nonton Santai',
            '30%', 'Rp48.000', '40 transaksi',
            'Selasa, 29 Des 2026 12:00',
            'Minggu, 27 Des 2026 12:00',
            'Jam 12 biasanya kosong.',
            '2 jadwal, 2 film',
            'Film Satu', 'Studio Uji', 'Senin, 28 Des 2026 12:00', 'Rp40.000', '1 dari 20', '7,5%',
            'Film Dua',
        ])
        ->assertActionVisible('approve')
        ->assertActionVisible('reject');
});

test('usulan dari run lama dan admin lain tetap bisa diputuskan', function () {
    $old = cardProposal(['name' => 'Usulan Lama']);
    $old->run->update(['user_id' => User::factory()->create(['role' => 'admin'])->id]);
    cardProposal(['name' => 'Usulan Baru']);

    Livewire::test(Assistant::class)->assertSee('Usulan Lama')->assertSee('Usulan Baru');
});

test('nama yang tidak cocok dengan jadwalnya diberi peringatan', function (string $name, bool $warning) {
    cardProposal(['name' => $name]);
    $page = Livewire::test(Assistant::class);

    $warning ? $page->assertSee('Periksa nama promonya') : $page->assertDontSee('Periksa nama promonya');
})->with([
    ['Diskon 30% untuk Film Satu', true],
    ['Senin Santai', true],
    ['Nonton Santai', false],
]);

test('usulan yang disetujui menjadi promo dan pindah ke daftar keputusan', function () {
    $proposal = cardProposal();

    pressCard('approve', $proposal)
        ->assertNotified('Promo sudah dibuat')
        ->assertDontSee('Usulan menunggu keputusan')
        ->assertSeeInOrder(['Keputusan terakhir', 'Nonton Santai', 'Disetujui', 'Admin Uji']);

    $promo = Promo::sole();

    expect($promo->name)->toBe('Nonton Santai')
        ->and($promo->showtimes()->count())->toBe(2)
        ->and($proposal->fresh()->status)->toBe('executed')
        ->and($proposal->fresh()->decided_by)->toBe($this->admin->id);
});

test('jadwal dari usulan yang disetujui tetap terlihat dan bisa dibuka sebagai penonton', function () {
    pressCard('approve', cardProposal())
        ->assertSeeInOrder(['Keputusan terakhir', '2 jadwal, 2 film', 'Film Satu', 'Senin, 28 Des 2026 12:00', 'Film Dua', 'Selasa, 29 Des 2026 12:00'])
        ->assertSeeHtml('href="'.route('booking.show', $this->shows['Film Satu']).'"')
        ->assertSeeHtml('href="'.route('booking.show', $this->shows['Film Dua']).'"');
});

test('jadwal dari usulan yang tidak menjadi promo tampil tanpa tautan', function () {
    pressCard('reject', cardProposal())
        ->assertSeeInOrder(['Keputusan terakhir', '2 jadwal, 2 film', 'Film Satu'])
        ->assertDontSeeHtml('href="'.route('booking.show', $this->shows['Film Satu']).'"');
});

test('usulan yang ditolak menyimpan catatan dan tidak membuat promo', function () {
    $proposal = cardProposal();

    pressCard('reject', $proposal, ['note' => 'Terlalu besar.'])
        ->assertNotified('Usulan ditolak')
        ->assertDontSee('Usulan menunggu keputusan')
        ->assertSeeInOrder(['Keputusan terakhir', 'Ditolak', 'Terlalu besar.']);

    expect($proposal->fresh()->status)->toBe('rejected')
        ->and($proposal->fresh()->decision_note)->toBe('Terlalu besar.')
        ->and(Promo::count())->toBe(0);
});

test('catatan penolakan boleh kosong, tetapi tidak boleh terlalu panjang', function () {
    pressCard('reject', $first = cardProposal());
    pressCard('reject', $second = cardProposal(), ['note' => str_repeat('x', 501)])->assertHasActionErrors(['note']);

    expect($first->fresh()->status)->toBe('rejected')
        ->and($first->fresh()->decision_note)->toBeNull()
        ->and($second->fresh()->status)->toBe('pending');
});

test('usulan yang tidak bisa dijalankan menampilkan alasannya', function () {
    $proposal = cardProposal();
    $this->shows['Film Dua']->update(['price' => 60000]);

    pressCard('approve', $proposal)
        ->assertNotified('Promo tidak dibuat')
        ->assertSeeInOrder(['Keputusan terakhir', 'Tidak bisa dijalankan', 'Jadwal target berubah sejak diusulkan', 'Film Dua']);

    expect(Promo::count())->toBe(0);
});

test('usulan yang lewat waktu tidak punya tombol dan tidak bisa disetujui', function () {
    $proposal = cardProposal();
    $page = Livewire::test(Assistant::class)->mountAction('approve', ['proposal' => $proposal->id]);
    $this->travel(49)->hours();

    $page->callMountedAction()->assertNotified('Promo tidak dibuat');

    Livewire::test(Assistant::class)
        ->assertDontSee('Usulan menunggu keputusan')
        ->assertSeeInOrder(['Keputusan terakhir', 'Kedaluwarsa']);
    expect(Promo::count())->toBe(0);
});

test('usulan yang tidak pernah dibuka lagi tetap tampil kedaluwarsa', function () {
    cardProposal(values: ['expires_at' => now()->subMinute()]);

    Livewire::test(Assistant::class)->assertDontSee('Usulan menunggu keputusan')->assertSee('Kedaluwarsa');
});

test('keputusan pertama yang berlaku bila dua admin menekan bersamaan', function (string $first, string $second, string $status, int $promos) {
    $proposal = cardProposal();
    $page = Livewire::test(Assistant::class)->mountAction($second, ['proposal' => $proposal->id]);
    app(ProposalExecutor::class)->$first($proposal, User::factory()->create(['role' => 'admin']));

    $page->callMountedAction()->assertNotified('Usulan sudah diputuskan lebih dulu');

    expect($proposal->fresh()->status)->toBe($status)
        ->and(Promo::count())->toBe($promos);
})->with([
    'disetujui lalu ditolak' => ['approve', 'reject', 'executed', 1],
    'ditolak lalu disetujui' => ['reject', 'approve', 'rejected', 0],
    'disetujui dua kali' => ['approve', 'approve', 'executed', 1],
]);

test('admin yang perannya dicabut tidak bisa memutuskan dari halaman yang masih terbuka', function (string $action) {
    $proposal = cardProposal();
    $page = Livewire::test(Assistant::class)->mountAction($action, ['proposal' => $proposal->id]);
    $this->admin->forceFill(['role' => 'customer'])->save();

    $page->call('callMountedAction')->assertForbidden();

    expect($proposal->fresh()->status)->toBe('pending')->and(Promo::count())->toBe(0);
})->with(['approve', 'reject']);

test('kesalahan server dijelaskan dan usulannya tetap menunggu', function () {
    Exceptions::fake();
    $proposal = cardProposal();
    Promo::creating(fn () => throw new RuntimeException('Rahasia server'));

    pressCard('approve', $proposal)
        ->assertNotified('Terjadi kesalahan di server')
        ->assertSee('Usulan menunggu keputusan')
        ->assertDontSee('Rahasia server');

    Exceptions::assertReported(RuntimeException::class);
    expect($proposal->fresh()->status)->toBe('pending');
});

test('usulan tetap bisa diputuskan saat asisten dimatikan', function () {
    config(['agent.enabled' => false]);

    pressCard('approve', cardProposal())->assertNotified('Promo sudah dibuat');
});

test('teks dari LLM di kartu tidak dibaca sebagai HTML', function () {
    cardProposal(['name' => '<b>Nama</b>'], ['reason' => '<script>alert(1)</script>']);

    Livewire::test(Assistant::class)
        ->assertSee(['<b>Nama</b>', '<script>alert(1)</script>'])
        ->assertDontSeeHtml(['<b>Nama</b>', '<script>alert(1)</script>']);
});

test('membuka halaman tidak menulis ke tabel promo', function () {
    pressCard('approve', cardProposal());
    $written = [];
    DB::listen(function ($query) use (&$written) {
        if (preg_match('/^\s*(insert|update|delete)/i', $query->sql)) {
            $written[] = $query->sql;
        }
    });

    Livewire::test(Assistant::class)->assertSee('Disetujui');

    expect($written)->toBe([]);
});
