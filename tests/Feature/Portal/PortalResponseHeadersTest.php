<?php

namespace Tests\Feature\Portal;

use Closure;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\UsesPortalBrowser;
use Tests\TestCase;

/**
 * Header keamanan, nonce, dan HTTPS Portal Vendor (checkpoint 6.7b, katalog B; ADR-0013 butir 11,
 * DA-6.7b-10, DA-6.7b-11). Header dipasang middleware GLOBAL, jadi galat, OPTIONS, 404 tanpa rute,
 * dan mode perawatan ikut kena.
 */
class PortalResponseHeadersTest extends TestCase
{
    use UsesPortalBrowser;

    /**
     * B1 (bagian yang sudah ada rutenya di langkah 1; POST penukaran, H01, H07, dan 403 Origin
     * ditambahkan di langkah 2-3). Tiap kasus membawa status yang diharapkan.
     *
     * @return array<string, array{0: Closure(self): TestResponse, 1: int}>
     */
    public static function responses(): array
    {
        return [
            'GET masuk' => [fn (self $t) => $t->browseGet('/portal/masuk'), 200],
            'HEAD masuk' => [fn (self $t) => $t->browse('HEAD', '/portal/masuk'), 200],
            'OPTIONS masuk' => [fn (self $t) => $t->browse('OPTIONS', '/portal/masuk'), 200],
            '404 tanpa rute' => [fn (self $t) => $t->browseGet('/portal/tidak-ada'), 404],
            '405 PUT masuk' => [fn (self $t) => $t->browse('PUT', '/portal/masuk'), 405],
            '200 jalur ber-encoding %70ortal' => [fn (self $t) => $t->browseGet('/%70ortal/masuk'), 200],
            '200 jalur ber-encoding %2F' => [fn (self $t) => $t->browseGet('/portal%2Fmasuk'), 200],
            '404 PORTAL besar' => [fn (self $t) => $t->browseGet('/PORTAL/x'), 404],
            '404 huruf besar' => [fn (self $t) => $t->browseGet('/Portal/masuk'), 404],
            '419 tanpa token' => [fn (self $t) => $t->browsePost('/portal/_t/ping'), 419],
            '429 batas laju' => [function (self $t) {
                $t->browseGet('/portal/_t/limited');

                return $t->browseGet('/portal/_t/limited');
            }, 429],
            '500 galat' => [fn (self $t) => $t->browseGet('/portal/_t/boom'), 500],
            '503 perawatan' => [function (self $t) {
                $t->app->maintenanceMode()->activate([]);

                try {
                    return $t->browseGet('/portal/masuk');
                } finally {
                    $t->app->maintenanceMode()->deactivate();
                }
            }, 503],
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.debug' => false]);
        $this->registerPortalProbeRoutes();
    }

    /**
     * B1. Setiap respons portal, termasuk galat, OPTIONS, 404 tanpa rute, dan 503, membawa keenam
     * header persis seperti ADR dengan nonce 40 karakter. Lulus palsu yang dicegah: hanya menguji
     * jawaban 200.
     *
     * @param  Closure(self): TestResponse  $make
     */
    #[DataProvider('responses')]
    public function test_b1_every_portal_response_carries_the_six_security_headers(Closure $make, int $status): void
    {
        $response = $make($this);

        $this->assertSame($status, $response->getStatusCode());
        $this->assertPortalSecurityHeaders($response);
    }

    /**
     * B2. Nonce di header sama dengan atribut `nonce` pada setiap <script> dan <style> di HTML
     * portal, berbeda antar permintaan, dan tidak ada <script> sisipan selain data JSON Inertia.
     */
    public function test_b2_the_nonce_matches_every_executable_tag_and_changes_per_request(): void
    {
        $first = $this->browseGet('/portal/masuk');
        $second = $this->browseGet('/portal/_t/page');
        $third = $this->browseGet('/portal/_t/page');

        $nonces = [];

        foreach ([$first, $second, $third] as $response) {
            $nonce = $this->assertPortalSecurityHeaders($response);
            $nonces[] = $nonce;
            $html = $response->getContent();

            preg_match_all('/<script\b([^>]*)>/i', $html, $scripts);
            preg_match_all('/<style\b([^>]*)>/i', $html, $styles);

            $this->assertNotEmpty($scripts[1], 'Halaman portal harus memuat skrip modul.');

            foreach (array_merge($scripts[1], $styles[1]) as $attributes) {
                if (str_contains($attributes, 'application/json')) {
                    continue;
                }

                $this->assertStringContainsString('nonce="'.$nonce.'"', $attributes, "Tag tanpa nonce yang sama: <{$attributes}>");
            }

            // Tidak ada <script> sisipan: setiap skrip yang bisa dieksekusi punya src.
            preg_match_all('/<script\b([^>]*)>/i', $html, $all);

            foreach ($all[1] as $attributes) {
                $this->assertTrue(
                    str_contains($attributes, 'src=') || str_contains($attributes, 'application/json'),
                    "Skrip sisipan terdeteksi: <{$attributes}>",
                );
            }
        }

        $this->assertCount(3, array_unique($nonces));
    }

    /**
     * B3. Produksi dan HTTP: SEMUA metode dijawab 403 halaman portal (dengan header), tanpa
     * pengalihan. HTTPS lolos dan ketiga cookie portal `Secure`. Lingkungan diganti SEBELUM
     * permintaan pertama (pengelola sesi scoped dibuat sesudahnya).
     */
    public function test_b3_production_rejects_http_and_marks_all_three_cookies_secure_over_https(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        foreach (['GET', 'HEAD', 'OPTIONS', 'POST', 'PUT', 'DELETE'] as $method) {
            $response = $this->browse($method, '/portal/masuk');

            $this->assertSame(403, $response->getStatusCode(), "{$method} lewat HTTP harus 403");
            $this->assertFalse($response->isRedirect());
            $this->assertPortalSecurityHeaders($response);
        }

        $ok = $this->browseGet('https://localhost/portal/masuk');
        $this->assertSame(200, $ok->getStatusCode());

        $ping = $this->browseGet('https://localhost/portal/_t/ping');
        $this->assertSame(200, $ping->getStatusCode());

        $names = array_map(fn ($cookie) => $cookie->getName(), $ping->baseResponse->headers->getCookies());
        sort($names);
        $this->assertSame(['portal_session', 'portal_session_data', 'portal_xsrf'], $names);

        foreach ($ping->baseResponse->headers->getCookies() as $cookie) {
            $this->assertTrue($cookie->isSecure(), "{$cookie->getName()} harus Secure di produksi");
        }
    }

    /**
     * B4. Halaman aplikasi tidak memuat CSP portal maupun X-Robots-Tag milik portal.
     *
     * Sejak jalur D (D.3, G-357 Q9) respons memuat `X-Robots-Tag: noindex, nofollow` dari middleware global
     * `NoIndexOutsideProduction` selama pengindeksan tidak diizinkan. Karena itu pemeriksaan "tanpa X-Robots-Tag"
     * dijalankan di production dengan flag pengindeksan menyala (D.4b, G-363: header global tidak ada), dan di luar
     * production header-nya harus nilai GLOBAL itu (`noindex, nofollow`), bukan nilai portal (`noindex` polos).
     */
    public function test_b4_application_responses_do_not_carry_portal_headers(): void
    {
        // Negatif penyaring: jalur yang MIRIP portal bukan portal (`/portalx`, `/portal.php`) dan `/up`.
        $paths = ['/login', '/dashboard', '/portalx', '/portal.php', '/up'];

        config(['app.env' => 'production', 'inventory.search_indexing.enabled' => true]);

        foreach ($paths as $path) {
            $response = $this->get($path);

            $this->assertNull($response->headers->get('Content-Security-Policy'), "{$path} tidak boleh memuat CSP portal");
            $this->assertNull($response->headers->get('X-Robots-Tag'), "{$path} tidak boleh memuat X-Robots-Tag");
            $this->assertStringNotContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        }

        config(['app.env' => 'staging']);

        foreach ($paths as $path) {
            $response = $this->get($path);

            $this->assertNull($response->headers->get('Content-Security-Policy'), "{$path} tidak boleh memuat CSP portal");
            $this->assertSame('noindex, nofollow', $response->headers->get('X-Robots-Tag'), "{$path} memuat header global, bukan milik portal");
            $this->assertStringNotContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        }
    }
}
