<?php

namespace Tests\Feature\Portal;

use App\Enums\PurchaseOrderStatus;
use App\Models\Asset;
use App\Models\Partner;
use App\Models\PurchaseOrder;
use App\Models\WorkSession;
use App\Support\PurchaseOrders\PurchaseOrderWriter;
use App\Support\Tenancy\TenantContext;
use App\Support\WorkSessions\IssuedWorkSessionLink;
use App\Support\WorkSessions\WorkSessionManager;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\BuildsConcurrencyWorld;
use Tests\Concerns\RequiresMySqlTestDatabase;
use Tests\Concerns\RunsConcurrentWorker;
use Tests\Concerns\UsesPortalBrowser;
use Tests\Support\PurchaseOrderLifecycleProbe;
use Tests\TestCase;

/**
 * Checkpoint 6.7b, M-P1 sampai M-P4 -- urutan kunci masuk-Portal (`WorkSessionManager::signIn`) dari proses PHP terpisah ke MySQL
 * sungguhan (ADR-0013 butir 18, G-315). Pola M109: penahan mengunci satu baris, anak dimulai satu per satu dan ditunggu BENAR-BENAR
 * tertahan (`INNODB_TRX`), lalu penahan commit. BATAS JUJUR: antrean kunci InnoDB tidak dijamin FIFO; hasil kedua urutan diterima
 * asal konsisten, dan ronde dijalankan 5x berturut-turut di CI/lokal. Token tidak pernah dikembalikan proses anak.
 * Mutasi pembukti merah M-P1: `signIn` ditambah mengunci PO (eksklusif) SESUDAH sesi. Merah PASTI datang dari (b): masuk menunggu PO milik
 * penahan yang baru commit sesudah `collectWorker($signIn)`, sehingga hasilnya 1205 dan `assertTrue(ok)` gagal; (a) hanya merah kebetulan
 * (lock-wait/deadlock bergantung urutan antrean).
 */
#[Group('mysql')]
class PortalSignInConcurrencyMySqlTest extends TestCase
{
    use BuildsConcurrencyWorld, RequiresMySqlTestDatabase, RunsConcurrentWorker, UsesPortalBrowser;

