<?php

namespace Tests\Support;

use Symfony\Component\Yaml\Yaml;

/**
 * Penjaga statis workflow deploy (jalur D, checkpoint D.3, G-357, W1-W13 dan W16-W18; W14 dan W15 adalah test
 * tunggal di {@see DeployWorkflowGuardTest}). Setiap aturan adalah fungsi murni atas hasil parse YAML (dan teks
 * mentahnya) yang mengembalikan daftar pelanggaran; kosong = lulus. Repo ini PUBLIK: workflow yang salah tulis
 * dapat membocorkan rahasia SSH ke kode dari fork, jadi tiap aturan punya fixture salah di
 * `tests/Fixtures/Workflows/invalid/` yang WAJIB tertangkap, dengan potongan pesan pelanggaran yang diharapkan
 * (baris `# Diharapkan:` di fixture).
 */
final class WorkflowGuard
{
    /** Aturan yang berlaku atas satu berkas workflow deploy (selain W2, W10, dan W16 yang memindai banyak berkas). */
    public const RULES = ['W1', 'W3', 'W4', 'W5', 'W6', 'W7', 'W8', 'W9', 'W11', 'W12', 'W13', 'W16', 'W17', 'W18'];

    /** Variable repo (`vars.*`) yang boleh dibaca workflow mana pun; selain ini harus `secrets.*` (W16). */
    public const ALLOWED_VARS = ['STAGING_DEPLOY_ENABLED', 'PHP_BIN', 'APP_URL'];

    /** Kunci `env` yang nilainya jalur server dan harus persis `${{ secrets.<KUNCI> }}` (W16). */
    private const SERVER_PATH_KEYS = ['DEPLOY_PATH', 'DOCROOT_PATH'];

    private const IF_PARTS = [
        "vars.STAGING_DEPLOY_ENABLED == 'true'",
        "github.event.workflow_run.conclusion == 'success'",
        "github.event.workflow_run.event == 'push'",
        "github.event.workflow_run.head_branch == 'main'",
        'github.event.workflow_run.head_repository.full_name == github.repository',
    ];

    /**
     * @return array<string, mixed>
     */
    public static function parse(string $raw): array
    {
        $parsed = Yaml::parse($raw);

        return is_array($parsed) ? $parsed : [];
    }

    /**
     * @param  array<string, mixed>  $workflow
     * @return list<string>
     */
    public static function check(string $rule, array $workflow, string $raw): array
    {
        return match ($rule) {
            'W1' => self::w1($workflow),
            'W2' => self::w2($workflow),
            'W3' => self::w3($workflow, $raw),
            'W4' => self::w4($workflow),
            'W5' => self::w5($workflow),
            'W6' => self::w6($workflow),
            'W7' => self::w7($workflow),
            'W8' => self::w8($raw),
            'W9' => self::w9($workflow),
            'W11' => self::w11($workflow),
            'W12' => self::w12($workflow),
            'W13' => self::w13($workflow),
            'W16' => self::w16($workflow, $raw),
            'W17' => self::w17($workflow),
            'W18' => self::w18($workflow),
            default => ["aturan tidak dikenal: {$rule}"],
        };
    }

    /**
     * W1: pemicu HANYA `workflow_run` dari workflow `tests`, selesai (`completed`), cabang `main`. Tanpa
     * `pull_request`, `pull_request_target`, `push`, `workflow_dispatch`, atau pemicu lain.
     *
     * @param  array<string, mixed>  $workflow
     * @return list<string>
     */
    public static function w1(array $workflow): array
    {
        // Symfony Yaml membaca `on` sebagai string 'on'; parser YAML 1.1 membacanya sebagai boolean true.
        $on = $workflow['on'] ?? $workflow[1] ?? null;

        if (! is_array($on)) {
            return ['kunci `on` tidak ada atau bukan peta pemicu'];
        }

        $violations = [];

        if (array_keys($on) !== ['workflow_run']) {
            $violations[] = 'pemicu harus HANYA workflow_run, ditemukan: '.implode(', ', array_map('strval', array_keys($on)));
        }

        $run = $on['workflow_run'] ?? null;

        if (! is_array($run)) {
            return [...$violations, 'workflow_run tidak ada'];
        }

        foreach (['workflows' => ['tests'], 'types' => ['completed'], 'branches' => ['main']] as $key => $expected) {
            if (($run[$key] ?? null) !== $expected) {
                $violations[] = "workflow_run.{$key} harus ".json_encode($expected);
            }
        }

        return $violations;
    }

