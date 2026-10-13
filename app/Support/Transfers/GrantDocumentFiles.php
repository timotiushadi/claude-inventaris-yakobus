<?php

namespace App\Support\Transfers;

use App\Support\Invoice\InvoiceFiles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Berkas BA Hibah final (BR-154, SCR-F12), checkpoint 5.6a. Sepola
 * {@see InvoiceFiles}: disk privat `local` (bukan `public`; BA memuat
 * data aset dan penandatangan), jalur `grants/{from_tenant_id}/{transfer_id}-{uuid}.{ext}` sehingga
 * kepemilikan tenant terbaca dari jalur. Berkas disimpan SEBELUM transaksi dan dibuang bila
 * transaksi gagal atau kalah ({@see InterTenantGrantor::closeAtOriginWithUpload()}).
 *
 * Akhiran uuid (menyimpang dari rencana `{transfer_id}.{ext}`, default arsitek) mencegah dua
 * pengunggah bersamaan menimpa berkas yang sama: pengunggah yang kalah membuang berkasnya
 * sendiri tanpa menyentuh berkas pemenang. Batas ukuran dan ekstensi dari `config/inventory.php`.
 * Penyajian berkas (rute) menyusul di tahap layar; BA tidak pernah dikirim ke tenant tujuan.
 */
class GrantDocumentFiles
{
    public const DISK = 'local';

    /**
     * Aturan validasi unggahan untuk FormRequest SCR-F12.
     *
     * @return list<string>
     */
    public static function uploadRules(): array
    {
        return [
            'file',
            'mimes:'.implode(',', self::extensions()),
            'max:'.(int) config('inventory.grant_document.max_kb'),
        ];
    }

    /**
     * @return list<string>
     */
    public static function extensions(): array
    {
        return array_values((array) config('inventory.grant_document.extensions'));
    }

    public function store(UploadedFile $file, string $fromTenantId, string $transferId): string
    {
        // Ekstensi dari isi berkas lebih dulu (guessExtension), baru nama dari klien.
        $extension = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'bin');

        return $file->storeAs('grants/'.$fromTenantId, $transferId.'-'.Str::uuid7().'.'.$extension, self::DISK) ?: '';
    }

    /**
     * Apakah jalur ini berbentuk jalur BA milik catatan itu: awalan `grants/{from_tenant_id}/{transfer_id}-`
     * (kepemilikan tenant DAN catatan terbaca dari jalur) dan ekstensi yang diizinkan. Tidak memeriksa
     * keberadaan berkas ({@see self::exists()}).
     */
    public static function belongsToTransfer(mixed $path, string $fromTenantId, string $transferId): bool
    {
        return is_string($path)
            && preg_match(
                '#^grants/'.preg_quote($fromTenantId, '#').'/'.preg_quote($transferId, '#').'-[0-9a-f-]{36}\.('.implode('|', array_map('preg_quote', self::extensions())).')$#i',
                $path,
            ) === 1;
    }

    public function exists(string $path): bool
    {
        return Storage::disk(self::DISK)->exists($path);
    }

    public function delete(?string $path): void
    {
        if ($path !== null && $path !== '') {
            Storage::disk(self::DISK)->delete($path);
        }
    }
}
