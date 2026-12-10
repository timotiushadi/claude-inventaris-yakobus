<?php

namespace Tests\Feature\Deploy;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\Support\DeploySandbox;
use Tests\TestCase;

/**
 * Jalur D, checkpoint D.3 (G-357), S1-S11 dan S13-S15 (S12 ada di {@see BuildPackageScriptTest}): skrip server
 * `scripts/deploy/remote.sh` dijalankan dengan bash SUNGGUHAN di kotak pasir ({@see DeploySandbox}): HOME
 * sementara, PHP_BIN palsu yang hanya mencatat argumen, `mariadb-dump` palsu, dan pembungkus `ln`/`mv`/`rm`
 * yang mencatat. Yang dibuktikan: urutan perintah, kegagalan berhenti SEBELUM langkah berikutnya, `current`
 * tidak pernah rusak atau hilang, dan masukan jahat ditolak.
 *
 * Test yang menjalankan `prepare` sampai berhasil butuh izin berkas POSIX (skrip menolak .env yang lebih longgar
 * dari 640); di Windows (Git Bash) izin tidak ada, jadi dilewati dan dijalankan di Linux (CI dan kontainer).
 */
class RemoteDeployScriptTest extends TestCase
{
    private DeploySandbox $sandbox;

    protected function setUp(): void
    {
        parent::setUp();

        $reason = DeploySandbox::unavailableReason();

        if ($reason !== null) {
            $this->markTestSkipped($reason);
        }

        $this->sandbox = DeploySandbox::make();

        // Keadaan bawaan "runbook bagian 3 selesai": docroot sudah menjadi tautan ke current/public. `prepare` kini
        // memeriksanya di awal, jadi test yang tidak menguji docroot memakai keadaan ini; test docroot
        // (s13, s13b, s14, s16, e8) mengubahnya sendiri.
        $this->sandbox->linkDocroot();
    }

    protected function tearDown(): void
    {
        if (isset($this->sandbox)) {
            $this->sandbox->destroy();
        }

        parent::tearDown();
    }

    private function requireModes(): void
    {
        if (! DeploySandbox::posixModesSupported()) {
            $this->markTestSkipped('Butuh izin berkas POSIX (chmod/stat); dijalankan di Linux (CI dan kontainer).');
        }
    }

    /** Keadaan awal "server sudah pernah deploy": rilis A aktif, docroot benar. */
    private function serverWithActiveRelease(string $active = '20261201090000-aaaaaaaaaaaa'): void
    {
        $this->sandbox->makeRelease($active);
        $this->sandbox->setCurrent($active);
        $this->sandbox->linkDocroot();
    }

    private function id(int $n): string
    {
        return sprintf('202612%02d090000-%012x', $n, $n);
    }

    // ------------------------------------------------------------------ prepare

    public function test_s1_prepare_runs_preflight_optimize_migrate_storage_link_in_that_order_inside_the_release(): void
    {
        $this->requireModes();
        $this->sandbox->writeEnvFile(600);
        $this->sandbox->stageRelease();

        $result = $this->sandbox->remote('prepare', DeploySandbox::RELEASE_ID);

        $this->assertSame(0, $result['exit'], $result['output']);
        $this->assertSame([
            'artisan deploy:preflight --expect-env=staging --expect-url='.DeploySandbox::APP_URL,
            'artisan optimize',
            'artisan migrate --force',
            'artisan storage:link',
        ], $this->sandbox->artisanCalls());

        // Semua perintah artisan berjalan di dalam folder rilis, bukan di tempat lain.
        foreach ($this->sandbox->logLines() as $line) {
            if (str_starts_with($line, 'php ')) {
                $this->assertStringEndsWith(' @'.DeploySandbox::RELEASE_ID, $line);
            }
        }

        $id = DeploySandbox::RELEASE_ID;
        $this->assertSame($this->sandbox->deployPath().'/shared/.env', $this->sandbox->shOut("readlink \"\$DEPLOY/releases/{$id}/.env\""));
        $this->assertSame($this->sandbox->deployPath().'/shared/storage', $this->sandbox->shOut("readlink \"\$DEPLOY/releases/{$id}/storage\""));
        $this->assertTrue($this->sandbox->exists("releases/{$id}/bootstrap/cache"));
        $this->assertTrue($this->sandbox->exists('shared/storage/framework/views'));
        $this->assertTrue($this->sandbox->exists('shared/storage/app/public'));
        $this->assertTrue($this->sandbox->exists('shared/storage/logs'));
        $this->assertFalse($this->sandbox->exists("releases/{$id}.tmp"));

        // Menyiapkan BELUM mengaktifkan.
        $this->assertNull($this->sandbox->currentId());
        $this->assertNull($this->sandbox->previousId());
    }

    public function test_s1b_the_expected_environment_is_passed_to_the_preflight(): void
    {
        $this->requireModes();
        $this->sandbox->writeEnvFile(600);
        $this->sandbox->writeMyCnf(600);
        $this->sandbox->installDumper();
        $this->sandbox->stageRelease();

        $result = $this->sandbox->remote('prepare', DeploySandbox::RELEASE_ID, ['EXPECT_ENV' => 'production']);

        $this->assertSame(0, $result['exit'], $result['output']);
        $this->assertSame('artisan deploy:preflight --expect-env=production --expect-url='.DeploySandbox::APP_URL, $this->sandbox->artisanCalls()[0]);
    }

    // ------------------------------------------------------------------ penanda rilis (D.4a, G-362, R5 dan R6)

    /**
     * @return array<string, array{0: string|false}>
     */
    public static function badReleaseMarkers(): array
    {
        return [
            'tidak ada' => [false],
            'kosong' => [''],
            'terlalu pendek' => ['abc'],
            'tiga puluh satu heksa' => [str_repeat('a', 31)],
            'tiga puluh tiga heksa' => [str_repeat('a', 33)],
            'huruf besar' => [str_repeat('A', 32)],
            'bukan heksa' => [str_repeat('g', 32)],
            'suntikan perintah' => [';rm -rf x;'],
            'substitusi perintah' => ['$(touch pwned)'],
            'baris baru di belakang' => [str_repeat('a', 32)."\n"],
            'spasi di belakang' => [str_repeat('a', 32).' '],
            'jalur naik' => ['../'.str_repeat('a', 29)],
        ];
    }

