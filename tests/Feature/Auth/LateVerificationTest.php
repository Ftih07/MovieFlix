<?php

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->user = User::factory()->unverified()->create(['email' => 'baru@contoh.test', 'password' => 'Rahasia-Uji-1']);
});

function verificationLink(User $user): string
{
    return URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), ['id' => $user->id, 'hash' => sha1($user->email)]);
}

function signInWithPassword(string $password = 'Rahasia-Uji-1')
{
    return test()->post('/login', ['email' => 'baru@contoh.test', 'password' => $password]);
}

/** Halaman verifikasi menampilkan keadaan ini. */
function expectVerifyPage(string $status): void
{
    test()->get('/verify-email')->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('auth/verify-email', false)->where('status', $status)->etc());
}

test('akun yang belum diverifikasi bisa masuk lagi dan diarahkan ke halaman verifikasi', function () {
    signInWithPassword()->assertRedirect('/verify-email');
    $this->assertAuthenticatedAs($this->user);

    Notification::fake();
    $this->post('/email/verification-notification')->assertSessionHas('status', 'verification-link-sent');
    Notification::assertSentTo($this->user, VerifyEmail::class);
});

test('password yang salah tetap ditolak', function () {
    signInWithPassword('salah')->assertSessionHasErrors('email');
    $this->assertGuest();
});

test('tautan yang dibuka di browser lain berlaku setelah masuk', function () {
    $link = verificationLink($this->user);

    $this->get($link)->assertRedirect('/login');
    expect($this->user->fresh()->hasVerifiedEmail())->toBeFalse();
    $this->get('/login');
    signInWithPassword()->assertRedirect($link);
    $this->get($link)->assertRedirect('/verify-email');

    expect($this->user->fresh()->hasVerifiedEmail())->toBeTrue();
    expectVerifyPage('verified');
});

test('tautan yang sudah lewat waktu menawarkan email baru', function () {
    $link = verificationLink($this->user);
    $this->travel(61)->minutes();

    $this->actingAs($this->user)->get($link)->assertRedirect('/verify-email');

    expect($this->user->fresh()->hasVerifiedEmail())->toBeFalse();
    expectVerifyPage('verification-link-expired');
});

test('tautan yang diubah tidak memverifikasi', function () {
    $this->actingAs($this->user)->get(verificationLink($this->user).'x')->assertRedirect('/verify-email');

    expect($this->user->fresh()->hasVerifiedEmail())->toBeFalse();
});

test('tautan milik akun lain tidak memverifikasi siapa pun dan penyebabnya dijelaskan', function () {
    $other = User::factory()->unverified()->create();

    $this->actingAs($other)->get(verificationLink($this->user))->assertRedirect('/verify-email');

    expect($this->user->fresh()->hasVerifiedEmail())->toBeFalse()->and($other->fresh()->hasVerifiedEmail())->toBeFalse();
    expectVerifyPage('verification-wrong-account');

    // Juga bila akun yang sedang dipakai sudah terverifikasi
    $this->actingAs(User::factory()->create())->get(verificationLink($this->user));
    expectVerifyPage('verification-wrong-account');
});

test('tautan yang ditekan dua kali tetap dinyatakan berhasil', function () {
    $link = verificationLink($this->user);
    $this->actingAs($this->user)->get($link);
    $this->travel(2)->hours();

    $this->get($link)->assertRedirect('/verify-email');
    expectVerifyPage('verified');
});

test('setelah verifikasi, penonton bisa lanjut ke halaman yang tadi dibuka', function () {
    $this->withSession(['url.intended' => url('/movies?date=2026-12-28')]);
    signInWithPassword()->assertRedirect('/verify-email');

    $this->get(verificationLink($this->user));
    $this->get('/verify-email')->assertInertia(fn (AssertableInertia $page) => $page->where('continueUrl', url('/movies?date=2026-12-28'))->etc());

    // Dibuka lagi tanpa pesan baru: tidak ada yang perlu diverifikasi
    $this->get('/verify-email')->assertRedirect('/');
});
