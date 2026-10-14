<?php

namespace Tests\Feature\Assets;

use App\Enums\AcquisitionSource;
use App\Enums\CustomFieldType;
use App\Enums\TaxGroup;
use App\Exceptions\AssetDraftException;
use App\Models\Asset;
use App\Models\AssetDraft;
use App\Models\AssetNumberCounter;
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
use App\Support\Assets\AssetFinalizer;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsTenantRoles;
use Tests\Concerns\CapturesLogRecords;
use Tests\TestCase;

/**
 * Checkpoint 4.2a -- SCR-C04 wizard Catat Aset, SCR-C02 Daftar Draft, SCR-C09
 * Finalisasi (FR-05, BR-12, BR-14, BR-109, BR-119, BR-122, BR-171, DD-25,
 * DD-49). Lewat HTTP sungguhan: draft disimpan setengah jalan, lalu
 * difinalkan menjadi aset bernomor.
 */
class AssetWizardTest extends TestCase
{
    use BuildsTenantRoles, CapturesLogRecords, RefreshDatabase;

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
            'acquisition_source' => AcquisitionSource::Pembelian->value,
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

    public function test_finalizing_a_draft_that_is_already_gone_is_refused_without_creating_an_asset_or_burning_a_number(): void
    {
        $this->asInventaris()->post(route('assets.drafts.store'), $this->completeInput());
        $draft = $this->onlyDraft();
        // Instans basi di tangan pemanggil, baris sudah dihapus permintaan lain.
        DB::table('asset_drafts')->where('id', $draft->id)->delete();

        try {
            app(AssetFinalizer::class)->finalizeMany($draft, $this->inventaris->id);
            $this->fail('Finalisasi draft yang sudah tiada harus ditolak.');
        } catch (AssetDraftException $e) {
            $this->assertSame(AssetDraftException::REASON_ALREADY_FINALIZED, $e->reason);
        }

        $this->assertSame(0, Asset::query()->count());
        // Baris penghitung boleh sudah disiapkan, tapi nilainya tetap 0.
        $this->assertSame(0, (int) AssetNumberCounter::query()->sum('last_number'));
    }

    public function test_a_second_finalize_request_for_the_same_draft_redirects_to_the_draft_list_with_an_info_toast(): void
    {
        $this->asInventaris()->post(route('assets.drafts.store'), $this->completeInput());
        $draftId = $this->onlyDraft()->id;

        // Model sudah terikat ke rute, tapi barisnya dihapus permintaan lain
        // sebelum finalisasi sempat mengunci.
        AssetDraft::retrieved(function (AssetDraft $retrieved): void {
            DB::table('asset_drafts')->where('id', $retrieved->id)->delete();
        });

        $this->asInventaris()
            ->post(route('assets.drafts.finalize.store', $draftId))
            ->assertRedirect(route('assets.drafts.index'))
            ->assertSessionHas('inertia.flash_data.toast.type', 'info')
            ->assertSessionHas('inertia.flash_data.toast.message', __('ui.asset_finalize.flash.already_finalized'));

        $this->assertSame(0, Asset::query()->count());
    }

    public function test_an_already_finalized_draft_is_logged_as_info_and_never_as_an_error(): void
    {
        $this->asInventaris()->post(route('assets.drafts.store'), $this->completeInput());
        $draftId = $this->onlyDraft()->id;

        AssetDraft::retrieved(function (AssetDraft $retrieved): void {
            DB::table('asset_drafts')->where('id', $retrieved->id)->delete();
        });

        $logs = $this->captureLogRecords();

        $this->asInventaris()
            ->post(route('assets.drafts.finalize.store', $draftId))
            ->assertRedirect(route('assets.drafts.index'));

        $this->assertFalse($logs->hasErrorRecords());
        $this->assertFalse($logs->hasCriticalRecords());
        $this->assertFalse($logs->hasEmergencyRecords());
        $this->assertCount(1, $logs->getRecords());
        $this->assertTrue($logs->hasInfoThatContains($draftId));
        $this->assertSame(AssetDraftException::REASON_ALREADY_FINALIZED, $logs->getRecords()[0]->context['reason']);
    }

