<?php

namespace Tests\Feature\MasterData;

use App\Contracts\MasterData\AssetUsageProvider;
use App\Enums\AcquisitionSource;
use App\Exceptions\AssetUsageDataSourceException;
use App\Exceptions\MasterDataDeletionException;
use App\Exceptions\TenantContextMissingException;
use App\Models\AssetCustomFieldValue;
use App\Models\AssetLoan;
use App\Models\AssetNumberCounter;
use App\Models\AssetStatusHistory;
use App\Models\AssetTransfer;
use App\Models\CategoryCustomField;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\IsMasterData;
use App\Models\Donor;
use App\Models\MasterCategory;
use App\Models\MasterConsumableKeyword;
use App\Models\MasterStatus;
use App\Models\MasterUnit;
use App\Models\Partner;
use App\Models\Tenant;
use App\Support\MasterData\EloquentAssetUsageProvider;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\Concerns\BuildsUsageWorld;
use Tests\TestCase;

/**
 * Checkpoint 4.5c -- provider angka pemakaian master oleh aset sungguhan
 * (keputusan K-2/K-3, pola ADR-0004), menggantikan fixture Fase 3. Resolusi
 * fail closed diuji sepola DashboardDataSourceResolutionTest; isinya diuji
 * dengan aset, komponen, dan penghitung nomor dari factory.
 */
class AssetUsageProviderTest extends TestCase
{
    use BuildsUsageWorld, RefreshDatabase;

    private Tenant $sy;

