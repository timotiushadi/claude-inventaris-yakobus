<?php

namespace App\Support\Portal;

/**
 * Satu-satunya sumber konfigurasi sesi dan cookie Portal Vendor (checkpoint 6.7b, ADR-0013 butir 9,
 * DA-6.7b-1, DA-6.7b-2, DA-6.7b-15).
 *
 * Konfigurasi ini TIDAK PERNAH ditulis ke `config('session')` aplikasi (`config([...])` per request
 * bocor di Octane atau proses berumur panjang): `PortalSessionManager` memegang salinannya sendiri.
 */
final class PortalConfig
{
    /** Cookie id sesi portal (HttpOnly). */
    public const SESSION_COOKIE = 'portal_session';

    /** Cookie muatan sesi portal (driver `cookie`, terikat id sesi; HttpOnly). */
    public const DATA_COOKIE = 'portal_session_data';

    /** Cookie token CSRF portal (dibaca klien Inertia, jadi TIDAK HttpOnly). */
    public const XSRF_COOKIE = 'portal_xsrf';

    /** Header token CSRF portal; `X-XSRF-TOKEN` dan `X-CSRF-TOKEN` aplikasi sengaja diabaikan. */
    public const XSRF_HEADER = 'X-Portal-Xsrf';

    /** Jalur cookie portal: cookie tidak pernah ikut ke aplikasi internal. */
    public const COOKIE_PATH = '/portal';

    /**
     * Satu-satunya cookie yang boleh dibaca portal; sisanya (sesi aplikasi, `XSRF-TOKEN`,
     * `remember_web_*` milik petugas yang sedang login di peramban yang sama) dibuang sebelum
     * dekripsi, supaya tidak ada data pengguna yang sampai ke halaman vendor (ADR-0013 butir 12).
     *
     * @return list<string>
     */
    public static function allowedCookies(): array
    {
        return [self::SESSION_COOKIE, self::DATA_COOKIE, self::XSRF_COOKIE];
    }

    /**
     * `Secure` selalu benar di produksi, apa pun isi env (DA-6.7b-2). Dihitung per pemanggilan,
     * bukan disimpan statis, supaya penggantian lingkungan di test dan proses berumur panjang
     * tidak membawa nilai basi.
     */
    public static function secureCookie(): bool
    {
        return app()->isProduction() || (bool) config('inventory.portal.secure_cookie', false);
    }

    public static function lifetimeMinutes(): int
    {
        return (int) config('inventory.portal.lifetime_minutes', 720);
    }

    /**
     * Isi `session.*` untuk `PortalSessionManager` (bentuk yang dibaca `SessionManager` dan
     * `StartSession`). Lotre gc 0: driver `cookie` tidak punya penyimpanan server untuk dibersihkan.
     *
     * @return array<string, mixed>
     */
    public static function sessionConfig(): array
    {
        return [
            'driver' => 'cookie',
            'lifetime' => self::lifetimeMinutes(),
            'expire_on_close' => false,
            'encrypt' => false,
            'cookie' => self::SESSION_COOKIE,
            'path' => self::COOKIE_PATH,
            'domain' => null,
            'secure' => self::secureCookie(),
            'http_only' => true,
            'same_site' => 'lax',
            'partitioned' => false,
            'serialization' => 'json',
            'lottery' => [0, 100],
            'block' => false,
        ];
    }

    public static function exchangePerMinute(): int
    {
        return (int) config('inventory.portal.rate_limits.exchange_per_minute', 10);
    }

    public static function exchangePerHour(): int
    {
        return (int) config('inventory.portal.rate_limits.exchange_per_hour', 50);
    }

    public static function pagePerMinute(): int
    {
        return (int) config('inventory.portal.rate_limits.page_per_minute', 120);
    }

    public static function photoPerMinute(): int
    {
        return (int) config('inventory.portal.rate_limits.photo_per_minute', 300);
    }
}
