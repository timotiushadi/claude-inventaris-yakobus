<?php

namespace Tests\Feature\VendorProposals;

use App\Enums\PurchaseOrderStatus;
use App\Models\Asset;
use App\Models\MasterStatus;
use App\Models\Partner;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\User;
use App\Models\UserTenantRole;
use App\Models\VendorStatusProposal;
use App\Models\WorkSession;
use App\Support\PurchaseOrders\PurchaseOrderWriter;
use App\Support\Tenancy\TenantContext;
use App\Support\VendorWork\VendorPhotoFiles;
use App\Support\VendorWork\VendorWorkRecorder;
use App\Support\WorkSessions\WorkSessionManager;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Monolog\Handler\TestHandler;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\BuildsConcurrencyWorld;
use Tests\Concerns\CapturesLogRecords;
use Tests\Concerns\RequiresMySqlTestDatabase;
use Tests\Concerns\UsesPortalBrowser;
use Tests\Support\PurchaseOrderLifecycleProbe;
use Tests\TestCase;

/**
 * Checkpoint 6.9b-2, M139, M140, M148 -- usulan dan keputusan lewat HTTP ke MySQL sungguhan ketika baris yang dibutuhkan sedang
 * dikunci koneksi lain (pola `PortalWorkMySqlTest`, M128). Permintaan HTTP berjalan di proses test (koneksi bawaan,
 * `innodb_lock_wait_timeout` = 1 detik, TANPA transaksi pembungkus: data ter-commit), koneksi `holder` memegang `FOR UPDATE`.
 * Yang dibuktikan: batas tunggu kunci (1205) dijawab "coba lagi" (bukan 500) dan SEMUA tulisan digulung; sesudah kunci dilepas,
 * permintaan yang sama berhasil. Hasil yang dinilai adalah hasil SAH, bukan urutan antrean InnoDB.
 *
 *  - M139: POST usulan Portal tertahan kunci baris ASET: 409 `concurrency_retry` lewat `PortalWriteResponder`;
 *  - M140: POST Setujui petugas tertahan kunci baris ASET: 303 + toast `error` `concurrency_retry` lewat `ConcurrencyFailure::attempt`;
 *  - M148: POST Setujui tertahan kunci baris `master_statuses` TUJUAN (kunci bersama dari kunci asing riwayat; 1205 terjadi di
 *    savepoint `change()`, pola M137b): semuanya digulung.
 * Mutasi pembukti merah: M139 `propose()` tanpa `PortalWriteResponder` (500); M140/M148 tanpa `ConcurrencyFailure::attempt` (500).
 * Dijalankan 5x berturut-turut.
 *
 * ISI LOG (apa adanya, bukan klaim kebersihan): `ConcurrencyFailure::attempt` mencatat `getMessage()` QueryException, yang memuat
 * SQL dengan binding. Pada M148 pernyataan yang kena batas tunggu adalah INSERT riwayat status, jadi catatan keputusan petugas
 * IKUT di pesan WARNING; pembersihannya keputusan pemilik (belum diubah).
 */
#[Group('mysql')]
class StatusProposalHttpMySqlTest extends TestCase
{
    use BuildsConcurrencyWorld, CapturesLogRecords, RequiresMySqlTestDatabase, UsesPortalBrowser;

    private const OFFICER_NOTE = 'CATATAN-PETUGAS-LOG-UJI';

    private const VENDOR_NOTE = 'CATATAN-VENDOR-LOG-UJI';

