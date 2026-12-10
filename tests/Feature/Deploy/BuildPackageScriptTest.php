<?php

namespace Tests\Feature\Deploy;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\DeploySandbox;
use Tests\TestCase;

/**
 * Jalur D, checkpoint D.3 (G-357), S12: `scripts/deploy/build-package.sh` membuat paket dari DAFTAR IZIN dan
 * `verify` menolak paket yang memuat apa pun di luarnya. Sumber uji sengaja berisi semua jenis kotoran yang
 * pernah mengancam (.env, tests/, node_modules/, storage/logs, cache bootstrap, public/hot, .git): tak satu pun
 * boleh sampai ke server.
 */
class BuildPackageScriptTest extends TestCase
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
    }

    protected function tearDown(): void
    {
        if (isset($this->sandbox)) {
            $this->sandbox->destroy();
        }

        parent::tearDown();
    }

    private function script(): string
    {
        return DeploySandbox::posix(dirname(__DIR__, 3).'/scripts/deploy/build-package.sh');
    }

    /**
     * Tulis pohon berkas di bawah `$name/` kotak pasir dan kembalikan jalur POSIX-nya.
     *
     * @param  array<string, string>  $files
     */
    private function tree(string $name, array $files): string
    {
        foreach ($files as $relative => $content) {
            $path = $this->sandbox->native("{$name}/{$relative}");

            if (! is_dir(dirname($path))) {
                mkdir(dirname($path), 0777, true);
            }

            file_put_contents($path, $content);
        }

        return $this->sandbox->posixPath($name);
    }

    /** @return array<string, string> */
    private function validFiles(): array
    {
        return [
            'artisan' => "#!/usr/bin/env php\n",
            'composer.json' => '{}',
            'composer.lock' => '{}',
            'app/Models/Asset.php' => "<?php\n",
            'bootstrap/app.php' => "<?php\n",
            'bootstrap/providers.php' => "<?php\n",
            'bootstrap/cache/.gitignore' => "*\n!.gitignore\n",
            'config/app.php' => "<?php\n",
            'database/seeders/DatabaseSeeder.php' => "<?php\n",
            'lang/id/ui.php' => "<?php\n",
            'public/index.php' => "<?php\n",
            'public/build/manifest.json' => '{}',
            'resources/views/app.blade.php' => '',
            'routes/web.php' => "<?php\n",
            'vendor/autoload.php' => "<?php\n",
            'vendor/composer/installed.json' => '{}',
            // Berkas contoh di dalam dependensi (vendor) bukan berkas lingkungan aplikasi dan tidak ditolak.
            'vendor/laravel/framework/.env.example' => '',
        ];
    }

    /** @return array<string, string> */
    private function dirtFiles(): array
    {
        return [
            '.env' => "APP_KEY=base64:tidak-boleh\n",
            '.env.production' => "APP_KEY=base64:tidak-boleh\n",
            'tests/Feature/ExampleTest.php' => "<?php\n",
            'node_modules/x/index.js' => '',
            'storage/logs/x.log' => 'log',
            'bootstrap/cache/config.php' => "<?php\n",
            'bootstrap/cache/packages.php' => "<?php\n",
            'public/hot' => 'http://localhost:5173',
            'public/storage/x.txt' => 'tautan storage',
            '.git/config' => '',
            'docs/x.md' => '',
            'scripts/deploy/remote.sh' => '',
            '.github/workflows/x.yml' => '',
            'package.json' => '{}',
            'phpunit.xml' => '',
        ];
    }

    /**
     * @return list<string>
     */
    private function listing(string $tarPosix): array
    {
        $out = $this->sandbox->shOut(sprintf('tar -tzf "%s"', $tarPosix));

        return array_values(array_filter(array_map(fn (string $entry): string => rtrim(preg_replace('#^\./#', '', trim($entry)) ?? '', '/'), explode("\n", $out)), fn (string $entry): bool => $entry !== ''));
    }

    public function test_s12_the_package_holds_exactly_the_allow_list_and_none_of_the_dirt(): void
    {
        $source = $this->tree('src', $this->validFiles() + $this->dirtFiles());
        $out = $this->sandbox->posixPath('out');

        $result = $this->sandbox->runScript($this->script(), ['build', DeploySandbox::RELEASE_ID, $out, $source]);

        $this->assertSame(0, $result['exit'], $result['output']);

        $entries = $this->listing("{$out}/release-".DeploySandbox::RELEASE_ID.'.tar.gz');
        $topLevel = array_values(array_unique(array_map(fn (string $entry): string => explode('/', $entry)[0], $entries)));
        sort($topLevel);

        $this->assertSame(['app', 'artisan', 'bootstrap', 'composer.json', 'composer.lock', 'config', 'database', 'lang', 'public', 'resources', 'routes', 'vendor'], $topLevel);

        $bootstrap = array_values(array_filter($entries, fn (string $entry): bool => str_starts_with($entry, 'bootstrap/')));
        sort($bootstrap);
        $this->assertSame(['bootstrap/app.php', 'bootstrap/cache/.gitignore', 'bootstrap/providers.php'], $bootstrap);

        // Isi yang sah ikut, termasuk hasil build frontend; yang bukan, tidak.
        $this->assertContains('public/build/manifest.json', $entries);
        $this->assertContains('public/index.php', $entries);
        $this->assertContains('vendor/laravel/framework/.env.example', $entries);
        $this->assertNotContains('public/hot', $entries);

        foreach ($entries as $entry) {
            $this->assertStringStartsNotWith('public/storage', $entry);
            $this->assertStringStartsNotWith('storage', $entry);
            $this->assertStringStartsNotWith('tests', $entry);
            $this->assertStringStartsNotWith('node_modules', $entry);
            $this->assertStringStartsNotWith('.env', $entry);
            $this->assertStringStartsNotWith('.git', $entry);
        }
    }

    public function test_s12b_the_output_folder_holds_the_package_its_checksum_and_the_server_script(): void
    {
        $source = $this->tree('src', $this->validFiles());
        $out = $this->sandbox->posixPath('out');

        $this->assertSame(0, $this->sandbox->runScript($this->script(), ['build', DeploySandbox::RELEASE_ID, $out, $source])['exit']);

        $files = array_filter(explode("\n", $this->sandbox->shOut('ls -1 "$ROOT/out"')));
        sort($files);
        $id = DeploySandbox::RELEASE_ID;
        $this->assertSame(["release-{$id}.tar.gz", "release-{$id}.tar.gz.sha256", 'remote.sh'], array_values($files));

        $check = $this->sandbox->sh('cd "$ROOT/out" && sha256sum --check --strict "release-'.$id.'.tar.gz.sha256"');
        $this->assertSame(0, $check['exit'], $check['out'].$check['err']);

        $this->assertSame(
            hash_file('sha256', dirname(__DIR__, 3).'/scripts/deploy/remote.sh'),
            hash_file('sha256', $this->sandbox->native('out/remote.sh')),
            'remote.sh dalam paket harus persis salinan skrip di repo',
        );
    }

    public function test_s12c_a_source_that_misses_an_allow_list_item_is_refused(): void
    {
        // Entri tingkat atas atau berkas bootstrap hilang -> ditolak sebelum tar; berkas wajib di dalam folder yang
        // masih ada -> paket jadi, GAGAL verifikasi, dan DIBUANG (tidak boleh tertinggal di folder keluaran).
        $cases = [
            'routes/web.php' => 'sumber tidak lengkap',
            'bootstrap/providers.php' => 'sumber tidak lengkap',
            'artisan' => 'sumber tidak lengkap',
            'vendor/autoload.php' => 'berkas wajib tidak ada di paket: vendor/autoload.php',
            'public/index.php' => 'berkas wajib tidak ada di paket: public/index.php',
            'public/build/manifest.json' => 'berkas wajib tidak ada di paket: public/build/manifest.json',
        ];

        foreach ($cases as $missing => $message) {
            $files = $this->validFiles();
            unset($files[$missing]);
            $source = $this->tree('src-'.md5($missing), $files);
            $out = 'out-'.md5($missing);

            $result = $this->sandbox->runScript($this->script(), ['build', DeploySandbox::RELEASE_ID, $this->sandbox->posixPath($out), $source]);

            $this->assertNotSame(0, $result['exit'], $missing);
            $this->assertStringContainsString($message, $result['output'], $missing);
            $this->assertFalse($this->sandbox->sh(sprintf('ls "$ROOT/%s"/release-* >/dev/null 2>&1', $out))['exit'] === 0, "paket tertinggal untuk {$missing}");
            $this->assertFalse($this->sandbox->sh(sprintf('[ -e "$ROOT/%s/remote.sh" ]', $out))['exit'] === 0, "remote.sh tertinggal untuk {$missing}");
        }
    }

    public function test_s12d_a_bad_release_id_a_missing_output_or_an_existing_package_is_refused(): void
    {
        $source = $this->tree('src', $this->validFiles());
        $out = $this->sandbox->posixPath('out');

        foreach (['../x', 'abc', '20261202093000-ABCDEF123456', ''] as $id) {
            $result = $this->sandbox->runScript($this->script(), ['build', $id, $out, $source]);

            $this->assertNotSame(0, $result['exit'], "'{$id}'");
            $this->assertStringContainsString('id rilis tidak sah', $result['output'], "'{$id}'");
        }

        $noOutput = $this->sandbox->runScript($this->script(), ['build', DeploySandbox::RELEASE_ID, '', $source]);
        $this->assertNotSame(0, $noOutput['exit']);

        $this->assertSame(0, $this->sandbox->runScript($this->script(), ['build', DeploySandbox::RELEASE_ID, $out, $source])['exit']);
        $again = $this->sandbox->runScript($this->script(), ['build', DeploySandbox::RELEASE_ID, $out, $source]);
        $this->assertNotSame(0, $again['exit']);
        $this->assertStringContainsString('sudah ada', $again['output']);
    }

    public function test_s12e_verify_accepts_a_clean_package(): void
    {
        $tree = $this->tree('good', $this->validFiles());

        $this->sandbox->shOut(sprintf('tar -czf "$ROOT/good.tar.gz" -C "%s" .', $tree));
        $result = $this->sandbox->runScript($this->script(), ['verify', $this->sandbox->posixPath('good.tar.gz')]);

        $this->assertSame(0, $result['exit'], $result['output']);
        $this->assertStringContainsString('paket sah', $result['output']);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function badEntries(): array
    {
        return [
            'env di akar' => ['.env', 'berkas lingkungan'],
            'env produksi di akar' => ['.env.production', 'berkas lingkungan'],
            'env di dalam public' => ['public/.env', 'berkas lingkungan'],
            'env di dalam config' => ['config/.env.backup', 'berkas lingkungan'],
            'tests' => ['tests/Feature/ExampleTest.php', 'tidak diizinkan di tingkat atas: tests'],
            'node_modules' => ['node_modules/x/index.js', 'tidak diizinkan di tingkat atas: node_modules'],
            'storage' => ['storage/logs/x.log', 'tidak diizinkan di tingkat atas: storage'],
            'git di akar' => ['.git/config', 'komponen .git'],
            'git di dalam vendor' => ['vendor/x/.git/HEAD', 'komponen .git'],
            'cache bootstrap' => ['bootstrap/cache/config.php', 'bootstrap hanya boleh'],
            'berkas lain di bootstrap' => ['bootstrap/ssr/ssr.mjs', 'bootstrap hanya boleh'],
            'public hot' => ['public/hot', 'tidak boleh ikut paket'],
            'public storage' => ['public/storage/x.txt', 'tidak boleh ikut paket'],
            'docs' => ['docs/x.md', 'tidak diizinkan di tingkat atas: docs'],
            'package json' => ['package.json', 'tidak diizinkan di tingkat atas: package.json'],
            'penanda rilis di akar' => ['RELEASE_MARKER', 'penanda rilis tidak boleh ikut paket'],
            'penanda rilis di public (dilayani web server)' => ['public/RELEASE_MARKER', 'penanda rilis tidak boleh ikut paket'],
            'penanda rilis di config' => ['config/RELEASE_MARKER', 'penanda rilis tidak boleh ikut paket'],
        ];
    }

    #[DataProvider('badEntries')]
    public function test_s12f_verify_rejects_a_package_that_carries_a_forbidden_entry(string $entry, string $message): void
    {
        $tree = $this->tree('bad', $this->validFiles() + [$entry => 'x']);

        $this->sandbox->shOut(sprintf('tar -czf "$ROOT/bad.tar.gz" -C "%s" .', $tree));
        $result = $this->sandbox->runScript($this->script(), ['verify', $this->sandbox->posixPath('bad.tar.gz')]);

        $this->assertNotSame(0, $result['exit'], $entry);
        $this->assertStringContainsString($message, $result['output'], $entry);
        $this->assertStringContainsString('isi paket tidak sah', $result['output']);
    }

    public function test_s12g_verify_rejects_a_package_that_misses_a_required_file(): void
    {
        foreach (['artisan', 'public/index.php', 'public/build/manifest.json', 'vendor/autoload.php', 'bootstrap/cache/.gitignore', 'composer.lock'] as $required) {
            $files = $this->validFiles();
            unset($files[$required]);
            $tree = $this->tree('short', $files);

            $this->sandbox->shOut(sprintf('tar -czf "$ROOT/short.tar.gz" -C "%s" .', $tree));
            $result = $this->sandbox->runScript($this->script(), ['verify', $this->sandbox->posixPath('short.tar.gz')]);

            $this->assertNotSame(0, $result['exit'], $required);
            $this->assertStringContainsString("berkas wajib tidak ada di paket: {$required}", $result['output'], $required);

            $this->sandbox->shOut('rm -rf "$ROOT/short" "$ROOT/short.tar.gz"');
        }
    }

    public function test_s12h_verify_refuses_a_missing_or_empty_package(): void
    {
        $missing = $this->sandbox->runScript($this->script(), ['verify', $this->sandbox->posixPath('tidak-ada.tar.gz')]);
        $this->assertNotSame(0, $missing['exit']);

        $this->sandbox->shOut('mkdir -p "$ROOT/kosong" && tar -czf "$ROOT/kosong.tar.gz" -C "$ROOT/kosong" .');
        $empty = $this->sandbox->runScript($this->script(), ['verify', $this->sandbox->posixPath('kosong.tar.gz')]);
        $this->assertNotSame(0, $empty['exit']);
    }

    public function test_s12i_build_never_packs_a_release_marker_from_the_source_and_discards_a_package_that_would(): void
    {
        // D.4a (R6): penanda rilis lahir hanya di server. Di akar sumber ia tidak ada di daftar izin (tidak ikut);
        // di bawah public/ ia ikut tar, ditolak verifikasi, dan paketnya dibuang.
        $source = $this->tree('src-akar', $this->validFiles() + ['RELEASE_MARKER' => 'abcdef']);
        $out = $this->sandbox->posixPath('out-akar');

        $this->assertSame(0, $this->sandbox->runScript($this->script(), ['build', DeploySandbox::RELEASE_ID, $out, $source])['exit']);
        $this->assertNotContains('RELEASE_MARKER', $this->listing("{$out}/release-".DeploySandbox::RELEASE_ID.'.tar.gz'));

        $source = $this->tree('src-public', $this->validFiles() + ['public/RELEASE_MARKER' => 'abcdef']);
        $result = $this->sandbox->runScript($this->script(), ['build', DeploySandbox::RELEASE_ID, $this->sandbox->posixPath('out-public'), $source]);

        $this->assertNotSame(0, $result['exit']);
        $this->assertStringContainsString('penanda rilis tidak boleh ikut paket: public/RELEASE_MARKER', $result['output']);
        $this->assertFalse($this->sandbox->sh('ls "$ROOT/out-public"/release-* >/dev/null 2>&1')['exit'] === 0, 'paket tertinggal');
    }
}
