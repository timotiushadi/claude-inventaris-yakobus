<?php

namespace Tests\Support;

use Tests\Feature\Deploy\ProductionWorkflowGuardTest;

/**
 * Penjaga statis `.github/workflows/deploy-production.yml` (jalur D, checkpoint D.4c, G-365; aturan PW0-PW21, PW22 adalah
 * test meta di {@see ProductionWorkflowGuardTest}). Sama dengan {@see WorkflowGuard}: tiap aturan
 * fungsi murni atas hasil parse YAML dan teks mentahnya, mengembalikan daftar pelanggaran (kosong = lulus), dan tiap
 * aturan punya fixture salah di `tests/Fixtures/Workflows/production-invalid/` dengan baris `# Diharapkan:`.
 *
 * Aturan umum (W2, W6, W8, W10, W11, W12, W16, W18) DIPANGGIL dari {@see WorkflowGuard}, tidak disalin; aturan khusus
 * staging (W1, W4, W5, W7, W9, W13, W17) punya padanan sendiri di sini. Repo ini PUBLIK: produksi dipicu manual lewat
 * `workflow_dispatch`, jadi yang dijaga adalah (1) gerbang (sha masukan harus HEAD `main` dan `tests` hijau untuk sha itu),
 * (2) rahasia hanya di job `deploy` ber-environment `Production`, (3) masukan mentah tidak pernah mencapai job lain, dan
 * (4) kesamaan dengan `deploy.yml` (staging) selain pin nilai produksi.
 */
final class ProductionWorkflowGuard
{
    public const RULES = ['PW0', 'PW1', 'PW2', 'PW3', 'PW4', 'PW5', 'PW6', 'PW7', 'PW8', 'PW9', 'PW10', 'PW11', 'PW12', 'PW13', 'PW14', 'PW15', 'PW16', 'PW17', 'PW18', 'PW19', 'PW20', 'PW21'];

    /** Variable repo yang boleh dibaca workflow produksi (saklar staging TIDAK termasuk). */
    public const ALLOWED_VARS = ['APP_URL', 'PHP_BIN'];

    private const GATE_SHA_CHECK = '[[ $SHA =~ ^[0-9a-f]{40}$ ]]';

    private const GATE_OUTPUT_LINE = 'echo "sha=$SHA" >> "$GITHUB_OUTPUT"';

    /**
     * @param  array<string, mixed>  $workflow
     * @return list<string>
     */
    public static function check(string $rule, array $workflow, string $raw): array
    {
        return match ($rule) {
            'PW0' => self::pw0($workflow),
            'PW1' => self::pw1($workflow),
            'PW2' => WorkflowGuard::w2($workflow),
            'PW3' => self::pw3($workflow, $raw),
            'PW4' => self::pw4($workflow),
            'PW5' => self::pw5($workflow),
            'PW6' => WorkflowGuard::w6($workflow),
            'PW7' => self::pw7($workflow),
            'PW8' => WorkflowGuard::w8($raw),
            'PW9' => self::pw9($workflow),
            'PW10' => WorkflowGuard::secretViolations($raw),
            'PW11' => self::pw11($workflow),
            'PW12' => WorkflowGuard::w12($workflow),
            'PW13' => self::pw13($workflow),
            'PW14' => self::pw14($workflow),
            'PW15' => self::pw15($workflow),
            'PW16' => self::pw16($workflow, $raw),
            'PW17' => self::pw17($workflow),
            'PW18' => WorkflowGuard::w18($workflow),
            'PW19' => self::pw19($raw),
            'PW20' => self::pw20($workflow),
            'PW21' => self::pw21($raw),
            default => ["aturan tidak dikenal: {$rule}"],
        };
    }

    /** Akar repo (dua tingkat di atas `tests/Support`). */
    public static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    /**
     * @return array{0: array<string, mixed>, 1: string}
     */
    public static function staging(): array
    {
        $raw = (string) file_get_contents(self::root().'/.github/workflows/deploy.yml');

        return [WorkflowGuard::parse($raw), $raw];
    }

