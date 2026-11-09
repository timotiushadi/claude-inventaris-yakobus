<?php

namespace App\Http\Middleware\Portal;

use App\Support\Portal\PortalInertia;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pendamping protokol Inertia untuk Portal Vendor (checkpoint 6.7b, ADR-0013 butir 12).
 *
 * BUKAN turunan `Inertia\Middleware`: middleware itu memanggil `Inertia::share()` dan
 * `Inertia::setRootView()` pada `ResponseFactory` singleton (F1) dan akan membawa prop aplikasi
 * ke portal. Di sini hanya dua hal: header `Vary: X-Inertia` dan jawaban 409 (muat ulang penuh)
 * bagi permintaan Inertia GET yang membawa versi aset basi. Prop bersama dan root view dibangun
 * `PortalInertia`, per objek respons.
 */
class HandlePortalInertiaRequests
{
    public function handle(Request $request, Closure $next): Response
    {
        $isInertia = $request->header('X-Inertia') !== null;

        if ($isInertia
            && $request->isMethod('GET')
            && (string) $request->header('X-Inertia-Version', '') !== PortalInertia::version()) {
            return response('', 409, [
                'X-Inertia-Location' => $request->fullUrl(),
                'X-Inertia-Version' => PortalInertia::version(),
                'Vary' => 'X-Inertia',
            ]);
        }

        $response = $next($request);
        $response->headers->set('Vary', 'X-Inertia');

        // Pengalihan sesudah PUT/PATCH/DELETE harus 303 agar peramban mengirim GET (perilaku Inertia).
        if ($isInertia && $response->getStatusCode() === 302 && in_array($request->method(), ['PUT', 'PATCH', 'DELETE'], true)) {
            $response->setStatusCode(303);
        }

        return $response;
    }
}
