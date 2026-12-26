<?php

namespace App\Filament\Resources\AgentRuns\Pages;

use App\Filament\Concerns\DescribesAgentRuns;
use App\Filament\Resources\AgentRuns\AgentRunResource;
use App\Models\AgentRun;
use Filament\Resources\Pages\ListRecords;

class ListAgentRuns extends ListRecords
{
    use DescribesAgentRuns;

    protected static string $resource = AgentRunResource::class;

    protected static ?string $breadcrumb = 'Daftar';

    protected ?string $subheading = 'Semua instruksi yang pernah dikirim ke Asisten, dari semua admin. Hanya bisa dibaca.';

    public function mount(): void
    {
        parent::mount();

        // Tanpa ini, run admin lain yang worker-nya mati tampil bekerja terus
        AgentRun::whereIn('status', [AgentRun::QUEUED, AgentRun::RUNNING])->get()->each->failIfStuck();
    }

    /** Panel hanya memeriksa akses saat halaman dibuka; ini berlaku untuk setiap permintaan sesudahnya. */
    public function hydrate(): void
    {
        abort_unless(static::getResource()::canViewAny(), 403);
    }
}
