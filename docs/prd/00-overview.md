# 00 — Overview

[← Index](README.md)

## Latar Belakang

Pencatatan aset dilakukan manual di Excel ("Rekap Data Inventaris per 11 April 2026", ±1.635 baris). Masalah terbukti dari data:

| Masalah                                   | Bukti dari Data Eksisting                                                           |
| ----------------------------------------- | ----------------------------------------------------------------------------------- |
| Kategorisasi terlalu general              | 686 variasi nama barang untuk ±1.635 baris (647 nama unik setelah normalisasi)      |
| Status tidak sinkron dengan kejadian riil | ID 153 & 160 tertulis lokasi "DIHIBAHKAN" namun Status tetap "Baik"                 |
| Data ganda antar salinan kerja            | Sheet "Copy": 1.755 baris (vs 1.635 utama), 218 ID terduplikasi                     |
| Tidak ada validasi input                  | Mobilitas 4 variasi ejaan; Tahun Perolehan berisi "214", "13", "2908", "20010", "0" |
| Pencatatan terlewat                       | 99 ID terduplikasi & 100 baris tanpa ID; ada gap ID tanpa keterangan                |
| Data teknis tergabung 1 kolom             | Aset IT: alamat IP tercampur di kolom Deskripsi, tidak dapat difilter               |
| Nominal jarang terisi                     | Hanya ±10% baris (162/1.635) punya nilai perolehan                                  |

## Tujuan Produk

- Digitalisasi siklus hidup aset penuh: pencatatan → pemindahan → pemeliharaan → penyusutan → penggantian → penghapusan.
- Traceability penuh (append-only), menutup celah data ganda & status tak sinkron.
- Master data berjenjang 3 level menggantikan penamaan bebas.
- Audit/stock opname via QR code dengan penutupan periode terkontrol.
- Multi-tenant (Paroki mengawasi Stasi & Kapel) dengan isolasi data.
- Pengadaan jasa vendor via Purchase Order terdokumentasi.

## Ruang Lingkup Tenant

| Kode   | Nama               | Jenis          | Karakteristik                                                                                                      |
| ------ | ------------------ | -------------- | ------------------------------------------------------------------------------------------------------------------ |
| **SY** | Paroki St. Yakobus | Paroki (Induk) | Set divisi lengkap. User SY **dapat diberi** role di JP/AG — tidak otomatis, wajib baris eksplisit (BR-59, BR-167) |
| **JP** | Kapel John Paul II | Kapel          | Struktur sederhana — hanya 2 divisi: Liturgi & Admin                                                               |
| **AG** | Stasi Agustinus    | Stasi          | Set divisi lengkap sama seperti Paroki                                                                             |

## Role Pemangku Kepentingan

| Role                           | Peran Utama                                                                                                                                        |
| ------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Admin**                      | Kelola master data, user, role, kategori, lokasi, status, vendor. Membuka Periode Stock Opname                                                     |
| **Inventaris**                 | Operator harian. Satu-satunya yang membuka sesi kerja vendor, menyetujui usulan status vendor, menindak Daftar Tindak Lanjut & Daftar Temuan Audit |
| **Sie Sarpras**                | Menugaskan Inventaris (administratif). Penandatangan wajib PO & Draft Konfirmasi Pemeliharaan                                                      |
| **Bendahara**                  | Lihat dashboard & laporan keuangan aset                                                                                                            |
| **Sekretariat**                | Lihat dashboard & laporan; penerima notifikasi utama                                                                                               |
| **Romo (Kepala Paroki)**       | Penandatangan wajib BA Penghapusan, PO, BA Rekap Audit di **seluruh tenant**                                                                       |
| **Auditor**                    | Internal per tenant. Jalankan audit, ubah status aset saat audit, tanda tangan BA Rekap Audit                                                      |
| **Vendor** (bukan role sistem) | Akses via token sesi kerja, tanpa akun login                                                                                                       |

Detail matriks kewenangan per aksi: lihat [10-multi-tenant-user-akses.md](10-multi-tenant-user-akses.md).

## Di Luar Lingkup (Out of Scope)

- Pemeliharaan/perbaikan bangunan (lampu mati, kloset bocor).
- Proses keuangan lanjutan setelah pencatatan status bayar & invoice PO.
- Perbandingan/tender penawaran vendor.
- Tanda tangan digital — seluruh dokumen resmi TTD fisik lalu di-scan.
- Approval berjenjang dalam sistem untuk pemindahan/pemeliharaan/penghapusan.
- Migrasi otomatis dari sistem lama `si.parokisaya.com` — berkas Excel adalah **satu-satunya** sumber migrasi resmi (lihat [12-migrasi-data-lama.md](12-migrasi-data-lama.md)).

## Status Dokumen

v9.5 adalah **CURRENT DEVELOPMENT BASELINE**. Seluruh Open Question (OQ-01 s/d OQ-21) **tertutup** — tidak ada keputusan desain yang menggantung, hanya action item lapangan non-blocking (lihat [12-migrasi-data-lama.md](12-migrasi-data-lama.md) §Action Items).
