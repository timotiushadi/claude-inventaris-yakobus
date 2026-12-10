<?php

namespace Tests\Feature\Deploy;

use App\Support\Deploy\PreflightEvaluator;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Concerns\RunsDeployPreflight;
use Tests\Support\FakePhpRuntime;
use Tests\Support\FakeServerProbe;
use Tests\TestCase;

/**
 * Jalur D, checkpoint D.3 (G-357): `deploy:preflight`, P1-P11 (P12, probe sungguhan, ada di
 * {@see DeployPreflightMySqlTest}). Server dan PHP diganti pembaca buatan, sehingga hasilnya tidak bergantung
 * pada mesin penguji (CI test utama memakai PHP 8.3 dan SQLite); yang diuji adalah aturan tiap butir dan
 * bahwa butir yang SALAH tepat butir itu yang gagal (bukan yang lain).
 */
class DeployPreflightTest extends TestCase
{
    use RunsDeployPreflight;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureDeployment();
        $this->useServer(FakeServerProbe::facts());
        $this->usePhp(new FakePhpRuntime);
    }

    public function test_p1_the_mariadb_driver_is_rejected_at_item_1_only(): void
    {
        config(['database.default' => 'mariadb']);

        $result = $this->runPreflight();

        $this->assertSame(1, $result['exit']);
        $this->assertSame(['1'], $result['failed']);
    }

    public function test_p1b_a_connection_named_mysql_whose_driver_is_not_mysql_is_rejected(): void
    {
        config(['database.connections.mysql.driver' => 'mariadb']);

        $result = $this->runPreflight();

        $this->assertSame(['1'], $result['failed']);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function unsupportedMariaDbVersions(): array
    {
        $versions = [
            '11.4.5-MariaDB', '11.8.9-MariaDB-ubu2404', '11.8.10-MariaDB-log', '12.0.1-MariaDB', '12.2.2-MariaDB',
            '12.4.1-MariaDB', '12.30.1-MariaDB', '13.0.1-MariaDB', '112.3.4-MariaDB',
        ];

        return array_combine($versions, array_map(fn (string $version): array => [$version], $versions));
    }

    #[DataProvider('unsupportedMariaDbVersions')]
    public function test_p2_an_unsupported_mariadb_version_fails_the_version_item_only(string $version): void
    {
        $this->useServer(FakeServerProbe::facts(['version' => $version]));

        $result = $this->runPreflight();

        $this->assertSame(1, $result['exit']);
        $this->assertSame(['2'], $result['failed'], $result['output']);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function supportedMariaDbVersions(): array
    {
        $versions = ['12.3.4-MariaDB', '12.3.4-MariaDB-log', '12.3.0-MariaDB-ubu2404', '12.3.10-MariaDB'];

        return array_combine($versions, array_map(fn (string $version): array => [$version], $versions));
    }

    #[DataProvider('supportedMariaDbVersions')]
    public function test_p2b_every_mariadb_12_3_release_passes_the_version_item(string $version): void
    {
        $this->useServer(FakeServerProbe::facts(['version' => $version]));

        $result = $this->runPreflight();

        $this->assertSame('OK', $result['status']['2'], $result['output']);
        $this->assertSame([], $result['failed']);
    }

    public function test_p3_mariadb_12_3_4_with_session_0_dynamic_and_repeatable_read_passes(): void
    {
        $result = $this->runPreflight();

        $this->assertSame(0, $result['exit'], $result['output']);
        $this->assertSame([], $result['failed']);
        $this->assertSame('OK', $result['status']['2']);
        $this->assertSame('OK', $result['status']['3']);
        $this->assertSame('OK', $result['status']['4']);
        $this->assertSame('OK', $result['status']['5']);
        $this->assertStringContainsString('sesi=0, global=1', $result['output']);
        $this->assertStringContainsString('Preflight lulus', $result['output']);
    }

    public function test_p4_session_snapshot_isolation_1_fails_item_3_only(): void
    {
        $this->useServer(FakeServerProbe::facts(['session' => 1]));

        $result = $this->runPreflight();

        $this->assertSame(1, $result['exit']);
        $this->assertSame(['3'], $result['failed']);
    }

    public function test_p4b_an_unreadable_snapshot_variable_on_mariadb_fails_item_3(): void
    {
        $this->useServer(FakeServerProbe::facts(['session' => null]));

        $this->assertSame(['3'], $this->runPreflight()['failed']);
    }

    public function test_p5_mysql_8_4_passes_and_skips_item_3(): void
    {
        $this->useServer(FakeServerProbe::mysqlFacts());

        $result = $this->runPreflight();

        $this->assertSame(0, $result['exit'], $result['output']);
        $this->assertSame('DILEWATI', $result['status']['3']);
        $this->assertSame('OK', $result['status']['2']);
    }

    /**
     * `12.3.4` tanpa kata MariaDB dibaca sebagai MySQL, dan MySQL hanya 8.4.
     *
     * @return array<string, array{0: string}>
     */
    public static function unsupportedMySqlVersions(): array
    {
        $versions = ['8.0.30', '8.40.0', '9.0.1', '12.3.4'];

        return array_combine($versions, array_map(fn (string $version): array => [$version], $versions));
    }

    #[DataProvider('unsupportedMySqlVersions')]
    public function test_p6_an_unsupported_mysql_version_fails_the_version_item_only(string $version): void
    {
        $this->useServer(FakeServerProbe::mysqlFacts(['version' => $version]));

        $result = $this->runPreflight();

        $this->assertSame(1, $result['exit']);
        $this->assertSame(['2'], $result['failed'], $result['output']);
    }

    public function test_p7_a_compact_default_row_format_fails_item_4_only(): void
    {
        foreach (['compact', 'COMPACT', 'redundant', null] as $format) {
            $this->useServer(FakeServerProbe::facts(['rowFormat' => $format]));

            $this->assertSame(['4'], $this->runPreflight()['failed'], (string) $format);
        }
    }

    public function test_p7b_dynamic_is_accepted_in_either_letter_case(): void
    {
        foreach (['dynamic', 'DYNAMIC'] as $format) {
            $this->useServer(FakeServerProbe::facts(['rowFormat' => $format]));

            $this->assertSame([], $this->runPreflight()['failed'], $format);
        }
    }

    public function test_p8_read_committed_fails_item_5_only(): void
    {
        foreach (['READ-COMMITTED', 'SERIALIZABLE', null] as $level) {
            $this->useServer(FakeServerProbe::facts(['isolation' => $level]));

            $this->assertSame(['5'], $this->runPreflight()['failed'], (string) $level);
        }
    }

    public function test_p9a_app_debug_true_fails_item_6b_only(): void
    {
        config(['app.debug' => true]);

        $this->assertSame(['6b'], $this->runPreflight()['failed']);
    }

    public function test_p9b_an_empty_app_key_fails_item_6a_only(): void
    {
        config(['app.key' => '']);

        $this->assertSame(['6a'], $this->runPreflight()['failed']);
    }

    public function test_p9c_a_different_app_env_fails_item_6c_only(): void
    {
        config(['app.env' => 'local']);

        $this->assertSame(['6c'], $this->runPreflight(['--expect-env' => 'staging'])['failed']);
    }

    public function test_p9d_a_different_app_url_fails_item_6d_only(): void
    {
        config(['app.url' => 'https://other.example.test']);

        $this->assertSame(['6d'], $this->runPreflight()['failed']);
    }

    public function test_p9e_a_trailing_slash_on_either_url_is_tolerated_but_an_empty_url_is_not(): void
    {
        config(['app.url' => self::PREFLIGHT_URL.'/']);
        $this->assertSame([], $this->runPreflight()['failed']);

        config(['app.url' => self::PREFLIGHT_URL]);
        $this->assertSame([], $this->runPreflight(['--expect-url' => self::PREFLIGHT_URL.'/'])['failed']);

        config(['app.url' => '']);
        $this->assertSame(['6d'], $this->runPreflight()['failed']);
    }

    public function test_p10_production_with_the_demo_flag_on_fails_item_7_only(): void
    {
        $this->configureDeployment('production');
        config(['inventory.demo_accounts.enabled' => true]);

        $result = $this->runPreflight();

        $this->assertSame(1, $result['exit']);
        $this->assertSame(['7'], $result['failed']);
    }

    public function test_p10b_production_with_the_demo_flag_off_passes_item_7_and_staging_may_have_it_on(): void
    {
        $this->configureDeployment('production');
        $this->assertSame('OK', $this->runPreflight()['status']['7']);

        $this->configureDeployment('staging');
        config(['inventory.demo_accounts.enabled' => true]);
        $result = $this->runPreflight();

        $this->assertSame('DILEWATI', $result['status']['7']);
        $this->assertSame([], $result['failed']);
    }

    public function test_p10c_expecting_production_while_the_app_env_is_staging_fails_item_7_with_the_flag_on(): void
    {
        config(['inventory.demo_accounts.enabled' => true]);

        $result = $this->runPreflight(['--expect-env' => 'production']);

        $this->assertContains('7', $result['failed']);
        $this->assertContains('6c', $result['failed']);
    }

    public function test_p11_the_output_never_contains_the_database_password_or_the_app_key(): void
    {
        $password = 'Pw-'.bin2hex(random_bytes(10));
        $key = 'base64:'.base64_encode(random_bytes(32));
        config(['database.connections.mysql.password' => $password, 'app.key' => $key]);

        $healthy = $this->runPreflight();
        $this->assertSame([], $healthy['failed']);

        // Server tak terjangkau: pesan pengecualian driver (memuat pengguna, host, dan "using password") tidak boleh bocor.
        $host = 'db-'.bin2hex(random_bytes(6)).'.internal.test';
        $this->useServer(new PDOException("SQLSTATE[HY000] [1045] Access denied for user 'u{$host}'@'{$host}' (using password: YES) {$password} {$key}", 1045));

        $broken = $this->runPreflight();

        foreach ([$healthy['output'], $broken['output']] as $output) {
            $this->assertStringNotContainsString($password, $output);
            $this->assertStringNotContainsString($key, $output);
            $this->assertStringNotContainsString($host, $output);
            $this->assertStringNotContainsString('Access denied', $output);
        }
    }

    public function test_p11b_an_unreachable_server_fails_items_2_to_5_with_only_an_error_code(): void
    {
        $this->useServer(new RuntimeException('detail rahasia koneksi', 2002));

        $result = $this->runPreflight();

        $this->assertSame(1, $result['exit']);
        $this->assertSame(['2', '3', '4', '5'], $result['failed']);
        $this->assertStringContainsString('kode galat 2002', $result['output']);
        $this->assertStringNotContainsString('detail rahasia', $result['output']);
    }

    public function test_p11c_a_query_exception_message_is_not_printed_either(): void
    {
        $secret = 'sandi-'.bin2hex(random_bytes(8));
        $this->useServer(new QueryException('mysql', 'select version()', [$secret], new PDOException("password {$secret}", 1045)));

        $output = $this->runPreflight()['output'];

        $this->assertStringNotContainsString($secret, $output);
    }

    public function test_p13_both_expect_options_are_required(): void
    {
        foreach ([['--expect-env' => ''], ['--expect-url' => ''], ['--expect-env' => '  ']] as $options) {
            $result = $this->runPreflight($options);

            $this->assertSame(1, $result['exit']);
            $this->assertStringContainsString('Opsi --expect-env dan --expect-url wajib diisi', $result['output']);
            // Berhenti SEBELUM membaca apa pun: tidak ada satu butir pun yang dicetak.
            $this->assertSame([], $result['status']);
        }
    }

    public function test_p1c_a_connection_with_a_mysql_driver_but_another_name_is_rejected_too(): void
    {
        // Aturan butir 1: koneksi bawaan harus bernama `mysql` DAN berdriver `mysql` (ADR-0015 butir 3).
        config(['database.connections.salinan' => config('database.connections.mysql'), 'database.default' => 'salinan']);

        $this->assertSame(['1'], $this->runPreflight()['failed']);
    }

    public function test_p14_php_8_3_fails_item_8a_only(): void
    {
        $this->usePhp(new FakePhpRuntime(versionId: 80312, version: '8.3.12'));

        $result = $this->runPreflight();

        $this->assertSame(['8a'], $result['failed']);
        // Label netral: butir yang sama dipakai /up (proses web), jadi tidak boleh berlabel "CLI".
        $this->assertStringContainsString('PHP >= 8.4', $result['output']);
        $this->assertStringNotContainsString('PHP CLI', $result['output']);
    }

    public function test_p14b_the_php_boundary_is_exactly_8_4_0(): void
    {
        $this->usePhp(new FakePhpRuntime(versionId: 80399, version: '8.3.99'));
        $this->assertSame(['8a'], $this->runPreflight()['failed']);

        $this->usePhp(new FakePhpRuntime(versionId: 80400, version: '8.4.0'));
        $this->assertSame([], $this->runPreflight()['failed']);
    }

    public function test_p15_each_missing_extension_and_each_missing_image_format_fails_item_8b_only(): void
    {
        foreach (PreflightEvaluator::REQUIRED_EXTENSIONS as $extension) {
            $this->usePhp(new FakePhpRuntime(extensions: [$extension => false]));

            $result = $this->runPreflight();

            $this->assertSame(['8b'], $result['failed'], $extension);
            $this->assertStringContainsString($extension, $result['output']);
        }

        foreach (PreflightEvaluator::REQUIRED_GD_FORMATS as $format) {
            $formats = ['JPEG Support' => true, 'PNG Support' => true, 'WebP Support' => true, $format => false];
            $this->usePhp(new FakePhpRuntime(gdFormats: $formats));

            $this->assertSame(['8b'], $this->runPreflight()['failed'], $format);
        }
    }

    public function test_p16_enabled_inertia_ssr_fails_item_9_only(): void
    {
        config(['inertia.ssr.enabled' => true]);

        $this->assertSame(['9'], $this->runPreflight()['failed']);
    }

    public function test_p17_a_missing_exception_ignore_args_setting_only_warns(): void
    {
        $this->usePhp(new FakePhpRuntime(exceptionIgnoreArgs: ''));

        $result = $this->runPreflight();

        $this->assertSame(0, $result['exit'], $result['output']);
        $this->assertSame('PERINGATAN', $result['status']['10']);
        $this->assertSame([], $result['failed']);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function ignoreArgsValues(): array
    {
        return [
            'nol' => ['0', 'PERINGATAN'],
            'Off' => ['Off', 'PERINGATAN'],
            'false' => ['false', 'PERINGATAN'],
            'satu' => ['1', 'OK'],
            'On' => ['On', 'OK'],
            'yes' => ['yes', 'OK'],
            'dua' => ['2', 'OK'],
        ];
    }

    #[DataProvider('ignoreArgsValues')]
    public function test_p17b_item_10_reads_the_value_the_way_php_reads_a_boolean(string $value, string $status): void
    {
        $this->usePhp(new FakePhpRuntime(exceptionIgnoreArgs: $value));

        $result = $this->runPreflight();

        $this->assertSame(0, $result['exit'], $result['output']);
        $this->assertSame($status, $result['status']['10']);
    }

    public function test_p18_several_wrong_items_are_all_reported_in_one_run(): void
    {
        config(['app.debug' => true, 'inertia.ssr.enabled' => true]);
        $this->useServer(FakeServerProbe::facts(['rowFormat' => 'compact', 'session' => 1]));

        $result = $this->runPreflight();

        $this->assertSame(['3', '4', '6b', '9'], $result['failed']);
        $this->assertStringContainsString('Preflight GAGAL: 4 butir', $result['output']);
        $this->assertStringContainsString('Migrasi tidak dijalankan', $result['output']);
    }

    public function test_p19_the_command_is_registered(): void
    {
        $this->assertArrayHasKey('deploy:preflight', Artisan::all());
    }
}
