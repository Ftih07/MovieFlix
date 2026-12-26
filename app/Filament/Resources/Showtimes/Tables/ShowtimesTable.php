<?php

namespace App\Filament\Resources\Showtimes\Tables;

use App\Models\Showtime;
use App\Models\Studio;
use App\Services\ShowtimeService;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ShowtimesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                // Kita panggil relasi ke tabel movie untuk ambil title-nya
                TextColumn::make('movie.title')
                    ->label('Judul Film')
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->icon('heroicon-o-film'), // Kasih icon kecil biar manis

                TextColumn::make('studio.name')
                    ->label('Studio')
                    ->searchable()
                    ->sortable()
                    ->badge() // Dibikin kayak badge biar beda
                    ->color('info'),

                TextColumn::make('show_date')
                    ->label('Tanggal Tayang')
                    ->date('l, d M Y') // Formatnya jadi kayak: Monday, 25 Mar 2026
                    ->sortable(),

                // Kita gabungin Jam Mulai dan Jam Selesai dalam 1 kolom pakai Stack & Split (Opsional, tapi bikin rapi)
                TextColumn::make('time')
                    ->label('Waktu (Mulai - Selesai)')
                    ->getStateUsing(function ($record) {
                        // Mengambil data dan memformatnya, misal: "14:00 - 16:30"
                        return \Carbon\Carbon::parse($record->start_time)->format('H:i') . ' - ' . \Carbon\Carbon::parse($record->end_time)->format('H:i');
                    })
                    ->icon('heroicon-o-clock'),

                TextColumn::make('price')
                    ->label('Harga Tiket')
                    ->money('IDR', locale: 'id_ID') // Format uang Rupiah yang bener
                    ->sortable(),

                TextColumn::make('status')
                    ->label('Status')
                    ->state(fn (Showtime $record): string => $record->canceled_at === null ? 'Aktif' : 'Dibatalkan')
                    ->badge()
                    ->color(fn (string $state): string => $state === 'Aktif' ? 'success' : 'gray')
                    ->tooltip(fn (Showtime $record): ?string => $record->cancel_reason),

                TextColumn::make('created_at')
                    ->label('Dibuat Pada')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('show_date', 'asc') // Default urutin dari jadwal terdekat
            ->filters([
                SelectFilter::make('studio')->label('Studio')->relationship('studio', 'name'),
                SelectFilter::make('type')->label('Tipe Studio')
                    ->options(fn (): array => Studio::types())
                    ->query(fn (Builder $query, array $data) => $query->when(
                        $data['value'], fn (Builder $query, string $type) => $query->whereRelation('studio', 'type', $type),
                    )),
            ])
            ->recordActions([
                EditAction::make()->hidden(fn (Showtime $record): bool => $record->canceled_at !== null),
                self::cancelAction(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    private static function cancelAction(): Action
    {
        return Action::make('cancelShowtime')
            ->label('Batalkan jadwal')
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            // Diperiksa lagi di setiap permintaan, karena panel hanya memeriksa peran saat halaman dibuka
            ->visible(fn (Showtime $record): bool => auth()->user()?->role === 'admin' && $record->canceled_at === null && ! $record->hasEnded())
            ->requiresConfirmation()
            ->modalHeading('Batalkan jadwal ini?')
            ->modalDescription(function (Showtime $record): string {
                $paid = $record->bookings()->paid();

                return $paid->doesntExist()
                    ? 'Belum ada tiket yang terjual. Jadwalnya hilang dari situs dan tidak bisa diaktifkan lagi.'
                    : "{$paid->count()} pesanan senilai Rp".number_format($paid->sum('total_amount'), 0, ',', '.')
                        .' ikut dibatalkan dan pembelinya dikabari lewat email. Uangnya harus dikembalikan manual, dan jadwalnya tidak bisa diaktifkan lagi.';
            })
            ->modalSubmitActionLabel('Ya, batalkan jadwal')
            ->schema([
                TextInput::make('cancel_reason')->label('Alasan untuk pembeli (boleh kosong)')->maxLength(200),
            ])
            ->action(function (Showtime $record, array $data): void {
                $refunds = app(ShowtimeService::class)->cancel($record, $data['cancel_reason'] ?? null);

                Notification::make()->success()->title('Jadwal dibatalkan')
                    ->body($refunds->isEmpty() ? null : 'Kembalikan Rp'.number_format($refunds->sum('total_amount'), 0, ',', '.')
                        ." untuk {$refunds->count()} pesanan. Daftarnya ada di Bookings dengan status Canceled.")
                    ->persistent()->send();
            });
    }
}
