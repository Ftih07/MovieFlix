<?php

namespace App\Services;

use App\Mail\BookingCanceled;
use App\Mail\TicketPaid;
use App\Models\Booking;
use App\Models\Showtime;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Satu-satunya tempat status pembayaran booking tiket berubah, supaya satu kursi tidak pernah dimiliki dua booking. */
class BookingPaymentService
{
    /** Batas waktu bayar yang dikirim ke Midtrans. */
    public const PAY_MINUTES = 15;

    /** Kursi ditahan sedikit lebih lama, karena notifikasi pembayaran di menit terakhir bisa terlambat. */
    private const HOLD_MINUTES = 20;

    /** Status yang masih bisa menjadi lunas. Booking yang gagal atau dibatalkan admin tidak bisa dihidupkan lagi. */
    private const PAYABLE_STATUSES = ['pending', 'expired'];

    public function __construct(private SeatService $seats, private PromoService $promos) {}

    /**
     * Lepaskan kursi dari booking yang tidak dibayar. Tidak memakai cron; dipanggil sebelum denah, checkout,
     * riwayat, dan daftar booking dibaca. Aman bila pembayarannya masuk bersamaan, karena statusnya diperiksa
     * lagi oleh UPDATE yang sama.
     */
    public function expireStale(): void
    {
        Booking::where('status', 'pending')
            ->where('created_at', '<=', now()->subMinutes(self::HOLD_MINUTES))
            ->update(['status' => 'expired']);
    }

    /** @return array{start_time: string, unit: string, duration: int} Parameter "expiry" untuk Snap */
    public static function expiry(Booking $booking): array
    {
        // Tanpa start_time, Midtrans menghitungnya sejak pembeli memilih cara bayar
        return ['start_time' => $booking->created_at->format('Y-m-d H:i:s O'), 'unit' => 'minute', 'duration' => self::PAY_MINUTES];
    }

    /** Jam terakhir untuk membayar; null bila tidak bisa dibayar lagi. */
    public static function payBefore(Booking $booking): ?string
    {
        $deadline = $booking->created_at->addMinutes(self::PAY_MINUTES);

        return $booking->status === 'pending' && $deadline->isFuture() ? $deadline->format('H:i') : null;
    }

    /** Hanya untuk status yang diambil server langsung dari Midtrans. */
    public static function isSuccessful(object $payment): bool
    {
        $status = $payment->transaction_status ?? null;

        return $status === 'settlement' || ($status === 'capture' && ($payment->fraud_status ?? 'accept') === 'accept');
    }

    /**
     * Terapkan status transaksi yang diambil server langsung dari Midtrans. Aman dipanggil berulang.
     *
     * Hanya booking yang menunggu yang bisa gagal; booking lunas tidak pernah diturunkan. "deny" tidak dianggap
     * gagal, karena pembeli masih bisa mencoba lagi di popup yang sama.
     */
    public function applyStatus(Booking $booking, object $payment): Booking
    {
        return $this->locked($booking, function (Booking $booking) use ($payment) {
            if (($payment->order_id ?? null) !== $booking->booking_code) {
                return $booking;
            }

            $status = $payment->transaction_status ?? null;

            if (self::isSuccessful($payment)) {
                return in_array($booking->status, self::PAYABLE_STATUSES, true) ? $this->receive($booking, $payment) : $booking;
            }

            if ($booking->status === 'pending' && in_array($status, ['cancel', 'expire'], true)) {
                $booking->update(['status' => $status === 'expire' ? 'expired' : 'failed']);
            } elseif ($booking->status === 'paid' && $status !== 'pending') {
                Log::warning('Midtrans melaporkan masalah pada booking lunas. Periksa manual.', [
                    'booking_code' => $booking->booking_code, 'transaction_status' => $status,
                ]);
            }

            return $booking;
        });
    }

    /** @return Collection<int, string> Kursi yang tidak bisa dipakai lagi, lihat SeatService::conflicts(); bila ada, statusnya tidak berubah */
    public function markPaid(Booking $booking): Collection
    {
        return $this->locked($booking, function (Booking $booking) {
            $conflicts = $this->seats->conflicts($booking);

            if ($conflicts->isEmpty()) {
                $booking->update(['status' => 'paid']);
            }

            return $conflicts;
        });
    }

    /**
     * Batalkan semua pesanan di jadwal yang baru dibatalkan admin. Dipanggil oleh ShowtimeService::cancel(),
     * yang sudah mengunci jadwalnya. Pesanan yang belum dibayar cukup dilepas; bila pembayarannya tetap masuk,
     * receive() membatalkannya dan mengabari pembelinya.
     *
     * @return Collection<int, Booking> Pesanan yang sudah dibayar
     */
    public function cancelAll(Showtime $showtime): Collection
    {
        $bookings = $showtime->bookings()->whereIn('status', SeatService::HOLDING_STATUSES)->orderBy('id')->lockForUpdate()->get();
        [$paid, $pending] = $bookings->toBase()->partition(fn (Booking $booking) => $booking->status === 'paid');
        // Semua akun sebelum promo, sama dengan urutan SeatService::reserve()
        User::whereKey($paid->pluck('user_id')->unique()->all())->orderBy('id')->lockForUpdate()->get(['id']);

        $pending->each(fn (Booking $booking) => $booking->update(['status' => 'expired']));
        $paid->each(fn (Booking $booking) => $this->promos->reversePointTransactions($booking));
        $paid->each(function (Booking $booking) {
            $this->promos->returnQuota($booking);
            $booking->update(['status' => 'canceled']);
            BuyerMail::send($booking->user, new BookingCanceled($booking));
        });

        return $paid->values();
    }

    private function receive(Booking $booking, object $payment): Booking
    {
        if ((int) round((float) ($payment->gross_amount ?? 0)) !== (int) $booking->total_amount) {
            Log::warning('Nominal pembayaran tiket tidak cocok.', ['booking_code' => $booking->booking_code]);

            return $booking;
        }

        $conflicts = $this->seats->conflicts($booking);

        if ($conflicts->isNotEmpty()) {
            Log::error('Pembayaran masuk setelah kursinya terjual ke pembeli lain atau jadwalnya dibatalkan. Kembalikan uangnya.', [
                'booking_code' => $booking->booking_code, 'seats' => $conflicts->all(),
            ]);
        }

        $booking->update([
            'status' => $conflicts->isEmpty() ? 'paid' : 'canceled',
            'payment_type' => $payment->payment_type ?? null,
            'midtrans_transaction_id' => $payment->transaction_id ?? null,
        ]);

        return $booking;
    }

    /**
     * Kunci yang sama dengan SeatService::reserve(), jadi harus menjadi kueri pertama di transaksinya.
     *
     * @template T
     *
     * @param  callable(Booking): T  $callback
     * @return T
     */
    private function locked(Booking $booking, callable $callback): mixed
    {
        return DB::transaction(function () use ($booking, $callback) {
            Showtime::whereKey($booking->showtime_id)->lockForUpdate()->firstOrFail();

            $booking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $before = $booking->status;
            $result = $callback($booking);

            // Sengaja bukan di event model Booking, karena penjualan demo juga menjadi lunas lewat model
            if ($booking->status !== $before && $booking->status === 'paid') {
                BuyerMail::send($booking->user, new TicketPaid($booking));
            } elseif ($booking->status !== $before && $booking->status === 'canceled') {
                BuyerMail::send($booking->user, new BookingCanceled($booking));
            }

            return $result;
        }, attempts: 3);
    }
}
