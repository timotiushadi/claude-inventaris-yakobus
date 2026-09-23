<?php

namespace Tests\Feature\Support\Dashboard;

use App\Contracts\Dashboard\DashboardDataProvider;
use App\Exceptions\DashboardDataSourceException;
use App\Support\Dashboard\FixtureDashboardProvider;
use Tests\TestCase;

/**
 * Checkpoint 2.10 -- resolusi DashboardDataProvider dari DASHBOARD_DATA_SOURCE
 * (ADR-0004 "Fixture Provider Boundary"). Fail closed diuji di ketiga cabang
 * gagal; tidak ada fallback diam-diam ke fixture maupun ke provider kosong.
 */
class DashboardDataSourceResolutionTest extends TestCase
{
    public function test_missing_value_throws(): void
    {
        config(['dashboard.data_source' => null]);

        $this->expectException(DashboardDataSourceException::class);

        app(DashboardDataProvider::class);
    }

    public function test_empty_string_value_throws(): void
    {
        config(['dashboard.data_source' => '']);

        $this->expectException(DashboardDataSourceException::class);

        app(DashboardDataProvider::class);
    }

    public function test_unknown_value_throws(): void
    {
        config(['dashboard.data_source' => 'bukan-nilai-sah']);

        $this->expectException(DashboardDataSourceException::class);

        app(DashboardDataProvider::class);
    }

    public function test_domain_value_throws_because_no_domain_provider_exists_yet(): void
    {
        config(['dashboard.data_source' => 'domain']);

        $this->expectException(DashboardDataSourceException::class);

        app(DashboardDataProvider::class);
    }

    public function test_fixture_value_resolves_to_the_fixture_provider(): void
    {
        config(['dashboard.data_source' => 'fixture']);

        $provider = app(DashboardDataProvider::class);

        $this->assertInstanceOf(FixtureDashboardProvider::class, $provider);
    }

    /**
     * Guard ADR-0004 §Consequences: konfigurasi produksi harus resolve ke
     * domain provider, tidak pernah diam-diam tertinggal di fixture "karena
     * sudah jalan, tidak diganti". Skip disengaja -- DomainDashboardProvider
     * belum ada sampai Group C berdiri; buka test ini begitu implementasi
     * domain provider lahir, dan ganti isinya untuk memeriksa binding
     * `dashboard.data_source=domain` benar-benar menghasilkan instance itu.
     */
    public function test_production_configuration_resolves_to_the_domain_provider(): void
    {
        $this->markTestSkipped(
            'DomainDashboardProvider belum ada sampai Group C berdiri (ADR-0004). '
            .'Buka test ini begitu implementasi domain provider lahir.'
        );
    }
}
