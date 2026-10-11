<?php

namespace Tests\Feature\Assets;

use App\Exceptions\AssetNumberException;
use App\Exceptions\AssetStatusException;
use App\Exceptions\TenantContextMissingException;
use App\Models\Asset;
use App\Models\AssetDraft;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Checkpoint 4.1 -- tabel `assets` dan `asset_drafts` (BR-12, DD-25, ADR-0001).
 * Isolasi tenant mengikuti test isolasi `database-schema.md` §8.
 */
class AssetModelTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private Tenant $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create(['code' => 'SY']);
        $this->other = Tenant::factory()->create(['code' => 'JP']);
        app(TenantContext::class)->set($this->tenant);
    }

    public function test_the_factory_builds_a_complete_asset_for_the_active_tenant(): void
    {
        $asset = Asset::factory()->create(['tenant_id' => $this->tenant->id]);

        $this->assertStringStartsWith('SY-', $asset->asset_number);
        $this->assertSame($this->tenant->id, $asset->location->tenant_id);
        $this->assertSame($this->tenant->id, $asset->item->tenant_id);
        $this->assertSame($this->tenant->id, $asset->division->tenant_id);
        $this->assertSame('1000000.00', $asset->acquisition_value);
        $this->assertFalse($asset->is_on_loan);
    }

    public function test_tenant_id_is_filled_from_the_active_tenant_when_not_given(): void
    {
        $asset = Asset::factory()->create(['tenant_id' => $this->tenant->id]);

        $copy = $asset->replicate(['id', 'asset_number']);
        $copy->asset_number = 'SY-999-000001-2026';
        $copy->setAttribute('tenant_id', null);
        $copy->save();

        $this->assertSame($this->tenant->id, $copy->tenant_id);
    }

    public function test_a_query_never_returns_assets_of_another_tenant(): void
    {
        $own = Asset::factory()->create(['tenant_id' => $this->tenant->id]);
        Asset::factory()->create(['tenant_id' => $this->other->id]);

        $this->assertSame([$own->id], Asset::query()->pluck('id')->all());
    }

    public function test_reading_assets_without_an_active_tenant_is_refused(): void
    {
        app(TenantContext::class)->forget();

        $this->expectException(TenantContextMissingException::class);

        Asset::query()->get();
    }

    public function test_the_asset_number_is_unique_across_the_whole_table(): void
    {
        $first = Asset::factory()->create(['tenant_id' => $this->tenant->id]);

        $this->expectException(QueryException::class);

        Asset::factory()->create(['tenant_id' => $this->other->id, 'asset_number' => $first->asset_number]);
    }

    public function test_an_issued_asset_number_cannot_be_changed(): void
    {
        $asset = Asset::factory()->create(['tenant_id' => $this->tenant->id]);

        $this->expectException(AssetNumberException::class);

        $asset->update(['asset_number' => 'SY-999-000001-2026']);
    }

    public function test_the_on_loan_marker_cannot_be_changed_outside_the_loan_writers(): void
    {
        $asset = Asset::factory()->create(['tenant_id' => $this->tenant->id]);

        $this->assertFalse($asset->is_on_loan);

        try {
            $asset->update(['is_on_loan' => true]);
            $this->fail('Perubahan langsung is_on_loan seharusnya ditolak (BR-132, DD-33).');
        } catch (AssetStatusException) {
            $this->assertFalse($asset->fresh()->is_on_loan);
        }

        Asset::unlocking(['is_on_loan'], fn () => $asset->update(['is_on_loan' => true]));

        $this->assertTrue($asset->fresh()->is_on_loan);
    }

    public function test_an_asset_can_still_be_created_with_the_on_loan_marker_false(): void
    {
        $asset = Asset::factory()->create(['tenant_id' => $this->tenant->id, 'is_on_loan' => false]);

        $this->assertFalse($asset->fresh()->is_on_loan);
    }

    public function test_an_acquisition_date_may_hold_only_a_year(): void
    {
        $asset = Asset::factory()->create([
            'tenant_id' => $this->tenant->id,
            'acquired_day' => null,
            'acquired_month' => null,
            'acquired_year' => 2019,
        ]);

        $this->assertNull($asset->fresh()->acquired_month);
        $this->assertSame(2019, $asset->fresh()->acquired_year);
    }

    public function test_a_division_is_required(): void
    {
        $this->expectException(QueryException::class);

        Asset::factory()->create(['tenant_id' => $this->tenant->id, 'division_id' => null]);
    }

    public function test_brand_and_serial_number_may_be_empty(): void
    {
        $asset = Asset::factory()->create([
            'tenant_id' => $this->tenant->id,
            'brand' => null,
            'serial_number' => null,
        ])->fresh();

        $this->assertNull($asset->brand);
        $this->assertNull($asset->serial_number);
    }

    public function test_a_draft_has_no_asset_number_and_stays_out_of_the_assets_table(): void
    {
        $draft = AssetDraft::factory()->create(['tenant_id' => $this->tenant->id]);

        $this->assertFalse(Schema::hasColumn('asset_drafts', 'asset_number'));
        $this->assertSame(0, Asset::query()->count());
        $this->assertSame(['name_note' => $draft->payload['name_note']], $draft->fresh()->payload);
    }

    public function test_drafts_are_isolated_per_tenant(): void
    {
        $own = AssetDraft::factory()->create(['tenant_id' => $this->tenant->id]);
        AssetDraft::factory()->create(['tenant_id' => $this->other->id]);

        $this->assertSame([$own->id], AssetDraft::query()->pluck('id')->all());
    }
}
