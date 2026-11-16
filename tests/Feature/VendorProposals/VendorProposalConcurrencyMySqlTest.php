<?php

namespace Tests\Feature\VendorProposals;

use App\Enums\PurchaseOrderStatus;
use App\Models\Asset;
use App\Models\MasterStatus;
use App\Models\Partner;
use App\Models\PurchaseOrder;
use App\Models\WorkSession;
use App\Support\PurchaseOrders\PurchaseOrderWriter;
use App\Support\VendorWork\VendorWorkRecorder;
use App\Support\WorkSessions\WorkSessionManager;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\BuildsConcurrencyWorld;
use Tests\Concerns\RequiresMySqlTestDatabase;
use Tests\Concerns\RunsConcurrentWorker;
use Tests\Support\PurchaseOrderLifecycleProbe;
use Tests\TestCase;

/**
 * Checkpoint 6.9a, M130 sampai M138 -- usulan status vendor (`VendorWorkRecorder::propose()`) dan pemutus (`VendorProposalDecider`)
 * dari proses PHP terpisah ke MySQL sungguhan (ADR-0013 butir 18, rencana 6.9a §3.3). Pola uji sama dengan M107-M126: penahan mengunci
 * satu baris, proses anak dimulai satu per satu dan ditunggu sampai BENAR-BENAR tertahan (`INNODB_TRX`), lalu penahan commit.
 *
 * BATAS JUJUR: antrean kunci InnoDB tidak dijamin FIFO antar proses; tiap test balapan dijalankan 5x berturut-turut (`--filter`).
 * SQLite tidak membuktikan urutan kunci; hanya test ini.
 */
#[Group('mysql')]
class VendorProposalConcurrencyMySqlTest extends TestCase
{
    use BuildsConcurrencyWorld, RequiresMySqlTestDatabase, RunsConcurrentWorker;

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

    private function assetId(string $assetNumber): string
    {
        return (string) DB::table('assets')->where('asset_number', $assetNumber)->value('id');
    }

    private function statusOfAsset(string $assetNumber): string
    {
        return (string) DB::table('assets')->where('asset_number', $assetNumber)->value('master_status_id');
    }

    private function parentStart(WorkSession $session, string $asset): void
    {
        $this->recorder()->start($session->id, $this->hash($session), $asset, $this->now());
    }

