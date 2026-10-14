<?php

namespace Tests\Feature\Concurrency;

use App\Exceptions\AssetLoanException;
use App\Models\Asset;
use App\Models\AssetLoan;
use App\Models\Borrower;
use App\Models\Tenant;
use App\Support\Assets\AssetLoanRecorder;
use App\Support\Assets\FiscalCalendar;
use App\Support\Transfers\InterTenantTransferLedger;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\BuildsConcurrencyWorld;
use Tests\Concerns\RequiresMySqlTestDatabase;
use Tests\Concerns\RunsConcurrentWorker;
use Tests\Support\ConcurrencyActions;
use Tests\TestCase;

/**
 * Checkpoint 5.5a (ADR-0012, G-161, G-162, G-165): Buku Perpindahan Antar Tenant dari proses PHP
 * terpisah ke satu MySQL sungguhan (M32 sampai M39). Urutan kunci baku: aset (X) -> baris peminjaman
 * -> penghitung (X) -> INSERT Buku -> INSERT langkah. Tiap hasil diperiksa terhadap isi database.
 */
#[Group('mysql')]
class InterTenantLedgerConcurrencyTest extends TestCase
{
    use BuildsConcurrencyWorld, RequiresMySqlTestDatabase, RunsConcurrentWorker;

    private function jp(): Tenant
    {
        return Tenant::query()->where('code', 'JP')->firstOrFail();
    }

    /**
     * Peminjam Internal SY yang menunjuk JP (hasil seeder).
     */
    private function internalBorrower(): Borrower
    {
        return Borrower::query()->where('internal_tenant_id', $this->jp()->id)->firstOrFail();
    }

    private function today(): string
    {
        return FiscalCalendar::today()->toDateString();
    }

    /**
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function recordJob(Asset $asset): array
    {
        return ['record_loan', [
            'tenant_id' => $this->sy->id,
            'asset_id' => $asset->id,
            'borrower_id' => $this->internalBorrower()->id,
            'loan_date' => $this->today(),
            'planned_return_date' => FiscalCalendar::today()->addDays(7)->toDateString(),
            'note' => 'uji konkurensi',
            'user_id' => $this->admin->id,
        ]];
    }

    /**
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function returnJob(AssetLoan $loan, string $name): array
    {
        return ['return_loan', [
            'tenant_id' => $this->sy->id,
            'loan_id' => $loan->id,
            'actual_return_date' => $this->today(),
            'returned_by_name' => $name,
            'return_condition_note' => 'Baik',
            'user_id' => $this->admin->id,
        ]];
    }

    /**
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function backfillJob(AssetLoan $loan): array
    {
        return ['backfill_loan', ['tenant_id' => $this->sy->id, 'loan_id' => $loan->id]];
    }

    /**
     * Peminjaman Internal terbuka SUDAH ter-commit lewat pencatat sungguhan (dengan baris Buku).
     */
    private function openLedgerLoan(Asset $asset): AssetLoan
    {
        app(InterTenantTransferLedger::class)->prepare();

        return app(AssetLoanRecorder::class)->record(
            $asset,
            $this->internalBorrower()->id,
            $this->today(),
            FiscalCalendar::today()->addDays(7)->toDateString(),
            null,
            $this->admin,
        );
    }

    /**
     * Peminjaman Internal terbuka TANPA baris Buku (dicatat sebelum Buku lahir).
     */
    private function openLoanWithoutLedger(Asset $asset): AssetLoan
    {
        $loan = AssetLoan::factory()->create(['asset_id' => $asset->id, 'borrower_id' => $this->internalBorrower()->id]);
        DB::table('assets')->where('id', $asset->id)->update(['is_on_loan' => true]);

        return $loan;
    }

    /**
     * @param  list<array<string, mixed>>  $results
     */
    private function assertNoDeadlock(array $results): void
    {
        foreach ($results as $result) {
            $this->assertNotSame('40001', $result['exception']['sql_state'] ?? null, 'Deadlock (1213) tidak boleh terjadi: '.json_encode($results));
        }
    }

    private function stepsOf(string $transferId): array
    {
        return DB::table('inter_tenant_transfer_steps')->where('inter_tenant_transfer_id', $transferId)->pluck('step')->sort()->values()->all();
    }

