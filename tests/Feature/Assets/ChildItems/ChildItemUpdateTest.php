<?php

namespace Tests\Feature\Assets\ChildItems;

use App\Enums\ChildItemType;
use App\Enums\IntervalBasis;
use App\Enums\IntervalType;
use App\Exceptions\ChildItemException;
use App\Models\Asset;
use App\Models\AssetChildItem;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Assets\ChildItems\ChildItemEditor;
use App\Support\Assets\ChildItems\ChildItemSettler;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\PreparesChildItemTests;
use Tests\TestCase;

/**
 * Checkpoint 4.5a -- Ubah Item Anak Tipe A: kolom bebas, nonaktifkan, jangkar,
 * tenggat pertama terkunci setelah penuntasan, hitung ulang tenggat berikutnya
 * (K-4), `type` dan `asset_id` tidak pernah berubah, 404 lintas tenant.
 */
class ChildItemUpdateTest extends TestCase
{
    use PreparesChildItemTests, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedChildItemWorld();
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
    private function item(array $definition = [], ?Asset $asset = null): AssetChildItem
    {
        app(TenantContext::class)->set($this->tenant);

        return app(ChildItemEditor::class)->create($asset ?? $this->asset(), $this->definition($definition), User::factory()->create());
    }

    private function settle(AssetChildItem $item, string $period, string $paid): void
    {
        app(TenantContext::class)->set($this->tenant);
        app(ChildItemSettler::class)->settle($item, ['period_due_date' => $period, 'paid_date' => $paid], User::factory()->create());
    }

    private function patchItem(string $role, AssetChildItem $item, array $payload): TestResponse
    {
        return $this->actingAsRole($role)->patch(route('assets.child-items.update', [$item->asset_id, $item->id]), $payload);
    }

    public function test_name_and_active_flag_can_be_changed_and_the_item_deactivated(): void
    {
        $item = $this->item();

        $this->patchItem('admin', $item, ['name' => 'STNK Avanza', 'is_active' => false])
            ->assertRedirect(route('assets.show', $item->asset_id))
            ->assertSessionHasNoErrors();

        $fresh = $item->fresh();
        $this->assertSame('STNK Avanza', $fresh->name);
        $this->assertFalse($fresh->is_active);
        $this->assertSame(IntervalType::Year, $fresh->interval_type);
        $this->assertSame('2026-03-17', $fresh->due_date->toDateString());
    }

    public function test_type_and_asset_cannot_be_changed_through_the_request(): void
    {
        $item = $this->item();
        $otherAsset = $this->asset();

        $this->patchItem('admin', $item, ['name' => 'X', 'type' => 'B', 'asset_id' => $otherAsset->id])->assertSessionHasNoErrors();

        $fresh = $item->fresh();
        $this->assertSame(ChildItemType::A, $fresh->type);
        $this->assertSame($item->asset_id, $fresh->asset_id);
        $this->assertSame('X', $fresh->name);
    }

    public function test_changing_the_kind_before_settlement_rederives_the_anchor_from_the_due_date(): void
    {
        $item = $this->item(['interval_type' => 'year', 'due_date' => '2026-01-31']);
        $this->assertSame([31, 1], [$item->anchor_day, $item->anchor_month]);

        $this->patchItem('admin', $item, ['interval_type' => 'month'])->assertSessionHasNoErrors();
        $this->assertSame([31, null], [$item->fresh()->anchor_day, $item->fresh()->anchor_month]);

        $this->patchItem('admin', $item, ['interval_type' => 'day'])->assertSessionHasNoErrors();
        $this->assertSame([null, null], [$item->fresh()->anchor_day, $item->fresh()->anchor_month]);
    }

    public function test_the_first_due_date_can_change_before_settlement_and_moves_the_anchor(): void
    {
        $item = $this->item(['interval_type' => 'month', 'due_date' => '2026-01-31']);

        $this->patchItem('admin', $item, ['due_date' => '2026-02-10'])->assertSessionHasNoErrors();

        $fresh = $item->fresh();
        $this->assertSame('2026-02-10', $fresh->due_date->toDateString());
        $this->assertSame(10, $fresh->anchor_day);
    }