    /**
     * W2: setiap `uses:` (langkah maupun job) memakai `pemilik/repo[/jalur]@<40 heksa>`. Berlaku untuk SEMUA
     * workflow, bukan hanya deploy.
     *
     * @param  array<string, mixed>  $workflow
     * @return list<string>
     */
    public static function w2(array $workflow): array
    {
        $violations = [];

        foreach (self::jobs($workflow) as $name => $job) {
            $uses = [];

            if (isset($job['uses']) && is_string($job['uses'])) {
                $uses[] = $job['uses'];
            }

            foreach (self::steps($job) as $step) {
                if (isset($step['uses']) && is_string($step['uses'])) {
                    $uses[] = $step['uses'];
                }
            }

            foreach ($uses as $reference) {
                if (preg_match('#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+(/[A-Za-z0-9_./-]+)?@[0-9a-f]{40}$#', $reference) !== 1) {
                    $violations[] = "job {$name}: uses tidak diikat ke SHA 40 heksa: {$reference}";
                }
            }
        }

        return $violations;
    }

    /**
     * W3: `permissions` tingkat atas ada dan KOSONG (`{}`); tidak ada izin `write` di mana pun.
     *
     * @param  array<string, mixed>  $workflow
     * @return list<string>
     */
    public static function w3(array $workflow, string $raw): array
    {
        $violations = [];

        if (! array_key_exists('permissions', $workflow) || $workflow['permissions'] !== []) {
            $violations[] = 'permissions tingkat atas harus ada dan kosong';
        }

        if (preg_match('/^permissions:\s*\{\}\s*$/m', $raw) !== 1) {
            $violations[] = 'permissions tingkat atas harus ditulis `permissions: {}`';
        }

        $levels = ['(workflow)' => $workflow['permissions'] ?? null];

        foreach (self::jobs($workflow) as $name => $job) {
            $levels["job {$name}"] = $job['permissions'] ?? null;
        }

        foreach ($levels as $where => $permissions) {
            if (is_string($permissions) && str_contains($permissions, 'write')) {
                $violations[] = "{$where}: permissions {$permissions}";
            }

            if (is_array($permissions)) {
                foreach ($permissions as $scope => $level) {
                    if (is_string($level) && $level === 'write') {
                        $violations[] = "{$where}: izin {$scope}: write";
                    }
                }
            }
        }

        return $violations;
    }

    /**
     * W4: job `build` hanya jalan bila kelima syarat terpenuhi (saklar, hijau, push, cabang main, repo sendiri),
     * digabung dengan AND saja; job `deploy` bergantung pada `build` dan tidak membatalkan syarat itu sendiri.
     *
     * @param  array<string, mixed>  $workflow
     * @return list<string>
     */
    public static function w4(array $workflow): array
    {
        $violations = [];
        $jobs = self::jobs($workflow);
        $condition = $jobs['build']['if'] ?? null;

        if (! is_string($condition)) {
            return ['job build tidak punya `if`'];
        }

        $normalized = preg_replace('/\s+/', ' ', $condition) ?? '';

        foreach (self::IF_PARTS as $part) {
            if (! str_contains($normalized, $part)) {
                $violations[] = "if job build tidak memuat: {$part}";
            }
        }

        if (str_contains($normalized, '||')) {
            $violations[] = 'if job build tidak boleh memuat OR (||)';
        }

        $needs = $jobs['deploy']['needs'] ?? null;

        if ($needs !== 'build' && $needs !== ['build']) {
            $violations[] = 'job deploy harus `needs: build`';
        }

        $deployIf = $jobs['deploy']['if'] ?? null;

        if (is_string($deployIf) && (str_contains($deployIf, 'always()') || str_contains($deployIf, 'cancelled()'))) {
            $violations[] = 'if job deploy tidak boleh membatalkan syarat build (always/cancelled)';
        }

        return $violations;
    }

    /**
     * W5: HANYA job `deploy` memakai environment, dan namanya persis `Staging`; rahasia hanya disebut di job itu.
     *
     * @param  array<string, mixed>  $workflow
     * @return list<string>
     */
    public static function w5(array $workflow): array
    {
        $violations = [];

        foreach (self::jobs($workflow) as $name => $job) {
            $environment = $job['environment'] ?? null;
            $environmentName = is_array($environment) ? ($environment['name'] ?? null) : $environment;
            $text = json_encode($job) ?: '';

            if ($name === 'deploy') {
                if ($environmentName !== 'Staging') {
                    $violations[] = 'environment job deploy harus persis `Staging`, ditemukan: '.json_encode($environmentName);
                }

                if (! str_contains($text, 'secrets.')) {
                    $violations[] = 'job deploy tidak menyebut secrets.* (rahasia harus dipakai di sini)';
                }

                continue;
            }

            if ($environment !== null) {
                $violations[] = "job {$name} tidak boleh memakai environment";
            }

            if (str_contains($text, 'secrets.') || str_contains($text, 'secrets:')) {
                $violations[] = "job {$name} tidak boleh menyebut secrets";
            }
        }

        $topLevel = json_encode($workflow['env'] ?? []) ?: '';

        if (str_contains($topLevel, 'secrets.')) {
            $violations[] = 'env tingkat workflow tidak boleh memuat secrets';
        }

        return $violations;
    }

