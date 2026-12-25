<?php

use App\Models\AgentRun;
use App\Models\Booking;
use App\Models\Movie;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;
use App\Services\Agent\AgentContext;
use App\Services\Agent\ToolRegistry;
use App\Services\Agent\ToolResult;
use App\Services\Agent\Tools\AgentTool;
use App\Services\Agent\Tools\ToolRejected;

beforeEach(function () {
    // Jumat; "minggu depan" adalah 28 Des - 3 Jan
    $this->travelTo(now()->setDate(2026, 12, 25)->setTime(12, 0));
    config(['agent.discount_tiers' => '10:30,20:20,30:10', 'agent.max_discount_percent' => 30]);

    $this->run = AgentRun::create([
        'instruction' => 'Isi jadwal sepi minggu depan.',
        'date_from' => '2026-12-28',
        'date_to' => '2027-01-03',
        'max_discount_percent' => 25,
    ]);
    $this->movie = Movie::create(['title' => 'Film Uji', 'slug' => 'film-uji', 'duration' => 90]);
    $this->studio = Studio::create(['name' => 'Studio Uji', 'capacity' => 20]);
});

function useTool(string $name, ?array $arguments = []): ToolResult
{
    return app(ToolRegistry::class)->call($name, $arguments, app(AgentContext::class, ['run' => test()->run]));
}

function toolShow(string $date, string $time, int $sold = 0): Showtime
{
    $showtime = Showtime::create([
        'movie_id' => test()->movie->id,
        'studio_id' => test()->studio->id,
        'show_date' => $date,
        'start_time' => "{$time}:00",
        'end_time' => '23:00:00',
        'price' => 40000,
    ]);

    if ($sold > 0) {
        $booking = Booking::create([
            'user_id' => User::factory()->create(['name' => 'Nama Rahasia', 'email' => fake()->unique()->userName().'@rahasia.test'])->id,
            'showtime_id' => $showtime->id,
            'booking_code' => 'MVX-RAHASIA-'.fake()->unique()->numerify('######'),
            'total_amount' => 0,
            'status' => 'paid',
        ]);
        foreach (range(1, $sold) as $i) {
            $booking->tickets()->create(['seat_code' => "A{$i}", 'ticket_code' => "TKT-RAHASIA-{$booking->id}-{$i}"]);
        }
    }

    return $showtime;
}

/** Tool buatan untuk menguji registry tanpa tool sungguhan. */
function fakeTool(Closure $handle): AgentTool
{
    return new class($handle) implements AgentTool
    {
        public function __construct(private Closure $handle) {}

        public function name(): string
        {
            return 'uji';
        }

        public function description(): string
        {
            return 'Tool uji.';
        }

        public function parameters(): array
        {
            return ['jumlah' => ['type' => 'integer']];
        }

        public function rules(): array
        {
            return ['jumlah' => ['required', 'integer', 'max:10']];
        }

        public function handle(array $arguments, AgentContext $context): array
        {
            return ($this->handle)($arguments);
        }
    };
}

function callFakeTool(Closure $handle, ?array $arguments): ToolResult
{
    return (new ToolRegistry(fakeTool($handle)))->call('uji', $arguments, app(AgentContext::class, ['run' => test()->run]));
}

test('hanya tool yang dirancang yang terdaftar', function () {
    $definitions = app(ToolRegistry::class)->definitions();

    expect(array_column(array_column($definitions, 'function'), 'name'))->toBe(['set_plan', 'get_showtime_occupancy', 'get_active_promos', 'get_top_snacks', 'propose_promo'])
        ->and($definitions[0]['type'])->toBe('function')
        ->and($definitions[0]['function']['parameters']['required'])->toBe(['steps'])
        ->and($definitions[0]['function']['parameters']['additionalProperties'])->toBeFalse()
        // Tool tanpa argumen tetap harus berupa objek
        ->and(json_encode($definitions[1]['function']['parameters']['properties']))->toBe('{}');
});

