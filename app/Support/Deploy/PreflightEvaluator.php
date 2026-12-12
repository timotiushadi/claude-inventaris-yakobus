<?php

namespace App\Support\Deploy;

use App\Support\Files\PrivateDiskRule;

/**
 * Evaluator MURNI butir `deploy:preflight` (jalur D, D.3, ADR-0015, G-357): menerima fakta ({@see PreflightInput}),
 * mengembalikan daftar butir berurutan. Tidak membaca konfigurasi, PHP, atau basis data sendiri.
 *
 * Butir (gagal = perintah exit 1; nomor mengikuti ADR-0015 "Syarat sebelum go-live" dan rencana D.3):
 *   1  koneksi bawaan `mysql` dengan driver `mysql` (driver `mariadb` DILARANG, ADR-0015 butir 3)
 *   2  versi server: MariaDB 12.3.x atau MySQL 8.4.x (versi lain belum didukung, ADR-0015 butir 1 dan amandemen)
 *   3  MariaDB: `@@session.innodb_snapshot_isolation` = 0 lewat koneksi aplikasi (nilai global hanya dicetak);
 *      MySQL: dilewati
 *   4  `@@innodb_default_row_format` = dynamic
 *   5  `@@transaction_isolation` (nilai SESI koneksi aplikasi) = REPEATABLE-READ; sesi dipaku kunci `isolation_level`
 *      di `config/database.php` (ADR-0015 butir 9), bawaan global server (Hostinger: READ-COMMITTED) tidak menentukan
 *   6a-6d  `APP_KEY` terisi, `APP_DEBUG` false, `APP_ENV` = `--expect-env`, `APP_URL` = `--expect-url`
 *   7  akun latihan (`INVENTORY_DEMO_ACCOUNTS`) mati bila lingkungan production
 *   8a PHP >= 8.4 (CLI pada `deploy:preflight`, proses web pada `/up`); 8b ekstensi pdo_mysql, exif, fileinfo, mbstring, gd (JPEG, PNG, WebP)
 *   9  SSR Inertia mati
 * GAGAL di production, PERINGATAN di lingkungan lain (D.4b, G-363; "production" = `APP_ENV` ATAU `--expect-env`):
 *   10 `zend.exception_ignore_args` = 1 pada PHP CLI
 *   11 `session.secure` = true (cookie sesi hanya lewat HTTPS)
 *   12 setiap kanal log yang dipakai ber-level sah dan bukan `debug` (peka huruf; kosong atau tak dikenal ditolak)
 * GAGAL di semua lingkungan (D.4b):
 *   13 keempat provider sumber data dapat dibentuk (ADR-0004)
 *   14 disk berkas privat terdefinisi, tidak dinyatakan publik, dan root lokalnya di luar `public/` dan
 *      `storage/app/public`
 * GAGAL hanya di production, DILEWATI di lingkungan lain (D.4c, G-365, keputusan pemilik Q2 = B):
 *   15 tidak ada jejak data contoh staging (akun latihan, aset berpenanda [CONTOH], Mitra atau Donatur contoh);
 *      tabel yang belum ada (sebelum migrasi pertama) = OK; detail HANYA jumlah, tidak pernah surel atau nama;
 *      tidak dipakai {@see self::evaluateWeb()}
 * Hanya informasi: PAD_ATTRIBUTE kolasi `utf8mb4_0900_ai_ci`. Pemeriksaan web pada `/up` ({@see self::evaluateWeb()},
 * D.4a) memakai subset butir 1, 3, 5, 8a, dan 10 (di web butir 10 GAGAL di semua lingkungan yang diperiksa).
 *
 * Keluaran (label dan detail) tidak pernah memuat kata sandi basis data, `APP_KEY`, pesan galat driver atau
 * pengecualian, maupun jalur root disk (log Actions repo publik; jalur server memuat nama pengguna hosting).
 */
class PreflightEvaluator
{
    /** @var list<string> */
    public const REQUIRED_EXTENSIONS = ['pdo_mysql', 'exif', 'fileinfo', 'mbstring', 'gd'];

    /** @var list<string> */
    public const REQUIRED_GD_FORMATS = ['JPEG Support', 'PNG Support', 'WebP Support'];

