<?php

namespace App\Models;

use App\Enums\PurchaseOrderStatus;
use App\Exceptions\PurchaseOrderException;
use App\Models\Builders\PurchaseOrderItemBuilder;
use App\Models\Concerns\BelongsToTenant;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use App\Support\PurchaseOrders\PurchaseOrderWriter;
use Closure;
use Database\Factories\PurchaseOrderItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;

/**
 * Baris aset pada Purchase Order (FR-13, BR-137, G-195), checkpoint 6.5a. Satu aset satu baris per
 * PO (UNIQUE `poi_po_asset_unique`); isi baris dibuat {@see PurchaseOrderWriter} dan tidak pernah
 * diubah: mengganti isi Draft = hapus lalu sisip ulang (hapus hanya lewat {@see self::deletingForDraft()}).
 * `total_price` = `unit_price` x `quantity` dalam SEN integer, string desimal, tidak pernah float.
 *
 * `active_asset_id` (K-1, G-195) salinan `asset_id` selama PO aktif, null selainnya; UNIQUE-nya lapis
 * terakhir "satu aset satu PO aktif". Hanya berubah di dalam {@see self::unlocking()} oleh
 * {@see PurchaseOrderLifecycle}; saat dibuat wajib null kecuali dibuka (jalur uji). Update massal ditolak
 * {@see PurchaseOrderItemBuilder}. `tenant_id` diisi dari konteks lalu DICOCOKKAN dengan tenant PO dan
 * tenant aset (tidak pernah mengadopsi, ADR-0001).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $purchase_order_id
 * @property string $asset_id
 * @property string $unit_price string desimal (18,2)
 * @property int $quantity 1..9999
 * @property string $total_price string desimal (18,2), dihitung server
 * @property string|null $note
 * @property string|null $active_asset_id salinan asset_id selama PO aktif; hanya berubah di `unlocking()`
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read PurchaseOrder $purchaseOrder
 * @property-read Asset $asset
 * @property-read VendorWorkItem|null $vendorWorkItem baris kerja vendor (6.8a); ditulis hanya VendorWorkRecorder
 */
#[Fillable(['purchase_order_id', 'asset_id', 'unit_price', 'quantity', 'total_price', 'note'])]
class PurchaseOrderItem extends Model
{
    /** @use HasFactory<PurchaseOrderItemFactory> */
    use BelongsToTenant, HasFactory, HasUuids;

    protected $table = 'purchase_order_items';

    /**
     * Kolom terjaga: satu-satunya kolom baris yang boleh berubah, dan hanya di dalam {@see self::unlocking()}.
     *
     * @var list<string>
     */
    public const GUARDED_COLUMNS = ['active_asset_id'];

    /**
     * @var list<string>
     */
    protected static array $unlockedColumns = [];

    protected static bool $performingUpdate = false;

    protected static bool $performingDelete = false;

    protected static bool $deletingForDraft = false;

