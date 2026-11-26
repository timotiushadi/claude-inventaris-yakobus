<?php

namespace Tests\Feature\Portal;

use App\Enums\PurchaseOrderStatus;
use App\Exceptions\PurchaseOrderException;
use App\Exceptions\VendorProposalException;
use App\Exceptions\VendorWorkException;
use App\Exceptions\WorkSessionException;
use App\Http\Middleware\Portal\PortalResponseHeaders;
use App\Models\PurchaseOrder;
use App\Models\Tenant;
use App\Models\WorkSession;
use App\Support\Portal\PortalJsonError;
use App\Support\Portal\PortalRequest;
use App\Support\Portal\PortalVisit;
use App\Support\Portal\PortalWriteResponder;
use App\Support\Tenancy\TenantContext;
use App\Support\WorkSessions\WorkSessionTiming;
use Closure;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use PDOException;
use ReflectionClass;
use Tests\Concerns\BuildsPortalWorld;
use Tests\Concerns\CapturesLogRecords;
use Tests\TestCase;
use Throwable;

/**
 * Kontrak JSON server Portal Vendor (checkpoint 6.8b langkah 1, katalog B5, B7, B7b, B8a, B12, B14, B15, B17, B19, B20; rencana
 * `docs/handoff/2026-11-12-fase-6-8b-rencana.md` M1-M4). Rute tulis nyata baru ada di langkah 4: di sini rute uji DI DALAM
 * `ValidatePortalSession` (grup `portal.session` penuh, `throttle:portal-page`, `portal.json`) memainkan tumpukan middleware
 * yang sama; B5 diulang terhadap rute nyata di langkah 4.
 */
class PortalJsonContractTest extends TestCase
{
    use BuildsPortalWorld, CapturesLogRecords, RefreshDatabase;

    /** Berapa kali handler rute tulis uji berjalan (bukti penjaga middleware menolak SEBELUM handler). */
    private int $hits = 0;

    /** @var Closure(): array<string, mixed> */
    private Closure $write;

    private ?Throwable $toThrow = null;

    private ?PortalVisit $lastVisit = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPurchaseOrders();
        config(['app.debug' => false]);
        $this->registerPortalProbeRoutes();
        $this->write = fn (): array => ['result' => 'ok'];

