<?php

namespace Tests\Feature\MasterData;

use App\Models\MasterCategory;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\MasterCategorySeeder;
use Database\Seeders\MasterUnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsTenantRoles;
use Tests\TestCase;

/**
 * Checkpoint 3.3a -- SCR-L12 Referensi Kelompok Pajak (PRD-08, 3.2-A1) dan
 * Penanda Review Kelompok Pajak per kategori (DD-41, AC-06, D-10): baca saja
 * bagi selain Admin, yang menyalakannya Admin.
 */
class TaxGroupReferenceTest extends TestCase
{
    use BuildsTenantRoles, RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([MasterUnitSeeder::class, MasterCategorySeeder::class]);
        $this->tenant = Tenant::factory()->create(['code' => 'SY']);
    }

    public function test_reference_viewers_see_the_fixed_groups_and_every_category_read_only(): void
    {
        $bendahara = $this->userWithRole($this->tenant, $this->roleWith('bendahara', ['master.reference.view']));

        $this->as($bendahara)->get(route('master-data.tax-groups.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('master-data/tax-groups')
                ->where('canManage', false)
                ->where('taxGroups', [
                    ['value' => 'I', 'years' => 4],
                    ['value' => 'II', 'years' => 8],
                    ['value' => 'III', 'years' => 16],
                    ['value' => 'IV', 'years' => 20],
                ])
                ->has('categories', 39)
                // Urutan pohon: Elektronik (030) lalu anak-anaknya menurut nama.
                ->where('categories.7.name', 'Elektronik')
                ->where('categories.8.name', 'Elektronik › Audio & Sound System')
                ->where('categories.8.tax_group', 'II')
                ->where('categories.8.inherited', true)
                ->where('categories.9.name', 'Elektronik › Komputer & Peripheral')
                ->where('categories.9.tax_group', 'I')
                ->where('categories.9.inherited', false)
                ->where('categories.9.reviewed', false)
            );
    }

    public function test_roles_without_the_reference_capability_are_forbidden(): void
    {
        $sarpras = $this->userWithRole($this->tenant, $this->roleWith('sarpras', ['master.category.view']));

        $this->as($sarpras)->get(route('master-data.tax-groups.index'))->assertForbidden();
    }

    public function test_only_admin_switches_the_review_flag(): void
    {
        $category = MasterCategory::query()->where('code', '030')->sole();
        $bendahara = $this->userWithRole($this->tenant, $this->roleWith('bendahara', ['master.reference.view']));
        $admin = $this->userWithRole($this->tenant, $this->roleWith('admin', ['master.reference.view', 'master.other.manage']));

        $this->as($bendahara)->put(route('master-data.tax-groups.review', $category), ['tax_group_reviewed' => true])->assertForbidden();
        $this->assertFalse($category->fresh()?->tax_group_reviewed);

        $this->as($admin)->put(route('master-data.tax-groups.review', $category), ['tax_group_reviewed' => true])
            ->assertRedirect(route('master-data.tax-groups.index'));
        $this->assertTrue($category->fresh()?->tax_group_reviewed);
    }

    /**
     * Masuk sebagai pengguna dengan tenant aktif di session.
     */
    private function as(User $user): self
    {
        return $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $this->tenant->id]);
    }
}
