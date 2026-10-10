<?php

namespace Tests\Feature\Concurrency;

use App\Models\Asset;
use App\Models\AssetTransfer;
use App\Models\MasterStatus;
use App\Models\TransferReason;
use App\Support\Concurrency\ConcurrencyFailure;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\BuildsConcurrencyWorld;
use Tests\Concerns\RequiresMySqlTestDatabase;
use Tests\Concerns\RunsConcurrentWorker;
use Tests\TestCase;

/**
 * Checkpoint 5.3 (G-70, G-72, keputusan pemilik Pemindahan Massal): `AssetMover::moveMany()` dari
 * proses PHP terpisah ke satu MySQL sungguhan. Aset dikunci TERURUT menurut id dalam satu
 * transaksi, jadi dua batch yang tumpang-tindih dengan urutan masukan berlawanan tidak saling
 * menunggu melingkar (tanpa deadlock 1213).
 *
 * Titik tahan: penahan mengunci baris aset yang dikunci oleh kode produksi, dan anak dimulai satu
 * per satu (`raceBehindRowLock`), supaya urutan antre kunci deterministik.
 */
#[Group('mysql')]
class BulkTransferConcurrencyTest extends TestCase
{
    use BuildsConcurrencyWorld, RequiresMySqlTestDatabase, RunsConcurrentWorker;

    private function reason(): TransferReason
    {
        return TransferReason::factory()->create(['tenant_id' => $this->sy->id]);
    }

    /**
     * Aset-aset berstatus Baik di SY dengan Kategori, Jenis Barang, Divisi, dan Ruangan asal yang
     * sama (cukup satu set master), TERURUT menurut id -- urutan kunci moveMany.
     *
     * @return list<Asset>
     */
    private function batchAssets(int $count): array
    {
        $template = $this->makeAsset();
        $shared = $template->only(['master_category_id', 'master_item_id', 'division_id', 'location_id']);
        $assets = [$template];

        for ($i = 1; $i < $count; $i++) {
            $assets[] = Asset::factory()->create([
                'tenant_id' => $this->sy->id,
                ...$shared,
                'master_status_id' => $this->statusOf('BAIK')->id,
            ]);
        }

        usort($assets, fn (Asset $x, Asset $y): int => strcmp($x->id, $y->id));

        return $assets;
    }