    public const MINIMUM_PHP_VERSION_ID = 80400;

    /**
     * Level log yang diterima butir 12, persis seperti ditulis. Laravel (`ParsesLogConfiguration`) mencocokkan PEKA
     * huruf; level kosong atau tak dikenal membuat logger darurat menulis di `debug`.
     *
     * @var list<string>
     */
    private const ACCEPTED_LOG_LEVELS = ['info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency'];

    /**
     * @return list<PreflightCheck>
     */
    public function evaluate(PreflightInput $input): array
    {
        $checks = [
            $this->connection($input),
            $this->version($input),
            $this->snapshotIsolation($input),
            $this->rowFormat($input),
            $this->transactionIsolation($input),
            $this->appKey($input),
            $this->appDebug($input),
            $this->appEnv($input),
            $this->appUrl($input),
            $this->demoAccounts($input),
            $this->phpVersion($input),
            $this->phpExtensions($input),
            $this->ssr($input),
            $this->exceptionIgnoreArgs($input, $this->targetsProduction($input)),
            $this->sessionSecure($input),
            $this->logLevel($input),
            $this->dataSources($input),
            $this->privateDisks($input),
            $this->sampleDataTraces($input),
        ];

        if ($input->server?->padAttribute !== null) {
            $checks[] = new PreflightCheck('pad', 'PAD_ATTRIBUTE kolasi utf8mb4_0900_ai_ci (hanya dicatat)', PreflightStatus::Info, $input->server->padAttribute);
        }

        return $checks;
    }

    /**
     * Butir yang berlaku bagi PHP WEB pada `/up` (D.4a, G-362, keputusan pemilik P11): SUBSET dari butir di atas,
     * dengan fungsi yang SAMA (tidak ada aturan yang disalin): 1 driver `mysql`, 3 snapshot MariaDB sesi aplikasi,
     * 5 isolasi REPEATABLE-READ sesi aplikasi, 8a PHP >= 8.4, dan 10 `zend.exception_ignore_args` = 1. Satu-satunya
     * beda dengan CLI: butir 10 di web GAGAL juga di luar production, karena kebocoran argumen jejak galat (mis. 15
     * karakter awal kata sandi lewat pemeriksaan `uncompromised`) terjadi di proses web yang melayani pengguna
     * sungguhan.
     *
     * @return list<PreflightCheck>
     */
    public function evaluateWeb(PreflightInput $input): array
    {
        return [
            $this->connection($input),
            $this->snapshotIsolation($input),
            $this->transactionIsolation($input),
            $this->phpVersion($input),
            $this->exceptionIgnoreArgs($input, true, web: true),
        ];
    }

    /**
     * @param  list<PreflightCheck>  $checks
     */
    public function failed(array $checks): bool
    {
        foreach ($checks as $check) {
            if ($check->status === PreflightStatus::Fail) {
                return true;
            }
        }

        return false;
    }

    private function connection(PreflightInput $input): PreflightCheck
    {
        $label = 'Koneksi basis data bawaan memakai driver mysql (bukan mariadb)';
        $ok = $input->defaultConnection === 'mysql' && $input->driver === 'mysql';

        return new PreflightCheck('1', $label, $ok ? PreflightStatus::Ok : PreflightStatus::Fail, sprintf('koneksi %s, driver %s', $input->defaultConnection, $input->driver ?? 'tidak diketahui'));
    }

    private function version(PreflightInput $input): PreflightCheck
    {
        $label = 'Versi server basis data: MariaDB 12.3.x atau MySQL 8.4.x';

        if ($input->server === null) {
            return $this->unreadable('2', $label, $input);
        }

        $version = $input->server->version;
        $ok = $input->server->isMariaDb()
            ? preg_match('/^12\.3\./', $version) === 1
            : preg_match('/^8\.4\./', $version) === 1;

        return new PreflightCheck('2', $label, $ok ? PreflightStatus::Ok : PreflightStatus::Fail, $version);
    }

