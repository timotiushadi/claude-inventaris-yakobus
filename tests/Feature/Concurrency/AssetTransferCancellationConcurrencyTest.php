<?php

namespace Tests\Feature\Concurrency;

use App\Exceptions\AssetTransferException;
use App\Models\Asset;
use App\Models\AssetTransfer;
use App\Models\TransferReason;
use App\Support\Assets\AssetMover;
use Illuminate\Support\Facades\Artisan;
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
 * Checkpoint 5.2 (G-70, G-72, BR-143): koreksi pemindahan dari proses PHP
 * terpisah ke satu MySQL sungguhan. `AssetMover::cancelTransfer()` mengunci
 * aset (eksklusif) -> pemindahan terbaru aset (eksklusif) -> Ruangan asal dan
 * Alasan (bersama).
 *
 * Titik tahan: penahan mengunci baris yang dikunci PERTAMA oleh kode produksi
 * (aset), sehingga setiap anak sudah memuat modelnya (basi) sebelum tertahan.
 * Tiap hasil diperiksa terhadap isi database, bukan hanya status proses.
 */
#[Group('mysql')]
class AssetTransferCancellationConcurrencyTest extends TestCase
{
    use BuildsConcurrencyWorld, RequiresMySqlTestDatabase, RunsConcurrentWorker;

    private const UNIQUE_MIGRATION = 'database/migrations/2026_10_09_020001_add_cancellation_unique_to_asset_transfers_table.php';

    private TransferReason $reason;

    protected function setUp(): void
    {
        parent::setUp();

        $this->reason = TransferReason::factory()->create(['tenant_id' => $this->sy->id]);
    }

    /**
     * Aset yang sudah dipindahkan satu kali (tercatat di database sebelum anak mulai).
     *
     * @return array{0: Asset, 1: AssetTransfer}
     */
    private function movedAsset(): array
    {
        $asset = $this->makeAsset();
        $transfer = app(AssetMover::class)->move($asset, $this->makeRoom()->id, $this->reason->id, $asset->location_id, $this->admin);

        return [$asset->fresh(), $transfer];
    }

    /**
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function cancelJob(Asset $asset, AssetTransfer $transfer): array
    {
        return ['cancel_transfer', [
            'tenant_id' => $this->sy->id,
            'asset_id' => $asset->id,
            'transfer_id' => $transfer->id,
            'reason_id' => $this->reason->id,
            'user_id' => $this->admin->id,
        ]];
    }

    /**
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function moveJob(Asset $asset, string $toLocationId): array
    {
        return ['move', [
            'tenant_id' => $this->sy->id,
            'asset_id' => $asset->id,
            'to_location_id' => $toLocationId,
            'reason_id' => $this->reason->id,
            'expected_location_id' => $asset->location_id,
            'user_id' => $this->admin->id,
        ]];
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
     * M11 -- dua koreksi atas baris yang sama, keduanya sudah memuat modelnya
     * lalu tertahan di belakang kunci aset: tepat satu berhasil, yang lain
     * `already_cancelled`, tepat satu baris pembatalan, lokasi = asal.
     */
    public function test_m11_two_corrections_of_the_same_row_write_one_cancellation_and_one_is_already_cancelled(): void
    {
        [$asset, $transfer] = $this->movedAsset();

        $results = $this->raceBehindRowLock('assets', $asset->id, [$this->cancelJob($asset, $transfer), $this->cancelJob($asset, $transfer)]);
        $succeeded = array_values(array_filter($results, fn (array $r): bool => $r['ok']));
        $failed = array_values(array_filter($results, fn (array $r): bool => ! $r['ok']));

        $this->assertCount(1, $succeeded, 'Tepat satu koreksi berhasil: '.json_encode($results));
        $this->assertCount(1, $failed, json_encode($results));
        $this->assertSame(AssetTransferException::class, $failed[0]['exception']['class']);
        $this->assertSame(AssetTransferException::REASON_ALREADY_CANCELLED, $failed[0]['exception']['reason']);

        $this->assertSame(1, $this->rowCount('asset_transfers', 'cancels_transfer_id', $transfer->id));
        $this->assertSame(2, $this->rowCount('asset_transfers', 'asset_id', $asset->id));
        $this->assertSame($succeeded[0]['data']['cancellation_id'], AssetTransfer::query()->where('cancels_transfer_id', $transfer->id)->sole()->id);
        $this->assertSame($transfer->from_location_id, $asset->fresh()->location_id);
    }

