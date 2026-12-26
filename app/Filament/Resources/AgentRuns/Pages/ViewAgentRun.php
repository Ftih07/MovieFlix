<?php

namespace App\Filament\Resources\AgentRuns\Pages;

use App\Filament\Concerns\DescribesAgentRuns;
use App\Filament\Resources\AgentRuns\AgentRunResource;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;

/** Satu run beserta langkah, usulan, dan keputusannya. Tidak punya aksi; keputusan diambil di halaman Asisten. */
class ViewAgentRun extends Page
{
    use DescribesAgentRuns;
    use InteractsWithRecord;

    protected static string $resource = AgentRunResource::class;

    protected static ?string $title = 'Rincian pekerjaan';

    protected static ?string $breadcrumb = 'Rincian';

    protected string $view = 'filament.pages.agent-run';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        if ($this->record->isActive()) {
            $this->record->failIfStuck();
        }
    }

    public function hydrate(): void
    {
        abort_unless(static::getResource()::canView($this->getRecord()), 403);
    }
}