    private function snapshotIsolation(PreflightInput $input): PreflightCheck
    {
        $label = 'MariaDB: innodb_snapshot_isolation = 0 pada sesi koneksi aplikasi';

        if ($input->server === null) {
            return $this->unreadable('3', $label, $input);
        }

        if (! $input->server->isMariaDb()) {
            return new PreflightCheck('3', $label, PreflightStatus::Skipped, 'bukan MariaDB');
        }

        $session = $input->server->sessionSnapshotIsolation;
        $global = $input->server->globalSnapshotIsolation;
        $detail = sprintf('sesi=%s, global=%s', $session ?? 'tidak terbaca', $global ?? 'tidak terbaca');

        return new PreflightCheck('3', $label, $session === 0 ? PreflightStatus::Ok : PreflightStatus::Fail, $detail);
    }

    private function rowFormat(PreflightInput $input): PreflightCheck
    {
        $label = 'innodb_default_row_format = dynamic';

        if ($input->server === null) {
            return $this->unreadable('4', $label, $input);
        }

        $format = $input->server->defaultRowFormat;
        $ok = $format !== null && strtolower($format) === 'dynamic';

        return new PreflightCheck('4', $label, $ok ? PreflightStatus::Ok : PreflightStatus::Fail, $format ?? 'tidak terbaca');
    }

    private function transactionIsolation(PreflightInput $input): PreflightCheck
    {
        $label = 'transaction_isolation = REPEATABLE-READ';

        if ($input->server === null) {
            return $this->unreadable('5', $label, $input);
        }

        $level = $input->server->transactionIsolation;
        $ok = $level !== null && strtoupper($level) === 'REPEATABLE-READ';

        return new PreflightCheck('5', $label, $ok ? PreflightStatus::Ok : PreflightStatus::Fail, $level ?? 'tidak terbaca');
    }

    private function appKey(PreflightInput $input): PreflightCheck
    {
        return new PreflightCheck('6a', 'APP_KEY terisi', $input->appKeyPresent ? PreflightStatus::Ok : PreflightStatus::Fail);
    }

    private function appDebug(PreflightInput $input): PreflightCheck
    {
        return new PreflightCheck('6b', 'APP_DEBUG = false', $input->appDebug ? PreflightStatus::Fail : PreflightStatus::Ok, $input->appDebug ? 'true' : 'false');
    }

    private function appEnv(PreflightInput $input): PreflightCheck
    {
        $ok = $input->appEnv === $input->expectEnv;

        return new PreflightCheck('6c', 'APP_ENV sama dengan --expect-env', $ok ? PreflightStatus::Ok : PreflightStatus::Fail, sprintf('APP_ENV=%s, diharapkan %s', $input->appEnv, $input->expectEnv));
    }

    private function appUrl(PreflightInput $input): PreflightCheck
    {
        $ok = rtrim($input->appUrl, '/') === rtrim($input->expectUrl, '/');

        return new PreflightCheck('6d', 'APP_URL sama dengan --expect-url', $ok ? PreflightStatus::Ok : PreflightStatus::Fail, sprintf('APP_URL=%s, diharapkan %s', $input->appUrl, $input->expectUrl));
    }

    /** Lingkungan sebenarnya ATAU yang diharapkan deploy adalah production (butir 7 dan 10-12). */
    private function targetsProduction(PreflightInput $input): bool
    {
        return $input->appEnv === 'production' || $input->expectEnv === 'production';
    }

    private function demoAccounts(PreflightInput $input): PreflightCheck
    {
        $label = 'INVENTORY_DEMO_ACCOUNTS mati di lingkungan production';

        if (! $this->targetsProduction($input)) {
            return new PreflightCheck('7', $label, PreflightStatus::Skipped, 'bukan production');
        }

        return new PreflightCheck('7', $label, $input->demoAccountsEnabled ? PreflightStatus::Fail : PreflightStatus::Ok, $input->demoAccountsEnabled ? 'menyala' : 'mati');
    }

    private function phpVersion(PreflightInput $input): PreflightCheck
    {
        $ok = $input->phpVersionId >= self::MINIMUM_PHP_VERSION_ID;

        return new PreflightCheck('8a', 'PHP >= 8.4', $ok ? PreflightStatus::Ok : PreflightStatus::Fail, $input->phpVersion);
    }

