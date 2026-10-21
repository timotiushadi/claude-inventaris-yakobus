<?php

namespace Tests\Feature\Movements;

use App\Models\Asset;
use App\Models\AssetLoan;
use App\Models\AssetTransfer;
use App\Models\Borrower;
use App\Models\Location;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\TransferReason;
use App\Support\Assets\FiscalCalendar;
use App\Support\Movements\MovementHistoryQuery;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\BuildsConcurrencyWorld;
use Tests\Concerns\BuildsTenantRoles;
use Tests\Concerns\LoadsDeferredInertiaProps;
use Tests\Concerns\RequiresMySqlTestDatabase;
use Tests\TestCase;

/**
 * Checkpoint 5.4b -- uji BACA di MySQL sungguhan (bukan konkurensi) untuk kueri union
 * Riwayat Pemindahan: tata bahasa union MySQL membungkus tiap bagian dengan kurung
 * (SQLite tidak), paginasi menghitung total lewat subkueri, `TenantScope` harus ikut di
 * KEDUA bagian, dan perbandingan tanggal `DATE` untuk keterlambatan ('<' saja).
 * Dijalankan di `inventory_yakobus_test` (penjaga nama database di trait).
 */
#[Group('mysql')]
class MovementHistoryUnionMySqlTest extends TestCase
{
    use BuildsConcurrencyWorld, BuildsTenantRoles, LoadsDeferredInertiaProps, RequiresMySqlTestDatabase;

    private function actingAsAdmin(Tenant $tenant): static
    {
        $user = $this->userWithRole($tenant, Role::query()->where('code', 'admin')->firstOrFail());

        $session = [TenantContext::SESSION_KEY => $tenant->id];
        $this->rememberActor($user, $session);
        $this->deferredScreenKeys = ['movements'];

        return $this->withoutVite()->actingAs($user)->withSession($session);
    }

    public function test_the_union_paginates_filters_and_isolates_tenants_on_mysql(): void
    {
        $jp = Tenant::query()->where('code', 'JP')->firstOrFail();
        $asset = $this->makeAsset();
        $from = $this->makeRoom();
        $to = $this->makeRoom();
        $reason = TransferReason::factory()->create(['tenant_id' => $this->sy->id]);
        $borrower = Borrower::factory()->create(['tenant_id' => $this->sy->id]);
        // 12.00 UTC = 19.00 WIB, tanggal 15 September 2026 di kedua zona.
        $base = Carbon::parse('2026-09-15 12:00:00', 'UTC');
        $transfers = [];
        $loans = [];
        $expected = [];

        foreach (range(1, 27) as $i) {
            $id = (string) Str::uuid7();
            $at = $base->copy()->subMinutes($i)->toDateTimeString();
            $expected[] = $id;

            if ($i % 2 === 0) {
                $transfers[] = [
                    'id' => $id, 'tenant_id' => $this->sy->id, 'asset_id' => $asset->id,
                    'from_location_id' => $from->id, 'to_location_id' => $to->id,
                    'master_transfer_reason_id' => $reason->id, 'kind' => 'permanen',
                    'during_audit_period' => false, 'is_cancellation' => false,
                    'created_by' => $this->admin->id, 'created_at' => $at,
                ];
            } else {
                $loans[] = [
                    'id' => $id, 'tenant_id' => $this->sy->id, 'asset_id' => $asset->id,
                    'borrower_id' => $borrower->id, 'loan_date' => '2026-10-01', 'planned_return_date' => '2026-10-05',
                    'actual_return_date' => '2026-10-04', 'returned_by_name' => 'Pak Budi',
                    'created_by' => $this->admin->id, 'returned_by' => $this->admin->id,
                    'created_at' => $at, 'updated_at' => $at,
                ];
            }
        }

        DB::table('asset_transfers')->insert($transfers);
        DB::table('asset_loans')->insert($loans);

        // Baris tenant lain di KEDUA bagian union, lebih baru dari semua baris SY.
        $jpMain = Location::factory()->create(['tenant_id' => $jp->id]);
        $jpFrom = Location::factory()->room($jpMain)->create();
        $jpTo = Location::factory()->room($jpMain)->create();
        $jpAsset = Asset::factory()->create(['tenant_id' => $jp->id]);
        AssetTransfer::factory()->create([
            'asset_id' => $jpAsset->id, 'from_location_id' => $jpFrom->id, 'to_location_id' => $jpTo->id,
            'master_transfer_reason_id' => TransferReason::factory()->create(['tenant_id' => $jp->id])->id,
            'created_at' => $base->copy()->addHour(),
        ]);
        AssetLoan::factory()->returned()->create(['asset_id' => $jpAsset->id, 'created_at' => $base->copy()->addHour()]);

        $first = $this->actingAsAdmin($this->sy)->getScreen(route('movements.index'))->assertOk()->viewData('page')['props']['movements'];
        $second = $this->actingAsAdmin($this->sy)->getScreen(route('movements.index', ['page' => 2]))->assertOk()->viewData('page')['props']['movements'];

        $this->assertSame(27, $first['total']);
        $this->assertCount(25, $first['data']);
        $this->assertCount(2, $second['data']);
        $this->assertSame($expected, array_merge(array_column($first['data'], 'id'), array_column($second['data'], 'id')));

        $onlyLoans = $this->actingAsAdmin($this->sy)->getScreen(route('movements.index', ['kind' => 'peminjaman']))->viewData('page')['props']['movements'];
        $this->assertSame(14, $onlyLoans['total']);
        $this->assertSame(['loan'], array_values(array_unique(array_column($onlyLoans['data'], 'type'))));

        $onlyTransfers = $this->actingAsAdmin($this->sy)->getScreen(route('movements.index', ['kind' => 'permanen']))->viewData('page')['props']['movements'];
        $this->assertSame(13, $onlyTransfers['total']);

        $inside = $this->actingAsAdmin($this->sy)->getScreen(route('movements.index', ['from' => '2026-09-15', 'to' => '2026-09-15']))->viewData('page')['props']['movements'];
        $this->assertSame(27, $inside['total']);

        $outside = $this->actingAsAdmin($this->sy)->getScreen(route('movements.index', ['from' => '2026-09-16']))->viewData('page')['props']['movements'];
        $this->assertSame(0, $outside['total']);

        // total() (union yang sama dengan paginate(), `getCountForPagination`) di MySQL: tanpa dan dengan
        // filter Bentuk, serta rentang tanggal; harus sama dengan `total` paginasi di atas.
        app(TenantContext::class)->set($this->sy);
        $query = app(MovementHistoryQuery::class);
        $this->assertSame(27, $query->total([]));
        $this->assertSame(14, $query->total(['kind' => 'peminjaman']));
        $this->assertSame(13, $query->total(['kind' => 'permanen']));
        $this->assertSame(27, $query->total(['from' => '2026-09-15', 'to' => '2026-09-15']));
        $this->assertSame(0, $query->total(['from' => '2026-09-16']));

        // Pengalihan halaman di luar jangkauan memakai total() itu: 27 baris -> halaman 3 ke halaman 2.
        $this->actingAsAdmin($this->sy)->get(route('movements.index', ['page' => 3]))
            ->assertRedirect(route('movements.index', ['page' => 2]));
        $this->actingAsAdmin($this->sy)->get(route('movements.index', ['page' => 2]))->assertOk();
    }

