<?php

namespace Tests\Feature\Deploy;

use App\Http\Controllers\RobotsController;
use App\Support\Deploy\SearchIndexing;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Jalur D, checkpoint D.3 (G-357 Q9), diubah D.4b (G-363, keputusan pemilik P5): `noindex` kecuali APP_ENV persis
 * production DAN flag `inventory.search_indexing.enabled` menyala (bawaan mati). Staging terbuka di internet
 * (kata sandi akun latihan sudah dipublikasikan, R8) dan tidak boleh muncul di mesin pencari.
 * Header lewat middleware GLOBAL (jadi halaman galat dan jalur tanpa grup `web` ikut),
 * `/robots.txt` lewat rute dinamis tanpa sesi (berkas statis `public/robots.txt` sengaja tidak ada).
 */
class NoIndexTest extends TestCase
{
    public function test_n1_staging_responses_carry_the_noindex_header(): void
    {
        config(['app.env' => 'staging']);

        $this->get('/login')
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function test_n2_production_is_noindex_while_the_flag_is_left_at_its_default(): void
    {
        config(['app.env' => 'production']);

        $this->get('/login')
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->assertSame("User-agent: *\nDisallow: /\n", $this->get('/robots.txt')->getContent());
    }

    public function test_n11_production_with_the_flag_on_may_be_indexed(): void
    {
        config(['app.env' => 'production', 'inventory.search_indexing.enabled' => true]);

        $this->get('/login')
            ->assertOk()
            ->assertHeaderMissing('X-Robots-Tag');
        $this->assertSame("User-agent: *\nDisallow:\n", $this->get('/robots.txt')->getContent());
    }

    public function test_n12_the_flag_alone_never_opens_indexing_outside_production(): void
    {
        config(['app.env' => 'staging', 'inventory.search_indexing.enabled' => true]);

        $this->get('/login')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->assertSame("User-agent: *\nDisallow: /\n", $this->get('/robots.txt')->getContent());
    }

    public function test_n3_every_non_production_environment_is_noindex_including_misspelled_ones(): void
    {
        foreach (['staging', 'local', 'testing', 'Production', 'prod', 'produksi', ''] as $environment) {
            config(['app.env' => $environment]);

            $this->get('/login')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        }
    }

    public function test_n4_error_pages_and_redirects_carry_the_header_too(): void
    {
        config(['app.env' => 'staging']);

        $this->get('/tidak-ada-halaman-ini')->assertNotFound()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/dashboard')->assertRedirect()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function test_n5_the_portal_keeps_its_own_noindex_header_in_every_environment(): void
    {
        config(['app.env' => 'staging']);
        $this->get('/portal/masuk')->assertOk()->assertHeader('X-Robots-Tag', 'noindex');

        // Di production portal menolak HTTP polos (ADR-0013 butir 10); header-nya tetap milik portal.
        config(['app.env' => 'production']);
        $this->app['env'] = 'production';
        $this->get('https://localhost/portal/masuk')->assertHeader('X-Robots-Tag', 'noindex');
    }

    public function test_n6_robots_txt_disallows_everything_outside_production_and_nothing_in_production(): void
    {
        config(['app.env' => 'staging']);
        $staging = $this->get('/robots.txt');

        $staging->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
        $this->assertSame("User-agent: *\nDisallow: /\n", $staging->getContent());
        $staging->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        config(['app.env' => 'production', 'inventory.search_indexing.enabled' => true]);
        $production = $this->get('/robots.txt');

        $production->assertOk()->assertHeaderMissing('X-Robots-Tag');
        $this->assertSame("User-agent: *\nDisallow:\n", $production->getContent());
    }

    public function test_n7_robots_txt_starts_no_session_and_sets_no_cookie(): void
    {
        foreach (['staging', 'production'] as $environment) {
            config(['app.env' => $environment]);

            $response = $this->get('/robots.txt');

            $this->assertSame([], $response->headers->getCookies(), $environment);
        }
    }

    public function test_n8_the_static_robots_file_is_gone_because_the_web_server_would_serve_it_instead_of_the_route(): void
    {
        $this->assertFileDoesNotExist(public_path('robots.txt'));
    }

    public function test_n9_the_robots_route_is_a_controller_so_route_cache_works_on_deploy(): void
    {
        $route = Route::getRoutes()->getByName('robots');

        $this->assertNotNull($route);
        $this->assertSame(RobotsController::class, $route->getActionName());
        $this->assertSame('robots.txt', $route->uri());
    }

    public function test_n10_the_single_source_allows_indexing_only_for_exactly_production_with_the_flag_on(): void
    {
        foreach (['production', 'staging', 'local', 'Production', 'PRODUCTION', ' production'] as $environment) {
            foreach ([true, false] as $flag) {
                config(['app.env' => $environment, 'inventory.search_indexing.enabled' => $flag]);

                $this->assertSame($environment === 'production' && $flag, SearchIndexing::allowed(), "'{$environment}' ".var_export($flag, true));
            }
        }
    }

    public function test_n13_the_config_file_reads_the_environment_flag_strictly(): void
    {
        // Berkas config dimuat ulang dengan nilai env yang dipasang test (bukan hasil cache boot).
        $expected = ['true' => true, '(true)' => true, 'false' => false, '1' => false, 'yes' => false, 'on' => false, 'TRUE ' => false, '' => false];

        foreach ($expected as $raw => $enabled) {
            $this->assertSame($enabled, $this->loadedFlag((string) $raw), 'SEARCH_INDEXING_ENABLED='.var_export($raw, true));
        }

        $this->assertFalse($this->loadedFlag(null), 'Tanpa variabel env, bawaan harus mati.');
    }

    /**
     * Nilai `inventory.search_indexing.enabled` dari berkas config yang dimuat ulang dengan env tertentu
     * (null = variabel tidak ada). Env dipulihkan sesudahnya.
     */
    private function loadedFlag(?string $raw): bool
    {
        $key = 'SEARCH_INDEXING_ENABLED';
        $envBefore = $_ENV[$key] ?? null;
        $serverBefore = $_SERVER[$key] ?? null;
        $putenvBefore = getenv($key);

        try {
            if ($raw === null) {
                unset($_ENV[$key], $_SERVER[$key]);
                putenv($key);
            } else {
                $_ENV[$key] = $raw;
                $_SERVER[$key] = $raw;
                putenv($key.'='.$raw);
            }

            /** @var array{search_indexing: array{enabled: bool}} $config */
            $config = require config_path('inventory.php');

            return $config['search_indexing']['enabled'];
        } finally {
            unset($_ENV[$key], $_SERVER[$key]);

            if ($envBefore !== null) {
                $_ENV[$key] = $envBefore;
            }

            if ($serverBefore !== null) {
                $_SERVER[$key] = $serverBefore;
            }

            $putenvBefore === false ? putenv($key) : putenv($key.'='.$putenvBefore);
        }
    }
}
