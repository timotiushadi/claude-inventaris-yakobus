<?php

namespace Tests\Feature\Deploy;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\DeploySandbox;
use Tests\TestCase;

/**
 * Jalur D, perbaikan izin rilis (issue #331, ROADMAP G-359; kasus M1-M10b, termasuk M8b, M8c, M9a): web server hosting berjalan di grup
 * `apache`, bukan grup berkas pemilik, jadi dengan `umask 027` rilis lahir 750/640 dan web server menjawab 404 statis
 * bawaan hosting untuk SEMUA jalur. `scripts/deploy/remote.sh` kini memasang izin rantai dan `public/` secara
 * eksplisit (711 rantai, 755/644 `public/`, 755 `shared/storage/app/public`) dan membiarkan sisanya tertutup.
 *
 * Yang dibuktikan di sini: mode PERSIS tiap bagian rantai dan pohon `public/`; bagian tertutup (`app/`, `config/`,
 * `vendor/`, `bootstrap/cache` yang memuat konfigurasi ter-cache, `shared/.env`, `shared/.my.cnf`, `backups/`) tetap
 * tidak dapat disentuh "other"; tautan simbolik tidak pernah diikuti; rilis lain tidak disentuh; `activate` dan
 * `rollback` memasang izin yang sama; chmod yang gagal menghentikan skrip. Test yang menjalankan skrip butuh izin
 * POSIX (dilewati di Windows, dijalankan di Linux: CI dan kontainer); M10 dan M10b adalah penjaga statis dan jalan di
 * mana saja (M9a menjalankan skrip dan butuh POSIX).
 */
class ReleaseModesScriptTest extends TestCase
{
    private const OLD_ACTIVE = '20261201090000-aaaaaaaaaaaa';

    private const NEW_RELEASE = '20261202090000-bbbbbbbbbbbb';

    private ?DeploySandbox $sandbox = null;

    protected function tearDown(): void
    {
        $this->sandbox?->destroy();

        parent::tearDown();
    }

    /** Kotak pasir dengan docroot benar; dilewati bila izin POSIX tidak ada (Windows). */
    private function boot(): DeploySandbox
    {
        if (! DeploySandbox::posixModesSupported()) {
            $this->markTestSkipped('Butuh izin berkas POSIX (chmod/stat); dijalankan di Linux (CI dan kontainer).');
        }

        $this->sandbox = DeploySandbox::make();
        $this->sandbox->linkDocroot();

        return $this->sandbox;
    }

    /** Paket kecil berisi bagian yang terlihat web server (public/) dan bagian yang HARUS tertutup. */
    private function stageWebRelease(DeploySandbox $sandbox, string $id = DeploySandbox::RELEASE_ID): void
    {
        $sandbox->stageRelease($id, [
            'public/build/manifest.json' => '{}',
            'public/build/assets/app-abc.js' => 'console.log(1)',
            'public/robots.txt' => "User-agent: *\n",
            'public/hook.sh' => "#!/bin/sh\n",
            'app/Models/User.php' => "<?php\n",
            'config/app.php' => "<?php\n",
            'vendor/autoload.php' => "<?php\n",
        ], ['public/hook.sh' => '750']);
    }

    /** Server yang siap menerima `prepare` dengan semua rahasia: .env (memuat RAHASIA), .my.cnf, dan pencadangan. */
    private function prepareReadyServer(DeploySandbox $sandbox): void
    {
        $sandbox->writeEnvFile(600, "APP_NAME=Uji\nAPP_KEY=base64:RAHASIA\nDB_DATABASE=inventory_stg\n");
        $sandbox->writeMyCnf(600);
        $sandbox->installDumper();
    }

    /** @return array<string, string|false> */
    private function laravelFiles(): array
    {
        return ['FAKE_LARAVEL_FILES' => '1'];
    }

