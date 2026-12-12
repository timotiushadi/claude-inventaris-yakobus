<?php

namespace App\Support\Deploy;

use App\Contracts\Dashboard\DashboardDataProvider;
use App\Contracts\MasterData\AssetUsageProvider;
use App\Contracts\MasterData\DonorVisibilityProvider;
use App\Contracts\Task\TaskProvider;
use App\Providers\AppServiceProvider;
use App\Support\Transfers\GrantDocumentFiles;
use Throwable;

/**
 * Pengumpul fakta untuk {@see PreflightEvaluator} (jalur D, D.3, dipindah dari `deploy:preflight` pada D.4a supaya
 * `deploy:preflight` (CLI) dan pemeriksaan kesehatan sisi web ({@see WebHealthCheck}) memakai SATU pengumpul dan SATU
 * evaluator: aturan tidak pernah disalin). Probe server dan runtime PHP diambil dari container, jadi test mengganti
 * keduanya tanpa server sungguhan.
 *
 * Kegagalan membaca server TIDAK PERNAH membawa pesan pengecualian ke luar: pesan koneksi dapat memuat nama pengguna
 * dan host basis data. Yang dikembalikan hanya kode galat ({@see PreflightInput::$serverErrorCode}). Hal yang sama
 * berlaku untuk sumber data (D.4b): hanya nama kelas pengecualian yang disimpan.
 *
 * Pengumpul TIDAK BOLEH melempar apa pun: `/up` juga memakainya, termasuk fakta yang hanya dinilai `deploy:preflight`.
 */
class PreflightFactsGatherer
{
    /**
     * Kontrak yang sumber datanya dipilih lewat env (ADR-0004). Aturannya tetap satu sumber di
     * {@see AppServiceProvider} (`resolve*Provider`): di sini provider hanya dicoba dibentuk.
     *
     * @var array<string, class-string>
     */
    public const DATA_SOURCE_CONTRACTS = [
        'dashboard' => DashboardDataProvider::class,
        'task' => TaskProvider::class,
        'asset_usage' => AssetUsageProvider::class,
        'donor_visibility' => DonorVisibilityProvider::class,
    ];

    /**
     * Penyimpanan berkas privat: label => kunci konfigurasi nama disk; `null` = {@see GrantDocumentFiles::DISK}
     * (BA hibah memakai konstanta, bukan konfigurasi).
     *
     * @var array<string, string|null>
     */
    public const PRIVATE_DISKS = [
        'maintenance_photo' => 'inventory.maintenance_photo_disk',
        'purchase_order' => 'inventory.purchase_order_disk',
        'vendor_photo' => 'inventory.vendor_photo_disk',
        'grant_document' => null,
    ];

    public function __construct(
        private readonly DatabaseServerProbe $probe,
        private readonly PhpRuntime $php,
        private readonly SampleDataProbe $sampleData,
    ) {}

    /**
     * `$includeSampleData` (hanya `deploy:preflight`, bukan `/up`): baca jejak data contoh (butir 15, D.4c). Dibaca HANYA
     * bila lingkungan sebenarnya atau yang diharapkan adalah production: di staging dan local tidak ada kueri tambahan,
     * dan `/up` (pemeriksaan web) tidak pernah menyentuh tabel.
     */
    public function gather(string $expectEnv, string $expectUrl, bool $includeSampleData = false): PreflightInput
    {
        $connection = (string) config('database.default');
        $driver = config("database.connections.{$connection}.driver");
        $server = null;
        $errorCode = '';

        try {
            $server = $this->probe->probe($connection);
        } catch (Throwable $e) {
            // Pesan pengecualian TIDAK dicetak dan TIDAK dicatat: dapat memuat pengguna dan host basis data.
            $errorCode = $this->safeCode($e);
        }

        $sampleData = null;
        $sampleDataErrorCode = '';

        if ($includeSampleData && ((string) config('app.env') === 'production' || $expectEnv === 'production')) {
            try {
                $sampleData = $this->sampleData->probe();
            } catch (Throwable $e) {
                // Sama dengan server: pesan pengecualian (dapat memuat pengguna, host, atau SQL) tidak pernah ikut keluar.
                $sampleDataErrorCode = $this->safeCode($e);
            }
        }

        $extensions = [];

        foreach (PreflightEvaluator::REQUIRED_EXTENSIONS as $extension) {
            $extensions[$extension] = $this->php->extensionLoaded($extension);
        }

        return new PreflightInput(
            defaultConnection: $connection,
            driver: is_string($driver) ? $driver : null,
            server: $server,
            serverErrorCode: $errorCode,
            appKeyPresent: (string) config('app.key') !== '',
            appDebug: (bool) config('app.debug'),
            appEnv: (string) config('app.env'),
            appUrl: (string) config('app.url'),
            expectEnv: $expectEnv,
            expectUrl: $expectUrl,
            demoAccountsEnabled: config('inventory.demo_accounts.enabled') === true,
            phpVersionId: $this->php->versionId(),
            phpVersion: $this->php->version(),
            extensions: $extensions,
            gdFormats: $this->php->gdFormats(),
            ssrEnabled: (bool) config('inertia.ssr.enabled'),
            exceptionIgnoreArgs: $this->php->iniValue('zend.exception_ignore_args'),
            sessionSecure: config('session.secure') === true,
            logLevels: $this->logLevels(),
            dataSources: $this->dataSources(),
            privateDisks: $this->privateDisks(),
            publicPath: $this->canonicalPath(public_path()),
            publicStorageRoot: $this->canonicalPath(storage_path('app/public')),
            sampleData: $sampleData,
            sampleDataErrorCode: $sampleDataErrorCode,
        );
    }

