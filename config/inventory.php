<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Berkas BA Hibah final (checkpoint 5.6a, SCR-F12, G-173)
    |--------------------------------------------------------------------------
    |
    | Scan Berita Acara Hibah ber-TTD yang diunggah tenant asal. Disimpan di disk
    | privat `local`, bukan `public`. Batas ukuran dalam KB dan ekstensi yang
    | diterima adalah default arsitek (belum dikonfirmasi pemilik).
    */
    'grant_document' => [
        'max_kb' => (int) env('GRANT_DOCUMENT_MAX_KB', 10240),
        'extensions' => ['pdf', 'jpg', 'jpeg', 'png'],
    ],

];
