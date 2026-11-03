<?php

namespace App\Support\Maintenance;

use App\Contracts\Assets\AssetTransactionConditions;
use App\Exceptions\MaintenanceRecordException;
use App\Models\Asset;
use App\Models\AssetMaintenance;
use App\Models\MasterStatus;
use App\Models\User;
use App\Models\WorkType;
use App\Support\Assets\ChildItems\ChildItemRules;
use App\Support\Assets\FiscalCalendar;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Satu-satunya pembuat baris `asset_maintenances` (FR-12 Jalur A, BR-06, BR-49, BR-54, BR-19),
 * checkpoint 6.3a. Mencatat pemeliharaan internal yang SUDAH dikerjakan (tanpa persetujuan
 * berjenjang, BR-23; tanpa koreksi, A14), dan bila dicentang memajukan jadwal lewat
 * {@see MaintenanceScheduleEditor::applyMaintenance()}.
 *
 * Yang TIDAK pernah ditulis: tabel `assets` sama sekali (status, nilai buku, `updated_at`, foto utama
 * tidak berubah; status ortogonal terhadap pemeliharaan, MRD §7). Kapitalisasi biaya ke nilai aset
 * (BR-150) tidak dikerjakan (G-197, Fase 9). Aset sedang dipinjam TIDAK ditolak (A2). Aset dalam PO aktif DITOLAK
 * sejak 6.5a (K-2, keputusan pemilik 27 Okt 2026, `in_active_purchase_order`, 422): dibaca dari baris aset yang
 * sudah terkunci lewat {@see self::blockingReason()}.
 *
 * Urutan: (1) masukan murni diperiksa dan foto disimpan DI LUAR transaksi (dibuang bila apa pun
 * gagal); (2) satu transaksi tanpa retry dengan urutan kunci baku: aset (`lockForUpdate`, WAJIB
 * pernyataan pertama: snapshot InnoDB terbentuk pada bacaan tanpa kunci pertama, G-235/M66b),
 * status dari baris terkunci itu (tanpa kunci bersama; milik proses ditolak `asset_locked`), Jenis
 * Pekerjaan (kunci bersama; aktif, belum dibuang, di tenant aset), jadwal (bila dicentang), lalu
 * INSERT. Jangan menambah bacaan tanpa kunci sebelum kunci aset, dan jangan memanggil `record()` di
 * dalam transaksi luar yang sudah membaca.
 */
class MaintenanceRecorder
{
    public function __construct(
        protected MaintenanceScheduleEditor $scheduleEditor,
        protected MaintenancePhotoFiles $photos,
        protected AssetTransactionConditions $conditions,
    ) {}

