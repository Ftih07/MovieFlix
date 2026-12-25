<?php

namespace App\Jobs;

use App\Models\AgentRun;
use App\Services\Agent\AgentRunner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Menjalankan agen di antrean, karena satu run bisa memakan waktu sampai 4 menit. */
class RunAgent implements ShouldQueue
{
    use Queueable;

    /** Lebih lama dari AgentRunner::MAX_SECONDS dan lebih pendek dari retry_after antrean. */
    public int $timeout = 270;

    /** Admin yang memutuskan untuk mengulang, supaya token tidak terpakai diam-diam. */
    public int $tries = 1;

    public bool $failOnTimeout = true;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public AgentRun $run) {}

    public function handle(AgentRunner $runner): void
    {
        $runner->run($this->run);
    }

    /** Hanya terpanggil bila worker dihentikan; kegagalan lain sudah dicatat AgentRunner. */
    public function failed(?Throwable $exception): void
    {
        AgentRun::whereKey($this->run->id)
            ->whereIn('status', [AgentRun::QUEUED, AgentRun::RUNNING])
            ->update(['status' => AgentRun::FAILED, 'error_code' => 'worker_timeout', 'finished_at' => now()]);
    }
}
