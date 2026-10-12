<?php

namespace Tests\Feature\Movements;

use App\Models\Asset;
use App\Models\AssetLoan;
use App\Models\Borrower;
use App\Models\Role;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\MasterStatusSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TenantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsTenantRoles;
use Tests\TestCase;

/**
 * Checkpoint 5.4b -- SCR-F05 Daftar Peminjaman Aktif (`loans.index`): wewenang
 * `movement.view` per role, isolasi tenant (ADR-0001), hanya peminjaman terbuka,
 * urutan terlambat dulu, filter `state=overdue`, paginasi, dan tanpa N+1.
 */
class LoanListTest extends TestCase
{
    use BuildsTenantRoles, RefreshDatabase;

    private Tenant $tenant;

    private Tenant $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([TenantSeeder::class, RoleSeeder::class, PermissionSeeder::class, RolePermissionSeeder::class, MasterStatusSeeder::class]);
        $this->tenant = Tenant::query()->where('code', 'SY')->firstOrFail();
        $this->other = Tenant::query()->where('code', 'JP')->firstOrFail();
        app(TenantContext::class)->set($this->tenant);
        $this->travelTo('2026-10-11 03:00:00');
    }

    protected function tearDown(): void
    {
        $this->travelBack();

        parent::tearDown();
    }

    private function actingAsRole(string $roleCode, ?Tenant $tenant = null): static
    {
        $tenant ??= $this->tenant;
        $user = $this->userWithRole($tenant, Role::query()->where('code', $roleCode)->firstOrFail());

        return $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $tenant->id]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function loan(string $plannedReturn, ?Tenant $tenant = null, array $overrides = []): AssetLoan
    {
        $asset = Asset::factory()->create(['tenant_id' => ($tenant ?? $this->tenant)->id]);
        $loan = AssetLoan::factory()->create(['asset_id' => $asset->id, 'planned_return_date' => $plannedReturn, ...$overrides]);
        Asset::unlocking(['is_on_loan'], fn () => $asset->forceFill(['is_on_loan' => true])->save());

        return $loan;
    }

    /**
     * @param  array<string, mixed>  $query
     * @return list<string>
     */
    private function listedIds(array $query = [], string $role = 'admin'): array
    {
        $props = $this->actingAsRole($role)->get(route('loans.index', $query))->assertOk()->viewData('page')['props'];

        return collect($props['loans']['data'])->pluck('id')->all();
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function roles(): array
    {
        return [
            'admin' => ['admin', true],
            'inventaris' => ['inventaris', true],
            'sarpras' => ['sarpras', true],
            'bendahara' => ['bendahara', false],
            'sekretariat' => ['sekretariat', false],
            'romo' => ['romo', false],
            'auditor' => ['auditor', false],
        ];
    }

    #[DataProvider('roles')]
    public function test_every_role_opens_the_screen_and_only_loan_holders_get_the_return_button(string $role, bool $canReturn): void
    {
        $this->actingAsRole($role)->get(route('loans.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('loans/index')
            ->where('can.return', $canReturn)
            ->where('can.view_asset', true));
    }

    public function test_a_role_without_movement_view_is_forbidden_and_guests_go_to_login(): void
    {
        $user = $this->userWithRole($this->tenant, $this->roleWith('uji-tanpa-pemindahan', ['asset.view', 'asset.loan.record']));

        $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $this->tenant->id])
            ->get(route('loans.index'))->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->get(route('loans.index'))->assertRedirect(route('login'));
    }

    public function test_rows_never_include_another_tenant(): void
    {
        $mine = $this->loan('2026-10-20');
        $this->loan('2026-10-20', $this->other);
        $ag = Tenant::query()->where('code', 'AG')->firstOrFail();
        $this->loan('2026-10-20', $ag);

        $props = $this->actingAsRole('admin')->get(route('loans.index'))->viewData('page')['props'];

        $this->assertSame([$mine->id], collect($props['loans']['data'])->pluck('id')->all());
        $this->assertSame(1, $props['loans']['total']);
        $this->assertTrue($props['has_any']);
    }

    public function test_only_open_loans_are_listed(): void
    {
        $open = $this->loan('2026-10-20');
        $asset = Asset::factory()->create(['tenant_id' => $this->tenant->id]);
        AssetLoan::factory()->returned()->create(['asset_id' => $asset->id]);

        $this->assertSame([$open->id], $this->listedIds());
    }

    public function test_overdue_loans_come_first_ordered_by_the_oldest_plan(): void
    {
        $later = $this->loan('2026-10-20');
        $overdueRecent = $this->loan('2026-10-10');
        $overdueOld = $this->loan('2026-10-01');
        $dueToday = $this->loan('2026-10-11');

        $this->assertSame([$overdueOld->id, $overdueRecent->id, $dueToday->id, $later->id], $this->listedIds());
    }

    public function test_the_overdue_filter_keeps_only_overdue_rows_and_is_echoed_back(): void
    {
        $running = $this->loan('2026-10-11');
        $overdue = $this->loan('2026-10-10');

        $this->assertSame([$overdue->id], $this->listedIds(['state' => 'overdue']));

        $this->actingAsRole('admin')->get(route('loans.index', ['state' => 'overdue']))->assertInertia(fn (Assert $page) => $page
            ->where('filters', ['state' => 'overdue'])
            ->where('loans.total', 1)
            ->where('has_any', true)
            ->where('overdue_count', 1));

        $this->assertContains($running->id, $this->listedIds());
    }

    public function test_the_filter_follows_the_wib_day_boundary(): void
    {
        $dueToday = $this->loan('2026-10-11');

        $this->travelTo('2026-10-11 16:59:59');
        $this->assertSame([], $this->listedIds(['state' => 'overdue']));

        $this->travelTo('2026-10-11 17:00:00');
        $this->assertSame([$dueToday->id], $this->listedIds(['state' => 'overdue']));
    }

    public function test_invalid_filter_values_are_ignored(): void
    {
        $this->loan('2026-10-20');

        $this->actingAsRole('admin')->get(route('loans.index', ['state' => 'selesai', 'page' => 'x']))
            ->assertOk()->assertInertia(fn (Assert $page) => $page->has('loans.data', 1)->where('filters', []));
    }

    public function test_the_empty_state_tells_never_recorded_from_no_overdue(): void
    {
        $this->actingAsRole('admin')->get(route('loans.index'))->assertInertia(fn (Assert $page) => $page
            ->where('has_any', false)->where('overdue_count', 0)->where('loans.total', 0));

        $this->loan('2026-10-20');

        $this->actingAsRole('admin')->get(route('loans.index', ['state' => 'overdue']))->assertInertia(fn (Assert $page) => $page
            ->where('has_any', true)->where('overdue_count', 0)->where('loans.total', 0));
    }

    public function test_a_page_beyond_the_last_redirects_to_the_last_page(): void
    {
        $this->loan('2026-10-20');

        $this->actingAsRole('admin')->get(route('loans.index', ['page' => 99]))
            ->assertRedirect(route('loans.index', ['page' => 1]));
    }

    public function test_the_row_payload_has_the_agreed_shape_and_hides_phone_and_address(): void
    {
        $borrower = Borrower::factory()->create(['tenant_id' => $this->tenant->id, 'phone' => '0812-RAHASIA-77', 'address' => 'Jl. Rahasia 99']);
        $loan = $this->loan('2026-10-08', null, ['borrower_id' => $borrower->id, 'loan_date' => '2026-10-01', 'note' => 'Misa']);
        $asset = $loan->asset;

        $response = $this->actingAsRole('romo')->get(route('loans.index'));

        $response->assertInertia(fn (Assert $page) => $page->where('loans.data.0', [
            'id' => $loan->id,
            'asset' => ['id' => $asset->id, 'asset_number' => $asset->asset_number, 'name' => $asset->item->name],
            'borrower' => ['name' => $borrower->name, 'institution' => $borrower->institution, 'internal_tenant' => null],
            'loan_date' => '2026-10-01',
            'planned_return_date' => '2026-10-08',
            'note' => 'Misa',
            'state' => 'overdue',
            'days_overdue' => 3,
            'days_remaining' => null,
        ]));
        $this->assertStringNotContainsString('RAHASIA', $response->getContent());
    }

    public function test_a_discarded_borrower_is_still_readable(): void
    {
        $loan = $this->loan('2026-10-20');
        DB::table('borrowers')->where('id', $loan->borrower_id)->update(['deleted_at' => now()]);

        $this->actingAsRole('admin')->get(route('loans.index'))->assertInertia(fn (Assert $page) => $page
            ->where('loans.data.0.borrower.name', $loan->borrower->name));
    }

    public function test_the_query_count_does_not_grow_with_the_number_of_rows(): void
    {
        $this->loan('2026-10-20');

        $count = function (): int {
            $this->actingAsRole('admin');
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('loans.index'))->assertOk();

            return count(DB::getQueryLog());
        };

        $one = $count();

        for ($i = 0; $i < 4; $i++) {
            $this->loan('2026-10-10');
        }

        $this->assertSame($one, $count());
    }

    public function test_there_is_no_route_to_change_or_delete_loans_under_the_list_uri(): void
    {
        $route = Route::getRoutes()->getByName('loans.index');

        $this->assertSame('loans', $route->uri());
        $this->assertEqualsCanonicalizing(['GET', 'HEAD'], $route->methods());
    }
}
