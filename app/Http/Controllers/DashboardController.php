<?php

namespace App\Http\Controllers;

use App\Contracts\Dashboard\DashboardDataProvider;
use App\Http\Middleware\HandleInertiaRequests;
use App\Support\Dashboard\DashboardComposer;
use App\Support\Dashboard\FixtureDashboardProvider;
use App\Support\Menu\MenuBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

/**
 * SCR-B01 — Dashboard Tenant Aktif (FR-18, checkpoint 2.11). Susunan blok per
 * role diputuskan {@see DashboardComposer}; kontroler ini hanya
 * menerjemahkannya jadi props Inertia -- Level 1 dikirim langsung (kecil,
 * lintas-sumber, harus tampil seketika), Level 2/3 lewat `Inertia::defer()`
 * satu per kunci blok (ST-P1: "loading per blok agar blok cepat tidak
 * menunggu blok lambat") -- dan HANYA untuk kunci yang benar-benar ada di
 * komposisi role ini, supaya role yang tidak berwenang atas suatu blok tidak
 * pernah memicu panggilan providernya sama sekali.
 *
 * Dua pita warning (periode audit berjalan, perpindahan antar tenant
 * Tertahan) dikirim tenant-wide, tidak digating role -- BR-175 mewajibkan
 * status Tertahan tampil di dashboard kedua tenant tanpa syarat role, dan
 * periode audit adalah info tenant, bukan operasional satu role saja
 * (keputusan eksplisit user, bukan diatur `DASHBOARD_BLOCK_MAPPING.md` yang
 * tidak menyebut pita ini sama sekali).
 *
 * Nama rute tautan "lihat semua" di bawah adalah **perkiraan** mengikuti
 * konvensi yang sudah berjalan (pola sama {@see MenuBuilder}) --
 * `Route::has()` menahannya sendiri sampai modul itu benar-benar dibangun,
 * jadi blok tetap tampil (data tanpa tautan), tidak pernah menuju 404.
 *
 * `usingFixtureData` dihitung ulang di sini, bukan diwarisi dari prop
 * `dashboard.usingFixtureData` milik {@see HandleInertiaRequests}
 * (checkpoint 2.10) -- Inertia menggabung prop bersama dengan prop halaman
 * secara dangkal (`array_merge` tingkat atas), jadi prop halaman ini
 * (kuncinya sama-sama `dashboard`) akan MENIMPA seluruhnya, bukan menyatu.
 * Menghitungnya sendiri di sini menghindari bug halaman dashboard justru
 * kehilangan penanda fixture-nya sendiri.
 */
class DashboardController extends Controller
{
    /**
     * Peminjaman aktif dan pita Tertahan menuju rute masa depan (`loans.index` sejak 5.4b,
     * `transfer-ledger.index` di 5.5); yang belum ada tersembunyi lewat `Route::has()` sampai
     * layarnya ada. `movements.index` (Riwayat Pemindahan, 5.1b) BUKAN tujuannya.
     *
     * @var array<string, string>
     */
    private const DETAIL_ROUTES = [
        'action_queue' => 'tasks.index',
        'stock_opname_progress' => 'audits.index',
        'active_loans' => 'loans.index',
        'asset_statistics' => 'assets.index',
        'asset_counts' => 'assets.index',
        'child_item_due_dates' => 'assets.index',
        'room_characteristics' => 'locations.index',
        'procurement_status' => 'purchase-orders.index',
        'maintenance_queue' => 'maintenance.recommendations.index',
        'notifications' => 'notifications.index',
        'tertahan_banner' => 'transfer-ledger.index',
    ];

    public function __construct(
        protected DashboardComposer $composer,
        protected DashboardDataProvider $provider,
    ) {}