    /**
     * M32 -- dua pencatat Internal atas aset yang sama, keduanya sudah memuat modelnya (basi) lalu
     * tertahan di kunci aset: tepat satu peminjaman dan satu baris Buku dengan dua langkah; yang kalah
     * `already_on_loan` tanpa meninggalkan baris Buku maupun nomor yang terpakai.
     */
    public function test_m32_two_internal_recorders_of_the_same_asset_write_one_loan_and_one_ledger_row(): void
    {
        $asset = $this->makeAsset();
        app(InterTenantTransferLedger::class)->prepare();

        $results = $this->raceBehindRowLock('assets', $asset->id, [$this->recordJob($asset), $this->recordJob($asset)]);
        $succeeded = array_values(array_filter($results, fn (array $r): bool => $r['ok']));
        $failed = array_values(array_filter($results, fn (array $r): bool => ! $r['ok']));

        $this->assertNoDeadlock($results);
        $this->assertCount(1, $succeeded, json_encode($results));
        $this->assertCount(1, $failed, json_encode($results));
        $this->assertSame(AssetLoanException::REASON_ALREADY_ON_LOAN, $failed[0]['exception']['reason']);

        $this->assertSame(1, $this->rowCount('asset_loans', 'asset_id', $asset->id));
        $this->assertSame(1, $this->rowCount('inter_tenant_transfers'));
        $transfer = DB::table('inter_tenant_transfers')->first();
        $this->assertSame($succeeded[0]['data']['loan_id'], $transfer->asset_loan_id);
        $this->assertSame(['berjalan', 'diajukan'], $this->stepsOf($transfer->id));
        $this->assertSame(1, (int) DB::table('inter_tenant_transfer_counters')->sum('last_number'));
        $this->assertTrue($asset->fresh()->is_on_loan);
    }

    /**
     * M33 -- dua pengembalian atas peminjaman Internal yang sama: tepat satu berhasil, langkah penutup
     * tidak ganda (empat langkah berbeda), dan status Buku Selesai.
     */
    public function test_m33_two_returns_of_the_same_internal_loan_do_not_duplicate_the_closing_steps(): void
    {
        $asset = $this->makeAsset();
        $loan = $this->openLedgerLoan($asset);

        $results = $this->raceBehindRowLock('assets', $asset->id, [$this->returnJob($loan, 'Pertama'), $this->returnJob($loan, 'Kedua')]);

        $this->assertNoDeadlock($results);
        $this->assertCount(1, array_filter($results, fn (array $r): bool => $r['ok']), json_encode($results));
        $this->assertSame(AssetLoanException::REASON_ALREADY_RETURNED, collect($results)->firstWhere('ok', false)['exception']['reason']);

        $this->assertSame(1, $this->rowCount('inter_tenant_transfers'));
        $transfer = DB::table('inter_tenant_transfers')->first();
        $this->assertSame('selesai', $transfer->status);
        $this->assertSame(['berjalan', 'diajukan', 'dikembalikan', 'selesai'], $this->stepsOf($transfer->id));
    }

    /**
     * M34a -- backfill menang atas pengembalian: Buku Berjalan dibuat lebih dulu, lalu pengembalian
     * melengkapinya. Satu baris, empat langkah, Selesai, tanpa deadlock.
     */
    public function test_m34a_a_backfill_that_wins_over_a_return_is_completed_by_the_return(): void
    {
        $asset = $this->makeAsset();
        $loan = $this->openLoanWithoutLedger($asset);
        app(InterTenantTransferLedger::class)->prepare();

        $results = $this->raceBehindRowLock('assets', $asset->id, [$this->backfillJob($loan), $this->returnJob($loan, 'Pak Budi')]);

        $this->assertNoDeadlock($results);
        $this->assertTrue($results[0]['ok'], json_encode($results));
        $this->assertTrue($results[1]['ok'], json_encode($results));
        $this->assertSame(1, $this->rowCount('inter_tenant_transfers'));
        $transfer = DB::table('inter_tenant_transfers')->first();
        $this->assertSame('selesai', $transfer->status);
        $this->assertSame(['berjalan', 'diajukan', 'dikembalikan', 'selesai'], $this->stepsOf($transfer->id));
        $this->assertFalse($asset->fresh()->is_on_loan);
    }

