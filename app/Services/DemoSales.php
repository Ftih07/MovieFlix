<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingProduct;
use App\Models\Movie;
use App\Models\Product;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\Ticket;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Jadwal dan penjualan FIKTIF untuk data demo. Dipakai DemoSeeder dan movieflix:demo-daily.
 *
 * Target kursi setiap jadwal selalu sama bila dihitung ulang dan hanya naik mendekati hari tayang,
 * jadi refresh() aman dijalankan berkali-kali dan bisa mengejar hari yang terlewat.
 * Tidak ada yang dihapus, dan booking di luar pelanggan sintetis tidak diubah.
 */
class DemoSales
{
    /** Agen AI membandingkan jadwal dengan riwayat 28 hari dan menerima periode sampai 14 hari ke depan. */
    public const DAYS_BACK = 28;

    public const DAYS_AHEAD = 14;

    public const CUSTOMER_COUNT = 12;

    /** Jam mulai dan okupansi dasar per studio. Jam siang sengaja sepi supaya ada "jadwal sepi". */
    private const SLOTS = [
        'Studio 1' => ['12:00' => 0.10, '14:45' => 0.22, '17:30' => 0.45, '20:15' => 0.65],
        'Studio 2' => ['12:00' => 0.08, '14:45' => 0.20, '17:30' => 0.40, '20:15' => 0.60],
        'Studio 3 Premiere' => ['13:00' => 0.15, '16:00' => 0.30, '19:30' => 0.62],
    ];

    /** Film demo yang sedang tayang (slug) dan pengali okupansinya. */
    private const POPULARITY = [
        'senja-di-pelabuhan-lama' => 1.15,
        'kurir-terakhir' => 1.0,
        'lantai-tujuh-belas' => 0.9,
        'robo-dan-rara' => 0.85,
        'galaksi-ketujuh' => 0.75,
        'tawa-di-kampung-durian' => 1.05,
    ];

    private const MINUTES_PER_DAY = 24 * 60;

    /** @var Collection<int, int> */
    private Collection $customerIds;

    /** @var Collection<int, Product> */
    private Collection $products;

    public function __construct(private SeatService $seats) {}

    public static function customerEmail(int $number): string
    {
        return sprintf('pelanggan%02d@movieflix.test', $number);
    }

    /** Pelanggan sintetis hanya dibuat DemoSeeder, jadi basis data sungguhan tidak lolos. */
    public function isDemoDatabase(): bool
    {
        return $this->customerIds()->isNotEmpty() && $this->movies()->isNotEmpty() && $this->studios()->isNotEmpty();
    }

    /**
     * Lengkapi jadwal 28 hari ke belakang sampai 14 hari ke depan, lalu jual kursi sampai targetnya.
     *
     * @param  int|null  $spreadMinutes  Seberapa jauh ke belakang waktu belinya disebar; kosong berarti sejak penjualan terakhir
     * @return array{showtimes: int, seats: int}
     */
    public function refresh(?int $spreadMinutes = null): array
    {
        $this->loadDemoData();
        $spreadMinutes ??= $this->minutesSinceLastSale();

        $created = $this->fillSchedule();
        $showtimes = $this->showtimes();
        $sold = $this->syntheticSeats($showtimes->pluck('id'))->countBy();

        $seats = $showtimes
            ->filter(fn (Showtime $show) => $this->targetSeats($show) > $sold->get($show->id, 0))
            ->sum(fn (Showtime $show) => $this->sellUpToTarget($show, $spreadMinutes));

        $this->closeStarted($showtimes);

        return ['showtimes' => $created, 'seats' => $seats];
    }

    /**
     * Simpan satu booking demo beserta tiket dan snack-nya.
     *
     * @param  array<int, string>  $seats
     * @param  array<int, array{0: Product, 1: int}>  $snacks  Produk dan jumlahnya
     */
    public function book(int $userId, Showtime $showtime, array $seats, array $snacks, CarbonImmutable $at, string $status): Booking
    {
        $total = $showtime->price * count($seats) + array_sum(array_map(fn (array $snack) => $snack[0]->price * $snack[1], $snacks));
        $done = $status === 'paid' && $this->hasStarted($showtime);

        $booking = Booking::create([
            'user_id' => $userId,
            'showtime_id' => $showtime->id,
            'booking_code' => 'MVX-'.$at->format('Ymd').'-'.Str::upper(Str::random(5)),
            'subtotal_amount' => $total,
            'discount_amount' => 0,
            'points_used' => 0,
            'points_discount_amount' => 0,
            'points_earned' => $status === 'paid' ? intdiv($total, 50000) : 0,
            'total_amount' => $total,
            'status' => 'pending',
            'created_at' => $at,
            'updated_at' => $at,
        ]);
        // insert() sekaligus, karena kedua model ini tidak punya event dan barisnya ribuan
        Ticket::insert(array_map(fn (string $seat) => [
            'booking_id' => $booking->id,
            'seat_code' => $seat,
            'ticket_code' => 'TKT-'.Str::upper(Str::random(8)),
            'status' => $done ? 'used' : 'valid',
            'created_at' => $at,
            'updated_at' => $at,
        ], $seats));
        BookingProduct::insert(array_map(fn (array $snack) => [
            'booking_id' => $booking->id,
            'product_id' => $snack[0]->id,
            'quantity' => $snack[1],
            'price' => $snack[0]->price,
            'status' => $done ? 'claimed' : 'unclaimed',
            'created_at' => $at,
            'updated_at' => $at,
        ], $snacks));

        // Ubah status lewat model agar event "paid" (poin) berjalan seperti pembayaran asli.
        $booking->status = $status;
        $booking->payment_type = $status === 'paid' ? ['qris', 'gopay', 'bank_transfer'][mt_rand(0, 2)] : null;
        $booking->updated_at = $at->addMinutes(3);
        $booking->save();

        return $booking;
    }

