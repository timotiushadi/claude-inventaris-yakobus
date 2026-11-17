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
        'photos_incomplete' => 'Unggah minimal :count foto sebelum dan :count foto sesudah pengerjaan.',
        'photo_limit' => 'Jumlah foto untuk jenis ini sudah mencapai batas :max foto.',
        'work_in_progress' => 'Masih ada aset yang sedang dikerjakan. Selesaikan dulu sebelum mengirim hasil.',
        'nothing_to_submit' => 'Belum ada aset yang diselesaikan pada sesi ini.',
        'po_changed' => 'Data pekerjaan berubah. Muat ulang halaman, lalu coba lagi.',
        // Usulan perubahan status (checkpoint 6.9a, alasan penulis; layar H05 di 6.9c).
        'not_worked_in_session' => 'Aset ini selesai dikerjakan di sesi lain, jadi usulan perubahan status tidak dapat dikirim dari sesi ini.',
        'proposal_pending' => 'Sudah ada usulan perubahan status untuk aset ini yang menunggu keputusan.',
        'proposal_limit' => 'Usulan perubahan status untuk aset ini sudah mencapai batas.',
        'status_changed' => 'Status aset sudah berubah. Muat ulang halaman, lalu coba lagi.',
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

    // Teks layar pekerjaan vendor (checkpoint 6.8c, SCR-H02 sampai H06). Teks layar dan teks alasan hanya dari grup ini;
    // teks dari server tidak pernah dipakai. Usulan Sonnet, disetujui di review.
    'common' => [
        'session_ended' => 'Sesi kerja sudah berakhir. Memuat ulang halaman…',
        'back_to_list' => 'Kembali ke daftar aset',
        'scan_another' => 'Pindai aset lain',
        'retry' => 'Coba lagi',
        'retry_in' => 'Coba lagi dalam :seconds detik.',
        'cancel' => 'Batal',
    ],

    'client_error' => [
        'network' => 'Tidak dapat terhubung. Periksa jaringan, lalu coba lagi.',
        'unknown' => 'Permintaan tidak dapat diproses. Muat ulang halaman, lalu coba lagi.',
    ],

    'state' => [
        'not_started' => 'Belum dimulai',
        'in_progress' => 'Sedang dikerjakan',
        'finished' => 'Selesai',
    ],

    // SCR-H02.
    'work_list' => [
        'po_label' => 'Nomor PO',
        'progress' => ':finished dari :total aset selesai',
        'start_scan' => 'Pindai aset',
        'submit' => 'Kirim hasil',
        'empty' => 'Pindai aset untuk mulai mengerjakan.',
        'urgent' => 'URGENT',
    ],

    // SCR-H03.
    'scan' => [
        'heading' => 'Pindai aset',
        'camera' => [
            'requesting' => 'Meminta izin kamera…',
            'scanning' => 'Arahkan kamera ke QR pada aset.',
            'preview_label' => 'Tampilan kamera',
            'permission_denied' => 'Izin kamera ditolak. Ketik nomor aset di bawah ini.',
            'unavailable' => 'Kamera tidak dapat dipakai. Ketik nomor aset di bawah ini.',
            'unsupported' => 'Perangkat ini belum dapat membaca QR dari kamera. Ketik nomor aset di bawah ini.',
            'change_camera' => 'Ganti kamera',
            'torch' => 'Senter',
        ],
        'manual_label' => 'Nomor aset',
        'manual_submit' => 'Periksa nomor',
        'manual_empty' => 'Ketik nomor aset terlebih dahulu.',
        'checking' => 'Memeriksa…',
        'not_in_po' => 'Aset ini tidak ada dalam pekerjaan sesi ini.',
        'not_asset_code' => 'Kode ini bukan nomor aset.',
        'already_in_progress' => 'Pekerjaan pada aset ini sudah dimulai.',
        'already_finished' => 'Pekerjaan pada aset ini sudah selesai.',
        'open' => 'Buka aset',
    ],

    // SCR-H04.
    'work_item' => [
        'start' => 'Mulai Pengerjaan',
        'started_at' => 'Dimulai :time',
        'finished_at' => 'Selesai :time',
        'unrepairable_label' => 'Tidak dapat diperbaiki',
        'work_note_label' => 'Catatan pengerjaan',
        'urgent_note_label' => 'Catatan URGENT',
        'finish' => 'Selesai',
        'finish_confirm_title' => 'Selesaikan pekerjaan ini?',
        'finish_confirm_body' => 'Setelah Selesai, catatan dan foto tidak dapat diubah lagi.',
        'finish_confirm' => 'Ya, selesai',
        'finished_frozen' => 'Pekerjaan ini sudah selesai dan tidak dapat diubah.',
        'propose' => 'Usulkan perubahan status',
        'view_proposal' => 'Lihat usulan',
    ],

    // SCR-H05 (checkpoint 6.9c): usulan perubahan status satu aset. Usulan Sonnet, disetujui di review.
    'proposal' => [
        'heading' => 'Usulkan perubahan status',
        'status_label' => 'Status yang diusulkan',
        'status_placeholder' => 'Pilih status',
        'note_label' => 'Catatan untuk petugas',
        'note_counter' => ':count / :max',
        'notice' => 'Usulan perlu disetujui petugas Inventaris. Status aset tidak berubah sampai usulan disetujui.',
        'select_first' => 'Pilih status terlebih dahulu.',
        'submit' => 'Kirim Usulan',
        'confirm_title' => 'Kirim usulan status?',
        'confirm_body' => 'Usulkan status :status? Usulan tidak dapat ditarik kembali; petugas Inventaris akan memutuskannya.',
        'confirm' => 'Ya, kirim usulan',
        'sent' => 'Usulan terkirim, menunggu persetujuan petugas Inventaris.',
        'pending_title' => 'Usulan menunggu keputusan petugas',
        'pending_status_label' => 'Status yang diusulkan',
        'pending_note_label' => 'Catatan Anda',
        'pending_sent_at' => 'Dikirim :time',
        'no_statuses' => 'Tidak ada status yang dapat diusulkan untuk aset ini.',
        'back_to_item' => 'Kembali ke aset',
    ],

    'photo' => [
        'before_heading' => 'Foto sebelum',
        'after_heading' => 'Foto sesudah',
        'counter' => ':count dari :max',
        'add' => 'Tambah foto',
        'shrinking' => 'Mengecilkan foto…',
        'uploading' => 'Mengunggah foto…',
        'saved' => 'Foto tersimpan.',
        'unavailable' => 'Foto tidak dapat ditampilkan.',
        'open' => 'Buka foto :number',
        'alt' => 'Foto :number',
    ],

    // SCR-H06.
    'submit' => [
        'heading' => 'Kirim hasil',
        'summary' => [
            'total' => 'Jumlah aset',
            'finished' => 'Selesai',
            'finished_in_session' => 'Selesai di sesi ini',
            'in_progress' => 'Sedang dikerjakan',
            'not_started' => 'Belum dimulai',
        ],
        'in_progress_heading' => 'Masih dikerjakan',
        'not_started_note' => ':count aset belum dimulai.',
        'submit' => 'Kirim hasil',
        'confirm_title' => 'Kirim hasil pekerjaan?',
        'confirm_body' => 'Sesi ini akan ditutup. Sisa pekerjaan dilanjutkan di sesi baru yang dibuka petugas.',
        'confirm' => 'Ya, kirim',
        'done_heading' => 'Hasil sudah dikirim',
        'done_body' => 'Sesi ditutup. Terima kasih. Ringkasan hasil:',
        'result' => [
            'total' => 'Jumlah aset',
            'finished' => 'Selesai',
            'finished_in_session' => 'Selesai di sesi ini',
            'not_started' => 'Belum dimulai',
            'in_progress' => 'Masih dikerjakan',
            'unrepairable' => 'Tidak dapat diperbaiki (URGENT)',
            'incomplete' => 'Belum lengkap',
            'matches' => 'Jumlah aset yang dikerjakan sesuai dengan PO.',
            'not_matches' => 'Jumlah aset yang dikerjakan belum sesuai dengan PO.',
        ],
    ],
];
