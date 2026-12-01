# Documentation Index

# Sistem Inventaris Aset Gereja

## Source of Truth Priority

Gunakan urutan berikut ketika mengambil keputusan:

1. Accepted ADR
2. Current PRD
3. Dashboard Block Mapping (`docs/design/DASHBOARD_BLOCK_MAPPING.md`) — hanya untuk isi dashboard per role
4. UI/UX Blueprint
5. Architecture Overview
6. Design Foundation
7. Design History
8. Archived Master Requirement / extracted requirement

> _(Diubah 16 September 2026.)_ Pemetaan blok dashboard ditempatkan **di bawah PRD
> dan di atas UI Blueprint**. Isinya sudah dinaikkan ke kebutuhan dashboard di
> `docs/prd/11-dashboard-laporan.md`; berkas pemetaan tetap menentukan blok mana
> untuk role mana. Bila bertentangan dengan PRD-11, PRD-11 yang berlaku. Dasar:
> keputusan pemilik proyek H-18 (kedudukan pemetaan blok dashboard), menjawab
> temuan audit U-23 (urutan sumber kebenaran tidak menyebut berkas ini).

Jika ADR secara eksplisit menggantikan keputusan lama di MRD,
maka ADR berlaku.

Jika PRD bertentangan dengan MRD tetapi tidak ada ADR atau catatan
perubahan yang menjelaskannya, JANGAN memilih salah satu secara diam-diam.
Laporkan konflik terlebih dahulu.

---

# Current Development Phase