    #[DataProvider('badReleaseMarkers')]
    public function test_r5_prepare_refuses_a_missing_or_malformed_release_marker_before_touching_anything(string|false $marker): void
    {
        // Docroot sengaja rusak dan shared/.env tidak ada: bila penanda tidak diperiksa LEBIH DULU, pesannya salah satu itu.
        $this->sandbox->stageRelease();
        $this->sandbox->makeDocrootFolder();
        $before = $this->sandbox->releaseIds();

        $result = $this->sandbox->remote('prepare', DeploySandbox::RELEASE_ID, ['RELEASE_MARKER' => $marker]);

        $this->assertNotSame(0, $result['exit']);
        $this->assertStringContainsString('GAGAL: RELEASE_MARKER wajib 32 karakter heksadesimal huruf kecil', $result['output']);
        $this->assertStringNotContainsString('docroot', $result['output']);
        $this->assertStringNotContainsString('shared/.env', $result['output']);
        $this->assertSame([], $this->sandbox->artisanCalls());
        $this->assertSame($before, $this->sandbox->releaseIds(), 'releases/ tidak berubah');
        $this->assertFalse($this->sandbox->exists('shared/storage'), 'shared/ tidak disentuh');
        $this->assertTrue($this->sandbox->exists('incoming/release-'.DeploySandbox::RELEASE_ID.'.tar.gz'));
        $this->assertFalse($this->sandbox->exists('../pwned'));
        $this->assertFalse($this->sandbox->exists('pwned'));

        if (is_string($marker) && $marker !== '') {
            $this->assertStringNotContainsString(trim($marker), $result['output'], 'nilai penanda tidak dicetak');
        }
    }

    public function test_r5b_the_marker_is_not_required_by_activate_rollback_and_cleanup(): void
    {
        $this->serverWithActiveRelease('20261202090000-bbbbbbbbbbbb');
        $this->sandbox->makeRelease('20261201090000-aaaaaaaaaaaa');
        $this->sandbox->setPrevious('20261201090000-aaaaaaaaaaaa');

        $this->assertSame(0, $this->sandbox->remote('cleanup', null, ['RELEASE_MARKER' => false])['exit']);
        $this->assertSame(0, $this->sandbox->remote('rollback', null, ['RELEASE_MARKER' => false])['exit']);
        $this->assertSame(0, $this->sandbox->remote('activate', '20261202090000-bbbbbbbbbbbb', ['RELEASE_MARKER' => false])['exit']);
    }

    public function test_r6_prepare_writes_the_marker_into_the_release_root_outside_public_and_unreadable_to_others(): void
    {
        $this->requireModes();
        $this->sandbox->writeEnvFile(600);
        // Paket yang (salah) membawa penanda palsu: harus tertimpa penanda deploy ini.
        // Dengan izin 755 di paket: berkas lama tidak boleh mempertahankan izinnya.
        $this->sandbox->stageRelease(DeploySandbox::RELEASE_ID, ['RELEASE_MARKER' => str_repeat('0', 32)."\n"], ['RELEASE_MARKER' => '755']);
        $id = DeploySandbox::RELEASE_ID;

        $result = $this->sandbox->remote('prepare', $id);

        $this->assertSame(0, $result['exit'], $result['output']);
        $this->assertSame(DeploySandbox::MARKER."\n", (string) $this->sandbox->sh("cat \"\$DEPLOY/releases/{$id}/RELEASE_MARKER\"")['out']);
        $this->assertSame('640', $this->sandbox->mode("releases/{$id}/RELEASE_MARKER"));

        // Bukan berkas web: tidak ada penanda di bawah public/, dan tidak terbaca oleh "other" (web server berjalan di grup lain).
        $this->assertSame('', $this->sandbox->shOut("find \"\$DEPLOY/releases/{$id}/public\" -name RELEASE_MARKER -print"));
        $this->assertNotContains("releases/{$id}/RELEASE_MARKER", $this->sandbox->otherAccessible("releases/{$id}", ["releases/{$id}/public"]));
        $this->assertStringNotContainsString(DeploySandbox::MARKER, $result['output'], 'penanda tidak dicetak ke log');
    }

    public function test_r6c_a_marker_that_arrives_in_the_package_as_a_symbolic_link_is_replaced_not_written_through(): void
    {
        $this->requireModes();
        $this->sandbox->writeEnvFile(600);
        $id = DeploySandbox::RELEASE_ID;
        $this->sandbox->stageRelease($id);
        $this->sandbox->shOut("echo tidak-boleh-berubah > \"\$ROOT/luar.txt\" && cd \"\$ROOT/stage/{$id}\" && ln -s \"\$ROOT/luar.txt\" RELEASE_MARKER && tar -czf \"\$DEPLOY/incoming/release-{$id}.tar.gz\" .");

        $result = $this->sandbox->remote('prepare', $id);

        $this->assertSame(0, $result['exit'], $result['output']);
        $this->assertSame('tidak-boleh-berubah', $this->sandbox->shOut('cat "$ROOT/luar.txt"'), 'penulisan tidak boleh melewati tautan dari paket');
        $this->assertSame(0, $this->sandbox->sh("[ -f \"\$DEPLOY/releases/{$id}/RELEASE_MARKER\" ] && [ ! -L \"\$DEPLOY/releases/{$id}/RELEASE_MARKER\" ]")['exit']);
        $this->assertSame(DeploySandbox::MARKER, $this->sandbox->shOut("cat \"\$DEPLOY/releases/{$id}/RELEASE_MARKER\""));
        $this->assertSame('640', $this->sandbox->mode("releases/{$id}/RELEASE_MARKER"));
    }

    public function test_r6b_activating_a_release_keeps_the_marker_closed_to_others(): void
    {
        $this->requireModes();
        $this->sandbox->writeEnvFile(600);
        $this->sandbox->stageRelease();
        $id = DeploySandbox::RELEASE_ID;

        $this->assertSame(0, $this->sandbox->remote('prepare', $id)['exit']);
        $this->assertSame(0, $this->sandbox->remote('activate', $id)['exit']);

        $this->assertSame('640', $this->sandbox->mode("releases/{$id}/RELEASE_MARKER"));
        $this->assertSame(DeploySandbox::MARKER, $this->sandbox->shOut('cat "$DEPLOY/current/RELEASE_MARKER"'));
    }