    private function phpExtensions(PreflightInput $input): PreflightCheck
    {
        $missing = [];

        foreach (self::REQUIRED_EXTENSIONS as $extension) {
            if (! ($input->extensions[$extension] ?? false)) {
                $missing[] = $extension;
            }
        }

        // Format gambar hanya relevan bila gd sendiri dimuat; selain itu sudah tercatat sebagai ekstensi hilang.
        if ($input->extensions['gd'] ?? false) {
            foreach (self::REQUIRED_GD_FORMATS as $format) {
                if (! ($input->gdFormats[$format] ?? false)) {
                    $missing[] = 'gd:'.$format;
                }
            }
        }

        return new PreflightCheck(
            '8b',
            'Ekstensi PHP: '.implode(', ', self::REQUIRED_EXTENSIONS).' (gd dengan JPEG, PNG, WebP)',
            $missing === [] ? PreflightStatus::Ok : PreflightStatus::Fail,
            $missing === [] ? '' : 'kurang: '.implode(', ', $missing),
        );
    }

    private function ssr(PreflightInput $input): PreflightCheck
    {
        return new PreflightCheck('9', 'SSR Inertia mati (inertia.ssr.enabled = false)', $input->ssrEnabled ? PreflightStatus::Fail : PreflightStatus::Ok, $input->ssrEnabled ? 'menyala' : 'mati');
    }

    /**
     * Butir 10. `$strict` (pemeriksaan web, atau CLI yang menuju production) mengubah peringatan menjadi GAGAL. Nilai sah
     * = yang PHP sendiri baca sebagai boolean benar ({@see self::phpIniBooleanTrue()}), bukan hanya teks '1'.
     */
    private function exceptionIgnoreArgs(PreflightInput $input, bool $strict, bool $web = false): PreflightCheck
    {
        $label = 'zend.exception_ignore_args = 1 pada php.ini '.($web ? 'web' : 'CLI (utang D.2)');

        if ($this->phpIniBooleanTrue($input->exceptionIgnoreArgs)) {
            return new PreflightCheck('10', $label, PreflightStatus::Ok);
        }

        if ($strict) {
            return new PreflightCheck('10', $label, PreflightStatus::Fail, sprintf('belum 1: jejak galat di proses %s dapat memuat argumen (mis. kata sandi)', $web ? 'web' : 'CLI'));
        }

        return new PreflightCheck('10', $label, PreflightStatus::Warn, 'belum 1: jejak galat dapat memuat argumen (mis. kata sandi); setel di php.ini produksi dan periksa juga php.ini web, karena CLI dan web dapat berbeda');
    }

    private function sessionSecure(PreflightInput $input): PreflightCheck
    {
        $label = 'session.secure = true (SESSION_SECURE_COOKIE)';

        if ($input->sessionSecure) {
            return new PreflightCheck('11', $label, PreflightStatus::Ok);
        }

        return new PreflightCheck('11', $label, $this->productionOnlyFailure($input), 'bukan true: cookie sesi dapat terkirim lewat HTTP');
    }

    /** Detail hanya nama kanal dan `debug` atau `tidak sah`: nilai mentah konfigurasi tidak pernah dicetak. */
    private function logLevel(PreflightInput $input): PreflightCheck
    {
        $label = 'Level log sah dan bukan debug (LOG_LEVEL)';
        $rejected = [];

        foreach ($input->logLevels as $channel => $level) {
            if (! in_array($level, self::ACCEPTED_LOG_LEVELS, true)) {
                $rejected[] = $channel.'='.($level === 'debug' ? 'debug' : 'tidak sah');
            }
        }

        if ($rejected === []) {
            return new PreflightCheck('12', $label, PreflightStatus::Ok);
        }

        return new PreflightCheck('12', $label, $this->productionOnlyFailure($input), implode(', ', $rejected));
    }

    private function dataSources(PreflightInput $input): PreflightCheck
    {
        $broken = [];

        foreach ($input->dataSources as $label => $exception) {
            if ($exception !== null) {
                $broken[] = $label.': '.$exception;
            }
        }

        return new PreflightCheck('13', 'Sumber data layar dapat dibentuk (*_DATA_SOURCE)', $broken === [] ? PreflightStatus::Ok : PreflightStatus::Fail, implode(', ', $broken));
    }