    public function test_the_overdue_comparison_works_on_a_real_date_column(): void
    {
        $jp = Tenant::query()->where('code', 'JP')->firstOrFail();
        $today = FiscalCalendar::today();

        $overdue = $this->openLoanFor($this->sy, $today->subDay()->toDateString());
        $dueToday = $this->openLoanFor($this->sy, $today->toDateString());
        $future = $this->openLoanFor($this->sy, $today->addDays(5)->toDateString());
        $foreign = $this->openLoanFor($jp, $today->subDays(3)->toDateString());

        $todayWib = FiscalCalendar::now()->format('Y-m-d');

        $this->assertSame([$overdue->id], AssetLoan::query()->overdue($todayWib)->pluck('id')->all());
        $this->assertEqualsCanonicalizing([$overdue->id, $dueToday->id, $future->id], AssetLoan::query()->open()->pluck('id')->all());

        $list = $this->actingAsAdmin($this->sy)->getScreen(route('loans.index', ['state' => 'overdue']), ['loans'])->assertOk()->viewData('page')['props'];
        $this->assertSame([$overdue->id], array_column($list['loans']['data'], 'id'));
        $this->assertSame(1, $list['overdue_count']);
        $this->assertNotContains($foreign->id, array_column($list['loans']['data'], 'id'));

        $assets = $this->actingAsAdmin($this->sy)->getScreen(route('assets.index', ['condition' => 'on_loan_overdue']))->assertOk()->viewData('page')['props']['assets'];
        $this->assertSame([$overdue->asset_id], array_column($assets['data'], 'id'));
        $this->assertTrue($assets['data'][0]['loan_overdue']);
    }

    private function openLoanFor(Tenant $tenant, string $plannedReturn): AssetLoan
    {
        $asset = Asset::factory()->create(['tenant_id' => $tenant->id]);
        $loan = AssetLoan::factory()->create(['asset_id' => $asset->id, 'loan_date' => '2026-01-01', 'planned_return_date' => $plannedReturn]);
        Asset::unlocking(['is_on_loan'], fn () => $asset->forceFill(['is_on_loan' => true])->save());

        return $loan;
    }
}
