<?php

namespace Tests\Feature\Assets\ChildItems;

use App\Models\Asset;
use App\Models\AssetChildItem;
use App\Models\AssetChildItemHistory;
use App\Models\MasterStatus;
use App\Models\MasterUnit;
use App\Models\User;
use App\Support\Assets\ChildItems\ChildItemStatusChanger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\PreparesChildItemTests;
use Tests\TestCase;

/**
 * Checkpoint 4.5b -- prop komponen (Item Anak Tipe B) di Detail Aset
 * (SCR-C03): daftar, riwayat status dibatasi 50, hitungan per biji, pilihan
 * formulir hanya bagi yang berwenang dan aset tidak terkunci, dan tanpa N+1.
 */
class AssetDetailComponentsTest extends TestCase
{
    use PreparesChildItemTests, RefreshDatabase;

    private User $user;

    private MasterUnit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedChildItemWorld();
        $this->user = User::factory()->create();
        $this->unit = MasterUnit::factory()->create(['name' => 'Buah']);
        app(TenantContext::class)->set($this->tenant);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function part(Asset $asset, string $name, int $quantity = 1, string $statusCode = 'BAIK', ?MasterUnit $unit = null): AssetChildItem
    {
        return AssetChildItem::factory()->typeB()->create([
            'asset_id' => $asset->id,
            'name' => $name,
            'quantity' => $quantity,
            'master_unit_id' => ($unit ?? $this->unit)->id,
            'master_status_id' => $this->statusOf($statusCode)->id,
        ]);
    }

