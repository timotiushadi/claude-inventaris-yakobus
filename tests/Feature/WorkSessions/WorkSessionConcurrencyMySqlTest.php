<?php

namespace Tests\Feature\WorkSessions;

use App\Enums\PurchaseOrderStatus;
use App\Enums\WorkSessionEventType;
use App\Exceptions\WorkSessionException;
use App\Models\Asset;
use App\Models\Partner;
use App\Models\PurchaseOrder;
use App\Models\WorkSession;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use App\Support\PurchaseOrders\PurchaseOrderWriter;
use App\Support\WorkSessions\WorkSessionManager;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Tests\Concerns\AssertsWorkSessionTimingGrid;
use Tests\Concerns\BuildsConcurrencyWorld;
use Tests\Concerns\RequiresMySqlTestDatabase;
use Tests\Concerns\RunsConcurrentWorker;
use Tests\Support\PurchaseOrderLifecycleProbe;
use Tests\Support\WorkSessionManagerProbe;
use Tests\TestCase;

/**
 * Checkpoint 6.7a, M105 (bagian pemeta), M107 sampai M115 -- urutan kunci Sesi Kerja Vendor dari proses PHP terpisah ke
 * MySQL sungguhan (ADR-0013 butir 18, G-288). Pola uji sama dengan M80-M103: penahan mengunci satu baris, proses anak dimulai
 * satu per satu dan ditunggu sampai BENAR-BENAR tertahan (`INNODB_TRX`), lalu penahan commit. TOKEN TIDAK PERNAH dikembalikan
 * proses anak (hanya id sesi).
 *
 * BATAS JUJUR: antrean kunci InnoDB tidak dijamin FIFO antar proses; M109, M110, M111 mengandalkan urutan antrean yang dibuat
 * deterministik lewat "mulai satu per satu lalu tunggu tertahan" dan dijalankan berulang (5x). Mutasi "kunci sesi sebelum kunci
 * item/status" kemungkinan TIDAK merah (semua jalur terserialisasi di kunci aset; Batal tidak mengunci status); mutasi yang sah
 * adalah "terminator/sesi sebelum kunci aset" (M110, M111).
 */
#[Group('mysql')]
class WorkSessionConcurrencyMySqlTest extends TestCase
{
    use AssertsWorkSessionTimingGrid, BuildsConcurrencyWorld, RequiresMySqlTestDatabase, RunsConcurrentWorker;

    private Partner $vendor;

