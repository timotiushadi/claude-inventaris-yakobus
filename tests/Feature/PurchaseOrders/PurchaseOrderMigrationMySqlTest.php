<?php

namespace Tests\Feature\PurchaseOrders;

use App\Enums\PurchaseOrderStatus;
use App\Models\Asset;
use App\Models\Partner;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\BuildsConcurrencyWorld;
use Tests\Concerns\RequiresMySqlTestDatabase;
use Tests\TestCase;

/**
 * Checkpoint 6.5a, M78 -- kelima migrasi PO di MySQL sungguhan, naik-turun-naik dua kali (DDL MySQL memutus
 * transaksi dan galat 1553/1828 hanya muncul di InnoDB, jadi tidak bisa dibuktikan di SQLite): nama indeks
 * <= 64 karakter, DECIMAL(18,2), kunci asing kolom penanda aset dibuang tanpa galat walau aset sedang
 * bertanda, banyak NULL di UNIQUE `active_asset_id` sah dan nilai ganda ditolak galat 1062 (juga lewat SQL
 * mentah yang melewati penjaga model).
 */
#[Group('mysql')]
class PurchaseOrderMigrationMySqlTest extends TestCase
{
    use BuildsConcurrencyWorld, RequiresMySqlTestDatabase;

    /** Urutan GULUNG (terbaru lebih dulu). */
    private const MIGRATIONS = [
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
        // 6.7a: tabel sesi kerja (kunci asing dari `purchase_order_status_events`) digulung PALING dulu.
        'database/migrations/2026_11_07_010003_add_work_session_foreign_key_to_purchase_order_status_events_table.php',
        'database/migrations/2026_11_07_010002_create_work_session_events_table.php',
        'database/migrations/2026_11_07_010001_create_work_sessions_table.php',
        // 6.6c: kolom Perihal/Rencana ikut tabel `purchase_orders`; harus digulung lebih dulu supaya `migrate` ulang tidak
        // menganggapnya sudah berjalan sementara tabelnya dibuat ulang tanpa kolom itu.
        'database/migrations/2026_11_05_010001_add_subject_and_plan_to_purchase_orders_table.php',
        'database/migrations/2026_10_28_010006_add_signed_scan_path_to_purchase_orders_table.php',
        'database/migrations/2026_10_28_010005_add_active_purchase_order_id_to_assets_table.php',
        'database/migrations/2026_10_28_010004_create_purchase_order_status_events_table.php',
        'database/migrations/2026_10_28_010003_create_po_number_counters_table.php',
        'database/migrations/2026_10_28_010002_create_purchase_order_items_table.php',
        'database/migrations/2026_10_28_010001_create_purchase_orders_table.php',
    ];

    private const TABLES = ['purchase_orders', 'purchase_order_items', 'po_number_counters', 'purchase_order_status_events'];

    private function assertSchema(): void
    {
        foreach (self::TABLES as $table) {
            $this->assertTrue(Schema::hasTable($table), "{$table} harus ada");

            foreach (Schema::getIndexes($table) as $index) {
                $this->assertLessThanOrEqual(64, strlen($index['name']), "Nama indeks {$index['name']} melewati 64 karakter");
            }
        }

        $indexes = collect(Schema::getIndexes('purchase_order_items'))->mapWithKeys(fn (array $index): array => [$index['name'] => $index['unique']])->all();
        $this->assertTrue($indexes['poi_active_asset_unique'] ?? false);
        $this->assertTrue($indexes['poi_po_asset_unique'] ?? false);

        $types = collect(Schema::getColumns('purchase_order_items'))->mapWithKeys(fn (array $column): array => [$column['name'] => $column['type']])->all();
        $this->assertSame('decimal(18,2)', $types['unit_price']);
        $this->assertSame('decimal(18,2)', $types['total_price']);

        $foreign = collect(Schema::getForeignKeys('assets'))->first(fn (array $key): bool => $key['columns'] === ['active_purchase_order_id']);
        $this->assertNotNull($foreign, 'assets.active_purchase_order_id harus punya kunci asing');
        $this->assertSame('purchase_orders', $foreign['foreign_table']);

        // Tanpa kunci asing di active_asset_id (sengaja, K-1): sisipan anak ber-FK mengunci induk bersama.
        $this->assertSame([], collect(Schema::getForeignKeys('purchase_order_items'))->filter(fn (array $key): bool => in_array('active_asset_id', $key['columns'], true))->all());
    }