    /**
     * M34b -- pengembalian menang atas backfill: pengembalian membuat baris lengkap, backfill membaca
     * peminjaman sudah ditutup sesudah aset terkunci dan tidak membuat apa pun.
     */
    public function test_m34b_a_return_that_wins_over_a_backfill_leaves_the_backfill_with_nothing_to_do(): void
    {
        $asset = $this->makeAsset();
        $loan = $this->openLoanWithoutLedger($asset);
        app(InterTenantTransferLedger::class)->prepare();

        $results = $this->raceBehindRowLock('assets', $asset->id, [$this->returnJob($loan, 'Pak Budi'), $this->backfillJob($loan)]);

        $this->assertNoDeadlock($results);
        $this->assertTrue($results[0]['ok'], json_encode($results));
        $this->assertTrue($results[1]['ok'], json_encode($results));
        $this->assertNull($results[1]['data']['transfer_id']);
        $this->assertSame(1, $this->rowCount('inter_tenant_transfers'));
        $transfer = DB::table('inter_tenant_transfers')->first();
        $this->assertSame('selesai', $transfer->status);
        $this->assertSame(['berjalan', 'diajukan', 'dikembalikan', 'selesai'], $this->stepsOf($transfer->id));
        $this->assertSame(1, (int) DB::table('inter_tenant_transfer_counters')->sum('last_number'));
    }

    /**
     * M35 -- dua backfill bersamaan atas peminjaman yang sama: satu baris, dua langkah, kedua proses
     * selesai dengan baris yang sama dan nomor hanya terpakai sekali.
     */
    public function test_m35_two_concurrent_backfills_of_the_same_loan_write_one_row(): void
    {
        $asset = $this->makeAsset();
        $loan = $this->openLoanWithoutLedger($asset);
        app(InterTenantTransferLedger::class)->prepare();

        $results = $this->raceBehindRowLock('assets', $asset->id, [$this->backfillJob($loan), $this->backfillJob($loan)]);

        $this->assertNoDeadlock($results);
        $this->assertTrue($results[0]['ok'], json_encode($results));
        $this->assertTrue($results[1]['ok'], json_encode($results));
        $this->assertSame($results[0]['data']['transfer_id'], $results[1]['data']['transfer_id']);
        $this->assertSame(1, $this->rowCount('inter_tenant_transfers'));
        $this->assertSame(['berjalan', 'diajukan'], $this->stepsOf($results[0]['data']['transfer_id']));
        $this->assertSame(1, (int) DB::table('inter_tenant_transfer_counters')->sum('last_number'));
        $this->assertNotNull(DB::table('inter_tenant_transfers')->value('backfilled_at'));
    }

    /**
     * M36 -- UNIQUE `asset_loan_id` sebagai penjaga TERAKHIR: dua INSERT Buku untuk peminjaman yang sama
     * dari dua proses dengan Ledger dan kunci aset DILANGKAHI. Penahan menyisipkan lebih dulu tanpa
     * commit; INSERT kedua tertahan di indeks unik lalu gagal 23000 dengan nama indeks yang dikenali
     * {@see InterTenantTransferLedger::isLoanUniqueViolation()}. Kontrol: bila penahan ROLLBACK, INSERT
     * yang tertahan berhasil.
     */
    public function test_m36_the_unique_loan_index_is_the_last_guard_and_a_rollback_releases_it(): void
    {
        $asset = $this->makeAsset();
        $loan = $this->openLoanWithoutLedger($asset);
        $params = ['tenant_id' => $this->sy->id, 'asset_id' => $asset->id, 'loan_id' => $loan->id, 'to_tenant_id' => $this->jp()->id, 'user_id' => $this->admin->id];

        $holder = $this->extraConnection('mysql_holder');
        $holder->beginTransaction();
        $holder->table('inter_tenant_transfers')->insert(ConcurrencyActions::rawLedgerRow((string) Str::uuid7(), $params));

        try {
            $handle = $this->startWorker('insert_ledger_raw', $params);
            $this->waitUntilBlocked(1, 15);
        } finally {
            $holder->commit();
        }

        $result = $this->collectWorker($handle);

        $this->assertFalse($result['ok'], json_encode($result));
        $this->assertSame('23000', $result['exception']['sql_state']);
        $this->assertStringContainsString('inter_tenant_transfers.itt_asset_loan_id_unique', $result['exception']['message']);
        $this->assertSame(1, $this->rowCount('inter_tenant_transfers'));

        // Kontrol: dengan penahan ROLLBACK, INSERT yang tertahan berhasil.
        DB::table('inter_tenant_transfers')->delete();
        $holder->beginTransaction();
        $holder->table('inter_tenant_transfers')->insert(ConcurrencyActions::rawLedgerRow((string) Str::uuid7(), $params));

        try {
            $handle = $this->startWorker('insert_ledger_raw', $params);
            $this->waitUntilBlocked(1, 15);
        } finally {
            $holder->rollBack();
        }

        $control = $this->collectWorker($handle);

        $this->assertTrue($control['ok'], json_encode($control));
        $this->assertSame(1, $this->rowCount('inter_tenant_transfers'));
    }

