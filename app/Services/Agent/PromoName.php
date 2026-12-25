<?php

namespace App\Services\Agent;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Nama promo dibaca penonton, jadi tidak boleh menyebut film atau hari yang tidak mencakup semua jadwalnya. */
final class PromoName
{
    private const DAYS = [1 => 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];

    /**
     * @param  Collection<int, array{movie: string, starts_at: string}>  $targets
     * @param  array<int, string>  $otherMovies  Judul lain yang mungkin disebut
     * @return string|null Penjelasan masalahnya; null bila namanya cocok
     */
    public static function problem(string $name, Collection $targets, array $otherMovies = []): ?string
    {
        $movies = $targets->pluck('movie')->unique();
        $movie = $movies->concat($otherMovies)->unique()->first(
            fn (string $title) => self::mentions($name, preg_quote($title, '/')) && $movies->all() !== [$title],
        );

        if ($movie !== null) {
            return "Namanya menyebut film \"{$movie}\", padahal promonya berlaku untuk: {$movies->join(', ')}.";
        }

        $days = $targets->map(fn (array $target) => CarbonImmutable::parse($target['starts_at'])->dayOfWeekIso)->unique()->sort()->values();
        // "Minggu depan" dan "minggu ini" berarti pekan, bukan hari
        $mentioned = collect(self::DAYS)->filter(fn (string $day) => self::mentions($name, $day.($day === 'Minggu' ? '(?!\s+(?:depan|ini))' : '')))->keys();

        if ($mentioned->isNotEmpty() && $mentioned->all() !== $days->all()) {
            return "Namanya menyebut hari {$mentioned->map(fn (int $day) => self::DAYS[$day])->join(', ')}, padahal promonya berlaku hari: {$days->map(fn (int $day) => self::DAYS[$day])->join(', ')}.";
        }

        return null;
    }

    private static function mentions(string $name, string $pattern): bool
    {
        return preg_match("/(?<![\p{L}\p{N}]){$pattern}(?![\p{L}\p{N}])/iu", $name) === 1;
    }
}
