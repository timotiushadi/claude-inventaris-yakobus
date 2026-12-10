<?php

namespace Tests\Support;

use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Kotak pasir test skrip deploy (jalur D, checkpoint D.3, G-357): satu folder sementara berisi HOME palsu,
 * `DEPLOY_PATH`, docroot, `PHP_BIN` PALSU yang hanya mencatat argumennya, dan (bila diminta) `mariadb-dump`
 * serta pembungkus `ln`/`mv`/`rm` yang mencatat lalu meneruskan ke perintah asli. `remote.sh` dan
 * `build-package.sh` dijalankan dengan bash SUNGGUHAN di dalamnya; tidak ada server, jaringan, atau PHP sungguhan.
 *
 * Di Windows memakai bash Git for Windows (BUKAN bash WSL) dengan tautan simbolik asli
 * (`MSYS=winsymlinks:nativestrict`). Git Bash tidak punya izin berkas POSIX (`stat` selalu 644), jadi test
 * yang bergantung pada izin memakai {@see self::posixModesSupported()} dan dilewati di sana; seluruhnya
 * berjalan di Linux (CI dan kontainer).
 */
final class DeploySandbox
{
    public const RELEASE_ID = '20261202093000-abcdef123456';

    public const APP_URL = 'https://staging.example.test';

    /** Penanda rilis bawaan (nonce 32 heksa) yang dipasang `remote()`; `prepare` menolak tanpa penanda sah (D.4a). */
    public const MARKER = '0f1e2d3c4b5a69788796a5b4c3d2e1f0';

    private static ?string $bash = null;

    private static bool $bashSearched = false;

    private static ?bool $modes = null;

    /** @var array<string, string> */
    private static array $posixCache = [];

    /** Jalur asli (native) akar kotak pasir. */
    public readonly string $root;

    private function __construct(string $root)
    {
        $this->root = $root;
    }

    /** Alasan test harus dilewati, atau null bila kotak pasir dapat dipakai. */
    public static function unavailableReason(): ?string
    {
        if (self::bashBinary() === null) {
            return 'bash tidak ditemukan (Windows: butuh Git for Windows; bash WSL tidak dipakai).';
        }

        if (! preg_match('#^/[A-Za-z0-9._/-]+$#', self::posix(sys_get_temp_dir()))) {
            return 'Jalur folder sementara memuat karakter di luar [A-Za-z0-9._/-]; skrip deploy menolaknya.';
        }

        return null;
    }

    public static function make(): self
    {
        $reason = self::unavailableReason();

        if ($reason !== null) {
            throw new RuntimeException($reason);
        }

        $root = rtrim(sys_get_temp_dir(), '/\\').DIRECTORY_SEPARATOR.'deploy-'.bin2hex(random_bytes(6));
        $sandbox = new self($root);

        foreach (['home/apps/aset-staging/shared', 'home/apps/aset-staging/incoming', 'home/domains/staging.example.test', 'bin', 'stage'] as $directory) {
            mkdir($root.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $directory), 0777, true);
        }

        file_put_contents($sandbox->native('bin/php84'), self::fakePhp());
        $sandbox->sh('chmod +x "$ROOT/bin/php84"');
        file_put_contents($sandbox->native('log.txt'), '');

