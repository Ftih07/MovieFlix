<?php

namespace App\Filament\Resources\SeatLayouts\Tables;

use App\Filament\Resources\SeatLayouts\SeatLayoutResource;
use App\Models\SeatLayout;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ReplicateAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class SeatLayoutsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nama')->searchable()->sortable()->weight('bold'),
                TextColumn::make('seats')->label('Jumlah Kursi')
                    ->state(fn (SeatLayout $record): string => substr_count(implode('', $record->map), '1').' kursi')
                    ->badge(),
                TextColumn::make('studios.name')->label('Dipakai Studio')->placeholder('Belum dipakai')->badge()->color('gray'),
            ])
            ->defaultSort('name')
            ->recordActions([
                EditAction::make(),
                ReplicateAction::make()
                    ->label('Duplikat')
                    ->beforeReplicaSaved(function (SeatLayout $replica): void {
                        $replica->name .= ' (salinan)';
                    })
                    ->successRedirectUrl(fn (SeatLayout $replica): string => SeatLayoutResource::getUrl('edit', ['record' => $replica])),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
