<?php

namespace Tests\Feature\Assets;

use App\Models\Asset;
use App\Models\AssetLoan;
use App\Models\Role;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\MasterStatusSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TenantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsTenantRoles;
use Tests\Concerns\LoadsDeferredInertiaProps;
use Tests\TestCase;

/**
 * Checkpoint 5.4b -- filter `condition=on_loan_overdue` dan penanda `loan_overdue` di
 * Daftar Aset (SCR-C01): dibaca dari peminjaman terbuka dengan "hari ini" menurut
 * kalender WIB (BR-135, G-85); `on_loan` tetap memakai penanda `is_on_loan`.
 */
class AssetListLoanOverdueTest extends TestCase
{
    use BuildsTenantRoles, LoadsDeferredInertiaProps, RefreshDatabase;

    private Tenant $tenant;

    private Tenant $other;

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
        $this->travelBack();

        parent::tearDown();
    }

    private function actingAsAdmin(): static
    {
        $user = $this->userWithRole($this->tenant, Role::query()->where('code', 'admin')->firstOrFail());

        $session = [TenantContext::SESSION_KEY => $this->tenant->id];
        $this->rememberActor($user, $session);
        $this->deferredScreenKeys = ['assets'];

        return $this->actingAs($user)->withSession($session);
    }

    /**
     * @param  array<string, mixed>  $assetOverrides
     * @param  array<string, mixed>  $loanOverrides
     */
    private function loaned(string $plannedReturn, ?Tenant $tenant = null, array $assetOverrides = [], array $loanOverrides = []): Asset
    {
        $asset = Asset::factory()->create(['tenant_id' => ($tenant ?? $this->tenant)->id, ...$assetOverrides]);
        AssetLoan::factory()->create(['asset_id' => $asset->id, 'planned_return_date' => $plannedReturn, ...$loanOverrides]);
        Asset::unlocking(['is_on_loan'], fn () => $asset->forceFill(['is_on_loan' => true])->save());

        return $asset;
    }

    /**
     * @param  array<string, string>  $query
     * @return list<string>
     */
    private function listedIds(array $query): array
    {
        return collect($this->actingAsAdmin()->getScreen(route('assets.index', $query))->assertOk()->viewData('page')['props']['assets']['data'])->pluck('id')->all();
    }

    public function test_the_filter_follows_the_wib_day_boundary(): void
    {
        $dueToday = $this->loaned('2026-10-11');
        $dueYesterday = $this->loaned('2026-10-10');

        // 23.59 WIB tanggal 11: rencana tanggal 11 belum terlambat.
        $this->travelTo('2026-10-11 16:59:59');
        $this->assertSame([$dueYesterday->id], $this->listedIds(['condition' => 'on_loan_overdue']));

        // 00.00 WIB tanggal 12 (masih tanggal 11 menurut UTC): rencana tanggal 11 kini terlambat.
        $this->travelTo('2026-10-11 17:00:00');
        $this->assertEqualsCanonicalizing([$dueToday->id, $dueYesterday->id], $this->listedIds(['condition' => 'on_loan_overdue']));
    }

    public function test_on_loan_still_uses_the_marker_and_returned_loans_are_not_overdue(): void
    {
        $this->travelTo('2026-10-20 03:00:00');
        $late = $this->loaned('2026-10-10');
        $returned = Asset::factory()->create(['tenant_id' => $this->tenant->id]);
        AssetLoan::factory()->returned()->create(['asset_id' => $returned->id, 'planned_return_date' => '2026-10-05']);
        $markerOnly = Asset::factory()->create(['tenant_id' => $this->tenant->id, 'is_on_loan' => true]);

        $this->assertSame([$late->id], $this->listedIds(['condition' => 'on_loan_overdue']));
        $this->assertEqualsCanonicalizing([$late->id, $markerOnly->id], $this->listedIds(['condition' => 'on_loan']));
    }

    public function test_the_filter_never_includes_another_tenant(): void
    {
        $this->travelTo('2026-10-20 03:00:00');
        $own = $this->loaned('2026-10-10');
        $this->loaned('2026-10-10', $this->other);

        $this->assertSame([$own->id], $this->listedIds(['condition' => 'on_loan_overdue']));
    }

    public function test_the_overdue_subquery_itself_carries_the_tenant_scope(): void
    {
        $this->travelTo('2026-10-20 03:00:00');
        $this->loaned('2026-10-10');

        // Kueri daftar kini dijalankan di permintaan TERTUNDA, jadi log diambil dari sana (1 baris diharapkan).
        $this->actingAsAdmin();
        $log = $this->deferredQueryLog(route('assets.index', ['condition' => 'on_loan_overdue']), ['assets'], $this->deferredActor, $this->deferredSession, 'assets.data', 1);

        // Subkueri "asset_loans" di dalam whereIn harus ber-tenant_id sendiri, bukan hanya kueri luarnya.
        $listing = collect($log)->first(fn (array $query): bool => str_contains($query['query'], 'in (select')
            && str_contains($query['query'], 'asset_loans'));

        $this->assertNotNull($listing, 'Kueri daftar dengan subkueri peminjaman tidak ditemukan.');

        $subquery = substr($listing['query'], (int) strpos($listing['query'], 'in (select'));
        $this->assertStringContainsString('tenant_id', $subquery);
        $this->assertGreaterThanOrEqual(2, substr_count($listing['query'], 'tenant_id'));
        $this->assertContains($this->tenant->id, $listing['bindings']);
        $this->assertSame(
            substr_count($listing['query'], 'tenant_id'),
            count(array_keys($listing['bindings'], $this->tenant->id, true)),
            'Setiap predikat tenant_id (luar dan subkueri) harus terikat ke tenant konteks.',
        );
    }

    public function test_the_filter_combines_with_other_filters(): void
    {
        $this->travelTo('2026-10-20 03:00:00');
        $match = $this->loaned('2026-10-10', null, ['acquired_year' => 2020]);
        $this->loaned('2026-10-10', null, ['acquired_year' => 2010]);
        $this->loaned('2026-10-20', null, ['acquired_year' => 2020]);

        $this->assertSame([$match->id], $this->listedIds(['condition' => 'on_loan_overdue', 'year_from' => '2015']));
    }

    public function test_rows_carry_loan_overdue_without_growing_the_query_count(): void
    {
        $this->travelTo('2026-10-20 03:00:00');
        $late = $this->loaned('2026-10-10');
        $onTime = $this->loaned('2026-10-25');
        $free = Asset::factory()->create(['tenant_id' => $this->tenant->id]);

        $this->actingAsAdmin()->getScreen(route('assets.index'))->assertInertia(fn (Assert $page) => $page
            ->where('assets.data', function ($rows) use ($late, $onTime, $free): bool {
                $flags = collect($rows)->pluck('loan_overdue', 'id')->all();

                return $flags[$late->id] === true && $flags[$onTime->id] === false && $flags[$free->id] === false;
            }));

        // Diukur pada permintaan TERTUNDA, dengan jumlah baris diverifikasi (rescue membuat gagal tetap 200).
        $count = function (int $rows): int {
            $this->actingAsAdmin();

            return count($this->deferredQueries(route('assets.index'), ['assets'], $this->deferredActor, $this->deferredSession, 'assets.data', $rows));
        };

        $one = $count(3);

        for ($i = 0; $i < 2; $i++) {
            $this->loaned('2026-10-10');
        }

        $this->assertSame($one, $count(5));
    }
}
