<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Data acuan yang WAJIB ada di setiap lingkungan, termasuk production (jalur D, checkpoint D.4b, G-363): tenant dan
 * identitasnya, matriks kewenangan, dan master awal. Data orang fiktif (Mitra, Donatur) TIDAK di sini, melainkan di
 * {@see SampleMasterSeeder}.
 *
 * Urutannya mengikuti arah foreign key: kapabilitas dan role harus ada sebelum dipetakan satu sama lain.
 */
class ReferenceDataSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            TenantSeeder::class,
            TenantIdentitySeeder::class,
            RoleSeeder::class,
            PermissionSeeder::class,
            RolePermissionSeeder::class,
            MasterUnitSeeder::class,
            MasterStatusSeeder::class,
            MasterConsumableKeywordSeeder::class,
            MasterCategorySeeder::class,
            CategoryCustomFieldSeeder::class,
            TenantMasterSeeder::class,
            LocationSeeder::class,
        ]);
    }
}
