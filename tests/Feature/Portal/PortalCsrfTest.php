<?php

namespace Tests\Feature\Portal;

use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Tests\Concerns\UsesPortalBrowser;
use Tests\TestCase;

/**
 * CSRF Portal Vendor (checkpoint 6.7b, katalog D1-D4; ADR-0013 butir 9, F2). Pemeriksa portal
 * berdiri sendiri: tanpa jalan pintas `Sec-Fetch-Site` dan tanpa jalan pintas unit test (kelas
 * aplikasi meloloskan SEMUA permintaan saat `runningUnitTests`, jadi test CSRF di sini hanya
 * bermakna bila pemeriksa portal bukan subkelasnya). Header: hanya `X-Portal-Xsrf`.
 */
class PortalCsrfTest extends TestCase
{
    use UsesPortalBrowser;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.debug' => false]);
        $this->registerPortalProbeRoutes();
    }

    protected function tearDown(): void
    {
        PreventRequestForgery::flushState();

        parent::tearDown();
    }

    /** @return string token CSRF sesi portal (cookie dan sesi sudah terbentuk di toples) */
    private function openPortalSession(): string
    {
        return (string) $this->browseGet('/portal/_t/token')->json('token');
    }

    /**
     * D1. POST tanpa token: 419 halaman galat portal dengan header lengkap.
     */
    public function test_d1_a_post_without_a_token_is_419_with_the_portal_error_page(): void
    {
        $this->openPortalSession();

        $response = $this->browsePost('/portal/_t/ping', [], ['Sec-Fetch-Site' => null]);

        $this->assertSame(419, $response->getStatusCode());
        $this->assertPortalSecurityHeaders($response);
        $page = $this->portalPage($response);
        $this->assertSame('portal/error', $page['component']);
        $this->assertSame(419, $page['props']['status']);
    }

    /**
     * D2. `Sec-Fetch-Site: same-origin` TANPA token tetap 419 (jalan pintas kelas aplikasi tidak
     * berlaku di portal).
     */
    public function test_d2_same_origin_fetch_metadata_does_not_replace_the_token(): void
    {
        $this->openPortalSession();

        $response = $this->browsePost('/portal/_t/ping', [], ['Sec-Fetch-Site' => 'same-origin']);

        $this->assertSame(419, $response->getStatusCode());
    }

    /**
     * D3. Hanya `_token` sesi portal atau header `X-Portal-Xsrf` (nilai cookie `portal_xsrf`
     * terenkripsi) yang diterima. `X-XSRF-TOKEN` dan `X-CSRF-TOKEN` diabaikan, walau berisi token
     * portal yang sah (ini mencegah test lulus palsu karena token salah, bukan nama header).
     */
    public function test_d3_only_the_portal_token_inputs_are_accepted(): void
    {
        $token = $this->openPortalSession();
        $cookie = (string) $this->browserCookieValue('portal_xsrf');
        $this->assertNotSame('', $cookie);

        // Cookie `XSRF-TOKEN` aplikasi yang sah (token lain) dan token portal di header yang salah.
        $appToken = 'token-sesi-aplikasi';
        $appCookie = encrypt(CookieValuePrefix::create('XSRF-TOKEN', app('encrypter')->getKey()).$appToken, false);

        $this->assertSame(419, $this->browsePost('/portal/_t/ping', [], ['X-XSRF-TOKEN' => $appCookie])->getStatusCode());
        $this->assertSame(419, $this->browsePost('/portal/_t/ping', [], ['X-XSRF-TOKEN' => $cookie])->getStatusCode());
        $this->assertSame(419, $this->browsePost('/portal/_t/ping', [], ['X-CSRF-TOKEN' => $token])->getStatusCode());

        // Header portal dengan nilai cookie `portal_xsrf` dan `_token` dari sesi portal: diterima.
        $this->assertSame(200, $this->browsePost('/portal/_t/ping', [], ['X-Portal-Xsrf' => $cookie])->getStatusCode());
        $this->assertSame(200, $this->browsePost('/portal/_t/ping', ['_token' => $token])->getStatusCode());

        // Token portal yang salah ditolak.
        $this->assertSame(419, $this->browsePost('/portal/_t/ping', ['_token' => 'salah'])->getStatusCode());
        $this->assertSame(419, $this->browsePost('/portal/_t/ping', [], ['X-Portal-Xsrf' => 'bukan-enkripsi'])->getStatusCode());
    }

    /**
     * D4. Pengecualian statis kelas aplikasi (`PreventRequestForgery::except`) tidak dibagi:
     * penjaga portal tetap 419.
     */
    public function test_d4_application_csrf_exceptions_do_not_leak_into_the_portal(): void
    {
        PreventRequestForgery::except(['portal/*']);
        $this->openPortalSession();

        $this->assertSame(419, $this->browsePost('/portal/_t/ping')->getStatusCode());
    }
}
