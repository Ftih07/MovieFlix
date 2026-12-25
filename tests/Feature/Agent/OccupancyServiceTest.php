<?php

use App\Models\AgentProposal;
use App\Models\AgentRun;
use App\Models\Booking;
use App\Models\Movie;
use App\Models\Promo;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Agent\DiscountTiers;
use App\Services\Agent\OccupancyReport;
use App\Services\Agent\OccupancyService;
use App\Services\Agent\PeriodResolver;
use Illuminate\Support\Facades\DB;

// Empat hari kerja sebelum Jumat 25 Desember 2026
const WEEKDAYS = ['2026-12-21', '2026-12-22', '2026-12-23', '2026-12-24'];

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 12, 25)->setTime(12, 0));
    config(['agent.discount_tiers' => '10:30,20:20,30:10', 'agent.max_discount_percent' => 30]);

    $this->movie = Movie::create(['title' => 'Film Uji', 'slug' => 'film-uji', 'duration' => 90]);
    $this->studio = Studio::create(['name' => 'Studio Uji', 'capacity' => 100]);
    $this->customer = User::factory()->create();
});

function showAt(string $date, string $time = '12:00', int $sold = 0, ?Studio $studio = null, string $status = 'paid'): Showtime
{
    $showtime = Showtime::create([
        'movie_id' => test()->movie->id,
        'studio_id' => ($studio ?? test()->studio)->id,
        'show_date' => $date,
        'start_time' => "{$time}:00",
        'end_time' => '23:00:00',
        'price' => 40000,
    ]);
    sellTickets($showtime, $sold, $status);

    return $showtime;
}

function sellTickets(Showtime $showtime, int $count, string $status = 'paid'): void
{
    if ($count === 0) {
        return;
    }

    $booking = Booking::create([
        'user_id' => test()->customer->id,
        'showtime_id' => $showtime->id,
        'booking_code' => 'MVX-UJI-'.fake()->unique()->numerify('######'),
        'subtotal_amount' => 0,
        'total_amount' => 0,
        'status' => $status,
    ]);
    Ticket::insert(array_map(fn (int $i) => [
        'booking_id' => $booking->id,
        'seat_code' => "X{$i}",
        'ticket_code' => "TKT-{$booking->id}-{$i}",
    ], range(1, $count)));
}

/** Riwayat slot hari kerja pukul 12.00 dengan jumlah tiket terjual yang sama di setiap jadwal. */
function weekdayHistory(int $sold, ?Studio $studio = null): void
{
    foreach (WEEKDAYS as $date) {
        showAt($date, sold: $sold, studio: $studio);
    }
}

function nextWeek(int $maxDiscount = 30): OccupancyReport
{
    return app(OccupancyService::class)->report((new PeriodResolver)->resolve(PeriodResolver::NEXT_WEEK), $maxDiscount);
}

test('nilai tepat di batas masuk kelompok yang benar', function (int $sold, ?string $group, ?int $discount) {
    weekdayHistory($sold);
    $target = showAt('2026-12-28');

    $show = nextWeek()->showtimes->sole();

    expect($show->id)->toBe($target->id)
        ->and($show->baseline)->toBe((float) $sold)
        ->and($show->needsPromo)->toBe($group !== null)
        ->and($show->group)->toBe($group)
        ->and($show->discountPercent)->toBe($discount);
})->with([
    [0, 'A', 30],
    [9, 'A', 30],
    [10, 'B', 20],
    [19, 'B', 20],
    [20, 'C', 10],
    [29, 'C', 10],
    [30, null, null],
    [80, null, null],
]);

test('kelompok ditentukan dari angka yang ditampilkan, bukan angka sebelum dibulatkan', function () {
    $studio = Studio::create(['name' => 'Studio Besar', 'capacity' => 1000]);
    // 399 dari 4.000 kursi = 9,975%, tampil sebagai 10,0%
    foreach ([99, 100, 100, 100] as $i => $sold) {
        showAt(WEEKDAYS[$i], sold: $sold, studio: $studio);
    }
    showAt('2026-12-28', studio: $studio);

    $show = nextWeek()->showtimes->sole();

    expect($show->baseline)->toBe(10.0)->and($show->group)->toBe('B');
});

