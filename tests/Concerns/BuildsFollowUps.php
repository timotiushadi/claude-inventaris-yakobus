<?php

namespace Tests\Concerns;

use App\Enums\VendorStatusProposalDecision;
use App\Models\FollowUpItem;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Tenant;
use App\Models\VendorStatusProposal;
use App\Models\VendorWorkItem;
use App\Models\WorkSession;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use App\Support\VendorProposals\VendorProposalDecider;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Dunia uji Daftar Tindak Lanjut (checkpoint 6.10a): baris Tindak Lanjut dibuat lewat jalur NYATA (pemutus usulan dan Batal PO lewat
 * pintu publik Lifecycle), bukan pabrik, supaya asal baris (disetujui, ditolak, ditolak otomatis) sungguh berasal dari penulisnya.
 * Memakai dunia vendor ({@see BuildsVendorWork}): PO aktif sungguhan, sesi lewat penulis resmi. Pabrik hanya untuk data tenant lain
 * dan daftar besar (jumlah kueri), lewat {@see self::factoryFollowUp()}.
 */
trait BuildsFollowUps
{
    use BuildsVendorWork;

    /**
     * PO aktif dengan `$count` aset yang dimulai dan masing-masing diusulkan ke `$targetCode`.
     *
     * @return array{order: PurchaseOrder, session: WorkSession, assets: list<string>, proposals: list<VendorStatusProposal>}
     */
    protected function pendingWorld(int $count = 1, string $targetCode = 'RUSAK_BERAT'): array
    {
        ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->vendorWorld($count);
        $proposals = [];

        foreach ($assets as $asset) {
            $this->startAsset($session, $asset);
            $proposals[] = $this->recorder()->propose($session->id, $this->hashOf($session), $asset, ['status_id' => $this->statusOf($targetCode)->id, 'note' => 'Catatan vendor'], CarbonImmutable::now('UTC'));
        }

        return ['order' => $order, 'session' => $session, 'assets' => $assets, 'proposals' => $proposals];
    }

    protected function followUpOf(VendorStatusProposal $proposal): FollowUpItem
    {
        return FollowUpItem::query()->where('vendor_status_proposal_id', $proposal->id)->firstOrFail();
    }

    /**
     * Satu Tindak Lanjut TERBUKA dari usulan yang DISETUJUI lewat pemutus.
     *
     * @return array{item: FollowUpItem, world: array<string, mixed>}
     */
    protected function approvedFollowUp(): array
    {
        $world = $this->pendingWorld();
        app(VendorProposalDecider::class)->approve($world['proposals'][0], $this->poUser('inventaris'), 'Disetujui uji');

        return ['item' => $this->followUpOf($world['proposals'][0]), 'world' => $world];
    }

    /**
     * Satu Tindak Lanjut TERBUKA dari usulan yang DITOLAK petugas lewat pemutus.
     *
     * @return array{item: FollowUpItem, world: array<string, mixed>}
     */
    protected function rejectedFollowUp(): array
    {
        $world = $this->pendingWorld();
        app(VendorProposalDecider::class)->reject($world['proposals'][0], $this->poUser('inventaris'), 'Ditolak uji');

        return ['item' => $this->followUpOf($world['proposals'][0]), 'world' => $world];
    }

    /**
     * Satu Tindak Lanjut TERBUKA dari usulan yang DITOLAK OTOMATIS oleh Batal PO (pintu publik Lifecycle).
     *
     * @return array{item: FollowUpItem, world: array<string, mixed>}
     */
    protected function autoRejectedFollowUp(string $reason = 'Alasan batal uji'): array
    {
        $world = $this->pendingWorld();
        $this->cancelOrder($world['order'], $reason);

        return ['item' => $this->followUpOf($world['proposals'][0]), 'world' => $world];
    }

    protected function cancelOrder(PurchaseOrder $order, string $reason = 'Alasan batal uji'): void
    {
        $fresh = PurchaseOrder::query()->findOrFail($order->id);
        app(PurchaseOrderLifecycle::class)->cancel($fresh, $reason, $fresh->revision, $this->poUser('admin'));
    }

    /**
     * Usulan lewat pabrik (bukan penulis) di tenant tertentu: dipakai untuk data tenant lain dan untuk daftar besar. `$decision` null =
     * menunggu; selain itu usulan sudah diputuskan (syarat lahirnya Tindak Lanjut).
     */
    protected function factoryProposal(?Tenant $tenant = null, ?VendorStatusProposalDecision $decision = VendorStatusProposalDecision::Disetujui): VendorStatusProposal
    {
        $tenant ??= $this->tenant;
        $order = PurchaseOrder::factory()->create(['tenant_id' => $tenant->id]);
        $row = PurchaseOrderItem::factory()->create(['purchase_order_id' => $order->id, 'tenant_id' => $tenant->id]);
        $work = VendorWorkItem::factory()->create(['purchase_order_item_id' => $row->id]);
        $factory = VendorStatusProposal::factory();

        return ($decision === null ? $factory : $factory->decided($decision))->create(['vendor_work_item_id' => $work->id]);
    }

    protected function factoryFollowUp(?Tenant $tenant = null, VendorStatusProposalDecision $decision = VendorStatusProposalDecision::Disetujui): FollowUpItem
    {
        return FollowUpItem::factory()->create(['vendor_status_proposal_id' => $this->factoryProposal($tenant, $decision)->id]);
    }

    /**
     *  Tindak Lanjut terbuka (usulan disetujui lewat pabrik) di SATU rantai baris kerja tenant aktif: murah untuk daftar besar
     * (hanya satu PO, satu baris PO, satu baris kerja; usulan yang sudah diputuskan tidak menempati slot).
     *
     * @return list<FollowUpItem>
     */
    protected function factoryFollowUps(int $count): array
    {
        $order = PurchaseOrder::factory()->create(['tenant_id' => $this->tenant->id]);
        $row = PurchaseOrderItem::factory()->create(['purchase_order_id' => $order->id, 'tenant_id' => $this->tenant->id]);
        $work = VendorWorkItem::factory()->create(['purchase_order_item_id' => $row->id]);
        $status = $this->statusOf('RUSAK_BERAT')->id;
        $items = [];

        for ($i = 0; $i < $count; $i++) {
            $proposal = VendorStatusProposal::factory()->decided()->create(['vendor_work_item_id' => $work->id, 'proposed_status_id' => $status]);
            $items[] = FollowUpItem::factory()->create(['vendor_status_proposal_id' => $proposal->id]);
        }

        return $items;
    }

    protected function followUpRow(FollowUpItem $item): object
    {
        return DB::table('follow_up_items')->where('id', $item->id)->first();
    }
}