    /**
     * @param  list<Asset>  $assets
     * @param  array<string, mixed>  $extra
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function batchJob(array $assets, string $toLocationId, string $reasonId, array $extra = []): array
    {
        return ['move_many', [
            'tenant_id' => $this->sy->id,
            'user_id' => $this->admin->id,
            'items' => array_map(fn (Asset $asset): array => [
                'asset_id' => $asset->id,
                'to_location_id' => $toLocationId,
                'master_transfer_reason_id' => $reasonId,
                'expected_location_id' => $asset->location_id,
            ], $assets),
            ...$extra,
        ]];
    }

    /**
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function singleMoveJob(Asset $asset, string $toLocationId, string $reasonId): array
    {
        return ['move', [
            'tenant_id' => $this->sy->id,
            'asset_id' => $asset->id,
            'to_location_id' => $toLocationId,
            'reason_id' => $reasonId,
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

    private function lockingStatus(): MasterStatus
    {
        return MasterStatus::factory()->create(['name' => 'Dikunci Admin', 'mengunci_transaksi' => true, 'is_system' => false]);
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function data(array $result): array
    {
        $this->assertTrue($result['ok'], 'Proses anak seharusnya tidak melempar: '.json_encode($result));
        $this->assertFalse($result['data']['process_failure'] ?? false, 'Bukan kegagalan proses (mis. deadlock 1213): '.json_encode($result));

        return $result['data'];
    }

    private function locationOf(Asset $asset): string
    {
        return (string) Asset::query()->whereKey($asset->id)->value('location_id');
    }

    /**
     * M16 -- pembukti urutan kunci. Penahan mengunci aset tengah (A2). Batch B1 masukan [A1,A2,A3]
     * memegang A1 dan menunggu A2. Batch B2 masukan TERBALIK [A3,A2,A1]: dengan pengurutan di
     * moveMany B2 mengunci A1 lebih dulu dan menunggu B1; tanpa pengurutan B2 memegang A3 sambil
     * menunggu A2, lalu B1 (setelah A2) menunggu A3 = deadlock 1213. Hasil benar: B1 memindahkan
     * ketiganya, B2 mendapat tiga `stale_location`, total tiga baris.
     */
    public function test_m16_overlapping_batches_with_opposite_input_order_do_not_deadlock(): void
    {
        [$a1, $a2, $a3] = $this->batchAssets(3);
        $reason = $this->reason();
        $roomOne = $this->makeRoom();
        $roomTwo = $this->makeRoom();
        $first = $this->batchJob([$a1, $a2, $a3], $roomOne->id, $reason->id);
        $second = $this->batchJob([$a3, $a2, $a1], $roomTwo->id, $reason->id);

        $results = $this->raceBehindRowLock('assets', $a2->id, [$first, $second]);

        $one = $this->data($results[0]);
        $two = $this->data($results[1]);

        $this->assertSame([$a1->id, $a2->id, $a3->id], $one['moved']);
        $this->assertSame([], $one['rejected']);
        $this->assertSame([], $two['moved']);
        $this->assertNull($two['batch_id']);
        $this->assertSame([$a1->id => 'stale_location', $a2->id => 'stale_location', $a3->id => 'stale_location'], $two['rejected']);

        $this->assertSame(3, $this->rowCount('asset_transfers'));
        $this->assertSame(3, $this->rowCount('asset_transfers', 'transfer_batch_id', $one['batch_id']));

        foreach ([$a1, $a2, $a3] as $asset) {
            $this->assertSame($roomOne->id, $this->locationOf($asset));
        }
    }

    /**
     * M17 -- satu pemindahan tunggal dan satu batch berebut aset yang sama (A1): tepat satu
     * menang, yang kalah `stale_location`; aset lain di batch (A2) tidak terpengaruh.
     */
    public function test_m17_a_batch_and_a_single_move_of_the_same_asset_have_exactly_one_winner(): void
    {
        [$a1, $a2] = $this->batchAssets(2);
        $reason = $this->reason();
        $roomSingle = $this->makeRoom();
        $roomBatch = $this->makeRoom();
        $single = $this->singleMoveJob($a1, $roomSingle->id, $reason->id);
        $batch = $this->batchJob([$a1, $a2], $roomBatch->id, $reason->id);

        $results = $this->raceBehindRowLock('assets', $a1->id, [$single, $batch]);

        $batchData = $this->data($results[1]);
        $singleWon = $results[0]['ok'];

        // Penahan mengunci A1 dan pemindahan tunggal dimulai lebih dulu, jadi ia antre lebih dulu
        // dan menang; batch kalah pada A1 saja.
        $this->assertTrue($results[0]['ok'], 'Pemindahan tunggal harus menang: '.json_encode($results[0]));
        $this->assertSame([$a1->id => 'stale_location'], $batchData['rejected']);
        $this->assertSame([$a2->id], $batchData['moved']);
        $this->assertSame($roomSingle->id, $this->locationOf($a1));

        $this->assertSame($roomBatch->id, $this->locationOf($a2), 'Aset lain di batch tidak terpengaruh.');
        $this->assertSame(1, AssetTransfer::query()->where('asset_id', $a1->id)->count());
        $this->assertSame(0, AssetTransfer::query()->where('asset_id', $a1->id)->where('kind', 'massal')->count());
        $this->assertSame(2, $this->rowCount('asset_transfers'));
    }