    /**
     * Mode yang diharapkan setelah `prepare` (atau `activate`/`rollback`) untuk rilis `$id`: rantai telusur, pohon
     * public/ yang terbuka, dan bagian yang tetap tertutup.
     *
     * @return array<string, string>
     */
    private function expectedModes(string $id): array
    {
        $release = "releases/{$id}";

        return [
            // Rantai telusur: hanya dilalui, tanpa daftar isi bagi "other".
            'releases' => '711',
            $release => '711',
            'shared' => '711',
            'shared/storage' => '711',
            'shared/storage/app' => '711',
            'shared/storage/app/public' => '755',
            // Pohon public/: folder 755, berkas 644 (termasuk berkas berizin eksekusi di paket dan berkas buatan artisan).
            "{$release}/public" => '755',
            "{$release}/public/build" => '755',
            "{$release}/public/build/assets" => '755',
            "{$release}/public/index.php" => '644',
            "{$release}/public/build/manifest.json" => '644',
            "{$release}/public/build/assets/app-abc.js" => '644',
            "{$release}/public/robots.txt" => '644',
            "{$release}/public/hook.sh" => '644',
            "{$release}/public/dibuat-artisan.txt" => '644',
            // Tetap tertutup bagi "other" (umask 027): kode, konfigurasi, dependensi, cache konfigurasi.
            "{$release}/app" => '750',
            "{$release}/app/Models" => '750',
            "{$release}/app/Models/User.php" => '640',
            "{$release}/config" => '750',
            "{$release}/config/app.php" => '640',
            "{$release}/vendor" => '750',
            "{$release}/vendor/autoload.php" => '640',
            "{$release}/artisan" => '640',
            "{$release}/bootstrap" => '750',
            "{$release}/bootstrap/app.php" => '640',
            "{$release}/bootstrap/cache" => '750',
            "{$release}/bootstrap/cache/config.php" => '640',
            // Rahasia dan data pribadi di shared/ dan backups/.
            'shared/.env' => '600',
            'shared/.my.cnf' => '600',
            'shared/storage/framework' => '750',
            'shared/storage/logs' => '750',
            'shared/storage/app/private' => '750',
            'backups' => '750',
            "backups/{$id}.sql.gz" => '600',
        ];
    }

    // ------------------------------------------------------------------ prepare

    public function test_m1_prepare_sets_the_exact_modes_of_the_chain_the_public_tree_and_keeps_the_rest_closed(): void
    {
        $sandbox = $this->boot();
        $this->prepareReadyServer($sandbox);
        $this->stageWebRelease($sandbox);
        // Keadaan lama server: rantai tertutup (700) sebelum deploy; skrip harus MELONGGARKANNYA sampai persis 711/755.
        $sandbox->shOut('mkdir -p "$DEPLOY/releases" "$DEPLOY/shared/storage/app/public" && chmod 700 "$DEPLOY/releases" "$DEPLOY/shared" "$DEPLOY/shared/storage" "$DEPLOY/shared/storage/app" "$DEPLOY/shared/storage/app/public"');

        $result = $sandbox->remote('prepare', DeploySandbox::RELEASE_ID, $this->laravelFiles());

        $this->assertSame(0, $result['exit'], $result['output']);

        $expected = $this->expectedModes(DeploySandbox::RELEASE_ID);
        $this->assertSame($expected, $sandbox->modes(array_keys($expected)));
    }

    public function test_m2_nothing_that_holds_a_secret_is_reachable_by_other_users_after_prepare(): void
    {
        $sandbox = $this->boot();
        $this->prepareReadyServer($sandbox);
        $this->stageWebRelease($sandbox);
        $id = DeploySandbox::RELEASE_ID;

        $this->assertSame(0, $sandbox->remote('prepare', $id, $this->laravelFiles())['exit']);

        // Di luar public/, satu-satunya yang boleh disentuh "other" adalah folder rantai berizin 711 (tanpa baca):
        // tidak ada berkas, dan tidak ada folder anak.
        $this->assertSame(['releases', "releases/{$id}"], $sandbox->otherAccessible('releases', ["releases/{$id}/public"]));
        $this->assertSame(['shared', 'shared/storage', 'shared/storage/app'], $sandbox->otherAccessible('shared', ['shared/storage/app/public']));
        $this->assertSame([], $sandbox->otherAccessible('backups'));

        // Tidak ada berkas yang dapat dibaca "other" yang memuat nilai rahasia (APP_KEY di .env, cache konfigurasi).
        $leak = $sandbox->sh('find "$DEPLOY" ! -type l -type f -perm -004 -exec grep -l RAHASIA {} +');
        $this->assertSame('', trim($leak['out']), 'berkas rahasia terbaca "other": '.$leak['out']);
    }

