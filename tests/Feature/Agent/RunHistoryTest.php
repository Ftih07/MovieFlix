<?php

use App\Filament\Pages\Assistant;
use App\Filament\Resources\AgentRuns\AgentRunResource;
use App\Filament\Resources\AgentRuns\Pages\ListAgentRuns;
use App\Filament\Resources\AgentRuns\Pages\ViewAgentRun;
use App\Models\AgentRun;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 12, 25)->setTime(12, 0));
    $this->admin = User::factory()->create(['role' => 'admin', 'name' => 'Admin Uji']);
    $this->actingAs($this->admin);
});

function historyRun(array $values = []): AgentRun
{
    return AgentRun::create($values + [
        'user_id' => test()->admin->id, 'instruction' => 'Isi jadwal sepi minggu depan.', 'status' => 'completed',
        'date_from' => '2026-12-28', 'date_to' => '2027-01-03', 'max_discount_percent' => 30,
        'plan' => ['Baca jadwal sepi', 'Usulkan promo'], 'summary' => 'Satu promo diusulkan.', 'model' => 'model-uji',
        'coverage' => ['proposed' => [1], 'missed' => [2, 3], 'targeted' => [], 'insufficient' => []],
        'prompt_tokens' => 12000, 'completion_tokens' => 345,
        'started_at' => now()->subSeconds(11), 'finished_at' => now(),
    ]);
}

function historyStep(AgentRun $run, array $values = []): void
{
    $run->steps()->create($values + ['sequence' => $run->steps()->count() + 1, 'tool' => 'get_active_promos',
        'arguments' => ['group' => 'A'], 'result' => ['promo_count' => 2], 'status' => 'ok', 'duration_ms' => 15]);
}

function historyProposal(AgentRun $run, array $values = []): void
{
    $run->proposals()->create($values + [
        'type' => 'promo', 'reason' => 'Jam 12 biasanya kosong.', 'expires_at' => now()->addDay(),
        'payload' => ['group' => 'A', 'name' => 'Nonton Santai', 'code' => null, 'discount_type' => 'percentage', 'discount_value' => 30,
            'max_discount' => 48000, 'quota' => 40, 'end_date' => '2026-12-28 12:00:00', 'showtime_ids' => [7]],
        'evidence' => ['showtimes' => [['id' => 7, 'movie' => 'Film Satu', 'studio' => 'Studio Uji', 'starts_at' => '2026-12-28 12:00:00',
            'price' => 40000, 'capacity' => 20, 'sold' => 1, 'occupancy' => 5.0, 'baseline' => 7.5, 'history_count' => 4]]],
    ]);
}

test('riwayat hanya bisa dibuka admin', function () {
    $run = historyRun();
    $urls = [AgentRunResource::getUrl(), AgentRunResource::getUrl('view', ['record' => $run])];

    foreach ($urls as $url) {
        $this->get($url)->assertOk();
    }
    $this->actingAs(User::factory()->create());
    foreach ($urls as $url) {
        $this->get($url)->assertForbidden();
    }
    auth()->logout();
    foreach ($urls as $url) {
        $this->get($url)->assertRedirect();
    }
});

test('admin yang perannya dicabut tidak bisa memakai halaman yang masih terbuka', function (string $page) {
    $page = Livewire::test($page, ['record' => historyRun()->id]);
    $this->admin->forceFill(['role' => 'customer'])->save();

    $page->call('$refresh')->assertForbidden();
})->with(['daftar' => [ListAgentRuns::class], 'rincian' => [ViewAgentRun::class]]);

test('daftar memuat run semua admin, terbaru lebih dulu, beserta jumlah usulannya', function () {
    $first = historyRun(['user_id' => User::factory()->create(['role' => 'admin', 'name' => 'Admin Lain'])->id, 'status' => 'failed', 'error_code' => 'llm_unavailable']);
    $second = historyRun(['instruction' => 'Isi Studio 2 akhir pekan.']);
    historyProposal($second, ['status' => 'executed', 'decided_by' => $this->admin->id, 'decided_at' => now()]);
    historyProposal($second);

    Livewire::test(ListAgentRuns::class)
        ->assertCanSeeTableRecords([$second, $first], inOrder: true)
        ->assertSeeInOrder(['Isi Studio 2 akhir pekan.', 'Admin Uji', 'Selesai', '2 usulan, 1 disetujui'])
        ->assertSee(['Admin Lain', 'Gagal'])
        ->filterTable('status', 'failed')
        ->assertCanSeeTableRecords([$first])->assertCanNotSeeTableRecords([$second])
        ->resetTableFilters()->searchTable('Studio 2')
        ->assertCanSeeTableRecords([$second])->assertCanNotSeeTableRecords([$first]);
});

test('jumlah kueri daftar tidak bertambah menurut jumlah run', function () {
    $count = function () {
        DB::flushQueryLog();
        DB::enableQueryLog();
        Livewire::test(ListAgentRuns::class);

        return count(DB::getQueryLog());
    };
    historyStep(historyRun());
    $one = $count();
    foreach (range(1, 5) as $i) {
        historyStep(historyRun());
    }

    expect($count())->toBe($one);
});

test('riwayat tidak punya tombol untuk membuat, mengubah, atau menghapus', function () {
    $run = historyRun();

    expect(array_keys(AgentRunResource::getPages()))->toBe(['index', 'view'])
        ->and(AgentRunResource::canCreate())->toBeFalse()
        ->and(AgentRunResource::canEdit($run))->toBeFalse()
        ->and(AgentRunResource::canDelete($run))->toBeFalse()
        ->and(AgentRunResource::canDeleteAny())->toBeFalse();
});