    public function test_s2_prepare_without_the_shared_env_fails_before_anything_is_run_or_created(): void
    {
        $this->sandbox->stageRelease();

        $result = $this->sandbox->remote('prepare', DeploySandbox::RELEASE_ID);

        $this->assertNotSame(0, $result['exit']);
        $this->assertStringContainsString('GAGAL: shared/.env tidak ada', $result['output']);
        $this->assertSame([], $this->sandbox->artisanCalls());
        $this->assertSame([], $this->sandbox->releaseIds());
    }

    public function test_s3_a_world_readable_env_fails_before_the_preflight(): void
    {
        $this->requireModes();
        $this->sandbox->stageRelease();

        foreach ([644, 660, 666, 777, 604] as $mode) {
            $this->sandbox->writeEnvFile($mode);

            $result = $this->sandbox->remote('prepare', DeploySandbox::RELEASE_ID);

            $this->assertNotSame(0, $result['exit'], "mode {$mode}");
            $this->assertStringContainsString('izin shared/.env', $result['output'], "mode {$mode}");
            $this->assertSame([], $this->sandbox->artisanCalls(), "mode {$mode}");
            $this->assertSame([], $this->sandbox->releaseIds(), "mode {$mode}");
        }
    }

    public function test_s3b_modes_640_and_600_and_400_are_accepted(): void
    {
        $this->requireModes();
        $this->sandbox->stageRelease();

        foreach ([640, 600, 400] as $mode) {
            $this->sandbox->writeEnvFile($mode);
            $id = $this->id($mode % 90 + 1);
            $this->sandbox->stageRelease($id);

            $result = $this->sandbox->remote('prepare', $id);

            $this->assertSame(0, $result['exit'], "mode {$mode}: ".$result['output']);
        }
    }

    public function test_s4_a_failing_preflight_stops_before_migrate_and_leaves_current_untouched(): void
    {
        $this->requireModes();
        $this->serverWithActiveRelease();
        $this->sandbox->writeEnvFile(600);
        $this->sandbox->stageRelease();

        $result = $this->sandbox->remote('prepare', DeploySandbox::RELEASE_ID, ['FAKE_PHP_FAIL' => 'deploy:preflight']);

        $this->assertNotSame(0, $result['exit']);
        $this->assertSame(['artisan deploy:preflight --expect-env=staging --expect-url='.DeploySandbox::APP_URL], $this->sandbox->artisanCalls());
        $this->assertSame('20261201090000-aaaaaaaaaaaa', $this->sandbox->currentId());
        // Rilis yang gagal dibuang, jadi menjalankan ulang dengan id yang sama dimungkinkan.
        $this->assertFalse($this->sandbox->exists('releases/'.DeploySandbox::RELEASE_ID));
        $this->assertFalse($this->sandbox->exists('releases/'.DeploySandbox::RELEASE_ID.'.tmp'));
    }

    public function test_s5_a_failing_migrate_leaves_current_untouched_and_skips_storage_link(): void
    {
        $this->requireModes();
        $this->serverWithActiveRelease();
        $this->sandbox->writeEnvFile(600);
        $this->sandbox->stageRelease();

        $result = $this->sandbox->remote('prepare', DeploySandbox::RELEASE_ID, ['FAKE_PHP_FAIL' => 'migrate']);

        $this->assertNotSame(0, $result['exit']);
        $this->assertNotContains('artisan storage:link', $this->sandbox->artisanCalls());
        $this->assertSame('20261201090000-aaaaaaaaaaaa', $this->sandbox->currentId());
        $this->assertNull($this->sandbox->previousId());
        $this->assertFalse($this->sandbox->exists('releases/'.DeploySandbox::RELEASE_ID));
    }

    public function test_s5b_a_failed_prepare_can_be_rerun_with_the_same_id_after_the_cause_is_fixed(): void
    {
        $this->requireModes();
        $this->sandbox->writeEnvFile(600);
        $this->sandbox->stageRelease();

        $this->assertNotSame(0, $this->sandbox->remote('prepare', DeploySandbox::RELEASE_ID, ['FAKE_PHP_FAIL' => 'optimize'])['exit']);

        $second = $this->sandbox->remote('prepare', DeploySandbox::RELEASE_ID);

        $this->assertSame(0, $second['exit'], $second['output']);
        $this->assertTrue($this->sandbox->exists('releases/'.DeploySandbox::RELEASE_ID));
    }

    public function test_s10_an_existing_my_cnf_makes_a_private_backup_before_migrate(): void
    {
        $this->requireModes();
        $this->sandbox->writeEnvFile(600);
        $this->sandbox->writeMyCnf(600);
        $this->sandbox->installDumper();
        $this->sandbox->stageRelease();
        $id = DeploySandbox::RELEASE_ID;

        $result = $this->sandbox->remote('prepare', $id, ['FAKE_BACKUP_FILE' => $this->sandbox->deployPath()."/backups/{$id}.sql.gz"]);

        $this->assertSame(0, $result['exit'], $result['output']);
        $this->assertTrue($this->sandbox->exists("backups/{$id}.sql.gz"));
        $this->assertSame('600', $this->sandbox->mode("backups/{$id}.sql.gz"));
        $this->assertContains('migrate-saw-backup=yes', $this->sandbox->logLines());
        $this->assertNotContains('migrate-saw-backup=no', $this->sandbox->logLines());
        $this->assertContains(
            'mariadb-dump --defaults-extra-file='.$this->sandbox->deployPath().'/shared/.my.cnf --single-transaction --quick --no-tablespaces inventory_stg',
            $this->sandbox->logLines(),
        );
        // Berkas sementara tidak tertinggal.
        $this->assertFalse($this->sandbox->exists("backups/{$id}.sql.gz.tmp"));
    }

    public function test_s10b_without_my_cnf_staging_warns_and_continues_without_a_dump(): void
    {
        $this->requireModes();
        $this->sandbox->writeEnvFile(600);
        $this->sandbox->installDumper();
        $this->sandbox->stageRelease();

        $result = $this->sandbox->remote('prepare', DeploySandbox::RELEASE_ID);

        $this->assertSame(0, $result['exit'], $result['output']);
        $this->assertStringContainsString('TANPA cadangan', $result['output']);
        $this->assertSame([], array_filter($this->sandbox->logLines(), fn (string $line): bool => str_starts_with($line, 'mariadb-dump')));
        $this->assertContains('migrate-saw-backup=no', $this->sandbox->logLines());
    }

