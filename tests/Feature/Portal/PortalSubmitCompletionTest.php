<?php

namespace Tests\Feature\Portal;

use App\Contracts\PurchaseOrders\PendingProposalRejector;
use App\Contracts\PurchaseOrders\WorkSessionTerminator;
use App\Models\PurchaseOrder;
use App\Models\WorkSession;
use App\Support\PurchaseOrders\PurchaseOrderFiles;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PDOException;
use Tests\Concerns\BuildsPortalWork;
use Tests\Concerns\CapturesLogRecords;
use Tests\TestCase;

/**
 * Checkpoint 6.11a TAHAP 1, P1 sampai P3, P5, P6 (SQLite) -- Kirim Hasil Sesi vendor lewat HTTP memicu Selesai oleh sistem sebagai
 * transaksi KEDUA bila crosscheck lolos (Q-G1 = A, ADR-0013 butir 19): PO Selesai dengan event ber-aktor sistem dan Sesi Kerja, badan
 * respons Kirim TIDAK berubah, dan kegagalan penyelesaian tidak pernah menjadikan Kirim 500 (PO tetap Dalam Pengerjaan; tombol
 * cadangan petugas berlaku). Penulis SUNGGUHAN; hasil dibaca dari database.
 */
class PortalSubmitCompletionTest extends TestCase
{
    use BuildsPortalWork, CapturesLogRecords, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPurchaseOrders();
        $this->fakeVendorPhotoDisk();
        config(['app.debug' => false]);
    }

    protected function tearDown(): void
    {
        $this->tearDownPurchaseOrders();

        parent::tearDown();
    }

    /**
     * Dunia Portal dengan `$count` aset, `$finish` aset pertama diselesaikan lewat penulis resmi, dan peramban sudah masuk.
     *
     * @return array{order: PurchaseOrder, session: WorkSession, numbers: list<string>}
     */
    private function world(int $count, int $finish): array
    {
        $w = $this->portalWorkWorld($count);
        $this->restoreTestTenant();

        foreach (array_slice($w['numbers'], 0, $finish) as $number) {
            $this->completeAsset($w['session'], $number);
        }

        $this->portalSignIn($w['token']);

        return $w;
    }

    private function orderStatus(PurchaseOrder $order): string
    {
        return (string) DB::table('purchase_orders')->where('id', $order->id)->value('status');
    }

    public function test_p1_a_passing_submission_completes_the_order_with_the_system_as_actor(): void
    {
        $w = $this->world(2, 2);
        $revision = (int) DB::table('purchase_orders')->where('id', $w['order']->id)->value('revision');

        $response = $this->portalJsonPost('/portal/kirim');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(
            ['finished_in_session', 'finished_total', 'in_progress', 'incomplete', 'items_total', 'matches_po', 'not_started', 'unrepairable_count'],
            collect(array_keys($response->json('crosscheck')))->sort()->values()->all(),
            'Kunci crosscheck PERSIS seperti sebelum 6.11a.',
        );
        $row = DB::table('purchase_orders')->where('id', $w['order']->id)->first();
        $this->assertSame('selesai', $row->status);
        $this->assertSame($revision + 1, (int) $row->revision);
        $this->assertNull($row->updated_by);
        $event = DB::table('purchase_order_status_events')->where('purchase_order_id', $w['order']->id)->where('to_status', 'selesai')->sole();
        $this->assertNull($event->actor_user_id);
        $this->assertSame($w['session']->id, $event->work_session_id);
    }

    public function test_p2_a_submission_with_remaining_assets_leaves_the_order_in_progress_and_opens_one_transaction(): void
    {
        $w = $this->world(2, 1);
        $begins = 0;
        Event::listen(TransactionBeginning::class, function () use (&$begins): void {
            $begins++;
        });

        $response = $this->portalJsonPost('/portal/kirim');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(1, $response->json('crosscheck.not_started'));
        $this->assertSame('dalam_pengerjaan', $this->orderStatus($w['order']));
        $this->assertSame(1, $begins, 'Prapemeriksaan crosscheck mencegah transaksi kedua yang sia-sia.');
    }

    public function test_p3_a_failure_while_completing_never_turns_the_submission_into_a_500(): void
    {
        $w = $this->world(1, 1);
        $handler = $this->captureLogRecords();
        $this->app->bind(PurchaseOrderLifecycle::class, fn (): PurchaseOrderLifecycle => new class(app(PurchaseOrderFiles::class), app(WorkSessionTerminator::class), app(PendingProposalRejector::class)) extends PurchaseOrderLifecycle
        {
            public function completeAfterSubmission(PurchaseOrder $order, string $workSessionId): bool
            {
                throw new QueryException('sqlite', 'update purchase_orders', [], new PDOException('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock'));
            }
        });

        $response = $this->portalJsonPost('/portal/kirim');

        $this->assertSame(200, $response->getStatusCode(), 'Kirim sudah ter-commit; jawabannya tetap sukses.');
        $this->assertSame('dikirim', DB::table('work_sessions')->where('id', $w['session']->id)->value('closed_reason'));
        $this->assertSame('dalam_pengerjaan', $this->orderStatus($w['order']), 'PO tetap Dalam Pengerjaan: tombol cadangan petugas berlaku.');
        $warnings = array_values(array_filter($handler->getRecords(), fn ($r): bool => $r->level->name === 'Warning'));
        $this->assertCount(1, $warnings, 'Deadlock/batas tunggu dicatat satu WARNING oleh ConcurrencyFailure.');
        $this->assertEqualsCanonicalizing(['action', 'purchase_order_id', 'work_session_id', 'exception', 'message'], array_keys($warnings[0]->context));
        $this->assertEquals(['purchase_order_id' => $w['order']->id, 'work_session_id' => $w['session']->id, 'action' => 'purchase_order.complete_after_submission'], array_intersect_key($warnings[0]->context, array_flip(['action', 'purchase_order_id', 'work_session_id'])));
    }

    public function test_p3b_any_other_failure_is_reported_with_an_id_only_error_record_and_never_a_500(): void
    {
        $w = $this->world(1, 1);
        $handler = $this->captureLogRecords();
        $this->app->bind(PurchaseOrderLifecycle::class, fn (): PurchaseOrderLifecycle => new class(app(PurchaseOrderFiles::class), app(WorkSessionTerminator::class), app(PendingProposalRejector::class)) extends PurchaseOrderLifecycle
        {
            public function completeAfterSubmission(PurchaseOrder $order, string $workSessionId): bool
            {
                throw new \RuntimeException('galat tak terduga');
            }
        });

        $this->assertSame(200, $this->portalJsonPost('/portal/kirim')->getStatusCode());
        $this->assertSame('dalam_pengerjaan', $this->orderStatus($w['order']));
        $mine = array_values(array_filter($handler->getRecords(), fn ($r): bool => $r->level->name === 'Error' && $r->message === 'Selesai oleh sistem sesudah Kirim gagal; PO tetap Dalam Pengerjaan.'));
        $this->assertCount(1, $mine);
        $this->assertSame(['purchase_order_id' => $w['order']->id, 'work_session_id' => $w['session']->id], $mine[0]->context, 'Konteks log HANYA id.');
        $this->assertSame([], array_filter($handler->getRecords(), fn ($r): bool => $r->level->name === 'Warning'));
    }

    public function test_p5_after_a_completing_submission_the_next_portal_page_is_the_submitted_variant(): void
    {
        $w = $this->world(1, 1);
        $this->assertSame(200, $this->portalJsonPost('/portal/kirim')->getStatusCode());
        $this->assertSame('selesai', $this->orderStatus($w['order']));

        $after = $this->browseGet('/portal');

        $this->assertSame(403, $after->getStatusCode());
        $this->assertSame('submitted', $this->portalPage($after)['props']['variant']);
    }

    public function test_p6_the_submission_body_carries_no_order_status(): void
    {
        $this->world(1, 1);

        $response = $this->portalJsonPost('/portal/kirim');

        $this->assertSame(['result', 'crosscheck'], array_keys($response->json()));
        $this->assertSame('submitted', $response->json('result'));
        $this->assertStringNotContainsString('selesai', strtolower((string) $response->getContent()), 'Daftar putih ADR-0013 butir 14: tanpa status PO.');
    }
}