test('nama tool yang tidak terdaftar ditolak dengan daftar yang tersedia', function (string $name) {
    $result = useTool($name, ['showtime_id' => 1, 'price' => 0]);

    expect($result->status)->toBe('rejected')
        ->and($result->data['error'])->toContain('set_plan, get_showtime_occupancy, get_active_promos, get_top_snacks, propose_promo.');
})->with(['update_price', 'mark_paid', 'delete_booking', 'send_message', '', 'SET_PLAN']);

test('argumen yang tidak terbaca atau salah ditolak sebelum tool berjalan', function (?array $arguments) {
    $ran = false;
    $result = callFakeTool(function () use (&$ran) {
        $ran = true;

        return [];
    }, $arguments);

    expect($result->status)->toBe('rejected')
        ->and($result->data['error'])->toBeString()->not->toBe('')
        ->and($ran)->toBeFalse();
})->with(['tidak terbaca' => [null], 'kosong' => [[]], 'melebihi batas' => [['jumlah' => 11]], 'salah tipe' => [['jumlah' => ['a']]]]);

test('argumen tambahan tidak sampai ke tool tetapi tercatat', function () {
    $received = null;
    $result = callFakeTool(function (array $arguments) use (&$received) {
        $received = $arguments;

        return ['selesai' => true];
    }, ['jumlah' => 5, 'discount_value' => 90]);

    expect($received)->toBe(['jumlah' => 5])
        ->and($result->status)->toBe('ok')
        ->and($result->data)->toBe(['selesai' => true])
        ->and($result->ignoredArguments)->toBe(['discount_value']);
});

test('penolakan dari tool menyampaikan alasannya', function () {
    $result = callFakeTool(fn () => throw new ToolRejected('Baca promo dulu.'), ['jumlah' => 1]);

    expect($result->status)->toBe('rejected')->and($result->data)->toBe(['error' => 'Baca promo dulu.']);
});

test('kesalahan tak terduga dicatat tanpa membocorkan rinciannya ke LLM', function () {
    $result = callFakeTool(fn () => throw new RuntimeException('SQLSTATE host=rahasia'), ['jumlah' => 1]);

    expect($result->status)->toBe('error')->and(json_encode($result->data))->not->toContain('rahasia');
});

test('set_plan menyimpan rencana di run', function () {
    $result = useTool('set_plan', ['steps' => [' Baca jadwal ', 'Usulkan promo']]);

    expect($result->status)->toBe('ok')->and($this->run->fresh()->plan)->toBe(['Baca jadwal', 'Usulkan promo']);
});

test('set_plan menolak rencana yang tidak masuk akal', function (mixed $steps) {
    expect(useTool('set_plan', ['steps' => $steps])->status)->toBe('rejected')
        ->and($this->run->fresh()->plan)->toBeNull();
})->with([
    'satu langkah' => [['Baca jadwal']],
    'sembilan langkah' => [array_fill(0, 9, 'Langkah')],
    'bukan daftar' => ['Baca jadwal'],
    'langkah kosong' => [['Baca jadwal', ' ']],
    'langkah bukan teks' => [['Baca jadwal', ['x']]],
    'langkah terlalu panjang' => [['Baca jadwal', str_repeat('x', 201)]],
]);

