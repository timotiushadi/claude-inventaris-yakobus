<?php

namespace Tests\Feature\PurchaseOrders;

use App\Enums\PurchaseOrderStatus;
use App\Exceptions\AssetLoanException;
use App\Exceptions\PurchaseOrderException;
use App\Models\Asset;
use App\Models\Borrower;
use App\Models\Partner;
use App\Models\PurchaseOrder;
use App\Models\Tenant;
use App\Support\Assets\AssetLoanRecorder;
use App\Support\Assets\AssetStatusChanger;
use App\Support\PurchaseOrders\PurchaseOrderFiles;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use App\Support\PurchaseOrders\PurchaseOrderRules;
use App\Support\PurchaseOrders\PurchaseOrderWriter;
use App\Support\Transfers\InterTenantGrantor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\BuildsConcurrencyWorld;
use Tests\Concerns\RequiresMySqlTestDatabase;
use Tests\Concerns\RunsConcurrentWorker;
use Tests\Support\PurchaseOrderLifecycleProbe;
use Tests\TestCase;
use Throwable;

/**
 * Checkpoint 6.6a, M89 sampai M97, M99, M92b, M101: pintu Terbit dan Batal (`PurchaseOrderLifecycle::issue/cancel`) dari
 * proses PHP terpisah ke MySQL sungguhan. Urutan kunci baku (lihat docblock PurchaseOrderLifecycle): aset EKSKLUSIF terurut ->
 * Mitra BERSAMA (Terbit) -> PO EKSKLUSIF -> baris PO EKSKLUSIF lewat kunci utama -> status aset BERSAMA (masuk aktif) ->
 * validasi bisnis (bacaan biasa SESUDAH semua kunci). Pintu SELALU dipanggil tanpa transaksi luar (G-235), kecuali M96 yang
 * justru membuktikan akibat bila dilanggar. Berkas ber-TTD disiapkan di disk `local` SUNGGUHAN (anak tidak berbagi
 * `Storage::fake`) dan dibersihkan di tearDown.
 *
 * BATAS JUJUR: antrean kunci InnoDB tidak dijamin FIFO; M89, M92b, M94 mengandalkan urutan masuk antrean yang dibuat
 * deterministik lewat "mulai satu per satu lalu tunggu tertahan" dan dijalankan berulang (M92b merah bila antrean tidak
 * FIFO). M90 tidak bergantung urutan (pemenangnya dihitung saat test jalan). Hanya M99 yang menerima himpunan hasil sah. Mutasi penjaga dicatat di tiap test.
 */
#[Group('mysql')]
class PurchaseOrderIssueConcurrencyMySqlTest extends TestCase
{
    use BuildsConcurrencyWorld, RequiresMySqlTestDatabase, RunsConcurrentWorker;

    private Partner $vendor;

    private ?Asset $base = null;

    /** @var list<string> */
    private array $createdFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->vendor = Partner::factory()->create(['role' => Partner::ROLE_VENDOR, 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        foreach ($this->createdFiles as $path) {
            Storage::disk(PurchaseOrderFiles::disk())->delete($path);
        }

        parent::tearDown();
    }

    /**
     * Aset di SY terurut naik menurut id (urutan kunci baku), satu Ruangan.
     *
     * @return list<Asset>
     */
    private function assets(int $count): array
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

        usort($assets, fn (Asset $a, Asset $b): int => strcmp(strtolower($a->id), strtolower($b->id)));

        return $assets;
    }

    /**
     * @param  list<Asset>  $assets
     */
    private function draft(array $assets): PurchaseOrder
    {
        return app(PurchaseOrderWriter::class)->create([
            'po_type' => 'rutin',
            'mitra_id' => $this->vendor->id,
            'subject' => 'Perihal uji PO',
            'items' => array_map(fn (Asset $asset): array => ['asset_id' => $asset->id, 'unit_price' => '1000.00', 'quantity' => 1], $assets),
        ], null, $this->admin);
    }

    /**
     * Berkas ber-TTD di disk sungguhan; jalur milik PO itu.
     */
    private function signedPath(PurchaseOrder $order): string
    {
        $path = app(PurchaseOrderFiles::class)->storeSigned(UploadedFile::fake()->create('ttd.pdf', 10, 'application/pdf'), $order->tenant_id, $order->id);
        $this->createdFiles[] = $path;

        return $path;
    }

