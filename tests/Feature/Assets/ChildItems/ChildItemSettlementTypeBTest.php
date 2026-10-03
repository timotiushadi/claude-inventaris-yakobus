<?php

namespace Tests\Feature\Assets\ChildItems;

use App\Models\AssetChildItem;
use App\Models\AssetChildItemHistory;
use App\Models\MasterUnit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PreparesChildItemTests;
use Tests\TestCase;

/**
 * Checkpoint 4.5b -- penuntasan dan pratinjau hanya untuk Tipe A (BR-69, BR-34):
 * komponen Tipe B ditolak 422 pada kolom `type`, tanpa menulis riwayat dan
 * tanpa mengubah barisnya; jalur peringatan lunak tidak error untuk Tipe B.
 */
class ChildItemSettlementTypeBTest extends TestCase
{
    use PreparesChildItemTests, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedChildItemWorld();
    }

    private function makeComponent(): AssetChildItem
    {
        return AssetChildItem::factory()->typeB()->create([
            'asset_id' => $this->asset()->id,
            'master_unit_id' => MasterUnit::factory()->create()->id,
            'master_status_id' => $this->statusOf('BAIK')->id,
        ]);
    }

    public function test_settling_a_component_is_refused_on_the_type_field_and_writes_nothing(): void
    {
        $item = $this->makeComponent();
        $before = $item->fresh()->getAttributes();

        $this->actingAsRole('admin')
            ->post(route('assets.child-items.settlements.store', [$item->asset_id, $item->id]), ['period_due_date' => '2026-03-17', 'paid_date' => '2026-03-25'])
            ->assertSessionHasErrors(['type' => __('validation.custom.child_item.type_unsupported')]);

        $this->assertSame(0, AssetChildItemHistory::query()->withoutGlobalScopes()->count());
        $this->assertEquals($before, $item->fresh()->getAttributes());
    }

    public function test_the_soft_warning_path_does_not_error_for_a_component(): void
    {
        $item = $this->makeComponent();

        $this->actingAsRole('admin')
            ->post(route('assets.child-items.settlements.store', [$item->asset_id, $item->id]), [
                'period_due_date' => '2026-03-17',
                'paid_date' => '2026-03-25',
                'confirm_paid_date' => '2026-03-25',
            ])
            ->assertSessionHasErrors('type')
            ->assertStatus(302);

        $this->assertSame(0, AssetChildItemHistory::query()->withoutGlobalScopes()->count());
    }

    public function test_the_preview_of_a_component_is_refused_with_422_on_the_type_field(): void
    {
        $item = $this->makeComponent();

        $this->actingAsRole('admin')
            ->getJson(route('assets.child-items.settlements.preview', [$item->asset_id, $item->id, 'paid_date' => '2026-03-25']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('type');
    }
}
