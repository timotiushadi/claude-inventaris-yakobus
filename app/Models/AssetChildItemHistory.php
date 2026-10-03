<?php

namespace App\Models;

use App\Enums\AssetStatusChangeSource;
use App\Enums\ChildItemType;
use App\Exceptions\ChildItemException;
use App\Models\Concerns\AppendOnly;
use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Database\Factories\AssetChildItemHistoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Riwayat Item Anak, hanya-tambah (BR-65, DD-08, S-04), checkpoint 4.5a. Satu
 * tabel untuk dua jenis baris, dibedakan `type`: penuntasan Tipe A (periode,
 * tanggal bayar, tenggat berikutnya, biaya) dan perubahan status Tipe B.
 *
 * Penulis: `ChildItemSettler` (Tipe A) dan `ChildItemStatusChanger`
 * (Tipe B). Yang dilindungi: trait {@see AppendOnly} (ubah/hapus ditolak di
 * event model, builder menolak update/delete massal) dan tidak adanya rute
 * ubah atau hapus. `asset_id` disalin dari item supaya linimasa per aset
 * terbaca tanpa join. `cost` adalah pengeluaran, tidak menambah nilai buku
 * (BR-34). `fiscal_year` dihitung memakai zona WIB (ADR-0007 D-02).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $asset_child_item_id
 * @property string $asset_id
 * @property ChildItemType $type
 * @property CarbonImmutable|null $period_due_date Tipe A, tenggat periode yang dituntaskan
 * @property CarbonImmutable|null $paid_date Tipe A
 * @property CarbonImmutable|null $next_due_date Tipe A; kosong untuk "sekali saja"
 * @property string|null $cost Tipe A, pengeluaran
 * @property string|null $from_status_id Tipe B
 * @property string|null $to_status_id Tipe B
 * @property AssetStatusChangeSource|null $source_type Tipe B
 * @property string|null $source_id Tipe B, transaksi pemicu (kosong untuk perubahan manual)
 * @property string|null $note
 * @property int $fiscal_year
 * @property string $created_by
 * @property Carbon $created_at
 * @property-read AssetChildItem $item
 * @property-read Asset $asset
 * @property-read MasterStatus|null $fromStatus
 * @property-read MasterStatus|null $toStatus
 * @property-read User $author
 */
#[Fillable([
    'asset_child_item_id', 'asset_id', 'type',
    'period_due_date', 'paid_date', 'next_due_date', 'cost',
    'from_status_id', 'to_status_id', 'source_type', 'source_id',
    'note', 'fiscal_year', 'created_by',
])]
class AssetChildItemHistory extends Model
{
    /** @use HasFactory<AssetChildItemHistoryFactory> */
    use AppendOnly, BelongsToTenant, HasFactory, HasUuids;

    /**
     * Tabel ini hanya-tambah: hanya created_at yang diisi.
     */
    public const UPDATED_AT = null;

    protected $table = 'asset_child_item_histories';

    protected static function booted(): void
    {
        // Berjalan sesudah BelongsToTenant mengisi `tenant_id`. `asset_id` dan
        // `tenant_id` hanyalah salinan dari item induknya; yang berbeda ditolak
        // supaya linimasa per aset tidak bisa tercampur tenant lain (ADR-0001).
        // Item dibaca tanpa scope hanya untuk membandingkan.
        static::creating(function (AssetChildItemHistory $history): void {
            $item = AssetChildItem::query()->withoutGlobalScopes()
                ->whereKey($history->getAttribute('asset_child_item_id'))->first(['id', 'asset_id', 'tenant_id']);

            // item tidak sah ditolak kunci asing
            if ($item !== null
                && ($item->asset_id !== $history->getAttribute('asset_id') || $item->tenant_id !== $history->getAttribute('tenant_id'))) {
                throw ChildItemException::historyMismatch();
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ChildItemType::class,
            'period_due_date' => 'immutable_date',
            'paid_date' => 'immutable_date',
            'next_due_date' => 'immutable_date',
            'cost' => 'decimal:2',
            'source_type' => AssetStatusChangeSource::class,
            'fiscal_year' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<AssetChildItem, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(AssetChildItem::class, 'asset_child_item_id');
    }

    /**
     * @return BelongsTo<Asset, $this>
     */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    /**
     * @return BelongsTo<MasterStatus, $this>
     */
    public function fromStatus(): BelongsTo
    {
        return $this->belongsTo(MasterStatus::class, 'from_status_id')->withTrashed();
    }

    /**
     * @return BelongsTo<MasterStatus, $this>
     */
    public function toStatus(): BelongsTo
    {
        return $this->belongsTo(MasterStatus::class, 'to_status_id')->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
