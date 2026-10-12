<?php

namespace App\Models;

use App\Enums\InterTenantTransferStatus;
use App\Enums\InterTenantTransferType;
use App\Exceptions\InterTenantTransferException;
use App\Models\Builders\InterTenantTransferBuilder;
use App\Models\Concerns\InvolvesTwoTenants;
use App\Support\Transfers\InterTenantTransferLedger;
use App\Support\Transfers\TransferLedgerState;
use Closure;
use Database\Factories\InterTenantTransferFactory;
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
 * Catatan Buku Perpindahan Antar Tenant (BR-175, DD-50, ADR-0012, G-152..G-161),
 * checkpoint 5.5a. Transaksi DUA SISI: satu baris menyangkut tenant asal
 * (`from_tenant_id`) dan tenant tujuan (`to_tenant_id`), terlihat oleh keduanya lewat
 * {@see Scopes\TransferLedgerSideScope} (lewat trait {@see InvolvesTwoTenants}). Bukan
 * data induk bersama: satu-satunya penulis adalah {@see InterTenantTransferLedger}.
 *
 * Jenis pertama yang hidup: Pinjam (peminjaman ke Peminjam "Internal"). Hibah menyusul
 * di 5.6a/5.6b. Ruangan disimpan sebagai teks cuplikan saat kejadian. "Tertahan"
 * tampilan turunan ({@see TransferLedgerState}), bukan status.
 *
 * Penjaga: kolom identitas tidak pernah berubah (BR-20); kolom proses
 * ({@see self::PROCESS_COLUMNS}) hanya berubah di dalam {@see self::unlocking()};
 * hapus ditolak; update/hapus massal ditolak seluruhnya oleh
 * {@see InterTenantTransferBuilder}. Yang tetap lolos: `saveQuietly`/`withoutEvents`,
 * `DB::table()`, dan `truncate`; ditutup lewat review. `from_tenant_id <> to_tenant_id`
 * ditegakkan di event `creating` (trait), BUKAN CHECK database (hasil percobaan 5.5a).
 *
 * Relasi {@see self::fromAsset()}, {@see self::toAsset()}, dan {@see self::loan()}
 * menunjuk model ber-`TenantScope`: hanya terbaca di sisi pemilik asetnya dan menghasilkan
 * null di sisi lawan. JANGAN dipakai membangun payload sisi tujuan (G-159, BR-145).
 *
 * @property string $id
 * @property string $transfer_number
 * @property InterTenantTransferType $type
 * @property InterTenantTransferStatus $status selalu sama dengan langkah terakhir
 * @property string $from_tenant_id
 * @property string $to_tenant_id
 * @property string $from_asset_id
 * @property string|null $to_asset_id
 * @property string|null $to_draft_id tanpa kunci asing (G-155)
 * @property string|null $asset_loan_id
 * @property string $from_asset_number
 * @property string|null $to_asset_number
 * @property string $from_room_text teks cuplikan saat kejadian
 * @property string|null $to_room_text kosong untuk Pinjam
 * @property string $item_description
 * @property string|null $note
 * @property string $created_by
 * @property Carbon|null $backfilled_at terisi hanya untuk baris hasil isi mundur
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Tenant $fromTenant
 * @property-read Tenant $toTenant
 * @property-read Asset|null $fromAsset
 * @property-read Asset|null $toAsset
 * @property-read AssetLoan|null $loan
 * @property-read User $creator
 * @property-read Collection<int, InterTenantTransferStep> $steps
 */
#[Fillable([
    'transfer_number', 'type', 'status', 'from_tenant_id', 'to_tenant_id', 'from_asset_id', 'to_asset_id',
    'to_draft_id', 'asset_loan_id', 'from_asset_number', 'to_asset_number', 'from_room_text', 'to_room_text',
    'item_description', 'note', 'created_by', 'backfilled_at',
])]
class InterTenantTransfer extends Model
{
    /** @use HasFactory<InterTenantTransferFactory> */
    use HasFactory, HasUuids, InvolvesTwoTenants;

    protected $table = 'inter_tenant_transfers';

    /**
     * Peringkat langkah untuk ORDER BY; salinan literal dari InterTenantTransferStatus::sequenceRank().
     */
    public const STEP_RANK_SQL = "case step when 'diajukan' then 1 when 'berjalan' then 2 when 'dikembalikan' then 3 when 'ditutup_di_asal' then 4 when 'terbit_di_tujuan' then 5 when 'selesai' then 6 else 99 end";

