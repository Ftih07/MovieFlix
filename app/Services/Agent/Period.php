<?php

namespace App\Services\Agent;

use Carbon\CarbonImmutable;

/** Periode run: dua tanggal pasti, keduanya ikut dihitung. */
final readonly class Period
{
    public function __construct(public CarbonImmutable $from, public CarbonImmutable $to) {}
}
