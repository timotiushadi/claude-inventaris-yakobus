<?php

namespace App\Support\Menu;

use App\Models\User;
use App\Support\Authorization\AbilityResolver;
use App\Support\MasterData\MasterDataCatalog;
use Illuminate\Support\Facades\Route;
use LogicException;

/**
 * Penyusun menu samping desktop (UI Blueprint §3, §4.1) dan drawer "Menu
 * Lainnya" mobile (§4.2) -- checkpoint 2.9, kelahiran yang sudah ditetapkan
 * ADR-0003 §"MenuBuilder lahir di checkpoint 2.9, bukan 2.4".
 *
 * Dua saringan berlaku bersamaan untuk tiap simpul (N-06, UI Blueprint §3):
 *
 * 1. **Kapabilitas** -- pengguna harus memegang kapabilitas lihat/tindakan
 *    simpul itu di tenant aktif (lewat {@see AbilityResolver}). `null` berarti
 *    simpul terbuka bagi siapa pun yang sudah masuk (Dashboard, Scan).
 * 2. **Rute sudah terdaftar** (`Route::has()`) -- proksi untuk "layarnya
 *    sudah dibangun". Sengaja dipilih dibanding flag manual: begitu
 *    checkpoint lain mendaftarkan rutenya, simpul otomatis terbuka tanpa
 *    menyentuh kelas ini lagi.
 *
 * Nama rute untuk grup yang belum dibangun (Aset, Scan, dst.) di bawah ini
 * adalah **perkiraan** mengikuti konvensi penamaan yang sudah berjalan
 * (`{modul}.index`) -- checkpoint yang membangun modul itu wajib menyesuaikan
 * baris ini bila nama rute sungguhannya berbeda. Sampai rute itu terdaftar,
 * `Route::has()` menahannya sendiri; tidak ada risiko menu menuju 404.
 *
 * Label diterjemahkan di sisi klien lewat `useTranslation()` (ADR-0010) --
 * kelas ini hanya mengirim `key` dan `href`.
 *
 * Anak menu (checkpoint 3.1, keputusan navigasi pemilik proyek): grup yang
 * punya katalog anak -- sementara ini hanya Master Data -- ikut membawa
 * `children`. Grup semacam itu muncul hanya bila minimal satu anak lolos
 * kedua saringan di atas; kapabilitas grupnya sendiri tidak ada, karena
 * turunan dari anak-anaknya. `href` grup menuju halaman pintu masuknya
 * (dirender `MenuTree` di menu samping desktop dan drawer ponsel; keduanya
 * bercabang, keputusan pemilik 19 Oktober 2026 menggantikan drawer datar).
 *
 * Grup Aset (checkpoint 4.2a) juga membawa `children`, tetapi dari daftar
 * tetap {@see self::ASSET_CHILDREN} mengikuti susunan UI Blueprint §3 (3.1
 * Daftar Aset, 3.2 Draft Aset, 3.4 Catat Aset Baru). Setiap anak lewat dua
 * saringan yang sama; grup muncul bila minimal satu anak lolos, dan `href`
 * grup menuju anak pertama yang lolos. Daftar Aset baru terbuka sendiri
 * begitu rute `assets.index` terdaftar di checkpoint 4.4.
 *
 * Grup Pemindahan (checkpoint 5.4b) memakai mekanisme yang sama lewat
 * {@see self::MOVEMENT_CHILDREN}: Riwayat Pemindahan dan Peminjaman Aktif.
 *
 * Grup Pemeliharaan (checkpoint 6.4b) juga lewat {@see self::MAINTENANCE_CHILDREN}: Rekomendasi Rutin.
 */
