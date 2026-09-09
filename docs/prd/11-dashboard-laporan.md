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
| .xlsx _(baru v9.1)_ | Detail Pengeluaran — filterable per periode/tenant/kategori/jenis pekerjaan. Sumber gabungan: `asset_maintenances` + `asset_child_item_histories` |
