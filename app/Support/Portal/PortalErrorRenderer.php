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
     * Respons galat portal untuk pengecualian ini, atau null bila penanganan bawaan yang berlaku: `HttpResponseException` (pengecualian
     * sadar yang membawa respons jadi; tidak ada kode portal yang melemparnya) dan 500 HTML saat `app.debug` menyala.
     *
     * Permintaan JSON ({@see PortalRequest::wantsJson()}) SELALU dijawab JSON `{reason}` sesuai tabel kontrak (tidak pernah
     * null, tidak pernah pengalihan, tidak pernah teks `ui`). `ValidationException` (jaring pengaman, mis. dari pengecualian
     * domain yang merender dirinya sendiri sebelum callback ini, M2) dijawab 422 `invalid` tanpa `errors` / halaman 400:
     * tidak pernah `back()` dengan input lama, yang akan masuk ke cookie sesi portal.
     */
    public function render(Request $request, Throwable $e): ?Response
    {
        // HttpResponseException membawa respons jadi (mis. pengalihan); jangan ditimpa halaman galat.
        if ($e instanceof HttpResponseException) {
            return null;
        }

        $json = PortalRequest::wantsJson($request);

        if ($e instanceof ValidationException) {
            return $json ? PortalJsonError::response('invalid', status: 422) : $this->page($request, 400);
        }

        if ($e instanceof HttpExceptionInterface) {
            $status = $e->getStatusCode();
            $response = $json
                ? PortalJsonError::response(PortalJsonError::reasonForStatus($status), status: $status)
                : $this->page($request, $status);

            foreach ($e->getHeaders() as $name => $value) {
                $response->headers->set($name, $value);
            }

            return $response;
        }

        if ($json) {
            return PortalJsonError::response(PortalJsonError::SERVER_ERROR);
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