    /** Hanya mengisi studio yang belum punya jadwal sama sekali di hari itu, supaya perubahan admin tidak ditimpa. */
    private function fillSchedule(): int
    {
        $movies = $this->movies();
        $studios = $this->studios();
        $filled = Showtime::whereIn('studio_id', $studios->pluck('id'))
            ->get(['studio_id', 'show_date'])
            ->map(fn (Showtime $show) => $show->studio_id.' '.substr($show->show_date, 0, 10))
            ->flip();
        $created = 0;

        for ($day = -self::DAYS_BACK; $day <= self::DAYS_AHEAD; $day++) {
            $date = CarbonImmutable::today()->addDays($day);

            foreach ($studios as $studio) {
                if (! $filled->has($studio->id.' '.$date->toDateString())) {
                    $created += $this->fillStudioDay($studio, $date, $movies);
                }
            }
        }

        return $created;
    }

    /** @param  Collection<int, Movie>  $movies */
    private function fillStudioDay(Studio $studio, CarbonImmutable $date, Collection $movies): int
    {
        $starts = array_keys(self::SLOTS[$studio->name]);
        $studioIndex = array_search($studio->name, array_keys(self::SLOTS), true);
        // Nomor hari tetap, supaya giliran filmnya berlanjut dari hari ke hari
        $dayNumber = intdiv(CarbonImmutable::parse($date->toDateString(), 'UTC')->getTimestamp(), 86400);
        $weekend = $this->isWeekend($date);

        $rows = array_map(function (string $start, int $slot) use ($studio, $date, $movies, $starts, $studioIndex, $dayNumber, $weekend) {
            $movie = $movies[($dayNumber + $studioIndex * 2 + $slot) % $movies->count()];
            $startAt = $date->setTimeFromTimeString($start);

            return [
                'movie_id' => $movie->id,
                'studio_id' => $studio->id,
                'show_date' => $date->toDateString(),
                'start_time' => $startAt->format('H:i:s'),
                'end_time' => $startAt->addMinutes($movie->duration)->format('H:i:s'),
                'price' => ($studio->name === 'Studio 3 Premiere' ? 65000 : 40000)
                    + ($weekend ? 10000 : 0)
                    + ($slot === count($starts) - 1 ? 5000 : 0)
                    - ($slot === 0 && ! $weekend ? 5000 : 0),
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }, $starts, array_keys($starts));

        Showtime::insert($rows);

        return count($rows);
    }

    private function sellUpToTarget(Showtime $showtime, int $spreadMinutes): int
    {
        return DB::transaction(function () use ($showtime, $spreadMinutes) {
            // Kunci yang sama dengan SeatService::reserve(), jadi harus menjadi kueri pertama
            Showtime::whereKey($showtime->id)->lockForUpdate()->firstOrFail();

            $free = collect(SeatService::codes($showtime->studio->capacity))
                ->diff($this->seats->taken($showtime))->shuffle()->all();
            $missing = min(count($free), $this->targetSeats($showtime) - $this->syntheticSeats([$showtime->id])->count());
            $sold = 0;

            while ($sold < $missing) {
                $dice = mt_rand(1, 100);
                $quantity = min($missing - $sold, $dice <= 25 ? 1 : ($dice <= 70 ? 2 : ($dice <= 85 ? 3 : 4)));
                $snacks = $this->products->isNotEmpty() && mt_rand(1, 100) <= 40
                    ? [[$this->products->random(), mt_rand(1, 2)]]
                    : [];

                $this->book(
                    $this->customerIds->random(),
                    $showtime,
                    array_splice($free, 0, $quantity),
                    $snacks,
                    $this->purchaseTime($showtime, $spreadMinutes),
                    mt_rand(1, 100) <= 6 ? 'failed' : 'paid',
                );
                $sold += $quantity;
            }

            return $sold;
        }, attempts: 3);
    }

    /** Paling lambat 30 menit sebelum film mulai, dan tidak pernah di masa depan. */
    private function purchaseTime(Showtime $showtime, int $spreadMinutes): CarbonImmutable
    {
        $at = $this->startsAt($showtime)->subMinutes(mt_rand(30, min($spreadMinutes, 3 * self::MINUTES_PER_DAY)));

        return $at->isFuture() ? CarbonImmutable::now()->subMinutes(mt_rand(5, $spreadMinutes)) : $at;
    }

    /** Kursi yang seharusnya sudah terjual ke pelanggan sintetis saat ini. */
    private function targetSeats(Showtime $showtime): int
    {
        $start = $this->startsAt($showtime);
        $slot = $start->format('H:i');
        $base = self::SLOTS[$showtime->studio->name][$slot];
        // Variasi -8% sampai +8% yang tetap untuk jadwal yang sama
        $variation = (crc32($start->toDateString().$showtime->studio->name.$slot) % 17 - 8) / 100;

        $occupancy = $base * (self::POPULARITY[$showtime->movie->slug] ?? 1.0) * ($this->isWeekend($start) ? 1.35 : 1.0) + $variation;

        if (! $this->hasStarted($showtime)) {
            // Jadwal mendatang baru sebagian terjual; makin dekat makin penuh
            $daysAhead = (int) CarbonImmutable::today()->diffInDays($start->startOfDay());
            $occupancy *= max(0.2, 0.85 - 0.12 * $daysAhead);
        }

        return (int) round(min(0.95, max(0.0, $occupancy)) * $showtime->studio->capacity);
    }

    /** Tiket pelanggan sintetis dianggap terpakai begitu filmnya mulai. */
    private function closeStarted(Collection $showtimes): void
    {
        $bookings = Booking::paid()
            ->whereIn('user_id', $this->customerIds)
            ->whereIn('showtime_id', $showtimes->filter($this->hasStarted(...))->pluck('id'))
            ->select('id');

        Ticket::whereIn('booking_id', $bookings)->where('status', 'valid')->update(['status' => 'used']);
        BookingProduct::whereIn('booking_id', $bookings)->where('status', 'unclaimed')->update(['status' => 'claimed']);
    }

    /** @return Collection<int, Showtime> Jadwal di jam tayang demo; jadwal lain buatan admin tidak diberi penjualan */
    private function showtimes(): Collection
    {
        return Showtime::active()->with(['movie', 'studio'])
            ->whereIn('studio_id', $this->studios()->pluck('id'))
            ->whereDate('show_date', '>=', CarbonImmutable::today()->subDays(self::DAYS_BACK)->toDateString())
            ->whereDate('show_date', '<=', CarbonImmutable::today()->addDays(self::DAYS_AHEAD)->toDateString())
            ->orderBy('show_date')->orderBy('start_time')->orderBy('id')
            ->get()
            ->filter(fn (Showtime $show) => isset(self::SLOTS[$show->studio->name][$this->startsAt($show)->format('H:i')]))
            ->toBase();
    }

    /**
     * Termasuk booking gagal, supaya kursinya tidak dijual ulang setiap kali dijalankan.
     *
     * @param  iterable<int, int>  $showtimeIds
     * @return Collection<int, int> Satu ID jadwal per kursi
     */
    private function syntheticSeats(iterable $showtimeIds): Collection
    {
        return Ticket::join('bookings', 'bookings.id', '=', 'tickets.booking_id')
            ->whereIn('bookings.user_id', $this->customerIds)
            ->whereIn('bookings.showtime_id', $showtimeIds)
            ->toBase()
            ->pluck('bookings.showtime_id');
    }

    private function minutesSinceLastSale(): int
    {
        $last = Booking::whereIn('user_id', $this->customerIds)->max('created_at');
        $minutes = $last ? (int) CarbonImmutable::parse($last)->diffInMinutes(now()) : 0;

        return min(7 * self::MINUTES_PER_DAY, max(self::MINUTES_PER_DAY, $minutes));
    }

    private function loadDemoData(): void
    {
        $this->customerIds = $this->customerIds();
        $this->products = Product::orderBy('id')->get()->toBase();
    }

    /** @return Collection<int, int> */
    private function customerIds(): Collection
    {
        return User::whereIn('email', array_map(self::customerEmail(...), range(1, self::CUSTOMER_COUNT)))
            ->orderBy('id')->pluck('id');
    }

    /** @return Collection<int, Movie> */
    private function movies(): Collection
    {
        return Movie::whereIn('slug', array_keys(self::POPULARITY))->orderBy('id')->get()->toBase();
    }

    /** @return Collection<int, Studio> */
    private function studios(): Collection
    {
        return Studio::whereIn('name', array_keys(self::SLOTS))->orderBy('id')->get()->toBase();
    }

    private function startsAt(Showtime $showtime): CarbonImmutable
    {
        return CarbonImmutable::parse(substr($showtime->show_date, 0, 10).' '.$showtime->start_time);
    }

    private function hasStarted(Showtime $showtime): bool
    {
        return $this->startsAt($showtime)->lte(now());
    }

    private function isWeekend(CarbonImmutable $date): bool
    {
        return $date->dayOfWeekIso >= 5;
    }
}
