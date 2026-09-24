<?php

namespace Tests\Feature\MasterData;

use App\Models\MasterUnit;
use App\Models\SharedMasterAuditLog;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\MasterUnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsTenantRoles;
use Tests\TestCase;

/**
 * Checkpoint 3.2 -- SCR-L06 Master Satuan Hitung (BR-177, DD-51). Angka
 * pemakaian dibaca dari fixture pengembangan tenant SY
 * (`database/fixtures/asset-usage/SY.php`).
 */
class UnitMasterTest extends TestCase
{
    use BuildsTenantRoles, RefreshDatabase;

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
        $this->as($this->admin)->get(route('master-data.units.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('master-data/units')
                ->where('usingFixtureData', true)
                ->has('units', 6)
                ->where('units.0.name', 'Buah')
                ->where('units.0.usage', 57)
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

        // Meter tidak dipakai aset mana pun di fixture: boleh dibuang, lalu
        // namanya boleh dipakai lagi dengan kode baru.
        MasterUnit::query()->where('code', 'METER')->sole()->discard();

        $this->as($this->admin)->post(route('master-data.units.store'), ['name' => 'Meter'])
            ->assertSessionHasNoErrors();
        $this->assertSame('METER_2', MasterUnit::query()->where('name', 'Meter')->sole()->code);
    }

    public function test_bulk_discard_keeps_units_that_are_still_used_and_names_them(): void
    {
        $used = MasterUnit::query()->where('code', 'UNIT')->sole();
        $free = MasterUnit::query()->where('code', 'METER')->sole();

        $this->as($this->admin)->delete(route('master-data.units.destroy'), ['ids' => [$used->id, $free->id]])
            ->assertRedirect(route('master-data.units.index'))
            ->assertInertiaFlash('toast.type', 'warning')
            ->assertInertiaFlash('toast.message', '1 data dihapus. Yang masih dipakai tidak ikut dihapus: Unit. Nonaktifkan saja bila tidak ingin dipakai lagi.');

        $this->assertNull($used->fresh()?->deleted_at);
        $this->assertNotNull(MasterUnit::withTrashed()->find($free->id)?->deleted_at);
    }

    /**
     * Masuk sebagai pengguna dengan tenant aktif di session.
     */
    private function as(User $user): self
    {
        return $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $this->tenant->id]);
    }
}
