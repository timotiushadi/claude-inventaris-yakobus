<?php

namespace Tests\Feature\Assets\ChildItems;

use App\Enums\AssetStatusChangeSource;
use App\Enums\ChildItemType;
use App\Exceptions\ChildItemException;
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
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\PreparesChildItemTests;
use Tests\TestCase;

/**
 * Checkpoint 4.5b -- Ubah Status Komponen (Item Anak Tipe B): penulis tunggal
 * `ChildItemStatusChanger` (BR-63, BR-64, BR-65, BR-68), baris riwayat,
 * `fiscal_year` WIB, penolakan, induk tidak tersentuh (BR-67), dan rute.
 */
class ChildItemStatusChangerTest extends TestCase
{
    use PreparesChildItemTests, RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedChildItemWorld();
        $this->user = User::factory()->create();
        app(TenantContext::class)->set($this->tenant);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function makeComponent(?Asset $asset = null, string $statusCode = 'BAIK'): AssetChildItem
    {
        return AssetChildItem::factory()->typeB()->create([
            'asset_id' => ($asset ?? $this->asset())->id,
            'name' => 'Kursi Bar',
            'quantity' => 2,
            'master_unit_id' => MasterUnit::factory()->create()->id,
            'master_status_id' => $this->statusOf($statusCode)->id,
        ]);
    }

    private function change(AssetChildItem $item, string $targetCode, string $note = 'Patah kaki', ?string $expected = null): AssetChildItemHistory
    {
        return app(ChildItemStatusChanger::class)->changeManually(
            $item,
            $this->statusOf($targetCode),
            $this->user,
            $note,
            $expected ?? $item->fresh()->master_status_id,
        );
    }

    private function rejectedWith(string $reason, callable $action): void
    {
        try {
            $action();
            $this->fail("Seharusnya ditolak dengan alasan [{$reason}].");
        } catch (ChildItemException $exception) {
            $this->assertSame($reason, $exception->reason);
        }
    }

    public function test_one_history_row_with_the_right_content_is_written_and_the_status_changes(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-03 03:00:00', 'UTC'));
        $item = $this->makeComponent();
        $from = $item->master_status_id;

        $history = $this->change($item, 'RUSAK_RINGAN', '  Patah kaki  ');

        $this->assertSame(1, AssetChildItemHistory::query()->withoutGlobalScopes()->count());
        $row = $history->fresh();
        $this->assertSame(ChildItemType::B, $row->type);
        $this->assertSame($item->id, $row->asset_child_item_id);
        $this->assertSame($item->asset_id, $row->asset_id);
        $this->assertSame($item->tenant_id, $row->tenant_id);
        $this->assertSame($from, $row->from_status_id);
        $this->assertSame($this->statusOf('RUSAK_RINGAN')->id, $row->to_status_id);
        $this->assertSame(AssetStatusChangeSource::Manual, $row->source_type);
        $this->assertNull($row->source_id);
        $this->assertSame('Patah kaki', $row->note);
        $this->assertSame(2026, $row->fiscal_year);
        $this->assertSame($this->user->id, $row->created_by);
        $this->assertNull($row->cost);
        $this->assertNull($row->period_due_date);
        $this->assertSame($this->statusOf('RUSAK_RINGAN')->id, $item->fresh()->master_status_id);
        $this->assertSame($this->statusOf('RUSAK_RINGAN')->id, $item->master_status_id, 'Instans pemanggil ikut disegarkan.');
        $this->assertSame($this->user->id, $item->fresh()->updated_by);
    }

    public function test_the_fiscal_year_follows_wib_at_the_year_boundary(): void
    {
        // 31 Des 2026 17:30 UTC = 1 Jan 2027 00:30 WIB.
        Carbon::setTestNow(Carbon::parse('2026-12-31 17:30:00', 'UTC'));
        $first = $this->change($this->makeComponent(), 'RUSAK_RINGAN');

        // 31 Des 2026 16:30 UTC = 31 Des 2026 23:30 WIB.
        Carbon::setTestNow(Carbon::parse('2026-12-31 16:30:00', 'UTC'));
        $second = $this->change($this->makeComponent(), 'RUSAK_RINGAN');

        $this->assertSame(2027, $first->fresh()->fiscal_year);
        $this->assertSame(2026, $second->fresh()->fiscal_year);
    }

