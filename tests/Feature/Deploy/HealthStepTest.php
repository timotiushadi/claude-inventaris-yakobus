<?php

namespace Tests\Feature\Deploy;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\Support\DeploySandbox;
use Tests\Support\WorkflowGuard;
use Tests\TestCase;

/**
 * Jalur D, checkpoint D.4a (G-362), R8 dan HS1-HS4: pemeriksaan kesehatan di `.github/workflows/deploy.yml` dijalankan
 * SUNGGUHAN. Fungsi bash `check_url`, `wait_for_marker`, dan `verify_release` diekstrak dari skrip `run:` langkah
 * "Upload, prepare, activate, and check health" (teks yang sama persis dengan yang dijalankan runner) dan dijalankan
 * dengan bash sungguhan, `curl` dan `sleep` PALSU di PATH, serta `remote_script` palsu yang hanya mencatat. `WorkflowGuard`
 * W18 hanya memeriksa BENTUK workflow; test ini membuktikan perilakunya:
 *
 *   - rilis lama (yang masih di cache jalur PHP) tidak boleh meloloskan deploy: penanda `/up/release` harus cocok TIGA KALI
 *     BERTURUT-TURUT, dibandingkan ISINYA (bukan kode HTTP, yang 200 di rilis lama juga), maksimum 30 percobaan, jeda 10 detik;
 *   - sesudah penanda: `/up`, `/login`, `/build/manifest.json`, `/portal/masuk` berurutan, berhenti di yang pertama gagal;
 *   - penanda tidak cocok atau halaman mana pun gagal = rollback kode (sekali) dan status 1.
 *
 * Hindari lulus palsu: `curl` palsu menjawab 200 untuk semua halaman biasa, jadi satu-satunya hal yang membedakan rilis
 * lama dan baru adalah isi `/up/release`; tiap halaman diuji gagal satu per satu.
 */
class HealthStepTest extends TestCase
{
    private const STEP = 'Upload, prepare, activate, and check health';

    private const MARKER = '0123456789abcdef0123456789abcdef';

    private DeploySandbox $sandbox;

