<?php

namespace Tests\Feature\Concurrency;

use App\Exceptions\AssetLoanException;
use App\Exceptions\AssetTransferException;
use App\Models\Asset;
use App\Models\AssetLoan;
use App\Models\Borrower;
use App\Models\MasterStatus;
use App\Models\TransferReason;
use App\Support\Assets\AssetLoanRecorder;
use App\Support\Assets\AssetLoanReturner;
use App\Support\Assets\FiscalCalendar;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\BuildsConcurrencyWorld;
use Tests\Concerns\RequiresMySqlTestDatabase;
use Tests\Concerns\RunsConcurrentWorker;
use Tests\Support\ConcurrencyActions;
use Tests\TestCase;

/**
 * Checkpoint 5.4a (G-70, G-137, BR-131, BR-133): peminjaman dan pengembalian dari
 * proses PHP terpisah ke satu MySQL sungguhan. `AssetLoanRecorder` mengunci aset
 * (eksklusif) -> baris status aset (bersama) -> Peminjam (bersama);
 * `AssetLoanReturner` mengunci aset (eksklusif) -> baris peminjaman (eksklusif).
 *
 * Titik tahan: penahan mengunci baris yang dikunci PERTAMA oleh kode produksi
 * (aset), sehingga setiap anak sudah memuat modelnya (basi) sebelum tertahan.
 * Tiap hasil diperiksa terhadap isi database, bukan hanya status proses.
 */
#[Group('mysql')]
class AssetLoanConcurrencyTest extends TestCase
{
    use BuildsConcurrencyWorld, RequiresMySqlTestDatabase, RunsConcurrentWorker;

    private const MIGRATION = 'database/migrations/2026_10_11_010001_create_asset_loans_table.php';

    private function today(): string
    {
        return FiscalCalendar::today()->toDateString();
    }

    private function borrower(): Borrower
    {
        return Borrower::factory()->create(['tenant_id' => $this->sy->id]);
    }

    /**
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function recordJob(Asset $asset, ?Borrower $borrower = null): array
    {
        return ['record_loan', [
            'tenant_id' => $this->sy->id,
            'asset_id' => $asset->id,
            'borrower_id' => ($borrower ?? $this->borrower())->id,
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
    private function moveJob(Asset $asset): array
    {
        return ['move', [
            'tenant_id' => $this->sy->id,
            'asset_id' => $asset->id,
            'to_location_id' => $this->makeRoom()->id,
            'reason_id' => TransferReason::factory()->create(['tenant_id' => $this->sy->id])->id,
            'expected_location_id' => $asset->location_id,
            'user_id' => $this->admin->id,
        ]];
    }

    /**
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function statusJob(Asset $asset, MasterStatus $target): array
    {
        return ['change_status', [
            'tenant_id' => $this->sy->id,
            'asset_id' => $asset->id,
            'target_id' => $target->id,
            'user_id' => $this->admin->id,
            'note' => 'uji konkurensi',
        ]];
    }

    /**
     * Peminjaman terbuka sungguhan yang sudah ter-commit sebelum anak mulai.
     */
    private function openLoan(Asset $asset): AssetLoan
    {
        return app(AssetLoanRecorder::class)->record(
            $asset,
            $this->borrower()->id,
            $this->today(),
            FiscalCalendar::today()->addDays(7)->toDateString(),
            null,
            $this->admin,
        );
    }

    private function lockingStatus(): MasterStatus
    {
        return MasterStatus::factory()->create(['name' => 'Dikunci Admin', 'mengunci_transaksi' => true, 'is_system' => false]);
    }

