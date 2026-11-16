<?php

namespace Tests\Feature\VendorProposals;

use App\Enums\AssetStatusChangeSource;
use App\Enums\PurchaseOrderStatus;
use App\Exceptions\AssetStatusException;
use App\Exceptions\VendorProposalException;
use App\Models\Asset;
use App\Models\FollowUpItem;
use App\Models\MasterStatus;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Models\VendorStatusProposal;
use App\Models\WorkSession;
use App\Support\Assets\AssetStatusChanger;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use App\Support\VendorProposals\VendorProposalDecider;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\BuildsVendorWork;
use Tests\Support\PurchaseOrderLifecycleUnguardedProbe as UnguardedProbe;
use Tests\TestCase;

/**
 * Checkpoint 6.9a, A6 (versi pemutus), A8, A9, A11, A12, A13 (fungsi murni pemutus), dan A14 (urutan pernyataan) --
 * {@see VendorProposalDecider} dengan penulis SUNGGUHAN dan PO aktif SUNGGUHAN (klaim lewat inti Lifecycle): Setujui mengubah status
 * walau aset dalam PO aktif (G-193) dan menerbitkan satu Tindak Lanjut; Tolak tidak mengubah apa pun selain keputusan dan Tindak
 * Lanjut; keputusan isi-sekali; penolakan Setujui tidak menulis apa pun; penolakan `AssetStatusException` dari savepoint dipetakan
 * dan dilempar ulang sehingga transaksi luar rollback. Hasil dibaca dari database.
 */
class VendorProposalDecideTest extends TestCase
{
    use BuildsVendorWork, RefreshDatabase;

