<?php

namespace App\Models;

use App\Exceptions\VendorWorkException;
use App\Models\Builders\VendorWorkItemBuilder;
use App\Models\Concerns\BelongsToTenant;
use App\Support\Assets\FiscalCalendar;
use App\Support\VendorWork\VendorWorkRecorder;
use Carbon\CarbonImmutable;
use Closure;
use Database\Factories\VendorWorkItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder;
use LogicException;

/**
 * Pekerjaan vendor atas satu baris PO (ADR-0013 butir 14-19, FR-14, G-325, Q-6.8-1 = A), checkpoint 6.8a. Satu baris kerja per
 * baris PO (UNIQUE `vwi_item_unique`) dan dilanjutkan lintas Sesi Kerja (G-202): `started_work_session_id` = pelaku Mulai,
 * `finished_work_session_id` = pelaku Selesai. `asset_maintenances` TIDAK disentuh; menampilkan kerja vendor di Riwayat
 * Pemeliharaan diputuskan di 6.11.
 *
 * SATU-SATUNYA penulisnya {@see VendorWorkRecorder}. Yang dijaga di event model: kolom definisi (`tenant_id`,
 * `purchase_order_id`, `purchase_order_item_id`, `asset_id`, `started_at`, `started_work_session_id`, `created_at`) tidak pernah
 * berubah; kolom isi-sekali ({@see self::GUARDED_COLUMNS}) hanya berubah di dalam {@see self::unlocking()} dan hanya dari
 * keadaan belum selesai ke selesai (`finished_at` dan `finished_work_session_id` bersama; URGENT wajib bercatatan, catatan hanya
 * untuk URGENT); baris yang sudah selesai tidak dapat berubah lagi; hapus ditolak; update/hapus massal ditolak
 * {@see VendorWorkItemBuilder}. `tenant_id` diisi dari konteks lalu DICOCOKKAN dengan tenant PO, aset, dan sesi pelaku Mulai
 * (tidak pernah mengadopsi, ADR-0001). Yang tetap lolos: `saveQuietly`/`withoutEvents`, `DB::table()`, `truncate`; ditutup
 * lewat review dan penjaga statis penulis tunggal.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $purchase_order_id salinan untuk pelingkupan
 * @property string $purchase_order_item_id
 * @property string $asset_id salinan dari baris PO
 * @property CarbonImmutable $started_at waktu server saat Mulai
 * @property string $started_work_session_id
 * @property CarbonImmutable|null $finished_at diisi SEKALI saat Selesai
 * @property string|null $finished_work_session_id
 * @property string|null $work_note
 * @property bool $is_unrepairable
 * @property string|null $urgent_note wajib bila `is_unrepairable`, kosong selainnya
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read PurchaseOrder $purchaseOrder
 * @property-read PurchaseOrderItem $purchaseOrderItem
 * @property-read Asset $asset
 * @property-read WorkSession $startedWorkSession
 * @property-read WorkSession|null $finishedWorkSession
 * @property-read Collection<int, VendorWorkPhoto> $photos
 */
#[Fillable(['purchase_order_id', 'purchase_order_item_id', 'asset_id', 'started_at', 'started_work_session_id'])]
class VendorWorkItem extends Model
{
    /** @use HasFactory<VendorWorkItemFactory> */
    use BelongsToTenant, HasFactory, HasUuids;

    protected $table = 'vendor_work_items';

    /**
     * Kolom yang tidak pernah berubah sesudah baris dibuat.
     *
     * @var list<string>
     */
    public const IMMUTABLE_COLUMNS = [
        'tenant_id', 'purchase_order_id', 'purchase_order_item_id', 'asset_id', 'started_at', 'started_work_session_id', 'created_at',
    ];

    /**
     * Kolom isi-sekali: hanya berubah di dalam {@see self::unlocking()}.
     *
     * @var list<string>
     */
    public const GUARDED_COLUMNS = ['finished_at', 'finished_work_session_id', 'work_note', 'is_unrepairable', 'urgent_note'];

