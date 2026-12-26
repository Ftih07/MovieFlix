<?php

use App\Filament\Resources\Bookings\Pages\ListBookings;
use App\Mail\TicketPaid;
use App\Models\Booking;
use App\Models\Movie;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;
use App\Services\BookingPaymentService;
use chillerlan\QRCode\QRCode;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    Mail::fake();
    $this->travelTo(now()->setDate(2026, 12, 25)->setTime(12, 0));

    $this->showtime = Showtime::create([
        'movie_id' => Movie::create(['title' => 'Senja & Laut', 'slug' => 'senja-laut', 'duration' => 90])->id,
        'studio_id' => Studio::create(['name' => 'Studio Uji', 'capacity' => 40])->id,
        'show_date' => '2026-12-26', 'start_time' => '19:30:00', 'end_time' => '21:00:00', 'price' => 40000,
    ]);
    $this->buyer = User::factory()->create(['name' => 'Rani <b>Uji</b>', 'email' => 'rani@example.com']);
});

function emailBooking(array $seats = ['B10', 'B9'], string $status = 'pending'): Booking
{
    $booking = Booking::create([
        'user_id' => test()->buyer->id, 'showtime_id' => test()->showtime->id,
        'booking_code' => 'BKG-'.implode('', $seats).'-'.fake()->unique()->numberBetween(1000, 9999),
        'subtotal_amount' => 80000, 'total_amount' => 80000, 'status' => $status,
    ]);
    foreach ($seats as $seat) {
        $booking->tickets()->create(['ticket_code' => Str::random(12), 'seat_code' => $seat]);
    }

    return $booking;
}

function emailPayment(Booking $booking, string $status = 'settlement'): object
{
    return (object) [
        'order_id' => $booking->booking_code, 'transaction_status' => $status, 'fraud_status' => 'accept',
        'gross_amount' => '80000.00', 'payment_type' => 'qris', 'transaction_id' => 'trx-1',
    ];
}

function ticketPayments(): BookingPaymentService
{
    return app(BookingPaymentService::class);
}

test('pembayaran dari midtrans mengirim satu e-tiket lewat antrean walaupun notifikasinya berulang', function () {
    $booking = emailBooking();

    ticketPayments()->applyStatus($booking, emailPayment($booking));
    ticketPayments()->applyStatus($booking, emailPayment($booking));
    ticketPayments()->markPaid($booking);

    expect(TicketPaid::class)->toImplement(ShouldQueue::class);
    Mail::assertQueuedCount(1);
    Mail::assertQueued(TicketPaid::class, fn (TicketPaid $mail) => $mail->hasTo('rani@example.com') && $mail->booking->is($booking));
});

test('tombol tandai lunas di panel ikut mengirim e-tiket', function () {
    $booking = emailBooking();

    Livewire::actingAs(User::factory()->create(['role' => 'admin']))->test(ListBookings::class)
        ->callTableAction('markAsPaid', $booking);

    expect($booking->fresh()->status)->toBe('paid');
    Mail::assertQueuedCount(1);
});

test('booking yang tidak menjadi lunas tidak mengirim e-tiket', function (string $status) {
    $booking = emailBooking();

    ticketPayments()->applyStatus($booking, emailPayment($booking, $status));

    Mail::assertNothingOutgoing();
})->with(['pending', 'deny', 'expire', 'cancel']);

test('pembayaran yang masuk setelah kursinya terjual tidak mengirim e-tiket', function () {
    $late = emailBooking(status: 'expired');
    emailBooking(status: 'paid');

    expect(ticketPayments()->applyStatus($late, emailPayment($late))->status)->toBe('canceled');
    Mail::assertNotQueued(TicketPaid::class);
});

test('penjualan demo yang diubah langsung lewat model tidak mengirim e-tiket', function () {
    emailBooking()->update(['status' => 'paid']);

    Mail::assertNothingOutgoing();
});

test('di produksi alamat fiktif berakhiran .test dilewati', function (string $environment, int $sent) {
    app()->detectEnvironment(fn () => $environment);
    $this->buyer->update(['email' => 'pelanggan1@movieflix.test']);

    ticketPayments()->markPaid(emailBooking());

    Mail::assertQueuedCount($sent);
})->with([['production', 0], ['local', 1]]);

test('antrean yang gagal tidak membatalkan pelunasan', function () {
    Exceptions::fake();
    Mail::shouldReceive('to')->andThrow(new RuntimeException('antrean mati'));
    $booking = emailBooking();

    ticketPayments()->applyStatus($booking, emailPayment($booking));

    expect($booking->fresh()->status)->toBe('paid');
    Exceptions::assertReported(RuntimeException::class);
});

test('isi e-tiket menyebut film, jadwal, kursi, snack, total, dan kode booking', function () {
    $booking = emailBooking();
    $popcorn = Product::create([
        'product_category_id' => ProductCategory::create(['name' => 'Camilan'])->id, 'name' => 'Popcorn Asin', 'price' => 25000,
    ]);
    $booking->bookingProducts()->create(['product_id' => $popcorn->id, 'quantity' => 2, 'price' => 25000]);

    $mail = new TicketPaid($booking);

    $mail->assertHasSubject('E-tiket Senja & Laut ('.$booking->booking_code.')');
    foreach (['Sabtu, 26 Desember 2026', '19.30 WIB', 'Studio Uji', 'B9, B10', '2x Popcorn Asin', 'Rp80.000', $booking->booking_code, route('history.index')] as $text) {
        $mail->assertSeeInHtml($text);
        $mail->assertSeeInText($text);
    }
    $mail->assertSeeInHtml('Rani &lt;b&gt;Uji&lt;/b&gt;', false);
    $mail->assertDontSeeInHtml('<b>Uji</b>', false);
});

test('qr di email berisi kode booking yang dibaca halaman pindai', function () {
    Mail::swap(new MailManager(app())); // Email sungguhan ke penampung di memori
    $booking = emailBooking();

    Mail::to('rani@example.com')->sendNow(new TicketPaid($booking));

    $email = Mail::getSymfonyTransport()->messages()->last()->getOriginalMessage();
    $qr = collect($email->getAttachments())->sole();
    expect($qr->getMediaType().'/'.$qr->getMediaSubtype())->toBe('image/png')
        ->and((new QRCode)->readFromBlob($qr->getBody())->data)->toBe($booking->booking_code)
        ->and($email->getHtmlBody())->toContain('cid:');
});
