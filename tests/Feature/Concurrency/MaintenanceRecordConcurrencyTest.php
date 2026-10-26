<?php

namespace Tests\Feature\Concurrency;

use App\Enums\IntervalBasis;
use App\Enums\IntervalType;
use App\Exceptions\MaintenanceRecordException;
use App\Models\Asset;
use App\Models\AssetMaintenanceSchedule;
use App\Models\WorkType;
use App\Support\Maintenance\MaintenanceScheduleEditor;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Tests\Concerns\BuildsConcurrencyWorld;
use Tests\Concerns\RequiresMySqlTestDatabase;
use Tests\Concerns\RunsConcurrentWorker;
use Tests\TestCase;
use Throwable;

/**
 * Checkpoint 6.3a (M67 sampai M74): `MaintenanceRecorder::record()` dan `MaintenanceScheduleEditor::applyMaintenance()`
 * dari proses PHP terpisah ke MySQL sungguhan. Urutan kunci: aset (X, pernyataan PERTAMA transaksi), status dari baris
 * terkunci, Jenis Pekerjaan (bersama), jadwal (id tanpa kunci, lalu X lewat kunci utama), INSERT catatan. Pelajaran
 * M66b: snapshot InnoDB dibentuk pada bacaan tanpa kunci pertama, jadi tidak boleh ada bacaan tanpa kunci sebelum
 * kunci aset.
 *
 * Risiko flaky yang diketahui: M67, M68, M70, dan M71 bergantung pada antrean kunci antar-proses; empat
 * run hijau berturut-turut (tiga run file ini + satu run grup mysql penuh) belum menjamin stabil.
 */
#[Group('mysql')]
class MaintenanceRecordConcurrencyTest extends TestCase
{
    use BuildsConcurrencyWorld, RequiresMySqlTestDatabase, RunsConcurrentWorker;

