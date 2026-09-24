<?php

namespace Database\Seeders;

use App\Models\MasterUnit;
use Illuminate\Database\Seeder;

/**
 * Seed usulan Satuan Hitung (BR-177, PRD-12 action item 8), keputusan K-7
 * dan 3.2-E. **Perlu konfirmasi lapangan**: dokumen hanya menyebut Unit,
 * Buah, Pcs, dan Set sebagai contoh variasi penulisan; Pcs digabung ke Buah
 * karena artinya sama, sisanya usulan pemilik proyek.
 *
 * Tidak menimpa baris yang sudah ada (termasuk yang dibuang), supaya
 * perubahan nama oleh Admin tidak dikembalikan saat seed diulang.
 */
class MasterUnitSeeder extends Seeder
{
    public function run(): void
    {
        $units = [
            'UNIT' => 'Unit',
            'BUAH' => 'Buah',
            'SET' => 'Set',
            'PASANG' => 'Pasang',
            'LEMBAR' => 'Lembar',
            'METER' => 'Meter',
        ];

        foreach ($units as $code => $name) {
            MasterUnit::withTrashed()->firstOrCreate(['code' => $code], ['name' => $name, 'is_active' => true]);
        }
    }
}
