<?php

namespace Tests\Feature\Movements;

use App\Contracts\Assets\AssetTransactionConditions;
use App\Exceptions\AssetTransferException;
use App\Models\Asset;
use App\Models\AssetTransfer;
use App\Models\Location;
use App\Models\MasterStatus;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\TransferReason;
use App\Support\Assets\AssetMover;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\MasterStatusSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TenantSeeder;
use Illuminate\Database\DeadlockException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsTenantRoles;
use Tests\Concerns\CapturesLogRecords;
use Tests\TestCase;

/**
 * Checkpoint 5.3 (tahap A) -- SCR-F03 Pemindahan Massal lewat HTTP: wewenang `asset.move` per
 * role, bentuk props `create` dan flash hasil, 422 untuk bentuk salah, perlakuan kegagalan proses,
 * dan kesepakatan petunjuk `blocked_reason` dengan penolakan `moveMany`.
 *
 * GET dibaca dari halaman Inertia sungguhan (`movements/bulk`) lewat `viewData('page')`.
 */
class BulkTransferHttpTest extends TestCase
{
    use BuildsTenantRoles, CapturesLogRecords, RefreshDatabase;

    private Tenant $tenant;

    private Tenant $other;

    /** @var array<string, mixed>|null */
    private ?array $shared = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([TenantSeeder::class, RoleSeeder::class, PermissionSeeder::class, RolePermissionSeeder::class, MasterStatusSeeder::class]);
        $this->tenant = Tenant::query()->where('code', 'SY')->firstOrFail();
        $this->other = Tenant::query()->where('code', 'JP')->firstOrFail();
        app(TenantContext::class)->set($this->tenant);
    }

    private function actingAsRole(string $roleCode): static
    {
        $user = $this->userWithRole($this->tenant, Role::query()->where('code', $roleCode)->firstOrFail());

        return $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $this->tenant->id]);
    }

    /**
     * @param  list<string>  $ids
     */
    private function openCreate(string $role, array $ids = []): TestResponse
    {
        return $this->actingAsRole($role)->get(route('movements.bulk.create', $ids === [] ? [] : ['ids' => $ids]));
    }

    /**
     * @return array<string, mixed>
     */
    private function propsOf(TestResponse $response): array
    {
        return $response->viewData('page')['props'];
    }

    private function room(): Location
    {
        return Location::factory()->room(Location::factory()->create(['tenant_id' => $this->tenant->id]))->create();
    }

    /**
     * Kategori, Jenis Barang, Divisi, dan Ruangan asal dipakai bersama: kode Lokasi Utama dari faker
     * unik hanya punya 10 nilai, jadi puluhan aset tidak boleh membuat puluhan lokasi.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function asset(array $overrides = [], string $statusCode = 'BAIK'): Asset
    {
        $this->shared ??= (function (): array {
            $template = Asset::factory()->create(['tenant_id' => $this->tenant->id, 'master_status_id' => MasterStatus::query()->where('code', 'BAIK')->firstOrFail()->id]);

            return $template->only(['master_category_id', 'master_item_id', 'division_id', 'location_id']);
        })();

        return Asset::factory()->create([
            'tenant_id' => $this->tenant->id,
            ...$this->shared,
            'master_status_id' => MasterStatus::query()->where('code', $statusCode)->firstOrFail()->id,
            ...$overrides,
        ]);
    }

    /**
     * @return list<Asset>
     */
    private function assets(int $count): array
    {
        return array_map(fn (): Asset => $this->asset(), range(1, $count));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array{asset_id: string, to_location_id: string, master_transfer_reason_id: string, expected_location_id: string}
     */
    private function item(Asset $asset, Location $to, TransferReason $reason, array $overrides = []): array
    {
        return [
            'asset_id' => $asset->id,
            'to_location_id' => $to->id,
            'master_transfer_reason_id' => $reason->id,
            'expected_location_id' => $asset->location_id,
            ...$overrides,
        ];
    }

    private function reason(): TransferReason
    {
        return TransferReason::factory()->create(['tenant_id' => $this->tenant->id]);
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
    public function test_only_roles_with_the_move_capability_may_open_and_submit(string $role, bool $allowed): void
    {
        $asset = $this->asset();
        $payload = ['items' => [$this->item($asset, $this->room(), $this->reason())]];

        $get = $this->openCreate($role, [$asset->id]);
        $post = $this->actingAsRole($role)->post(route('movements.bulk.store'), $payload);

        if ($allowed) {
            $get->assertOk();
            $post->assertStatus(303);
            $this->assertSame(1, AssetTransfer::query()->count());
        } else {
            $get->assertForbidden();
            $post->assertForbidden();
            $this->assertSame(0, AssetTransfer::query()->count());
        }
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get(route('movements.bulk.create'))->assertRedirect(route('login'));
        $this->post(route('movements.bulk.store'), ['items' => []])->assertRedirect(route('login'));
    }

    public function test_create_props_follow_the_order_of_the_ids_and_split_off_unavailable_ones(): void
    {
        $a = $this->assets(3);
        $foreign = Asset::factory()->create(['tenant_id' => $this->other->id, 'master_status_id' => MasterStatus::query()->where('code', 'BAIK')->firstOrFail()->id]);
        $random = strtolower((string) Str::uuid7());
        $ids = [$a[2]->id, $foreign->id, $a[0]->id, $random, $a[1]->id, strtoupper($a[2]->id)];

        $response = $this->openCreate('admin', $ids)->assertOk();
        $props = $this->propsOf($response);

        $this->assertSame('movements/bulk', $response->viewData('page')['component']);
        $this->assertSame([$a[2]->id, $a[0]->id, $a[1]->id], array_column($props['rows'], 'id'));
        $this->assertSame([$foreign->id, $random], $props['unavailable_ids']);
        $this->assertEqualsCanonicalizing(['id', 'asset_number', 'name', 'photo_url', 'location_id', 'location_label', 'blocked_reason'], array_keys($props['rows'][0]));
        $this->assertSame($a[2]->asset_number, $props['rows'][0]['asset_number']);
        $this->assertSame($a[2]->location_id, $props['rows'][0]['location_id']);
        $this->assertSame($a[2]->item->name, $props['rows'][0]['name']);
        $this->assertNull($props['rows'][0]['photo_url']);
        $this->assertNull($props['rows'][0]['blocked_reason']);
        $this->assertFalse($props['truncated']);
        $this->assertSame(100, $props['max_assets']);
        $this->assertNotEmpty($props['options']['rooms']);
        $this->assertArrayHasKey('reasons', $props['options']);
        $this->assertSame(['scan' => true, 'view_history' => true], $props['can']);
    }

    public function test_more_than_a_hundred_ids_are_truncated_not_rejected(): void
    {
        $ids = array_map(fn (): string => strtolower((string) Str::uuid7()), range(1, 101));

        $props = $this->propsOf($this->openCreate('admin', $ids)->assertOk());

        $this->assertTrue($props['truncated']);
        $this->assertCount(100, $props['unavailable_ids']);
        $this->assertSame([], $props['rows']);
    }

    public function test_without_ids_the_page_opens_empty(): void
    {
        $props = $this->propsOf($this->openCreate('admin')->assertOk());

        $this->assertSame([], $props['rows']);
        $this->assertSame([], $props['unavailable_ids']);
        $this->assertFalse($props['truncated']);
    }

    public function test_ids_that_are_not_uuids_are_dropped_silently_and_never_echoed(): void
    {
        $asset = $this->asset();
        $hostile = '<script>alert(1)</script>';
        $ids = [$hostile, 'bukan-uuid', str_repeat('a', 5000), $asset->id, 123];

        $props = $this->propsOf($this->openCreate('admin', $ids)->assertOk());

        $this->assertSame([$asset->id], array_column($props['rows'], 'id'));
        $this->assertSame([], $props['unavailable_ids']);
        $this->assertFalse($props['truncated']);

        // Id bukan-UUID tidak menggeser hitungan batas: 100 UUID sah + sampah tidak dianggap terpotong.
        $valid = array_map(fn (): string => strtolower((string) Str::uuid7()), range(1, 100));
        $props = $this->propsOf($this->openCreate('admin', [...$valid, 'sampah', 'sampah-lagi'])->assertOk());

        $this->assertFalse($props['truncated']);
        $this->assertCount(100, $props['unavailable_ids']);
    }

    public function test_the_query_count_of_create_does_not_grow_with_the_number_of_assets(): void
    {
        $many = $this->assets(50);
        $few = array_slice($many, 0, 5);

        $count = function (array $assets): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->openCreate('admin', array_map(fn (Asset $asset): string => $asset->id, $assets))->assertOk();
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $queries;
        };

        $this->assertSame($count($few), $count($many));
    }

    public function test_the_store_flash_has_the_agreed_shape(): void
    {
        $a = $this->assets(3);
        usort($a, fn (Asset $x, Asset $y): int => strcmp($x->id, $y->id));
        Asset::unlocking(['is_on_loan'], fn () => $a[1]->forceFill(['is_on_loan' => true])->save());
        $to = $this->room();
        $reason = $this->reason();
        $random = strtolower((string) Str::uuid7());

        $this->actingAsRole('inventaris')
            ->post(route('movements.bulk.store'), ['items' => [
                $this->item($a[0], $to, $reason),
                $this->item($a[1], $to, $reason),
                $this->item($a[2], $to, $reason),
                $this->item($a[0], $to, $reason, ['asset_id' => $random]),
            ]])
            ->assertStatus(303)
            ->assertRedirect(route('movements.bulk.create'))
            ->assertSessionHas('inertia.flash_data.toast.type', 'info')
            ->assertSessionHas('inertia.flash_data.toast.message', __('ui.movement_bulk.flash.partial', ['moved' => 2, 'rejected' => 2]));

        $flash = session('inertia.flash_data.bulk_transfer_result');
        $batchId = AssetTransfer::query()->first()->transfer_batch_id;

        $this->assertSame($batchId, $flash['batch_id']);
        $this->assertSame(
            [
                ['asset_id' => $a[0]->id, 'asset_number' => $a[0]->asset_number, 'name' => $a[0]->item->name, 'to_room' => "{$to->room_number} · {$to->name}"],
                ['asset_id' => $a[2]->id, 'asset_number' => $a[2]->asset_number, 'name' => $a[2]->item->name, 'to_room' => "{$to->room_number} · {$to->name}"],
            ],
            $flash['moved'],
        );

        $rejected = collect($flash['rejected'])->keyBy('asset_id');
        $this->assertCount(2, $rejected);
        $this->assertSame(
            ['asset_id' => $a[1]->id, 'asset_number' => $a[1]->asset_number, 'name' => $a[1]->item->name, 'reason' => 'on_loan', 'message' => AssetTransferException::messageFor('on_loan')],
            $rejected[$a[1]->id],
        );
        $this->assertSame(
            ['asset_id' => $random, 'asset_number' => null, 'name' => null, 'reason' => 'asset_unavailable', 'message' => 'Aset tidak ditemukan.'],
            $rejected[$random],
        );
    }

    public function test_posting_an_asset_of_another_tenant_is_unavailable_without_leaking_or_touching_it(): void
    {
        $foreign = Asset::factory()->create(['tenant_id' => $this->other->id, 'master_status_id' => MasterStatus::query()->where('code', 'BAIK')->firstOrFail()->id]);
        $locationBefore = $foreign->location_id;
        $own = $this->asset();
        $to = $this->room();
        $reason = $this->reason();

        $this->actingAsRole('admin')
            ->post(route('movements.bulk.store'), ['items' => [
                $this->item($own, $to, $reason),
                $this->item($foreign, $to, $reason),
            ]])
            ->assertStatus(303);

        $flash = session('inertia.flash_data.bulk_transfer_result');
        $rejected = collect($flash['rejected'])->keyBy('asset_id');

        $this->assertSame(
            ['asset_id' => $foreign->id, 'asset_number' => null, 'name' => null, 'reason' => 'asset_unavailable', 'message' => AssetTransferException::messageFor('asset_unavailable')],
            $rejected[$foreign->id],
        );
        $this->assertSame([$own->id], array_column($flash['moved'], 'asset_id'));
        $this->assertStringNotContainsString($foreign->asset_number, json_encode($flash));

        $this->assertSame($locationBefore, Asset::query()->withoutGlobalScopes()->whereKey($foreign->id)->value('location_id'));
        $this->assertSame(0, AssetTransfer::query()->withoutGlobalScopes()->where('asset_id', $foreign->id)->count());
        $this->assertSame(1, AssetTransfer::query()->withoutGlobalScopes()->count());
    }

    public function test_a_fully_successful_batch_gets_a_success_toast(): void
    {
        $a = $this->assets(2);
        $to = $this->room();
        $reason = $this->reason();

        $this->actingAsRole('admin')
            ->post(route('movements.bulk.store'), ['items' => array_map(fn (Asset $asset): array => $this->item($asset, $to, $reason), $a)])
            ->assertStatus(303)
            ->assertSessionHas('inertia.flash_data.toast.type', 'success')
            ->assertSessionHas('inertia.flash_data.toast.message', __('ui.movement_bulk.flash.all_moved', ['count' => 2]));
    }

    public function test_a_batch_where_everything_is_rejected_is_still_a_303_with_an_info_toast(): void
    {
        $a = $this->assets(2);
        $to = $this->room();
        $reason = $this->reason();
        $stale = $this->room();

        $this->actingAsRole('admin')
            ->post(route('movements.bulk.store'), ['items' => array_map(fn (Asset $asset): array => $this->item($asset, $to, $reason, ['expected_location_id' => $stale->id]), $a)])
            ->assertStatus(303)
            ->assertSessionHas('inertia.flash_data.toast.type', 'info')
            ->assertSessionHas('inertia.flash_data.toast.message', __('ui.movement_bulk.flash.none_moved'));

        $flash = session('inertia.flash_data.bulk_transfer_result');
        $this->assertSame([], $flash['moved']);
        $this->assertNull($flash['batch_id']);
        $this->assertCount(2, $flash['rejected']);
        $this->assertSame(0, AssetTransfer::query()->count());
    }

    public function test_invalid_shapes_are_422_for_the_whole_request(): void
    {
        $asset = $this->asset();
        $item = $this->item($asset, $this->room(), $this->reason());
        $many = array_map(fn (): array => [...$item, 'asset_id' => strtolower((string) Str::uuid7())], range(1, 101));

        $this->actingAsRole('admin')->postJson(route('movements.bulk.store'), ['items' => $many])
            ->assertStatus(422)
            ->assertJsonValidationErrors('items')
            ->assertJsonFragment(['items' => [__('ui.movement_bulk.validation.items_max', ['max' => 100])]]);

        $this->actingAsRole('admin')->postJson(route('movements.bulk.store'), ['items' => [$item, [...$item, 'asset_id' => strtoupper($item['asset_id'])]]])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['items.0.asset_id', 'items.1.asset_id']);

        $this->actingAsRole('admin')->postJson(route('movements.bulk.store'), ['items' => [[...$item, 'to_location_id' => 'bukan-uuid']]])
            ->assertStatus(422)
            ->assertJsonValidationErrors('items.0.to_location_id');

        $this->actingAsRole('admin')->postJson(route('movements.bulk.store'), ['items' => []])->assertStatus(422)->assertJsonValidationErrors('items');
        $this->actingAsRole('admin')->postJson(route('movements.bulk.store'), [])->assertStatus(422)->assertJsonValidationErrors('items');

        $this->assertSame(0, AssetTransfer::query()->count());
    }

    public function test_exactly_a_hundred_items_pass_validation(): void
    {
        $asset = $this->asset();
        $item = $this->item($asset, $this->room(), $this->reason());
        $items = array_map(fn (): array => [...$item, 'asset_id' => strtolower((string) Str::uuid7())], range(1, 100));

        $this->actingAsRole('admin')->post(route('movements.bulk.store'), ['items' => $items])->assertStatus(303);
    }

    public function test_handled_rejections_are_never_logged_as_errors_and_the_batch_is_summarised_at_info(): void
    {
        $logs = $this->captureLogRecords();
        $a = $this->assets(2);
        $to = $this->room();
        $reason = $this->reason();

        $this->actingAsRole('admin')->post(route('movements.bulk.store'), ['items' => [
            $this->item($a[0], $to, $reason),
            $this->item($a[1], $to, $reason, ['expected_location_id' => $to->id]),
        ]])->assertStatus(303);

        $this->assertFalse($logs->hasErrorRecords());
        $this->assertFalse($logs->hasCriticalRecords());
        $this->assertFalse($logs->hasEmergencyRecords());
        $this->assertTrue($logs->hasInfoThatContains('Pemindahan massal selesai.'));
    }

    public function test_a_deadlock_cancels_the_batch_and_answers_as_a_process_failure(): void
    {
        $logs = $this->captureLogRecords();
        $this->mock(AssetMover::class)->shouldReceive('moveMany')->once()->andThrow(new DeadlockException('Deadlock found when trying to get lock'));
        $asset = $this->asset();

        $this->actingAsRole('admin')
            ->post(route('movements.bulk.store'), ['items' => [$this->item($asset, $this->room(), $this->reason())]])
            ->assertStatus(303)
            ->assertSessionHas('inertia.flash_data.toast.type', 'error')
            ->assertSessionHas('inertia.flash_data.toast.message', __('ui.movement_bulk.flash.failed_retry'))
            ->assertSessionMissing('inertia.flash_data.bulk_transfer_result');

        $this->assertTrue($logs->hasWarningThatContains('dibatalkan seluruhnya'));
        $this->assertFalse($logs->hasErrorRecords());
    }

    public function test_the_blocked_reason_hint_agrees_with_what_move_many_rejects(): void
    {
        $locking = MasterStatus::query()->where('code', 'DALAM_PROSES_PENGHAPUSAN')->firstOrFail();
        $normal = $this->asset();
        $locked = $this->asset(['master_status_id' => $locking->id]);
        $onLoan = $this->asset(['is_on_loan' => true]);
        $inPo = $this->asset();

        $this->app->bind(AssetTransactionConditions::class, fn () => new class($inPo->id) implements AssetTransactionConditions
        {
            public function __construct(private string $poAssetId) {}

            public function isInActivePurchaseOrder(Asset $asset): bool
            {
                return $asset->id === $this->poAssetId;
            }

            public function runningAuditPeriodId(string $tenantId): ?string
            {
                return null;
            }
        });

        $assets = [$normal, $locked, $onLoan, $inPo];
        $props = collect($this->propsOf($this->openCreate('admin', array_map(fn (Asset $asset): string => $asset->id, $assets))->assertOk())['rows'])->keyBy('id')->all();

        $to = $this->room();
        $reason = $this->reason();
        $result = app(AssetMover::class)->moveMany(
            array_map(fn (Asset $asset): array => $this->item($asset, $to, $reason), $assets),
            $this->userWithRole($this->tenant, Role::query()->where('code', 'admin')->firstOrFail()),
        );

        foreach ($assets as $asset) {
            $hint = $props[$asset->id]['blocked_reason'];
            $rejection = $result->rejected[$asset->id] ?? null;

            $this->assertSame($hint !== null, $rejection !== null, "Petunjuk dan penolakan tidak sepakat untuk aset [{$asset->id}].");

            if ($rejection !== null) {
                $this->assertSame(AssetTransferException::messageFor($rejection), $hint);
            }
        }

        $this->assertNull($props[$normal->id]['blocked_reason']);
        $this->assertCount(3, $result->rejected);
    }

    public function test_every_role_holding_the_move_capability_passes_the_per_asset_policy(): void
    {
        $asset = $this->asset();

        foreach (self::roles() as [$role, $allowed]) {
            $user = $this->userWithRole($this->tenant, Role::query()->where('code', $role)->firstOrFail());

            $this->assertSame($allowed, Gate::forUser($user)->allows('move', $asset), "Role [{$role}]: pemeriksaan rute `asset.move` harus setara AssetPolicy::move.");
        }
    }

    // -- 5.7: tujuan awal dari tombol "Pindahkan ke Sini" di SCR-D02 ----------------

    public function test_a_usable_room_in_to_becomes_the_preset_destination(): void
    {
        $main = Location::factory()->create(['tenant_id' => $this->tenant->id, 'code' => '95', 'name' => 'Gereja']);
        $sakristi = Location::factory()->room($main)->create(['code' => '10', 'name' => 'Sakristi']);
        $asset = $this->asset();

        $response = $this->actingAsRole('admin')->get(route('movements.bulk.create', ['ids' => [$asset->id], 'to' => $sakristi->id]))->assertOk();
        $preset = $this->propsOf($response)['preset_destination'];

        $this->assertSame(['id', 'label'], array_keys($preset));
        $this->assertSame($sakristi->id, $preset['id']);
        $this->assertSame("{$sakristi->fresh()->room_number} · Sakristi", $preset['label']);
    }

    public function test_the_preset_destination_key_exists_as_null_without_to(): void
    {
        $props = $this->propsOf($this->openCreate('admin')->assertOk());

        $this->assertArrayHasKey('preset_destination', $props);
        $this->assertNull($props['preset_destination']);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function unusableDestinations(): array
    {
        return [
            'inactive room' => ['inactive'],
            'placeholder room' => ['placeholder'],
            'main location id' => ['main'],
            'room of another tenant' => ['foreign'],
            'not a uuid' => ['abc'],
            'random uuid' => ['random'],
        ];
    }

    #[DataProvider('unusableDestinations')]
    public function test_an_unusable_to_gives_null_and_still_opens_the_page(string $kind): void
    {
        $main = Location::factory()->create(['tenant_id' => $this->tenant->id, 'code' => '95', 'name' => 'Gereja']);

        $to = match ($kind) {
            'inactive' => Location::factory()->room($main)->create(['code' => '10', 'is_active' => false])->id,
            'placeholder' => Location::factory()->room(
                Location::factory()->create(['tenant_id' => $this->tenant->id, 'code' => '99', 'name' => 'Tidak Diketahui'])
            )->create(['code' => '99'])->id,
            'main' => $main->id,
            'foreign' => Location::factory()->room(
                Location::factory()->create(['tenant_id' => $this->other->id, 'code' => '31'])
            )->create(['code' => '10'])->id,
            'abc' => 'abc',
            'random' => (string) Str::uuid7(),
        };

        $props = $this->propsOf($this->actingAsRole('admin')->get(route('movements.bulk.create', ['to' => $to]))->assertOk());

        $this->assertArrayHasKey('preset_destination', $props);
        $this->assertNull($props['preset_destination']);
    }

    public function test_an_uppercase_to_resolves_to_the_lowercase_room_id(): void
    {
        $main = Location::factory()->create(['tenant_id' => $this->tenant->id, 'code' => '95']);
        $room = Location::factory()->room($main)->create(['code' => '10']);

        $props = $this->propsOf($this->actingAsRole('admin')->get(route('movements.bulk.create', ['to' => strtoupper($room->id)]))->assertOk());

        $this->assertSame($room->id, $props['preset_destination']['id']);
        $this->assertSame(strtolower($room->id), $props['preset_destination']['id']);
    }
}
