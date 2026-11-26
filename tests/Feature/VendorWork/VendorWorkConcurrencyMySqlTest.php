<?php

namespace Tests\Feature\VendorWork;

use App\Enums\PurchaseOrderStatus;
use App\Enums\VendorWorkPhotoKind;
use App\Exceptions\PurchaseOrderException;
use App\Models\Asset;
use App\Models\Partner;
use App\Models\PurchaseOrder;
use App\Models\WorkSession;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use App\Support\PurchaseOrders\PurchaseOrderWriter;
use App\Support\VendorWork\VendorWorkRecorder;
use App\Support\WorkSessions\WorkSessionManager;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\BuildsConcurrencyWorld;
use Tests\Concerns\RequiresMySqlTestDatabase;
use Tests\Concerns\RunsConcurrentWorker;
use Tests\Support\PurchaseOrderLifecycleProbe;
use Tests\TestCase;

/**
 * Checkpoint 6.8a, M116 sampai M126 -- tulisan vendor (`VendorWorkRecorder`, `WorkSessionManager::submit()`) dari proses PHP
 * terpisah ke MySQL sungguhan (ADR-0013 butir 18, G-325). Pola uji sama dengan M107-M115: penahan mengunci satu baris, proses anak
 * dimulai satu per satu dan ditunggu sampai BENAR-BENAR tertahan (`INNODB_TRX`), lalu penahan commit. Token TIDAK pernah
 * dikembalikan proses anak (hanya id). Foto ditulis ke disk privat NYATA (`local`) di bawah `vendor-work/{tenant uji}` karena proses
 * anak tidak berbagi `Storage::fake`; direktori itu dibersihkan di setUp/tearDown.
 *
 * BATAS JUJUR: antrean kunci InnoDB tidak dijamin FIFO antar proses; tiap test balapan dijalankan 5x berturut-turut. SQLite tidak
 * membuktikan urutan kunci; hanya test ini.
 */
#[Group('mysql')]
class VendorWorkConcurrencyMySqlTest extends TestCase
{
    use BuildsConcurrencyWorld, RequiresMySqlTestDatabase, RunsConcurrentWorker;

    private Partner $vendor;

    private ?Asset $base = null;

