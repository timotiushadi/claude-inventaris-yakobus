<?php

namespace Tests\Feature\Concurrency;

use App\Enums\InterTenantTransferStatus;
use App\Exceptions\MaintenanceScheduleException;
use App\Models\Asset;
use App\Models\AssetMaintenanceSchedule;
use App\Models\InterTenantTransfer;
use App\Models\Tenant;
use App\Support\Maintenance\MaintenanceScheduleEditor;
use App\Support\Transfers\GrantDocumentFiles;
use App\Support\Transfers\InterTenantGrantor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Tests\Concerns\BuildsConcurrencyWorld;
use Tests\Concerns\RequiresMySqlTestDatabase;
use Tests\Concerns\RunsConcurrentWorker;
use Tests\TestCase;
use Throwable;

/**
 * Checkpoint 6.2d (M64 sampai M66, G-227): BA final hibah menonaktifkan Jadwal Pemeliharaan aset asal
 * di transaksi yang sama (`InterTenantGrantor::closeAtOrigin()` -> `MaintenanceScheduleEditor::deactivateForGrant()`),
 * diuji dari proses PHP terpisah ke MySQL sungguhan. Urutan kunci: aset (X) -> status -> Buku (X) -> [aset ulang]
 * -> jadwal (X lewat kunci utama, id dicari tanpa kunci).
 */
#[Group('mysql')]
class MaintenanceScheduleGrantConcurrencyTest extends TestCase
{
    use BuildsConcurrencyWorld, RequiresMySqlTestDatabase, RunsConcurrentWorker;

    /**
     * Berkas BA yang dibuat test di disk sungguhan (proses anak tidak berbagi Storage::fake).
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

    /**
     * @return array<string, mixed>
     */
    private function scheduleData(array $overrides = []): array
    {
        return ['interval_type' => 'month', 'interval_value' => 6, 'interval_basis' => 'due', 'next_due_at' => '2026-12-31', ...$overrides];
    }

