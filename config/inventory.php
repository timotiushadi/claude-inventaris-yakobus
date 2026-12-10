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

    /*
    |--------------------------------------------------------------------------
    | Kebijakan nilai aset hasil hibah antar tenant (checkpoint 5.6b, G-97, G-168 butir 5)
    |--------------------------------------------------------------------------
    |
    | `original_cost` (OPSI A, berlaku sementara): aset baru di tenant tujuan menyalin nilai
    | perolehan, biaya lain-lain, tanggal perolehan, umur ekonomis, dan kelompok pajak ASLI
    | dari potret nilai hibah. `book_value` (OPSI B, belum final; konfirmasi akhir Bendahara
    | ditunggu): nilai buku akuntansi saat hibah menjadi nilai perolehan baru, tanggal perolehan
    | = tanggal finalisasi (WIB), umur ekonomis = sisa umur dibulatkan ke atas (minimal 1 tahun).
    | Hanya `GiftValuationResolver` yang membaca dan menafsirkan kunci ini; nilai tak dikenal
    | melempar galat keras (tidak jatuh diam-diam ke bawaan). Kosong dianggap tidak diisi
    | (bawaan `original_cost`). Berlaku hanya untuk finalisasi sesudah diubah, tidak berlaku
    | surut. Nama kunci/enum = default arsitek (belum dikonfirmasi pemilik).
    */
    'gift_valuation_policy' => env('GIFT_VALUATION_POLICY', 'original_cost'),

    /*
    |--------------------------------------------------------------------------
    | Foto catatan pemeliharaan internal (checkpoint 6.3a, K7)
    |--------------------------------------------------------------------------
    |
    | Foto sebelum dan sesudah pemeliharaan. TETAP privat: nama disk dibaca HANYA dari sini
    | (`MaintenancePhotoFiles`), sehingga penyimpanan eksternal kelak cukup mengganti
    | konfigurasi tanpa menyentuh kode. Berkas dilayani lewat controller (pemeriksaan tenant
    | dan `asset.view`), tidak pernah lewat URL publik. Batas ukuran (KB) dan ekstensi adalah
    | default arsitek.
    */
    'maintenance_photo_disk' => env('MAINTENANCE_PHOTO_DISK', 'local'),

    'maintenance_photo' => [
        'max_kb' => (int) env('MAINTENANCE_PHOTO_MAX_KB', 5120),
        'extensions' => ['jpg', 'jpeg', 'png', 'webp'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Berkas Purchase Order (checkpoint 6.5a, K-5 a)
    |--------------------------------------------------------------------------
    |
    | Satu penawaran final (berkas unggahan) wajib untuk Draft PO Insidental. TETAP privat:
    | nama disk dibaca HANYA dari sini (`PurchaseOrderFiles`), sehingga penyimpanan eksternal
    | kelak cukup mengganti konfigurasi. Tidak ada rute unduh di 6.5a dan tidak pernah URL
    | publik; penyajian kelak lewat controller dengan pemeriksaan tenant. Batas ukuran (KB)
    | dan ekstensi adalah default arsitek.
    */
    'purchase_order_disk' => env('PURCHASE_ORDER_DISK', 'local'),

    'purchase_order_offer' => [
        'max_kb' => (int) env('PURCHASE_ORDER_OFFER_MAX_KB', 10240),
        'extensions' => ['pdf', 'jpg', 'jpeg', 'png'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Berkas PO bertanda tangan (checkpoint 6.6a, DA-3, ST-P5)
    |--------------------------------------------------------------------------
    |
    | Scan PO cetak yang sudah ditandatangani, diunggah saat PO Terbit. Disk yang sama dengan
    | `purchase_order_disk` (privat; `PurchaseOrderFiles::disk()` menolak disk publik, DA-8).
    | Berkas ini TIDAK dapat diganti sesudah Terbit (Q4). Batas ukuran (KB) dan ekstensi:
    | default arsitek, sama pola dengan penawaran.
    */
    'purchase_order_signed' => [
        'max_kb' => (int) env('PURCHASE_ORDER_SIGNED_MAX_KB', 10240),
        'extensions' => ['pdf', 'jpg', 'jpeg', 'png'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Foto pekerjaan vendor (checkpoint 6.8a, ADR-0013 butir 14-19, Q-6.8-2, G-325, G-326)
    |--------------------------------------------------------------------------
    |
    | Disk PRIVAT sendiri (`VendorPhotoFiles::disk()` menolak disk publik, DA-8); berkas dilayani controller portal, tidak pernah URL
    | publik atau sementara. Foto SELALU di-encode ulang di server menjadi JPEG mutu 85 (EXIF/GPS hilang). `max_kb` adalah jaring
    | pengaman sisi server (hosting: `upload_max_filesize` 4M, `post_max_size` 8M; klien mengecilkan ke JPEG 1600 px), `max_pixels`
    | menjaga memori GD (hosting `memory_limit` 512M). Kuota per jenis (sebelum/sesudah) per baris kerja dan syarat Selesai:
    | Q-6.8-2 (10 + 10, minimal 1 + 1). `vendor_work.note_max` = batas karakter catatan pekerjaan dan catatan URGENT (Q-6.8-6).
    */
    'vendor_photo_disk' => env('VENDOR_PHOTO_DISK', 'local'),

    'vendor_photo' => [
        'max_kb' => (int) env('VENDOR_PHOTO_MAX_KB', 4096),
        'max_per_kind' => 10,
        'min_per_kind_to_finish' => 1,
        'max_pixels' => 16000000,
    ],

    'vendor_work' => [
        'note_max' => 2000,
    ],

    /*
    |--------------------------------------------------------------------------
    | Usulan perubahan status oleh vendor (checkpoint 6.9a, ADR-0013 butir 14-19, DA-6.9-3, Q4)
    |--------------------------------------------------------------------------
    |
    | `note_max` = batas karakter catatan vendor (opsional); `max_per_item` = jumlah usulan paling banyak per baris kerja
    | (menunggu + diputuskan; usulan ulang sesudah ditolak boleh sampai batas ini). Catatan keputusan petugas dibatasi 1000
    | di validasi pemutus (pola Ubah Status).
    */
    'vendor_proposal' => [
        'note_max' => 2000,
        'max_per_item' => 5,
    ],

    /*
    |--------------------------------------------------------------------------
    | Portal Vendor (checkpoint 6.7b, ADR-0013 butir 9-12, DA-13-5, DA-13-6)
    |--------------------------------------------------------------------------
    |
    | Sesi portal memakai driver `cookie` sendiri (tanpa baris di tabel `sessions`) dan pengelola
    | sesi tersendiri (`PortalSessionManager`), bukan `config('session')` aplikasi. `Secure`
    | SELALU menyala di produksi apa pun isi env ini (DA-6.7b-2); di luar produksi mengikuti
    | `PORTAL_SECURE_COOKIE` (bawaan mati agar tunnel HTTP lokal tetap bisa dipakai uji).
    | Masa cookie 720 menit sejak terakhir dipakai (Q10). Batas laju: default arsitek DA-13-5
    | (penukaran per IP; halaman per sesi portal); kunci limiter tidak pernah memuat token.
    */
    'portal' => [
        'secure_cookie' => (bool) env('PORTAL_SECURE_COOKIE', false),
        'lifetime_minutes' => 720,
        'rate_limits' => [
            'exchange_per_minute' => 10,
            'exchange_per_hour' => 50,
            'page_per_minute' => 120,
            // Penyaji foto vendor (6.8b, Q3): satu H04 bisa memuat 20 foto, jadi batas sendiri per sesi portal.
            'photo_per_minute' => 300,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Akun latihan staging (jalur D, checkpoint D.2, G-356, Q2-Q3)
    |--------------------------------------------------------------------------
    |
    | Pintu pertama perintah `users:staging-accounts` (pintu kedua: lingkungan `staging` atau `local`, menurut
    | `app()->environment()` DAN `config('app.env')`). Yang dijaga adalah `=== true` pada HASIL `env()`: `env()`
    | sendiri mengurai teks `true` dan `(true)` (huruf besar-kecil apa pun) menjadi boolean true, sedangkan `1`,
    | `yes`, `on`, dan `"TRUE "` (berspasi) tetap teks dan karena itu dianggap mati. Bawaan mati; jangan
    | menyalakannya di produksi (`deploy:preflight` D.3 menolak kombinasi itu). Pengujiannya: `StagingAccountsGateTest`.
    */
    'demo_accounts' => [
        'enabled' => env('INVENTORY_DEMO_ACCOUNTS', false) === true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Pengindeksan mesin pencari (jalur D, checkpoint D.4b, G-363, keputusan pemilik P5)
    |--------------------------------------------------------------------------
    |
    | Bawaan MATI: produksi pun mengirim `noindex`. Hanya boolean asli `true` (teks `true` atau `(true)` di env)
    | bersama `APP_ENV=production` yang membuka pengindeksan (`SearchIndexing::allowed()`, satu-satunya pembaca).
    */
    'search_indexing' => [
        'enabled' => env('SEARCH_INDEXING_ENABLED', false) === true,
    ],

];
