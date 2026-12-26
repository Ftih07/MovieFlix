<?php

namespace App\Filament\Resources\Showtimes\Pages;

use App\Filament\Resources\Showtimes\ShowtimeResource;
use App\Services\ShowtimeService;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditShowtime extends EditRecord
{
    protected static string $resource = ShowtimeResource::class;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        if ($this->getRecord()->canceled_at !== null) {
            Notification::make()->warning()->title('Jadwal yang dibatalkan tidak bisa diubah.')->send();
            $this->redirect(ShowtimeResource::getUrl());
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->failureNotificationTitle('Jadwal ini sudah punya pesanan. Pakai "Batalkan jadwal" di daftar jadwal.'),
        ];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $notified = app(ShowtimeService::class)->update($record, $data);

        if ($notified > 0) {
            Notification::make()->info()->title("{$notified} pesanan dikabari lewat email.")->send();
        }

        return $record->refresh();
    }
}