    public function test_the_asset_row_is_not_touched_at_all(): void
    {
        $asset = $this->asset();
        $item = $this->makeComponent($asset);
        $before = Asset::query()->findOrFail($asset->id)->getAttributes();
        $assetHistories = $asset->statusHistories()->count();
        Carbon::setTestNow(Carbon::now()->addHour());

        $this->change($item, 'RUSAK_BERAT');

        $after = Asset::query()->findOrFail($asset->id);
        $this->assertEquals($before, $after->getAttributes());
        $this->assertSame($assetHistories, $asset->statusHistories()->count());
        $this->assertSame($this->statusOf('BAIK')->id, $after->master_status_id);
    }

    public function test_a_custom_status_and_a_status_that_does_not_count_are_valid_targets(): void
    {
        $custom = MasterStatus::factory()->create(['dihitung_aset_aktif' => false, 'mengunci_transaksi' => true]);
        $item = $this->makeComponent();

        app(ChildItemStatusChanger::class)->changeManually($item, $custom, $this->user, 'Disimpan', $item->master_status_id);

        $this->assertSame($custom->id, $item->fresh()->master_status_id);
    }

    public function test_the_same_status_is_refused(): void
    {
        $item = $this->makeComponent();

        $this->rejectedWith(ChildItemException::REASON_SAME_STATUS, fn () => $this->change($item, 'BAIK'));
        $this->assertSame(0, AssetChildItemHistory::query()->withoutGlobalScopes()->count());
    }

