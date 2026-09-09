# PRD — Sistem Inventaris Aset Paroki St. Yakobus

Product Requirements Document, dipecah per modul. Sumber: **Master Requirement Document v9.5** (`docs/requirement/Master_Requirement_Sistem_Inventaris_Aset_St_Yakobus_v9_5.docx`) — bila ada perbedaan baca, dokumen sumber yang berlaku, **kecuali** ada ADR berstatus Accepted di `docs/adr/` yang secara eksplisit menggantikannya (lihat [docs/INDEX.md](../INDEX.md) §Source of Truth Priority).

Nomor **BR** (Business Rule), **FR** (Functional Requirement), **NFR** (Non-Functional Requirement) dipertahankan apa adanya lintas file agar tertelusuri ke dokumen sumber. Nomor BR bersifat stabil — aturan yang direvisi tetap memakai nomor lama; aturan yang dicabut ditandai `~~BR-xx~~ DICABUT`.

## Daftar Modul

| #   | File                                                                | Cakupan                                                                                    |
| --- | ------------------------------------------------------------------- | ------------------------------------------------------------------------------------------ |
| 00  | [overview.md](00-overview.md)                                       | Latar belakang, tujuan produk, ruang lingkup tenant, role, out-of-scope                    |
| 01  | [master-data-kategori-lokasi.md](01-master-data-kategori-lokasi.md) | Kategori 3 level, Custom Field, Lokasi & Ruangan, Penomoran, aturan penamaan (BR §3.1–3.2) |
| 02  | [master-status-aset.md](02-master-status-aset.md)                   | 8 status bawaan + 3 penanda perilaku + kondisi transaksi bukan-status                      |
| 03  | [perolehan-aset.md](03-perolehan-aset.md)                           | Input tunggal/massal/impor, QR Code, draft, nilai perolehan                                |
| 04  | [traceability-siklus-hidup.md](04-traceability-siklus-hidup.md)     | Aturan inti append-only, penggantian, penghapusan, hibah                                   |
| 05  | [pemindahan-aset.md](05-pemindahan-aset.md)                         | 4 bentuk pemindahan, peminjaman, antar tenant                                              |
| 06  | [item-anak-penanda-aset.md](06-item-anak-penanda-aset.md)           | Item Anak Tipe A/B, penanda Benda Sendiri/Wadah-Set                                        |
| 07  | [mitra-po-pemeliharaan.md](07-mitra-po-pemeliharaan.md)             | Master Mitra/Donatur/Peminjam, Purchase Order, sesi kerja vendor                           |
| 08  | [penyusutan.md](08-penyusutan.md)                                   | Penyusutan dua jalur (Pembukuan & Pajak)                                                   |
| 09  | [audit-stock-opname.md](09-audit-stock-opname.md)                   | Periode Stock Opname, sesi audit, Daftar Temuan                                            |
| 10  | [multi-tenant-user-akses.md](10-multi-tenant-user-akses.md)         | Pengelolaan user/role, akses lintas tenant, matriks kewenangan                             |
| 11  | [dashboard-laporan.md](11-dashboard-laporan.md)                     | Dashboard & laporan/ekspor                                                                 |
| 12  | [migrasi-data-lama.md](12-migrasi-data-lama.md)                     | Sumber migrasi, checklist cleansing                                                        |
| 13  | [non-functional-requirements.md](13-non-functional-requirements.md) | NFR-01 s/d NFR-16                                                                          |

## Dokumen Terkait (di luar PRD)

| Jenis                      | Lokasi                          | Isi                                                                           |
| -------------------------- | ------------------------------- | ----------------------------------------------------------------------------- |
| Arsitektur teknis          | `docs/architecture/overview.md` | Tech stack, data placement Central/Tenant DB, entity decisions (AD/DD)        |
| ADR                        | `docs/adr/`                     | Keputusan arsitektur signifikan yang berevolusi, dengan histori & konsekuensi |
| Desain UI/UX               | `docs/design/`                  | Turunan dari `UI_Blueprint_Inventaris_v9_5_UIB_v1_1.docx`                     |
| Dokumen sumber mentah      | `docs/requirement/`             | docx/pdf asli + ekstraksi teks                                                |
| Konteks proyek untuk agent | `CLAUDE.md` (root repo)         | Pointer index + konvensi kerja (bukan tempat requirement)                     |
