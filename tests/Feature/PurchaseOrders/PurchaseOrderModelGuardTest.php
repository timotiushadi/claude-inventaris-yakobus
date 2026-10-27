<?php

namespace Tests\Feature\PurchaseOrders;

use App\Enums\PurchaseOrderStatus;
use App\Enums\PurchaseOrderType;
use App\Exceptions\AssetStatusException;
use App\Exceptions\PurchaseOrderException;
use App\Models\Asset;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\TenantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Checkpoint 6.5a, S10 -- penjaga model PO: `status`/`revision`/`active_asset_id`/`assets.active_purchase_order_id`
 * hanya berubah lewat `unlocking()` penulis resminya; kolom definisi beku; "Terbit membeku" (G-195); hapus dan
 * ubah/hapus massal ditolak. Penulis resmi (`PurchaseOrderWriter`, `PurchaseOrderLifecycle`) lahir di tahap 2:
 * `unlocking()` dipanggil langsung di sini hanya untuk membuktikan penjaganya.
 */
class PurchaseOrderModelGuardTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $sy;

    private Tenant $jp;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(TenantSeeder::class);
        $this->sy = Tenant::query()->where('code', 'SY')->firstOrFail();
        $this->jp = Tenant::query()->where('code', 'JP')->firstOrFail();
        app(TenantContext::class)->set($this->sy, remember: false);
    }

    private function draft(): PurchaseOrder
    {
        return PurchaseOrder::factory()->create(['tenant_id' => $this->sy->id]);
    }

    private function item(PurchaseOrder $order, ?Asset $asset = null): PurchaseOrderItem
    {
        return PurchaseOrderItem::factory()->create([
            'purchase_order_id' => $order->id,
            'asset_id' => ($asset ?? Asset::factory()->create(['tenant_id' => $this->sy->id]))->id,
        ]);
    }

    public function test_s10_status_and_revision_cannot_change_outside_unlocking(): void
    {
        $order = $this->draft();

        $order->status = PurchaseOrderStatus::Terbit;
        try {
            $order->save();
            $this->fail('Status berubah tanpa unlocking.');
        } catch (PurchaseOrderException $e) {
            $this->assertNull($e->reason);
            $this->assertStringContainsString('status', $e->getMessage());
        }
        $this->assertSame(PurchaseOrderStatus::Draft, $order->fresh()->status);

        $order = $order->fresh();
        $order->revision = 2;
        $this->expectException(PurchaseOrderException::class);
        $order->save();
    }

    public function test_s10_unlocking_lets_the_named_column_change_and_restores_the_lock_afterwards(): void
    {
        $order = $this->draft();

        PurchaseOrder::unlocking(['status', 'revision'], function () use ($order): void {
            $order->status = PurchaseOrderStatus::Terbit;
            $order->revision = 2;
            $order->save();
        });

        $this->assertSame([PurchaseOrderStatus::Terbit, 2], [$order->fresh()->status, $order->fresh()->revision]);
        $this->assertFalse(PurchaseOrder::isUnlocked('status'), 'Kunci harus pulih sesudah closure.');

        // Kolom yang tidak dibuka tetap terkunci: membuka `revision` tidak membuka `status`.
        $other = $this->draft();
        PurchaseOrder::unlocking(['revision'], function () use ($other): void {
            $other->status = PurchaseOrderStatus::Terbit;
            $this->expectException(PurchaseOrderException::class);
            $other->save();
        });
    }

    public function test_s10_a_column_that_is_not_unlockable_cannot_be_opened(): void
    {
        $this->expectException(PurchaseOrderException::class);
        PurchaseOrder::unlocking(['po_number'], fn () => null);
    }

    public function test_s10_definition_columns_never_change_even_while_a_guarded_column_is_open(): void
    {
        $order = $this->draft();

        foreach ([['po_type', PurchaseOrderType::Insidental], ['po_number', 'SY/PO/R/0099/2026'], ['number_sequence', 99], ['number_year', 2030], ['tenant_id', $this->jp->id]] as [$column, $value]) {
            $fresh = $order->fresh();
            $fresh->{$column} = $value;

            try {
                PurchaseOrder::unlocking(['status', 'revision', 'updated_by'], fn () => $fresh->save());
                $this->fail("{$column} tidak boleh berubah.");
            } catch (PurchaseOrderException $e) {
                $this->assertStringContainsString($column, $e->getMessage());
            }
        }
    }

    public function test_s10_a_draft_body_can_change_but_a_non_draft_is_frozen_except_the_opened_columns(): void
    {
        $draft = $this->draft();
        $draft->note = 'catatan baru';
        $draft->save();
        $this->assertSame('catatan baru', $draft->fresh()->note, 'Kontrol positif: Draft boleh diubah isinya.');

        $issued = PurchaseOrder::factory()->statusOnlyForMapTests(PurchaseOrderStatus::Terbit)->create(['tenant_id' => $this->sy->id]);
        $this->assertSame(PurchaseOrderStatus::Terbit, $issued->fresh()->status);

        $issued = $issued->fresh();
        $issued->note = 'ubah setelah terbit';
        try {
            $issued->save();
            $this->fail('PO yang sudah Terbit tidak boleh diubah isinya.');
        } catch (PurchaseOrderException $e) {
            $this->assertStringContainsString('membeku', $e->getMessage());
        }

        // Membuka `status` tidak membuka `note`.
        try {
            PurchaseOrder::unlocking(['status'], function () use ($issued): void {
                $issued->status = PurchaseOrderStatus::Dibatalkan;
                $issued->save();
            });
            $this->fail('note masih beku walau status dibuka.');
        } catch (PurchaseOrderException $e) {
            $this->assertStringContainsString('membeku', $e->getMessage());
        }

        // Penulis resmi membuka kolom yang berubah, dan itu lolos.
        $clean = $issued->fresh();
        PurchaseOrder::unlocking(['status', 'revision', 'updated_by'], function () use ($clean): void {
            $clean->status = PurchaseOrderStatus::Dibatalkan;
            $clean->save();
        });
        $this->assertSame(PurchaseOrderStatus::Dibatalkan, $clean->fresh()->status);
    }

    public function test_s10_a_new_purchase_order_must_start_as_draft(): void
    {
        $this->expectException(PurchaseOrderException::class);
        PurchaseOrder::factory()->create(['tenant_id' => $this->sy->id, 'status' => PurchaseOrderStatus::Terbit]);
    }

    public function test_s10_a_purchase_order_cannot_be_deleted_one_by_one_or_in_bulk_and_bulk_updates_are_refused(): void
    {
        $order = $this->draft();

        foreach ([
            fn () => $order->delete(),
            fn () => PurchaseOrder::query()->delete(),
            fn () => PurchaseOrder::query()->forceDelete(),
            fn () => PurchaseOrder::query()->update(['note' => 'massal']),
            fn () => PurchaseOrder::query()->increment('revision'),
            fn () => PurchaseOrder::query()->touch(),
            fn () => PurchaseOrder::query()->upsert([['id' => $order->id]], ['id'], ['note']),
        ] as $label => $attempt) {
            try {
                $attempt();
                $this->fail("Percobaan {$label} seharusnya ditolak.");
            } catch (PurchaseOrderException $e) {
                $this->assertNull($e->reason, "Percobaan {$label}: penolakan model, bukan alasan layar.");
            }
        }

        // Update massal juga ditolak di dalam closure unlocking().
        try {
            PurchaseOrder::unlocking(['status'], fn () => PurchaseOrder::query()->update(['status' => PurchaseOrderStatus::Terbit->value]));
            $this->fail('Update massal di dalam unlocking() seharusnya ditolak.');
        } catch (PurchaseOrderException) {
            // diharapkan
        }

        $this->assertSame(PurchaseOrderStatus::Draft, $order->fresh()->status);
        $this->assertSame(1, PurchaseOrder::query()->count());
    }

    public function test_s10_the_item_marker_changes_only_inside_unlocking_and_nothing_else_changes(): void
    {
        $order = $this->draft();
        $item = $this->item($order);

        $item->active_asset_id = $item->asset_id;
        try {
            $item->save();
            $this->fail('active_asset_id berubah tanpa unlocking.');
        } catch (PurchaseOrderException $e) {
            $this->assertStringContainsString('active_asset_id', $e->getMessage());
        }

        $item = $item->fresh();
        PurchaseOrderItem::unlocking(['active_asset_id'], function () use ($item): void {
            $item->active_asset_id = $item->asset_id;
            $item->save();
        });
        $this->assertSame($item->asset_id, $item->fresh()->active_asset_id);
        $this->assertFalse(PurchaseOrderItem::isUnlocked('active_asset_id'));

        // Kolom isi baris tidak pernah berubah (ganti isi = hapus lalu sisip), juga ketika penanda dibuka.
        $item = $item->fresh();
        $item->unit_price = '9.00';
        $this->expectException(PurchaseOrderException::class);
        PurchaseOrderItem::unlocking(['active_asset_id'], fn () => $item->save());
    }

    public function test_s10_an_item_cannot_be_created_already_claimed_nor_for_an_asset_of_another_tenant(): void
    {
        $order = $this->draft();
        $asset = Asset::factory()->create(['tenant_id' => $this->sy->id]);

        try {
            PurchaseOrderItem::factory()->create(['purchase_order_id' => $order->id, 'asset_id' => $asset->id, 'active_asset_id' => $asset->id]);
            $this->fail('Baris baru tidak boleh lahir dengan klaim.');
        } catch (PurchaseOrderException $e) {
            $this->assertStringContainsString('active_asset_id', $e->getMessage());
        }

        $foreign = Asset::factory()->create(['tenant_id' => $this->jp->id]);
        $this->expectException(PurchaseOrderException::class);
        PurchaseOrderItem::factory()->create(['purchase_order_id' => $order->id, 'asset_id' => $foreign->id, 'tenant_id' => $this->sy->id]);
    }

    public function test_s10_an_item_can_be_deleted_only_one_by_one_through_the_draft_marker(): void
    {
        $order = $this->draft();
        $item = $this->item($order);
        $second = $this->item($order);

        try {
            $item->delete();
            $this->fail('Hapus tanpa penanda seharusnya ditolak.');
        } catch (PurchaseOrderException $e) {
            $this->assertNull($e->reason);
        }

        // Hapus massal ditolak walau penanda menyala (jalur relasi dan builder).
        PurchaseOrderItem::deletingForDraft(function () use ($order): void {
            try {
                $order->items()->delete();
                $this->fail('Hapus massal lewat relasi seharusnya ditolak.');
            } catch (PurchaseOrderException) {
                // diharapkan
            }
            try {
                PurchaseOrderItem::query()->forceDelete();
                $this->fail('forceDelete massal seharusnya ditolak.');
            } catch (PurchaseOrderException) {
                // diharapkan
            }
        });
        $this->assertSame(2, PurchaseOrderItem::query()->count());

        PurchaseOrderItem::deletingForDraft(fn () => $item->delete());
        $this->assertSame([$second->id], PurchaseOrderItem::query()->pluck('id')->all());
    }

    public function test_s10_the_asset_marker_is_guarded_and_not_mass_assignable(): void
    {
        $order = $this->draft();
        $asset = Asset::factory()->create(['tenant_id' => $this->sy->id]);

        $asset->active_purchase_order_id = $order->id;
        try {
            $asset->save();
            $this->fail('Penanda aset berubah tanpa unlocking.');
        } catch (AssetStatusException $e) {
            $this->assertStringContainsString('active_purchase_order_id', $e->getMessage());
        }

        // fill() mengabaikannya: kolom tidak ada di #[Fillable].
        $fresh = Asset::query()->findOrFail($asset->id);
        $fresh->fill(['active_purchase_order_id' => $order->id]);
        $this->assertNull($fresh->active_purchase_order_id);
        $fresh->save();
        $this->assertNull($fresh->fresh()->active_purchase_order_id);

        // Hanya di dalam Asset::unlocking(['active_purchase_order_id']).
        $fresh = Asset::query()->findOrFail($asset->id);
        Asset::unlocking(['active_purchase_order_id'], function () use ($fresh, $order): void {
            $fresh->active_purchase_order_id = $order->id;
            $fresh->save();
        });
        $this->assertSame($order->id, $fresh->fresh()->active_purchase_order_id);
    }

    public function test_review_s1_an_asset_cannot_be_born_already_marked_unless_the_marker_is_unlocked(): void
    {
        $order = $this->draft();
        $before = Asset::query()->withoutGlobalScopes()->count();

        try {
            Asset::factory()->create(['tenant_id' => $this->sy->id, 'active_purchase_order_id' => $order->id]);
            $this->fail('Aset tidak boleh lahir sudah bertanda PO aktif (factory).');
        } catch (AssetStatusException $e) {
            $this->assertStringContainsString('active_purchase_order_id', $e->getMessage());
        }

        $attributes = Asset::factory()->raw(['tenant_id' => $this->sy->id, 'active_purchase_order_id' => $order->id]);
        try {
            Asset::forceCreate($attributes);
            $this->fail('Aset tidak boleh lahir sudah bertanda PO aktif (forceCreate).');
        } catch (AssetStatusException) {
            // diharapkan
        }

        $this->assertSame($before, Asset::query()->withoutGlobalScopes()->count(), 'Tidak ada baris yang lahir dari percobaan yang ditolak.');

        // Kontrol positif: di dalam unlocking() sah (jalur resmi).
        $born = Asset::unlocking(['active_purchase_order_id'], fn () => Asset::factory()->create(['tenant_id' => $this->sy->id, 'active_purchase_order_id' => $order->id]));
        $this->assertSame($order->id, $born->fresh()->active_purchase_order_id);
    }

    public function test_review_s1_a_new_asset_carries_the_marker_key_but_a_limited_loader_still_loses_it(): void
    {
        $this->assertArrayHasKey('active_purchase_order_id', (new Asset)->getAttributes());
        $this->assertNull((new Asset)->getAttribute('active_purchase_order_id'));

        $asset = Asset::query()->create(Asset::factory()->raw(['tenant_id' => $this->sy->id]));
        $this->assertArrayHasKey('active_purchase_order_id', $asset->getAttributes(), 'Aset hasil create() membawa kuncinya.');

        // D-5 tidak melemah: newFromBuilder mengganti seluruh atribut dengan isi baris.
        $limited = Asset::query()->select(['id', 'tenant_id'])->findOrFail($asset->id);
        $this->assertArrayNotHasKey('active_purchase_order_id', $limited->getAttributes());
    }

    public function test_review_s2_active_scope_returns_exactly_the_statuses_the_enum_calls_active(): void
    {
        foreach (PurchaseOrderStatus::cases() as $status) {
            PurchaseOrder::factory()->statusOnlyForMapTests($status)->create(['tenant_id' => $this->sy->id]);
        }

        $active = PurchaseOrder::query()->active()->get()->map(fn (PurchaseOrder $order): string => $order->status->value)->sort()->values()->all();
        $expected = collect(PurchaseOrderStatus::cases())->filter(fn (PurchaseOrderStatus $status): bool => $status->isActive())->map(fn (PurchaseOrderStatus $status): string => $status->value)->sort()->values()->all();

        $this->assertCount(3, $expected);
        $this->assertSame($expected, $active);
    }

    public function test_review_s4_the_marker_can_only_copy_the_row_own_asset_id(): void
    {
        $order = $this->draft();
        $item = $this->item($order);
        $stranger = Asset::factory()->create(['tenant_id' => $this->sy->id]);

        $item->active_asset_id = $stranger->id;
        try {
            PurchaseOrderItem::unlocking(['active_asset_id'], fn () => $item->save());
            $this->fail('Baris tidak boleh mengklaim aset lain.');
        } catch (PurchaseOrderException $e) {
            $this->assertStringContainsString('active_asset_id', $e->getMessage());
        }
        $this->assertNull($item->fresh()->active_asset_id);

        // Lahir sudah mengklaim aset LAIN di dalam unlocking(): ditolak; aset sendiri: sah (kontrol positif).
        try {
            PurchaseOrderItem::unlocking(['active_asset_id'], fn () => PurchaseOrderItem::factory()->create([
                'purchase_order_id' => $order->id, 'asset_id' => $stranger->id, 'active_asset_id' => $item->asset_id,
            ]));
            $this->fail('Baris baru tidak boleh lahir dengan klaim atas aset lain.');
        } catch (PurchaseOrderException) {
            // diharapkan
        }
        $own = PurchaseOrderItem::unlocking(['active_asset_id'], fn () => PurchaseOrderItem::factory()->create([
            'purchase_order_id' => $order->id, 'asset_id' => $stranger->id, 'active_asset_id' => $stranger->id,
        ]));
        $this->assertSame($stranger->id, $own->fresh()->active_asset_id);
    }

    public function test_review_s4_items_are_frozen_with_their_purchase_order_for_creation_and_deletion(): void
    {
        $order = $this->draft();
        $item = $this->item($order);

        PurchaseOrder::unlocking(['status', 'revision', 'updated_by'], function () use ($order): void {
            $order->forceFill(['status' => PurchaseOrderStatus::Terbit])->save();
        });

        try {
            $this->item($order);
            $this->fail('Baris baru tidak boleh lahir pada PO yang sudah Terbit.');
        } catch (PurchaseOrderException $e) {
            $this->assertStringContainsString('membeku', $e->getMessage());
        }

        try {
            PurchaseOrderItem::deletingForDraft(fn () => $item->delete());
            $this->fail('Baris PO yang sudah Terbit tidak boleh dibuang.');
        } catch (PurchaseOrderException $e) {
            $this->assertStringContainsString('membeku', $e->getMessage());
        }

        $this->assertSame(1, PurchaseOrderItem::query()->count());
    }

    public function test_review_a_purchase_order_born_without_a_status_gets_a_clear_message(): void
    {
        $order = new PurchaseOrder(['po_number' => 'X', 'po_type' => PurchaseOrderType::Rutin]);

        try {
            $order->save();
            $this->fail('PO tanpa status tidak boleh tersimpan.');
        } catch (PurchaseOrderException $e) {
            $this->assertStringContainsString('Status awal', $e->getMessage());
        }
    }
}
