<?php

namespace Tests\Feature\Integration;

use App\Enums\IntervalBasis;
use App\Enums\IntervalType;
use App\Enums\PurchaseOrderStatus;
use App\Enums\VendorWorkPhotoKind;
use App\Models\Asset;
use App\Models\AssetMaintenanceSchedule;
use App\Models\Borrower;
use App\Models\Partner;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\User;
use App\Models\UserTenantRole;
use App\Models\VendorWorkPhoto;
use App\Models\WorkSession;
use App\Support\Assets\FiscalCalendar;
use App\Support\PurchaseOrders\PurchaseOrderFiles;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use App\Support\PurchaseOrders\PurchaseOrderWriter;
use App\Support\Tenancy\TenantContext;
use App\Support\VendorWork\VendorWorkRecorder;
use App\Support\WorkSessions\IssuedWorkSessionLink;
use App\Support\WorkSessions\WorkSessionManager;
use App\Support\WorkSessions\WorkSessionTiming;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Monolog\Handler\TestHandler;
use Monolog\LogRecord;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\BuildsConcurrencyWorld;
use Tests\Concerns\CapturesLogRecords;
use Tests\Concerns\RequiresMySqlTestDatabase;
use Tests\Concerns\RunsConcurrentWorker;
use Tests\Concerns\UsesPortalBrowser;
use Tests\Support\PurchaseOrderLifecycleProbe;
use Tests\TestCase;

/**
 * Checkpoint 6.12b, M164 sampai M168 -- sambungan antar modul Fase 6 di MySQL sungguhan (urutan kunci, token, penutupan sesi),
 * pola 5.8b. Rencana: `docs/handoff/2026-11-29-fase-6-12-rencana.md` §3.
 *  - M164: Kirim Portal lewat HTTP (Kirim lalu Selesai otomatis) lawan Batal PO, tiga posisi antrean;
 *  - M165: Selesai otomatis kena batas tunggu kunci sesudah Kirim ter-commit;
 *  - M166: dua penutupan otomatis sesi bersamaan (Detail PO petugas lawan GET Portal);
 *  - M167: Pinjam lawan Ditutup bercentang pada aset yang sama;
 *  - M168: PENGAMATAN penukaran token (`signIn`) yang kena batas tunggu kunci (Q-J4 = A; kode HTTP tidak dipatok).
 *
 * Pola M110/M149: penahan mengunci satu baris, proses anak dimulai satu per satu dan ditunggu sampai BENAR-BENAR tertahan
 * (`INNODB_TRX`), lalu penahan commit. Tiap proses anak memanggil pintu produksi; yang HTTP lewat kernel HTTP penuh.
 * BATAS JUJUR: antrean kunci InnoDB tidak dijamin FIFO antar proses; tiap test dijalankan 5x berturut-turut.
 */
#[Group('mysql')]
class Fase6ConcurrencyMySqlTest extends TestCase
{
    use BuildsConcurrencyWorld, CapturesLogRecords, RequiresMySqlTestDatabase, RunsConcurrentWorker, UsesPortalBrowser;

    private Partner $vendor;

    private ?Asset $base = null;

    /** @var list<PurchaseOrder> */
    private array $createdOrders = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        config(['app.debug' => false]);
        $this->vendor = Partner::factory()->create(['role' => Partner::ROLE_VENDOR, 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        // Dilewati (skip) di SQLite: tearDown tetap berjalan, jadi perintah MySQL hanya untuk koneksi MySQL.
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement('SET SESSION innodb_lock_wait_timeout = 50');
            $disk = Storage::disk(PurchaseOrderFiles::disk());

            foreach ($this->createdOrders as $order) {
                $disk->deleteDirectory("purchase-orders/{$order->tenant_id}/{$order->id}");
            }
        }

        parent::tearDown();
    }

    private function now(): CarbonImmutable
    {
        return CarbonImmutable::now('UTC');
    }

    private function officer(): User
    {
        $user = User::factory()->create();
        UserTenantRole::factory()->create([
            'user_id' => $user->id,
            'tenant_id' => $this->sy->id,
            'role_id' => Role::query()->where('code', 'inventaris')->firstOrFail()->id,
            'granted_by' => $user->id,
        ]);

        return $user;
    }