    private Tenant $jp;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sy = Tenant::factory()->create(['code' => 'SY']);
        $this->jp = Tenant::factory()->create(['code' => 'JP']);
        $this->activate($this->sy);
    }

    public function test_missing_empty_unknown_and_retired_fixture_values_all_throw(): void
    {
        foreach ([null, '', 'bukan-nilai-sah', 'fixture'] as $value) {
            config(['master_data.asset_usage_data_source' => $value]);
            $this->app->forgetScopedInstances();

            try {
                app(AssetUsageProvider::class);
                $this->fail('Nilai '.var_export($value, true).' seharusnya melempar.');
            } catch (AssetUsageDataSourceException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_domain_value_resolves_to_the_eloquent_provider(): void
    {
        config(['master_data.asset_usage_data_source' => 'domain']);
        $this->app->forgetScopedInstances();

        $this->assertInstanceOf(EloquentAssetUsageProvider::class, app(AssetUsageProvider::class));
    }

    /**
     * Guard ADR-0004 §Consequences, sepola DashboardDataSourceResolutionTest:
     * konfigurasi bawaan test (phpunit.xml) sama dengan konfigurasi produksi.
     */
    public function test_production_configuration_resolves_to_the_domain_provider(): void
    {
        $this->assertSame('domain', config('master_data.asset_usage_data_source'));
        $this->assertInstanceOf(EloquentAssetUsageProvider::class, app(AssetUsageProvider::class));
    }

    public function test_a_master_that_is_not_registered_throws_instead_of_reading_zero(): void
    {
        foreach ([
            fn () => $this->provider()->countsInActiveTenant('tabel_tak_terdaftar'),
            fn () => $this->provider()->countInActiveTenant('tabel_tak_terdaftar', 'id-apa-saja'),
            fn () => $this->provider()->isUsedInAnyTenant('tabel_tak_terdaftar', 'id-apa-saja'),
        ] as $call) {
            try {
                $call();
                $this->fail('Master yang tidak terdaftar seharusnya melempar.');
            } catch (LogicException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /**
     * Penjaga S-4: master baru yang lupa didaftarkan di sources() akan melempar
     * LogicException, jadi test ini gagal sebelum layar masternya rusak. Daftar
     * model dibaca dari direktori app/Models, bukan ditulis tangan.
     */
    public function test_every_master_model_is_registered_in_the_usage_provider(): void
    {
        $checked = [];

        foreach (glob(app_path('Models/*.php')) as $file) {
            $class = 'App\\Models\\'.basename($file, '.php');

            if (! in_array(IsMasterData::class, class_uses_recursive($class), true)) {
                continue;
            }

            $model = new $class;
            $table = $model->getTable();

            // Kata kunci konsumabel menimpa isUsedByAssets() = false (aset tidak
            // menyimpan rujukan ke kata kunci), jadi sengaja tidak ditanyakan.
            if ($class === MasterConsumableKeyword::class) {
                continue;
            }

            try {
                if (in_array(BelongsToTenant::class, class_uses_recursive($class), true)) {
                    $this->provider()->countsInActiveTenant($table);
                } else {
                    $this->provider()->isUsedInAnyTenant($table, 'id-apa-saja');
                }
            } catch (LogicException $e) {
                $this->fail("Master [{$class}] (tabel {$table}) belum terdaftar di EloquentAssetUsageProvider::sources(): {$e->getMessage()}");
            }

            $checked[] = $table;
        }

        // Pagar agar penelusuran direktori tidak diam-diam kosong.
        $this->assertGreaterThanOrEqual(12, count($checked));
    }

    public function test_masters_without_a_user_table_yet_answer_an_explicit_zero(): void
    {
        // Jenis Pekerjaan sudah punya pemakai sejak 6.3a (asset_maintenances); Alasan Pemindahan tetap nol eksplisit.
        foreach (['master_transfer_reasons'] as $table) {
            $this->assertSame([], $this->provider()->countsInActiveTenant($table));
            $this->assertSame(0, $this->provider()->countInActiveTenant($table, 'id-apa-saja'));
            $this->assertFalse($this->provider()->isUsedInAnyTenant($table, 'id-apa-saja'));
        }
    }

    public function test_an_open_loan_counts_for_the_borrower_and_blocks_discarding_it(): void
    {
        $loan = AssetLoan::factory()->create(['asset_id' => $this->assetOf($this->sy)->id]);
        $borrower = $loan->borrower;

        $this->assertSame([$borrower->id => 1], $this->provider()->countsInActiveTenant('borrowers'));
        $this->assertSame(1, $this->provider()->countInActiveTenant('borrowers', $borrower->id));
        $this->assertTrue($this->provider()->isUsedInAnyTenant('borrowers', $borrower->id));
        $this->assertTrue($borrower->isInUse());

        $this->expectException(MasterDataDeletionException::class);

        $borrower->discard();
    }

    public function test_a_returned_loan_no_longer_holds_the_borrower(): void
    {
        $loan = AssetLoan::factory()->returned()->create(['asset_id' => $this->assetOf($this->sy)->id]);
        $borrower = $loan->borrower;

        $this->assertSame([], $this->provider()->countsInActiveTenant('borrowers'));
        $this->assertSame(0, $this->provider()->countInActiveTenant('borrowers', $borrower->id));
        $this->assertFalse($this->provider()->isUsedInAnyTenant('borrowers', $borrower->id));

        $borrower->discard();

        $this->assertTrue($borrower->fresh()->trashed());
        $this->assertSame(1, AssetLoan::query()->count(), 'riwayat peminjaman tetap utuh');
    }

    public function test_the_borrower_count_is_the_number_of_open_loans_only(): void
    {
        $first = AssetLoan::factory()->create(['asset_id' => $this->assetOf($this->sy)->id]);
        $borrower = $first->borrower;
        AssetLoan::factory()->create(['asset_id' => $this->assetOf($this->sy)->id, 'borrower_id' => $borrower->id]);

        $this->assertSame([$borrower->id => 2], $this->provider()->countsInActiveTenant('borrowers'));
        $this->assertSame(2, $this->provider()->countInActiveTenant('borrowers', $borrower->id));

        $other = AssetLoan::factory()->create(['asset_id' => $this->assetOf($this->sy)->id]);
        AssetLoan::factory()->returned()->create(['asset_id' => $this->assetOf($this->sy)->id, 'borrower_id' => $other->borrower_id]);

        $this->assertSame(1, $this->provider()->countInActiveTenant('borrowers', $other->borrower_id));
    }

    public function test_borrower_counts_never_include_another_tenant(): void
    {
        $foreign = AssetLoan::factory()->create(['asset_id' => $this->assetOf($this->jp)->id]);
        $own = AssetLoan::factory()->create(['asset_id' => $this->assetOf($this->sy)->id]);

        $this->assertSame([$own->borrower_id => 1], $this->provider()->countsInActiveTenant('borrowers'));
        $this->assertSame(0, $this->provider()->countInActiveTenant('borrowers', $foreign->borrower_id));
    }

    public function test_transfer_reasons_used_only_by_transfer_history_count_zero(): void
    {
        // Nol eksplisit yang sah (G-73): pemakainya hanya riwayat asset_transfers.
        $transfer = AssetTransfer::factory()->create(['asset_id' => $this->assetOf($this->sy)->id]);

        $this->assertSame([], $this->provider()->countsInActiveTenant('master_transfer_reasons'));
        $this->assertSame(0, $this->provider()->countInActiveTenant('master_transfer_reasons', $transfer->master_transfer_reason_id));
        $this->assertFalse($this->provider()->isUsedInAnyTenant('master_transfer_reasons', $transfer->master_transfer_reason_id));
    }

    public function test_active_tenant_counts_throw_without_an_active_tenant_but_the_any_tenant_check_does_not(): void
    {
        $division = $this->assetOf($this->sy)->division;
        app(TenantContext::class)->forget(remember: false);

        foreach (['divisions', 'borrowers'] as $table) {
            try {
                $this->provider()->countsInActiveTenant($table);
                $this->fail('Angka tenant aktif tanpa tenant aktif seharusnya melempar.');
            } catch (TenantContextMissingException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->expectException(TenantContextMissingException::class);
        $this->provider()->countInActiveTenant('divisions', $division->id);
    }

    public function test_the_any_tenant_check_answers_without_an_active_tenant(): void
    {
        $asset = $this->assetOf($this->sy);
        app(TenantContext::class)->forget(remember: false);

        $this->assertTrue($this->provider()->isUsedInAnyTenant('master_statuses', $asset->master_status_id));
        $this->assertFalse($this->provider()->isUsedInAnyTenant('master_statuses', MasterStatus::factory()->create()->id));
    }

    public function test_divisions_are_counted_per_division_in_the_active_tenant(): void
    {
        $first = $this->assetOf($this->sy);
        $this->assetOf($this->sy, null, ['division_id' => $first->division_id]);
        $other = $this->assetOf($this->sy);

        $counts = $this->provider()->countsInActiveTenant('divisions');

        $this->assertSame([$first->division_id => 2, $other->division_id => 1], $counts);
        $this->assertSame(2, $this->provider()->countInActiveTenant('divisions', $first->division_id));
        $this->assertSame(0, $this->provider()->countInActiveTenant('divisions', 'id-lain'));
    }

    public function test_statuses_count_assets_only_but_hold_when_a_component_uses_them(): void
    {
        $status = MasterStatus::factory()->create();
        $asset = $this->assetOf($this->sy, null, ['master_status_id' => $status->id]);
        $heldByComponent = MasterStatus::factory()->create();
        $this->componentOn($asset, null, $heldByComponent);

        $counts = $this->provider()->countsInActiveTenant('master_statuses');

        $this->assertSame(1, $counts[$status->id]);
        $this->assertArrayNotHasKey($heldByComponent->id, $counts);
        $this->assertTrue($this->provider()->isUsedInAnyTenant('master_statuses', $heldByComponent->id));
    }

    public function test_status_history_does_not_count_as_usage(): void
    {
        $asset = $this->assetOf($this->sy);
        $old = MasterStatus::factory()->create();
        AssetStatusHistory::factory()->create([
            'asset_id' => $asset->id,
            'from_status_id' => $old->id,
            'to_status_id' => $asset->master_status_id,
        ]);

        $this->assertFalse($this->provider()->isUsedInAnyTenant('master_statuses', $old->id));
        $this->assertArrayNotHasKey($old->id, $this->provider()->countsInActiveTenant('master_statuses'));
    }

    public function test_a_status_used_by_a_component_in_another_tenant_holds_without_showing_its_number(): void
    {
        $status = MasterStatus::factory()->create();
        $this->componentOn($this->assetOf($this->jp), null, $status);

        $this->assertTrue($this->provider()->isUsedInAnyTenant('master_statuses', $status->id));
        $this->assertSame(0, $this->provider()->countInActiveTenant('master_statuses', $status->id));
        $this->assertSame([], array_intersect_key($this->provider()->countsInActiveTenant('master_statuses'), [$status->id => 1]));
    }

    public function test_units_count_assets_whose_category_uses_them_and_assets_with_a_component_in_that_unit(): void
    {
        $unit = MasterUnit::factory()->create();
        $parent = MasterCategory::factory()->create(['master_unit_id' => $unit->id]);
        $inheriting = $this->subcategory($parent);
        $ownUnit = MasterUnit::factory()->create();
        $overriding = MasterCategory::factory()->sub($parent)->create(['master_unit_id' => $ownUnit->id]);

        $this->assetOf($this->sy, $this->itemIn($this->sy, $inheriting));
        $this->assetOf($this->sy, $this->itemIn($this->sy, $inheriting));
        $this->assetOf($this->sy, $this->itemIn($this->sy, $overriding));

        $counts = $this->provider()->countsInActiveTenant('master_units');

        $this->assertSame(2, $counts[$unit->id]);
        $this->assertSame(1, $counts[$ownUnit->id]);
        $this->assertSame(2, $this->provider()->countInActiveTenant('master_units', $unit->id));
    }

    public function test_units_count_a_component_unit_once_per_asset_and_never_twice_with_the_category_unit(): void
    {
        $spare = MasterUnit::factory()->create();
        $parent = MasterCategory::factory()->create();
        $sub = $this->subcategory($parent);
        $item = $this->itemIn($this->sy, $sub);
        $assetA = $this->assetOf($this->sy, $item);
        $assetB = $this->assetOf($this->sy, $item);

        // Aset A: dua komponen bersatuan sama dihitung satu aset.
        $this->componentOn($assetA, $spare);
        $this->componentOn($assetA, $spare);
        // Aset B: komponen bersatuan sama dengan satuan kategorinya -- asetnya
        // sudah terhitung lewat kategori, tidak dihitung dua kali.
        $this->componentOn($assetB, $parent->unit);

        $counts = $this->provider()->countsInActiveTenant('master_units');

        $this->assertSame(1, $counts[$spare->id]);
        $this->assertSame(2, $counts[$parent->master_unit_id]);
    }

    public function test_a_unit_used_by_a_component_in_another_tenant_holds_but_shows_zero_here(): void
    {
        $unit = MasterUnit::factory()->create();
        $this->componentOn($this->assetOf($this->jp), $unit);
        $this->assetOf($this->sy);

        $this->assertTrue($this->provider()->isUsedInAnyTenant('master_units', $unit->id));
        $this->assertSame(0, $this->provider()->countInActiveTenant('master_units', $unit->id));
        $this->assertArrayNotHasKey($unit->id, $this->provider()->countsInActiveTenant('master_units'));
    }

    public function test_units_ignore_assets_of_other_tenants(): void
    {
        $parent = MasterCategory::factory()->create();
        $this->assetOf($this->jp, $this->itemIn($this->jp, $this->subcategory($parent)));

        $this->assertArrayNotHasKey((string) $parent->master_unit_id, $this->provider()->countsInActiveTenant('master_units'));
    }

    public function test_parent_and_sub_categories_are_counted_through_assets_and_items(): void
    {
        $parent = MasterCategory::factory()->create();
        $busy = $this->subcategory($parent);
        $quiet = $this->subcategory($parent);
        $item = $this->itemIn($this->sy, $busy);
        $this->assetOf($this->sy, $item);
        $this->assetOf($this->sy, $item);

        $counts = $this->provider()->countsInActiveTenant('master_categories');

        $this->assertSame(2, $counts[$parent->id]);
        $this->assertSame(2, $counts[$busy->id]);
        $this->assertArrayNotHasKey($quiet->id, $counts);
        $this->assertSame(2, $this->provider()->countInActiveTenant('master_categories', $busy->id));
    }

    public function test_a_shared_category_used_by_another_tenant_holds_here_but_shows_zero(): void
    {
        $parent = MasterCategory::factory()->create();
        $sub = $this->subcategory($parent);
        $this->assetOf($this->jp, $this->itemIn($this->jp, $sub));

        foreach ([$parent, $sub] as $category) {
            $this->assertTrue($this->provider()->isUsedInAnyTenant('master_categories', $category->id));
            $this->assertSame(0, $this->provider()->countInActiveTenant('master_categories', $category->id));
        }

        $this->assertSame([], $this->provider()->countsInActiveTenant('master_categories'));
    }

    public function test_an_issued_number_counter_holds_a_parent_category_without_adding_to_the_screen_count(): void
    {
        $parent = MasterCategory::factory()->create();
        AssetNumberCounter::query()->forceCreate(['tenant_id' => $this->jp->id, 'master_category_id' => $parent->id, 'last_number' => 1]);

        $this->assertTrue($this->provider()->isUsedInAnyTenant('master_categories', $parent->id));
        $this->assertSame(0, $this->provider()->countInActiveTenant('master_categories', $parent->id));
    }

    public function test_items_are_counted_by_the_asset_item_id(): void
    {
        $item = $this->itemIn($this->sy);
        $this->assetOf($this->sy, $item);
        $unused = $this->itemIn($this->sy);

        $counts = $this->provider()->countsInActiveTenant('master_items');

        $this->assertSame([$item->id => 1], $counts);
        $this->assertFalse($this->provider()->isUsedInAnyTenant('master_items', $unused->id));
    }

    public function test_custom_fields_are_counted_by_asset_values_and_held_in_any_tenant(): void
    {
        $field = CategoryCustomField::factory()->create();
        AssetCustomFieldValue::factory()->create(['asset_id' => $this->assetOf($this->sy)->id, 'category_custom_field_id' => $field->id]);
        AssetCustomFieldValue::factory()->create(['asset_id' => $this->assetOf($this->sy)->id, 'category_custom_field_id' => $field->id]);

        $other = CategoryCustomField::factory()->create();
        AssetCustomFieldValue::factory()->create(['asset_id' => $this->assetOf($this->jp)->id, 'category_custom_field_id' => $other->id]);

        $counts = $this->provider()->countsInActiveTenant('category_custom_fields');

        $this->assertSame([$field->id => 2], $counts);
        $this->assertTrue($this->provider()->isUsedInAnyTenant('category_custom_fields', $other->id));
        $this->assertFalse($this->provider()->isUsedInAnyTenant('category_custom_fields', CategoryCustomField::factory()->create()->id));
    }

    public function test_rooms_count_assets_and_a_main_location_counts_its_rooms(): void
    {
        $first = $this->assetOf($this->sy);
        $this->assetOf($this->sy, null, ['location_id' => $first->location_id]);
        $second = $this->assetOf($this->sy);

        $counts = $this->provider()->countsInActiveTenant('locations');

        $this->assertSame(2, $counts[$first->location_id]);
        $this->assertSame(1, $counts[$second->location_id]);
        $this->assertSame(2, $counts[$first->location->parent_id]);
        $this->assertSame(1, $counts[$second->location->parent_id]);
        $this->assertTrue($this->provider()->isUsedInAnyTenant('locations', $first->location->parent_id));
    }

    public function test_partners_and_donors_are_shared_and_hold_across_tenants(): void
    {
        $partner = Partner::factory()->create();
        $donor = Donor::factory()->create();
        $this->assetOf($this->jp, null, ['mitra_id' => $partner->id]);
        $this->assetOf($this->jp, null, ['donor_id' => $donor->id, 'acquisition_source' => AcquisitionSource::Donasi->value]);

        $this->assertTrue($this->provider()->isUsedInAnyTenant('partners', $partner->id));
        $this->assertTrue($this->provider()->isUsedInAnyTenant('donors', $donor->id));
        $this->assertSame([], $this->provider()->countsInActiveTenant('partners'));
        $this->assertSame([], $this->provider()->countsInActiveTenant('donors'));

        $this->assetOf($this->sy, null, ['mitra_id' => $partner->id]);
        $this->assetOf($this->sy, null, ['donor_id' => $donor->id, 'acquisition_source' => AcquisitionSource::Donasi->value]);

        $this->assertSame([$partner->id => 1], $this->provider()->countsInActiveTenant('partners'));
        $this->assertSame([$donor->id => 1], $this->provider()->countsInActiveTenant('donors'));
    }

    public function test_an_unused_row_is_not_used_in_any_tenant(): void
    {
        $this->assetOf($this->sy);

        foreach (['master_units' => MasterUnit::factory(), 'master_statuses' => MasterStatus::factory(), 'partners' => Partner::factory(), 'donors' => Donor::factory()] as $table => $factory) {
            $this->assertFalse($this->provider()->isUsedInAnyTenant($table, $factory->create()->id), $table);
        }
    }

    public function test_the_any_tenant_check_costs_one_query_per_path_regardless_of_asset_count(): void
    {
        $status = MasterStatus::factory()->create();

        $first = $this->assetOf($this->sy, null, ['master_status_id' => $status->id]);
        $few = $this->queriesFor(fn () => $this->provider()->isUsedInAnyTenant('master_statuses', $status->id));

        foreach (range(1, 20) as $ignored) {
            $this->siblingOf($first);
        }

        $many = $this->queriesFor(fn () => $this->provider()->isUsedInAnyTenant('master_statuses', $status->id));

        $this->assertSame($few, $many);
    }

    private function activate(Tenant $tenant): void
    {
        app(TenantContext::class)->set($tenant, remember: false);
    }

    private function provider(): AssetUsageProvider
    {
        return app(AssetUsageProvider::class);
    }

    private function queriesFor(callable $callback): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $callback();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }
}