    /**
     * Level setiap kanal yang benar-benar dipakai `logging.default`; kanal `stack` diurai ke anggotanya. Kanal tanpa
     * kunci `level` dilewati. Kunci yang ada tetapi bukan teks (mis. `LOG_LEVEL=null`) dibaca `debug`, seperti
     * Laravel membaca `$config['level'] ?? 'debug'`.
     *
     * @return array<string, string>
     */
    private function logLevels(): array
    {
        $levels = [];
        $seen = [];
        $pending = [config('logging.default')];

        while ($pending !== []) {
            $channel = array_shift($pending);

            if (! is_string($channel) || $channel === '' || isset($seen[$channel])) {
                continue;
            }

            $seen[$channel] = true;
            $config = config("logging.channels.{$channel}");

            if (! is_array($config)) {
                continue;
            }

            if (($config['driver'] ?? null) === 'stack') {
                $members = $config['channels'] ?? [];
                array_push($pending, ...array_values(is_string($members) ? explode(',', $members) : (array) $members));

                continue;
            }

            if (array_key_exists('level', $config)) {
                $levels[$channel] = is_string($config['level']) ? $config['level'] : 'debug';
            }
        }

        return $levels;
    }

    /**
     * @return array<string, string|null>
     */
    private function dataSources(): array
    {
        $results = [];

        foreach (self::DATA_SOURCE_CONTRACTS as $label => $contract) {
            try {
                app()->make($contract);
                $results[$label] = null;
            } catch (Throwable $e) {
                // HANYA nama kelas: pesannya dapat memuat nilai konfigurasi atau detail koneksi.
                $results[$label] = class_basename($e);
            }
        }

        return $results;
    }

    /**
     * @return array<string, array{name: string, defined: bool, driver: string|null, visibility: mixed, root: string|null}>
     */
    private function privateDisks(): array
    {
        $disks = [];

        foreach (self::PRIVATE_DISKS as $label => $configKey) {
            $name = $configKey === null ? GrantDocumentFiles::DISK : config($configKey);
            $name = is_string($name) ? $name : '';
            $config = $name === '' ? null : config("filesystems.disks.{$name}");
            $driver = is_array($config) ? ($config['driver'] ?? null) : null;
            $root = is_array($config) ? ($config['root'] ?? null) : null;

            $disks[$label] = [
                'name' => $name,
                'defined' => is_array($config),
                'driver' => is_string($driver) ? $driver : null,
                'visibility' => is_array($config) ? ($config['visibility'] ?? null) : null,
                'root' => is_string($root) && $root !== '' ? $this->canonicalPath($root) : null,
            ];
        }

        return $disks;
    }

    /**
     * Bentuk asli sebuah jalur: `realpath` sejauh jalurnya sudah ada, sisanya (folder yang belum dibuat) ditempel apa
     * adanya; bila tidak ada satu pun yang terbaca, nilai mentahnya. Di server `storage` setiap rilis adalah tautan ke
     * `shared/storage`, jadi root disk dan folder publik WAJIB dikanonkan dengan cara yang sama sebelum dibandingkan.
     * Batas: root yang ditulis lewat tautan docroot terurai ke rilis lama (`current`), sehingga tidak ditandai.
     */
    private function canonicalPath(string $path): string
    {
        $normalized = str_replace('\\', '/', $path);
        $current = rtrim($normalized, '/');
        $missing = [];

        try {
            while ($current !== '') {
                // "C:" polos berarti folder kerja drive itu, bukan akarnya.
                $real = realpath(preg_match('/^[A-Za-z]:$/', $current) === 1 ? $current.'/' : $current);

                if ($real !== false) {
                    return implode('/', [rtrim(str_replace('\\', '/', $real), '/'), ...$missing]);
                }

                $separator = strrpos($current, '/');

                if ($separator === false) {
                    break;
                }

                array_unshift($missing, substr($current, $separator + 1));
                $current = substr($current, 0, $separator);
            }
        } catch (Throwable) {
            // mis. open_basedir: peringatan PHP menjadi pengecualian; pakai nilai mentah.
        }

        return $normalized;
    }

    /** Kode galat saja (SQLSTATE atau angka driver), tanpa karakter lain. */
    private function safeCode(Throwable $e): string
    {
        $code = substr((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $e->getCode()), 0, 10);

        return $code === '' ? '0' : $code;
    }
}
