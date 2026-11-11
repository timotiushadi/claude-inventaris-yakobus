<?php

namespace Tests\Feature\VendorWork;

use App\Exceptions\AppendOnlyRecordException;
use App\Exceptions\VendorWorkException;
use App\Models\Asset;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\VendorWorkItem;
use App\Models\VendorWorkPhoto;
use App\Models\WorkSession;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsVendorWork;
use Tests\TestCase;

/**
 * Checkpoint 6.8a, A13 (bagian model/builder) dan A23 -- penjaga model baris kerja vendor dan foto: kolom definisi tidak pernah
 * berubah, kolom isi-sekali hanya lewat `unlocking()` dan hanya sekali, URGENT wajib bercatatan, hapus ditolak, ubah/hapus
 * massal ditolak (juga di dalam `unlocking()`), hook `creating` mencocokkan tenant dan relasi, serta isolasi tenant. Baris dibuat
 * lewat pabrik (menguji penjaga model); perilaku penulis diuji di `VendorWorkStartTest`.
 */
class VendorWorkModelGuardTest extends TestCase
{
    use BuildsVendorWork, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPurchaseOrders();
    }

    protected function tearDown(): void
    {
        $this->tearDownPurchaseOrders();

        parent::tearDown();
    }

    /**
     * Baris kerja belum selesai di tenant aktif (PO Draft; penjaga model tidak peduli status PO).
     */
    private function workItem(): VendorWorkItem
    {
        $order = PurchaseOrder::factory()->create(['tenant_id' => $this->tenant->id]);
        $row = PurchaseOrderItem::factory()->create(['purchase_order_id' => $order->id, 'tenant_id' => $this->tenant->id]);

        return VendorWorkItem::factory()->create(['purchase_order_item_id' => $row->id]);
    }

    private function dbRow(VendorWorkItem $item): object
    {
        return DB::table('vendor_work_items')->where('id', $item->id)->first();
    }

    private function assertRejected(callable $action, string $messageFragment): void
    {
        try {
            $action();
            $this->fail('Seharusnya ditolak: '.$messageFragment);
        } catch (VendorWorkException $e) {
            $this->assertNull($e->reason, 'Penjaga model bukan penolakan yang tampil ke pengguna.');
            $this->assertStringContainsString($messageFragment, $e->getMessage());
        }
    }

    public function test_a13_definition_columns_never_change_even_inside_unlocking(): void
    {
        $item = $this->workItem();
        $other = $this->workItem();
        $before = $this->dbRow($item);

        foreach ([
            'purchase_order_id' => $other->purchase_order_id,
            'purchase_order_item_id' => $other->purchase_order_item_id,
            'asset_id' => $other->asset_id,
            'started_work_session_id' => $other->started_work_session_id,
            'started_at' => CarbonImmutable::parse('2026-01-01 00:00:00', 'UTC'),
            'tenant_id' => $this->other->id,
        ] as $column => $value) {
            $fresh = VendorWorkItem::query()->findOrFail($item->id);
            $this->assertRejected(function () use ($fresh, $column, $value): void {
                VendorWorkItem::unlocking(VendorWorkItem::GUARDED_COLUMNS, function () use ($fresh, $column, $value): void {
                    $fresh->forceFill([$column => $value])->save();
                });
            }, "[{$column}]");
        }

        $this->assertEquals($before, $this->dbRow($item), 'Tidak ada kolom yang berubah.');
    }

    public function test_a13_finish_columns_change_only_inside_unlocking_and_only_once(): void
    {
        $item = $this->workItem();
        $before = $this->dbRow($item);

        // Tanpa unlocking(): ditolak, baris tidak berubah.
        $this->assertRejected(fn () => $item->forceFill(['finished_at' => CarbonImmutable::now('UTC'), 'finished_work_session_id' => $item->started_work_session_id])->save(), '[finished_at]');
        $this->assertEquals($before, $this->dbRow($item));

        // Satu kolom terbuka tidak membuka kolom lain.
        $this->assertRejected(function () use ($item): void {
            VendorWorkItem::unlocking(['finished_at'], function () use ($item): void {
                $item->forceFill(['finished_at' => CarbonImmutable::now('UTC'), 'finished_work_session_id' => $item->started_work_session_id])->save();
            });
        }, '[finished_work_session_id]');
        $this->assertEquals($before, $this->dbRow($item));

        // Jalur resmi: berhasil sekali.
        $item = VendorWorkItem::query()->findOrFail($item->id);
        VendorWorkItem::unlocking(VendorWorkItem::GUARDED_COLUMNS, function () use ($item): void {
            $item->forceFill(['finished_at' => CarbonImmutable::now('UTC'), 'finished_work_session_id' => $item->started_work_session_id, 'work_note' => 'Selesai'])->save();
        });
        $done = $this->dbRow($item);
        $this->assertNotNull($done->finished_at);
        $this->assertSame('Selesai', $done->work_note);

        // Kedua kali, juga di dalam unlocking(): ditolak, nilai pertama bertahan.
        $again = VendorWorkItem::query()->findOrFail($item->id);
        $this->assertRejected(function () use ($again): void {
            VendorWorkItem::unlocking(VendorWorkItem::GUARDED_COLUMNS, function () use ($again): void {
                $again->forceFill(['work_note' => 'Diubah'])->save();
            });
        }, 'sudah selesai');
        $this->assertEquals($done, $this->dbRow($item));
    }

    public function test_a13_urgent_requires_a_note_and_a_note_requires_urgent_and_finish_columns_come_together(): void
    {
        $item = $this->workItem();
        $before = $this->dbRow($item);
        $finish = function (array $values) use ($item): void {
            $fresh = VendorWorkItem::query()->findOrFail($item->id);
            VendorWorkItem::unlocking(VendorWorkItem::GUARDED_COLUMNS, function () use ($fresh, $values): void {
                $fresh->forceFill($values)->save();
            });
        };
        $at = CarbonImmutable::now('UTC');

        $this->assertRejected(fn () => $finish(['finished_at' => $at, 'finished_work_session_id' => $item->started_work_session_id, 'is_unrepairable' => true, 'urgent_note' => null]), 'URGENT');
        $this->assertRejected(fn () => $finish(['finished_at' => $at, 'finished_work_session_id' => $item->started_work_session_id, 'is_unrepairable' => true, 'urgent_note' => '   ']), 'URGENT');
        $this->assertRejected(fn () => $finish(['finished_at' => $at, 'finished_work_session_id' => $item->started_work_session_id, 'is_unrepairable' => false, 'urgent_note' => 'Catatan tanpa centang']), 'URGENT');
        $this->assertRejected(fn () => $finish(['finished_at' => $at, 'finished_work_session_id' => null]), 'bersama');
        $this->assertRejected(fn () => $finish(['work_note' => 'Catatan tanpa selesai']), 'bersama');
        $this->assertEquals($before, $this->dbRow($item), 'Semua penolakan tidak menulis apa pun.');

        // Kontrol positif: URGENT bercatatan lolos.
        $finish(['finished_at' => $at, 'finished_work_session_id' => $item->started_work_session_id, 'is_unrepairable' => true, 'urgent_note' => 'Kompresor rusak']);
        $this->assertSame('Kompresor rusak', $this->dbRow($item)->urgent_note);
        $this->assertSame(1, (int) $this->dbRow($item)->is_unrepairable);
    }

    public function test_a13_unknown_unlock_columns_are_refused(): void
    {
        $this->assertRejected(fn () => VendorWorkItem::unlocking(['started_at'], fn () => 1), '[started_at]');
        $this->assertRejected(fn () => VendorWorkItem::unlocking(['finished_at', 'asset_id'], fn () => 1), '[asset_id]');
    }

    public function test_a13_mass_writes_and_deletes_are_refused_even_inside_unlocking(): void
    {
        $item = $this->workItem();
        $before = $this->dbRow($item);

        $this->assertRejected(fn () => VendorWorkItem::query()->update(['work_note' => 'massal']), 'massal');
        $this->assertRejected(fn () => VendorWorkItem::query()->whereKey($item->id)->update(['finished_at' => now()]), 'massal');
        $this->assertRejected(function () use ($item): void {
            VendorWorkItem::unlocking(VendorWorkItem::GUARDED_COLUMNS, function () use ($item): void {
                VendorWorkItem::query()->whereKey($item->id)->update(['finished_at' => now(), 'finished_work_session_id' => $item->started_work_session_id]);
            });
        }, 'massal');
        $this->assertRejected(fn () => VendorWorkItem::query()->increment('is_unrepairable'), 'massal');
        $this->assertRejected(fn () => VendorWorkItem::query()->touch(), 'massal');
        $this->assertRejected(fn () => VendorWorkItem::query()->delete(), 'massal');
        $this->assertRejected(fn () => VendorWorkItem::query()->forceDelete(), 'massal');
        $this->assertRejected(fn () => $item->purchaseOrderItem->vendorWorkItem()->update(['work_note' => 'lewat relasi']), 'massal');
        $this->assertRejected(fn () => $item->delete(), 'tidak dapat dihapus');
        $this->assertRejected(fn () => $item->forceDelete(), 'tidak dapat dihapus');

        $this->assertEquals($before, $this->dbRow($item));
        $this->assertSame(1, DB::table('vendor_work_items')->count());
    }

    public function test_a13_a_new_row_must_start_unfinished_and_match_its_purchase_order_row(): void
    {
        $item = $this->workItem();
        $row = PurchaseOrderItem::query()->findOrFail($item->purchase_order_item_id);
        $otherAsset = Asset::factory()->create(['tenant_id' => $this->tenant->id]);
        $order = PurchaseOrder::factory()->create(['tenant_id' => $this->tenant->id]);
        $freshRow = PurchaseOrderItem::factory()->create(['purchase_order_id' => $order->id, 'tenant_id' => $this->tenant->id]);
        $session = WorkSession::factory()->create(['purchase_order_id' => $order->id]);
        $base = [
            'purchase_order_id' => $order->id,
            'purchase_order_item_id' => $freshRow->id,
            'asset_id' => $freshRow->asset_id,
            'started_at' => CarbonImmutable::now('UTC'),
            'started_work_session_id' => $session->id,
        ];

        // Lahir sudah selesai: ditolak.
        $this->assertRejected(function () use ($base): void {
            $new = new VendorWorkItem($base);
            $new->finished_at = CarbonImmutable::now('UTC');
            $new->save();
        }, '[finished_at]');

        // Aset bukan aset baris PO-nya, dan baris PO milik PO lain: ditolak.
        $this->assertRejected(fn () => (new VendorWorkItem([...$base, 'asset_id' => $otherAsset->id]))->save(), 'baris PO');
        $this->assertRejected(fn () => (new VendorWorkItem([...$base, 'purchase_order_item_id' => $row->id]))->save(), 'baris PO');
        $this->assertSame(1, DB::table('vendor_work_items')->count());

        // Kontrol positif: bentuk yang sama, benar, tersimpan.
        (new VendorWorkItem($base))->save();
        $this->assertSame(2, DB::table('vendor_work_items')->count());
    }

    /**
     * @return array{order: PurchaseOrder, row: PurchaseOrderItem, session: WorkSession, attributes: array<string, mixed>} bahan baris kerja sah di tenant aktif
     */
    private function validParts(): array
    {
        $order = PurchaseOrder::factory()->create(['tenant_id' => $this->tenant->id]);
        $row = PurchaseOrderItem::factory()->create(['purchase_order_id' => $order->id, 'tenant_id' => $this->tenant->id]);
        $session = WorkSession::factory()->create(['purchase_order_id' => $order->id]);

        return ['order' => $order, 'row' => $row, 'session' => $session, 'attributes' => [
            'purchase_order_id' => $order->id, 'purchase_order_item_id' => $row->id, 'asset_id' => $row->asset_id,
            'started_at' => CarbonImmutable::now('UTC'), 'started_work_session_id' => $session->id,
        ]];
    }

    public function test_a23_each_tenant_source_of_a_new_row_is_compared_on_its_own(): void
    {
        ['attributes' => $base] = $this->validParts();
        $foreignOrder = PurchaseOrder::factory()->create(['tenant_id' => $this->other->id]);
        $foreignAsset = Asset::factory()->create(['tenant_id' => $this->other->id]);
        $foreignSession = WorkSession::factory()->create(['purchase_order_id' => $foreignOrder->id]);

        // Tepat SATU sumber dari tenant lain per kasus; dua sumber lain dan tenant baris sama (tenant aktif).
        foreach ([
            'hanya PO' => ['purchase_order_id' => $foreignOrder->id],
            'hanya aset' => ['asset_id' => $foreignAsset->id],
            'hanya sesi' => ['started_work_session_id' => $foreignSession->id],
        ] as $label => $override) {
            $this->assertRejected(fn () => (new VendorWorkItem([...$base, ...$override]))->save(), 'Tenant pekerjaan vendor');
            $this->assertSame(0, DB::table('vendor_work_items')->count(), $label);
        }

        // Tenant baris sendiri berbeda dari ketiganya.
        $this->assertRejected(function () use ($base): void {
            $new = new VendorWorkItem($base);
            $new->tenant_id = $this->other->id;
            $new->save();
        }, 'Tenant pekerjaan vendor');
        $this->assertSame(0, DB::table('vendor_work_items')->count());

        // Kontrol positif: semuanya sumber tenant aktif -> tersimpan.
        (new VendorWorkItem($base))->save();
        $this->assertSame(1, DB::table('vendor_work_items')->count());
    }

    public function test_a23_the_started_session_must_belong_to_the_same_order(): void
    {
        ['attributes' => $base] = $this->validParts();
        $sameTenantOtherOrder = PurchaseOrder::factory()->create(['tenant_id' => $this->tenant->id]);
        $strangerSession = WorkSession::factory()->create(['purchase_order_id' => $sameTenantOtherOrder->id]);

        $this->assertRejected(fn () => (new VendorWorkItem([...$base, 'started_work_session_id' => $strangerSession->id]))->save(), 'baris PO');
        $this->assertSame(0, DB::table('vendor_work_items')->count());
    }

    public function test_a23_the_finishing_session_is_compared_on_tenant_and_order(): void
    {
        $item = $this->workItem();
        $before = $this->dbRow($item);
        $foreignOrder = PurchaseOrder::factory()->create(['tenant_id' => $this->other->id]);
        $foreignSession = WorkSession::factory()->create(['purchase_order_id' => $foreignOrder->id]);
        $sameTenantOtherOrder = PurchaseOrder::factory()->create(['tenant_id' => $this->tenant->id]);
        $strangerSession = WorkSession::factory()->create(['purchase_order_id' => $sameTenantOtherOrder->id]);
        $finish = function (string $sessionId) use ($item): void {
            $fresh = VendorWorkItem::query()->findOrFail($item->id);
            VendorWorkItem::unlocking(VendorWorkItem::GUARDED_COLUMNS, function () use ($fresh, $sessionId): void {
                $fresh->forceFill(['finished_at' => CarbonImmutable::now('UTC'), 'finished_work_session_id' => $sessionId])->save();
            });
        };

        $this->assertRejected(fn () => $finish($foreignSession->id), 'Tenant pekerjaan vendor');
        $this->assertRejected(fn () => $finish($strangerSession->id), 'baris PO');
        $this->assertEquals($before, $this->dbRow($item));

        // Kontrol positif: sesi PO yang sama boleh menyelesaikan.
        $finish($item->started_work_session_id);
        $this->assertSame($item->started_work_session_id, $this->dbRow($item)->finished_work_session_id);
    }

    public function test_a23_each_tenant_source_of_a_photo_is_compared_on_its_own(): void
    {
        $item = $this->workItem();
        $foreignItem = VendorWorkItem::factory()->create();
        $this->assertNotSame($this->tenant->id, $foreignItem->tenant_id, 'Prasyarat: baris kerja tenant lain.');
        $base = ['vendor_work_item_id' => $item->id, 'work_session_id' => $item->started_work_session_id, 'kind' => 'before', 'path' => 'x.jpg', 'byte_size' => 1];

        foreach ([
            'hanya baris kerja' => ['vendor_work_item_id' => $foreignItem->id],
            'hanya sesi' => ['work_session_id' => $foreignItem->started_work_session_id],
        ] as $label => $override) {
            $this->assertRejected(fn () => (new VendorWorkPhoto([...$base, ...$override]))->save(), 'Tenant pekerjaan vendor');
            $this->assertSame(0, DB::table('vendor_work_photos')->count(), $label);
        }

        $this->assertRejected(function () use ($base): void {
            $photo = new VendorWorkPhoto($base);
            $photo->tenant_id = $this->other->id;
            $photo->save();
        }, 'Tenant pekerjaan vendor');

        // Sesi tenant sama tetapi PO lain: ditolak sebagai relasi.
        $otherOrder = PurchaseOrder::factory()->create(['tenant_id' => $this->tenant->id]);
        $strangerSession = WorkSession::factory()->create(['purchase_order_id' => $otherOrder->id]);
        $this->assertRejected(fn () => (new VendorWorkPhoto([...$base, 'work_session_id' => $strangerSession->id]))->save(), 'baris PO');
        $this->assertSame(0, DB::table('vendor_work_photos')->count());

        // Kontrol positif.
        (new VendorWorkPhoto($base))->save();
        $this->assertSame(1, DB::table('vendor_work_photos')->count());
    }

    public function test_a23_rows_of_another_tenant_are_invisible_but_visible_in_their_own_context(): void
    {
        $mine = $this->workItem();
        $mine->photos()->create(['work_session_id' => $mine->started_work_session_id, 'kind' => 'before', 'path' => 'mine.jpg', 'byte_size' => 5]);

        app(TenantContext::class)->set($this->other, remember: false);
        $orderB = PurchaseOrder::factory()->create(['tenant_id' => $this->other->id]);
        $rowB = PurchaseOrderItem::factory()->create(['purchase_order_id' => $orderB->id, 'tenant_id' => $this->other->id]);
        $theirs = VendorWorkItem::factory()->create(['purchase_order_item_id' => $rowB->id]);
        $theirs->photos()->create(['work_session_id' => $theirs->started_work_session_id, 'kind' => 'after', 'path' => 'theirs.jpg', 'byte_size' => 5]);

        // Kontrol positif: di konteks tenant B yang terlihat hanya miliknya.
        $this->assertSame([$theirs->id], VendorWorkItem::query()->pluck('id')->all());
        $this->assertSame(['theirs.jpg'], VendorWorkPhoto::query()->pluck('path')->all());
        $this->assertSame($this->other->id, $theirs->tenant_id);

        app(TenantContext::class)->set($this->tenant, remember: false);
        $this->assertSame([$mine->id], VendorWorkItem::query()->pluck('id')->all());
        $this->assertSame(['mine.jpg'], VendorWorkPhoto::query()->pluck('path')->all());
        $this->assertNull(VendorWorkItem::query()->find($theirs->id));
        $this->assertSame(2, VendorWorkItem::query()->withoutGlobalScopes()->count());
    }

    public function test_a13_photos_are_append_only(): void
    {
        $item = $this->workItem();
        $photo = $item->photos()->create(['work_session_id' => $item->started_work_session_id, 'kind' => 'before', 'path' => 'a.jpg', 'byte_size' => 10]);
        $before = DB::table('vendor_work_photos')->where('id', $photo->id)->first();

        foreach ([
            fn () => $photo->forceFill(['path' => 'b.jpg'])->save(),
            fn () => $photo->delete(),
            fn () => VendorWorkPhoto::query()->update(['path' => 'x']),
            fn () => VendorWorkPhoto::query()->delete(),
            fn () => $item->photos()->delete(),
        ] as $action) {
            try {
                $action();
                $this->fail('Foto hanya-tambah: ubah/hapus harus ditolak.');
            } catch (AppendOnlyRecordException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertEquals($before, DB::table('vendor_work_photos')->where('id', $photo->id)->first());
        $this->assertSame('before', $photo->fresh()->kind->value);
    }
}
