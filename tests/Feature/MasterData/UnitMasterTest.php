<?php

namespace Tests\Feature\MasterData;

use App\Models\MasterCategory;
use App\Models\MasterUnit;
use App\Models\SharedMasterAuditLog;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\MasterUnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsTenantRoles;
use Tests\Concerns\BuildsUsageWorld;
use Tests\TestCase;

/**
 * Checkpoint 3.2 -- SCR-L06 Master Satuan Hitung (BR-177, DD-51). Angka
 * pemakaian dibaca dari aset dan komponen sungguhan (checkpoint 4.5c).
 */
class UnitMasterTest extends TestCase
{
    use BuildsTenantRoles, BuildsUsageWorld, RefreshDatabase;

    private Tenant $tenant;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterUnitSeeder::class);
        $this->tenant = Tenant::factory()->create(['code' => 'SY']);
        $this->admin = $this->userWithRole($this->tenant, $this->roleWith('admin', ['master.other.manage']));
    }

    public function test_admin_sees_every_unit_with_active_tenant_usage(): void
    {
        // Dua aset SY di kategori yang memakai Buah, satu aset JP yang tidak ikut terhitung.
        $buah = MasterUnit::query()->where('code', 'BUAH')->sole();
        $sub = $this->subcategory(MasterCategory::factory()->create(['master_unit_id' => $buah->id]));
        $item = $this->itemIn($this->tenant, $sub);
        $this->assetOf($this->tenant, $item);
        $this->assetOf($this->tenant, $item);
        $kapel = Tenant::factory()->create(['code' => 'JP']);
        $this->assetOf($kapel, $this->itemIn($kapel, $sub));

        $this->as($this->admin)->get(route('master-data.units.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('master-data/units')
                ->has('units', 6)
                ->where('units.0.name', 'Buah')
                ->where('units.0.usage', 2)
                ->where('units.1.usage', 0)
            );
    }

    public function test_roles_without_the_manage_capability_are_forbidden(): void
    {
        $inventaris = $this->userWithRole($this->tenant, $this->roleWith('inventaris', ['master.status.view', 'master.category.view']));

        $this->as($inventaris)->get(route('master-data.units.index'))->assertForbidden();
        $this->as($inventaris)->post(route('master-data.units.store'), ['name' => 'Rim'])->assertForbidden();
        $this->assertFalse(MasterUnit::query()->where('name', 'Rim')->exists());
    }

    public function test_adding_a_unit_generates_a_stable_code_and_leaves_an_audit_trail(): void
    {
        $this->as($this->admin)->post(route('master-data.units.store'), ['name' => 'Rim Kertas'])
            ->assertRedirect(route('master-data.units.index'));

        $unit = MasterUnit::query()->where('name', 'Rim Kertas')->sole();
        $this->assertSame('RIM_KERTAS', $unit->code);
        $this->assertTrue($unit->is_active);

        $log = SharedMasterAuditLog::query()->sole();
        $this->assertSame(['created', $this->admin->id, $this->tenant->id, 'master_units', $unit->id], [
            $log->action, $log->actor_id, $log->tenant_id, $log->table_name, $log->record_id,
        ]);
    }

    public function test_renaming_keeps_the_code_and_the_switch_deactivates(): void
    {
        $unit = MasterUnit::query()->where('code', 'SET')->sole();

        $this->as($this->admin)->put(route('master-data.units.update', $unit), ['name' => 'Perangkat', 'is_active' => '0'])
            ->assertRedirect();

        $unit->refresh();
        $this->assertSame(['SET', 'Perangkat', false], [$unit->code, $unit->name, $unit->is_active]);
    }

    public function test_names_must_be_unique_among_units_that_are_not_discarded(): void
    {
        $this->as($this->admin)->post(route('master-data.units.store'), ['name' => 'Unit'])
            ->assertSessionHasErrors('name');

        // Meter tidak dipakai aset mana pun: boleh dibuang, lalu namanya boleh
        // dipakai lagi dengan kode baru.
        MasterUnit::query()->where('code', 'METER')->sole()->discard();

        $this->as($this->admin)->post(route('master-data.units.store'), ['name' => 'Meter'])
            ->assertSessionHasNoErrors();
        $this->assertSame('METER_2', MasterUnit::query()->where('name', 'Meter')->sole()->code);
    }

    public function test_bulk_discard_keeps_units_that_are_still_used_and_names_them(): void
    {
        $used = MasterUnit::query()->where('code', 'UNIT')->sole();
        $free = MasterUnit::query()->where('code', 'METER')->sole();
        $this->componentOn($this->assetOf($this->tenant), $used);

        $this->as($this->admin)->delete(route('master-data.units.destroy'), ['ids' => [$used->id, $free->id]])
            ->assertRedirect(route('master-data.units.index'))
            ->assertInertiaFlash('toast.type', 'warning')
            ->assertInertiaFlash('toast.message', '1 data dihapus. Yang masih dipakai (di tenant ini atau tenant lain) tidak ikut dihapus: Unit. Nonaktifkan saja bila tidak ingin dipakai lagi.');

        $this->assertNull($used->fresh()?->deleted_at);
        $this->assertNotNull(MasterUnit::withTrashed()->find($free->id)?->deleted_at);
    }

    public function test_a_unit_used_by_a_component_in_another_tenant_is_kept_and_shows_zero_here(): void
    {
        $unit = MasterUnit::query()->where('code', 'PASANG')->sole();
        $kapel = Tenant::factory()->create(['code' => 'JP']);
        $this->componentOn($this->assetOf($kapel), $unit);

        $this->as($this->admin)->get(route('master-data.units.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('units', fn ($units) => collect($units)->firstWhere('id', $unit->id)['usage'] === 0));

        $this->as($this->admin)->delete(route('master-data.units.destroy'), ['ids' => [$unit->id]])
            ->assertInertiaFlash('toast.type', 'warning');

        $this->assertNull($unit->fresh()?->deleted_at);
    }

    public function test_a_component_unit_adds_its_asset_to_the_count_once(): void
    {
        $unit = MasterUnit::query()->where('code', 'PASANG')->sole();
        $asset = $this->assetOf($this->tenant);
        $this->componentOn($asset, $unit);
        $this->componentOn($asset, $unit);

        $this->as($this->admin)->get(route('master-data.units.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('units', fn ($units) => collect($units)->firstWhere('id', $unit->id)['usage'] === 1));
    }

    /**
     * Masuk sebagai pengguna dengan tenant aktif di session.
     */
    private function as(User $user): self
    {
        return $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $this->tenant->id]);
    }
}
