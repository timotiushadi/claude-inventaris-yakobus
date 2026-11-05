<?php

namespace App\Http\Middleware;

use App\Contracts\Dashboard\DashboardDataProvider;
use App\Support\Dashboard\FixtureDashboardProvider;
use App\Support\Help\TourGate;
use App\Support\Menu\MenuBuilder;
use App\Support\Tenancy\TenantAccess;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Lang;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    public function __construct(
        protected TenantContext $tenantContext,
        protected TenantAccess $tenantAccess,
        protected MenuBuilder $menuBuilder,
        protected DashboardDataProvider $dashboardDataProvider,
        protected TourGate $tourGate,
    ) {}

    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
                ...$this->tenantSwitcherProps($request),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            ...$this->shellProps($request),
            ...$this->dashboardProps($request),
            ...$this->helpProps($request),

            // Teks antarmuka tinggal di lang/id/ui.php dan dikirim ke React dari
            // sini (ADR-0010). Satu grup `ui` saja — grup lain ditambahkan bila
            // dan ketika layar yang memerlukannya lahir, supaya muatan tiap
            // request tidak ikut tumbuh bersama seluruh sistem.
            'locale' => app()->getLocale(),
            'translations' => Lang::get('ui'),
        ];
    }

    /**
     * `active_tenant` + `switchable_tenants` untuk Tenant Switcher (SCR-A03,
     * checkpoint 2.7). Hanya diisi bila tenant aktif sudah ada — sebelum itu
     * (SCR-A01/A02/A08/A09) indikator dan switcher memang tidak tampil (UI
     * Blueprint §0.2), jadi query tenant tidak perlu jalan di layar-layar itu.
     *
     * @return array{active_tenant?: array<string, mixed>, switchable_tenants?: array<int, array<string, mixed>>}
     */
    protected function tenantSwitcherProps(Request $request): array
    {
        if (! $request->user() || ! $this->tenantContext->has()) {
            return [];
        }

        $active = $this->tenantContext->tenant();
        $granted = $this->tenantAccess->grantedTenantsWithRole($request->user());

        return [
            'active_tenant' => [
                'id' => $active->id,
                'code' => $active->code,
                'name' => $active->name,
                'type' => $active->type,
            ],
            'switchable_tenants' => $granted->map(fn ($tenant) => [
                'id' => $tenant->id,
                'code' => $tenant->code,
                'name' => $tenant->name,
                'type' => $tenant->type,
                'role_name' => $tenant->userTenantRoles->first()?->role?->name,
                'is_active' => $tenant->id === $active->id,
            ])->values()->all(),
        ];
    }

    /**
     * `shell.menu` untuk App Shell (SCR desktop §4.1 / mobile §4.2, checkpoint
     * 2.9). Sama seperti tenant switcher, menu tidak berarti apa-apa sebelum
     * tenant aktif ada (UI Blueprint §0.2) -- dan {@see MenuBuilder} sendiri
     * butuh tenant aktif untuk menjawab kapabilitas per role.
     *
     * @return array{shell?: array{menu: list<array{key: string, href: string}>}}
     */
    protected function shellProps(Request $request): array
    {
        if (! $request->user() || ! $this->tenantContext->has()) {
            return [];
        }

        return [
            'shell' => [
                'menu' => $this->menuBuilder->build($request->user()),
            ],
        ];
    }

    /**
     * `help.intro` -- daftar `{id, title}` tur pengenalan untuk NAMA RUTE yang
     * sedang dibuka dan lolos kapabilitas pengguna (ADR-0014, jalur H). Kunci
     * `help` HANYA ada bila ada paling sedikit satu tur: tombol Bantuan tidak
     * boleh tampil di layar tanpa tur. Sebelum tenant dipilih kuncinya tidak
     * ada. Tanpa query tambahan: kapabilitas sudah dihitung `MenuBuilder` di
     * request yang sama (memo `AbilityResolver`), dan isi tur tidak ikut sini --
     * diminta klien lewat `help.tours.show`.
     *
     * @return array{help?: array{intro: list<array{id: string, title: string}>}}
     */
    protected function helpProps(Request $request): array
    {
        $user = $request->user();
        $routeName = $request->route()?->getName();

        if (! $user || ! $this->tenantContext->has() || $routeName === null) {
            return [];
        }

        $intro = $this->tourGate->introFor($user, $routeName);

        return $intro === [] ? [] : ['help' => ['intro' => $intro]];
    }

    /**
     * `dashboard.usingFixtureData` -- penanda "data pengembangan" (ADR-0004)
     * untuk banner yang dibangun 2.11. Sengaja benar-benar resolve
     * DashboardDataProvider (bukan cuma membaca config mentah) supaya
     * DASHBOARD_DATA_SOURCE yang salah diset langsung terlihat di setiap
     * halaman bertenant -- fail closed, bukan dashboard kosong yang
     * membingungkan (ADR-0004 §Consequences).
     *
     * @return array{dashboard?: array{usingFixtureData: bool}}
     */
    protected function dashboardProps(Request $request): array
    {
        if (! $request->user() || ! $this->tenantContext->has()) {
            return [];
        }

        return [
            'dashboard' => [
                'usingFixtureData' => $this->dashboardDataProvider instanceof FixtureDashboardProvider,
            ],
        ];
    }
}
