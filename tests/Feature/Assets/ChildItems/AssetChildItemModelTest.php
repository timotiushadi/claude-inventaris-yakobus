<?php

namespace Tests\Feature\Assets\ChildItems;

use App\Enums\ChildItemType;
use App\Enums\IntervalBasis;
use App\Enums\IntervalType;
use App\Exceptions\ChildItemException;
use App\Models\Asset;
use App\Models\AssetChildItem;
use App\Models\MasterStatus;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * Checkpoint 4.5a -- Item Anak satu tabel dua tipe (DD-07), penjaga kolom
 * (BR-66) dan isolasi tenant (ADR-0001).
 */
class AssetChildItemModelTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create(['code' => 'SY']);
        app(TenantContext::class)->set($this->tenant);
    }

    private function asset(): Asset
    {
        return Asset::factory()->create(['tenant_id' => $this->tenant->id]);
    }

    public function test_the_factory_builds_a_valid_type_a_row(): void
    {
        $asset = $this->asset();

        $item = AssetChildItem::factory()->typeA()->create(['asset_id' => $asset->id])->fresh();

        $this->assertSame(ChildItemType::A, $item->type);
        $this->assertSame(IntervalType::Year, $item->interval_type);
        $this->assertSame(IntervalBasis::DueDate, $item->interval_basis);
        $this->assertSame('2026-03-17', $item->due_date->toDateString());
        $this->assertNull($item->paid_date);
        $this->assertNull($item->next_due_date);
        $this->assertNull($item->quantity);
        $this->assertTrue($item->is_active);
    }

    public function test_the_factory_builds_a_valid_type_b_row(): void
    {
        $item = AssetChildItem::factory()->typeB()->create(['asset_id' => $this->asset()->id])->fresh();

        $this->assertSame(ChildItemType::B, $item->type);
        $this->assertSame(2, $item->quantity);
        $this->assertNotNull($item->unit);
        $this->assertNotNull($item->status);
        $this->assertNull($item->due_date);
        $this->assertNull($item->interval_type);
    }

    public function test_create_without_tenant_id_on_an_own_asset_uses_the_tenant_of_the_asset(): void
    {
        $asset = $this->asset();

        $item = AssetChildItem::create([
            'asset_id' => $asset->id,
            'type' => ChildItemType::A,
            'name' => 'STNK',
        ]);

        $this->assertSame($asset->tenant_id, $item->fresh()->tenant_id);
        $this->assertSame($this->tenant->id, $item->fresh()->tenant_id);
    }

    public function test_create_with_an_asset_of_another_tenant_is_refused_and_never_adopts_its_tenant(): void
    {
        $other = Tenant::factory()->create(['code' => 'JP']);
        $otherAsset = Asset::factory()->create(['tenant_id' => $other->id]);

        try {
            AssetChildItem::create([
                'asset_id' => $otherAsset->id,
                'type' => ChildItemType::A,
                'name' => 'STNK',
            ]);
            $this->fail('Item Anak untuk aset tenant lain seharusnya ditolak.');
        } catch (ChildItemException) {
            $this->assertSame(0, AssetChildItem::query()->withoutGlobalScopes()->count());
        }
    }

    public function test_a_tenant_different_from_the_asset_tenant_is_refused(): void
    {
        $other = Tenant::factory()->create(['code' => 'JP']);

        $this->expectException(ChildItemException::class);
        AssetChildItem::factory()->create([
            'asset_id' => $this->asset()->id,
            'tenant_id' => $other->id,
        ]);
    }

    public function test_a_query_never_returns_items_of_another_tenant(): void
    {
        $mine = AssetChildItem::factory()->create(['asset_id' => $this->asset()->id]);
        $other = Tenant::factory()->create(['code' => 'JP']);
        $theirs = AssetChildItem::factory()->create([
            'asset_id' => Asset::factory()->create(['tenant_id' => $other->id])->id,
        ]);

        $ids = AssetChildItem::query()->pluck('id')->all();

        $this->assertSame([$mine->id], $ids);
        $this->assertNull(AssetChildItem::query()->find($theirs->id));
    }

    public function test_type_and_asset_can_never_change(): void
    {
        $item = AssetChildItem::factory()->typeA()->create(['asset_id' => $this->asset()->id]);

        $item->type = ChildItemType::B;
        try {
            $item->save();
            $this->fail('Perubahan tipe seharusnya ditolak.');
        } catch (ChildItemException) {
            $this->assertSame(ChildItemType::A, $item->fresh()->type);
        }

        $item->refresh();
        $item->asset_id = $this->asset()->id;
        $this->expectException(ChildItemException::class);
        $item->save();
    }

    public function test_type_and_asset_stay_locked_even_inside_unlocking(): void
    {
        $item = AssetChildItem::factory()->typeA()->create(['asset_id' => $this->asset()->id]);

        try {
            AssetChildItem::unlocking(['type'], fn () => null);
            $this->fail('Kolom type tidak boleh dibuka.');
        } catch (ChildItemException) {
            // diharapkan
        }

        try {
            AssetChildItem::unlocking(['asset_id'], fn () => null);
            $this->fail('Kolom asset_id tidak boleh dibuka.');
        } catch (ChildItemException) {
            // diharapkan
        }

        $this->expectException(ChildItemException::class);
        AssetChildItem::unlocking(['due_date', 'paid_date', 'next_due_date', 'master_status_id'], function () use ($item): void {
            $item->type = ChildItemType::B;
            $item->save();
        });
    }

    public function test_only_guarded_columns_can_be_named_in_unlocking(): void
    {
        $this->expectException(ChildItemException::class);

        AssetChildItem::unlocking(['name'], fn () => null);
    }

    public function test_a_column_not_named_in_unlocking_stays_locked(): void
    {
        $item = AssetChildItem::factory()->typeA()->create(['asset_id' => $this->asset()->id]);

        try {
            AssetChildItem::unlocking(['paid_date'], function () use ($item): void {
                $item->paid_date = '2026-03-25';
                $item->next_due_date = '2027-03-17';
                $item->save();
            });
            $this->fail('next_due_date tidak dibuka, perubahannya seharusnya ditolak.');
        } catch (ChildItemException) {
            $this->assertNull($item->fresh()->paid_date);
            $this->assertNull($item->fresh()->next_due_date);
        }
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function guardedDateChanges(): array
    {
        return [
            'due_date' => ['due_date', '2026-04-01'],
            'paid_date' => ['paid_date', '2026-03-25'],
            'next_due_date' => ['next_due_date', '2027-03-17'],
        ];
    }

    #[DataProvider('guardedDateChanges')]
    public function test_guarded_dates_cannot_change_outside_unlocking(string $column, string $value): void
    {
        $item = AssetChildItem::factory()->typeA()->create(['asset_id' => $this->asset()->id]);

        $item->{$column} = $value;

        try {
            $item->save();
            $this->fail("Perubahan {$column} seharusnya ditolak.");
        } catch (ChildItemException) {
            $this->assertNotSame($value, $item->fresh()->{$column}?->toDateString());
        }
    }

    public function test_guarded_status_cannot_change_outside_unlocking(): void
    {
        $item = AssetChildItem::factory()->typeB()->create(['asset_id' => $this->asset()->id]);
        $target = MasterStatus::factory()->create();

        $item->master_status_id = $target->id;

        $this->expectException(ChildItemException::class);
        $item->save();
    }

    public function test_guarded_columns_change_inside_unlocking(): void
    {
        $asset = $this->asset();
        $a = AssetChildItem::factory()->typeA()->create(['asset_id' => $asset->id]);
        $b = AssetChildItem::factory()->typeB()->create(['asset_id' => $asset->id]);
        $target = MasterStatus::factory()->create();

        AssetChildItem::unlocking(['paid_date', 'next_due_date', 'master_status_id'], function () use ($a, $b, $target): void {
            $a->paid_date = '2026-03-25';
            $a->next_due_date = '2027-03-17';
            $a->save();

            $b->master_status_id = $target->id;
            $b->save();
        });

        $this->assertSame('2026-03-25', $a->fresh()->paid_date->toDateString());
        $this->assertSame('2027-03-17', $a->fresh()->next_due_date->toDateString());
        $this->assertSame($target->id, $b->fresh()->master_status_id);
    }

    public function test_the_lock_is_restored_after_unlocking_even_on_exception(): void
    {
        $item = AssetChildItem::factory()->typeA()->create(['asset_id' => $this->asset()->id]);

        try {
            AssetChildItem::unlocking(['due_date'], function (): void {
                throw new RuntimeException('gagal di tengah');
            });
            $this->fail('Pengecualian seharusnya diteruskan.');
        } catch (RuntimeException) {
            // diharapkan
        }

        $item->due_date = '2026-04-01';
        $this->expectException(ChildItemException::class);
        $item->save();
    }

    public function test_nested_unlocking_keeps_the_lock_open_until_the_outer_one_ends(): void
    {
        $item = AssetChildItem::factory()->typeA()->create(['asset_id' => $this->asset()->id]);

        AssetChildItem::unlocking(['due_date'], function () use ($item): void {
            AssetChildItem::unlocking(['paid_date'], fn () => null);

            $this->assertTrue(AssetChildItem::isUnlocked('due_date'));
            $this->assertFalse(AssetChildItem::isUnlocked('paid_date'));

            $item->due_date = '2026-04-01';
            $item->save();
        });

        $this->assertSame('2026-04-01', $item->fresh()->due_date->toDateString());

        $item->due_date = '2026-05-01';
        $this->expectException(ChildItemException::class);
        $item->save();
    }

    public function test_free_columns_can_be_changed_directly(): void
    {
        $item = AssetChildItem::factory()->typeA()->create(['asset_id' => $this->asset()->id]);

        $item->update([
            'name' => 'STNK Mobil',
            'is_active' => false,
            'interval_type' => IntervalType::FixedYearly,
            'interval_value' => 2,
            'interval_basis' => IntervalBasis::PaidDate,
            'anchor_day' => 17,
            'anchor_month' => 3,
        ]);

        $fresh = $item->fresh();
        $this->assertSame('STNK Mobil', $fresh->name);
        $this->assertFalse($fresh->is_active);
        $this->assertSame(IntervalType::FixedYearly, $fresh->interval_type);
        $this->assertSame(2, $fresh->interval_value);
        $this->assertSame(17, $fresh->anchor_day);
        $this->assertSame(3, $fresh->anchor_month);

        $b = AssetChildItem::factory()->typeB()->create(['asset_id' => $item->asset_id]);
        $b->update(['quantity' => 5]);
        $this->assertSame(5, $b->fresh()->quantity);
    }

    public function test_relations_connect_asset_item_unit_and_status(): void
    {
        $asset = $this->asset();
        $a = AssetChildItem::factory()->typeA()->create(['asset_id' => $asset->id, 'name' => 'KIR']);
        $b = AssetChildItem::factory()->typeB()->create(['asset_id' => $asset->id, 'name' => 'Ban Serep']);

        $this->assertTrue($a->asset->is($asset));
        $this->assertSame(['Ban Serep', 'KIR'], $asset->childItems->pluck('name')->all());
        $this->assertSame($b->master_unit_id, $b->unit->id);
        $this->assertSame($b->master_status_id, $b->status->id);
        $this->assertCount(0, $a->histories);
    }

    public function test_an_item_cannot_be_deleted_permanently(): void
    {
        $item = AssetChildItem::factory()->typeA()->create(['asset_id' => $this->asset()->id]);

        try {
            $item->delete();
            $this->fail('Hapus permanen seharusnya ditolak.');
        } catch (ChildItemException) {
            // diharapkan
        }

        try {
            $item->forceDelete();
            $this->fail('Hapus permanen seharusnya ditolak.');
        } catch (ChildItemException) {
            // diharapkan
        }

        $this->assertNotNull(AssetChildItem::query()->find($item->id));
    }

    public function test_mass_delete_is_refused_including_through_the_relation(): void
    {
        $asset = $this->asset();
        AssetChildItem::factory()->typeA()->create(['asset_id' => $asset->id]);

        foreach ([
            fn () => AssetChildItem::query()->delete(),
            fn () => AssetChildItem::query()->forceDelete(),
            fn () => $asset->childItems()->delete(),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Hapus massal seharusnya ditolak.');
            } catch (ChildItemException) {
                // diharapkan
            }
        }

        $this->assertSame(1, AssetChildItem::query()->count());
    }

    /**
     * @return array<string, array{0: string, 1: mixed}>
     */
    public static function protectedMassUpdates(): array
    {
        return [
            'type' => ['type', 'B'],
            'asset_id' => ['asset_id', '00000000-0000-0000-0000-000000000000'],
            'due_date' => ['due_date', '2026-04-01'],
            'paid_date' => ['paid_date', '2026-04-01'],
            'next_due_date' => ['next_due_date', '2026-04-01'],
            'master_status_id' => ['master_status_id', '00000000-0000-0000-0000-000000000000'],
            'kolom berkualifikasi tabel' => ['asset_child_items.due_date', '2026-04-01'],
        ];
    }

    #[DataProvider('protectedMassUpdates')]
    public function test_mass_update_of_protected_columns_is_refused(string $column, mixed $value): void
    {
        $asset = $this->asset();
        $item = AssetChildItem::factory()->typeA()->create(['asset_id' => $asset->id]);
        $before = $item->fresh()->getAttributes();

        foreach ([
            fn () => AssetChildItem::query()->update([$column => $value]),
            fn () => $asset->childItems()->update([$column => $value]),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail("Update massal {$column} seharusnya ditolak.");
            } catch (ChildItemException) {
                // diharapkan
            }
        }

        $this->assertEquals($before, $item->fresh()->getAttributes());
    }

    public function test_mass_update_of_free_columns_is_accepted(): void
    {
        $asset = $this->asset();
        $item = AssetChildItem::factory()->typeA()->create(['asset_id' => $asset->id]);

        $asset->childItems()->update(['name' => 'KIR', 'is_active' => false, 'anchor_day' => 5, 'interval_value' => 3]);

        $fresh = $item->fresh();
        $this->assertSame('KIR', $fresh->name);
        $this->assertFalse($fresh->is_active);
        $this->assertSame(5, $fresh->anchor_day);
        $this->assertSame(3, $fresh->interval_value);
    }

    public function test_mass_update_of_guarded_columns_is_accepted_only_inside_unlocking(): void
    {
        $item = AssetChildItem::factory()->typeA()->create(['asset_id' => $this->asset()->id]);

        AssetChildItem::unlocking(['due_date'], function (): void {
            AssetChildItem::query()->update(['due_date' => '2026-04-01']);
        });

        $this->assertSame('2026-04-01', $item->fresh()->due_date->toDateString());

        try {
            AssetChildItem::unlocking(['due_date'], function (): void {
                AssetChildItem::query()->update(['paid_date' => '2026-04-02']);
            });
            $this->fail('paid_date tidak dibuka, update massalnya seharusnya ditolak.');
        } catch (ChildItemException) {
            // diharapkan
        }

        // type dan asset_id tidak pernah bisa dibuka, termasuk untuk update massal
        $this->expectException(ChildItemException::class);
        AssetChildItem::query()->update(['type' => 'B']);
    }

    public function test_increment_touching_a_guarded_column_is_refused_but_free_columns_are_accepted(): void
    {
        $item = AssetChildItem::factory()->typeB()->create(['asset_id' => $this->asset()->id]);

        $item->increment('quantity', 3);
        $this->assertSame(5, $item->fresh()->quantity);

        $item->decrement('quantity', 1, ['name' => 'Ban']);
        $this->assertSame(4, $item->fresh()->quantity);

        $this->expectException(ChildItemException::class);
        AssetChildItem::query()->incrementEach(['quantity' => 1], ['due_date' => '2026-04-01']);
    }

    public function test_touching_a_guarded_column_and_upsert_are_refused(): void
    {
        $item = AssetChildItem::factory()->typeA()->create(['asset_id' => $this->asset()->id]);

        $item->touch();
        AssetChildItem::query()->touch();

        try {
            AssetChildItem::query()->touch('due_date');
            $this->fail('touch() pada kolom terjaga seharusnya ditolak.');
        } catch (ChildItemException) {
            // diharapkan
        }

        $this->expectException(ChildItemException::class);
        AssetChildItem::query()->upsert([['id' => $item->id, 'name' => 'x']], ['id'], ['name']);
    }
}
