<?php

namespace App\Filament\Widgets;

use App\Models\Booking;
use App\Models\Ticket;
use App\Models\Showtime;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Carbon\Carbon;

class StatsOverview extends BaseWidget
{
    protected static ?int $sort = 1; // Taruh paling atas

    protected function getStats(): array
    {
        $today = Carbon::today();

        // Omzet dan tiket hanya dari booking lunas, menurut tanggal pemesanan
        $revenueToday = Booking::paid()->whereDate('created_at', $today)->sum('total_amount');

        $ticketsToday = Ticket::whereDate('created_at', $today)
            ->whereHas('booking', fn ($query) => $query->paid())
            ->count();

        // Hitung Jadwal Tayang Hari Ini
        $showtimesToday = Showtime::active()->whereDate('show_date', $today)->count();

        return [
            Stat::make('Omset Hari Ini', 'Rp ' . number_format($revenueToday, 0, ',', '.'))
                ->description('Dari booking lunas')
                ->descriptionIcon('heroicon-m-arrow-trending-up')
                ->color('success'),

            Stat::make('Tiket Terjual (Hari Ini)', $ticketsToday)
                ->description('Dari booking lunas')
                ->descriptionIcon('heroicon-m-ticket')
                ->color('warning'),

            Stat::make('Jadwal Tayang (Hari Ini)', $showtimesToday)
                ->description('Total sesi film')
                ->descriptionIcon('heroicon-m-video-camera')
                ->color('primary'),
        ];
    }
}
