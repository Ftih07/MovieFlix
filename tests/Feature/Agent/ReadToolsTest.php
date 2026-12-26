<?php

use App\Models\AgentRun;
use App\Models\Booking;
use App\Models\Movie;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;
use App\Services\Agent\AgentContext;
use App\Services\Agent\ToolRegistry;
use App\Services\Agent\ToolResult;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 12, 25)->setTime(12, 0));
});

function readTool(string $name, array $arguments = []): ToolResult
{
    $run = AgentRun::create([
        'instruction' => 'Uji',
        'date_from' => '2026-12-28',
        'date_to' => '2027-01-03',
        'max_discount_percent' => 30,
    ]);

    return app(ToolRegistry::class)->call($name, $arguments, app(AgentContext::class, ['run' => $run]));
}

/** Lewat query builder, supaya is_active tidak dikoreksi event model Promo. */
function promoRow(string $name, array $values = [], array $rules = []): int
{
    $id = DB::table('promos')->insertGetId($values + [
        'name' => $name,
        'discount_type' => 'percentage',
        'discount_value' => 20,
        'start_date' => '2026-12-20 00:00:00',
        'end_date' => '2027-01-20 23:59:00',
        'is_active' => true,
    ]);
    foreach ($rules as $type => $value) {
        DB::table('promo_rules')->insert(['promo_id' => $id, 'rule_type' => $type, 'rule_value' => $value]);
    }

    return $id;
}

function snack(string $name): Product
{
    return Product::create([
        'product_category_id' => ProductCategory::firstOrCreate(['name' => 'Camilan'])->id,
        'name' => $name,
        'price' => 30000,
    ]);
}

function sellSnack(Product $product, int $quantity, string $status = 'paid', string $at = '2026-12-20 12:00:00'): void
{
    $showtime = Showtime::first() ?? Showtime::create([
        'movie_id' => Movie::create(['title' => 'Film Uji', 'slug' => 'film-uji', 'duration' => 90])->id,
        'studio_id' => Studio::create(['name' => 'Studio Uji', 'capacity' => 20])->id,
        'show_date' => '2026-12-26',
        'start_time' => '12:00:00',
        'end_time' => '14:00:00',
        'price' => 40000,
    ]);
    $booking = Booking::create([
        'user_id' => User::factory()->create(['name' => 'Nama Rahasia'])->id,
        'showtime_id' => $showtime->id,
        'booking_code' => 'CNP-RAHASIA-'.fake()->unique()->numerify('######'),
        'total_amount' => 0,
        'status' => $status,
    ]);
    DB::table('booking_products')->insert([
        'booking_id' => $booking->id,
        'product_id' => $product->id,
        'quantity' => $quantity,
        'price' => 30000,
        'created_at' => $at,
    ]);
}

test('get_active_promos memuat promo aktif dan mendatang beserta syaratnya', function () {
    $active = promoRow('Hemat', ['code' => 'HEMAT', 'discount_value' => 12.5, 'max_discount' => 25000, 'quota' => 7], ['min_purchase_amount' => '100000', 'specific_day' => 'Tuesday']);
    $upcoming = promoRow('Promo Januari', ['discount_type' => 'fixed', 'discount_value' => 15000, 'start_date' => '2027-01-02 00:00:00']);

    $result = readTool('get_active_promos');

    expect($result->status)->toBe('ok')
        ->and($result->data['promos'])->toBe([
            [
                'id' => $active,
                'name' => 'Hemat',
                'code' => 'HEMAT',
                'discount_type' => 'percentage',
                'discount_value' => 12.5,
                'max_discount' => 25000,
                'status' => 'active',
                'starts_at' => '2026-12-20 00:00',
                'ends_at' => '2027-01-20 23:59',
                'quota_left' => 7,
                'target_showtimes' => 'all',
                'rules' => ['min_purchase_amount' => '100000', 'specific_day' => 'Tuesday'],
            ],
            [
                'id' => $upcoming,
                'name' => 'Promo Januari',
                'code' => null,
                'discount_type' => 'fixed',
                'discount_value' => 15000.0,
                'max_discount' => null,
                'status' => 'upcoming',
                'starts_at' => '2027-01-02 00:00',
                'ends_at' => '2027-01-20 23:59',
                'quota_left' => null,
                'target_showtimes' => 'all',
                'rules' => [],
            ],
        ]);
});

