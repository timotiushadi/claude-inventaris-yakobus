<?php

namespace App\Models;

use App\Enums\ChildItemType;
use App\Enums\IntervalBasis;
use App\Enums\IntervalType;
use App\Exceptions\ChildItemException;
use App\Models\Builders\AssetChildItemBuilder;
use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Closure;
use Database\Factories\AssetChildItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;

/**
 * Item Anak aset: Tipe A (Kewajiban Berjadwal) dan Tipe B (Komponen Fisik)
 * dalam satu tabel (DD-07, BR-30, BR-31), checkpoint 4.5a. Opsional, bebas
 * per aset, tanpa nomor aset/QR sendiri (BR-32).
 *
 * Kolom khusus satu tipe boleh kosong; kelengkapan per tipe dijaga lapisan
 * aplikasi, bukan database. Tipe A menyimpan periode terakhir pada barisnya
 * (`due_date`, `paid_date`, `next_due_date`); biayanya hanya ada di riwayat
 * penuntasan dan tidak menambah nilai buku (BR-34). Tipe B menyimpan jumlah,
 * satuan, dan status; statusnya hanya berubah lewat `ChildItemStatusChanger`
 * (checkpoint 4.5b).
 *
 * Yang dijaga di event `updating`: `type` dan `asset_id` tidak pernah berubah
 * (BR-66, Item Anak tidak dapat dipindah atau berganti tipe); status dan
 * tanggal tenggat hanya boleh berubah di dalam {@see self::unlocking()}, yang
 * hanya dipanggil penulis resminya (penuntasan Tipe A, perubahan status
 * Tipe B), per kolom seperti `Asset::unlocking()`. Hapus permanen ditolak
 * (BR-65: riwayat hanya-tambah merujuk item); Tipe A dinonaktifkan lewat `is_active`, Tipe B tanpa
 * penanda aktif/nonaktif (selalu aktif).
 * Update/hapus massal ditolak {@see AssetChildItemBuilder} dengan aturan
 * kolom yang sama. Yang tetap lolos: `saveQuietly`/`withoutEvents`,
 * `DB::table()`, dan `truncate`; itu ditutup lewat review. `tenant_id` diisi
 * dari konteks oleh `BelongsToTenant` lalu dicocokkan dengan tenant aset;
 * tidak pernah mengadopsi tenant aset.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $asset_id
 * @property ChildItemType $type
 * @property string $name
 * @property bool $is_active
 * @property IntervalType|null $interval_type Tipe A
 * @property int|null $interval_value Tipe A, 1 sampai 100
 * @property IntervalBasis|null $interval_basis Tipe A
 * @property int|null $anchor_day Tipe A, jangkar tanggal tetap (1-31)
 * @property int|null $anchor_month Tipe A, jangkar tahunan (1-12)
 * @property CarbonImmutable|null $due_date Tipe A, tenggat periode berjalan
 * @property CarbonImmutable|null $paid_date Tipe A, tanggal bayar periode terakhir
 * @property CarbonImmutable|null $next_due_date Tipe A, tenggat berikutnya; kosong untuk "sekali saja" yang sudah tuntas
 * @property int|null $quantity Tipe B, bilangan bulat 1..999
 * @property string|null $master_unit_id Tipe B
 * @property string|null $master_status_id Tipe B
 * @property string|null $created_by
 * @property string|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Asset $asset
 * @property-read MasterStatus|null $status
 * @property-read MasterUnit|null $unit
 * @property-read Collection<int, AssetChildItemHistory> $histories
 */
#[Fillable([
    'asset_id', 'type', 'name', 'is_active',
    'interval_type', 'interval_value', 'interval_basis', 'anchor_day', 'anchor_month',
    'due_date', 'paid_date', 'next_due_date',
    'quantity', 'master_unit_id', 'master_status_id',
    'created_by', 'updated_by',
])]
class AssetChildItem extends Model
{
    /** @use HasFactory<AssetChildItemFactory> */
    use BelongsToTenant, HasFactory, HasUuids;

    protected $table = 'asset_child_items';

    /**
     * Kolom yang tidak boleh berubah sama sekali setelah baris dibuat (BR-66).
     *
     * @var list<string>
     */
    public const IMMUTABLE_COLUMNS = ['type', 'asset_id'];

    /**
     * Kolom yang hanya boleh berubah lewat penulis resmi.
     *
     * @var list<string>
     */
    public const GUARDED_COLUMNS = ['master_status_id', 'due_date', 'paid_date', 'next_due_date'];

