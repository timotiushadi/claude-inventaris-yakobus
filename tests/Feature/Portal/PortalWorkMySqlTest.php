<?php

namespace Tests\Feature\Portal;

use App\Enums\PurchaseOrderStatus;
use App\Models\Asset;
use App\Models\Partner;
use App\Models\PurchaseOrder;
use App\Support\PurchaseOrders\PurchaseOrderWriter;
use App\Support\Tenancy\TenantContext;
use App\Support\VendorWork\VendorPhotoFiles;
use App\Support\VendorWork\VendorWorkRecorder;
use App\Support\WorkSessions\IssuedWorkSessionLink;
use App\Support\WorkSessions\WorkSessionManager;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\BuildsConcurrencyWorld;
use Tests\Concerns\CapturesLogRecords;
use Tests\Concerns\RequiresMySqlTestDatabase;
use Tests\Concerns\UsesPortalBrowser;
use Tests\Support\PurchaseOrderLifecycleProbe;
use Tests\TestCase;

/**
 * Checkpoint 6.8b, M128 dan M129 -- tulisan Portal lewat HTTP ke MySQL sungguhan ketika baris aset sedang dikunci koneksi lain.
 * Permintaan HTTP berjalan di proses test (koneksi bawaan, `innodb_lock_wait_timeout` = 1 detik, TANPA transaksi pembungkus dari
 * trait: data ter-commit), koneksi `holder` memegang `FOR UPDATE` pada aset. Hasil yang dibuktikan: batas tunggu kunci (1205) dijawab
 * 409 `concurrency_retry` oleh `PortalWriteResponder` (bukan 500), tanpa baris tertulis, tanpa berkas yatim, PO tetap Terbit.
 * Mutasi pembukti merah: M128 responder tanpa `ConcurrencyFailure::attempt` (500); M129 buang penghapusan berkas di
 * `VendorWorkRecorder::addPhoto` (1 berkas yatim). Dijalankan 5x berturut-turut.
 */