    private function asset(): Asset
    {
        $this->base ??= $this->makeAsset();

        return Asset::factory()->create([
            'tenant_id' => $this->sy->id,
            'master_category_id' => $this->base->master_category_id,
            'master_item_id' => $this->base->master_item_id,
            'location_id' => $this->base->location_id,
            'division_id' => $this->base->division_id,
            'master_status_id' => $this->base->master_status_id,
        ]);
    }

    /**
     * PO Terbit sungguhan berisi satu aset, dengan satu Sesi Kerja terbuka.
     *
     * @return array{order: PurchaseOrder, asset: Asset, link: IssuedWorkSessionLink, session: WorkSession}
     */
    private function issued(?Asset $asset = null): array
    {
        app(TenantContext::class)->set($this->sy, remember: false);
        $asset ??= $this->asset();
        $draft = app(PurchaseOrderWriter::class)->create([
            'po_type' => 'rutin',
            'mitra_id' => $this->vendor->id,
            'subject' => 'Perihal uji PO',
            'items' => [['asset_id' => $asset->id, 'unit_price' => '1000.00', 'quantity' => 1]],
        ], null, $this->admin);
        $order = app(PurchaseOrderLifecycleProbe::class)->move($draft, PurchaseOrderStatus::Terbit, $this->admin);
        $link = app(WorkSessionManager::class)->open($order, 'SPK/UJI', null, $this->admin, $this->now());
        $this->createdOrders[] = $order;

        return ['order' => $order, 'asset' => $asset, 'link' => $link, 'session' => $link->session];
    }

    /**
     * Seperti {@see self::issued()} lalu aset DISELESAIKAN vendor lewat penulis resmi (PO Dalam Pengerjaan, crosscheck akan lolos);
     * sesi masih terbuka, belum Kirim. Foto lewat pabrik (tanpa berkas).
     *
     * @return array{order: PurchaseOrder, asset: Asset, link: IssuedWorkSessionLink, session: WorkSession}
     */
    private function worked(?Asset $asset = null): array
    {
        $world = $this->issued($asset);
        $hash = (string) DB::table('work_sessions')->where('id', $world['session']->id)->value('token_hash');
        $recorder = app(VendorWorkRecorder::class);
        $work = $recorder->start($world['session']->id, $hash, $world['asset']->asset_number, $this->now());

        foreach ([VendorWorkPhotoKind::Before, VendorWorkPhotoKind::After] as $kind) {
            VendorWorkPhoto::factory()->create(['vendor_work_item_id' => $work->id, 'kind' => $kind]);
        }

        $recorder->finish($world['session']->id, $hash, $world['asset']->asset_number, [], $this->now());

        return $world;
    }

    /**
     * Tukar token di peramban tiruan induk; kembalikan cookie portal (terenkripsi) untuk proses anak.
     *
     * @return array{cookies: array<string, string>, xsrf: string}
     */
    private function portalCookies(string $token): array
    {
        $this->resetBrowser();
        $this->browsePost('/portal/masuk', ['token' => $token])->assertRedirect(url('/portal'));
        $this->browseGet('/portal')->assertOk();
        app(TenantContext::class)->set($this->sy, remember: false); // middleware portal melepas konteks

        return ['cookies' => $this->cookiesFor('/portal'), 'xsrf' => (string) $this->browserCookieValue('portal_xsrf')];
    }

    private function revisionOf(PurchaseOrder $order): int
    {
        return (int) DB::table('purchase_orders')->where('id', $order->id)->value('revision');
    }

    private function statusOfOrder(PurchaseOrder $order): string
    {
        return (string) DB::table('purchase_orders')->where('id', $order->id)->value('status');
    }

    private function sessionRow(WorkSession $session): object
    {
        return DB::table('work_sessions')->where('id', $session->id)->first();
    }

    private function eventsToSelesai(PurchaseOrder $order): int
    {
        return DB::table('purchase_order_status_events')->where('purchase_order_id', $order->id)->where('to_status', 'selesai')->count();
    }

