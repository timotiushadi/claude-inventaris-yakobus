<?php

namespace Tests\Unit\Support\Dashboard;

use App\Contracts\Dashboard\DashboardDataProvider;
use App\Models\Role;
use App\Models\User;
use App\Support\Authorization\AbilityResolver;
use App\Support\Dashboard\DashboardComposer;
use App\Support\Dashboard\FixtureDashboardProvider;
use Mockery;
use Tests\TestCase;

/**
 * Checkpoint 2.11 -- DashboardComposer. Test unit murni, tanpa DB: provider
 * dipalsukan lewat {@see FakeDashboardDataProvider} supaya logika penggabungan
 * /pengurutan Level 1 diuji dengan input yang persis dikontrol, terlepas dari
 * angka fixture 2.10 (yang boleh berubah tanpa merusak test ini).
 */
class DashboardComposerTest extends TestCase
{
    public function test_role_delegates_to_ability_resolver_and_returns_the_role_code(): void
    {
        $user = new User;
        $role = new Role;
        $role->code = 'romo';

        $abilityResolver = Mockery::mock(AbilityResolver::class);
        $abilityResolver->shouldReceive('role')->once()->with($user)->andReturn($role);

        $composer = new DashboardComposer($abilityResolver, $this->fakeProvider());

        $this->assertSame('romo', $composer->role($user));
    }

    public function test_role_is_null_when_ability_resolver_has_no_role_for_the_user(): void
    {
        $user = new User;

        $abilityResolver = Mockery::mock(AbilityResolver::class);
        $abilityResolver->shouldReceive('role')->once()->with($user)->andReturn(null);

        $composer = new DashboardComposer($abilityResolver, $this->fakeProvider());

        $this->assertNull($composer->role($user));
    }

    public function test_level1_for_unknown_or_null_role_is_empty(): void
    {
        $composer = $this->composerWith($this->fakeProvider());

        $this->assertSame(['kind' => 'empty'], $composer->level1(null));
        $this->assertSame(['kind' => 'empty'], $composer->level1('peran-tidak-dikenal'));
    }

    public function test_inventaris_level1_merges_five_sources_ranked_by_category_before_due_date(): void
    {
        $provider = $this->fakeProvider([
            'open_audit_findings' => [
                ['id' => 'aud-1', 'label' => 'Temuan', 'due_at' => null],
            ],
            'active_loans' => [
                'items' => [],
                'overdue' => [
                    ['id' => 'ln-1', 'label' => 'Pinjaman lewat tenggat', 'due_at' => '2026-01-01'],
                ],
            ],
        ]);

        $level1 = $this->composerWith($provider)->level1('inventaris');

        // audit_finding (kategori 0) tetap lebih dulu dari loan_overdue
        // (kategori 1) walau due_at-nya null -- priority kategori menang atas
        // due_at, sesuai prinsip struktur DASHBOARD_BLOCK_MAPPING.md.
        $this->assertSame('queue', $level1['kind']);
        $this->assertSame(2, $level1['total']);
        $this->assertSame(['aud-1', 'ln-1'], array_column($level1['items'], 'id'));
    }

    public function test_admin_level1_uses_the_same_merge_as_inventaris(): void
    {
        $provider = $this->fakeProvider([
            'open_audit_findings' => [
                ['id' => 'aud-1', 'label' => 'Temuan', 'due_at' => null],
            ],
        ]);

        $level1 = $this->composerWith($provider)->level1('admin');

        $this->assertSame('queue', $level1['kind']);
        $this->assertSame(['aud-1'], array_column($level1['items'], 'id'));
    }

    public function test_romo_level1_orders_a_single_queue_by_due_date_then_id_and_caps_at_three(): void
    {
        $provider = $this->fakeProvider([
            'pending_signatures' => [
                ['id' => 'c', 'label' => 'c', 'due_at' => '2026-01-05', 'document_type' => 'po_physical'],
                ['id' => 'a', 'label' => 'a', 'due_at' => null, 'document_type' => 'po_physical'],
                ['id' => 'b', 'label' => 'b', 'due_at' => '2026-01-05', 'document_type' => 'po_physical'],
                ['id' => 'd', 'label' => 'd', 'due_at' => '2026-01-01', 'document_type' => 'po_physical'],
            ],
        ]);

        $level1 = $this->composerWith($provider)->level1('romo');

        $this->assertSame('queue', $level1['kind']);
        $this->assertSame(4, $level1['total']);
        // d (01-01) < b, c (01-05, tie-break id) < a (null -> paling akhir).
        $this->assertSame(['d', 'b', 'c'], array_column($level1['items'], 'id'));
    }

