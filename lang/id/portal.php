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

    // Alasan penolakan tulisan portal (checkpoint 6.8b, kontrak galat JSON): klien memetakan `reason` dari server ke teks ini;
    // teks server tidak pernah dipakai. Kuncinya dijaga paritas dengan daftar alasan server (B17).
    'reason' => [
        'not_in_po' => 'Aset ini tidak ada dalam pekerjaan sesi ini.',
        'session_ended' => 'Sesi kerja sudah berakhir. Muat ulang halaman, lalu ikuti petunjuknya.',
        'invalid' => 'Isian belum sah. Periksa isian yang ditandai.',
        'concurrency_retry' => 'Sistem sedang sibuk. Coba lagi beberapa saat lagi.',
        'not_acceptable' => 'Permintaan tidak dapat diproses. Muat ulang halaman lalu coba lagi.',
        'server_error' => 'Terjadi kesalahan. Coba lagi beberapa saat lagi.',
        'not_found' => 'Halaman tidak ditemukan.',
        'method_not_allowed' => 'Permintaan tidak dikenali.',
        'photo_too_large' => 'Ukuran foto terlalu besar. Kecilkan ukurannya lalu coba lagi.',
        'csrf_mismatch' => 'Halaman sudah kedaluwarsa. Muat ulang halaman, lalu coba lagi.',
        'rate_limited' => 'Terlalu banyak permintaan. Tunggu beberapa saat, lalu coba lagi.',
        'unavailable' => 'Layanan sedang dalam perawatan. Coba lagi beberapa saat lagi.',
        'already_started' => 'Pekerjaan pada aset ini sudah dimulai.',
        'already_finished' => 'Pekerjaan pada aset ini sudah selesai dan tidak dapat diubah.',
        'not_started' => 'Pekerjaan pada aset ini belum dimulai.',
        'photos_incomplete' => 'Unggah minimal satu foto sebelum dan satu foto sesudah pengerjaan.',
        'photo_limit' => 'Jumlah foto untuk jenis ini sudah mencapai batas.',
        'work_in_progress' => 'Masih ada aset yang sedang dikerjakan. Selesaikan dulu sebelum mengirim hasil.',
        'nothing_to_submit' => 'Belum ada aset yang diselesaikan pada sesi ini.',
        'po_changed' => 'Data pekerjaan berubah. Muat ulang halaman, lalu coba lagi.',
    ],

    // Kode galat per isian (`errors.{isian}` pada alasan `invalid`).
    'field_error' => [
        'required' => 'Wajib diisi.',
        'invalid' => 'Isian tidak sah.',
        'invalid_type' => 'Jenis isian tidak sesuai.',
        'too_long' => 'Terlalu panjang.',
        'photo_too_large' => 'Ukuran foto terlalu besar.',
        'photo_type' => 'Berkas bukan foto yang dapat dibaca. Pilih foto JPEG, PNG, atau WebP.',
        'photo_heic' => 'Format foto HEIC tidak didukung. Ambil ulang foto atau ubah ke JPEG.',
        'photo_pixels' => 'Dimensi foto terlalu besar.',
    ],
];