    private Partner $vendor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        config(['app.debug' => false]);
        $this->vendor = Partner::factory()->create(['role' => Partner::ROLE_VENDOR, 'is_active' => true]);
        Storage::fake(VendorPhotoFiles::disk());
    }

    protected function tearDown(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement('SET SESSION innodb_lock_wait_timeout = 50');
            DB::purge('holder');
        }

        parent::tearDown();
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

    /**
     * PO Terbit sungguhan berisi satu aset, satu sesi terbuka, aset dimulai; opsional sudah diusulkan ke `$target`.
     *
     * @return array{order: PurchaseOrder, asset: Asset, session: WorkSession, token: string, proposal: VendorStatusProposal|null}
     */
    private function world(?MasterStatus $target = null): array
    {
        app(TenantContext::class)->set($this->sy, remember: false);
        $asset = $this->makeAsset();
        $draft = app(PurchaseOrderWriter::class)->create([
            'po_type' => 'rutin',
            'mitra_id' => $this->vendor->id,
            'subject' => 'Perihal uji PO',
            'items' => [['asset_id' => $asset->id, 'unit_price' => '1000.00', 'quantity' => 1]],
        ], null, $this->admin);
        $order = app(PurchaseOrderLifecycleProbe::class)->move($draft, PurchaseOrderStatus::Terbit, $this->admin);
        $link = app(WorkSessionManager::class)->open($order, 'SPK/UJI', null, $this->admin, CarbonImmutable::now('UTC'));
        $session = $link->session;
        $hash = (string) DB::table('work_sessions')->where('id', $session->id)->value('token_hash');
        app(VendorWorkRecorder::class)->start($session->id, $hash, $asset->asset_number, CarbonImmutable::now('UTC'));
        $proposal = $target === null
            ? null
            : app(VendorWorkRecorder::class)->propose($session->id, $hash, $asset->asset_number, ['status_id' => $target->id, 'note' => self::VENDOR_NOTE], CarbonImmutable::now('UTC'));

        return ['order' => $order, 'asset' => $asset, 'session' => $session, 'token' => $link->reveal(), 'proposal' => $proposal];
    }

    private function signIn(string $token): void
    {
        $this->resetBrowser();
        $this->browsePost('/portal/masuk', ['token' => $token])->assertRedirect();
        $this->browseGet('/portal')->assertOk();
    }

    /**
     * Koneksi kedua memegang kunci eksklusif satu baris; permintaan HTTP di koneksi bawaan menunggu 1 detik lalu gagal 1205.
     */
    private function hold(string $table, string $id): void
    {
        config(['database.connections.holder' => config('database.connections.'.config('database.default'))]);
        $holder = DB::connection('holder');
        $holder->beginTransaction();
        $holder->select("select id from {$table} where id = ? for update", [$id]);
        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');
    }

    private function release(): void
    {
        DB::connection('holder')->rollBack();
        DB::purge('holder');
        DB::statement('SET SESSION innodb_lock_wait_timeout = 50');
    }

    /**
     * @return array<string, int>
     */
    private function counts(): array
    {
        return [
            'proposals' => DB::table('vendor_status_proposals')->count(),
            'pending' => DB::table('vendor_status_proposals')->where('decision', 'menunggu')->count(),
            'slots' => DB::table('vendor_status_proposals')->whereNotNull('pending_asset_id')->count(),
            'histories' => DB::table('asset_status_histories')->count(),
            'follow_ups' => DB::table('follow_up_items')->count(),
        ];
    }

    /**
     * @return list<object>
     */
    private function warnings(TestHandler $handler): array
    {
        return array_values(array_filter($handler->getRecords(), fn ($r): bool => $r->level->name === 'Warning'));
    }

    public function test_m139_a_portal_proposal_blocked_by_an_asset_lock_is_409_not_500(): void
    {
        $w = $this->world();
        $this->signIn($w['token']);
        $handler = $this->captureLogRecords();
        $this->assertSame(0, DB::transactionLevel(), 'Tidak ada transaksi pembungkus.');
        $target = $this->statusOf('RUSAK_BERAT');
        $path = "/portal/aset/{$w['asset']->asset_number}/usulan";

        $this->hold('assets', $w['asset']->id);

        try {
            $response = $this->browseJson('POST', $path, ['status_id' => $target->id, 'note' => self::VENDOR_NOTE]);
        } finally {
            $this->release();
        }

        $this->assertSame(409, $response->getStatusCode(), (string) $response->getContent());
        $this->assertSame(['reason' => 'concurrency_retry'], $response->json());
        $this->assertSame(0, DB::table('vendor_status_proposals')->count(), 'Nol usulan.');
        $warnings = $this->warnings($handler);
        $this->assertCount(1, $warnings);
        $this->assertEqualsCanonicalizing(['action', 'work_session_id', 'purchase_order_id', 'exception', 'message'], array_keys($warnings[0]->context));
        // Pernyataan yang kena batas tunggu di sini adalah kunci aset (bukan INSERT usulan), jadi catatan vendor tidak ikut di pesan.
        $this->assertStringContainsString('Lock wait timeout', (string) $warnings[0]->context['message']);
        $this->assertStringNotContainsString(self::VENDOR_NOTE, (string) $warnings[0]->context['message']);

        // Kontrol positif: sesudah kunci dilepas, permintaan yang sama berhasil.
        $retry = $this->browseJson('POST', $path, ['status_id' => $target->id, 'note' => self::VENDOR_NOTE]);
        $this->assertSame(201, $retry->getStatusCode(), (string) $retry->getContent());
        $this->assertSame(1, DB::table('vendor_status_proposals')->where('decision', 'menunggu')->count());
    }

    public function test_m140_an_officer_approval_blocked_by_an_asset_lock_is_a_retry_toast_and_changes_nothing(): void
    {
        $w = $this->world($this->statusOf('RUSAK_BERAT'));
        $proposal = $w['proposal'];
        $officer = $this->officer();
        $handler = $this->captureLogRecords();
        $before = $this->counts();
        $assetStatus = DB::table('assets')->where('id', $w['asset']->id)->value('master_status_id');
        $url = route('purchase-orders.status-proposals.approve', [$w['order'], $proposal]);
        $this->assertSame(0, DB::transactionLevel());

        $this->hold('assets', $w['asset']->id);

        try {
            $response = $this->actingAs($officer)->withSession([TenantContext::SESSION_KEY => $this->sy->id])
                ->from(route('purchase-orders.show', $w['order']))->post($url, ['note' => self::OFFICER_NOTE]);
        } finally {
            $this->release();
        }

        $response->assertStatus(303)
            ->assertSessionHas('inertia.flash_data.toast.type', 'error')
            ->assertSessionHas('inertia.flash_data.toast.message', __('ui.status_proposal.flash.concurrency_retry'));
        $this->assertSame($before, $this->counts(), 'Nol riwayat, usulan menunggu, slot terisi, nol Tindak Lanjut.');
        $this->assertSame($assetStatus, DB::table('assets')->where('id', $w['asset']->id)->value('master_status_id'));
        $warnings = $this->warnings($handler);
        $this->assertCount(1, $warnings);
        $this->assertEqualsCanonicalizing(['action', 'purchase_order_id', 'status_proposal_id', 'user_id', 'exception', 'message'], array_keys($warnings[0]->context));
        $this->assertStringNotContainsString(self::OFFICER_NOTE, (string) $warnings[0]->context['message'], 'Pernyataan yang kena batas tunggu adalah kunci aset (tanpa catatan).');

        // Kontrol positif.
        $retry = $this->actingAs($officer)->withSession([TenantContext::SESSION_KEY => $this->sy->id])->post($url, ['note' => self::OFFICER_NOTE]);
        $retry->assertStatus(303)->assertSessionHas('inertia.flash_data.toast.type', 'success');
        $this->assertSame('disetujui', DB::table('vendor_status_proposals')->where('id', $proposal->id)->value('decision'));
    }

    public function test_m148_an_officer_approval_blocked_by_the_target_status_row_rolls_everything_back(): void
    {
        $custom = MasterStatus::factory()->create(['name' => 'Status Uji M148']);
        $w = $this->world($custom);
        $proposal = $w['proposal'];
        $officer = $this->officer();
        $handler = $this->captureLogRecords();
        $before = $this->counts();
        $assetStatus = DB::table('assets')->where('id', $w['asset']->id)->value('master_status_id');
        $url = route('purchase-orders.status-proposals.approve', [$w['order'], $proposal]);

        $this->hold('master_statuses', $custom->id);

        try {
            $response = $this->actingAs($officer)->withSession([TenantContext::SESSION_KEY => $this->sy->id])
                ->from(route('purchase-orders.show', $w['order']))->post($url, ['note' => self::OFFICER_NOTE]);
        } finally {
            $this->release();
        }

        $response->assertStatus(303)
            ->assertSessionHas('inertia.flash_data.toast.type', 'error')
            ->assertSessionHas('inertia.flash_data.toast.message', __('ui.status_proposal.flash.concurrency_retry'));
        $this->assertSame($before, $this->counts(), 'Status, riwayat, usulan, dan Tindak Lanjut tidak berubah (savepoint dan transaksi luar digulung).');
        $this->assertSame($assetStatus, DB::table('assets')->where('id', $w['asset']->id)->value('master_status_id'));
        $row = DB::table('vendor_status_proposals')->where('id', $proposal->id)->first();
        $this->assertSame('menunggu', $row->decision);
        $this->assertSame($w['asset']->id, $row->pending_asset_id, 'Slot tetap terisi.');
        $warnings = $this->warnings($handler);
        $this->assertCount(1, $warnings);
        $this->assertEqualsCanonicalizing(['action', 'purchase_order_id', 'status_proposal_id', 'user_id', 'exception', 'message'], array_keys($warnings[0]->context));
        $this->assertStringContainsString('Lock wait timeout', (string) $warnings[0]->context['message']);
        // APA ADANYA (dicatat, bukan dibenarkan): pernyataan yang kena batas tunggu adalah INSERT riwayat status, dan pesan QueryException memuat SQL
        // dengan binding, jadi catatan keputusan petugas IKUT tercatat di WARNING. Pembersihan log = keputusan pemilik (belum diubah).
        $this->assertStringContainsString(self::OFFICER_NOTE, (string) $warnings[0]->context['message']);

        // Kontrol positif: sesudah penahan lepas, Setujui yang sama berhasil.
        $retry = $this->actingAs($officer)->withSession([TenantContext::SESSION_KEY => $this->sy->id])->post($url, ['note' => self::OFFICER_NOTE]);
        $retry->assertStatus(303)->assertSessionHas('inertia.flash_data.toast.type', 'success');
        $this->assertSame('disetujui', DB::table('vendor_status_proposals')->where('id', $proposal->id)->value('decision'));
        $this->assertSame($custom->id, DB::table('assets')->where('id', $w['asset']->id)->value('master_status_id'));
        $this->assertSame(1, DB::table('asset_status_histories')->where('source_type', 'vendor_proposal')->count());
    }
}
