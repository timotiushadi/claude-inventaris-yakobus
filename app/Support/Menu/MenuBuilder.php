<?php

namespace App\Support\Menu;

use App\Models\User;
use App\Support\Authorization\AbilityResolver;
use App\Support\MasterData\MasterDataCatalog;
use Illuminate\Support\Facades\Route;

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
 * (dirender menu samping desktop saat tulisan grup diklik, dan satu-satunya
 * tujuan di drawer ponsel yang sengaja tetap datar).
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
     * @var list<array{key: string, route: string, capability: string|null, catalog?: bool}>
     */
    private const GROUPS = [
        ['key' => 'dashboard', 'route' => 'dashboard', 'capability' => 'dashboard.view'],
        ['key' => 'task', 'route' => 'tasks.index', 'capability' => 'task.view'],
        ['key' => 'asset', 'route' => 'assets.index', 'capability' => 'asset.view'],
        ['key' => 'scan', 'route' => 'scan.index', 'capability' => null],
        ['key' => 'location', 'route' => 'locations.index', 'capability' => 'location.view'],
        ['key' => 'movement', 'route' => 'movements.index', 'capability' => 'movement.view'],
        ['key' => 'maintenance', 'route' => 'maintenance.index', 'capability' => 'maintenance.view'],
        ['key' => 'audit', 'route' => 'audits.index', 'capability' => 'audit.view'],
        ['key' => 'disposal', 'route' => 'disposals.index', 'capability' => 'disposal.view'],
        ['key' => 'depreciation', 'route' => 'depreciation.index', 'capability' => 'depreciation.view'],
        ['key' => 'report', 'route' => 'reports.index', 'capability' => 'report.export'],
        ['key' => 'master_data', 'route' => 'master-data.index', 'capability' => null, 'catalog' => true],
        ['key' => 'user_access', 'route' => 'users.index', 'capability' => 'user-role.manage'],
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
}
