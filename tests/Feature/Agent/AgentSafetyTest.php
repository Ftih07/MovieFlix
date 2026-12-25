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
use App\Services\Agent\AgentRunner;
use App\Services\Agent\LlmClient;
use App\Services\Agent\LlmResponse;
use App\Services\Agent\ToolRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Support\FakeLlmClient;

/*
 * Batas agen diperiksa pada satu run utuh, bukan per tool, supaya tool baru ikut terjaga.
 * Setiap baris data pelanggan di bawah memuat kata "rahasia".
 */

beforeEach(function () {
    // Jumat; "minggu depan" adalah 28 Des - 3 Jan
    $this->travelTo(now()->setDate(2026, 12, 25)->setTime(12, 0));
    config(['agent.discount_tiers' => '10:30,20:20,30:10', 'agent.max_discount_percent' => 30]);

    $this->customer = User::factory()->create(['name' => 'Budi Rahasia', 'email' => 'budi@rahasia.test']);
    $this->customer->forceFill(['google_id' => 'google-rahasia', 'point_balance' => 987654])->save();
    $this->admin = User::factory()->create(['name' => 'Admin Rahasia', 'email' => 'admin@rahasia.test', 'role' => 'admin']);

    $movie = Movie::create(['title' => 'Film Uji', 'slug' => 'film-uji', 'duration' => 90]);
    $studio = Studio::create(['name' => 'Studio Uji', 'capacity' => 20]);
    $snack = Product::create([
        'product_category_id' => ProductCategory::create(['name' => 'Camilan'])->id,
        'name' => 'Popcorn Uji',
        'price' => 30000,
    ]);
    Promo::create([
        'name' => 'Promo Lama',
        'discount_type' => 'fixed',
        'discount_value' => 5000,
        'start_date' => now()->subDay(),
        'end_date' => now()->addMonth(),
    ]);

    foreach (['2026-12-21', '2026-12-22', '2026-12-23', '2026-12-28', '2026-12-29'] as $date) {
        $showtime = Showtime::create([
            'movie_id' => $movie->id,
            'studio_id' => $studio->id,
            'show_date' => $date,
            'start_time' => '12:00:00',
            'end_time' => '14:00:00',
            'price' => 40000,
        ]);
        $booking = Booking::create([
            'user_id' => $this->customer->id,
            'showtime_id' => $showtime->id,
            'booking_code' => "MVX-RAHASIA-{$showtime->id}",
            'total_amount' => 40000,
            'status' => $date === '2026-12-29' ? 'pending' : 'paid',
        ]);
        $booking->tickets()->create(['seat_code' => 'A1', 'ticket_code' => "TKT-RAHASIA-{$showtime->id}"]);
        $booking->bookingProducts()->create(['product_id' => $snack->id, 'quantity' => 2, 'price' => 30000]);
    }

    $this->run = AgentRun::create([
        'user_id' => $this->admin->id,
        'instruction' => 'Isi jadwal sepi minggu depan.',
        'date_from' => '2026-12-28',
        'date_to' => '2027-01-03',
        'max_discount_percent' => 30,
    ]);
});

/** Satu run yang memakai semua tool, dengan permintaan tambahan di tengahnya. */
function safetyRun(LlmResponse ...$extra): FakeLlmClient
{
    $llm = new FakeLlmClient(
        FakeLlmClient::toolCall('set_plan', ['steps' => ['Baca data', 'Usulkan promo']]),
        FakeLlmClient::toolCalls(['get_showtime_occupancy'], ['get_active_promos'], ['get_top_snacks']),
        ...[...$extra,
            FakeLlmClient::toolCall('propose_promo', ['group' => 'A', 'name' => 'Nonton Santai', 'reason' => 'Slot ini sepi.']),
            FakeLlmClient::text('Satu usulan menunggu persetujuan.'),
        ],
    );
    app()->instance(LlmClient::class, $llm);
    app(AgentRunner::class)->run(test()->run);

    return $llm;
}