    public function test_s10c_without_my_cnf_production_fails_before_migrate(): void
    {
        $this->requireModes();
        $this->sandbox->writeEnvFile(600);
        $this->sandbox->stageRelease();

        $result = $this->sandbox->remote('prepare', DeploySandbox::RELEASE_ID, ['EXPECT_ENV' => 'production']);

        $this->assertNotSame(0, $result['exit']);
        $this->assertStringContainsString('.my.cnf wajib', $result['output']);
        $this->assertNotContains('artisan migrate --force', $this->sandbox->artisanCalls());
        $this->assertFalse($this->sandbox->exists('releases/'.DeploySandbox::RELEASE_ID));
    }

    public function test_s10d_a_failing_dump_stops_before_migrate_and_leaves_no_partial_backup(): void
    {
        $this->requireModes();
        $this->sandbox->writeEnvFile(600);
        $this->sandbox->writeMyCnf(600);
        $this->sandbox->installDumper();
        $this->sandbox->stageRelease();
        $id = DeploySandbox::RELEASE_ID;

        $result = $this->sandbox->remote('prepare', $id, ['FAKE_DUMP_FAIL' => '1']);

        $this->assertNotSame(0, $result['exit']);
        $this->assertNotContains('artisan migrate --force', $this->sandbox->artisanCalls());
        $this->assertFalse($this->sandbox->exists("backups/{$id}.sql.gz"));
        $this->assertFalse($this->sandbox->exists("backups/{$id}.sql.gz.tmp"));
    }

    public function test_s10e_a_my_cnf_looser_than_600_is_refused(): void
    {
        $this->requireModes();
        $this->sandbox->writeEnvFile(600);
        $this->sandbox->writeMyCnf(640);
        $this->sandbox->installDumper();
        $this->sandbox->stageRelease();

        $result = $this->sandbox->remote('prepare', DeploySandbox::RELEASE_ID);

        $this->assertNotSame(0, $result['exit']);
        $this->assertStringContainsString('izin shared/.my.cnf', $result['output']);
        $this->assertNotContains('artisan migrate --force', $this->sandbox->artisanCalls());
    }

    public function test_s10f_only_the_seven_newest_backups_are_kept(): void
    {
        $this->requireModes();
        $this->sandbox->writeEnvFile(600);
        $this->sandbox->writeMyCnf(600);
        $this->sandbox->installDumper();
        $this->sandbox->shOut('mkdir -p "$DEPLOY/backups" && for n in 1 2 3 4 5 6 7 8; do : > "$DEPLOY/backups/2026110${n}090000-aaaaaaaaaaaa.sql.gz"; done');
        $this->sandbox->stageRelease();

        $this->assertSame(0, $this->sandbox->remote('prepare', DeploySandbox::RELEASE_ID)['exit']);

        $kept = array_filter(explode("\n", $this->sandbox->shOut('ls -1 "$DEPLOY/backups"')));
        $this->assertCount(7, $kept);
        $this->assertContains(DeploySandbox::RELEASE_ID.'.sql.gz', $kept);
        $this->assertNotContains('20261101090000-aaaaaaaaaaaa.sql.gz', $kept);
        $this->assertNotContains('20261102090000-aaaaaaaaaaaa.sql.gz', $kept);
    }

    public function test_s11_an_existing_release_id_fails_and_the_existing_release_is_not_deleted(): void
    {
        $this->requireModes();
        $this->sandbox->writeEnvFile(600);
        $this->sandbox->stageRelease();
        $this->sandbox->makeRelease(DeploySandbox::RELEASE_ID);

        $result = $this->sandbox->remote('prepare', DeploySandbox::RELEASE_ID);

        $this->assertNotSame(0, $result['exit']);
        $this->assertStringContainsString('sudah ada', $result['output']);
        $this->assertSame([], $this->sandbox->artisanCalls());
        // Penanda rilis yang sudah ada TIDAK ikut terhapus oleh jalur pembersihan kegagalan.
        $this->assertTrue($this->sandbox->exists('releases/'.DeploySandbox::RELEASE_ID.'/marker.txt'));
    }

    public function test_s9_malicious_or_malformed_release_ids_are_rejected_without_side_effects(): void
    {
        $this->sandbox->writeEnvFile(600);
        $this->sandbox->stageRelease();
        $this->serverWithActiveRelease();

        $evil = [
            '../x',
            '20261202093000-abcdef123456/../../x',
            ';touch pwned;',
            '$(touch pwned)',
            '`touch pwned`',
            '20261202093000-ABCDEF123456',
            '20261202093000-abcdef12345',
            '20261202093000-abcdef1234567',
            '2026120209300-abcdef123456',
            '20261202093000_abcdef123456',
            '20261202093000-abcdef123456 ',
            '',
        ];

        foreach (['prepare', 'activate'] as $command) {
            foreach ($evil as $id) {
                $before = $this->sandbox->releaseIds();
                $result = $this->sandbox->remote($command, $id);

                $this->assertNotSame(0, $result['exit'], "{$command} '{$id}'");
                $this->assertStringContainsString('id rilis tidak sah', $result['output'], "{$command} '{$id}'");
                $this->assertSame($before, $this->sandbox->releaseIds(), "{$command} '{$id}'");
                $this->assertFalse($this->sandbox->exists('../pwned'), "{$command} '{$id}'");
                $this->assertFalse($this->sandbox->exists('pwned'), "{$command} '{$id}'");
            }
        }

        $this->assertSame([], $this->sandbox->artisanCalls());
        $this->assertSame('20261201090000-aaaaaaaaaaaa', $this->sandbox->currentId());
    }

    public function test_s9b_a_missing_release_id_is_rejected_for_prepare_and_activate(): void
    {
        foreach (['prepare', 'activate'] as $command) {
            $result = $this->sandbox->remote($command);

            $this->assertNotSame(0, $result['exit'], $command);
            $this->assertStringContainsString('id rilis tidak sah', $result['output'], $command);
        }
    }

