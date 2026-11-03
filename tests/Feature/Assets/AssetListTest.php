<?php

namespace Tests\Feature\Assets;

use App\Enums\AcquisitionSource;
use App\Exceptions\TenantContextMissingException;
use App\Models\Asset;
use App\Models\AssetDraft;
use App\Models\AssetLoan;
use App\Models\AssetPhoto;
use App\Models\Division;
use App\Models\Location;
use App\Models\MasterStatus;
use App\Models\Role;
use App\Models\Tenant;
use App\Support\Assets\AssetListQuery;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\MasterStatusSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TenantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsTenantRoles;
use Tests\Concerns\LoadsDeferredInertiaProps;
use Tests\TestCase;

/**
 * Checkpoint 4.4a -- SCR-C01 Daftar Aset: penyaringan, urutan, dan paginasi di
 * server, isolasi tenant (ADR-0001), wewenang `asset.view` bagi ketujuh role,
 * dan rute statis grup `assets` yang tidak boleh tertelan `{asset}`.
 */
class AssetListTest extends TestCase
{
    use BuildsTenantRoles, LoadsDeferredInertiaProps, RefreshDatabase;

    private Tenant $tenant;

    private Tenant $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([TenantSeeder::class, RoleSeeder::class, PermissionSeeder::class, RolePermissionSeeder::class, MasterStatusSeeder::class]);
        $this->tenant = Tenant::query()->where('code', 'SY')->firstOrFail();
        $this->other = Tenant::query()->where('code', 'JP')->firstOrFail();
        $this->deferredScreenKeys = ['assets'];
    }

    private function actingAsRole(string $roleCode, ?Tenant $tenant = null): static
    {
        $tenant ??= $this->tenant;
        $user = $this->userWithRole($tenant, Role::query()->where('code', $roleCode)->firstOrFail());

        $session = [TenantContext::SESSION_KEY => $tenant->id];
        $this->rememberActor($user, $session);

        return $this->actingAs($user)->withSession($session);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function asset(array $overrides = [], ?Tenant $tenant = null): Asset
    {
        return Asset::factory()->create(['tenant_id' => ($tenant ?? $this->tenant)->id, ...$overrides]);
    }

    /**
     * @param  array<string, string>  $query
     * @return list<string>
     */
    private function listedIds(array $query = [], string $role = 'admin'): array
    {
        $ids = [];

        $this->actingAsRole($role)->getScreen(route('assets.index', $query))->assertOk()->assertInertia(function (Assert $page) use (&$ids) {
            $page->component('assets/index');
            $ids = collect($page->toArray()['props']['assets']['data'])->pluck('id')->all();
        });

        return $ids;
    }

    public function test_the_list_only_shows_assets_of_the_active_tenant(): void
    {
        $own = $this->asset();
        $this->asset([], $this->other);

        $this->assertSame([$own->id], $this->listedIds());
    }

    public function test_a_row_carries_the_fields_the_screen_needs(): void
    {
        $asset = $this->asset(['book_value_accounting' => '750000.00', 'is_on_loan' => true, 'imported_without_photo' => true]);

        $this->actingAsRole('admin')->getScreen(route('assets.index'))->assertInertia(fn (Assert $page) => $page
            ->where('assets.data.0.id', $asset->id)
            ->where('assets.data.0.asset_number', $asset->asset_number)
            ->where('assets.data.0.name', $asset->item->name)
            ->where('assets.data.0.division', $asset->division->name)
            ->where('assets.data.0.status.name', $asset->status->name)
            ->where('assets.data.0.is_on_loan', true)
            ->where('assets.data.0.imported_without_photo', true)
            ->where('assets.data.0.book_value_accounting', '750000.00')
            ->missing('assets.data.0.book_value_tax')
            ->where('assets.total', 1)
            ->where('has_any_asset', true)
        );
    }

    public function test_the_empty_state_tells_never_recorded_from_no_filter_match(): void
    {
        $this->actingAsRole('admin')->getScreen(route('assets.index'))
            ->assertInertia(fn (Assert $page) => $page->where('has_any_asset', false)->where('assets.total', 0));

        $this->asset();

        $this->actingAsRole('admin')->getScreen(route('assets.index', ['q' => 'tidak-ada-yang-cocok']))
            ->assertInertia(fn (Assert $page) => $page->where('has_any_asset', true)->where('assets.total', 0));
    }

    public function test_filters_narrow_the_list(): void
    {
        $first = $this->asset(['acquired_year' => 2019, 'acquisition_source' => AcquisitionSource::Pembelian->value]);
        $second = $this->asset([
            'acquired_year' => 2024, 'acquisition_source' => AcquisitionSource::Donasi->value, 'unit_type' => Asset::UNIT_WADAH_SET,
            'is_on_loan' => true,
        ]);
        $third = $this->asset(['acquired_year' => 2022, 'imported_without_photo' => true]);

        $this->assertSame([$first->id], $this->listedIds(['category' => $first->master_category_id]));
        $this->assertSame([$second->id], $this->listedIds(['subcategory' => $second->item->master_category_id]));
        $this->assertSame([$third->id], $this->listedIds(['item' => $third->master_item_id]));
        $this->assertSame([$first->id], $this->listedIds(['room' => $first->location_id]));
        $this->assertSame([$second->id], $this->listedIds(['division' => $second->division_id]));
        $this->assertSame([$third->id], $this->listedIds(['status' => $third->master_status_id]));
        $this->assertSame([$second->id], $this->listedIds(['source' => 'donasi']));
        $this->assertSame([$second->id], $this->listedIds(['unit' => 'wadah_set']));
        $this->assertSame([$second->id], $this->listedIds(['condition' => 'on_loan']));
        $this->assertSame([$third->id], $this->listedIds(['condition' => 'imported_without_photo']));
        $this->assertEqualsCanonicalizing([$second->id, $third->id], $this->listedIds(['year_from' => '2020']));
        $this->assertSame([$first->id], $this->listedIds(['year_to' => '2020']));
        $this->assertSame([$third->id], $this->listedIds(['year_from' => '2021', 'year_to' => '2023']));
    }

    public function test_search_matches_asset_number_and_name(): void
    {
        $asset = $this->asset(['asset_number' => 'SY-010-000123-2024', 'name_note' => 'Kabel merah']);
        $other = $this->asset();

        $this->assertSame([$asset->id], $this->listedIds(['q' => '000123']));
        $this->assertSame([$asset->id], $this->listedIds(['q' => 'kabel MERAH']));
        $this->assertSame([$other->id], $this->listedIds(['q' => $other->item->name]));
    }

    public function test_search_treats_wildcards_as_plain_characters(): void
    {
        $this->asset();

        $this->assertSame([], $this->listedIds(['q' => '%']));
        $this->assertSame([], $this->listedIds(['q' => '_']));
    }

    public function test_a_filter_id_of_another_tenant_gives_an_empty_list(): void
    {
        $this->asset();
        $foreign = $this->asset([], $this->other);
        $foreignDivision = Division::factory()->create(['tenant_id' => $this->other->id]);
        $foreignRoom = Location::factory()->room(Location::factory()->create(['tenant_id' => $this->other->id]))->create();

        $this->assertSame([], $this->listedIds(['room' => $foreign->location_id]));
        $this->assertSame([], $this->listedIds(['room' => $foreignRoom->id]));
        $this->assertSame([], $this->listedIds(['division' => $foreignDivision->id]));
        $this->assertSame([], $this->listedIds(['item' => $foreign->master_item_id]));
    }

    public function test_the_list_is_paginated_on_the_server(): void
    {
        $seed = $this->asset();
        Asset::factory()->count(AssetListQuery::PER_PAGE + 4)->create([
            'tenant_id' => $this->tenant->id,
            'master_category_id' => $seed->master_category_id,
            'master_item_id' => $seed->master_item_id,
            'location_id' => $seed->location_id,
            'division_id' => $seed->division_id,
            'master_status_id' => $seed->master_status_id,
        ]);

        $this->actingAsRole('admin')->getScreen(route('assets.index'))->assertInertia(fn (Assert $page) => $page
            ->has('assets.data', AssetListQuery::PER_PAGE)
            ->where('assets.total', AssetListQuery::PER_PAGE + 5)
            ->where('assets.last_page', 2)
            ->where('assets.per_page', AssetListQuery::PER_PAGE)
        );

        $this->actingAsRole('admin')->getScreen(route('assets.index', ['page' => 2]))->assertInertia(fn (Assert $page) => $page
            ->has('assets.data', 5)
            ->where('assets.current_page', 2)
        );
    }

    public function test_the_list_can_be_sorted_by_number_and_by_name(): void
    {
        $b = $this->asset(['asset_number' => 'SY-010-000002-2024']);
        $a = $this->asset(['asset_number' => 'SY-010-000001-2024']);

        $this->assertSame([$a->id, $b->id], $this->listedIds(['sort' => 'number', 'dir' => 'asc']));
        $this->assertSame([$b->id, $a->id], $this->listedIds(['sort' => 'number', 'dir' => 'desc']));

        $byName = collect([$a, $b])->sortBy(fn (Asset $asset): string => $asset->item->name)->pluck('id')->values()->all();
        $this->assertSame($byName, $this->listedIds(['sort' => 'name', 'dir' => 'asc']));
    }

    public function test_an_invalid_sort_or_filter_value_is_ignored_and_not_echoed(): void
    {
        $this->asset(['acquisition_source' => 'pembelian']);

        $this->actingAsRole('admin')->getScreen(route('assets.index', ['sort' => 'kolom_asing', 'condition' => 'dalam_po', 'year_from' => 'abc', 'source' => 'pembelian']))
            ->assertOk()
            ->assertSessionHasNoErrors()
            ->assertInertia(fn (Assert $page) => $page
                ->component('assets/index')
                ->where('filters', ['source' => 'pembelian'])
                ->has('assets.data', 1)
            );
    }

    public function test_options_offer_categories_rooms_divisions_and_statuses_of_the_active_tenant(): void
    {
        $asset = $this->asset();
        $this->asset([], $this->other);

        $this->actingAsRole('admin')->getScreen(route('assets.index'))->assertInertia(fn (Assert $page) => $page
            ->where('options.categories', fn ($categories) => collect($categories)->pluck('subcategories')->flatten(1)->pluck('items')->flatten(1)->pluck('id')->contains($asset->master_item_id))
            ->has('options.rooms', 1)
            ->where('options.rooms.0.id', $asset->location_id)
            ->has('options.divisions', 1)
            ->has('options.statuses', MasterStatus::query()->count())
        );
    }

    public function test_the_draft_ribbon_count_is_only_for_holders_of_the_draft_capability(): void
    {
        AssetDraft::factory()->count(2)->create(['tenant_id' => $this->tenant->id]);

        $this->actingAsRole('inventaris')->getScreen(route('assets.index'))->assertInertia(fn (Assert $page) => $page->where('draft_count', 2));
        $this->actingAsRole('auditor')->getScreen(route('assets.index'))->assertInertia(fn (Assert $page) => $page->where('draft_count', null));
    }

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
    public function test_all_seven_roles_may_view_the_list_but_only_writers_get_the_buttons(string $role, bool $writer): void
    {
        $this->asset();

        $this->actingAsRole($role)->getScreen(route('assets.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('can.create', $writer)
            ->where('can.print_sticker', $writer)
            // asset.move dipegang kelompok role yang sama dengan asset.manage (Admin, Inventaris, Sie Sarpras).
            ->where('can.move_bulk', $writer)
        );
    }

    public function test_a_user_without_the_view_capability_gets_403(): void
    {
        $role = $this->roleWith('tanpa-lihat', ['dashboard.view']);
        $user = $this->userWithRole($this->tenant, $role);

        $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $this->tenant->id])
            ->get(route('assets.index'))->assertForbidden();
    }

    public function test_the_query_without_an_active_tenant_throws(): void
    {
        $this->expectException(TenantContextMissingException::class);

        app(AssetListQuery::class)->paginate([]);
    }

    public function test_static_asset_routes_are_not_swallowed_by_the_asset_parameter(): void
    {
        foreach (['assets.create', 'assets.bulk.create', 'assets.drafts.index', 'assets.stickers.index', 'assets.invoice.create'] as $name) {
            $this->actingAsRole('admin')->get(route($name))->assertOk();
        }

        $this->actingAsRole('admin')->get(route('assets.import.index'))->assertOk();

        $this->assertSame('/assets/create', route('assets.create', absolute: false));
        $this->actingAsRole('admin')->get('/assets/create')->assertInertia(fn (Assert $page) => $page->component('assets/create'));
    }

    public function test_a_non_uuid_segment_is_not_an_asset(): void
    {
        $this->actingAsRole('admin')->get('/assets/bukan-uuid')->assertNotFound();
    }

    public function test_the_menu_now_offers_the_asset_list(): void
    {
        $this->actingAsRole('auditor')->getScreen(route('assets.index'))->assertInertia(fn (Assert $page) => $page
            ->where('shell.menu', fn ($menu) => collect($menu)->firstWhere('key', 'asset')['href'] === route('assets.index', absolute: false))
        );
    }

    /**
     * T17: Menjaga bentuk baris Daftar Aset sebelum refactor AssetListRowPayload (checkpoint 5.7).
     * Test ini memastikan bahwa struktur baris yang dikirim dari controller ke React PERSIS
     * sesuai harapan: kunci `row()` plus `conditions`, struktur `status`, dan struktur `conditions`.
     */
    public function test_asset_list_row_structure_is_stable(): void
    {
        $asset = $this->asset(['is_on_loan' => false, 'imported_without_photo' => false]);

        $this->actingAsRole('admin')->getScreen(route('assets.index'))->assertInertia(function (Assert $page) {
            $page->component('assets/index');
            $data = $page->toArray()['props']['assets']['data'];
            $this->assertCount(1, $data);

            $row = $data[0];
            $rowKeys = array_keys($row);
            sort($rowKeys);

            // Kunci baris yang diharapkan dari method row() plus conditions
            $expectedKeys = [
                'asset_number',
                'book_value_accounting',
                'category',
                'conditions',
                'division',
                'id',
                'imported_without_photo',
                'in_active_purchase_order',
                'is_on_loan',
                'loan_overdue',
                'name',
                'name_note',
                'photo_url',
                'room',
                'status',
                'unit_type',
            ];
            sort($expectedKeys);

            // 6.5b: kunci ke-16 `in_active_purchase_order` (chip Dalam PO Aktif, BR-170) -- bentuk baris bertambah satu, bukan lebih.
            $this->assertCount(16, $rowKeys);
            $this->assertSame($expectedKeys, $rowKeys, 'Kunci baris harus PERSIS sesuai harapan');

            // Struktur status: name, dihitung_aset_aktif, wajib_diaudit, mengunci_transaksi
            $statusKeys = array_keys($row['status']);
            sort($statusKeys);
            $expectedStatusKeys = ['dihitung_aset_aktif', 'mengunci_transaksi', 'name', 'wajib_diaudit'];
            sort($expectedStatusKeys);
            $this->assertSame($expectedStatusKeys, $statusKeys, 'Status harus memiliki kunci: name, dihitung_aset_aktif, wajib_diaudit, mengunci_transaksi');

            // Struktur conditions: grant_in_process, held
            $conditionsKeys = array_keys($row['conditions']);
            sort($conditionsKeys);
            $expectedConditionsKeys = ['grant_in_process', 'held'];
            sort($expectedConditionsKeys);
            $this->assertSame($expectedConditionsKeys, $conditionsKeys, 'Conditions harus memiliki kunci: grant_in_process, held');
        });
    }

    /**
     * T18: aset yang sama di Daftar Aset dan di Halaman QR Ruangan menghasilkan baris yang IDENTIK (satu bentuk baris, 5.7).
     */
    public function test_the_same_asset_gives_an_identical_row_in_the_list_and_on_the_room_page(): void
    {
        app(TenantContext::class)->set($this->tenant, remember: false);

        $asset = $this->asset(['name_note' => 'Catatan nama']);
        AssetPhoto::query()->create(['asset_id' => $asset->id, 'path' => "asset-photos/{$asset->id}.jpg", 'is_primary' => true]);
        AssetLoan::factory()->create(['asset_id' => $asset->id, 'planned_return_date' => '2020-01-01']);
        Asset::unlocking(['is_on_loan'], fn () => $asset->forceFill(['is_on_loan' => true])->save());

        $listRow = null;
        $roomRow = null;

        $this->actingAsRole('admin')->getScreen(route('assets.index'))->assertInertia(function (Assert $page) use (&$listRow) {
            $listRow = $page->toArray()['props']['assets']['data'][0];
        });
        $this->actingAsRole('admin')->get(route('qr.rooms.show', $asset->location_id))->assertInertia(function (Assert $page) use (&$roomRow) {
            $roomRow = $page->toArray()['props']['assets']['data'][0];
        });

        $this->assertCount(16, $listRow);
        $this->assertTrue($listRow['loan_overdue']);
        $this->assertNotNull($listRow['photo_url']);
        $this->assertSame($listRow, $roomRow);
    }
}