    /**
     * @return array<string, mixed>
     */
    private function rawItem(PurchaseOrder $order, Asset $asset, ?string $active): array
    {
        return [
            'id' => (string) Str::uuid7(), 'tenant_id' => $this->sy->id, 'purchase_order_id' => $order->id, 'asset_id' => $asset->id,
            'unit_price' => '1500000.50', 'quantity' => 1, 'total_price' => '1500000.50', 'active_asset_id' => $active,
            'created_at' => now(), 'updated_at' => now(),
        ];
    }

    /**
     * Checkpoint 6.6a, M98 -- migrasi `signed_scan_path` digulung dan dinaikkan dua kali LEWAT data nyata (PO yang
     * sudah berisi jalur): kolom hilang dan kembali sebagai VARCHAR(255) NULL tanpa indeks apa pun (tidak ada galat
     * 1553), dan data PO lain tetap utuh.
     */
    public function test_m98_the_signed_scan_path_migration_goes_down_and_up_twice_without_an_index(): void
    {
        $path = 'database/migrations/2026_10_28_010006_add_signed_scan_path_to_purchase_orders_table.php';

        for ($round = 1; $round <= 2; $round++) {
            $partner = Partner::factory()->create(['role' => Partner::ROLE_VENDOR]);
            $order = PurchaseOrder::factory()->create(['tenant_id' => $this->sy->id, 'mitra_id' => $partner->id]);
            DB::table('purchase_orders')->where('id', $order->id)->update(['signed_scan_path' => "purchase-orders/{$this->sy->id}/{$order->id}-x-signed.pdf"]);

            $this->assertSame(0, Artisan::call('migrate:rollback', ['--path' => $path, '--force' => true]), "rollback ronde {$round}\n".Artisan::output());
            $this->assertFalse(Schema::hasColumn('purchase_orders', 'signed_scan_path'));
            $this->assertNotNull(DB::table('purchase_orders')->where('id', $order->id)->first(), 'PO tetap ada walau kolomnya digulung.');

            $this->assertSame(0, Artisan::call('migrate', ['--force' => true]), "migrate ronde {$round}\n".Artisan::output());

            $column = collect(Schema::getColumns('purchase_orders'))->firstWhere('name', 'signed_scan_path');
            $this->assertNotNull($column);
            $this->assertTrue($column['nullable']);
            $this->assertSame('varchar(255)', $column['type']);
            $this->assertNull(DB::table('purchase_orders')->where('id', $order->id)->value('signed_scan_path'), 'Naik kembali menghasilkan kolom kosong.');

            foreach (Schema::getIndexes('purchase_orders') as $index) {
                $this->assertNotContains('signed_scan_path', $index['columns']);
            }
        }
    }

    /**
     * @return array<string, array{type: string, length: int|null, nullable: bool}>
     */
    private function informationSchemaColumns(string $table, array $columns): array
    {
        $rows = DB::select(
            'select COLUMN_NAME as name, DATA_TYPE as type, CHARACTER_MAXIMUM_LENGTH as len, IS_NULLABLE as nullable from information_schema.COLUMNS where TABLE_SCHEMA = DATABASE() and TABLE_NAME = ? and COLUMN_NAME in ('.implode(',', array_fill(0, count($columns), '?')).')',
            [$table, ...$columns],
        );

        $result = [];

        foreach ($rows as $row) {
            $result[$row->name] = ['type' => strtolower((string) $row->type), 'length' => $row->len === null ? null : (int) $row->len, 'nullable' => $row->nullable === 'YES'];
        }

        return $result;
    }

