<?php

namespace App\Console\Commands;

use Database\Seeders\DemoSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Mengosongkan SELURUH basis data lalu mengisinya dengan data demo sintetis (DemoSeeder).
 * Hanya untuk lingkungan lokal/uji: perintah ini MENOLAK berjalan bila APP_ENV=production,
 * termasuk dengan --force. Untuk produksi pakai movieflix:demo-accounts (hanya akun demo).
 *
 *   php artisan movieflix:reset-demo                   # konfirmasi dengan mengetik nama database
 *   php artisan movieflix:reset-demo --purge-uploads   # sekaligus hapus poster/gambar unggahan lama
 */
class ResetDemoData extends Command
{
    protected $signature = 'movieflix:reset-demo
        {--purge-uploads : Hapus juga berkas unggahan lama (movie-posters, products, post-thumbnails) di disk public}
        {--force : Lewati konfirmasi (hanya untuk otomasi; hati-hati)}';

    protected $description = 'HAPUS semua data (migrate:fresh) lalu isi ulang dengan data demo sintetis MovieFlix (khusus lokal, ditolak di production)';

    private const UPLOAD_DIRS = ['movie-posters', 'products', 'post-thumbnails'];

    public function handle(): int
    {
        if (app()->isProduction()) {
            $this->error('Ditolak: movieflix:reset-demo tidak boleh dijalankan di production karena menghapus semua data.');
            $this->line('Untuk membuat atau mereset akun demo saja, jalankan: php artisan movieflix:demo-accounts');

            return self::FAILURE;
        }

        $connection = config('database.default');
        $database = (string) config("database.connections.{$connection}.database");
        $host = (string) config("database.connections.{$connection}.host", '-');

        try {
            DB::connection()->getPdo();
        } catch (\Throwable $e) {
            $this->error("Tidak bisa terhubung ke database {$database} di {$host}: ".$e->getMessage());
            $this->error('Dibatalkan. Tidak ada yang diubah.');

            return self::FAILURE;
        }

        $this->warn('PERHATIAN: perintah ini MENGHAPUS SEMUA DATA di database berikut, termasuk akun, booking, poin, dan artikel.');
        $this->table(['Lingkungan', 'Koneksi', 'Host', 'Database'], [[app()->environment(), $connection, $host, $database]]);
        $this->table(['Tabel', 'Jumlah baris yang akan hilang'], $this->currentCounts());
        $this->line('Semua sesi login akan berakhir. Pastikan sudah ada backup (mis. export dari phpMyAdmin).');
        if ($this->option('purge-uploads')) {
            $this->line('Berkas di storage/app/public/{'.implode(',', self::UPLOAD_DIRS).'} juga akan dihapus.');
        }

        if (! $this->option('force')) {
            $answer = $this->ask("Ketik nama database ({$database}) untuk melanjutkan");
            if ($answer !== $database) {
                $this->error('Dibatalkan: nama database tidak cocok. Tidak ada yang diubah.');

                return self::FAILURE;
            }
        }

        if ($this->call('migrate:fresh', ['--force' => true]) !== self::SUCCESS) {
            $this->error('migrate:fresh gagal. Berkas unggahan tidak disentuh; periksa pesan di atas.');

            return self::FAILURE;
        }

        // Berkas lama dihapus setelah tabel kosong (tidak ada lagi yang merujuk) dan sebelum seeder menulis gambar demo.
        if ($this->option('purge-uploads')) {
            foreach (self::UPLOAD_DIRS as $dir) {
                Storage::disk('public')->deleteDirectory($dir);
            }
            $this->info('Berkas unggahan lama dihapus.');
        }

        if ($this->call('db:seed', ['--class' => DemoSeeder::class, '--force' => true]) !== self::SUCCESS) {
            $this->error('Seeder gagal. Database sudah kosong; jalankan ulang perintah ini setelah masalahnya diperbaiki.');

            return self::FAILURE;
        }
        $this->call('optimize:clear');

        if (! is_link(public_path('storage')) && ! is_dir(public_path('storage'))) {
            $this->warn('public/storage belum ada: jalankan "php artisan storage:link" agar poster tampil.');
        }

        $this->info('Selesai. Login admin di '.rtrim((string) config('app.url'), '/').'/admin/login');

        return self::SUCCESS;
    }

    private function currentCounts(): array
    {
        $rows = [];
        foreach (['users', 'movies', 'showtimes', 'bookings', 'tickets', 'promos', 'posts', 'point_transactions'] as $table) {
            try {
                $rows[] = [$table, Schema::hasTable($table) ? DB::table($table)->count() : 'tidak ada'];
            } catch (\Throwable) {
                $rows[] = [$table, 'tidak terbaca'];
            }
        }

        return $rows;
    }
}
