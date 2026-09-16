# 11 — Dashboard & Laporan

[← Index](README.md) · Terkait: [06-item-anak-penanda-aset.md](06-item-anak-penanda-aset.md) (statistik dua angka), [08-penyusutan.md](08-penyusutan.md), [09-audit-stock-opname.md](09-audit-stock-opname.md)

## FR-18 — Dashboard

- Total nilai aset: total nilai perolehan vs total nilai buku (jalur pembukuan).
- Penurunan nilai buku **tahunan** (mengikuti frekuensi perhitungan; tampilan bulanan ditiadakan sejak v7.0).
- Jumlah aset yang tidak disusutkan (bernominal 0 / nilai perolehan tidak diketahui).
- Jumlah aset **dua angka**: per set dan per biji (BR-75).
- Aset yang harus di-maintenance bulan berjalan; rekomendasi aset untuk PO rutin; pengingat aset melewati batas waktu pemeliharaan.
- Tenggat Item Anak Tipe A yang mendekati/melewati jatuh tempo.
- Daftar PO aktif per status; usulan status vendor menunggu persetujuan; Daftar Tindak Lanjut belum ditangani.
- Progres Periode Stock Opname berjalan: jumlah ruangan sudah/belum diaudit.
- Daftar Temuan Audit yang belum ditutup.
- Daftar aset sedang dipinjamkan, beserta peringatan peminjaman melewati tenggat.
- Jumlah aset per kategori, per Jenis Barang, per ruangan; distribusi status; aset bernilai buku 0; aset baru per bulan.
- Perpindahan antar tenant berstatus **Tertahan** yang menyangkut tenant aktif, di dashboard tenant asal maupun tenant tujuan (BR-175). Tiap tenant melihat sisinya sendiri dari catatan Buku Perpindahan, bukan tampilan gabungan lintas tenant. _(baru 16 Sep 2026)_

### Isi Dashboard Tambahan _(baru 16 Sep 2026)_

Tujuh isi berikut berasal dari [`docs/design/DASHBOARD_BLOCK_MAPPING.md`](../design/DASHBOARD_BLOCK_MAPPING.md) (Ratified 28 Agustus 2026) dan kini menjadi kebutuhan dashboard. Siapa melihat apa, beserta urutan tampilnya, tetap diatur berkas pemetaan itu.

| No | Isi | Penerima dalam pemetaan |
| --- | --- | --- |
| 1 | Antrian **Perlu Tanda Tangan**: PO fisik, draft BA Hibah Antar Tenant, draft BA Rekap Audit, dan draft BA Penghapusan yang menunggu tanda tangan pengguna, sebagai satu antrian | Romo |
| 2 | **Notifikasi terbaru** dalam bentuk ringkas, dengan tautan ke Pusat Notifikasi | Sekretariat |
| 3 | **Draft aset menggantung** di antrian Butuh Tindakan | Inventaris, Admin |
| 4 | **Ringkasan pengeluaran pemeliharaan** | Bendahara |
| 5 | **Jalur penyusutan pajak** berdampingan dengan jalur pembukuan, tidak pernah dijumlahkan menjadi satu angka | Bendahara |
| 6 | **Pintasan ke laporan** (FR-19) | Bendahara |
| 7 | **Karakteristik ruangan yang perlu perhatian** | Sarpras |

Isi dashboard tetap mengikuti tenant aktif dan wewenang pengguna: blok yang tidak berwenang tidak dirender.

## FR-19 — Laporan & Dokumen

| Format              | Isi                                                                                                                                               |
| ------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------- |
| .pdf                | Jadwal maintenance bulanan                                                                                                                        |
| .pdf                | Jumlah & total nominal aset baru per bulan                                                                                                        |
| .xlsx               | List data aset lengkap (kondisi, nilai buku) — filterable seluruh field                                                                           |
| .pdf                | Aset dengan nilai buku sudah 0                                                                                                                    |
| Cetak               | Purchase Order (kolom TTD Sarpras & Romo)                                                                                                         |
| Cetak               | Draft Konfirmasi Penyelesaian Pemeliharaan (TTD Vendor, M&E, Sarpras)                                                                             |
| Cetak               | Berita Acara Penghapusan draft (TTD Pelaksana, Inventaris, Sarpras, Romo)                                                                         |
| Cetak               | Berita Acara Rekap Audit per periode (TTD Auditor, Inventaris, Romo)                                                                              |
| Cetak               | Berita Acara Hibah Antar Tenant                                                                                                                   |
| Unduh               | QR Code Ruangan                                                                                                                                   |
| .pdf _(baru v9.1)_  | Rekap Pengeluaran Pemeliharaan & Item Anak Tipe A — ringkasan per bulan/kategori                                                                  |
| .xlsx _(baru v9.1)_ | Detail Pengeluaran — filterable per periode/kategori/jenis pekerjaan, **hanya tenant aktif** _(diubah 16 Sep 2026)_. Sumber gabungan: `asset_maintenances` + `asset_child_item_histories` |

## Perubahan dari MRD v9.5

Dicatat 16 September 2026. Keputusan diambil pemilik proyek sebelum sesi 8 audit UI Blueprint, dan tercatat lengkap di `docs/design/AUDIT_UIB.md` §8. Baris yang berubah diberi tanda _(baru/diubah 16 Sep 2026)_ di tempatnya.

| No | Bagian | Bunyi MRD v9.5 yang digantikan atau dilengkapi | Bunyi sekarang | Dasar keputusan |
| --- | --- | --- | --- | --- |
| 1 | FR-18 (isi dashboard) | Sebelas butir isi dashboard, tanpa antrian tanda tangan, notifikasi ringkas, draft menggantung, ringkasan pengeluaran, jalur pajak, pintasan laporan, dan karakteristik ruangan | Ketujuh isi dari berkas pemetaan blok dashboard menjadi kebutuhan dashboard | H-18 (pemetaan blok dashboard berkedudukan di bawah PRD dan isinya dinaikkan ke kebutuhan), menjawab temuan U-22 |
| 2 | FR-18 (perpindahan Tertahan) | BR-175 mewajibkan status Tertahan tampil di dashboard kedua tenant, tetapi FR-18 tidak mendaftarnya | Didaftar sebagai butir dashboard, dengan penegasan bahwa tiap tenant hanya melihat sisinya sendiri | Keputusan 15 September 2026 atas temuan U-42 (Buku Perpindahan dan status Tertahan mendapat blok dashboard sendiri); kalimat pendamainya di PRD-05 |
| 3 | FR-19 keluaran ke-12 (Detail Pengeluaran) | "filterable per periode/tenant/kategori/jenis pekerjaan" | Filter per tenant dicabut; laporan hanya mencakup tenant aktif, sesuai larangan laporan agregat lintas tenant di BR-167 | H-47 (filter per tenant dicabut), menjawab temuan U-80 |
