<?php

namespace App\Services\Agent;

use App\Models\AgentRun;
use Carbon\CarbonImmutable;

/** Keadaan satu run yang dipakai bersama oleh semua tool-nya. */
class AgentContext
{
    private ?OccupancyReport $report = null;

    /** @var array<string, true> */
    private array $completedTools = [];

    public function __construct(public readonly AgentRun $run, private readonly OccupancyService $occupancy) {}

    /** Dihitung sekali per run, supaya angka yang dibaca LLM sama dengan angka di usulannya. */
    public function report(): OccupancyReport
    {
        return $this->report ??= $this->occupancy->report(
            new Period(CarbonImmutable::parse($this->run->date_from), CarbonImmutable::parse($this->run->date_to)),
            $this->run->max_discount_percent,
        );
    }

    public function markCompleted(string $tool): void
    {
        $this->completedTools[$tool] = true;
    }

    /** Apakah tool ini sudah pernah berhasil di run ini. */
    public function hasCompleted(string $tool): bool
    {
        return isset($this->completedTools[$tool]);
    }
}
