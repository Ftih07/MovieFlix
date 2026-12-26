<?php

use App\Filament\Resources\Showtimes\Pages\EditShowtime;
use App\Filament\Resources\Showtimes\Pages\ListShowtimes;
use App\Mail\BookingCanceled;
use App\Mail\TicketPaid;
use App\Models\Booking;
use App\Models\Movie;
use App\Models\Promo;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;
use App\Services\Agent\OccupancyService;
use App\Services\Agent\Period;
use App\Services\BookingPaymentService;
use App\Services\SeatService;
use App\Services\ShowtimeService;
use App\Services\SnackOrderService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Livewire\Livewire;

beforeEach(function () {
    Mail::fake();
    $this->travelTo(now()->setDate(2026, 12, 25)->setTime(12, 0));

    $this->movie = Movie::create(['title' => 'Film Uji', 'slug' => 'film-uji', 'duration' => 120]);
    $this->studio = Studio::create(['name' => 'Studio 1', 'capacity' => 40]);
    $this->showtime = Showtime::create([
        'movie_id' => $this->movie->id, 'studio_id' => $this->studio->id,
        'show_date' => '2026-12-26', 'start_time' => '14:00:00', 'end_time' => '16:00:00', 'price' => 50000,
    ]);
    $this->buyer = User::factory()->create(['email' => 'rani@example.com']);
    $this->admin = User::factory()->create(['role' => 'admin']);
});

/** Booking lunas lewat jalur yang sama dengan pembeli, jadi poin dan kuotanya ikut bergerak. */
function soldBooking(string $seat, array $override = [], bool $paid = true): Booking
{
    $booking = Booking::create([
        'user_id' => test()->buyer->id, 'showtime_id' => test()->showtime->id, 'booking_code' => 'BKG-'.$seat,
        'subtotal_amount' => 50000, 'total_amount' => 50000, 'status' => 'pending', ...$override,
    ]);
    $booking->tickets()->create(['ticket_code' => Str::random(12), 'seat_code' => $seat]);

    if ($paid) {
        app(BookingPaymentService::class)->markPaid($booking);
        Mail::fake(); // E-tiket pertamanya bukan bagian dari test ini
    }

    return $booking->refresh();
}

function editShowtimeForm(array $data)
{
    return Livewire::actingAs(test()->admin)->test(EditShowtime::class, ['record' => test()->showtime->id])
        ->fillForm($data)->call('save');
}

function cancelShowtime(?string $reason = null)
{
    return Livewire::actingAs(test()->admin)->test(ListShowtimes::class)
        ->callTableAction('cancelShowtime', test()->showtime, ['cancel_reason' => $reason]);
}

function latePayment(Booking $booking): object
{
    return (object) [
        'order_id' => $booking->booking_code, 'transaction_status' => 'settlement', 'gross_amount' => '50000.00',
        'payment_type' => 'qris', 'transaction_id' => 'trx-telat',
    ];
}

// --- Jadwal diubah ---

test('mengubah hari, jam, atau studio mengirim tiket baru ke pembeli yang sudah lunas', function (Closure $data) {
    $booking = soldBooking('A1');
    soldBooking('A2', paid: false);

    editShowtimeForm($data())->assertHasNoFormErrors()->assertNotified('1 pesanan dikabari lewat email.');

    Mail::assertQueuedCount(1);
    Mail::assertQueued(TicketPaid::class, fn (TicketPaid $mail) => $mail->hasTo('rani@example.com')
        && $mail->booking->is($booking) && $mail->previous === 'Sabtu, 26 Desember 2026, 14.00 WIB, Studio 1');
})->with([
    'hari' => [fn () => ['show_date' => '2026-12-27']],
    'jam' => [fn () => ['start_time' => '15:00', 'end_time' => '17:00']],
    'studio' => [fn () => ['studio_id' => Studio::create(['name' => 'Studio 2', 'capacity' => 40])->id]],
]);