    public function test_an_asset_without_components_sends_empty_lists_and_the_own_piece(): void
    {
        $asset = $this->asset(['unit_type' => Asset::UNIT_BENDA_SENDIRI]);

        $this->actingAsRole('admin')->get(route('assets.show', $asset))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('child_items_b', [])
            ->where('child_item_status_history', [])
            ->where('piece_count', ['unit_type' => 'benda_sendiri', 'counted_parent' => true, 'pieces' => 1])
        );
    }

    public function test_the_list_carries_unit_status_and_the_process_owned_marker(): void
    {
        $asset = $this->asset(['unit_type' => Asset::UNIT_WADAH_SET]);
        $meter = MasterUnit::factory()->create(['name' => 'Meter']);
        $kursi = $this->part($asset, 'Kursi Bar', 2);
        $alas = $this->part($asset, 'Alas Meja', 3, 'HILANG', $meter);
        AssetChildItem::factory()->typeA()->create(['asset_id' => $asset->id, 'name' => 'KIR']);

        $this->actingAsRole('admin')->get(route('assets.show', $asset))->assertInertia(fn (Assert $page) => $page
            ->has('child_items_b', 2)
            ->where('child_items_b.0.id', $alas->id)
            ->where('child_items_b.0.name', 'Alas Meja')
            ->where('child_items_b.0.quantity', 3)
            ->where('child_items_b.0.unit', ['id' => $meter->id, 'name' => 'Meter'])
            ->where('child_items_b.0.status', [
                'id' => $this->statusOf('HILANG')->id,
                'name' => 'Hilang',
                'dihitung_aset_aktif' => true,
                'wajib_diaudit' => true,
                'mengunci_transaksi' => true,
            ])
            ->where('child_items_b.0.is_status_owned_by_process', true)
            ->where('child_items_b.1.id', $kursi->id)
            ->where('child_items_b.1.is_status_owned_by_process', false)
            ->where('child_items_b.1.status.name', 'Baik')
            ->has('child_items_a', 1)
            ->missing('child_items_b.0.cost')
            ->missing('child_items_b.0.purchase_price')
            ->missing('child_items_b.0.book_value_accounting')
        );
    }

    public function test_the_piece_count_follows_the_asset_and_its_counted_components(): void
    {
        $asset = $this->asset(['unit_type' => Asset::UNIT_BENDA_SENDIRI]);
        $this->part($asset, 'Ban Serep', 2);
        $this->part($asset, 'Karpet', 4, 'DIHAPUS');

        $this->actingAsRole('admin')->get(route('assets.show', $asset))->assertInertia(fn (Assert $page) => $page
            ->where('piece_count', ['unit_type' => 'benda_sendiri', 'counted_parent' => true, 'pieces' => 3])
        );
    }

    public function test_a_container_counts_only_its_components_and_an_uncounted_parent_counts_zero(): void
    {
        $set = $this->asset(['unit_type' => Asset::UNIT_WADAH_SET]);
        $this->part($set, 'Kursi', 2);
        $this->part($set, 'Meja', 1);
        $gone = $this->asset(['unit_type' => Asset::UNIT_BENDA_SENDIRI], null, 'DIHAPUS');
        $this->part($gone, 'Ban', 5);

        $this->actingAsRole('admin');
        $this->get(route('assets.show', $set))->assertInertia(fn (Assert $page) => $page
            ->where('piece_count', ['unit_type' => 'wadah_set', 'counted_parent' => true, 'pieces' => 3])
        );
        $this->get(route('assets.show', $gone))->assertInertia(fn (Assert $page) => $page
            ->where('piece_count', ['unit_type' => 'benda_sendiri', 'counted_parent' => false, 'pieces' => 0])
        );
    }

    public function test_the_status_history_lists_only_type_b_rows_with_their_fields(): void
    {
        $asset = $this->asset();
        $item = $this->part($asset, 'Kursi Bar', 2);
        Carbon::setTestNow(Carbon::parse('2026-10-03 03:00:00', 'UTC'));
        app(ChildItemStatusChanger::class)->changeManually($item, $this->statusOf('RUSAK_RINGAN'), $this->user, 'Patah kaki', $item->master_status_id);
        AssetChildItemHistory::factory()->typeA()->create(['asset_child_item_id' => AssetChildItem::factory()->typeA()->create(['asset_id' => $asset->id])->id]);

        $this->actingAsRole('admin')->get(route('assets.show', $asset))->assertInertia(fn (Assert $page) => $page
            ->has('child_item_status_history', 1)
            ->where('child_item_status_history.0.child_item_id', $item->id)
            ->where('child_item_status_history.0.name', 'Kursi Bar')
            ->where('child_item_status_history.0.from_status', 'Baik')
            ->where('child_item_status_history.0.to_status', 'Rusak Ringan')
            ->where('child_item_status_history.0.note', 'Patah kaki')
            ->where('child_item_status_history.0.source', 'manual')
            ->where('child_item_status_history.0.created_by', $this->user->name)
            ->where('child_item_status_history.0.created_at', '2026-10-03T03:00:00+00:00')
            ->has('child_item_status_history.0.id')
            ->has('child_items_a', 1)
            ->where('child_item_settlements', fn ($rows): bool => count($rows) === 1)
        );
    }

    public function test_the_status_history_is_limited_to_the_fifty_newest(): void
    {
        $asset = $this->asset();
        $item = $this->part($asset, 'Kursi Bar');
        $baik = $this->statusOf('BAIK');
        $rusak = $this->statusOf('RUSAK_RINGAN');

        // Waktu menurun menurut urutan sisip: urutan "terbaru" harus mengikuti waktu, bukan id (uuid7 naik).
        for ($i = 0; $i < 55; $i++) {
            $history = new AssetChildItemHistory([
                'asset_child_item_id' => $item->id,
                'asset_id' => $asset->id,
                'type' => 'B',
                'from_status_id' => $baik->id,
                'to_status_id' => $rusak->id,
                'source_type' => 'manual',
                'note' => "Catatan {$i}",
                'fiscal_year' => 2026,
                'created_by' => $this->user->id,
            ]);
            $history->forceFill(['created_at' => Carbon::parse('2026-06-01 08:00:00')->subMinutes($i)])->save();
        }

        $this->actingAsRole('admin')->get(route('assets.show', $asset))->assertInertia(fn (Assert $page) => $page
            ->has('child_item_status_history', 50)
            ->where('child_item_status_history.0.note', 'Catatan 0')
            ->where('child_item_status_history.49.note', 'Catatan 49')
        );
    }

    public function test_a_component_row_without_unit_or_status_does_not_break_the_detail(): void
    {
        $asset = $this->asset();
        $item = $this->part($asset, 'Rusak Data');
        DB::table('asset_child_items')->where('id', $item->id)->update(['master_unit_id' => null, 'master_status_id' => null]);

        $this->actingAsRole('admin')->get(route('assets.show', $asset))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('child_items_b.0.unit', null)
            ->where('child_items_b.0.status', null)
            ->where('child_items_b.0.is_status_owned_by_process', false)
            ->where('piece_count.pieces', 1)
        );
    }

    public function test_the_form_options_hold_only_selectable_units_and_statuses(): void
    {
        $asset = $this->asset();
        MasterUnit::factory()->create(['name' => 'Aktif Dua']);
        MasterUnit::factory()->create(['name' => 'Nonaktif', 'is_active' => false]);
        $dibuang = MasterUnit::factory()->create(['name' => 'Dibuang']);
        $dibuang->discard();
        MasterStatus::factory()->create(['name' => 'Status Tambahan', 'mengunci_transaksi' => true]);
        MasterStatus::factory()->create(['name' => 'Status Nonaktif', 'is_active' => false]);

        $this->actingAsRole('admin')->get(route('assets.show', $asset))->assertInertia(fn (Assert $page) => $page
            ->where('child_item_b_options.units', function ($units): bool {
                $names = collect($units)->pluck('name')->all();

                return in_array('Aktif Dua', $names, true) && in_array('Buah', $names, true)
                    && ! array_intersect($names, ['Nonaktif', 'Dibuang'])
                    && $names === collect($names)->sort()->values()->all();
            })
            ->where('child_item_b_options.statuses', function ($statuses): bool {
                $names = collect($statuses)->pluck('name')->all();

                return in_array('Baik', $names, true) && in_array('Status Tambahan', $names, true)
                    && ! array_intersect($names, ['Hilang', 'Dalam Proses Penghapusan', 'Dihapus', 'Dihibahkan', 'Nonaktif (Diganti)', 'Status Nonaktif']);
            })
            ->where('child_item_b_options.statuses.0.mengunci_transaksi', fn ($value): bool => is_bool($value))
            ->where('child_item_b_options.default_status_id', $this->statusOf('BAIK')->id)
        );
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
    public function test_options_and_the_capability_flag_follow_the_role_but_the_list_is_visible_to_all(string $role, bool $manages): void
    {
        $asset = $this->asset();
        $this->part($asset, 'Kursi Bar');

        $this->actingAsRole($role)->get(route('assets.show', $asset))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('child_items_b', 1)
            ->has('child_item_status_history')
            ->has('piece_count')
            ->where('can.manage_child_items', $manages)
            ->where('child_item_b_options', fn ($options): bool => $manages ? $options !== null : $options === null)
        );
    }

    public function test_options_are_withheld_while_the_asset_is_locked_but_the_list_stays(): void
    {
        $asset = $this->asset([], null, 'DIHIBAHKAN');
        $this->part($asset, 'Kursi Bar');

        $this->actingAsRole('admin')->get(route('assets.show', $asset))->assertInertia(fn (Assert $page) => $page
            ->where('child_item_b_options', null)
            ->has('child_items_b', 1)
            ->where('child_items_locked_reason', __('validation.custom.child_item.asset_locked'))
            ->where('can.manage_child_items', true)
        );
    }

    public function test_existing_props_keep_their_shape(): void
    {
        $asset = $this->asset();

        $this->actingAsRole('admin')->get(route('assets.show', $asset))->assertInertia(fn (Assert $page) => $page
            ->has('asset.status.name')
            ->has('status_history')
            ->has('tabs')
            ->has('changeable_statuses')
            ->has('child_items_a')
            ->has('child_item_settlements')
            ->has('child_items_locked_reason')
            ->has('can.change_status')
            ->has('can.edit')
        );
    }

    public function test_the_number_of_queries_does_not_grow_with_components_and_history(): void
    {
        $asset = $this->asset(['unit_type' => Asset::UNIT_WADAH_SET]);
        $first = $this->part($asset, 'Satu');
        app(ChildItemStatusChanger::class)->changeManually($first, $this->statusOf('RUSAK_RINGAN'), $this->user, 'Uji', $first->master_status_id);

        $this->actingAsRole('admin');
        // Permintaan pertama menghangatkan cache lintas-permintaan (kewenangan); yang diukur sesudahnya.
        $this->get(route('assets.show', $asset))->assertOk();
        DB::enableQueryLog();
        $this->get(route('assets.show', $asset))->assertOk();
        $few = count(DB::getQueryLog());
        DB::flushQueryLog();

        $unit = MasterUnit::factory()->create();
        for ($i = 0; $i < 6; $i++) {
            $item = $this->part($asset, "Tambahan {$i}", 2, 'BAIK', $unit);
            app(ChildItemStatusChanger::class)->changeManually($item, $this->statusOf('RUSAK_BERAT'), $this->user, 'Uji', $item->master_status_id);
        }

        DB::flushQueryLog();
        $this->get(route('assets.show', $asset))->assertOk();
        $many = count(DB::getQueryLog());

        $this->assertSame($few, $many, 'Jumlah query Detail Aset tidak boleh bertambah menurut jumlah komponen/riwayat.');
    }

    public function test_an_asset_of_another_tenant_is_404(): void
    {
        $this->actingAsRole('admin')->get(route('assets.show', $this->asset([], $this->other)))->assertNotFound();
    }
}
