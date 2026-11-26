<?php

namespace Tests\Feature\WorkSessions;

use App\Models\PurchaseOrder;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkSession;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Checkpoint 6.7a, W1 dan W27 -- bentuk tiga migrasi sesi kerja (`2026_11_07_01000{1..3}`): kolom PERSIS berurut, kedua
 * UNIQUE ada (`ws_token_hash_unique`, `ws_open_po_unique`), kunci asing status event -> sesi, UNIQUE slot menerima banyak
 * NULL tetapi menolak nilai ganda, dan ketiga migrasi bisa digulung lalu dinaikkan bersih. Bukti naik-turun di MySQL
 * (galat 1553, kolasi `utf8mb4_bin`) ada di grup `mysql` (M104-M106).
 */
class WorkSessionSchemaTest extends TestCase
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

    public function test_w1_work_sessions_has_exactly_the_documented_columns_in_order_and_indexes(): void
    {
        $this->assertSame([
            'id', 'tenant_id', 'purchase_order_id', 'spk_number', 'session_date', 'token_hash', 'token_issued_at', 'token_issued_by',
            'opened_by', 'first_work_at', 'open_purchase_order_id', 'closed_at', 'closed_reason', 'closed_by', 'created_at', 'updated_at',
        ], Schema::getColumnListing('work_sessions'));

        foreach (['token_expires_at', 'last_activity_at'] as $forbidden) {
            $this->assertNotContains($forbidden, Schema::getColumnListing('work_sessions'), "Kolom {$forbidden} sengaja tidak dibuat (Q6, Q7).");
        }

        $indexes = $this->indexes('work_sessions');
        $this->assertTrue($indexes['ws_token_hash_unique']);
        $this->assertTrue($indexes['ws_open_po_unique']);
        $this->assertFalse($indexes['ws_po_created_idx']);
        $this->assertSame(['token_hash'], $this->columnsOf('ws_token_hash_unique', 'work_sessions'));
        $this->assertSame(['open_purchase_order_id'], $this->columnsOf('ws_open_po_unique', 'work_sessions'));
        $this->assertSame(['purchase_order_id', 'created_at'], $this->columnsOf('ws_po_created_idx', 'work_sessions'));

        // Slot tanpa kunci asing (sengaja): sisipan anak ber-FK memasang kunci bersama pada induk.
        $this->assertSame([], collect(Schema::getForeignKeys('work_sessions'))->filter(fn (array $key): bool => in_array('open_purchase_order_id', $key['columns'], true))->all());
    }

    public function test_w1_work_session_events_has_the_documented_shape_and_no_token_column(): void
    {
        $this->assertSame([
            'id', 'tenant_id', 'work_session_id', 'type', 'closed_reason', 'actor_user_id', 'ip_hash', 'created_at',
        ], Schema::getColumnListing('work_session_events'));
        $this->assertFalse($this->indexes('work_session_events')['wse_session_created_idx']);
        $this->assertSame(['work_session_id', 'created_at'], $this->columnsOf('wse_session_created_idx', 'work_session_events'));
    }

    public function test_w1_status_events_get_a_restrict_foreign_key_to_work_sessions(): void
    {
        $key = collect(Schema::getForeignKeys('purchase_order_status_events'))->first(fn (array $key): bool => $key['columns'] === ['work_session_id']);

        $this->assertNotNull($key, 'purchase_order_status_events.work_session_id harus punya kunci asing.');
        $this->assertSame('work_sessions', $key['foreign_table']);
        $this->assertSame(['id'], $key['foreign_columns']);
        $this->assertSame('restrict', strtolower((string) $key['on_delete']));
        $this->assertArrayHasKey('pose_work_session_idx', $this->indexes('purchase_order_status_events'));
    }

    public function test_w1_the_open_slot_accepts_many_nulls_but_refuses_a_repeated_value(): void
    {
        $tenant = Tenant::factory()->create();
        app(TenantContext::class)->set($tenant, remember: false);
        $a = PurchaseOrder::factory()->create(['tenant_id' => $tenant->id]);
        $b = PurchaseOrder::factory()->create(['tenant_id' => $tenant->id]);

        // Kontrol positif: dua sesi tertutup (slot NULL) pada PO yang sama berdampingan sah.
        WorkSession::factory()->closed()->create(['purchase_order_id' => $a->id]);
        WorkSession::factory()->closed()->create(['purchase_order_id' => $a->id]);
        $this->assertSame(2, DB::table('work_sessions')->whereNull('open_purchase_order_id')->count());

        WorkSession::factory()->create(['purchase_order_id' => $a->id]);
        WorkSession::factory()->create(['purchase_order_id' => $b->id]);

        // SQL mentah melewati penjaga model: hanya UNIQUE database yang menahan.
        $user = User::factory()->create();
        $row = fn (string $token): array => [
            'id' => (string) Str::uuid7(), 'tenant_id' => $tenant->id, 'purchase_order_id' => $a->id, 'spk_number' => 'SPK/X',
            'token_hash' => hash('sha256', $token), 'token_issued_at' => now(), 'token_issued_by' => $user->id, 'opened_by' => $user->id,
            'open_purchase_order_id' => $a->id, 'created_at' => now(), 'updated_at' => now(),
        ];

        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('work_sessions')->insert($row('rahasia-lain'));
    }

    public function test_w1_the_three_migrations_roll_back_and_migrate_up_again_cleanly(): void
    {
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
            'database/migrations/2026_11_07_010003_add_work_session_foreign_key_to_purchase_order_status_events_table.php',
            'database/migrations/2026_11_07_010002_create_work_session_events_table.php',
            'database/migrations/2026_11_07_010001_create_work_sessions_table.php',
        ];

        foreach ($paths as $path) {
            $this->assertSame(0, Artisan::call('migrate:rollback', ['--path' => $path, '--force' => true]), "rollback {$path}\n".Artisan::output());
        }

        $this->assertFalse(Schema::hasTable('work_sessions'));
        $this->assertFalse(Schema::hasTable('work_session_events'));
        $this->assertTrue(Schema::hasColumn('purchase_order_status_events', 'work_session_id'), 'Kolom 6.5a tetap ada; hanya kunci asingnya yang digulung.');
        $this->assertArrayNotHasKey('pose_work_session_idx', $this->indexes('purchase_order_status_events'));

        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]), Artisan::output());

        $this->assertTrue(Schema::hasTable('work_sessions'));
        $this->assertTrue(Schema::hasTable('work_session_events'));
        $this->assertTrue($this->indexes('work_sessions')['ws_open_po_unique']);
        $this->assertArrayHasKey('pose_work_session_idx', $this->indexes('purchase_order_status_events'));
    }

    public function test_w27_a_status_event_pointing_at_a_missing_session_is_refused_by_the_foreign_key(): void
    {
        $tenant = Tenant::factory()->create();
        $order = PurchaseOrder::factory()->create(['tenant_id' => $tenant->id]);

        $this->expectException(QueryException::class);
        DB::table('purchase_order_status_events')->insert([
            'id' => (string) Str::uuid7(), 'tenant_id' => $tenant->id, 'purchase_order_id' => $order->id, 'to_status' => 'terbit',
            'work_session_id' => (string) Str::uuid7(), 'created_at' => now(),
        ]);
    }

    public function test_w27_a_status_event_pointing_at_a_real_session_is_accepted(): void
    {
        $tenant = Tenant::factory()->create();
        app(TenantContext::class)->set($tenant, remember: false);
        $order = PurchaseOrder::factory()->create(['tenant_id' => $tenant->id]);
        $session = WorkSession::factory()->create(['purchase_order_id' => $order->id]);

        DB::table('purchase_order_status_events')->insert([
            'id' => (string) Str::uuid7(), 'tenant_id' => $tenant->id, 'purchase_order_id' => $order->id, 'to_status' => 'terbit',
            'work_session_id' => $session->id, 'created_at' => now(),
        ]);

        $this->assertSame(1, DB::table('purchase_order_status_events')->where('work_session_id', $session->id)->count());
    }
}
