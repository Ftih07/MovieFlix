<?php

use App\Filament\Resources\Bookings\Pages\EditBooking;
use App\Filament\Resources\Bookings\Pages\ListBookings;
use App\Models\Booking;
use App\Models\Movie;
use App\Models\PointTransaction;
use App\Models\Promo;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;
use App\Services\SeatService;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Livewire\Livewire;
use Midtrans\MT_Tests;

require_once __DIR__.'/../Support/MT_Tests.php';

beforeEach(function () {
    MT_Tests::fakeSnapToken();
    $this->travelTo(now()->setDate(2026, 12, 25)->setTime(12, 0));

    $this->showtime = Showtime::create([
        'movie_id' => Movie::create(['title' => 'Film Uji', 'slug' => 'film-uji', 'duration' => 90])->id,
        'studio_id' => Studio::create(['name' => 'Studio Uji', 'capacity' => 40])->id,
        'show_date' => '2026-12-26', 'start_time' => '12:00:00', 'end_time' => '14:00:00', 'price' => 40000,
    ]);
    $this->buyer = User::factory()->create();
});

afterEach(fn () => MT_Tests::reset());

function seatRow(string $row, int $count = 10): array
{
    return array_map(fn (int $i) => $row.$i, range(1, $count));
}

function payCheckout(array $seats, ?User $user = null): TestResponse
{
    return test()->actingAs($user ?? test()->buyer)->postJson(route('booking.checkout', test()->showtime), ['seats' => $seats]);
}

function newestBooking(): Booking
{
    return Booking::latest('id')->firstOrFail();
}

/** Atur jawaban Midtrans saat server menanyakan status booking. */
function paymentReplies(Booking $booking, string $status, array $extra = []): void
{
    MT_Tests::$stubHttpStatus = 200;
    MT_Tests::$stubHttpResponse = (string) json_encode([
        'status_code' => '200', 'order_id' => $booking->booking_code, 'transaction_id' => 'trx-tiket-1',
        'transaction_status' => $status, 'fraud_status' => 'accept', 'payment_type' => 'qris',
        'gross_amount' => $booking->total_amount.'.00', ...$extra,
    ]);
}

function notifyBooking(Booking $booking, string $status, array $extra = []): void
{
    paymentReplies($booking, $status, $extra);
    test()->postJson(route('midtrans.webhook'), ['transaction_id' => 'trx-tiket-1'])->assertOk();
}

function takenSeats(): array
{
    return app(SeatService::class)->taken(test()->showtime)->sort()->values()->all();
}

// ---------- S-07: kursi tidak tertahan tanpa batas ----------

test('booking yang tidak dibayar kedaluwarsa dan kursinya bisa dibeli orang lain', function () {
    payCheckout(['A1'])->assertOk();
    $booking = newestBooking();

    $this->travel(19)->minutes();
    payCheckout(['A1'], User::factory()->create())->assertConflict();

    $this->travel(1)->minutes();
    payCheckout(['A1'], User::factory()->create())->assertOk();

    expect($booking->fresh()->status)->toBe('expired')->and(takenSeats())->toBe(['A1']);
});

test('denah kursi dan riwayat menandai booking yang kedaluwarsa', function (Closure $url) {
    payCheckout(['A1'])->assertOk();
    $this->travel(20)->minutes();

    $this->get($url())->assertOk();

    expect(newestBooking()->status)->toBe('expired');
})->with([
    'denah' => [fn () => route('booking.show', test()->showtime)],
    'riwayat' => [fn () => route('history.index')],
]);

test('booking lunas tidak pernah kedaluwarsa', function () {
    payCheckout(['A1'])->assertOk();
    newestBooking()->update(['status' => 'paid']);
    $this->travel(3)->days();

    $this->get(route('history.index'))->assertOk();

    expect(newestBooking()->status)->toBe('paid');
});

test('batas waktu pembayaran dikirim ke Midtrans', function () {
    payCheckout(['A1'])->assertOk();

    expect(MT_Tests::$lastHttpRequest['data_hash']['expiry'])
        ->toBe(['start_time' => '2026-12-25 12:00:00 +0700', 'unit' => 'minute', 'duration' => 15]);
});

