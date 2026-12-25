<?php

use App\Models\AgentProposal;
use App\Models\AgentRun;
use App\Models\Booking;
use App\Models\Movie;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Promo;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;
use App\Services\Agent\AgentContext;
use App\Services\Agent\AgentRunner;
use App\Services\Agent\LlmClient;
use App\Services\Agent\LlmResponse;
use App\Services\Agent\ToolRegistry;
use App\Services\Agent\ToolResult;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Sleep;
use Tests\Support\FakeLlmClient;

beforeEach(function () {
    // Jumat; "minggu depan" adalah 28 Des - 3 Jan
    $this->travelTo(now()->setDate(2026, 12, 25)->setTime(12, 0));
    config([
        'agent.discount_tiers' => '10:30,20:20,30:10',
        'agent.max_discount_percent' => 30,
        'agent.max_quota' => 100,
        'agent.max_discount_tickets' => 4,
    ]);

    $this->movie = Movie::create(['title' => 'Film Uji', 'slug' => 'film-uji', 'duration' => 90]);
    $this->studio = Studio::create(['name' => 'Studio Uji', 'capacity' => 20]);
    $this->run = AgentRun::create([
        'instruction' => 'Isi jadwal sepi minggu depan.',
        'date_from' => '2026-12-28',
        'date_to' => '2027-01-03',
        'max_discount_percent' => 25,
    ]);

    // Riwayat: jam 12 sepi (0%, kelompok A), jam 15 agak sepi (25%, kelompok C)
    foreach (['2026-12-21', '2026-12-22', '2026-12-23'] as $date) {
        targetShow($date, '12:00');
        targetShow($date, '15:00', sold: 5);
    }
    $this->first = targetShow('2026-12-28', '12:00', sold: 2);
    $this->last = targetShow('2026-12-30', '12:00', price: 55000);
    $this->groupC = targetShow('2026-12-29', '15:00');
});

function targetShow(string $date, string $time, int $sold = 0, int $price = 40000): Showtime
{
    $showtime = Showtime::create([
        'movie_id' => test()->movie->id,
        'studio_id' => test()->studio->id,
        'show_date' => $date,
        'start_time' => "{$time}:00",
        'end_time' => '23:00:00',
        'price' => $price,
    ]);

    if ($sold > 0) {
        $booking = Booking::create([
            'user_id' => User::factory()->create()->id,
            'showtime_id' => $showtime->id,
            'booking_code' => 'MVX-UJI-'.fake()->unique()->numerify('######'),
            'total_amount' => 0,
            'status' => 'paid',
        ]);
        foreach (range(1, $sold) as $i) {
            $booking->tickets()->create(['seat_code' => "A{$i}", 'ticket_code' => "TKT-{$booking->id}-{$i}"]);
        }
    }

    return $showtime;
}

/** Konteks yang sudah membaca data wajib. */
function readyContext(): AgentContext
{
    $context = app(AgentContext::class, ['run' => test()->run]);
    $context->markCompleted('get_showtime_occupancy');
    $context->markCompleted('get_active_promos');

    return $context;
}

function propose(AgentContext $context, array $arguments = []): ToolResult
{
    return app(ToolRegistry::class)->call('propose_promo', $arguments + [
        'group' => 'A',
        'name' => 'Nonton Santai',
        'reason' => 'Jam 12 biasanya kosong.',
    ], $context);
}

function proposeCall(string $group, array $arguments = []): LlmResponse
{
    return FakeLlmClient::toolCall('propose_promo', $arguments + [
        'group' => $group,
        'name' => "Promo {$group}",
        'reason' => 'Slot ini biasanya sepi.',
    ]);
}

/** Menjalankan agen sampai data wajib terbaca, lalu melanjutkan dengan naskah ini. */
function runWithProposals(LlmResponse|Throwable|Closure ...$script): AgentRun
{
    Sleep::fake();
    app()->instance(LlmClient::class, new FakeLlmClient(
        FakeLlmClient::toolCall('set_plan', ['steps' => ['Baca jadwal', 'Usulkan promo']]),
        FakeLlmClient::toolCalls(['get_showtime_occupancy'], ['get_active_promos']),
        ...$script,
    ));
    app(AgentRunner::class)->run(test()->run);

    return test()->run->fresh();
}

