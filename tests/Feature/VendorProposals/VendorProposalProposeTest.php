<?php

namespace Tests\Feature\VendorProposals;

use App\Enums\PurchaseOrderStatus;
use App\Exceptions\VendorWorkException;
use App\Models\MasterStatus;
use App\Models\PurchaseOrder;
use App\Models\VendorStatusProposal;
use App\Models\VendorWorkItem;
use App\Models\WorkSession;
use App\Support\VendorWork\VendorWorkRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Concerns\BuildsVendorWork;
use Tests\Support\VendorWorkRecorderProbe;
use Tests\TestCase;

/**
 * Checkpoint 6.9a, A2 sampai A5, A13 (fungsi murni sisi vendor), dan A14 (urutan pernyataan usul) --
 * {@see VendorWorkRecorder::propose()} dengan penulis SUNGGUHAN: usulan menunggu tanpa mengubah status aset (BR-43), urutan
 * penolakan (isian murni -> `not_in_po` identik -> sesi -> keadaan baris kerja -> status berubah), sesi yang berakhir lebih dulu
 * daripada `proposal_pending`, catatan vendor, dan UNIQUE slot sebagai lapis terakhir. Hasil dibaca dari database.
 */
class VendorProposalProposeTest extends TestCase
{
    use BuildsVendorWork, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPurchaseOrders();
        $this->fakeVendorPhotoDisk();
    }

    protected function tearDown(): void
    {
        $this->tearDownPurchaseOrders();

        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function propose(WorkSession $session, string $asset, array $data, ?VendorWorkRecorder $recorder = null, ?CarbonImmutable $now = null, ?string $hash = null): VendorStatusProposal
    {
        return ($recorder ?? $this->recorder())->propose($session->id, $hash ?? $this->hashOf($session), $asset, $data, $now ?? CarbonImmutable::now('UTC'));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function reasonOf(callable $action): VendorWorkException
    {
        try {
            $action();
        } catch (VendorWorkException $e) {
            return $e;
        }

        $this->fail('VendorWorkException seharusnya dilempar.');
    }

    private function target(string $code = 'RUSAK_BERAT'): string
    {
        return $this->statusOf($code)->id;
    }

    private function assetId(string $assetNumber): string
    {
        return (string) DB::table('assets')->where('asset_number', $assetNumber)->value('id');
    }

    private function statusOfAsset(string $assetNumber): string
    {
        return (string) DB::table('assets')->where('asset_number', $assetNumber)->value('master_status_id');
    }

    /**
     * @return array<string, mixed> kondisi database yang tidak boleh berubah oleh penolakan
     */
    private function snapshot(PurchaseOrder $order, WorkSession $session): array
    {
        return [
            'order' => (array) $this->orderRow($order),
            'session' => (array) $this->sessionRow($session),
            'proposals' => DB::table('vendor_status_proposals')->get()->map(fn (object $row): array => (array) $row)->all(),
            'histories' => DB::table('asset_status_histories')->count(),
            'follow_ups' => DB::table('follow_up_items')->count(),
            'assets' => DB::table('assets')->pluck('master_status_id', 'id')->all(),
            'items' => DB::table('vendor_work_items')->count(),
        ];
    }

    /**
     * Keadaan nyata dari database lalu aturan murni: harus sama dengan alasan yang dilempar penulis (A13).
     */
    private function pureReasonFor(string $assetNumber, WorkSession $session): ?string
    {
        $itemRow = $this->workItemRow($assetNumber);
        $item = $itemRow === null ? null : VendorWorkItem::query()->find($itemRow->id);
        $assetId = $this->assetId($assetNumber);

        return VendorWorkRecorder::proposeBlockingReason(
            $item,
            $session->id,
            DB::table('vendor_status_proposals')->where('pending_asset_id', $assetId)->exists(),
            $item === null ? 0 : DB::table('vendor_status_proposals')->where('vendor_work_item_id', $item->id)->count(),
        );
    }

    public function test_a2_a_proposal_waits_for_the_officer_and_does_not_touch_the_asset_status(): void
    {
        ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->vendorWorld(2);
        $this->completeAsset($session, $assets[0]);
        $statusBefore = $this->statusOfAsset($assets[0]);
        $orderBefore = (array) $this->orderRow($order);
        $histories = DB::table('asset_status_histories')->count();
        $now = CarbonImmutable::parse('2026-10-15 04:00:00', 'UTC');

        $proposal = $this->propose($session, $assets[0], ['status_id' => $this->target(), 'note' => '  Kompresor rusak berat  '], now: $now);

        $row = DB::table('vendor_status_proposals')->where('id', $proposal->id)->first();
        $this->assertSame(1, DB::table('vendor_status_proposals')->count());
        $this->assertSame('menunggu', $row->decision);
        $this->assertSame($row->asset_id, $row->pending_asset_id, 'Slot = asset_id selama menunggu.');
        $this->assertSame($statusBefore, $row->from_status_id);
        $this->assertSame($this->target(), $row->proposed_status_id);
        $this->assertSame($session->id, $row->work_session_id);
        $this->assertSame($order->id, $row->purchase_order_id);
        $this->assertSame($this->workItemRow($assets[0])->id, $row->vendor_work_item_id);
        $this->assertSame($this->tenant->id, $row->tenant_id);
        $this->assertSame('Kompresor rusak berat', $row->vendor_note);
        $this->assertNull($row->decided_by);
        $this->assertNull($row->decision_note);

        $this->assertSame($statusBefore, $this->statusOfAsset($assets[0]), 'Status aset TIDAK berubah (BR-43).');
        $this->assertSame($histories, DB::table('asset_status_histories')->count());
        $this->assertSame(0, DB::table('follow_up_items')->count());
        $this->assertSame($orderBefore, (array) $this->orderRow($order), 'PO tidak tersentuh (revisi, status).');
        $this->assertPurchaseOrderInvariant();
    }

    public function test_a2_a_running_asset_may_be_proposed_from_any_session_but_a_finished_one_only_from_its_own(): void
    {
        ['order' => $order, 'session' => $first, 'assets' => $assets] = $this->vendorWorld(3);
        $this->startAsset($first, $assets[0]); // berjalan
        $this->completeAsset($first, $assets[1]); // selesai di sesi pertama
        $this->manager()->close($first, $this->poUser('inventaris'), CarbonImmutable::now('UTC')); // satu sesi terbuka per PO
        $second = $this->openSession($order)->session;
        $this->assertNotNull($this->sessionRow($first)->closed_at, 'Prasyarat: sesi pertama tertutup.');

        // Berjalan, dimulai di sesi lain: boleh diusulkan dari sesi kedua.
        $running = $this->propose($second, $assets[0], ['status_id' => $this->target()]);
        $this->assertSame($second->id, $running->work_session_id);
        $this->assertSame($first->id, $this->workItemRow($assets[0])->started_work_session_id);

        // Selesai di sesi pertama: ditolak dari sesi kedua.
        $this->assertSame(VendorWorkException::REASON_NOT_WORKED_IN_SESSION, $this->reasonOf(fn () => $this->propose($second, $assets[1], ['status_id' => $this->target()]))->reason);
        $this->assertSame(1, DB::table('vendor_status_proposals')->count());
    }

    public function test_a3_each_refusal_has_its_reason_and_writes_nothing(): void
    {
        ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->vendorWorld(4);
        ['session' => $strangerSession, 'assets' => $strangerAssets] = $this->vendorWorld(1);
        $this->completeAsset($session, $assets[0]);
        $this->startAsset($session, $assets[1]);
        // $assets[2] belum dimulai. $assets[3] dipakai untuk batas jumlah.
        $good = ['status_id' => $this->target()];
        $foreignTenantAsset = $this->poAsset($this->other);
        $baik = $this->statusOf('BAIK');
        $this->assertNotSame($baik->id, $this->target(), 'Prasyarat: status tujuan sungguh berbeda dari status sekarang.');

        // Kontrol positif lebih dulu: aset 0 dapat diusulkan; lalu usul kedua = proposal_pending.
        $this->propose($session, $assets[0], $good);
        $before = $this->snapshot($order, $session);

        $cases = [
            'not_started' => [$assets[2], $good, VendorWorkException::REASON_NOT_STARTED],
            'proposal_pending' => [$assets[0], ['status_id' => $this->target('RUSAK_RINGAN')], VendorWorkException::REASON_PROPOSAL_PENDING],
            'status_changed' => [$assets[1], ['status_id' => $baik->id], VendorWorkException::REASON_STATUS_CHANGED],
        ];

        foreach ($cases as $label => [$asset, $data, $reason]) {
            $e = $this->reasonOf(fn () => $this->propose($session, $asset, $data));
            $this->assertSame($reason, $e->reason, $label);
            $this->assertSame($before, $this->snapshot($order, $session), $label);
            // Aturan murni sama dengan penulis; `status_changed` bukan bagian fungsi murni (butuh status aset terkunci).
            $this->assertSame($label === 'status_changed' ? null : $reason, $this->pureReasonFor($asset, $session), "Aturan murni: {$label}");
        }

        // not_in_po: aset PO lain, nomor fiktif, dan aset tenant lain: satu bentuk (pesan identik, tanpa nomor yang dicari).
        $messages = [];

        foreach ([$strangerAssets[0], 'FIKTIF-0001', (string) $foreignTenantAsset->asset_number] as $number) {
            $e = $this->reasonOf(fn () => $this->propose($session, $number, $good));
            $this->assertSame(VendorWorkException::REASON_NOT_IN_PO, $e->reason, $number);
            $this->assertStringNotContainsString($number, $e->getMessage());
            $messages[] = $e->getMessage();
        }

        $this->assertCount(1, array_unique($messages), 'Pesan not_in_po identik untuk ketiganya.');
        $this->assertSame($before, $this->snapshot($order, $session));

        // proposal_limit: lima usulan (diputuskan) pada baris kerja ini -> ke-6 ditolak; empat -> usulan ke-5 lolos (kontrol positif).
        $limitItem = $this->workItemRow($assets[1]);
        $this->assertNull($limitItem->finished_at);

        for ($i = 0; $i < 4; $i++) {
            VendorStatusProposal::factory()->decided()->create(['vendor_work_item_id' => $limitItem->id]);
        }

        $fifth = $this->propose($session, $assets[1], $good);
        $this->assertSame('menunggu', $fifth->decision->value);
        $this->assertSame(5, DB::table('vendor_status_proposals')->where('vendor_work_item_id', $limitItem->id)->count());
        VendorStatusProposal::unlocking(VendorStatusProposal::GUARDED_COLUMNS, function () use ($fifth): void {
            $fifth->forceFill(['decision' => 'ditolak', 'pending_asset_id' => null, 'decided_by' => $this->poUser('inventaris')->id, 'decided_at' => now(), 'decision_note' => 'Ditolak'])->save();
        });
        $after = $this->snapshot($order, $session);

        $e = $this->reasonOf(fn () => $this->propose($session, $assets[1], $good));
        $this->assertSame(VendorWorkException::REASON_PROPOSAL_LIMIT, $e->reason);
        $this->assertSame($after, $this->snapshot($order, $session));
        $this->assertSame(VendorWorkException::REASON_PROPOSAL_LIMIT, $this->pureReasonFor($assets[1], $session));
    }

    public function test_a3_a_finished_proposal_precedes_pending_and_the_precedence_order_holds(): void
    {
        // Urutan aturan murni: belum dimulai -> selesai di sesi lain -> pending -> batas.
        $session = 'sesi-ini';
        $running = new VendorWorkItem;
        $finishedHere = new VendorWorkItem;
        $finishedHere->finished_at = CarbonImmutable::now('UTC');
        $finishedHere->finished_work_session_id = $session;
        $finishedElsewhere = new VendorWorkItem;
        $finishedElsewhere->finished_at = CarbonImmutable::now('UTC');
        $finishedElsewhere->finished_work_session_id = 'sesi-lain';
        $max = (int) config('inventory.vendor_proposal.max_per_item');

        $this->assertSame('not_started', VendorWorkRecorder::proposeBlockingReason(null, $session, true, $max));
        $this->assertNull(VendorWorkRecorder::proposeBlockingReason($running, $session, false, 0), 'Berjalan: boleh dari sesi mana pun.');
        $this->assertNull(VendorWorkRecorder::proposeBlockingReason($finishedHere, $session, false, 0));
        $this->assertSame('not_worked_in_session', VendorWorkRecorder::proposeBlockingReason($finishedElsewhere, $session, true, $max));
        $this->assertSame('proposal_pending', VendorWorkRecorder::proposeBlockingReason($finishedHere, $session, true, $max));
        $this->assertSame('proposal_limit', VendorWorkRecorder::proposeBlockingReason($finishedHere, $session, false, $max));
        $this->assertNull(VendorWorkRecorder::proposeBlockingReason($finishedHere, $session, false, $max - 1));
    }

    public function test_a3_an_invalid_target_status_is_refused_with_the_field_code_and_writes_nothing(): void
    {
        ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->vendorWorld(1);
        $this->startAsset($session, $assets[0]);
        $inactive = MasterStatus::factory()->create(['is_active' => false]);
        $discarded = MasterStatus::factory()->create();
        $discarded->discard();
        $before = $this->snapshot($order, $session);

        foreach ([
            'hilang' => [[], ['status_id' => ['required']]],
            'dihapus (null)' => [['status_id' => null], ['status_id' => ['required']]],
            'bukan string' => [['status_id' => 123], ['status_id' => ['invalid_type']]],
            'bukan uuid' => [['status_id' => 'abc'], ['status_id' => ['invalid']]],
            'uuid fiktif' => [['status_id' => (string) Str::uuid7()], ['status_id' => ['invalid']]],
            'nonaktif' => [['status_id' => $inactive->id], ['status_id' => ['invalid']]],
            'dibuang' => [['status_id' => $discarded->id], ['status_id' => ['invalid']]],
            'milik proses' => [['status_id' => $this->statusOf('HILANG')->id], ['status_id' => ['invalid']]],
        ] as $label => [$data, $errors]) {
            $e = $this->reasonOf(fn () => $this->propose($session, $assets[0], $data));
            $this->assertSame(VendorWorkException::REASON_INVALID, $e->reason, $label);
            $this->assertSame($errors, $e->errors, $label);
            $this->assertSame($before, $this->snapshot($order, $session), $label);
        }

        // Isian diperiksa lebih dulu daripada aset: nomor fiktif + isian salah = invalid, bukan not_in_po.
        $this->assertSame(VendorWorkException::REASON_INVALID, $this->reasonOf(fn () => $this->propose($session, 'FIKTIF-0001', []))->reason);

        // Kontrol positif: status sah yang berbeda dari status sekarang lolos.
        $this->propose($session, $assets[0], ['status_id' => $this->target()]);
        $this->assertSame(1, DB::table('vendor_status_proposals')->count());
    }

    public function test_a4_a_session_that_ended_is_refused_as_session_ended_even_with_a_pending_proposal(): void
    {
        foreach (['tertutup', 'lewat 60 hari', 'token diterbitkan ulang', 'PO selesai', 'sesi PO lain'] as $scenario) {
            ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->vendorWorld(2);
            $this->completeAsset($session, $assets[0]);
            $this->propose($session, $assets[0], ['status_id' => $this->target()]);
            $hash = $this->hashOf($session);
            $recorder = null;
            $now = CarbonImmutable::now('UTC');
            $asset = $assets[0];

            switch ($scenario) {
                case 'tertutup':
                    $this->manager()->close($session, $this->poUser('inventaris'), $now);
                    break;
                case 'lewat 60 hari':
                    $now = $now->addDays(61);
                    break;
                case 'token diterbitkan ulang':
                    $this->manager()->reissueLink($session, $this->poUser('inventaris'), $now);
                    break;
                case 'PO selesai':
                    // 6.11a: PO Selesai dengan sesi terbuka tak terjangkau lewat pintu resmi (DA-6.11-1); penjaga dilepas.
                    $this->unguardedProbe()->move(PurchaseOrder::query()->findOrFail($order->id), PurchaseOrderStatus::Selesai, $this->poUser());
                    break;
                case 'sesi PO lain':
                    ['order' => $otherOrder, 'assets' => $otherAssets] = $this->vendorWorld(1);
                    $recorder = app(VendorWorkRecorderProbe::class);
                    $recorder->forceOrderId = $otherOrder->id;
                    $asset = $otherAssets[0];
                    break;
            }

            $before = $this->snapshot($order, $session);
            $e = $this->reasonOf(fn () => $this->propose($session, $asset, ['status_id' => $this->target('RUSAK_RINGAN')], $recorder, $now, $hash));

            $this->assertSame(VendorWorkException::REASON_SESSION_ENDED, $e->reason, $scenario);
            $this->assertSame($before, $this->snapshot($order, $session), $scenario);
        }
    }

    public function test_a5_the_vendor_note_is_optional_trimmed_bounded_and_stored_raw(): void
    {
        ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->vendorWorld(5);

        foreach ($assets as $asset) {
            $this->startAsset($session, $asset);
        }

        $max = (int) config('inventory.vendor_proposal.note_max');
        $this->assertSame(2000, $max);
        $status = $this->target();

        // Tanpa catatan, kosong, dan spasi = NULL.
        foreach ([[$assets[0], []], [$assets[1], ['note' => null]], [$assets[2], ['note' => "  \n "]]] as [$asset, $extra]) {
            $this->propose($session, $asset, ['status_id' => $status, ...$extra]);
            $this->assertNull(DB::table('vendor_status_proposals')->where('asset_id', $this->assetId($asset))->value('vendor_note'), json_encode($extra));
        }

        // Disimpan APA ADANYA (tanpa escape; layar yang meloloskannya), di-trim.
        $this->propose($session, $assets[3], ['status_id' => $status, 'note' => '  <b>x</b> & "y"  ']);
        $this->assertSame('<b>x</b> & "y"', DB::table('vendor_status_proposals')->where('asset_id', $this->assetId($assets[3]))->value('vendor_note'));

        // Tepat batas lolos (multibyte dihitung per karakter); satu karakter lebih ditolak.
        $this->propose($session, $assets[4], ['status_id' => $status, 'note' => str_repeat('é', $max)]);
        $this->assertSame($max, mb_strlen((string) DB::table('vendor_status_proposals')->where('asset_id', $this->assetId($assets[4]))->value('vendor_note')));

        ['order' => $order2, 'session' => $session2, 'assets' => $more] = $this->vendorWorld(1);
        $this->startAsset($session2, $more[0]);
        $before = $this->snapshot($order2, $session2);

        foreach ([
            'terlalu panjang' => [str_repeat('a', $max + 1), 'too_long'],
            'terlalu panjang multibyte' => [str_repeat('é', $max + 1), 'too_long'],
            'angka' => [123, 'invalid_type'],
            'larik' => [['x'], 'invalid_type'],
            'bool' => [true, 'invalid_type'],
        ] as $label => [$note, $code]) {
            $e = $this->reasonOf(fn () => $this->propose($session2, $more[0], ['status_id' => $status, 'note' => $note]));
            $this->assertSame(VendorWorkException::REASON_INVALID, $e->reason, $label);
            $this->assertSame(['note' => [$code]], $e->errors, $label);
            $this->assertSame($before, $this->snapshot($order2, $session2), $label);
        }

        $this->assertSame(5, DB::table('vendor_status_proposals')->where('purchase_order_id', $order->id)->count());
    }

    public function test_a3_the_pending_slot_unique_index_is_the_last_line_and_maps_to_proposal_pending_outside_the_transaction(): void
    {
        ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->vendorWorld(2);
        $this->startAsset($session, $assets[0]);
        $this->startAsset($session, $assets[1]);
        $this->propose($session, $assets[0], ['status_id' => $this->target()]);
        $before = $this->snapshot($order, $session);
        $probe = app(VendorWorkRecorderProbe::class);
        $probe->skipPendingLookup = true;

        $e = $this->reasonOf(fn () => $this->propose($session, $assets[0], ['status_id' => $this->target('RUSAK_RINGAN')], $probe));

        $this->assertSame(VendorWorkException::REASON_PROPOSAL_PENDING, $e->reason);
        $this->assertSame($before, $this->snapshot($order, $session));

        // Kontrol positif: aset lain tetap bisa diusulkan lewat probe yang sama.
        $this->propose($session, $assets[1], ['status_id' => $this->target()], $probe);
        $this->assertSame(2, DB::table('vendor_status_proposals')->count());

        // Pelanggaran UNIQUE lain dilempar apa adanya, tanpa menulis.
        $other = new UniqueConstraintViolationException('sqlite', 'insert into "work_sessions" ...', [], new RuntimeException('UNIQUE constraint failed: work_sessions.token_hash'));
        $probe->failProposalInsertWith = $other;
        ['session' => $session3, 'assets' => $third] = $this->vendorWorld(1);
        $this->startAsset($session3, $third[0]);

        try {
            $this->propose($session3, $third[0], ['status_id' => $this->target()], $probe);
            $this->fail('Pelanggaran UNIQUE lain harus dilempar apa adanya.');
        } catch (UniqueConstraintViolationException $e) {
            $this->assertSame($other, $e);
        }

        $this->assertSame(2, DB::table('vendor_status_proposals')->count());

        $this->assertTrue(VendorWorkRecorder::isPendingUniqueViolation(new UniqueConstraintViolationException('mysql', 'insert ...', [], new RuntimeException("SQLSTATE[23000]: Duplicate entry 'x' for key 'vendor_status_proposals.vsp_pending_asset_unique'"))));
        $this->assertTrue(VendorWorkRecorder::isPendingUniqueViolation(new UniqueConstraintViolationException('sqlite', 'insert ...', [], new RuntimeException('UNIQUE constraint failed: vendor_status_proposals.pending_asset_id'))));
        $this->assertFalse(VendorWorkRecorder::isPendingUniqueViolation($other));
    }

    public function test_a14_the_statement_order_of_propose_locks_the_asset_first_then_reads_the_proposals_after_every_lock(): void
    {
        ['session' => $session, 'assets' => $assets] = $this->vendorWorld(3);
        $this->startAsset($session, $assets[0]);
        $this->startAsset($session, $assets[1]);

        $begins = 0;
        $statements = [];
        $recording = false;
        Event::listen(TransactionBeginning::class, function () use (&$begins, &$recording): void {
            if ($recording) {
                $begins++;
            }
        });
        DB::listen(function (QueryExecuted $query) use (&$statements, &$begins, &$recording): void {
            if ($recording && $begins >= 1) {
                $statements[] = $query->sql;
            }
        });

        $recording = true;
        $this->propose($session, $assets[0], ['status_id' => $this->target()]);
        $recording = false;

        $this->assertSame(1, $begins, 'Tepat satu BEGIN dari pemanggil (bacaan awal di luar transaksi).');
        $this->assertStringContainsString('from "assets"', $statements[0], 'Pernyataan pertama transaksi menyentuh assets (kunci aset).');
        $this->assertStringContainsString('"assets"."id" = ?', $statements[0]);

        // Urutan kunci per kunci utama: aset -> PO -> baris PO -> baris kerja -> sesi PALING AKHIR (aset terkunci dikembalikan lockTarget, tanpa kunci ulang).
        $locks = [];

        foreach ($statements as $index => $sql) {
            if (preg_match('/^select \* from "(assets|purchase_orders|purchase_order_items|vendor_work_items|work_sessions)" where "\1"\."id" = \? and "\1"\."tenant_id" = \? limit 1$/', $sql, $match) === 1) {
                $locks[$index] = $match[1];
            }
        }

        $this->assertSame(['assets', 'purchase_orders', 'purchase_order_items', 'vendor_work_items', 'work_sessions'], array_values($locks));
        $lastLock = array_key_last($locks);

        // Usulan dibaca SESUDAH semua kunci (slot dan hitungan), lalu hook creating (SELECT biasa) dan INSERT.
        $proposalReads = array_keys(array_filter($statements, fn (string $sql): bool => str_contains($sql, 'vendor_status_proposals')));
        $this->assertNotEmpty($proposalReads);
        $this->assertGreaterThan($lastLock, $proposalReads[0], 'Tidak ada bacaan usulan sebelum kunci terakhir.');
        $insertIndex = array_key_last(array_filter($statements, fn (string $sql): bool => str_starts_with($sql, 'insert into "vendor_status_proposals"')));
        $this->assertNotNull($insertIndex);
        $this->assertSame($insertIndex, end($proposalReads), 'INSERT usulan adalah pernyataan usulan terakhir.');
        $this->assertSame([], array_filter(array_slice($statements, $insertIndex + 1, null, true), fn (string $sql): bool => str_contains($sql, 'insert') || str_contains($sql, 'update ')), 'Tidak ada tulisan sesudah INSERT usulan.');
        $this->assertSame([], array_filter($statements, fn (string $sql): bool => str_contains($sql, 'update "assets"') || str_contains($sql, 'asset_status_histories')), 'Usul tidak menulis aset maupun riwayat status.');
    }
}
