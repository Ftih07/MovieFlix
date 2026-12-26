<?php

use App\Models\Booking;
use App\Models\BookingProduct;
use App\Models\Movie;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Showtime;
use App\Models\SnackOrder;
use App\Models\Studio;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Midtrans\MT_Tests;

require_once __DIR__.'/../Support/MT_Tests.php';

beforeEach(function () {
    MT_Tests::fakeSnapToken();

    $movie = Movie::create(['title' => 'Film Uji', 'slug' => 'film-uji', 'duration' => 90]);
    $studio = Studio::create(['name' => 'Studio Uji', 'capacity' => 20]);
    $this->showtime = Showtime::create([
        'movie_id' => $movie->id,
        'studio_id' => $studio->id,
        'show_date' => now()->addDay()->toDateString(),
        'start_time' => '12:00:00',
        'end_time' => '14:00:00',
        'price' => 40000,
    ]);
    $category = ProductCategory::create(['name' => 'Camilan']);
    $this->product = Product::create(['product_category_id' => $category->id, 'name' => 'Popcorn Uji', 'price' => 30000]);
    $this->owner = User::factory()->create();
    $this->booking = Booking::create([
        'user_id' => $this->owner->id,
        'showtime_id' => $this->showtime->id,
        'booking_code' => 'CNP-UJI-1',
        'subtotal_amount' => 40000,
        'total_amount' => 40000,
        'snap_token' => 'token-booking-rahasia',
        'status' => 'paid',
    ]);
    $this->payload = ['snacks' => [['id' => $this->product->id, 'quantity' => 2]]];
});

afterEach(fn () => MT_Tests::reset());

/** Buat pesanan snack menyusul lewat halaman pemilik booking. */
function orderSnacks(): SnackOrder
{
    test()->actingAs(test()->owner)
        ->postJson(route('history.checkout-snacks', test()->booking), test()->payload)
        ->assertOk();

    return SnackOrder::latest('id')->firstOrFail();
}

/** Atur jawaban Midtrans saat server menanyakan status pesanan. */
function midtransReplies(SnackOrder $order, string $status, array $extra = []): void
{
    MT_Tests::$stubHttpResponse = (string) json_encode([
        'status_code' => '200',
        'order_id' => $order->order_code,
        'transaction_id' => 'trx-uji-1',
        'transaction_status' => $status,
        'fraud_status' => 'accept',
        'payment_type' => 'bank_transfer',
        'gross_amount' => $order->total_amount.'.00',
        ...$extra,
    ]);
}

function sendWebhook(): TestResponse
{
    return test()->postJson(route('midtrans.webhook'), ['transaction_id' => 'trx-uji-1']);
}

test('tamu diarahkan ke login dan tidak bisa memesan', function () {
    $this->get(route('history.add-snacks', $this->booking))->assertRedirect(route('login'));
    $this->postJson(route('history.checkout-snacks', $this->booking), $this->payload)->assertUnauthorized();

    expect(SnackOrder::count())->toBe(0);
});

test('pengguna lain tidak bisa membuka, memesan, atau mengonfirmasi', function () {
    $order = orderSnacks();
    $this->actingAs(User::factory()->create());

    $this->get(route('history.add-snacks', $this->booking))->assertNotFound();
    $this->postJson(route('history.checkout-snacks', $this->booking), $this->payload)->assertNotFound();
    $this->postJson(route('history.confirm-snacks', [$this->booking, $order]))->assertNotFound();

    expect(SnackOrder::count())->toBe(1)
        ->and($order->fresh()->status)->toBe('pending');
});

test('pemilik bisa membuka halaman tanpa menerima data yang tidak perlu', function () {
    $props = $this->actingAs($this->owner)
        ->get(route('history.add-snacks', $this->booking))
        ->assertOk()
        ->viewData('page')['props'];

    expect(array_keys($props['booking']))->toEqualCanonicalizing(['id', 'booking_code', 'showtime'])
        ->and($props['booking']['showtime']['movie']['title'])->toBe('Film Uji')
        ->and(json_encode($props))->not->toContain('token-booking-rahasia');
});

test('booking yang belum lunas atau sudah lewat tidak bisa ditambah snack', function (Closure $prepare) {
    $prepare->call($this);
    $this->actingAs($this->owner);

    $this->get(route('history.add-snacks', $this->booking))->assertRedirect(route('history.index'));
    $this->postJson(route('history.checkout-snacks', $this->booking), $this->payload)->assertUnprocessable();

    expect(SnackOrder::count())->toBe(0);
})->with([
    'pending' => [fn () => $this->booking->update(['status' => 'pending'])],
    'gagal' => [fn () => $this->booking->update(['status' => 'failed'])],
    'jadwal lewat' => [fn () => $this->showtime->update(['show_date' => now()->subDay()->toDateString()])],
]);

test('rute lama yang menyimpan snack langsung dari browser sudah tidak ada', function () {
    $this->actingAs($this->owner)
        ->postJson("/history/{$this->booking->id}/save-snacks", $this->payload)
        ->assertNotFound();

    expect(BookingProduct::count())->toBe(0);
});

test('memesan snack belum mengubah tiket sebelum dibayar', function () {
    $order = orderSnacks();

    expect($order->status)->toBe('pending')
        ->and($order->total_amount)->toBe(60000)
        ->and($order->booking_id)->toBe($this->booking->id)
        ->and(BookingProduct::count())->toBe(0)
        ->and((int) $this->booking->fresh()->total_amount)->toBe(40000)
        ->and(MT_Tests::$lastHttpRequest['data_hash']['transaction_details'])
        ->toEqual(['order_id' => $order->order_code, 'gross_amount' => 60000]);
});

