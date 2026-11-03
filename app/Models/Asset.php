<?php

namespace App\Models;

use App\Enums\AcquisitionSource;
use App\Enums\TaxGroup;
use App\Exceptions\AssetNumberException;
use App\Exceptions\AssetStatusException;
use App\Models\Concerns\BelongsToTenant;
use App\Support\Assets\AssetImportProcessor;
use App\Support\Assets\AssetLoanRecorder;
use App\Support\Assets\AssetLoanReturner;
use App\Support\Assets\AssetMover;
use App\Support\Assets\AssetStatusChanger;
use App\Support\PurchaseOrders\ActivePurchaseOrderConditions;
use Closure;
use Database\Factories\AssetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Aset final bernomor (BR-01, BR-11, DD-12, FR-04), checkpoint 4.1. Satu unit
 * fisik = satu baris = satu nomor aset = satu QR.
 *
 * Draft bukan baris di sini -- lihat {@see AssetDraft} (DD-25). Nomor aset
 * permanen begitu terbit (BR-12): mengubahnya ditolak di event model. Kategori
 * yang tersalin ke `master_category_id` adalah Kategori Induk, sama dengan
 * kategori penghitung nomor.
 *
 * Kolom lokasi, status, dan nilai buku hanya boleh berubah lewat proses
 * transaksi resmi (BR-19). Penjaganya dipasang di checkpoint 4.4a: mengubah
 * kolom di {@see self::GUARDED_COLUMNS} langsung lewat model ditolak di event
 * `updating`, kecuali di dalam {@see self::unlocking()} yang hanya dipanggil
 * proses resminya. Status: {@see AssetStatusChanger}. Lokasi: {@see AssetMover}
 * (checkpoint 5.1a). Penanda dipinjam `is_on_loan`: {@see AssetLoanRecorder}
 * dan {@see AssetLoanReturner} (checkpoint 5.4a). Nilai buku belum punya proses
 * (Penyusutan), jadi untuk sementara tidak ada yang boleh mengubahnya setelah
 * aset terbit.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $asset_number
 * @property string $master_item_id
 * @property string $master_category_id
 * @property string|null $name_note
 * @property string|null $brand merek; teks bebas, boleh kosong
 * @property string|null $model_type tipe/model barang; teks bebas, boleh kosong (G-13, 26 September 2026)
 * @property string|null $serial_number boleh kosong (BR-113)
 * @property string $location_id
 * @property string $division_id
 * @property string $master_status_id
 * @property bool $is_on_loan
 * @property string|null $active_purchase_order_id penanda "dalam PO aktif" (BR-137, K-1, G-195, checkpoint 6.5a); hanya berubah lewat PurchaseOrderLifecycle
 * @property string $unit_type benda_sendiri|wadah_set
 * @property int|null $acquired_day
 * @property int|null $acquired_month
 * @property int|null $acquired_year
 * @property string|null $purchase_price
 * @property string|null $other_costs
 * @property string|null $acquisition_value
 * @property string|null $book_value_accounting
 * @property string|null $book_value_tax
 * @property int|null $useful_life_years
 * @property TaxGroup|null $tax_group
 * @property string $useful_life_source default_kategori|override_manual
 * @property string $tax_group_source default_kategori|override_manual
 * @property AcquisitionSource $acquisition_source pembelian|donasi|hibah_antar_tenant (checkpoint 5.6b, G-81)
 * @property string|null $invoice_number
 * @property string|null $invoice_path berkas invoice di disk privat (BR-116)
 * @property Carbon|null $purchase_date
 * @property string|null $mitra_id
 * @property string|null $donor_id
 * @property string|null $replaced_by_asset_id
 * @property string|null $origin_asset_number
 * @property bool $imported_without_photo
 * @property bool $location_needs_verification
 * @property string|null $created_by
 * @property string|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read MasterItem $item
 * @property-read MasterCategory $category
 * @property-read Location $location
 * @property-read Division $division
 * @property-read MasterStatus $status
 * @property-read Collection<int, AssetPhoto> $photos
 * @property-read Collection<int, AssetCustomFieldValue> $customFieldValues
 * @property-read Collection<int, AssetStatusHistory> $statusHistories
 * @property-read Collection<int, AssetTransfer> $transfers
 * @property-read Collection<int, AssetLoan> $loans
 * @property-read AssetLoan|null $openLoan
 * @property-read Collection<int, AssetChildItem> $childItems
 * @property-read Collection<int, AssetChildItemHistory> $childItemHistories
 * @property-read AssetMaintenanceSchedule|null $maintenanceSchedule
 * @property-read Collection<int, AssetMaintenance> $maintenances
 * @property-read PurchaseOrder|null $activePurchaseOrder
 */
