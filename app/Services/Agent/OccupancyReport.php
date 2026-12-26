<?php

namespace App\Services\Agent;

use Illuminate\Support\Collection;

/** Hasil OccupancyService untuk satu periode. */
final readonly class OccupancyReport
{
    /** @param Collection<int, ShowtimeOccupancy> $showtimes Semua jadwal yang belum mulai, urut waktu */
    public function __construct(public Collection $showtimes) {}

    /** @param array<int, int> $ids */
    public function only(array $ids): self
    {
        return new self($this->showtimes->whereIn('id', $ids)->values());
    }

    public function matching(ShowtimeFilter $filter): self
    {
        return new self($this->showtimes->filter($filter->matches(...))->values());
    }

    /** @return Collection<int, ShowtimeOccupancy> */
    public function needsPromo(): Collection
    {
        return $this->showtimes->filter(fn (ShowtimeOccupancy $show) => $show->needsPromo)->values();
    }

    /** @return Collection<string, Collection<int, ShowtimeOccupancy>> Kelompok yang kosong tidak ada */
    public function groups(): Collection
    {
        return $this->needsPromo()->groupBy('group')->sortKeys();
    }

    /** @return Collection<int, ShowtimeOccupancy> Jadwal sepi yang tidak diusulkan karena sudah punya promo atau usulan */
    public function alreadyTargeted(): Collection
    {
        return $this->showtimes->filter(fn (ShowtimeOccupancy $show) => $show->isQuiet && $show->alreadyTargeted)->values();
    }

    /** @return Collection<int, ShowtimeOccupancy> Riwayat slotnya belum cukup untuk dinilai */
    public function insufficient(): Collection
    {
        return $this->showtimes->filter(fn (ShowtimeOccupancy $show) => $show->baseline === null)->values();
    }
}
