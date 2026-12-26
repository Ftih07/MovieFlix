<?php

use App\Models\Booking;
use App\Models\Movie;
use App\Models\PointTransaction;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Agent\OccupancyService;
use App\Services\Agent\PeriodResolver;
use App\Services\SeatService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    // Sama dengan DemoSeederTest, karena keduanya berbagi baris dari seedDemo()
    $this->travelTo(now()->setDate(2026, 12, 25)->setTime(12, 0));
});

/** @return array<string, int> */
function demoDailyCounts(): array
{
    return collect(['users', 'movies', 'showtimes', 'bookings', 'tickets', 'booking_products', 'point_transactions'])
        ->mapWithKeys(fn (string $table) => [$table => DB::table($table)->count()])
        ->all();
}

/** Tiket lunas per ID jadwal. */
function demoDailySold(): array
{
    return DB::table('tickets')->join('bookings', 'bookings.id', '=', 'tickets.booking_id')
        ->where('bookings.status', 'paid')
        ->groupBy('bookings.showtime_id')
        ->selectRaw('bookings.showtime_id, count(*) as sold')
        ->pluck('sold', 'showtime_id')->all();
}

test('daily command adds the missing day and new sales without deleting anything', function () {
    seedDemo();
    $before = demoDailyCounts();
    $showtimes = Showtime::pluck('price', 'id')->all();
    $bookings = Booking::pluck('total_amount', 'id')->all();
    $soldBefore = demoDailySold();
    $this->travelTo(now()->addDay()->setTime(0, 10));

    $this->artisan('movieflix:demo-daily')->assertSuccessful();

    $new = Showtime::whereNotIn('id', array_keys($showtimes))->get();
    expect($new)->toHaveCount(11)
        ->and($new->map(fn ($show) => substr($show->show_date, 0, 10))->unique()->all())->toBe(['2027-01-09'])
        ->and(array_intersect_key(Showtime::pluck('price', 'id')->all(), $showtimes))->toBe($showtimes)
        ->and(array_intersect_key(Booking::pluck('total_amount', 'id')->all(), $bookings))->toBe($bookings)
        ->and(demoDailyCounts()['users'])->toBe($before['users'])
        ->and(demoDailyCounts()['movies'])->toBe($before['movies']);

    // Penjualan bertambah di jadwal lama yang makin dekat, dan tidak ada yang berkurang
    $soldAfter = demoDailySold();
    expect(collect($soldBefore)->every(fn ($sold, $id) => $soldAfter[$id] >= $sold))->toBeTrue()
        ->and(array_sum(array_intersect_key($soldAfter, $soldBefore)))->toBeGreaterThan(array_sum($soldBefore));

    // Semua transaksi baru terjadi dalam 24 jam terakhir atau sebelum filmnya mulai, tidak di masa depan
    $sales = Booking::whereNotIn('id', array_keys($bookings))->with('showtime')->get();
    expect($sales)->not->toBeEmpty()
        ->and($sales->every(fn ($sale) => $sale->created_at->lte(now()) && $sale->created_at->gte(now()->subDays(2))))->toBeTrue()
        ->and($sales->every(fn ($sale) => $sale->created_at->lt(substr($sale->showtime->show_date, 0, 10).' '.$sale->showtime->start_time)))->toBeTrue();
});

test('running the daily command again on the same day changes nothing', function () {
    seedDemo();
    $this->travelTo(now()->addDay()->setTime(0, 10));
    $this->artisan('movieflix:demo-daily')->assertSuccessful();
    $counts = demoDailyCounts();
    $points = User::pluck('point_balance', 'id')->all();

    $this->artisan('movieflix:demo-daily')->assertSuccessful();

    expect(demoDailyCounts())->toBe($counts)
        ->and(User::pluck('point_balance', 'id')->all())->toBe($points);
});

test('running it right after the seeder adds nothing', function () {
    seedDemo();
    $counts = demoDailyCounts();

    $this->artisan('movieflix:demo-daily')->assertSuccessful();

    expect(demoDailyCounts())->toBe($counts);
});

