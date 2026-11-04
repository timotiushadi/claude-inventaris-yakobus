<?php

namespace Tests\Feature\PurchaseOrders;

use App\Exceptions\PurchaseOrderException;
use App\Models\PurchaseOrder;
use App\Support\PurchaseOrders\PurchaseOrderFiles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use LogicException;
use Tests\Concerns\BuildsPurchaseOrders;
use Tests\TestCase;

/**
 * Checkpoint 6.6a, D1 sampai D3 -- kolom `purchase_orders.signed_scan_path` (DA-2, ST-P5): bentuk skema, penjaga model
 * (terjaga, diisi SEKALI, tidak berubah walau di dalam `unlocking()`), dan `PurchaseOrderFiles` (jalur, kepemilikan,
 * penjaga disk publik DA-8).
 */
class PurchaseOrderSignedScanTest extends TestCase
{
    use BuildsPurchaseOrders, RefreshDatabase;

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

    public function test_d1_the_signed_scan_column_exists_is_nullable_and_adds_no_index(): void
    {
        $column = collect(Schema::getColumns('purchase_orders'))->firstWhere('name', 'signed_scan_path');

        $this->assertNotNull($column, 'Kolom signed_scan_path harus ada.');
        $this->assertTrue($column['nullable']);
        $this->assertStringContainsString('varchar', strtolower($column['type']));

        foreach (Schema::getIndexes('purchase_orders') as $index) {
            $this->assertNotContains('signed_scan_path', $index['columns'], "Indeks {$index['name']} tidak boleh memuat signed_scan_path.");
        }
    }

    public function test_d2_the_model_guard_blocks_a_direct_write_allows_one_fill_and_blocks_any_later_change(): void
    {
        $order = $this->makeDraft([$this->poAsset()]);
        $this->assertNull($order->signed_scan_path);

        // (a) Tulis langsung di Draft ditolak penjaga kolom terjaga (bukan "membeku sesudah Draft").
        $order->signed_scan_path = 'purchase-orders/x.pdf';

        try {
            $order->save();
            $this->fail('Tulis langsung ke signed_scan_path seharusnya ditolak.');
        } catch (PurchaseOrderException $e) {
            $this->assertNull($e->reason);
            $this->assertStringContainsString('signed_scan_path', $e->getMessage());
            $this->assertStringContainsString('PurchaseOrderLifecycle', $e->getMessage());
        }

        $this->assertNull(DB::table('purchase_orders')->where('id', $order->id)->value('signed_scan_path'));

        // (b) Di dalam unlocking() bisa diisi sekali.
        $order = PurchaseOrder::query()->findOrFail($order->id);
        PurchaseOrder::unlocking(['signed_scan_path'], function () use ($order): void {
            $order->signed_scan_path = 'purchase-orders/a.pdf';
            $order->save();
        });
        $this->assertSame('purchase-orders/a.pdf', DB::table('purchase_orders')->where('id', $order->id)->value('signed_scan_path'));

        // (c) Mengubah nilai yang sudah terisi ditolak, juga di dalam unlocking(); mengosongkan pun ditolak.
        foreach (['purchase-orders/b.pdf', null] as $replacement) {
            $order = PurchaseOrder::query()->findOrFail($order->id);

            try {
                PurchaseOrder::unlocking(['signed_scan_path'], function () use ($order, $replacement): void {
                    $order->signed_scan_path = $replacement;
                    $order->save();
                });
                $this->fail('Mengubah signed_scan_path yang terisi seharusnya ditolak.');
            } catch (PurchaseOrderException $e) {
                $this->assertStringContainsString('tidak dapat diganti', $e->getMessage());
            }
        }

        $this->assertSame('purchase-orders/a.pdf', DB::table('purchase_orders')->where('id', $order->id)->value('signed_scan_path'));
    }

    public function test_d2_a_new_row_cannot_be_created_with_a_signed_path_outside_unlocking(): void
    {
        $this->expectException(PurchaseOrderException::class);

        PurchaseOrder::factory()->create(['tenant_id' => $this->tenant->id, 'mitra_id' => $this->vendor->id, 'signed_scan_path' => 'purchase-orders/x.pdf']);
    }