    private ?Asset $base = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->vendor = Partner::factory()->create(['role' => Partner::ROLE_VENDOR, 'is_active' => true]);
    }

    private function probe(): PurchaseOrderLifecycleProbe
    {
        return app(PurchaseOrderLifecycleProbe::class);
    }

    /**
     * PO Terbit sungguhan (klaim lengkap lewat inti Lifecycle) dengan `$count` aset di SY.
     */
    private function issuedOrder(int $count = 1): PurchaseOrder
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

        return $this->probe()->move($draft, PurchaseOrderStatus::Terbit, $this->admin);
    }

    private function manager(): WorkSessionManager
    {
        return app(WorkSessionManager::class);
    }

    private function now(): CarbonImmutable
    {
        return CarbonImmutable::now('UTC');
    }

    /**
     * Sesi sungguhan lewat penulis (diparent, di luar transaksi luar sehingga ter-commit).
     */
    private function openSession(PurchaseOrder $order): WorkSession
    {
        return $this->manager()->open($order, 'SPK/UJI', null, $this->admin, $this->now())->session;
    }

    /**
     * Sesi yang sudah lewat batas 60 hari di database (belum ditulis `otomatis`).
     */
    private function expiredSession(PurchaseOrder $order): WorkSession
    {
        $created = CarbonImmutable::now('UTC')->subDays(90);

        return WorkSession::factory()->create(['purchase_order_id' => $order->id, 'created_at' => $created, 'updated_at' => $created]);
    }

    /**
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function openJob(PurchaseOrder $order): array
    {
        return ['work_session_open', ['tenant_id' => $this->sy->id, 'po_id' => $order->id, 'user_id' => $this->admin->id, 'spk_number' => 'SPK/ANAK']];
    }

    /**
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function closeJob(WorkSession $session): array
    {
        return ['work_session_close', ['tenant_id' => $this->sy->id, 'session_id' => $session->id, 'user_id' => $this->admin->id]];
    }

    /**
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function reissueJob(WorkSession $session): array
    {
        return ['work_session_reissue', ['tenant_id' => $this->sy->id, 'session_id' => $session->id, 'user_id' => $this->admin->id]];
    }

    /**
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function cancelJob(PurchaseOrder $order): array
    {
        $revision = (int) DB::table('purchase_orders')->where('id', $order->id)->value('revision');

        return ['po_cancel', ['tenant_id' => $this->sy->id, 'po_id' => $order->id, 'user_id' => $this->admin->id, 'reason' => 'uji konkurensi', 'expected_revision' => $revision]];
    }

    /**
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function startJob(PurchaseOrder $order, WorkSession $session): array
    {
        return ['vendor_start_probe', ['tenant_id' => $this->sy->id, 'po_id' => $order->id, 'session_id' => $session->id]];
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

    private function sessionRow(string $id): object
    {
        return DB::table('work_sessions')->where('id', $id)->first();
    }

    /**
     * INVARIAN: tidak ada sesi dengan slot terisi pada PO yang sudah Dibatalkan; slot terisi <=> `closed_at` kosong.
     */
    private function assertSlotInvariant(): void
    {
        $this->assertSame(0, DB::table('work_sessions as s')->join('purchase_orders as p', 'p.id', '=', 's.purchase_order_id')
            ->where('p.status', 'dibatalkan')->whereNotNull('s.open_purchase_order_id')->count(), 'Tidak ada slot terisi pada PO Dibatalkan.');
        $this->assertSame(0, DB::table('work_sessions')->whereNull('closed_at')->whereNull('open_purchase_order_id')->count());
        $this->assertSame(0, DB::table('work_sessions')->whereNotNull('closed_at')->whereNotNull('open_purchase_order_id')->count());
    }

    /**
     * M105 (bagian pemeta): pencarian sesi lama dilewati sehingga INSERT menabrak UNIQUE slot; pesan ASLI MySQL dipetakan ke
     * `session_already_open`. Mutasi: pemeta hanya mengenali nama kolom SQLite (atau UNIQUE dibuang) -> merah.
     */
    public function test_m105_the_unique_slot_violation_from_real_mysql_is_mapped_to_session_already_open(): void
    {
        $order = $this->issuedOrder();
        $first = $this->openSession($order);

        $probe = app(WorkSessionManagerProbe::class);
        $probe->skipOpenLookup = true;

        try {
            $probe->open($order, 'SPK/DUA', null, $this->admin, $this->now());
            $this->fail('Slot kedua harus ditolak.');
        } catch (WorkSessionException $e) {
            $this->assertSame(WorkSessionException::REASON_SESSION_ALREADY_OPEN, $e->reason);
        }

        $this->assertSame(1, DB::table('work_sessions')->where('purchase_order_id', $order->id)->count());
        $this->assertSame($order->id, $this->sessionRow($first->id)->open_purchase_order_id);
    }

    /**
     * M107: dua Buka atas PO BERBEDA tidak saling menahan (pola M63). Induk membuka PO-A di transaksi luar TANPA commit, anak
     * membuka PO-B dan harus selesai < 15 detik. Mutasi: pencarian sesi lama memakai `where('open_purchase_order_id')
     * ->lockForUpdate()` (kunci rentang/gap pada UNIQUE) -> anak tertahan -> merah.
     */
    public function test_m107_two_opens_on_different_orders_do_not_block_each_other(): void
    {
        $a = $this->issuedOrder();
        $b = $this->issuedOrder();

        DB::beginTransaction();

        try {
            $this->manager()->open($a, 'SPK/A', null, $this->admin, $this->now());
            $handle = $this->startWorker(...$this->openJob($b));
            $result = $this->collectWorker($handle, 15);
        } finally {
            DB::commit();
        }

        $this->assertTrue($result['ok'], json_encode($result));
        $this->assertSame(2, DB::table('work_sessions')->count());
        $this->assertSlotInvariant();
    }

    /**
     * M108: dua Buka atas PO SAMA, antre di balik kunci PO. Tepat satu berhasil, yang lain `session_already_open`, tanpa 1213,
     * satu slot. CATATAN JUJUR: mutan "tanpa kunci PO" tetap hijau (UNIQUE lapis terakhir); kunci PO dibuktikan di M109.
     */
    public function test_m108_two_opens_on_the_same_order_leave_exactly_one_open_session(): void
    {
        $order = $this->issuedOrder();

        $results = $this->raceBehindRowLock('purchase_orders', $order->id, [$this->openJob($order), $this->openJob($order)]);

        $this->assertNoDeadlock($results);
        $this->assertSame([true, false], [$results[0]['ok'], $results[1]['ok']], json_encode($results));
        $this->assertSame(WorkSessionException::REASON_SESSION_ALREADY_OPEN, $this->reasonOf($results[1]), json_encode($results));
        $this->assertSame(1, DB::table('work_sessions')->where('purchase_order_id', $order->id)->count());
        $this->assertSame(1, DB::table('work_sessions')->where('open_purchase_order_id', $order->id)->count());
        $this->assertSlotInvariant();
    }

    /**
     * M109: Buka lawan Batal atas PO yang sama, dua urutan antre di balik kunci PO. Buka dulu: sesi ditutup `po_dibatalkan`.
     * Batal dulu: Buka `po_status_not_allowed` tanpa sesi. Invarian: tidak ada slot terisi pada PO Dibatalkan. Tanpa 1213.
     * Mutasi (a): Buka membaca PO tanpa kunci -> sesi baru lolos sesudah Batal -> merah. (b): pencarian sesi di terminator
     * di luar transaksi atau sebelum kunci -> merah.
     */
    public function test_m109_open_against_cancel_ends_consistent_in_both_queue_orders(): void
    {
        foreach ([['open', 'cancel'], ['cancel', 'open']] as $round => $queue) {
            $order = $this->issuedOrder();
            $jobs = array_map(fn (string $kind): array => $kind === 'open' ? $this->openJob($order) : $this->cancelJob($order), $queue);

            $results = $this->raceBehindRowLock('purchase_orders', $order->id, $jobs);

            $this->assertNoDeadlock($results);
            $this->assertSame('dibatalkan', (string) DB::table('purchase_orders')->where('id', $order->id)->value('status'), "Ronde {$round}");

            if ($queue[0] === 'open') {
                $this->assertSame([true, true], [$results[0]['ok'], $results[1]['ok']], json_encode($results));
                $row = DB::table('work_sessions')->where('purchase_order_id', $order->id)->first();
                $this->assertSame('po_dibatalkan', $row->closed_reason);
                $this->assertSame($this->admin->id, $row->closed_by);
            } else {
                $this->assertSame([true, false], [$results[0]['ok'], $results[1]['ok']], json_encode($results));
                $this->assertSame(WorkSessionException::REASON_PO_STATUS_NOT_ALLOWED, $this->reasonOf($results[1]), json_encode($results));
                $this->assertSame(0, DB::table('work_sessions')->where('purchase_order_id', $order->id)->count());
            }

            $this->assertSlotInvariant();
        }
    }

    /**
     * M110: Batal lawan Buka atas PO dengan sesi lama yang sudah HABIS, dua urutan. Sesi lama selalu berakhir `otomatis`
     * (Q-2). Buka dulu: sesi baru lalu ditutup `po_dibatalkan`; Batal dulu: Buka ditolak. Tanpa 1213. Mutasi: terminator
     * dipanggil SEBELUM kunci aset (sesi dikunci lebih dulu) -> deadlock 1213 antara Buka (PO) dan Batal (sesi) -> merah.
     */
    public function test_m110_cancel_against_open_on_an_order_with_an_expired_old_session(): void
    {
        foreach ([['open', 'cancel'], ['cancel', 'open']] as $round => $queue) {
            $order = $this->issuedOrder();
            $old = $this->expiredSession($order);
            $jobs = array_map(fn (string $kind): array => $kind === 'open' ? $this->openJob($order) : $this->cancelJob($order), $queue);

            $results = $this->raceBehindRowLock('purchase_orders', $order->id, $jobs);

            $this->assertNoDeadlock($results);
            $this->assertSame('otomatis', $this->sessionRow($old->id)->closed_reason, "Ronde {$round}: sesi lama selalu otomatis");
            $this->assertNull($this->sessionRow($old->id)->closed_by);
            $this->assertSame('dibatalkan', (string) DB::table('purchase_orders')->where('id', $order->id)->value('status'));

            if ($queue[0] === 'open') {
                $this->assertSame([true, true], [$results[0]['ok'], $results[1]['ok']], json_encode($results));
                $this->assertSame(1, DB::table('work_sessions')->where('purchase_order_id', $order->id)->where('closed_reason', 'po_dibatalkan')->count());
            } else {
                $this->assertSame(WorkSessionException::REASON_PO_STATUS_NOT_ALLOWED, $this->reasonOf($results[1]), json_encode($results));
                $this->assertSame(1, DB::table('work_sessions')->where('purchase_order_id', $order->id)->count());
            }

            $this->assertSlotInvariant();
        }
    }

    /**
     * M111: peniru "Mulai vendor" 6.8 (aset -> PO -> baris PO -> sesi -> periksa ulang -> `recordFirstWork`) lawan Batal, dua
     * urutan. Probe dulu: `first_work_at` terisi lalu `po_dibatalkan`; Batal dulu: probe `session_closed` (tanpa
     * `first_work_at`). Tanpa 1213. Mutasi: terminator sebelum kunci aset -> merah. MENUNGGU 6.8: ulangi dengan penulis vendor
     * sungguhan.
     */
    public function test_m111_the_vendor_start_probe_against_cancel_in_both_queue_orders(): void
    {
        foreach ([['start', 'cancel'], ['cancel', 'start']] as $round => $queue) {
            $order = $this->issuedOrder(2);
            $session = $this->openSession($order);
            $jobs = array_map(fn (string $kind): array => $kind === 'start' ? $this->startJob($order, $session) : $this->cancelJob($order), $queue);

            $results = $this->raceBehindRowLock('purchase_orders', $order->id, $jobs);

            $this->assertNoDeadlock($results);
            $row = $this->sessionRow($session->id);
            $this->assertSame('po_dibatalkan', $row->closed_reason, "Ronde {$round}");

            if ($queue[0] === 'start') {
                $this->assertSame([true, true], [$results[0]['ok'], $results[1]['ok']], json_encode($results));
                $this->assertNotNull($row->first_work_at, 'Probe lebih dulu: pengerjaan pertama tercatat.');
            } else {
                $this->assertSame([true, false], [$results[0]['ok'], $results[1]['ok']], json_encode($results));
                $this->assertSame(WorkSessionException::REASON_SESSION_CLOSED, $this->reasonOf($results[1]), json_encode($results));
                $this->assertNull($row->first_work_at);
            }

            $this->assertSlotInvariant();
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
     * M112 (pola M103): urutan PERNYATAAN. Batal: setiap SELECT sebelum pencarian `work_sessions` memuat `for update` (atau
     * `lock in share mode`); pencarian sesi memakai `open_purchase_order_id` TANPA `for update`; kunci sesi = `where ... id = ?
     * ... for update` dan datang SESUDAH kunci baris PO. Buka: pernyataan pertama transaksi = `purchase_orders ... for update`.
     * Mutasi: bacaan PO tanpa kunci sebelum kunci aset di `transitionLocked` -> merah.
     */
    public function test_m112_the_statement_order_of_cancel_and_open(): void
    {
        $order = $this->issuedOrder(2);
        $session = $this->openSession($order);
        $revision = (int) DB::table('purchase_orders')->where('id', $order->id)->value('revision');
        $lifecycle = app(PurchaseOrderLifecycle::class);

        $cancel = $this->statementsOfLastTransaction(fn () => $lifecycle->cancel(PurchaseOrder::query()->findOrFail($order->id), 'Uji M112', $revision, $this->admin));

        $lookup = null;

        foreach ($cancel as $index => $sql) {
            if (str_contains($sql, '`work_sessions`')) {
                $lookup = $index;

                break;
            }
        }

        $this->assertNotNull($lookup, implode("\n", $cancel));

        foreach (array_slice($cancel, 0, $lookup) as $sql) {
            if (str_starts_with($sql, 'select')) {
                $this->assertTrue(str_contains($sql, 'for update') || str_contains($sql, 'lock in share mode'), "SELECT sebelum sesi tanpa kunci: {$sql}");
            }
        }

        $this->assertStringContainsString('`open_purchase_order_id`', $cancel[$lookup]);
        $this->assertStringNotContainsString('for update', $cancel[$lookup]);

        $lock = null;

        foreach (array_slice($cancel, $lookup + 1, null, true) as $index => $sql) {
            if (str_starts_with($sql, 'select') && str_contains($sql, '`work_sessions`') && str_contains($sql, 'for update')) {
                $lock = $index;

                break;
            }
        }

        $this->assertNotNull($lock, 'Kunci sesi lewat kunci utama harus ada.');
        $this->assertStringContainsString('`work_sessions`.`id` = ?', $cancel[$lock]);

        $lastItemLock = null;
        $poLock = null;

        foreach ($cancel as $index => $sql) {
            if (str_starts_with($sql, 'select') && str_contains($sql, 'for update') && str_contains($sql, '`purchase_order_items`')) {
                $lastItemLock = $index;
            }

            if ($poLock === null && str_starts_with($sql, 'select') && str_contains($sql, 'for update') && str_contains($sql, 'from `purchase_orders`')) {
                $poLock = $index;
            }
        }

        $this->assertNotNull($poLock);
        $this->assertNotNull($lastItemLock);
        $this->assertGreaterThan($poLock, $lock, 'Sesi dikunci sesudah baris PO.');
        $this->assertGreaterThan($lastItemLock, $lock, 'Sesi dikunci sesudah baris item PO.');
        $this->assertSame('po_dibatalkan', $this->sessionRow($session->id)->closed_reason);

        // Buka: pernyataan pertama transaksi = kunci PO.
        $other = $this->issuedOrder();
        $open = $this->statementsOfLastTransaction(fn () => $this->manager()->open($other, 'SPK/M112', null, $this->admin, $this->now()));
        $this->assertNotEmpty($open);
        $this->assertStringContainsString('from `purchase_orders`', $open[0]);
        $this->assertStringContainsString('for update', $open[0]);
    }

    /**
     * M113: batas waktu di MySQL sungguhan. Grid W6 (dua belas jangkar x enam "sekarang") dijalankan di bawah zona waktu sesi
     * `+00:00` dan `+07:00` (data dibangun ulang di tiap zona: TIMESTAMP dikonversi menurut zona sesi saat tulis dan baca); himpunan
     * dari `WorkSessionBuilder` harus SAMA PERSIS dengan penilai per baris. Mutasi: `subDays(60)` di
     * `WorkSessionTiming::oldestOpenAnchor()` -> merah.
     */
    public function test_m113_the_builder_agrees_with_the_evaluator_under_mysql_session_time_zones(): void
    {
        $original = (string) DB::selectOne('select @@session.time_zone as tz')->tz;

        try {
            foreach (['+00:00', '+07:00'] as $zone) {
                DB::statement("set time_zone = '{$zone}'");
                DB::table('work_sessions')->delete();

                $sessions = $this->buildTimingGrid($this->sy);
                $this->assertCount(12, $sessions, $zone);
                $this->assertBuilderAgreesWithTheEvaluator($sessions);
            }
        } finally {
            DB::statement("set time_zone = '{$original}'");
        }
    }

    /**
     * M114: Tutup lawan Terbitkan Ulang atas sesi yang sama, dua urutan antre di balik kunci sesi. Akhir konsisten tanpa 1213:
     * Tutup dulu -> Terbitkan Ulang `session_closed`; Terbitkan Ulang dulu -> keduanya berhasil (menutup sesudah mengganti token
     * sah). Regresi urutan; tidak ada mutasi bermakna (catatan jujur).
     */
    public function test_m114_close_against_reissue_of_the_same_session_ends_consistent_in_both_orders(): void
    {
        foreach ([['close', 'reissue'], ['reissue', 'close']] as $round => $queue) {
            $order = $this->issuedOrder();
            $session = $this->openSession($order);
            $hash = $this->sessionRow($session->id)->token_hash;
            $jobs = array_map(fn (string $kind): array => $kind === 'close' ? $this->closeJob($session) : $this->reissueJob($session), $queue);

            $results = $this->raceBehindRowLock('work_sessions', $session->id, $jobs);

            $this->assertNoDeadlock($results);
            $row = $this->sessionRow($session->id);
            $this->assertSame('petugas', $row->closed_reason, "Ronde {$round}");

            if ($queue[0] === 'close') {
                $this->assertSame([true, false], [$results[0]['ok'], $results[1]['ok']], json_encode($results));
                $this->assertSame(WorkSessionException::REASON_SESSION_CLOSED, $this->reasonOf($results[1]), json_encode($results));
                $this->assertSame($hash, $row->token_hash, 'Token tidak diganti sesudah tertutup.');
            } else {
                $this->assertSame([true, true], [$results[0]['ok'], $results[1]['ok']], json_encode($results));
                $this->assertNotSame($hash, $row->token_hash);
            }

            $this->assertSlotInvariant();
        }
    }

    /**
     * M109c: Batal menunggu kunci sesi yang dipegang penutup lain (Tutup petugas), lalu mendapati sesi sudah tertutup: Batal
     * berhasil tanpa menutup sesi dua kali (pemeriksaan ulang sesudah kunci utama). Mutasi: SELURUH pemeriksaan ulang di
     * `terminateForCancellation()` dibuang (`$locked->open_purchase_order_id !== $orderId || $locked->closed_at !== null`) ->
     * `closeLocked()` melempar `session_closed` dan seluruh Batal gagal -> merah. CATATAN JUJUR: sub-syarat `closed_at !== null`
     * saja hanya lapis kedua yang secara invarian setara cek slot (slot kosong <=> `closed_at` terisi), jadi membuang sub-syarat itu
     * sendirian tetap hijau (juga di W14/SQLite); yang dibuktikan di sini adalah keberadaan pemeriksaan ulang itu.
     */
    public function test_m109c_cancel_waits_for_a_closer_and_does_not_close_the_session_twice(): void
    {
        $order = $this->issuedOrder();
        $session = $this->openSession($order);

        $holder = $this->extraConnection('mysql_holder');
        $holder->beginTransaction();
        $holder->table('work_sessions')->where('id', $session->id)->lockForUpdate()->get();

        try {
            $handle = $this->startWorker(...$this->cancelJob($order));
            $this->waitUntilBlocked(1);
            // Penahan menutup sesi seperti Tutup petugas (slot dikosongkan) lalu commit.
            $holder->table('work_sessions')->where('id', $session->id)->update([
                'closed_at' => now()->utc()->format('Y-m-d H:i:s'), 'closed_reason' => 'petugas', 'closed_by' => $this->admin->id, 'open_purchase_order_id' => null,
            ]);
        } finally {
            $holder->commit();
        }

        $result = $this->collectWorker($handle);

        $this->assertTrue($result['ok'], json_encode($result));
        $this->assertSame('dibatalkan', (string) DB::table('purchase_orders')->where('id', $order->id)->value('status'));
        $this->assertSame('petugas', $this->sessionRow($session->id)->closed_reason, 'Penutupan petugas tidak ditimpa.');
        $this->assertSame(0, DB::table('work_session_events')->where('work_session_id', $session->id)->where('type', 'closed')->count(), 'Batal tidak menulis event penutupan ganda.');
        $this->assertSlotInvariant();
    }

    /**
     * M115b: kegagalan SESUDAH sesi lama yang habis ditutup membatalkan penutupan itu juga di MySQL sungguhan (tanpa transaksi
     * luar; di SQLite savepoint di bawah transaksi uji tidak dapat membedakannya). Mutasi: `DB::commit(); DB::beginTransaction();`
     * disisipkan sesudah penutupan sesi lama di `open()` -> sesi lama tertutup permanen -> merah.
     */
    public function test_m115b_a_failure_after_closing_the_expired_session_rolls_that_closure_back(): void
    {
        $order = $this->issuedOrder();
        $old = $this->expiredSession($order);

        $probe = app(WorkSessionManagerProbe::class);
        $probe->failOn = WorkSessionEventType::Opened;

        try {
            $probe->open($order, 'SPK/GAGAL', null, $this->admin, $this->now());
            $this->fail('Kegagalan buatan diharapkan.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('[opened]', $e->getMessage());
        }

        $row = $this->sessionRow($old->id);
        $this->assertNull($row->closed_at, 'Penutupan sesi lama ikut dibatalkan.');
        $this->assertSame($order->id, $row->open_purchase_order_id);
        $this->assertSame(0, DB::table('work_session_events')->where('type', 'closed')->count());
        $this->assertSame(1, DB::table('work_sessions')->count());
    }

    /**
     * M115: slot dipakai ulang dalam satu transaksi. Sesi lama yang habis ditulis `otomatis` (slot NULL) lalu sesi baru memakai
     * slot yang sama tanpa melanggar UNIQUE, semuanya di `open()` yang sama.
     */
    public function test_m115_an_expired_session_slot_is_reused_by_the_new_session_in_one_transaction(): void
    {
        $order = $this->issuedOrder();
        $old = $this->expiredSession($order);

        $new = $this->openSession($order);

        $this->assertNull($this->sessionRow($old->id)->open_purchase_order_id);
        $this->assertSame('otomatis', $this->sessionRow($old->id)->closed_reason);
        $this->assertSame($order->id, $this->sessionRow($new->id)->open_purchase_order_id);
        $this->assertSame(1, DB::table('work_sessions')->where('open_purchase_order_id', $order->id)->count());
        $this->assertSlotInvariant();
    }
}