    public function index(Request $request): Response
    {
        $role = $this->composer->role($request->user());
        $level2Keys = $this->composer->level2Blocks($role);
        $level3Keys = $this->composer->level3Blocks($role);
        $blockKeys = array_values(array_unique([...$level2Keys, ...$level3Keys]));

        $opnameProgress = $this->provider->stockOpnameProgress();
        $pendingTransfers = $this->provider->pendingTenantTransfers();

        $level1 = $this->composer->level1($role);

        // "Lihat semua N pekerjaan" cuma menuju SCR-B02 Tugas Saya bagi role
        // yang SCR-B02 memang dirender untuknya (Blueprint AC-09) -- Romo
        // juga punya antrian gabungan (kind 'queue') tapi tidak masuk daftar
        // itu, jadi sengaja tanpa tautan.
        if ($level1['kind'] === 'queue' && in_array($role, ['inventaris', 'admin', 'sarpras'], true)) {
            $level1['detailHref'] = $this->detailHref('action_queue');
        }

        return Inertia::render('dashboard', [
            'dashboard' => [
                'role' => $role,
                'usingFixtureData' => $this->provider instanceof FixtureDashboardProvider,
                'level1' => $level1,
                'level2Blocks' => $level2Keys,
                'level3Blocks' => $level3Keys,
                'banners' => [
                    'auditPeriod' => $opnameProgress['rooms_audited'] < $opnameProgress['rooms_total'] ? [
                        'roomsAudited' => $opnameProgress['rooms_audited'],
                        'roomsTotal' => $opnameProgress['rooms_total'],
                    ] : null,
                    'pendingTenantTransfers' => $pendingTransfers === [] ? null : [
                        'count' => count($pendingTransfers),
                        'href' => $this->detailHref('tertahan_banner', ['status' => 'tertahan']),
                    ],
                ],
                'blocks' => $this->deferredBlocks($blockKeys),
            ],
        ]);
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    private function deferredBlocks(array $keys): array
    {
        $blocks = [];

        foreach ($keys as $key) {
            // Group per kunci blok (bukan grup default bersama) -- deferred
            // prop di grup yang sama ditagih Inertia dalam SATU permintaan
            // partial reload dan baru kembali setelah SEMUANYA siap, yang
            // justru membuat blok cepat menunggu blok lambat (kebalikan
            // ST-P1). Grup terpisah membuat tiap blok jadi permintaan
            // tersendiri yang benar-benar berjalan lepas satu sama lain.
            $blocks[$key] = Inertia::defer(fn () => [
                'data' => $this->resolveBlock($key),
                'detailHref' => $this->detailHref($key),
            ], group: $key);
        }

        return $blocks;
    }

    /**
     * @return array<int|string, mixed>
     */
    private function resolveBlock(string $key): array
    {
        return match ($key) {
            'value' => $this->provider->assetValueSummary(),
            'depreciation' => [
                'book' => $this->provider->annualBookDepreciation(),
                'tax' => $this->provider->taxDepreciationTrack(),
            ],
            'maintenance_expense' => $this->provider->maintenanceExpenseSummary(),
            'report_shortcuts' => $this->resolveReportShortcuts(),
            'procurement_status' => $this->provider->procurementQueue()['active_by_status'],
            'stock_opname_progress' => $this->provider->stockOpnameProgress(),
            'child_item_due_dates' => $this->provider->childItemDueDates(),
            'active_loans' => $this->provider->activeLoans(),
            'asset_statistics' => $this->provider->assetStatistics(),
            'asset_counts' => $this->provider->assetCounts(),
            'room_characteristics' => $this->provider->roomCharacteristicsNeedingAttention(),
            'maintenance_queue' => $this->provider->maintenanceQueue(),
            default => [],
        };
    }

    /**
     * Pintasan laporan (FR-19, Bendahara) -- tautan per baris, bukan satu
     * tautan blok, karena tiap pintasan menuju laporan berbeda.
     *
     * @return list<array{key: string, label: string, href: string|null}>
     */
    private function resolveReportShortcuts(): array
    {
        return array_map(function (array $shortcut): array {
            $routeName = "reports.{$shortcut['key']}";

            return [
                'key' => $shortcut['key'],
                'label' => $shortcut['label'],
                'href' => Route::has($routeName) ? route($routeName, absolute: false) : null,
            ];
        }, $this->provider->reportShortcuts());
    }

    /**
     * @param  array<string, string>  $query
     */
    private function detailHref(string $blockKey, array $query = []): ?string
    {
        $routeName = self::DETAIL_ROUTES[$blockKey] ?? null;

        if ($routeName === null || ! Route::has($routeName)) {
            return null;
        }

        return route($routeName, $query, absolute: false);
    }
}