    /**
     * Checkpoint 6.6c, M102 -- ketiga migrasi (Perihal/Rencana PO, identitas tenant, telepon Mitra) digulung dan
     * dinaikkan dua kali LEWAT data nyata: tipe kolom persis di `information_schema` (DATE, VARCHAR 150/30/500/255,
     * semuanya NULL), tanpa indeks baru, dan baris lama tetap ada dengan nilai null sesudah naik kembali.
     */
    public function test_m102_the_header_migrations_go_down_and_up_twice_with_the_documented_column_types_and_no_index(): void
    {
        $specs = [
            ['database/migrations/2026_11_05_010001_add_subject_and_plan_to_purchase_orders_table.php', 'purchase_orders', ['subject' => ['varchar', 150], 'planned_start_date' => ['date', null], 'planned_end_date' => ['date', null]]],
            ['database/migrations/2026_11_05_010002_add_letterhead_to_tenants_table.php', 'tenants', ['address' => ['varchar', 500], 'phone' => ['varchar', 30], 'logo_path' => ['varchar', 255]]],
            ['database/migrations/2026_11_05_010003_add_phone_to_partners_table.php', 'partners', ['phone' => ['varchar', 30]]],
        ];

        $partner = Partner::factory()->create(['role' => Partner::ROLE_VENDOR, 'phone' => '0812-0000']);
        $order = PurchaseOrder::factory()->create(['tenant_id' => $this->sy->id, 'mitra_id' => $partner->id, 'subject' => 'Perihal lama', 'planned_start_date' => '2025-12-08', 'planned_end_date' => '2025-12-19']);
        DB::table('tenants')->where('id', $this->sy->id)->update(['address' => 'Jl. Uji 1', 'phone' => '021-1', 'logo_path' => 'images/tenant-logos/sy.png']);
        $indexesBefore = [];

        foreach ($specs as [, $table]) {
            $indexesBefore[$table] = collect(Schema::getIndexes($table))->pluck('name')->sort()->values()->all();
        }

        for ($round = 1; $round <= 2; $round++) {
            foreach ($specs as [$path, $table, $columns]) {
                $this->assertSame(0, Artisan::call('migrate:rollback', ['--path' => $path, '--force' => true]), "rollback ronde {$round}: {$path}\n".Artisan::output());

                foreach (array_keys($columns) as $column) {
                    $this->assertFalse(Schema::hasColumn($table, $column), "{$table}.{$column} harus hilang ronde {$round}");
                }
            }

            $this->assertNotNull(DB::table('purchase_orders')->where('id', $order->id)->first(), 'PO tetap ada walau kolomnya digulung.');
            $this->assertNotNull(DB::table('partners')->where('id', $partner->id)->first());
            $this->assertNotNull(DB::table('tenants')->where('id', $this->sy->id)->first());
            $this->assertSame(0, Artisan::call('migrate', ['--force' => true]), "migrate ronde {$round}\n".Artisan::output());

            foreach ($specs as [, $table, $columns]) {
                $actual = $this->informationSchemaColumns($table, array_keys($columns));

                foreach ($columns as $column => [$type, $length]) {
                    $this->assertSame(['type' => $type, 'length' => $length, 'nullable' => true], $actual[$column] ?? null, "{$table}.{$column} ronde {$round}");
                }

                $this->assertSame($indexesBefore[$table], collect(Schema::getIndexes($table))->pluck('name')->sort()->values()->all(), "Tidak ada indeks baru di {$table}.");
            }

            $row = DB::table('purchase_orders')->where('id', $order->id)->first();
            $this->assertNull($row->subject);
            $this->assertNull($row->planned_start_date);
            $this->assertNull($row->planned_end_date);
            $this->assertNull(DB::table('partners')->where('id', $partner->id)->value('phone'));
            $this->assertSame([null, null, null], array_values((array) DB::table('tenants')->where('id', $this->sy->id)->first(['address', 'phone', 'logo_path'])));

            // Isi lagi supaya ronde berikutnya menggulung data nyata.
            DB::table('purchase_orders')->where('id', $order->id)->update(['subject' => 'Perihal lama', 'planned_start_date' => '2025-12-08', 'planned_end_date' => '2025-12-19']);
            DB::table('partners')->where('id', $partner->id)->update(['phone' => '0812-0000']);
            DB::table('tenants')->where('id', $this->sy->id)->update(['address' => 'Jl. Uji 1', 'phone' => '021-1', 'logo_path' => 'images/tenant-logos/sy.png']);
        }
    }

