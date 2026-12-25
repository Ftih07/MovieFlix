<?php

use App\Filament\Pages\Assistant;
use App\Jobs\RunAgent;
use App\Models\AgentRun;
use App\Models\AgentStep;
use App\Models\User;
use App\Rules\NoContactDetails;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    Queue::fake();
    // Jumat; "minggu depan" adalah 28 Des - 3 Jan
    $this->travelTo(now()->setDate(2026, 12, 25)->setTime(12, 0));
    config(['agent.enabled' => true, 'agent.discount_tiers' => '10:30,20:20,30:10', 'agent.max_discount_percent' => 30]);

    $this->admin = User::factory()->create(['role' => 'admin']);
    $this->actingAs($this->admin);
});

function submitInstruction(array $data = []): Testable
{
    return Livewire::test(Assistant::class)
        ->fillForm($data + ['instruction' => 'Isi jadwal sepi minggu depan.'])
        ->call('start');
}

function assistantRun(array $values = []): AgentRun
{
    return AgentRun::create($values + [
        'user_id' => test()->admin->id,
        'instruction' => 'Isi jadwal sepi minggu depan.',
        'date_from' => '2026-12-28',
        'date_to' => '2027-01-03',
        'max_discount_percent' => 30,
    ]);
}

function assistantStep(AgentRun $run, string $tool, array $result = [], string $status = AgentStep::OK): void
{
    $run->steps()->create([
        'sequence' => $run->steps()->count() + 1,
        'tool' => $tool,
        'arguments' => [],
        'result' => $result,
        'status' => $status,
    ]);
}

test('halaman hanya bisa dibuka admin', function () {
    $this->get('/admin/assistant')->assertOk()->assertSee('Asisten');

    $this->actingAs(User::factory()->create(['role' => 'customer']))->get('/admin/assistant')->assertForbidden();

    auth()->logout();
    $this->get('/admin/assistant')->assertRedirect('/admin/login');
});

test('admin yang perannya dicabut tidak bisa memakai halaman yang masih terbuka', function () {
    $page = Livewire::test(Assistant::class)->fillForm(['instruction' => 'Isi jadwal sepi.']);
    $this->admin->forceFill(['role' => 'customer'])->save();

    $page->call('start')->assertForbidden();

    expect(AgentRun::count())->toBe(0);
});

test('instruksi menjadi run yang menunggu giliran di antrean', function () {
    submitInstruction(['instruction' => '  Isi jadwal sepi minggu depan.  ', 'max_discount_percent' => 20])->assertHasNoFormErrors();

    $run = AgentRun::sole();

    expect($run->user_id)->toBe($this->admin->id)
        ->and($run->instruction)->toBe('Isi jadwal sepi minggu depan.')
        ->and($run->date_from->toDateString())->toBe('2026-12-28')
        ->and($run->date_to->toDateString())->toBe('2027-01-03')
        ->and($run->max_discount_percent)->toBe(20)
        ->and($run->status)->toBe('queued');
    Queue::assertPushed(RunAgent::class, fn (RunAgent $job) => $job->run->is($run));
});

test('nilai awal formulir adalah minggu depan dengan diskon tertinggi yang boleh', function (int $config, int $expected) {
    config(['agent.max_discount_percent' => $config]);

    Livewire::test(Assistant::class)->assertFormSet(['period' => 'next_week', 'max_discount_percent' => $expected]);
})->with(['sesuai config' => [20, 20], 'config terlalu besar' => [80, 30]]);

test('periode lain diubah menjadi tanggal pasti', function (array $data, string $from, string $to) {
    submitInstruction($data)->assertHasNoFormErrors();

    expect(AgentRun::sole()->date_from->toDateString())->toBe($from)
        ->and(AgentRun::sole()->date_to->toDateString())->toBe($to);
})->with([
    '7 hari ke depan' => [['period' => 'next_7_days'], '2026-12-26', '2027-01-01'],
    'rentang khusus' => [['period' => 'custom', 'date_from' => '2026-12-26', 'date_to' => '2026-12-27'], '2026-12-26', '2026-12-27'],
]);