class MenuBuilder
{
    /**
     * Urutan dan isi persis mengikuti tiga belas grup UI Blueprint §3, plus
     * Dashboard dan Tugas Saya yang di sana berdiri di luar penomoran grup.
     *
     * `catalog` menandai grup yang anak menunya datang dari katalog layar
     * ({@see MasterDataCatalog}); grup itu tidak memakai `capability`.
     *
     * @var list<array{key: string, route: string, capability: string|null, catalog?: bool, children?: bool}>
     */
    private const GROUPS = [
        ['key' => 'dashboard', 'route' => 'dashboard', 'capability' => 'dashboard.view'],
        ['key' => 'task', 'route' => 'tasks.index', 'capability' => 'task.view'],
        ['key' => 'asset', 'route' => 'assets.index', 'capability' => 'asset.view', 'children' => true],
        ['key' => 'scan', 'route' => 'scan.index', 'capability' => 'asset.scan-qr'],
        ['key' => 'location', 'route' => 'locations.index', 'capability' => 'location.view'],
        ['key' => 'movement', 'route' => 'movements.index', 'capability' => 'movement.view', 'children' => true],
        ['key' => 'maintenance', 'route' => 'maintenance.recommendations.index', 'capability' => 'maintenance.view', 'children' => true],
        ['key' => 'audit', 'route' => 'audits.index', 'capability' => 'audit.view'],
        ['key' => 'disposal', 'route' => 'disposals.index', 'capability' => 'disposal.view'],
        ['key' => 'depreciation', 'route' => 'depreciation.index', 'capability' => 'depreciation.view'],
        ['key' => 'report', 'route' => 'reports.index', 'capability' => 'report.export'],
        ['key' => 'master_data', 'route' => 'master-data.index', 'capability' => null, 'catalog' => true],
        ['key' => 'user_access', 'route' => 'users.index', 'capability' => 'user-role.manage'],
    ];

    /**
     * Anak menu grup Aset, urut UI Blueprint §3.
     *
     * @var list<array{key: string, route: string, capability: string}>
     */
    private const ASSET_CHILDREN = [
        ['key' => 'list', 'route' => 'assets.index', 'capability' => 'asset.view'],
        ['key' => 'drafts', 'route' => 'assets.drafts.index', 'capability' => 'asset.bulk-draft'],
        ['key' => 'create', 'route' => 'assets.create', 'capability' => 'asset.manage'],
        ['key' => 'bulk', 'route' => 'assets.bulk.create', 'capability' => 'asset.manage'],
        ['key' => 'invoice', 'route' => 'assets.invoice.create', 'capability' => 'asset.manage'],
        ['key' => 'import', 'route' => 'assets.import.index', 'capability' => 'asset.import-excel'],
    ];

    /**
     * Anak menu grup Pemindahan (checkpoint 5.4b, default arsitek): Riwayat Pemindahan
     * (SCR-F01), Peminjaman Aktif (SCR-F05), dan sejak 5.5b Buku Antar Tenant (SCR-F11),
     * seluruhnya `movement.view`; sejak 5.6b Terima Hibah (SCR-F13, `asset.manage`).
     *
     * @var list<array{key: string, route: string, capability: string}>
     */
    private const MOVEMENT_CHILDREN = [
        ['key' => 'history', 'route' => 'movements.index', 'capability' => 'movement.view'],
        ['key' => 'loans', 'route' => 'loans.index', 'capability' => 'movement.view'],
        ['key' => 'ledger', 'route' => 'transfer-ledger.index', 'capability' => 'movement.view'],
        ['key' => 'incoming_grants', 'route' => 'grants.incoming.index', 'capability' => 'asset.manage'],
    ];