    /**
     * W6: tidak ada `${{` di dalam `run:` mana pun (nilai konteks hanya lewat `env:`).
     *
     * @param  array<string, mixed>  $workflow
     * @return list<string>
     */
    public static function w6(array $workflow): array
    {
        $violations = [];

        foreach (self::jobs($workflow) as $name => $job) {
            foreach (self::steps($job) as $index => $step) {
                if (isset($step['run']) && is_string($step['run']) && str_contains($step['run'], '${{')) {
                    $violations[] = "job {$name} langkah #{$index}: `\${{` di dalam run";
                }
            }
        }

        return $violations;
    }

    /**
     * W7: setiap langkah checkout mengambil `head_sha` workflow_run (commit yang sudah diuji, bukan cabang yang
     * bisa bergerak) dan `persist-credentials: false`.
     *
     * @param  array<string, mixed>  $workflow
     * @return list<string>
     */
    public static function w7(array $workflow): array
    {
        $violations = [];
        $found = false;

        foreach (self::jobs($workflow) as $name => $job) {
            foreach (self::steps($job) as $index => $step) {
                if (! isset($step['uses']) || ! str_starts_with((string) $step['uses'], 'actions/checkout@')) {
                    continue;
                }

                $found = true;
                $with = is_array($step['with'] ?? null) ? $step['with'] : [];

                if (($with['ref'] ?? null) !== '${{ github.event.workflow_run.head_sha }}') {
                    $violations[] = "job {$name} langkah #{$index}: checkout harus ref = workflow_run.head_sha";
                }

                if (($with['persist-credentials'] ?? null) !== false) {
                    $violations[] = "job {$name} langkah #{$index}: checkout harus persist-credentials: false";
                }
            }
        }

        if (! $found) {
            $violations[] = 'tidak ada langkah checkout';
        }

        return $violations;
    }

    /**
     * W8: SSH selalu `StrictHostKeyChecking=yes` dengan known_hosts dari rahasia; tanpa ssh-keyscan, tanpa
     * mematikan pemeriksaan kunci host, tanpa known_hosts ke /dev/null.
     *
     * @return list<string>
     */
    public static function w8(string $raw): array
    {
        $violations = [];

        if (! str_contains($raw, 'StrictHostKeyChecking=yes')) {
            $violations[] = 'StrictHostKeyChecking=yes tidak ada';
        }

        if (preg_match('/StrictHostKeyChecking[= ]+(no|accept-new|off)\b/i', $raw) === 1) {
            $violations[] = 'StrictHostKeyChecking dilonggarkan';
        }

        if (str_contains($raw, 'ssh-keyscan')) {
            $violations[] = 'ssh-keyscan dilarang (kunci host harus dari rahasia)';
        }

        if (preg_match('#UserKnownHostsFile=/dev/null#', $raw) === 1) {
            $violations[] = 'UserKnownHostsFile=/dev/null dilarang';
        }

        return $violations;
    }

    /**
     * W9: job `deploy` berantrean: `concurrency.group` tetap dan `cancel-in-progress: false` (deploy yang sedang
     * berjalan tidak boleh dibatalkan di tengah migrasi).
     *
     * @param  array<string, mixed>  $workflow
     * @return list<string>
     */
    public static function w9(array $workflow): array
    {
        $concurrency = self::jobs($workflow)['deploy']['concurrency'] ?? null;

        if (! is_array($concurrency)) {
            return ['job deploy tidak punya concurrency'];
        }

        $violations = [];

        if (($concurrency['group'] ?? null) !== 'deploy-staging') {
            $violations[] = 'concurrency.group harus deploy-staging';
        }

        if (($concurrency['cancel-in-progress'] ?? null) !== false) {
            $violations[] = 'cancel-in-progress harus false';
        }

        return $violations;
    }

