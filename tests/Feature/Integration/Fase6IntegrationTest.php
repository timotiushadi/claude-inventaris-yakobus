<?php

namespace Tests\Feature\Integration;

use App\Exceptions\AssetTransferException;
use App\Models\Asset;
use App\Models\Tenant;
use App\Models\TransferReason;
use App\Models\User;
use App\Models\WorkType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsPhase6Flow;
use Tests\TestCase;

/**
 * Checkpoint 6.12a -- Integrasi Fase 6, bagian SQLite (pola 5.8a, katalog `docs/handoff/2026-11-29-fase-6-12-rencana.md`).
 * Login sungguhan -> SCR-A02 -> pintu HTTP, Portal Vendor lewat peramban tiruan, matriks kewenangan yang benar-benar
 * di-seed (`DatabaseSeeder`). TANPA kode produksi, TANPA status lewat factory/penulis.
 *
 * Yang SENGAJA tidak ada di sini (6.12b): kunci baris MySQL dan permintaan bersamaan (SQLite memori tidak menjalankannya).
 * Yang sudah dibuktikan per modul (larangan per pintu, daftar putih payload per layar, aturan uang, validasi Portal) tidak diulang.
 *
 * Waktu dibekukan pada 2026-11-02 10:00 WIB dan dimajukan eksplisit.
 */
