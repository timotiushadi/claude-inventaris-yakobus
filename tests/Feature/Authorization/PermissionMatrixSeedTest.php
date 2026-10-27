<?php

namespace Tests\Feature\Authorization;

use App\Models\Permission;
use App\Models\Role;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Seed kapabilitas wajib sama dengan matriks kewenangan
 * docs/prd/10-multi-tenant-user-akses.md: matriks tindakan dan tabel
 * Kapabilitas Lihat per Modul (keputusan G-9, H-39, H-51, 16 September 2026).
 *
 * `db:seed` tidak mencetak jumlah baris, jadi seed yang keliru baru ketahuan
 * saat menu atau tombol salah tampil. Test ini menangkapnya lebih dulu.
 */
class PermissionMatrixSeedTest extends TestCase
{
    use RefreshDatabase;

    private const ROLES = ['admin', 'inventaris', 'sarpras', 'bendahara', 'sekretariat', 'romo', 'auditor'];

    public function test_seeding_produces_the_documented_totals(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(58, Permission::query()->count());
        $this->assertSame(183, DB::table('role_permissions')->count());
    }

    public function test_every_mapped_code_is_a_defined_permission(): void
    {
        $defined = array_column(PermissionSeeder::definitions(), 'code');

        $this->assertSame(count($defined), count(array_unique($defined)));

        foreach (RolePermissionSeeder::matrix() as $role => $codes) {
            $this->assertSame([], array_values(array_diff($codes, $defined)), "Kode tak dikenal pada role {$role}");
            $this->assertSame(count($codes), count(array_unique($codes)), "Kode ganda pada role {$role}");
        }
    }

    public function test_view_capabilities_match_the_prd_table(): void
    {
        $expected = $this->viewTableFromPrd();

        $this->assertCount(15, $expected);

        foreach (RolePermissionSeeder::matrix() as $role => $codes) {
            $seeded = array_values(array_filter($codes, fn (string $code): bool => str_ends_with($code, '.view') && $code !== 'dashboard.view'));
            $documented = array_keys(array_filter($expected, fn (array $holders): bool => in_array($role, $holders, true)));

            sort($seeded);
            sort($documented);

            $this->assertSame($documented, $seeded, "Kapabilitas lihat role {$role} tidak cocok dengan PRD-10");
        }
    }

    public function test_the_six_new_action_capabilities_go_to_the_decided_roles(): void
    {
        $expected = [
            'asset.grant.final.upload' => ['admin', 'inventaris'],
            'maintenance.confirmation.issue' => ['admin', 'inventaris'],
            'maintenance.confirmation.upload' => ['admin', 'inventaris'],
            'po.payment.record' => ['admin', 'inventaris', 'bendahara'],
            'audit.recap.upload' => ['admin', 'inventaris'],
            'depreciation.run' => ['admin', 'bendahara'],
        ];

        $this->seed(DatabaseSeeder::class);

        foreach ($expected as $code => $roles) {
            $holders = Role::query()
                ->whereHas('permissions', fn ($query) => $query->where('code', $code))
                ->pluck('code')
                ->sort()
                ->values()
                ->all();

            sort($roles);

            $this->assertSame($roles, $holders, "Pemegang {$code} tidak sesuai keputusan");
        }
    }

    /**
     * S17 (checkpoint 6.5a, G-200, menutup C38): `po.cancel` dipegang TEPAT Admin, Inventaris, dan Sarpras;
     * pemegang `po.create` yang lain (tidak ada) dan Bendahara/Sekretariat/Romo/Auditor tidak ikut.
     */
    public function test_s17_po_cancel_is_held_by_exactly_admin_inventaris_and_sarpras(): void
    {
        $this->seed(DatabaseSeeder::class);

        $holders = Role::query()
            ->whereHas('permissions', fn ($query) => $query->where('code', 'po.cancel'))
            ->pluck('code')->sort()->values()->all();

        $this->assertSame(['admin', 'inventaris', 'sarpras'], $holders);
        $this->assertSame(1, Permission::query()->where('code', 'po.cancel')->count());
        $this->assertSame('Pemeliharaan', Permission::query()->where('code', 'po.cancel')->value('group_name'));
    }

    /**
     * Membaca tabel Kapabilitas Lihat per Modul dari PRD-10.
     *
     * @return array<string, list<string>> kode kapabilitas => role pemegang
     */
    private function viewTableFromPrd(): array
    {
        $markdown = file_get_contents(base_path('docs/prd/10-multi-tenant-user-akses.md'));
        $this->assertIsString($markdown);

        $table = [];

        foreach (explode("\n", $markdown) as $line) {
            if (preg_match('/^\| `([a-z.\-]+\.view)` \|/', $line, $match) !== 1) {
                continue;
            }

            $cells = array_map('trim', explode('|', trim($line, ' |')));
            $marks = array_slice($cells, 2);
            $this->assertCount(7, $marks, "Baris {$match[1]} tidak punya tujuh kolom role");

            $table[$match[1]] = array_values(array_keys(array_filter(
                array_combine(self::ROLES, $marks),
                fn (string $mark): bool => $mark === '✓',
            )));
        }

        return $table;
    }
}