test('missed days are filled in one run and the agent still finds quiet slots', function (int $days) {
    seedDemo();
    $this->travelTo(now()->addDays($days)->setTime(0, 10));

    $this->artisan('movieflix:demo-daily')->assertSuccessful();

    $perDay = Showtime::pluck('show_date')->map(fn ($date) => substr($date, 0, 10))->countBy();
    expect($perDay)->toHaveCount(43 + $days)
        ->and($perDay->unique()->values()->all())->toBe([11]);

    $report = app(OccupancyService::class)->report(app(PeriodResolver::class)->resolve(PeriodResolver::NEXT_WEEK), 30);
    $groups = $report->showtimes->countBy(fn ($show) => $show->group ?? 'ramai');
    expect($report->showtimes)->toHaveCount(77)
        ->and($groups)->toHaveKeys(['A', 'B', 'C', 'ramai'])
        ->and($report->showtimes->every(fn ($show) => $show->historyCount >= 12))->toBeTrue();
})->with(['5 hari' => 5, 'sampai 19 Januari' => 25]);

test('no seat is sold twice and points stay consistent after several daily runs', function () {
    seedDemo();

    foreach (range(1, 3) as $day) {
        $this->travelTo(now()->addDay()->setTime(0, 10));
        $this->artisan('movieflix:demo-daily')->assertSuccessful();
    }

    $duplicates = DB::table('tickets')->join('bookings', 'bookings.id', '=', 'tickets.booking_id')
        ->whereIn('bookings.status', ['paid', 'pending'])
        ->groupBy('bookings.showtime_id', 'tickets.seat_code')
        ->selectRaw('bookings.showtime_id, tickets.seat_code, count(*) as n')
        ->having('n', '>', 1)->count();
    expect($duplicates)->toBe(0);

    $customer = User::where('email', 'pelanggan01@movieflix.test')->first();
    expect((int) $customer->point_balance)
        ->toBe((int) PointTransaction::where('user_id', $customer->id)->where('type', 'earned')->sum('amount'));
});

test('bookings and tickets of real visitors are never touched', function () {
    seedDemo();
    $visitor = User::factory()->create();
    $show = Showtime::whereDate('show_date', '2026-12-26')->where('start_time', '20:15:00')->with('studio')->first();
    $free = array_values(array_diff(
        SeatService::codes($show->studio->capacity),
        app(SeatService::class)->taken($show)->all(),
    ));
    $make = function (string $code, string $status, string $seat) use ($visitor, $show) {
        $booking = Booking::create(['user_id' => $visitor->id, 'showtime_id' => $show->id, 'booking_code' => $code,
            'subtotal_amount' => 45000, 'total_amount' => 45000, 'status' => $status]);
        $booking->tickets()->create(['seat_code' => $seat, 'ticket_code' => 'TKT-'.$code]);

        return $booking;
    };
    $paid = $make('UJI-LUNAS', 'paid', $free[0]);
    $pending = $make('UJI-TUNGGU', 'pending', $free[1]);

    // Dua hari kemudian jadwalnya sudah lewat
    $this->travelTo(now()->addDays(2)->setTime(0, 10));
    $this->artisan('movieflix:demo-daily')->assertSuccessful();

    expect($paid->fresh()->status)->toBe('paid')
        ->and($pending->fresh()->status)->toBe('pending')
        ->and($paid->tickets()->value('status'))->toBe('valid')
        ->and(Booking::where('user_id', $visitor->id)->count())->toBe(2)
        ->and(app(SeatService::class)->taken($show)->duplicates())->toBeEmpty();
});

