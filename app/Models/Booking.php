<?php

namespace App\Models;

use App\Models\Concerns\GuardsDeletion;
use App\Services\PromoService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Booking extends Model
{
    use GuardsDeletion;

    protected $guarded = ['id'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
    public function showtime()
    {
        return $this->belongsTo(Showtime::class);
    }
    public function tickets()
    {
        return $this->hasMany(Ticket::class);
    }
    public function bookingProducts()
    {
        return $this->hasMany(BookingProduct::class);
    }
    public function snackOrders()
    {
        return $this->hasMany(SnackOrder::class);
    }
    public function promo()
    {
        return $this->belongsTo(Promo::class);
    }
    public function pointTransactions()
    {
        return $this->hasMany(PointTransaction::class);
    }

    /** Hanya booking lunas; dasar semua angka omzet dan tiket terjual. */
    public function scopePaid(Builder $query): void
    {
        $query->where('status', 'paid');
    }

    public function deletionProblem(): ?string
    {
        return ! in_array($this->status, ['failed', 'expired'], true)
            ? 'Hanya pesanan yang gagal atau kedaluwarsa yang bisa dihapus.'
            : null;
    }

    protected static function booted()
    {
        // Event 'updated' ini otomatis jalan setiap kali data booking di-save (diubah)
        static::updated(function (Booking $booking) {

            // Cek apakah statusnya BARU SAJA berubah menjadi 'paid'
            // Status yang diubah bolak-balik tidak boleh memotong kuota atau memberi poin dua kali
            if ($booking->isDirty('status') && $booking->status === 'paid' && $booking->pointTransactions()->doesntExist()) {

                // Urutan kuncinya sama dengan SeatService::reserve(): akun dulu, baru promo
                app(PromoService::class)->applyPointTransactions($booking);

                if ($booking->promo_id) {
                    // Diperiksa dan dikurangi oleh satu kueri, jadi kuota tidak pernah minus
                    Promo::whereKey($booking->promo_id)->where('quota', '>', 0)->decrement('quota');
                }
            }
        });
    }
}
