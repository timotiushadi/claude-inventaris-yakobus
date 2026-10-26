<?php

namespace Tests\Feature\Maintenance;

use App\Models\Asset;
use App\Models\AssetMaintenance;
use App\Models\AssetMaintenanceSchedule;
use App\Models\User;
use App\Models\WorkType;
use App\Support\Maintenance\MaintenanceRecordPayload;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\PreparesChildItemTests;
use Tests\TestCase;

/**
 * Checkpoint 6.3a (R25, R26) -- prop Riwayat Pemeliharaan dan data dialog Catat di Detail Aset:
 * daftar putih bentuk payload, urutan dan batas, biaya/pencatat hanya bagi `maintenance.view` (K9),
 * pilihan Jenis Pekerjaan, jadwal aktif untuk dialog, dan jumlah query tetap.
 */
class AssetDetailMaintenanceRecordTest extends TestCase
{
    use PreparesChildItemTests, RefreshDatabase;

    private const RECORD_KEYS = [
        'id', 'maintenance_date', 'work_type_name', 'cost', 'condition_note',
        'photo_before_url', 'photo_after_url', 'created_by_name', 'created_at',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedChildItemWorld();
        app(TenantContext::class)->set($this->tenant);
        $this->travelTo(Carbon::parse('2026-10-26 10:00:00', 'Asia/Jakarta'));
    }

    protected function tearDown(): void
    {
        $this->travelBack();

        parent::tearDown();
    }

    /**
     * @return array<string, mixed>
     */
    private function props(string $role, Asset $asset): array
    {
        $props = [];
        $this->actingAsRole($role)->get(route('assets.show', $asset))->assertOk()
            ->assertInertia(function (Assert $page) use (&$props): void {
                $props = $page->toArray()['props'];
            });

        return $props;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function record(Asset $asset, array $attributes = []): AssetMaintenance
    {
        return AssetMaintenance::factory()->create(['asset_id' => $asset->id, ...$attributes]);
    }

    // R25
    public function test_the_payload_is_empty_without_records(): void
    {
        $this->assertSame([], $this->props('admin', $this->asset())['maintenance_records']);
    }

    public function test_the_record_payload_is_exactly_the_whitelist_and_a_discarded_work_type_still_shows(): void
    {
        $asset = $this->asset();
        $workType = WorkType::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Servis Genset']);
        $record = $this->record($asset, [
            'master_work_type_id' => $workType->id, 'cost' => '150000.50', 'condition_note' => 'Oli diganti.',
            'maintenance_date' => '2026-10-20',
        ]);
        // Dibuang di luar event model: penolakan buang karena dipakai dibuktikan di MaintenanceRecordUsageTest.
        DB::table('master_work_types')->where('id', $workType->id)->update(['deleted_at' => now()]);

        $rows = $this->props('admin', $asset)['maintenance_records'];

        $this->assertCount(1, $rows);
        $this->assertSame(self::RECORD_KEYS, array_keys($rows[0]));
        $this->assertSame('Servis Genset', $rows[0]['work_type_name']);
        $this->assertSame('150000.50', $rows[0]['cost']);
        $this->assertSame($record->id, $rows[0]['id']);
        $this->assertSame('2026-10-20', $rows[0]['maintenance_date']);
        $this->assertNotNull($rows[0]['created_by_name']);
        $this->assertNull($rows[0]['photo_before_url']);
    }

    public function test_records_are_ordered_by_date_then_created_time_and_limited_to_fifty(): void
    {
        $asset = $this->asset();
        $old = $this->record($asset, ['maintenance_date' => '2026-01-05']);
        $newest = $this->record($asset, ['maintenance_date' => '2026-09-01']);
        $this->travelTo(Carbon::parse('2026-10-26 11:00:00', 'Asia/Jakarta'));
        $sameDateLater = $this->record($asset, ['maintenance_date' => '2026-09-01']);

        $ids = array_column($this->props('admin', $asset)['maintenance_records'], 'id');
        $this->assertSame([$sameDateLater->id, $newest->id, $old->id], $ids);

        AssetMaintenance::factory()->count(52)->create(['asset_id' => $asset->id, 'maintenance_date' => '2026-06-01']);
        $this->assertCount(50, $this->props('admin', $asset)['maintenance_records']);
    }

    public function test_cost_and_recorder_name_are_sent_to_every_asset_view_holder_without_maintenance_view(): void
    {
        $asset = $this->asset();
        $creator = User::factory()->create(['name' => 'Petugas Uji']);
        $this->record($asset, ['cost' => '99.00', 'created_by' => $creator->id]);
        $viewer = $this->userWithRole($this->tenant, $this->roleWith('pelihat_aset', ['asset.view']));

        $props = [];
        $this->actingAs($viewer)->withSession([TenantContext::SESSION_KEY => $this->tenant->id])
            ->get(route('assets.show', $asset))->assertOk()
            ->assertInertia(function (Assert $page) use (&$props): void {
                $props = $page->toArray()['props'];
            });

        $row = $props['maintenance_records'][0];
        $this->assertSame(self::RECORD_KEYS, array_keys($row));
        // Sejak 6.3b (keputusan pemilik a = B, bunyi G-211): biaya dan pencatat untuk SEMUA pemegang asset.view.
        $this->assertSame('99.00', $row['cost']);
        $this->assertSame('Petugas Uji', $row['created_by_name']);
        $this->assertNotNull($row['work_type_name']);
        $this->assertFalse($props['can']['record_maintenance']);
        $this->assertContains('maintenance_history', $props['tabs']);
        $this->assertNotContains('schedule', $props['tabs']);
    }

    public function test_an_auditor_sees_the_history_tab_and_a_filled_record_but_cannot_record(): void
    {
        $asset = $this->asset();
        $creator = User::factory()->create(['name' => 'Petugas Auditor']);
        $this->record($asset, ['cost' => '1250000.50', 'created_by' => $creator->id]);

        $props = $this->props('auditor', $asset);

        $this->assertContains('maintenance_history', $props['tabs']);
        $this->assertNotContains('schedule', $props['tabs']);
        $this->assertCount(1, $props['maintenance_records']);
        $this->assertSame('1250000.50', $props['maintenance_records'][0]['cost']);
        $this->assertSame('Petugas Auditor', $props['maintenance_records'][0]['created_by_name']);
        $this->assertFalse($props['can']['record_maintenance']);
    }

    public function test_the_records_are_null_for_a_user_without_asset_view(): void
    {
        $asset = $this->asset();
        $this->record($asset);
        $user = $this->userWithRole($this->tenant, $this->roleWith('tanpa_lihat_aset', ['maintenance.view']));

        $this->assertNull(app(MaintenanceRecordPayload::class)->for($user, $asset->load('status'))['maintenance_records']);
    }

    public function test_the_query_count_does_not_depend_on_the_number_of_records(): void
    {
        $asset = $this->asset();
        // Dengan nol catatan Eloquent melewati pemuatan relasi, jadi pembanding terkecil adalah satu catatan.
        $this->record($asset);
        $this->props('admin', $asset);

        $one = $this->countQueries($asset);

        foreach (range(1, 5) as $ignored) {
            $this->record($asset, ['created_by' => User::factory()->create()->id]);
        }
        $this->assertCount(6, $this->props('admin', $asset)['maintenance_records']);

        $this->assertSame($one, $this->countQueries($asset));
    }

    private function countQueries(Asset $asset): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAsRole('admin')->get(route('assets.show', $asset))->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }

    // R26
    public function test_the_dialog_data_follows_the_role_and_the_schedule(): void
    {
        $asset = $this->asset();
        WorkType::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Zeta']);
        WorkType::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Alfa']);
        WorkType::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Nonaktif', 'is_active' => false]);
        WorkType::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Dibuang'])->delete();
        WorkType::factory()->create(['tenant_id' => $this->other->id, 'name' => 'Milik JP']);

        $admin = $this->props('admin', $asset);
        $this->assertTrue($admin['can']['record_maintenance']);
        $this->assertSame(['Alfa', 'Zeta'], array_column($admin['maintenance_record_options'], 'name'));
        $this->assertSame(['id', 'name'], array_keys($admin['maintenance_record_options'][0]));
        $this->assertNull($admin['maintenance_record_schedule']);
        $this->assertNull($admin['maintenance_record_locked_reason']);

        foreach (['auditor', 'bendahara'] as $role) {
            $props = $this->props($role, $asset);
            $this->assertFalse($props['can']['record_maintenance']);
            $this->assertNull($props['maintenance_record_options']);
            $this->assertNull($props['maintenance_record_schedule']);
        }

        $schedule = AssetMaintenanceSchedule::factory()->create(['asset_id' => $asset->id, 'next_due_at' => '2026-11-30']);
        $this->assertTrue($schedule->fresh()->is_active);
        $this->assertSame(
            ['next_due_at' => '2026-11-30', 'is_active' => true],
            $this->props('admin', $asset)['maintenance_record_schedule'],
        );

        DB::table('asset_maintenance_schedules')->where('id', $schedule->id)->update(['is_active' => false]);
        $this->assertNull($this->props('admin', $asset)['maintenance_record_schedule']);
    }

    public function test_the_locked_reason_is_sent_to_a_recorder_when_the_asset_is_held_by_a_process(): void
    {
        $asset = $this->asset(statusCode: 'DIHAPUS');

        $this->assertSame(
            __('validation.custom.maintenance_record.asset_locked'),
            $this->props('admin', $asset)['maintenance_record_locked_reason'],
        );
        $this->assertNull($this->props('auditor', $asset)['maintenance_record_locked_reason']);
    }
}