    /**
     * M18a -- perubahan status ke status mengunci lebih dulu, lalu batch: aset itu ditolak
     * `status_locked`, aset lain di batch berpindah.
     */
    public function test_m18a_status_change_first_makes_that_asset_status_locked_in_the_batch(): void
    {
        [$a1, $a2, $a3] = $this->batchAssets(3);
        $locking = $this->lockingStatus();
        $room = $this->makeRoom();
        $status = $this->statusJob($a1, $locking);
        $batch = $this->batchJob([$a1, $a2, $a3], $room->id, $this->reason()->id);

        $results = $this->raceBehindRowLock('assets', $a1->id, [$status, $batch]);

        $this->assertTrue($results[0]['ok'], json_encode($results));
        $data = $this->data($results[1]);

        $this->assertSame([$a1->id => 'status_locked'], $data['rejected']);
        $this->assertSame([$a2->id, $a3->id], $data['moved']);
        $this->assertSame($a1->location_id, $this->locationOf($a1));
        $this->assertSame($room->id, $this->locationOf($a2));
        $this->assertSame($room->id, $this->locationOf($a3));
        $this->assertSame(2, $this->rowCount('asset_transfers'));
    }

    /**
     * M18b -- batch dulu, lalu perubahan status: keduanya berhasil tanpa deadlock (1213).
     */
    public function test_m18b_batch_first_then_status_change_both_succeed_without_a_deadlock(): void
    {
        [$a1, $a2, $a3] = $this->batchAssets(3);
        $locking = $this->lockingStatus();
        $room = $this->makeRoom();
        $batch = $this->batchJob([$a1, $a2, $a3], $room->id, $this->reason()->id);
        $status = $this->statusJob($a1, $locking);

        $results = $this->raceBehindRowLock('assets', $a1->id, [$batch, $status]);

        $data = $this->data($results[0]);
        $this->assertTrue($results[1]['ok'], 'Perubahan status harus berhasil tanpa deadlock: '.json_encode($results));

        $this->assertSame([$a1->id, $a2->id, $a3->id], $data['moved']);
        $this->assertSame(3, $this->rowCount('asset_transfers'));
        $this->assertSame($locking->id, Asset::query()->whereKey($a1->id)->value('master_status_id'));
        $this->assertSame($room->id, $this->locationOf($a1));
    }

    /**
     * M19 -- 100 aset dalam satu batch: seratus baris dengan satu `transfer_batch_id`. Durasi dicatat
     * (batas longgar 20 detik, termasuk memulai proses anak).
     */
    public function test_m19_a_hundred_assets_finish_in_one_batch_within_a_loose_time_limit(): void
    {
        $assets = $this->batchAssets(100);
        $room = $this->makeRoom();
        $job = $this->batchJob($assets, $room->id, $this->reason()->id);

        $started = microtime(true);
        $handle = $this->startWorker($job[0], $job[1]);
        $data = $this->data($this->collectWorker($handle));
        $seconds = microtime(true) - $started;

        fwrite(STDERR, sprintf("\n[M19] 100 aset dipindahkan dalam %.2f detik (termasuk memulai proses anak).\n", $seconds));

        $this->assertCount(100, $data['moved']);
        $this->assertSame([], $data['rejected']);
        $this->assertSame(100, $this->rowCount('asset_transfers'));
        $this->assertSame(100, $this->rowCount('asset_transfers', 'transfer_batch_id', $data['batch_id']));
        $this->assertSame(100, Asset::query()->where('location_id', $room->id)->count());
        $this->assertLessThan(20, $seconds);
    }

