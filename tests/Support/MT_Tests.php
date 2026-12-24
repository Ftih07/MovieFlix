<?php

namespace Midtrans;

/**
 * Pengganti HTTP untuk Midtrans di test. ApiRequestor memakai kelas ini bila tersedia,
 * jadi tidak ada panggilan jaringan dan isi permintaannya bisa diperiksa.
 */
class MT_Tests
{
    public static bool $stubHttp = false;

    public static string $stubHttpResponse = '';

    public static int $stubHttpStatus = 201;

    /** @var array<string, mixed>|null */
    public static ?array $lastHttpRequest = null;

    public static function fakeSnapToken(string $token = 'token-uji'): void
    {
        self::$stubHttp = true;
        self::$stubHttpStatus = 201;
        self::$stubHttpResponse = (string) json_encode(['token' => $token]);
        self::$lastHttpRequest = null;
    }

    public static function reset(): void
    {
        self::$stubHttp = false;
        self::$lastHttpRequest = null;
    }
}