    private string $jpeg = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->vendor = Partner::factory()->create(['role' => Partner::ROLE_VENDOR, 'is_active' => true]);
        $this->jpeg = $this->makeJpeg();
        $this->cleanFiles();
    }

    protected function tearDown(): void
    {
        $this->cleanFiles();
        @unlink($this->jpeg);

        parent::tearDown();
    }

    private function makeJpeg(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'vwj');
        $image = imagecreatetruecolor(40, 20);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 20, 120, 200));
        imagejpeg($image, $path);

        return $path;
    }

    private function cleanFiles(): void
    {
        if (isset($this->sy)) {
            Storage::disk('local')->deleteDirectory('vendor-work/'.$this->sy->id);
        }
    }

    private function storedFiles(): int
    {
        return count(Storage::disk('local')->allFiles('vendor-work/'.$this->sy->id));
    }

    private function probe(): PurchaseOrderLifecycleProbe
    {
        return app(PurchaseOrderLifecycleProbe::class);
    }

    private function manager(): WorkSessionManager
    {
        return app(WorkSessionManager::class);
    }

    private function recorder(): VendorWorkRecorder
    {
        return app(VendorWorkRecorder::class);
    }

    private function now(): CarbonImmutable
    {
        return CarbonImmutable::now('UTC');
    }

    /**
     * PO Terbit sungguhan dengan `$count` aset, dan satu sesi terbuka lewat penulis resmi.
     *
     * @return array{order: PurchaseOrder, session: WorkSession, assets: list<string>} nomor aset
     */
    private function world(int $count = 2): array
    {
        $this->base ??= $this->makeAsset();
        $assets = [];

        for ($i = 0; $i < $count; $i++) {
            $assets[] = Asset::factory()->create([
                'tenant_id' => $this->sy->id,
                'master_category_id' => $this->base->master_category_id,
                'master_item_id' => $this->base->master_item_id,
                'location_id' => $this->base->location_id,
                'division_id' => $this->base->division_id,
                'master_status_id' => $this->base->master_status_id,
            ]);
        }

        $draft = app(PurchaseOrderWriter::class)->create([
            'po_type' => 'rutin',
            'mitra_id' => $this->vendor->id,
            'subject' => 'Perihal uji PO',
            'items' => array_map(fn (Asset $asset): array => ['asset_id' => $asset->id, 'unit_price' => '1000.00', 'quantity' => 1], $assets),
        ], null, $this->admin);
        $order = $this->probe()->move($draft, PurchaseOrderStatus::Terbit, $this->admin);
        $session = $this->manager()->open($order, 'SPK/UJI', null, $this->admin, $this->now())->session;

        return ['order' => $order, 'session' => $session, 'assets' => array_map(fn (Asset $asset): string => $asset->asset_number, $assets)];
    }

    private function hash(WorkSession $session): string
    {
        return (string) DB::table('work_sessions')->where('id', $session->id)->value('token_hash');
    }

    private function parentStart(WorkSession $session, string $asset): void
    {
        $this->recorder()->start($session->id, $this->hash($session), $asset, $this->now());
    }

    private function parentPhoto(WorkSession $session, string $asset, VendorWorkPhotoKind $kind): void
    {
        $this->recorder()->addPhoto($session->id, $this->hash($session), $asset, $kind, new UploadedFile($this->jpeg, 'foto.jpg', 'image/jpeg', null, true), $this->now());
    }

    private function parentFinish(WorkSession $session, string $asset): void
    {
        $this->recorder()->finish($session->id, $this->hash($session), $asset, [], $this->now());
    }

    /**
     * Mulai + foto sebelum + foto sesudah (belum Selesai).
     */
    private function ready(WorkSession $session, string $asset): void
    {
        $this->parentStart($session, $asset);
        $this->parentPhoto($session, $asset, VendorWorkPhotoKind::Before);
        $this->parentPhoto($session, $asset, VendorWorkPhotoKind::After);
    }

    private function complete(WorkSession $session, string $asset): void
    {
        $this->ready($session, $asset);
        $this->parentFinish($session, $asset);
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function startJob(WorkSession $session, string $asset, ?string $hash = null): array
    {
        return ['vendor_work_start', ['tenant_id' => $this->sy->id, 'session_id' => $session->id, 'hash' => $hash ?? $this->hash($session), 'asset_number' => $asset]];
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function photoJob(WorkSession $session, string $asset, string $kind): array
    {
        return ['vendor_work_photo', ['tenant_id' => $this->sy->id, 'session_id' => $session->id, 'hash' => $this->hash($session), 'asset_number' => $asset, 'kind' => $kind, 'file' => $this->jpeg]];
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function finishJob(WorkSession $session, string $asset, ?string $hash = null): array
    {
        return ['vendor_work_finish', ['tenant_id' => $this->sy->id, 'session_id' => $session->id, 'hash' => $hash ?? $this->hash($session), 'asset_number' => $asset, 'data' => []]];
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function submitJob(WorkSession $session): array
    {
        return ['vendor_work_submit', ['tenant_id' => $this->sy->id, 'session_id' => $session->id, 'hash' => $this->hash($session)]];
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function cancelJob(PurchaseOrder $order): array
    {
        $revision = (int) DB::table('purchase_orders')->where('id', $order->id)->value('revision');

        return ['po_cancel', ['tenant_id' => $this->sy->id, 'po_id' => $order->id, 'user_id' => $this->admin->id, 'reason' => 'uji konkurensi', 'expected_revision' => $revision]];
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function closeJob(WorkSession $session): array
    {
        return ['work_session_close', ['tenant_id' => $this->sy->id, 'session_id' => $session->id, 'user_id' => $this->admin->id]];
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function reissueJob(WorkSession $session): array
    {
        return ['work_session_reissue', ['tenant_id' => $this->sy->id, 'session_id' => $session->id, 'user_id' => $this->admin->id]];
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

    private function reasonOf(array $result): ?string
    {
        return $result['exception']['reason'] ?? null;
    }

    private function sessionRow(WorkSession $session): object
    {
        return DB::table('work_sessions')->where('id', $session->id)->first();
    }

    private function orderRow(PurchaseOrder $order): object
    {
        return DB::table('purchase_orders')->where('id', $order->id)->first();
    }

    private function itemRow(string $asset): ?object
    {
        return DB::table('vendor_work_items')->join('assets', 'assets.id', '=', 'vendor_work_items.asset_id')->where('assets.asset_number', $asset)->select('vendor_work_items.*')->first();
    }

    private function photosOf(PurchaseOrder $order): int
    {
        return DB::table('vendor_work_photos')->join('vendor_work_items', 'vendor_work_items.id', '=', 'vendor_work_photos.vendor_work_item_id')
            ->where('vendor_work_items.purchase_order_id', $order->id)->count();
    }

    private function inProgressEvents(PurchaseOrder $order): int
    {
        return DB::table('purchase_order_status_events')->where('purchase_order_id', $order->id)->where('to_status', 'dalam_pengerjaan')->count();
    }

    /**
     * INVARIAN: slot terisi <=> sesi belum tertutup, dan tidak ada slot terisi pada PO Dibatalkan.
     */
    private function assertSlotInvariant(): void
    {
        $this->assertSame(0, DB::table('work_sessions as s')->join('purchase_orders as p', 'p.id', '=', 's.purchase_order_id')
            ->where('p.status', 'dibatalkan')->whereNotNull('s.open_purchase_order_id')->count());
        $this->assertSame(0, DB::table('work_sessions')->whereNull('closed_at')->whereNull('open_purchase_order_id')->count());
        $this->assertSame(0, DB::table('work_sessions')->whereNotNull('closed_at')->whereNotNull('open_purchase_order_id')->count());
    }

    /**
     * M116 (ganti M111): Mulai (penulis SUNGGUHAN) lawan Batal PO, dua urutan, dua skenario. (i) PO Terbit, Mulai pertama: Mulai dulu
     * menaikkan revisi sehingga Batal `stale_revision` (sesi tetap terbuka); Batal dulu menutup sesi `po_dibatalkan` sehingga Mulai
     * `session_ended` (nol baris). (ii) PO sudah Dalam Pengerjaan (revisi Batal dibaca SESUDAH Mulai aset 1): Mulai dulu -> kedua
     * sukses, lalu `po_dibatalkan`; Batal dulu -> Mulai `session_ended`. Tanpa 1213. Mutasi: kunci sesi + `recordFirstWork` dipindah
     * SEBELUM kunci aset -> 1213 pada urutan Batal-dulu (bukti pengganti sah G-314).
     */
    public function test_m116_the_vendor_start_against_cancel_in_both_queue_orders_and_both_scenarios(): void
    {
        foreach ([false, true] as $alreadyInProgress) {
            foreach ([['start', 'cancel'], ['cancel', 'start']] as $queue) {
                ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->world(2);

                if ($alreadyInProgress) {
                    $this->parentStart($session, $assets[0]);
                }

                $target = $alreadyInProgress ? $assets[1] : $assets[0];
                $revisionBefore = (int) $this->orderRow($order)->revision;
                $jobs = array_map(fn (string $kind): array => $kind === 'start' ? $this->startJob($session, $target) : $this->cancelJob($order), $queue);
                $label = ($alreadyInProgress ? '(ii)' : '(i)').' '.implode('>', $queue);

                $results = $this->raceBehindRowLock('purchase_orders', $order->id, $jobs);

                $this->assertNoDeadlock($results);
                $json = $label.' '.json_encode($results);
                $row = $this->sessionRow($session);

                if (! $alreadyInProgress && $queue[0] === 'start') {
                    $this->assertSame([true, false], [$results[0]['ok'], $results[1]['ok']], $json);
                    $this->assertSame('stale_revision', $this->reasonOf($results[1]), $json);
                    $this->assertNull($row->closed_at, 'Sesi tetap terbuka.');
                    $this->assertSame('dalam_pengerjaan', $this->orderRow($order)->status);
                    $this->assertSame($revisionBefore + 1, (int) $this->orderRow($order)->revision);
                    $this->assertSame(1, DB::table('vendor_work_items')->where('purchase_order_id', $order->id)->count());
                    $this->assertNotNull($row->first_work_at);
                    $events = DB::table('purchase_order_status_events')->where('purchase_order_id', $order->id)->where('to_status', 'dalam_pengerjaan')->get();
                    $this->assertCount(1, $events);
                    $this->assertNull($events->first()->actor_user_id);
                    $this->assertSame($session->id, $events->first()->work_session_id);
                } elseif (! $alreadyInProgress) {
                    $this->assertSame([true, false], [$results[0]['ok'], $results[1]['ok']], $json);
                    $this->assertSame('session_ended', $this->reasonOf($results[1]), $json);
                    $this->assertSame(0, DB::table('vendor_work_items')->where('purchase_order_id', $order->id)->count());
                    $this->assertNull($row->first_work_at);
                    $this->assertSame('po_dibatalkan', $row->closed_reason);
                    $this->assertSame('dibatalkan', $this->orderRow($order)->status);
                } elseif ($queue[0] === 'start') {
                    $this->assertSame([true, true], [$results[0]['ok'], $results[1]['ok']], $json);
                    $this->assertSame(2, DB::table('vendor_work_items')->where('purchase_order_id', $order->id)->count());
                    $this->assertSame('po_dibatalkan', $row->closed_reason);
                    $this->assertSame('dibatalkan', $this->orderRow($order)->status);
                } else {
                    $this->assertSame([true, false], [$results[0]['ok'], $results[1]['ok']], $json);
                    $this->assertSame('session_ended', $this->reasonOf($results[1]), $json);
                    $this->assertSame(1, DB::table('vendor_work_items')->where('purchase_order_id', $order->id)->count());
                    $this->assertSame('po_dibatalkan', $row->closed_reason);
                }

                $this->assertSlotInvariant();
            }
        }
    }

    /**
     * M117: dua perangkat (satu sesi) Mulai aset BERBEDA pada PO Terbit: keduanya sukses, TEPAT satu event Terbit -> Dalam Pengerjaan,
     * revisi naik sekali. Mutasi: "Mulai pertama" diputuskan dari bacaan status di luar transaksi -> yang kedua `transition_not_allowed`.
     */
    public function test_m117_two_devices_starting_different_assets_on_an_issued_order_write_one_transition(): void
    {
        ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->world(2);
        $revisionBefore = (int) $this->orderRow($order)->revision;

        $results = $this->raceBehindRowLock('purchase_orders', $order->id, [$this->startJob($session, $assets[0]), $this->startJob($session, $assets[1])]);

        $this->assertNoDeadlock($results);
        $this->assertSame([true, true], [$results[0]['ok'], $results[1]['ok']], json_encode($results));
        $this->assertSame(1, $this->inProgressEvents($order));
        $this->assertSame($revisionBefore + 1, (int) $this->orderRow($order)->revision);
        $this->assertSame(2, DB::table('vendor_work_items')->where('purchase_order_id', $order->id)->count());
        $this->assertSame('dalam_pengerjaan', $this->orderRow($order)->status);
    }

    /**
     * M118: dua perangkat Mulai aset SAMA: satu sukses, satu `already_started`, satu baris. Mutasi: pemeriksaan baris kerja DAN UNIQUE
     * dibuang -> dua baris.
     */
    public function test_m118_two_devices_starting_the_same_asset_leave_one_row_and_one_already_started(): void
    {
        ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->world(2);

        $results = $this->raceBehindRowLock('purchase_orders', $order->id, [$this->startJob($session, $assets[0]), $this->startJob($session, $assets[0])]);

        $this->assertNoDeadlock($results);
        $this->assertSame([true, false], [$results[0]['ok'], $results[1]['ok']], json_encode($results));
        $this->assertSame('already_started', $this->reasonOf($results[1]), json_encode($results));
        $this->assertSame(1, DB::table('vendor_work_items')->where('purchase_order_id', $order->id)->count());
        $this->assertSame(1, $this->inProgressEvents($order));
    }

    /**
     * M119: Foto lawan Batal, dua urutan. Foto dulu: kedua sukses, berkas ada. Batal dulu: foto `session_ended`, BERKAS DIBUANG.
     * Mutasi: kunci sesi sebelum aset di addPhoto -> 1213.
     */
    public function test_m119_a_photo_against_cancel_in_both_queue_orders(): void
    {
        foreach ([['photo', 'cancel'], ['cancel', 'photo']] as $queue) {
            ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->world(2);
            $this->parentStart($session, $assets[0]);
            $filesBefore = $this->storedFiles();
            $jobs = array_map(fn (string $kind): array => $kind === 'photo' ? $this->photoJob($session, $assets[0], 'before') : $this->cancelJob($order), $queue);

            $results = $this->raceBehindRowLock('purchase_orders', $order->id, $jobs);

            $this->assertNoDeadlock($results);
            $json = implode('>', $queue).' '.json_encode($results);
            $this->assertSame('po_dibatalkan', $this->sessionRow($session)->closed_reason);

            if ($queue[0] === 'photo') {
                $this->assertSame([true, true], [$results[0]['ok'], $results[1]['ok']], $json);
                $this->assertSame(1, $this->storedFiles() - $filesBefore);
                $this->assertSame(1, $this->photosOf($order));
            } else {
                $this->assertSame([true, false], [$results[0]['ok'], $results[1]['ok']], $json);
                $this->assertSame('session_ended', $this->reasonOf($results[1]), $json);
                $this->assertSame($filesBefore, $this->storedFiles(), 'Berkas foto yang ditolak dibuang.');
                $this->assertSame(0, $this->photosOf($order));
            }

            $this->assertSlotInvariant();
        }
    }

    /**
     * M120: Terbitkan Ulang lawan Selesai (sidik token LAMA), dua urutan. Terbitkan Ulang dulu: Selesai `session_ended`; Selesai dulu:
     * kedua sukses. Mutasi: `hash_equals` sesudah kunci dibuang -> Selesai sukses di urutan pertama.
     */
    public function test_m120_reissue_against_finish_in_both_queue_orders(): void
    {
        foreach ([['reissue', 'finish'], ['finish', 'reissue']] as $queue) {
            ['session' => $session, 'assets' => $assets] = $this->world(1);
            $this->ready($session, $assets[0]);
            $oldHash = $this->hash($session);
            $jobs = array_map(fn (string $kind): array => $kind === 'reissue' ? $this->reissueJob($session) : $this->finishJob($session, $assets[0], $oldHash), $queue);

            $results = $this->raceBehindRowLock('work_sessions', $session->id, $jobs);

            $this->assertNoDeadlock($results);
            $json = implode('>', $queue).' '.json_encode($results);

            if ($queue[0] === 'reissue') {
                $this->assertTrue($results[0]['ok'], $json);
                $this->assertSame('session_ended', $this->reasonOf($results[1]), $json);
                $this->assertNull($this->itemRow($assets[0])->finished_at);
            } else {
                $this->assertSame([true, true], [$results[0]['ok'], $results[1]['ok']], $json);
                $this->assertNotNull($this->itemRow($assets[0])->finished_at);
            }

            $this->assertNotSame($oldHash, $this->hash($session), 'Terbitkan Ulang tetap menukar sidik.');
        }
    }

    /**
     * M121: tiga unggahan serentak dengan sisa kuota 1: tepat satu tersimpan, dua `photo_limit`, berkas yatim 0. Mutasi: kuota dihitung
     * sebelum kunci baris kerja -> dua sampai tiga tersimpan.
     */
    public function test_m121_three_concurrent_uploads_with_one_slot_left_store_exactly_one(): void
    {
        ['session' => $session, 'assets' => $assets] = $this->world(1);
        $this->parentStart($session, $assets[0]);

        for ($i = 0; $i < 9; $i++) {
            $this->parentPhoto($session, $assets[0], VendorWorkPhotoKind::Before);
        }

        $assetId = (string) DB::table('assets')->where('asset_number', $assets[0])->value('id');
        $jobs = [$this->photoJob($session, $assets[0], 'before'), $this->photoJob($session, $assets[0], 'before'), $this->photoJob($session, $assets[0], 'before')];

        $results = $this->raceBehindRowLock('assets', $assetId, $jobs);

        $this->assertNoDeadlock($results);
        $json = json_encode($results);
        $this->assertSame(1, count(array_filter($results, fn (array $r): bool => $r['ok'])), $json);
        $this->assertSame(['photo_limit', 'photo_limit'], array_values(array_filter(array_map(fn (array $r): ?string => $this->reasonOf($r), $results))), $json);
        $this->assertSame(10, DB::table('vendor_work_photos')->where('kind', 'before')->count());
        $this->assertSame(10, $this->storedFiles(), 'Berkas yatim 0.');
    }

    /**
     * M122: Kirim lawan Mulai di perangkat lain, dua urutan. Kirim dulu: Mulai `session_ended`; Mulai dulu: Kirim `work_in_progress`
     * (baris kerja dibaca SESUDAH kunci sesi). Mutasi: baca baris kerja SEBELUM kunci sesi (snapshot basi) -> Kirim lolos.
     */
    public function test_m122_submit_against_a_start_on_another_device_in_both_queue_orders(): void
    {
        foreach ([['submit', 'start'], ['start', 'submit']] as $queue) {
            ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->world(2);
            $this->complete($session, $assets[0]);
            $jobs = array_map(fn (string $kind): array => $kind === 'submit' ? $this->submitJob($session) : $this->startJob($session, $assets[1]), $queue);

            $results = $this->raceBehindRowLock('work_sessions', $session->id, $jobs);

            $this->assertNoDeadlock($results);
            $json = implode('>', $queue).' '.json_encode($results);

            if ($queue[0] === 'submit') {
                $this->assertSame([true, false], [$results[0]['ok'], $results[1]['ok']], $json);
                $this->assertSame('session_ended', $this->reasonOf($results[1]), $json);
                $this->assertSame('dikirim', $this->sessionRow($session)->closed_reason);
                $this->assertNull($this->itemRow($assets[1]));
            } else {
                $this->assertSame([true, false], [$results[0]['ok'], $results[1]['ok']], $json);
                $this->assertSame('work_in_progress', $this->reasonOf($results[1]), $json);
                $this->assertNull($this->sessionRow($session)->closed_at);
                $this->assertNotNull($this->itemRow($assets[1]));
            }

            $this->assertSame('dalam_pengerjaan', $this->orderRow($order)->status);
        }
    }

    /**
     * M123: Kirim lawan Batal, dua urutan: tanpa 1213; alasan tutup sesuai pemenang. Kirim dulu: sesi `dikirim` lalu PO Dibatalkan
     * (penutup sesi tidak menemukan sesi terbuka); Batal dulu: `po_dibatalkan` lalu Kirim `session_ended`.
     */
    public function test_m123_submit_against_cancel_in_both_queue_orders(): void
    {
        foreach ([['submit', 'cancel'], ['cancel', 'submit']] as $queue) {
            ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->world(2);
            $this->complete($session, $assets[0]);
            $jobs = array_map(fn (string $kind): array => $kind === 'submit' ? $this->submitJob($session) : $this->cancelJob($order), $queue);

            $results = $this->raceBehindRowLock('work_sessions', $session->id, $jobs);

            $this->assertNoDeadlock($results);
            $json = implode('>', $queue).' '.json_encode($results);

            if ($queue[0] === 'submit') {
                $this->assertSame([true, true], [$results[0]['ok'], $results[1]['ok']], $json);
                $this->assertSame('dikirim', $this->sessionRow($session)->closed_reason);
            } else {
                $this->assertSame([true, false], [$results[0]['ok'], $results[1]['ok']], $json);
                $this->assertSame('session_ended', $this->reasonOf($results[1]), $json);
                $this->assertSame('po_dibatalkan', $this->sessionRow($session)->closed_reason);
            }

            $this->assertSame('dibatalkan', $this->orderRow($order)->status);
            $this->assertSlotInvariant();
        }
    }

    /**
     * M124: Tutup oleh petugas lawan Selesai, dua urutan: tanpa 1213; Tutup dulu -> Selesai `session_ended`; Selesai dulu -> kedua
     * sukses. Mutasi: kunci sesi sebelum aset di Selesai -> 1213.
     */
    public function test_m124_close_against_finish_in_both_queue_orders(): void
    {
        foreach ([['close', 'finish'], ['finish', 'close']] as $queue) {
            ['session' => $session, 'assets' => $assets] = $this->world(1);
            $this->ready($session, $assets[0]);
            $jobs = array_map(fn (string $kind): array => $kind === 'close' ? $this->closeJob($session) : $this->finishJob($session, $assets[0]), $queue);

            $results = $this->raceBehindRowLock('work_sessions', $session->id, $jobs);

            $this->assertNoDeadlock($results);
            $json = implode('>', $queue).' '.json_encode($results);
            $this->assertSame('petugas', $this->sessionRow($session)->closed_reason);

            if ($queue[0] === 'close') {
                $this->assertSame([true, false], [$results[0]['ok'], $results[1]['ok']], $json);
                $this->assertSame('session_ended', $this->reasonOf($results[1]), $json);
                $this->assertNull($this->itemRow($assets[0])->finished_at);
            } else {
                $this->assertSame([true, true], [$results[0]['ok'], $results[1]['ok']], $json);
                $this->assertNotNull($this->itemRow($assets[0])->finished_at);
            }
        }
    }

    /**
     * Statement SQL (dengan `for update`/`lock in share mode` bila ada) dalam transaksi TERAKHIR yang dimulai selama `$run`.
     *
     * @return list<string>
     */
    private function statementsOfLastTransaction(callable $run): array
    {
        $log = [];
        Event::listen(TransactionBeginning::class, function () use (&$log): void {
            $log[] = 'BEGIN';
        });
        DB::listen(function ($query) use (&$log): void {
            $log[] = strtolower($query->sql);
        });

        $run();

        $start = array_search('BEGIN', array_reverse($log, true), true);

        return array_values(array_slice($log, $start + 1));
    }

    /**
     * Aturan urutan pernyataan sebuah transaksi tulisan vendor (pola M112): SEBELUM kunci sesi lewat kunci utama, setiap SELECT atas
     * aset/PO/baris PO/baris kerja adalah kunci (`for update`) KECUALI bacaan ulang baris kerja lewat `purchase_order_item_id`; kunci
     * sesi datang SESUDAH kunci baris PO terakhir; tidak ada pernyataan `for update` yang mencari lewat kolom PO
     * (`purchase_order_id`/`open_purchase_order_id`); kunci ulang PO SESUDAH sesi diizinkan.
     *
     * @param  list<string>  $statements
     */
    private function assertVendorStatementOrder(array $statements, string $label): void
    {
        $this->assertNotEmpty($statements, $label);
        $sessionLock = null;

        foreach ($statements as $index => $sql) {
            if (str_starts_with($sql, 'select') && str_contains($sql, 'from `work_sessions`') && str_contains($sql, '`work_sessions`.`id` = ?') && str_contains($sql, 'for update')) {
                $sessionLock = $index;

                break;
            }
        }

        $this->assertNotNull($sessionLock, "{$label}: kunci sesi lewat kunci utama tidak ada.\n".implode("\n", $statements));

        $lastRowLock = null;

        foreach (array_slice($statements, 0, $sessionLock, true) as $index => $sql) {
            if (! str_starts_with($sql, 'select')) {
                continue;
            }

            if (preg_match('/from `(assets|purchase_orders|purchase_order_items|vendor_work_items)`/', $sql, $match) !== 1) {
                continue;
            }

            if ($match[1] === 'vendor_work_items' && str_contains($sql, '`purchase_order_item_id`') && ! str_contains($sql, 'for update')) {
                continue;
            }

            $this->assertStringContainsString('for update', $sql, "{$label}: SELECT {$match[1]} sebelum kunci sesi tanpa kunci: {$sql}");

            if ($match[1] === 'purchase_order_items') {
                $lastRowLock = $index;
            }
        }

        foreach ($statements as $sql) {
            if (str_contains($sql, 'for update') || str_contains($sql, 'lock in share mode')) {
                $this->assertDoesNotMatchRegularExpression('/where[^;]*`(open_)?purchase_order_id`/', $sql, "{$label}: kunci lewat kolom PO (kunci rentang): {$sql}");
            }
        }

        if ($lastRowLock !== null) {
            $this->assertGreaterThan($lastRowLock, $sessionLock, "{$label}: sesi dikunci sesudah baris PO.");
        }
    }

    /**
     * M125 (pola M112): urutan PERNYATAAN Mulai (pertama dan kedua), Foto, Selesai, dan Kirim. Pernyataan pertama transaksi Mulai/
     * Foto/Selesai = `assets ... for update`; Kirim = `work_sessions ... id = ? for update` dan tidak mengunci aset/PO. Mulai PERTAMA
     * mengunci ulang PO (`purchase_orders ... for update`) SESUDAH sesi (dari `markInProgressByWorkSession`). Mutasi: bacaan PO tanpa
     * kunci sebelum kunci aset -> merah.
     */
    public function test_m125_the_statement_order_of_start_photo_finish_and_submit(): void
    {
        ['session' => $session, 'assets' => $assets] = $this->world(3);

        $first = $this->statementsOfLastTransaction(fn () => $this->parentStart($session, $assets[0]));
        $this->assertVendorStatementOrder($first, 'Mulai pertama');
        $this->assertStringContainsString('from `assets`', $first[0]);
        $this->assertStringContainsString('for update', $first[0]);
        $sessionIndex = array_key_first(array_filter($first, fn (string $sql): bool => str_contains($sql, 'from `work_sessions`') && str_contains($sql, 'for update')));
        $relock = array_filter(array_slice($first, $sessionIndex + 1, null, true), fn (string $sql): bool => str_starts_with($sql, 'select') && str_contains($sql, 'from `purchase_orders`') && str_contains($sql, 'for update'));
        $this->assertNotEmpty($relock, 'Mulai pertama mengunci ulang PO sesudah sesi.');

        $second = $this->statementsOfLastTransaction(fn () => $this->parentStart($session, $assets[1]));
        $this->assertVendorStatementOrder($second, 'Mulai kedua');
        $this->assertStringContainsString('from `assets`', $second[0]);
        $this->assertSame([], array_filter(array_slice($second, array_key_first(array_filter($second, fn (string $sql): bool => str_contains($sql, 'from `work_sessions`') && str_contains($sql, 'for update'))) + 1), fn (string $sql): bool => str_starts_with($sql, 'select') && str_contains($sql, 'from `purchase_orders`') && str_contains($sql, 'for update')), 'Mulai kedua tidak mengunci ulang PO.');

        $photo = $this->statementsOfLastTransaction(fn () => $this->parentPhoto($session, $assets[0], VendorWorkPhotoKind::Before));
        $this->assertVendorStatementOrder($photo, 'Foto');
        $this->assertStringContainsString('from `assets`', $photo[0]);
        $this->assertStringContainsString('for update', $photo[0]);

        $this->parentPhoto($session, $assets[0], VendorWorkPhotoKind::After);
        $finish = $this->statementsOfLastTransaction(fn () => $this->parentFinish($session, $assets[0]));
        $this->assertVendorStatementOrder($finish, 'Selesai');
        $this->assertStringContainsString('from `assets`', $finish[0]);
        $this->assertStringContainsString('for update', $finish[0]);

        // Aset kedua juga diselesaikan supaya Kirim tidak ditolak work_in_progress.
        $this->parentPhoto($session, $assets[1], VendorWorkPhotoKind::Before);
        $this->parentPhoto($session, $assets[1], VendorWorkPhotoKind::After);
        $this->parentFinish($session, $assets[1]);

        $submit = $this->statementsOfLastTransaction(fn () => $this->manager()->submit(WorkSession::query()->findOrFail($session->id), $this->hash($session), $this->now()));
        $this->assertStringContainsString('from `work_sessions`', $submit[0], 'Kirim: pernyataan pertama transaksi mengunci sesi.');
        $this->assertStringContainsString('`work_sessions`.`id` = ?', $submit[0]);
        $this->assertStringContainsString('for update', $submit[0]);
        $this->assertSame([], array_filter($submit, fn (string $sql): bool => (str_contains($sql, 'for update') || str_contains($sql, 'lock in share mode')) && ! str_contains($sql, '`work_sessions`')), 'Kirim hanya mengunci sesi.');
    }

    /**
     * Tulisan vendor tanpa transaksi luar: penjaga `notInTransaction` pada pintu transisi sistem (NIT 8; SQLite tidak dapat membuktikan
     * ini karena pembungkus RefreshDatabase). Mutasi: pemeriksaan `transactionLevel` dibuang -> tidak melempar.
     */
    public function test_m116b_the_in_progress_door_refuses_to_run_outside_a_transaction(): void
    {
        ['order' => $order, 'session' => $session] = $this->world(1);
        $this->assertSame(0, DB::transactionLevel(), 'Prasyarat: test MySQL berjalan tanpa transaksi pembungkus.');

        try {
            app(PurchaseOrderLifecycle::class)->markInProgressByWorkSession(PurchaseOrder::query()->findOrFail($order->id), WorkSession::query()->findOrFail($session->id));
            $this->fail('Di luar transaksi harus ditolak.');
        } catch (PurchaseOrderException $e) {
            $this->assertNull($e->reason);
            $this->assertStringContainsString('transaksi', $e->getMessage());
        }

        $this->assertSame('terbit', $this->orderRow($order)->status);
    }

    /**
     * M126: dua migrasi pekerjaan vendor naik-turun-naik DUA KALI di MySQL: himpunan nama indeks PERSIS, kunci asing RESTRICT, tipe
     * kolom, UNIQUE `vwi_item_unique` (1062), dan JEBAKAN 1553: indeks yang menopang kunci asing tidak dapat dibuang sendiri. Mutasi:
     * indeks eksplisit dibuang dari migrasi -> himpunan nama tidak cocok.
     */
    public function test_m126_the_two_migrations_roll_back_and_migrate_up_twice_with_the_documented_indexes(): void
    {
        $paths = [
            // 6.9a: usulan status vendor merujuk `vendor_work_items` (RESTRICT); digulung lebih dulu (Tindak Lanjut sebelum usulan).
            // 6.11a: kolom Konfirmasi PO (kunci asing ke users) ikut tabel `purchase_orders`; digulung PALING dulu.
            // 6.11c: pembayaran PO merujuk `purchase_orders` (RESTRICT); digulung PALING dulu.
            'database/migrations/2026_11_19_010001_create_purchase_order_payments_table.php',
            'database/migrations/2026_11_18_010001_add_confirmation_columns_to_purchase_orders_table.php',
            'database/migrations/2026_11_16_010001_add_auto_rejection_to_vendor_status_proposals.php',
            'database/migrations/2026_11_15_010002_create_follow_up_items_table.php',
            'database/migrations/2026_11_15_010001_create_vendor_status_proposals_table.php',
            'database/migrations/2026_11_11_010002_create_vendor_work_photos_table.php',
            'database/migrations/2026_11_11_010001_create_vendor_work_items_table.php',
        ];

        for ($round = 1; $round <= 2; $round++) {
            foreach ($paths as $path) {
                $this->assertSame(0, Artisan::call('migrate:rollback', ['--path' => $path, '--force' => true]), "rollback {$path}\n".Artisan::output());
            }

            $this->assertFalse(Schema::hasTable('vendor_work_items'));
            $this->assertFalse(Schema::hasTable('vendor_work_photos'));
            $this->assertSame(0, Artisan::call('migrate', ['--force' => true]), Artisan::output());

            $this->assertEqualsCanonicalizing(
                ['vwi_item_unique', 'vwi_po_finished_idx', 'vwi_tenant_asset_idx', 'vwi_asset_idx', 'vwi_started_ws_idx', 'vwi_finished_ws_idx'],
                collect(Schema::getIndexes('vendor_work_items'))->reject(fn (array $index): bool => $index['primary'])->pluck('name')->all(),
                "Ronde {$round}: indeks vendor_work_items",
            );
            $this->assertEqualsCanonicalizing(
                ['vwp_item_kind_idx', 'vwp_ws_idx', 'vwp_tenant_idx'],
                collect(Schema::getIndexes('vendor_work_photos'))->reject(fn (array $index): bool => $index['primary'])->pluck('name')->all(),
                "Ronde {$round}: indeks vendor_work_photos",
            );
        }

        $rules = DB::table('information_schema.referential_constraints')->where('constraint_schema', DB::getDatabaseName())
            ->whereIn('table_name', ['vendor_work_items', 'vendor_work_photos'])->get(['TABLE_NAME as table_name', 'DELETE_RULE as delete_rule', 'UPDATE_RULE as update_rule']);
        $this->assertCount(9, $rules, 'Enam kunci asing di baris kerja + tiga di foto.');
        $this->assertSame(['RESTRICT'], $rules->pluck('delete_rule')->unique()->values()->all());

        $columns = DB::table('information_schema.columns')->where('table_schema', DB::getDatabaseName())->where('table_name', 'vendor_work_items')
            ->get(['COLUMN_NAME as column_name', 'COLUMN_TYPE as column_type', 'IS_NULLABLE as is_nullable'])->keyBy('column_name');
        $this->assertSame('char(36)', $columns['purchase_order_item_id']->column_type);
        $this->assertSame('tinyint(1)', $columns['is_unrepairable']->column_type);
        $this->assertSame('text', $columns['urgent_note']->column_type);
        $this->assertSame('NO', $columns['started_at']->is_nullable);
        $this->assertSame('YES', $columns['finished_at']->is_nullable);

        // JEBAKAN 1553: UNIQUE dan indeks komposit menopang kunci asing; membuangnya sendiri ditolak MySQL.
        foreach (['vwi_item_unique', 'vwi_po_finished_idx'] as $index) {
            try {
                DB::statement("ALTER TABLE vendor_work_items DROP INDEX {$index}");
                $this->fail("Membuang {$index} seharusnya ditolak (1553).");
            } catch (QueryException $e) {
                $this->assertStringContainsString('1553', $e->getMessage());
            }
        }

        // UNIQUE database: baris kerja kedua untuk baris PO yang sama ditolak (1062).
        ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->world(1);
        $this->parentStart($session, $assets[0]);
        $existing = (array) DB::table('vendor_work_items')->first();
        $existing['id'] = (string) Str::uuid7();

        try {
            DB::table('vendor_work_items')->insert($existing);
            $this->fail('UNIQUE vwi_item_unique harus menolak.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('vwi_item_unique', $e->getMessage());
        }

        $this->assertSame(1, DB::table('vendor_work_items')->where('purchase_order_id', $order->id)->count());
    }
}