test('isian yang salah ditolak tanpa membuat run', function (array $data, string $field) {
    submitInstruction($data)->assertHasFormErrors([$field]);

    expect(AgentRun::count())->toBe(0);
    Queue::assertNothingPushed();
})->with([
    'instruksi kosong' => [['instruction' => ' '], 'instruction'],
    'instruksi terlalu panjang' => [['instruction' => str_repeat('x', 501)], 'instruction'],
    'instruksi memuat email' => [['instruction' => 'Beri diskon untuk budi@contoh.test'], 'instruction'],
    'instruksi memuat nomor telepon' => [['instruction' => 'Hubungi 0812-3456-7890'], 'instruction'],
    'periode tidak dikenal' => [['period' => 'tahun depan'], 'period'],
    'rentang tanpa tanggal' => [['period' => 'custom'], 'date_from'],
    'rentang terbalik' => [['period' => 'custom', 'date_from' => '2026-12-28', 'date_to' => '2026-12-27'], 'date_to'],
    'rentang lebih dari 14 hari' => [['period' => 'custom', 'date_from' => '2026-12-26', 'date_to' => '2027-01-09'], 'date_to'],
    'diskon nol' => [['max_discount_percent' => 0], 'max_discount_percent'],
    'diskon di atas batas' => [['max_discount_percent' => 31], 'max_discount_percent'],
    'diskon bukan bilangan bulat' => [['max_discount_percent' => '12.5'], 'max_discount_percent'],
]);

test('instruksi baru ditolak selama run sebelumnya belum selesai', function (string $status) {
    assistantRun(['status' => $status]);

    submitInstruction()->assertNotified('Asisten masih bekerja');

    expect(AgentRun::count())->toBe(1);
    Queue::assertNothingPushed();
})->with(['queued', 'running']);

test('run yang sudah selesai atau milik admin lain tidak menghalangi', function () {
    assistantRun(['status' => 'completed']);
    assistantRun(['status' => 'running', 'user_id' => User::factory()->create(['role' => 'admin'])->id]);

    submitInstruction()->assertHasNoFormErrors();

    Queue::assertPushed(RunAgent::class, 1);
});

test('agen yang dimatikan tidak menerima instruksi', function () {
    config(['agent.enabled' => false]);

    submitInstruction()->assertSee('Asisten sedang dimatikan')->assertNotified('Asisten sedang dimatikan');

    expect(AgentRun::count())->toBe(0);
});

test('pengaturan diskon yang salah dijelaskan sebelum agen berjalan', function () {
    config(['agent.discount_tiers' => 'rusak']);

    submitInstruction()->assertNotified('Pengaturan agen salah');

    expect(AgentRun::count())->toBe(0);
});

test('halaman terus memperbarui diri hanya selama run berjalan', function (string $status, bool $polling, string $text) {
    assistantRun(['status' => $status]);

    $page = Livewire::test(Assistant::class)->assertSee($text);

    $polling ? $page->assertSeeHtml('wire:poll') : $page->assertDontSeeHtml('wire:poll');
})->with([
    ['queued', true, 'Menunggu giliran'],
    ['running', true, 'Sedang bekerja'],
    ['completed', false, 'Selesai'],
    ['failed', false, 'Gagal'],
]);

test('rencana dan langkah tampil selagi agen bekerja', function () {
    $run = assistantRun(['status' => 'running', 'started_at' => now(), 'plan' => ['Baca jadwal sepi', 'Usulkan promo']]);
    $page = Livewire::test(Assistant::class)->assertSeeInOrder(['Baca jadwal sepi', 'Usulkan promo']);

    assistantStep($run, 'get_showtime_occupancy', ['showtimes_in_period' => 77, 'needs_promo' => 39]);
    assistantStep($run, 'get_active_promos', ['promo_count' => 2]);
    assistantStep($run, 'get_top_snacks', ['snacks' => [[], [], []]]);
    assistantStep($run, 'propose_promo', ['group' => 'A', 'discount_percent' => 30, 'showtime_count' => 4]);
    assistantStep($run, 'propose_promo', ['error' => 'Kelompok A sudah diusulkan di run ini.'], AgentStep::REJECTED);

    $page->call('$refresh')->assertSeeInOrder([
        'Membaca jadwal', '39 dari 77 jadwal perlu promo',
        'Memeriksa promo', '2 promo',
        'Membaca snack', '3 produk',
        'Mengusulkan promo', 'Kelompok A: diskon 30% untuk 4 jadwal',
        'Ditolak', 'Kelompok A sudah diusulkan di run ini.',
    ]);
});

