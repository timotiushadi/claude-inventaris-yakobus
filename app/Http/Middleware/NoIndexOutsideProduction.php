<?php

namespace App\Http\Middleware;

use App\Support\Deploy\SearchIndexing;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Header `X-Robots-Tag: noindex, nofollow` di SEMUA respons selama pengindeksan tidak diizinkan
 * ({@see SearchIndexing::allowed()}: di luar production, DAN di production selama flagnya mati; jalur D, D.3, G-357
 * Q9, diubah D.4b, G-363): situs staging terbuka di internet dan tidak boleh muncul di mesin pencari. Middleware GLOBAL
 * (dipasang lewat `append`), jadi halaman galat dan jalur tanpa grup `web` ikut kena. Header yang sudah
 * dipasang pihak lain (Portal Vendor memasang `noindex` sendiri di middleware terluar) tidak ditimpa.
 *
 * Berkas statis yang dilayani langsung oleh web server tidak melewati aplikasi; yang penting (halaman
 * dan `/robots.txt`) lewat aplikasi.
 */
class NoIndexOutsideProduction
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! SearchIndexing::allowed() && ! $response->headers->has('X-Robots-Tag')) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