    /**
     * Kolom terjaga yang sedang dibuka oleh penulis resmi.
     *
     * @var list<string>
     */
    protected static array $unlockedColumns = [];

    protected static function booted(): void
    {
        // Berjalan sesudah BelongsToTenant mengisi `tenant_id` dari konteks
        // (trait di-boot lebih dulu). Tenant aset hanya dipakai untuk
        // MEMBANDINGKAN, tidak pernah diadopsi: baris tidak boleh mendarat di
        // tenant lain karena `asset_id` yang salah (ADR-0001). Aset tenant lain
        // tidak terlihat oleh TenantScope, jadi dibaca tanpa scope.
        static::creating(function (AssetChildItem $item): void {
            $assetTenantId = Asset::query()->withoutGlobalScopes()
                ->whereKey($item->getAttribute('asset_id'))->value('tenant_id');

            // asset_id tidak sah ditolak kunci asing
            if ($assetTenantId !== null && $item->getAttribute('tenant_id') !== $assetTenantId) {
                throw ChildItemException::tenantMismatch();
            }
        });

        static::updating(function (AssetChildItem $item): void {
            foreach (self::IMMUTABLE_COLUMNS as $column) {
                if ($item->isDirty($column)) {
                    throw ChildItemException::immutableColumn($column);
                }
            }

            foreach (self::GUARDED_COLUMNS as $column) {
                if ($item->isDirty($column) && ! self::isUnlocked($column)) {
                    throw ChildItemException::guardedColumn($column);
                }
            }
        });

        // Riwayat hanya-tambah merujuk item ini (BR-65); hapus permanen ditolak.
        // Tipe A dinonaktifkan lewat `is_active`; Tipe B tidak punya penanda itu.
        static::deleting(function (): void {
            throw ChildItemException::cannotDelete();
        });
    }

    /**
     * Membuka kolom terjaga selama `$callback` berjalan.
     *
     * Hanya untuk penulis resmi: `ChildItemSettler` (Tipe A: tanggal
     * penuntasan), `ChildItemEditor` (`due_date` sebelum penuntasan pertama dan
     * hitung ulang `next_due_date` saat definisi berubah), dan
     * `ChildItemStatusChanger` (Tipe B: status, penulis tunggalnya). Kode lain tidak boleh
     * memanggilnya. Hanya kolom di {@see self::GUARDED_COLUMNS} yang bisa
     * dibuka; `type` dan `asset_id` tidak pernah. Aman dipakai berlapis dan
     * saat pengecualian: keadaan terkunci dipulihkan di `finally`.
     *
     * @template TReturn
     *
     * @param  list<string>  $columns
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     *
     * @throws ChildItemException
     */
    public static function unlocking(array $columns, Closure $callback): mixed
    {
        foreach ($columns as $column) {
            if (in_array($column, self::IMMUTABLE_COLUMNS, true)) {
                throw ChildItemException::immutableColumn($column);
            }

            if (! in_array($column, self::GUARDED_COLUMNS, true)) {
                throw ChildItemException::unknownUnlockColumn($column);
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
     * Apakah kolom terjaga sedang dibuka oleh penulis resmi. Dipakai juga
     * oleh {@see AssetChildItemBuilder}.
     */
    public static function isUnlocked(string $column): bool
    {
        return in_array($column, self::$unlockedColumns, true);
    }

    /**
     * @param  Builder  $query
     * @return AssetChildItemBuilder<AssetChildItem>
     */
    public function newEloquentBuilder($query): AssetChildItemBuilder
    {
        return new AssetChildItemBuilder($query);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ChildItemType::class,
            'is_active' => 'boolean',
            'interval_type' => IntervalType::class,
            'interval_value' => 'integer',
            'interval_basis' => IntervalBasis::class,
            'anchor_day' => 'integer',
            'anchor_month' => 'integer',
            'due_date' => 'immutable_date',
            'paid_date' => 'immutable_date',
            'next_due_date' => 'immutable_date',
            'quantity' => 'integer',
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
     * @return BelongsTo<MasterStatus, $this>
     */
    public function status(): BelongsTo
    {
        return $this->belongsTo(MasterStatus::class, 'master_status_id')->withTrashed();
    }

    /**
     * @return BelongsTo<MasterUnit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(MasterUnit::class, 'master_unit_id')->withTrashed();
    }

    /**
     * Riwayat, terbaru di atas.
     *
     * @return HasMany<AssetChildItemHistory, $this>
     */
    public function histories(): HasMany
    {
        return $this->hasMany(AssetChildItemHistory::class)->latest('created_at')->latest('id');
    }
}
