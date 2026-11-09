<?php

namespace App\Http\Middleware\Portal;

use App\Support\Portal\PortalConfig;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Symfony\Component\HttpFoundation\Request;

/**
 * Enkripsi cookie khusus Portal Vendor (checkpoint 6.7b, ADR-0013 butir 9 dan 12, DA-6.7b-15).
 *
 * Sebelum dekripsi, SEMUA cookie di luar daftar izin portal dibuang dari permintaan: cookie sesi
 * aplikasi, `XSRF-TOKEN`, dan `remember_web_*` milik petugas yang sedang login di peramban yang
 * sama (ber-`Path=/`, jadi ikut terkirim ke `/portal`) tidak terbaca portal, dan penjaga auth
 * tidak pernah menjalankan query ke tabel `users` (F5).
 */
class PortalEncryptCookies extends EncryptCookies
{
    /**
     * {@inheritdoc}
     */
    protected function decrypt(Request $request)
    {
        foreach (array_keys($request->cookies->all()) as $name) {
            if (! in_array($name, PortalConfig::allowedCookies(), true)) {
                $request->cookies->remove((string) $name);
            }
        }

        return parent::decrypt($request);
    }
}
