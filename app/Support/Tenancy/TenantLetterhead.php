<?php

namespace App\Support\Tenancy;

use App\Models\Tenant;

/**
 * SATU-SATUNYA pembangun identitas Penerbit lembar PO (checkpoint 6.6c, keputusan pemilik Q-6/Q-7/Q-8): nama, alamat,
 * telepon, dan tautan logo tenant. Dibaca dari model tenant yang DIBERIKAN pemanggil (lembar cetak memberi
 * `TenantContext::tenant()`, yang sudah ter-cache selama request: tanpa kueri tambahan, dan tidak pernah mencari
 * tenant berdasarkan kode). Kolom identitasnya hanya ditulis `TenantIdentitySeeder`.
 *
 * `logo_url` HANYA terisi bila `logo_path` cocok {@see self::LOGO_PATTERN} (relatif ke `public/`, tanpa `..`,
 * tanpa folder lain, hanya `.png`) DAN berkasnya ada di `public_path()`; selain itu null dan lembar menampilkan nama
 * tenant sebagai teks. Jalur mentah tidak pernah ikut ke klien.
 */
class TenantLetterhead
{
    public const LOGO_PATTERN = '#^images/tenant-logos/[a-z0-9-]+\.png$#';

    /**
     * @return array{name: string, address: string|null, phone: string|null, logo_url: string|null}
     */
    public static function for(Tenant $tenant): array
    {
        return [
            'name' => $tenant->name,
            'address' => $tenant->address,
            'phone' => $tenant->phone,
            'logo_url' => self::logoUrl($tenant->logo_path),
        ];
    }

    private static function logoUrl(?string $path): ?string
    {
        if ($path === null || preg_match(self::LOGO_PATTERN, $path) !== 1) {
            return null;
        }

        return is_file(public_path($path)) ? asset($path) : null;
    }
}
