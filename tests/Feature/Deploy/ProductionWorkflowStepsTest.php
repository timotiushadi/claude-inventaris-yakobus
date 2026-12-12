<?php

namespace Tests\Feature\Deploy;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Tests\Support\DeploySandbox;
use Tests\Support\ProductionWorkflowGuard;
use Tests\Support\WorkflowGuard;
use Tests\TestCase;

/**
 * Jalur D, checkpoint D.4c (G-365), PB1-PB6: skrip di dalam `.github/workflows/deploy-production.yml` dijalankan SUNGGUHAN
 * (teks `run:` yang sama persis, dibaca dari YAML) dengan bash sungguhan dan `git`, `gh`, `jq`, `curl`, `ssh`, `sleep`
 * PALSU di PATH. `ProductionWorkflowGuard` hanya memeriksa BENTUK workflow; test ini membuktikan perilakunya:
 *
 *   PB1 program `jq` gerbang (butuh `jq` sungguhan; dilewati bila tidak ada di mesin lokal, GAGAL bila env `CI` terisi dan `jq` tidak ada): run mana yang dihitung dan mana yang menentukan;
 *   PB2 aliran skrip gerbang: sha tak sah ditolak sebelum jaringan, bukan HEAD main ditolak, kegagalan jaringan menghentikan,
 *       output `sha=<40 heksa>` HANYA bila semuanya lolos;
 *   PB3 langkah freshness produksi: beda dengan HEAD main = job MERAH tanpa output (bukan hijau-tanpa-kerja);
 *   PB4 fungsi kesehatan identik dengan staging: penanda tiga kali berturut-turut, rollback sekali bila gagal;
 *   PB5 perintah jauh: `EXPECT_ENV=production`, penanda, dan skrip server di jalur yang benar (dan staging tetap staging);
 *   PB6 validasi: nilai staging yang salah pasang di environment Production ditolak SEBELUM menyentuh server, tanpa
 *       mencetak nilainya.
 *
 * Hindari lulus palsu: tiap penolakan membuktikan juga tidak ada output, tidak ada pemanggilan jaringan lanjutan, dan
 * kontrol positifnya (jalan normal dengan masukan yang sama) ada di test yang sama.
 */
class ProductionWorkflowStepsTest extends TestCase
{
    private const SHA = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    private const OTHER = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

    private const REPO = 'pemilik/repo-uji';

    private const MARKER = '0123456789abcdef0123456789abcdef';

    private const HEALTH = 'Upload, prepare, activate, and check health';

    private const VALIDATE = 'Validate and mask the deployment settings';

    private const GOOD_DEPLOY_PATH = '/home/pengguna/apps/aset-production';

    private const GOOD_DOCROOT = '/home/pengguna/domains/aset.parokisaya.com/public_html';

    private const GOOD_URL = 'https://aset.parokisaya.com';

    private ?DeploySandbox $sandbox = null;

    protected function tearDown(): void
    {
        if ($this->sandbox !== null) {
            $this->sandbox->destroy();
        }

        parent::tearDown();
    }

