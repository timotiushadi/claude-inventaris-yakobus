<?php

namespace Tests\Feature\Assets\ChildItems;

use App\Models\Asset;
use App\Models\AssetChildItem;
use App\Models\AssetChildItemHistory;
use App\Models\User;
use App\Support\Assets\ChildItems\ChildItemEditor;
use App\Support\Assets\ChildItems\ChildItemSettler;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\PreparesChildItemTests;
use Tests\TestCase;

/**
 * Checkpoint 4.5a -- prop Item Anak Tipe A di Detail Aset (SCR-C03): daftar
 * dengan tenggat aktif dan keadaannya (WIB), riwayat penuntasan dibatasi,
 * tanpa N+1, dan penanda wewenang.
 */
class AssetDetailChildItemsTest extends TestCase
{
    use PreparesChildItemTests, RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedChildItemWorld();
        $this->user = User::factory()->create();
        app(TenantContext::class)->set($this->tenant);
        $this->travelTo(Carbon::parse('2026-10-01 10:00:00', 'Asia/Jakarta'));
    }

    protected function tearDown(): void
    {
        $this->travelBack();

        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private function item(Asset $asset, array $definition = []): AssetChildItem
    {
        return app(ChildItemEditor::class)->create($asset, $this->definition($definition), $this->user);
    }

    public function test_an_asset_without_child_items_sends_empty_lists(): void
    {
        $this->actingAsRole('admin')->get(route('assets.show', $this->asset()))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('child_items_a', [])
            ->where('child_item_settlements', [])
            ->where('can.manage_child_items', true)
            ->where('child_items_locked_reason', null)
        );
    }

    public function test_the_list_carries_the_active_due_date_and_its_state(): void
    {
        $asset = $this->asset();
        $this->item($asset, ['name' => 'Lewat', 'due_date' => '2026-09-20']);
        $this->item($asset, ['name' => 'Mendekati', 'due_date' => '2026-10-15']);
        $this->item($asset, ['name' => 'Aman', 'due_date' => '2027-03-17']);
        $this->item($asset, ['name' => 'Hari ini', 'due_date' => '2026-10-01']);
        $inactive = $this->item($asset, ['name' => 'Nonaktif', 'due_date' => '2026-01-01']);
        $inactive->update(['is_active' => false]);

        $this->actingAsRole('admin')->get(route('assets.show', $asset))->assertInertia(fn (Assert $page) => $page
            ->has('child_items_a', 5)
            ->where('child_items_a', function ($items): bool {
                $by = collect($items)->keyBy('name');

                return $by['Lewat']['due_state'] === 'overdue' && $by['Lewat']['due_days'] === -11
                    && $by['Mendekati']['due_state'] === 'approaching' && $by['Mendekati']['due_days'] === 14
                    && $by['Aman']['due_state'] === 'normal'
                    && $by['Hari ini']['due_state'] === 'approaching' && $by['Hari ini']['due_days'] === 0
                    && $by['Nonaktif']['due_state'] === 'none' && $by['Nonaktif']['is_active'] === false
                    && $by['Lewat']['active_due_date'] === '2026-09-20'
                    && $by['Lewat']['can_edit_due_date'] === true;
            })
        );
    }

    public function test_after_a_settlement_the_active_due_date_is_the_next_one(): void
    {
        $asset = $this->asset();
        $item = $this->item($asset, ['name' => 'STNK', 'due_date' => '2026-03-17']);
        app(ChildItemSettler::class)->settle($item, ['period_due_date' => '2026-03-17', 'paid_date' => '2026-03-25', 'cost' => '100000', 'note' => 'Lunas'], $this->user);

        $this->actingAsRole('admin')->get(route('assets.show', $asset))->assertInertia(fn (Assert $page) => $page
            ->where('child_items_a.0.due_date', '2026-03-17')
            ->where('child_items_a.0.paid_date', '2026-03-25')
            ->where('child_items_a.0.next_due_date', '2027-03-17')
            ->where('child_items_a.0.active_due_date', '2027-03-17')
            ->where('child_items_a.0.can_edit_due_date', false)
            ->where('child_items_a.0.is_finished', false)
            ->where('child_items_a.0.interval_type', 'year')
            ->where('child_items_a.0.interval_basis', 'due')
            ->where('child_item_settlements.0.name', 'STNK')
            ->where('child_item_settlements.0.paid_date', '2026-03-25')
            ->where('child_item_settlements.0.period_due_date', '2026-03-17')
            ->where('child_item_settlements.0.cost', '100000.00')
            ->where('child_item_settlements.0.note', 'Lunas')
            ->where('child_item_settlements.0.created_by', $this->user->name)
        );
    }

    public function test_a_finished_once_item_has_no_active_due_date(): void
    {
        $asset = $this->asset();
        $item = $this->item($asset, ['interval_type' => 'once']);
        app(ChildItemSettler::class)->settle($item, ['period_due_date' => '2026-03-17', 'paid_date' => '2026-03-25'], $this->user);

        $this->actingAsRole('admin')->get(route('assets.show', $asset))->assertInertia(fn (Assert $page) => $page
            ->where('child_items_a.0.active_due_date', null)
            ->where('child_items_a.0.due_state', 'none')
            ->where('child_items_a.0.is_finished', true)
        );
    }

    public function test_only_items_and_settlements_of_this_asset_are_sent(): void
    {
        $asset = $this->asset();
        $mine = $this->item($asset, ['name' => 'Milik aset ini']);
        $this->item($this->asset(), ['name' => 'Aset lain']);
        $foreignAsset = $this->asset([], $this->other);
        AssetChildItem::factory()->typeA()->create(['asset_id' => $foreignAsset->id, 'tenant_id' => $this->other->id, 'name' => 'Tenant lain']);
        app(ChildItemSettler::class)->settle($mine, ['period_due_date' => '2026-03-17', 'paid_date' => '2026-03-25'], $this->user);

        $this->actingAsRole('admin')->get(route('assets.show', $asset))->assertInertia(fn (Assert $page) => $page
            ->has('child_items_a', 1)
            ->where('child_items_a.0.name', 'Milik aset ini')
            ->has('child_item_settlements', 1)
        );
    }

    public function test_the_settlement_history_is_limited_to_the_fifty_newest(): void
    {
        $asset = $this->asset();
        $item = $this->item($asset, ['name' => 'Harian', 'interval_type' => 'day', 'due_date' => '2026-01-01']);
        $rows = [];

        for ($i = 0; $i < 55; $i++) {
            $rows[] = AssetChildItemHistory::factory()->make([
                'asset_child_item_id' => $item->id,
                'asset_id' => $asset->id,
                'tenant_id' => $this->tenant->id,
                'created_by' => $this->user->id,
                'period_due_date' => Carbon::parse('2026-01-01')->addDays($i)->toDateString(),
                'created_at' => Carbon::parse('2026-06-01 08:00:00')->addMinutes($i),
            ])->getAttributes();
        }

        foreach ($rows as $index => $row) {
            DB::table('asset_child_item_histories')->insert([...$row, 'id' => (string) Str::uuid7(), 'type' => 'A', 'cost' => '1.00']);
        }

        $this->actingAsRole('admin')->get(route('assets.show', $asset))->assertInertia(fn (Assert $page) => $page
            ->has('child_item_settlements', 50)
            // terbaru di atas: baris ke-55 (menit ke-54) paling atas
            ->where('child_item_settlements.0.period_due_date', '2026-02-24')
        );
    }

    public function test_last_cost_is_the_latest_settlement_cost_of_each_item_or_null(): void
    {
        $asset = $this->asset();
        $settler = app(ChildItemSettler::class);
        $paid = $this->item($asset, ['name' => 'Dibayar', 'interval_type' => 'day']);
        $settler->settle($paid, ['period_due_date' => '2026-03-17', 'paid_date' => '2026-03-20', 'cost' => '100000'], $this->user);
        $this->travelTo(Carbon::parse('2026-10-01 11:00:00', 'Asia/Jakarta'));
        $settler->settle($paid->fresh(), ['period_due_date' => '2026-03-18', 'paid_date' => '2026-03-21', 'cost' => '125000.50'], $this->user);
        $this->item($asset, ['name' => 'Belum pernah']);
        $freeLatest = $this->item($asset, ['name' => 'Terbaru gratis', 'interval_type' => 'day']);
        $settler->settle($freeLatest, ['period_due_date' => '2026-03-17', 'paid_date' => '2026-03-20', 'cost' => '50000'], $this->user);
        $this->travelTo(Carbon::parse('2026-10-01 12:00:00', 'Asia/Jakarta'));
        $settler->settle($freeLatest->fresh(), ['period_due_date' => '2026-03-18', 'paid_date' => '2026-03-21'], $this->user);

        $this->actingAsRole('admin')->get(route('assets.show', $asset))->assertInertia(fn (Assert $page) => $page
            ->where('child_items_a', function ($items): bool {
                $by = collect($items)->keyBy('name');

                return $by['Dibayar']['last_cost'] === '125000.50'
                    && $by['Belum pernah']['last_cost'] === null
                    && $by['Terbaru gratis']['last_cost'] === null;
            })
        );
    }

    public function test_last_cost_stays_correct_beyond_the_fifty_row_history_limit(): void
    {
        $asset = $this->asset();
        $item = $this->item($asset, ['name' => 'Harian', 'interval_type' => 'day', 'due_date' => '2026-01-01']);

        for ($i = 0; $i < 55; $i++) {
            DB::table('asset_child_item_histories')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $this->tenant->id,
                'asset_child_item_id' => $item->id,
                'asset_id' => $asset->id,
                'type' => 'A',
                'period_due_date' => Carbon::parse('2026-01-01')->addDays($i)->toDateString(),
                'paid_date' => '2026-06-01',
                'next_due_date' => null,
                'cost' => sprintf('%d.00', $i + 1),
                'fiscal_year' => 2026,
                'created_by' => $this->user->id,
                'created_at' => Carbon::parse('2026-06-01 08:00:00')->addMinutes($i),
            ]);
        }

        $this->actingAsRole('admin')->get(route('assets.show', $asset))->assertInertia(fn (Assert $page) => $page
            ->has('child_item_settlements', 50)
            ->where('child_items_a.0.last_cost', '55.00')
        );
    }

    public function test_the_number_of_queries_does_not_grow_with_the_number_of_items_and_settlements(): void
    {
        $asset = $this->asset();
        $first = $this->item($asset, ['name' => 'Satu']);
        app(ChildItemSettler::class)->settle($first, ['period_due_date' => '2026-03-17', 'paid_date' => '2026-03-25'], $this->user);

        $this->actingAsRole('admin');
        // Permintaan pertama menghangatkan cache lintas-permintaan (kewenangan); yang diukur sesudahnya.
        $this->get(route('assets.show', $asset))->assertOk();
        DB::enableQueryLog();
        $this->get(route('assets.show', $asset))->assertOk();
        $few = count(DB::getQueryLog());
        DB::flushQueryLog();

        for ($i = 0; $i < 6; $i++) {
            $item = $this->item($asset, ['name' => "Tambahan {$i}"]);
            app(ChildItemSettler::class)->settle($item, ['period_due_date' => '2026-03-17', 'paid_date' => '2026-03-25'], $this->user);
        }

        DB::flushQueryLog();
        $this->get(route('assets.show', $asset))->assertOk();
        $many = count(DB::getQueryLog());

        $this->assertSame($few, $many, 'Jumlah query Detail Aset tidak boleh bertambah menurut jumlah Item Anak/riwayat.');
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
    public function test_all_roles_read_the_list_but_only_authorised_roles_may_manage(string $role, bool $manage): void
    {
        $asset = $this->asset();
        $this->item($asset);

        $this->actingAsRole($role)->get(route('assets.show', $asset))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('child_items_a', 1)
            ->where('can.manage_child_items', $manage)
        );
    }

    public function test_a_process_owned_asset_is_readable_and_flagged_locked_for_those_with_the_capability(): void
    {
        $asset = $this->asset();
        $this->item($asset);
        $asset->forceFill(['master_status_id' => $this->statusOf('DIHIBAHKAN')->id]);
        Asset::unlocking(['master_status_id'], fn () => $asset->save());

        $this->actingAsRole('admin')->get(route('assets.show', $asset))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('child_items_a', 1)
            ->where('can.manage_child_items', true)
            ->where('child_items_locked_reason', fn ($reason): bool => is_string($reason) && $reason !== '')
        );

        $this->actingAsRole('romo')->get(route('assets.show', $asset))->assertInertia(fn (Assert $page) => $page
            ->where('child_items_locked_reason', null)
        );
    }

    public function test_the_existing_props_keep_their_shape(): void
    {
        $this->actingAsRole('admin')->get(route('assets.show', $this->asset()))->assertInertia(fn (Assert $page) => $page
            ->has('asset')
            ->has('status_history')
            ->has('tabs')
            ->has('changeable_statuses')
            ->where('can.change_status', true)
            ->has('can.print_sticker')
            ->has('can.edit')
        );
    }
}
