<?php

namespace App\Support\Portal;

use Illuminate\Http\Request;

/**
 * Satu-satunya penentu "permintaan ini milik Portal Vendor" (ADR-0013 butir 12): header keamanan,
 * halaman galat, dan penyaringan lain bertumpu pada jalur ini, bukan pada nama grup rute, supaya
 * 404 tanpa rute, OPTIONS, dan mode perawatan ikut tertangani.
 */
final class PortalPaths
{
    /**
     * Jalur `portal` atau `portal/*`. Huruf besar-kecil diabaikan: `/Portal/masuk` tidak punya rute
     * (rute peka huruf), tetapi galatnya tetap harus berupa halaman portal bergaris header ketat,
     * bukan halaman aplikasi. Jalur diuraikan (`decodedPath()`) lebih dulu supaya `/%70ortal/masuk`
     * dan `/portal%2Fmasuk` tidak lolos dari penyaring.
     */
    public static function matches(Request $request): bool
    {
        $path = strtolower(trim($request->decodedPath(), '/'));

        return $path === 'portal' || str_starts_with($path, 'portal/');
    }
}