    /**
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function cancelJob(PurchaseOrder $order): array
    {
        return ['po_cancel', ['tenant_id' => $this->sy->id, 'po_id' => $order->id, 'user_id' => $this->admin->id, 'reason' => 'uji konkurensi', 'expected_revision' => $this->revisionOf($order)]];
    }

    /**
     * @param  list<array<string, mixed>>  $results
     */
    private function assertNoDeadlock(array $results): void
    {
        foreach ($results as $result) {
            $this->assertNotSame('40001', $result['exception']['sql_state'] ?? null, 'Deadlock (1213) tidak boleh terjadi: '.json_encode($results));
            $this->assertStringNotContainsString('Deadlock', json_encode($result), 'Deadlock tidak boleh muncul, juga yang ditelan: '.json_encode($results));
        }
    }

    /**
     * INVARIAN klaim: setiap aset bertanda punya TEPAT satu baris berklaim pada PO yang sama, dan sebaliknya.
     */
    private function assertClaimInvariant(): void
    {
        $marked = DB::table('assets')->whereNotNull('active_purchase_order_id')->pluck('active_purchase_order_id', 'id')->all();
        $claims = DB::table('purchase_order_items')->whereNotNull('active_asset_id')->get(['purchase_order_id', 'active_asset_id']);
        $this->assertCount(count($marked), $claims);

        foreach ($claims as $claim) {
            $this->assertSame($claim->purchase_order_id, $marked[$claim->active_asset_id] ?? null);
        }
    }

    /**
     * M164: Kirim Portal lewat HTTP lawan Batal PO, tiga posisi antrean (penahan mengunci baris sesi atau baris aset).
     *  - (a) sesi ditahan, Batal lalu Kirim: Batal menang, Kirim 403 `session_ended`, tanpa event Selesai;
     *  - (b) sesi ditahan, Kirim lalu Batal: Kirim 200, Batal memegang aset lebih dulu -> Dibatalkan, Selesai otomatis ditelan
     *    (`transition_not_allowed`) tanpa log;
     *  - (c) aset ditahan, Kirim lalu Batal: Kirim ter-commit, Selesai otomatis antre di aset lebih dulu -> Selesai, Batal ditolak
     *    `stale_revision` (revisi diperiksa SEBELUM peta transisi, sama dengan M152; katalog menulis `transition_not_allowed`).
     * Di semua posisi: tanpa 1213, nol log WARNING ke atas, badan Kirim 200 hanya `result` + `crosscheck`.
     * Mutasi pembukti: Batal mengunci PO sebelum aset -> (c) 1213; `REASON_TRANSITION_NOT_ALLOWED` dibuang dari daftar telan -> (b)
     * log ERROR.
     */
    public function test_m164_portal_submit_against_cancelling_the_order_in_three_queue_positions(): void
    {
        $positions = [
            'a' => ['work_sessions', ['cancel', 'submit']],
            'b' => ['work_sessions', ['submit', 'cancel']],
            'c' => ['assets', ['submit', 'cancel']],
        ];

        foreach ($positions as $position => [$table, $queue]) {
            ['order' => $order, 'asset' => $asset, 'link' => $link, 'session' => $session] = $this->worked();
            $browser = $this->portalCookies($link->reveal());
            $this->assertSame('dalam_pengerjaan', $this->statusOfOrder($order));
            $submit = ['portal_submit_http', $browser];
            $jobs = array_map(fn (string $kind): array => $kind === 'submit' ? $submit : $this->cancelJob($order), $queue);

            $results = $this->raceBehindRowLock($table, $table === 'assets' ? $asset->id : $session->id, $jobs);

            $this->assertNoDeadlock($results);
            $json = "posisi {$position} ".json_encode($results);
            $submitted = $results[array_search('submit', $queue, true)];
            $cancelled = $results[array_search('cancel', $queue, true)];
            $this->assertTrue($submitted['ok'], $json);
            $response = $submitted['data'];
            $this->assertSame([], array_values(array_filter($response['logs'], fn (array $log): bool => ! in_array($log['level'], ['Debug', 'Info', 'Notice'], true))), 'Nol log WARNING ke atas: '.$json);
            $row = $this->sessionRow($session);

            if ($position === 'a') {
                $this->assertTrue($cancelled['ok'], $json);
                $this->assertSame(403, $response['status'], $json);
                $this->assertSame(['reason' => 'session_ended'], $response['json'], $json);
                $this->assertSame('po_dibatalkan', $row->closed_reason, $json);
            } else {
                $this->assertSame(200, $response['status'], $json);
                $this->assertSame(['result', 'crosscheck'], array_keys($response['json']), $json);
                $this->assertSame('submitted', $response['json']['result'], $json);
                $crosscheck = $response['json']['crosscheck'];
                $keys = array_keys($crosscheck);
                sort($keys);
                $this->assertSame(['finished_in_session', 'finished_total', 'in_progress', 'incomplete', 'items_total', 'matches_po', 'not_started', 'unrepairable_count'], $keys, $json);
                $this->assertSame([1, 1, true], [$crosscheck['items_total'], $crosscheck['finished_in_session'], $crosscheck['matches_po']], $json);
                $this->assertSame('dikirim', $row->closed_reason, $json);
            }

            if ($position === 'c') {
                $this->assertFalse($cancelled['ok'], $json);
                $this->assertSame('stale_revision', $cancelled['exception']['reason'] ?? null, $json);
                $this->assertSame('selesai', $this->statusOfOrder($order), $json);
                $this->assertSame(1, $this->eventsToSelesai($order), $json);
                $event = DB::table('purchase_order_status_events')->where('purchase_order_id', $order->id)->where('to_status', 'selesai')->first();
                $this->assertNull($event->actor_user_id, $json);
                $this->assertSame($session->id, $event->work_session_id, $json);
                $this->assertSame($order->id, DB::table('assets')->where('id', $asset->id)->value('active_purchase_order_id'), $json);
            } else {
                $this->assertTrue($cancelled['ok'], $json);
                $this->assertSame('dibatalkan', $this->statusOfOrder($order), $json);
                $this->assertSame(0, $this->eventsToSelesai($order), $json);
                $this->assertNull(DB::table('assets')->where('id', $asset->id)->value('active_purchase_order_id'), $json);
            }

            $this->assertSame(1, DB::table('work_session_events')->where('work_session_id', $session->id)->where('type', 'closed')->count(), $json);
            $this->assertClaimInvariant();
        }
    }

