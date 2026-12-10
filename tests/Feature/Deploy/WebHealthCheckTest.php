<?php

namespace Tests\Feature\Deploy;

use App\Exceptions\WebHealthException;
use App\Support\Deploy\DatabaseServerProbe;
use App\Support\Deploy\PhpRuntime;
use App\Support\Deploy\PreflightEvaluator;
use App\Support\Deploy\PreflightInput;
use App\Support\Deploy\ServerFacts;
use App\Support\Deploy\WebHealthCheck;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Concerns\RunsDeployPreflight;
use Tests\Support\FakePhpRuntime;
use Tests\Support\FakeServerProbe;
use Tests\TestCase;
use Throwable;

/**
 * Jalur D, checkpoint D.4a (G-362, keputusan pemilik P11), H1-H7 dan H9-H10 (H8, probe sungguhan, ada di
 * {@see WebHealthCheckMySqlTest}): `/up` memeriksa keadaan PHP WEB lewat pendengar `DiagnosingHealth` yang memakai
 * evaluator `deploy:preflight` (satu sumber aturan). Server basis data dan PHP diganti pembaca buatan, jadi test
 * SQLite tidak butuh MariaDB. Yang dijaga: butir yang SALAH tepat butir itu yang menggagalkan `/up` (500), laporan
 * log hanya memuat kunci butir (tidak pernah pesan driver, `user@host`, atau teks setelan), halaman tidak memuat pesan
 * galat, dan lingkungan `local`/`testing` tidak menjalankan probe sama sekali. H11 (D.4b): butir yang hanya milik
 * `deploy:preflight` (11-14) tidak pernah menjatuhkan `/up`, walau pengumpul faktanya sama.
 */
class WebHealthCheckTest extends TestCase
{
    use RunsDeployPreflight;

    private FakeServerProbe $probe;

    /** @var list<array{level: string, message: string, context: array<string, mixed>}> */
    private array $logs = [];

    protected function setUp(): void
    {
        parent::setUp();

        // `/up` di lingkungan production tanpa mode debug (debug menyala = galat dilempar langsung, bukan jawaban 500).
        $this->useEnvironment('production');
        $this->configureDeployment('production');
        $this->useWeb(FakeServerProbe::facts(), new FakePhpRuntime);

        Log::listen(function (MessageLogged $event): void {
            $this->logs[] = ['level' => $event->level, 'message' => $event->message, 'context' => $event->context];
        });
    }

    /** Pasang lingkungan di KEDUA sumber yang dibaca aplikasi (`app()->environment()` dan `config('app.env')`). */
    private function useEnvironment(string $environment): void
    {
        $this->app['env'] = $environment;
        config(['app.env' => $environment]);
    }

    private function useWeb(ServerFacts|Throwable $facts, PhpRuntime $php): void
    {
        $this->probe = new FakeServerProbe($facts);
        $this->app->instance(DatabaseServerProbe::class, $this->probe);
        $this->app->instance(PhpRuntime::class, $php);
    }

    /**
     * @return list<array{level: string, message: string, context: array<string, mixed>}>
     */
    private function healthLogs(): array
    {
        return array_values(array_filter($this->logs, fn (array $log): bool => ($log['context']['exception'] ?? null) instanceof WebHealthException));
    }

    /**
     * @return list<string>
     */
    private function failedItems(): array
    {
        $logs = $this->healthLogs();
        $this->assertCount(1, $logs, 'tepat satu laporan WebHealthException: '.json_encode(array_column($this->logs, 'message')));

        return $logs[0]['context']['failed_items'];
    }

    public function test_h1_every_web_item_ok_means_the_health_page_is_up_and_the_probe_really_ran(): void
    {
        $this->get('/up')->assertOk();

        $this->assertSame(1, $this->probe->calls, 'probe terpasang dan dipakai, bukan dilewati');
        $this->assertSame([], $this->healthLogs());
    }

