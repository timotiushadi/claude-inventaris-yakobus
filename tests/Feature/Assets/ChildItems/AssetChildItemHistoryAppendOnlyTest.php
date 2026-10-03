<?php

namespace Tests\Feature\Assets\ChildItems;

use App\Enums\AssetStatusChangeSource;
use App\Enums\ChildItemType;
use App\Exceptions\AppendOnlyRecordException;
use App\Exceptions\ChildItemException;
use App\Models\Asset;
use App\Models\AssetChildItem;
use App\Models\AssetChildItemHistory;
use App\Models\AssetStatusHistory;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Checkpoint 4.5a -- riwayat Item Anak hanya-tambah (BR-65, S-04).
 */
class AssetChildItemHistoryAppendOnlyTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create(['code' => 'SY']);
        app(TenantContext::class)->set($this->tenant);
    }

    private function itemOf(Tenant $tenant): AssetChildItem
    {
        return AssetChildItem::factory()->create([
            'asset_id' => Asset::factory()->create(['tenant_id' => $tenant->id])->id,
        ]);
    }

    public function test_the_factory_builds_a_settlement_row_for_type_a(): void
    {
        $history = AssetChildItemHistory::factory()->typeA()->create(
            ['asset_child_item_id' => $this->itemOf($this->tenant)->id],
        )->fresh();

        $this->assertSame(ChildItemType::A, $history->type);
        $this->assertSame('250000.00', $history->cost);
        $this->assertSame('2026-03-25', $history->paid_date->toDateString());
        $this->assertSame($history->item->tenant_id, $history->tenant_id);
        $this->assertSame($history->item->asset_id, $history->asset_id);
        $this->assertNull($history->from_status_id);
    }

    public function test_the_factory_builds_a_status_change_row_for_type_b(): void
    {
        $history = AssetChildItemHistory::factory()->typeB()->create()->fresh();

        $this->assertSame(ChildItemType::B, $history->type);
        $this->assertSame(AssetStatusChangeSource::Manual, $history->source_type);
        $this->assertNotNull($history->fromStatus);
        $this->assertNotNull($history->toStatus);
        $this->assertNull($history->cost);
        $this->assertNull($history->period_due_date);
    }

    public function test_a_type_b_row_stores_its_source_id_and_stays_immutable(): void
    {
        $sourceId = (string) Str::uuid();
        $history = AssetChildItemHistory::factory()->typeB()->create(['source_id' => $sourceId])->fresh();

        $this->assertSame($sourceId, $history->source_id);

        foreach ([fn () => $history->update(['source_id' => null]), fn () => $history->delete()] as $attempt) {
            try {
                $attempt();
                $this->fail('Baris riwayat Tipe B seharusnya tidak dapat diubah atau dihapus.');
            } catch (AppendOnlyRecordException) {
                // diharapkan
            }
        }

        $this->assertSame($sourceId, $history->fresh()->source_id);
        $this->assertNull(AssetChildItemHistory::factory()->typeB()->create()->fresh()->source_id);
    }

    public function test_a_row_can_be_neither_updated_nor_deleted(): void
    {
        $history = AssetChildItemHistory::factory()->create(['asset_child_item_id' => $this->itemOf($this->tenant)->id]);

        try {
            $history->note = 'diubah';
            $history->save();
            $this->fail('Perubahan baris riwayat seharusnya ditolak.');
        } catch (AppendOnlyRecordException) {
            $this->assertNotSame('diubah', $history->fresh()->note);
        }

        try {
            $history->delete();
            $this->fail('Penghapusan baris riwayat seharusnya ditolak.');
        } catch (AppendOnlyRecordException) {
            $this->assertNotNull(AssetChildItemHistory::query()->find($history->id));
        }
    }

    public function test_mass_update_and_delete_are_refused_including_through_relations(): void
    {
        $history = AssetChildItemHistory::factory()->create(['asset_child_item_id' => $this->itemOf($this->tenant)->id]);
        $item = $history->item;

        foreach ([
            fn () => AssetChildItemHistory::query()->update(['note' => 'x']),
            fn () => AssetChildItemHistory::query()->delete(),
            fn () => AssetChildItemHistory::query()->forceDelete(),
            fn () => $item->histories()->delete(),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Operasi massal seharusnya ditolak.');
            } catch (AppendOnlyRecordException) {
                // diharapkan
            }
        }

        $this->assertSame(1, AssetChildItemHistory::query()->count());
    }

    public function test_mass_increment_decrement_upsert_and_touch_are_refused(): void
    {
        $history = AssetChildItemHistory::factory()->create(['asset_child_item_id' => $this->itemOf($this->tenant)->id]);
        $item = $history->item;

        foreach ([
            fn () => AssetChildItemHistory::query()->increment('fiscal_year'),
            fn () => AssetChildItemHistory::query()->decrement('fiscal_year'),
            fn () => AssetChildItemHistory::query()->incrementEach(['fiscal_year' => 1]),
            fn () => AssetChildItemHistory::query()->decrementEach(['fiscal_year' => 1]),
            fn () => AssetChildItemHistory::query()->upsert([['id' => $history->id, 'note' => 'x']], ['id'], ['note']),
            fn () => AssetChildItemHistory::query()->touch(),
            fn () => $item->histories()->increment('fiscal_year'),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Operasi massal seharusnya ditolak.');
            } catch (AppendOnlyRecordException) {
                // diharapkan
            }
        }

        $this->assertSame(2026, $history->fresh()->fiscal_year);
    }

    public function test_the_same_mass_operations_are_refused_on_the_asset_status_history_table(): void
    {
        $history = AssetStatusHistory::factory()->create();

        foreach ([
            fn () => AssetStatusHistory::query()->increment('fiscal_year'),
            fn () => AssetStatusHistory::query()->decrement('fiscal_year'),
            fn () => AssetStatusHistory::query()->incrementEach(['fiscal_year' => 1]),
            fn () => AssetStatusHistory::query()->upsert([['id' => $history->id, 'note' => 'x']], ['id'], ['note']),
            fn () => AssetStatusHistory::query()->touch(),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Operasi massal seharusnya ditolak.');
            } catch (AppendOnlyRecordException) {
                // diharapkan
            }
        }

        $this->assertSame(2026, $history->fresh()->fiscal_year);
    }

    public function test_a_row_with_an_asset_different_from_its_item_is_refused(): void
    {
        $item = $this->itemOf($this->tenant);
        $otherAsset = Asset::factory()->create(['tenant_id' => $this->tenant->id]);

        $this->expectException(ChildItemException::class);
        AssetChildItemHistory::factory()->create([
            'asset_child_item_id' => $item->id,
            'asset_id' => $otherAsset->id,
        ]);
    }

    public function test_a_row_with_a_tenant_different_from_its_item_is_refused(): void
    {
        $item = $this->itemOf($this->tenant);
        $other = Tenant::factory()->create(['code' => 'JP']);

        $this->expectException(ChildItemException::class);
        AssetChildItemHistory::factory()->create([
            'asset_child_item_id' => $item->id,
            'tenant_id' => $other->id,
        ]);
    }

    public function test_creating_without_tenant_id_uses_the_active_context_and_must_match_the_item(): void
    {
        $item = $this->itemOf($this->tenant);

        $history = AssetChildItemHistory::create([
            'asset_child_item_id' => $item->id,
            'asset_id' => $item->asset_id,
            'type' => ChildItemType::A,
            'fiscal_year' => 2026,
            'created_by' => User::factory()->create()->id,
        ]);

        $this->assertSame($this->tenant->id, $history->fresh()->tenant_id);

        $foreignItem = $this->itemOf(Tenant::factory()->create(['code' => 'JP']));

        $this->expectException(ChildItemException::class);
        AssetChildItemHistory::create([
            'asset_child_item_id' => $foreignItem->id,
            'asset_id' => $foreignItem->asset_id,
            'type' => ChildItemType::A,
            'fiscal_year' => 2026,
            'created_by' => User::factory()->create()->id,
        ]);
    }

    public function test_the_table_has_no_updated_at(): void
    {
        $history = AssetChildItemHistory::factory()->create(['asset_child_item_id' => $this->itemOf($this->tenant)->id])->fresh();

        $this->assertNotNull($history->created_at);
        $this->assertArrayNotHasKey('updated_at', $history->getAttributes());
    }

    public function test_rows_are_read_through_item_and_asset_relations(): void
    {
        $item = $this->itemOf($this->tenant);
        $first = AssetChildItemHistory::factory()->create(['asset_child_item_id' => $item->id, 'created_at' => '2026-03-25 10:00:00']);
        $second = AssetChildItemHistory::factory()->create(['asset_child_item_id' => $item->id, 'created_at' => '2027-03-25 10:00:00']);

        $this->assertSame([$second->id, $first->id], $item->histories->pluck('id')->all());
        $this->assertSame([$second->id, $first->id], $item->asset->childItemHistories->pluck('id')->all());
        $this->assertTrue($first->item->is($item));
        $this->assertTrue($first->asset->is($item->asset));
        $this->assertNotNull($first->author);
    }

    public function test_rows_of_another_tenant_are_invisible(): void
    {
        $mine = AssetChildItemHistory::factory()->create(['asset_child_item_id' => $this->itemOf($this->tenant)->id]);

        $other = Tenant::factory()->create(['code' => 'JP']);
        $theirs = AssetChildItemHistory::factory()->create(['asset_child_item_id' => $this->itemOf($other)->id]);

        $this->assertSame([$mine->id], AssetChildItemHistory::query()->pluck('id')->all());
        $this->assertSame($other->id, AssetChildItemHistory::query()->withoutGlobalScopes()->findOrFail($theirs->id)->tenant_id);
    }
}
