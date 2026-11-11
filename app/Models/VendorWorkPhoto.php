<?php

namespace App\Models;

use App\Enums\VendorWorkPhotoKind;
use App\Exceptions\VendorWorkException;
use App\Models\Concerns\AppendOnly;
use App\Models\Concerns\BelongsToTenant;
use App\Support\VendorWork\VendorWorkRecorder;
use Carbon\CarbonImmutable;
use Database\Factories\VendorWorkPhotoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Foto pekerjaan vendor, hanya-tambah (ADR-0013 butir 14-19, Q-6.8-2, BR-20, S-04), checkpoint 6.8a: maksimal 10 foto sebelum
 * dan 10 sesudah per baris kerja; tanpa hapus atau ganti. Penulis satu-satunya {@see VendorWorkRecorder}. Dilindungi trait
 * {@see AppendOnly} (ubah/hapus ditolak, builder khusus menolak massal). `path` berkas di disk privat
 * `inventory.vendor_photo_disk`, disajikan lewat controller portal (tidak pernah URL publik). `tenant_id` diisi dari konteks lalu
 * DICOCOKKAN dengan tenant baris kerja dan sesi (tidak pernah mengadopsi, ADR-0001).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $vendor_work_item_id
 * @property string $work_session_id pelaku unggah
 * @property VendorWorkPhotoKind $kind
 * @property string $path
 * @property int $byte_size
 * @property CarbonImmutable $created_at
 * @property-read VendorWorkItem $workItem
 * @property-read WorkSession $workSession
 */
#[Fillable(['vendor_work_item_id', 'work_session_id', 'kind', 'path', 'byte_size'])]
class VendorWorkPhoto extends Model
{
    /** @use HasFactory<VendorWorkPhotoFactory> */
    use AppendOnly, BelongsToTenant, HasFactory, HasUuids;

    /**
     * Tabel ini hanya-tambah: hanya created_at yang diisi.
     */
    public const UPDATED_AT = null;

    protected $table = 'vendor_work_photos';

    protected static function booted(): void
    {
        static::creating(function (VendorWorkPhoto $photo): void {
            $tenantId = $photo->getAttribute('tenant_id');
            $item = VendorWorkItem::query()->withoutGlobalScopes()->whereKey($photo->getAttribute('vendor_work_item_id'))->first(['id', 'tenant_id', 'purchase_order_id']);
            $session = WorkSession::query()->withoutGlobalScopes()->whereKey($photo->getAttribute('work_session_id'))->first(['id', 'tenant_id', 'purchase_order_id']);

            foreach ([$item?->tenant_id, $session?->tenant_id] as $other) {
                if ($other !== null && $tenantId !== $other) {
                    throw VendorWorkException::tenantMismatch();
                }
            }

            // Sesi pengunggah harus sesi PO baris kerja ini.
            if ($item !== null && $session !== null && $item->purchase_order_id !== $session->purchase_order_id) {
                throw VendorWorkException::relationMismatch();
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => VendorWorkPhotoKind::class,
            'byte_size' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<VendorWorkItem, $this>
     */
    public function workItem(): BelongsTo
    {
        return $this->belongsTo(VendorWorkItem::class, 'vendor_work_item_id');
    }

    /**
     * @return BelongsTo<WorkSession, $this>
     */
    public function workSession(): BelongsTo
    {
        return $this->belongsTo(WorkSession::class);
    }
}
