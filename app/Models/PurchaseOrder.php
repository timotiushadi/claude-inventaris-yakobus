<?php

namespace App\Models;

use App\Enums\PurchaseOrderStatus;
use App\Enums\PurchaseOrderType;
use App\Exceptions\PurchaseOrderException;
use App\Models\Builders\PurchaseOrderBuilder;
use App\Models\Concerns\BelongsToTenant;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use App\Support\PurchaseOrders\PurchaseOrderWriter;
use Carbon\CarbonImmutable;
use Closure;
use Database\Factories\PurchaseOrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;

/**
 * Purchase Order (FR-13, BR-51, BR-137, DD-48, G-192..G-195), checkpoint 6.5a. Kepala PO; barisnya di
 * {@see PurchaseOrderItem}. Draft Rutin berasal dari rekomendasi jadwal, Draft Insidental dari
 * kerusakan tak terjadwal; jenis dan nomor beku sejak Draft disimpan (G-194).
 *
 * Penulisnya dua, dan tidak ada yang lain: {@see PurchaseOrderWriter} (membuat PO dan menulis isi
 * Draft: header dan baris) dan {@see PurchaseOrderLifecycle} (SATU-SATUNYA penulis `status`, `signed_scan_path`,
 * `purchase_order_items.active_asset_id`, `assets.active_purchase_order_id`, dan event transisi). `signed_scan_path`
 * (6.6a) diisi SEKALI saat Terbit di dalam `unlocking()` dan tidak pernah berubah lagi, juga di dalam `unlocking()` (ST-P5).
 * Yang dijaga di event model: `tenant_id`, `po_type`, `po_number`, `number_year`, `number_sequence`
 * tidak pernah berubah; `status` dan `revision` hanya berubah di dalam {@see self::unlocking()};
 * begitu status asli bukan Draft ("Terbit membeku", G-195) SETIAP kolom yang berubah harus sedang
 * dibuka oleh {@see self::unlocking()}; hapus ditolak (PO dibatalkan, bukan dihapus). Update/hapus
 * massal ditolak {@see PurchaseOrderBuilder}. Yang tetap lolos: `saveQuietly`/`withoutEvents`,
 * `DB::table()`, dan `truncate`; ditutup lewat review.
 *
 * `tenant_id` diisi dari konteks oleh `BelongsToTenant`. Mitra bersama seluruh tenant (tanpa `tenant_id`),
 * jadi tidak ada yang dicocokkan; tenant aset dicocokkan di {@see PurchaseOrderItem}. Status awal wajib
 * Draft kecuali sedang dibuka {@see self::unlocking()} (hanya jalur uji peta transisi).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $po_number `SY/PO/R/0001/2026` (G-194)
 * @property PurchaseOrderType $po_type beku sejak Draft disimpan
 * @property int $number_year tahun WIB saat Draft dibuat
 * @property int $number_sequence 1..9999
 * @property string|null $subject Perihal lembar (maks 150; wajib di form dan penulis, nullable untuk PO lama; 6.6c, Q-2); beku sejak Terbit
 * @property CarbonImmutable|null $planned_start_date Rencana Pengerjaan mulai (6.6c, Q-3); berpasangan dengan selesai; payload memakai `->toDateString()`
 * @property CarbonImmutable|null $planned_end_date Rencana Pengerjaan selesai (>= mulai); beku sejak Terbit
 * @property string $mitra_id
 * @property PurchaseOrderStatus $status hanya berubah di `unlocking()` oleh PurchaseOrderLifecycle
 * @property string|null $problem_description wajib untuk Insidental
 * @property string|null $note
 * @property string|null $offer_path berkas penawaran final di disk privat (Insidental, K-5 a)
 * @property string|null $signed_scan_path scan PO bertanda tangan (6.6a, DA-2); diisi SEKALI saat Terbit oleh PurchaseOrderLifecycle, tidak pernah diganti (Q4)
 * @property CarbonImmutable|null $confirmation_issued_at waktu Draft Konfirmasi diterbitkan (6.11a, Q-G2 = A); isi-sekali oleh PurchaseOrderLifecycle::issueConfirmation(); hanya PO Selesai
 * @property string|null $confirmation_issued_by pengguna penerbit Draft Konfirmasi (kunci asing `po_confirmation_issued_by_foreign`); isi-sekali
 * @property string|null $confirmation_me_name nama petugas M&E yang diketik penerbit (wajib, maks 100); isi-sekali
 * @property string|null $confirmation_scan_path scan Draft Konfirmasi bertanda tangan (6.11a, Q-G3 = A); diisi SEKALI saat Ditutup, tidak pernah diganti
 * @property int $revision naik pada setiap penulisan Draft dan setiap transisi (dasar `expected_revision`)
 * @property string $created_by
 * @property string|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Partner $mitra
 * @property-read Collection<int, PurchaseOrderItem> $items
 * @property-read Collection<int, PurchaseOrderStatusEvent> $statusEvents
 * @property-read Collection<int, WorkSession> $workSessions Sesi Kerja Vendor (ADR-0013, 6.7a); ditulis hanya WorkSessionManager
 * @property-read Collection<int, PurchaseOrderPayment> $payments Pembayaran dan pembatalannya (6.11c); ditulis hanya PurchaseOrderPaymentRecorder
 * @property-read User $creator
 */