    private Partner $vendor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->vendor = Partner::factory()->create(['role' => Partner::ROLE_VENDOR, 'is_active' => true]);
    }

    private function issuedOrder(): PurchaseOrder
    {
        $base = $this->makeAsset();
        $asset = Asset::factory()->create([
            'tenant_id' => $this->sy->id,
            'master_category_id' => $base->master_category_id,
            'master_item_id' => $base->master_item_id,
            'location_id' => $base->location_id,
            'division_id' => $base->division_id,
            'master_status_id' => $base->master_status_id,
        ]);
        $draft = app(PurchaseOrderWriter::class)->create([
            'po_type' => 'rutin',
            'mitra_id' => $this->vendor->id,
            'subject' => 'Perihal uji PO',
            'items' => [['asset_id' => $asset->id, 'unit_price' => '1000.00', 'quantity' => 1]],
        ], null, $this->admin);

        return app(PurchaseOrderLifecycleProbe::class)->move($draft, PurchaseOrderStatus::Terbit, $this->admin);
    }

    private function openLink(PurchaseOrder $order): IssuedWorkSessionLink
    {
        return app(WorkSessionManager::class)->open($order, 'SPK/UJI', null, $this->admin, CarbonImmutable::now('UTC'));
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function signInJob(IssuedWorkSessionLink $link): array
    {
        return ['portal_sign_in', ['tenant_id' => $this->sy->id, 'token' => $link->reveal()]];
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function cancelJob(PurchaseOrder $order): array
    {
        $revision = (int) DB::table('purchase_orders')->where('id', $order->id)->value('revision');

        return ['po_cancel', ['tenant_id' => $this->sy->id, 'po_id' => $order->id, 'user_id' => $this->admin->id, 'reason' => 'uji konkurensi', 'expected_revision' => $revision]];
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function closeJob(WorkSession $session): array
    {
        return ['work_session_close', ['tenant_id' => $this->sy->id, 'session_id' => $session->id, 'user_id' => $this->admin->id]];
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function reissueJob(WorkSession $session): array
    {
        return ['work_session_reissue', ['tenant_id' => $this->sy->id, 'session_id' => $session->id, 'user_id' => $this->admin->id]];
    }

    /**
     * @param  list<array<string, mixed>>  $results
     */
    private function assertNoDeadlock(array $results): void
    {
        foreach ($results as $result) {
            $this->assertNotSame('40001', $result['exception']['sql_state'] ?? null, 'Deadlock (1213) tidak boleh terjadi: '.json_encode($results));
            $this->assertTrue($result['ok'], json_encode($results));
        }
    }

    /**
     * Jika ada event `signed_in`, urutannya sebelum event `closed` (id UUID7 menaik menurut waktu dan created_at tidak turun).
     */
    private function assertSignInBeforeClose(string $sessionId): void
    {
        $events = DB::table('work_session_events')->where('work_session_id', $sessionId)->whereIn('type', ['signed_in', 'closed'])->get();
        $signed = $events->firstWhere('type', 'signed_in');
        $closed = $events->firstWhere('type', 'closed');

        // Hanya created_at (id UUID7 lintas proses bisa goyah pada milidetik yang sama).
        if ($signed !== null && $closed !== null) {
            $this->assertLessThanOrEqual((string) $closed->created_at, (string) $signed->created_at);
        }
    }

    /**
     * M-P1 (a). Penahan memegang kunci baris SESI; Batal PO tertahan di sesi, lalu masuk tertahan di sesi. Tanpa 1213; sesi
     * tertutup `po_dibatalkan`; bila ada `signed_in` urutannya sebelum `closed`.
     * M-P1 (b). Penahan memegang kunci baris PO; Batal tertahan di PO sedangkan masuk (tanpa kunci PO) lolos.
     */
    public function test_m_p1_sign_in_against_cancel_in_both_lock_positions(): void
    {
        foreach ([['cancel', 'sign'], ['sign', 'cancel']] as $round => $queue) {
            $order = $this->issuedOrder();
            $link = $this->openLink($order);
            $session = $link->session;

            $results = $this->raceBehindRowLock('work_sessions', $session->id, array_map(fn (string $kind): array => $kind === 'cancel' ? $this->cancelJob($order) : $this->signInJob($link), $queue));

            $this->assertNoDeadlock($results);
            $this->assertSame('dibatalkan', DB::table('purchase_orders')->where('id', $order->id)->value('status'), "Ronde {$round}");
            $this->assertSame('po_dibatalkan', DB::table('work_sessions')->where('id', $session->id)->value('closed_reason'));
            $this->assertSignInBeforeClose($session->id);
        }

        // (b) kunci PO dipegang penahan.
        $order = $this->issuedOrder();
        $link = $this->openLink($order);
        $holder = $this->extraConnection('mysql_holder');
        $holder->beginTransaction();
        $holder->table('purchase_orders')->where('id', $order->id)->lockForUpdate()->get();

        try {
            $cancel = $this->startWorker(...$this->cancelJob($order));
            $this->waitUntilBlocked(1);
            $signIn = $this->startWorker(...$this->signInJob($link));
            $signInResult = $this->collectWorker($signIn);
        } finally {
            $holder->commit();
        }

        $cancelResult = $this->collectWorker($cancel);

        $this->assertNoDeadlock([$signInResult, $cancelResult]);
        $this->assertTrue($signInResult['data']['signed_in'], 'Masuk tidak mengunci PO, jadi lolos selagi Batal tertahan.');
        $this->assertSame('po_dibatalkan', DB::table('work_sessions')->where('id', $link->session->id)->value('closed_reason'));
        $this->assertSignInBeforeClose($link->session->id);
    }

    /**
     * M-P2. Masuk lawan Tutup petugas, kedua urutan antre: tanpa 1213; sesi tertutup `petugas` tepat satu event `closed`;
     * `signed_in` (bila ada) sebelum `closed`; bila Tutup lebih dulu, masuk dijawab varian ditutup petugas tanpa event.
     */
    public function test_m_p2_sign_in_against_close_in_both_queue_orders(): void
    {
        foreach ([['close', 'sign'], ['sign', 'close']] as $round => $queue) {
            $order = $this->issuedOrder();
            $link = $this->openLink($order);
            $jobs = array_map(fn (string $kind): array => $kind === 'close' ? $this->closeJob($link->session) : $this->signInJob($link), $queue);

            $results = $this->raceBehindRowLock('work_sessions', $link->session->id, $jobs);

            $this->assertNoDeadlock($results);
            $this->assertSame('petugas', DB::table('work_sessions')->where('id', $link->session->id)->value('closed_reason'), "Ronde {$round}");
            $this->assertSame(1, DB::table('work_session_events')->where('work_session_id', $link->session->id)->where('type', 'closed')->count());
            $this->assertSignInBeforeClose($link->session->id);

            $signIndex = array_search('sign', $queue, true);
            $signResult = $results[$signIndex]['data'];
            $signedEvents = DB::table('work_session_events')->where('work_session_id', $link->session->id)->where('type', 'signed_in')->count();
            $this->assertSame($signResult['signed_in'] ? 1 : 0, $signedEvents, 'Event signed_in hanya bila masuk berhasil.');

            if (! $signResult['signed_in']) {
                $this->assertSame('ditutup-petugas', $signResult['variant']);
            }
        }
    }

    /**
     * M-P3. Masuk dengan token LAMA lawan Terbitkan Ulang: bila Terbitkan Ulang lebih dulu, masuk dijawab `tidak-berlaku` tanpa
     * event; bila masuk lebih dulu, tepat satu event `signed_in`.
     */
    public function test_m_p3_sign_in_with_the_old_token_against_reissue(): void
    {
        foreach ([['reissue', 'sign'], ['sign', 'reissue']] as $round => $queue) {
            $order = $this->issuedOrder();
            $link = $this->openLink($order);
            $jobs = array_map(fn (string $kind): array => $kind === 'reissue' ? $this->reissueJob($link->session) : $this->signInJob($link), $queue);

            $results = $this->raceBehindRowLock('work_sessions', $link->session->id, $jobs);

            $this->assertNoDeadlock($results);
            $signResult = $results[array_search('sign', $queue, true)]['data'];
            $events = DB::table('work_session_events')->where('work_session_id', $link->session->id)->where('type', 'signed_in')->count();

            if ($queue[0] === 'reissue') {
                $this->assertFalse($signResult['signed_in'], "Ronde {$round}: token lama sesudah Terbitkan Ulang.");
                $this->assertSame('tidak-berlaku', $signResult['variant']);
                $this->assertSame(0, $events);
            } else {
                $this->assertTrue($signResult['signed_in']);
                $this->assertSame(1, $events);
            }
        }
    }

    /**
     * M-P4. Penutupan otomatis selesai (ter-commit, terlihat dari koneksi lain) SEBELUM middleware melanjutkan, dan handler
     * berjalan di luar transaksi (`DB::transactionLevel() === 0`).
     */
    public function test_m_p4_the_automatic_close_is_committed_before_the_handler_and_nothing_wraps_the_request(): void
    {
        config(['app.debug' => false]);
        // Job CI `concurrency (MySQL)` tidak membangun aset (tanpa public/build/manifest.json), sedangkan permintaan
        // terakhir merender halaman H07. Yang diuji di sini urutan transaksi, bukan aset.
        $this->withoutVite();
        $this->registerValidatedProbeRoutes();

        // Sesi sah: handler berjalan di luar transaksi.
        $order = $this->issuedOrder();
        $link = $this->openLink($order);
        $this->browsePost('/portal/masuk', ['token' => $link->reveal()])->assertRedirect(url('/portal'));
        $guarded = $this->browseGet('/portal/_t/guarded');
        $this->assertSame(200, $guarded->getStatusCode());
        $this->assertSame(0, $guarded->json('level'));

        app(TenantContext::class)->set($this->sy, remember: false); // middleware portal melepas konteks
        // Sesi lewat batas: saat penutup otomatis selesai, koneksi LAIN sudah melihat baris `otomatis`.
        $expiredOrder = $this->issuedOrder();
        $expiredLink = $this->openLink($expiredOrder);
        $this->browsePost('/portal/masuk', ['token' => $expiredLink->reveal()], [], ['REMOTE_ADDR' => '10.50.0.2'])->assertRedirect(url('/portal'));
        $created = CarbonImmutable::now('UTC')->subDays(61);
        DB::table('work_sessions')->where('id', $expiredLink->session->id)->update(['created_at' => $created]);

        $seen = [];
        $extra = $this->extraConnection('mysql_holder');
        $observer = new class($extra, $expiredLink->session->id, $seen) extends WorkSessionManager
        {
            /** @param  array<int, mixed>  $seen */
            public function __construct(private $extra, private string $id, public array &$seen) {}

            public function closeIfExpired(WorkSession $session, CarbonInterface $now): bool
            {
                $written = parent::closeIfExpired($session, $now);
                $this->seen[] = [
                    'level' => DB::transactionLevel(),
                    'other_connection' => $this->extra->table('work_sessions')->where('id', $this->id)->value('closed_reason'),
                    'written' => $written,
                ];

                return $written;
            }
        };
        $this->app->instance(WorkSessionManager::class, $observer);

        $response = $this->browseGet('/portal/_t/guarded');

        $this->assertSame(403, $response->getStatusCode());
        $this->assertCount(1, $seen);
        $this->assertSame(0, $seen[0]['level']);
        $this->assertTrue($seen[0]['written']);
        $this->assertSame('otomatis', $seen[0]['other_connection'], 'Penutupan otomatis harus sudah ter-commit.');
    }
}
