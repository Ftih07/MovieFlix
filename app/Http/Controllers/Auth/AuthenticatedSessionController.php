<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\PreviousPage;
use App\Services\SocialLoginService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    /**
     * Show the login page.
     */
    public function create(Request $request): Response
    {
        PreviousPage::rememberForLogin($request);

        return Inertia::render('auth/login', [
            'canResetPassword' => Route::has('password.request'),
            'status' => $request->session()->get('status'),
            'socialProviders' => SocialLoginService::enabledProviders(),
        ]);
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $request->session()->regenerate();

        // Yang belum terverifikasi tetap boleh masuk: tautan di emailnya dan tombol kirim ulang butuh akun yang sudah masuk
        if (! $request->user()->hasVerifiedEmail() && ! $this->cameFromVerificationLink($request)) {
            return redirect()->route('verification.notice');
        }

        return redirect()->intended(route('home', absolute: false));
    }

    private function cameFromVerificationLink(Request $request): bool
    {
        return str_starts_with((string) $request->session()->get('url.intended'), url('/verify-email').'/');
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $nextPage = PreviousPage::afterLogout($request);

        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect($nextPage);
    }
}