    /**
     * W11: paket diverifikasi isinya SEBELUM diunggah, dan artefak hanya hidup sebentar (retention-days 1..3).
     *
     * @param  array<string, mixed>  $workflow
     * @return list<string>
     */
    public static function w11(array $workflow): array
    {
        $violations = [];
        $verifyAt = null;
        $uploadAt = null;
        $position = 0;

        foreach (self::steps(self::jobs($workflow)['build'] ?? []) as $step) {
            $position++;

            if (isset($step['run']) && is_string($step['run']) && str_contains($step['run'], 'build-package.sh verify')) {
                $verifyAt ??= $position;
            }

            if (isset($step['uses']) && str_starts_with((string) $step['uses'], 'actions/upload-artifact@')) {
                $uploadAt ??= $position;
                $retention = $step['with']['retention-days'] ?? null;

                if (! is_int($retention) || $retention < 1 || $retention > 3) {
                    $violations[] = 'retention-days artefak harus 1 sampai 3';
                }
            }
        }

        if ($verifyAt === null) {
            $violations[] = 'tidak ada langkah verifikasi isi paket (build-package.sh verify)';
        }

        if ($uploadAt === null) {
            $violations[] = 'tidak ada langkah unggah artefak';
        }

        if ($verifyAt !== null && $uploadAt !== null && $verifyAt > $uploadAt) {
            $violations[] = 'verifikasi isi paket harus SEBELUM unggah';
        }

        return $violations;
    }

    /**
     * W12: tidak ada `echo`/`printf`/`cat` yang mencetak DEPLOY_PATH atau DOCROOT_PATH, kecuali pendaftaran
     * penyamaran (`::add-mask::`). Log Actions repo publik memuat nama pengguna hosting di jalur itu.
     *
     * @param  array<string, mixed>  $workflow
     * @return list<string>
     */
    public static function w12(array $workflow): array
    {
        $violations = [];

        foreach (self::jobs($workflow) as $name => $job) {
            foreach (self::steps($job) as $index => $step) {
                foreach (preg_split('/\R/', (string) ($step['run'] ?? '')) ?: [] as $line) {
                    // Substitusi perintah $(...) dibuang (dipakai menyusun perintah SSH, bukan dicetak); sisanya dipecah per perintah.
                    $line = preg_replace('/\$\((?:[^()]++|\((?:[^()]++)*\))*\)/', '', $line) ?? '';

                    foreach (preg_split('/\|\||&&|;|\|/', $line) ?: [] as $segment) {
                        $segment = ltrim(trim($segment), '{ ');

                        if (preg_match('/^(echo|printf|cat)\b/', $segment) !== 1 || str_contains($segment, '::add-mask::')) {
                            continue;
                        }

                        // Yang dilarang adalah NILAI jalur ($DEPLOY_PATH), bukan menyebut nama variabelnya di pesan galat.
                        if (preg_match('/\$\{?(DEPLOY_PATH|DOCROOT_PATH)\b/', $segment) === 1) {
                            $violations[] = "job {$name} langkah #{$index}: mencetak jalur server: {$segment}";
                        }
                    }
                }
            }
        }

        return $violations;
    }

    /**
     * W13: job deploy menyamarkan jalur server DAN memeriksa bentuk DEPLOY_PATH (/home/<pengguna>/apps/<nama>)
     * SEBELUM langkah SSH apa pun.
     *
     * @param  array<string, mixed>  $workflow
     * @return list<string>
     */
    public static function w13(array $workflow): array
    {
        $violations = [];
        $maskAt = null;
        $regexAt = null;
        $sshAt = null;
        $position = 0;

        foreach (self::steps(self::jobs($workflow)['deploy'] ?? []) as $step) {
            $position++;
            $run = (string) ($step['run'] ?? '');

            if (str_contains($run, '::add-mask::$DEPLOY_PATH')) {
                $maskAt ??= $position;
            }

            if (str_contains($run, '^/home/[a-z0-9]+/apps/[a-z0-9-]+$')) {
                $regexAt ??= $position;
            }

            if (str_contains($run, 'ssh ') || str_contains($run, 'scp ') || str_contains($run, 'ssh-keygen')) {
                $sshAt ??= $position;
            }
        }

        if ($maskAt === null) {
            $violations[] = 'DEPLOY_PATH tidak disamarkan (::add-mask::)';
        }

        if ($regexAt === null) {
            $violations[] = 'bentuk DEPLOY_PATH tidak diperiksa dengan ^/home/[a-z0-9]+/apps/[a-z0-9-]+$';
        }

        if ($sshAt === null) {
            $violations[] = 'tidak ada langkah SSH';
        } elseif (($maskAt ?? PHP_INT_MAX) > $sshAt || ($regexAt ?? PHP_INT_MAX) > $sshAt) {
            $violations[] = 'penyamaran dan pemeriksaan DEPLOY_PATH harus SEBELUM langkah SSH pertama';
        }

        return $violations;
    }