    public function test_sarpras_level1_filters_signatures_to_po_physical_only(): void
    {
        $provider = $this->fakeProvider([
            'pending_signatures' => [
                ['id' => 's1', 'label' => 'PO fisik', 'due_at' => null, 'document_type' => 'po_physical'],
                ['id' => 's2', 'label' => 'BA Hibah', 'due_at' => null, 'document_type' => 'inter_tenant_grant'],
            ],
        ]);

        $level1 = $this->composerWith($provider)->level1('sarpras');

        $this->assertSame('queue', $level1['kind']);
        $this->assertSame(1, $level1['total']);
        $this->assertSame(['s1'], array_column($level1['items'], 'id'));
    }

    public function test_sarpras_level1_flattens_maintenance_and_child_item_queues(): void
    {
        $provider = $this->fakeProvider([
            'maintenance_queue' => [
                'due_this_month' => [['id' => 'mnt-1', 'label' => 'x', 'due_at' => '2026-09-30']],
                'recommended_routine_po' => [['id' => 'mnt-2', 'label' => 'y', 'due_at' => null]],
                'overdue' => [['id' => 'mnt-3', 'label' => 'z', 'due_at' => '2026-09-10']],
            ],
            'child_item_due_dates' => [
                'approaching' => [['id' => 'itm-1', 'label' => 'a', 'due_at' => '2026-10-05']],
                'overdue' => [],
            ],
        ]);

        $level1 = $this->composerWith($provider)->level1('sarpras');

        $this->assertSame('queue', $level1['kind']);
        // maintenance (kategori 2) semuanya lebih dulu dari child_item
        // (kategori 3), maintenance sendiri diurut due_at: mnt-3 (09-10),
        // mnt-1 (09-30), mnt-2 (null).
        $this->assertSame(['mnt-3', 'mnt-1', 'mnt-2'], array_column($level1['items'], 'id'));
        $this->assertSame(4, $level1['total']);
    }

    public function test_bendahara_level1_is_a_value_block_not_a_queue(): void
    {
        $provider = $this->fakeProvider([
            'asset_value_summary' => ['acquisition_value' => 100, 'book_value' => 80],
        ]);

        $level1 = $this->composerWith($provider)->level1('bendahara');

        $this->assertSame([
            'kind' => 'value',
            'data' => ['acquisition_value' => 100, 'book_value' => 80],
        ], $level1);
    }

    public function test_sekretariat_level1_is_a_notifications_block(): void
    {
        $notifications = [['id' => 'ntf-1', 'message' => 'Halo', 'created_at' => '2026-09-22T09:00:00+07:00']];
        $provider = $this->fakeProvider(['recent_notifications' => $notifications]);

        $level1 = $this->composerWith($provider)->level1('sekretariat');

        $this->assertSame(['kind' => 'notifications', 'items' => $notifications], $level1);
    }

    public function test_auditor_level1_is_a_single_row_block_from_suspended_audit_session(): void
    {
        $session = [['id' => 'ses-1', 'label' => 'Sesi tertunda', 'due_at' => null]];
        $provider = $this->fakeProvider(['suspended_audit_session' => $session]);

        $level1 = $this->composerWith($provider)->level1('auditor');

        $this->assertSame(['kind' => 'single_row', 'items' => $session], $level1);
    }

    public function test_level2_and_level3_blocks_are_declarative_per_role(): void
    {
        $composer = $this->composerWith($this->fakeProvider());

        $this->assertSame(
            ['procurement_status', 'stock_opname_progress', 'child_item_due_dates', 'active_loans'],
            $composer->level2Blocks('inventaris'),
        );
        $this->assertSame(['depreciation', 'maintenance_expense'], $composer->level2Blocks('bendahara'));
        $this->assertSame(['report_shortcuts'], $composer->level3Blocks('bendahara'));
        $this->assertSame([], $composer->level3Blocks('auditor'));
        $this->assertSame([], $composer->level2Blocks('peran-tidak-dikenal'));
        $this->assertSame([], $composer->level3Blocks('peran-tidak-dikenal'));
    }