    private User $officer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPurchaseOrders();
        $this->fakeVendorPhotoDisk();
        $this->officer = $this->poUser('inventaris');
    }

    protected function tearDown(): void
    {
        $this->tearDownPurchaseOrders();

        parent::tearDown();
    }

    private function decider(?AssetStatusChanger $changer = null): VendorProposalDecider
    {
        return $changer === null ? app(VendorProposalDecider::class) : new VendorProposalDecider($changer);
    }

    /**
     * PO aktif dengan `$count` aset yang semuanya dimulai dan masing-masing diusulkan ke status `$targetCode` (satu usulan menunggu per aset).
     *
     * @return array{order: PurchaseOrder, session: WorkSession, assets: list<string>, proposals: list<VendorStatusProposal>}
     */
    private function pendingWorld(int $count = 1, string $targetCode = 'RUSAK_BERAT'): array
    {
        ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->vendorWorld($count);
        $proposals = [];

        foreach ($assets as $asset) {
            $this->startAsset($session, $asset);
            $proposals[] = $this->recorder()->propose($session->id, $this->hashOf($session), $asset, ['status_id' => $this->statusOf($targetCode)->id, 'note' => 'Catatan vendor'], CarbonImmutable::now('UTC'));
        }

        return ['order' => $order, 'session' => $session, 'assets' => $assets, 'proposals' => $proposals];
    }

    private function fresh(VendorStatusProposal $proposal): VendorStatusProposal
    {
        return VendorStatusProposal::query()->findOrFail($proposal->id);
    }

    private function statusOfAsset(string $assetId): string
    {
        return (string) DB::table('assets')->where('id', $assetId)->value('master_status_id');
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(): array
    {
        return [
            'proposals' => DB::table('vendor_status_proposals')->get()->map(fn (object $row): array => (array) $row)->all(),
            'histories' => DB::table('asset_status_histories')->get()->map(fn (object $row): array => (array) $row)->all(),
            'follow_ups' => DB::table('follow_up_items')->get()->map(fn (object $row): array => (array) $row)->all(),
            'assets' => DB::table('assets')->get()->map(fn (object $row): array => (array) $row)->all(),
        ];
    }

    private function reasonOf(callable $action): VendorProposalException
    {
        try {
            $action();
        } catch (VendorProposalException $e) {
            return $e;
        }

        $this->fail('VendorProposalException seharusnya dilempar.');
    }

    public function test_a6_approving_changes_the_status_of_an_asset_in_an_active_purchase_order_and_opens_one_follow_up(): void
    {
        ['order' => $order, 'proposals' => [$proposal]] = $this->pendingWorld();
        $assetId = $proposal->asset_id;
        $before = $this->statusOfAsset($assetId);
        $orderBefore = (array) $this->orderRow($order);
        $historiesBefore = DB::table('asset_status_histories')->where('asset_id', $assetId)->count();
        $this->assertSame($order->id, DB::table('assets')->where('id', $assetId)->value('active_purchase_order_id'), 'Prasyarat: aset dalam PO aktif sungguhan.');
        $now = CarbonImmutable::parse('2026-10-15 05:00:00', 'UTC');
        $this->travelTo($now);

        $decided = $this->decider()->approve($this->fresh($proposal), $this->officer, '  Disetujui, kondisi dicek  ');

        $this->assertSame($proposal->proposed_status_id, $this->statusOfAsset($assetId));
        $this->assertNotSame($before, $this->statusOfAsset($assetId));

        $histories = DB::table('asset_status_histories')->where('asset_id', $assetId)->get();
        $this->assertCount($historiesBefore + 1, $histories, 'Tepat satu riwayat baru.');
        $row = $histories->sortByDesc('created_at')->first();
        $this->assertSame(AssetStatusChangeSource::VendorProposal->value, $row->source_type);
        $this->assertSame($proposal->id, $row->source_id);
        $this->assertSame($this->officer->id, $row->changed_by);
        $this->assertSame('Disetujui, kondisi dicek', $row->note);
        $this->assertSame($before, $row->from_status_id);
        $this->assertSame($proposal->proposed_status_id, $row->to_status_id);

        $stored = DB::table('vendor_status_proposals')->where('id', $proposal->id)->first();
        $this->assertSame('disetujui', $stored->decision);
        $this->assertNull($stored->pending_asset_id, 'Slot dikosongkan.');
        $this->assertSame($this->officer->id, $stored->decided_by);
        $this->assertSame('2026-10-15 05:00:00', substr((string) $stored->decided_at, 0, 19));
        $this->assertSame('Disetujui, kondisi dicek', $stored->decision_note);
        $this->assertSame($proposal->id, $decided->id);

        $followUps = DB::table('follow_up_items')->get();
        $this->assertCount(1, $followUps);
        $this->assertSame($proposal->id, $followUps->first()->vendor_status_proposal_id);
        $this->assertSame($assetId, $followUps->first()->asset_id);
        $this->assertSame($this->tenant->id, $followUps->first()->tenant_id);
        $this->assertSame('terbuka', $followUps->first()->status);
        $this->assertNull($followUps->first()->closed_by);

        // PO dan penandanya tidak tersentuh; kontrol G-193: jalur manual masih menolak aset yang sama.
        $this->assertSame($order->id, DB::table('assets')->where('id', $assetId)->value('active_purchase_order_id'));
        $this->assertSame($orderBefore, (array) $this->orderRow($order));
        $this->assertSame(AssetStatusException::REASON_IN_ACTIVE_PURCHASE_ORDER, app(AssetStatusChanger::class)->manualChangeBlockingReason(Asset::query()->findOrFail($assetId)));
        $this->assertPurchaseOrderInvariant();
    }

    public function test_a8_rejecting_keeps_the_asset_and_still_opens_one_follow_up(): void
    {
        ['proposals' => [$proposal]] = $this->pendingWorld();
        $assetId = $proposal->asset_id;
        $before = $this->statusOfAsset($assetId);
        $historiesBefore = DB::table('asset_status_histories')->count();

        $this->decider()->reject($this->fresh($proposal), $this->officer, 'Tidak sesuai kondisi');

        $this->assertSame($before, $this->statusOfAsset($assetId));
        $this->assertSame($historiesBefore, DB::table('asset_status_histories')->count());
        $stored = DB::table('vendor_status_proposals')->where('id', $proposal->id)->first();
        $this->assertSame('ditolak', $stored->decision);
        $this->assertNull($stored->pending_asset_id);
        $this->assertSame($this->officer->id, $stored->decided_by);
        $this->assertSame('Tidak sesuai kondisi', $stored->decision_note);
        $this->assertSame(1, DB::table('follow_up_items')->where('vendor_status_proposal_id', $proposal->id)->where('status', 'terbuka')->count());
    }

    public function test_a9_a_decision_is_final_whatever_the_second_attempt(): void
    {
        foreach ([['approve', 'approve'], ['approve', 'reject'], ['reject', 'approve'], ['reject', 'reject']] as [$first, $second]) {
            DB::table('follow_up_items')->delete();
            ['proposals' => [$proposal]] = $this->pendingWorld();
            $this->decider()->{$first}($this->fresh($proposal), $this->officer, 'Pertama');
            $after = $this->snapshot();

            $e = $this->reasonOf(fn () => $this->decider()->{$second}($this->fresh($proposal), $this->officer, 'Kedua'));

            $this->assertSame(VendorProposalException::REASON_ALREADY_DECIDED, $e->reason, "{$first} lalu {$second}");
            $this->assertSame($after, $this->snapshot(), "{$first} lalu {$second}");
        }
    }

    public function test_a9_approve_refusals_write_nothing_and_each_has_its_reason(): void
    {
        ['order' => $order, 'proposals' => $proposals] = $this->pendingWorld(5);
        [$sameStatus, $discarded, $deactivated, $processOwned, $locked] = $proposals;
        $replacement = fn (VendorStatusProposal $proposal): MasterStatus => MasterStatus::factory()->create();

        // same_status: aset sudah berstatus sama dengan yang diusulkan (diatur mentah; jalur manual terkunci oleh PO aktif).
        DB::table('assets')->where('id', $sameStatus->asset_id)->update(['master_status_id' => $sameStatus->proposed_status_id]);

        // status_unavailable: tujuan dibuang / dinonaktifkan / jadi milik proses sesudah diusulkan (DA-6.9-8, DA-6.9-10).
        foreach ([$discarded, $deactivated, $processOwned] as $proposal) {
            $fresh = $replacement($proposal);
            DB::table('vendor_status_proposals')->where('id', $proposal->id)->update(['proposed_status_id' => $fresh->id]);
        }

        MasterStatus::query()->findOrFail(DB::table('vendor_status_proposals')->where('id', $discarded->id)->value('proposed_status_id'))->discard();
        DB::table('master_statuses')->where('id', DB::table('vendor_status_proposals')->where('id', $deactivated->id)->value('proposed_status_id'))->update(['is_active' => false]);
        DB::table('master_statuses')->where('id', DB::table('vendor_status_proposals')->where('id', $processOwned->id)->value('proposed_status_id'))->update(['is_system' => true, 'mengunci_transaksi' => true]);

        // asset_locked: aset sekarang berstatus milik proses.
        DB::table('assets')->where('id', $locked->asset_id)->update(['master_status_id' => $this->statusOf('HILANG')->id]);

        $before = $this->snapshot();

        foreach ([
            'same_status' => [$sameStatus, VendorProposalException::REASON_SAME_STATUS],
            'dibuang' => [$discarded, VendorProposalException::REASON_STATUS_UNAVAILABLE],
            'nonaktif' => [$deactivated, VendorProposalException::REASON_STATUS_UNAVAILABLE],
            'milik proses' => [$processOwned, VendorProposalException::REASON_STATUS_UNAVAILABLE],
            'asset_locked' => [$locked, VendorProposalException::REASON_ASSET_LOCKED],
        ] as $label => [$proposal, $reason]) {
            $e = $this->reasonOf(fn () => $this->decider()->approve($this->fresh($proposal), $this->officer, 'Setuju'));
            $this->assertSame($reason, $e->reason, $label);
            $this->assertSame($before, $this->snapshot(), $label);
        }

        // Kontrol positif: Tolak atas usulan yang sama tetap lolos (alasan di atas hanya menahan Setujui).
        $this->decider()->reject($this->fresh($locked), $this->officer, 'Tolak saja');
        $this->assertSame('ditolak', DB::table('vendor_status_proposals')->where('id', $locked->id)->value('decision'));
        $this->assertNotNull($order);
    }

    public function test_a25a_after_a_real_cancellation_the_pending_proposals_are_auto_rejected_and_approve_is_already_decided(): void
    {
        ['order' => $order, 'proposals' => [$one, $two]] = $this->pendingWorld(2);
        $canceller = $this->poUser();
        app(PurchaseOrderLifecycle::class)->cancel(PurchaseOrder::query()->findOrFail($order->id), 'Dibatalkan untuk uji', (int) $this->orderRow($order)->revision, $canceller);
        $this->assertNull(DB::table('assets')->where('id', $one->asset_id)->value('active_purchase_order_id'), 'Prasyarat: penanda dilepas Batal PO.');

        foreach ([$one, $two] as $proposal) {
            $stored = DB::table('vendor_status_proposals')->where('id', $proposal->id)->first();
            $this->assertSame('ditolak', $stored->decision);
            $this->assertSame('po_dibatalkan', $stored->auto_rejection);
            $this->assertSame($canceller->id, $stored->decided_by);
        }

        $before = $this->snapshot();

        foreach (['approve', 'reject'] as $method) {
            $e = $this->reasonOf(fn () => $this->decider()->{$method}($this->fresh($one), $this->officer, 'Terlambat'));
            $this->assertSame(VendorProposalException::REASON_ALREADY_DECIDED, $e->reason, $method);
        }

        $this->assertSame($before, $this->snapshot());
        $this->assertSame(2, DB::table('follow_up_items')->count(), 'Satu Tindak Lanjut per usulan yang ditolak otomatis.');
    }

    public function test_a25b_legacy_data_with_a_pending_proposal_on_a_cancelled_order_keeps_po_not_active_as_a_defence_and_manual_reject_works(): void
    {
        ['order' => $order, 'proposals' => [$one, $two]] = $this->pendingWorld(2);
        // "Data lama": Batal yang melewati penolakan otomatis (probe menimpa seluruh pengait), usulan tetap menunggu.
        app(UnguardedProbe::class)->move(PurchaseOrder::query()->findOrFail($order->id), PurchaseOrderStatus::Dibatalkan, $this->poUser(), null, 'Dibatalkan data lama');
        $this->assertNull(DB::table('assets')->where('id', $one->asset_id)->value('active_purchase_order_id'), 'Prasyarat: penanda dilepas.');
        $this->assertSame(2, DB::table('vendor_status_proposals')->where('decision', 'menunggu')->count(), 'Prasyarat: usulan tetap menunggu.');
        $before = $this->snapshot();

        $e = $this->reasonOf(fn () => $this->decider()->approve($this->fresh($one), $this->officer, 'Setuju'));

        $this->assertSame(VendorProposalException::REASON_PO_NOT_ACTIVE, $e->reason);
        $this->assertSame($before, $this->snapshot());

        $this->decider()->reject($this->fresh($two), $this->officer, 'Ditolak setelah PO batal');
        $stored = DB::table('vendor_status_proposals')->where('id', $two->id)->first();
        $this->assertSame('ditolak', $stored->decision);
        $this->assertNull($stored->auto_rejection, 'Penolakan petugas bukan otomatis.');
        $this->assertSame(1, DB::table('follow_up_items')->count());
    }

    public function test_a9_an_asset_that_left_the_proposals_order_refuses_approve_even_if_another_order_claims_it(): void
    {
        ['order' => $order, 'proposals' => [$proposal]] = $this->pendingWorld();
        ['order' => $otherOrder] = $this->vendorWorld(1);
        // Penanda menunjuk PO LAIN: bukan PO usulan.
        DB::table('assets')->where('id', $proposal->asset_id)->update(['active_purchase_order_id' => $otherOrder->id]);
        $this->assertNotSame($order->id, $otherOrder->id);
        $before = $this->snapshot();

        $e = $this->reasonOf(fn () => $this->decider()->approve($this->fresh($proposal), $this->officer, 'Setuju'));

        $this->assertSame(VendorProposalException::REASON_PO_NOT_ACTIVE, $e->reason);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_a9_the_decision_note_is_required_and_bounded_and_checked_before_any_query(): void
    {
        ['proposals' => [$proposal]] = $this->pendingWorld();
        $before = $this->snapshot();
        $queries = 0;
        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            $queries++;
        });
        $fresh = $this->fresh($proposal);
        $queries = 0;

        foreach (['approve', 'reject'] as $method) {
            foreach (['' => 'note_required', "  \n " => 'note_required', str_repeat('a', 1001) => 'note_too_long', str_repeat('é', 1001) => 'note_too_long'] as $note => $reason) {
                $e = $this->reasonOf(fn () => $this->decider()->{$method}($fresh, $this->officer, (string) $note));
                $this->assertSame($reason, $e->reason, "{$method} ".mb_strlen((string) $note));
            }
        }

        $this->assertSame(0, $queries, 'Catatan diperiksa murni, sebelum query apa pun.');
        $this->assertSame($before, $this->snapshot());

        // Tepat 1000 karakter lolos (kontrol positif).
        $this->decider()->reject($fresh, $this->officer, str_repeat('é', 1000));
        $this->assertSame(1000, mb_strlen((string) DB::table('vendor_status_proposals')->where('id', $proposal->id)->value('decision_note')));
    }

    public function test_a9_an_exception_from_the_changer_savepoint_is_mapped_and_rethrown_so_the_outer_transaction_rolls_back(): void
    {
        foreach ([
            [AssetStatusException::targetUnavailable('x'), VendorProposalException::REASON_STATUS_UNAVAILABLE],
            [AssetStatusException::targetOwnedByProcess('x'), VendorProposalException::REASON_STATUS_UNAVAILABLE],
            [AssetStatusException::sameStatus('x'), VendorProposalException::REASON_SAME_STATUS],
            [AssetStatusException::sourceOwnedByProcess('x'), VendorProposalException::REASON_ASSET_LOCKED],
        ] as [$thrown, $reason]) {
            DB::table('follow_up_items')->delete();
            ['proposals' => [$proposal]] = $this->pendingWorld();
            $before = $this->snapshot();
            // Pengubah palsu menulis dulu (lewat penulis asli) LALU melempar: bila pemutus menelan galatnya, tulisan itu ikut commit.
            $changer = new class($thrown) extends AssetStatusChanger
            {
                public function __construct(private AssetStatusException $thrown) {}

                public function applyVendorProposal(Asset $asset, MasterStatus $target, User $by, string $proposalId, string $note): never
                {
                    parent::applyVendorProposal($asset, $target, $by, $proposalId, $note);

                    throw $this->thrown;
                }
            };

            $e = $this->reasonOf(fn () => $this->decider($changer)->approve($this->fresh($proposal), $this->officer, 'Setuju'));

            $this->assertSame($reason, $e->reason);
            $this->assertSame($before, $this->snapshot(), 'Status, riwayat, usulan, dan Tindak Lanjut tidak berubah (rollback).');
        }
    }

    public function test_a11_proposals_and_follow_ups_of_another_tenant_stay_out_of_sight(): void
    {
        ['proposals' => [$mine]] = $this->pendingWorld();
        $theirs = VendorStatusProposal::factory()->decided()->create();
        $theirFollowUp = FollowUpItem::factory()->create(['vendor_status_proposal_id' => $theirs->id]);
        $theirPending = VendorStatusProposal::factory()->create();
        $this->assertNotSame($this->tenant->id, $theirs->tenant_id, 'Prasyarat: baris tenant lain.');

        $this->assertSame(3, DB::table('vendor_status_proposals')->count(), 'Baris tenant lain ADA di database.');
        $this->assertSame(1, DB::table('follow_up_items')->count());
        $this->assertSame([$mine->id], VendorStatusProposal::query()->pluck('id')->all());
        $this->assertSame(0, FollowUpItem::query()->count());
        $this->assertNull(VendorStatusProposal::query()->find($theirs->id));
        $this->assertNull(FollowUpItem::query()->find($theirFollowUp->id));

        $before = $this->snapshot();

        foreach (['approve', 'reject'] as $method) {
            try {
                $this->decider()->{$method}($theirPending, $this->officer, 'Lintas tenant');
                $this->fail('Usulan tenant lain harus tidak ditemukan.');
            } catch (ModelNotFoundException) {
                $this->assertSame($before, $this->snapshot(), $method);
            }
        }
    }

    public function test_a12_a_session_closed_after_the_proposal_does_not_stop_the_officer(): void
    {
        ['session' => $session, 'proposals' => [$proposal]] = $this->pendingWorld();
        $this->manager()->close($session, $this->officer, CarbonImmutable::now('UTC'));
        $this->assertNotNull($this->sessionRow($session)->closed_at);
        $this->assertSame('menunggu', DB::table('vendor_status_proposals')->where('id', $proposal->id)->value('decision'), 'Menutup sesi tidak menyentuh usulan.');
        $this->assertSame($proposal->asset_id, DB::table('vendor_status_proposals')->where('id', $proposal->id)->value('pending_asset_id'));

        $this->decider()->approve($this->fresh($proposal), $this->officer, 'Tetap disetujui');

        $this->assertSame('disetujui', DB::table('vendor_status_proposals')->where('id', $proposal->id)->value('decision'));
        $this->assertSame($proposal->proposed_status_id, $this->statusOfAsset($proposal->asset_id));
    }

    public function test_a13_the_pure_approve_rule_covers_every_state_in_the_documented_order(): void
    {
        $po = 'po-1';
        $proposal = new VendorStatusProposal;
        $proposal->purchase_order_id = $po;

        $asset = function (?string $marker): Asset {
            $asset = new Asset;
            $asset->forceFill(['active_purchase_order_id' => $marker]);

            return $asset;
        };
        $status = function (string $id, bool $active = true, bool $owned = false, bool $trashed = false): MasterStatus {
            $status = new MasterStatus;
            $status->forceFill(['id' => $id, 'is_active' => $active, 'is_system' => $owned, 'mengunci_transaksi' => $owned, 'deleted_at' => $trashed ? now() : null]);

            return $status;
        };
        $current = $status('now');
        $ok = $status('next');
        $rule = fn (Asset $asset, MasterStatus $current, ?MasterStatus $target): ?string => VendorProposalDecider::approveBlockingReason($proposal, $asset, $current, $target);

        $this->assertNull($rule($asset($po), $current, $ok));
        $this->assertSame('po_not_active', $rule($asset(null), $current, $ok));
        $this->assertSame('po_not_active', $rule($asset('po-lain'), $current, $ok));
        $this->assertSame('po_not_active', $rule($asset(null), $current, null), 'po_not_active lebih dulu daripada status.');
        $this->assertSame('status_unavailable', $rule($asset($po), $current, null));
        $this->assertSame('status_unavailable', $rule($asset($po), $current, $status('x', active: false)));
        $this->assertSame('status_unavailable', $rule($asset($po), $current, $status('x', trashed: true)));
        $this->assertSame('same_status', $rule($asset($po), $current, $status('now')));
        $this->assertSame('same_status', $rule($asset($po), $current, $status('now', owned: true)), 'Sama lebih dulu daripada milik proses.');
        $this->assertSame('status_unavailable', $rule($asset($po), $current, $status('x', owned: true)));
        $this->assertSame('asset_locked', $rule($asset($po), $status('now', owned: true), $ok));
        $this->assertSame('status_unavailable', $rule($asset($po), $status('now', owned: true), $status('x', owned: true)), 'Tujuan milik proses lebih dulu daripada asal milik proses.');

        // Sama dengan hasil penulis untuk keadaan nyata (kontrol pasangan: A9 menjalankan penulisnya untuk tiap alasan).
        ['proposals' => [$real]] = $this->pendingWorld();
        $lockedAsset = Asset::query()->findOrFail($real->asset_id);
        $this->assertNull(VendorProposalDecider::approveBlockingReason($this->fresh($real), $lockedAsset, MasterStatus::query()->findOrFail($lockedAsset->master_status_id), MasterStatus::query()->find($real->proposed_status_id)));
    }

    public function test_a14_the_statement_order_of_approve_and_reject_locks_the_asset_then_the_proposal_and_never_the_order_or_session(): void
    {
        ['proposals' => [$approved, $rejected]] = $this->pendingWorld(2);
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

        foreach ([['approve', $approved, 2], ['reject', $rejected, 1]] as [$method, $proposal, $expectedBegins]) {
            $fresh = $this->fresh($proposal);
            $begins = 0;
            $statements = [];
            $recording = true;
            $this->decider()->{$method}($fresh, $this->officer, 'Catatan');
            $recording = false;

            $this->assertSame($expectedBegins, $begins, "{$method}: BEGIN dari pemanggil".($expectedBegins === 2 ? ' + satu SAVEPOINT changer' : ''));
            $this->assertStringContainsString('from "assets" where "assets"."id" = ?', $statements[0], "{$method}: pernyataan pertama mengunci aset");
            $this->assertStringContainsString('from "vendor_status_proposals" where "vendor_status_proposals"."id" = ?', $statements[1], "{$method}: usulan dikunci tepat sesudah aset");
            $this->assertSame([], array_filter($statements, fn (string $sql): bool => str_contains($sql, 'from "purchase_orders"') || str_contains($sql, 'from "work_sessions"') || str_contains($sql, 'from "purchase_order_items"')), "{$method}: PO, baris PO, dan sesi tidak dibaca/dikunci");

            $insertFollowUp = array_key_last(array_filter($statements, fn (string $sql): bool => str_starts_with($sql, 'insert into "follow_up_items"')));
            $this->assertNotNull($insertFollowUp, $method);
            $this->assertSame(array_key_last($statements), $insertFollowUp, "{$method}: INSERT Tindak Lanjut adalah pernyataan terakhir");
            $this->assertSame($method === 'approve' ? 1 : 0, count(array_filter($statements, fn (string $sql): bool => str_starts_with($sql, 'insert into "asset_status_histories"'))), $method);
        }
    }
}
