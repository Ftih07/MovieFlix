<?php

namespace App\Filament\Resources\SeatLayouts\Schemas;

use App\Models\SeatLayout;
use App\Models\Studio;
use App\Services\SeatService;
use Closure;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ViewField;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class SeatLayoutForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make()->schema([
                TextInput::make('name')
                    ->label('Nama Template')
                    ->placeholder('Contoh: Lorong Tengah 60 Kursi')
                    ->required()
                    ->maxLength(255),

                ViewField::make('map')
                    ->label('Denah Kursi')
                    ->view('filament.forms.seat-map')
                    ->default(array_fill(0, 5, '11111011111'))
                    ->rule(fn (?SeatLayout $record): Closure => self::mapIsUsable($record)),
            ]),
        ]);
    }

    private static function mapIsUsable(?SeatLayout $record): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($record): void {
            if ($problem = SeatLayout::problem($value)) {
                $fail($problem);

                return;
            }

            $codes = array_merge(...SeatLayout::label($value));
            $missing = ($record?->studios ?? collect())
                ->map(fn (Studio $studio): string => "{$studio->name}: ".app(SeatService::class)->heldOutside($studio, $codes)->join(', '))
                ->reject(fn (string $line): bool => str_ends_with($line, ': '));

            if ($missing->isNotEmpty()) {
                $fail("Kursi ini sudah dipesan untuk jadwal mendatang, jadi tidak boleh hilang dari denah. {$missing->join('; ')}. Duplikat template ini bila ingin denah yang berbeda.");
            }
        };
    }
}
