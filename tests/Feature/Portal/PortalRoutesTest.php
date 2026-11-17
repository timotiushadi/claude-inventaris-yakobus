<?php

namespace Tests\Feature\Portal;

use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\Portal\HandlePortalInertiaRequests;
use App\Http\Middleware\Portal\PortalEncryptCookies;
use App\Http\Middleware\Portal\PortalResponseHeaders;
use App\Http\Middleware\Portal\PortalStartSession;
use App\Http\Middleware\Portal\RequirePortalJson;
use App\Http\Middleware\Portal\ValidatePortalSession;
use App\Http\Middleware\Portal\VerifyPortalCsrfToken;
use App\Http\Middleware\Portal\VerifyPortalOrigin;
use App\Http\Middleware\ResolveTenantContext;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Routing\Router;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Tests\Concerns\UsesPortalBrowser;
use Tests\TestCase;

/**
 * Struktur rute dan middleware Portal Vendor (checkpoint 6.7b, katalog A). Portal TIDAK boleh masuk
 * grup `web`: grup itu membawa data pengguna internal (auth, tenant, prop Inertia aplikasi) ke
 * halaman vendor (ADR-0013 butir 12, T-1).
 */
class PortalRoutesTest extends TestCase
{
    use UsesPortalBrowser;

    /**
     * Kelas grup `web` yang tidak boleh muncul di rute portal mana pun (daftar kelas, bukan nama
     * grup: nama grup bisa disalin tanpa isinya).
     *
     * @return list<class-string>
     */
    private function webOnlyClasses(): array
    {
        return [
            EnsureAccountIsActive::class,
            EnsurePasswordChanged::class,
            ResolveTenantContext::class,
            HandleInertiaRequests::class,
            HandleAppearance::class,
            SubstituteBindings::class,
            StartSession::class,
            PreventRequestForgery::class,
            AddLinkHeadersForPreloadedAssets::class,
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            ShareErrorsFromSession::class,
        ];
    }

