<?php

namespace Tests\Feature\VendorProposals;

use App\Models\User;
use App\Models\VendorStatusProposal;
use App\Support\VendorProposals\VendorProposalDecider;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsVendorWork;
use Tests\TestCase;

/**
 * Checkpoint 6.9b-2, S32 (regresi scope): `VendorStatusProposalBuilder::pendingForOrder()` dan `pendingForAsset()` adalah satu sumber
 * "usulan menunggu" (dipakai penolak otomatis, `propose()`, dan petunjuk layar). Data: dua PO, usulan menunggu, disetujui, dan
 * ditolak; hasil = himpunan id persis. Filter `decision` pada `pendingForOrder()` HANYA teruji di sini (penolak otomatis melewati
 * usulan final dengan sendirinya, jadi menghapus filter tidak mengubah perilakunya).
 */
class PendingProposalScopesTest extends TestCase
{
    use BuildsVendorWork, RefreshDatabase;

    private User $officer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPurchaseOrders();
        $this->fakeVendorPhotoDisk();
        $this->officer = $this->poUser('inventaris');
    }

    protected function tearDown(): void
    {
        $this->tearDownPurchaseOrders();

        parent::tearDown();
    }

    public function test_s32_the_scopes_return_exactly_the_pending_proposals_of_the_order_or_the_asset(): void
    {
        ['order' => $orderA, 'session' => $sessionA, 'assets' => [$a1, $a2, $a3]] = $this->vendorWorld(3);
        ['order' => $orderB, 'session' => $sessionB, 'assets' => [$b1]] = $this->vendorWorld(1);
        $target = $this->statusOf('RUSAK_BERAT')->id;
        $propose = function ($session, string $number) use ($target): VendorStatusProposal {
            $this->startAsset($session, $number);

            return $this->recorder()->propose($session->id, $this->hashOf($session), $number, ['status_id' => $target], CarbonImmutable::now('UTC'));
        };

        $pendingA1 = $propose($sessionA, $a1);
        $decidedA2 = $propose($sessionA, $a2);
        $rejectedA3 = $propose($sessionA, $a3);
        $pendingB1 = $propose($sessionB, $b1);
        app(VendorProposalDecider::class)->approve(VendorStatusProposal::query()->findOrFail($decidedA2->id), $this->officer, 'Disetujui uji');
        app(VendorProposalDecider::class)->reject(VendorStatusProposal::query()->findOrFail($rejectedA3->id), $this->officer, 'Ditolak uji');

        $ids = fn ($query): array => $query->pluck('id')->sort()->values()->all();

        $this->assertSame([$pendingA1->id], $ids(VendorStatusProposal::query()->pendingForOrder($orderA->id)));
        $this->assertSame([$pendingB1->id], $ids(VendorStatusProposal::query()->pendingForOrder($orderB->id)));
        $this->assertSame([$pendingA1->id], $ids(VendorStatusProposal::query()->pendingForAsset($pendingA1->asset_id)));
        $this->assertSame([], $ids(VendorStatusProposal::query()->pendingForAsset($decidedA2->asset_id)), 'Usulan final melepas slot.');
        $this->assertSame([], $ids(VendorStatusProposal::query()->pendingForAsset($rejectedA3->asset_id)));
        $this->assertSame(1, VendorStatusProposal::query()->pendingForOrder($orderA->id)->count());
        $this->assertSame(3, VendorStatusProposal::query()->where('purchase_order_id', $orderA->id)->count(), 'Kontrol positif: PO A memang punya tiga usulan.');
    }
}
