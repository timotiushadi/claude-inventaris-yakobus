<?php

namespace Tests\Feature\VendorWork;

use App\Enums\PurchaseOrderStatus;
use App\Exceptions\PurchaseOrderException;
use App\Exceptions\VendorWorkException;
use App\Models\PurchaseOrder;
use App\Models\WorkSession;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use App\Support\PurchaseOrders\PurchaseOrderPrintPayload;
use App\Support\PurchaseOrders\PurchaseOrderRules;
use App\Support\Tenancy\TenantContext;
use App\Support\VendorWork\VendorWorkRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\Concerns\BuildsVendorWork;
use Tests\Support\VendorWorkRecorderProbe;
use Tests\TestCase;

/**
 * Checkpoint 6.8a, A2 sampai A10, A20 (bagian Mulai), A21, A22, A25 -- {@see VendorWorkRecorder::start()}
 * dengan penulis SUNGGUHAN: transisi sistem Terbit -> Dalam Pengerjaan tanpa pengguna (event ber-`actor_user_id` NULL +
 * `work_session_id`, `updated_by` NULL, revisi +1 sekali), `first_work_at` sekali, satu baris kerja per baris PO, pemeriksaan ulang
 * sesi/token/status PO SESUDAH sesi terkunci (celah M4), batas 60 hari WIB, `not_in_po` identik, urutan kunci (pernyataan
 * lewat `DB::listen`; SQLite tidak membuktikan kunci sesungguhnya, MySQL M116-M125 yang membuktikan), dan Detail PO tetap
 * terbaca. Hasil selalu dibaca dari database, bukan dari model kembalian.
 */