    private function workType(): WorkType
    {
        return WorkType::factory()->create(['tenant_id' => $this->sy->id]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function recordJob(Asset $asset, WorkType $workType, array $data = []): array
    {
        return ['record_maintenance', [
            'tenant_id' => $this->sy->id,
            'asset_id' => $asset->id,
            'user_id' => $this->admin->id,
            'data' => [
                'maintenance_date' => '2026-01-20',
                'master_work_type_id' => $workType->id,
                'cost' => '100000',
                ...$data,
            ],
        ]];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function schedule(Asset $asset, array $overrides = []): AssetMaintenanceSchedule
    {
        return AssetMaintenanceSchedule::factory()->create([
            'asset_id' => $asset->id,
            'interval_type' => IntervalType::Month,
            'interval_value' => 1,
            'interval_basis' => IntervalBasis::DueDate,
            'anchor_day' => 10,
            'next_due_at' => '2026-01-10',
            ...$overrides,
        ]);
    }

    private function scheduleRow(Asset $asset): object
    {
        return DB::table('asset_maintenance_schedules')->where('asset_id', $asset->id)->first();
    }

    /**
     * @param  list<array<string, mixed>>  $results
     */
    private function assertNoDeadlock(array $results): void
    {
        foreach ($results as $result) {
            $this->assertNotSame('40001', $result['exception']['sql_state'] ?? null, 'Deadlock (1213) tidak boleh terjadi: '.json_encode($results));
            $this->assertStringNotContainsString('Lock wait timeout', $result['exception']['message'] ?? '', 'Lock wait timeout (1205): '.json_encode($results));
        }
    }

    /**
     * Penahan di koneksi bawaan: kunci aset diambil, pekerjaan dimulai dan ditunggu sampai tertahan, lalu `$whileHolding`
     * dijalankan di transaksi yang sama sebelum commit (pola M66b).
     *
     * @param  callable(): void  $whileHolding
     * @return array{ok: bool, data?: array<string, mixed>, exception?: array<string, mixed>}
     */
    private function holdAssetThen(Asset $asset, array $job, callable $whileHolding): array
    {
        DB::beginTransaction();

        try {
            Asset::query()->lockForUpdate()->findOrFail($asset->id);
            $handle = $this->startWorker(...$job);
            $this->waitUntilBlocked(1);
            $whileHolding();
            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        return $this->collectWorker($handle);
    }

    /**
     * M67 (bukti utama, TANPA centang) -- pencatat tertahan di kunci aset (atau, bila bacaan awal tanpa kunci, di
     * kunci FK induk saat INSERT); selagi menunggu, aset menjadi Dihibahkan dan di-commit. Pencatat HARUS membaca
     * status terbaru dari baris terkunci: ditolak `asset_locked`, tanpa baris catatan. Mutasi: pencatat membaca aset
     * tanpa `lockForUpdate` -> membaca Baik dari snapshot, INSERT lolos setelah penahan commit -> baris tertulis -> merah.
     */
    public function test_m67_a_record_queued_behind_a_grant_that_commits_is_refused_with_no_row(): void
    {
        $asset = $this->makeAsset();
        $workType = $this->workType();

        $result = $this->holdAssetThen($asset, $this->recordJob($asset, $workType), function () use ($asset): void {
            DB::table('assets')->where('id', $asset->id)->update(['master_status_id' => $this->statusOf('DIHIBAHKAN')->id]);
        });

        $this->assertFalse($result['ok'], 'Pencatatan sesudah hibah harus ditolak: '.json_encode($result));
        $this->assertSame(MaintenanceRecordException::REASON_ASSET_LOCKED, $result['exception']['reason']);
        $this->assertSame(0, $this->rowCount('asset_maintenances'));
    }

    /**
     * M67b (varian dengan centang, BUKAN bukti kunci): hibah menonaktifkan jadwal selagi pencatat menunggu; pencatat
     * ditolak `asset_locked`, jadwal tetap nonaktif dan `last_maintained_at` utuh. Penolakan juga datang dari penjaga
     * status di `applyMaintenance`, jadi test ini tidak membuktikan kunci aset.
     */
    public function test_m67b_with_the_checkbox_the_schedule_stays_off_and_untouched(): void
    {
        $asset = $this->makeAsset();
        $workType = $this->workType();
        $this->schedule($asset);

        $result = $this->holdAssetThen($asset, $this->recordJob($asset, $workType, ['update_schedule' => true, 'expected_next_due_at' => '2026-01-10']), function () use ($asset): void {
            DB::table('assets')->where('id', $asset->id)->update(['master_status_id' => $this->statusOf('DIHIBAHKAN')->id]);
            DB::table('asset_maintenance_schedules')->where('asset_id', $asset->id)->update(['is_active' => 0]);
        });

        $this->assertFalse($result['ok'], json_encode($result));
        $this->assertSame(MaintenanceRecordException::REASON_ASSET_LOCKED, $result['exception']['reason']);
        $this->assertSame(0, $this->rowCount('asset_maintenances'));
        $row = $this->scheduleRow($asset);
        $this->assertEquals(0, $row->is_active);
        $this->assertNull($row->last_maintained_at);
        $this->assertSame('2026-01-10', $row->next_due_at);
    }

    /**
     * M68 -- dua pencatat untuk aset yang sama dengan `expected_next_due_at` sama (kirim ganda): tepat satu baris
     * catatan, jadwal maju SEKALI, dan yang kalah mendapat konflik `schedule_changed`. Mutasi: cek tenggat yang
     * diharapkan dibuang dari `applyMaintenance` -> dua baris -> merah.
     */
    public function test_m68_a_double_submit_writes_one_record_and_advances_the_schedule_once(): void
    {
        $asset = $this->makeAsset();
        $workType = $this->workType();
        $this->schedule($asset);
        $job = $this->recordJob($asset, $workType, ['update_schedule' => true, 'expected_next_due_at' => '2026-01-10']);

        $results = $this->raceBehindRowLock('assets', $asset->id, [$job, $job]);

        $this->assertNoDeadlock($results);
        $this->assertSame(1, count(array_filter($results, fn (array $r): bool => $r['ok'])), 'Tepat satu pencatat berhasil: '.json_encode($results));
        $loser = collect($results)->first(fn (array $r): bool => ! $r['ok']);
        $this->assertSame(MaintenanceRecordException::REASON_SCHEDULE_CHANGED, $loser['exception']['reason']);
        $this->assertSame(1, $this->rowCount('asset_maintenances'));
        $row = $this->scheduleRow($asset);
        $this->assertSame('2026-02-10', $row->next_due_at, 'Maju sekali: 10 Jan -> 10 Feb (bukan 10 Mar).');
        $this->assertSame('2026-01-20', $row->last_maintained_at);
    }

    /**
     * M69 (uji asap, TANPA klaim bukti merah) -- pencatat dengan centang pada aset A TANPA jadwal berjalan bersamaan dengan
     * penyimpan jadwal pertama aset B yang belum commit: pencatat harus selesai cepat (ditolak `no_active_schedule`)
     * tanpa 1205/1213 dan jadwal B tetap tersimpan. Ini UJI ASAP, tidak diklaim sebagai bukti merah: bukti terhadap pola
     * `where('asset_id')->lockForUpdate()` (gap lock di UNIQUE `ams_asset_unique`) adalah penjaga statis
     * `MaintenanceLockPatternGuardTest`; bukti perilaku gap lock-nya sendiri ada di M63/M65.
     */
    public function test_m69_smoke_a_recorder_on_an_asset_without_a_schedule_does_not_wait_for_another_assets_first_schedule(): void
    {
        $assetA = $this->makeAsset();
        $assetB = $this->makeAsset();
        $workType = $this->workType();
        $data = ['interval_type' => 'month', 'interval_value' => 3, 'interval_basis' => 'due', 'next_due_at' => '2026-11-30'];

        DB::beginTransaction();

        try {
            app(MaintenanceScheduleEditor::class)->save($assetB, $data, $this->admin);
            $handle = $this->startWorker(...$this->recordJob($assetA, $workType, ['update_schedule' => true, 'expected_next_due_at' => '2026-11-30']));

            try {
                $result = $this->collectWorker($handle, 15);
            } catch (RuntimeException $e) {
                $this->fail('Pencatat aset A tertahan oleh penyimpan jadwal aset B (gap lock di UNIQUE asset_id?): '.$e->getMessage());
            }

            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        $this->assertNoDeadlock([$result]);
        $this->assertFalse($result['ok']);
        $this->assertSame(MaintenanceRecordException::REASON_NO_ACTIVE_SCHEDULE, $result['exception']['reason']);
        $this->assertSame(0, $this->rowCount('asset_maintenances'));
        $this->assertSame(1, $this->rowCount('asset_maintenance_schedules', 'asset_id', $assetB->id));
    }

    /**
     * M70 -- pencatat menunggu kunci aset sementara penyunting mengubah interval jadwal lalu commit: pencatat HARUS
     * memakai interval BARU (interval 3 bulan: 10 Jan -> 10 Apr; interval lama 1 bulan akan memberi 10 Feb).
     * Mutasi (dua bagian): bacaan tanpa kunci DI DALAM transaksi pencatat (di dalam closure `DB::transaction`, sebelum `lockForUpdate` aset; membentuk snapshot) DAN jadwal di
     * `applyMaintenance` dibaca tanpa `lockForUpdate` -> interval lama -> merah.
     */
    public function test_m70_the_recorder_uses_the_interval_committed_while_it_waited(): void
    {
        $asset = $this->makeAsset();
        $workType = $this->workType();
        $this->schedule($asset);

        $result = $this->holdAssetThen($asset, $this->recordJob($asset, $workType, ['update_schedule' => true, 'expected_next_due_at' => '2026-01-10']), function () use ($asset): void {
            app(MaintenanceScheduleEditor::class)->save($asset, [
                'interval_type' => 'month', 'interval_value' => 3, 'interval_basis' => 'due', 'next_due_at' => '2026-01-10',
            ], $this->admin);
        });

        $this->assertTrue($result['ok'], json_encode($result));
        $this->assertSame('2026-04-10', $this->scheduleRow($asset)->next_due_at, 'Interval baru (3 bulan) dipakai, bukan interval lama.');
        $this->assertSame(1, $this->rowCount('asset_maintenances'));
    }

    /**
     * M71 (pola M66b) -- jadwal pertama dibuat penyunting di transaksi yang belum commit selagi pencatat tertahan di
     * kunci aset: sesudah commit pencatat HARUS melihat jadwal itu dan memajukannya. Mutasi: bacaan tanpa kunci
     * (`AssetMaintenanceSchedule::query()->count()`) DI DALAM transaksi pencatat, sebelum kunci aset (di luar transaksi
     * tidak membentuk snapshot transaksi itu, jadi bukan mutasi yang sah) -> jadwal tak terlihat ->
     * `no_active_schedule` -> merah.
     */
    public function test_m71_a_schedule_created_while_the_recorder_waits_is_seen_and_advanced(): void
    {
        $asset = $this->makeAsset();
        $workType = $this->workType();
        $this->assertSame(0, $this->rowCount('asset_maintenance_schedules'), 'Prasyarat: aset tanpa jadwal.');

        $result = $this->holdAssetThen($asset, $this->recordJob($asset, $workType, ['maintenance_date' => '2026-10-01', 'update_schedule' => true, 'expected_next_due_at' => '2026-12-31']), function () use ($asset): void {
            app(MaintenanceScheduleEditor::class)->save($asset, [
                'interval_type' => 'month', 'interval_value' => 6, 'interval_basis' => 'due', 'next_due_at' => '2026-12-31',
            ], $this->admin);
            $this->assertSame(0, $this->extraConnection('mysql_probe')->table('asset_maintenance_schedules')->count(), 'Penyunting belum commit: jadwal belum terlihat sesi lain.');
        });

        $this->assertTrue($result['ok'], 'Pencatat harus melihat jadwal yang baru di-commit: '.json_encode($result));
        $row = $this->scheduleRow($asset);
        $this->assertSame('2026-10-01', $row->last_maintained_at);
        $this->assertSame('2027-06-30', $row->next_due_at, 'Jangkar 31 dijepit: 31 Des + 6 bulan = 30 Jun.');
        $this->assertSame(1, $this->rowCount('asset_maintenances'));
    }

    /**
     * M73 -- `applyMaintenance` menolak dipanggil di luar transaksi (tidak dapat dibuktikan di SQLite: RefreshDatabase
     * selalu membungkus test dalam transaksi). Mutasi: pemeriksaan `transactionLevel` dibuang -> tidak melempar -> merah.
     */
    public function test_m73_apply_maintenance_outside_a_transaction_is_refused(): void
    {
        $asset = $this->makeAsset();
        $this->schedule($asset);
        $this->assertSame(0, DB::transactionLevel(), 'Prasyarat: test MySQL berjalan tanpa transaksi pembungkus.');

        $this->expectException(\LogicException::class);

        app(MaintenanceScheduleEditor::class)->applyMaintenance($asset, '2026-01-20', '2026-01-10', $this->admin);
    }

    /**
     * M74 (opsional) -- Jenis Pekerjaan dinonaktifkan Admin (belum commit) selagi pencatat tertahan: kunci BERSAMA
     * pencatat menunggu penyunting master, lalu melihat nilai terbaru dan menolak `work_type_unavailable`. Mutasi:
     * `sharedLock()` dibuang dari pencarian Jenis Pekerjaan -> membaca aktif dari snapshot, INSERT menunggu kunci FK
     * lalu lolos -> baris tertulis -> merah.
     */
    public function test_m74_a_work_type_deactivated_while_the_recorder_waits_is_refused(): void
    {
        $asset = $this->makeAsset();
        $workType = $this->workType();

        DB::beginTransaction();

        try {
            WorkType::query()->whereKey($workType->id)->lockForUpdate()->firstOrFail()->update(['is_active' => false]);
            $handle = $this->startWorker(...$this->recordJob($asset, $workType));
            $this->waitUntilBlocked(1);
            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        $result = $this->collectWorker($handle);

        $this->assertFalse($result['ok'], json_encode($result));
        $this->assertSame(MaintenanceRecordException::REASON_WORK_TYPE_UNAVAILABLE, $result['exception']['reason']);
        $this->assertSame(0, $this->rowCount('asset_maintenances'));
    }
}
