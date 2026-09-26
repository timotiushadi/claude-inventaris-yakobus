<?php

namespace Tests\Feature\Assets;

use App\Enums\CustomFieldType;
use App\Enums\TaxGroup;
use App\Models\Asset;
use App\Models\AssetDraft;
use App\Models\CategoryCustomField;
use App\Models\Division;
use App\Models\Donor;
use App\Models\Location;
use App\Models\MasterCategory;
use App\Models\MasterItem;
use App\Models\MasterStatus;
use App\Models\Partner;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsTenantRoles;
use Tests\TestCase;

/**
 * Checkpoint 4.2a -- SCR-C04 wizard Catat Aset, SCR-C02 Daftar Draft, SCR-C09
 * Finalisasi (FR-05, BR-12, BR-14, BR-109, BR-119, BR-122, BR-171, DD-25,
 * DD-49). Lewat HTTP sungguhan: draft disimpan setengah jalan, lalu
 * difinalkan menjadi aset bernomor.
 */
class AssetWizardTest extends TestCase
{
    use BuildsTenantRoles, RefreshDatabase;

    private Tenant $tenant;

    private Tenant $other;

    private User $inventaris;

    private MasterCategory $parent;

    private MasterCategory $sub;

    private MasterItem $item;

    private Location $room;

    private Division $division;

    private Partner $supplier;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-09-25 10:00:00');
        Storage::fake('public');

        $this->tenant = Tenant::factory()->create(['code' => 'SY']);
        $this->other = Tenant::factory()->create(['code' => 'JP']);
        $this->inventaris = $this->userWithRole($this->tenant, $this->roleWith('inventaris', [
            'asset.manage', 'asset.bulk-draft', 'master.item-type.create',
        ]));