    public function test_an_inactive_or_discarded_target_is_refused(): void
    {
        $item = $this->makeComponent();
        $inactive = MasterStatus::factory()->create(['is_active' => false]);
        $discarded = MasterStatus::factory()->create();
        $discarded->discard();

        foreach ([$inactive, $discarded] as $target) {
            $this->rejectedWith(
                ChildItemException::REASON_TARGET_UNAVAILABLE,
                fn () => app(ChildItemStatusChanger::class)->changeManually($item, $target, $this->user, 'Uji', $item->master_status_id),
            );
        }

        $this->assertSame(0, AssetChildItemHistory::query()->withoutGlobalScopes()->count());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function processOwned(): array
    {
        return [
            'Hilang' => ['HILANG'],
            'Dalam Proses Penghapusan' => ['DALAM_PROSES_PENGHAPUSAN'],
            'Dihapus' => ['DIHAPUS'],
            'Dihibahkan' => ['DIHIBAHKAN'],
            'Nonaktif (Diganti)' => ['NONAKTIF_DIGANTI'],
        ];
    }

    #[DataProvider('processOwned')]
    public function test_a_process_owned_target_is_refused(string $code): void
    {
        $item = $this->makeComponent();

        $this->rejectedWith(ChildItemException::REASON_TARGET_OWNED_BY_PROCESS, fn () => $this->change($item, $code));
        $this->assertSame($this->statusOf('BAIK')->id, $item->fresh()->master_status_id);
        $this->assertSame(0, AssetChildItemHistory::query()->withoutGlobalScopes()->count());
    }

    #[DataProvider('processOwned')]
    public function test_a_component_in_a_process_owned_status_cannot_be_released_manually(string $code): void
    {
        $item = $this->makeComponent(null, $code);

        $this->rejectedWith(ChildItemException::REASON_COMPONENT_LOCKED, fn () => $this->change($item, 'BAIK'));
        $this->assertSame($this->statusOf($code)->id, $item->fresh()->master_status_id);
        $this->assertSame(0, AssetChildItemHistory::query()->withoutGlobalScopes()->count());
    }

    public function test_a_stale_expected_status_is_refused_and_the_second_change_writes_nothing(): void
    {
        $item = $this->makeComponent();
        $seen = $item->master_status_id;

        $this->change($item, 'RUSAK_RINGAN', 'Pertama', $seen);

        // Pengubah kedua masih melihat "Baik".
        $this->rejectedWith(ChildItemException::REASON_STALE_STATUS, fn () => $this->change($item, 'RUSAK_BERAT', 'Kedua', $seen));
        $this->assertSame(1, AssetChildItemHistory::query()->withoutGlobalScopes()->count());
        $this->assertSame($this->statusOf('RUSAK_RINGAN')->id, $item->fresh()->master_status_id);
    }

    public function test_an_empty_note_is_refused(): void
    {
        $item = $this->makeComponent();

        foreach (['', '   '] as $note) {
            $this->rejectedWith(ChildItemException::REASON_NOTE_REQUIRED, fn () => $this->change($item, 'RUSAK_RINGAN', $note));
        }

        $this->assertSame(0, AssetChildItemHistory::query()->withoutGlobalScopes()->count());
    }

    public function test_a_type_a_item_is_refused(): void
    {
        $a = AssetChildItem::factory()->typeA()->create(['asset_id' => $this->asset()->id]);

        $this->rejectedWith(ChildItemException::REASON_TYPE_UNSUPPORTED, fn () => app(ChildItemStatusChanger::class)
            ->changeManually($a, $this->statusOf('RUSAK_RINGAN'), $this->user, 'Uji', $this->statusOf('BAIK')->id));
        $this->assertSame(0, AssetChildItemHistory::query()->withoutGlobalScopes()->count());
    }

    #[DataProvider('processOwned')]
    public function test_an_asset_in_a_process_owned_status_refuses_the_change(string $code): void
    {
        $item = $this->makeComponent($this->asset([], null, $code));

        $this->rejectedWith(ChildItemException::REASON_ASSET_LOCKED, fn () => $this->change($item, 'RUSAK_RINGAN'));
        $this->assertSame(0, AssetChildItemHistory::query()->withoutGlobalScopes()->count());
    }

    public function test_the_status_cannot_be_written_outside_the_changer(): void
    {
        $item = $this->makeComponent();

        $this->expectException(ChildItemException::class);
        $item->update(['master_status_id' => $this->statusOf('RUSAK_RINGAN')->id]);
    }

    public function test_the_status_cannot_be_mass_updated_outside_the_changer(): void
    {
        $item = $this->makeComponent();

        $this->expectException(ChildItemException::class);
        AssetChildItem::query()->whereKey($item->id)->update(['master_status_id' => $this->statusOf('RUSAK_RINGAN')->id]);
    }

    // --- Rute -------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $payload
     */
    private function postStatus(string $role, AssetChildItem $item, array $payload): TestResponse
    {
        return $this->actingAsRole($role)->post(route('assets.child-items.status.store', [$item->asset_id, $item->id]), $payload);
    }

    /**
     * @return array<string, mixed>
     */
    private function statusPayload(AssetChildItem $item, string $targetCode = 'RUSAK_RINGAN'): array
    {
        return ['status_id' => $this->statusOf($targetCode)->id, 'expected_status_id' => $item->master_status_id, 'note' => 'Patah kaki'];
    }

    public function test_the_route_changes_the_status_and_redirects_with_a_flash(): void
    {
        $item = $this->makeComponent();

        $this->postStatus('admin', $item, $this->statusPayload($item))
            ->assertRedirect(route('assets.show', $item->asset_id))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('inertia.flash_data.toast.message', __('ui.child_item_b.flash.status_changed'));

        $this->assertSame($this->statusOf('RUSAK_RINGAN')->id, $item->fresh()->master_status_id);
        $this->assertSame(1, AssetChildItemHistory::query()->withoutGlobalScopes()->count());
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
    public function test_the_route_follows_the_capability_of_each_role(string $role, bool $allowed): void
    {
        $item = $this->makeComponent();

        $response = $this->postStatus($role, $item, $this->statusPayload($item));

        if ($allowed) {
            $response->assertRedirect();
            $this->assertSame(1, AssetChildItemHistory::query()->withoutGlobalScopes()->count());
        } else {
            $response->assertForbidden();
            $this->assertSame(0, AssetChildItemHistory::query()->withoutGlobalScopes()->count());
            $this->assertSame($this->statusOf('BAIK')->id, $item->fresh()->master_status_id);
        }
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function failures(): array
    {
        return [
            'status sama' => ['same_status', 'status_id'],
            'asal basi' => ['stale_status', 'expected_status_id'],
            'catatan kosong' => ['note_required', 'note'],
            'target milik proses' => ['target_owned_by_process', 'status_id'],
            'status tidak dikenal' => ['unknown', 'status_id'],
        ];
    }

    #[DataProvider('failures')]
    public function test_domain_failures_come_back_as_validation_errors_on_the_right_field(string $case, string $field): void
    {
        $item = $this->makeComponent();
        $payload = $this->statusPayload($item);

        match ($case) {
            'same_status' => $payload['status_id'] = $item->master_status_id,
            'stale_status' => $payload['expected_status_id'] = $this->statusOf('RUSAK_BERAT')->id,
            'note_required' => $payload['note'] = '   ',
            'target_owned_by_process' => $payload['status_id'] = $this->statusOf('DIHAPUS')->id,
            'unknown' => $payload['status_id'] = 'bukan-id',
        };

        $this->postStatus('admin', $item, $payload)->assertSessionHasErrors($field);

        $this->assertSame(0, AssetChildItemHistory::query()->withoutGlobalScopes()->count());
        $this->assertSame($this->statusOf('BAIK')->id, $item->fresh()->master_status_id);
    }

    public function test_the_stale_status_message_is_the_translated_text(): void
    {
        $item = $this->makeComponent();
        $payload = [...$this->statusPayload($item), 'expected_status_id' => $this->statusOf('RUSAK_BERAT')->id];

        $this->postStatus('admin', $item, $payload)
            ->assertSessionHasErrors(['expected_status_id' => __('validation.custom.child_item.stale_status')]);
    }

    public function test_the_route_refuses_a_component_of_a_process_owned_asset(): void
    {
        $item = $this->makeComponent($this->asset([], null, 'DIHIBAHKAN'));

        $this->postStatus('admin', $item, $this->statusPayload($item))->assertSessionHasErrors('asset');
        $this->assertSame(0, AssetChildItemHistory::query()->withoutGlobalScopes()->count());
    }

    public function test_the_route_refuses_a_type_a_item(): void
    {
        $a = AssetChildItem::factory()->typeA()->create(['asset_id' => $this->asset()->id]);

        $this->postStatus('admin', $a, ['status_id' => $this->statusOf('RUSAK_RINGAN')->id, 'expected_status_id' => $this->statusOf('BAIK')->id, 'note' => 'Uji'])
            ->assertSessionHasErrors('status_id');
        $this->assertSame(0, AssetChildItemHistory::query()->withoutGlobalScopes()->count());
    }

    public function test_another_tenant_or_another_asset_is_404(): void
    {
        $item = $this->makeComponent();
        $foreignAsset = $this->asset([], $this->other);
        app(TenantContext::class)->set($this->other);
        $foreign = AssetChildItem::factory()->typeB()->create([
            'asset_id' => $foreignAsset->id,
            'master_unit_id' => MasterUnit::factory()->create()->id,
            'master_status_id' => $this->statusOf('BAIK')->id,
        ]);
        app(TenantContext::class)->set($this->tenant);
        $payload = $this->statusPayload($item);

        $this->actingAsRole('admin')->post(route('assets.child-items.status.store', [$foreignAsset->id, $foreign->id]), $payload)->assertNotFound();
        $this->actingAsRole('admin')->post(route('assets.child-items.status.store', [$item->asset_id, $foreign->id]), $payload)->assertNotFound();
        $this->actingAsRole('admin')->post(route('assets.child-items.status.store', [$this->asset()->id, $item->id]), $payload)->assertNotFound();

        $this->assertSame(0, AssetChildItemHistory::query()->withoutGlobalScopes()->count());
        $this->assertSame($this->statusOf('BAIK')->id, $foreign->fresh()->master_status_id);
    }

    public function test_add_and_edit_use_the_component_flash_messages_and_type_a_keeps_its_own(): void
    {
        $asset = $this->asset();
        $unit = MasterUnit::factory()->create();
        $this->actingAsRole('admin');

        $this->post(route('assets.child-items.store', $asset), ['type' => 'B', 'name' => 'Kursi', 'quantity' => 2, 'master_unit_id' => $unit->id])
            ->assertSessionHas('inertia.flash_data.toast.message', __('ui.child_item_b.flash.created'));
        $b = AssetChildItem::query()->where('type', 'B')->sole();
        $this->patch(route('assets.child-items.update', [$asset, $b]), ['quantity' => 3])
            ->assertSessionHas('inertia.flash_data.toast.message', __('ui.child_item_b.flash.updated'));

        $this->post(route('assets.child-items.store', $asset), $this->definition())
            ->assertSessionHas('inertia.flash_data.toast.message', __('ui.child_item.flash.created'));
    }

    public function test_there_is_no_route_to_edit_or_delete_history_or_delete_items(): void
    {
        $names = collect(app('router')->getRoutes()->getRoutesByName())->keys()->filter(fn (string $name): bool => str_starts_with($name, 'assets.child-items.'));

        $this->assertEqualsCanonicalizing([
            'assets.child-items.store',
            'assets.child-items.update',
            'assets.child-items.status.store',
            'assets.child-items.settlements.preview',
            'assets.child-items.settlements.store',
        ], $names->values()->all());
    }

    public function test_the_route_requires_the_expected_status(): void
    {
        $item = $this->makeComponent();
        $payload = $this->statusPayload($item);
        unset($payload['expected_status_id']);

        $this->postStatus('admin', $item, $payload)->assertSessionHasErrors('expected_status_id');

        $this->assertSame(0, AssetChildItemHistory::query()->withoutGlobalScopes()->count());
        $this->assertSame($this->statusOf('BAIK')->id, $item->fresh()->master_status_id);
    }
}