    private function composerWith(DashboardDataProvider $provider): DashboardComposer
    {
        return new DashboardComposer(Mockery::mock(AbilityResolver::class), $provider);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function fakeProvider(array $overrides = []): DashboardDataProvider
    {
        return new FakeDashboardDataProvider($overrides);
    }
}

/**
 * Provider palsu untuk test unit -- setiap method mengembalikan default netral
 * (kosong/nol) kecuali di-override lewat konstruktor. Kunci array mengikuti
 * nama method dalam snake_case, pola sama {@see FixtureDashboardProvider::data()}.
 */
class FakeDashboardDataProvider implements DashboardDataProvider
{
    /**
     * @var array<string, mixed>
     */
    private array $data;

    /**
     * @param  array<string, mixed>  $overrides
     */
    public function __construct(array $overrides = [])
    {
        $this->data = array_merge([
            'asset_value_summary' => ['acquisition_value' => 0, 'book_value' => 0],
            'annual_book_depreciation' => ['year' => 2026, 'amount' => 0],
            'undepreciated_asset_count' => 0,
            'asset_counts' => ['sets' => 0, 'units' => 0],
            'maintenance_queue' => ['due_this_month' => [], 'recommended_routine_po' => [], 'overdue' => []],
            'child_item_due_dates' => ['approaching' => [], 'overdue' => []],
            'procurement_queue' => ['active_by_status' => [], 'pending_vendor_proposals' => [], 'unhandled_follow_ups' => []],
            'stock_opname_progress' => ['rooms_audited' => 0, 'rooms_total' => 0, 'rooms_not_started' => []],
            'open_audit_findings' => [],
            'suspended_audit_session' => [],
            'active_loans' => ['items' => [], 'overdue' => []],
            'asset_statistics' => ['by_category' => [], 'by_item_type' => [], 'by_room' => [], 'by_status' => [], 'zero_book_value_count' => 0, 'new_this_month' => 0],
            'pending_tenant_transfers' => [],
            'pending_signatures' => [],
            'recent_notifications' => [],
            'pending_asset_drafts' => [],
            'maintenance_expense_summary' => ['period' => '2026-09', 'total' => 0],
            'tax_depreciation_track' => ['year' => 2026, 'amount' => 0],
            'report_shortcuts' => [],
            'room_characteristics_needing_attention' => [],
        ], $overrides);
    }

    public function assetValueSummary(): array
    {
        return $this->data['asset_value_summary'];
    }

    public function annualBookDepreciation(): array
    {
        return $this->data['annual_book_depreciation'];
    }

    public function undepreciatedAssetCount(): int
    {
        return $this->data['undepreciated_asset_count'];
    }

    public function assetCounts(): array
    {
        return $this->data['asset_counts'];
    }

    public function maintenanceQueue(): array
    {
        return $this->data['maintenance_queue'];
    }

    public function childItemDueDates(): array
    {
        return $this->data['child_item_due_dates'];
    }

    public function procurementQueue(): array
    {
        return $this->data['procurement_queue'];
    }

    public function stockOpnameProgress(): array
    {
        return $this->data['stock_opname_progress'];
    }

    public function openAuditFindings(): array
    {
        return $this->data['open_audit_findings'];
    }

    public function suspendedAuditSession(): array
    {
        return $this->data['suspended_audit_session'];
    }

    public function activeLoans(): array
    {
        return $this->data['active_loans'];
    }

    public function assetStatistics(): array
    {
        return $this->data['asset_statistics'];
    }

    public function pendingTenantTransfers(): array
    {
        return $this->data['pending_tenant_transfers'];
    }

    public function pendingSignatures(): array
    {
        return $this->data['pending_signatures'];
    }

    public function recentNotifications(): array
    {
        return $this->data['recent_notifications'];
    }

    public function pendingAssetDrafts(): array
    {
        return $this->data['pending_asset_drafts'];
    }

    public function maintenanceExpenseSummary(): array
    {
        return $this->data['maintenance_expense_summary'];
    }

    public function taxDepreciationTrack(): array
    {
        return $this->data['tax_depreciation_track'];
    }

    public function reportShortcuts(): array
    {
        return $this->data['report_shortcuts'];
    }

    public function roomCharacteristicsNeedingAttention(): array
    {
        return $this->data['room_characteristics_needing_attention'];
    }
}
