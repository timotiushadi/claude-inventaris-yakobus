<?php

/*
|--------------------------------------------------------------------------
| Teks Portal Vendor (ADR-0013 butir 13, checkpoint 6.7b)
|--------------------------------------------------------------------------
|
| Grup `portal` dikirim HANYA ke halaman portal sebagai `translations`; grup `ui` tidak pernah
| dikirim ke portal dan grup ini tidak pernah dikirim ke aplikasi. Nada: lugas, tanpa nama
| paroki atau tenant (DA-13-8, DA-6.7b-9). Halaman galat tidak memuat tautan, tenant, atau
| peran (UI Blueprint SCR-H07, ST-P8).
*/

return [
    'title' => 'Portal Vendor',

    // Halaman masuk statis (Blade, tanpa Inertia): ADR-0013 butir 8.
    'sign_in' => [
        'checking' => 'Memeriksa tautan…',
        'noscript' => 'Halaman ini membutuhkan JavaScript untuk membuka tautan dari petugas. Aktifkan JavaScript lalu buka kembali tautannya.',
    ],

    // SCR-H01.
    'entry' => [
        'heading' => 'Sesi kerja',
        'mitra_label' => 'Mitra',
        'po_label' => 'Nomor PO',
        'enter' => 'Masuk ke Sesi',
        'enter_unavailable' => 'Pengerjaan belum dapat dimulai dari portal. Tombol ini aktif pada pembaruan berikutnya.',
    ],

    // SCR-H07: satu judul per varian; semua berstatus 403, tanpa tautan dan tanpa tombol.
    'ended' => [
        'invalid' => [
            'title' => 'Tautan tidak berlaku',
            'body' => 'Tautan ini sudah tidak dapat dipakai. Minta tautan baru kepada petugas.',
        ],
        'reopen' => [
            'title' => 'Buka kembali tautan dari petugas',
            'body' => 'Sesi di perangkat ini sudah berakhir atau tidak ditemukan. Buka lagi tautan yang dikirim petugas.',
        ],
        'closed_by_officer' => [
            'title' => 'Sesi ditutup petugas',
            'body' => 'Petugas telah menutup sesi kerja ini. Hubungi petugas bila pekerjaan perlu dilanjutkan.',
        ],
        'auto_after_work' => [
            'title' => 'Sesi berakhir otomatis',
            'body' => 'Sesi kerja ini ditutup otomatis karena sudah melewati 60 hari sejak pengerjaan pertama. Hubungi petugas bila pekerjaan perlu dilanjutkan.',
        ],
        'auto_after_open' => [
            'title' => 'Sesi berakhir otomatis',
            'body' => 'Sesi kerja ini ditutup otomatis karena sudah melewati 60 hari sejak sesi dibuka. Hubungi petugas untuk meminta sesi baru.',
        ],
        'po_cancelled' => [
            'title' => 'PO dibatalkan',
            'body' => 'Purchase Order untuk sesi ini telah dibatalkan, sehingga sesi ditutup.',
        ],
        'submitted' => [
            'title' => 'Hasil sudah dikirim',
            'body' => 'Hasil sesi kerja ini sudah dikirim dan sesi ditutup. Terima kasih.',
        ],
    ],

    // Halaman galat portal (404, 419, 429, 500, dan seterusnya).
    'error' => [
        '400' => [
            'title' => 'Permintaan tidak sah',
            'body' => 'Alamat yang Anda buka tidak dapat dibaca. Buka kembali tautan dari petugas.',
        ],
        '413' => [
            'title' => 'Berkas terlalu besar',
            'body' => 'Ukuran kiriman melebihi batas. Kecilkan ukurannya lalu coba lagi.',
        ],
        '403' => [
            'title' => 'Akses ditolak',
            'body' => 'Halaman ini tidak dapat dibuka. Bila Anda memakai peramban lama, perbarui peramban lalu buka kembali tautan dari petugas.',
        ],
        '404' => [
            'title' => 'Halaman tidak ditemukan',
            'body' => 'Alamat yang Anda buka tidak tersedia. Buka kembali tautan dari petugas.',
        ],
        '405' => [
            'title' => 'Permintaan tidak dikenali',
            'body' => 'Permintaan ini tidak dapat diproses. Buka kembali tautan dari petugas.',
        ],
        '419' => [
            'title' => 'Halaman kedaluwarsa',
            'body' => 'Halaman ini sudah kedaluwarsa. Buka kembali tautan dari petugas.',
        ],
        '429' => [
            'title' => 'Terlalu banyak percobaan',
            'body' => 'Tunggu beberapa saat, lalu coba lagi.',
        ],
        '500' => [
            'title' => 'Terjadi kesalahan',
            'body' => 'Permintaan Anda tidak dapat diproses saat ini. Coba lagi beberapa saat lagi.',
        ],
        '503' => [
            'title' => 'Sedang dalam perawatan',
            'body' => 'Layanan sedang dalam perawatan. Coba lagi beberapa saat lagi.',
        ],
    ],
];
