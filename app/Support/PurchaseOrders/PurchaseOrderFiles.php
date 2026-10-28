<?php

namespace App\Support\PurchaseOrders;

use App\Support\Maintenance\MaintenancePhotoFiles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Berkas penawaran final Draft PO Insidental (K-5 a, checkpoint 6.5a). Sepola {@see MaintenancePhotoFiles}: disk
 * PRIVAT, jalur `purchase-orders/{tenant_id}/{uuid}-offer.{ext}` sehingga kepemilikan tenant terbaca dari jalur.
 * Berkas disimpan SEBELUM transaksi dan dibuang bila transaksi gagal ({@see PurchaseOrderWriter}); berkas lama
 * dibuang SESUDAH commit bila diganti.
 *
 * Nama disk dibaca HANYA dari `config('inventory.purchase_order_disk')` ({@see self::disk()}). Tidak pernah URL
 * publik dan TIDAK ada rute unduh di 6.5a; penyajian kelak lewat controller dengan pemeriksaan tenant. Berkas
 * bertanda tangan (`signed_scan_path`) milik 6.6 (G-196).
 */
class PurchaseOrderFiles
{
    /**
     * Satu-satunya tempat nama disk dibaca.
     */
    public static function disk(): string
    {
        return (string) config('inventory.purchase_order_disk');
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
                '#^purchase-orders/'.preg_quote($tenantId, '#').'/[0-9a-f-]{36}-offer\.('.implode('|', array_map('preg_quote', self::extensions())).')$#i',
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
