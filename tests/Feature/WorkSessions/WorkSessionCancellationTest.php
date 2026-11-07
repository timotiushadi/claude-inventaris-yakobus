<?php

namespace Tests\Feature\WorkSessions;

use App\Contracts\PurchaseOrders\WorkSessionTerminator;
use App\Enums\PurchaseOrderStatus;
use App\Enums\WorkSessionEventType;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Models\WorkSession;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use App\Support\WorkSessions\WorkSessionManager;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\Concerns\BuildsWorkSessions;
use Tests\Support\WorkSessionManagerProbe;
use Tests\TestCase;

/**
 * Checkpoint 6.7a, W14 sampai W16 -- {@see WorkSessionManager::terminateForCancellation()} lewat
 * pintu publik `PurchaseOrderLifecycle::cancel()` (G-200, G-288, Q-1 = A, Q-2): sesi terbuka ditutup `po_dibatalkan` dengan
 * `closed_by` = pembatal, sesi yang sudah ditutup petugas tak diubah, sesi yang sudah lewat batas ditulis `otomatis`; seluruh
 * Batal atomik bersama penutupan sesi (penulis SUNGGUHAN yang melempar, bukan mata-mata); dan sesi dikunci PALING AKHIR,
 * sesudah aset -> PO -> baris PO (urutan pernyataan lewat `DB::listen`).
 */
class WorkSessionCancellationTest extends TestCase
{
    use BuildsWorkSessions, RefreshDatabase;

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

    private function cancel(PurchaseOrder $order, ?User $by = null): PurchaseOrder
    {
        return app(PurchaseOrderLifecycle::class)->cancel($order, 'Dibatalkan', $order->fresh()->revision, $by ?? $this->poUser('admin'));
    }

    private function row(WorkSession $session): object
    {
        return DB::table('work_sessions')->where('id', $session->id)->first();
    }

    public function test_w14_cancelling_a_po_closes_its_open_session_with_the_canceller_as_actor(): void
    {
        $order = $this->issuedPo();
        $canceller = $this->poUser('admin');
        $session = $this->openSession($order, $this->poUser('inventaris'))->session;

        $this->cancel($order, $canceller);

        $row = $this->row($session);
        $this->assertSame('po_dibatalkan', $row->closed_reason);
        $this->assertSame($canceller->id, $row->closed_by);
        $this->assertNull($row->open_purchase_order_id);
        $this->assertNotNull($row->closed_at);
        $this->assertSame(PurchaseOrderStatus::Dibatalkan, $order->fresh()->status);
        $this->assertSame(0, DB::table('assets')->whereNotNull('active_purchase_order_id')->count(), 'Klaim aset lepas.');
        $this->assertSame(1, DB::table('work_session_events')->where('work_session_id', $session->id)->where('type', 'closed')->count());
        $this->assertPurchaseOrderInvariant();
    }

    public function test_w14_a_session_already_closed_by_an_officer_is_left_untouched(): void
    {
        $order = $this->issuedPo();
        $user = $this->poUser('inventaris');
        $session = $this->openSession($order, $user)->session;
        $this->manager()->close($session, $user, CarbonImmutable::now('UTC'));
        $before = $this->row($session);
        $events = DB::table('work_session_events')->count();

        $this->cancel($order);

        $this->assertEquals($before, $this->row($session));
        $this->assertSame($events, DB::table('work_session_events')->count());
        $this->assertSame(PurchaseOrderStatus::Dibatalkan, $order->fresh()->status);
    }

    public function test_w14_a_session_already_past_its_limit_is_written_otomatis_not_po_dibatalkan(): void
    {
        $order = $this->issuedPo();
        $session = WorkSession::factory()->create([
            'purchase_order_id' => $order->id,
            'created_at' => CarbonImmutable::parse('2026-08-01 03:00:00', 'UTC'),
            'updated_at' => CarbonImmutable::parse('2026-08-01 03:00:00', 'UTC'),
        ]);

        $this->cancel($order);

        $row = $this->row($session);
        $this->assertSame('otomatis', $row->closed_reason);
        $this->assertNull($row->closed_by);
        $this->assertSame('2026-09-29 17:00:00', substr((string) $row->closed_at, 0, 19));
        $this->assertNull($row->open_purchase_order_id);
    }