    /**
     * Kolom terjaga yang sedang dibuka oleh penulis resmi.
     *
     * @var list<string>
     */
    protected static array $unlockedColumns = [];

    /**
     * Benar hanya selama {@see self::performUpdate()} berjalan untuk simpan instans model ini (pola AssetLoan).
     */
    protected static bool $performingUpdate = false;

    protected static function booted(): void
    {
        // Berjalan sesudah BelongsToTenant mengisi `tenant_id`. Tenant PO/aset/sesi hanya DIBANDINGKAN, tidak pernah diadopsi.
        static::creating(function (VendorWorkItem $item): void {
            $tenantId = $item->getAttribute('tenant_id');
            $orderTenantId = PurchaseOrder::query()->withoutGlobalScopes()->whereKey($item->getAttribute('purchase_order_id'))->value('tenant_id');
            $assetTenantId = Asset::query()->withoutGlobalScopes()->whereKey($item->getAttribute('asset_id'))->value('tenant_id');
            $session = WorkSession::query()->withoutGlobalScopes()->whereKey($item->getAttribute('started_work_session_id'))->first(['id', 'tenant_id', 'purchase_order_id']);

            foreach ([$orderTenantId, $assetTenantId, $session?->tenant_id] as $other) {
                if ($other !== null && $tenantId !== $other) {
                    throw VendorWorkException::tenantMismatch();
                }
            }

            // Sesi pelaku Mulai harus sesi PO ini (lintas sesi tetap dalam PO yang sama).
            if ($session !== null && $session->purchase_order_id !== $item->getAttribute('purchase_order_id')) {
                throw VendorWorkException::relationMismatch();
            }

            // Salinan harus cocok dengan baris PO-nya (id PO dan id aset), kalau tidak baris kerja menunjuk PO/aset lain.
            $row = PurchaseOrderItem::query()->withoutGlobalScopes()->whereKey($item->getAttribute('purchase_order_item_id'))->first(['id', 'purchase_order_id', 'asset_id']);

            if ($row !== null && ($row->purchase_order_id !== $item->getAttribute('purchase_order_id') || $row->asset_id !== $item->getAttribute('asset_id'))) {
                throw VendorWorkException::relationMismatch();
            }

            // Baris lahir BELUM selesai; kolom isi-sekali hanya terisi lewat unlocking() sesudahnya.
            if ($item->getAttribute('finished_at') !== null || $item->getAttribute('finished_work_session_id') !== null
                || $item->getAttribute('work_note') !== null || $item->getAttribute('urgent_note') !== null
                || (bool) $item->getAttribute('is_unrepairable')) {
                throw VendorWorkException::guardedColumn('finished_at');
            }
        });

        static::updating(function (VendorWorkItem $item): void {
            $changed = array_values(array_diff(array_keys($item->getDirty()), ['updated_at']));

            foreach ($changed as $column) {
                if (in_array($column, self::IMMUTABLE_COLUMNS, true)) {
                    throw VendorWorkException::definitionImmutable($column);
                }
            }

            foreach ($changed as $column) {
                if (! in_array($column, self::GUARDED_COLUMNS, true) || ! self::isUnlocked($column)) {
                    throw VendorWorkException::guardedColumn($column);
                }
            }

            if ($changed === []) {
                throw VendorWorkException::guardedColumn('updated_at');
            }

            // Isi-sekali: sesudah selesai tidak ada kolom yang boleh berubah.
            if ($item->getOriginal('finished_at') !== null) {
                throw VendorWorkException::alreadyFinishedRow();
            }

            if ($item->getAttribute('finished_at') === null || $item->getAttribute('finished_work_session_id') === null) {
                throw VendorWorkException::finishIncomplete();
            }

            // Sesi pelaku Selesai: tenant DAN PO harus sama dengan baris kerja (langkah 7 menulisnya; dibandingkan, tidak pernah diadopsi).
            $finisher = WorkSession::query()->withoutGlobalScopes()->whereKey($item->getAttribute('finished_work_session_id'))->first(['id', 'tenant_id', 'purchase_order_id']);

            if ($finisher !== null && $finisher->tenant_id !== $item->getAttribute('tenant_id')) {
                throw VendorWorkException::tenantMismatch();
            }

            if ($finisher !== null && $finisher->purchase_order_id !== $item->getAttribute('purchase_order_id')) {
                throw VendorWorkException::relationMismatch();
            }

            $unrepairable = (bool) $item->getAttribute('is_unrepairable');
            $urgent = $item->getAttribute('urgent_note');

            if ($unrepairable ? (! is_string($urgent) || trim($urgent) === '') : $urgent !== null) {
                throw VendorWorkException::finishIncomplete();
            }
        });

        // Baris kerja tidak dihapus (S-04).
        static::deleting(function (): void {
            throw VendorWorkException::cannotDelete();
        });
    }

