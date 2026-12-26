<?php

namespace App\Services\Agent;

use App\Models\AgentProposal;
use Illuminate\Support\Collection;

/**
 * Penjualan jadwal target satu promo dari agen. Jadwal yang belum tayang masih bisa terjual,
 * jadi hanya jadwal yang sudah mulai yang dibandingkan dengan rata-rata 28 harinya.
 */
final readonly class PromoResult
{
    /**
     * @param  Collection<int, array{id: int, movie: string, studio: string, starts_at: string, capacity: int, sold: int, occupancy: float, baseline: float, played: bool}>  $shows
     * @param  int  $unusable  Jadwal target yang sudah dihapus atau dipindah, jadi rata-ratanya tidak berlaku lagi
     * @param  int  $soldSinceApproval  Tiket lunas yang dibeli setelah promonya disetujui, dengan atau tanpa promo
     * @param  int  $promoOrders  Transaksi lunas yang memakai promo ini
     * @param  int  $promoTickets  Tiket di transaksi itu
     * @param  int  $discountGiven  Rupiah
     */
    public function __construct(
        public AgentProposal $proposal,
        public Collection $shows,
        public int $unusable,
        public int $soldSinceApproval,
        public int $promoOrders,
        public int $promoTickets,
        public int $discountGiven,
    ) {}

    /** Tiket lunas di semua jadwal target, termasuk yang dibeli sebelum promonya ada. */
    public function sold(): int
    {
        return $this->shows->sum('sold');
    }

    /** @return Collection<int, array<string, mixed>> */
    public function played(): Collection
    {
        return $this->shows->where('played', true)->values();
    }

    /** Persentase kursi terjual di jadwal yang sudah tayang; null bila belum ada. */
    public function occupancy(): ?float
    {
        return $this->perSeat(fn (array $show) => $show['sold'] * 100);
    }

    /** Rata-rata 28 hari dari jadwal yang sama, berbobot jumlah kursi supaya sebanding dengan occupancy(). */
    public function baseline(): ?float
    {
        return $this->perSeat(fn (array $show) => $show['baseline'] * $show['capacity']);
    }

    /** Selisih dalam poin persentase; negatif berarti lebih sepi dari biasanya. */
    public function difference(): ?float
    {
        return $this->occupancy() === null ? null : round($this->occupancy() - $this->baseline(), 1);
    }

    private function perSeat(callable $value): ?float
    {
        $seats = $this->played()->sum('capacity');

        return $seats > 0 ? round($this->played()->sum($value) / $seats, 1) : null;
    }
}
