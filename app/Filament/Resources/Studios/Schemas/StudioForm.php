<?php

namespace App\Filament\Resources\Studios\Schemas;

use App\Models\SeatLayout;
use App\Models\Studio;
use App\Services\SeatService;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Str;

class StudioForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make(1)->schema([
                    Section::make('Informasi Studio')->schema([
                        TextInput::make('name')
                            ->label('Nama Studio')
                            ->placeholder('Contoh: Studio 1, IMAX, The Premiere...')
                            ->required()
                            ->maxLength(255),

                        TextInput::make('type')
                            ->label('Tipe Studio')
                            ->helperText('Dipakai penonton untuk menyaring jadwal. Pilih yang sudah ada atau tulis tipe baru.')
                            ->datalist(fn (): array => array_values(array_unique([...Studio::types(), 'Reguler', 'Premiere'])))
                            ->default('Reguler')
                            ->required()
                            ->maxLength(30)
                            // "premiere" dan "Premiere" tidak boleh menjadi dua pilihan di saringan
                            ->dehydrateStateUsing(fn (string $state): string => collect(Studio::types())
                                ->first(fn (string $type): bool => Str::lower($type) === Str::lower(Str::squish($state)), Str::squish($state))),

                        Select::make('seat_layout_id')
                            ->label('Template Denah')
                            ->relationship('seatLayout', 'name')
                            ->placeholder('Tanpa template (10 kursi per baris)')
                            ->helperText('Buat dan ubah templatenya di menu Template Denah. Kapasitasnya mengikuti jumlah kursi di denah.')
                            ->live()
                            ->rule(fn (?Studio $record): Closure => self::keepsHeldSeats(
                                $record, fn (mixed $value): array => array_merge(...(SeatLayout::find($value)?->rows() ?? [])),
                            )),

                        TextInput::make('capacity')
                            ->label('Kapasitas Ruangan')
                            ->required()
                            ->numeric()
                            ->minValue(1) // Nggak boleh minus dong kapasitasnya
                            ->maxValue(SeatLayout::MAX_ROWS * SeatService::SEATS_PER_ROW)
                            ->hidden(fn (Get $get): bool => filled($get('seat_layout_id')))
                            ->rule(fn (?Studio $record): Closure => self::keepsHeldSeats(
                                $record, fn (mixed $value): array => SeatService::codes((int) $value),
                            ))
                            ->suffix('Kursi'), // Tambahan visual di kanan input
                    ])->columns(2), // Dibagi 2 biar sebelahan (Kiri Nama, Kanan Kapasitas)
                ])->columnSpan('md'), // Kita batasi lebarnya ke 'md' biar form-nya nggak kepanjangan (centered)
            ]);
    }

    /** @param  Closure(mixed): array<int, string|null>  $codes  Kode kursi menurut isian barunya */
    private static function keepsHeldSeats(?Studio $record, Closure $codes): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($record, $codes): void {
            $missing = $record === null ? collect() : app(SeatService::class)->heldOutside($record, $codes($value));

            if ($missing->isNotEmpty()) {
                $fail("Kursi {$missing->join(', ')} sudah dipesan untuk jadwal mendatang, tetapi tidak ada di denah ini.");
            }
        };
    }
}
