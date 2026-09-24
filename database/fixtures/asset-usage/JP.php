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
];
