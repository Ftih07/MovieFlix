<?php

namespace App\Mail;

use App\Models\Booking;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** E-tiket untuk booking yang baru lunas, atau penggantinya bila jadwalnya diubah admin. */
class TicketPaid extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /** Diulang sendiri bila server email sedang bermasalah; angka ini mengalahkan --tries milik worker. */
    public int $tries = 3;

    /** @var list<int> Detik sebelum percobaan berikutnya */
    public array $backoff = [60, 300];

    public int $timeout = 60;

    /** @param  string|null  $previous  Jadwal lamanya, bila email ini mengabarkan perubahan */
    public function __construct(public Booking $booking, public ?string $previous = null) {}

    public function envelope(): Envelope
    {
        $prefix = $this->previous === null ? 'E-tiket' : 'Jadwal berubah:';

        return new Envelope(subject: "{$prefix} {$this->booking->showtime->movie->title} ({$this->booking->booking_code})");
    }

    public function content(): Content
    {
        $booking = $this->booking->loadMissing(['user', 'showtime.movie', 'showtime.studio', 'tickets', 'bookingProducts.product']);
        $startsAt = $booking->showtime->startsAt()->locale('id');

        return new Content(view: 'mail.ticket-paid', text: 'mail.ticket-paid-text', with: [
            'name' => $booking->user->name,
            'intro' => $this->previous === null
                ? 'Pembayaranmu sudah kami terima. Berikut tiketmu.'
                : "Bioskop mengubah jadwal tiketmu yang semula {$this->previous}. Kursimu tetap sama, dan berikut tiket terbarumu. Bila tidak bisa datang di jadwal baru, hubungi petugas bioskop.",
            'movie' => $booking->showtime->movie->title,
            'details' => array_filter([
                'Tanggal' => $startsAt->isoFormat('dddd, D MMMM YYYY'),
                'Jam' => $startsAt->format('H.i').' WIB',
                'Studio' => $booking->showtime->studio->name,
                'Kursi' => $booking->tickets->pluck('seat_code')->sort(SORT_NATURAL)->join(', '),
                'Snack' => $booking->bookingProducts->map(fn ($item) => "{$item->quantity}x {$item->product->name}")->join(', '),
                'Total' => 'Rp'.number_format($booking->total_amount, 0, ',', '.'),
            ]),
            'code' => $booking->booking_code,
            'qr' => $this->qrCode(),
            'ticketsUrl' => route('history.index'),
        ]);
    }

    /** PNG, karena Gmail tidak menampilkan SVG. Tanpa ekstensi GD, kode booking di email tetap bisa diketik petugas. */
    private function qrCode(): ?string
    {
        if (! extension_loaded('gd')) {
            return null;
        }

        return (new QRCode(new QROptions([
            'outputType' => QROutputInterface::GDIMAGE_PNG, 'outputBase64' => false, 'scale' => 8,
        ])))->render($this->booking->booking_code);
    }
}
