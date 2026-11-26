<?php

namespace Tests\Feature\WorkSessions;

use App\Models\Partner;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Models\WorkSession;
use App\Models\WorkSessionEvent;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Tests\Concerns\BuildsConcurrencyWorld;
use Tests\Concerns\RequiresMySqlTestDatabase;
use Tests\TestCase;

/**
 * Checkpoint 6.7a, M104 sampai M106 -- tiga migrasi sesi kerja di MySQL sungguhan (DDL MySQL memutus transaksi, galat 1553
 * dan kolasi hanya muncul di InnoDB, jadi tidak terbukti di SQLite): naik-turun-naik dua kali dengan data, bentuk kolom
 * dan kunci asing dari `information_schema`, indeks `pose_*` kembali sama dengan baseline 6.5a sesudah turun, UNIQUE slot
 * (`ws_open_po_unique`, banyak NULL sah, nilai ganda 1062), dan kolasi `utf8mb4_bin` pada `token_hash`.
 */
#[Group('mysql')]
class WorkSessionMigrationMySqlTest extends TestCase
{
    use BuildsConcurrencyWorld, RequiresMySqlTestDatabase;

    /** Migrasi kunci asing `purchase_order_status_events.work_session_id` (010003); `down()`-nya menolak bila jejak pelaku vendor terisi. */
    private const FK_MIGRATION = 'database/migrations/2026_11_07_010003_add_work_session_foreign_key_to_purchase_order_status_events_table.php';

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
        self::FK_MIGRATION,
        'database/migrations/2026_11_07_010002_create_work_session_events_table.php',
        'database/migrations/2026_11_07_010001_create_work_sessions_table.php',
    ];

    /**
     * @return array<string, list<string>> nama indeks => kolom
     */
    private function indexColumns(string $table): array
    {
        return collect(Schema::getIndexes($table))->reject(fn (array $index): bool => $index['primary'])
            ->mapWithKeys(fn (array $index): array => [$index['name'] => $index['columns']])->all();
    }

    private function newOrder(): PurchaseOrder
    {
        $partner = Partner::factory()->create(['role' => Partner::ROLE_VENDOR]);

        return PurchaseOrder::factory()->create(['tenant_id' => $this->sy->id, 'mitra_id' => $partner->id]);
    }

    /**
     * @return array<string, mixed>
     */
    private function rawSession(PurchaseOrder $order, string $tokenHash, ?string $slot): array
    {
        $user = User::factory()->create();

        return [
            'id' => (string) Str::uuid7(), 'tenant_id' => $this->sy->id, 'purchase_order_id' => $order->id, 'spk_number' => 'SPK/RAW',
            'token_hash' => $tokenHash, 'token_issued_at' => now(), 'token_issued_by' => $user->id, 'opened_by' => $user->id,
            'open_purchase_order_id' => $slot, 'created_at' => now(), 'updated_at' => now(),
        ];
    }

    private function assertSchemaShape(): void
    {
        $hash = DB::selectOne("select DATA_TYPE as type, CHARACTER_MAXIMUM_LENGTH as len, COLLATION_NAME as collation from information_schema.COLUMNS where TABLE_SCHEMA = DATABASE() and TABLE_NAME = 'work_sessions' and COLUMN_NAME = 'token_hash'");
        $this->assertSame('char', strtolower((string) $hash->type));
        $this->assertSame(64, (int) $hash->len);
        $this->assertSame('utf8mb4_bin', $hash->collation);

        $unique = collect(DB::select("select INDEX_NAME as name, NON_UNIQUE as non_unique from information_schema.STATISTICS where TABLE_SCHEMA = DATABASE() and TABLE_NAME = 'work_sessions'"))
            ->mapWithKeys(fn ($row): array => [$row->name => (int) $row->non_unique === 0])->all();
        $this->assertTrue($unique['ws_token_hash_unique'] ?? false);
        $this->assertTrue($unique['ws_open_po_unique'] ?? false);
        $this->assertFalse($unique['ws_po_created_idx'] ?? true);

        foreach (['work_sessions', 'work_session_events', 'purchase_order_status_events'] as $table) {
            foreach (Schema::getIndexes($table) as $index) {
                $this->assertLessThanOrEqual(64, strlen($index['name']), "Nama indeks {$index['name']} melewati 64 karakter");
            }
        }

        $rules = DB::select("select TABLE_NAME as t, CONSTRAINT_NAME as c, DELETE_RULE as rule from information_schema.REFERENTIAL_CONSTRAINTS where CONSTRAINT_SCHEMA = DATABASE() and REFERENCED_TABLE_NAME = 'work_sessions'");
        $this->assertNotEmpty($rules);

        foreach ($rules as $rule) {
            $this->assertSame('RESTRICT', $rule->rule, "FK {$rule->c} pada {$rule->t} harus RESTRICT");
        }

        $this->assertContains('purchase_order_status_events', collect($rules)->pluck('t')->all(), 'Status event harus punya FK ke work_sessions.');

        // Slot TANPA kunci asing (sengaja).
        $slotFk = DB::select("select CONSTRAINT_NAME from information_schema.KEY_COLUMN_USAGE where TABLE_SCHEMA = DATABASE() and TABLE_NAME = 'work_sessions' and COLUMN_NAME = 'open_purchase_order_id' and REFERENCED_TABLE_NAME is not null");
        $this->assertSame([], $slotFk);
    }

    public function test_m104_the_migrations_go_down_and_up_twice_with_data_and_the_status_event_indexes_return_to_baseline(): void
    {
        $this->assertSchemaShape();
        // Baseline: indeks `pose_*` seperti sebelum 6.7a = semuanya kecuali `pose_work_session_idx`.
        $withNew = $this->indexColumns('purchase_order_status_events');
        $this->assertSame(['work_session_id'], $withNew['pose_work_session_idx'] ?? null);
        $baseline = array_diff_key($withNew, ['pose_work_session_idx' => true]);

        for ($round = 1; $round <= 2; $round++) {
            $order = $this->newOrder();
            $session = WorkSession::factory()->create(['purchase_order_id' => $order->id]);
            WorkSessionEvent::factory()->create(['work_session_id' => $session->id]);
            DB::table('purchase_order_status_events')->insert([
                'id' => (string) Str::uuid7(), 'tenant_id' => $this->sy->id, 'purchase_order_id' => $order->id, 'to_status' => 'terbit',
                'work_session_id' => $session->id, 'created_at' => now(),
            ]);

            // Rollback ditolak selama jejak pelaku vendor ada (010003 down()); skema dan data tetap utuh.
            try {
                Artisan::call('migrate:rollback', ['--path' => self::FK_MIGRATION, '--force' => true]);
                $this->fail('Rollback dengan work_session_id terisi harus ditolak.');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('Rollback ditolak', $e->getMessage());
            }

            $this->assertSchemaShape();
            $this->assertSame(1, DB::table('purchase_order_status_events')->where('work_session_id', $session->id)->count());
            $this->assertSame(1, DB::table('work_sessions')->where('id', $session->id)->count());

            // Dibersihkan manual dan sadar, barulah gulung dan naik berhasil.
            DB::table('purchase_order_status_events')->whereNotNull('work_session_id')->update(['work_session_id' => null]);

            foreach (self::MIGRATIONS as $path) {
                $this->assertSame(0, Artisan::call('migrate:rollback', ['--path' => $path, '--force' => true]), "rollback ronde {$round}: {$path}\n".Artisan::output());
            }

            $this->assertFalse(Schema::hasTable('work_sessions'));
            $this->assertFalse(Schema::hasTable('work_session_events'));
            $this->assertSame($baseline, $this->indexColumns('purchase_order_status_events'), 'Indeks pose kembali ke baseline 6.5a.');
            $this->assertSame([], collect(Schema::getForeignKeys('purchase_order_status_events'))->filter(fn (array $key): bool => $key['columns'] === ['work_session_id'])->all());

            $this->assertSame(0, Artisan::call('migrate', ['--force' => true]), "migrate ronde {$round}\n".Artisan::output());
            $this->assertSchemaShape();
        }
    }

    public function test_m105_the_open_slot_unique_accepts_repeated_nulls_and_refuses_a_repeated_value_with_1062(): void
    {
        $order = $this->newOrder();
        $other = $this->newOrder();

        DB::table('work_sessions')->insert($this->rawSession($order, hash('sha256', 'a'), null));
        DB::table('work_sessions')->insert($this->rawSession($order, hash('sha256', 'b'), null));
        $this->assertSame(2, DB::table('work_sessions')->whereNull('open_purchase_order_id')->count(), 'NULL berulang di UNIQUE harus sah.');

        DB::table('work_sessions')->insert($this->rawSession($order, hash('sha256', 'c'), $order->id));
        DB::table('work_sessions')->insert($this->rawSession($other, hash('sha256', 'd'), $other->id));

        try {
            DB::table('work_sessions')->insert($this->rawSession($order, hash('sha256', 'e'), $order->id));
            $this->fail('Slot kedua untuk PO yang sama harus ditolak UNIQUE.');
        } catch (QueryException $e) {
            $this->assertSame(1062, $e->errorInfo[1] ?? null);
            $this->assertStringContainsString('ws_open_po_unique', $e->getMessage());
        }

        $this->assertSame(1, DB::table('work_sessions')->where('open_purchase_order_id', $order->id)->count());
    }

    public function test_m106_the_token_hash_collation_is_case_sensitive(): void
    {
        $order = $this->newOrder();
        $lower = hash('sha256', 'rahasia');
        $upper = strtoupper($lower);
        $this->assertNotSame($lower, $upper);

        DB::table('work_sessions')->insert($this->rawSession($order, $lower, null));
        // Versi besar dari nilai yang sama adalah nilai LAIN di utf8mb4_bin (di kolasi tak peka huruf ini galat 1062).
        DB::table('work_sessions')->insert($this->rawSession($order, $upper, null));
        $this->assertSame(2, DB::table('work_sessions')->count());
        $this->assertSame(1, DB::table('work_sessions')->where('token_hash', $lower)->count());
        $this->assertSame(1, DB::table('work_sessions')->where('token_hash', $upper)->count());

        DB::table('work_sessions')->where('token_hash', $upper)->delete();
        $this->assertSame(0, DB::table('work_sessions')->where('token_hash', $upper)->count(), 'Pencarian huruf besar tidak boleh menemukan sidik huruf kecil.');
        $this->assertSame(1, DB::table('work_sessions')->where('token_hash', $lower)->count());
    }
}