    public function test_h1b_a_mysql_84_server_passes_too_without_the_mariadb_snapshot_variable(): void
    {
        $this->useWeb(FakeServerProbe::mysqlFacts(), new FakePhpRuntime);

        $this->get('/up')->assertOk();
        $this->assertSame(1, $this->probe->calls);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function badIgnoreArgs(): array
    {
        return [
            'nol' => ['0'],
            'kosong (Off)' => [''],
            'Off sebagai teks' => ['Off'],
            'no' => ['no'],
            'false huruf besar' => ['FALSE'],
            'nol ganda' => ['00'],
            'nol bertanda' => ['-0'],
            'teks lain' => ['enabled'],
            'angka berisi teks' => ['1a'],
            'dua nilai' => ['1 1'],
        ];
    }

    /**
     * Nilai yang PHP baca sebagai boolean benar harus lulus (bukan hanya '1'): 'On' dan '2' dulu ditolak (MINOR review).
     *
     * @return array<string, array{0: string}>
     */
    public static function goodIgnoreArgs(): array
    {
        return [
            'satu' => ['1'],
            'On' => ['On'],
            'on huruf kecil' => ['on'],
            'yes' => ['yes'],
            'TRUE huruf besar' => ['TRUE'],
            'true dengan spasi' => [' true '],
            'dua' => ['2'],
            'negatif' => ['-1'],
            'sepuluh' => ['10'],
            'plus satu' => ['+1'],
        ];
    }

    #[DataProvider('goodIgnoreArgs')]
    public function test_h2c_every_value_php_reads_as_true_passes_item_10(string $value): void
    {
        $this->useWeb(FakeServerProbe::mysqlFacts(), new FakePhpRuntime(exceptionIgnoreArgs: $value));

        $this->get('/up')->assertOk();
        $this->assertSame([], $this->healthLogs());
    }

    #[DataProvider('badIgnoreArgs')]
    public function test_h2_php_web_that_keeps_exception_arguments_fails_the_health_page_with_item_10_only(string $value): void
    {
        $this->useWeb(FakeServerProbe::facts(), new FakePhpRuntime(exceptionIgnoreArgs: $value));

        $response = $this->get('/up');

        $response->assertStatus(500);
        $this->assertSame(['10'], $this->failedItems());
        $this->assertStringNotContainsStringIgnoringCase('zend', (string) $response->getContent());
        $this->assertStringNotContainsStringIgnoringCase('exception_ignore_args', (string) $response->getContent());
        $this->assertStringNotContainsString('Pemeriksaan kesehatan', (string) $response->getContent(), 'pesan galat tidak ditampilkan di halaman');

        $log = $this->healthLogs()[0];
        $this->assertStringContainsString('10', $log['message']);
        $this->assertStringNotContainsStringIgnoringCase('zend', $log['message']);
        $this->assertStringNotContainsStringIgnoringCase('zend', json_encode($log['context']['failed_items']) ?: '');
    }

    public function test_h2b_the_json_variant_of_the_health_page_reports_down_without_any_detail(): void
    {
        $this->useWeb(FakeServerProbe::facts(), new FakePhpRuntime(exceptionIgnoreArgs: '0'));

        $response = $this->getJson('/up');

        $response->assertStatus(500)->assertExactJson(['status' => 'down']);
    }

    public function test_h3_php_83_in_the_web_process_fails_with_item_8a_only(): void
    {
        $this->useWeb(FakeServerProbe::facts(), new FakePhpRuntime(versionId: 80329, version: '8.3.29'));

        $this->get('/up')->assertStatus(500);

        $this->assertSame(['8a'], $this->failedItems());
    }

    public function test_h4_the_mariadb_driver_fails_with_item_1_only_from_configuration_not_from_a_real_connection(): void
    {
        config(['database.default' => 'mariadb']);

        $this->get('/up')->assertStatus(500);
        $this->assertSame(['1'], $this->failedItems());
    }

    public function test_h4b_a_mysql_connection_whose_driver_is_mariadb_fails_too(): void
    {
        config(['database.connections.mysql.driver' => 'mariadb']);

        $this->get('/up')->assertStatus(500);
        $this->assertSame(['1'], $this->failedItems());
    }

    public function test_h5_a_session_isolation_other_than_repeatable_read_fails_with_item_5_only(): void
    {
        $this->useWeb(FakeServerProbe::facts(['isolation' => 'READ-COMMITTED']), new FakePhpRuntime);

        $this->get('/up')->assertStatus(500);
        $this->assertSame(['5'], $this->failedItems());
    }

    public function test_h5b_mariadb_with_the_snapshot_isolation_on_in_the_application_session_fails_with_item_3_only(): void
    {
        $this->useWeb(FakeServerProbe::facts(['session' => 1]), new FakePhpRuntime);

        $this->get('/up')->assertStatus(500);
        $this->assertSame(['3'], $this->failedItems());
    }

    public function test_h5c_several_wrong_items_are_all_reported_in_evaluation_order(): void
    {
        $this->useWeb(FakeServerProbe::facts(['session' => 1, 'isolation' => 'READ-COMMITTED']), new FakePhpRuntime(versionId: 80300, version: '8.3.0', exceptionIgnoreArgs: '0'));
        config(['database.default' => 'mariadb']);

        $this->get('/up')->assertStatus(500);
        $this->assertSame(['1', '3', '5', '8a', '10'], $this->failedItems());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function skippedEnvironments(): array
    {
        return ['local' => ['local'], 'testing' => ['testing']];
    }

    #[DataProvider('skippedEnvironments')]
    public function test_h6_local_and_testing_never_run_the_probe_even_when_every_item_would_fail(string $environment): void
    {
        $this->useEnvironment($environment);
        config(['database.default' => 'mariadb']);
        $this->useWeb(FakeServerProbe::facts(['session' => 1, 'isolation' => 'READ-COMMITTED']), new FakePhpRuntime(versionId: 80300, version: '8.3.0', exceptionIgnoreArgs: '0'));

        $this->get('/up')->assertOk();

        $this->assertSame(0, $this->probe->calls, 'probe tidak boleh dipanggil di '.$environment);
        $this->assertSame([], $this->healthLogs());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function checkedEnvironments(): array
    {
        return ['staging' => ['staging'], 'production' => ['production'], 'salah ketik' => ['prod'], 'kosong' => ['']];
    }

    #[DataProvider('checkedEnvironments')]
    public function test_h6b_every_other_environment_is_checked_including_misspelled_ones(string $environment): void
    {
        $this->useEnvironment($environment);
        $this->useWeb(FakeServerProbe::facts(), new FakePhpRuntime(exceptionIgnoreArgs: '0'));

        $this->get('/up')->assertStatus(500);
        $this->assertSame(1, $this->probe->calls);
    }

    public function test_h7_a_failing_probe_reports_items_3_and_5_and_never_leaks_the_driver_message(): void
    {
        $secret = "SQLSTATE[HY000] [1045] Access denied for user 'u123456789'@'10.20.30.40' (using password: YES) user@host";
        $this->useWeb(new RuntimeException($secret, 1045), new FakePhpRuntime);

        $response = $this->get('/up');

        $response->assertStatus(500);
        $this->assertSame(['3', '5'], $this->failedItems());

        $exception = $this->healthLogs()[0]['context']['exception'];
        $this->assertNull($exception->getPrevious(), 'pengecualian probe tidak dirantai: report() mencatat rantai lengkap dengan pesannya');

        $everything = (string) $response->getContent().json_encode(array_map(fn (array $log): array => [$log['message'], array_diff_key($log['context'], ['exception' => 1])], $this->logs)).(string) $exception;

        foreach (['user@host', 'Access denied', '10.20.30.40', 'u123456789', 'password', '1045'] as $leak) {
            $this->assertStringNotContainsString($leak, $everything, "bocor: {$leak}");
        }
    }

    public function test_h9_items_that_only_matter_to_the_command_line_preflight_do_not_fail_the_health_page(): void
    {
        // Butir 2 (versi), 4 (row format), 6a-6d, 7, 9: hanya urusan `deploy:preflight`.
        $this->useWeb(FakeServerProbe::facts(['version' => '11.4.5-MariaDB', 'rowFormat' => 'compact']), new FakePhpRuntime);
        config(['app.key' => '', 'app.url' => 'https://lain.example.test', 'inertia.ssr.enabled' => true, 'inventory.demo_accounts.enabled' => true]);

        $this->get('/up')->assertOk();
    }

    public function test_h11_the_command_line_only_items_never_take_the_health_page_down(): void
    {
        config([
            'session.secure' => false,
            'logging.default' => 'daily',
            'logging.channels.daily.level' => 'debug',
            'dashboard.data_source' => 'bogus',
            'dashboard.task_data_source' => 'bogus',
            'master_data.asset_usage_data_source' => 'bogus',
            'master_data.donor_visibility_data_source' => 'bogus',
            'inventory.maintenance_photo_disk' => 'public',
        ]);
        $this->forgetDataSources();

        $this->get('/up')->assertOk();

        $this->assertSame(1, $this->probe->calls, 'pemeriksaan benar-benar berjalan, bukan dilewati');
        $this->assertSame([], $this->healthLogs());
    }

    public function test_h9b_the_web_subset_is_exactly_items_1_3_5_8a_10(): void
    {
        $input = $this->input();

        $keys = array_map(fn ($check): string => $check->key, (new PreflightEvaluator)->evaluateWeb($input));

        $this->assertSame(['1', '3', '5', '8a', '10'], $keys);
    }

    public function test_h9c_item_10_fails_on_the_web_and_on_the_production_command_line_from_the_same_rule(): void
    {
        $evaluator = new PreflightEvaluator;
        $status = fn (array $checks): string => array_values(array_filter($checks, fn ($check): bool => $check->key === '10'))[0]->status->value;

        $staging = $this->input(exceptionIgnoreArgs: '0', environment: 'staging');
        $this->assertSame('PERINGATAN', $status($evaluator->evaluate($staging)));
        $this->assertSame('GAGAL', $status($evaluator->evaluateWeb($staging)));

        $production = $this->input(exceptionIgnoreArgs: '0');
        $this->assertSame('GAGAL', $status($evaluator->evaluate($production)));
        $this->assertSame('GAGAL', $status($evaluator->evaluateWeb($production)));

        $ok = $this->input(exceptionIgnoreArgs: '1');
        $this->assertSame('OK', $status($evaluator->evaluate($ok)));
        $this->assertSame('OK', $status($evaluator->evaluateWeb($ok)));
    }

    public function test_h10_the_web_listener_holds_no_rule_of_its_own_only_the_evaluator_does(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 3).'/app/Support/Deploy/WebHealthCheck.php');
        $code = (string) preg_replace('#/\*.*?\*/#s', '', $source);

        foreach (['REPEATABLE', 'exception_ignore_args', 'snapshot', '80400', 'ini_get', 'PHP_VERSION', "'mysql'", "'mariadb'"] as $rule) {
            $this->assertStringNotContainsString($rule, $code, "aturan disalin ke pendengar: {$rule}");
        }

        $this->assertStringContainsString('evaluateWeb', $code);
        $this->assertSame(['local', 'testing'], WebHealthCheck::SKIPPED_ENVIRONMENTS);
    }

    private function input(string $exceptionIgnoreArgs = '1', string $environment = 'production'): PreflightInput
    {
        return new PreflightInput(
            defaultConnection: 'mysql',
            driver: 'mysql',
            server: FakeServerProbe::facts(),
            serverErrorCode: '',
            appKeyPresent: true,
            appDebug: false,
            appEnv: $environment,
            appUrl: 'https://x.example.test',
            expectEnv: $environment,
            expectUrl: 'https://x.example.test',
            demoAccountsEnabled: false,
            phpVersionId: 80427,
            phpVersion: '8.4.27',
            extensions: [],
            gdFormats: [],
            ssrEnabled: false,
            exceptionIgnoreArgs: $exceptionIgnoreArgs,
            sessionSecure: true,
            logLevels: [],
            dataSources: [],
            privateDisks: [],
            publicPath: '/srv/app/public',
            publicStorageRoot: '/srv/app/storage/app/public',
        );
    }
}
