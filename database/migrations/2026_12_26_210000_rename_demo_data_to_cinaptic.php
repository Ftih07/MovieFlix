<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Nama proyek berubah dari MovieFlix menjadi Cinaptic. Akun demo dikenali dari alamat emailnya,
 * jadi yang sudah ada harus ikut diganti. Basis data tanpa akun demo tidak disentuh.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->rename('MovieFlix', 'Cinaptic');
    }

    public function down(): void
    {
        $this->rename('Cinaptic', 'MovieFlix');
    }

    private function rename(string $from, string $to): void
    {
        $oldDomain = '@'.strtolower($from).'.test';
        $newDomain = '@'.strtolower($to).'.test';
        $users = DB::table('users')->where('email', 'like', '%'.$oldDomain)->pluck('email', 'id');

        if ($users->isEmpty()) {
            return;
        }

        foreach ($users as $id => $email) {
            $renamed = str_replace($oldDomain, $newDomain, $email);

            if (DB::table('users')->where('email', $renamed)->doesntExist()) {
                DB::table('users')->where('id', $id)->update(['email' => $renamed]);
            }
        }

        foreach (['movies' => ['description'], 'posts' => ['content', 'excerpt', 'meta_title', 'meta_description']] as $table => $columns) {
            foreach ($columns as $column) {
                foreach (DB::table($table)->where($column, 'like', "%{$from}%")->pluck($column, 'id') as $id => $text) {
                    DB::table($table)->where('id', $id)->update([$column => str_replace($from, $to, $text)]);
                }
            }
        }

        $disk = Storage::disk('public');

        foreach ([...$disk->files('movie-posters'), ...$disk->files('post-thumbnails')] as $file) {
            if (str_starts_with(basename($file), 'demo-') && str_ends_with($file, '.svg')) {
                $disk->put($file, str_replace(strtoupper($from), strtoupper($to), (string) $disk->get($file)));
            }
        }
    }
};
