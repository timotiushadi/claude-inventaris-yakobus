<?php

namespace Tests\Feature\Concurrency;

use App\Exceptions\MaintenanceScheduleException;
use App\Models\AssetMaintenanceSchedule;
use App\Support\Maintenance\MaintenanceScheduleEditor;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Tests\Concerns\BuildsConcurrencyWorld;
use Tests\Concerns\RequiresMySqlTestDatabase;
use Tests\Concerns\RunsConcurrentWorker;
use Tests\TestCase;

/**
 * Checkpoint 6.2a (M62): migrasi `asset_maintenance_schedules` di MySQL sungguhan --
 * naik-turun dua kali tanpa galat (DDL MySQL memutus transaksi, jadi tidak bisa dibuktikan
 * di test SQLite) dan UNIQUE `asset_id` pada kunci asing InnoDB menolak sisipan kembar,
 * juga lewat SQL mentah yang melewati penjaga model (DD-47: satu jadwal per aset).
 */
#[Group('mysql')]
class MaintenanceScheduleMigrationMySqlTest extends TestCase
{
    use BuildsConcurrencyWorld, RequiresMySqlTestDatabase, RunsConcurrentWorker;

    private const MIGRATION = 'database/migrations/2026_10_25_010001_create_asset_maintenance_schedules_table.php';

    /**
     * @return array<string, mixed>
     */
    private function rawRow(string $assetId): array
    {
        return [
            'id' => (string) Str::uuid7(),
            'tenant_id' => $this->sy->id,
            'asset_id' => $assetId,
            'interval_type' => 'once',
            'next_due_at' => '2027-01-01',
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    private function assertSchema(): void
    {
        $this->assertTrue(Schema::hasTable('asset_maintenance_schedules'));
        $indexes = collect(Schema::getIndexes('asset_maintenance_schedules'))->mapWithKeys(fn (array $index): array => [$index['name'] => $index['unique']])->all();
        $this->assertTrue($indexes['ams_asset_unique'] ?? false, 'UNIQUE ams_asset_unique harus ada dan unik.');
        $this->assertArrayHasKey('ams_tenant_active_next_due_idx', $indexes);
    }

    public function test_m62_the_migration_goes_down_and_up_twice_and_the_unique_index_keeps_one_schedule_per_asset(): void
    {
        $this->assertSchema();

        for ($round = 1; $round <= 2; $round++) {
            $this->assertSame(0, Artisan::call('migrate:rollback', ['--path' => self::MIGRATION, '--force' => true]), "rollback ronde {$round}");
            $this->assertFalse(Schema::hasTable('asset_maintenance_schedules'));

            $this->assertSame(0, Artisan::call('migrate', ['--force' => true]), "migrate ronde {$round}");
            $this->assertSchema();
        }

        $asset = $this->makeAsset();
        DB::table('asset_maintenance_schedules')->insert($this->rawRow($asset->id));

        try {
            DB::table('asset_maintenance_schedules')->insert($this->rawRow($asset->id));
            $this->fail('Sisipan kembar untuk aset yang sama harus ditolak UNIQUE.');
        } catch (QueryException $e) {
            $this->assertSame('23000', (string) $e->getCode());
            $this->assertStringContainsString('ams_asset_unique', $e->getMessage());
        }

        $this->assertSame(1, $this->rowCount('asset_maintenance_schedules'));

        // Lewat model, penjaga yang sama menolak penulisan terlarang di MySQL.
        $schedule = AssetMaintenanceSchedule::query()->withoutGlobalScopes()->firstOrFail();
        $schedule->asset_id = $this->makeAsset()->id;
        $this->expectException(MaintenanceScheduleException::class);
        $schedule->save();
    }

    /**
     * M63 -- dua pembuat jadwal pertama untuk aset BERBEDA tidak saling menahan. Pencarian jadwal memakai
     * `value('id')` tanpa kunci, lalu kunci utama hanya bila baris ada; `where('asset_id')->lockForUpdate()`
     * pada baris yang belum ada memasang gap lock di UNIQUE `ams_asset_unique`, dan sisipan aset lain
     * (UUIDv7 naik, jatuh di celah yang sama) tertahan, atau saling deadlock (1213). Proses induk menyimpan
     * jadwal aset X di transaksi luar TANPA commit; anak menyimpan jadwal aset Y dan HARUS selesai tanpa
     * menunggu induk.
     */
    public function test_m63_two_first_schedules_for_different_assets_do_not_block_each_other(): void
    {
        $assetX = $this->makeAsset();
        $assetY = $this->makeAsset();
        $data = ['interval_type' => 'month', 'interval_value' => 3, 'interval_basis' => 'due', 'next_due_at' => '2026-11-30'];

        DB::beginTransaction();

        try {
            app(MaintenanceScheduleEditor::class)->save($assetX, $data, $this->admin);

            $handle = $this->startWorker('save_maintenance_schedule', [
                'tenant_id' => $this->sy->id,
                'asset_id' => $assetY->id,
                'user_id' => $this->admin->id,
                'data' => $data,
            ]);

            try {
                $result = $this->collectWorker($handle, 15);
            } catch (RuntimeException $e) {
                $this->fail('Anak untuk aset Y tertahan oleh transaksi induk untuk aset X (gap lock di UNIQUE asset_id?): '.$e->getMessage());
            }
        } finally {
            DB::rollBack();
        }

        $this->assertTrue($result['ok'], 'Anak harus selesai tanpa menunggu atau deadlock: '.json_encode($result));
        $this->assertSame(1, DB::table('asset_maintenance_schedules')->where('asset_id', $assetY->id)->count());
        $this->assertSame(0, DB::table('asset_maintenance_schedules')->where('asset_id', $assetX->id)->count(), 'Induk di-rollback, jadi hanya baris Y yang ada.');
    }
}