    public function test_m78_the_migrations_go_down_and_up_twice_and_the_active_asset_unique_behaves(): void
    {
        $this->assertSchema();

        for ($round = 1; $round <= 2; $round++) {
            // Data nyata di semua tabel PO dan penanda di baris aset: gulung tidak boleh tersangkut kunci asing.
            $partner = Partner::factory()->create(['role' => Partner::ROLE_VENDOR]);
            $order = PurchaseOrder::factory()->create(['tenant_id' => $this->sy->id, 'mitra_id' => $partner->id]);
            $asset = $this->makeAsset();
            DB::table('purchase_order_items')->insert($this->rawItem($order, $asset, $asset->id));
            DB::table('assets')->where('id', $asset->id)->update(['active_purchase_order_id' => $order->id]);
            DB::table('po_number_counters')->insert(['id' => (string) Str::uuid7(), 'tenant_id' => $this->sy->id, 'po_type' => 'rutin', 'year' => 2026, 'last_number' => 1, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('purchase_order_status_events')->insert(['id' => (string) Str::uuid7(), 'tenant_id' => $this->sy->id, 'purchase_order_id' => $order->id, 'to_status' => 'draft', 'created_at' => now()]);

            foreach (self::MIGRATIONS as $path) {
                $this->assertSame(0, Artisan::call('migrate:rollback', ['--path' => $path, '--force' => true]), "rollback ronde {$round}: {$path}\n".Artisan::output());
            }

            foreach (self::TABLES as $table) {
                $this->assertFalse(Schema::hasTable($table), "{$table} harus hilang ronde {$round}");
            }
            $this->assertFalse(Schema::hasColumn('assets', 'active_purchase_order_id'));

            $this->assertSame(0, Artisan::call('migrate', ['--force' => true]), "migrate ronde {$round}\n".Artisan::output());
            $this->assertSchema();
        }

        // NULL berulang sah; nilai ganda ditolak 1062 lewat SQL mentah (melewati penjaga model).
        $partner = Partner::factory()->create(['role' => Partner::ROLE_VENDOR]);
        $order = PurchaseOrder::factory()->create(['tenant_id' => $this->sy->id, 'mitra_id' => $partner->id]);
        $other = PurchaseOrder::factory()->create(['tenant_id' => $this->sy->id, 'mitra_id' => $partner->id]);
        $third = PurchaseOrder::factory()->create(['tenant_id' => $this->sy->id, 'mitra_id' => $partner->id]);
        $a = $this->makeAsset();
        $b = $this->makeAsset();
        DB::table('purchase_order_items')->insert($this->rawItem($order, $a, null));
        DB::table('purchase_order_items')->insert($this->rawItem($order, $b, null));
        $this->assertSame(2, DB::table('purchase_order_items')->whereNull('active_asset_id')->count(), 'NULL berulang di UNIQUE harus sah.');

        // Aset yang sama di dua PO sebagai Draft (active NULL) sah; klaim pertama sah.
        DB::table('purchase_order_items')->insert($this->rawItem($other, $a, null));
        DB::table('purchase_order_items')->insert($this->rawItem($other, $b, $b->id));

        try {
            DB::table('purchase_order_items')->insert($this->rawItem($third, $b, $b->id));
            $this->fail('Klaim kedua atas aset yang sama harus ditolak UNIQUE.');
        } catch (QueryException $e) {
            $this->assertSame(1062, $e->errorInfo[1] ?? null);
            $this->assertStringContainsString('poi_active_asset_unique', $e->getMessage());
        }

        $this->assertSame(1, DB::table('purchase_order_items')->where('active_asset_id', $b->id)->count());
        $this->assertSame(PurchaseOrderStatus::Draft, $order->fresh()->status);
        $this->assertNotNull(PurchaseOrderItem::query()->first());
    }
}