#[Fillable([
    'po_number', 'po_type', 'number_year', 'number_sequence', 'subject', 'planned_start_date', 'planned_end_date',
    'mitra_id', 'status', 'problem_description', 'note', 'offer_path', 'created_by', 'updated_by',
])]
class PurchaseOrder extends Model
{
    /** @use HasFactory<PurchaseOrderFactory> */
    use BelongsToTenant, HasFactory, HasUuids;

    protected $table = 'purchase_orders';

    /**
     * Kolom yang tidak pernah berubah sesudah PO dibuat.
     *
     * @var list<string>
     */
    public const IMMUTABLE_COLUMNS = ['tenant_id', 'po_type', 'po_number', 'number_year', 'number_sequence'];

    /**
     * Kolom Draft Konfirmasi (6.11a, FR-14): ISI-SEKALI seperti `signed_scan_path`, ditulis hanya oleh
     * {@see PurchaseOrderLifecycle} di dalam {@see self::unlocking()}; nilai yang sudah terisi tidak pernah berubah lagi.
     *
     * @var list<string>
     */
    public const CONFIRMATION_COLUMNS = ['confirmation_issued_at', 'confirmation_issued_by', 'confirmation_me_name', 'confirmation_scan_path'];

    /**
     * Kolom terjaga: hanya berubah di dalam {@see self::unlocking()}.
     *
     * @var list<string>
     */
    public const GUARDED_COLUMNS = ['status', 'revision', 'signed_scan_path', ...self::CONFIRMATION_COLUMNS];

    /**
     * Kolom yang boleh dibuka {@see self::unlocking()}: kolom terjaga, plus `updated_by` yang ikut
     * berubah pada transisi PO yang sudah tidak Draft.
     *
     * @var list<string>
     */
    public const UNLOCKABLE_COLUMNS = ['status', 'revision', 'signed_scan_path', ...self::CONFIRMATION_COLUMNS, 'updated_by'];

    /**
     * Kolom terjaga yang sedang dibuka oleh penulis resmi.
     *
     * @var list<string>
     */
    protected static array $unlockedColumns = [];

    /**
     * Benar hanya selama {@see self::performUpdate()} berjalan untuk simpan instans model ini
     * (pola AssetLoan); satu-satunya pengecualian {@see PurchaseOrderBuilder::update()}.
     */
    protected static bool $performingUpdate = false;

    protected static function booted(): void
    {
        static::creating(function (PurchaseOrder $order): void {
            $status = $order->getAttribute('status');
            $status = $status instanceof PurchaseOrderStatus ? $status : (is_string($status) ? PurchaseOrderStatus::tryFrom($status) : null);

            if ($status === null) {
                throw PurchaseOrderException::statusMissing();
            }

            if ($status !== PurchaseOrderStatus::Draft && ! self::isUnlocked('status')) {
                throw PurchaseOrderException::guardedColumn('status');
            }

            foreach (['signed_scan_path', ...self::CONFIRMATION_COLUMNS] as $column) {
                if ($order->getAttribute($column) !== null && ! self::isUnlocked($column)) {
                    throw PurchaseOrderException::guardedColumn($column);
                }
            }
        });

        static::updating(function (PurchaseOrder $order): void {
            $changed = array_values(array_diff(array_keys($order->getDirty()), ['updated_at']));

            foreach ($changed as $column) {
                if (in_array($column, self::IMMUTABLE_COLUMNS, true)) {
                    throw PurchaseOrderException::definitionImmutable($column);
                }
            }

            foreach ($changed as $column) {
                if (in_array($column, self::GUARDED_COLUMNS, true) && ! self::isUnlocked($column)) {
                    throw PurchaseOrderException::guardedColumn($column);
                }
            }

            // Berkas ber-TTD diisi SEKALI (ST-P5, Q4): nilai asli yang sudah terisi tidak berubah, juga di dalam unlocking().
            if (in_array('signed_scan_path', $changed, true) && $order->getRawOriginal('signed_scan_path') !== null) {
                throw PurchaseOrderException::signedScanAlreadySet((string) $order->getKey());
            }

            // Kolom Draft Konfirmasi juga isi-sekali (6.11a, Q-G3 = A): nilai asli yang sudah terisi tidak berubah, juga di dalam unlocking().
            foreach (self::CONFIRMATION_COLUMNS as $column) {
                if (in_array($column, $changed, true) && $order->getRawOriginal($column) !== null) {
                    throw PurchaseOrderException::confirmationColumnAlreadySet((string) $order->getKey(), $column);
                }
            }

            // "Terbit membeku" (G-195): sesudah Draft, hanya penulis resmi yang membuka kolomnya.
            if ($order->getRawOriginal('status') !== PurchaseOrderStatus::Draft->value) {
                foreach ($changed as $column) {
                    if (! self::isUnlocked($column)) {
                        throw PurchaseOrderException::frozenAfterDraft((string) $order->getKey());
                    }
                }
            }
        });

        // PO tidak dihapus (BR-20); dibatalkan lewat PurchaseOrderLifecycle.
        static::deleting(function (): void {
            throw PurchaseOrderException::cannotDelete();
        });
    }

