<?php

namespace App\Models;

use App\Exceptions\AssetLoanException;
use App\Models\Builders\AssetLoanBuilder;
use App\Models\Concerns\BelongsToTenant;
use App\Support\Assets\AssetLoanRecorder;
use App\Support\Assets\AssetLoanReturner;
use Carbon\CarbonImmutable;
use Closure;
use Database\Factories\AssetLoanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;

/**
 * Peminjaman aset (BR-131..BR-135, BR-148, DD-29, G-85..G-87), checkpoint 5.4a.
 * Satu baris per peminjaman; "terbuka" selama `actual_return_date` kosong.
 * Keterlambatan tidak disimpan, dihitung saat dibaca dari `planned_return_date`
 * (G-85).
 *
 * Penulisnya dua: {@see AssetLoanRecorder} (membuat baris dan menyalakan
 * `assets.is_on_loan`) dan {@see AssetLoanReturner} (mengisi kolom pengembalian
 * SEKALI dan mematikan `is_on_loan`). Yang dijaga di event model: kolom definisi
 * tidak pernah berubah; kolom pengembalian ({@see self::RETURN_COLUMNS}) hanya
 * berubah di dalam {@see self::unlocking()} dan hanya selagi `actual_return_date`
 * masih kosong; pembaruan tanpa kolom pengembalian (termasuk `touch()`) dan hapus
 * ditolak. Update/hapus massal ditolak seluruhnya oleh {@see AssetLoanBuilder}.
 * Yang tetap lolos: `saveQuietly`/`withoutEvents`, `DB::table()`, dan `truncate`;
 * ditutup lewat review. `tenant_id` diisi dari konteks oleh `BelongsToTenant`
 * lalu dicocokkan dengan tenant aset dan tenant Peminjam; tidak pernah mengadopsi.
 *
 * `open_asset_id` adalah kolom turunan database (virtual) untuk UNIQUE "satu
 * pinjaman terbuka per aset". Hanya-baca: tidak di `#[Fillable]`, tidak di pabrik,
 * dan jangan disalin lewat `replicate()`/`forceFill()` (INSERT/UPDATE ke kolom
 * turunan gagal).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $asset_id
 * @property string $borrower_id
 * @property CarbonImmutable $loan_date
 * @property CarbonImmutable $planned_return_date
 * @property string|null $note
 * @property CarbonImmutable|null $actual_return_date kosong = peminjaman masih terbuka
 * @property string|null $returned_by_name nama orang yang mengembalikan
 * @property string|null $return_condition_note
 * @property string $created_by
 * @property string|null $returned_by pengguna yang mencatat pengembalian
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property string|null $open_asset_id hanya-baca, kolom turunan: asset_id selama terbuka, selain itu null
 * @property-read Asset $asset
 * @property-read Borrower $borrower
 * @property-read User $creator
 * @property-read User|null $returner
 */
#[Fillable([
    'asset_id', 'borrower_id', 'loan_date', 'planned_return_date', 'note', 'created_by',
])]
class AssetLoan extends Model
{
    /** @use HasFactory<AssetLoanFactory> */
    use BelongsToTenant, HasFactory, HasUuids;

    protected $table = 'asset_loans';

    /**
     * Kolom yang hanya diisi sekali oleh penutupan peminjaman.
     *
     * @var list<string>
     */
    public const RETURN_COLUMNS = ['actual_return_date', 'returned_by_name', 'return_condition_note', 'returned_by'];

    /**
     * Kolom pengembalian yang sedang dibuka oleh penulis resmi.
     *
     * @var list<string>
     */
    protected static array $unlockedColumns = [];

    /**
     * Benar hanya selama {@see self::performUpdate()} berjalan untuk simpan instans
     * model ini. Menyala sejak SEBELUM `parent::performUpdate()`, jadi juga selama
     * event `updating`, UPDATE satu baris, event `updated`, dan observer. Ini satu-satunya
     * pengecualian {@see AssetLoanBuilder::update()}, yang tetap menuntut setiap kolom
     * (selain `updated_at`) sedang dibuka `unlocking()`; update massal di luar simpan
     * instans ditolak, juga di dalam closure `unlocking()`. Celah: listener
     * `updating`/`updated` yang memanggil `update([])` atau `update` berisi hanya
     * `updated_at` lolos dan menyentuh `updated_at` semua baris; ditutup lewat review.
     */
    protected static bool $performingUpdate = false;

