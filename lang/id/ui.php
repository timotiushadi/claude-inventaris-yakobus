<?php

/*
|--------------------------------------------------------------------------
| Teks Antarmuka
|--------------------------------------------------------------------------
|
| Teks statis yang dibaca pengguna. Berkas ini satu-satunya sumbernya; komponen
| React membacanya lewat prop Inertia `translations` dan helper useTranslation()
| (ADR-0010). Jangan menulis teks Indonesia langsung di dalam komponen.
|
| Disusun per layar mengikuti kode SCR di UI Blueprint, supaya mudah dicari
| balik ke requirement-nya.
|
*/

return [

    // SCR-A01 Login
    'login' => [
        'title' => 'Masuk ke akun Anda',
        'description' => 'Masukkan email dan kata sandi Anda untuk masuk',
        'email_label' => 'Alamat email',
        'email_placeholder' => 'nama@paroki.or.id',
        'password_label' => 'Kata sandi',
        'password_placeholder' => 'Kata sandi',
        'forgot_password' => 'Lupa kata sandi?',
        'remember' => 'Ingat saya di perangkat ini',
        'submit' => 'Masuk',
    ],

    // SCR-A02 Pemilihan Tenant
    'tenant_select' => [
        'title' => 'Pilih Tenant',
        'description' => 'Pilih tenant yang ingin Anda masuki',
        'role_prefix' => 'Peran',
        'enter' => 'Masuk',
        'logout' => 'Keluar',
        'empty_title' => 'Belum ada akses tenant',
        'empty_message' => 'Akun Anda belum memiliki akses ke tenant mana pun. Hubungi Admin untuk mendapatkan akses.',
    ],

    // SCR-A03 Tenant Switcher
    'tenant_switcher' => [
        'title' => 'Pindah Tenant',
        'active_label' => 'Aktif Sekarang',
        'empty_title' => 'Tidak ada tenant lain',
        'empty_message' => 'Akun Anda hanya berwenang atas tenant yang sedang aktif ini.',
        'warning' => 'Anda akan dibawa ke Dashboard tenant baru. Isian yang belum disimpan akan ditinggalkan; draft aset tetap tersimpan.',
        'cancel' => 'Batal',
        'confirm' => 'Pindah',
    ],

    // SCR-A04 Profil Pengguna
    'profile' => [
        'title' => 'Profil Pengguna',
        'description' => 'Kelola nama, email, dan lihat peran Anda di setiap tenant.',
        'identity_heading' => 'Identitas',
        'name_label' => 'Nama',
        'email_label' => 'Email',
        'identity_assurance' => 'Perubahan nama atau email akan dicatat dalam riwayat akun. Email harus unik di seluruh sistem.',
        'save' => 'Simpan',
        'tenant_heading' => 'Tenant & Peran Anda',
        'change_password' => 'Ubah Kata Sandi',
        'logout' => 'Keluar',
    ],

    // SCR-A05 Ubah Kata Sandi
    'password_change' => [
        'title' => 'Ubah Kata Sandi',
        'description' => 'Perbarui kata sandi akun Anda secara berkala untuk menjaga keamanan.',
        'current_password_label' => 'Kata Sandi Lama',
        'password_label' => 'Kata Sandi Baru',
        'password_confirmation_label' => 'Konfirmasi Kata Sandi Baru',
        'requirements_heading' => 'Syarat kata sandi:',
        'requirement_min_length' => 'Minimal :min karakter',
        'requirement_mixed_case' => 'Kombinasi huruf besar dan kecil',
        'requirement_letters_numbers' => 'Mengandung huruf dan angka',
        'requirement_symbols' => 'Mengandung simbol',
        'requirement_uncompromised' => 'Tidak pernah muncul dalam kebocoran data yang diketahui',
        'save' => 'Simpan',
    ],

    // App Shell -- checkpoint 2.9, UI Blueprint §3, §4.1 (desktop), §4.2
    // (mobile). `menu` dan `bottom_nav` dipetakan lewat `key` dari
    // MenuBuilder, bukan nomor SCR, karena satu simpul bisa membuka
    // beberapa layar sekaligus (ADR-0003 -- "kapabilitas, bukan ID layar").
    'shell' => [
        'menu' => [
            'dashboard' => 'Dashboard',
            'task' => 'Tugas Saya',
            'asset' => 'Aset',
            'scan' => 'Scan',
            'location' => 'Lokasi & Ruangan',
            'movement' => 'Pemindahan',
            'maintenance' => 'Pemeliharaan & PO',
            'audit' => 'Audit & Stock Opname',
            'disposal' => 'Penghapusan & Penggantian',
            'depreciation' => 'Penyusutan',
            'report' => 'Laporan & Dokumen',
            'master_data' => 'Master Data',
            'user_access' => 'Pengguna & Akses',
        ],
        'profile_menu' => [
            'profile' => 'Profil',
            'change_password' => 'Ubah Kata Sandi',
            'logout' => 'Keluar',
        ],
        'bottom_nav' => [
            'dashboard' => 'Dashboard',
            'asset' => 'Aset',
            'task' => 'Tugas Saya',
            'notification' => 'Notifikasi',
            'more' => 'Lainnya',
        ],
        'menu_drawer_title' => 'Menu Lainnya',
    ],

    // SCR-B01 Dashboard Tenant Aktif (checkpoint 2.11)
    'dashboard' => [
        'title' => 'Dashboard',
        'banners' => [
            'audit_period' => 'Periode Stock Opname sedang berjalan — :audited dari :total ruangan sudah diaudit.',
            'pending_transfers' => 'Ada :count perpindahan antar tenant berstatus Tertahan yang menyangkut tenant ini.',
            'see_detail' => 'Lihat detail',
        ],
        'level1' => [
            'title' => 'Perlu Perhatian',
            'empty' => 'Tidak ada pekerjaan yang perlu ditindaklanjuti saat ini.',
            'see_all' => 'Lihat semua :total pekerjaan',
            'value_acquisition_label' => 'Nilai Perolehan',
            'value_book_label' => 'Nilai Buku',
            'notifications_empty' => 'Belum ada notifikasi terbaru.',
            'suspended_audit_empty' => 'Tidak ada sesi audit yang tertunda.',
        ],
        'blocks' => [
            'loading' => 'Memuat…',
            'see_all' => 'Lihat semua',
            'value' => [
                'title' => 'Nilai Aset',
            ],
            'depreciation' => [
                'title' => 'Penyusutan Tahunan',
                'book_label' => 'Jalur Pembukuan',
                'tax_label' => 'Jalur Pajak',
            ],
            'maintenance_expense' => [
                'title' => 'Pengeluaran Pemeliharaan',
            ],
            'report_shortcuts' => [
                'title' => 'Pintasan Laporan',
            ],
            'procurement_status' => [
                'title' => 'PO Aktif per Status',
                'empty' => 'Tidak ada PO aktif.',
            ],
            'stock_opname_progress' => [
                'title' => 'Progres Stock Opname',
                'rooms_not_started_label' => 'Belum dimulai',
            ],
            'child_item_due_dates' => [
                'title' => 'Tenggat Item Anak Tipe A',
                'empty' => 'Tidak ada tenggat yang mendekati atau lewat.',
            ],
            'active_loans' => [
                'title' => 'Peminjaman Aktif',
                'empty' => 'Tidak ada aset yang sedang dipinjamkan.',
            ],
            'asset_statistics' => [
                'title' => 'Statistik Aset',
                'zero_book_value_label' => 'Nilai buku 0',
                'new_this_month_label' => 'Baru bulan ini',
            ],
            'asset_counts' => [
                'title' => 'Jumlah Aset',
                'sets_label' => 'Set',
                'units_label' => 'Biji',
            ],
            'room_characteristics' => [
                'title' => 'Karakteristik Ruangan Perlu Perhatian',
                'empty' => 'Tidak ada ruangan yang perlu perhatian.',
            ],
            'maintenance_queue' => [
                'title' => 'Antrian Pemeliharaan',
                'empty' => 'Tidak ada aset yang perlu dipelihara.',
            ],
        ],
        'fixture_notice' => 'Data pada dashboard ini masih berupa data contoh (fixture) — belum tersambung ke data sesungguhnya.',
    ],

    // SCR-B02 Tugas Saya (checkpoint 2.12)
    'tasks' => [
        'title' => 'Tugas Saya',
        'empty' => 'Tidak ada pekerjaan tergantung.',
        'continue' => 'Lanjutkan',
        'fixture_notice' => 'Data pada Tugas Saya ini masih berupa data contoh (fixture) — belum tersambung ke data sesungguhnya.',
        'categories' => [
            'asset_draft' => 'Draft aset menggantung',
            'audit_session' => 'Sesi audit tergantung',
            'audit_finding' => 'Temuan audit belum ditutup',
            'follow_up' => 'Tindak lanjut belum ditangani',
            'po_signature' => 'PO menunggu tanda tangan dan unggah',
        ],
    ],

    // SCR-A06 Tanpa Wewenang (403)
    'forbidden' => [
        'title' => 'Tanpa Wewenang',
        'message' => 'Anda tidak memiliki wewenang untuk mengakses halaman ini. Hubungi Admin tenant bila menurut Anda ini keliru.',
        'back_to_dashboard' => 'Kembali ke Dashboard',
    ],

    // SCR-A07 Tidak Ditemukan (404)
    'not_found' => [
        'title' => 'Halaman Tidak Ditemukan',
        'message' => 'Halaman yang Anda tuju tidak ditemukan. Tautan mungkin sudah kedaluwarsa atau salah ketik.',
        'back_to_dashboard' => 'Kembali ke Dashboard',
    ],

];
