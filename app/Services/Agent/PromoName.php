<?php

namespace App\Services\Agent;

use App\Models\Movie;
use App\Models\Product;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Nama promo dibaca penonton, jadi tidak boleh menyebut film, hari, jam, atau produk yang tidak sesuai dengan promonya. */
final class PromoName
{
    private const DAYS = [1 => 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];

    /** Jam mulai yang masih wajar disebut demikian. */
    private const TIMES = ['pagi' => ['00:00', '10:59'], 'siang' => ['10:00', '14:59'], 'sore' => ['14:30', '18:29'], 'malam' => ['18:00', '23:59']];

    /** Tidak bisa dibuktikan dari data promonya. */
    private const UNPROVABLE = ['gratis', 'terbaru', 'terlaris', 'termurah', 'perdana', 'favorit', 'populer'];

    /** Awal nama produk yang terlalu umum untuk dianggap menyebut produknya. */
    private const COMMON_WORDS = ['nonton', 'hemat', 'promo', 'paket', 'combo', 'diskon'];

    /**
     * Pemeriksaan lengkap untuk nama baru, termasuk angka diskonnya serta film dan produk di basis data.
     *
     * @param  Collection<int, array{movie: string, starts_at: string}>  $targets
     */
    public static function mismatch(string $name, int $discount, Collection $targets): ?string
    {
        if (Collection::make(TextGuard::percents($name))->contains(fn (float $percent) => $percent !== (float) $discount)) {
            return "Nama promo menyebut diskon yang salah. Diskonnya {$discount}%.";
        }

        return self::problem($name, $targets, Movie::orderBy('id')->pluck('title')->all(), Product::orderBy('id')->pluck('name')->all());
    }

    /**
     * @param  Collection<int, array{movie: string, starts_at: string}>  $targets
     * @param  array<int, string>  $otherMovies  Judul lain yang mungkin disebut
     * @param  array<int, string>  $products  Promo tidak pernah khusus untuk satu produk
     * @return string|null Penjelasan masalahnya; null bila namanya cocok
     */
    public static function problem(string $name, Collection $targets, array $otherMovies = [], array $products = []): ?string
    {
        $movies = $targets->pluck('movie')->unique();
        $movie = $movies->concat($otherMovies)->unique()->first(
            fn (string $title) => self::mentions($name, preg_quote($title, '/')) && $movies->all() !== [$title],
        );

        if ($movie !== null) {
            return "Namanya menyebut film \"{$movie}\", padahal promonya berlaku untuk: {$movies->join(', ')}.";
        }

        foreach ($products as $product) {
            $first = strtok($product, ' ');

            if (self::mentions($name, preg_quote($product, '/')) || (! in_array(mb_strtolower($first), self::COMMON_WORDS, true) && self::mentions($name, preg_quote($first, '/')))) {
                return "Namanya menyebut produk \"{$product}\", padahal promonya bukan khusus untuk produk itu.";
            }
        }

        foreach (self::UNPROVABLE as $word) {
            if (self::mentions($name, $word)) {
                return "Namanya memakai kata \"{$word}\", padahal promonya hanya potongan harga.";
            }
        }

        $times = $targets->map(fn (array $target) => CarbonImmutable::parse($target['starts_at'])->format('H:i'))->unique()->sort()->values();

        $words = collect(self::TIMES)->filter(fn (array $range, string $word) => self::mentions($name, $word));
        $fits = fn (string $time, array $range) => $time >= $range[0] && $time <= $range[1];

        // Setiap jadwal harus tercakup, dan setiap kata harus punya jadwalnya
        if ($words->isNotEmpty() && ! ($times->every(fn (string $time) => $words->contains(fn (array $range) => $fits($time, $range)))
            && $words->every(fn (array $range) => $times->contains(fn (string $time) => $fits($time, $range))))) {
            return "Namanya menyebut \"{$words->keys()->join(', ', ' dan ')}\", padahal jadwalnya jam: {$times->join(', ')}.";
        }

        $days = $targets->map(fn (array $target) => CarbonImmutable::parse($target['starts_at'])->dayOfWeekIso)->unique()->sort()->values();
        foreach (['akhir pekan|weekend' => $days->first() >= 5, 'hari kerja|weekday' => $days->last() <= 4] as $words => $matches) {
            if (! $matches && self::mentions($name, "(?:{$words})")) {
                return "Namanya menyebut akhir pekan atau hari kerja, padahal promonya berlaku hari: {$days->map(fn (int $day) => self::DAYS[$day])->join(', ')}.";
            }
        }

        $mentioned = collect(self::DAYS)->filter(fn (string $day) => self::mentions($name, $day.($day === 'Minggu' ? '(?!\s+(?:depan|ini))' : '')))->keys();

        // "Minggu depan" dan "minggu ini" berarti pekan, bukan hari
        if ($mentioned->isNotEmpty() && $mentioned->all() !== $days->all()) {
            return "Namanya menyebut hari {$mentioned->map(fn (int $day) => self::DAYS[$day])->join(', ')}, padahal promonya berlaku hari: {$days->map(fn (int $day) => self::DAYS[$day])->join(', ')}.";
        }

        return null;
    }

    /** @param Collection<int, string> $times Jam mulai, misalnya "14:45" */
    public static function timeOfDay(Collection $times): string
    {
        return $times->sort()->map(fn (string $time) => match (true) {
            $time < '11:00' => 'pagi',
            $time < '15:00' => 'siang',
            $time < '18:00' => 'sore',
            default => 'malam',
        })->unique()->join(', ', ' dan ');
    }

    private static function mentions(string $name, string $pattern): bool
    {
        return preg_match("/(?<![\p{L}\p{N}]){$pattern}(?![\p{L}\p{N}])/iu", $name) === 1;
    }
}