test('mengubah harga atau jam selesai saja tidak mengirim email', function () {
    soldBooking('A1');

    editShowtimeForm(['price' => 60000, 'end_time' => '16:15'])->assertHasNoFormErrors();

    expect((int) $this->showtime->fresh()->price)->toBe(60000);
    Mail::assertNothingOutgoing();
});

test('email perubahan menyebut jadwal lama dan jadwal baru', function () {
    $booking = soldBooking('A1');
    $this->showtime->update(['start_time' => '15:30:00']);

    $mail = new TicketPaid($booking->fresh(), 'Sabtu, 26 Desember 2026, 14.00 WIB, Studio 1');

    $mail->assertHasSubject('Jadwal berubah: Film Uji (BKG-A1)');
    foreach (['Sabtu, 26 Desember 2026, 14.00 WIB, Studio 1', '15.30 WIB', 'BKG-A1'] as $text) {
        $mail->assertSeeInHtml($text);
        $mail->assertSeeInText($text);
    }
});

test('jadwal yang tiketnya sudah terjual tidak bisa diganti filmnya atau dipindah ke studio tanpa kursi itu', function () {
    soldBooking('D5');
    $other = Movie::create(['title' => 'Film Lain', 'slug' => 'film-lain', 'duration' => 120]);
    $small = Studio::create(['name' => 'Studio Kecil', 'capacity' => 30]);

    editShowtimeForm(['movie_id' => $other->id])->assertHasFormErrors(['movie_id']);
    editShowtimeForm(['studio_id' => $small->id])->assertHasFormErrors(['studio_id'])->assertSee('D5');

    expect($this->showtime->fresh())->movie_id->toBe($this->movie->id)->studio_id->toBe($this->studio->id);
    Mail::assertNothingOutgoing();
});

test('jadwal tanpa tiket bebas diubah', function () {
    $other = Movie::create(['title' => 'Film Lain', 'slug' => 'film-lain', 'duration' => 120]);

    editShowtimeForm(['movie_id' => $other->id, 'studio_id' => Studio::create(['name' => 'Kecil', 'capacity' => 10])->id])
        ->assertHasNoFormErrors();

    expect($this->showtime->fresh()->movie_id)->toBe($other->id);
});

// --- Jadwal dibatalkan ---

test('membatalkan jadwal membatalkan pesanan lunas, melepas yang belum dibayar, dan mengabari pembeli', function () {
    $paid = soldBooking('A1');
    $pending = soldBooking('A2', paid: false);

    cancelShowtime('Proyektor rusak')->assertNotified('Jadwal dibatalkan');

    expect($paid->fresh()->status)->toBe('canceled')
        ->and($pending->fresh()->status)->toBe('expired')
        ->and($this->showtime->fresh())->canceled_at->not->toBeNull()->cancel_reason->toBe('Proyektor rusak');
    Mail::assertQueuedCount(1);
    Mail::assertQueued(BookingCanceled::class, fn (BookingCanceled $mail) => $mail->hasTo('rani@example.com') && $mail->booking->is($paid));
});

test('email pembatalan menyebut alasan, uang, dan poin yang kembali', function () {
    $this->buyer->forceFill(['point_balance' => 5])->save();
    $booking = soldBooking('A1', ['points_used' => 3]);
    cancelShowtime('Proyektor <rusak>');

    $mail = new BookingCanceled($booking->fresh());

    $mail->assertHasSubject('Tiket dibatalkan: Film Uji (BKG-A1)');
    foreach (['Sabtu, 26 Desember 2026', 'Proyektor <rusak>', 'Rp50.000', '3 poin', 'BKG-A1'] as $text) {
        $mail->assertSeeInHtml($text);
        $mail->assertSeeInText($text);
    }
});