        return $sandbox;
    }

    public static function bashBinary(): ?string
    {
        if (self::$bashSearched) {
            return self::$bash;
        }

        self::$bashSearched = true;

        if (PHP_OS_FAMILY === 'Windows') {
            foreach ([getenv('ProgramFiles'), 'C:\\Program Files', 'C:\\Program Files (x86)'] as $base) {
                $candidate = is_string($base) ? $base.'\\Git\\usr\\bin\\bash.exe' : '';

                if ($candidate !== '' && is_file($candidate)) {
                    return self::$bash = $candidate;
                }
            }

            return self::$bash = null;
        }

        return self::$bash = (new ExecutableFinder)->find('bash');
    }

    /**
     * Jalur native -> bentuk POSIX KANONIK bash. Di Windows lewat `cygpath -u` (bukan sekadar `C:\x` menjadi
     * `/c/x`): folder sementara dipetakan MSYS ke `/tmp`, dan `readlink` mengembalikan bentuk kanonik itu.
     * Memakai bentuk lain membuat perbandingan jalur di skrip (readlink lawan DEPLOY_PATH) salah.
     */
    public static function posix(string $path): string
    {
        $path = str_replace('\\', '/', $path);

        if (PHP_OS_FAMILY !== 'Windows' || preg_match('#^([A-Za-z]):/(.*)$#', $path, $match) !== 1) {
            return $path;
        }

        if (isset(self::$posixCache[$path])) {
            return self::$posixCache[$path];
        }

        $process = new Process([(string) self::bashBinary(), '-c', 'cygpath -u "$1"', '_', $path]);
        $process->run();
        $converted = trim($process->getOutput());

        return self::$posixCache[$path] = ($process->isSuccessful() && $converted !== '')
            ? $converted
            : '/'.strtolower($match[1]).'/'.$match[2];
    }

    /**
     * Apakah `chmod` dan `stat -c %a` bekerja di folder sementara (Linux ya; Git Bash di NTFS tidak).
     * Skrip deploy memeriksa izin .env dan .my.cnf, jadi test yang menjalankan `prepare` hanya bermakna bila ya.
     */
    public static function posixModesSupported(): bool
    {
        if (self::$modes !== null) {
            return self::$modes;
        }

        $reason = self::unavailableReason();

        if ($reason !== null) {
            return self::$modes = false;
        }

        $probe = rtrim(sys_get_temp_dir(), '/\\').DIRECTORY_SEPARATOR.'modeprobe-'.bin2hex(random_bytes(4));
        file_put_contents($probe, 'x');

        try {
            $process = new Process([(string) self::bashBinary(), '-c', 'chmod 600 "$1" && stat -c %a "$1"', '_', self::posix($probe)]);
            $process->run();

            return self::$modes = trim($process->getOutput()) === '600';
        } finally {
            @unlink($probe);
        }
    }

    public function native(string $relative): string
    {
        return $this->root.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
    }

    public function posixPath(string $relative = ''): string
    {
        return self::posix($this->root).($relative === '' ? '' : '/'.$relative);
    }

    public function home(): string
    {
        return $this->posixPath('home');
    }

    public function deployPath(): string
    {
        return $this->posixPath('home/apps/aset-staging');
    }

    public function docrootPath(): string
    {
        return $this->posixPath('home/domains/staging.example.test/public_html');
    }

    public function phpBin(): string
    {
        return $this->posixPath('bin/php84');
    }

    /**
     * Jalankan skrip shell di akar kotak pasir ($ROOT = akar, $DEPLOY = DEPLOY_PATH). Untuk menyiapkan keadaan dan
     * memeriksa hasil (readlink, ls, stat) dengan perintah yang sama dengan yang dipakai skrip deploy.
     *
     * @return array{exit: int, out: string, err: string}
     */
    public function sh(string $script, ?string $stdin = null): array
    {
        $process = new Process([(string) self::bashBinary(), '-c', $script], $this->root, $this->baseEnv() + ['ROOT' => $this->posixPath(), 'DEPLOY' => $this->deployPath()]);
        $process->setTimeout(120);

        if ($stdin !== null) {
            $process->setInput($stdin);
        }

        $process->run();

        return ['exit' => (int) $process->getExitCode(), 'out' => $process->getOutput(), 'err' => $process->getErrorOutput()];
    }

    /** Keluaran (tanpa akhiran baris) dari perintah pemeriksa yang diharapkan berhasil. */
    public function shOut(string $script): string
    {
        $result = $this->sh($script);

        if ($result['exit'] !== 0) {
            throw new RuntimeException("Perintah kotak pasir gagal ({$result['exit']}): {$script}\n{$result['err']}");
        }

        return trim($result['out']);
    }

    /**
     * Jalankan `scripts/deploy/remote.sh <perintah> [id]`. `$env` menimpa/menambah variabel (nilai false =
     * hapus). `$recorders` memasang pembungkus `ln`/`mv`/`rm` yang mencatat ke log.
     *
     * @param  array<string, string|false>  $env
     * @return array{exit: int, out: string, err: string, output: string}
     */
    public function remote(string $command, ?string $releaseId = null, array $env = [], bool $recorders = false): array
    {
        $script = self::posix(dirname(__DIR__, 2).'/scripts/deploy/remote.sh');
        $args = $releaseId === null ? [$command] : [$command, $releaseId];

        return $this->runScript($script, $args, $env + [
            'DEPLOY_PATH' => $this->deployPath(),
            'PHP_BIN' => $this->phpBin(),
            'DOCROOT_PATH' => $this->docrootPath(),
            'APP_URL' => self::APP_URL,
            'EXPECT_ENV' => false,
            'RELEASE_MARKER' => self::MARKER,
        ], $recorders);
    }

    /**
     * @param  list<string>  $args
     * @param  array<string, string|false>  $env
     * @return array{exit: int, out: string, err: string, output: string}
     */
    public function runScript(string $scriptPosixPath, array $args, array $env = [], bool $recorders = false): array
    {
        if ($recorders) {
            $this->installRecorders();
        }

        // PATH diubah DI DALAM bash (bukan lewat env proses): di Windows, PATH campuran gaya Windows dan POSIX membingungkan.
        $wrapper = 'export ORIG_PATH="$PATH"; export PATH="$FAKEBIN:$PATH"; exec bash "$0" "$@"';

        $process = new Process([(string) self::bashBinary(), '-c', $wrapper, $scriptPosixPath, ...$args], $this->root, $env + $this->baseEnv());
        $process->setTimeout(180);
        $process->run();

        return [
            'exit' => (int) $process->getExitCode(),
            'out' => $process->getOutput(),
            'err' => $process->getErrorOutput(),
            'output' => $process->getOutput().$process->getErrorOutput(),
        ];
    }

    /**
     * @return array<string, string|false>
     */
    private function baseEnv(): array
    {
        return [
            'HOME' => $this->home(),
            'FAKEBIN' => $this->posixPath('bin'),
            'FAKE_LOG' => $this->posixPath('log.txt'),
            'MSYS' => 'winsymlinks:nativestrict',
            'FAKE_PHP_FAIL' => false,
            'FAKE_PHP_OLD' => false,
            'FAKE_BACKUP_FILE' => false,
            'FAKE_DUMP_FAIL' => false,
            'FAKE_LARAVEL_FILES' => false,
            'FAKE_CHMOD_FAIL' => false,
        ];
    }

    // ------------------------------------------------------------------ penyiapan keadaan

    public function writeEnvFile(int $mode = 600, string $content = "APP_NAME=Uji\nDB_DATABASE=inventory_stg\n"): void
    {
        file_put_contents($this->native('home/apps/aset-staging/shared/.env'), $content);
        $this->sh(sprintf('chmod %d "$DEPLOY/shared/.env"', $mode));
    }

    public function writeMyCnf(int $mode = 600): void
    {
        file_put_contents($this->native('home/apps/aset-staging/shared/.my.cnf'), "[client]\nuser=uji\n");
        $this->sh(sprintf('chmod %d "$DEPLOY/shared/.my.cnf"', $mode));
    }

    /**
     * Bangun paket rilis kecil di incoming/ (artisan, public/index.php, bootstrap), ditambah `$extraFiles`
     * (jalur relatif => isi).
     *
     * @param  array<string, string>  $extraFiles
     * @param  array<string, string>  $fileModes  jalur relatif => mode oktal yang dipasang SEBELUM paket dibuat
     *                                            (mis. berkas di public/ yang berizin eksekusi di paket)
     */
    public function stageRelease(string $id = self::RELEASE_ID, array $extraFiles = [], array $fileModes = []): void
    {
        $files = [
            'artisan' => "#!/usr/bin/env php\n",
            'public/index.php' => "<?php\n",
            'bootstrap/app.php' => "<?php\n",
            'bootstrap/cache/.gitignore' => "*\n!.gitignore\n",
        ] + $extraFiles;

        foreach ($files as $relative => $content) {
            $path = $this->native("stage/{$id}/{$relative}");

            if (! is_dir(dirname($path))) {
                mkdir(dirname($path), 0777, true);
            }

            file_put_contents($path, $content);
        }

        foreach ($fileModes as $relative => $mode) {
            $this->shOut(sprintf('chmod %s "$ROOT/stage/%s/%s"', $mode, $id, $relative));
        }

        $this->shOut(sprintf('mkdir -p "$DEPLOY/incoming" && tar -czf "$DEPLOY/incoming/release-%1$s.tar.gz" -C "$ROOT/stage/%1$s" .', $id));
    }

    /**
     * Folder rilis jadi (seolah hasil `prepare`) tanpa menjalankan skrip. Ikut membuat folder storage bersama
     * (`prepare` selalu membuatnya lebih dulu): `activate` dan `rollback` memasang izin rantai yang menyentuhnya.
     */
    public function makeRelease(string $id): void
    {
        $this->shOut(sprintf('mkdir -p "$DEPLOY/releases/%1$s/public" "$DEPLOY/shared/storage/app/public" && echo %1$s > "$DEPLOY/releases/%1$s/marker.txt"', $id));
    }

    /**
     * Rilis lama bergaya sebelum perbaikan izin (G-359): semua folder 750 dan berkas 640 (umask 027), termasuk rantai
     * releases dan shared yang tertutup bagi "other". Dipakai test rollback ke rilis buatan skrip lama.
     */
    public function makeLegacyRelease(string $id): void
    {
        $this->makeRelease($id);
        $this->shOut(sprintf(
            'mkdir -p "$DEPLOY/releases/%1$s/public/build" && : > "$DEPLOY/releases/%1$s/public/index.php" && : > "$DEPLOY/releases/%1$s/public/build/manifest.json" '
            .'&& find "$DEPLOY/releases/%1$s" -type d -exec chmod 750 {} + && find "$DEPLOY/releases/%1$s" -type f -exec chmod 640 {} + '
            .'&& chmod 750 "$DEPLOY/releases" "$DEPLOY/shared" "$DEPLOY/shared/storage" "$DEPLOY/shared/storage/app" "$DEPLOY/shared/storage/app/public"',
            $id,
        ));
    }

    public function setCurrent(string $id): void
    {
        $this->shOut(sprintf('ln -sfn "releases/%s" "$DEPLOY/current"', $id));
    }

    public function setPrevious(string $id): void
    {
        file_put_contents($this->native('home/apps/aset-staging/shared/previous_release'), $id."\n");
    }

    /** Buat docroot sebagai tautan ke `$target` (bawaan: current/public milik DEPLOY_PATH). */
    public function linkDocroot(?string $target = null): void
    {
        $this->shOut(sprintf('ln -sfn "%s" "%s"', $target ?? $this->deployPath().'/current/public', $this->docrootPath()));
    }

    /** Docroot berupa folder biasa (keadaan bawaan hosting sebelum runbook bagian 3), menggantikan tautan yang ada. */
    public function makeDocrootFolder(): void
    {
        $this->removeDocroot();
        $this->shOut(sprintf('mkdir -p "%s"', $this->docrootPath()));
    }

    /** Docroot tidak ada sama sekali (tautan maupun folder). */
    public function removeDocroot(): void
    {
        $this->shOut(sprintf('rm -rf "%s"', $this->docrootPath()));
    }

    // ------------------------------------------------------------------ pembacaan keadaan

    public function currentId(): ?string
    {
        $result = $this->sh('[ -L "$DEPLOY/current" ] && basename "$(readlink "$DEPLOY/current")"');

        return $result['exit'] === 0 ? trim($result['out']) : null;
    }

    public function previousId(): ?string
    {
        $result = $this->sh('[ -f "$DEPLOY/shared/previous_release" ] && cat "$DEPLOY/shared/previous_release"');

        return $result['exit'] === 0 ? trim($result['out']) : null;
    }

    /** @return list<string> */
    public function releaseIds(): array
    {
        $out = $this->sh('ls -1 "$DEPLOY/releases" 2>/dev/null');

        return array_values(array_filter(array_map('trim', explode("\n", $out['out']))));
    }

    public function exists(string $relativeToDeploy): bool
    {
        return $this->sh(sprintf('[ -e "$DEPLOY/%1$s" ] || [ -L "$DEPLOY/%1$s" ]', $relativeToDeploy))['exit'] === 0;
    }

    public function mode(string $relativeToDeploy): string
    {
        return $this->shOut(sprintf('stat -c %%a "$DEPLOY/%s"', $relativeToDeploy));
    }

    /**
     * Mode oktal (`stat -c %a`) setiap jalur relatif terhadap DEPLOY_PATH, dalam SATU pemanggilan.
     *
     * @param  list<string>  $relatives
     * @return array<string, string> jalur relatif => mode
     */
    public function modes(array $relatives): array
    {
        $quoted = implode(' ', array_map(fn (string $relative): string => '"$DEPLOY/'.$relative.'"', $relatives));
        $modes = [];

        foreach (explode("\n", $this->shOut('stat -c "%a %n" '.$quoted)) as $line) {
            [$mode, $path] = explode(' ', trim($line), 2);
            $modes[substr($path, strlen($this->deployPath()) + 1)] = $mode;
        }

        return $modes;
    }

    /**
     * Jalur (relatif terhadap DEPLOY_PATH, bukan tautan simbolik) di bawah `$under` yang memuat bit izin "other"
     * APA PUN (baca, tulis, atau telusur), kecuali pohon di `$prune`. Bagi web server di grup lain, hanya jalur
     * inilah yang dapat disentuhnya; rahasia tidak boleh ada di antaranya.
     *
     * @param  list<string>  $prune  jalur relatif yang dilewati beserta seluruh isinya
     * @return list<string>
     */
    public function otherAccessible(string $under, array $prune = []): array
    {
        $pruneExpression = $prune === []
            ? ''
            : '\( '.implode(' -o ', array_map(fn (string $path): string => '-path "$DEPLOY/'.$path.'"', $prune)).' \) -prune -o ';

        $out = $this->shOut(sprintf('find "$DEPLOY/%s" %s! -type l -perm /007 -print | sort', $under, $pruneExpression));

        return $out === ''
            ? []
            : array_map(fn (string $path): string => substr($path, strlen($this->deployPath()) + 1), explode("\n", $out));
    }

    /** @return list<string> */
    public function logLines(): array
    {
        $content = (string) file_get_contents($this->native('log.txt'));

        return array_values(array_filter(array_map('trim', explode("\n", $content)), fn (string $line): bool => $line !== ''));
    }

    /** Baris log PHP palsu yang memuat "artisan", tanpa awalan "php " dan akhiran " @folder". */
    public function artisanCalls(): array
    {
        $calls = [];

        foreach ($this->logLines() as $line) {
            if (preg_match('/^php (artisan .*?) @(\S+)$/', $line, $match) === 1) {
                $calls[] = $match[1];
            }
        }

        return $calls;
    }

    public function destroy(): void
    {
        // `rm -rf` bash tidak mengikuti tautan simbolik (di Windows PHP `rmdir` pada tautan folder bermasalah).
        $this->sh('rm -rf "$ROOT"');
    }

    // ------------------------------------------------------------------ perkakas palsu

    /** Pembungkus ln/mv/rm: tulis ke log lalu jalankan perintah asli (PATH asli di ORIG_PATH). */
    public function installRecorders(): void
    {
        foreach (['ln', 'mv', 'rm'] as $tool) {
            file_put_contents($this->native("bin/{$tool}"), <<<BASH
                #!/usr/bin/env bash
                echo "{$tool} \$*" >> "\$FAKE_LOG"
                export PATH="\$ORIG_PATH"
                exec {$tool} "\$@"
                BASH);
        }

        $this->sh('chmod +x "$ROOT"/bin/ln "$ROOT"/bin/mv "$ROOT"/bin/rm');
    }

    /**
     * `chmod` yang GAGAL (exit 1) bila argumennya memuat nilai `FAKE_CHMOD_FAIL`, selain itu meneruskan ke `chmod`
     * asli. Berlaku juga bagi `find -exec chmod` (find mencari chmod lewat PATH). Dipakai membuktikan bahwa kegagalan
     * chmod menghentikan skrip, bukan ditelan.
     */
    public function installChmodGuard(): void
    {
        file_put_contents($this->native('bin/chmod'), <<<'BASH'
            #!/usr/bin/env bash
            if [[ -n ${FAKE_CHMOD_FAIL:-} && "$*" == *"$FAKE_CHMOD_FAIL"* ]]; then
                echo "chmod palsu gagal: $*" >> "$FAKE_LOG"
                exit 1
            fi
            export PATH="$ORIG_PATH"
            exec chmod "$@"
            BASH);
        $this->sh('chmod +x "$ROOT/bin/chmod"');
    }

    public function installDumper(): void
    {
        file_put_contents($this->native('bin/mariadb-dump'), <<<'BASH'
            #!/usr/bin/env bash
            echo "mariadb-dump $*" >> "$FAKE_LOG"
            [[ ${FAKE_DUMP_FAIL:-} == "1" ]] && exit 1
            echo "-- cadangan palsu"
            BASH);
        $this->sh('chmod +x "$ROOT/bin/mariadb-dump"');
    }

    private static function fakePhp(): string
    {
        return <<<'BASH'
            #!/usr/bin/env bash
            # PHP palsu: mencatat argumen dan folder kerja, tidak menjalankan apa pun.
            log="${FAKE_LOG:?}"

            # Pemeriksaan versi PHP_BIN oleh remote.sh (php -r 'exit(PHP_VERSION_ID >= 80400 ? 0 : 1);').
            if [[ ${1:-} == "-r" ]]; then
                [[ ${FAKE_PHP_OLD:-} == "1" ]] && exit 1
                exit 0
            fi

            args="$*"
            echo "php $args @${PWD##*/}" >> "$log"

            if [[ $args == "artisan migrate --force" ]]; then
                if [[ -n ${FAKE_BACKUP_FILE:-} && -f $FAKE_BACKUP_FILE ]]; then
                    echo "migrate-saw-backup=yes" >> "$log"
                else
                    echo "migrate-saw-backup=no" >> "$log"
                fi
            fi

            if [[ -n ${FAKE_PHP_FAIL:-} && $args == *"$FAKE_PHP_FAIL"* ]]; then
                exit 1
            fi

            # Berkas yang ditulis artisan sungguhan ke dalam rilis (dengan umask skrip deploy yang diwarisi):
            # `optimize` menulis konfigurasi ter-cache (memuat rahasia) ke bootstrap/cache; `storage:link` membuat
            # tautan public/storage ke storage/app/public (lewat tautan storage rilis, seperti Laravel).
            if [[ ${FAKE_LARAVEL_FILES:-} == "1" ]]; then
                [[ $args == "artisan optimize" ]] && echo "<?php return ['key' => 'RAHASIA'];" > bootstrap/cache/config.php
                if [[ $args == "artisan storage:link" ]]; then
                    ln -sfn "$PWD/storage/app/public" public/storage
                    echo "ditulis artisan" > public/dibuat-artisan.txt
                fi
            fi

            exit 0
            BASH;
    }
}
