<?php

namespace Tests\Feature\FollowUps;

use App\Enums\PurchaseOrderStatus;
use App\Models\Asset;
use App\Models\FollowUpItem;
use App\Models\Partner;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Role;
use App\Models\User;
use App\Models\UserTenantRole;
use App\Models\VendorStatusProposal;
use App\Models\VendorWorkItem;
use App\Models\WorkSession;
use App\Support\FollowUps\FollowUpCloser;
use App\Support\FollowUps\FollowUpListQuery;
use App\Support\PurchaseOrders\PurchaseOrderWriter;
use App\Support\Tenancy\TenantContext;
use App\Support\VendorProposals\VendorProposalDecider;
use App\Support\VendorWork\VendorWorkRecorder;
use App\Support\WorkSessions\WorkSessionManager;
use Carbon\CarbonImmutable;
use Illuminate\Database\MySqlConnection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\BuildsConcurrencyWorld;
use Tests\Concerns\CapturesLogRecords;
use Tests\Concerns\RequiresMySqlTestDatabase;
use Tests\Concerns\RunsConcurrentWorker;
use Tests\Support\PurchaseOrderLifecycleProbe;
use Tests\TestCase;

/**
 * Checkpoint 6.10a, FM1 sampai FM6 -- penutup Tindak Lanjut ({@see FollowUpCloser}) dari proses PHP terpisah ke MySQL sungguhan
 * (rencana 6.10 §5, DA-6.10-2). Data dibuat dan di-COMMIT sebelum transaksi yang diukur. Antrean kunci InnoDB tidak dijamin FIFO
 * antar proses, jadi tiap test balapan dijalankan 5x berturut-turut (`--filter`); SQLite tidak membuktikan kunci, hanya test ini.
 *
 *  - FM1: dua penutup serentak untuk baris SAMA: anak TERTAHAN di indeks PRIMARY `follow_up_items` sampai induk commit, lalu `already_closed`;
 *  - FM2: penutup TIDAK mengunci aset, usulan, atau PO: induk memegang X pada ketiganya dan anak (batas tunggu 2 detik) tetap sukses;
 *  - FM3: kunci yang sungguh dipasang (performance_schema.data_locks): hanya baris Tindak Lanjut (X, tanpa gap) dan kunci bersama pada
 *    baris `users` (penutup) dan `tenants` lewat kunci asing (pemeriksaan kunci asing indeks `fui_tenant_status_idx` yang berubah);
 *  - FM4: Batal PO (menyisip Tindak Lanjut baru untuk aset yang sama) serentak dengan menutup Tindak Lanjut LAMA aset itu, dua urutan;
 *  - FM5: HTTP: baris `users` penutup dipegang proses lain, batas tunggu 2 detik: 303 + toast "coba lagi" dan semua tulisan digulung;
 *  - FM6: varian MySQL batas tanggal WIB daftar (SQLite tidak membuktikan perbandingan waktu).
 */
#[Group('mysql')]
class FollowUpConcurrencyMySqlTest extends TestCase
{
    use BuildsConcurrencyWorld, CapturesLogRecords, RequiresMySqlTestDatabase, RunsConcurrentWorker;

    private Partner $vendor;

    private ?Asset $base = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->vendor = Partner::factory()->create(['role' => Partner::ROLE_VENDOR, 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement('SET SESSION innodb_lock_wait_timeout = 50');
        }

        parent::tearDown();
    }

    private function now(): CarbonImmutable
    {
        return CarbonImmutable::now('UTC');
    }

    /**
     * PO Terbit sungguhan dengan `$count` aset dan satu sesi terbuka lewat penulis resmi.
     *
     * @return array{order: PurchaseOrder, session: WorkSession, assets: list<string>}
     */
    private function world(int $count = 1): array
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
        $order = app(PurchaseOrderLifecycleProbe::class)->move($draft, PurchaseOrderStatus::Terbit, $this->admin);
        $session = app(WorkSessionManager::class)->open($order, 'SPK/UJI', null, $this->admin, $this->now())->session;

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

