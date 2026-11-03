<?php

namespace Tests\Feature\PurchaseOrders;

use App\Exceptions\PurchaseOrderException;
use App\Models\Asset;
use App\Models\MasterStatus;
use App\Models\Partner;
use App\Support\PurchaseOrders\PurchaseOrderWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsPurchaseOrders;
use Tests\TestCase;

/**
 * Checkpoint 6.5b, commit 1 (Q2) -- predikat kelayakan yang diekstrak dari {@see PurchaseOrderWriter} punya SATU
 * sumber: Mitra (`Partner::scopeEligibleForPurchaseOrder()` = `isEligibleForPurchaseOrder()` = penerimaan Draft) dan
 * aset (`draftBlockingReason()` = hasil `create`).
 */
class PurchaseOrderEligibilityTest extends TestCase
{
    use BuildsPurchaseOrders, RefreshDatabase;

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

    /**
     * P14: kemampuan scope, predikat per baris, dan penulis Draft SEPAKAT untuk setiap Mitra.
     */
    public function test_partner_scope_predicate_and_draft_writer_agree_for_every_partner(): void
    {
        $partners = [
            'vendor aktif' => [Partner::factory()->create(['role' => Partner::ROLE_VENDOR, 'is_active' => true]), true],
            'both aktif' => [Partner::factory()->create(['role' => Partner::ROLE_BOTH, 'is_active' => true]), true],
            'supplier aktif' => [Partner::factory()->create(['role' => Partner::ROLE_SUPPLIER, 'is_active' => true]), false],
            'vendor nonaktif' => [Partner::factory()->create(['role' => Partner::ROLE_VENDOR, 'is_active' => false]), false],
            'both nonaktif' => [Partner::factory()->create(['role' => Partner::ROLE_BOTH, 'is_active' => false]), false],
            'vendor dibuang' => [Partner::factory()->create(['role' => Partner::ROLE_VENDOR, 'is_active' => true]), false],
        ];
        $partners['vendor dibuang'][0]->delete();

        $inScope = Partner::query()->eligibleForPurchaseOrder()->pluck('id')->all();

        // Himpunan scope: vendor aktif, both aktif, dan vendor bawaan setUp (aktif). Tidak ada yang lain.
        $this->assertEqualsCanonicalizing(
            [$partners['vendor aktif'][0]->id, $partners['both aktif'][0]->id, $this->vendor->id],
            $inScope,
        );

        foreach ($partners as $label => [$partner, $expected]) {
            $fresh = Partner::withTrashed()->findOrFail($partner->id);

            $this->assertSame($expected, in_array($partner->id, $inScope, true), "scope: {$label}");
            $this->assertSame($expected, $fresh->isEligibleForPurchaseOrder(), "predikat: {$label}");

            $rejected = false;

            try {
                $this->makeDraft([$this->poAsset()], ['mitra_id' => $partner->id]);
            } catch (PurchaseOrderException $e) {
                $rejected = $e->reason === PurchaseOrderException::REASON_MITRA_UNAVAILABLE;
            }

            $this->assertSame($expected, ! $rejected, "penulis Draft: {$label}");
        }
    }

    /**
     * P15: `draftBlockingReason()` sama dengan hasil `create` untuk tiap jenis aset; aset yang HANYA ada di Draft
     * lain tidak terhalang (G-192).
     */
    public function test_draft_blocking_reason_matches_the_writer_outcome_for_each_asset_kind(): void
    {
        $custom = MasterStatus::factory()->create(['code' => 'KUSTOM_KUNCI', 'mengunci_transaksi' => true, 'is_system' => false]);

        $free = $this->poAsset();
        $lost = $this->poAsset(statusCode: 'HILANG');
        $customLocked = $this->poAsset(overrides: ['master_status_id' => $custom->id]);
        $inActive = $this->poAsset();
        $this->makeActivePo([$inActive]);
        $draftOnly = $this->poAsset();
        $this->makeDraft([$draftOnly]);

        $cases = [
            'bebas' => [$free, null],
            'hilang (milik proses)' => [$lost, PurchaseOrderException::REASON_ASSET_LOCKED],
            'status kustom mengunci (bukan milik proses)' => [$customLocked, null],
            'dalam PO aktif' => [$inActive, PurchaseOrderException::REASON_ASSET_IN_ACTIVE_PO],
            'hanya dalam Draft' => [$draftOnly, null],
        ];

        foreach ($cases as $label => [$asset, $expectedReason]) {
            $fresh = Asset::query()->findOrFail($asset->id);
            $reason = $this->poWriter()->draftBlockingReason($fresh, MasterStatus::withTrashed()->findOrFail($fresh->master_status_id));

            $this->assertSame($expectedReason, $reason, "petunjuk: {$label}");

            $thrown = null;

            try {
                $this->poWriter()->create($this->poPayload([$asset]), null, $this->poUser());
            } catch (PurchaseOrderException $e) {
                $thrown = $e->reason;
            }

            $this->assertSame($reason, $thrown, "penulis: {$label} (null = sukses)");
        }
    }
}
