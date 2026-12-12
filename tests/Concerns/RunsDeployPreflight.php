<?php

namespace Tests\Concerns;

use App\Support\Deploy\DatabaseServerProbe;
use App\Support\Deploy\PhpRuntime;
use App\Support\Deploy\PreflightFactsGatherer;
use App\Support\Deploy\SampleDataProbe;
use App\Support\Deploy\ServerFacts;
use Illuminate\Support\Facades\Artisan;
use Tests\Support\FakeSampleDataProbe;
use Tests\Support\FakeServerProbe;
use Throwable;

/**
 * Perkakas test `deploy:preflight` (jalur D, D.3): konfigurasi aplikasi yang benar untuk staging, penggantian
 * pembaca server dan PHP, dan penjalan perintah yang mengurai keluarannya menjadi status per butir.
 */
trait RunsDeployPreflight
{
    protected const PREFLIGHT_URL = 'https://staging.example.test';

    /**
     * Pasang konfigurasi yang LULUS semua butir konfigurasi (6a-6d, 7, 9, 11-14) untuk lingkungan `$environment`,
     * tanpa bergantung pada `.env` mesin. Koneksi bawaan diset `mysql` hanya sebagai nama (tidak ada koneksi yang
     * dibuka bila pembaca server diganti).
     */
    protected function configureDeployment(string $environment = 'staging'): void
    {
        config([
            'database.default' => 'mysql',
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'app.debug' => false,
            'app.env' => $environment,
            'app.url' => self::PREFLIGHT_URL,
            'inertia.ssr.enabled' => false,
            'inventory.demo_accounts.enabled' => false,
            'session.secure' => true,
            'logging.default' => 'daily',
            'logging.channels.daily.level' => 'info',
            'dashboard.data_source' => 'fixture',
            'dashboard.task_data_source' => 'fixture',
            'master_data.asset_usage_data_source' => 'domain',
            'master_data.donor_visibility_data_source' => 'fixture',
            'inventory.maintenance_photo_disk' => 'local',
            'inventory.purchase_order_disk' => 'local',
            'inventory.vendor_photo_disk' => 'local',
        ]);
        $this->forgetDataSources();
        // Butir 15 (D.4c) hanya membaca tabel bila menuju production; bawaan test = produksi bersih tanpa basis data nyata.
        $this->useSampleData(new FakeSampleDataProbe);
    }

    protected function useSampleData(SampleDataProbe $probe): void
    {
        $this->app->instance(SampleDataProbe::class, $probe);
    }

    /** Buang provider yang sudah terbentuk, supaya konfigurasi sumber data yang baru benar-benar dibaca lagi. */
    protected function forgetDataSources(): void
    {
        $this->app->forgetScopedInstances();

        foreach (PreflightFactsGatherer::DATA_SOURCE_CONTRACTS as $contract) {
            $this->app->forgetInstance($contract);
        }
    }

    protected function useServer(ServerFacts|Throwable $server): void
    {
        $this->app->instance(DatabaseServerProbe::class, new FakeServerProbe($server));
    }

    protected function usePhp(PhpRuntime $php): void
    {
        $this->app->instance(PhpRuntime::class, $php);
    }

    /**
     * @param  array<string, string>  $options  menggantikan --expect-env dan --expect-url
     * @return array{exit: int, output: string, status: array<string, string>, failed: list<string>}
     */
    protected function runPreflight(array $options = []): array
    {
        $exit = Artisan::call('deploy:preflight', $options + [
            '--expect-env' => (string) config('app.env'),
            '--expect-url' => self::PREFLIGHT_URL,
        ]);
        $output = Artisan::output();

        $status = [];

        foreach (preg_split('/\R/', $output) ?: [] as $line) {
            if (preg_match('/^\[(OK|GAGAL|PERINGATAN|DILEWATI|INFO)\] (\S+) /', $line, $match) === 1) {
                $status[$match[2]] = $match[1];
            }
        }

        // Kunci numerik ("1") dijadikan int oleh PHP; dikembalikan ke string supaya perbandingan ketat tidak salah.
        $failed = array_map('strval', array_keys(array_filter($status, fn (string $value): bool => $value === 'GAGAL')));

        return ['exit' => $exit, 'output' => $output, 'status' => $status, 'failed' => array_values($failed)];
    }
}
