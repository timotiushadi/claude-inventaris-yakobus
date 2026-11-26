<?php

namespace Tests\Feature\VendorWork;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Checkpoint 6.8a, A1 -- bentuk dua migrasi pekerjaan vendor (`2026_11_11_01000{1,2}`): kolom PERSIS berurut, nama indeks dan
 * jenisnya (UNIQUE `vwi_item_unique`), kunci asing RESTRICT ke tabel yang benar, tanpa kolom di luar rencana (mis. biaya vendor
 * dan Jenis Pekerjaan sengaja tidak ada, Q-6.8-6), serta naik-turun-naik bersih. Bukti naik-turun di MySQL ada di grup `mysql`.
 */
class VendorWorkSchemaTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, bool> nama indeks => unik
     */
    private function indexes(string $table): array
    {
        return collect(Schema::getIndexes($table))
            ->reject(fn (array $index): bool => $index['primary'])
            ->mapWithKeys(fn (array $index): array => [$index['name'] => $index['unique']])
            ->all();
    }

    /**
     * @return list<string>
     */
    private function columnsOf(string $index, string $table): array
    {
        return collect(Schema::getIndexes($table))->firstWhere('name', $index)['columns'];
    }

    /**
     * @return array<string, string> kolom kunci asing => "tabel induk:on delete"
     */
    private function foreignKeys(string $table): array
    {
        return collect(Schema::getForeignKeys($table))
            ->mapWithKeys(fn (array $key): array => [implode(',', $key['columns']) => $key['foreign_table'].':'.strtolower((string) $key['on_delete'])])
            ->sortKeys()
            ->all();
    }

    public function test_a1_vendor_work_items_has_exactly_the_documented_columns_in_order_and_indexes(): void
    {
        $this->assertSame([
            'id', 'tenant_id', 'purchase_order_id', 'purchase_order_item_id', 'asset_id', 'started_at', 'started_work_session_id',
            'finished_at', 'finished_work_session_id', 'work_note', 'is_unrepairable', 'urgent_note', 'created_at', 'updated_at',
        ], Schema::getColumnListing('vendor_work_items'));

        foreach (['cost', 'master_work_type_id', 'total_price'] as $forbidden) {
            $this->assertNotContains($forbidden, Schema::getColumnListing('vendor_work_items'), "Kolom {$forbidden} sengaja tidak ada (Q-6.8-6).");
        }

        $indexes = $this->indexes('vendor_work_items');
        $this->assertEqualsCanonicalizing(['vwi_item_unique', 'vwi_po_finished_idx', 'vwi_tenant_asset_idx', 'vwi_asset_idx', 'vwi_started_ws_idx', 'vwi_finished_ws_idx'], array_keys($indexes), 'Himpunan nama indeks PERSIS.');
        $this->assertFalse($indexes['vwi_asset_idx']);
        $this->assertSame(['asset_id'], $this->columnsOf('vwi_asset_idx', 'vendor_work_items'));
        $this->assertTrue($indexes['vwi_item_unique']);
        $this->assertFalse($indexes['vwi_po_finished_idx']);
        $this->assertFalse($indexes['vwi_tenant_asset_idx']);
        $this->assertFalse($indexes['vwi_started_ws_idx']);
        $this->assertFalse($indexes['vwi_finished_ws_idx']);
        $this->assertSame(['purchase_order_item_id'], $this->columnsOf('vwi_item_unique', 'vendor_work_items'));
        $this->assertSame(['purchase_order_id', 'finished_at'], $this->columnsOf('vwi_po_finished_idx', 'vendor_work_items'));
        $this->assertSame(['tenant_id', 'asset_id'], $this->columnsOf('vwi_tenant_asset_idx', 'vendor_work_items'));
        $this->assertSame(['started_work_session_id'], $this->columnsOf('vwi_started_ws_idx', 'vendor_work_items'));
        $this->assertSame(['finished_work_session_id'], $this->columnsOf('vwi_finished_ws_idx', 'vendor_work_items'));

        $this->assertSame([
            'asset_id' => 'assets:restrict',
            'finished_work_session_id' => 'work_sessions:restrict',
            'purchase_order_id' => 'purchase_orders:restrict',
            'purchase_order_item_id' => 'purchase_order_items:restrict',
            'started_work_session_id' => 'work_sessions:restrict',
            'tenant_id' => 'tenants:restrict',
        ], $this->foreignKeys('vendor_work_items'));
    }

    public function test_a1_vendor_work_photos_has_the_documented_shape_without_updated_at(): void
    {
        $this->assertSame([
            'id', 'tenant_id', 'vendor_work_item_id', 'work_session_id', 'kind', 'path', 'byte_size', 'created_at',
        ], Schema::getColumnListing('vendor_work_photos'));

        $indexes = $this->indexes('vendor_work_photos');
        $this->assertEqualsCanonicalizing(['vwp_item_kind_idx', 'vwp_ws_idx', 'vwp_tenant_idx'], array_keys($indexes), 'Himpunan nama indeks PERSIS.');
        $this->assertFalse($indexes['vwp_tenant_idx']);
        $this->assertSame(['tenant_id'], $this->columnsOf('vwp_tenant_idx', 'vendor_work_photos'));
        $this->assertFalse($indexes['vwp_item_kind_idx']);
        $this->assertFalse($indexes['vwp_ws_idx']);
        $this->assertSame(['vendor_work_item_id', 'kind'], $this->columnsOf('vwp_item_kind_idx', 'vendor_work_photos'));
        $this->assertSame(['work_session_id'], $this->columnsOf('vwp_ws_idx', 'vendor_work_photos'));

        $this->assertSame([
            'tenant_id' => 'tenants:restrict',
            'vendor_work_item_id' => 'vendor_work_items:restrict',
            'work_session_id' => 'work_sessions:restrict',
        ], $this->foreignKeys('vendor_work_photos'));
    }

    public function test_a1_the_two_migrations_roll_back_and_migrate_up_again_cleanly(): void
    {
        $paths = [
            // 6.9a: usulan status vendor merujuk `vendor_work_items` (RESTRICT); digulung PALING dulu (Tindak Lanjut sebelum usulan).
            // 6.11a: kolom Konfirmasi PO (kunci asing ke users) ikut tabel `purchase_orders`; digulung PALING dulu.
            // 6.11c: pembayaran PO merujuk `purchase_orders` (RESTRICT); digulung PALING dulu.
            'database/migrations/2026_11_19_010001_create_purchase_order_payments_table.php',
            'database/migrations/2026_11_18_010001_add_confirmation_columns_to_purchase_orders_table.php',
            'database/migrations/2026_11_16_010001_add_auto_rejection_to_vendor_status_proposals.php',
            'database/migrations/2026_11_15_010002_create_follow_up_items_table.php',
            'database/migrations/2026_11_15_010001_create_vendor_status_proposals_table.php',
            'database/migrations/2026_11_11_010002_create_vendor_work_photos_table.php',
            'database/migrations/2026_11_11_010001_create_vendor_work_items_table.php',
        ];

        foreach ($paths as $path) {
            $this->assertSame(0, Artisan::call('migrate:rollback', ['--path' => $path, '--force' => true]), "rollback {$path}\n".Artisan::output());
        }

        $this->assertFalse(Schema::hasTable('vendor_work_photos'));
        $this->assertFalse(Schema::hasTable('vendor_work_items'));
        $this->assertTrue(Schema::hasTable('work_sessions'), 'Tabel sesi tidak ikut tergulung.');

        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]), Artisan::output());

        $this->assertTrue(Schema::hasTable('vendor_work_items'));
        $this->assertTrue(Schema::hasTable('vendor_work_photos'));
        $this->assertTrue($this->indexes('vendor_work_items')['vwi_item_unique']);
        $this->assertArrayHasKey('vwp_item_kind_idx', $this->indexes('vendor_work_photos'));
    }
}