    /**
     * Mulai aset lalu usulkan ke status `$statusId` (penulis SUNGGUHAN, proses induk).
     */
    private function pending(WorkSession $session, string $asset, ?string $statusId = null): string
    {
        $this->parentStart($session, $asset);

        return $this->recorder()->propose($session->id, $this->hash($session), $asset, ['status_id' => $statusId ?? $this->statusOf('RUSAK_BERAT')->id], $this->now())->id;
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function startJob(WorkSession $session, string $asset): array
    {
        return ['vendor_work_start', ['tenant_id' => $this->sy->id, 'session_id' => $session->id, 'hash' => $this->hash($session), 'asset_number' => $asset]];
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function proposeJob(WorkSession $session, string $asset, string $statusId, ?int $lockWaitTimeout = null): array
    {
        return ['vendor_propose', ['tenant_id' => $this->sy->id, 'session_id' => $session->id, 'hash' => $this->hash($session), 'asset_number' => $asset, 'data' => ['status_id' => $statusId], ...($lockWaitTimeout === null ? [] : ['lock_wait_timeout' => $lockWaitTimeout])]];
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function decideJob(string $method, string $proposalId, bool $attempt = false, ?int $lockWaitTimeout = null): array
    {
        return ['vendor_proposal_decide', ['tenant_id' => $this->sy->id, 'method' => $method, 'proposal_id' => $proposalId, 'user_id' => $this->admin->id, 'note' => 'Catatan uji', 'attempt' => $attempt, ...($lockWaitTimeout === null ? [] : ['lock_wait_timeout' => $lockWaitTimeout])]];
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function cancelJob(PurchaseOrder $order, ?int $lockWaitTimeout = null): array
    {
        $revision = (int) DB::table('purchase_orders')->where('id', $order->id)->value('revision');

        return ['po_cancel', ['tenant_id' => $this->sy->id, 'po_id' => $order->id, 'user_id' => $this->admin->id, 'reason' => 'uji konkurensi', 'expected_revision' => $revision, ...($lockWaitTimeout === null ? [] : ['lock_wait_timeout' => $lockWaitTimeout])]];
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function editStatusJob(string $statusId): array
    {
        return ['edit_status', ['tenant_id' => $this->sy->id, 'status_id' => $statusId, 'attributes' => ['name' => 'Status Uji Diubah Admin']]];
    }

    /**
     * @param  list<array<string, mixed>>  $results
     */
    private function assertNoDeadlock(array $results): void
    {
        foreach ($results as $result) {
            $this->assertNotSame('40001', $result['exception']['sql_state'] ?? null, 'Deadlock (1213) tidak boleh terjadi: '.json_encode($results));
            $this->assertNotTrue($result['data']['process_failure'] ?? false, 'Kegagalan proses tidak boleh terjadi: '.json_encode($results));
        }
    }

    private function reasonOf(array $result): ?string
    {
        return $result['exception']['reason'] ?? null;
    }

    private function orderRow(PurchaseOrder $order): object
    {
        return DB::table('purchase_orders')->where('id', $order->id)->first();
    }

    private function proposalRow(string $id): object
    {
        return DB::table('vendor_status_proposals')->where('id', $id)->first();
    }

    private function followUpsOf(string $assetNumber): int
    {
        return DB::table('follow_up_items')->where('asset_id', $this->assetId($assetNumber))->count();
    }

    private function proposalsOf(string $assetNumber): int
    {
        return DB::table('vendor_status_proposals')->where('asset_id', $this->assetId($assetNumber))->count();
    }

    private function historiesOf(string $assetNumber): int
    {
        return DB::table('asset_status_histories')->where('asset_id', $this->assetId($assetNumber))->count();
    }

    /**
     * INVARIAN: slot terisi <=> usulan menunggu, dan tidak ada dua usulan menunggu untuk aset yang sama.
     */
    private function assertProposalInvariant(): void
    {
        $this->assertSame(0, DB::table('vendor_status_proposals')->where('decision', 'menunggu')->whereNull('pending_asset_id')->count());
        $this->assertSame(0, DB::table('vendor_status_proposals')->where('decision', '!=', 'menunggu')->whereNotNull('pending_asset_id')->count());
        $this->assertSame(0, DB::table('vendor_status_proposals')->where('decision', 'menunggu')->whereColumn('pending_asset_id', '!=', 'asset_id')->count());
        $this->assertCount(0, DB::table('vendor_status_proposals')->select('asset_id')->where('decision', 'menunggu')->groupBy('asset_id')->havingRaw('count(*) > 1')->get());
        // Setiap usulan yang diputuskan punya TEPAT satu Tindak Lanjut; yang menunggu tidak punya.
        $this->assertSame(0, DB::table('vendor_status_proposals as p')->leftJoin('follow_up_items as f', 'f.vendor_status_proposal_id', '=', 'p.id')->where('p.decision', '!=', 'menunggu')->whereNull('f.id')->count());
        $this->assertSame(0, DB::table('follow_up_items as f')->join('vendor_status_proposals as p', 'p.id', '=', 'f.vendor_status_proposal_id')->where('p.decision', 'menunggu')->count());
    }

    /**
     * M130: dua usul serentak untuk aset SAMA (penahan mengunci baris aset): satu menunggu, satu `proposal_pending`. Mutasi: pemeriksaan
     * slot dilewati -> UNIQUE `vsp_pending_asset_unique` menangkapnya (alasan sama, lapis terakhir); pemeriksaan DAN UNIQUE dibuang ->
     * dua baris menunggu.
     */
    public function test_m130_two_concurrent_proposals_for_the_same_asset_leave_one_pending(): void
    {
        ['session' => $session, 'assets' => $assets] = $this->world(1);
        $this->parentStart($session, $assets[0]);

        $results = $this->raceBehindRowLock('assets', $this->assetId($assets[0]), [
            $this->proposeJob($session, $assets[0], $this->statusOf('RUSAK_BERAT')->id),
            $this->proposeJob($session, $assets[0], $this->statusOf('RUSAK_RINGAN')->id),
        ]);

        $this->assertNoDeadlock($results);
        $json = json_encode($results);
        $this->assertSame([true, false], [$results[0]['ok'], $results[1]['ok']], $json);
        $this->assertSame('proposal_pending', $this->reasonOf($results[1]), $json);
        $this->assertSame(1, DB::table('vendor_status_proposals')->count());
        $this->assertSame('menunggu', DB::table('vendor_status_proposals')->value('decision'));
        $this->assertSame($this->statusOf('RUSAK_BERAT')->id, DB::table('vendor_status_proposals')->value('proposed_status_id'), 'Yang pertama di antrean menang.');
        $this->assertProposalInvariant();
    }

    /**
     * M131: dua Setujui serentak untuk usulan SAMA: satu riwayat, satu Tindak Lanjut, satu `already_decided`. Mutasi: cek `menunggu` pada
     * baris terkunci dibuang -> yang kedua gagal `same_status`, bukan `already_decided` (atau, tanpa kunci aset, dua riwayat).
     */
    public function test_m131_two_concurrent_approvals_write_one_history_and_one_follow_up(): void
    {
        ['session' => $session, 'assets' => $assets] = $this->world(1);
        $id = $this->pending($session, $assets[0]);

        $results = $this->raceBehindRowLock('assets', $this->assetId($assets[0]), [$this->decideJob('approve', $id), $this->decideJob('approve', $id)]);

        $this->assertNoDeadlock($results);
        $json = json_encode($results);
        $this->assertSame([true, false], [$results[0]['ok'], $results[1]['ok']], $json);
        $this->assertSame('already_decided', $this->reasonOf($results[1]), $json);
        $this->assertSame(1, $this->historiesOf($assets[0]));
        $this->assertSame(1, DB::table('follow_up_items')->count());
        $this->assertSame('disetujui', $this->proposalRow($id)->decision);
        $this->assertSame($this->statusOf('RUSAK_BERAT')->id, $this->statusOfAsset($assets[0]));
        $this->assertProposalInvariant();
    }

    /**
     * M132: Setujui lawan Tolak, dua urutan: tepat SATU keputusan menang; yang kedua `already_decided`; satu Tindak Lanjut. Mutasi: cek
     * `menunggu` dibuang -> penjaga model menolak sebagai galat tanpa alasan (bukan `already_decided`).
     */
    public function test_m132_approve_against_reject_in_both_queue_orders_decides_exactly_once(): void
    {
        foreach ([['approve', 'reject'], ['reject', 'approve']] as $queue) {
            ['session' => $session, 'assets' => $assets] = $this->world(1);
            $id = $this->pending($session, $assets[0]);
            $baseline = DB::table('follow_up_items')->count();

            $results = $this->raceBehindRowLock('assets', $this->assetId($assets[0]), [$this->decideJob($queue[0], $id), $this->decideJob($queue[1], $id)]);

            $this->assertNoDeadlock($results);
            $json = implode('>', $queue).' '.json_encode($results);
            $this->assertSame([true, false], [$results[0]['ok'], $results[1]['ok']], $json);
            $this->assertSame('already_decided', $this->reasonOf($results[1]), $json);
            $this->assertSame($queue[0] === 'approve' ? 'disetujui' : 'ditolak', $this->proposalRow($id)->decision, $json);
            $this->assertSame($queue[0] === 'approve' ? 1 : 0, $this->historiesOf($assets[0]), $json);
            $this->assertSame($baseline + 1, DB::table('follow_up_items')->count(), $json);
            $this->assertProposalInvariant();
        }
    }

    /**
     * M133' (diperbarui 6.9b-1, was M133): Setujui lawan Batal PO, dua urutan. Setujui dulu: status berubah, lalu PO batal. Batal dulu:
     * usulan sudah DITOLAK OTOMATIS di transaksi Batal, jadi Setujui = `already_decided` (bukan lagi `po_not_active`), nol riwayat, tepat
     * satu Tindak Lanjut, penanda `po_dibatalkan`. Mutasi: penolakan otomatis dibuang dari Batal -> Batal-dulu kembali `po_not_active`.
     */
    public function test_m133_approve_against_cancel_in_both_queue_orders(): void
    {
        foreach ([['approve', 'cancel'], ['cancel', 'approve']] as $queue) {
            ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->world(1);
            $id = $this->pending($session, $assets[0]);
            $jobs = array_map(fn (string $kind): array => $kind === 'approve' ? $this->decideJob('approve', $id) : $this->cancelJob($order), $queue);

            $results = $this->raceBehindRowLock('assets', $this->assetId($assets[0]), $jobs);

            $this->assertNoDeadlock($results);
            $json = implode('>', $queue).' '.json_encode($results);

            if ($queue[0] === 'approve') {
                $this->assertSame([true, true], [$results[0]['ok'], $results[1]['ok']], $json);
                $this->assertSame($this->statusOf('RUSAK_BERAT')->id, $this->statusOfAsset($assets[0]), $json);
                $this->assertSame(1, $this->historiesOf($assets[0]), $json);
                $this->assertSame('disetujui', $this->proposalRow($id)->decision, $json);
            } else {
                $this->assertSame([true, false], [$results[0]['ok'], $results[1]['ok']], $json);
                $this->assertSame('already_decided', $this->reasonOf($results[1]), $json);
                $this->assertSame($this->statusOf('BAIK')->id, $this->statusOfAsset($assets[0]), $json);
                $this->assertSame(0, $this->historiesOf($assets[0]), $json);
                $this->assertSame('ditolak', $this->proposalRow($id)->decision, $json);
                $this->assertSame('po_dibatalkan', $this->proposalRow($id)->auto_rejection, $json);
                $this->assertSame(1, $this->followUpsOf($assets[0]), $json);
            }

            $this->assertSame('dibatalkan', $this->orderRow($order)->status, $json);
            $this->assertNull(DB::table('assets')->where('id', $this->assetId($assets[0]))->value('active_purchase_order_id'));
            $this->assertProposalInvariant();
        }
    }

    /**
     * M134' (diperbarui 6.9b-1, was M134): Usul lawan Batal PO, dua urutan, tanpa 1213. Usul dulu: usulan tersimpan lalu DITOLAK OTOMATIS oleh
     * Batal (penanda `po_dibatalkan`, satu Tindak Lanjut). Batal dulu: `session_ended`, nol baris.
     * Mutasi: penulis usul mengunci SESI sebelum aset -> proses tidak tertahan di penahan aset (waitUntilBlocked gagal) atau 1213.
     */
    public function test_m134_propose_against_cancel_in_both_queue_orders(): void
    {
        foreach ([['propose', 'cancel'], ['cancel', 'propose']] as $queue) {
            ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->world(1);
            $this->parentStart($session, $assets[0]);
            $jobs = array_map(fn (string $kind): array => $kind === 'propose' ? $this->proposeJob($session, $assets[0], $this->statusOf('RUSAK_BERAT')->id) : $this->cancelJob($order), $queue);

            $results = $this->raceBehindRowLock('assets', $this->assetId($assets[0]), $jobs);

            $this->assertNoDeadlock($results);
            $json = implode('>', $queue).' '.json_encode($results);

            if ($queue[0] === 'propose') {
                $this->assertSame([true, true], [$results[0]['ok'], $results[1]['ok']], $json);
                $this->assertSame(1, $this->proposalsOf($assets[0]), $json);
                $this->assertSame('ditolak', DB::table('vendor_status_proposals')->value('decision'), $json);
                $this->assertSame('po_dibatalkan', DB::table('vendor_status_proposals')->value('auto_rejection'), $json);
                $this->assertSame(1, $this->followUpsOf($assets[0]), $json);
            } else {
                $this->assertSame([true, false], [$results[0]['ok'], $results[1]['ok']], $json);
                $this->assertSame('session_ended', $this->reasonOf($results[1]), $json);
                $this->assertSame(0, $this->proposalsOf($assets[0]), $json);
            }

            $this->assertSame('dibatalkan', $this->orderRow($order)->status, $json);
            $this->assertProposalInvariant();
        }
    }

    /**
     * M135: Usul lawan Setujui usulan LAMA, aset sama, dua urutan. Setujui dulu: usulan lama selesai, usulan baru lolos (dua baris).
     * Usul dulu: `proposal_pending` (usulan lama masih menunggu), lalu Setujui sukses. Tanpa 1213.
     */
    public function test_m135_propose_against_approving_the_old_proposal_in_both_queue_orders(): void
    {
        foreach ([['approve', 'propose'], ['propose', 'approve']] as $queue) {
            ['session' => $session, 'assets' => $assets] = $this->world(1);
            $old = $this->pending($session, $assets[0]);
            $jobs = array_map(fn (string $kind): array => $kind === 'approve' ? $this->decideJob('approve', $old) : $this->proposeJob($session, $assets[0], $this->statusOf('RUSAK_RINGAN')->id), $queue);

            $results = $this->raceBehindRowLock('assets', $this->assetId($assets[0]), $jobs);

            $this->assertNoDeadlock($results);
            $json = implode('>', $queue).' '.json_encode($results);
            $this->assertSame('disetujui', $this->proposalRow($old)->decision, $json);

            if ($queue[0] === 'approve') {
                $this->assertSame([true, true], [$results[0]['ok'], $results[1]['ok']], $json);
                $this->assertSame(2, $this->proposalsOf($assets[0]), $json);
                $this->assertSame(1, DB::table('vendor_status_proposals')->where('asset_id', $this->assetId($assets[0]))->where('decision', 'menunggu')->count(), $json);
            } else {
                $this->assertSame([false, true], [$results[0]['ok'], $results[1]['ok']], $json);
                $this->assertSame('proposal_pending', $this->reasonOf($results[0]), $json);
                $this->assertSame(1, $this->proposalsOf($assets[0]), $json);
            }

            $this->assertProposalInvariant();
        }
    }

    /**
     * M136: Setujui lawan Mulai vendor (aset LAIN, PO sama), dua urutan, tanpa 1213: Mulai mengunci SEMUA aset PO terurut lalu PO dan sesi;
     * pemutus hanya aset dan usulan. Mutasi: pemutus mengunci PO eksklusif sebelum aset -> pemutus tidak tertahan di penahan aset / 1213.
     */
    public function test_m136_approve_against_a_start_on_another_asset_of_the_same_order_in_both_queue_orders(): void
    {
        foreach ([['approve', 'start'], ['start', 'approve']] as $queue) {
            ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->world(3);
            $id = $this->pending($session, $assets[0]);
            $jobs = array_map(fn (string $kind): array => $kind === 'approve' ? $this->decideJob('approve', $id) : $this->startJob($session, $assets[1]), $queue);

            $results = $this->raceBehindRowLock('assets', $this->assetId($assets[0]), $jobs);

            $this->assertNoDeadlock($results);
            $json = implode('>', $queue).' '.json_encode($results);
            $this->assertSame([true, true], [$results[0]['ok'], $results[1]['ok']], $json);
            $this->assertSame('disetujui', $this->proposalRow($id)->decision, $json);
            $this->assertSame(1, DB::table('vendor_work_items')->join('assets', 'assets.id', '=', 'vendor_work_items.asset_id')->where('assets.asset_number', $assets[1])->count(), $json);
            $this->assertSame('dalam_pengerjaan', $this->orderRow($order)->status, $json);
            $this->assertProposalInvariant();
        }
    }

    /**
     * M137: Setujui lawan Admin mengedit baris `master_statuses` TUJUAN (penahan mengunci baris status; INSERT riwayat memasang kunci
     * bersama di sana), dua urutan; dan varian Usul lawan Admin. Hasil sah hanya dua: selesai, atau `process_failure` (1213/1205 dijawab
     * "coba lagi", bukan 500) dengan SEMUA tulisan digulung. Tidak boleh ada galat lain dan tidak boleh keadaan separuh jadi.
     */
    public function test_m137_approve_and_propose_against_an_admin_editing_the_target_status(): void
    {
        foreach ([['approve', 'edit'], ['edit', 'approve']] as $queue) {
            ['session' => $session, 'assets' => $assets] = $this->world(1);
            $custom = MasterStatus::factory()->create(['name' => 'Status Uji '.Str::random(6)]);
            $id = $this->pending($session, $assets[0], $custom->id);
            $jobs = array_map(fn (string $kind): array => $kind === 'approve' ? $this->decideJob('approve', $id, attempt: true) : $this->editStatusJob($custom->id), $queue);

            $results = $this->raceBehindRowLock('master_statuses', $custom->id, $jobs);

            $json = 'setujui '.implode('>', $queue).' '.json_encode($results);

            foreach ($results as $result) {
                $this->assertTrue($result['ok'], $json);
            }

            $approve = $results[array_search('approve', $queue, true)]['data'];

            if ($approve['process_failure']) {
                $this->assertSame('menunggu', $this->proposalRow($id)->decision, $json);
                $this->assertSame($this->statusOf('BAIK')->id, $this->statusOfAsset($assets[0]), $json);
                $this->assertSame(0, $this->historiesOf($assets[0]), $json);
                $this->assertSame(0, $this->followUpsOf($assets[0]), $json);
            } else {
                $this->assertSame('disetujui', $this->proposalRow($id)->decision, $json);
                $this->assertSame($custom->id, $this->statusOfAsset($assets[0]), $json);
                $this->assertSame(1, $this->historiesOf($assets[0]), $json);
                $this->assertSame(1, $this->followUpsOf($assets[0]), $json);
            }

            $this->assertProposalInvariant();
        }

        foreach ([['propose', 'edit'], ['edit', 'propose']] as $queue) {
            ['session' => $session, 'assets' => $assets] = $this->world(1);
            $custom = MasterStatus::factory()->create(['name' => 'Status Uji '.Str::random(6)]);
            $this->parentStart($session, $assets[0]);
            $jobs = array_map(fn (string $kind): array => $kind === 'propose' ? $this->proposeJob($session, $assets[0], $custom->id) : $this->editStatusJob($custom->id), $queue);
            $before = $this->proposalsOf($assets[0]);

            $results = $this->raceBehindRowLock('master_statuses', $custom->id, $jobs);

            $json = 'usul '.implode('>', $queue).' '.json_encode($results);
            $propose = $results[array_search('propose', $queue, true)];
            $edit = $results[array_search('edit', $queue, true)];
            $this->assertTrue($edit['ok'], $json);

            if ($propose['ok']) {
                $this->assertSame($before + 1, $this->proposalsOf($assets[0]), $json);
            } else {
                // Satu-satunya kegagalan yang sah: korban deadlock/batas tunggu (jawaban "coba lagi"); tidak ada baris.
                $this->assertContains($propose['exception']['sql_state'] ?? null, ['40001', 'HY000'], $json);
                $this->assertSame($before, $this->proposalsOf($assets[0]), $json);
            }

            $this->assertProposalInvariant();
        }
    }

    /**
     * M137b (varian 1205 deterministik, pola M20): penahan memegang kunci X baris `master_statuses` TUJUAN lebih lama daripada batas
     * tunggu kunci job Setujui (2 detik, diturunkan per sesi di anak). INSERT riwayat memasang kunci bersama lewat kunci asing di
     * baris itu, jadi kena 1205 SESUDAH aset dikunci dan savepoint `change()` dibuka. Hasil yang dibuktikan: kegagalan dikenali
     * `ConcurrencyFailure` (`process_failure` = true, jawaban "coba lagi"), dan SEMUA tulisan digulung: savepoint `change()` DAN
     * transaksi luar (status aset, riwayat, usulan tetap menunggu dengan slot terisi, nol Tindak Lanjut). Mutasi: `attempt` dibuang ->
     * galat 1205 mentah (`ok` = false); pemutus menelan galat dan commit separuh -> invarian/riwayat berubah.
     */
    public function test_m137b_a_lock_wait_timeout_on_the_target_status_rolls_everything_back_as_a_retry(): void
    {
        if (! $this->canObserveLockWaits()) {
            $this->markTestSkipped('Butuh hak PROCESS untuk mengamati lock wait (INNODB_TRX).');
        }

        ['session' => $session, 'assets' => $assets] = $this->world(1);
        $custom = MasterStatus::factory()->create(['name' => 'Status Uji '.Str::random(6)]);
        $id = $this->pending($session, $assets[0], $custom->id);
        $before = $this->proposalRow($id);
        $job = $this->decideJob('approve', $id, attempt: true, lockWaitTimeout: 2);

        $holder = $this->extraConnection('mysql_holder');
        $holder->beginTransaction();
        $holder->table('master_statuses')->where('id', $custom->id)->lockForUpdate()->get();

        try {
            $handle = $this->startWorker($job[0], $job[1]);
            $this->waitUntilBlocked(1, 15);
            // Tahan melewati batas tunggu anak (2 detik) sebelum dilepas.
            $result = $this->collectWorker($handle);
        } finally {
            $holder->commit();
        }

        $json = json_encode($result);
        $this->assertTrue($result['ok'], $json);
        $this->assertTrue($result['data']['process_failure'], 'Batas tunggu kunci (1205) harus dikenali sebagai kegagalan proses: '.$json);
        $this->assertEquals($before, $this->proposalRow($id), 'Usulan tetap menunggu dengan slot terisi.');
        $this->assertSame($this->statusOf('BAIK')->id, $this->statusOfAsset($assets[0]), 'Status aset tidak berubah.');
        $this->assertSame(0, $this->historiesOf($assets[0]), 'Riwayat status tidak ada (savepoint change() dan transaksi luar digulung).');
        $this->assertSame(0, $this->followUpsOf($assets[0]));
        $this->assertProposalInvariant();

        // Kontrol positif: sesudah penahan lepas, Setujui yang sama berhasil.
        $retry = $this->raceBehindRowLock('assets', $this->assetId($assets[0]), [$this->decideJob('approve', $id, attempt: true)]);
        $this->assertTrue($retry[0]['ok'], json_encode($retry));
        $this->assertFalse($retry[0]['data']['process_failure'], json_encode($retry));
        $this->assertSame('disetujui', $this->proposalRow($id)->decision);
        $this->assertSame(1, $this->historiesOf($assets[0]));
    }

    /**
     * Semua usulan ini sudah ditolak otomatis (penanda `po_dibatalkan`), slot kosong, tepat satu Tindak Lanjut tiap usulan.
     *
     * @param  list<string>  $proposalIds
     */
    private function assertAutoRejected(array $proposalIds, string $json): void
    {
        foreach ($proposalIds as $id) {
            $row = $this->proposalRow($id);
            $this->assertSame('ditolak', $row->decision, $json);
            $this->assertSame('po_dibatalkan', $row->auto_rejection, $json);
            $this->assertNull($row->pending_asset_id, $json);
            $this->assertSame(1, DB::table('follow_up_items')->where('vendor_status_proposal_id', $id)->count(), $json);
        }
    }

    /**
     * M141: Batal (3 usulan di 3 aset) lawan Setujui usulan aset TENGAH, dua urutan (penahan mengunci baris aset tengah). Setujui dulu: satu
     * disetujui (riwayat 1) + dua otomatis. Batal dulu: tiga otomatis, Setujui = `already_decided`, riwayat 0. Tanpa 1213; invarian.
     * Mutasi: penolak dipanggil SEBELUM semua aset terkunci -> `LogicException` (aset tak terkunci) atau 1213 / urutan terbalik.
     */
    public function test_m141_cancel_with_three_proposals_against_approving_the_middle_one_in_both_queue_orders(): void
    {
        foreach ([['approve', 'cancel'], ['cancel', 'approve']] as $queue) {
            ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->world(3);
            $ids = array_map(fn (string $asset): string => $this->pending($session, $asset), $assets);
            $jobs = array_map(fn (string $kind): array => $kind === 'approve' ? $this->decideJob('approve', $ids[1]) : $this->cancelJob($order), $queue);

            $results = $this->raceBehindRowLock('assets', $this->assetId($assets[1]), $jobs);

            $this->assertNoDeadlock($results);
            $json = implode('>', $queue).' '.json_encode($results);

            if ($queue[0] === 'approve') {
                $this->assertSame([true, true], [$results[0]['ok'], $results[1]['ok']], $json);
                $this->assertSame('disetujui', $this->proposalRow($ids[1])->decision, $json);
                $this->assertSame(1, $this->historiesOf($assets[1]), $json);
                $this->assertAutoRejected([$ids[0], $ids[2]], $json);
            } else {
                $this->assertSame([true, false], [$results[0]['ok'], $results[1]['ok']], $json);
                $this->assertSame('already_decided', $this->reasonOf($results[1]), $json);
                $this->assertSame(0, $this->historiesOf($assets[1]), $json);
                $this->assertAutoRejected($ids, $json);
            }

            $this->assertSame('dibatalkan', $this->orderRow($order)->status, $json);
            $this->assertProposalInvariant();
        }
    }

    /**
     * M142: Batal lawan Usul pada aset yang BELUM berusulan (sudah dimulai), dua urutan. Usul dulu: satu baris, ditolak otomatis + satu
     * Tindak Lanjut. Batal dulu: `session_ended`, nol baris. Tanpa 1213.
     */
    public function test_m142_cancel_against_a_first_proposal_in_both_queue_orders(): void
    {
        foreach ([['propose', 'cancel'], ['cancel', 'propose']] as $queue) {
            ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->world(2);
            $this->parentStart($session, $assets[0]);
            $jobs = array_map(fn (string $kind): array => $kind === 'propose' ? $this->proposeJob($session, $assets[0], $this->statusOf('RUSAK_BERAT')->id) : $this->cancelJob($order), $queue);

            $results = $this->raceBehindRowLock('assets', $this->assetId($assets[0]), $jobs);

            $this->assertNoDeadlock($results);
            $json = implode('>', $queue).' '.json_encode($results);

            if ($queue[0] === 'propose') {
                $this->assertSame([true, true], [$results[0]['ok'], $results[1]['ok']], $json);
                $this->assertAutoRejected([$results[0]['data']['proposal_id']], $json);
            } else {
                $this->assertSame([true, false], [$results[0]['ok'], $results[1]['ok']], $json);
                $this->assertSame('session_ended', $this->reasonOf($results[1]), $json);
                $this->assertSame(0, $this->proposalsOf($assets[0]), $json);
            }

            $this->assertSame('dibatalkan', $this->orderRow($order)->status, $json);
            $this->assertProposalInvariant();
        }
    }

    /**
     * M143: Batal lawan Tolak MANUAL usulan yang sama, dua urutan. Tolak dulu: penanda NULL, Batal tidak menyentuhnya. Batal dulu: Tolak =
     * `already_decided`. Tepat satu Tindak Lanjut per usulan. BATAS JUJUR: pemeriksaan `menunggu` ulang di penolak (sesudah kunci utama) adalah
     * lapis pertahanan yang TIDAK terjangkau balapan ini: Batal mengunci aset SEBELUM bacaan penemuan, jadi bacaan itu sudah melihat keputusan
     * Tolak yang commit lebih dulu (membuang pemeriksaan itu diperkirakan tetap hijau; BELUM dibuktikan dengan mutasi yang tercatat); lapis berikutnya UNIQUE `fui_proposal_unique`.
     */
    public function test_m143_cancel_against_a_manual_reject_in_both_queue_orders(): void
    {
        foreach ([['reject', 'cancel'], ['cancel', 'reject']] as $queue) {
            ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->world(1);
            $id = $this->pending($session, $assets[0]);
            $jobs = array_map(fn (string $kind): array => $kind === 'reject' ? $this->decideJob('reject', $id) : $this->cancelJob($order), $queue);

            $results = $this->raceBehindRowLock('assets', $this->assetId($assets[0]), $jobs);

            $this->assertNoDeadlock($results);
            $json = implode('>', $queue).' '.json_encode($results);

            if ($queue[0] === 'reject') {
                $this->assertSame([true, true], [$results[0]['ok'], $results[1]['ok']], $json);
                $this->assertNull($this->proposalRow($id)->auto_rejection, $json);
                $this->assertSame('ditolak', $this->proposalRow($id)->decision, $json);
            } else {
                $this->assertSame([true, false], [$results[0]['ok'], $results[1]['ok']], $json);
                $this->assertSame('already_decided', $this->reasonOf($results[1]), $json);
                $this->assertSame('po_dibatalkan', $this->proposalRow($id)->auto_rejection, $json);
            }

            $this->assertSame(1, $this->followUpsOf($assets[0]), $json);
            $this->assertSame('dibatalkan', $this->orderRow($order)->status, $json);
            $this->assertProposalInvariant();
        }
    }

    /**
     * M144: Batal (usulan menunggu di aset 0) lawan Mulai vendor pada aset LAIN PO yang sama, dua urutan, tanpa 1213. Hasil sah: Batal selalu
     * sukses; Mulai sukses (bila lebih dulu) atau ditolak karena sesi sudah ditutup; usulan selalu ditolak otomatis.
     */
    public function test_m144_cancel_against_a_start_on_another_asset_in_both_queue_orders(): void
    {
        foreach ([['start', 'cancel'], ['cancel', 'start']] as $queue) {
            ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->world(2);
            $id = $this->pending($session, $assets[0]);
            $jobs = array_map(fn (string $kind): array => $kind === 'start' ? $this->startJob($session, $assets[1]) : $this->cancelJob($order), $queue);

            $results = $this->raceBehindRowLock('assets', $this->assetId($assets[0]), $jobs);

            $this->assertNoDeadlock($results);
            $json = implode('>', $queue).' '.json_encode($results);
            $cancel = $results[array_search('cancel', $queue, true)];
            $start = $results[array_search('start', $queue, true)];
            $this->assertTrue($cancel['ok'], $json);

            if ($queue[0] === 'start') {
                $this->assertTrue($start['ok'], $json);
            } else {
                $this->assertFalse($start['ok'], $json);
                $this->assertSame('session_ended', $this->reasonOf($start), $json);
                $this->assertSame(0, DB::table('vendor_work_items')->where('asset_id', $this->assetId($assets[1]))->count(), $json);
            }

            $this->assertAutoRejected([$id], $json);
            $this->assertSame('dibatalkan', $this->orderRow($order)->status, $json);
            $this->assertProposalInvariant();
        }
    }

    /**
     * M145: Batal sementara penahan memegang kunci X baris `master_statuses` TUJUAN usulan (`lock_wait_timeout` 2 detik) tetap SUKSES: penolak
     * tidak menyentuh `master_statuses` (UPDATE usulan tidak mengubah kolom kunci asing status; Tindak Lanjut tidak ber-FK ke status).
     * Mutasi: penolak membaca baris status dengan `sharedLock` -> Batal 1205 (`ok` = false).
     */
    public function test_m145_cancel_succeeds_while_the_target_status_row_is_locked_by_another_session(): void
    {
        ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->world(1);
        $custom = MasterStatus::factory()->create(['name' => 'Status Uji '.Str::random(6)]);
        $id = $this->pending($session, $assets[0], $custom->id);
        $job = $this->cancelJob($order, 2);

        $holder = $this->extraConnection('mysql_holder');
        $holder->beginTransaction();
        $holder->table('master_statuses')->where('id', $custom->id)->lockForUpdate()->get();

        try {
            $result = $this->collectWorker($this->startWorker($job[0], $job[1]));
        } finally {
            $holder->commit();
        }

        $json = json_encode($result);
        $this->assertTrue($result['ok'], 'Batal tidak boleh tertahan baris status tujuan: '.$json);
        $this->assertAutoRejected([$id], $json);
        $this->assertSame('dibatalkan', $this->orderRow($order)->status, $json);
        $this->assertProposalInvariant();
    }

    /**
     * M146: Batal PO1 ditahan SESUDAH menolak usulan (penahan memegang baris `work_sessions` PO1; sesi dikunci paling akhir), lalu Usul di
     * PO2 (dibuat sesudah PO1, uuid7 lebih besar) dengan `lock_wait_timeout` 2 detik harus SELESAI selagi Batal masih tertahan: bacaan
     * penemuan usulan tanpa kunci (K16). Mutasi: `where('purchase_order_id')->lockForUpdate()` sebagai penemuan -> kunci rentang
     * `vsp_po_created_idx` menahan sisipan Usul PO2 -> 1205 (`ok` = false).
     */
    public function test_m146_a_proposal_in_another_order_completes_while_a_cancel_is_held_after_rejecting(): void
    {
        if (! $this->canObserveLockWaits()) {
            $this->markTestSkipped('Butuh hak PROCESS untuk mengamati lock wait (INNODB_TRX).');
        }

        ['order' => $order1, 'session' => $session1, 'assets' => $assets1] = $this->world(2);
        $id1 = $this->pending($session1, $assets1[0]);
        usleep(5000);
        ['order' => $order2, 'session' => $session2, 'assets' => $assets2] = $this->world(2);
        $this->parentStart($session2, $assets2[0]);
        $this->assertGreaterThan(0, strcmp($order2->id, $order1->id), 'Prasyarat: PO2 dibuat sesudah PO1 (uuid7 lebih besar).');

        $holder = $this->extraConnection('mysql_holder');
        $holder->beginTransaction();
        $holder->table('work_sessions')->where('id', $session1->id)->lockForUpdate()->get();

        try {
            $cancelJob = $this->cancelJob($order1);
            $cancel = $this->startWorker($cancelJob[0], $cancelJob[1]);
            $this->waitUntilBlocked(1, 20);

            $proposeJob = $this->proposeJob($session2, $assets2[0], $this->statusOf('RUSAK_BERAT')->id, 2);
            $propose = $this->collectWorker($this->startWorker($proposeJob[0], $proposeJob[1]));
        } finally {
            $holder->commit();
        }

        $cancelResult = $this->collectWorker($cancel);
        $json = json_encode([$cancelResult, $propose]);
        $this->assertTrue($propose['ok'], 'Usul PO2 harus selesai selagi Batal PO1 tertahan: '.$json);
        $this->assertTrue($cancelResult['ok'], $json);
        $this->assertAutoRejected([$id1], $json);
        $this->assertSame('menunggu', $this->proposalRow($propose['data']['proposal_id'])->decision, $json);
        $this->assertSame('dibatalkan', $this->orderRow($order1)->status, $json);
        $this->assertSame('dalam_pengerjaan', $this->orderRow($order2)->status, $json);
        $this->assertProposalInvariant();
    }

    /**
     * M147: Batal ganda (klik ganda) dengan usulan: satu sukses, satu `stale_revision`; usulan ditolak sekali dan Tindak Lanjut sekali.
     */
    public function test_m147_a_double_cancel_rejects_the_proposals_once(): void
    {
        ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->world(2);
        $ids = array_map(fn (string $asset): string => $this->pending($session, $asset), $assets);
        $revision = (int) $this->orderRow($order)->revision;
        $jobs = [$this->cancelJob($order), $this->cancelJob($order)];

        $results = $this->raceBehindRowLock('assets', $this->assetId($assets[0]), $jobs);

        $this->assertNoDeadlock($results);
        $json = json_encode($results);
        $this->assertSame([true, false], [$results[0]['ok'], $results[1]['ok']], $json);
        $this->assertSame('stale_revision', $this->reasonOf($results[1]), $json);
        $this->assertSame($revision + 1, (int) $this->orderRow($order)->revision, $json);
        $this->assertAutoRejected($ids, $json);
        $this->assertSame(2, DB::table('follow_up_items')->count(), $json);
        $this->assertProposalInvariant();
    }

    /**
     * M138: ketiga migrasi (010001, 010002, dan kolom `auto_rejection`) naik-turun-naik DUA KALI di MySQL: himpunan nama indeks PERSIS, 13 kunci asing RESTRICT, tipe kolom, UNIQUE
     * slot (1062) dengan NULL berulang diizinkan, UNIQUE Tindak Lanjut (1062), dan JEBAKAN 1553: indeks penopang kunci asing
     * (`fui_proposal_unique`, `vsp_po_created_idx`, `vsp_work_item_idx`) tidak dapat dibuang sendiri; slot (tanpa kunci asing) dapat.
     * Mutasi: indeks eksplisit dibuang dari migrasi -> himpunan nama tidak cocok.
     */
    public function test_m138_the_two_migrations_roll_back_and_migrate_up_twice_with_the_documented_indexes(): void
    {
        $paths = [
            'database/migrations/2026_11_16_010001_add_auto_rejection_to_vendor_status_proposals.php',
            'database/migrations/2026_11_15_010002_create_follow_up_items_table.php',
            'database/migrations/2026_11_15_010001_create_vendor_status_proposals_table.php',
        ];

        for ($round = 1; $round <= 2; $round++) {
            foreach ($paths as $path) {
                $this->assertSame(0, Artisan::call('migrate:rollback', ['--path' => $path, '--force' => true]), "rollback {$path}\n".Artisan::output());
            }

            $this->assertFalse(Schema::hasTable('follow_up_items'));
            $this->assertFalse(Schema::hasTable('vendor_status_proposals'));
            $this->assertSame(0, Artisan::call('migrate', ['--force' => true]), Artisan::output());

            $this->assertEqualsCanonicalizing(
                ['vsp_pending_asset_unique', 'vsp_tenant_decision_idx', 'vsp_po_created_idx', 'vsp_item_idx', 'vsp_work_item_idx', 'vsp_asset_idx', 'vsp_ws_idx', 'vsp_from_status_idx', 'vsp_proposed_status_idx', 'vsp_decided_by_idx'],
                collect(Schema::getIndexes('vendor_status_proposals'))->reject(fn (array $index): bool => $index['primary'])->pluck('name')->all(),
                "Ronde {$round}: indeks vendor_status_proposals",
            );
            $this->assertEqualsCanonicalizing(
                ['fui_proposal_unique', 'fui_tenant_status_idx', 'fui_asset_idx', 'fui_closed_by_idx'],
                collect(Schema::getIndexes('follow_up_items'))->reject(fn (array $index): bool => $index['primary'])->pluck('name')->all(),
                "Ronde {$round}: indeks follow_up_items",
            );
        }

        $rules = DB::table('information_schema.referential_constraints')->where('constraint_schema', DB::getDatabaseName())
            ->whereIn('table_name', ['vendor_status_proposals', 'follow_up_items'])->get(['TABLE_NAME as table_name', 'DELETE_RULE as delete_rule']);
        $this->assertCount(13, $rules, 'Sembilan kunci asing di usulan + empat di Tindak Lanjut.');
        $this->assertSame(['RESTRICT'], $rules->pluck('delete_rule')->unique()->values()->all());

        $columns = DB::table('information_schema.columns')->where('table_schema', DB::getDatabaseName())->where('table_name', 'vendor_status_proposals')
            ->get(['COLUMN_NAME as column_name', 'COLUMN_TYPE as column_type', 'IS_NULLABLE as is_nullable'])->keyBy('column_name');
        $this->assertSame('char(36)', $columns['pending_asset_id']->column_type);
        $this->assertSame('YES', $columns['pending_asset_id']->is_nullable);
        $this->assertSame('varchar(20)', $columns['decision']->column_type);
        $this->assertSame('text', $columns['vendor_note']->column_type);
        $this->assertSame('NO', $columns['from_status_id']->is_nullable);

        // JEBAKAN 1553: indeks penopang kunci asing tidak dapat dibuang sendiri.
        foreach ([['follow_up_items', 'fui_proposal_unique'], ['vendor_status_proposals', 'vsp_po_created_idx'], ['vendor_status_proposals', 'vsp_work_item_idx']] as [$table, $index]) {
            try {
                DB::statement("ALTER TABLE {$table} DROP INDEX {$index}");
                $this->fail("Membuang {$index} seharusnya ditolak (1553).");
            } catch (QueryException $e) {
                $this->assertStringContainsString('1553', $e->getMessage());
            }
        }

        // UNIQUE database lewat SQL mentah (melewati penjaga model): slot kedua untuk aset yang sama ditolak (1062); NULL berulang boleh.
        ['session' => $session, 'assets' => $assets] = $this->world(1);
        $id = $this->pending($session, $assets[0]);
        $row = (array) $this->proposalRow($id);
        $copy = fn (array $overrides): array => [...$row, 'id' => (string) Str::uuid7(), ...$overrides];

        try {
            DB::table('vendor_status_proposals')->insert($copy([]));
            $this->fail('Slot ganda seharusnya ditolak (1062).');
        } catch (QueryException $e) {
            $this->assertStringContainsString('1062', $e->getMessage());
            $this->assertStringContainsString('vsp_pending_asset_unique', $e->getMessage());
        }

        DB::table('vendor_status_proposals')->insert($copy(['decision' => 'ditolak', 'pending_asset_id' => null]));
        DB::table('vendor_status_proposals')->insert($copy(['decision' => 'ditolak', 'pending_asset_id' => null]));
        $this->assertSame(3, DB::table('vendor_status_proposals')->count());

        $follow = ['id' => (string) Str::uuid7(), 'tenant_id' => $this->sy->id, 'vendor_status_proposal_id' => $id, 'asset_id' => $row['asset_id'], 'status' => 'terbuka', 'created_at' => now(), 'updated_at' => now()];
        DB::table('follow_up_items')->insert($follow);

        try {
            DB::table('follow_up_items')->insert([...$follow, 'id' => (string) Str::uuid7()]);
            $this->fail('Tindak Lanjut kedua untuk usulan yang sama seharusnya ditolak (1062).');
        } catch (QueryException $e) {
            $this->assertStringContainsString('1062', $e->getMessage());
            $this->assertStringContainsString('fui_proposal_unique', $e->getMessage());
        }

        // Kontras: slot tanpa kunci asing dapat dibuang dan dipasang lagi.
        DB::statement('ALTER TABLE vendor_status_proposals DROP INDEX vsp_pending_asset_unique');
        DB::statement('ALTER TABLE vendor_status_proposals ADD UNIQUE vsp_pending_asset_unique (pending_asset_id)');
    }
}