test('rincian memuat rencana, langkah beserta datanya, hitungan server, dan pemakaian AI', function () {
    $run = historyRun();
    historyStep($run);
    historyStep($run, ['tool' => 'mark_booking_paid', 'status' => 'rejected', 'arguments' => null, 'result' => ['error' => 'Tool tidak dikenal.']]);

    Livewire::test(ViewAgentRun::class, ['record' => $run->id])
        ->assertSeeInOrder([
            'Isi jadwal sepi minggu depan.', 'Baca jadwal sepi', 'Usulkan promo',
            'Memeriksa promo yang sudah ada', 'Berhasil', '2 promo aktif atau akan datang', '15 milidetik', 'group', 'promo_count',
            'mark_booking_paid', 'Ditolak', 'Tool tidak dikenal.',
            '1 jadwal sepi diusulkan', '2 belum diusulkan', 'Satu promo diusulkan.',
            'Admin Uji', 'model-uji', '12.000', '345',
        ])
        ->assertSee('Tidak ada usulan');
});

test('rincian memuat keputusan setiap usulan', function () {
    $run = historyRun();
    $other = User::factory()->create(['role' => 'admin', 'name' => 'Admin Lain']);
    historyProposal($run, ['status' => 'executed', 'decided_by' => $other->id, 'decided_at' => now()]);
    historyProposal($run, ['status' => 'rejected', 'decided_by' => $this->admin->id, 'decided_at' => now(), 'decision_note' => 'Terlalu besar.']);
    historyProposal($run, ['status' => 'failed', 'decided_by' => $this->admin->id, 'decided_at' => now(), 'failure_reason' => 'Jadwal target sudah mulai.']);
    historyProposal($run);

    Livewire::test(ViewAgentRun::class, ['record' => $run->id])
        ->assertSeeInOrder([
            'Nonton Santai', 'Disetujui', 'Admin Lain', '30%', 'Rp48.000', '40 transaksi', 'Jam 12 biasanya kosong.', 'Film Satu', '7,5%',
            'Ditolak', 'Terlalu besar.', 'Tidak bisa dijalankan', 'Jadwal target sudah mulai.', 'Menunggu',
        ])
        ->assertSeeHtml('href="'.Assistant::getUrl().'"');
});

test('usulan yang diubah menampilkan isi yang berlaku dan aslinya', function () {
    $run = historyRun();
    historyProposal($run, ['status' => 'executed', 'decided_by' => $this->admin->id, 'decided_at' => now()]);
    $proposal = $run->proposals()->sole();
    DB::table('agent_proposals')->update(['final_payload' => json_encode(['discount_value' => 15, 'max_discount' => 24000] + $proposal->payload)]);

    Livewire::test(ViewAgentRun::class, ['record' => $run->id])
        ->assertSeeInOrder(['Disetujui dengan perubahan', 'Diskon: 30% menjadi 15%', '15%, maksimal Rp24.000']);
});

test('run yang gagal menjelaskan penyebabnya tanpa laporan yang dihitung ulang', function () {
    $run = historyRun(['status' => 'failed', 'error_code' => 'llm_unavailable', 'coverage' => null, 'summary' => null, 'plan' => null]);

    Livewire::test(ViewAgentRun::class, ['record' => $run->id])
        ->assertSee('Layanan AI tidak bisa dihubungi')
        ->assertDontSee('Laporan cadangan tanpa AI');
});

test('run macet ditandai gagal saat riwayat dibuka', function () {
    $stuck = historyRun(['status' => 'running', 'started_at' => now()->subMinutes(7), 'finished_at' => null]);
    $fresh = historyRun(['status' => 'running', 'started_at' => now()->subMinute(), 'finished_at' => null]);

    Livewire::test(ListAgentRuns::class);
    expect($stuck->fresh()->status)->toBe('failed')->and($fresh->fresh()->status)->toBe('running');

    $other = historyRun(['status' => 'running', 'started_at' => now()->subMinutes(7), 'finished_at' => null]);
    Livewire::test(ViewAgentRun::class, ['record' => $other->id])->assertSee('Pekerjaan terhenti di server');
});

test('run dari akun yang sudah dihapus tetap bisa dibaca', function () {
    $run = historyRun(['user_id' => null]);

    Livewire::test(ListAgentRuns::class)->assertSee('Akun dihapus');
    Livewire::test(ViewAgentRun::class, ['record' => $run->id])->assertSee('Akun dihapus');
});

test('teks dari admin dan LLM di riwayat tidak dibaca sebagai HTML', function () {
    $run = historyRun(['instruction' => '<b>satu</b>', 'summary' => '<b>dua</b>', 'plan' => ['<b>tiga</b>']]);
    historyStep($run, ['arguments' => ['name' => '<b>empat</b>'], 'result' => ['x' => '</pre><b>lima</b>']]);
    historyProposal($run, ['reason' => '<b>enam</b>']);

    Livewire::test(ViewAgentRun::class, ['record' => $run->id])
        ->assertSee(['<b>satu</b>', '<b>dua</b>', '<b>tiga</b>', '<b>empat</b>', '<b>enam</b>'])
        ->assertDontSeeHtml(['<b>satu', '<b>dua', '<b>tiga', '<b>empat', '<b>lima', '<b>enam']);
    Livewire::test(ListAgentRuns::class)->assertDontSeeHtml('<b>satu');
});

test('halaman Asisten bertautan ke riwayat', function () {
    Livewire::test(Assistant::class)->assertActionVisible('history')->assertActionHasUrl('history', AgentRunResource::getUrl());
});
