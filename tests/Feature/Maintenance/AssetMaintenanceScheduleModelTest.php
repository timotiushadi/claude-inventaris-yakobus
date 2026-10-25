<?php

namespace Tests\Feature\Maintenance;

use App\Enums\IntervalBasis;
use App\Enums\IntervalType;
use App\Exceptions\MaintenanceScheduleException;
use App\Exceptions\TenantContextMissingException;
use App\Models\Asset;
use App\Models\AssetMaintenanceSchedule;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * Checkpoint 6.2a -- tabel `asset_maintenance_schedules` (DD-47, BR-169):
 * satu jadwal per aset, penjaga kolom (G1-G3) dan isolasi tenant (ADR-0001).
 */
class AssetMaintenanceScheduleModelTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'database/migrations/2026_10_25_010001_create_asset_maintenance_schedules_table.php';

    private Tenant $tenant;

    private Tenant $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create(['code' => 'SY']);
        $this->other = Tenant::factory()->create(['code' => 'JP']);
        app(TenantContext::class)->set($this->tenant);
    }

    private function asset(?Tenant $tenant = null): Asset
    {
        return Asset::factory()->create(['tenant_id' => ($tenant ?? $this->tenant)->id]);
    }

    private function schedule(?Asset $asset = null, array $attributes = []): AssetMaintenanceSchedule
    {
        return AssetMaintenanceSchedule::factory()->create(['asset_id' => ($asset ?? $this->asset())->id, ...$attributes]);
    }

    public function test_the_factory_builds_a_valid_schedule_in_the_tenant_of_its_asset(): void
    {
        $asset = $this->asset();

        $schedule = $this->schedule($asset)->fresh();

        $this->assertSame($this->tenant->id, $schedule->tenant_id);
        $this->assertSame(IntervalType::Month, $schedule->interval_type);
        $this->assertSame(3, $schedule->interval_value);
        $this->assertSame(IntervalBasis::DueDate, $schedule->interval_basis);
        $this->assertSame('2026-11-30', $schedule->next_due_at->toDateString());
        $this->assertNull($schedule->last_maintained_at);
        $this->assertTrue($schedule->is_active);
        $this->assertTrue($asset->maintenanceSchedule->is($schedule));
    }

    // S8
    public function test_a_second_schedule_for_the_same_asset_is_refused_by_the_unique_index(): void
    {
        $asset = $this->asset();
        $this->schedule($asset);

        try {
            AssetMaintenanceSchedule::create([
                'asset_id' => $asset->id,
                'interval_type' => IntervalType::Once,
                'next_due_at' => '2027-01-01',
            ]);
            $this->fail('Jadwal kedua untuk aset yang sama seharusnya ditolak UNIQUE.');
        } catch (QueryException) {
            $this->assertSame(1, AssetMaintenanceSchedule::query()->count());
        }
    }

    // G1
    #[DataProvider('guardedDates')]
    public function test_guarded_dates_cannot_change_outside_unlocking(string $column, string $value): void
    {
        $schedule = $this->schedule(null, ['last_maintained_at' => '2026-08-30']);
        $before = $schedule->fresh()->{$column}->toDateString();

        $schedule->{$column} = $value;

        try {
            $schedule->save();
            $this->fail("Perubahan {$column} seharusnya ditolak.");
        } catch (MaintenanceScheduleException) {
            $this->assertSame($before, $schedule->fresh()->{$column}->toDateString());
        }
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function guardedDates(): array
    {
        return [
            'next_due_at' => ['next_due_at', '2027-05-05'],
            'last_maintained_at' => ['last_maintained_at', '2026-09-09'],
        ];
    }

    public function test_guarded_dates_change_inside_unlocking_and_only_for_the_named_column(): void
    {
        $schedule = $this->schedule();

        AssetMaintenanceSchedule::unlocking(['next_due_at'], function () use ($schedule): void {
            $schedule->next_due_at = '2027-05-05';
            $schedule->save();
        });

        $this->assertSame('2027-05-05', $schedule->fresh()->next_due_at->toDateString());

        try {
            AssetMaintenanceSchedule::unlocking(['next_due_at'], function () use ($schedule): void {
                $schedule->last_maintained_at = '2026-09-09';
                $schedule->save();
            });
            $this->fail('last_maintained_at tidak dibuka, perubahannya seharusnya ditolak.');
        } catch (MaintenanceScheduleException) {
            $this->assertNull($schedule->fresh()->last_maintained_at);
        }
    }

    public function test_the_lock_is_restored_after_unlocking_even_on_exception(): void
    {
        $schedule = $this->schedule();

        try {
            AssetMaintenanceSchedule::unlocking(['next_due_at'], function (): void {
                throw new RuntimeException('gagal di tengah');
            });
            $this->fail('Pengecualian seharusnya diteruskan.');
        } catch (RuntimeException) {
            // diharapkan
        }

        $this->assertFalse(AssetMaintenanceSchedule::isUnlocked('next_due_at'));
        $schedule->next_due_at = '2027-05-05';
        $this->expectException(MaintenanceScheduleException::class);
        $schedule->save();
    }

    public function test_only_guarded_columns_can_be_unlocked_and_asset_id_never(): void
    {
        foreach (['is_active', 'asset_id'] as $column) {
            try {
                AssetMaintenanceSchedule::unlocking([$column], fn () => null);
                $this->fail("Kolom {$column} tidak boleh dibuka.");
            } catch (MaintenanceScheduleException) {
                // diharapkan
            }
        }

        $this->assertTrue(true);
    }

    // G2
    public function test_mass_writes_on_guarded_columns_deletes_and_upserts_are_refused_but_free_columns_pass(): void
    {
        $asset = $this->asset();
        $schedule = $this->schedule($asset);

        foreach ([
            'query update' => fn () => AssetMaintenanceSchedule::query()->update(['next_due_at' => '2027-05-05']),
            'relation update' => fn () => $asset->maintenanceSchedule()->update(['next_due_at' => '2027-05-05']),
            'last_maintained_at' => fn () => AssetMaintenanceSchedule::query()->update(['last_maintained_at' => '2026-09-09']),
            'asset_id' => fn () => AssetMaintenanceSchedule::query()->update(['asset_id' => $asset->id]),
            'delete' => fn () => AssetMaintenanceSchedule::query()->delete(),
            'relation delete' => fn () => $asset->maintenanceSchedule()->delete(),
            'forceDelete' => fn () => AssetMaintenanceSchedule::query()->forceDelete(),
            'upsert' => fn () => AssetMaintenanceSchedule::query()->upsert([['id' => $schedule->id]], ['id']),
        ] as $name => $attempt) {
            try {
                $attempt();
                $this->fail("{$name} seharusnya ditolak.");
            } catch (MaintenanceScheduleException) {
                // diharapkan
            }
        }

        $this->assertSame('2026-11-30', $schedule->fresh()->next_due_at->toDateString());
        $this->assertSame(1, AssetMaintenanceSchedule::query()->count());

        $this->assertSame(1, AssetMaintenanceSchedule::query()->update(['is_active' => false]));
        $this->assertFalse($schedule->fresh()->is_active);
    }

    // G3
    public function test_a_schedule_cannot_be_deleted_nor_moved_to_another_asset(): void
    {
        $schedule = $this->schedule();

        try {
            $schedule->delete();
            $this->fail('Hapus permanen seharusnya ditolak.');
        } catch (MaintenanceScheduleException) {
            $this->assertNotNull(AssetMaintenanceSchedule::query()->find($schedule->id));
        }

        $original = $schedule->asset_id;
        $schedule->asset_id = $this->asset()->id;

        try {
            $schedule->save();
            $this->fail('Pindah aset seharusnya ditolak.');
        } catch (MaintenanceScheduleException) {
            $this->assertSame($original, $schedule->fresh()->asset_id);
        }
    }

    // G3 (tenant_id tidak berpindah)
    public function test_the_tenant_of_a_schedule_never_changes(): void
    {
        $schedule = $this->schedule();

        $schedule->tenant_id = $this->other->id;
        try {
            $schedule->save();
            $this->fail('Pindah tenant seharusnya ditolak.');
        } catch (MaintenanceScheduleException) {
            // diharapkan
        }

        try {
            AssetMaintenanceSchedule::query()->update(['tenant_id' => $this->other->id]);
            $this->fail('Update massal tenant_id seharusnya ditolak.');
        } catch (MaintenanceScheduleException) {
            // diharapkan
        }

        $this->assertSame($this->tenant->id, $schedule->fresh()->tenant_id);
        $this->assertSame(0, AssetMaintenanceSchedule::query()->withoutGlobalScopes()->where('tenant_id', $this->other->id)->count());
    }

    // S15
    public function test_create_with_an_asset_of_another_tenant_is_refused_and_never_adopts_its_tenant(): void
    {
        $otherAsset = $this->asset($this->other);

        try {
            AssetMaintenanceSchedule::create([
                'asset_id' => $otherAsset->id,
                'interval_type' => IntervalType::Once,
                'next_due_at' => '2027-01-01',
            ]);
            $this->fail('Jadwal untuk aset tenant lain seharusnya ditolak.');
        } catch (MaintenanceScheduleException) {
            $this->assertSame(0, AssetMaintenanceSchedule::query()->withoutGlobalScopes()->count());
        }
    }

    public function test_a_tenant_different_from_the_asset_tenant_is_refused(): void
    {
        $this->expectException(MaintenanceScheduleException::class);

        AssetMaintenanceSchedule::factory()->create([
            'asset_id' => $this->asset()->id,
            'tenant_id' => $this->other->id,
        ]);
    }

    // S16
    public function test_a_query_only_returns_schedules_of_the_active_tenant_and_needs_a_tenant(): void
    {
        $mine = $this->schedule();
        $theirs = AssetMaintenanceSchedule::factory()->create(['asset_id' => $this->asset($this->other)->id]);

        $this->assertSame(1, AssetMaintenanceSchedule::query()->count());
        $this->assertSame([$mine->id], AssetMaintenanceSchedule::query()->pluck('id')->all());
        $this->assertNull(AssetMaintenanceSchedule::query()->find($theirs->id));

        app(TenantContext::class)->forget();

        $this->expectException(TenantContextMissingException::class);
        AssetMaintenanceSchedule::query()->get();
    }

    // S26
    public function test_the_migration_rolls_back_and_forward_twice_without_error(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->markTestSkipped('DDL MySQL memutus transaksi RefreshDatabase; naik-turun MySQL dibuktikan M62.');
        }

        for ($round = 1; $round <= 2; $round++) {
            $this->assertSame(0, Artisan::call('migrate:rollback', ['--path' => self::MIGRATION, '--force' => true]), "rollback ronde {$round}");
            $this->assertFalse(Schema::hasTable('asset_maintenance_schedules'), "tabel hilang setelah rollback ronde {$round}");

            $this->assertSame(0, Artisan::call('migrate', ['--path' => self::MIGRATION, '--force' => true]), "migrate ronde {$round}");
            $this->assertTrue(Schema::hasTable('asset_maintenance_schedules'), "tabel ada setelah migrate ronde {$round}");
        }
    }
}