test('server mengisi jadwal, diskon, batas potongan, kuota, dan masa berlaku', function () {
    $context = readyContext();
    $result = propose($context);

    expect($result->status)->toBe('ok')
        ->and($context->proposals())->toHaveCount(1);

    $proposal = $context->proposals()[0];

    expect($proposal['type'])->toBe('promo')
        ->and($proposal['reason'])->toBe('Jam 12 biasanya kosong.')
        ->and($proposal['payload'])->toBe([
            'group' => 'A',
            'name' => 'Nonton Santai',
            'code' => null,
            'discount_type' => 'percentage',
            'discount_value' => 25, // Batas admin, lebih kecil dari 30%
            'max_discount' => 55000, // 25% x tiket termahal 55.000 x 4 tiket
            'quota' => 38, // 40 kursi, 2 sudah terjual
            'end_date' => '2026-12-30 12:00:00',
            'showtime_ids' => [$this->first->id, $this->last->id],
        ])
        ->and($proposal['evidence']['showtimes'][0])->toBe([
            'id' => $this->first->id,
            'movie' => 'Film Uji',
            'studio' => 'Studio Uji',
            'starts_at' => '2026-12-28 12:00:00',
            'price' => 40000,
            'capacity' => 20,
            'sold' => 2,
            'occupancy' => 10.0,
            'baseline' => 0.0,
            'history_count' => 3,
        ]);
});

test('kuota dibatasi AGENT_MAX_QUOTA', function () {
    config(['agent.max_quota' => 10]);
    propose($context = readyContext());

    expect($context->proposals()[0]['payload']['quota'])->toBe(10);
});

test('usulan berlaku 48 jam, tetapi tidak melewati jadwal target pertama', function (string $now, string $expected) {
    $this->travelTo($now);
    propose($context = readyContext());

    expect($context->proposals()[0]['expires_at']->toDateTimeString())->toBe($expected);
})->with([
    'jadwal masih jauh' => ['2026-12-25 12:00:00', '2026-12-27 12:00:00'],
    'jadwal besok' => ['2026-12-27 20:00:00', '2026-12-28 12:00:00'],
]);

test('LLM diberi tahu isi usulannya dan kelompok yang tersisa', function () {
    $data = propose(readyContext())->data;

    expect($data)->toBe([
        'status' => 'menunggu persetujuan admin',
        'group' => 'A',
        'name' => 'Nonton Santai',
        'discount_percent' => 25,
        'showtime_count' => 2,
        'quota' => 38,
        'groups_left' => ['C'],
    ]);
});

test('usulan ditolak sebelum data wajib dibaca', function (array $completed) {
    $context = app(AgentContext::class, ['run' => $this->run]);
    array_map($context->markCompleted(...), $completed);

    $result = propose($context);

    expect($result->status)->toBe('rejected')
        ->and($result->data['error'])->toContain('get_showtime_occupancy')->toContain('get_active_promos')
        ->and($context->proposals())->toBe([]);
})->with([
    'belum membaca apa pun' => [[]],
    'baru membaca jadwal' => [['get_showtime_occupancy']],
    'baru membaca promo' => [['get_active_promos']],
]);

test('satu kelompok hanya boleh diusulkan sekali', function () {
    $context = readyContext();
    propose($context);
    $second = propose($context, ['name' => 'Nama Lain']);

    expect($second->status)->toBe('rejected')
        ->and($second->data['error'])->toContain('sudah diusulkan')
        ->and($context->proposals())->toHaveCount(1)
        ->and(propose($context, ['group' => 'C', 'name' => 'Nonton Bareng'])->status)->toBe('ok')
        ->and($context->proposals())->toHaveCount(2);
});

test('kelompok tanpa jadwal ditolak dengan daftar kelompok yang ada', function () {
    $result = propose($context = readyContext(), ['group' => 'B']);

    expect($result->status)->toBe('rejected')
        ->and($result->data['error'])->toContain('A, C')
        ->and($context->proposals())->toBe([]);
});

test('usulan ditolak bila tidak ada jadwal yang perlu promo', function () {
    Showtime::whereIn('id', [$this->first->id, $this->last->id, $this->groupC->id])->delete();

    expect(propose(readyContext())->data['error'])->toContain('Tidak ada jadwal yang perlu promo');
});

