<?php

namespace Tests\Feature\Deploy;

use App\Http\Controllers\RobotsController;
use App\Support\Deploy\SearchIndexing;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Jalur D, checkpoint D.3 (G-357 Q9): `noindex` selama APP_ENV bukan production. Staging terbuka di internet
 * (kata sandi akun latihan sudah dipublikasikan, R8) dan tidak boleh muncul di mesin pencari; production tetap
 * seperti sebelumnya. Header lewat middleware GLOBAL (jadi halaman galat dan jalur tanpa grup `web` ikut),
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

    public function test_n2_production_responses_do_not_carry_the_header(): void
    {
        config(['app.env' => 'production']);

        $this->get('/login')
            ->assertOk()
            ->assertHeaderMissing('X-Robots-Tag');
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

        config(['app.env' => 'production']);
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

    public function test_n10_the_single_source_allows_indexing_only_for_exactly_production(): void
    {
        foreach (['production' => true, 'staging' => false, 'local' => false, 'Production' => false, 'PRODUCTION' => false, ' production' => false] as $environment => $allowed) {
            config(['app.env' => $environment]);

            $this->assertSame($allowed, SearchIndexing::allowed(), "'{$environment}'");
        }
    }
}