class Fase6IntegrationTest extends TestCase
{
    use BuildsPhase6Flow, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootPhase6World();
    }

    protected function tearDown(): void
    {
        $this->releaseIntegrationWorld();

        parent::tearDown();
    }

    // =============================================================================
    // F6-T1 -- Alur rutin penuh SY (Gate 1, 3, 5, 6)
    // =============================================================================

    /**
     * Keadaan "Dalam PO Aktif" pada Daftar Aset (juga filter kondisinya), Detail Aset, dan kartu scan; G01 diperiksa
     * {@see self::assertRecommendationChip()}.
     *
     * @param  Asset  $a  aset dalam PO (diperiksa di semua layar itu)
     * @param  Asset  $b  aset kedua dalam PO (Daftar Aset dan filter)
     * @param  Asset  $outside  aset di luar PO: tidak pernah bertanda
     * @param  bool  $expected  apakah A dan B harus bertanda saat ini
     */
    private function assertChips(Asset $a, Asset $b, Asset $outside, bool $expected, string $step): void
    {
        $listRows = collect($this->props($this->getScreen(route('assets.index'))->assertOk())['assets']['data'])->keyBy('id');
        $this->assertSame($expected, $listRows[$a->id]['in_active_purchase_order'], "Daftar Aset A [{$step}]");
        $this->assertSame($expected, $listRows[$b->id]['in_active_purchase_order'], "Daftar Aset B [{$step}]");
        $this->assertFalse($listRows[$outside->id]['in_active_purchase_order'], "Aset di luar PO tidak boleh bertanda [{$step}]");

        $filtered = array_column($this->props($this->getScreen(route('assets.index', ['condition' => 'in_active_purchase_order']))->assertOk())['assets']['data'], 'id');
        $this->assertEqualsCanonicalizing($expected ? [$a->id, $b->id] : [], $filtered, "Filter kondisi [{$step}]");

        $this->assertSame($expected, $this->props($this->get(route('assets.show', $a->id))->assertOk())['asset']['in_active_purchase_order'], "Detail Aset [{$step}]");
        $this->assertSame($expected, $this->props($this->get(route('scan.assets.show', $a->id))->assertOk())['result']['in_active_purchase_order'], "Kartu scan [{$step}]");
    }

    private function assertRecommendationChip(Asset $asset, ?bool $expected, string $step): void
    {
        $rows = collect($this->props($this->getScreen(route('maintenance.recommendations.index'), ['due_this_month', 'overdue'])->assertOk())['due_this_month']['data'])->keyBy(fn (array $row): string => $row['asset']['id']);

        if ($expected === null) {
            $this->assertFalse($rows->has($asset->id), "G01 tidak boleh memuat aset itu [{$step}]");

            return;
        }

        $this->assertTrue($rows->has($asset->id), "G01 harus memuat aset itu [{$step}]");
        $this->assertSame($expected, $rows[$asset->id]['asset']['in_active_purchase_order'], "Chip G01 [{$step}]");
    }

    private function assertTransferBlockedByOrder(Asset $asset, string $toRoomId, string $reasonId): void
    {
        $this->postJson(route('assets.transfers.store', $asset->id), [
            'to_location_id' => $toRoomId, 'master_transfer_reason_id' => $reasonId, 'expected_location_id' => $asset->location_id,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('asset')
            ->assertJsonPath('errors.asset.0', AssetTransferException::messageFor(AssetTransferException::REASON_IN_ACTIVE_PURCHASE_ORDER));
        $this->assertSame($asset->location_id, $this->assetRow($asset->id)->location_id);
    }

    /**
     * Alur F6-T1 lengkap, dengan asersi di tiap langkah.
     *
     * @return array{order: string, a: Asset, b: Asset, outside: Asset}
     */
    private function runRoutineFlow(): array
    {
        $inventaris = $this->staff('inventaris');
        $admin = $this->staff('admin');
        $sarpras = $this->staff('sarpras');

        $this->become($inventaris);
        $a = $this->recordAsset($this->sy, 'Kursi Lipat Besi');
        $b = $this->recordAsset($this->sy, 'Kursi Lipat Besi');
        $outside = $this->recordAsset($this->sy, 'Kursi Lipat Besi');
        $this->scheduleVia($a, '2026-11-20', '2026-10-20');
        $this->assertSame(['last' => '2026-10-20', 'next' => '2026-11-20'], $this->scheduleOf($a));

        // (1) G01 memuat A (bukan B yang tanpa jadwal), wewenang Buat PO.
        $this->at('2026-11-02 03:10:00');
        $this->become($sarpras);
        $recommendations = $this->props($this->getScreen(route('maintenance.recommendations.index'), ['due_this_month', 'overdue'])->assertOk());
        $this->assertSame([$a->id], array_column(array_column($recommendations['due_this_month']['data'], 'asset'), 'id'));
        $this->assertSame([], $recommendations['overdue']['data']);
        $this->assertTrue($recommendations['can']['create_po']);
        $this->assertFalse($recommendations['due_this_month']['data'][0]['asset']['in_active_purchase_order']);

        // (2) Buat PO Rutin dari `?ids[]=`. Rutin TIDAK memakai berkas penawaran (K-5 a).
        $form = $this->props($this->get(route('purchase-orders.create', ['type' => 'rutin', 'ids' => [$a->id, $b->id]]))->assertOk());
        $this->assertSame([$a->id, $b->id], array_column($form['rows'], 'asset_id'));
        $this->assertSame([null, null], array_column($form['rows'], 'blocked_reason'));
        $orderId = $this->createPo([$a, $b]);
        $this->assertSame('SY/PO/R/0001/2026', $this->row('purchase_orders', $orderId)->po_number);
        $this->assertSame(['draft', 1], [$this->orderStatusOf($orderId), $this->revisionOf($orderId)]);
        $this->assertNull($this->assetRow($a->id)->active_purchase_order_id, 'Draft belum menandai aset.');
        $this->assertNull($this->assetRow($b->id)->active_purchase_order_id);

        // (3) Terbit: chip sama di empat layar; pindah A ditolak.
        $this->at('2026-11-02 03:20:00');
        $this->become($admin);
        $this->issuePo($orderId);
        $this->assertSame([$orderId, $orderId], [$this->assetRow($a->id)->active_purchase_order_id, $this->assetRow($b->id)->active_purchase_order_id]);
        $this->assertChips($a, $b, $outside, true, 'Terbit');
        $this->assertRecommendationChip($a, true, 'Terbit');
        $room = $this->newRoom($this->sy, ['name' => 'Ruang Tujuan F6']);
        $reason = TransferReason::query()->withoutGlobalScopes()->where('tenant_id', $this->sy->id)->where('is_active', true)->orderBy('name')->firstOrFail();
        $this->assertTransferBlockedByOrder($a, $room->id, $reason->id);
        $originalLocations = [$a->location_id, $b->location_id];

        // (4) Inventaris buka sesi; vendor masuk Portal; H02 hanya A dan B.
        $this->at('2026-11-02 03:30:00');
        $this->become($inventaris);
        $session = $this->openVendorSession($orderId);
        $this->at('2026-11-03 02:00:00');
        $this->vendorSignIn($session['token']);
        $list = $this->portalPage($this->browseGet('/portal/pekerjaan')->assertOk())['props'];
        $this->assertEqualsCanonicalizing([$a->asset_number, $b->asset_number], array_column($list['items'], 'asset_number'));

        // (5) Mulai A (sistem: Dalam Pengerjaan oleh sesi), foto, Selesai; B tidak dapat diperbaiki + usul status.
        $this->at('2026-11-03 02:05:00');
        $this->vendorStart($a->asset_number);
        $this->assertSame('dalam_pengerjaan', $this->orderStatusOf($orderId));
        $inProgress = DB::table('purchase_order_status_events')->where('purchase_order_id', $orderId)->where('to_status', 'dalam_pengerjaan')->get();
        $this->assertCount(1, $inProgress);
        $this->assertNull($inProgress[0]->actor_user_id);
        $this->assertSame($session['id'], $inProgress[0]->work_session_id);

        $this->at('2026-11-03 02:10:00');
        $this->vendorPhoto($a->asset_number, 'before');
        $this->vendorPhoto($a->asset_number, 'after');
        $this->at('2026-11-03 02:20:00');
        $this->vendorFinish($a->asset_number);

        $this->at('2026-11-03 02:30:00');
        $this->vendorStart($b->asset_number);
        $this->vendorPhoto($b->asset_number, 'before');
        $this->vendorPhoto($b->asset_number, 'after');
        $this->at('2026-11-03 02:40:00');
        $this->vendorFinish($b->asset_number, ['is_unrepairable' => true, 'urgent_note' => 'Rangka patah']);
        $this->at('2026-11-03 02:45:00');
        $this->vendorPropose($b->asset_number);
        $this->assertSame('BAIK', $this->assetRow($b->id)->status->code, 'Usulan belum mengubah status (BR-43).');

        // (6) Kirim: 200 + crosscheck 8 kunci; PO Selesai oleh sistem; sesi `dikirim`.
        $this->at('2026-11-03 03:00:00');
        $submitted = $this->vendorSubmit()->assertOk()->assertJson(['result' => 'submitted']);
        $crosscheck = $submitted->json('crosscheck');
        $this->assertSame(
            ['finished_in_session', 'finished_total', 'in_progress', 'incomplete', 'items_total', 'matches_po', 'not_started', 'unrepairable_count'],
            collect(array_keys($crosscheck))->sort()->values()->all(),
        );
        $this->assertSame(
            [2, 2, 2, 0, 0, 1, true, []],
            [$crosscheck['items_total'], $crosscheck['finished_total'], $crosscheck['finished_in_session'], $crosscheck['in_progress'], $crosscheck['not_started'], $crosscheck['unrepairable_count'], $crosscheck['matches_po'], $crosscheck['incomplete']],
        );
        $this->assertSame('selesai', $this->orderStatusOf($orderId));
        $completed = DB::table('purchase_order_status_events')->where('purchase_order_id', $orderId)->where('to_status', 'selesai')->get();
        $this->assertCount(1, $completed);
        $this->assertNull($completed[0]->actor_user_id);
        $this->assertSame($session['id'], $completed[0]->work_session_id);
        $this->assertSame('dikirim', $this->row('work_sessions', $session['id'])->closed_reason);

        // Selesai tetap PO aktif (G-192): chip dan larangan bertahan.
        $this->become($admin);
        $this->assertChips($a, $b, $outside, true, 'Selesai');
        $this->assertRecommendationChip($a, true, 'Selesai');
        $this->assertTransferBlockedByOrder($a, $room->id, $reason->id);

        // (7) Setujui usulan B: satu riwayat status, tepat satu Tindak Lanjut, tampil di G11 dan Tugas Saya.
        $this->at('2026-11-04 03:00:00');
        $this->become($inventaris);
        $histories = DB::table('asset_status_histories')->where('asset_id', $b->id)->count();
        $proposalId = $this->proposalIdFor($b->id);
        $this->assertRedirectOk($this->post(route('purchase-orders.status-proposals.approve', [$orderId, $proposalId]), ['note' => 'Disetujui']));
        $this->assertSame('RUSAK_BERAT', $this->assetRow($b->id)->status->code);
        $newHistory = DB::table('asset_status_histories')->where('asset_id', $b->id)->where('source_type', 'vendor_proposal')->get();
        $this->assertCount(1, $newHistory);
        $this->assertSame($proposalId, $newHistory[0]->source_id);
        $this->assertSame($histories + 1, DB::table('asset_status_histories')->where('asset_id', $b->id)->count());
        $this->assertSame(1, DB::table('follow_up_items')->count());

        $followUps = $this->props($this->getScreen(route('follow-ups.index'), ['follow_ups'])->assertOk())['follow_ups']['data'];
        $this->assertCount(1, $followUps);
        $this->assertSame([$b->id, 'disetujui', 'terbuka'], [$followUps[0]['asset']['id'], $followUps[0]['origin'], $followUps[0]['status']]);
        // Tugas Saya masih fixture (C51 OPEN): yang dapat dibuktikan hanya tautan kategorinya ke G11.
        $tasks = $this->props($this->get(route('tasks.index'))->assertOk())['task']['items'];
        $followUpTasks = array_values(array_filter($tasks, fn (array $item): bool => $item['category'] === 'follow_up'));
        $this->assertNotEmpty($followUpTasks);
        $this->assertSame(route('follow-ups.index', absolute: false), $followUpTasks[0]['href']);

        // (8) Tutup Tindak Lanjut.
        $this->at('2026-11-04 03:10:00');
        $followUpId = $this->followUpIdFor($b->id);
        $this->assertRedirectOk($this->post(route('follow-ups.close', $followUpId), ['note' => 'Sudah ditangani']));
        $this->assertSame('ditutup', $this->row('follow_up_items', $followUpId)->status);

        // (9) Terbitkan Konfirmasi: revisi tetap, tanpa event; halaman cetak 200.
        $this->at('2026-11-05 03:00:00');
        $this->become($admin);
        $revision = $this->revisionOf($orderId);
        $eventCount = DB::table('purchase_order_status_events')->where('purchase_order_id', $orderId)->count();
        $this->issueConfirmationOf($orderId);
        $this->assertNotNull($this->row('purchase_orders', $orderId)->confirmation_issued_at);
        $this->assertSame($revision, $this->revisionOf($orderId));
        $this->assertSame($eventCount, DB::table('purchase_order_status_events')->where('purchase_order_id', $orderId)->count());
        $this->assertSame('purchase-orders/confirmation-print', $this->get(route('purchase-orders.confirmation.print', $orderId))->assertOk()->viewData('page')['component']);
        $this->assertChips($a, $b, $outside, true, 'Konfirmasi terbit');
        $this->assertTransferBlockedByOrder($a, $room->id, $reason->id);

        // Sebelum Ditutup: tidak ada catatan pemeliharaan, lokasi tidak berubah.
        $this->assertSame(0, DB::table('asset_maintenances')->count());
        $this->assertSame($originalLocations, [$this->assetRow($a->id)->location_id, $this->assetRow($b->id)->location_id]);

        // (10) Unggah scan + centang jadwal dengan peta dari prop `closing_schedules`.
        $this->at('2026-11-05 03:10:00');
        $closing = $this->props($this->get(route('purchase-orders.show', $orderId))->assertOk())['closing_schedules'];
        $this->assertSame(1, $closing['advance_count']);
        $expected = collect($closing['items'])->where('outcome', 'advance')->mapWithKeys(fn (array $item): array => [$item['asset_id'] => $item['next_due_at']])->all();
        $this->assertSame([$a->id => '2026-11-20'], $expected);
        $this->assertRedirectOk($this->uploadConfirmation($orderId, $expected));
        $this->assertSame('ditutup', $this->orderStatusOf($orderId));
        $this->assertSame([null, null], [$this->assetRow($a->id)->active_purchase_order_id, $this->assetRow($b->id)->active_purchase_order_id]);
        $this->assertSame(0, DB::table('purchase_order_items')->whereNotNull('active_asset_id')->count());
        // A maju dari tanggal selesai vendor menurut WIB (3 November), bukan hari Tutup (5 November); B tanpa jadwal tetap tanpa jadwal.
        $this->assertSame(['last' => '2026-11-03', 'next' => '2026-12-03'], $this->scheduleOf($a));
        $this->assertSame(0, DB::table('asset_maintenance_schedules')->where('asset_id', $b->id)->count());

        // (11) G01 tidak memuat A, chip hilang di empat layar, pindah A berhasil.
        $this->at('2026-11-05 03:20:00');
        $this->assertRecommendationChip($a, null, 'Ditutup');
        $this->assertChips($a, $b, $outside, false, 'Ditutup');
        $this->assertSame($originalLocations, [$this->assetRow($a->id)->location_id, $this->assetRow($b->id)->location_id], 'Lokasi tidak boleh berubah sampai langkah 11.');
        $this->post(route('assets.transfers.store', $a->id), [
            'to_location_id' => $room->id, 'master_transfer_reason_id' => $reason->id, 'expected_location_id' => $originalLocations[0],
        ])->assertSessionHasNoErrors()->assertRedirect(route('assets.show', $a->id));
        $this->assertSame($room->id, $this->assetRow($a->id)->location_id);

        $this->assertRoutineInvariants($orderId, $session['id'], $a, $b);

        return ['order' => $orderId, 'a' => $a, 'b' => $b, 'outside' => $outside];
    }

    /** Invarian akhir: revisi, event, urutan waktu, `first_work_at`, nol catatan pemeliharaan. */
    private function assertRoutineInvariants(string $orderId, string $sessionId, Asset $a, Asset $b): void
    {
        $events = DB::table('purchase_order_status_events')->where('purchase_order_id', $orderId)->orderBy('created_at')->get();
        $this->assertSame(
            [[null, 'draft'], ['draft', 'terbit'], ['terbit', 'dalam_pengerjaan'], ['dalam_pengerjaan', 'selesai'], ['selesai', 'ditutup']],
            $events->map(fn ($event): array => [$event->from_status, $event->to_status])->all(),
        );
        $transitions = $events->whereNotNull('from_status')->count();
        $draftSaves = 1;
        $this->assertSame(4, $transitions);
        $this->assertSame($transitions + $draftSaves, $this->revisionOf($orderId));
        $times = $events->pluck('created_at')->all();
        $this->assertSame(count($times), count(array_unique($times)), 'Urutan waktu event harus ketat.');
        $this->assertSame(0, DB::table('asset_maintenances')->count());

        $rawSessionEvents = DB::table('work_session_events')->where('work_session_id', $sessionId)->get();
        // Baris MENTAH dihitung sebelum `keyBy`: event ganda tidak boleh tersembunyi.
        $this->assertSame(['closed', 'opened', 'signed_in'], $rawSessionEvents->pluck('type')->sort()->values()->all(), 'Tepat satu opened, signed_in, dan closed.');
        $sessionEvents = $rawSessionEvents->keyBy('type');
        $this->assertTrue($sessionEvents['opened']->created_at < $sessionEvents['signed_in']->created_at);
        $this->assertTrue($sessionEvents['signed_in']->created_at < $sessionEvents['closed']->created_at);
        $session = $this->row('work_sessions', $sessionId);
        $this->assertSame($session->closed_at, $sessionEvents['closed']->created_at, 'Waktu Kirim = penutupan sesi.');

        $work = DB::table('vendor_work_items')->where('purchase_order_id', $orderId)->get()->keyBy('asset_id');
        $this->assertTrue($work[$a->id]->started_at < $work[$a->id]->finished_at);
        $this->assertTrue($work[$b->id]->started_at < $work[$b->id]->finished_at);
        $this->assertSame($work[$a->id]->started_at, $session->first_work_at, '`first_work_at` diisi sekali oleh Mulai pertama.');
        $this->assertNotSame($work[$b->id]->started_at, $session->first_work_at);
    }

    public function test_f6_t1_routine_flow_from_recommendation_to_closed_order_keeps_every_screen_consistent(): void
    {
        $this->runRoutineFlow();
    }

    // =============================================================================
    // F6-T2 -- Batas tengah malam WIB (Gate 5)
    // =============================================================================

    public function test_f6_t2_vendor_finish_just_after_wib_midnight_advances_the_schedule_from_the_wib_date(): void
    {
        $inventaris = $this->staff('inventaris');
        $asset = $this->readyAsset();
        $this->become($inventaris);
        $this->scheduleVia($asset, '2026-11-10', '2026-10-10');
        $orderId = $this->createPo([$asset]);
        $this->issuePo($orderId);

        $this->at('2026-11-02 17:00:00'); // 3 November 00:00 WIB
        $session = $this->openVendorSession($orderId);
        $this->at('2026-11-02 17:10:00');
        $this->vendorSignIn($session['token']);
        $this->at('2026-11-02 17:20:00');
        $this->vendorStart($asset->asset_number);
        $this->vendorPhoto($asset->asset_number, 'before');
        $this->vendorPhoto($asset->asset_number, 'after');
        $this->at('2026-11-02 17:30:00'); // 3 November 00:30 WIB
        $this->vendorFinish($asset->asset_number);
        $this->at('2026-11-02 17:40:00');
        $this->vendorSubmit()->assertOk();
        $this->assertSame('selesai', $this->orderStatusOf($orderId));
        $this->assertSame('2026-11-02 17:30:00', $this->row('vendor_work_items', (string) DB::table('vendor_work_items')->value('id'))->finished_at);

        $this->at('2026-11-05 03:00:00');
        $this->become($this->staff('admin'));
        $history = $this->props($this->get(route('assets.show', $asset->id))->assertOk())['maintenance_history'];
        $this->assertSame(['vendor', '2026-11-03'], [$history[0]['source'], $history[0]['finished_on']]);

        $this->issueConfirmationOf($orderId);
        $closing = $this->props($this->get(route('purchase-orders.show', $orderId))->assertOk())['closing_schedules'];
        $this->assertSame(1, $closing['advance_count']);
        $this->assertRedirectOk($this->uploadConfirmation($orderId, [$asset->id => '2026-11-10']));
        $this->assertSame(['last' => '2026-11-03', 'next' => '2026-12-03'], $this->scheduleOf($asset));
    }

    // =============================================================================
    // F6-T3 -- PO insidental lalu Batal di tengah pengerjaan (Gate 3, 6)
    // =============================================================================

    public function test_f6_t3_cancelling_an_incidental_order_in_progress_ends_the_session_rejects_proposals_and_keeps_payment_correction(): void
    {
        $sarpras = $this->staff('sarpras');
        $admin = $this->staff('admin');
        $inventaris = $this->staff('inventaris');
        $bendahara = $this->staff('bendahara');
        $c = $this->readyAsset();
        $d = $this->readyAsset();

        $this->become($sarpras);
        $orderId = $this->createPo([$c, $d], 'insidental');
        $this->assertSame('SY/PO/I/0001/2026', $this->row('purchase_orders', $orderId)->po_number);
        $this->assertNotNull($this->row('purchase_orders', $orderId)->offer_path);
        $this->assertSame('Kerusakan mendadak', $this->row('purchase_orders', $orderId)->problem_description);

        $this->at('2026-11-02 03:10:00');
        $this->become($admin);
        $this->issuePo($orderId);
        $this->at('2026-11-02 03:20:00');
        $this->become($inventaris);
        $session = $this->openVendorSession($orderId);

        $this->at('2026-11-02 03:30:00');
        $this->vendorSignIn($session['token']);
        $this->vendorComplete($c->asset_number);
        $this->vendorStart($d->asset_number);
        $this->vendorPropose($d->asset_number);
        $proposalId = $this->proposalIdFor($d->id);
        $this->assertSame('menunggu', $this->row('vendor_status_proposals', $proposalId)->decision, 'Usulan wajib sudah menunggu saat Batal.');

        $this->at('2026-11-02 04:00:00');
        $this->become($bendahara);
        $this->recordPaymentVia($orderId, '500000.00', 0, $this->pdf('invoice.pdf'))->assertStatus(201);
        $paymentId = $this->paymentIdOf($orderId);

        // Dialog Batal (dibaca Sarpras): satu usulan menunggu dan pembayaran yang sudah tercatat.
        $this->at('2026-11-02 04:10:00');
        $this->become($sarpras);
        $detail = $this->props($this->get(route('purchase-orders.show', $orderId))->assertOk());
        $this->assertTrue($detail['can']['cancel']);
        $this->assertSame(1, $detail['pending_proposal_count']);
        $this->assertSame('500000.00', $detail['payments']['paid_total'], 'Sumber pemberitahuan terbayar di dialog Batalkan.');

        $this->at('2026-11-02 04:20:00');
        $this->assertRedirectOk($this->post(route('purchase-orders.cancellation.store', $orderId), [
            'reason' => 'Vendor tidak sanggup', 'expected_revision' => $this->revisionOf($orderId),
        ]));
        $this->assertSame('dibatalkan', $this->orderStatusOf($orderId));

        $closed = $this->row('work_sessions', $session['id']);
        $this->assertSame(['po_dibatalkan', $sarpras->id], [$closed->closed_reason, $closed->closed_by]);
        $proposal = $this->row('vendor_status_proposals', $proposalId);
        $this->assertSame(['ditolak', 'po_dibatalkan', $sarpras->id], [$proposal->decision, $proposal->auto_rejection, $proposal->decided_by]);
        $this->assertSame(1, DB::table('follow_up_items')->count());
        $this->assertSame($proposalId, DB::table('follow_up_items')->value('vendor_status_proposal_id'));
        $this->assertSame('BAIK', $this->assetRow($d->id)->status->code);
        $this->assertSame([null, null], [$this->assetRow($c->id)->active_purchase_order_id, $this->assetRow($d->id)->active_purchase_order_id]);
        $this->assertSame(0, DB::table('purchase_order_items')->whereNotNull('active_asset_id')->count());

        // Vendor: POST lebih dulu (cookie sesi masih utuh, jadi penolakan datang dari basis data), lalu GET.
        $this->browseJson('POST', "/portal/aset/{$d->asset_number}/mulai")->assertStatus(403)->assertExactJson(['reason' => 'session_ended']);
        $page = $this->portalPage($this->browseGet('/portal/pekerjaan')->assertStatus(403));
        $this->assertSame('portal/session-ended', $page['component']);
        $this->assertSame('po_cancelled', $page['props']['variant']);

        // Q-H1: catat pembayaran baru ditolak, pembatalan pembayaran lama boleh.
        $this->at('2026-11-02 04:30:00');
        $this->become($bendahara);
        $this->recordPaymentVia($orderId, '100000.00', 1)->assertStatus(409)->assertJsonPath('reason', 'payment_not_allowed');
        $this->assertSame(1, DB::table('purchase_order_payments')->count());
        $this->postJson(route('purchase-orders.payments.void', [$orderId, $paymentId]), ['reason' => 'Dikembalikan', 'expected_entry_count' => 1])->assertOk();
        $this->assertSame(2, DB::table('purchase_order_payments')->count());
        $this->assertSame($paymentId, DB::table('purchase_order_payments')->whereNotNull('voids_payment_id')->value('voids_payment_id'));

        // Riwayat C: pekerjaan vendor tampil tanpa biaya, bertanda PO dibatalkan.
        $this->at('2026-11-02 04:40:00');
        $this->become($inventaris);
        $history = $this->props($this->get(route('assets.show', $c->id))->assertOk())['maintenance_history'];
        $this->assertCount(1, $history);
        $this->assertSame(['vendor', true, null], [$history[0]['source'], $history[0]['po_cancelled'], $history[0]['cost']]);

        $rows = $this->props($this->getScreen(route('follow-ups.index'), ['follow_ups'])->assertOk())['follow_ups']['data'];
        $this->assertCount(1, $rows);
        $this->assertSame([$d->id, 'ditolak', 'po_dibatalkan'], [$rows[0]['asset']['id'], $rows[0]['origin'], $rows[0]['auto_rejection']]);
    }

    // =============================================================================
    // F6-T4 -- Pemeliharaan internal (Gate 1)
    // =============================================================================

    public function test_f6_t4_internal_maintenance_of_an_overdue_asset_advances_the_schedule_and_leaves_the_recommendations(): void
    {
        $sarpras = $this->staff('sarpras');
        $e = $this->readyAsset();
        $this->become($sarpras);
        $this->scheduleVia($e, '2026-10-10', '2026-09-10');

        $before = $this->props($this->getScreen(route('maintenance.recommendations.index'), ['due_this_month', 'overdue'])->assertOk());
        $this->assertSame([$e->id], array_column(array_column($before['overdue']['data'], 'asset'), 'id'));
        $this->assertSame([], $before['due_this_month']['data']);

        $this->assertRedirectOk($this->recordMaintenanceVia($e, '2026-11-02', '2026-10-10'));
        $this->assertSame(['last' => '2026-11-02', 'next' => '2026-12-02'], $this->scheduleOf($e));
        $this->assertSame(1, DB::table('asset_maintenances')->where('asset_id', $e->id)->count());

        $after = $this->props($this->getScreen(route('maintenance.recommendations.index'), ['due_this_month', 'overdue'])->assertOk());
        $this->assertSame([], $after['overdue']['data']);
        $this->assertSame([], $after['due_this_month']['data']);

        $history = $this->props($this->get(route('assets.show', $e->id))->assertOk())['maintenance_history'];
        $this->assertCount(1, $history);
        $this->assertSame(['internal', '2026-11-02'], [$history[0]['source'], $history[0]['maintenance_date']]);
    }

    // =============================================================================
    // F6-T5 -- Sapuan wewenang tujuh role atas seluruh rute Fase 6
    // =============================================================================

    private const ALL_ROLES = ['admin', 'inventaris', 'sarpras', 'bendahara', 'sekretariat', 'romo', 'auditor'];

    /**
     * Role yang BOLEH tiap rute, disalin dari matriks dan tabel Kapabilitas Lihat `docs/prd/10-multi-tenant-user-akses.md`
     * (BUKAN dari `RolePermissionSeeder`): `maintenance.view` = semua kecuali Auditor.
     *
     * @return array<string, list<string>>
     */
    private static function expectedRolesByRoute(): array
    {
        $view = ['admin', 'inventaris', 'sarpras', 'bendahara', 'sekretariat', 'romo']; // maintenance.view
        $make = ['admin', 'inventaris', 'sarpras']; // Buat PO, Batalkan PO, catat pemeliharaan tanpa vendor, input & edit aset
        // Upload PO ber-TTD, terbitkan/unggah Draft Konfirmasi. `completion.store` (tombol cadangan Nyatakan Selesai) tidak punya baris
        // matriks sendiri: ia memakai `maintenance.confirmation.issue` (tafsiran G-343), jadi pemegangnya sama.
        $document = ['admin', 'inventaris'];
        $officer = ['inventaris']; // sesi kerja, usulan status, Tindak Lanjut
        $pay = ['admin', 'inventaris', 'bendahara']; // catat pembayaran
        $payView = ['admin', 'inventaris', 'sarpras', 'bendahara', 'sekretariat']; // po.payment.view
        $master = ['admin']; // Kelola master lain

        return [
            'purchase-orders.index' => $view,
            'purchase-orders.create' => $make,
            'purchase-orders.scan-candidate' => $make,
            'purchase-orders.show' => $view,
            'purchase-orders.edit' => $make,
            'purchase-orders.print' => $view,
            'purchase-orders.confirmation.print' => $view,
            'purchase-orders.confirmation.file' => $view,
            'purchase-orders.offer.file' => $view,
            'purchase-orders.signed.file' => $view,
            'purchase-orders.vendor-photos.show' => $officer,
            'purchase-orders.payments.invoice' => $payView,
            'purchase-orders.store' => $make,
            'purchase-orders.update' => $make,
            'purchase-orders.issue.store' => $document,
            'purchase-orders.cancellation.store' => $make,
            'purchase-orders.completion.store' => $document,
            'purchase-orders.confirmation.store' => $document,
            'purchase-orders.confirmation.scan.store' => $document,
            'purchase-orders.work-sessions.store' => $officer,
            'purchase-orders.work-sessions.closure.store' => $officer,
            'purchase-orders.work-sessions.link.store' => $officer,
            'purchase-orders.status-proposals.approve' => $officer,
            'purchase-orders.status-proposals.reject' => $officer,
            'purchase-orders.payments.store' => $pay,
            'purchase-orders.payments.void' => $pay,
            'maintenance.recommendations.index' => $view,
            'follow-ups.index' => $officer,
            'follow-ups.close' => $officer,
            'status-proposals.index' => $officer,
            'assets.maintenance-schedule.update' => $make,
            'assets.maintenances.store' => $make,
            'assets.maintenances.photo' => self::ALL_ROLES,
            'master-data.work-types.index' => $master,
            'master-data.work-types.store' => $master,
            'master-data.work-types.update' => $master,
            'master-data.work-types.destroy' => $master,
        ];
    }

    /**
     * Seluruh nama rute modul Fase 6 yang terdaftar.
     *
     * @return list<string>
     */
    private function phase6RouteNames(): array
    {
        $names = [];

        foreach (Route::getRoutes() as $route) {
            if (preg_match('/^(purchase-orders\.|maintenance\.|follow-ups\.|status-proposals\.|assets\.maintenance|master-data\.work-types\.)/', (string) $route->getName()) === 1) {
                $names[] = (string) $route->getName();
            }
        }

        sort($names, SORT_STRING);

        return $names;
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function sevenRoles(): array
    {
        return array_combine(self::ALL_ROLES, array_map(fn (string $role): array => [$role], self::ALL_ROLES));
    }

    /** Vendor masuk pada menit baru (batas laju penukaran per IP). */
    private function vendorSignInLater(string $token): void
    {
        $this->travel(61)->seconds();
        $this->vendorSignIn($token);
    }

    /**
     * PO Terbit satu aset yang sudah dikerjakan vendor sampai Selesai (pengguna Inventaris sudah masuk).
     */
    private function completedOrder(Asset $asset): string
    {
        $orderId = $this->createPo([$asset]);
        $this->issuePo($orderId);
        $session = $this->openVendorSession($orderId);
        $this->vendorSignInLater($session['token']);
        $this->vendorComplete($asset->asset_number);
        $this->vendorSubmit()->assertOk();
        $this->assertSame('selesai', $this->orderStatusOf($orderId));

        return $orderId;
    }

    private function issuedOrder(Asset $asset): string
    {
        $orderId = $this->createPo([$asset]);
        $this->issuePo($orderId);

        return $orderId;
    }

    #[DataProvider('sevenRoles')]
    public function test_f6_t5_each_seeded_role_gets_exactly_the_phase_6_doors_of_the_prd_10_matrix(string $roleCode): void
    {
        $expected = self::expectedRolesByRoute();
        $names = array_keys($expected);
        sort($names, SORT_STRING);
        $this->assertCount(37, $names);
        $this->assertSame($names, $this->phase6RouteNames(), 'Rute Fase 6 baru/hilang: perbarui tabel harapan dari PRD-10.');

        $user = $this->staff($roleCode);
        $setup = $this->userWithSeededRole('inventaris', [$this->sy]);

        // -- Keadaan per pintu, dibangun lewat HTTP oleh Inventaris ----------------------------------
        $this->become($setup);
        $assets = array_map(fn (): Asset => $this->readyAsset(), range(1, 22));
        $draft = $this->createPo([$assets[0]]);
        $draftForIssue = $this->createPo([$assets[1]]);
        $toCancel = $this->issuedOrder($assets[2]);

        $inProgress = $this->issuedOrder($assets[3]);
        $session = $this->openVendorSession($inProgress);
        $this->vendorSignInLater($session['token']);
        $this->vendorComplete($assets[3]->asset_number);
        $this->postJson(route('purchase-orders.work-sessions.closure.store', [$inProgress, $session['id']]))->assertOk();
        $this->assertSame('dalam_pengerjaan', $this->orderStatusOf($inProgress));

        $done = $this->completedOrder($assets[4]);
        $confirmed = $this->completedOrder($assets[5]);
        $this->issueConfirmationOf($confirmed);
        $closed = $this->completedOrder($assets[6]);
        $this->issueConfirmationOf($closed);
        $this->assertRedirectOk($this->uploadConfirmation($closed));
        $this->assertSame('ditutup', $this->orderStatusOf($closed));

        $incidental = $this->createPo([$assets[7]], 'insidental');
        $forSession = $this->issuedOrder($assets[8]);
        $forClosure = $this->issuedOrder($assets[9]);
        $closureSession = $this->openVendorSession($forClosure);
        $forLink = $this->issuedOrder($assets[10]);
        $linkSession = $this->openVendorSession($forLink);

        $proposalOrder = $this->createPo([$assets[11], $assets[12], $assets[13]]);
        $this->issuePo($proposalOrder);
        $proposalSession = $this->openVendorSession($proposalOrder);
        $this->vendorSignInLater($proposalSession['token']);

        foreach ([$assets[11], $assets[12], $assets[13]] as $asset) {
            $this->vendorStart($asset->asset_number);
            $this->vendorPhoto($asset->asset_number, 'before');
            $this->vendorPropose($asset->asset_number);
        }

        $toApprove = $this->proposalIdFor($assets[11]->id);
        $toReject = $this->proposalIdFor($assets[12]->id);
        $this->assertRedirectOk($this->post(route('purchase-orders.status-proposals.approve', [$proposalOrder, $this->proposalIdFor($assets[13]->id)]), ['note' => 'Siapkan Tindak Lanjut']));
        $followUp = $this->followUpIdFor($assets[13]->id);

        $payStore = $this->issuedOrder($assets[14]);
        $payVoid = $this->issuedOrder($assets[15]);
        $this->recordPaymentVia($payVoid, '100000.00', 0, $this->pdf('invoice.pdf'))->assertStatus(201);
        $payment = $this->paymentIdOf($payVoid);

        $forSchedule = $assets[16];
        $forRecord = $assets[17];
        // Dibaca SEBELUM Jenis Pekerjaan uji dibuat: jenis yang dipakai catatan tidak boleh sama dengan yang dibuang pintu `destroy`.
        $usedWorkType = $this->workTypeId($this->sy);
        $this->assertRedirectOk($this->recordMaintenanceVia($assets[18], '2026-11-02', photos: true));
        $record = (string) DB::table('asset_maintenances')->where('asset_id', $assets[18]->id)->value('id');
        [$workTypeToUpdate, $workTypeToDiscard] = $this->inTenant($this->sy, fn (): array => [
            WorkType::query()->create(['name' => 'Jenis Uji Ubah', 'is_active' => true])->id,
            WorkType::query()->create(['name' => 'Jenis Uji Buang', 'is_active' => true])->id,
        ]);
        $free = $assets[19];
        $scanned = $assets[20];

        $revision = fn (string $id): int => $this->revisionOf($id);
        $count = fn (string $table, string $column, string $value): int => DB::table($table)->where($column, $value)->count();
        $linkHash = (string) $this->row('work_sessions', $linkSession['id'])->token_hash;
        $orderCount = DB::table('purchase_orders')->count();

        $draftBody = fn (Asset $asset): array => [
            'mitra_id' => $this->vendorPartner()->id, 'subject' => 'Isian pintu',
            'items' => [['asset_id' => $asset->id, 'unit_price' => '1500000.00', 'quantity' => 1]],
        ];

        /** @var array<string, array{0: string, 1: string, 2: array<string, mixed>, 3: (\Closure(): bool)|null}> $doors metode, url, isi, efek tulis */
        $doors = [
            'purchase-orders.index' => ['GET', route('purchase-orders.index'), [], null],
            'purchase-orders.create' => ['GET', route('purchase-orders.create', 'rutin'), [], null],
            'purchase-orders.scan-candidate' => ['GET', route('purchase-orders.scan-candidate', ['code' => $scanned->asset_number]), [], null],
            'purchase-orders.show' => ['GET', route('purchase-orders.show', $draft), [], null],
            'purchase-orders.edit' => ['GET', route('purchase-orders.edit', $draft), [], null],
            'purchase-orders.print' => ['GET', route('purchase-orders.print', $draft), [], null],
            'purchase-orders.confirmation.print' => ['GET', route('purchase-orders.confirmation.print', $closed), [], null],
            'purchase-orders.confirmation.file' => ['GET', route('purchase-orders.confirmation.file', $closed), [], null],
            'purchase-orders.offer.file' => ['GET', route('purchase-orders.offer.file', $incidental), [], null],
            'purchase-orders.signed.file' => ['GET', route('purchase-orders.signed.file', $closed), [], null],
            'purchase-orders.vendor-photos.show' => ['GET', route('purchase-orders.vendor-photos.show', [$proposalOrder, $this->photoIdOf($proposalOrder)]), [], null],
            'purchase-orders.payments.invoice' => ['GET', route('purchase-orders.payments.invoice', [$payVoid, $payment]), [], null],
            'maintenance.recommendations.index' => ['GET', route('maintenance.recommendations.index'), [], null],
            'follow-ups.index' => ['GET', route('follow-ups.index'), [], null],
            'status-proposals.index' => ['GET', route('status-proposals.index'), [], null],
            'assets.maintenances.photo' => ['GET', route('assets.maintenances.photo', [$assets[18]->id, $record, 'before']), [], null],
            'master-data.work-types.index' => ['GET', route('master-data.work-types.index'), [], null],
            'purchase-orders.store' => ['POST', route('purchase-orders.store'), ['po_type' => 'rutin', ...$draftBody($free)], fn (): bool => DB::table('purchase_orders')->count() === $orderCount + 1],
            'purchase-orders.update' => ['PUT', route('purchase-orders.update', $draft), [...$draftBody($assets[0]), 'expected_revision' => $revision($draft)], fn (): bool => $revision($draft) === 2],
            'purchase-orders.issue.store' => ['POST', route('purchase-orders.issue.store', $draftForIssue), ['signed_scan' => $this->pdf('ttd.pdf'), 'expected_revision' => $revision($draftForIssue)], fn (): bool => $this->orderStatusOf($draftForIssue) === 'terbit'],
            'purchase-orders.cancellation.store' => ['POST', route('purchase-orders.cancellation.store', $toCancel), ['reason' => 'Alasan', 'expected_revision' => $revision($toCancel)], fn (): bool => $this->orderStatusOf($toCancel) === 'dibatalkan'],
            'purchase-orders.completion.store' => ['POST', route('purchase-orders.completion.store', $inProgress), ['expected_revision' => $revision($inProgress)], fn (): bool => $this->orderStatusOf($inProgress) === 'selesai'],
            'purchase-orders.confirmation.store' => ['POST', route('purchase-orders.confirmation.store', $done), ['me_name' => 'M&E', 'expected_revision' => $revision($done)], fn (): bool => $this->row('purchase_orders', $done)->confirmation_issued_at !== null],
            'purchase-orders.confirmation.scan.store' => ['POST', route('purchase-orders.confirmation.scan.store', $confirmed), ['confirmation_scan' => $this->pdf('konfirmasi.pdf'), 'expected_revision' => $revision($confirmed)], fn (): bool => $this->orderStatusOf($confirmed) === 'ditutup'],
            'purchase-orders.work-sessions.store' => ['POST', route('purchase-orders.work-sessions.store', $forSession), ['spk_number' => 'SPK/T5'], fn (): bool => $count('work_sessions', 'purchase_order_id', $forSession) === 1],
            'purchase-orders.work-sessions.closure.store' => ['POST', route('purchase-orders.work-sessions.closure.store', [$forClosure, $closureSession['id']]), [], fn (): bool => $this->row('work_sessions', $closureSession['id'])->closed_at !== null],
            'purchase-orders.work-sessions.link.store' => ['POST', route('purchase-orders.work-sessions.link.store', [$forLink, $linkSession['id']]), [], fn (): bool => $this->row('work_sessions', $linkSession['id'])->token_hash !== $linkHash],
            'purchase-orders.status-proposals.approve' => ['POST', route('purchase-orders.status-proposals.approve', [$proposalOrder, $toApprove]), ['note' => 'Setuju'], fn (): bool => $this->row('vendor_status_proposals', $toApprove)->decision === 'disetujui'],
            'purchase-orders.status-proposals.reject' => ['POST', route('purchase-orders.status-proposals.reject', [$proposalOrder, $toReject]), ['note' => 'Tolak'], fn (): bool => $this->row('vendor_status_proposals', $toReject)->decision === 'ditolak'],
            'purchase-orders.payments.store' => ['POST', route('purchase-orders.payments.store', $payStore), ['amount' => '100000.00', 'paid_on' => '2026-11-02', 'expected_entry_count' => 0], fn (): bool => $count('purchase_order_payments', 'purchase_order_id', $payStore) === 1],
            'purchase-orders.payments.void' => ['POST', route('purchase-orders.payments.void', [$payVoid, $payment]), ['reason' => 'Salah', 'expected_entry_count' => 1], fn (): bool => $count('purchase_order_payments', 'purchase_order_id', $payVoid) === 2],
            'follow-ups.close' => ['POST', route('follow-ups.close', $followUp), ['note' => 'Selesai'], fn (): bool => $this->row('follow_up_items', $followUp)->status === 'ditutup'],
            'assets.maintenance-schedule.update' => ['PUT', route('assets.maintenance-schedule.update', $forSchedule->id), ['interval_type' => 'month', 'interval_value' => 1, 'interval_basis' => 'paid', 'next_due_at' => '2026-12-01'], fn (): bool => $count('asset_maintenance_schedules', 'asset_id', $forSchedule->id) === 1],
            'assets.maintenances.store' => ['POST', route('assets.maintenances.store', $forRecord->id), ['maintenance_date' => '2026-11-02', 'master_work_type_id' => $usedWorkType], fn (): bool => $count('asset_maintenances', 'asset_id', $forRecord->id) === 1],
            'master-data.work-types.store' => ['POST', route('master-data.work-types.store'), ['name' => 'Jenis Uji Baru'], fn (): bool => $count('master_work_types', 'name', 'Jenis Uji Baru') === 1],
            'master-data.work-types.update' => ['PUT', route('master-data.work-types.update', $workTypeToUpdate), ['name' => 'Jenis Uji Sudah Diubah'], fn (): bool => $this->row('master_work_types', $workTypeToUpdate)->name === 'Jenis Uji Sudah Diubah'],
            'master-data.work-types.destroy' => ['DELETE', route('master-data.work-types.destroy'), ['ids' => [$workTypeToDiscard]], fn (): bool => $this->row('master_work_types', $workTypeToDiscard)->deleted_at !== null],
        ];
        $doorNames = array_keys($doors);
        sort($doorNames, SORT_STRING);
        $this->assertSame($names, $doorNames, 'Tiap rute harapan harus diketuk.');

        // -- Ketukan sebagai role yang diuji ----------------------------------------------------------
        $this->travel(61)->seconds();
        $this->become($user);
        $mismatches = [];

        foreach ($doors as $name => [$method, $url, $payload, $effect]) {
            $files = array_filter($payload, fn (mixed $value): bool => $value instanceof UploadedFile);
            $headers = str_starts_with($name, 'purchase-orders.work-sessions.') ? ['HTTP_ACCEPT' => 'application/json'] : [];
            $response = $this->call($method, $url, array_diff_key($payload, $files), [], $files, $headers);
            $status = $response->getStatusCode();
            $errors = session('errors');
            $permitted = in_array($roleCode, $expected[$name], true);

            if ($permitted && ($status < 200 || $status >= 400 || ($errors !== null && $errors->any()))) {
                $mismatches[] = "{$roleCode}: {$name} seharusnya lolos, dapat {$status} ".($errors !== null && $errors->any() ? json_encode($errors->getBag('default')->toArray()) : '');
            }

            if (! $permitted && $status !== 403) {
                $mismatches[] = "{$roleCode}: {$name} seharusnya 403, dapat {$status}";
            }

            if ($effect !== null && $effect() !== $permitted) {
                $mismatches[] = "{$roleCode}: efek tulis {$name} ".($permitted ? 'seharusnya terjadi' : 'seharusnya TIDAK terjadi');
            }
        }

        $this->assertSame([], $mismatches, implode("\n", $mismatches));
    }

    // =============================================================================
    // F6-T6 -- Isolasi tenant lintas modul
    // =============================================================================

    private const JP_TABLES = [
        'assets', 'purchase_orders', 'purchase_order_items', 'purchase_order_status_events', 'work_sessions', 'work_session_events',
        'vendor_work_items', 'vendor_work_photos', 'vendor_status_proposals', 'follow_up_items', 'purchase_order_payments',
        'asset_maintenance_schedules', 'asset_maintenances', 'master_work_types',
    ];

    /**
     * Sidik seluruh baris JP pada tabel modul.
     *
     * @return array<string, array{count: int, sha1: string}>
     */
    private function jpSnapshot(): array
    {
        $snapshot = [];

        foreach (self::JP_TABLES as $table) {
            $rows = DB::table($table)->where('tenant_id', $this->jp->id)->orderBy('id')->get();
            $snapshot[$table] = ['count' => $rows->count(), 'sha1' => sha1(json_encode($rows, JSON_THROW_ON_ERROR))];
        }

        return $snapshot;
    }

    /**
     * Dunia lengkap satu tenant (dibangun lewat HTTP oleh pengguna yang sudah masuk di tenant itu): PO dengan sesi terbuka,
     * pekerjaan vendor berfoto, satu usulan disetujui (Tindak Lanjut) dan satu menunggu, pembayaran berinvoice, scan ber-TTD,
     * jadwal jatuh tempo, catatan pemeliharaan berfoto, PO Draft, dan Jenis Pekerjaan.
     *
     * @return array<string, string>
     */
    private function buildWorld(Tenant $tenant): array
    {
        $assets = array_map(fn (): Asset => $this->readyAsset($tenant), range(1, 5));
        [$first, $second, $draftAsset, $scheduled, $maintained] = $assets;

        $order = $this->createPo([$first, $second], 'insidental');
        $this->issuePo($order);
        $session = $this->openVendorSession($order);
        $this->vendorSignInLater($session['token']);

        foreach ([$first, $second] as $asset) {
            $this->vendorStart($asset->asset_number);
            $this->vendorPhoto($asset->asset_number, 'before');
            $this->vendorPropose($asset->asset_number);
        }

        $approved = $this->proposalIdFor($first->id);
        $pending = $this->proposalIdFor($second->id);
        $this->assertRedirectOk($this->post(route('purchase-orders.status-proposals.approve', [$order, $approved]), ['note' => 'Setuju']));
        $this->recordPaymentVia($order, '100000.00', 0, $this->pdf('invoice.pdf'))->assertStatus(201);
        $draft = $this->createPo([$draftAsset]);
        $this->scheduleVia($scheduled, '2026-11-20', '2026-10-20');
        $this->assertRedirectOk($this->recordMaintenanceVia($maintained, '2026-11-02', photos: true, tenant: $tenant));

        return [
            'order' => $order,
            'draft' => $draft,
            'session' => $session['id'],
            'proposal' => $pending,
            'approved' => $approved,
            'followUp' => $this->followUpIdFor($first->id),
            'photo' => $this->photoIdOf($order),
            'payment' => $this->paymentIdOf($order),
            'asset' => $first->id,
            'scheduled' => $scheduled->id,
            'maintained' => $maintained->id,
            'maintenance' => (string) DB::table('asset_maintenances')->where('asset_id', $maintained->id)->value('id'),
            'workType' => $this->workTypeId($tenant),
            'assetNumber' => $first->asset_number,
        ];
    }

    /**
     * Setiap pintu ber-parameter model Fase 6, diisi id `$parent` (induk) dan `$child` (anak).
     *
     * @param  array<string, string>  $parent
     * @param  array<string, string>  $child
     * @return array<string, array{0: string, 1: string, 2: array<string, mixed>}>
     */
    private function modelDoors(array $parent, array $child): array
    {
        $po = $parent['order'];
        $body = ['expected_revision' => 1, 'note' => 'x', 'reason' => 'x', 'me_name' => 'x', 'expected_entry_count' => 1];

        return [
            'purchase-orders.show' => ['GET', route('purchase-orders.show', $po), []],
            'purchase-orders.edit' => ['GET', route('purchase-orders.edit', $parent['draft']), []],
            'purchase-orders.print' => ['GET', route('purchase-orders.print', $po), []],
            'purchase-orders.confirmation.print' => ['GET', route('purchase-orders.confirmation.print', $po), []],
            'purchase-orders.confirmation.file' => ['GET', route('purchase-orders.confirmation.file', $po), []],
            'purchase-orders.offer.file' => ['GET', route('purchase-orders.offer.file', $po), []],
            'purchase-orders.signed.file' => ['GET', route('purchase-orders.signed.file', $po), []],
            'purchase-orders.update' => ['PUT', route('purchase-orders.update', $parent['draft']), $body],
            'purchase-orders.issue.store' => ['POST', route('purchase-orders.issue.store', $parent['draft']), $body],
            'purchase-orders.cancellation.store' => ['POST', route('purchase-orders.cancellation.store', $po), $body],
            'purchase-orders.completion.store' => ['POST', route('purchase-orders.completion.store', $po), $body],
            'purchase-orders.confirmation.store' => ['POST', route('purchase-orders.confirmation.store', $po), $body],
            'purchase-orders.confirmation.scan.store' => ['POST', route('purchase-orders.confirmation.scan.store', $po), $body],
            'purchase-orders.work-sessions.store' => ['POST', route('purchase-orders.work-sessions.store', $po), ['spk_number' => 'X']],
            'purchase-orders.work-sessions.closure.store' => ['POST', route('purchase-orders.work-sessions.closure.store', [$po, $child['session']]), []],
            'purchase-orders.work-sessions.link.store' => ['POST', route('purchase-orders.work-sessions.link.store', [$po, $child['session']]), []],
            'purchase-orders.status-proposals.approve' => ['POST', route('purchase-orders.status-proposals.approve', [$po, $child['proposal']]), $body],
            'purchase-orders.status-proposals.reject' => ['POST', route('purchase-orders.status-proposals.reject', [$po, $child['proposal']]), $body],
            'purchase-orders.vendor-photos.show' => ['GET', route('purchase-orders.vendor-photos.show', [$po, $child['photo']]), []],
            'purchase-orders.payments.store' => ['POST', route('purchase-orders.payments.store', $po), [...$body, 'amount' => '1.00', 'paid_on' => '2026-11-02']],
            'purchase-orders.payments.void' => ['POST', route('purchase-orders.payments.void', [$po, $child['payment']]), $body],
            'purchase-orders.payments.invoice' => ['GET', route('purchase-orders.payments.invoice', [$po, $child['payment']]), []],
            'follow-ups.close' => ['POST', route('follow-ups.close', $child['followUp']), ['note' => 'x']],
            'assets.maintenance-schedule.update' => ['PUT', route('assets.maintenance-schedule.update', $parent['scheduled']), ['interval_type' => 'month', 'interval_value' => 2, 'interval_basis' => 'paid', 'next_due_at' => '2026-12-30']],
            'assets.maintenances.store' => ['POST', route('assets.maintenances.store', $parent['maintained']), ['maintenance_date' => '2026-11-02', 'master_work_type_id' => $child['workType']]],
            'assets.maintenances.photo' => ['GET', route('assets.maintenances.photo', [$parent['maintained'], $child['maintenance'], 'before']), []],
            'master-data.work-types.update' => ['PUT', route('master-data.work-types.update', $child['workType']), ['name' => 'Diambil alih']],
        ];
    }

    public function test_f6_t6_no_phase_6_door_of_the_active_tenant_reaches_the_other_tenants_data(): void
    {
        $admin = $this->userWithSeededRole('admin', [$this->sy, $this->jp]);
        // Tambahan di luar katalog: Inventaris dua tenant, supaya 404 tidak pernah datang dari kapabilitas dan daftar G11/7.5 teruji.
        $inventaris = $this->userWithSeededRole('inventaris', [$this->sy, $this->jp]);

        $this->become($inventaris, $this->jp);
        $jp = $this->buildWorld($this->jp);
        $this->become($inventaris, $this->sy);
        $sy = $this->buildWorld($this->sy);

        $before = $this->jpSnapshot();
        foreach ($before as $table => $state) {
            $this->assertGreaterThan(0, $state['count'], "Data JP kosong di {$table}: uji isolasi akan lulus palsu.");
        }

        // Daftar rute ber-parameter model = semua rute Fase 6 yang punya parameter selain jenis PO.
        $parameterised = [];
        foreach (Route::getRoutes() as $route) {
            if (in_array((string) $route->getName(), $this->phase6RouteNames(), true) && array_diff($route->parameterNames(), ['type', 'kind']) !== []) {
                $parameterised[] = (string) $route->getName();
            }
        }
        sort($parameterised, SORT_STRING);
        $covered = array_keys($this->modelDoors($jp, $jp));
        sort($covered, SORT_STRING);
        $this->assertSame($parameterised, $covered, 'Rute ber-parameter baru harus ikut diuji.');

        $this->assertSame(404, $this->call('GET', route('purchase-orders.show', $jp['order']))->getStatusCode());

        $failures = [];

        foreach (['admin' => $admin, 'inventaris' => $inventaris] as $role => $user) {
            $this->become($user, $this->sy);

            // Induk JP + anak JP; lalu induk SY + anak JP (bukan sekadar induk yang tersaring).
            $mixed = array_intersect_key($this->modelDoors($sy, $jp), array_flip([
                'purchase-orders.work-sessions.closure.store', 'purchase-orders.work-sessions.link.store',
                'purchase-orders.status-proposals.approve', 'purchase-orders.status-proposals.reject',
                'purchase-orders.vendor-photos.show', 'purchase-orders.payments.void', 'purchase-orders.payments.invoice',
                'assets.maintenances.photo',
            ]));

            foreach (['induk JP' => $this->modelDoors($jp, $jp), 'induk SY, anak JP' => $mixed] as $label => $doors) {
                foreach ($doors as $name => [$method, $url, $payload]) {
                    $status = $this->call($method, $url, $payload, [], [], ['HTTP_ACCEPT' => 'application/json'])->getStatusCode();
                    // Satu-satunya pintu yang anaknya TIDAK diikat model (`{photo}` string, G-337): dengan induk SY, bukan pemegang
                    // `viewStatusProposals` ditolak 403 sebelum foto dicari (jawaban sama untuk foto apa pun); pemegang mendapat 404.
                    $expectedStatus = $role === 'admin' && $label === 'induk SY, anak JP' && $name === 'purchase-orders.vendor-photos.show' ? 403 : 404;

                    if ($status !== $expectedStatus) {
                        $failures[] = "{$role} {$label}: {$name} harus {$expectedStatus}, dapat {$status}";
                    }
                }
            }
        }

        $this->assertSame([], $failures, implode("\n", $failures));

        // 403 Admin di atas tidak boleh membedakan foto JP yang ADA dari id fiktif (tanpa kebocoran keberadaan).
        $this->become($admin, $this->sy);
        $answer = function (string $photoId) use ($sy): array {
            $response = $this->call('GET', route('purchase-orders.vendor-photos.show', [$sy['order'], $photoId]), [], [], [], ['HTTP_ACCEPT' => 'application/json']);

            return [$response->getStatusCode(), $response->getContent()];
        };
        $fictivePhoto = (string) Str::uuid7();
        $this->assertSame(0, DB::table('vendor_work_photos')->where('id', $fictivePhoto)->count());
        $this->assertSame(1, DB::table('vendor_work_photos')->where('id', $jp['photo'])->where('tenant_id', $this->jp->id)->count());
        $this->assertSame($answer($fictivePhoto), $answer($jp['photo']));

        // Pintu tanpa parameter model yang membawa id JP di badan atau query.
        $this->become($admin, $this->sy);
        $this->delete(route('master-data.work-types.destroy'), ['ids' => [$jp['workType']]])->assertNotFound();
        $this->become($inventaris, $this->sy);
        $orders = DB::table('purchase_orders')->count();
        $this->post(route('purchase-orders.store'), [
            'po_type' => 'rutin', 'mitra_id' => $this->vendorPartner()->id, 'subject' => 'x',
            'items' => [['asset_id' => $jp['asset'], 'unit_price' => '1.00', 'quantity' => 1]],
        ]);
        $this->assertSame($orders, DB::table('purchase_orders')->count(), 'PO atas aset tenant lain tidak boleh terbuat.');
        $form = $this->props($this->get(route('purchase-orders.create', ['type' => 'rutin', 'ids' => [$jp['asset']]]))->assertOk());
        $this->assertSame([], $form['rows']);
        $this->assertSame(1, $form['unavailable_count']);
        $this->get(route('assets.show', $jp['asset']))->assertNotFound();
        $this->get(route('scan.assets.show', $jp['asset']))->assertNotFound();

        // Pencarian kode scan: nomor aset JP tidak dapat dibedakan dari nomor fiktif.
        $fictiveNumber = preg_replace('/-\d{6}-/', '-999999-', $jp['assetNumber']);
        $this->assertNotSame($jp['assetNumber'], $fictiveNumber);
        $fictive = $this->getJson(route('purchase-orders.scan-candidate', ['code' => $fictiveNumber]));
        $foreign = $this->getJson(route('purchase-orders.scan-candidate', ['code' => $jp['assetNumber']]));
        $this->assertSame(422, $foreign->getStatusCode());
        $this->assertSame($fictive->getStatusCode(), $foreign->getStatusCode());
        $this->assertSame($fictive->json(), $foreign->json());
        $this->assertSame('not_found', $foreign->json('reason'));

        // Daftar: hanya baris SY (kontrol positif: baris SY ada).
        $orderIds = array_column($this->props($this->getScreen(route('purchase-orders.index'), ['purchase_orders'])->assertOk())['purchase_orders']['data'], 'id');
        $this->assertEqualsCanonicalizing([$sy['order'], $sy['draft']], $orderIds);
        $due = array_column(array_column($this->props($this->getScreen(route('maintenance.recommendations.index'), ['due_this_month', 'overdue'])->assertOk())['due_this_month']['data'], 'asset'), 'id');
        $this->assertSame([$sy['scheduled']], $due);
        $followUps = array_column($this->props($this->getScreen(route('follow-ups.index'), ['follow_ups'])->assertOk())['follow_ups']['data'], 'id');
        $this->assertSame([$sy['followUp']], $followUps);
        $pendingPage = $this->getScreen(route('status-proposals.index'), ['pending_proposals'])->assertOk();
        $pendingRows = $this->props($pendingPage)['pending_proposals'];
        $this->assertSame(1, $pendingRows['total']);
        $this->assertStringContainsString($sy['order'], json_encode($pendingRows, JSON_UNESCAPED_SLASHES));
        $this->assertStringNotContainsString($jp['order'], json_encode($pendingRows, JSON_UNESCAPED_SLASHES));
        $assetIds = array_column($this->props($this->getScreen(route('assets.index'))->assertOk())['assets']['data'], 'id');
        $this->assertContains($sy['asset'], $assetIds);
        $this->assertCount(5, $assetIds);
        $this->assertNotContains($jp['asset'], $assetIds);

        $this->assertSame($before, $this->jpSnapshot(), 'Tidak satu pun pintu SY boleh mengubah data JP.');

        // Kontrol positif untuk `store` di atas: isian yang sama atas aset SY bebas membuat PO.
        $this->createPo([$this->readyAsset()]);
    }

    // =============================================================================
    // F6-T7 -- Dokumen tanpa bocor dan tanpa yatim (Gate 4)
    // =============================================================================

    public function test_f6_t7_documents_never_expose_storage_paths_leave_no_orphans_and_stay_privately_downloadable(): void
    {
        $this->assertSame([], $this->localFiles(), 'Disk privat kosong di awal.');
        $routine = $this->runRoutineFlow();

        $inventaris = $this->staff('inventaris');
        $admin = $this->staff('admin');
        $sarpras = $this->staff('sarpras');
        $pages = [];

        // PO insidental (penawaran) dengan invoice; props Portal dikumpulkan selagi sesi terbuka.
        $this->at('2026-11-06 02:00:00');
        $c = $this->readyAsset();
        $this->become($inventaris);
        $order = $this->createPo([$c], 'insidental');
        $this->issuePo($order);
        $session = $this->openVendorSession($order);
        $this->vendorSignIn($session['token']);
        $this->vendorStart($c->asset_number);
        $this->vendorPhoto($c->asset_number, 'before');
        $this->vendorPhoto($c->asset_number, 'after');
        $this->vendorPropose($c->asset_number);

        foreach (['H02' => '/portal/pekerjaan', 'H03' => '/portal/pindai', 'H04' => "/portal/aset/{$c->asset_number}", 'H05' => "/portal/aset/{$c->asset_number}/usulan", 'H06' => '/portal/kirim'] as $screen => $url) {
            $pages[$screen] = $this->portalPage($this->browseGet($url)->assertOk())['props'];
        }

        $this->vendorFinish($c->asset_number);
        $pages['H04 selesai'] = $this->portalPage($this->browseGet("/portal/aset/{$c->asset_number}")->assertOk())['props'];
        $this->vendorSubmit()->assertOk();
        $this->assertSame('selesai', $this->orderStatusOf($order));
        $this->recordPaymentVia($order, '100000.00', 0, $this->pdf('invoice.pdf'))->assertStatus(201);
        // Setujui usulan C supaya G11 memuat baris terbuka (Tindak Lanjut alur rutin sudah ditutup).
        $this->assertRedirectOk($this->post(route('purchase-orders.status-proposals.approve', [$order, $this->proposalIdFor($c->id)]), ['note' => 'Setuju']));

        // Satu Ditutup GAGAL (`schedule_changed`): berkas unggahannya tidak boleh tertinggal.
        $this->become($admin);
        $this->issueConfirmationOf($order);
        $filesBefore = $this->localFiles();
        $this->call('POST', route('purchase-orders.confirmation.scan.store', $order), [
            'expected_revision' => $this->revisionOf($order), 'update_schedules' => '1', 'expected_schedules' => [$c->id => '2026-12-01'],
        ], [], ['confirmation_scan' => $this->pdf('gagal.pdf')], ['HTTP_ACCEPT' => 'application/json'])
            ->assertStatus(409)->assertJsonPath('reason', 'schedule_changed');
        $this->assertSame('selesai', $this->orderStatusOf($order));
        $this->assertSame($filesBefore, $this->localFiles(), 'Tutup yang gagal meninggalkan berkas yatim.');

        // Lalu Tutup yang BERHASIL: PO Insidental sampai Ditutup (Gate 1), tepat satu berkas baru.
        $this->assertRedirectOk($this->uploadConfirmation($order));
        $this->assertSame('ditutup', $this->orderStatusOf($order));
        $this->assertCount(count($filesBefore) + 1, $this->localFiles());

        // Foto pemeliharaan internal.
        $this->become($sarpras);
        $this->assertRedirectOk($this->recordMaintenanceVia($routine['outside'], '2026-11-06', photos: true));
        $record = (string) DB::table('asset_maintenances')->value('id');

        // (b) Berkas di disk == jalur di kolom basis data, tidak lebih tidak kurang (tanpa penyaring awalan).
        $recorded = $this->recordedPaths();
        $this->assertSame($recorded, $this->localFiles());
        $this->assertCount(1, DB::table('purchase_orders')->whereNotNull('offer_path')->get());
        $this->assertSame(2, DB::table('purchase_orders')->whereNotNull('signed_scan_path')->count());
        $this->assertSame(2, DB::table('purchase_orders')->whereNotNull('confirmation_scan_path')->count());
        $this->assertSame(1, DB::table('purchase_order_payments')->whereNotNull('invoice_path')->count());
        $this->assertSame(6, DB::table('vendor_work_photos')->count());
        $this->assertSame(1, DB::table('asset_maintenances')->whereNotNull('photo_before_path')->whereNotNull('photo_after_path')->count());
        $this->assertCount(14, $recorded);

        // (a) Tidak ada jalur penyimpanan di prop mana pun (termasuk tertunda).
        $this->become($inventaris);
        foreach ([$routine['order'], $order] as $index => $id) {
            $pages["Detail PO {$index}"] = $this->props($this->get(route('purchase-orders.show', $id))->assertOk());
        }
        $this->assertContains('payments', $pages['Detail PO 1']['tabs']);
        $this->assertContains('work_sessions', $pages['Detail PO 1']['tabs']);
        $this->assertContains('status_proposals', $pages['Detail PO 1']['tabs']);
        $this->assertContains('crosscheck', $pages['Detail PO 1']['tabs']);
        $this->assertContains('documents', $pages['Detail PO 1']['tabs']);
        $this->assertNotEmpty($pages['Detail PO 1']['status_proposals']);
        $this->assertNotEmpty($pages['Detail PO 1']['payments']['entries']);
        $pages['Daftar PO'] = $this->props($this->getScreen(route('purchase-orders.index'), ['purchase_orders'])->assertOk());
        $this->assertCount(2, $pages['Daftar PO']['purchase_orders']['data']);
        foreach (['A' => $routine['a'], 'C' => $c, 'luar' => $routine['outside']] as $label => $asset) {
            $pages["Detail Aset {$label}"] = $this->props($this->get(route('assets.show', $asset->id))->assertOk());
            $this->assertNotEmpty($pages["Detail Aset {$label}"]['maintenance_history']);
        }
        $pages['G11'] = $this->props($this->getScreen(route('follow-ups.index'), ['follow_ups'])->assertOk());
        $this->assertNotEmpty($pages['G11']['follow_ups']['data']);

        $needles = ['purchase-orders/'.$this->sy->id.'/', 'vendor-work/', 'maintenances/'.$this->sy->id.'/'];
        foreach ($recorded as $path) {
            $needles[] = $path;
            $needles[] = basename($path);
        }

        foreach ($pages as $screen => $props) {
            $serialized = json_encode($props, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
            foreach ($needles as $needle) {
                $this->assertStringNotContainsString($needle, $serialized, "[{$screen}] membocorkan jalur berkas [{$needle}].");
            }
        }

        // (c) Tiap jenis dokumen terunduh oleh pemegang wewenang, privat dan tanpa tembolok.
        $payment = $this->paymentIdOf($order);
        $downloads = [
            'penawaran' => [$sarpras, route('purchase-orders.offer.file', $order)],
            'scan ber-TTD' => [$sarpras, route('purchase-orders.signed.file', $order)],
            'scan Konfirmasi' => [$sarpras, route('purchase-orders.confirmation.file', $routine['order'])],
            'scan Konfirmasi insidental' => [$sarpras, route('purchase-orders.confirmation.file', $order)],
            'invoice' => [$sarpras, route('purchase-orders.payments.invoice', [$order, $payment])],
            'foto vendor' => [$inventaris, route('purchase-orders.vendor-photos.show', [$order, $this->photoIdOf($order)])],
            'foto pemeliharaan' => [$sarpras, route('assets.maintenances.photo', [$routine['outside']->id, $record, 'before'])],
        ];

        foreach ($downloads as $label => [$user, $url]) {
            $this->become($user);
            $response = $this->get($url)->assertOk();
            $cache = (string) $response->headers->get('Cache-Control');
            $this->assertStringContainsString('private', $cache, "{$label}: Cache-Control {$cache}");
            $this->assertStringContainsString('no-store', $cache, "{$label}: Cache-Control {$cache}");
            $this->assertNotSame('', $response->streamedContent(), "{$label}: isi kosong.");
        }
    }

    // =============================================================================
    // F6-T8 -- Rahasia token beda huruf besar-kecil
    // =============================================================================

    /**
     * E4 (`PortalExchangeTest`) sudah memuat kode tenant huruf kecil dan rahasia tak dikenal, tetapi BUKAN rahasia asli
     * dengan huruf besar-kecil ditukar.
     */
    public function test_f6_t8_a_token_secret_with_swapped_letter_case_is_indistinguishable_from_an_invalid_token(): void
    {
        $asset = $this->readyAsset();
        $this->become($this->staff('inventaris'));
        $orderId = $this->createPo([$asset]);
        $this->issuePo($orderId);
        $token = $this->openVendorSession($orderId)['token'];
        [$code, $secret] = explode('.', $token, 2);
        $swapped = $code.'.'.(strtolower($secret) ^ strtoupper($secret) ^ $secret);
        $this->assertNotSame($token, $swapped);
        $this->assertSame(strtolower($token), strtolower($swapped));

        $fingerprint = function (TestResponse $response): array {
            return [$response->getStatusCode(), $response->headers->get('Location'), (string) $response->getContent()];
        };

        $this->resetBrowser();
        $wrongCase = $fingerprint($this->browsePost('/portal/masuk', ['token' => $swapped]));
        $this->resetBrowser();
        $invalid = $fingerprint($this->browsePost('/portal/masuk', ['token' => 'bukan token']));

        $this->assertSame($invalid, $wrongCase);
        $this->assertSame(303, $wrongCase[0]);
        $this->assertStringEndsWith('/portal/berakhir/tidak-berlaku', (string) $wrongCase[1]);
        $this->assertSame(0, DB::table('work_session_events')->where('type', 'signed_in')->count());

        // Kontrol positif: token asli diterima.
        $this->resetBrowser();
        $this->browsePost('/portal/masuk', ['token' => $token])->assertRedirect(url('/portal'));
        $this->assertSame(1, DB::table('work_session_events')->where('type', 'signed_in')->count());
    }
}
