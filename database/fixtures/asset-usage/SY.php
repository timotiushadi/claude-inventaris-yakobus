<?php

/*
 * Fixture pemakaian aset tenant SY -- keputusan K-2 Fase 3, pola ADR-0004.
 * Dibaca {@see \App\Support\MasterData\FixtureAssetUsageProvider} selama
 * ASSET_USAGE_DATA_SOURCE=fixture.
 *
 * Bentuk: ['nama_tabel_master' => ['KUNCI_ALAMI' => jumlah_aset, ...]].
 * Angka sengaja berbeda per tenant. Setiap checkpoint yang membangun layar
 * master menambah bagian tabelnya sendiri di ketiga berkas tenant.
 *
 * Kunci alami = kolom `code` master (keputusan 3.2-C1). Kode yang tidak
 * tercantum dibaca nol.
 */

return [
    // Checkpoint 3.2 -- SCR-L06 Satuan Hitung.
    'master_units' => ['UNIT' => 212, 'BUAH' => 57, 'SET' => 34, 'PASANG' => 8],

    // Checkpoint 3.2 -- SCR-L07 Status Aset.
    'master_statuses' => ['BAIK' => 481, 'RUSAK_RINGAN' => 22, 'RUSAK_BERAT' => 6, 'HILANG' => 3, 'DALAM_PROSES_PENGHAPUSAN' => 2, 'DIHAPUS' => 11, 'DIHIBAHKAN' => 1, 'NONAKTIF_DIGANTI' => 2],

    // Checkpoint 3.3a -- SCR-L01 Master Kategori. Kunci Sub-kategori =
    // "{kode induk}/{nama}"; aset hanya menempel pada Sub-kategori, jadi
    // angka Kategori Induk = jumlah anak-anaknya (dihitung, tidak ditulis).
    'master_categories' => [
        '010/Kursi' => 96, '010/Meja' => 41, '010/Lemari/Rak & Penyimpanan' => 38, '010/Tempat Tidur & Kasur' => 12,
        '020/Tekstil Ruangan' => 9,
        '030/Audio & Sound System' => 18, '030/Visual & Proyeksi' => 7, '030/Pendingin & Sirkulasi' => 15,
        '030/Komputer & Peripheral' => 26, '030/Telekomunikasi' => 3,
        '040/CCTV & Jaringan' => 11, '050/Peralatan Produksi Konten' => 6, '060/Alat Musik Liturgi' => 5,
        '070/Perlengkapan Altar & Ibadat' => 64, '070/Dekorasi & Devosionalia' => 29,
        '070/Buku Liturgi & Arsip Sakramen' => 12, '070/Jubah & Kain Liturgi' => 7,
        '080/Perlengkapan Kantor & Ruang' => 21, '090/Peralatan Dapur & Rumah Tangga' => 17,
        '100/Alat Keselamatan' => 8, '110/Peralatan Kerja' => 4, '130/Kendaraan & Alat Angkut' => 1,
    ],

    // Checkpoint 3.3b -- SCR-L04 Jenis Barang. Kunci = "{kode induk}/{nama
    // Sub-kategori}/{nama}". Jenis Barang di-seed kosong (K-7); baris ini
    // hanya angka contoh untuk Jenis Barang yang dibuat pengguna.
    'master_items' => [
        '070/Perlengkapan Altar & Ibadat/Monstrans' => 3, '070/Perlengkapan Altar & Ibadat/Piala Misa' => 9, '030/Audio & Sound System/Speaker Aktif' => 12, '010/Kursi/Kursi Lipat' => 60,
    ],

    // Checkpoint 3.3b -- SCR-L05 Custom Field. Kunci = "{kunci kategori}/{nama
    // field}"; kunci kategori = kode (Induk) atau "{kode induk}/{nama Sub}".
    'category_custom_fields' => [
        '040/CCTV & Jaringan/Alamat IP' => 11, '130/Plat Nomor' => 1, '070/Jubah & Kain Liturgi/Warna' => 7,
    ],

    // Checkpoint 3.4 -- master bertenant sederhana. Kunci = nama baris.
    // SCR-L14 Divisi Pengelola.
    'divisions' => ['Liturgi' => 210, 'Admin' => 96],

    // SCR-L08 Alasan Pemindahan.
    'master_transfer_reasons' => ['Kebutuhan Acara' => 14, 'Penataan Ulang' => 9, 'Perbaikan' => 6, 'Peminjaman' => 22, 'Lainnya' => 2],

    // SCR-L11 Peminjam.
    'borrowers' => ['Internal — Tenant JP' => 5, 'Internal — Tenant AG' => 3],

    // Checkpoint 3.5 -- SCR-L09 Mitra, SCR-L10 Donatur. Kunci = nama baris.
    // Kolom pemakaian tidak dirender di layar ini (UI Blueprint tidak
    // memuatnya); bagian ini hanya menghindari RuntimeException fixture saat
    // baris dibuang (BR-09, {@see \App\Models\Concerns\IsMasterData}).
    'partners' => ['CV Berkah Teknik' => 6, 'Toko Sumber Rejeki' => 3],
    'donors' => ['Keluarga Santoso' => 9, 'Bapak Hartono' => 2],

    // Checkpoint 3.6 -- SCR-L15/E01/E02 Lokasi Utama & Ruangan. Kunci Ruangan
    // = "{kode Lokasi Utama}-{kode sub-lokasi}"; Lokasi Utama sendiri tidak
    // pernah ditempeli aset (dibaca dari agregat Ruangan-nya, bukan kunci
    // langsung). Hanya Ruangan placeholder "99-99" yang di-seed sampai Admin
    // menambah Ruangan sungguhan lewat SCR-E04 -- angka ini mewakili aset
    // migrasi lama yang lokasinya belum dapat diverifikasi (BR-159).
    'locations' => ['99-99' => 14],

    // Jenis Pekerjaan (tanpa layar, K-3): bagian tetap ada supaya pembacaan
    // fixture tidak melempar.
    'master_work_types' => ['Servis Rutin' => 18, 'Perbaikan' => 11, 'Pembersihan' => 7],
];