    public function test_e1_php_older_than_8_4_is_refused_before_anything_is_extracted(): void
    {
        $this->requireModes();
        $this->sandbox->writeEnvFile(600);
        $this->sandbox->stageRelease();

        $result = $this->sandbox->remote('prepare', DeploySandbox::RELEASE_ID, ['FAKE_PHP_OLD' => '1']);

        $this->assertNotSame(0, $result['exit']);
        $this->assertStringContainsString('PHP 8.4', $result['output']);
        $this->assertSame([], $this->sandbox->artisanCalls());
        $this->assertSame([], $this->sandbox->releaseIds());
    }

    public function test_e1b_a_php_bin_that_is_not_executable_or_has_unsafe_characters_is_refused(): void
    {
        $cases = [
            'GAGAL: PHP_BIN tidak dapat dijalankan' => $this->sandbox->posixPath('bin/tidak-ada'),
            'GAGAL: PHP_BIN memuat karakter yang tidak diizinkan' => 'php',
            'GAGAL: PHP_BIN memuat segmen yang tidak diizinkan' => $this->sandbox->posixPath('bin/../bin/php84'),
        ];

        foreach ($cases as $message => $php) {
            $result = $this->sandbox->remote('prepare', DeploySandbox::RELEASE_ID, ['PHP_BIN' => $php]);

            $this->assertNotSame(0, $result['exit'], $php);
            $this->assertStringContainsString($message, $result['output'], $php);
        }

        $injection = $this->sandbox->remote('prepare', DeploySandbox::RELEASE_ID, ['PHP_BIN' => '/bin/php; touch x']);
        $this->assertNotSame(0, $injection['exit']);
        $this->assertStringContainsString('PHP_BIN memuat karakter yang tidak diizinkan', $injection['output']);
        $this->assertNotSame(0, $this->sandbox->sh('[ -e "$ROOT/x" ] || [ -e x ]')['exit'], 'perintah suntikan tidak boleh berjalan');
    }

    public function test_e2_a_deploy_path_outside_home_apps_is_refused(): void
    {
        $outside = $this->sandbox->posixPath('elsewhere/apps/aset-staging');
        $this->sandbox->shOut('mkdir -p "$ROOT/elsewhere/apps/aset-staging"');

        $cases = [
            'di luar HOME' => $outside,
            'bukan apps' => $this->sandbox->home().'/lain/aset-staging',
            'terlalu dalam' => $this->sandbox->home().'/apps/aset/staging',
            'segmen titik-titik' => $this->sandbox->home().'/apps/../apps/aset-staging',
            'huruf besar' => $this->sandbox->home().'/apps/Aset-Staging',
            'relatif' => 'apps/aset-staging',
            'kosong' => '',
            'spasi' => $this->sandbox->home().'/apps/aset staging',
            'garis miring akhir' => $this->sandbox->deployPath().'/',
        ];

        foreach (['prepare' => DeploySandbox::RELEASE_ID, 'activate' => DeploySandbox::RELEASE_ID, 'rollback' => null, 'cleanup' => null] as $command => $id) {
            foreach ($cases as $label => $path) {
                $result = $this->sandbox->remote($command, $id, ['DEPLOY_PATH' => $path]);

                $this->assertNotSame(0, $result['exit'], "{$command} {$label}");
                $this->assertStringContainsString('DEPLOY_PATH', $result['output'], "{$command} {$label}");
            }
        }
    }

    public function test_e3_an_app_url_that_is_not_plain_https_is_refused(): void
    {
        $this->sandbox->writeEnvFile(600);
        $this->sandbox->stageRelease();

        foreach (['http://staging.example.test', 'https://staging.example.test/aset', 'https://staging.example.test ', 'staging.example.test', '', 'https://a.test;touch x'] as $url) {
            $result = $this->sandbox->remote('prepare', DeploySandbox::RELEASE_ID, ['APP_URL' => $url]);

            $this->assertNotSame(0, $result['exit'], $url);
            $this->assertStringContainsString('APP_URL', $result['output'], $url);
        }
    }

    public function test_e4_an_unknown_expected_environment_is_refused(): void
    {
        $this->sandbox->writeEnvFile(600);
        $this->sandbox->stageRelease();

        $result = $this->sandbox->remote('prepare', DeploySandbox::RELEASE_ID, ['EXPECT_ENV' => 'local']);

        $this->assertNotSame(0, $result['exit']);
        $this->assertStringContainsString('EXPECT_ENV', $result['output']);
    }

    public function test_e5_a_package_that_carries_its_own_env_is_refused(): void
    {
        $this->requireModes();
        $this->sandbox->writeEnvFile(600);
        $this->sandbox->stageRelease(DeploySandbox::RELEASE_ID, ['.env' => "APP_KEY=base64:tidak-boleh\n"]);

        $result = $this->sandbox->remote('prepare', DeploySandbox::RELEASE_ID);

        $this->assertNotSame(0, $result['exit']);
        $this->assertSame([], $this->sandbox->artisanCalls());
        $this->assertFalse($this->sandbox->exists('releases/'.DeploySandbox::RELEASE_ID));
    }

    public function test_e6_a_missing_package_is_refused(): void
    {
        $this->requireModes();
        $this->sandbox->writeEnvFile(600);

        $result = $this->sandbox->remote('prepare', DeploySandbox::RELEASE_ID);

        $this->assertNotSame(0, $result['exit']);
        $this->assertStringContainsString('GAGAL: paket rilis tidak ditemukan', $result['output']);
        $this->assertSame([], $this->sandbox->artisanCalls());
        $this->assertSame([], $this->sandbox->releaseIds());
    }

    public function test_e7_an_unknown_command_prints_usage_and_fails(): void
    {
        foreach (['', 'deploy', 'PREPARE', 'prepare;ls'] as $command) {
            $result = $this->sandbox->remote($command);

            $this->assertNotSame(0, $result['exit'], $command);
            $this->assertStringContainsString('pemakaian', $result['output'], $command);
        }
    }

    // ------------------------------------------------------------------ activate

