<?php

namespace Tests\Feature\Portal;

use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserTenantRole;
use App\Support\Portal\PortalInertia;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\UsesPortalBrowser;
use Tests\TestCase;

/**
 * Inertia portal, isolasi dari aplikasi, dan halaman galat (checkpoint 6.7b, katalog H2-H4, H6,
 * H7; ADR-0013 butir 12, F1). Objek `Inertia\Response` portal dibangun langsung dengan prop
 * bersama persis `locale` + `translations`; `Inertia::share` aplikasi tidak boleh bocor.
 */
class PortalInertiaTest extends TestCase
{
    use RefreshDatabase, UsesPortalBrowser;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.debug' => false]);
        $this->registerPortalProbeRoutes();
    }

    /**
     * H2. Permintaan Inertia dengan versi aset basi dijawab 409 + `X-Inertia-Location`; versi benar
     * dijawab JSON dengan prop yang sama persis dan `Vary: X-Inertia`.
     */
    public function test_h2_a_stale_asset_version_is_a_409_and_the_right_version_gets_json(): void
    {
        $stale = $this->browseGet('/portal/_t/page', ['X-Inertia' => 'true', 'X-Inertia-Version' => 'versi-basi']);

        $this->assertSame(409, $stale->getStatusCode());
        $this->assertSame(url('/portal/_t/page'), $stale->headers->get('X-Inertia-Location'));
        $this->assertPortalSecurityHeaders($stale);

        $fresh = $this->browseGet('/portal/_t/page', ['X-Inertia' => 'true', 'X-Inertia-Version' => PortalInertia::version()]);

        $this->assertSame(200, $fresh->getStatusCode());
        $this->assertSame('true', $fresh->headers->get('X-Inertia'));
        $this->assertStringContainsString('X-Inertia', (string) $fresh->headers->get('Vary'));
        $page = $fresh->json();
        $this->assertSame('portal/error', $page['component']);
        $this->assertEqualsCanonicalizing(['locale', 'translations', 'status'], array_keys($page['props']));
        $this->assertPortalSecurityHeaders($fresh);
    }

    /**
     * H3 (kunci). Urutan: petugas membuka dashboard (prop aplikasi masuk ke `Inertia::share`),
     * lalu portal, lalu dashboard lagi. Prop portal persis `locale` + `translations` + prop
     * halaman, root view `portal`; dashboard kedua kembali ke `ui` + root view `app`. Lulus palsu
     * yang dicegah: menguji portal di aplikasi segar (F1).
     */
    public function test_h3_application_shared_props_never_leak_into_the_portal_and_back(): void
    {
        $tenant = Tenant::factory()->create(['code' => 'SY']);
        $user = User::factory()->create();
        UserTenantRole::factory()->create([
            'user_id' => $user->id,
            'tenant_id' => $tenant->id,
            'role_id' => Role::factory()->create()->id,
            'granted_by' => $user->id,
        ]);

        $dashboard = fn (): TestResponse => $this->actingAs($user)
            ->withSession([TenantContext::SESSION_KEY => $tenant->id])
            ->get(route('dashboard'));

        $first = $dashboard();
        $first->assertOk()->assertViewIs('app');
        $firstProps = $this->portalPage($first)['props'];
        $this->assertArrayHasKey('auth', $firstProps, 'Kontrol positif: dashboard memuat prop aplikasi.');
        $this->assertSame(Lang::get('ui'), $firstProps['translations']);

        $portal = $this->browseGet('/portal/_t/page');
        $portal->assertOk()->assertViewIs('portal');
        $portalProps = $this->portalPage($portal)['props'];

        $this->assertEqualsCanonicalizing(['locale', 'translations', 'status'], array_keys($portalProps));
        $this->assertSame(Lang::get('portal'), $portalProps['translations']);
        foreach (['auth', 'shell', 'help', 'active_tenant', 'name', 'sidebarOpen', 'errors', 'flash'] as $leak) {
            $this->assertArrayNotHasKey($leak, $portalProps);
        }

        $second = $dashboard();
        $second->assertOk()->assertViewIs('app');
        $secondProps = $this->portalPage($second)['props'];
        $this->assertSame(Lang::get('ui'), $secondProps['translations']);
        $this->assertArrayHasKey('auth', $secondProps);
    }

    /**
     * Meniru proses PHP baru untuk keadaan autentikasi: penjaga dan store sesi aplikasi dibuang,
     * jadi pengguna hanya bisa dikenali dari cookie permintaan (sesi array test menyimpan data di
     * memori dan akan "mengingat" petugas walau cookie disaring).
     */
    private function simulateFreshProcess(): void
    {
        Auth::forgetGuards();
        app()->forgetInstance('session');
        app()->forgetInstance('session.store');
    }

    /**
     * H4. Petugas login dengan "ingat saya" lalu membuka rute portal yang membaca `auth()->id()`:
     * hasilnya null dan nol query ke tabel `users` (cookie aplikasi dan `remember_web_*`
     * disaring). Kontrol positif: cookie recaller memang ada di toples dan membuat aplikasi
     * mengenali petugas pada permintaan aplikasi.
     */
    public function test_h4_application_login_cookies_do_not_reach_the_portal_guard(): void
    {
        $user = User::factory()->create(['password' => 'rahasia-uji-123']);

        $login = $this->browsePost('/login', ['email' => $user->email, 'password' => 'rahasia-uji-123', 'remember' => 'on']);
        $login->assertRedirect();

        $recallers = array_filter(array_keys($this->browserJar), fn (string $key): bool => str_contains($key, 'remember_web_'));
        $this->assertNotEmpty($recallers, 'Kontrol positif: cookie ingat-saya harus ada di toples.');

        // Proses baru per permintaan (penjaga auth tidak boleh membawa pengguna dari permintaan lalu).
        $this->simulateFreshProcess();
        $app = $this->browseGet('/dashboard');
        $this->assertStringNotContainsString('/login', (string) $app->headers->get('Location'), 'Kontrol positif: aplikasi mengenali petugas.');

        $this->simulateFreshProcess();
        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        $who = $this->browseGet('/portal/_t/who');

        $this->assertSame(200, $who->getStatusCode());
        $this->assertNull($who->json('id'));
        $this->assertSame([], array_filter($queries, fn (string $sql): bool => str_contains($sql, '"users"') || str_contains($sql, '`users`')));
    }

    /**
     * H6. Halaman galat portal: komponen `portal/error`, prop PERSIS `{locale, translations, status}`,
     * status sesuai, tanpa `tenant`/`back_to` (bukan SCR-A06/A07). Regresi aplikasi: ErrorPagesTest.
     *
     * @param  Closure(self): TestResponse  $make
     */
    #[DataProvider('errorResponses')]
    public function test_h6_portal_errors_render_the_portal_error_page(Closure $make, int $status): void
    {
        $response = $make($this);

        $this->assertSame($status, $response->getStatusCode());
        $page = $this->portalPage($response);

        $this->assertSame('portal/error', $page['component']);
        $this->assertEqualsCanonicalizing(['locale', 'translations', 'status'], array_keys($page['props']));
        $this->assertSame($status, $page['props']['status']);
        $this->assertArrayNotHasKey('tenant', $page['props']);
        $this->assertArrayNotHasKey('back_to', $page['props']);
        $response->assertViewIs('portal');
    }

    /**
     * @return array<string, array{0: Closure(self): TestResponse, 1: int}>
     */
    public static function errorResponses(): array
    {
        return [
            '404' => [fn (self $t) => $t->browseGet('/portal/tidak-ada'), 404],
            '405' => [fn (self $t) => $t->browse('PUT', '/portal/masuk'), 405],
            '419' => [fn (self $t) => $t->browsePost('/portal/_t/ping'), 419],
            '429' => [function (self $t) {
                $t->browseGet('/portal/_t/limited');

                return $t->browseGet('/portal/_t/limited');
            }, 429],
            '500' => [fn (self $t) => $t->browseGet('/portal/_t/boom'), 500],
            '503' => [function (self $t) {
                $t->app->maintenanceMode()->activate([]);

                try {
                    return $t->browseGet('/portal/masuk');
                } finally {
                    $t->app->maintenanceMode()->deactivate();
                }
            }, 503],
        ];
    }

    /**
     * H7. Halaman portal memuat entri `resources/js/portal/app.tsx` dan TIDAK entri aplikasi; halaman
     * masuk memuat `sign-in.ts`. Butuh `npm run build` (manifest memuat entri portal); `withoutVite()`
     * sengaja tidak dipakai.
     */
    public function test_h7_portal_pages_load_only_the_portal_bundles(): void
    {
        $manifest = json_decode((string) file_get_contents(public_path('build/manifest.json')), true);
        $this->assertArrayHasKey('resources/js/portal/app.tsx', $manifest, 'Jalankan npm run build.');
        $this->assertArrayHasKey('resources/js/portal/sign-in.ts', $manifest);

        $portalEntry = '/build/'.$manifest['resources/js/portal/app.tsx']['file'];
        $appEntry = '/build/'.$manifest['resources/js/app.tsx']['file'];
        $signInEntry = '/build/'.$manifest['resources/js/portal/sign-in.ts']['file'];
        $this->assertNotSame($portalEntry, $appEntry);

        $page = (string) $this->browseGet('/portal/_t/page')->getContent();
        $this->assertStringContainsString($portalEntry, $page);
        $this->assertStringNotContainsString($appEntry, $page);
        $this->assertStringNotContainsString('resources/js/app.tsx', $page);

        $signIn = (string) $this->browseGet('/portal/masuk')->getContent();
        $this->assertStringContainsString($signInEntry, $signIn);
        $this->assertStringNotContainsString($appEntry, $signIn);
        $this->assertStringNotContainsString($portalEntry, $signIn);
    }
}
