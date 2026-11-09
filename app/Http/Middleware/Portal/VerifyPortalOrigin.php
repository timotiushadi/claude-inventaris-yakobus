<?php

namespace App\Http\Middleware\Portal;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Pemeriksa asal POST penukaran token (checkpoint 6.7b, ADR-0013 butir 9, DA-6.7b-3). Penukaran dibebaskan dari token CSRF
 * (belum ada sesi), jadi asal permintaan yang menjadi penjaganya. Diterima bila `Sec-Fetch-Site: same-origin`, ATAU bila
 * `Sec-Fetch-Site` tidak ada dan `Origin` sama persis dengan skema+host permintaan. Selain itu 403 halaman galat portal:
 * `Origin: null` (akibat `Referrer-Policy: no-referrer`, F8), `same-site`, `cross-site`, `none`, atau kedua header absen.
 * Peramban tanpa `Sec-Fetch-Site` (mis. iOS di bawah 16.4) ditolak dan halaman 403 menyarankan memperbarui peramban (Q4 a).
 */
class VerifyPortalOrigin
{
    public function handle(Request $request, Closure $next): Response
    {
        $site = $request->header('Sec-Fetch-Site');
        $origin = $request->header('Origin');

        $allowed = $site === 'same-origin'
            || ($site === null && is_string($origin) && $origin !== '' && hash_equals($request->getSchemeAndHttpHost(), $origin));

        if (! $allowed) {
            throw new HttpException(403, 'Asal permintaan tidak sah.');
        }

        return $next($request);
    }
}
