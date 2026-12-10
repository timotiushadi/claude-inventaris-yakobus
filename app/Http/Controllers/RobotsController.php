<?php

namespace App\Http\Controllers;

use App\Support\Deploy\SearchIndexing;
use Illuminate\Http\Response;

/**
 * `/robots.txt` dinamis (jalur D, D.3, G-357 Q9): `Disallow: /` selama pengindeksan tidak diizinkan, `Disallow:`
 * kosong (= boleh) hanya bila {@see SearchIndexing::allowed()} (production DAN flag menyala, D.4b, G-363).
 * Berkas statis `public/robots.txt` DIHAPUS karena web server
 * melayani berkas yang ada tanpa melewati aplikasi, sehingga isinya tidak dapat mengikuti lingkungan.
 *
 * Rute didaftarkan di `bootstrap/app.php` (blok `then`) tanpa grup middleware, jadi tanpa sesi dan tanpa
 * cookie; harus berupa kontroler (bukan closure) supaya `route:cache` pada deploy tidak gagal.
 */
class RobotsController extends Controller
{
    public function __invoke(): Response
    {
        $body = SearchIndexing::allowed()
            ? "User-agent: *\nDisallow:\n"
            : "User-agent: *\nDisallow: /\n";

        return response($body, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