    /**
     * W16: nilai jalur server TIDAK BOLEH berasal dari `vars.*` di workflow mana pun. GitHub mencetak nilai `env:`
     * yang bukan rahasia di kepala log setiap langkah, dan log repo publik terbuka bagi siapa saja, sedangkan jalur
     * memuat nama pengguna hosting; rahasia tampil `***`. Tiga lapis: (1) setiap `vars.<NAMA>` di teks (selain baris
     * komentar) harus salah satu {@see self::ALLOWED_VARS} (nama konteks tanpa membedakan huruf besar-kecil, seperti
     * GitHub); (2) konteks `vars` tidak boleh dipakai selain lewat `vars.<NAMA>` bernama: akses indeks (`vars['X']`),
     * objek utuh (`toJSON(vars)`, `vars )`), filter `vars.*`, dan `vars . X` dengan spasi ditolak, baik di dalam
     * `${{ ... }}` maupun di nilai `if:` (yang berupa ekspresi tanpa `${{ }}`); (3) kunci `env` DEPLOY_PATH dan
     * DOCROOT_PATH, di tingkat workflow, job, maupun langkah, harus persis `${{ secrets.<KUNCI> }}` (bukan nilai
     * harfiah dan bukan `vars`).
     *
     * @param  array<string, mixed>  $workflow
     * @return list<string>
     */
    public static function w16(array $workflow, string $raw): array
    {
        $violations = [];
        $code = implode("\n", array_filter(preg_split('/\R/', $raw) ?: [], fn (string $line): bool => ! str_starts_with(ltrim($line), '#')));

        preg_match_all('/\bvars\.([A-Za-z0-9_]+)/i', $code, $matches);

        $allowed = array_map('strtoupper', self::ALLOWED_VARS);

        foreach (array_unique($matches[1]) as $name) {
            if (! in_array(strtoupper($name), $allowed, true)) {
                $violations[] = "vars.{$name} tidak diizinkan (hanya ".implode(', ', self::ALLOWED_VARS).'); jalur server dan kredensial harus secrets.*';
            }
        }

        // Konteks `vars` yang tidak diikuti `.<nama>`: indeks, objek utuh, filter `.*`, atau spasi sebelum titik. Diperiksa di
        // badan setiap `${{ }}` dan di setiap nilai `if:` (ekspresi tanpa pembungkus). `vars` sesudah titik atau huruf
        // (mis. `steps.x.outputs.vars`, `devars`) bukan konteks `vars`.
        $expressions = [];

        if (preg_match_all('/\$\{\{(.*?)\}\}/s', $code, $found) > 0) {
            $expressions = $found[1];
        }

        foreach (self::jobs($workflow) as $job) {
            if (is_string($job['if'] ?? null)) {
                $expressions[] = $job['if'];
            }

            foreach (self::steps($job) as $step) {
                if (is_string($step['if'] ?? null)) {
                    $expressions[] = $step['if'];
                }
            }
        }

        foreach ($expressions as $expression) {
            if (preg_match('/(?<![.\w])vars(?!\.[A-Za-z_]|\w)/i', $expression) === 1) {
                $violations[] = 'konteks vars dipakai tanpa nama (indeks vars[...], objek utuh seperti toJSON(vars), vars.*, atau spasi sebelum titik): '.trim((string) preg_replace('/\s+/', ' ', $expression));
            }
        }

        $envBlocks = ['(workflow)' => $workflow['env'] ?? null];

        foreach (self::jobs($workflow) as $name => $job) {
            $envBlocks["job {$name}"] = $job['env'] ?? null;

            foreach (self::steps($job) as $index => $step) {
                $envBlocks["job {$name} langkah #{$index}"] = $step['env'] ?? null;
            }
        }

        foreach ($envBlocks as $where => $env) {
            if (! is_array($env)) {
                continue;
            }

            foreach (self::SERVER_PATH_KEYS as $key) {
                if (array_key_exists($key, $env) && $env[$key] !== '${{ secrets.'.$key.' }}') {
                    $violations[] = "{$where}: {$key} harus persis \${{ secrets.{$key} }}";
                }
            }
        }

        return $violations;
    }

