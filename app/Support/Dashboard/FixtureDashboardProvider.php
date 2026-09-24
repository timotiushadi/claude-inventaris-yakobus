<?php

namespace App\Support\Dashboard;

use App\Contracts\Dashboard\DashboardDataProvider;
use App\Support\Tenancy\TenantContext;
use RuntimeException;

/**
 * Implementasi fixture {@see DashboardDataProvider} -- ADR-0004, checkpoint
 * 2.10. Aktif selama `DASHBOARD_DATA_SOURCE=fixture` (lihat
 * `App\Providers\AppServiceProvider`).
 *
 * Data statis, hidup di `database/fixtures/dashboard/{KODE_TENANT}.php`,
 * **beda angka per tenant** secara sengaja -- ADR-0004 mensyaratkan fixture
 * terindeks per tenant supaya test isolasi tenant sudah bermakna sejak Phase
 * 2, bukan menunggu Group C. Berkas dimuat sekali per kode tenant dan
 * disimpan di `$data`, dikunci per kode -- bukan satu cache tunggal --
 * supaya provider tetap benar kalau TenantContext berganti dalam siklus
 * hidup instance yang sama (tes berpindah tenant, atau worker panjang yang
 * memproses tenant berbeda-beda; lihat alasan `scoped()` bukan `singleton()`
 * di AppServiceProvider, ADR-0004).
 */
class FixtureDashboardProvider implements DashboardDataProvider
{
    /**
     * @var array<string, array<string, mixed>>
     */
    private array $data = [];

    public function __construct(
        protected TenantContext $tenantContext,
    ) {}

    public function assetValueSummary(): array
    {
        return $this->data()['asset_value_summary'];
    }

    public function annualBookDepreciation(): array
    {
        return $this->data()['annual_book_depreciation'];
    }

    public function undepreciatedAssetCount(): int
    {
        return $this->data()['undepreciated_asset_count'];
    }

    public function assetCounts(): array
    {
        return $this->data()['asset_counts'];
    }

    public function maintenanceQueue(): array
    {
        return $this->data()['maintenance_queue'];
    }

    public function childItemDueDates(): array
    {
        return $this->data()['child_item_due_dates'];
    }

    public function procurementQueue(): array
    {
        return $this->data()['procurement_queue'];
    }

    public function stockOpnameProgress(): array
    {
        return $this->data()['stock_opname_progress'];
    }

    public function openAuditFindings(): array
    {
        return $this->data()['open_audit_findings'];
    }

    public function suspendedAuditSession(): array
    {
        return $this->data()['suspended_audit_session'];
    }

    public function activeLoans(): array
    {
        return $this->data()['active_loans'];
    }

    public function assetStatistics(): array
    {
        return $this->data()['asset_statistics'];
    }

    public function pendingTenantTransfers(): array
    {
        return $this->data()['pending_tenant_transfers'];
    }

    public function pendingSignatures(): array
    {
        return $this->data()['pending_signatures'];
    }

    public function recentNotifications(): array
    {
        return $this->data()['recent_notifications'];
    }

    public function pendingAssetDrafts(): array
    {
        return $this->data()['pending_asset_drafts'];
    }

    public function maintenanceExpenseSummary(): array
    {
        return $this->data()['maintenance_expense_summary'];
    }

    public function taxDepreciationTrack(): array
    {
        return $this->data()['tax_depreciation_track'];
    }

    public function reportShortcuts(): array
    {
        return $this->data()['report_shortcuts'];
    }

    public function roomCharacteristicsNeedingAttention(): array
    {
        return $this->data()['room_characteristics_needing_attention'];
    }

    /**
     * @return array<string, mixed>
     */
    private function data(): array
    {
        $code = $this->tenantContext->tenant()->code;

        if (array_key_exists($code, $this->data)) {
            return $this->data[$code];
        }

        $path = database_path("fixtures/dashboard/{$code}.php");

        if (! is_file($path)) {
            throw new RuntimeException(
                "Fixture dashboard untuk tenant [{$code}] tidak ditemukan di "
                ."[{$path}]. Setiap tenant wajib punya berkas fixture sendiri "
                .'(ADR-0004) -- tidak ada fallback ke tenant lain.'
            );
        }

        return $this->data[$code] = require $path;
    }
}
