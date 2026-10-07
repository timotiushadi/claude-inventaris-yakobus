<?php

namespace Tests\Feature\MasterData;

use App\Enums\CustomFieldType;
use App\Exceptions\CustomFieldException;
use App\Models\AssetCustomFieldValue;
use App\Models\CategoryCustomField;
use App\Models\MasterCategory;
use App\Models\SharedMasterAuditLog;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\CategoryCustomFieldSeeder;
use Database\Seeders\MasterCategorySeeder;
use Database\Seeders\MasterUnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsTenantRoles;
use Tests\Concerns\BuildsUsageWorld;
use Tests\TestCase;

/**
 * Checkpoint 3.3b -- SCR-L05 Custom Field per Kategori (FR-02; keputusan
 * 3.3-B, 3.3-C1, 3.3b-C, 3.3b-D). Admin saja. Angka pemakaian dan penguncian
 * tipe dibaca dari nilai Custom Field aset sungguhan (checkpoint 4.5c).
 */
class CustomFieldMasterTest extends TestCase
{
    use BuildsTenantRoles, BuildsUsageWorld, RefreshDatabase;

    private Tenant $tenant;

    private Tenant $kapel;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([MasterUnitSeeder::class, MasterCategorySeeder::class, CategoryCustomFieldSeeder::class]);
        $this->tenant = Tenant::factory()->create(['code' => 'SY']);
        $this->kapel = Tenant::factory()->create(['code' => 'JP']);
        $this->admin = $this->userWithRole($this->tenant, $this->roleWith('admin', ['master.category.view', 'master.other.manage']));
    }

    public function test_seed_holds_the_prd_examples_as_optional_text_fields(): void
    {
        $cctv = $this->sub('040', 'CCTV & Jaringan');

        $this->assertSame(['Alamat IP', 'Arah Sorot'], $cctv->customFields->pluck('name')->all());
        $this->assertSame(['Plat Nomor', 'Nomor Rangka'], $this->parent('130')->customFields->pluck('name')->all());
        $this->assertSame(['Warna', 'Bahan'], $this->sub('070', 'Jubah & Kain Liturgi')->customFields->pluck('name')->all());
        $this->assertSame(6, CategoryCustomField::query()->count());
        $this->assertSame(0, CategoryCustomField::query()->where('is_required', true)->where('data_type', '!=', 'text')->count());

        // Diulang tidak menggandakan.
        $this->seed(CategoryCustomFieldSeeder::class);
        $this->assertSame(6, CategoryCustomField::query()->count());
    }

    public function test_only_admin_sees_the_screen(): void
    {
        $viewer = $this->userWithRole($this->tenant, $this->roleWith('bendahara', ['master.category.view']));
        $category = $this->sub('040', 'CCTV & Jaringan');

        $this->as($viewer)->get(route('master-data.categories.custom-fields.index', $category))->assertForbidden();
        $this->as($viewer)->post(route('master-data.categories.custom-fields.store', $category), $this->payload())->assertForbidden();
    }

    public function test_the_screen_lists_own_fields_usage_and_the_merged_preview(): void
    {
        $category = $this->sub('040', 'CCTV & Jaringan');
        $ipField = $category->customFields()->where('name', 'Alamat IP')->sole();
        // Dua aset SY memakai "Alamat IP"; satu aset JP tidak ikut terhitung di SY.
        $this->useField($ipField, $this->tenant, 2);
        $this->useField($ipField, $this->kapel, 1);

        $this->as($this->admin)->get(route('master-data.categories.custom-fields.index', $category))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('master-data/custom-fields')
                ->where('category.label', '040 · IT & Keamanan › CCTV & Jaringan')
                ->has('fields', 2)
                ->where('fields.0.name', 'Alamat IP')
                ->where('fields.0.usage', 2)
                ->where('fields.0.type_locked', true)
                ->where('fields.1.usage', 0)
                ->where('fields.1.type_locked', false)
                ->where('nextOrder', 3)
                ->where('types', ['text', 'number', 'date', 'boolean', 'choice'])
                ->has('preview', 2)
                ->where('preview.0.source', 'sub')
            );
    }

    public function test_admin_adds_fields_of_every_type_at_parent_and_subcategory_level(): void
    {
        $parent = $this->parent('030');
        $sub = $this->sub('030', 'Audio & Sound System');

        foreach (['text' => 'Merek', 'number' => 'Daya (Watt)', 'date' => 'Tanggal Servis', 'boolean' => 'Berkabel'] as $type => $name) {
            $this->as($this->admin)->post(route('master-data.categories.custom-fields.store', $parent), $this->payload(['name' => $name, 'data_type' => $type]))
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('master-data.categories.custom-fields.index', $parent));
        }

        $this->as($this->admin)->post(route('master-data.categories.custom-fields.store', $sub), $this->payload([
            'name' => 'Bahan', 'data_type' => 'choice', 'options_text' => "Perak\nPerunggu\n\n Lainnya ", 'is_required' => true,
        ]))->assertSessionHasNoErrors();

        $this->assertSame(['Merek', 'Daya (Watt)', 'Tanggal Servis', 'Berkabel'], $parent->customFields()->pluck('name')->all());
        $this->assertSame([1, 2, 3, 4], $parent->customFields()->pluck('sort_order')->all());

        $choice = $sub->customFields()->sole();
        $this->assertSame(CustomFieldType::Choice, $choice->data_type);
        $this->assertSame(['Perak', 'Perunggu', 'Lainnya'], $choice->options);
        $this->assertTrue($choice->is_required);

        $this->assertSame(5, SharedMasterAuditLog::query()->where('table_name', 'category_custom_fields')->where('action', 'created')->count());
    }

    public function test_options_are_only_kept_for_the_choice_type_and_must_be_valid(): void
    {
        $sub = $this->sub('030', 'Audio & Sound System');
        $url = route('master-data.categories.custom-fields.store', $sub);

        $this->as($this->admin)->post($url, $this->payload(['name' => 'Merek', 'options_text' => "A\nB"]))->assertSessionHasNoErrors();
        $this->assertNull($sub->customFields()->where('name', 'Merek')->sole()->options);

        $tooFew = ['name' => 'Bahan', 'data_type' => 'choice', 'options_text' => 'Hanya satu'];
        $this->as($this->admin)->post($url, $this->payload($tooFew))->assertSessionHasErrors('options');

        $tooMany = ['name' => 'Bahan', 'data_type' => 'choice', 'options_text' => implode("\n", range(1, 21))];
        $this->as($this->admin)->post($url, $this->payload($tooMany))->assertSessionHasErrors('options');

        $twins = ['name' => 'Bahan', 'data_type' => 'choice', 'options_text' => "Perak\nPERAK"];
        $this->as($this->admin)->post($url, $this->payload($twins))->assertSessionHasErrors('options');

        $long = ['name' => 'Bahan', 'data_type' => 'choice', 'options_text' => "Perak\n".str_repeat('x', 65)];
        $this->as($this->admin)->post($url, $this->payload($long))->assertSessionHasErrors('options.1');

        $this->assertSame(1, $sub->customFields()->count());
    }

    public function test_a_field_name_is_unique_per_category_ignoring_case_but_may_repeat_across_levels(): void
    {
        $parent = $this->parent('030');
        $sub = $this->sub('030', 'Audio & Sound System');
        $this->as($this->admin)->post(route('master-data.categories.custom-fields.store', $parent), $this->payload(['name' => 'Merek']));

        $this->as($this->admin)->post(route('master-data.categories.custom-fields.store', $parent), $this->payload(['name' => 'merek']))
            ->assertSessionHasErrors('name');

        // Sub-kategori boleh memakai nama yang sama: itu cara menimpa Induk (3.3-C1).
        $this->as($this->admin)->post(route('master-data.categories.custom-fields.store', $sub), $this->payload(['name' => 'Merek']))
            ->assertSessionHasNoErrors();
    }

    public function test_the_type_is_locked_once_assets_use_the_field_but_the_rest_stays_editable(): void
    {
        $used = $this->sub('040', 'CCTV & Jaringan')->customFields()->where('name', 'Alamat IP')->sole();
        // Cukup satu aset di tenant mana pun -- di sini Kapel, bukan tenant aktif.
        $this->useField($used, $this->kapel, 1);

        $this->as($this->admin)->put(route('master-data.custom-fields.update', $used), $this->payload(['name' => 'Alamat IP', 'data_type' => 'number']))
            ->assertSessionHasErrors('data_type');
        $this->assertSame(CustomFieldType::Text, $used->fresh()?->data_type);

        $this->as($this->admin)->put(route('master-data.custom-fields.update', $used), $this->payload([
            'name' => 'Alamat IP Kamera', 'data_type' => 'text', 'is_required' => true, 'sort_order' => 5,
        ]))->assertSessionHasNoErrors();

        $fresh = $used->fresh();
        $this->assertSame(['Alamat IP Kamera', true, 5], [$fresh?->name, $fresh?->is_required, $fresh?->sort_order]);
    }

    public function test_a_field_used_only_by_another_tenant_is_kept_and_shows_zero_here(): void
    {
        $used = $this->sub('040', 'CCTV & Jaringan')->customFields()->where('name', 'Alamat IP')->sole();
        $this->useField($used, $this->kapel, 2);

        $this->as($this->admin)->get(route('master-data.categories.custom-fields.index', $used->master_category_id))
            ->assertInertia(fn (Assert $page) => $page->where('fields.0.usage', 0)->where('fields.0.type_locked', true));

        $this->as($this->admin)->delete(route('master-data.custom-fields.destroy'), ['ids' => [$used->id]])
            ->assertInertiaFlash('toast.type', 'warning');

        $this->assertNull($used->fresh()?->deleted_at);
    }

    public function test_the_type_of_an_unused_field_can_change(): void
    {
        $free = $this->sub('040', 'CCTV & Jaringan')->customFields()->where('name', 'Arah Sorot')->sole();

        $this->as($this->admin)->put(route('master-data.custom-fields.update', $free), $this->payload([
            'name' => 'Arah Sorot', 'data_type' => 'choice', 'options_text' => "Utara\nSelatan",
        ]))->assertSessionHasNoErrors();

        $this->assertSame(CustomFieldType::Choice, $free->fresh()?->data_type);
        $this->assertSame(['Utara', 'Selatan'], $free->fresh()?->options);
    }

    public function test_the_model_refuses_a_type_change_on_a_used_field(): void
    {
        $used = $this->sub('040', 'CCTV & Jaringan')->customFields()->where('name', 'Alamat IP')->sole();
        $this->useField($used, $this->tenant, 1);

        $this->expectException(CustomFieldException::class);
        $used->update(['data_type' => CustomFieldType::Number]);
    }

    public function test_a_used_field_is_not_discarded_but_a_free_one_is(): void
    {
        $fields = $this->sub('040', 'CCTV & Jaringan')->customFields;
        [$used, $free] = [$fields[0], $fields[1]];
        $this->useField($used, $this->tenant, 1);

        $this->as($this->admin)->delete(route('master-data.custom-fields.destroy'), ['ids' => [$used->id, $free->id]])
            ->assertInertiaFlash('toast.type', 'warning')
            ->assertRedirect(route('master-data.categories.custom-fields.index', $used->master_category_id));

        $this->assertNull($used->fresh()?->deleted_at);
        $this->assertNotNull(CategoryCustomField::withTrashed()->find($free->id)?->deleted_at);
    }

    public function test_a_category_with_custom_fields_cannot_be_discarded(): void
    {
        $category = $this->sub('040', 'CCTV & Jaringan');

        $this->as($this->admin)->delete(route('master-data.categories.destroy'), ['ids' => [$category->id]])
            ->assertInertiaFlash('toast.type', 'warning');
        $this->assertNull($category->fresh()?->deleted_at);
    }

    public function test_a_subcategory_field_replaces_the_parent_field_of_the_same_name_in_place(): void
    {
        $parent = $this->parent('030');
        $sub = $this->sub('030', 'Audio & Sound System');
        $this->field($parent, 'Merek', 1);
        $this->field($parent, 'Bahan', 2);
        $this->field($parent, 'Warna', 3);
        $own = $this->field($sub, 'bahan', 1, CustomFieldType::Number);
        $this->field($sub, 'Daya', 2);

        $merged = $sub->effectiveCustomFields();

        $this->assertSame(['Merek', 'bahan', 'Warna', 'Daya'], $merged->map(fn (array $e): string => $e['field']->name)->all());
        $this->assertSame(['parent', 'sub', 'parent', 'sub'], $merged->pluck('source')->all());
        $this->assertSame($own->id, $merged[1]['field']->id);
        $this->assertSame(CustomFieldType::Number, $merged[1]['field']->data_type);

        // Kategori Induk hanya membaca miliknya sendiri.
        $this->assertSame(['Merek', 'Bahan', 'Warna'], $parent->effectiveCustomFields()->map(fn (array $e): string => $e['field']->name)->all());
    }

    public function test_inactive_fields_drop_out_of_the_merged_form(): void
    {
        $sub = $this->sub('030', 'Audio & Sound System');
        $this->field($sub, 'Merek', 1);
        $this->field($sub, 'Lama', 2)->update(['is_active' => false]);

        $this->assertSame(['Merek'], $sub->effectiveCustomFields()->map(fn (array $e): string => $e['field']->name)->all());
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'name' => 'Merek', 'data_type' => 'text', 'is_required' => false, ...$overrides,
        ];
    }

    private function as(User $user): self
    {
        return $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $this->tenant->id]);
    }

    private function parent(string $code): MasterCategory
    {
        return MasterCategory::query()->where('code', $code)->sole();
    }

    private function sub(string $code, string $name): MasterCategory
    {
        return MasterCategory::query()->where('parent_id', $this->parent($code)->id)->where('name', $name)->sole();
    }

    /**
     * Pakai field pada `$count` aset baru di tenant (di Sub-kategori field itu,
     * atau Sub-kategori baru bila field milik Kategori Induk): satu baris nilai
     * per aset.
     */
    private function useField(CategoryCustomField $field, Tenant $tenant, int $count): void
    {
        $category = $field->category;
        $first = $this->assetOf($tenant, $this->itemIn($tenant, $category->isParent() ? $this->subcategory($category) : $category));
        AssetCustomFieldValue::factory()->create(['asset_id' => $first->id, 'category_custom_field_id' => $field->id]);

        for ($n = 1; $n < $count; $n++) {
            AssetCustomFieldValue::factory()->create(['asset_id' => $this->siblingOf($first)->id, 'category_custom_field_id' => $field->id]);
        }
    }

    private function field(MasterCategory $category, string $name, int $order, CustomFieldType $type = CustomFieldType::Text): CategoryCustomField
    {
        return CategoryCustomField::factory()->create([
            'master_category_id' => $category->id, 'name' => $name, 'sort_order' => $order, 'data_type' => $type,
        ]);
    }
}
