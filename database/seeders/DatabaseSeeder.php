<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * Urutannya mengikuti arah foreign key: kapabilitas dan role harus ada
     * sebelum dipetakan satu sama lain.
     */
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
            PartnerSeeder::class,
            DonorSeeder::class,
            LocationSeeder::class,
        ]);
    }
}
