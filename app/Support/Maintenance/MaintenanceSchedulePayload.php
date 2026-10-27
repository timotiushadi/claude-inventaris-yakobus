<?php

namespace App\Support\Maintenance;

use App\Models\Asset;
use App\Models\AssetMaintenanceSchedule;
use App\Models\MasterCategory;
use App\Models\User;
use App\Support\Authorization\AbilityResolver;

/**
 * Prop Jadwal Pemeliharaan untuk Detail Aset (checkpoint 6.2a). Daftar putih
 * berupa array literal: TANPA `id`, `tenant_id`, `anchor_*`, dan pelaku. Sejak 6.4a payload jadwal memuat `due_state`,
 * `days_remaining`, `days_overdue` dari {@see MaintenanceDueTiming::evaluate()} (satu-satunya
 * penilai; aset berstatus milik proses = `none`). Tanpa kapabilitas `maintenance.view` semua prop
 * bernilai null.
 *
 * Petunjuk "kategori butuh jadwal" dibaca dari Sub-kategori Jenis Barang aset
 * lewat {@see MasterCategory::effectiveValues()} (BR-174, pewarisan satu
 * tempat); BUKAN dari `assets.master_category_id`, yang menunjuk Kategori Induk.
 */
class MaintenanceSchedulePayload
{
    public function __construct(protected AbilityResolver $abilities, protected MaintenanceDueTiming $dueTiming) {}

    /**
     * @return array{
     *     maintenance_schedule: array{is_active: bool, interval_type: string, interval_value: int|null, interval_basis: string|null, last_maintained_at: string|null, next_due_at: string|null, due_state: string, days_remaining: int|null, days_overdue: int|null}|null,
     *     maintenance_schedule_hint: array{category_needs_schedule: bool}|null,
     *     maintenance_schedule_locked_reason: string|null,
     *     can_manage: bool,
     * }
     */
    public function for(User $user, Asset $asset): array
    {
        $canManage = $user->can('manageMaintenanceSchedule', $asset);

        if (! $this->abilities->has($user, 'maintenance.view')) {
            return [
                'maintenance_schedule' => null,
                'maintenance_schedule_hint' => null,
                'maintenance_schedule_locked_reason' => null,
                'can_manage' => $canManage,
            ];
        }

        $schedule = $asset->maintenanceSchedule;

        return [
            'maintenance_schedule' => $schedule === null ? null : $this->scheduleRow($schedule, $asset),
            'maintenance_schedule_hint' => ['category_needs_schedule' => $this->categoryNeedsSchedule($asset)],
            'maintenance_schedule_locked_reason' => $canManage && $asset->status->isOwnedByProcess()
                ? (string) __('validation.custom.maintenance_schedule.asset_locked')
                : null,
            'can_manage' => $canManage,
        ];
    }

    /**
     * Satu baris jadwal. Keadaan jatuh tempo HANYA dari penilai tunggal; aset berstatus milik proses = `none` (K-3).
     *
     * @return array{is_active: bool, interval_type: string, interval_value: int|null, interval_basis: string|null, last_maintained_at: string|null, next_due_at: string|null, due_state: string, days_remaining: int|null, days_overdue: int|null}
     */
    private function scheduleRow(AssetMaintenanceSchedule $schedule, Asset $asset): array
    {
        $due = $this->dueTiming->evaluate($schedule, $asset->status->isOwnedByProcess());

        return [
            'is_active' => $schedule->is_active,
            'interval_type' => $schedule->interval_type->value,
            'interval_value' => $schedule->interval_value,
            'interval_basis' => $schedule->interval_basis?->value,
            'last_maintained_at' => $schedule->last_maintained_at?->toDateString(),
            'next_due_at' => $schedule->next_due_at?->toDateString(),
            'due_state' => $due->state->value,
            'days_remaining' => $due->daysRemaining,
            'days_overdue' => $due->daysOverdue,
        ];
    }

    private function categoryNeedsSchedule(Asset $asset): bool
    {
        $category = $asset->item->category;
        $category->loadMissing('parent');

        return (bool) $category->effectiveValues()['needs_maintenance_schedule']['value'];
    }
}