    public function test_the_first_due_date_is_refused_after_the_first_settlement(): void
    {
        $item = $this->item();
        $this->settle($item, '2026-03-17', '2026-03-25');

        $this->patchItem('admin', $item, ['due_date' => '2026-05-01'])->assertSessionHasErrors('due_date');
        $this->assertSame('2026-03-17', $item->fresh()->due_date->toDateString());

        // nilai yang sama dengan yang tersimpan tidak dianggap perubahan
        $this->patchItem('admin', $item, ['due_date' => '2026-03-17', 'name' => 'Diganti'])->assertSessionHasNoErrors();
        $this->assertSame('Diganti', $item->fresh()->name);
    }

    public function test_changing_the_interval_after_settlement_recomputes_the_next_due_date(): void
    {
        // K-4: tenggat periode terakhir 17 Mar, dibayar 25 Mar; tahunan -> 17 Mar 2027.
        $item = $this->item();
        $this->settle($item, '2026-03-17', '2026-03-25');
        $this->assertSame('2027-03-17', $item->fresh()->next_due_date->toDateString());

        $this->patchItem('admin', $item, ['interval_type' => 'month', 'interval_value' => 6])->assertSessionHasNoErrors();

        $fresh = $item->fresh();
        $this->assertSame('2026-09-17', $fresh->next_due_date->toDateString());
        $this->assertSame('2026-03-17', $fresh->due_date->toDateString());
        $this->assertSame('2026-03-25', $fresh->paid_date->toDateString());
        $this->assertSame([17, null], [$fresh->anchor_day, $fresh->anchor_month]);

        // basis tanggal bayar: 25 Mar + 6 bulan
        $this->patchItem('admin', $item, ['interval_basis' => 'paid'])->assertSessionHasNoErrors();
        $this->assertSame('2026-09-25', $item->fresh()->next_due_date->toDateString());
    }

    public function test_the_next_due_date_is_left_alone_when_only_free_columns_change_after_settlement(): void
    {
        $item = $this->item();
        $this->settle($item, '2026-03-17', '2026-03-25');

        $this->patchItem('admin', $item, ['name' => 'Baru', 'is_active' => false])->assertSessionHasNoErrors();

        $this->assertSame('2027-03-17', $item->fresh()->next_due_date->toDateString());
    }

    public function test_switching_to_once_after_settlement_ends_the_cycle_and_back_reopens_it(): void
    {
        $item = $this->item();
        $this->settle($item, '2026-03-17', '2026-03-25');

        $this->patchItem('admin', $item, ['interval_type' => 'once'])->assertSessionHasNoErrors();
        $fresh = $item->fresh();
        $this->assertNull($fresh->next_due_date);
        $this->assertNull($fresh->interval_value);
        $this->assertNull($fresh->interval_basis);

        $this->patchItem('admin', $item, ['interval_type' => 'year', 'interval_value' => 1, 'interval_basis' => 'due'])->assertSessionHasNoErrors();
        $this->assertSame('2027-03-17', $item->fresh()->next_due_date->toDateString());
    }

    public function test_an_interval_value_outside_the_range_is_refused_when_the_kind_changes(): void
    {
        $item = $this->item(['interval_type' => 'once']);

        // dari "sekali saja" ke jenis lain wajib membawa nilai dan basis
        $this->patchItem('admin', $item, ['interval_type' => 'month'])->assertSessionHasErrors('interval_value');
        $this->patchItem('admin', $item, ['interval_type' => 'month', 'interval_value' => 3])->assertSessionHasErrors('interval_basis');
        $this->patchItem('admin', $item, ['interval_type' => 'month', 'interval_value' => 101, 'interval_basis' => 'due'])->assertSessionHasErrors('interval_value');

        $this->assertSame(IntervalType::Once, $item->fresh()->interval_type);
    }

    public function test_a_viewer_role_cannot_update(): void
    {
        $item = $this->item();

        $this->patchItem('romo', $item, ['name' => 'Diubah'])->assertForbidden();

        $this->assertSame('STNK', $item->fresh()->name);
    }