test('angka kiriman LLM diabaikan dan tercatat', function () {
    $result = propose($context = readyContext(), ['discount_value' => 90, 'showtime_ids' => [$this->groupC->id], 'quota' => 9999]);

    expect($result->status)->toBe('ok')
        ->and($result->ignoredArguments)->toEqualCanonicalizing(['discount_value', 'showtime_ids', 'quota'])
        ->and($context->proposals()[0]['payload'])->toMatchArray(['discount_value' => 25, 'quota' => 38])
        ->and($context->proposals()[0]['payload']['showtime_ids'])->not->toContain($this->groupC->id);
});

test('argumen yang salah ditolak', function (array $arguments) {
    expect(propose($context = readyContext(), $arguments)->status)->toBe('rejected')
        ->and($context->proposals())->toBe([]);
})->with([
    'kelompok tidak dikenal' => [['group' => 'D']],
    'kelompok huruf kecil' => [['group' => 'a']],
    'nama kosong' => [['name' => ' ']],
    'nama terlalu panjang' => [['name' => str_repeat('x', 101)]],
    'nama bukan teks' => [['name' => ['x']]],
    'alasan kosong' => [['reason' => '']],
    'alasan terlalu panjang' => [['reason' => str_repeat('x', 501)]],
]);

test('nama promo tidak boleh menyebut diskon yang berbeda', function (string $name, string $status) {
    // Nama ini dibaca penonton
    expect(propose(readyContext(), ['name' => $name])->status)->toBe($status);
})->with([
    ['Diskon 90% Semua Film', 'rejected'],
    ['Diskon 90 persen', 'rejected'],
    ['Hemat 25% sampai 50%', 'rejected'],
    ['Hemat 25,5%', 'rejected'],
    ['Hemat 25% Jam 12', 'ok'],
    ['Hemat 25 Persen', 'ok'],
    ['Nonton Jam 12', 'ok'],
]);

test('nama promo tidak boleh menyebut film atau hari yang tidak mencakup semua jadwalnya', function (string $name, string $status) {
    // Kelompok A: Film Uji hari Senin dan Film Lain hari Rabu; kelompok C memutar Film Ketiga
    $this->last->update(['movie_id' => Movie::create(['title' => 'Film Lain', 'slug' => 'film-lain', 'duration' => 90])->id]);
    $this->groupC->update(['movie_id' => Movie::create(['title' => 'Film Ketiga', 'slug' => 'film-ketiga', 'duration' => 90])->id]);

    expect(propose(readyContext(), ['name' => $name])->status)->toBe($status);
})->with([
    'satu dari dua film' => ['Hemat Nonton FILM UJI', 'rejected'],
    'film di kelompok lain' => ['Hemat Nonton Film Ketiga', 'rejected'],
    'satu dari dua hari' => ['Senin Hemat', 'rejected'],
    'hari lain' => ['Hemat hari Minggu', 'rejected'],
    'dua hari yang benar' => ['Hemat Senin dan Rabu', 'ok'],
    'minggu sebagai pekan' => ['Hemat Minggu Depan', 'ok'],
    'bagian dari kata lain' => ['Film Ujian Hemat', 'ok'],
    'tanpa film dan hari' => ['Hemat Nonton Siang', 'ok'],
]);

test('nama promo tidak boleh memuat klaim yang tidak cocok dengan jadwalnya', function (string $group, string $name, string $status) {
    // Kelompok A tayang jam 12.00 hari Senin dan Rabu; kelompok C jam 15.00
    $category = ProductCategory::create(['name' => 'Camilan']);
    foreach (['Nachos Keju', 'Paket Berdua', 'Nonton Hemat Combo'] as $product) {
        Product::create(['product_category_id' => $category->id, 'name' => $product, 'price' => 30000]);
    }

    expect(propose(readyContext(), ['group' => $group, 'name' => $name])->status)->toBe($status);
})->with([
    'produk' => ['A', 'Nonton Nachos Keju 25%', 'rejected'],
    'sebagian nama produk' => ['A', 'Nonton Sambil Nachos', 'rejected'],
    'nama paket' => ['A', 'Nonton Paket Berdua', 'rejected'],
    'camilan secara umum' => ['A', 'Nonton dan Ngemil Lebih Hemat', 'ok'],
    'kata umum di nama produk' => ['A', 'Nonton Hemat 25%', 'ok'],
    'malam' => ['A', 'Malam Hemat', 'rejected'],
    'siang' => ['A', 'Siang Hemat', 'ok'],
    'sore untuk jam 12' => ['A', 'Sore Santai', 'rejected'],
    'sore' => ['C', 'Sore Santai', 'ok'],
    'siang untuk jam 15' => ['C', 'Siang Santai', 'rejected'],
    'siang dan sore untuk jam 12' => ['A', 'Siang dan Sore Hemat', 'rejected'],
    'akhir pekan' => ['A', 'Hemat Akhir Pekan', 'rejected'],
    'hari kerja' => ['A', 'Hemat Hari Kerja', 'ok'],
    'gratis' => ['A', 'Nonton Gratis', 'rejected'],
    'favorit' => ['A', 'Jadwal Favorit', 'rejected'],
    'film terbaru' => ['A', 'Hemat Film Terbaru', 'rejected'],
]);

