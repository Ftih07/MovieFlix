<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EmailVerificationPromptController extends Controller
{
    /**
     * Show the email verification prompt page.
     */
    public function __invoke(Request $request): Response|RedirectResponse
    {
        $status = $request->session()->get('status');
        // Hasil dari tautan di email; ditampilkan sekali, termasuk untuk akun yang sudah terverifikasi
        $hasResult = in_array($status, ['verified', 'verification-wrong-account'], true);

        if ($request->user()->hasVerifiedEmail() && ! $hasResult) {
            return redirect()->intended(route('home', absolute: false));
        }

        return Inertia::render('auth/verify-email', [
            'status' => $status,
            'email' => $request->user()->email,
            'continueUrl' => $status === 'verified' ? $request->session()->pull('url.intended', route('home')) : null,
        ]);
    }
}