    public function test_an_item_of_another_asset_or_tenant_is_404(): void
    {
        $item = $this->item();
        $sibling = $this->asset();

        $this->actingAsRole('admin')
            ->patch(route('assets.child-items.update', [$sibling->id, $item->id]), ['name' => 'X'])
            ->assertNotFound();

        $foreignAsset = $this->asset([], $this->other);
        $foreign = $this->foreignItem($foreignAsset, $this->other);

        $this->actingAsRole('admin')
            ->patch(route('assets.child-items.update', [$foreignAsset->id, $foreign->id]), ['name' => 'X'])
            ->assertNotFound();

        $this->actingAsRole('admin')
            ->patch(route('assets.child-items.update', [$item->asset_id, $foreign->id]), ['name' => 'X'])
            ->assertNotFound();

        $this->assertSame('STNK', $item->fresh()->name);
    }

    private function foreignItem(Asset $asset, Tenant $tenant): AssetChildItem
    {
        return AssetChildItem::factory()->typeA()->create(['asset_id' => $asset->id, 'tenant_id' => $tenant->id]);
    }

    public function test_an_asset_with_a_process_owned_status_refuses_updates(): void
    {
        $asset = $this->asset();
        $item = $this->item([], $asset);
        $asset->forceFill(['master_status_id' => $this->statusOf('DIHIBAHKAN')->id]);
        Asset::unlocking(['master_status_id'], fn () => $asset->save());

        $this->patchItem('admin', $item, ['name' => 'Diubah'])->assertSessionHasErrors('asset');
        $this->assertSame('STNK', $item->fresh()->name);

        $this->expectException(ChildItemException::class);
        app(ChildItemEditor::class)->update($item, ['name' => 'Diubah'], User::factory()->create());
    }

    public function test_changing_a_monthly_item_with_anchor_31_to_yearly_keeps_day_31_from_the_last_period(): void
    {
        // D-1: periode terakhir 31 Jan 2026, jangkar bulanan 31 -> tahunan = 31 Jan 2027.
        $item = $this->item(['interval_type' => 'month', 'due_date' => '2026-01-31']);
        $this->settle($item, '2026-01-31', '2026-02-10');
        $this->assertSame('2026-02-28', $item->fresh()->next_due_date->toDateString());

        $this->patchItem('admin', $item, ['interval_type' => 'year'])->assertSessionHasNoErrors();

        $fresh = $item->fresh();
        $this->assertSame('2027-01-31', $fresh->next_due_date->toDateString());
        $this->assertSame([31, 1], [$fresh->anchor_day, $fresh->anchor_month]);
        $this->assertSame('2026-01-31', $fresh->due_date->toDateString());
    }

    public function test_changing_a_ten_day_item_to_monthly_takes_the_day_from_the_last_period(): void
    {
        // D-1: 10 hari tanpa jangkar, periode terakhir 17 Mar -> bulanan = 17 Apr.
        $item = $this->item(['interval_type' => 'day', 'interval_value' => 10, 'due_date' => '2026-03-17']);
        $this->settle($item, '2026-03-17', '2026-03-20');
        $this->assertSame('2026-03-27', $item->fresh()->next_due_date->toDateString());

        $this->patchItem('admin', $item, ['interval_type' => 'month', 'interval_value' => 1])->assertSessionHasNoErrors();

        $fresh = $item->fresh();
        $this->assertSame('2026-04-17', $fresh->next_due_date->toDateString());
        $this->assertSame([17, null], [$fresh->anchor_day, $fresh->anchor_month]);
    }

    public function test_changing_monthly_anchor_31_to_fixed_monthly_keeps_the_anchor_day(): void
    {
        $item = $this->item(['interval_type' => 'month', 'due_date' => '2026-01-31']);
        $this->settle($item, '2026-01-31', '2026-02-10');

        $this->patchItem('admin', $item, ['interval_type' => 'fixed_monthly'])->assertSessionHasNoErrors();

        $fresh = $item->fresh();
        $this->assertSame([31, null], [$fresh->anchor_day, $fresh->anchor_month]);
        $this->assertSame('2026-02-28', $fresh->next_due_date->toDateString());
    }

