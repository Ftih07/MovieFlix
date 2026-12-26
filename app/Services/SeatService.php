<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Promo;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\Ticket;
use App\Models\User;
use Closure;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Denah kursi dan pemesanannya. Checkout harus lewat reserve() supaya satu kursi hanya terjual sekali. */
class SeatService
{
    /** Untuk studio tanpa template denah. */
    public const SEATS_PER_ROW = 10;

    /** Status booking yang menahan kursi. */
    public const HOLDING_STATUSES = ['paid', 'pending'];

    public const MAX_SEATS = 10;

    /** Kursi yang boleh ditahan satu akun tanpa dibayar, di semua jadwal. */
    private const MAX_UNPAID_SEATS = 20;

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(Showtime $showtime): array
    {
        return [
            'seats' => ['required', 'array', 'max:'.self::MAX_SEATS],
            'seats.*' => ['bail', 'required', 'string', 'distinct:strict', Rule::in($showtime->studio->seatCodes())],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'seats.required' => 'Pilih minimal 1 kursi.',
            'seats.max' => 'Maksimal '.self::MAX_SEATS.' kursi dalam satu transaksi.',
            'seats.array' => 'Pilihan kursi tidak valid. Muat ulang halaman lalu coba lagi.',
            'seats.*.*' => 'Pilihan kursi tidak valid. Muat ulang halaman lalu coba lagi.',
        ];
    }

    /**
     * Kode kursi untuk studio tanpa template denah: A1-A10, B1-B10, dan seterusnya sampai kapasitasnya.
     * Untuk studio yang ada, pakai Studio::seatCodes().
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
     * Kursi yang sudah dipesan untuk jadwal mendatang di studio ini, tetapi tidak ada di denah barunya.
     *
     * @param  array<int, string|null>  $codes  Kode kursi di denah baru
     * @return Collection<int, string>
     */
    public function heldOutside(Studio $studio, array $codes): Collection
    {
        return Ticket::whereNotIn('seat_code', array_filter($codes))
            ->whereHas('booking', fn ($query) => $query
                ->whereIn('status', self::HOLDING_STATUSES)
                ->whereIn('showtime_id', $studio->showtimes()->active()->whereDate('show_date', '>=', today())->select('id'))
            )->distinct()->orderBy('seat_code')->pluck('seat_code');
    }

    /**
     * Isi "seats_left" di setiap jadwal dengan satu kueri.
     *
     * @param  Collection<int, Showtime>  $showtimes  Beserta studio-nya
     */
    public function fillSeatsLeft(Collection $showtimes): void
    {
        $taken = Ticket::join('bookings', 'bookings.id', '=', 'tickets.booking_id')
            ->whereIn('bookings.showtime_id', $showtimes->pluck('id'))
            ->whereIn('bookings.status', self::HOLDING_STATUSES)
            ->groupBy('bookings.showtime_id')
            ->selectRaw('bookings.showtime_id, count(*) as taken')
            ->pluck('taken', 'showtime_id');

        $showtimes->each(fn (Showtime $showtime) => $showtime->setAttribute(
            'seats_left', max(0, $showtime->studio->capacity - (int) $taken->get($showtime->id, 0)),
        ));
    }

    /** @return Collection<int, string> Kursi booking ini yang sudah dimiliki booking lain, atau semuanya bila jadwalnya dibatalkan */
    public function conflicts(Booking $booking): Collection
    {
        if (Showtime::whereKey($booking->showtime_id)->active()->doesntExist()) {
            return $booking->tickets()->pluck('seat_code');
        }

        return Ticket::whereIn('seat_code', $booking->tickets()->select('seat_code'))
            ->whereHas('booking', fn ($query) => $query
                ->whereKeyNot($booking->id)
                ->where('showtime_id', $booking->showtime_id)
                ->whereIn('status', self::HOLDING_STATUSES)
            )->pluck('seat_code')->unique()->values();
    }

    /**
     * Simpan booking beserta tiketnya bila semua kursi masih kosong; selain itu tidak ada yang tersimpan.
     * Jangan memanggil layanan luar di dalam $createBooking, karena jadwalnya sedang terkunci.
     *
     * @param  array<int, string>  $seats  Sudah lolos rules()
     * @param  array<int, int>  $promoIds  Promo berkuota yang mungkin dipakai; dibaca sebelum memanggil metode ini
     * @param  Closure(): Booking  $createBooking
     */
    public function reserve(Showtime $showtime, array $seats, int $userId, array $promoIds, Closure $createBooking): Booking
    {
        return DB::transaction(function () use ($showtime, $seats, $userId, $promoIds, $createBooking) {
            // Pembeli lain untuk jadwal ini menunggu di sini. Harus menjadi kueri pertama: di MySQL,
            // SELECT biasa sebelum kunci didapat membuat kursi yang baru terjual tidak terlihat.
            $locked = Showtime::whereKey($showtime->id)->lockForUpdate()->firstOrFail();
            // Poin, kuota promo, dan batas kursi berlaku di semua jadwal, jadi butuh kunci sendiri.
            // Urutannya selalu akun lalu promo, dan keduanya juga sebelum SELECT biasa.
            User::whereKey($userId)->lockForUpdate()->firstOrFail();
            if ($promoIds !== []) {
                Promo::whereKey($promoIds)->orderBy('id')->lockForUpdate()->toBase()->get(['id']);
            }

            if ($locked->canceled_at !== null) {
                throw new HttpResponseException(response()->json(['message' => 'Jadwal ini sudah dibatalkan. Silakan pilih jadwal lain.'], 422));
            }

            $taken = $this->taken($showtime)->intersect($seats);

            if ($taken->isNotEmpty()) {
                throw new HttpResponseException(response()->json([
                    'message' => 'Kursi '.$taken->unique()->join(', ').' sudah dipesan. Silakan pilih kursi lain.',
                ], 409));
            }

            $unpaid = Ticket::whereHas('booking', fn ($query) => $query->where('user_id', $userId)->where('status', 'pending'))->count();

            if ($unpaid + count($seats) > self::MAX_UNPAID_SEATS) {
                throw new HttpResponseException(response()->json([
                    'message' => "Masih ada {$unpaid} kursi yang belum Anda bayar. Selesaikan pembayarannya di halaman Riwayat, atau coba lagi dalam 20 menit.",
                ], 422));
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