    /**
     * Batch [A1,A2,A3] tertahan di A2 (dikunci penahan) SETELAH A1 diproses, sehingga snapshot
     * REPEATABLE READ batch sudah terbentuk. Selagi tertahan, status baru N dibuat dan dipasang ke A3
     * lewat AssetStatusChanger (commit). Tanpa kunci bersama pada baris status, bacaan biasa batch
     * tidak melihat N dan melempar ModelNotFoundException; dengan kunci, A3 dinilai dengan benar.
     *
     * @return array{0: array<string, mixed>, 1: Asset, 2: Asset, 3: Asset, 4: MasterStatus}
     */
    private function runStatusCreatedMidBatch(bool $locking): array
    {
        if (! $this->canObserveLockWaits()) {
            $this->markTestSkipped('Butuh hak PROCESS untuk mengamati lock wait (INNODB_TRX).');
        }

        [$a1, $a2, $a3] = $this->batchAssets(3);
        $room = $this->makeRoom();
        $batch = $this->batchJob([$a1, $a2, $a3], $room->id, $this->reason()->id);

        $holder = $this->extraConnection('mysql_holder');
        $holder->beginTransaction();
        $holder->table('assets')->where('id', $a2->id)->lockForUpdate()->get();

        try {
            $handle = $this->startWorker($batch[0], $batch[1]);
            $this->waitUntilBlocked(1);

            $new = MasterStatus::factory()->create(['name' => 'Status Baru Admin', 'mengunci_transaksi' => $locking, 'is_system' => false]);
            $status = $this->statusJob($a3, $new);
            $changer = $this->startWorker($status[0], $status[1]);
            $changed = $this->collectWorker($changer);
            $this->assertTrue($changed['ok'], 'Perubahan status A3 harus commit tanpa tertahan: '.json_encode($changed));
        } finally {
            $holder->commit();
        }

        return [$this->collectWorker($handle), $a1, $a2, $a3, $new];
    }

    /**
     * M21a -- status baru yang MENGUNCI: A3 ditolak `status_locked`, A1 dan A2 berpindah, tanpa
     * ModelNotFoundException dan tanpa pembatalan batch.
     */
    public function test_m21a_a_locking_status_created_mid_batch_rejects_only_that_asset(): void
    {
        [$result, $a1, $a2, $a3] = $this->runStatusCreatedMidBatch(true);

        $data = $this->data($result);
        $this->assertSame([$a1->id, $a2->id], $data['moved']);
        $this->assertSame([$a3->id => 'status_locked'], $data['rejected']);
        $this->assertSame(2, $this->rowCount('asset_transfers'));
        $this->assertSame($a3->location_id, $this->locationOf($a3));
    }

    /**
     * M21b -- status baru yang TIDAK mengunci: A3 ikut berpindah.
     */
    public function test_m21b_a_non_locking_status_created_mid_batch_lets_the_asset_move(): void
    {
        [$result, $a1, $a2, $a3] = $this->runStatusCreatedMidBatch(false);

        $data = $this->data($result);
        $this->assertSame([$a1->id, $a2->id, $a3->id], $data['moved']);
        $this->assertSame([], $data['rejected']);
        $this->assertSame(3, $this->rowCount('asset_transfers'));
    }

