<?php

namespace Tests\Feature\VendorProposals;

use App\Enums\AssetStatusChangeSource;
use App\Enums\PurchaseOrderStatus;
use App\Exceptions\AssetStatusException;
use App\Models\Asset;
use App\Models\MasterStatus;
use App\Models\User;
use App\Support\Assets\AssetStatusChanger;
use App\Support\Assets\ProposableStatuses;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use Tests\Concerns\BuildsPurchaseOrders;
use Tests\TestCase;

/**
 * Checkpoint 6.9a, A6 (versi penulis status), A7, dan {@see ProposableStatuses} -- `AssetStatusChanger::applyVendorProposal()`
 * (ADR-0013 butir 17, G-193): SATU-SATUNYA pengecualian larangan "aset dalam PO aktif". PO aktif SUNGGUHAN lewat inti Lifecycle
 * ({@see BuildsPurchaseOrders::makeActivePo()}, bukan tiruan kontrak). Kontrol: jalur manual ({@see AssetStatusChanger::changeManually()}
 * dan `manualChangeBlockingReason`) pada aset yang sama TETAP menolak; pengecualian tidak bocor ke sana.
 */
class ApplyVendorProposalTest extends TestCase
{
    use BuildsPurchaseOrders, RefreshDatabase;

    private User $officer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPurchaseOrders();
        $this->officer = $this->poUser('inventaris');
    }

    protected function tearDown(): void
    {
        $this->tearDownPurchaseOrders();

        parent::tearDown();
    }

    private function changer(): AssetStatusChanger
    {
        return app(AssetStatusChanger::class);
    }

    /**
     * @return list<object> riwayat status aset, terlama dulu
     */
    private function historyOf(Asset $asset): array
    {
        return DB::table('asset_status_histories')->where('asset_id', $asset->id)->orderBy('created_at')->orderBy('id')->get()->all();
    }

    private function statusIdOf(Asset $asset): string
    {
        return (string) DB::table('assets')->where('id', $asset->id)->value('master_status_id');
    }

    private function apply(Asset $asset, MasterStatus $target, string $proposalId = 'ignored', string $note = 'Setuju, kondisi dicek'): void
    {
        DB::transaction(fn () => $this->changer()->applyVendorProposal($asset, $target, $this->officer, $proposalId, $note));
    }

    public function test_a6_an_approved_proposal_changes_the_status_of_an_asset_in_an_active_purchase_order(): void
    {
        $asset = $this->poAsset();
        $order = $this->makeActivePo([$asset]);
        $target = $this->statusOf('RUSAK_BERAT');
        $proposalId = (string) Str::uuid7();
        $baseline = count($this->historyOf($asset));

        // Kontrol: PO aktif sungguhan dan jalur manual menolaknya (kalau tidak, pengecualian di bawah tidak membuktikan apa pun).
        $this->assertNotNull(DB::table('assets')->where('id', $asset->id)->value('active_purchase_order_id'));

        try {
            $this->changer()->changeManually($asset->fresh(), $target, $this->officer, 'Uji manual');
            $this->fail('Jalur manual seharusnya menolak aset dalam PO aktif.');
        } catch (AssetStatusException $e) {
            $this->assertSame(AssetStatusException::REASON_IN_ACTIVE_PURCHASE_ORDER, $e->reason);
        }

        $this->assertCount($baseline, $this->historyOf($asset));

        $before = $this->statusIdOf($asset);
        $history = DB::transaction(fn () => $this->changer()->applyVendorProposal($asset, $target, $this->officer, $proposalId, '  Disetujui setelah dicek  '));

        $this->assertNotSame($before, $this->statusIdOf($asset));
        $this->assertSame($target->id, $this->statusIdOf($asset));

        $rows = $this->historyOf($asset);
        $this->assertCount($baseline + 1, $rows, 'Tepat satu baris riwayat baru.');
        $row = end($rows);
        $this->assertSame('vendor_proposal', $row->source_type);
        $this->assertSame(AssetStatusChangeSource::VendorProposal->value, $row->source_type);
        $this->assertSame($proposalId, $row->source_id);
        $this->assertSame($this->officer->id, $row->changed_by);
        $this->assertSame('  Disetujui setelah dicek  ', $row->note, 'Catatan keputusan dipakai apa adanya.');
        $this->assertSame($before, $row->from_status_id);
        $this->assertSame($target->id, $row->to_status_id);
        $this->assertSame($history->id, $row->id);

        // PO dan penandanya tidak tersentuh.
        $this->assertSame($order->id, DB::table('assets')->where('id', $asset->id)->value('active_purchase_order_id'));
        $this->assertSame(PurchaseOrderStatus::Terbit->value, DB::table('purchase_orders')->where('id', $order->id)->value('status'));
        $this->assertPurchaseOrderInvariant();

        // Kontrol G-193: pengecualian tidak bocor; jalur manual dan petunjuknya masih menolak aset yang sama.
        $this->assertSame(AssetStatusException::REASON_IN_ACTIVE_PURCHASE_ORDER, $this->changer()->manualChangeBlockingReason(Asset::query()->findOrFail($asset->id)));
        $this->expectException(AssetStatusException::class);
        $this->changer()->changeManually(Asset::query()->findOrFail($asset->id), $this->statusOf('BAIK'), $this->officer, 'Uji manual lagi');
    }

    public function test_a6_the_status_change_is_visible_on_the_status_history_timeline_source(): void
    {
        $asset = $this->poAsset();
        $this->apply($asset, $this->statusOf('RUSAK_BERAT'));

        $this->assertSame(AssetStatusChangeSource::VendorProposal, $asset->statusHistories()->latest('created_at')->latest('id')->firstOrFail()->source_type);
        $this->assertSame('Usulan vendor disetujui', __('ui.asset_status_history.source.vendor_proposal'));
    }

    public function test_a7_the_exception_is_limited_to_the_active_purchase_order_guard(): void
    {
        $asset = $this->poAsset();
        $this->makeActivePo([$asset]);
        $baik = $this->statusOf('BAIK');
        $inactive = MasterStatus::factory()->create(['is_active' => false]);
        $discarded = MasterStatus::factory()->create();
        $discarded->discard();
        $before = count($this->historyOf($asset));

        foreach ([
            'tujuan milik proses (HILANG)' => [$this->statusOf('HILANG'), AssetStatusException::REASON_OWNED_BY_PROCESS_TARGET],
            'tujuan milik proses (DIHIBAHKAN)' => [$this->statusOf('DIHIBAHKAN'), AssetStatusException::REASON_OWNED_BY_PROCESS_TARGET],
            'tujuan nonaktif' => [$inactive, AssetStatusException::REASON_TARGET_INACTIVE],
            'tujuan dibuang' => [$discarded, AssetStatusException::REASON_TARGET_INACTIVE],
            'tujuan sama dengan status sekarang' => [$baik, AssetStatusException::REASON_SAME_STATUS],
        ] as $label => [$target, $reason]) {
            try {
                $this->apply($asset, $target);
                $this->fail("Seharusnya ditolak: {$label}");
            } catch (AssetStatusException $e) {
                $this->assertSame($reason, $e->reason, $label);
            }

            $this->assertSame($baik->id, $this->statusIdOf($asset), $label);
            $this->assertCount($before, $this->historyOf($asset), $label);
        }

        // Kontrol positif: tujuan sah pada aset yang sama berhasil (penolakan di atas bukan karena sebab lain).
        $this->apply($asset, $this->statusOf('RUSAK_BERAT'));
        $this->assertCount($before + 1, $this->historyOf($asset));
    }

    public function test_a7_an_asset_held_by_a_process_status_is_still_refused(): void
    {
        foreach (['HILANG', 'DALAM_PROSES_PENGHAPUSAN', 'DIHAPUS', 'DIHIBAHKAN', 'NONAKTIF_DIGANTI'] as $code) {
            $held = $this->poAsset($this->tenant, $code);
            $before = count($this->historyOf($held));

            try {
                $this->apply($held, $this->statusOf('BAIK'));
                $this->fail("Aset berstatus {$code} seharusnya tidak dapat diubah lewat usulan vendor.");
            } catch (AssetStatusException $e) {
                $this->assertSame(AssetStatusException::REASON_OWNED_BY_PROCESS_SOURCE, $e->reason, $code);
            }

            $this->assertSame($this->statusOf($code)->id, $this->statusIdOf($held), $code);
            $this->assertCount($before, $this->historyOf($held), $code);
        }
    }

    public function test_a6_applying_without_a_surrounding_transaction_is_a_programming_error(): void
    {
        $asset = $this->poAsset();
        $target = $this->statusOf('RUSAK_BERAT');

        // RefreshDatabase membungkus test dalam satu transaksi; keluar darinya hanya untuk membuktikan penjaga, lalu pulihkan.
        DB::rollBack(0);

        try {
            $this->changer()->applyVendorProposal($asset, $target, $this->officer, (string) Str::uuid7(), 'Uji');
            $this->fail('Seharusnya LogicException di luar transaksi.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('di dalam transaksi', $e->getMessage());
        } finally {
            DB::beginTransaction();
        }
    }

    public function test_the_manual_path_is_unchanged_by_the_new_flag(): void
    {
        // Aset bebas: Ubah Status manual tetap berjalan; milik proses dan PO aktif tetap menolak (rerun luas ada di AssetStatusChangerTest).
        $free = $this->poAsset();
        $this->changer()->changeManually($free, $this->statusOf('RUSAK_BERAT'), $this->officer, 'Uji');
        $this->assertSame($this->statusOf('RUSAK_BERAT')->id, $this->statusIdOf($free));

        $held = $this->poAsset($this->tenant, 'HILANG');
        $this->expectException(AssetStatusException::class);
        $this->changer()->changeManually($held, $this->statusOf('BAIK'), $this->officer, 'Uji');
    }

    public function test_proposable_statuses_are_active_undiscarded_and_not_owned_by_a_process(): void
    {
        $asset = $this->poAsset();
        $inactive = MasterStatus::factory()->create(['is_active' => false]);
        $discarded = MasterStatus::factory()->create();
        $discarded->discard();
        $custom = MasterStatus::factory()->create(['name' => 'ZZ Status Buatan Admin']);
        $locking = MasterStatus::factory()->create(['name' => 'ZZ Status Mengunci', 'mengunci_transaksi' => true]);

        $this->assertFalse(ProposableStatuses::isProposable(null));
        $this->assertFalse(ProposableStatuses::isProposable($this->statusOf('HILANG')));
        $this->assertFalse(ProposableStatuses::isProposable($inactive));
        $this->assertFalse(ProposableStatuses::isProposable(MasterStatus::withTrashed()->findOrFail($discarded->id)));
        $this->assertTrue(ProposableStatuses::isProposable($this->statusOf('BAIK')), 'Status sekarang sendiri tetap "dapat diusulkan" sebagai aturan master; pembandingan dengan aset ada di listFor.');
        $this->assertTrue(ProposableStatuses::isProposable($custom));
        // Status buatan Admin yang mengunci transaksi bukan milik proses (BR-165): tetap dapat diusulkan.
        $this->assertTrue(ProposableStatuses::isProposable($locking));

        $list = ProposableStatuses::listFor($asset);
        $ids = array_column($list, 'id');

        $this->assertNotContains($asset->master_status_id, $ids, 'Status sekarang tidak ditawarkan.');
        $this->assertNotContains($inactive->id, $ids);
        $this->assertNotContains($discarded->id, $ids);

        foreach (MasterStatus::query()->get() as $status) {
            if ($status->isOwnedByProcess()) {
                $this->assertNotContains($status->id, $ids, $status->code ?? $status->name);
            }
        }

        $this->assertContains($this->statusOf('RUSAK_BERAT')->id, $ids);
        $this->assertContains($custom->id, $ids);
        $this->assertSame(['id', 'name'], array_keys($list[0]), 'Vendor hanya menerima id dan nama.');

        $expected = MasterStatus::query()->where('is_active', true)->orderBy('name')->get()
            ->reject(fn (MasterStatus $status): bool => $status->isOwnedByProcess() || $status->id === $asset->master_status_id)
            ->pluck('name')->values()->all();
        $this->assertSame($expected, array_column($list, 'name'), 'Urut nama, sama dengan pilihan Ubah Status.');
    }
}