test('webhook lunas menambahkan snack ke tiket', function (string $status) {
    $order = orderSnacks();
    midtransReplies($order, $status);

    sendWebhook()->assertOk();

    $item = BookingProduct::sole();
    expect($order->fresh()->status)->toBe('paid')
        ->and($order->fresh()->midtrans_transaction_id)->toBe('trx-uji-1')
        ->and($item->only(['booking_id', 'product_id', 'quantity', 'price', 'status']))->toBe([
            'booking_id' => $this->booking->id,
            'product_id' => $this->product->id,
            'quantity' => 2,
            'price' => 30000,
            'status' => 'unclaimed',
        ])
        ->and((int) $this->booking->fresh()->total_amount)->toBe(100000)
        ->and((int) $this->booking->fresh()->subtotal_amount)->toBe(100000);
})->with(['settlement', 'capture']);

test('webhook dan konfirmasi berulang tidak menggandakan snack', function () {
    $order = orderSnacks();
    midtransReplies($order, 'settlement');

    sendWebhook()->assertOk();
    sendWebhook()->assertOk();
    $this->postJson(route('history.confirm-snacks', [$this->booking, $order]))->assertOk()->assertJson(['status' => 'paid']);
    midtransReplies($order, 'expire');
    sendWebhook()->assertOk();

    expect(BookingProduct::count())->toBe(1)
        ->and($order->fresh()->status)->toBe('paid')
        ->and((int) $this->booking->fresh()->total_amount)->toBe(100000);
});

test('konfirmasi pemilik mengikuti status dari Midtrans, bukan dari browser', function () {
    $order = orderSnacks();
    $url = route('history.confirm-snacks', [$this->booking, $order]);

    midtransReplies($order, 'pending');
    $this->postJson($url, ['status' => 'paid', 'transaction_status' => 'settlement'])->assertOk()->assertJson(['status' => 'pending']);
    expect(BookingProduct::count())->toBe(0);

    midtransReplies($order, 'settlement');
    $this->postJson($url)->assertOk()->assertJson(['status' => 'paid']);
    expect(BookingProduct::count())->toBe(1);
});

test('snack tidak ditambahkan bila pembayaran tidak sah', function (string $status, array $extra, string $expected) {
    $order = orderSnacks();
    midtransReplies($order, $status, $extra);

    sendWebhook()->assertOk();

    expect($order->fresh()->status)->toBe($expected)
        ->and(BookingProduct::count())->toBe(0)
        ->and((int) $this->booking->fresh()->total_amount)->toBe(40000);
})->with([
    'nominal berbeda' => ['settlement', ['gross_amount' => '1000.00'], 'pending'],
    'capture masih ditinjau' => ['capture', ['fraud_status' => 'challenge'], 'pending'],
    'ditolak, masih bisa dicoba lagi' => ['deny', [], 'pending'],
    'kedaluwarsa' => ['expire', [], 'failed'],
    'dibatalkan' => ['cancel', [], 'failed'],
]);

test('konfirmasi tidak menerima status milik pesanan lain', function () {
    $order = orderSnacks();
    midtransReplies($order, 'settlement', ['order_id' => 'SNCK-LAIN']);

    $this->postJson(route('history.confirm-snacks', [$this->booking, $order]))->assertOk()->assertJson(['status' => 'pending']);

    expect(BookingProduct::count())->toBe(0);
});

test('harga mengikuti saat memesan walaupun harga menu berubah sebelum lunas', function () {
    $order = orderSnacks();
    $this->product->update(['price' => 99000]);
    midtransReplies($order, 'settlement');

    sendWebhook()->assertOk();

    expect(BookingProduct::sole()->price)->toBe(30000)
        ->and((int) $this->booking->fresh()->total_amount)->toBe(100000);
});

test('kegagalan Midtrans tidak meninggalkan pesanan yang menunggu', function () {
    MT_Tests::$stubHttpResponse = (string) json_encode(['status_code' => '500']);

    $this->actingAs($this->owner)
        ->postJson(route('history.checkout-snacks', $this->booking), $this->payload)
        ->assertStatus(502);

    expect(SnackOrder::sole()->status)->toBe('failed')
        ->and(BookingProduct::count())->toBe(0);
});

test('webhook tetap memproses booking tiket dan menolak pesanan yang tidak dikenal', function () {
    $this->booking->update(['status' => 'pending']);
    $reply = fn (string $orderId) => MT_Tests::$stubHttpResponse = (string) json_encode([
        'status_code' => '200', 'order_id' => $orderId, 'transaction_id' => 'trx-uji-1',
        'transaction_status' => 'settlement', 'payment_type' => 'qris', 'gross_amount' => '40000.00',
    ]);

    $reply('CNP-UJI-1');
    sendWebhook()->assertOk();
    expect($this->booking->fresh()->status)->toBe('paid');

    $reply('SNCK-TIDAK-ADA');
    sendWebhook()->assertNotFound();

    $this->postJson(route('midtrans.webhook'), [])->assertStatus(400);
    $this->postJson(route('midtrans.webhook'), ['transaction_id' => '../lain'])->assertStatus(400);
});