    /**
     * M165: penahan memegang kunci eksklusif baris aset lebih lama daripada batas tunggu (2 detik). Kirim sendiri tidak mengunci aset,
     * jadi ter-commit; Selesai otomatis (transaksi kedua) kena 1205: Kirim tetap 200, PO tetap Dalam Pengerjaan, satu WARNING berkonteks
     * id tanpa ERROR. Sesudah kunci dilepas tombol "Nyatakan Selesai" petugas berhasil.
     * Mutasi pembukti: tanpa `ConcurrencyFailure::attempt` di `PurchaseOrderCompletion` -> log ERROR, bukan WARNING. Membuang
     * `try/catch` SAJA tidak memerahkan (1205 sudah ditelan `attempt`); membuang keduanya -> Kirim 500.
     */
    public function test_m165_a_system_completion_that_hits_the_lock_timeout_leaves_the_submit_successful(): void
    {
        ['order' => $order, 'asset' => $asset, 'link' => $link, 'session' => $session] = $this->worked();
        $this->portalCookies($link->reveal());
        $officer = $this->officer();
        $handler = $this->captureLogRecords();
        $this->assertSame(0, DB::transactionLevel(), 'Tidak ada transaksi pembungkus.');

        $holder = $this->extraConnection('mysql_holder');
        $holder->beginTransaction();
        $holder->table('assets')->where('id', $asset->id)->lockForUpdate()->get();
        DB::statement('SET SESSION innodb_lock_wait_timeout = 2');

        try {
            $response = $this->browseJson('POST', '/portal/kirim');
        } finally {
            $holder->rollBack();
            DB::statement('SET SESSION innodb_lock_wait_timeout = 50');
        }

        $this->assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $this->assertSame('submitted', $response->json('result'));
        $this->assertSame('dikirim', $this->sessionRow($session)->closed_reason);
        $this->assertSame('dalam_pengerjaan', $this->statusOfOrder($order));
        $this->assertSame(0, $this->eventsToSelesai($order));

        $loud = $this->loudRecords($handler);
        $this->assertCount(1, $loud, json_encode(array_map(fn (LogRecord $record): string => $record->level->name.' '.$record->message, $loud)));
        $this->assertSame('Warning', $loud[0]->level->name);
        $this->assertEqualsCanonicalizing(['action', 'purchase_order_id', 'work_session_id', 'exception', 'message'], array_keys($loud[0]->context));
        $this->assertSame(['purchase_order.complete_after_submission', $order->id, $session->id], [$loud[0]->context['action'], $loud[0]->context['purchase_order_id'], $loud[0]->context['work_session_id']]);
        $this->assertStringContainsString('Lock wait timeout', (string) $loud[0]->context['message']);

        // Tombol cadangan petugas, lewat HTTP.
        $revision = $this->revisionOf($order);
        $this->actingAs($officer)->withSession([TenantContext::SESSION_KEY => $this->sy->id])
            ->post(route('purchase-orders.completion.store', $order->id), ['expected_revision' => $revision])
            ->assertStatus(303)
            ->assertSessionHas('inertia.flash_data.toast.type', 'success');

        $this->assertSame('selesai', $this->statusOfOrder($order));
        $this->assertSame(1, $this->eventsToSelesai($order));
        $this->assertSame($officer->id, DB::table('purchase_order_status_events')->where('purchase_order_id', $order->id)->where('to_status', 'selesai')->value('actor_user_id'));
    }

