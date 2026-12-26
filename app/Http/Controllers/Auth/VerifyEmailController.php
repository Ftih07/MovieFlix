<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class VerifyEmailController extends Controller
{
    /**
     * Tautan dari email. Hanya berlaku untuk akun yang sedang masuk, supaya tautan yang tertekan
     * tidak memverifikasi akun yang didaftarkan orang lain dengan email itu.
     *
     * Hasilnya, termasuk kegagalannya, dijelaskan di halaman verifikasi.
     */
    public function __invoke(Request $request, string $id, string $hash): RedirectResponse
    {
        $user = $request->user();

        $status = match (true) {
            (string) $user->getKey() !== $id => 'verification-wrong-account',
            $user->hasVerifiedEmail() => 'verified',
            // Hash tidak cocok berarti emailnya sudah diganti sejak tautan ini dikirim
            ! $request->hasValidSignature() || ! hash_equals(sha1($user->getEmailForVerification()), $hash) => 'verification-link-expired',
            default => 'verified',
        };

        if ($status === 'verified' && ! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
            event(new Verified($user));
        }

        return redirect()->route('verification.notice')->with('status', $status);
    }
}
