<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Showtime;
use App\Models\Ticket;
use Closure;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Denah kursi dan pemesanannya. Checkout harus lewat reserve() supaya satu kursi hanya terjual sekali. */
class SeatService
{
    /** Sama dengan denah di SeatSelection.tsx. */
    private const SEATS_PER_ROW = 10;

    /** Status booking yang menahan kursi. */
    private const HOLDING_STATUSES = ['paid', 'pending'];

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(Showtime $showtime): array
    {
        return [
            'seats' => ['required', 'array'],
            'seats.*' => ['bail', 'required', 'string', 'distinct:strict', Rule::in(self::codes($showtime->studio->capacity))],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'seats.required' => 'Pilih minimal 1 kursi.',
            'seats.array' => 'Pilihan kursi tidak valid. Muat ulang halaman lalu coba lagi.',
            'seats.*.*' => 'Pilihan kursi tidak valid. Muat ulang halaman lalu coba lagi.',
        ];
    }

    /**
     * Kode semua kursi di denah: A1-A10, B1-B10, dan seterusnya sampai kapasitas studio.
     *
     * @return array<int, string>
     */
    public static function codes(int $capacity): array
    {
        $codes = [];

        for ($i = 0; $i < $capacity; $i++) {
            $codes[] = chr(65 + intdiv($i, self::SEATS_PER_ROW)).($i % self::SEATS_PER_ROW + 1);
        }

        return $codes;
    }

    /**
     * @return Collection<int, string>
     */
    public function taken(Showtime $showtime): Collection
    {
        return Ticket::whereHas('booking', fn ($query) => $query
            ->where('showtime_id', $showtime->id)
            ->whereIn('status', self::HOLDING_STATUSES)
        )->pluck('seat_code');
    }

    /**
     * Simpan booking beserta tiketnya bila semua kursi masih kosong; selain itu tidak ada yang tersimpan.
     * Jangan memanggil layanan luar di dalam $createBooking, karena jadwalnya sedang terkunci.
     *
     * @param  array<int, string>  $seats  Sudah lolos rules()
     * @param  Closure(): Booking  $createBooking
     */
    public function reserve(Showtime $showtime, array $seats, Closure $createBooking): Booking
    {
        return DB::transaction(function () use ($showtime, $seats, $createBooking) {
            // Pembeli lain untuk jadwal ini menunggu di sini. Harus menjadi kueri pertama: di MySQL,
            // SELECT biasa sebelum kunci didapat membuat kursi yang baru terjual tidak terlihat.
            Showtime::whereKey($showtime->id)->lockForUpdate()->firstOrFail();

            $taken = $this->taken($showtime)->intersect($seats);

            if ($taken->isNotEmpty()) {
                throw new HttpResponseException(response()->json([
                    'message' => 'Kursi '.$taken->unique()->join(', ').' sudah dipesan. Silakan pilih kursi lain.',
                ], 409));
            }

            $booking = $createBooking();

            foreach ($seats as $seat) {
                $booking->tickets()->create([
                    'seat_code' => $seat,
                    'ticket_code' => 'TKT-'.Str::upper(Str::random(8)),
                ]);
            }

            return $booking;
        }, attempts: 3);
    }
}
