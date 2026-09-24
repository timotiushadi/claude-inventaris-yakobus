<?php

namespace Database\Seeders;

use App\Enums\TaxGroup;
use App\Models\MasterCategory;
use App\Models\MasterUnit;
use Illuminate\Database\Seeder;

/**
 * Seed 14 Kategori Induk / 25 Sub-kategori (PRD-01 FR-01) dengan default
 * umur ekonomis dan Kelompok Pajak dari PRD-08 (BR-156). Satu-satunya
 * Sub-kategori yang mengisi nilainya sendiri: Komputer & Peripheral,
 * Kelompok I (pengecualian PRD-08).
 *
 * Satuan "Unit", Wajib Foto mati, dan Jadwal Maintenance mati untuk seluruh
 * Kategori Induk; Sub-kategori mewarisi -- **usulan yang perlu konfirmasi
 * lapangan** (keputusan 3.3-E, K-7). Daftar kategori sendiri juga wajib
 * dibacakan ulang bersama Sie Sarpras/Inventaris sebelum seeding produksi
 * (PRD-01, PRD-12).
 *
 * Harus berjalan sesudah {@see MasterUnitSeeder}. Tidak menimpa baris yang
 * sudah ada (termasuk yang dibuang), supaya perubahan Admin tidak
 * dikembalikan saat seed diulang.
 */
class MasterCategorySeeder extends Seeder
{
    /**
     * [kode, nama, umur ekonomis, Kelompok Pajak, Sub-kategori]. Daftar,
     * bukan peta berkunci kode: PHP mengubah kunci "100" menjadi angka.
     *
     * @var list<array{string, string, int, TaxGroup, list<string>}>
     */
    private const CATEGORIES = [
        ['010', 'Furnitur', 5, TaxGroup::I, ['Kursi', 'Meja', 'Lemari/Rak & Penyimpanan', 'Tempat Tidur & Kasur']],
        ['020', 'Tekstil & Perlengkapan', 3, TaxGroup::I, ['Tekstil Ruangan']],
        ['030', 'Elektronik', 5, TaxGroup::II, ['Audio & Sound System', 'Visual & Proyeksi', 'Pendingin & Sirkulasi', 'Komputer & Peripheral', 'Telekomunikasi']],
        ['040', 'IT & Keamanan', 5, TaxGroup::I, ['CCTV & Jaringan']],
        ['050', 'Multimedia & Produksi', 4, TaxGroup::I, ['Peralatan Produksi Konten']],
        ['060', 'Alat Musik', 8, TaxGroup::II, ['Alat Musik Liturgi']],
        ['070', 'Peralatan Liturgi', 10, TaxGroup::II, ['Perlengkapan Altar & Ibadat', 'Dekorasi & Devosionalia', 'Buku Liturgi & Arsip Sakramen', 'Jubah & Kain Liturgi']],
        ['080', 'Peralatan Kantor', 5, TaxGroup::I, ['Perlengkapan Kantor & Ruang']],
        ['090', 'Peralatan Dapur', 5, TaxGroup::II, ['Peralatan Dapur & Rumah Tangga']],
        ['100', 'Alat Kesehatan & Keselamatan', 5, TaxGroup::I, ['Alat Keselamatan', 'Alat Kesehatan']],
        ['110', 'Alat Kerja & Taman', 5, TaxGroup::I, ['Peralatan Kerja']],
        ['120', 'Alat Olahraga', 5, TaxGroup::I, ['Alat Olahraga']],
        ['130', 'Kendaraan', 8, TaxGroup::II, ['Kendaraan & Alat Angkut']],
        ['140', 'Bangunan & Instalasi', 16, TaxGroup::III, ['Instalasi Listrik & Mekanikal']],
    ];

    /**
     * Sub-kategori yang Kelompok Pajaknya berbeda dari induknya (PRD-08).
     *
     * @var array<string, TaxGroup>
     */
    private const TAX_GROUP_EXCEPTIONS = [
        'Komputer & Peripheral' => TaxGroup::I,
    ];

    public function run(): void
    {
        $unitId = MasterUnit::withTrashed()->where('code', 'UNIT')->value('id');

        foreach (self::CATEGORIES as [$code, $name, $usefulLife, $taxGroup, $subcategories]) {
            $parent = MasterCategory::withTrashed()->firstOrCreate(['code' => $code], [
                'name' => $name,
                'master_unit_id' => $unitId,
                'requires_photo' => false,
                'default_useful_life_years' => $usefulLife,
                'default_tax_group' => $taxGroup,
                'tax_group_reviewed' => false,
                'needs_maintenance_schedule' => false,
                'is_active' => true,
            ]);

            foreach ($subcategories as $subName) {
                MasterCategory::withTrashed()->firstOrCreate(['parent_id' => $parent->id, 'name' => $subName], [
                    'default_tax_group' => self::TAX_GROUP_EXCEPTIONS[$subName] ?? null,
                    'tax_group_reviewed' => false,
                    'is_active' => true,
                ]);
            }
        }
    }
}