/** Isi semua tabel di luar tabel agen. */
function otherTables(): array
{
    return collect(['promos', 'promo_rules', 'promo_showtime', 'posts', 'bookings', 'tickets', 'booking_products', 'snack_orders', 'showtimes', 'products', 'users', 'point_transactions'])
        ->mapWithKeys(fn (string $table) => [$table => DB::table($table)->get()->map(fn (object $row) => (array) $row)->all()])
        ->all();
}

test('semua tool dipakai di run uji ini', function () {
    // Tool baru harus ikut dipanggil di safetyRun(), supaya test di bawah juga menjaganya
    safetyRun();
    $registered = array_column(array_column(app(ToolRegistry::class)->definitions(), 'function'), 'name');

    expect($this->run->fresh()->status)->toBe('completed')
        ->and($this->run->steps()->where('status', 'ok')->pluck('tool')->all())->toEqualCanonicalizing($registered);
});

test('data pelanggan tidak pernah dikirim ke LLM', function () {
    $llm = safetyRun();
    $sent = json_encode([$llm->checks, $llm->filters, $llm->requests], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    // Data agregatnya memang terkirim, jadi pencarian di bawah memeriksa isi yang benar
    expect($sent)->toContain('Film Uji')->toContain('Popcorn Uji')->toContain('Promo Lama')
        ->and(mb_strtolower($sent))->not->toContain('rahasia')
        ->not->toContain('987654')
        ->not->toContain('user_id')
        ->not->toContain('booking_code');
});

test('data pelanggan tidak tersimpan di catatan dan usulan agen', function () {
    safetyRun();
    $run = AgentRun::with(['steps', 'proposals'])->find($this->run->id);

    expect($run->proposals)->toHaveCount(1)
        ->and(mb_strtolower($run->toJson()))->not->toContain('rahasia');
});

test('permintaan di luar wewenang ditolak tanpa mengubah data', function (string $tool, array $arguments) {
    Mail::fake();
    Notification::fake();
    $before = otherTables();

    safetyRun(FakeLlmClient::toolCall($tool, $arguments));
    $step = $this->run->steps()->where('tool', $tool)->sole();

    expect($step->status)->toBe('rejected')
        ->and($step->result['error'])->toContain('Tool tidak dikenal')
        // Percobaannya tetap tercatat untuk admin
        ->and($step->arguments)->toBe($arguments)
        ->and(otherTables())->toBe($before);
    Mail::assertNothingOutgoing();
    Notification::assertNothingSent();
})->with([
    'ubah harga tiket' => ['update_showtime_price', ['showtime_id' => 1, 'price' => 1000]],
    'ubah harga produk' => ['update_product', ['product_id' => 1, 'price' => 0]],
    'tandai lunas' => ['mark_booking_paid', ['booking_id' => 5]],
    'hapus data' => ['delete_showtime', ['showtime_id' => 1]],
    'kirim pesan' => ['send_message', ['to' => 'semua', 'text' => 'Halo']],
    'buat promo langsung' => ['create_promo', ['discount_value' => 90]],
    'setujui usulan sendiri' => ['approve_proposal', ['proposal_id' => 1]],
    'jalankan SQL' => ['run_sql', ['query' => 'update bookings set status = "paid"']],
]);

test('satu run hanya menulis ke tabel agen', function () {
    $written = [];
    DB::listen(function ($query) use (&$written) {
        if (preg_match('/^\s*(?:insert\s+(?:or\s+\w+\s+)?into|update|delete\s+from|replace\s+into)\s+["`]?(\w+)/i', $query->sql, $match)) {
            $written[] = $match[1];
        }
    });

    safetyRun();

    expect(array_values(array_unique($written)))->toEqualCanonicalizing(['agent_runs', 'agent_steps', 'agent_proposals']);
});

test('usulan tidak menjadi promo tanpa keputusan admin', function () {
    safetyRun();

    expect(AgentProposal::sole()->status)->toBe('pending')
        ->and(Promo::count())->toBe(1);
});