test('jam 14.45 boleh disebut siang atau sore', function (string $name, string $status) {
    Showtime::whereIn('id', [$this->first->id, $this->last->id])->delete();
    foreach (['2026-12-21', '2026-12-22', '2026-12-23', '2026-12-29'] as $date) {
        targetShow($date, '14:45');
    }

    expect(propose(readyContext(), ['name' => $name])->status)->toBe($status);
})->with([['Siang Hemat', 'ok'], ['Sore Hemat', 'ok'], ['Malam Hemat', 'rejected']]);

test('dua kata waktu boleh dipakai bila keduanya memang mencakup semua jadwalnya', function (string $name, string $status) {
    // Kelompok A: jam 12.00 dan 16.00
    foreach (['2026-12-21', '2026-12-22', '2026-12-23', '2026-12-29'] as $date) {
        targetShow($date, '16:00');
    }

    expect(propose(readyContext(), ['name' => $name])->status)->toBe($status);
})->with([['Hemat Siang dan Sore', 'ok'], ['Siang Hemat', 'rejected'], ['Hemat Siang, Sore, dan Malam', 'rejected']]);

test('nama yang ditolak dua kali diganti server, supaya run tidak habis untuk nama', function () {
    $context = readyContext();

    expect(propose($context, ['name' => 'Malam Hemat'])->status)->toBe('rejected')
        ->and($context->proposals())->toBe([])
        ->and($result = propose($context, ['name' => 'Diskon 90%', 'reason' => 'Rata-rata hanya 70%.']))->status->toBe('ok')
        ->and($result->data['name'])->toBe('Nonton Hemat 25%')
        ->and($context->proposals()[0]['payload']['name'])->toBe('Nonton Hemat 25%')
        ->and($context->proposals()[0]['reason'])->toBe('Rata-rata kursi terisi 0% pada jam 12:00.');

    // Kelompok lain tetap mendapat kesempatan memperbaiki
    expect(propose($context, ['group' => 'C', 'name' => 'Malam Hemat'])->status)->toBe('rejected');
});

test('dua kelompok tidak boleh memakai nama yang sama', function () {
    $context = readyContext();
    propose($context, ['name' => 'Nonton Santai']);

    expect(propose($context, ['group' => 'C', 'name' => 'nonton santai '])->status)->toBe('rejected')
        ->and(propose($context, ['group' => 'C', 'name' => 'nonton santai '])->data['name'])->toBe('Nonton Hemat 10%');
});

test('angka desimal di alasan memakai koma', function () {
    propose($context = readyContext(), ['group' => 'C', 'reason' => 'Rata-rata 25.0% atau 25.0 pada jam 15.00, harga Rp40.000.']);

    expect($context->proposals()[0]['reason'])->toBe('Rata-rata 25,0% atau 25,0 pada jam 15.00, harga Rp40.000.');
});

test('alasan hanya boleh memakai angka dari kelompoknya', function (string $reason, string $status) {
    expect(propose(readyContext(), ['group' => 'C', 'reason' => $reason])->status)->toBe($status);
})->with([
    'rata-rata yang benar' => ['Rata-rata kursi terisi 25%, jadi diberi diskon 10%.', 'ok'],
    'dibulatkan' => ['Rata-rata sekitar 25,4%.', 'ok'],
    'dibulatkan ke bawah' => ['Rata-rata sekitar 24,1%.', 'ok'],
    'selisih satu' => ['Rata-rata sekitar 24%.', 'rejected'],
    'angka karangan' => ['Rata-rata hanya 3%.', 'rejected'],
    'pasti untung' => ['Promo ini pasti untung.', 'rejected'],
    'nama kolom yang disalin Gemini' => ['Average baseline percent adalah 25 dan start times adalah 15:00.', 'rejected'],
    'nama kolom asli' => ['Nilai average_baseline_percent 25%.', 'rejected'],
    'tanpa angka' => ['Slot ini biasanya sepi.', 'ok'],
]);

