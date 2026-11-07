<?php

namespace App\Models;

use App\Enums\WorkSessionCloseReason;
use App\Exceptions\WorkSessionException;
use App\Models\Builders\WorkSessionBuilder;
use App\Models\Concerns\BelongsToTenant;
use App\Support\WorkSessions\WorkSessionManager;
use App\Support\WorkSessions\WorkSessionTiming;
use Carbon\CarbonImmutable;
use Closure;
use Database\Factories\WorkSessionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder;

/**
 * Sesi Kerja Vendor (ADR-0013, AD-12, BR-39..BR-47, G-198..G-202, C39), checkpoint 6.7a. Vendor tidak punya akun;
 * aksesnya = sesi ini, dibuka petugas pada PO Terbit/Dalam Pengerjaan. Token melekat pada sesi, bukan PO; hanya sidik
 * SHA-256-nya (`token_hash`) yang tersimpan, tidak pernah teksnya. "Dibuka" = `created_at`.
 *
 * SATU-SATUNYA penulisnya {@see WorkSessionManager}. Yang dijaga di event model: kolom definisi (`tenant_id`,
 * `purchase_order_id`, `spk_number`, `session_date`, `opened_by`, `created_at`) tidak pernah berubah; kolom terjaga
 * ({@see self::GUARDED_COLUMNS}) hanya berubah di dalam {@see self::unlocking()}; `first_work_at` diisi SEKALI
 * (null -> nilai); penutupan (`closed_at` + `closed_reason`, bersama, sekali) wajib mengosongkan slot
 * `open_purchase_order_id`, dan sesudah tertutup tidak ada kolom yang boleh berubah (sesi tidak dapat dibuka ulang,
 * BR-47); `token_hash` wajib 64 heksadesimal huruf kecil (teks token tidak pernah disimpan); hapus ditolak; update/hapus
 * massal ditolak {@see WorkSessionBuilder}. Yang tetap lolos: `saveQuietly`/`withoutEvents`, `DB::table()`, `truncate`;
 * ditutup lewat review dan penjaga statis penulis tunggal.
 *
 * `open_purchase_order_id` = slot "satu sesi terbuka per PO" (G-202): sama dengan `purchase_order_id` selama terbuka,
 * NULL sesudah ditutup; UNIQUE di database, TANPA kunci asing (pola `active_asset_id`). Keadaan batas 60 hari
 * DIHITUNG saat dibaca ({@see WorkSessionTiming}, `WorkSessionBuilder::open()/expired()`), jadi `closed_at` bisa kosong
 * pada sesi yang sudah lewat batas.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $purchase_order_id
 * @property string $spk_number
 * @property CarbonImmutable|null $session_date rencana tanggal kerja, informasi saja (DA-13-9)
 * @property string $token_hash (disembunyikan dari serialisasi) SHA-256 heksadesimal huruf kecil dari rahasia token (ADR-0013 butir 4)
 * @property CarbonImmutable $token_issued_at
 * @property string $token_issued_by
 * @property string $opened_by
 * @property CarbonImmutable|null $first_work_at diisi SEKALI saat pengerjaan pertama (6.8)
 * @property string|null $open_purchase_order_id slot satu sesi terbuka per PO; null sesudah ditutup
 * @property CarbonImmutable|null $closed_at
 * @property WorkSessionCloseReason|null $closed_reason
 * @property string|null $closed_by pelaku penutupan: petugas, atau pembatal PO (Q-1 = A); null untuk otomatis/dikirim
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read PurchaseOrder $purchaseOrder
 * @property-read Collection<int, WorkSessionEvent> $events
 */
#[Fillable([
    'purchase_order_id', 'spk_number', 'session_date', 'token_hash', 'token_issued_at', 'token_issued_by', 'opened_by',
    'open_purchase_order_id',
])]
class WorkSession extends Model
{
    /** @use HasFactory<WorkSessionFactory> */
    use BelongsToTenant, HasFactory, HasUuids;

    protected $table = 'work_sessions';

    /**
     * Sidik token tidak pernah ikut serialisasi (`toArray`/`toJson`/prop Inertia): payload memakai daftar putih, ini lapis kedua.
     *
     * @var list<string>
     */
    protected $hidden = ['token_hash'];

    /**
     * Kolom yang tidak pernah berubah sesudah sesi dibuat.
     *
     * @var list<string>
     */
    public const IMMUTABLE_COLUMNS = ['tenant_id', 'purchase_order_id', 'spk_number', 'session_date', 'opened_by', 'created_at'];

    /**
     * Kolom terjaga: hanya berubah di dalam {@see self::unlocking()}.
     *
     * @var list<string>
     */
    public const GUARDED_COLUMNS = [
        'token_hash', 'token_issued_at', 'token_issued_by', 'first_work_at', 'open_purchase_order_id',
        'closed_at', 'closed_reason', 'closed_by',
    ];

    /**
     * Kolom terjaga yang sedang dibuka oleh penulis resmi.
     *
     * @var list<string>
     */
    protected static array $unlockedColumns = [];