test('hanya tiket dari booking lunas yang dihitung', function (string $status) {
    weekdayHistory(5);
    foreach (Showtime::all() as $showtime) {
        sellTickets($showtime, 50, $status);
    }
    $target = showAt('2026-12-28', sold: 2);
    sellTickets($target, 50, $status);

    $show = nextWeek()->showtimes->sole();

    expect($show->baseline)->toBe(5.0)
        ->and($show->occupancy)->toBe(2.0)
        ->and($show->sold)->toBe(2)
        ->and($show->needsPromo)->toBeTrue();
})->with(['pending', 'failed', 'expired', 'canceled']);

test('riwayat slot lain tidak ikut dihitung', function () {
    weekdayHistory(5);
    $other = Studio::create(['name' => 'Studio Lain', 'capacity' => 100]);
    foreach (WEEKDAYS as $date) {
        showAt($date, sold: 90, studio: $other);
        showAt($date, '19:00', sold: 90);
    }
    // Jumat, Sabtu, Minggu di jam dan studio yang sama
    foreach (['2026-12-18', '2026-12-19', '2026-12-20'] as $date) {
        showAt($date, sold: 60);
    }
    $monday = showAt('2026-12-28');
    $friday = showAt('2027-01-01');

    $shows = nextWeek()->showtimes->keyBy('id');

    expect($shows[$monday->id]->baseline)->toBe(5.0)
        ->and($shows[$friday->id]->baseline)->toBe(60.0);
});

test('riwayat hanya 28 hari terakhir dan hanya jadwal yang sudah mulai', function () {
    foreach (['2026-12-18', '2026-12-19', '2026-12-20'] as $date) {
        showAt($date, sold: 10);
    }
    showAt('2026-11-27', sold: 10); // Tepat 28 hari
    showAt('2026-11-22', sold: 90); // Terlalu lama
    showAt('2026-12-26', sold: 90); // Belum mulai
    $target = showAt('2027-01-01');

    $show = nextWeek()->showtimes->firstWhere('id', $target->id);

    expect($show->baseline)->toBe(10.0)->and($show->historyCount)->toBe(4);
});

test('riwayat kurang dari 3 jadwal ditandai dan tidak diusulkan', function () {
    showAt(WEEKDAYS[0]);
    showAt(WEEKDAYS[1]);
    $new = showAt('2026-12-28');
    $report = nextWeek();

    expect($report->insufficient()->pluck('id')->all())->toBe([$new->id])
        ->and($report->showtimes->sole()->baseline)->toBeNull()
        ->and($report->needsPromo())->toBeEmpty();

    showAt(WEEKDAYS[2]);

    expect(nextWeek()->insufficient())->toBeEmpty()->and(nextWeek()->needsPromo())->toHaveCount(1);
});

test('jadwal yang sekarang sudah cukup terisi tidak perlu promo', function (int $sold, bool $needsPromo) {
    weekdayHistory(5);
    showAt('2026-12-28', sold: $sold);

    expect(nextWeek()->showtimes->sole()->needsPromo)->toBe($needsPromo);
})->with([[29, true], [30, false]]);

test('hanya jadwal di periode run yang belum mulai yang dilaporkan', function () {
    weekdayHistory(5);
    foreach (['2026-11-29', '2026-12-05', '2026-12-06'] as $date) {
        showAt($date, '10:00');
        showAt($date, '19:00');
    }
    showAt('2026-12-25', '10:00');
    showAt('2026-12-25', '12:00');
    $tonight = showAt('2026-12-25', '19:00');
    $monday = showAt('2026-12-28');
    $sunday = showAt('2027-01-03', '19:00');
    showAt('2027-01-04');

    $today = (new PeriodResolver)->resolve(PeriodResolver::CUSTOM, '2026-12-25', '2026-12-25');

    expect(nextWeek()->showtimes->pluck('id')->all())->toBe([$monday->id, $sunday->id])
        ->and(app(OccupancyService::class)->report($today, 30)->showtimes->pluck('id')->all())->toBe([$tonight->id]);
});

