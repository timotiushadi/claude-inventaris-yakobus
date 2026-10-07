<?php

namespace Tests\Feature\MasterData;

use App\Exceptions\ItemStructureException;
use App\Models\MasterCategory;
use App\Models\MasterItem;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\MasterCategorySeeder;
use Database\Seeders\MasterConsumableKeywordSeeder;
use Database\Seeders\MasterUnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsTenantRoles;
use Tests\Concerns\BuildsUsageWorld;
use Tests\TestCase;

/**
 * Checkpoint 3.3b -- SCR-L04 Jenis Barang per tenant (FR-01, BR-01, BR-10,
 * BR-178; keputusan 3.3-D1, 3.3b-A, 3.3b-B). Angka pemakaian dibaca dari aset
 * sungguhan (checkpoint 4.5c).
 */
class ItemMasterTest extends TestCase
{
    use BuildsTenantRoles, BuildsUsageWorld, RefreshDatabase;

    private Tenant $tenant;

    private Tenant $other;

    private User $admin;

    private User $inventaris;

    private MasterCategory $audio;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([MasterUnitSeeder::class, MasterCategorySeeder::class, MasterConsumableKeywordSeeder::class]);
        $this->tenant = Tenant::factory()->create(['code' => 'SY']);
        $this->other = Tenant::factory()->create(['code' => 'JP']);
        $this->admin = $this->userWithRole($this->tenant, $this->roleWith('admin', ['master.category.view', 'master.other.manage', 'master.item-type.create']));
        $this->inventaris = $this->userWithRole($this->tenant, $this->roleWith('inventaris', ['master.category.view', 'master.item-type.create']));
        $this->audio = $this->sub('030', 'Audio & Sound System');
    }

    public function test_inventaris_adds_an_item_in_the_active_tenant(): void
    {
        $this->as($this->inventaris)
            ->post(route('master-data.subcategories.items.store', $this->audio), ['name' => 'Speaker Aktif'])
            ->assertRedirect(route('master-data.categories.index'))
            ->assertInertiaFlash('toast.type', 'success');

        $item = MasterItem::withoutGlobalScopes()->where('name', 'Speaker Aktif')->sole();
        $this->assertSame($this->tenant->id, $item->tenant_id);
        $this->assertSame($this->audio->id, $item->master_category_id);
        $this->assertTrue($item->is_active);
    }

    public function test_roles_without_the_item_capability_cannot_add_or_rename(): void
    {
        $sarpras = $this->userWithRole($this->tenant, $this->roleWith('sarpras', ['master.category.view']));
        $item = $this->item($this->tenant, 'Speaker Aktif');

        $this->as($sarpras)->post(route('master-data.subcategories.items.store', $this->audio), ['name' => 'Mixer'])->assertForbidden();
        $this->as($sarpras)->put(route('master-data.items.update', $item), ['name' => 'Mixer'])->assertForbidden();
        $this->assertSame('Speaker Aktif', $item->fresh()?->name);
    }

    public function test_inventaris_renames_but_cannot_deactivate_or_discard(): void
    {
        $item = $this->item($this->tenant, 'Speaker Aktif');

        $this->as($this->inventaris)->put(route('master-data.items.update', $item), ['name' => 'Speaker Pasif'])
            ->assertRedirect(route('master-data.categories.index'));
        $this->assertSame('Speaker Pasif', $item->fresh()?->name);

        $this->as($this->inventaris)->put(route('master-data.items.update', $item), ['name' => 'Speaker Pasif', 'is_active' => false])
            ->assertSessionHasErrors('is_active');
        $this->assertTrue($item->fresh()?->is_active);

        $this->as($this->inventaris)->delete(route('master-data.items.destroy'), ['ids' => [$item->id]])->assertForbidden();
        $this->assertNull($item->fresh()?->deleted_at);
    }

    /**
     * Pesan `prohibited` Master Data tetap teks global; pesan khusus Item Anak
     * (4.5b) tidak boleh bocor ke sini.
     */
    public function test_the_prohibited_is_active_message_is_the_global_one(): void
    {
        $item = $this->item($this->tenant, 'Speaker Aktif');

        $this->as($this->inventaris)->put(route('master-data.items.update', $item), ['name' => 'Speaker Aktif', 'is_active' => false])
            ->assertSessionHasErrors(['is_active' => 'Status aktif tidak boleh diubah.']);
    }

    public function test_admin_deactivates_and_discards(): void
    {
        $item = $this->item($this->tenant, 'Speaker Cadangan');

        $this->as($this->admin)->put(route('master-data.items.update', $item), ['name' => 'Speaker Cadangan', 'is_active' => false])
            ->assertSessionHasNoErrors();
        $this->assertFalse($item->fresh()?->is_active);

        $this->as($this->admin)->delete(route('master-data.items.destroy'), ['ids' => [$item->id]])
            ->assertInertiaFlash('toast.type', 'success');
        $this->assertNotNull(MasterItem::withTrashed()->find($item->id)?->deleted_at);
    }

    public function test_an_exact_duplicate_in_the_same_subcategory_is_rejected_ignoring_case_and_spaces(): void
    {
        $this->item($this->tenant, 'Speaker Aktif');

        foreach (['speaker aktif', 'SPEAKERAKTIF', '  Speaker   Aktif '] as $name) {
            $this->as($this->inventaris)
                ->post(route('master-data.subcategories.items.store', $this->audio), ['name' => $name])
                ->assertSessionHasErrors('name');
        }

        $this->assertSame(1, MasterItem::query()->count());
    }

    public function test_an_exact_duplicate_cannot_be_forced_with_confirmation(): void
    {
        $this->item($this->tenant, 'Speaker Aktif');

        $this->as($this->inventaris)
            ->post(route('master-data.subcategories.items.store', $this->audio), ['name' => 'speaker aktif', 'confirm_name' => 'speaker aktif'])
            ->assertSessionHasErrors('name');
        $this->assertSame(1, MasterItem::query()->count());
    }

    public function test_the_same_name_is_allowed_in_another_tenant_and_a_renamed_item_ignores_itself(): void
    {
        $this->item($this->other, 'Speaker Aktif');
        $mine = $this->item($this->tenant, 'Speaker Aktif');

        // Ganti besar/kecil pada namanya sendiri bukan duplikat.
        $this->as($this->inventaris)->put(route('master-data.items.update', $mine), ['name' => 'speaker aktif'])
            ->assertSessionHasNoErrors();
        $this->assertSame('speaker aktif', $mine->fresh()?->name);
    }

    public function test_a_similar_name_saves_nothing_until_confirmed(): void
    {
        $this->item($this->tenant, 'Speaker Aktif');
        $url = route('master-data.subcategories.items.store', $this->audio);

        $this->as($this->inventaris)->post($url, ['name' => 'Speaker Aktiv'])
            ->assertRedirect(route('master-data.categories.index'))
            ->assertInertiaFlash('item_warnings.name', 'Speaker Aktiv')
            ->assertInertiaFlash('item_warnings.similar.0.name', 'Speaker Aktif')
            ->assertInertiaFlash('item_warnings.similar.0.path', '030 · Elektronik › Audio & Sound System');
        $this->assertSame(1, MasterItem::query()->count());

        // Mengubah nama sesudah peringatan membatalkan konfirmasi.
        $this->as($this->inventaris)->post($url, ['name' => 'Speaker Aktiv', 'confirm_name' => 'Speaker Aktivs'])
            ->assertInertiaFlash('item_warnings.name', 'Speaker Aktiv');
        $this->assertSame(1, MasterItem::query()->count());

        $this->as($this->inventaris)->post($url, ['name' => 'Speaker Aktiv', 'confirm_name' => 'Speaker Aktiv'])
            ->assertInertiaFlash('toast.type', 'success');
        $this->assertSame(2, MasterItem::query()->count());
    }

    public function test_the_same_name_in_another_subcategory_only_warns(): void
    {
        $this->item($this->tenant, 'Kabel Roll', $this->sub('080', 'Perlengkapan Kantor & Ruang'));

        $this->as($this->inventaris)
            ->post(route('master-data.subcategories.items.store', $this->audio), ['name' => 'Kabel Roll'])
            ->assertInertiaFlash('item_warnings.similar.0.path', '080 · Peralatan Kantor › Perlengkapan Kantor & Ruang');
        $this->assertSame(1, MasterItem::query()->count());
    }

    public function test_a_consumable_keyword_only_warns_and_can_be_confirmed(): void
    {
        $url = route('master-data.subcategories.items.store', $this->audio);

        $this->as($this->inventaris)->post($url, ['name' => 'Kertas HVS A4'])
            ->assertInertiaFlash('item_warnings.keywords', ['kertas']);
        $this->assertSame(0, MasterItem::query()->count());

        $this->as($this->inventaris)->post($url, ['name' => 'Kertas HVS A4', 'confirm_name' => 'Kertas HVS A4']);
        $this->assertSame(1, MasterItem::query()->count());
    }

    public function test_a_keyword_must_match_a_whole_word(): void
    {
        $this->as($this->inventaris)
            ->post(route('master-data.subcategories.items.store', $this->audio), ['name' => 'Kertasan Antik'])
            ->assertInertiaFlashMissing('item_warnings');
        $this->assertSame(1, MasterItem::query()->count());
    }

    public function test_renaming_only_warns_when_the_name_changed(): void
    {
        $item = $this->item($this->tenant, 'Kertas Kado');

        // Hanya status yang berubah: tidak ada peringatan meski nama cocok kata kunci.
        $this->as($this->admin)->put(route('master-data.items.update', $item), ['name' => 'Kertas Kado', 'is_active' => false])
            ->assertInertiaFlashMissing('item_warnings');
        $this->assertFalse($item->fresh()?->is_active);
    }

    public function test_items_belong_to_a_subcategory_and_stay_there(): void
    {
        $parent = $this->parent('030');

        $this->as($this->inventaris)->post(route('master-data.subcategories.items.store', $parent), ['name' => 'Speaker'])->assertNotFound();

        $item = $this->item($this->tenant, 'Speaker Aktif');
        $item->master_category_id = $this->sub('030', 'Visual & Proyeksi')->id;

        $this->expectException(ItemStructureException::class);
        $item->save();
    }

    public function test_an_item_cannot_be_created_directly_under_a_parent_category(): void
    {
        $this->expectException(ItemStructureException::class);

        $this->item($this->tenant, 'Speaker', $this->parent('030'));
    }

    public function test_an_inactive_subcategory_takes_no_new_items(): void
    {
        $this->audio->update(['is_active' => false]);

        $this->as($this->inventaris)
            ->post(route('master-data.subcategories.items.store', $this->audio), ['name' => 'Speaker Aktif'])
            ->assertSessionHasErrors('name');
    }

    public function test_items_of_another_tenant_are_invisible_and_untouchable(): void
    {
        $theirs = $this->item($this->other, 'Speaker Rahasia');

        $this->as($this->inventaris)->put(route('master-data.items.update', $theirs), ['name' => 'Diubah'])->assertNotFound();
        $this->as($this->admin)->delete(route('master-data.items.destroy'), ['ids' => [$theirs->id]])->assertNotFound();
        $this->assertSame('Speaker Rahasia', MasterItem::withoutGlobalScopes()->find($theirs->id)?->name);

        $this->as($this->inventaris)->get(route('master-data.categories.index'))
            ->assertInertia(fn (Assert $page) => $page->where('categories.2.children.0.items', []));
    }

    public function test_the_tree_lists_items_with_active_tenant_usage(): void
    {
        $speaker = $this->item($this->tenant, 'Speaker Aktif');
        $this->item($this->tenant, 'Mixer Audio');
        // Dua aset SY memakai "Speaker Aktif"; Jenis Barang Kapel bernama sama
        // (baris lain) dengan aset sendiri tidak ikut terhitung.
        $this->siblingOf($this->assetOf($this->tenant, $speaker));
        $this->assetOf($this->other, $this->item($this->other, 'Speaker Aktif'));

        $this->as($this->inventaris)->get(route('master-data.categories.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canManage', false)
                ->where('canEditItems', true)
                ->where('categories.2.children.0.name', 'Audio & Sound System')
                ->has('categories.2.children.0.items', 2)
                ->where('categories.2.children.0.items.0.name', 'Mixer Audio')
                ->where('categories.2.children.0.items.0.usage', 0)
                ->where('categories.2.children.0.items.1.name', 'Speaker Aktif')
                ->where('categories.2.children.0.items.1.usage', 2)
                ->where('categories.2.children.0.usage', 2)
            );
    }

    public function test_an_item_used_by_assets_is_not_discarded_but_the_rest_are(): void
    {
        $used = $this->item($this->tenant, 'Speaker Aktif');
        $free = $this->item($this->tenant, 'Mixer Audio');
        $this->assetOf($this->tenant, $used);

        $this->as($this->admin)->delete(route('master-data.items.destroy'), ['ids' => [$used->id, $free->id]])
            ->assertInertiaFlash('toast.type', 'warning');

        $this->assertNull($used->fresh()?->deleted_at);
        $this->assertNotNull(MasterItem::withTrashed()->find($free->id)?->deleted_at);
    }

    public function test_a_subcategory_with_items_in_any_tenant_cannot_be_discarded(): void
    {
        $this->item($this->other, 'Speaker Aktif');

        $this->as($this->admin)->delete(route('master-data.categories.destroy'), ['ids' => [$this->audio->id]])
            ->assertInertiaFlash('toast.type', 'warning');

        $this->assertNull($this->audio->fresh()?->deleted_at);
    }

    /**
     * Masuk sebagai pengguna dengan tenant aktif di session.
     */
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

    private function item(Tenant $tenant, string $name, ?MasterCategory $category = null): MasterItem
    {
        return MasterItem::factory()->create([
            'tenant_id' => $tenant->id,
            'master_category_id' => ($category ?? $this->audio)->id,
            'name' => $name,
        ]);
    }
}
