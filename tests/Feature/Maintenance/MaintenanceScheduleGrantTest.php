<?php

namespace Tests\Feature\Maintenance;

use App\Enums\GrantBaStatus;
use App\Enums\InterTenantTransferStatus as S;
use App\Enums\TaxGroup;
use App\Exceptions\MaintenanceScheduleException;
use App\Models\Asset;
use App\Models\AssetDraft;
use App\Models\AssetMaintenanceSchedule;
use App\Models\Division;
use App\Models\InterTenantTransfer;
use App\Models\Location;
use App\Models\MasterCategory;
use App\Models\MasterItem;
use App\Models\Role;
use App\Models\User;
use App\Support\Assets\AssetFinalizer;
use App\Support\Assets\AssetStatusChanger;
use App\Support\Maintenance\MaintenanceScheduleEditor;
use App\Support\Scheduling\DueDateCalculator;
use App\Support\Tenancy\TenantContext;
use App\Support\Transfers\GrantDocumentFiles;
use App\Support\Transfers\InterTenantGrantor;
use App\Support\Transfers\InterTenantGrantReceiver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use RuntimeException;
use Tests\Concerns\PreparesChildItemTests;
use Tests\TestCase;

/**
 * Checkpoint 6.2d -- BA final hibah menonaktifkan Jadwal Pemeliharaan aset asal (G-227, ADR-0012
 * Klarifikasi b): `MaintenanceScheduleEditor::deactivateForGrant()` dipanggil
 * `InterTenantGrantor::closeAtOrigin()` di transaksi yang sama. Penulis jadwal tetap editor.
 */
