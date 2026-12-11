<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Membuat (atau mereset password) akun demo TANPA menyentuh data lain.
 *
 *   php artisan movieflix:demo-accounts
 *
 * Tidak ada user, booking, film, atau artikel yang dihapus. Akun lain tidak diubah.
 * Password baru dibuat acak setiap kali dijalankan dan hanya ditampilkan sekali.
 */
class DemoAccounts extends Command
{
    protected $signature = 'movieflix:demo-accounts {--force : Lewati konfirmasi}';

    protected $description = 'Buat atau reset password akun demo (admin, penonton1, penonton2) tanpa mengubah data lain';

    public const ACCOUNTS = [
        ['admin@movieflix.test', 'Admin Demo', 'admin'],
        ['penonton1@movieflix.test', 'Penonton Satu', 'customer'],
        ['penonton2@movieflix.test', 'Penonton Dua', 'customer'],
    ];

    public function handle(): int
    {
        $connection = config('database.default');
        $this->table(['Lingkungan', 'Database', 'Akun'], [[
            app()->environment(),
            config("database.connections.{$connection}.database"),
            implode(', ', array_column(self::ACCOUNTS, 0)),
        ]]);
        $this->line('Akun di atas dibuat bila belum ada, atau password-nya diganti bila sudah ada. Data lain tidak diubah.');

        if (! $this->option('force') && ! $this->confirm('Lanjutkan?', false)) {
            $this->error('Dibatalkan. Tidak ada yang diubah.');

            return self::FAILURE;
        }

        $rows = [];
        foreach (self::ACCOUNTS as [$email, $name, $role]) {
            $password = Str::password(14, symbols: false);
            $user = User::firstOrNew(['email' => $email]);
            $isNew = ! $user->exists;
            if ($isNew) {
                $user->name = $name;
            }
            $user->forceFill([
                'password' => $password,
                'role' => $role,
                'email_verified_at' => $user->email_verified_at ?? now(),
            ])->save();
            $rows[] = [$role === 'admin' ? 'Admin' : 'Customer', $email, $password, $isNew ? 'dibuat' : 'password direset'];
        }

        $this->info('Akun demo (password hanya ditampilkan sekali, simpan sekarang):');
        $this->table(['Peran', 'Email', 'Password', 'Status'], $rows);
        $this->info('Login admin: '.rtrim((string) config('app.url'), '/').'/admin/login');

        return self::SUCCESS;
    }
}
