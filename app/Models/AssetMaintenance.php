<?php

namespace App\Models;

use App\Exceptions\MaintenanceRecordException;
use App\Models\Concerns\AppendOnly;
use App\Models\Concerns\BelongsToTenant;
use App\Support\Maintenance\MaintenanceRecorder;
use Carbon\CarbonImmutable;
use Database\Factories\AssetMaintenanceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Catatan Pemeliharaan Internal aset, hanya-tambah (FR-12 Jalur A, BR-06, BR-20, BR-49, BR-54,
 * S-04), checkpoint 6.3a. Satu baris per pemeliharaan yang dikerjakan; tanpa koreksi atau
 * pembatalan (keputusan 6.3a A14) dan tanpa persetujuan berjenjang (BR-23).
 *
 * Penulis satu-satunya adalah {@see MaintenanceRecorder}. Catatan TIDAK pernah mengubah status
 * aset, nilai buku, maupun foto utama aset (BR-54, BR-19, BR-49): status ortogonal terhadap
 * pemeliharaan (MRD §7). Yang dilindungi: trait {@see AppendOnly} (ubah/hapus ditolak di event
 * model, builder khusus menolak update/hapus massal termasuk lewat relasi) dan ketiadaan rute
 * ubah atau hapus. `saveQuietly`, `DB::table()`, dan `truncate` tetap lolos dan ditutup lewat
 * review. `maintenance_date` kolom baru (K5, menyimpang dari DD-35). `tenant_id` diisi
 * {@see MaintenanceRecorder} dari aset terkunci; hook `creating` di model ini hanya menjaga jalur
 * lain (mis. pabrik atau kode yang menyisipkan langsung): tenant dari konteks dicocokkan dengan
 * tenant aset, tidak pernah mengadopsinya (ADR-0001).
 * Kapitalisasi biaya ke nilai aset (BR-150, DD-35) TIDAK dikerjakan di sini (G-197, Fase 9).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $asset_id
 * @property string $master_work_type_id
 * @property CarbonImmutable $maintenance_date
 * @property string|null $cost string desimal (18,2); jangan dikonversi ke float
 * @property string|null $condition_note
 * @property string|null $photo_before_path berkas di disk `inventory.maintenance_photo_disk`
 * @property string|null $photo_after_path
 * @property string $created_by
 * @property Carbon $created_at
 * @property-read Asset $asset
 * @property-read WorkType $workType
 * @property-read User $creator
 */
#[Fillable(['asset_id', 'master_work_type_id', 'maintenance_date', 'cost', 'condition_note', 'photo_before_path', 'photo_after_path', 'created_by'])]
class AssetMaintenance extends Model
{
    /** @use HasFactory<AssetMaintenanceFactory> */
    use AppendOnly, BelongsToTenant, HasFactory, HasUuids;

    /**
     * Tabel ini hanya-tambah: hanya created_at yang diisi.
     */
    public const UPDATED_AT = null;

    protected $table = 'asset_maintenances';

    protected static function booted(): void
    {
        // Berjalan sesudah BelongsToTenant mengisi `tenant_id` dari konteks. Tenant aset hanya
        // MEMBANDINGKAN, tidak pernah diadopsi (pola AssetMaintenanceSchedule, ADR-0001).
        static::creating(function (AssetMaintenance $maintenance): void {
            $assetTenantId = Asset::query()->withoutGlobalScopes()
                ->whereKey($maintenance->getAttribute('asset_id'))->value('tenant_id');

            if ($assetTenantId !== null && $maintenance->getAttribute('tenant_id') !== $assetTenantId) {
                throw MaintenanceRecordException::tenantMismatch();
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'maintenance_date' => 'immutable_date',
            'cost' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Asset, $this>
     */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    /**
     * Jenis Pekerjaan tetap terbaca walau kelak dibuang (relasi `withTrashed`).
     *
     * @return BelongsTo<WorkType, $this>
     */
    public function workType(): BelongsTo
    {
        return $this->belongsTo(WorkType::class, 'master_work_type_id')->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