    public function test_s6_activate_swaps_current_atomically_and_records_the_previous_release(): void
    {
        $this->serverWithActiveRelease('20261201090000-aaaaaaaaaaaa');
        $this->sandbox->makeRelease('20261202090000-bbbbbbbbbbbb');

        $result = $this->sandbox->remote('activate', '20261202090000-bbbbbbbbbbbb', recorders: true);

        $this->assertSame(0, $result['exit'], $result['output']);
        $this->assertSame('20261202090000-bbbbbbbbbbbb', $this->sandbox->currentId());
        $this->assertSame('20261201090000-aaaaaaaaaaaa', $this->sandbox->previousId());

        $deploy = $this->sandbox->deployPath();
        $log = $this->sandbox->logLines();

        // Tautan sementara dibuat DI SAMPING current, lalu di-rename di atas current (rename(2) atomik).
        $this->assertContains("ln -sfn -- releases/20261202090000-bbbbbbbbbbbb {$deploy}/current.next", $log);
        $this->assertContains("mv -Tf -- {$deploy}/current.next {$deploy}/current", $log);
        $this->assertLessThan(
            array_search("mv -Tf -- {$deploy}/current.next {$deploy}/current", $log, true),
            array_search("ln -sfn -- releases/20261202090000-bbbbbbbbbbbb {$deploy}/current.next", $log, true),
        );

        // `current` tidak pernah dihapus: tidak ada rm/unlink yang menyentuhnya.
        foreach ($log as $line) {
            if (str_starts_with($line, 'rm ')) {
                $this->assertStringNotContainsString('current', $line);
            }
        }

        $this->assertFalse($this->sandbox->exists('current.next'));
    }

    public function test_s6b_current_exists_at_every_moment_while_activate_runs(): void
    {
        $this->serverWithActiveRelease('20261201090000-aaaaaaaaaaaa');
        $this->sandbox->makeRelease('20261202090000-bbbbbbbbbbbb');

        $poller = new Process([(string) DeploySandbox::bashBinary(), '-c', 'while [ ! -e "$ROOT/stop" ]; do [ -L "$DEPLOY/current" ] || echo hilang >> "$ROOT/hilang.txt"; done', '_'], $this->sandbox->root, [
            'ROOT' => $this->sandbox->posixPath(),
            'DEPLOY' => $this->sandbox->deployPath(),
            'MSYS' => 'winsymlinks:nativestrict',
        ]);
        $poller->start();
        usleep(300_000);

        try {
            $this->assertSame(0, $this->sandbox->remote('activate', '20261202090000-bbbbbbbbbbbb')['exit']);
            usleep(200_000);
        } finally {
            file_put_contents($this->sandbox->native('stop'), '1');
            $poller->wait();
        }

        $this->assertFileDoesNotExist($this->sandbox->native('hilang.txt'), 'current sempat hilang saat activate berjalan');
        $this->assertSame('20261202090000-bbbbbbbbbbbb', $this->sandbox->currentId());
    }

    public function test_s6c_the_first_activation_has_no_previous_release_and_reactivating_the_same_id_keeps_the_marker(): void
    {
        $this->sandbox->makeRelease('20261201090000-aaaaaaaaaaaa');
        $this->sandbox->linkDocroot();

        $this->assertSame(0, $this->sandbox->remote('activate', '20261201090000-aaaaaaaaaaaa')['exit']);
        $this->assertSame('20261201090000-aaaaaaaaaaaa', $this->sandbox->currentId());
        $this->assertNull($this->sandbox->previousId());

        $this->sandbox->makeRelease('20261202090000-bbbbbbbbbbbb');
        $this->assertSame(0, $this->sandbox->remote('activate', '20261202090000-bbbbbbbbbbbb')['exit']);
        $this->assertSame(0, $this->sandbox->remote('activate', '20261202090000-bbbbbbbbbbbb')['exit']);

        $this->assertSame('20261201090000-aaaaaaaaaaaa', $this->sandbox->previousId());
    }

    public function test_s6d_activate_refuses_a_release_that_was_never_prepared_and_a_current_that_is_a_real_folder(): void
    {
        $this->sandbox->linkDocroot();

        $missing = $this->sandbox->remote('activate', '20261202090000-bbbbbbbbbbbb');
        $this->assertNotSame(0, $missing['exit']);
        $this->assertStringContainsString('belum disiapkan', $missing['output']);

        $this->sandbox->makeRelease('20261202090000-bbbbbbbbbbbb');
        $this->sandbox->shOut('mkdir -p "$DEPLOY/current"');

        $folder = $this->sandbox->remote('activate', '20261202090000-bbbbbbbbbbbb');
        $this->assertNotSame(0, $folder['exit']);
        $this->assertStringContainsString('current bukan tautan', $folder['output']);
        $this->assertFalse($this->sandbox->sh('[ -L "$DEPLOY/current" ]')['exit'] === 0);
    }

    public function test_s13_a_plain_folder_as_docroot_fails_before_current_is_changed(): void
    {
        $this->sandbox->makeRelease('20261201090000-aaaaaaaaaaaa');
        $this->sandbox->setCurrent('20261201090000-aaaaaaaaaaaa');
        $this->sandbox->makeRelease('20261202090000-bbbbbbbbbbbb');
        $this->sandbox->makeDocrootFolder();

        $result = $this->sandbox->remote('activate', '20261202090000-bbbbbbbbbbbb');

        $this->assertNotSame(0, $result['exit']);
        $this->assertStringContainsString('docroot', $result['output']);
        $this->assertStringContainsString('folder biasa', $result['output']);
        $this->assertSame('20261201090000-aaaaaaaaaaaa', $this->sandbox->currentId());
        $this->assertNull($this->sandbox->previousId());
        $this->assertFalse($this->sandbox->exists('current.next'));
    }

    public function test_s14_a_docroot_link_to_another_place_fails_before_current_is_changed(): void
    {
        $this->sandbox->makeRelease('20261201090000-aaaaaaaaaaaa');
        $this->sandbox->setCurrent('20261201090000-aaaaaaaaaaaa');
        $this->sandbox->makeRelease('20261202090000-bbbbbbbbbbbb');

        $targets = [
            $this->sandbox->posixPath('home/apps/lain/current/public'),
            $this->sandbox->deployPath().'/current',
            $this->sandbox->deployPath().'/releases/20261201090000-aaaaaaaaaaaa/public',
        ];

        // Akhiran garis miring dipertahankan tautan Linux (ditolak, harus persis); tautan asli Windows membuangnya.
        if (PHP_OS_FAMILY !== 'Windows') {
            $targets[] = $this->sandbox->deployPath().'/current/public/';
        }

        foreach ($targets as $target) {
            $this->sandbox->shOut('rm -rf "'.$this->sandbox->docrootPath().'"');
            $this->sandbox->linkDocroot($target);

            $result = $this->sandbox->remote('activate', '20261202090000-bbbbbbbbbbbb');

            $this->assertNotSame(0, $result['exit'], $target);
            $this->assertStringContainsString('tautan ke tempat lain', $result['output'], $target);
            $this->assertSame('20261201090000-aaaaaaaaaaaa', $this->sandbox->currentId(), $target);
            $this->assertNull($this->sandbox->previousId(), $target);
        }
    }

