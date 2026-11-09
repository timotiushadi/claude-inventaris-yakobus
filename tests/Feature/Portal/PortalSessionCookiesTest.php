<?php

namespace Tests\Feature\Portal;

use App\Support\Portal\PortalSessionManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\UsesPortalBrowser;
use Tests\TestCase;

/**
 * Cookie dan sesi Portal Vendor (checkpoint 6.7b, katalog C; ADR-0013 butir 9, DA-6.7b-1,
 * DA-6.7b-15). Pengelola sesi portal terpisah dari sesi aplikasi: driver `cookie`, konfigurasi
 * sendiri, cookie bernama dan berjalur sendiri.
 */
class PortalSessionCookiesTest extends TestCase
{
    use UsesPortalBrowser;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.debug' => false]);
        $this->registerPortalProbeRoutes();
    }

    /**
     * C1. GET dan HEAD halaman masuk tidak mengirim cookie apa pun (crawler dan pratinjau tautan
     * tidak membuat sesi).
     */
    public function test_c1_the_sign_in_page_sets_no_cookie_for_get_and_head(): void
    {
        foreach (['GET', 'HEAD'] as $method) {
            $response = $this->browse($method, '/portal/masuk');

            $this->assertSame(200, $response->getStatusCode());
            $this->assertSame([], $response->baseResponse->headers->getCookies(), "{$method} tidak boleh menyetel cookie");
            $this->assertFalse($response->headers->has('Set-Cookie'));
        }
    }

    /**
     * C2' (bagian atribut dari C2; penukaran token menyusul di langkah 2). Rute uji yang menulis
     * sesi menyetel PERSIS tiga cookie portal dengan atribut ADR: Path=/portal, tanpa Domain,
     * SameSite=lax, HttpOnly true/true/false, kedaluwarsa 720 menit. Tidak ada `XSRF-TOKEN`
     * maupun cookie sesi aplikasi.
     */
    public function test_c2_attributes_the_three_portal_cookies_carry_the_adr_attributes(): void
    {
        Carbon::setTestNow('2026-11-09 08:00:00');

        $response = $this->browseGet('/portal/_t/ping');

        $cookies = collect($response->baseResponse->headers->getCookies())->keyBy(fn ($c) => $c->getName());
        $this->assertEqualsCanonicalizing(['portal_session', 'portal_session_data', 'portal_xsrf'], $cookies->keys()->all());

        $httpOnly = ['portal_session' => true, 'portal_session_data' => true, 'portal_xsrf' => false];

        foreach ($cookies as $name => $cookie) {
            $this->assertSame('/portal', $cookie->getPath(), "{$name}: Path");
            $this->assertNull($cookie->getDomain(), "{$name}: tanpa Domain");
            $this->assertSame('lax', $cookie->getSameSite(), "{$name}: SameSite");
            $this->assertSame($httpOnly[$name], $cookie->isHttpOnly(), "{$name}: HttpOnly");
            $this->assertFalse($cookie->isSecure(), "{$name}: Secure mati di luar produksi");
            $this->assertEqualsWithDelta(Carbon::now()->addMinutes(720)->getTimestamp(), $cookie->getExpiresTime(), 5, "{$name}: umur");
        }

        $this->assertArrayNotHasKey('XSRF-TOKEN', $cookies->all());
        $this->assertArrayNotHasKey(config('session.cookie'), $cookies->all());
    }

    /**
     * C7. Cookie rusak, dan muatan data milik sesi lain yang dipasangkan ke cookie id berbeda,
     * terbaca sebagai sesi KOSONG tanpa query. Kontrol positif: pasangan yang benar membaca data.
     */
    public function test_c7_a_corrupt_or_foreign_data_cookie_yields_an_empty_session_without_queries(): void
    {
        // Peramban A menulis data ('probe').
        $this->browseGet('/portal/_t/ping');
        $dataOfA = $this->browserCookieValue('portal_session_data');
        $idOfA = $this->browserCookieValue('portal_session');

        // Kontrol positif: pasangan A yang benar membaca kembali 'probe'.
        $control = $this->browseGet('/portal/_t/session')->json();
        $this->assertSame('ada', $control['probe'] ?? null);

        // Peramban B punya id sendiri.
        $this->resetBrowser();
        $this->browseGet('/portal/_t/ping');
        $this->assertNotSame($idOfA, $this->browserCookieValue('portal_session'));

        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });

        // (a) data milik A dipasangkan ke id B.
        $this->browserSetCookie('portal_session_data', $dataOfA);
        $foreign = $this->browseGet('/portal/_t/session')->json();
        $this->assertArrayNotHasKey('probe', $foreign, 'Muatan sesi lain tidak boleh terbaca.');

        // (b) cookie data rusak.
        $this->resetBrowser();
        $this->browserSetCookie('portal_session_data', 'bukan-enkripsi-sah');
        $this->browserSetCookie('portal_session', 'bukan-enkripsi-sah');
        $corrupt = $this->browseGet('/portal/_t/session')->json();
        $this->assertSame(['_token'], array_keys($corrupt));

        $this->assertSame(0, $queries);
    }

    /**
     * C8. Pengelola sesi portal memegang konfigurasi sendiri; `config('session')` aplikasi tidak
     * berubah oleh permintaan portal, dan driver portal tidak ikut berubah bila `session.driver`
     * global diganti.
     */
    public function test_c8_the_portal_session_config_is_isolated_from_the_application_session_config(): void
    {
        config(['session.driver' => 'database']);
        $before = config('session');

        $this->browseGet('/portal/_t/ping');

        $this->assertSame($before, config('session'));

        $manager = app(PortalSessionManager::class);
        $this->assertSame('cookie', $manager->getSessionConfig()['driver']);
        $this->assertSame('portal_session', $manager->getSessionConfig()['cookie']);
        $this->assertSame('/portal', $manager->getSessionConfig()['path']);
        $this->assertSame('database', config('session.driver'));

        // Sebaliknya: mengubah konfigurasi portal-sah tidak menyentuh aplikasi.
        $this->assertNotSame($manager, app('session'));
    }
}