    private function openLoanCount(Asset $asset): int
    {
        return DB::table('asset_loans')->where('asset_id', $asset->id)->whereNull('actual_return_date')->count();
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

    /**
     * M24 -- dua pencatat atas aset yang sama, keduanya sudah memuat modelnya (basi) lalu tertahan
     * di belakang kunci aset: tepat satu berhasil, yang lain `already_on_loan`, TEPAT satu baris
     * terbuka di database, dan penanda menyala.
     */
    public function test_m24_two_recorders_of_the_same_asset_write_one_open_loan_and_one_is_already_on_loan(): void
    {
        $asset = $this->makeAsset();

        $results = $this->raceBehindRowLock('assets', $asset->id, [$this->recordJob($asset), $this->recordJob($asset)]);
        $succeeded = array_values(array_filter($results, fn (array $r): bool => $r['ok']));
        $failed = array_values(array_filter($results, fn (array $r): bool => ! $r['ok']));

        $this->assertCount(1, $succeeded, 'Tepat satu pencatat berhasil: '.json_encode($results));
        $this->assertCount(1, $failed, json_encode($results));
        $this->assertSame(AssetLoanException::class, $failed[0]['exception']['class']);
        $this->assertSame(AssetLoanException::REASON_ALREADY_ON_LOAN, $failed[0]['exception']['reason']);

        $this->assertSame(1, $this->rowCount('asset_loans', 'asset_id', $asset->id));
        $this->assertSame(1, $this->openLoanCount($asset));
        $this->assertSame($succeeded[0]['data']['loan_id'], AssetLoan::query()->where('asset_id', $asset->id)->sole()->id);
        $this->assertTrue($asset->fresh()->is_on_loan);
    }

    /**
     * M25 -- dua pengembalian atas baris yang sama: tepat satu berhasil, yang lain
     * `already_returned`, dan nilai pertama yang tersimpan (bukan ditimpa).
     */
    public function test_m25_two_returns_of_the_same_loan_keep_the_first_values_and_one_is_already_returned(): void
    {
        $asset = $this->makeAsset();
        $loan = $this->openLoan($asset);

        $results = $this->raceBehindRowLock('assets', $asset->id, [$this->returnJob($loan, 'Pertama'), $this->returnJob($loan, 'Kedua')]);
        $succeeded = array_values(array_filter($results, fn (array $r): bool => $r['ok']));
        $failed = array_values(array_filter($results, fn (array $r): bool => ! $r['ok']));

        $this->assertCount(1, $succeeded, 'Tepat satu pengembalian berhasil: '.json_encode($results));
        $this->assertCount(1, $failed, json_encode($results));
        $this->assertSame(AssetLoanException::REASON_ALREADY_RETURNED, $failed[0]['exception']['reason']);

        $row = DB::table('asset_loans')->where('id', $loan->id)->first();
        $this->assertSame($succeeded[0]['data']['returned_by_name'], $row->returned_by_name);
        $this->assertSame(1, $this->rowCount('asset_loans', 'asset_id', $asset->id));
        $this->assertSame(0, $this->openLoanCount($asset));
        $this->assertFalse($asset->fresh()->is_on_loan);
    }

    /**
     * M26a -- pinjam lebih dulu, lalu pindah dengan lokasi lama: pinjam menang, pindah ditolak
     * `on_loan`, tanpa baris pemindahan, lokasi tetap.
     */
    public function test_m26a_loan_first_then_a_move_is_refused_because_the_asset_is_on_loan(): void
    {
        $asset = $this->makeAsset();

        $results = $this->raceBehindRowLock('assets', $asset->id, [$this->recordJob($asset), $this->moveJob($asset)]);

        $this->assertNoDeadlock($results);
        $this->assertTrue($results[0]['ok'], json_encode($results));
        $this->assertFalse($results[1]['ok'], json_encode($results));
        $this->assertSame(AssetTransferException::REASON_ON_LOAN, $results[1]['exception']['reason']);

        $this->assertSame(0, $this->rowCount('asset_transfers'));
        $this->assertSame($asset->location_id, $asset->fresh()->location_id);
        $this->assertSame(1, $this->openLoanCount($asset));
    }

    /**
     * M26b -- pindah lebih dulu, lalu pinjam: keduanya berhasil (peminjaman tidak menyentuh lokasi,
     * BR-132), tanpa deadlock.
     */
    public function test_m26b_move_first_then_the_loan_both_succeed(): void
    {
        $asset = $this->makeAsset();
        $move = $this->moveJob($asset);

        $results = $this->raceBehindRowLock('assets', $asset->id, [$move, $this->recordJob($asset)]);

        $this->assertNoDeadlock($results);
        $this->assertTrue($results[0]['ok'], json_encode($results));
        $this->assertTrue($results[1]['ok'], json_encode($results));

        $fresh = $asset->fresh();
        $this->assertSame($move[1]['to_location_id'], $fresh->location_id);
        $this->assertTrue($fresh->is_on_loan);
        $this->assertSame(1, $this->rowCount('asset_transfers'));
        $this->assertSame(1, $this->openLoanCount($asset));
    }

    /**
     * M27a -- pinjam lebih dulu, lalu ubah status ke status buatan Admin yang mengunci: keduanya
     * berhasil (mengunci hanya melarang peminjaman BARU), tanpa deadlock (1213).
     */
    public function test_m27a_loan_first_then_a_status_change_to_a_locking_status_both_succeed(): void
    {
        $asset = $this->makeAsset();
        $locking = $this->lockingStatus();
        $status = $this->statusJob($asset, $locking);

        $results = $this->raceBehindRowLock('assets', $asset->id, [$this->recordJob($asset), $status]);

        $this->assertNoDeadlock($results);
        $this->assertTrue($results[0]['ok'], json_encode($results));
        $this->assertTrue($results[1]['ok'], json_encode($results));

        $fresh = $asset->fresh();
        $this->assertSame($locking->id, $fresh->master_status_id);
        $this->assertTrue($fresh->is_on_loan);
        $this->assertSame(1, $this->openLoanCount($asset));
    }

    /**
     * M27b -- ubah status ke status yang mengunci lebih dulu, lalu pinjam: status berubah, pinjam
     * ditolak `status_locked`, tanpa baris peminjaman, penanda tetap mati.
     */
    public function test_m27b_a_status_change_to_a_locking_status_first_refuses_the_loan(): void
    {
        $asset = $this->makeAsset();
        $locking = $this->lockingStatus();
        $status = $this->statusJob($asset, $locking);

        $results = $this->raceBehindRowLock('assets', $asset->id, [$status, $this->recordJob($asset)]);

        $this->assertNoDeadlock($results);
        $this->assertTrue($results[0]['ok'], json_encode($results));
        $this->assertFalse($results[1]['ok'], json_encode($results));
        $this->assertSame(AssetLoanException::REASON_STATUS_LOCKED, $results[1]['exception']['reason']);

        $this->assertSame(0, $this->rowCount('asset_loans'));
        $fresh = $asset->fresh();
        $this->assertSame($locking->id, $fresh->master_status_id);
        $this->assertFalse($fresh->is_on_loan);
    }

    /**
     * M28 -- Admin mengubah penanda `mengunci_transaksi` status yang dikunci bersama oleh pencatat
     * (urutan baku: aset -> status bersama -> Peminjam bersama). Penahan mengunci Peminjam, jadi pencatat
     * sudah memegang kunci bersama status lalu tertahan; edit Admin (kunci eksklusif status) antre di
     * belakangnya. Edit tidak memegang kunci lain, jadi tidak ada siklus: keduanya selesai tanpa
     * deadlock, pencatat melihat status seperti sebelum edit (peminjaman tercatat), edit tersimpan sesudahnya.
     * Bila ternyata korban deadlock, edit Admin dijawab `process_failure` terkendali (guardedWrite).
     */
    public function test_m28_a_status_flag_edit_racing_a_recorder_waits_without_a_deadlock(): void
    {
        if (! $this->canObserveLockWaits()) {
            $this->markTestSkipped('Butuh hak PROCESS untuk mengamati lock wait (INNODB_TRX).');
        }

        $asset = $this->makeAsset();
        $custom = MasterStatus::factory()->create(['name' => 'Kustom Admin', 'mengunci_transaksi' => false, 'is_system' => false]);
        DB::table('assets')->where('id', $asset->id)->update(['master_status_id' => $custom->id]);
        $borrower = $this->borrower();
        $record = $this->recordJob($asset->fresh(), $borrower);

        $holder = $this->extraConnection('mysql_holder');
        $holder->beginTransaction();
        $holder->table('borrowers')->where('id', $borrower->id)->lockForUpdate()->get();

        try {
            $recordHandle = $this->startWorker($record[0], $record[1]);
            $this->waitUntilBlocked(1);

            $editHandle = $this->startWorker('edit_status', [
                'tenant_id' => $this->sy->id,
                'status_id' => $custom->id,
                'attributes' => ['mengunci_transaksi' => true],
            ]);
            $this->waitUntilBlocked(2);
        } finally {
            $holder->commit();
        }

        $recorded = $this->collectWorker($recordHandle);
        $edit = $this->collectWorker($editHandle);

        $this->assertTrue($edit['ok'], 'Edit status harus selesai (bukan galat mentah): '.json_encode($edit));
        $this->assertTrue($recorded['ok'], 'Pencatat harus selesai: '.json_encode($recorded));
        $this->assertFalse($edit['data']['process_failure'], 'Tanpa siklus, edit Admin tidak menjadi korban: '.json_encode($edit));
        $this->assertSame(1, $this->openLoanCount($asset));
        $this->assertTrue($asset->fresh()->is_on_loan);
        $this->assertTrue((bool) MasterStatus::query()->whereKey($custom->id)->value('mengunci_transaksi'));
    }

    /**
     * M29 -- UNIQUE `open_asset_id` sebagai penjaga TERAKHIR: dua INSERT peminjaman terbuka dari dua
     * proses dengan kunci aset DILANGKAHI. Penahan menyisipkan lebih dulu tanpa commit; INSERT kedua
     * tertahan di indeks unik (kolom turunan), lalu gagal 23000 saat penahan commit, dengan nama indeks
     * yang dikenali {@see AssetLoanRecorder::isOpenLoanUniqueViolation()}.
     */
    public function test_m29_the_unique_index_is_the_last_guard_when_the_asset_lock_is_bypassed(): void
    {
        $asset = $this->makeAsset();
        $params = ['tenant_id' => $this->sy->id, 'asset_id' => $asset->id, 'borrower_id' => $this->borrower()->id, 'user_id' => $this->admin->id];

        $holder = $this->extraConnection('mysql_holder');
        $holder->beginTransaction();
        $holder->table('asset_loans')->insert(ConcurrencyActions::rawOpenLoanRow((string) Str::uuid7(), $params));

        try {
            $handle = $this->startWorker('insert_open_loan_raw', $params);
            $this->waitUntilBlocked(1, 15);
        } finally {
            $holder->commit();
        }

        $result = $this->collectWorker($handle);

        $this->assertFalse($result['ok'], 'INSERT kedua harus ditolak indeks unik: '.json_encode($result));
        $this->assertSame('23000', $result['exception']['sql_state']);
        $this->assertStringContainsString('asset_loans.asset_loans_open_asset_id_unique', $result['exception']['message']);
        $this->assertSame(1, $this->rowCount('asset_loans', 'asset_id', $asset->id));
        $this->assertSame(1, $this->openLoanCount($asset));
    }

    /**
     * M29b -- kontrol: bila penahan ROLLBACK, INSERT kedua yang tertahan itu berhasil. Membuktikan
     * kegagalan di M29 berasal dari keunikan, bukan dari baris mentah yang cacat.
     */
    public function test_m29b_when_the_first_insert_rolls_back_the_blocked_insert_succeeds(): void
    {
        $asset = $this->makeAsset();
        $params = ['tenant_id' => $this->sy->id, 'asset_id' => $asset->id, 'borrower_id' => $this->borrower()->id, 'user_id' => $this->admin->id];

        $holder = $this->extraConnection('mysql_holder');
        $holder->beginTransaction();
        $holder->table('asset_loans')->insert(ConcurrencyActions::rawOpenLoanRow((string) Str::uuid7(), $params));

        try {
            $handle = $this->startWorker('insert_open_loan_raw', $params);
            $this->waitUntilBlocked(1, 15);
        } finally {
            $holder->rollBack();
        }

        $result = $this->collectWorker($handle);

        $this->assertTrue($result['ok'], json_encode($result));
        $this->assertSame(1, $this->rowCount('asset_loans', 'asset_id', $asset->id));
        $this->assertSame($result['data']['loan_id'], AssetLoan::query()->where('asset_id', $asset->id)->sole()->id);
    }

    /**
     * M29c -- UNIQUE pada kolom turunan (virtual) bersama kunci asing RESTRICT pada `asset_id` benar-benar
     * berlaku di MySQL (bukan diasumsikan): kolom bergenerasi VIRTUAL, indeks unik di `open_asset_id`,
     * banyak baris tertutup per aset sah, peminjaman terbuka kedua ditolak 23000, dan aset yang
     * masih punya riwayat peminjaman tidak dapat dihapus (RESTRICT, bukan cascade).
     */
    public function test_m29c_the_unique_virtual_column_and_the_restrict_foreign_key_hold_in_mysql(): void
    {
        $column = collect(Schema::getColumns('asset_loans'))->firstWhere('name', 'open_asset_id');
        $this->assertNotNull($column);
        $this->assertStringContainsString('VIRTUAL', strtoupper((string) DB::selectOne(
            "SELECT EXTRA AS extra FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'asset_loans' AND COLUMN_NAME = 'open_asset_id'"
        )->extra));

        $unique = collect(Schema::getIndexes('asset_loans'))->firstWhere('name', 'asset_loans_open_asset_id_unique');
        $this->assertNotNull($unique);
        $this->assertTrue($unique['unique']);
        $this->assertSame(['open_asset_id'], $unique['columns']);

        $rule = DB::selectOne(
            "SELECT DELETE_RULE AS rule FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'asset_loans' AND REFERENCED_TABLE_NAME = 'assets'"
        );
        $this->assertSame('RESTRICT', $rule->rule);

        $asset = $this->makeAsset();
        AssetLoan::factory()->returned()->count(3)->create(['asset_id' => $asset->id]);
        $this->assertSame(3, $this->rowCount('asset_loans', 'asset_id', $asset->id), 'Banyak baris tertutup per aset sah (NULL berulang).');

        AssetLoan::factory()->create(['asset_id' => $asset->id]);

        try {
            AssetLoan::factory()->create(['asset_id' => $asset->id]);
            $this->fail('Peminjaman terbuka kedua seharusnya ditolak UNIQUE di MySQL.');
        } catch (QueryException $e) {
            $this->assertSame('23000', (string) $e->getCode());
            $this->assertStringContainsString('asset_loans.asset_loans_open_asset_id_unique', $e->getMessage());
        }

        try {
            DB::table('assets')->where('id', $asset->id)->delete();
            $this->fail('Aset yang masih punya riwayat peminjaman tidak boleh terhapus (RESTRICT).');
        } catch (QueryException $e) {
            $this->assertSame('23000', (string) $e->getCode());
            // Bukti RESTRICT: galat menyebut tabel peminjaman atau kunci asingnya.
            $this->assertMatchesRegularExpression('/asset_loans/', $e->getMessage());
        }

        $this->assertSame(4, $this->rowCount('asset_loans', 'asset_id', $asset->id));
    }

    /**
     * M29d -- UNIQUE end-to-end lewat pencatat: penanda `is_on_loan` dipalsukan mati padahal ada
     * peminjaman terbuka (penjaga `blockingReason()` lolos), sehingga INSERT kena UNIQUE di MySQL
     * dan dipetakan ke `already_on_loan`; tidak ada baris kedua dan penanda tidak ikut menyala lagi.
     */
    public function test_m29d_the_recorder_maps_the_mysql_unique_violation_to_already_on_loan(): void
    {
        $asset = $this->makeAsset();
        $this->openLoan($asset);
        DB::table('assets')->where('id', $asset->id)->update(['is_on_loan' => false]);

        try {
            app(AssetLoanRecorder::class)->record(
                $asset->fresh(),
                $this->borrower()->id,
                $this->today(),
                FiscalCalendar::today()->addDays(7)->toDateString(),
                null,
                $this->admin,
            );
            $this->fail('Pencatatan kedua seharusnya ditolak UNIQUE lalu dipetakan ke already_on_loan.');
        } catch (AssetLoanException $e) {
            $this->assertSame(AssetLoanException::REASON_ALREADY_ON_LOAN, $e->reason);
        }

        $this->assertSame(1, $this->rowCount('asset_loans', 'asset_id', $asset->id));
        $this->assertSame(1, $this->openLoanCount($asset));
        $this->assertFalse((bool) DB::table('assets')->where('id', $asset->id)->value('is_on_loan'));
    }

    /**
     * M30a -- kembali lebih dulu, lalu pinjam ulang: keduanya berhasil berurutan; satu baris tertutup
     * dan satu terbuka, penanda menyala.
     */
    public function test_m30a_return_first_then_a_new_loan_both_succeed_in_order(): void
    {
        $asset = $this->makeAsset();
        $loan = $this->openLoan($asset);

        $results = $this->raceBehindRowLock('assets', $asset->id, [$this->returnJob($loan, 'Pak Budi'), $this->recordJob($asset->fresh())]);

        $this->assertNoDeadlock($results);
        $this->assertTrue($results[0]['ok'], json_encode($results));
        $this->assertTrue($results[1]['ok'], json_encode($results));

        $this->assertSame(2, $this->rowCount('asset_loans', 'asset_id', $asset->id));
        $this->assertSame(1, $this->openLoanCount($asset));
        $this->assertSame('Pak Budi', DB::table('asset_loans')->where('id', $loan->id)->value('returned_by_name'));
        $this->assertTrue($asset->fresh()->is_on_loan);
    }

    /**
     * M30b -- pinjam ulang (pencatat memuat aset yang masih dipinjam) lebih dulu, lalu kembali: pinjam
     * ulang ditolak `already_on_loan`, pengembalian berhasil.
     */
    public function test_m30b_a_new_loan_first_is_refused_and_the_return_still_succeeds(): void
    {
        $asset = $this->makeAsset();
        $loan = $this->openLoan($asset);

        $results = $this->raceBehindRowLock('assets', $asset->id, [$this->recordJob($asset->fresh()), $this->returnJob($loan, 'Pak Budi')]);

        $this->assertNoDeadlock($results);
        $this->assertFalse($results[0]['ok'], json_encode($results));
        $this->assertSame(AssetLoanException::REASON_ALREADY_ON_LOAN, $results[0]['exception']['reason']);
        $this->assertTrue($results[1]['ok'], json_encode($results));

        $this->assertSame(1, $this->rowCount('asset_loans', 'asset_id', $asset->id));
        $this->assertSame(0, $this->openLoanCount($asset));
        $this->assertFalse($asset->fresh()->is_on_loan);
    }

    /**
     * M31 -- rollback migrasi `asset_loans` di MySQL bersih (down menurunkan penanda `is_on_loan`
     * lebih dulu, jadi aset yang sama tidak macet), dan naik lagi memulihkan kolom turunan serta
     * kedua indeksnya; naik-turun kedua kali tidak bentrok.
     */
    public function test_m31_rolling_back_the_loans_migration_and_migrating_again_restores_the_schema(): void
    {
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

        // Sejak 5.5a tabel Buku (kunci asing `asset_loan_id`) bergantung pada `asset_loans`: keempat
        // migrasi Buku diturunkan dulu per berkas, dan naik memakai `migrate` penuh supaya keduanya pulih.
        $rollBackLoans = function () use ($rollBackLedger): int {
            $ledger = $rollBackLedger();

            return $ledger !== 0 ? $ledger : Artisan::call('migrate:rollback', ['--path' => self::MIGRATION, '--force' => true]);
        };

        $assertSchema = function (): void {
            $this->assertTrue(Schema::hasTable('asset_loans'));
            $indexes = collect(Schema::getIndexes('asset_loans'))->mapWithKeys(fn (array $index): array => [$index['name'] => $index['unique']])->all();
            $this->assertTrue($indexes['asset_loans_open_asset_id_unique'] ?? false);
            $this->assertArrayHasKey('asset_loans_open_due_index', $indexes);
            $this->assertArrayHasKey('asset_loans_tenant_asset_loan_date_index', $indexes);
        };

        $assertSchema();

        // Tabel diisi dulu supaya rollback membuang data nyata, bukan tabel kosong.
        $asset = $this->makeAsset();
        $this->openLoan($asset);
        $this->assertTrue($asset->fresh()->is_on_loan);

        $this->assertSame(0, $rollBackLoans());
        $this->assertFalse(Schema::hasTable('asset_loans'));
        // down() menurunkan penanda, jadi aset tidak macet tanpa baris peminjaman (G-140 butir 5).
        $this->assertFalse($asset->fresh()->is_on_loan);

        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $assertSchema();
        $this->assertSame(0, $this->rowCount('asset_loans'));

        // ASET YANG SAMA bisa dipinjam lagi sesudah naik; lalu naik-turun kedua kali.
        $this->openLoan($asset);
        $this->assertTrue($asset->fresh()->is_on_loan);

        $this->assertSame(0, $rollBackLoans());
        $this->assertFalse($asset->fresh()->is_on_loan);
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $assertSchema();

        // Sesudah naik lagi, UNIQUE tetap menjaga atas aset yang sama.
        $this->openLoan($asset);
        $this->assertSame(1, $this->openLoanCount($asset));

        try {
            DB::table('asset_loans')->insert(ConcurrencyActions::rawOpenLoanRow((string) Str::uuid7(), ['asset_id' => $asset->id, 'borrower_id' => $this->borrower()->id, 'user_id' => $this->admin->id]));
            $this->fail('UNIQUE harus kembali berlaku sesudah migrasi naik.');
        } catch (QueryException $e) {
            $this->assertSame('23000', (string) $e->getCode());
        }
    }

    /**
     * M60 -- "M23 versi pinjam" (checkpoint 5.8b, G-140 butir 9; dikerjakan sebagai DEFAULT ARSITEK, OBSERVASI
     * seperti M23). Aset A1 dan A2 (terurut `id`, urutan kunci `moveMany`) berstatus kustom S yang tidak mengunci.
     * Penahan mengunci Ruangan tujuan; batch B1 [A1, A2] memegang A1 dan kunci bersama S lalu tertahan di
     * Ruangan; edit status Admin E meminta kunci eksklusif S dan antre di belakang B1; pencatat pinjam R
     * mengunci A2 lalu meminta kunci bersama S dan antre di belakang E. Penahan dilepas: B1 meminta A2 milik R
     * -> siklus B1 -> R -> E -> B1; InnoDB membatalkan SATU korban (identitas dipilih InnoDB menurut bobot, bukan
     * janji aplikasi, jadi TIDAK ditegaskan; dicetak ke STDERR). Yang ditegaskan: tepat satu korban dan data utuh
     * (riwayat = aset yang pindah, lokasi = tujuan riwayat terakhir, paling banyak satu peminjaman dan
     * `is_on_loan` A2 mengikutinya, nama status mengikuti nasib E). Bila R dan B1 sama-sama selamat, A2
     * ditolak `on_loan` oleh B1. Korban R = `ok=false` dengan `40001`; di layar `AssetLoanController::store`
     * membungkusnya `ConcurrencyFailure::attempt()` (toast "coba lagi", dibuktikan di SQLite).
     */
    public function test_m60_a_batch_a_status_edit_and_a_loan_may_form_a_lock_cycle_with_intact_data(): void
    {
        if (! $this->canObserveLockWaits()) {
            $this->markTestSkipped('Butuh hak PROCESS untuk mengamati lock wait (INNODB_TRX).');
        }

        $template = $this->makeAsset();
        $shared = $template->only(['master_category_id', 'master_item_id', 'division_id', 'location_id']);
        $assets = [$template, Asset::factory()->create(['tenant_id' => $this->sy->id, ...$shared, 'master_status_id' => $this->statusOf('BAIK')->id])];
        usort($assets, fn (Asset $x, Asset $y): int => strcmp($x->id, $y->id));
        [$a1, $a2] = $assets;

        $custom = MasterStatus::factory()->create(['name' => 'Kustom Admin', 'mengunci_transaksi' => false, 'is_system' => false]);
        DB::table('assets')->whereIn('id', [$a1->id, $a2->id])->update(['master_status_id' => $custom->id]);

        $reason = TransferReason::factory()->create(['tenant_id' => $this->sy->id]);
        $roomOne = $this->makeRoom();
        $originRoom = $a1->location_id;
        $borrower = $this->borrower();

        $holder = $this->extraConnection('mysql_holder');
        $holder->beginTransaction();
        $holder->table('locations')->where('id', $roomOne->id)->lockForUpdate()->get();

        try {
            $batchHandle = $this->startWorker('move_many', [
                'tenant_id' => $this->sy->id,
                'user_id' => $this->admin->id,
                'items' => array_map(fn (Asset $asset): array => [
                    'asset_id' => $asset->id,
                    'to_location_id' => $roomOne->id,
                    'master_transfer_reason_id' => $reason->id,
                    'expected_location_id' => $asset->location_id,
                ], [$a1, $a2]),
            ]);
            $this->waitUntilBlocked(1);

            $editHandle = $this->startWorker('edit_status', [
                'tenant_id' => $this->sy->id,
                'status_id' => $custom->id,
                'attributes' => ['name' => 'Kustom Admin Diubah'],
            ]);
            $this->waitUntilBlocked(2);

            [$action, $params] = $this->recordJob($a2, $borrower);
            $loanHandle = $this->startWorker($action, $params);
            $this->waitUntilBlocked(3);
        } finally {
            $holder->commit();
        }

        $batch = $this->collectWorker($batchHandle);
        $edit = $this->collectWorker($editHandle);
        $loan = $this->collectWorker($loanHandle);

        $batchFailed = $batch['ok'] && ($batch['data']['process_failure'] ?? false);
        $editFailed = $edit['ok'] && ($edit['data']['process_failure'] ?? false);
        $loanFailed = ! $loan['ok'] && ($loan['exception']['sql_state'] ?? null) === '40001';

        $victims = array_keys(array_filter(['B1' => $batchFailed, 'E' => $editFailed, 'R' => $loanFailed]));
        fwrite(STDERR, sprintf("\n[M60] korban deadlock: %s\n[M60] B1=%s\n[M60] E=%s\n[M60] R=%s\n", $victims === [] ? '(tidak ada)' : implode(', ', $victims), json_encode($batch), json_encode($edit), json_encode($loan)));

        // Tak ada pekerja yang mati dengan galat selain kegagalan proses yang dikenali.
        $this->assertTrue($batch['ok'], 'B1 tidak boleh mati dengan galat mentah: '.json_encode($batch));
        $this->assertTrue($edit['ok'], 'E tidak boleh mati dengan galat mentah: '.json_encode($edit));
        $this->assertTrue($loan['ok'] || $loanFailed, 'R hanya boleh selamat atau jadi korban 1213: '.json_encode($loan));
        $this->assertCount(1, $victims, 'Tepat satu korban deadlock: '.json_encode([$batch, $edit, $loan]));

        // Data utuh: riwayat = aset yang pindah; lokasi = tujuan riwayat terakhir.
        $moved = $batchFailed ? [] : $batch['data']['moved'];
        $this->assertSame(count($moved), $this->rowCount('asset_transfers'));

        foreach ($moved as $movedId) {
            $this->assertSame(1, $this->rowCount('asset_transfers', 'asset_id', $movedId));
        }

        foreach ([$a1, $a2] as $asset) {
            $latest = DB::table('asset_transfers')->where('asset_id', $asset->id)->orderByDesc('created_at')->orderByDesc('id')->first();
            $this->assertSame($latest?->to_location_id ?? $originRoom, (string) DB::table('assets')->where('id', $asset->id)->value('location_id'));
        }

        // Peminjaman paling banyak satu; `is_on_loan` A2 mengikuti ada-tidaknya peminjaman terbuka; A1 tidak pernah dipinjam.
        $this->assertSame($loan['ok'] ? 1 : 0, $this->rowCount('asset_loans'));
        $this->assertSame($loan['ok'], (bool) DB::table('assets')->where('id', $a2->id)->value('is_on_loan'));
        $this->assertSame($loan['ok'] ? 1 : 0, $this->openLoanCount($a2));
        $this->assertFalse((bool) DB::table('assets')->where('id', $a1->id)->value('is_on_loan'));

        // R dan B1 sama-sama selamat: R memegang A2 lebih dulu, jadi B1 menolak A2 `on_loan` dan hanya A1 pindah.
        if ($loan['ok'] && ! $batchFailed) {
            $this->assertSame([$a2->id => AssetTransferException::REASON_ON_LOAN], $batch['data']['rejected']);
            $this->assertSame([$a1->id], $moved);
        }

        $this->assertSame($editFailed ? 'Kustom Admin' : 'Kustom Admin Diubah', (string) MasterStatus::query()->whereKey($custom->id)->value('name'));
    }
}
