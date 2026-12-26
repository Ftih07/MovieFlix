<?php

namespace App\Models;

use App\Models\Concerns\GuardsDeletion;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Showtime extends Model
{
    use GuardsDeletion;

    protected $guarded = ['id'];

    protected $casts = ['canceled_at' => 'datetime'];

    public function movie()
    {
        return $this->belongsTo(Movie::class);
    }
    public function studio()
    {
        return $this->belongsTo(Studio::class);
    }
    public function bookings()
    {
        return $this->hasMany(Booking::class);
    }

    /** Jadwal yang dibatalkan tetap disimpan, karena riwayat pembelinya masih menunjuk ke sana. */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('canceled_at');
    }

    /** Jadwal lain di studio dan hari yang sama yang jamnya bertabrakan. Mulai tepat saat yang lain selesai tidak dihitung. */
    public function scopeOverlapping(Builder $query, int $studioId, string $date, string $start, string $end): void
    {
        $query->active()->where('studio_id', $studioId)
            ->whereDate('show_date', $date)
            ->whereTime('start_time', '<', $end)
            ->whereTime('end_time', '>', $start);
    }

    public function startsAt(): CarbonImmutable
    {
        return CarbonImmutable::parse(substr($this->show_date, 0, 10).' '.$this->start_time);
    }

    public function hasEnded(): bool
    {
        return $this->startsAt()->setTimeFromTimeString($this->end_time)->isPast();
    }

    /** Kalimat untuk pembeli, misalnya "Sabtu, 26 Desember 2026, 19.30 WIB, Studio 1". */
    public function label(): string
    {
        return $this->startsAt()->locale('id')->isoFormat('dddd, D MMMM YYYY, HH.mm').' WIB, '.$this->studio->name;
    }

    public function deletionProblem(): ?string
    {
        return $this->bookings()->exists()
            ? 'Jadwal ini sudah punya pesanan. Pakai "Batalkan jadwal" di daftar jadwal, supaya pembelinya dikabari.'
            : null;
    }
}