test('riwayat menampilkan batas waktu bayar hanya selama masih bisa dibayar', function () {
    payCheckout(['A1'])->assertOk();
    $payBefore = fn (?string $time) => $this->get(route('history.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('bookings.0.pay_before', $time));

    $payBefore('12:15');
    $this->travel(16)->minutes();
    $payBefore(null);
});

test('kegagalan Midtrans melepas kursinya', function () {
    MT_Tests::$stubHttpResponse = (string) json_encode(['status_code' => '500']);

    payCheckout(['A1'])->assertStatus(502)->assertJsonPath('message', 'Layanan pembayaran sedang bermasalah. Coba lagi beberapa saat.');

    expect(newestBooking()->status)->toBe('failed')->and(takenSeats())->toBe([]);
});

test('satu transaksi maksimal 10 kursi', function () {
    payCheckout([...seatRow('A'), 'B1'])->assertUnprocessable()->assertJsonPath('message', 'Maksimal 10 kursi dalam satu transaksi.');
    payCheckout(seatRow('A'))->assertOk();
});

test('satu akun maksimal menahan 20 kursi yang belum dibayar', function () {
    payCheckout(seatRow('A'))->assertOk();
    payCheckout(seatRow('B'))->assertOk();
    payCheckout(['C1'])->assertUnprocessable();
    payCheckout(['C1'], User::factory()->create())->assertOk();

    // Setelah lunas, kursinya tidak dihitung lagi
    Booking::firstOrFail()->update(['status' => 'paid']);
    payCheckout(['C2'])->assertOk();
});

test('checkout dibatasi 10 kali per menit untuk setiap akun', function () {
    foreach (range(1, 10) as $i) {
        payCheckout(['Z99'])->assertUnprocessable();
    }

    payCheckout(['A1'])->assertTooManyRequests()->assertJsonPath('message', 'Terlalu banyak percobaan. Tunggu sebentar lalu coba lagi.');
    payCheckout(['A1'], User::factory()->create())->assertOk();
});

// ---------- S-08: status hanya berubah bila memang boleh ----------

test('pembayaran yang sah melunasi booking', function (string $status) {
    payCheckout(['A1'])->assertOk();
    notifyBooking($booking = newestBooking(), $status);

    expect($booking->fresh())->status->toBe('paid')->payment_type->toBe('qris')->midtrans_transaction_id->toBe('trx-tiket-1');
})->with(['settlement', 'capture']);

test('pembayaran yang tidak sah tidak melunasi booking', function (string $status, array $extra, string $expected) {
    payCheckout(['A1'])->assertOk();
    notifyBooking($booking = newestBooking(), $status, $extra);

    expect($booking->fresh()->status)->toBe($expected);
})->with([
    'nominal berbeda' => ['settlement', ['gross_amount' => '1000.00'], 'pending'],
    'capture masih ditinjau' => ['capture', ['fraud_status' => 'challenge'], 'pending'],
    'ditolak, masih bisa dicoba lagi' => ['deny', [], 'pending'],
    'menunggu' => ['pending', [], 'pending'],
    'kedaluwarsa' => ['expire', [], 'expired'],
    'dibatalkan' => ['cancel', [], 'failed'],
]);

test('booking lunas tidak bisa digagalkan notifikasi', function (string $status) {
    Log::spy();
    payCheckout(['A1'])->assertOk();
    $booking = newestBooking();
    $booking->update(['status' => 'paid']);

    notifyBooking($booking, $status);

    expect($booking->fresh()->status)->toBe('paid');
})->with(['expire', 'cancel', 'deny', 'refund']);

test('notifikasi berulang tidak menggandakan poin dan kuota', function () {
    $promo = Promo::create(['name' => 'Promo Uji', 'discount_type' => 'fixed', 'discount_value' => 1000, 'quota' => 5,
        'start_date' => now()->subDay(), 'end_date' => now()->addDay()]);
    payCheckout(['A1', 'A2'])->assertOk();
    $booking = newestBooking();
    $booking->update(['promo_id' => $promo->id, 'points_earned' => 2]);

    notifyBooking($booking, 'settlement');
    notifyBooking($booking, 'expire');
    notifyBooking($booking, 'settlement');

    expect($this->buyer->fresh()->point_balance)->toBe(2)
        ->and(PointTransaction::count())->toBe(1)
        ->and($promo->fresh()->quota)->toBe(4);
});

test('poin tidak diberikan dua kali walaupun admin mengubah statusnya bolak-balik', function () {
    payCheckout(['A1', 'A2'])->assertOk();
    $booking = newestBooking();
    $booking->update(['points_earned' => 2]);

    foreach (['paid', 'failed', 'paid'] as $status) {
        $booking->update(['status' => $status]);
    }

    expect($this->buyer->fresh()->point_balance)->toBe(2)->and(PointTransaction::count())->toBe(1);
});

test('pembayaran yang terlambat tetap diterima bila kursinya masih kosong', function () {
    payCheckout(['A1'])->assertOk();
    $booking = newestBooking();
    $this->travel(25)->minutes();
    $this->get(route('history.index'));

    notifyBooking($booking, 'settlement');

    expect($booking->fresh()->status)->toBe('paid')->and(takenSeats())->toBe(['A1']);
});

test('pembayaran yang terlambat tidak menjual kursi yang sama dua kali', function () {
    $log = Log::spy();
    payCheckout(['A1', 'A2'])->assertOk();
    $late = newestBooking();
    $this->travel(25)->minutes();
    payCheckout(['A1'], User::factory()->create())->assertOk();

    notifyBooking($late, 'settlement');

    // Pembayarannya tercatat supaya admin bisa mengembalikan uangnya
    expect($late->fresh())->status->toBe('canceled')->midtrans_transaction_id->toBe('trx-tiket-1')
        ->and(takenSeats())->toBe(['A1']);
    $log->shouldHaveReceived('error')->once();
});

// ---------- Konfirmasi dari halaman pembeli ----------

test('pemilik bisa meminta server memeriksa pembayarannya', function () {
    payCheckout(['A1'])->assertOk()->assertJsonPath('booking_id', newestBooking()->id);
    paymentReplies($booking = newestBooking(), 'settlement');

    $this->actingAs(User::factory()->create())->postJson(route('history.confirm', $booking))->assertNotFound();
    expect($booking->fresh()->status)->toBe('pending');

    $this->actingAs($this->buyer)->postJson(route('history.confirm', $booking))->assertOk()->assertJson(['status' => 'paid']);
});

test('konfirmasi tidak menerima status milik booking lain', function () {
    payCheckout(['A1'])->assertOk();
    paymentReplies($booking = newestBooking(), 'settlement', ['order_id' => 'MVX-LAIN']);

    $this->postJson(route('history.confirm', $booking))->assertOk()->assertJson(['status' => 'pending']);
});

test('konfirmasi tetap menjawab bila Midtrans belum punya transaksinya', function () {
    payCheckout(['A1'])->assertOk();
    MT_Tests::$stubHttpResponse = (string) json_encode(['status_code' => '404', 'status_message' => "Transaction doesn't exist."]);

    $this->postJson(route('history.confirm', newestBooking()))->assertOk()->assertJson(['status' => 'pending']);
});

test('booking yang dibatalkan admin tidak bisa dihidupkan lagi oleh pembeli', function (string $status) {
    payCheckout(['A1'])->assertOk();
    $booking = newestBooking();
    $booking->update(['status' => 'paid']);
    $booking->update(['status' => $status]);
    paymentReplies($booking, 'settlement');

    $this->postJson(route('history.confirm', $booking))->assertOk()->assertJson(['status' => $status]);
    notifyBooking($booking, 'settlement');

    expect($booking->fresh()->status)->toBe($status);
})->with(['canceled', 'failed']);

// ---------- Panel admin ----------

test('admin tidak bisa melunasi booking yang kursinya sudah dibeli orang lain', function () {
    payCheckout(['A1'])->assertOk();
    $late = newestBooking();
    $this->travel(20)->minutes();
    payCheckout(['A1'], User::factory()->create())->assertOk();
    $this->actingAs(User::factory()->create(['role' => 'admin']));

    Livewire::test(EditBooking::class, ['record' => $late->id])
        ->fillForm(['status' => 'paid'])->call('save')->assertHasFormErrors(['status']);
    expect($late->fresh()->status)->toBe('expired');

    Livewire::test(EditBooking::class, ['record' => newestBooking()->id])
        ->fillForm(['status' => 'paid'])->call('save')->assertHasNoFormErrors();
    expect(newestBooking()->status)->toBe('paid');
});

test('daftar booking di panel menandai yang kedaluwarsa, dan tombol lunas tetap berjalan', function () {
    payCheckout(['A1'])->assertOk();
    $stale = newestBooking();
    $this->travel(20)->minutes();
    payCheckout(['A2'])->assertOk();
    $this->actingAs(User::factory()->create(['role' => 'admin']));

    Livewire::test(ListBookings::class)
        ->assertTableActionHidden('markAsPaid', $stale->fresh())
        ->callTableAction('markAsPaid', newestBooking());

    expect($stale->fresh()->status)->toBe('expired')->and(newestBooking()->status)->toBe('paid');
});