test('email pembatalan hanya menyebut poin yang benar-benar terpotong', function () {
    $this->buyer->forceFill(['point_balance' => 1])->save();
    $booking = soldBooking('A1', ['points_used' => 3, 'points_earned' => 2]);
    cancelShowtime();

    (new BookingCanceled($booking->fresh()))->assertSeeInHtml('1 poin')->assertDontSeeInHtml('3 poin');
    expect($this->buyer->fresh()->point_balance)->toBe(1);
});

test('poin yang dipakai kembali, poin yang didapat ditarik, dan kuota promonya kembali', function () {
    $promo = Promo::create([
        'name' => 'Promo Uji', 'discount_type' => 'fixed', 'discount_value' => 1000, 'quota' => 5,
        'start_date' => now()->subDay(), 'end_date' => now()->addWeek(), 'is_active' => true,
    ]);
    $this->buyer->forceFill(['point_balance' => 5])->save();
    soldBooking('A1', ['points_used' => 3, 'points_earned' => 1, 'promo_id' => $promo->id]);
    expect($this->buyer->fresh()->point_balance)->toBe(3)->and(Promo::toBase()->value('quota'))->toEqual(4);

    cancelShowtime();
    // Klik ganda atau admin kedua tidak boleh mengembalikannya dua kali
    expect(app(ShowtimeService::class)->cancel($this->showtime, null))->toBeEmpty();

    expect($this->buyer->fresh()->point_balance)->toBe(5)->and(Promo::toBase()->value('quota'))->toEqual(5);
});

test('poin hadiah yang sudah terlanjur dipakai tidak membuat saldo minus', function () {
    soldBooking('A1', ['points_earned' => 2]);
    $this->buyer->forceFill(['point_balance' => 0])->save();
    $this->buyer->pointTransactions()->update(['balance' => 0]);

    cancelShowtime();

    expect($this->buyer->fresh()->point_balance)->toBe(0);
});

test('pembayaran yang masuk setelah jadwalnya dibatalkan tidak menjadi tiket dan pembelinya dikabari', function () {
    $booking = soldBooking('A1', paid: false);
    cancelShowtime();
    Mail::assertNothingOutgoing();

    app(BookingPaymentService::class)->applyStatus($booking, latePayment($booking));
    app(BookingPaymentService::class)->applyStatus($booking, latePayment($booking));

    expect($booking->fresh()->status)->toBe('canceled');
    Mail::assertQueuedCount(1);
    Mail::assertQueued(BookingCanceled::class);
});

test('pembeli yang kursinya terlanjur dijual ke orang lain juga dikabari', function () {
    $late = soldBooking('A1', ['status' => 'expired'], paid: false);
    soldBooking('A1', ['booking_code' => 'BKG-LAIN']);

    app(BookingPaymentService::class)->applyStatus($late, latePayment($late));

    Mail::assertQueued(BookingCanceled::class, fn (BookingCanceled $mail) => $mail->booking->is($late));
    (new BookingCanceled($late->fresh()))->assertSeeInHtml('sudah dibeli orang lain')->assertSeeInHtml('Rp50.000');
});

test('pembeli yang halamannya sudah terbuka tidak bisa membeli jadwal yang baru dibatalkan', function () {
    $stale = Showtime::findOrFail($this->showtime->id);
    $this->showtime->update(['canceled_at' => now()]);

    expect(fn () => app(SeatService::class)->reserve($stale, ['A1'], $this->buyer->id, [], fn () => soldBooking('A1', paid: false)))
        ->toThrow(HttpResponseException::class);
    expect(Booking::count())->toBe(0);
});

test('perubahan ditolak bila jadwalnya baru saja dibatalkan admin lain', function () {
    $stale = Showtime::findOrFail($this->showtime->id);
    $this->showtime->update(['canceled_at' => now()]);

    expect(fn () => app(ShowtimeService::class)->update($stale, ['price' => 1]))->toThrow(ValidationException::class);
});

