<?php

namespace Tests\Feature\Portal;

use App\Contracts\PurchaseOrders\WorkSessionTerminator;
use App\Enums\PurchaseOrderStatus;
use App\Enums\WorkSessionEventType;
use App\Models\PurchaseOrder;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkSession;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use App\Support\Tenancy\TenantContext;
use App\Support\WorkSessions\WorkSessionManager;
use App\Support\WorkSessions\WorkSessionTiming;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Tests\Concerns\BuildsPortalWorld;
use Tests\Concerns\CapturesLogRecords;
use Tests\Support\WorkSessionManagerProbe;
use Tests\TestCase;

/**
 * Validasi ulang sesi portal pada setiap permintaan dan SCR-H01/H07 (checkpoint 6.7b, katalog F1-F12, H1, H5; ADR-0013 butir 9, 18).
 * Rute uji `portal/_t/guarded` berada DI DALAM `ValidatePortalSession` dan menghitung berapa kali handler berjalan.
 */
class PortalSessionValidationTest extends TestCase
{
    use BuildsPortalWorld, CapturesLogRecords, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPurchaseOrders();
        config(['app.debug' => false]);
        $this->registerPortalProbeRoutes();
        $this->registerValidatedProbeRoutes();
    }

    protected function tearDown(): void
    {
        $this->tearDownPurchaseOrders();
        unset($GLOBALS['portal_probe_hits']);

        parent::tearDown();
    }

    private function variantOf($response): string
    {
        $this->assertSame(403, $response->getStatusCode());
        $page = $this->portalPage($response);
        $this->assertSame('portal/session-ended', $page['component']);

        return $page['props']['variant'];
    }

    private function officer(): User
    {
        return $this->poUser('inventaris');
    }

    /** Masuk lalu pastikan rute berpagar (handler) terbuka. */
    private function enter(string $token): void
    {
        $this->signedInBrowser($token)->assertOk();
        $this->assertSame(200, $this->browseGet('/portal/_t/guarded')->getStatusCode());
    }

    public function test_h1_the_entry_page_props_are_exactly_the_whitelist_in_four_queries(): void
    {
        $w = $this->liveSession();
        $this->exchange($w['token'])->assertRedirect();
        DB::table('partners')->where('id', $this->vendor->id)->update(['deleted_at' => now()]);

        $count = 0;
        DB::listen(function () use (&$count): void {
            $count++;
        });

        $response = $this->browseGet('/portal');
        $page = $this->portalPage($response);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('portal/entry', $page['component']);
        $this->assertEqualsCanonicalizing(['locale', 'translations', 'mitra_name', 'po_number', 'can_enter'], array_keys($page['props']));
        $this->assertSame(Lang::get('portal'), $page['props']['translations']);
        $this->assertSame($this->vendor->name, $page['props']['mitra_name'], 'Mitra yang dibuang tetap tampil namanya.');
        $this->assertSame($w['order']->po_number, $page['props']['po_number']);
        $this->assertTrue($page['props']['can_enter']);
        $this->assertSame(4, $count, 'tenant + sesi + PO + Mitra');

        $this->assertStringNotContainsString($w['session']->token_hash ?? 'x', $response->getContent());
    }

    public function test_f1_a_session_closed_by_an_officer_is_refused_before_the_handler_and_the_portal_session_is_dropped(): void
    {
        $w = $this->liveSession();
        $this->enter($w['token']);
        $hits = $GLOBALS['portal_probe_hits'];

        $this->restoreTestTenant();
        $this->manager()->close($w['session'], $this->officer(), now());

        $this->assertSame('closed_by_officer', $this->variantOf($this->browseGet('/portal/_t/guarded')));
        $this->assertSame($hits, $GLOBALS['portal_probe_hits'], 'Handler tidak boleh berjalan.');
        $this->assertSame('reopen', $this->variantOf($this->browseGet('/portal')), 'Sesi portal di-invalidate: permintaan berikutnya netral.');
    }

    public function test_f2_reissuing_the_link_kills_every_device_that_entered_with_the_old_token(): void
    {
        $w = $this->liveSession();
        $this->enter($w['token']);
        $jar1 = $this->browserJar;
        $this->resetBrowser();
        $this->enter($w['token']);
        $jar2 = $this->browserJar;

        $this->restoreTestTenant();
        $new = $this->manager()->reissueLink($w['session'], $this->officer(), now());

        foreach ([$jar1, $jar2] as $jar) {
            $this->browserJar = $jar;
            $this->assertSame('invalid', $this->variantOf($this->browseGet('/portal')));
        }

        $this->resetBrowser();
        $this->assertSame(200, $this->signedInBrowser($new->reveal())->getStatusCode());
    }

    public function test_f3_a_cancelled_purchase_order_shows_the_po_cancelled_variant(): void
    {
        $w = $this->liveSession();
        $this->enter($w['token']);

        $this->restoreTestTenant();
        app(PurchaseOrderLifecycle::class)->cancel($w['order'], 'Batal', $w['order']->fresh()->revision, $this->poUser('admin'));

        $this->assertSame('po_cancelled', $this->variantOf($this->browseGet('/portal')));
    }

    public function test_f4_a_cancelled_po_whose_session_stayed_open_is_refused_as_invalid(): void
    {
        $w = $this->liveSession();
        $this->enter($w['token']);

        $this->restoreTestTenant();
        $this->app->bind(WorkSessionTerminator::class, fn () => new class implements WorkSessionTerminator
        {
            public function terminateForCancellation(PurchaseOrder $order, User $by): void {}
        });
        app(PurchaseOrderLifecycle::class)->cancel($w['order'], 'Batal', $w['order']->fresh()->revision, $this->poUser('admin'));
        $this->assertNull(DB::table('work_sessions')->where('id', $w['session']->id)->value('closed_at'), 'Prasyarat: celah, sesi masih terbuka.');

        $this->assertSame('invalid', $this->variantOf($this->browseGet('/portal')));
    }

    public function test_f5_a_finished_or_closed_purchase_order_makes_the_token_invalid_without_closing_the_session(): void
    {
        foreach ([PurchaseOrderStatus::Selesai, PurchaseOrderStatus::Ditutup] as $status) {
            $this->resetBrowser();
            $w = $this->liveSession();
            $this->enter($w['token']);

            $this->restoreTestTenant();
            $order = $w['order'];
            foreach ([PurchaseOrderStatus::DalamPengerjaan, PurchaseOrderStatus::Selesai, PurchaseOrderStatus::Ditutup] as $step) {
                // 6.11a: Selesai/Ditutup dengan sesi terbuka tak terjangkau lewat pintu resmi (DA-6.11-1); penjaga dilepas untuk membuktikan lapis status PO.
                $order = $this->unguardedProbe()->move($order->fresh(), $step, $this->poUser(), documentPath: $step === PurchaseOrderStatus::Ditutup ? 'purchase-orders/uji/konfirmasi.pdf' : null);

                if ($step === $status) {
                    break;
                }
            }

            $this->assertSame('invalid', $this->variantOf($this->browseGet('/portal')), $status->value);
            $this->assertNull(DB::table('work_sessions')->where('id', $w['session']->id)->value('closed_at'));
        }
    }

    public function test_f6_an_inactive_tenant_makes_the_session_invalid(): void
    {
        $w = $this->liveSession();
        $this->enter($w['token']);
        Tenant::query()->whereKey($this->tenant->id)->update(['is_active' => false]);

        $this->assertSame('invalid', $this->variantOf($this->browseGet('/portal')));
    }

    /**
     * F7 + F8. Batas 60 hari: 1 detik sebelum batas = 200; tepat pada batas = varian otomatis dan baris `otomatis` ditulis
     * (anchor `opened` atau `first_work`). F8: bila penulisan gagal, penolakan tetap berjalan dan `closed_at` tetap kosong.
     */
    public function test_f7_f8_the_sixty_day_boundary_and_a_failing_auto_close(): void
    {
        $open = $this->liveSession();
        $work = $this->liveSession();
        DB::table('work_sessions')->where('id', $work['session']->id)->update(['first_work_at' => now()]);
        $broken = $this->liveSession();

        $this->restoreTestTenant();
        $deadline = WorkSessionTiming::deadlineInstant($open['session']->fresh());
        $this->assertSame('2026-12-13 17:00:00', $deadline->format('Y-m-d H:i:s'), 'Batas = 00:00 WIB D+60.');

        $this->travelTo($deadline->subSecond());
        $jars = [];
        foreach (['open' => $open, 'work' => $work, 'broken' => $broken] as $label => $w) {
            $this->resetBrowser();
            $this->assertSame(200, $this->signedInBrowser($w['token'], ['REMOTE_ADDR' => '10.30.0.'.count($jars)])->getStatusCode(), $label);
            $jars[$label] = $this->browserJar;
        }

        $this->travelTo($deadline);

        $this->browserJar = $jars['open'];
        $this->assertSame('auto_after_open', $this->variantOf($this->browseGet('/portal')));
        $this->assertSame('otomatis', DB::table('work_sessions')->where('id', $open['session']->id)->value('closed_reason'));

        $this->browserJar = $jars['work'];
        $this->assertSame('auto_after_work', $this->variantOf($this->browseGet('/portal')));
        $this->assertSame('otomatis', DB::table('work_sessions')->where('id', $work['session']->id)->value('closed_reason'));

        // F8: penulisan gagal; penolakan tetap, baris tidak tertulis, galat dilaporkan tanpa token.
        $handler = $this->captureLogRecords();
        $probe = new WorkSessionManagerProbe;
        $probe->failOn = WorkSessionEventType::Closed;
        $this->app->instance(WorkSessionManager::class, $probe);

        $this->browserJar = $jars['broken'];
        $this->assertSame('auto_after_open', $this->variantOf($this->browseGet('/portal')));
        $this->assertNull(DB::table('work_sessions')->where('id', $broken['session']->id)->value('closed_at'));
        $this->assertNotEmpty($handler->getRecords());
        $this->assertStringNotContainsString(explode('.', $broken['token'], 2)[1], json_encode(array_map(fn ($r) => $r->message.json_encode($r->context, JSON_PARTIAL_OUTPUT_ON_ERROR), $handler->getRecords())));
    }

    /**
     * F9. Penutupan otomatis berjalan sebagai transaksi pendek SENDIRI, tidak bersarang di transaksi lain.
     */
    public function test_f9_the_automatic_close_is_not_nested_in_another_transaction(): void
    {
        $w = $this->liveSession();
        $this->restoreTestTenant();
        $deadline = WorkSessionTiming::deadlineInstant($w['session']->fresh());
        $this->travelTo($deadline->subSecond());
        $this->signedInBrowser($w['token'])->assertOk();
        $this->travelTo($deadline);

        $recorder = new class extends WorkSessionManager
        {
            public ?int $level = null;

            public function closeIfExpired(WorkSession $session, CarbonInterface $now): bool
            {
                $this->level = DB::transactionLevel();

                return parent::closeIfExpired($session, $now);
            }
        };
        $this->app->instance(WorkSessionManager::class, $recorder);
        $base = DB::transactionLevel();

        $this->variantOf($this->browseGet('/portal'));

        $this->assertSame($base, $recorder->level);
    }

    public function test_f10_a_request_without_cookies_gets_the_neutral_page_with_zero_queries(): void
    {
        $this->liveSession();
        $count = 0;
        DB::listen(function () use (&$count): void {
            $count++;
        });

        $response = $this->browseGet('/portal/_t/guarded');

        $this->assertSame('reopen', $this->variantOf($response));
        $this->assertSame(0, $count);
        $this->assertSame(0, $GLOBALS['portal_probe_hits']);
    }

    public function test_f11_a_forged_session_payload_with_a_foreign_tenant_is_invalid(): void
    {
        $w = $this->liveSession();
        $hash = (string) DB::table('work_sessions')->where('id', $w['session']->id)->value('token_hash');
        $this->browseGet('/portal/_t/forge?'.http_build_query(['ws' => $w['session']->id, 'tenant' => $this->other->id, 'hash' => $hash]));

        $this->assertSame('invalid', $this->variantOf($this->browseGet('/portal/_t/guarded')));
        $this->assertSame(0, $GLOBALS['portal_probe_hits']);

        // Kontrol positif: payload yang sama dengan tenant yang benar lolos.
        $this->browseGet('/portal/_t/forge?'.http_build_query(['ws' => $w['session']->id, 'tenant' => $this->tenant->id, 'hash' => $hash]));
        $this->assertSame(200, $this->browseGet('/portal/_t/guarded')->getStatusCode());
    }

    public function test_f12_the_tenant_context_is_cleared_before_and_after_every_portal_request(): void
    {
        $w = $this->liveSession();
        $this->restoreTestTenant();
        $this->assertTrue(app(TenantContext::class)->has(), 'Prasyarat: konteks petugas masih terpasang dari permintaan sebelumnya.');

        $count = 0;
        DB::listen(function () use (&$count): void {
            $count++;
        });
        $this->browseGet('/portal');
        $this->assertSame(0, $count, 'Tanpa cookie: nol kueri, konteks basi tidak dipakai.');
        $this->assertFalse(app(TenantContext::class)->has());

        $this->signedInBrowser($w['token'])->assertOk();
        $this->assertFalse(app(TenantContext::class)->has(), 'Sesudah permintaan portal sah konteks harus lepas.');
    }

    public function test_h5_a_portal_request_leaves_the_application_session_untouched(): void
    {
        $w = $this->liveSession();
        $before = app('session')->all();

        $this->signedInBrowser($w['token'])->assertOk();

        $this->assertSame($before, app('session')->all());
        $this->assertFalse(app('session')->has(TenantContext::SESSION_KEY));
    }

    public function test_the_portal_ended_page_for_a_valid_closed_state_is_reachable_from_the_exchange_redirect(): void
    {
        $w = $this->liveSession();
        $this->restoreTestTenant();
        $this->manager()->close($w['session'], $this->officer(), now());

        $response = $this->exchange($w['token']);
        $follow = $this->browseGet((string) parse_url((string) $response->headers->get('Location'), PHP_URL_PATH));

        $this->assertSame('closed_by_officer', $this->variantOf($follow));
    }
}
