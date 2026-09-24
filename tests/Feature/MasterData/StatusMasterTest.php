<?php

namespace Tests\Feature\MasterData;

use App\Exceptions\BuiltInStatusException;
use App\Models\MasterStatus;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\MasterStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsTenantRoles;
use Tests\TestCase;

/**
 * Checkpoint 3.2 -- SCR-L07 Master Status Aset (FR-20, BR-164, BR-165;
 * PRD-02) dan keputusan 3.2-C1 (kode tetap) serta 3.2-D1 (status bawaan
 * terkunci).
 */
class StatusMasterTest extends TestCase
{
    use BuildsTenantRoles, RefreshDatabase;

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
        $this->as($this->admin)->get(route('master-data.statuses.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('canManage', true)
                ->where('statuses.0.name', 'Baik')
                ->where('statuses.0.usage', 481)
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

    private function as(User $user): self
    {
        return $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $this->tenant->id]);
    }
}
