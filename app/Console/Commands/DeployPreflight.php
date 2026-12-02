<?php

namespace App\Console\Commands;

use App\Support\Deploy\DatabaseServerProbe;
use App\Support\Deploy\PhpRuntime;
use App\Support\Deploy\PreflightEvaluator;
use App\Support\Deploy\PreflightInput;
use App\Support\Deploy\PreflightStatus;
use App\Support\Deploy\ServerFacts;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/**
 * Pemeriksaan prasyarat deploy (jalur D, checkpoint D.3, ADR-0015 "Syarat sebelum go-live", G-357). Dijalankan
 * `scripts/deploy/remote.sh prepare` pada rilis BARU sebelum `optimize` dan `migrate`: gagal (exit 1) berarti
 * deploy berhenti tanpa menyentuh basis data. Aturannya satu-satunya ada di {@see PreflightEvaluator}; perintah
 * ini hanya mengumpulkan fakta dan mencetak hasilnya.
 *
 * Keluaran dibaca di log Actions repo PUBLIK: hanya status per butir, nomor, label, dan nilai yang aman
 * (versi server, nama koneksi, setelan). Tidak pernah kata sandi basis data, `APP_KEY`, atau pesan galat
 * driver (pesan pengecualian koneksi dapat memuat nama pengguna dan host); kegagalan koneksi hanya melaporkan
 * kode galat. Tidak butuh tabel (berjalan sebelum migrasi pertama).
 */
#[Signature('deploy:preflight {--expect-env= : Nilai APP_ENV yang diharapkan (staging atau production)} {--expect-url= : Nilai APP_URL yang diharapkan}')]
#[Description('Periksa prasyarat server sebelum migrasi: basis data, konfigurasi, dan PHP (jalur D)')]
class DeployPreflight extends Command
{
    public function handle(PreflightEvaluator $evaluator, DatabaseServerProbe $probe, PhpRuntime $php): int
    {
        $expectEnv = trim((string) $this->option('expect-env'));
        $expectUrl = trim((string) $this->option('expect-url'));

        if ($expectEnv === '' || $expectUrl === '') {
            $this->components->error('Opsi --expect-env dan --expect-url wajib diisi.');

            return self::FAILURE;
        }

        $connection = (string) config('database.default');
        $driver = config("database.connections.{$connection}.driver");
        $server = null;
        $errorCode = '';

        try {
            $server = $probe->probe($connection);
        } catch (Throwable $e) {
            // Pesan pengecualian TIDAK dicetak dan TIDAK dicatat: dapat memuat pengguna dan host basis data.
            $errorCode = $this->safeCode($e);
        }

        $checks = $evaluator->evaluate($this->gatherFacts($php, $connection, is_string($driver) ? $driver : null, $server, $errorCode, $expectEnv, $expectUrl));

        foreach ($checks as $check) {
            $this->line(sprintf(
                '[%s] %s %s%s',
                $check->status->value,
                $check->key,
                $check->label,
                $check->detail === '' ? '' : ' ('.$check->detail.')',
            ));
        }

        $failed = array_values(array_filter($checks, fn ($check): bool => $check->status === PreflightStatus::Fail));

        if ($failed !== []) {
            $this->components->error(sprintf('Preflight GAGAL: %d butir (%s). Migrasi tidak dijalankan.', count($failed), implode(', ', array_map(fn ($check): string => $check->key, $failed))));

            return self::FAILURE;
        }

        $this->components->info('Preflight lulus.');

        return self::SUCCESS;
    }

    private function gatherFacts(PhpRuntime $php, string $connection, ?string $driver, ?ServerFacts $server, string $errorCode, string $expectEnv, string $expectUrl): PreflightInput
    {
        $extensions = [];

        foreach (PreflightEvaluator::REQUIRED_EXTENSIONS as $extension) {
            $extensions[$extension] = $php->extensionLoaded($extension);
        }

        return new PreflightInput(
            defaultConnection: $connection,
            driver: $driver,
            server: $server,
            serverErrorCode: $errorCode,
            appKeyPresent: (string) config('app.key') !== '',
            appDebug: (bool) config('app.debug'),
            appEnv: (string) config('app.env'),
            appUrl: (string) config('app.url'),
            expectEnv: $expectEnv,
            expectUrl: $expectUrl,
            demoAccountsEnabled: config('inventory.demo_accounts.enabled') === true,
            phpVersionId: $php->versionId(),
            phpVersion: $php->version(),
            extensions: $extensions,
            gdFormats: $php->gdFormats(),
            ssrEnabled: (bool) config('inertia.ssr.enabled'),
            exceptionIgnoreArgs: $php->iniValue('zend.exception_ignore_args'),
        );
    }

    /** Kode galat saja (SQLSTATE atau angka driver), tanpa karakter lain. */
    private function safeCode(Throwable $e): string
    {
        $code = substr((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $e->getCode()), 0, 10);

        return $code === '' ? '0' : $code;
    }
}
