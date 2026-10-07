<?php

namespace Tests\Feature\MasterData;

use App\Enums\TaxGroup;
use App\Exceptions\CategoryStructureException;
use App\Models\AssetNumberCounter;
use App\Models\MasterCategory;
use App\Models\MasterUnit;
use App\Models\SharedMasterAuditLog;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\MasterCategorySeeder;
use Database\Seeders\MasterUnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsTenantRoles;
use Tests\Concerns\BuildsUsageWorld;
use Tests\TestCase;

/**
 * Checkpoint 3.3a -- SCR-L01-L03 Master Kategori dua level pertama (FR-01,
 * BR-03, BR-162, BR-174). Angka pemakaian dan penguncian kode dibaca dari aset
 * sungguhan (checkpoint 4.5c).
 */
class CategoryMasterTest extends TestCase
{
    use BuildsTenantRoles, BuildsUsageWorld, RefreshDatabase;

    private Tenant $tenant;

    private Tenant $kapel;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([MasterUnitSeeder::class, MasterCategorySeeder::class]);
        $this->tenant = Tenant::factory()->create(['code' => 'SY']);
        $this->kapel = Tenant::factory()->create(['code' => 'JP']);
        $this->admin = $this->userWithRole($this->tenant, $this->roleWith('admin', ['master.category.view', 'master.other.manage']));
    }

    public function test_seed_matches_the_prd_tree_and_default_values(): void
    {
        $this->assertSame(14, MasterCategory::query()->whereNull('parent_id')->count());
        $this->assertSame(25, MasterCategory::query()->whereNotNull('parent_id')->count());

        $unitId = MasterUnit::query()->where('code', 'UNIT')->value('id');
        $building = $this->parent('140');
        $this->assertSame(['Bangunan & Instalasi', 16, TaxGroup::III, $unitId, false, false], [
            $building->name, $building->default_useful_life_years, $building->default_tax_group,
            $building->master_unit_id, $building->requires_photo, $building->needs_maintenance_schedule,
        ]);

        // Satu-satunya pengecualian PRD-08: Komputer & Peripheral Kelompok I,
        // sisanya mewarisi seluruh nilai induk.
        $computer = $this->sub('030', 'Komputer & Peripheral');
        $this->assertSame(TaxGroup::I, $computer->default_tax_group);
        $this->assertSame(1, MasterCategory::query()->whereNotNull('parent_id')->whereNotNull('default_tax_group')->count());
        $this->assertSame(0, MasterCategory::query()->whereNotNull('parent_id')->whereNotNull('master_unit_id')->count());
    }

    public function test_every_viewer_sees_the_tree_with_inherited_values_and_active_tenant_usage(): void
    {
        // SY: 2 aset Komputer & Peripheral + 1 Audio & Sound System di bawah Elektronik;
        // satu aset JP di Komputer & Peripheral tidak ikut terhitung.
        $computer = $this->sub('030', 'Komputer & Peripheral');
        $computerItem = $this->itemIn($this->tenant, $computer);
        $first = $this->assetOf($this->tenant, $computerItem);
        $this->siblingOf($first);
        $this->assetOf($this->tenant, $this->itemIn($this->tenant, $this->sub('030', 'Audio & Sound System')));
        $this->assetOf($this->kapel, $this->itemIn($this->kapel, $computer));

        $viewer = $this->userWithRole($this->tenant, $this->roleWith('bendahara', ['master.category.view']));

        $this->as($viewer)->get(route('master-data.categories.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('master-data/categories')
                ->where('canManage', false)
                ->has('categories', 14)
                ->where('categories.2.code', '030')
                ->where('categories.2.usage', 3)
                ->where('categories.2.code_locked', true)
                ->has('categories.2.children', 5)
                ->where('categories.2.children.1.name', 'Komputer & Peripheral')
                ->where('categories.2.children.1.effective.default_tax_group', 'I')
                ->where('categories.2.children.1.inherited.default_tax_group', false)
                ->where('categories.2.children.1.effective.default_useful_life_years', 5)
                ->where('categories.2.children.1.inherited.default_useful_life_years', true)
                ->where('categories.2.children.1.effective.unit_name', 'Unit')
                ->where('categories.2.children.1.usage', 2)
                ->where('categories.2.children.0.usage', 1)
                ->where('categories.2.children.2.usage', 0)
                // 120 Alat Olahraga tidak dipakai aset mana pun.
                ->where('categories.11.code_locked', false)
            );
    }

    public function test_viewers_cannot_write(): void
    {
        $viewer = $this->userWithRole($this->tenant, $this->roleWith('inventaris', ['master.category.view']));

        $this->as($viewer)->post(route('master-data.categories.store'), $this->parentPayload(['code' => '150']))->assertForbidden();
        $this->as($viewer)->put(route('master-data.tax-groups.review', $this->parent('010')), ['tax_group_reviewed' => '1'])->assertForbidden();
        $this->assertFalse(MasterCategory::query()->where('code', '150')->exists());
    }

    public function test_admin_adds_a_parent_category_with_an_audit_trail(): void
    {
        $this->as($this->admin)->post(route('master-data.categories.store'), $this->parentPayload(['code' => '150']))
            ->assertRedirect(route('master-data.categories.index'));

        $category = MasterCategory::query()->where('code', '150')->sole();
        $this->assertSame([1, 'Perlengkapan Pastoral', TaxGroup::II, true], [
            $category->level, $category->name, $category->default_tax_group, $category->is_active,
        ]);
        $this->assertSame('created', SharedMasterAuditLog::query()->where('record_id', $category->id)->sole()->action);
    }

    public function test_parent_codes_are_three_digit_multiples_of_ten_and_never_reused(): void
    {
        foreach (['015', '000', '1000', '95', 'abc'] as $code) {
            $this->as($this->admin)->post(route('master-data.categories.store'), $this->parentPayload(['code' => $code]))
                ->assertSessionHasErrors('code');
        }

        $this->as($this->admin)->post(route('master-data.categories.store'), $this->parentPayload(['code' => '010']))
            ->assertSessionHasErrors('code');

        // Kode kategori yang sudah dibuang tetap tidak boleh dipakai lagi:
        // kode muncul di nomor aset lama.
        $this->sub('120', 'Alat Olahraga')->discard();
        $this->parent('120')->discard();

        $this->as($this->admin)->post(route('master-data.categories.store'), $this->parentPayload(['code' => '120']))
            ->assertSessionHasErrors('code');
        $this->as($this->admin)->post(route('master-data.categories.store'), $this->parentPayload(['code' => '990']))
            ->assertSessionHasNoErrors();
    }

    public function test_a_code_used_on_asset_numbers_is_locked_while_an_unused_one_may_change(): void
    {
        $electronics = $this->parent('030');
        // BR-03: cukup satu aset di tenant mana pun -- di sini aset Kapel, bukan tenant aktif.
        $this->assetOf($this->kapel, $this->itemIn($this->kapel, $this->sub('030', 'Komputer & Peripheral')));

        $this->as($this->admin)->put(route('master-data.categories.update', $electronics), $this->parentPayload(['code' => '035', 'name' => 'Elektronik']))
            ->assertSessionHasErrors(['code' => 'Kode kategori harus tiga digit kelipatan sepuluh, 010 sampai 990.']);
        $this->as($this->admin)->put(route('master-data.categories.update', $electronics), $this->parentPayload(['code' => '150', 'name' => 'Elektronik']))
            ->assertSessionHasErrors(['code' => 'Kode kategori sudah dipakai pada nomor aset dan tidak dapat diubah.']);
        $this->assertSame('030', $electronics->fresh()?->code);

        $sports = $this->parent('120');
        $this->as($this->admin)->put(route('master-data.categories.update', $sports), $this->parentPayload(['code' => '150', 'name' => 'Alat Olahraga']))
            ->assertSessionHasNoErrors();
        $this->assertSame('150', $sports->fresh()?->code);

        // Model menolak juga di luar form.
        $this->expectException(CategoryStructureException::class);
        $electronics->update(['code' => '160']);
    }

    public function test_a_code_unlocks_until_the_first_real_asset_and_locks_right_after(): void
    {
        $sports = $this->parent('120');
        $subcategory = $this->sub('120', 'Alat Olahraga');
        $item = $this->itemIn($this->tenant, $subcategory);

        $this->assertFalse($sports->codeIsLocked());

        $this->assetOf($this->tenant, $item);

        $this->assertTrue($sports->codeIsLocked());
        $this->as($this->admin)->put(route('master-data.categories.update', $sports), $this->parentPayload(['code' => '150', 'name' => 'Alat Olahraga']))
            ->assertSessionHasErrors(['code' => 'Kode kategori sudah dipakai pada nomor aset dan tidak dapat diubah.']);
        $this->assertSame('120', $sports->fresh()?->code);

        // Model menolak juga di luar form.
        $this->expectException(CategoryStructureException::class);
        $sports->update(['code' => '150']);
    }

    public function test_an_issued_number_counter_locks_the_code_before_any_asset_exists(): void
    {
        $sports = $this->parent('120');
        AssetNumberCounter::query()->forceCreate(['tenant_id' => $this->kapel->id, 'master_category_id' => $sports->id, 'last_number' => 1]);

        $this->assertTrue($sports->codeIsLocked());
        $this->assertTrue($sports->isInUse());
    }

    public function test_subcategories_inherit_empty_values_and_names_are_unique_per_parent(): void
    {
        $furniture = $this->parent('010');

        $this->as($this->admin)->post(route('master-data.categories.subcategories.store', $furniture), [
            'name' => 'Meja Altar Lipat',
            'master_unit_id' => '',
            'requires_photo' => '1',
            'default_useful_life_years' => '',
            'default_tax_group' => '',
            'tax_group_reviewed' => '0',
            'needs_maintenance_schedule' => '',
        ])->assertRedirect(route('master-data.categories.index'));

        $sub = $this->sub('010', 'Meja Altar Lipat');
        $effective = $sub->effectiveValues();
        $this->assertSame([2, true, false], [$sub->level, $effective['requires_photo']['value'], $effective['requires_photo']['inherited']]);
        $this->assertSame([5, true], [$effective['default_useful_life_years']['value'], $effective['default_useful_life_years']['inherited']]);
        $this->assertSame([TaxGroup::I, true], [$effective['default_tax_group']['value'], $effective['default_tax_group']['inherited']]);

        $this->as($this->admin)->post(route('master-data.categories.subcategories.store', $furniture), $this->subPayload(['name' => 'Kursi']))
            ->assertSessionHasErrors('name');
        $this->as($this->admin)->post(route('master-data.categories.subcategories.store', $this->parent('020')), $this->subPayload(['name' => 'Kursi']))
            ->assertSessionHasNoErrors();
    }

    public function test_subcategory_and_parent_routes_do_not_cross_levels(): void
    {
        $chairs = $this->sub('010', 'Kursi');

        $this->as($this->admin)->put(route('master-data.categories.update', $chairs), $this->parentPayload(['code' => '150']))->assertNotFound();
        $this->as($this->admin)->post(route('master-data.categories.subcategories.store', $chairs), $this->subPayload())->assertNotFound();
        $this->as($this->admin)->put(route('master-data.subcategories.update', $this->parent('010')), $this->subPayload())->assertNotFound();

        $this->expectException(CategoryStructureException::class);
        $chairs->update(['parent_id' => $this->parent('020')->id]);
    }

    public function test_discard_rejects_parents_with_children_and_subcategories_used_in_any_tenant(): void
    {
        $sports = $this->parent('120');
        $sportsSub = $this->sub('120', 'Alat Olahraga');
        // Dipakai aset tenant JP saja, bukan tenant aktif SY.
        $health = $this->sub('100', 'Alat Kesehatan');
        $this->assetOf($this->kapel, $this->itemIn($this->kapel, $health));

        $this->as($this->admin)->delete(route('master-data.categories.destroy'), ['ids' => [$sports->id]])
            ->assertInertiaFlash('toast.type', 'warning');
        $this->as($this->admin)->delete(route('master-data.categories.destroy'), ['ids' => [$health->id]])
            ->assertInertiaFlash('toast.type', 'warning');
        $this->assertNull($health->fresh()?->deleted_at);

        $this->as($this->admin)->delete(route('master-data.categories.destroy'), ['ids' => [$sportsSub->id]])
            ->assertInertiaFlash('toast.type', 'success');
        $this->as($this->admin)->delete(route('master-data.categories.destroy'), ['ids' => [$sports->id]])
            ->assertInertiaFlash('toast.type', 'success');
        $this->assertNotNull(MasterCategory::withTrashed()->find($sports->id)?->deleted_at);
    }

    public function test_units_chosen_by_a_category_cannot_be_discarded_and_inactive_units_are_not_offered(): void
    {
        $meter = MasterUnit::query()->where('code', 'METER')->sole();
        $sports = $this->parent('120');
        $sports->update(['master_unit_id' => $meter->id]);

        $this->assertTrue($meter->isInUse());

        // Satuan nonaktif tidak boleh dipilih baru, tapi boleh dipertahankan.
        $meter->deactivate();
        $this->as($this->admin)->put(route('master-data.categories.update', $sports), $this->parentPayload(['code' => '120', 'name' => 'Alat Olahraga', 'master_unit_id' => $meter->id]))
            ->assertSessionHasNoErrors();
        $this->as($this->admin)->put(route('master-data.categories.update', $this->parent('010')), $this->parentPayload(['code' => '010', 'name' => 'Furnitur', 'master_unit_id' => $meter->id]))
            ->assertSessionHasErrors('master_unit_id');
    }

    private function parent(string $code): MasterCategory
    {
        return MasterCategory::query()->where('code', $code)->sole();
    }

    private function sub(string $parentCode, string $name): MasterCategory
    {
        return MasterCategory::query()->where('parent_id', $this->parent($parentCode)->id)->where('name', $name)->sole();
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function parentPayload(array $overrides = []): array
    {
        return [
            'code' => '150',
            'name' => 'Perlengkapan Pastoral',
            'master_unit_id' => (string) MasterUnit::query()->where('code', 'UNIT')->value('id'),
            'requires_photo' => '0',
            'default_useful_life_years' => '6',
            'default_tax_group' => 'II',
            'tax_group_reviewed' => '0',
            'needs_maintenance_schedule' => '0',
            ...$overrides,
        ];
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function subPayload(array $overrides = []): array
    {
        return [
            'name' => 'Sub Baru',
            'master_unit_id' => '',
            'requires_photo' => '',
            'default_useful_life_years' => '',
            'default_tax_group' => '',
            'tax_group_reviewed' => '0',
            'needs_maintenance_schedule' => '',
            ...$overrides,
        ];
    }

    /**
     * Masuk sebagai pengguna dengan tenant aktif di session.
     */
    private function as(User $user): self
    {
        return $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $this->tenant->id]);
    }
}
