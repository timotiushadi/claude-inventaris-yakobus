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
        'asset_menu' => [
            'list' => 'Daftar Aset',
            'drafts' => 'Draft Aset',
            'create' => 'Catat Aset Baru',
            'bulk' => 'Input Massal',
            'invoice' => 'Dari Invoice',
            'import' => 'Impor Excel',
        ],
        'menu_drawer_title' => 'Menu Lainnya',
        'submenu_toggle' => 'Buka atau tutup :label',
    ],

    // Master Data -- pola dasar checkpoint 3.1: halaman pintu masuk, anak
    // menu, panel penegas jangkauan, dan tabel master baku (pola Figma Grup L).
    // Nama simpul dipakai bersama menu samping dan halaman pintu masuk.
    'master_data' => [
        'title' => 'Master Data',
        'subtitle' => 'Pilih data induk yang ingin dikelola. Yang tampil hanya data induk yang boleh Anda lihat.',
        'fixture_notice' => 'Jumlah pemakaian aset di layar ini masih berupa data contoh (fixture) — belum tersambung ke data aset sesungguhnya.',
        'entries' => [
            'categories' => 'Kategori & Custom Field',
            'units' => 'Satuan Hitung',
            'statuses' => 'Status Aset',
            'transfer_reasons' => 'Alasan Pemindahan',
            'partners' => 'Mitra',
            'donors' => 'Donatur',
            'borrowers' => 'Peminjam',
            'tax_groups' => 'Kelompok Pajak',
            'consumable_keywords' => 'Kata Kunci Barang Habis Pakai',
            'divisions' => 'Divisi Pengelola',
            'main_locations' => 'Lokasi Utama',
        ],
        'scope' => [
            'shared' => 'Berlaku bagi seluruh tenant.',
            'tenant' => 'Hanya tenant aktif.',
            'mixed' => 'Kategori Induk dan Sub-kategori berlaku bagi seluruh tenant; Jenis Barang hanya tenant aktif.',
        ],
        'table' => [
            'select_all' => 'Pilih semua baris',
            'select_row' => 'Pilih :label',
            'sort_by' => 'Urutkan menurut :column',
            'selected' => ':count dipilih',
            'discard' => 'Hapus',
            'discard_confirm_title' => 'Hapus :count data?',
            'discard_confirm_body' => 'Data yang dihapus hilang dari daftar, tetapi catatan lama yang memakainya tetap terbaca. Data yang masih dipakai tidak ikut dihapus — nonaktifkan saja bila tidak ingin dipakai lagi.',
            'cancel' => 'Batal',
            'empty' => 'Belum ada data.',
            'no_results' => 'Tidak ada data yang cocok dengan pencarian.',
            'edit_row' => 'Ubah :label',
        ],
        'flash' => [
            'saved' => 'Perubahan disimpan.',
            'discarded' => ':count data dihapus.',
            'discard_partial' => ':count data dihapus. Yang masih dipakai tidak ikut dihapus: :names. Nonaktifkan saja bila tidak ingin dipakai lagi.',
        ],
        'form' => [
            'cancel' => 'Batal',
            'save' => 'Simpan',
            'active' => 'Aktif',
            'active_hint' => 'Data nonaktif tidak muncul sebagai pilihan baru; data lama tetap tampil.',
            'discard' => 'Hapus',
            'discard_confirm_title' => 'Hapus :name?',
        ],
        'common' => [
            'active' => 'Aktif',
            'inactive' => 'Nonaktif',
            'yes' => 'Ya',
            'no' => 'Tidak',
        ],

        // SCR-L06 Master Satuan Hitung (checkpoint 3.2)
        'units' => [
            'title' => 'Master Satuan Hitung',
            'subtitle' => 'Mengelola daftar satuan yang dipakai di form aset.',
            'search' => 'Cari satuan...',
            'add' => 'Tambah Satuan',
            'add_title' => 'Tambah Satuan',
            'edit_title' => 'Ubah Satuan',
            'name' => 'Nama satuan',
            'status' => 'Status',
            'usage' => 'Jml. Pemakaian',
            'closed_list' => 'Satuan Hitung dipilih dari daftar ini, tidak diketik bebas.',
        ],

        // SCR-L07 Master Status Aset (checkpoint 3.2)
        'statuses' => [
            'title' => 'Master Status Aset',
            'subtitle' => 'Mengelola status aset dan penanda perilakunya.',
            'search' => 'Cari status...',
            'add' => 'Tambah Status',
            'add_title' => 'Tambah Status',
            'edit_title' => 'Ubah Status',
            'edit_system_title' => 'Ubah Status — status bawaan',
            'name' => 'Nama status',
            'kind' => 'Jenis',
            'system' => 'Bawaan',
            'custom' => 'Tambahan',
            'usage' => 'Jml. Aset',
            'flags_label' => 'Penanda perilaku (wajib diisi)',
            'flags' => [
                'dihitung_aset_aktif' => 'Dihitung Aset Aktif',
                'wajib_diaudit' => 'Wajib Diaudit',
                'mengunci_transaksi' => 'Mengunci Transaksi',
            ],
            'flag_meaning' => 'Dihitung Aset Aktif: ikut statistik & dashboard. Wajib Diaudit: wajib dipindai saat Stock Opname. Mengunci Transaksi: tidak dapat dipindah, dipelihara, atau diganti — tetapi tetap boleh dihapus atau dihibahkan. Penanda status bawaan dikunci.',
            'system_locked' => 'Penanda status bawaan dikunci supaya aturan audit dan statistik tidak berubah tanpa sengaja. Namanya tetap boleh diubah, dan status bawaan selalu aktif.',
            'footer' => 'Status bawaan & status yang sedang dipakai tidak dapat dihapus. Kondisi transaksi (PO aktif, dipinjamkan, hasil impor, hibah antar tenant) dan draft bukan status — daftarnya tertutup.',
        ],

        // SCR-L01-L03 Master Kategori, dua level pertama (checkpoint 3.3a)
        'categories' => [
            'title' => 'Master Kategori',
            'subtitle' => 'Mengelola kategori aset tiga tingkat: Kategori Induk, Sub-kategori, Jenis Barang.',
            'search' => 'Cari kategori...',
            'add_parent' => 'Tambah Kategori Induk',
            'add_sub' => 'Sub-kategori',
            'add_sub_label' => 'Tambah Sub-kategori di :name',
            'add_item' => 'Jenis Barang',
            'add_item_label' => 'Tambah Jenis Barang di :name',
            'custom_fields' => 'Custom Field',
            'custom_fields_label' => 'Atur Custom Field :name',
            'expand' => 'Buka atau tutup :name',
            'columns' => [
                'name' => 'Nama',
                'unit' => 'Satuan',
                'requires_photo' => 'Wajib Foto',
                'useful_life' => 'Umur Ekonomis',
                'tax_group' => 'Kelompok Pajak',
                'reviewed' => 'Review Pajak',
                'maintenance' => 'Jadwal Maint.',
                'usage' => 'Jml. Aset',
            ],
            'inherited_mark' => '(induk)',
            'inactive_mark' => '(nonaktif)',
            'years' => ':count tahun',
            'reviewed' => 'Ya',
            'not_reviewed' => 'Belum',
            'footer' => 'Nilai abu-abu bertanda (induk) diwarisi dari induknya. Klik nama untuk mengubah; "+ Jenis Barang" menambah Jenis Barang di tenant aktif (Admin dan Inventaris); "Custom Field" mengatur field tambahan kategori (Admin). Kategori yang masih punya Sub-kategori, Jenis Barang, Custom Field, atau dipakai aset tidak dapat dihapus.',
            'form' => [
                'add_parent_title' => 'Tambah Kategori Induk',
                'edit_parent_title' => 'Ubah Kategori Induk',
                'add_sub_title' => 'Tambah Sub-kategori',
                'edit_sub_title' => 'Ubah Sub-kategori',
                'code' => 'Kode (3 digit, kelipatan sepuluh)',
                'code_locked_hint' => 'Kode sudah dipakai pada nomor aset dan terkunci.',
                'code_note' => 'Kode kategori dipakai pada nomor aset dan tidak boleh diubah setelah terpakai.',
                'parent' => 'Kategori Induk',
                'name' => 'Nama Kategori',
                'sub_name' => 'Nama Sub-kategori',
                'unit' => 'Satuan Hitung',
                'unit_placeholder' => 'Pilih satuan',
                'requires_photo' => 'Wajib Foto',
                'useful_life' => 'Default Umur Ekonomis (tahun)',
                'tax_group' => 'Default Kelompok Pajak',
                'tax_group_placeholder' => 'Pilih Kelompok Pajak',
                'tax_group_option' => 'Kelompok :group (:years tahun)',
                'reviewed' => 'Penanda Review Kelompok Pajak',
                'maintenance' => 'Perlu Jadwal Maintenance',
                'inherit' => 'Ikuti induk',
                'inherit_hint' => 'Kosong / "Ikuti induk" berarti memakai nilai Kategori Induk.',
                'inherit_value' => 'Ikuti induk (:value)',
                'effective_title' => 'Nilai yang berlaku untuk aset baru',
                'effective_line' => ':label: :value — :source',
                'from_parent' => 'dari Kategori Induk',
                'from_sub' => 'dari Sub-kategori',
                'from_self' => 'dari Sub-kategori ini',
                'effective_note' => 'Urutan: nilai di aset > Sub-kategori > Kategori Induk. Nilai disalin ke aset saat aset dibuat.',
            ],
        ],

        // SCR-L04 Form Jenis Barang (checkpoint 3.3b)
        'items' => [
            'add_title' => 'Tambah Jenis Barang',
            'edit_title' => 'Ubah Jenis Barang',
            'category' => 'Sub-kategori',
            'category_fixed_hint' => 'Sub-kategori tidak dapat diganti. Salah taruh: nonaktifkan atau hapus, lalu buat ulang.',
            'name' => 'Nama Jenis Barang',
            'name_hint' => 'Nama yang persis sama (huruf besar/kecil dan spasi diabaikan) di Sub-kategori ini ditolak. Nonaktifkan dan Hapus hanya untuk Admin.',
            'effective_title' => 'Nilai yang berlaku untuk aset baru',
            'warning_title' => 'Periksa dulu sebelum menyimpan',
            'warning_similar' => 'Nama mirip Jenis Barang lain: ":name" (:path).',
            'warning_keyword' => 'Nama cocok kata kunci barang habis pakai: ":keyword". Barang habis pakai umumnya tidak dicatat sebagai aset.',
            'warning_note' => 'Ini peringatan saja. Bila memang benar, pilih Tetap simpan.',
            'save_anyway' => 'Tetap simpan',
        ],

        // SCR-L05 Custom Field per Kategori (checkpoint 3.3b)
        'custom_fields' => [
            'title' => 'Custom Field per Kategori',
            'subtitle' => 'Mendefinisikan field tambahan yang muncul di form aset. Hanya Admin.',
            'category' => 'Kategori',
            'search' => 'Cari field...',
            'add' => 'Tambah Field',
            'add_title' => 'Tambah Custom Field',
            'edit_title' => 'Ubah Custom Field',
            'back' => 'Kembali ke Master Kategori',
            'columns' => [
                'name' => 'Nama Field',
                'type' => 'Tipe Data',
                'required' => 'Wajib',
                'order' => 'Urutan',
                'usage' => 'Jml. Aset',
            ],
            'types' => [
                'text' => 'Teks',
                'number' => 'Angka',
                'date' => 'Tanggal',
                'boolean' => 'Ya/Tidak',
                'choice' => 'Pilihan',
            ],
            'choice_summary' => 'Pilihan (:options)',
            'form' => [
                'name' => 'Nama Field',
                'type' => 'Tipe Data',
                'type_placeholder' => 'Pilih tipe data',
                'type_locked' => 'Terkunci karena field ini sudah dipakai aset.',
                'options' => 'Pilihan (satu per baris)',
                'options_hint' => 'Hanya untuk tipe Pilihan: 2 sampai 20 pilihan, tiap pilihan paling banyak 64 huruf, tidak boleh kembar.',
                'required' => 'Wajib diisi',
                'order' => 'Urutan tampil',
                'order_hint' => 'Kosong: ditaruh di urutan terakhir.',
            ],
            'preview_title' => 'Pratinjau: field yang tampil di form aset kategori ini',
            'preview_from_parent' => '(dari Kategori Induk)',
            'preview_required_mark' => '*',
            'preview_empty' => 'Belum ada field. Form aset hanya menampilkan field standar.',
            'empty_title' => 'Belum ada Custom Field',
            'empty_body' => 'Kategori ini belum punya field tambahan. Form aset hanya menampilkan field standar (dan field dari Kategori Induk, bila ada).',
            'footer' => 'Tipe data terkunci bila field sudah dipakai aset; field yang sudah dipakai tidak dapat dihapus. Nama, urutan, dan wajib/opsional tetap dapat diubah. Field Kategori Induk dan Sub-kategori digabung; bila namanya sama, definisi Sub-kategori yang dipakai.',
        ],

        // SCR-L12 Referensi Kelompok Pajak (checkpoint 3.3a)
        'tax_groups' => [
            'title' => 'Referensi Kelompok Pajak',
            'subtitle' => 'Acuan masa manfaat pajak (PRD-08). Daftar tetap, tidak dapat diubah dari layar.',
            'group' => 'Kelompok Pajak',
            'useful_life' => 'Masa Manfaat',
            'group_name' => 'Kelompok :group',
            'years' => ':count tahun',
            'review_title' => 'Tinjauan per Kategori',
            'review_subtitle' => 'Kelompok pajak yang berlaku per Kategori Induk dan Sub-kategori, beserta status tinjauannya.',
            'search' => 'Cari kategori...',
            'category' => 'Nama',
            'reviewed' => 'Sudah Ditinjau',
            'reviewed_yes' => 'Ya',
            'reviewed_no' => 'Belum ditinjau',
            'review_label' => 'Sudah ditinjau: :name',
            'inherited_mark' => '(induk)',
            'footer' => 'Tanda "Sudah ditinjau" dicatat per kategori. Selain Admin hanya dapat melihat; Admin mencentang di kolom terakhir.',
        ],

        // SCR-L13 Master Kata Kunci Barang Habis Pakai (checkpoint 3.2)
        'consumable_keywords' => [
            'title' => 'Master Kata Kunci Barang Habis Pakai',
            'subtitle' => 'Menyiapkan peringatan lunak saat nama barang mirip barang habis pakai.',
            'search' => 'Cari kata kunci...',
            'add' => 'Tambah Kata Kunci',
            'add_title' => 'Tambah Kata Kunci',
            'edit_title' => 'Ubah Kata Kunci',
            'keyword' => 'Kata kunci',
            'status' => 'Status',
            'warning_only' => 'Sistem memberi peringatan, bukan larangan. Keputusan akhir tetap di tangan pencatat.',
        ],

        // SCR-L14 Master Divisi Pengelola (checkpoint 3.4)
        'divisions' => [
            'title' => 'Master Divisi Pengelola',
            'subtitle' => 'Mengelola divisi yang bertanggung jawab atas aset tenant ini.',
            'search' => 'Cari divisi...',
            'add' => 'Tambah Divisi',
            'add_title' => 'Tambah Divisi',
            'edit_title' => 'Ubah Divisi',
            'name' => 'Nama divisi',
            'status' => 'Status',
            'usage' => 'Jml. Pemakaian',
            'note' => 'Tenant JP hanya memiliki dua divisi: Liturgi dan Admin. Layar ini tidak membatasi jumlah divisi.',
        ],

        // SCR-L08 Master Alasan Pemindahan (checkpoint 3.4)
        'transfer_reasons' => [
            'title' => 'Master Alasan Pemindahan',
            'subtitle' => 'Mengelola pilihan alasan saat aset dipindahkan.',
            'search' => 'Cari alasan...',
            'add' => 'Tambah Alasan',
            'add_title' => 'Tambah Alasan Pemindahan',
            'edit_title' => 'Ubah Alasan Pemindahan',
            'name' => 'Alasan pemindahan',
            'status' => 'Status',
            'usage' => 'Jml. Pemakaian',
            'closed_list' => 'Alasan dipilih dari daftar ini, tidak diketik bebas.',
        ],

        // SCR-L11 Master Peminjam (checkpoint 3.4)
        'borrowers' => [
            'title' => 'Master Peminjam',
            'subtitle' => 'Daftar pihak yang dapat meminjam aset tenant ini.',
            'search' => 'Cari peminjam...',
            'add' => 'Tambah Peminjam',
            'add_title' => 'Tambah Peminjam',
            'edit_title' => 'Ubah Peminjam',
            'name' => 'Nama peminjam',
            'institution' => 'Instansi/Paroki asal',
            'phone' => 'Nomor telepon',
            'address' => 'Alamat',
            'status' => 'Status',
            'usage' => 'Jml. Pemakaian',
            'internal_note' => 'Entri "Internal — Tenant [Kode]" dipakai untuk pinjam antar tenant. Seluruh isian wajib diisi.',
            'view_only_note' => 'Anda hanya dapat melihat daftar ini. Perubahan dilakukan oleh Admin.',
        ],

        // SCR-L09 Master Mitra (BR-152, checkpoint 3.5)
        'partners' => [
            'title' => 'Master Mitra',
            'subtitle' => 'Daftar Supplier dan Vendor yang bekerja sama dengan gereja.',
            'search' => 'Cari mitra...',
            'add' => 'Tambah Mitra',
            'add_title' => 'Tambah Mitra',
            'edit_title' => 'Ubah Mitra',
            'name' => 'Nama Perusahaan',
            'role' => 'Peran',
            'role_supplier' => 'Supplier',
            'role_vendor' => 'Vendor',
            'role_both' => 'Keduanya',
            'work_category' => 'Kategori Pekerjaan',
            'work_category_hint' => 'Wajib diisi bila peran Vendor atau Keduanya.',
            'bank_account' => 'Nomor Rekening',
            'contact_pic' => 'Kontak PIC',
            'address' => 'Alamat',
            'status' => 'Status',
            'sy_only_note' => 'Hanya Admin tenant SY yang dapat mengelola Master Mitra (BR-152).',
            'view_only_note' => 'Anda hanya dapat melihat daftar ini. Perubahan dilakukan oleh Admin tenant SY.',
        ],

        // SCR-L10 Master Donatur (BR-151, checkpoint 3.5)
        'donors' => [
            'title' => 'Master Donatur',
            'subtitle' => 'Daftar donatur aset. SY melihat seluruh donatur; Stasi/Kapel hanya donatur yang pernah menyumbang ke tenant itu (BR-151).',
            'search' => 'Cari donatur...',
            'add' => 'Tambah Donatur',
            'add_title' => 'Tambah Donatur',
            'edit_title' => 'Ubah Donatur',
            'name' => 'Nama',
            'phone' => 'Nomor telepon',
            'address' => 'Alamat',
            'status' => 'Status',
            'anonymous_note' => 'Nama wajib; telepon dan alamat boleh dikosongkan (donasi anonim, BR-151).',
            'view_only_note' => 'Anda hanya dapat melihat daftar ini. Perubahan dilakukan oleh Admin.',
        ],

        // SCR-L15 Master Lokasi Utama (FR-03, BR-162, checkpoint 3.6)
        'main_locations' => [
            'title' => 'Master Lokasi Utama',
            'subtitle' => 'Mengelola pengelompokan lokasi tenant ini. Lokasi Utama tidak memiliki karakteristik, foto, maupun QR — data itu ada di tingkat Ruangan.',
            'search' => 'Cari lokasi utama...',
            'add' => 'Tambah',
            'add_title' => 'Tambah Lokasi Utama',
            'edit_title' => 'Ubah Lokasi Utama',
            'code' => 'Kode',
            'code_hint' => 'Dua digit kelipatan sepuluh (10, 20, ... 90). Kode bersifat global lintas tenant — kode yang sudah dipakai tenant lain akan ditolak.',
            'name' => 'Nama',
            'status' => 'Status',
            'room_count' => 'Jml. Ruangan',
            'usage' => 'Jml. Aset',
            'unknown_placeholder_note' => 'Kode 99 "Tidak Diketahui" adalah placeholder migrasi data lama (BR-159) dan tidak dapat ditambah lagi lewat layar ini.',
        ],
    ],

    // SCR-E01 Daftar Lokasi Utama (`location_list`), checkpoint 3.6. Dilihat
    // seluruh role (can:location.view) -- pengelolaan kode ada di menu
    // Master Data (SCR-L15, kunci `master_data.main_locations` di atas).
    'locations' => [
        'title' => 'Lokasi Utama',
        'subtitle' => 'Daftar pengelompokan lokasi tenant ini. Lokasi Utama tidak memiliki karakteristik, foto, maupun QR — lihat Ruangan untuk detailnya.',
        'code' => 'Kode',
        'name' => 'Nama',
        'room_count' => 'Jml. Ruangan',
        'asset_count' => 'Jml. Aset',
        'unknown_placeholder' => 'Tidak Diketahui',
        'empty' => 'Belum ada Lokasi Utama. Hubungi Admin untuk menambahkannya di Master Data.',
        'go_to_master' => 'Buka Master Lokasi Utama',
        'view_rooms' => 'Lihat Daftar Ruangan',
    ],

    // SCR-E02 Daftar Ruangan (`room_list`) + SCR-E04 Form Ruangan
    // (`room_form`), checkpoint 3.6. Melihat seluruh role, menambah Admin
    // saja (can:master.other.manage). SCR-E03/E05/E06/E07 menyusul 3.7.
    'rooms' => [
        'title' => 'Daftar Ruangan',
        'subtitle' => 'Menelusuri ruangan tenant ini beserta jumlah aset di dalamnya.',
        'search' => 'Cari ruangan...',
        'filter_main_location' => 'Lokasi Utama',
        'filter_status' => 'Status',
        'filter_all' => 'Semua',
        'add' => 'Tambah Ruangan',
        'add_title' => 'Tambah Ruangan',
        'edit_title' => 'Ubah Ruangan',
        'room_number' => 'Nomor Ruangan',
        'name' => 'Nama Ruangan',
        'main_location' => 'Lokasi Utama',
        'code' => 'Kode Sub-lokasi',
        'code_hint' => 'Dibangkitkan sistem, kelipatan sepuluh — boleh diubah.',
        'photo' => 'Foto',
        'status' => 'Status',
        'usage' => 'Jml. Aset',
        'unknown_placeholder_note' => 'Ruangan "Tidak Diketahui" adalah placeholder migrasi data lama (BR-159) yang masih berisi aset perlu diverifikasi.',
        'deactivate_warning' => 'Ruangan nonaktif tidak akan muncul sebagai tujuan pemindahan aset.',

        // SCR-E03 Detail Ruangan (checkpoint 3.7)
        'detail_title' => 'Detail Ruangan',
        'tab_characteristics' => 'Karakteristik',
        'tab_assets' => 'Daftar Aset',
        'tab_qr' => 'QR Ruangan',
        'tab_history' => 'Riwayat Perubahan',
        'manage_characteristics' => 'Kelola Karakteristik',
        'download_qr' => 'Unduh QR',
        'start_audit' => 'Mulai Audit',
        'start_audit_disabled_note' => 'Tombol ini sengaja belum aktif — modul Audit/Stock Opname belum dibangun. Audit tidak pernah dimulai otomatis, termasuk lewat scan QR (BR-58).',
        'assets_placeholder' => 'Daftar Aset di ruangan ini belum tersedia — modul Aset dibangun di fase berikutnya.',
    ],

    // SCR-E05 Kelola Karakteristik Ruangan (checkpoint 3.7)
    'room_characteristics' => [
        'title' => 'Kelola Karakteristik Ruangan',
        'empty' => 'Belum ada karakteristik dicatat untuk ruangan ini.',
        'add_row' => 'Tambah Baris',
        'name' => 'Nama',
        'quantity' => 'Jumlah',
        'unit' => 'Satuan',
        'notes' => 'Keterangan',
        'save' => 'Simpan',
    ],

    // SCR-E06 Riwayat Perubahan Ruangan (checkpoint 3.7, BR-22)
    'room_history' => [
        'empty' => 'Belum ada riwayat perubahan.',
        'actor' => 'Diubah oleh',
    ],

    // SCR-E07 QR Ruangan -- tab di Detail Ruangan (checkpoint 3.7)
    'room_qr' => [
        'note' => 'QR ini berisi tautan ke halaman ruangan, bukan nomor polos — jangan dicetak terpisah dari halaman tujuannya.',
        'preview_alt' => 'Pratinjau kode QR Ruangan',
        'link_label' => 'Tautan',
        'generate_error' => 'QR gagal dibuat.',
        'retry' => 'Coba Lagi',
    ],

    // SCR-D02 Halaman QR Ruangan -- placeholder tujuan tautan QR (checkpoint
    // 3.7, keputusan K-5). Layar lapangan sungguhan menyusul Grup D.
    'qr_room_placeholder' => [
        'title' => 'Halaman QR Ruangan',
        'coming_soon' => 'Fitur ini akan tersedia setelah Halaman QR Ruangan (layar lapangan) dibuat.',
        'room_label' => 'Ruangan',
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
        'fixture_notice' => 'Sebagian data pada Tugas Saya masih berupa data contoh (fixture). Draft aset sudah memakai data sesungguhnya.',
        'asset_draft_label' => 'Draft :name — belum bernomor',
        'categories' => [
            'asset_draft' => 'Draft aset menggantung',
            'audit_session' => 'Sesi audit tergantung',
            'audit_finding' => 'Temuan audit belum ditutup',
            'follow_up' => 'Tindak lanjut belum ditangani',
            'po_signature' => 'PO menunggu tanda tangan dan unggah',
        ],
    ],

    // Kanal 3 -- pita draft (FOUNDATION.md §4, UI Blueprint §4.4/§4.5).
    'draft_banner' => [
        'label' => 'DRAFT',
        'text' => 'Belum bernomor · QR terbit setelah finalisasi · Tidak dihitung pada statistik dan tidak masuk audit',
    ],

    // Pembeda draft vs final (UI Blueprint §4.5).
    'draft' => [
        'no_number' => 'Belum bernomor',
        'qr_pending' => 'QR terbit setelah draft difinalkan.',
        'actions' => [
            'continue' => 'Lanjutkan Isi',
            'finalize' => 'Finalkan',
            'discard' => 'Buang Draft',
        ],
    ],

    // SCR-C02 Daftar Draft Aset (checkpoint 4.2a).
    'asset_drafts' => [
        'title' => 'Draft Aset',
        'unnamed' => 'tanpa nama',
        'notice' => [
            'excluded' => 'Draft tidak dihitung pada statistik dan tidak masuk audit. Nomor aset dan QR baru terbit setelah draft difinalkan.',
        ],
        'columns' => [
            'name' => 'Nama sementara',
            'category' => 'Kategori',
            'created_by' => 'Dibuat oleh',
            'created_at' => 'Tanggal dibuat',
            'age' => 'Umur draft',
            'actions' => 'Aksi',
        ],
        'bulk_units' => '(massal, :count unit)',
        'age_days' => ':count hari',
        'stale' => 'Menggantung lebih dari 1 bulan',
        'stale_banner' => ':count draft menggantung lebih dari 1 bulan. Lanjutkan atau buang supaya daftar tetap rapi.',
        'empty' => 'Tidak ada draft tertunda.',
        'create' => 'Catat Aset Baru',
        'discard_confirm_title' => 'Buang draft ini?',
        'discard_confirm_text' => 'Isian dan foto draft akan dihapus. Belum ada nomor aset yang terbit, jadi tidak ada nomor yang terbuang.',
        'discard_cancel' => 'Batal',
        'flash' => [
            'saved' => 'Draft tersimpan.',
            'discarded' => 'Draft dibuang.',
        ],
    ],

    // SCR-C04 Catat Aset — Input Tunggal (checkpoint 4.2a). Langkah unggah
    // invoice (SCR-C07) menyusul di checkpoint 4.2b.
    'asset_create' => [
        'title' => 'Catat Aset Baru',
        'edit_title' => 'Lanjutkan Draft Aset',
        'step' => 'Langkah :current dari :total',
        'steps' => [
            'item' => 'Data barang',
            'value' => 'Nilai',
            'photo' => 'Foto',
            'review' => 'Tinjau',
        ],
        'invoice_start' => 'Punya invoice? Mulai dari invoice supaya rinciannya terbaca otomatis.',
        'invoice_link' => 'Catat dari Invoice',
        'fields' => [
            'category' => 'Kategori',
            'subcategory' => 'Sub-kategori',
            'item' => 'Jenis Barang',
            'name_note' => 'Keterangan tambahan',
            'name_note_hint' => 'Boleh kosong. Nama aset tetap mengikuti Jenis Barang (BR-01).',
            'brand' => 'Merek',
            'model_type' => 'Tipe',
            'serial_number' => 'Nomor seri',
            'serial_number_hint' => 'Boleh kosong bila barang memang tidak punya nomor seri.',
            'acquired_date' => 'Tanggal perolehan',
            'acquired_date_hint' => 'Wajib lengkap, antara 1 Januari 1950 sampai hari ini.',
            'room' => 'Ruangan',
            'division' => 'Divisi Pengelola',
            'unit_type' => 'Bentuk barang',
            'unit_types' => [
                'benda_sendiri' => 'Benda Sendiri',
                'wadah_set' => 'Wadah/Set',
            ],
            'custom_fields' => 'Data khusus kategori',
            'purchase_price' => 'Harga barang (Rp)',
            'other_costs' => 'Biaya lain-lain (Rp)',
            'other_costs_hint' => 'Ongkos kirim, pemasangan, dan sejenisnya.',
            'other_costs_hint_bulk' => 'Total untuk seluruh unit (ongkos kirim, pemasangan, dan sejenisnya). Dibagi rata ke tiap unit; sisa pembulatan masuk ke unit pertama.',
            'purchase_price_per_unit' => 'Harga barang per unit (Rp)',
            'quantity' => 'Jumlah unit',
            'quantity_hint' => 'Paling banyak :max unit dalam sekali simpan.',
            'acquisition_value' => 'Nilai perolehan',
            'total' => 'Nilai perolehan',
            'acquisition_source' => 'Sumber perolehan',
            'sources' => [
                'pembelian' => 'Pembelian',
                'donasi' => 'Donasi',
            ],
            'invoice_number' => 'Nomor nota',
            'purchase_date' => 'Tanggal pembelian',
            'supplier' => 'Mitra (Supplier)',
            'donor' => 'Donatur',
            'donor_hint' => 'Boleh kosong untuk donasi anonim.',
            'useful_life' => 'Umur ekonomis (tahun)',
            'tax_group' => 'Kelompok Pajak',
            'from_category' => 'Terisi dari kategori; boleh diubah.',
            'photos' => 'Foto aset',
            'photos_required' => 'Kategori ini wajib foto.',
            'photos_optional' => 'Foto boleh menyusul untuk kategori ini.',
            'photos_hint' => 'Foto dikecilkan otomatis sebelum diunggah. Paling banyak :max foto.',
            'add_photo' => 'Tambah foto',
            'primary_photo' => 'Foto utama',
            'make_primary' => 'Jadikan utama',
            'remove_photo' => 'Hapus',
            'yes' => 'Ya',
            'no' => 'Tidak',
        ],
        'placeholders' => [
            'choose' => 'Pilih…',
            'choose_category_first' => 'Pilih kategori dulu',
            'choose_subcategory_first' => 'Pilih sub-kategori dulu',
            'day' => 'Tgl',
            'month' => 'Bln',
            'year' => 'Tahun',
        ],
        'consumable_warning' => 'Nama Jenis Barang ini cocok dengan kata kunci barang habis pakai (:keywords). Pastikan barang ini memang aset, bukan barang habis pakai. Keputusan tetap di tangan Anda.',
        'add_item_type' => 'Tambah Jenis Barang',
        'add_item_type_title' => 'Tambah Jenis Barang',
        'bulk_title' => 'Catat Aset — Input Massal',
        'bulk' => [
            'too_many' => 'Jumlah unit harus berupa angka 1 sampai :max. Lebih dari itu, bagi menjadi beberapa kali simpan.',
            'units_title' => 'Rincian per unit',
            'units_hint' => 'Nomor seri, ruangan, dan data khusus kategori boleh berbeda per unit; Merek, Tipe, dan foto sama untuk semua unit. Kolom kosong mengikuti nilai umum.',
            'same_room' => 'Ikut ruangan di atas',
            'unit_label' => 'unit :number',
            'same_value' => 'ikut umum: :value',
            'same_general' => 'ikut nilai umum',
            'custom_fields_shared' => 'Data khusus kategori (nilai umum untuk semua unit)',
            'custom_fields_hint' => 'Isi yang sama untuk semua unit. Bila ada unit yang berbeda (mis. alamat IP), isi kolomnya di tabel Rincian per unit; kolom yang dikosongkan mengikuti nilai umum ini.',
            'cost_title' => 'Pembagian nilai perolehan per unit',
            'cost_hint' => 'Biaya lain-lain dibagi rata ke :count unit. Sisa pembulatan dibebankan pada unit pertama supaya jumlahnya tetap persis.',
        ],
        'add_partner' => 'Tambah Mitra',
        'add_partner_title' => 'Tambah Mitra (Supplier)',
        'add_partner_hint' => 'Mitra baru berlaku untuk seluruh tenant dan langsung terpilih sebagai supplier aset ini.',
        'review' => [
            'title' => 'Periksa sebelum menyimpan',
            'empty_value' => '—',
        ],
        'actions' => [
            'back' => 'Kembali',
            'next' => 'Lanjut',
            'save_draft' => 'Simpan sebagai Draft',
            'finalize' => 'Finalkan',
        ],
        'error_summary' => ':count isian perlu diperbaiki.',
    ],

    // SCR-C07 Unggah Invoice & Hasil Baca dan SCR-C08 Pemilahan Item Invoice
    // (checkpoint 4.2b, ADR-0011).
    'asset_stickers' => [
        'title' => 'Cetak Stiker QR',
        'lead' => 'Stiker dicetak pada kertas A4. QR berisi nomor aset polos sehingga terbaca alat pemindai apa pun tanpa internet.',
        'notice_once' => 'Stiker cukup ditempel sekali seumur aset dan tidak perlu dicetak ulang saat aset dipindahkan (BR-130). Cetak ulang hanya bila stiker rusak atau hilang; setiap pencetakan dicatat.',
        'notice_duty' => 'Penempelan stiker menjadi tanggung jawab Inventaris. Sistem tidak menyediakan penanda "sudah ditempel".',
        'empty' => 'Belum ada aset yang dipilih untuk dicetak. Pilih aset dari Daftar Aset, atau cetak dari layar hasil finalisasi aset.',
        'settings' => 'Pengaturan cetak',
        'size' => 'Ukuran stiker',
        'size_option' => ':size × :size cm',
        'columns' => 'Stiker per baris',
        'per_sheet' => ':count stiker per lembar, :sheets lembar untuk :assets aset.',
        'selected' => 'Aset terpilih',
        'never_printed' => 'Belum pernah dicetak',
        'last_printed' => 'Terakhir dicetak :at oleh :by (:count kali)',
        'preview' => 'Pratinjau lembar cetak',
        'print' => 'Cetak',
        'log_failed' => 'Riwayat cetak gagal dicatat, tetapi jendela cetak tetap dibuka. Coba catat ulang dengan menekan Cetak lagi bila perlu.',
        'qr_failed' => 'QR gagal dibuat.',
        'retry' => 'Coba Lagi',
        'label' => [
            'acquired' => 'Diperoleh',
            'division' => 'Divisi',
            'location' => 'Lokasi',
            'room' => 'Ruangan',
        ],
    ],

    'asset_invoice' => [
        'title' => 'Catat Aset dari Invoice',
        'step' => 'Langkah :current dari :total',
        'steps' => [
            'upload' => 'Unggah invoice',
            'review' => 'Periksa hasil baca',
            'split' => 'Pilah item',
        ],
        'privacy' => [
            'title' => 'Pemberitahuan pengiriman data',
            'text' => 'Isi invoice yang Anda unggah (nama pemasok, nomor nota, nominal) dikirim ke Google (Gemini) untuk dibaca otomatis. Pada layanan gratis yang dipakai saat ini, isi tersebut dapat dipakai Google untuk memperbaiki produknya. Jangan unggah invoice yang memuat data pribadi atau rahasia. Anda selalu bisa mengisi manual tanpa mengunggah.',
        ],
        'upload' => [
            'label' => 'Berkas invoice',
            'hint' => 'Foto (JPG, PNG) atau PDF, paling besar :max MB.',
            'submit' => 'Unggah dan baca',
            'reading' => 'Sedang membaca invoice…',
            'manual' => 'Lewati, isi manual',
            'disabled_notice' => 'Pembacaan otomatis belum aktif (kunci Gemini belum diisi). Berkas tetap dapat diunggah; isi rinciannya secara manual.',
            'too_many' => 'Terlalu sering membaca invoice. Tunggu sebentar lalu coba lagi.',
            'failed' => 'Berkas gagal diunggah. Periksa jenis dan ukurannya.',
        ],
        'review' => [
            'retry' => 'Coba baca lagi',
            'retrying' => 'Membaca…',
            'retry_failed' => 'Masih belum berhasil dibaca (layanan pembaca sedang sibuk). Coba lagi sebentar, atau isi manual.',
            'not_read' => 'Invoice tidak dapat dibaca otomatis. Isi rinciannya manual di bawah; invoice tetap terlihat di samping.',
            'confirm_notice' => 'Hasil baca wajib diperiksa dan dikonfirmasi sebelum diteruskan. Tidak ada yang tersimpan sebelum Anda melanjutkan.',
            'invoice_preview' => 'Pratinjau invoice',
            'invoice_number' => 'Nomor nota',
            'purchase_date' => 'Tanggal nota',
            'supplier' => 'Pemasok (terbaca)',
            'supplier_hint' => 'Hanya sebagai petunjuk. Mitra dipilih dari master saat melengkapi draft.',
            'total' => 'Nilai invoice (Rp)',
            'lines' => 'Rincian invoice',
            'line_name' => 'Uraian',
            'line_quantity' => 'Jumlah',
            'line_amount' => 'Jumlah harga (Rp)',
            'add_line' => 'Tambah baris',
            'remove_line' => 'Hapus baris',
            'next' => 'Lanjut memilah',
        ],
        'split' => [
            'kind' => 'Diperlakukan sebagai',
            'details_title' => 'Merek, tipe, dan nomor seri (tebakan dari invoice, boleh diubah)',
            'brand' => 'Merek',
            'model_type' => 'Tipe',
            'serial_numbers' => 'Nomor seri',
            'serial_numbers_hint' => 'Pisahkan dengan koma bila lebih dari satu unit. Bila jumlahnya tidak sama dengan jumlah unit, nomor seri dikosongkan dan diisi di draft.',
            'asset' => 'Jadikan Aset',
            'other_cost' => 'Biaya Lain-lain',
            'summary_title' => 'Ringkasan',
            'total_asset' => 'Total aset',
            'total_other' => 'Total biaya lain-lain',
            'total_sum' => 'Jumlah pilihan',
            'total_invoice' => 'Nilai invoice',
            'mismatch' => 'Nilai invoice belum terisi atau tidak valid. Periksa kembali di langkah sebelumnya.',
            'short' => 'Ada nominal yang kurang :amount dibanding nilai invoice. Biasanya karena PPN, ongkos kirim, atau biaya lain di bagian bawah nota belum dimasukkan sebagai baris. Periksa lagi nota Anda, lalu tambahkan barisnya sampai jumlah pilihan sama dengan nilai invoice.',
            'over' => 'Jumlah pilihan lebih besar :amount dari nilai invoice. Periksa apakah ada baris yang terhitung dua kali, atau diskon yang belum dikurangkan.',
            'add_gap_line' => 'Tambah baris selisih',
            'gap_line_name' => 'PPN / biaya lain (selisih)',
            'no_asset' => 'Pilih minimal satu baris untuk dijadikan aset.',
            'units_notice' => 'Akan dibuat :count draft aset (satu per unit). Biaya lain-lain dibagi rata ke seluruh draft, sisa pembulatan masuk ke draft pertama.',
            'too_many' => 'Paling banyak :max unit dalam satu kali simpan.',
            'back' => 'Kembali',
            'submit' => 'Buat draft',
        ],
        'flash' => [
            'drafts_created' => ':count draft aset dibuat dari invoice. Lengkapi Jenis Barang, ruangan, dan divisi pada tiap draft.',
        ],
    ],

    // SCR-C06 Impor Excel (checkpoint 4.3b, BR-124--126, G-16, G-18).
    'asset_import' => [
        'title' => 'Impor Excel',
        'step' => 'Langkah :current dari :total',
        'stages' => [
            'upload' => 'Unggah berkas',
            'mapping' => 'Pemetaan kolom',
            'results' => 'Hasil validasi',
        ],
        'cancel' => 'Batalkan',
        'upload' => [
            'notice' => 'Isi templat sesuai Sub-kategori barangnya, lalu unggah kembali. Maksimal :max baris per sekali impor (gabungan seluruh sheet). Aset tanpa foto akan ditandai "Hasil Impor - Foto Belum Lengkap" dan dapat dilengkapi kemudian.',
            'download_template' => 'Unduh templat Excel',
            'label' => 'Berkas Excel (.xlsx) yang sudah diisi',
            'submit' => 'Unggah',
            'uploading' => 'Sedang membaca berkas…',
            'failed' => 'Berkas gagal diunggah. Periksa jenis dan ukurannya, lalu coba lagi.',
        ],
        'mapping' => [
            'exceeds_max' => 'Berkas berisi :total baris, melebihi batas :max baris per sekali impor. Pisahkan jadi beberapa berkas, lalu impor bertahap.',
            'unknown_category' => 'Sub-kategori sheet ":sheet" tidak dikenali atau sudah tidak aktif',
            'row_count' => ':count baris data',
            'column_header' => 'Kolom pada berkas',
            'mapped_to' => 'Dipetakan ke',
            'ignore' => '-- Abaikan --',
            'submit' => 'Validasi',
        ],
        'results' => [
            'summary' => ':passed baris lolos, :failed baris gagal.',
            'download_failures' => 'Unduh baris gagal (dengan alasan) untuk diperbaiki',
            'row' => 'Baris',
            'reasons' => 'Alasan gagal',
            'confirm' => 'Konfirmasi & Simpan :count Aset',
        ],
        'flash' => [
            'done' => ':count aset dibuat dari impor Excel. Silakan cetak stikernya.',
            'nothing_to_import' => 'Tidak ada baris yang lolos validasi untuk disimpan.',
        ],
    ],

    // SCR-C09 Konfirmasi Finalisasi (checkpoint 4.2a).
    'asset_finalize' => [
        'title' => 'Konfirmasi Finalisasi',
        'notice' => [
            'permanent' => 'Nomor aset terbit permanen dan tidak pernah dipakai ulang, walau aset ini nanti batal dipakai. Pastikan jumlah barang sudah benar sebelum menekan Finalkan.',
        ],
        'bulk_notice' => ':count nomor aset akan terbit berurutan sekaligus. Sesudah itu Anda diarahkan ke Cetak Stiker.',
        'flash' => [
            'bulk_done' => ':count aset terbit. Silakan cetak stikernya.',
        ],
        'number_preview' => 'Perkiraan nomor',
        'number_preview_hint' => 'Nomor urut ditetapkan saat Finalkan ditekan.',
        'problems_title' => 'Draft belum lengkap. Lengkapi dulu sebelum difinalkan:',
        'fields' => [
            'item' => 'Jenis Barang',
            'category' => 'Kategori',
            'name_note' => 'Keterangan',
            'quantity' => 'Jumlah unit',
            'custom_fields' => 'Data khusus kategori',
            'brand' => 'Merek',
            'model_type' => 'Tipe',
            'serial_number' => 'Nomor seri',
            'acquired_date' => 'Tanggal perolehan',
            'room' => 'Ruangan',
            'division' => 'Divisi Pengelola',
            'unit_type' => 'Bentuk barang',
            'purchase_price' => 'Harga barang',
            'other_costs' => 'Biaya lain-lain',
            'acquisition_source' => 'Sumber perolehan',
            'supplier' => 'Mitra (Supplier)',
            'donor' => 'Donatur',
            'photos' => 'Foto',
            'photo_count' => ':count foto',
        ],
        'actions' => [
            'continue' => 'Lanjutkan Isi',
            'finalize' => 'Finalkan',
        ],
        'result' => [
            'title' => 'Aset Terbit',
            'lead' => 'Nomor aset dan QR sudah terbit. Status awal aset adalah :status.',
            'number' => 'Nomor aset',
            'status' => 'Status awal',
            'qr' => 'QR aset',
            'qr_failed' => 'QR gagal dibuat di peramban ini.',
            'sticker_pending' => 'Tempel stiker QR pada barangnya. Penempelan menjadi tanggung jawab Inventaris.',
            'print_sticker' => 'Cetak Stiker QR',
            'another' => 'Catat Aset Baru',
            'drafts' => 'Ke Draft Aset',
        ],
    ],

    // Kanal 1 -- badge status (FOUNDATION.md §4). Kelompok dihitung dari tiga
    // penanda perilaku, bukan dari nama status (BR-165); teksnya hanya untuk
    // pembaca layar supaya makna kelompok tidak bergantung pada warna.
    'status_badge' => [
        'group' => [
            'aktif' => 'aktif',
            'terkunci' => 'terkunci',
            'keluar' => 'keluar dari pembukuan',
        ],
    ],

    // Kanal 2 -- chip kondisi transaksi (PRD-02, daftar tertutup BR-170).
    'condition_chip' => [
        'on_loan' => 'Sedang Dipinjamkan',
        'imported_without_photo' => 'Hasil Impor — Foto Belum Lengkap',
    ],

    // SCR-C01 Daftar Aset (checkpoint 4.4a).
    'asset_list' => [
        'title' => 'Daftar Aset',
        'create' => 'Catat Aset Baru',
        'draft_ribbon' => ':count draft aset menunggu difinalkan.',
        'draft_ribbon_link' => 'Buka Draft Aset',
        'search' => 'Cari nomor atau nama aset',
        'search_label' => 'Pencarian',
        'filters' => [
            'title' => 'Filter',
            'category' => 'Kategori Induk',
            'subcategory' => 'Sub-kategori',
            'item' => 'Jenis Barang',
            'room' => 'Ruangan',
            'room_search' => 'Cari ruangan...',
            'room_all' => 'Semua ruangan',
            'room_empty' => 'Ruangan tidak ditemukan.',
            'room_empty_detail' => '0 ruangan',
            'room_hint' => 'Gulir untuk ruangan lainnya (:count ruangan)',
            'room_results' => ':count hasil',
            'room_selected' => 'Ruangan: :room',
            'division' => 'Divisi',
            'status' => 'Status',
            'source' => 'Sumber perolehan',
            'year_from' => 'Tahun perolehan dari',
            'year_to' => 'sampai',
            'unit' => 'Bentuk barang',
            'condition' => 'Kondisi transaksi',
            'all' => 'Semua',
            'apply' => 'Terapkan',
            'reset' => 'Atur Ulang Filter',
        ],
        'source' => [
            'pembelian' => 'Pembelian',
            'donasi' => 'Donasi',
        ],
        'unit' => [
            'benda_sendiri' => 'Benda Sendiri',
            'wadah_set' => 'Wadah/Set',
        ],
        'columns' => [
            'select' => 'Pilih',
            'photo' => 'Foto',
            'number' => 'Nomor aset',
            'name' => 'Jenis Barang',
            'category' => 'Kategori',
            'room' => 'Ruangan',
            'division' => 'Divisi',
            'status' => 'Status',
            'value' => 'Nilai buku',
        ],
        'sort_by' => 'Urutkan menurut :column',
        'no_photo' => 'Foto belum ada',
        'select_row' => 'Pilih aset :number',
        'select_page' => 'Pilih semua aset di halaman ini',
        'selected_count' => ':count aset dipilih',
        'clear_selection' => 'Batalkan Pilihan',
        'print_sticker' => 'Cetak Stiker',
        'range' => ':from–:to dari :total aset',
        'page' => 'Halaman :page dari :last',
        'previous' => 'Sebelumnya',
        'next' => 'Berikutnya',
        'empty' => 'Belum ada aset tercatat. Mulai dengan Catat Aset Baru, atau minta Admin mengimpor aset dari Excel.',
        'empty_readonly' => 'Belum ada aset tercatat di tenant ini. Aset dicatat oleh Admin, Inventaris, atau Sie Sarpras; hubungi salah satunya bila menurut Anda seharusnya sudah ada.',
        'no_results' => 'Tidak ada aset yang cocok dengan pencarian atau filter. Ubah kata kunci, atau atur ulang filter.',
        'value_note' => 'Nilai buku jalur pembukuan; nilai buku pajak ada di Detail Aset.',
    ],

    // SCR-C03 Detail Aset (checkpoint 4.4a).
    'asset_detail' => [
        'title' => 'Detail Aset',
        'back' => 'Kembali ke Daftar Aset',
        'print_sticker' => 'Cetak Stiker',
        'edit' => 'Edit',
        'no_photo' => 'Foto belum ada',
        // Belum dipakai; dipakai dialog Ubah Status (SCR-C16) yang menunggu rancangan Figma.
        'no_photo_note' => 'Aset ini belum punya foto.',
        'tabs' => [
            'summary' => 'Ringkasan & Custom Field',
            'child_a' => 'Item Anak Tipe A',
            'child_b' => 'Item Anak Tipe B',
            'schedule' => 'Jadwal Pemeliharaan',
            'status_history' => 'Riwayat Status',
            'movement_history' => 'Riwayat Pemindahan',
            'maintenance_history' => 'Riwayat Pemeliharaan',
            'depreciation_history' => 'Riwayat Penyusutan',
            'files' => 'Foto & Dokumen',
        ],
        'placeholder' => [
            'child_a' => 'Belum ada Item Anak Tipe A (kewajiban berjadwal seperti STNK atau pajak). Bagian ini terisi setelah fitur Item Anak tersedia.',
            'child_b' => 'Belum ada Item Anak Tipe B (komponen fisik seperti ban serep). Bagian ini terisi setelah fitur Item Anak tersedia.',
            'schedule' => 'Belum ada jadwal pemeliharaan. Aset tanpa jadwal tidak muncul sebagai rekomendasi pemeliharaan; jadwal dapat diisi setelah fitur Pemeliharaan tersedia.',
            'movement_history' => 'Belum ada catatan pemindahan. Riwayat terisi setelah fitur Pemindahan tersedia.',
            'maintenance_history' => 'Belum ada catatan pemeliharaan. Riwayat terisi setelah fitur Pemeliharaan tersedia.',
            'depreciation_history' => 'Belum ada catatan penyusutan. Riwayat terisi setelah fitur Penyusutan tersedia.',
        ],
        'sections' => [
            'identity' => 'Identitas',
            'location' => 'Lokasi dan Pengelola',
            'acquisition' => 'Perolehan',
            'values' => 'Nilai',
            'custom_fields' => 'Custom Field',
        ],
        'fields' => [
            'name' => 'Jenis Barang',
            'name_note' => 'Keterangan',
            'brand' => 'Merek',
            'model_type' => 'Tipe',
            'serial_number' => 'Nomor seri',
            'category' => 'Kategori',
            'unit' => 'Bentuk barang',
            'main_location' => 'Lokasi Utama',
            'room' => 'Ruangan',
            'division' => 'Divisi Pengelola',
            'acquired' => 'Tanggal perolehan',
            'source' => 'Sumber perolehan',
            'invoice_number' => 'Nomor nota',
            'purchase_date' => 'Tanggal pembelian',
            'recorded_at' => 'Dicatat pada',
            'purchase_price' => 'Harga barang',
            'other_costs' => 'Biaya lain-lain',
            'acquisition_value' => 'Nilai perolehan',
            'book_value_accounting' => 'Nilai buku pembukuan',
            'book_value_tax' => 'Nilai buku pajak',
            'useful_life_years' => 'Umur ekonomis',
            'tax_group' => 'Kelompok Pajak',
        ],
        'years' => ':count tahun',
        'empty_value' => '—',
        'no_custom_fields' => 'Kategori aset ini tidak punya Custom Field yang terisi.',
        'files' => [
            'photos' => 'Foto',
            'no_photos' => 'Belum ada foto. Foto dapat ditambahkan lewat Edit Aset.',
            'invoice' => 'Invoice',
            'invoice_saved' => 'Berkas invoice tersimpan.',
            'invoice_none' => 'Tidak ada berkas invoice.',
        ],
    ],

    // SCR-C14 Riwayat Status Aset (checkpoint 4.4a). Linimasa hanya-tambah
    // (S-04): tidak ada teks tombol ubah/hapus di sini, sengaja.
    'asset_status_history' => [
        'title' => 'Riwayat Status',
        'append_only' => 'Riwayat hanya bertambah. Baris yang sudah tercatat tidak dapat diubah atau dihapus.',
        'empty' => 'Belum ada perubahan status. Status berubah lewat Ubah Status, audit, atau proses penghapusan, hibah, dan penggantian; setiap perubahan tercatat di sini.',
        'transition' => ':from → :to',
        'by' => 'oleh :name',
        'source_label' => 'Sumber',
        'source' => [
            'manual' => 'Manual',
            'audit' => 'Audit',
            'vendor_proposal' => 'Usulan vendor disetujui',
        ],
        'note_label' => 'Catatan',
        'recorded' => 'Aset dicatat pada :date. Linimasa dimulai dari perubahan status pertama.',
    ],

    // SCR-C16 Ubah Status Aset (checkpoint 4.4a, issue #125). Teks mengikuti
    // rancangan Figma frame C16 yang disetujui pemilik proyek.
    'asset_status_change' => [
        'trigger' => 'Ubah Status',
        'title' => 'Ubah Status Aset — :number',
        'subtitle' => 'Perubahan status di luar sesi audit.',
        'current_status' => 'Status Saat Ini',
        'new_status' => 'Status Baru',
        'status_placeholder' => 'Pilih status baru',
        'note' => 'Catatan (wajib)',
        'note_placeholder' => 'Jelaskan alasan perubahan status...',
        'preview_title' => 'Pratinjau Akibat Status Terpilih',
        'counts_as_active' => 'Dihitung sebagai Aset Aktif',
        'must_be_audited' => 'Wajib Diaudit',
        'locks_transactions' => 'Mengunci Transaksi',
        'yes' => 'Ya',
        'no' => 'Tidak',
        'locking_warning' => 'Status baru mengunci transaksi: aset tidak dapat dipindahkan, dipelihara, maupun diganti selama berstatus ini. Pencatatan penghapusan dan hibah tetap dapat dilakukan.',
        'cancel' => 'Batal',
        'save' => 'Simpan',
        'saving' => 'Menyimpan…',
        'flash' => [
            'saved' => 'Status aset diperbarui dan tercatat di Riwayat Status.',
        ],
    ],

    // SCR-C11 Edit Aset (checkpoint 4.4b). Teks mengikuti rancangan Figma
    // (Default, Dibatasi, Galat Validasi, Data Diubah Orang Lain) yang disetujui pemilik proyek.
    'asset_edit' => [
        // Nomor aset dirender terpisah (font mono) di halaman, jadi judul tanpa :number.
        'title' => 'Edit Aset',
        'head_title' => 'Edit Aset',
        'subtitle' => 'Nomor aset, kategori, ruangan, dan status tidak dapat diubah dari layar ini.',
        'sections' => [
            'identity' => 'Identitas Aset',
            'identity_note' => 'Tidak dapat diubah dari layar ini',
            'item' => 'Data Barang',
            'acquisition' => 'Perolehan',
            'values' => 'Nilai',
            'values_note' => 'Baca-saja',
            'custom_fields' => 'Isian Kategori',
            'photos' => 'Foto',
            'source' => 'Sumber Perolehan',
        ],
        'fields' => [
            'asset_number' => 'Nomor Aset',
            'room' => 'Ruangan',
            'room_note' => 'Dipindahkan lewat Pemindahan.',
            'category' => 'Kategori Induk',
            'category_note' => 'Kode kategori tercantum di nomor aset.',
            'subcategory' => 'Sub-kategori',
            'item' => 'Jenis Barang',
            'name_note' => 'Catatan Nama',
            'serial_number' => 'Nomor Seri',
            'division' => 'Divisi',
            'unit_type' => 'Bentuk Barang',
            'unit_types' => [
                'benda_sendiri' => 'Benda Sendiri',
                'wadah_set' => 'Wadah / Set',
            ],
            'acquired_date' => 'Tanggal Perolehan',
            'acquired_date_hint' => 'Aset hasil impor boleh hanya berisi tahun.',
            'supplier' => 'Mitra Supplier',
            'invoice_number' => 'Nomor Nota',
            'purchase_date' => 'Tanggal Beli',
            'donor' => 'Donatur',
            'inactive_suffix' => '(nonaktif)',
        ],
        'add_item_type' => '+ Tambah Jenis Barang',
        'add_partner' => '+ Tambah Mitra',
        'locked_field' => 'Terkunci',
        'restricted' => [
            'title' => 'Aset berstatus :status: hanya data keterangan yang dapat diubah.',
            'detail' => 'Jenis Barang, tanggal perolehan, Divisi, Benda Sendiri/Wadah-Set, dan data pembelian dikunci.',
            'field_note' => 'Dikunci selama aset berstatus :status.',
        ],
        'values' => [
            'notice' => 'Nilai tidak dapat diubah dari layar Edit. Perubahan nilai dan hitung ulang nilai buku tersedia setelah modul Penyusutan ada.',
            // Label ketujuh baris mengambil kunci `asset_detail.fields.*` dan
            // `asset_detail.years` supaya sama persis dengan Detail Aset.
            'empty' => '—',
        ],
        'photos' => [
            'hint' => 'Paling banyak :max foto. Foto dikecilkan otomatis sebelum diunggah.',
            'required' => 'Kategori ini wajib foto; foto terakhir tidak dapat dihapus.',
            'last_locked' => 'Foto terakhir tidak dapat dihapus karena kategori ini wajib foto. Tambahkan foto pengganti lebih dulu.',
            'add' => '+ Tambah Foto',
        ],
        'errors' => [
            'summary' => ':count isian perlu diperbaiki.',
            'stale_title' => 'Data aset sudah diubah orang lain.',
            'stale_detail' => 'Isian Anda belum tersimpan. Muat ulang untuk melihat perubahan terbaru, lalu ulangi perubahan Anda.',
        ],
        'actions' => [
            'back' => 'Kembali',
            'save' => 'Simpan',
            'saving' => 'Menyimpan…',
            'reload' => 'Muat Ulang',
        ],
        'flash' => [
            'saved' => 'Perubahan aset disimpan.',
        ],
    ],

    // Teks komponen dasar bersama (dialog, sheet) yang bukan milik satu layar.
    // Dibacakan pembaca layar, jadi tetap wajib bahasa Indonesia (ADR-0010).
    'component' => [
        'close' => 'Tutup',
    ],

    // Remah roti halaman Aset (checkpoint 4.4b, utang dilunasi #127). Diberikan
    // sebagai kunci teks lewat `titleKey`; komponen Breadcrumbs yang menerjemahkan.
    'asset_breadcrumb' => [
        'asset' => 'Aset',
        'list' => 'Daftar Aset',
        'detail' => 'Detail Aset',
        'edit' => 'Edit Aset',
        'create' => 'Catat Aset Baru',
        'finalized' => 'Aset Terbit',
        'invoice' => 'Dari Invoice',
        'stickers' => 'Cetak Stiker QR',
        'drafts' => 'Draft Aset',
        'finalize' => 'Konfirmasi Finalisasi',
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

    // SCR-M01-M05 Pengguna & Akses, checkpoint 3.8 (FR-21). Admin saja.
    // Tabel Daftar Pengguna memakai kunci generik `master_data.table.*`
    // (empty/no_results/dst.) lewat komponen MasterTable yang sama.
    'users' => [
        'index' => [
            'title' => 'Pengguna & Akses',
            'subtitle' => 'Seluruh akun sistem. Ringkasan akses di bawah hanya menampilkan tenant tempat Anda sendiri memegang role Admin.',
            'search' => 'Cari nama atau email...',
            'add' => 'Tambah Pengguna',
            'column_name' => 'Nama',
            'column_email' => 'Email',
            'column_status' => 'Status',
            'column_roles' => 'Akses',
            'status_active' => 'Aktif',
            'status_inactive' => 'Nonaktif',
        ],

        'form' => [
            'create_title' => 'Tambah Pengguna',
            'edit_title' => 'Ubah Pengguna',
            'name' => 'Nama',
            'email' => 'Email',
            'temporary_password' => 'Kata Sandi Sementara',
            'temporary_password_confirmation' => 'Ulangi Kata Sandi Sementara',
            'is_active' => 'Aktif',
            'no_access_notice' => 'Akun baru belum memiliki akses ke tenant mana pun sampai diberi role.',
            'must_change_password_notice' => 'Pengguna wajib mengganti kata sandi sementara ini saat masuk pertama kali.',
            'identity_history_notice' => 'Perubahan nama dan email dicatat riwayatnya.',
            'save' => 'Simpan',
            'cancel' => 'Batal',
        ],

        // SCR-M03 Beri Akses per Gereja
        'role_grant' => [
            'title' => 'Beri Akses',
            'subtitle' => 'Pilih gereja (tenant) dan role untuk :name. Satu baris untuk satu tenant.',
            'tenant' => 'Gereja (Tenant)',
            'role' => 'Role',
            'no_reachable_tenants' => 'Anda tidak memegang role Admin di tenant mana pun, jadi tidak dapat memberi akses.',
            'no_addable_tenants' => 'Pengguna ini sudah memiliki akses di seluruh tenant yang Anda kelola.',
            'save' => 'Simpan',
            'cancel' => 'Batal',
            'skip_for_now' => 'Lewati dulu',
            'errors' => [
                'tenant_out_of_reach' => 'Anda tidak memegang role Admin di tenant ini.',
                'already_granted' => 'Pengguna sudah punya role di tenant ini. Gunakan Ganti Role di Detail Pengguna untuk mengubahnya.',
            ],
        ],

        // SCR-M05 Detail Pengguna, termasuk bagian SCR-M04 Cabut Role /
        // Nonaktifkan / Aktifkan Kembali (keputusan sesi ini: ditaruh di
        // layar ini, bukan layar tersendiri).
        'detail' => [
            'title' => 'Detail Pengguna',
            'identity_heading' => 'Identitas',
            'status_active' => 'Aktif',
            'status_inactive' => 'Nonaktif',
            'edit_identity' => 'Ubah Nama/Email',
            'access_heading' => 'Akses per Gereja',
            'add_access' => 'Tambah Akses',
            'no_access' => 'Belum ada akses yang diberikan, atau tidak ada baris dalam jangkauan Anda.',
            'column_tenant' => 'Gereja (Tenant)',
            'column_role' => 'Role',
            'column_granted_at' => 'Sejak',
            'change_role' => 'Ganti Role',
            'revoke_role' => 'Cabut Role',
            'deactivate' => 'Nonaktifkan Akun',
            'reactivate' => 'Aktifkan Kembali',
            'deactivate_confirm_title' => 'Nonaktifkan akun :name?',
            'deactivate_confirm_body' => 'Seluruh akses ke semua tenant hilang sekaligus. Akun tidak dihapus — jejak riwayat tetap terbaca dan dapat diaktifkan kembali kapan saja.',
            'reactivate_confirm_title' => 'Aktifkan kembali akun :name?',
            'reactivate_confirm_body' => 'Akses yang pernah diberikan sebelumnya (baris di atas) berlaku kembali.',
            'revoke_confirm_title' => 'Cabut akses :name di :tenant?',
            'revoke_confirm_body' => 'Akses ke tenant ini hilang. Akses di tenant lain tidak terpengaruh.',
            'change_role_title' => 'Ganti Role di :tenant',
            'change_role_current' => 'Role saat ini',
            'change_role_new' => 'Role baru',
            'cancel' => 'Batal',
            'confirm' => 'Konfirmasi',
            'no_status_reach_notice' => 'Nonaktifkan/Aktifkan Kembali hanya tersedia bila Anda memegang role Admin di seluruh tenant tempat pengguna ini punya akses.',
            'role_history_heading' => 'Riwayat Perubahan Akses',
            'identity_history_heading' => 'Riwayat Perubahan Identitas',
            'no_history' => 'Belum ada riwayat.',
            'event_granted' => 'Diberikan',
            'event_revoked' => 'Dicabut',
            'event_reactivated' => 'Diaktifkan kembali',
            'event_role_changed' => 'Diganti',
            'field_name' => 'Nama',
            'field_email' => 'Email',
        ],

        'role_change' => [
            'errors' => [
                'not_granted' => 'Pengguna ini tidak memegang role apa pun di tenant ini.',
                'same_role' => 'Role baru harus berbeda dari role sekarang.',
            ],
        ],

        'flash' => [
            'created' => 'Akun berhasil dibuat.',
            'updated' => 'Perubahan disimpan.',
            'role_granted' => 'Akses diberikan.',
            'role_changed' => 'Role diganti.',
            'role_revoked' => 'Akses dicabut.',
            'deactivated' => 'Akun dinonaktifkan.',
            'reactivated' => 'Akun diaktifkan kembali.',
        ],
    ],

    'photo_zoom' => [
        'title' => 'Foto Aset — :code',
        'title_room' => 'Foto Ruangan — :code',
        'title_plain' => 'Foto Aset',
        'title_room_plain' => 'Foto Ruangan',
        'counter' => 'Foto :n dari :total',
        'close' => 'Tutup',
        'previous' => 'Sebelumnya',
        'next' => 'Berikutnya',
        'open' => 'Perbesar foto',
        'open_n' => 'Perbesar foto :n',
        'open_asset' => 'Perbesar foto :name',
        'description' => 'Gunakan tombol Sebelumnya dan Berikutnya untuk berpindah foto, dan Esc atau Tutup untuk menutup.',
        'primary' => 'Foto utama',
        'hint_desktop' => 'Tekan Esc, atau klik di luar foto, untuk menutup. Panah kiri dan kanan berpindah foto.',
        'hint_mobile' => 'Ketuk di luar foto untuk menutup',
        'alt' => 'Foto :n',
    ],

];