    public function test_m3_symlinks_are_never_followed_so_the_storage_target_and_the_env_stay_untouched(): void
    {
        $sandbox = $this->boot();
        $this->prepareReadyServer($sandbox);
        $id = DeploySandbox::RELEASE_ID;
        $this->stageWebRelease($sandbox, $id);
        // Paket membawa tautan dari public/ ke .env rilis (yang menunjuk ke shared/.env): tidak boleh ikut di-chmod 644.
        $sandbox->shOut(sprintf('ln -s ../.env "$ROOT/stage/%1$s/public/leak" && tar -czf "$DEPLOY/incoming/release-%1$s.tar.gz" -C "$ROOT/stage/%1$s" .', $id));
        // Isi yang sudah ada di tujuan public/storage (unggahan Laravel memakai izinnya sendiri): tidak boleh disentuh.
        $sandbox->shOut('mkdir -p "$DEPLOY/shared/storage/app/public/album" && : > "$DEPLOY/shared/storage/app/public/foto.jpg" && : > "$DEPLOY/shared/storage/app/public/album/x.jpg" && chmod 640 "$DEPLOY/shared/storage/app/public/foto.jpg" "$DEPLOY/shared/storage/app/public/album/x.jpg" && chmod 750 "$DEPLOY/shared/storage/app/public/album"');

        $result = $sandbox->remote('prepare', $id, $this->laravelFiles());

        $this->assertSame(0, $result['exit'], $result['output']);
        // Kedua tautan ada dan tetap tautan.
        $this->assertSame($sandbox->deployPath()."/releases/{$id}/storage/app/public", $sandbox->shOut("readlink \"\$DEPLOY/releases/{$id}/public/storage\""));
        $this->assertSame('../.env', $sandbox->shOut("readlink \"\$DEPLOY/releases/{$id}/public/leak\""));
        $this->assertSame([
            'shared/.env' => '600',
            'shared/storage/app/public' => '755',
            'shared/storage/app/public/album' => '750',
            'shared/storage/app/public/album/x.jpg' => '640',
            'shared/storage/app/public/foto.jpg' => '640',
        ], $sandbox->modes([
            'shared/.env',
            'shared/storage/app/public',
            'shared/storage/app/public/album',
            'shared/storage/app/public/album/x.jpg',
            'shared/storage/app/public/foto.jpg',
        ]));
    }

    public function test_m4_prepare_does_not_touch_other_releases(): void
    {
        $sandbox = $this->boot();
        $this->prepareReadyServer($sandbox);
        $sandbox->makeLegacyRelease(self::OLD_ACTIVE);
        $sandbox->setCurrent(self::OLD_ACTIVE);
        $this->stageWebRelease($sandbox, self::NEW_RELEASE);

        $result = $sandbox->remote('prepare', self::NEW_RELEASE, $this->laravelFiles());

        $this->assertSame(0, $result['exit'], $result['output']);
        $old = 'releases/'.self::OLD_ACTIVE;
        // Rilis lama tidak disentuh (hanya `releases` yang dibagi bersama, dan itu memang harus 711).
        $this->assertSame([
            $old => '750',
            "{$old}/public" => '750',
            "{$old}/public/index.php" => '640',
            "{$old}/public/build/manifest.json" => '640',
        ], $sandbox->modes([$old, "{$old}/public", "{$old}/public/index.php", "{$old}/public/build/manifest.json"]));
        $this->assertSame('644', $sandbox->modes(['releases/'.self::NEW_RELEASE.'/public/index.php'])['releases/'.self::NEW_RELEASE.'/public/index.php']);
    }

