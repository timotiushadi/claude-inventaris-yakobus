<?php

namespace Tests\Feature\DemoData;

use App\Models\AssetDraft;
use App\Models\Borrower;
use App\Models\Location;
use App\Models\MasterCategory;
use App\Models\MasterItem;
use App\Models\User;
use App\Support\Assets\AssetFinalizer;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Concerns\BuildsDemoWorld;
use Tests\Concerns\CapturesLogRecords;
use Tests\Support\FailingAssetFinalizer;
use Tests\TestCase;

/**
 * Idempotensi dan ketahanan `demo:seed` (jalur D, checkpoint D.3d, G-360; katalog DM13, DM14a, DM14d, DM21, DM22, DM28): jalan ulang
 * tidak menulis apa pun dan tidak mengubah sebaris pun; jalan yang putus di tengah meninggalkan data utuh tanpa
 * draft tersisa dan dapat diteruskan dengan hasil akhir yang sama dengan jalan mulus; data buatan orang tidak
 * pernah diubah dan dipakai ulang.
 */
class DemoSeedIdempotencyTest extends TestCase
{
    use BuildsDemoWorld, CapturesLogRecords, RefreshDatabase;

    /** Tabel yang disentuh `demo:seed`, dibandingkan SELURUH kolomnya sebelum dan sesudah jalan ulang. */
    private const TOUCHED_TABLES = [
        'locations', 'master_items', 'borrowers', 'assets', 'asset_status_histories', 'asset_transfers',
        'asset_loans', 'asset_maintenance_schedules', 'asset_maintenances', 'asset_number_counters', 'asset_drafts',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareDemoWorld();
    }

    /**
     * @return array<string, list<string>> isi semua baris per tabel, urut tetap (JSON per baris)
     */
    private function snapshot(): array
    {
        $out = [];

        foreach (self::TOUCHED_TABLES as $table) {
            $rows = DB::table($table)->get()->map(fn (object $row): string => (string) json_encode($row))->all();
            sort($rows);
            $out[$table] = $rows;
        }

        return $out;
    }

    public function test_dm13_a_second_run_writes_nothing_and_changes_no_row(): void
    {
        [$first] = $this->runDemoSeed();
        $this->assertSame(0, $first);
        $before = $this->snapshot();

        $result = [0, ''];
        $writes = $this->writeCount(function () use (&$result): void {
            $result = $this->runDemoSeed();
        });

        $this->assertSame(0, $result[0], $result[1]);
        $this->assertSame(0, $writes, 'Jalan ulang tidak menulis apa pun.');
        $this->assertSame($before, $this->snapshot(), 'Jalan ulang tidak mengubah sebaris pun.');
        $this->assertGreaterThan(0, preg_match_all('/dibuat 0, sudah ada \d+/', $result[1]));
        $this->assertSame(0, preg_match('/dibuat [1-9]/', $result[1]), 'Jalan ulang tidak membuat apa pun: '.$result[1]);
        $this->assertStringContainsString('sudah ada 40', $result[1], 'Aset SY dilaporkan sudah ada.');
    }