    /**
     * SATU sumber aturan "pemeliharaan tidak dapat dicatat" (checkpoint 6.5a, K-2): aset berstatus milik proses
     * ({@see MasterStatus::isOwnedByProcess()}, `asset_locked`) ATAU aset dalam PO aktif (`in_active_purchase_order`,
     * penanda pada baris aset, {@see AssetTransactionConditions}). Dipakai `record()` pada baris TERKUNCI dan
     * `MaintenanceRecordPayload` (`locked_reason`) tanpa kunci sebagai petunjuk. Edit data aset, Jadwal, dan Item
     * Anak TIDAK ikut dilarang (G-217, G-193).
     *
     * @param  MasterStatus|null  $status  status yang sudah dibaca pemanggil dari baris terkunci; null = relasi `status`
     * @return string|null `MaintenanceRecordException::REASON_ASSET_LOCKED` | `REASON_IN_ACTIVE_PURCHASE_ORDER`
     */
    public function blockingReason(Asset $asset, ?MasterStatus $status = null): ?string
    {
        $status ??= $asset->status;

        if ($status->isOwnedByProcess()) {
            return MaintenanceRecordException::REASON_ASSET_LOCKED;
        }

        if ($this->conditions->isInActivePurchaseOrder($asset)) {
            return MaintenanceRecordException::REASON_IN_ACTIVE_PURCHASE_ORDER;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $data  `validated()` StoreMaintenanceRecordRequest
     *
     * @throws MaintenanceRecordException
     */
    public function record(Asset $asset, array $data, ?UploadedFile $photoBefore, ?UploadedFile $photoAfter, User $by): AssetMaintenance
    {
        $assetId = (string) $asset->getKey();
        $date = (string) $data['maintenance_date'];
        $this->assertDate($assetId, $date);
        $cost = $this->normalizedCost($assetId, $data['cost'] ?? null);
        $note = isset($data['condition_note']) ? trim((string) $data['condition_note']) : null;
        $note = $note === '' ? null : $note;
        $updateSchedule = (bool) ($data['update_schedule'] ?? false);

        $stored = [];

        try {
            if ($photoBefore !== null) {
                $stored['before'] = $this->photos->store($photoBefore, $asset->tenant_id, $assetId, 'before');
            }

            if ($photoAfter !== null) {
                $stored['after'] = $this->photos->store($photoAfter, $asset->tenant_id, $assetId, 'after');
            }

            return DB::transaction(function () use ($assetId, $date, $cost, $note, $data, $updateSchedule, $stored, $by): AssetMaintenance {
                /** @var Asset $locked */
                $locked = Asset::query()->lockForUpdate()->findOrFail($assetId);
                $status = MasterStatus::withTrashed()->findOrFail($locked->master_status_id);

                // Larangan SESUDAH kunci aset (baris terkunci dan statusnya dibaca dari sana): milik proses atau
                // dalam PO aktif (K-2). SATU sumber aturan: blockingReason().
                $blocking = $this->blockingReason($locked, $status);

                if ($blocking === MaintenanceRecordException::REASON_ASSET_LOCKED) {
                    throw MaintenanceRecordException::assetLocked($assetId, $status->name);
                }

                if ($blocking === MaintenanceRecordException::REASON_IN_ACTIVE_PURCHASE_ORDER) {
                    throw MaintenanceRecordException::inActivePurchaseOrder($assetId);
                }

                $workTypeId = (string) $data['master_work_type_id'];
                $workType = WorkType::query()
                    ->where('tenant_id', $locked->tenant_id)
                    ->whereKey($workTypeId)
                    ->where('is_active', true)
                    ->sharedLock()
                    ->first();

                if ($workType === null) {
                    throw MaintenanceRecordException::workTypeUnavailable($assetId, $workTypeId);
                }

                if ($updateSchedule) {
                    $this->scheduleEditor->applyMaintenance($locked, $date, $data['expected_next_due_at'] ?? null, $by);
                }

                $record = new AssetMaintenance([
                    'asset_id' => $locked->id,
                    'master_work_type_id' => $workType->id,
                    'maintenance_date' => $date,
                    'cost' => $cost,
                    'condition_note' => $note,
                    'photo_before_path' => $stored['before'] ?? null,
                    'photo_after_path' => $stored['after'] ?? null,
                    'created_by' => $by->id,
                ]);
                // Tenant catatan selalu tenant asetnya (ADR-0001), bukan tebakan konteks.
                $record->tenant_id = $locked->tenant_id;
                $record->save();

                return $record;
            }, 1);
        } catch (Throwable $e) {
            foreach ($stored as $path) {
                $this->photos->delete($path);
            }

            throw $e;
        }
    }

    /**
     * Tanggal dari isian, diperiksa sebelum kunci apa pun diambil (string `Y-m-d`, bukan cast date).
     *
     * @throws MaintenanceRecordException
     */
    protected function assertDate(string $assetId, string $date): void
    {
        if (FiscalCalendar::parseStrictDate($date) === null || ! FiscalCalendar::isWithinSupportedRange($date)) {
            throw MaintenanceRecordException::dateOutOfRange($assetId);
        }

        if ($date > FiscalCalendar::today()->toDateString()) {
            throw MaintenanceRecordException::dateInFuture($assetId);
        }
    }

    /**
     * Biaya opsional: kosong menjadi null; selain itu angka tak negatif dengan paling banyak 16 digit
     * bulat dan 2 desimal (sama dengan biaya Item Anak), tersimpan sebagai string desimal.
     *
     * @throws MaintenanceRecordException
     */
    protected function normalizedCost(string $assetId, mixed $cost): ?string
    {
        if ($cost === null || $cost === '') {
            return null;
        }

        if (! is_string($cost) && ! is_int($cost)) {
            throw MaintenanceRecordException::costInvalid($assetId);
        }

        $cost = (string) $cost;

        if (preg_match(ChildItemRules::COST_PATTERN, $cost) !== 1) {
            throw MaintenanceRecordException::costInvalid($assetId);
        }

        return $cost;
    }
}
