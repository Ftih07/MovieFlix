<?php

namespace App\Models;

use App\Models\Concerns\GuardsDeletion;
use App\Services\SeatService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Studio extends Model
{
    use GuardsDeletion;

    protected $guarded = ['id'];

    // Pembeli menerima denahnya lewat seatRows()
    protected $hidden = ['seatLayout'];

    /** @return array<string, string> Semua tipe yang sedang dipakai, untuk saringan di panel */
    public static function types(): array
    {
        return self::distinct()->orderBy('type')->pluck('type', 'type')->all();
    }

    public function showtimes()
    {
        return $this->hasMany(Showtime::class);
    }

    public function seatLayout(): BelongsTo
    {
        return $this->belongsTo(SeatLayout::class);
    }

    /** @return array<int, array<int, string|null>> Kode kursi per baris, dari yang paling dekat layar; null berarti lorong */
    public function seatRows(): array
    {
        return $this->seatLayout?->rows()
            ?? array_chunk(SeatService::codes($this->capacity), SeatService::SEATS_PER_ROW);
    }

    /** @return array<int, string> */
    public function seatCodes(): array
    {
        return array_values(array_filter(array_merge(...$this->seatRows())));
    }

    public function deletionProblem(): ?string
    {
        return $this->showtimes()->whereHas('bookings')->exists()
            ? 'Studio ini sudah punya pesanan, jadi tidak bisa dihapus.'
            : null;
    }

    protected static function booted(): void
    {
        // Agen, dasbor, dan sisa kursi memakai kolom capacity, jadi isinya harus selalu sama dengan denahnya
        static::saving(function (Studio $studio): void {
            if ($studio->seat_layout_id !== null) {
                $studio->unsetRelation('seatLayout');
                $studio->capacity = count($studio->seatCodes());
            }
        });
    }
}
