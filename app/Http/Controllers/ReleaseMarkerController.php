<?php

namespace App\Http\Controllers;

use App\Support\Deploy\ReleaseMarker;
use Illuminate\Http\Response;

/**
 * `GET /up/release` (jalur D, checkpoint D.4a, G-362): menjawab penanda rilis yang sedang menjalankan kode ini, supaya
 * runner deploy dapat membuktikan bahwa jawaban datang dari rilis BARU (bukan rilis lama yang masih di cache jalur PHP).
 *
 * Rute didaftarkan di `bootstrap/app.php` (blok `then`) tanpa grup middleware, jadi tanpa sesi dan tanpa cookie, dan
 * berupa kontroler (bukan closure) supaya `route:cache` pada deploy tidak gagal (pola {@see RobotsController}).
 * Jawaban SELALU `Cache-Control: no-store, private`. 200 hanya bila penanda sah; selain itu 404 dengan badan kosong:
 * isi berkas (mungkin jalur atau teks bebas) tidak pernah dipantulkan. Sengaja bukan `abort(404)`: itu melewati
 * penangan halaman galat Inertia dan membaca konteks pengguna.
 */
class ReleaseMarkerController extends Controller
{
    public function __invoke(ReleaseMarker $marker): Response
    {
        $headers = ['Cache-Control' => 'no-store, private'];
        $value = $marker->read();

        if ($value === null) {
            return response('', 404, $headers);
        }

        return response($value, 200, $headers + ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