#[Fillable([
    'asset_number', 'master_item_id', 'master_category_id', 'name_note', 'brand', 'model_type', 'serial_number', 'location_id', 'division_id',
    'master_status_id', 'is_on_loan', 'unit_type', 'acquired_day', 'acquired_month', 'acquired_year',
    'purchase_price', 'other_costs', 'acquisition_value', 'book_value_accounting', 'book_value_tax',
    'useful_life_years', 'tax_group', 'useful_life_source', 'tax_group_source', 'acquisition_source',
    'invoice_number', 'invoice_path', 'purchase_date', 'mitra_id', 'donor_id', 'replaced_by_asset_id',
    'origin_asset_number', 'imported_without_photo', 'location_needs_verification',
    'created_by', 'updated_by',
])]
class Asset extends Model
{
    /** @use HasFactory<AssetFactory> */
    use BelongsToTenant, HasFactory, HasUuids;

    protected $table = 'assets';

    public const UNIT_BENDA_SENDIRI = 'benda_sendiri';

    public const UNIT_WADAH_SET = 'wadah_set';

    public const SOURCE_DEFAULT_KATEGORI = 'default_kategori';

    public const SOURCE_OVERRIDE_MANUAL = 'override_manual';

    /**
     * Kolom yang hanya boleh berubah lewat proses transaksi resmi (BR-19).
     * `is_on_loan` (DD-33, BR-132, checkpoint 5.4a) hanya dinyalakan
     * `AssetLoanRecorder` dan dimatikan `AssetLoanReturner`; penanda ini terpisah
     * dari status aset. Penjaganya hanya di `updating`, jadi aset baru (finalisasi,
     * impor) tetap boleh dibuat dengan `false`.
     * `active_purchase_order_id` (BR-137, K-1, checkpoint 6.5a) hanya diisi dan dikosongkan
     * `PurchaseOrderLifecycle` di dalam `Asset::unlocking(['active_purchase_order_id'], ...)`; ia
     * penanda "aset dalam PO aktif" yang dibaca dari baris aset yang sudah dikunci pemanggil.
     *
     * @var list<string>
     */
    public const GUARDED_COLUMNS = ['master_status_id', 'location_id', 'book_value_accounting', 'book_value_tax', 'is_on_loan', 'active_purchase_order_id'];

    /**
     * Kolom terjaga yang sedang dibuka oleh proses resmi.
     *
     * @var list<string>
     */
    protected static array $unlockedColumns = [];

    /**
     * Nilai bawaan atribut baru. `active_purchase_order_id` null supaya aset yang BARU dibuat (pabrik,
     * finalisasi, impor) membawa kuncinya dan kontrak {@see ActivePurchaseOrderConditions} bisa menjawab
     * tanpa baca ulang. Aset yang dimuat dari database tidak terpengaruh: `newFromBuilder()` mengganti
     * seluruh atribut dengan isi baris, jadi pemuat dengan daftar kolom yang melupakan kolom ini tetap gagal
     * keras (D-5).
     *
     * @var array<string, mixed>
     */
    protected $attributes = ['active_purchase_order_id' => null];

    protected static function booted(): void
    {
        // Aset tidak boleh lahir sudah ditandai "dalam PO aktif": penanda hanya diisi PurchaseOrderLifecycle
        // di dalam `unlocking()` pada baris yang sudah ada (pola PurchaseOrderItem::creating, BR-137, K-1).
        static::creating(function (Asset $asset): void {
            if ($asset->getAttribute('active_purchase_order_id') !== null && ! in_array('active_purchase_order_id', self::$unlockedColumns, true)) {
                throw AssetStatusException::guardedColumn('active_purchase_order_id');
            }
        });

        static::updating(function (Asset $asset): void {
            if ($asset->isDirty('asset_number')) {
                throw AssetNumberException::immutable((string) $asset->getOriginal('asset_number'));
            }

            foreach (self::GUARDED_COLUMNS as $column) {
                if ($asset->isDirty($column) && ! in_array($column, self::$unlockedColumns, true)) {
                    throw AssetStatusException::guardedColumn($column);
                }
            }
        });
    }

    /**
     * Membuka kunci kolom terjaga selama `$callback` berjalan (BR-19).
     *
     * Hanya untuk proses transaksi resmi pemilik kolom itu: perubahan status
     * oleh `AssetStatusChanger`, pemindahan oleh `AssetMover`, nilai buku
     * oleh proses Penyusutan, `is_on_loan` oleh `AssetLoanRecorder` (menyalakan)
     * dan `AssetLoanReturner` (mematikan). Kode lain tidak boleh memanggilnya.
     *
     * @template TReturn
     *
     * @param  list<string>  $columns
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public static function unlocking(array $columns, Closure $callback): mixed
    {
        $previous = self::$unlockedColumns;
        self::$unlockedColumns = array_values(array_unique([...$previous, ...$columns]));

        try {
            return $callback();
        } finally {
            self::$unlockedColumns = $previous;
        }
    }

    /**
     * Melepas penanda "impor tanpa foto" (PRD-03, G-16) karena aset sudah
     * mendapat foto. Penanda ini lahir di Impor Excel
     * ({@see AssetImportProcessor::confirm()}); pelepasannya dipegang model
     * yang membawanya, jadi pemanggil (Edit Aset) tidak menulis aturan lepas
     * sendiri. Tidak menyimpan; pemanggil yang menyimpan baris asetnya.
     */
    public function releaseImportedWithoutPhotoMark(): void
    {
        $this->imported_without_photo = false;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_on_loan' => 'boolean',
            'acquired_day' => 'integer',
            'acquired_month' => 'integer',
            'acquired_year' => 'integer',
            'purchase_price' => 'decimal:2',
            'other_costs' => 'decimal:2',
            'acquisition_value' => 'decimal:2',
            'book_value_accounting' => 'decimal:2',
            'book_value_tax' => 'decimal:2',
            'useful_life_years' => 'integer',
            'tax_group' => TaxGroup::class,
            'acquisition_source' => AcquisitionSource::class,
            'purchase_date' => 'date',
            'imported_without_photo' => 'boolean',
            'location_needs_verification' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<MasterItem, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(MasterItem::class, 'master_item_id')->withTrashed();
    }