    public function test_w14_cancelling_a_draft_and_another_po_does_not_touch_unrelated_sessions(): void
    {
        $draft = $this->makeDraft([$this->poAsset()]);
        $other = $this->issuedPo();
        $otherSession = $this->openSession($other)->session;
        $writes = [];
        DB::listen(function ($query) use (&$writes): void {
            if (preg_match('/^\s*(insert into|update)\s+"?(work_sessions|work_session_events)"?/i', $query->sql) === 1) {
                $writes[] = $query->sql;
            }
        });

        $this->cancel($draft);
        $this->assertSame(PurchaseOrderStatus::Dibatalkan, $draft->fresh()->status);
        $this->assertSame([], $writes, 'Batal Draft tidak menulis sesi atau event sesi.');

        // Batal PO-A tidak menyentuh sesi PO-B.
        $victim = $this->issuedPo();
        $this->openSession($victim);
        $this->cancel($victim);
        $this->assertNotNull($this->row($otherSession)->open_purchase_order_id);
        $this->assertNull($this->row($otherSession)->closed_at);
    }

    public function test_w15_a_failure_while_writing_the_closure_event_rolls_the_whole_cancellation_back(): void
    {
        $order = $this->issuedPo();
        $session = $this->openSession($order, $this->poUser('inventaris'))->session;
        $revision = $order->fresh()->revision;

        $probe = app(WorkSessionManagerProbe::class);
        $probe->failOn = WorkSessionEventType::Closed;
        app()->bind(WorkSessionTerminator::class, fn () => $probe);

        try {
            app(PurchaseOrderLifecycle::class)->cancel($order, 'Gagal', $revision, $this->poUser('admin'));
            $this->fail('Kegagalan buatan diharapkan.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('[closed]', $e->getMessage());
        }

        $fresh = $order->fresh();
        $this->assertSame([PurchaseOrderStatus::Terbit, $revision], [$fresh->status, $fresh->revision]);
        $this->assertPurchaseOrderInvariant();
        $this->assertSame(1, DB::table('assets')->whereNotNull('active_purchase_order_id')->count(), 'Klaim aset utuh.');
        $row = $this->row($session);
        $this->assertNull($row->closed_at, 'Baris sesi yang sudah diubah ikut dibatalkan.');
        $this->assertSame($order->id, $row->open_purchase_order_id);
        $this->assertSame(0, DB::table('work_session_events')->where('type', 'closed')->count());

        // Kontrol positif: tanpa kegagalan buatan pembatalan yang sama berhasil dan menutup sesi.
        $probe->failOn = null;
        app(PurchaseOrderLifecycle::class)->cancel($order, 'Berhasil', $revision, $this->poUser('admin'));
        $this->assertSame('po_dibatalkan', $this->row($session)->closed_reason);
    }

    public function test_w16_the_session_is_locked_last_after_assets_the_order_and_its_items(): void
    {
        $order = $this->issuedPo();
        $this->openSession($order);
        $this->poAsset();
        $sequence = [];
        Event::listen(TransactionBeginning::class, function () use (&$sequence): void {
            $sequence[] = 'BEGIN';
        });
        DB::listen(function ($query) use (&$sequence): void {
            if (preg_match('/\b(?:from|update|into)\s+"?(\w+)"?/i', $query->sql, $match) === 1) {
                $sequence[] = $match[1];
            }
        });

        $this->cancel($order);

        // Hanya transaksi Batal (BEGIN terakhir; savepoint di bawah transaksi uji).
        $start = array_search('BEGIN', array_reverse($sequence, true), true);
        $transaction = array_slice($sequence, $start + 1);
        $first = fn (string $table): int|false => array_search($table, $transaction, true);

        $this->assertNotFalse($first('assets'));
        $this->assertNotFalse($first('work_sessions'));
        $this->assertLessThan($first('purchase_orders'), $first('assets'), 'aset sebelum PO');
        $this->assertLessThan($first('purchase_order_items'), $first('purchase_orders'), 'PO sebelum baris PO');
        $this->assertLessThan($first('work_sessions'), $first('purchase_order_items'), 'baris PO sebelum sesi');
        $this->assertLessThan($first('work_session_events'), $first('work_sessions'), 'sesi sebelum event sesi');

        // Sesi sudah dikunci SEBELUM klaim baris PO dilepas (penulisan baris PO terakhir): tidak ada tulisan sesi sesudahnya.
        $lastItem = array_key_last(array_filter($transaction, fn (string $table): bool => $table === 'purchase_order_items'));
        $lastSession = array_key_last(array_filter($transaction, fn (string $table): bool => in_array($table, ['work_sessions', 'work_session_events'], true)));
        $this->assertLessThan($lastItem, $lastSession, 'penutupan sesi selesai sebelum klaim baris PO dilepas');
    }
}