    /**
     * Membuka kolom terjaga selama `$callback` berjalan. Hanya untuk {@see PurchaseOrderWriter}
     * (revisi) dan {@see PurchaseOrderLifecycle} (status, revisi, pengubah); aman dipakai berlapis
     * dan saat pengecualian (dipulihkan di `finally`).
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
            if (! in_array($column, self::UNLOCKABLE_COLUMNS, true)) {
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

    /**
     * Apakah UPDATE yang sedang berjalan berasal dari simpan instans model.
     */
    public static function isPerformingUpdate(): bool
    {
        return self::$performingUpdate;
    }

    /**
     * @param  Builder  $query
     * @return PurchaseOrderBuilder<PurchaseOrder>
     */
    public function newEloquentBuilder($query): PurchaseOrderBuilder
    {
        return new PurchaseOrderBuilder($query);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'po_type' => PurchaseOrderType::class,
            'status' => PurchaseOrderStatus::class,
            'number_year' => 'integer',
            'number_sequence' => 'integer',
            'revision' => 'integer',
            'planned_start_date' => 'immutable_date',
            'planned_end_date' => 'immutable_date',
            'confirmation_issued_at' => 'immutable_datetime',
        ];
    }

    /**
     * Mitra tetap terbaca walau kelak dibuang (relasi `withTrashed`); tabel Mitra bersama seluruh tenant.
     *
     * @return BelongsTo<Partner, $this>
     */
    public function mitra(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'mitra_id')->withTrashed();
    }

    /**
     * Baris aset PO, urut tambah (id UUIDv7 berurutan waktu).
     *
     * @return HasMany<PurchaseOrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class)->orderBy('id');
    }

    /**
     * Jejak status, terbaru di atas.
     *
     * @return HasMany<PurchaseOrderStatusEvent, $this>
     */
    public function statusEvents(): HasMany
    {
        return $this->hasMany(PurchaseOrderStatusEvent::class)->latest('created_at')->latest('id');
    }

    /**
     * Sesi Kerja Vendor milik PO ini (ADR-0013, 6.7a), semua keadaan. Hanya untuk dibaca; ditulis WorkSessionManager.
     *
     * @return HasMany<WorkSession, $this>
     */
    public function workSessions(): HasMany
    {
        return $this->hasMany(WorkSession::class)->latest('created_at')->latest('id');
    }

    /**
     * Usulan status vendor milik PO ini (6.9b-2), semua keputusan. HANYA untuk dibaca: ditulis hanya `VendorWorkRecorder` (membuat)
     * dan `VendorProposalDecider` (memutuskan); jangan mengunci lewat relasi ini (gap lock, K16).
     *
     * @return HasMany<VendorStatusProposal, $this>
     */
    public function statusProposals(): HasMany
    {
        return $this->hasMany(VendorStatusProposal::class);
    }

    /**
     * Baris pembayaran PO (pembayaran dan pembatalan, 6.11c), semua keadaan. HANYA untuk dibaca: ditulis hanya
     * `PurchaseOrderPaymentRecorder` (penjaga K28); menulis lewat relasi ini dilarang dan jangan mengunci lewat relasi ini.
     *
     * @return HasMany<PurchaseOrderPayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(PurchaseOrderPayment::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function confirmationIssuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmation_issued_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
