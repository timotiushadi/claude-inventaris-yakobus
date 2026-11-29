<?php

namespace Tests\Feature\PurchaseOrders;

use App\Enums\IntervalBasis;
use App\Enums\IntervalType;
use App\Enums\PurchaseOrderStatus;
use App\Enums\VendorWorkPhotoKind;
use App\Models\Asset;
use App\Models\AssetMaintenanceSchedule;
use App\Models\Partner;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Models\VendorWorkPhoto;
use App\Models\WorkType;
use App\Support\Assets\FiscalCalendar;
use App\Support\PurchaseOrders\PurchaseOrderFiles;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use App\Support\PurchaseOrders\PurchaseOrderWriter;
use App\Support\VendorWork\VendorWorkRecorder;
use App\Support\WorkSessions\WorkSessionManager;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\BuildsConcurrencyWorld;
use Tests\Concerns\RequiresMySqlTestDatabase;
use Tests\Concerns\RunsConcurrentWorker;
use Tests\Support\PurchaseOrderLifecycleProbe;
use Tests\TestCase;

/**
 * Checkpoint 6.11e, M160 sampai M163: Ditutup dengan "Perbarui jadwal aset PO ini" dari proses PHP terpisah ke MySQL sungguhan.
 * Pola M110/M149: penahan mengunci satu baris, proses anak dimulai satu per satu dan ditunggu sampai BENAR-BENAR tertahan.
 *  - M160: lawan `MaintenanceScheduleEditor::save()` jadwal aset yang sama, dua urutan;
 *  - M161: Ditutup ditahan SESUDAH memegang kunci jadwal; pembuat jadwal aset LAIN tidak tertahan (tanpa gap lock);
 *  - M162: lawan `MaintenanceRecorder::record()` dengan kotak jadwal, dua urutan;
 *  - M163: dua `closeWithUpload` bercentang serentak.
 * Jadwal harian interval 30 berbasis tenggat; "maju tepat sekali" = tenggat lama + 30 hari dan pemeliharaan terakhir = hari ini.
 *
 * BATAS JUJUR: antrean kunci InnoDB tidak dijamin FIFO antar proses; tiap test dijalankan 5x berturut-turut.
 */
#[Group('mysql')]
class PurchaseOrderClosingScheduleConcurrencyMySqlTest extends TestCase
{
    use BuildsConcurrencyWorld, RequiresMySqlTestDatabase, RunsConcurrentWorker;

    private Partner $vendor;

    private ?Asset $base = null;

