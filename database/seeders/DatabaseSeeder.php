<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * Data acuan dulu (wajib di semua lingkungan), lalu data contoh yang
     * menolak sendiri di luar local, testing, dan staging (D.4b, G-363).
     */
    public function run(): void
    {
        $this->call([
            ReferenceDataSeeder::class,
            SampleMasterSeeder::class,
        ]);
    }
}
