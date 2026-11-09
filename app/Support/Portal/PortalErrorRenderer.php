<?php

namespace App\Support\Portal;

use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Halaman galat Portal Vendor (checkpoint 6.7b, ADR-0013 butir 12, DA-6.7b-12).
 *
 * Dipanggil callback `render` pertama di `bootstrap/app.php` (SEBELUM penangan `errors/403|404`
 * aplikasi) hanya bila `PortalPaths::matches()`. TIDAK pernah memanggil `ErrorPageContext` maupun
 * `$request->user()`: halaman galat portal tidak membawa tenant, peran, pengguna, maupun tautan
 * "kembali". Header keamanan datang dari middleware global `PortalResponseHeaders`.
 */
class PortalErrorRenderer
{
    /** Komponen halaman galat (prop PERSIS `{status}`). */
    public const COMPONENT = 'portal/error';

    /**
     * Respons galat portal untuk pengecualian ini, atau null bila penanganan bawaan yang berlaku
     * (galat validasi, permintaan JSON, dan 500 saat `app.debug` menyala di lokal).
     */
    public function render(Request $request, Throwable $e): ?Response
    {
        // HttpResponseException membawa respons jadi (mis. pengalihan); jangan ditimpa halaman galat.
        if ($e instanceof ValidationException || $e instanceof HttpResponseException || $request->expectsJson()) {
            return null;
        }

        if ($e instanceof HttpExceptionInterface) {
            $response = $this->page($request, $e->getStatusCode());

            foreach ($e->getHeaders() as $name => $value) {
                $response->headers->set($name, $value);
            }

            return $response;
        }

        if (config('app.debug')) {
            return null;
        }

        return $this->page($request, 500);
    }

    /**
     * Halaman galat untuk status tertentu (juga dipakai penolakan HTTP di produksi).
     */
    public function page(Request $request, int $status): Response
    {
        return PortalInertia::render($request, self::COMPONENT, ['status' => $status], $status);
    }
}
