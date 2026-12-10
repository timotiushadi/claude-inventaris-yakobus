<?php

namespace App\Support\PurchaseOrders;

use App\Support\Files\PrivateDiskRule;
use App\Support\Maintenance\MaintenancePhotoFiles;
use App\Support\PurchaseOrders\Payments\PurchaseOrderPaymentRecorder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use LogicException;
use RuntimeException;

/**
 * Berkas PO (checkpoint 6.5a, 6.6a). Sepola {@see MaintenancePhotoFiles}: disk PRIVAT, kepemilikan tenant terbaca
 * dari jalur.
 *  - Penawaran final Draft PO Insidental (K-5 a): `purchase-orders/{tenant_id}/{uuid}-offer.{ext}`. Disimpan
 *    SEBELUM transaksi dan dibuang bila transaksi gagal ({@see PurchaseOrderWriter}); berkas lama dibuang SESUDAH
 *    commit bila diganti.
 *  - Scan PO bertanda tangan (6.6a, DA-2, ST-P5): `purchase-orders/{tenant_id}/{po_id}-{uuid7}-signed.{ext}`
 *    sehingga tenant DAN PO terbaca dari jalur; akhiran uuid mencegah dua pengunggah saling menimpa. Disimpan
 *    sebelum transaksi Terbit dan dibuang bila Terbit gagal ({@see PurchaseOrderLifecycle::issueWithUpload()});
 *    tidak pernah diganti sesudah Terbit (Q4).
 *
 * Nama disk dibaca HANYA dari `config('inventory.purchase_order_disk')` ({@see self::disk()}), dan disk publik
 * ditolak keras (DA-8). Tidak pernah URL publik maupun `temporaryUrl`; penyajian lewat controller dengan
 * pemeriksaan tenant (6.6a commit 3).
 */
class PurchaseOrderFiles
{
    /**
     * Satu-satunya tempat nama disk dibaca. Disk publik (bernama `public` atau berkunci `visibility = public`)
     * ditolak: berkas PO memuat data Mitra dan harga, dan akses langsung `/storage/...` tidak boleh mungkin (DA-8).
     *
     * @throws LogicException bila konfigurasi menunjuk disk publik
     */
    public static function disk(): string
    {
        $disk = (string) config('inventory.purchase_order_disk');

        if (PrivateDiskRule::declaredPublic($disk, config("filesystems.disks.{$disk}.visibility"))) {
            throw new LogicException("Disk [{$disk}] bersifat publik; berkas Purchase Order wajib di disk privat (DA-8).");
        }

        return $disk;
    }

    /**
     * Aturan validasi unggahan penawaran untuk FormRequest (tanpa `required`; pemanggil menambahkannya).
     *
     * @return list<string>
     */
    public static function uploadRules(): array
    {
        return [
            'file',
            'mimes:'.implode(',', self::extensions()),
            'max:'.(int) config('inventory.purchase_order_offer.max_kb'),
        ];
    }

    /**
     * @return list<string>
     */
    public static function extensions(): array
    {
        return array_values((array) config('inventory.purchase_order_offer.extensions'));
    }

    /**
     * Aturan validasi unggahan scan ber-TTD untuk FormRequest (tanpa `required`; pemanggil menambahkannya).
     *
     * @return list<string>
     */
    public static function signedUploadRules(): array
    {
        return [
            'file',
            'mimes:'.implode(',', self::signedExtensions()),
            'max:'.(int) config('inventory.purchase_order_signed.max_kb'),
        ];
    }

    /**
     * @return list<string>
     */
    public static function signedExtensions(): array
    {
        return array_values((array) config('inventory.purchase_order_signed.extensions'));
    }

    /**
     * Simpan scan ber-TTD: `purchase-orders/{tenant_id}/{po_id}-{uuid7}-signed.{ext}`. Disimpan SEBELUM transaksi;
     * pemanggil membuangnya bila Terbit gagal. Tanpa transaksi ini berkas yatim tidak punya penunjuk (diterima, R4).
     */
    public function storeSigned(UploadedFile $file, string $tenantId, string $orderId): string
    {
        $extension = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'bin');

        $path = $file->storeAs("purchase-orders/{$tenantId}", $orderId.'-'.Str::uuid7().'-signed.'.$extension, self::disk());

        if ($path === false || $path === '') {
            throw new RuntimeException('Berkas PO bertanda tangan gagal disimpan ke disk ['.self::disk().'].');
        }