class MaintenanceScheduleGrantTest extends TestCase
{
    use PreparesChildItemTests, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedChildItemWorld();
        Storage::fake(GrantDocumentFiles::DISK);
        app(TenantContext::class)->set($this->tenant, remember: false);
        // 25 Oktober 2026, 10:00 WIB.
        $this->travelTo(Carbon::parse('2026-10-25 10:00:00', 'Asia/Jakarta'));
    }

    protected function tearDown(): void
    {
        $this->travelBack();

        parent::tearDown();
    }

    private function pdf(): UploadedFile
    {
        return UploadedFile::fake()->create('ba.pdf', 50, 'application/pdf');
    }

    private function request(Asset $asset, ?User $by = null): InterTenantTransfer
    {
        app(TenantContext::class)->set($this->tenant, remember: false);

        return app(InterTenantGrantor::class)->request($asset, $this->other, $by ?? User::factory()->create());
    }

    private function close(InterTenantTransfer $grant, User $by): InterTenantTransfer
    {
        return app(InterTenantGrantor::class)->closeAtOriginWithUpload($grant, 'BA/001/2026', $this->pdf(), $by);
    }

    /**
     * Jadwal aktif (diperiksa aktif LEBIH DULU: pabrik bisa membuat nonaktif -> lulus palsu).
     *
     * @param  array<string, mixed>  $attributes
     */
    private function activeSchedule(Asset $asset, array $attributes = []): AssetMaintenanceSchedule
    {
        $schedule = AssetMaintenanceSchedule::factory()->create(['asset_id' => $asset->id, ...$attributes]);
        $this->assertTrue($schedule->fresh()->is_active, 'Prasyarat: jadwal harus aktif sebelum aksi.');

        return $schedule;
    }

    /**
     * @return object{is_active: mixed, updated_by: ?string, updated_at: string}&\stdClass
     */
    private function rawSchedule(string $id): object
    {
        return DB::table('asset_maintenance_schedules')->where('id', $id)->first();
    }

    // S1
    public function test_the_final_ba_deactivates_the_schedule_and_changes_nothing_else_of_it(): void
    {
        $userB = User::factory()->create();
        $userA = User::factory()->create();
        $asset = $this->asset();
        $schedule = $this->activeSchedule($asset, [
            'next_due_at' => '2026-11-30', 'last_maintained_at' => '2026-08-30', 'updated_by' => $userB->id,
        ]);
        $before = (array) $this->rawSchedule($schedule->id);
        $grant = $this->request($asset);

        $closed = $this->close($grant, $userA);

        $after = (array) $this->rawSchedule($schedule->id);
        $this->assertEquals(0, $after['is_active']);
        $this->assertSame($userA->id, $after['updated_by']);
        foreach (['interval_type', 'interval_value', 'interval_basis', 'anchor_day', 'anchor_month', 'next_due_at', 'last_maintained_at', 'asset_id', 'tenant_id', 'created_by'] as $column) {
            $this->assertEquals($before[$column], $after[$column], $column);
        }
        $this->assertSame(1, AssetMaintenanceSchedule::query()->count());
        $this->assertSame(S::DitutupDiAsal, $closed->fresh()->status);
        $this->assertSame('DIHIBAHKAN', $asset->fresh()->status->code);
    }

    // S2
    public function test_an_asset_without_a_schedule_is_granted_and_another_assets_schedule_stays_active(): void
    {
        $x = $this->asset();
        $y = $this->asset();
        $scheduleY = $this->activeSchedule($y);
        $this->assertSame(0, AssetMaintenanceSchedule::query()->where('asset_id', $x->id)->count());

        $this->close($this->request($x), User::factory()->create());

        $this->assertSame(0, AssetMaintenanceSchedule::query()->where('asset_id', $x->id)->count());
        $this->assertTrue($scheduleY->fresh()->is_active);
        $this->assertSame('DIHIBAHKAN', $x->fresh()->status->code);
    }

    // S3
    public function test_an_already_inactive_schedule_is_not_written_again(): void
    {
        $userB = User::factory()->create();
        $asset = $this->asset([], null, 'DIHIBAHKAN');
        $schedule = AssetMaintenanceSchedule::factory()->inactive()->create(['asset_id' => $asset->id, 'updated_by' => $userB->id]);
        $this->assertFalse($schedule->fresh()->is_active, 'Prasyarat: jadwal harus nonaktif.');
        $before = $this->rawSchedule($schedule->id);
        $this->travel(1)->hours();

        $updates = 0;
        DB::listen(function ($query) use (&$updates): void {
            if (preg_match('/^\s*update\s+["`]?asset_maintenance_schedules/i', $query->sql) === 1) {
                $updates++;
            }
        });

        $result = DB::transaction(fn (): bool => app(MaintenanceScheduleEditor::class)->deactivateForGrant($asset, User::factory()->create()));

        $this->assertFalse($result);
        $this->assertSame(0, $updates);
        $after = $this->rawSchedule($schedule->id);
        $this->assertSame($userB->id, $after->updated_by);
        $this->assertSame($before->updated_at, $after->updated_at);
    }

    // S4
    public function test_neither_request_nor_cancel_touches_the_schedule_but_closing_does(): void
    {
        $asset = $this->asset();
        $schedule = $this->activeSchedule($asset);
        $before = $this->rawSchedule($schedule->id);
        $user = User::factory()->create();
        $this->travel(1)->hours();

        $grant = $this->request($asset, $user);
        $this->assertEquals($before, $this->rawSchedule($schedule->id));

        app(InterTenantGrantor::class)->cancel($grant, 'Salah pilih aset', $user);
        $this->assertEquals($before, $this->rawSchedule($schedule->id));
        $this->assertTrue($schedule->fresh()->is_active);

        $this->close($this->request($asset, $user), $user);
        $this->assertFalse($schedule->fresh()->is_active);
    }

    // S5a
    public function test_a_failing_status_changer_leaves_the_schedule_active(): void
    {
        $asset = $this->asset();
        $schedule = $this->activeSchedule($asset);
        $grant = $this->request($asset);

        $this->app->bind(AssetStatusChanger::class, fn () => new class extends AssetStatusChanger
        {
            public function markGrantedInterTenant(Asset $asset, string $transferId, User $by, string $note): never
            {
                throw new RuntimeException('Pengubah status gagal.');
            }
        });

        try {
            app(InterTenantGrantor::class)->closeAtOriginWithUpload($grant, 'BA/1', $this->pdf(), User::factory()->create());
            $this->fail('Harus melempar.');
        } catch (RuntimeException $e) {
            $this->assertSame('Pengubah status gagal.', $e->getMessage());
        }

        $this->assertTrue($schedule->fresh()->is_active);
        $this->assertSame('BAIK', $asset->fresh()->status->code);
    }

    // S5b
    public function test_a_failing_schedule_deactivation_rolls_back_the_whole_grant_and_removes_the_file(): void
    {
        $asset = $this->asset();
        $schedule = $this->activeSchedule($asset);
        $grant = $this->request($asset);

        $this->app->bind(MaintenanceScheduleEditor::class, fn () => new class($this->app->make(DueDateCalculator::class)) extends MaintenanceScheduleEditor
        {
            public function deactivateForGrant(Asset $lockedAsset, User $by): never
            {
                throw new RuntimeException('Penonaktifan jadwal gagal.');
            }
        });

        try {
            app(InterTenantGrantor::class)->closeAtOriginWithUpload($grant, 'BA/1', $this->pdf(), User::factory()->create());
            $this->fail('Harus melempar.');
        } catch (RuntimeException $e) {
            $this->assertSame('Penonaktifan jadwal gagal.', $e->getMessage());
        }

        $fresh = $grant->fresh();
        $this->assertSame(S::Diajukan, $fresh->status);
        $this->assertSame(GrantBaStatus::Draft, $fresh->ba_status);
        $this->assertNull($fresh->ba_number);
        $this->assertSame(0, DB::table('inter_tenant_grant_valuations')->count());
        $this->assertSame('BAIK', $asset->fresh()->status->code);
        $this->assertTrue($schedule->fresh()->is_active);
        $this->assertSame([], Storage::disk(GrantDocumentFiles::DISK)->allFiles());
    }

    // S6
    public function test_an_uploader_without_schedule_capabilities_still_deactivates_the_schedule(): void
    {
        $role = $this->roleWith('kustom-unggah-saja', ['asset.grant.final.upload']);
        $user = $this->userWithRole($this->tenant, $role);
        $abilities = DB::table('role_permissions')->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
            ->where('role_id', $role->id)->pluck('permissions.code')->all();
        $this->assertSame(['asset.grant.final.upload'], $abilities, 'Prasyarat: tanpa maintenance.view dan asset.manage.');

        $asset = $this->asset();
        $schedule = $this->activeSchedule($asset);
        $grant = $this->request($asset);

        $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $this->tenant->id])
            ->post(route('grants.document.store', $grant), ['ba_number' => 'BA/6', 'document' => $this->pdf()])
            ->assertRedirect(route('grants.show', $grant))
            ->assertSessionHas('inertia.flash_data.toast.message', __('ui.inter_tenant_grant.flash.uploaded'));

        $row = $schedule->fresh();
        $this->assertFalse($row->is_active);
        $this->assertSame($user->id, $row->updated_by);
        $this->assertSame('DIHIBAHKAN', $asset->fresh()->status->code);
    }

    // S7
    public function test_only_the_schedule_of_the_granted_asset_is_deactivated(): void
    {
        $granted = $this->asset();
        $sameTenant = $this->asset();
        $scheduleGranted = $this->activeSchedule($granted);
        $scheduleSame = $this->activeSchedule($sameTenant);

        app(TenantContext::class)->set($this->other, remember: false);
        $otherTenantAsset = $this->asset([], $this->other);
        $scheduleOther = $this->activeSchedule($otherTenantAsset);
        app(TenantContext::class)->set($this->tenant, remember: false);

        $this->close($this->request($granted), User::factory()->create());

        $inactive = AssetMaintenanceSchedule::query()->withoutGlobalScopes()->where('is_active', false)->pluck('id')->all();
        $this->assertSame([$scheduleGranted->id], $inactive);
        $this->assertNotContains($scheduleSame->id, $inactive);
        $this->assertNotContains($scheduleOther->id, $inactive);
    }

    // S8
    public function test_after_the_grant_activating_is_refused_and_deactivating_stays_a_noop(): void
    {
        $asset = $this->asset();
        $schedule = $this->activeSchedule($asset);
        $this->close($this->request($asset), User::factory()->create());
        $this->assertFalse($schedule->fresh()->is_active, 'Prasyarat: jadwal nonaktif karena hibah.');
        $user = User::factory()->create();
        $data = [
            'interval_type' => 'month', 'interval_value' => 3, 'interval_basis' => 'due',
            'next_due_at' => '2026-11-30', 'last_maintained_at' => '2026-08-30',
        ];

        try {
            app(MaintenanceScheduleEditor::class)->save($asset->fresh(), [...$data, 'is_active' => true], $user);
            $this->fail('Harus ditolak.');
        } catch (MaintenanceScheduleException $e) {
            $this->assertSame(MaintenanceScheduleException::REASON_ASSET_LOCKED, $e->reason);
        }
        $this->assertFalse($schedule->fresh()->is_active);

        $this->actingAsRole('admin')->put(route('assets.maintenance-schedule.update', $asset), [...$data, 'is_active' => true])
            ->assertSessionHasErrors('asset');
        $this->assertFalse($schedule->fresh()->is_active);

        $saved = app(MaintenanceScheduleEditor::class)->save($asset->fresh(), [...$data, 'is_active' => false], $user);
        $this->assertFalse($saved->is_active);
        $this->assertSame(3, $saved->fresh()->interval_value);
    }

    // S9 -- penjaga regresi: kode produksi hari ini tidak membawa jadwal ke aset baru; test ini merah bila
    // kelak finalisasi hibah membuat atau menyalin jadwal untuk aset tujuan (G-227: jadwal asal tidak pindah).
    public function test_receiving_the_grant_creates_a_new_asset_without_any_schedule(): void
    {
        $tax = TaxGroup::II;
        $parent = MasterCategory::factory()->create(['code' => '070', 'default_useful_life_years' => 5, 'default_tax_group' => $tax, 'requires_photo' => false]);
        $sub = MasterCategory::factory()->sub($parent)->create(['name' => 'Kursi']);
        $item = MasterItem::factory()->create(['tenant_id' => $this->other->id, 'master_category_id' => $sub->id, 'name' => 'Kursi Lipat Besi']);
        $room = Location::factory()->room(Location::factory()->create(['tenant_id' => $this->other->id]))->create();
        $division = Division::factory()->create(['tenant_id' => $this->other->id]);
        $syRoom = Location::factory()->room(Location::factory()->create(['tenant_id' => $this->tenant->id]))->create();

        $asset = $this->asset([
            'location_id' => $syRoom->id,
            'purchase_price' => '1000000.00', 'other_costs' => '50000.00', 'acquisition_value' => '1050000.00',
            'book_value_accounting' => '1050000.00', 'book_value_tax' => '1050000.00',
            'acquired_day' => 15, 'acquired_month' => 3, 'acquired_year' => 2024, 'useful_life_years' => 5, 'tax_group' => TaxGroup::I,
        ]);
        $originSchedule = $this->activeSchedule($asset);
        $closed = $this->close($this->request($asset), User::factory()->create());

        $jpUser = $this->userWithRole($this->other, Role::query()->where('code', 'inventaris')->firstOrFail());
        app(TenantContext::class)->set($this->other, remember: false);
        $controlAsset = $this->asset([], $this->other);
        $control = $this->activeSchedule($controlAsset);
        $draft = app(InterTenantGrantReceiver::class)->openDraft($closed, $jpUser);
        $this->actingAs($jpUser)->withSession([TenantContext::SESSION_KEY => $this->other->id])
            ->post(route('assets.drafts.update', $draft), [
                'master_item_id' => $item->id, 'location_id' => $room->id, 'division_id' => $division->id,
                'unit_type' => Asset::UNIT_BENDA_SENDIRI, 'brand' => 'Chitose',
            ])->assertSessionHasNoErrors();
        app(TenantContext::class)->set($this->other, remember: false);
        $new = app(AssetFinalizer::class)->finalize(AssetDraft::query()->findOrFail($draft->id), $jpUser->id);

        $this->assertNotSame($asset->id, $new->id);
        $this->assertSame(0, AssetMaintenanceSchedule::query()->withoutGlobalScopes()->where('asset_id', $new->id)->count());
        $this->assertSame([$control->id], AssetMaintenanceSchedule::query()->withoutGlobalScopes()->where('tenant_id', $this->other->id)->pluck('id')->all());
        $this->assertFalse($originSchedule->fresh()->is_active);
    }

    // S10a
    public function test_the_deactivation_refuses_to_run_outside_a_transaction(): void
    {
        // RefreshDatabase membungkus test dalam transaksi: turunkan ke nol, lalu pulihkan.
        DB::rollBack(0);

        try {
            $this->expectException(LogicException::class);
            $this->expectExceptionMessage('Penonaktifan jadwal karena hibah wajib dipanggil di dalam transaksi hibah.');
            app(MaintenanceScheduleEditor::class)->deactivateForGrant(new Asset, new User);
        } finally {
            DB::beginTransaction();
        }
    }

    // S10b
    public function test_the_deactivation_refuses_an_asset_that_is_not_yet_granted(): void
    {
        $asset = $this->asset();
        $schedule = $this->activeSchedule($asset);

        try {
            DB::transaction(fn () => app(MaintenanceScheduleEditor::class)->deactivateForGrant($asset, User::factory()->create()));
            $this->fail('Harus melempar LogicException.');
        } catch (LogicException $e) {
            $this->assertSame('Jadwal hanya dinonaktifkan karena hibah setelah aset berstatus Dihibahkan.', $e->getMessage());
        }

        $this->assertTrue($schedule->fresh()->is_active);
    }

    // S11
    public function test_the_asset_detail_after_the_grant_shows_the_inactive_schedule_with_the_locked_reason(): void
    {
        $asset = $this->asset();
        $this->activeSchedule($asset);
        $this->close($this->request($asset), User::factory()->create());

        $this->actingAsRole('admin')->get(route('assets.show', $asset))->assertOk()
            ->assertInertia(function (Assert $page): void {
                $props = $page->toArray()['props'];
                $this->assertSame(
                    ['is_active', 'interval_type', 'interval_value', 'interval_basis', 'last_maintained_at', 'next_due_at', 'due_state', 'days_remaining', 'days_overdue'],
                    array_keys($props['maintenance_schedule']),
                );
                $this->assertFalse($props['maintenance_schedule']['is_active']);
                $this->assertSame('none', $props['maintenance_schedule']['due_state']);
                $this->assertSame(__('validation.custom.maintenance_schedule.asset_locked'), $props['maintenance_schedule_locked_reason']);
            });
    }
}
