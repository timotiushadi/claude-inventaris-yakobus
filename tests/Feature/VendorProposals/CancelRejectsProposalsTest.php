<?php

namespace Tests\Feature\VendorProposals;

use App\Contracts\PurchaseOrders\PendingProposalRejector;
use App\Contracts\PurchaseOrders\WorkSessionTerminator;
use App\Enums\PurchaseOrderStatus;
use App\Enums\VendorProposalAutoRejection;
use App\Exceptions\PurchaseOrderException;
use App\Exceptions\VendorProposalException;
use App\Exceptions\VendorWorkException;
use App\Models\Asset;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Models\VendorStatusProposal;
use App\Models\WorkSession;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use App\Support\Tenancy\TenantContext;
use App\Support\VendorProposals\VendorProposalDecider;
use App\Support\WorkSessions\WorkSessionManager;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use LogicException;
use RuntimeException;
use Tests\Concerns\BuildsVendorWork;
use Tests\TestCase;

/**
 * Checkpoint 6.9b-1 TAHAP 1, A16, A19, A20, A24 -- Batal PO menolak otomatis usulan status vendor yang menunggu (keputusan pemilik
 * 15-16 November 2026, Q-B1 = A, Q-B4 = A; ADR-0013 butir 18) lewat pintu publik `PurchaseOrderLifecycle::cancel()` dari
 * container, penulis SUNGGUHAN, PO aktif SUNGGUHAN (klaim lewat inti Lifecycle). Hasil dibaca dari database.
 *  - A16: tiga usulan menunggu di PO Dalam Pengerjaan ditolak otomatis (penanda, pelaku, catatan, slot, Tindak Lanjut) tanpa
 *    menyentuh status aset atau riwayat status;
 *  - A19: kegagalan sesudah penolakan (terminator melempar) DAN kegagalan di dalam penolak sendiri membatalkan SELURUH Batal;
 *  - A20: urutan pernyataan (aset -> PO -> baris PO -> usulan -> sesi); usulan tidak disentuh sebelum kunci aset terakhir;
 *  - A24: penolak dipanggil langsung menolak keadaan yang melanggar kontrak (di luar transaksi, tenant salah, aset tak terkunci).
 */
class CancelRejectsProposalsTest extends TestCase
{
    use BuildsVendorWork, RefreshDatabase;