        MasterStatus::factory()->create(['code' => 'BAIK', 'name' => 'Baik']);
        $this->parent = MasterCategory::factory()->create([
            'code' => '070', 'default_useful_life_years' => 5, 'default_tax_group' => TaxGroup::II, 'requires_photo' => false,
        ]);
        $this->sub = MasterCategory::factory()->sub($this->parent)->create(['name' => 'Kursi']);
        $this->item = MasterItem::factory()->create([
            'tenant_id' => $this->tenant->id, 'master_category_id' => $this->sub->id, 'name' => 'Kursi Lipat Besi',
        ]);
        $this->room = Location::factory()->room(Location::factory()->create(['tenant_id' => $this->tenant->id]))->create();
        $this->division = Division::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Rumah Tangga Paroki']);
        $this->supplier = Partner::factory()->create(['role' => Partner::ROLE_SUPPLIER]);
    }

    /**
     * @return array<string, mixed>
     */
    private function completeInput(array $overrides = []): array
    {
        return [
            'master_item_id' => $this->item->id,
            'brand' => 'Chitose',
            'model_type' => 'CH-200',
            'serial_number' => '',
            'acquired_day' => '12',
            'acquired_month' => '3',
            'acquired_year' => '2024',
            'location_id' => $this->room->id,
            'division_id' => $this->division->id,
            'unit_type' => Asset::UNIT_BENDA_SENDIRI,
            'purchase_price' => '1500000',
            'other_costs' => '25000.50',
            'useful_life_years' => '5',
            'tax_group' => 'II',
            'acquisition_source' => Asset::ACQUISITION_PEMBELIAN,
            'invoice_number' => 'NOTA-001',
            'purchase_date' => '2024-03-12',
            'mitra_id' => $this->supplier->id,
            ...$overrides,
        ];
    }

    private function asInventaris(): static
    {
        return $this->actingAs($this->inventaris)->withSession([TenantContext::SESSION_KEY => $this->tenant->id]);
    }

    private function onlyDraft(): AssetDraft
    {
        app(TenantContext::class)->set($this->tenant, remember: false);

        return AssetDraft::query()->sole();
    }

    // -- Draft -----------------------------------------------------------------

    public function test_a_half_filled_draft_can_be_saved_and_has_no_number(): void
    {
        $this->asInventaris()
            ->post(route('assets.drafts.store'), ['master_item_id' => $this->item->id, 'brand' => 'Chitose'])
            ->assertRedirect(route('assets.drafts.index'));

        $draft = $this->onlyDraft();
        $this->assertSame($this->item->id, $draft->master_item_id);
        $this->assertSame('Chitose', $draft->payload['brand']);
        $this->assertSame($this->inventaris->id, $draft->created_by);
        $this->assertSame(0, Asset::query()->count());
    }

    public function test_the_draft_list_shows_the_item_and_flags_drafts_older_than_a_month(): void
    {
        app(TenantContext::class)->set($this->tenant, remember: false);
        AssetDraft::factory()->create([
            'tenant_id' => $this->tenant->id, 'master_item_id' => $this->item->id,
            'created_by' => $this->inventaris->id, 'created_at' => now()->subMonths(2),
        ]);
        AssetDraft::factory()->create(['tenant_id' => $this->other->id]);

        $this->asInventaris()->get(route('assets.drafts.index'))->assertInertia(fn (Assert $page) => $page
            ->component('assets/drafts/index')
            ->has('drafts', 1)
            ->where('drafts.0.item_name', 'Kursi Lipat Besi')
            ->where('drafts.0.category', '070 · '.$this->parent->name.' › Kursi')
            ->where('drafts.0.is_stale', true)
        );
    }

    public function test_a_draft_of_another_tenant_is_not_found(): void
    {
        app(TenantContext::class)->set($this->other, remember: false);
        $foreign = AssetDraft::factory()->create(['tenant_id' => $this->other->id]);

        $this->asInventaris()->get(route('assets.drafts.edit', $foreign->id))->assertNotFound();
        $this->asInventaris()->delete(route('assets.drafts.destroy', $foreign->id))->assertNotFound();
    }

    public function test_discarding_a_draft_removes_it_and_its_photos(): void
    {
        $this->asInventaris()->post(route('assets.drafts.store'), [
            'photos' => [UploadedFile::fake()->image('kursi.jpg')],
        ]);
        $draft = $this->onlyDraft();
        $path = $draft->payload['photos'][0]['path'];
        Storage::disk('public')->assertExists($path);

        $this->asInventaris()->delete(route('assets.drafts.destroy', $draft->id))->assertRedirect(route('assets.drafts.index'));

        $this->assertSame(0, AssetDraft::query()->count());
        Storage::disk('public')->assertMissing($path);
    }

    public function test_roles_without_asset_input_rights_cannot_open_the_wizard_or_drafts(): void
    {
        $bendahara = $this->userWithRole($this->tenant, $this->roleWith('bendahara', ['asset.view']));
        $session = [TenantContext::SESSION_KEY => $this->tenant->id];

        $this->actingAs($bendahara)->withSession($session)->get(route('assets.create'))->assertForbidden();
        $this->actingAs($bendahara)->withSession($session)->get(route('assets.drafts.index'))->assertForbidden();
        $this->actingAs($bendahara)->withSession($session)->post(route('assets.drafts.store'), [])->assertForbidden();
    }

    public function test_the_wizard_offers_only_active_options_of_the_active_tenant(): void
    {
        MasterItem::factory()->create(['tenant_id' => $this->other->id, 'master_category_id' => $this->sub->id, 'name' => 'Kursi JP']);
        MasterItem::factory()->create(['tenant_id' => $this->tenant->id, 'master_category_id' => $this->sub->id, 'name' => 'Kursi Nonaktif', 'is_active' => false]);
        Partner::factory()->create(['role' => Partner::ROLE_VENDOR]);

        $this->asInventaris()->get(route('assets.create'))->assertInertia(fn (Assert $page) => $page
            ->component('assets/create')
            ->has('categories', 1)
            ->where('categories.0.subcategories.0.items', [[
                'id' => $this->item->id, 'name' => 'Kursi Lipat Besi', 'consumable_keywords' => [],
            ]])
            ->where('categories.0.subcategories.0.default_useful_life_years', 5)
            ->where('categories.0.subcategories.0.default_tax_group', 'II')
            ->has('rooms', 1)
            ->has('divisions', 1)
            ->where('suppliers', [['id' => $this->supplier->id, 'label' => $this->supplier->name]])
            ->where('canAddItemType', true)
        );
    }

    // -- Finalisasi ------------------------------------------------------------

    public function test_finalizing_issues_a_number_with_status_baik_and_copies_the_values(): void
    {
        $this->asInventaris()
            ->post(route('assets.drafts.store'), [...$this->completeInput(), 'intent' => 'finalize'])
            ->assertRedirect(route('assets.drafts.finalize.show', $this->onlyDraft()->id));

        $draft = $this->onlyDraft();
        $this->asInventaris()->get(route('assets.drafts.finalize.show', $draft->id))->assertInertia(fn (Assert $page) => $page
            ->component('assets/drafts/finalize')
            ->where('problems', [])
            ->where('draft.number_preview', 'SY-070-······-2024')
        );

        $response = $this->asInventaris()->post(route('assets.drafts.finalize.store', $draft->id));

        $asset = Asset::query()->sole();
        $response->assertRedirect(route('assets.finalized', $asset->id));

        $this->assertSame('SY-070-000001-2024', $asset->asset_number);
        $this->assertSame($this->parent->id, $asset->master_category_id);
        $this->assertSame('BAIK', $asset->status->code);
        $this->assertSame('1500000.00', $asset->purchase_price);
        $this->assertSame('25000.50', $asset->other_costs);
        $this->assertSame('1525000.50', $asset->acquisition_value);
        $this->assertSame('1525000.50', $asset->book_value_accounting);
        $this->assertSame('1525000.50', $asset->book_value_tax);
        $this->assertSame(Asset::SOURCE_DEFAULT_KATEGORI, $asset->useful_life_source);
        $this->assertSame(Asset::SOURCE_DEFAULT_KATEGORI, $asset->tax_group_source);
        $this->assertSame('CH-200', $asset->model_type);
        $this->assertNull($asset->serial_number);
        $this->assertSame('NOTA-001', $asset->invoice_number);
        $this->assertSame($this->inventaris->id, $asset->created_by);
        $this->assertSame(0, AssetDraft::query()->count());

        $this->asInventaris()->get(route('assets.finalized', $asset->id))->assertInertia(fn (Assert $page) => $page
            ->component('assets/finalized')
            ->where('asset.asset_number', 'SY-070-000001-2024')
            ->where('asset.status', 'Baik')
        );
    }

    public function test_changing_the_category_defaults_is_recorded_as_a_manual_override(): void
    {
        $this->asInventaris()->post(route('assets.drafts.store'), $this->completeInput(['useful_life_years' => '8', 'tax_group' => 'III']));
        $this->asInventaris()->post(route('assets.drafts.finalize.store', $this->onlyDraft()->id));

        $asset = Asset::query()->sole();
        $this->assertSame(8, $asset->useful_life_years);
        $this->assertSame(TaxGroup::III, $asset->tax_group);
        $this->assertSame(Asset::SOURCE_OVERRIDE_MANUAL, $asset->useful_life_source);
        $this->assertSame(Asset::SOURCE_OVERRIDE_MANUAL, $asset->tax_group_source);
    }

    public function test_an_incomplete_draft_lists_its_problems_and_cannot_be_finalized(): void
    {
        $this->asInventaris()->post(route('assets.drafts.store'), $this->completeInput([
            'acquired_day' => '', 'division_id' => '', 'invoice_number' => '',
        ]));
        $draft = $this->onlyDraft();

        $this->asInventaris()->get(route('assets.drafts.finalize.show', $draft->id))->assertInertia(fn (Assert $page) => $page
            ->where('problems', fn ($problems) => count($problems) >= 3)
        );

        $this->asInventaris()->post(route('assets.drafts.finalize.store', $draft->id))->assertSessionHasErrors(['acquired_day', 'division_id', 'invoice_number']);
        $this->assertSame(0, Asset::query()->count());
        $this->assertSame(1, AssetDraft::query()->count());
    }

    public function test_the_acquisition_date_must_be_between_1950_and_today(): void
    {
        foreach ([['31', '12', '1949'], ['26', '9', '2026'], ['30', '2', '2024']] as [$day, $month, $year]) {
            $this->asInventaris()->post(route('assets.drafts.store'), $this->completeInput([
                'acquired_day' => $day, 'acquired_month' => $month, 'acquired_year' => $year,
            ]));
            $draft = $this->onlyDraft();

            $this->asInventaris()->post(route('assets.drafts.finalize.store', $draft->id))->assertSessionHasErrors('acquired_year');
            $draft->delete();
        }

        $this->assertSame(0, Asset::query()->count());
    }

    public function test_a_room_of_another_tenant_is_refused_at_finalization(): void
    {
        $foreignRoom = Location::factory()->room(Location::factory()->create(['tenant_id' => $this->other->id]))->create();

        $this->asInventaris()->post(route('assets.drafts.store'), $this->completeInput(['location_id' => $foreignRoom->id]));

        $this->asInventaris()->post(route('assets.drafts.finalize.store', $this->onlyDraft()->id))->assertSessionHasErrors('location_id');
    }

    public function test_a_vendor_only_partner_is_not_accepted_as_supplier(): void
    {
        $vendor = Partner::factory()->create(['role' => Partner::ROLE_VENDOR]);

        $this->asInventaris()->post(route('assets.drafts.store'), $this->completeInput(['mitra_id' => $vendor->id]));

        $this->asInventaris()->post(route('assets.drafts.finalize.store', $this->onlyDraft()->id))->assertSessionHasErrors('mitra_id');
    }

    public function test_a_donation_may_leave_the_donor_empty_and_drops_purchase_data(): void
    {
        $this->asInventaris()->post(route('assets.drafts.store'), $this->completeInput([
            'acquisition_source' => Asset::ACQUISITION_DONASI, 'invoice_number' => '', 'purchase_date' => '', 'mitra_id' => '',
        ]));
        $this->asInventaris()->post(route('assets.drafts.finalize.store', $this->onlyDraft()->id))->assertSessionHasNoErrors();

        $asset = Asset::query()->sole();
        $this->assertSame(Asset::ACQUISITION_DONASI, $asset->acquisition_source);
        $this->assertNull($asset->donor_id);
        $this->assertNull($asset->mitra_id);
        $this->assertNull($asset->invoice_number);
    }

    public function test_a_donation_can_name_a_donor(): void
    {
        $donor = Donor::factory()->create();

        $this->asInventaris()->post(route('assets.drafts.store'), $this->completeInput([
            'acquisition_source' => Asset::ACQUISITION_DONASI, 'donor_id' => $donor->id,
        ]));
        $this->asInventaris()->post(route('assets.drafts.finalize.store', $this->onlyDraft()->id))->assertSessionHasNoErrors();

        $this->assertSame($donor->id, Asset::query()->sole()->donor_id);
    }

    public function test_a_category_that_requires_a_photo_blocks_finalization_without_one(): void
    {
        $this->parent->update(['requires_photo' => true]);

        $this->asInventaris()->post(route('assets.drafts.store'), $this->completeInput());
        $this->asInventaris()->post(route('assets.drafts.finalize.store', $this->onlyDraft()->id))->assertSessionHasErrors('photos');
    }

    public function test_photos_move_to_the_asset_and_the_chosen_one_is_primary(): void
    {
        $this->parent->update(['requires_photo' => true]);

        $this->asInventaris()->post(route('assets.drafts.store'), [
            ...$this->completeInput(),
            'photos' => [UploadedFile::fake()->image('depan.jpg'), UploadedFile::fake()->image('samping.jpg')],
            'primary_photo' => 'new:1',
        ]);
        $draft = $this->onlyDraft();
        $draftId = $draft->id;

        $this->asInventaris()->post(route('assets.drafts.finalize.store', $draftId))->assertSessionHasNoErrors();

        $asset = Asset::query()->sole();
        $photos = $asset->photos()->orderBy('created_at')->get();
        $this->assertCount(2, $photos);
        $this->assertSame([false, true], $photos->pluck('is_primary')->all());

        foreach ($photos as $photo) {
            $this->assertStringStartsWith('assets/'.$asset->id.'/', $photo->path);
            Storage::disk('public')->assertExists($photo->path);
        }

        Storage::disk('public')->assertMissing('asset-drafts/'.$draftId);
    }

    public function test_required_custom_fields_are_checked_and_stored(): void
    {
        $capacity = CategoryCustomField::factory()->create([
            'master_category_id' => $this->sub->id, 'name' => 'Kapasitas', 'data_type' => CustomFieldType::Number, 'is_required' => true,
        ]);

        $this->asInventaris()->post(route('assets.drafts.store'), $this->completeInput());
        $draft = $this->onlyDraft();
        $this->asInventaris()->post(route('assets.drafts.finalize.store', $draft->id))->assertSessionHasErrors('custom_fields.'.$capacity->id);

        $this->asInventaris()->post(route('assets.drafts.update', $draft->id), $this->completeInput(['custom_fields' => [$capacity->id => '4']]));
        $this->asInventaris()->post(route('assets.drafts.finalize.store', $draft->id))->assertSessionHasNoErrors();

        $value = Asset::query()->sole()->customFieldValues()->sole();
        $this->assertSame($capacity->id, $value->category_custom_field_id);
        $this->assertSame('4', $value->value);
    }

    public function test_numbers_keep_running_across_finalizations_in_the_same_category(): void
    {
        foreach (['2024', '2019'] as $year) {
            $this->asInventaris()->post(route('assets.drafts.store'), $this->completeInput(['acquired_year' => $year]));
            $this->asInventaris()->post(route('assets.drafts.finalize.store', $this->onlyDraft()->id));
        }

        $this->assertSame(
            ['SY-070-000001-2024', 'SY-070-000002-2019'],
            Asset::query()->orderBy('asset_number')->pluck('asset_number')->all(),
        );
    }

    // -- Tambah Jenis Barang dari wizard ---------------------------------------

    public function test_a_new_item_type_can_be_added_from_the_wizard_and_is_flashed_back(): void
    {
        $response = $this->asInventaris()
            ->from(route('assets.create'))
            ->post(route('assets.wizard-items.store', $this->sub->id), ['name' => 'Meja Rapat Kayu Jati']);

        $response->assertRedirect(route('assets.create'));
        app(TenantContext::class)->set($this->tenant, remember: false);
        $created = MasterItem::query()->where('name', 'Meja Rapat Kayu Jati')->sole();
        $this->assertSame($this->sub->id, $created->master_category_id);
        $response->assertInertiaFlash('created_item.id', $created->id);
    }

    public function test_adding_an_item_type_from_the_wizard_needs_the_item_type_capability(): void
    {
        $sarpras = $this->userWithRole($this->tenant, $this->roleWith('sarpras', ['asset.manage', 'asset.bulk-draft']));

        $this->actingAs($sarpras)->withSession([TenantContext::SESSION_KEY => $this->tenant->id])
            ->post(route('assets.wizard-items.store', $this->sub->id), ['name' => 'Meja Rapat'])
            ->assertForbidden();
    }

    // -- Tambah Mitra dari draft aset (BR-152) ----------------------------------

    private function adminIn(Tenant $tenant): User
    {
        return $this->userWithRole($tenant, $this->roleWith('admin', ['asset.manage', 'asset.bulk-draft', 'master.partner.manage']));
    }

    /**
     * @return array<string, string>
     */
    private function partnerInput(array $overrides = []): array
    {
        return [
            'name' => 'Toko Sinar Jaya',
            'role' => 'supplier',
            'bank_account' => 'BCA 1234567890',
            'contact_pic' => 'Bapak Andi',
            'address' => 'Jl. Merdeka 1',
            ...$overrides,
        ];
    }

    public function test_an_admin_of_sy_can_add_a_supplier_from_the_wizard_and_it_is_flashed_back(): void
    {
        $admin = $this->adminIn($this->tenant);

        $response = $this->actingAs($admin)->withSession([TenantContext::SESSION_KEY => $this->tenant->id])
            ->from(route('assets.create'))
            ->post(route('assets.wizard-partners.store'), $this->partnerInput(['role' => 'vendor', 'work_category' => 'Listrik']));

        $response->assertRedirect(route('assets.create'));
        $partner = Partner::query()->where('name', 'Toko Sinar Jaya')->sole();
        // Dari draft aset selalu Supplier, apa pun yang dikirim.
        $this->assertSame(Partner::ROLE_SUPPLIER, $partner->role);
        $this->assertTrue($partner->is_active);
        $response->assertInertiaFlash('created_partner.id', $partner->id);
    }

    public function test_the_partner_button_is_offered_only_to_those_allowed_to_manage_partners(): void
    {
        $this->asInventaris()->get(route('assets.create'))
            ->assertInertia(fn (Assert $page) => $page->where('canAddPartner', false));

        $this->actingAs($this->adminIn($this->tenant))->withSession([TenantContext::SESSION_KEY => $this->tenant->id])
            ->get(route('assets.create'))
            ->assertInertia(fn (Assert $page) => $page->where('canAddPartner', true));
    }

    public function test_adding_a_partner_from_the_wizard_keeps_br_152(): void
    {
        // Petugas tanpa kapabilitas Mitra, dan Admin di tenant selain SY, ditolak.
        $this->asInventaris()->post(route('assets.wizard-partners.store'), $this->partnerInput())->assertForbidden();

        $this->actingAs($this->adminIn($this->other))->withSession([TenantContext::SESSION_KEY => $this->other->id])
            ->post(route('assets.wizard-partners.store'), $this->partnerInput())->assertForbidden();

        $this->assertSame(0, Partner::query()->where('name', 'Toko Sinar Jaya')->count());
    }

    public function test_the_wizard_partner_form_requires_the_same_fields_as_the_master(): void
    {
        $admin = $this->adminIn($this->tenant);

        $this->actingAs($admin)->withSession([TenantContext::SESSION_KEY => $this->tenant->id])
            ->post(route('assets.wizard-partners.store'), $this->partnerInput(['bank_account' => '', 'contact_pic' => '', 'address' => '']))
            ->assertSessionHasErrors(['bank_account', 'contact_pic', 'address']);
    }
}
