<?php

namespace Tests\Feature\MasterData;

use App\Enums\AcquisitionSource;
use App\Models\Donor;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsTenantRoles;
use Tests\Concerns\BuildsUsageWorld;
use Tests\TestCase;

/**
 * Checkpoint 3.5 -- SCR-L10 Master Donatur (BR-151, FR-11). Visibilitas
 * disaring lewat fixture pengembangan
 * (`database/fixtures/donor-visibility/{JP,AG}.php`): "Keluarga Santoso"
 * terlihat di SY dan JP, "Bapak Hartono" terlihat di SY dan AG. Penolakan buang
 * donatur yang dipakai aset dibaca dari aset sungguhan (checkpoint 4.5c).
 */
class DonorMasterTest extends TestCase
{
    use BuildsTenantRoles, BuildsUsageWorld, RefreshDatabase;

    private Tenant $sy;

    private Tenant $jp;

    private Tenant $ag;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sy = Tenant::factory()->create(['code' => 'SY']);
        $this->jp = Tenant::factory()->create(['code' => 'JP']);
        $this->ag = Tenant::factory()->create(['code' => 'AG']);

        Donor::query()->create(['name' => 'Keluarga Santoso', 'phone' => '081234567890', 'address' => 'Jl. Melati No. 5', 'is_active' => true]);
        Donor::query()->create(['name' => 'Bapak Hartono', 'phone' => '081311112222', 'address' => null, 'is_active' => true]);
    }

    public function test_sy_sees_every_donor_regardless_of_visibility_fixture(): void
    {
        $admin = $this->userWithRole($this->sy, $this->roleWith('admin', ['master.reference.view', 'master.donor.manage']));

        $this->as($admin, $this->sy)->get(route('master-data.donors.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('master-data/donors')
                ->has('donors', 2)
                ->where('canManage', true)
            );
    }

    public function test_jp_only_sees_donors_who_have_given_to_jp(): void
    {
        $viewer = $this->userWithRole($this->jp, $this->roleWith('inventaris', ['master.reference.view']));

        $this->as($viewer, $this->jp)->get(route('master-data.donors.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('donors', 1)
                ->where('donors.0.name', 'Keluarga Santoso')
                ->where('canManage', false)
            );
    }

    public function test_ag_only_sees_donors_who_have_given_to_ag(): void
    {
        $admin = $this->userWithRole($this->ag, $this->roleWith('admin', ['master.reference.view', 'master.donor.manage']));

        $this->as($admin, $this->ag)->get(route('master-data.donors.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('donors', 1)
                ->where('donors.0.name', 'Bapak Hartono')
            );
    }

    public function test_donor_management_is_not_restricted_to_tenant_sy_unlike_partners(): void
    {
        $admin = $this->userWithRole($this->ag, $this->roleWith('admin', ['master.reference.view', 'master.donor.manage']));

        $this->as($admin, $this->ag)->post(route('master-data.donors.store'), [
            'name' => 'Ibu Lestari',
            'phone' => '081200001111',
            'address' => 'Jl. Anggrek No. 3',
        ])->assertRedirect(route('master-data.donors.index'));

        $this->assertTrue(Donor::query()->where('name', 'Ibu Lestari')->exists());
    }

    public function test_names_must_be_unique_among_donors_that_are_not_discarded(): void
    {
        $admin = $this->userWithRole($this->sy, $this->roleWith('admin', ['master.reference.view', 'master.donor.manage']));

        $this->as($admin, $this->sy)->post(route('master-data.donors.store'), [
            'name' => 'Keluarga Santoso',
        ])->assertSessionHasErrors('name');
    }

    public function test_phone_and_address_may_be_left_blank_for_anonymous_donations(): void
    {
        $admin = $this->userWithRole($this->sy, $this->roleWith('admin', ['master.reference.view', 'master.donor.manage']));

        $this->as($admin, $this->sy)->post(route('master-data.donors.store'), [
            'name' => 'Anonim',
        ])->assertSessionHasNoErrors();

        $donor = Donor::query()->where('name', 'Anonim')->sole();
        $this->assertNull($donor->phone);
        $this->assertNull($donor->address);
    }

    public function test_a_donor_with_donated_assets_in_any_tenant_is_kept_and_an_unused_one_is_discarded(): void
    {
        $admin = $this->userWithRole($this->sy, $this->roleWith('admin', ['master.reference.view', 'master.donor.manage']));
        $usedHere = Donor::query()->where('name', 'Keluarga Santoso')->sole();
        $usedElsewhere = Donor::query()->where('name', 'Bapak Hartono')->sole();
        $free = Donor::factory()->create(['name' => 'Tanpa Hibah']);
        $this->assetOf($this->sy, null, ['donor_id' => $usedHere->id, 'acquisition_source' => AcquisitionSource::Donasi->value]);
        $this->assetOf($this->ag, null, ['donor_id' => $usedElsewhere->id, 'acquisition_source' => AcquisitionSource::Donasi->value]);

        $this->as($admin, $this->sy)->delete(route('master-data.donors.destroy'), ['ids' => [$usedHere->id, $usedElsewhere->id, $free->id]])
            ->assertInertiaFlash('toast.type', 'warning')
            ->assertInertiaFlash('toast.message', '1 data dihapus. Yang masih dipakai (di tenant ini atau tenant lain) tidak ikut dihapus: Keluarga Santoso, Bapak Hartono. Nonaktifkan saja bila tidak ingin dipakai lagi.');

        $this->assertNull($usedHere->fresh()?->deleted_at);
        $this->assertNull($usedElsewhere->fresh()?->deleted_at);
        $this->assertNotNull(Donor::withTrashed()->find($free->id)?->deleted_at);
    }

    /**
     * Masuk sebagai pengguna dengan tenant tertentu aktif di session.
     */
    private function as(User $user, Tenant $tenant): self
    {
        return $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $tenant->id]);
    }
}