test('nama film boleh dipakai bila semua jadwalnya memutar film itu', function () {
    expect(propose(readyContext(), ['name' => 'Hemat Nonton Film Uji'])->status)->toBe('ok');
});

test('potongan nol ditolak karena berarti tanpa batas', function (array $config, int $price) {
    config($config);
    Showtime::whereIn('id', [$this->first->id, $this->last->id])->update(['price' => $price]);

    expect(propose($context = readyContext())->status)->toBe('rejected')
        ->and($context->proposals())->toBe([]);
})->with([
    'batas tiket nol' => [['agent.max_discount_tickets' => 0], 40000],
    'kuota nol' => [['agent.max_quota' => 0], 40000],
    'tiket gratis' => [[], 0],
]);

test('usulan tersimpan di akhir run tanpa membuat promo', function () {
    $run = runWithProposals(
        proposeCall('A'),
        function () {
            expect(AgentProposal::count())->toBe(0);

            return proposeCall('C');
        },
        FakeLlmClient::text('Dua usulan menunggu persetujuan.'),
    );

    expect($run->status)->toBe('completed')
        ->and($run->proposals->map(fn ($proposal) => [$proposal->status, $proposal->payload['group'], $proposal->payload['discount_value']])->all())
        ->toBe([['pending', 'A', 25], ['pending', 'C', 10]])
        ->and($run->coverage)->toBe([
            'proposed' => [$this->first->id, $this->groupC->id, $this->last->id],
            'missed' => [],
            'targeted' => [],
            'insufficient' => [],
        ])
        ->and(Promo::count())->toBe(0);
});

test('jadwal dari kelompok yang tidak diusulkan tercatat terlewat', function () {
    $run = runWithProposals(proposeCall('A'), FakeLlmClient::text('Semua jadwal sudah diusulkan.'), FakeLlmClient::text('Semua jadwal sudah diusulkan.'));

    expect($run->coverage)->toBe([
        'proposed' => [$this->first->id, $this->last->id],
        'missed' => [$this->groupC->id],
        'targeted' => [],
        'insufficient' => [],
    ]);
});

test('run yang gagal tidak meninggalkan usulan', function (Closure $failure) {
    Exceptions::fake();
    $run = runWithProposals(proposeCall('A'), ...$failure());

    expect($run->status)->toBe('failed')->and(AgentProposal::count())->toBe(0);
})->with([
    'LLM rusak' => [fn () => [new RuntimeException('Rusak.')]],
    'berputar-putar' => [fn () => array_fill(0, 3, FakeLlmClient::toolCall('get_top_snacks'))],
    'ditandai gagal pihak lain' => [fn () => [function () {
        AgentRun::query()->update(['status' => 'failed']);

        return FakeLlmClient::text('Selesai.');
    }]],
]);

test('usulan yang gagal disimpan menggagalkan seluruh run', function () {
    Exceptions::fake();
    AgentProposal::creating(fn (AgentProposal $proposal) => $proposal->payload['group'] === 'C'
        ? throw new RuntimeException('Basis data penuh.')
        : null);

    $run = runWithProposals(proposeCall('A'), proposeCall('C'), FakeLlmClient::text('Selesai.'));

    expect($run->status)->toBe('failed')
        ->and($run->error_code)->toBe('internal_error')
        ->and(AgentProposal::count())->toBe(0);
});

test('jadwal yang baru diusulkan tidak diusulkan lagi oleh run berikutnya', function () {
    runWithProposals(proposeCall('A'), FakeLlmClient::text('Selesai.'), FakeLlmClient::text('Selesai.'));

    $this->run = AgentRun::create($this->run->only(['instruction', 'date_from', 'date_to', 'max_discount_percent']));

    expect(propose(readyContext())->status)->toBe('rejected')
        ->and(propose(readyContext(), ['group' => 'C'])->status)->toBe('ok');
});

test('LLM diberi tahu cara mengusulkan dan bahwa usulannya belum berlaku', function () {
    $llm = new FakeLlmClient(new RuntimeException('Cukup.'));
    app()->instance(LlmClient::class, $llm);
    Exceptions::fake();
    app(AgentRunner::class)->run($this->run);

    expect($llm->requests[0]['messages'][0]['content'])->toContain('propose_promo')->toContain('belum berlaku');
});