    protected static function booted(): void
    {
        // Berjalan sesudah BelongsToTenant mengisi `tenant_id` dari konteks. Tenant PO dan aset hanya
        // MEMBANDINGKAN, tidak pernah diadopsi (ADR-0001); dibaca tanpa scope karena baris tenant lain
        // tidak terlihat scope. Id tak sah ditolak kunci asing.
        static::creating(function (PurchaseOrderItem $item): void {
            $tenantId = $item->getAttribute('tenant_id');
            $order = PurchaseOrder::query()->withoutGlobalScopes()
                ->whereKey($item->getAttribute('purchase_order_id'))->first(['id', 'tenant_id', 'status']);
            $orderTenantId = $order?->tenant_id;
            $assetTenantId = Asset::query()->withoutGlobalScopes()
                ->whereKey($item->getAttribute('asset_id'))->value('tenant_id');

            if (($orderTenantId !== null && $tenantId !== $orderTenantId)
                || ($assetTenantId !== null && $tenantId !== $assetTenantId)) {
                throw PurchaseOrderException::tenantMismatch();
            }

            // Isi PO membeku sejak Terbit (G-195): baris baru hanya lahir selagi PO masih Draft (status dibaca dalam
            // kueri yang sama dengan tenant). PO yang tidak ada ditolak kunci asing.
            if ($order !== null && $order->getRawOriginal('status') !== PurchaseOrderStatus::Draft->value) {
                throw PurchaseOrderException::frozenAfterDraft((string) $order->getKey());
            }

            if ($item->getAttribute('active_asset_id') !== null && (! self::isUnlocked('active_asset_id') || $item->getAttribute('active_asset_id') !== $item->getAttribute('asset_id'))) {
                throw PurchaseOrderException::itemFrozen('active_asset_id');
            }
        });

        static::updating(function (PurchaseOrderItem $item): void {
            $changed = array_values(array_diff(array_keys($item->getDirty()), ['updated_at']));

            foreach ($changed as $column) {
                if (! in_array($column, self::GUARDED_COLUMNS, true)) {
                    throw PurchaseOrderException::itemFrozen($column);
                }

                if (! self::isUnlocked($column)) {
                    throw PurchaseOrderException::itemFrozen($column);
                }

                // Salinan `asset_id` baris SENDIRI atau null; aset lain tidak pernah boleh diklaim lewat baris ini.
                $value = $item->getAttribute('active_asset_id');

                if ($value !== null && $value !== $item->getAttribute('asset_id')) {
                    throw PurchaseOrderException::itemFrozen('active_asset_id');
                }
            }

            if ($changed === []) {
                throw PurchaseOrderException::itemFrozen('updated_at');
            }
        });

        // Hanya penulis Draft yang membuang baris, dan hanya lewat penanda.
        static::deleting(function (PurchaseOrderItem $item): void {
            if (! self::$deletingForDraft) {
                throw PurchaseOrderException::itemCannotDelete();
            }

            // Beku juga untuk baris (G-195): PO yang sudah Terbit tidak kehilangan barisnya.
            // `toBase()` supaya nilainya string mentah, bukan enum hasil cast.
            $status = PurchaseOrder::query()->withoutGlobalScopes()
                ->whereKey($item->getAttribute('purchase_order_id'))->toBase()->value('status');

            if ($status !== null && $status !== PurchaseOrderStatus::Draft->value) {
                throw PurchaseOrderException::frozenAfterDraft((string) $item->getAttribute('purchase_order_id'));
            }
        });
    }

    /**
     * Membuka `active_asset_id` selama `$callback` berjalan. Hanya untuk {@see PurchaseOrderLifecycle}.
     *
     * @template TReturn
     *
     * @param  list<string>  $columns
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     *
     * @throws PurchaseOrderException
     */
    public static function unlocking(array $columns, Closure $callback): mixed
    {
        foreach ($columns as $column) {
            if (! in_array($column, self::GUARDED_COLUMNS, true)) {
                throw PurchaseOrderException::unknownUnlockColumn($column);
            }
        }

        $previous = self::$unlockedColumns;
        self::$unlockedColumns = array_values(array_unique([...$previous, ...$columns]));

        try {
            return $callback();
        } finally {
            self::$unlockedColumns = $previous;
        }
    }

    /**
     * Mengizinkan `delete()` baris selama `$callback` berjalan. Hanya untuk {@see PurchaseOrderWriter}
     * saat mengganti isi Draft (pola `AssetDraft::discardingGrant()`).
     *
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public static function deletingForDraft(Closure $callback): mixed
    {
        $previous = self::$deletingForDraft;
        self::$deletingForDraft = true;

        try {
            return $callback();
        } finally {
            self::$deletingForDraft = $previous;
        }
    }

    public static function isUnlocked(string $column): bool
    {
        return in_array($column, self::$unlockedColumns, true);
    }

    /**
     * @param  EloquentBuilder<static>  $query
     */
    protected function performUpdate(EloquentBuilder $query)
    {
        $previous = self::$performingUpdate;
        self::$performingUpdate = true;

        try {
            return parent::performUpdate($query);
        } finally {
            self::$performingUpdate = $previous;
        }
    }

    protected function performDeleteOnModel(): void
    {
        $previous = self::$performingDelete;
        self::$performingDelete = true;

        try {
            parent::performDeleteOnModel();
        } finally {
            self::$performingDelete = $previous;
        }
    }

    public static function isPerformingUpdate(): bool
    {
        return self::$performingUpdate;
    }

    public static function isPerformingDelete(): bool
    {
        return self::$performingDelete;
    }

    /**
     * @param  Builder  $query
     * @return PurchaseOrderItemBuilder<PurchaseOrderItem>
     */
    public function newEloquentBuilder($query): PurchaseOrderItemBuilder
    {
        return new PurchaseOrderItemBuilder($query);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:2',
            'total_price' => 'decimal:2',
            'quantity' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<PurchaseOrder, $this>
     */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /**
     * @return BelongsTo<Asset, $this>
     */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    /**
     * Baris kerja vendor atas baris PO ini (satu per baris PO, lintas sesi; checkpoint 6.8a).
     *
     * @return HasOne<VendorWorkItem, $this>
     */
    public function vendorWorkItem(): HasOne
    {
        return $this->hasOne(VendorWorkItem::class);
    }
}
