<?php

namespace Tests\Feature\MasterData;

use App\Contracts\MasterData\AssetUsageProvider;
use App\Exceptions\AssetUsageDataSourceException;
use App\Models\Tenant;
use App\Support\MasterData\FixtureAssetUsageProvider;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

/**
 * Checkpoint 3.1 -- provider angka pemakaian aset (keputusan K-2 dan K-3,
 * pola ADR-0004). Resolusi fail closed diuji sepola
 * DashboardDataSourceResolutionTest; isi fixture diuji terhadap
 * tests/Fixtures/asset-usage.
 */
class AssetUsageProviderTest extends TestCase
{
    use RefreshDatabase;

    public function test_missing_empty_unknown_and_domain_values_all_throw(): void
    {
        foreach ([null, '', 'bukan-nilai-sah', 'domain'] as $value) {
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

    public function test_fixture_value_resolves_to_the_fixture_provider(): void
    {
        config(['master_data.asset_usage_data_source' => 'fixture']);

        $this->assertInstanceOf(FixtureAssetUsageProvider::class, app(AssetUsageProvider::class));
    }

    /**
     * Guard ADR-0004 §Consequences, sepola DashboardDataSourceResolutionTest:
     * dibuka begitu provider domain lahir bersama tabel aset (Fase 4).
     */
    public function test_production_configuration_resolves_to_the_domain_provider(): void
    {
        $this->markTestSkipped(
            'Provider domain pemakaian aset belum ada sampai tabel aset berdiri di Fase 4 (ADR-0004, K-2). '
            .'Buka test ini begitu implementasinya lahir.'
        );
    }

    public function test_counts_follow_the_active_tenant(): void
    {
        [$paroki, $kapel] = $this->tenants();
        $provider = $this->provider();
        $context = app(TenantContext::class);

        $context->set($paroki, remember: false);
        $this->assertSame(7, $provider->countInActiveTenant('test_shared_masters', 'DIPAKAI-SY'));
        $this->assertSame(0, $provider->countInActiveTenant('test_shared_masters', 'DIPAKAI-JP'));
        $this->assertSame(['DIPAKAI-SY' => 7], $provider->countsInActiveTenant('test_shared_masters'));

        $context->set($kapel, remember: false);
        $this->assertSame(3, $provider->countInActiveTenant('test_shared_masters', 'DIPAKAI-JP'));
        $this->assertSame(0, $provider->countInActiveTenant('test_shared_masters', 'DIPAKAI-SY'));
    }

    public function test_usage_in_any_tenant_looks_beyond_the_active_tenant(): void
    {
        [$paroki] = $this->tenants();
        app(TenantContext::class)->set($paroki, remember: false);
        $provider = $this->provider();

        $this->assertTrue($provider->isUsedInAnyTenant('test_shared_masters', 'DIPAKAI-JP'));
        $this->assertFalse($provider->isUsedInAnyTenant('test_shared_masters', 'TIDAK-DIPAKAI'));
    }

    public function test_a_master_missing_from_the_tenant_fixture_throws_instead_of_reading_zero(): void
    {
        // Fixture test AG sengaja tanpa bagian test_shared_masters.
        $stasi = Tenant::factory()->create(['code' => 'AG']);
        app(TenantContext::class)->set($stasi, remember: false);

        $this->expectException(RuntimeException::class);

        $this->provider()->countInActiveTenant('test_shared_masters', 'DIPAKAI-SY');
    }

    public function test_a_tenant_without_a_fixture_file_throws(): void
    {
        $unknown = Tenant::factory()->create(['code' => 'ZZ']);
        app(TenantContext::class)->set($unknown, remember: false);

        $this->expectException(RuntimeException::class);

        $this->provider()->countsInActiveTenant('test_shared_masters');
    }

    public function test_development_fixtures_exist_for_every_real_tenant(): void
    {
        foreach (['SY', 'JP', 'AG'] as $code) {
            $this->assertIsArray(require database_path("fixtures/asset-usage/{$code}.php"));
        }
    }

    /**
     * @return array{0: Tenant, 1: Tenant}
     */
    private function tenants(): array
    {
        return [
            Tenant::factory()->create(['code' => 'SY']),
            Tenant::factory()->create(['code' => 'JP']),
        ];
    }

    private function provider(): FixtureAssetUsageProvider
    {
        config(['master_data.asset_usage_fixture_path' => base_path('tests/Fixtures/asset-usage')]);

        return app(FixtureAssetUsageProvider::class);
    }
}