    public function test_m5_the_modes_are_set_after_the_artisan_commands_so_files_they_write_into_public_are_covered(): void
    {
        $sandbox = $this->boot();
        $this->prepareReadyServer($sandbox);
        $this->stageWebRelease($sandbox);
        $id = DeploySandbox::RELEASE_ID;

        $this->assertSame(0, $sandbox->remote('prepare', $id, $this->laravelFiles())['exit']);

        // `storage:link` (palsu, meniru artisan) menulis berkas di public/ DENGAN umask 027 (640): harus berakhir 644.
        $this->assertSame(['releases/'.$id.'/public/dibuat-artisan.txt' => '644'], $sandbox->modes(['releases/'.$id.'/public/dibuat-artisan.txt']));
        // Dan cache konfigurasi yang ditulis `optimize` tidak ikut terbuka.
        $this->assertSame(['releases/'.$id.'/bootstrap/cache/config.php' => '640'], $sandbox->modes(['releases/'.$id.'/bootstrap/cache/config.php']));
    }

    // ------------------------------------------------------------------ activate dan rollback

    public function test_m6_activate_reapplies_the_modes_idempotently_before_it_swaps_current(): void
    {
        $sandbox = $this->boot();
        $this->prepareReadyServer($sandbox);
        $id = DeploySandbox::RELEASE_ID;
        $this->stageWebRelease($sandbox, $id);
        $this->assertSame(0, $sandbox->remote('prepare', $id, $this->laravelFiles())['exit']);
        $expected = $this->expectedModes($id);

        // Rilis "siap" yang izinnya rusak (mis. dibuat skrip lama): activate memperbaikinya, dua kali sama saja.
        $sandbox->shOut(sprintf('find "$DEPLOY/releases/%1$s/public" -type d -exec chmod 750 {} + && find "$DEPLOY/releases/%1$s/public" -type f -exec chmod 640 {} + && chmod 750 "$DEPLOY/releases" "$DEPLOY/shared" "$DEPLOY/shared/storage" "$DEPLOY/shared/storage/app" "$DEPLOY/shared/storage/app/public" "$DEPLOY/releases/%1$s"', $id));

        foreach ([1, 2] as $round) {
            $result = $sandbox->remote('activate', $id);

            $this->assertSame(0, $result['exit'], "putaran {$round}: ".$result['output']);
            $this->assertSame($expected, $sandbox->modes(array_keys($expected)), "putaran {$round}");
            $this->assertSame($id, $sandbox->currentId());
        }
    }

    public function test_m7_rollback_to_a_release_made_before_the_fix_applies_the_modes_and_leaves_the_other_release_alone(): void
    {
        $sandbox = $this->boot();
        $sandbox->makeLegacyRelease(self::OLD_ACTIVE);
        $sandbox->makeLegacyRelease(self::NEW_RELEASE);
        $sandbox->setCurrent(self::NEW_RELEASE);
        $sandbox->setPrevious(self::OLD_ACTIVE);
        $old = 'releases/'.self::OLD_ACTIVE;
        $new = 'releases/'.self::NEW_RELEASE;

        // Keadaan awal = persis yang dilihat di server staging: tertutup bagi "other" (web server menjawab 404).
        $this->assertSame('750', $sandbox->modes(["{$old}/public"])["{$old}/public"]);
        $this->assertSame('750', $sandbox->modes(['releases'])['releases']);

        $result = $sandbox->remote('rollback');

        $this->assertSame(0, $result['exit'], $result['output']);
        $this->assertSame(self::OLD_ACTIVE, $sandbox->currentId());
        $this->assertSame([
            'releases' => '711',
            $old => '711',
            "{$old}/public" => '755',
            "{$old}/public/build" => '755',
            "{$old}/public/index.php" => '644',
            "{$old}/public/build/manifest.json" => '644',
            'shared' => '711',
            'shared/storage' => '711',
            'shared/storage/app' => '711',
            'shared/storage/app/public' => '755',
            // Rilis yang ditinggalkan tidak disentuh.
            $new => '750',
            "{$new}/public" => '750',
            "{$new}/public/index.php" => '640',
        ], $sandbox->modes([
            'releases', $old, "{$old}/public", "{$old}/public/build", "{$old}/public/index.php", "{$old}/public/build/manifest.json",
            'shared', 'shared/storage', 'shared/storage/app', 'shared/storage/app/public',
            $new, "{$new}/public", "{$new}/public/index.php",
        ]));
    }

