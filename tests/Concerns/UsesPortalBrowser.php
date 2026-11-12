<?php

namespace Tests\Concerns;

use App\Http\Middleware\Portal\ValidatePortalSession;
use App\Support\Portal\PortalInertia;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Peramban tiruan untuk test Portal Vendor (checkpoint 6.7b, katalog "Konvensi").
 *
 * - Toples cookie menghormati `Path` dan kedaluwarsa: cookie aplikasi (`Path=/`) ikut terkirim ke
 *   `/portal`, cookie portal (`Path=/portal`) tidak ikut ke aplikasi.
 * - Nilai cookie respons dikirim ulang APA ADANYA (terenkripsi), jadi enkripsi dan penyaringan
 *   cookie portal ikut teruji.
 * - Permintaan non-baca otomatis membawa `Sec-Fetch-Site: same-origin` (nilai null = header
 *   dihilangkan); `REMOTE_ADDR` dapat diatur lewat `$server`.
 * - TIDAK memanggil `forgetScopedInstances()` maupun mengganti aplikasi di antara permintaan,
 *   supaya keadaan basi antar permintaan (F3) ikut teruji.
 *
 * Test yang memakai trait ini harus ber-`RefreshDatabase` bila menyentuh basis data.
 */
trait UsesPortalBrowser
{
    /** @var array<string, Cookie> kunci `path|name` */
    protected array $browserJar = [];

