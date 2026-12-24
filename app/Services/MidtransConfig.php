<?php

namespace App\Services;

use Midtrans\Config;

/** Satu-satunya tempat pengaturan Midtrans dibaca, supaya server dan browser selalu memakai mode yang sama. */
class MidtransConfig
{
    /** Pasang kunci dan mode ke pustaka Midtrans sebelum memanggil API-nya. */
    public static function apply(): void
    {
        Config::$serverKey = config('services.midtrans.server_key');
        Config::$isProduction = config('services.midtrans.is_production');
        Config::$isSanitized = true;
        Config::$is3ds = true;
    }

    /**
     * Props untuk halaman yang membuka popup Snap. Kunci klien memang untuk browser; kunci server tidak boleh ikut.
     *
     * @return array{midtransClientKey: string|null, midtransSnapUrl: string}
     */
    public static function pageProps(): array
    {
        $host = config('services.midtrans.is_production') ? 'app.midtrans.com' : 'app.sandbox.midtrans.com';

        return [
            'midtransClientKey' => config('services.midtrans.client_key'),
            'midtransSnapUrl' => "https://{$host}/snap/snap.js",
        ];
    }
}
