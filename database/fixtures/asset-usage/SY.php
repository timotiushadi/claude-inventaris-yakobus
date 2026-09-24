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
];