class VendorWorkStartTest extends TestCase
{
    use BuildsVendorWork, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPurchaseOrders();
    }

    protected function tearDown(): void
    {
        $this->tearDownPurchaseOrders();

        parent::tearDown();
    }

    private function reasonOf(callable $action): VendorWorkException
    {
        try {
            $action();
        } catch (VendorWorkException $e) {
            return $e;
        }

        $this->fail('VendorWorkException seharusnya dilempar.');
    }

    /**
     * @return array<string, mixed> kondisi database yang tidak boleh berubah oleh penolakan
     */
    private function snapshot(PurchaseOrder $order, WorkSession $session): array
    {
        return [
            'order' => (array) $this->orderRow($order),
            'session' => (array) $this->sessionRow($session),
            'items' => DB::table('vendor_work_items')->count(),
            'photos' => DB::table('vendor_work_photos')->count(),
            'po_events' => DB::table('purchase_order_status_events')->count(),
            'ws_events' => DB::table('work_session_events')->count(),
            'assets' => DB::table('assets')->whereNotNull('active_purchase_order_id')->count(),
        ];
    }

    public function test_a2_the_first_start_moves_the_order_to_in_progress_without_a_user_and_records_first_work(): void
    {
        ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->vendorWorld(3);
        $before = $this->orderRow($order);
        $revisionBefore = $before->revision;
        $this->assertNotNull($before->updated_by, 'Prasyarat: updated_by terisi pengguna sebelum Mulai (kontrol positif atas NULL).');
        $this->assertSame('terbit', $before->status);
        $this->assertNull($this->sessionRow($session)->first_work_at);
        $now = CarbonImmutable::parse('2026-10-15 03:00:00', 'UTC');

        $this->startAsset($session, $assets[1], $now);

        $item = $this->workItemRow($assets[1]);
        $this->assertSame(1, DB::table('vendor_work_items')->count());
        $this->assertSame($session->id, $item->started_work_session_id);
        $this->assertNull($item->finished_at);
        $this->assertSame('2026-10-15 03:00:00', substr((string) $item->started_at, 0, 19));
        $this->assertSame($order->id, $item->purchase_order_id);

        $after = $this->orderRow($order);
        $this->assertSame('dalam_pengerjaan', $after->status);
        $this->assertSame($revisionBefore + 1, $after->revision);
        $this->assertNull($after->updated_by, 'Pelaku transisi adalah Sesi Kerja, bukan pengguna.');

        $events = DB::table('purchase_order_status_events')->where('purchase_order_id', $order->id)->where('to_status', 'dalam_pengerjaan')->get();
        $this->assertCount(1, $events);
        $this->assertSame('terbit', $events->first()->from_status);
        $this->assertNull($events->first()->actor_user_id);
        $this->assertSame($session->id, $events->first()->work_session_id);

        $this->assertSame('2026-10-15 03:00:00', substr((string) $this->sessionRow($session)->first_work_at, 0, 19));
        $this->assertPurchaseOrderInvariant();
        $this->assertSame(3, DB::table('assets')->whereNotNull('active_purchase_order_id')->count(), 'Klaim aset tidak disentuh.');
    }

    public function test_a3_a_second_start_on_another_asset_adds_no_transition_no_revision_and_keeps_first_work(): void
    {
        ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->vendorWorld(3);
        $this->startAsset($session, $assets[0], CarbonImmutable::parse('2026-10-15 03:00:00', 'UTC'));
        $revision = $this->orderRow($order)->revision;
        $firstWork = $this->sessionRow($session)->first_work_at;
        $events = DB::table('purchase_order_status_events')->count();
        $this->assertNotNull($firstWork);

        $this->startAsset($session, $assets[2], CarbonImmutable::parse('2026-10-16 05:30:00', 'UTC'));

        $this->assertSame(2, DB::table('vendor_work_items')->count());
        $this->assertSame($revision, $this->orderRow($order)->revision);
        $this->assertSame($events, DB::table('purchase_order_status_events')->count());
        $this->assertSame($firstWork, $this->sessionRow($session)->first_work_at);
        $this->assertSame('2026-10-16 05:30:00', substr((string) $this->workItemRow($assets[2])->started_at, 0, 19));
    }

    public function test_a4_starting_the_same_asset_again_is_refused_before_any_insert_is_attempted(): void
    {
        ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->vendorWorld(2);
        $this->startAsset($session, $assets[0]);
        $before = $this->snapshot($order, $session);
        $inserts = [];
        DB::listen(function (QueryExecuted $query) use (&$inserts): void {
            if (stripos($query->sql, 'insert into "vendor_work_items"') !== false) {
                $inserts[] = $query->sql;
            }
        });

        $e = $this->reasonOf(fn () => $this->startAsset($session, $assets[0]));

        $this->assertSame(VendorWorkException::REASON_ALREADY_STARTED, $e->reason);
        $this->assertSame([], $inserts, 'Pemeriksaan baris kerja menolak SEBELUM INSERT; UNIQUE hanya lapis terakhir.');
        $this->assertSame($before, $this->snapshot($order, $session));
        $this->assertSame(1, DB::table('vendor_work_items')->count());
    }

    public function test_a4_starting_an_already_finished_asset_is_reported_as_finished(): void
    {
        ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->vendorWorld(2);
        $this->fakeVendorPhotoDisk();
        $this->completeAsset($session, $assets[0]);
        $before = $this->snapshot($order, $session);

        $e = $this->reasonOf(fn () => $this->startAsset($session, $assets[0]));

        $this->assertSame(VendorWorkException::REASON_ALREADY_FINISHED, $e->reason);
        $this->assertSame($before, $this->snapshot($order, $session));
    }

    public function test_a5_the_unique_index_is_the_last_line_and_maps_to_already_started_outside_the_transaction(): void
    {
        ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->vendorWorld(2);
        $this->startAsset($session, $assets[0]);
        $before = $this->snapshot($order, $session);
        $probe = app(VendorWorkRecorderProbe::class);
        $probe->skipWorkItemLookup = true;

        $e = $this->reasonOf(fn () => $this->startAsset($session, $assets[0], recorder: $probe));

        $this->assertSame(VendorWorkException::REASON_ALREADY_STARTED, $e->reason);
        $this->assertSame($before, $this->snapshot($order, $session));
        $this->assertSame(1, DB::table('vendor_work_items')->count());

        // Kontrol positif: aset lain tetap bisa dimulai lewat probe yang sama.
        $this->startAsset($session, $assets[1], recorder: $probe);
        $this->assertSame(2, DB::table('vendor_work_items')->count());
    }

    public function test_a5_a_unique_violation_of_another_index_is_rethrown_not_mapped(): void
    {
        ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->vendorWorld(2);
        $probe = app(VendorWorkRecorderProbe::class);
        $other = new UniqueConstraintViolationException('sqlite', 'insert into "work_sessions" ...', [], new RuntimeException('UNIQUE constraint failed: work_sessions.token_hash'));
        $probe->failInsertWith = $other;
        $before = $this->snapshot($order, $session);

        try {
            $this->startAsset($session, $assets[0], recorder: $probe);
            $this->fail('Pelanggaran UNIQUE lain harus dilempar apa adanya.');
        } catch (UniqueConstraintViolationException $e) {
            $this->assertSame($other, $e);
        }

        // Atomik: transisi PO dan first_work_at yang sudah ditulis sebelum INSERT ikut digulung.
        $this->assertSame($before, $this->snapshot($order, $session));
        $this->assertSame('terbit', $this->orderRow($order)->status);
        $this->assertNull($this->sessionRow($session)->first_work_at);

        $this->assertTrue(VendorWorkRecorder::isItemUniqueViolation(new UniqueConstraintViolationException('mysql', 'insert ...', [], new RuntimeException("SQLSTATE[23000]: Duplicate entry 'x' for key 'vendor_work_items.vwi_item_unique'"))));
        $this->assertTrue(VendorWorkRecorder::isItemUniqueViolation(new UniqueConstraintViolationException('sqlite', 'insert ...', [], new RuntimeException('UNIQUE constraint failed: vendor_work_items.purchase_order_item_id'))));
        $this->assertFalse(VendorWorkRecorder::isItemUniqueViolation($other));
    }

    public function test_a6_a_session_closed_after_the_gate_is_refused_without_any_write(): void
    {
        ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->vendorWorld(2);
        // Hash dibaca SEBELUM sesi ditutup: itulah yang dibawa cookie yang sudah lolos middleware.
        $hash = $this->hashOf($session);
        $this->manager()->close($session, $this->poUser('inventaris'), CarbonImmutable::now('UTC'));
        $before = $this->snapshot($order, $session);

        $e = $this->reasonOf(fn () => $this->recorder()->start($session->id, $hash, $assets[0], CarbonImmutable::now('UTC')));

        $this->assertSame(VendorWorkException::REASON_SESSION_ENDED, $e->reason);
        $this->assertSame($before, $this->snapshot($order, $session));
        $this->assertSame('terbit', $this->orderRow($order)->status);
        $this->assertSame(0, DB::table('vendor_work_items')->count());
    }

    public function test_a6_a_session_that_belongs_to_another_order_than_the_one_locked_is_refused(): void
    {
        ['session' => $session] = $this->vendorWorld(1);
        ['order' => $otherOrder, 'assets' => $otherAssets] = $this->vendorWorld(1);
        $probe = app(VendorWorkRecorderProbe::class);
        // Bacaan awal dipaksa menunjuk PO lain (sesi sendiri sah, token benar, status PO mengizinkan): hanya klausa kepemilikan yang menolak.
        $probe->forceOrderId = $otherOrder->id;
        $before = $this->snapshot($otherOrder, $session);

        $e = $this->reasonOf(fn () => $this->startAsset($session, $otherAssets[0], recorder: $probe));

        $this->assertSame(VendorWorkException::REASON_SESSION_ENDED, $e->reason);
        $this->assertSame($before, $this->snapshot($otherOrder, $session));
        $this->assertSame('terbit', $this->orderRow($otherOrder)->status);
        $this->assertSame(0, DB::table('vendor_work_items')->count());

        // Kontrol positif: tanpa paksaan, sesi mulai di POnya sendiri.
        $probe->forceOrderId = null;
        $mine = DB::table('purchase_order_items')->join('assets', 'assets.id', '=', 'purchase_order_items.asset_id')->where('purchase_order_id', $session->purchase_order_id)->value('asset_number');
        $this->startAsset($session, $mine, recorder: $probe);
        $this->assertSame(1, DB::table('vendor_work_items')->count());
    }

    public function test_a7_a_reissued_token_is_refused_and_the_new_one_works(): void
    {
        ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->vendorWorld(2);
        $stale = $this->hashOf($session);
        $this->manager()->reissueLink($session, $this->poUser('inventaris'), CarbonImmutable::now('UTC'));
        $fresh = $this->hashOf($session);
        $this->assertNotSame($stale, $fresh, 'Prasyarat: sidik berubah.');
        $before = $this->snapshot($order, $session);

        $e = $this->reasonOf(fn () => $this->recorder()->start($session->id, $stale, $assets[0], CarbonImmutable::now('UTC')));

        $this->assertSame(VendorWorkException::REASON_SESSION_ENDED, $e->reason);
        $this->assertSame($before, $this->snapshot($order, $session));
        // Sidik acak dan sidik kosong juga ditolak.
        $this->assertSame('session_ended', $this->reasonOf(fn () => $this->recorder()->start($session->id, hash('sha256', 'lain'), $assets[0], CarbonImmutable::now('UTC')))->reason);
        $this->assertSame('session_ended', $this->reasonOf(fn () => $this->recorder()->start($session->id, '', $assets[0], CarbonImmutable::now('UTC')))->reason);
        $this->assertSame($before, $this->snapshot($order, $session));

        // Kontrol positif: sidik baru lolos.
        $this->recorder()->start($session->id, $fresh, $assets[0], CarbonImmutable::now('UTC'));
        $this->assertSame(1, DB::table('vendor_work_items')->count());
    }

    public function test_a8_the_sixty_day_limit_in_wib_calendar_days(): void
    {
        $order = $this->issuedPo();
        $asset = DB::table('purchase_order_items')->join('assets', 'assets.id', '=', 'purchase_order_items.asset_id')->where('purchase_order_id', $order->id)->value('asset_number');
        // Jangkar: dibuat 2026-08-17 10:00 WIB. Batas = 2026-10-16 00:00 WIB = 2026-10-15 17:00 UTC.
        $session = WorkSession::factory()->create([
            'purchase_order_id' => $order->id,
            'created_at' => CarbonImmutable::parse('2026-08-17 03:00:00', 'UTC'),
            'updated_at' => CarbonImmutable::parse('2026-08-17 03:00:00', 'UTC'),
        ]);
        $before = $this->snapshot($order, $session);

        // Hari ke-60 (WIB) mulai 00:00 WIB: ditolak, tidak menulis apa pun (termasuk first_work_at).
        $e = $this->reasonOf(fn () => $this->startAsset($session, $asset, CarbonImmutable::parse('2026-10-15 17:00:00', 'UTC')));
        $this->assertSame(VendorWorkException::REASON_SESSION_ENDED, $e->reason);
        $this->assertSame($before, $this->snapshot($order, $session));
        $this->assertNull($this->sessionRow($session)->first_work_at);
        $this->assertSame('terbit', $this->orderRow($order)->status);
        $this->assertNull($this->sessionRow($session)->closed_at, 'Penutupan otomatis ditulis middleware pada permintaan berikutnya, bukan di sini.');

        // Hari ke-59 (satu detik sebelum 00:00 WIB): sukses.
        $this->startAsset($session, $asset, CarbonImmutable::parse('2026-10-15 16:59:59', 'UTC'));
        $this->assertSame(1, DB::table('vendor_work_items')->count());
        $this->assertSame('2026-10-15 16:59:59', substr((string) $this->sessionRow($session)->first_work_at, 0, 19));
    }

    public function test_a8_the_session_age_grid_59_versus_60_days(): void
    {
        foreach ([[59, true], [60, false]] as [$days, $allowed]) {
            $order = $this->issuedPo();
            $asset = DB::table('purchase_order_items')->join('assets', 'assets.id', '=', 'purchase_order_items.asset_id')->where('purchase_order_id', $order->id)->value('asset_number');
            $session = WorkSession::factory()->expired($days)->create(['purchase_order_id' => $order->id]);

            if ($allowed) {
                $this->startAsset($session, $asset);
                $this->assertNotNull($this->workItemRow($asset), "{$days} hari: sukses.");
            } else {
                $this->assertSame('session_ended', $this->reasonOf(fn () => $this->startAsset($session, $asset))->reason, "{$days} hari: ditolak.");
                $this->assertNull($this->workItemRow($asset));
                $this->assertSame('terbit', $this->orderRow($order)->status);
            }
        }
    }

    public function test_a9_a_purchase_order_that_no_longer_allows_sessions_is_refused(): void
    {
        // Selesai: sesi masih terbuka (Selesai bukan Batal), hanya pemeriksaan status PO yang menolak.
        ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->vendorWorld(2);
        $order = $this->probe()->move($order, PurchaseOrderStatus::DalamPengerjaan, $this->poUser());
        // 6.11a: Selesai dengan sesi terbuka tak terjangkau lewat pintu resmi (DA-6.11-1); penjaga dilepas untuk membuktikan lapis status PO.
        $order = $this->unguardedProbe()->move($order, PurchaseOrderStatus::Selesai, $this->poUser());
        $this->assertNull($this->sessionRow($session)->closed_at, 'Prasyarat: sesi tetap terbuka.');
        $before = $this->snapshot($order, $session);

        $e = $this->reasonOf(fn () => $this->startAsset($session, $assets[0]));
        $this->assertSame(VendorWorkException::REASON_SESSION_ENDED, $e->reason);
        $this->assertSame($before, $this->snapshot($order, $session));

        // Dibatalkan lewat pintu resmi: sesi ikut ditutup, tetap satu bentuk penolakan.
        ['order' => $cancelled, 'session' => $cancelledSession, 'assets' => $cancelledAssets] = $this->vendorWorld(1);
        app(PurchaseOrderLifecycle::class)->cancel($cancelled, 'Dibatalkan', $cancelled->fresh()->revision, $this->poUser('admin'));
        $this->assertSame('dibatalkan', $this->orderRow($cancelled)->status);
        $this->assertSame('session_ended', $this->reasonOf(fn () => $this->startAsset($cancelledSession, $cancelledAssets[0]))->reason);
        $this->assertNull($this->workItemRow($cancelledAssets[0]));
    }

    public function test_a10_assets_outside_the_session_order_are_one_identical_refusal(): void
    {
        ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->vendorWorld(2);
        // Aset PO lain (tenant sama, PO aktif), aset tenant lain, dan nomor fiktif.
        ['assets' => $otherOrderAssets] = $this->vendorWorld(1);
        $foreign = $this->poAsset($this->other)->asset_number;
        $cases = [$otherOrderAssets[0], $foreign, 'SY/XX/9999/2026/NOPE'];
        $before = $this->snapshot($order, $session);

        $errors = array_map(fn (string $number): VendorWorkException => $this->reasonOf(fn () => $this->startAsset($session, $number)), $cases);

        foreach ($errors as $e) {
            $this->assertSame(VendorWorkException::REASON_NOT_IN_PO, $e->reason);
            $this->assertEquals($errors[0], $e, 'Seluruh isi pengecualian identik (tanpa oracle).');
            $this->assertStringNotContainsString($cases[0], $e->getMessage());
            $this->assertStringNotContainsString('NOPE', $e->getMessage());
        }

        $this->assertSame($before, $this->snapshot($order, $session));
        $this->assertSame(0, DB::table('vendor_work_items')->count());
        // Kontrol positif: aset PO sendiri bisa.
        $this->startAsset($session, $assets[0]);
        $this->assertSame(1, DB::table('vendor_work_items')->count());
    }

    public function test_a20_a_continuing_session_cannot_restart_but_works_the_other_assets(): void
    {
        ['order' => $order, 'session' => $first, 'assets' => $assets] = $this->vendorWorld(2);
        $this->startAsset($first, $assets[0]);
        $this->manager()->close($first, $this->poUser('inventaris'), CarbonImmutable::now('UTC'));
        $second = $this->openSession($order, $this->poUser('inventaris'), 'SPK/001')->session;
        $this->assertNull($this->sessionRow($second)->first_work_at);
        $revision = $this->orderRow($order)->revision;

        // Aset yang sudah dimulai sesi 1 tidak bisa dimulai lagi, dan sesi 2 tetap belum berpengerjaan (DA-13-3).
        $e = $this->reasonOf(fn () => $this->startAsset($second, $assets[0]));
        $this->assertSame(VendorWorkException::REASON_ALREADY_STARTED, $e->reason);
        $this->assertNull($this->sessionRow($second)->first_work_at);
        $this->assertSame($first->id, $this->workItemRow($assets[0])->started_work_session_id);
        $this->assertSame(1, DB::table('vendor_work_items')->count());

        // Aset lain: sukses atas nama sesi 2, first_work_at sesi 2 terisi, PO sudah Dalam Pengerjaan (tanpa transisi baru).
        $this->startAsset($second, $assets[1], CarbonImmutable::parse('2026-10-15 04:00:00', 'UTC'));
        $this->assertSame($second->id, $this->workItemRow($assets[1])->started_work_session_id);
        $this->assertSame('2026-10-15 04:00:00', substr((string) $this->sessionRow($second)->first_work_at, 0, 19));
        $this->assertSame($revision, $this->orderRow($order)->revision);
        $this->assertSame(1, DB::table('purchase_order_status_events')->where('to_status', 'dalam_pengerjaan')->count());
    }

    public function test_a21_the_in_progress_door_is_guarded(): void
    {
        ['order' => $order, 'session' => $session] = $this->vendorWorld(1);
        $lifecycle = app(PurchaseOrderLifecycle::class);
        $before = $this->snapshot($order, $session);
        $call = fn () => DB::transaction(fn () => $lifecycle->markInProgressByWorkSession($order, $session), 1);

        // Konteks tenant lain.
        app(TenantContext::class)->set($this->other, remember: false);
        try {
            $call();
            $this->fail('Konteks tenant lain harus ditolak.');
        } catch (\LogicException $e) {
            $this->assertStringContainsString('konteks tenant', $e->getMessage());
        }
        app(TenantContext::class)->set($this->tenant, remember: false);
        $this->assertSame($before, $this->snapshot($order, $session));

        // Sesi milik PO lain.
        ['session' => $strangerSession] = $this->vendorWorld(1);
        try {
            DB::transaction(fn () => $lifecycle->markInProgressByWorkSession($order, $strangerSession), 1);
            $this->fail('Sesi PO lain harus ditolak.');
        } catch (\LogicException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame('terbit', $this->orderRow($order)->status);

        // Kasus "di luar transaksi" (notInTransaction) dibuktikan di MySQL tanpa pembungkus (VendorWorkConcurrencyMySqlTest, NIT 8).

        // Kontrol positif: Terbit + konteks benar + di dalam transaksi.
        $moved = $call();
        $this->assertSame(PurchaseOrderStatus::DalamPengerjaan, $moved->status);
        $this->assertSame('dalam_pengerjaan', $this->orderRow($order)->status);

        // PO sudah Dalam Pengerjaan: ditolak lewat peta transisi, tanpa tulisan.
        $afterFirst = $this->snapshot($order, $session);
        $reason = null;
        try {
            $call();
        } catch (PurchaseOrderException $e) {
            $reason = $e->reason;
        }
        $this->assertSame(PurchaseOrderException::REASON_TRANSITION_NOT_ALLOWED, $reason);
        $this->assertSame($afterFirst, $this->snapshot($order, $session));

        // Draft: juga ditolak.
        $draft = $this->makeDraft([$this->poAsset()]);
        $draftSession = WorkSession::factory()->create(['purchase_order_id' => $draft->id]);
        $reason = null;
        try {
            DB::transaction(fn () => $lifecycle->markInProgressByWorkSession($draft, $draftSession), 1);
        } catch (PurchaseOrderException $e) {
            $reason = $e->reason;
        }
        $this->assertSame(PurchaseOrderException::REASON_TRANSITION_NOT_ALLOWED, $reason);
        $this->assertSame('draft', $this->orderRow($draft)->status);
    }

    public function test_a22_the_printed_content_revision_is_unchanged_by_the_vendor_start(): void
    {
        ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->vendorWorld(2);
        $payload = app(PurchaseOrderPrintPayload::class);
        $before = $payload->contentRevision(PurchaseOrder::query()->findOrFail($order->id));
        $revisionBefore = $this->orderRow($order)->revision;

        $this->startAsset($session, $assets[0]);

        $this->assertSame($revisionBefore + 1, $this->orderRow($order)->revision);
        $this->assertSame($before, $payload->contentRevision(PurchaseOrder::query()->findOrFail($order->id)), 'Satu transisi = +1 revisi + 1 event, jadi revisi isi tetap.');
    }

    public function test_a25_the_staff_detail_page_still_renders_after_a_vendor_start(): void
    {
        ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->vendorWorld(2);
        $this->startAsset($session, $assets[0]);
        $this->assertNull(DB::table('purchase_order_status_events')->where('to_status', 'dalam_pengerjaan')->value('actor_user_id'), 'Prasyarat: event tanpa pelaku pengguna.');

        $this->actingAs($this->poUser('admin'))->withSession([TenantContext::SESSION_KEY => $this->tenant->id])
            ->get(route('purchase-orders.show', $order))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('purchase_order.status', 'dalam_pengerjaan'));
    }

    public function test_the_lock_order_is_assets_then_order_then_rows_then_work_item_then_session_last(): void
    {
        ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->vendorWorld(3);
        $this->startAsset($session, $assets[0]);
        $expectedAssetIds = PurchaseOrderRules::sortedAssetIds(DB::table('purchase_order_items')->where('purchase_order_id', $order->id)->pluck('asset_id')->all());
        $log = [];
        DB::listen(function (QueryExecuted $query) use (&$log): void {
            if (preg_match('/^select \* from "(assets|purchase_orders|purchase_order_items|vendor_work_items|work_sessions)" where "\1"\."id" = \? and "\1"\."tenant_id" = \? limit 1$/', $query->sql, $match) === 1) {
                $log[] = [$match[1], $query->bindings[0]];
            }
        });
        $locked = fn (array $mid): array => ['work_sessions', ...array_fill(0, 3, 'assets'), 'purchase_orders', ...array_fill(0, 3, 'purchase_order_items'), ...$mid, 'work_sessions'];

        $this->startAsset($session, $assets[1]);

        // Entri pertama = bacaan sesi TANPA kunci di luar transaksi (mengambil id PO); sisanya urutan kunci. Sesi PALING AKHIR.
        $this->assertSame($locked([]), array_column($log, 0), 'Aset -> PO -> baris PO -> sesi PALING AKHIR (baris kerja baru belum ada, jadi tidak dikunci).');
        $this->assertSame($expectedAssetIds, array_column(array_slice($log, 1, 3), 1), 'Aset terkunci terurut id huruf kecil SORT_STRING.');

        // Dengan baris kerja yang sudah ada, ia dikunci sesudah baris PO dan SEBELUM sesi.
        $log = [];
        $this->assertSame('already_started', $this->reasonOf(fn () => $this->startAsset($session, $assets[0]))->reason);
        $this->assertSame($locked(['vendor_work_items']), array_column($log, 0));
    }

    public function test_the_first_start_relocks_the_order_once_more_after_the_session(): void
    {
        ['session' => $session, 'assets' => $assets] = $this->vendorWorld(3);
        $log = [];
        DB::listen(function (QueryExecuted $query) use (&$log): void {
            if (preg_match('/^select \* from "(assets|purchase_orders|purchase_order_items|vendor_work_items|work_sessions)" where "\1"\."id" = \? and "\1"\."tenant_id" = \? limit 1$/', $query->sql, $match) === 1) {
                $log[] = $match[1];
            }
        });

        $this->startAsset($session, $assets[0]);

        // Mulai PERTAMA: urutan sama, ditambah satu kunci ulang PO (kunci utama) SESUDAH sesi dari markInProgressByWorkSession.
        $this->assertSame(
            ['work_sessions', 'assets', 'assets', 'assets', 'purchase_orders', 'purchase_order_items', 'purchase_order_items', 'purchase_order_items', 'work_sessions', 'purchase_orders'],
            $log,
        );
    }

    public function test_a21_the_in_progress_door_refuses_a_closed_session(): void
    {
        ['order' => $order, 'session' => $session] = $this->vendorWorld(1);
        $this->manager()->close($session, $this->poUser('inventaris'), CarbonImmutable::now('UTC'));
        $closed = WorkSession::query()->findOrFail($session->id);
        $before = $this->snapshot($order, $session);

        try {
            DB::transaction(fn () => app(PurchaseOrderLifecycle::class)->markInProgressByWorkSession($order, $closed), 1);
            $this->fail('Sesi tertutup harus ditolak.');
        } catch (\LogicException $e) {
            $this->assertStringContainsString('tertutup', $e->getMessage());
        }

        $this->assertSame($before, $this->snapshot($order, $session));
    }
}