test('tombol lunas tidak menghidupkan pesanan di jadwal yang dibatalkan', function () {
    $booking = soldBooking('A1', paid: false);
    cancelShowtime();

    expect(app(BookingPaymentService::class)->markPaid($booking)->all())->toBe(['A1'])
        ->and($booking->fresh()->status)->toBe('expired');
});

test('snack menyusul yang terbayar setelah pembatalan dicatat supaya uangnya dikembalikan', function () {
    $booking = soldBooking('A1');
    $order = $booking->snackOrders()->create(['order_code' => 'SNCK-1', 'items' => [], 'total_amount' => 50000, 'status' => 'pending']);
    cancelShowtime();
    $log = Log::spy();

    app(SnackOrderService::class)->applyPaymentStatus($order, (object) ['order_id' => 'SNCK-1', 'transaction_status' => 'settlement', 'gross_amount' => '50000.00']);

    $log->shouldHaveReceived('error')->once();
});

test('jadwal yang dibatalkan hilang dari situs dan tidak bisa dibeli', function () {
    $this->showtime->update(['canceled_at' => now()]);

    $this->get(route('movies.show', $this->movie->slug))
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Movies/Show', false)->has('groupedShowtimes', 0));
    $this->get(route('movies.index', ['date' => '2026-12-26']))
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Movies/Index', false)->has('movies.data', 0));

    $this->actingAs($this->buyer)->get(route('booking.show', $this->showtime))->assertRedirect(route('movies.index'));
    $this->postJson(route('booking.checkout', $this->showtime), ['seats' => ['A1']])->assertUnprocessable();
    expect(Booking::count())->toBe(0);
});

test('jam jadwal yang dibatalkan boleh dipakai jadwal lain, dan agen tidak menghitungnya', function () {
    $this->showtime->update(['canceled_at' => now()]);

    expect(Showtime::overlapping($this->studio->id, '2026-12-26', '14:00:00', '16:00:00')->count())->toBe(0)
        ->and(app(OccupancyService::class)->report(
            new Period(CarbonImmutable::parse('2026-12-26'), CarbonImmutable::parse('2026-12-26')), 20,
        )->showtimes)->toHaveCount(0);
});

test('jadwal yang dibatalkan tidak bisa diubah atau dibatalkan lagi', function () {
    $this->showtime->update(['canceled_at' => now()]);

    Livewire::actingAs($this->admin)->test(ListShowtimes::class)
        ->assertTableActionHidden('cancelShowtime', $this->showtime)->assertTableActionHidden('edit', $this->showtime)
        ->assertSee('Dibatalkan');
    Livewire::test(EditShowtime::class, ['record' => $this->showtime->id])->assertRedirect();
});

test('jadwal yang sudah selesai tidak bisa dibatalkan', function () {
    $this->travelTo(now()->setDate(2026, 12, 26)->setTime(16, 1));

    Livewire::actingAs($this->admin)->test(ListShowtimes::class)->assertTableActionHidden('cancelShowtime', $this->showtime);
});

test('hanya admin yang bisa membatalkan jadwal', function () {
    $page = Livewire::actingAs($this->admin)->test(ListShowtimes::class);
    $this->admin->update(['role' => 'customer']);
    $this->actingAs($this->admin->fresh());

    $page->assertTableActionHidden('cancelShowtime', $this->showtime);
});

test('jadwal yang sudah punya pesanan tidak bisa dihapus', function () {
    $booking = soldBooking('A1');

    Livewire::actingAs($this->admin)->test(EditShowtime::class, ['record' => $this->showtime->id])->callAction('delete');
    Livewire::test(ListShowtimes::class)->callTableBulkAction('delete', [$this->showtime]);

    expect($this->showtime->fresh())->not->toBeNull()->and($booking->fresh())->not->toBeNull();
});

test('jadwal tanpa pesanan tetap bisa dihapus', function () {
    Livewire::actingAs($this->admin)->test(EditShowtime::class, ['record' => $this->showtime->id])->callAction('delete');

    expect($this->showtime->fresh())->toBeNull();
});