_(Diperbarui 30 November 2026, issue #321:)_ Phase 6 — Maintenance, PO & Vendor: seluruh kode dan test integrasi (6.1 sampai 6.12b) sudah di `main`; Gate 6.13 MENUNGGU uji asap gabungan dan tanda tangan pemilik (`docs/ROADMAP.md` §11 dan §20D). Phase 5 — Movement & Loan (Group F) tertutup 21 Oktober 2026 (Gate 5.9 ditandatangani pemilik; M4 Asset Operations Ready tercapai). Riwayat Phase 5 (checkpoint 5.0 sampai 5.4b selesai, lalu 5.5-dok (issue #170, dokumen saja; C30 diputuskan pemilik, ADR-0012) dan 5.5a Backend Buku Perpindahan & Pinjam Antar Tenant (issue #172) dan 5.5b Layar Buku Perpindahan Antar Tenant (issue #176) pada 12 Oktober 2026; 5.6 PR-1 (5.6a, Hibah Antar Tenant sisi asal, issue #178) dan 5.6 PR-2 (5.6b, sisi tujuan: Terima Hibah, issue #178) selesai 13 Oktober 2026 (checkpoint 5.6 selesai seluruhnya); 5.7 Halaman Ruangan lapangan (SCR-D02 penuh, tab Daftar Aset SCR-E03, tujuan terisi; issue #181) selesai 14 Oktober 2026 (sudah dimerge, PR #182); 5.8a Test Integrasi Fase 5 -- SQLite (issue #183) selesai 14 Oktober 2026 (dimerge, PR #184); 5.8b Test Konkurensi MySQL Fase 5 (issue #185, tanpa kode produksi) selesai 14 Oktober 2026 (dimerge, PR #187); 5.8c SSR Inertia dimatikan eksplisit (issue #186) selesai 15 Oktober 2026 (dimerge, PR #189); 5.9 Phase Gate Fase 5 (issue #190) disiapkan 19 Oktober 2026 dan ditandatangani 21 Oktober 2026 setelah uji asap peramban pemilik lulus (milestone M4 tercapai); keputusan pemilik 12 Oktober 2026 tentang hibah dan Buku (C33, C35 Closed; G-168) dicatat di `docs/ROADMAP.md` §20C); Phase 4 — Asset Core & Acquisition (Group C) tertutup 8 Oktober 2026

> _(Diperbarui 21 Oktober 2026, issue #190 (Gate 5.9 ditandatangani); sebelumnya 19 Oktober 2026, issue #190; sebelumnya 15 Oktober 2026, issue #186; sebelumnya 14 Oktober 2026, issue #183; sebelumnya 14 Oktober 2026, issue #181; sebelumnya 12 Oktober 2026, issue #174; sebelumnya 12 Oktober 2026, issue #170; sebelumnya 11 Oktober 2026, issue #168; sebelumnya 10 Oktober 2026, issue #164; sebelumnya 9 Oktober 2026, issue #154.)_ Sebelumnya (8 Oktober 2026, issue #152) bagian ini menulis
> "Phase 5 — Movement & Loan (Group F), berikutnya"; sebelum itu (5 Oktober 2026, issue #140)
> "Phase 4 — Asset Core & Acquisition (Group C), berjalan". Gate Fase 4 ditandatangani 8 Oktober 2026
> (`docs/ROADMAP.md` §9) dan milestone M3 Asset Registry Ready tercapai. Phase 5 kini punya daftar
> checkpoint kerja di `docs/ROADMAP.md` §20C (5.0 selesai 9 Oktober 2026, dokumen saja; 5.1a selesai 9 Oktober 2026; kemajuan terkini
> sampai 5.8c selesai dan 5.9 (Gate) ditandatangani 21 Oktober 2026;
> serah-terima `docs/handoff/2026-10-08-fase-5-kickoff.md`, dan ke Fase 6 `docs/handoff/2026-10-19-fase-6-kickoff.md`). Status kemajuan terkini selalu
> dibaca dari `docs/ROADMAP.md` §20C dan §24, bukan dari berkas ini. Riwayat: teks "Phase 2 — Group A+B"
> dan "Semua Group C dan setelahnya belum boleh diimplementasikan" usang sejak konflik C26,
> `docs/CONTEXT_VALIDATION_CONFLICTS.md`.

Phase 0, 1, 2 (Group A+B), 3 (Master Data Foundation), 4 (Asset Core & Acquisition, checkpoint 4.1 sampai 4.8), dan 5 (Movement & Loan, checkpoint 5.0 sampai 5.9)
sudah tertutup lewat Gate masing-masing.

## In Scope

- Layar Group F (Pemindahan & Peminjaman) yang masuk checkpoint Phase 5 menurut `docs/ROADMAP.md` §20C, sesuai
  urutan checkpoint di sana (mis. SCR-F11 sudah diwujudkan di checkpoint 5.5b; SCR-F08/F12 di 5.6a (PR-1, selesai 13 Oktober 2026); SCR-F13 di 5.6b (PR-2, selesai 13 Oktober 2026); SCR-D02 penuh dan tab Daftar Aset SCR-E03 di 5.7 (selesai 14 Oktober 2026); C30 sudah diputuskan, ADR-0012)
- Layar Group A+B (Phase 2), Group L dan E (Phase 3), serta Group C (Phase 4: Aset, Detail, Edit, Item Anak, Scan)
  yang sudah dibangun tetap dipelihara

## Deferred

Urutan kerja mengikuti `docs/ROADMAP.md` §20-§20C serta Gate tiap fase. Layar milik fase atau
checkpoint yang belum tiba (mis. SCR-J06 Pelepasan Komponen di Fase 8) belum boleh diimplementasikan
sebagai kode sampai checkpoint-nya dijadwalkan.

> _(Ditambahkan 22 September 2026.)_ **Gerbang di atas mengikat implementasi kode**, bukan penggambaran layar di Figma. Program penggambaran spesifikasi UI/UX (dokumen `docs/design/`) berjalan sebagai jalur terpisah dari checkpoint backend `docs/ROADMAP.md` §20 — sama seperti Grup M yang sudah digambar lebih dulu lewat mandat UI_BLUEPRINT.md §11.1. Keputusan pemilik projek 22 September 2026: lanjutkan menggambar grup lain di Figma sebelum backend mencapai fase tersebut. Ini bukan pelonggaran gerbang kode — layar di luar lingkup checkpoint yang berjalan tetap **tidak boleh diimplementasikan sebagai kode** sampai checkpoint backend-nya tiba; yang berjalan lebih dulu hanya dokumen desainnya.
---

# Architecture

Read:

- `docs/architecture/overview.md`
- `docs/adr/0001-single-database-tenant-isolation.md`
- `docs/adr/0002-one-role-per-tenant.md`
- `docs/adr/0003-laravel-native-tenant-rbac.md`
- `docs/adr/0004-fixture-provider-boundary.md`
- `docs/adr/0006-mysql-database-engine.md`
- `docs/adr/0007-konvensi-skema-mysql.md`
- `docs/adr/0008-fortify-dengan-fitur-dibatasi.md`
- `docs/adr/0009-palet-tema-gelap-turunan.md` *(Proposed)*
- `docs/adr/0010-bahasa-antarmuka-dan-lokalisasi.md`
- `docs/adr/0011-pembacaan-invoice-gemini.md`
- `docs/adr/0012-hibah-antar-tenant-dan-buku-dua-sisi.md` _(menegaskan ADR-0001; menggantikan satu butir Konsekuensinya soal hibah = update `tenant_id`)_
- `docs/adr/0013-akses-vendor.md` _(Accepted 6 November 2026, 6.7-dok: akses Portal Vendor lewat sesi kerja bertoken; MENAMBAH ADR-0001 dengan sumber konteks tenant kedua khusus Portal, memperluas ADR-0010 dengan grup teks `portal`; menggantikan DD-38 dan mekanisme idle BR-153 MRD v9.5)_
- `docs/adr/0014-tur-panduan-dan-tur-uji.md` _(tur panduan driver.js dan tur uji, jalur H; tidak menggantikan ADR lain)_

---

# UI / UX

Read:

- `docs/design/DESIGN_HISTORY.md`
- `docs/design/DASHBOARD_BLOCK_MAPPING.md` — pemetaan blok dashboard (layar Dashboard Tenant Aktif) per role, ratified; berkedudukan di bawah PRD dan di atas Blueprint
- **`docs/design/UI_BLUEPRINT.md` — UI Blueprint v2.0, 121 layar (120 + SCR-L16, 26 Oktober 2026). Inilah Blueprint yang berlaku.**
- `docs/design/UIB_COVERAGE.md` — matriks silang cakupan layar, dibangkitkan mesin dari Blueprint v2.0
- `docs/design/AUDIT_UIB.md` — register temuan audit Blueprint
- `docs/design/FOUNDATION.md` — fondasi desain (token, tiga kanal penanda), beku
- `docs/requirement/Fondasi Desain — Sistem Inventaris Aset.pdf`

Visual foundation is frozen unless explicitly approved otherwise.

> _(Diubah 21 September 2026.)_ **Blueprint yang berlaku adalah `docs/design/UI_BLUEPRINT.md` v2.0**,
> hasil audit sepuluh sesi. Dokumen asalnya,
> `docs/requirement/UI_Blueprint_Inventaris_v9_5_UIB_v1_1.docx`, tetap ada di `docs/requirement/`
> sebagai asal yang beku dan **tidak** dipakai lagi sebagai acuan pembangunan layar. Salinan hasil
> ekstraksinya ada di `docs/design/_source/UI_BLUEPRINT_v1_1_extracted.md`.
>
> **Catatan label versi:** nama berkas asal memakai `v1_1` sementara teks dokumennya menulis
> "UIB v1.0". Keduanya dokumen yang sama; hasil audit menyebutnya v1.1 mengikuti nama berkasnya,
> dan Blueprint baru menjadi v2.0 (keputusan pemilik proyek 16 September 2026, temuan U-01).

---

# PRD Routing

## Master Data

`docs/prd/01-master-data-kategori-lokasi.md`

## Asset Status

`docs/prd/02-master-status-aset.md`

## Asset Acquisition

`docs/prd/03-perolehan-aset.md`

## Asset Lifecycle

`docs/prd/04-traceability-siklus-hidup.md`

## Asset Movement

`docs/prd/05-pemindahan-aset.md`

## Child Items / Asset Markers

`docs/prd/06-item-anak-penanda-aset.md`

## Partner / PO / Maintenance

`docs/prd/07-mitra-po-pemeliharaan.md`

## Depreciation

`docs/prd/08-penyusutan.md`

## Audit

`docs/prd/09-audit-stock-opname.md`

## Multi Tenant / Access

`docs/prd/10-multi-tenant-user-akses.md`

## Dashboard / Reports

`docs/prd/11-dashboard-laporan.md`

## Migration

`docs/prd/12-migrasi-data-lama.md`

## Non Functional Requirements

`docs/prd/13-non-functional-requirements.md`
