<?php

namespace App\Filament\Resources\SeatLayouts\Pages;

use App\Filament\Resources\SeatLayouts\SeatLayoutResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditSeatLayout extends EditRecord
{
    protected static string $resource = SeatLayoutResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->failureNotificationTitle('Template ini masih dipakai studio, jadi tidak bisa dihapus.'),
        ];
    }
}
