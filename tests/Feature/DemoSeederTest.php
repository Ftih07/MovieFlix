<?php

use App\Models\Booking;
use App\Models\Movie;
use App\Models\PointTransaction;
use App\Models\Promo;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\Ticket;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    // Jumat; "minggu depan" adalah 28 Des - 3 Jan
    $this->travelTo(now()->setDate(2026, 12, 25)->setTime(12, 0));
});

/**
 * Mengisi data demo. Seeder hanya dijalankan sekali per proses karena lambat; test berikutnya
 * menyalin barisnya. Berkas gambar hanya ada bila $fresh.
 */
function seedDemo(bool $fresh = false): void
{
    static $rows = null;

    if ($fresh || $rows === null) {
        test()->seed(DemoSeeder::class);
        $rows = collect(Schema::getTableListing(schemaQualified: false))
            ->reject(fn (string $table) => $table === 'migrations')
            ->mapWithKeys(fn (string $table) => [$table => DB::table($table)->get()->map(fn ($row) => (array) $row)])
            ->all();

        return;
    }

    // Urutan tabel tidak mengikuti relasinya, dan transaksi test tidak pernah di-commit
    DB::statement('PRAGMA defer_foreign_keys = ON');
    foreach ($rows as $table => $records) {
        $records->chunk(500)->each(fn ($chunk) => DB::table($table)->insert($chunk->values()->all()));
    }
}

test('demo seeder creates synthetic accounts, catalog, and schedules', function () {
    seedDemo(fresh: true);

    $admin = User::where('email', 'admin@movieflix.test')->first();
    expect($admin->role)->toBe('admin')
        ->and($admin->email_verified_at)->not->toBeNull()
        ->and(DemoSeeder::$credentials)->toHaveCount(3);

    expect(Movie::count())->toBe(8)
        ->and(Movie::whereDoesntHave('showtimes')->count())->toBe(2)
        ->and(Showtime::whereDate('show_date', '>', now()->toDateString())->count())->toBeGreaterThan(0);

    Storage::disk('public')->assertExists(Movie::first()->poster);
});

test('demo seeder never sells the same seat twice in one showtime', function () {
    seedDemo();

    $duplicates = DB::table('tickets')
        ->join('bookings', 'bookings.id', '=', 'tickets.booking_id')
        ->whereIn('bookings.status', ['paid', 'pending'])
        ->select('bookings.showtime_id', 'tickets.seat_code', DB::raw('count(*) as n'))
        ->groupBy('bookings.showtime_id', 'tickets.seat_code')
        ->having('n', '>', 1)
        ->count();

    expect($duplicates)->toBe(0)
        ->and(Ticket::count())->toBeGreaterThan(0);
});

test('demo seeder keeps point balances consistent with point transactions', function () {
    seedDemo();

    $penonton = User::where('email', 'penonton1@movieflix.test')->first();
    expect((int) $penonton->point_balance)->toBe((int) PointTransaction::where('user_id', $penonton->id)->where('type', 'earned')->sum('amount'))
        ->and(Booking::where('user_id', $penonton->id)->where('status', 'paid')->count())->toBe(2);
});

test('demo seeder schedules 28 days back and 14 days ahead without gaps', function () {
    seedDemo();

    $perDay = Showtime::pluck('show_date')->map(fn ($date) => substr($date, 0, 10))->countBy()->sortKeys();

    expect($perDay->keys()->first())->toBe('2026-11-27')
        ->and($perDay->keys()->last())->toBe('2027-01-08')
        ->and($perDay)->toHaveCount(43)
        ->and($perDay->unique()->all())->toHaveCount(1)
        ->and(Showtime::whereBetween('show_date', ['2026-12-28', '2027-01-03'])->distinct()->pluck('movie_id'))->toHaveCount(6);
});

test('demo seeder leaves quiet slots for the agent and spreads sales over several days', function () {
    seedDemo();

    // Baseline seperti docs/AGENT.md 3.2: studio + jenis hari + jam mulai, 28 hari terakhir, hanya lunas
    $sold = Ticket::whereHas('booking', fn ($query) => $query->paid())->with('booking:id,showtime_id')->get()->countBy('booking.showtime_id');
    $slots = Showtime::where('show_date', '<', '2026-12-25')->get()
        ->groupBy(fn ($show) => $show->studio_id.' '.(Carbon::parse($show->show_date)->dayOfWeekIso <= 4 ? 'kerja' : 'akhir pekan').' '.$show->start_time);
    $capacity = Studio::pluck('capacity', 'id');
    $groups = $slots->map(fn ($shows) => $shows->avg(fn ($show) => $sold->get($show->id, 0) / $capacity[$show->studio_id] * 100))
        ->countBy(fn ($baseline) => match (true) {
            $baseline < 10 => 'A',
            $baseline < 20 => 'B',
            $baseline < 30 => 'C',
            default => 'ramai',
        });

    expect($slots->min(fn ($shows) => $shows->count()))->toBeGreaterThanOrEqual(12)
        ->and($groups)->toHaveKeys(['A', 'B', 'C', 'ramai']);

    // Tiket untuk dua minggu ke depan tidak boleh menumpuk sebagai omzet hari ini
    $revenue = fn (int $daysAgo) => (int) Booking::paid()->whereDate('created_at', now()->subDays($daysAgo))->sum('total_amount');
    $average = collect(range(1, 7))->avg($revenue);

    expect($revenue(0))->toBeGreaterThan(0)->toBeLessThan($average * 1.5)
        ->and(Booking::where('created_at', '>', now())->count())->toBe(0);
});

test('demo seeder marks expired and empty-quota promos inactive', function () {
    seedDemo();

    expect(Promo::where('code', 'HEMAT20')->first()->is_active)->toBeTrue()
        ->and(Promo::where('code', 'LAMA10')->first()->is_active)->toBeFalse()
        ->and(Promo::where('code', 'HABIS')->first()->is_active)->toBeFalse();
});

test('reset command aborts without changes when the database name is wrong', function () {
    $user = User::factory()->create();

    $this->artisan('movieflix:reset-demo')
        ->expectsQuestion('Ketik nama database ('.config('database.connections.sqlite.database').') untuk melanjutkan', 'salah')
        ->assertFailed();

    expect(User::find($user->id))->not->toBeNull();
});

test('reset command refuses to run in production, even with --force', function () {
    $user = User::factory()->create();
    app()->detectEnvironment(fn () => 'production');

    $this->artisan('movieflix:reset-demo', ['--force' => true])->assertFailed();

    expect(User::find($user->id))->not->toBeNull();
});