    /**
     * M12a -- koreksi lebih dulu, lalu pemindahan baru yang memuat lokasi lama:
     * koreksi menang, pemindahan `stale_location`.
     */
    public function test_m12a_correction_first_then_a_move_from_the_old_location_is_stale(): void
    {
        [$asset, $transfer] = $this->movedAsset();
        $room = $this->makeRoom();

        $results = $this->raceBehindRowLock('assets', $asset->id, [$this->cancelJob($asset, $transfer), $this->moveJob($asset, $room->id)]);

        $this->assertNoDeadlock($results);
        $this->assertTrue($results[0]['ok'], json_encode($results));
        $this->assertFalse($results[1]['ok'], json_encode($results));
        $this->assertSame(AssetTransferException::REASON_STALE_LOCATION, $results[1]['exception']['reason']);

        $this->assertSame(2, $this->rowCount('asset_transfers', 'asset_id', $asset->id));
        $this->assertSame($transfer->from_location_id, $asset->fresh()->location_id);
    }

    /**
     * M12b -- pemindahan baru lebih dulu, lalu koreksi baris lama: pemindahan
     * menang, koreksi `transfer_not_latest`.
     */
    public function test_m12b_move_first_then_the_correction_is_not_latest(): void
    {
        [$asset, $transfer] = $this->movedAsset();
        $room = $this->makeRoom();

        $results = $this->raceBehindRowLock('assets', $asset->id, [$this->moveJob($asset, $room->id), $this->cancelJob($asset, $transfer)]);

        $this->assertNoDeadlock($results);
        $this->assertTrue($results[0]['ok'], json_encode($results));
        $this->assertFalse($results[1]['ok'], json_encode($results));
        $this->assertSame(AssetTransferException::REASON_TRANSFER_NOT_LATEST, $results[1]['exception']['reason']);

        $this->assertSame(2, $this->rowCount('asset_transfers', 'asset_id', $asset->id));
        $this->assertSame(0, $this->rowCount('asset_transfers', 'cancels_transfer_id', $transfer->id));
        $this->assertSame($room->id, $asset->fresh()->location_id);
    }

    /**
     * M13 -- UNIQUE `cancels_transfer_id` sebagai penjaga TERAKHIR: dua INSERT
     * pembatalan dari dua proses dengan kunci aset DILANGKAHI. Penahan menyisipkan
     * lebih dulu tanpa commit; INSERT kedua tertahan di indeks unik, lalu gagal
     * saat penahan commit.
     */
    public function test_m13_the_unique_index_is_the_last_guard_when_the_asset_lock_is_bypassed(): void
    {
        [$asset, $transfer] = $this->movedAsset();
        $params = ['tenant_id' => $this->sy->id, 'transfer_id' => $transfer->id];

        $holder = $this->extraConnection('mysql_holder');
        $holder->beginTransaction();
        $holder->table('asset_transfers')->insert(ConcurrencyActions::rawCancellationRow((string) Str::uuid7(), $params));

        try {
            $handle = $this->startWorker('insert_cancellation_raw', $params);
            $this->waitUntilBlocked(1, 15);
        } finally {
            $holder->commit();
        }

        $result = $this->collectWorker($handle);

        $this->assertFalse($result['ok'], 'INSERT kedua harus ditolak indeks unik: '.json_encode($result));
        $this->assertSame('23000', $result['exception']['sql_state']);
        $this->assertStringContainsString('asset_transfers_cancels_transfer_id_unique', $result['exception']['message']);
        $this->assertSame(1, $this->rowCount('asset_transfers', 'cancels_transfer_id', $transfer->id));
        $this->assertSame(2, $this->rowCount('asset_transfers', 'asset_id', $asset->id));
    }

