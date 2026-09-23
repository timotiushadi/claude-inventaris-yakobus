<?php

namespace Tests\Feature\Support\Dashboard;

use App\Contracts\Dashboard\DashboardDataProvider;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

/**
 * Checkpoint 2.10 -- FixtureDashboardProvider (ADR-0004). Angka SY/JP/AG
 * dibuat sengaja berbeda di `database/fixtures/dashboard/`, jadi test isolasi
 * di sini langsung bermakna sejak Phase 2, bukan menunggu Group C.
 */
class FixtureDashboardProviderTest extends TestCase
{
    use RefreshDatabase;

    public function test_sy_and_jp_see_different_asset_value_summaries(): void
    {
        $sy = Tenant::factory()->create(['code' => 'SY']);
        app(TenantContext::class)->set($sy, remember: false);
        $syValue = app(DashboardDataProvider::class)->assetValueSummary();

        $jp = Tenant::factory()->create(['code' => 'JP']);
        app(TenantContext::class)->set($jp, remember: false);
        $jpValue = app(DashboardDataProvider::class)->assetValueSummary();

        $this->assertNotSame($syValue, $jpValue);
    }

    public function test_ag_returns_empty_positive_states_for_queues_that_have_nothing_pending(): void
    {
        $ag = Tenant::factory()->create(['code' => 'AG']);
        app(TenantContext::class)->set($ag, remember: false);

        $provider = app(DashboardDataProvider::class);

        $this->assertSame([], $provider->openAuditFindings());
        $this->assertSame([], $provider->pendingSignatures());
        $this->assertSame([], $provider->pendingTenantTransfers());
    }

    public function test_a_tenant_without_a_fixture_file_throws_instead_of_falling_back(): void
    {
        // Kode acak dari factory (mis. "QX") tidak punya berkas fixture --
        // tidak ada fallback ke tenant lain (ADR-0004).
        $tenant = Tenant::factory()->create();
        app(TenantContext::class)->set($tenant, remember: false);

        $this->expectException(RuntimeException::class);

        app(DashboardDataProvider::class)->assetValueSummary();
    }
}
