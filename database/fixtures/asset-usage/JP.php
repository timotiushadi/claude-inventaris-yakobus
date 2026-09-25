<?php

/*
 * Fixture pemakaian aset tenant JP -- keputusan K-2 Fase 3, pola ADR-0004.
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
    'master_units' => ['UNIT' => 41, 'SET' => 6, 'LEMBAR' => 3],

    // Checkpoint 3.2 -- SCR-L07 Status Aset.
    'master_statuses' => ['BAIK' => 64, 'RUSAK_RINGAN' => 4, 'RUSAK_BERAT' => 1, 'DIHAPUS' => 2],

    // Checkpoint 3.3a -- SCR-L01 Master Kategori. Kunci Sub-kategori =
    // "{kode induk}/{nama}"; angka Kategori Induk = jumlah anak-anaknya.
    'master_categories' => [
        '010/Kursi' => 22, '010/Meja' => 6, '030/Audio & Sound System' => 4, '030/Pendingin & Sirkulasi' => 3,
        '070/Perlengkapan Altar & Ibadat' => 14, '070/Jubah & Kain Liturgi' => 2, '100/Alat Kesehatan' => 1,
    ],

    // Checkpoint 3.3b -- SCR-L04 Jenis Barang. Kunci = "{kode induk}/{nama
    // Sub-kategori}/{nama}". Jenis Barang di-seed kosong (K-7); baris ini
    // hanya angka contoh untuk Jenis Barang yang dibuat pengguna.
    'master_items' => [
        '070/Perlengkapan Altar & Ibadat/Monstrans' => 1, '070/Perlengkapan Altar & Ibadat/Piala Misa' => 4, '030/Audio & Sound System/Speaker Aktif' => 5, '010/Kursi/Kursi Lipat' => 34,
    ],

    // Checkpoint 3.3b -- SCR-L05 Custom Field. Kunci = "{kunci kategori}/{nama
    // field}"; kunci kategori = kode (Induk) atau "{kode induk}/{nama Sub}".
    'category_custom_fields' => [
        '040/CCTV & Jaringan/Alamat IP' => 4, '070/Jubah & Kain Liturgi/Warna' => 3,
    ],

    // Checkpoint 3.4 -- master bertenant sederhana. Kunci = nama baris.
    // SCR-L14 Divisi Pengelola.
    'divisions' => ['Liturgi' => 44, 'Admin' => 6],

    // SCR-L08 Alasan Pemindahan.
    'master_transfer_reasons' => ['Kebutuhan Acara' => 5, 'Peminjaman' => 8, 'Penataan Ulang' => 2],

    // SCR-L11 Peminjam.
    'borrowers' => ['Internal — Tenant SY' => 4, 'Internal — Tenant AG' => 1],

    // Checkpoint 3.5 -- SCR-L09 Mitra, SCR-L10 Donatur (lihat catatan di
    // fixture SY).
    'partners' => ['CV Berkah Teknik' => 1, 'Toko Sumber Rejeki' => 0],
    'donors' => ['Keluarga Santoso' => 3, 'Bapak Hartono' => 0],

    // Checkpoint 3.6 -- Lokasi Utama & Ruangan (lihat catatan di fixture SY).
    'locations' => ['99-99' => 4],

    // Jenis Pekerjaan (tanpa layar, K-3): bagian tetap ada supaya pembacaan
    // fixture tidak melempar.
    'master_work_types' => ['Servis Rutin' => 4, 'Perbaikan' => 3],
];