    protected function setUp(): void
    {
        parent::setUp();

        $reason = DeploySandbox::unavailableReason();

        if ($reason !== null) {
            $this->markTestSkipped($reason);
        }

        $this->sandbox = DeploySandbox::make();

        file_put_contents($this->sandbox->native('bin/curl'), <<<'BASH'
            #!/usr/bin/env bash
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
                    near) printf '%s' "${RELEASE_MARKER}0" ;;
                    html) printf '%s' "<html><body>404 Not Found</body></html>" ;;
                    empty) ;;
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
        file_put_contents($this->sandbox->native('bin/sleep'), "#!/usr/bin/env bash\necho \"sleep \$*\" >> \"\$FAKE_LOG\"\n");
        $this->sandbox->sh('chmod +x "$ROOT/bin/curl" "$ROOT/bin/sleep"');

        file_put_contents($this->sandbox->native('harness.sh'), $this->harness());
    }

    protected function tearDown(): void
    {
        if (isset($this->sandbox)) {
            $this->sandbox->destroy();
        }

        parent::tearDown();
    }

    private function stepRun(): string
    {
        $raw = (string) file_get_contents(dirname(__DIR__, 3).'/.github/workflows/deploy.yml');

        foreach (WorkflowGuard::parse($raw)['jobs']['deploy']['steps'] as $step) {
            if (($step['name'] ?? null) === self::STEP) {
                return (string) $step['run'];
            }
        }

        $this->fail('langkah "'.self::STEP.'" tidak ada di deploy.yml');
    }

    /** Fungsi bash tingkat atas (kolom 0) di skrip langkah, diambil apa adanya. */
    private function extractFunction(string $run, string $name): string
    {
        $this->assertSame(1, preg_match('/^'.preg_quote($name, '/').'\(\) \{\R.*?^\}$/ms', $run, $match), "fungsi {$name} tidak ditemukan di langkah");

        return $match[0];
    }

    private function harness(): string
    {
        $run = $this->stepRun();
        $functions = implode("\n\n", array_map(fn (string $name): string => $this->extractFunction($run, $name), ['check_url', 'wait_for_marker', 'verify_release']));

        return <<<BASH
            #!/usr/bin/env bash
            set -euo pipefail

            {$functions}

            # Pengganti `remote_script` sungguhan (ssh): hanya mencatat; FAKE_ROLLBACK_EXIT mengatur hasilnya.
            remote_script() {
              echo "remote_script \$*" >> "\$FAKE_LOG"
              return "\${FAKE_ROLLBACK_EXIT:-0}"
            }

            case \$1 in
              marker) wait_for_marker "\$APP_URL" "\$RELEASE_MARKER" ;;
              verify) verify_release ;;
            esac
            BASH;
    }

    /**
     * @param  array<string, string|false>  $env
     * @return array{exit: int, out: string, err: string, output: string}
     */
    private function runHarness(string $mode, string $sequence = 'new', array $env = []): array
    {
        $this->sandbox->sh('rm -f "$ROOT/count.txt"');
        file_put_contents($this->sandbox->native('log.txt'), '');

        return $this->sandbox->runScript($this->sandbox->posixPath('harness.sh'), [$mode], $env + [
            'APP_URL' => DeploySandbox::APP_URL,
            'RELEASE_MARKER' => self::MARKER,
            'FAKE_MARKER_SEQ' => $sequence,
            'FAKE_COUNT' => $this->sandbox->posixPath('count.txt'),
        ]);
    }

    /** @return list<string> */
    private function curlUrls(): array
    {
        $urls = [];

        foreach ($this->sandbox->logLines() as $line) {
            if (str_starts_with($line, 'curl ')) {
                $urls[] = substr($line, 5);
            }
        }

        return $urls;
    }

    /**
     * Jalur (tanpa host dan tanpa parameter `nc`) setiap panggilan curl, berurutan.
     *
     * @return list<string>
     */
    private function curlPaths(): array
    {
        return array_map(fn (string $url): string => (string) preg_replace('/\?nc=\d+$/', '', substr($url, strlen(DeploySandbox::APP_URL))), $this->curlUrls());
    }

    /** @return list<string> */
    private function logged(string $prefix): array
    {
        return array_values(array_filter($this->sandbox->logLines(), fn (string $line): bool => str_starts_with($line, $prefix)));
    }

    public function test_hs0_the_whole_step_script_is_valid_bash_and_the_functions_were_extracted_from_it(): void
    {
        $file = $this->sandbox->native('step.sh');
        file_put_contents($file, "set -euo pipefail\n".$this->stepRun());

        $process = new Process([(string) DeploySandbox::bashBinary(), '-n', DeploySandbox::posix($file)]);
        $process->run();

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertStringContainsString('wait_for_marker()', (string) file_get_contents($this->sandbox->native('harness.sh')));
        $this->assertStringContainsString('verify_release()', (string) file_get_contents($this->sandbox->native('harness.sh')));
    }

    public function test_hs5_the_job_timeout_covers_the_worst_case_of_the_health_checks_with_room_for_the_rest(): void
    {
        $raw = (string) file_get_contents(dirname(__DIR__, 3).'/.github/workflows/deploy.yml');
        $timeout = (int) WorkflowGuard::parse($raw)['jobs']['deploy']['timeout-minutes'];
        $run = $this->stepRun();

        $this->assertSame(1, preg_match('/wait_for_marker\(\) \{\R\s+local url=\$1 marker=\$2 attempts=\$\{3:-(\d+)\} delay=\$\{4:-(\d+)\}/', $run, $marker), 'bawaan wait_for_marker tidak terbaca');
        $this->assertSame(1, preg_match('/check_url\(\) \{\R\s+local url=\$1 attempts=\$\{2:-(\d+)\}/', $run, $page), 'bawaan check_url tidak terbaca');
        $this->assertSame(1, preg_match('/check_url\(\) \{.*?sleep (\d+)/s', $run, $pageDelay));

        $curlMax = 15;
        $markerSeconds = (int) $marker[1] * ($curlMax + (int) $marker[2]);
        $pagesSeconds = 4 * (int) $page[1] * ($curlMax + (int) $pageDelay[1]);
        $worstMinutes = (int) ceil(($markerSeconds + $pagesSeconds + 60) / 60);

        $this->assertGreaterThanOrEqual($worstMinutes + 10, $timeout, "timeout {$timeout} menit tidak menyisakan 10 menit di atas hitungan terburuk {$worstMinutes} menit");
    }

    /**
     * @return array<string, array{0: string, 1: int, 2: int}> [urutan jawaban /up/release, panggilan curl yang diharapkan, jeda yang diharapkan]
     */
    public static function passingSequences(): array
    {
        return [
            'rilis lama empat kali lalu baru tiga kali' => ['old old old old new new new', 7, 6],
            'baru, lama, lalu baru tiga kali (hitungan berurutan diulang dari nol)' => ['new old new new new', 5, 4],
            'baru tiga kali langsung' => ['new new new', 3, 2],
            'halaman 404 dan jawaban kosong sebelum baru' => ['html empty new new new', 5, 4],
            'dua baru, lama, tiga baru' => ['new new old new new new', 6, 5],
        ];
    }

    #[DataProvider('passingSequences')]
    public function test_r8_the_marker_must_match_three_times_in_a_row_before_the_release_counts_as_live(string $sequence, int $calls, int $sleeps): void
    {
        $result = $this->runHarness('marker', $sequence);

        $this->assertSame(0, $result['exit'], $result['output']);
        $this->assertCount($calls, $this->curlUrls(), 'tepat sebanyak itu panggilan curl: lulus HANYA sesudah tiga jawaban baru berturut-turut');
        $this->assertSame(array_fill(0, $calls, '/up/release'), $this->curlPaths());
        $this->assertSame(array_fill(0, $sleeps, 'sleep 10'), $this->logged('sleep '), 'jeda 10 detik di antara percobaan, tanpa jeda sesudah lulus');
        $this->assertStringContainsString('penanda rilis cocok (3 dari 3', $result['output']);
    }

    public function test_r8b_every_marker_request_carries_a_fresh_cache_buster_query(): void
    {
        $this->runHarness('marker', 'old old old new new new');

        foreach ($this->curlUrls() as $url) {
            $this->assertMatchesRegularExpression('#^'.preg_quote(DeploySandbox::APP_URL, '#').'/up/release\?nc=\d+$#', $url);
        }
    }

    public function test_r8c_an_old_release_that_never_answers_the_new_marker_fails_after_thirty_attempts_with_one_rollback(): void
    {
        $result = $this->runHarness('verify', 'old');

        $this->assertSame(1, $result['exit'], $result['output']);

        $paths = $this->curlPaths();
        $this->assertSame(array_fill(0, 30, '/up/release'), array_slice($paths, 0, 30), 'tepat 30 percobaan penanda');
        $this->assertCount(29, $this->logged('sleep '), 'tanpa jeda sesudah percobaan terakhir');
        $this->assertSame(['remote_script rollback'], $this->logged('remote_script '), 'rollback tepat satu kali');

        // Halaman lain TIDAK diperiksa (rilis lama menjawab 200 di sana); satu-satunya /up sesudah rollback hanya informatif.
        $this->assertSame(['/up'], array_slice($paths, 30));
        $this->assertStringContainsString('::error::pemeriksaan kesehatan gagal', $result['output']);
        $this->assertSame([], array_values(array_intersect($paths, ['/login', '/build/manifest.json', '/portal/masuk'])));
    }

    public function test_r8d_three_new_answers_then_every_page_in_order_and_no_rollback(): void
    {
        $result = $this->runHarness('verify', 'new new new');

        $this->assertSame(0, $result['exit'], $result['output']);
        $this->assertSame(['/up/release', '/up/release', '/up/release', '/up', '/login', '/build/manifest.json', '/portal/masuk'], $this->curlPaths());
        $this->assertSame([], $this->logged('remote_script '));
    }

    public function test_r8e_an_empty_or_html_answer_is_not_a_match_even_though_the_http_status_would_be_200(): void
    {
        foreach (['empty', 'html'] as $answer) {
            $result = $this->runHarness('marker', $answer);

            $this->assertSame(1, $result['exit'], $answer);
            $this->assertCount(30, $this->curlUrls(), $answer);
        }
    }

    public function test_r8f_a_marker_that_only_looks_similar_is_not_a_match(): void
    {
        // Rilis lama dapat menjawab hal yang mirip; satu karakter lebih sudah bukan penanda ini.
        $result = $this->runHarness('marker', 'near');

        $this->assertSame(1, $result['exit']);
        $this->assertCount(30, $this->curlUrls());
        $this->assertStringNotContainsString('penanda rilis cocok', $result['output']);
    }

    public function test_hs1_the_portal_entry_page_is_part_of_the_health_list_in_the_workflow(): void
    {
        $this->assertStringContainsString('check_url "$APP_URL/portal/masuk"', $this->stepRun());
    }

    /**
     * @return array<string, array{0: string, 1: int, 2: list<string>}> [jalur yang gagal, kode, jalur yang boleh dipanggil]
     */
    public static function failingPages(): array
    {
        return [
            '/up 500' => ['/up', 500, ['/up']],
            '/login 503' => ['/login', 503, ['/up', '/login']],
            'manifest 403' => ['/build/manifest.json', 403, ['/up', '/login', '/build/manifest.json']],
            'portal 403' => ['/portal/masuk', 403, ['/up', '/login', '/build/manifest.json', '/portal/masuk']],
            'portal 404' => ['/portal/masuk', 404, ['/up', '/login', '/build/manifest.json', '/portal/masuk']],
        ];
    }

    /**
     * @param  list<string>  $reached
     */
    #[DataProvider('failingPages')]
    public function test_hs2_any_failing_page_after_the_marker_triggers_one_rollback_and_stops_the_remaining_checks(string $path, int $code, array $reached): void
    {
        $result = $this->runHarness('verify', 'new new new', ['FAKE_FAIL_PATH' => $path, 'FAKE_FAIL_CODE' => (string) $code]);

        $this->assertSame(1, $result['exit'], $result['output']);

        $afterMarker = array_slice($this->curlPaths(), 3);

        $this->assertSame(['remote_script rollback'], $this->logged('remote_script '));

        // Halaman yang gagal dicoba 12 kali (bawaan check_url); /up ditambah satu pemeriksaan informatif sesudah rollback.
        $attempts = count(array_filter($afterMarker, fn (string $page): bool => $page === $path));
        $this->assertSame($path === '/up' ? 13 : 12, $attempts);

        // Halaman SESUDAH yang gagal tidak diperiksa.
        $this->assertSame([], array_values(array_diff(array_unique($afterMarker), [...$reached, '/up'])));
    }

    public function test_hs3_a_curl_that_answers_200_for_every_page_cannot_pass_a_release_whose_marker_is_old(): void
    {
        // Penjaga lulus palsu: `curl` palsu memang menjawab 200 untuk semua halaman biasa. Yang menggagalkan hanya isi penanda.
        $result = $this->runHarness('verify', 'old');

        $this->assertSame(1, $result['exit']);
        $this->assertCount(1, array_filter($this->curlPaths(), fn (string $page): bool => $page === '/up'), 'hanya pemeriksaan informatif sesudah rollback');
    }

    public function test_hs4_a_failing_rollback_is_reported_and_the_job_still_fails(): void
    {
        $result = $this->runHarness('verify', 'old', ['FAKE_ROLLBACK_EXIT' => '1']);

        $this->assertSame(1, $result['exit']);
        $this->assertStringContainsString('::error::rollback gagal', $result['output']);
        $this->assertSame(['remote_script rollback'], $this->logged('remote_script '));
        $this->assertSame([], array_values(array_filter($this->curlPaths(), fn (string $page): bool => $page === '/up')), 'tanpa pemeriksaan sesudah rollback yang gagal');
    }
}
