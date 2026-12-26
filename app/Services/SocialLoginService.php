<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Contracts\User as SocialUser;

/** Aturan masuk lewat Google dan Facebook. */
class SocialLoginService
{
    public const PROVIDERS = ['google', 'facebook'];

    /**
     * Penyedia yang kuncinya lengkap di .env. Yang lain tidak punya tombol dan rutenya 404.
     *
     * @return array<int, string>
     */
    public static function enabledProviders(): array
    {
        return array_values(array_filter(self::PROVIDERS, fn (string $provider) => filled(config("services.{$provider}.client_id"))
            && filled(config("services.{$provider}.client_secret"))));
    }

    /**
     * Cari atau buat akun untuk pengguna yang sudah disahkan penyedianya.
     *
     * @throws ValidationException bila akun itu tidak boleh masuk lewat jalur ini
     */
    public function resolveUser(string $provider, SocialUser $socialUser): User
    {
        $idColumn = "{$provider}_id";
        $id = (string) $socialUser->getId();
        $email = Str::lower(trim((string) $socialUser->getEmail()));
        $emailProven = $email !== '' && $this->emailIsProven($provider, $socialUser);

        if ($id === '') {
            $this->reject('Login gagal. Silakan coba lagi.');
        }

        return DB::transaction(function () use ($idColumn, $id, $email, $emailProven, $socialUser, $provider) {
            // ID tidak pernah berubah, sedangkan email bisa; karena itu ID dicek lebih dulu
            $user = User::where($idColumn, $id)->lockForUpdate()->first();

            if (! $user && $email !== '' && $user = User::where('email', $email)->lockForUpdate()->first()) {
                if (! $emailProven) {
                    $this->reject('Email ini sudah terdaftar. Masuk dengan password, atau pakai "Forgot password".');
                }

                if ($user->hasVerifiedEmail() && $user->{$idColumn}) {
                    $this->reject('Email ini sudah tertaut ke akun lain. Masuk dengan password, atau pakai "Forgot password".');
                }
            }

            if (! $user) {
                return $this->createUser($idColumn, $id, $email, $emailProven, $socialUser, $provider);
            }

            // Sama seperti form login: admin hanya masuk lewat /admin/login
            if ($user->role === 'admin') {
                $this->reject('Akun ini tidak bisa masuk lewat Google atau Facebook.');
            }

            // Pemilik email baru terbukti sekarang; siapa pun yang membuat akses sebelumnya bisa jadi orang lain
            if ($emailProven && ! $user->hasVerifiedEmail() && Str::lower($user->email) === $email) {
                $user->revokeAccess();
                $user->forceFill(['password' => null, 'email_verified_at' => now()]);
            }

            // Alamat foto dari penyedia bisa kedaluwarsa, jadi diperbarui setiap masuk. Foto unggahan sendiri tidak ditimpa.
            $hasUploadedPhoto = $user->profile_image && ! str_starts_with($user->profile_image, 'http');

            $user->forceFill([
                $idColumn => $id,
                'profile_image' => $hasUploadedPhoto ? $user->profile_image : ($this->avatar($socialUser) ?? $user->profile_image),
            ])->save();

            return $user;
        });
    }

    private function createUser(string $idColumn, string $id, string $email, bool $emailProven, SocialUser $socialUser, string $provider): User
    {
        if ($email === '' || ($provider === 'google' && ! $emailProven)) {
            $this->reject('Akun ini tidak membagikan email yang bisa dipakai. Silakan daftar dengan email dan password.');
        }

        $user = new User;
        $user->forceFill([
            'name' => Str::limit($socialUser->getName() ?: Str::before($email, '@'), 255, ''),
            'email' => $email,
            $idColumn => $id,
            'role' => 'customer',
            'profile_image' => $this->avatar($socialUser),
            'email_verified_at' => $emailProven ? now() : null,
        ])->save();

        return $user;
    }

    /** Hanya Google yang menyatakan email sudah terverifikasi. Email dari Facebook harus dibuktikan sendiri. */
    private function emailIsProven(string $provider, SocialUser $socialUser): bool
    {
        return $provider === 'google'
            && filter_var($socialUser->getRaw()['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    /** Alamat foto dari penyedia bisa lebih panjang daripada kolomnya. */
    private function avatar(SocialUser $socialUser): ?string
    {
        $url = $socialUser->getAvatar();

        return $url && strlen($url) <= 255 ? $url : null;
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['social' => $message])->redirectTo(route('login'));
    }
}