    /**
     * W17: hanya commit yang masih HEAD `main` yang dideploy. Langkah PERTAMA job `deploy` (sesudah antrean
     * `concurrency`) membandingkan `workflow_run.head_sha` dengan `git ls-remote <repo> refs/heads/main` dan menulis
     * output `current`; gagal membaca = gagal keras (tanpa `continue-on-error`, tanpa `|| true`); SETIAP langkah
     * sesudahnya hanya jalan bila `steps.<id>.outputs.current == 'true'` (tanpa OR yang membatalkan syarat).
     *
     * @param  array<string, mixed>  $workflow
     * @return list<string>
     */
    public static function w17(array $workflow): array
    {
        $steps = self::steps(self::jobs($workflow)['deploy'] ?? []);

        if ($steps === []) {
            return ['job deploy tidak punya langkah'];
        }

        $guard = $steps[0];
        $run = (string) ($guard['run'] ?? '');
        $id = $guard['id'] ?? null;
        $violations = [];

        if (! str_contains($run, 'git ls-remote')) {
            return ['langkah pertama job deploy harus membandingkan commit dengan HEAD main lewat git ls-remote'];
        }

        if (! str_contains($run, 'refs/heads/main')) {
            $violations[] = 'git ls-remote harus membaca refs/heads/main';
        }

        if (preg_match('/\$\{?HEAD_SHA\b/', $run) !== 1) {
            $violations[] = 'langkah pemeriksa HEAD tidak membandingkan dengan HEAD_SHA';
        }

        if (($guard['env']['HEAD_SHA'] ?? null) !== '${{ github.event.workflow_run.head_sha }}') {
            $violations[] = 'HEAD_SHA harus dari github.event.workflow_run.head_sha lewat env';
        }

        if (($guard['env']['REPO'] ?? null) !== '${{ github.repository }}') {
            $violations[] = 'REPO harus dari github.repository lewat env';
        }

        if (! is_string($id) || $id === '') {
            return [...$violations, 'langkah pemeriksa HEAD tidak punya id'];
        }

        foreach (['current=true', 'current=false', 'GITHUB_OUTPUT'] as $needle) {
            if (! str_contains($run, $needle)) {
                $violations[] = "langkah pemeriksa HEAD tidak menulis output ({$needle})";
            }
        }

        if (($guard['continue-on-error'] ?? false) !== false) {
            $violations[] = 'langkah pemeriksa HEAD tidak boleh continue-on-error';
        }

        if (isset($guard['if'])) {
            $violations[] = 'langkah pemeriksa HEAD tidak boleh bersyarat';
        }

        if (preg_match('/\|\|\s*(true|:)(?![A-Za-z0-9_-])/', $run) === 1) {
            $violations[] = 'kegagalan git ls-remote tidak boleh ditelan (|| true)';
        }

        // Pada baris `git ls-remote` (sesudah baris lanjutan digabung), apa pun sesudah `||` pertama hanya sah berupa
        // blok `{ ...; exit 1; }`. `|| echo lanjut`, `|| exit 0`, `|| { ...; }` tanpa exit 1 akan menelan galat jaringan
        // dan membiarkan langkah berikutnya jalan; `exit 1` di baris lain TIDAK menolong.
        foreach (preg_split('/\R/', (string) preg_replace('/\\\\\R\s*/', ' ', $run)) ?: [] as $line) {
            $at = strpos($line, 'git ls-remote');
            $or = $at === false ? false : strpos($line, '||', $at);

            if ($or === false) {
                continue;
            }

            $handler = trim(substr($line, $or + 2));

            if (preg_match('/^\{[^{}]*\bexit\s+1\b[^{}]*\}$/', $handler) !== 1 || preg_match('/\bexit\s+0\b/', $handler) === 1) {
                $violations[] = 'kegagalan git ls-remote tidak boleh ditelan: sesudah || hanya blok { ...; exit 1; } yang sah';
            }
        }

        if (! str_contains($run, 'exit 1')) {
            $violations[] = 'kegagalan membaca HEAD main harus berakhir exit 1';
        }

        $required = "steps.{$id}.outputs.current == 'true'";

        foreach (array_slice($steps, 1) as $offset => $step) {
            $condition = preg_replace('/\s+/', ' ', (string) ($step['if'] ?? '')) ?? '';
            $label = $step['name'] ?? '#'.($offset + 1);

            if (! str_contains($condition, $required)) {
                $violations[] = "langkah \"{$label}\" tidak bersyarat {$required}";
            }

            if (str_contains($condition, '||')) {
                $violations[] = "langkah \"{$label}\": syarat tidak boleh memuat OR (||)";
            }
        }

        return $violations;
    }

