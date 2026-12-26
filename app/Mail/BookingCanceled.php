<?php

namespace App\Mail;

use App\Models\Booking;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Pesanan yang sudah dibayar tetapi dibatalkan: jadwalnya batal, atau pembayarannya masuk setelah kursinya terjual. */
class BookingCanceled extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> Detik sebelum percobaan berikutnya */
    public array $backoff = [60, 300];

    public int $timeout = 60;

    public function __construct(public Booking $booking) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Tiket dibatalkan: {$this->booking->showtime->movie->title} ({$this->booking->booking_code})");
    }

    public function content(): Content
    {
        $booking = $this->booking->loadMissing(['user', 'showtime.movie', 'showtime.studio', 'tickets']);
        $showtime = $booking->showtime;
        // Yang benar-benar terpotong saat lunas; pembayaran yang terlambat tidak memotong poin sama sekali.
        // Penarikan poin hadiah juga tercatat sebagai "redeemed", tetapi selalu sesudahnya.
        $points = $booking->points_used > 0
            ? (int) $booking->pointTransactions()->where('type', 'redeemed')->oldest('id')->value('amount')
            : 0;

        return new Content(view: 'mail.booking-canceled', text: 'mail.booking-canceled-text', with: [
            'name' => $booking->user->name,
            'movie' => $showtime->movie->title,
            'reason' => $showtime->canceled_at === null
                ? 'Pembayaranmu masuk setelah batas waktunya, dan kursinya sudah dibeli orang lain.'
                : 'Jadwal ini dibatalkan oleh bioskop.'.($showtime->cancel_reason ? " Alasan: {$showtime->cancel_reason}" : ''),
            'details' => [
                'Jadwal' => $showtime->label(),
                'Kursi' => $booking->tickets->pluck('seat_code')->sort(SORT_NATURAL)->join(', '),
                'Kode' => $booking->booking_code,
            ],
            'refund' => $booking->total_amount > 0 ? 'Rp'.number_format($booking->total_amount, 0, ',', '.') : null,
            'points' => $points,
        ]);
    }
}