    private function requestedGrant(Asset $asset): InterTenantTransfer
    {
        $target = Tenant::query()->where('code', 'JP')->firstOrFail();

        return app(InterTenantGrantor::class)->request($asset, $target, $this->admin);
    }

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
     * @param  array<string, mixed>  $data
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function saveJob(Asset $asset, array $data): array
    {
        return ['save_maintenance_schedule', [
            'tenant_id' => $this->sy->id,
            'asset_id' => $asset->id,
            'user_id' => $this->admin->id,
            'data' => $data,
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

    private function scheduleRow(Asset $asset): object
    {
        return DB::table('asset_maintenance_schedules')->where('asset_id', $asset->id)->first();
    }

    /**
     * M64a -- BA final lebih dulu, simpan jadwal (mengaktifkan, mengubah interval) menyusul: keduanya menunggu
     * kunci aset yang sama; hibah menang, simpan ditolak `asset_locked`, jadwal tetap nonaktif dengan interval lama.
     */
    public function test_m64a_a_save_queued_behind_the_closing_grant_is_refused_and_the_schedule_stays_off(): void
    {
        $asset = $this->makeAsset();
        $schedule = AssetMaintenanceSchedule::factory()->create(['asset_id' => $asset->id]);
        $this->assertTrue($schedule->fresh()->is_active, 'Prasyarat: jadwal aktif.');
        $grant = $this->requestedGrant($asset);

        $results = $this->raceBehindRowLock('assets', $asset->id, [
            $this->closeJob($grant),
            $this->saveJob($asset, $this->scheduleData(['is_active' => true])),
        ]);

        $this->assertNoDeadlock($results);
        $this->assertTrue($results[0]['ok'], 'Hibah harus berhasil: '.json_encode($results[0]));
        $this->assertFalse($results[1]['ok'], 'Simpan sesudah hibah harus ditolak: '.json_encode($results[1]));
        $this->assertSame(MaintenanceScheduleException::REASON_ASSET_LOCKED, $results[1]['exception']['reason']);
        $row = $this->scheduleRow($asset);
        $this->assertEquals(0, $row->is_active);
        $this->assertSame(3, (int) $row->interval_value, 'Interval lama utuh: simpan yang ditolak tidak menulis.');
        $this->assertSame(InterTenantTransferStatus::DitutupDiAsal->value, DB::table('inter_tenant_transfers')->where('id', $grant->id)->value('status'));
    }

    /**
     * M64b -- urutan terbalik: simpan lebih dulu (interval baru, aktif), hibah menyusul: keduanya berhasil dan
     * jadwal berakhir nonaktif dengan interval baru.
     */
    public function test_m64b_a_save_ahead_of_the_closing_grant_succeeds_and_the_grant_still_switches_it_off(): void
    {
        $asset = $this->makeAsset();
        $schedule = AssetMaintenanceSchedule::factory()->create(['asset_id' => $asset->id]);
        $this->assertTrue($schedule->fresh()->is_active, 'Prasyarat: jadwal aktif.');
        $grant = $this->requestedGrant($asset);

        $results = $this->raceBehindRowLock('assets', $asset->id, [
            $this->saveJob($asset, $this->scheduleData(['is_active' => true])),
            $this->closeJob($grant),
        ]);

        $this->assertNoDeadlock($results);
        $this->assertTrue($results[0]['ok'], 'Simpan harus berhasil: '.json_encode($results[0]));
        $this->assertTrue($results[1]['ok'], 'Hibah harus berhasil: '.json_encode($results[1]));
        $row = $this->scheduleRow($asset);
        $this->assertEquals(0, $row->is_active);
        $this->assertSame(6, (int) $row->interval_value, 'Interval baru dari simpan yang menang lebih dulu.');
    }

    /**
     * M65 -- penonaktifan untuk aset TANPA jadwal tidak memasang gap lock di UNIQUE `ams_asset_unique` (pola M63):
     * induk menjalankan `closeAtOrigin` aset X di transaksi luar TANPA commit; anak membuat jadwal pertama untuk
     * aset Y dan HARUS selesai tanpa menunggu induk.
     */
    public function test_m65_closing_a_grant_for_an_asset_without_a_schedule_does_not_block_another_assets_first_schedule(): void
    {
        $assetX = $this->makeAsset();
        $assetY = $this->makeAsset();
        $grant = $this->requestedGrant($assetX);
        $path = $this->documentFor($grant);
        $this->assertSame(0, $this->rowCount('asset_maintenance_schedules'), 'Prasyarat: tabel jadwal kosong.');

        DB::beginTransaction();

        try {
            app(InterTenantGrantor::class)->closeAtOrigin($grant, 'BA/65', $path, $this->admin);

            // Prasyarat: baris aset Y tidak dikunci induk (kalau terkunci, anak tertahan karena sebab lain).
            $probe = $this->extraConnection('mysql_probe');
            $probe->beginTransaction();

            try {
                $this->assertCount(1, $probe->select('select id from assets where id = ? for update nowait', [$assetY->id]), 'Baris aset Y harus bebas kunci.');
            } finally {
                $probe->rollBack();
            }

            $handle = $this->startWorker(...$this->saveJob($assetY, $this->scheduleData()));

            try {
                $result = $this->collectWorker($handle, 15);
            } catch (RuntimeException $e) {
                $this->fail('Anak untuk aset Y tertahan oleh closeAtOrigin aset X tanpa jadwal (gap lock di UNIQUE asset_id?): '.$e->getMessage());
            }
        } finally {
            DB::rollBack();
        }

        $this->assertTrue($result['ok'], 'Anak harus selesai tanpa menunggu atau deadlock: '.json_encode($result));
        $this->assertSame(1, $this->rowCount('asset_maintenance_schedules'));
        $this->assertSame(1, $this->rowCount('asset_maintenance_schedules', 'asset_id', $assetY->id));
        $this->assertSame(InterTenantTransferStatus::Diajukan->value, DB::table('inter_tenant_transfers')->where('id', $grant->id)->value('status'), 'Induk di-rollback.');
    }

    /**
     * M66a -- aset TANPA jadwal: BA final lebih dulu, pembuatan jadwal pertama menyusul di antrean kunci aset:
     * pembuatan ditolak `asset_locked` dan tidak ada baris jadwal.
     *
     * PENJAGA REGRESI G-226, bukan bukti 6.2d: penolakan datang dari `MaintenanceScheduleEditor::save()` (aset
     * milik proses), bukan dari `deactivateForGrant()` (aset tanpa jadwal tidak ditulis apa pun). Mutasi yang
     * dipakai: buang kunci aset di `save()` (atau cabang `isOwnedByProcess`) -> test merah.
     */
    public function test_m66a_creating_the_first_schedule_behind_a_closing_grant_is_refused(): void
    {
        $asset = $this->makeAsset();
        $grant = $this->requestedGrant($asset);
        $this->assertSame(0, $this->rowCount('asset_maintenance_schedules'), 'Prasyarat: aset tanpa jadwal.');

        $results = $this->raceBehindRowLock('assets', $asset->id, [
            $this->closeJob($grant),
            $this->saveJob($asset, $this->scheduleData()),
        ]);

        $this->assertNoDeadlock($results);
        $this->assertTrue($results[0]['ok'], 'Hibah harus berhasil: '.json_encode($results[0]));
        $this->assertFalse($results[1]['ok'], 'Pembuatan sesudah hibah harus ditolak: '.json_encode($results[1]));
        $this->assertSame(MaintenanceScheduleException::REASON_ASSET_LOCKED, $results[1]['exception']['reason']);
        $this->assertSame(0, $this->rowCount('asset_maintenance_schedules'));
    }

    /**
     * M66b -- jadwal pertama dibuat induk di transaksi yang belum commit, sementara anak `grant_close` sudah tertahan
     * di kunci aset: sesudah commit anak harus MELIHAT jadwal itu dan menonaktifkannya. Hanya benar bila pembacaan
     * tanpa kunci id jadwal terjadi sesudah kunci aset diperoleh (snapshot InnoDB dibentuk pada bacaan tanpa kunci
     * pertama); bacaan tanpa kunci apa pun sebelum kunci aset membuat jadwal tak terlihat dan tetap aktif.
     */
    public function test_m66b_a_schedule_created_while_the_grant_waits_is_seen_and_switched_off(): void
    {
        $asset = $this->makeAsset();
        $grant = $this->requestedGrant($asset);
        $this->assertSame(0, $this->rowCount('asset_maintenance_schedules'), 'Prasyarat: aset tanpa jadwal.');
        $job = $this->closeJob($grant);

        DB::beginTransaction();

        try {
            Asset::query()->lockForUpdate()->findOrFail($asset->id);
            app(MaintenanceScheduleEditor::class)->save($asset, $this->scheduleData(), $this->admin);
            $handle = $this->startWorker(...$job);
            $this->waitUntilBlocked(1);
            $this->assertSame(0, $this->extraConnection('mysql_probe')->table('asset_maintenance_schedules')->count(), 'Induk belum commit: jadwal belum terlihat oleh sesi lain.');
            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        $result = $this->collectWorker($handle);

        $this->assertTrue($result['ok'], 'Hibah harus berhasil: '.json_encode($result));
        $row = $this->scheduleRow($asset);
        $this->assertNotNull($row, 'Jadwal dari induk ter-commit.');
        $this->assertEquals(0, $row->is_active, 'Anak harus melihat jadwal yang baru di-commit lalu menonaktifkannya.');
        $this->assertSame(InterTenantTransferStatus::DitutupDiAsal->value, DB::table('inter_tenant_transfers')->where('id', $grant->id)->value('status'));
    }
}
