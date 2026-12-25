<?php

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialUser;

beforeEach(function () {
    Notification::fake();
    config([
        'services.google.client_id' => 'id-uji',
        'services.google.client_secret' => 'rahasia-uji',
        'services.facebook.client_id' => 'id-uji',
        'services.facebook.client_secret' => 'rahasia-uji',
    ]);
});

/** Kembali dari Google atau Facebook dengan data akun ini. */
function socialCallback(string $provider, array $data = []): TestResponse
{
    $data += ['id' => '1001', 'name' => 'Budi Uji', 'email' => 'budi@example.com', 'avatar' => 'https://example.com/budi.jpg'];
    $raw = $provider === 'google' ? ['email_verified' => $data['email_verified'] ?? true] : [];
    unset($data['email_verified']);

    Socialite::fake($provider, (new SocialUser)->setRaw($raw)->map($data));

    return test()->get("/auth/{$provider}/callback?code=uji");
}

function existingUser(array $attributes): User
{
    $user = User::factory()->create(['email' => 'budi@example.com']);
    $user->forceFill($attributes)->save();

    return $user->fresh();
}

// --- Ketersediaan ---

test('tombol dan rute hanya aktif untuk penyedia yang kuncinya lengkap', function () {
    config(['services.facebook.client_secret' => '']);

    foreach (['/login', '/register'] as $page) {
        $this->get($page)->assertInertia(fn (Assert $inertia) => $inertia->where('socialProviders', ['google']));
    }

    $this->get('/auth/google/redirect')->assertRedirectContains('https://accounts.google.com/');
    $this->get('/auth/facebook/redirect')->assertNotFound();
    $this->get('/auth/facebook/callback?code=uji')->assertNotFound();
});

test('penyedia yang tidak dikenal menghasilkan 404', function () {
    $this->get('/auth/github/redirect')->assertNotFound();
    $this->get('/auth/github/callback?code=uji')->assertNotFound();
});

// --- Akun baru ---

test('pengguna baru dari Google langsung terverifikasi', function () {
    socialCallback('google', ['email' => 'Budi@Example.com'])->assertRedirect(route('home'));

    $user = User::sole();
    $this->assertAuthenticatedAs($user);
    expect($user->email)->toBe('budi@example.com')
        ->and($user->google_id)->toBe('1001')
        ->and($user->role)->toBe('customer')
        ->and($user->password)->toBeNull()
        ->and($user->profile_image)->toBe('https://example.com/budi.jpg')
        ->and($user->hasVerifiedEmail())->toBeTrue();
    Notification::assertNothingSent();
});

test('pengguna baru dari Facebook tersimpan ID-nya dan diminta memverifikasi email', function () {
    socialCallback('facebook')->assertRedirect(route('verification.notice'));

    $user = User::sole();
    $this->assertAuthenticatedAs($user);
    expect($user->facebook_id)->toBe('1001')->and($user->hasVerifiedEmail())->toBeFalse();
    Notification::assertSentTo($user, VerifyEmail::class);
});

test('alamat foto yang terlalu panjang untuk kolomnya diabaikan', function () {
    socialCallback('facebook', ['avatar' => 'https://example.com/'.str_repeat('a', 300)]);

    expect(User::sole()->profile_image)->toBeNull();
});

test('akun tanpa email yang bisa dipakai ditolak', function (string $provider, array $data) {
    socialCallback($provider, $data)->assertRedirect(route('login'))->assertSessionHasErrors('social');

    $this->assertGuest();
    expect(User::count())->toBe(0);
})->with([
    'facebook tanpa email' => ['facebook', ['email' => null]],
    'google tanpa email' => ['google', ['email' => null]],
    'google belum terverifikasi' => ['google', ['email_verified' => false]],
]);

// --- Akun yang sudah ada ---

test('akun dikenali lewat ID walau emailnya sudah berbeda', function (string $provider) {
    $user = existingUser(["{$provider}_id" => '1001', 'email' => 'lama@example.com']);

    socialCallback($provider)->assertRedirect(route('home'));

    $this->assertAuthenticatedAs($user);
    expect(User::count())->toBe(1)->and($user->fresh()->email)->toBe('lama@example.com');
})->with(['google', 'facebook']);

test('Google menautkan akun terverifikasi tanpa mengubah password dan fotonya', function () {
    $user = existingUser(['profile_image' => 'avatars/budi.jpg']);

    socialCallback('google')->assertRedirect(route('home'));

    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->google_id)->toBe('1001')
        ->and($user->fresh()->password)->toBe($user->password)
        ->and($user->fresh()->profile_image)->toBe('avatars/budi.jpg');
});

