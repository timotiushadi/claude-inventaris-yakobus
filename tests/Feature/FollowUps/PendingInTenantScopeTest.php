<?php

namespace Tests\Feature\FollowUps;

use App\Models\VendorStatusProposal;
use App\Support\VendorProposals\PendingProposalListQuery;
use App\Support\VendorProposals\PendingProposalRowPayload;
use App\Support\VendorProposals\VendorProposalDecider;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsFollowUps;
use Tests\TestCase;

/**
 * Checkpoint 6.10a, F47 dan F48 (Q-E1 = B, IA 7.5) -- scope `VendorStatusProposalBuilder::pendingInTenant()` dan daftar baca-saja
 * {@see PendingProposalListQuery} + {@see PendingProposalRowPayload}: semua usulan MENUNGGU tenant aktif lintas PO, urut `created_at`
 * naik lalu `id` naik; tenant lain dan yang sudah diputuskan tidak ikut; tanpa kunci; baris tanpa catatan vendor/keputusan.
 */
class PendingInTenantScopeTest extends TestCase
{
    use BuildsFollowUps, RefreshDatabase;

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

    public function test_f47_the_scope_returns_every_pending_proposal_of_the_active_tenant_across_orders(): void
    {
        $w1 = $this->pendingWorld(2);
        $this->travelTo(CarbonImmutable::parse('2026-10-15 04:00:00', 'UTC'));
        $w2 = $this->pendingWorld(1);
        $decided = $w1['proposals'][0];
        app(VendorProposalDecider::class)->reject($decided->fresh(), $this->poUser('inventaris'), 'Sudah diputuskan');
        $foreign = $this->factoryProposal($this->other, null);
        $this->assertSame(1, DB::table('vendor_status_proposals')->where('tenant_id', $this->other->id)->where('decision', 'menunggu')->count(), 'Prasyarat: usulan menunggu tenant B ada.');

        $ids = VendorStatusProposal::query()->pendingInTenant()->pluck('id')->all();
        $expected = DB::table('vendor_status_proposals')->whereIn('id', [$w1['proposals'][1]->id, $w2['proposals'][0]->id])
            ->orderBy('created_at')->orderBy('id')->pluck('id')->all();

        $this->assertSame($expected, $ids);
        $this->assertCount(2, $ids);
        $this->assertNotContains($decided->id, $ids);
        $this->assertNotContains($foreign->id, $ids);
        $this->assertContains($w2['proposals'][0]->id, $ids, 'Dari PO kedua (lintas PO).');
    }

    public function test_f47b_the_list_query_and_row_payload_hold_exactly_the_readonly_keys(): void
    {
        $world = $this->pendingWorld(2);

        $page = (new PendingProposalListQuery)->paginate();
        $row = PendingProposalRowPayload::for($page->getCollection()->first());

        $this->assertSame(2, $page->total());
        $this->assertSame(2, (new PendingProposalListQuery)->total());
        $this->assertSame(['asset', 'created_at', 'current_status', 'id', 'proposed_status', 'purchase_order', 'session_label'], collect(array_keys($row))->sort()->values()->all());
        $this->assertSame(['asset_number', 'id', 'name'], collect(array_keys($row['asset']))->sort()->values()->all());
        $this->assertSame(['id', 'po_number'], collect(array_keys($row['purchase_order']))->sort()->values()->all());
        $this->assertSame($world['order']->po_number, $row['purchase_order']['po_number']);
        $this->assertSame('SPK/001', $row['session_label']);
        $this->assertStringNotContainsString('Catatan vendor', json_encode($row), 'Catatan vendor tidak dikirim.');
        $this->assertStringNotContainsString('tenant_id', json_encode($row));
        $this->assertFalse(array_key_exists('active_purchase_order_id', $page->getCollection()->first()->asset->getAttributes()));
    }

    public function test_f48_the_scope_holds_no_lock_and_the_order_is_embedded(): void
    {
        $sql = strtolower(VendorStatusProposal::query()->pendingInTenant()->toSql());

        $this->assertStringNotContainsString('for update', $sql);
        $this->assertStringNotContainsString('lock in share mode', $sql);
        $this->assertStringContainsString('order by "created_at" asc, "id" asc', $sql, 'Urutan tertanam di scope.');
        $this->assertStringContainsString('"tenant_id" = ?', $sql, 'TenantScope aktif.');
    }
}
