<?php

use App\Models\Movie;
use App\Models\Post;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

function renameDemoData(): object
{
    return require database_path('migrations/2026_12_26_210000_rename_demo_data_to_cinaptic.php');
}

beforeEach(fn () => Storage::fake('public'));

test('akun, teks, dan gambar demo yang sudah ada ikut memakai nama baru', function () {
    $admin = User::factory()->create(['email' => 'admin@movieflix.test']);
    $buyer = User::factory()->create(['email' => 'pembeli@contoh.test']);
    $movie = Movie::create(['title' => 'Film Uji', 'slug' => 'film-uji', 'duration' => 90, 'description' => 'Cerita. (Film fiktif untuk data demo MovieFlix.)']);
    $post = Post::create(['author_id' => $admin->id, 'title' => 'Kabar', 'slug' => 'kabar', 'content' => '<p>Data demo MovieFlix.</p>', 'type' => 'article', 'status' => 'published']);
    Storage::disk('public')->put('movie-posters/demo-film-uji.svg', '<text>DATA DEMO MOVIEFLIX</text>');
    Storage::disk('public')->put('movie-posters/unggahan.svg', '<text>MOVIEFLIX</text>');

    renameDemoData()->up();

    expect($admin->fresh()->email)->toBe('admin@cinaptic.test')
        ->and($admin->fresh()->password)->toBe($admin->password)
        ->and($buyer->fresh()->email)->toBe('pembeli@contoh.test')
        ->and($movie->fresh()->description)->toBe('Cerita. (Film fiktif untuk data demo Cinaptic.)')
        ->and($post->fresh()->content)->toBe('<p>Data demo Cinaptic.</p>')
        ->and(Storage::disk('public')->get('movie-posters/demo-film-uji.svg'))->toBe('<text>DATA DEMO CINAPTIC</text>')
        ->and(Storage::disk('public')->get('movie-posters/unggahan.svg'))->toBe('<text>MOVIEFLIX</text>');

    renameDemoData()->down();

    expect($admin->fresh()->email)->toBe('admin@movieflix.test')->and($post->fresh()->content)->toBe('<p>Data demo MovieFlix.</p>');
});

test('akun demo tidak bentrok bila alamat barunya sudah dipakai', function () {
    $old = User::factory()->create(['email' => 'admin@movieflix.test']);
    User::factory()->create(['email' => 'admin@cinaptic.test']);

    renameDemoData()->up();

    expect($old->fresh()->email)->toBe('admin@movieflix.test');
});

test('basis data tanpa akun demo tidak disentuh', function () {
    $movie = Movie::create(['title' => 'Film Uji', 'slug' => 'film-uji', 'duration' => 90, 'description' => 'Tayang di MovieFlix.']);

    renameDemoData()->up();

    expect($movie->fresh()->description)->toBe('Tayang di MovieFlix.');
});

test('cron yang masih memakai nama perintah lama tetap berjalan', function () {
    $this->artisan('movieflix:demo-daily')->expectsOutputToContain('bukan basis data demo')->assertFailed();
    $this->artisan('cinaptic:demo-daily')->expectsOutputToContain('bukan basis data demo')->assertFailed();
});

test('nama lama tidak tersisa di kode yang dilihat pengguna', function () {
    $left = collect(File::allFiles([app_path(), resource_path(), config_path(), base_path('routes'), database_path('seeders')]))
        ->reject(fn ($file) => $file->getFilename() === 'DemoDaily.php')
        ->filter(fn ($file) => preg_match('/movie-?flix|Movie-Ticketing/i', $file->getContents()) === 1)
        ->map(fn ($file) => $file->getFilename())->values()->all();

    expect($left)->toBe([]);
});

test('alamat lama dialihkan tanpa mengganggu notifikasi pembayaran dan sertifikatnya', function () {
    $rules = file_get_contents(public_path('.htaccess'));

    expect($rules)
        ->toContain('RewriteCond %{HTTP_HOST} ^movieflix\.digitify\.my\.id$ [NC]')
        // Notifikasi Midtrans berupa POST; pengalihan 301 akan mengubahnya menjadi GET
        ->toContain('RewriteCond %{REQUEST_METHOD} ^(GET|HEAD)$')
        ->toContain('RewriteCond %{THE_REQUEST} !\s/\.well-known/')
        ->toContain('RewriteRule ^ https://cinaptic.digitify.my.id%{REQUEST_URI} [L,R=301]')
        ->and(file_get_contents(base_path('README.md')))->toContain('https://cinaptic.digitify.my.id')
        ->not->toContain('movieflix.digitify.my.id');
});
