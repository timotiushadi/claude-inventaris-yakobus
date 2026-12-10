<?php

namespace Tests\Feature\Deploy;

use Dotenv\Dotenv;
use Tests\TestCase;

/**
 * Jalur D, checkpoint D.4b (G-363), E1-E2: templat `.env` produksi memuat nilai yang diputuskan pemilik dan memakai
 * kunci yang SAMA PERSIS dengan templat staging (kunci yang hanya ada di satu templat berarti satu server memakai
 * nilai bawaan tanpa disadari). Isi rahasia dijaga pemindai W10 (E3, `DeployWorkflowGuardTest`).
 */
class EnvTemplateTest extends TestCase
{
    /**
     * @return array<string, string|null>
     */
    private function template(string $name): array
    {
        return Dotenv::parse((string) file_get_contents(base_path("docs/deploy/{$name}")));
    }

    public function test_e1_the_production_template_holds_exactly_the_decided_values(): void
    {
        $production = $this->template('env.production.example');

        $expected = [
            'APP_ENV' => 'production',
            'APP_DEBUG' => 'false',
            'APP_URL' => 'https://aset.parokisaya.com',
            'APP_KEY' => '',
            'DB_CONNECTION' => 'mysql',
            'DB_DATABASE' => '',
            'DB_USERNAME' => '',
            'DB_PASSWORD' => '',
            'GEMINI_API_KEY' => '',
            'LOG_LEVEL' => 'info',
            'SESSION_SECURE_COOKIE' => 'true',
            'PORTAL_SECURE_COOKIE' => 'true',
            'INVENTORY_DEMO_ACCOUNTS' => 'false',
            'SEARCH_INDEXING_ENABLED' => 'false',
            'INERTIA_SSR_ENABLED' => 'false',
            'MAIL_MAILER' => 'log',
            'DASHBOARD_DATA_SOURCE' => 'fixture',
            'TASK_DATA_SOURCE' => 'fixture',
            'ASSET_USAGE_DATA_SOURCE' => 'domain',
            'DONOR_VISIBILITY_DATA_SOURCE' => 'fixture',
        ];

        foreach ($expected as $key => $value) {
            $this->assertArrayHasKey($key, $production);
            $this->assertSame($value, $production[$key], $key);
        }

        foreach ($production as $key => $value) {
            if (str_ends_with($key, '_DISK')) {
                $this->assertNotSame('public', $value, $key);
            }
        }
    }

    public function test_e2_both_server_templates_declare_the_same_keys(): void
    {
        $production = array_keys($this->template('env.production.example'));
        $staging = array_keys($this->template('env.staging.example'));
        sort($production);
        sort($staging);

        $this->assertGreaterThanOrEqual(30, count($staging), 'templat tidak terbaca (sama karena sama-sama kosong)');
        $this->assertSame($staging, $production);
    }
}
