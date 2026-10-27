<?php

namespace Tests\Feature\Maintenance;

use App\Models\Asset;
use App\Models\AssetMaintenanceSchedule;
use App\Models\MasterCategory;
use App\Models\Role;
use App\Support\Maintenance\MaintenanceSchedulePayload;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\PreparesChildItemTests;
use Tests\TestCase;

/**
 * Checkpoint 6.2a -- prop Jadwal Pemeliharaan di Detail Aset (SCR-C03): daftar putih
 * bentuk payload, petunjuk kategori dari Sub-kategori (BR-174), gerbang `maintenance.view`
 * dan `asset.manage`, isolasi antar tenant, dan jumlah query.
 */
class AssetDetailMaintenanceScheduleTest extends TestCase
{
    use PreparesChildItemTests, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedChildItemWorld();
        app(TenantContext::class)->set($this->tenant);
        $this->travelTo(Carbon::parse('2026-10-25 10:00:00', 'Asia/Jakarta'));
    }

    protected function tearDown(): void
    {
        $this->travelBack();

        parent::tearDown();
    }

    /**
     * @return array<string, mixed>
     */
    private function props(string $role, Asset $asset): array
    {
        $props = [];
        $this->actingAsRole($role)->get(route('assets.show', $asset))->assertOk()
            ->assertInertia(function (Assert $page) use (&$props): void {
                $props = $page->toArray()['props'];
            });

        return $props;
    }

    private function scheduleFor(Asset $asset, string $nextDue = '2026-11-30'): AssetMaintenanceSchedule
    {
        return AssetMaintenanceSchedule::factory()->create(['asset_id' => $asset->id, 'next_due_at' => $nextDue]);
    }

    // S22
    public function test_the_payload_is_exactly_the_whitelist(): void
    {
        $asset = $this->asset();
        $this->scheduleFor($asset);

        $props = $this->props('admin', $asset);

        $this->assertSame(
            ['is_active', 'interval_type', 'interval_value', 'interval_basis', 'last_maintained_at', 'next_due_at', 'due_state', 'days_remaining', 'days_overdue'],
            array_keys($props['maintenance_schedule']),
        );
        $this->assertSame(['category_needs_schedule'], array_keys($props['maintenance_schedule_hint']));
        $this->assertSame([
            'is_active' => true, 'interval_type' => 'month', 'interval_value' => 3, 'interval_basis' => 'due',
            'last_maintained_at' => null, 'next_due_at' => '2026-11-30',
            // 25 Okt 2026 -> 30 Nov 2026: bulan berikutnya, 36 hari lagi (penilai tunggal 6.4a).
            'due_state' => 'later', 'days_remaining' => 36, 'days_overdue' => null,
        ], $props['maintenance_schedule']);
        $this->assertNull($props['maintenance_schedule_locked_reason']);
    }

    public function test_an_asset_without_a_schedule_sends_null_with_a_hint(): void
    {
        $props = $this->props('admin', $this->asset());

        $this->assertNull($props['maintenance_schedule']);
        $this->assertSame(['category_needs_schedule' => false], $props['maintenance_schedule_hint']);
    }

    // S17
    public function test_the_detail_shows_only_the_schedule_of_its_own_asset_and_tenant(): void
    {
        $mine = $this->asset();
        $this->scheduleFor($mine, '2026-11-30');
        $theirs = $this->asset([], $this->other);
        app(TenantContext::class)->set($this->other);
        $this->scheduleFor($theirs, '2027-05-05');
        app(TenantContext::class)->set($this->tenant);

        $this->assertSame('2026-11-30', $this->props('admin', $mine)['maintenance_schedule']['next_due_at']);
        $this->actingAsRole('admin')->get(route('assets.show', $theirs))->assertNotFound();
    }

    // S23
    /**
     * @return array<string, array{0: ?bool, 1: ?bool, 2: bool}>
     */
    public static function categoryMarkers(): array
    {
        return [
            'sub true, induk false' => [true, false, true],
            'sub null, induk true' => [null, true, true],
            'sub false, induk true' => [false, true, false],
        ];
    }

    #[DataProvider('categoryMarkers')]
    public function test_the_category_hint_reads_the_subcategory_with_inheritance(?bool $sub, ?bool $parent, bool $expected): void
    {
        $asset = $this->asset();
        $asset->item->category->update(['needs_maintenance_schedule' => $sub]);
        MasterCategory::query()->whereKey($asset->item->category->parent_id)->update(['needs_maintenance_schedule' => $parent]);

        $this->assertSame(
            ['category_needs_schedule' => $expected],
            $this->props('admin', Asset::query()->findOrFail($asset->id))['maintenance_schedule_hint'],
        );
    }

    // S20
    /**
     * @return array<string, array{0: string, 1: bool, 2: bool}>
     */
    public static function roles(): array
    {
        return [
            'admin' => ['admin', true, true],
            'inventaris' => ['inventaris', true, true],
            'sarpras' => ['sarpras', true, true],
            'bendahara' => ['bendahara', true, false],
            'sekretariat' => ['sekretariat', true, false],
            'romo' => ['romo', true, false],
            'auditor' => ['auditor', false, false],
        ];
    }

    #[DataProvider('roles')]
    public function test_the_tab_the_payload_and_the_manage_flag_follow_the_capabilities(string $role, bool $sees, bool $manages): void
    {
        $asset = $this->asset();
        $this->scheduleFor($asset);

        $props = $this->props($role, $asset);

        $this->assertSame($sees, in_array('schedule', $props['tabs'], true));
        $this->assertSame($sees, $props['maintenance_schedule'] !== null);
        $this->assertSame($sees, $props['maintenance_schedule_hint'] !== null);
        $this->assertSame($manages, $props['can']['manage_maintenance_schedule']);
    }

    public function test_a_process_owned_asset_sends_the_locked_reason_only_to_those_who_manage(): void
    {
        $asset = $this->asset([], null, 'DIHAPUS');

        $this->assertSame(
            __('validation.custom.maintenance_schedule.asset_locked'),
            $this->props('admin', $asset)['maintenance_schedule_locked_reason'],
        );
        $this->assertNull($this->props('romo', $asset)['maintenance_schedule_locked_reason']);
    }

    // T10 (6.4a): keadaan jatuh tempo di payload dari penilai tunggal; aset berstatus milik proses = none.
    public function test_t10_the_payload_carries_the_due_state_from_the_single_judge_and_none_for_a_process_owned_asset(): void
    {
        // 15 Oktober 2026 10.00 WIB.
        $this->travelTo(Carbon::parse('2026-10-15 03:00:00', 'UTC'));
        $good = $this->asset();
        $removed = $this->asset(statusCode: 'DIHAPUS');
        $this->assertNotSame($good->id, $removed->id);
        $this->scheduleFor($good, '2026-10-14');
        $this->scheduleFor($removed, '2026-10-14');

        $goodPayload = $this->props('admin', $good)['maintenance_schedule'];
        $removedPayload = $this->props('admin', $removed)['maintenance_schedule'];

        $keys = ['is_active', 'interval_type', 'interval_value', 'interval_basis', 'last_maintained_at', 'next_due_at', 'due_state', 'days_remaining', 'days_overdue'];
        $this->assertSame($keys, array_keys($goodPayload));
        $this->assertSame($keys, array_keys($removedPayload));
        $this->assertSame(['overdue', null, 1], [$goodPayload['due_state'], $goodPayload['days_remaining'], $goodPayload['days_overdue']]);
        $this->assertSame(['none', null, null], [$removedPayload['due_state'], $removedPayload['days_remaining'], $removedPayload['days_overdue']]);
    }

    // S24: muatan jadwal menambah TEPAT 2 query tetap pada Detail Aset (31 -> 33 saat dibuat: relasi jadwal
    // dan Sub-kategori beserta induknya untuk petunjuk), sama ada atau tidaknya jadwal.
    public function test_a_schedule_adds_no_query_beyond_the_fixed_cost_of_the_payload(): void
    {
        $without = $this->asset();
        $with = $this->asset();
        $this->scheduleFor($with);
        $this->actingAsRole('admin');
        // Permintaan pertama menghangatkan cache lintas-permintaan; yang diukur sesudahnya.
        $this->get(route('assets.show', $without))->assertOk();

        DB::enableQueryLog();
        $this->get(route('assets.show', $without))->assertOk();
        $queriesWithout = count(DB::getQueryLog());
        DB::flushQueryLog();
        $this->get(route('assets.show', $with))->assertOk();
        $queriesWith = count(DB::getQueryLog());

        $this->assertSame($queriesWithout, $queriesWith, 'Jadwal dimuat lewat relasi hasOne yang sama baik ada maupun tidak.');
        DB::flushQueryLog();
    }

    // D2: biaya query payload itu sendiri, dikunci pada angka nyata (payload TIDAK boleh N+1 / menambah query diam-diam).
    public function test_the_payload_itself_costs_exactly_three_queries_on_an_asset_loaded_like_show(): void
    {
        $asset = $this->asset();
        $this->scheduleFor($asset);
        $user = $this->userWithRole($this->tenant, Role::query()->where('code', 'admin')->firstOrFail());
        $asset = Asset::query()->findOrFail($asset->id)->load(['item', 'status']);
        $payload = app(MaintenanceSchedulePayload::class);
        // Kewenangan dihangatkan lebih dulu (cache per permintaan); yang diukur hanya isi payload.
        $payload->for($user, $asset->replicate()->setRelations([])->forceFill(['id' => $asset->id]));

        $asset = Asset::query()->findOrFail($asset->id)->load(['item', 'status']);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $payload->for($user, $asset);
        $queries = collect(DB::getQueryLog())->pluck('query')->all();
        DB::disableQueryLog();

        // jadwal (hasOne) + Sub-kategori Jenis Barang + induknya (effectiveValues)
        $this->assertSame(3, count($queries), implode('
', $queries));
    }

    public function test_the_manage_flag_is_false_for_a_role_with_asset_manage_but_without_maintenance_view(): void
    {
        $this->roleWith('kustom-manage-saja', ['asset.view', 'asset.manage']);
        $this->roleWith('kustom-manage-dan-lihat', ['asset.view', 'asset.manage', 'maintenance.view']);

        $this->assertFalse($this->props('kustom-manage-saja', $this->asset())['can']['manage_maintenance_schedule']);
        $this->assertTrue($this->props('kustom-manage-dan-lihat', $this->asset())['can']['manage_maintenance_schedule']);
    }
}
