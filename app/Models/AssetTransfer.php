<?php

namespace App\Models;

use App\Enums\AssetTransferKind;
use App\Models\Concerns\AppendOnly;
use App\Models\Concerns\BelongsToTenant;
use App\Support\Assets\AssetMover;
use Database\Factories\AssetTransferFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Riwayat pemindahan aset, hanya-tambah (BR-20, BR-130, BR-140, BR-142,
 * BR-143, DD-28, S-04), checkpoint 5.1a. Satu baris per pemindahan; baris
 * pembatalan (`is_cancellation`, checkpoint 5.2) menunjuk baris asal lewat
 * `cancels_transfer_id`; UNIQUE-nya menjamin satu baris asal paling banyak satu
 * pembatalan (G-70), dan hanya `AssetMover::cancelTransfer()` yang menulisnya.
 *
 * Penulis satu-satunya adalah {@see AssetMover}, yang menulis baris ini dan
 * memperbarui `assets.location_id` dalam satu transaksi (G-72). `kind` dan
 * `transfer_batch_id` menggantikan `transfer_type` DD-28 (G-78). Ruangan dan
 * Alasan Pemindahan yang kelak dibuang tidak menghapus riwayat: relasinya
 * memakai `withTrashed()` dan kolomnya tidak menahan buang master (G-73).
 * `stock_opname_period_id` belum punya kunci asing sampai Fase 7 (G-71).
 *
 * Yang dilindungi: trait {@see AppendOnly} (ubah/hapus ditolak di event
 * model, plus builder khusus untuk update/delete massal) dan tidak adanya
 * rute ubah/hapus. `saveQuietly`, `DB::table()`, dan `truncate` tetap lolos
 * dan ditutup lewat review. `tenant_id` tidak di-fillable: penulis mengisinya
 * eksplisit dari tenant aset (ADR-0001).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $asset_id
 * @property string $from_location_id
 * @property string $to_location_id
 * @property string $master_transfer_reason_id
 * @property AssetTransferKind $kind
 * @property string|null $transfer_batch_id pengelompok satu proses massal; kosong untuk pemindahan tunggal
 * @property bool $during_audit_period BR-142
 * @property string|null $stock_opname_period_id tanpa kunci asing sampai Fase 7 (G-71)
 * @property bool $is_cancellation BR-143
 * @property string|null $cancels_transfer_id baris asal yang dibatalkan; UNIQUE (5.2)
 * @property string $created_by
 * @property Carbon $created_at
 * @property-read Asset $asset
 * @property-read Location $fromLocation
 * @property-read Location $toLocation
 * @property-read TransferReason $reason
 * @property-read User $creator
 * @property-read AssetTransfer|null $cancellation baris pembatalan atas baris ini, bila sudah dibatalkan
 * @property-read AssetTransfer|null $cancelledTransfer baris asal yang dibatalkan baris ini (hanya baris pembatalan)
 */
#[Fillable([
    'asset_id', 'from_location_id', 'to_location_id', 'master_transfer_reason_id', 'kind', 'transfer_batch_id',
    'during_audit_period', 'stock_opname_period_id', 'is_cancellation', 'cancels_transfer_id', 'created_by',
])]
class AssetTransfer extends Model
{
    /** @use HasFactory<AssetTransferFactory> */
    use AppendOnly, BelongsToTenant, HasFactory, HasUuids;

    /**
     * Tabel ini hanya-tambah: hanya created_at yang diisi.
     */
    public const UPDATED_AT = null;

    protected $table = 'asset_transfers';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => AssetTransferKind::class,
            'during_audit_period' => 'boolean',
            'is_cancellation' => 'boolean',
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
     * @return BelongsTo<Location, $this>
     */
    public function fromLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'from_location_id')->withTrashed();
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function toLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'to_location_id')->withTrashed();
    }

    /**
     * @return BelongsTo<TransferReason, $this>
     */
    public function reason(): BelongsTo
    {
        return $this->belongsTo(TransferReason::class, 'master_transfer_reason_id')->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Baris pembatalan atas baris ini; null bila belum dibatalkan (BR-143).
     *
     * @return HasOne<AssetTransfer, $this>
     */
    public function cancellation(): HasOne
    {
        return $this->hasOne(self::class, 'cancels_transfer_id');
    }

    /**
     * Baris asal yang dibatalkan oleh baris ini; null untuk baris biasa.
     *
     * @return BelongsTo<AssetTransfer, $this>
     */
    public function cancelledTransfer(): BelongsTo
    {
        return $this->belongsTo(self::class, 'cancels_transfer_id');
    }
}