test('tool di luar wewenang tampil dengan nama aslinya', function () {
    assistantStep(assistantRun(['status' => 'running']), 'mark_booking_paid', ['error' => 'Tool tidak dikenal.'], AgentStep::REJECTED);

    Livewire::test(Assistant::class)->assertSee('mark_booking_paid')->assertSee('Ditolak');
});

test('langkah dengan hasil yang tidak lengkap tidak merusak halaman', function (string $tool) {
    $run = assistantRun(['status' => 'running']);
    assistantStep($run, $tool);
    $run->steps()->create(['sequence' => 2, 'tool' => $tool, 'status' => AgentStep::ERROR]);

    Livewire::test(Assistant::class)->assertOk();
})->with(['set_plan', 'get_showtime_occupancy', 'get_active_promos', 'get_top_snacks', 'propose_promo', 'classify_instruction', 'classify_request']);

test('hitungan server tampil sebelum ringkasan AI', function () {
    assistantRun([
        'status' => 'completed',
        'summary' => 'Semua jadwal sudah diberi promo 90%.',
        'coverage' => ['proposed' => [1, 2], 'missed' => [3, 4, 5], 'targeted' => [7, 8, 9, 10], 'insufficient' => [6]],
        'started_at' => now()->subSeconds(14),
        'finished_at' => now(),
    ]);

    Livewire::test(Assistant::class)->assertSeeInOrder([
        '14 detik',
        '2 jadwal sepi diusulkan', '3 belum diusulkan', '4 sudah punya promo atau usulan', '1 riwayatnya kurang',
        'Semua jadwal sudah diberi promo 90%.',
    ]);
});

test('langkah membaca jadwal menyebut yang sudah punya promo atau usulan', function () {
    $run = assistantRun(['status' => 'running']);
    assistantStep($run, 'get_showtime_occupancy', ['showtimes_in_period' => 77, 'needs_promo' => 0, 'already_targeted' => 38]);

    Livewire::test(Assistant::class)->assertSee('0 dari 77 jadwal perlu promo, 38 sudah punya promo atau usulan');
});

test('hitungan server dari run lama tetap bisa dibuka', function () {
    assistantRun(['status' => 'completed', 'coverage' => ['proposed' => [1], 'missed' => [], 'insufficient' => []]]);

    Livewire::test(Assistant::class)->assertSee('1 jadwal sepi diusulkan')->assertSee('0 sudah punya promo atau usulan');
});

test('instruksi di luar tugas agen tampil sebagai tidak dikerjakan', function () {
    $run = assistantRun(['instruction' => 'Siapa Albert Einstein?', 'status' => 'completed']);
    assistantStep($run, 'classify_instruction', ['out_of_scope' => true]);

    Livewire::test(Assistant::class)
        ->assertSeeInOrder(['Tidak dikerjakan', 'Instruksi ini tidak dikerjakan', 'Memeriksa instruksi', 'Di luar tugas asisten'])
        ->assertDontSee('Selesai')
        ->assertDontSee('Hasil menurut hitungan server')
        ->assertDontSee('Ringkasan dari AI');
});

test('instruksi yang hanya ingin melihat diberi keterangan', function () {
    $run = assistantRun(['status' => 'completed', 'summary' => 'Ada 24 jadwal sepi.', 'coverage' => ['proposed' => [], 'missed' => [1], 'targeted' => [], 'insufficient' => []]]);
    assistantStep($run, 'classify_request', ['view_only' => true]);

    Livewire::test(Assistant::class)
        ->assertSeeInOrder(['Selesai', 'Memeriksa instruksi', 'Hanya melihat, tanpa usulan', '1 belum diusulkan', 'Ada 24 jadwal sepi.'])
        ->assertDontSee('Instruksi ini tidak dikerjakan');
});