    /**
     * PW0: tepat tiga job, berurutan `gate`, `build`, `deploy`.
     *
     * @param  array<string, mixed>  $workflow
     * @return list<string>
     */
    public static function pw0(array $workflow): array
    {
        $keys = array_map('strval', array_keys(self::jobs($workflow)));

        return $keys === ['gate', 'build', 'deploy'] ? [] : ['job harus persis gate, build, deploy; ditemukan: '.implode(', ', $keys)];
    }

    /**
     * PW1: pemicu HANYA `workflow_dispatch` dengan SATU masukan `sha` (wajib, string, tanpa bawaan dan tanpa pilihan).
     *
     * @param  array<string, mixed>  $workflow
     * @return list<string>
     */
    public static function pw1(array $workflow): array
    {
        $on = $workflow['on'] ?? $workflow[1] ?? null;

        if (! is_array($on)) {
            return ['kunci `on` tidak ada atau bukan peta pemicu'];
        }

        $violations = [];

        if (array_keys($on) !== ['workflow_dispatch']) {
            $violations[] = 'pemicu harus HANYA workflow_dispatch, ditemukan: '.implode(', ', array_map('strval', array_keys($on)));
        }

        $inputs = is_array($on['workflow_dispatch'] ?? null) ? ($on['workflow_dispatch']['inputs'] ?? null) : null;

        if (! is_array($inputs) || array_keys($inputs) !== ['sha']) {
            return [...$violations, 'masukan workflow_dispatch harus persis satu: sha'];
        }

        $sha = is_array($inputs['sha']) ? $inputs['sha'] : [];

        if (($sha['required'] ?? null) !== true) {
            $violations[] = 'masukan sha harus wajib (required: true)';
        }

        if (($sha['type'] ?? null) !== 'string') {
            $violations[] = 'masukan sha harus bertipe string';
        }

        foreach (['default', 'options'] as $forbidden) {
            if (array_key_exists($forbidden, $sha)) {
                $violations[] = "masukan sha tidak boleh punya {$forbidden}";
            }
        }

        return $violations;
    }

    /**
     * PW3: `permissions` tingkat atas kosong; `gate` persis `actions: read`, `build` persis `contents: read`, `deploy`
     * kosong; tanpa izin `write` di mana pun.
     *
     * @param  array<string, mixed>  $workflow
     * @return list<string>
     */
    public static function pw3(array $workflow, string $raw): array
    {
        $violations = WorkflowGuard::w3($workflow, $raw);
        $jobs = self::jobs($workflow);

        foreach (['gate' => ['actions' => 'read'], 'build' => ['contents' => 'read'], 'deploy' => []] as $name => $expected) {
            if (($jobs[$name]['permissions'] ?? null) !== $expected) {
                $violations[] = "job {$name}: permissions harus persis ".($expected === [] ? '{} (kosong)' : json_encode($expected));
            }
        }

        return $violations;
    }

    /**
     * PW4: `gate` hanya jalan untuk `workflow_dispatch` dari `refs/heads/main` (AND saja); `build` bergantung pada `gate`;
     * `deploy` pada `gate` dan `build`; tidak ada `always()` atau `cancelled()` di `if` job mana pun.
     *
     * @param  array<string, mixed>  $workflow
     * @return list<string>
     */
    public static function pw4(array $workflow): array
    {
        $violations = [];
        $jobs = self::jobs($workflow);
        $condition = $jobs['gate']['if'] ?? null;

        if (! is_string($condition)) {
            $violations[] = 'job gate tidak punya `if`';
        } else {
            $normalized = preg_replace('/\s+/', ' ', $condition) ?? '';

            foreach (["github.event_name == 'workflow_dispatch'", "github.ref == 'refs/heads/main'"] as $part) {
                if (! str_contains($normalized, $part)) {
                    $violations[] = "if job gate tidak memuat: {$part}";
                }
            }

            if (str_contains($normalized, '||')) {
                $violations[] = 'if job gate tidak boleh memuat OR (||)';
            }
        }

        if (($jobs['build']['needs'] ?? null) !== 'gate' && ($jobs['build']['needs'] ?? null) !== ['gate']) {
            $violations[] = 'job build harus `needs: gate`';
        }

        if (($jobs['deploy']['needs'] ?? null) !== ['gate', 'build']) {
            $violations[] = 'job deploy harus `needs: [gate, build]`';
        }

        foreach ($jobs as $name => $job) {
            $if = $job['if'] ?? null;

            if (is_string($if) && (str_contains($if, 'always()') || str_contains($if, 'cancelled()'))) {
                $violations[] = "job {$name}: if tidak boleh memakai always() atau cancelled()";
            }
        }

        return $violations;
    }

