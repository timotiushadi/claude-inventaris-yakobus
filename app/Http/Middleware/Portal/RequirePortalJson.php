<?php

namespace App\Http\Middleware\Portal;

use App\Support\Portal\PortalJsonError;
use App\Support\Portal\PortalRequest;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rute tulis Portal Vendor hanya melayani klien JSON (checkpoint 6.8b, DA-6.8-11, M4; alias `portal.json`).
 *
 * Permintaan tanpa `Accept: application/json`, atau kunjungan Inertia (`X-Inertia`), dijawab 406 `not_acceptable` SEBELUM
 * handler: tanpa ini galat validasi/penulis akan dijawab pengalihan `back()` yang membawa input lama ke cookie sesi portal.
 * Dipasang SESUDAH `throttle` supaya permintaan ditolak pun tetap terhitung batas laju.
 */
class RequirePortalJson
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! PortalRequest::wantsJson($request)) {
            return PortalJsonError::response(PortalJsonError::NOT_ACCEPTABLE);
        }

        return $next($request);
    }
}