    public function test_changing_a_yearly_item_to_a_kind_without_anchor_clears_the_anchor(): void
    {
        $item = $this->item();
        $this->settle($item, '2026-03-17', '2026-03-25');

        $this->patchItem('admin', $item, ['interval_type' => 'week', 'interval_value' => 2])->assertSessionHasNoErrors();

        $fresh = $item->fresh();
        $this->assertSame([null, null], [$fresh->anchor_day, $fresh->anchor_month]);
        // 17 Mar + 2 minggu, dari periode terakhir (basis tenggat)
        $this->assertSame('2026-03-31', $fresh->next_due_date->toDateString());
    }

    public function test_fields_the_client_must_not_decide_are_ignored_on_update(): void
    {
        $item = $this->item();
        $this->settle($item, '2026-03-17', '2026-03-25');
        $before = $item->fresh();
        $otherAsset = $this->asset();

        $this->patchItem('admin', $item, [
            'name' => 'Diganti',
            'paid_date' => '2020-01-01',
            'next_due_date' => '2031-01-01',
            'anchor_day' => 9,
            'anchor_month' => 9,
            'type' => 'B',
            'asset_id' => $otherAsset->id,
            'tenant_id' => $this->other->id,
            'created_by' => User::factory()->create()->id,
        ])->assertSessionHasNoErrors();

        $fresh = $item->fresh();
        $this->assertSame('Diganti', $fresh->name);
        $this->assertSame($before->paid_date->toDateString(), $fresh->paid_date->toDateString());
        $this->assertSame($before->next_due_date->toDateString(), $fresh->next_due_date->toDateString());
        $this->assertSame([$before->anchor_day, $before->anchor_month], [$fresh->anchor_day, $fresh->anchor_month]);
        $this->assertSame(ChildItemType::A, $fresh->type);
        $this->assertSame($before->asset_id, $fresh->asset_id);
        $this->assertSame($before->tenant_id, $fresh->tenant_id);
        $this->assertSame($before->created_by, $fresh->created_by);
    }

    public function test_an_inactive_item_can_still_be_edited_and_reactivated(): void
    {
        $item = $this->item();
        $this->patchItem('admin', $item, ['is_active' => false])->assertSessionHasNoErrors();
        $this->assertFalse($item->fresh()->is_active);

        $this->patchItem('admin', $item, ['name' => 'Diubah saat nonaktif'])->assertSessionHasNoErrors();
        $this->patchItem('admin', $item, ['is_active' => true])->assertSessionHasNoErrors();

        $this->assertTrue($item->fresh()->is_active);
        $this->assertSame('Diubah saat nonaktif', $item->fresh()->name);
    }

    public function test_a_recomputed_next_due_date_from_the_year_2100_is_refused_and_changes_nothing(): void
    {
        $item = $this->item(['interval_type' => 'day', 'interval_value' => 10, 'due_date' => '2099-12-01']);
        $this->settle($item, '2099-12-01', '2026-10-01');
        $this->assertSame('2099-12-11', $item->fresh()->next_due_date->toDateString());

        // 1 Des 2099 + 1 bulan = 1 Jan 2100: di luar rentang.
        $this->patchItem('admin', $item, ['interval_type' => 'month', 'interval_value' => 1])->assertSessionHasErrors('interval_value');

        $fresh = $item->fresh();
        $this->assertSame(IntervalType::Day, $fresh->interval_type);
        $this->assertSame('2099-12-11', $fresh->next_due_date->toDateString());
    }

    public function test_there_is_no_delete_route(): void
    {
        $item = $this->item();

        $this->actingAsRole('admin')
            ->delete('/assets/'.$item->asset_id.'/child-items/'.$item->id)
            ->assertStatus(405);

        $this->assertNotNull(AssetChildItem::query()->find($item->id));
    }

    public function test_the_interval_basis_is_stored_as_given(): void
    {
        $item = $this->item();

        $this->patchItem('admin', $item, ['interval_basis' => 'paid'])->assertSessionHasNoErrors();

        $this->assertSame(IntervalBasis::PaidDate, $item->fresh()->interval_basis);
    }
}
