<?php

namespace Tests\Feature\PurchaseOrders;

use App\Contracts\PurchaseOrders\WorkSessionTerminator;
use App\Enums\PurchaseOrderStatus;
use App\Enums\WorkSessionCloseReason;
use App\Enums\WorkSessionEventType;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Models\WorkSession;
use App\Models\WorkSessionEvent;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use App\Support\WorkSessions\WorkSessionManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\AssertionFailedError;
use Tests\Concerns\BuildsWorkSessions;
use Tests\TestCase;

/**
 * Checkpoint 6.6a D17, ditulis ulang di 6.7a (ADR-0013, G-200, G-288) -- penjaga Sesi Kerja: begitu tabel `work_sessions` ada,
 * binding {@see WorkSessionTerminator} HARUS implementasi sungguhan yang menutup sesi saat PO dibatalkan. Bukan lagi
 * "binding sementara <=> tabel belum ada":
 *  - D17a: binding ke {@see WorkSessionManager}, kelas sementara lama sudah hilang, dan `AppServiceProvider` tidak menyebutnya;
 *  - D17b (INTI): PO Terbit + sesi terbuka dibatalkan lewat pintu publik `PurchaseOrderLifecycle::cancel()` dari container TANPA
 *    penggantian apa pun; barisnya diperiksa (alasan, pelaku, slot, `closed_at`, tepat satu event `closed`);
 *  - D17c: penjaga memerah bila terminator diganti implementasi kosong (kontrol negatif: asersi D17b benar-benar membedakan).
 */
class WorkSessionTerminatorGuardTest extends TestCase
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

    public function test_d17a_the_terminator_is_the_work_session_manager_and_the_old_stub_is_gone(): void
    {
        $this->assertInstanceOf(WorkSessionManager::class, app(WorkSessionTerminator::class));
        $this->assertFalse(class_exists('App\\Support\\PurchaseOrders\\PendingWorkSessionTerminator'), 'Kelas sementara 6.6a harus sudah dihapus.');

        $provider = (string) file_get_contents(app_path('Providers/AppServiceProvider.php'));
        $this->assertStringNotContainsString('PendingWorkSessionTerminator', $provider);
        $this->assertStringContainsString('WorkSessionManager::class', $provider);
    }

    /**
     * Batalkan PO Terbit ber-sesi lewat pintu publik dari container dan periksa barisnya. Gagal dengan pesan jelas bila
     * sesi tidak ditutup sebagaimana mestinya.
     */
    private function assertCancellationClosesTheSession(): void
    {
        $order = $this->issuedPo();
        $opener = $this->poUser('inventaris');
        $canceller = $this->poUser('admin');
        $session = $this->openSession($order, $opener)->session;
        $this->assertSame($order->id, WorkSession::query()->findOrFail($session->id)->open_purchase_order_id, 'Prasyarat: sesi terbuka.');

        app(PurchaseOrderLifecycle::class)->cancel($order, 'Dibatalkan oleh uji D17', $order->fresh()->revision, $canceller);

        $this->assertSame(PurchaseOrderStatus::Dibatalkan, $order->fresh()->status);

        $row = WorkSession::query()->findOrFail($session->id);

        if ($row->closed_at === null) {
            throw new AssertionFailedError('Pembatalan PO tidak menutup Sesi Kerja: terminator tidak melakukan penutupan (G-200).');
        }

        $this->assertSame(WorkSessionCloseReason::PoDibatalkan, $row->closed_reason);
        $this->assertSame($canceller->id, $row->closed_by, 'closed_by = pembatal PO (Q-1 = A).');
        $this->assertNull($row->open_purchase_order_id, 'Slot dikosongkan.');
        $closedEvents = WorkSessionEvent::query()->where('work_session_id', $session->id)->where('type', WorkSessionEventType::Closed)->get();
        $this->assertCount(1, $closedEvents, 'Tepat satu event closed.');
        $this->assertSame(WorkSessionCloseReason::PoDibatalkan, $closedEvents->first()->closed_reason);
        $this->assertSame($canceller->id, $closedEvents->first()->actor_user_id);
    }

    public function test_d17b_cancelling_a_po_closes_its_open_session_through_the_unreplaced_container_binding(): void
    {
        $this->assertCancellationClosesTheSession();
    }

    public function test_d17c_the_guard_goes_red_when_the_terminator_is_replaced_by_a_no_op(): void
    {
        app()->bind(WorkSessionTerminator::class, fn () => new class implements WorkSessionTerminator
        {
            public function terminateForCancellation(PurchaseOrder $order, User $by): void {}
        });

        try {
            $this->assertCancellationClosesTheSession();
            $this->fail('Penjaga seharusnya merah bila terminator tidak menutup sesi.');
        } catch (AssertionFailedError $e) {
            $this->assertStringContainsString('tidak menutup Sesi Kerja', $e->getMessage());
        }

        // Kontrol positif: sesi memang tertinggal terbuka pada keadaan itu.
        $this->assertSame(1, WorkSession::query()->whereNotNull('open_purchase_order_id')->count());
    }
}