    /**
     * Mulai (kalau perlu) lalu usulkan aset ke `$code`; mengembalikan id usulan menunggu.
     */
    private function propose(WorkSession $session, string $asset, string $code = 'RUSAK_BERAT', bool $start = true): string
    {
        $recorder = app(VendorWorkRecorder::class);

        if ($start) {
            $recorder->start($session->id, $this->hash($session), $asset, $this->now());
        }

        return $recorder->propose($session->id, $this->hash($session), $asset, ['status_id' => $this->statusOf($code)->id], $this->now())->id;
    }

    /**
     * Satu Tindak Lanjut TERBUKA (usulan disetujui lewat pemutus, proses induk, ter-commit).
     */
    private function openFollowUp(WorkSession $session, string $asset, bool $start = true, string $code = 'RUSAK_BERAT'): FollowUpItem
    {
        $proposalId = $this->propose($session, $asset, $code, $start);
        app(VendorProposalDecider::class)->approve(VendorStatusProposal::query()->findOrFail($proposalId), $this->admin, 'Disetujui uji');

        return FollowUpItem::query()->where('vendor_status_proposal_id', $proposalId)->firstOrFail();
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function closeJob(FollowUpItem $item, User $by, string $note, ?int $lockWaitTimeout = null, bool $attempt = false): array
    {
        return ['follow_up_close', ['tenant_id' => $this->sy->id, 'follow_up_id' => $item->id, 'user_id' => $by->id, 'note' => $note, 'attempt' => $attempt, ...($lockWaitTimeout === null ? [] : ['lock_wait_timeout' => $lockWaitTimeout])]];
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function cancelJob(PurchaseOrder $order): array
    {
        $revision = (int) DB::table('purchase_orders')->where('id', $order->id)->value('revision');

        return ['po_cancel', ['tenant_id' => $this->sy->id, 'po_id' => $order->id, 'user_id' => $this->admin->id, 'reason' => 'uji konkurensi', 'expected_revision' => $revision]];
    }

    private function row(FollowUpItem $item): object
    {
        return DB::table('follow_up_items')->where('id', $item->id)->first();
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

    /**
     * Pemblokir sungguhan: setiap permintaan kunci yang sedang MENUNGGU ada di baris PRIMARY `follow_up_items` (X, tanpa gap). Dibaca dari
     * performance_schema (butuh hak SELECT di sana; root pengembangan punya). Mengembalikan false bila tidak dapat dibaca.
     */
    private function assertWaitingOnFollowUpPrimary(): bool
    {
        try {
            $rows = $this->extraConnection('mysql_probe')->select(
                'SELECT l.OBJECT_NAME AS tbl, l.INDEX_NAME AS idx, l.LOCK_TYPE AS ty, l.LOCK_MODE AS mode
                 FROM performance_schema.data_lock_waits w
                 JOIN performance_schema.data_locks l ON l.ENGINE_LOCK_ID = w.REQUESTING_ENGINE_LOCK_ID
                 WHERE l.OBJECT_SCHEMA = ?',
                [(string) config('database.connections.'.config('database.default').'.database')],
            );
        } catch (QueryException) {
            return false;
        }

        $this->assertCount(1, $rows, 'Tepat satu permintaan kunci menunggu: '.json_encode($rows));
        $this->assertSame('follow_up_items', $rows[0]->tbl);
        $this->assertSame('PRIMARY', $rows[0]->idx);
        $this->assertSame('RECORD', $rows[0]->ty);
        $this->assertSame('X,REC_NOT_GAP', $rows[0]->mode);

        return true;
    }

    public function test_fm1_a_second_close_waits_on_the_primary_record_then_gets_already_closed(): void
    {
        ['session' => $session, 'assets' => $assets] = $this->world(1);
        $item = $this->openFollowUp($session, $assets[0]);
        $other = User::factory()->create();

        // Induk MENUTUP (UPDATE benar-benar terjadi) di transaksi terbuka; kunci X dipegang sampai commit.
        DB::beginTransaction();

        try {
            app(FollowUpCloser::class)->close($item, $this->admin, 'pertama');
            $handle = $this->startWorker(...$this->closeJob($item, $other, 'kedua'));
            $this->waitUntilBlocked(1, 15);
            $observed = $this->assertWaitingOnFollowUpPrimary();
        } finally {
            DB::commit();
        }

        $result = $this->collectWorker($handle);

        $this->assertNoDeadlock([$result]);
        $this->assertFalse($result['ok'], json_encode($result));
        $this->assertSame('already_closed', $result['exception']['reason'] ?? null, json_encode($result));
        $this->assertSame($this->admin->id, $this->row($item)->closed_by);
        $this->assertSame('pertama', $this->row($item)->closed_note);
        $this->assertSame(1, DB::table('follow_up_items')->count());

        if (! $observed) {
            fwrite(STDERR, "\n[FM1] performance_schema tidak terbaca; pemblokiran hanya dibuktikan lewat INNODB_TRX.\n");
        }
    }

    public function test_fm2_the_closer_does_not_wait_for_locks_on_the_asset_the_proposal_or_the_order(): void
    {
        ['order' => $order, 'session' => $session, 'assets' => $assets] = $this->world(1);
        $item = $this->openFollowUp($session, $assets[0]);
        $holder = $this->extraConnection('mysql_holder');
        $holder->beginTransaction();

        try {
            $holder->select('select id from assets where id = ? for update', [$item->asset_id]);
            $holder->select('select id from vendor_status_proposals where id = ? for update', [$item->vendor_status_proposal_id]);
            $holder->select('select id from purchase_orders where id = ? for update', [$order->id]);

            $started = microtime(true);
            $handle = $this->startWorker(...$this->closeJob($item, User::factory()->create(), 'tanpa menunggu', 2));
            $result = $this->collectWorker($handle);
            $elapsed = microtime(true) - $started;
        } finally {
            $holder->rollBack();
        }

        $this->assertTrue($result['ok'], 'Penutup tidak boleh menunggu kunci aset/usulan/PO (batas tunggu 2 detik): '.json_encode($result));
        $this->assertSame('ditutup', $this->row($item)->status);
        fwrite(STDERR, sprintf("\n[FM2] anak selesai dalam %.2f detik (termasuk memulai proses PHP)\n", $elapsed));
    }

    public function test_fm3_the_closer_holds_one_primary_record_lock_and_shared_locks_only_on_the_user_and_tenant_parents(): void
    {
        // `performance_schema.data_locks` hanya ada di MySQL; MariaDB (server deploy, issue #323) tidak punya padanannya.
        if (DB::connection() instanceof MySqlConnection && DB::connection()->isMaria()) {
            $this->markTestSkipped('Pemeriksaan jenis kunci memakai performance_schema.data_locks (khusus MySQL).');
        }

        ['session' => $session, 'assets' => $assets] = $this->world(1);
        $item = $this->openFollowUp($session, $assets[0]);

        DB::beginTransaction();

        try {
            app(FollowUpCloser::class)->close($item, $this->admin, 'selidik kunci');
            $rows = DB::select(
                'SELECT OBJECT_NAME AS tbl, INDEX_NAME AS idx, LOCK_TYPE AS ty, LOCK_MODE AS mode, LOCK_DATA AS data
                 FROM performance_schema.data_locks
                 WHERE THREAD_ID = (SELECT THREAD_ID FROM performance_schema.threads WHERE PROCESSLIST_ID = CONNECTION_ID())
                 AND OBJECT_SCHEMA = DATABASE()',
            );
        } finally {
            DB::rollBack();
        }

        $actual = collect($rows)->map(fn (object $r): string => implode('|', [$r->tbl, $r->idx ?? '-', $r->ty, $r->mode]))->sort()->values()->all();

        $this->assertSame([
            'follow_up_items|-|TABLE|IX',
            'follow_up_items|PRIMARY|RECORD|X,REC_NOT_GAP',
            'tenants|-|TABLE|IS',
            'tenants|PRIMARY|RECORD|S,REC_NOT_GAP',
            'users|-|TABLE|IS',
            'users|PRIMARY|RECORD|S,REC_NOT_GAP',
        ], $actual, 'Kunci yang dipasang penutup: '.json_encode($rows));
        $this->assertSame([$item->id], collect($rows)->where('tbl', 'follow_up_items')->where('ty', 'RECORD')->pluck('data')->map(fn (string $d): string => trim($d, "'"))->all(), 'Kunci rekaman = id baris Tindak Lanjut.');
        $this->assertSame('terbuka', $this->row($item)->status, 'Rollback: penutupan tidak tersimpan.');
    }

    public function test_fm4_cancelling_the_order_and_closing_an_old_follow_up_of_the_same_asset_never_deadlock_in_either_order(): void
    {
        foreach (['cancel-first', 'close-first'] as $order) {
            ['order' => $po, 'session' => $session, 'assets' => $assets] = $this->world(2);
            $old = $this->openFollowUp($session, $assets[0]);
            $this->propose($session, $assets[0], 'RUSAK_RINGAN', start: false);
            $this->propose($session, $assets[1]);
            $baseline = DB::table('follow_up_items')->count();
            $holder = $this->extraConnection('mysql_holder');
            $holder->beginTransaction();

            try {
                if ($order === 'cancel-first') {
                    // Pemblokir memegang baris aset: Batal PO menunggu di sana; penutupan berjalan melewatinya.
                    $holder->select('select id from assets where id = ? for update', [$this->assetId($assets[0])]);
                    $cancel = $this->startWorker(...$this->cancelJob($po));
                    $this->waitUntilBlocked(1, 15);
                    $closeResult = $this->collectWorker($this->startWorker(...$this->closeJob($old, User::factory()->create(), 'tutup lama')));
                } else {
                    // Pemblokir memegang baris Tindak Lanjut LAMA: penutup menunggu; Batal PO menyisip dua baris baru melewatinya.
                    $holder->select('select id from follow_up_items where id = ? for update', [$old->id]);
                    $close = $this->startWorker(...$this->closeJob($old, User::factory()->create(), 'tutup lama'));
                    $this->waitUntilBlocked(1, 15);
                    $cancelResult = $this->collectWorker($this->startWorker(...$this->cancelJob($po)));
                }
            } finally {
                $holder->commit();
            }

            $results = $order === 'cancel-first'
                ? [$closeResult, $this->collectWorker($cancel)]
                : [$this->collectWorker($close), $cancelResult];

            $this->assertNoDeadlock($results);
            $this->assertSame([true, true], [$results[0]['ok'], $results[1]['ok']], $order.' '.json_encode($results));
            $this->assertSame($baseline + 2, DB::table('follow_up_items')->count(), $order);
            $this->assertSame('ditutup', $this->row($old)->status, $order);
            $this->assertSame(0, DB::table('vendor_status_proposals')->where('purchase_order_id', $po->id)->where('decision', 'menunggu')->count(), $order);
        }
    }

    public function test_fm5_a_close_blocked_by_the_closers_user_row_is_a_retry_toast_and_changes_nothing(): void
    {
        ['session' => $session, 'assets' => $assets] = $this->world(1);
        $item = $this->openFollowUp($session, $assets[0]);
        $officer = User::factory()->create();
        UserTenantRole::factory()->create([
            'user_id' => $officer->id,
            'tenant_id' => $this->sy->id,
            'role_id' => Role::query()->where('code', 'inventaris')->firstOrFail()->id,
            'granted_by' => $officer->id,
        ]);
        $handler = $this->captureLogRecords();
        $url = route('follow-ups.close', $item);
        $before = $this->row($item);
        $holder = $this->extraConnection('mysql_holder');
        $holder->beginTransaction();
        $this->assertSame(0, DB::transactionLevel(), 'Tidak ada transaksi pembungkus.');

        try {
            $holder->select('select id from users where id = ? for update', [$officer->id]);
            DB::statement('SET SESSION innodb_lock_wait_timeout = 2');
            $response = $this->actingAs($officer)->withSession([TenantContext::SESSION_KEY => $this->sy->id])
                ->from('/maintenance/follow-ups')->post($url, ['note' => 'RAHASIA-CATATAN-FM5']);
        } finally {
            $holder->rollBack();
            DB::statement('SET SESSION innodb_lock_wait_timeout = 50');
        }

        $response->assertStatus(303)
            ->assertSessionHas('inertia.flash_data.toast.type', 'error')
            ->assertSessionHas('inertia.flash_data.toast.message', __('ui.follow_up.flash.concurrency_retry'));
        $this->assertEquals($before, $this->row($item), 'Semua tulisan digulung.');
        $warnings = array_values(array_filter($handler->getRecords(), fn ($r): bool => $r->level->name === 'Warning'));
        $this->assertCount(1, $warnings);
        $this->assertEqualsCanonicalizing(['action', 'follow_up_id', 'user_id', 'exception', 'message'], array_keys($warnings[0]->context));
        $this->assertStringContainsString('Lock wait timeout', (string) $warnings[0]->context['message']);

        // Kontrol positif: sesudah kunci dilepas, permintaan yang sama berhasil.
        $retry = $this->actingAs($officer)->withSession([TenantContext::SESSION_KEY => $this->sy->id])->post($url, ['note' => 'Kedua kali']);
        $retry->assertStatus(303)->assertSessionHas('inertia.flash_data.toast.type', 'success');
        $this->assertSame('ditutup', $this->row($item)->status);
    }

    public function test_fm6_the_date_filters_cut_at_midnight_wib_on_mysql(): void
    {
        $make = function (): FollowUpItem {
            $order = PurchaseOrder::factory()->create(['tenant_id' => $this->sy->id]);
            $row = PurchaseOrderItem::factory()->create(['purchase_order_id' => $order->id, 'tenant_id' => $this->sy->id]);
            $work = VendorWorkItem::factory()->create(['purchase_order_item_id' => $row->id]);
            $proposal = VendorStatusProposal::factory()->decided()->create(['vendor_work_item_id' => $work->id]);

            return FollowUpItem::factory()->create(['vendor_status_proposal_id' => $proposal->id]);
        };
        $before = $make();
        $after = $make();
        // Zona sesi MySQL dipaku UTC supaya string batas sama dengan yang dikirim aplikasi (UTC).
        DB::statement("SET SESSION time_zone = '+00:00'");
        DB::table('follow_up_items')->where('id', $before->id)->update(['created_at' => '2026-11-17 16:59:59']);
        DB::table('follow_up_items')->where('id', $after->id)->update(['created_at' => '2026-11-17 17:00:00']);
        $ids = fn (array $input): array => collect((new FollowUpListQuery)->paginate(FollowUpListQuery::filtersFrom($input))->items())->pluck('id')->all();

        try {
            $this->assertSame([$after->id], $ids(['from' => '2026-11-18']));
            $this->assertSame([$before->id], $ids(['to' => '2026-11-17']));
            $this->assertSame([$before->id, $after->id], $ids(['from' => '2026-11-17', 'to' => '2026-11-18']));
        } finally {
            DB::statement("SET SESSION time_zone = 'SYSTEM'");
        }
    }
}