    /**
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function issueJob(PurchaseOrder $order, ?int $revision = null): array
    {
        return ['po_issue', ['tenant_id' => $this->sy->id, 'po_id' => $order->id, 'user_id' => $this->admin->id, 'path' => $this->signedPath($order), 'expected_revision' => $revision ?? $order->revision]];
    }

    /**
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function cancelJob(PurchaseOrder $order, ?int $revision = null): array
    {
        return ['po_cancel', ['tenant_id' => $this->sy->id, 'po_id' => $order->id, 'user_id' => $this->admin->id, 'reason' => 'uji konkurensi', 'expected_revision' => $revision ?? $order->revision]];
    }

    /**
     * @param  list<Asset>  $assets
     * @return list<string>
     */
    private function ids(array $assets): array
    {
        return PurchaseOrderRules::sortedAssetIds(array_map(fn (Asset $asset): string => $asset->id, $assets));
    }

    private function marker(Asset $asset): ?string
    {
        return DB::table('assets')->where('id', $asset->id)->value('active_purchase_order_id');
    }

    private function statusOfOrder(PurchaseOrder $order): string
    {
        return (string) DB::table('purchase_orders')->where('id', $order->id)->value('status');
    }

    private function reasonOf(array $result): ?string
    {
        return $result['exception']['reason'] ?? null;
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

    private function assertInvariant(): void
    {
        $marked = DB::table('assets')->whereNotNull('active_purchase_order_id')->pluck('active_purchase_order_id', 'id')->all();
        $claims = DB::table('purchase_order_items')->whereNotNull('active_asset_id')->get(['purchase_order_id', 'asset_id', 'active_asset_id']);

        $this->assertCount(count($marked), $claims, 'Aset bertanda dan baris berklaim harus sama banyak.');

        foreach ($claims as $claim) {
            $this->assertSame($claim->asset_id, $claim->active_asset_id);
            $this->assertSame($claim->purchase_order_id, $marked[$claim->active_asset_id] ?? null);
        }
    }

    private function probe(): PurchaseOrderLifecycleProbe
    {
        return app(PurchaseOrderLifecycleProbe::class);
    }

    /**
     * M89: dua Terbit atas PO dan revisi yang sama, antre di balik kunci aset. Tepat SATU event Terbit; yang kalah
     * `stale_revision`; tanpa 1213; klaim utuh. Mutasi: pemeriksaan revisi dimatikan -> yang kalah mendapat
     * `transition_not_allowed` (bukan stale) dan asersi alasan merah.
     */
    public function test_m89_two_issues_of_the_same_order_and_revision_leave_exactly_one_terbit(): void
    {
        $assets = $this->assets(2);
        $order = $this->draft($assets);

        $results = $this->raceBehindRowLock('assets', $assets[0]->id, [$this->issueJob($order), $this->issueJob($order)]);

        $this->assertNoDeadlock($results);
        $this->assertSame([true, false], [$results[0]['ok'], $results[1]['ok']], json_encode($results));
        $this->assertSame(PurchaseOrderException::REASON_STALE_REVISION, $this->reasonOf($results[1]), json_encode($results));
        $this->assertSame(1, DB::table('purchase_order_status_events')->where('purchase_order_id', $order->id)->where('to_status', 'terbit')->count());
        $this->assertSame('terbit', $this->statusOfOrder($order));
        $this->assertSame([$order->id, $order->id], [$this->marker($assets[0]), $this->marker($assets[1])]);
        $this->assertInvariant();
    }

    /**
     * M90: Terbit lawan Batal atas Draft yang sama, dua urutan antre. Akhir konsisten (Dibatalkan tanpa klaim ATAU Terbit
     * dengan klaim penuh), yang kalah `stale_revision`, tanpa 1213. Mutasi: Batal mengunci PO SEBELUM aset (deadlock 1213
     * dengan Terbit yang memegang aset lalu meminta PO).
     */
    public function test_m90_issue_against_cancel_of_the_same_draft_ends_consistent_in_both_queue_orders_without_deadlock(): void
    {
        foreach ([['issue', 'cancel'], ['cancel', 'issue']] as $round => $order) {
            $assets = $this->assets(2);
            $po = $this->draft($assets);
            $jobs = array_map(fn (string $kind): array => $kind === 'issue' ? $this->issueJob($po) : $this->cancelJob($po), $order);

            $results = $this->raceBehindRowLock('assets', $assets[0]->id, $jobs);

            $this->assertNoDeadlock($results);
            $oks = array_values(array_filter($results, fn (array $result): bool => $result['ok']));
            $this->assertCount(1, $oks, "Ronde {$round}: tepat satu pemenang: ".json_encode($results));
            $loser = array_values(array_filter($results, fn (array $result): bool => ! $result['ok']))[0];
            $this->assertSame(PurchaseOrderException::REASON_STALE_REVISION, $this->reasonOf($loser), json_encode($results));

            $winner = $order[array_search(true, array_column($results, 'ok'), true)];
            $this->assertSame($winner === 'issue' ? 'terbit' : 'dibatalkan', $this->statusOfOrder($po), "Ronde {$round}");
            $expected = $winner === 'issue' ? $po->id : null;
            $this->assertSame([$expected, $expected], [$this->marker($assets[0]), $this->marker($assets[1])]);
            $this->assertInvariant();
        }
    }

    /**
     * M90b: Batal atas PO TERBIT lawan peminjam, keduanya antre di balik kunci aset. Batal tidak mengunci status (tak ada
     * siklus dengan peminjam): keduanya selesai tanpa 1213; peminjaman berhasil hanya bila Batal lebih dulu, selain itu
     * `in_active_purchase_order`; PO akhirnya Dibatalkan dan klaim lepas. CATATAN: tidak ada mutasi bermakna untuk
     * "tanpa siklus" (peminjam hanya memegang aset); test ini bukti regresi urutan.
     */
    public function test_m90b_cancelling_an_issued_order_against_a_borrower_completes_without_deadlock(): void
    {
        $assets = $this->assets(2);
        $po = $this->draft($assets);
        $this->probe()->move($po, PurchaseOrderStatus::Terbit, $this->admin);
        $po = PurchaseOrder::query()->findOrFail($po->id);
        $borrower = Borrower::factory()->create(['tenant_id' => $this->sy->id]);

        $results = $this->raceBehindRowLock('assets', $assets[0]->id, [
            $this->cancelJob($po),
            ['record_loan', ['tenant_id' => $this->sy->id, 'user_id' => $this->admin->id, 'asset_id' => $assets[0]->id, 'borrower_id' => $borrower->id, 'loan_date' => '2026-10-15', 'planned_return_date' => '2026-10-18']],
        ]);

        $this->assertNoDeadlock($results);
        $this->assertTrue($results[0]['ok'], json_encode($results));
        $this->assertSame('dibatalkan', $this->statusOfOrder($po));
        $this->assertSame([null, null], [$this->marker($assets[0]), $this->marker($assets[1])]);

        if ($results[1]['ok']) {
            $this->assertTrue((bool) DB::table('assets')->where('id', $assets[0]->id)->value('is_on_loan'));
        } else {
            $this->assertSame(AssetLoanException::REASON_IN_ACTIVE_PURCHASE_ORDER, $this->reasonOf($results[1]), json_encode($results));
            $this->assertFalse((bool) DB::table('assets')->where('id', $assets[0]->id)->value('is_on_loan'));
        }

        $this->assertInvariant();
    }

    /**
     * M91: peminjaman (belum commit) memegang aset; Terbit menunggu lalu ditolak `asset_on_loan`, tanpa klaim. Pintu
     * dipanggil TANPA transaksi luar. Mutasi: aset dibaca dengan bacaan biasa SEBELUM kunci (instans basi) -> Terbit lolos.
     */
    public function test_m91_a_loan_holding_the_asset_makes_the_waiting_issue_refuse_as_on_loan(): void
    {
        $assets = $this->assets(2);
        $po = $this->draft($assets);
        $borrower = Borrower::factory()->create(['tenant_id' => $this->sy->id]);
        [$action, $params] = $this->issueJob($po);

        DB::beginTransaction();

        try {
            app(AssetLoanRecorder::class)->record($assets[1], $borrower->id, '2026-10-15', '2026-10-18', null, $this->admin);
            $handle = $this->startWorker($action, $params);
            $this->waitUntilBlocked(1);
            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        $result = $this->collectWorker($handle);

        $this->assertFalse($result['ok'], json_encode($result));
        $this->assertSame(PurchaseOrderException::REASON_ASSET_ON_LOAN, $this->reasonOf($result), json_encode($result));
        $this->assertSame('draft', $this->statusOfOrder($po));
        $this->assertSame([null, null], [$this->marker($assets[0]), $this->marker($assets[1])]);
        $this->assertInvariant();
    }

    /**
     * M92: pengajuan hibah (belum commit) memegang aset tanpa mengubah baris aset; Terbit menunggu lalu ditolak
     * `asset_grant_open`. Mutasi: bacaan biasa sebelum kunci aset (snapshot dibentuk lebih awal, Buku baru tak terlihat).
     */
    public function test_m92_a_grant_request_holding_the_asset_makes_the_waiting_issue_refuse_as_grant_open(): void
    {
        $assets = $this->assets(2);
        $po = $this->draft($assets);
        $jp = Tenant::query()->where('code', 'JP')->firstOrFail();
        [$action, $params] = $this->issueJob($po);

        DB::beginTransaction();

        try {
            Asset::query()->lockForUpdate()->findOrFail($assets[1]->id);
            $handle = $this->startWorker($action, $params);
            $this->waitUntilBlocked(1);
            app(InterTenantGrantor::class)->request($assets[1], $jp, $this->admin);
            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        $result = $this->collectWorker($handle);

        $this->assertFalse($result['ok'], json_encode($result));
        $this->assertSame(PurchaseOrderException::REASON_ASSET_GRANT_OPEN, $this->reasonOf($result), json_encode($result));
        $this->assertSame('draft', $this->statusOfOrder($po));
        $this->assertSame([null, null], [$this->marker($assets[0]), $this->marker($assets[1])]);
        $this->assertInvariant();
    }

    /**
     * M92b: bukti premis snapshot dengan PROSES TERPISAH. Pekerja hibah memegang kunci aset (antre lebih dulu), commit TANPA
     * mengubah baris aset; Terbit (antre sesudahnya) harus melihat Buku baru dan DITOLAK `asset_grant_open`. Bergantung pada
     * urutan antrean InnoDB (tidak dijamin FIFO): bila Terbit yang lebih dulu, Terbit sah dan test ini MERAH (pesan galat
     * menandainya); dijalankan berulang. Mutasi: satu bacaan biasa sebelum kunci aset di dalam transaksi Terbit -> lolos.
     */
    public function test_m92b_a_grant_worker_committing_without_touching_the_asset_row_is_still_seen_by_the_waiting_issue(): void
    {
        $assets = $this->assets(2);
        $po = $this->draft($assets);
        $jp = Tenant::query()->where('code', 'JP')->firstOrFail();
        [$issueAction, $issueParams] = $this->issueJob($po);
        $holder = $this->extraConnection('mysql_holder');
        $holder->beginTransaction();
        $holder->table('assets')->where('id', $assets[0]->id)->lockForUpdate()->get();

        try {
            $grantHandle = $this->startWorker('grant_request', ['tenant_id' => $this->sy->id, 'asset_id' => $assets[0]->id, 'to_tenant_id' => $jp->id, 'user_id' => $this->admin->id]);
            $this->waitUntilBlocked(1);
            $issueHandle = $this->startWorker($issueAction, $issueParams);
            $this->waitUntilBlocked(2);
        } finally {
            $holder->commit();
        }

        $grant = $this->collectWorker($grantHandle);
        $issue = $this->collectWorker($issueHandle);

        $this->assertNoDeadlock([$grant, $issue]);
        $this->assertTrue($grant['ok'], json_encode($grant));
        $this->assertFalse($issue['ok'], 'Terbit harus ditolak (antrean tidak FIFO bila pesan ini muncul dengan status terbit): '.json_encode($issue));
        $this->assertSame(PurchaseOrderException::REASON_ASSET_GRANT_OPEN, $this->reasonOf($issue), json_encode($issue));
        $this->assertSame([null, null], [$this->marker($assets[0]), $this->marker($assets[1])]);
        $this->assertInvariant();
    }

    /**
     * M93: Admin menonaktifkan Mitra (kunci eksklusif, belum commit); Terbit menunggu kunci Mitra BERSAMA lalu ditolak
     * `mitra_unavailable`; tanpa deadlock. Mutasi: Mitra dibaca tanpa kunci (anak tidak tertahan -> `waitUntilBlocked` gagal,
     * atau lolos dengan Mitra lama).
     */
    public function test_m93_a_partner_being_deactivated_makes_the_waiting_issue_refuse_as_mitra_unavailable(): void
    {
        $assets = $this->assets(2);
        $po = $this->draft($assets);
        [$action, $params] = $this->issueJob($po);
        $holder = $this->extraConnection('mysql_holder');
        $holder->beginTransaction();
        $holder->table('partners')->where('id', $this->vendor->id)->lockForUpdate()->get();

        try {
            $handle = $this->startWorker($action, $params);
            $this->waitUntilBlocked(1);
            $holder->table('partners')->where('id', $this->vendor->id)->update(['is_active' => false]);
        } finally {
            $holder->commit();
        }

        $result = $this->collectWorker($handle);

        $this->assertNoDeadlock([$result]);
        $this->assertFalse($result['ok'], json_encode($result));
        $this->assertSame(PurchaseOrderException::REASON_MITRA_UNAVAILABLE, $this->reasonOf($result), json_encode($result));
        $this->assertSame([null, null], [$this->marker($assets[0]), $this->marker($assets[1])]);
        $this->assertSame('draft', $this->statusOfOrder($po));
        $this->assertInvariant();
    }

    /**
     * M94: dua Draft berbagi dua aset, baris Draft kedua disisipkan dengan urutan TERBALIK. Dua Terbit bersamaan: satu
     * Terbit, yang lain `asset_in_active_po`; tanpa klaim sebagian; tanpa 1213. Mutasi: pengurutan id aset dibuang di
     * `transition()` dan di pembanding himpunan (kunci mengikuti urutan baris) -> deadlock 1213.
     */
    public function test_m94_two_drafts_sharing_assets_with_reversed_row_order_issue_without_deadlock_or_partial_claim(): void
    {
        $assets = $this->assets(2);
        $first = $this->draft($assets);
        $second = $this->draft($assets);
        $this->reverseRowOrder($second, $assets);

        $results = $this->raceBehindRowLock('assets', $assets[0]->id, [$this->issueJob($first), $this->issueJob($second)]);

        $this->assertNoDeadlock($results);
        $this->assertSame([true, false], [$results[0]['ok'], $results[1]['ok']], json_encode($results));
        $this->assertSame(PurchaseOrderException::REASON_ASSET_IN_ACTIVE_PO, $this->reasonOf($results[1]), json_encode($results));
        $this->assertSame([$first->id, $first->id], [$this->marker($assets[0]), $this->marker($assets[1])]);
        $this->assertSame('draft', $this->statusOfOrder($second));
        $this->assertInvariant();
    }

    /**
     * Ganti baris Draft dengan urutan id baris terbalik terhadap urutan id aset (kedua asetnya sama).
     *
     * @param  list<Asset>  $assets  terurut naik menurut id
     */
    private function reverseRowOrder(PurchaseOrder $order, array $assets): void
    {
        DB::table('purchase_order_items')->where('purchase_order_id', $order->id)->delete();
        $itemIds = [(string) Str::uuid7(), (string) Str::uuid7()];
        sort($itemIds, SORT_STRING);

        foreach ([$assets[1], $assets[0]] as $index => $asset) {
            DB::table('purchase_order_items')->insert([
                'id' => $itemIds[$index], 'tenant_id' => $this->sy->id, 'purchase_order_id' => $order->id, 'asset_id' => $asset->id,
                'unit_price' => '1000.00', 'quantity' => 1, 'total_price' => '1000.00', 'active_asset_id' => null,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    /**
     * M95: Terbit PO-A ditahan sesudah semua kunci (transaksi induk, belum commit) sementara pekerja membuat Draft B dengan
     * aset lain: pekerja selesai TANPA menunggu. PO-A adalah PO TERBARU sehingga celah indeks `purchase_order_id` berbatasan
     * dengan sisipan B. Mutasi: baris PO dikunci lewat rentang `where purchase_order_id` (gap lock) -> pekerja tertahan
     * sampai batas 15 detik dan test merah.
     */
    public function test_m95_holding_the_claim_does_not_block_a_new_draft_for_other_assets(): void
    {
        $held = $this->assets(2);
        $others = $this->assets(2);
        $order = $this->draft($held);

        DB::beginTransaction();

        try {
            $this->probe()->moveLocked($order->id, PurchaseOrderStatus::Terbit, 1, $this->admin, $this->ids($held));
            $handle = $this->startWorker('po_create_draft', [
                'tenant_id' => $this->sy->id, 'user_id' => $this->admin->id, 'mitra_id' => $this->vendor->id,
                'items' => array_map(fn (Asset $asset): array => ['asset_id' => $asset->id, 'unit_price' => '1000.00', 'quantity' => 1], $others),
            ]);
            $result = $this->collectWorker($handle, 15);
            DB::commit();
        } catch (Throwable $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            throw $e;
        }

        $this->assertTrue($result['ok'], json_encode($result));
        $this->assertSame('terbit', $this->statusOfOrder($order));
        $this->assertSame([$order->id, $order->id], [$this->marker($held[0]), $this->marker($held[1])]);
        $this->assertSame(2, DB::table('purchase_orders')->count());
        $this->assertInvariant();
    }

    /**
     * M96: snapshot basi. Induk membuka transaksi dan membaca baris PO; pekerja mengganti isi Draft lalu commit; induk memanggil
     * `issue()` dengan revisi segar -> `po_changed`, nol klaim (baris lama dikunci lewat kunci utama dan terbukti hilang).
     * Mutasi: baris PO dibaca tanpa kunci (`find` biasa) -> baris basi lolos, klaim jatuh ke baris terhapus, penanda aset
     * terisi, dan tidak ada `po_changed`. Test ini sengaja MELANGGAR syarat "tanpa transaksi luar" untuk membuktikan akibatnya.
     */
    public function test_m96_a_stale_snapshot_is_refused_as_po_changed_and_claims_nothing(): void
    {
        $old = $this->assets(2);
        $new = $this->assets(2);
        $order = $this->draft($old);
        $path = $this->signedPath($order);

        DB::beginTransaction();

        try {
            $stale = PurchaseOrder::query()->findOrFail($order->id);
            $update = $this->startWorker('po_update_draft', [
                'tenant_id' => $this->sy->id, 'po_id' => $order->id, 'user_id' => $this->admin->id, 'mitra_id' => $this->vendor->id, 'expected_revision' => 1,
                'items' => array_map(fn (Asset $asset): array => ['asset_id' => $asset->id, 'unit_price' => '1000.00', 'quantity' => 1], $new),
            ]);
            $updated = $this->collectWorker($update);
            $this->assertTrue($updated['ok'], json_encode($updated));

            try {
                app(PurchaseOrderLifecycle::class)->issue($stale, $path, 2, $this->admin);
                $this->fail('Isi Draft sudah diganti pekerja; Terbit harus ditolak po_changed.');
            } catch (PurchaseOrderException $e) {
                $this->assertSame(PurchaseOrderException::REASON_PO_CHANGED, $e->reason);
            }
        } finally {
            DB::rollBack();
        }

        $this->assertSame('draft', $this->statusOfOrder($order));
        $this->assertSame(0, DB::table('assets')->whereNotNull('active_purchase_order_id')->count());
        $this->assertInvariant();
    }

    /**
     * M97: Batal PO Terbit ditahan (belum commit); peminjam menunggu kunci aset lalu BERHASIL sesudah commit, bukan ditolak.
     * Mutasi: tulisan pelepasan klaim dibuang -> peminjam ditolak `in_active_purchase_order`.
     */
    public function test_m97_a_borrower_waiting_on_a_cancelling_order_succeeds_once_the_claim_is_released(): void
    {
        $assets = $this->assets(2);
        $order = $this->draft($assets);
        $this->probe()->move($order, PurchaseOrderStatus::Terbit, $this->admin);
        $borrower = Borrower::factory()->create(['tenant_id' => $this->sy->id]);

        DB::beginTransaction();

        try {
            $this->probe()->moveLocked($order->id, PurchaseOrderStatus::Dibatalkan, 2, $this->admin, $this->ids($assets), 'uji');
            $handle = $this->startWorker('record_loan', ['tenant_id' => $this->sy->id, 'user_id' => $this->admin->id, 'asset_id' => $assets[0]->id, 'borrower_id' => $borrower->id, 'loan_date' => '2026-10-15', 'planned_return_date' => '2026-10-18']);
            $this->waitUntilBlocked(1);
            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        $result = $this->collectWorker($handle);

        $this->assertTrue($result['ok'], json_encode($result));
        $this->assertSame('dibatalkan', $this->statusOfOrder($order));
        $this->assertSame([null, null], [$this->marker($assets[0]), $this->marker($assets[1])]);
        $this->assertTrue((bool) DB::table('assets')->where('id', $assets[0]->id)->value('is_on_loan'));
        $this->assertInvariant();
    }

    /**
     * M99: Terbit lawan Admin yang mengedit baris status (kelas M47). Keduanya selesai tanpa deadlock tak tertangani: sukses,
     * atau korban 1213 (SQLSTATE 40001) yang sudah dibatalkan InnoDB seluruhnya. HASIL TIDAK DETERMINISTIK (urutan pemenang
     * antrean); asersi memeriksa himpunan hasil sah dan invarian, bukan pemenang. Dicatat jujur seperti M83b.
     */
    public function test_m99_issue_against_an_admin_editing_the_status_row_ends_consistent_with_at_most_a_handled_victim(): void
    {
        $assets = $this->assets(2);
        $po = $this->draft($assets);
        $statusId = $this->base->master_status_id;
        [$action, $params] = $this->issueJob($po);
        $holder = $this->extraConnection('mysql_holder');
        $holder->beginTransaction();
        $holder->table('master_statuses')->where('id', $statusId)->lockForUpdate()->get();

        try {
            $issueHandle = $this->startWorker($action, $params);
            $this->waitUntilBlocked(1);
            $editHandle = $this->startWorker('edit_status', ['tenant_id' => $this->sy->id, 'status_id' => $statusId, 'attributes' => ['name' => 'Baik Diubah Admin']]);
            $this->waitUntilBlocked(2);
        } finally {
            $holder->commit();
        }

        $issue = $this->collectWorker($issueHandle);
        $edit = $this->collectWorker($editHandle);

        foreach ([$issue, $edit] as $result) {
            $this->assertTrue($result['ok'] || ($result['exception']['sql_state'] ?? null) === '40001' || ($result['data']['process_failure'] ?? false), json_encode([$issue, $edit]));
        }

        $issued = $issue['ok'];
        $this->assertSame($issued ? 'terbit' : 'draft', $this->statusOfOrder($po), json_encode([$issue, $edit]));
        $this->assertSame($issued ? [$po->id, $po->id] : [null, null], [$this->marker($assets[0]), $this->marker($assets[1])]);
        $this->assertInvariant();
    }

    /**
     * M101: `AssetStatusChanger` memasang status milik proses (Dihibahkan) selagi memegang kunci aset (belum commit); Terbit
     * menunggu lalu ditolak `asset_locked`, tanpa klaim. Mutasi: `master_status_id` dibaca dari instans yang dimuat sebelum
     * kunci (bacaan biasa mendahului kunci) -> status lama, Terbit lolos.
     */
    public function test_m101_a_process_status_written_under_the_asset_lock_makes_the_waiting_issue_refuse_as_locked(): void
    {
        $assets = $this->assets(2);
        $po = $this->draft($assets);
        [$action, $params] = $this->issueJob($po);

        DB::beginTransaction();

        try {
            Asset::query()->lockForUpdate()->findOrFail($assets[1]->id);
            $handle = $this->startWorker($action, $params);
            $this->waitUntilBlocked(1);
            app(AssetStatusChanger::class)->markGrantedInterTenant($assets[1], (string) Str::uuid7(), $this->admin, 'uji konkurensi');
            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        $result = $this->collectWorker($handle);

        $this->assertFalse($result['ok'], json_encode($result));
        $this->assertSame(PurchaseOrderException::REASON_ASSET_LOCKED, $this->reasonOf($result), json_encode($result));
        $this->assertSame('draft', $this->statusOfOrder($po));
        $this->assertSame([null, null], [$this->marker($assets[0]), $this->marker($assets[1])]);
        $this->assertInvariant();
    }
}
