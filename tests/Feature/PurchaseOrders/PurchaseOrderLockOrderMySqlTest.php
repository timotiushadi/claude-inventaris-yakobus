<?php

namespace Tests\Feature\PurchaseOrders;

use App\Enums\PurchaseOrderStatus;
use App\Exceptions\AssetLoanException;
use App\Exceptions\AssetStatusException;
use App\Exceptions\AssetTransferException;
use App\Exceptions\InterTenantGrantException;
use App\Exceptions\MaintenanceRecordException;
use App\Exceptions\PurchaseOrderException;
use App\Models\Asset;
use App\Models\AssetLoan;
use App\Models\AssetMaintenance;
use App\Models\Borrower;
use App\Models\InterTenantTransfer;
use App\Models\Location;
use App\Models\Partner;
use App\Models\PurchaseOrder;
use App\Models\Tenant;
use App\Models\TransferReason;
use App\Models\WorkType;
use App\Support\Assets\AssetMover;
use App\Support\PurchaseOrders\PurchaseOrderRules;
use App\Support\PurchaseOrders\PurchaseOrderWriter;
use App\Support\Transfers\GrantDocumentFiles;
use App\Support\Transfers\InterTenantGrantor;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\BuildsConcurrencyWorld;
use Tests\Concerns\RequiresMySqlTestDatabase;
use Tests\Concerns\RunsConcurrentWorker;
use Tests\Support\PurchaseOrderLifecycleProbe;
use Tests\Support\PurchaseOrderLifecycleUncheckedProbe;
use Tests\Support\PurchaseOrderLifecycleUnguardedProbe;
use Tests\TestCase;
use Throwable;

/**
 * Checkpoint 6.5a, M80 sampai M87 (tahap 2): urutan kunci PO dari proses PHP terpisah ke MySQL sungguhan. Fakta dasar
 * (K-1): sisipan baris anak ber-FK memasang kunci BERSAMA pada induknya, dan penanda "aset dalam PO aktif" dibaca dari baris
 * aset yang SUDAH dikunci penulis lain (nol kunci tambahan, tanpa gap lock). Urutan baku: Draft = aset BERSAMA terurut ->
 * Mitra -> penghitung -> PO; Lifecycle = aset EKSKLUSIF terurut -> PO.
 *
 * Pola uji: induk menahan kunci (klaim yang belum commit lewat inti Lifecycle di transaksi terbuka, atau penahan baris
 * langsung), proses anak dimulai satu per satu dan ditunggu sampai BENAR-BENAR tertahan (`INNODB_TRX`), lalu induk commit.
 * Mutasi urutan kunci diberikan di catatan tiap test (dilepas lokal untuk membuktikan merah).
 *
 * BATAS JUJUR: antrean kunci InnoDB tidak dijamin FIFO antar proses; M80, M82, M84, M85 mengandalkan urutan masuk antrean
 * yang dibuat deterministik lewat "mulai satu per satu lalu tunggu tertahan", dan dijalankan berulang (lihat laporan).
 * M83b non-deterministik (purge latar InnoDB atas entri indeks UNIQUE yang ditandai hapus): hasil sah salah satu dari
 * "keduanya sukses" atau "satu korban 1213 dijawab coba-lagi tanpa klaim sebagian".
 */
#[Group('mysql')]
class PurchaseOrderLockOrderMySqlTest extends TestCase
{
    use BuildsConcurrencyWorld, RequiresMySqlTestDatabase, RunsConcurrentWorker;

    private Location $r1;

    private Location $r2;

    private TransferReason $reason;

    private Partner $vendor;

