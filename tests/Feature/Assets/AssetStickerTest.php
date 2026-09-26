<?php

namespace Tests\Feature\Assets;

use App\Models\Asset;
use App\Models\AssetStickerPrint;
use App\Models\Division;
use App\Models\Location;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsTenantRoles;
use Tests\TestCase;

/**
 * Checkpoint 4.2c -- SCR-C10 Cetak Stiker QR (FR-06, BR-130). Aset dipilih
 * lewat `?ids[]=`; ukuran 3-5 cm (G-14); setiap pencetakan dicatat, cetak
 * ulang tidak diblokir (G-15).
 */
class AssetStickerTest extends TestCase
{
    use BuildsTenantRoles, RefreshDatabase;

    private Tenant $tenant;

    private Tenant $other;

    private User $inventaris;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create(['code' => 'SY']);
        $this->other = Tenant::factory()->create(['code' => 'JP']);
        $this->inventaris = $this->userWithRole($this->tenant, $this->roleWith('inventaris', ['asset.manage']));
    }

    private function asInventaris(): static
    {
        return $this->actingAs($this->inventaris)->withSession([TenantContext::SESSION_KEY => $this->tenant->id]);
    }

    private function asset(array $overrides = [], ?Tenant $tenant = null): Asset
    {
        return Asset::factory()->create(['tenant_id' => ($tenant ?? $this->tenant)->id, ...$overrides]);
    }

    private function url(Asset ...$assets): string
    {
        return route('assets.stickers.index').'?'.http_build_query(['ids' => array_map(fn (Asset $a): string => $a->id, $assets)]);
    }

    public function test_the_page_lists_the_chosen_assets_with_the_sticker_fields(): void
    {
        $main = Location::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Gedung Utama']);
        $room = Location::factory()->room($main)->create(['name' => 'Ruang Rapat']);
        $division = Division::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Rumah Tangga']);
        $asset = $this->asset(['location_id' => $room->id, 'division_id' => $division->id]);

        $this->asInventaris()->get($this->url($asset))->assertInertia(fn (Assert $page) => $page
            ->component('assets/stickers')
            ->where('sizes', [3, 4, 5])
            ->where('defaultSize', 4)
            ->where('maxAssets', 100)
            ->has('assets', 1)
            ->where('assets.0.id', $asset->id)
            ->where('assets.0.asset_number', $asset->asset_number)
            ->where('assets.0.item_name', $asset->item->name)
            ->where('assets.0.acquired', '15/03/2024')
            ->where('assets.0.division', 'Rumah Tangga')
            ->where('assets.0.main_location', 'Gedung Utama')
            ->where('assets.0.room', trim("{$room->room_number} Ruang Rapat"))
            ->where('assets.0.print_count', 0)
            ->where('assets.0.last_printed_at', null)
        );
    }

    public function test_a_partial_acquisition_date_is_shown_as_recorded(): void
    {
        $monthYear = $this->asset(['acquired_day' => null, 'acquired_month' => 7, 'acquired_year' => 2021]);
        $yearOnly = $this->asset(['acquired_day' => null, 'acquired_month' => null, 'acquired_year' => 2019]);

        $this->asInventaris()->get($this->url($monthYear, $yearOnly))->assertInertia(fn (Assert $page) => $page
            ->where('assets.0.acquired', '07/2021')
            ->where('assets.1.acquired', '2019')
        );
    }

    public function test_without_ids_the_page_is_empty(): void
    {
        $this->asInventaris()->get(route('assets.stickers.index'))->assertInertia(fn (Assert $page) => $page
            ->component('assets/stickers')->has('assets', 0));
    }

    public function test_assets_of_another_tenant_or_unknown_ids_are_not_found(): void
    {
        $mine = $this->asset();
        $theirs = $this->asset([], $this->other);

        $this->asInventaris()->get($this->url($mine, $theirs))->assertNotFound();
        $this->asInventaris()->get(route('assets.stickers.index').'?ids[]=bukan-id')->assertNotFound();
    }

    public function test_too_many_assets_are_refused(): void
    {
        $ids = array_map(fn (int $i): string => "id-{$i}", range(1, 101));

        $this->asInventaris()->get(route('assets.stickers.index').'?'.http_build_query(['ids' => $ids]))->assertStatus(422);
    }

    public function test_only_those_who_may_manage_assets_can_open_it(): void
    {
        $bendahara = $this->userWithRole($this->tenant, $this->roleWith('bendahara', ['asset.view']));

        $this->actingAs($bendahara)->withSession([TenantContext::SESSION_KEY => $this->tenant->id])
            ->get(route('assets.stickers.index'))->assertForbidden();
        $this->actingAs($bendahara)->withSession([TenantContext::SESSION_KEY => $this->tenant->id])
            ->postJson(route('assets.stickers.record'), ['asset_ids' => [$this->asset()->id], 'size_cm' => 4])->assertForbidden();
    }

    public function test_printing_is_recorded_per_asset_and_reprinting_is_allowed(): void
    {
        $a = $this->asset();
        $b = $this->asset();

        $this->asInventaris()->postJson(route('assets.stickers.record'), ['asset_ids' => [$a->id, $b->id], 'size_cm' => 4])
            ->assertOk()->assertJsonPath('recorded', 2);
        $this->asInventaris()->postJson(route('assets.stickers.record'), ['asset_ids' => [$a->id], 'size_cm' => 5])
            ->assertOk()->assertJsonPath('recorded', 1);

        app(TenantContext::class)->set($this->tenant, remember: false);
        $this->assertSame(3, AssetStickerPrint::query()->count());
        $this->assertSame(2, AssetStickerPrint::query()->where('asset_id', $a->id)->count());
        $last = AssetStickerPrint::query()->where('asset_id', $a->id)->latest('created_at')->latest('id')->first();
        $this->assertSame($this->inventaris->id, $last->printed_by);
        $this->assertSame($this->tenant->id, $last->tenant_id);

        $this->asInventaris()->get($this->url($a, $b))->assertInertia(fn (Assert $page) => $page
            ->where('assets.0.print_count', 2)
            ->where('assets.0.last_printed_by', $this->inventaris->name)
            ->where('assets.1.print_count', 1)
        );
    }

    public function test_recording_rejects_bad_sizes_and_foreign_assets_without_writing_anything(): void
    {
        $mine = $this->asset();
        $theirs = $this->asset([], $this->other);

        $this->asInventaris()->postJson(route('assets.stickers.record'), ['asset_ids' => [$mine->id], 'size_cm' => 2])
            ->assertStatus(422)->assertJsonValidationErrors('size_cm');
        $this->asInventaris()->postJson(route('assets.stickers.record'), ['asset_ids' => [], 'size_cm' => 4])
            ->assertStatus(422)->assertJsonValidationErrors('asset_ids');
        $this->asInventaris()->postJson(route('assets.stickers.record'), ['asset_ids' => [$mine->id, $theirs->id], 'size_cm' => 4])
            ->assertNotFound();

        $this->assertSame(0, AssetStickerPrint::withoutGlobalScopes()->count());
    }

    public function test_the_history_is_append_only(): void
    {
        $this->assertFalse(Schema::hasColumn('asset_sticker_prints', 'updated_at'));
        $this->assertTrue(Schema::hasColumn('asset_sticker_prints', 'created_at'));
    }
}