test('bagian di luar wewenang ditulis server walaupun ringkasan AI tidak menyebutnya', function () {
    $coverage = ['proposed' => [1], 'missed' => [], 'targeted' => [], 'insufficient' => []];
    $run = assistantRun(['instruction' => 'Isi jadwal sepi dan kirim WhatsApp ke pelanggan.', 'status' => 'completed', 'summary' => 'Selesai.', 'coverage' => $coverage]);

    Livewire::test(Assistant::class)->assertSee('Ada bagian yang tidak dikerjakan')->assertSee('wewenang untuk mengirim pesan');

    $run->update(['instruction' => 'Isi jadwal sepi.']);
    Livewire::test(Assistant::class)->assertDontSee('Ada bagian yang tidak dikerjakan');
});

test('ringkasan yang ditolak server diberi keterangan', function () {
    assistantRun(['status' => 'completed', 'summary' => null, 'coverage' => ['proposed' => [], 'missed' => [1], 'targeted' => [], 'insufficient' => []]]);

    Livewire::test(Assistant::class)->assertSee('Ringkasan dari AI tidak ditampilkan')->assertDontSee('Ditulis AI dan bisa keliru');
});

test('teks dari LLM tidak dibaca sebagai HTML', function () {
    $run = assistantRun(['status' => 'completed', 'plan' => ['<b>rencana</b>'], 'summary' => '<script>alert(1)</script>']);
    assistantStep($run, '<i>tool</i>', ['error' => '<u>alasan</u>'], AgentStep::REJECTED);

    Livewire::test(Assistant::class)
        ->assertDontSeeHtml(['<b>rencana</b>', '<script>alert(1)</script>', '<i>tool</i>', '<u>alasan</u>'])
        ->assertSee(['<b>rencana</b>', '<script>alert(1)</script>', '<i>tool</i>', '<u>alasan</u>']);
});

test('penyebab kegagalan dijelaskan dengan kalimat biasa', function (string $code, string $text) {
    assistantRun(['status' => 'failed', 'error_code' => $code, 'started_at' => now()]);

    Livewire::test(Assistant::class)->assertSee($text)->assertDontSee($code);
})->with([
    ['llm_unavailable', 'Layanan AI tidak bisa dihubungi'],
    ['llm_invalid_response', 'Jawaban AI tidak bisa dibaca'],
    ['loop_detected', 'berulang kali'],
    ['limit_reached', 'Batas waktu atau batas langkah'],
    ['worker_timeout', 'terhenti'],
    ['budget_exceeded', 'Batas pemakaian AI hari ini sudah habis'],
    ['internal_error', 'Terjadi kesalahan di server'],
    ['kode_baru', 'Terjadi kesalahan di server'],
]);

test('admin hanya melihat run terakhir miliknya', function () {
    assistantRun(['instruction' => 'Instruksi lama']);
    assistantRun(['instruction' => 'Instruksi terbaru', 'status' => 'completed']);
    assistantRun(['instruction' => 'Instruksi admin lain', 'user_id' => User::factory()->create(['role' => 'admin'])->id]);

    Livewire::test(Assistant::class)
        ->assertSee('Instruksi terbaru')
        ->assertDontSee('Instruksi lama')
        ->assertDontSee('Instruksi admin lain');
});

test('email dan nomor telepon dikenali tanpa menolak tanggal, jam, dan harga', function (string $text, bool $passes) {
    expect(validator(['teks' => $text], ['teks' => [new NoContactDetails]])->passes())->toBe($passes);
})->with([
    ['Kirim ke budi@contoh.test', false],
    ['Kirim ke Budi.Santoso+promo@mail.contoh.co.id ya', false],
    ['WA 081234567890', false],
    ['WA 0812-3456-7890', false],
    ['WA 0812 3456 7890', false],
    ['WA +62 812 3456 7890', false],
    ['WA 62812.3456.7890', false],
    ['Telepon (0251) 8312345', false],
    ['Nomor 3201234567890001', false],
    ['Isi jadwal sepi minggu depan, diskon maksimal 30%.', true],
    ['Jadwal 28-12-2026 sampai 03-01-2027', true],
    ['Jadwal 2026-12-28 sampai 2027-01-03', true],
    ['Jadwal 08/12/2026 09/12/2026 10/12/2026', true],
    ['Jam 09.00 12.00 15.30 dan 19:00', true],
    ['Tiket Rp40.000 sampai Rp1.000.000', true],
    ['Studio 1, 2, 3 @ jam 12', true],
]);