    /**
     * M166: sesi yang sudah lewat batas disentuh bersamaan oleh Detail PO petugas dan GET Portal (penahan mengunci baris sesi; keduanya
     * sudah membaca "belum tertutup" dan antre di `closeIfExpired`), dua urutan. Tepat satu event `closed` `otomatis`, `closed_at` =
     * waktu batas, Detail PO 200, Portal SCR-H07 403, tanpa satu catatan log pun.
     * Mutasi pembukti: `closed_at` diperiksa pada model yang dibawa pemanggil (tanpa kunci) -> yang kedua mencoba menutup lagi:
     * petugas bukan 200, Portal mencatat penolakan `session_closed`.
     */
    public function test_m166_two_concurrent_automatic_closes_write_exactly_one_event(): void
    {
        $officer = $this->officer();

        foreach ([['officer', 'portal'], ['portal', 'officer']] as $queue) {
            ['order' => $order, 'link' => $link, 'session' => $session] = $this->issued();
            $browser = $this->portalCookies($link->reveal());
            DB::table('work_sessions')->where('id', $session->id)->update(['created_at' => $this->now()->subDays(61)]);
            $deadline = WorkSessionTiming::deadlineInstant(WorkSession::query()->findOrFail($session->id));
            $jobs = array_map(fn (string $kind): array => $kind === 'officer'
                ? ['po_detail_http', ['po_id' => $order->id, 'user_id' => $officer->id, 'session_tenant_id' => $this->sy->id]]
                : ['portal_page_http', ['cookies' => $browser['cookies']]], $queue);

            $results = $this->raceBehindRowLock('work_sessions', $session->id, $jobs);

            $this->assertNoDeadlock($results);
            $json = implode('>', $queue).' '.json_encode($results);
            $this->assertSame([true, true], [$results[0]['ok'], $results[1]['ok']], $json);
            $detail = $results[array_search('officer', $queue, true)]['data'];
            $portal = $results[array_search('portal', $queue, true)]['data'];
            $this->assertSame([200, 'purchase-orders/show'], [$detail['status'], $detail['component']], $json);
            $this->assertSame([403, 'portal/session-ended', 'auto_after_open'], [$portal['status'], $portal['component'], $portal['variant']], $json);
            $this->assertSame([[], []], [$detail['logs'], $portal['logs']], $json);

            $row = $this->sessionRow($session);
            $this->assertSame('otomatis', $row->closed_reason, $json);
            $this->assertNull($row->closed_by, $json);
            $this->assertNull($row->open_purchase_order_id, $json);
            $this->assertSame($deadline->utc()->format('Y-m-d H:i:s'), CarbonImmutable::parse($row->closed_at, 'UTC')->format('Y-m-d H:i:s'), $json);
            $events = DB::table('work_session_events')->where('work_session_id', $session->id)->where('type', 'closed')->get();
            $this->assertCount(1, $events, $json);
            $this->assertSame(['otomatis', null, null], [$events[0]->closed_reason, $events[0]->actor_user_id, $events[0]->ip_hash], $json);
        }
    }