test('akses yang dibuat sebelum email terbukti dicabut saat pemiliknya masuk lewat Google', function (array $attributes) {
    config(['session.driver' => 'database']);
    $user = existingUser(['email_verified_at' => null, 'facebook_id' => '9009', ...$attributes]);
    DB::table('sessions')->insert(['id' => 'sesi-lama', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

    socialCallback('google')->assertRedirect(route('home'));

    $fresh = $user->fresh();
    expect($fresh->password)->toBeNull()
        ->and($fresh->facebook_id)->toBeNull()
        ->and($fresh->google_id)->toBe('1001')
        ->and($fresh->remember_token)->not->toBe($user->remember_token)
        ->and($fresh->hasVerifiedEmail())->toBeTrue()
        ->and(DB::table('sessions')->where('id', 'sesi-lama')->exists())->toBeFalse();
})->with([
    'belum tertaut' => [[]],
    'tertaut ke akun Google lain' => [['google_id' => '9009']],
    'sudah tertaut oleh kode lama' => [['google_id' => '1001']],
]);

test('Google tidak mengganti tautan akun terverifikasi yang sudah ada', function () {
    $user = existingUser(['google_id' => '9009']);

    socialCallback('google')->assertSessionHasErrors('social');

    $this->assertGuest();
    expect($user->fresh()->google_id)->toBe('9009');
});

test('Facebook tidak pernah masuk ke akun lain hanya karena emailnya sama', function (array $attributes) {
    $user = existingUser($attributes);

    socialCallback('facebook')->assertRedirect(route('login'))->assertSessionHasErrors('social');

    $this->assertGuest();
    expect($user->fresh()->facebook_id)->toBeNull();
})->with(['terverifikasi' => [[]], 'belum terverifikasi' => [['email_verified_at' => null]]]);

test('admin tidak bisa masuk lewat login sosial', function (string $provider, array $attributes) {
    $admin = existingUser(['role' => 'admin', ...$attributes]);

    socialCallback($provider)->assertRedirect(route('login'))->assertSessionHasErrors('social');

    $this->assertGuest();
    expect($admin->fresh()->getAttributes())->toBe($admin->getAttributes());
})->with([
    'google lewat email' => ['google', []],
    'google lewat ID' => ['google', ['google_id' => '1001']],
    'facebook lewat ID' => ['facebook', ['facebook_id' => '1001']],
]);

test('foto dari penyedia diperbarui setiap masuk, foto unggahan sendiri tidak', function (string $provider, ?string $current, ?string $new, ?string $expected) {
    $user = existingUser(["{$provider}_id" => '1001', 'profile_image' => $current]);

    socialCallback($provider, ['avatar' => $new])->assertRedirect(route('home'));

    expect($user->fresh()->profile_image)->toBe($expected);
})->with(['google', 'facebook'])->with([
    'alamat lama diganti' => ['https://example.com/lama.jpg', 'https://example.com/baru.jpg', 'https://example.com/baru.jpg'],
    'belum punya foto' => [null, 'https://example.com/baru.jpg', 'https://example.com/baru.jpg'],
    'foto unggahan tetap' => ['avatars/budi.jpg', 'https://example.com/baru.jpg', 'avatars/budi.jpg'],
    'penyedia tanpa foto' => ['https://example.com/lama.jpg', null, 'https://example.com/lama.jpg'],
]);

// --- Kegagalan dan password ---

test('login yang dibatalkan atau gagal kembali ke halaman masuk dengan pesan', function (string $query) {
    $this->get('/auth/google/callback?'.$query)->assertRedirect(route('login'))->assertSessionHasErrors('social');

    $this->assertGuest();
})->with(['dibatalkan' => 'error=access_denied', 'state tidak cocok' => 'code=uji&state=palsu']);

test('pengguna sosial bisa membuat password lewat lupa password', function (bool $verified, ?string $facebookId) {
    $user = existingUser(['password' => null, 'facebook_id' => '1001', 'email_verified_at' => $verified ? now() : null]);

    $this->post('/reset-password', [
        'token' => Password::createToken($user),
        'email' => $user->email,
        'password' => 'sandi-baru-uji',
        'password_confirmation' => 'sandi-baru-uji',
    ])->assertSessionHasNoErrors();

    // Tautan sosial pada email yang belum terbukti bisa jadi milik orang lain, jadi dilepas
    expect(Hash::check('sandi-baru-uji', $user->fresh()->password))->toBeTrue()
        ->and($user->fresh()->facebook_id)->toBe($facebookId);
})->with(['terverifikasi' => [true, '1001'], 'belum terverifikasi' => [false, null]]);
