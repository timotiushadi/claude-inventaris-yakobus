<?php

namespace Database\Seeders;

use App\Models\Partner;
use Illuminate\Database\Seeder;

/**
 * Seed usulan Master Mitra (BR-152, FR-11), keputusan K-7 checkpoint 3.5.
 * **Perlu konfirmasi lapangan**: dokumen requirement tidak menyebut mitra
 * sungguhan Paroki St. Yakobus -- kedua baris ini usulan pemilik proyek untuk
 * mengisi layar dengan contoh yang masuk akal (satu Vendor, satu Supplier).
 *
 * Tidak menimpa baris yang sudah ada (termasuk yang dibuang), supaya
 * perubahan oleh Admin tidak dikembalikan saat seed diulang.
 *
 * Data CONTOH: menolak di luar local, testing, dan staging, juga bila disebut
 * langsung lewat `db:seed --class=` ({@see SampleMasterSeeder}, D.4b).
 */
class PartnerSeeder extends Seeder
{
    /**
     * Mitra contoh (satu-satunya sumber daftarnya). `deploy:preflight` butir 15 (D.4c, G-365) membaca namanya lewat
     * {@see self::sampleNames()} untuk memastikan produksi tidak memuatnya.
     *
     * @return list<array{name: string, role: string, work_category: string|null, bank_account: string, contact_pic: string, address: string}>
     */
    public static function samples(): array
    {
        return [
            [
                'name' => 'CV Berkah Teknik',
                'role' => Partner::ROLE_VENDOR,
                'work_category' => 'Renovasi, AC, Elektrikal',
                'bank_account' => 'BCA 123-456-7890',
                'contact_pic' => 'Pak Joko Santoso',
                'address' => 'Jl. Industri No. 8',
            ],
            [
                'name' => 'Toko Sumber Rejeki',
                'role' => Partner::ROLE_SUPPLIER,
                'work_category' => null,
                'bank_account' => 'Mandiri 987-654-3210',
                'contact_pic' => 'Bu Ratna Dewi',
                'address' => 'Jl. Pasar Baru No. 2',
            ],
        ];
    }

    /** @return list<string> */
    public static function sampleNames(): array
    {
        return array_column(self::samples(), 'name');
    }

    public function run(): void
    {
        if (! SampleMasterSeeder::allowed()) {
            SampleMasterSeeder::announceSkip($this->command);

            return;
        }

        $partners = self::samples();

        foreach ($partners as $partner) {
            Partner::withTrashed()->firstOrCreate(
                ['name' => $partner['name']],
                [...$partner, 'is_active' => true]
            );
        }
    }
}