    /**
     * M167: Pinjam lawan Ditutup bercentang "Perbarui jadwal aset PO ini" pada aset yang SAMA (penahan mengunci baris aset), dua
     * urutan. Ditutup dulu: Pinjam menunggu lalu berhasil dan jadwal maju tepat sekali. Pinjam dulu: `in_active_purchase_order` tanpa
     * tulisan, Ditutup tetap berhasil. Tanpa 1213.
     * Mutasi pembukti: penanda aset dikosongkan di transaksi TERPISAH sesudah Ditutup ter-commit -> urutan Ditutup dulu: Pinjam
     * ditolak padahal PO sudah Ditutup.
     */
    public function test_m167_lending_against_a_ticked_close_of_the_same_asset_in_both_queue_orders(): void
    {
        $today = CarbonImmutable::parse(FiscalCalendar::today()->toDateString());
        $oldDue = $today->addDays(12)->toDateString();
        $borrower = Borrower::factory()->create(['tenant_id' => $this->sy->id]);

        foreach ([['close', 'loan'], ['loan', 'close']] as $queue) {
            $asset = $this->asset();
            AssetMaintenanceSchedule::factory()->create([
                'asset_id' => $asset->id,
                'interval_type' => IntervalType::Day,
                'interval_value' => 30,
                'interval_basis' => IntervalBasis::DueDate,
                'anchor_day' => null,
                'last_maintained_at' => $today->subDays(18)->toDateString(),
                'next_due_at' => $oldDue,
            ]);
            $order = $this->selesaiWithConfirmation($asset);
            $path = app(PurchaseOrderFiles::class)->storeConfirmation(UploadedFile::fake()->create('konfirmasi.pdf', 10, 'application/pdf'), $order->tenant_id, $order->id);
            $close = ['po_close', ['tenant_id' => $this->sy->id, 'po_id' => $order->id, 'user_id' => $this->admin->id, 'path' => $path, 'expected_revision' => $this->revisionOf($order), 'expected_schedules' => [$asset->id => $oldDue]]];
            $loan = ['record_loan', ['tenant_id' => $this->sy->id, 'asset_id' => $asset->id, 'user_id' => $this->admin->id, 'borrower_id' => $borrower->id, 'loan_date' => $today->toDateString(), 'planned_return_date' => $today->addDays(7)->toDateString()]];
            $jobs = array_map(fn (string $kind): array => $kind === 'close' ? $close : $loan, $queue);

            $results = $this->raceBehindRowLock('assets', $asset->id, $jobs);

            $this->assertNoDeadlock($results);
            $json = implode('>', $queue).' '.json_encode($results);
            $closed = $results[array_search('close', $queue, true)];
            $lent = $results[array_search('loan', $queue, true)];
            $this->assertTrue($closed['ok'], $json);
            $this->assertSame('ditutup', $this->statusOfOrder($order), $json);
            $row = DB::table('assets')->where('id', $asset->id)->first();
            $this->assertNull($row->active_purchase_order_id, $json);

            if ($queue[0] === 'close') {
                $this->assertTrue($lent['ok'], $json);
                $this->assertSame(1, DB::table('asset_loans')->where('asset_id', $asset->id)->count(), $json);
                $this->assertSame(1, (int) $row->is_on_loan, $json);
            } else {
                $this->assertFalse($lent['ok'], $json);
                $this->assertSame('in_active_purchase_order', $lent['exception']['reason'] ?? null, $json);
                $this->assertSame(0, DB::table('asset_loans')->where('asset_id', $asset->id)->count(), $json);
                $this->assertSame(0, (int) $row->is_on_loan, $json);
            }

            // Maju tepat sekali: tenggat lama + 30 hari, pemeliharaan terakhir = hari ini.
            $schedule = DB::table('asset_maintenance_schedules')->where('asset_id', $asset->id)->first();
            $this->assertSame([$today->toDateString(), $today->addDays(42)->toDateString()], [$schedule->last_maintained_at, $schedule->next_due_at], $json);
            $this->assertClaimInvariant();
        }
    }

