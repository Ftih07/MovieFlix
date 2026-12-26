<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Services\AccountService;
use App\Services\PromoService;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/profile', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Update the user's profile settings.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();

        // 1. Isi data teks. Foto diurus terpisah: formulir mengirim null bila foto tidak diganti,
        //    dan null itu tidak boleh menghapus foto lama.
        $user->fill($request->safe()->except('profile_image'));

        // 2. Simpan foto baru ke storage/app/public/avatars
        $replacedImage = null;

        if ($request->hasFile('profile_image')) {
            $path = $request->file('profile_image')->store('avatars', 'public');

            if (! $path) {
                throw ValidationException::withMessages(['profile_image' => 'Foto gagal disimpan. Coba lagi beberapa saat.']);
            }

            $replacedImage = $user->profile_image;
            $user->profile_image = $path;
        }

        // 3. Reset verifikasi kalau email diganti
        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        // 4. Hapus berkas lama setelah foto baru tercatat, kecuali tautan dari akun sosial
        if ($replacedImage && ! str_starts_with($replacedImage, 'http')) {
            Storage::disk('public')->delete($replacedImage);
        }

        return to_route('profile.edit');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request, AccountService $accounts): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        // Bisa menolak, jadi dijalankan sebelum keluar
        $accounts->close($request->user());

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }

    /**
     * Display the user's loyalty points and history.
     */
    public function points(Request $request, PromoService $promos): Response
    {
        $user = $request->user();
        $promos->expirePoints($user);

        // Ambil riwayat poin, urutkan dari yang terbaru
        $transactions = $user->pointTransactions()->latest()->latest('id')->get();

        return Inertia::render('settings/points', [
            'point_balance' => $user->point_balance ?? 0,
            'transactions' => $transactions,
        ]);
    }
}