    /**
     * M37 -- dua pencatat Internal atas aset BERBEDA tertahan di baris penghitung yang sama: keduanya
     * berhasil berurutan dengan nomor berbeda dan tanpa 1213 (aset X -> penghitung X searah).
     */
    public function test_m37_recorders_of_different_assets_get_different_numbers_without_a_deadlock(): void
    {
        $first = $this->makeAsset();
        $second = $this->makeAsset();
        app(InterTenantTransferLedger::class)->prepare();

        $results = $this->raceBehindRowLock('inter_tenant_transfer_counters', $this->sy->id, [$this->recordJob($first), $this->recordJob($second)], 'tenant_id');

        $this->assertNoDeadlock($results);
        $this->assertTrue($results[0]['ok'], json_encode($results));
        $this->assertTrue($results[1]['ok'], json_encode($results));

        $year = FiscalCalendar::now()->year;
        $this->assertEqualsCanonicalizing(
            ["SY-BP-{$year}-0001", "SY-BP-{$year}-0002"],
            DB::table('inter_tenant_transfers')->pluck('transfer_number')->all(),
        );
        $this->assertSame(2, (int) DB::table('inter_tenant_transfer_counters')->sum('last_number'));
        $this->assertSame(2, $this->rowCount('asset_loans'));
        $this->assertSame(4, $this->rowCount('inter_tenant_transfer_steps'));
    }

