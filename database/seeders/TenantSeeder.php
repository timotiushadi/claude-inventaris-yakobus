<?php

namespace Database\Seeders;

use App\Models\Tenant;
use Illuminate\Database\Seeder;

/**
 * Tiga tenant tetap sistem ini (docs/architecture/database-schema.md §6.1).
 * Kode tenant ikut membentuk nomor aset, jadi tidak boleh berubah setelah data
 * produksi masuk.
 */
class TenantSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $tenants = [
            ['code' => 'SY', 'name' => 'Paroki St. Yakobus', 'type' => 'paroki', 'color_token' => 'tenant-sy'],
            ['code' => 'JP', 'name' => 'Kapel John Paul', 'type' => 'kapel', 'color_token' => 'tenant-jp'],
            ['code' => 'AG', 'name' => 'Stasi St. Agustinus', 'type' => 'stasi', 'color_token' => 'tenant-ag'],
        ];

        foreach ($tenants as $tenant) {
            Tenant::updateOrCreate(
                ['code' => $tenant['code']],
                $tenant + ['is_active' => true],
            );
        }
    }
}
