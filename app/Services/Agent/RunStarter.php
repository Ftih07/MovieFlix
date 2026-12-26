<?php

namespace App\Services\Agent;

use App\Jobs\RunAgent;
use App\Models\AgentRun;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Menerima instruksi baru: satu run aktif per admin, dan jumlah yang terbatas per 10 menit. */
class RunStarter
{
    private const WINDOW_MINUTES = 10;

    /**
     * @param  array<string, mixed>  $values  Kolom AgentRun
     *
     * @throws RunRefused
     */
    public function start(User $admin, array $values): AgentRun
    {
        $run = DB::transaction(function () use ($admin, $values) {
            // Harus menjadi kueri pertama, supaya dua tab yang menekan bersamaan diperiksa bergantian
            User::whereKey($admin->id)->lockForUpdate()->first();

            $latest = AgentRun::where('user_id', $admin->id)->latest('id')->first();
            $latest?->failIfStuck();

            if ($latest?->isActive()) {
                throw new RunRefused('Asisten masih bekerja', 'Tunggu sampai instruksi sebelumnya selesai.');
            }

            $this->refuseTooMany($admin);

            return AgentRun::create(['user_id' => $admin->id] + $values);
        });

        RunAgent::dispatch($run);

        return $run;
    }

    private function refuseTooMany(User $admin): void
    {
        $limit = config('agent.run_limit');
        // Run ke-sekian dari yang terbaru; instruksi baru boleh dikirim setelah run ini lewat 10 menit
        $oldest = AgentRun::where('user_id', $admin->id)
            ->where('created_at', '>', now()->subMinutes(self::WINDOW_MINUTES))
            ->latest('id')->skip($limit - 1)->first();

        if ($oldest !== null) {
            $minutes = (int) ceil(now()->diffInSeconds($oldest->created_at->addMinutes(self::WINDOW_MINUTES)) / 60);

            throw new RunRefused('Terlalu banyak instruksi', "Maksimal {$limit} instruksi per ".self::WINDOW_MINUTES." menit. Coba lagi dalam {$minutes} menit.");
        }
    }
}
