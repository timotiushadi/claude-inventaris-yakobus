<?php

namespace App\Support\Files;

use App\Support\Deploy\PreflightEvaluator;
use App\Support\PurchaseOrders\PurchaseOrderFiles;
use App\Support\VendorWork\VendorPhotoFiles;

/**
 * Satu aturan "disk ini dinyatakan publik" (DA-8; jalur D, checkpoint D.4b, G-363): bernama `public`, atau berkunci
 * `visibility = public`. Dipakai {@see PurchaseOrderFiles::disk()} dan {@see VendorPhotoFiles::disk()} saat aplikasi
 * berjalan, serta {@see PreflightEvaluator} (butir 14) saat deploy, supaya keduanya tidak menyimpang.
 *
 * Fungsi murni: pemanggil memberikan `visibility` dari konfigurasinya sendiri. Pemeriksaan LETAK root disk (di dalam
 * folder yang dilayani web) hanya ada di evaluator.
 */
final class PrivateDiskRule
{
    public static function declaredPublic(string $name, mixed $visibility): bool
    {
        return $name === 'public' || $visibility === 'public';
    }
}
