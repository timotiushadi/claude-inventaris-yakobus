<?php

namespace Tests\Feature\Deploy;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Yaml\Yaml;
use Tests\Support\WorkflowGuard;
use Tests\TestCase;

/**
 * Jalur D, checkpoint D.3 (G-357), W1-W13 dan W16-W18 (W14, W15, dan pemindai W10 adalah test tunggal di bawah):
 * penjaga statis `.github/workflows/deploy.yml` dan berkas deploy lain. Repo ini PUBLIK, jadi workflow yang salah
 * tulis (pemicu dari fork, rahasia di job yang menjalankan composer/npm, `${{ }}` di dalam `run`, tag action yang
 * bisa digeser, kunci host tidak diperiksa, jalur server tercetak di log) dapat membocorkan akses SSH ke server.
 * Setiap aturan: (1) deploy.yml yang sungguhan LULUS, dan (2) setiap fixture salah di
 * `tests/Fixtures/Workflows/invalid/` WAJIB ditangkap aturan yang dituju DENGAN pesan pelanggaran yang
 * dinyatakan fixture itu sendiri (baris `# Diharapkan:`), supaya aturan yang menyala karena alasan lain tidak
 * dihitung sebagai bukti (kontrol positif).
 */
class DeployWorkflowGuardTest extends TestCase
{
    private const FIXTURES = __DIR__.'/../../Fixtures/Workflows/invalid';

    private function root(): string
    {
        return dirname(__DIR__, 3);
    }

