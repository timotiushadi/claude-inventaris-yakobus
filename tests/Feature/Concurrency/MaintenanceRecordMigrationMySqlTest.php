<?php

namespace Tests\Feature\Concurrency;

use App\Models\WorkType;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\BuildsConcurrencyWorld;
use Tests\Concerns\RequiresMySqlTestDatabase;
use Tests\Concerns\RunsConcurrentWorker;
use Tests\TestCase;

/**
 * Checkpoint 6.3a (M72): migrasi `asset_maintenances` di MySQL sungguhan -- naik-turun-naik tanpa galat
 * (DDL MySQL memutus transaksi, jadi tidak terbukti di SQLite), nama indeks `am_*` (batas 64 karakter),
 * nama kunci asing, DECIMAL(18,2), dan `created_at` berisi otomatis (`useCurrent`, sepola riwayat lain).
 */
#[Group('mysql')]
class MaintenanceRecordMigrationMySqlTest extends TestCase
{
    use BuildsConcurrencyWorld, RequiresMySqlTestDatabase, RunsConcurrentWorker;

    private const MIGRATION = 'database/migrations/2026_10_27_010001_create_asset_maintenances_table.php';

    private function assertSchema(): void
    {
        $this->assertTrue(Schema::hasTable('asset_maintenances'));

        $indexes = collect(Schema::getIndexes('asset_maintenances'))->mapWithKeys(fn (array $index): array => [$index['name'] => $index['columns']])->all();
        $this->assertSame(['tenant_id', 'asset_id', 'maintenance_date'], $indexes['am_tenant_asset_date_idx'] ?? null);
        $this->assertSame(['tenant_id', 'master_work_type_id'], $indexes['am_tenant_work_type_idx'] ?? null);

        $foreign = collect(Schema::getForeignKeys('asset_maintenances'))->mapWithKeys(fn (array $fk): array => [$fk['columns'][0] => $fk['foreign_table']])->all();
        ksort($foreign);
        $this->assertSame([
            'asset_id' => 'assets',
            'created_by' => 'users',
            'master_work_type_id' => 'master_work_types',
            'tenant_id' => 'tenants',
        ], $foreign);

        $columns = collect(Schema::getColumns('asset_maintenances'))->keyBy('name');
        $this->assertSame('decimal(18,2)', $columns['cost']['type']);
        $this->assertTrue($columns['cost']['nullable']);
        $this->assertFalse($columns['created_at']['nullable'], 'created_at wajib terisi (useCurrent).');
        $this->assertNotNull($columns['created_at']['default']);
        $this->assertFalse($columns->has('updated_at'), 'Tabel hanya-tambah: tanpa updated_at.');
    }

    public function test_m72_the_migration_goes_down_and_up_twice_with_the_expected_schema_and_defaults(): void
    {
        $this->assertSchema();

        for ($round = 1; $round <= 2; $round++) {
            $this->assertSame(0, Artisan::call('migrate:rollback', ['--path' => self::MIGRATION, '--force' => true]), "rollback ronde {$round}");
            $this->assertFalse(Schema::hasTable('asset_maintenances'));

            $this->assertSame(0, Artisan::call('migrate', ['--force' => true]), "migrate ronde {$round}");
            $this->assertSchema();
        }

        // Baris mentah tanpa created_at: database sendiri yang mengisinya.
        $asset = $this->makeAsset();
        $workType = WorkType::factory()->create(['tenant_id' => $this->sy->id]);
        $id = (string) Str::uuid7();
        DB::table('asset_maintenances')->insert([
            'id' => $id,
            'tenant_id' => $this->sy->id,
            'asset_id' => $asset->id,
            'master_work_type_id' => $workType->id,
            'maintenance_date' => '2026-10-01',
            'cost' => '1234.5',
            'created_by' => $this->admin->id,
        ]);

        $row = DB::table('asset_maintenances')->where('id', $id)->first();
        $this->assertNotNull($row->created_at);
        $this->assertSame('1234.50', $row->cost);
    }
}
