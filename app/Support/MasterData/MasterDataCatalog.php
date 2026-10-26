<?php

namespace App\Support\MasterData;

use App\Models\User;
use App\Support\Authorization\AbilityResolver;
use App\Support\Menu\MenuBuilder;
use Illuminate\Support\Facades\Route;

/**
 * Daftar layar Master Data -- satu sumber untuk anak menu desktop
 * ({@see MenuBuilder}) dan halaman pintu masuk `master-data.index`
 * (keputusan navigasi pemilik proyek, checkpoint 3.1).
 *
 * Urutan mengikuti pohon menu UI Blueprint §3 grup 12. Mitra, Donatur, dan
 * Peminjam yang di Blueprint berbagi satu baris dipecah jadi tiga simpul,
 * karena kapabilitas lihatnya berbeda (PRD-10 Kapabilitas Lihat per Modul).
 * Pengaturan Notifikasi (SCR-N04) belum masuk: layar itu milik Grup N.
 *
 * Kapabilitas per simpul mengikuti PRD-10 dan UI Blueprint §7. Layar tanpa
 * kapabilitas lihat (Satuan Hitung, Alasan Pemindahan, Kata Kunci, Divisi,
 * Lokasi Utama) hanya dirender bagi pemegang kapabilitas tindakannya,
 * `master.other.manage`, yang di matriks hanya dipegang Admin -- sama dengan
 * kolom Admin-saja di Blueprint §7.
 *
 * Nama rute adalah perkiraan (konvensi `master-data.{jamak}.index`);
 * checkpoint yang membangun layarnya wajib menyesuaikan baris di sini bila
 * nama sungguhannya berbeda. Sampai rute terdaftar, simpul tertahan sendiri
 * (`Route::has()`, N-06).
 *
 * `scope` = panel penegas jangkauan (Blueprint Grup L): `shared` berlaku
 * bagi seluruh tenant, `tenant` hanya tenant aktif, `mixed` untuk pohon
 * kategori. `null` bila dokumen tidak menyatakannya (Blueprint Grup L
 * paragraf kedua: L12 dan L13).
 */
class MasterDataCatalog
{
    /**
     * @var list<array{key: string, route: string, capability: string, scope: 'shared'|'tenant'|'mixed'|null}>
     */
    public const ENTRIES = [
        ['key' => 'categories', 'route' => 'master-data.categories.index', 'capability' => 'master.category.view', 'scope' => 'mixed'],
        ['key' => 'units', 'route' => 'master-data.units.index', 'capability' => 'master.other.manage', 'scope' => 'shared'],
        ['key' => 'statuses', 'route' => 'master-data.statuses.index', 'capability' => 'master.status.view', 'scope' => 'shared'],
        ['key' => 'transfer_reasons', 'route' => 'master-data.transfer-reasons.index', 'capability' => 'master.other.manage', 'scope' => 'tenant'],
        ['key' => 'partners', 'route' => 'master-data.partners.index', 'capability' => 'master.reference.view', 'scope' => 'shared'],
        ['key' => 'donors', 'route' => 'master-data.donors.index', 'capability' => 'master.reference.view', 'scope' => 'shared'],
        ['key' => 'borrowers', 'route' => 'master-data.borrowers.index', 'capability' => 'master.borrower.view', 'scope' => 'tenant'],
        ['key' => 'tax_groups', 'route' => 'master-data.tax-groups.index', 'capability' => 'master.reference.view', 'scope' => null],
        ['key' => 'consumable_keywords', 'route' => 'master-data.consumable-keywords.index', 'capability' => 'master.other.manage', 'scope' => null],
        ['key' => 'divisions', 'route' => 'master-data.divisions.index', 'capability' => 'master.other.manage', 'scope' => 'tenant'],
        ['key' => 'main_locations', 'route' => 'master-data.main-locations.index', 'capability' => 'master.other.manage', 'scope' => 'tenant'],
        ['key' => 'work_types', 'route' => 'master-data.work-types.index', 'capability' => 'master.other.manage', 'scope' => 'tenant'],
    ];

    public function __construct(
        protected AbilityResolver $abilityResolver,
    ) {}

    /**
     * Simpul yang layarnya sudah dibangun dan boleh dilihat pengguna di
     * tenant aktif.
     *
     * @return list<array{key: string, href: string, scope: 'shared'|'tenant'|'mixed'|null}>
     */
    public function visibleFor(User $user): array
    {
        $visible = [];

        foreach (self::ENTRIES as $entry) {
            if (! Route::has($entry['route']) || ! $this->abilityResolver->has($user, $entry['capability'])) {
                continue;
            }

            $visible[] = [
                'key' => $entry['key'],
                'href' => route($entry['route'], absolute: false),
                'scope' => $entry['scope'],
            ];
        }

        return $visible;
    }

    /**
     * Apakah pengguna memegang kapabilitas salah satu simpul, terlepas dari
     * sudah dibangun atau belum -- pembeda 403 dan 404 di halaman pintu masuk.
     */
    public function holdsAnyCapability(User $user): bool
    {
        foreach (self::ENTRIES as $entry) {
            if ($this->abilityResolver->has($user, $entry['capability'])) {
                return true;
            }
        }

        return false;
    }
}