    protected static function booted(): void
    {
        // Berjalan sesudah BelongsToTenant mengisi `tenant_id` dari konteks. Tenant
        // aset dan Peminjam hanya MEMBANDINGKAN, tidak pernah diadopsi (ADR-0001);
        // keduanya dibaca tanpa scope karena baris tenant lain tidak terlihat scope.
        static::creating(function (AssetLoan $loan): void {
            if (array_key_exists('open_asset_id', $loan->getAttributes())) {
                throw AssetLoanException::generatedColumn('open_asset_id');
            }

            $tenantId = $loan->getAttribute('tenant_id');
            $assetTenantId = Asset::query()->withoutGlobalScopes()
                ->whereKey($loan->getAttribute('asset_id'))->value('tenant_id');
            $borrowerTenantId = Borrower::query()->withoutGlobalScopes()
                ->whereKey($loan->getAttribute('borrower_id'))->value('tenant_id');

            // id tidak sah ditolak kunci asing
            if (($assetTenantId !== null && $tenantId !== $assetTenantId)
                || ($borrowerTenantId !== null && $tenantId !== $borrowerTenantId)) {
                throw AssetLoanException::tenantMismatch();
            }
        });

        static::updating(function (AssetLoan $loan): void {
            $changed = array_values(array_diff(array_keys($loan->getDirty()), ['updated_at']));

            foreach ($changed as $column) {
                if (! in_array($column, self::RETURN_COLUMNS, true)) {
                    throw AssetLoanException::definitionImmutable($column);
                }
            }

            foreach ($changed as $column) {
                if (! self::isUnlocked($column)) {
                    throw AssetLoanException::guardedColumn($column);
                }
            }

            // Diisi SEKALI: baris tersimpan yang sudah tertutup tidak boleh diubah lagi.
            if ($loan->getOriginal('actual_return_date') !== null) {
                throw AssetLoanException::alreadyClosed();
            }

            if ($changed === []) {
                throw AssetLoanException::noReturnColumnChanged();
            }
        });

        // Catatan hanya-tambah (BR-20); pengembalian tidak menghapus baris.
        static::deleting(function (): void {
            throw AssetLoanException::cannotDelete();
        });
    }

    /**
     * Membuka kolom pengembalian selama `$callback` berjalan.
     *
     * Hanya untuk {@see AssetLoanReturner}. Hanya kolom di
     * {@see self::RETURN_COLUMNS} yang bisa dibuka; kolom definisi tidak pernah.
     * Aman dipakai berlapis dan saat pengecualian: keadaan terkunci dipulihkan di
     * `finally`.
     *
     * @template TReturn
     *
     * @param  list<string>  $columns
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     *
     * @throws AssetLoanException
     */
    public static function unlocking(array $columns, Closure $callback): mixed
    {
        foreach ($columns as $column) {
            if (! in_array($column, self::RETURN_COLUMNS, true)) {
                throw AssetLoanException::unknownUnlockColumn($column);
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
     * Apakah kolom pengembalian sedang dibuka oleh penulis resmi.
     */
    public static function isUnlocked(string $column): bool
    {
        return in_array($column, self::$unlockedColumns, true);
    }

    /**
     * @param  Builder  $query
     * @return AssetLoanBuilder<AssetLoan>
     */
    public function newEloquentBuilder($query): AssetLoanBuilder
    {
        return new AssetLoanBuilder($query);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'loan_date' => 'immutable_date',
            'planned_return_date' => 'immutable_date',
            'actual_return_date' => 'immutable_date',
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
     * Peminjam yang kelak dibuang tidak menghapus riwayat (G-73): tetap terbaca.
     *
     * @return BelongsTo<Borrower, $this>
     */
    public function borrower(): BelongsTo
    {
        return $this->belongsTo(Borrower::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function returner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'returned_by');
    }
}