    /**
     * @return array{0: array<string, mixed>, 1: string}
     */
    private function deploy(): array
    {
        $raw = (string) file_get_contents($this->root().'/.github/workflows/deploy.yml');

        return [WorkflowGuard::parse($raw), $raw];
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function invalidFixtures(): array
    {
        $cases = [];

        foreach (glob(self::FIXTURES.'/*.yml') ?: [] as $path) {
            preg_match('/^w(\d+)-/', basename($path), $match);
            $cases[basename($path)] = ['W'.(int) ($match[1] ?? 0), $path];
        }

        return $cases;
    }

    public function test_w0_the_yaml_parser_reads_the_on_key_as_a_string_and_empty_braces_as_empty_array(): void
    {
        $parsed = WorkflowGuard::parse("on:\n  push: {}\npermissions: {}\n");

        $this->assertArrayHasKey('on', $parsed);
        $this->assertSame([], $parsed['permissions']);
    }

    public function test_w0b_deploy_yml_parses_into_jobs_build_and_deploy(): void
    {
        [$workflow] = $this->deploy();

        $this->assertSame(['build', 'deploy'], array_keys($workflow['jobs']));
        $this->assertSame('tests', (string) Yaml::parseFile($this->root().'/.github/workflows/tests.yml')['name'], 'W1 merujuk workflow bernama `tests`');
    }

    public function test_w1_to_w18_the_real_deploy_workflow_passes_every_rule(): void
    {
        [$workflow, $raw] = $this->deploy();

        $this->assertContains('W16', WorkflowGuard::RULES);
        $this->assertContains('W17', WorkflowGuard::RULES);
        $this->assertContains('W18', WorkflowGuard::RULES);

        foreach (WorkflowGuard::RULES as $rule) {
            $this->assertSame([], WorkflowGuard::check($rule, $workflow, $raw), "aturan {$rule}");
        }
    }

    public function test_w16_no_workflow_reads_a_server_path_or_credential_from_repository_variables(): void
    {
        $files = glob($this->root().'/.github/workflows/*.yml') ?: [];
        $this->assertNotEmpty($files);

        foreach ($files as $file) {
            $raw = (string) file_get_contents($file);

            $this->assertSame([], WorkflowGuard::check('W16', WorkflowGuard::parse($raw), $raw), basename($file));
        }

        // Yang sah tetap terbaca: saklar, PHP_BIN, dan APP_URL memang variable, jalur server memang secret.
        [, $raw] = $this->deploy();
        $this->assertStringContainsString('${{ secrets.DEPLOY_PATH }}', $raw);
        $this->assertStringContainsString('${{ secrets.DOCROOT_PATH }}', $raw);
        $this->assertStringNotContainsString('vars.DEPLOY_PATH', $raw);
        $this->assertStringNotContainsString('vars.DOCROOT_PATH', $raw);
    }

    public function test_w16b_a_comment_that_mentions_a_variable_is_not_a_violation_but_the_same_text_as_code_is(): void
    {
        $comment = "# jangan pernah memakai vars.DEPLOY_PATH di sini\nname: x\non: {}\njobs: {}\n";
        $code = "name: x\non: {}\njobs:\n  deploy:\n    steps:\n      - env:\n          X: \${{ vars.DEPLOY_PATH }}\n";

        $this->assertSame([], WorkflowGuard::check('W16', WorkflowGuard::parse($comment), $comment));
        $this->assertNotSame([], WorkflowGuard::check('W16', WorkflowGuard::parse($code), $code));
    }

    /**
     * @return array<string, array{0: string, 1: bool}> [ekspresi YAML (nilai `X:` di env), harus melanggar W16?]
     */
    public static function varsExpressions(): array
    {
        return [
            'nama diizinkan' => ['${{ vars.PHP_BIN }}', false],
            'nama diizinkan, huruf lain' => ['${{ VARS.php_bin }}', false],
            'properti konteks lain bernama vars' => ['${{ steps.build.outputs.vars }}', false],
            'kata lain berakhiran vars' => ["\${{ format('{0}', github.devars) }}", false],
            'nama tidak diizinkan' => ['${{ vars.DEPLOY_PATH }}', true],
            'nama tidak diizinkan, huruf lain' => ['${{ VARS.Deploy_Path }}', true],
            'indeks' => ["\${{ vars['PHP_BIN'] }}", true],
            'indeks, huruf lain' => ["\${{ VARS['PHP_BIN'] }}", true],
            'objek utuh' => ['${{ toJSON(vars) }}', true],
            'objek utuh dengan spasi' => ['${{ toJSON( vars ) }}', true],
            'filter bintang' => ['${{ vars.* }}', true],
            'spasi sebelum titik' => ['${{ vars . PHP_BIN }}', true],
        ];
    }

    #[DataProvider('varsExpressions')]
    public function test_w16c_the_vars_context_is_only_allowed_by_name(string $expression, bool $violates): void
    {
        $raw = "name: x\non: {}\njobs:\n  deploy:\n    steps:\n      - env:\n          X: {$expression}\n        run: true\n";
        $violations = WorkflowGuard::check('W16', WorkflowGuard::parse($raw), $raw);

        $violates
            ? $this->assertNotSame([], $violations, $expression)
            : $this->assertSame([], $violations, $expression);
    }

    public function test_w16d_a_comment_that_mentions_the_whole_vars_object_is_not_a_violation_but_an_if_value_is(): void
    {
        $comment = "# jangan pernah toJSON(vars) atau vars['X'] di sini\nname: x\non: {}\njobs: {}\n";
        $ifValue = "name: x\non: {}\njobs:\n  deploy:\n    if: contains(toJSON(vars), 'x')\n    steps: []\n";
        $namedIf = "name: x\non: {}\njobs:\n  deploy:\n    if: vars.STAGING_DEPLOY_ENABLED == 'true'\n    steps: []\n";

        $this->assertSame([], WorkflowGuard::check('W16', WorkflowGuard::parse($comment), $comment));
        $this->assertNotSame([], WorkflowGuard::check('W16', WorkflowGuard::parse($ifValue), $ifValue));
        $this->assertSame([], WorkflowGuard::check('W16', WorkflowGuard::parse($namedIf), $namedIf));
    }

    /**
     * @return array<string, array{0: string, 1: bool}> [baris pembaca ls-remote, harus melanggar W17?]
     */
    public static function lsRemoteLines(): array
    {
        $cmd = 'REMOTE_REFS=$(git ls-remote "https://github.com/$REPO" refs/heads/main)';

        return [
            'tanpa penangan (set -e menghentikan)' => [$cmd, false],
            'penangan exit 1' => [$cmd.' || { echo "::error::gagal"; exit 1; }', false],
            'penangan exit 1 tanpa echo' => [$cmd.' || { exit 1; }', false],
            'echo lanjut' => [$cmd.' || echo lanjut', true],
            'exit 0' => [$cmd.' || exit 0', true],
            'blok tanpa exit 1' => [$cmd.' || { echo "::warning::gagal"; }', true],
            'blok exit 10 bukan exit 1' => [$cmd.' || { exit 10; }', true],
            'blok exit 1 lalu exit 0' => [$cmd.' || { echo x; exit 1; exit 0; }', true],
            'blok exit 1 ditelan true' => [$cmd.' || { exit 1; } || true', true],
            'ditelan di dalam substitusi, penangan sah di luar' => ['REMOTE_REFS=$(git ls-remote "https://github.com/$REPO" refs/heads/main || echo x) || { exit 1; }', true],
            'ditelan di dalam substitusi' => ['REMOTE_REFS=$(git ls-remote "https://github.com/$REPO" refs/heads/main || echo x)', true],
            'baris lanjutan digabung' => ["REMOTE_REFS=\$(git ls-remote \\\n  \"https://github.com/\$REPO\" refs/heads/main) || echo lanjut", true],
            'baris lanjutan dengan penangan sah' => ["REMOTE_REFS=\$(git ls-remote \\\n  \"https://github.com/\$REPO\" refs/heads/main) || { exit 1; }", false],
        ];
    }

    #[DataProvider('lsRemoteLines')]
    public function test_w17b_a_failing_ls_remote_may_only_be_followed_by_an_exit_1_block(string $line, bool $violates): void
    {
        // `exit 1` di baris lain (pemeriksaan sha) ada di setiap kasus: aturan lama menganggapnya cukup.
        $run = implode("\n", [
            'set -euo pipefail',
            '[[ $HEAD_SHA =~ ^[0-9a-f]{40}$ ]] || { echo "::error::sha"; exit 1; }',
            $line,
            'MAIN_SHA=${REMOTE_REFS%%[[:space:]]*}',
            'if [[ $MAIN_SHA == "$HEAD_SHA" ]]; then echo "current=true" >> "$GITHUB_OUTPUT"; else echo "current=false" >> "$GITHUB_OUTPUT"; fi',
        ]);
        $indented = implode("\n", array_map(fn (string $row): string => '          '.$row, explode("\n", $run)));
        $raw = "name: x\non: {}\npermissions: {}\njobs:\n  deploy:\n    steps:\n      - id: freshness\n        env:\n          HEAD_SHA: \${{ github.event.workflow_run.head_sha }}\n          REPO: \${{ github.repository }}\n        run: |\n{$indented}\n";

        $violations = array_filter(
            WorkflowGuard::check('W17', WorkflowGuard::parse($raw), $raw),
            fn (string $violation): bool => str_contains($violation, 'tidak boleh ditelan'),
        );

        $violates
            ? $this->assertNotSame([], $violations, $line)
            : $this->assertSame([], array_values($violations), $line);
    }

    public function test_w17_the_freshness_step_is_first_and_every_later_step_depends_on_its_output(): void
    {
        [$workflow] = $this->deploy();
        $steps = $workflow['jobs']['deploy']['steps'];

        $this->assertSame('freshness', $steps[0]['id'] ?? null);
        $this->assertGreaterThanOrEqual(5, count($steps));

        foreach (array_slice($steps, 1) as $step) {
            $this->assertStringContainsString("steps.freshness.outputs.current == 'true'", (string) ($step['if'] ?? ''), (string) ($step['name'] ?? ''));
        }

        // Tanpa token dan tanpa izin: repo publik dapat dibaca tanpa kredensial (ls-remote anonim).
        $this->assertSame([], $workflow['permissions']);
        $this->assertSame([], $workflow['jobs']['deploy']['permissions']);
        $this->assertStringNotContainsString('secrets.', json_encode($steps[0]) ?: '');
    }

    public function test_w2_every_action_in_every_workflow_is_pinned_to_a_full_sha(): void
    {
        $files = glob($this->root().'/.github/workflows/*.yml') ?: [];
        $this->assertNotEmpty($files);

        foreach ($files as $file) {
            $raw = (string) file_get_contents($file);

            $this->assertSame([], WorkflowGuard::check('W2', WorkflowGuard::parse($raw), $raw), basename($file));
        }
    }

    #[DataProvider('invalidFixtures')]
    public function test_every_invalid_fixture_is_caught_by_its_rule_with_the_message_it_declares(string $rule, string $path): void
    {
        $raw = (string) file_get_contents($path);

        $this->assertSame(1, preg_match('/^# Diharapkan: (.+)$/m', $raw, $declared), basename($path).' tidak menyatakan pesan yang diharapkan (baris `# Diharapkan:`)');
        $expected = trim($declared[1]);
        $this->assertGreaterThanOrEqual(8, strlen($expected), basename($path).': potongan pesan terlalu pendek untuk membedakan pelanggaran');

        $violations = WorkflowGuard::check($rule, WorkflowGuard::parse($raw), $raw);

        $this->assertNotSame([], $violations, basename($path).' lolos aturan '.$rule.' padahal salah');
        $this->assertNotEmpty(
            array_filter($violations, fn (string $violation): bool => str_contains($violation, $expected)),
            basename($path).": aturan {$rule} menyala, tetapi bukan karena \"{$expected}\"; pelanggaran: ".json_encode($violations, JSON_UNESCAPED_UNICODE),
        );
    }

    public function test_every_rule_has_at_least_one_invalid_fixture_and_every_fixture_names_a_known_rule(): void
    {
        $covered = [];

        foreach (self::invalidFixtures() as $name => [$rule]) {
            $this->assertContains($rule, [...WorkflowGuard::RULES, 'W2'], "fixture {$name} menyebut aturan tak dikenal");
            $covered[$rule] = true;
        }

        foreach ([...WorkflowGuard::RULES, 'W2'] as $rule) {
            $this->assertArrayHasKey($rule, $covered, "aturan {$rule} tidak punya fixture salah");
        }
    }

    public function test_a_fixture_is_not_caught_by_an_unrelated_rule_only(): void
    {
        // Aturan tidak boleh menyala berlebihan: fixture yang salah di satu hal tidak melanggar aturan lain yang benar di sana.
        foreach (['w08-keyscan.yml' => 'W1', 'w09-no-concurrency.yml' => 'W1', 'w07-checkout-branch.yml' => 'W3'] as $fixture => $otherRule) {
            $raw = (string) file_get_contents(self::FIXTURES.'/'.$fixture);

            $this->assertSame([], WorkflowGuard::check($otherRule, WorkflowGuard::parse($raw), $raw), "{$fixture} vs {$otherRule}");
        }
    }

    public function test_w10_no_secret_like_content_in_workflows_deploy_scripts_or_deploy_docs(): void
    {
        $files = [
            ...(glob($this->root().'/.github/workflows/*') ?: []),
            ...(glob($this->root().'/scripts/deploy/*') ?: []),
            ...(glob($this->root().'/docs/deploy/*') ?: []),
        ];

        $this->assertGreaterThanOrEqual(4, count($files));
        // E3 (D.4b): templat .env produksi benar-benar ikut dipindai.
        $this->assertContains('env.production.example', array_map(basename(...), $files));

        foreach ($files as $file) {
            $this->assertSame([], WorkflowGuard::secretViolations((string) file_get_contents($file)), basename($file));
        }
    }

    public function test_w10b_the_secret_scanner_catches_each_kind_of_leak(): void
    {
        // Disusun dari potongan supaya berkas test ini sendiri tidak berisi pola rahasia (pemindai rahasia GitHub).
        $leaks = [
            'kunci pribadi (-----BEGIN)' => '-----'.'BEGIN OPENSSH PRIVATE KEY-----',
            'kunci publik SSH (ssh-... AAAA)' => 'ssh-ed'.'25519 AAAAC3NzaC1lZDI1NTE5AAAA',
            'kunci publik ECDSA (ecdsa-sha2-... AAAA)' => 'ecdsa-sha2-'.'nistp256 AAAAE2VjZHNh',
            'APP_KEY=base64:' => 'APP_KEY=base'.'64:abcdefghijklmnopqrstuvwxyz0123456789ABCDEF=',
            'alamat IPv4' => 'host 10.20.'.'30.40 port 22',
            'nama pengguna hosting (u + 9 angka)' => 'ssh u'.'123456789@host',
            'set -x (mencetak perintah dengan nilainya)' => 'se'.'t -x',
        ];

        foreach ($leaks as $label => $text) {
            $this->assertContains($label, WorkflowGuard::secretViolations($text), $label);
        }

        $this->assertContains('set -x (mencetak perintah dengan nilainya)', WorkflowGuard::secretViolations('se'.'t -eux'));
        $this->assertContains('set -o xtrace', WorkflowGuard::secretViolations('se'.'t -o xtrace'));
    }

    public function test_w10c_the_secret_scanner_does_not_flag_harmless_text(): void
    {
        $harmless = "set -euo pipefail\nPHP 8.4.27 dan MariaDB 11.8.9\nAPP_KEY=\n# ssh-keygen -y\nuser u0\nDB_HOST: 127.0.0.1\n";

        $this->assertSame([], WorkflowGuard::secretViolations($harmless));
    }

    public function test_w10d_no_public_document_names_the_hosting_user_or_a_real_home_path(): void
    {
        // docs/** dan CLAUDE.md ikut terbaca siapa saja di repo publik: nama pengguna hosting hanya berupa pengganti.
        $scan = WorkflowGuard::scanPublicDocuments($this->root());

        $this->assertGreaterThanOrEqual(30, $scan['scanned'], 'pemindai tidak menjangkau dokumen (hijau karena kosong)');
        $this->assertSame([], $scan['violations'], 'dokumen publik memuat identitas hosting: '.json_encode($scan['violations']));
    }

    public function test_w10e_the_public_document_scanner_walks_the_tree_and_catches_each_kind_of_leak(): void
    {
        $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'docscan-'.bin2hex(random_bytes(6));
        mkdir($root.'/docs/handoff/dalam', 0777, true);

        try {
            // Disusun dari potongan: berkas test ini sendiri tidak boleh memuat pola yang dipindai.
            $leaks = [
                'docs/handoff/user.md' => ['nama pengguna hosting (u + 9 angka)', 'HOME `/hom'.'e/<PENGGUNA>` dan akun u'.'123456789 di server'],
                'docs/handoff/dalam/path.md' => ['jalur HOME nyata (/home/<nama> tanpa pengganti)', 'DEPLOY_PATH=/hom'.'e/contoh/apps/aset-staging'],
                'docs/key.txt' => ['kunci pribadi (-----BEGIN)', '-----'.'BEGIN OPENSSH PRIVATE KEY-----'],
                'docs/pub.md' => ['kunci publik SSH (ssh-... AAAA)', 'ssh-ed'.'25519 AAAAC3NzaC1lZDI1NTE5AAAA'],
                'docs/env.example' => ['APP_KEY=base64:', 'APP_KEY=base'.'64:abcdefghijklmnopqrstuvwxyz0123456789ABCDEF='],
                'CLAUDE.md' => ['nama pengguna hosting (u + 9 angka)', 'ssh u'.'987654321@host'],
            ];

            foreach ($leaks as $relative => [, $content]) {
                file_put_contents($root.'/'.$relative, $content);
            }

            file_put_contents($root.'/docs/handoff/bersih.md', "HOME `/home/<PENGGUNA>/apps/aset-staging`, regex /home/[a-z0-9]+/apps, runner /home/runner/work, PHP 8.4.27, MariaDB 11.8.10.3\n");

            $scan = WorkflowGuard::scanPublicDocuments($root);

            $this->assertSame(count($leaks) + 1, $scan['scanned']);
            $flagged = array_keys($scan['violations']);
            $leaking = array_keys($leaks);
            sort($flagged);
            sort($leaking);
            $this->assertSame($leaking, $flagged, 'berkas yang ditandai harus persis berkas yang bocor');
            $this->assertArrayNotHasKey('docs/handoff/bersih.md', $scan['violations'], 'pengganti dan versi bukan kebocoran');

            foreach ($leaks as $relative => [$label]) {
                $this->assertContains($label, $scan['violations'][$relative] ?? [], $relative);
            }
        } finally {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
                $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
            }

            rmdir($root);
        }
    }