    public function test_dm14a_an_interrupted_run_leaves_consistent_data_without_drafts_and_resumes_to_the_same_result(): void
    {
        $this->app->bind(AssetFinalizer::class, fn ($app): AssetFinalizer => FailingAssetFinalizer::make($app, 5, new RuntimeException('uji: finalisasi kelima gagal')));

        [$exit, $output] = $this->runDemoSeed();

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('Gagal tak terduga (RuntimeException)', $output);
        $this->assertStringNotContainsString('uji: finalisasi', $output, 'Pesan pengecualian tak terduga tidak dicetak, hanya kelasnya.');
        $this->assertSame(4, DB::table('assets')->count(), 'Empat finalisasi pertama sudah ter-commit; yang kelima tidak.');
        $this->assertSame(0, DB::table('asset_drafts')->count(), 'Draft yang gagal difinalkan dibuang, tidak tersisa di daftar Draft.');
        $this->assertSame(0, DB::table('asset_transfers')->count(), 'Tahap gerak belum jalan.');
        $this->assertNull(app(TenantContext::class)->idOrNull(), 'Konteks tenant dipulihkan walau gagal.');

        // Nomor yang sudah terbit utuh dan tanpa lubang (penghitung dan aset sama-sama ter-commit).
        $this->assertSame(
            DB::table('assets')->count(),
            (int) DB::table('asset_number_counters')->sum('last_number'),
            'Penghitung nomor sama dengan jumlah aset yang terbentuk.',
        );

        // Pulihkan pengikatan asli dan teruskan: hasil akhir sama dengan jalan mulus.
        $this->app->bind(AssetFinalizer::class, AssetFinalizer::class);

        [$exit, $output] = $this->runDemoSeed();

        $this->assertSame(0, $exit, $output);
        $this->assertSame(40, $this->tenantCounts('SY')['aset']);
        $this->assertSame(8, $this->tenantCounts('JP')['aset']);
        $this->assertSame(8, $this->tenantCounts('AG')['aset']);
        $this->assertSame(8, $this->tenantCounts('SY')['pemindahan']);
        $this->assertSame(3, $this->tenantCounts('SY')['riwayat_status']);
        $this->assertSame(0, DB::table('asset_drafts')->count());
        $this->assertSame(
            DB::table('assets')->count(),
            (int) DB::table('asset_number_counters')->sum('last_number'),
        );
    }

    public function test_dm14d_an_orphan_marked_draft_of_the_actor_is_discarded_and_no_other_draft_is_touched(): void
    {
        $inventaris = User::query()->where('email', 'inventaris@parokisaya.com')->firstOrFail();
        $admin = User::query()->where('email', 'admin@parokisaya.com')->firstOrFail();

        // Proses mati di antara menyimpan draft dan finalisasi: jalur pengecualian tidak sempat membuangnya.
        $this->actInTenant('SY');
        AssetDraft::query()->create(['payload' => ['name_note' => '[CONTOH] Kursi lipat A'], 'created_by' => $inventaris->id]);
        $ordinary = AssetDraft::query()->create(['payload' => ['name_note' => 'Draft biasa petugas'], 'created_by' => $inventaris->id]);
        $otherUser = AssetDraft::query()->create(['payload' => ['name_note' => '[CONTOH] Draft milik pengguna lain'], 'created_by' => $admin->id]);
        app(TenantContext::class)->forget(false);

        $this->assertSame(3, DB::table('asset_drafts')->count());

        [$exit, $output] = $this->runDemoSeed();

        $this->assertSame(0, $exit, $output);
        $this->assertSame(40, $this->tenantCounts('SY')['aset']);

        $remaining = DB::table('asset_drafts')->orderBy('id')->pluck('id')->all();
        $expected = [$ordinary->id, $otherUser->id];
        sort($expected);

        $this->assertSame($expected, $remaining, 'Hanya draft berpenanda milik pelaku yang dibuang; draft biasa dan draft pengguna lain tetap.');
        $this->assertSame(2, DB::table('asset_drafts')->count());
    }

    public function test_dm28_a_planned_status_change_is_not_repeated_after_a_human_restores_the_asset(): void
    {
        [$exit, $output] = $this->runDemoSeed();
        $this->assertSame(0, $exit, $output);
        $this->assertSame(4, DB::table('asset_status_histories')->count());

        // Petugas mengembalikan printer yang rusak ke Baik; jalan ulang tidak boleh merusaknya lagi.
        $baik = DB::table('master_statuses')->where('code', 'BAIK')->value('id');
        DB::table('assets')->where('name_note', '[CONTOH] Printer sekretariat')->update(['master_status_id' => $baik]);

        $writes = $this->writeCount(function () use (&$exit, &$output): void {
            [$exit, $output] = $this->runDemoSeed();
        });

        $this->assertSame(0, $exit, $output);
        $this->assertSame(0, $writes, 'Jalan ulang tidak menulis apa pun.');
        $this->assertSame($baik, DB::table('assets')->where('name_note', '[CONTOH] Printer sekretariat')->value('master_status_id'), 'Status pilihan petugas dihormati.');
        $this->assertSame(4, DB::table('asset_status_histories')->count(), 'Riwayat tidak bertambah.');
    }