test('jadwal di usulan yang masih menunggu tidak diusulkan lagi', function (string $status, string $expiresIn, bool $needsPromo) {
    weekdayHistory(5);
    $target = showAt('2026-12-28');
    $free = showAt('2026-12-29');
    AgentRun::create([
        'instruction' => 'Uji',
        'date_from' => '2026-12-28',
        'date_to' => '2027-01-03',
        'max_discount_percent' => 30,
    ])->proposals()->create([
        'type' => AgentProposal::TYPE_PROMO,
        'payload' => ['showtime_ids' => [$target->id]],
        'evidence' => [],
        'reason' => 'Uji',
        'status' => $status,
        'expires_at' => now()->modify($expiresIn),
    ]);

    $shows = nextWeek()->showtimes->keyBy('id');

    expect($shows[$target->id]->alreadyTargeted)->toBe(! $needsPromo)
        ->and($shows[$target->id]->needsPromo)->toBe($needsPromo)
        ->and($shows[$target->id]->baseline)->toBe(5.0)
        ->and($shows[$free->id]->needsPromo)->toBeTrue();
})->with([
    'menunggu' => [AgentProposal::PENDING, '+1 day', false],
    'sedang dijalankan' => [AgentProposal::EXECUTING, '+1 day', false],
    'lewat batas waktu' => [AgentProposal::PENDING, '-1 minute', true],
    'ditolak' => [AgentProposal::REJECTED, '+1 day', true],
    'gagal' => [AgentProposal::FAILED, '+1 day', true],
]);

test('jadwal sepi yang sudah ditangani dilaporkan tersendiri', function () {
    weekdayHistory(5);
    $quiet = showAt('2026-12-28');
    $filled = showAt('2026-12-29', sold: 90);
    $unknown = showAt('2026-12-30', '21:00');
    showAt('2026-12-31');
    Promo::create([
        'name' => 'Promo Uji',
        'discount_type' => 'percentage',
        'discount_value' => 20,
        'start_date' => now()->subDay(),
        'end_date' => now()->addWeek(),
        'targets_showtimes' => true,
    ])->showtimes()->attach([$quiet->id, $filled->id, $unknown->id]);

    // Yang sudah ramai atau tanpa riwayat memang tidak akan diusulkan, jadi bukan karena promonya
    expect(nextWeek()->alreadyTargeted()->pluck('id')->all())->toBe([$quiet->id])
        ->and(nextWeek()->needsPromo())->toHaveCount(1);
});

test('jadwal yang sudah punya promo khusus tidak diusulkan lagi', function (array $values, bool $needsPromo) {
    weekdayHistory(5);
    $target = showAt('2026-12-28');
    $free = showAt('2026-12-29');
    $promo = Promo::create($values + [
        'name' => 'Promo Uji',
        'discount_type' => 'percentage',
        'discount_value' => 20,
        'start_date' => now()->subDay(),
        'end_date' => now()->addWeek(),
        'targets_showtimes' => true,
    ]);
    $promo->showtimes()->attach($target->id);

    $shows = nextWeek()->showtimes->keyBy('id');

    expect($shows[$target->id]->alreadyTargeted)->toBe(! $needsPromo)
        ->and($shows[$target->id]->needsPromo)->toBe($needsPromo)
        ->and($shows[$free->id]->needsPromo)->toBeTrue();
})->with([
    'aktif' => [[], false],
    'akan datang' => [['start_date' => '2026-12-27 00:00:00'], false],
    'sudah berakhir' => [['end_date' => '2026-12-25 11:00:00'], true],
    'kuota habis' => [['quota' => 0], true],
]);

