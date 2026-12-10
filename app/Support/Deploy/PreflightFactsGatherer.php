<?php

namespace App\Support\Deploy;

use Throwable;

/**
 * Pengumpul fakta untuk {@see PreflightEvaluator} (jalur D, D.3, dipindah dari `deploy:preflight` pada D.4a supaya
 * `deploy:preflight` (CLI) dan pemeriksaan kesehatan sisi web ({@see WebHealthCheck}) memakai SATU pengumpul dan SATU
 * evaluator: aturan tidak pernah disalin). Probe server dan runtime PHP diambil dari container, jadi test mengganti
 * keduanya tanpa server sungguhan.
 *
 * Kegagalan membaca server TIDAK PERNAH membawa pesan pengecualian ke luar: pesan koneksi dapat memuat nama pengguna
 * dan host basis data. Yang dikembalikan hanya kode galat ({@see PreflightInput::$serverErrorCode}).
 */
class PreflightFactsGatherer
{
    public function __construct(
        private readonly DatabaseServerProbe $probe,
        private readonly PhpRuntime $php,
    ) {}

    public function gather(string $expectEnv, string $expectUrl): PreflightInput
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
        );
    }

    /** Kode galat saja (SQLSTATE atau angka driver), tanpa karakter lain. */
    private function safeCode(Throwable $e): string
    {
        $code = substr((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $e->getCode()), 0, 10);

        return $code === '' ? '0' : $code;
    }
}
