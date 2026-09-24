<?php

namespace Database\Seeders;

use App\Models\MasterConsumableKeyword;
use Illuminate\Database\Seeder;

/**
 * Seed usulan kata kunci barang habis pakai (BR-16, BR-178, PRD-12 action
 * item 9), keputusan K-7 dan 3.2-E. Diambil dari contoh kelompok BR-16 di
 * PRD-01 "Barang yang Dikecualikan dari Aset". **Perlu konfirmasi
 * lapangan** -- daftar lengkapnya diturunkan dari data inventaris riil.
 */
class MasterConsumableKeywordSeeder extends Seeder
{
    public function run(): void
    {
        $keywords = [
            // Kebersihan & perlengkapan murah
            'tempat sampah', 'gayung', 'ember',
            // ATK kecil & aksesori
            'kalkulator', 'stapler', 'mouse', 'kabel',
            // Percetakan & habis pakai
            'blanko', 'kertas', 'flashdisk',
        ];

        foreach ($keywords as $keyword) {
            MasterConsumableKeyword::withTrashed()->firstOrCreate(['keyword' => $keyword], ['is_active' => true]);
        }
    }
}
