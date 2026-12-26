<?php

namespace App\Services;

use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Auth\Middleware\RedirectIfAuthenticated;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** Mengembalikan penonton ke halaman asalnya setelah masuk atau keluar. Hanya menerima halaman situs ini. */
class PreviousPage
{
    /** Penanda satu permintaan: pengguna baru saja dialihkan ke halaman masuk oleh halaman yang wajib login. */
    public const LOGIN_REQUIRED = 'login_required';

    /** Ingat halaman asal saat halaman masuk atau daftar dibuka. */
    public static function rememberForLogin(Request $request): void
    {
        // Halaman yang wajib login sudah dicatat Laravel sebagai tujuan
        if ($request->session()->has(self::LOGIN_REQUIRED)) {
            return;
        }

        // Halaman masuk, daftar, dan lupa password bukan tujuan; tujuan sebelumnya tetap berlaku
        if ($path = self::path($request, except: RedirectIfAuthenticated::class)) {
            redirect()->setIntendedUrl(url($path));
        }
    }

    /** Halaman yang masih bisa dibuka setelah keluar; selain itu beranda. */
    public static function afterLogout(Request $request): string
    {
        return self::path($request, except: Authenticate::class) ?? '/';
    }

    /**
     * @param  class-string  $except  Halaman dengan middleware ini tidak dipakai
     */
    private static function path(Request $request, string $except): ?string
    {
        $referer = (string) $request->headers->get('referer');
        $root = $request->root();

        if (! str_starts_with($referer, $root.'/')) {
            return null;
        }

        $path = Str::before(substr($referer, strlen($root)), '#');

        // "//situs-lain" dibaca browser sebagai alamat situs lain
        if (str_starts_with($path, '//') || str_contains($path, '\\') || preg_match('#^/admin(/|\?|$)#', $path)) {
            return null;
        }

        try {
            $route = Route::getRoutes()->match(Request::create($path));
        } catch (HttpExceptionInterface) {
            return null;
        }

        $excluded = collect(Route::gatherRouteMiddleware($route))
            ->contains(fn ($middleware) => is_string($middleware) && is_a(Str::before($middleware, ':'), $except, true));

        return $excluded ? null : $path;
    }
}
