<?php

namespace Tests\Feature\Help;

use App\Models\Asset;
use App\Models\MasterStatus;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Authorization\AbilityResolver;
use App\Support\Help\TourCatalog;
use App\Support\Help\TourGate;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\MasterStatusSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TenantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsTenantRoles;
use Tests\TestCase;

/**
 * Tur pengenalan (jalur H, ADR-0014, checkpoint H.1), sisi server: prop bersama
 * `help` (H5, H7, H10, H11) dan rute JSON `help.tours.show`. Prop bersama
 * dibaca dari halaman Inertia sungguhan lewat middleware sungguhan; hanya
 * katalog yang diganti fixture bila test butuh tur dengan rute lain.
 */
class IntroTourTest extends TestCase
{
    use BuildsTenantRoles, RefreshDatabase;

    private Tenant $tenant;

    private Tenant $other;

    /** @var list<string> */
    private array $temporaryDirectories = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([TenantSeeder::class, RoleSeeder::class, PermissionSeeder::class, RolePermissionSeeder::class, MasterStatusSeeder::class]);
        $this->tenant = Tenant::query()->where('code', 'SY')->firstOrFail();
        $this->other = Tenant::query()->where('code', 'JP')->firstOrFail();
        app(TenantContext::class)->set($this->tenant);
    }

    protected function tearDown(): void
    {
        foreach ($this->temporaryDirectories as $directory) {
            File::deleteDirectory($directory);
        }

        parent::tearDown();
    }

    /**
     * @param  list<string>  $capabilities
     */
    private function actingAsCustomRole(array $capabilities, ?Tenant $tenant = null): static
    {
        // Prop bersama Inertia menumpuk antar request di app yang sama; kunci bersyarat seperti `help` harus dibersihkan.
        Inertia::flushShared();
        $tenant ??= $this->tenant;
        $user = $this->userWithRole($tenant, $this->roleWith('uji-peran-'.count($capabilities).'-'.uniqid(), $capabilities));

        return $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $tenant->id]);
    }

    private function actingAsRole(string $roleCode): static
    {
        Inertia::flushShared();
        $user = $this->userWithRole($this->tenant, Role::query()->where('code', $roleCode)->firstOrFail());

        return $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $this->tenant->id]);
    }

    private function asset(): Asset
    {
        return Asset::factory()->create([
            'tenant_id' => $this->tenant->id,
            'master_status_id' => MasterStatus::query()->where('code', 'BAIK')->firstOrFail()->id,
        ]);
    }

    /**
     * Ganti katalog tur untuk request berikutnya. `scoped` supaya tetap berlaku
     * walau instance scoped dilupakan di antara dua request.
     */
    private function useCatalog(TourCatalog $catalog): void
    {
        app()->scoped(TourCatalog::class, fn () => $catalog);
        app()->forgetInstance(TourCatalog::class);
    }

    private function useFixtureCatalog(): void
    {
        $this->useCatalog(new TourCatalog(
            base_path('tests/Fixtures/Tours/valid/structure'),
            base_path('tests/Fixtures/Tours/valid/text'),
        ));
    }

    private function useEmptyCatalog(): void
    {
        $this->useCatalog(new TourCatalog(
            base_path('tests/Fixtures/Tours/none/structure'),
            base_path('tests/Fixtures/Tours/none/text'),
        ));
    }

    /**
     * Katalog sementara berisi satu tur fixture yang rutenya diganti.
     *
     * @param  list<string>  $routes
     */
    private function useTemporaryCatalogForRoutes(array $routes): void
    {
        $root = sys_get_temp_dir().'/tur-uji-'.uniqid();
        $base = require base_path('tests/Fixtures/Tours/base.php');
        $base['structure']['routes'] = $routes;

        File::ensureDirectoryExists($root.'/structure/intro');
        File::ensureDirectoryExists($root.'/text/intro');
        File::put($root.'/structure/intro/probe-tour.php', '<?php return '.var_export($base['structure'], true).';');
        File::put($root.'/text/intro/probe-tour.php', '<?php return '.var_export($base['texts'], true).';');
        $this->temporaryDirectories[] = $root;

        $this->useCatalog(new TourCatalog($root.'/structure', $root.'/text'));
    }

    /**
     * Jumlah query satu request dengan memo scoped yang segar, setelah satu
     * request pemanasan yang sama (supaya hanya request ukur yang dihitung).
     */
    private function queryCount(callable $request): int
    {
        $request();
        app()->forgetScopedInstances();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $request();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();
        app()->forgetScopedInstances();

        return $count;
    }

    public function test_h5_the_help_key_does_not_exist_before_a_tenant_is_chosen(): void
    {
        $this->useTemporaryCatalogForRoutes(['tenant.selection']);
        $user = $this->userWithRole($this->tenant, $this->roleWith('uji-peran-h5', ['asset.view']));

        $this->actingAs($user)->get(route('tenant.selection'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('auth/tenant-select')->missing('help'));
    }

    public function test_h5_control_the_same_tour_is_offered_once_a_tenant_is_active_on_its_route(): void
    {
        $this->useTemporaryCatalogForRoutes(['dashboard']);

        $this->actingAsCustomRole(['asset.view'])->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('help.intro', [['id' => 'probe-tour', 'title' => 'Tur uji coba']]));
    }

    public function test_the_help_prop_has_exactly_the_intro_key_with_id_and_title_only(): void
    {
        $this->useFixtureCatalog();

        $response = $this->actingAsCustomRole(['asset.view'])->get(route('dashboard'));

        $props = $response->viewData('page')['props'];

        $this->assertSame(['intro'], array_keys($props['help']));
        $this->assertSame([['id' => 'probe-tour', 'title' => 'Tur uji coba']], $props['help']['intro']);
        $this->assertSame(['id', 'title'], array_keys($props['help']['intro'][0]));
        // Isi langkah tidak ikut prop bersama; diminta klien lewat rute JSON.
        $this->assertStringNotContainsString('Isi langkah satu', json_encode($props, JSON_THROW_ON_ERROR));
    }

    public function test_the_help_key_is_absent_on_a_route_without_a_tour_and_for_a_user_without_the_tour_capability(): void
    {
        $this->useFixtureCatalog();

        // Rute lain, kapabilitas ada.
        $this->actingAsCustomRole(['asset.view', 'task.view'])->get(route('tasks.index'))
            ->assertInertia(fn (Assert $page) => $page->missing('help'));

        // Rute cocok, kapabilitas tur tidak ada.
        $this->actingAsCustomRole(['movement.view'])->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->missing('help'));
    }

    public function test_the_real_tour_appears_on_asset_detail_for_a_mover_and_nowhere_else(): void
    {
        $asset = $this->asset();

        $this->actingAsRole('admin')->get(route('assets.show', $asset))
            ->assertInertia(fn (Assert $page) => $page
                ->where('help.intro.0.id', 'asset-transfer')
                ->where('help.intro.0.title', 'Memindahkan aset ke ruangan lain')
                ->has('help.intro', 1));

        $this->actingAsRole('admin')->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->missing('help'));
    }

    /**
     * @return array<string, array{list<string>, list<string>|null}>
     */
    public static function capabilitySets(): array
    {
        return [
            'hanya Pindahkan' => [['asset.view', 'asset.move'], ['s1', 's2']],
            'Pindahkan dan riwayat' => [['asset.view', 'asset.move', 'movement.view'], ['s1', 's2', 's3']],
            'riwayat tanpa Pindahkan' => [['asset.view', 'movement.view'], null],
            'hanya lihat aset' => [['asset.view'], null],
        ];
    }

    /**
     * H7: langkah disaring per kapabilitas di server. Himpunan id langkah ditulis
     * eksplisit untuk peran yang memegang SEBAGIAN kapabilitas, bukan Admin saja.
     *
     * @param  list<string>  $capabilities
     * @param  list<string>|null  $stepIds  null = tur tidak terlihat sama sekali
     */
    #[DataProvider('capabilitySets')]
    public function test_h7_the_tour_steps_are_filtered_by_capability_in_the_prop_and_the_json(array $capabilities, ?array $stepIds): void
    {
        $asset = $this->asset();
        $client = $this->actingAsCustomRole($capabilities);

        $client->get(route('assets.show', $asset))->assertInertia(
            fn (Assert $page) => $stepIds === null ? $page->missing('help') : $page->has('help.intro', 1),
        );

        $response = $client->getJson(route('help.tours.show', 'asset-transfer'));

        if ($stepIds === null) {
            $response->assertNotFound();

            return;
        }

        $response->assertOk();
        $this->assertSame($stepIds, array_column($response->json('steps'), 'id'));
    }

    public function test_h7_with_the_seeded_matrix_only_the_roles_holding_asset_move_get_the_tour(): void
    {
        foreach (['admin', 'inventaris', 'sarpras'] as $code) {
            $response = $this->actingAsRole($code)->getJson(route('help.tours.show', 'asset-transfer'));

            $response->assertOk();
            $this->assertSame(['s1', 's2', 's3'], array_column($response->json('steps'), 'id'), $code);
        }

        foreach (['bendahara', 'sekretariat', 'romo', 'auditor'] as $code) {
            $this->actingAsRole($code)->getJson(route('help.tours.show', 'asset-transfer'))->assertNotFound();
        }
    }

    public function test_the_json_has_exactly_the_documented_keys_and_the_texts_from_lang(): void
    {
        $response = $this->actingAsRole('admin')->getJson(route('help.tours.show', 'asset-transfer'));

        $response->assertOk();
        $json = $response->json();

        $this->assertSame(['id', 'title', 'steps'], array_keys($json));
        $this->assertSame('asset-transfer', $json['id']);
        $this->assertSame('Memindahkan aset ke ruangan lain', $json['title']);
        $this->assertCount(3, $json['steps']);

        foreach ($json['steps'] as $step) {
            $this->assertSame(['id', 'target', 'title', 'body'], array_keys($step));
            $this->assertSame(['desktop', 'mobile'], array_keys($step['target']));
        }

        $this->assertSame(['desktop' => 'asset.detail.move', 'mobile' => 'asset.detail.move'], $json['steps'][0]['target']);
        $this->assertSame(['desktop' => 'asset.detail.actions', 'mobile' => 'asset.detail.actions-menu'], $json['steps'][1]['target']);
        $this->assertSame('Tombol Pindahkan', $json['steps'][0]['title']);
        $this->assertStringContainsString('ruangan tujuan', $json['steps'][0]['body']);
    }

    public function test_the_json_route_returns_404_for_unknown_ids_and_ids_that_do_not_match_the_route_pattern(): void
    {
        $client = $this->actingAsRole('admin');

        $client->getJson(route('help.tours.show', 'tidak-ada'))->assertNotFound();
        $client->getJson('/help/tours/Asset-Transfer')->assertNotFound();
        $client->getJson('/help/tours/..%2F..%2Fenv')->assertNotFound();
    }

    public function test_the_json_route_needs_a_login_and_an_active_tenant(): void
    {
        $this->getJson(route('help.tours.show', 'asset-transfer'))->assertUnauthorized();

        $user = $this->userWithRole($this->tenant, Role::query()->where('code', 'admin')->firstOrFail());

        $this->actingAs($user)->get(route('help.tours.show', 'asset-transfer'))
            ->assertRedirect(route('tenant.selection'));
    }

    public function test_the_capabilities_of_the_active_tenant_decide_not_those_of_another_tenant(): void
    {
        $admin = Role::query()->where('code', 'admin')->firstOrFail();
        $romo = Role::query()->where('code', 'romo')->firstOrFail();
        $user = $this->userWithRole($this->tenant, $admin);
        $this->userWithRole($this->other, $romo, $user);

        $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $this->tenant->id])
            ->getJson(route('help.tours.show', 'asset-transfer'))->assertOk();

        app()->forgetScopedInstances();

        $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $this->other->id])
            ->getJson(route('help.tours.show', 'asset-transfer'))->assertNotFound();
    }

    public function test_h10_the_help_prop_adds_no_queries_to_a_page_request(): void
    {
        $asset = $this->asset();
        $client = $this->actingAsRole('admin');

        $this->useEmptyCatalog();
        $without = $this->queryCount(fn () => $client->get(route('assets.show', $asset)));

        $this->app->scoped(TourCatalog::class);
        app()->forgetInstance(TourCatalog::class);
        $with = $this->queryCount(fn () => $client->get(route('assets.show', $asset))
            ->assertInertia(fn (Assert $page) => $page->has('help.intro', 1)));

        $this->assertGreaterThan(0, $without);
        $this->assertSame($without, $with, 'Prop help tidak boleh menambah query.');
    }

    public function test_h10_the_gate_itself_runs_zero_queries_once_the_menu_has_resolved_the_abilities(): void
    {
        $asset = $this->asset();
        $deltas = [];

        // Gerbang pengintai: selisih jumlah query tepat di dalam introFor, diukur di request sungguhan.
        $this->app->bind(TourGate::class, function ($app) use (&$deltas) {
            return new class($app->make(TourCatalog::class), $app->make(AbilityResolver::class), $deltas) extends TourGate
            {
                /** @param  array<int, int>  $deltas */
                public function __construct(TourCatalog $catalog, AbilityResolver $abilities, private array &$deltas)
                {
                    parent::__construct($catalog, $abilities);
                }

                public function introFor(User $user, string $routeName): array
                {
                    $before = count(DB::getQueryLog());
                    $result = parent::introFor($user, $routeName);
                    $this->deltas[] = count(DB::getQueryLog()) - $before;

                    return $result;
                }
            };
        });

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAsRole('admin')->get(route('assets.show', $asset))
            ->assertInertia(fn (Assert $page) => $page->has('help.intro', 1));
        DB::disableQueryLog();

        $this->assertSame([0], $deltas, 'introFor harus dipanggil sekali dan tanpa query tambahan.');
    }

    public function test_requests_without_a_route_name_or_without_any_route_never_break_the_help_prop(): void
    {
        Route::middleware(['web', 'auth', 'tenant'])->get('/_uji-tanpa-nama', fn () => response('ok'));

        $this->actingAsRole('admin')->get('/_uji-tanpa-nama')->assertOk();
        $this->actingAsRole('admin')->get('/tidak/ada/halaman')->assertNotFound();
    }

    public function test_a_tour_file_that_fails_to_load_is_skipped_and_reported_without_breaking_pages(): void
    {
        $root = sys_get_temp_dir().'/tur-rusak-'.uniqid();
        $base = require base_path('tests/Fixtures/Tours/base.php');
        $base['structure']['routes'] = ['dashboard'];

        File::ensureDirectoryExists($root.'/structure/intro');
        File::ensureDirectoryExists($root.'/text/intro');
        File::put($root.'/structure/intro/probe-tour.php', '<?php return '.var_export($base['structure'], true).';');
        File::put($root.'/text/intro/probe-tour.php', '<?php return '.var_export($base['texts'], true).';');
        File::put($root.'/structure/intro/rusak-sintaks.php', '<?php return [;');
        File::put($root.'/structure/intro/rusak-lempar.php', '<?php throw new \RuntimeException("tur rusak");');
        $this->temporaryDirectories[] = $root;
        $this->useCatalog(new TourCatalog($root.'/structure', $root.'/text'));

        Exceptions::fake();

        // Kontrol positif: tur yang utuh tetap terkirim, dan halaman tidak jatuh.
        $this->actingAsCustomRole(['asset.view'])->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('help.intro', [['id' => 'probe-tour', 'title' => 'Tur uji coba']]));

        Exceptions::assertReported(fn (\ParseError $e) => true);
        Exceptions::assertReported(fn (\RuntimeException $e) => $e->getMessage() === 'tur rusak');
    }

    public function test_h11_tour_texts_are_not_in_the_ui_group_nor_in_the_shared_translations(): void
    {
        $this->assertArrayNotHasKey('tours', Lang::get('ui'));

        $response = $this->actingAsRole('admin')->get(route('dashboard'));
        $translations = json_encode($response->viewData('page')['props']['translations'], JSON_THROW_ON_ERROR);

        $this->assertArrayNotHasKey('tours', $response->viewData('page')['props']['translations']);
        $this->assertStringNotContainsString('Memindahkan aset ke ruangan lain', $translations);
        $this->assertStringNotContainsString('Tombol Pindahkan', $translations);
        $this->assertStringNotContainsString('Memeriksa hasil pemindahan', $translations);
    }

    public function test_h11_the_tour_texts_do_not_leak_into_the_page_that_has_the_tour_either(): void
    {
        $asset = $this->asset();
        $response = $this->actingAsRole('admin')->get(route('assets.show', $asset));

        $page = json_encode($response->viewData('page')['props'], JSON_THROW_ON_ERROR);

        $this->assertStringContainsString('Memindahkan aset ke ruangan lain', $page, 'Hanya judul tur yang ikut prop help.');
        $this->assertStringNotContainsString('Tombol Pindahkan', $page);
        $this->assertStringNotContainsString('Tekan tombol ini bila aset sudah berpindah', $page);
    }

    public function test_an_unauthenticated_visit_to_a_page_never_carries_the_help_key(): void
    {
        $this->useFixtureCatalog();

        $this->get(route('login'))->assertInertia(fn (Assert $page) => $page->missing('help'));
    }
}
