<?php

namespace App\Support\Portal;

use Illuminate\Http\Request;
use stdClass;

/**
 * Predikat dan pembaca permintaan Portal Vendor (checkpoint 6.8b, DA-6.8b-3, m5).
 *
 * `wantsJson()` SATU sumber untuk cabang JSON `ValidatePortalSession`, {@see PortalErrorRenderer}, dan `RequirePortalJson`:
 * `Request::expectsJson()` salah di sini karena permintaan Inertia (header `X-Inertia`) juga membawa `Accept` yang
 * bisa diartikan JSON; halaman portal tetap harus dijawab HTML/Inertia, bukan JSON polos.
 */
final class PortalRequest
{
    /**
     * Klien meminta JSON polos (`Accept: application/json`) dan BUKAN kunjungan Inertia.
     */
    public static function wantsJson(Request $request): bool
    {
        return $request->wantsJson() && ! $request->headers->has('X-Inertia');
    }

    /**
     * Badan JSON sebagai larik asosiatif, atau null bila badan bukan objek JSON (kosong, rusak, daftar, skalar). Objek kosong
     * `{}` sah dan menghasilkan larik kosong. Dibaca lewat `$request->json()->all()` (bukan `input()`, yang menggabung query string).
     *
     * @return array<string, mixed>|null
     */
    public static function jsonObject(Request $request): ?array
    {
        $content = $request->getContent();

        if ($content === '' || ! (json_decode($content) instanceof stdClass)) {
            return null;
        }

        return $request->json()->all();
    }
}