    /**
     * Tanggal kerja vendor selesai menurut kalender WIB (`Y-m-d`, Q-I1 = A, 6.11e). SATU-SATUNYA tempat `finished_at` (UTC) menjadi
     * tanggal: dipakai riwayat pemeliharaan Detail Aset dan pembaruan jadwal saat PO Ditutup.
     *
     * @throws LogicException baris kerja belum selesai
     */
    public function finishedOn(): string
    {
        if ($this->finished_at === null) {
            throw new LogicException('Tanggal selesai hanya ada pada baris kerja vendor yang sudah selesai.');
        }

        return $this->finished_at->setTimezone(FiscalCalendar::TIMEZONE)->toDateString();
    }

    /**
     * Membuka kolom isi-sekali selama `$callback` berjalan. Hanya untuk {@see VendorWorkRecorder}. Aman berlapis dan saat
     * pengecualian: keadaan terkunci dipulihkan di `finally`.
     *
     * @template TReturn
     *
     * @param  list<string>  $columns
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     *
     * @throws VendorWorkException
     */
    public static function unlocking(array $columns, Closure $callback): mixed
    {
        foreach ($columns as $column) {
            if (! in_array($column, self::GUARDED_COLUMNS, true)) {
                throw VendorWorkException::unknownUnlockColumn($column);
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

    /**
     * Apakah UPDATE yang sedang berjalan berasal dari simpan instans model.
     */
    public static function isPerformingUpdate(): bool
    {
        return self::$performingUpdate;
    }

    /**
     * Apakah kolom isi-sekali sedang dibuka oleh penulis resmi.
     */
    public static function isUnlocked(string $column): bool
    {
        return in_array($column, self::$unlockedColumns, true);
    }

    /**
     * @param  Builder  $query
     * @return VendorWorkItemBuilder<VendorWorkItem>
     */
    public function newEloquentBuilder($query): VendorWorkItemBuilder
    {
        return new VendorWorkItemBuilder($query);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
            'is_unrepairable' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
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
     * @return BelongsTo<PurchaseOrderItem, $this>
     */
    public function purchaseOrderItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderItem::class);
    }

    /**
     * @return BelongsTo<Asset, $this>
     */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    /**
     * @return BelongsTo<WorkSession, $this>
     */
    public function startedWorkSession(): BelongsTo
    {
        return $this->belongsTo(WorkSession::class, 'started_work_session_id');
    }

    /**
     * @return BelongsTo<WorkSession, $this>
     */
    public function finishedWorkSession(): BelongsTo
    {
        return $this->belongsTo(WorkSession::class, 'finished_work_session_id');
    }

    /**
     * @return HasMany<VendorWorkPhoto, $this>
     */
    public function photos(): HasMany
    {
        return $this->hasMany(VendorWorkPhoto::class);
    }
}