test('get_active_promos menyebut jumlah jadwal target', function () {
    $promo = promoRow('Promo Sepi', ['targets_showtimes' => true]);
    promoRow('Tanpa target tersisa', ['targets_showtimes' => true]);
    sellSnack(snack('Popcorn'), 1);
    DB::table('promo_showtime')->insert(['promo_id' => $promo, 'showtime_id' => Showtime::value('id')]);

    expect(array_column(readTool('get_active_promos')->data['promos'], 'target_showtimes'))->toBe([1, 0]);
});

test('get_active_promos menilai dari tanggal dan kuota, bukan is_active yang bisa basi', function () {
    promoRow('Sudah berakhir', ['end_date' => '2026-12-24 23:59:00']);
    promoRow('Kuota habis', ['quota' => 0]);
    promoRow('Masih berlaku', ['is_active' => false]);

    expect(array_column(readTool('get_active_promos')->data['promos'], 'name'))->toBe(['Masih berlaku']);
});

test('get_active_promos tidak menulis apa pun ke tabel promo', function () {
    promoRow('Status basi', ['is_active' => false]);
    promoRow('Status basi juga', ['quota' => 0]);
    $before = DB::table('promos')->get();

    readTool('get_active_promos');

    expect(DB::table('promos')->get())->toEqual($before);
});

test('get_active_promos membatasi daftarnya', function () {
    foreach (range(1, 25) as $i) {
        promoRow("Promo {$i}");
    }

    $data = readTool('get_active_promos')->data;

    expect($data['promo_count'])->toBe(25)->and($data['promos'])->toHaveCount(20);
});

test('get_top_snacks mengurutkan snack lunas 28 hari terakhir', function () {
    [$popcorn, $nachos, $soda] = [snack('Popcorn'), snack('Nachos'), snack('Soda')];
    snack('Tidak laku');
    sellSnack($popcorn, 2);
    sellSnack($popcorn, 3);
    sellSnack($nachos, 4);
    sellSnack($soda, 4);
    foreach (['pending', 'failed', 'expired', 'canceled'] as $status) {
        sellSnack($soda, 50, $status);
    }
    sellSnack($soda, 50, at: '2026-11-27 11:59:00'); // Lebih dari 28 hari lalu

    $result = readTool('get_top_snacks');

    expect($result->data)->toBe(['days' => 28, 'snacks' => [
        ['name' => 'Popcorn', 'category' => 'Camilan', 'sold' => 5],
        ['name' => 'Nachos', 'category' => 'Camilan', 'sold' => 4],
        ['name' => 'Soda', 'category' => 'Camilan', 'sold' => 4],
    ]])->and(json_encode($result->data))->not->toContain('Rahasia')->not->toContain('RAHASIA');
});

test('get_top_snacks membatasi jumlah produk', function (array $arguments, int $expected) {
    foreach (range(1, 11) as $i) {
        sellSnack(snack("Snack {$i}"), $i);
    }

    expect(readTool('get_top_snacks', $arguments)->data['snacks'])->toHaveCount($expected);
})->with(['bawaan' => [[], 5], 'diminta 3' => [['limit' => 3], 3], 'teks angka' => [['limit' => '2'], 2], 'maksimal' => [['limit' => 10], 10]]);

test('get_top_snacks menolak batas yang salah', function (mixed $limit) {
    expect(readTool('get_top_snacks', ['limit' => $limit])->status)->toBe('rejected');
})->with([0, 11, -1, 'semua']);
