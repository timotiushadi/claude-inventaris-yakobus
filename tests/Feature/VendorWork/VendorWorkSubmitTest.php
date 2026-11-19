<?php

namespace Tests\Feature\VendorWork;

use App\Enums\PurchaseOrderStatus;
use App\Enums\VendorWorkPhotoKind;
use App\Exceptions\VendorWorkException;
use App\Models\PurchaseOrder;
use App\Models\WorkSession;
use App\Support\VendorWork\VendorWorkCrosscheck;
use App\Support\WorkSessions\WorkSessionManager;
use App\Support\WorkSessions\WorkSessionSubmitResult;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsVendorWork;
use Tests\TestCase;

/**
 * Checkpoint 6.8a, A18, A19, A24 -- {@see WorkSessionManager::submit()} (Kirim = jalur penutupan
 * `dikirim`) dan ringkasan silang murni {@see VendorWorkCrosscheck}. Hasil dibaca dari database; ringkasan persis per kasus.
 */
class VendorWorkSubmitTest extends TestCase
{
    use BuildsVendorWork, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPurchaseOrders();
        $this->fakeVendorPhotoDisk();
    }

    protected function tearDown(): void
    {
        $this->tearDownPurchaseOrders();

        parent::tearDown();
    }

    private function submit(WorkSession $session, ?string $hash = null, ?CarbonImmutable $now = null): WorkSessionSubmitResult
    {
        return $this->manager()->submit($session, $hash ?? $this->hashOf($session), $now ?? CarbonImmutable::now('UTC'));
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
     * @return array<string, mixed>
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
        ];
    }

    public function test_a18_submitting_closes_the_session_as_sent_and_returns_the_exact_crosscheck(): void
    {
        ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->vendorWorld(3);
        $this->completeAsset($session, $assets[0]);
        $this->completeAsset($session, $assets[1], ['is_unrepairable' => true, 'urgent_note' => 'Kompresor rusak']);
        $orderBefore = (array) $this->orderRow($order);
        $now = CarbonImmutable::parse('2026-10-15 08:00:00', 'UTC');

        $result = $this->submit($session, now: $now);

        $row = $this->sessionRow($session);
        $this->assertSame('dikirim', $row->closed_reason);
        $this->assertNull($row->closed_by);
        $this->assertNull($row->open_purchase_order_id, 'Slot dikosongkan.');
        $this->assertSame('2026-10-15 08:00:00', substr((string) $row->closed_at, 0, 19));
        $events = DB::table('work_session_events')->where('work_session_id', $session->id)->where('type', 'closed')->get();
        $this->assertCount(1, $events);
        $this->assertSame('dikirim', $events->first()->closed_reason);
        $this->assertNull($events->first()->actor_user_id);
        $this->assertSame($orderBefore, (array) $this->orderRow($order), 'Kirim tidak mengubah PO (6.11).');

        $expected = ['items_total' => 3, 'finished_total' => 2, 'finished_in_session' => 2, 'in_progress' => 0, 'not_started' => 1, 'unrepairable_count' => 1, 'incomplete' => [], 'matches_po' => false];
        $this->assertSame($expected, $result->crosscheck);
        $this->assertSame($session->id, $result->session->id);
    }

    public function test_a18_a_fully_finished_order_matches_the_po_and_a_second_submit_is_refused(): void
    {
        ['session' => $session, 'assets' => $assets] = $this->vendorWorld(2);
        foreach ($assets as $asset) {
            $this->completeAsset($session, $asset);
        }
        $hash = $this->hashOf($session);

        $result = $this->submit($session);

        $this->assertSame(['items_total' => 2, 'finished_total' => 2, 'finished_in_session' => 2, 'in_progress' => 0, 'not_started' => 0, 'unrepairable_count' => 0, 'incomplete' => [], 'matches_po' => true], $result->crosscheck);
        $before = $this->sessionRow($session);
        $this->assertSame('session_ended', $this->reasonOf(fn () => $this->manager()->submit($session, $hash, CarbonImmutable::now('UTC')))->reason);
        $this->assertEquals($before, $this->sessionRow($session));
        $this->assertSame(1, DB::table('work_session_events')->where('type', 'closed')->count());
    }

    public function test_a19_a_running_asset_from_an_earlier_session_blocks_the_submit(): void
    {
        ['order' => $order, 'session' => $first, 'assets' => $assets] = $this->vendorWorld(2);
        $this->startAsset($first, $assets[0]);
        $this->manager()->close($first, $this->poUser('inventaris'), CarbonImmutable::now('UTC'));
        $second = $this->openSession($order, $this->poUser('inventaris'), 'SPK/001')->session;
        $this->completeAsset($second, $assets[1]);
        $before = $this->snapshot($order, $second);

        $e = $this->reasonOf(fn () => $this->submit($second));

        $this->assertSame(VendorWorkException::REASON_WORK_IN_PROGRESS, $e->reason);
        $this->assertSame($before, $this->snapshot($order, $second));
        $this->assertNull($this->sessionRow($second)->closed_at, 'Sesi tetap terbuka.');
        $this->assertSame($order->id, $this->sessionRow($second)->open_purchase_order_id);
    }

    public function test_a19_a_session_that_finished_nothing_has_nothing_to_submit(): void
    {
        ['order' => $order, 'session' => $first, 'assets' => $assets] = $this->vendorWorld(2);
        $this->completeAsset($first, $assets[0]);
        $this->manager()->close($first, $this->poUser('inventaris'), CarbonImmutable::now('UTC'));
        $second = $this->openSession($order, $this->poUser('inventaris'), 'SPK/001')->session;
        $before = $this->snapshot($order, $second);

        $e = $this->reasonOf(fn () => $this->submit($second));

        $this->assertSame(VendorWorkException::REASON_NOTHING_TO_SUBMIT, $e->reason);
        $this->assertSame($before, $this->snapshot($order, $second));
        $this->assertNull($this->sessionRow($second)->closed_at);

        // Berjalan lebih dulu daripada "tidak ada yang selesai": sesi ini memulai satu aset -> work_in_progress.
        $this->startAsset($second, $assets[1]);
        $this->assertSame(VendorWorkException::REASON_WORK_IN_PROGRESS, $this->reasonOf(fn () => $this->submit($second))->reason);

        // Kontrol positif: selesai -> Kirim sukses.
        $this->addPhotoFor($second, $assets[1], VendorWorkPhotoKind::Before);
        $this->addPhotoFor($second, $assets[1], VendorWorkPhotoKind::After);
        $this->finishAsset($second, $assets[1]);
        $this->assertSame(1, $this->submit($second)->crosscheck['finished_in_session']);
        $this->assertSame('dikirim', $this->sessionRow($second)->closed_reason);
    }

    public function test_the_submit_is_refused_as_session_ended_for_a_wrong_hash_a_closed_session_and_a_non_active_order(): void
    {
        ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->vendorWorld(1);
        $this->completeAsset($session, $assets[0]);
        $before = $this->snapshot($order, $session);

        $this->assertSame('session_ended', $this->reasonOf(fn () => $this->submit($session, hash('sha256', 'lain')))->reason);
        $this->assertSame('session_ended', $this->reasonOf(fn () => $this->submit($session, ''))->reason);
        $this->assertSame($before, $this->snapshot($order, $session));

        // PO Selesai (sesi masih terbuka): ditolak.
        // 6.11a: Selesai dengan sesi terbuka tak terjangkau lewat pintu resmi (DA-6.11-1); penjaga dilepas untuk membuktikan lapis status PO.
        $order = $this->unguardedProbe()->move($order->fresh(), PurchaseOrderStatus::Selesai, $this->poUser());
        $before = $this->snapshot($order, $session);
        $this->assertSame('session_ended', $this->reasonOf(fn () => $this->submit($session))->reason);
        $this->assertSame($before, $this->snapshot($order, $session));
        $this->assertNull($this->sessionRow($session)->closed_at);

        // Sesi ditutup petugas: ditolak.
        ['session' => $other, 'assets' => $otherAssets] = $this->vendorWorld(1);
        $this->completeAsset($other, $otherAssets[0]);
        $this->manager()->close($other, $this->poUser('inventaris'), CarbonImmutable::now('UTC'));
        $this->assertSame('session_ended', $this->reasonOf(fn () => $this->submit($other))->reason);
        $this->assertSame('petugas', $this->sessionRow($other)->closed_reason);
    }

    public function test_an_expired_session_is_written_otomatis_then_refused(): void
    {
        // Sesi tanpa pengerjaan: jangkar = created_at 2026-08-17 10:00 WIB, batas 2026-10-16 00:00 WIB = 2026-10-15 17:00 UTC.
        $idle = WorkSession::factory()->create([
            'purchase_order_id' => $this->issuedPo()->id,
            'created_at' => CarbonImmutable::parse('2026-08-17 03:00:00', 'UTC'),
            'updated_at' => CarbonImmutable::parse('2026-08-17 03:00:00', 'UTC'),
        ]);
        $hash = $this->hashOf($idle);
        $before = $this->sessionRow($idle);

        $e = $this->reasonOf(fn () => $this->manager()->submit($idle, $hash, CarbonImmutable::parse('2026-10-15 17:00:00', 'UTC')));

        $this->assertSame('session_ended', $e->reason);
        $row = $this->sessionRow($idle);
        $this->assertNull($before->closed_at);
        $this->assertSame('otomatis', $row->closed_reason, 'Penutupan otomatis di-commit walau jawabannya penolakan.');
        $this->assertSame('2026-10-15 17:00:00', substr((string) $row->closed_at, 0, 19));
        $this->assertNull($row->open_purchase_order_id);
    }

    public function test_the_submit_locks_only_the_session_and_nothing_else_by_primary_key(): void
    {
        ['session' => $session, 'assets' => $assets] = $this->vendorWorld(1);
        $this->completeAsset($session, $assets[0]);
        $log = [];
        $sql = [];
        DB::listen(function (QueryExecuted $query) use (&$log, &$sql): void {
            if (preg_match('/^select \* from "(assets|purchase_orders|purchase_order_items|vendor_work_items|work_sessions)" where "\1"\."id" = \? and "\1"\."tenant_id" = \? limit 1$/', $query->sql, $match) === 1) {
                $log[] = $match[1];
            }
            $sql[] = $query->sql;
        });

        $this->submit($session);

        $this->assertSame(['work_sessions'], $log, 'Sesi adalah pernyataan penguncian pertama dan satu-satunya.');
        $this->assertStringContainsString('work_sessions', $sql[0], 'Pernyataan pertama transaksi adalah kunci sesi.');
        $this->assertNotEmpty(array_filter($sql, fn (string $s): bool => str_contains($s, 'from "purchase_orders"') && str_contains($s, 'select "status"')), 'Status PO dibaca (tanpa kunci).');
    }

    /**
     * @return array<string, array{0: list<string>, 1: list<array<string, mixed>>, 2: int, 3: array<string, mixed>}>
     */
    public static function crosscheckCases(): array
    {
        $row = fn (string $asset, bool $finished, bool $inSession, bool $urgent, int $before, int $after): array => [
            'asset_number' => $asset, 'finished' => $finished, 'finished_in_session' => $inSession, 'unrepairable' => $urgent, 'before' => $before, 'after' => $after,
        ];
        $base = ['items_total' => 0, 'finished_total' => 0, 'finished_in_session' => 0, 'in_progress' => 0, 'not_started' => 0, 'unrepairable_count' => 0, 'incomplete' => [], 'matches_po' => false];

        return [
            'nol dimulai' => [['A-1', 'A-2'], [], 1, [...$base, 'items_total' => 2, 'not_started' => 2]],
            'sebagian selesai, satu berjalan' => [['A-1', 'A-2', 'A-3'], [$row('A-1', true, true, false, 1, 1), $row('A-2', false, false, false, 1, 0)], 1, [...$base, 'items_total' => 3, 'finished_total' => 1, 'finished_in_session' => 1, 'in_progress' => 1, 'not_started' => 1, 'incomplete' => ['A-2']]],
            'semua selesai, satu dari sesi lain' => [['A-1', 'A-2'], [$row('A-1', true, true, false, 2, 3), $row('A-2', true, false, false, 1, 1)], 1, [...$base, 'items_total' => 2, 'finished_total' => 2, 'finished_in_session' => 1, 'matches_po' => true]],
            'URGENT dihitung dari yang selesai saja' => [['A-1', 'A-2'], [$row('A-1', true, true, true, 1, 1), $row('A-2', false, false, true, 1, 1)], 1, [...$base, 'items_total' => 2, 'finished_total' => 1, 'finished_in_session' => 1, 'in_progress' => 1, 'unrepairable_count' => 1]],
            'foto kurang terurut' => [['B-2', 'A-1', 'C-3'], [$row('C-3', false, false, false, 0, 1), $row('A-1', false, false, false, 1, 0), $row('B-2', true, true, false, 1, 1)], 1, [...$base, 'items_total' => 3, 'finished_total' => 1, 'finished_in_session' => 1, 'in_progress' => 2, 'incomplete' => ['A-1', 'C-3']]],
            'minimal dua foto' => [['A-1'], [$row('A-1', true, true, false, 1, 2)], 2, [...$base, 'items_total' => 1, 'finished_total' => 1, 'finished_in_session' => 1, 'incomplete' => ['A-1'], 'matches_po' => true]],
            'data tidak konsisten (baris kerja lebih banyak dari baris PO) tidak cocok' => [['A-1'], [$row('A-1', true, true, false, 1, 1), $row('A-9', false, false, false, 0, 0)], 1, [...$base, 'items_total' => 1, 'finished_total' => 1, 'finished_in_session' => 1, 'in_progress' => 1, 'incomplete' => ['A-9']]],
            'PO kosong tidak pernah cocok' => [[], [], 1, $base],
        ];
    }

    /**
     * @param  list<string>  $poAssets
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $expected
     */
    #[DataProvider('crosscheckCases')]
    public function test_a24_the_crosscheck_is_exact_per_case(array $poAssets, array $rows, int $min, array $expected): void
    {
        $this->assertSame($expected, VendorWorkCrosscheck::summarize($poAssets, $rows, $min));
    }
}
