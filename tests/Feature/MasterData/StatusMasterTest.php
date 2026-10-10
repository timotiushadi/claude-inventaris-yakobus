<?php

namespace Tests\Feature\MasterData;

use App\Exceptions\BuiltInStatusException;
use App\Models\AssetChildItemHistory;
use App\Models\AssetStatusHistory;
use App\Models\MasterStatus;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\MasterStatusSeeder;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PDOException;
use Tests\Concerns\BuildsTenantRoles;
use Tests\Concerns\BuildsUsageWorld;
use Tests\Concerns\CapturesLogRecords;
use Tests\TestCase;

/**
 * Checkpoint 3.2 -- SCR-L07 Master Status Aset (FR-20, BR-164, BR-165;
 * PRD-02) dan keputusan 3.2-C1 (kode tetap) serta 3.2-D1 (status bawaan
 * terkunci). Angka pemakaian dibaca dari aset dan komponen sungguhan
 * (checkpoint 4.5c).
 */
class StatusMasterTest extends TestCase
{
    use BuildsTenantRoles, BuildsUsageWorld, CapturesLogRecords, RefreshDatabase;

    private Tenant $tenant;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterStatusSeeder::class);
        $this->tenant = Tenant::factory()->create(['code' => 'SY']);
        $this->admin = $this->userWithRole($this->tenant, $this->roleWith('admin', ['master.other.manage', 'master.status.view']));
    }

    public function test_the_seed_matches_the_prd_02_matrix_exactly(): void
    {
        $expected = [
            'BAIK' => [true, true, false],
            'RUSAK_RINGAN' => [true, true, false],
            'RUSAK_BERAT' => [true, true, false],
            'HILANG' => [true, true, true],
            'DALAM_PROSES_PENGHAPUSAN' => [true, false, true],
            'DIHAPUS' => [false, false, true],
            'DIHIBAHKAN' => [false, false, true],
            'NONAKTIF_DIGANTI' => [false, false, true],
        ];

        $actual = MasterStatus::query()->get()->mapWithKeys(fn (MasterStatus $status): array => [
            $status->code => [$status->dihitung_aset_aktif, $status->wajib_diaudit, $status->mengunci_transaksi],
        ])->all();

        $this->assertEqualsCanonicalizing(array_keys($expected), array_keys($actual));
        foreach ($expected as $code => $flags) {
            $this->assertSame($flags, $actual[$code], "Penanda {$code} menyimpang dari PRD-02.");
        }
        $this->assertSame(8, MasterStatus::query()->where('is_system', true)->where('is_active', true)->count());
    }

    public function test_view_only_roles_see_the_list_without_manage_rights(): void
    {
        $auditor = $this->userWithRole($this->tenant, $this->roleWith('auditor', ['master.status.view']));

        $this->as($auditor)->get(route('master-data.statuses.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('master-data/statuses')
                ->where('canManage', false)
                ->has('statuses', 8)
            );

        $this->as($auditor)->post(route('master-data.statuses.store'), [
            'name' => 'Baru', 'dihitung_aset_aktif' => '1', 'wajib_diaudit' => '1', 'mengunci_transaksi' => '0',
        ])->assertForbidden();
    }

    public function test_roles_without_the_view_capability_are_forbidden(): void
    {
        $bendahara = $this->userWithRole($this->tenant, $this->roleWith('bendahara', ['master.category.view']));

        $this->as($bendahara)->get(route('master-data.statuses.index'))->assertForbidden();
    }

    public function test_the_list_carries_active_tenant_usage(): void
    {
        // Tiga aset SY berstatus Baik; satu aset JP dan satu komponen SY tidak menambah angka.
        $baik = MasterStatus::query()->where('code', 'BAIK')->sole();
        $first = $this->assetOf($this->tenant, null, ['master_status_id' => $baik->id]);
        $this->siblingOf($first);
        $this->siblingOf($first);
        $this->assetOf(Tenant::factory()->create(['code' => 'JP']), null, ['master_status_id' => $baik->id]);
        $this->componentOn($first, null, $baik);

        $this->as($this->admin)->get(route('master-data.statuses.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('canManage', true)
                ->where('statuses.0.name', 'Baik')
                ->where('statuses.0.usage', 3)
                ->where('statuses.1.usage', 0)
                ->where('statuses.0.is_system', true)
            );
    }

    public function test_a_custom_status_must_state_all_three_flags(): void
    {
        $this->as($this->admin)->post(route('master-data.statuses.store'), ['name' => 'Menunggu Tinjauan'])
            ->assertSessionHasErrors(['dihitung_aset_aktif', 'wajib_diaudit', 'mengunci_transaksi']);

        $this->as($this->admin)->post(route('master-data.statuses.store'), [
            'name' => 'Menunggu Tinjauan', 'dihitung_aset_aktif' => '1', 'wajib_diaudit' => '0', 'mengunci_transaksi' => '1',
        ])->assertSessionHasNoErrors();

        $status = MasterStatus::query()->where('name', 'Menunggu Tinjauan')->sole();
        $this->assertSame(['MENUNGGU_TINJAUAN', false, true, false, true], [
            $status->code, $status->is_system, $status->dihitung_aset_aktif, $status->wajib_diaudit, $status->mengunci_transaksi,
        ]);
    }

    public function test_a_built_in_status_can_be_renamed_but_keeps_its_code(): void
    {
        $baik = MasterStatus::query()->where('code', 'BAIK')->sole();

        $this->as($this->admin)->put(route('master-data.statuses.update', $baik), ['name' => 'Baik / Layak Pakai'])
            ->assertSessionHasNoErrors();

        $this->assertSame(['BAIK', 'Baik / Layak Pakai'], [$baik->fresh()?->code, $baik->fresh()?->name]);
        $this->assertSame($baik->id, MasterStatus::query()->where('code', MasterStatus::INITIAL_CODE)->sole()->id);
    }

    public function test_a_deadlock_on_update_store_and_destroy_answers_with_a_retry_toast_not_a_500(): void
    {
        $logs = $this->captureLogRecords();
        $custom = MasterStatus::factory()->create(['name' => 'Kustom', 'is_system' => false]);
        $payload = ['name' => 'Kustom Baru', 'dihitung_aset_aktif' => '1', 'wajib_diaudit' => '0', 'mengunci_transaksi' => '0'];

        MasterStatus::updating(fn () => throw new DeadlockException('Deadlock found when trying to get lock'));
        MasterStatus::creating(fn () => throw new DeadlockException('Deadlock found when trying to get lock'));
        MasterStatus::deleting(fn () => throw new DeadlockException('Deadlock found when trying to get lock'));

        $responses = [
            $this->as($this->admin)->put(route('master-data.statuses.update', $custom), $payload),
            $this->as($this->admin)->post(route('master-data.statuses.store'), [...$payload, 'name' => 'Status Lain']),
            $this->as($this->admin)->delete(route('master-data.statuses.destroy'), ['ids' => [$custom->id]]),
        ];

        foreach ($responses as $response) {
            $response->assertStatus(303)
                ->assertSessionHas('inertia.flash_data.toast.type', 'error')
                ->assertSessionHas('inertia.flash_data.toast.message', __('ui.master_data.flash.concurrency_retry'));
        }

        $this->assertSame('Kustom', $custom->fresh()?->name);
        $this->assertNull($custom->fresh()?->deleted_at);
        $this->assertFalse(MasterStatus::query()->where('name', 'Status Lain')->exists());
        $this->assertCount(3, array_filter($logs->getRecords(), fn ($record): bool => $record->level->name === 'Warning'));
        $this->assertTrue($logs->hasWarningThatContains('Penulisan master dibatalkan'));
        $this->assertFalse($logs->hasErrorRecords());
    }

    public function test_a_non_concurrency_query_exception_on_update_is_still_thrown(): void
    {
        $custom = MasterStatus::factory()->create(['name' => 'Kustom', 'is_system' => false]);

        MasterStatus::updating(fn () => throw new QueryException('mysql', 'update `master_statuses`', [], new PDOException('Syntax error', 42000)));

        $this->withoutExceptionHandling();
        $this->expectException(QueryException::class);

        $this->as($this->admin)->put(route('master-data.statuses.update', $custom), ['name' => 'Kustom Baru', 'dihitung_aset_aktif' => '1', 'wajib_diaudit' => '0', 'mengunci_transaksi' => '0']);
    }

    public function test_built_in_flags_and_active_state_are_locked(): void
    {
        $hilang = MasterStatus::query()->where('code', 'HILANG')->sole();

        $this->as($this->admin)->put(route('master-data.statuses.update', $hilang), [
            'name' => 'Hilang', 'wajib_diaudit' => '0', 'is_active' => '0',
        ])->assertSessionHasErrors(['wajib_diaudit', 'is_active']);
        $this->assertTrue($hilang->fresh()?->wajib_diaudit);

        // Jalur lain di luar form juga tertahan di model.
        $this->expectException(BuiltInStatusException::class);
        $hilang->update(['wajib_diaudit' => false]);
    }

    public function test_a_built_in_status_cannot_be_deactivated_through_the_model(): void
    {
        $this->expectException(BuiltInStatusException::class);

        MasterStatus::query()->where('code', 'RUSAK_BERAT')->sole()->deactivate();
    }

    public function test_built_in_statuses_are_never_discarded_while_unused_custom_ones_are(): void
    {
        $system = MasterStatus::query()->where('code', 'DIHIBAHKAN')->sole();
        $custom = MasterStatus::factory()->create(['name' => 'Contoh Tambahan']);

        $this->as($this->admin)->delete(route('master-data.statuses.destroy'), ['ids' => [$system->id, $custom->id]])
            ->assertInertiaFlash('toast.type', 'warning');

        $this->assertNull($system->fresh()?->deleted_at);
        $this->assertNotNull(MasterStatus::withTrashed()->find($custom->id)?->deleted_at);
    }

    public function test_a_custom_status_used_by_an_asset_is_kept_and_named(): void
    {
        $status = MasterStatus::factory()->create(['name' => 'Dipakai Aset']);
        $this->assetOf($this->tenant, null, ['master_status_id' => $status->id]);

        $this->as($this->admin)->delete(route('master-data.statuses.destroy'), ['ids' => [$status->id]])
            ->assertInertiaFlash('toast.type', 'warning')
            ->assertInertiaFlash('toast.message', '0 data dihapus. Yang masih dipakai (di tenant ini atau tenant lain) tidak ikut dihapus: Dipakai Aset. Nonaktifkan saja bila tidak ingin dipakai lagi.');

        $this->assertNull($status->fresh()?->deleted_at);
    }

    public function test_a_custom_status_used_only_by_a_component_still_holds_but_adds_nothing_to_the_count(): void
    {
        $status = MasterStatus::factory()->create(['name' => 'Hanya Komponen']);
        $this->componentOn($this->assetOf($this->tenant), null, $status);

        $this->as($this->admin)->get(route('master-data.statuses.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('statuses', fn ($rows) => collect($rows)->firstWhere('id', $status->id)['usage'] === 0));

        $this->as($this->admin)->delete(route('master-data.statuses.destroy'), ['ids' => [$status->id]])
            ->assertInertiaFlash('toast.type', 'warning');

        $this->assertNull($status->fresh()?->deleted_at);
    }

    public function test_a_custom_status_used_by_another_tenants_asset_is_kept_and_shows_zero_here(): void
    {
        $status = MasterStatus::factory()->create(['name' => 'Dipakai Kapel']);
        $this->assetOf(Tenant::factory()->create(['code' => 'JP']), null, ['master_status_id' => $status->id]);

        $this->as($this->admin)->get(route('master-data.statuses.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('statuses', fn ($rows) => collect($rows)->firstWhere('id', $status->id)['usage'] === 0));

        $this->as($this->admin)->delete(route('master-data.statuses.destroy'), ['ids' => [$status->id]])
            ->assertInertiaFlash('toast.type', 'warning');

        $this->assertNull($status->fresh()?->deleted_at);
    }

    public function test_status_history_does_not_hold_a_status_and_the_old_relation_stays_readable(): void
    {
        $old = MasterStatus::factory()->create(['name' => 'Hanya Riwayat']);
        $asset = $this->assetOf($this->tenant);
        $history = AssetStatusHistory::factory()->create([
            'asset_id' => $asset->id, 'from_status_id' => $old->id, 'to_status_id' => $asset->master_status_id,
        ]);
        $component = $this->componentOn($asset);
        $childHistory = AssetChildItemHistory::factory()->typeB()->create([
            'asset_child_item_id' => $component->id, 'from_status_id' => $old->id, 'to_status_id' => $component->master_status_id,
        ]);

        $this->as($this->admin)->delete(route('master-data.statuses.destroy'), ['ids' => [$old->id]])
            ->assertInertiaFlash('toast.type', 'success');

        $this->assertNotNull(MasterStatus::withTrashed()->find($old->id)?->deleted_at);
        $this->assertSame($old->id, $history->fresh()?->fromStatus->id);
        $this->assertSame($old->id, $childHistory->fresh()?->fromStatus?->id);
    }

    private function as(User $user): self
    {
        return $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $this->tenant->id]);
    }
}