    /**
     * M168 (PENGAMATAN, Q-J4 = A; kode produksi tidak diubah): penukaran token tertahan kunci baris sesi lebih lama daripada batas
     * tunggu (2 detik). `signIn` tidak dibungkus `ConcurrencyFailure`, jadi kode HTTP-nya TIDAK dipatok (diamati: 500). Yang dipatok:
     * tidak ada event `signed_in` (atau event apa pun) yang tertinggal, baris sesi utuh, tidak ada akses portal yang diberikan, dan
     * penukaran ulang sesudah kunci dilepas berhasil.
     * Penahan memakai kunci BERSAMA (`FOR SHARE`): tetap menahan `FOR UPDATE` milik `signIn`, tetapi membiarkan kunci bersama dari
     * kunci asing, sehingga penulis event yang mendahului kunci akan benar-benar meninggalkan baris separuh. Dengan penahan eksklusif
     * mutasi itu tidak teramati (INSERT event ikut tertahan).
     * Mutasi pembukti: `signIn` menulis event `signed_in` SEBELUM transaksi berkunci -> satu event tertinggal.
     */
    public function test_m168_a_sign_in_that_hits_the_lock_timeout_leaves_nothing_behind(): void
    {
        ['link' => $link, 'session' => $session] = $this->issued();
        $token = $link->reveal();
        $before = (array) $this->sessionRow($session);
        $events = DB::table('work_session_events')->where('work_session_id', $session->id)->pluck('type')->all();
        $this->assertSame(['opened'], $events);
        $handler = $this->captureLogRecords();
        $this->resetBrowser();

        $holder = $this->extraConnection('mysql_holder');
        $holder->beginTransaction();
        $holder->table('work_sessions')->where('id', $session->id)->sharedLock()->get();
        DB::statement('SET SESSION innodb_lock_wait_timeout = 2');

        try {
            $response = $this->browsePost('/portal/masuk', ['token' => $token]);
        } finally {
            $holder->rollBack();
            DB::statement('SET SESSION innodb_lock_wait_timeout = 50');
        }

        // Kontrol anti lulus palsu: permintaan itu memang gagal karena batas tunggu kunci.
        $waited = array_filter($handler->getRecords(), fn (LogRecord $record): bool => str_contains($record->message, 'Lock wait timeout'));
        $this->assertNotSame([], $waited, 'Penukaran harus tertahan kunci sampai batas tunggu; status '.$response->getStatusCode());
        $this->assertNotSame(url('/portal'), $response->headers->get('Location'));
        $this->assertSame(['opened'], DB::table('work_session_events')->where('work_session_id', $session->id)->pluck('type')->all(), 'Tidak ada event separuh.');
        $this->assertSame($before, (array) $this->sessionRow($session), 'Sesi utuh.');
        $this->assertNotSame(200, $this->browseGet('/portal')->getStatusCode(), 'Tidak ada akses portal yang diberikan.');

        app(TenantContext::class)->set($this->sy, remember: false);
        $this->resetBrowser();
        $this->browsePost('/portal/masuk', ['token' => $token])->assertRedirect(url('/portal'));
        $this->browseGet('/portal')->assertOk();
        $this->assertSame(1, DB::table('work_session_events')->where('work_session_id', $session->id)->where('type', 'signed_in')->count());
    }

    /**
     * PO Selesai sungguhan (kerja vendor hari ini lewat penulis resmi, Kirim, Selesai petugas) dengan Draft Konfirmasi terbit.
     */
    private function selesaiWithConfirmation(Asset $asset): PurchaseOrder
    {
        ['order' => $order, 'session' => $session] = $this->worked($asset);
        $hash = (string) DB::table('work_sessions')->where('id', $session->id)->value('token_hash');
        app(WorkSessionManager::class)->submit($session, $hash, $this->now());
        $lifecycle = app(PurchaseOrderLifecycle::class);
        $order = $lifecycle->complete(PurchaseOrder::query()->findOrFail($order->id), $this->revisionOf($order), $this->admin);

        return $lifecycle->issueConfirmation($order, $order->revision, $this->admin, 'Budi Santoso');
    }

    /**
     * Catatan log tingkat WARNING ke atas.
     *
     * @return list<LogRecord>
     */
    private function loudRecords(TestHandler $handler): array
    {
        return array_values(array_filter($handler->getRecords(), fn (LogRecord $record): bool => ! in_array($record->level->name, ['Debug', 'Info', 'Notice'], true)));
    }
}
