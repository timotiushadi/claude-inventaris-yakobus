<?php

namespace Tests\Feature\Deploy;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductionWorkflowGuard;
use Tests\Support\WorkflowGuard;
use Tests\TestCase;

/**
 * Jalur D, checkpoint D.4c (G-365), PW0-PW21 + PW22 (fixture) dan PD1-PD2: penjaga statis `.github/workflows/deploy-production.yml`.
 * Repo ini PUBLIK dan berkas ini adalah satu-satunya pintu deploy ke produksi, jadi tiap aturan punya fixture salah di
 * `tests/Fixtures/Workflows/production-invalid/` yang WAJIB tertangkap dengan potongan pesan yang dinyatakan fixture itu
 * sendiri (baris `# Diharapkan:`). Perilaku skrip di dalamnya dibuktikan {@see ProductionWorkflowStepsTest}.
 */
class ProductionWorkflowGuardTest extends TestCase
{
    private const FIXTURES = __DIR__.'/../../Fixtures/Workflows/production-invalid';

    private function root(): string
    {
        return ProductionWorkflowGuard::root();
    }

    /**
     * @return array{0: array<string, mixed>, 1: string}
     */
    private function production(): array
    {
        $raw = (string) file_get_contents($this->root().'/.github/workflows/deploy-production.yml');

        return [WorkflowGuard::parse($raw), $raw];
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function invalidFixtures(): array
    {
        $cases = [];

        foreach (glob(self::FIXTURES.'/*.yml') ?: [] as $path) {
            preg_match('/^pw(\d+)-/', basename($path), $match);
            $cases[basename($path)] = ['PW'.(int) ($match[1] ?? 0), $path];
        }

        return $cases;
    }

    public function test_pw0_the_real_production_workflow_passes_every_rule(): void
    {
        [$workflow, $raw] = $this->production();

        $this->assertSame(['gate', 'build', 'deploy'], array_keys($workflow['jobs']));

        foreach (ProductionWorkflowGuard::RULES as $rule) {
            $this->assertSame([], ProductionWorkflowGuard::check($rule, $workflow, $raw), "aturan {$rule}");
        }
    }

    public function test_pw0b_the_rules_the_staging_guard_owns_still_pass_for_the_generic_ones(): void
    {
        [$workflow, $raw] = $this->production();

        foreach (['W2', 'W3', 'W6', 'W8', 'W11', 'W12', 'W13', 'W16', 'W18'] as $rule) {
            $this->assertSame([], WorkflowGuard::check($rule, $workflow, $raw), "aturan umum {$rule}");
        }
    }

    public function test_pw1_the_only_trigger_is_a_dispatch_with_one_required_string_input_and_the_parser_reads_it(): void
    {
        [$workflow] = $this->production();

        $this->assertSame(['workflow_dispatch'], array_keys($workflow['on']));
        $this->assertSame(['sha'], array_keys($workflow['on']['workflow_dispatch']['inputs']));
        $this->assertTrue($workflow['on']['workflow_dispatch']['inputs']['sha']['required']);
        $this->assertSame('string', $workflow['on']['workflow_dispatch']['inputs']['sha']['type']);
        $this->assertArrayNotHasKey('default', $workflow['on']['workflow_dispatch']['inputs']['sha']);
    }

    public function test_pw2_and_pw10_the_sweeps_reach_the_production_workflow_and_its_runbook(): void
    {
        $workflows = array_map(basename(...), glob($this->root().'/.github/workflows/*.yml') ?: []);
        $this->assertContains('deploy-production.yml', $workflows);

        $deployFiles = array_map(basename(...), glob($this->root().'/docs/deploy/*') ?: []);
        $this->assertContains('runbook-production.md', $deployFiles);

        foreach ([...(glob($this->root().'/.github/workflows/*') ?: []), ...(glob($this->root().'/docs/deploy/*') ?: [])] as $file) {
            $text = (string) file_get_contents($file);
            $this->assertSame([], WorkflowGuard::secretViolations($text), basename($file));
        }
    }

    public function test_pw15b_the_raw_input_is_read_exactly_once_and_only_as_the_env_of_the_gate_step(): void
    {
        [, $raw] = $this->production();
        $code = ProductionWorkflowGuard::codeLines($raw);

        $this->assertSame(1, substr_count($code, 'inputs.sha'));
        $this->assertSame(0, substr_count($code, 'github.event.inputs'));
        $this->assertSame(1, preg_match('/- name: Check the commit is the head of main and its tests passed\R\s+id: gate\R\s+env:\R\s+SHA: \$\{\{ inputs\.sha \}\}/', $raw), 'satu-satunya pembacaan ada di env langkah gate');
    }

    public function test_pw21b_production_and_staging_names_do_not_cross(): void
    {
        [, $raw] = $this->production();
        $stagingRaw = (string) file_get_contents($this->root().'/.github/workflows/deploy.yml');
        $testsRaw = (string) file_get_contents($this->root().'/.github/workflows/tests.yml');

        $this->assertSame(1, preg_match('/^\s+name: Production$/m', $raw));
        $this->assertSame(1, preg_match('/^\s+name: Staging$/m', $stagingRaw));
        $this->assertSame(0, preg_match('/^\s+name: Production$/m', $stagingRaw));
        $this->assertSame(0, preg_match('/^\s*environment\s*:/m', ProductionWorkflowGuard::codeLines($testsRaw)));
        $this->assertStringContainsString('group: deploy-production', $raw);
        $this->assertStringContainsString('group: deploy-staging', $stagingRaw);
        $this->assertStringNotContainsString('deploy-production', $stagingRaw);
    }

    #[DataProvider('invalidFixtures')]
    public function test_pw22_every_invalid_fixture_is_caught_by_its_rule_with_the_message_it_declares(string $rule, string $path): void
    {
        $raw = (string) file_get_contents($path);

        $this->assertSame(1, preg_match('/^# Diharapkan: (.+)$/m', $raw, $declared), basename($path).' tidak menyatakan pesan yang diharapkan (baris `# Diharapkan:`)');
        $expected = trim($declared[1]);
        $this->assertGreaterThanOrEqual(8, strlen($expected), basename($path).': potongan pesan terlalu pendek untuk membedakan pelanggaran');

        $violations = ProductionWorkflowGuard::check($rule, WorkflowGuard::parse($raw), $raw);

        $this->assertNotSame([], $violations, basename($path).' lolos aturan '.$rule.' padahal salah');
        $this->assertNotEmpty(
            array_filter($violations, fn (string $violation): bool => str_contains($violation, $expected)),
            basename($path).": aturan {$rule} menyala, tetapi bukan karena \"{$expected}\"; pelanggaran: ".json_encode($violations, JSON_UNESCAPED_UNICODE),
        );
    }

    public function test_pw22_every_rule_has_at_least_one_invalid_fixture_and_every_fixture_names_a_known_rule(): void
    {
        $covered = [];

        foreach (self::invalidFixtures() as $name => [$rule]) {
            $this->assertContains($rule, ProductionWorkflowGuard::RULES, "fixture {$name} menyebut aturan tak dikenal");
            $covered[$rule] = true;
        }

        foreach (ProductionWorkflowGuard::RULES as $rule) {
            $this->assertArrayHasKey($rule, $covered, "aturan {$rule} tidak punya fixture salah");
        }
    }

    public function test_pw22b_a_fixture_is_not_caught_by_an_unrelated_rule_only(): void
    {
        // Fixture kerangka yang salah di satu hal tidak boleh melanggar aturan lain yang benar di sana.
        foreach (['pw09-wrong-group.yml' => 'PW1', 'pw04-gate-or.yml' => 'PW1', 'pw05-lowercase-environment.yml' => 'PW9'] as $fixture => $otherRule) {
            $raw = (string) file_get_contents(self::FIXTURES.'/'.$fixture);

            $this->assertSame([], ProductionWorkflowGuard::check($otherRule, WorkflowGuard::parse($raw), $raw), "{$fixture} vs {$otherRule}");
        }
    }

    public function test_pw22c_a_copy_of_the_real_workflow_with_one_change_is_caught_only_where_it_should_be(): void
    {
        // Fixture salinan penuh (hasil mutasi satu hal): aturan yang dinyatakan menyala, dan aturan lain yang menyala
        // hanyalah akibat langsung (kesamaan dengan staging PW20, pembacaan masukan PW15, ref checkout PW7).
        $allowedCascade = ['PW7', 'PW15', 'PW20'];
        $checked = 0;

        foreach (self::invalidFixtures() as $name => [$rule, $path]) {
            if (filesize($path) < 8000) {
                continue;
            }

            $checked++;
            $raw = (string) file_get_contents($path);
            $workflow = WorkflowGuard::parse($raw);
            $violated = [];

            foreach (ProductionWorkflowGuard::RULES as $candidate) {
                if (ProductionWorkflowGuard::check($candidate, $workflow, $raw) !== []) {
                    $violated[] = $candidate;
                }
            }

            // PW16 dan PW19 menyisipkan kata staging di kode (`vars.STAGING_DEPLOY_ENABLED`, `EXPECT_ENV=staging`), yang dengan
            // sendirinya melanggar PW21.
            $cascade = in_array($rule, ['PW16', 'PW19'], true) ? [...$allowedCascade, 'PW21'] : $allowedCascade;
            $unexpected = array_values(array_diff($violated, [$rule], $cascade));
            $this->assertSame([], $unexpected, "{$name}: aturan lain ikut menyala selain akibat langsung: ".implode(', ', $unexpected));
        }

        $this->assertGreaterThan(30, $checked, 'fixture salinan penuh tidak terbaca');
    }

    public function test_pd1_every_command_block_in_the_production_runbook_avoids_the_forbidden_commands(): void
    {
        $text = (string) file_get_contents($this->root().'/docs/deploy/runbook-production.md');

        preg_match_all('/```(?:bash|sh)?\R(.*?)```/s', $text, $blocks);
        $this->assertGreaterThanOrEqual(5, count($blocks[1]), 'blok perintah runbook tidak terbaca');

        $forbidden = ['migrate:fresh', 'db:wipe', 'demo:seed', 'users:staging-accounts', 'DevUserSeeder', '--password='];

        foreach ($blocks[1] as $index => $block) {
            foreach ($forbidden as $needle) {
                $this->assertStringNotContainsString($needle, $block, "blok #{$index} memuat {$needle}");
            }

            $this->assertSame(0, preg_match('/(?<![\w\/"$.-])php\s+artisan\b/', $block), "blok #{$index} memakai php polos (CLI bawaan SSH 8.2)");

            foreach (preg_split('/\R/', $block) ?: [] as $line) {
                if (str_contains($line, 'aset-staging')) {
                    $this->assertStringContainsString('grep', $line, "blok #{$index}: aset-staging hanya boleh di baris grep pemeriksa: {$line}");
                }

                if (str_contains($line, 'bootstrap-admin')) {
                    $this->assertStringContainsString('--password-stdin', $line, "blok #{$index}: bootstrap-admin wajib --password-stdin");
                }
            }
        }
    }

    public function test_pd1b_the_runbook_block_checks_catch_each_forbidden_pattern(): void
    {
        // Kontrol positif: pola yang dipakai PD1 benar-benar menangkap potongan jahat (bukan hijau karena pola salah).
        $this->assertSame(1, preg_match('/(?<![\w\/"$.-])php\s+artisan\b/', 'php artisan migrate --force'));
        $this->assertSame(0, preg_match('/(?<![\w\/"$.-])php\s+artisan\b/', '"$PHP_BIN" artisan migrate --force'));
        $this->assertSame(0, preg_match('/(?<![\w\/"$.-])php\s+artisan\b/', '/opt/alt/php84/usr/bin/php artisan about'));
        $this->assertStringContainsString('migrate:fresh', 'php artisan migrate:fresh --seed');
    }

    public function test_pd2_the_production_runbook_is_clean_for_the_public_document_scanner_too(): void
    {
        $path = $this->root().'/docs/deploy/runbook-production.md';
        $text = (string) file_get_contents($path);

        $this->assertSame([], WorkflowGuard::publicDocumentViolations($text));
        $this->assertSame([], WorkflowGuard::secretViolations($text));

        $scan = WorkflowGuard::scanPublicDocuments($this->root());
        $this->assertArrayNotHasKey('docs/deploy/runbook-production.md', $scan['violations']);
        $this->assertGreaterThan(20, $scan['scanned']);
    }
}
