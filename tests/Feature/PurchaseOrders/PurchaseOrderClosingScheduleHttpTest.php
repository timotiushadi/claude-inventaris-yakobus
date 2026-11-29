<?php

namespace Tests\Feature\PurchaseOrders;

use App\Contracts\PurchaseOrders\ClosingScheduleAdvancer;
use App\Enums\PurchaseOrderStatus;
use App\Models\Asset;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsClosingSchedules;
use Tests\TestCase;

/**
 * Checkpoint 6.11e (tingkat A), SH1 sampai SH6 (SQLite): rute Unggah Konfirmasi dengan kotak "Perbarui jadwal aset PO ini" dan
 * payload `closing_schedules` di Detail PO. Hasil dibaca dari database dan disk fake.
 */
class PurchaseOrderClosingScheduleHttpTest extends TestCase
{
    use BuildsClosingSchedules, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpClosingSchedules();
    }

    protected function tearDown(): void
    {
        $this->tearDownPurchaseOrders();

        parent::tearDown();
    }

    /**
     * @return array{0: PurchaseOrder, 1: Asset}
     */
    private function world(): array
    {
        $asset = $this->poAsset();
        $this->scheduleFor($asset);

        return [$this->closingPo([$asset]), $asset];
    }

    /**
     * @param  array<string, mixed>  $extra
     * @param  array<string, string>  $headers
     */
    private function postScan(User $user, PurchaseOrder $order, array $extra, array $headers = ['Accept' => 'application/json']): TestResponse
    {
        $body = ['expected_revision' => DB::table('purchase_orders')->where('id', $order->id)->value('revision'), 'confirmation_scan' => $this->confirmationFile(), ...$extra];

        return $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $this->tenant->id])
            ->post(route('purchase-orders.confirmation.scan.store', $order), $body, $headers);
    }

    /**
     * @return array<string, mixed>
     */
    private function props(string $role, PurchaseOrder $order): array
    {
        $props = [];
        $this->actingAs($this->poUser($role))->withSession([TenantContext::SESSION_KEY => $this->tenant->id])
            ->get(route('purchase-orders.show', $order))->assertOk()
            ->assertInertia(function (Assert $page) use (&$props): void {
                $props = $page->toArray()['props'];
            });

        return $props;
    }

    public function test_sh1_admin_and_inventaris_update_the_schedules_and_sarpras_is_forbidden(): void
    {
        foreach (['admin', 'inventaris'] as $role) {
            [$order, $asset] = $this->world();

            $response = $this->postScan($this->poUser($role), $order, ['update_schedules' => '1', 'expected_schedules' => [$asset->id => '2026-12-10']], ['X-Inertia' => 'true']);

            $response->assertStatus(303)->assertSessionHas('inertia.flash_data.toast.message', __('ui.purchase_order.flash.closed_with_schedules'));
            $this->assertSame(['2026-11-20', '2027-01-10', true], $this->dates($asset), $role);
            $this->assertSame('ditutup', $this->orderStatus($order), $role);
        }

        [$order, $asset] = $this->world();
        $this->postScan($this->poUser('sarpras'), $order, ['update_schedules' => '1', 'expected_schedules' => [$asset->id => '2026-12-10']])->assertForbidden();
        $this->assertSame(['2026-11-10', '2026-12-10', true], $this->dates($asset));
        $this->assertSame('selesai', $this->orderStatus($order));
    }

    public function test_sh1_a_ticked_close_with_nothing_to_advance_keeps_the_plain_toast(): void
    {
        $order = $this->closingPo([$this->poAsset()]);

        $this->postScan($this->poUser(), $order, ['update_schedules' => '1'], ['X-Inertia' => 'true'])
            ->assertStatus(303)->assertSessionHas('inertia.flash_data.toast.message', __('ui.purchase_order.flash.closed'));
        $this->assertSame('ditutup', $this->orderStatus($order));
    }

    public function test_sh2_a_changed_schedule_is_a_conflict_and_leaves_no_file(): void
    {
        [$order, $asset] = $this->world();
        $user = $this->poUser('inventaris');
        $stale = ['update_schedules' => '1', 'expected_schedules' => [$asset->id => '2026-11-30']];

        $this->postScan($user, $order, $stale, ['X-Inertia' => 'true'])
            ->assertStatus(302)->assertSessionHas('inertia.flash_data.toast.message', __('ui.purchase_order.flash.schedule_changed'));
        $this->assertSame('info', session('inertia.flash_data.toast.type'));
        $this->assertSame([], $this->storedPoFiles());

        $json = $this->postScan($user, $order, $stale)->assertConflict();
        $this->assertSame('schedule_changed', $json->json('reason'));
        $this->assertSame(__('ui.purchase_order.flash.schedule_changed'), $json->json('message'));
        $this->assertSame([], $this->storedPoFiles());
        $this->assertSame('selesai', $this->orderStatus($order));
        $this->assertSame(['2026-11-10', '2026-12-10', true], $this->dates($asset));
    }

    public function test_sh3_every_malformed_map_is_answered_on_the_single_schedules_key(): void
    {
        [$order, $asset] = $this->world();
        $user = $this->poUser('inventaris');
        $tooMany = [];

        for ($i = 0; $i < 101; $i++) {
            $tooMany[(string) Str::uuid()] = '2026-12-10';
        }

        $cases = [
            'bukan larik' => 'bukan-larik',
            'string kosong' => '',
            'kunci bukan UUID' => ['x' => '2026-12-10'],
            'tanggal salah' => [$asset->id => '2026-02-30'],
            'terlalu banyak' => $tooMany,
        ];

        foreach ($cases as $label => $map) {
            $response = $this->postScan($user, $order, ['update_schedules' => '1', 'expected_schedules' => $map])->assertUnprocessable();
            $this->assertSame(['schedules'], array_keys($response->json('errors')), $label);
            $this->assertSame(__('validation.custom.purchase_order.schedules_invalid'), $response->json('errors.schedules.0'), $label);
        }

        $this->postScan($user, $order, ['update_schedules' => '1', 'expected_schedules' => 'x'], ['X-Inertia' => 'true'])->assertStatus(302)->assertSessionHasErrors('schedules');
        $bad = $this->postScan($user, $order, ['update_schedules' => 'abc'])->assertUnprocessable();
        $this->assertSame(['update_schedules'], array_keys($bad->json('errors')));
        $this->assertSame('selesai', $this->orderStatus($order));
        $this->assertSame([], $this->storedPoFiles());
    }

    public function test_sh4_the_payload_has_exactly_these_keys_for_the_uploader(): void
    {
        $a1 = $this->poAsset();
        $a2 = $this->poAsset();
        $this->scheduleFor($a1);
        $order = $this->closingPo([$a1, $a2]);

        foreach (['admin', 'inventaris'] as $role) {
            $payload = $this->props($role, $order)['closing_schedules'];

            $this->assertSame(['items', 'advance_count'], array_keys($payload), $role);
            $this->assertSame(1, $payload['advance_count'], $role);
            $expected = collect([$a1, $a2])->sortBy('asset_number', SORT_STRING)->values()->map(fn (Asset $asset): array => [
                'asset_id' => $asset->id,
                'asset_number' => $asset->asset_number,
                'name' => $asset->item->name,
                'next_due_at' => $asset->is($a1) ? '2026-12-10' : null,
                'outcome' => $asset->is($a1) ? 'advance' : 'skip',
                'skip_reason' => $asset->is($a1) ? null : 'no_active_schedule',
            ])->all();
            $this->assertSame($expected, $payload['items'], $role);
        }
    }

    public function test_sh4_everyone_else_gets_null_without_reading_schedules(): void
    {
        $asset = $this->poAsset();
        $this->scheduleFor($asset);
        $issued = $this->closingPo([$asset]);
        $unissued = $this->closingPo([$this->poAsset()], issueConfirmation: false);
        $inProgress = $this->makeActivePo([$this->poAsset()], PurchaseOrderStatus::DalamPengerjaan);
        $reads = [];
        DB::listen(function ($query) use (&$reads): void {
            // Bentuk baca penyusun payload: jadwal, dan baris kerja dengan daftar kolom milik advancer (tab Crosscheck membaca lain).
            if (str_contains($query->sql, 'asset_maintenance_schedules') || str_starts_with($query->sql, 'select "id", "asset_id", "finished_at", "is_unrepairable" from "vendor_work_items"')) {
                $reads[] = $query->sql;
            }
        });

        foreach ([['romo', $issued], ['bendahara', $issued], ['sarpras', $issued], ['inventaris', $unissued], ['inventaris', $inProgress]] as [$role, $order]) {
            $props = $this->props($role, $order);
            $this->assertNull($props['closing_schedules'], "{$role} {$props['purchase_order']['status']}");
        }

        $this->assertSame([], $reads);
        // Kontrol positif: bagi pengunggah kedua bacaan itu memang terjadi.
        $this->props('inventaris', $issued);
        $this->assertCount(2, $reads);
    }

    public function test_sh4_the_candidate_queries_do_not_grow_with_the_number_of_assets(): void
    {
        $count = function (int $size): int {
            $assets = array_map(fn (): Asset => $this->poAsset(), range(1, $size));

            foreach ($assets as $asset) {
                $this->scheduleFor($asset);
            }

            $order = $this->closingPo($assets);
            $loaded = Asset::query()->whereIn('id', array_map(fn (Asset $asset): string => $asset->id, $assets))->get()->all();
            $queries = 0;
            $recording = true;
            DB::listen(function () use (&$queries, &$recording): void {
                $queries += $recording ? 1 : 0;
            });
            $candidates = app(ClosingScheduleAdvancer::class)->candidates($order, $loaded);
            $recording = false;
            $this->assertCount($size, $candidates);

            return $queries;
        };

        $this->assertSame([3, 3], [$count(1), $count(3)]);
    }

    public function test_sh5_a_map_without_the_tick_is_ignored(): void
    {
        foreach (['tanpa kunci' => [], 'update_schedules 0' => ['update_schedules' => '0']] as $label => $flag) {
            [$order, $asset] = $this->world();
            $before = $this->scheduleRow($asset);

            $this->postScan($this->poUser(), $order, [...$flag, 'expected_schedules' => [$asset->id => '2026-12-10']], ['X-Inertia' => 'true'])
                ->assertStatus(303)->assertSessionHas('inertia.flash_data.toast.message', __('ui.purchase_order.flash.closed'));

            $this->assertSame('ditutup', $this->orderStatus($order), $label);
            $this->assertSame($before, $this->scheduleRow($asset), $label);
        }
    }
}
