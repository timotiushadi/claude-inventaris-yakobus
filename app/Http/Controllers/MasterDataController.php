<?php

namespace App\Http\Controllers;

use App\Support\MasterData\MasterDataCatalog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Halaman pintu masuk Master Data (checkpoint 3.1, keputusan navigasi pemilik
 * proyek): kartu per layar master yang sudah dibangun dan boleh dilihat,
 * masing-masing dengan penanda jangkauannya. Tujuan klik tulisan "Master
 * Data" di menu samping desktop dan satu-satunya jalan ke layar master dari
 * drawer ponsel.
 *
 * Tidak ada di UI Blueprint -- tambahan yang dicatat di Blueprint §3.
 *
 * Tidak memegang kapabilitas satu simpul pun berakhir di 403 (PRD-10 aturan
 * layar baca butir 4). Memegang, tapi belum satu layar pun dibangun, berakhir
 * di 404: halamannya memang belum punya isi, bukan soal wewenang.
 */
class MasterDataController extends Controller
{
    public function __construct(
        protected MasterDataCatalog $catalog,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();

        abort_unless($this->catalog->holdsAnyCapability($user), 403);

        $entries = $this->catalog->visibleFor($user);

        abort_if($entries === [], 404);

        return Inertia::render('master-data/index', [
            'entries' => $entries,
        ]);
    }
}
