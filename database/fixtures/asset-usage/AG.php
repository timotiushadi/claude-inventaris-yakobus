<?php

/*
 * Fixture pemakaian aset tenant AG -- keputusan K-2 Fase 3, pola ADR-0004.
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
    'master_units' => ['UNIT' => 18, 'BUAH' => 9],

    // Checkpoint 3.2 -- SCR-L07 Status Aset.
    'master_statuses' => ['BAIK' => 27, 'RUSAK_RINGAN' => 2, 'HILANG' => 1],

    // Checkpoint 3.3a -- SCR-L01 Master Kategori. Kunci Sub-kategori =
    // "{kode induk}/{nama}"; angka Kategori Induk = jumlah anak-anaknya.
    'master_categories' => [
        '010/Kursi' => 9, '030/Audio & Sound System' => 2, '070/Perlengkapan Altar & Ibadat' => 8,
        '070/Dekorasi & Devosionalia' => 3, '110/Peralatan Kerja' => 2,
    ],

    // Checkpoint 3.3b -- SCR-L04 Jenis Barang. Kunci = "{kode induk}/{nama
    // Sub-kategori}/{nama}". Jenis Barang di-seed kosong (K-7); baris ini
    // hanya angka contoh untuk Jenis Barang yang dibuat pengguna.
    'master_items' => [
        '070/Perlengkapan Altar & Ibadat/Piala Misa' => 2, '030/Audio & Sound System/Speaker Aktif' => 3, '010/Kursi/Kursi Lipat' => 18,
    ],

    // Checkpoint 3.3b -- SCR-L05 Custom Field. Kunci = "{kunci kategori}/{nama
    // field}"; kunci kategori = kode (Induk) atau "{kode induk}/{nama Sub}".
    'category_custom_fields' => [
        '040/CCTV & Jaringan/Alamat IP' => 0, '130/Plat Nomor' => 2,
    ],

    // Checkpoint 3.4 -- master bertenant sederhana. Kunci = nama baris.
    // SCR-L14 Divisi Pengelola.
    'divisions' => ['Liturgi' => 19, 'Admin' => 8],

    // SCR-L08 Alasan Pemindahan.
    'master_transfer_reasons' => ['Kebutuhan Acara' => 3, 'Perbaikan' => 1, 'Peminjaman' => 4],

    // SCR-L11 Peminjam.
    'borrowers' => ['Internal — Tenant SY' => 2, 'Internal — Tenant JP' => 1],

    // Checkpoint 3.5 -- SCR-L09 Mitra, SCR-L10 Donatur (lihat catatan di
    // fixture SY).
    'partners' => ['CV Berkah Teknik' => 0, 'Toko Sumber Rejeki' => 1],
    'donors' => ['Keluarga Santoso' => 0, 'Bapak Hartono' => 1],

    // Checkpoint 3.6 -- Lokasi Utama & Ruangan (lihat catatan di fixture SY).
    'locations' => ['99-99' => 2],

    // Jenis Pekerjaan (tanpa layar, K-3): bagian tetap ada supaya pembacaan
    // fixture tidak melempar.
    'master_work_types' => ['Servis Rutin' => 2, 'Pembersihan' => 1],
];