    /**
     * M22 -- Admin mengubah penanda `mengunci_transaksi` status yang dipakai batch selagi batch
     * berjalan: batch memegang kunci bersama pada baris status itu (dari A1) lalu tertahan di A2; edit
     * antre di belakangnya. Tidak ada deadlock (edit tidak memegang kunci lain), keduanya selesai,
     * batch memindahkan semuanya berdasarkan status yang ia lihat, dan edit tersimpan sesudahnya.
     */
    public function test_m22_a_status_flag_edit_racing_a_batch_waits_without_a_deadlock(): void
    {
        if (! $this->canObserveLockWaits()) {
            $this->markTestSkipped('Butuh hak PROCESS untuk mengamati lock wait (INNODB_TRX).');
        }

        [$a1, $a2, $a3] = $this->batchAssets(3);
        $custom = MasterStatus::factory()->create(['name' => 'Kustom Admin', 'mengunci_transaksi' => false, 'is_system' => false]);
        DB::table('assets')->whereIn('id', [$a1->id, $a2->id, $a3->id])->update(['master_status_id' => $custom->id]);

        $room = $this->makeRoom();
        $batch = $this->batchJob([$a1, $a2, $a3], $room->id, $this->reason()->id);

        $holder = $this->extraConnection('mysql_holder');
        $holder->beginTransaction();
        $holder->table('assets')->where('id', $a2->id)->lockForUpdate()->get();

        try {
            $batchHandle = $this->startWorker($batch[0], $batch[1]);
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

        $data = $this->data($this->collectWorker($batchHandle));
        $edit = $this->collectWorker($editHandle);

        $this->assertTrue($edit['ok'], 'Edit status harus selesai tanpa deadlock: '.json_encode($edit));
        $this->assertSame([$a1->id, $a2->id, $a3->id], $data['moved']);
        $this->assertSame([], $data['rejected']);
        $this->assertSame(3, $this->rowCount('asset_transfers'));
        $this->assertTrue((bool) MasterStatus::query()->whereKey($custom->id)->value('mengunci_transaksi'));
    }

    /**
     * M23 -- siklus kunci bersama (G-134 butir 9, DIPERBAIKI di 5.3: korban edit Admin kini ditangani
     * terkendali lewat {@see ConcurrencyFailure}, jalur yang sama dengan StatusController). Dua batch beririsan dengan urutan id
     * yang sama dan terurut: B1 [A1,A2], B2 [A2,A3], semuanya berstatus kustom S. Penahan mengunci
     * Ruangan tujuan B1 (eksklusif): B1 memegang A1 dan kunci bersama S, lalu tertahan di Ruangan.
     * Edit Admin E atas S meminta kunci eksklusif dan antre di belakang B1. B2 mengunci A2 lalu
     * meminta kunci bersama S: antre di belakang E (antrean InnoDB). Penahan dilepas: B1 meminta A2
     * milik B2 -> siklus B1 -> B2 -> E -> B1, InnoDB membatalkan satu korban (1213).
     *
     * Pengamatan (tiga kali jalan berturut-turut, MySQL 8): siklus SELALU terbentuk, korbannya
     * edit Admin E (galat 1213; sebelum perbaikan = halaman 500, kini `process_failure` + toast "coba lagi"), B1 dan B2 selesai; B2 memindahkan A2 dan A3, B1 memindahkan A1 dan
     * menolak A2 `stale_location`. Test TIDAK menegaskan identitas korban (dipilih InnoDB menurut
     * bobot transaksi, bukan janji aplikasi); yang ditegaskan: tepat satu korban, data utuh (tiap
     * pemindahan tepat satu baris, batch yang gagal tidak meninggalkan apa pun), nama status
     * konsisten dengan nasib E. Hasil dicetak ke STDERR.
     */
    public function test_m23_overlapping_batches_and_an_admin_status_edit_may_form_a_lock_cycle_with_intact_data(): void
    {
        if (! $this->canObserveLockWaits()) {
            $this->markTestSkipped('Butuh hak PROCESS untuk mengamati lock wait (INNODB_TRX).');
        }

        [$a1, $a2, $a3] = $this->batchAssets(3);
        $custom = MasterStatus::factory()->create(['name' => 'Kustom Admin', 'mengunci_transaksi' => false, 'is_system' => false]);
        DB::table('assets')->whereIn('id', [$a1->id, $a2->id, $a3->id])->update(['master_status_id' => $custom->id]);

        $reason = $this->reason();
        $roomOne = $this->makeRoom();
        $roomTwo = $this->makeRoom();
        $first = $this->batchJob([$a1, $a2], $roomOne->id, $reason->id);
        $second = $this->batchJob([$a2, $a3], $roomTwo->id, $reason->id);

        $holder = $this->extraConnection('mysql_holder');
        $holder->beginTransaction();
        $holder->table('locations')->where('id', $roomOne->id)->lockForUpdate()->get();

        try {
            $firstHandle = $this->startWorker($first[0], $first[1]);
            $this->waitUntilBlocked(1);

            $editHandle = $this->startWorker('edit_status', [
                'tenant_id' => $this->sy->id,
                'status_id' => $custom->id,
                'attributes' => ['name' => 'Kustom Admin Diubah'],
            ]);
            $this->waitUntilBlocked(2);

            $secondHandle = $this->startWorker($second[0], $second[1]);
            $this->waitUntilBlocked(3);
        } finally {
            $holder->commit();
        }

        $one = $this->collectWorker($firstHandle);
        $edit = $this->collectWorker($editHandle);
        $two = $this->collectWorker($secondHandle);

        $victims = [];

        foreach (['B1' => $one, 'E' => $edit, 'B2' => $two] as $name => $result) {
            // Setelah perbaikan G-134 butir 9, tak ada pekerja yang boleh mati dengan QueryException mentah:
            // korban deadlock (batch maupun edit Admin) berakhir sebagai `process_failure` yang terkendali.
            $this->assertTrue($result['ok'], "{$name} gagal dengan galat mentah (bukan penanganan terkendali): ".json_encode($result));

            if ($result['data']['process_failure'] ?? false) {
                $victims[] = $name;
            }
        }

        fwrite(STDERR, sprintf("\n[M23] korban deadlock: %s\n[M23] B1=%s\n[M23] E=%s\n[M23] B2=%s\n", $victims === [] ? '(tidak ada)' : implode(', ', $victims), json_encode($one), json_encode($edit), json_encode($two)));

        // Ketiganya sudah terbukti tertahan sebelum penahan dilepas, jadi siklus pasti terbentuk: tepat satu korban.
        $this->assertCount(1, $victims, 'Tepat satu korban deadlock: '.json_encode([$one, $edit, $two]));

        // Data utuh: tiap baris riwayat cocok dengan lokasi aset terkini; batch yang gagal tidak meninggalkan baris.
        $expectedRows = 0;

        foreach ([[$one, $roomOne], [$two, $roomTwo]] as [$batch, $room]) {
            if ($batch['ok'] && ! ($batch['data']['process_failure'] ?? false)) {
                $expectedRows += count($batch['data']['moved']);

                foreach ($batch['data']['moved'] as $movedId) {
                    $this->assertSame(1, AssetTransfer::query()->where('asset_id', $movedId)->where('transfer_batch_id', $batch['data']['batch_id'])->count());
                }
            }
        }

        $this->assertSame($expectedRows, $this->rowCount('asset_transfers'));

        foreach ([$a1, $a2, $a3] as $asset) {
            $latest = AssetTransfer::query()->where('asset_id', $asset->id)->latest('created_at')->latest('id')->first();
            $this->assertSame($latest?->to_location_id ?? $asset->location_id, $this->locationOf($asset));
        }

        $name = (string) MasterStatus::query()->whereKey($custom->id)->value('name');
        $this->assertSame(in_array('E', $victims, true) ? 'Kustom Admin' : 'Kustom Admin Diubah', $name);
    }

    /**
     * M20 -- penahan menahan kunci A2 melewati batas tunggu kunci (diturunkan per sesi di anak):
     * seluruh batch gagal tanpa perubahan apa pun (A1 yang sudah dikunci dan diproses ikut batal),
     * dan kegagalannya dikenali sebagai kegagalan proses (cabang controller).
     */
    public function test_m20_a_lock_wait_timeout_fails_the_whole_batch_without_any_change(): void
    {
        if (! $this->canObserveLockWaits()) {
            $this->markTestSkipped('Butuh hak PROCESS untuk mengamati lock wait (INNODB_TRX).');
        }

        [$a1, $a2, $a3] = $this->batchAssets(3);
        $room = $this->makeRoom();
        $job = $this->batchJob([$a1, $a2, $a3], $room->id, $this->reason()->id, ['lock_wait_timeout' => 2]);

        $holder = $this->extraConnection('mysql_holder');
        $holder->beginTransaction();
        $holder->table('assets')->where('id', $a2->id)->lockForUpdate()->get();

        try {
            $handle = $this->startWorker($job[0], $job[1]);
            $this->waitUntilBlocked(1, 15);
            $result = $this->collectWorker($handle);
        } finally {
            $holder->commit();
        }

        $this->assertTrue($result['ok'], json_encode($result));
        $this->assertTrue($result['data']['process_failure'], 'Batas tunggu kunci harus dikenali sebagai kegagalan proses: '.json_encode($result));
        $this->assertSame(0, $this->rowCount('asset_transfers'));

        foreach ([$a1, $a2, $a3] as $asset) {
            $this->assertSame($asset->location_id, $this->locationOf($asset), 'Tidak ada perubahan lokasi sama sekali.');
        }
    }
}
