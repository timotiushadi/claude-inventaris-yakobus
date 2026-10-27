<?php

namespace Tests\Feature\PurchaseOrders;

use App\Enums\PurchaseOrderStatus;
use App\Exceptions\MasterDataDeletionException;
use App\Models\Partner;
use App\Models\PurchaseOrder;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\TenantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Checkpoint 6.5a, S16 (K-7) -- Mitra yang dipakai SATU PO mana pun, di tenant mana pun, tidak boleh dibuang (BR-08,
 * BR-09). Mitra adalah master bersama seluruh tenant, jadi pemeriksaannya lintas tenant (`isUsedInAnyTenant`, hanya
 * ya/tidak): Admin SY tidak boleh membuang Mitra yang dipakai Draft PO milik AG. Menonaktifkan tetap boleh.
 */
class PartnerPurchaseOrderUsageTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $sy;

    private Tenant $ag;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(TenantSeeder::class);
        $this->sy = Tenant::query()->where('code', 'SY')->firstOrFail();
        $this->ag = Tenant::query()->where('code', 'AG')->firstOrFail();
        app(TenantContext::class)->set($this->sy, remember: false);
    }

    public function test_s16_a_partner_used_by_a_draft_of_another_tenant_cannot_be_discarded_from_the_active_tenant(): void
    {
        $used = Partner::factory()->create(['role' => Partner::ROLE_VENDOR]);
        $free = Partner::factory()->create(['role' => Partner::ROLE_VENDOR]);
        PurchaseOrder::factory()->create(['tenant_id' => $this->ag->id, 'mitra_id' => $used->id]);

        $this->assertTrue($used->isInUse());
        $this->assertFalse($free->isInUse(), 'Kontrol positif: Mitra tanpa pemakai tidak terhitung dipakai.');

        try {
            $used->discard();
            $this->fail('Mitra yang dipakai PO tidak boleh dibuang.');
        } catch (MasterDataDeletionException) {
            $this->assertNull($used->fresh()->deleted_at);
        }

        $free->discard();
        $this->assertNotNull(Partner::withTrashed()->findOrFail($free->id)->deleted_at);

        // Menonaktifkan tetap boleh.
        $used->deactivate();
        $this->assertFalse($used->fresh()->is_active);
    }

    public function test_s16_the_partner_stays_held_by_a_purchase_order_whatever_its_status(): void
    {
        $partner = Partner::factory()->create(['role' => Partner::ROLE_BOTH]);
        PurchaseOrder::factory()->statusOnlyForMapTests(PurchaseOrderStatus::Dibatalkan)
            ->create(['tenant_id' => $this->sy->id, 'mitra_id' => $partner->id]);

        $this->assertTrue($partner->isInUse(), 'PO Dibatalkan pun tetap menahan Mitra (K-7).');
    }
}