    /**
     * Anak menu grup Pemeliharaan (checkpoint 6.4b, K-5): Rekomendasi Rutin (SCR-G01) dan, sejak 6.5b, Purchase Order
     * (SCR-G03), sejak 6.10b Usulan Status Vendor (IA 7.5) dan Daftar Tindak Lanjut (SCR-G11). Anak memakai SATU kapabilitas,
     * sedangkan Policy layarnya dua (`... DAN maintenance.view`): sama di seed untuk ketujuh role; role buatan yang memegang kapabilitas
     * anak tanpa `maintenance.view` melihat menu lalu 403 (batas jujur, DA-6.10-5).
     *
     * @var list<array{key: string, route: string, capability: string}>
     */
    private const MAINTENANCE_CHILDREN = [
        ['key' => 'recommendations', 'route' => 'maintenance.recommendations.index', 'capability' => 'maintenance.view'],
        ['key' => 'purchase_orders', 'route' => 'purchase-orders.index', 'capability' => 'maintenance.view'],
        ['key' => 'status_proposals', 'route' => 'status-proposals.index', 'capability' => 'vendor.status-proposal.approve'],
        ['key' => 'follow_ups', 'route' => 'follow-ups.index', 'capability' => 'maintenance.followup.manage'],
    ];

    public function __construct(
        protected AbilityResolver $abilityResolver,
        protected MasterDataCatalog $masterDataCatalog,
    ) {}

    /**
     * @return list<array{key: string, href: string, children?: list<array{key: string, href: string, label_key: string}>}>
     */
    public function build(User $user): array
    {
        $items = [];

        foreach (self::GROUPS as $group) {
            if ($group['catalog'] ?? false) {
                $item = $this->catalogGroup($user, $group['key'], $group['route']);

                if ($item !== null) {
                    $items[] = $item;
                }

                continue;
            }

            if ($group['children'] ?? false) {
                $item = $this->childGroup($user, $group['key']);

                if ($item !== null) {
                    $items[] = $item;
                }

                continue;
            }

            if (! Route::has($group['route'])) {
                continue;
            }

            if ($group['capability'] !== null && ! $this->abilityResolver->has($user, $group['capability'])) {
                continue;
            }

            $items[] = [
                'key' => $group['key'],
                'href' => route($group['route'], absolute: false),
            ];
        }

        return $items;
    }

    /**
     * Grup berkatalog: tersembunyi bila tidak satu anak pun terlihat.
     *
     * @return array{key: string, href: string, children: list<array{key: string, href: string, label_key: string}>}|null
     */
    private function catalogGroup(User $user, string $key, string $route): ?array
    {
        $children = array_map(fn (array $entry): array => [
            'key' => $entry['key'],
            'href' => $entry['href'],
            'label_key' => "master_data.entries.{$entry['key']}",
        ], $this->masterDataCatalog->visibleFor($user));

        if ($children === []) {
            return null;
        }

        return [
            'key' => $key,
            'href' => Route::has($route) ? route($route, absolute: false) : $children[0]['href'],
            'children' => $children,
        ];
    }

    /**
     * Grup berdaftar anak tetap (Aset, Pemindahan, Pemeliharaan): tersembunyi bila tidak satu anak pun
     * lolos saringan. `label_key` mengikuti `shell.{key grup}_menu.{key anak}`.
     *
     * @return array{key: string, href: string, children: list<array{key: string, href: string, label_key: string}>}|null
     */
    private function childGroup(User $user, string $key): ?array
    {
        // Cabang EKSPLISIT per grup, tanpa bawaan ke Aset: grup berdaftar anak baru yang lupa didaftarkan
        // di sini gagal keras (LogicException), bukan diam-diam memakai anak menu Aset.
        $definitions = match ($key) {
            'asset' => self::ASSET_CHILDREN,
            'movement' => self::MOVEMENT_CHILDREN,
            'maintenance' => self::MAINTENANCE_CHILDREN,
            default => throw new LogicException("Grup menu [{$key}] berdaftar anak tetap tetapi tidak punya daftar anak di MenuBuilder::childGroup()."),
        };
        $children = [];

        foreach ($definitions as $child) {
            if (! Route::has($child['route']) || ! $this->abilityResolver->has($user, $child['capability'])) {
                continue;
            }

            $children[] = [
                'key' => $child['key'],
                'href' => route($child['route'], absolute: false),
                'label_key' => "shell.{$key}_menu.{$child['key']}",
            ];
        }

        if ($children === []) {
            return null;
        }

        return ['key' => $key, 'href' => $children[0]['href'], 'children' => $children];
    }
}
