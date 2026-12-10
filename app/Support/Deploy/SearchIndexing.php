<?php

namespace App\Support\Deploy;

use App\Http\Controllers\RobotsController;
use App\Http\Middleware\NoIndexOutsideProduction;

/**
 * Satu-satunya penentu apakah mesin pencari boleh mengindeks situs ini (jalur D, D.3, G-357 Q9).
 *
 * Butuh DUA hal sekaligus (D.4b, G-363, keputusan pemilik P5): `APP_ENV` persis `production` DAN flag
 * `inventory.search_indexing.enabled` = true (env `SEARCH_INDEXING_ENABLED`, bawaan mati). Jadi produksi pun
 * `noindex` sampai pemilik menyalakannya; staging, local, dan lingkungan lain selalu `noindex`, apa pun flagnya
 * (default aman bila `APP_ENV` salah ketik). Dibaca oleh {@see NoIndexOutsideProduction}
 * (header `X-Robots-Tag`) dan {@see RobotsController} (`/robots.txt`), supaya keduanya
 * tidak pernah berbeda pendapat.
 */
final class SearchIndexing
{
    public static function allowed(): bool
    {
        return config('app.env') === 'production' && config('inventory.search_indexing.enabled') === true;
    }
}