    /**
     * Benar hanya selama {@see self::performUpdate()} berjalan untuk simpan instans model ini (pola AssetLoan);
     * satu-satunya pengecualian {@see WorkSessionBuilder::update()}.
     */
    protected static bool $performingUpdate = false;

    protected static function booted(): void
    {
        // Berjalan sesudah BelongsToTenant mengisi `tenant_id`. Tenant PO hanya DIBANDINGKAN, tidak pernah diadopsi.
        static::creating(function (WorkSession $session): void {
            if (! is_string($session->getAttribute('token_hash')) || preg_match('/\A[0-9a-f]{64}\z/', $session->getAttribute('token_hash')) !== 1) {
                throw WorkSessionException::tokenHashInvalid();
            }

            if ($session->getAttribute('open_purchase_order_id') !== $session->getAttribute('purchase_order_id')) {
                throw WorkSessionException::slotInvalid();
            }

            if ($session->getAttribute('closed_at') !== null || $session->getAttribute('closed_reason') !== null || $session->getAttribute('closed_by') !== null) {
                throw WorkSessionException::closeIncomplete();
            }

            $orderTenantId = PurchaseOrder::query()->withoutGlobalScopes()->whereKey($session->getAttribute('purchase_order_id'))->value('tenant_id');

            if ($orderTenantId !== null && $session->getAttribute('tenant_id') !== $orderTenantId) {
                throw WorkSessionException::tenantMismatch();
            }
        });

        static::updating(function (WorkSession $session): void {
            $changed = array_values(array_diff(array_keys($session->getDirty()), ['updated_at']));

            foreach ($changed as $column) {
                if (in_array($column, self::IMMUTABLE_COLUMNS, true)) {
                    throw WorkSessionException::definitionImmutable($column);
                }
            }

            foreach ($changed as $column) {
                if (! self::isUnlocked($column)) {
                    throw WorkSessionException::guardedColumn($column);
                }
            }

            if ($changed === []) {
                throw WorkSessionException::guardedColumn('updated_at');
            }

            // Penutupan bersifat akhir: sesudah tertutup tidak ada kolom yang boleh berubah (BR-47).
            if ($session->getOriginal('closed_at') !== null) {
                throw WorkSessionException::alreadyClosed();
            }

            if (in_array('first_work_at', $changed, true) && $session->getOriginal('first_work_at') !== null) {
                throw WorkSessionException::alreadyStarted();
            }

            if (in_array('token_hash', $changed, true) && preg_match('/\A[0-9a-f]{64}\z/', (string) $session->getAttribute('token_hash')) !== 1) {
                throw WorkSessionException::tokenHashInvalid();
            }

            $closing = array_intersect(['closed_at', 'closed_reason'], $changed) !== [];
            $slotChanged = in_array('open_purchase_order_id', $changed, true);

            if ($closing && (! in_array('closed_at', $changed, true) || ! in_array('closed_reason', $changed, true)
                || $session->getAttribute('closed_at') === null || $session->getAttribute('closed_reason') === null
                || $session->getAttribute('open_purchase_order_id') !== null)) {
                throw WorkSessionException::closeIncomplete();
            }

            // Slot hanya berubah menjadi kosong, dan hanya bersama penutupan.
            if ($slotChanged && (! $closing || $session->getAttribute('open_purchase_order_id') !== null)) {
                throw WorkSessionException::slotInvalid();
            }

            if (in_array('closed_by', $changed, true) && ! $closing) {
                throw WorkSessionException::closeIncomplete();
            }
        });

        // Sesi ditutup, tidak dihapus (BR-47).
        static::deleting(function (): void {
            throw WorkSessionException::cannotDelete();
        });
    }

    /**
     * Membuka kolom terjaga selama `$callback` berjalan. Hanya untuk {@see WorkSessionManager}. Aman berlapis dan
     * saat pengecualian: keadaan terkunci dipulihkan di `finally`.
     *
     * @template TReturn
     *
     * @param  list<string>  $columns
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     *
     * @throws WorkSessionException
     */
    public static function unlocking(array $columns, Closure $callback): mixed
    {
        foreach ($columns as $column) {
            if (! in_array($column, self::GUARDED_COLUMNS, true)) {
                throw WorkSessionException::unknownUnlockColumn($column);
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
     * Apakah kolom terjaga sedang dibuka oleh penulis resmi.
     */
    public static function isUnlocked(string $column): bool
    {
        return in_array($column, self::$unlockedColumns, true);
    }

    /**
     * @param  Builder  $query
     * @return WorkSessionBuilder<WorkSession>
     */
    public function newEloquentBuilder($query): WorkSessionBuilder
    {
        return new WorkSessionBuilder($query);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'session_date' => 'immutable_date',
            'token_issued_at' => 'immutable_datetime',
            'first_work_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
            'closed_reason' => WorkSessionCloseReason::class,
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
     * @return HasMany<WorkSessionEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(WorkSessionEvent::class);
    }
}