    /**
     * A1. Peta PERSIS per rute: setiap rute ber-URI `portal…` memakai tepat daftar middleware tersortir yang diharapkan
     * (kelas, bukan nama grup), tanpa kelas grup `web`. POST masuk TIDAK memuat CSRF/validasi sesi; GET portal memuat
     * validasi sesi SEBELUM batas laju halaman; rute uji `_t/*` hanya didaftarkan test, tidak ada di routes/portal.php.
     */
    public function test_a1_every_portal_route_has_its_exact_middleware_stack_and_no_web_class(): void
    {
        // Kernel HTTP menyalin definisi grup ke router saat dibangun; tanpanya grup belum terurai.
        $kernel = app(Kernel::class);
        /** @var Router $router */
        $router = app('router');

        $session = [
            PortalEncryptCookies::class,
            PortalStartSession::class,
            VerifyPortalCsrfToken::class,
            ValidatePortalSession::class,
            HandlePortalInertiaRequests::class,
        ];
        $expected = [
            'GET portal/masuk' => [HandlePortalInertiaRequests::class],
            'GET portal/berakhir/{variant}' => [HandlePortalInertiaRequests::class],
            'POST portal/masuk' => [
                PortalEncryptCookies::class,
                PortalStartSession::class,
                HandlePortalInertiaRequests::class,
                VerifyPortalOrigin::class,
                ThrottleRequests::class.':portal-exchange',
            ],
            'GET portal' => [...$session, ThrottleRequests::class.':portal-page'],
            // 6.8b: pekerjaan vendor. Tulis = batas laju halaman lalu `portal.json`; penyaji foto = batas laju terpisah.
            'GET portal/pekerjaan' => [...$session, ThrottleRequests::class.':portal-page'],
            'GET portal/pindai' => [...$session, ThrottleRequests::class.':portal-page'],
            'POST portal/pindai' => [...$session, ThrottleRequests::class.':portal-page', RequirePortalJson::class],
            'GET portal/aset/{assetNumber}' => [...$session, ThrottleRequests::class.':portal-page'],
            'POST portal/aset/{assetNumber}/mulai' => [...$session, ThrottleRequests::class.':portal-page', RequirePortalJson::class],
            'POST portal/aset/{assetNumber}/foto' => [...$session, ThrottleRequests::class.':portal-page', RequirePortalJson::class],
            'POST portal/aset/{assetNumber}/selesai' => [...$session, ThrottleRequests::class.':portal-page', RequirePortalJson::class],
            // 6.9b-2: usulan status (H05).
            'GET portal/aset/{assetNumber}/usulan' => [...$session, ThrottleRequests::class.':portal-page'],
            'POST portal/aset/{assetNumber}/usulan' => [...$session, ThrottleRequests::class.':portal-page', RequirePortalJson::class],
            'GET portal/aset/{assetNumber}/foto/{photo}' => [...$session, ThrottleRequests::class.':portal-photo'],
            'GET portal/kirim' => [...$session, ThrottleRequests::class.':portal-page'],
            'POST portal/kirim' => [...$session, ThrottleRequests::class.':portal-page', RequirePortalJson::class],
        ];

        $portalRoutes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RoutingRoute $route): bool => str_starts_with($route->uri(), 'portal'));

        $this->assertCount(count($expected), $portalRoutes, 'Rute portal sungguhan: '.$portalRoutes->map(fn ($r) => $r->uri())->implode(', '));

        foreach ($portalRoutes as $route) {
            $key = $route->methods()[0].' '.$route->uri();
            $this->assertArrayHasKey($key, $expected);
            $stack = $router->gatherRouteMiddleware($route);

            $this->assertSame($expected[$key], $stack, "Daftar middleware {$key} menyimpang: ".json_encode($stack));

            foreach ($this->webOnlyClasses() as $webClass) {
                $this->assertNotContains($webClass, $stack, "Rute {$key} memuat kelas grup web {$webClass}");
            }
        }

        // Penukaran tanpa CSRF/validasi; halaman utama dengan validasi sebelum batas laju.
        $post = $router->gatherRouteMiddleware(Route::getRoutes()->getByName('portal.sign-in.store'));
        $this->assertNotContains(VerifyPortalCsrfToken::class, $post);
        $this->assertNotContains(ValidatePortalSession::class, $post);

        $entry = $router->gatherRouteMiddleware(Route::getRoutes()->getByName('portal.entry'));
        $this->assertLessThan(
            array_search(ThrottleRequests::class.':portal-page', $entry, true),
            array_search(ValidatePortalSession::class, $entry, true),
            'Batas laju halaman wajib berjalan SESUDAH validasi sesi.',
        );

        // Rute uji tidak ada di routes/portal.php; ketika didaftarkan test, grup sesinya tanpa validasi dan tanpa web.
        $this->assertStringNotContainsString('_t/', (string) file_get_contents(base_path('routes/portal.php')));
        $this->registerPortalProbeRoutes();

        $probe = collect(Route::getRoutes()->getRoutes())->first(fn (RoutingRoute $r): bool => $r->uri() === 'portal/_t/ping' && $r->methods()[0] === 'POST');
        $this->assertSame([
            PortalEncryptCookies::class,
            PortalStartSession::class,
            VerifyPortalCsrfToken::class,
            HandlePortalInertiaRequests::class,
        ], $router->gatherRouteMiddleware($probe));

        // Rute ber-URI portal tidak boleh ada di berkas web.
        $this->assertStringNotContainsStringIgnoringCase('portal', (string) file_get_contents(base_path('routes/web.php')));

        // Middleware header portal adalah middleware GLOBAL paling luar (bukan bagian grup rute).
        $this->assertSame(PortalResponseHeaders::class, $kernel->getGlobalMiddleware()[0]);
    }

    /**
     * A2. Rute bernama portal ada dan `portal.ended` menolak varian di luar tujuh nilai dengan 404 portal.
     */
    public function test_a2_the_named_routes_exist_and_ended_rejects_unknown_variants(): void
    {
        $this->assertSame(url('/portal/masuk'), route('portal.sign-in'));
        $this->assertSame(['GET', 'HEAD'], Route::getRoutes()->getByName('portal.sign-in')->methods());
        $this->assertSame(['POST'], Route::getRoutes()->getByName('portal.sign-in.store')->methods());
        $this->assertSame(url('/portal'), route('portal.entry'));
        $this->assertSame(url('/portal/berakhir/tidak-berlaku'), route('portal.ended', ['variant' => 'tidak-berlaku']));

        $this->assertSame(404, $this->get('/portal/berakhir/tidak-dikenal')->getStatusCode());
        $this->assertSame(403, $this->get('/portal/berakhir/tidak-berlaku')->getStatusCode());
    }
}