    // ------------------------------------------------------------------ chmod gagal = skrip berhenti

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function failingChmods(): array
    {
        return [
            'rantai: releases' => ['releases', 'chmod 711 pada releases gagal'],
            'rantai: shared/storage/app/public' => ['storage/app/public', 'chmod 755 pada shared/storage/app/public gagal'],
            'folder di public/' => ['build/assets', 'chmod 755 pada folder di releases/'.DeploySandbox::RELEASE_ID.'/public gagal'],
            'berkas di public/' => ['hook.sh', 'chmod 644 pada berkas di releases/'.DeploySandbox::RELEASE_ID.'/public gagal'],
        ];
    }

    #[DataProvider('failingChmods')]
    public function test_m8_a_failing_chmod_stops_prepare_discards_the_release_and_leaves_current_alone(string $failOn, string $message): void
    {
        $sandbox = $this->boot();
        $this->prepareReadyServer($sandbox);
        $sandbox->makeRelease(self::OLD_ACTIVE);
        $sandbox->setCurrent(self::OLD_ACTIVE);
        $this->stageWebRelease($sandbox);
        $sandbox->installChmodGuard();

        $result = $sandbox->remote('prepare', DeploySandbox::RELEASE_ID, $this->laravelFiles() + ['FAKE_CHMOD_FAIL' => $failOn]);

        $this->assertNotSame(0, $result['exit'], $result['output']);
        $this->assertStringContainsString("GAGAL: {$message}", $result['output']);
        $this->assertStringNotContainsString($sandbox->posixPath(), $result['output']);
        $this->assertFalse($sandbox->exists('releases/'.DeploySandbox::RELEASE_ID), 'rilis yang gagal harus dibuang');
        $this->assertSame(self::OLD_ACTIVE, $sandbox->currentId());
    }

    public function test_m8b_a_failing_chmod_stops_activate_before_current_is_swapped_and_before_the_marker_is_written(): void
    {
        $sandbox = $this->boot();
        $sandbox->makeRelease(self::OLD_ACTIVE);
        $sandbox->setCurrent(self::OLD_ACTIVE);
        $sandbox->makeRelease(self::NEW_RELEASE);
        $sandbox->installChmodGuard();

        $result = $sandbox->remote('activate', self::NEW_RELEASE, ['FAKE_CHMOD_FAIL' => 'releases']);

        $this->assertNotSame(0, $result['exit'], $result['output']);
        $this->assertStringContainsString('GAGAL: chmod 711 pada releases gagal', $result['output']);
        $this->assertSame(self::OLD_ACTIVE, $sandbox->currentId());
        $this->assertNull($sandbox->previousId());
        $this->assertFalse($sandbox->exists('current.next'));
    }

    public function test_m8c_a_failing_chmod_stops_rollback_before_current_is_swapped_and_keeps_the_marker(): void
    {
        $sandbox = $this->boot();
        $sandbox->makeLegacyRelease(self::OLD_ACTIVE);
        $sandbox->makeLegacyRelease(self::NEW_RELEASE);
        $sandbox->setCurrent(self::NEW_RELEASE);
        $sandbox->setPrevious(self::OLD_ACTIVE);
        $sandbox->installChmodGuard();

        $result = $sandbox->remote('rollback', null, ['FAKE_CHMOD_FAIL' => 'releases']);

        $this->assertNotSame(0, $result['exit'], $result['output']);
        $this->assertStringContainsString('GAGAL: chmod 711 pada releases gagal', $result['output']);
        $this->assertSame(self::NEW_RELEASE, $sandbox->currentId());
        $this->assertSame(self::OLD_ACTIVE, $sandbox->previousId());
    }

