<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\PointTransaction;
use App\Models\User;
use App\Services\PromoService;
use Filament\Resources\Pages\ListRecords;

class ListUsers extends ListRecords
{
    protected static string $resource = UserResource::class;

    public function mount(): void
    {
        User::whereIn('id', PointTransaction::stale()->select('user_id'))->get()->each(app(PromoService::class)->expirePoints(...));

        parent::mount();
    }

    protected function getHeaderActions(): array
    {
        return [
        ];
    }
}
