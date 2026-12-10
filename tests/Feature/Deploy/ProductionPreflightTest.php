<?php

namespace Tests\Feature\Deploy;

use App\Contracts\Dashboard\DashboardDataProvider;
use App\Providers\AppServiceProvider;
use App\Support\Deploy\PreflightFactsGatherer;
use App\Support\PurchaseOrders\PurchaseOrderFiles;
use App\Support\Transfers\GrantDocumentFiles;
use App\Support\VendorWork\VendorPhotoFiles;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Log;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use RuntimeException;
use Tests\Concerns\RunsDeployPreflight;
use Tests\Support\FakePhpRuntime;
use Tests\Support\FakeServerProbe;
use Tests\TestCase;

/**
 * Jalur D, checkpoint D.4b (G-363), P20-P31: butir `deploy:preflight` untuk produksi (10 ketat di production, 11 cookie
 * sesi, 12 level log, 13 sumber data, 14 disk privat). Keputusan pemilik Q1 = B: 10-12 GAGAL di production dan
 * PERINGATAN di lingkungan lain; 13 dan 14 GAGAL di semua lingkungan. Keluaran dibaca di log Actions repo PUBLIK, jadi
 * tidak pernah memuat pesan pengecualian atau jalur root disk.
 *
 * Sengaja TANPA `RefreshDatabase`: preflight berjalan sebelum migrasi pertama, jadi tidak satu pun butir boleh butuh
 * tabel (koneksi bawaan diarahkan ke `mysql` tanpa basis data nyata).
 */
