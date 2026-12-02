<?php

namespace Tests\Feature\Users;

use App\Exceptions\InitialAccountException;
use App\Support\Users\InitialAccountProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsInitialAccounts;
use Tests\TestCase;

/**
 * Dua pintu `users:staging-accounts` (jalur D, checkpoint D.2, G-356 Q3; katalog T18 sampai T20): flag
 * `inventory.demo_accounts.enabled` berupa boolean ASLI `true` DAN `APP_ENV` staging atau local. Pintu ditutup
 * SEBELUM kata sandi diminta, dan penulisnya (`InitialAccountProvisioner`) memeriksanya sekali lagi.
 */
class StagingAccountsGateTest extends TestCase
{
    use BuildsInitialAccounts, RefreshDatabase;

    private const ENV_KEY = 'INVENTORY_DEMO_ACCOUNTS';

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareAccountWorld();
    }

    /**
     * @return array{0: int, 1: string, 2: object}
     */
    private function runStagingCommand(): array
    {
        // Kata sandi KUAT: lolos aturan lingkungan mana pun, jadi satu-satunya alasan penolakan adalah pintu
        // (sandi lemah akan ditolak aturan produksi dan menyamarkan pintu yang jebol).
        $stub = $this->stubStdin($this->strongPassword()."\n");
        [$exit, $output] = $this->runCommand('users:staging-accounts', ['--password-stdin' => true]);

        return [$exit, $output, $stub];
    }

    public function test_t18_a_disabled_flag_in_staging_refuses_before_asking_for_a_password(): void
    {
        $this->useEnvironment('staging');
        config(['inventory.demo_accounts.enabled' => false]);

        [$exit, $output, $stub] = $this->runStagingCommand();

        $this->assertSame(1, $exit);
        $this->assertSame(0, $stub->stdinReads, 'Pintu ditutup sebelum kata sandi dibaca.');
        $this->assertSame(['users' => 0, 'roles' => 0, 'events' => 0], $this->accountCounts());
        $this->assertStringContainsString('INVENTORY_DEMO_ACCOUNTS', $output);
    }

    public function test_t19a_an_enabled_flag_in_production_is_refused(): void
    {
        $this->useEnvironment('production');
        config(['inventory.demo_accounts.enabled' => true]);

        [$exit] = $this->runStagingCommand();

        $this->assertSame(1, $exit);
        $this->assertSame(['users' => 0, 'roles' => 0, 'events' => 0], $this->accountCounts());
    }

    public function test_t19b_an_enabled_flag_in_the_testing_environment_is_refused(): void
    {
        $this->assertSame('testing', app()->environment(), 'Prasyarat: lingkungan test adalah testing.');
        config(['inventory.demo_accounts.enabled' => true]);

        [$exit] = $this->runStagingCommand();

        $this->assertSame(1, $exit);
        $this->assertSame(['users' => 0, 'roles' => 0, 'events' => 0], $this->accountCounts());
    }

    public function test_t19c_the_writer_refuses_too_so_a_caller_cannot_skip_the_command_gate(): void
    {
        $this->useEnvironment('production');
        config(['inventory.demo_accounts.enabled' => true]);

        try {
            app(InitialAccountProvisioner::class)->provisionStagingAccounts($this->strongPassword(), false);
            $this->fail('Penulis harus menolak di luar staging dan local.');
        } catch (InitialAccountException $e) {
            $this->assertSame(InitialAccountException::REASON_DEMO_DISABLED, $e->reason);
        }

        $this->assertSame(['users' => 0, 'roles' => 0, 'events' => 0], $this->accountCounts());
    }

    public function test_t19d_local_and_staging_are_the_only_environments_that_pass_the_gate(): void
    {
        config(['inventory.demo_accounts.enabled' => true]);
        $verdicts = [];

        foreach (['production', 'testing', 'staging', 'local', 'Staging', 'stagin'] as $environment) {
            $this->useEnvironment($environment);
            $verdicts[$environment] = InitialAccountProvisioner::demoAccountsAllowed();
        }

        $this->assertSame(
            ['production' => false, 'testing' => false, 'staging' => true, 'local' => true, 'Staging' => false, 'stagin' => false],
            $verdicts,
        );
    }

    public function test_t19e_the_env_option_cannot_bypass_the_gate(): void
    {
        // `--env=staging` mengubah lingkungan aplikasi (`app()->environment()`) tetapi TIDAK `config('app.env')`,
        // yang tetap `production` di server produksi.
        $this->app['env'] = 'staging';
        config(['app.env' => 'production', 'inventory.demo_accounts.enabled' => true]);

        [$exit, $output, $stub] = $this->runStagingCommand();

        $this->assertSame(1, $exit);
        $this->assertSame(0, $stub->stdinReads, 'Pintu ditutup sebelum kata sandi dibaca.');
        $this->assertSame(['users' => 0, 'roles' => 0, 'events' => 0], $this->accountCounts());
        $this->assertStringContainsString('INVENTORY_DEMO_ACCOUNTS', $output);

        try {
            app(InitialAccountProvisioner::class)->provisionStagingAccounts($this->strongPassword(), false);
            $this->fail('Penulis harus menolak walau app()->environment() mengaku staging.');
        } catch (InitialAccountException $e) {
            $this->assertSame(InitialAccountException::REASON_DEMO_DISABLED, $e->reason);
        }

        // Pintu memakai KEDUA sumber sekaligus (dan): hanya pasangan yang sama-sama staging atau local yang lolos.
        $verdicts = [];

        foreach ([['staging', 'production'], ['production', 'staging'], ['staging', 'staging'], ['local', 'local'], ['staging', 'local']] as [$application, $configured]) {
            $this->app['env'] = $application;
            config(['app.env' => $configured]);
            $verdicts["{$application}/{$configured}"] = InitialAccountProvisioner::demoAccountsAllowed();
        }

        $this->assertSame(
            ['staging/production' => false, 'production/staging' => false, 'staging/staging' => true, 'local/local' => true, 'staging/local' => true],
            $verdicts,
        );
    }

    public function test_t20a_only_a_real_boolean_true_in_config_opens_the_gate(): void
    {
        $this->useEnvironment('staging');

        foreach (['1', 'yes', 'TRUE ', 'true', 1, 'on'] as $value) {
            config(['inventory.demo_accounts.enabled' => $value]);

            [$exit] = $this->runStagingCommand();

            $this->assertSame(1, $exit, 'Nilai '.var_export($value, true).' bukan boolean true.');
        }

        $this->assertSame(['users' => 0, 'roles' => 0, 'events' => 0], $this->accountCounts());
    }

    public function test_t20b_the_config_file_reads_the_environment_flag_strictly(): void
    {
        // Berkas config dimuat ulang dengan nilai env yang dipasang test (bukan hasil cache boot).
        $expected = ['true' => true, 'TRUE' => true, 'false' => false, '1' => false, 'yes' => false, 'on' => false, 'TRUE ' => false, '' => false];

        foreach ($expected as $raw => $enabled) {
            $this->assertSame($enabled, $this->loadedFlag((string) $raw), 'INVENTORY_DEMO_ACCOUNTS='.var_export($raw, true));
        }

        $this->assertFalse($this->loadedFlag(null), 'Tanpa variabel env, bawaan harus mati.');
    }

    /**
     * Nilai `inventory.demo_accounts.enabled` dari berkas config yang dimuat ulang dengan env tertentu
     * (null = variabel tidak ada). Env dipulihkan sesudahnya.
     */
    private function loadedFlag(?string $raw): bool
    {
        $envBefore = $_ENV[self::ENV_KEY] ?? null;
        $serverBefore = $_SERVER[self::ENV_KEY] ?? null;
        $putenvBefore = getenv(self::ENV_KEY);

        try {
            if ($raw === null) {
                unset($_ENV[self::ENV_KEY], $_SERVER[self::ENV_KEY]);
                putenv(self::ENV_KEY);
            } else {
                $_ENV[self::ENV_KEY] = $raw;
                $_SERVER[self::ENV_KEY] = $raw;
                putenv(self::ENV_KEY.'='.$raw);
            }

            /** @var array<string, mixed> $config */
            $config = require config_path('inventory.php');

            return $config['demo_accounts']['enabled'];
        } finally {
            unset($_ENV[self::ENV_KEY], $_SERVER[self::ENV_KEY]);

            if ($envBefore !== null) {
                $_ENV[self::ENV_KEY] = $envBefore;
            }

            if ($serverBefore !== null) {
                $_SERVER[self::ENV_KEY] = $serverBefore;
            }

            $putenvBefore === false ? putenv(self::ENV_KEY) : putenv(self::ENV_KEY.'='.$putenvBefore);
        }
    }
}