    /** @var list<PurchaseOrder> */
    private array $createdOrders = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->vendor = Partner::factory()->create(['role' => Partner::ROLE_VENDOR, 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        $disk = Storage::disk(PurchaseOrderFiles::disk());

        foreach ($this->createdOrders as $order) {
            $disk->deleteDirectory("purchase-orders/{$order->tenant_id}/{$order->id}");
        }

        parent::tearDown();
    }

    private function today(): CarbonImmutable
    {
        return CarbonImmutable::parse(FiscalCalendar::today()->toDateString());
    }

    private function oldDue(): string
    {
        return $this->today()->addDays(12)->toDateString();
    }

    private function advancedDue(): string
    {
        return $this->today()->addDays(42)->toDateString();
    }

    private function oldLast(): string
    {
        return $this->today()->subDays(18)->toDateString();
    }

    private function asset(): Asset
    {
        $this->base ??= $this->makeAsset();

        return Asset::factory()->create([
            'tenant_id' => $this->sy->id,
            'master_category_id' => $this->base->master_category_id,
            'master_item_id' => $this->base->master_item_id,
            'location_id' => $this->base->location_id,
            'division_id' => $this->base->division_id,
            'master_status_id' => $this->base->master_status_id,
        ]);
    }

    private function schedule(Asset $asset): AssetMaintenanceSchedule
    {
        return AssetMaintenanceSchedule::factory()->create([
            'asset_id' => $asset->id,
            'interval_type' => IntervalType::Day,
            'interval_value' => 30,
            'interval_basis' => IntervalBasis::DueDate,
            'anchor_day' => null,
            'last_maintained_at' => $this->oldLast(),
            'next_due_at' => $this->oldDue(),
        ]);
    }

    /**
     * PO Selesai sungguhan (kerja vendor hari ini lewat penulis resmi) dengan Draft Konfirmasi terbit.
     *
     * @param  list<Asset>  $assets
     */
    private function selesai(array $assets): PurchaseOrder
    {
        $draft = app(PurchaseOrderWriter::class)->create([
            'po_type' => 'rutin',
            'mitra_id' => $this->vendor->id,
            'subject' => 'Perihal uji PO',
            'items' => array_map(fn (Asset $asset): array => ['asset_id' => $asset->id, 'unit_price' => '1000.00', 'quantity' => 1], $assets),
        ], null, $this->admin);
        $order = app(PurchaseOrderLifecycleProbe::class)->move($draft, PurchaseOrderStatus::Terbit, $this->admin);
        $now = CarbonImmutable::now('UTC');
        $session = app(WorkSessionManager::class)->open($order, 'SPK/UJI', null, $this->admin, $now)->session;
        $hash = (string) DB::table('work_sessions')->where('id', $session->id)->value('token_hash');
        $recorder = app(VendorWorkRecorder::class);

        foreach ($assets as $asset) {
            $work = $recorder->start($session->id, $hash, $asset->asset_number, $now);

            foreach ([VendorWorkPhotoKind::Before, VendorWorkPhotoKind::After] as $kind) {
                VendorWorkPhoto::factory()->create(['vendor_work_item_id' => $work->id, 'kind' => $kind]);
            }

            $recorder->finish($session->id, $hash, $asset->asset_number, [], $now);
        }

        app(WorkSessionManager::class)->submit($session, $hash, $now);
        $lifecycle = app(PurchaseOrderLifecycle::class);
        $order = $lifecycle->complete(PurchaseOrder::query()->findOrFail($order->id), $this->revisionOf($order), $this->admin);
        $order = $lifecycle->issueConfirmation($order, $order->revision, $this->admin, 'Budi Santoso');
        $this->createdOrders[] = $order;

        return $order;
    }

    private function revisionOf(PurchaseOrder $order): int
    {
        return (int) DB::table('purchase_orders')->where('id', $order->id)->value('revision');
    }

    private function statusOfOrder(PurchaseOrder $order): string
    {
        return (string) DB::table('purchase_orders')->where('id', $order->id)->value('status');
    }

    /**
     * @return array{0: string|null, 1: string|null}
     */
    private function dates(Asset $asset): array
    {
        $row = DB::table('asset_maintenance_schedules')->where('asset_id', $asset->id)->first();

        return [$row->last_maintained_at, $row->next_due_at];
    }

    /**
     * @param  array<string, string>  $expected
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function closeJob(PurchaseOrder $order, array $expected): array
    {
        $path = app(PurchaseOrderFiles::class)->storeConfirmation(UploadedFile::fake()->create('konfirmasi.pdf', 10, 'application/pdf'), $order->tenant_id, $order->id);

        return ['po_close', ['tenant_id' => $this->sy->id, 'po_id' => $order->id, 'user_id' => $this->admin->id, 'path' => $path, 'expected_revision' => $this->revisionOf($order), 'expected_schedules' => $expected]];
    }

    /**
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function saveJob(Asset $asset, string $nextDue, ?User $by = null): array
    {
        return ['save_maintenance_schedule', ['tenant_id' => $this->sy->id, 'asset_id' => $asset->id, 'user_id' => ($by ?? $this->admin)->id, 'data' => [
            'interval_type' => 'day', 'interval_value' => 30, 'interval_basis' => 'due', 'next_due_at' => $nextDue,
        ]]];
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

    public function test_m160_closing_against_saving_the_same_schedule_in_both_queue_orders(): void
    {
        foreach ([['save', 'close'], ['close', 'save']] as $queue) {
            $asset = $this->asset();
            $this->schedule($asset);
            $order = $this->selesai([$asset]);
            $saved = $this->today()->addDays(17)->toDateString();
            $jobs = array_map(fn (string $kind): array => $kind === 'save' ? $this->saveJob($asset, $saved) : $this->closeJob($order, [$asset->id => $this->oldDue()]), $queue);

            $results = $this->raceBehindRowLock('assets', $asset->id, $jobs);

            $this->assertNoDeadlock($results);
            $json = implode('>', $queue).' '.json_encode($results);

            if ($queue[0] === 'save') {
                $this->assertSame([true, false], [$results[0]['ok'], $results[1]['ok']], $json);
                $this->assertSame('schedule_changed', $results[1]['exception']['reason'], $json);
                $this->assertSame('selesai', $this->statusOfOrder($order), $json);
                $this->assertSame([$this->oldLast(), $saved], $this->dates($asset), $json);
            } else {
                $this->assertSame([true, true], [$results[0]['ok'], $results[1]['ok']], $json);
                $this->assertSame('ditutup', $this->statusOfOrder($order), $json);
                // Maju sekali (pemeliharaan terakhir = hari ini), lalu tenggatnya ditimpa simpan yang antre.
                $this->assertSame([$this->today()->toDateString(), $saved], $this->dates($asset), $json);
            }
        }
    }

    public function test_m161_closing_does_not_block_a_new_schedule_for_another_asset(): void
    {
        // Dibuat berurutan supaya id aset lain berada DI ANTARA id kedua aset PO (celah yang akan dikunci gap lock).
        $a1 = $this->asset();
        $other = $this->asset();
        $a2 = $this->asset();
        $this->schedule($a1);
        $this->schedule($a2);
        $order = $this->selesai([$a1, $a2]);
        $second = User::factory()->create();

        // Penahan mengunci baris pengguna penutup: tulisan jadwal pertama (`updated_by`, kunci asing) tertahan SESUDAH kunci jadwal.
        $holder = $this->extraConnection('mysql_holder');
        $holder->beginTransaction();
        $holder->table('users')->where('id', $this->admin->id)->lockForUpdate()->get();

        try {
            $close = $this->startWorker(...$this->closeJob($order, [$a1->id => $this->oldDue(), $a2->id => $this->oldDue()]));
            $this->waitUntilBlocked(1);
            $save = $this->startWorker(...$this->saveJob($other, $this->today()->addDays(5)->toDateString(), $second));
            $saveResult = $this->collectWorker($save, 20);
        } finally {
            $holder->commit();
        }

        $closeResult = $this->collectWorker($close);

        $this->assertTrue($saveResult['ok'], 'Pembuat jadwal aset lain tidak boleh tertahan: '.json_encode($saveResult));
        $this->assertTrue($closeResult['ok'], json_encode($closeResult));
        $this->assertSame('ditutup', $this->statusOfOrder($order));
        $this->assertSame([$this->today()->toDateString(), $this->advancedDue()], $this->dates($a1));
        $this->assertSame([$this->today()->toDateString(), $this->advancedDue()], $this->dates($a2));
        $this->assertSame(1, DB::table('asset_maintenance_schedules')->where('asset_id', $other->id)->count());
    }

    public function test_m162_closing_against_recording_maintenance_in_both_queue_orders(): void
    {
        $workType = null;

        foreach ([['record', 'close'], ['close', 'record']] as $queue) {
            $asset = $this->asset();
            $this->schedule($asset);
            $order = $this->selesai([$asset]);
            $workType ??= WorkType::factory()->create(['tenant_id' => $this->sy->id]);
            $record = ['record_maintenance', ['tenant_id' => $this->sy->id, 'asset_id' => $asset->id, 'user_id' => $this->admin->id, 'data' => [
                'maintenance_date' => $this->today()->toDateString(), 'master_work_type_id' => $workType->id, 'update_schedule' => true, 'expected_next_due_at' => $this->oldDue(),
            ]]];
            $jobs = array_map(fn (string $kind): array => $kind === 'record' ? $record : $this->closeJob($order, [$asset->id => $this->oldDue()]), $queue);

            $results = $this->raceBehindRowLock('assets', $asset->id, $jobs);

            $this->assertNoDeadlock($results);
            $json = implode('>', $queue).' '.json_encode($results);
            $recorded = $results[array_search('record', $queue, true)];
            $closed = $results[array_search('close', $queue, true)];

            $this->assertTrue($closed['ok'], $json);
            $this->assertFalse($recorded['ok'], $json);
            // Pencatat dulu: aset masih dalam PO aktif. Ditutup dulu: jadwal yang dilihat pencatat sudah basi.
            $this->assertSame($queue[0] === 'record' ? 'in_active_purchase_order' : 'schedule_changed', $recorded['exception']['reason'], $json);
            $this->assertSame(0, DB::table('asset_maintenances')->where('asset_id', $asset->id)->count(), $json);
            $this->assertSame('ditutup', $this->statusOfOrder($order), $json);
            $this->assertSame([$this->today()->toDateString(), $this->advancedDue()], $this->dates($asset), 'Maju tepat sekali: '.$json);
        }
    }

    public function test_m163_two_concurrent_ticked_closes_advance_once_and_keep_one_file(): void
    {
        $asset = $this->asset();
        $this->schedule($asset);
        $order = $this->selesai([$asset]);
        $job = ['po_close_upload', ['tenant_id' => $this->sy->id, 'po_id' => $order->id, 'user_id' => $this->admin->id, 'expected_revision' => $this->revisionOf($order), 'expected_schedules' => [$asset->id => $this->oldDue()]]];

        $results = $this->raceBehindRowLock('assets', $asset->id, [$job, $job]);

        $this->assertNoDeadlock($results);
        $json = json_encode($results);
        $oks = array_map(fn (array $result): bool => $result['ok'], $results);
        $this->assertCount(1, array_filter($oks), $json);
        $loser = $results[array_search(false, $oks, true)];
        $this->assertSame('stale_revision', $loser['exception']['reason'], $json);
        $this->assertSame('ditutup', $this->statusOfOrder($order), $json);
        $this->assertSame([$this->today()->toDateString(), $this->advancedDue()], $this->dates($asset), $json);
        $path = (string) DB::table('purchase_orders')->where('id', $order->id)->value('confirmation_scan_path');
        $this->assertSame([$path], Storage::disk(PurchaseOrderFiles::disk())->allFiles("purchase-orders/{$order->tenant_id}/{$order->id}"), $json);
    }
}
