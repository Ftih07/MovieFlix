<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\SocialLoginService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;
use Throwable;

class SocialiteController extends Controller
{
    public function redirect(string $provider): SymfonyRedirectResponse
    {
        $this->ensureEnabled($provider);

        return Socialite::driver($provider)->redirect();
    }

    public function callback(Request $request, string $provider, SocialLoginService $socialLogin): RedirectResponse
    {
        $this->ensureEnabled($provider);

        if ($request->has('error')) {
            return to_route('login')->withErrors(['social' => 'Login dibatalkan.']);
        }

        try {
            $socialUser = Socialite::driver($provider)->user();
        } catch (Throwable $e) {
            // Isi pesannya bisa memuat kode atau token, jadi cukup catat jenis kesalahannya
            Log::warning('Login sosial gagal.', ['provider' => $provider, 'exception' => $e::class]);

            return to_route('login')->withErrors(['social' => 'Login gagal. Silakan coba lagi.']);
        }

        $user = $socialLogin->resolveUser($provider, $socialUser);

        // Email dari Facebook belum terbukti, jadi pengguna baru diverifikasi seperti pendaftar biasa
        if ($user->wasRecentlyCreated && ! $user->hasVerifiedEmail()) {
            event(new Registered($user));
        }

        Auth::login($user);

        return $user->hasVerifiedEmail()
            ? redirect()->intended(route('home'))
            : to_route('verification.notice');
    }

    private function ensureEnabled(string $provider): void
    {
        abort_unless(in_array($provider, SocialLoginService::enabledProviders(), true), 404);
    }
}
