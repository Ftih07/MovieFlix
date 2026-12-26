<?php

namespace App\Filament\Resources\AgentRuns\Tables;

use App\Filament\Resources\AgentRuns\AgentRunResource;
use App\Filament\Resources\AgentRuns\Pages\ListAgentRuns;
use App\Models\AgentProposal;
use App\Models\AgentRun;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class AgentRunsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query
                // Langkahnya hanya dipakai untuk mengenali instruksi yang tidak dikerjakan
                ->with(['user', 'steps' => fn ($steps) => $steps->select('id', 'agent_run_id', 'sequence', 'tool')])
                ->withCount(['proposals', 'proposals as executed_count' => fn (Builder $proposals) => $proposals->where('status', AgentProposal::EXECUTED)]))
            ->columns([
                TextColumn::make('created_at')
                    ->label('Waktu')
                    ->formatStateUsing(fn (AgentRun $record, ListAgentRuns $livewire) => $livewire->dateTime($record->created_at))
                    ->sortable(),

                TextColumn::make('instruction')
                    ->label('Instruksi')
                    ->limit(80)
                    ->wrap()
                    ->searchable(),

                TextColumn::make('user.name')
                    ->label('Admin')
                    ->placeholder('Akun dihapus'),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (AgentRun $record, ListAgentRuns $livewire) => $livewire->runStatus($record)['label'])
                    ->color(fn (AgentRun $record, ListAgentRuns $livewire) => $livewire->runStatus($record)['color']),

                TextColumn::make('proposals_count')
                    ->label('Usulan')
                    ->formatStateUsing(fn (AgentRun $record) => $record->proposals_count === 0 ? '-' : "{$record->proposals_count} usulan, {$record->executed_count} disetujui"),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                SelectFilter::make('status')->label('Status')->options([
                    AgentRun::QUEUED => 'Menunggu giliran',
                    AgentRun::RUNNING => 'Sedang bekerja',
                    AgentRun::COMPLETED => 'Selesai',
                    AgentRun::FAILED => 'Gagal',
                ]),
            ])
            ->recordUrl(fn (AgentRun $record) => AgentRunResource::getUrl('view', ['record' => $record]))
            ->emptyStateHeading('Belum ada riwayat')
            ->emptyStateDescription('Setiap instruksi yang dikirim di halaman Asisten akan tercatat di sini.');
    }
}
