<?php

namespace Database\Seeders;

use App\Models\MasterStatus;
use Illuminate\Database\Seeder;

/**
 * Delapan status bawaan beserta tiga penanda perilakunya, persis "Matriks
 * Nilai Seed" PRD-02 (BR-164, DD-46). Ini bukan usulan -- nilainya ditetapkan
 * dokumen, dan penandanya dikunci setelah dibuat (keputusan 3.2-D1).
 *
 * Tidak menimpa baris yang sudah ada, supaya nama yang diubah Admin (BR-09)
 * tidak dikembalikan saat seed diulang.
 */
class MasterStatusSeeder extends Seeder
{
    public function run(): void
    {
        // [kode, nama, dihitung_aset_aktif, wajib_diaudit, mengunci_transaksi]
        $statuses = [
            ['BAIK', 'Baik', true, true, false],
            ['RUSAK_RINGAN', 'Rusak Ringan', true, true, false],
            ['RUSAK_BERAT', 'Rusak Berat', true, true, false],
            ['HILANG', 'Hilang', true, true, true],
            ['DALAM_PROSES_PENGHAPUSAN', 'Dalam Proses Penghapusan', true, false, true],
            ['DIHAPUS', 'Dihapus', false, false, true],
            ['DIHIBAHKAN', 'Dihibahkan', false, false, true],
            ['NONAKTIF_DIGANTI', 'Nonaktif (Diganti)', false, false, true],
        ];

        foreach ($statuses as [$code, $name, $counted, $audited, $locked]) {
            MasterStatus::withTrashed()->firstOrCreate(['code' => $code], [
                'name' => $name,
                'dihitung_aset_aktif' => $counted,
                'wajib_diaudit' => $audited,
                'mengunci_transaksi' => $locked,
                'is_system' => true,
                'is_active' => true,
            ]);
        }
    }
}
