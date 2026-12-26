<?php

namespace App\Filament\Resources\SeatLayouts;

use App\Filament\Resources\SeatLayouts\Pages\CreateSeatLayout;
use App\Filament\Resources\SeatLayouts\Pages\EditSeatLayout;
use App\Filament\Resources\SeatLayouts\Pages\ListSeatLayouts;
use App\Filament\Resources\SeatLayouts\Schemas\SeatLayoutForm;
use App\Filament\Resources\SeatLayouts\Tables\SeatLayoutsTable;
use App\Models\SeatLayout;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use UnitEnum;

class SeatLayoutResource extends Resource
{
    protected static ?string $model = SeatLayout::class;

    protected static string|UnitEnum|null $navigationGroup = 'Cinema Management';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-squares-2x2';

    protected static ?int $navigationSort = 4;

    protected static ?string $modelLabel = 'template denah';

    protected static ?string $pluralModelLabel = 'template denah';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return SeatLayoutForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SeatLayoutsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSeatLayouts::route('/'),
            'create' => CreateSeatLayout::route('/create'),
            'edit' => EditSeatLayout::route('/{record}/edit'),
        ];
    }
}
