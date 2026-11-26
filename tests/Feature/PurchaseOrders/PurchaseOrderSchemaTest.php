<?php

namespace Tests\Feature\PurchaseOrders;

use App\Models\Asset;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Checkpoint 6.5a, S1 -- bentuk lima migrasi PO (`2026_10_28_01000{1..5}`): kolom dan indeks PERSIS, tidak ada kolom
 * pembayaran atau invoice (G-196; kolom berkas bertanda tangan lahir di 6.6a, `2026_10_28_010006`, dijaga
 * `PurchaseOrderSignedScanTest`), UNIQUE `active_asset_id` (G-195) menerima banyak NULL tetapi menolak
 * nilai ganda, dan seluruh migrasi PO (tujuh) dan sesi kerja (tiga, 6.7a) bisa digulung lalu dinaikkan bersih. Bukti naik-turun di MySQL (nama indeks, galat
 * 1553, FK) ada di grup `mysql` (M78); SQLite hanya membuktikan bentuk.
 */
class PurchaseOrderSchemaTest extends TestCase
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

    public function test_s1_purchase_orders_has_exactly_the_documented_columns_and_indexes(): void
    {
        $this->assertEqualsCanonicalizing([
            'id', 'tenant_id', 'po_number', 'po_type', 'number_year', 'number_sequence', 'subject', 'planned_start_date', 'planned_end_date', 'mitra_id', 'status',
            'problem_description', 'note', 'offer_path', 'signed_scan_path', 'confirmation_issued_at', 'confirmation_issued_by', 'confirmation_me_name', 'confirmation_scan_path', 'revision', 'created_by', 'updated_by', 'created_at', 'updated_at',
        ], Schema::getColumnListing('purchase_orders'));

        $indexes = $this->indexes('purchase_orders');
        $this->assertTrue($indexes['po_tenant_number_unique']);
        $this->assertTrue($indexes['po_tenant_type_year_seq_unique']);
        $this->assertFalse($indexes['po_tenant_status_idx']);
        $this->assertSame(['tenant_id', 'po_number'], $this->columnsOf('po_tenant_number_unique', 'purchase_orders'));
        $this->assertSame(['tenant_id', 'po_type', 'number_year', 'number_sequence'], $this->columnsOf('po_tenant_type_year_seq_unique', 'purchase_orders'));
        $this->assertSame(['tenant_id', 'status'], $this->columnsOf('po_tenant_status_idx', 'purchase_orders'));
    }

    public function test_s1_no_payment_or_invoice_column_exists_anywhere(): void
    {
        foreach (['purchase_orders', 'purchase_order_items', 'po_number_counters', 'purchase_order_status_events'] as $table) {
            $columns = Schema::getColumnListing($table);

            foreach (['payment_status', 'invoice_path'] as $forbidden) {
                $this->assertNotContains($forbidden, $columns, "Kolom {$forbidden} tidak boleh ada di {$table} (G-196).");
            }
        }
    }

    public function test_s1_the_other_tables_and_the_asset_column_have_the_documented_shape(): void
    {
        $this->assertEqualsCanonicalizing([
            'id', 'tenant_id', 'purchase_order_id', 'asset_id', 'unit_price', 'quantity', 'total_price', 'note', 'active_asset_id', 'created_at', 'updated_at',
        ], Schema::getColumnListing('purchase_order_items'));
        $items = $this->indexes('purchase_order_items');
        $this->assertTrue($items['poi_po_asset_unique']);
        $this->assertTrue($items['poi_active_asset_unique']);
        $this->assertFalse($items['poi_tenant_asset_idx']);
        $this->assertSame(['active_asset_id'], $this->columnsOf('poi_active_asset_unique', 'purchase_order_items'));

        $this->assertEqualsCanonicalizing(['id', 'tenant_id', 'po_type', 'year', 'last_number', 'created_at', 'updated_at'], Schema::getColumnListing('po_number_counters'));
        $this->assertTrue($this->indexes('po_number_counters')['pnc_tenant_type_year_unique']);

        $this->assertEqualsCanonicalizing([
            'id', 'tenant_id', 'purchase_order_id', 'from_status', 'to_status', 'note', 'actor_user_id', 'work_session_id', 'created_at',
        ], Schema::getColumnListing('purchase_order_status_events'));
        $this->assertFalse($this->indexes('purchase_order_status_events')['pose_po_created_idx']);

        $column = collect(Schema::getColumns('assets'))->firstWhere('name', 'active_purchase_order_id');
        $this->assertNotNull($column);
        $this->assertTrue($column['nullable']);
        $this->assertNull($column['default']);
    }

    public function test_s1_active_asset_id_accepts_many_nulls_but_refuses_a_repeated_value(): void
    {
        $tenant = Tenant::factory()->create();
        app(TenantContext::class)->set($tenant, remember: false);
        $order = PurchaseOrder::factory()->create(['tenant_id' => $tenant->id]);
        $other = PurchaseOrder::factory()->create(['tenant_id' => $tenant->id]);
        $a = Asset::factory()->create(['tenant_id' => $tenant->id]);
        $b = Asset::factory()->create(['tenant_id' => $tenant->id]);

        // Kontrol positif: dua baris Draft dengan active_asset_id NULL berdampingan sah.
        PurchaseOrderItem::factory()->create(['purchase_order_id' => $order->id, 'asset_id' => $a->id]);
        PurchaseOrderItem::factory()->create(['purchase_order_id' => $order->id, 'asset_id' => $b->id]);
        $this->assertSame(2, DB::table('purchase_order_items')->whereNull('active_asset_id')->count());

        // SQL mentah: melewati penjaga model, hanya UNIQUE database yang menahan.
        $row = fn (string $poId): array => [
            'id' => (string) Str::uuid7(), 'tenant_id' => $tenant->id, 'purchase_order_id' => $poId, 'asset_id' => $a->id,
            'unit_price' => '1.00', 'quantity' => 1, 'total_price' => '1.00', 'active_asset_id' => $a->id,
            'created_at' => now(), 'updated_at' => now(),
        ];
        $third = PurchaseOrder::factory()->create(['tenant_id' => $tenant->id]);
        DB::table('purchase_order_items')->insert($row($other->id));

        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('purchase_order_items')->insert($row($third->id));
    }

    public function test_s1_the_po_and_work_session_migrations_roll_back_and_migrate_up_again_cleanly(): void
    {
        // Terbaru lebih dulu. Tiga migrasi 6.7a (tabel sesi kerja) ikut digulung. Dua migrasi kolom (010006 dan 2026_11_05_010001) ikut digulung: tanpa itu `migrate` ulang
        // menganggapnya sudah berjalan sementara `purchase_orders` dibuat ulang tanpa kolomnya.
        $paths = [
            // 6.9a: usulan status vendor merujuk baris kerja, sesi, PO, dan aset (RESTRICT); Tindak Lanjut merujuk usulan. Digulung PALING dulu.
            // 6.11a: kolom Konfirmasi PO (kunci asing ke users) ikut tabel `purchase_orders`; digulung PALING dulu.
            // 6.11c: pembayaran PO merujuk `purchase_orders` (RESTRICT); digulung PALING dulu.
            'database/migrations/2026_11_19_010001_create_purchase_order_payments_table.php',
            'database/migrations/2026_11_18_010001_add_confirmation_columns_to_purchase_orders_table.php',
            'database/migrations/2026_11_16_010001_add_auto_rejection_to_vendor_status_proposals.php',
            'database/migrations/2026_11_15_010002_create_follow_up_items_table.php',
            'database/migrations/2026_11_15_010001_create_vendor_status_proposals_table.php',
            // 6.8a: tabel pekerjaan vendor merujuk `work_sessions` dan `purchase_orders` (RESTRICT); digulung PALING dulu (foto sebelum baris kerja).
            'database/migrations/2026_11_11_010002_create_vendor_work_photos_table.php',
            'database/migrations/2026_11_11_010001_create_vendor_work_items_table.php',
            // 6.7a: tabel sesi kerja bergantung pada `purchase_orders`; digulung PALING dulu (kunci asing dari status event).
            'database/migrations/2026_11_07_010003_add_work_session_foreign_key_to_purchase_order_status_events_table.php',
            'database/migrations/2026_11_07_010002_create_work_session_events_table.php',
            'database/migrations/2026_11_07_010001_create_work_sessions_table.php',
            'database/migrations/2026_11_05_010001_add_subject_and_plan_to_purchase_orders_table.php',
            'database/migrations/2026_10_28_010006_add_signed_scan_path_to_purchase_orders_table.php',
            'database/migrations/2026_10_28_010005_add_active_purchase_order_id_to_assets_table.php',
            'database/migrations/2026_10_28_010004_create_purchase_order_status_events_table.php',
            'database/migrations/2026_10_28_010003_create_po_number_counters_table.php',
            'database/migrations/2026_10_28_010002_create_purchase_order_items_table.php',
            'database/migrations/2026_10_28_010001_create_purchase_orders_table.php',
        ];

        foreach ($paths as $path) {
            $this->assertSame(0, Artisan::call('migrate:rollback', ['--path' => $path, '--force' => true]), "rollback {$path}");
        }

        foreach (['purchase_orders', 'purchase_order_items', 'po_number_counters', 'purchase_order_status_events'] as $table) {
            $this->assertFalse(Schema::hasTable($table), "{$table} harus hilang setelah rollback");
        }
        $this->assertFalse(Schema::hasColumn('assets', 'active_purchase_order_id'));

        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));

        foreach (['purchase_orders', 'purchase_order_items', 'po_number_counters', 'purchase_order_status_events'] as $table) {
            $this->assertTrue(Schema::hasTable($table), "{$table} harus ada lagi");
        }
        $this->assertTrue(Schema::hasColumn('assets', 'active_purchase_order_id'));
        $this->assertTrue($this->indexes('purchase_order_items')['poi_active_asset_unique']);
    }
}