    // ------------------------------------------------------------------ tautan simbolik pada rantai

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function symlinkedChainParts(): array
    {
        return [
            'public rilis' => ['public', 'releases/'.self::NEW_RELEASE.'/public bukan folder biasa'],
            'shared/storage' => ['storage', 'shared/storage bukan folder biasa'],
        ];
    }

    #[DataProvider('symlinkedChainParts')]
    public function test_m9a_a_chain_part_that_is_a_symlink_is_refused_and_the_symlink_target_is_not_chmodded(string $part, string $message): void
    {
        $sandbox = $this->boot();
        $sandbox->makeRelease(self::OLD_ACTIVE);
        $sandbox->setCurrent(self::OLD_ACTIVE);
        $sandbox->makeRelease(self::NEW_RELEASE);
        // Tujuan tautan di luar rilis, berizin 700 beserta isinya: chmod yang mengikuti tautan akan mengubahnya.
        $sandbox->shOut('mkdir -p "$ROOT/luar/app/public" && chmod -R 700 "$ROOT/luar"');

        if ($part === 'public') {
            $sandbox->shOut(sprintf('rm -rf "$DEPLOY/releases/%s/public" && ln -s "$ROOT/luar" "$DEPLOY/releases/%s/public"', self::NEW_RELEASE, self::NEW_RELEASE));
        } else {
            $sandbox->shOut('rm -rf "$DEPLOY/shared/storage" && ln -s "$ROOT/luar" "$DEPLOY/shared/storage"');
        }

        $result = $sandbox->remote('activate', self::NEW_RELEASE);

        $this->assertNotSame(0, $result['exit'], $result['output']);
        $this->assertStringContainsString("GAGAL: {$message}", $result['output']);
        $this->assertSame(self::OLD_ACTIVE, $sandbox->currentId());
        $this->assertSame('700', $sandbox->shOut('stat -c %a "$ROOT/luar"'));
        $this->assertSame('700', $sandbox->shOut('stat -c %a "$ROOT/luar/app"'));
        $this->assertSame('700', $sandbox->shOut('stat -c %a "$ROOT/luar/app/public"'));
    }

    // ------------------------------------------------------------------ penjaga statis

    /**
     * Perintah yang membuka rahasia atau mengikuti tautan; hanya baris kode (komentar dibuang, baris sambung `\`
     * digabung supaya opsi di baris berikutnya tetap terbaca).
     *
     * - chmod rekursif ditolak (daftar larangan: bentuknya terbatas).
     * - `find`: `-L`, `-H`, atau `-follow` di POSISI MANA PUN pada perintah yang memuat `find` ditolak (GNU find
     *   memakai opsi tautan TERAKHIR, jadi `find -P -L` dan `find "$x" -L` tetap mengikuti tautan).
     * - `umask`: DAFTAR IZIN. Setiap baris kode yang memuat `umask` harus persis `umask 027` (skrip) atau
     *   `umask 077` (subshell cadangan); `0022`, `u=rwx,go=rx`, dan nilai apa pun di luar keduanya ditolak.
     *
     * @return list<string>
     */
    private function forbiddenModeCommands(string $script): array
    {
        $found = [];
        $logical = '';
        $startedAt = 0;

        foreach (explode("\n", $script) as $number => $line) {
            $code = preg_replace('/(^|\s)#.*$/', '', $line) ?? $line;

            if ($logical === '') {
                $startedAt = $number + 1;
            }

            if (preg_match('/\\\\\s*$/', $code) === 1) {
                $logical .= ' '.preg_replace('/\\\\\s*$/', '', $code);

                continue;
            }

            $logical .= ' '.$code;
            $command = trim($logical);
            $logical = '';

            $isRecursiveChmod = preg_match('/\bchmod\b[^\n|;&]*(\s-[a-zA-Z]*R[a-zA-Z]*(\s|$)|--recursive)/', $command) === 1;
            $isLinkFollowingFind = preg_match('/\bfind\b/', $command) === 1
                && preg_match('/(^|\s)(-[LH]|-follow)(\s|$)/', $command) === 1;
            $isUnknownUmask = preg_match('/\bumask\b/', $command) === 1
                && preg_match('/^umask (027|077)$/', $command) !== 1;

            if ($isRecursiveChmod || $isLinkFollowingFind || $isUnknownUmask) {
                $found[] = 'baris '.$startedAt.': '.$command;
            }
        }

        return $found;
    }

