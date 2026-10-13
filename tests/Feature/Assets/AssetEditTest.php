<?php

namespace Tests\Feature\Assets;

use App\Enums\AcquisitionSource;
use App\Enums\CustomFieldType;
use App\Models\Asset;
use App\Models\AssetCustomFieldValue;
use App\Models\AssetPhoto;
use App\Models\CategoryCustomField;
use App\Models\Division;
use App\Models\Donor;
use App\Models\Location;
use App\Models\MasterCategory;
use App\Models\MasterItem;
use App\Models\MasterStatus;
use App\Models\Partner;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\TransferReason;
use App\Models\User;
use App\Support\Assets\AssetEditor;
use App\Support\Assets\AssetMover;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\MasterStatusSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TenantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsTenantRoles;
use Tests\TestCase;

/**
 * Checkpoint 4.4b -- SCR-C11 Edit Aset (FR-05, BR-12, BR-14, BR-19): wewenang
 * per role dengan seed sungguhan, isolasi tenant, bagian yang dikunci / baca
 * saja / dibatasi status, prinsip "sama dengan tersimpan = lolos; baru = aturan
 * penuh", Custom Field, foto, dan edit bersamaan.
 */
class AssetEditTest extends TestCase
{
    use BuildsTenantRoles, RefreshDatabase;

    private Tenant $tenant;

    private Tenant $other;

    private MasterCategory $parent;

    private MasterCategory $sub;

    private MasterItem $item;

    private Location $room;

    private Division $division;

    private Partner $supplier;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-09-30 10:00:00');
        Storage::fake('public');

        $this->seed([TenantSeeder::class, RoleSeeder::class, PermissionSeeder::class, RolePermissionSeeder::class, MasterStatusSeeder::class]);
        $this->tenant = Tenant::query()->where('code', 'SY')->firstOrFail();
        $this->other = Tenant::query()->where('code', 'JP')->firstOrFail();