test('promo untuk semua jadwal tidak menghalangi usulan', function () {
    weekdayHistory(5);
    showAt('2026-12-28');
    Promo::create(['name' => 'Promo Umum', 'discount_type' => 'fixed', 'discount_value' => 10000, 'start_date' => now()->subDay(), 'end_date' => now()->addWeek()]);

    expect(nextWeek()->needsPromo())->toHaveCount(1);
});

test('diskon tidak pernah melebihi batas admin, batas config, maupun 30%', function (int $run, int $config, array $expected) {
    config(['agent.max_discount_percent' => $config]);
    foreach ([5, 15, 25] as $sold) {
        $studio = Studio::create(['name' => "Studio {$sold}", 'capacity' => 100]);
        weekdayHistory($sold, $studio);
        showAt('2026-12-28', studio: $studio);
    }

    $groups = nextWeek($run)->groups();

    // Kelompoknya tetap terpisah walaupun diskonnya sama
    expect($groups->keys()->all())->toBe(['A', 'B', 'C'])
        ->and($groups->map(fn ($shows) => $shows->first()->discountPercent)->all())->toBe($expected);
})->with([
    'bawaan' => [30, 30, ['A' => 30, 'B' => 20, 'C' => 10]],
    'batas admin' => [15, 30, ['A' => 15, 'B' => 15, 'C' => 10]],
    'batas config' => [30, 12, ['A' => 12, 'B' => 12, 'C' => 10]],
    'config terlalu besar' => [90, 90, ['A' => 30, 'B' => 20, 'C' => 10]],
]);

test('kelompok diskon mengikuti config', function () {
    config(['agent.discount_tiers' => '15:25, 40:5']);
    weekdayHistory(35);
    showAt('2026-12-28');

    $show = nextWeek()->showtimes->sole();

    expect($show->group)->toBe('B')->and($show->discountPercent)->toBe(5);
});

test('format kelompok diskon yang salah ditolak', function (string $tiers) {
    config(['agent.discount_tiers' => $tiers]);

    expect(fn () => DiscountTiers::fromConfig())->toThrow(InvalidArgumentException::class, 'AGENT_DISCOUNT_TIERS');
})->with([
    'kosong' => '',
    'tanpa diskon' => '10',
    'koma di akhir' => '10:30,',
    'pemisah salah' => '10:30;20:20',
    'bukan angka' => 'a:b',
    'desimal' => '10.5:30',
    'negatif' => '-10:30',
    'batas sama' => '10:30,10:20',
    'batas turun' => '20:20,10:30',
    'batas nol' => '0:10',
    'batas di atas 100' => '101:10',
    'diskon nol' => '10:0',
    'diskon di atas 30' => '10:31',
    'empat kelompok' => '10:30,20:20,30:10,40:5',
]);

test('batas diskon di bawah 1% ditolak', function () {
    config(['agent.max_discount_percent' => 0]);
    expect(fn () => DiscountTiers::fromConfig())->toThrow(InvalidArgumentException::class, 'AGENT_MAX_DISCOUNT_PERCENT');

    config(['agent.max_discount_percent' => 30]);
    expect(fn () => nextWeek(0))->toThrow(InvalidArgumentException::class);
});

test('jumlah kueri tidak bertambah bersama jumlah jadwal', function () {
    $queries = function () {
        DB::flushQueryLog();
        DB::enableQueryLog();
        nextWeek();

        return count(DB::getQueryLog());
    };
    weekdayHistory(5);
    showAt('2026-12-28', sold: 1);
    $few = $queries();

    foreach (['13:00', '14:00', '15:00', '16:00'] as $time) {
        foreach ([...WEEKDAYS, '2026-12-29', '2026-12-30'] as $date) {
            showAt($date, $time, sold: 1);
        }
    }

    expect($queries())->toBe($few);
});