    /**
     * @return array<string, array{string, string, string}> [pesan PDO, SQLSTATE, potongan keluaran yang diharapkan]
     */
    public static function databaseFailures(): array
    {
        return [
            'bukan konkurensi' => [
                'SQLSTATE[23000]: Integrity constraint violation: 1048 Column cannot be null',
                '23000',
                'Gagal menulis ke basis data (SQLSTATE 23000)',
            ],
            'deadlock' => [
                'SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction',
                '40001',
                'kegagalan proses basis data (deadlock atau batas tunggu kunci)',
            ],
        ];
    }

    #[DataProvider('databaseFailures')]
    public function test_dm22_a_database_error_never_prints_or_logs_the_bound_values(string $pdoMessage, string $sqlState, string $expected): void
    {
        $pdo = new PDOException($pdoMessage);
        (new \ReflectionProperty(\Exception::class, 'code'))->setValue($pdo, $sqlState);
        $error = new QueryException('mysql', 'insert into assets (name_note) values (?)', ['RAHASIA-UJI'], $pdo);

        $this->assertStringContainsString('RAHASIA-UJI', $error->getMessage(), 'Kontrol: pesan asli memang memuat nilai ikatan.');

        $this->app->bind(AssetFinalizer::class, fn ($app): AssetFinalizer => FailingAssetFinalizer::make($app, 2, $error));
        $handler = $this->captureLogRecords();

        [$exit, $output] = $this->runDemoSeed();

        $this->assertSame(1, $exit);
        $this->assertStringContainsString($expected, $output);

        // Konsol membungkus baris panjang; tanpa spasi dan baris baru, rahasia yang terpotong pembungkus tetap tertangkap.
        $flat = (string) preg_replace('/\s+/', '', $output);
        $this->assertStringNotContainsString('RAHASIA-UJI', $flat);
        $this->assertStringNotContainsString('insertintoassets', $flat);

        foreach ($handler->getRecords() as $record) {
            $this->assertStringNotContainsString('RAHASIA-UJI', json_encode([$record->message, $record->context]) ?: '', 'Nilai ikatan tidak masuk log.');
        }

        $this->assertSame(0, DB::table('asset_drafts')->count(), 'Draft yang gagal dibuang.');
    }

