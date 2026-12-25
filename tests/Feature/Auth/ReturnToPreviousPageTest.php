<?php

use App\Models\User;
use Illuminate\Testing\TestResponse;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialUser;

/** Buka halaman masuk lewat tombol di halaman $from. */
function openLoginFrom(?string $from): void
{
    test()->get('/login', $from ? ['referer' => str_starts_with($from, '/') ? url('/').$from : $from] : [])->assertOk();
}

function submitLogin(): TestResponse
{
    return test()->post('/login', ['email' => User::factory()->create()->email, 'password' => 'password']);
}

// --- Masuk ---

test('setelah masuk, pengguna kembali ke halaman asalnya', function (string $page) {
    openLoginFrom($page);

    submitLogin()->assertRedirect($page);
    $this->assertAuthenticated();
})->with(['/movies?search=senja&page=2', '/booking/7', '/snacks']);

test('masuk lewat Google juga kembali ke halaman asal', function () {
    config(['services.google.client_id' => 'id-uji', 'services.google.client_secret' => 'rahasia-uji']);
    Socialite::fake('google', (new SocialUser)->setRaw(['email_verified' => true])->map([
        'id' => '1001', 'name' => 'Budi Uji', 'email' => 'budi@example.com',
    ]));
    openLoginFrom('/booking/7');

    $this->get('/auth/google/callback?code=uji')->assertRedirect('/booking/7');
});

test('halaman yang wajib login tetap menjadi tujuan, bukan halaman sebelumnya', function () {
    $this->get('/history', ['referer' => url('/movies')])->assertRedirect(route('login'));
    openLoginFrom('/movies');

    submitLogin()->assertRedirect('/history');
});

test('tujuan lama yang ditinggalkan diganti halaman terakhir', function () {
    $this->get('/history')->assertRedirect(route('login'));
    openLoginFrom(null);
    $this->get('/movies')->assertOk();
    openLoginFrom('/movies');

    submitLogin()->assertRedirect('/movies');
});

test('halaman asal tidak hilang saat berpindah antara halaman masuk, daftar, dan lupa password', function () {
    openLoginFrom('/movies');
    $this->get('/register', ['referer' => url('/login')])->assertOk();
    $this->get('/forgot-password', ['referer' => url('/login')])->assertOk();
    openLoginFrom('/forgot-password');

    submitLogin()->assertRedirect('/movies');
});

test('halaman asal yang tidak aman atau tidak cocok diabaikan', function (?string $from) {
    openLoginFrom($from);

    submitLogin()->assertRedirect(route('home'));
})->with([
    'tanpa asal' => [null],
    'situs lain' => ['https://penipu.example/movies'],
    'dua garis miring' => ['//penipu.example/movies'],
    'panel admin' => ['/admin/users'],
    'login admin' => ['/admin/login'],
    'halaman tidak ada' => ['/tidak-ada'],
]);

// --- Keluar ---

test('setelah keluar, pengguna tetap di halaman umum yang sedang dibuka', function () {
    $this->actingAs(User::factory()->create())
        ->post('/logout', [], ['referer' => url('/movies?search=senja')])
        ->assertRedirect('/movies?search=senja');

    $this->assertGuest();
});

test('keluar dari halaman yang wajib login atau dari luar situs menuju beranda', function (string $from) {
    $this->actingAs(User::factory()->create())
        ->post('/logout', [], ['referer' => str_starts_with($from, '/') ? url('/').$from : $from])
        ->assertRedirect('/');

    $this->assertGuest();
})->with(['/history', '/settings/profile', '/booking/7/snacks', '/favorites', '/verify-email', '/admin/users', 'https://penipu.example/movies', '//penipu.example/movies']);