    /**
     * M13b -- kontrol: bila penahan ROLLBACK, INSERT kedua yang tertahan itu
     * berhasil. Membuktikan kegagalan di M13 berasal dari keunikan, bukan dari
     * baris mentah yang cacat.
     */
    public function test_m13b_when_the_first_insert_rolls_back_the_blocked_insert_succeeds(): void
    {
        [, $transfer] = $this->movedAsset();
        $params = ['tenant_id' => $this->sy->id, 'transfer_id' => $transfer->id];

        $holder = $this->extraConnection('mysql_holder');
        $holder->beginTransaction();
        $holder->table('asset_transfers')->insert(ConcurrencyActions::rawCancellationRow((string) Str::uuid7(), $params));

        try {
            $handle = $this->startWorker('insert_cancellation_raw', $params);
            $this->waitUntilBlocked(1, 15);
        } finally {
            $holder->rollBack();
        }

        $result = $this->collectWorker($handle);

        $this->assertTrue($result['ok'], json_encode($result));
        $this->assertSame(1, $this->rowCount('asset_transfers', 'cancels_transfer_id', $transfer->id));
        $this->assertSame($result['data']['cancellation_id'], AssetTransfer::query()->where('cancels_transfer_id', $transfer->id)->sole()->id);
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function neighbouringAssetCases(): array
    {
        $cases = [];

        foreach (['cancel', 'move'] as $holderKind) {
            foreach (['cancel', 'move'] as $workerKind) {
                foreach (['low', 'high'] as $holderPosition) {
                    $cases["penahan {$holderKind} aset {$holderPosition}, anak {$workerKind} aset tetangga"] = [$holderKind, $workerKind, $holderPosition];
                }
            }
        }

        return $cases;
    }

    /**
     * M14 -- koreksi satu aset dan pemindahan/koreksi aset BERTETANGGA (baris
     * riwayat bersebelahan di indeks `(tenant_id, asset_id, created_at)`) tidak
     * saling menahan lewat kunci celah/next-key pada pembacaan terbaru. Penahan
     * mereplikasi jejak kunci produksi satu aset (koreksi: aset X, baris terbaru X
     * lewat kunci utama, INSERT; pemindahan: aset X, INSERT) dan TIDAK commit; anak untuk aset tetangga harus selesai
     * sukses tanpa menunggu penahan, tanpa deadlock.
     */
    #[DataProvider('neighbouringAssetCases')]
    public function test_m14_operations_on_neighbouring_assets_do_not_block_each_other(string $holderKind, string $workerKind, string $holderPosition): void
    {
        [$assetA, $transferA] = $this->movedAsset();
        [$assetB, $transferB] = $this->movedAsset();
        // Id uuid7 berurutan waktu: A < B, jadi riwayat keduanya bersebelahan di indeks.
        $this->assertLessThan($assetB->id, $assetA->id);

        [$holderAsset, $holderTransfer, $workerAsset, $workerTransfer] = $holderPosition === 'low'
            ? [$assetA, $transferA, $assetB, $transferB]
            : [$assetB, $transferB, $assetA, $transferA];

        $holder = $this->extraConnection('mysql_holder');
        $holder->beginTransaction();

        try {
            $lockedAsset = Asset::on('mysql_holder')->whereKey($holderAsset->id)->lockForUpdate()->firstOrFail();

            if ($holderKind === 'cancel') {
                // Jejak kunci produksi `cancelTransfer`: baca terbaru tanpa kunci, kunci barisnya lewat kunci utama.
                $latestId = $lockedAsset->transfers()->value('id');
                AssetTransfer::on('mysql_holder')->whereKey($latestId)->lockForUpdate()->first();

                $holder->table('asset_transfers')->insert(ConcurrencyActions::rawCancellationRow((string) Str::uuid7(), [
                    'transfer_id' => $holderTransfer->id,
                ]));
            } else {
                $holder->table('asset_transfers')->insert([
                    'id' => (string) Str::uuid7(),
                    'tenant_id' => $this->sy->id,
                    'asset_id' => $holderAsset->id,
                    'from_location_id' => $holderTransfer->to_location_id,
                    'to_location_id' => $this->makeRoom()->id,
                    'master_transfer_reason_id' => $this->reason->id,
                    'kind' => 'permanen',
                    'is_cancellation' => 0,
                    'created_by' => $this->admin->id,
                    'created_at' => now(),
                ]);
            }

            [$action, $params] = $workerKind === 'cancel'
                ? $this->cancelJob($workerAsset, $workerTransfer)
                : $this->moveJob($workerAsset, $this->makeRoom()->id);

            $handle = $this->startWorker($action, $params);
            // Penahan belum commit: bila anak tertahan kunci penahan, collectWorker melewati batas waktu dan GAGAL.
            $result = $this->collectWorker($handle, 20);
        } finally {
            $holder->rollBack();
        }

        $this->assertTrue($result['ok'], 'Operasi aset tetangga harus selesai tanpa menunggu penahan: '.json_encode($result));
        $this->assertNoDeadlock([$result]);
        $this->assertSame(3, $this->rowCount('asset_transfers'), 'Dua baris awal + satu baris hasil anak; sisipan penahan di-rollback.');
        $this->assertSame(2, $this->rowCount('asset_transfers', 'asset_id', $workerAsset->id));
        $this->assertSame(1, $this->rowCount('asset_transfers', 'asset_id', $holderAsset->id));
    }

    /**
     * M14c -- KONTROL: membuktikan bahaya yang dihindari M14. Bila pembacaan terbaru
     * memakai `transfers()->lockForUpdate()->first()` (rentang indeks), kunci next-key
     * pada riwayat aset bernomor lebih tinggi MENAHAN sisipan riwayat aset tetangga
     * yang lebih rendah sampai penahan selesai. Tanpa kontrol ini, M14 bisa hijau
     * karena bahaya itu memang tidak ada, bukan karena sudah dihindari.
     */
    public function test_m14c_control_a_range_lock_on_the_latest_row_blocks_the_neighbouring_asset(): void
    {
        [$low] = $this->movedAsset();
        [$high] = $this->movedAsset();
        $this->assertLessThan($high->id, $low->id);

        $holder = $this->extraConnection('mysql_holder');
        $holder->beginTransaction();

        try {
            $lockedAsset = Asset::on('mysql_holder')->whereKey($high->id)->lockForUpdate()->firstOrFail();
            $lockedAsset->transfers()->lockForUpdate()->first();

            [$action, $params] = $this->moveJob($low, $this->makeRoom()->id);
            $handle = $this->startWorker($action, $params);
            // Anak benar-benar tertahan di kunci penahan (INNODB_TRX 'LOCK WAIT'), bukan sekadar lambat.
            $this->waitUntilBlocked(1, 15);
        } finally {
            $holder->rollBack();
        }

        $result = $this->collectWorker($handle);

        $this->assertTrue($result['ok'], 'Setelah penahan selesai, sisipan berhasil: '.json_encode($result));
        $this->assertSame(2, $this->rowCount('asset_transfers', 'asset_id', $low->id));
    }

    /**
     * M15 -- rollback migrasi UNIQUE di MySQL tidak kena galat 1553: pembuangan UNIQUE
     * didahului indeks biasa untuk kunci asing, dan naik lagi berhasil.
     */
    public function test_m15_rolling_back_the_unique_migration_avoids_error_1553_and_migrating_again_restores_it(): void
    {
        $indexes = fn (): array => collect(Schema::getIndexes('asset_transfers'))
            ->filter(fn (array $index): bool => $index['columns'] === ['cancels_transfer_id'])
            ->mapWithKeys(fn (array $index): array => [$index['name'] => $index['unique']])
            ->all();

        $this->assertSame(['asset_transfers_cancels_transfer_id_unique' => true], $indexes());

        $this->assertSame(0, Artisan::call('migrate:rollback', ['--path' => self::UNIQUE_MIGRATION, '--force' => true]));
        $this->assertSame(['asset_transfers_cancels_transfer_id_index' => false], $indexes(), 'Kunci asing tetap berindeks sesudah UNIQUE dibuang.');

        $this->assertSame(0, Artisan::call('migrate', ['--path' => self::UNIQUE_MIGRATION, '--force' => true]));
        $this->assertSame(['asset_transfers_cancels_transfer_id_unique' => true], $indexes());

        // Naik-turun kedua kali: tidak menumpuk indeks atau bentrok nama.
        $this->assertSame(0, Artisan::call('migrate:rollback', ['--path' => self::UNIQUE_MIGRATION, '--force' => true]));
        $this->assertSame(0, Artisan::call('migrate', ['--path' => self::UNIQUE_MIGRATION, '--force' => true]));
        $this->assertSame(['asset_transfers_cancels_transfer_id_unique' => true], $indexes());
    }
}