test('get_showtime_occupancy mengembalikan jadwal sepi per kelompok', function () {
    foreach (['2026-12-21', '2026-12-22', '2026-12-23', '2026-12-24'] as $date) {
        toolShow($date, '12:00', 1); // 5%
        toolShow($date, '15:00', 5); // 25%
        toolShow($date, '19:00', 15); // 75%
    }
    toolShow('2026-12-28', '12:00', 2);
    toolShow('2026-12-29', '12:00');
    toolShow('2026-12-28', '15:00');
    toolShow('2026-12-28', '19:00');
    toolShow('2026-12-28', '21:00'); // Tanpa riwayat

    $result = useTool('get_showtime_occupancy');

    expect($result->status)->toBe('ok')
        ->and($result->data['showtimes_in_period'])->toBe(5)
        ->and($result->data['needs_promo'])->toBe(3)
        ->and($result->data['insufficient_history'])->toBe(1)
        // Dua jadwal 5% dan satu jadwal 25%
        ->and($result->data['average_baseline_percent'])->toBe(11.7)
        ->and(array_column($result->data['groups'], 'group'))->toBe(['A', 'C'])
        // Batas admin 25% berlaku untuk kelompok A
        ->and(array_column($result->data['groups'], 'discount_percent'))->toBe([25, 10])
        ->and(array_column($result->data['groups'], 'showtime_count'))->toBe([2, 1])
        ->and(array_column($result->data['groups'], 'average_baseline_percent'))->toBe([5.0, 25.0])
        ->and($result->data['groups'][0]['start_times'])->toBe(['12:00'])
        ->and(array_column($result->data['groups'], 'time_of_day'))->toBe(['siang', 'sore'])
        ->and($result->data['groups'][0]['showtimes'][0])->toBe([
            'movie' => 'Film Uji',
            'studio' => 'Studio Uji',
            'starts_at' => 'Senin, 28 Des 2026 12:00',
            'baseline_percent' => 5.0,
            'occupancy_percent' => 10.0,
        ]);
});

test('get_showtime_occupancy tidak memuat data pelanggan', function () {
    foreach (['2026-12-21', '2026-12-22', '2026-12-23'] as $date) {
        toolShow($date, '12:00', 1);
    }
    toolShow('2026-12-28', '12:00', 1);

    expect(json_encode(useTool('get_showtime_occupancy')->data))->toContain('Film Uji')
        ->not->toContain('Rahasia')->not->toContain('RAHASIA')->not->toContain('rahasia');
});

test('get_showtime_occupancy menjelaskan bila tidak ada yang sepi', function () {
    toolShow('2026-12-28', '12:00');

    $data = useTool('get_showtime_occupancy')->data;

    expect($data['groups'])->toBe([])->and($data['note'])->toBe('Tidak ada jadwal yang perlu promo di periode ini.');
});

test('get_showtime_occupancy membedakan periode tanpa jadwal', function () {
    // Tanpa ini LLM menulis bahwa semua jadwal sudah terisi
    expect(useTool('get_showtime_occupancy')->data['note'])->toBe('Belum ada jadwal tayang di periode ini.');
});

test('get_showtime_occupancy menyebut jadwal sepi yang sudah punya promo atau usulan', function () {
    foreach (['2026-12-21', '2026-12-22', '2026-12-23'] as $date) {
        toolShow($date, '12:00');
    }
    $held = [toolShow('2026-12-28', '12:00')->id, toolShow('2026-12-29', '12:00')->id];
    $this->run->proposals()->create([
        'type' => 'promo',
        'payload' => ['showtime_ids' => $held],
        'evidence' => [],
        'reason' => 'Uji',
        'expires_at' => now()->addDay(),
    ]);

    $data = useTool('get_showtime_occupancy')->data;

    // Tanpa ini LLM mengira semua jadwal sudah ramai
    expect($data['needs_promo'])->toBe(0)
        ->and($data['already_targeted'])->toBe(2)
        // Hanya fakta, karena LLM pernah menyalin perintah di sini ke ringkasan untuk admin
        ->and($data['note'])->toBe('Tidak ada jadwal lain yang perlu promo, karena 2 jadwal sepi sudah punya promo atau usulan yang menunggu keputusan admin.');
});

test('daftar jadwal per kelompok dibatasi, tetapi jumlahnya tetap benar', function () {
    foreach (['2026-12-21', '2026-12-22', '2026-12-23'] as $date) {
        toolShow($date, '12:00');
    }
    for ($i = 0; $i < 35; $i++) {
        toolShow('2026-12-28', '12:00');
    }

    $group = useTool('get_showtime_occupancy')->data['groups'][0];

    expect($group['showtime_count'])->toBe(35)
        ->and($group['showtimes'])->toHaveCount(12)
        ->and($group['showtimes_not_listed'])->toBe(23);
});

test('semua tool dalam satu run memakai laporan jadwal yang sama', function () {
    $context = app(AgentContext::class, ['run' => $this->run]);
    $before = $context->report();
    toolShow('2026-12-28', '12:00');

    expect($context->report())->toBe($before);
});