    /** Detail hanya label dan alasan singkat: TIDAK PERNAH nama atau jalur root disk. */
    private function privateDisks(PreflightInput $input): PreflightCheck
    {
        $exposed = [];

        foreach ($input->privateDisks as $label => $disk) {
            $reason = match (true) {
                ! $disk['defined'] => 'disk tidak terdefinisi',
                PrivateDiskRule::declaredPublic($disk['name'], $disk['visibility']) => 'disk dinyatakan publik',
                $disk['driver'] === 'local' && $disk['root'] !== null && $this->isServedByWeb($disk['root'], $input) => 'root berada di folder publik',
                default => null,
            };

            if ($reason !== null) {
                $exposed[] = $label.': '.$reason;
            }
        }

        return new PreflightCheck('14', 'Disk berkas privat tidak terbuka untuk umum', $exposed === [] ? PreflightStatus::Ok : PreflightStatus::Fail, implode(', ', $exposed));
    }

    /**
     * Butir 15 (D.4c). Hanya di production (APP_ENV atau --expect-env): produksi yang memuat jejak data contoh berarti
     * `shared/.env` menunjuk basis data staging, atau data staging terbawa, dan akun latihan bersandi lemah yang sudah
     * dipublikasikan (R8) akan aktif di sana. Tidak terbaca (galat selain "tabel tidak ada") juga GAGAL: lebih baik
     * deploy berhenti daripada lolos tanpa bukti. Detail HANYA jumlah dan kode galat.
     */
    private function sampleDataTraces(PreflightInput $input): PreflightCheck
    {
        $label = 'Tidak ada jejak data contoh staging (akun latihan, aset [CONTOH], Mitra dan Donatur contoh)';

        if (! $this->targetsProduction($input)) {
            return new PreflightCheck('15', $label, PreflightStatus::Skipped, 'bukan production');
        }

        $facts = $input->sampleData;

        if ($facts === null) {
            return new PreflightCheck('15', $label, PreflightStatus::Fail, 'jejak data tidak dapat dibaca (kode galat '.($input->sampleDataErrorCode === '' ? 'tidak dikumpulkan' : $input->sampleDataErrorCode).')');
        }

        $detail = sprintf('akun latihan=%d, aset contoh=%d, mitra dan donatur contoh=%d', $facts->demoAccounts, $facts->sampleAssets, $facts->sampleMasters);

        return new PreflightCheck('15', $label, $facts->total() === 0 ? PreflightStatus::Ok : PreflightStatus::Fail, $detail);
    }

    /** Sama dengan, atau di dalam, `public/` maupun `storage/app/public` (yang ditautkan ke `public/storage`). */
    private function isServedByWeb(string $root, PreflightInput $input): bool
    {
        $normalize = fn (string $path): string => rtrim(str_replace('\\', '/', $path), '/').'/';

        foreach ([$input->publicPath, $input->publicStorageRoot] as $folder) {
            if ($folder !== '' && str_starts_with($normalize($root), $normalize($folder))) {
                return true;
            }
        }

        return false;
    }

    private function productionOnlyFailure(PreflightInput $input): PreflightStatus
    {
        return $this->targetsProduction($input) ? PreflightStatus::Fail : PreflightStatus::Warn;
    }

    /**
     * Pembacaan boolean php.ini yang sama dengan PHP: `on`, `yes`, `true` (tanpa beda huruf besar-kecil, dengan trim)
     * dan bilangan bulat bukan nol (mis. '1', '2', '-1') bernilai benar; kosong, '0', `off`, `no`, `false`, dan teks lain
     * bernilai salah. `ini_get()` memberi '1' untuk `On` di php.ini, tetapi 'On' mentah bila disetel lewat `ini_set`.
     */
    private function phpIniBooleanTrue(string $value): bool
    {
        $value = strtolower(trim($value));

        if (in_array($value, ['on', 'yes', 'true'], true)) {
            return true;
        }

        return preg_match('/^[+-]?[0-9]+$/', $value) === 1 && trim($value, '+-0') !== '';
    }

    private function unreadable(string $key, string $label, PreflightInput $input): PreflightCheck
    {
        return new PreflightCheck($key, $label, PreflightStatus::Fail, 'server basis data tidak dapat dibaca (kode galat '.$input->serverErrorCode.')');
    }
}
