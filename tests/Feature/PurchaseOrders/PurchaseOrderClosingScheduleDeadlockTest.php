<?php

namespace Tests\Feature\PurchaseOrders;

use App\Contracts\PurchaseOrders\PendingProposalRejector;
use App\Contracts\PurchaseOrders\WorkSessionTerminator;
use App\Enums\PurchaseOrderStatus;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Support\PurchaseOrders\PurchaseOrderFiles;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\DeadlockException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\BuildsClosingSchedules;
use Tests\TestCase;

/**
 * Checkpoint 6.11e, SH6 (SQLite): korban deadlock SESUDAH jadwal ditulis. Transaksi pembungkus `RefreshDatabase` SENGAJA
 * di-commit di setUp: di dalamnya Laravel tidak menggulung savepoint pada galat konkurensi (ia mengandalkan InnoDB menggulung
 * seluruh transaksi), sehingga yang diuji bukan perilaku produksi. Tanpa pembungkus, transaksi Ditutup adalah transaksi TERLUAR
 * seperti di produksi; `RefreshDatabase` melihat tidak ada transaksi di akhir dan memigrasi ulang untuk test berikutnya.
 */
class PurchaseOrderClosingScheduleDeadlockTest extends TestCase
{
    use BuildsClosingSchedules, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        DB::commit();
        $this->setUpClosingSchedules();
    }

    protected function tearDown(): void
    {
        $this->tearDownPurchaseOrders();

        parent::tearDown();
    }

    public function test_sh6_a_deadlock_after_the_schedule_writes_rolls_them_back_and_answers_retry(): void
    {
        $asset = $this->poAsset();
        $this->scheduleFor($asset);
        $order = $this->closingPo([$asset]);
        $before = $this->scheduleRow($asset);
        $user = $this->poUser('inventaris');
        app()->bind(PurchaseOrderLifecycle::class, fn (): PurchaseOrderLifecycle => new class(app(PurchaseOrderFiles::class), app(WorkSessionTerminator::class), app(PendingProposalRejector::class)) extends PurchaseOrderLifecycle
        {
            protected function persistTransition(PurchaseOrder $order, PurchaseOrderStatus $from, PurchaseOrderStatus $to, ?User $by, ?string $note, ?string $workSessionId, ?string $documentPath): void
            {
                // Kontrol: jadwal sudah ditulis di transaksi ini saat korban deadlock terjadi.
                if (DB::table('asset_maintenance_schedules')->where('last_maintained_at', 'like', '2026-11-20%')->doesntExist()) {
                    throw new \RuntimeException('Jadwal seharusnya sudah ditulis sebelum status PO.');
                }

                throw new DeadlockException('Deadlock found when trying to get lock; try restarting transaction');
            }
        });
        // Rute menyimpan instans controller sesudah permintaan pertama; dilepas supaya binding baru dipakai.
        Route::getRoutes()->getByName('purchase-orders.confirmation.scan.store')->flushController();
        $this->travelTo(CarbonImmutable::parse('2026-11-28 04:00:00', 'UTC'));
        $this->assertSame(0, DB::transactionLevel());

        $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $this->tenant->id])
            ->post(route('purchase-orders.confirmation.scan.store', $order), [
                'expected_revision' => DB::table('purchase_orders')->where('id', $order->id)->value('revision'),
                'confirmation_scan' => $this->confirmationFile(),
                'update_schedules' => '1',
                'expected_schedules' => [$asset->id => '2026-12-10'],
            ], ['X-Inertia' => 'true'])
            ->assertStatus(303)->assertSessionHas('inertia.flash_data.toast.message', __('ui.purchase_order.flash.concurrency_retry'));

        $this->assertSame($before, $this->scheduleRow($asset));
        $this->assertSame('selesai', $this->orderStatus($order));
        $this->assertSame([], $this->storedPoFiles());
    }
}