    public function test_s15_a_correct_docroot_link_passes_even_while_it_is_dangling(): void
    {
        // Tautan boleh menggantung sampai deploy pertama (runbook): current/public belum ada.
        $this->sandbox->makeRelease('20261202090000-bbbbbbbbbbbb');
        $this->sandbox->linkDocroot();

        $result = $this->sandbox->remote('activate', '20261202090000-bbbbbbbbbbbb');

        $this->assertSame(0, $result['exit'], $result['output']);
        $this->assertSame('20261202090000-bbbbbbbbbbbb', $this->sandbox->currentId());
    }

    public function test_s13b_a_missing_docroot_fails_with_a_clear_message(): void
    {
        $this->sandbox->makeRelease('20261202090000-bbbbbbbbbbbb');
        $this->sandbox->removeDocroot();

        $result = $this->sandbox->remote('activate', '20261202090000-bbbbbbbbbbbb');

        $this->assertNotSame(0, $result['exit']);
        $this->assertStringContainsString('docroot tidak ada', $result['output']);
        $this->assertNull($this->sandbox->currentId());
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function badDocroots(): array
    {
        return [
            'folder biasa' => ['folder', 'folder biasa'],
            'tautan ke tempat lain' => ['elsewhere', 'tautan ke tempat lain'],
            'tidak ada' => ['missing', 'docroot tidak ada'],
        ];
    }

    private function breakDocroot(string $kind): void
    {
        match ($kind) {
            'folder' => $this->sandbox->makeDocrootFolder(),
            'elsewhere' => (function (): void {
                $this->sandbox->removeDocroot();
                $this->sandbox->linkDocroot($this->sandbox->deployPath().'/releases/20261201090000-aaaaaaaaaaaa/public');
            })(),
            'missing' => $this->sandbox->removeDocroot(),
        };
    }

    #[DataProvider('badDocroots')]
    public function test_s16_prepare_checks_the_docroot_first_before_it_reads_the_env_or_touches_anything(string $kind, string $message): void
    {
        // Tanpa shared/.env: bila pemeriksaan docroot tidak lebih dulu dari pemeriksaan .env, pesannya berbeda.
        $this->sandbox->stageRelease();
        $this->breakDocroot($kind);

        $result = $this->sandbox->remote('prepare', DeploySandbox::RELEASE_ID);

        $this->assertNotSame(0, $result['exit']);
        $this->assertStringContainsString($message, $result['output']);
        $this->assertStringNotContainsString('shared/.env', $result['output']);
        $this->assertSame([], $this->sandbox->artisanCalls());
        $this->assertSame([], $this->sandbox->releaseIds());
        // Belum ada yang dibuat di shared/ dan paket di incoming/ tidak disentuh.
        $this->assertFalse($this->sandbox->exists('shared/storage'));
        $this->assertTrue($this->sandbox->exists('incoming/release-'.DeploySandbox::RELEASE_ID.'.tar.gz'));
    }

    #[DataProvider('badDocroots')]
    public function test_s16b_a_bad_docroot_stops_prepare_before_preflight_and_migrate_even_when_everything_else_is_fine(string $kind, string $message): void
    {
        $this->requireModes();
        $this->sandbox->writeEnvFile(600);
        $this->sandbox->writeMyCnf(600);
        $this->sandbox->installDumper();
        $this->sandbox->stageRelease();
        $this->breakDocroot($kind);

        $result = $this->sandbox->remote('prepare', DeploySandbox::RELEASE_ID);

        $this->assertNotSame(0, $result['exit']);
        $this->assertStringContainsString($message, $result['output']);
        $this->assertSame([], $this->sandbox->artisanCalls());
        $this->assertSame([], array_filter($this->sandbox->logLines(), fn (string $line): bool => str_starts_with($line, 'mariadb-dump')));
        $this->assertSame([], $this->sandbox->releaseIds());
        $this->assertFalse($this->sandbox->exists('backups/'.DeploySandbox::RELEASE_ID.'.sql.gz'));
    }

    public function test_s16c_prepare_without_a_docroot_path_or_with_an_unsafe_one_is_refused(): void
    {
        $this->sandbox->stageRelease();

        foreach ([false, '', 'relatif/public_html', '/tmp/x;touch y', '/tmp/../etc'] as $value) {
            $result = $this->sandbox->remote('prepare', DeploySandbox::RELEASE_ID, ['DOCROOT_PATH' => $value]);

            $this->assertNotSame(0, $result['exit'], var_export($value, true));
            $this->assertStringContainsString('DOCROOT_PATH', $result['output'], var_export($value, true));
            $this->assertSame([], $this->sandbox->artisanCalls());
        }
    }

    // ------------------------------------------------------------------ rollback

    public function test_s7_rollback_returns_to_the_previous_release_atomically_and_only_once(): void
    {
        $this->serverWithActiveRelease('20261202090000-bbbbbbbbbbbb');
        $this->sandbox->makeRelease('20261201090000-aaaaaaaaaaaa');
        $this->sandbox->setPrevious('20261201090000-aaaaaaaaaaaa');

        $result = $this->sandbox->remote('rollback', recorders: true);

        $this->assertSame(0, $result['exit'], $result['output']);
        $this->assertSame('20261201090000-aaaaaaaaaaaa', $this->sandbox->currentId());
        $this->assertNull($this->sandbox->previousId());

        $deploy = $this->sandbox->deployPath();
        $this->assertContains("mv -Tf -- {$deploy}/current.next {$deploy}/current", $this->sandbox->logLines());

        // Tidak ada tujuan lagi: rollback kedua gagal dan current tidak berubah.
        $again = $this->sandbox->remote('rollback');
        $this->assertNotSame(0, $again['exit']);
        $this->assertSame('20261201090000-aaaaaaaaaaaa', $this->sandbox->currentId());
    }

    public function test_s7b_rollback_without_a_previous_release_fails_and_leaves_current_alone(): void
    {
        $this->serverWithActiveRelease('20261202090000-bbbbbbbbbbbb');

        $result = $this->sandbox->remote('rollback');

        $this->assertNotSame(0, $result['exit']);
        $this->assertStringContainsString('tidak ada rilis sebelumnya', $result['output']);
        $this->assertSame('20261202090000-bbbbbbbbbbbb', $this->sandbox->currentId());
    }

    public function test_s7c_rollback_refuses_a_missing_target_a_bad_marker_and_a_target_equal_to_current(): void
    {
        $this->serverWithActiveRelease('20261202090000-bbbbbbbbbbbb');

        $this->sandbox->setPrevious('20261201090000-aaaaaaaaaaaa');
        $missing = $this->sandbox->remote('rollback');
        $this->assertNotSame(0, $missing['exit']);
        $this->assertStringContainsString('sudah tidak ada', $missing['output']);

        $this->sandbox->setPrevious('../../etc');
        $bad = $this->sandbox->remote('rollback');
        $this->assertNotSame(0, $bad['exit']);
        $this->assertStringContainsString('id rilis tidak sah', $bad['output']);

        $this->sandbox->setPrevious('20261202090000-bbbbbbbbbbbb');
        $same = $this->sandbox->remote('rollback');
        $this->assertNotSame(0, $same['exit']);
        $this->assertStringContainsString('sama dengan yang aktif', $same['output']);

        $this->assertSame('20261202090000-bbbbbbbbbbbb', $this->sandbox->currentId());
    }

    // ------------------------------------------------------------------ cleanup

    public function test_s8_cleanup_keeps_the_five_newest_releases_and_always_keeps_current_and_previous(): void
    {
        foreach (range(1, 7) as $n) {
            $this->sandbox->makeRelease($this->id($n));
        }
        $this->sandbox->setCurrent($this->id(7));
        $this->sandbox->setPrevious($this->id(6));
        // Folder buatan tangan di releases/ bukan rilis (bukan id): tidak dihitung dan tidak disentuh.
        $this->sandbox->shOut('mkdir -p "$DEPLOY/releases/dibuat-manual"');

        $result = $this->sandbox->remote('cleanup');

        $this->assertSame(0, $result['exit'], $result['output']);
        $this->assertSame([$this->id(3), $this->id(4), $this->id(5), $this->id(6), $this->id(7), 'dibuat-manual'], $this->sandbox->releaseIds());
        $this->assertSame($this->id(7), $this->sandbox->currentId());
        $this->assertTrue($this->sandbox->exists('releases/'.$this->id(6).'/marker.txt'));
    }

    public function test_s8b_an_old_current_and_previous_survive_in_addition_to_the_five_newest(): void
    {
        foreach (range(1, 7) as $n) {
            $this->sandbox->makeRelease($this->id($n));
        }
        $this->sandbox->setCurrent($this->id(1));
        $this->sandbox->setPrevious($this->id(2));

        $this->assertSame(0, $this->sandbox->remote('cleanup')['exit']);

        $this->assertSame(array_map(fn (int $n): string => $this->id($n), range(1, 7)), $this->sandbox->releaseIds());
        $this->assertSame($this->id(1), $this->sandbox->currentId());
        $this->assertTrue($this->sandbox->exists('releases/'.$this->id(1).'/marker.txt'));
    }

    public function test_s8c_cleanup_removes_packages_and_temporary_folders_but_keeps_the_script_and_foreign_folders(): void
    {
        $this->sandbox->makeRelease($this->id(1));
        $this->sandbox->setCurrent($this->id(1));
        $this->sandbox->shOut('mkdir -p "$DEPLOY/releases/20261202093000-abcdef123456.tmp" "$DEPLOY/releases/dibuat-manual" && : > "$DEPLOY/incoming/release-20261202093000-abcdef123456.tar.gz" && : > "$DEPLOY/incoming/release-20261202093000-abcdef123456.tar.gz.sha256" && : > "$DEPLOY/incoming/remote.sh"');

        $this->assertSame(0, $this->sandbox->remote('cleanup')['exit']);

        $this->assertFalse($this->sandbox->exists('releases/20261202093000-abcdef123456.tmp'));
        $this->assertFalse($this->sandbox->exists('incoming/release-20261202093000-abcdef123456.tar.gz'));
        $this->assertFalse($this->sandbox->exists('incoming/release-20261202093000-abcdef123456.tar.gz.sha256'));
        $this->assertTrue($this->sandbox->exists('incoming/remote.sh'));
        $this->assertTrue($this->sandbox->exists('releases/dibuat-manual'));
        $this->assertTrue($this->sandbox->exists('releases/'.$this->id(1)));
    }

    public function test_s8d_cleanup_on_a_fresh_deploy_path_succeeds_and_creates_nothing(): void
    {
        $result = $this->sandbox->remote('cleanup');

        $this->assertSame(0, $result['exit'], $result['output']);
        $this->assertFalse($this->sandbox->exists('releases'));
    }

    // ------------------------------------------------------------------ privasi log

    public function test_e8_script_messages_never_print_absolute_paths(): void
    {
        $this->serverWithActiveRelease();
        $this->sandbox->shOut('rm -rf "'.$this->sandbox->docrootPath().'"');
        $this->sandbox->makeDocrootFolder();
        $this->sandbox->makeRelease('20261202090000-bbbbbbbbbbbb');

        $results = [
            $this->sandbox->remote('activate', '20261202090000-bbbbbbbbbbbb'),
            $this->sandbox->remote('prepare', DeploySandbox::RELEASE_ID),
            $this->sandbox->remote('rollback'),
            $this->sandbox->remote('prepare', '../x'),
            $this->sandbox->remote('cleanup', null, ['DEPLOY_PATH' => '/tidak/sah']),
        ];

        foreach ($results as $result) {
            $this->assertNotSame('', $result['output']);
            $this->assertStringNotContainsString($this->sandbox->posixPath(), $result['output']);
            $this->assertStringNotContainsString('/home/', $result['output']);
        }
    }
}
