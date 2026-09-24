<?php

namespace Database\Seeders;

use App\Enums\CustomFieldType;
use App\Models\CategoryCustomField;
use App\Models\MasterCategory;
use Illuminate\Database\Seeder;

/**
 * Seed contoh Custom Field dari PRD-01 FR-02: CCTV (Alamat IP, Arah Sorot),
 * Kendaraan (Plat Nomor, Nomor Rangka), Jubah Liturgi (Warna, Bahan).
 *
 * **Usulan yang perlu konfirmasi lapangan** (keputusan 3.3b-D, K-7): daftar
 * field dan letaknya -- CCTV di Sub-kategori "CCTV & Jaringan", Kendaraan di
 * Kategori Induk 130, Jubah di Sub-kategori "Jubah & Kain Liturgi" -- adalah
 * tafsiran contoh PRD, bukan keputusan Sie Sarpras/Inventaris. Semua bertipe
 * Teks dan opsional. Jenis Barang sengaja tidak di-seed (K-7).
 *
 * Harus berjalan sesudah {@see MasterCategorySeeder}. Tidak menimpa field
 * yang sudah ada (termasuk yang dibuang), supaya perubahan Admin tidak
 * dikembalikan saat seed diulang.
 */
class CategoryCustomFieldSeeder extends Seeder
{
    /**
     * [kode Kategori Induk, nama Sub-kategori atau null untuk Induk, [nama field...]].
     *
     * @var list<array{string, string|null, list<string>}>
     */
    private const FIELDS = [
        ['040', 'CCTV & Jaringan', ['Alamat IP', 'Arah Sorot']],
        ['130', null, ['Plat Nomor', 'Nomor Rangka']],
        ['070', 'Jubah & Kain Liturgi', ['Warna', 'Bahan']],
    ];

    public function run(): void
    {
        foreach (self::FIELDS as [$code, $subName, $names]) {
            $parent = MasterCategory::withTrashed()->where('code', $code)->first();

            $category = $subName === null
                ? $parent
                : MasterCategory::withTrashed()->where('parent_id', $parent?->id)->where('name', $subName)->first();

            if ($category === null) {
                continue;
            }

            foreach ($names as $index => $name) {
                CategoryCustomField::withTrashed()->firstOrCreate(
                    ['master_category_id' => $category->id, 'name' => $name],
                    ['data_type' => CustomFieldType::Text, 'is_required' => false, 'sort_order' => $index + 1, 'is_active' => true],
                );
            }
        }
    }
}
