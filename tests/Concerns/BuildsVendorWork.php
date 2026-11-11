<?php

namespace Tests\Concerns;

use App\Enums\PurchaseOrderStatus;
use App\Enums\VendorWorkPhotoKind;
use App\Models\PurchaseOrder;
use App\Models\VendorWorkItem;
use App\Models\VendorWorkPhoto;
use App\Models\WorkSession;
use App\Support\VendorWork\VendorPhotoFiles;
use App\Support\VendorWork\VendorWorkRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Dunia uji pekerjaan vendor SQLite (checkpoint 6.8a): dunia Sesi Kerja ({@see BuildsWorkSessions}) ditambah PO aktif berisi
 * beberapa aset, sesi lewat PENULIS RESMI, dan pemanggil {@see VendorWorkRecorder}. Waktu dibekukan di 2026-10-15 03:00 UTC (10:00
 * WIB) oleh {@see BuildsPurchaseOrders::setUpPurchaseOrders()}. Bacaan hasil selalu dari database (`DB::table()`), bukan dari model
 * kembalian penulis.
 */
trait BuildsVendorWork
{
    use BuildsWorkSessions;

    protected function recorder(): VendorWorkRecorder
    {
        return app(VendorWorkRecorder::class);
    }

    /**
     * PO aktif sungguhan (klaim lengkap lewat inti Lifecycle) dengan `$count` aset, dan satu sesi terbuka yang dibuka lewat
     * penulis resmi.
     *
     * @return array{order: PurchaseOrder, session: WorkSession, assets: list<string>} nomor aset per baris PO, urutan pembuatan
     */
    protected function vendorWorld(int $count = 2, PurchaseOrderStatus $status = PurchaseOrderStatus::Terbit): array
    {
        $assets = [];

        for ($i = 0; $i < $count; $i++) {
            $assets[] = $this->poAsset();
        }

        $order = $this->makeActivePo($assets, $status);
        $session = $this->openSession($order)->session;

        return ['order' => $order, 'session' => $session, 'assets' => array_map(fn ($asset): string => $asset->asset_number, $assets)];
    }

    /**
     * Sidik token yang dibawa cookie portal (hash SHA-256, bukan teks token).
     */
    protected function hashOf(WorkSession $session): string
    {
        return (string) DB::table('work_sessions')->where('id', $session->id)->value('token_hash');
    }

    protected function startAsset(WorkSession $session, string $assetNumber, ?CarbonImmutable $now = null, ?VendorWorkRecorder $recorder = null): VendorWorkItem
    {
        return ($recorder ?? $this->recorder())->start($session->id, $this->hashOf($session), $assetNumber, $now ?? CarbonImmutable::now('UTC'));
    }

    protected function workItemRow(string $assetNumber): ?object
    {
        return DB::table('vendor_work_items')
            ->join('assets', 'assets.id', '=', 'vendor_work_items.asset_id')
            ->where('assets.asset_number', $assetNumber)
            ->select('vendor_work_items.*')
            ->first();
    }

    protected function orderRow(PurchaseOrder $order): object
    {
        return DB::table('purchase_orders')->where('id', $order->id)->first();
    }

    protected function sessionRow(WorkSession $session): object
    {
        return DB::table('work_sessions')->where('id', $session->id)->first();
    }

    /**
     * Disk foto vendor palsu (privat). Panggil di setUp test yang menyimpan foto.
     */
    protected function fakeVendorPhotoDisk(): void
    {
        Storage::fake(VendorPhotoFiles::disk());
    }

    /**
     * JPEG sungguhan kecil (GD) sebagai unggahan.
     */
    protected function jpegUpload(int $width = 40, int $height = 20): UploadedFile
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 200, 30, 30));
        ob_start();
        imagejpeg($image);
        $bytes = (string) ob_get_clean();

        return UploadedFile::fake()->createWithContent('foto.jpg', $bytes);
    }

    protected function addPhotoFor(WorkSession $session, string $assetNumber, VendorWorkPhotoKind $kind = VendorWorkPhotoKind::Before, ?CarbonImmutable $now = null, ?UploadedFile $file = null): VendorWorkPhoto
    {
        return $this->recorder()->addPhoto($session->id, $this->hashOf($session), $assetNumber, $kind, $file ?? $this->jpegUpload(), $now ?? CarbonImmutable::now('UTC'));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function finishAsset(WorkSession $session, string $assetNumber, array $data = [], ?CarbonImmutable $now = null): VendorWorkItem
    {
        return $this->recorder()->finish($session->id, $this->hashOf($session), $assetNumber, $data, $now ?? CarbonImmutable::now('UTC'));
    }

    /**
     * Mulai + foto sebelum + foto sesudah + Selesai lewat penulis resmi.
     *
     * @param  array<string, mixed>  $data
     */
    protected function completeAsset(WorkSession $session, string $assetNumber, array $data = []): VendorWorkItem
    {
        $this->startAsset($session, $assetNumber);
        $this->addPhotoFor($session, $assetNumber, VendorWorkPhotoKind::Before);
        $this->addPhotoFor($session, $assetNumber, VendorWorkPhotoKind::After);

        return $this->finishAsset($session, $assetNumber, $data);
    }

    /**
     * Mulai + foto sebelum + foto sesudah, belum Selesai.
     */
    protected function readyToFinish(WorkSession $session, string $assetNumber): void
    {
        $this->startAsset($session, $assetNumber);
        $this->addPhotoFor($session, $assetNumber, VendorWorkPhotoKind::Before);
        $this->addPhotoFor($session, $assetNumber, VendorWorkPhotoKind::After);
    }

    protected function photoCount(string $assetNumber, ?string $kind = null): int
    {
        $query = DB::table('vendor_work_photos')->join('vendor_work_items', 'vendor_work_items.id', '=', 'vendor_work_photos.vendor_work_item_id')
            ->join('assets', 'assets.id', '=', 'vendor_work_items.asset_id')->where('assets.asset_number', $assetNumber);

        return $kind === null ? $query->count() : $query->where('vendor_work_photos.kind', $kind)->count();
    }

    protected function storedPhotoFiles(): int
    {
        return count(Storage::disk(VendorPhotoFiles::disk())->allFiles());
    }
}