        Route::middleware('portal.session')->group(function (): void {
            Route::post('portal/_t/write', function (Request $request) {
                $this->hits++;
                $visit = $request->attributes->get(PortalVisit::ATTRIBUTE);
                $this->assertInstanceOf(PortalVisit::class, $visit);
                $this->lastVisit = $visit;

                return app(PortalWriteResponder::class)->run('probe', $visit, $this->write);
            })->middleware(['throttle:portal-page', 'portal.json']);

            // Tanpa `portal.json`: jalur pengecualian yang lolos dari responder dan jalur HTML.
            Route::post('portal/_t/throw', function (): never {
                $this->hits++;
                throw $this->toThrow;
            });
            Route::get('portal/_t/read', function () {
                $this->hits++;

                return response()->json(['ok' => true]);
            })->middleware('throttle:portal-page');
            Route::get('portal/_t/photo', fn () => response()->json(['ok' => true]))->middleware('throttle:portal-photo');
            Route::get('portal/_t/csp/{kind}', fn (string $kind) => response('x')->header('Content-Security-Policy', match ($kind) {
                'sandbox' => PortalResponseHeaders::PHOTO_POLICY,
                'sandbox-loose' => 'sandbox allow-scripts allow-same-origin; script-src *',
                default => "default-src * 'unsafe-inline'",
            }));
        });
    }

    protected function tearDown(): void
    {
        $this->tearDownPurchaseOrders();

        parent::tearDown();
    }

    /**
     * Masuk dengan token lalu ambil cookie CSRF portal; mengembalikan dunia uji.
     *
     * @return array<string, mixed>
     */
    private function enter(PurchaseOrderStatus $status = PurchaseOrderStatus::Terbit): array
    {
        $w = $this->liveSession($status);
        $this->exchange($w['token'])->assertRedirect();
        $this->browseGet('/portal/_t/token')->assertOk();

        return $w;
    }

    /**
     * @param  array<string, string|null>  $headers
     */
    private function postWrite(array $headers = []): TestResponse
    {
        return $this->browseJson('POST', '/portal/_t/write', [], $headers);
    }

    private function variantOf(TestResponse $response): string
    {
        $this->assertSame(403, $response->getStatusCode());
        $page = $this->portalPage($response);
        $this->assertSame('portal/session-ended', $page['component']);

        return $page['props']['variant'];
    }

    /**
     * B5. POST tanpa `X-Portal-Xsrf`, atau hanya dengan `X-XSRF-TOKEN` aplikasi (nilai SAH untuk sesi portal), = 419 JSON dengan
     * header keamanan lengkap dan handler tidak berjalan; kontrol positif: header portal sah = 200.
     */
    public function test_b5_a_json_write_without_the_portal_csrf_header_is_419(): void
    {
        $this->enter();
        $token = (string) $this->browseGet('/portal/_t/token')->json('token');

        foreach ([['X-Portal-Xsrf' => null], ['X-Portal-Xsrf' => null, 'X-XSRF-TOKEN' => $token, 'X-CSRF-TOKEN' => $token]] as $headers) {
            $response = $this->postWrite($headers);

            $this->assertSame(419, $response->getStatusCode());
            $this->assertSame(['reason' => 'csrf_mismatch'], $response->json());
            $this->assertPortalSecurityHeaders($response);
        }

        $this->assertSame(0, $this->hits, 'Handler tidak boleh berjalan.');

        $ok = $this->postWrite();
        $this->assertSame(200, $ok->getStatusCode());
        $this->assertSame(['result' => 'ok'], $ok->json());
    }

    /**
     * B7 (M1). Sesi ditutup petugas / tautan diterbitkan ulang / PO Selesai: POST JSON = 403 `session_ended`, handler tidak
     * berjalan, muatan sesi portal TIDAK berubah; GET berikutnya merender varian SCR-H07 yang benar lalu menghapus sesi.
     */
    public function test_b7_a_json_403_does_not_drop_the_portal_session_and_the_next_page_shows_the_right_variant(): void
    {
        $cases = [
            'closed_by_officer' => function (array $w): void {
                $this->manager()->close($w['session'], $this->poUser('inventaris'), now());
            },
            'invalid_reissued' => function (array $w): void {
                $this->manager()->reissueLink($w['session'], $this->poUser('inventaris'), now());
            },
            'invalid_finished' => function (array $w): void {
                $order = $w['order'];

                // 6.11a: Selesai dengan sesi terbuka tak terjangkau lewat pintu resmi (DA-6.11-1); penjaga dilepas.
                foreach ([PurchaseOrderStatus::DalamPengerjaan, PurchaseOrderStatus::Selesai] as $step) {
                    $order = $this->unguardedProbe()->move($order->fresh(), $step, $this->poUser());
                }
            },
            'invalid_inactive_tenant' => function (array $w): void {
                Tenant::query()->whereKey($this->tenant->id)->update(['is_active' => false]);
            },
        ];

        foreach ($cases as $label => $end) {
            $this->resetBrowser();
            $w = $this->enter();
            $this->assertSame(200, $this->postWrite()->getStatusCode(), $label);
            $before = $this->portalSessionData();
            $this->assertArrayHasKey('portal', $before);
            $hits = $this->hits;

            $this->restoreTestTenant();
            $end($w);

            $response = $this->postWrite();
            $this->assertSame(403, $response->getStatusCode(), $label);
            $this->assertSame(['reason' => 'session_ended'], $response->json(), $label);
            $this->assertPortalSecurityHeaders($response);
            $this->assertSame($hits, $this->hits, "{$label}: handler tidak boleh berjalan.");
            $this->assertSame($before, $this->portalSessionData(), "{$label}: sesi portal tidak boleh dihapus oleh 403 JSON.");
            $this->assertFalse(app(TenantContext::class)->has(), "{$label}: konteks tenant harus kosong sesudah permintaan.");

            $this->assertSame(str_starts_with($label, 'invalid') ? 'invalid' : $label, $this->variantOf($this->browseGet('/portal')), $label);
            $this->assertSame('reopen', $this->variantOf($this->browseGet('/portal')), "{$label}: GET kedua sesudah sesi dihapus.");
        }
    }

    /**
     * B7b. Sesi lewat batas 60 hari: POST JSON = 403 dan `closed_reason = otomatis` ditulis di basis data; nol baris kerja.
     */
    public function test_b7b_an_expired_session_is_refused_in_json_and_closed_automatically(): void
    {
        $w = $this->liveSession();
        $this->restoreTestTenant();
        $deadline = WorkSessionTiming::deadlineInstant($w['session']->fresh());

        $this->travelTo($deadline->subSecond());
        $this->exchange($w['token'])->assertRedirect();
        $this->browseGet('/portal/_t/token')->assertOk();
        $this->assertSame(200, $this->postWrite()->getStatusCode());
        $hits = $this->hits;
        $before = $this->portalSessionData();

        $this->travelTo($deadline);
        $response = $this->postWrite();

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame(['reason' => 'session_ended'], $response->json());
        $this->assertSame($hits, $this->hits);
        $this->assertSame('otomatis', DB::table('work_sessions')->where('id', $w['session']->id)->value('closed_reason'));
        $this->assertSame(0, DB::table('vendor_work_items')->count());
        $this->assertSame($before, $this->portalSessionData(), 'Sesi portal tidak dihapus.');
    }

    /**
     * B8a. Badan melebihi `post_max_size`: `ValidatePostSize` menolak SEBELUM sesi dan CSRF; renderer menjawab 413 JSON
     * `photo_too_large` dan header keamanan portal tetap ada.
     */
    public function test_b8a_an_oversized_body_is_413_json_with_the_security_headers(): void
    {
        $this->enter();
        $limit = (string) ini_get('post_max_size');

        if ($limit === '0' || $limit === '-1') {
            $this->markTestSkipped('post_max_size tidak dibatasi pada php.ini ini.');
        }

        $hits = $this->hits;
        $response = $this->browseUpload('/portal/_t/write', [], [], [], ['CONTENT_LENGTH' => 9_000_000_000_000]);

        $this->assertSame(413, $response->getStatusCode());
        $this->assertSame(['reason' => 'photo_too_large'], $response->json());
        $this->assertPortalSecurityHeaders($response);
        $this->assertSame($hits, $this->hits);
    }

    /**
     * B12. Batas laju: permintaan melewati `page_per_minute` = 429 JSON `rate_limited` + `Retry-After`, GET = halaman 429; penyaji
     * foto memakai penghitung TERPISAH (`photo_per_minute`).
     */
    public function test_b12_the_page_limit_answers_json_and_html_and_the_photo_limit_is_separate(): void
    {
        config(['inventory.portal.rate_limits.page_per_minute' => 3, 'inventory.portal.rate_limits.photo_per_minute' => 2]);
        $this->enter();

        for ($i = 0; $i < 3; $i++) {
            $this->assertSame(200, $this->postWrite()->getStatusCode(), "permintaan {$i}");
        }

        $limited = $this->postWrite();
        $this->assertSame(429, $limited->getStatusCode());
        $this->assertSame(['reason' => 'rate_limited'], $limited->json());
        $this->assertNotNull($limited->headers->get('Retry-After'));
        $this->assertPortalSecurityHeaders($limited);

        $page = $this->browseGet('/portal/_t/read');
        $this->assertSame(429, $page->getStatusCode());
        $this->assertSame('portal/error', $this->portalPage($page)['component']);
        $this->assertSame(429, $this->portalPage($page)['props']['status']);

        $this->assertSame(200, $this->browseGet('/portal/_t/photo')->getStatusCode(), 'Penyaji foto tidak ikut habis.');
        $this->assertSame(200, $this->browseGet('/portal/_t/photo')->getStatusCode());
        $this->assertSame(429, $this->browseGet('/portal/_t/photo')->getStatusCode());
    }

    /**
     * M3. CSP yang diawali `sandbox` (penyaji foto) dipertahankan; CSP lain dari kode mana pun selalu ditimpa kebijakan portal.
     */
    public function test_m3_a_sandbox_csp_is_kept_and_any_other_csp_is_overwritten(): void
    {
        $this->enter();

        $this->assertSame("sandbox; default-src 'none'", $this->browseGet('/portal/_t/csp/sandbox')->headers->get('Content-Security-Policy'));

        // Awalan `sandbox` yang longgar BUKAN kebijakan foto: ditimpa.
        $looseSandbox = $this->browseGet('/portal/_t/csp/sandbox-loose');
        $this->assertPortalSecurityHeaders($looseSandbox);
        $this->assertStringNotContainsString('allow-scripts', (string) $looseSandbox->headers->get('Content-Security-Policy'));

        $loose = $this->browseGet('/portal/_t/csp/loose');
        $this->assertPortalSecurityHeaders($loose);
        $this->assertStringNotContainsString('unsafe-inline', (string) $loose->headers->get('Content-Security-Policy'));
        $this->assertSame('nosniff', $this->browseGet('/portal/_t/csp/sandbox')->headers->get('X-Content-Type-Options'));
    }

    /**
     * Pembaca badan JSON: hanya objek JSON yang diterima (objek kosong sah); badan kosong, rusak, daftar, dan skalar = null;
     * query string tidak ikut terbaca.
     */
    public function test_the_json_object_reader_accepts_only_json_objects(): void
    {
        $read = fn (string $body): ?array => PortalRequest::jsonObject(Request::create('/portal/x?query=1', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], $body));

        $this->assertSame(['a' => 1, 'b' => [2]], $read('{"a":1,"b":[2]}'));
        $this->assertSame([], $read('{}'));

        foreach (['', '{rusak', '[1,2]', '[]', '"teks"', '12', 'null'] as $body) {
            $this->assertNull($read($body), "badan: {$body}");
        }
    }

    /**
     * Kunjungan yang dipasang middleware membawa sidik sesi portal apa adanya dan waktu UTC yang dibekukan sekali per permintaan.
     */
    public function test_the_visit_carries_the_presented_hash_and_the_frozen_request_time(): void
    {
        $w = $this->enter();
        $this->freezeTime();

        $this->assertSame(200, $this->postWrite()->getStatusCode());

        $this->assertNotNull($this->lastVisit);
        $this->assertSame(DB::table('work_sessions')->where('id', $w['session']->id)->value('token_hash'), $this->lastVisit->presentedHash);
        $this->assertSame($w['session']->id, $this->lastVisit->session->id);
        $this->assertSame('UTC', $this->lastVisit->now->timezoneName);
        $this->assertSame(now()->getTimestamp(), $this->lastVisit->now->getTimestamp());
    }

    /**
     * B14. PO Dalam Pengerjaan lolos validasi sesi (status lewat `WorkSessionManager::statusAllowsSessions()`).
     */
    public function test_b14_an_in_progress_purchase_order_passes_the_session_gate(): void
    {
        $this->enter(PurchaseOrderStatus::DalamPengerjaan);

        $response = $this->postWrite();

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(1, $this->hits);
    }

    /**
     * B15. POST tanpa `Accept` JSON, atau kunjungan Inertia (`X-Inertia`), = 406 JSON `not_acceptable` (bukan 302) sebelum
     * handler. Kunjungan Inertia ke sesi yang berakhir tetap dijawab halaman SCR-H07, bukan JSON (`wantsJson` mengecualikannya).
     */
    public function test_b15_a_write_that_does_not_ask_for_json_is_406_and_inertia_visits_keep_html(): void
    {
        $w = $this->enter();

        foreach ([['Accept' => null], ['X-Inertia' => 'true']] as $headers) {
            $response = $this->postWrite($headers);

            $this->assertSame(406, $response->getStatusCode());
            $this->assertSame(['reason' => 'not_acceptable'], $response->json());
            $this->assertNull($response->headers->get('Location'));
        }

        $this->assertSame(0, $this->hits, 'Nol tulisan.');

        $this->restoreTestTenant();
        $this->manager()->close($w['session'], $this->poUser('inventaris'), now());
        $inertia = $this->browseGet('/portal', ['X-Inertia' => 'true', 'Accept' => 'application/json', 'X-Inertia-Version' => '']);

        $this->assertSame(403, $inertia->getStatusCode());
        $this->assertSame('portal/session-ended', $inertia->json('component'));
    }

    /**
     * B19 (M2). Pengecualian domain yang lolos dari responder tidak boleh berubah menjadi 422 berteks `ui` atau pengalihan;
     * lewat responder dijawab sesuai tabel kontrak.
     */
    public function test_b19_domain_exceptions_never_leak_as_ui_validation_or_redirects(): void
    {
        $this->enter();
        $before = $this->portalSessionData();

        // Lewat responder: WorkSessionException session_closed = 403; PurchaseOrderException = 500.
        $this->write = function (): never {
            throw WorkSessionException::sessionClosed('ws-1', 'po-1');
        };
        $closed = $this->postWrite();
        $this->assertSame(403, $closed->getStatusCode());
        $this->assertSame(['reason' => 'session_ended'], $closed->json());

        $this->write = function (): never {
            throw PurchaseOrderException::staleRevision('po-1');
        };
        $po = $this->postWrite();
        $this->assertSame(500, $po->getStatusCode());
        $this->assertSame(['reason' => 'server_error'], $po->json());

        // Lolos dari responder (MAJOR-1): `render()` kedua pengecualian mengembalikan null di jalur portal, jadi renderer menjawab
        // 500 `server_error` (JSON) / halaman 500 (HTML): tanpa Location, tanpa teks `ui`, konflik maupun bukan.
        $leaks = [
            WorkSessionException::sessionClosed('ws-1', 'po-1'),
            WorkSessionException::mitraUnavailable('po-1', 'm-1'),
            PurchaseOrderException::staleRevision('po-1'),
            new PurchaseOrderException('x', PurchaseOrderException::REASON_CANCEL_REASON_REQUIRED),
        ];

        foreach ($leaks as $exception) {
            $this->toThrow = $exception;
            $label = $exception::class.':'.$exception->reason;

            $json = $this->browseJson('POST', '/portal/_t/throw');
            $this->assertSame(500, $json->getStatusCode(), $label);
            $this->assertSame(['reason' => 'server_error'], $json->json(), $label);
            $this->assertNull($json->headers->get('Location'), $label);

            $html = $this->browseJson('POST', '/portal/_t/throw', [], ['Accept' => null]);
            $this->assertSame(500, $html->getStatusCode(), $label);
            $this->assertNull($html->headers->get('Location'), $label);
            $this->assertSame('portal/error', $this->portalPage($html)['component'], $label);
            $this->assertSame(500, $this->portalPage($html)['props']['status'], $label);
            $this->assertStringNotContainsString(__('ui.work_session.errors.session_closed'), (string) $html->getContent(), $label);
            $this->assertStringNotContainsString(__('ui.purchase_order.flash.stale_revision'), (string) $json->getContent(), $label);
        }

        // MINOR-1: cabang responder yang dijawab 500 tercatat ERROR (pengecualian domain tak terduga), bukan hanya INFO.
        $handler = $this->captureLogRecords();
        $this->write = function (): never {
            throw PurchaseOrderException::staleRevision('po-1');
        };
        $this->assertSame(500, $this->postWrite()->getStatusCode());
        $errors = array_filter($handler->getRecords(), fn ($r): bool => $r->level->name === 'Error');
        $this->assertNotEmpty($errors);

        $this->assertSame($before, $this->portalSessionData(), 'Cookie sesi portal tidak boleh bertambah.');
    }

    /**
     * S14p (6.9b-2, MAJOR-1 untuk pengecualian usulan): `VendorProposalException` (konflik, validasi, tanpa alasan) yang lolos dari
     * responder tidak merender dirinya di portal: JSON = 500 `server_error` tanpa Location, HTML = halaman 500 portal; cookie sesi
     * portal tidak bertambah dan teks `ui.status_proposal.*` tidak muncul.
     */
    public function test_s14p_proposal_exceptions_never_leak_as_ui_validation_or_redirects(): void
    {
        $this->enter();
        $before = $this->portalSessionData();
        $leaks = [
            VendorProposalException::alreadyDecided('p-1'),
            VendorProposalException::poNotActive('p-1'),
            VendorProposalException::noteRequired(),
            VendorProposalException::noteTooLong(1000),
            VendorProposalException::tenantMismatch(),
        ];

        foreach ($leaks as $exception) {
            $this->toThrow = $exception;
            $label = $exception->reason ?? 'tanpa-alasan';

            $json = $this->browseJson('POST', '/portal/_t/throw');
            $this->assertSame(500, $json->getStatusCode(), $label);
            $this->assertSame(['reason' => 'server_error'], $json->json(), $label);
            $this->assertNull($json->headers->get('Location'), $label);

            $html = $this->browseJson('POST', '/portal/_t/throw', [], ['Accept' => null]);
            $this->assertSame(500, $html->getStatusCode(), $label);
            $this->assertNull($html->headers->get('Location'), $label);
            $this->assertSame('portal/error', $this->portalPage($html)['component'], $label);

            foreach (['flash.already_decided', 'flash.po_not_active', 'errors.note_required'] as $key) {
                $text = __('ui.status_proposal.'.$key);
                $this->assertStringNotContainsString($text, (string) $json->getContent(), "{$label}: {$key}");
                $this->assertStringNotContainsString($text, (string) $html->getContent(), "{$label}: {$key}");
            }
        }

        $this->assertSame($before, $this->portalSessionData(), 'Cookie sesi portal tidak boleh bertambah.');
    }

    /**
     * B20. `ValidationException` dari rute portal: JSON = 422 `{reason:'invalid'}` tanpa `errors`; HTML = halaman 400; tanpa
     * pengalihan dan tanpa input lama di cookie sesi portal.
     */
    public function test_b20_a_validation_exception_on_a_portal_route_is_a_safety_net_response(): void
    {
        $this->enter();
        $before = $this->portalSessionData();
        $this->toThrow = ValidationException::withMessages(['token' => 'Rahasia-yang-tidak-boleh-dipantulkan']);

        $json = $this->browseJson('POST', '/portal/_t/throw', ['token' => 'Rahasia-yang-tidak-boleh-dipantulkan']);
        $this->assertSame(422, $json->getStatusCode());
        $this->assertSame(['reason' => 'invalid'], $json->json());
        $this->assertStringNotContainsString('Rahasia', (string) $json->getContent());
        $this->assertPortalSecurityHeaders($json);

        $html = $this->browseJson('POST', '/portal/_t/throw', ['token' => 'Rahasia-yang-tidak-boleh-dipantulkan'], ['Accept' => null]);
        $this->assertSame(400, $html->getStatusCode());
        $this->assertNull($html->headers->get('Location'));
        $this->assertSame('portal/error', $this->portalPage($html)['component']);
        $this->assertSame(400, $this->portalPage($html)['props']['status']);
        $this->assertStringNotContainsString('Rahasia', (string) $html->getContent());

        $this->assertSame($before, $this->portalSessionData(), 'Tidak ada input lama atau galat di cookie sesi portal.');
    }

    /**
     * Tabel kontrak §4.3 lewat `PortalWriteResponder`: tiap alasan penulis dipetakan ke status dan badan yang benar; konkurensi
     * 409 dengan log tanpa sidik; galat lain 500.
     */
    public function test_responder_maps_every_writer_outcome_to_the_contract_table(): void
    {
        $this->enter();
        $cases = [];

        foreach (VendorWorkException::CONFLICT_REASONS as $reason) {
            $cases["conflict {$reason}"] = [new VendorWorkException('x', $reason), 409, ['reason' => $reason]];
        }

        $cases += [
            'not_in_po' => [VendorWorkException::notInPurchaseOrder('po', 'ws'), 404, ['reason' => 'not_in_po']],
            'session_ended' => [VendorWorkException::sessionEnded('po', 'ws'), 403, ['reason' => 'session_ended']],
            'invalid' => [VendorWorkException::invalid(['urgent_note' => ['required']]), 422, ['reason' => 'invalid', 'errors' => ['urgent_note' => ['required']]]],
            'photo_type' => [VendorWorkException::photoType(), 422, ['reason' => 'invalid', 'errors' => ['photo' => ['photo_type']]]],
            'photo_heic' => [VendorWorkException::photoHeic(), 422, ['reason' => 'invalid', 'errors' => ['photo' => ['photo_heic']]]],
            'photo_pixels' => [VendorWorkException::photoPixels(), 422, ['reason' => 'invalid', 'errors' => ['photo' => ['photo_pixels']]]],
            'tanpa reason' => [VendorWorkException::tenantMismatch(), 500, ['reason' => 'server_error']],
            'session lain' => [WorkSessionException::sessionAlreadyOpen('po'), 500, ['reason' => 'server_error']],
            'sesi hilang' => [(new ModelNotFoundException)->setModel(WorkSession::class), 403, ['reason' => 'session_ended']],
            'PO hilang' => [(new ModelNotFoundException)->setModel(PurchaseOrder::class), 403, ['reason' => 'session_ended']],
            'model lain hilang' => [(new ModelNotFoundException)->setModel(Tenant::class), 500, ['reason' => 'server_error']],
            'galat lain' => [new QueryException('mysql', 'select 1', [], new PDOException('SQLSTATE[23000]: duplikat')), 500, ['reason' => 'server_error']],
        ];

        foreach ($cases as $label => [$exception, $status, $body]) {
            $this->write = function () use ($exception): never {
                throw $exception;
            };
            $response = $this->postWrite();

            $this->assertSame($status, $response->getStatusCode(), $label);
            $this->assertSame($body, $response->json(), $label);
        }

        // Konkurensi: 409 `concurrency_retry`, log WARNING berisi id sesi dan PO ditambah jenis dan pesan pengecualian (pesan memuat
        // binding SQL penulis: diterima, m10; bukti bahwa sidik tidak pernah menjadi binding ada di B9 dengan penulis sungguhan).
        $handler = $this->captureLogRecords();
        $this->write = function (): never {
            throw new QueryException('mysql', 'update x set a = ?', ['catatan-vendor'], new PDOException('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock'));
        };
        $retry = $this->postWrite();

        $this->assertSame(409, $retry->getStatusCode());
        $this->assertSame(['reason' => 'concurrency_retry'], $retry->json());
        $warnings = array_values(array_filter($handler->getRecords(), fn ($r): bool => $r->level->name === 'Warning'));
        $this->assertCount(1, $warnings);
        $this->assertEqualsCanonicalizing(['action', 'work_session_id', 'purchase_order_id', 'exception', 'message'], array_keys($warnings[0]->context));
    }

    /**
     * B17. Paritas statis: setiap alasan dan kode isian yang dapat dihasilkan server punya teks `portal.reason.*` /
     * `portal.field_error.*`, tidak ada teks yatim, dan setiap alasan penulis 6.8a dikenal kontrak. Kontrol positif: kunci
     * fiktif terdeteksi.
     */
    public function test_b17_every_server_reason_and_field_error_has_a_portal_text(): void
    {
        $missing = fn (array $codes, array $texts): array => array_values(array_diff($codes, array_keys($texts)));

        $this->assertSame(['tidak_ada'], $missing(['tidak_ada', 'required'], Lang::get('portal.field_error')), 'Kontrol positif.');

        $reasons = PortalJsonError::reasons();
        $fields = PortalJsonError::fieldErrors();
        $this->assertSame([], $missing($reasons, Lang::get('portal.reason')));
        $this->assertSame([], $missing($fields, Lang::get('portal.field_error')));
        $this->assertSame([], array_values(array_diff(array_keys(Lang::get('portal.reason')), $reasons)), 'Teks alasan yatim.');
        $this->assertSame([], array_values(array_diff(array_keys(Lang::get('portal.field_error')), $fields)), 'Teks kode isian yatim.');

        foreach (array_merge(Lang::get('portal.reason'), Lang::get('portal.field_error')) as $code => $text) {
            $this->assertIsString($text);
            $this->assertNotSame('', $text, (string) $code);
        }

        // Setiap alasan penulis 6.8a (REASON_*) harus dikenal sebagai alasan atau kode isian.
        $known = array_merge($reasons, $fields);

        foreach ((new ReflectionClass(VendorWorkException::class))->getConstants() as $name => $value) {
            if (str_starts_with($name, 'REASON_')) {
                $this->assertContains($value, $known, "VendorWorkException::{$name}");
            }
        }

        // Setiap kode galat isian yang ditulis recorder (`$errors[isian][] = 'kode'`) dikenal kontrak.
        preg_match_all('/\]\[\]\s*=\s*\'([a-z_]+)\'/', (string) file_get_contents(app_path('Support/VendorWork/VendorWorkRecorder.php')), $matches);
        $this->assertNotEmpty($matches[1]);

        foreach (array_unique($matches[1]) as $code) {
            $this->assertContains($code, $fields, "Kode isian recorder: {$code}");
        }

        // Status tiap alasan: konflik 409, bukan 500 kecuali server_error; status bawaan penangan punya alasan yang dikenal.
        foreach (VendorWorkException::CONFLICT_REASONS as $reason) {
            $this->assertSame(409, PortalJsonError::statusFor($reason), $reason);
        }

        foreach ($reasons as $reason) {
            $this->assertTrue($reason === PortalJsonError::SERVER_ERROR || PortalJsonError::statusFor($reason) !== 500, $reason);
        }

        foreach ([404, 405, 406, 413, 419, 429, 503, 500, 418] as $status) {
            $this->assertContains(PortalJsonError::reasonForStatus($status), $reasons, (string) $status);
        }
    }
}