    /**
     * @return BelongsTo<MasterCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(MasterCategory::class, 'master_category_id')->withTrashed();
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Division, $this>
     */
    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class)->withTrashed();
    }

    /**
     * @return BelongsTo<MasterStatus, $this>
     */
    public function status(): BelongsTo
    {
        return $this->belongsTo(MasterStatus::class, 'master_status_id')->withTrashed();
    }

    /**
     * @return HasMany<AssetPhoto, $this>
     */
    public function photos(): HasMany
    {
        return $this->hasMany(AssetPhoto::class);
    }

    /**
     * @return HasMany<AssetCustomFieldValue, $this>
     */
    public function customFieldValues(): HasMany
    {
        return $this->hasMany(AssetCustomFieldValue::class);
    }

    /**
     * Riwayat status, terbaru di atas (SCR-C14).
     *
     * @return HasMany<AssetStatusHistory, $this>
     */
    public function statusHistories(): HasMany
    {
        return $this->hasMany(AssetStatusHistory::class)->latest('created_at')->latest('id');
    }

    /**
     * Riwayat pemindahan, terbaru di atas (SCR-F01, tab Riwayat Pemindahan).
     *
     * @return HasMany<AssetTransfer, $this>
     */
    public function transfers(): HasMany
    {
        return $this->hasMany(AssetTransfer::class)->latest('created_at')->latest('id');
    }

    /**
     * Seluruh peminjaman aset, terbaru di atas (5.4a). Nama relasi WAJIB `loans`
     * (rute berlingkup `scopeBindings` memakainya).
     *
     * @return HasMany<AssetLoan, $this>
     */
    public function loans(): HasMany
    {
        return $this->hasMany(AssetLoan::class)->latest('loan_date')->latest('id');
    }

    /**
     * Peminjaman yang masih terbuka (`actual_return_date` kosong); paling banyak
     * satu, dijaga UNIQUE `open_asset_id` (5.4a).
     *
     * @return HasOne<AssetLoan, $this>
     */
    public function openLoan(): HasOne
    {
        return $this->hasOne(AssetLoan::class)->whereNull('actual_return_date');
    }

    /**
     * PO aktif yang mengikat aset ini (penanda `active_purchase_order_id`, K-1). Untuk membaca
     * "apakah dalam PO aktif" pakai {@see ActivePurchaseOrderConditions}, bukan relasi ini.
     *
     * @return BelongsTo<PurchaseOrder, $this>
     */
    public function activePurchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'active_purchase_order_id');
    }

    /**
     * Item Anak Tipe A dan B (BR-30, BR-31), urut nama.
     *
     * @return HasMany<AssetChildItem, $this>
     */
    public function childItems(): HasMany
    {
        return $this->hasMany(AssetChildItem::class)->orderBy('name')->orderBy('id');
    }

    /**
     * Riwayat seluruh Item Anak aset ini, terbaru di atas.
     *
     * @return HasMany<AssetChildItemHistory, $this>
     */
    public function childItemHistories(): HasMany
    {
        return $this->hasMany(AssetChildItemHistory::class)->latest('created_at')->latest('id');
    }

    /**
     * Jadwal pemeliharaan aset ini (DD-47, BR-169): paling banyak satu, dijaga
     * UNIQUE `asset_id` (checkpoint 6.2a).
     *
     * @return HasOne<AssetMaintenanceSchedule, $this>
     */
    public function maintenanceSchedule(): HasOne
    {
        return $this->hasOne(AssetMaintenanceSchedule::class);
    }

    /**
     * Catatan pemeliharaan internal aset ini, hanya-tambah (checkpoint 6.3a): tanggal
     * pemeliharaan terbaru di atas, lalu waktu catat terbaru.
     *
     * @return HasMany<AssetMaintenance, $this>
     */
    public function maintenances(): HasMany
    {
        return $this->hasMany(AssetMaintenance::class)->orderByDesc('maintenance_date')->orderByDesc('created_at')->orderByDesc('id');
    }
}
