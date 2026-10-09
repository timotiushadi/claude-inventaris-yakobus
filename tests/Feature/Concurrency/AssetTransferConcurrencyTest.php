<?php

namespace Tests\Feature\Concurrency;

use App\Exceptions\AssetTransferException;
use App\Models\Asset;
use App\Models\AssetStatusHistory;
use App\Models\AssetTransfer;
use App\Models\MasterStatus;
use App\Models\TransferReason;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\BuildsConcurrencyWorld;
use Tests\Concerns\RequiresMySqlTestDatabase;
use Tests\Concerns\RunsConcurrentWorker;
use Tests\TestCase;

/**
 * Checkpoint 5.1a (G-61, G-70, G-72): pemindahan aset dari proses PHP
 * terpisah ke satu MySQL sungguhan. `AssetMover` mengunci baris aset
 * (eksklusif), lalu Ruangan tujuan dan Alasan (bersama), dan membandingkan
 * `expected_location_id` dengan baris terkunci itu.
 *
 * Titik tahan: penahan mengunci baris yang dikunci PERTAMA oleh kode produksi
 * (aset), sehingga setiap anak sudah memuat modelnya (basi) sebelum tertahan.
 */
#[Group('mysql')]
class AssetTransferConcurrencyTest extends TestCase
{
    use BuildsConcurrencyWorld, RequiresMySqlTestDatabase, RunsConcurrentWorker;

    /**
     * @return array{action: string, params: array<string, mixed>}
     */
    private function moveJob(Asset $asset, string $toLocationId, string $reasonId): array
    {
        return ['action' => 'move', 'params' => [
            'tenant_id' => $this->sy->id,
            'asset_id' => $asset->id,
            'to_location_id' => $toLocationId,
            'reason_id' => $reasonId,
            'expected_location_id' => $asset->location_id,
            'user_id' => $this->admin->id,
        ]];
    }

    private function statusJob(Asset $asset, MasterStatus $target): array
    {
        return ['action' => 'change_status', 'params' => [
            'tenant_id' => $this->sy->id,
            'asset_id' => $asset->id,
            'target_id' => $target->id,
            'user_id' => $this->admin->id,
            'note' => 'uji konkurensi',
        ]];
    }

    private function reason(): TransferReason
    {
        return TransferReason::factory()->create(['tenant_id' => $this->sy->id]);
    }

    /**
     * M8 -- dua pemindah aset yang sama dengan lokasi awal yang sama, tujuan
     * berbeda: tepat satu berhasil, yang lain `stale_location`, tepat satu baris
     * riwayat, dan lokasi aset = tujuan baris itu.
     */
    public function test_m8_two_movers_of_the_same_asset_write_one_row_and_one_is_stale(): void
    {
        $asset = $this->makeAsset();
        $reason = $this->reason();
        $roomA = $this->makeRoom();
        $roomB = $this->makeRoom();
        $a = $this->moveJob($asset, $roomA->id, $reason->id);
        $b = $this->moveJob($asset, $roomB->id, $reason->id);

        $results = $this->raceBehindRowLock('assets', $asset->id, [[$a['action'], $a['params']], [$b['action'], $b['params']]]);
        $succeeded = array_values(array_filter($results, fn (array $r): bool => $r['ok']));
        $failed = array_values(array_filter($results, fn (array $r): bool => ! $r['ok']));

        $this->assertCount(1, $succeeded, 'Tepat satu pemindahan berhasil: '.json_encode($results));
        $this->assertCount(1, $failed, json_encode($results));
        $this->assertSame(AssetTransferException::class, $failed[0]['exception']['class']);
        $this->assertSame(AssetTransferException::REASON_STALE_LOCATION, $failed[0]['exception']['reason']);

        $this->assertSame(1, $this->rowCount('asset_transfers'));
        $row = AssetTransfer::query()->where('asset_id', $asset->id)->sole();
        $this->assertSame($asset->location_id, $row->from_location_id);
        $this->assertSame($succeeded[0]['data']['transfer_id'], $row->id);
        $this->assertSame($row->to_location_id, $asset->fresh()->location_id);
    }