        $this->parent = MasterCategory::factory()->create(['code' => '070', 'requires_photo' => false]);
        $this->sub = MasterCategory::factory()->sub($this->parent)->create(['name' => 'Kursi']);
        $this->item = MasterItem::factory()->create(['tenant_id' => $this->tenant->id, 'master_category_id' => $this->sub->id, 'name' => 'Kursi Lipat']);
        $this->room = Location::factory()->room(Location::factory()->create(['tenant_id' => $this->tenant->id]))->create();
        $this->division = Division::factory()->create(['tenant_id' => $this->tenant->id]);
        $this->supplier = Partner::factory()->create(['role' => Partner::ROLE_SUPPLIER]);
    }

    private function actingAsRole(string $roleCode, ?Tenant $tenant = null): static
    {
        $tenant ??= $this->tenant;
        $user = $this->userWithRole($tenant, Role::query()->where('code', $roleCode)->firstOrFail());

        return $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $tenant->id]);
    }

    private function statusOf(string $code): MasterStatus
    {
        return MasterStatus::query()->where('code', $code)->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeAsset(array $overrides = [], string $statusCode = 'BAIK'): Asset
    {
        return Asset::factory()->create([
            'tenant_id' => $this->tenant->id,
            'master_category_id' => $this->parent->id,
            'master_item_id' => $this->item->id,
            'location_id' => $this->room->id,
            'division_id' => $this->division->id,
            'master_status_id' => $this->statusOf($statusCode)->id,
            'acquisition_source' => AcquisitionSource::Pembelian->value,
            'invoice_number' => 'NOTA-1',
            'purchase_date' => '2024-03-15',
            'mitra_id' => $this->supplier->id,
            'brand' => 'Lama',
            ...$overrides,
        ]);
    }

    private function reload(Asset $asset): Asset
    {
        return Asset::withoutGlobalScopes()->findOrFail($asset->id);
    }

    /**
     * Isian form yang sama dengan nilai tersimpan, ditimpa `$overrides`.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(Asset $asset, array $overrides = []): array
    {
        $asset = $this->reload($asset);

        return [
            'updated_at' => $asset->updated_at->toIso8601String(),
            'master_item_id' => $asset->master_item_id,
            'name_note' => $asset->name_note,
            'brand' => $asset->brand,
            'model_type' => $asset->model_type,
            'serial_number' => $asset->serial_number,
            'acquired_day' => $asset->acquired_day,
            'acquired_month' => $asset->acquired_month,
            'acquired_year' => $asset->acquired_year,
            'division_id' => $asset->division_id,
            'unit_type' => $asset->unit_type,
            'acquisition_source' => $asset->acquisition_source->value,
            'invoice_number' => $asset->invoice_number,
            'purchase_date' => $asset->purchase_date?->toDateString(),
            'mitra_id' => $asset->mitra_id,
            'donor_id' => $asset->donor_id,
            ...$overrides,
        ];
    }

    /**
     * Kirim sebagai permintaan JSON supaya kegagalan validasi terbaca 422.
     *
     * @param  array<string, mixed>  $payload
     */
    private function submit(Asset $asset, array $payload, string $role = 'admin'): TestResponse
    {
        return $this->actingAsRole($role)->post(route('assets.update', $asset->id), $payload, ['Accept' => 'application/json']);
    }

    private function addPhoto(Asset $asset, bool $primary = false, string $name = 'a.jpg'): AssetPhoto
    {
        $path = 'assets/'.$asset->id.'/'.$name;
        Storage::disk('public')->put($path, 'x');

        $photo = new AssetPhoto(['asset_id' => $asset->id, 'path' => $path, 'is_primary' => $primary]);
        $photo->tenant_id = $asset->tenant_id;
        $photo->save();

        return $photo;
    }

    private function customField(string $name, CustomFieldType $type, bool $required = false, ?MasterCategory $on = null, bool $active = true): CategoryCustomField
    {
        return CategoryCustomField::factory()->create([
            'master_category_id' => ($on ?? $this->parent)->id,
            'name' => $name,
            'data_type' => $type,
            'is_required' => $required,
            'is_active' => $active,
        ]);
    }

    // -- Wewenang dan isolasi tenant -------------------------------------------

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function roles(): array
    {
        return [
            'admin' => ['admin', true],
            'inventaris' => ['inventaris', true],
            'sarpras' => ['sarpras', true],
            'bendahara' => ['bendahara', false],
            'sekretariat' => ['sekretariat', false],
            'romo' => ['romo', false],
            'auditor' => ['auditor', false],
        ];
    }

    #[DataProvider('roles')]
    public function test_only_admin_inventaris_and_sarpras_can_open_and_save_the_edit_form(string $role, bool $allowed): void
    {
        $asset = $this->makeAsset();

        $get = $this->actingAsRole($role)->get(route('assets.edit', $asset->id));
        $post = $this->submit($asset, $this->payload($asset, ['brand' => 'Baru']), $role);

        if ($allowed) {
            $get->assertOk();
            $post->assertRedirect(route('assets.show', $asset->id));
            $this->assertSame('Baru', $this->reload($asset)->brand);
        } else {
            $get->assertForbidden();
            $post->assertForbidden();
            $this->assertSame('Lama', $this->reload($asset)->brand);
        }
    }

    #[DataProvider('roles')]
    public function test_the_detail_page_sends_the_edit_flag_per_role(string $role, bool $allowed): void
    {
        $asset = $this->makeAsset();

        $this->actingAsRole($role)->get(route('assets.show', $asset->id))
            ->assertInertia(fn (Assert $page) => $page->where('can.edit', $allowed));
    }

    public function test_an_asset_of_another_tenant_is_not_found_for_both_verbs(): void
    {
        $foreign = Asset::factory()->create(['tenant_id' => $this->other->id, 'master_status_id' => $this->statusOf('BAIK')->id]);

        $this->actingAsRole('admin')->get(route('assets.edit', $foreign->id))->assertNotFound();
        $this->actingAsRole('admin')->post(route('assets.update', $foreign->id), ['brand' => 'X'])->assertNotFound();
        $this->assertNotSame('X', $this->reload($foreign)->brand);
    }

    public function test_the_static_asset_routes_are_not_swallowed_and_there_is_no_delete_route(): void
    {
        foreach (['assets/create' => 'assets.create', 'assets/bulk' => 'assets.bulk.create', 'assets/stickers' => 'assets.stickers.index', 'assets/import' => 'assets.import.index'] as $uri => $name) {
            $this->assertSame($name, Route::getRoutes()->match(Request::create('/'.$uri))->getName());
        }

        $this->assertFalse(Route::has('assets.destroy'));
        $deleteRoutes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route): bool => in_array('DELETE', $route->methods(), true) && str_starts_with($route->uri(), 'assets/{asset}'));
        $this->assertCount(0, $deleteRoutes);
    }

    public function test_the_edit_page_sends_props_options_and_the_restriction(): void
    {
        $inactiveItem = MasterItem::factory()->create(['tenant_id' => $this->tenant->id, 'master_category_id' => $this->sub->id, 'name' => 'Kursi Tua', 'is_active' => false]);
        $otherSub = MasterCategory::factory()->sub($this->parent)->create(['name' => 'Meja']);
        MasterItem::factory()->create(['tenant_id' => $this->tenant->id, 'master_category_id' => $otherSub->id, 'name' => 'Meja Lipat']);
        $asset = $this->makeAsset(['master_item_id' => $inactiveItem->id]);

        $this->actingAsRole('admin')->get(route('assets.edit', $asset->id))->assertInertia(fn (Assert $page) => $page
            ->component('assets/edit')
            ->where('asset.master_item_id', $inactiveItem->id)
            ->where('locked.asset_number', $asset->asset_number)
            ->has('status_badge', fn (Assert $badge) => $badge->hasAll(['name', 'dihitung_aset_aktif', 'wajib_diaudit', 'mengunci_transaksi']))
            ->where('readonly.purchase_price', '1000000.00')
            ->where('restricted', false)
            ->where('restricted_reason', null)
            ->where('updated_at', $this->reload($asset)->updated_at->toIso8601String())
            // Hanya Jenis Barang Sub-kategori yang sama; rujukan nonaktif sekarang tetap tampil.
            ->where('options.items', fn ($items): bool => collect($items)->pluck('label')->sort()->values()->all() === ['Kursi Lipat', 'Kursi Tua']
                && collect($items)->firstWhere('id', $inactiveItem->id)['inactive'] === true)
        );

        $locked = $this->makeAsset([], 'DIHAPUS');
        $this->actingAsRole('admin')->get(route('assets.edit', $locked->id))->assertInertia(fn (Assert $page) => $page
            ->where('restricted', true)
            ->where('restricted_fields', fn ($fields): bool => in_array('division_id', $fields->toArray(), true) && ! in_array('brand', $fields->toArray(), true))
            ->where('restricted_reason', fn ($reason): bool => str_contains($reason, 'Dihapus'))
        );
    }

    public function test_the_status_badge_carries_the_behaviour_flags_of_the_status_like_the_detail_page(): void
    {
        $expected = [
            'BAIK' => ['name' => 'Baik', 'dihitung_aset_aktif' => true, 'wajib_diaudit' => true, 'mengunci_transaksi' => false],
            'HILANG' => ['name' => 'Hilang', 'dihitung_aset_aktif' => true, 'wajib_diaudit' => true, 'mengunci_transaksi' => true],
            'DIHAPUS' => ['name' => 'Dihapus', 'dihitung_aset_aktif' => false, 'wajib_diaudit' => false, 'mengunci_transaksi' => true],
        ];

        foreach ($expected as $code => $badge) {
            $asset = $this->makeAsset([], $code);

            $this->actingAsRole('admin')->get(route('assets.edit', $asset->id))
                ->assertInertia(fn (Assert $page) => $page->where('status_badge', $badge));
            // Detail Aset memakai bentuk yang sama, jadi satu badge di kedua layar.
            $this->actingAsRole('admin')->get(route('assets.show', $asset->id))
                ->assertInertia(fn (Assert $page) => $page->where('asset.status', $badge));
        }
    }

    // -- Bagian terkunci dan baca saja -----------------------------------------

    public function test_locked_and_read_only_fields_sent_by_a_client_are_ignored_without_error(): void
    {
        $asset = $this->makeAsset();
        $before = $this->reload($asset)->only([
            'asset_number', 'master_category_id', 'location_id', 'master_status_id', 'book_value_accounting', 'book_value_tax',
            'purchase_price', 'other_costs', 'acquisition_value', 'useful_life_years', 'tax_group',
        ]);

        $this->submit($asset, $this->payload($asset, [
            'brand' => 'Diubah',
            'asset_number' => 'SY-999-000001-2020',
            'master_category_id' => MasterCategory::factory()->create()->id,
            'location_id' => Location::factory()->room(Location::factory()->create(['tenant_id' => $this->tenant->id]))->create()->id,
            'master_status_id' => $this->statusOf('HILANG')->id,
            'book_value_accounting' => '1.00',
            'book_value_tax' => '2.00',
            'purchase_price' => '999999.00',
            'other_costs' => '5.00',
            'acquisition_value' => '7.00',
            'useful_life_years' => 99,
            'tax_group' => 'IV',
        ]))->assertRedirect(route('assets.show', $asset->id));

        $after = $this->reload($asset);
        $this->assertSame('Diubah', $after->brand);
        $this->assertEquals($before, $after->only(array_keys($before)));
    }

    // -- Aturan nilai baru vs lama ---------------------------------------------

    public function test_an_item_from_another_subcategory_is_rejected_and_one_in_the_same_subcategory_is_accepted(): void
    {
        $asset = $this->makeAsset();
        $sibling = MasterItem::factory()->create(['tenant_id' => $this->tenant->id, 'master_category_id' => $this->sub->id, 'name' => 'Kursi Plastik']);
        $otherSub = MasterCategory::factory()->sub($this->parent)->create(['name' => 'Meja']);
        $foreignSubItem = MasterItem::factory()->create(['tenant_id' => $this->tenant->id, 'master_category_id' => $otherSub->id, 'name' => 'Meja Lipat']);

        $this->submit($asset, $this->payload($asset, ['master_item_id' => $foreignSubItem->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('master_item_id');
        $this->assertSame($this->item->id, $this->reload($asset)->master_item_id);

        $this->submit($asset, $this->payload($asset, ['master_item_id' => $sibling->id]))->assertRedirect();
        $this->assertSame($sibling->id, $this->reload($asset)->master_item_id);
    }

    public function test_records_of_another_tenant_are_rejected(): void
    {
        $asset = $this->makeAsset();
        $foreignDivision = Division::factory()->create(['tenant_id' => $this->other->id]);
        $foreignItem = MasterItem::factory()->create(['tenant_id' => $this->other->id, 'master_category_id' => $this->sub->id]);

        $this->submit($asset, $this->payload($asset, ['division_id' => $foreignDivision->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('division_id');
        $this->submit($asset, $this->payload($asset, ['master_item_id' => $foreignItem->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('master_item_id');
        $this->assertSame($this->division->id, $this->reload($asset)->division_id);
    }

    public function test_an_inactive_reference_is_accepted_when_unchanged_but_a_new_inactive_choice_is_rejected(): void
    {
        $this->division->update(['is_active' => false]);
        $this->item->update(['is_active' => false]);
        $this->supplier->update(['is_active' => false]);
        $asset = $this->makeAsset();
        $activeDivision = Division::factory()->create(['tenant_id' => $this->tenant->id]);
        $inactiveDivision = Division::factory()->create(['tenant_id' => $this->tenant->id, 'is_active' => false]);

        // Tidak diubah: lolos walau Divisi, Jenis Barang, dan Mitra sekarang nonaktif.
        $this->submit($asset, $this->payload($asset, ['brand' => 'Baru']))->assertRedirect();
        $this->assertSame('Baru', $this->reload($asset)->brand);
        $this->assertSame($this->supplier->id, $this->reload($asset)->mitra_id);

        $this->submit($asset, $this->payload($asset, ['division_id' => $inactiveDivision->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('division_id');

        $this->submit($asset, $this->payload($asset, ['division_id' => $activeDivision->id]))->assertRedirect();
        $this->assertSame($activeDivision->id, $this->reload($asset)->division_id);
    }

    // -- Tanggal perolehan -----------------------------------------------------

    public function test_a_year_only_date_stays_valid_and_can_be_completed(): void
    {
        $asset = $this->makeAsset(['acquired_day' => null, 'acquired_month' => null, 'acquired_year' => 2019]);

        // Tahun saja, tidak diubah.
        $this->submit($asset, $this->payload($asset, ['brand' => 'Baru']))->assertRedirect();
        // Tahun saja diganti tahun lain yang sah.
        $this->submit($asset, $this->payload($asset, ['acquired_year' => 2020]))->assertRedirect();
        $this->assertSame(2020, $this->reload($asset)->acquired_year);

        // Dilengkapi menjadi tanggal lengkap yang sah.
        $this->submit($asset, $this->payload($asset, ['acquired_day' => 12, 'acquired_month' => 3, 'acquired_year' => 2020]))->assertRedirect();
        $after = $this->reload($asset);
        $this->assertSame([12, 3, 2020], [$after->acquired_day, $after->acquired_month, $after->acquired_year]);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function invalidDates(): array
    {
        return [
            'sebelum 1950' => [['acquired_day' => null, 'acquired_month' => null, 'acquired_year' => 1949], 'acquired_year'],
            'tahun depan' => [['acquired_day' => null, 'acquired_month' => null, 'acquired_year' => 2027], 'acquired_year'],
            'melewati hari ini' => [['acquired_day' => 1, 'acquired_month' => 10, 'acquired_year' => 2026], 'acquired_year'],
            'tanggal tidak ada' => [['acquired_day' => 31, 'acquired_month' => 2, 'acquired_year' => 2024], 'acquired_year'],
            'bulan dan tahun tanpa tanggal' => [['acquired_day' => null, 'acquired_month' => 3, 'acquired_year' => 2024], 'acquired_year'],
            'tanggal dan tahun tanpa bulan' => [['acquired_day' => 3, 'acquired_month' => null, 'acquired_year' => 2024], 'acquired_year'],
            'tanpa tahun' => [['acquired_day' => null, 'acquired_month' => null, 'acquired_year' => null], 'acquired_year'],
        ];
    }

    /**
     * @param  array<string, mixed>  $date
     */
    #[DataProvider('invalidDates')]
    public function test_invalid_acquisition_dates_are_rejected(array $date, string $errorKey): void
    {
        $asset = $this->makeAsset(['acquired_day' => null, 'acquired_month' => null, 'acquired_year' => 2019]);

        $this->submit($asset, $this->payload($asset, $date))->assertUnprocessable()->assertJsonValidationErrors($errorKey);
        $this->assertSame(2019, $this->reload($asset)->acquired_year);
    }

    public function test_a_complete_date_cannot_be_blanked_into_a_partial_one(): void
    {
        $asset = $this->makeAsset();

        $this->submit($asset, $this->payload($asset, ['acquired_day' => null, 'acquired_month' => null]))
            ->assertUnprocessable()->assertJsonValidationErrors('acquired_year');
        $this->assertSame(15, $this->reload($asset)->acquired_day);
    }

    // -- Sumber perolehan ------------------------------------------------------

    public function test_switching_from_purchase_to_donation_clears_the_purchase_data(): void
    {
        $asset = $this->makeAsset();
        $donor = Donor::factory()->create();

        $this->submit($asset, $this->payload($asset, ['acquisition_source' => AcquisitionSource::Donasi->value, 'donor_id' => $donor->id]))->assertRedirect();

        $after = $this->reload($asset);
        $this->assertSame(AcquisitionSource::Donasi->value, $after->acquisition_source->value);
        $this->assertNull($after->invoice_number);
        $this->assertNull($after->purchase_date);
        $this->assertNull($after->mitra_id);
        $this->assertSame($donor->id, $after->donor_id);
    }

    public function test_purchase_rules_apply_only_when_that_group_changes(): void
    {
        // Aset impor: pembelian tanpa nomor nota, tanggal beli, dan Mitra.
        $asset = $this->makeAsset(['invoice_number' => null, 'purchase_date' => null, 'mitra_id' => null]);

        $this->submit($asset, $this->payload($asset, ['brand' => 'Baru']))->assertRedirect();
        $this->assertSame('Baru', $this->reload($asset)->brand);

        // Begitu kelompoknya diubah, aturan pembelian berlaku penuh.
        $this->submit($asset, $this->payload($asset, ['invoice_number' => 'NOTA-9']))
            ->assertUnprocessable()->assertJsonValidationErrors(['purchase_date', 'mitra_id']);

        $this->submit($asset, $this->payload($asset, ['invoice_number' => 'NOTA-9', 'purchase_date' => '2024-01-05', 'mitra_id' => $this->supplier->id]))->assertRedirect();
        $this->assertSame('NOTA-9', $this->reload($asset)->invoice_number);
    }

    public function test_a_new_purchase_date_in_the_future_or_an_inactive_supplier_is_rejected(): void
    {
        $asset = $this->makeAsset();
        $inactive = Partner::factory()->create(['role' => Partner::ROLE_SUPPLIER, 'is_active' => false]);

        $this->submit($asset, $this->payload($asset, ['purchase_date' => '2026-10-01']))
            ->assertUnprocessable()->assertJsonValidationErrors('purchase_date');
        $this->submit($asset, $this->payload($asset, ['mitra_id' => $inactive->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('mitra_id');
    }

    // -- Custom Field ----------------------------------------------------------

    public function test_a_required_custom_field_added_later_is_checked_only_when_changed(): void
    {
        $field = $this->customField('Berat', CustomFieldType::Number, required: true);
        $asset = $this->makeAsset();

        // Kosong dan tidak diubah: lolos.
        $this->submit($asset, $this->payload($asset, ['brand' => 'Baru', 'custom_fields' => [$field->id => '']]))->assertRedirect();
        $this->assertSame('Baru', $this->reload($asset)->brand);
        $this->assertSame(0, AssetCustomFieldValue::withoutGlobalScopes()->count());

        // Salah tipe: ditolak.
        $this->submit($asset, $this->payload($asset, ['custom_fields' => [$field->id => 'berat sekali']]))
            ->assertUnprocessable()->assertJsonValidationErrors('custom_fields.'.$field->id);

        // Nilai sah tersimpan dengan tenant asetnya.
        $this->submit($asset, $this->payload($asset, ['custom_fields' => [$field->id => '12.5']]))->assertRedirect();
        $row = AssetCustomFieldValue::withoutGlobalScopes()->sole();
        $this->assertSame('12.5', $row->value);
        $this->assertSame($this->tenant->id, $row->tenant_id);

        // Wajib yang berisi lalu dikosongkan: ditolak.
        $this->submit($asset, $this->payload($asset, ['custom_fields' => [$field->id => '']]))
            ->assertUnprocessable()->assertJsonValidationErrors('custom_fields.'.$field->id);
        $this->assertSame('12.5', AssetCustomFieldValue::withoutGlobalScopes()->sole()->value);
    }

    public function test_an_optional_custom_field_can_be_cleared_and_a_foreign_field_id_is_not_saved(): void
    {
        $field = $this->customField('Warna', CustomFieldType::Text);
        $otherParent = MasterCategory::factory()->create(['code' => '080']);
        $foreign = $this->customField('Voltase', CustomFieldType::Text, on: $otherParent);
        $asset = $this->makeAsset();
        $value = new AssetCustomFieldValue(['asset_id' => $asset->id, 'category_custom_field_id' => $field->id, 'value' => 'Merah']);
        $value->tenant_id = $this->tenant->id;
        $value->save();

        $this->submit($asset, $this->payload($asset, ['custom_fields' => [$field->id => '', $foreign->id => '220V']]))->assertRedirect();

        $this->assertSame(0, AssetCustomFieldValue::withoutGlobalScopes()->count());
    }

    public function test_the_value_of_a_deactivated_custom_field_is_kept(): void
    {
        $field = $this->customField('Warna', CustomFieldType::Text, active: false);
        $asset = $this->makeAsset();
        $value = new AssetCustomFieldValue(['asset_id' => $asset->id, 'category_custom_field_id' => $field->id, 'value' => 'Merah']);
        $value->tenant_id = $this->tenant->id;
        $value->save();

        $this->submit($asset, $this->payload($asset, ['brand' => 'Baru', 'custom_fields' => [$field->id => 'Biru']]))->assertRedirect();

        $this->assertSame('Merah', AssetCustomFieldValue::withoutGlobalScopes()->sole()->value);
    }

    // -- Foto ------------------------------------------------------------------

    public function test_an_asset_without_photo_in_a_photo_required_category_can_be_saved(): void
    {
        $this->parent->update(['requires_photo' => true]);
        $asset = $this->makeAsset();

        $this->submit($asset, $this->payload($asset, ['brand' => 'Baru']))->assertRedirect();

        $this->assertSame('Baru', $this->reload($asset)->brand);
    }

    public function test_adding_a_photo_stores_it_and_releases_the_imported_without_photo_mark(): void
    {
        $asset = $this->makeAsset(['imported_without_photo' => true]);

        $this->submit($asset, $this->payload($asset, ['photos' => [UploadedFile::fake()->image('baru.jpg')]]))->assertRedirect();

        $photo = AssetPhoto::withoutGlobalScopes()->sole();
        $this->assertTrue($photo->is_primary);
        $this->assertSame($this->tenant->id, $photo->tenant_id);
        Storage::disk('public')->assertExists($photo->path);
        $this->assertFalse($this->reload($asset)->imported_without_photo);
    }

    public function test_the_imported_mark_stays_when_no_photo_is_added(): void
    {
        $asset = $this->makeAsset(['imported_without_photo' => true]);

        $this->submit($asset, $this->payload($asset, ['brand' => 'Baru']))->assertRedirect();

        $this->assertTrue($this->reload($asset)->imported_without_photo);
    }

    public function test_removing_the_last_photo_of_a_photo_required_category_is_rejected(): void
    {
        $this->parent->update(['requires_photo' => true]);
        $asset = $this->makeAsset();
        $photo = $this->addPhoto($asset, primary: true);

        $this->submit($asset, $this->payload($asset, ['remove_photos' => [$photo->id]]))
            ->assertUnprocessable()->assertJsonValidationErrors('remove_photos');

        $this->assertSame(1, AssetPhoto::withoutGlobalScopes()->count());
        Storage::disk('public')->assertExists($photo->path);

        // Diganti foto baru dalam satu simpan: boleh.
        $this->submit($asset, $this->payload($asset, ['remove_photos' => [$photo->id], 'photos' => [UploadedFile::fake()->image('ganti.jpg')]]))->assertRedirect();
        Storage::disk('public')->assertMissing($photo->path);
        $this->assertSame(1, AssetPhoto::withoutGlobalScopes()->count());
    }

    public function test_photos_can_be_removed_and_the_primary_moved(): void
    {
        $asset = $this->makeAsset();
        $first = $this->addPhoto($asset, primary: true, name: 'a.jpg');
        $second = $this->addPhoto($asset, name: 'b.jpg');

        $this->submit($asset, $this->payload($asset, ['primary_photo' => $second->id]))->assertRedirect();
        $this->assertFalse($first->fresh()->is_primary);
        $this->assertTrue($second->fresh()->is_primary);

        // Foto utama dibuang: foto yang tersisa menjadi utama; berkasnya dihapus sesudah commit.
        $this->submit($asset, $this->payload($asset, ['remove_photos' => [$second->id]]))->assertRedirect();
        $this->assertTrue($first->fresh()->is_primary);
        Storage::disk('public')->assertMissing($second->path);
        Storage::disk('public')->assertExists($first->path);
    }

    public function test_a_photo_id_of_another_asset_cannot_be_removed(): void
    {
        $asset = $this->makeAsset();
        $foreign = $this->makeAsset();
        $foreignPhoto = $this->addPhoto($foreign, primary: true);

        $this->submit($asset, $this->payload($asset, ['remove_photos' => [$foreignPhoto->id]]))->assertRedirect();

        Storage::disk('public')->assertExists($foreignPhoto->path);
        $this->assertSame(1, AssetPhoto::withoutGlobalScopes()->count());
    }

    // -- Status milik proses ---------------------------------------------------

    public function test_an_asset_held_by_a_process_only_accepts_descriptive_fields(): void
    {
        $asset = $this->makeAsset([], 'DIHAPUS');
        $field = $this->customField('Warna', CustomFieldType::Text);
        $other = Division::factory()->create(['tenant_id' => $this->tenant->id]);

        $response = $this->submit($asset, $this->payload($asset, ['division_id' => $other->id, 'acquired_year' => 2020]));

        $response->assertUnprocessable()->assertJsonValidationErrors(['division_id', 'acquired_year']);
        $this->assertStringContainsString('Dihapus', $response->json('errors.division_id.0'));
        $this->assertSame($this->division->id, $this->reload($asset)->division_id);

        // Nilai sama + keterangan, Custom Field, dan foto: lolos.
        $this->submit($asset, $this->payload($asset, [
            'brand' => 'Baru', 'name_note' => 'Catatan', 'model_type' => 'T-1', 'serial_number' => 'SN-9',
            'custom_fields' => [$field->id => 'Merah'],
            'photos' => [UploadedFile::fake()->image('f.jpg')],
        ]))->assertRedirect();

        $after = $this->reload($asset);
        $this->assertSame(['Baru', 'Catatan', 'T-1', 'SN-9'], [$after->brand, $after->name_note, $after->model_type, $after->serial_number]);
        $this->assertSame(1, AssetPhoto::withoutGlobalScopes()->count());
        $this->assertSame(1, AssetCustomFieldValue::withoutGlobalScopes()->count());
    }

    public function test_the_restriction_follows_the_status_flags_not_the_status_name(): void
    {
        $other = Division::factory()->create(['tenant_id' => $this->tenant->id]);

        // Status bawaan yang namanya diganti Admin tetap milik proses.
        $renamed = $this->statusOf('DIHAPUS');
        $renamed->update(['name' => 'Selesai Dibuang']);
        $held = $this->makeAsset([], 'DIHAPUS');
        $this->submit($held, $this->payload($held, ['division_id' => $other->id]))->assertUnprocessable()->assertJsonValidationErrors('division_id');

        // Status buatan Admin yang mengunci transaksi, bernama mirip, tidak dibatasi.
        $custom = MasterStatus::factory()->create(['name' => 'Dihapus Sementara', 'mengunci_transaksi' => true, 'is_system' => false]);
        $free = $this->makeAsset(['master_status_id' => $custom->id]);
        $this->submit($free, $this->payload($free, ['division_id' => $other->id]))->assertRedirect();
        $this->assertSame($other->id, $this->reload($free)->division_id);
    }

    public function test_the_status_is_read_again_from_the_locked_row_not_from_the_instance_given(): void
    {
        $asset = $this->makeAsset();
        $other = Division::factory()->create(['tenant_id' => $this->tenant->id]);
        $stale = $this->reload($asset);
        $sent = $this->reload($asset)->updated_at->toIso8601String();
        $user = $this->userWithRole($this->tenant, Role::query()->where('code', 'admin')->firstOrFail());

        // Proses resmi memindahkan aset ke status miliknya setelah instans `$stale` dimuat.
        DB::table('assets')->where('id', $asset->id)->update(['master_status_id' => $this->statusOf('DIHAPUS')->id]);
        app(TenantContext::class)->set($this->tenant, remember: false);

        try {
            app(AssetEditor::class)->update($stale, ['updated_at' => $sent, 'division_id' => $other->id], [], $user);
            $this->fail('Perubahan Divisi pada aset berstatus milik proses seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('division_id', $exception->errors());
        }

        $this->assertSame($this->division->id, $this->reload($asset)->division_id);
    }

    // -- Edit bersamaan dan jejak ---------------------------------------------

    public function test_a_form_opened_before_a_transfer_is_rejected_as_changed_by_someone_else(): void
    {
        $asset = $this->makeAsset();
        $payload = $this->payload($asset, ['brand' => 'Dari Form Lama']);

        // Pemindahan menaikkan updated_at aset (5.1b): form Edit yang terbuka basi, dan itu benar.
        Carbon::setTestNow('2026-09-30 10:05:00');
        $other = Location::factory()->room(Location::factory()->create(['tenant_id' => $this->tenant->id]))->create();
        $reason = TransferReason::factory()->create(['tenant_id' => $this->tenant->id]);
        app(TenantContext::class)->set($this->tenant);
        app(AssetMover::class)->move($this->reload($asset), $other->id, $reason->id, $this->room->id, User::factory()->create());

        $response = $this->submit($asset, $payload);

        $response->assertUnprocessable()->assertJsonValidationErrors('updated_at');
        $this->assertSame(__('validation.custom.asset.stale'), $response->json('errors.updated_at.0'));
        $this->assertSame('Lama', $this->reload($asset)->brand);
    }

    public function test_a_stale_form_is_rejected_with_a_reload_message(): void
    {
        $asset = $this->makeAsset();
        $payload = $this->payload($asset, ['brand' => 'Dari Form Lama']);

        Carbon::setTestNow('2026-09-30 10:05:00');
        $this->reload($asset)->forceFill(['brand' => 'Orang Lain'])->save();

        $response = $this->submit($asset, $payload);

        $response->assertUnprocessable()->assertJsonValidationErrors('updated_at');
        $this->assertStringContainsString('Muat ulang', $response->json('errors.updated_at.0'));
        $this->assertSame('Orang Lain', $this->reload($asset)->brand);
    }

    public function test_a_missing_or_garbled_timestamp_is_rejected(): void
    {
        $asset = $this->makeAsset();

        $this->submit($asset, $this->payload($asset, ['updated_at' => null]))->assertUnprocessable()->assertJsonValidationErrors('updated_at');
        $this->submit($asset, $this->payload($asset, ['updated_at' => 'bukan tanggal']))->assertUnprocessable()->assertJsonValidationErrors('updated_at');
    }

    public function test_updated_by_is_filled_and_updated_at_rises_even_when_only_a_photo_changes(): void
    {
        $asset = $this->makeAsset();
        $before = $this->reload($asset)->updated_at;
        Carbon::setTestNow('2026-09-30 11:00:00');
        $user = $this->userWithRole($this->tenant, Role::query()->where('code', 'sarpras')->firstOrFail());

        $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $this->tenant->id])
            ->post(route('assets.update', $asset->id), $this->payload($asset, ['photos' => [UploadedFile::fake()->image('f.jpg')]]), ['Accept' => 'application/json'])
            ->assertRedirect();

        $after = $this->reload($asset);
        $this->assertSame($user->id, $after->updated_by);
        $this->assertTrue($after->updated_at->gt($before));
    }

    public function test_saving_without_any_change_still_raises_updated_at(): void
    {
        $asset = $this->makeAsset();
        $before = $this->reload($asset)->updated_at;
        Carbon::setTestNow('2026-09-30 12:00:00');

        $this->submit($asset, $this->payload($asset))->assertRedirect();

        $this->assertTrue($this->reload($asset)->updated_at->gt($before));
    }

    // -- Teks galat ------------------------------------------------------------

    public function test_error_texts_carry_no_requirement_numbers_or_technical_codes(): void
    {
        foreach (['item_other_subcategory', 'acquisition_partial', 'acquisition_incomplete', 'acquisition_year', 'acquisition_date_invalid', 'stale', 'restricted_by_status', 'photo_last_required', 'photo_limit'] as $key) {
            $text = __('validation.custom.asset.'.$key, ['status' => 'Dihapus', 'max' => 10]);

            $this->assertNotSame('validation.custom.asset.'.$key, $text, "Kunci {$key} belum ada di lang.");
            $this->assertDoesNotMatchRegularExpression('/\b(BR|FR|NFR|AD|DD)-\d+/', $text);
            $this->assertStringNotContainsString('_', $text);
        }
    }

    // -- Celah hasil review tahap 2-3 -------------------------------------------

    public function test_the_photo_limit_of_ten_is_enforced_for_new_uploads_and_for_uploads_on_top_of_stored_photos(): void
    {
        $asset = $this->makeAsset();

        $eleven = array_map(fn (int $i): UploadedFile => UploadedFile::fake()->image("f{$i}.jpg"), range(1, 11));
        $this->submit($asset, $this->payload($asset, ['photos' => $eleven]))->assertUnprocessable()->assertJsonValidationErrors('photos');

        foreach (range(1, 10) as $i) {
            $this->addPhoto($asset, $i === 1, "s{$i}.jpg");
        }

        $this->submit($asset, $this->payload($asset, ['photos' => [UploadedFile::fake()->image('lebih.jpg')]]))
            ->assertUnprocessable()->assertJsonValidationErrors('photos');
        $this->assertSame(10, AssetPhoto::withoutGlobalScopes()->count());
    }

    public function test_primary_photo_new_zero_makes_the_first_new_photo_the_primary(): void
    {
        $asset = $this->makeAsset();
        $old = $this->addPhoto($asset, true, 'lama.jpg');

        $this->submit($asset, $this->payload($asset, [
            'photos' => [UploadedFile::fake()->image('baru.jpg')],
            'primary_photo' => 'new:0',
        ]))->assertRedirect();

        $primaries = AssetPhoto::withoutGlobalScopes()->where('is_primary', true)->get();
        $this->assertCount(1, $primaries);
        $this->assertNotSame($old->id, $primaries->first()->id);
        $this->assertFalse($old->fresh()->is_primary);
    }

    public function test_switching_from_donation_to_purchase_requires_invoice_date_and_supplier(): void
    {
        $donor = Donor::factory()->create();
        $asset = $this->makeAsset([
            'acquisition_source' => AcquisitionSource::Donasi->value, 'invoice_number' => null,
            'purchase_date' => null, 'mitra_id' => null, 'donor_id' => $donor->id,
        ]);

        $this->submit($asset, $this->payload($asset, ['acquisition_source' => AcquisitionSource::Pembelian->value]))
            ->assertUnprocessable()->assertJsonValidationErrors(['invoice_number', 'purchase_date', 'mitra_id']);
        $this->assertSame(AcquisitionSource::Donasi->value, $this->reload($asset)->acquisition_source->value);
    }

    public function test_an_asset_held_by_a_process_rejects_item_unit_type_and_purchase_group_changes(): void
    {
        $asset = $this->makeAsset([], 'DIHAPUS');
        $otherItem = MasterItem::factory()->create(['tenant_id' => $this->tenant->id, 'master_category_id' => $this->sub->id, 'name' => 'Kursi Baru']);
        $donor = Donor::factory()->create();

        $this->submit($asset, $this->payload($asset, ['master_item_id' => $otherItem->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('master_item_id');

        $this->submit($asset, $this->payload($asset, ['unit_type' => Asset::UNIT_WADAH_SET]))
            ->assertUnprocessable()->assertJsonValidationErrors('unit_type');

        $this->submit($asset, $this->payload($asset, ['acquisition_source' => AcquisitionSource::Donasi->value, 'donor_id' => $donor->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('acquisition_source');

        $this->submit($asset, $this->payload($asset, ['invoice_number' => 'NOTA-BARU']))
            ->assertUnprocessable()->assertJsonValidationErrors('invoice_number');

        $before = $this->reload($asset);
        $this->assertSame([$this->item->id, Asset::UNIT_BENDA_SENDIRI, AcquisitionSource::Pembelian->value, 'NOTA-1'], [$before->master_item_id, $before->unit_type, $before->acquisition_source->value, $before->invoice_number]);

        $this->submit($asset, $this->payload($asset, ['brand' => 'Keterangan Baru']))->assertRedirect();
        $this->assertSame('Keterangan Baru', $this->reload($asset)->brand);
    }

    public function test_static_post_routes_under_assets_are_not_swallowed_by_the_asset_parameter(): void
    {
        $match = fn (string $uri): ?string => Route::getRoutes()->match(Request::create('/'.$uri, 'POST'))->getName();

        $this->assertSame('assets.drafts.store', $match('assets/drafts'));
        $this->assertSame('assets.stickers.record', $match('assets/stickers/prints'));
        $this->assertSame('assets.invoice.upload', $match('assets/invoice/upload'));

        $asset = $this->makeAsset();
        $this->assertSame('assets.update', $match('assets/'.$asset->id));
    }

    public function test_array_input_for_supplier_or_donor_is_rejected_with_422_not_500(): void
    {
        $asset = $this->makeAsset();

        $this->submit($asset, $this->payload($asset, ['mitra_id' => [$this->supplier->id]]))
            ->assertUnprocessable()->assertJsonValidationErrors('mitra_id');

        $this->submit($asset, $this->payload($asset, ['donor_id' => ['x']]))
            ->assertUnprocessable()->assertJsonValidationErrors('donor_id');

        $donorAsset = $this->makeAsset(['acquisition_source' => AcquisitionSource::Donasi->value, 'invoice_number' => null, 'purchase_date' => null, 'mitra_id' => null]);
        $this->submit($donorAsset, $this->payload($donorAsset, ['donor_id' => ['x']]))
            ->assertUnprocessable()->assertJsonValidationErrors('donor_id');
    }
}