    /**
     * Kolom yang berubah sepanjang hidup catatan; hanya di dalam {@see self::unlocking()}.
     * Semua kolom lain (identitas) tidak pernah berubah setelah dicatat.
     *
     * @var list<string>
     */
    public const PROCESS_COLUMNS = ['status', 'to_asset_id', 'to_asset_number', 'to_draft_id', 'to_room_text'];

    /**
     * @var list<string>
     */
    protected static array $unlockedColumns = [];

    /**
     * Benar hanya selama {@see self::performUpdate()} berjalan untuk simpan instans.
     * Satu-satunya pengecualian {@see InterTenantTransferBuilder::update()} (pola
     * `AssetLoan`): update massal di luar simpan instans ditolak, juga di dalam
     * closure `unlocking()`.
     */
    protected static bool $performingUpdate = false;

    protected static function booted(): void
    {
        static::updating(function (InterTenantTransfer $transfer): void {
            $changed = array_values(array_diff(array_keys($transfer->getDirty()), ['updated_at']));

            foreach ($changed as $column) {
                if (! in_array($column, self::PROCESS_COLUMNS, true)) {
                    throw InterTenantTransferException::identityImmutable($column);
                }
            }

            foreach ($changed as $column) {
                if (! self::isUnlocked($column)) {
                    throw InterTenantTransferException::guardedColumn($column);
                }
            }

            if ($changed === []) {
                throw InterTenantTransferException::noColumnChanged();
            }
        });

        // Catatan hanya-tambah (BR-20).
        static::deleting(function (): void {
            throw InterTenantTransferException::cannotDelete();
        });
    }

    /**
     * Membuka kolom proses selama `$callback` berjalan. Hanya untuk
     * {@see InterTenantTransferLedger}. Aman berlapis dan saat pengecualian.
     *
     * @template TReturn
     *
     * @param  list<string>  $columns
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     *
     * @throws InterTenantTransferException
     */
    public static function unlocking(array $columns, Closure $callback): mixed
    {
        foreach ($columns as $column) {
            if (! in_array($column, self::PROCESS_COLUMNS, true)) {
                throw InterTenantTransferException::unknownUnlockColumn($column);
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
     * Apakah kolom proses sedang dibuka oleh penulis resmi.
     */
    public static function isUnlocked(string $column): bool
    {
        return in_array($column, self::$unlockedColumns, true);
    }

    /**
     * @param  Builder  $query
     * @return InterTenantTransferBuilder<InterTenantTransfer>
     */
    public function newEloquentBuilder($query): InterTenantTransferBuilder
    {
        return new InterTenantTransferBuilder($query);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => InterTenantTransferType::class,
            'status' => InterTenantTransferStatus::class,
            'backfilled_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<InterTenantTransferStep, $this>
     */
    public function steps(): HasMany
    {
        // Urutan stabil: cap waktu, lalu peringkat langkah (langkah berpasangan bercap waktu sama,
        // Diajukan harus sebelum Berjalan dan Dikembalikan sebelum Selesai). SQL peringkatnya literal
        // dan HARUS sama dengan InterTenantTransferStatus::sequenceRank(); test membandingkan keduanya.
        return $this->hasMany(InterTenantTransferStep::class)
            ->orderBy('occurred_at')
            ->orderByRaw(self::STEP_RANK_SQL)
            ->orderBy('id');
    }

    /**
     * Hanya terbaca di sisi asal (TenantScope); null di sisi tujuan. Bukan untuk payload.
     *
     * @return BelongsTo<Asset, $this>
     */
    public function fromAsset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'from_asset_id');
    }

    /**
     * Hanya terbaca di sisi tujuan (TenantScope); null di sisi asal. Bukan untuk payload.
     *
     * @return BelongsTo<Asset, $this>
     */
    public function toAsset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'to_asset_id');
    }

    /**
     * Hanya terbaca di sisi asal (TenantScope); null di sisi tujuan. Bukan untuk payload.
     *
     * @return BelongsTo<AssetLoan, $this>
     */
    public function loan(): BelongsTo
    {
        return $this->belongsTo(AssetLoan::class, 'asset_loan_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