    private ?Asset $base = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->r1 = $this->makeRoom();
        $this->r2 = $this->makeRoom();
        $this->reason = TransferReason::factory()->create(['tenant_id' => $this->sy->id]);
        $this->vendor = Partner::factory()->create(['role' => Partner::ROLE_VENDOR, 'is_active' => true]);
    }

    private function probe(): PurchaseOrderLifecycleProbe
    {
        return app(PurchaseOrderLifecycleProbe::class);
    }

    /**
     * Aset di r1, TERURUT menurut id (baku kunci); hasilnya sudah terurut naik.
     *
     * @return list<Asset>
     */
    private function assets(int $count): array
    {
        $assets = [];

        // `makeAsset()` membuat Ruangan baru per aset (pabrik hanya punya 10 kode unik): aset dasar sekali, sisanya menyalin rujukannya.
        $this->base ??= $this->makeAsset(['location_id' => $this->r1->id]);
        $assets[] = Asset::factory()->create([
            'tenant_id' => $this->sy->id,
            'master_category_id' => $this->base->master_category_id,
            'master_item_id' => $this->base->master_item_id,
            'location_id' => $this->r1->id,
            'division_id' => $this->base->division_id,
            'master_status_id' => $this->base->master_status_id,
        ]);

        for ($i = 1; $i < $count; $i++) {
            $assets[] = Asset::factory()->create([
                'tenant_id' => $this->sy->id,
                'master_category_id' => $this->base->master_category_id,
                'master_item_id' => $this->base->master_item_id,
                'location_id' => $this->r1->id,
                'division_id' => $this->base->division_id,
                'master_status_id' => $this->base->master_status_id,
            ]);
        }

        usort($assets, fn (Asset $a, Asset $b): int => strcmp(strtolower($a->id), strtolower($b->id)));

        return $assets;
    }

    /**
     * @param  list<Asset>  $assets
     * @return list<array{asset_id: string, unit_price: string, quantity: int}>
     */
    private function items(array $assets): array
    {
        return array_map(fn (Asset $asset): array => ['asset_id' => $asset->id, 'unit_price' => '1000.00', 'quantity' => 1], $assets);
    }

    /**
     * @param  list<Asset>  $assets
     */
    private function draft(array $assets): PurchaseOrder
    {
        return app(PurchaseOrderWriter::class)->create(['po_type' => 'rutin', 'mitra_id' => $this->vendor->id, 'subject' => 'Perihal uji PO', 'items' => $this->items($assets)], null, $this->admin);
    }

    /**
     * @param  list<Asset>  $assets
     * @return list<string>
     */
    private function ids(array $assets): array
    {
        return PurchaseOrderRules::sortedAssetIds(array_map(fn (Asset $asset): string => $asset->id, $assets));
    }

    /**
     * Klaim yang BELUM commit: inti Lifecycle di transaksi terbuka induk memegang aset EKSKLUSIF dan menulis penanda.
     * `$whileHeld` dijalankan selagi kunci dipegang (memulai proses anak dan menunggunya tertahan); sesudahnya induk commit.
     *
     * @param  list<Asset>  $assets
     * @param  callable(): mixed  $whileHeld
     * @param  bool  $bypassIssueGuards  true = probe tanpa validasi bisnis Terbit (6.6a), untuk keadaan yang tak lagi bisa dicapai lewat pintu resmi (hibah sudah Diajukan sebelum klaim, M82c)
     */
    private function holdingClaim(PurchaseOrder $draft, array $assets, callable $whileHeld, bool $bypassIssueGuards = false): mixed
    {
        DB::beginTransaction();

        try {
            ($bypassIssueGuards ? app(PurchaseOrderLifecycleUnguardedProbe::class) : $this->probe())->moveLocked($draft->id, PurchaseOrderStatus::Terbit, $draft->revision, $this->admin, $this->ids($assets));
            $result = $whileHeld();
            DB::commit();

            return $result;
        } catch (Throwable $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            throw $e;
        }
    }

    /**
     * Penahan baris langsung pada koneksi tambahan (kunci eksklusif pada aset-aset itu), dilepas oleh `$release`.
     *
     * @param  list<Asset>  $assets
     * @param  callable(): list<int>  $startChildren  memulai anak satu per satu dan mengembalikan pegangannya
     * @return list<array<string, mixed>>
     */
    private function holdingAssets(array $assets, callable $startChildren): array
    {
        $holder = $this->extraConnection('mysql_holder');
        $holder->beginTransaction();

        foreach ($this->ids($assets) as $id) {
            $holder->table('assets')->where('id', $id)->lockForUpdate()->get();
        }

        try {
            $handles = $startChildren();
        } finally {
            $holder->commit();
        }

        return array_map(fn (int $handle): array => $this->collectWorker($handle), $handles);
    }

    private function marker(Asset $asset): ?string
    {
        return DB::table('assets')->where('id', $asset->id)->value('active_purchase_order_id');
    }

    private function assertNoDeadlock(array $results): void
    {
        foreach ($results as $result) {
            $this->assertNotSame('40001', $result['exception']['sql_state'] ?? null, 'Deadlock (1213) tidak boleh terjadi: '.json_encode($results));
        }
    }

    /**
     * Invarian klaim lintas tabel (lihat BuildsPurchaseOrders::assertPurchaseOrderInvariant()).
     */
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

    /**
     * Satu aksi anak melawan klaim yang belum commit atas aset yang sama; mengembalikan hasil anak.
     *
     * @param  list<Asset>  $assets
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function actionAgainstClaim(PurchaseOrder $draft, array $assets, string $action, array $params, bool $bypassIssueGuards = false): array
    {
        $handle = null;

        $this->holdingClaim($draft, $assets, function () use ($action, $params, &$handle): void {
            $handle = $this->startWorker($action, ['tenant_id' => $this->sy->id, 'user_id' => $this->admin->id, ...$params]);
            $this->waitUntilBlocked(1);
        }, $bypassIssueGuards);

        return $this->collectWorker($handle);
    }

    // =========================================================================================================
    // M80 -- klaim lawan pindah tunggal
    // =========================================================================================================

    /**
     * M80a: klaim memegang aset X (belum commit); pemindah tertahan, lalu membaca penanda dari baris yang dikunci dan DITOLAK
     * `in_active_purchase_order`; lokasi utuh. Mutasi: pemindah membaca aset tanpa kunci (anak tidak tertahan: waitUntilBlocked
     * gagal) atau pemeriksaan PO dibuang (anak berhasil memindah).
     */
    public function test_m80a_a_claim_holding_the_asset_makes_the_waiting_mover_refuse(): void
    {
        [$a] = $this->assets(1);
        $draft = $this->draft([$a]);

        $result = $this->actionAgainstClaim($draft, [$a], 'move', [
            'asset_id' => $a->id, 'to_location_id' => $this->r2->id, 'reason_id' => $this->reason->id, 'expected_location_id' => $this->r1->id,
        ]);

        $this->assertFalse($result['ok'], json_encode($result));
        $this->assertSame(AssetTransferException::REASON_IN_ACTIVE_PURCHASE_ORDER, $result['exception']['reason']);
        $this->assertSame($this->r1->id, DB::table('assets')->where('id', $a->id)->value('location_id'));
        $this->assertSame(0, DB::table('asset_transfers')->count());
        $this->assertNotNull($this->marker($a));
        $this->assertInvariant();
    }

    /**
     * M80b: urutan sebaliknya. Pemindah memegang aset (belum commit); klaim menunggu, lalu SUKSES; aset sudah di ruang baru.
     */
    public function test_m80b_a_mover_holding_the_asset_makes_the_waiting_claim_wait_then_succeed(): void
    {
        [$a] = $this->assets(1);
        $draft = $this->draft([$a]);
        $handle = null;

        DB::beginTransaction();

        try {
            app(AssetMover::class)->move(Asset::query()->findOrFail($a->id), $this->r2->id, $this->reason->id, $this->r1->id, $this->admin);
            $handle = $this->startWorker('po_transition', ['tenant_id' => $this->sy->id, 'user_id' => $this->admin->id, 'po_id' => $draft->id, 'to' => 'terbit', 'expected_revision' => 1]);
            $this->waitUntilBlocked(1);
            DB::commit();
        } catch (Throwable $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            throw $e;
        }

        $result = $this->collectWorker($handle);

        $this->assertTrue($result['ok'], json_encode($result));
        $this->assertSame($draft->id, $this->marker($a));
        $this->assertSame($this->r2->id, DB::table('assets')->where('id', $a->id)->value('location_id'));
        $this->assertInvariant();
    }

    // =========================================================================================================
    // M81 -- pindah massal: snapshot lama tidak boleh melonggarkan larangan (inti K-1)
    // =========================================================================================================

    /**
     * M81: `moveMany` [a1, a5]. Anak memproses a1 (snapshot InnoDB terbentuk), lalu tertahan di a5 yang sedang diklaim induk
     * (belum commit). Induk commit; anak MENGUNCI a5 dan membaca penanda dari baris terkunci (terkini): a1 pindah, a5 DITOLAK
     * `in_active_purchase_order`. Mutasi (bukti K-1): kontrak diganti kueri biasa ke `purchase_order_items.active_asset_id`
     * (bacaan konsisten memakai snapshot lama) -> a5 ikut pindah = merah.
     */
    public function test_m81_move_many_refuses_the_asset_claimed_while_it_waited_even_with_an_old_snapshot(): void
    {
        $assets = $this->assets(5);
        $first = $assets[0];
        $last = $assets[4];
        $draft = $this->draft([$last]);
        $item = fn (Asset $asset): array => ['asset_id' => $asset->id, 'to_location_id' => $this->r2->id, 'master_transfer_reason_id' => $this->reason->id, 'expected_location_id' => $this->r1->id];

        $result = $this->actionAgainstClaim($draft, [$last], 'move_many', ['items' => [$item($first), $item($last)]]);

        $this->assertTrue($result['ok'], json_encode($result));
        $this->assertFalse($result['data']['process_failure'], json_encode($result));
        $this->assertSame([$first->id], $result['data']['moved']);
        $this->assertSame([strtolower($last->id) => AssetTransferException::REASON_IN_ACTIVE_PURCHASE_ORDER], $result['data']['rejected']);
        $this->assertSame([$this->r2->id, $this->r1->id], [DB::table('assets')->where('id', $first->id)->value('location_id'), DB::table('assets')->where('id', $last->id)->value('location_id')]);
        $this->assertInvariant();
    }

    // =========================================================================================================
    // M82 -- klaim lawan pinjam / hibah / BA final / ubah status / catat pemeliharaan
    // =========================================================================================================

    /**
     * M82a: klaim memegang aset; pinjam tertahan lalu DITOLAK; tidak ada peminjaman, aset tidak dipinjam.
     */
    public function test_m82a_a_claim_holding_the_asset_makes_the_waiting_lender_refuse(): void
    {
        [$a] = $this->assets(1);
        $borrower = Borrower::factory()->create(['tenant_id' => $this->sy->id]);
        $draft = $this->draft([$a]);

        $result = $this->actionAgainstClaim($draft, [$a], 'record_loan', [
            'asset_id' => $a->id, 'borrower_id' => $borrower->id, 'loan_date' => '2026-10-15', 'planned_return_date' => '2026-10-18',
        ]);

        $this->assertFalse($result['ok'], json_encode($result));
        $this->assertSame(AssetLoanException::REASON_IN_ACTIVE_PURCHASE_ORDER, $result['exception']['reason']);
        $this->assertSame(0, AssetLoan::query()->withoutGlobalScopes()->count());
        $this->assertFalse((bool) DB::table('assets')->where('id', $a->id)->value('is_on_loan'));
        $this->assertInvariant();
    }

    /**
     * M82b: klaim memegang aset; pengajuan hibah tertahan lalu DITOLAK; tidak ada baris Buku.
     */
    public function test_m82b_a_claim_holding_the_asset_makes_the_waiting_grant_request_refuse(): void
    {
        [$a] = $this->assets(1);
        $draft = $this->draft([$a]);
        $target = Tenant::query()->where('code', 'JP')->firstOrFail();

        $result = $this->actionAgainstClaim($draft, [$a], 'grant_request', ['asset_id' => $a->id, 'to_tenant_id' => $target->id]);

        $this->assertFalse($result['ok'], json_encode($result));
        $this->assertSame(InterTenantGrantException::REASON_IN_ACTIVE_PURCHASE_ORDER, $result['exception']['reason']);
        $this->assertSame(0, InterTenantTransfer::query()->withoutGlobalScopes()->count());
        $this->assertInvariant();
    }

    /**
     * M82c: hibah sudah Diajukan SEBELUM klaim; klaim memegang aset; BA final tertahan lalu DITOLAK; status aset tetap Baik.
     */
    public function test_m82c_a_claim_holding_the_asset_makes_the_waiting_final_ba_refuse(): void
    {
        [$a] = $this->assets(1);
        $target = Tenant::query()->where('code', 'JP')->firstOrFail();
        $grant = app(InterTenantGrantor::class)->request($a, $target, $this->admin);
        $draft = $this->draft([$a]);

        // Jalur BA milik catatan itu dengan berkas yang sungguh ada (Grantor menolak jalur mentah).
        $path = 'grants/'.$grant->from_tenant_id.'/'.$grant->id.'-'.Str::uuid7().'.pdf';
        Storage::disk(GrantDocumentFiles::DISK)->put($path, 'ba');

        try {
            $result = $this->actionAgainstClaim($draft, [$a], 'grant_close', ['transfer_id' => $grant->id, 'ba_number' => 'BA/001/2026', 'document_path' => $path], bypassIssueGuards: true);
        } finally {
            Storage::disk(GrantDocumentFiles::DISK)->delete($path);
        }

        $this->assertFalse($result['ok'], json_encode($result));
        $this->assertSame(InterTenantGrantException::REASON_IN_ACTIVE_PURCHASE_ORDER, $result['exception']['reason']);
        $this->assertSame('diajukan', DB::table('inter_tenant_transfers')->where('id', $grant->id)->value('status'));
        $this->assertSame('BAIK', $this->statusOf('BAIK')->code);
        $this->assertSame($this->statusOf('BAIK')->id, DB::table('assets')->where('id', $a->id)->value('master_status_id'));
        $this->assertInvariant();
    }

    /**
     * M82d: klaim memegang aset; ubah status manual tertahan lalu DITOLAK; status utuh, tanpa riwayat baru.
     */
    public function test_m82d_a_claim_holding_the_asset_makes_the_waiting_manual_status_change_refuse(): void
    {
        [$a] = $this->assets(1);
        $draft = $this->draft([$a]);

        $result = $this->actionAgainstClaim($draft, [$a], 'change_status', ['asset_id' => $a->id, 'target_id' => $this->statusOf('RUSAK_RINGAN')->id]);

        $this->assertFalse($result['ok'], json_encode($result));
        $this->assertSame(AssetStatusException::REASON_IN_ACTIVE_PURCHASE_ORDER, $result['exception']['reason']);
        $this->assertSame($this->statusOf('BAIK')->id, DB::table('assets')->where('id', $a->id)->value('master_status_id'));
        $this->assertSame(0, DB::table('asset_status_histories')->where('asset_id', $a->id)->count());
        $this->assertInvariant();
    }

    /**
     * M82e: klaim memegang aset; catat pemeliharaan tertahan lalu DITOLAK; tidak ada catatan.
     */
    public function test_m82e_a_claim_holding_the_asset_makes_the_waiting_maintenance_record_refuse(): void
    {
        [$a] = $this->assets(1);
        $workType = WorkType::factory()->create(['tenant_id' => $this->sy->id]);
        $draft = $this->draft([$a]);

        $result = $this->actionAgainstClaim($draft, [$a], 'record_maintenance', [
            'asset_id' => $a->id, 'data' => ['maintenance_date' => '2026-10-10', 'master_work_type_id' => $workType->id],
        ]);

        $this->assertFalse($result['ok'], json_encode($result));
        $this->assertSame(MaintenanceRecordException::REASON_IN_ACTIVE_PURCHASE_ORDER, $result['exception']['reason']);
        $this->assertSame(0, AssetMaintenance::query()->withoutGlobalScopes()->count());
        $this->assertInvariant();
    }

    // =========================================================================================================
    // M83 -- dua PO beririsan, masukan terbalik
    // =========================================================================================================

    /**
     * M83: dua Draft atas aset yang sama, masukan [a,b] dan [b,a], diterbitkan bersamaan. Penahan memegang a dan b; anak 1 dan 2
     * menunggu di aset PERTAMA terurut yang sama; sesudah dilepas: tepat satu Terbit, yang lain `asset_in_active_po`, tanpa
     * klaim sebagian dan tanpa 1213. Mutasi (dua berkas, lokal): `PurchaseOrderRules::sortedAssetIds` tidak mengurutkan DAN
     * Lifecycle mengunci menurut urutan baris -> anak 1 mengunci a lalu b, anak 2 b lalu a -> 1213.
     */
    public function test_m83_two_overlapping_orders_with_reversed_input_never_deadlock_and_only_one_wins(): void
    {
        [$a, $b] = $this->assets(2);
        $first = $this->draft([$a, $b]);
        $second = $this->draft([$b, $a]);

        $results = $this->holdingAssets([$a, $b], function () use ($first, $second): array {
            $params = fn (PurchaseOrder $order): array => ['tenant_id' => $this->sy->id, 'user_id' => $this->admin->id, 'po_id' => $order->id, 'to' => 'terbit', 'expected_revision' => 1];
            $handles = [$this->startWorker('po_transition', $params($first))];
            $this->waitUntilBlocked(1);
            $handles[] = $this->startWorker('po_transition', $params($second));
            $this->waitUntilBlocked(2);

            return $handles;
        });

        $this->assertNoDeadlock($results);
        $this->assertCount(1, array_filter($results, fn (array $r): bool => $r['ok']), json_encode($results));
        $failed = collect($results)->firstWhere('ok', false);
        $this->assertSame(PurchaseOrderException::REASON_ASSET_IN_ACTIVE_PO, $failed['exception']['reason']);

        $winnerId = $results[0]['ok'] ? $first->id : $second->id;
        $this->assertSame([$winnerId, $winnerId], [$this->marker($a), $this->marker($b)], 'Tidak boleh ada klaim sebagian.');
        $this->assertInvariant();
    }

    /**
     * M83b: PO lama atas a..d dibatalkan (entri indeks UNIQUE `active_asset_id` ditandai hapus, belum di-purge), lalu dua Draft
     * terpisah [a,c] dan [b,d] diterbitkan bersamaan, 3 ronde. NON-DETERMINISTIK (purge latar belakang InnoDB): hasil sah tiap
     * PO = sukses ATAU korban 1213/lock-wait yang BERSIH (tetap Draft, tanpa klaim sebagian; controller menjawab "coba lagi").
     * Yang dibuktikan: tidak pernah ada klaim sebagian atau penanda yatim di ronde mana pun. Tanpa mutan deterministik; penjaga
     * atomik klaim dibuktikan M86.
     */
    public function test_m83b_disjoint_orders_after_a_cancelled_one_end_clean_whether_they_both_succeed_or_one_is_a_deadlock_victim(): void
    {
        for ($round = 1; $round <= 3; $round++) {
            [$a, $b, $c, $d] = $this->assets(4);
            $old = $this->draft([$a, $b, $c, $d]);
            $old = $this->probe()->move($old, PurchaseOrderStatus::Terbit, $this->admin);
            $this->probe()->move($old, PurchaseOrderStatus::Dibatalkan, $this->admin, note: 'batal');
            $one = $this->draft([$a, $c]);
            $two = $this->draft([$b, $d]);

            $results = $this->holdingAssets([$a, $b], function () use ($one, $two): array {
                $params = fn (PurchaseOrder $order): array => ['tenant_id' => $this->sy->id, 'user_id' => $this->admin->id, 'po_id' => $order->id, 'to' => 'terbit', 'expected_revision' => 1];
                $handles = [$this->startWorker('po_transition', $params($one))];
                $this->waitUntilBlocked(1);
                $handles[] = $this->startWorker('po_transition', $params($two));
                $this->waitUntilBlocked(2);

                return $handles;
            });

            foreach ([[$one, $results[0], [$a, $c]], [$two, $results[1], [$b, $d]]] as [$order, $result, $owned]) {
                if ($result['ok']) {
                    $this->assertSame([$order->id, $order->id], [$this->marker($owned[0]), $this->marker($owned[1])], "Ronde {$round}: klaim lengkap");
                } else {
                    $this->assertSame('40001', $result['exception']['sql_state'] ?? null, "Ronde {$round}: korban harus kegagalan proses: ".json_encode($result));
                    $this->assertSame(PurchaseOrderStatus::Draft, $order->fresh()->status, "Ronde {$round}: korban tetap Draft");
                    $this->assertSame([null, null], [$this->marker($owned[0]), $this->marker($owned[1])], "Ronde {$round}: tanpa klaim sebagian");
                }
            }

            $this->assertInvariant();
        }
    }

    // =========================================================================================================
    // M84 / M84b -- Ubah Draft lawan Lifecycle
    // =========================================================================================================

    /**
     * M84: Ubah Draft (aset BERSAMA -> Mitra -> PO) lawan transisi PO yang SAMA (aset EKSKLUSIF -> PO). Dua urutan antrean
     * (Lifecycle dulu; Ubah Draft dulu), tanpa 1213; tepat satu menang dan yang kalah mendapat alasan sah (`not_draft` atau
     * `stale_revision`). Mutasi (lokal): Ubah Draft mengunci PO SEBELUM aset -> siklus (1213) pada urutan "Lifecycle dulu".
     */
    public function test_m84_update_draft_and_lifecycle_on_the_same_order_never_deadlock_in_either_queue_order(): void
    {
        foreach ([true, false] as $lifecycleFirst) {
            [$a, $b] = $this->assets(2);
            $order = $this->draft([$a, $b]);
            $lifecycle = ['po_transition', ['tenant_id' => $this->sy->id, 'user_id' => $this->admin->id, 'po_id' => $order->id, 'to' => 'terbit', 'expected_revision' => 1]];
            $update = ['po_update_draft', ['tenant_id' => $this->sy->id, 'user_id' => $this->admin->id, 'po_id' => $order->id, 'mitra_id' => $this->vendor->id, 'items' => $this->items([$a, $b]), 'expected_revision' => 1]];
            $jobs = $lifecycleFirst ? [$lifecycle, $update] : [$update, $lifecycle];

            $results = $this->holdingAssets([$a], function () use ($jobs): array {
                $handles = [];

                foreach ($jobs as $index => $job) {
                    $handles[] = $this->startWorker($job[0], $job[1]);
                    $this->waitUntilBlocked($index + 1);
                }

                return $handles;
            });

            // Antrean kunci InnoDB tidak dijamin FIFO (CATS): pemenang DITENTUKAN dari hasil, bukan ditebak dari urutan mulai.
            $label = $lifecycleFirst ? 'Lifecycle dimulai dulu' : 'Ubah Draft dimulai dulu';
            $lifecycleIndex = $lifecycleFirst ? 0 : 1;
            $this->assertNoDeadlock($results);
            $this->assertCount(1, array_filter($results, fn (array $r): bool => $r['ok']), "{$label}: ".json_encode($results));
            $loserIndex = $results[0]['ok'] ? 1 : 0;
            $this->assertContains($results[$loserIndex]['exception']['reason'], [PurchaseOrderException::REASON_NOT_DRAFT, PurchaseOrderException::REASON_STALE_REVISION, PurchaseOrderException::REASON_PO_CHANGED], "{$label}: ".json_encode($results));
            $this->assertInvariant();

            $lifecycleWon = $results[$lifecycleIndex]['ok'];
            $this->assertSame($lifecycleWon ? PurchaseOrderStatus::Terbit : PurchaseOrderStatus::Draft, $order->fresh()->status, $label);
            $this->assertSame($lifecycleWon ? [$order->id, $order->id] : [null, null], [$this->marker($a), $this->marker($b)], $label);
        }
    }

    /**
     * M84b: Ubah Draft yang MENAMBAH aset c lawan Lifecycle PO LAIN yang mengklaim c; tanpa 1213 pada kedua urutan antrean.
     * Lifecycle dulu: Ubah Draft melihat c sudah diklaim dan ditolak `asset_in_active_po` (tanpa perubahan). Ubah Draft dulu:
     * keduanya sukses (baris Draft berisi c lalu c diklaim PO lain, sah sampai Terbit).
     */
    public function test_m84b_adding_an_asset_to_a_draft_against_another_order_claiming_it_never_deadlocks(): void
    {
        foreach ([true, false] as $lifecycleFirst) {
            [$a, $c] = $this->assets(2);
            $mine = $this->draft([$a]);
            $other = $this->draft([$c]);
            $lifecycle = ['po_transition', ['tenant_id' => $this->sy->id, 'user_id' => $this->admin->id, 'po_id' => $other->id, 'to' => 'terbit', 'expected_revision' => 1]];
            $update = ['po_update_draft', ['tenant_id' => $this->sy->id, 'user_id' => $this->admin->id, 'po_id' => $mine->id, 'mitra_id' => $this->vendor->id, 'items' => $this->items([$a, $c]), 'expected_revision' => 1]];
            $jobs = $lifecycleFirst ? [$lifecycle, $update] : [$update, $lifecycle];

            $results = $this->holdingAssets([$c], function () use ($jobs): array {
                $handles = [];

                foreach ($jobs as $index => $job) {
                    $handles[] = $this->startWorker($job[0], $job[1]);
                    $this->waitUntilBlocked($index + 1);
                }

                return $handles;
            });

            // Antrean kunci tidak dijamin FIFO: hasil sah tidak bergantung urutan mulai. Lifecycle PO lain SELALU sukses; Ubah
            // Draft sukses (baris Draft memuat c, lalu c diklaim PO lain, sah sampai Terbit) ATAU ditolak `asset_in_active_po`
            // tanpa perubahan apa pun.
            $label = $lifecycleFirst ? 'Lifecycle dimulai dulu' : 'Ubah Draft dimulai dulu';
            $lifecycleResult = $results[$lifecycleFirst ? 0 : 1];
            $updateResult = $results[$lifecycleFirst ? 1 : 0];
            $this->assertNoDeadlock($results);
            $this->assertInvariant();
            $this->assertTrue($lifecycleResult['ok'], "{$label}: ".json_encode($results));

            if ($updateResult['ok']) {
                $this->assertSame(2, $mine->fresh()->revision, $label);
                $this->assertSame($this->ids([$a, $c]), $mine->items()->pluck('asset_id')->map(fn (string $id): string => strtolower($id))->sort()->values()->all(), $label);
            } else {
                $this->assertSame(PurchaseOrderException::REASON_ASSET_IN_ACTIVE_PO, $updateResult['exception']['reason'], $label.': '.json_encode($results));
                $this->assertSame(1, $mine->fresh()->revision, $label);
                $this->assertSame([$a->id], $mine->items()->pluck('asset_id')->all(), $label);
            }

            $this->assertSame($other->id, $this->marker($c), $label);
        }
    }

    // =========================================================================================================
    // M85 -- Buat/Ubah Draft [b,a] lawan moveMany [a,b]
    // =========================================================================================================

    /**
     * M85: pemindah massal mengunci [a,b] EKSKLUSIF terurut; Buat Draft dengan masukan [b,a] mengunci BERSAMA terurut juga.
     * Penahan memegang a; moveMany dulu di antrean, lalu penulis Draft. Tanpa 1213; keduanya sukses. Mutasi (lokal): penulis
     * Draft mengunci menurut urutan masukan [b,a] (tanpa pengurutan) -> memegang b BERSAMA selagi menunggu a, sementara moveMany
     * memegang a lalu meminta b EKSKLUSIF -> siklus 1213.
     */
    public function test_m85_creating_a_draft_with_reversed_input_against_a_bulk_move_never_deadlocks(): void
    {
        [$a, $b] = $this->assets(2);
        $item = fn (Asset $asset): array => ['asset_id' => $asset->id, 'to_location_id' => $this->r2->id, 'master_transfer_reason_id' => $this->reason->id, 'expected_location_id' => $this->r1->id];

        $results = $this->holdingAssets([$a], function () use ($a, $b, $item): array {
            $handles = [$this->startWorker('move_many', ['tenant_id' => $this->sy->id, 'user_id' => $this->admin->id, 'items' => [$item($a), $item($b)]])];
            $this->waitUntilBlocked(1);
            $handles[] = $this->startWorker('po_create_draft', ['tenant_id' => $this->sy->id, 'user_id' => $this->admin->id, 'mitra_id' => $this->vendor->id, 'items' => $this->items([$b, $a])]);
            $this->waitUntilBlocked(2);

            return $handles;
        });

        $this->assertNoDeadlock($results);
        $this->assertTrue($results[0]['ok'] && ! $results[0]['data']['process_failure'], json_encode($results));
        $this->assertCount(2, $results[0]['data']['moved'], json_encode($results));
        $this->assertTrue($results[1]['ok'], json_encode($results));
        $this->assertSame(1, PurchaseOrder::query()->count());
        $this->assertInvariant();
    }

    /**
     * M85b: sama seperti M85, tetapi UBAH Draft (set baru [b,a]).
     */
    public function test_m85b_updating_a_draft_with_reversed_input_against_a_bulk_move_never_deadlocks(): void
    {
        [$a, $b, $c] = $this->assets(3);
        $order = $this->draft([$c]);
        $item = fn (Asset $asset): array => ['asset_id' => $asset->id, 'to_location_id' => $this->r2->id, 'master_transfer_reason_id' => $this->reason->id, 'expected_location_id' => $this->r1->id];

        $results = $this->holdingAssets([$a], function () use ($a, $b, $order, $item): array {
            $handles = [$this->startWorker('move_many', ['tenant_id' => $this->sy->id, 'user_id' => $this->admin->id, 'items' => [$item($a), $item($b)]])];
            $this->waitUntilBlocked(1);
            $handles[] = $this->startWorker('po_update_draft', ['tenant_id' => $this->sy->id, 'user_id' => $this->admin->id, 'po_id' => $order->id, 'mitra_id' => $this->vendor->id, 'items' => $this->items([$b, $a]), 'expected_revision' => 1]);
            $this->waitUntilBlocked(2);

            return $handles;
        });

        $this->assertNoDeadlock($results);
        $this->assertTrue($results[1]['ok'], json_encode($results));
        $this->assertSame(2, $order->fresh()->revision);
        $this->assertInvariant();
    }

    // =========================================================================================================
    // M86 / M87 -- atomik dan lapis terakhir
    // =========================================================================================================

    /**
     * M86: klaim gagal di aset TERAKHIR (c sudah diklaim PO lain): `asset_in_active_po`, SEMUA kolom a dan b tetap null,
     * baris tanpa klaim, PO tetap Draft, revisi tetap. Mutasi (lokal): pemeriksaan-dulu dibuang dan tiap aset ditulis dalam
     * transaksi sendiri (commit per aset) -> a dan b terklaim sebagian = merah.
     */
    public function test_m86_a_claim_that_fails_on_the_last_asset_leaves_no_partial_claim(): void
    {
        [$a, $b, $c] = $this->assets(3);
        $mine = $this->draft([$a, $b, $c]);
        $other = $this->draft([$c]);
        $this->probe()->move($other, PurchaseOrderStatus::Terbit, $this->admin);

        try {
            $this->probe()->move($mine, PurchaseOrderStatus::Terbit, $this->admin);
            $this->fail('Klaim seharusnya ditolak.');
        } catch (PurchaseOrderException $e) {
            $this->assertSame(PurchaseOrderException::REASON_ASSET_IN_ACTIVE_PO, $e->reason);
        }

        $this->assertSame([null, null, $other->id], [$this->marker($a), $this->marker($b), $this->marker($c)]);
        $this->assertSame(0, DB::table('purchase_order_items')->where('purchase_order_id', $mine->id)->whereNotNull('active_asset_id')->count());
        $this->assertSame([PurchaseOrderStatus::Draft, 1], [$mine->fresh()->status, $mine->fresh()->revision]);
        $this->assertInvariant();
    }

    /**
     * M88: inti Lifecycle menolak berjalan di luar transaksi (kunci aset tidak boleh dilepas seketika di autocommit).
     * Grup `mysql` tidak membungkus test dalam transaksi, jadi tingkat transaksinya 0. Mutasi: penjaga tingkat transaksi dibuang.
     */
    public function test_m88_the_lifecycle_core_refuses_to_run_outside_a_transaction(): void
    {
        [$a] = $this->assets(1);
        $draft = $this->draft([$a]);
        $this->assertSame(0, DB::transactionLevel());

        try {
            $this->probe()->moveLocked($draft->id, PurchaseOrderStatus::Terbit, 1, $this->admin, $this->ids([$a]));
            $this->fail('Inti tanpa transaksi seharusnya ditolak.');
        } catch (PurchaseOrderException $e) {
            $this->assertNull($e->reason);
            $this->assertStringContainsString('di dalam transaksi', $e->getMessage());
        }

        $this->assertNull($this->marker($a));
        $this->assertSame(PurchaseOrderStatus::Draft, $draft->fresh()->status);
    }

    /**
     * Checkpoint 6.6c, M103: aturan Perihal dan Rencana dijalankan di luar transaksi dan tanpa query, jadi pernyataan
     * BERKUNCI pertama di transaksi penulis Draft tetap pembacaan `assets` berkunci bersama, untuk Buat DAN Ubah dengan
     * isian baru (urutan kunci tidak berubah, G-235/M66b). Mutasi (lokal): bacaan `PurchaseOrder::find()` tanpa kunci
     * sebelum kunci aset di `create()` -> pernyataan pertama bukan `assets` = merah.
     */
    public function test_m103_the_first_locked_statement_in_the_draft_writer_transaction_is_the_shared_asset_read(): void
    {
        [$a, $b] = $this->assets(2);
        $statements = [];

        DB::listen(function ($query) use (&$statements): void {
            $statements[] = strtolower($query->sql);
        });
        Event::listen(TransactionBeginning::class, function () use (&$statements): void {
            $statements[] = 'begin';
        });

        $header = ['subject' => 'Perihal MySQL', 'planned_start_date' => '2025-12-08', 'planned_end_date' => '2025-12-19'];
        $order = app(PurchaseOrderWriter::class)->create(['po_type' => 'rutin', 'mitra_id' => $this->vendor->id, ...$header, 'items' => $this->items([$a, $b])], null, $this->admin);
        $createLog = $statements;
        $statements = [];
        $order = app(PurchaseOrderWriter::class)->updateDraft($order, ['mitra_id' => $this->vendor->id, ...$header, 'subject' => 'Perihal MySQL 2', 'items' => $this->items([$a, $b])], null, 1, $this->admin);

        foreach (['create' => $createLog, 'update' => $statements] as $name => $log) {
            $firstBegin = array_search('begin', $log, true);
            $this->assertNotFalse($firstBegin, "Transaksi {$name} tidak terekam.");
            // Transaksi penulis = BEGIN terakhir sebelum pernyataan pertama yang menyentuh purchase_orders/assets berkunci.
            $inside = array_slice($log, (int) $firstBegin + 1);
            $this->assertStringContainsString('from `assets`', $inside[0], "Pernyataan pertama transaksi {$name}");
            $this->assertMatchesRegularExpression('/for share|lock in share mode/', $inside[0], "Pernyataan pertama transaksi {$name} harus berkunci bersama");
        }

        $this->assertSame(['Perihal MySQL 2', 2], [$order->fresh()->subject, $order->fresh()->revision]);
    }

    /**
     * M87: pemeriksaan kolom dimatikan (probe tanpa `assertClaimable`): dua klaim aset yang sama berurutan, yang kedua kena
     * galat 1062 `poi_active_asset_unique` dan DIPETAKAN ke `asset_in_active_po` lewat PESAN ASLI MySQL. Mutasi (lokal): pemeta
     * hanya mengenali pesan SQLite -> `QueryException` mentah = merah.
     */
    public function test_m87_the_unique_index_violation_is_mapped_from_the_real_mysql_message(): void
    {
        [$a] = $this->assets(1);
        $second = $this->draft([$a]);
        $first = $this->draft([$a]);
        $this->probe()->move($first, PurchaseOrderStatus::Terbit, $this->admin);

        try {
            app(PurchaseOrderLifecycleUncheckedProbe::class)->move($second, PurchaseOrderStatus::Terbit, $this->admin);
            $this->fail('Klaim kedua seharusnya ditolak UNIQUE.');
        } catch (PurchaseOrderException $e) {
            $this->assertSame(PurchaseOrderException::REASON_ASSET_IN_ACTIVE_PO, $e->reason);
        }

        $this->assertSame($first->id, $this->marker($a));
        $this->assertSame(PurchaseOrderStatus::Draft, $second->fresh()->status);
        $this->assertInvariant();
    }
}
