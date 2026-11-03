<?php

namespace Tests\Feature\PurchaseOrders;

use App\Exceptions\AssetLoanException;
use App\Exceptions\AssetStatusException;
use App\Exceptions\AssetTransferException;
use App\Exceptions\MaintenanceRecordException;
use App\Models\Asset;
use App\Models\Location;
use App\Models\TransferReason;
use App\Support\Assets\AssetMover;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsPurchaseOrders;
use Tests\Concerns\LoadsDeferredInertiaProps;
use Tests\TestCase;

/**
 * Checkpoint 6.5a, S15 -- petunjuk tanpa kunci mengikuti PO aktif dan memakai SATU sumber aturan: Detail Aset
 * (`move_blocked_reason`, `lend_blocked_reason`, `change_status_blocked_reason`, `changeable_statuses = []`,
 * `maintenance_record_locked_reason`), kartu scan, dan petunjuk koreksi SCR-F01 (`correction.blocked_reason`, dengan
 * jumlah query yang tidak tumbuh per baris). Aset bebas sebagai kontrol positif: semua petunjuk kosong.
 */
class PurchaseOrderHintsTest extends TestCase
{
    use BuildsPurchaseOrders, LoadsDeferredInertiaProps, RefreshDatabase;

    private Location $r1;

    private Location $r2;

    private TransferReason $reason;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPurchaseOrders();
        $main = Location::factory()->create(['tenant_id' => $this->tenant->id]);
        $this->r1 = Location::factory()->room($main)->create();
        $this->r2 = Location::factory()->room($main)->create();
        $this->reason = TransferReason::factory()->create(['tenant_id' => $this->tenant->id]);
    }

    protected function tearDown(): void
    {
        $this->tearDownPurchaseOrders();

        parent::tearDown();
    }

    private function asAdmin(): static
    {
        return $this->actingAs($this->poUser())->withSession([TenantContext::SESSION_KEY => $this->tenant->id]);
    }

    private function freeAsset(string $statusCode = 'BAIK'): Asset
    {
        return $this->poAsset(statusCode: $statusCode, overrides: ['location_id' => $this->r1->id]);
    }

    public function test_s15_the_asset_detail_explains_why_every_action_is_blocked_for_a_claimed_asset(): void
    {
        $claimed = $this->freeAsset();
        $this->makeActivePo([$claimed]);

        $this->asAdmin()->get(route('assets.show', $claimed->id))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('move_blocked_reason', AssetTransferException::messageFor(AssetTransferException::REASON_IN_ACTIVE_PURCHASE_ORDER))
            ->where('lend_blocked_reason', AssetLoanException::messageFor(AssetLoanException::REASON_IN_ACTIVE_PURCHASE_ORDER))
            ->where('change_status_blocked_reason', AssetStatusException::messageFor(AssetStatusException::REASON_IN_ACTIVE_PURCHASE_ORDER))
            ->where('changeable_statuses', [])
            ->where('maintenance_record_locked_reason', MaintenanceRecordException::messageFor(MaintenanceRecordException::REASON_IN_ACTIVE_PURCHASE_ORDER))
            ->etc());
    }

    public function test_s15_a_free_asset_has_no_blocking_hint_and_offers_statuses(): void
    {
        $free = $this->freeAsset();

        $this->asAdmin()->get(route('assets.show', $free->id))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('move_blocked_reason', null)
            ->where('lend_blocked_reason', null)
            ->where('change_status_blocked_reason', null)
            ->where('maintenance_record_locked_reason', null)
            ->where('changeable_statuses', fn ($statuses): bool => count($statuses) > 0)
            ->etc());
    }

    public function test_s15_the_scan_card_carries_the_same_hints(): void
    {
        $claimed = $this->freeAsset();
        $free = $this->freeAsset();
        $this->makeActivePo([$claimed]);

        $this->asAdmin()->get(route('scan.assets.show', $claimed->id))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('result.move_blocked_reason', AssetTransferException::messageFor(AssetTransferException::REASON_IN_ACTIVE_PURCHASE_ORDER))
            ->where('result.lend_blocked_reason', AssetLoanException::messageFor(AssetLoanException::REASON_IN_ACTIVE_PURCHASE_ORDER))
            ->where('result.change_status_blocked_reason', AssetStatusException::messageFor(AssetStatusException::REASON_IN_ACTIVE_PURCHASE_ORDER))
            ->where('result.changeable_statuses', [])
            ->etc());

        $this->asAdmin()->get(route('scan.assets.show', $free->id))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('result.move_blocked_reason', null)
            ->where('result.change_status_blocked_reason', null)
            ->etc());
    }

    public function test_s15_a_process_owned_status_still_wins_with_its_own_text_over_the_purchase_order_text(): void
    {
        $owned = $this->freeAsset('DIHAPUS');
        $this->asAdmin()->get(route('assets.show', $owned->id))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('change_status_blocked_reason', __('validation.custom.status_id.owned_by_process_source'))
            ->where('changeable_statuses', [])
            ->etc());
    }

    public function test_s15_the_movement_history_correction_hint_follows_the_marker_without_extra_queries_per_row(): void
    {
        $user = $this->poUser();
        $session = [TenantContext::SESSION_KEY => $this->tenant->id];
        $assets = [];

        foreach (range(1, 5) as $ignored) {
            $asset = $this->freeAsset();
            app(AssetMover::class)->move($asset, $this->r2->id, $this->reason->id, $this->r1->id, $user);
            $assets[] = $asset;
        }

        // Sebelum ada klaim: petunjuk koreksi kosong (kontrol positif).
        $before = $this->loadScreen(route('movements.index'), $user, $session, ['movements']);
        foreach ($before['props']['movements']['data'] as $row) {
            $this->assertNull($row['correction']['blocked_reason']);
        }

        $this->makeActivePo([$assets[0]]);
        $one = count($this->deferredQueries(route('movements.index'), ['movements'], $user, $session, 'movements.data', 5));

        foreach (array_slice($assets, 1) as $asset) {
            $this->makeActivePo([$asset]);
        }
        $many = count($this->deferredQueries(route('movements.index'), ['movements'], $user, $session, 'movements.data', 5));

        $screen = $this->loadScreen(route('movements.index'), $user, $session, ['movements']);
        $hints = collect($screen['props']['movements']['data'])->pluck('correction.blocked_reason')->unique()->values()->all();
        $this->assertSame([AssetTransferException::messageFor(AssetTransferException::REASON_IN_ACTIVE_PURCHASE_ORDER)], $hints);
        $this->assertSame($one, $many, 'Jumlah query SCR-F01 tidak boleh tumbuh per baris.');
        $this->assertPurchaseOrderInvariant();
    }
}
