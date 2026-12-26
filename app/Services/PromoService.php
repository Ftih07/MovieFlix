<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\PointTransaction;
use App\Models\Promo;
use App\Models\Showtime;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PromoService
{
    /** Setiap jenis di sini harus diperiksa di evaluatePromo(). */
    private const SUPPORTED_RULES = ['min_purchase_amount', 'min_ticket_qty', 'specific_day'];

    /**
     * Kalkulasi total diskon dan poin. Poin dan kuota yang ditahan pesanan belum dibayar tidak dipakai lagi.
     * Untuk menyimpan booking, panggil di dalam SeatService::reserve() supaya angkanya tidak berubah di tengah jalan.
     *
     * @param  Showtime|null  $showtime  Jadwal yang dibeli. Tanpa ini, promo bertarget jadwal tidak dipakai.
     */
    public function calculate(float $subtotal, int $ticketQty, ?string $promoCode, bool $usePoints, $user, ?Showtime $showtime = null): array
    {
        $discountAmount = 0;
        $pointsDiscount = 0;
        $promoId = null;

        $bestPromoId = null;
        $maxDiscountAmount = 0;

        // --- 1. CEK PROMO MANUAL (YANG DI-INPUT USER) ---
        if ($promoCode) {
            $manualPromo = Promo::available()->where('code', $promoCode)->with('rules')->first();

            if ($manualPromo) {
                // Panggil method helper evaluatePromo
                $check = $this->evaluatePromo($manualPromo, $subtotal, $ticketQty, $showtime);
                if ($check['isValid']) {
                    $maxDiscountAmount = $check['discountAmount'];
                    $bestPromoId = $manualPromo->id;
                } else {
                    return ['error' => 'Syarat promo ' . $promoCode . ' tidak terpenuhi.'];
                }
            } elseif (Promo::current()->where('code', $promoCode)->exists()) {
                return ['error' => 'Kuota promo ' . $promoCode . ' sedang habis. Coba lagi beberapa saat lagi.'];
            } else {
                return ['error' => 'Promo tidak valid atau sudah expired.'];
            }
        }

        // --- 2. CEK PROMO AUTO-APPLY (TANPA KODE) ---
        // Ini yang bikin "Diskon Sultan" bisa jalan otomatis
        $autoPromos = Promo::available()->whereNull('code')->with('rules')->get();

        foreach ($autoPromos as $autoPromo) {
            $check = $this->evaluatePromo($autoPromo, $subtotal, $ticketQty, $showtime);

            // Kalau promo auto ini valid dan diskonnya lebih gede dari promo manual, pakai ini.
            if ($check['isValid'] && $check['discountAmount'] > $maxDiscountAmount) {
                $maxDiscountAmount = $check['discountAmount'];
                $bestPromoId = $autoPromo->id;
            }
        }

        // --- SET HASIL DISKON TERBAIK ---
        $discountAmount = $maxDiscountAmount;
        $promoId = $bestPromoId;

        // --- 3. KALKULASI PENGGUNAAN POIN ---
        $pointsUsed = 0;
        $pointsHeld = 0;
        if ($usePoints) {
            $this->expirePoints($user);
        }

        if ($usePoints && $user->point_balance > 0) {
            $pointsHeld = min($user->point_balance, (int) $user->bookings()->where('status', 'pending')->sum('points_used'));
            $remainingAmount = $subtotal - $discountAmount;
            $maxPointsNeeded = (int) ceil($remainingAmount / 1000);
            $pointsUsed = min($user->point_balance - $pointsHeld, $maxPointsNeeded);
            $pointsDiscount = $pointsUsed * 1000;

            if ($pointsDiscount > $remainingAmount) {
                $pointsDiscount = $remainingAmount;
            }
        }

        // --- 4. KALKULASI GRAND TOTAL & POIN EARNED ---
        $totalAmount = (int) max(0, $subtotal - $discountAmount - $pointsDiscount);
        $pointsEarned = intdiv($totalAmount, 50000);

        return [
            'subtotal' => $subtotal,
            'promo_id' => $promoId,
            'discount_amount' => $discountAmount,
            'points_used' => $pointsUsed,
            'points_held' => $pointsHeld,
            'points_discount' => $pointsDiscount,
            'total_amount' => $totalAmount,
            'points_earned' => $pointsEarned
        ];
    }

    /**
     * HELPER FUNCTION: Untuk mengevaluasi rules dan menghitung nominal diskon
     * (Semua logika pengecekan rule termasuk specific_day ada di sini)
     */
    private function evaluatePromo(Promo $promo, float $subtotal, int $ticketQty, ?Showtime $showtime): array
    {
        $isValid = $promo->appliesToShowtime($showtime);
        foreach ($promo->rules as $rule) {
            // Syarat yang belum didukung tidak boleh membuat promo berlaku untuk semua orang
            if (! in_array($rule->rule_type, self::SUPPORTED_RULES, true)) {
                $isValid = false;
            }
            // Cek Minimal Belanja
            if ($rule->rule_type === 'min_purchase_amount' && $subtotal < $rule->rule_value) {
                $isValid = false;
            }
            // Cek Minimal Jumlah Tiket
            if ($rule->rule_type === 'min_ticket_qty' && $ticketQty < $rule->rule_value) {
                $isValid = false;
            }
            // Cek Hari Tertentu (specific_day)
            if ($rule->rule_type === 'specific_day') {
                $today = now()->format('l');
                if (strtolower($today) !== strtolower($rule->rule_value)) {
                    $isValid = false;
                }
            }
        }

        $discountAmount = 0;
        if ($isValid) {
            if ($promo->discount_type === 'fixed') {
                $discountAmount = $promo->discount_value;
            } elseif ($promo->discount_type === 'percentage') {
                $calc = ($promo->discount_value / 100) * $subtotal;
                $discountAmount = $promo->max_discount ? min($calc, $promo->max_discount) : $calc;
            }
        }

        return [
            'isValid' => $isValid,
            // Rupiah bulat, tidak pernah negatif, dan tidak pernah melebihi harga
            'discountAmount' => (int) floor(max(0, min($subtotal, $discountAmount))),
        ];
    }

    /**
     * Promo yang kuotanya harus dikunci sebelum checkout. Sengaja tanpa model: Promo::pluck('id') memicu event
     * "retrieved" pada promo tanpa tanggal, yang mengubah is_active menjadi false.
     *
     * @return array<int, int>
     */
    public function limitedPromoIds(): array
    {
        return Promo::current()->whereNotNull('quota')->toBase()->pluck('id')->all();
    }

    /**
     * Hanguskan poin yang kedaluwarsa. Tidak memakai cron; dipanggil sebelum saldo ditampilkan atau dipakai.
     * Poin yang ditahan pesanan belum dibayar menunggu sampai pesanannya lunas atau kedaluwarsa.
     */
    public function expirePoints(User $user): void
    {
        $stale = fn () => PointTransaction::stale()->where('user_id', $user->id);

        if ($stale()->doesntExist()) {
            return;
        }

        DB::transaction(function () use ($user, $stale) {
            $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $held = (int) $locked->bookings()->where('status', 'pending')->sum('points_used');
            $expired = 0;

            // redeemPoints() memakai yang paling cepat kedaluwarsa, jadi yang ditahan juga dari urutan depan
            foreach ($stale()->orderBy('expired_at')->orderBy('id')->lockForUpdate()->get() as $source) {
                $kept = min($held, $source->balance);
                $held -= $kept;
                $points = $source->balance - $kept;

                if ($points > 0) {
                    $source->decrement('balance', $points);
                    PointTransaction::create(['user_id' => $locked->id, 'type' => 'expired', 'amount' => $points, 'balance' => 0]);
                    $expired += $points;
                }
            }

            $locked->decrement('point_balance', min($expired, max(0, $locked->point_balance)));
            // Akun yang sedang masuk dikirim ke halaman dari objek ini
            $user->forceFill(['point_balance' => $locked->point_balance])->syncOriginalAttribute('point_balance');
        });
    }

    /** Terapkan mutasi poin. Dipanggil hanya saat status booking menjadi lunas. */
    public function applyPointTransactions(Booking $booking): void
    {
        DB::transaction(function () use ($booking) {
            // Dua booking milik akun yang sama bisa lunas bersamaan di jadwal yang berbeda
            $user = User::whereKey($booking->user_id)->lockForUpdate()->firstOrFail();

            if ($booking->points_used > 0) {
                $this->redeemPoints($booking, $user);
            }

            if ($booking->points_earned > 0) {
                PointTransaction::create([
                    'user_id' => $user->id,
                    'booking_id' => $booking->id,
                    'type' => 'earned',
                    'amount' => $booking->points_earned,
                    'balance' => $booking->points_earned,
                    'expired_at' => now()->addMonths(6),
                ]);
                $user->increment('point_balance', $booking->points_earned);
            }
        });
    }

    /** Kembalikan poin yang dipakai dan tarik poin yang didapat. Dipanggil saat booking lunas dibatalkan. */
    public function reversePointTransactions(Booking $booking): void
    {
        DB::transaction(function () use ($booking) {
            $user = User::whereKey($booking->user_id)->lockForUpdate()->firstOrFail();
            $transactions = $booking->pointTransactions()->lockForUpdate()->get();
            $used = (int) $transactions->where('type', 'redeemed')->sum('amount');

            foreach ($transactions->where('type', 'earned') as $earned) {
                // Yang sudah terlanjur dipakai pesanan lain tidak ditagih
                $points = min($earned->balance, $user->point_balance);

                if ($points > 0) {
                    $earned->update(['balance' => 0]);
                    PointTransaction::create([
                        'user_id' => $user->id, 'booking_id' => $booking->id, 'type' => 'redeemed', 'amount' => $points, 'balance' => 0,
                    ]);
                    $user->decrement('point_balance', $points);
                }
            }

            if ($used > 0) {
                PointTransaction::create([
                    'user_id' => $user->id, 'booking_id' => $booking->id, 'type' => 'earned', 'amount' => $used, 'balance' => $used,
                    'expired_at' => now()->addMonths(6),
                ]);
                $user->increment('point_balance', $used);
            }
        });
    }

    /** Lewat kueri, karena membaca model Promo bisa mengubah is_active. */
    public function returnQuota(Booking $booking): void
    {
        Promo::whereKey($booking->promo_id)->whereNotNull('quota')->toBase()->increment('quota');
    }

    private function redeemPoints(Booking $booking, User $user): void
    {
        // Pembayaran yang datang setelah pesanannya kedaluwarsa: poinnya mungkin sudah dipakai pesanan lain
        $points = min($booking->points_used, max(0, $user->point_balance));

        if ($points < $booking->points_used) {
            Log::warning('Saldo poin tidak cukup saat booking lunas. Potongannya tetap diberikan.', [
                'booking_code' => $booking->booking_code, 'missing_points' => $booking->points_used - $points,
            ]);
        }

        // Poin yang paling cepat kedaluwarsa dipakai lebih dulu, termasuk yang masa berlakunya habis selagi ditahan pesanan ini
        $sources = PointTransaction::where('user_id', $user->id)
            ->where('type', 'earned')
            ->where('balance', '>', 0)
            ->orderBy('expired_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
        $remaining = $points;

        foreach ($sources as $source) {
            $taken = min($source->balance, $remaining);
            $source->decrement('balance', $taken);
            $remaining -= $taken;

            if ($remaining === 0) {
                break;
            }
        }

        PointTransaction::create([
            'user_id' => $user->id,
            'booking_id' => $booking->id,
            'type' => 'redeemed',
            'amount' => $points,
            'balance' => 0,
            'expired_at' => null,
        ]);
        $user->decrement('point_balance', $points);
    }
}