    public function test_w14_the_staging_switch_defaults_to_off_nothing_in_the_repo_enables_it(): void
    {
        // Saklar STAGING_DEPLOY_ENABLED adalah variable repo yang hanya boleh dinyalakan pemilik; tidak boleh ada
        // berkas di repo yang mengisinya.
        foreach (['.github', 'scripts', 'docs/deploy'] as $folder) {
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root().'/'.$folder, \FilesystemIterator::SKIP_DOTS));

            foreach ($iterator as $file) {
                $content = (string) file_get_contents($file->getPathname());

                $this->assertDoesNotMatchRegularExpression('/^\s*STAGING_DEPLOY_ENABLED\s*[:=]\s*[\'"]?true/mi', $content, $file->getFilename());
            }
        }
    }

    public function test_w15_the_tests_workflow_lints_the_deploy_scripts_with_shellcheck(): void
    {
        $workflow = WorkflowGuard::parse((string) file_get_contents($this->root().'/.github/workflows/tests.yml'));

        $commands = [];

        foreach ($workflow['jobs']['ci']['steps'] as $step) {
            if (isset($step['run'])) {
                $commands[] = (string) $step['run'];
            }
        }

        $this->assertContains('shellcheck scripts/deploy/*.sh', array_map('trim', $commands));
    }
}
