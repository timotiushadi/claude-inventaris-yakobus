<?php

namespace App\Support\Invoice;

use App\Models\AssetDraft;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Berkas invoice (BR-116, checkpoint 4.2b). Disimpan di disk privat `local`
 * (bukan `public`): invoice memuat nama pemasok dan nominal, jadi hanya dibuka
 * lewat rute yang mewajibkan login dan tenant yang sama. Jalurnya
 * `invoices/{tenant_id}/{uuid}.{ext}` -- kepemilikan tenant terbaca dari jalur.
 *
 * Satu berkas unggahan dipakai bersama oleh semua draft hasil satu invoice;
 * saat sebuah draft difinalkan, berkas disalin ke aset itu
 * ({@see copyForAsset()}, BR-116). Berkas asal dibuang begitu tidak ada draft
 * lagi yang merujuknya ({@see releaseIfUnused()}).
 */
class InvoiceFiles
{
    public const DISK = 'local';

    public function store(UploadedFile $file, string $tenantId): string
    {
        $extension = strtolower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: 'bin');

        return $file->storeAs('invoices/'.$tenantId, Str::uuid7().'.'.$extension, self::DISK) ?: '';
    }

    /**
     * Jalur milik tenant ini dan berkasnya masih ada.
     */
    public function existsForTenant(mixed $path, string $tenantId): bool
    {
        return is_string($path)
            && preg_match('#^invoices/'.preg_quote($tenantId, '#').'/[0-9a-f-]{36}\.(jpg|jpeg|png|pdf)$#i', $path) === 1
            && Storage::disk(self::DISK)->exists($path);
    }

    /**
     * Salin invoice ke folder aset (BR-116) dan kembalikan jalur barunya.
     */
    public function copyForAsset(string $path, string $assetId, string $tenantId): string
    {
        $target = 'invoices/'.$tenantId.'/assets/'.$assetId.'.'.pathinfo($path, PATHINFO_EXTENSION);
        Storage::disk(self::DISK)->copy($path, $target);

        return $target;
    }

    /**
     * Buang berkas unggahan bila tidak ada draft yang merujuknya lagi.
     */
    public function releaseIfUnused(?string $path): void
    {
        if ($path === null || $path === '') {
            return;
        }

        $stillUsed = AssetDraft::query()->where('payload->invoice_path', $path)->exists();

        if (! $stillUsed) {
            Storage::disk(self::DISK)->delete($path);
        }
    }
}