    /**
     * M9a -- perubahan status ke status buatan Admin yang mengunci transaksi
     * lebih dulu, lalu pemindahan: status berubah, pemindahan ditolak
     * `status_locked`, tanpa baris pemindahan, lokasi tetap.
     */
    public function test_m9a_status_change_to_a_locking_status_wins_and_the_move_is_refused(): void
    {
        $asset = $this->makeAsset();
        $locking = MasterStatus::factory()->create(['name' => 'Dikunci Admin', 'mengunci_transaksi' => true, 'is_system' => false]);
        $status = $this->statusJob($asset, $locking);
        $move = $this->moveJob($asset, $this->makeRoom()->id, $this->reason()->id);

        $results = $this->raceBehindRowLock('assets', $asset->id, [[$status['action'], $status['params']], [$move['action'], $move['params']]]);

        $this->assertTrue($results[0]['ok'], json_encode($results));
        $this->assertFalse($results[1]['ok'], json_encode($results));
        $this->assertSame(AssetTransferException::class, $results[1]['exception']['class']);
        $this->assertSame(AssetTransferException::REASON_STATUS_LOCKED, $results[1]['exception']['reason']);

        $this->assertSame(0, $this->rowCount('asset_transfers'));
        $this->assertSame($locking->id, $asset->fresh()->master_status_id);
        $this->assertSame($asset->location_id, $asset->fresh()->location_id);
    }

    /**
     * M9b -- urutan dibalik (pindah dulu, lalu ubah status): keduanya berhasil,
     * satu baris pemindahan dan satu riwayat status, tanpa deadlock (1213).
     */
    public function test_m9b_move_then_status_change_both_succeed_without_a_deadlock(): void
    {
        $asset = $this->makeAsset();
        $locking = MasterStatus::factory()->create(['name' => 'Dikunci Admin', 'mengunci_transaksi' => true, 'is_system' => false]);
        $room = $this->makeRoom();
        $move = $this->moveJob($asset, $room->id, $this->reason()->id);
        $status = $this->statusJob($asset, $locking);

        $results = $this->raceBehindRowLock('assets', $asset->id, [[$move['action'], $move['params']], [$status['action'], $status['params']]]);

        foreach ($results as $result) {
            $this->assertTrue($result['ok'], 'Kedua langkah sah dan harus berhasil (tanpa deadlock): '.json_encode($results));
        }

        $this->assertSame(1, $this->rowCount('asset_transfers'));
        $this->assertSame(1, AssetStatusHistory::query()->where('asset_id', $asset->id)->count());
        $fresh = $asset->fresh();
        $this->assertSame($room->id, $fresh->location_id);
        $this->assertSame($locking->id, $fresh->master_status_id);
    }

    /**
     * M10 -- bukti kunci BERSAMA atas Ruangan tujuan: penahan mengunci baris
     * Ruangan tujuan, pemindahan berjalan dan tertahan di kunci bersama itu, lalu
     * penahan menonaktifkan Ruangan dan melepas kunci. Pemindahan yang tertahan
     * harus melihat Ruangan nonaktif (`destination_unavailable`).
     *
     * Tanpa `sharedLock()` pada Ruangan, pembacaan Ruangan tidak tertahan dan
     * melihat Ruangan masih aktif. Anak lalu tertahan di INSERT `asset_transfers`
     * karena pemeriksaan FK `to_location_id` mengambil kunci bersama pada baris
     * `locations` yang dikunci penahan (G-101), jadi `waitUntilBlocked` tetap
     * terpenuhi. Penahan menonaktifkan Ruangan lalu commit; pemeriksaan FK lolos
     * karena barisnya masih ada, dan pemindahan sukses ke Ruangan nonaktif -- hasil
     * yang salah, sehingga test MERAH. Jadi kunci dibuktikan lewat hasil, bukan
     * lewat timeout.
     */
    public function test_m10_a_shared_lock_on_the_destination_room_stops_it_being_deactivated_mid_move(): void
    {
        if (! $this->canObserveLockWaits()) {
            $this->markTestSkipped('Butuh hak PROCESS untuk mengamati lock wait (INNODB_TRX).');
        }

        $asset = $this->makeAsset();
        $room = $this->makeRoom();
        $job = $this->moveJob($asset, $room->id, $this->reason()->id);

        $holder = $this->extraConnection('mysql_holder');
        $holder->beginTransaction();
        $holder->table('locations')->where('id', $room->id)->lockForUpdate()->get();

        try {
            $handle = $this->startWorker($job['action'], $job['params']);
            $this->waitUntilBlocked(1, 15);
            $holder->table('locations')->where('id', $room->id)->update(['is_active' => 0]);
        } finally {
            $holder->commit();
        }

        $result = $this->collectWorker($handle);

        $this->assertFalse($result['ok'], 'Pemindahan yang tertahan harus melihat Ruangan nonaktif: '.json_encode($result));
        $this->assertSame(AssetTransferException::class, $result['exception']['class']);
        $this->assertSame(AssetTransferException::REASON_DESTINATION_UNAVAILABLE, $result['exception']['reason']);
        $this->assertSame(0, $this->rowCount('asset_transfers'));
        $this->assertSame($asset->location_id, $asset->fresh()->location_id);
        $this->assertSame(0, (int) $holder->table('locations')->where('id', $room->id)->value('is_active'));
    }
}