    public function test_a_second_finalize_request_asking_for_json_gets_409(): void
    {
        $this->asInventaris()->post(route('assets.drafts.store'), $this->completeInput());
        $draftId = $this->onlyDraft()->id;

        AssetDraft::retrieved(function (AssetDraft $retrieved): void {
            DB::table('asset_drafts')->where('id', $retrieved->id)->delete();
        });

        $this->asInventaris()
            ->postJson(route('assets.drafts.finalize.store', $draftId))
            ->assertStatus(409)
            ->assertJsonPath('reason', AssetDraftException::REASON_ALREADY_FINALIZED);

        $this->assertSame(0, Asset::query()->count());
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
            'acquisition_source' => AcquisitionSource::Donasi->value, 'invoice_number' => '', 'purchase_date' => '', 'mitra_id' => '',
        ]));
        $this->asInventaris()->post(route('assets.drafts.finalize.store', $this->onlyDraft()->id))->assertSessionHasNoErrors();

        $asset = Asset::query()->sole();
        $this->assertSame(AcquisitionSource::Donasi->value, $asset->acquisition_source->value);
        $this->assertNull($asset->donor_id);
        $this->assertNull($asset->mitra_id);
        $this->assertNull($asset->invoice_number);
    }

    public function test_a_donation_can_name_a_donor(): void
    {
        $donor = Donor::factory()->create();

        $this->asInventaris()->post(route('assets.drafts.store'), $this->completeInput([
            'acquisition_source' => AcquisitionSource::Donasi->value, 'donor_id' => $donor->id,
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

    // -- Input Massal (SCR-C05, checkpoint 4.3a) --------------------------------

    /**
     * @return array<string, mixed>
     */
    private function bulkInput(array $overrides = []): array
    {
        $second = Location::factory()->room(Location::factory()->create(['tenant_id' => $this->tenant->id]))->create();

        return $this->completeInput([
            'quantity' => '3',
            'purchase_price' => '500000',
            'other_costs' => '100000',
            'bulk_units' => [
                ['serial_number' => 'SN-A', 'location_id' => ''],
                ['serial_number' => '', 'location_id' => $second->id],
                ['serial_number' => 'SN-C', 'location_id' => ''],
            ],
            ...$overrides,
        ]);
    }

    public function test_the_bulk_page_turns_on_bulk_mode_and_the_single_page_does_not(): void
    {
        $this->asInventaris()->get(route('assets.bulk.create'))->assertInertia(fn (Assert $page) => $page
            ->component('assets/create')->where('bulk', true)->where('maxUnits', 100));
        $this->asInventaris()->get(route('assets.create'))->assertInertia(fn (Assert $page) => $page
            ->where('bulk', false));
    }

    public function test_a_bulk_draft_keeps_the_quantity_and_reopens_in_bulk_mode(): void
    {
        $this->asInventaris()->post(route('assets.drafts.store'), $this->bulkInput())->assertRedirect(route('assets.drafts.index'));

        $draft = $this->onlyDraft();
        $this->assertSame(3, $draft->payload['quantity']);
        $this->assertCount(3, $draft->payload['bulk_units']);
        $this->assertSame('SN-A', $draft->payload['bulk_units'][0]['serial_number']);
        $this->assertNull($draft->payload['bulk_units'][1]['serial_number']);

        $this->asInventaris()->get(route('assets.drafts.edit', $draft->id))->assertInertia(fn (Assert $page) => $page
            ->where('bulk', true)->where('draft.payload.quantity', 3));
        $this->asInventaris()->get(route('assets.drafts.index'))->assertInertia(fn (Assert $page) => $page
            ->where('drafts.0.quantity', 3));
    }

    public function test_more_than_one_hundred_units_are_refused(): void
    {
        $this->asInventaris()->post(route('assets.drafts.store'), $this->bulkInput(['quantity' => '101']))
            ->assertSessionHasErrors('quantity');
        $this->asInventaris()->post(route('assets.drafts.store'), $this->bulkInput(['quantity' => '0']))
            ->assertSessionHasErrors('quantity');
    }

    public function test_finalizing_a_bulk_draft_issues_consecutive_numbers_and_splits_costs_exactly(): void
    {
        $this->asInventaris()->post(route('assets.drafts.store'), $this->bulkInput());
        $draft = $this->onlyDraft();

        $this->asInventaris()->get(route('assets.drafts.finalize.show', $draft->id))->assertInertia(fn (Assert $page) => $page
            ->where('problems', [])->where('draft.quantity', 3)->has('draft.units', 3)
            ->where('draft.units.0.other_costs', '33333.34')
            ->where('draft.units.1.other_costs', '33333.33'));

        $response = $this->asInventaris()->post(route('assets.drafts.finalize.store', $draft->id));

        app(TenantContext::class)->set($this->tenant, remember: false);
        $assets = Asset::query()->orderBy('asset_number')->get();

        $this->assertSame(
            ['SY-070-000001-2024', 'SY-070-000002-2024', 'SY-070-000003-2024'],
            $assets->pluck('asset_number')->all(),
        );
        $this->assertSame(['SN-A', null, 'SN-C'], $assets->pluck('serial_number')->all());
        $this->assertSame(['33333.34', '33333.33', '33333.33'], $assets->pluck('other_costs')->all());
        $this->assertSame(['533333.34', '533333.33', '533333.33'], $assets->pluck('acquisition_value')->all());
        // Total sama persis dengan harga + biaya lain: 3 x 500.000 + 100.000.
        $this->assertSame(160000000, (int) round($assets->sum(fn (Asset $a): float => (float) $a->acquisition_value) * 100));
        // Ruangan kosong mengikuti ruangan utama; unit kedua punya ruangannya sendiri.
        $this->assertSame($this->room->id, $assets[0]->location_id);
        $this->assertNotSame($this->room->id, $assets[1]->location_id);
        $this->assertSame($this->room->id, $assets[2]->location_id);
        $this->assertSame(0, AssetDraft::query()->count());

        $response->assertRedirect(route('assets.stickers.index').'?'.http_build_query(['ids' => $assets->pluck('id')->all()]));
    }

    public function test_the_photo_of_a_bulk_draft_is_copied_to_every_unit(): void
    {
        $this->asInventaris()->post(route('assets.drafts.store'), $this->bulkInput([
            'photos' => [UploadedFile::fake()->image('kursi.jpg')],
        ]));
        $draft = $this->onlyDraft();
        $source = $draft->payload['photos'][0]['path'];
        Storage::disk('public')->assertExists($source);

        $this->asInventaris()->post(route('assets.drafts.finalize.store', $draft->id));

        app(TenantContext::class)->set($this->tenant, remember: false);

        foreach (Asset::query()->get() as $asset) {
            $photo = $asset->photos()->sole();
            $this->assertSame('assets/'.$asset->id.'/'.basename($source), $photo->path);
            Storage::disk('public')->assertExists($photo->path);
        }

        Storage::disk('public')->assertMissing($source);
    }

    public function test_a_room_of_another_tenant_in_the_unit_table_blocks_finalization(): void
    {
        $foreign = Location::factory()->room(Location::factory()->create(['tenant_id' => $this->other->id]))->create();

        $this->asInventaris()->post(route('assets.drafts.store'), $this->bulkInput([
            'bulk_units' => [
                ['serial_number' => 'X', 'location_id' => $foreign->id],
                ['serial_number' => '', 'location_id' => ''],
                ['serial_number' => '', 'location_id' => ''],
            ],
        ]));
        $draft = $this->onlyDraft();

        $this->asInventaris()->get(route('assets.drafts.finalize.show', $draft->id))->assertInertia(fn (Assert $page) => $page
            ->where('problems', fn ($problems) => count($problems) > 0));
        $this->asInventaris()->post(route('assets.drafts.finalize.store', $draft->id))->assertSessionHasErrors();

        app(TenantContext::class)->set($this->tenant, remember: false);
        $this->assertSame(0, Asset::query()->count());
    }

    public function test_a_unit_can_override_a_shared_custom_field_and_the_rest_follow_it(): void
    {
        $ip = CategoryCustomField::factory()->create([
            'master_category_id' => $this->sub->id, 'name' => 'Alamat IP', 'data_type' => CustomFieldType::Text, 'is_required' => true,
        ]);
        $aim = CategoryCustomField::factory()->create([
            'master_category_id' => $this->sub->id, 'name' => 'Arah Sorot', 'data_type' => CustomFieldType::Text, 'is_required' => false,
        ]);

        // Arah sorot umum; alamat IP berbeda per unit (tidak ada nilai umum).
        $this->asInventaris()->post(route('assets.drafts.store'), $this->bulkInput([
            'quantity' => '3',
            'custom_fields' => [$aim->id => 'Pintu masuk'],
            'bulk_units' => [
                ['serial_number' => '', 'location_id' => '', 'custom_fields' => [$ip->id => '192.168.1.1']],
                ['serial_number' => '', 'location_id' => '', 'custom_fields' => [$ip->id => '192.168.1.2', $aim->id => 'Parkiran']],
                ['serial_number' => '', 'location_id' => '', 'custom_fields' => [$ip->id => '192.168.1.3']],
            ],
        ]));
        $draft = $this->onlyDraft();

        $this->asInventaris()->get(route('assets.drafts.finalize.show', $draft->id))->assertInertia(fn (Assert $page) => $page
            ->where('problems', [])
            ->where('draft.units.1.custom_fields', [
                ['name' => 'Alamat IP', 'value' => '192.168.1.2'],
                ['name' => 'Arah Sorot', 'value' => 'Parkiran'],
            ]));

        $this->asInventaris()->post(route('assets.drafts.finalize.store', $draft->id))->assertSessionHasNoErrors();

        app(TenantContext::class)->set($this->tenant, remember: false);
        $values = Asset::query()->orderBy('asset_number')->get()->map(fn (Asset $asset): array => $asset->customFieldValues()
            ->get()->pluck('value', 'category_custom_field_id')->all())->all();

        $this->assertSame([
            [$ip->id => '192.168.1.1', $aim->id => 'Pintu masuk'],
            [$ip->id => '192.168.1.2', $aim->id => 'Parkiran'],
            [$ip->id => '192.168.1.3', $aim->id => 'Pintu masuk'],
        ], array_map(fn (array $row): array => [$ip->id => $row[$ip->id], $aim->id => $row[$aim->id]], $values));
    }

    public function test_a_required_custom_field_must_be_known_for_every_unit_and_types_are_checked_per_unit(): void
    {
        $capacity = CategoryCustomField::factory()->create([
            'master_category_id' => $this->sub->id, 'name' => 'Kapasitas', 'data_type' => CustomFieldType::Number, 'is_required' => true,
        ]);

        // Unit 2 tidak punya nilai dan tidak ada nilai umum -> ditolak; unit 1 bukan angka -> ditolak.
        $this->asInventaris()->post(route('assets.drafts.store'), $this->bulkInput([
            'quantity' => '3',
            'bulk_units' => [
                ['serial_number' => '', 'location_id' => '', 'custom_fields' => [$capacity->id => 'banyak']],
                ['serial_number' => '', 'location_id' => '', 'custom_fields' => []],
                ['serial_number' => '', 'location_id' => '', 'custom_fields' => [$capacity->id => '5']],
            ],
        ]));
        $draft = $this->onlyDraft();

        $this->asInventaris()->post(route('assets.drafts.finalize.store', $draft->id))->assertSessionHasErrors([
            'bulk_units.0.custom_fields.'.$capacity->id,
            'bulk_units.1.custom_fields.'.$capacity->id,
        ]);

        app(TenantContext::class)->set($this->tenant, remember: false);
        $this->assertSame(0, Asset::query()->count());
    }

    // -- 5.7: ruangan awal dari "Tambah Aset di Ruangan Ini" (SCR-D02) -----------

    public function test_a_valid_room_in_location_id_becomes_the_preset_room(): void
    {
        $this->asInventaris()->get(route('assets.create', ['location_id' => strtoupper($this->room->id)]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('assets/create')
                ->where('preset_location_id', $this->room->id));
    }

    public function test_the_preset_room_is_null_without_a_query_value(): void
    {
        $this->asInventaris()->get(route('assets.create'))
            ->assertInertia(fn (Assert $page) => $page->where('preset_location_id', null));
    }

    public function test_an_unusable_location_id_gives_a_null_preset_room(): void
    {
        $inactive = Location::factory()->room(Location::factory()->create(['tenant_id' => $this->tenant->id, 'code' => '95']))
            ->create(['code' => '10', 'is_active' => false]);
        $foreign = Location::factory()->room(Location::factory()->create(['tenant_id' => $this->other->id, 'code' => '96']))
            ->create(['code' => '10']);

        foreach ([$inactive->id, $foreign->id, 'abc', (string) Str::uuid7()] as $value) {
            $this->asInventaris()->get(route('assets.create', ['location_id' => $value]))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page->where('preset_location_id', null));
        }
    }
}
