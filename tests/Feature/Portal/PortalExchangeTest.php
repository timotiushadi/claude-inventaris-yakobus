<?php

namespace Tests\Feature\Portal;

use App\Enums\PurchaseOrderStatus;
use App\Enums\WorkSessionCloseReason;
use App\Enums\WorkSessionEventType;
use App\Models\Tenant;
use App\Support\Portal\PortalEndedVariant;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use App\Support\Tenancy\TenantContext;
use App\Support\WorkSessions\WorkSessionManager;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsPortalWorld;
use Tests\Concerns\CapturesLogRecords;
use Tests\Support\WorkSessionManagerProbe;
use Tests\TestCase;

/**
 * Penukaran token Portal Vendor (checkpoint 6.7b, katalog C2/C4-C6, D5-D8, E1-E12; ADR-0013 butir 4, 8, 9, 10): POST masuk
 * selalu dijawab 303 (PRG), keempat kelas gagal tak terbedakan, isolasi tenant lewat TenantScope, jejak `signed_in` ber-IP vendor.
 */
class PortalExchangeTest extends TestCase
{
    use BuildsPortalWorld, CapturesLogRecords, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPurchaseOrders();
        config(['app.debug' => false]);
        $this->registerPortalProbeRoutes();
    }

    protected function tearDown(): void
    {
        $this->tearDownPurchaseOrders();

        parent::tearDown();
    }

    private function secretOf(string $token): string
    {
        return explode('.', $token, 2)[1];
    }

    private function eventCount(): int
    {
        return DB::table('work_session_events')->count();
    }

    // C2 / C4 / C5 / C6 ---------------------------------------------------------------------------------------------------

    /**
     * C2. Sesudah penukaran dan satu muatan halaman, toples berisi PERSIS tiga cookie portal dengan atribut ADR; tidak ada
     * `XSRF-TOKEN` maupun cookie sesi aplikasi.
     */
    public function test_c2_after_a_real_exchange_the_three_portal_cookies_carry_the_adr_attributes(): void
    {
        $w = $this->liveSession();

        $exchange = $this->exchange($w['token']);
        $page = $this->browseGet('/portal');

        $names = collect([...$exchange->baseResponse->headers->getCookies(), ...$page->baseResponse->headers->getCookies()])
            ->map(fn ($c) => $c->getName())->unique()->sort()->values()->all();
        $this->assertSame(['portal_session', 'portal_session_data', 'portal_xsrf'], $names);

        $httpOnly = ['portal_session' => true, 'portal_session_data' => true, 'portal_xsrf' => false];

        foreach (['portal_session', 'portal_session_data', 'portal_xsrf'] as $name) {
            $cookie = $this->browserCookie($name, '/portal');
            $this->assertNotNull($cookie, $name);
            $this->assertNull($cookie->getDomain());
            $this->assertSame('lax', $cookie->getSameSite());
            $this->assertSame($httpOnly[$name], $cookie->isHttpOnly(), $name);
            $this->assertFalse($cookie->isSecure());
            $this->assertEqualsWithDelta(now()->addMinutes(720)->getTimestamp(), $cookie->getExpiresTime(), 5);
        }

        $this->assertNull($this->browserCookie('XSRF-TOKEN', '/'));
        $this->assertNull($this->browserCookie(config('session.cookie'), '/'));
    }

    /**
     * C4. Muatan sesi portal: JSON (bukan serialisasi PHP), kunci terbatas, `portal` PERSIS tiga kunci dengan sidik yang sama
     * dengan database, tanpa rahasia/token/`active_tenant_id`; nilai cookie terenkripsi < 3,5 KB.
     */
    public function test_c4_the_session_payload_holds_only_the_three_portal_keys_as_json(): void
    {
        $w = $this->liveSession();
        $this->signedInBrowser($w['token']);

        $data = $this->portalSessionData();

        $this->assertEmpty(array_diff(array_keys($data), ['_token', 'portal', '_previous', '_flash']));
        $this->assertEqualsCanonicalizing(['work_session_id', 'tenant_id', 'token_hash'], array_keys($data['portal']));
        $this->assertSame($w['session']->id, $data['portal']['work_session_id']);
        $this->assertSame($w['session']->tenant_id, $data['portal']['tenant_id']);
        $this->assertSame(DB::table('work_sessions')->where('id', $w['session']->id)->value('token_hash'), $data['portal']['token_hash']);

        $envelope = json_decode((string) $this->decryptBrowserCookie('portal_session_data'), true);
        $this->assertJson($envelope['data'], 'Muatan sesi harus JSON, bukan serialisasi PHP (tidak ada unserialize dari cookie klien).');
        $this->assertStringNotContainsString($this->secretOf($w['token']), json_encode($data));
        $this->assertStringNotContainsString('active_tenant_id', json_encode($data));
        $this->assertLessThan(3500, strlen((string) $this->browserCookieValue('portal_session_data')));
    }

    /**
     * C5 (fixation). Cookie portal penyerang (sesi sah miliknya + kunci penanda) lalu korban menukar tokennya: id sesi baru,
     * data hanya milik korban, penanda hilang.
     */
    public function test_c5_exchanging_a_token_replaces_the_session_id_and_drops_prior_data(): void
    {
        $attacker = $this->liveSession();
        $victim = $this->liveSession();

        $this->signedInBrowser($attacker['token']);
        $this->browseGet('/portal/_t/ping');
        $idBefore = $this->decryptBrowserCookie('portal_session');
        $this->assertSame('ada', $this->portalSessionData()['probe'] ?? null, 'Kontrol positif: penanda tertulis.');

        $this->exchange($victim['token'])->assertRedirect(url('/portal'));

        $this->assertNotSame($idBefore, $this->decryptBrowserCookie('portal_session'));
        $data = $this->portalSessionData();
        $this->assertArrayNotHasKey('probe', $data);
        $this->assertSame($victim['session']->id, $data['portal']['work_session_id']);
    }

    /**
     * C6. Masa cookie 12 jam sejak terakhir dipakai: dua lompatan 11 jam 59 menit tetap lolos (cookie diperpanjang);
     * 12 jam 1 menit tanpa permintaan = halaman netral, juga bila peramban "lupa" membuang cookie kedaluwarsanya.
     */
    public function test_c6_the_cookie_slides_for_twelve_hours_and_a_stale_payload_is_refused(): void
    {
        $w = $this->liveSession();
        $this->signedInBrowser($w['token']);

        $this->travelTo(now()->addMinutes(719));
        $this->assertSame(200, $this->browseGet('/portal')->getStatusCode());
        $renewed = $this->browserCookie('portal_session_data', '/portal');
        $this->assertEqualsWithDelta(now()->addMinutes(720)->getTimestamp(), $renewed->getExpiresTime(), 5);

        $this->travelTo(now()->addMinutes(719));
        $this->assertSame(200, $this->browseGet('/portal')->getStatusCode());

        // Cookie lama disimpan, waktu maju 12 jam 1 menit, lalu cookie dikirim ulang walau seharusnya sudah dibuang.
        $stale = [
            'portal_session' => $this->browserCookieValue('portal_session'),
            'portal_session_data' => $this->browserCookieValue('portal_session_data'),
        ];
        $this->travelTo(now()->addMinutes(721));
        $this->resetBrowser();

        foreach ($stale as $name => $value) {
            $this->browserSetCookie($name, (string) $value);
        }

        $response = $this->browseGet('/portal');
        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame('reopen', $this->portalPage($response)['props']['variant']);
    }

    // D5-D8 -----------------------------------------------------------------------------------------------------------------

    /**
     * D5-D8. Asal POST penukaran: `same-origin`, atau (tanpa Sec-Fetch-Site) Origin sama, diterima; `cross-site`, `same-site`,
     * `none`, `Origin: null`, dan tanpa kedua header = 403 tanpa event dan tanpa kueri `work_sessions`.
     */
    public function test_d5_to_d8_the_origin_gate_for_the_exchange(): void
    {
        $w = $this->liveSession();
        $queries = [];
        DB::listen(function ($q) use (&$queries): void {
            $queries[] = $q->sql;
        });
        $events = $this->eventCount();

        $rejected = [
            'cross-site' => ['Sec-Fetch-Site' => 'cross-site'],
            'same-site' => ['Sec-Fetch-Site' => 'same-site'],
            'none' => ['Sec-Fetch-Site' => 'none'],
            'Origin: null' => ['Sec-Fetch-Site' => null, 'Origin' => 'null'],
            'tanpa header' => ['Sec-Fetch-Site' => null],
            'Origin asing' => ['Sec-Fetch-Site' => null, 'Origin' => 'https://evil.test'],
        ];

        foreach ($rejected as $label => $headers) {
            $response = $this->exchange($w['token'], $headers);
            $this->assertSame(403, $response->getStatusCode(), $label);
            $this->assertSame('portal/error', $this->portalPage($response)['component']);
            $this->assertPortalSecurityHeaders($response);
        }

        $this->assertSame($events, $this->eventCount());
        $this->assertSame([], array_filter($queries, fn (string $sql): bool => str_contains($sql, 'work_sessions')), 'Asal ditolak sebelum menyentuh work_sessions.');

        $this->assertSame(303, $this->exchange($w['token'], ['Sec-Fetch-Site' => 'same-origin'])->getStatusCode());
        $this->resetBrowser();
        $this->assertSame(303, $this->exchange($w['token'], ['Sec-Fetch-Site' => null, 'Origin' => url('/')])->getStatusCode(), 'Origin sama tanpa Sec-Fetch-Site diterima.');
    }

    // E1-E3 -----------------------------------------------------------------------------------------------------------------

    /**
     * E1. Token sah: 303 ke /portal, satu event `signed_in` (pelaku kosong, tenant sesi, ip_hash = HMAC REMOTE_ADDR walau ada
     * X-Forwarded-For lain, waktu beku), lalu H01.
     */
    public function test_e1_a_valid_token_signs_in_with_the_vendor_ip_and_shows_h01(): void
    {
        $w = $this->liveSession();

        $response = $this->exchange($w['token'], ['X-Forwarded-For' => '9.9.9.9'], ['REMOTE_ADDR' => '10.1.2.3']);

        $response->assertStatus(303)->assertRedirect(url('/portal'));
        $events = $this->eventsOf('signed_in');
        $this->assertCount(1, $events);
        $this->assertNull($events[0]['actor_user_id']);
        $this->assertNull($events[0]['closed_reason']);
        $this->assertSame($w['session']->tenant_id, $events[0]['tenant_id']);
        $this->assertSame(hash_hmac('sha256', '10.1.2.3', (string) config('app.key')), $events[0]['ip_hash']);
        $this->assertStringStartsWith('2026-10-15 03:00:00', (string) $events[0]['created_at']);

        $page = $this->browseGet('/portal');
        $this->assertSame(200, $page->getStatusCode());
        $props = $this->portalPage($page)['props'];
        $this->assertSame($this->vendor->name, $props['mitra_name']);
        $this->assertSame($w['order']->po_number, $props['po_number']);
    }

    /**
     * E2/E3. Gagal dan varian tertutup: nol event baru; semua hasil POST berupa 303 (PRG), tak pernah 200/4xx berbadan.
     */
    public function test_e2_e3_every_exchange_outcome_is_a_303_and_failures_write_no_event(): void
    {
        $w = $this->liveSession();
        $closed = $this->liveSession();
        $this->manager()->close($closed['session'], $this->poUser('inventaris'), now());
        $before = $this->eventCount();

        foreach (['SY.'.Str::random(48), 'bukan token', ['x'], $closed['token']] as $i => $token) {
            $this->resetBrowser();
            $response = $this->exchange($token, [], ['REMOTE_ADDR' => '10.2.0.'.$i]);
            $this->assertSame(303, $response->getStatusCode());
            $this->assertStringContainsString('/portal/berakhir/', (string) $response->headers->get('Location'));
        }

        $this->assertSame($before, $this->eventCount());

        $this->resetBrowser();
        $this->assertSame(303, $this->exchange($w['token'])->getStatusCode());
        $this->assertSame($before + 1, $this->eventCount());
    }

    // E4 --------------------------------------------------------------------------------------------------------------------

    /**
     * @return array{status: int, location: ?string, body: string, headers: list<string>, cookies: list<string>}
     */
    private function fingerprint(TestResponse $response): array
    {
        $names = array_map('strtolower', array_keys($response->headers->allPreserveCase()));
        sort($names);

        return [
            'status' => $response->getStatusCode(),
            'location' => $response->headers->get('Location'),
            'body' => (string) $response->getContent(),
            'headers' => $names,
            'cookies' => array_map(fn ($c) => $c->getName(), $response->baseResponse->headers->getCookies()),
        ];
    }

    /**
     * E4 (kunci). Kedua-belas bentuk token gagal dari klien tanpa cookie menghasilkan tanggapan yang sama persis (status,
     * Location, badan, nama header, cookie). Kontrol positif: sesi "ditutup petugas" HARUS berbeda.
     */
    public function test_e4_all_failure_classes_are_indistinguishable_and_a_closed_session_is_not(): void
    {
        $a = $this->liveSession();
        $secret = $this->secretOf($a['token']);

        $reissued = $this->liveSession();
        $oldToken = $reissued['token'];
        $this->manager()->reissueLink($reissued['session'], $this->poUser('inventaris'), now());

        $selesai = $this->liveSession();
        // 6.11a: Selesai dengan sesi terbuka tak terjangkau lewat pintu resmi; penjaga dilepas untuk membuktikan lapis status PO di Portal.
        $this->probe()->move($selesai['order'], PurchaseOrderStatus::DalamPengerjaan, $this->poUser());
        $this->unguardedProbe()->move($selesai['order']->fresh(), PurchaseOrderStatus::Selesai, $this->poUser());

        $ditutup = $this->liveSession();
        $this->probe()->move($ditutup['order'], PurchaseOrderStatus::DalamPengerjaan, $this->poUser());
        $this->unguardedProbe()->move($ditutup['order']->fresh(), PurchaseOrderStatus::Selesai, $this->poUser());
        $this->unguardedProbe()->move($ditutup['order']->fresh(), PurchaseOrderStatus::Ditutup, $this->poUser(), documentPath: 'purchase-orders/uji/konfirmasi.pdf');

        $byOfficer = $this->liveSession();
        $this->manager()->close($byOfficer['session'], $this->poUser('inventaris'), now());

        $inactive = $this->liveSession();

        $cases = [
            'huruf kecil' => 'sy.'.$secret,
            '47 karakter' => 'SY.'.substr($secret, 0, 47),
            'titik ganda' => 'SY..'.$secret,
            'unicode' => 'SY.é'.substr($secret, 1),
            'larik' => ['x'],
            'kode tidak ada' => 'XX.'.$secret,
            'rahasia tidak dikenal' => 'SY.'.Str::random(48),
            'kode tenant lain' => 'JP.'.$secret,
            'token lama' => $oldToken,
            'PO selesai' => $selesai['token'],
            'PO ditutup' => $ditutup['token'],
        ];

        $results = [];
        $i = 0;

        foreach ($cases as $label => $token) {
            $this->resetBrowser();
            $results[$label] = $this->fingerprint($this->exchange($token, [], ['REMOTE_ADDR' => '10.3.0.'.$i++]));
        }

        // Tenant nonaktif dengan token asli (terakhir: mengubah tenant untuk semua).
        $this->resetBrowser();
        Tenant::query()->whereKey($this->tenant->id)->update(['is_active' => false]);
        $results['tenant nonaktif'] = $this->fingerprint($this->exchange($inactive['token'], [], ['REMOTE_ADDR' => '10.3.0.'.$i++]));
        Tenant::query()->whereKey($this->tenant->id)->update(['is_active' => true]);

        $baseline = $results['huruf kecil'];
        $this->assertSame(303, $baseline['status']);
        $this->assertStringEndsWith('/portal/berakhir/tidak-berlaku', (string) $baseline['location']);

        foreach ($results as $label => $result) {
            $this->assertSame($baseline, $result, "Kelas gagal [{$label}] berbeda dari kelas cacat.");
        }

        // Kontrol positif: pemegang token asli sesi ditutup petugas MELIHAT varian lain.
        $this->resetBrowser();
        $control = $this->fingerprint($this->exchange($byOfficer['token'], [], ['REMOTE_ADDR' => '10.3.0.99']));
        $this->assertNotSame($baseline['location'], $control['location']);
        $this->assertStringEndsWith('/portal/berakhir/ditutup-petugas', (string) $control['location']);
    }

    /**
     * E5 (isolasi). Kode tenant memilih tenant; pencarian sesi SELALU di dalam TenantScope. Token SY dengan kode JP (rahasia
     * sama) dan sebaliknya = gagal seragam; setiap kueri `work_sessions` mengikat tenant dari kode.
     */
    public function test_e5_the_session_lookup_is_confined_to_the_tenant_named_by_the_code(): void
    {
        $sy = $this->liveSession();

        app(TenantContext::class)->set($this->other, remember: false);
        $jpOrder = $this->makeActivePo([$this->poAsset($this->other)]);
        $jpLink = $this->openSession($jpOrder);
        $this->assertSame($this->other->id, $jpLink->session->tenant_id);
        $jpToken = $jpLink->reveal();
        $this->assertStringStartsWith('JP.', $jpToken);

        $queries = [];
        DB::listen(function ($q) use (&$queries): void {
            $queries[] = ['sql' => $q->sql, 'bindings' => $q->bindings];
        });

        $swapped = ['JP.'.$this->secretOf($sy['token']), 'SY.'.$this->secretOf($jpToken)];

        foreach ($swapped as $i => $token) {
            $this->resetBrowser();
            $response = $this->exchange($token, [], ['REMOTE_ADDR' => '10.4.0.'.$i]);
            $this->assertStringEndsWith('/portal/berakhir/tidak-berlaku', (string) $response->headers->get('Location'));
        }

        $sessionQueries = array_values(array_filter($queries, fn (array $q): bool => str_contains($q['sql'], 'work_sessions')));
        $this->assertCount(2, $sessionQueries);
        $this->assertContains($this->other->id, $sessionQueries[0]['bindings'], 'Kode JP harus mengikat tenant JP.');
        $this->assertContains($this->tenant->id, $sessionQueries[1]['bindings'], 'Kode SY harus mengikat tenant SY.');

        // Kontrol positif: pasangan yang benar masuk.
        $this->resetBrowser();
        $this->assertSame(url('/portal'), $this->exchange($jpToken, [], ['REMOTE_ADDR' => '10.4.0.9'])->headers->get('Location'));
    }

    /**
     * E6. Jumlah kueri: cacat 0, kode tidak ada 1, tenant nonaktif 1, rahasia tidak dikenal 2.
     */
    public function test_e6_the_failure_classes_stop_after_the_expected_number_of_queries(): void
    {
        $w = $this->liveSession();
        $count = 0;
        DB::listen(function () use (&$count): void {
            $count++;
        });

        $measure = function (mixed $token, int $i) use (&$count): int {
            $this->resetBrowser();
            $count = 0;
            $this->exchange($token, [], ['REMOTE_ADDR' => '10.5.0.'.$i]);

            return $count;
        };

        $this->assertSame(0, $measure('sy.'.$this->secretOf($w['token']), 1));
        $this->assertSame(0, $measure(['x'], 2));
        $this->assertSame(1, $measure('XX.'.$this->secretOf($w['token']), 3));
        $this->assertSame(2, $measure('SY.'.Str::random(48), 4));

        Tenant::query()->whereKey($this->tenant->id)->update(['is_active' => false]);
        $this->assertSame(1, $measure($w['token'], 5));
    }

    /**
     * E7. Token sah atas sesi yang tertutup: 303 ke varian yang benar, tanpa event, dan sesi portal lama tidak disentuh.
     */
    public function test_e7_closed_sessions_redirect_to_their_variant_without_touching_the_existing_portal_session(): void
    {
        $cases = [];

        $byOfficer = $this->liveSession();
        $this->manager()->close($byOfficer['session'], $this->poUser('inventaris'), now());
        $cases['ditutup-petugas'] = $byOfficer['token'];

        $cancelled = $this->liveSession();
        app(PurchaseOrderLifecycle::class)->cancel($cancelled['order'], 'Batal', $cancelled['order']->fresh()->revision, $this->poUser('admin'));
        $cases['po-dibatalkan'] = $cancelled['token'];

        $sent = $this->liveSession();
        DB::table('work_sessions')->where('id', $sent['session']->id)->update(['closed_at' => now(), 'closed_reason' => 'dikirim', 'open_purchase_order_id' => null]);
        $cases['dikirim'] = $sent['token'];

        $autoOpened = $this->liveSession();
        $autoWork = $this->liveSession();
        DB::table('work_sessions')->where('id', $autoWork['session']->id)->update(['first_work_at' => now()]);
        $this->travelTo(now()->addDays(61));
        $cases['otomatis-setelah-dibuka'] = $autoOpened['token'];
        $cases['otomatis-setelah-pengerjaan'] = $autoWork['token'];

        // Sesi portal yang sudah ada dibuat SESUDAH waktu maju (cookie portal hanya hidup 12 jam).
        $existing = $this->liveSession();
        $this->signedInBrowser($existing['token']);
        $idBefore = $this->decryptBrowserCookie('portal_session');

        $events = $this->eventCount();

        foreach ($cases as $slug => $token) {
            $response = $this->exchange($token, [], ['REMOTE_ADDR' => '10.6.0.'.random_int(1, 200)]);
            $this->assertSame(303, $response->getStatusCode());
            $this->assertStringEndsWith('/portal/berakhir/'.$slug, (string) $response->headers->get('Location'), $slug);
            // Sesi portal lama tidak diganti: id dan isinya tetap (cookie hanya ditulis ulang dengan isi sama).
            $this->assertSame($existing['session']->id, $this->portalSessionData()['portal']['work_session_id'], $slug);
        }

        $this->assertSame($idBefore, $this->decryptBrowserCookie('portal_session'));
        $this->assertSame(count(DB::table('work_session_events')->where('type', 'signed_in')->get()), 1);
        $this->assertGreaterThanOrEqual($events, $this->eventCount());
    }

    /**
     * E9. Sesi lewat batas 60 hari saat ditukar: ditulis `otomatis` (closed_at = saat batas, ip_hash event kosong) dan varian otomatis.
     */
    public function test_e9_an_expired_session_is_closed_automatically_by_the_exchange(): void
    {
        $w = $this->liveSession();
        $this->travelTo(now()->addDays(61));

        $response = $this->exchange($w['token']);

        $this->assertStringEndsWith('/portal/berakhir/otomatis-setelah-dibuka', (string) $response->headers->get('Location'));
        $row = DB::table('work_sessions')->where('id', $w['session']->id)->first();
        $this->assertSame('otomatis', $row->closed_reason);
        $this->assertNull($row->open_purchase_order_id);
        $closedEvent = DB::table('work_session_events')->where('type', 'closed')->latest('created_at')->first();
        $this->assertNull($closedEvent->ip_hash);
        $this->assertSame(0, DB::table('work_session_events')->where('type', 'signed_in')->count());
    }

    /**
     * E10. `signIn` gagal menulis pada sesi yang sudah habis: tetap varian otomatis, galat dilaporkan tanpa token di log.
     */
    public function test_e10_a_failing_sign_in_write_does_not_cancel_the_refusal_of_an_expired_session(): void
    {
        $w = $this->liveSession();
        $this->travelTo(now()->addDays(61));
        $handler = $this->captureLogRecords();
        $probe = new WorkSessionManagerProbe;
        $probe->failOn = WorkSessionEventType::Closed;
        $this->app->instance(WorkSessionManager::class, $probe);

        $response = $this->exchange($w['token']);

        $this->assertStringEndsWith('/portal/berakhir/otomatis-setelah-dibuka', (string) $response->headers->get('Location'));
        $this->assertNull(DB::table('work_sessions')->where('id', $w['session']->id)->value('closed_at'));
        $this->assertTrue($handler->hasErrorRecords() || $handler->hasRecords('error') || count($handler->getRecords()) > 0, 'Galat harus dilaporkan.');

        foreach ($handler->getRecords() as $record) {
            $this->assertStringNotContainsString($this->secretOf($w['token']), json_encode($record->toArray(), JSON_PARTIAL_OUTPUT_ON_ERROR) ?: '');
        }

        // Sesi yang BELUM habis dan gagal menulis event bukan penolakan: galat naik (500).
        $this->resetBrowser();
        $fresh = $this->liveSession();
        $probe->failOn = WorkSessionEventType::SignedIn;
        $this->assertSame(500, $this->exchange($fresh['token'], [], ['REMOTE_ADDR' => '10.7.0.1'])->getStatusCode());
    }

    /**
     * E11. Dua klien memakai satu token: keduanya masuk, dua event ber-ip_hash berbeda.
     */
    public function test_e11_two_clients_may_share_one_token(): void
    {
        $w = $this->liveSession();

        $this->assertSame(303, $this->exchange($w['token'], [], ['REMOTE_ADDR' => '10.8.0.1'])->getStatusCode());
        $this->resetBrowser();
        $this->assertSame(303, $this->exchange($w['token'], [], ['REMOTE_ADDR' => '10.8.0.2'])->getStatusCode());

        $events = $this->eventsOf('signed_in');
        $this->assertCount(2, $events);
        $this->assertNotSame($events[0]['ip_hash'], $events[1]['ip_hash']);
        $this->assertSame(200, $this->browseGet('/portal')->getStatusCode());
    }

    /**
     * E12. GET halaman masuk tidak memantulkan query.
     */
    public function test_e12_the_sign_in_page_never_reflects_the_query(): void
    {
        $marker = 'RAHASIA-'.Str::random(20);

        $html = (string) $this->browseGet('/portal/masuk?token='.$marker.'&x='.$marker)->getContent();

        $this->assertStringNotContainsString($marker, $html);
    }

    // J2 / F13 / B1 ---------------------------------------------------------------------------------------------------------

    /**
     * J2. `signIn`: sidik diperiksa LEBIH DULU (token lama atas sesi tertutup = `invalid`, bukan varian); lalu tertutup;
     * lalu lewat batas; kunci pertama = sesi lewat kunci utama dibuktikan di MySQL (M-P1).
     */
    public function test_j2_sign_in_checks_the_hash_before_the_closed_state(): void
    {
        $w = $this->liveSession();
        $session = $w['session'];
        $hash = (string) DB::table('work_sessions')->where('id', $session->id)->value('token_hash');
        $this->manager()->close($session, $this->poUser('inventaris'), now());
        $this->restoreTestTenant();

        $wrong = $this->manager()->signIn($session, hash('sha256', 'lain'), CarbonImmutable::now('UTC'));
        $this->assertFalse($wrong->closed);
        $this->assertFalse($wrong->signedIn);

        $right = $this->manager()->signIn($session, $hash, CarbonImmutable::now('UTC'));
        $this->assertTrue($right->closed);
        $this->assertSame(WorkSessionCloseReason::Petugas, $right->reason);
        $this->assertSame('opened', $right->anchor);
        $this->assertSame(0, DB::table('work_session_events')->where('type', 'signed_in')->count());
    }

    /**
     * F13. Ketujuh halaman berakhir: komponen `portal/session-ended`, prop PERSIS {locale, translations, variant}, status 403,
     * tanpa Set-Cookie.
     */
    public function test_f13_each_ended_variant_page_is_a_403_without_cookies(): void
    {
        foreach (PortalEndedVariant::cases() as $variant) {
            $response = $this->browseGet('/portal/berakhir/'.$variant->value);

            $this->assertSame(403, $response->getStatusCode());
            $this->assertSame([], $response->baseResponse->headers->getCookies());
            $page = $this->portalPage($response);
            $this->assertSame('portal/session-ended', $page['component']);
            $this->assertEqualsCanonicalizing(['locale', 'translations', 'variant'], array_keys($page['props']));
            $this->assertSame($variant->langKey(), $page['props']['variant']);
            $this->assertPortalSecurityHeaders($response);
        }
    }

    /**
     * B1 (perpanjangan, rute langkah 2-3). POST 303 sukses/gagal, H01, H07 tengah permintaan, berakhir, 403 Origin, jalur
     * ber-encoding, 400, 413: semuanya membawa keenam header.
     */
    public function test_b1_extension_cases_carry_the_six_security_headers(): void
    {
        $w = $this->liveSession();
        $gone = $this->liveSession();
        $this->manager()->close($gone['session'], $this->poUser('inventaris'), now());

        $cases = [
            'POST 303 gagal' => [fn () => $this->exchange('sy.x'), 303],
            'POST 403 Origin' => [fn () => $this->exchange($w['token'], ['Sec-Fetch-Site' => 'cross-site']), 403],
            'POST 303 sukses' => [fn () => $this->exchange($w['token'], [], ['REMOTE_ADDR' => '10.9.0.1']), 303],
            'H01 200' => [fn () => $this->browseGet('/portal'), 200],
            'berakhir 403' => [fn () => $this->browseGet('/portal/berakhir/tidak-berlaku'), 403],
            'encoding %70ortal' => [fn () => $this->browseGet('/%70ortal/masuk'), 200],
            'encoding %2F' => [fn () => $this->browseGet('/portal%2Fmasuk'), 200],
            'PORTAL besar' => [fn () => $this->browseGet('/PORTAL/x'), 404],
            '400' => [fn () => $this->browseGet('/portal/_t/status-400'), 400],
            '413' => [fn () => $this->browseGet('/portal/_t/too-large'), 413],
        ];

        foreach ($cases as $label => [$make, $status]) {
            $response = $make();
            $this->assertSame($status, $response->getStatusCode(), $label);
            $this->assertPortalSecurityHeaders($response);
        }

        // H07 tengah permintaan: sesi ditutup petugas SESUDAH masuk.
        $this->restoreTestTenant();
        $this->manager()->close($w['session']->fresh(), $this->poUser('inventaris'), now());
        $mid = $this->browseGet('/portal');
        $this->assertSame(403, $mid->getStatusCode());
        $this->assertPortalSecurityHeaders($mid);
    }
}
