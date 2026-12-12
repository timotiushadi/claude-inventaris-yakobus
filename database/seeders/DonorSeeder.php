<?php

namespace Database\Seeders;

use App\Models\Donor;
use Illuminate\Database\Seeder;

/**
 * Seed usulan Master Donatur (BR-151, FR-11), keputusan K-7 checkpoint 3.5.
 * **Perlu konfirmasi lapangan**: kedua baris ini usulan pemilik proyek.
 * "Bapak Hartono" sengaja tanpa alamat -- donasi anonim sebagian lazim
 * (FR-11, boleh dikosongkan).
 *
 * Nama dipasangkan dengan `database/fixtures/donor-visibility/{JP,AG}.php`
 * supaya BR-151 punya contoh yang bisa diuji: Keluarga Santoso terlihat di
 * SY dan JP, Bapak Hartono terlihat di SY dan AG.
 *
 * Tidak menimpa baris yang sudah ada (termasuk yang dibuang), supaya
 * perubahan oleh Admin tidak dikembalikan saat seed diulang.
 *
 * Data CONTOH: menolak di luar local, testing, dan staging, juga bila disebut
 * langsung lewat `db:seed --class=` ({@see SampleMasterSeeder}, D.4b).
 */
class DonorSeeder extends Seeder
{
    /**
     * Donatur contoh (satu-satunya sumber daftarnya). `deploy:preflight` butir 15 (D.4c, G-365) membaca namanya lewat
     * {@see self::sampleNames()} untuk memastikan produksi tidak memuatnya.
     *
     * @return list<array{name: string, phone: string, address: string|null}>
     */
    public static function samples(): array
    {
        return [
            [
                'name' => 'Keluarga Santoso',
                'phone' => '081234567890',
                'address' => 'Jl. Melati No. 5',
            ],
            [
                'name' => 'Bapak Hartono',
                'phone' => '081311112222',
                'address' => null,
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

        $donors = self::samples();

        foreach ($donors as $donor) {
            Donor::withTrashed()->firstOrCreate(
                ['name' => $donor['name']],
                [...$donor, 'is_active' => true]
            );
        }
    }
}