        return $path;
    }

    /**
     * Apakah jalur ini berbentuk jalur scan ber-TTD milik PO itu: `purchase-orders/{tenant_id}/{po_id}-{uuid}-signed.{ext}`
     * (tenant DAN PO terbaca dari jalur) dengan ekstensi yang diizinkan. Tidak memeriksa keberadaan berkas
     * ({@see self::exists()}); jalur penawaran, tenant atau PO lain, dan `../` ditolak.
     */
    public static function belongsToOrder(mixed $path, string $tenantId, string $orderId): bool
    {
        return self::belongsToOrderKind($path, $tenantId, $orderId, 'signed');
    }

    /**
     * Seperti {@see self::belongsToOrder()} tetapi menurut JENIS berkas (6.11a): `signed` = scan PO ber-TTD
     * (`purchase-orders/{tenant}/{po}-{uuid}-signed.{ext}`), `confirmation` = scan Draft Konfirmasi ber-TTD
     * (`purchase-orders/{tenant}/{po}/confirmation/{uuid}.{ext}`), `payment` = invoice pembayaran (6.11c,
     * `purchase-orders/{tenant}/{po}/payments/{uuid}.{ext}`). Ketiga bentuk tidak saling cocok, jadi berkas satu jenis tidak
     * dapat dipakai ulang sebagai jenis lain. Ekstensi = daftar scan ber-TTD (`inventory.purchase_order_signed.extensions`).
     *
     * @throws LogicException bila jenis tidak dikenal
     */
    public static function belongsToOrderKind(mixed $path, string $tenantId, string $orderId, string $kind): bool
    {
        $extensions = implode('|', array_map('preg_quote', self::signedExtensions()));
        $tenant = preg_quote($tenantId, '#');
        $order = preg_quote($orderId, '#');

        $pattern = match ($kind) {
            'signed' => '#^purchase-orders/'.$tenant.'/'.$order.'-[0-9a-f-]{36}-signed\.('.$extensions.')\z#i',
            'confirmation' => '#^purchase-orders/'.$tenant.'/'.$order.'/confirmation/[0-9a-f-]{36}\.('.$extensions.')\z#i',
            'payment' => '#^purchase-orders/'.$tenant.'/'.$order.'/payments/[0-9a-f-]{36}\.('.$extensions.')\z#i',
            default => throw new LogicException("Jenis berkas PO [{$kind}] tidak dikenal."),
        };

        return is_string($path) && preg_match($pattern, $path) === 1;
    }

    /**
     * Simpan scan Draft Konfirmasi ber-TTD (6.11a): `purchase-orders/{tenant_id}/{po_id}/confirmation/{uuid7}.{ext}`. Disimpan
     * SEBELUM transaksi Tutup; pemanggil ({@see PurchaseOrderLifecycle::closeWithUpload()}, SATU-SATUNYA, penjaga K27) membuangnya
     * bila Tutup gagal. Disk privat yang sama dengan berkas PO lain.
     */
    public function storeConfirmation(UploadedFile $file, string $tenantId, string $orderId): string
    {
        $extension = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'bin');

        $path = $file->storeAs("purchase-orders/{$tenantId}/{$orderId}/confirmation", Str::uuid7().'.'.$extension, self::disk());

        if ($path === false || $path === '') {
            throw new RuntimeException('Berkas Draft Konfirmasi PO gagal disimpan ke disk ['.self::disk().'].');
        }

        return $path;
    }

    /**
     * Aturan validasi unggahan invoice pembayaran untuk FormRequest (tanpa `required`; invoice opsional, DA-6.11c-5): memakai ulang
     * ekstensi dan batas ukuran scan ber-TTD (`inventory.purchase_order_signed.*`).
     *
     * @return list<string>
     */
    public static function invoiceUploadRules(): array
    {
        return self::signedUploadRules();
    }

    /**
     * Simpan invoice pembayaran (6.11c): `purchase-orders/{tenant_id}/{po_id}/payments/{uuid7}.{ext}`. Disimpan SEBELUM transaksi;
     * pemanggil ({@see PurchaseOrderPaymentRecorder::record()}, SATU-SATUNYA, penjaga K31) membuangnya bila pencatatan gagal.
     * Disk privat yang sama dengan berkas PO lain.
     */
    public function storePayment(UploadedFile $file, string $tenantId, string $orderId): string
    {
        $extension = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'bin');

        $path = $file->storeAs("purchase-orders/{$tenantId}/{$orderId}/payments", Str::uuid7().'.'.$extension, self::disk());

        if ($path === false || $path === '') {
            throw new RuntimeException('Invoice pembayaran PO gagal disimpan ke disk ['.self::disk().'].');
        }

        return $path;
    }

    public function store(UploadedFile $file, string $tenantId): string
    {
        // Ekstensi dari isi berkas lebih dulu (guessExtension), baru nama dari klien.
        $extension = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'bin');

        $path = $file->storeAs("purchase-orders/{$tenantId}", Str::uuid7().'-offer.'.$extension, self::disk());

        // Kegagalan tulis tidak boleh ditelan menjadi jalur kosong: penulis membuang berkas yang sudah tersimpan.
        if ($path === false || $path === '') {
            throw new RuntimeException('Berkas penawaran PO gagal disimpan ke disk ['.self::disk().'].');
        }

        return $path;
    }

    /**
     * Apakah jalur ini berbentuk jalur berkas penawaran milik tenant itu (kepemilikan terbaca dari jalur).
     */
    public static function belongsToTenant(mixed $path, string $tenantId): bool
    {
        return is_string($path)
            && preg_match(
                '#^purchase-orders/'.preg_quote($tenantId, '#').'/[0-9a-f-]{36}-offer\.('.implode('|', array_map('preg_quote', self::extensions())).')\z#i',
                $path,
            ) === 1;
    }

    public function exists(string $path): bool
    {
        return Storage::disk(self::disk())->exists($path);
    }

    public function delete(?string $path): void
    {
        if ($path !== null && $path !== '') {
            Storage::disk(self::disk())->delete($path);
        }
    }
}
