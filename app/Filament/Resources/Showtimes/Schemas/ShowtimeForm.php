<?php

namespace App\Filament\Resources\Showtimes\Schemas;

use App\Models\Showtime;
use App\Models\Studio;
use App\Services\SeatService;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class ShowtimeForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make(1)->schema([ // Pakai 1 kolom utama biar ke tengah

                    Section::make('Informasi Tayang')->description(self::soldNotice(...))->schema([
                        Select::make('movie_id')
                            ->label('Pilih Film')
                            ->relationship('movie', 'title')
                            ->required()
                            ->rule(fn (?Showtime $record) => self::movieIsUnchanged($record))
                            ->searchable()
                            ->preload()
                            ->columnSpan(1),

                        Select::make('studio_id')
                            ->label('Pilih Studio')
                            ->relationship('studio', 'name')
                            ->required()
                            ->rule(fn (?Showtime $record) => self::soldSeatsExist($record))
                            ->searchable()
                            ->preload()
                            ->columnSpan(1),
                    ])->columns(2), // Dibagi 2 kiri-kanan untuk Film & Studio

                    Section::make('Jadwal & Harga')->schema([
                        DatePicker::make('show_date')
                            ->label('Tanggal Tayang')
                            ->required()
                            ->minDate(now())
                            ->native(false)
                            ->columnSpanFull(),

                        Grid::make(2)->schema([ // Bikin grid lagi khusus buat Jam
                            TimePicker::make('start_time')
                                ->label('Jam Mulai')
                                ->required()
                                ->seconds(false)
                                ->displayFormat('H:i')
                                ->rule(fn (Get $get, ?Showtime $record) => self::studioIsFree($get, $record))
                                ->prefixIcon('heroicon-o-clock'), // Tambah icon

                            TimePicker::make('end_time')
                                ->label('Jam Selesai')
                                ->required()
                                ->seconds(false)
                                ->displayFormat('H:i')
                                ->after('start_time')
                                ->validationMessages([
                                    'after' => 'Jam selesai nggak boleh mendahului jam mulai!',
                                ])
                                ->prefixIcon('heroicon-o-clock'),
                        ]),

                        TextInput::make('price')
                            ->label('Harga Tiket (Per Kursi)')
                            ->required()
                            ->numeric()
                            ->prefix('Rp')
                            ->step(5000)
                            ->columnSpanFull(),
                    ]),
                ])->columnSpan('lg'), // Biar formnya nggak terlalu melebar (centered)
            ]);
    }

    /** @return Collection<int, string> Kursi yang sudah dibeli atau sedang dibayar */
    private static function heldSeats(?Showtime $record): Collection
    {
        return $record === null ? new Collection : app(SeatService::class)->taken($record);
    }

    private static function soldNotice(?Showtime $record): ?string
    {
        $sold = self::heldSeats($record)->count();

        return $sold > 0
            ? "{$sold} kursi sudah dipesan. Bila hari, jam mulai, atau studionya diubah, pembeli yang sudah membayar otomatis dikirimi tiket baru lewat email."
            : null;
    }

    private static function movieIsUnchanged(?Showtime $record): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($record): void {
            if ($record && (int) $value !== (int) $record->movie_id && self::heldSeats($record)->isNotEmpty()) {
                $fail('Tiketnya sudah dipesan, jadi filmnya tidak bisa diganti. Batalkan jadwal ini lalu buat yang baru.');
            }
        };
    }

    private static function soldSeatsExist(?Showtime $record): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($record): void {
            $missing = self::heldSeats($record)->diff(SeatService::codes((int) Studio::whereKey($value)->value('capacity')));

            if ($missing->isNotEmpty()) {
                $fail("Kursi {$missing->join(', ')} sudah dipesan, tetapi tidak ada di studio ini.");
            }
        };
    }

    /** Tolak jadwal yang jamnya bertabrakan dengan jadwal lain di studio yang sama. */
    private static function studioIsFree(Get $get, ?Showtime $record): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($get, $record): void {
            // Isian yang kosong sudah ditolak oleh aturan "wajib diisi"
            if (blank($get('studio_id')) || blank($get('show_date')) || blank($value) || blank($get('end_time'))) {
                return;
            }

            $clash = Showtime::with('movie')
                ->overlapping(
                    (int) $get('studio_id'),
                    Carbon::parse($get('show_date'))->toDateString(),
                    Carbon::parse($value)->format('H:i:s'),
                    Carbon::parse($get('end_time'))->format('H:i:s'),
                )
                ->when($record, fn (Builder $query) => $query->whereKeyNot($record->id))
                ->orderBy('start_time')
                ->first();

            if ($clash) {
                $time = fn (string $value): string => Carbon::parse($value)->format('H.i');
                $fail("Studio ini sudah dipakai {$clash->movie->title} pukul {$time($clash->start_time)} - {$time($clash->end_time)}.");
            }
        };
    }
}
