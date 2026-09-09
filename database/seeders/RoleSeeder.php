<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * Tepat tujuh role bawaan (docs/architecture/database-schema.md §6.3).
 * Seluruhnya is_system: penambahan dan penghapusan role di luar lingkup sistem
 * (FR-21 Batasan).
 *
 * Vendor sengaja tidak ada di sini. Akses vendor berjalan lewat sesi kerja
 * berbatas waktu, bukan role tenant (PRD 10 §Vendor, Group G).
 */
class RoleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $roles = [
            ['code' => 'admin', 'name' => 'Admin'],
            ['code' => 'inventaris', 'name' => 'Inventaris'],
            ['code' => 'sarpras', 'name' => 'Sie Sarpras'],
            ['code' => 'bendahara', 'name' => 'Bendahara'],
            ['code' => 'sekretariat', 'name' => 'Sekretariat'],
            ['code' => 'romo', 'name' => 'Romo'],
            ['code' => 'auditor', 'name' => 'Auditor'],
        ];

        foreach ($roles as $role) {
            Role::updateOrCreate(
                ['code' => $role['code']],
                $role + ['is_system' => true],
            );
        }
    }
}
