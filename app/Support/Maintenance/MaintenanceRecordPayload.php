<?php

namespace App\Support\Maintenance;

use App\Exceptions\MaintenanceRecordException;
use App\Http\Controllers\Assets\AssetMaintenanceController;
use App\Models\Asset;
use App\Models\AssetMaintenance;
use App\Models\User;
use App\Models\WorkType;
use App\Support\Authorization\AbilityResolver;

/**
 * Prop Riwayat Pemeliharaan dan dialog Catat Pemeliharaan untuk Detail Aset (checkpoint 6.3a). Daftar
 * putih berupa array literal: TANPA `tenant_id`, `asset_id`, `master_work_type_id`, jalur berkas, dan
 * id pencatat. Riwayat terlihat bagi pemegang `asset.view` (K9, KEPUTUSAN PEMILIK). Sejak 6.3b SEMUA
 * pemegang `asset.view` juga menerima BIAYA dan NAMA PENCATAT (keputusan pemilik 26 Okt 2026, jawaban a = B,
 * bunyi G-211; kompromi K9 6.3a -- biaya dan pencatat hanya `maintenance.view` -- DIBATALKAN; C23 tetap OPEN
 * sebagai default G-211). Foto hanya berupa tautan ke controller
 * ({@see AssetMaintenanceController::photo()}), tidak pernah URL berkas.
 * Tanpa N+1: relasi dimuat sekali untuk seluruh daftar.
 */
class MaintenanceRecordPayload
{
    /** Batas catatan yang dikirim ke Detail Aset. */
    public const LIMIT = 50;

    public function __construct(protected AbilityResolver $abilities, protected MaintenanceRecorder $recorder) {}

    /**
     * @return array{
     *     maintenance_records: array<int, array{id: string, maintenance_date: string, work_type_name: string, cost: string|null, condition_note: string|null, photo_before_url: string|null, photo_after_url: string|null, created_by_name: string|null, created_at: string}>|null,
     *     can_record: bool,
     *     locked_reason: string|null,
     *     options: array<int, array{id: string, name: string}>|null,
     *     schedule: array{next_due_at: string|null, is_active: bool}|null,
     * }
     */
    public function for(User $user, Asset $asset): array
    {
        $canRecord = $user->can('recordMaintenance', $asset);

        return [
            'maintenance_records' => $this->abilities->has($user, 'asset.view') ? $this->records($asset) : null,
            'can_record' => $canRecord,
            // SATU sumber aturan: MaintenanceRecorder::blockingReason() (milik proses + PO aktif, 6.5a).
            'locked_reason' => $canRecord && ($blocking = $this->recorder->blockingReason($asset)) !== null
                ? MaintenanceRecordException::messageFor($blocking)
                : null,
            'options' => $canRecord ? $this->options() : null,
            'schedule' => $canRecord ? $this->schedule($asset) : null,
        ];
    }

    /**
     * @return array<int, array{id: string, maintenance_date: string, work_type_name: string, cost: string|null, condition_note: string|null, photo_before_url: string|null, photo_after_url: string|null, created_by_name: string|null, created_at: string}>
     */
    protected function records(Asset $asset): array
    {
        return $asset->maintenances()->with(['workType:id,name', 'creator:id,name'])->limit(self::LIMIT)->get()
            ->map(fn (AssetMaintenance $record): array => [
                'id' => $record->id,
                'maintenance_date' => $record->maintenance_date->toDateString(),
                'work_type_name' => $record->workType->name,
                'cost' => $record->cost,
                'condition_note' => $record->condition_note,
                'photo_before_url' => $this->photoUrl($asset, $record, 'before', $record->photo_before_path),
                'photo_after_url' => $this->photoUrl($asset, $record, 'after', $record->photo_after_path),
                'created_by_name' => $record->creator->name,
                'created_at' => $record->created_at->toIso8601String(),
            ])->values()->all();
    }

    private function photoUrl(Asset $asset, AssetMaintenance $record, string $kind, ?string $path): ?string
    {
        return $path === null || $path === '' ? null : route('assets.maintenances.photo', [$asset, $record, $kind], absolute: false);
    }

    /**
     * Jenis Pekerjaan aktif di tenant aktif (TenantScope), urut nama.
     *
     * @return array<int, array{id: string, name: string}>
     */
    protected function options(): array
    {
        return WorkType::query()->active()->orderBy('name')->orderBy('id')->get(['id', 'name'])
            ->map(fn (WorkType $workType): array => ['id' => $workType->id, 'name' => $workType->name])
            ->values()->all();
    }

    /**
     * Jadwal AKTIF aset ini untuk kotak "Perbarui jadwal" (dialog membekukan `next_due_at` sebagai
     * `expected_next_due_at`); null bila tidak ada jadwal aktif.
     *
     * @return array{next_due_at: string|null, is_active: bool}|null
     */
    protected function schedule(Asset $asset): ?array
    {
        $schedule = $asset->maintenanceSchedule;

        if ($schedule === null || ! $schedule->is_active) {
            return null;
        }

        return ['next_due_at' => $schedule->next_due_at?->toDateString(), 'is_active' => true];
    }
}