    /**
     * W18: pemeriksaan kesehatan dari runner (D.3, diperluas D.4a, G-362). (1) Penanda rilis: nonce dibangkitkan di
     * skrip job deploy dengan `openssl rand -hex 16` (bukan dari konteks workflow, yang dapat ditebak), diteruskan ke
     * server HANYA lewat env perintah jauh (`"RELEASE_MARKER=$RELEASE_MARKER"`), dan `wait_for_marker` (memanggil
     * `/up/release`) dipanggil SEBELUM `check_url` `/up`: rilis lama juga menjawab `/up` dengan 200 selama cache jalur
     * PHP belum kedaluwarsa. (2) Halaman yang diperiksa: `/up`, `/login`, `/build/manifest.json` (berkas statis hasil
     * build harus dilayani publik: umask 027 di server dapat membuat statis tak terbaca web server tanpa memengaruhi
     * halaman PHP), dan `/portal/masuk` (rute di luar grup web). (3) Kegagalan memicu rollback kode DAN menggagalkan job.
     *
     * @param  array<string, mixed>  $workflow
     * @return list<string>
     */
    public static function w18(array $workflow): array
    {
        $text = '';
        $violations = [];

        foreach (self::steps(self::jobs($workflow)['deploy'] ?? []) as $step) {
            $text .= "\n".(string) ($step['run'] ?? '');

            if (is_array($step['env'] ?? null) && array_key_exists('RELEASE_MARKER', $step['env'])) {
                $violations[] = 'RELEASE_MARKER tidak boleh datang dari env langkah atau konteks workflow; harus dibangkitkan di skrip dengan openssl rand -hex 16';
            }
        }

        if (preg_match('/^\s*RELEASE_MARKER=\$\(openssl rand -hex 16\)\s*$/m', $text) !== 1) {
            $violations[] = 'penanda rilis tidak dibangkitkan dengan RELEASE_MARKER=$(openssl rand -hex 16) di job deploy';
        }

        if (! str_contains($text, '"RELEASE_MARKER=$RELEASE_MARKER"')) {
            $violations[] = 'penanda rilis tidak diteruskan lewat env ("RELEASE_MARKER=$RELEASE_MARKER") ke remote.sh';
        }

        if (! str_contains($text, '/up/release?nc=')) {
            $violations[] = 'pemeriksaan kesehatan tidak membaca /up/release (penanda rilis)';
        }

        $poll = strpos($text, 'wait_for_marker "$APP_URL" "$RELEASE_MARKER"');
        $up = strpos($text, 'check_url "$APP_URL/up"');

        if ($poll === false) {
            $violations[] = 'polling penanda rilis tidak dipanggil (wait_for_marker "$APP_URL" "$RELEASE_MARKER")';
        } elseif ($up !== false && $poll > $up) {
            $violations[] = 'polling penanda rilis (/up/release) harus SEBELUM check_url /up';
        }

        foreach (['/up', '/login', '/build/manifest.json', '/portal/masuk'] as $path) {
            if (! str_contains($text, 'check_url "$APP_URL'.$path.'"')) {
                $violations[] = "pemeriksaan kesehatan tidak memeriksa {$path}";
            }
        }

        if (! str_contains($text, 'remote_script rollback')) {
            $violations[] = 'kegagalan kesehatan tidak memicu rollback';
        }

        if (preg_match('/^\s*verify_release \|\| exit 1\s*$/m', $text) !== 1) {
            $violations[] = 'kegagalan pemeriksaan kesehatan tidak menggagalkan job (verify_release || exit 1)';
        }

        return $violations;
    }