    protected function resetBrowser(): void
    {
        $this->browserJar = [];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string|null>  $headers
     * @param  array<string, mixed>  $server
     */
    protected function browse(string $method, string $uri, array $data = [], array $headers = [], array $server = []): TestResponse
    {
        $path = (string) (parse_url($uri, PHP_URL_PATH) ?: '/');

        if (! in_array($method, ['GET', 'HEAD', 'OPTIONS'], true) && ! array_key_exists('Sec-Fetch-Site', $headers)) {
            $headers['Sec-Fetch-Site'] = 'same-origin';
        }

        $headers = array_filter($headers, fn (?string $value): bool => $value !== null);

        $response = $this->call(
            $method,
            $uri,
            $data,
            $this->cookiesFor($path),
            [],
            array_replace($this->transformHeadersToServerVars($headers), $server),
        );

        $this->absorbCookies($response);

        return $response;
    }

    /**
     * @param  array<string, string|null>  $headers
     * @param  array<string, mixed>  $server
     */
    protected function browseGet(string $uri, array $headers = [], array $server = []): TestResponse
    {
        return $this->browse('GET', $uri, [], $headers, $server);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string|null>  $headers
     * @param  array<string, mixed>  $server
     */
    protected function browsePost(string $uri, array $data = [], array $headers = [], array $server = []): TestResponse
    {
        return $this->browse('POST', $uri, $data, $headers, $server);
    }

    /**
     * Header klien JSON portal: `Accept: application/json` dan `X-Portal-Xsrf` berisi cookie `portal_xsrf` APA ADANYA
     * (terenkripsi, seperti klien sungguhan membacanya dari `document.cookie`). Nilai null pada `$headers` MENGHILANGKAN header itu.
     *
     * @param  array<string, string|null>  $headers
     * @return array<string, string|null>
     */
    protected function portalJsonHeaders(array $headers): array
    {
        $defaults = ['Accept' => 'application/json'];
        $xsrf = $this->browserCookieValue('portal_xsrf');

        if ($xsrf !== null) {
            $defaults['X-Portal-Xsrf'] = $xsrf;
        }

        return array_replace($defaults, $headers);
    }

    /**
     * Permintaan JSON ala klien portal (badan `application/json`; tanpa `Sec-Fetch-Site` kecuali diminta, supaya terbukti tidak
     * dipakai sebagai pengganti token). Badan mentah dapat diberikan lewat `$rawBody` (mis. badan bukan objek).
     *
     * @param  array<string, mixed>|list<mixed>  $data
     * @param  array<string, string|null>  $headers
     * @param  array<string, mixed>  $server
     */
    protected function browseJson(string $method, string $uri, array $data = [], array $headers = [], array $server = [], ?string $rawBody = null): TestResponse
    {
        $path = (string) (parse_url($uri, PHP_URL_PATH) ?: '/');
        $headers = array_filter($this->portalJsonHeaders($headers), fn (?string $value): bool => $value !== null);

        $response = $this->call(
            $method,
            $uri,
            [],
            $this->cookiesFor($path),
            [],
            array_replace($this->transformHeadersToServerVars($headers), ['CONTENT_TYPE' => 'application/json'], $server),
            $rawBody ?? json_encode($data, JSON_THROW_ON_ERROR),
        );

        $this->absorbCookies($response);

        return $response;
    }

    /**
     * Permintaan multipart ala klien portal (unggah foto): isian biasa di `$fields`, berkas di `$files`.
     *
     * @param  array<string, mixed>  $fields
     * @param  array<string, mixed>  $files
     * @param  array<string, string|null>  $headers
     * @param  array<string, mixed>  $server
     */
    protected function browseUpload(string $uri, array $fields = [], array $files = [], array $headers = [], array $server = []): TestResponse
    {
        $path = (string) (parse_url($uri, PHP_URL_PATH) ?: '/');
        $headers = array_filter($this->portalJsonHeaders($headers), fn (?string $value): bool => $value !== null);

        $response = $this->call(
            'POST',
            $uri,
            $fields,
            $this->cookiesFor($path),
            $files,
            array_replace($this->transformHeadersToServerVars($headers), $server),
        );

        $this->absorbCookies($response);

        return $response;
    }

    /**
     * Nilai mentah (terenkripsi) cookie di toples untuk jalur permintaan tertentu, atau null.
     */
    protected function browserCookieValue(string $name, string $path = '/portal'): ?string
    {
        return $this->cookiesFor($path)[$name] ?? null;
    }

    /**
     * Cookie (objek Symfony) milik toples berdasarkan nama dan jalur cookie.
     */
    protected function browserCookie(string $name, string $cookiePath): ?Cookie
    {
        return $this->browserJar["{$cookiePath}|{$name}"] ?? null;
    }

    /**
     * Pasang cookie langsung ke toples (mis. memalsukan muatan sesi di test).
     */
    protected function browserSetCookie(string $name, string $value, string $cookiePath = '/portal'): void
    {
        $this->browserJar["{$cookiePath}|{$name}"] = new Cookie($name, $value, 0, $cookiePath);
    }

    /**
     * @return array<string, string>
     */
    protected function cookiesFor(string $requestPath): array
    {
        $now = Carbon::now()->getTimestamp();
        $cookies = [];

        foreach ($this->browserJar as $cookie) {
            $expires = $cookie->getExpiresTime();
            $cookiePath = $cookie->getPath();
            $applies = $cookiePath === '/'
                || $requestPath === $cookiePath
                || str_starts_with($requestPath, rtrim($cookiePath, '/').'/');

            if ($applies && ($expires === 0 || $expires > $now)) {
                $cookies[$cookie->getName()] = (string) $cookie->getValue();
            }
        }

        return $cookies;
    }

    protected function absorbCookies(TestResponse $response): void
    {
        $now = Carbon::now()->getTimestamp();

        foreach ($response->baseResponse->headers->getCookies() as $cookie) {
            $key = $cookie->getPath().'|'.$cookie->getName();

            if ($cookie->getExpiresTime() !== 0 && $cookie->getExpiresTime() <= $now) {
                unset($this->browserJar[$key]);

                continue;
            }

            $this->browserJar[$key] = $cookie;
        }
    }

    /**
     * Keenam header keamanan portal persis seperti ADR-0013 butir 11 / rencana §2.10, dengan nonce
     * 40 karakter alfanumerik; mengembalikan nonce yang dipakai.
     */
    protected function assertPortalSecurityHeaders(TestResponse $response): string
    {
        $headers = $response->headers;

        $this->assertSame('no-referrer', $headers->get('Referrer-Policy'));
        $this->assertSame('no-store, private', $headers->get('Cache-Control'));
        $this->assertSame('DENY', $headers->get('X-Frame-Options'));
        $this->assertSame('nosniff', $headers->get('X-Content-Type-Options'));
        $this->assertSame('noindex', $headers->get('X-Robots-Tag'));

        $csp = (string) $headers->get('Content-Security-Policy');
        $this->assertSame(1, preg_match("/^default-src 'self'; script-src 'self' 'nonce-([A-Za-z0-9]{40})'; style-src 'self' 'nonce-([A-Za-z0-9]{40})'; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'; object-src 'none'$/", $csp, $m), "CSP tidak sesuai: {$csp}");
        $this->assertSame($m[1], $m[2]);

        return $m[1];
    }

    /**
     * Objek halaman Inertia (`component`, `props`, ...) dari respons: JSON Inertia, atau data
     * `<script data-page type="application/json">` pada HTML root view.
     *
     * @return array{component: string, props: array<string, mixed>, version?: string, url?: string}
     */
    protected function portalPage(TestResponse $response): array
    {
        if ($response->headers->get('X-Inertia') === 'true') {
            return $response->json();
        }

        $this->assertSame(1, preg_match('/<script data-page="app" type="application\/json">(.*?)<\/script>/s', (string) $response->getContent(), $m), 'Respons bukan halaman Inertia.');

        return json_decode($m[1], true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * Rute uji di grup `portal.session` (didaftarkan per test; hilang bersama aplikasi test):
     *
     * - `GET portal/_t/ping`   menulis satu kunci ke sesi portal dan mengembalikan JSON;
     * - `POST portal/_t/ping`  mengembalikan JSON `{ok}` (melewati pemeriksaan CSRF portal);
     * - `GET portal/_t/token`  mengembalikan token CSRF sesi portal;
     * - `GET portal/_t/session` mengembalikan seluruh isi sesi portal;
     * - `GET portal/_t/page`   halaman portal/entry lewat PortalInertia dengan prop uji;
     * - `GET portal/_t/boom`   melempar RuntimeException;
     * - `GET portal/_t/who`    mengembalikan `auth()->id()` (harus selalu null di portal).
     */
    protected function registerPortalProbeRoutes(): void
    {
        Route::middleware('portal.session')->withoutMiddleware(ValidatePortalSession::class)->group(function (): void {
            Route::get('portal/_t/ping', function (Request $request) {
                $request->session()->put('probe', 'ada');

                return response()->json(['ok' => true]);
            });
            Route::post('portal/_t/ping', fn () => response()->json(['ok' => true]));
            Route::get('portal/_t/token', fn (Request $request) => response()->json(['token' => $request->session()->token()]));
            Route::get('portal/_t/session', fn (Request $request) => response()->json($request->session()->all()));
            Route::get('portal/_t/page', fn (Request $request) => PortalInertia::render($request, 'portal/error', ['status' => 200]));
            Route::get('portal/_t/boom', function (): never {
                throw new RuntimeException('Galat uji portal.');
            });
            Route::get('portal/_t/who', fn () => response()->json(['id' => auth()->id()]));
            // Menulis tiga kunci sesi portal dari query (memalsukan muatan lewat jalur sesi portal yang SAMA).
            Route::get('portal/_t/forge', function (Request $request) {
                $request->session()->put('portal.work_session_id', $request->query('ws'));
                $request->session()->put('portal.tenant_id', $request->query('tenant'));
                $request->session()->put('portal.token_hash', $request->query('hash'));

                return response()->json(['ok' => true]);
            });
            Route::get('portal/_t/limited', fn () => response()->json(['ok' => true]))->middleware('throttle:1,1');
            Route::get('portal/_t/status-400', fn () => abort(400));
            Route::get('portal/_t/too-large', function (): never {
                throw new PostTooLargeException;
            });
        });
    }

    /**
     * Rute uji DI DALAM validasi sesi kerja (`ValidatePortalSession` aktif): `GET portal/_t/guarded` mengembalikan JSON
     * tingkat transaksi basis data saat handler berjalan dan menambah penghitung `$GLOBALS['portal_probe_hits']`.
     */
    protected function registerValidatedProbeRoutes(): void
    {
        $GLOBALS['portal_probe_hits'] = 0;

        Route::middleware('portal.session')->group(function (): void {
            Route::get('portal/_t/guarded', function () {
                $GLOBALS['portal_probe_hits']++;

                return response()->json(['level' => DB::transactionLevel()]);
            });
        });
    }
}
