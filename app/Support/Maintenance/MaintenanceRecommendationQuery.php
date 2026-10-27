<?php

namespace App\Support\Maintenance;

use App\Models\Asset;
use App\Models\AssetMaintenanceSchedule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Pembacaan dua bagian rekomendasi Pemeliharaan Rutin (SCR-G01, checkpoint 6.4a, G-204, K-1 sampai K-3,
 * FR-12 Jalur A): "Bulan Berjalan" (tenggat hari ini sampai hari terakhir bulan WIB berjalan) dan
 * "Terlewat" (tenggat sebelum hari ini). HANYA-BACA: tanpa rute, tanpa penulis, tanpa kunci. Daftar
 * putih baris, rute, dan layar dibangun di 6.4b.
 *
 * Dibaca lewat `AssetMaintenanceSchedule::query()` (`TenantScope`, ADR-0001), jadi jadwal tenant lain
 * tidak pernah ikut; tanpa `DB::table()` dan tanpa `TenantContext::runWithout()`. Himpunan baris
 * ditentukan scope `AssetMaintenanceScheduleBuilder` ({@see AssetMaintenanceScheduleBuilder::recommendable()},
 * `dueInMonth()`, `overdue()`), kembaran {@see MaintenanceDueTiming}; jangan menulis saringan kedua di sini.
 * Aset yang tetap dipinjam tetap muncul; tanpa saringan lain. Urutan kedua bagian: tenggat terlama di
 * atas, lalu nomor aset, lalu id (urutan nomor aset lewat subkueri, tanpa join). Relasi dimuat sekali
 * untuk seluruh halaman (tanpa N+1).
 */
class MaintenanceRecommendationQuery
{
    public const PER_PAGE = 25;

    /**
     * Bagian "Bulan Berjalan" (Due + Upcoming), terurut. `$todayWib` (`Y-m-d`) dibekukan SEKALI per permintaan oleh pemanggil (6.4b) supaya kedua bagian memakai hari yang sama; bawaannya {@see MaintenanceDueTiming::todayWib()}.
     *
     * @return Builder<AssetMaintenanceSchedule>
     */
    public function dueThisMonth(?string $todayWib = null): Builder
    {
        return $this->ordered(
            AssetMaintenanceSchedule::query()->recommendable()->dueInMonth($todayWib ?? MaintenanceDueTiming::todayWib()),
        );
    }

    /**
     * Bagian "Terlewat" (tenggat sebelum hari ini), terurut. `$todayWib` seperti pada {@see self::dueThisMonth()}.
     *
     * @return Builder<AssetMaintenanceSchedule>
     */
    public function overdue(?string $todayWib = null): Builder
    {
        return $this->ordered(
            AssetMaintenanceSchedule::query()->recommendable()->overdue($todayWib ?? MaintenanceDueTiming::todayWib()),
        );
    }

    /**
     * Satu halaman satu bagian; `$part` dari {@see self::dueThisMonth()} atau {@see self::overdue()}.
     *
     * @param  Builder<AssetMaintenanceSchedule>  $part
     * @return LengthAwarePaginator<int, AssetMaintenanceSchedule>
     */
    public function paginate(Builder $part, int $page = 1, int $perPage = self::PER_PAGE, string $pageName = 'page'): LengthAwarePaginator
    {
        return $part->paginate($perPage, ['*'], $pageName, max(1, $page));
    }

    /**
     * Jumlah baris satu bagian, dari pembangun kueri yang SAMA dengan {@see self::paginate()}.
     *
     * @param  Builder<AssetMaintenanceSchedule>  $part
     */
    public function total(Builder $part): int
    {
        return (clone $part)->reorder()->count();
    }

    /**
     * @param  Builder<AssetMaintenanceSchedule>  $query
     * @return Builder<AssetMaintenanceSchedule>
     */
    protected function ordered(Builder $query): Builder
    {
        return $query
            ->with([
                'asset',
                'asset.item.category',
                'asset.category',
                'asset.location',
                'asset.status',
            ])
            ->orderBy('asset_maintenance_schedules.next_due_at')
            ->orderBy(
                Asset::query()->select('assets.asset_number')->whereColumn('assets.id', 'asset_maintenance_schedules.asset_id')->limit(1),
            )
            ->orderBy('asset_maintenance_schedules.id');
    }
}