    public function test_d3_the_stored_path_has_the_documented_shape_on_the_configured_private_disk(): void
    {
        // Disk disamakan dengan config, BUKAN 'local': berkas yang mendarat di disk lain = test merah.
        config(['filesystems.disks.po_private' => ['driver' => 'local', 'root' => storage_path('framework/testing/disks/po_private'), 'throw' => false], 'inventory.purchase_order_disk' => 'po_private']);
        Storage::fake('po_private');
        Storage::fake('local');

        $order = $this->makeDraft([$this->poAsset()]);
        $path = app(PurchaseOrderFiles::class)->storeSigned(UploadedFile::fake()->create('scan.pdf', 20, 'application/pdf'), $order->tenant_id, $order->id);

        $this->assertSame(1, preg_match('#^purchase-orders/'.$order->tenant_id.'/'.$order->id.'-[0-9a-f-]{36}-signed\.pdf$#', $path), $path);
        $this->assertTrue(Storage::disk('po_private')->exists($path));
        $this->assertFalse(Storage::disk('local')->exists($path), 'Berkas harus mendarat di disk konfigurasi, bukan di local.');
        $this->assertTrue(PurchaseOrderFiles::belongsToOrder($path, $order->tenant_id, $order->id));

        // Dua unggahan tidak saling menimpa (akhiran uuid).
        $second = app(PurchaseOrderFiles::class)->storeSigned(UploadedFile::fake()->create('scan.pdf', 20, 'application/pdf'), $order->tenant_id, $order->id);
        $this->assertNotSame($path, $second);
        $this->assertCount(2, Storage::disk('po_private')->allFiles('purchase-orders/'.$order->tenant_id));
    }

    public function test_d3_ownership_is_read_from_the_path_and_rejects_every_other_shape(): void
    {
        $tenantId = $this->tenant->id;
        $orderId = (string) Str::uuid7();
        $good = "purchase-orders/{$tenantId}/{$orderId}-".Str::uuid7().'-signed.pdf';

        $this->assertTrue(PurchaseOrderFiles::belongsToOrder($good, $tenantId, $orderId));
        $this->assertTrue(PurchaseOrderFiles::belongsToOrder(str_replace('.pdf', '.PNG', $good), $tenantId, $orderId), 'Ekstensi tidak peka huruf besar-kecil.');

        $bad = [
            'tenant lain' => [$good, (string) Str::uuid7(), $orderId],
            'PO lain' => [$good, $tenantId, (string) Str::uuid7()],
            'jalur penawaran' => ["purchase-orders/{$tenantId}/".Str::uuid7().'-offer.pdf', $tenantId, $orderId],
            'penawaran berawalan id PO' => ["purchase-orders/{$tenantId}/{$orderId}-".Str::uuid7().'-offer.pdf', $tenantId, $orderId],
            'menyusuri direktori' => ["purchase-orders/{$tenantId}/../{$orderId}-".Str::uuid7().'-signed.pdf', $tenantId, $orderId],
            'awalan jalur dibelokkan' => ["x/purchase-orders/{$tenantId}/{$orderId}-".Str::uuid7().'-signed.pdf', $tenantId, $orderId],
            'ekstensi tidak diizinkan' => ["purchase-orders/{$tenantId}/{$orderId}-".Str::uuid7().'-signed.exe', $tenantId, $orderId],
            'akhiran tambahan' => [$good.'.php', $tenantId, $orderId],
            'akhiran newline' => [$good."\n", $tenantId, $orderId],
            'bukan teks' => [null, $tenantId, $orderId],
        ];

        foreach ($bad as $label => [$path, $tenant, $order]) {
            $this->assertFalse(PurchaseOrderFiles::belongsToOrder($path, $tenant, $order), $label);
        }
    }

    public function test_d3_a_public_disk_is_refused_by_name_or_by_visibility_but_a_private_one_passes(): void
    {
        config(['inventory.purchase_order_disk' => 'local']);
        $this->assertSame('local', PurchaseOrderFiles::disk());

        // Nama `public` ditolak walau kunci visibility-nya hilang dari konfigurasi (penjaga nama berdiri sendiri).
        config(['inventory.purchase_order_disk' => 'public', 'filesystems.disks.public.visibility' => null]);

        try {
            PurchaseOrderFiles::disk();
            $this->fail('Disk bernama public seharusnya ditolak.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('[public]', $e->getMessage());
        }

        // Disk bernama lain tetapi berkunci publik juga ditolak.
        config(['inventory.purchase_order_disk' => 'po_visible', 'filesystems.disks.po_visible' => ['driver' => 'local', 'root' => storage_path('framework/testing/disks/po_visible'), 'visibility' => 'public']]);

        try {
            PurchaseOrderFiles::disk();
            $this->fail('Disk ber-visibility public seharusnya ditolak.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('[po_visible]', $e->getMessage());
        }
    }
}
