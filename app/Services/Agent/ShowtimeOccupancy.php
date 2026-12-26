<?php

namespace App\Services\Agent;

use Carbon\CarbonImmutable;

/** Okupansi satu jadwal mendatang dibandingkan dengan riwayat slotnya. Semua persentase dibulatkan 1 desimal. */
final readonly class ShowtimeOccupancy
{
    public function __construct(
        public int $id,
        public string $movie,
        public string $studio,
        public CarbonImmutable $startsAt,
        public int $price,
        public int $capacity,
        public int $sold,
        public float $occupancy,
        /** null bila riwayatnya kurang */
        public ?float $baseline,
        public int $historyCount,
        /** Sudah ada di promo lain atau usulan yang menunggu */
        public bool $alreadyTargeted,
        /** Cukup sepi untuk promo, terlepas dari apakah sudah ditangani */
        public bool $isQuiet,
        public bool $needsPromo,
        /** Kelompok dan diskon hanya terisi bila perlu promo */
        public ?string $group,
        public ?int $discountPercent,
    ) {}

    /** @return array<string, mixed> Angka yang dilihat admin dan diperiksa lagi saat disetujui */
    public function toEvidence(): array
    {
        return [
            'id' => $this->id,
            'movie' => $this->movie,
            'studio' => $this->studio,
            'starts_at' => $this->startsAt->toDateTimeString(),
            'price' => $this->price,
            'capacity' => $this->capacity,
            'sold' => $this->sold,
            'occupancy' => $this->occupancy,
            'baseline' => $this->baseline,
            'history_count' => $this->historyCount,
        ];
    }
}
