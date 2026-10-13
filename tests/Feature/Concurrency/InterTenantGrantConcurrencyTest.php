<?php

namespace Tests\Feature\Concurrency;

use App\Exceptions\InterTenantGrantException;
use App\Models\Asset;
use App\Models\Borrower;
use App\Models\InterTenantTransfer;
use App\Models\Tenant;
use App\Models\TransferReason;
use App\Support\Assets\FiscalCalendar;
use App\Support\Transfers\GrantDocumentFiles;
use App\Support\Transfers\InterTenantGrantor;
use App\Support\Transfers\InterTenantTransferLedger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\BuildsConcurrencyWorld;
use Tests\Concerns\RequiresMySqlTestDatabase;
use Tests\Concerns\RunsConcurrentWorker;
use Tests\Support\ConcurrencyActions;
use Tests\TestCase;

/**
 * Checkpoint 5.6a tahap A2 (ADR-0012, G-171..G-173): Hibah Antar Tenant sisi asal dari proses PHP
 * terpisah ke satu MySQL sungguhan (M40 dst.). Urutan kunci baku: aset (X) -> status (S) -> [penghitung (X)]
 * -> Buku (X lewat kunci utama) -> potret -> langkah -> UPDATE Buku -> status aset. Tiap hasil diperiksa
 * terhadap isi database.
 */
#[Group('mysql')]
class InterTenantGrantConcurrencyTest extends TestCase
{
    use BuildsConcurrencyWorld, RequiresMySqlTestDatabase, RunsConcurrentWorker;