    public function test_m10_the_script_has_no_recursive_chmod_no_link_following_find_and_keeps_umask_027(): void
    {
        $script = (string) file_get_contents(dirname(__DIR__, 3).'/scripts/deploy/remote.sh');

        $this->assertSame([], $this->forbiddenModeCommands($script));
        $this->assertMatchesRegularExpression('/^umask 027$/m', $script);
        // tar tidak boleh membawa izin arsip apa adanya (sebagai root ia melakukannya): umask 027 yang menentukan.
        $this->assertStringContainsString('--no-same-permissions', $script);
        // Dan find memang dipakai tanpa mengikuti tautan, eksplisit.
        $this->assertStringContainsString('find -P "$release/public" -type d -exec chmod 755 -- {} +', $script);
        $this->assertStringContainsString('find -P "$release/public" -type f -exec chmod 644 -- {} +', $script);
    }

    public function test_m10b_the_static_guard_catches_the_forbidden_commands_it_looks_for(): void
    {
        $bad = [
            'chmod -R 755 "$release"',
            'chmod -R 755 "$release/public"',
            'chmod --recursive 755 "$release"',
            'chmod -Rf 755 "$release"',
            'find -L "$release/public" -type f -exec chmod 644 -- {} +',
            'find -H "$release/public" -type f',
            'find "$release/public" -follow -type f',
            // Celah yang ditemukan review (MINOR-1): opsi tautan TERAKHIR menang pada GNU find.
            'find -P -L "$release/public" -type f -exec chmod 644 -- {} +',
            'find "$release/public" -L -type f',
            'find "$release/public" -type f -L',
            'find -P "$release/public" -H -type d',
            "find -P \"\$release/public\" \\\n    -L -type f -exec chmod 644 -- {} +",
            // umask: apa pun di luar 027 dan 077 ditolak (daftar izin).
            'umask 022',
            'umask 0',
            'umask 0022',
            'umask 002',
            'umask u=rwx,go=rx',
            'umask -S u=rwx,g=rx,o=rx',
            'umask 000',
            '        umask 022',
        ];

        foreach ($bad as $line) {
            $this->assertNotSame([], $this->forbiddenModeCommands($line."\n"), $line);
        }

        // Komentar dan bentuk sah yang benar-benar ada di skrip tidak ikut ditandai.
        $good = [
            "# chmod -R 755 dilarang\n# find -L dilarang, umask 022 dilarang",
            'chmod 755 -- "$dir"',
            'find -P "$release/public" -type d -exec chmod 755 -- {} + || die "chmod 755 pada folder di releases/$id/public gagal"',
            'find -P "$release/public" -type f -exec chmod 644 -- {} + || die "chmod 644 pada berkas di releases/$id/public gagal"',
            "find -P \"\$release/public\" \\\n    -type f -exec chmod 644 -- {} +",
            'umask 027',
            '        umask 077',
        ];

        foreach ($good as $line) {
            $this->assertSame([], $this->forbiddenModeCommands($line."\n"), $line);
        }
    }
}