#[Group('mysql')]
class PortalWorkMySqlTest extends TestCase
{
    use BuildsConcurrencyWorld, CapturesLogRecords, RequiresMySqlTestDatabase, UsesPortalBrowser;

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
        // Dilewati (skip) di SQLite: tearDown tetap berjalan, jadi perintah MySQL hanya untuk koneksi MySQL.
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement('SET SESSION innodb_lock_wait_timeout = 50');
            DB::purge('holder');
        }

        parent::tearDown();
    }

    /**
     * @return array{order: PurchaseOrder, asset: Asset, link: IssuedWorkSessionLink}
     */
    private function world(): array
    {
        $asset = $this->makeAsset();
        $draft = app(PurchaseOrderWriter::class)->create([
            'po_type' => 'rutin',
            'mitra_id' => $this->vendor->id,
            'subject' => 'Perihal uji PO',
            'items' => [['asset_id' => $asset->id, 'unit_price' => '1000.00', 'quantity' => 1]],
        ], null, $this->admin);
        $order = app(PurchaseOrderLifecycleProbe::class)->move($draft, PurchaseOrderStatus::Terbit, $this->admin);
        $link = app(WorkSessionManager::class)->open($order, 'SPK/UJI', null, $this->admin, CarbonImmutable::now('UTC'));

        return ['order' => $order, 'asset' => $asset, 'link' => $link];
    }

    private function freshJpeg(): UploadedFile
    {
        $image = imagecreatetruecolor(40, 20);
        ob_start();
        imagejpeg($image);

        return UploadedFile::fake()->createWithContent('foto.jpg', (string) ob_get_clean());
    }

    private function signIn(string $token): void
    {
        $this->resetBrowser();
        $this->browsePost('/portal/masuk', ['token' => $token])->assertRedirect();
        $this->browseGet('/portal')->assertOk();
    }

    /**
     * Koneksi kedua memegang kunci eksklusif baris aset; permintaan HTTP di koneksi bawaan menunggu 1 detik lalu gagal 1205.
     */
    private function holdAsset(Asset $asset): void
    {
        config(['database.connections.holder' => config('database.connections.'.config('database.default'))]);
        $holder = DB::connection('holder');
        $holder->beginTransaction();
        $holder->select('select id from assets where id = ? for update', [$asset->id]);
        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');
    }

    private function releaseAsset(): void
    {
        DB::connection('holder')->rollBack();
        DB::purge('holder');
        DB::statement('SET SESSION innodb_lock_wait_timeout = 50');
    }

    /**
     * M128. Mulai tertahan kunci aset: 409 `concurrency_retry`, nol baris kerja, PO tetap Terbit, `first_work_at` kosong, log WARNING.
     */
    public function test_m128_a_start_blocked_by_an_asset_lock_is_409_not_500(): void
    {
        $w = $this->world();
        $this->signIn($w['link']->reveal());
        $handler = $this->captureLogRecords();
        $this->assertSame(0, DB::transactionLevel(), 'Tidak ada transaksi pembungkus.');

        $this->holdAsset($w['asset']);

        try {
            $response = $this->browseJson('POST', "/portal/aset/{$w['asset']->asset_number}/mulai");
        } finally {
            $this->releaseAsset();
        }

        $this->assertSame(409, $response->getStatusCode(), (string) $response->getContent());
        $this->assertSame(['reason' => 'concurrency_retry'], $response->json());
        $this->assertSame(0, DB::table('vendor_work_items')->count());
        $this->assertSame('terbit', DB::table('purchase_orders')->where('id', $w['order']->id)->value('status'));
        $this->assertNull(DB::table('work_sessions')->where('id', $w['link']->session->id)->value('first_work_at'));
        $this->assertCount(1, array_filter($handler->getRecords(), fn ($r): bool => $r->level->name === 'Warning'));

        // Kontrol positif: sesudah kunci dilepas, permintaan yang sama berhasil.
        $this->assertSame(200, $this->browseJson('POST', "/portal/aset/{$w['asset']->asset_number}/mulai")->getStatusCode());
        $this->assertSame(1, DB::table('vendor_work_items')->count());
    }

    /**
     * M129. Foto tertahan kunci aset: 409, nol baris foto, nol berkas di disk (berkas yang sudah disimpan dibuang).
     */
    public function test_m129_a_photo_blocked_by_an_asset_lock_is_409_and_leaves_no_file(): void
    {
        $w = $this->world();
        $hash = (string) DB::table('work_sessions')->where('id', $w['link']->session->id)->value('token_hash');
        app(VendorWorkRecorder::class)->start($w['link']->session->id, $hash, $w['asset']->asset_number, CarbonImmutable::now('UTC'));
        app(TenantContext::class)->forget(remember: false);
        $this->signIn($w['link']->reveal());
        $this->assertSame(0, DB::transactionLevel());

        $upload = $this->freshJpeg();

        $this->holdAsset($w['asset']);

        try {
            $response = $this->browseUpload("/portal/aset/{$w['asset']->asset_number}/foto", ['kind' => 'before'], ['photo' => $upload]);
        } finally {
            $this->releaseAsset();
        }

        $this->assertSame(409, $response->getStatusCode(), (string) $response->getContent());
        $this->assertSame(['reason' => 'concurrency_retry'], $response->json());
        $this->assertSame(0, DB::table('vendor_work_photos')->count());
        $this->assertCount(0, Storage::disk(VendorPhotoFiles::disk())->allFiles(), 'Tidak ada berkas yatim.');

        // Kontrol positif: sesudah kunci dilepas, unggahan yang sama berhasil (201) dan tersimpan.
        $retry = $this->browseUpload("/portal/aset/{$w['asset']->asset_number}/foto", ['kind' => 'before'], ['photo' => $this->freshJpeg()]);
        $this->assertSame(201, $retry->getStatusCode());
        $this->assertSame(1, DB::table('vendor_work_photos')->count());
        $this->assertCount(1, Storage::disk(VendorPhotoFiles::disk())->allFiles());
    }
}
