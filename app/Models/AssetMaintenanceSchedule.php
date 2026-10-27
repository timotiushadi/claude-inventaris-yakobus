<?php

namespace App\Models;

use App\Enums\IntervalBasis;
use App\Enums\IntervalType;
use App\Exceptions\MaintenanceScheduleException;
use App\Models\Builders\AssetMaintenanceScheduleBuilder;
use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Closure;
use Database\Factories\AssetMaintenanceScheduleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;

/**
 * Jadwal Pemeliharaan Aset (DD-47, BR-169, FR-12 Jalur A), checkpoint 6.2a:
 * paling banyak satu per aset (UNIQUE `asset_id`). Jadwal memuat interval,
 * jangkar, tenggat berikutnya (`next_due_at`), dan pemeliharaan terakhir
 * (`last_maintained_at`); TIDAK memuat Jenis Pekerjaan (keputusan pemilik
 * 25 Oktober 2026). Bukan tabel master dan bukan tabel hanya-tambah: jadwal
 * diubah di tempat dan dinonaktifkan lewat `is_active`.
 *
 * `is_active` bukan kolom terjaga; penulisnya tetap hanya `MaintenanceScheduleEditor`: `save()` (dari
 * pengguna) dan `deactivateForGrant()` (BA final hibah menonaktifkan jadwal aset asal, 6.2d, G-227).
 *
 * Yang dijaga di event `updating`: `asset_id` dan `tenant_id` tidak pernah berubah; `next_due_at`
 * dan `last_maintained_at` hanya boleh berubah di dalam {@see self::unlocking()},
 * yang hanya dipanggil penulis resminya (`MaintenanceScheduleEditor`: `save()` di 6.2
 * dan `applyMaintenance()` di 6.3a, dipanggil `MaintenanceRecorder`). Hapus permanen ditolak. Update/hapus massal
 * ditolak {@see AssetMaintenanceScheduleBuilder} dengan aturan kolom yang sama.
 * Yang tetap lolos: `saveQuietly`/`withoutEvents`, `DB::table()`, `truncate`,
 * dan jalur sisip pintas builder (`insert`, `insertOrIgnore`, `insertGetId`,
 * `insertUsing`, `updateOrInsert`); semuanya ditutup lewat review, bukan database. `tenant_id` diisi dari konteks oleh
 * `BelongsToTenant` lalu dicocokkan dengan tenant aset; tidak pernah mengadopsi
 * tenant aset (ADR-0001, G-203).
 *
 * Keadaan jatuh tempo TIDAK disimpan dan tidak dihitung di model ini (checkpoint 6.4a):
 * per baris HANYA {@see AppSupportMaintenanceMaintenanceDueTiming::evaluate()}, per kueri HANYA
 * scope {@see AssetMaintenanceScheduleBuilder::recommendable()}, `dueInMonth()`, dan `overdue()`;
 * jangan menulis rumus ketiga.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $asset_id
 * @property IntervalType $interval_type
 * @property int|null $interval_value 1 sampai 100; kosong untuk "sekali saja"
 * @property IntervalBasis|null $interval_basis kosong untuk "sekali saja"
 * @property int|null $anchor_day jangkar tanggal (1-31), penjabaran G-26
 * @property int|null $anchor_month jangkar tahunan (1-12)
 * @property CarbonImmutable|null $last_maintained_at
 * @property CarbonImmutable|null $next_due_at
 * @property bool $is_active
 * @property string|null $created_by
 * @property string|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Asset $asset
 */
#[Fillable([
    'asset_id', 'interval_type', 'interval_value', 'interval_basis', 'anchor_day', 'anchor_month',
    'last_maintained_at', 'next_due_at', 'is_active', 'created_by', 'updated_by',
])]
class AssetMaintenanceSchedule extends Model
{
    /** @use HasFactory<AssetMaintenanceScheduleFactory> */
    use BelongsToTenant, HasFactory, HasUuids;

    protected $table = 'asset_maintenance_schedules';

    /**
     * Kolom yang tidak boleh berubah sama sekali setelah baris dibuat (tenant ikut: baris tidak boleh pindah tenant, ADR-0001).
     *
     * @var list<string>
     */
    public const IMMUTABLE_COLUMNS = ['asset_id', 'tenant_id'];

    /**
     * Kolom yang hanya boleh berubah lewat penulis resmi.
     *
     * @var list<string>
     */
    public const GUARDED_COLUMNS = ['next_due_at', 'last_maintained_at'];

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
        static::creating(function (AssetMaintenanceSchedule $schedule): void {
            $assetTenantId = Asset::query()->withoutGlobalScopes()
                ->whereKey($schedule->getAttribute('asset_id'))->value('tenant_id');

            // asset_id tidak sah ditolak kunci asing
            if ($assetTenantId !== null && $schedule->getAttribute('tenant_id') !== $assetTenantId) {
                throw MaintenanceScheduleException::tenantMismatch();
            }
        });

        static::updating(function (AssetMaintenanceSchedule $schedule): void {
            foreach (self::IMMUTABLE_COLUMNS as $column) {
                if ($schedule->isDirty($column)) {
                    throw MaintenanceScheduleException::immutableColumn($column);
                }
            }

            foreach (self::GUARDED_COLUMNS as $column) {
                if ($schedule->isDirty($column) && ! self::isUnlocked($column)) {
                    throw MaintenanceScheduleException::guardedColumn($column);
                }
            }
        });

        // Jadwal dinonaktifkan lewat `is_active`, tidak dihapus.
        static::deleting(function (): void {
            throw MaintenanceScheduleException::cannotDelete();
        });
    }

    /**
     * Membuka kolom terjaga selama `$callback` berjalan.
     *
     * Hanya untuk penulis resmi: `MaintenanceScheduleEditor` (6.2: tenggat
     * pertama dan pemeliharaan terakhir yang diisi pengguna) dan pencatat
     * pemeliharaan (6.3). Kode lain tidak boleh memanggilnya. Hanya kolom di
     * {@see self::GUARDED_COLUMNS} yang bisa dibuka; `asset_id` tidak pernah.
     * Aman dipakai berlapis dan saat pengecualian: keadaan terkunci dipulihkan
     * di `finally`.
     *
     * @template TReturn
     *
     * @param  list<string>  $columns
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     *
     * @throws MaintenanceScheduleException
     */
    public static function unlocking(array $columns, Closure $callback): mixed
    {
        foreach ($columns as $column) {
            if (in_array($column, self::IMMUTABLE_COLUMNS, true)) {
                throw MaintenanceScheduleException::immutableColumn($column);
            }

            if (! in_array($column, self::GUARDED_COLUMNS, true)) {
                throw MaintenanceScheduleException::unknownUnlockColumn($column);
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
     * oleh {@see AssetMaintenanceScheduleBuilder}.
     */
    public static function isUnlocked(string $column): bool
    {
        return in_array($column, self::$unlockedColumns, true);
    }

    /**
     * @param  Builder  $query
     * @return AssetMaintenanceScheduleBuilder<AssetMaintenanceSchedule>
     */
    public function newEloquentBuilder($query): AssetMaintenanceScheduleBuilder
    {
        return new AssetMaintenanceScheduleBuilder($query);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'interval_type' => IntervalType::class,
            'interval_value' => 'integer',
            'interval_basis' => IntervalBasis::class,
            'anchor_day' => 'integer',
            'anchor_month' => 'integer',
            'last_maintained_at' => 'immutable_date',
            'next_due_at' => 'immutable_date',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Asset, $this>
     */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }
}
