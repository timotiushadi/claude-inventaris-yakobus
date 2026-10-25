<?php

namespace Tests\Feature\Maintenance;

use App\Enums\IntervalBasis;
use App\Enums\IntervalType;
use App\Exceptions\MaintenanceScheduleException;
use App\Models\Asset;
use App\Models\AssetMaintenanceSchedule;
use App\Models\MasterStatus;
use App\Models\Role;
use App\Models\User;
use App\Support\Assets\ChildItems\ChildItemEditor;
use App\Support\Authorization\AbilityResolver;
use App\Support\Maintenance\MaintenanceScheduleEditor;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\PreparesChildItemTests;
use Tests\TestCase;

/**
 * Checkpoint 6.2a -- penulis Jadwal Pemeliharaan (`PUT assets/{asset}/maintenance-schedule`):
 * buat-atau-ubah, aturan isian, status aset milik proses, isolasi tenant, paritas dengan
 * Item Anak Tipe A, dan konflik pembuatan ganda (FR-12 Jalur A, BR-169, DD-47).
 */
class MaintenanceScheduleSaveTest extends TestCase
{
    use PreparesChildItemTests, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedChildItemWorld();
        app(TenantContext::class)->set($this->tenant);
        // 25 Oktober 2026, 10:00 WIB.
        $this->travelTo(Carbon::parse('2026-10-25 10:00:00', 'Asia/Jakarta'));
    }

    protected function tearDown(): void
    {
        $this->travelBack();

        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'interval_type' => 'month',
            'interval_value' => 3,
            'interval_basis' => 'due',
            'next_due_at' => '2026-11-30',
            'last_maintained_at' => '2026-08-30',
            ...$overrides,
        ];
    }

    private function url(Asset $asset): string
    {
        return route('assets.maintenance-schedule.update', $asset);
    }

    // S6
    public function test_an_admin_creates_the_first_schedule_with_the_anchor_of_the_first_due_date(): void
    {
        $asset = $this->asset();

        $response = $this->actingAsRole('admin')->put($this->url($asset), $this->payload());

        $response->assertRedirect(route('assets.show', $asset));
        $this->assertSame(1, AssetMaintenanceSchedule::query()->count());

        $row = AssetMaintenanceSchedule::query()->firstOrFail();
        $this->assertSame($this->tenant->id, $row->tenant_id);
        $this->assertSame($asset->id, $row->asset_id);
        $this->assertSame(IntervalType::Month, $row->interval_type);
        $this->assertSame(3, $row->interval_value);
        $this->assertSame(IntervalBasis::DueDate, $row->interval_basis);
        $this->assertSame(30, $row->anchor_day);
        $this->assertNull($row->anchor_month);
        $this->assertSame('2026-11-30', $row->next_due_at->toDateString());
        $this->assertSame('2026-08-30', $row->last_maintained_at->toDateString());
        $this->assertTrue($row->is_active);
        $this->assertNotNull($row->created_by);
        $this->assertSame($row->created_by, $row->updated_by);
    }

    // S7
    public function test_a_second_save_changes_the_same_row_and_keeps_its_creator(): void
    {
        $asset = $this->asset();
        $this->actingAsRole('admin')->put($this->url($asset), $this->payload());
        $creator = AssetMaintenanceSchedule::query()->firstOrFail()->created_by;

        $this->actingAsRole('inventaris')->put($this->url($asset), $this->payload([
            'interval_type' => 'week', 'interval_value' => 2, 'interval_basis' => 'paid', 'next_due_at' => '2026-12-01',
        ]))->assertRedirect(route('assets.show', $asset));

        $this->assertSame(1, AssetMaintenanceSchedule::query()->count());
        $row = AssetMaintenanceSchedule::query()->firstOrFail();
        $this->assertSame(IntervalType::Week, $row->interval_type);
        $this->assertSame(2, $row->interval_value);
        $this->assertSame(IntervalBasis::PaidDate, $row->interval_basis);
        $this->assertSame('2026-12-01', $row->next_due_at->toDateString());
        $this->assertNull($row->anchor_month);
        $this->assertNull($row->anchor_day);
        $this->assertSame($creator, $row->created_by);
        $this->assertNotSame($creator, $row->updated_by);
    }

    // S9
    public function test_once_drops_value_and_basis(): void
    {
        $this->actingAsRole('admin')->put($this->url($this->asset()), $this->payload([
            'interval_type' => 'once', 'interval_value' => 5, 'interval_basis' => 'paid',
        ]))->assertSessionHasNoErrors();

        $row = AssetMaintenanceSchedule::query()->firstOrFail();
        $this->assertSame(IntervalType::Once, $row->interval_type);
        $this->assertNull($row->interval_value);
        $this->assertNull($row->interval_basis);
    }

    public function test_last_maintained_at_is_optional_and_can_be_cleared(): void
    {
        $asset = $this->asset();
        $admin = $this->actingAsRole('admin');
        $admin->put($this->url($asset), $this->payload());
        $this->assertNotNull(AssetMaintenanceSchedule::query()->firstOrFail()->last_maintained_at);

        $admin->put($this->url($asset), $this->payload(['last_maintained_at' => null]))->assertSessionHasNoErrors();

        $this->assertNull(AssetMaintenanceSchedule::query()->firstOrFail()->last_maintained_at);
    }

    // A2: arti PUT -- kunci yang tidak dikirim tidak berubah; null eksplisit mengosongkan.
    public function test_an_unsent_last_maintained_at_keeps_the_stored_value_but_an_explicit_null_clears_it(): void
    {
        $asset = $this->asset();
        $admin = $this->actingAsRole('admin');
        $admin->put($this->url($asset), $this->payload(['last_maintained_at' => '2026-08-30']));

        $withoutLast = $this->payload(['interval_value' => 6]);
        unset($withoutLast['last_maintained_at']);
        $admin->put($this->url($asset), $withoutLast)->assertSessionHasNoErrors();

        $row = AssetMaintenanceSchedule::query()->firstOrFail();
        $this->assertSame(6, $row->interval_value);
        $this->assertSame('2026-08-30', $row->last_maintained_at->toDateString());

        $admin->put($this->url($asset), $this->payload(['last_maintained_at' => null]))->assertSessionHasNoErrors();
        $this->assertNull(AssetMaintenanceSchedule::query()->firstOrFail()->last_maintained_at);
    }

    public function test_an_unsent_last_maintained_at_on_creation_stays_empty(): void
    {
        $body = $this->payload();
        unset($body['last_maintained_at']);

        $this->actingAsRole('admin')->put($this->url($this->asset()), $body)->assertSessionHasNoErrors();

        $this->assertNull(AssetMaintenanceSchedule::query()->firstOrFail()->last_maintained_at);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function invalidInput(): array
    {
        return [
            'nilai nol' => [['interval_value' => 0], 'interval_value'],
            'nilai 101' => [['interval_value' => 101], 'interval_value'],
            'nilai bukan angka' => [['interval_value' => 'x'], 'interval_value'],
            'basis kosong' => [['interval_basis' => ''], 'interval_basis'],
            'jenis kosong' => [['interval_type' => ''], 'interval_type'],
            'jenis tak dikenal' => [['interval_type' => 'decade'], 'interval_type'],
            'tenggat 1999-12-31' => [['next_due_at' => '1999-12-31'], 'next_due_at'],
            'tenggat 2100-01-01' => [['next_due_at' => '2100-01-01'], 'next_due_at'],
            'tenggat 2026-02-30' => [['next_due_at' => '2026-02-30'], 'next_due_at'],
            'tenggat kosong' => [['next_due_at' => null], 'next_due_at'],
            'terakhir besok' => [['last_maintained_at' => '2026-10-26'], 'last_maintained_at'],
            'terakhir 1999-12-31' => [['last_maintained_at' => '1999-12-31'], 'last_maintained_at'],
        ];
    }

    /**
     * @param  array<string, mixed>  $override
     */
    // S10
    #[DataProvider('invalidInput')]
    public function test_invalid_input_is_refused_on_exactly_its_field_and_writes_nothing(array $override, string $field): void
    {
        $response = $this->actingAsRole('admin')->put($this->url($this->asset()), $this->payload($override));

        $response->assertSessionHasErrors([$field]);
        $this->assertSame([$field], array_keys(session('errors')->getBag('default')->toArray()));
        $this->assertSame(0, AssetMaintenanceSchedule::query()->count());
    }

    // S11
    public function test_today_in_wib_is_accepted_and_tomorrow_refused(): void
    {
        // 18:30 UTC = 01:30 WIB tanggal berikutnya: hari ini WIB adalah 25 Oktober.
        Carbon::setTestNow(Carbon::parse('2026-10-24 18:30:00', 'UTC'));
        $asset = $this->asset();
        $admin = $this->actingAsRole('admin');

        $admin->put($this->url($asset), $this->payload(['last_maintained_at' => '2026-10-25']))->assertSessionHasNoErrors();
        $this->assertSame('2026-10-25', AssetMaintenanceSchedule::query()->firstOrFail()->last_maintained_at->toDateString());

        $admin->put($this->url($asset), $this->payload(['last_maintained_at' => '2026-10-26']))->assertSessionHasErrors('last_maintained_at');
        $this->assertSame('2026-10-25', AssetMaintenanceSchedule::query()->firstOrFail()->last_maintained_at->toDateString());
    }

    // S12
    public function test_a_process_owned_status_refuses_the_write_with_422_on_asset(): void
    {
        $asset = $this->asset([], null, 'DIHAPUS');

        $this->actingAsRole('admin')->put($this->url($asset), $this->payload())->assertSessionHasErrors('asset');

        $this->assertSame(0, AssetMaintenanceSchedule::query()->count());
    }

    public function test_a_locking_status_added_by_the_admin_is_not_process_owned_and_the_name_is_irrelevant(): void
    {
        // Dibaca dari penanda `is_system` + `mengunci_transaksi` (BR-165), bukan nama.
        $custom = MasterStatus::factory()->create(['name' => 'Dihapus', 'mengunci_transaksi' => true, 'is_system' => false]);
        $asset = $this->asset(['master_status_id' => $custom->id]);

        $this->actingAsRole('admin')->put($this->url($asset), $this->payload())->assertSessionHasNoErrors();

        $this->assertSame(1, AssetMaintenanceSchedule::query()->count());
    }

    public function test_an_active_purchase_order_or_loan_does_not_block_the_schedule(): void
    {
        $asset = $this->asset(['is_on_loan' => true]);

        $this->actingAsRole('admin')->put($this->url($asset), $this->payload())->assertSessionHasNoErrors();

        $this->assertSame(1, AssetMaintenanceSchedule::query()->count());
    }

    // S13
    public function test_deactivating_and_reactivating_keeps_one_row(): void
    {
        $asset = $this->asset();
        $admin = $this->actingAsRole('admin');
        $admin->put($this->url($asset), $this->payload());

        $admin->put($this->url($asset), $this->payload(['is_active' => false]));
        $this->assertFalse(AssetMaintenanceSchedule::query()->firstOrFail()->is_active);

        $admin->put($this->url($asset), $this->payload(['is_active' => true]));
        $this->assertSame(1, AssetMaintenanceSchedule::query()->count());
        $this->assertTrue(AssetMaintenanceSchedule::query()->firstOrFail()->is_active);
    }

    // S14
    public function test_an_asset_of_another_tenant_is_not_found_and_nothing_is_written(): void
    {
        $theirs = $this->asset([], $this->other);

        $this->actingAsRole('admin')->put($this->url($theirs), $this->payload())->assertNotFound();

        $this->assertSame(0, AssetMaintenanceSchedule::query()->withoutGlobalScopes()->count());
    }

    // S5
    public function test_anchor_rules_match_the_type_a_child_item_for_both_writers(): void
    {
        $user = User::factory()->create();
        $child = app(ChildItemEditor::class)->create($this->asset(), $this->definition([
            'interval_type' => 'month', 'interval_value' => 1, 'interval_basis' => 'due', 'due_date' => '2026-01-31',
        ]), $user);
        $scheduleAsset = $this->asset();
        $schedule = app(MaintenanceScheduleEditor::class)->save($scheduleAsset, $this->payload([
            'interval_type' => 'month', 'interval_value' => 1, 'interval_basis' => 'due', 'next_due_at' => '2026-01-31', 'last_maintained_at' => null,
        ]), $user);

        $this->assertSame($child->anchor_day, $schedule->anchor_day);
        $this->assertSame($child->anchor_month, $schedule->anchor_month);

        // Periode terakhir sudah dijepit ke 28 Feb sementara jangkarnya tetap 31 (keadaan setelah penuntasan):
        // jenis berganti harus mempertahankan hari 31, bukan menurunkan 28 dari periode itu.
        DB::table('asset_child_items')->where('id', $child->id)->update(['due_date' => '2026-02-28']);
        DB::table('asset_maintenance_schedules')->where('id', $schedule->id)->update(['next_due_at' => '2026-02-28']);

        $child = app(ChildItemEditor::class)->update($child->fresh(), ['interval_type' => 'fixed_yearly'], $user);
        $schedule = app(MaintenanceScheduleEditor::class)->save($scheduleAsset, $this->payload([
            'interval_type' => 'fixed_yearly', 'interval_value' => 1, 'interval_basis' => 'due', 'next_due_at' => '2026-02-28', 'last_maintained_at' => null,
        ]), $user);

        $this->assertSame([$child->anchor_day, $child->anchor_month], [$schedule->anchor_day, $schedule->anchor_month]);
        $this->assertNotNull($schedule->anchor_month);
    }

    public function test_the_anchor_is_kept_when_only_other_fields_change_and_rederived_when_the_due_date_changes(): void
    {
        $user = User::factory()->create();
        $asset = $this->asset();
        $editor = app(MaintenanceScheduleEditor::class);
        $editor->save($asset, $this->payload(['next_due_at' => '2026-01-31', 'last_maintained_at' => null]), $user);

        $editor->save($asset, $this->payload(['next_due_at' => '2026-01-31', 'interval_value' => 6, 'last_maintained_at' => null]), $user);
        $this->assertSame(31, AssetMaintenanceSchedule::query()->firstOrFail()->anchor_day);

        $editor->save($asset, $this->payload(['next_due_at' => '2026-02-14', 'last_maintained_at' => null]), $user);
        $this->assertSame(14, AssetMaintenanceSchedule::query()->firstOrFail()->anchor_day);
    }

    // Konflik: dua pembuat jadwal pertama berlomba (UNIQUE asset_id sebagai lapis terakhir).
    public function test_a_unique_violation_while_creating_becomes_a_conflict(): void
    {
        $asset = $this->asset();
        $user = User::factory()->create();

        AssetMaintenanceSchedule::creating(function (AssetMaintenanceSchedule $schedule) use ($asset): void {
            DB::table('asset_maintenance_schedules')->insert([
                'id' => (string) Str::uuid(),
                'tenant_id' => $asset->tenant_id,
                'asset_id' => $asset->id,
                'interval_type' => 'once',
                'next_due_at' => '2027-01-01',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        try {
            app(MaintenanceScheduleEditor::class)->save($asset, $this->payload(), $user);
            $this->fail('Pembuatan ganda seharusnya menjadi konflik.');
        } catch (MaintenanceScheduleException $e) {
            $this->assertSame(MaintenanceScheduleException::REASON_CONFLICT, $e->reason);
        } finally {
            AssetMaintenanceSchedule::clearBootedModels();
        }
    }

    public function test_a_conflict_is_a_303_toast_not_a_validation_error(): void
    {
        $asset = $this->asset();
        $this->mock(MaintenanceScheduleEditor::class)
            ->shouldReceive('save')->once()->andThrow(MaintenanceScheduleException::conflict());

        $this->actingAsRole('admin')->from(route('assets.show', $asset))
            ->put($this->url($asset), $this->payload())
            ->assertStatus(303)
            ->assertSessionHasNoErrors();
    }

    // S18
    /**
     * @return array<string, array{0: string, 1: int}>
     */
    public static function writeRoles(): array
    {
        return [
            'admin' => ['admin', 302],
            'inventaris' => ['inventaris', 302],
            'sarpras' => ['sarpras', 302],
            'bendahara' => ['bendahara', 403],
            'sekretariat' => ['sekretariat', 403],
            'romo' => ['romo', 403],
            'auditor' => ['auditor', 403],
        ];
    }

    #[DataProvider('writeRoles')]
    public function test_only_the_three_managing_roles_may_write(string $role, int $status): void
    {
        $this->actingAsRole($role)->put($this->url($this->asset()), $this->payload())->assertStatus($status);

        $this->assertSame($status === 302 ? 1 : 0, AssetMaintenanceSchedule::query()->count());
    }

    public function test_a_guest_is_sent_to_login(): void
    {
        $this->put($this->url($this->asset()), $this->payload())->assertRedirect(route('login'));
    }

    // S19: pembeda utama dari `asset.child-item.manage`
    public function test_a_custom_role_with_child_item_manage_but_without_asset_manage_is_refused(): void
    {
        $role = $this->roleWith('kustom-item-anak', ['asset.view', 'asset.child-item.manage', 'maintenance.view']);
        $user = $this->userWithRole($this->tenant, $role);
        app(AbilityResolver::class)->flush();

        $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $this->tenant->id])
            ->put($this->url($this->asset()), $this->payload())->assertForbidden();

        $this->assertSame(0, AssetMaintenanceSchedule::query()->count());
        $this->assertNotNull(Role::query()->where('code', 'kustom-item-anak')->first());
    }

    // Keputusan pemilik 25 Okt 2026: jadwal pada aset milik proses boleh dinonaktifkan, dan hanya itu.
    private function lockAssetByProcess(Asset $asset): void
    {
        DB::table('assets')->where('id', $asset->id)->update(['master_status_id' => $this->statusOf('DIHAPUS')->id]);
    }

    public function test_deactivating_a_schedule_on_a_process_owned_asset_changes_only_is_active(): void
    {
        $asset = $this->asset();
        $admin = $this->actingAsRole('admin');
        $admin->put($this->url($asset), $this->payload());
        $before = AssetMaintenanceSchedule::query()->firstOrFail();
        $this->lockAssetByProcess($asset);

        $admin->put($this->url($asset), $this->payload([
            'is_active' => false, 'interval_type' => 'week', 'interval_value' => 7, 'interval_basis' => 'paid',
            'next_due_at' => '2027-05-05', 'last_maintained_at' => '2026-09-09',
        ]))->assertSessionHasNoErrors();

        $after = AssetMaintenanceSchedule::query()->firstOrFail();
        $this->assertFalse($after->is_active);
        $this->assertSame(IntervalType::Month, $after->interval_type);
        $this->assertSame(3, $after->interval_value);
        $this->assertSame(IntervalBasis::DueDate, $after->interval_basis);
        $this->assertSame('2026-11-30', $after->next_due_at->toDateString());
        $this->assertSame('2026-08-30', $after->last_maintained_at->toDateString());
        $this->assertSame($before->anchor_day, $after->anchor_day);
    }

    public function test_reactivating_or_changing_other_fields_on_a_process_owned_asset_is_refused_and_so_is_a_missing_schedule(): void
    {
        $asset = $this->asset();
        $admin = $this->actingAsRole('admin');
        $admin->put($this->url($asset), $this->payload(['is_active' => false]));
        $this->lockAssetByProcess($asset);

        $admin->put($this->url($asset), $this->payload(['is_active' => true]))->assertSessionHasErrors('asset');
        $admin->put($this->url($asset), $this->payload(['interval_value' => 9]))->assertSessionHasErrors('asset');

        $row = AssetMaintenanceSchedule::query()->firstOrFail();
        $this->assertFalse($row->is_active);
        $this->assertSame(3, $row->interval_value);

        $other = $this->asset([], null, 'DIHAPUS');
        $admin->put($this->url($other), $this->payload(['is_active' => false]))->assertSessionHasErrors('asset');
        $this->assertSame(1, AssetMaintenanceSchedule::query()->count());
    }

    /**
     * @return array<string, array{0: string, 1: ?string, 2: bool}>
     */
    public static function dueVersusLast(): array
    {
        return [
            'sama ditolak' => ['2026-10-20', '2026-10-20', false],
            'lebih awal ditolak' => ['2026-10-19', '2026-10-20', false],
            'lebih akhir diterima' => ['2026-10-21', '2026-10-20', true],
            'last kosong diterima' => ['2026-01-01', null, true],
        ];
    }

    // G-223: tenggat berikutnya STRICT setelah pemeliharaan terakhir (keputusan pemilik; tafsir strict arsitek).
    #[DataProvider('dueVersusLast')]
    public function test_the_next_due_date_must_be_strictly_after_the_last_maintenance(string $due, ?string $last, bool $accepted): void
    {
        $response = $this->actingAsRole('admin')->put($this->url($this->asset()), $this->payload([
            'next_due_at' => $due, 'last_maintained_at' => $last,
        ]));

        if ($accepted) {
            $response->assertSessionHasNoErrors();
            $this->assertSame(1, AssetMaintenanceSchedule::query()->count());
        } else {
            $response->assertSessionHasErrors('next_due_at');
            $this->assertSame(0, AssetMaintenanceSchedule::query()->count());
        }
    }

    public function test_an_unsent_last_maintained_at_is_compared_with_the_stored_value(): void
    {
        $asset = $this->asset();
        $admin = $this->actingAsRole('admin');
        $admin->put($this->url($asset), $this->payload(['last_maintained_at' => '2026-10-20', 'next_due_at' => '2026-11-30']));

        $body = $this->payload(['next_due_at' => '2026-10-20']);
        unset($body['last_maintained_at']);
        $admin->put($this->url($asset), $body)->assertSessionHasErrors('next_due_at');
        $this->assertSame('2026-11-30', AssetMaintenanceSchedule::query()->firstOrFail()->next_due_at->toDateString());

        $body['next_due_at'] = '2026-10-21';
        $admin->put($this->url($asset), $body)->assertSessionHasNoErrors();
        $this->assertSame('2026-10-21', AssetMaintenanceSchedule::query()->firstOrFail()->next_due_at->toDateString());
    }

    // Keputusan pemilik 25 Okt 2026: menulis jadwal mensyaratkan asset.manage DAN maintenance.view.
    public function test_writing_needs_both_asset_manage_and_maintenance_view(): void
    {
        $manageOnly = $this->roleWith('kustom-manage-saja', ['asset.view', 'asset.manage']);
        $both = $this->roleWith('kustom-manage-dan-lihat', ['asset.view', 'asset.manage', 'maintenance.view']);
        app(AbilityResolver::class)->flush();

        $asManageOnly = $this->userWithRole($this->tenant, $manageOnly);
        $this->actingAs($asManageOnly)->withSession([TenantContext::SESSION_KEY => $this->tenant->id])
            ->put($this->url($this->asset()), $this->payload())->assertForbidden();
        $this->assertSame(0, AssetMaintenanceSchedule::query()->count());

        $asBoth = $this->userWithRole($this->tenant, $both);
        $this->actingAs($asBoth)->withSession([TenantContext::SESSION_KEY => $this->tenant->id])
            ->put($this->url($this->asset()), $this->payload())->assertRedirect();
        $this->assertSame(1, AssetMaintenanceSchedule::query()->count());
    }
}
