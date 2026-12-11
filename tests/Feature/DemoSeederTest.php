<?php

use App\Models\Booking;
use App\Models\Movie;
use App\Models\PointTransaction;
use App\Models\Promo;
use App\Models\Showtime;
use App\Models\Ticket;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => Storage::fake('public'));

test('demo seeder creates synthetic accounts, catalog, and schedules', function () {
    $this->seed(DemoSeeder::class);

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
    $this->seed(DemoSeeder::class);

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
    $this->seed(DemoSeeder::class);

    $penonton = User::where('email', 'penonton1@movieflix.test')->first();
    expect((int) $penonton->point_balance)->toBe((int) PointTransaction::where('user_id', $penonton->id)->where('type', 'earned')->sum('amount'))
        ->and(Booking::where('user_id', $penonton->id)->where('status', 'paid')->count())->toBe(2);
});

test('demo seeder marks expired and empty-quota promos inactive', function () {
    $this->seed(DemoSeeder::class);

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
