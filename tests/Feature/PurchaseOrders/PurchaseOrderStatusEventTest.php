<?php

namespace Tests\Feature\PurchaseOrders;

use App\Enums\PurchaseOrderStatus;
use App\Exceptions\AppendOnlyRecordException;
use App\Exceptions\PurchaseOrderException;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderStatusEvent;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\TenantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Checkpoint 6.5a, S9 -- jejak status PO hanya-tambah (BR-20, S-04, K-6): baris tersimpan lengkap dengan aktor dan
 * tanpa `updated_at`; ubah, hapus, dan ubah/hapus massal ditolak; tenant event harus sama dengan tenant PO.
 * "Tepat satu event null -> draft saat Draft dibuat" dibuktikan di tahap 2 bersama `PurchaseOrderWriter`.
 */
class PurchaseOrderStatusEventTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $sy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(TenantSeeder::class);
        $this->sy = Tenant::query()->where('code', 'SY')->firstOrFail();
        app(TenantContext::class)->set($this->sy, remember: false);
    }

    private function event(): PurchaseOrderStatusEvent
    {
        $order = PurchaseOrder::factory()->create(['tenant_id' => $this->sy->id]);

        return PurchaseOrderStatusEvent::factory()->create(['purchase_order_id' => $order->id, 'actor_user_id' => User::factory()->create()->id]);
    }

    public function test_s9_the_first_event_is_stored_with_a_null_origin_the_actor_and_no_updated_at(): void
    {
        $event = $this->event();
        $fresh = $event->fresh();

        $this->assertNull($fresh->from_status);
        $this->assertSame(PurchaseOrderStatus::Draft, $fresh->to_status);
        $this->assertSame($event->actor_user_id, $fresh->actor_user_id);
        $this->assertNotNull($fresh->created_at);
        $this->assertArrayNotHasKey('updated_at', $fresh->getAttributes());
    }

    public function test_s9_update_delete_and_bulk_writes_are_rejected(): void
    {
        $event = $this->event();

        foreach ([
            fn () => $event->update(['note' => 'diubah']),
            fn () => $event->delete(),
            fn () => PurchaseOrderStatusEvent::query()->update(['note' => 'massal']),
            fn () => PurchaseOrderStatusEvent::query()->delete(),
            fn () => $event->purchaseOrder->statusEvents()->delete(),
        ] as $label => $attempt) {
            try {
                $attempt();
                $this->fail("Percobaan {$label} seharusnya ditolak.");
            } catch (AppendOnlyRecordException) {
                // diharapkan
            }
        }

        $this->assertNull($event->fresh()->note);
        $this->assertSame(1, PurchaseOrderStatusEvent::query()->count());
    }

    public function test_s9_the_event_tenant_must_match_the_purchase_order_tenant(): void
    {
        $order = PurchaseOrder::factory()->create(['tenant_id' => $this->sy->id]);
        $other = Tenant::query()->where('code', 'JP')->firstOrFail();

        $this->expectException(PurchaseOrderException::class);
        PurchaseOrderStatusEvent::factory()->create(['purchase_order_id' => $order->id, 'tenant_id' => $other->id]);
    }
}