    /**
     * Berkas BA yang dibuat test di disk `local` sungguhan (bukan palsu: proses anak tidak berbagi Storage::fake).
     *
     * @var list<string>
     */
    private array $createdFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->createdFiles as $path) {
            Storage::disk(GrantDocumentFiles::DISK)->delete($path);
        }

        parent::tearDown();
    }

    private function jp(): Tenant
    {
        return Tenant::query()->where('code', 'JP')->firstOrFail();
    }

    /**
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function requestJob(Asset $asset): array
    {
        return ['grant_request', [
            'tenant_id' => $this->sy->id,
            'asset_id' => $asset->id,
            'to_tenant_id' => $this->jp()->id,
            'user_id' => $this->admin->id,
        ]];
    }

    /**
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function closeJob(InterTenantTransfer $transfer): array
    {
        return ['grant_close', [
            'tenant_id' => $this->sy->id,
            'transfer_id' => $transfer->id,
            'ba_number' => 'BA/'.Str::random(5),
            'document_path' => $this->documentFor($transfer),
            'user_id' => $this->admin->id,
        ]];
    }

    /**
     * Jalur BA milik catatan itu dengan berkas yang sungguh ada (Grantor menolak jalur mentah).
     */
    private function documentFor(InterTenantTransfer $transfer): string
    {
        $path = 'grants/'.$transfer->from_tenant_id.'/'.$transfer->id.'-'.Str::uuid7().'.pdf';
        Storage::disk(GrantDocumentFiles::DISK)->put($path, 'ba');
        $this->createdFiles[] = $path;

        return $path;
    }

    /**
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function cancelJob(InterTenantTransfer $transfer): array
    {
        return ['grant_cancel', [
            'tenant_id' => $this->sy->id,
            'transfer_id' => $transfer->id,
            'reason' => 'Dibatalkan oleh uji konkurensi',
            'user_id' => $this->admin->id,
        ]];
    }

    /**
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function loanJob(Asset $asset): array
    {
        $borrower = Borrower::factory()->create(['tenant_id' => $this->sy->id]);

        return ['record_loan', [
            'tenant_id' => $this->sy->id,
            'asset_id' => $asset->id,
            'borrower_id' => $borrower->id,
            'loan_date' => FiscalCalendar::today()->toDateString(),
            'planned_return_date' => FiscalCalendar::today()->addDays(7)->toDateString(),
            'note' => 'uji konkurensi',
            'user_id' => $this->admin->id,
        ]];
    }

    /**
     * Hibah Diajukan yang SUDAH ter-commit lewat Grantor sungguhan.
     */
    private function requestedGrant(Asset $asset): InterTenantTransfer
    {
        return app(InterTenantGrantor::class)->request($asset, $this->jp(), $this->admin);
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
     * @return list<string>
     */
    private function stepsOf(string $transferId): array
    {
        return DB::table('inter_tenant_transfer_steps')->where('inter_tenant_transfer_id', $transferId)->pluck('step')->sort()->values()->all();
    }

    private function grantedHistoryCount(string $assetId): int
    {
        return DB::table('asset_status_histories')->where('asset_id', $assetId)->where('source_type', 'inter_tenant_grant')->count();
    }

    /**
     * M40 -- dua pengaju hibah atas aset yang sama, keduanya sudah memuat modelnya (basi) lalu tertahan
     * di kunci aset: tepat satu baris Buku dengan satu langkah; yang kalah `grant_already_open`, tanpa
     * nomor yang terpakai.
     */
    public function test_m40_two_requesters_of_the_same_asset_write_one_ledger_row(): void
    {
        $asset = $this->makeAsset();
        app(InterTenantTransferLedger::class)->prepare();

        $results = $this->raceBehindRowLock('assets', $asset->id, [$this->requestJob($asset), $this->requestJob($asset)]);
        $succeeded = array_values(array_filter($results, fn (array $r): bool => $r['ok']));
        $failed = array_values(array_filter($results, fn (array $r): bool => ! $r['ok']));

        $this->assertNoDeadlock($results);
        $this->assertCount(1, $succeeded, json_encode($results));
        $this->assertCount(1, $failed, json_encode($results));
        $this->assertSame(InterTenantGrantException::REASON_GRANT_ALREADY_OPEN, $failed[0]['exception']['reason']);
        // Yang menangkap adalah LAPIS PERTAMA (larangan sesudah kunci aset, pesan `forBlockingReason`), bukan
        // UNIQUE: pemetaan UNIQUE memakai pesan `grantAlreadyOpen` ('satu aset paling banyak satu hibah aktif').
        $this->assertStringContainsString('tidak dapat dihibahkan: grant_already_open', $failed[0]['exception']['message']);
        $this->assertStringNotContainsString('paling banyak satu hibah aktif', $failed[0]['exception']['message']);

        $this->assertSame(1, $this->rowCount('inter_tenant_transfers'));
        $transfer = DB::table('inter_tenant_transfers')->first();
        $this->assertSame($succeeded[0]['data']['transfer_id'], $transfer->id);
        $this->assertSame(['diajukan'], $this->stepsOf($transfer->id));
        $this->assertSame(1, (int) DB::table('inter_tenant_transfer_counters')->sum('last_number'));
    }

    /**
     * M41a -- pencatat pinjam menang atas pengaju hibah: aset sedang dipinjam, jadi pengajuan ditolak
     * `on_loan` tanpa meninggalkan baris Buku maupun nomor terpakai.
     */
    public function test_m41a_a_loan_that_wins_over_a_request_refuses_the_request(): void
    {
        $asset = $this->makeAsset();
        app(InterTenantTransferLedger::class)->prepare();

        $results = $this->raceBehindRowLock('assets', $asset->id, [$this->loanJob($asset), $this->requestJob($asset)]);

        $this->assertNoDeadlock($results);
        $this->assertTrue($results[0]['ok'], json_encode($results));
        $this->assertFalse($results[1]['ok'], json_encode($results));
        $this->assertSame(InterTenantGrantException::REASON_ON_LOAN, $results[1]['exception']['reason']);
        $this->assertSame(0, $this->rowCount('inter_tenant_transfers'));
        $this->assertSame(0, (int) DB::table('inter_tenant_transfer_counters')->sum('last_number'));
        $this->assertTrue($asset->fresh()->is_on_loan);
    }

    /**
     * M41b -- pengaju menang atas pencatat pinjam: Diajukan tidak menyentuh aset, jadi pinjam tetap
     * boleh; sesudahnya BA final MENGULANG larangan dan ditolak `on_loan`, Buku tetap Diajukan.
     */
    public function test_m41b_a_request_that_wins_over_a_loan_leaves_the_close_to_refuse(): void
    {
        $asset = $this->makeAsset();
        app(InterTenantTransferLedger::class)->prepare();

        $results = $this->raceBehindRowLock('assets', $asset->id, [$this->requestJob($asset), $this->loanJob($asset)]);

        $this->assertNoDeadlock($results);
        $this->assertTrue($results[0]['ok'], json_encode($results));
        $this->assertTrue($results[1]['ok'], json_encode($results));

        $transfer = InterTenantTransfer::query()->findOrFail($results[0]['data']['transfer_id']);

        try {
            app(InterTenantGrantor::class)->closeAtOrigin($transfer, 'BA/1', $this->documentFor($transfer), $this->admin);
            $this->fail('BA final harus ditolak karena aset dipinjam.');
        } catch (InterTenantGrantException $e) {
            $this->assertSame(InterTenantGrantException::REASON_ON_LOAN, $e->reason);
        }

        $this->assertSame('diajukan', DB::table('inter_tenant_transfers')->where('id', $transfer->id)->value('status'));
        $this->assertSame(0, $this->rowCount('inter_tenant_grant_valuations'));
        $this->assertSame(0, $this->grantedHistoryCount($asset->id));
    }

    /**
     * M42a -- BA final menang atas batal: batal ditolak `grant_already_closed`; Buku Ditutup di Asal,
     * aset Dihibahkan.
     */
    public function test_m42a_a_close_that_wins_over_a_cancel_refuses_the_cancel(): void
    {
        $asset = $this->makeAsset();
        $transfer = $this->requestedGrant($asset);

        $results = $this->raceBehindRowLock('assets', $asset->id, [$this->closeJob($transfer), $this->cancelJob($transfer)]);

        $this->assertNoDeadlock($results);
        $this->assertTrue($results[0]['ok'], json_encode($results));
        $this->assertFalse($results[1]['ok'], json_encode($results));
        $this->assertSame(InterTenantGrantException::REASON_GRANT_ALREADY_CLOSED, $results[1]['exception']['reason']);

        $row = DB::table('inter_tenant_transfers')->where('id', $transfer->id)->first();
        $this->assertSame('ditutup_di_asal', $row->status);
        $this->assertNull($row->cancel_reason);
        $this->assertSame(['diajukan', 'ditutup_di_asal'], $this->stepsOf($transfer->id));
        $this->assertSame(1, $this->grantedHistoryCount($asset->id));
    }

    /**
     * M42b -- batal menang atas BA final: BA final ditolak `grant_already_cancelled`; tanpa potret
     * nilai, aset tetap Baik.
     */
    public function test_m42b_a_cancel_that_wins_over_a_close_refuses_the_close(): void
    {
        $asset = $this->makeAsset();
        $transfer = $this->requestedGrant($asset);

        $results = $this->raceBehindRowLock('assets', $asset->id, [$this->cancelJob($transfer), $this->closeJob($transfer)]);

        $this->assertNoDeadlock($results);
        $this->assertTrue($results[0]['ok'], json_encode($results));
        $this->assertFalse($results[1]['ok'], json_encode($results));
        $this->assertSame(InterTenantGrantException::REASON_GRANT_ALREADY_CANCELLED, $results[1]['exception']['reason']);

        $this->assertSame('dibatalkan', DB::table('inter_tenant_transfers')->where('id', $transfer->id)->value('status'));
        $this->assertSame(['diajukan', 'dibatalkan'], $this->stepsOf($transfer->id));
        $this->assertSame(0, $this->rowCount('inter_tenant_grant_valuations'));
        $this->assertSame(0, $this->grantedHistoryCount($asset->id));
        $this->assertSame($this->statusOf('BAIK')->id, DB::table('assets')->where('id', $asset->id)->value('master_status_id'));
    }

    /**
     * M43 -- dua unggah BA final bersamaan: tepat satu menang, yang kalah `grant_already_closed`; satu
     * potret nilai, satu baris riwayat status Dihibahkan, langkah tidak ganda.
     */
    public function test_m43_two_final_uploads_write_one_snapshot_and_one_granted_status(): void
    {
        $asset = $this->makeAsset();
        $transfer = $this->requestedGrant($asset);

        $results = $this->raceBehindRowLock('assets', $asset->id, [$this->closeJob($transfer), $this->closeJob($transfer)]);

        $this->assertNoDeadlock($results);
        $this->assertCount(1, array_filter($results, fn (array $r): bool => $r['ok']), json_encode($results));
        $this->assertSame(InterTenantGrantException::REASON_GRANT_ALREADY_CLOSED, collect($results)->firstWhere('ok', false)['exception']['reason']);

        $this->assertSame(1, $this->rowCount('inter_tenant_grant_valuations'));
        $this->assertSame(1, $this->grantedHistoryCount($asset->id));
        $this->assertSame(['diajukan', 'ditutup_di_asal'], $this->stepsOf($transfer->id));
        $this->assertSame('ditutup_di_asal', DB::table('inter_tenant_transfers')->where('id', $transfer->id)->value('status'));
    }

    /**
     * M44 -- dua pengaju atas aset BERBEDA tertahan di baris penghitung yang sama: keduanya berhasil
     * berurutan dengan nomor berbeda dan tanpa 1213 (aset X -> penghitung X searah).
     */
    public function test_m44_requesters_of_different_assets_get_different_numbers_without_a_deadlock(): void
    {
        $first = $this->makeAsset();
        $second = $this->makeAsset();
        app(InterTenantTransferLedger::class)->prepare();

        $results = $this->raceBehindRowLock('inter_tenant_transfer_counters', $this->sy->id, [$this->requestJob($first), $this->requestJob($second)], 'tenant_id');

        $this->assertNoDeadlock($results);
        $this->assertTrue($results[0]['ok'], json_encode($results));
        $this->assertTrue($results[1]['ok'], json_encode($results));

        $year = FiscalCalendar::now()->year;
        $this->assertEqualsCanonicalizing(
            ["SY-BP-{$year}-0001", "SY-BP-{$year}-0002"],
            DB::table('inter_tenant_transfers')->pluck('transfer_number')->all(),
        );
        $this->assertSame(2, (int) DB::table('inter_tenant_transfer_counters')->sum('last_number'));
        $this->assertSame(2, $this->rowCount('inter_tenant_transfer_steps'));
    }

    /**
     * M45 -- UNIQUE `open_grant_asset_id` sebagai penjaga TERAKHIR: dua INSERT Buku Hibah aktif untuk aset
     * yang sama dari dua proses dengan Grantor dan kunci aset DILANGKAHI. Penahan menyisipkan lebih dulu
     * tanpa commit; INSERT kedua tertahan di indeks unik lalu gagal 23000 dengan nama indeks yang dikenali
     * {@see InterTenantTransferLedger::isOpenGrantUniqueViolation()}. Kontrol: bila penahan ROLLBACK,
     * INSERT yang tertahan berhasil.
     */
    public function test_m45_the_unique_open_grant_index_is_the_last_guard_and_a_rollback_releases_it(): void
    {
        $asset = $this->makeAsset();
        $params = ['tenant_id' => $this->sy->id, 'asset_id' => $asset->id, 'to_tenant_id' => $this->jp()->id, 'user_id' => $this->admin->id];

        $holder = $this->extraConnection('mysql_holder');
        $holder->beginTransaction();
        $holder->table('inter_tenant_transfers')->insert(ConcurrencyActions::rawGrantRow((string) Str::uuid7(), $params));

        try {
            $handle = $this->startWorker('insert_grant_raw', $params);
            $this->waitUntilBlocked(1, 15);
        } finally {
            $holder->commit();
        }

        $result = $this->collectWorker($handle);

        $this->assertFalse($result['ok'], json_encode($result));
        $this->assertSame('23000', $result['exception']['sql_state']);
        $this->assertStringContainsString('inter_tenant_transfers.itt_open_grant_asset_unique', $result['exception']['message']);
        $this->assertSame(1, $this->rowCount('inter_tenant_transfers'));

        // Kontrol: dengan penahan ROLLBACK, INSERT yang tertahan berhasil.
        DB::table('inter_tenant_transfers')->delete();
        $holder->beginTransaction();
        $holder->table('inter_tenant_transfers')->insert(ConcurrencyActions::rawGrantRow((string) Str::uuid7(), $params));

        try {
            $handle = $this->startWorker('insert_grant_raw', $params);
            $this->waitUntilBlocked(1, 15);
        } finally {
            $holder->rollBack();
        }

        $control = $this->collectWorker($handle);

        $this->assertTrue($control['ok'], json_encode($control));
        $this->assertSame(1, $this->rowCount('inter_tenant_transfers'));
    }

    /**
     * M46a -- BA final menang atas Ubah Status manual: Dihibahkan terpasang; ubah status ditolak karena
     * aset kini berstatus milik proses. M46b -- sebaliknya: ubah status menang, BA final tetap berhasil
     * dari status baru; dua baris riwayat, status akhir Dihibahkan.
     */
    public function test_m46_a_close_and_a_manual_status_change_serialise_on_the_asset_lock(): void
    {
        $manual = fn (Asset $asset): array => ['change_status', [
            'tenant_id' => $this->sy->id,
            'asset_id' => $asset->id,
            'target_id' => $this->statusOf('RUSAK_RINGAN')->id,
            'user_id' => $this->admin->id,
            'note' => 'uji konkurensi',
        ]];

        $a = $this->makeAsset();
        $transferA = $this->requestedGrant($a);
        $results = $this->raceBehindRowLock('assets', $a->id, [$this->closeJob($transferA), $manual($a)]);

        $this->assertNoDeadlock($results);
        $this->assertTrue($results[0]['ok'], json_encode($results));
        $this->assertFalse($results[1]['ok'], json_encode($results));
        $this->assertSame($this->statusOf('DIHIBAHKAN')->id, DB::table('assets')->where('id', $a->id)->value('master_status_id'));
        $this->assertSame(1, DB::table('asset_status_histories')->where('asset_id', $a->id)->count());

        $b = $this->makeAsset();
        $transferB = $this->requestedGrant($b);
        $results = $this->raceBehindRowLock('assets', $b->id, [$manual($b), $this->closeJob($transferB)]);

        $this->assertNoDeadlock($results);
        $this->assertTrue($results[0]['ok'], json_encode($results));
        $this->assertTrue($results[1]['ok'], json_encode($results));
        $this->assertSame($this->statusOf('DIHIBAHKAN')->id, DB::table('assets')->where('id', $b->id)->value('master_status_id'));
        $this->assertSame(2, DB::table('asset_status_histories')->where('asset_id', $b->id)->count());
        $this->assertSame(1, $this->grantedHistoryCount($b->id));
    }

    /**
     * M48 -- pencatat pinjam memegang kunci aset (baris aset terkunci, penanda `is_on_loan` dan baris
     * peminjaman terbuka belum ter-commit) ketika BA final tiba: BA final TERTAHAN di kunci aset; sesudah
     * peminjaman commit, BA final membaca keadaan terkini dan ditolak `on_loan`. Buku tetap Diajukan, tanpa
     * potret nilai, aset tidak berstatus Dihibahkan.
     */
    public function test_m48_a_close_waiting_behind_a_loan_is_refused_after_the_loan_commits(): void
    {
        $asset = $this->makeAsset();
        $transfer = $this->requestedGrant($asset);
        $borrower = Borrower::factory()->create(['tenant_id' => $this->sy->id]);

        $holder = $this->extraConnection('mysql_holder');
        $holder->beginTransaction();
        $holder->table('assets')->where('id', $asset->id)->lockForUpdate()->get();
        $holder->table('assets')->where('id', $asset->id)->update(['is_on_loan' => true]);
        $holder->table('asset_loans')->insert([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $this->sy->id,
            'asset_id' => $asset->id,
            'borrower_id' => $borrower->id,
            'loan_date' => FiscalCalendar::today()->toDateString(),
            'planned_return_date' => FiscalCalendar::today()->addDays(7)->toDateString(),
            'created_by' => $this->admin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            [$action, $params] = $this->closeJob($transfer);
            $handle = $this->startWorker($action, $params);
            $this->waitUntilBlocked(1, 15);
        } finally {
            $holder->commit();
        }

        $result = $this->collectWorker($handle);

        $this->assertNoDeadlock([$result]);
        $this->assertFalse($result['ok'], json_encode($result));
        $this->assertSame(InterTenantGrantException::REASON_ON_LOAN, $result['exception']['reason']);
        $this->assertSame('diajukan', DB::table('inter_tenant_transfers')->where('id', $transfer->id)->value('status'));
        $this->assertSame(['diajukan'], $this->stepsOf($transfer->id));
        $this->assertSame(0, $this->rowCount('inter_tenant_grant_valuations'));
        $this->assertSame(0, $this->grantedHistoryCount($asset->id));
        $this->assertSame($this->statusOf('BAIK')->id, DB::table('assets')->where('id', $asset->id)->value('master_status_id'));
    }

    /**
     * M49 -- Pindahkan menang atas BA final: aset dipindah ke ruangan lain selama Diajukan, lalu BA final
     * memperbarui cuplikan ruangan asal ke ruangan BARU (bukan ruangan saat diajukan), dan potret serta
     * langkah tetap utuh.
     */
    public function test_m49_a_move_that_wins_over_a_close_is_reflected_in_the_ledger_room_text(): void
    {
        $asset = $this->makeAsset();
        $transfer = $this->requestedGrant($asset);
        $requestedRoom = $transfer->from_room_text;
        $newRoom = $this->makeRoom();
        $reason = TransferReason::factory()->create(['tenant_id' => $this->sy->id]);

        $move = ['move', [
            'tenant_id' => $this->sy->id,
            'asset_id' => $asset->id,
            'to_location_id' => $newRoom->id,
            'reason_id' => $reason->id,
            'expected_location_id' => $asset->location_id,
            'user_id' => $this->admin->id,
        ]];

        $results = $this->raceBehindRowLock('assets', $asset->id, [$move, $this->closeJob($transfer)]);

        $this->assertNoDeadlock($results);
        $this->assertTrue($results[0]['ok'], json_encode($results));
        $this->assertTrue($results[1]['ok'], json_encode($results));

        $row = DB::table('inter_tenant_transfers')->where('id', $transfer->id)->first();
        $this->assertSame('ditutup_di_asal', $row->status);
        $this->assertNotSame($requestedRoom, $row->from_room_text);
        $this->assertStringContainsString($newRoom->name, $row->from_room_text);
        $this->assertSame($newRoom->id, DB::table('assets')->where('id', $asset->id)->value('location_id'));
        $this->assertSame(1, $this->rowCount('inter_tenant_grant_valuations'));
        $this->assertSame(['diajukan', 'ditutup_di_asal'], $this->stepsOf($transfer->id));
        $this->assertSame(1, $this->grantedHistoryCount($asset->id));
    }

    /**
     * M47 -- BA final lawan Admin yang mengubah baris master status aset (Baik): penahan mengunci baris
     * status itu; BA final (kunci bersama status) dan penyunting (kunci eksklusif) sama-sama tertahan.
     * Keduanya selesai tanpa deadlock yang tak tertangani (1213 tidak muncul mentah; kegagalan proses
     * dibawa sebagai `process_failure` oleh `ConcurrencyFailure`), dan hasil akhir konsisten.
     */
    public function test_m47_a_close_against_an_admin_status_edit_ends_without_an_unhandled_deadlock(): void
    {
        $asset = $this->makeAsset();
        $transfer = $this->requestedGrant($asset);
        $baik = $this->statusOf('BAIK');
        $edit = ['edit_status', ['tenant_id' => $this->sy->id, 'status_id' => $baik->id, 'attributes' => ['name' => 'Baik Sekali']]];

        $results = $this->raceBehindRowLock('master_statuses', $baik->id, [$this->closeJob($transfer), $edit]);

        $this->assertNoDeadlock($results);
        $this->assertTrue($results[0]['ok'], json_encode($results));
        $this->assertTrue($results[1]['ok'], json_encode($results));
        $this->assertSame('ditutup_di_asal', DB::table('inter_tenant_transfers')->where('id', $transfer->id)->value('status'));
        $this->assertSame($this->statusOf('DIHIBAHKAN')->id, DB::table('assets')->where('id', $asset->id)->value('master_status_id'));
        $this->assertSame(1, $this->grantedHistoryCount($asset->id));

        if (! $results[1]['data']['process_failure']) {
            $this->assertSame('Baik Sekali', DB::table('master_statuses')->where('id', $baik->id)->value('name'));
        }
    }
}
