<?php

namespace App\Console\Commands;

use App\Services\DemoSales;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Menambah jadwal dan penjualan FIKTIF supaya situs demo tidak kehabisan jadwal. Tidak menghapus apa pun.
 * Jalankan sekali sehari lewat cron; hari yang terlewat dikejar pada pemakaian berikutnya.
 *
 *   php artisan cinaptic:demo-daily
 */
class DemoDaily extends Command
{
    protected $signature = 'cinaptic:demo-daily';

    /** Nama lama proyek; cron di server mungkin masih memakainya */
    protected $aliases = ['movieflix:demo-daily'];

    protected $description = 'Tambah jadwal dan penjualan demo fiktif sampai 14 hari ke depan tanpa menghapus data (hanya basis data demo)';

    public function handle(DemoSales $sales): int
    {
        if (! $sales->isDemoDatabase()) {
            $this->error('Ditolak: ini bukan basis data demo. Pelanggan, film, atau studio dari DemoSeeder tidak ditemukan.');

            return self::FAILURE;
        }

        $lock = Cache::lock('cinaptic:demo-daily', 600);

        if (! $lock->get()) {
            $this->error('Dibatalkan: perintah yang sama masih berjalan.');

            return self::FAILURE;
        }

        try {
            $result = $sales->refresh();
        } finally {
            $lock->release();
        }

        $this->info("Selesai: {$result['showtimes']} jadwal dan {$result['seats']} kursi terjual ditambahkan (data fiktif).");

        return self::SUCCESS;
    }
}