    /**
     * PW5: HANYA `deploy` memakai environment, persis `Production` (huruf besar-kecil dihitung) dan menyebut `secrets.`;
     * `gate` dan `build` tanpa environment dan tanpa rahasia; `github.token` hanya sebagai env `GH_TOKEN` langkah gate.
     *
     * @param  array<string, mixed>  $workflow
     * @return list<string>
     */
    public static function pw5(array $workflow): array
    {
        $violations = [];

        foreach (self::jobs($workflow) as $name => $job) {
            $environment = $job['environment'] ?? null;
            $environmentName = is_array($environment) ? ($environment['name'] ?? null) : $environment;
            $text = json_encode($job) ?: '';

            if ($name === 'deploy') {
                if ($environmentName !== 'Production') {
                    $violations[] = 'environment job deploy harus persis `Production`, ditemukan: '.json_encode($environmentName);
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

        if (str_contains(json_encode($workflow['env'] ?? []) ?: '', 'secrets.')) {
            $violations[] = 'env tingkat workflow tidak boleh memuat secrets';
        }

        foreach (self::jobs($workflow) as $name => $job) {
            foreach (self::steps($job) as $index => $step) {
                $copy = $step;
                $allowed = $name === 'gate' && ($step['id'] ?? null) === 'gate';

                if ($allowed && is_array($copy['env'] ?? null) && ($copy['env']['GH_TOKEN'] ?? null) === '${{ github.token }}') {
                    unset($copy['env']['GH_TOKEN']);
                }

                if (str_contains(json_encode($copy) ?: '', 'github.token')) {
                    $violations[] = "job {$name} langkah #{$index}: github.token hanya boleh sebagai env GH_TOKEN langkah gate";
                }
            }
        }

        return $violations;
    }

    /**
     * PW7: checkout HANYA di job `build`, dengan `ref` = `needs.gate.outputs.sha` (bukan masukan mentah, bukan cabang) dan
     * `persist-credentials: false`.
     *
     * @param  array<string, mixed>  $workflow
     * @return list<string>
     */
    public static function pw7(array $workflow): array
    {
        $violations = [];
        $found = false;

        foreach (self::jobs($workflow) as $name => $job) {
            foreach (self::steps($job) as $index => $step) {
                if (! isset($step['uses']) || ! str_starts_with((string) $step['uses'], 'actions/checkout@')) {
                    continue;
                }

                if ($name !== 'build') {
                    $violations[] = "job {$name} langkah #{$index}: checkout hanya boleh di job build";

                    continue;
                }

                $found = true;
                $with = is_array($step['with'] ?? null) ? $step['with'] : [];

                if (($with['ref'] ?? null) !== '${{ needs.gate.outputs.sha }}') {
                    $violations[] = "job {$name} langkah #{$index}: checkout harus ref = needs.gate.outputs.sha";
                }

                if (($with['persist-credentials'] ?? null) !== false) {
                    $violations[] = "job {$name} langkah #{$index}: checkout harus persist-credentials: false";
                }
            }
        }

        if (! $found) {
            $violations[] = 'tidak ada langkah checkout di job build';
        }

        return $violations;
    }

    /**
     * PW9: `deploy` berantrean `deploy-production` dan tidak membatalkan deploy yang sedang berjalan.
     *
     * @param  array<string, mixed>  $workflow
     * @return list<string>
     */
    public static function pw9(array $workflow): array
    {
        $concurrency = self::jobs($workflow)['deploy']['concurrency'] ?? null;

        if (! is_array($concurrency)) {
            return ['job deploy tidak punya concurrency'];
        }

        $violations = [];

        if (($concurrency['group'] ?? null) !== 'deploy-production') {
            $violations[] = 'concurrency.group harus deploy-production';
        }

        if (($concurrency['cancel-in-progress'] ?? null) !== false) {
            $violations[] = 'cancel-in-progress harus false';
        }

        return $violations;
    }

    /**
     * PW11: aturan umum W11 (verifikasi sebelum unggah) DAN artefak persis `retention-days: 3` (rentang persetujuan).
     *
     * @param  array<string, mixed>  $workflow
     * @return list<string>
     */
    public static function pw11(array $workflow): array
    {
        $violations = WorkflowGuard::w11($workflow);

        foreach (self::steps(self::jobs($workflow)['build'] ?? []) as $step) {
            if (isset($step['uses']) && str_starts_with((string) $step['uses'], 'actions/upload-artifact@') && ($step['with']['retention-days'] ?? null) !== 3) {
                $violations[] = 'retention-days artefak produksi harus persis 3';
            }
        }

        return $violations;
    }

    /**
     * PW13: langkah validasi (yang menyamarkan DEPLOY_PATH) memuat TIGA pin nilai produksi sebagai pemeriksaan LITERAL utuh
     * yang menggagalkan job, dan semuanya SEBELUM langkah SSH pertama. Pemeriksaan literal utuh karena domain staging memuat
     * domain produksi sebagai akhiran.
     *
     * @param  array<string, mixed>  $workflow
     * @return list<string>
     */
    public static function pw13(array $workflow): array
    {
        $pins = [
            'pin DEPLOY_PATH berakhir aset-production tidak ada' => '/\[\[ \$\{DEPLOY_PATH##\*\/\} == aset-production \]\] \|\| \{[^{}]*\bexit 1\b[^{}]*\}/',
            'pin APP_URL https://aset.parokisaya.com (literal utuh) tidak ada' => '/\[\[ \$APP_URL == https:\/\/aset\.parokisaya\.com \]\] \|\| \{[^{}]*\bexit 1\b[^{}]*\}/',
            'pin host DOCROOT_PATH sama dengan host APP_URL tidak ada' => '/\[\[ \$DOCROOT_HOST == "\$\{APP_URL#https:\/\/\}" \]\] \|\| \{[^{}]*\bexit 1\b[^{}]*\}/',
        ];

        $violations = [];
        $validationAt = null;
        $sshAt = null;
        $run = '';
        $position = 0;

        foreach (self::steps(self::jobs($workflow)['deploy'] ?? []) as $step) {
            $position++;
            $text = (string) ($step['run'] ?? '');

            if ($validationAt === null && str_contains($text, '::add-mask::$DEPLOY_PATH')) {
                $validationAt = $position;
                $run = $text;
            }

            if ($sshAt === null && (str_contains($text, 'ssh ') || str_contains($text, 'scp ') || str_contains($text, 'ssh-keygen'))) {
                $sshAt = $position;
            }
        }

        if ($validationAt === null) {
            return ['tidak ada langkah validasi (::add-mask::$DEPLOY_PATH) di job deploy'];
        }

        foreach ($pins as $message => $pattern) {
            if (preg_match($pattern, $run) !== 1) {
                $violations[] = $message;
            }
        }

        if ($sshAt === null) {
            $violations[] = 'tidak ada langkah SSH';
        } elseif ($validationAt > $sshAt) {
            $violations[] = 'langkah validasi dan pin produksi harus SEBELUM langkah SSH pertama';
        }

        return $violations;
    }

    /**
     * PW14: gerbang. Satu langkah `gate` yang memeriksa bentuk sha SEBELUM git atau gh pertama, membaca `refs/heads/main`,
     * memanggil `actions/workflows/tests.yml/runs`, tidak menelan kegagalan jaringan, memuat `TESTS_FILTER` literal yang
     * menyaring sha, event push, cabang main, dan repo sendiri, serta menuntut kesimpulan `success`.
     *
     * @param  array<string, mixed>  $workflow
     * @return list<string>
     */
    public static function pw14(array $workflow): array
    {
        $steps = self::steps(self::jobs($workflow)['gate'] ?? []);

        if (count($steps) !== 1 || ($steps[0]['id'] ?? null) !== 'gate') {
            return ['job gate harus berisi tepat satu langkah dengan id gate'];
        }

        $step = $steps[0];
        $run = (string) ($step['run'] ?? '');
        $violations = [];

        $env = is_array($step['env'] ?? null) ? $step['env'] : [];
        $expectedEnv = ['SHA' => '${{ inputs.sha }}', 'REPO' => '${{ github.repository }}', 'GH_TOKEN' => '${{ github.token }}', 'GIT_TERMINAL_PROMPT' => '0'];

        if ($env !== $expectedEnv) {
            $violations[] = 'env langkah gate harus persis SHA, REPO, GH_TOKEN, GIT_TERMINAL_PROMPT dengan nilai baku';
        }

        $shaCheck = strpos($run, self::GATE_SHA_CHECK);
        $firstNetwork = min(array_filter([strpos($run, 'git ls-remote'), strpos($run, 'gh api')], fn (int|false $at): bool => $at !== false) ?: [PHP_INT_MAX]);

        if ($shaCheck === false || $shaCheck > $firstNetwork) {
            $violations[] = 'bentuk sha (40 heksa) harus diperiksa SEBELUM git atau gh pertama';
        }

        if (! str_contains($run, 'git ls-remote') || ! str_contains($run, 'refs/heads/main')) {
            $violations[] = 'gerbang harus membaca refs/heads/main lewat git ls-remote';
        }

        if (! str_contains($run, 'repos/$REPO/actions/workflows/tests.yml/runs')) {
            $violations[] = 'gerbang harus memanggil actions/workflows/tests.yml/runs';
        }

        foreach (preg_split('/\R/', (string) preg_replace('/\\\\\R\s*/', ' ', $run)) ?: [] as $line) {
            foreach (['git ls-remote', 'gh api'] as $command) {
                $at = strpos($line, $command);
                $or = $at === false ? false : strpos($line, '||', $at);

                if ($or === false) {
                    continue;
                }

                $handler = trim(substr($line, $or + 2));

                if (preg_match('/^\{[^{}]*\bexit\s+1\b[^{}]*\}$/', $handler) !== 1 || preg_match('/\bexit\s+0\b/', $handler) === 1) {
                    $violations[] = "kegagalan {$command} tidak boleh ditelan: sesudah || hanya blok { ...; exit 1; } yang sah";
                }
            }
        }

        if (preg_match("/^\s*TESTS_FILTER='[^']+'\s*$/ms", $run) !== 1) {
            $violations[] = 'gerbang tidak punya TESTS_FILTER literal (program jq tetap, tanpa nilai konteks)';
        } else {
            foreach (['.head_sha == $sha', '.event == "push"', '.head_branch == "main"', '.head_repository.full_name == $repo', '.github/workflows/tests.yml'] as $needle) {
                if (! str_contains($run, $needle)) {
                    $violations[] = "TESTS_FILTER tidak menyaring: {$needle}";
                }
            }
        }

        if (preg_match('/jq -r --arg sha "\$SHA" --arg repo "\$REPO" "\$TESTS_FILTER"/', $run) !== 1) {
            $violations[] = 'jq harus dipanggil dengan --arg sha, --arg repo, dan "$TESTS_FILTER"';
        }

        if (preg_match('/\[\[ \$VERDICT == success \]\] \|\| \{[^{}]*\bexit 1\b[^{}]*\}/', $run) !== 1) {
            $violations[] = 'gerbang harus menuntut kesimpulan success (exit 1 selain itu)';
        }

        return $violations;
    }

    /**
     * PW15: masukan mentah (`inputs.`, `github.event.inputs`) HANYA dibaca sebagai env langkah gate; job lain membaca sha
     * hanya dari `needs.gate.outputs.sha`; job `gate` mengekspor `steps.gate.outputs.sha`; skrip gate menulis `sha=$SHA`
     * sebagai baris TERAKHIR (sesudah semua pemeriksaan lolos) dan hanya sekali.
     *
     * @param  array<string, mixed>  $workflow
     * @return list<string>
     */
    public static function pw15(array $workflow): array
    {
        $violations = [];
        $jobs = self::jobs($workflow);

        foreach ($jobs as $name => $job) {
            $copy = $job;

            if ($name === 'gate' && is_array($copy['steps'] ?? null)) {
                foreach ($copy['steps'] as $index => $step) {
                    if (is_array($step) && ($step['id'] ?? null) === 'gate' && ($step['env']['SHA'] ?? null) === '${{ inputs.sha }}') {
                        unset($copy['steps'][$index]['env']['SHA']);
                    }
                }
            }

            $text = json_encode($copy) ?: '';

            if (str_contains($text, 'inputs.sha') || str_contains($text, 'github.event.inputs') || preg_match('/\binputs\./', $text) === 1) {
                $violations[] = "job {$name}: masukan workflow hanya boleh dibaca sebagai env SHA langkah gate";
            }
        }

        if (str_contains(json_encode($workflow['env'] ?? []) ?: '', 'inputs.')) {
            $violations[] = 'env tingkat workflow tidak boleh membaca masukan';
        }

        if (($jobs['gate']['outputs']['sha'] ?? null) !== '${{ steps.gate.outputs.sha }}') {
            $violations[] = 'output job gate harus steps.gate.outputs.sha';
        }

        $run = (string) (self::steps($jobs['gate'] ?? [])[0]['run'] ?? '');
        $lines = array_values(array_filter(array_map('trim', preg_split('/\R/', $run) ?: []), fn (string $line): bool => $line !== ''));

        if (($lines[count($lines) - 1] ?? '') !== self::GATE_OUTPUT_LINE) {
            $violations[] = 'sha=$SHA harus ditulis di baris TERAKHIR skrip gate';
        }

        if (substr_count($run, 'sha=$SHA') !== 1) {
            $violations[] = 'sha=$SHA harus ditulis tepat sekali';
        }

        return $violations;
    }

    /**
     * PW16: aturan umum W16 DAN variable hanya `APP_URL` dan `PHP_BIN` (saklar staging tidak ikut).
     *
     * @param  array<string, mixed>  $workflow
     * @return list<string>
     */
    public static function pw16(array $workflow, string $raw): array
    {
        $violations = WorkflowGuard::w16($workflow, $raw);
        $code = self::codeLines($raw);

        preg_match_all('/\bvars\.([A-Za-z0-9_]+)/i', $code, $matches);

        foreach (array_unique($matches[1]) as $name) {
            if (! in_array(strtoupper($name), self::ALLOWED_VARS, true)) {
                $violations[] = "vars.{$name} tidak diizinkan di workflow produksi (hanya ".implode(', ', self::ALLOWED_VARS).')';
            }
        }

        return $violations;
    }

    /**
     * PW17: langkah PERTAMA `deploy` membandingkan `needs.gate.outputs.sha` dengan HEAD `main` (tanpa token), BEDA = job
     * MERAH (`exit 1`, bukan output `current=false` yang membuat job hijau tanpa kerja), SAMA = `current=true`, dan SETIAP
     * langkah sesudahnya hanya jalan bila `steps.freshness.outputs.current == 'true'` tanpa OR.
     *
     * @param  array<string, mixed>  $workflow
     * @return list<string>
     */
    public static function pw17(array $workflow): array
    {
        $steps = self::steps(self::jobs($workflow)['deploy'] ?? []);

        if ($steps === []) {
            return ['job deploy tidak punya langkah'];
        }

        $guard = $steps[0];
        $run = (string) ($guard['run'] ?? '');
        $violations = [];

        if (($guard['id'] ?? null) !== 'freshness') {
            $violations[] = 'langkah pertama job deploy harus ber-id freshness';
        }

        if (! str_contains($run, 'git ls-remote') || ! str_contains($run, 'refs/heads/main')) {
            return [...$violations, 'langkah pertama job deploy harus membandingkan sha gerbang dengan HEAD main lewat git ls-remote'];
        }

        if (($guard['env']['HEAD_SHA'] ?? null) !== '${{ needs.gate.outputs.sha }}') {
            $violations[] = 'HEAD_SHA harus dari needs.gate.outputs.sha lewat env';
        }

        if (($guard['env']['REPO'] ?? null) !== '${{ github.repository }}') {
            $violations[] = 'REPO harus dari github.repository lewat env';
        }

        if (str_contains($run, 'current=false')) {
            $violations[] = 'langkah freshness tidak boleh menulis current=false (job harus merah, bukan hijau tanpa kerja)';
        }

        if (preg_match('/\belse\b\s+echo "::error::[^"\n]*"\s+exit 1\s+fi\b/', $run) !== 1) {
            $violations[] = 'sha yang beda dengan HEAD main harus berakhir ::error:: dan exit 1';
        }

        if (preg_match('/\|\|\s*(true|:)(?![A-Za-z0-9_-])/', $run) === 1) {
            $violations[] = 'kegagalan git ls-remote tidak boleh ditelan (|| true)';
        }

        foreach (preg_split('/\R/', (string) preg_replace('/\\\\\R\s*/', ' ', $run)) ?: [] as $line) {
            $at = strpos($line, 'git ls-remote');
            $or = $at === false ? false : strpos($line, '||', $at);

            if ($or !== false && preg_match('/^\{[^{}]*\bexit\s+1\b[^{}]*\}$/', trim(substr($line, $or + 2))) !== 1) {
                $violations[] = 'kegagalan git ls-remote tidak boleh ditelan: sesudah || hanya blok { ...; exit 1; } yang sah';
            }
        }

        if (($guard['continue-on-error'] ?? false) !== false || isset($guard['if'])) {
            $violations[] = 'langkah freshness tidak boleh bersyarat atau continue-on-error';
        }

        $required = "steps.freshness.outputs.current == 'true'";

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
     * PW19: `EXPECT_ENV=production` tepat sekali di kode workflow produksi dan tidak ada `EXPECT_ENV=staging`; kebalikannya
     * berlaku di `deploy.yml` (staging tidak pernah menyebut production).
     *
     * @return list<string>
     */
    public static function pw19(string $raw): array
    {
        $code = self::codeLines($raw);
        $violations = [];

        if (substr_count($code, 'EXPECT_ENV=production') !== 1) {
            $violations[] = 'EXPECT_ENV=production harus muncul tepat sekali';
        }

        if (str_contains($code, 'EXPECT_ENV=staging')) {
            $violations[] = 'EXPECT_ENV=staging tidak boleh ada di workflow produksi';
        }

        [, $stagingRaw] = self::staging();
        $stagingCode = self::codeLines($stagingRaw);

        if (substr_count($stagingCode, 'EXPECT_ENV=staging') !== 1 || str_contains($stagingCode, 'EXPECT_ENV=production')) {
            $violations[] = 'deploy.yml (staging) harus memuat EXPECT_ENV=staging tepat sekali dan tidak pernah production';
        }

        return $violations;
    }

    /**
     * PW20: KESAMAAN dengan `deploy.yml` (staging). Langkah build identik (selain checkout `ref`, env `HEAD_SHA` dan
     * `retention-days`); langkah Download, Checksum, Configure SSH, Remote cleanup, Remove the SSH key identik; langkah
     * kesehatan identik selain SATU literal `EXPECT_ENV`; teks langkah validasi staging dipertahankan apa adanya (produksi
     * hanya MENAMBAH pin sesudahnya); `timeout-minutes` dan `runs-on` job deploy sama.
     *
     * @param  array<string, mixed>  $workflow
     * @return list<string>
     */
    public static function pw20(array $workflow): array
    {
        [$staging] = self::staging();
        $violations = [];

        $prodBuild = array_map(self::normalizeBuildStep(...), self::steps(self::jobs($workflow)['build'] ?? []));
        $stagingBuild = array_map(self::normalizeBuildStep(...), self::steps(self::jobs($staging)['build']));

        if (count($prodBuild) !== count($stagingBuild)) {
            $violations[] = 'jumlah langkah build beda dengan staging';
        }

        foreach ($stagingBuild as $index => $step) {
            if (($prodBuild[$index] ?? null) !== $step) {
                $violations[] = 'langkah build menyimpang dari staging: '.($step['name'] ?? '#'.$index);
            }
        }

        $prodDeploy = self::stepsByName(self::jobs($workflow)['deploy'] ?? []);
        $stagingDeploy = self::stepsByName(self::jobs($staging)['deploy']);

        foreach (['Download the package', 'Verify the package checksum', 'Configure SSH', 'Remote cleanup', 'Remove the SSH key'] as $name) {
            if (($prodDeploy[$name] ?? null) !== $stagingDeploy[$name]) {
                $violations[] = "langkah {$name} menyimpang dari staging";
            }
        }

        $health = 'Upload, prepare, activate, and check health';
        $prodHealth = $prodDeploy[$health] ?? null;
        $stagingHealth = $stagingDeploy[$health];

        if ($prodHealth === null) {
            $violations[] = 'langkah kesehatan menyimpang dari staging: tidak ada';
        } else {
            $normalized = $prodHealth;
            $normalized['run'] = str_replace('EXPECT_ENV=production', 'EXPECT_ENV=staging', (string) ($prodHealth['run'] ?? ''));

            if ($normalized !== $stagingHealth) {
                $violations[] = 'langkah kesehatan menyimpang dari staging (selain EXPECT_ENV)';
            }
        }

        $validate = 'Validate and mask the deployment settings';
        $prodValidate = $prodDeploy[$validate] ?? null;

        if ($prodValidate === null || ($prodValidate['env'] ?? null) !== $stagingDeploy[$validate]['env'] || ($prodValidate['if'] ?? null) !== $stagingDeploy[$validate]['if'] || ! str_starts_with((string) ($prodValidate['run'] ?? ''), (string) $stagingDeploy[$validate]['run'])) {
            $violations[] = 'teks langkah validasi staging tidak dipertahankan apa adanya di langkah validasi produksi';
        }

        $prodJob = self::jobs($workflow)['deploy'] ?? [];
        $stagingJob = self::jobs($staging)['deploy'];

        if (($prodJob['timeout-minutes'] ?? null) !== $stagingJob['timeout-minutes']) {
            $violations[] = 'timeout-minutes job deploy beda dengan staging';
        }

        if (($prodJob['runs-on'] ?? null) !== $stagingJob['runs-on']) {
            $violations[] = 'runs-on job deploy beda dengan staging';
        }

        return $violations;
    }

    /**
     * PW21: nama khusus produksi hanya di workflow produksi, dan sebaliknya. `Production`/`deploy-production`/alamat dan
     * jalur produksi tidak ada di `deploy.yml` maupun `tests.yml`; `tests.yml` tanpa environment; kode workflow produksi
     * tidak menyebut staging (komentar boleh).
     *
     * @return list<string>
     */
    public static function pw21(string $raw): array
    {
        $violations = [];

        if (preg_match('/staging/i', self::codeLines($raw)) === 1) {
            $violations[] = 'kode workflow produksi tidak boleh menyebut staging';
        }

        [, $stagingRaw] = self::staging();
        $testsRaw = (string) file_get_contents(self::root().'/.github/workflows/tests.yml');

        foreach (['deploy.yml' => $stagingRaw, 'tests.yml' => $testsRaw] as $file => $text) {
            $code = self::codeLines($text);

            foreach (['name: Production', 'deploy-production', 'https://aset.parokisaya.com', 'aset-production'] as $needle) {
                if (str_contains($code, $needle)) {
                    $violations[] = "{$file} tidak boleh memuat nama khusus produksi: {$needle}";
                }
            }
        }

        if (preg_match('/^\s*environment\s*:/m', self::codeLines($testsRaw)) === 1) {
            $violations[] = 'tests.yml tidak boleh memakai environment';
        }

        return $violations;
    }

    /**
     * Teks tanpa baris komentar (`#` di awal baris), untuk pemindaian kode yang tidak boleh terpicu oleh penjelasan.
     */
    public static function codeLines(string $raw): string
    {
        return implode("\n", array_filter(preg_split('/\R/', $raw) ?: [], fn (string $line): bool => ! str_starts_with(ltrim($line), '#')));
    }

    /**
     * @param  array<string, mixed>  $step
     * @return array<string, mixed>
     */
    private static function normalizeBuildStep(array $step): array
    {
        if (isset($step['uses']) && str_starts_with((string) $step['uses'], 'actions/checkout@') && is_array($step['with'] ?? null)) {
            unset($step['with']['ref']);
        }

        if (is_array($step['env'] ?? null)) {
            unset($step['env']['HEAD_SHA']);
        }

        if (isset($step['uses']) && str_starts_with((string) $step['uses'], 'actions/upload-artifact@') && is_array($step['with'] ?? null)) {
            unset($step['with']['retention-days']);
        }

        return $step;
    }

    /**
     * @param  array<string, mixed>  $job
     * @return array<string, array<string, mixed>>
     */
    private static function stepsByName(array $job): array
    {
        $byName = [];

        foreach (self::steps($job) as $step) {
            if (isset($step['name']) && is_string($step['name'])) {
                $byName[$step['name']] = $step;
            }
        }

        return $byName;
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