    /**
     * M38 -- balapan baris penghitung PERTAMA lewat pencatat sungguhan: penahan menyisipkan baris
     * penghitung tanpa commit; `prepare()` dua pencatat (INSERT IGNORE autocommit) tertahan di baris
     * itu, lalu keduanya mengabaikan duplikatnya dan bergiliran mengunci baris yang sama. Satu baris
     * penghitung (UNIQUE), nomor 0001 dan 0002, tanpa 1213 maupun 1062.
     */
    public function test_m38_a_race_for_the_first_counter_row_through_the_recorders_hands_out_distinct_numbers(): void
    {
        $assets = [$this->makeAsset(), $this->makeAsset()];
        DB::table('inter_tenant_transfer_counters')->delete();
        $year = FiscalCalendar::now()->year;

        $holder = $this->extraConnection('mysql_holder');
        $holder->beginTransaction();
        $holder->table('inter_tenant_transfer_counters')->insert([
            'id' => (string) Str::uuid7(), 'tenant_id' => $this->sy->id, 'year' => $year, 'last_number' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        try {
            $handles = [];

            foreach ($assets as $index => $asset) {
                [$action, $params] = $this->recordJob($asset);
                $handles[] = $this->startWorker($action, $params);
                $this->waitUntilBlocked($index + 1);
            }
        } finally {
            $holder->commit();
        }

        $results = array_map(fn (int $handle): array => $this->collectWorker($handle), $handles);

        $this->assertNoDeadlock($results);
        $this->assertTrue($results[0]['ok'], json_encode($results));
        $this->assertTrue($results[1]['ok'], json_encode($results));
        $this->assertEqualsCanonicalizing(
            ["SY-BP-{$year}-0001", "SY-BP-{$year}-0002"],
            DB::table('inter_tenant_transfers')->pluck('transfer_number')->all(),
        );
        $this->assertSame(1, $this->rowCount('inter_tenant_transfer_counters'));
        $this->assertSame(2, (int) DB::table('inter_tenant_transfer_counters')->value('last_number'));
    }

    /**
     * M38b -- jalur cadangan tanpa `prepare()`: penahan menyisipkan baris penghitung tanpa commit; dua
     * pekerja yang butuh baris itu tertahan, lalu bergiliran mengunci baris yang sama. Satu baris
     * penghitung (UNIQUE), nomor 0001 dan 0002, tanpa 1213/1062.
     */
    public function test_m38b_a_race_for_the_first_counter_row_without_prepare_hands_out_distinct_numbers(): void
    {
        $loans = [];

        foreach ([$this->makeAsset(), $this->makeAsset()] as $asset) {
            $loans[] = $this->openLoanWithoutLedger($asset);
        }

        DB::table('inter_tenant_transfer_counters')->delete();
        $year = FiscalCalendar::now()->year;

        $holder = $this->extraConnection('mysql_holder');
        $holder->beginTransaction();
        $holder->table('inter_tenant_transfer_counters')->insert([
            'id' => (string) Str::uuid7(), 'tenant_id' => $this->sy->id, 'year' => $year, 'last_number' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        try {
            $handles = [];

            foreach ($loans as $index => $loan) {
                $handles[] = $this->startWorker('record_open_without_prepare', [
                    'tenant_id' => $this->sy->id, 'loan_id' => $loan->id, 'user_id' => $this->admin->id,
                ]);
                $this->waitUntilBlocked($index + 1);
            }
        } finally {
            $holder->commit();
        }

        $results = array_map(fn (int $handle): array => $this->collectWorker($handle), $handles);

        $this->assertNoDeadlock($results);
        $this->assertTrue($results[0]['ok'], json_encode($results));
        $this->assertTrue($results[1]['ok'], json_encode($results));
        $this->assertEqualsCanonicalizing(["SY-BP-{$year}-0001", "SY-BP-{$year}-0002"], array_column(array_column($results, 'data'), 'transfer_number'));
        $this->assertSame(1, $this->rowCount('inter_tenant_transfer_counters'));
        $this->assertSame(2, (int) DB::table('inter_tenant_transfer_counters')->value('last_number'));
        $this->assertSame(2, $this->rowCount('inter_tenant_transfers'));
    }

    /**
     * M39 -- rollback keempat migrasi Buku di MySQL bersih (tabel dan kolom `borrowers.internal_tenant_id`
     * terbuang, kunci asing dulu), naik lagi memulihkan skema beserta indeks dan UNIQUE-nya; naik-turun
     * kedua kali tidak bentrok, dan UNIQUE tetap menjaga sesudahnya.
     */
    public function test_m39_rolling_the_ledger_migrations_back_and_forward_twice_restores_the_schema(): void
    {
        $assertSchema = function (): void {
            $this->assertTrue(Schema::hasTable('inter_tenant_transfers'));
            $this->assertTrue(Schema::hasTable('inter_tenant_transfer_steps'));
            $this->assertTrue(Schema::hasTable('inter_tenant_transfer_counters'));
            $this->assertTrue(Schema::hasColumn('borrowers', 'internal_tenant_id'));

            $this->assertTrue(collect(Schema::getIndexes('inter_tenant_transfers'))->firstWhere('name', 'itt_asset_loan_id_unique')['unique'] ?? false);
            $this->assertTrue(collect(Schema::getIndexes('inter_tenant_transfer_steps'))->firstWhere('name', 'itt_steps_transfer_step_unique')['unique'] ?? false);
            $this->assertTrue(collect(Schema::getIndexes('inter_tenant_transfer_counters'))->firstWhere('name', 'itt_counters_tenant_year_unique')['unique'] ?? false);
            $this->assertNotNull(collect(Schema::getIndexes('borrowers'))->firstWhere('name', 'borrowers_internal_tenant_id_index'));
        };

        $assertSchema();

        // Tabel diisi dulu supaya rollback membuang data nyata, bukan tabel kosong.
        $this->openLedgerLoan($this->makeAsset());
        $this->assertSame(1, $this->rowCount('inter_tenant_transfers'));

        $rollBackLedger = function (): int {
            foreach ([
                // Migrasi Hibah (5.6a) bergantung pada tabel Buku: dilepas lebih dulu (kunci asing potret nilai).
                'database/migrations/2026_10_12_151511_create_inter_tenant_grant_valuations_table.php',
                'database/migrations/2026_10_12_151510_add_grant_columns_to_inter_tenant_transfers_table.php',
                'database/migrations/2026_10_12_091223_create_inter_tenant_transfer_counters_table.php',
                'database/migrations/2026_10_12_091222_create_inter_tenant_transfer_steps_table.php',
                'database/migrations/2026_10_12_091221_create_inter_tenant_transfers_table.php',
                'database/migrations/2026_10_12_091220_add_internal_tenant_id_to_borrowers_table.php',
            ] as $path) {
                $result = Artisan::call('migrate:rollback', ['--path' => $path, '--force' => true]);

                if ($result !== 0) {
                    return $result;
                }
            }

            return 0;
        };

        for ($round = 1; $round <= 2; $round++) {
            $this->assertSame(0, $rollBackLedger(), "rollback ke-{$round}");
            $this->assertFalse(Schema::hasTable('inter_tenant_transfers'));
            $this->assertFalse(Schema::hasTable('inter_tenant_transfer_steps'));
            $this->assertFalse(Schema::hasTable('inter_tenant_transfer_counters'));
            $this->assertFalse(Schema::hasColumn('borrowers', 'internal_tenant_id'));
            $this->assertTrue(Schema::hasTable('asset_loans'), 'Migrasi sebelum Buku tidak ikut terbuang.');

            $this->assertSame(0, Artisan::call('migrate', ['--force' => true]), "migrate ke-{$round}");
            $assertSchema();
            $this->assertSame(0, $this->rowCount('inter_tenant_transfers'));
        }

        // Kolom penanda ikut terbuang oleh rollback; tandai ulang Peminjam Internal seperti backfill langkah 1.
        DB::table('borrowers')->where('tenant_id', $this->sy->id)->where('name', 'Internal — Tenant JP')
            ->update(['internal_tenant_id' => $this->jp()->id]);

        // Sesudah naik lagi, UNIQUE `asset_loan_id` tetap menjaga.
        $asset = $this->makeAsset();
        $loan = $this->openLoanWithoutLedger($asset);
        $params = ['asset_id' => $asset->id, 'loan_id' => $loan->id, 'to_tenant_id' => $this->jp()->id, 'user_id' => $this->admin->id];
        DB::table('inter_tenant_transfers')->insert(ConcurrencyActions::rawLedgerRow((string) Str::uuid7(), $params));

        try {
            DB::table('inter_tenant_transfers')->insert(ConcurrencyActions::rawLedgerRow((string) Str::uuid7(), $params));
            $this->fail('UNIQUE harus kembali berlaku sesudah migrasi naik.');
        } catch (QueryException $e) {
            $this->assertSame('23000', (string) $e->getCode());
        }
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: bool}>
     */
    public static function borrowerChangesBehindALock(): array
    {
        return [
            'cabut_internal' => [['internal_tenant_id' => null], true],
            'nonaktif' => [['is_active' => false], false],
        ];
    }

    /**
     * M58 -- PENJAGA, bukan observasi (checkpoint 5.8b; G-166 butir 9 dan G-140 butir 3): `assertBorrowerUsable`
     * membaca baris Peminjam dengan kunci BERSAMA. Penahan mengubah baris Peminjam Internal (menuju JP)
     * TANPA commit -- hanya baris `borrowers` yang terkunci -- lalu pencatat pinjam dimulai dan DITUNGGU
     * tertahan di baris itu SEBELUM penahan commit. Sesudah commit pencatat membaca nilai BARU: mencabut
     * penanda Internal membuat peminjaman biasa (tanpa baris Buku, penghitung tetap 0); menonaktifkan
     * Peminjam menolak `borrower_unavailable` tanpa peminjaman maupun baris Buku. Yang dibuktikan: baris
     * Peminjam dibaca sebagai bacaan BERKUNCI, sehingga isinya nilai terbaru yang sudah di-commit, BUKAN
     * bahwa pencatat menunggu. Tanpa `sharedLock()` pencatat membaca nilai LAMA tetapi tetap tertahan di
     * INSERT `asset_loans` (pemeriksaan kunci asing `borrower_id` mengambil kunci bersama pada baris
     * Peminjam); test merah karena HASIL AKHIR berbeda (`cabut_internal` menulis 1 baris Buku, `nonaktif`
     * berhasil padahal harus `borrower_unavailable`), bukan karena `waitUntilBlocked`.
     *
     * @param  array<string, mixed>  $change
     */
    #[DataProvider('borrowerChangesBehindALock')]
    public function test_m58_a_borrower_changed_behind_a_lock_is_read_fresh_by_the_recorder(array $change, bool $loanSucceeds): void
    {
        if (! $this->canObserveLockWaits()) {
            $this->markTestSkipped('Butuh hak PROCESS untuk mengamati lock wait (INNODB_TRX).');
        }

        $asset = $this->makeAsset();
        $borrower = $this->internalBorrower();
        app(InterTenantTransferLedger::class)->prepare();

        // Data awal: Peminjam memang Internal menuju JP dan aktif; penghitung SY ada dan 0.
        $this->assertSame($this->jp()->id, $borrower->internal_tenant_id);
        $this->assertTrue($borrower->is_active);
        $this->assertSame(1, $this->rowCount('inter_tenant_transfer_counters', 'tenant_id', $this->sy->id));
        $this->assertSame(0, (int) DB::table('inter_tenant_transfer_counters')->sum('last_number'));

        $holder = $this->extraConnection('mysql_holder');
        $holder->beginTransaction();
        $holder->table('borrowers')->where('id', $borrower->id)->update($change);

        try {
            [$action, $params] = $this->recordJob($asset);
            $handle = $this->startWorker($action, $params);
            $this->waitUntilBlocked(1, 15);
        } finally {
            $holder->commit();
        }

        $result = $this->collectWorker($handle);

        if ($loanSucceeds) {
            $this->assertTrue($result['ok'], json_encode($result));
            $this->assertSame(1, $this->rowCount('asset_loans', 'asset_id', $asset->id));
            $this->assertSame(0, $this->rowCount('inter_tenant_transfers'));
            $this->assertSame(0, (int) DB::table('inter_tenant_transfer_counters')->sum('last_number'));
            $this->assertTrue($asset->fresh()->is_on_loan);
            $this->assertNull(DB::table('borrowers')->where('id', $borrower->id)->value('internal_tenant_id'));

            return;
        }

        $this->assertFalse($result['ok'], json_encode($result));
        $this->assertSame(AssetLoanException::REASON_BORROWER_UNAVAILABLE, $result['exception']['reason']);
        $this->assertSame(0, $this->rowCount('asset_loans', 'asset_id', $asset->id));
        $this->assertSame(0, $this->rowCount('inter_tenant_transfers'));
        $this->assertFalse($asset->fresh()->is_on_loan);
    }

    /**
     * M58c -- OBSERVASI celah G-166 butir 6 (tanpa mutasi; DITERIMA sebagai utang, keputusan pemilik 14 Okt
     * 2026): aturan `InternalBorrowerTenant` ("tidak boleh dicabut selama ada peminjaman terbuka") dibaca
     * TANPA kunci, jadi dapat berlomba dengan pencatatan pinjam. Skenario: (1) penahan mengunci baris penghitung SY;
     * (2) `record_loan` Internal sudah menyisipkan peminjaman (belum commit) dan memegang kunci bersama Peminjam,
     * tertahan di penghitung; (3) `update_borrower` (aturan SAMA dengan `SaveBorrowerRequest`, lalu `update()`)
     * mencabut penanda: aturan lolos karena peminjaman yang belum commit tidak terlihat, UPDATE tertahan di
     * kunci bersama; (4) penahan commit. HARAPAN SEKARANG (celah ada): kedua pekerja berhasil, satu
     * peminjaman terbuka, satu baris Buku menuju JP, dan Peminjam kini TANPA penanda Internal -- peminjaman
     * Internal terbuka milik Peminjam yang sudah dicabut. Bila pemilik kelak menutup celah ini, harapan
     * dibalik (update ditolak `has_open_loans`). KONTROL: sesudahnya `update_borrower` biasa (null -> AG) ditolak
     * `has_open_loans`, membuktikan aksi benar-benar menjalankan aturannya.
     */
    public function test_m58c_observation_a_marker_removal_racing_an_internal_loan_slips_through_the_unlocked_rule(): void
    {
        if (! $this->canObserveLockWaits()) {
            $this->markTestSkipped('Butuh hak PROCESS untuk mengamati lock wait (INNODB_TRX).');
        }

        $asset = $this->makeAsset();
        $borrower = $this->internalBorrower();
        app(InterTenantTransferLedger::class)->prepare();
        $this->assertSame($this->jp()->id, $borrower->internal_tenant_id);

        $holder = $this->extraConnection('mysql_holder');
        $holder->beginTransaction();
        $holder->table('inter_tenant_transfer_counters')->where('tenant_id', $this->sy->id)->lockForUpdate()->get();

        try {
            [$action, $params] = $this->recordJob($asset);
            $recordHandle = $this->startWorker($action, $params);
            $this->waitUntilBlocked(1, 15);

            $updateHandle = $this->startWorker('update_borrower', [
                'tenant_id' => $this->sy->id, 'borrower_id' => $borrower->id, 'internal_tenant_id' => null,
            ]);
            $this->waitUntilBlocked(2, 15);
        } finally {
            $holder->commit();
        }

        $record = $this->collectWorker($recordHandle);
        $update = $this->collectWorker($updateHandle);

        $this->assertTrue($record['ok'], json_encode($record));
        $this->assertTrue($update['ok'], 'Celah diamati: pencabutan lolos. '.json_encode($update));
        $this->assertSame(1, DB::table('asset_loans')->where('asset_id', $asset->id)->whereNull('actual_return_date')->count());
        $this->assertSame(1, $this->rowCount('inter_tenant_transfers'));
        $this->assertSame($this->jp()->id, DB::table('inter_tenant_transfers')->value('to_tenant_id'));
        $this->assertNull(DB::table('borrowers')->where('id', $borrower->id)->value('internal_tenant_id'));

        // Kontrol: dengan peminjaman terbuka sudah ter-commit, aturan yang SAMA menolak perubahan berikutnya.
        $handle = $this->startWorker('update_borrower', [
            'tenant_id' => $this->sy->id, 'borrower_id' => $borrower->id, 'internal_tenant_id' => Tenant::query()->where('code', 'AG')->value('id'),
        ]);
        $control = $this->collectWorker($handle);

        $this->assertFalse($control['ok'], json_encode($control));
        $this->assertSame([__('validation.custom.borrower_internal.has_open_loans')], $control['exception']['errors']['internal_tenant_id'] ?? null);
        $this->assertNull(DB::table('borrowers')->where('id', $borrower->id)->value('internal_tenant_id'));
    }

    /**
     * M59 -- OBSERVASI jalur cadangan penghitung pada pergantian tahun (G-166 butir 7; deadlock yang TIDAK
     * dicakup M38b, karena di M38b penahan sudah menyisipkan baris penghitung). Tahun baru = tak ada baris
     * penghitung. Dua pekerja `recordLoanOpened` TANPA `prepare()` (dua aset, dua peminjaman Internal terbuka tanpa
     * Buku). Penahan mengunci (SY, tahun ini) lewat indeks unik `(tenant_id, year)` pada baris yang TIDAK ADA
     * (kunci celah); W1 dan W2 mengambil kunci celah yang saling kompatibel, lalu INSERT IGNORE keduanya
     * meminta kunci sisip yang saling menunggu: siklus. Diharapkan tepat satu berhasil (nomor 0001) dan satu
     * jadi korban 1213 (sql_state 40001, jenis yang dikenali `ConcurrencyFailure`; di layar toast "coba lagi").
     * Identitas korban TIDAK ditegaskan. Butuh hak PROCESS dan `innodb_deadlock_detect = 1`; tanpa itu SKIP.
     */
    public function test_m59_observation_a_new_year_without_a_counter_row_makes_the_fallback_path_deadlock_once(): void
    {
        if (! $this->canObserveLockWaits()) {
            $this->markTestSkipped('Butuh hak PROCESS untuk mengamati lock wait (INNODB_TRX).');
        }

        if ((int) DB::selectOne('SELECT @@innodb_deadlock_detect AS d')->d !== 1) {
            $this->markTestSkipped('Butuh innodb_deadlock_detect = 1: tanpa deteksi, siklus hanya berakhir lewat batas tunggu kunci.');
        }

        $loans = [];

        foreach ([$this->makeAsset(), $this->makeAsset()] as $asset) {
            $loans[] = $this->openLoanWithoutLedger($asset);
        }

        DB::table('inter_tenant_transfer_counters')->delete();
        $year = FiscalCalendar::now()->year;

        $holder = $this->extraConnection('mysql_holder');
        $holder->beginTransaction();
        $holder->table('inter_tenant_transfer_counters')->where('tenant_id', $this->sy->id)->where('year', $year)->lockForUpdate()->get();

        try {
            $handles = [];

            foreach ($loans as $index => $loan) {
                $handles[] = $this->startWorker('record_open_without_prepare', [
                    'tenant_id' => $this->sy->id, 'loan_id' => $loan->id, 'user_id' => $this->admin->id,
                ]);
                $this->waitUntilBlocked($index + 1, 15);
            }
        } finally {
            $holder->commit();
        }

        $results = array_map(fn (int $handle): array => $this->collectWorker($handle), $handles);
        fwrite(STDERR, sprintf("\n[M59] W1=%s\n[M59] W2=%s\n", json_encode($results[0]), json_encode($results[1])));

        $succeeded = array_values(array_filter($results, fn (array $r): bool => $r['ok']));
        $failed = array_values(array_filter($results, fn (array $r): bool => ! $r['ok']));

        $this->assertCount(1, $succeeded, 'Tepat satu pekerja selamat: '.json_encode($results));
        $this->assertCount(1, $failed, json_encode($results));
        $this->assertSame("SY-BP-{$year}-0001", $succeeded[0]['data']['transfer_number']);
        $this->assertSame('40001', $failed[0]['exception']['sql_state']);
        $this->assertStringContainsString('1213', $failed[0]['exception']['message']);

        $this->assertSame(1, $this->rowCount('inter_tenant_transfer_counters'));
        $this->assertSame(1, (int) DB::table('inter_tenant_transfer_counters')->value('last_number'));
        $this->assertSame(1, $this->rowCount('inter_tenant_transfers'));
    }
}
