<?php

namespace Tests\Feature\Deploy;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\DeploySandbox;
use Tests\Support\WorkflowGuard;
use Tests\TestCase;

/**
 * Jalur D, checkpoint D.3 (G-357), W17: langkah `freshness` di `.github/workflows/deploy.yml` dijalankan SUNGGUHAN
 * (skrip `run:` yang sama persis, dibaca dari YAML) dengan bash dan `git` PALSU. `WorkflowGuard::w17` hanya memeriksa
 * bentuk workflow; test ini membuktikan perilakunya: commit yang masih HEAD main = `current=true`; commit usang =
 * `current=false`, exit 0, catatan "dilewati"; gagal membaca HEAD main atau masukan tak sah = exit 1 TANPA menulis
 * output (jadi langkah berikutnya, yang bersyarat `current == 'true'`, tidak jalan).
 */
class FreshnessStepTest extends TestCase
{
    private const HEAD = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    private const OTHER = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

    private DeploySandbox $sandbox;

    protected function setUp(): void
    {
        parent::setUp();

        $reason = DeploySandbox::unavailableReason();

        if ($reason !== null) {
            $this->markTestSkipped($reason);
        }

        $this->sandbox = DeploySandbox::make();

        file_put_contents($this->sandbox->native('bin/git'), <<<'BASH'
            #!/usr/bin/env bash
            echo "git $*" >> "$FAKE_LOG"
            case ${FAKE_GIT_MODE:-same} in
                fail) echo "fatal: tidak dapat terhubung" >&2; exit 128 ;;
                empty) exit 0 ;;
                garbage) printf 'bukan-sha\trefs/heads/main\n'; exit 0 ;;
            esac
            printf '%s\trefs/heads/main\n' "$FAKE_GIT_SHA"
            BASH);
        $this->sandbox->sh('chmod +x "$ROOT/bin/git"');
        file_put_contents($this->sandbox->native('script.sh'), $this->freshnessScript());
        file_put_contents($this->sandbox->native('github_output.txt'), '');
    }

    protected function tearDown(): void
    {
        if (isset($this->sandbox)) {
            $this->sandbox->destroy();
        }

        parent::tearDown();
    }

    private function freshnessScript(): string
    {
        $raw = (string) file_get_contents(dirname(__DIR__, 3).'/.github/workflows/deploy.yml');
        $step = WorkflowGuard::parse($raw)['jobs']['deploy']['steps'][0];

        $this->assertSame('freshness', $step['id']);

        return "#!/usr/bin/env bash\nset -eo pipefail\n".$step['run'];
    }

    /**
     * @param  array<string, string|false>  $env
     * @return array{exit: int, out: string, err: string, output: string}
     */
    private function runStep(array $env = []): array
    {
        return $this->sandbox->runScript($this->sandbox->posixPath('script.sh'), [], $env + [
            'HEAD_SHA' => self::HEAD,
            'REPO' => 'pemilik/repo-uji',
            'GITHUB_OUTPUT' => $this->sandbox->posixPath('github_output.txt'),
            'FAKE_GIT_MODE' => 'same',
            'FAKE_GIT_SHA' => self::HEAD,
        ]);
    }

    private function githubOutput(): string
    {
        return trim((string) file_get_contents($this->sandbox->native('github_output.txt')));
    }

    /** @return list<string> */
    private function gitCalls(): array
    {
        return array_values(array_filter($this->sandbox->logLines(), fn (string $line): bool => str_starts_with($line, 'git ')));
    }

    public function test_f1_a_commit_that_is_still_the_head_of_main_is_current(): void
    {
        $result = $this->runStep();

        $this->assertSame(0, $result['exit'], $result['output']);
        $this->assertSame('current=true', $this->githubOutput());
        $this->assertStringNotContainsString('dilewati', $result['output']);
    }

    public function test_f2_an_outdated_commit_is_skipped_with_a_notice_and_exit_zero(): void
    {
        $result = $this->runStep(['FAKE_GIT_SHA' => self::OTHER]);

        $this->assertSame(0, $result['exit'], $result['output']);
        $this->assertSame('current=false', $this->githubOutput());
        $this->assertStringContainsString('::notice::Deploy dilewati', $result['output']);
    }

    public function test_f3_the_remote_head_is_read_anonymously_from_the_public_repo_for_main_only(): void
    {
        $this->assertSame(0, $this->runStep()['exit']);

        $this->assertSame(['git ls-remote https://github.com/pemilik/repo-uji refs/heads/main'], $this->gitCalls());
    }

    public function test_f4_a_failing_ls_remote_stops_hard_and_writes_no_output(): void
    {
        $result = $this->runStep(['FAKE_GIT_MODE' => 'fail']);

        $this->assertNotSame(0, $result['exit']);
        $this->assertStringContainsString('::error::', $result['output']);
        $this->assertSame('', $this->githubOutput(), 'tanpa output, langkah berikutnya tidak boleh jalan');
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function unreadableHeads(): array
    {
        return [
            'tanpa baris' => ['empty'],
            'bukan sha' => ['garbage'],
        ];
    }

    #[DataProvider('unreadableHeads')]
    public function test_f5_an_unreadable_remote_head_stops_hard_and_writes_no_output(string $mode): void
    {
        $result = $this->runStep(['FAKE_GIT_MODE' => $mode]);

        $this->assertNotSame(0, $result['exit']);
        $this->assertStringContainsString('::error::HEAD main tidak terbaca', $result['output']);
        $this->assertSame('', $this->githubOutput());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function badHeads(): array
    {
        return [
            'pendek' => ['abc'],
            'huruf besar' => [strtoupper(self::HEAD)],
            'kosong' => [''],
            'suntikan' => ['$(touch pwned)'],
            'terlalu panjang' => [self::HEAD.'a'],
        ];
    }

    #[DataProvider('badHeads')]
    public function test_f6_a_malformed_head_sha_is_refused_before_any_git_call(string $head): void
    {
        $result = $this->runStep(['HEAD_SHA' => $head]);

        $this->assertNotSame(0, $result['exit']);
        $this->assertStringContainsString('sha commit tidak sah', $result['output']);
        $this->assertSame([], $this->gitCalls());
        $this->assertSame('', $this->githubOutput());
        $this->assertFalse($this->sandbox->exists('../pwned'));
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
            'jalur naik' => ['../x/y'],
            'tiga bagian' => ['a/b/c'],
            'kosong' => [''],
        ];
    }

    #[DataProvider('badRepos')]
    public function test_f7_a_malformed_repository_name_is_refused_before_any_git_call(string $repo): void
    {
        $result = $this->runStep(['REPO' => $repo]);

        $this->assertNotSame(0, $result['exit']);
        $this->assertStringContainsString('nama repo tidak sah', $result['output']);
        $this->assertSame([], $this->gitCalls());
        $this->assertSame('', $this->githubOutput());
    }
}
