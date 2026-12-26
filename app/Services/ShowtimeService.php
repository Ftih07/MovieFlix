<?php

namespace App\Services;

use App\Mail\TicketPaid;
use App\Models\Booking;
use App\Models\Showtime;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Mengubah dan membatalkan jadwal yang tiketnya mungkin sudah terjual, lalu mengabari pembelinya. */
class ShowtimeService
{
    public function __construct(private BookingPaymentService $payments) {}

    /**
     * @param  array<string, mixed>  $data  Sudah lolos aturan ShowtimeForm
     * @return int Jumlah pesanan yang dikirimi tiket baru
     *
     * @throws ValidationException bila jadwalnya baru saja dibatalkan
     */
    public function update(Showtime $showtime, array $data): int
    {
        return DB::transaction(function () use ($showtime, $data) {
            $showtime = Showtime::whereKey($showtime->id)->lockForUpdate()->firstOrFail();

            if ($showtime->canceled_at !== null) {
                throw ValidationException::withMessages(['data.start_time' => 'Jadwal ini sudah dibatalkan.']);
            }

            $previous = $showtime->label();
            $showtime->update($data);

            // Yang memengaruhi pembeli hanya hari, jam mulai, dan studionya
            if ($showtime->refresh()->label() === $previous) {
                return 0;
            }

            return $showtime->bookings()->paid()->with('user')->get()
                ->each(fn (Booking $booking) => BuyerMail::send($booking->user, new TicketPaid($booking, $previous)))
                ->count();
        }, attempts: 3);
    }

    /** @return Collection<int, Booking> Pesanan yang sudah dibayar, jadi uangnya harus dikembalikan */
    public function cancel(Showtime $showtime, ?string $reason): Collection
    {
        return DB::transaction(function () use ($showtime, $reason) {
            $showtime = Showtime::whereKey($showtime->id)->lockForUpdate()->firstOrFail();

            if ($showtime->canceled_at !== null) {
                return new Collection;
            }

            $showtime->update(['canceled_at' => now(), 'cancel_reason' => $reason]);

            return $this->payments->cancelAll($showtime);
        }, attempts: 3);
    }
}