test('tickets of synthetic customers are marked used once the film has started', function () {
    seedDemo();
    $synthetic = fn () => Ticket::where('status', 'valid')->whereHas('booking', fn ($query) => $query->paid()
        ->whereHas('user', fn ($user) => $user->where('email', 'like', 'pelanggan%@movieflix.test'))
        ->whereHas('showtime', fn ($show) => $show->whereDate('show_date', '<=', '2026-12-25')));
    expect($synthetic()->count())->toBeGreaterThan(0);

    $this->travelTo(now()->addDay()->setTime(0, 10));
    $this->artisan('movieflix:demo-daily')->assertSuccessful();

    expect($synthetic()->count())->toBe(0);
});

test('schedules made or changed by the admin are kept', function () {
    seedDemo();
    $studio = Studio::where('name', 'Studio 1')->first();
    $own = Showtime::create(['movie_id' => Movie::first()->id, 'studio_id' => $studio->id, 'show_date' => '2027-01-09',
        'start_time' => '10:00:00', 'end_time' => '12:00:00', 'price' => 12345]);
    $changed = Showtime::whereDate('show_date', '2026-12-30')->first();
    $changed->update(['price' => 99000]);
    $deleted = Showtime::whereDate('show_date', '2026-12-31')->where('studio_id', $studio->id)->first();
    $deleted->bookings()->delete(); // Jadwal yang sudah punya pesanan tidak bisa dihapus
    $deleted->delete();
    $canceled = Showtime::whereDate('show_date', '2026-12-27')->where('studio_id', $studio->id)->first();
    $canceled->update(['canceled_at' => now()]);
    $soldBefore = $canceled->bookings()->count();

    $this->travelTo(now()->addDay()->setTime(0, 10));
    $this->artisan('movieflix:demo-daily')->assertSuccessful();

    expect(Showtime::whereDate('show_date', '2027-01-09')->where('studio_id', $studio->id)->pluck('id')->all())->toBe([$own->id])
        ->and(Showtime::whereDate('show_date', '2027-01-09')->count())->toBe(8)
        ->and($own->bookings()->count())->toBe(0)
        ->and((int) $changed->fresh()->price)->toBe(99000)
        ->and(Showtime::whereDate('show_date', '2026-12-31')->where('studio_id', $studio->id)->count())->toBe(3)
        ->and($canceled->bookings()->count())->toBe($soldBefore);
});

test('a database without the demo data is refused and left unchanged', function (Closure $prepare) {
    $prepare();
    $counts = demoDailyCounts();

    $this->artisan('movieflix:demo-daily')
        ->expectsOutputToContain('bukan basis data demo')
        ->assertFailed();

    expect(demoDailyCounts())->toBe($counts);
})->with([
    'kosong' => [fn () => null],
    'bioskop sungguhan dengan nama studio yang sama' => [function () {
        User::factory()->create();
        Studio::create(['name' => 'Studio 1', 'capacity' => 60]);
        Movie::create(['title' => 'Film Uji', 'slug' => 'film-uji', 'duration' => 90]);
    }],
    'akun demo tanpa pelanggan sintetis' => [function () {
        test()->artisan('movieflix:demo-accounts', ['--force' => true]);
        Studio::create(['name' => 'Studio 1', 'capacity' => 60]);
        Movie::create(['title' => 'Kurir Terakhir', 'slug' => 'kurir-terakhir', 'duration' => 107]);
    }],
]);

test('the daily command works in production without a question', function () {
    seedDemo();
    app()->detectEnvironment(fn () => 'production');
    $this->travelTo(now()->addDay()->setTime(0, 10));

    $this->artisan('movieflix:demo-daily')->assertSuccessful();

    expect(Showtime::whereDate('show_date', '2027-01-09')->count())->toBe(11);
});

test('two daily commands cannot run at the same time', function () {
    seedDemo();
    $counts = demoDailyCounts();
    $this->travelTo(now()->addDay()->setTime(0, 10));
    $lock = Cache::lock('movieflix:demo-daily', 600);
    $lock->get();

    $this->artisan('movieflix:demo-daily')->expectsOutputToContain('masih berjalan')->assertFailed();
    expect(demoDailyCounts())->toBe($counts);

    $lock->release();
    $this->artisan('movieflix:demo-daily')->assertSuccessful();
});
