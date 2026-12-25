<?php

namespace App\Services\Agent;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/** Mengubah pilihan periode di formulir menjadi tanggal pasti, supaya LLM tidak perlu menghitungnya. */
class PeriodResolver
{
    public const NEXT_WEEK = 'next_week';

    public const NEXT_7_DAYS = 'next_7_days';

    public const CUSTOM = 'custom';

    private const MAX_CUSTOM_DAYS = 14;

    /**
     * @param  string|null  $from  Y-m-d, hanya untuk rentang khusus
     * @param  string|null  $to  Y-m-d, hanya untuk rentang khusus
     *
     * @throws InvalidArgumentException dengan pesan yang bisa ditampilkan ke admin
     */
    public function resolve(string $choice, ?string $from = null, ?string $to = null): Period
    {
        $today = CarbonImmutable::today();

        return match ($choice) {
            // Senin sampai Minggu
            self::NEXT_WEEK => new Period($today->startOfWeek(CarbonImmutable::MONDAY)->addWeek(), $today->startOfWeek(CarbonImmutable::MONDAY)->addDays(13)),
            self::NEXT_7_DAYS => new Period($today->addDay(), $today->addDays(7)),
            self::CUSTOM => $this->custom($today, $this->date($from), $this->date($to)),
            default => throw new InvalidArgumentException('Pilihan periode tidak dikenal.'),
        };
    }

    private function custom(CarbonImmutable $today, CarbonImmutable $from, CarbonImmutable $to): Period
    {
        if ($from->lt($today)) {
            throw new InvalidArgumentException('Tanggal awal tidak boleh sebelum hari ini.');
        }

        if ($to->lt($from)) {
            throw new InvalidArgumentException('Tanggal akhir tidak boleh sebelum tanggal awal.');
        }

        if ($to->gte($from->addDays(self::MAX_CUSTOM_DAYS))) {
            throw new InvalidArgumentException('Rentang tanggal maksimal '.self::MAX_CUSTOM_DAYS.' hari.');
        }

        return new Period($from, $to);
    }

    private function date(?string $value): CarbonImmutable
    {
        if ($value === null || ! CarbonImmutable::hasFormat($value, 'Y-m-d')) {
            throw new InvalidArgumentException('Isi tanggal awal dan akhir dengan benar.');
        }

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);

        // 30 Februari bergeser ke Maret tanpa kesalahan
        if ($date->toDateString() !== $value) {
            throw new InvalidArgumentException('Isi tanggal awal dan akhir dengan benar.');
        }

        return $date;
    }
}