    private function sandbox(): DeploySandbox
    {
        $reason = DeploySandbox::unavailableReason();

        if ($reason !== null) {
            $this->markTestSkipped($reason);
        }

        if ($this->sandbox !== null) {
            return $this->sandbox;
        }

        $this->sandbox = DeploySandbox::make();
        $bin = fn (string $name, string $body) => file_put_contents($this->sandbox->native("bin/{$name}"), "#!/usr/bin/env bash\n{$body}\n");

        $bin('git', <<<'BASH'
            echo "git $*" >> "$FAKE_LOG"
            case ${FAKE_GIT_MODE:-same} in
                fail) echo "fatal: tidak dapat terhubung" >&2; exit 128 ;;
                empty) exit 0 ;;
                garbage) printf 'bukan-sha\trefs/heads/main\n'; exit 0 ;;
            esac
            printf '%s\trefs/heads/main\n' "$FAKE_GIT_SHA"
            BASH);
        $bin('gh', <<<'BASH'
            echo "gh $*" >> "$FAKE_LOG"
            [[ ${FAKE_GH_FAIL:-} == 1 ]] && { echo "gh: gagal" >&2; exit 1; }
            echo '{"workflow_runs":[]}'
            BASH);
        $bin('jq', <<<'BASH'
            echo "jq ${*:1:7}" >> "$FAKE_LOG"
            [[ ${FAKE_JQ_FAIL:-} == 1 ]] && exit 5
            printf '%s\n' "${FAKE_JQ_OUT:-none -}"
            BASH);
        $bin('ssh', <<<'BASH'
            echo "ssh-cmd ${@: -1}" >> "$FAKE_LOG"
            BASH);
        $bin('sleep', 'echo "sleep $*" >> "$FAKE_LOG"');
        $bin('curl', <<<'BASH'
            url=${@: -1}
            want_code=0
            for argument in "$@"; do
                [[ $argument == --write-out ]] && want_code=1
            done
            echo "curl $url" >> "$FAKE_LOG"

            if [[ $url == */up/release* ]]; then
                count=$(cat "$FAKE_COUNT" 2>/dev/null || echo 0)
                count=$((count + 1))
                echo "$count" > "$FAKE_COUNT"
                read -r -a sequence <<< "${FAKE_MARKER_SEQ:-new}"
                index=$((count - 1))
                ((index >= ${#sequence[@]})) && index=$((${#sequence[@]} - 1))
                case ${sequence[$index]} in
                    new) printf '%s' "$RELEASE_MARKER" ;;
                    old) printf '%s' "ffffffffffffffffffffffffffffffff" ;;
                esac
                exit 0
            fi

            code=200
            if [[ -n ${FAKE_FAIL_PATH:-} && $url == *"$FAKE_FAIL_PATH" ]]; then
                code=${FAKE_FAIL_CODE:-503}
            fi
            ((want_code == 1)) && printf '%s' "$code"
            exit 0
            BASH);
        $this->sandbox->sh('chmod +x "$ROOT"/bin/git "$ROOT"/bin/gh "$ROOT"/bin/jq "$ROOT"/bin/ssh "$ROOT"/bin/sleep "$ROOT"/bin/curl');

        return $this->sandbox;
    }

    /**
     * @return array<string, mixed>
     */
    private function workflow(string $file = 'deploy-production.yml'): array
    {
        return WorkflowGuard::parse((string) file_get_contents(ProductionWorkflowGuard::root().'/.github/workflows/'.$file));
    }

    /** `run:` langkah di job `$job` menurut `id` atau `name`. */
    private function stepRun(string $job, string $idOrName, string $file = 'deploy-production.yml'): string
    {
        foreach ($this->workflow($file)['jobs'][$job]['steps'] as $step) {
            if (($step['id'] ?? null) === $idOrName || ($step['name'] ?? null) === $idOrName) {
                return (string) $step['run'];
            }
        }

        $this->fail("langkah {$idOrName} tidak ada di job {$job} pada {$file}");
    }

    private function bashScript(string $name, string $run): string
    {
        file_put_contents($this->sandbox()->native($name), "#!/usr/bin/env bash\nset -eo pipefail\n".$run);

        return $this->sandbox()->posixPath($name);
    }

    /** @return list<string> */
    private function logged(string $prefix): array
    {
        return array_values(array_filter($this->sandbox()->logLines(), fn (string $line): bool => str_starts_with($line, $prefix)));
    }

    private function emptyLog(): void
    {
        file_put_contents($this->sandbox()->native('log.txt'), '');
    }

    // ------------------------------------------------------------------ PB1: program jq gerbang

    /**
     * Jalur `jq` sungguhan. Tanpa `jq`: di CI (env `CI` terisi) test GAGAL supaya bukti program `jq` gerbang tidak hilang
     * diam-diam bila runner berganti; di mesin lokal tanpa `jq` test dilewati.
     */
    private function requireJq(): string
    {
        $jq = (new ExecutableFinder)->find('jq');

        if ($jq !== null) {
            return $jq;
        }

        $inCi = getenv('CI');

        if ($inCi !== false && $inCi !== '' && $inCi !== '0' && strtolower($inCi) !== 'false') {
            $this->fail('jq tidak ada di runner CI: program jq gerbang tidak terbukti (pasang jq di workflow tests).');
        }

        $this->markTestSkipped('jq tidak terpasang di mesin ini; program jq gerbang diuji di CI (ubuntu-latest memasangnya).');
    }

    private function gateFilter(): string
    {
        $this->assertSame(1, preg_match("/^\s*TESTS_FILTER='(.*?)'\s*$/ms", $this->stepRun('gate', 'gate'), $match), 'TESTS_FILTER tidak terbaca dari langkah gate');

        return $match[1];
    }

    /**
     * @param  list<array<string, mixed>>  $runs
     */
    private function evaluateFilter(array $runs, string $sha = self::SHA, string $repo = self::REPO): string
    {
        $jq = $this->requireJq();

        $process = new Process([$jq, '-r', '--arg', 'sha', $sha, '--arg', 'repo', $repo, $this->gateFilter()]);
        $process->setInput((string) json_encode(['workflow_runs' => $runs]));
        $process->run();

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());

        return trim($process->getOutput());
    }

    /**
     * @return array<string, array{0: list<array<string, mixed>>, 1: string}>
     */
    public static function filterCases(): array
    {
        $run = fn (array $overrides = []): array => self::baseRun($overrides);
        $url = fn (int $number): string => "https://github.com/pemilik/repo-uji/actions/runs/{$number}";

        return [
            'satu run sukses' => [[$run()], 'success '.$url(5)],
            'run terbaru sukses, yang lama gagal' => [[$run(['run_number' => 5, 'conclusion' => 'failure']), $run(['run_number' => 6, 'html_url' => $url(6)])], 'success '.$url(6)],
            'run lama sukses, run terbaru gagal' => [[$run(['run_number' => 5]), $run(['run_number' => 6, 'conclusion' => 'failure', 'html_url' => $url(6)])], 'failure '.$url(6)],
            'urutan daftar dibalik' => [[$run(['run_number' => 6, 'conclusion' => 'failure', 'html_url' => $url(6)]), $run(['run_number' => 5])], 'failure '.$url(6)],
            'nomor run dibandingkan sebagai angka (10 lebih baru dari 9)' => [[$run(['run_number' => 9, 'conclusion' => 'failure']), $run(['run_number' => 10, 'html_url' => $url(10)])], 'success '.$url(10)],
            'percobaan ulang sukses mengalahkan percobaan pertama gagal' => [[$run(['run_number' => 6, 'run_attempt' => 1, 'conclusion' => 'failure']), $run(['run_number' => 6, 'run_attempt' => 2, 'html_url' => $url(6)])], 'success '.$url(6)],
            'percobaan ulang gagal mengalahkan percobaan pertama sukses' => [[$run(['run_number' => 6, 'run_attempt' => 1]), $run(['run_number' => 6, 'run_attempt' => 2, 'conclusion' => 'failure', 'html_url' => $url(6)])], 'failure '.$url(6)],
            'sedang berjalan' => [[$run(['status' => 'in_progress', 'conclusion' => null])], 'pending '.$url(5)],
            'run terbaru menunggu, yang lama sukses' => [[$run(['run_number' => 5]), $run(['run_number' => 6, 'status' => 'queued', 'conclusion' => null, 'html_url' => $url(6)])], 'pending '.$url(6)],
            'hanya event pull_request' => [[$run(['event' => 'pull_request'])], 'none -'],
            'sha lain' => [[$run(['head_sha' => self::OTHER])], 'none -'],
            'repo fork' => [[$run(['head_repository' => ['full_name' => 'orang-lain/repo-uji']])], 'none -'],
            'repo kepala kosong' => [[$run(['head_repository' => null])], 'none -'],
            'berkas workflow deploy.yml' => [[$run(['path' => '.github/workflows/deploy.yml'])], 'none -'],
            'cabang lain' => [[$run(['head_branch' => 'dev'])], 'none -'],
            'jalur dengan akhiran ref' => [[$run(['path' => '.github/workflows/tests.yml@refs/heads/main'])], 'success '.$url(5)],
            'selesai tanpa kesimpulan' => [[$run(['conclusion' => null])], 'none '.$url(5)],
            'run sukses milik sha lain tidak menolong run gagal sha ini' => [[$run(['head_sha' => self::OTHER, 'run_number' => 9]), $run(['run_number' => 5, 'conclusion' => 'failure'])], 'failure '.$url(5)],
            'daftar kosong' => [[], 'none -'],
        ];
    }

    /**
     * Satu run `tests.yml` yang sah menurut gerbang (provider statis dipanggil sebelum instans ada).
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private static function baseRun(array $overrides): array
    {
        return $overrides + [
            'head_sha' => self::SHA,
            'event' => 'push',
            'head_branch' => 'main',
            'head_repository' => ['full_name' => self::REPO],
            'path' => '.github/workflows/tests.yml',
            'status' => 'completed',
            'conclusion' => 'success',
            'run_number' => 5,
            'run_attempt' => 1,
            'html_url' => 'https://github.com/pemilik/repo-uji/actions/runs/5',
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $runs
     */
    #[DataProvider('filterCases')]
    public function test_pb1_the_gate_jq_program_counts_only_runs_of_tests_yml_push_main_this_repo_and_this_sha(array $runs, string $expected): void
    {
        $this->assertSame($expected, $this->evaluateFilter($runs));
    }

    public function test_pb1b_a_response_without_workflow_runs_means_none(): void
    {
        $jq = $this->requireJq();

        $process = new Process([$jq, '-r', '--arg', 'sha', self::SHA, '--arg', 'repo', self::REPO, $this->gateFilter()]);
        $process->setInput('{"message":"Not Found"}');
        $process->run();

        $this->assertSame('none -', trim($process->getOutput()));
    }

    public function test_pb1c_the_filter_is_a_literal_without_any_workflow_context(): void
    {
        $filter = $this->gateFilter();

        $this->assertStringNotContainsString('${{', $filter);
        $this->assertStringNotContainsString('$SHA', $filter);
        $this->assertStringNotContainsString('$REPO', $filter);
        $this->assertStringContainsString('$sha', $filter);
        $this->assertStringContainsString('$repo', $filter);
    }

    // ------------------------------------------------------------------ PB2: aliran skrip gerbang

    /**
     * @param  array<string, string|false>  $env
     * @return array{exit: int, out: string, err: string, output: string}
     */
    private function runGate(array $env = []): array
    {
        $sandbox = $this->sandbox();
        $this->emptyLog();
        file_put_contents($sandbox->native('github_output.txt'), '');
        file_put_contents($sandbox->native('summary.txt'), '');

        return $sandbox->runScript($this->bashScript('gate.sh', $this->stepRun('gate', 'gate')), [], $env + [
            'SHA' => self::SHA,
            'REPO' => self::REPO,
            'GH_TOKEN' => 'token-palsu',
            'GITHUB_OUTPUT' => $sandbox->posixPath('github_output.txt'),
            'GITHUB_STEP_SUMMARY' => $sandbox->posixPath('summary.txt'),
            'FAKE_GIT_MODE' => 'same',
            'FAKE_GIT_SHA' => self::SHA,
            'FAKE_JQ_OUT' => 'success https://github.com/pemilik/repo-uji/actions/runs/9',
        ]);
    }

    private function githubOutput(): string
    {
        return (string) file_get_contents($this->sandbox()->native('github_output.txt'));
    }

    private function summary(): string
    {
        return (string) file_get_contents($this->sandbox()->native('summary.txt'));
    }

    public function test_pb2_a_green_commit_that_is_the_head_of_main_passes_and_writes_only_the_sha_output_and_the_summary(): void
    {
        $result = $this->runGate();

        $this->assertSame(0, $result['exit'], $result['output']);
        $this->assertSame('sha='.self::SHA."\n", $this->githubOutput(), 'output hanya sha, tanpa baris lain');
        $this->assertStringContainsString(self::SHA, $this->summary());
        $this->assertStringContainsString('https://github.com/pemilik/repo-uji/actions/runs/9', $this->summary());
        $this->assertSame(['git ls-remote https://github.com/'.self::REPO.' refs/heads/main'], $this->logged('git '));
        $this->assertSame(['gh api -X GET repos/'.self::REPO.'/actions/workflows/tests.yml/runs -f head_sha='.self::SHA.' -f event=push -f branch=main -f per_page=20'], $this->logged('gh '));
        $this->assertSame(['jq -r --arg sha '.self::SHA.' --arg repo '.self::REPO], $this->logged('jq '));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function badShas(): array
    {
        return [
            'pendek' => ['abc'],
            'huruf besar' => [strtoupper(self::SHA)],
            'kosong' => [''],
            'suntikan' => ['$(touch pwned)'],
            'terlalu panjang' => [self::SHA.'a'],
            'cabang bukan sha' => ['main'],
            'dengan spasi' => [self::SHA.' '],
        ];
    }

    #[DataProvider('badShas')]
    public function test_pb2b_a_malformed_sha_is_refused_before_any_network_call_and_writes_no_output(string $sha): void
    {
        $result = $this->runGate(['SHA' => $sha]);

        $this->assertNotSame(0, $result['exit'], $result['output']);
        $this->assertStringContainsString('::error::sha harus 40 karakter heksadesimal huruf kecil', $result['output']);
        $this->assertSame([], $this->logged('git '));
        $this->assertSame([], $this->logged('gh '));
        $this->assertSame('', $this->githubOutput());
        $this->assertFalse($this->sandbox()->exists('../pwned'));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function badRepos(): array
    {
        return [
            'tanpa pemilik' => ['repo'],
            'spasi' => ['pemilik/repo uji'],
            'titik koma' => ['pemilik/repo;touch x'],
            'tiga bagian' => ['a/b/c'],
            'kosong' => [''],
        ];
    }

    #[DataProvider('badRepos')]
    public function test_pb2c_a_malformed_repository_name_is_refused_before_any_network_call(string $repo): void
    {
        $result = $this->runGate(['REPO' => $repo]);

        $this->assertNotSame(0, $result['exit']);
        $this->assertStringContainsString('::error::nama repo tidak sah', $result['output']);
        $this->assertSame([], $this->logged('git '));
        $this->assertSame([], $this->logged('gh '));
        $this->assertSame('', $this->githubOutput());
    }

    public function test_pb2d_a_commit_that_is_not_the_head_of_main_is_refused_without_asking_for_the_tests_runs(): void
    {
        $result = $this->runGate(['FAKE_GIT_SHA' => self::OTHER]);

        $this->assertNotSame(0, $result['exit']);
        $this->assertStringContainsString('::error::sha bukan HEAD main saat ini', $result['output']);
        $this->assertSame([], $this->logged('gh '));
        $this->assertSame('', $this->githubOutput());
    }

    /**
     * @return array<string, array{0: array<string, string>, 1: string}>
     */
    public static function networkFailures(): array
    {
        return [
            'ls-remote gagal' => [['FAKE_GIT_MODE' => 'fail'], '::error::git ls-remote gagal'],
            'ls-remote kosong' => [['FAKE_GIT_MODE' => 'empty'], '::error::HEAD main tidak terbaca'],
            'ls-remote bukan sha' => [['FAKE_GIT_MODE' => 'garbage'], '::error::HEAD main tidak terbaca'],
            'gh gagal' => [['FAKE_GH_FAIL' => '1'], '::error::daftar run tests tidak terbaca'],
            'jq gagal' => [['FAKE_JQ_FAIL' => '1'], '::error::jawaban daftar run tidak dapat dibaca'],
        ];
    }

    /**
     * @param  array<string, string>  $env
     */
    #[DataProvider('networkFailures')]
    public function test_pb2e_every_network_or_parse_failure_stops_the_gate_hard_without_output(array $env, string $message): void
    {
        $result = $this->runGate($env);

        $this->assertNotSame(0, $result['exit'], $result['output']);
        $this->assertStringContainsString($message, $result['output']);
        $this->assertSame('', $this->githubOutput());
        $this->assertSame('', $this->summary());
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function notSuccess(): array
    {
        return [
            'gagal' => ['failure https://github.com/pemilik/repo-uji/actions/runs/9', 'failure'],
            'dibatalkan' => ['cancelled https://github.com/pemilik/repo-uji/actions/runs/9', 'cancelled'],
            'belum selesai' => ['pending https://github.com/pemilik/repo-uji/actions/runs/9', 'pending'],
            'tidak ada run' => ['none -', 'none'],
        ];
    }

    #[DataProvider('notSuccess')]
    public function test_pb2f_anything_but_success_refuses_the_deploy_and_names_the_verdict(string $jqOut, string $verdict): void
    {
        $result = $this->runGate(['FAKE_JQ_OUT' => $jqOut]);

        $this->assertNotSame(0, $result['exit'], $result['output']);
        $this->assertStringContainsString("::error::workflow tests untuk sha ini berstatus {$verdict}", $result['output']);
        $this->assertSame('', $this->githubOutput(), 'tanpa output, job build tidak jalan');
    }

    public function test_pb2g_a_run_url_that_is_not_a_github_address_is_replaced_in_the_summary(): void
    {
        $result = $this->runGate(['FAKE_JQ_OUT' => 'success https://jahat.example/x|[klik](javascript:alert(1))']);

        $this->assertSame(0, $result['exit'], $result['output']);
        $this->assertStringNotContainsString('jahat.example', $this->summary());
        $this->assertStringContainsString('run tests: -', $this->summary());
    }

    // ------------------------------------------------------------------ PB3: freshness produksi

    /**
     * @param  array<string, string|false>  $env
     * @return array{exit: int, out: string, err: string, output: string}
     */
    private function runFreshness(array $env = []): array
    {
        $sandbox = $this->sandbox();
        $this->emptyLog();
        file_put_contents($sandbox->native('github_output.txt'), '');

        return $sandbox->runScript($this->bashScript('freshness.sh', $this->stepRun('deploy', 'freshness')), [], $env + [
            'HEAD_SHA' => self::SHA,
            'REPO' => self::REPO,
            'GITHUB_OUTPUT' => $sandbox->posixPath('github_output.txt'),
            'FAKE_GIT_MODE' => 'same',
            'FAKE_GIT_SHA' => self::SHA,
        ]);
    }

    public function test_pb3_the_gated_commit_still_the_head_of_main_is_current_and_read_anonymously(): void
    {
        $result = $this->runFreshness();

        $this->assertSame(0, $result['exit'], $result['output']);
        $this->assertSame("current=true\n", $this->githubOutput());
        $this->assertSame(['git ls-remote https://github.com/'.self::REPO.' refs/heads/main'], $this->logged('git '));
    }

    public function test_pb3b_main_moving_after_the_gate_makes_the_job_red_not_green_without_work(): void
    {
        $result = $this->runFreshness(['FAKE_GIT_SHA' => self::OTHER]);

        $this->assertSame(1, $result['exit'], $result['output']);
        $this->assertStringContainsString('::error::main bergerak sejak gerbang; jalankan ulang', $result['output']);
        $this->assertSame('', $this->githubOutput(), 'tanpa output apa pun: langkah sesudahnya tidak jalan');
        $this->assertStringNotContainsString('current=false', $this->githubOutput());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function unreadableHeads(): array
    {
        return ['gagal' => ['fail'], 'kosong' => ['empty'], 'bukan sha' => ['garbage']];
    }

    #[DataProvider('unreadableHeads')]
    public function test_pb3c_an_unreadable_head_of_main_stops_hard_without_output(string $mode): void
    {
        $result = $this->runFreshness(['FAKE_GIT_MODE' => $mode]);

        $this->assertNotSame(0, $result['exit']);
        $this->assertStringContainsString('::error::', $result['output']);
        $this->assertSame('', $this->githubOutput());
    }

    public function test_pb3d_a_malformed_gated_sha_is_refused_before_any_git_call(): void
    {
        $result = $this->runFreshness(['HEAD_SHA' => '$(touch pwned)']);

        $this->assertNotSame(0, $result['exit']);
        $this->assertStringContainsString('sha commit tidak sah', $result['output']);
        $this->assertSame([], $this->logged('git '));
        $this->assertSame('', $this->githubOutput());
    }

    // ------------------------------------------------------------------ PB4: fungsi kesehatan identik dengan staging

    /** Fungsi bash tingkat atas (kolom 0) di skrip langkah, diambil apa adanya. */
    private function extractFunction(string $run, string $name): string
    {
        $this->assertSame(1, preg_match('/^'.preg_quote($name, '/').'\(\) \{\R.*?^\}$/ms', $run, $match), "fungsi {$name} tidak ditemukan di langkah");

        return $match[0];
    }

    /**
     * @param  array<string, string|false>  $env
     * @return array{exit: int, out: string, err: string, output: string}
     */
    private function runHealth(string $mode, string $sequence = 'new', array $env = []): array
    {
        $sandbox = $this->sandbox();
        $run = $this->stepRun('deploy', self::HEALTH);
        $functions = implode("\n\n", array_map(fn (string $name): string => $this->extractFunction($run, $name), ['check_url', 'wait_for_marker', 'verify_release']));

        file_put_contents($sandbox->native('harness.sh'), <<<BASH
            #!/usr/bin/env bash
            set -euo pipefail

            {$functions}

            remote_script() {
              echo "remote_script \$*" >> "\$FAKE_LOG"
              return "\${FAKE_ROLLBACK_EXIT:-0}"
            }

            case \$1 in
              marker) wait_for_marker "\$APP_URL" "\$RELEASE_MARKER" ;;
              verify) verify_release ;;
            esac
            BASH);

        $sandbox->sh('rm -f "$ROOT/count.txt"');
        $this->emptyLog();

        return $sandbox->runScript($sandbox->posixPath('harness.sh'), [$mode], $env + [
            'APP_URL' => self::GOOD_URL,
            'RELEASE_MARKER' => self::MARKER,
            'FAKE_MARKER_SEQ' => $sequence,
            'FAKE_COUNT' => $sandbox->posixPath('count.txt'),
        ]);
    }

    /** @return list<string> */
    private function curlPaths(): array
    {
        $paths = [];

        foreach ($this->logged('curl ') as $line) {
            $paths[] = (string) preg_replace('/\?nc=\d+$/', '', substr($line, strlen('curl '.self::GOOD_URL)));
        }

        return $paths;
    }

    public function test_pb4_the_whole_production_health_step_is_valid_bash_and_the_functions_come_from_it(): void
    {
        $sandbox = $this->sandbox();
        $file = $sandbox->native('step.sh');
        file_put_contents($file, "set -euo pipefail\n".$this->stepRun('deploy', self::HEALTH));

        $process = new Process([(string) DeploySandbox::bashBinary(), '-n', DeploySandbox::posix($file)]);
        $process->run();

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());

        foreach (['check_url', 'wait_for_marker', 'verify_release', 'remote', 'remote_script'] as $function) {
            $this->assertStringContainsString($function.'()', $this->stepRun('deploy', self::HEALTH));
        }
    }

    public function test_pb4b_three_new_markers_then_every_page_in_order_pass_without_rollback(): void
    {
        $result = $this->runHealth('verify', 'old old new new new');

        $this->assertSame(0, $result['exit'], $result['output']);
        $this->assertSame(['/up/release', '/up/release', '/up/release', '/up/release', '/up/release', '/up', '/login', '/build/manifest.json', '/portal/masuk'], $this->curlPaths());
        $this->assertSame([], $this->logged('remote_script '));
        $this->assertStringContainsString('penanda rilis cocok (3 dari 3', $result['output']);
    }

    public function test_pb4f_a_wrong_answer_in_between_restarts_the_streak_so_three_in_a_row_are_needed_again(): void
    {
        $result = $this->runHealth('verify', 'new new old new new new');

        $this->assertSame(0, $result['exit'], $result['output']);
        $this->assertSame(array_fill(0, 6, '/up/release'), array_slice($this->curlPaths(), 0, 6));
        $this->assertSame(['/up', '/login', '/build/manifest.json', '/portal/masuk'], array_slice($this->curlPaths(), 6));
        $this->assertStringContainsString('penanda rilis belum cocok (percobaan 3 dari 30)', $result['output']);
    }

    public function test_pb4c_an_old_release_that_never_answers_the_new_marker_rolls_back_once_and_fails(): void
    {
        $result = $this->runHealth('verify', 'old');

        $this->assertSame(1, $result['exit'], $result['output']);
        $this->assertSame(['remote_script rollback'], $this->logged('remote_script '));
        $this->assertSame(array_fill(0, 30, '/up/release'), array_slice($this->curlPaths(), 0, 30));
        $this->assertSame([], array_values(array_intersect($this->curlPaths(), ['/login', '/build/manifest.json', '/portal/masuk'])));
        $this->assertStringContainsString('::error::pemeriksaan kesehatan gagal', $result['output']);
    }

    public function test_pb4d_a_failing_page_after_the_marker_rolls_back_once_and_fails(): void
    {
        $result = $this->runHealth('verify', 'new new new', ['FAKE_FAIL_PATH' => '/login', 'FAKE_FAIL_CODE' => '503']);

        $this->assertSame(1, $result['exit'], $result['output']);
        $this->assertSame(['remote_script rollback'], $this->logged('remote_script '));
        $this->assertSame(12, count(array_filter($this->curlPaths(), fn (string $path): bool => $path === '/login')));
        $this->assertSame([], array_values(array_intersect($this->curlPaths(), ['/build/manifest.json', '/portal/masuk'])), 'halaman sesudah yang gagal tidak diperiksa');
    }

    public function test_pb4e_the_job_timeout_covers_the_worst_case_of_the_health_checks_with_room_for_the_rest(): void
    {
        $timeout = (int) $this->workflow()['jobs']['deploy']['timeout-minutes'];
        $run = $this->stepRun('deploy', self::HEALTH);

        $this->assertSame(1, preg_match('/wait_for_marker\(\) \{\R\s+local url=\$1 marker=\$2 attempts=\$\{3:-(\d+)\} delay=\$\{4:-(\d+)\}/', $run, $marker));
        $this->assertSame(1, preg_match('/check_url\(\) \{\R\s+local url=\$1 attempts=\$\{2:-(\d+)\}/', $run, $page));
        $this->assertSame(1, preg_match('/check_url\(\) \{.*?sleep (\d+)/s', $run, $pageDelay));

        $worstMinutes = (int) ceil(((int) $marker[1] * (15 + (int) $marker[2]) + 4 * (int) $page[1] * (15 + (int) $pageDelay[1]) + 60) / 60);

        $this->assertGreaterThanOrEqual($worstMinutes + 10, $timeout, "timeout {$timeout} menit tidak menyisakan 10 menit di atas hitungan terburuk {$worstMinutes} menit");
    }

    // ------------------------------------------------------------------ PB5: perintah jauh

    /**
     * @return list<string> perintah (argumen terakhir ssh) yang dicatat
     */
    private function runRemoteScript(string $file): array
    {
        $sandbox = $this->sandbox();
        $run = $this->stepRun('deploy', self::HEALTH, $file);

        $this->assertSame(1, preg_match('/^remote\(\) \{.*\}$/m', $run, $remote), 'fungsi remote tidak ditemukan');
        $remoteScript = $this->extractFunction($run, 'remote_script');

        file_put_contents($sandbox->native('remote.sh'), <<<BASH
            #!/usr/bin/env bash
            set -euo pipefail
            ssh_opts=(-o BatchMode=yes)
            target="deploy@host.example.test"
            SSH_PORT=22
            DEPLOY_PATH="/srv/aset-uji"
            PHP_BIN="/opt/php84/bin/php"
            DOCROOT_PATH="/srv/docroot"
            APP_URL="https://uji.example.test"
            RELEASE_MARKER="0123456789abcdef0123456789abcdef"

            {$remote[0]}

            {$remoteScript}

            remote_script prepare 20261212093000-abcdef123456
            BASH);
        $this->emptyLog();

        $result = $sandbox->runScript($sandbox->posixPath('remote.sh'), []);
        $this->assertSame(0, $result['exit'], $result['output']);

        return array_map(fn (string $line): string => substr($line, strlen('ssh-cmd ')), $this->logged('ssh-cmd '));
    }

    public function test_pb5_the_production_remote_command_carries_expect_env_production_the_marker_and_the_server_script(): void
    {
        $commands = $this->runRemoteScript('deploy-production.yml');

        $this->assertCount(1, $commands);
        $this->assertStringContainsString('EXPECT_ENV=production', $commands[0]);
        $this->assertStringNotContainsString('EXPECT_ENV=staging', $commands[0]);
        $this->assertStringContainsString('RELEASE_MARKER=0123456789abcdef0123456789abcdef', $commands[0]);
        $this->assertStringContainsString('DEPLOY_PATH=/srv/aset-uji', $commands[0]);
        $this->assertStringContainsString('bash /srv/aset-uji/incoming/remote.sh prepare 20261212093000-abcdef123456', $commands[0]);
    }

    public function test_pb5b_the_staging_remote_command_stays_staging(): void
    {
        $commands = $this->runRemoteScript('deploy.yml');

        $this->assertCount(1, $commands);
        $this->assertStringContainsString('EXPECT_ENV=staging', $commands[0]);
        $this->assertStringNotContainsString('EXPECT_ENV=production', $commands[0]);
        $this->assertStringContainsString('bash /srv/aset-uji/incoming/remote.sh prepare 20261212093000-abcdef123456', $commands[0]);
    }

    // ------------------------------------------------------------------ PB6: validasi nilai produksi

    /**
     * @param  array<string, string>  $env
     * @return array{exit: int, out: string, err: string, output: string}
     */
    private function runValidation(array $env = []): array
    {
        $sandbox = $this->sandbox();

        return $sandbox->runScript($this->bashScript('validate.sh', $this->stepRun('deploy', self::VALIDATE)), [], $env + [
            'DEPLOY_PATH' => self::GOOD_DEPLOY_PATH,
            'DOCROOT_PATH' => self::GOOD_DOCROOT,
            'PHP_BIN' => '/opt/alt/php84/usr/bin/php',
            'APP_URL' => self::GOOD_URL,
            'SSH_PORT' => '65002',
        ]);
    }

    /** Keluaran tanpa baris perintah penyamaran (baris itu memang memuat nilai; runner menggantinya dengan `***`). */
    private function visibleOutput(string $output): string
    {
        return implode("\n", array_filter(preg_split('/\R/', $output) ?: [], fn (string $line): bool => ! str_starts_with($line, '::add-mask::')));
    }

    public function test_pb6_the_correct_production_values_pass_and_the_paths_are_masked_before_any_check(): void
    {
        $result = $this->runValidation();

        $this->assertSame(0, $result['exit'], $result['output']);

        $lines = array_values(array_filter(preg_split('/\R/', $result['output']) ?: []));
        $this->assertSame('::add-mask::'.self::GOOD_DEPLOY_PATH, $lines[0]);
        $this->assertSame('::add-mask::'.self::GOOD_DOCROOT, $lines[1]);
        $this->assertSame('::add-mask::pengguna', $lines[2], 'nama pengguna turunan ikut disamarkan');
        $this->assertSame('', trim($this->visibleOutput($result['output'])), 'lulus tanpa mencetak apa pun selain penyamaran');
    }

    /**
     * @return array<string, array{0: array<string, string>, 1: string}>
     */
    public static function wrongValues(): array
    {
        return [
            'jalur staging' => [['DEPLOY_PATH' => '/home/pengguna/apps/aset-staging'], 'secret DEPLOY_PATH harus berakhir di aset-production'],
            'akhiran mirip' => [['DEPLOY_PATH' => '/home/pengguna/apps/aset-production-baru'], 'secret DEPLOY_PATH harus berakhir di aset-production'],
            'awalan mirip' => [['DEPLOY_PATH' => '/home/pengguna/apps/lama-aset-production'], 'secret DEPLOY_PATH harus berakhir di aset-production'],
            'APP_URL staging (akhiran produksi)' => [['APP_URL' => 'https://staging-aset.parokisaya.com'], 'variable APP_URL bukan alamat produksi yang dipatok'],
            'APP_URL produksi dengan awalan' => [['APP_URL' => 'https://www.aset.parokisaya.com'], 'variable APP_URL bukan alamat produksi yang dipatok'],
            'APP_URL produksi dengan akhiran' => [['APP_URL' => 'https://aset.parokisaya.com.contoh.test'], 'variable APP_URL bukan alamat produksi yang dipatok'],
            'APP_URL http' => [['APP_URL' => 'http://aset.parokisaya.com'], 'variable APP_URL harus berbentuk https://host tanpa jalur'],
            'docroot milik domain staging' => [['DOCROOT_PATH' => '/home/pengguna/domains/staging-aset.parokisaya.com/public_html'], 'host pada secret DOCROOT_PATH tidak sama dengan host APP_URL'],
            'docroot domain lain' => [['DOCROOT_PATH' => '/home/pengguna/domains/lain.example.test/public_html'], 'host pada secret DOCROOT_PATH tidak sama dengan host APP_URL'],
        ];
    }

    /**
     * @param  array<string, string>  $env
     */
    #[DataProvider('wrongValues')]
    public function test_pb6b_staging_values_misplaced_in_the_production_environment_are_refused_without_printing_them(array $env, string $message): void
    {
        $result = $this->runValidation($env);

        $this->assertSame(1, $result['exit'], $result['output']);
        $this->assertStringContainsString($message, $result['output']);

        $visible = $this->visibleOutput($result['output']);

        foreach ([...array_values($env), 'staging-aset', 'aset-staging', 'aset-production-baru', '/home/pengguna'] as $value) {
            $this->assertStringNotContainsString($value, $visible, 'pesan galat tidak memuat nilai');
        }
    }

    public function test_pb6c_the_staging_shape_checks_still_run_first(): void
    {
        foreach (['DEPLOY_PATH' => '/tmp/apps/aset-production', 'PHP_BIN' => 'php', 'SSH_PORT' => 'abc'] as $key => $value) {
            $result = $this->runValidation([$key => $value]);

            $this->assertSame(1, $result['exit'], $key);
            $this->assertStringContainsString('::error::', $result['output'], $key);
        }
    }
}