    /**
     * Pemindai identitas hosting untuk DOKUMEN publik (docs/**, CLAUDE.md, README.md): lebih sempit daripada
     * {@see self::secretViolations()} (tanpa IPv4 dan `set -x`, karena dokumen sah memuat nomor versi dan
     * membahas larangan itu), tetapi menangkap nama pengguna hosting dan jalur HOME nyata.
     *
     * @return list<string>
     */
    public static function publicDocumentViolations(string $text): array
    {
        // Dokumen boleh MEMBAHAS pola kebocoran ("tidak ada -----BEGIN", "ssh-ed25519 AAAA"), jadi pola kunci di sini
        // menuntut bahan kunci yang nyata (kepala PEM kunci pribadi; tubuh base64 sesudah AAAA), bukan sekadar nama pola.
        $patterns = [
            'kunci pribadi (-----BEGIN)' => '/-----BEGIN [A-Z0-9 ]*PRIVATE KEY-----/',
            'kunci publik SSH (ssh-... AAAA)' => '/\bssh-(ed25519|rsa|dss)\s+AAAA[A-Za-z0-9+\/]{8,}/',
            'kunci publik ECDSA (ecdsa-sha2-... AAAA)' => '/\becdsa-sha2-\S+\s+AAAA[A-Za-z0-9+\/]{8,}/',
            'APP_KEY=base64:' => '/APP_KEY\s*=\s*["\']?base64:[A-Za-z0-9+\/]{8,}/',
            'nama pengguna hosting (u + 9 angka)' => '/\bu[0-9]{9}\b/',
            'jalur HOME nyata (/home/<nama> tanpa pengganti)' => '#/home/(?!runner\b)[A-Za-z0-9][A-Za-z0-9._-]*#',
        ];

        $violations = [];

        foreach ($patterns as $label => $pattern) {
            if (preg_match($pattern, $text) === 1) {
                $violations[] = $label;
            }
        }

        return $violations;
    }

    /**
     * Pindai semua dokumen publik di bawah `$root` (docs/** berekstensi teks, CLAUDE.md, README.md). Mengembalikan
     * peta jalur relatif => pelanggaran (hanya yang bermasalah) dan jumlah berkas yang dipindai, supaya test dapat
     * memastikan pemindai benar-benar menjangkau dokumen (bukan hijau karena tidak menemukan apa pun).
     *
     * @return array{violations: array<string, list<string>>, scanned: int}
     */
    public static function scanPublicDocuments(string $root): array
    {
        $files = [];

        foreach (['CLAUDE.md', 'README.md'] as $name) {
            if (is_file($root.'/'.$name)) {
                $files[] = $root.'/'.$name;
            }
        }

        if (is_dir($root.'/docs')) {
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/docs', \FilesystemIterator::SKIP_DOTS));

            foreach ($iterator as $file) {
                if ($file->isFile() && in_array(strtolower($file->getExtension()), ['md', 'txt', 'example', 'yml', 'yaml', 'json'], true)) {
                    $files[] = $file->getPathname();
                }
            }
        }

        $violations = [];

        foreach ($files as $path) {
            $found = self::publicDocumentViolations((string) file_get_contents($path));

            if ($found !== []) {
                $violations[ltrim(str_replace([str_replace('\\', '/', $root), '\\'], ['', '/'], str_replace('\\', '/', $path)), '/')] = $found;
            }
        }

        return ['violations' => $violations, 'scanned' => count($files)];
    }

    /**
     * W10: pola rahasia yang tidak boleh ada di workflow, skrip deploy, dan dokumen deploy.
     *
     * @return list<string>
     */
    public static function secretViolations(string $text): array
    {
        $patterns = [
            'kunci pribadi (-----BEGIN)' => '/-----BEGIN/',
            'kunci publik SSH (ssh-... AAAA)' => '/\bssh-(ed25519|rsa|dss)\s+AAAA/',
            'kunci publik ECDSA (ecdsa-sha2-... AAAA)' => '/\becdsa-sha2-\S+\s+AAAA/',
            'APP_KEY=base64:' => '/APP_KEY\s*=\s*["\']?base64:/',
            // Alamat loopback (127.0.0.1) dan 0.0.0.0 sah: dipakai layanan CI di tests.yml, bukan alamat server.
            'alamat IPv4' => '/\b(?!127\.0\.0\.1\b|0\.0\.0\.0\b)(?:\d{1,3}\.){3}\d{1,3}\b/',
            'nama pengguna hosting (u + 9 angka)' => '/\bu[0-9]{9}\b/',
            'set -x (mencetak perintah dengan nilainya)' => '/\bset\s+-[a-wyz]*x/',
            'set -o xtrace' => '/\bset\s+-o\s+xtrace\b/',
        ];

        $violations = [];

        foreach ($patterns as $label => $pattern) {
            if (preg_match($pattern, $text) === 1) {
                $violations[] = $label;
            }
        }

        return $violations;
    }

    /**
     * @param  array<string, mixed>  $workflow
     * @return array<string, array<string, mixed>>
     */
    private static function jobs(array $workflow): array
    {
        $jobs = $workflow['jobs'] ?? [];

        return is_array($jobs) ? array_filter($jobs, 'is_array') : [];
    }

    /**
     * @param  array<string, mixed>  $job
     * @return list<array<string, mixed>>
     */
    private static function steps(array $job): array
    {
        $steps = $job['steps'] ?? [];

        return is_array($steps) ? array_values(array_filter($steps, 'is_array')) : [];
    }
}
