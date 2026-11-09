<?php

namespace App\Http\Middleware\Portal;

use App\Support\Portal\PortalConfig;
use Closure;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Http\Request;
use Illuminate\Support\InteractsWithTime;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Pemeriksa CSRF Portal Vendor (checkpoint 6.7b, ADR-0013 butir 9, DA-6.7b-15).
 *
 * Kelas BERDIRI SENDIRI, bukan subkelas `PreventRequestForgery` (F2): kelas aplikasi meloloskan
 * permintaan tanpa token bila `Sec-Fetch-Site: same-origin` dan meloloskan SEMUA permintaan saat
 * unit test, dan properti statisnya (`$neverVerify`) dipakai bersama. Di sini TIDAK ada jalan
 * pintas keduanya. Token hanya dari `_token` atau header `X-Portal-Xsrf` (cookie `portal_xsrf`,
 * didekripsi seperti pola Laravel); `X-XSRF-TOKEN` dan `X-CSRF-TOKEN` aplikasi DIABAIKAN.
 */
class VerifyPortalCsrfToken
{
    use InteractsWithTime;

    public function __construct(private readonly Encrypter $encrypter) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->isReading($request) && ! $this->tokensMatch($request)) {
            throw new HttpException(419, 'CSRF token mismatch.');
        }

        $response = $next($request);

        if ($response instanceof Responsable) {
            $response = $response->toResponse($request);
        }

        $response->headers->setCookie($this->newCookie($request));

        return $response;
    }

    private function isReading(Request $request): bool
    {
        return in_array($request->method(), ['HEAD', 'GET', 'OPTIONS'], true);
    }

    private function tokensMatch(Request $request): bool
    {
        $expected = $request->session()->token();
        $given = $this->tokenFromRequest($request);

        return $expected !== '' && is_string($given) && hash_equals($expected, $given);
    }

    private function tokenFromRequest(Request $request): ?string
    {
        $token = $request->input('_token');

        if (is_string($token) && $token !== '') {
            return $token;
        }

        $header = $request->header(PortalConfig::XSRF_HEADER);

        if (! is_string($header) || $header === '') {
            return null;
        }

        try {
            return CookieValuePrefix::remove($this->encrypter->decrypt($header, EncryptCookies::serialized(PortalConfig::XSRF_COOKIE)));
        } catch (DecryptException) {
            return null;
        }
    }

    private function newCookie(Request $request): Cookie
    {
        return new Cookie(
            PortalConfig::XSRF_COOKIE,
            $request->session()->token(),
            $this->availableAt(60 * PortalConfig::lifetimeMinutes()),
            PortalConfig::COOKIE_PATH,
            null,
            PortalConfig::secureCookie(),
            false,
            false,
            'lax',
        );
    }
}