    private const TABLES = [
        'vendor_status_proposals', 'follow_up_items', 'assets', 'purchase_orders', 'purchase_order_items',
        'purchase_order_status_events', 'work_sessions', 'work_session_events', 'asset_status_histories',
    ];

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
     * PO aktif sungguhan dengan `$assets` aset dan sesi terbuka; `$proposals` aset pertama dimulai dan masing-masing diusulkan.
     *
     * @return array{order: PurchaseOrder, session: WorkSession, assets: list<string>, proposals: list<VendorStatusProposal>}
     */
    private function pendingWorld(int $assets = 4, int $proposals = 3): array
    {
        ['order' => $order, 'session' => $session, 'assets' => $numbers] = $this->vendorWorld($assets);
        $made = [];

        foreach (array_slice($numbers, 0, $proposals) as $number) {
            $this->startAsset($session, $number);
            $made[] = $this->recorder()->propose($session->id, $this->hashOf($session), $number, ['status_id' => $this->statusOf('RUSAK_BERAT')->id, 'note' => 'Catatan vendor'], CarbonImmutable::now('UTC'));
        }

        return ['order' => $order, 'session' => $session, 'assets' => $numbers, 'proposals' => $made];
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    private function snapshot(): array
    {
        $snapshot = [];

        foreach (self::TABLES as $table) {
            $snapshot[$table] = DB::table($table)->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all();
        }

        return $snapshot;
    }

    private function cancel(PurchaseOrder $order, string $reason = 'Alasan batal uji', ?User $by = null): PurchaseOrder
    {
        $fresh = PurchaseOrder::query()->findOrFail($order->id);

        return app(PurchaseOrderLifecycle::class)->cancel($fresh, $reason, $fresh->revision, $by ?? $this->poUser('admin'));
    }

    public function test_a16_cancelling_rejects_every_pending_proposal_automatically_and_leaves_the_assets_alone(): void
    {
        ['order' => $order, 'session' => $session, 'assets' => $numbers, 'proposals' => $proposals] = $this->pendingWorld();
        $canceller = $this->poUser('admin');
        $assetStatuses = DB::table('assets')->orderBy('id')->pluck('master_status_id', 'id')->all();
        $historiesBefore = DB::table('asset_status_histories')->count();
        $eventsBefore = DB::table('purchase_order_status_events')->where('purchase_order_id', $order->id)->count();
        $revisionBefore = (int) DB::table('purchase_orders')->where('id', $order->id)->value('revision');
        $this->assertSame(PurchaseOrderStatus::DalamPengerjaan->value, DB::table('purchase_orders')->where('id', $order->id)->value('status'), 'Prasyarat: PO Dalam Pengerjaan.');
        $this->assertSame(3, DB::table('vendor_status_proposals')->where('decision', 'menunggu')->count(), 'Prasyarat: tiga usulan menunggu.');
        $this->assertCount(4, $numbers);

        $this->cancel($order, '  Alasan batal uji  ', $canceller);

        foreach ($proposals as $proposal) {
            $row = DB::table('vendor_status_proposals')->where('id', $proposal->id)->first();
            $this->assertSame('ditolak', $row->decision);
            $this->assertSame('po_dibatalkan', $row->auto_rejection);
            $this->assertNull($row->pending_asset_id, 'Slot dikosongkan.');
            $this->assertSame($canceller->id, $row->decided_by, 'decided_by = pembatal (Q-B4).');
            $this->assertNotNull($row->decided_at);
            $this->assertSame('Alasan batal uji', $row->decision_note, 'Catatan = alasan batal yang sudah di-trim.');
        }

        $followUps = DB::table('follow_up_items')->get();
        $this->assertCount(3, $followUps, 'Tepat satu Tindak Lanjut per usulan (Q-B1).');
        $this->assertEqualsCanonicalizing(array_map(fn (VendorStatusProposal $proposal): string => $proposal->id, $proposals), $followUps->pluck('vendor_status_proposal_id')->all());

        foreach ($followUps as $followUp) {
            $this->assertSame('terbuka', $followUp->status);
            $this->assertSame($this->tenant->id, $followUp->tenant_id);
        }

        $this->assertSame($historiesBefore, DB::table('asset_status_histories')->count(), 'Riwayat status aset tidak bertambah.');
        $this->assertSame($assetStatuses, DB::table('assets')->orderBy('id')->pluck('master_status_id', 'id')->all(), 'Status aset tidak berubah.');
        $this->assertSame(0, DB::table('assets')->whereNotNull('active_purchase_order_id')->count(), 'Penanda aset dilepas.');

        $order = DB::table('purchase_orders')->where('id', $order->id)->first();
        $this->assertSame('dibatalkan', $order->status);
        $this->assertSame($revisionBefore + 1, (int) $order->revision);
        $events = DB::table('purchase_order_status_events')->where('purchase_order_id', $order->id)->orderBy('created_at')->get();
        $this->assertCount($eventsBefore + 1, $events, 'Tepat satu event transisi baru.');
        $this->assertSame('dibatalkan', $events->last()->to_status);

        $sessionRow = DB::table('work_sessions')->where('id', $session->id)->first();
        $this->assertSame('po_dibatalkan', $sessionRow->closed_reason);
        $this->assertSame($canceller->id, $sessionRow->closed_by);
        $this->assertNull($sessionRow->open_purchase_order_id);
        $this->assertPurchaseOrderInvariant();
    }

    public function test_a19_a_failure_after_the_rejection_rolls_the_whole_cancellation_back_and_the_unbroken_control_succeeds(): void
    {
        ['order' => $order] = $this->pendingWorld();
        $before = $this->snapshot();

        // Terminator (sesudah penolakan) melempar.
        app()->bind(WorkSessionTerminator::class, fn () => new class implements WorkSessionTerminator
        {
            public function terminateForCancellation(PurchaseOrder $order, User $by): void
            {
                throw new RuntimeException('Kegagalan buatan terminator.');
            }
        });

        try {
            $this->cancel($order);
            $this->fail('Kegagalan buatan diharapkan.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('terminator', $e->getMessage());
        }

        $this->assertSame($before, $this->snapshot(), 'Semuanya rollback: usulan menunggu, slot terisi, Tindak Lanjut 0, PO tidak Dibatalkan, sesi terbuka.');
        $this->assertSame(3, DB::table('vendor_status_proposals')->where('decision', 'menunggu')->whereNotNull('pending_asset_id')->count());
        $this->assertSame(0, DB::table('follow_up_items')->count());
        $this->assertSame(PurchaseOrderStatus::DalamPengerjaan->value, DB::table('purchase_orders')->where('id', $order->id)->value('status'));
        $this->assertPurchaseOrderInvariant();

        // Penolak itu sendiri menulis lalu melempar SESUDAH tulisannya: seluruh Batal tetap rollback.
        app()->bind(WorkSessionTerminator::class, fn () => app(WorkSessionManager::class));
        app()->bind(PendingProposalRejector::class, fn () => new class(app(VendorProposalDecider::class)) implements PendingProposalRejector
        {
            public function __construct(private VendorProposalDecider $real) {}

            public function rejectPendingForEndedOrder(PurchaseOrder $lockedOrder, array $lockedAssets, VendorProposalAutoRejection $why, User $by, string $note): int
            {
                $this->real->rejectPendingForEndedOrder($lockedOrder, $lockedAssets, $why, $by, $note);

                throw new RuntimeException('Kegagalan buatan penolak.');
            }
        });

        try {
            $this->cancel($order);
            $this->fail('Kegagalan buatan diharapkan.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('penolak', $e->getMessage());
        }

        $this->assertSame($before, $this->snapshot(), 'Penolakan yang sudah tertulis ikut rollback.');

        // Kontrol positif: tanpa kegagalan buatan Batal yang sama menolak ketiga usulan.
        app()->bind(PendingProposalRejector::class, VendorProposalDecider::class);
        $this->cancel($order);
        $this->assertSame(3, DB::table('vendor_status_proposals')->where('auto_rejection', 'po_dibatalkan')->count());
        $this->assertSame(3, DB::table('follow_up_items')->count());
    }

    public function test_a20_the_proposals_are_locked_after_every_asset_the_order_and_its_items_and_before_the_session(): void
    {
        ['order' => $order] = $this->pendingWorld();
        $sequence = [];
        Event::listen(TransactionBeginning::class, function () use (&$sequence): void {
            $sequence[] = ['BEGIN', ''];
        });
        DB::listen(function ($query) use (&$sequence): void {
            if (preg_match('/^\s*(select|insert|update|delete)\b/i', $query->sql, $verb) === 1
                && preg_match('/\b(?:from|into|update)\s+["`]?(\w+)/i', $query->sql, $table) === 1) {
                $sequence[] = [strtolower($verb[1]), $table[1]];
            }
        });

        $this->cancel($order);

        // Hanya transaksi Batal (BEGIN terakhir; savepoint di bawah transaksi uji).
        $begins = array_keys(array_filter($sequence, fn (array $entry): bool => $entry[0] === 'BEGIN'));
        $this->assertNotSame([], $begins, 'Transaksi Batal harus terlihat.');
        $transaction = array_slice($sequence, max($begins) + 1);
        $indexOf = fn (string $verb, string $table, bool $last = false): int|false => $this->indexOfStatement($transaction, $verb, $table, $last);

        $order1 = $indexOf('select', 'purchase_orders');
        $assetSelect = $order1 === false ? false : max(array_keys(array_filter(array_slice($transaction, 0, $order1, true), fn (array $entry): bool => $entry[0] === 'select' && $entry[1] === 'assets')) ?: [false]);
        $items1 = $indexOf('select', 'purchase_order_items');
        $proposalSelect = $indexOf('select', 'vendor_status_proposals');
        $proposalUpdate = $indexOf('update', 'vendor_status_proposals');
        $followUpInsert = $indexOf('insert', 'follow_up_items');
        $sessionFirst = $indexOf('select', 'work_sessions');

        foreach (['assets' => $assetSelect, 'order' => $order1, 'items' => $items1, 'select proposals' => $proposalSelect, 'update proposals' => $proposalUpdate, 'insert follow-up' => $followUpInsert, 'sessions' => $sessionFirst] as $label => $position) {
            $this->assertNotFalse($position, "Pernyataan {$label} harus muncul di transaksi Batal.");
        }

        $firstAsset = $indexOf('select', 'assets');
        $this->assertLessThan($order1, $firstAsset, 'aset sebelum PO (pernyataan pertama)');
        $this->assertSame(0, $firstAsset, 'Kunci aset adalah pernyataan PERTAMA transaksi.');
        $this->assertLessThan($items1, $order1, 'PO sebelum baris PO');
        $anyProposal = min(array_keys(array_filter($transaction, fn (array $entry): bool => $entry[1] === 'vendor_status_proposals')));
        $this->assertLessThan($anyProposal, $assetSelect, 'tidak ada pernyataan usulan (jenis apa pun) sebelum kunci aset TERAKHIR');
        $this->assertLessThan($proposalSelect, $items1, 'baris PO sebelum usulan');
        $this->assertLessThan($proposalUpdate, $proposalSelect, 'SELECT usulan sebelum UPDATE usulan');
        $this->assertLessThan($followUpInsert, $proposalUpdate, 'UPDATE usulan sebelum INSERT Tindak Lanjut');
        $this->assertLessThan($sessionFirst, $followUpInsert, 'penolakan selesai sebelum sesi dikunci (sesi PALING AKHIR)');
    }

    /**
     * @param  list<array{0: string, 1: string}>  $transaction
     */
    private function indexOfStatement(array $transaction, string $verb, string $table, bool $last): int|false
    {
        $hits = array_keys(array_filter($transaction, fn (array $entry): bool => $entry[0] === $verb && $entry[1] === $table));

        if ($hits === []) {
            return false;
        }

        return $last ? max($hits) : min($hits);
    }

    public function test_a28_cancelling_through_the_core_without_a_note_fails_hard_even_when_there_are_no_proposals(): void
    {
        $order = $this->makeActivePo([$this->poAsset()]);
        $before = $this->snapshot();

        try {
            $this->probe()->move(PurchaseOrder::query()->findOrFail($order->id), PurchaseOrderStatus::Dibatalkan, $this->poUser('admin'));
            $this->fail('Batal tanpa catatan seharusnya gagal keras.');
        } catch (VendorProposalException $e) {
            $this->assertSame(VendorProposalException::REASON_NOTE_REQUIRED, $e->reason);
        }

        $this->assertSame($before, $this->snapshot(), 'Tidak ada yang tertulis.');
        $this->assertSame(PurchaseOrderStatus::Terbit->value, DB::table('purchase_orders')->where('id', $order->id)->value('status'));
    }

    public function test_a24_the_rejector_refuses_a_call_outside_a_transaction(): void
    {
        // TIDAK boleh menulis apa pun di test ini: sesudah rollBack(0) setiap tulisan menjadi autocommit dan bocor ke test lain
        // (database SQLite in-memory dipakai bersama sepanjang proses). Pelaku dan PO cukup objek tanpa baris.
        $by = new User;
        $by->id = (string) Str::uuid();
        $order = new PurchaseOrder(['tenant_id' => $this->tenant->id]);
        $order->id = (string) Str::uuid();

        // RefreshDatabase membungkus test dalam transaksi; lepaskan agar `transactionLevel()` benar-benar 0.
        DB::rollBack(0);
        $this->assertSame(0, DB::transactionLevel(), 'Prasyarat: tanpa transaksi.');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('hanya di dalam transaksi');

        app(PendingProposalRejector::class)->rejectPendingForEndedOrder($order, [], VendorProposalAutoRejection::PoDibatalkan, $by, 'Alasan');
    }

    public function test_a24_the_rejector_refuses_a_foreign_tenant_context_and_an_unlocked_asset_and_writes_nothing(): void
    {
        ['order' => $order, 'assets' => $numbers] = $this->pendingWorld(2, 2);
        $order = PurchaseOrder::query()->findOrFail($order->id);
        $by = $this->poUser('admin');
        $rejector = app(PendingProposalRejector::class);
        $before = $this->snapshot();

        // Konteks tenant bukan tenant PO.
        app(TenantContext::class)->set($this->other, remember: false);

        try {
            $rejector->rejectPendingForEndedOrder($order, [], VendorProposalAutoRejection::PoDibatalkan, $by, 'Alasan');
            $this->fail('Konteks tenant salah seharusnya ditolak.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('konteks tenant PO', $e->getMessage());
        } finally {
            app(TenantContext::class)->set($this->tenant, remember: false);
        }

        // Usulan menunggu yang asetnya TIDAK ada di himpunan aset terkunci: gagal keras sebelum menulis apa pun.
        try {
            $rejector->rejectPendingForEndedOrder($order, [], VendorProposalAutoRejection::PoDibatalkan, $by, 'Alasan');
            $this->fail('Aset yang tidak terkunci seharusnya ditolak.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('tidak terkunci', $e->getMessage());
        }

        $this->assertSame($before, $this->snapshot(), 'Tanpa tulisan.');

        // Kontrol positif: himpunan aset lengkap (kunci huruf kecil) lolos dan menolak keduanya.
        $assets = Asset::query()->whereIn('asset_number', $numbers)->get()->keyBy(fn (Asset $asset): string => strtolower($asset->id))->all();
        $this->assertSame(2, $rejector->rejectPendingForEndedOrder($order, $assets, VendorProposalAutoRejection::PoDibatalkan, $by, 'Alasan'));
        $this->assertSame(2, DB::table('vendor_status_proposals')->where('auto_rejection', 'po_dibatalkan')->count());
    }

    private function as(User $user): static
    {
        return $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $this->tenant->id]);
    }

    /**
     * Pernyataan di dalam transaksi Batal (sesudah BEGIN terakhir) sebagai pasangan [kata kerja, tabel].
     *
     * @return list<array{0: string, 1: string}>
     */
    private function cancelStatements(PurchaseOrder $order): array
    {
        $sequence = [];
        Event::listen(TransactionBeginning::class, function () use (&$sequence): void {
            $sequence[] = ['BEGIN', ''];
        });
        DB::listen(function ($query) use (&$sequence): void {
            if (preg_match('/^\s*(select|insert|update|delete)\b/i', $query->sql, $verb) === 1
                && preg_match('/\b(?:from|into|update)\s+["`]?(\w+)/i', $query->sql, $table) === 1) {
                $sequence[] = [strtolower($verb[1]), $table[1]];
            }
        });

        $this->cancel($order);

        $begins = array_keys(array_filter($sequence, fn (array $entry): bool => $entry[0] === 'BEGIN'));
        $this->assertNotSame([], $begins, 'Transaksi Batal harus terlihat.');

        return array_slice($sequence, max($begins) + 1);
    }

    /**
     * @param  list<array{0: string, 1: string}>  $statements
     */
    private function countOn(array $statements, string $table, ?string $verb = null): int
    {
        return count(array_filter($statements, fn (array $entry): bool => $entry[1] === $table && ($verb === null || $entry[0] === $verb)));
    }

    public function test_a17_only_the_pending_proposals_of_the_cancelled_order_change(): void
    {
        ['order' => $order, 'assets' => $numbers, 'proposals' => $proposals] = $this->pendingWorld(4, 3);
        ['proposals' => [$otherOrderProposal]] = $this->pendingWorld(1, 1);

        // Usulan PO ini yang SUDAH final lewat keputusan petugas sungguhan.
        app(VendorProposalDecider::class)->reject(VendorStatusProposal::query()->findOrFail($proposals[0]->id), $this->poUser('inventaris'), 'Ditolak petugas');
        // Baris tenant B: PO yang SAMA (id), aset keempat PO ini, menunggu; hanya tenant yang membedakan.
        $fourthAssetId = (string) DB::table('assets')->where('asset_number', $numbers[3])->value('id');
        $foreign = (array) DB::table('vendor_status_proposals')->where('id', $proposals[1]->id)->first();
        $foreign = [...$foreign, 'id' => (string) Str::uuid7(), 'tenant_id' => $this->other->id, 'asset_id' => $fourthAssetId, 'pending_asset_id' => $fourthAssetId, 'decision' => 'menunggu', 'decided_by' => null, 'decided_at' => null, 'decision_note' => null, 'auto_rejection' => null];
        DB::table('vendor_status_proposals')->insert($foreign);
        $this->assertSame(1, DB::table('vendor_status_proposals')->where('id', $foreign['id'])->count(), 'Prasyarat: baris tenant B ada.');

        $untouched = fn (): array => [
            'final' => (array) DB::table('vendor_status_proposals')->where('id', $proposals[0]->id)->first(),
            'otherOrder' => (array) DB::table('vendor_status_proposals')->where('id', $otherOrderProposal->id)->first(),
            'foreign' => (array) DB::table('vendor_status_proposals')->where('id', $foreign['id'])->first(),
            'followUpOfFinal' => DB::table('follow_up_items')->where('vendor_status_proposal_id', $proposals[0]->id)->get()->map(fn (object $row): array => (array) $row)->all(),
        ];
        $before = $untouched();

        $this->cancel($order);

        $this->assertSame($before, $untouched(), 'updated_at, decided_by, decision_note, penanda baris lain identik.');
        $this->assertSame('menunggu', $before['foreign']['decision']);
        $this->assertSame(['po_dibatalkan', 'po_dibatalkan'], array_map(fn (VendorStatusProposal $proposal): ?string => DB::table('vendor_status_proposals')->where('id', $proposal->id)->value('auto_rejection'), [$proposals[1], $proposals[2]]));
        $this->assertNull(DB::table('vendor_status_proposals')->where('id', $proposals[0]->id)->value('auto_rejection'), 'Keputusan petugas tidak diberi penanda otomatis.');
        // Usulan PO lain dan tenant B tidak ikut ditolak.
        $this->assertSame(2, DB::table('vendor_status_proposals')->where('decision', 'menunggu')->count());
    }

    public function test_a18_an_asset_freed_by_the_cancellation_can_be_proposed_in_a_new_order_without_being_blocked(): void
    {
        ['order' => $order, 'assets' => [$number]] = $this->pendingWorld(1, 1);
        $this->cancel($order);

        $asset = Asset::query()->where('asset_number', $number)->firstOrFail();
        $order2 = $this->makeActivePo([$asset]);
        $session2 = $this->openSession($order2)->session;
        $this->startAsset($session2, $number);

        $proposal = $this->recorder()->propose($session2->id, $this->hashOf($session2), $number, ['status_id' => $this->statusOf('RUSAK_RINGAN')->id], CarbonImmutable::now('UTC'));

        $this->assertSame('menunggu', DB::table('vendor_status_proposals')->where('id', $proposal->id)->value('decision'));
        $this->assertSame($order2->id, DB::table('vendor_status_proposals')->where('id', $proposal->id)->value('purchase_order_id'));
        $this->assertSame(1, DB::table('vendor_status_proposals')->where('decision', 'menunggu')->count());
    }

    public function test_a18_control_without_the_rejection_the_slot_blocks_the_new_order(): void
    {
        app()->bind(PendingProposalRejector::class, fn () => new class implements PendingProposalRejector
        {
            public function rejectPendingForEndedOrder(PurchaseOrder $lockedOrder, array $lockedAssets, VendorProposalAutoRejection $why, User $by, string $note): int
            {
                return 0;
            }
        });
        ['order' => $order, 'assets' => [$number]] = $this->pendingWorld(1, 1);
        $this->cancel($order);

        $asset = Asset::query()->where('asset_number', $number)->firstOrFail();
        $order2 = $this->makeActivePo([$asset]);
        $session2 = $this->openSession($order2)->session;
        $this->startAsset($session2, $number);

        try {
            $this->recorder()->propose($session2->id, $this->hashOf($session2), $number, ['status_id' => $this->statusOf('RUSAK_RINGAN')->id], CarbonImmutable::now('UTC'));
            $this->fail('Slot usulan lama seharusnya menghalangi (proposal_pending).');
        } catch (VendorWorkException $e) {
            $this->assertSame(VendorWorkException::REASON_PROPOSAL_PENDING, $e->reason);
        }
    }

    public function test_a21_the_statement_count_on_the_proposal_tables_is_one_without_proposals_and_a_fixed_pattern_with_three(): void
    {
        // Tanpa usulan, PO Dalam Pengerjaan: satu SELECT penemuan, nol Tindak Lanjut.
        ['order' => $quiet, 'session' => $session, 'assets' => $numbers] = $this->vendorWorld(2);
        $this->startAsset($session, $numbers[0]);
        $statements = $this->cancelStatements($quiet);
        $this->assertSame(1, $this->countOn($statements, 'vendor_status_proposals'), 'Satu pernyataan tabel usulan.');
        $this->assertSame(0, $this->countOn($statements, 'follow_up_items'));

        // Draft: tetap satu SELECT.
        $draft = $this->makeDraft([$this->poAsset()]);
        $statements = $this->cancelStatements($draft);
        $this->assertSame(1, $this->countOn($statements, 'vendor_status_proposals'));
        $this->assertSame(0, $this->countOn($statements, 'follow_up_items'));

        // Tiga usulan: 1 SELECT penemuan + 3 SELECT kunci + 3 bacaan hook + 3 UPDATE; 3 INSERT Tindak Lanjut. Konstan terhadap jumlah aset PO.
        ['order' => $busy] = $this->pendingWorld(5, 3);
        $statements = $this->cancelStatements($busy);
        // Hook `creating` FollowUpItem membaca usulannya (bacaan biasa) sekali per Tindak Lanjut: 1 penemuan + 3 kunci + 3 bacaan hook.
        $this->assertSame(7, $this->countOn($statements, 'vendor_status_proposals', 'select'), '1 penemuan + 3 kunci + 3 bacaan hook Tindak Lanjut.');
        $this->assertSame(3, $this->countOn($statements, 'vendor_status_proposals', 'update'));
        $this->assertSame(0, $this->countOn($statements, 'vendor_status_proposals', 'insert'));
        $this->assertSame(3, $this->countOn($statements, 'follow_up_items', 'insert'));
    }

    public function test_a22_cancelling_a_draft_or_an_issued_order_writes_nothing_on_the_proposal_tables(): void
    {
        $draft = $this->makeDraft([$this->poAsset()]);
        $issued = $this->makeActivePo([$this->poAsset()]);

        foreach ([$draft, $issued] as $order) {
            $statements = $this->cancelStatements($order);
            $this->assertSame(0, count(array_filter($statements, fn (array $entry): bool => in_array($entry[1], ['vendor_status_proposals', 'follow_up_items'], true) && $entry[0] !== 'select')));
            $this->assertSame('dibatalkan', DB::table('purchase_orders')->where('id', $order->id)->value('status'));
        }

        $this->assertSame(0, DB::table('vendor_status_proposals')->count());
        $this->assertSame(0, DB::table('follow_up_items')->count());
    }

    public function test_a26_the_cancel_reason_limit_never_exceeds_the_decision_note_limit_and_a_full_length_multibyte_reason_is_stored_whole(): void
    {
        $this->assertLessThanOrEqual(VendorProposalDecider::NOTE_MAX, PurchaseOrderException::CANCEL_REASON_MAX);

        ['order' => $order, 'proposals' => [$proposal]] = $this->pendingWorld(1, 1);
        $reason = str_repeat('é', PurchaseOrderException::CANCEL_REASON_MAX);
        $this->assertSame(2 * PurchaseOrderException::CANCEL_REASON_MAX, strlen($reason));

        $this->cancel($order, ' '.$reason.' ');

        $this->assertSame($reason, DB::table('vendor_status_proposals')->where('id', $proposal->id)->value('decision_note'));
        $this->assertSame('po_dibatalkan', DB::table('vendor_status_proposals')->where('id', $proposal->id)->value('auto_rejection'));
    }

    public function test_a27_the_http_cancel_rejects_the_proposals_end_to_end_and_never_answers_500(): void
    {
        ['order' => $order, 'proposals' => $proposals] = $this->pendingWorld(2, 2);
        $reason = str_repeat('é', PurchaseOrderException::CANCEL_REASON_MAX);
        $revision = (int) DB::table('purchase_orders')->where('id', $order->id)->value('revision');
        $user = $this->poUser('admin');

        // Alasan 1001 karakter: validasi 422, bukan 500; tidak ada yang berubah.
        $before = $this->snapshot();
        $this->as($user)->post(route('purchase-orders.cancellation.store', $order), ['reason' => $reason.'x', 'expected_revision' => $revision], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->assertSame($before, $this->snapshot());

        $response = $this->as($user)->post(route('purchase-orders.cancellation.store', $order), ['reason' => $reason, 'expected_revision' => $revision], ['X-Inertia' => 'true']);

        $response->assertStatus(303)->assertRedirect(route('purchase-orders.show', $order));
        $response->assertSessionHas('inertia.flash_data.toast.message', __('ui.purchase_order.flash.cancelled'));

        foreach ($proposals as $proposal) {
            $row = DB::table('vendor_status_proposals')->where('id', $proposal->id)->first();
            $this->assertSame('ditolak', $row->decision);
            $this->assertSame('po_dibatalkan', $row->auto_rejection);
            $this->assertSame($user->id, $row->decided_by);
            $this->assertSame($reason, $row->decision_note);
        }

        $this->assertSame(2, DB::table('follow_up_items')->where('status', 'terbuka')->count());
    }
}