class ProductionPreflightTest extends TestCase
{
    use RunsDeployPreflight;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureDeployment('production');
        $this->useServer(FakeServerProbe::facts());
        $this->usePhp(new FakePhpRuntime);
    }

    /** Baris keluaran satu butir (kosong bila butirnya tidak dicetak). */
    private function itemLine(string $output, string $item): string
    {
        return preg_match('/^\[[A-Z]+\] '.preg_quote($item, '/').' .*$/m', $output, $match) === 1 ? rtrim($match[0]) : '';
    }

    public function test_p20_a_correct_production_configuration_passes_and_prints_every_new_item(): void
    {
        $result = $this->runPreflight();

        $this->assertSame(0, $result['exit'], $result['output']);
        $this->assertSame([], $result['failed']);

        foreach (['10', '11', '12', '13', '14'] as $item) {
            $this->assertArrayHasKey($item, $result['status'], "butir {$item} tidak dicetak: ".$result['output']);
            $this->assertSame('OK', $result['status'][$item], "butir {$item}: ".$result['output']);
        }
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function productionIgnoreArgs(): array
    {
        return [
            'nol' => ['0', 'GAGAL'],
            'Off' => ['Off', 'GAGAL'],
            'false' => ['false', 'GAGAL'],
            'kosong' => ['', 'GAGAL'],
            'satu' => ['1', 'OK'],
            'On' => ['On', 'OK'],
            'yes' => ['yes', 'OK'],
            'dua' => ['2', 'OK'],
        ];
    }

    #[DataProvider('productionIgnoreArgs')]
    public function test_p21_item_10_fails_the_production_command_line_too(string $value, string $status): void
    {
        $this->usePhp(new FakePhpRuntime(exceptionIgnoreArgs: $value));

        $result = $this->runPreflight();

        $this->assertSame($status, $result['status']['10'], $result['output']);
        $this->assertSame($status === 'GAGAL' ? ['10'] : [], $result['failed']);
        $this->assertSame($status === 'GAGAL' ? 1 : 0, $result['exit']);
    }

    public function test_p22_item_10_only_warns_outside_production_but_expecting_production_is_enough_to_fail_it(): void
    {
        $this->usePhp(new FakePhpRuntime(exceptionIgnoreArgs: '0'));

        $this->configureDeployment('staging');
        $staging = $this->runPreflight();
        $this->assertSame('PERINGATAN', $staging['status']['10']);
        $this->assertSame([], $staging['failed']);
        $this->assertSame(0, $staging['exit'], $staging['output']);

        // Predikat yang sama dengan butir 7: APP_ENV ATAU --expect-env bernilai production.
        $expected = $this->runPreflight(['--expect-env' => 'production']);
        $this->assertSame('GAGAL', $expected['status']['10'], $expected['output']);
        $this->assertSame(['6c', '10'], $expected['failed']);
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function insecureSessionCookieValues(): array
    {
        return [
            'tidak diset' => [null],
            'false' => [false],
            'teks 0' => ['0'],
            // `(bool)` atas teks-teks ini bernilai benar: hanya `=== true` yang menolaknya.
            'teks off' => ['off'],
            'teks no' => ['no'],
            'angka 1' => [1],
        ];
    }

    #[DataProvider('insecureSessionCookieValues')]
    public function test_p23_a_session_cookie_that_is_not_strictly_secure_fails_item_11_in_production(mixed $value): void
    {
        config(['session.secure' => $value]);

        $result = $this->runPreflight();

        $this->assertSame(1, $result['exit']);
        $this->assertSame(['11'], $result['failed'], $result['output']);
    }

    public function test_p23b_an_insecure_session_cookie_only_warns_in_staging(): void
    {
        $this->configureDeployment('staging');
        config(['session.secure' => null]);

        $result = $this->runPreflight();

        $this->assertSame('PERINGATAN', $result['status']['11'], $result['output']);
        $this->assertSame([], $result['failed']);
        $this->assertSame(0, $result['exit']);
    }

    /**
     * Konfigurasi, detail yang diharapkan, dan nilai mentah yang TIDAK boleh tercetak (null = tidak diperiksa).
     * Laravel mencocokkan level PEKA huruf; level kosong atau tak dikenal membuat logger darurat menulis di debug.
     *
     * @return array<string, array{0: array<string, mixed>, 1: string, 2: string|null}>
     */
    public static function rejectedLogConfigurations(): array
    {
        $daily = fn (mixed $level): array => ['logging.default' => 'daily', 'logging.channels.daily.level' => $level];

        return [
            'daily debug' => [$daily('debug'), 'daily=debug', null],
            'daily DEBUG' => [$daily('DEBUG'), 'daily=tidak sah', 'DEBUG'],
            'daily kosong' => [$daily(''), 'daily=tidak sah', null],
            'daily INFO' => [$daily('INFO'), 'daily=tidak sah', 'INFO'],
            'daily verbose' => [$daily('verbose'), 'daily=tidak sah', 'verbose'],
            'anggota stack debug' => [[
                'logging.default' => 'stack',
                'logging.channels.stack.channels' => ['single', 'daily'],
                'logging.channels.single.level' => 'info',
                'logging.channels.daily.level' => 'debug',
            ], 'daily=debug', null],
            'stack di dalam stack' => [[
                'logging.default' => 'luar',
                'logging.channels.luar' => ['driver' => 'stack', 'channels' => ['stack']],
                'logging.channels.stack.channels' => 'daily',
                'logging.channels.daily.level' => 'debug',
            ], 'daily=debug', null],
            // Laravel membaca `level ?? 'debug'`: kunci yang ada tetapi null berarti debug.
            'level null' => [$daily(null), 'daily=debug', null],
        ];
    }

    /**
     * @param  array<string, mixed>  $logging
     */
    #[DataProvider('rejectedLogConfigurations')]
    public function test_p24_a_debug_or_invalid_log_level_fails_item_12_in_production_and_names_the_channel(array $logging, string $detail, ?string $raw): void
    {
        config($logging);

        $result = $this->runPreflight();

        $this->assertSame(1, $result['exit']);
        $this->assertSame(['12'], $result['failed'], $result['output']);
        $this->assertStringContainsString($detail, $this->itemLine($result['output'], '12'));

        // Hanya baris butir 12: butir lain wajar memuat "APP_DEBUG" dan "[INFO]".
        if ($raw !== null) {
            $this->assertStringNotContainsString($raw, $this->itemLine($result['output'], '12'));
        }
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function acceptedLogLevels(): array
    {
        $levels = ['info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency'];

        return array_combine($levels, array_map(fn (string $level): array => [$level], $levels));
    }

    #[DataProvider('acceptedLogLevels')]
    public function test_p24b_every_valid_level_other_than_debug_passes(string $level): void
    {
        config(['logging.default' => 'daily', 'logging.channels.daily.level' => $level]);

        $result = $this->runPreflight();

        $this->assertSame('OK', $result['status']['12'], $result['output']);
        $this->assertSame([], $result['failed']);
    }

    public function test_p24c_a_debug_log_level_only_warns_in_staging(): void
    {
        $this->configureDeployment('staging');
        config(['logging.default' => 'daily', 'logging.channels.daily.level' => 'debug']);

        $result = $this->runPreflight();

        $this->assertSame('PERINGATAN', $result['status']['12'], $result['output']);
        $this->assertSame([], $result['failed']);
        $this->assertSame(0, $result['exit']);
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string, 3: string, 4: string}>
     */
    public static function brokenDataSources(): array
    {
        $cases = [
            'dashboard kosong' => ['dashboard.data_source', '', 'dashboard', 'DashboardDataSourceException'],
            'dashboard domain' => ['dashboard.data_source', 'domain', 'dashboard', 'DashboardDataSourceException'],
            'dashboard tak dikenal' => ['dashboard.data_source', 'bogus-sumber-q7', 'dashboard', 'DashboardDataSourceException'],
            'tugas domain' => ['dashboard.task_data_source', 'domain', 'task', 'TaskDataSourceException'],
            'pemakaian aset fixture' => ['master_data.asset_usage_data_source', 'fixture', 'asset_usage', 'AssetUsageDataSourceException'],
            'visibilitas donatur domain' => ['master_data.donor_visibility_data_source', 'domain', 'donor_visibility', 'DonorVisibilityDataSourceException'],
        ];

        $all = [];

        foreach (['production', 'staging'] as $environment) {
            foreach ($cases as $name => $case) {
                $all["{$environment}: {$name}"] = [$environment, ...$case];
            }
        }

        return $all;
    }

    #[DataProvider('brokenDataSources')]
    public function test_p25_a_data_source_that_cannot_be_built_fails_item_13_in_every_environment(string $environment, string $key, string $value, string $label, string $exception): void
    {
        $this->configureDeployment($environment);
        config([$key => $value]);
        $this->forgetDataSources();

        $result = $this->runPreflight();

        $this->assertSame(1, $result['exit']);
        $this->assertSame(['13'], $result['failed'], $result['output']);
        $this->assertStringContainsString("{$label}: {$exception}", $this->itemLine($result['output'], '13'));
        $this->assertStringNotContainsString('bogus-sumber-q7', $result['output']);
    }

    public function test_p25b_the_correct_data_sources_pass_item_13(): void
    {
        $this->forgetDataSources();

        $this->assertSame('OK', $this->runPreflight()['status']['13']);
    }

    public function test_p26_every_provider_resolver_of_the_service_provider_is_checked_by_item_13(): void
    {
        $resolved = [];

        foreach ((new ReflectionClass(AppServiceProvider::class))->getMethods() as $method) {
            if (preg_match('/^resolve\w*Provider$/', $method->getName()) === 1 && $method->getDeclaringClass()->getName() === AppServiceProvider::class) {
                $resolved[] = (string) $method->getReturnType();
            }
        }

        $checked = array_values(PreflightFactsGatherer::DATA_SOURCE_CONTRACTS);
        sort($resolved);
        sort($checked);

        $this->assertGreaterThanOrEqual(4, count($resolved), 'refleksi tidak menemukan resolver (hijau karena kosong)');
        $this->assertSame($resolved, $checked);
    }

    /**
     * Konfigurasi disk disusun di dalam test (butuh `public_path()`/`storage_path()` aplikasi), jadi penyedia data hanya
     * menyebut jenis kasusnya.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function exposedDisks(): array
    {
        return [
            'disk bernama public' => ['named-public', 'maintenance_photo'],
            'disk tidak terdefinisi' => ['undefined', 'purchase_order'],
            'visibility public' => ['visibility', 'vendor_photo'],
            'root di dalam public/' => ['inside-public', 'maintenance_photo'],
            'root = public/' => ['public-itself', 'purchase_order'],
            'root di dalam storage/app/public' => ['inside-public-storage', 'maintenance_photo'],
            'root = storage/app/public dengan nama lain' => ['public-storage-itself', 'vendor_photo'],
        ];
    }

    #[DataProvider('exposedDisks')]
    public function test_p27_a_disk_that_exposes_private_files_fails_item_14_without_printing_any_path(string $case, string $key): void
    {
        $configKey = "inventory.{$key}_disk";
        $local = fn (string $root, array $extra = []): array => ['driver' => 'local', 'root' => $root] + $extra;

        // Pemisah campuran ("\" dan "/") supaya perbandingannya jalan di Windows maupun Linux.
        [$name, $disk] = match ($case) {
            'named-public' => ['public', null],
            'undefined' => ['tidak-ada', null],
            'visibility' => ['uji_disk', $local(storage_path('app/uji-terlihat'), ['visibility' => 'public'])],
            'inside-public' => ['uji_disk', $local(public_path().'\\unggah/foto')],
            'public-itself' => ['uji_disk', $local(public_path().'\\')],
            'inside-public-storage' => ['uji_disk', $local(storage_path('app').'\\public/unggah')],
            'public-storage-itself' => ['uji_disk', $local(storage_path('app').'/public')],
        };

        config([$configKey => $name] + ($disk === null ? [] : ["filesystems.disks.{$name}" => $disk]));

        $result = $this->runPreflight();

        $this->assertSame(1, $result['exit']);
        $this->assertSame(['14'], $result['failed'], $result['output']);
        $this->assertStringContainsString($key.': ', $this->itemLine($result['output'], '14'));

        $output = str_replace('\\', '/', $result['output']);

        foreach ([base_path(), public_path(), storage_path(), 'unggah', 'uji-terlihat', 'app/public', 'app/private'] as $path) {
            $this->assertStringNotContainsString(str_replace('\\', '/', $path), $output, 'jalur root tercetak');
        }
    }

    public function test_p27b_private_roots_pass_including_lookalike_sibling_folders_and_non_local_drivers(): void
    {
        foreach ([
            'privat biasa' => ['driver' => 'local', 'root' => storage_path('app/private-uji')],
            'saudara public/' => ['driver' => 'local', 'root' => public_path().'-lain'],
            'saudara storage/app/public' => ['driver' => 'local', 'root' => storage_path('app/public-lain')],
            // Letak root hanya diperiksa untuk driver `local`; pada s3 `root` hanyalah awalan di bucket.
            'driver s3' => ['driver' => 's3', 'root' => public_path('awalan')],
        ] as $case => $disk) {
            config(['inventory.maintenance_photo_disk' => 'uji_disk', 'filesystems.disks.uji_disk' => $disk]);

            $result = $this->runPreflight();

            $this->assertSame('OK', $result['status']['14'], $case.': '.$result['output']);
            $this->assertSame([], $result['failed'], $case);
        }
    }

    /**
     * Di server, `storage` setiap rilis adalah TAUTAN ke `shared/storage`: root disk dan folder publik harus
     * dibandingkan pada bentuk aslinya, juga bila folder root belum dibuat.
     */
    public function test_p27c_a_linked_storage_folder_does_not_hide_a_public_root(): void
    {
        $base = (string) realpath(sys_get_temp_dir()).DIRECTORY_SEPARATOR.'preflight-link-'.bin2hex(random_bytes(6));
        $real = $base.DIRECTORY_SEPARATOR.'shared';
        $link = $base.DIRECTORY_SEPARATOR.'storage';
        mkdir($real.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'public', 0777, true);

        try {
            $this->linkDirectory($real, $link);

            foreach (['storage lewat tautan, root jalur asli' => [$link, $real], 'storage jalur asli, root lewat tautan' => [$real, $link]] as $case => [$storage, $rootBase]) {
                $this->app->useStoragePath($storage);
                config([
                    'inventory.maintenance_photo_disk' => 'uji_disk',
                    'filesystems.disks.uji_disk' => ['driver' => 'local', 'root' => $rootBase.'/app/public/belum-ada'],
                ]);

                $result = $this->runPreflight();

                $this->assertSame(['14'], $result['failed'], $case.': '.$result['output']);
            }
        } finally {
            // Tautan dibuang lebih dulu (tanpa mengikutinya), baru folder aslinya.
            if (file_exists($link)) {
                DIRECTORY_SEPARATOR === '\\' ? rmdir($link) : unlink($link);
            }

            rmdir($real.'/app/public');
            rmdir($real.'/app');
            rmdir($real);
            rmdir($base);
        }
    }

    /** Tautan direktori: symlink, atau junction di Windows (tidak butuh hak administrator). */
    private function linkDirectory(string $target, string $link): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            exec('cmd /c mklink /J "'.$link.'" "'.$target.'"', $output, $exit);
            $this->assertSame(0, $exit, 'junction gagal dibuat');

            return;
        }

        $this->assertTrue(symlink($target, $link), 'tautan simbolik gagal dibuat');
    }

    public function test_p28_the_gatherer_checks_exactly_the_four_private_file_stores(): void
    {
        config(['inventory.maintenance_photo_disk' => 'a', 'inventory.purchase_order_disk' => 'b', 'inventory.vendor_photo_disk' => 'c']);

        $disks = app(PreflightFactsGatherer::class)->gather('production', self::PREFLIGHT_URL)->privateDisks;

        $this->assertSame(
            ['maintenance_photo' => 'a', 'purchase_order' => 'b', 'vendor_photo' => 'c', 'grant_document' => GrantDocumentFiles::DISK],
            array_map(fn (array $disk): string => $disk['name'], $disks),
        );
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function sharedRuleDisks(): array
    {
        return [
            'bernama public tanpa visibility' => ['public', true],
            'visibility public' => ['uji_terlihat', true],
            'privat' => ['local', false],
        ];
    }

    #[DataProvider('sharedRuleDisks')]
    public function test_p29_the_running_application_and_the_preflight_agree_on_what_a_public_disk_is(string $name, bool $public): void
    {
        config([
            'filesystems.disks.public.visibility' => null,
            'filesystems.disks.public.root' => storage_path('app/bukan-publik'),
            'filesystems.disks.uji_terlihat' => ['driver' => 'local', 'root' => storage_path('app/uji-terlihat'), 'visibility' => 'public'],
            'inventory.purchase_order_disk' => $name,
            'inventory.vendor_photo_disk' => $name,
        ]);

        foreach ([PurchaseOrderFiles::class, VendorPhotoFiles::class] as $files) {
            try {
                $disk = $files::disk();
                $this->assertFalse($public, "{$files} menerima disk publik");
                $this->assertSame($name, $disk);
            } catch (LogicException) {
                $this->assertTrue($public, "{$files} menolak disk privat");
            }
        }

        $result = $this->runPreflight();

        $this->assertSame($public ? ['14'] : [], $result['failed'], $result['output']);

        if ($public) {
            $line = $this->itemLine($result['output'], '14');
            $this->assertStringContainsString('purchase_order: ', $line);
            $this->assertStringContainsString('vendor_photo: ', $line);
        }
    }

    public function test_p30_every_wrong_production_item_is_reported_in_one_run(): void
    {
        $this->usePhp(new FakePhpRuntime(exceptionIgnoreArgs: '0'));
        config([
            'session.secure' => false,
            'logging.channels.daily.level' => 'debug',
            'dashboard.data_source' => 'bogus',
            'inventory.maintenance_photo_disk' => 'public',
        ]);
        $this->forgetDataSources();

        $result = $this->runPreflight();

        $this->assertSame(1, $result['exit']);
        $this->assertSame(['10', '11', '12', '13', '14'], $result['failed'], $result['output']);
        $this->assertStringContainsString('Preflight GAGAL: 5 butir', $result['output']);
    }

    public function test_p31_neither_an_exception_message_nor_a_disk_root_reaches_the_output_or_the_log(): void
    {
        $logged = [];
        Log::listen(function (MessageLogged $event) use (&$logged): void {
            $logged[] = $event->message.json_encode($event->context);
        });

        $this->app->bind(DashboardDataProvider::class, fn () => throw new RuntimeException('Access denied for rahasia@host'));
        config([
            'inventory.maintenance_photo_disk' => 'uji_dalam',
            'filesystems.disks.uji_dalam' => ['driver' => 'local', 'root' => public_path('penguji-rahasia/x')],
            'inventory.purchase_order_disk' => 'uji_terlihat',
            'filesystems.disks.uji_terlihat' => ['driver' => 'local', 'root' => '/home/penguji-rahasia/x', 'visibility' => 'public'],
        ]);

        $result = $this->runPreflight();

        // Kedua butir benar-benar mencetak sesuatu, jadi asersi di bawah tidak lulus karena tidak ada keluaran.
        $this->assertSame(['13', '14'], $result['failed'], $result['output']);
        $this->assertStringContainsString('dashboard: RuntimeException', $result['output']);

        $everything = $result['output'].implode('', $logged);

        foreach (['rahasia@host', 'Access denied', 'penguji-rahasia'] as $leak) {
            $this->assertStringNotContainsString($leak, $everything, "bocor: {$leak}");
        }
    }
}