    public function test_dm21_human_made_masters_are_reused_and_never_changed(): void
    {
        $this->actInTenant('SY');

        $parent = MasterCategory::query()->where('code', '010')->firstOrFail();
        $sub = MasterCategory::query()->where('parent_id', $parent->id)->where('name', 'Kursi')->firstOrFail();
        $item = MasterItem::query()->create(['master_category_id' => $sub->id, 'name' => 'Kursi Lipat', 'is_active' => true]);
        $other = MasterItem::query()->create(['master_category_id' => $sub->id, 'name' => 'Kursi Buatan Petugas', 'is_active' => true]);
        $aula = Location::query()->create([
            'parent_id' => Location::query()->where('level', 'utama')->where('code', '20')->firstOrFail()->id,
            'code' => '10',
            'name' => 'Aula Utama',
            'is_active' => true,
        ]);
        $borrower = Borrower::query()->create(['name' => 'OMK Paroki', 'institution' => 'Isian petugas', 'phone' => '0811-9999', 'address' => 'Alamat petugas', 'is_active' => true, 'internal_tenant_id' => null]);
        $stranger = Borrower::query()->create(['name' => 'Peminjam Buatan Petugas', 'institution' => 'Instansi petugas', 'phone' => '0811-8888', 'address' => 'Alamat lain petugas', 'is_active' => true, 'internal_tenant_id' => null]);
        app(TenantContext::class)->forget(false);
        User::factory()->create(['email' => 'orang.lain@example.test']);

        // Tabel bersama dan akun TIDAK PERNAH ditulis `demo:seed`: seluruh isinya dibekukan sebagai pembanding.
        $untouched = ['users', 'partners', 'donors', 'master_categories', 'master_statuses', 'shared_master_audit_logs', 'user_tenant_roles', 'user_tenant_role_events'];
        $untouchedBefore = [];

        foreach ($untouched as $table) {
            $untouchedBefore[$table] = DB::table($table)->get()->map(fn (object $row): string => (string) json_encode($row))->sort()->values()->all();
        }

        $tables = ['master_items', 'locations', 'borrowers'];
        $ids = [$item->id, $other->id, $aula->id, $borrower->id, $stranger->id];
        $before = [];

        foreach ($tables as $table) {
            $before[$table] = DB::table($table)->whereIn('id', $ids)->get()->map(fn (object $row): string => (string) json_encode($row))->sort()->values()->all();
        }

        [$exit, $output] = $this->runDemoSeed();

        $this->assertSame(0, $exit, $output);

        foreach ($tables as $table) {
            $after = DB::table($table)->whereIn('id', $ids)->get()->map(fn (object $row): string => (string) json_encode($row))->sort()->values()->all();
            $this->assertSame($before[$table], $after, "{$table}: baris buatan petugas tidak berubah sekolom pun.");
        }

        foreach ($untouched as $table) {
            $after = DB::table($table)->get()->map(fn (object $row): string => (string) json_encode($row))->sort()->values()->all();
            $this->assertSame($untouchedBefore[$table], $after, "{$table}: tidak pernah ditulis demo:seed.");
        }

        $sy = $this->tenantId('SY');
        $this->assertSame(1, DB::table('master_items')->where('tenant_id', $sy)->where('name', 'Kursi Lipat')->count(), 'Jenis Barang "Kursi Lipat" dipakai ulang, tidak digandakan.');
        $this->assertSame(1, DB::table('locations')->where('tenant_id', $sy)->where('name', 'Aula Utama')->count());
        $this->assertSame(1, DB::table('borrowers')->where('tenant_id', $sy)->where('name', 'OMK Paroki')->count());
        $this->assertSame(
            $item->id,
            DB::table('assets')->where('name_note', '[CONTOH] Kursi lipat A')->value('master_item_id'),
            'Aset memakai Jenis Barang buatan petugas.',
        );
        $this->assertSame(
            $aula->id,
            DB::table('assets')->where('name_note', '[CONTOH] Proyektor aula A')->value('location_id'),
            'Aset aula ditaruh di Ruangan buatan petugas.',
        );
        $this->assertSame(
            $borrower->id,
            DB::table('asset_loans')->join('assets', 'assets.id', '=', 'asset_loans.asset_id')->where('assets.name_note', '[CONTOH] Proyektor aula A')->value('asset_loans.borrower_id'),
            'Peminjaman memakai Peminjam buatan petugas.',
        );

        // 25 jenis barang rencana (1 sudah ada) + 1 buatan petugas di luar rencana.
        $this->assertSame(26, DB::table('master_items')->where('tenant_id', $sy)->count());
        $this->assertSame(1, DB::table('borrowers')->where('tenant_id', $sy)->where('name', 'Peminjam Buatan Petugas')->count());
        $this->assertStringContainsString('dibuat 13, sudah ada 1', $output, 'Ruangan SY: 13 baru, 1 dipakai ulang.');
        $this->assertStringContainsString('dibuat 24, sudah ada 1', $output, 'Jenis Barang SY: 24 baru, 1 dipakai ulang.');
        $this->assertStringContainsString('dibuat 2, sudah ada 1', $output, 'Peminjam SY: 2 baru, 1 dipakai ulang.');
    }
}
