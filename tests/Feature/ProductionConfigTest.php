<?php

use App\Models\Booking;
use App\Models\Movie;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;
use Dotenv\Dotenv;
use Inertia\Testing\AssertableInertia as Assert;
use Midtrans\MT_Tests;
use Symfony\Component\Yaml\Yaml;

require_once __DIR__.'/../Support/MT_Tests.php';

beforeEach(function () {
    MT_Tests::fakeSnapToken();

    // Seperti setelah config:cache: nilainya hanya ada di config, tidak bisa dibaca lewat env()
    config([
        'services.midtrans.server_key' => 'kunci-server-uji',
        'services.midtrans.client_key' => 'kunci-klien-uji',
        'services.midtrans.is_production' => false,
    ]);

    $this->user = User::factory()->create();
    $this->showtime = Showtime::create([
        'movie_id' => Movie::create(['title' => 'Film Uji', 'slug' => 'film-uji', 'duration' => 90])->id,
        'studio_id' => Studio::create(['name' => 'Studio Uji', 'capacity' => 20])->id,
        'show_date' => now()->addDay()->toDateString(),
        'start_time' => '12:00:00',
        'end_time' => '14:00:00',
        'price' => 40000,
    ]);
    $this->product = Product::create([
        'product_category_id' => ProductCategory::create(['name' => 'Camilan'])->id,
        'name' => 'Popcorn Uji',
        'price' => 30000,
    ]);
    $this->booking = Booking::create([
        'user_id' => $this->user->id,
        'showtime_id' => $this->showtime->id,
        'booking_code' => 'MVX-UJI-1',
        'subtotal_amount' => 40000,
        'total_amount' => 40000,
        'status' => 'paid',
    ]);
});

afterEach(fn () => MT_Tests::reset());

dataset('halaman pembayaran', [
    'pilih kursi' => fn () => route('booking.show', $this->showtime),
    'pilih snack' => fn () => route('booking.snacks', ['showtime' => $this->showtime, 'seats' => ['A1']]),
    'riwayat' => fn () => route('history.index'),
    'snack menyusul' => fn () => route('history.add-snacks', $this->booking),
]);

test('halaman pembayaran memakai kunci dan alamat Snap dari config', function (string $url) {
    $this->actingAs($this->user)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('midtransClientKey', 'kunci-klien-uji')
        ->where('midtransSnapUrl', 'https://app.sandbox.midtrans.com/snap/snap.js'));

    config(['services.midtrans.is_production' => true]);

    $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('midtransSnapUrl', 'https://app.midtrans.com/snap/snap.js'));
})->with('halaman pembayaran');

test('checkout tiket memakai kunci dari config dan kembali ke domain situs', function () {
    $this->actingAs($this->user)
        ->postJson('https://bioskop.test/booking/'.$this->showtime->id.'/checkout', ['seats' => ['A1']])
        ->assertOk();

    expect(MT_Tests::$lastHttpRequest['server_key'])->toBe('kunci-server-uji')
        ->and(MT_Tests::$lastHttpRequest['url'])->toStartWith('https://app.sandbox.midtrans.com/')
        ->and(MT_Tests::$lastHttpRequest['data_hash']['callbacks']['finish'])->toBe('https://bioskop.test/history');
});

test('checkout snack menyusul memakai kunci dari config dan kembali ke domain situs', function () {
    $this->actingAs($this->user)
        ->postJson('https://bioskop.test/history/'.$this->booking->id.'/checkout-snacks', [
            'snacks' => [['id' => $this->product->id, 'quantity' => 1]],
        ])
        ->assertOk();

    expect(MT_Tests::$lastHttpRequest['server_key'])->toBe('kunci-server-uji')
        ->and(MT_Tests::$lastHttpRequest['data_hash']['callbacks']['finish'])->toBe('https://bioskop.test/history');
});

test('webhook menanyakan status dengan kunci dan mode dari config', function () {
    config(['services.midtrans.is_production' => true]);
    MT_Tests::$stubHttpResponse = (string) json_encode([
        'status_code' => '200',
        'order_id' => 'TIDAK-ADA',
        'transaction_status' => 'settlement',
    ]);

    $this->postJson(route('midtrans.webhook'), ['transaction_id' => 'trx-uji'])->assertNotFound();

    expect(MT_Tests::$lastHttpRequest['server_key'])->toBe('kunci-server-uji')
        ->and(MT_Tests::$lastHttpRequest['url'])->toStartWith('https://api.midtrans.com/');
});

arch('kode aplikasi membaca pengaturan lewat config, bukan env')
    ->expect('App')
    ->not->toUse('env');

test('.env.example memakai WIB, memuat kunci layanan, dan tidak berisi rahasia', function () {
    $example = Dotenv::parse((string) file_get_contents(base_path('.env.example')));

    expect($example['APP_TIMEZONE'])->toBe('Asia/Jakarta')
        ->and($example['MIDTRANS_IS_PRODUCTION'])->toBe('false');

    foreach (['APP_KEY', 'MIDTRANS_SERVER_KEY', 'MIDTRANS_CLIENT_KEY', 'GOOGLE_CLIENT_SECRET', 'FACEBOOK_CLIENT_SECRET'] as $key) {
        expect($example)->toHaveKey($key)->and($example[$key])->toBe('');
    }
});

test('cookie sesi hanya lewat HTTPS bila alamat situsnya https', function (string $url, ?string $setting, ?bool $secure) {
    $server = $_SERVER;
    $env = $_ENV;

    try {
        unset($_SERVER['SESSION_SECURE_COOKIE'], $_ENV['SESSION_SECURE_COOKIE']);
        $_SERVER['APP_URL'] = $url;

        if ($setting !== null) {
            $_SERVER['SESSION_SECURE_COOKIE'] = $setting;
        }

        $config = require config_path('session.php');
    } finally {
        $_SERVER = $server;
        $_ENV = $env;
    }

    expect($config['secure'])->toBe($secure)->and($config['http_only'])->toBeTrue();
})->with([
    'server' => ['https://bioskop.test', null, true],
    'komputer sendiri' => ['http://localhost:8000', null, null],
    'diatur sendiri' => ['https://bioskop.test', 'false', false],
]);

test('izin GitHub Actions hanya membaca, kecuali job yang merakit branch deploy', function () {
    $writers = [];

    foreach ((array) glob(base_path('.github/workflows/*.yml')) as $file) {
        $workflow = Yaml::parseFile((string) $file);
        expect($workflow['permissions'] ?? null)->toBe(['contents' => 'read'], basename((string) $file));

        foreach ($workflow['jobs'] as $name => $job) {
            if (isset($job['permissions'])) {
                $writers[$name] = $job['permissions'];
            }
        }
    }

    expect($writers)->toBe(['deploy' => ['contents' => 'write']]);
});
