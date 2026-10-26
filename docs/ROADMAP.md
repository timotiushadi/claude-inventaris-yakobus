# ROADMAP.md

# Sistem Inventaris Aset Gereja

**Status:** Active Roadmap  
**Terakhir diperbarui:** 21 Oktober 2026  
**Current Development Stage:** Fase 5 (Movement & Loan) TERTUTUP 21 Oktober 2026 (Gate 5.9 ditandatangani pemilik setelah uji asap peramban lulus; M4 Asset Operations Ready tercapai); berikutnya perencanaan Fase 6 bersama pemilik (kode Fase 6 belum dimulai). Riwayat Fase 5 -- checkpoint 5.0 Penetapan keputusan (issue #154), 5.1a Backend Pemindahan Permanen tunggal (issue #158), 5.1b Layar Pemindahan Permanen tunggal (issue #160), dan 5.2 Koreksi Pemindahan (issue #162) selesai 9 Oktober 2026, dan 5.3 Pemindahan Massal (issue #164) selesai 10 Oktober 2026, dan 5.4a Peminjaman & Pengembalian -- BACKEND (issue #166) selesai 11 Oktober 2026 (rencana di §20C), dan 5.4b Layar Peminjaman & Pengembalian (issue #168) selesai 11 Oktober 2026, dan 5.5-dok Keputusan Buku Antar Tenant (issue #170, dokumen saja; C30 diputuskan pemilik, ADR-0012) selesai 12 Oktober 2026, dan 5.5a Backend Buku Perpindahan Antar Tenant & Pinjam Antar Tenant (issue #172) selesai 12 Oktober 2026, dan 5.5b Layar Buku Perpindahan Antar Tenant (issue #176) selesai 12 Oktober 2026; 5.6 PR-1 (5.6a, Hibah Antar Tenant sisi asal; issue #178) dan 5.6 PR-2 (5.6b, sisi tujuan: Terima Hibah SCR-F13) selesai 13 Oktober 2026 (tahap A0 sampai A4 dan B1 sampai B4; sudah dimerge, PR #179 dan #180), sehingga checkpoint 5.6 selesai seluruhnya; dan 5.7 Halaman Ruangan lapangan (SCR-D02 penuh, tab Daftar Aset SCR-E03, tujuan terisi; issue #181, backend dan layar) selesai 14 Oktober 2026 (sudah dimerge, PR #182); dan 5.8a Integration Test Fase 5 -- SQLite (issue #183, tanpa kode produksi) selesai 14 Oktober 2026 (sudah dimerge, PR #184); dan 5.8b Integration Test Fase 5 -- MySQL (issue #185, tanpa kode produksi) selesai 14 Oktober 2026 (sudah dimerge, PR #187); dan 5.8c SSR Inertia dimatikan eksplisit (issue #186, perubahan konfigurasi produksi kecil, G-188) selesai 15 Oktober 2026 (dimerge, PR #189); 5.9 Phase Gate Fase 5 (issue #190) bagian dokumennya disiapkan 19 Oktober 2026 dan Gate ditandatangani pemilik 21 Oktober 2026 setelah uji asap peramban lulus (satu temuan bukan-penghalang, issue #194) -- milestone M4 tercapai. Fase 4 TERTUTUP (Phase Gate 4.8, 8 Oktober 2026; M3 Asset Registry Ready tercapai)  
**Blocker terbuka:** tidak ada — B-Fortify ditutup 7 September 2026 lewat [ADR-0008](adr/0008-fortify-dengan-fitur-dibatasi.md)  
**Database:** MySQL — single database  
**Frontend:** Inertia.js + React + TypeScript  
**UI:** Tailwind CSS v4 + shadcn/ui  
**Backend:** Laravel 13

---

## 1. Tujuan Roadmap

Dokumen ini menjadi peta pengembangan teknis dari tahap fondasi sampai sistem siap produksi.

Roadmap ini **bukan pengganti PRD, ADR, UI Blueprint, atau Design Foundation**. Jika terdapat konflik:

1. Accepted ADR
2. Current PRD
3. UI/UX Blueprint
4. Current Architecture Overview
5. Design Foundation
6. Design History
7. Archived MRD / extracted requirement

Roadmap menentukan **urutan implementasi dan dependency**, bukan mengubah requirement bisnis.

---

## 2. Keputusan Arsitektur yang Sudah Dibekukan

- Laravel 13
- MySQL
- Single database
- Isolasi tenant menggunakan `tenant_id`
- Tepat satu active tenant per session
- Satu user memiliki maksimal satu role pada satu tenant
- User yang sama boleh memiliki role berbeda pada tenant berbeda
- Laravel-native tenant-aware RBAC
- Vendor bukan role user internal
- Inertia.js sebagai server–client bridge
- React + TypeScript
- Tailwind CSS v4
- shadcn/ui
- Vite
- Laravel Boost
- Pest untuk backend test
- Vitest + Testing Library untuk frontend test

Constraint utama role per tenant:

```text
UNIQUE(user_id, tenant_id)
```

Contoh valid:

```text
Budi → SY → Inventaris
Budi → JP → Auditor
Budi → AG → Sekretariat
```

---

# 3. Milestone Utama

| Milestone | Nama                   | Kondisi Selesai                                      |
| --------- | ---------------------- | ---------------------------------------------------- |
| **M1**    | Platform Ready         | Laravel, frontend, tooling, test, build sehat        |
| **M2**    | Secure Shell Ready     | Login, tenant, role, authorization, profile, shell   |
| **M3**    | Asset Registry Ready   | Master data, asset core, acquisition, QR             |
| **M4**    | Asset Operations Ready | Movement, loan, pengembalian, cross-tenant operation |
| **M5**    | Maintenance Ready      | Maintenance, PO, vendor workflow                     |
| **M6**    | Control Ready          | Audit, disposal, replacement, depreciation           |
| **M7**    | Management Ready       | Dashboard riil, reports, documents, notifications    |
| **M8**    | Production Ready       | Legacy migration, UAT, hardening, deployment         |

> **Catatan:** M3 sudah menghasilkan sistem inventaris yang dapat digunakan untuk pencatatan aset, tetapi requirement end-to-end baru dianggap terpenuhi setelah M8.

---

# 4. Ringkasan Fase Pengembangan

| Fase   | Pengembangan Utama                 | Sub-Pengembangan                                                                                                   | Output                       |
| ------ | ---------------------------------- | ------------------------------------------------------------------------------------------------------------------ | ---------------------------- |
| **0**  | Governance & Specification         | ADR, PRD, Design Foundation, traceability, Git baseline                                                            | Source of truth stabil       |
| **1**  | Platform Foundation                | Laravel, Inertia/React, MySQL, Tailwind/shadcn, tooling                                                            | Aplikasi kosong tetapi sehat |
| **2**  | Access, Tenant & Shell             | Auth, tenant, role, permission, profile, shell, dashboard fixture                                                  | Secure application shell     |
| **3**  | Master Data Foundation             | kategori, lokasi, ruangan, status, custom field, referensi                                                         | Fondasi data aset            |
| **4**  | Asset Core & Acquisition           | draft, input, mass input, import, numbering, detail, QR, pembaca invoice (Gemini) | Registry aset aktif          |
| **5**  | Movement & Loan                    | pindah, pinjam, kembali, antar-tenant, hibah                                                                       | Mobilitas aset terlacak      |
| **6**  | Maintenance & Vendor               | jadwal, PO, vendor session, follow-up, payment status                                                              | Maintenance lifecycle        |
| **7**  | Audit & Stock Opname               | periode, sesi, scan, temuan, BA                                                                                    | Audit end-to-end             |
| **8**  | Disposal & Replacement             | penghapusan, BA, penggantian, hibah keluar                                                                         | End-of-life aset             |
| **9**  | Depreciation & Financial           | nilai buku, pajak, adjustment, termination                                                                         | Nilai finansial valid        |
| **10** | Dashboard, Reports & Notifications | dashboard riil, PDF/XLSX, documents, notification                                                                  | Management information       |
| **11** | Legacy Migration                   | cleansing, mapping, dry-run, reconciliation, import                                                                | Data lama masuk aman         |
| **12** | Hardening & Go-Live                | security, performance, accessibility, backup, UAT                                                                  | Production ready             |

> **Status kemajuan fase (21 Oktober 2026; kalimat ini mengikuti §20C, yang menang bila beda):** Fase 0, 1, 2, dan 3 **Tertutup** (Gate masing-masing sudah ditandatangani). Fase 4 **Tertutup** -- checkpoint 4.1 sampai 4.8 selesai; Gate Fase 4 ditandatangani 8 Oktober 2026 (§9), M3 Asset Registry Ready tercapai (rinci di §20B). Fase 5 **Tertutup** -- Gate Fase 5 ditandatangani pemilik 21 Oktober 2026 setelah uji asap peramban lulus, M4 Asset Operations Ready tercapai (§10); checkpoint 5.0 (Penetapan keputusan), 5.1a (Backend Pemindahan Permanen tunggal), 5.1b (Layar Pemindahan Permanen tunggal), 5.2 (Koreksi Pemindahan) selesai 9 Oktober 2026, dan 5.3 (Pemindahan Massal) selesai 10 Oktober 2026, 5.4a (Peminjaman & Pengembalian, backend) dan 5.4b (layar) selesai 11 Oktober 2026, 5.5-dok (keputusan Buku Antar Tenant, dokumen saja), 5.5a (backend Buku Perpindahan Antar Tenant, issue #172), dan 5.5b (layar Buku, issue #176) selesai 12 Oktober 2026, 5.6 PR-1 (5.6a, sisi asal; issue #178) dan 5.6 PR-2 (5.6b, sisi tujuan) selesai 13 Oktober 2026 (checkpoint 5.6 selesai seluruhnya), 5.7 (SCR-D02 penuh, issue #181) selesai 14 Oktober 2026 (dimerge, PR #182), 5.8a (Integration Test Fase 5 -- SQLite, issue #183) selesai 14 Oktober 2026 (dimerge, PR #184), 5.8b (Integration Test Fase 5 -- MySQL, issue #185) selesai 14 Oktober 2026 (dimerge, PR #187), 5.8c (SSR Inertia dimatikan eksplisit, issue #186) selesai 15 Oktober 2026 (dimerge, PR #189), dan 5.9 (Phase Gate, issue #190) disiapkan 19 Oktober 2026 dan ditandatangani 21 Oktober 2026 (rinci di §10 dan §20C); M4 `[x]`. Fase 6 sampai 12 **Belum** dimulai. Status milestone ada di §23.

---

# 5. Fase 0 — Governance & Specification

**Status:** `[x]` Tertutup -- Gate Fase 0 ditandatangani 6 September 2026.

## 0.1 Requirement Baseline

- MRD archive
- PRD per domain
- UI/UX Blueprint
- Design Foundation
- Design History

## 0.2 Architecture Decision Records

Minimal keputusan yang harus tercatat:

- single database tenancy
- MySQL sebagai database engine
- one role per user per tenant
- Laravel-native RBAC
- provider boundary untuk fixture/dashboard
- keputusan teknis lain yang benar-benar dibekukan

## 0.3 Requirement Traceability

Setiap modul mengikuti rantai:

```text
PRD
 ↓
FR / BR
 ↓
Screen
 ↓
Migration / Model
 ↓
Service
 ↓
Authorization
 ↓
Test
```

Contoh:

```text
FR Audit
→ Business Rules Audit
→ SCR-I01..I15
→ audit_periods / audit_sessions / findings
→ Audit Service
→ Audit Feature Tests
```

## Gate Fase 0

**Status: `[x]` TERTUTUP — 6 September 2026.**

| Syarat                                  | Status | Ditutup lewat                                                                                     |
| --------------------------------------- | ------ | ------------------------------------------------------------------------------------------------- |
| ADR final tersedia                      | `[x]`  | ADR-0001 s.d. ADR-0007 di `docs/adr/`                                                             |
| PRD domain tersedia                     | `[x]`  | `docs/prd/` 00–13                                                                                 |
| source-of-truth precedence konsisten    | `[x]`  | C6 di `docs/CONTEXT_VALIDATION_CONFLICTS.md`                                                      |
| Design Foundation tersedia              | `[x]`  | `docs/design/FOUNDATION.md` + berkas asli di `docs/design/_source/` (6 Sep 2026, menutup sisa C9) |
| Git documentation baseline sudah dibuat | `[x]`  | commit `48fef71` — `docs: establish validated project baseline`                                   |

Seluruh 13 kontradiksi C1–C13 hasil Context Validation Gate berstatus **Closed**.

---

# 6. Fase 1 — Platform Foundation

**Target milestone:** M1 — Platform Ready  
**Status:** `[x]` Tertutup -- Gate Fase 1 ditandatangani 9 September 2026 (M1 Platform Ready).

## 1.1 Framework Scaffold

- Laravel 13
- Inertia.js
- React
- TypeScript
- Vite
- Tailwind CSS v4
- shadcn/ui foundation
- Laravel Boost

## 1.2 Database Foundation

- MySQL development connection
- single database
- `utf8mb4`
- belum membuat tabel domain aset

## 1.3 Development Quality

- Pest
- Vitest
- Testing Library
- Pint
- ESLint
- Prettier
- production frontend build

## 1.4 Design System Foundation

Implement token desain yang sudah dibekukan:

- Archivo
- zero radius
- Ground / Surface / Ink / Accent
- semantic color tokens
- tenant identity colors
- typography hierarchy
- spacing
- focus state
- form state
- responsive foundation

## Status sub-fase 1

| Sub | Isi                      | Status | Catatan                                                                                                                                                                              |
| --- | ------------------------ | ------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| 1.1 | Framework Scaffold       | `[x]`  | commit `1cf03e7`. Laravel 13.17, Inertia 3.0, React + TypeScript, Tailwind v4, shadcn/ui, Laravel Boost 2.7                                                                          |
| 1.2 | Database Foundation      | `[x]`  | `.env` dan `.env.example` sama-sama `mysql` / `inventory_yakobus`, `utf8mb4`. Belum ada tabel domain aset |
| 1.3 | Development Quality      | `[x]`  | Pest 4.7 · Pint · Larastan/PHPStan (di luar rencana, diterima) · build produksi · Vitest + Testing Library. Vitest **tidak dipasang terpisah** — sudah dibundel `vite-plus`, dijalankan lewat `vp test` |
| 1.4 | Design System Foundation | `[x]`  | commit `6b47eb6`. Token fondasi diterapkan ke `resources/css/app.css`; Archivo di `vite.config.ts`. Palet gelap turunan — [ADR-0009](adr/0009-palet-tema-gelap-turunan.md), masih _Proposed_ |

> **Catatan tooling.** Roadmap 1.3 menyebut ESLint dan Prettier terpisah. Scaffold memakai `vite-plus` (`vp check` / `vp check --fix`) yang sudah menggabung lint dan format. Beda alat, tujuan sama — bukan gap.

> **Catatan bundler.** §2 membekukan Vite, sedangkan `docs/architecture/overview.md` AD-01 masih menulis _"Bundler/build tool: sengaja belum diputuskan"_. Vite sudah dipakai de facto sejak scaffold. AD-01 sebaiknya ditutup mengikuti kenyataan.

## Gate Fase 1

**Status: `[x]` TERTUTUP — 9 September 2026. Milestone M1 Platform Ready tercapai.**

| Syarat                           | Status |
| -------------------------------- | ------ |
| Laravel boots                    | `[x]`  |
| Baseline backend tests pass      | `[x]`  |
| Frontend build passes            | `[x]`  |
| TypeScript check passes          | `[x]`  |
| Design token foundation tersedia | `[x]`  |
| Git working tree clean           | `[x]`  |

Seluruh rantai pemeriksaan hijau bersamaan untuk pertama kalinya: `npm run build`,
`composer ci:check`, `vendor/bin/phpstan analyse`, `npm run test`, `tsc --noEmit`.

### Utang yang masih terbuka

| Hal | Catatan |
| --- | --- |
| [ADR-0009](adr/0009-palet-tema-gelap-turunan.md) | Status _Proposed_ — palet gelap turunan belum diratifikasi. Perlu ditinjau di layar |
| Komponen bawaan scaffold | Sebagian belum memakai token fondasi — mis. `input-error.tsx` masih `text-red-600` alih-alih `text-destructive`. Diperiksa sekalian saat Group A+B. Ditambah 29 September 2026: `ui/dialog.tsx` memuat teks sr-only "Close" berbahasa Inggris (ADR-0010), berdampak ke semua dialog sejak Fase 3 |
| Celah edit bersamaan dalam detik yang sama | Edit Aset memeriksa `updated_at` yang presisinya detik, jadi dua simpan dalam detik yang sama tidak terdeteksi. Ditambah 30 September 2026 (4.4b); opsi nanti: sidik jari isian |
| Tahun perolehan selalu wajib di Edit Aset | `AssetEditRules` selalu mewajibkan tahun, sehingga aset tanpa tahun (dari migrasi Fase 11) tidak dapat diedit. Ubah menjadi wajib hanya bila tanggal berubah. Ditambah 30 September 2026 (4.4b) |
| `mitra_id`/`donor_id` di `AssetDraftRules::finalize()` | Tanpa aturan tipe `string`; input array dapat menimbulkan 500 di finalisasi. Sudah ada sebelum 4.4b (Edit Aset sudah diperbaiki, finalisasi sengaja belum). Dicatat 30 September 2026 |
| `app(AssetDraftRules::class)` per baris impor | `AssetImportProcessor` memanggil kontainer untuk tiap baris; tidak salah, hanya boros. Dicatat 30 September 2026 (4.4b) |
| Komponen dasar berteks Inggris dan pola fokus lama (temuan tahap chore 4.4b) | Dicatat 30 September 2026, belum dikerjakan: teks Inggris di `ui/sidebar.tsx` ("Toggle sidebar"), `ui/breadcrumb.tsx` ("More"), `ui/spinner.tsx` ("Loading") perlu pindah ke `lang/id`; komponen dasar dengan pola `outline-none`/`focus:outline-hidden` + ring (tombol close `ui/dialog.tsx` dan `ui/sheet.tsx`, `ui/dropdown-menu.tsx`, `ui/checkbox.tsx`, `ui/input-otp.tsx`, `ui/button.tsx`) perlu diperiksa terhadap garis fokus global FOUNDATION §5. Juga: `URL.revokeObjectURL` untuk foto pratinjau di wizard Catat Aset belum dipanggil (kebocoran memori kecil) |
| Utang halaman Edit Aset dan wizard (review independen 4.4b) | Dicatat 30 September 2026, belum dikerjakan: (K3) `addFiles` membaca daftar foto basi selama kompresi; (K6) pil terkunci tanpa keterangan per field; (K8) keterangan field belum ditautkan `aria-describedby`, dan cabang `money` di `TextField` tanpa `aria-invalid`; (K9) tautan "+ Tambah..." kecil di desktop (<24px); (K10) ukuran pesan galat campur di wizard (`InputError` 14px pada jumlah unit dan foto vs 12px field bersama); (K13) urutan foto klien vs server; (K14) hari/bulan dengan nol di depan ditolak (sejak wizard); (K15) id tetap `acquisition-date-error` sebagai bawaan `AcquisitionDateFields` (halaman Edit dan wizard sudah memakai id sendiri) |
| Cincin fokus abu-abu di komponen dengan pola `focus-visible:ring-accent ... focus-visible:outline-none` (jebakan FOUNDATION §10; PRIORITAS lebih tinggi daripada teks "Loading") | Dicatat 30 September 2026, belum dikerjakan. `accent` polos = abu-abu lembut shadcn, jadi cincinnya hampir tak terlihat. Komponen aplikasi: `components/profile-menu.tsx`, `components/shell/mobile-bottom-nav.tsx` (tombol Scan juga `bg-accent` abu-abu, bukan aksen merek), `components/shell/mobile-header.tsx`, `components/tenant-indicator.tsx`, `components/password-input.tsx`, `components/master-data/custom-field-dialog.tsx`. Komponen dasar: `ui/navigation-menu.tsx`, `ui/toggle.tsx`, `ui/sidebar.tsx`. _(Catatan 22 Oktober 2026: `components/shell/mobile-bottom-nav.tsx` tampaknya tidak lagi memuat pola `focus-visible:ring-accent` yang disebut (pencarian teks di berkas itu tidak menemukannya setelah polesan #192), jadi **kemungkinan sudah lunas, perlu dicek visual**; butir TIDAK dicoret sebelum itu dan komponen lain di daftar belum diperiksa.)_ |
| Layar daftar dengan filter (F01, F05, F11): hasil filter tidak diumumkan lewat `aria-live`, dan isian tanggal filter lebih rendah dari 44px di ponsel | Pola yang sama di Riwayat Pemindahan dan Peminjaman Aktif; F11 mengikutinya. Dicatat 12 Oktober 2026 (5.5b, G-170 butir 14) |
| Anak menu Pemindahan tidak terjangkau dari ponsel | **LUNAS 19 Oktober 2026 (issue #192, keputusan pemilik):** drawer ponsel kini bercabang seperti desktop (`MenuTree`), jadi Riwayat Pemindahan, Peminjaman Aktif, dan Buku Antar Tenant terjangkau dari ponsel; amandemen di UI_BLUEPRINT §3. Semula: laci hanya merender induk. Dicatat 12 Oktober 2026 (5.5b, G-170 butir 9) |
| Sembilan `<select>` filter Daftar Aset masih 36px di ponsel | FOUNDATION §9 meminta 44px. Hanya tombol filter Ruangan (`SearchableSelect`) yang sudah `h-11 md:h-9`. Dicatat 30 September 2026 (review #127) |
| Sisa kelas `aria-invalid:ring-destructive/*` di `ui/input.tsx` dan `ui/select.tsx` | Kini tak berefek setelah garis fokus dipulihkan; bersihkan kelak. Dicatat 30 September 2026 |
| Label opsi filter Ruangan "010-01 · Sakristi" vs Figma | Label tetap dari server; Figma yang diselaraskan (sesi utama). Dicatat 30 September 2026 |
| Garis fokus 2px ber-offset bisa terpotong wadah `overflow-hidden` | Perlu cek visual di login dan dialog master data. Dicatat 30 September 2026 |
| Daftar ruangan ratusan tanpa virtualisasi | Wajar untuk sekarang (`SearchableSelect` merender semua opsi tersaring); tinjau bila jumlah ruangan jauh membesar. Dicatat 30 September 2026 |
| AD-01 bundler | `docs/architecture/overview.md` masih menulis bundler "sengaja belum diputuskan", padahal Vite dipakai sejak scaffold |
| Ringkasan galat berupa daftar tautan di dialog | FOUNDATION §9 dan ST-P2 meminta ringkasan galat di atas form berupa daftar tautan ke field. Baru Catat Aset dan Edit Aset (`AssetErrorSummary`) yang memenuhinya; dialog Item Anak (Tambah/Ubah dan Tuntaskan), Ubah Status, dan dialog master memakai galat per field plus kotak Error tingkat form. Dicatat 3 Oktober 2026 (4.5a) |
| Kontras `accent-700` di tema gelap pada komponen lama | `StatusBadge` terkunci (`bg-accent-700 text-white`) dan komponen lama lain yang memakai `accent-700` sebagai teks/garis di atas ground gelap hanya ±2,3:1. Komponen baru Item Anak (`DueMarker`, `FormErrorBox`) sudah memakai `accent-500` di tema gelap (±5,3:1). Menunggu peninjauan [ADR-0009](adr/0009-palet-tema-gelap-turunan.md) (_Proposed_). Dicatat 3 Oktober 2026 |
| `AppendOnly` / `AppendOnlyBuilder` masih punya celah | `saveQuietly`/`deleteQuietly`/`withoutEvents`, `DB::table()`, dan `truncate` melewati penjaga tabel hanya-tambah (`asset_status_histories`, `asset_child_item_histories`); ditutup lewat review, bukan database. Tanpa trigger MySQL. Dicatat 3 Oktober 2026 (4.5a) |
| Garis netral penanda Nonaktif/Selesai ±1,9:1 | Garis `foreground/40` pada `DueMarker` Nonaktif/Selesai di bawah 3:1 untuk komponen non-teks. Dekoratif: makna dibawa teks dan ikon. Naikkan ke `foreground/60` bila ingin lolos 3:1. Dicatat 3 Oktober 2026 (4.5a) |
| `AssetChildItemBuilder` tidak menutup insert massal | `insert`/`insertOrIgnore`/`insertGetId`/`insertUsing` melewati event `creating` (pemeriksaan tenant dan penjaga). Hanya `upsert` yang ditolak. Ditutup lewat review. Dicatat 3 Oktober 2026 (4.5b) |
| `PieceCounter::forActiveTenant()` belum disambung | Disiapkan dan diuji, tetapi Dashboard masih memakai fixture sampai Fase 10 (ADR-0004). Dicatat 3 Oktober 2026 (4.5b) |
| Kolom `source` riwayat status komponen belum tampil | Baru ada sumber `manual`; kolom ditampilkan setelah SCR-J06 (Fase 8) menambah sumber lain. Dicatat 3 Oktober 2026 (4.5b) |
| SCR-J06 Pelepasan Komponen belum dijadwalkan | Status "Dihapus" komponen (BR-68) hanya lewat J06; jadwal belum ada (C25). Dicatat 3 Oktober 2026 (4.5b) |
| Utang pemakaian master (review independen 4.5c) | Dicatat 7 Oktober 2026: N+1 per baris master (`CategoryController` `codeIsLocked` per Induk, `CustomFieldController` `typeIsLocked` per field); jebakan `countInActiveTenant` yang melewati jalur `onScreen: false`; celah cek-lalu-buang (TOCTOU, diputuskan tetap utang dan pindah ke Fase 12 (12.1), G-66); test penjaga tabel Fase 5/6 (isi `sources()` Peminjam, Alasan Pemindahan, Jenis Pekerjaan saat tabelnya lahir, G-49) |
| Temuan uji konkurensi 4.7b (F-1/F-2/F-3) | Dicatat 8 Oktober 2026, **TERBUKTI & DIPERBAIKI di 4.7b (#149)** (dibuktikan test MySQL M1b/M2/M7 yang semula merah, kini hijau): (F-1) draft yang sama difinalkan dua proses bersamaan menghasilkan dua aset (`FinalizationConcurrencyTest::test_m2_...`); (F-2) sesi impor yang sama dikonfirmasi dua kali bersamaan mengimpor dobel (`ImportConfirmConcurrencyTest::test_m7_...`); (F-3, baru, tidak ada di dugaan awal) dua pencatat nomor aset yang berlomba pada baris penghitung yang sudah ada saling mengunci -- satu kena `DeadlockException` 1213 mentah tanpa percobaan ulang (`FinalizationConcurrencyTest::test_m1b_...`). Diperbaiki di 4.7b sebelum Gate 4.8 (keputusan pemilik 8 Oktober 2026); akar masalah dan perbaikan di G-67. Sisa risiko dan utang turunannya ada di baris "Utang dari perbaikan 4.7b" di bawah |
| `report()` false -> tetap di-log sebagai galat (4.7b) -- **DIPERBAIKI 9 Oktober 2026 (#156)** | `AssetDraftException::report()` dan `AssetImportException::report()` mengembalikan `false`, yang di Laravel berarti "lanjutkan ke pencatatan bawaan" sehingga dobel klik tetap masuk log sebagai galat (`Handler.php`). Kini keduanya mencatat satu baris `Log::info` (pesan + `reason`) lalu mengembalikan `true`. Dibuktikan `test_an_already_finalized_draft_is_logged_as_info_and_never_as_an_error` dan `test_an_already_confirmed_session_is_logged_as_info_and_never_as_an_error` (penangkap `Tests\Concerns\CapturesLogRecords`; merah pada kode lama) |
| Flake kode Kategori acak di pabrik (4.7b) -- **DIPERBAIKI 8 Oktober 2026 (4.8, #152)**: `MasterCategoryFactory` kini memilih kode Kategori Induk yang belum dipakai baris mana pun (termasuk yang dibuang), diuji `MasterCategoryFactoryTest` | Ditemukan 8 Oktober 2026 saat menjalankan suite SQLite tiga kali: `MasterCategoryFactory` memilih kode Kategori Induk acak 010-990 (`database/factories/MasterCategoryFactory.php:25`) yang kadang menabrak kode seed (UNIQUE `master_categories.code`), mis. `AssetEditTest::test_locked_and_read_only_fields_...` dan `Fase4IntegrationTest::test_t6_...` gagal acak, lolos saat diulang. Bukan dari 4.7b. Perbaikan (di luar cakupan 4.7b): pabrik menghindari kode yang sudah ada, atau test memberi `code` eksplisit. Test MySQL 4.7b menghindarinya dengan memberi Kategori dan Jenis Barang seed secara eksplisit. Utang kecil lain: pembacaan `INNODB_TRX` butuh hak PROCESS (di luar itu jeda tetap) |
| Utang dari perbaikan 4.7b (S1, S3, S4a-d, S7, S8) | Dicatat 8 Oktober 2026 dari review `arsitek-opus`, **bukan terlupa, tidak dikerjakan di 4.7b**: (S1) sisa risiko jalur cadangan baris pertama penghitung di `AssetNumberIssuer::lockCounter()`: bila `prepare()` tidak sempat membuat baris (mis. draft berubah antara `prepare()` dan penguncian), jalur `INSERT IGNORE` + kunci ulang masih bisa kena gap lock dan deadlock 1213 -> galat 500, tanpa nomor rusak; opsional penjaga pada `prepare()` (hanya Kategori Induk berkode seperti `issue()`). (S3) M8, dua impor dengan urutan Kategori Induk terbalik, belum dibuktikan di MySQL (butuh harness workbook multi-kategori); urutan `lockCounters()` terurut `master_category_id` baru terbukti lewat desain (M7 menguji sesi sama, bukan urutan terbalik). (S4a) klik kedua konfirmasi impor setelah proses pertama selesai = 404 (sesi sudah dibuang), bukan toast; (S4b) balapan sempit: berkas `result.json` dibaca persis saat sesi dibuang -> `json_decode(null)` TypeError; (S4c) `innodb_lock_wait_timeout` 50 dtk -> galat 1205 bila impor pertama sangat lama; (S4d) tiga permintaan konfirmasi serentak bisa kena deadlock; opsi untuk S4a-d: cek `ImportBatch` sebelum membaca berkas. (S7) `waitUntilBlocked` menghitung `LOCK WAIT` di seluruh server MySQL, dan fallback jeda 6 dtk tanpa hak PROCESS tidak teruji. (S8) kolasi `session_id`: ADR-0007 §5 meminta `utf8mb4_bin` untuk token; dampak nol karena UUID huruf kecil buatan server, ditegakkan bila ingin tegas. Juga: berkas invoice bocor saat rollback (perilaku lama, bukan dari 4.7b). Flake `MasterCategoryFactory`: lihat baris di atas |
| Relasi `location()` karakteristik ruangan (4.7a) | Dicatat 8 Oktober 2026: relasi `location()` pada `LocationCharacteristicHistory` dan `LocationCharacteristic` tidak `withTrashed()`; bila kelak dibuat rute buang Ruangan, riwayat SCR-E06 kehilangan Ruangannya -- selesaikan di checkpoint yang membuat rute buang Ruangan (lihat G-64) |
| Utang dari 4.6 (Scan QR) | Dicatat 7 Oktober 2026: (1) iPhone/iPad belum dapat memindai lewat kamera (hanya input manual, G-55); opsi paket `barcode-detector` (WASM di-host sendiri) butuh persetujuan dependensi; (2) diuji pemilik di Android Chrome lewat tunnel HTTPS 7 Oktober 2026 (scan aset, QR ruangan, input manual, nomor ngawur, izin kamera); iPhone/iPad dan Chrome desktop Windows/Linux belum/tidak dapat memindai lewat kamera; uji kamera tidak dapat dijalankan di CI; (3) SCR-D02 penuh (layar lapangan ruangan) belum dijadwalkan, scan ruangan masih membuka halaman placeholder `qr.rooms.show`; (4) kunci teks grup `asset_scan` datar, berbeda dari konvensi Blueprint `actions.*`; (5) perilaku objek tenant lain di Blueprint vs kode (C27) -- **Closed 8 Oktober 2026** (G-68, 404); (6) keadaan galat kamera tanpa tombol "Coba lagi" dan tanpa pendengar `track.onended` (stream yang mati di tengah jalan tidak terdeteksi); (7) celah `srcObject` bila stream masuk sebelum elemen `<video>` ada |
| **Utang dari Gate Fase 4 -- jatuh tempo Fase 5** | Dicatat 8 Oktober 2026 (4.8, #152), **bukan terlupa**; rincian operasional di `docs/handoff/2026-10-08-fase-5-kickoff.md`: (1) `EloquentAssetUsageProvider::sources()` Peminjam dan Alasan Pemindahan harus diisi saat tabelnya lahir, penjaga G-64 memaksa pilihan itu; (2) relasi `location()` karakteristik ruangan `withTrashed()` bila rute buang Ruangan dibuat (G-64); (3) teks `rooms.assets_placeholder`; (4) tombol Pindahkan Massal di Daftar Aset dan tab Riwayat Pemindahan; (5) aksi Pindahkan/Pinjamkan di kartu scan (G-50); (6) SCR-D02 penuh (layar lapangan ruangan) belum dijadwalkan; (7) C24 (penanda status pada komponen) sebelum Fase 5 menyentuh komponen. **Dijadwalkan 9 Oktober 2026 (§20C, issue #154), belum lunas:** (1) Alasan Pemindahan DILUNASI di 5.1a (9 Oktober 2026: pengecualian bernama `asset_transfers.*` dan nol eksplisit, G-73), jalur Peminjam LUNAS di 5.4a (11 Oktober 2026, G-138), dibuktikan `UsageSourceCoverageTest`; (2) tetap utang, Fase 5 tidak membuat rute buang Ruangan (G-69); (3) dan (6) **LUNAS di 5.7 (14 Oktober 2026, #181, G-183, G-184)**: `rooms.assets_placeholder` dan placeholder `qr_room_placeholder.*` dihapus, SCR-D02 penuh dan tab Daftar Aset SCR-E03 sungguhan; (4) tab Riwayat Pemindahan **LUNAS di 5.1b (9 Oktober 2026, #160)**, tombol Pindahkan Massal di Daftar Aset **LUNAS di 5.3 (10 Oktober 2026, #164)**; (5) aksi Pindahkan di Detail Aset dan kartu scan **LUNAS di 5.1b (G-50)**, Pinjamkan di 5.4a; (7) diputuskan G-75: komponen tidak memblokir, C24 tetap OPEN sampai Fase 7 |
| **Utang dari Gate Fase 4 -- tanpa fase pemilik tertentu** | Dicatat 8 Oktober 2026 (4.8, #152), kerjakan bila ada kesempatan atau paling lambat sebelum UAT (Fase 12): (1) **Detail Aset: invoice aset final tidak bisa dibuka dari tab Dokumen** -- rute `invoice.file` hanya ada di grup wizard `invoice.*`; keputusan pemilik 8 Oktober 2026: utang, bukan penghalang Gate; (2) `ImportBatch` dan `AssetStickerPrint` hanya-tambah lewat konvensi saja, belum memakai trait `AppendOnly` (hanya `AssetStatusHistory` dan `AssetChildItemHistory` yang memakainya); (3) test isolasi sesi impor untuk pengguna yang sama setelah pindah tenant belum ada; (4) test frontend untuk isi QR di `stickers.tsx` (nomor aset polos) belum ada |
| **Utang dari Gate Fase 4 -- traceability dan uji lapangan** | Dicatat 8 Oktober 2026 (4.8, #152): (1) G-13 (Tipe barang), G-15 (riwayat cetak stiker), G-17 (Custom Field per unit di Input Massal), dan G-18 (rincian Impor Excel) belum ada di PRD/MRD; naikkan ke PRD bila dianggap requirement resmi (DoD §21 traceability); G-14 dan G-15 tercatat sebagai C28 dan C29; (2) cetak uji fisik stiker 3/4/5 cm (G-14) dan uji Gemini dengan kunci asli (G-12) **belum tercatat sebagai uji** -- jadi uji lapangan pemilik; (3) catatan batas uji QR yang diterima pemilik: lihat Gate Fase 4 di §9 (iPhone/iPad dan Chrome desktop hanya input manual, G-55) |
| Utang dari 5.1b (review independen, Layar Pemindahan) | Dicatat 9 Oktober 2026, **bukan terlupa, tidak dikerjakan di 5.1b**: (S2) dialog Pindahkan hilang mendadak bila aset menjadi terhalang di antara muat halaman dan Simpan (`transfer_options` menjadi null sehingga dialog tak dirender lagi; alasan tetap terbaca di tombol), dan kasus daftar Ruangan kosong setelah galat 422; (S6) urutan tombol di Detail dan kartu scan berbeda dari Blueprint C03/D01 (mengikuti pola lama sebelum 5.1b); (S9) `asset-transfer-dialog` mengimpor `FormErrorBox`/`fieldClass` dari `child-items/form-parts` (pertimbangkan folder bersama); (S7 sisa) `DashboardControllerTest` `active_loans` hanya diuji lewat refleksi konstanta, dan test dialog me-mock `SearchableSelect` sehingga `invalid`/`describedBy` komponen asli belum diuji |
| Utang dari 5.3 (Pemindahan Massal) | Dicatat 10 Oktober 2026, **bukan terlupa, tidak dikerjakan di 5.3**, rinci di G-134: (1) tombol unduh rincian hasil massal -> Fase 10 (Ekspor); (2) lencana keranjang global di App Shell (opsional, ditolak pemilik untuk 5.3); (3) sinkron keranjang antar tab (sessionStorage per tab); (4) aset yang terhapus atau pindah tenant di antara pembacaan awal dan kunci menghasilkan 404 untuk SELURUH batch (`findOrFail` di `moveOne()` tidak ditangkap) -- tinjau di 5.6a (hibah antar tenant); (5) Admin yang mengedit status menunggu batch selesai (G-128); (6) keranjang tenant lain baru dibuang saat halaman pemakai keranjang berikutnya dibuka, bukan seketika saat ganti tenant (kuncinya memuat tenant, jadi tidak bocor) |
| Utang dari 5.4a, 5.4b, dan 5.5-dok | Dicatat 12 Oktober 2026, **bukan terlupa**: utang 5.4a di G-140 (keadaan macet `is_on_loan`, celah listener `AssetLoanBuilder`, dan lain-lain) dan 5.4b di G-151 (indeks `asset_loans(tenant_id, created_at)`, keadaan macet kini terlihat, **diterima sebagai utang oleh pemilik 12 Oktober 2026**) -- rincian ada di butir G itu, bukan diulang di sini. Utang dari 5.5-dok (G-166): dokumen turunan yang masih memuat bunyi lama sampai disamakan lewat catatan perubahan PRD: `docs/prd/05-pemindahan-aset.md` (±baris 71 "Central DB", "bukan rujukan lintas DB", "Tertahan sebagai status pemulihan"; ±66 dan ±108 tujuan "tidak dapat melihat" tanpa catatan cuplikan, C34); `docs/prd/10-multi-tenant-user-akses.md` (±167 Buku sebagai "aturan data induk bersama" lawan ADR-0012 butir 6); `docs/architecture/overview.md` (±170 Peminjam Internal "tanpa tabel baru" tanpa menyebut `internal_tenant_id`); `docs/design/UI_BLUEPRINT.md` SCR-F11 (±476 "nomor aset kedua sisi" untuk tujuan, "keduanya dapat berstatus Tertahan", "pelaku & waktu tiap langkah"). Juga C33/C35 (Closed 12 Okt 2026, G-168; C36 Closed 12 Okt 2026) |
| **Utang dari 5.8a/5.8b yang jatuh tempo di 5.9** | Dicatat 14 Oktober 2026 (5.8b, #185), **bukan terlupa**: (1) **jangan menulis di Gate** bahwa `where tenant_id` di `AssetLoanRecorder::assertBorrowerUsable` "terbukti dijaga test": `TenantScope` adalah lapis kedua (G-186 butir 2c dan 7); (2) kandidat **penjaga statis kapabilitas Policy**: pindai literal kode kapabilitas (`'x.y'`) di `app/Policies` terhadap tabel `permissions`, karena F5-T8 hanya memindai `can:` pada rute (G-186 butir 6); (3) kandidat **PHPStan untuk `tests/`** (`phpstan.neon` hanya memindai `tests/Fixtures/`, jadi berkas test 5.8b TIDAK dianalisis PHPStan; temuan dari 5.1a: `match.unhandled` di `AssetMoverTest`, offset array di `AssetTransferConcurrencyTest`); (4) telaah SSR produksi dan keadaan lintas permintaan (G-186 butir 2b): **SELESAI di 5.8c (15 Oktober 2026, G-188)**, SSR dimatikan lewat env dan penyebab bocor di test dibuktikan; (5) klaim "tiga kali hijau berturut-turut" M24 sampai M31 dan test baru di CI: **TERPENUHI** (G-140 butir 10; PR #187: run asli dan dua run ulang, attempt 1 sampai 3 semua success untuk tiga job, 15 Oktober 2026); (6) G-166 butir 6 (celah M58c) diterima sebagai utang, butir 9 ditutup "belum ada penulis `tenants.is_active`" dan dibuka lagi bila layar kelola tenant lahir (G-187). **Status per 19 Oktober 2026 (5.9, G-189):** (1) dipatuhi, tertulis sebagai catatan (a) di sign-off §10; (2) dan (3) dipindah ke baris "Utang dari Gate Fase 5" di bawah; (4) SELESAI di 5.8c; (5) TERPENUHI; (6) diterima sebagai catatan Gate (g) |
| **Utang dari Gate Fase 5** | Dicatat 19 Oktober 2026 (5.9, #190), **bukan terlupa**; rinci di G-189 dan sign-off §10; serah-terima operasional di `docs/handoff/2026-10-19-fase-6-kickoff.md`: (1) **celah pembaruan massal `assets`**: penjaga kolom terkunci `Asset::GUARDED_COLUMNS` (`app/Models/Asset.php` ±142-154) hanya bekerja di event `updating`, jadi `Asset::query()->update(...)` dan `DB::table('assets')` melewatinya; tidak ada kode aplikasi yang melakukannya (pencarian 19 Oktober 2026: hanya `down()` migrasi 5.4a dan `count()` migrasi 5.6b), tetapi builder penjaga seperti `AssetLoanBuilder` belum ada untuk `Asset`; ditutup lewat review, sepola utang `AppendOnly` di atas; (2) **penjaga statis kapabilitas Policy**: pindai literal kode kapabilitas (`'x.y'`) di `app/Policies` terhadap tabel `permissions`; F5-T8 hanya memindai `can:x.y` pada rute dan ±12 pemakaian Policy hanya dijaga perilaku oleh F5-T4 (G-186 butir 6); **kerjakan di awal Fase 6, SEBELUM Policy baru** -- **LUNAS di 6.1 (25 Oktober 2026, issue #202, G-214): `PolicyCapabilityGuardTest`** (3 berkas, 14 pemanggilan, 11 kode di `app/Policies`; 42 pemanggilan literal lain di seluruh `app/`); (3) **PHPStan untuk `tests/`**: `phpstan.neon` hanya memindai `tests/Fixtures/`, jadi berkas test Fase 5 tidak dianalisis (temuan dari 5.1a: `match.unhandled` di `AssetMoverTest`, offset array di `AssetTransferConcurrencyTest`) -- **sebagian (25 Oktober 2026, G-214): dua berkas 6.1 (`CapabilityLiteralScanner.php`, `PolicyCapabilityGuardTest.php`) masuk `paths`; sisanya (799 galat di 101 berkas) tetap utang**; (4) dua komentar usang (`Fase5IntegrationTest` F5-T9 dan `TransferLedgerListQuery::actorNames`) -- **LUNAS di PR 5.9** (hanya komentar); (5) catatan G-70 butir 1 digantikan G-179 butir 2 -- **LUNAS** (tertulis di G-70); (6) **hasil uji asap peramban pemilik atas layar Fase 5 (21 Oktober 2026): LULUS, semua sesuai ekspektasi, dengan satu temuan bukan-penghalang** (daftar uji di handoff §2): roda mouse tidak dapat menggulir dropdown daftar Ruangan tujuan di dialog Pindahkan (dugaan: panel `SearchableSelect` di portal di luar dialog modal, terkunci gulir; belum dibuktikan di peramban); issue #194; keyboard dan klik tetap berfungsi; pemilik menyetujui 21 Oktober 2026 bahwa ini bukan penghalang Gate. **LUNAS 21 Oktober 2026 oleh PR #195** (`Popover modal` pada `SearchableSelect`, commit merge 51e762d); pemilik mengonfirmasi 21 Oktober 2026 bahwa scrollnya sudah berjalan di peramban (hanya itu yang dikonfirmasi; sentuh di ponsel tidak dikonfirmasi, lihat "Utang dari polesan #192/#194/#196" butir 6); (7) **default arsitek yang TETAP terbuka, satu per satu** (tidak ikut persetujuan kelompok 19 Oktober 2026): aset Hilang boleh dihibahkan, larangan tanggal perolehan tidak lengkap pada opsi A, nilai buku pembanding di potret (G-174 butir 11); tenant tujuan nonaktif antara Diajukan dan BA final (G-174 butir 10); konfirmasi Bendahara opsi A/B, kebijakan nilai per aset dan berlaku surut, S9 (G-97, G-168 butir 5, G-178 butir 5, G-181 butir 3, G-182 butir 5); label sumber umur/pajak aset hibah (S8, G-182 butir 5, G-179); klik Terima basi 403 atau toast (S4, G-182 butir 5); catatan pinjam dibawa ke Buku (G-185 butir 10, G-186 butir 2a); aset baru di ruangan "Tidak Diketahui" (G-184 butir 13); U-98 pemulihan hibah macet (G-173 butir 10); dashboard data sungguhan (G-96, G-150); default polesan #192 yang lahir sesudah persetujuan kelompok 19 Oktober 2026, **belum dikonfirmasi pemilik** (G-190: teks `asset_status_change.none_available`, label menu "Aksi", tafsir S-01/ST-P4 untuk butir menu nonaktif; G-191: placeholder `dd/mm/yyyy`, minggu mulai Senin, kerangka 5 baris muat pertama, tablet = `md`, `rescue` menyala, satu grup `default` per layar, `DateField` mengirim teks mentah bila tidak sah); serta butir berlabel default yang tidak masuk kelompok yang disetujui: G-169 butir 6 (Tertahan tampil di kedua sisi) dan default hibah G-172 sampai G-182 selain butir yang disebut di G-189 butir 5; (8) **C19 tindak lanjut terjadwal**: catatan perubahan PRD-12/BR-159 (arti "edit manual" dibaca ulang) dan perubahan `AssetMover` (pemindahan dari "Tidak Diketahui" mencabut penanda `location_needs_verification` otomatis) -- sebelum Fase 7 dan sebelum migrasi data Fase 11 (G-189 butir 6); (9) pita Tertahan dashboard masih FIXTURE (hanya tautan hidup; G-96, G-170 butir 11) dan notifikasi telat pinjam ditunda ke Fase 10 (BR-133, BR-158); (10) menyalakan SSR kelak adalah keputusan terpisah (G-188 butir 9); (11) **utang baru dari 6.1 (G-214):** 34 literal `'capability' =>` di `MenuBuilder` dan `MasterDataCatalog` TIDAK dipindai `PolicyCapabilityGuardTest`, dan 5 pemanggilan `->has()` dengan argumen dinamis (`AppServiceProvider:209`, `MasterDataCatalog:70,91`, `MenuBuilder:144,196`) tidak dapat dipindai statis; **catatan review akhir 6.1 (tanpa perbaikan kode):** (a) T6 menghitung `callIndexes` terlalu longgar (`CapabilityLiteralScanner` ±179,186: `Hash::check($a,$b)` dan `authorize('view', $x)` tanpa titik ikut dihitung), usul hitung hanya temuan `kind = literal`; (b) fixture belum mencakup `?->has`, `has(` multi-baris, dan argumen bernama, dan T2 belum menegaskan jumlah pemanggilan persis (`assertSame(5, $scan['calls'])`); (c) tidak dipindai: `Gate::any/none/inspect`, `->canAny([...])`, `check(['a.b'])` array (0 pemakaian hari ini), dan nama method Policy pada middleware rute (`can:recordLoan,asset`: salah ketik diam-diam menolak dan tak dijaga F5-T8 maupun 6.1); (d) R1 sengaja lebar: kelak `Response::deny(__('ui.po.x'))`, `config('inventory.x')`, format tanggal `'d.m.Y'`, atau versi di atribut `#[...]` di Policy akan merah palsu; pengecualian argumen `__()`/`trans()`/`config()` ditetapkan di rencana 6.5a; (e) `finally` T3 melempar peringatan bila `mkdir`/`file_put_contents` gagal (bungkus `is_file`/`is_dir`); (f) mutasi tambahan untuk checkpoint berikutnya yang menyentuh pemindai: M10 (saring R3 dengan nama variabel `abilityResolver` -> T5 merah di batas 42), M11 (laporkan dinamis di luar Policy -> asersi dinamis T5 merah), M12 (buang `str_replace('\','/')` -> T4 merah, hanya di Windows), M13 (anggap `protected` publik -> asersi `isOriginGrant` T6 merah), M14 (hapus `T_NULLSAFE_OBJECT_OPERATOR`: belum ada test yang merah); (g) `before()` publik di Policy akan merah di T6: DIINGINKAN (jalan pintas melanggar ADR-0003), jangan dikecualikan; (h) T5 merah bila jumlah pemanggilan controller turun di bawah 42 karena refactor sah: turunkan batas dengan alasan tertulis; (i) baris 6.1 di §20D ditambah nomor PR dan hash merge setelah merge; (12) **utang baru dari 6.2a (G-221, G-224; daftar lengkap butir review akhir di G-224(f)):** `tenant_id` tidak ditulis tak-berubah di `AssetChildItem`, `Asset`, dan builder lain, dan jalur `insert`/`insertOrIgnore`/`insertGetId`/`insertUsing`/`updateOrInsert` tidak ditutup builder mana pun (hanya `AssetMaintenanceSchedule` yang menutup `tenant_id`); pertanyaan pemilik G-222 (hibah dan jadwal) dan G-223 (`next_due_at` >= `last_maintained_at`); (13) **utang baru dari 6.2b (G-230):** (a) frame Figma SCR-L16 (Master Jenis Pekerjaan) belum dibuat, layarnya dibangun tanpa frame dari pola Divisi; (b) frame Figma SCR-C15 yang ada memakai pil merah padat untuk "Perlu Jadwal Maintenance" dan label basis lama, bertentangan dengan K-06 dan keputusan D3 (G-228): kode TIDAK mengikuti frame, frame perlu diperbarui; (c) migrasi desain ke FigCraft sudah diputuskan pemilik tetapi alur agen dan dokumen desain belum diubah; (d) P8 (`MasterUsageQueryCountTest` untuk layar Jenis Pekerjaan) tidak dapat dibuktikan merah sampai 6.3 mengisi `sources()` untuk `master_work_types`; (14) **utang baru dari 6.2d (G-233, G-237, G-240):** (a) K3/G-233 (jalur hibah tanpa pemeriksaan kapabilitas) adalah default arsitek, menunggu konfirmasi pemilik; (b) K7/G-237: aset yang sudah Dihibahkan sebelum 6.2d dan masih berjadwal aktif dinonaktifkan manual; kueri baca-saja untuk memeriksa: jadwal `is_active = 1` yang asetnya berstatus kode `DIHIBAHKAN`; (c) **risiko untuk 6.3 dan 6.2c:** setiap pembuat atau pengubah baris jadwal (`MaintenanceRecorder`, penawaran jadwal di wizard) WAJIB mengunci aset lebih dulu (aset -> jadwal); bila tidak, pencarian id tanpa kunci di `deactivateForGrant` dapat melewatkan baris yang baru di-commit |
| **Utang dari polesan #192/#194/#196** | Dicatat 22 Oktober 2026 (issue #198), **bukan terlupa**; semuanya **bukan penghalang** (Gate 5.9 sudah ditandatangani 21 Oktober 2026; Fase 6 tidak menunggu butir ini); rujukan keputusan G-190 dan G-191: (1) **live region kerangka daftar tertunda**: `role="status"` + `aria-busy` dipasang bersama isinya dan dicabut saat data tiba (`resources/js/components/deferred-list.tsx`), sehingga kemungkinan tidak diumumkan pembaca layar; BELUM diuji dengan pembaca layar; (2) permintaan tertunda untuk `page > 1` menjalankan `total()` dua kali (`MovementController`, `LoanController`, `TransferLedgerController`); (3) filter tanggal Pemindahan/Buku: teks setengah jadi ikut ke URL dan diabaikan server tanpa tanda di layar; (4) `resources/js/components/ui/dialog-callers.test.ts` rapuh (pemindaian `indexOf('>')`): lulus palsu bila kelas memuat `>`, salah tangkap bila `DialogContent` tanpa `className`; (5) kedipan kerangka sesudah Kembalikan/Koreksi belum dibuktikan (uji asap); (6) `SearchableSelect` kini `Popover modal` (PR #195): pemicu `aria-hidden`, body `pointer-events: none`, fokus kembali asinkron; berlaku juga di luar dialog (Daftar Aset, Pemindahan massal); scroll di peramban dikonfirmasi pemilik 21 Oktober 2026, sentuh di ponsel BELUM dikonfirmasi; (7) tidak ada test komponen untuk `Field` lokal di halaman Invoice dan wizard Catat Aset (tanggal): hanya tercakup lewat `TextField`, test Edit, dan test `DateField`; (8) pelonggaran data test jumlah query Buku (baris Tertahan pinjam-Selesai 3 menjadi 1 karena batas 10 kode `LocationFactory`; perbandingan sedikit lawan banyak tetap tumbuh); (9) konvensi test layar tertunda (`Route::flushController()` setelah mengganti binding di tengah test; batas 10 kode `LocationFactory`; isolasi diukur pada respons tertunda dengan kontrol positif) hanya berupa docblock di `tests/Concerns/LoadsDeferredInertiaProps.php`, belum di `CLAUDE.md` (pemilik belum memutuskan); (10) **seeder dummy di checkout pemilik tidak ada di git** (`database/seeders/DummyAssetSeeder.php`, `DummyMasterDataSeeder.php`, `database/seeders/data/`, `tests/Feature/Seeders/`): belum diputuskan; syarat sebelum commit: test untuk `DummyMasterDataSeeder` dan nama fiktif; (11) Figma halaman 2 dan 3 belum diselaraskan dengan drawer bercabang dan header baru; Detail Ruangan masih memakai tablist lama (bukan `TabStrip`); `viewport-fit=cover` sengaja tidak ditambahkan (safe-area belum berefek di iPhone); (12) butir "Cincin fokus" di atas: `mobile-bottom-nav.tsx` kemungkinan sudah lunas, perlu dicek visual |

| **Utang dari 6.3a (Pemeliharaan internal: backend)** | Dicatat 26 Oktober 2026 (issue #220), **bukan terlupa**; rinci di G-241 sampai G-248: (a) **Penyimpanan berkas (foto aset, ruangan, BA hibah, foto pemeliharaan) -- BELUM DIPUTUSKAN:** pemilik bertanya 26 Okt 2026 apakah foto bisa disimpan di Google Drive. Semua berkas kini di disk Laravel (foto pemeliharaan lewat `config('inventory.maintenance_photo_disk')`, bawaan `local`, jadi siap dipindah lewat konfigurasi). Google Drive TIDAK disarankan (lambat, kuota API, isolasi tenant dan privasi sulit dijaga, butuh dependensi baru). Kandidat: (1) object storage kompatibel S3 (Cloudflare R2, Backblaze B2, dan lain-lain; butuh `league/flysystem-aws-s3-v3`, perlu persetujuan pemilik); (2) tetap disk server + cadangan terjadwal ke tempat lain (**saran jangka dekat**); lainnya: Nextcloud/WebDAV-SFTP, layanan gambar (Cloudinary/ImageKit; tidak cocok untuk berkas internal). **DINILAI DAN TIDAK DIPILIH:** gambar/video sebagai BLOB di database MySQL (usulan komentar Reddit yang dibawa pemilik 26 Okt 2026): cadangan MySQL membengkak dan pemulihan lambat (butuh cadangan inkremental yang belum ada), butuh lapisan cache filesystem sendiri (kerumitan pindah ke aplikasi), alasan "keamanan tinggi" tidak berlaku karena akses sudah dijaga controller (tenant + kapabilitas), dan menyimpang dari pola path-di-database (ADR-0007, kolom `*_path`); layak dipertimbangkan nanti hanya untuk berkas sangat sensitif dan sedikit (mis. BA hibah final) sebagai keputusan/ADR terpisah. Keputusan memilih penyimpanan selain disk server menjadi ADR. **Syarat tetap:** berkas dilayani lewat controller dengan pemeriksaan tenant dan kapabilitas, tidak pernah URL publik. (b) **A2 PO aktif:** pemeliharaan pada aset dalam PO aktif tidak ditolak di 6.3a (default arsitek); 6.5a memutuskan ulang. (c) **A14:** tidak ada koreksi/pembatalan catatan (salah ketik tak bisa diperbaiki); putuskan bila pemilik meminta. (d) **Kolom jalur vendor** menyusul di 6.7/6.8 (K6); saat itu penjaga kolom `asset_maintenances` pindah ke pola `unlocking()` (kolom diisi sekali). (e) **Risiko 6.2c/6.3:** setiap pembuat atau pengubah jadwal wajib mengunci aset lebih dulu (G-245) -- risiko "aset dulu lalu jadwal" bagi 6.2c bila dikerjakan kelak. (f) **BR-150/DD-35 (kapitalisasi biaya) lawan G-197 lawan urutan prioritas dokumen:** MRD v9.5 memuat BR-150, G-197 menundanya ke Fase 9, dan aturan prioritas di `CLAUDE.md` (dokumen sumber v9.5 menang kecuali ADR) berbeda bunyi dengan `docs/INDEX.md` §Source of Truth Priority; **pemilik perlu meluruskan** (dicatat sebagai **C46, OPEN**, tanpa memutuskan isinya). Penjaga `MaintenanceCapitalizationGuardTest` memerahkan test begitu `asset_depreciations` ada. (g) **Jebakan 6.4:** `MenuBuilder::childGroup()` memakai ASSET_CHILDREN sebagai bawaan; periksa saat menambah anak menu Pemeliharaan. (h) **Celah cek-lalu-buang Jenis Pekerjaan:** `IsMasterData::discard()` memeriksa pemakaian lalu membuang (pola semua master); catatan yang lahir di antara keduanya tidak ditahan database (kunci asing RESTRICT hanya melindungi hapus permanen); hook `creating` model hanya mencocokkan tenant aset, bukan tenant Jenis Pekerjaan (recorder yang menjaganya, G-242). (i) **Menunggu konfirmasi pemilik** (default arsitek): batas foto 5 MB, ekstensi, batas catatan 2000 karakter, tenant Jenis Pekerjaan, kompromi K9 (biaya dan pencatat hanya `maintenance.view`; C23 OPEN). (j) **Celah penjaga (temuan review akhir):** `MAINTENANCE_PHOTO_DISK` dapat diarahkan ke disk `public` tanpa penjaga apa pun (berkas lalu terjangkau URL publik, melanggar syarat tetap di butir (a)); `MaintenanceRecorder::record()` tidak menolak dipanggil di dalam transaksi luar yang sudah membaca (hanya docblock/G-245, bukan penjaga kode); data jadwal rusak (interval kosong, jangkar tidak sah) menghasilkan 500: `normalizeDefinition()` ada di luar `try` dan `InvalidArgumentException` dari `next()` tidak ditangkap. (k) **Untuk 6.3b:** galat `asset_locked` jatuh ke kunci `asset`, galat jadwal (`no_active_schedule`, `older_than_last`, `schedule_unreachable`, `schedule_changed`) ke kunci `update_schedule` (`older_than_last` ke `maintenance_date`), dan `expected_next_due_at` yang hilang ditolak request; keadaan baru "jadwal sekali-saja nonaktif dengan `next_due_at` null" (K3 B') harus tampil benar di tab Jadwal dan masuk uji asap peramban; riwayat, foto, dan `condition_note` terlihat Auditor dan peran `asset.view` lain (K9; hanya biaya dan pencatat yang dijaga `maintenance.view`) |

> **Empat utang UI lama (dijadwalkan di 4.4b) — lunas 30 September 2026** (#127, tahap chore 4.4b): (1) breadcrumb halaman aset kini kunci teks `asset_breadcrumb.*` yang diterjemahkan `Breadcrumbs`; (2) filter Ruangan di Daftar Aset kini `Popover` + pencarian (komponen umum `ui/searchable-select.tsx` di atas `ui/popover.tsx`; desain Figma `262:169`, `262:193`, `262:210`); paket `@radix-ui/react-popover` dipasang atas persetujuan pemilik proyek 30 September 2026, `cmdk` tidak dipasang (pencarian disaring sendiri di klien); (3) `ui/input.tsx` (dan pemicu `ui/select.tsx`) tidak lagi mematikan garis fokus global, memakai `caret-primary focus-visible:border-primary`; (4) teks sr-only "Close" di `ui/dialog.tsx` dan `ui/sheet.tsx` kini `component.close` ("Tutup").

---

# 7. Fase 2 — Access, Tenant & Application Shell

**Target milestone:** M2 — Secure Shell Ready

## 2.1 Infrastructure Schema

Tabel infrastruktur utama:

```text
users
tenants
roles
permissions
role_permissions
user_tenant_roles
sessions
cache
jobs
failed_jobs
```

Tambahkan tabel histori akses bila PRD/ADR final memang mensyaratkannya.

Constraint:

```text
UNIQUE(user_id, tenant_id)
```

## 2.2 Authentication

- SCR-A01 Login
- logout
- inactive user handling
- rate limiting
- session regeneration
- safe session invalidation

## 2.3 Tenant Context

- SCR-A02 Tenant Selection
- auto-select jika hanya satu tenant tersedia
- `active_tenant_id` di session
- server-side tenant access validation
- invalid/revoked tenant protection

## 2.4 Tenant Switcher

- SCR-A03
- explicit tenant switch action
- server-side access revalidation
- redirect ke Dashboard tenant baru
- clear tenant-specific transient context jika diperlukan

## 2.5 Authorization / RBAC

```text
User
 ↓
Active Tenant
 ↓
One Role
 ↓
Role Permissions
 ↓
Gate / Policy
 ↓
MenuBuilder / Route Authorization
```

Semantik UI:

- `✓` = dapat melihat screen + aksi sesuai kemampuan
- `L` = read-only, aksi mutasi tidak dirender
- `—` = screen/menu tidak dirender; direct URL harus ditolak server-side

Sumber nilai `✓` / `L` / `—` _(baru 16 Sep 2026)_: kapabilitas lihat per modul ditambah kapabilitas tindakan, keduanya di matriks `docs/prd/10-multi-tenant-user-akses.md`. Layar baca dirender bila role memegang kapabilitas lihat modulnya; layar tindakan dirender bila role memegang kapabilitas tindakannya; tombol disaring per kapabilitas tindakan.

Bedakan:

```text
Unauthorized
→ action tidak dirender

Authorized but business-rule blocked
→ action dirender disabled + alasan
```

## 2.6 Profile & Error Pages

- SCR-A04 Profile
- SCR-A05 Change Password
- SCR-A06 403
- SCR-A07 404

## 2.7 Application Shell

### Desktop

- system identity
- persistent tenant indicator
- server-authorized sidebar
- global search shell
- notification control
- profile control
- menu hanya memuat simpul yang layarnya **sudah dibangun**; simpul untuk modul fase berikutnya tidak dirender sampai layarnya ada, meski role berwenang _(baru 16 Sep 2026)_

### Mobile

```text
Dashboard
Aset
SCAN
Tugas Saya
Lainnya
```

SCAN tetap menjadi entry point paling prominent.

## 2.8 Dashboard Provider

- DashboardDataProvider
- FixtureDashboardProvider
- DashboardComposer
- provider selection explicit + fail closed

## 2.9 Dashboard UI

Komposisi yang sudah disepakati:

### Inventaris

1. Butuh Tindakan
2. Operasional
3. Informasi

### Bendahara

1. Nilai
2. Penyusutan & biaya
3. Laporan / distribusi

### Auditor

1. Audit Saya
2. Periode Berjalan
3. Belum Dikerjakan

**Selesai `[x]` — 28 Agustus 2026.** Komposisi seluruh **7 role** sudah diputuskan dan berstatus Ratified di
`docs/design/DASHBOARD_BLOCK_MAPPING.md`: Inventaris (action-first), Bendahara (financial-first),
Auditor (audit-first), Romo (signing-first), Sekretariat (informational-first), Admin (sama seperti
Inventaris), Sie Sarpras (action-first disaring wewenang). Menutup C7 dan C8.

## 2.10 Tugas Saya

- SCR-B02
- TaskProvider
- FixtureTaskProvider
- TaskQueue
- deterministic ordering
- positive empty state

## 2.11 Group A+B Integration Tests

- auth
- tenant selection
- tenant switch
- tenant isolation
- one-role-per-tenant constraint
- RBAC
- unauthorized menu omission
- dashboard provider
- task provider
- responsive smoke tests

## Gate Fase 2

- seluruh Group A+B berfungsi
- tenant isolation tervalidasi
- direct unauthorized URL menghasilkan 403
- role/menu behavior sesuai matrix
- desktop/mobile shell stabil
- test backend/frontend hijau

> **Sign-off checkpoint 2.14 -- 24 September 2026.** Keenam butir di atas dikutip ke bukti
> sungguhan, bukan klaim tanpa rujukan:
>
> - **Seluruh Group A+B berfungsi** -- `tests/Feature/Integration/GroupABIntegrationTest.php`
>   (checkpoint 2.13) menempuh alur penuh login -> SCR-A02 -> dashboard -> Tugas Saya ->
>   tenant switch dalam satu test, bukan komponen lepas-lepas.
> - **Tenant isolation tervalidasi** -- `TenantScopeTest` (query tidak pernah menyeberang tenant,
>   checkpoint 2.3) + `GroupABIntegrationTest::test_inventaris_end_to_end_...` (dashboard dan
>   Tugas Saya SY vs JP terbukti beda datanya dalam satu sesi login yang sama, bukan dua test
>   terpisah).
> - **Direct unauthorized URL menghasilkan 403** -- `AbilityPerRequestTest` (checkpoint 2.4),
>   `TasksControllerTest::test_roles_without_task_view_are_forbidden_direct_url_access`
>   (checkpoint 2.12), dan `GroupABIntegrationTest::test_bendahara_end_to_end_never_reaches_tugas_saya`
>   (bendahara ditolak 403 di `/tasks` walau sudah login dan pilih tenant sungguhan).
> - **Role/menu behavior sesuai matrix** -- `PermissionMatrixSeedTest` (57 permission / 180
>   pemetaan sesuai PRD-10, checkpoint 2.4) + `MenuBuilderTest` (checkpoint 2.9) +
>   `GroupABIntegrationTest` yang memakai `RolePermissionSeeder` SUNGGUHAN, bukan role sintetis --
>   pertama kalinya matriks produksi diuji ujung ke ujung lewat HTTP.
> - **Desktop/mobile shell stabil** -- `desktop-sidebar.test.tsx` + `mobile-bottom-nav.test.tsx`
>   (checkpoint 2.13, smoke test pertama untuk App Shell 2.9): kedua sisi tidak jatuh untuk menu
>   penuh maupun menu tersaring habis, slot keempat mobile (AC-09) terbukti kosong dengan aman.
> - **Test backend/frontend hijau** -- dijalankan ulang di `main` gabungan (bukan cuma branch
>   sebelum merge): `vendor/bin/pint`, `vendor/bin/phpstan analyse` (0 error), `php artisan test`
>   (148 lolos, 2 skip berdokumen sejak checkpoint 2.2), `npm run test` (vitest, 10 lolos),
>   `npm run build`, `npm run check` -- seluruhnya hijau. `php artisan migrate:fresh --seed`
>   terhadap MySQL sungguhan TIDAK terverifikasi ulang di sini (server MySQL tidak tersedia di
>   container agent saat checkpoint 2.13/2.14 dikerjakan) -- tidak ada migrasi baru sejak 2.12,
>   risikonya rendah, tapi tetap dicatat sebagai utang periksa di mesin Windows sebelum Fase 3
>   menyentuh schema baru.

---

# 8. Fase 3 — Master Data Foundation

**Bagian awal menuju milestone:** M3 — Asset Registry Ready

> Asset Core tidak boleh dibangun serius sebelum master data fundamental cukup stabil.

## 3.1 Struktur Kategori

```text
Kategori Induk
   ↓
Sub Kategori
   ↓
Jenis Barang
```

Cakupan:

- numeric code
- active/inactive
- soft delete sesuai requirement
- blocked numbering jika requirement menentukan

## 3.2 Custom Fields

Field dinamis berdasarkan jenis/kategori barang.

Contoh:

```text
CCTV
├── IP Address
├── Brand
└── Posisi Kamera
```

## 3.3 Satuan Hitung

- controlled master
- tidak free-text

## 3.4 Lokasi dan Ruangan

```text
Tenant
└── Lokasi Utama
    └── Ruangan
```

## 3.5 Karakteristik Ruangan

- field terstruktur/dinamis sesuai PRD
- authorization sesuai role matrix

## 3.6 Master Status Aset

Status configurable dan memiliki behavioral flags.

Business logic tidak boleh bergantung pada nama status seperti `Rusak`, `Baik`, dan sejenisnya.

## 3.7 Master Referensi Lain

Sesuai PRD:

- Divisi Pengelola
- Alasan Pemindahan
- Jenis Pekerjaan
- Mitra
- Donatur
- Peminjam
- Kelompok Pajak
- kata kunci barang habis pakai
- master referensi lain yang ditetapkan requirement

## 3.8 Pengguna & Akses _(baru 16 Sep 2026)_

Layar kelola pengguna dan role (Daftar Pengguna, Form Pengguna, Pemberian Role, Ganti Role, Detail Pengguna beserta riwayat hak akses dan riwayat perubahan nama/email) dibangun di fase ini, bersama master data.

- wewenang `user-role.manage`, diperiksa terhadap tenant sasaran sesuai pengecualian di PRD-10
- galat "pengguna sudah punya role di tenant ini"; ganti role sebagai tindakan sendiri
- riwayat hak akses dari `user_tenant_role_events`, hanya-tambah

> **Dipecah menjadi checkpoint kerja 24 September 2026** -- lihat §20A beserta delapan keputusan
> perencanaan pemilik proyek (K-1 s/d K-8).

## Gate Fase 3

- master inti stabil
- authorization master tervalidasi
- tidak ada business-critical free-text yang seharusnya menjadi master
- Asset Core dapat menggunakan foreign key/reference yang stabil

> **Sign-off checkpoint 3.10 -- 25 September 2026.** Keempat butir di atas dikutip ke bukti
> sungguhan, bukan klaim tanpa rujukan:
>
> - **Master inti stabil** -- 14 tabel master/referensi lahir di 3.1-3.8 (Satuan, Status Aset,
>   Kata Kunci Habis Pakai, Kategori Induk, Sub-kategori, Jenis Barang, Custom Field, Divisi,
>   Alasan Pemindahan, Peminjam, Jenis Pekerjaan Pemeliharaan, Mitra, Donatur, Lokasi Utama,
>   Ruangan), seluruhnya di atas pola tunggal `IsMasterData`/`MasterRecord` (soft delete dua
>   lapis nonaktif+dibuang, BR-08; hapus permanen dan buang baris terpakai ditolak di event
>   model, bukan controller, BR-09). Jumlah test naik konsisten tiap checkpoint tanpa regresi:
>   175 (3.1) -> 194 (3.2) -> 207 (3.3a) -> 244 (3.3b) -> ... -> 315 saat ini (313 lolos, 2 skip
>   berdokumen sejak 2.2).
> - **Authorization master tervalidasi** -- `PermissionMatrixSeedTest` (57 permission / 180
>   `role_permissions` sesuai PRD-10, dikunci sejak 2.4) + `PartnerMasterRestrictionTest`
>   (BR-152, Mitra Admin tenant SY saja) + `Fase3IntegrationTest` (checkpoint 3.9, alur HTTP
>   sungguhan): Inventaris ditolak 403 langsung dari `master-data.main-locations.index` dan
>   `users.index`, Admin lintas tenant terbukti terisolasi benar (Lokasi Utama SY vs JP beda
>   kode, jangkauan Pengguna & Akses PRD-10 tidak berubah walau tenant aktif pindah) --
>   bukan lagi komponen lepas-lepas seperti sebelum 2.13/3.9.
> - **Tidak ada business-critical free-text yang seharusnya menjadi master** -- setiap daftar
>   nilai stabil yang disebut PRD-01/02/07/10 dalam cakupan Fase 3 sudah jadi master/enum
>   sungguhan (termasuk Kelompok Pajak sebagai enum `TaxGroup`, keputusan 3.3a-G -- nilainya
>   tetap dari dokumen, bukan diedit Admin). Satu-satunya kolom teks bebas yang tersisa
>   (`location_characteristics.name`/`unit`/`notes`, `partners.work_category`,
>   `borrowers.institution`/`address`, `donors.address`) punya alasan tertulis di komentar
>   migrasi masing-masing kenapa SENGAJA bukan master (mis. karakteristik ruangan BR-15:
>   "catatan bebas isi tetap Ruangan ... sengaja bukan aset", bukan daftar nilai berulang
>   lintas baris) -- bukan kelalaian yang belum ditinjau.
> - **Asset Core dapat menggunakan foreign key/reference yang stabil** -- seluruh master
>   memakai UUID (`HasUuids`) sebagai primary key; kode Kategori Induk (3 digit 010-990,
>   BR-03) dan kode Lokasi Utama (2 digit kelipatan 10, global) dibuat sekali lewat
>   `HasStableCode` dan tidak berubah walau nama diganti (BR-09), sehingga rujukan tidak putus.
>   `master_items` -> `master_categories`, `category_custom_fields` -> `master_categories`,
>   `locations` (Ruangan) -> `locations` (Lokasi Utama), `location_characteristics` ->
>   `locations` sudah memakai foreign key sungguhan, bukan string bebas -- dicatat eksplisit
>   di penutupan 3.3a: "tabel aset sungguhan memakai `master_category_id`". `AssetUsageProvider`
>   (ADR-0004) sengaja jadi satu-satunya batas fixture yang Fase 4 ganti dengan hitungan FK
>   sungguhan, tanpa mengubah skema master itu sendiri.
>
> **Rantai pemeriksaan penuh** dijalankan ulang di `main` gabungan (commit `c2ecf67`, sesudah
> PR #97/#99/#100 merge): `vendor/bin/pint --dirty` (bersih), `vendor/bin/phpstan analyse`
> (0 error), `php artisan test` (315 test, 313 lolos, 2 skip berdokumen sejak checkpoint 2.2,
> 1695 assertion), `npm run test` (vitest, 19 lolos), `npm run check` (format + lint bersih),
> `npm run build` (sukses), `php artisan migrate:fresh --seed` terhadap MySQL 8 sungguhan (3
> tenant / 7 role / 57 permission / 180 `role_permissions`, cocok CLAUDE.md) -- seluruhnya
> hijau. **Fase 3 (Master Data Foundation) resmi ditutup.**

---

# 9. Fase 4 — Asset Core & Acquisition

**Target milestone:** M3 — Asset Registry Ready

**Status (8 Oktober 2026):** `[x]` Tertutup -- Gate Fase 4 ditandatangani 8 Oktober 2026 (M3 Asset Registry Ready tercapai). Penomoran isi di bawah (4.1-4.11) adalah cakupan; **penomoran kerja ada di §20B** -- rujukan "Phase 4.x" dalam percakapan kerja berarti §20B. Checkpoint kerja 4.1 sampai 4.8 selesai (4.6 QR Aset & Titik Masuk Scan, 7 Oktober 2026; 4.7 Integration Test Fase 4 dan 4.8 Phase Gate Fase 4, 8 Oktober 2026).

## 4.1 Asset Data Model

Satu unit fisik = satu asset record.

```text
10 kursi
=
10 asset records
=
10 nomor aset
=
10 QR asset
```

## 4.2 Draft Asset

Draft:

- belum memiliki nomor aset final
- tidak masuk statistik
- tidak masuk audit
- memiliki visual draft yang berbeda

## 4.3 Single Asset Entry

```text
Create Draft
→ isi data
→ validasi
→ finalisasi
→ generate nomor aset
→ generate QR
```

## 4.4 Mass Asset Entry

Satu pengadaan massal tetap menghasilkan record per unit.

## 4.5 Excel Import

- upload
- parse
- preview
- validation
- row errors
- correction
- final import

## 4.6 Asset Numbering

- sesuai format requirement
- concurrency-safe
- tidak menghasilkan nomor ganda

## 4.7 Asset Detail

- identity
- custom fields
- location
- status
- finance
- photos
- documents
- lifecycle/history summary

## 4.8 Item Anak

### Tipe A

Kewajiban/berjadwal.

### Tipe B

Komponen fisik.

Tidak boleh disatukan jika behavior requirement berbeda.

## 4.9 QR

Dua domain QR:

```text
QR Asset
→ plain nomor aset

QR Room
→ URL halaman ruangan
```

## 4.10 Global Scan Entry Point

- mobile-first
- asset scan
- room scan
- context-aware destination

## 4.11 Pembacaan Invoice — Diputuskan: Gemini AI, prasyarat dokumen selesai `[x]`

**Dicatat 8 September 2026, diputuskan 25 September 2026** bersama pemilik proyek, lewat
sesi perencanaan checkpoint kerja Fase 4 (lihat §20B dan
`docs/handoff/2026-09-25-fase-4-kickoff.md` §3A).

Requirement yang berlaku *sebelum* keputusan ini menetapkan pembacaan invoice memakai
**OCR library open-source**, bukan layanan AI:

| Aturan                                                | Isi                                                                                                                        |
| ----------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------- |
| AD-10 (`docs/architecture/overview.md`)               | OCR memakai library open-source; kandidat Tesseract / PaddleOCR. Alasan: hindari biaya API komersial                       |
| NFR-09 (`docs/prd/13-non-functional-requirements.md`) | OCR memakai library open-source dan gratis, menghindari biaya berlangganan API komersial                                   |
| BR-116–118, FR-05 (`docs/prd/03-perolehan-aset.md`)   | Hasil mentah OCR tidak disimpan; hasil baca wajib dikonfirmasi petugas; pemilahan item invoice dilakukan manual di SCR-C08 |

**Keputusan pemilik proyek, 25 September 2026: pakai Gemini (AI dari Google)** —
bukan pustaka OCR lokal, dan bukan ditunda. Enam pertanyaan di bawah ini (dicatat sejak
8 September 2026) sudah terjawab:

| # | Yang perlu diputuskan | Jawaban 25 September 2026 |
| - | --- | --- |
| 1 | Apakah NFR-09 dilonggarkan? | **Ya** — Gemini API komersial (tier gratis terbatas) dipilih menggantikan syarat "open-source gratis". NFR-09 direvisi 25 September 2026 (lihat di bawah) |
| 2 | Apakah AD-10 diganti? | **Ya** — Tesseract/PaddleOCR digantikan Gemini. AD-10 direvisi 25 September 2026 (lihat di bawah) |
| 3 | Privasi data invoice (nama pemasok, nominal, nomor nota dikirim ke pihak ketiga) | **Boleh, dengan syarat**: layar unggah invoice menampilkan pemberitahuan jelas ke petugas bahwa data dikirim ke Google, sebelum invoice diunggah |
| 4 | Pemilahan item (SCR-C08) tetap manual, atau ikut diserahkan ke model? | **Tetap manusia** yang memilih baris invoice mana jadi baris aset. Gemini hanya membantu membaca teks, tidak memutuskan pemilahan |
| 5 | Apakah BR-117 ("hasil mentah OCR tidak disimpan") tetap berlaku untuk keluaran model | **Tetap berlaku** — hasil mentah bacaan Gemini tidak disimpan, hanya hasil yang sudah dikonfirmasi/disunting petugas |
| 6 | Perilaku saat layanan tidak dapat dijangkau (jaringan/kuota) | **Tetap sama seperti sekarang**: gagal → form kosong, petugas isi manual. Bukan dianggap error yang menghentikan alur |

### Yang wajib diselesaikan lebih dulu — selesai 25 September 2026 (issue #107)

Keputusan di atas menabrak dua aturan yang berstatus Accepted/frozen, jadi tetap mengikuti
§22 Change Control walau arah keputusannya sudah jelas. Ketiganya sudah dijalankan.
Tier yang dipilih pemilik proyek: **tier gratis**, dengan pemberitahuan ke petugas yang
menyebut bahwa isi invoice dapat dipakai Google untuk memperbaiki produknya:

1. `[x]` **Revisi tertulis NFR-09** (`docs/prd/13-non-functional-requirements.md`) — longgarkan syarat "open-source gratis" untuk modul ini, catat alasan (Gemini dipilih pemilik proyek 25 September 2026).
2. `[x]` **Revisi tertulis AD-10** (`docs/architecture/overview.md`) — ganti kandidat Tesseract/PaddleOCR dengan Gemini, catat cakupan (hanya baca teks invoice, bukan pemilah item).
3. `[x]` **ADR baru** — [ADR-0011](adr/0011-pembacaan-invoice-gemini.md) — yang mencatat keputusan ini secara resmi (dasar, alternatif yang ditolak, konsekuensi — termasuk risiko kuota/biaya API komersial dan pemberitahuan privasi ke petugas).

Dengan ketiganya selesai, fitur Gemini di checkpoint 4.2 (§20B) boleh dikodekan mengikuti
[ADR-0011](adr/0011-pembacaan-invoice-gemini.md).

### Catatan

Pertahanan kualitas data pada FR-05 tahap 3 dan 4 — pemilahan item manual, lalu konfirmasi
manual sebelum simpan — bukan kekurangan yang menunggu diisi otomatisasi. Keduanya
sengaja ada, dengan alasan yang sama seperti validasi ketat pada impor Excel: mencegah
jalan pintas yang melewati pertahanan kualitas data, akar masalah sistem Excel lama.
Apa pun teknologi pembacanya, kedua titik itu perlu diputuskan secara sadar, bukan hilang
sebagai efek samping.

## Gate Fase 4

- asset dapat dibuat sampai final
- nomor aset unik
- QR dapat dicetak/dibaca
- asset detail lengkap
- mass input dan import tervalidasi
- tenant isolation terjaga

**Status: `[x]` TERTUTUP -- 8 Oktober 2026 (checkpoint 4.8, issue #152). Milestone M3 Asset Registry Ready tercapai.**

> **Sign-off checkpoint 4.8 -- 8 Oktober 2026.** Keenam butir di atas dikutip ke bukti
> sungguhan. Dua butir lulus **dengan catatan** yang diterima pemilik proyek (pernyataan
> final 8 Oktober 2026), bukan lulus tanpa catatan:
>
> - **Aset dapat dibuat sampai final -- PASS.** Alur HTTP sungguhan wizard -> draft ->
>   finalisasi -> nomor -> stiker -> kartu scan terbukti `Fase4IntegrationTest` T1; wizard
>   (simpan draft per langkah, finalisasi, Input Massal) oleh
>   `AssetWizardTest` dan `AssetInvoiceTest`; finalisasi dua proses bersamaan hanya menghasilkan satu aset (M2,
>   MySQL; F-1 diperbaiki di 4.7b, G-67).
> - **Nomor aset unik -- PASS.** Kolom `assets.asset_number` UNIQUE; `AssetNumberIssuerTest`
>   (14 test: format, urutan, nomor batal tidak dipakai ulang, penghitung per Kategori Induk
>   dan tenant); `Fase4IntegrationTest` T2 (nomor berurutan lintas Input Tunggal, Massal,
>   Impor, dan finalisasi gagal); uji MySQL sungguhan M1 (dua draft berbeda), M1b (dua pencatat
>   di penghitung yang sama; F-3 deadlock diperbaiki), M2, dan M7 (konfirmasi impor sesi
>   sama dua kali).
> - **QR dapat dicetak/dibaca -- PASS DENGAN CATATAN.** Diterima pemilik proyek atas uji
>   manual Android Chrome 7 Oktober 2026 (scan aset, QR ruangan, input manual, nomor ngawur,
>   izin kamera ditolak) ditambah input manual. **Catatan Gate:** (a) iPhone/iPad dan Chrome
>   desktop (Windows/Linux, tanpa `BarcodeDetector`) hanya input manual, G-55; opsi paket
>   `barcode-detector` butuh persetujuan dependensi; (b) uji kamera tidak dapat dijalankan di CI;
>   (c) cetak uji fisik stiker 3/4/5 cm (G-14, C28) dan uji Gemini dengan kunci asli (G-12) tidak
>   tercatat sebagai uji -- menjadi uji lapangan pemilik, bukan penghalang Gate.
> - **Detail aset lengkap -- PASS DENGAN CATATAN.** Detail Aset sembilan tab (`AssetDetailTest`,
>   `show.test.tsx`, T1). **Catatan Gate:** (a) empat tab kosong berketerangan sampai fase
>   pemiliknya lahir: jadwal (`schedule`), riwayat pemindahan (`movement_history`), riwayat
>   pemeliharaan (`maintenance_history`), riwayat penyusutan (`depreciation_history`);
>   (b) invoice aset final tidak bisa dibuka dari tab Dokumen (rute `invoice.file` hanya ada di
>   grup wizard) -- keputusan pemilik: **utang**, bukan penghalang Gate (§6).
> - **Input massal dan impor tervalidasi -- PASS.** `AssetWizardTest` (Input Massal),
>   `AssetImportTest` (templat per Sub-kategori, validasi per baris dengan alasan gagal,
>   konfirmasi), `Fase4IntegrationTest` T2, dan M7 (impor ganda tertolak).
> - **Isolasi tenant terjaga -- PASS.** `Fase4IntegrationTest` T3 (tiga tenant terisolasi di semua
>   pintu: daftar, detail, edit, ubah status, Item Anak, stiker, scan, ruangan; objek tenant lain = 404), M6 (scan lintas
>   tenant di collation MySQL), dan C27 ditutup (G-68). T4 (tujuh role dari matriks seed) dan T5
>   (status milik proses mengunci semua pintu) melengkapi.
>
> **Verifikasi independen `arsitek-opus` (8 Oktober 2026)**, dikutip dari laporan Gate: CI `main`
> `d55ad0c` hijau di ketiga job (`lint · typecheck · test`, `migrate · seed (MySQL)`, `concurrency (MySQL)`);
> 19 dari 19 test Fase 4 + matriks + penjaga lulus;
> 663 test aset/scan (650 lulus, 13 skip
> karena grup `mysql` di SQLite); grup `mysql` 13 dari 13 hijau di MySQL 8; Pint, PHPStan, `vp
> test` (293 test), dan `npm run check` bersih; `migrate:fresh --seed` di database uji MySQL
> menghasilkan 3 tenant / 7 role / 57 permission / 180 `role_permissions`; 483 kunci teks yang
> dipakai TSX semuanya ada di `lang/id/` (tidak ada yang hilang); tidak ada sisa fixture, `dd()`,
> atau `console.log`. **Fase 4 (Asset Core & Acquisition) resmi ditutup; M3 tercapai.**
>
> **Utang yang dibawa ke fase berikutnya** (bukan terlupa) dikelompokkan menurut fase jatuh
> tempo di §6 "Utang dari Gate Fase 4", ditambah C28, C29, dan C30 di
> `docs/CONTEXT_VALIDATION_CONFLICTS.md`. Serah-terima: `docs/handoff/2026-10-08-fase-5-kickoff.md`.

---

# 10. Fase 5 — Movement & Loan

**Target milestone:** M4 — Asset Operations Ready

> **Penomoran.** Sub-bagian 5.1-5.6 di bawah memakai **penomoran isi**. Urutan pengerjaan memakai **penomoran checkpoint kerja** di §20C (mis. Pemindahan Massal di sini 5.2, di §20C 5.3). Rujukan "Phase 5.x" dalam percakapan kerja selalu berarti penomoran §20C. Pemetaan keduanya ada di awal §20C.

## 5.1 Pemindahan Permanen

```text
Asset
Ruangan A
→ Ruangan B
```

History append-only.

**Bawaan dari 4.5a/4.5b (3 Okt 2026):** komponen Item Anak Tipe B ikut otomatis saat aset induknya dipindah (BR-149) dan tidak dapat dipindah sendiri (BR-66).

## 5.2 Pemindahan Massal

- multi-select
- ruangan tujuan **boleh berbeda per aset** (BR-136, PRD-05) _(diubah 16 Sep 2026)_
- per-asset result tracking

## 5.3 Peminjaman

- borrower
- date out
- purpose
- expected return
- condition

## 5.4 Pengembalian

```text
Loan
→ Returned
→ history tetap tersedia
```

## 5.5 Pinjam Antar Tenant

Cross-tenant operation hanya melalui explicit service boundary.

_(diubah 16 Sep 2026)_ Tidak punya layar sendiri. Dicatat lewat Peminjaman (5.3) dengan Peminjam "Internal — Tenant [Kode]" (BR-155), dikembalikan lewat Pengembalian (5.4), dan setiap langkahnya tercatat di Buku Perpindahan Antar Tenant (BR-175).

## 5.6 Hibah Antar Tenant

_(diubah 12 Okt 2026, [ADR-0012](adr/0012-hibah-antar-tenant-dan-buku-dua-sisi.md))_ "Transfer ownership" di bawah berarti **aset baru di tenant tujuan** (nomor baru tertaut ke nomor lama), bukan mengubah `tenant_id` aset yang sama; aset asal tetap di tenant asal sebagai arsip berstatus Dihibahkan.

- transfer ownership tenant
- documentation
- history
- authorization eksplisit
- cetak dan unggah BA Hibah final (Admin, Inventaris) _(baru 16 Sep 2026)_
- layar **Terima Hibah** di tenant tujuan: membuka Input Tunggal berisi data hibah, menautkan nomor lama, dan menutup catatan Buku Perpindahan (PRD-05) _(baru 16 Sep 2026)_
- status Tertahan tampil di dashboard tenant asal dan tujuan, masing-masing hanya sisinya sendiri _(baru 16 Sep 2026)_

## Gate Fase 5

- seluruh pergerakan aset memiliki history
- current location konsisten dengan movement history
- peminjaman/pengembalian tidak menghapus histori
- cross-tenant operation tidak membypass tenant isolation secara umum

**Status (21 Oktober 2026): `[x]` TERTUTUP -- Gate Fase 5 ditandatangani pemilik 21 Oktober 2026 (checkpoint 5.9, issue #190; bagian dokumen disiapkan 19 Oktober 2026). Milestone M4 Asset Operations Ready tercapai.**

> **Uji asap peramban pemilik (21 Oktober 2026): LULUS.** Pemilik menjalankan semua uji asap peramban Fase 5 (daftar: `docs/handoff/2026-10-19-fase-6-kickoff.md` §2) dan melaporkan hasilnya sesuai ekspektasi. Satu temuan **bukan penghalang**: roda mouse (scrollwheel) tidak dapat menggulir dropdown daftar Ruangan tujuan di dialog Pindahkan (penyebab dugaan: panel `SearchableSelect` dirender di portal di luar dialog modal sehingga gulirnya terkunci; BELUM dibuktikan di peramban). Dicatat sebagai issue #194, LUNAS 21 Oktober 2026 oleh PR #195 (`Popover modal`, 51e762d; pemilik mengonfirmasi scroll berjalan di peramban); sebelum itu dropdown tetap dapat dipakai lewat keyboard dan klik. Pemilik menyetujui 21 Oktober 2026 bahwa temuan itu bukan penghalang Gate (§6 "Utang dari Gate Fase 5" butir 6). Sebagai catatan konteks: polesan #192 (PR #193) juga diuji pemilik di ponsel dan tablet pada 21 Oktober 2026 (lolos); itu bukan bagian Gate.
>
> **Sign-off checkpoint 5.9 -- ditandatangani pemilik 21 Oktober 2026** (semula DRAF 19 Oktober 2026). Pemilik menyatakan "tanda tangani Gate" setelah uji asap. Keputusan penutupan ini dicatat di baris sign-off ini (bukan butir G tersendiri). Keempat butir di atas dikutip ke bukti sungguhan. Tiga butir lulus tanpa catatan Gate; satu butir (isolasi tenant) lulus **dengan catatan** (a) sampai (g) di bawah, yang diterima pemilik proyek 19 Oktober 2026 (G-189), kecuali catatan (d) yang dibawa apa adanya. **Catatan (d) TIDAK dikonfirmasi eksplisit saat tanda tangan 21 Oktober 2026:** pemilik menandatangani Gate dengan catatan itu masih dibawa apa adanya; tanda tangan Gate tidak mengubah statusnya sebagai catatan terbuka. Pemilik memutuskan uji asap peramban dilakukan SEBELUM tanda tangan karena **layar Fase 5 tidak pernah diverifikasi di peramban oleh agen mana pun** (DoD §21 "UI responsive"): yang terbukti adalah vitest komponen/halaman dan test HTTP/Inertia, bukan tampilan sungguhan di ponsel dan desktop.
>
> - **Seluruh pergerakan aset memiliki history -- PASS.**
>   - Pemindahan: `asset_transfers` hanya-tambah (`AssetTransferModelTest::test_a_row_can_be_neither_updated_nor_deleted`, ±baris 77). `AssetMover` satu-satunya pemanggil `Asset::unlocking(['location_id'], ...)` (`app/Support/Assets/AssetMover.php` ±baris 304 untuk pindah dan ±402 untuk koreksi), dalam transaksi yang sama dengan baris riwayatnya; mengubah `location_id` di luar penulis ditolak (`AssetMoverTest::test_changing_the_location_outside_the_mover_is_still_rejected`, ±baris 504) dan kegagalan menulis riwayat membatalkan perpindahan (`AssetMoverTest` ±baris 498-502).
>   - Pemindahan massal: `kind = massal` dengan satu `transfer_batch_id` (F5-T1 langkah 4; M16 sampai M23). Koreksi: baris pembatalan baru, baris asal tidak pernah diubah (F5-T1 langkah 2 dan 3; M13, M13b).
>   - Peminjaman tidak dapat dihapus (`AssetLoanModelTest::test_delete_is_rejected`, ±baris 263; `AssetLoanBuilder::delete()` melempar dan `update()` massal ditolak). Buku antar tenant: baris dan langkah hanya-tambah (`InterTenantTransferGuardsTest`, ±baris 95 hapus/sentuh ditolak dan ±136 `test_steps_are_append_only`). Hibah: riwayat status Dihibahkan, Buku empat langkah, dan `origin_asset_number` pada aset baru (F5-T3).
>   - **Catatan yang dibawa sebagai utang Gate (bukan penghalang):** penjaga `Asset::GUARDED_COLUMNS` (`app/Models/Asset.php` ±142-154) hanya bekerja di event `updating`; pembaruan massal lewat query builder (`Asset::query()->update(...)`) dan `DB::table('assets')` melewatinya. Tidak ada kode aplikasi yang melakukannya, tetapi builder penjaga belum ada; ditutup lewat review, sepola utang `AppendOnly` (§6 "Utang dari Gate Fase 5", butir 1).
> - **Current location konsisten dengan movement history -- PASS.** F5-T1 memanggil `assertLocationMatchesHistory` (`Fase5IntegrationTest` ±baris 94-111) di sembilan langkah alur (pindah, koreksi, koreksi ulang 409, massal dengan satu aset basi, pinjam, pindah/massal/hibah ditolak karena dipinjam, terlambat, kembali, kembali ulang 409): di tiap langkah `assets.location_id` sama dengan tujuan baris riwayat terakhir, rantai `from` ke `to` tidak putus, dan riwayat lama adalah awalan riwayat baru (BR-20). Bukti merah: `cancelTransfer` tanpa mengembalikan `location_id` membuat langkah 2 merah (G-186 butir 3). Di MySQL: M8, M11 sampai M15, M16 sampai M23, M60 (data utuh di bawah kunci beririsan). **Batas klaim:** klaim ini bertumpu pada "lokasi hanya berubah lewat `AssetMover` bersama baris riwayatnya"; ia akan rusak bila C19 diselesaikan dengan "edit manual tanpa baris riwayat" -- itu sebabnya arah C19 diputuskan pilihan A, lewat Pemindahan resmi (G-189 butir 6).
> - **Peminjaman/pengembalian tidak menghapus histori -- PASS.** F5-T1 langkah 8 dan 9 (kembali, kembali ulang 409), F5-T2 langkah 5, F5-T7 (Peminjam dengan peminjaman terbuka tertahan sampai kembali; riwayat saja tidak menahan buang), penjaga model dan builder `AssetLoan` (`AssetLoanModelTest`: tidak dapat dihapus, kolom pengembalian diisi sekali, update/hapus massal ditolak), M25 dan M29 sampai M30 di MySQL.
> - **Cross-tenant operation tidak membypass tenant isolation secara umum -- PASS DENGAN CATATAN.** Bukti: `TransferLedgerSideScope` tanpa jalan pintas (G-159; tenant ketiga tidak melihat apa pun, tanpa tenant aktif melempar galat, relasi ke aset sisi lain tidak terbaca); F5-T2 daftar putih sisi tujuan Pinjam (10 kunci, sisi asal 15) dengan bukti merah (`forDestination` ditambah `note` -> merah); F5-T3 hibah dua sisi (objek sisi lain = 404, Terima ulang 403); F5-T5 tujuh pintu tulis tenant aktif tidak menyentuh data tenant lain (bukti merah: kueri Peminjam tanpa `TenantScope` dan tanpa `where`); M61a/b/c pengikat rute `{grant}`, `{incoming}`, `{loan}` di kolasi MySQL (bukti merah) dan M6 (4.7b); F5-T4 wewenang tujuh role (bukti merah: Sie Sarpras); SSR dimatikan eksplisit (G-188; S1 dan S3 dengan bukti merah). **Catatan Gate (a) sampai (g):**
>   - (a) `where tenant_id` di `AssetLoanRecorder::assertBorrowerUsable` BUKAN penjaga tunggal: `TenantScope` adalah lapis kedua (G-186 butir 2c dan 7). Jangan dibaca sebagai "terbukti dijaga test".
>   - (b) Kode kapabilitas di dalam Policy tidak dipindai statis: F5-T8 hanya memindai `can:x.y` pada rute; ±12 pemakaian Policy hanya dijaga perilaku oleh F5-T4 (utang, §6). **LUNAS di 6.1 (25 Oktober 2026, issue #202, G-214): `PolicyCapabilityGuardTest`** (25 Oktober 2026; teks semula di atas dipertahankan).
>   - (c) PHPStan tidak menganalisis `tests/` (`phpstan.neon` hanya `tests/Fixtures/`), jadi berkas test Fase 5 hanya dijaga pelaksanaannya, bukan analisis statis (utang, §6).
>   - (d) Satu pembacaan `asset_loans` tanpa scope tenant: rumus Tertahan (G-167 butir 11); hasilnya satu boolean yang terlihat di sisi tujuan (G-169 butir 6, default arsitek yang disampaikan ke pemilik 12 Oktober 2026 dan tidak ditolak). **Belum dikonfirmasi eksplisit** oleh pemilik, juga tidak saat tanda tangan Gate 21 Oktober 2026; dibawa apa adanya sebagai catatan terbuka.
>   - (e) Nama petugas tenant tujuan terlihat di sisi ASAL pada langkah Hibah `terbit_di_tujuan`/`selesai` (`TransferLedgerController.php` ±baris 63-71, pengumpulan `actorIds`/`actorNames`; nomor baris bergeser sejak daftar tertunda G-191). **DITERIMA pemilik 19 Oktober 2026** (G-182 butir 5a; sisi asal adalah pemilik dan penanda tangan BA; jejak hibah).
>   - (f) SSR: server Node sungguhan, keadaan modul Node, dan Octane tidak diverifikasi (G-188 butir 5 dan 8); aman selama `INERTIA_SSR_ENABLED=false`, menyalakannya keputusan terpisah.
>   - (g) Celah M58c (G-166 butir 6: aturan `has_open_loans` Master Peminjam dibaca tanpa kunci) diterima pemilik sebagai utang (14 Oktober 2026), hanya diamati sebagai observasi.
>
> **Di luar empat butir (diakui, bukan bukti Gate):** (i) pita Tertahan di dashboard masih FIXTURE, hanya tautannya hidup (G-96, G-170 butir 11); (ii) notifikasi telat pinjam ditunda ke Fase 10 (BR-133, BR-158); (iii) larangan pindah/pinjam/hibah untuk aset dalam PO aktif (BR-137) dan konfirmasi Periode Stock Opname berjalan (BR-142) lewat kontrak G-71 masih menjawab "modul belum ada" -- yang dibuktikan hanya pemanggilnya lewat tiruan (F5-T6) dan penjaga yang akan merah begitu tabelnya lahir; (iv) layar Fase 5 tidak diverifikasi di peramban oleh agen (verifikasi peramban dilakukan pemilik lewat uji asap 21 Oktober 2026, lihat baris uji asap di atas).
>
> **Verifikasi independen** (dijalankan sesi utama pada 15 Oktober 2026 di `main` `3c078f4`, yaitu merge PR #189; bukan dijalankan ulang oleh sesi dokumen ini kecuali disebut): Pint lulus; PHPStan 0 galat; SQLite `php artisan test --compact --exclude-group=mysql --fail-on-warning` 2019 test (2018 lulus, 1 dilewati: `DashboardDataSourceResolutionTest`, ADR-0004); `migrate:fresh --seed` di `inventory_yakobus_test` menghasilkan 3 tenant / 7 role / 57 permission / 180 `role_permissions`; grup `mysql` penuh 97 dari 97 lulus (872 assertion, ±8 menit 39 detik); `npm run build` sukses; `npm run check` dan `types:check` bersih; vitest 71 berkas, 611 test lulus (dicatat sebagai patokan Gate); CI `main`/PR #189 hijau di ketiga job (`lint · typecheck · test`, `migrate · seed (MySQL)`, `concurrency (MySQL)`). _(Catatan 22 Oktober 2026: CI workflow `tests` di `main` untuk merge PR #197 (`3133547`) sukses. Angka patokan Gate di atas (2019 test, vitest 611) berlaku untuk `3c078f4` dan TIDAK menggambarkan `main` sekarang; polesan #192, #194, dan #196 sudah ikut ter-merge sesudahnya.)_
>
> **Rantai pada branch dokumen 5.9** (`docs/190-gate-fase-5`, 19 Oktober 2026; hanya dokumen dan dua komentar yang berubah): `vendor/bin/pint --dirty` lulus; `vendor/bin/phpstan analyse --memory-limit=1G` 0 galat; SQLite `php artisan test --compact --exclude-group=mysql --fail-on-warning` 2019 test (2018 lulus, 1 dilewati, 12801 assertion; angka sama dengan `main`); `npm run check` bersih (269 berkas terformat, 258 berkas tanpa peringatan). Tidak dijalankan di branch ini: grup `mysql`, `migrate:fresh --seed`, `npm run build` (tidak ada perubahan kode produksi, hanya dua komentar).
>
> **Keputusan pemilik 19 Oktober 2026** ("setuju semua saran"; rinci di G-189): catatan (a), (b), (c), (f), (g) diterima sebagai catatan, bukan penghalang; catatan (e) diterima; G-179 butir 2 menggantikan G-70 butir 1; uji asap peramban pemilik sebelum tanda tangan; kelompok default K1, K2, K5 butir 2-3, dan K6 disetujui; arah C19 pilihan A.
>
> **Utang yang dibawa ke Fase 6** (bukan terlupa): §6 "Utang dari Gate Fase 5" dan "Utang dari 5.8a/5.8b yang jatuh tempo di 5.9". **Konflik OPEN:** C19 (arah diputuskan, tindak lanjut terjadwal), C21, C22, C23, C24, C25 (`docs/CONTEXT_VALIDATION_CONFLICTS.md`). Serah-terima: `docs/handoff/2026-10-19-fase-6-kickoff.md`.
>
> **Cara menutup Gate** (DIKERJAKAN 21 Oktober 2026 sesuai langkah (1) sampai (6) di bawah; hanya perubahan dokumen; teks semula): (1) ganti baris "Uji asap peramban pemilik: MENUNGGU HASIL" dengan hasil dan tanggalnya (temuan yang bukan penghalang masuk §6 "Utang dari Gate Fase 5" butir 6; temuan yang penghalang menunda tanda tangan); (2) ubah "Status" di atas menjadi `[x]` TERTUTUP dengan tanggal, dan sebut M4 Asset Operations Ready tercapai; (3) §20C baris 5.9 menjadi `[x]`; (4) §23 baris M4 menjadi `[x]`; (5) §24 baris Phase Gate Fase 5 menjadi `[x]` dan tambah "=== FASE 5 SELESAI ==="; (6) selaraskan baris 7 dan ±105 ROADMAP, kedua "Current next action", `CLAUDE.md` §Status Proyek, `docs/INDEX.md`, dan status handoff Fase 6.

---

# 11. Fase 6 — Maintenance, PO & Vendor

**Target milestone:** M5 — Maintenance Ready

## 6.1 Maintenance Schedule

- jadwal per aset
- interval
- due date

## 6.2 Recommendation Engine

```text
Upcoming
Due
Overdue
```

## 6.3 Internal Maintenance

Pemeliharaan tanpa vendor.

## 6.4 Routine PO

Dari rekomendasi maintenance.

## 6.5 Incident PO

Dari masalah aktual.

## 6.6 PO Lifecycle

Status sesuai PRD, misalnya:

```text
Draft
Terbit
Dalam Pengerjaan
Selesai
Ditutup
Dibatalkan
```

Gunakan status final dari PRD sebagai source of truth.

## 6.7 PO Documents

- generate/print
- tanda tangan fisik
- upload scan final

Tidak menggunakan in-system digital approval/signature jika requirement tidak menetapkannya.

## 6.8 Vendor Session

```text
Inventaris
→ open vendor session
→ generate token

Vendor
→ token portal
→ hanya PO/session yang diotorisasi
```

## 6.9 Vendor Work Execution

Per asset:

```text
scan
→ mulai
→ pekerjaan
→ selesai
```

## 6.10 Vendor Status Proposal

Vendor mengusulkan hasil/status, bukan mengubah asset status final secara langsung.

## 6.11 Follow-Up Queue

Inventaris memproses hasil vendor.

## 6.12 Invoice / Payment Status

Pencatatan administratif sesuai batas requirement, bukan sistem akuntansi penuh.

## Gate Fase 6

- routine/incident maintenance lengkap
- vendor token isolation tervalidasi
- PO lifecycle lengkap
- dokumen PO terlacak
- work execution memiliki timestamps
- hasil vendor masuk ke follow-up internal

---

# 12. Fase 7 — Audit & Stock Opname

**Bagian dari milestone:** M6 — Control Ready

Struktur utama:

```text
Periode Stock Opname
       ↓
Sesi Audit Ruangan
       ↓
Hasil Scan Aset
```

## 7.1 Audit Period

- open period
- room scope
- exclusion
- progress monitoring

## 7.2 Room Audit Session

Auditor:

- start
- suspend
- resume
- manual close

## 7.3 Audit Scan

Per aset.

## 7.4 Item Anak Verification

Tipe A dan Tipe B mengikuti requirement masing-masing.

**Bawaan dari 4.5a/4.5b (3 Okt 2026):** verifikasi jumlah komponen saat audit (BR-88) memakai `child_items_b` dan `PieceCounter`. Jumlah komponen dapat diubah di Detail Aset tanpa baris riwayat (G-40), jadi selisih hasil audit perlu tercatat di BA.

## 7.5 Room Verification

Auditor mencatat discrepancy, bukan mengubah master data ruangan.

## 7.6 Missing Asset

Penandaan manual sesuai workflow requirement.

## 7.7 Audit Findings

Cakupan scenario sesuai PRD, termasuk:

- ditemukan sesuai lokasi
- ditemukan di lokasi lain
- tidak ditemukan
- conflicting finding
- kondisi berbeda
- barang fisik belum terdaftar

## 7.8 Finding Resolution

Inventaris menindaklanjuti temuan.

## 7.9 Period Closure

Hanya jika syarat penutupan dipenuhi.

## 7.10 Audit BA

```text
Generate
→ Print
→ Physical signatures
→ Scan
→ Upload
```

## Gate Fase 7

- stock opname berjalan end-to-end
- sesi audit mobile stabil
- temuan dapat diselesaikan
- periode tidak dapat ditutup sebelum rule terpenuhi
- BA audit terdokumentasi

---

# 13. Fase 8 — Disposal & Replacement

**Bagian dari milestone:** M6 — Control Ready

## 8.1 Disposal

- initiation
- reason
- draft BA
- process status
- physical signature
- upload final document

## 8.2 Replacement

Relasi eksplisit:

```text
Old Asset
→ Replacement Event
→ New Asset
```

Jangan membuat aset pengganti tanpa relationship jika requirement meminta traceability penggantian.

## 8.3 External Grant / Hibah Keluar

Jika aset keluar organisasi.

## 8.4 Child Component Release

Untuk Item Anak Tipe B bila sesuai requirement.

**Bawaan dari 4.5a/4.5b (3 Okt 2026):** SCR-J06 satu-satunya jalan komponen rusak permanen berstatus "Dihapus" (BR-68). Memakai `ChildItemStatusChanger::change()` dengan `source_type` J06 dan `source_id` (kolom sudah disiapkan di 4.5b). Menutup celah C25/G-38; sebelumnya checkpoint J06 belum dijadwalkan.

## Gate Fase 8

- lifecycle akhir asset tidak menghilangkan history
- replacement relationship dapat ditelusuri
- disposal documentation lengkap
- asset aktif/statistik berubah sesuai business rules

---

# 14. Fase 9 — Depreciation & Financial

**Penyelesaian milestone:** M6 — Control Ready

## 9.1 Acquisition Value

Nilai perolehan asli dipertahankan.

**Bawaan dari 4.5a/4.5b (3 Okt 2026):** biaya penuntasan Item Anak Tipe A adalah pengeluaran, TIDAK menambah nilai buku (BR-34, G-31). Laporan pengeluaran membaca `paid_date`, bukan `created_at`.

## 9.2 Residual Value

Sesuai PRD.

## 9.3 Useful Life

Sesuai policy/category.

## 9.4 Book Depreciation

- straight-line
- pro-rata sesuai requirement
- annual calculation/run

## 9.5 Tax Classification

Kelompok Pajak.

## 9.6 Adjustment History

Koreksi tidak menimpa histori lama.

```text
existing history
+
new adjustment row
```

## 9.7 Depreciation Termination

Disposal/penghapusan menghasilkan termination sesuai business rules.

## 9.8 Reclassification

Workflow perubahan klasifikasi finansial sesuai authorization.

## Gate Fase 9

- nilai buku dapat direproduksi
- nilai perolehan asli tidak hilang
- adjustment append-only
- depreciation termination benar
- financial reports memiliki basis data valid

---

# 15. Fase 10 — Dashboard, Reports, Documents & Notifications

**Target milestone:** M7 — Management Ready

Dashboard fixture dari Phase 2 diganti dengan domain data riil.

## 10.1 Dashboard Inventaris

Action-oriented.

## 10.2 Dashboard Bendahara

Financial-oriented.

## 10.3 Dashboard Auditor

Audit-oriented.

## 10.4 Dashboard Role Lain

- Admin
- Sie Sarpras
- Sekretariat
- Romo

**Keputusan produk sudah ada `[x]`** — `docs/design/DASHBOARD_BLOCK_MAPPING.md`, Ratified 28 Agustus 2026.
Yang tersisa di fase ini hanya mengganti sumber datanya dari fixture ke domain riil.

**Bawaan dari 4.5a/4.5b (3 Okt 2026):** sambungkan `PieceCounter::forActiveTenant()` (G-39) menggantikan `FixtureDashboardProvider::assetCounts()` (ADR-0004).

## 10.5 Reports

Sesuai PRD, termasuk bila berlaku:

- asset register
- asset value
- depreciation
- maintenance cost
- audit
- lifecycle/history

## 10.6 Export

```text
PDF
XLSX
```

## 10.7 Document Center

Contoh:

- PO
- BA
- invoice
- audit documents

## 10.8 Notification Center

Implementasi notification center penuh.

**Bawaan dari 4.5a/4.5b (3 Okt 2026):** email pengingat jatuh tempo Item Anak Tipe A dan pengaturan CC email SCR-C12 (C20, G-26 sampai G-37). Ambang "Mendekati" 30 hari (`DueStatus::WARNING_DAYS`, G-32) dijadikan pengaturan.

## Gate Fase 10

- dashboard menggunakan real data
- report permission benar
- PDF/XLSX tervalidasi
- notification tidak membocorkan tenant data
- document access mengikuti authorization

---

# 16. Fase 11 — Legacy Data Migration

**Bagian menuju milestone:** M8 — Production Ready

Migrasi dilakukan setelah schema/domain rules stabil.

Excel lama adalah sumber migrasi sesuai requirement yang berlaku.

## 11.1 Data Profiling

## 11.2 Deduplication

## 11.3 Category Mapping

## 11.4 Status Mapping

## 11.5 Location Mapping

## 11.6 Free-Text Normalization

## 11.7 Invalid Year Handling

## 11.8 Missing Acquisition Value Handling

## 11.9 Technical Field Extraction

## 11.10 Exclusion Rules

## 11.11 Dry Run

## 11.12 Reconciliation Report

Format contoh:

```text
Source rows : xxxx
Excluded    : xxxx
Duplicates  : xxxx
Imported    : xxxx
Rejected    : xxxx
```

Angka aktual harus berasal dari proses migrasi, bukan contoh roadmap.

## 11.13 Final Migration

Dilakukan setelah dry-run dan approval hasil reconciliation.

## Gate Fase 11

- reconciliation balance dapat dijelaskan
- tidak ada silent rejection
- mapping terdokumentasi
- final import dapat diaudit

---

# 17. Fase 12 — Hardening & Go-Live

**Target milestone:** M8 — Production Ready

**Bawaan dari 4.5a/4.5b (3 Okt 2026):** utang UI dan uji yang tercatat -- ringkasan galat berupa daftar tautan di dalam dialog, kontras `accent-700` tema gelap pada komponen lama, celah `AppendOnly`/builder pada insert massal, dan uji konkurensi MySQL (4.7 untuk Fase 4; sisanya di sini).

## 12.1 Security

- authentication/session
- CSRF
- authorization
- tenant isolation
- mass assignment
- file upload validation
- vendor token security
- rate limiting

## 12.2 Traceability

Cross-cutting history mencakup domain yang diwajibkan requirement, termasuk:

```text
Asset Change
Movement
Status
Maintenance
Depreciation
Audit
Disposal
```

Business history dan technical application log harus dibedakan.

## 12.3 Performance

Fokus pada:

- asset listing
- global search
- dashboard
- mass input
- audit scan
- report/export

## 12.4 Accessibility

- desktop
- mobile
- keyboard
- focus states
- screen-reader semantics pada interactive control utama

## 12.5 Backup & Restore

- MySQL database
- uploaded documents
- restoration test

## 12.6 Logging & Observability

- technical logging
- error reporting
- queue/scheduler health
- business audit trail tetap terpisah

## 12.7 UAT

UAT berdasarkan role:

```text
Admin
Inventaris
Sie Sarpras
Bendahara
Sekretariat
Romo
Auditor
Vendor Portal
```

## 12.8 Production Deployment

- production environment
- `.env` management
- MySQL production connection
- migrations
- storage
- scheduler
- queue worker jika digunakan
- backup
- health checks

## Gate Fase 12

- UAT accepted
- no unresolved blocker severity defects
- backup/restore tested
- production configuration validated
- migration complete
- security/tenant tests pass
- deployment checklist complete

---

# 18. Dependency Map

Urutan domain utama:

```text
PLATFORM
   ↓
AUTH + TENANT + RBAC
   ↓
MASTER DATA
   ↓
ASSET CORE
   ├─────────────┬───────────────┐
   ↓             ↓               ↓
MOVEMENT      MAINTENANCE     DEPRECIATION
   │             │
   │             ↓
   │           VENDOR
   │
   └────────┐
            ↓
          AUDIT
            ↓
     DISPOSAL / REPLACEMENT
            ↓
 DASHBOARD / REPORTS / NOTIFICATION
            ↓
       DATA MIGRATION
            ↓
          UAT
            ↓
        PRODUCTION
```

Beberapa domain setelah Asset Core dapat dikembangkan paralel jika tim bertambah. Jika dikerjakan oleh satu agent utama, prioritaskan alur serial agar context dan regression lebih terkendali.

---

# 19. Coding Checkpoint Pattern

Setiap sub-pengembangan mengikuti pola:

```text
Requirement Check
     ↓
Schema
     ↓
Domain / Model
     ↓
Service
     ↓
Authorization
     ↓
Controller / Action
     ↓
DTO / Inertia Props
     ↓
React UI
     ↓
Tests
     ↓
Requirement Traceability Update
     ↓
Git Commit
```

Jangan menerapkan pola:

```text
UI seluruh modul terlebih dahulu
→ database/domain belakangan
```

---

# 20. Checkpoint Fase 2 Saat Ini

Pengembangan Group A+B dipecah menjadi:

| Checkpoint                           | Status | Catatan                                                                                                                                               |
| ------------------------------------ | ------ | ----------------------------------------------------------------------------------------------------------------------------------------------------- |
| 2.1 Framework Scaffold               | `[x]`  | commit `1cf03e7`                                                                                                                                      |
| 2.2 Infrastructure Schema            | `[x]`  | Selesai 9 September 2026 — commit `f2e52fa`, `d8c7d6b`, `7eb9e16`, `9ad67f8`. 7 tabel, 5 model, seeder 3 tenant / 7 role / 36 permission / 88 pemetaan. Empat test isolasi §8 ditunda, lihat catatan di bawah |
| 2.3 TenantContext                    | `[x]`  | Selesai 9 September 2026. Test isolasi §8 no. 1 hijau — query bertenant tanpa konteks melempar. Sisi server saja, tanpa UI: SCR-A02 tetap milik 2.6   |
| 2.4 RBAC                             | `[x]`  | Selesai 9 September 2026. `AbilityResolver` + `Gate::after`, `TenantRoleAssignment`, test isolasi §8 no. 3, 4, 5 hijau. `MenuBuilder` dipindah ke 2.9 |
| 2.5 Authentication                   | `[x]`  | Selesai 10 September 2026. Penolakan akun nonaktif di lapis autentikasi, `EnsureAccountIsActive` memutus sesi yang akunnya dimatikan, regenerasi dan invalidasi sesi terbukti lewat test, bahasa antarmuka Indonesia (ADR-0010). Klarifikasi keputusannya di ADR-0008 §Klarifikasi 10 September 2026 |
| 2.6 Tenant Selection                 | `[x]`  | Selesai 23 September 2026. SCR-A02 selalu tampil setelah login, tanpa auto-select (UI Blueprint v2.0 G-1/U-04 membatalkan teks lama di baris ini dan di §24) — cabang auto-select 1-tenant di `ResolveTenantContext` dihapus. Validasi `tenant_id` server-side lewat `TenantAccess::hasAccess()` (BR-167), `TenantContext::set()` dipakai ulang                |
| 2.7 Tenant Switcher                  | `[x]`  | Selesai 23 September 2026. SCR-A03 dari Figma frame 36:48 — panel switch tenant lewat AlertDialog (bukan Dialog biasa), memakai ulang endpoint `tenant.selection.store` dari 2.6 tanpa route baru. Trigger dipasang sementara di `app-sidebar-header.tsx` menunggu Application Shell (2.9) — ditandai untuk dipindah, bukan dibongkar ulang. `TenantSwitcherTest` hijau; persistensi draft aset (N-02) sengaja tidak diuji karena modul draft belum ada |
| 2.8 Profile / Password / Error Pages | `[x]`  | Selesai 23 September 2026 — commit `d0bc982`, `3c1127a`. RequirePassword dicopot dari rute ganti sandi, perubahan nama/email tercatat di `user_identity_events`, `PasswordPolicy` jadi satu sumber kebijakan sandi (validasi + tampilan UI), halaman 403/404 kustom (ST-P8) lewat `bootstrap/app.php` + `ErrorPageContext` |
| 2.9 Application Shell                | `[x]`  | Selesai 23 September 2026 — commit `e8b6e38`, `6bc3d66`. `MenuBuilder` (ADR-0003) menyaring menu lewat kapabilitas + `Route::has()` (N-06). Desktop shell dari Figma frame 34:12, mobile shell (baru, dikerjakan sekarang bukan ditunda) dari frame 34:74 — header mobile tanpa profil (Figma), jadi Profil/Ubah Kata Sandi/Keluar dipindah ke drawer "Menu Lainnya". Pencarian global dan lonceng notifikasi disembunyikan (target Grup C/N belum boleh dikerjakan) |
| 2.10 Dashboard Provider              | `[x]`  | Selesai 23 September 2026 -- commit `0889149`. Interface 19 method (FR-18 + 7 blok tambahan), `FixtureDashboardProvider` dari `database/fixtures/dashboard/{SY,JP,AG}.php` (angka beda sengaja per tenant), resolver fail closed baca `DASHBOARD_DATA_SOURCE`. `TaskProvider` ditunda ke 2.12 (keputusan user) |
| 2.11 Dashboard UI                    | `[x]`  | Selesai 24 September 2026. SCR-B01, komposisi 7/7 role lewat `DashboardComposer`: antrian gabungan (Inventaris/Admin), antrian tunggal cap 3 tanpa link (Romo), antrian PO fisik terfilter (Sarpras), blok nilai (Bendahara), notifikasi (Sekretariat), single_row (Auditor). Level 2/3 tiap blok = grup `Inertia::defer()` sendiri-sendiri (ST-P1: blok cepat tidak menunggu lambat). Link detail graceful-degrade lewat `Route::has()` (N-06) |
| 2.12 Tugas Saya                      | `[x]`  | Selesai 24 September 2026 -- commit `914b871`, `6db73d9`. SCR-B02: `TaskProvider`/`FixtureTaskProvider` 5 method, fixture `database/fixtures/tasks/{SY,JP,AG}.php`, resolver fail closed `TASK_DATA_SOURCE` (pola ADR-0004). `TaskComposer` menyaring kategori per peran lewat `ROLE_CATEGORIES` statis (bukan kapabilitas per item -- keputusan user), daftar penuh tanpa potong 3 (beda dari Dashboard). Rute `tasks.index` digerbangi `can:task.view`, 403 sungguhan bagi role tanpa kapabilitas (AC-09/N-01). `MenuBuilder`/`MobileBottomNav` tanpa perubahan kode |
| 2.13 Group A+B Integration Test      | `[x]`  | Selesai 24 September 2026 -- commit `de71f44` (PR #67). Audit §7 2.11: sembilan dari sepuluh butir sudah tertutup test isolasi checkpoint masing-masing (auth, tenant selection/switch/isolation, one-role-per-tenant, RBAC, unauthorized menu omission, dashboard+task provider) -- tidak diduplikasi. Dua kesenjangan sungguhan ditutup: `GroupABIntegrationTest` (alur HTTP nyata login -> SCR-A02 -> dashboard -> Tugas Saya -> tenant switch, memakai matriks SEEDED sungguhan bukan role sintetis `BuildsTenantRoles`), dan smoke test frontend pertama untuk App Shell (`desktop-sidebar.test.tsx`, `mobile-bottom-nav.test.tsx`) |
| 2.14 Phase Gate                      | `[x]`  | Selesai 24 September 2026 (issue #68). Audit sign-off enam butir Gate Fase 2 -- rincian kutipan bukti di bawah tabel §7 "Gate Fase 2". Rantai pemeriksaan penuh dijalankan ulang di `main` gabungan: `pint`, `phpstan` (0 error), `php artisan test` (148 lolos / 2 skip berdokumen sejak 2.2), `npm run test` (10 lolos), `npm run build`, `npm run check` -- seluruhnya hijau. **Fase 2 (Group A+B) resmi ditutup.** |

> **Catatan penomoran.** §7 memakai penomoran isi (2.1 = Infrastructure Schema, 2.2 = Authentication, dst.),
> sedangkan tabel di atas memakai penomoran checkpoint kerja (2.1 = Framework Scaffold, 2.2 = Infrastructure
> Schema, dst.). Keduanya dipertahankan apa adanya; **rujukan "Phase 2.x" dalam percakapan kerja selalu
> berarti penomoran checkpoint di seksi ini.**

**Current next action:** Fase 3 (Master Data Foundation) selesai 25 September 2026 (checkpoint 3.0-3.10, lihat §20A). Fase 4 -- Asset Core & Acquisition (§9) checkpoint kerja sudah dipecah 25 September 2026, lihat §20B. Checkpoint 4.1 selesai (PR #106); berikutnya 4.2. _(Diperbarui 9 Oktober 2026: Fase 4 tertutup, Fase 5 berjalan; checkpoint kerja Fase 5 ada di §20C.)_

> **Utang test isolasi — lunas 9 September 2026.** `docs/architecture/database-schema.md` §8
> mendaftar lima test isolasi. No. 2 ditutup di 2.2, no. 1 di 2.3, dan no. 3, 4, 5 di 2.4 RBAC.
> Kelimanya hijau, jadi kewajiban pengujian isolasi ADR-0001 terpenuhi.
>
> **Satu batasan yang belum punya rumah.** Matriks PRD-10 menulis "Kelola master Mitra
> _(khusus Admin tenant SY)_". `role_permissions` tidak dapat menyatakan batas per tenant;
> permission diberikan ke `admin` dan pembatasannya menunggu Policy di Group G. Catatannya
> ada di `database/seeders/RolePermissionSeeder.php`.

---

# 20A. Checkpoint Fase 3 Saat Ini

Direncanakan 24 September 2026 bersama pemilik proyek, setelah Fase 2 ditutup (§20 checkpoint 2.14). Cakupan isi mengikuti §8 (3.1-3.8); tabel di bawah memakai **penomoran checkpoint kerja** Fase 3, sama seperti §20 untuk Fase 2 -- rujukan "Phase 3.x" dalam percakapan kerja berarti penomoran di seksi ini. Serah-terima lengkap (temuan Figma, batasan lingkungan, alur git): `docs/handoff/2026-09-24-fase-3-kickoff.md`.

| Checkpoint | Status | Isi |
| ---------- | ------ | --- |
| 3.0 Persiapan | `[x]` | Verifikasi `migrate:fresh --seed` terhadap MySQL sungguhan di Windows (utang Fase 2). Catat keputusan tabel di bawah ke dokumen asalnya (PRD-10, UI Blueprint, `database-schema.md` §9, `CONTEXT_VALIDATION_CONFLICTS.md`). Commit perubahan ROADMAP + handoff ini **Ditutup 24 September 2026:** `migrate:fresh --seed` di MySQL Windows hijau (3 tenant / 7 role / 57 permission / 180 `role_permissions`); K-3, K-4, K-8 tercatat di dokumen asal (PRD-10 baris 8, UI Blueprint SCR-M02, konflik C14, `database-schema.md` §9 D-05) |
| 3.1 Pola Dasar Master | `[x]` | Pola soft delete dua lapis (nonaktif + dibuang, BR-08) untuk seluruh master; tabel `shared_master_audit_logs` (keputusan K-8); komponen tabel master baku (cari, centang, urut, buang massal -- pola Figma Grup L); halaman indeks Master Data (`master-data.index`); provider fixture untuk angka yang bergantung data aset (keputusan K-2, pola ADR-0004) **Ditutup 24 September 2026** -- lihat paragraf penutupan di bawah |
| 3.2 Master Bersama Sederhana | `[x]` | SCR-L06 Satuan Hitung, SCR-L07 Status Aset (8 bawaan + 3 penanda), SCR-L13 Kata Kunci Barang Habis Pakai -- beserta seed. SCR-L12 Referensi Kelompok Pajak **dipindah ke 3.3** (keputusan 3.2-A1) **Ditutup 24 September 2026** -- lihat paragraf penutupan di bawah |
| 3.3a Kategori Induk & Sub-kategori | `[x]` | SCR-L01 pohon (dua level pertama), SCR-L02, SCR-L03 (pewarisan BR-174/BR-161, panel nilai efektif), SCR-L12 Referensi Kelompok Pajak (dari 3.2, keputusan 3.2-A1). Seed 14 Kategori Induk / 25 Sub-kategori + default umur ekonomis & Kelompok Pajak (PRD-01, PRD-08). Dipecah dari 3.3 (keputusan 3.3-F1) **Ditutup 24 September 2026** -- lihat paragraf penutupan di bawah |
| 3.3b Jenis Barang & Custom Field | `[x]` | SCR-L04 Jenis Barang per tenant (cek nama persis/mirip 3.3-D1 + peringatan lunak BR-178), SCR-L05 custom field (tipe data 3.3-B, gabungan Induk + Sub 3.3-C1), simpul Jenis Barang di pohon SCR-L01. Jenis Barang dibiarkan kosong (K-7) |
| 3.3c Warna Peringatan (fondasi desain) | `[x]` | Perubahan fondasi, diputuskan pemilik proyek 24 September 2026 dan dikerjakan **sebelum 3.4**, terpisah dari 3.3b: tambah ramp warna peringatan (amber, bukan oranye kemerahan agar tidak mirip aksen `#ec3013`) untuk mode terang dan gelap dengan kontras 4.5:1; ubah `docs/design/FOUNDATION.md` (aturan tiga ramp, pola Warning lunak S-03) dan `CLAUDE.md` dengan catatan tanggal; seluruh warning yang sudah ada (termasuk kotak peringatan lunak SCR-L04) memakai token baru; Figma diberi variabel baru lalu layar ber-warning disesuaikan. Bentuk (garis tebal + ikon) tetap dipertahankan sebagai pembeda selain warna. Perlu rencana, persetujuan, issue, dan branch sendiri |
| 3.4 Master Bertenant Sederhana | `[x]` | SCR-L14 Divisi, SCR-L08 Alasan Pemindahan, SCR-L11 Peminjam; tabel + seed `master_work_types` tanpa layar (keputusan K-3). Nama kembar ditolak per tenant (3.4-D). Divisi dan Alasan: Admin saja; Peminjam: Admin kelola, Inventaris/Sarpras lihat (3.4-E). Seed usulan per tenant: 10 Alasan Pemindahan (PRD-05), Divisi Liturgi+Admin (3.4-A), 6 Jenis Pekerjaan (3.4-B), entri Peminjam internal antar tenant BR-155 (3.4-C) **Ditutup 25 September 2026** -- commit `4c3fc7b`, issue #84 |
| 3.5 Mitra & Donatur | `[x]` | SCR-L09 (hanya Admin tenant SY, BR-152 -- Policy), SCR-L10 (saringan donatur Kapel/Stasi BR-151 lewat provider fixture sampai data donasi aset ada) **Ditutup 25 September 2026** -- commit `49dbeea`, PR #87, issue #86 |
| 3.6 Lokasi & Ruangan | `[x]` | SCR-L15, SCR-E01, SCR-E02, SCR-E04: kode Lokasi Utama global 2 digit kelipatan 10, nomor ruangan `[TENANT]-[LOKASI]-[SUB]`, placeholder 99 + satu ruangan "Tidak Diketahui" per tenant (BR-159), foto ruangan **Ditutup 25 September 2026** -- commit `1d8572e`, PR #90, issue #89 |
| 3.7 Detail Ruangan & QR | `[x]` | SCR-E03, SCR-E05, SCR-E06, SCR-E07: karakteristik + riwayat hanya-tambah (BR-22), QR ruangan (keputusan K-5). Tab Daftar Aset & tombol Mulai Audit lewat provider fixture / graceful-degrade **Ditutup 25 September 2026** -- commit `72bf357`, PR #94, issue #92. Termasuk tambalan celah navigasi checkpoint 3.6 (SCR-E01 tanpa link ke SCR-E02) dan bug judul kosong Tenant Switcher checkpoint 2.7 -- keduanya dicatat di issue #93 |
| 3.8 Pengguna & Akses | `[x]` | SCR-M01-M05 (jangkauan Admin PRD-10), kata sandi sementara + wajib ganti saat masuk pertama (keputusan K-4) **Ditutup 25 September 2026** -- commit `a753bda`, PR #97, issue #96 |
| 3.9 Integration Test Fase 3 | `[x]` | Pola checkpoint 2.13: alur HTTP sungguhan + matriks seeded, isolasi tenant master bertenant, 403 langsung **Ditutup 25 September 2026** -- commit `e1bb8ad`, PR #99, issue #98 |
| 3.10 Phase Gate Fase 3 | `[x]` | Selesai 25 September 2026 (issue #101). Audit sign-off empat butir Gate Fase 3 -- rincian kutipan bukti di bawah tabel §8 "Gate Fase 3". Rantai pemeriksaan penuh dijalankan ulang di `main` gabungan: `pint`, `phpstan` (0 error), `php artisan test` (315 test, 313 lolos, 2 skip berdokumen), `npm run test` (19 lolos), `npm run check`, `npm run build`, `migrate:fresh --seed` MySQL sungguhan -- seluruhnya hijau. **Fase 3 resmi ditutup.** |

**Keputusan perencanaan -- pemilik proyek, 24 September 2026:**

| No | Pertanyaan | Keputusan |
| -- | ---------- | --------- |
| K-1 | Figma berbeda dari dokumen | **Kode mengikuti dokumen.** Figma dirapikan **per checkpoint**, sebelum layar checkpoint itu dikerjakan |
| K-2 | Angka/fitur yang bergantung data aset (baru lahir Fase 4) | **Data contoh lewat provider fixture** (pola ADR-0004: env var terpisah, fail closed, banner "data pengembangan"), diganti provider domain di Fase 4 |
| K-3 | Master Jenis Pekerjaan Pemeliharaan tanpa layar di Blueprint/Figma | **Tabel + seed sekarang, layar menyusul** di fase Pemeliharaan (Group G) |
| K-4 | Kata sandi awal akun buatan Admin (PRD-10 tidak mengatur) | **Admin mengisi kata sandi sementara; pengguna wajib mengganti saat masuk pertama** |
| K-5 | QR ruangan | **Dibuat di Fase 3 (3.7).** Penambahan paket pembuat QR **disetujui**. Tautan QR wajib bentuk stabil yang tidak berubah saat Halaman QR Ruangan (Grup D) lahir |
| K-6 | Urutan Pengguna & Akses | **Tetap di akhir** (3.8), sesuai urutan §8 |
| K-7 | Data awal yang belum final | **Seed usulan dari dokumen, ditandai perlu konfirmasi lapangan**; Jenis Barang (L3) dibiarkan kosong |
| K-8 | Jejak penulisan tabel bersama (BR-180, isu D-05 `database-schema.md`) | **Satu tabel `shared_master_audit_logs`**: pelaku, tenant asal, waktu, tabel sasaran. Riwayat isi (BR-181) tetap kebutuhan terpisah |

Asumsi berlaku tanpa keberatan: tombol "Hapus" pada tabel master = **dibuang** (`deleted_at`, riwayat lama tetap terbaca), ditolak bila masih dipakai; nonaktif tetap saklar terpisah (BR-08, BR-09).

**Keputusan checkpoint 3.2 -- pemilik proyek, 24 September 2026:**

| No | Pertanyaan | Keputusan |
| -- | ---------- | --------- |
| 3.2-A1 | Referensi Kelompok Pajak tidak punya tabel di skema, dan isi utamanya (penanda review per kategori) butuh tabel kategori | **Layar pindah ke 3.3.** Daftar Kelompok Pajak I=4, II=8, III=16, IV=20 tahun (PRD-08) jadi daftar tetap di kode, bukan tabel master |
| 3.2-B1 | Kata Kunci Barang Habis Pakai tidak punya tabel di skema | **Tabel bersama baru `master_consumable_keywords`**, satu daftar untuk seluruh tenant |
| 3.2-C1 | Nama status boleh diubah (BR-09), padahal sistem butuh kunci tetap (status awal "Baik" BR-109, fixture pemakaian) | **Kolom `code` tetap pada `master_statuses`**; status tambahan dapat kode dari namanya saat dibuat |
| 3.2-D1 | Penanda status bawaan boleh diubah? | **Penanda 8 status bawaan dikunci**, status bawaan selalu aktif; penanda status tambahan boleh diubah |
| 3.2-E | Seed usulan (K-7) | Satuan: Unit, Buah, Set, Pasang, Lembar, Meter. Status: 8 bawaan PRD-02. Kata kunci: contoh PRD-01. Semua ditandai perlu konfirmasi lapangan |
| 3.2-F | Form tambah/ubah master sederhana tidak digambar | **Dialog** di atas tabel (Figma halaman 3) |

**Keputusan checkpoint 3.3 -- pemilik proyek, 24 September 2026:**

| No | Pertanyaan | Keputusan |
| -- | ---------- | --------- |
| 3.3-A1 | PRD-01 menulis kode Kategori Induk "kelipatan 10 (BR-162)" sekaligus "slot 011-019 dicadangkan" | **Wajib kelipatan 10** (010-990) sesuai BR-162; kalimat slot 011-019 tidak berlaku. Konflik C16 |
| 3.3-B | Tipe data Custom Field tidak dienumerasi dokumen | **Teks, Angka, Tanggal, Ya/Tidak, Pilihan** (daftar isian yang ditentukan Admin) |
| 3.3-C1 | "Definisi Sub-kategori mengungguli Induk" pada custom field | **Digabung**: field Induk + field Sub; nama sama, versi Sub yang dipakai |
| 3.3-D1 | Cara "pemeriksaan kemiripan nama" Jenis Barang | Nama **persis sama** (abaikan huruf besar/spasi) dalam tenant dan sub-kategori yang sama **ditolak**; nama **mirip** hanya **peringatan** |
| 3.3-E | Satuan, Wajib Foto, Perlu Jadwal Maintenance per kategori tidak ada di dokumen | Seed usulan: satuan Kategori Induk "Unit", Wajib Foto dan Jadwal Maintenance mati, Sub-kategori kosong (mewarisi). Perlu konfirmasi lapangan (K-7) |
| 3.3-F1 | Ukuran checkpoint | **Dipecah** jadi 3.3a (Induk, Sub, Kelompok Pajak) dan 3.3b (Jenis Barang, Custom Field) |

**Keputusan tinjauan 3.3a -- pemilik proyek, 24 September 2026** (hal yang dokumen tidak jawab, diusulkan saat tinjauan dan disetujui):

| No | Pertanyaan | Keputusan |
| -- | ---------- | --------- |
| 3.3a-G | Daftar tetap Kelompok Pajak butuh tempat di kode | Enum PHP di folder baru `app/Enums` (`TaxGroup`) -- tempat enum berikutnya juga |
| 3.3a-H | Cara membuang kategori di layar pohon | Lewat tombol **Hapus di form** (satu per satu, dengan konfirmasi); pohon tidak punya pilihan massal |
| 3.3a-I | Sub-kategori pindah ke Kategori Induk lain | **Tidak boleh** -- ditolak di model. Salah taruh: buang lalu buat ulang selama belum dipakai aset |
| 3.3a-J | Batas Default Umur Ekonomis | **1-100 tahun** (usulan, bukan dari dokumen) |

**Keputusan 3.3b -- pemilik proyek, 24 September 2026** (hal yang dokumen tidak jawab, ditanyakan sebelum kode dan disetujui):

| No | Pertanyaan | Keputusan |
| -- | ---------- | --------- |
| 3.3b-A | Siapa boleh mengubah Jenis Barang | Admin **dan Inventaris** boleh menambah **dan mengganti nama** (kapabilitas `master.item-type.create`, tanpa permission baru; matriks tetap 57 / 180). Menonaktifkan dan menghapus: Admin saja (`master.other.manage`) |
| 3.3b-B | Batas "nama persis" dan "nama mirip" | **Persis** (ditolak, 3.3-D1): sama setelah huruf kecil dan semua spasi dibuang, dalam tenant + Sub-kategori yang sama. **Mirip** (peringatan saja, dicek di seluruh tenant lintas Sub-kategori): sama setelah dibersihkan (huruf, spasi, tanda baca, urutan kata) **atau** selisih huruf (Levenshtein) paling banyak 2 -- ambang selisih 2 bila nama lebih pendek >= 6 huruf, 1 bila >= 4, selain itu hanya sama persis. Nama yang sama di Sub-kategori lain ikut dihitung "mirip". Kata kunci habis pakai (BR-178) juga peringatan saja. Angka ambang ini usulan, bukan dari dokumen |
| 3.3b-C | Custom Field yang sudah dipakai aset | **Tidak dapat dibuang dan tipe datanya terkunci.** Nama, urutan, dan wajib/opsional tetap boleh diubah |
| 3.3b-D | Seed Custom Field | Contoh PRD-01 di-seed sebagai **usulan yang perlu konfirmasi lapangan** (K-7): CCTV (Alamat IP, Arah Sorot), Kendaraan (Plat Nomor, Nomor Rangka), Jubah Liturgi (Warna, Bahan). Jenis Barang tetap **kosong** saat seed |

**Keputusan 3.4 -- pemilik proyek, 24 September 2026** (hal yang dokumen tidak jawab, ditanyakan sebelum kode dan disetujui):

| No | Pertanyaan | Keputusan |
| -- | ---------- | --------- |
| 3.4-A | Set Divisi Pengelola Paroki (SY) dan Stasi (AG): BR-62 hanya menyebut "set lengkap sama", daftarnya belum ditetapkan (PRD-12 butir 5) | Seed **Liturgi dan Admin** di ketiga tenant; Admin menambah sisanya lewat layar. **Usulan yang perlu konfirmasi lapangan** (K-7). Kapel JP memang hanya dua divisi (BR-62); layar tidak membatasi jumlahnya, hanya memberi keterangan |
| 3.4-B | Daftar awal Jenis Pekerjaan Pemeliharaan tidak ada di dokumen mana pun (PRD-12 butir 7) | Seed usulan: **Servis Rutin, Perbaikan, Penggantian Suku Cadang, Pembersihan, Kalibrasi, Lainnya**, di ketiga tenant, ditandai perlu konfirmasi lapangan. Tabel dan seed saja, tanpa layar (K-3) |
| 3.4-C | Entri Peminjam "Internal -- Tenant [Kode]" (BR-155): telepon dan alamat wajib (BR-148) padahal itu tenant sendiri | Seed satu entri untuk **tiap tenant lain** di setiap tenant (SY memuat JP dan AG, dan seterusnya): nama "Internal -- Tenant [Kode]", instansi/paroki asal = nama tenant, telepon dan alamat diisi "-". Admin dapat mengubahnya. Usulan yang perlu konfirmasi lapangan |
| 3.4-D | Nama kembar pada ketiga master | **Ditolak**, bukan peringatan: sama setelah huruf kecil dan semua spasi dibuang, dalam satu tenant. Berlaku untuk Divisi, Alasan Pemindahan, dan nama Peminjam (usulan, bukan dari dokumen; polanya mengikuti 3.3b-B) |
| 3.4-E | Hak mengelola | Divisi dan Alasan Pemindahan: Admin saja (`master.other.manage`). Peminjam: Admin mengelola (`master.other.manage`), Inventaris dan Sarpras melihat (`master.borrower.view`), sesuai matriks UI Blueprint. Tanpa permission baru; matriks tetap 57 / 180. Alasan Pemindahan di-seed 10 isi dari PRD-05 di ketiga tenant |

**Current next action Fase 3:** selesai -- Fase 3 (3.0-3.10) resmi ditutup 25 September 2026. Lanjut ke Fase 4 (Asset Core & Acquisition, §9) -- checkpoint kerja sudah ditulis, lihat §20B.

---

# 20B. Checkpoint Fase 4 Saat Ini

Direncanakan 25 September 2026 bersama pemilik proyek, setelah Fase 3 ditutup (§20A
checkpoint 3.10). Cakupan isi mengikuti §9 (4.1-4.11); tabel di bawah memakai
**penomoran checkpoint kerja** Fase 4, sama seperti §20 untuk Fase 2 dan §20A untuk
Fase 3 -- rujukan "Phase 4.x" dalam percakapan kerja berarti penomoran di seksi ini,
bukan penomoran isi di §9. Serah-terima lengkap (batasan lingkungan, alur git, hal yang
sengaja belum termasuk, keputusan Gemini): `docs/handoff/2026-09-25-fase-4-kickoff.md`.

| Checkpoint | Status | Isi | Layar (UI Blueprint Grup C) |
| --- | --- | --- | --- |
| 4.1 Fondasi Aset & Penomoran | `[x]` | Tabel inti `assets` (satu unit fisik = satu baris = satu nomor aset = satu QR); status Draft (belum bernomor, tidak masuk statistik/audit); penomoran aset aman dari tabrakan walau dua orang input bersamaan (row lock per tenant+kategori, ADR-0007 D-06); nomor yang sudah terbit lalu batal jadi kosong permanen, tidak dipakai ulang. Belum ada layar -- murni skema + service + test konkurensi | -- |
| 4.2 Draft & Input Tunggal | `[x]` | **Selesai 26 September 2026 (4.2a, 4.2b, 4.2c).** Dipecah tiga (G-6): 4.2a, 4.2b, 4.2c di bawah. Wizard catat satu aset: unggah invoice opsional -> baca otomatis pakai Gemini AI -> data barang, nilai perolehan, foto, tinjau -> simpan draft atau finalisasi -> nomor & QR terbit -> cetak stiker. Termasuk daftar draft (lanjutkan/finalkan/buang), unggah invoice & hasil baca Gemini, layar pemilahan item invoice jadi baris aset. Prasyarat §9 4.11 (revisi NFR-09, revisi AD-10, ADR baru) selesai 25 September 2026 -- fitur Gemini mengikuti [ADR-0011](adr/0011-pembacaan-invoice-gemini.md) | SCR-C02, C04, C07, C08, C09, C10 |
| 4.2a Wizard, Draft & Finalisasi | `[x]` | Bagian pertama 4.2 (G-6). Wizard Data barang → Nilai → Foto → Tinjau, simpan draft di setiap langkah; Daftar Draft (lanjutkan/finalkan/buang, penanda menggantung >1 bulan); Finalisasi: nomor terbit, status awal Baik, nilai buku = nilai perolehan. Tabel `asset_photos` dan `asset_custom_field_values`. Menu Aset beranak (G-8), draft menggantung di Tugas Saya (G-9). Issue #109 | SCR-C02, C04, C09 |
| 4.2b Invoice & Gemini | `[x]` | Bagian kedua 4.2 (G-6). Unggah invoice + pemberitahuan privasi, baca Gemini (`gemini-3.8-flash`, `thinking_level` medium, Interactions API, dari `.env`; [ADR-0011](adr/0011-pembacaan-invoice-gemini.md)), sunting hasil baca, pemilahan item -> satu draft per unit (G-11); kolom `assets.invoice_path` (G-7), berkas invoice privat disalin ke tiap aset (BR-116). Issue #111, PR #112 (26 September 2026) | SCR-C07, C08 |
| 4.2c Cetak Stiker QR | `[x]` | Bagian ketiga 4.2 (G-6). Halaman cetak stiker di kertas A4, ukuran dipilih 3×3 sampai 5×5 cm (G-14), QR berisi nomor aset polos; isi stiker: tanggal perolehan, Divisi Pengelola, Lokasi Utama, Ruangan, nama aset, nomor aset. Setiap pencetakan dicatat di `asset_sticker_prints` (G-15), cetak ulang tidak diblokir. Dibuka dari hasil finalisasi lewat `?ids[]=`; Daftar Aset (4.4) dan Input Massal (4.3) nanti menaut ke rute yang sama. Issue #113, PR #114 (26 September 2026) | SCR-C10 |
| 4.3 Input Massal & Impor Excel | `[x]` | Dipecah dua (G-16): 4.3a Input Massal, 4.3b Impor Excel di bawah.  Catat banyak unit sejenis sekaligus (maks 100/submit, BR-157); impor Excel (Admin saja, validasi penuh kecuali dua pelonggaran: foto dan tanggal boleh tahun saja). Pakai data contoh/uji saja -- migrasi ±1.635 aset lama terpisah, sesudah Fase 4 (bukan syarat checkpoint ini) | SCR-C05, C06 |
| 4.3a Input Massal | `[x]` | Bagian pertama 4.3 (G-16). Menu Input Massal (SCR-C05): wizard yang sama dengan Input Tunggal ditambah jumlah unit (1-100, BR-157) dan tabel rincian per unit (nomor seri, ruangan); satu draft berisi banyak unit (G-11); Finalkan menerbitkan N nomor berurutan dalam satu transaksi (BR-110/111); foto disalin ke tiap aset (BR-112); biaya lain-lain dibagi rata, sisa ke unit pertama (BR-115); selesai diarahkan ke Cetak Stiker. Issue #115, PR #116 (28 September 2026) | SCR-C05 |
| 4.3b Impor Excel | `[x]` | Bagian kedua 4.3 (G-16). Impor Excel (SCR-C06) Admin saja (`asset.import-excel`), 4 langkah (unduh templat & unggah -> pemetaan kolom -> hasil validasi -> konfirmasi); pustaka PhpSpreadsheet 5.10.0. Templat satu sheet per Sub-kategori aktif dengan dropdown (Jenis Barang, Ruangan, Divisi, Bentuk Barang, Sumber Perolehan, Mitra, Donatur, Custom Field Boolean/Pilihan). Baris lolos **langsung jadi aset final, tidak lewat `asset_drafts`** (G-18); riwayat dicatat di `import_batches` (tambah saja). Penanda "Hasil Impor — Foto Belum Lengkap" (BR-126) memakai kolom `assets.imported_without_photo` yang sudah ada sejak skema awal; chip tampilannya menyusul di 4.4. Batas 500 baris/impor dan berkas `.xlsx` saja adalah keputusan pemilik proyek (G-18), bukan requirement PRD. Issue #117 | SCR-C06 |
| 4.4 Detail, Edit & Riwayat Status | `[x]` | **Selesai 1 Oktober 2026** (4.4a: PR #124 dan #126; 4.4b: PR #128). Dipecah dua (G-19): 4.4a dan 4.4b di bawah. Daftar Aset (cari/filter); Detail Aset (9 tab, 3 di antaranya kosong berketerangan sampai fase pemiliknya lahir); Edit Aset; riwayat status (hanya tambah, tidak bisa diubah/dihapus); ubah status manual di luar audit | SCR-C01, C03, C11, C14, C16 |
| 4.4a Riwayat Status, Daftar & Detail Aset | `[x]` | **Selesai, sudah merge ke main (PR #124 untuk backend, Daftar, dan Detail; PR #126 untuk dialog Ubah Status).** Bagian pertama 4.4 (G-19). Tabel `asset_status_histories` (hanya tambah: trait `AppendOnly` dengan event model dan `AppendOnlyBuilder` yang menolak update/delete massal, tanpa rute ubah/hapus; FK RESTRICT hanya menjaga induknya); `AssetStatusChanger` sebagai satu-satunya penulis status; penjaga di `Asset` untuk kolom status, lokasi, dan nilai buku (BR-19); `AssetPolicy::changeStatus`; Daftar Aset (`assets.index`, filter dan paginasi di server) dan Detail Aset (`assets.show`, 9 tab menurut kapabilitas lihat) dengan linimasa Riwayat Status. **Dialog Ubah Status (SCR-C16) selesai (issue #125)**: `AssetStatusChangeDialog` (komponen mandiri, dipakai ulang oleh Scan 4.6) dan `AssetStatusChangeTrigger` di header Detail: tidak dirender tanpa `can.change_status`, nonaktif beralasan bila aset dipegang proses; pratinjau tiga penanda, peringatan lunak bagi status yang mengunci transaksi; catatan kosong memakai kalimat `validation.custom.note.note_required`. Backend `POST assets/{asset}/status` dari issue #123 | SCR-C01, C03, C14, C16 |
| 4.4b Edit Aset | `[x]` | **Selesai, sudah merge ke main (issue #127, PR #128, 1 Oktober 2026).** Bagian kedua 4.4 (G-19). Edit Aset (SCR-C11): nomor aset, Kategori, Sub-kategori, Ruangan, dan status terkunci; nilai uang dan nilai buku baca-saja (G-23, C18); aset berstatus milik proses hanya boleh ubah keterangan (G-24); keputusan lain di G-25. `AssetEditor` satu-satunya penulis kolom edit. **Isi yang selesai:** ekstraksi komponen isian dari halaman Catat Aset, aturan per-field `AssetDraftRules` dibuka, backend Edit (`AssetPolicy::update`, `AssetEditRules`, `AssetEditor`, `AssetEditOptions`), halaman Edit enam section dengan varian Dibatasi, Galat Validasi, dan Data Diubah Orang Lain, ringkasan galat bertaut ke field (Edit dan wizard Catat Aset), dan tombol Edit di Detail Aset. Empat utang UI lama ikut lunas di checkpoint ini: teks "Tutup" dialog dan sheet, garis fokus Input dan Select, breadcrumb halaman aset lewat `lang/id`, dan filter Ruangan dengan pencarian (Popover + `SearchableSelect`, menambah `@radix-ui/react-popover`) | SCR-C11 |
| 4.5 Item Anak Tipe A & Tipe B | `[x]` | **Selesai 3 Oktober 2026 (4.5a dan 4.5b).** **Dipecah dua pada 3 Oktober 2026** (perencanaan 4.5a): 4.5a (skema bersama + Tipe A) dan 4.5b (Tipe B) di bawah. Tipe A = kewajiban berjadwal (STNK, pajak, ganti oli -- ada tenggat & interval, penanda mendekati/lewat tenggat di layar); Tipe B = komponen fisik (ban serep, kursi -- ada jumlah & status sendiri, tidak bisa dipisah dari induk) | SCR-C12, C13 |
| 4.5a Item Anak: Skema Bersama & Tipe A | `[x]` | **Selesai 3 Oktober 2026 (issue #133; PR #135 untuk skema, model, penulis, dan prop Detail Aset; PR #136 untuk zoom foto, issue #134, perbaikan lintas di luar checkpoint; PR tahap UI 4.5a untuk tab, dialog, dan pratinjau).** Tabel `asset_child_items` (satu tabel dua tipe, DD-07) dan `asset_child_item_histories` (hanya-tambah) dengan seluruh kolom Tipe B sudah ada tetapi baru Tipe A yang berlogika. `ChildItemEditor` (tambah/ubah) dan `ChildItemSettler` (penuntasan) satu-satunya penulis; `DueDateCalculator` dan `DueStatus` murni tanpa database; `AssetPolicy::manageChildItems`. Layar: tab `child_a` di Detail Aset (SCR-C03/SCR-C12) dengan Daftar Kewajiban (tabel dan kartu ponsel), Riwayat Penuntasan hanya baca, dialog Tambah/Ubah dan dialog Tuntaskan dengan pratinjau Tenggat Berikutnya dari server, komponen `DueMarker`. Keputusan G-26 sampai G-37. **Di luar lingkup 4.5a:** CC email SCR-C12 (C20, ditunda ke Fase 10 bersama email pengingat). **Perbaikan lintas (bukan bagian 4.5):** zoom foto aset dan ruangan (`ZoomablePhoto`/`PhotoZoomDialog`), langkah sekali `storage:link` per lingkungan, dan ruang bawah layout `main` (issue #134, PR #136) | SCR-C03, C12 |
| 4.5b Item Anak Tipe B (Komponen Fisik) | `[x]` | **Selesai 3 Oktober 2026 (issue #138; PR tahap 4.5b tanpa nomor).** Komponen fisik (ban serep, kursi): jumlah 1..999, satuan, status sendiri dari daftar status aset (BR-64), riwayat status hanya-tambah (BR-65), tidak dapat dipindah atau jadi aset terpisah (BR-66). Backend: `ChildItemEditor` menangani Tipe B (tambah/ubah, tanpa riwayat awal); `ChildItemStatusChanger` satu-satunya penulis status dan riwayat status Tipe B (rute `assets.child-items.status.store`); `PieceCounter` (hitungan per set/per biji, BR-74, tidak disimpan); migrasi `source_id` pada `asset_child_item_histories` (disiapkan untuk SCR-J06). Layar: tab `child_b` di SCR-C03 (SCR-C13) dengan panel hitungan per biji, Daftar Komponen (tabel dan kartu ponsel), dialog Tambah/Ubah dan Ubah Status, Riwayat Status Komponen hanya baca; keterangan hitungan per biji di Edit Aset. Keputusan G-38 sampai G-45. G-25 tetap, dengan keterangan di Edit Aset. **Di luar lingkup:** pemakaian master sungguhan (4.5c), SCR-J06 Pelepasan Komponen (Fase 8), penyambungan `PieceCounter::forActiveTenant()` ke Dashboard (Fase 10) | SCR-C13 |
| 4.5c Pemakaian master sungguhan (`AssetUsageProvider`) | `[x]` | **Selesai 7 Oktober 2026 (issue #142).** `FixtureAssetUsageProvider` dan `database/fixtures/asset-usage/{SY,JP,AG}.php` dipensiunkan; `EloquentAssetUsageProvider` membaca kunci asing sungguhan lewat daftar jalur eksplisit `sources()` (kelas `UsageSource`), kunci pemakaian = UUID baris, master yang belum terdaftar melempar `LogicException` (fail closed). Banner "data contoh" dan prop `usingFixtureData` di layar master dibuang. Test penjaga "semua master terdaftar" dan test mode gagal provider saat buang. Keputusan G-46 sampai G-49. Melunasi utang review 4.5a/4.5b (P-3) | layar Master Data |
| 4.6 QR Aset & Titik Masuk Scan | `[x]` | **Selesai 7 Oktober 2026 (issue #146; PR tahap 1 backend #147, PR tahap UI tanpa nomor; keputusan G-50 sampai G-59).** QR aset (nomor polos, beda dari QR ruangan yang berupa link); satu tombol Scan mobile yang otomatis tahu tujuan (scan aset -> kartu ringkas SCR-D01 dengan Lihat Detail dan Ubah Status, scan ruangan -> halaman ruangan yang sudah ada sejak Fase 3; Blueprint menang atas rumusan lama "scan aset -> Detail Aset"). Melunasi utang checkpoint 3.2 (tombol Scan navigasi bawah, warna salah + rute `scan.index` belum ada) | SCR-C10 (cetak, sudah di 4.2), navigasi Scan |
| 4.7 Integration Test Fase 4 | `[x]` | **Selesai 8 Oktober 2026 (issue #149; PR #150 untuk 4.7a, PR #151 untuk 4.7b); job CI `concurrency (MySQL)` hijau di GitHub pada PR #151.** Dipecah dua (G-60): 4.7a SELESAI 8 Oktober 2026 (issue #149, branch `test/149-integrasi-fase4-sqlite`) -- test integrasi di SQLite dan dua penjaga cakupan pemakaian master, tanpa kode produksi; 4.7b TERLAKSANA 8 Oktober 2026 (branch `test/149-konkurensi-mysql`, hanya test, pekerja uji, workflow CI, dokumen -- tanpa kode produksi): uji konkurensi MySQL di `tests/Feature/Concurrency/` (G-61, G-61a, G-62, G-63). Tiga bug produksi yang dibuktikan test-nya (F-1 finalisasi draft ganda, F-2 impor ganda, F-3 deadlock penghitung nomor) DIPERBAIKI di 4.7b (G-67); M1b, M2, dan M7 kini hijau, grup `mysql` 13/13 hijau dan stabil tiga kali berturut-turut secara lokal, dan job CI `concurrency (MySQL)` hijau di GitHub pada PR #151.** 4.7a: `tests/Feature/Integration/Fase4IntegrationTest.php` (T1 alur penuh Inventaris SY, T2 penomoran lintas jalur, T3 isolasi tiga tenant, T4 wewenang tujuh role dari matriks seed, T5 status milik proses mengunci semua pintu, T6 master yang dipakai tidak bisa dibuang lewat HTTP) dan `tests/Feature/MasterData/UsageSourceCoverageTest.php` (T7 dan T8, G-64 dan G-65). Rumusan awal checkpoint: pola 2.13/3.9: alur HTTP sungguhan draft->finalisasi->nomor tidak pernah dobel (dites dua permintaan bersamaan), isolasi tenant di daftar/detail aset, wewenang per peran, konkurensi ubah status di MySQL sungguhan (dua permintaan bersamaan pada aset yang sama; `lockForUpdate` di `AssetStatusChanger` tidak teruji di SQLite), Item Anak A/B (uji nyata di MySQL sungguhan: dua penuntasan bersamaan untuk periode yang sama tidak menggandakan riwayat -- di SQLite `lockForUpdate` tidak berbuat apa-apa; uji migrasi Item Anak di MySQL sudah dibuktikan CI job `migrate · seed (MySQL)` pada PR #135), impor Excel, scan aset vs scan ruangan | -- |
| 4.8 Phase Gate Fase 4 | `[x]` | **Selesai 8 Oktober 2026 (issue #152).** Pola checkpoint 2.14/3.10: keenam butir Gate Fase 4 (§9) dikutip ke bukti nyata, hasil verifikasi independen `arsitek-opus` dicatat (CI `main` `d55ad0c` hijau di tiga job); empat butir PASS dan dua PASS DENGAN CATATAN (QR dapat dicetak/dibaca; Detail aset lengkap) atas pernyataan final pemilik proyek 8 Oktober 2026. Menutup M3 Asset Registry Ready. Mencatat C28, C29, dan C30 (C30 OPEN, wajib diputuskan sebelum 5.6); memperbaiki flake `MasterCategoryFactory`; menyamakan nomor fase Penyusutan (Fase 9) dan Ekspor (Fase 10) | -- |

**Enam hal yang SENGAJA belum termasuk di kedelapan checkpoint di atas** (disetujui
pemilik proyek 25 September 2026 -- rincian kenapa dan diusulkan masuk fase mana ada di
`docs/handoff/2026-09-25-fase-4-kickoff.md` §3): Jadwal Pemeliharaan per-aset (Fase
Pemeliharaan), hitung ulang nilai buku otomatis saat Edit Aset (Fase 9 Penyusutan),
email pengingat jatuh tempo Item Anak Tipe A (Fase 10), tombol "Pindahkan Massal" dan
"Ekspor" di Daftar Aset (aktif begitu Fase 5/Fase 10 lahir), 3 dari 9 tab Detail Aset
kosong berketerangan (Riwayat Pemindahan/Pemeliharaan/Penyusutan), tabel
`asset_maintenance_schedules` (Fase Pemeliharaan, sama seperti pola `master_work_types`
di checkpoint 3.4).

**Batas ketujuh -- cara menguji (bukan hal yang ditunda)**, ditetapkan pemilik proyek 25
September 2026: test konkurensi penomoran aset (dua pencatat bersamaan) **hanya dijalankan
di MySQL sungguhan**. Di test biasa (SQLite in-memory) test itu dilewati dengan keterangan,
karena SQLite tidak punya penguncian baris `SELECT ... FOR UPDATE`. Perintahnya ada di
docblock `tests/Feature/Assets/AssetNumberConcurrencyTest.php`. Checkpoint 4.7 (Integration
Test) mewarisi batas yang sama untuk ujian "dua permintaan bersamaan".

**Keputusan baru, 25 September 2026** (detail lengkap di
`docs/handoff/2026-09-25-fase-4-kickoff.md` §3A dan §3B, serta §9 4.11 di atas):

| No | Pertanyaan | Keputusan |
| -- | --- | --- |
| G-1 | Baca invoice otomatis: OCR lokal, Gemini AI, atau ditunda? | **Gemini AI** -- lihat §9 4.11 untuk enam sub-keputusan (privasi, pemilahan manual, gagal-ke-manual, hasil mentah tak disimpan) ; prasyarat revisi NFR-09/AD-10 + ADR baru selesai 25 September 2026, lihat [ADR-0011](adr/0011-pembacaan-invoice-gemini.md) (tier gratis) |
| G-2 | Kapan migrasi ±1.635 aset lama (Excel lama) dipindah ke sistem baru? | **Terpisah, sesudah Fase 4.** Checkpoint 4.3 dibangun dan diuji pakai data contoh/uji saja |
| G-3 | Draft aset: status pada tabel `assets`, atau tabel terpisah? (25 Sep 2026, checkpoint 4.1) | **Tabel terpisah `asset_drafts`**, sesuai DD-25. Draft tidak punya kolom nomor, jadi tidak mungkin ikut statistik/audit |
| G-4 | "Kategori" di penghitung nomor aset: Kategori Induk atau Sub-kategori? (25 Sep 2026, checkpoint 4.1; dokumen tidak menyebut level) | **Kategori Induk (level 1).** Hanya Kategori Induk yang berkode 3 digit (BR-03); penghitung per Sub-kategori akan menghasilkan nomor kembar. `assets.master_category_id` juga menyimpan Kategori Induk |
| G-5 | Merek, nomor seri, dan Divisi Pengelola di tabel `assets`? (25 Sep 2026, checkpoint 4.1; tertinggal dari daftar kolom database-schema.md §4.1) | **Tambah `brand` dan `serial_number`** (teks, boleh kosong -- isian tetap wizard PRD-03/SCR-C04, bukan custom field). **`division_id` wajib** |
| G-6 | Checkpoint 4.2 terlalu besar untuk satu PR? (25 Sep 2026) | **Dipecah tiga**: 4.2a Wizard, Draft & Finalisasi; 4.2b Invoice & Gemini; 4.2c Cetak Stiker QR. Masing-masing issue, branch, dan PR sendiri |
| G-7 | Tempat file invoice (BR-116 "disalin ke tiap aset"; tidak ada kolomnya di database-schema.md §4.1) | **Kolom `invoice_path` di `assets`**, pola sama `purchase_orders.invoice_path`. Dikerjakan di 4.2b |
| G-8 | Menu Aset sebelum Daftar Aset (4.4) ada | **Menu Aset beranak** sesuai UI Blueprint §3: Draft Aset dan Catat Aset Baru muncul sejak 4.2a, Daftar Aset ikut muncul otomatis di 4.4 |
| G-9 | Draft di Tugas Saya: tetap data contoh atau data sungguhan? | **Data sungguhan sejak 4.2a** -- draft yang dibuat lebih dari sebulan lalu (BR-123). Empat butir Tugas Saya lainnya dan blok draft di Dashboard tetap data contoh |
| G-10 | Data pembelian (nomor nota, tanggal pembelian, Mitra Supplier): wajib atau boleh kosong? (PRD-03 tidak menyebut) | **Wajib ketiganya** saat finalisasi bila sumber perolehan Pembelian. Donatur tetap boleh kosong (donasi anonim) |
| G-11 | Baris invoice berjumlah >1 (mis. 3 kursi): satu draft berisi banyak unit, atau satu draft per unit? (25 Sep 2026, checkpoint 4.2b) | **Satu draft per unit** (BR-110). Draft berisi banyak unit dengan nomor berurutan saat difinalkan menjadi bagian Input Massal (4.3) |
| G-12 | API Gemini mana yang dipakai? (25 Sep 2026, checkpoint 4.2b) | **Interactions API** (`POST /v1beta/interactions`), sesuai dokumentasi Google terbaru; `generateContent` tetap didukung Google tetapi disebut legacy. Nama model, `thinking_level` (medium), batas waktu, dan kunci dibaca dari `.env`. Belum teruji terhadap server Google sungguhan dari lingkungan kerja (jaringan diblokir): uji pertama dengan kunci asli dilakukan pemilik proyek |
| G-13 | Tipe/model barang dan pengisian otomatis merek, tipe, nomor seri dari invoice (26 Sep 2026, checkpoint 4.2b) | Kolom baru `assets.model_type` (teks maksimal 100, boleh kosong; label "Tipe"), migrasi `2026_09_26_030001`. **PRD/MRD v9.5 belum mendefinisikan Tipe**; ditambahkan atas keputusan pemilik proyek 26 September 2026 dan belum punya nomor BR (perlu dicatat di dokumen sumber bila dianggap requirement resmi). Gemini menebak merek, tipe, dan nomor seri per baris invoice; petugas mengoreksinya di layar Pilah. Merek dan tipe sama untuk seluruh unit sebuah baris; nomor seri dibagi per unit hanya bila jumlahnya persis sama dengan jumlah unit, selain itu dikosongkan |
| G-14 | Ukuran stiker QR (26 Sep 2026, checkpoint 4.2c) | PRD-03 FR-06 dan UI Blueprint SCR-C10 menulis ±2×2 cm. **Pemilik proyek memutuskan ukuran dapat dipilih 3×3, 4×4, atau 5×5 cm** (bawaan 4×4), karena isi stiker (nomor aset, tanggal perolehan, divisi, lokasi, ruangan, nama) tidak muat terbaca di 2×2 cm. PRD/MRD belum diubah; perlu dicatat di dokumen sumber bila dianggap requirement resmi. Ukuran cetak nyata di kertas perlu diukur pemilik proyek dengan cetak uji |
| G-15 | Riwayat cetak stiker (26 Sep 2026, checkpoint 4.2c) | Tabel baru `asset_sticker_prints` (hanya tambah): satu baris per aset setiap tombol Cetak ditekan (siapa, kapan, ukuran). Cetak ulang **tidak diblokir** (BR-130 hanya penegas). Ini catatan pencetakan, bukan penanda "sudah ditempel" yang tetap tidak disediakan (PRD-03). Belum ada di PRD/MRD |
| G-16 | Pemecahan 4.3 dan cara Input Massal (26 Sep 2026, checkpoint 4.3a) | **Dipecah dua**: 4.3a Input Massal, 4.3b Impor Excel. Input Massal memakai halaman wizard yang sama (menu terpisah) dengan `bulk` menyala; draft menyimpan `quantity` dan `bulk_units` (nomor seri, ruangan per unit) di `payload` (tanpa kolom baru). **Harga barang di mode massal = harga per unit**; biaya lain-lain = total untuk seluruh unit, dibagi rata, sisa pembulatan ke unit pertama. Merek, Tipe, dan foto sama untuk semua unit. Pustaka Excel 4.3b: PhpSpreadsheet |
| G-17 | Custom Field pada Input Massal (26 Sep 2026, checkpoint 4.3a) | SCR-C05 hanya menyebut nomor seri dan ruangan yang boleh berbeda per unit. **Pemilik proyek memutuskan (pilihan B) Custom Field berupa nilai umum yang bisa ditimpa per unit**: kolom Custom Field ada di tabel Rincian per unit, kosong berarti ikut nilai umum, terisi berarti menimpa (mis. alamat IP berbeda tiap CCTV). Nilai unit disimpan di `payload.bulk_units[].custom_fields`. Kewajiban dan tipe data diperiksa pada nilai akhir tiap unit. Belum ada di PRD/MRD |
| G-18 | Rincian Impor Excel: templat, alur simpan, dan batas (28 Sep 2026, checkpoint 4.3b) | PRD-03/BR-124–126 hanya menyebut "validasi penuh, foto dan tanggal dilonggarkan", tanpa rincian teknis. Pemilik proyek memutuskan lima hal: (1) **Templat satu sheet per Sub-kategori aktif** (bukan satu sheet gabungan atau custom field diisi manual sesudahnya), dropdown Jenis Barang per sheet + dropdown bersama (Ruangan/Divisi/Mitra/Donatur) di sheet `_Lookup` tersembunyi; (2) **berkas `.xlsx` saja**; (3) **maksimal 500 baris per sekali impor** (gabungan seluruh sheet); (4) **baris gagal diunduh ulang sebagai Excel** (bukan CSV) dengan kolom "Alasan Gagal" ditambahkan; (5) **baris lolos langsung jadi aset final, tidak lewat `asset_drafts`** -- Langkah 3 (Hasil Validasi) adalah titik "cek dulu" sebelum apa pun tersimpan, sesuai desain skema yang sudah memisahkan `import_batches` dari `asset_drafts`. Tambahan: Tanggal Pembelian boleh dikosongkan (beda dari Input Tunggal/Massal yang mewajibkannya saat Sumber Perolehan = Pembelian), tapi wajib tanggal lengkap dan tidak boleh di masa depan bila diisi. Belum ada di PRD/MRD |
| G-19 | Pemecahan 4.4 dan rincian Riwayat Status (29 Sep 2026, checkpoint 4.4a) | **Dipecah dua**: 4.4a (Riwayat Status, Ubah Status, Daftar, Detail) dan 4.4b (Edit Aset). Tabel `asset_status_histories`: `tenant_id`, `fiscal_year` (dihitung zona WIB, aplikasi berjalan UTC), dan `note` (wajib untuk perubahan manual) ditambahkan ke daftar kolom database-schema.md §4.2. Finalisasi dan impor **tidak** menulis baris riwayat awal; linimasa mulai dari perubahan pertama dan menampilkan tanggal pencatatan aset di bawahnya. `source_type` memakai enum PHP `AssetStatusChangeSource`, di 4.4a hanya `manual` |
| G-20 | Wewenang dan batasan status manual (29 Sep 2026, checkpoint 4.4a) | Daftar dan Detail: `asset.view` (ketujuh role), di luar grup `asset.manage`. Ubah status: `AssetPolicy::changeStatus` hanya memeriksa kapabilitas `asset.status.update-outside-audit` (ADR-0003), tanpa permission baru; aturan bisnis dipisah dari wewenang (perbaikan review 29 September 2026): aset yang dipegang proses ditolak `AssetStatusChanger` sebagai galat validasi 422 dengan teks dari `lang/id/validation.php`, bukan 403. Detail mengirim `can.change_status` (kapabilitas) dan `change_status_blocked_reason` (teks alasan, null bila tidak terkunci) supaya dialog C16 tampil nonaktif beralasan (S-01, ST-P4). Status milik proses -- status bawaan (`is_system`) yang `mengunci_transaksi`: Hilang, Dalam Proses Penghapusan, Dihapus, Dihibahkan, Nonaktif (Diganti) -- tidak dapat dipilih manual dan tidak dapat dilepas manual; Hilang hanya dipasang proses audit. Ditentukan dari penanda dan `is_system`, bukan nama (BR-165). **Catatan**: tabel kelompok badge FOUNDATION.md §4 membedakan "Aktif -- perlu perhatian" (Rusak Ringan/Berat) dari "Aktif" (Baik), padahal ketiga penanda ketiganya identik; `StatusBadge` hanya menampilkan tiga kelompok (aktif, terkunci, keluar). **Diputuskan pemilik proyek 29 September 2026: tetap tiga kelompok**; dicatat resmi sebagai C17 di `docs/CONTEXT_VALIDATION_CONFLICTS.md`. Kelompok keempat hanya sah lewat penanda perilaku baru dan perubahan PRD-02 |
| G-21 | Penjaga kolom terkunci pada `Asset` (29 Sep 2026, checkpoint 4.4a) | Mengubah `master_status_id`, `location_id`, `book_value_accounting`, atau `book_value_tax` lewat model ditolak di event `updating` kecuali di dalam `Asset::unlocking()`, yang hanya boleh dipanggil proses resmi pemilik kolom (status: `AssetStatusChanger`; lokasi: Pemindahan; nilai buku: Penyusutan). Finalisasi dan impor hanya membuat baris, jadi tidak terpengaruh |
| G-22 | Izin tab Detail Aset yang tidak disebut PRD-10 (29 September 2026, checkpoint 4.4a) | PRD-10 tidak menyebut kapabilitas untuk tab Riwayat Pemeliharaan dan tab Foto & Dokumen. **Pemilik proyek menyetujui**: Riwayat Pemeliharaan (dan Jadwal Pemeliharaan) memakai `maintenance.view`; Foto & Dokumen memakai `asset.view` (tab selalu tampil bagi yang boleh membuka Detail). Tab lain mengikuti kapabilitas lihat modulnya: Riwayat Pemindahan `movement.view`, Riwayat Penyusutan `depreciation.view` |
| G-23 | Nilai uang baca-saja di Edit Aset (30 Sep 2026, checkpoint 4.4b) | Harga perolehan, biaya lain-lain, nilai perolehan, umur ekonomis, kelompok pajak, dan kedua nilai buku tampil **baca-saja** dengan keterangan sampai hitung ulang nilai buku ada (Fase 9 Penyusutan, ditunda 25 September 2026). Dasar: BR-19; BR-171/BR-172 (perubahan atas aset lama hanya lewat penerapan ulang klasifikasi); BR-105/NFR-14 tidak terlanggar selama nilai tidak dapat diubah. **Fase 9 wajib membuka kembali field ini.** Konflik dengan SCR-C11: C18 di `docs/CONTEXT_VALIDATION_CONFLICTS.md` |
| G-24 | Edit dibatasi untuk status milik proses (30 Sep 2026, checkpoint 4.4b) | Bila status aset milik proses (`MasterStatus::isOwnedByProcess()`, dibaca dari penanda, bukan nama), hanya data keterangan yang boleh berubah: catatan nama, merek, tipe, nomor seri, Custom Field, dan foto. Jenis Barang, tanggal perolehan, Divisi, Benda Sendiri/Wadah-Set, dan data pembelian/donasi ditolak 422 bila berbeda dari yang tersimpan. Status buatan Admin yang mengunci transaksi tetap boleh diedit penuh |
| G-25 | Keputusan Edit Aset lainnya (30 Sep 2026, checkpoint 4.4b) | Terkunci: Ruangan (BR-19; pertanyaan BR-159 terbuka di C19), Kategori Induk, Sub-kategori, nomor aset, status. Jenis Barang hanya dalam Sub-kategori yang sama. Tanggal perolehan: tahun saja atau lengkap. Isian wajib baru hanya diperiksa bila diubah; kelompok pembelian/donasi hanya diperiksa bila kelompok berubah. Foto: tambah, hapus, jadikan utama; foto terakhir kategori Wajib Foto tidak boleh dihapus; aset tanpa foto boleh disimpan dengan placeholder foto (bukan chip baru; daftar kondisi transaksi tertutup). Edit bersamaan dicegah lewat pemeriksaan `updated_at`. Tanpa riwayat perubahan field. Penanda impor tanpa foto dilepas lewat method model `Asset`. Berkas invoice tidak dilepas saat Pembelian berganti ke Donasi |
| G-26 | Jangkar tanggal Item Anak Tipe A (3 Okt 2026, checkpoint 4.5a) | `anchor_day`/`anchor_month` menyimpan jangkar siklus. Diturunkan lewat `DueDateCalculator::deriveAnchor()` dari tenggat pertama (bulanan dan tanggal tetap bulanan: hari; tahunan dan tanggal tetap tahunan: hari dan bulan); tenggat pertama dipahami jatuh di jangkar. Ini penjabaran BR-35 yang diputuskan pemilik proyek, bukan teks BR-35 (migrasi `2026_10_01_073435`) |
| G-27 | Rumus tenggat berikutnya (3 Okt 2026, checkpoint 4.5a) | Bulanan/tahunan basis Tenggat memakai jangkar tanpa dirantai dari tanggal yang sudah dijepit akhir bulan (31 Jan -> 28 Feb -> 31 Mar; 29 Feb 2028 -> 28 Feb 2029 -> 29 Feb 2032 untuk N=4). Basis Tanggal Bayar berangkat dari tanggal bayar. Tanggal tetap = kemunculan jangkar PERTAMA yang ketat setelah max(tenggat lama, tanggal bayar) (basis Tenggat: tenggat lama saja), lalu maju N-1 bulan/tahun. Hari/minggu: dasar + N hari / 7N hari. Kode: `DueDateCalculator::next()` |
| G-28 | Bayar lebih awal dan peringatan lunak (3 Okt 2026, checkpoint 4.5a) | BR-35: basis relatif + Tanggal Bayar boleh memundurkan tenggat (17 Mar, bayar 1 Mar, +6 bulan = 1 Sep). Bila tanggal bayar lebih awal daripada tanggal bayar periode sebelumnya, pengiriman pertama tidak menulis: server mengirim flash `child_item_warning` (`paid_before_previous`), dialog tetap terbuka, dan "Tetap simpan" mengirim ulang dengan `confirm_paid_date` yang sama (pola `confirm_name` Jenis Barang). Peringatan lunak, tidak memblokir (D-2) |
| G-29 | Mengubah interval setelah ada penuntasan (3 Okt 2026, checkpoint 4.5a, K-4) | Bila interval, nilai, basis, jenis, atau jangkar berubah setelah ada penuntasan, `next_due_date` dihitung ulang dari tenggat periode terakhir dan tanggal bayar yang tersimpan. Jenis yang berganti menurunkan jangkar baru dari periode terakhir (`due_date`), hari jangkar lama dipertahankan bila jenis lama punya jangkar (D-1). Tenggat pertama tidak dapat diubah lagi setelah penuntasan pertama (`due_date_locked`). Kode: `ChildItemEditor` |
| G-30 | Hapus, nonaktif, dan "Sekali saja" (3 Okt 2026, checkpoint 4.5a) | Item Anak tidak dapat dihapus permanen (riwayat hanya-tambah merujuknya, BR-65); dinonaktifkan lewat `is_active`. Nonaktif tidak dipantau (tanpa penanda tenggat) dan tidak dapat dituntaskan (`inactive`). Interval "Sekali saja" tanpa nilai dan basis; setelah dituntaskan `next_due_date` kosong, item berstatus selesai, dan penuntasan kedua ditolak (`already_settled`) |
| G-31 | Penuntasan Tipe A (3 Okt 2026, checkpoint 4.5a) | `period_due_date` wajib dikirim dan dicocokkan dengan tenggat aktif di baris terkunci (penjaga permintaan ganda, `stale_period`). Kunci baris aset lalu baris item dalam satu transaksi; riwayat hanya-tambah. `fiscal_year` riwayat = tahun saat dicatat menurut WIB. Laporan pengeluaran membaca `paid_date`, bukan `created_at`. Biaya = pengeluaran dan tidak mengubah nilai buku (BR-34); `ChildItemSettler` tidak menulis tabel `assets`. Uji konkurensi MySQL nyata ditunda ke 4.7 |
| G-32 | Zona waktu, ambang, dan rentang tanggal (3 Okt 2026, checkpoint 4.5a) | "Hari ini" mengikuti kalender WIB (`FiscalCalendar`, ADR-0007 D-02); aplikasi berjalan UTC. Ambang "Mendekati" = 30 hari ke depan termasuk hari ini (`DueStatus::WARNING_DAYS`; dijadikan pengaturan di Fase 10). Tanggal yang diterima 1 Januari 2000 sampai 31 Desember 2099, termasuk tenggat hasil hitung (`date_out_of_range`). Tanggal bayar tidak boleh melewati hari ini WIB |
| G-33 | Wewenang Item Anak (3 Okt 2026, checkpoint 4.5a) | `AssetPolicy::manageChildItems` hanya memeriksa kapabilitas `asset.child-item.manage` (ADR-0003). Aset berstatus milik proses ditolak oleh `ChildItemEditor`/`ChildItemSettler` sebagai galat validasi 422 (pola G-20/G-24). Membaca lewat `asset.view`. Detail Aset mengirim `can.manage_child_items` dan `child_items_locked_reason` (teks alasan, terisi hanya bagi yang berwenang) |
| G-34 | Wujud UI Item Anak Tipe A (3 Okt 2026, checkpoint 4.5a) | SCR-C12 diwujudkan sebagai tab `child_a` di SCR-C03 dengan dua dialog (Tambah/Ubah dan Tuntaskan). Terkunci = tombol tampil nonaktif beserta alasan terlihat (FOUNDATION S-01); tanpa kapabilitas = tanpa tombol sama sekali, data tetap terbaca. Riwayat Penuntasan hanya baca. Tabel pada layar lebar, kartu pada ponsel |
| G-35 | Pratinjau Tenggat Berikutnya dihitung server (3 Okt 2026, checkpoint 4.5a) | Dialog Tuntaskan memanggil endpoint baca-saja `assets.child-items.settlements.preview` (`GET`, `paid_date`), yang memakai `ChildItemSettler::nextDueFor()` -- method yang sama dengan penuntasan. Tidak ada rumus tenggat kedua di klien. Respons `{next_due_date, period_due_date}`; tanggal ditolak 422 |
| G-36 | Kolom "Biaya Terakhir" (3 Okt 2026, checkpoint 4.5a) | Daftar Kewajiban menampilkan `last_cost`: biaya baris penuntasan TERBARU item itu (satu kueri tambahan, tidak dari riwayat yang dibatasi 50 baris); kosong atau belum pernah dituntaskan = "—". Tampil dengan sampai dua desimal lewat `formatRupiahExact`. Riwayat Penuntasan memakai kolom "Biaya" |
| G-37 | Pola DueMarker (3 Okt 2026, checkpoint 4.5a) | Penanda tenggat Item Anak = teks dengan ikon, berbingkai, di kolom Penanda; bukan Kanal 1/2/3 karena tidak mewakili kondisi aset. Rinci di FOUNDATION §4. Kemiripan bentuk dengan chip Kanal 2 "terlambat" dicatat terbuka sebagai C21 |
| G-38 | Status komponen Tipe B (3 Okt 2026, checkpoint 4.5b) | Status komponen memakai daftar status aset (BR-64) dan aturan milik proses G-20: status milik proses (`MasterStatus::isOwnedByProcess()`) tidak dapat dipilih manual, dan komponen yang statusnya milik proses tidak dapat dilepas manual (`component_locked`). Status "Dihapus" (BR-68) hanya lewat SCR-J06 Pelepasan Komponen (Fase 8) yang belum dijadwalkan. **Celah:** sampai J06 ada, komponen rusak permanen paling jauh "Rusak Berat" yang masih dihitung per biji. Keputusan pemilik proyek, bukan aturan BR; dicatat sebagai C25 |
| G-39 | Rumus hitungan per set dan per biji (3 Okt 2026, checkpoint 4.5b) | `PieceCounter` satu-satunya rumus (BR-74, BR-75). Per set = jumlah aset final yang status induknya `dihitung_aset_aktif`. Per biji, per aset induk yang ikut dihitung: Benda Sendiri 1 + jumlah komponen Tipe B yang statusnya dihitung; Wadah/Set hanya komponen, tanpa komponen = 0. Komponen hanya dihitung bila induknya ikut dihitung. Tipe A tidak pernah dihitung. Tidak disimpan, selalu dihitung saat dibaca; klien menampilkan `piece_count` dari server. `forActiveTenant()` (satu kueri agregat) disiapkan tetapi BELUM disambung ke Dashboard (fixture, ADR-0004, Fase 10) |
| G-40 | Jumlah komponen (3 Okt 2026, checkpoint 4.5b) | Bilangan bulat 1..999 (keputusan pemilik proyek, bukan BR; ditegakkan lapisan aplikasi). Boleh diubah lewat Ubah TANPA baris riwayat, konsisten dengan G-25; tanpa penjaga tabrakan edit |
| G-41 | Status awal komponen (3 Okt 2026, checkpoint 4.5b) | Dipilih saat Tambah, bawaan "Baik" (`MasterStatus::INITIAL_CODE`, sama dengan aset baru BR-109); status milik proses tidak dapat dipilih. TANPA baris riwayat awal (pola G-19) |
| G-42 | Tipe B tanpa penanda aktif (3 Okt 2026, checkpoint 4.5b) | `is_active` komponen selalu true; masukan `is_active` ditolak. Komponen "keluar" lewat status, bukan dinonaktifkan. Berbeda dengan Tipe A (G-30) |
| G-43 | `ChildItemStatusChanger` (3 Okt 2026, checkpoint 4.5b) | Satu-satunya penulis `asset_child_items.master_status_id` dan riwayat status Tipe B (lewat `AssetChildItem::unlocking()`). Catatan wajib. Pengubah mengirim `expected_status_id` (status yang dilihatnya); beda dengan status terkini di baris terkunci = `stale_status`, tampil di kotak form (penjaga kirim ganda, pola `stale_period`). `fiscal_year` = tahun WIB. Kunci aset lalu item, aset milik proses menolak. Tidak menyentuh tabel `assets` (BR-67, BR-68). `source_type=manual`, `source_id` null (kolom disiapkan untuk J06). Uji konkurensi MySQL nyata ditunda ke 4.7 |
| G-44 | Bentuk prop dan Ubah komponen (3 Okt 2026, checkpoint 4.5b) | Satuan yang tidak berubah tidak diperiksa ulang saat Ubah (satuan nonaktif/dibuang sejak itu tidak memblokir nama/jumlah); menggantinya ke satuan tidak tersedia ditolak (`unit_unavailable`). Detail Aset mengirim `child_items_b`, `child_item_status_history` (50 terbaru), `piece_count`, dan `child_item_b_options` (satuan aktif, status yang boleh dipilih, `default_status_id`) hanya bagi yang berwenang dan aset tidak terkunci |
| G-45 | Wujud UI SCR-C13 (3 Okt 2026, checkpoint 4.5b) | SCR-C13 = tab `child_b` di SCR-C03: panel penegas (BR-32/66/67), panel hitungan per biji, Daftar Komponen (tabel dan kartu ponsel), dialog Tambah/Ubah dan Ubah Status, Riwayat Status Komponen hanya baca (S-04). Badge status komponen memakai `StatusBadge`. Terkunci/tanpa kapabilitas/komponen milik proses mengikuti pola G-34. G-25 TETAP: Benda Sendiri/Wadah-Set tetap dapat diubah di Edit Aset, dengan keterangan bahwa itu menggeser hitungan per biji tanpa jejak |
| G-46 | Arti "dipakai" (7 Okt 2026, checkpoint 4.5c) | Hanya FK dari aset (`assets`), komponen (`asset_child_items`), nilai field kustom (`asset_custom_field_values`), dan penghitung nomor (`asset_number_counters`) yang menahan buang dan mengunci kode/tipe. Riwayat status (`asset_status_histories`, `asset_child_item_histories`) dan draf aset (`asset_drafts`) TIDAK menahan: relasi riwayat memakai `withTrashed()` dan finalisasi draf memvalidasi ulang master aktif (`AssetDraftRules`). PRD-02 "Status yang sedang dipakai alur sistem/data aset tidak dapat dihapus" tidak menjawab apakah riwayat termasuk; ini keputusan pemilik proyek, disetujui. Angka layar hanya menghitung jalur `onScreen` (aset); komponen untuk Status/Satuan dan penghitung nomor menahan tanpa menambah angka |
| G-47 | Kunci pemakaian (7 Okt 2026, checkpoint 4.5c) | Kunci pemakaian pindah dari kunci alami (`assetUsageKey()`, K-3 pilihan A di catatan penutupan 3.1) ke UUID/FK sungguhan: provider dikunci nama tabel master + id baris. Catatan penutupan 3.1 tetap sebagai sejarah |
| G-48 | Fixture dipensiunkan (7 Okt 2026, checkpoint 4.5c) | `ASSET_USAGE_DATA_SOURCE` hanya menerima `domain`; `fixture`, kosong, atau nilai tak dikenal melempar `AssetUsageDataSourceException` (`AppServiceProvider::resolveAssetUsageProvider`, tanpa nilai bawaan di `config/master_data.php`). ADR-0004 hanya mengatur Dashboard/Task, jadi tidak bertentangan (provider Dashboard, Task, dan visibilitas Donatur tetap fixture). **Langkah operasional:** ganti `.env` tiap lingkungan dari `fixture` ke `domain` (pola K-2); `.env.example` dan `phpunit.xml` sudah `domain` |
| G-49 | Nol eksplisit dan komponen nonaktif (7 Okt 2026, checkpoint 4.5c) | Peminjam (`borrowers`; **LUNAS di 5.4a, G-138**), Alasan Pemindahan (`master_transfer_reasons`), dan Jenis Pekerjaan (`master_work_types`) terdaftar dengan daftar sumber kosong (nol eksplisit) sampai tabel pemakainya ada di Fase 5/6; jalurnya WAJIB didaftarkan di `sources()` saat tabel itu dibuat. Komponen Tipe A nonaktif (`is_active=false`) tetap menahan dan terhitung (disengaja, konservatif). Master yang menimpa `isUsedByAssets()` (Kata Kunci Konsumabel) tidak ditanyakan ke provider |
| G-50 | Cakupan Scan (7 Okt 2026, checkpoint 4.6) | Scan aset membuka kartu ringkas SCR-D01 (nomor, nama, foto, kategori, lokasi, badge status, chip dipinjamkan) dengan dua aksi: Lihat Detail dan Ubah Status. Pindahkan, Pinjamkan, Sesi Audit, dan Keranjang Pemindahan Massal TIDAK dirender sampai modulnya ada. Scan ruangan membuka `qr.rooms.show`. SCR-D02 penuh (layar lapangan) BUKAN bagian 4.6. UI Blueprint menang atas baris ROADMAP lama "scan aset -> Detail Aset" |
| G-51 | Wewenang Scan (7 Okt 2026, checkpoint 4.6) | Kapabilitas `asset.scan-qr` menjadi syarat menu Scan dan ketiga rute (`scan.index`, `scan.resolve`, `scan.assets.show`); kartu aset juga memeriksa `AssetPolicy::view`. Tanpa kapabilitas baru: matriks tetap 57 permission / 180 `role_permissions` |
| G-52 | Pembeda kode hanya di server (7 Okt 2026, checkpoint 4.6) | `App\Support\Scan\ScanCodeResolver` satu-satunya yang menggolongkan teks masukan: normalisasi (trim termasuk NBSP dan zero-width, tanda pisah unicode diganti `-`, huruf besar), pola nomor aset `^[A-Z0-9]{1,8}-\d{3}-\d{6}-\d{4}$`, URL ruangan dicocokkan dari path `/qr/ruangan/{uuid}` tanpa cek host. Tujuan redirect selalu dibangun dari rute sendiri, bukan dari isi kode. Klien tidak mengurai nomor aset maupun URL |
| G-53 | Pesan netral lintas tenant (7 Okt 2026, checkpoint 4.6) | Aset atau ruangan tenant lain menghasilkan pesan yang identik dengan yang memang tidak ada (ADR-0001, tidak membocorkan keberadaan). Ruangan tenant lain, terbuang, atau Lokasi Utama menghasilkan pesan "tidak ditemukan" di pemindai, bukan halaman galat. Ini penyimpangan sadar dari Blueprint SCR-D02/ST-P4 ("tenant lain -> SCR-A06/403"); dicatat sebagai C27 di `docs/CONTEXT_VALIDATION_CONFLICTS.md` |
| G-54 | Kontrak tiga rute (7 Okt 2026, checkpoint 4.6) | `GET /scan` (`scan.index`), `POST /scan` (`scan.resolve`, body `code`), `GET /scan/assets/{asset}` (`scan.assets.show`), semuanya Inertia tanpa JSON. `resolve` sukses = redirect ke kartu atau halaman ruangan; gagal = redirect ke `scan.index` dengan galat `code`. Halaman `scan/index` menerima prop `result` (null atau data kartu) |
| G-55 | Pemindai di balik `qr-detector.ts` (7 Okt 2026, checkpoint 4.6) | Kamera membaca lewat `BarcodeDetector` bawaan peramban yang dibungkus `resources/js/lib/qr-detector.ts` (antarmuka `QrDetector`), supaya pustaka lain dapat dipasang tanpa mengubah halaman. Input manual SELALU tampil (izin ditolak, tanpa kamera, API tak didukung, atau konteks tidak aman/HTTP). iPhone/iPad dan Chrome desktop Windows/Linux (tanpa `BarcodeDetector`) belum dapat memindai lewat kamera (hanya manual); opsi paket `barcode-detector` (WASM di-host sendiri) dicatat sebagai utang/opsi dan butuh persetujuan dependensi. Tanpa dependensi baru |
| G-56 | Ubah Status dari kartu (7 Okt 2026, checkpoint 4.6) | Kartu memakai `AssetStatusChangeTrigger`/`AssetStatusChangeDialog` dan `ChangeableStatuses` yang sama dengan Detail Aset; tidak dirender tanpa `can.change_status`, nonaktif beralasan bila status milik proses. Setelah simpan, controller yang ada mengarahkan ke Detail Aset |
| G-57 | Scan tidak dicatat (7 Okt 2026, checkpoint 4.6) | Tanpa tabel, kolom, atau log scan (BR-58: audit tidak pernah dimulai otomatis dari scan). Scan murni baca |
| G-58 | Navigasi bawah Scan (7 Okt 2026, checkpoint 4.6) | Tombol Scan di navigasi bawah mobile `bg-primary` dengan `aria-label`, ikon slot aktif `text-primary`; melunasi utang checkpoint 3.2 (warna salah dan rute belum ada) |
| G-59 | Umpan balik baca (7 Okt 2026, checkpoint 4.6) | Kode terbaca memberi getar (`navigator.vibrate`) dan bip WebAudio singkat tanpa berkas suara; kode yang sama diabaikan 2 detik (jalur sukses); kode yang ditolak server tidak dikirim ulang selama galatnya masih tampil dan kamera masih membaca kode yang sama, frame dibaca tiap ±200 ms, pembacaan ditahan selama permintaan ke server berjalan, stream dihentikan saat unmount dan saat tab tersembunyi |
| G-60 | Pemecahan 4.7 (8 Okt 2026, checkpoint 4.7a) | 4.7 dipecah dua. **4.7a (selesai)**: test integrasi yang berjalan di SQLite memori (alur HTTP sungguhan dengan login dan matriks seed) plus penjaga cakupan pemakaian master; TIDAK mengubah kode produksi. **4.7b (selesai 8 Okt 2026, PR #151)**: semua yang butuh kunci baris MySQL sungguhan (`lockForUpdate`) -- penomoran, ubah status, penuntasan Item Anak. Buang master TIDAK termasuk: celah cek-lalu-buang tetap utang (G-66). SQLite tidak menjalankan `lockForUpdate`, jadi uji "dua permintaan bersamaan" di SQLite tidak membuktikan apa pun dan sengaja tidak ditulis di 4.7a |
| G-61 | Tingkat uji konkurensi (8 Okt 2026) -- **terlaksana di 4.7b (8 Okt 2026)** | Uji konkurensi memanggil SERVICE (penerbit nomor/finalisasi, `AssetStatusChanger`, penulis Item Anak) dari dua proses PHP terpisah terhadap satu database MySQL sungguhan, sehingga kunci baris benar-benar bersaing. Bukan dua permintaan HTTP: yang diuji adalah kunci baris di service. Terlaksana di `tests/Feature/Concurrency/` (M1, M1b, M2 sampai M7; 13 test, semuanya hijau sesudah perbaikan G-67) dengan pekerja `tests/Support/concurrency-worker.php` + `ConcurrencyActions`. Pola baku: induk mengunci satu baris (Aset, atau Divisi yang dirujuk kunci asing `assets.division_id`), anak dimulai satu per satu dan ditunggu sampai tertahan (`INNODB_TRX` `LOCK WAIT`), kunci dilepas, hasil anak dibaca dari stdout JSON. Dua penyimpangan kecil dari rumusan: M6 (scan lintas tenant) lewat HTTP dan satu proses karena yang diuji collation, bukan kunci; M7 memanggil `AssetImportController::confirm()` sungguhan (tanpa middleware), bukan prosesornya saja, karena klaim atas sesi impor, bila ada, hidup di controller |
| G-61a | Daftar test konkurensi (8 Okt 2026, 4.7b) | M1 dua draft berbeda, Kategori Induk sama -> dua nomor berurutan (hijau); M1b dua pencatat berlomba di penghitung yang sudah ada, dua anak menunggu kunci yang sama lalu dilepas bersamaan (hijau sesudah perbaikan F-3); M2 draft sama difinalkan dua proses, tepat satu aset (hijau sesudah perbaikan F-1); M3a/M3b ubah status aset sama target dan beda target (hijau); M4 penuntasan Tipe A periode sama -> `stale_period` (hijau); M5 status komponen Tipe B `expected_status_id` sama -> `stale_status` (hijau); M6 scan lintas tenant di collation MySQL (hijau; UUID aset sendiri huruf besar di `scan.assets.show` tetap membuka kartu di MySQL, 404 di SQLite -- perbedaan collation `utf8mb4_0900_ai_ci`, tidak membocorkan data lintas tenant); M7 konfirmasi impor sesi sama dua kali, hanya satu batch (hijau sesudah perbaikan F-2) |
| G-62 | Infrastruktur uji MySQL (8 Okt 2026) -- **terlaksana di 4.7b (8 Okt 2026)** | Test MySQL memakai atribut `#[Group(mysql)]` dan dilewati (skip) bila koneksi bukan MySQL. Penjaga nama database: nama WAJIB berakhiran `_test` dan test gagal keras (bukan skip) bila nama database adalah `inventory_yakobus`. Proses anak menerima env database secara eksplisit (tidak mewarisi tanpa sadar). Database lokal: `inventory_yakobus_test`. Alasan penjaga: `phpunit.xml` memakai `<env>` tanpa `force="true"`, jadi nilai dari shell menang dan test bisa tak sengaja diarahkan ke database pengembangan. Terlaksana: `Tests\Support\MySqlTestDatabaseGuard` (logika murni, diuji `tests/Unit/MySqlTestDatabaseGuardTest.php`), trait `RequiresMySqlTestDatabase` (penjaga dipasang di `refreshApplication()`, SEBELUM `migrate:fresh`; menolak juga nama yang tidak berakhiran `_test`), `RunsConcurrentWorker` (env APP_ENV/DB_* dikirim eksplisit; pekerja memeriksa penjaga sendiri). Menunggu anak tertahan dibaca dari `information_schema.INNODB_TRX`; tanpa hak PROCESS jatuh ke jeda tetap 6 detik. Keluaran anak lewat berkas sementara, bukan pipa, karena pipa `proc_open` di Windows tidak dapat non-blocking |
| G-63 | Job CI `concurrency (MySQL)` (8 Okt 2026) -- **terlaksana di 4.7b (8 Okt 2026)** | Job CI baru bernama `concurrency (MySQL)` menjalankan grup `mysql` terhadap MySQL 8 sungguhan, terpisah dari job `migrate · seed (MySQL)` yang sudah ada. Terlaksana di `.github/workflows/tests.yml` (mysql:8.4, database `inventory_yakobus_test`, `php artisan test --compact --group=mysql`). Job ini hijau di GitHub pada PR #151 (8 Oktober 2026) dan pada `main` `d55ad0c`; secara lokal 13/13 hijau. Checkpoint 4.7 `[x]` sejak job ini terbukti hijau |
| G-64 | Penjaga kunci asing ke master = penegak G-49 (8 Okt 2026, 4.7a) | `UsageSourceCoverageTest` membaca skema sungguhan (`Schema::getForeignKeys()`): setiap kunci asing ke tabel model ber-`IsMasterData` WAJIB terdaftar sebagai jalur langsung di `EloquentAssetUsageProvider::sources()` (tabel pemakai + kolom) ATAU masuk daftar pengecualian bernama beralasan: riwayat dan draf (G-46: `asset_status_histories`, `asset_child_item_histories`, `asset_drafts`), kunci asing antar-master (`isUsedByOtherMasters()` atau jalur `through()`), dan `location_characteristics.location_id` dan `location_characteristic_histories.location_id` (data turunan dan riwayat karakteristik ruangan; `LocationCharacteristic` tidak memakai `IsMasterData` dan `Location::isUsedByOtherMasters()` tidak memeriksanya; DITEMUKAN saat menulis penjaga, diperlakukan sepola G-46 dan DIKONFIRMASI PEMILIK 8 Oktober 2026 bahwa riwayat/karakteristik ruangan tidak menahan buang). `locations.parent_id` dan kunci antar-master lain ditahan `isUsedByOtherMasters()` (mis. Lokasi Utama yang masih punya Ruangan). Kunci asing ke `tenants`/`users` tidak terjaring karena bukan master. BATAS penjaga: hanya kunci asing yang DIDEKLARASIKAN di database yang terbaca; kolom UUID tanpa `constrained()` tidak terjaring. Pesan gagal menyebut tabel dan kolom dan merujuk G-49; test kedua menjaga pengecualian tidak basi |
| G-65 | Penjaga jalur `onScreen: false` (8 Okt 2026, 4.7a) | Master BERTENANT tidak boleh punya jalur `onScreen: false` di `sources()`: master bertenant diperiksa lewat `countInActiveTenant` (`IsMasterData::isUsedByAssets()`), yang melewati jalur itu sehingga baris yang sebenarnya dipakai akan terlihat bebas dan terbuang. Master bersama (Status, Kategori, Satuan) boleh memakainya karena diperiksa lewat `isUsedInAnyTenant`. Ditegakkan `UsageSourceCoverageTest` |
| G-66 | Celah cek-lalu-buang (TOCTOU) tetap utang (8 Okt 2026) | Jarak antara `isInUse()` dan `discard()` di `DiscardMasterRecords` tidak dikunci; dua permintaan bersamaan (satu mencatat aset, satu membuang master) dapat lolos. Diputuskan tetap utang dan pindah ke Fase 12 (12.1 Security), bukan dikerjakan di 4.7. |
| G-67 | Hasil 4.7b: F-1/F-2 terbukti, F-3 ditemukan -- diperbaiki di 4.7b (#149) (8 Okt 2026) | Ketiganya ditemukan test MySQL dan diperbaiki di checkpoint yang sama; M1b, M2, dan M7 hijau, grup `mysql` 13/13 stabil tiga kali berturut-turut. **F-3 (deadlock penghitung nomor)**: `INSERT IGNORE` pada baris yang sudah ada memegang kunci bersama lalu naik ke eksklusif, sehingga dua pencatat saling mengunci (1213). Perbaikan: KUNCI DULU (`SELECT ... FOR UPDATE`) di `AssetNumberIssuer::lockCounter()`; baris baru hanya dibuat di jalur cadangan. `prepare()` dipanggil DI LUAR transaksi dan membuat baris bernilai 0 secara autocommit (tidak menghabiskan nomor), jadi transaksi pemanggil hampir selalu langsung mengunci baris yang sudah ada. `lockCounters()` mengunci beberapa Kategori Induk terurut menurut `master_category_id` (dipakai impor, supaya dua impor dengan urutan kategori berlawanan tidak saling deadlock). Tetap sesuai ADR-0007 §3 tanpa percobaan ulang dan tanpa upsert. Koreksi atas rumusan awal: jendela balap tanpa penahan sempit, tetapi menjadi lebar saat impor menahan kunci lama. **F-1 (finalisasi ganda)**: `AssetFinalizer::finalizeMany()` kini mengunci draft (`lockForUpdate`) dan membacanya ulang di awal transaksi; validasi finalisasi dijalankan di dalam transaksi atas isi terkunci; `delete` draft wajib menghapus tepat 1 baris. Draft yang sudah tiada melempar `AssetDraftException` (renderable: web/Inertia dialihkan ke Daftar Draft dengan toast info, JSON 409; dicatat satu baris INFO, bukan galat, sejak #156). Urutan kunci: draft -> penghitung (konsisten di semua jalur). **F-2 (impor ganda)**: migrasi `2026_10_08_010001` menambah `import_batches.session_id` (uuid, nullable) dengan UNIQUE(`tenant_id`, `session_id`). `AssetImportProcessor::confirm()` membuat `ImportBatch` PERTAMA di transaksi sebagai klaim atomik; `UniqueConstraintViolationException` menjadi `AssetImportException::alreadyConfirmed` (web/Inertia dialihkan ke halaman Impor Excel dengan toast info, sesi sementara dibuang, JSON 409; tidak dicatat sebagai galat). Sisa risiko dan saran lain yang sengaja ditunda ada di baris utang "Utang dari perbaikan 4.7b" |
| G-68 | Akses langsung ruangan tenant lain = 404 (8 Okt 2026, 4.7a) | KEPUTUSAN PEMILIK, menutup C27: perubahan ST-P4 berlaku untuk SEMUA layar detail yang memakainya (SCR-C03, D02, E03, G06, M05): objek milik tenant lain = 404/SCR-A07, bukan SCR-A06/403. Selaras dengan kode sejak 3.3b (model bertenant sebagai parameter rute; `EnsureAccountIsActive` dan `ResolveTenantContext` mendahului `SubstituteBindings`), akibat query scope ADR-0001 + konvensi 3.3b. `qr.rooms.show` untuk ruangan tenant lain terbukti 404 oleh `Fase4IntegrationTest` T3; UI Blueprint disamakan |

**Current next action: Gate Fase 5 DITANDATANGANI pemilik 21 Oktober 2026 (uji asap peramban lulus; satu temuan bukan-penghalang, issue #194, LUNAS 21 Oktober 2026 oleh PR #195); M4 Asset Operations Ready tercapai; FASE 5 SELESAI. Berikutnya: perencanaan Fase 6 bersama pemilik (pola G-69, baca §11 dan `docs/handoff/2026-10-19-fase-6-kickoff.md`; checkpoint kerja Fase 6 ditulis sebagai seksi baru sepola §20A/§20B/§20C; kerjakan dulu penjaga statis kapabilitas Policy, §6 "Utang dari Gate Fase 5" butir 2). KODE FASE 6 TIDAK DIMULAI sebelum perencanaan itu dibahas bersama pemilik dan rencananya disetujui.** Checkpoint 5.9 (Phase Gate Fase 5; issue #190, branch `docs/190-gate-fase-5`): bagian dokumen disiapkan 19 Oktober 2026 (sign-off di §10, G-189, utang di §6, handoff Fase 6) dan ditutup 21 Oktober 2026. 5.8c (SSR Inertia dimatikan eksplisit; issue #186, branch `test/186-matikan-ssr-eksplisit`) selesai 15 Oktober 2026 (G-188); 5.8b (Integration Test Fase 5 -- MySQL; issue #185, branch `test/185-konkurensi-mysql-fase-5`, tanpa kode produksi) selesai 14 Oktober 2026 (G-187; dimerge, PR #187); 5.8a (Integration Test Fase 5 -- SQLite; issue #183, branch `test/183-integrasi-fase-5`, tanpa kode produksi) selesai 14 Oktober 2026 (G-185, G-186; dimerge, PR #184); 5.7 (SCR-D02 penuh dan tombol Pindahkan ruangan sebagai tujuan; issue #181, branch `feat/181-halaman-ruangan-lapangan`) selesai 14 Oktober 2026, backend (G-183) dan layar React (G-184), sudah dimerge (PR #182); 5.6 PR-2 (5.6b, Hibah Antar Tenant sisi tujuan: Terima Hibah SCR-F13, nomor baru, `GiftValuationResolver`; issue #178) selesai 13 Oktober 2026 (B1 sampai B4, G-177 sampai G-182) dan 5.6 PR-1 (5.6a, sisi asal) selesai 13 Oktober 2026 (tahap A0 sampai A4), keduanya sudah dimerge (PR #179 dan #180); 5.5b (layar Buku Perpindahan Antar Tenant SCR-F11, issue #176) dan 5.5a (backend) selesai 12 Oktober 2026 (issue #172); C30/G-88 sampai G-91 sudah diputuskan pemilik 12 Oktober 2026 (ADR-0012); keputusan tahap kedua 12 Oktober 2026 (G-168, issue #174) menutup C33/C35 dan tidak ada lagi keputusan yang menghalangi 5.5b. Status terkini: lihat "Current next action" di akhir §20C.** _(Diperbarui 12 Oktober 2026, issue #170: 5.5-dok selesai.)_ _(Sebelumnya 11 Oktober 2026, issue #168: 5.4b selesai -- semua layar peminjaman dan pengembalian; butir rancangannya G-141 sampai G-151 berlabel default arsitek; sebelum 5.6a: G-92 sampai G-96 (G-96 kini disertai pertanyaan terbuka dashboard peminjaman, G-150); sebelum 5.6b: G-97 (aturan uang, tanpa default); sebelum 5.7: G-98 dan G-99; G-140 butir 12 (backfill Buku) diputuskan di 5.5.)_ _(Sebelumnya 11 Oktober 2026, issue #166: 5.4a selesai -- seluruh backend peminjaman dan pengembalian; G-85, G-86, G-87 diputuskan pemilik; G-135 sampai G-140.)_ _(Sebelumnya 10 Oktober 2026, issue #164: 5.3 selesai.)_ _(Sebelumnya 9 Oktober 2026, issue #162: 5.2 selesai; aturan koreksi G-84: butir (a)-(e),(g) diputuskan pemilik, sisanya turunan/default menunggu konfirmasi; rinci di G-118.)_ _(Sebelumnya 9 Oktober 2026, issue #160: 5.1b selesai.)_ _(Sebelumnya 9 Oktober 2026, issue #158: 5.1a selesai.)_ Fase 4 TERTUTUP 8 Oktober 2026 (checkpoint 4.8, issue #152; M3 tercapai, lihat Gate Fase 4 di §9). _(Diperbarui 9 Oktober 2026, issue #154: sesi perencanaan selesai, checkpoint kerja Fase 5 ada di §20C, 5.0 selesai; C30 harus diputuskan sebelum 5.5.)_ Serah-terima: `docs/handoff/2026-10-08-fase-5-kickoff.md`.

**Riwayat penutupan Fase 4:** checkpoint 4.1, 4.2a, 4.2b, 4.2c, 4.3a, 4.3b, 4.4a, 4.4b, 4.5a, dan 4.5b selesai
(PR #106, #110, #112, #114, #116, issue #117). 4.4a selesai dan sudah merge ke main (PR #124 dan #126, dialog Ubah Status C16). 4.4b Edit Aset selesai dan sudah merge ke main (issue #127, PR #128; 1 Oktober 2026). 4.5a Item Anak (skema bersama + Tipe A) selesai 3 Oktober 2026 (issue #133; PR #135, #136, dan PR tahap UI 4.5a; keputusan G-26 sampai G-37). 4.5b Item Anak Tipe B selesai 3 Oktober 2026 (issue #138; keputusan G-38 sampai G-45). 4.5c Pemakaian master sungguhan selesai 7 Oktober 2026 (issue #142; keputusan G-46 sampai G-49). 4.6 QR Aset & Titik Masuk Scan selesai 7 Oktober 2026 (issue #146; PR #147 dan PR tahap UI; keputusan G-50 sampai G-59). 4.7a Integration Test Fase 4 bagian SQLite + penjaga selesai 8 Oktober 2026 (issue #149; keputusan G-60 sampai G-68). 4.7b uji konkurensi MySQL selesai 8 Oktober 2026 (G-61 sampai G-63, G-67; PR #151): F-1, F-2, dan F-3 terbukti lalu diperbaiki di checkpoint yang sama, dan job CI `concurrency (MySQL)` hijau di GitHub. 4.8 Phase Gate Fase 4 selesai 8 Oktober 2026 dan menutup M3. **Utang baru dari 4.5c (bukan terlupa):** (1) N+1 per baris master: `CategoryController` memanggil `codeIsLocked` per Kategori Induk dan `CustomFieldController` memanggil `typeIsLocked` per field; (2) jebakan `countInActiveTenant`: jalur `onScreen: false` dilewati, jadi angka itu tidak boleh dipakai sebagai dasar boleh-buang (pakai `isUsedInAnyTenant`); (3) celah cek-lalu-buang (TOCTOU) antara pemeriksaan pemakaian dan `discard()`, pindah ke Fase 12 (12.1), bukan kandidat uji 4.7 (G-66); (4) test penjaga tabel Fase 5/6: saat tabel pemakai Peminjam, Alasan Pemindahan, atau Jenis Pekerjaan lahir, daftar kosong di `sources()` harus diisi dan diuji. **Utang tercatat (bukan terlupa):** teks `rooms.assets_placeholder` di `lang/id/ui.php` (halaman Ruangan) masih berbunyi "modul Aset dibangun di fase berikutnya" padahal Daftar Aset sudah ada; perbarui saat daftar aset per ruangan dibangun.

---

# 20C. Checkpoint Fase 5 Saat Ini

Direncanakan 9 Oktober 2026 bersama pemilik proyek, setelah Fase 4 ditutup (§20B checkpoint 4.8). Rencana disusun `arsitek-opus` dan **disetujui pemilik 9 Oktober 2026 hanya untuk dua hal**: (A) pemecahan checkpoint (G-69, beserta G-70, G-72, dan G-77 yang menjadi bagian rencananya) dan (B) lima keputusan wajib (G-71, G-73, G-74, G-75, G-76). Butir bertanda "Default -- berlaku bila tidak ada keberatan" (G-78 sampai G-83) berlaku sampai pemilik keberatan. Semua butir lain yang menyangkut aturan baru **belum diputuskan**: ditulis sebagai "Usulan -- belum diputuskan" (G-84 sampai G-99) dan terkumpul di tabel "Keputusan yang masih ditunggu" di bawah, lengkap dengan usulan default dan checkpoint yang diblokirnya. _(Diperbarui 12 Oktober 2026, 5.5-dok: G-88 sampai G-96, G-98, dan G-99 kini keputusan pemilik; G-97 diputuskan sebagian, rincian terbuka; G-141 sampai G-151 disetujui pemilik; butir baru G-152 sampai G-166 di bawah.)_ _(Diperbarui 12 Oktober 2026, issue #174: G-97 diputuskan sementara (opsi A, dapat diganti ke B, tidak memblokir); C33 dan C35 Closed; butir baru G-168.)_ Cakupan isi mengikuti §10 (5.1-5.6); tabel di bawah memakai **penomoran checkpoint kerja** Fase 5, sama seperti §20 untuk Fase 2, §20A untuk Fase 3, dan §20B untuk Fase 4 -- rujukan "Phase 5.x" dalam percakapan kerja berarti penomoran di seksi ini, bukan penomoran isi di §10. Serah-terima lengkap (keadaan akhir Fase 4, konvensi yang diwarisi, utang yang jatuh tempo): `docs/handoff/2026-10-08-fase-5-kickoff.md`. _(Diperbarui 19 Oktober 2026, 5.9: keputusan Gate di G-189; serah-terima ke Fase 6 di `docs/handoff/2026-10-19-fase-6-kickoff.md`.)_

**Pemetaan penomoran isi (§10) ke penomoran kerja (§20C):**

| Isi §10 | Checkpoint kerja §20C |
| --- | --- |
| 5.1 Pemindahan Permanen | 5.1a (backend), 5.1b (layar), 5.2 (Koreksi Pemindahan) |
| 5.2 Pemindahan Massal | 5.3 |
| 5.3 Peminjaman | 5.4a (backend) dan 5.4b (layar) |
| 5.4 Pengembalian | 5.4a (backend) dan 5.4b (layar) |
| 5.5 Pinjam Antar Tenant | 5.5-dok (keputusan, dokumen), 5.5a (backend) dan 5.5b (layar), bersama Buku Perpindahan Antar Tenant |
| 5.6 Hibah Antar Tenant | 5.6a (sisi asal), 5.6b (sisi tujuan) |
| Utang yang jatuh tempo di Fase 5 (SCR-D02, `rooms.assets_placeholder`) | 5.7 (lunas 14 Oktober 2026) |
| -- (test integrasi dan Gate) | 5.8a, 5.8b, 5.9 |

Status memakai konvensi §23. Urutan pengerjaan: **5.0 -> 5.1a -> 5.1b -> 5.2 -> 5.3 -> 5.4a -> 5.4b -> 5.5-dok (C30 diputuskan pemilik 12 Okt 2026) -> 5.5a -> 5.5b -> 5.6a -> 5.6b -> 5.7 -> 5.8a -> 5.8b -> 5.8c -> 5.9**. (5.8c: lihat baris 5.8c di tabel checkpoint, issue #186.)

| Checkpoint | Status | Isi | Layar (UI Blueprint Grup F dan D) |
| --- | --- | --- | --- |
| 5.0 Penetapan keputusan | `[x]` | **Selesai 9 Oktober 2026 (issue #154).** Dokumen saja: tanpa kode, migrasi, atau test baru. Menulis §20C ini (pemecahan G-69, pelajaran konkurensi G-70, lima keputusan wajib, default, dan usulan), memperbarui C30 dan mencatat selisih D-04 (`docs/CONTEXT_VALIDATION_CONFLICTS.md`), serta menambahkan SCR-F11 pada baris `movement.view` PRD-10 (AC-08). **KOREKSI atas handoff 8 Oktober 2026:** C30 harus diputuskan **sebelum 5.5**, bukan sebelum 5.6, karena bentuk tabel Buku Perpindahan dibuat di 5.5 | -- |
| 5.1a Backend Pemindahan Permanen tunggal | `[x]` | **Selesai 9 Oktober 2026 (issue #158).** Tabel `asset_transfers` hanya-tambah (trait `AppendOnly`; kolom menurut DD-28 di `database-schema.md` §5.1 ditambah `kind` dan `transfer_batch_id`, G-78); `AssetMover` satu-satunya penulis `assets.location_id` lewat `Asset::unlocking()` bersama baris riwayatnya dalam satu transaksi (G-72); `AssetTransactionConditions` (G-71); `AssetPolicy::move`; rute `POST assets/{asset}/transfers`; `expected_location_id` yang tidak cocok = `stale_location`; `AssetTransferException` renderable (G-70); kolom `asset_transfers.master_transfer_reason_id`, `from_location_id`, `to_location_id` masuk daftar pengecualian bernama `UsageSourceCoverageTest` (G-73). Belum ada layar. **Terlaksana:** migrasi `2026_10_09_010001`, enum `AssetTransferKind`, model `AssetTransfer` (`AppendOnly`), kontrak `App\Contracts\Assets\AssetTransactionConditions` + `PendingModuleTransactionConditions` + test penjaga per method (G-102), `AssetMover` (kunci aset -> Ruangan tujuan bersama -> Alasan bersama, G-101), `AssetTransferException` (G-100), `Location::isUnknownPlaceholderRoom()` (G-103), `AssetPolicy::move`, rute `POST assets/{asset}/transfers`, teks `lang/id/`. **Test konkurensi MySQL pemindahan (M8, M9a, M9b, M10) MASUK 5.1a** (G-107), bukan 5.8b. Matriks tetap 57/180. **Bukti MySQL:** grup `mysql` 17/17 hijau, diverifikasi lokal dua kali (asisten-haiku); job CI concurrency (MySQL) akan menjalankannya di PR. **Utang kecil:** PHPStan pada berkas test baru (±10 temuan; folder `tests/` di luar `phpstan.neon`, mis. `match.unhandled` di `AssetMoverTest` ±baris 280 dan offset array di `AssetTransferConcurrencyTest`) -- dirapikan bila sempat | -- |
| 5.1b Layar Pemindahan Permanen tunggal | `[x]` | **Selesai 9 Oktober 2026 (issue #160).** SCR-F02 diwujudkan sebagai DIALOG `AssetTransferDialog` di Detail Aset dan kartu scan SCR-D01 (G-109); SCR-F01 Riwayat Pemindahan = rute `movements.index` (`MovementController`, `MovementHistoryQuery`, G-110); tab Riwayat Pemindahan di Detail Aset (`AssetTransferTimeline`, semua baris, G-115) hanya bagi pemegang `movement.view` (G-116); aksi Pindahkan nonaktif beralasan bila ditolak aturan bisnis (S-01) lewat satu sumber aturan `AssetMover::blockingReason()` (G-111) dan pilihan tujuan lewat `AssetTransferOptions` (G-112). Dialog Konfirmasi Pemindahan saat Periode Audit (BR-142) TIDAK dirender: `runningAuditPeriodId` selalu null sampai Fase 7 (G-71). Tombol Pindahkan Massal tidak dibuat (5.3); filter bentuk ditunda ke 5.3, penanda `during_audit_period`/`is_cancellation` ikut di payload tetapi baru dirender di 5.2 dan Fase 7 (G-117). **Terlaksana:** refactor `AssetMover::blockingReason()` (+ `AssetTransferException::forBlockingReason()`/`messageFor()`), `AssetTransferOptions`, `AssetTransferPayload`, field `location_id`/`can.move`/`move_blocked_reason`/`transfer_options`/`transfers` di Detail Aset dan `location_id`/`can.move`/`move_blocked_reason`/`transfer_options` di kartu scan, rute `movements.index` (`movement.view`), `DashboardController::DETAIL_ROUTES` ke rute masa depan (G-113), grup teks `asset_transfer`, `movement_history`, `asset_detail.movement_empty*` (G-114), `SearchableSelect` menerima `invalid`/`describedBy`. Matriks tetap 57/180. **Catatan rancangan terbukti:** pemindahan menaikkan `assets.updated_at`, jadi form Edit Aset yang terbuka mendapat "Data diubah orang lain" (`validation.custom.asset.stale`), dibuktikan `AssetEditTest`. **Bukti:** SQLite 1231 test (1213 lulus, 18 dilewati: 17 grup `mysql` + 1 `DashboardDataSourceResolutionTest::test_production_configuration_resolves_to_the_domain_provider` (skip disengaja ADR-0004 sampai DomainDashboardProvider lahir)), grup `mysql` 17/17 di `inventory_yakobus_test`, vitest 325, PHPStan 0 galat, Pint/`npm run check`/`npm run build` hijau. Utang lunas: tab Riwayat Pemindahan dan aksi Pindahkan di Detail Aset dan kartu scan (G-50); tetap menunggu 5.4/5.5: dashboard peminjaman aktif dan pita Tertahan | SCR-F01, F02, C03 (tab), D01 (aksi); SCR-F09 dan tombol Koreksi per baris SCR-F01: usulan -- menunggu konfirmasi pemilik, ditunda ke 5.2 karena aturan koreksi (G-84) belum diputuskan |
| 5.2 Koreksi Pemindahan | `[x]` | **Selesai 9 Oktober 2026 (issue #162).** Aturan koreksi G-84: inti diputuskan pemilik, turunan dan default menunggu konfirmasi (G-118). Satu penulis: `AssetMover::cancelTransfer()` membuat baris pembatalan (`is_cancellation`, `cancels_transfer_id`, BR-143) dan mengembalikan lokasi aset ke Ruangan asal dalam satu transaksi; aturan penolakan satu sumber `AssetMover::correctionBlockingReason()` (dipakai terkunci oleh penulis dan tanpa kunci oleh SCR-F01, G-122). Migrasi `2026_10_09_020001`: UNIQUE `cancels_transfer_id` sebagai penjaga tepat-sekali di database (G-70, G-105), rollback aman dari galat MySQL 1553. SCR-F09 = DIALOG `MovementCorrectionDialog` dari baris SCR-F01 (G-119); tombol Koreksi HANYA di SCR-F01, tab Riwayat Pemindahan di Detail Aset hanya menampilkan penanda. Rute `assets.transfers.cancellation.store` (POST, `can:move,asset`, `scopeBindings`), tanpa rute ubah/hapus. Konflik (`stale_location`, `transfer_not_latest`, `already_cancelled`) dijawab 409 (JSON) atau toast info (Inertia); larangan lain 422 pada kolom `transfer` (G-121). Pembacaan "terbaru" tanpa kunci rentang indeks (G-123): kunci next-key pada riwayat satu aset terbukti menahan sisipan aset tetangga (M14c). **Terlaksana:** migrasi, `AssetTransfer::cancellation()`/`cancelledTransfer()`, `AssetTransferException` (lima alasan baru + `forCorrectionReason` + `transferId`), `AssetTransferCancellationController`, `StoreAssetTransferCancellationRequest`, `AssetTransferOptions::reasons()`, payload F01 (`cancels`, `cancelled_at`, `correction`, `correction_options`), `MovementCorrectionDialog`, penanda di `MovementTable` dan `AssetTransferTimeline`, grup teks `movement_correction` dan tambahan `movement_history`. Matriks tetap 57/180. **Bukti:** SQLite 1318 test (1285 lulus, 33 dilewati: 32 grup `mysql` + 1 `DashboardDataSourceResolutionTest::test_production_configuration_resolves_to_the_domain_provider`, skip disengaja ADR-0004), grup `mysql` 32/32 di `inventory_yakobus_test` tiga kali berturut-turut (15 test baru: M11, M12a, M12b, M13, M13b, M14 x8, M14c, M15), vitest 342, PHPStan 0 galat, Pint, `npm run check`, dan `npm run build` hijau, `migrate:fresh --seed` di `inventory_yakobus_test` menghasilkan 3 / 7 / 57 / 180. Rollback dan naik ulang migrasi dibuktikan di SQLite dan MySQL 8.4 (galat 1553 terbukti terjadi pada `dropUnique` langsung). | SCR-F09, F01 (tombol Koreksi, penanda), C03 (penanda di tab) |
| 5.3 Pemindahan Massal | `[x]` | **Selesai 10 Oktober 2026 (issue #164).** Satu penulis massal: `AssetMover::moveMany()` (satu transaksi, tiap aset lewat `moveOne()` sebagai savepoint, `kind = massal`, satu `transfer_batch_id`; maksimal 100 aset per permintaan, BR-157, G-79). Penolakan per aset tidak menggagalkan aset lain (ST-P6); kegagalan proses (deadlock, batas tunggu kunci) membatalkan seluruh batch (G-125, G-126). Aset dikunci terurut `id` huruf kecil `SORT_STRING` -- aturan bagi SETIAP penulis banyak aset; baris `master_statuses` dibaca berkunci bersama di jalur berkunci sehingga G-106 DITUTUP untuk status (G-128). SCR-F03 = HALAMAN `movements/bulk` (`BulkTransferController`, rute `movements.bulk.create` GET dan `movements.bulk.store` POST, `asset.move`), bukan dialog (G-130); keranjang di klien (`useMoveCart`, sessionStorage per tenant + pengguna, G-129); Ruangan tujuan dan Alasan PER ASET (BR-136) dengan "Terapkan ke semua"; baris yang ditandai terhalang server (`blocked_reason`) tidak dikirim dan dihitung dilewati; hasil lewat flash `bulk_transfer_result` (jumlah berhasil / dilewati / ditolak, daftar ditolak beserta alasan). Tombol Pindahkan Massal di Daftar Aset (`can.move_bulk`), tombol Tambahkan ke Keranjang di kartu scan (G-50 lunas), filter Bentuk dan tombol Pemindahan Massal (n) di SCR-F01 (G-131). Penyimpangan ST-P6 yang diterima pemilik: tanpa progres per baris, unduh rincian ditunda ke Fase 10 (G-132). Dialog Konfirmasi Periode Audit (BR-142) tidak dirender (Fase 7). **Terlaksana:** `AssetMover::moveMany()`/`blockingReason($asset, $lockStatus)`, `BulkTransferResult`, `AssetTransferException::assetUnavailable()` (`asset_unavailable`), `StoreBulkTransferRequest`, `BulkTransferController`, `AssetTransferOptions::rooms(null)`, `can.move_bulk` di Daftar Aset, `kind` + `can.move` di SCR-F01, hook `use-move-cart` (dipanggil `clearAllMoveCarts()` di keempat tombol Keluar), `bulk-transfer-rows`/`bulk-transfer-result`, grup teks `movement_bulk` serta tambahan `asset_list`, `asset_scan.cart`, `movement_history`. Matriks tetap 57/180, tanpa migrasi, tanpa dependensi baru. **Bukti:** SQLite 1368 test (1326 lulus, 42 dilewati: 41 grup `mysql` + 1 `DashboardDataSourceResolutionTest::test_production_configuration_resolves_to_the_domain_provider`, skip disengaja ADR-0004), grup `mysql` 41/41 di `inventory_yakobus_test` (9 test baru M16 sampai M22, G-133; M19: 100 aset dalam 0,55 detik), vitest 384, PHPStan 0 galat, Pint, `npm run check`, `npm run types:check`, dan `npm run build` hijau, `migrate:fresh --seed` di `inventory_yakobus_test` menghasilkan 3 / 7 / 57 / 180. Utang baru: G-134 | SCR-F03, C01 (move_bulk), D01 (add_to_bulk_move), F01 (filter Bentuk) |
| 5.4a Peminjaman & Pengembalian: BACKEND | `[x]` | **Selesai 11 Oktober 2026 (issue #166).** SELURUH backend peminjaman dan pengembalian, tanpa layar (G-135). Tabel `asset_loans` (kolom DD-29 tanpa `is_overdue`, ditambah `returned_by` dan `updated_at`; G-136); UNIQUE kolom turunan `open_asset_id` (satu peminjaman terbuka per aset, ditegakkan database); `is_on_loan` masuk `GUARDED_COLUMNS` `Asset` dan hanya berubah di `Asset::unlocking()`. `AssetLoanRecorder` satu-satunya penulis pencatatan pinjam dan penyala `is_on_loan`; `AssetLoanReturner` satu-satunya penutup peminjaman dan pemati `is_on_loan` (G-137). Larangan pinjam = penanda `mengunci_transaksi` atau PO aktif, sudah dipinjam = konflik `already_on_loan` (409); pengembalian SELALU boleh (G-86). Keterlambatan tidak disimpan, dihitung saat dibaca (G-85). Jalur `UsageSource` Peminjam dengan `whereNull` (hanya peminjaman terbuka menahan buang; G-49 lunas untuk Peminjam, G-138). `AssetPolicy::recordLoan` (satu kapabilitas `asset.loan.record` untuk pinjam DAN kembali), rute `POST assets/{asset}/loans` (`assets.loans.store`) dan `POST assets/{asset}/loans/{loan}/return` (`assets.loans.return.store`, `scopeBindings`), tanpa rute ubah/hapus dan TANPA nama `loans.index` (menunggu 5.4b). `AssetLoanException` renderable (konflik 409/toast info, larangan dan isian 422). Matriks tetap 57/180. **Test MySQL M24-M31 masuk 5.4a** (G-139). **Bukti:** SQLite 1513 test (1456 lulus, 57 dilewati: 56 grup `mysql` + 1 `DashboardDataSourceResolutionTest` (skip ADR-0004)); grup `mysql` 56/56 hijau di `inventory_yakobus_test` (satu proses); klaim "tiga kali berturut-turut" untuk test baru berlaku untuk M24-M31 sebelum review akhir dan perlu diulang di server sepi/CI (G-140 butir 10); `migrate:fresh --seed` MySQL 3/7/57/180. **Utang/catatan:** G-140 | -- |
| 5.4b Layar Peminjaman & Pengembalian | `[x]` | **Selesai 11 Oktober 2026 (issue #168).** SEMUA layar peminjaman dan pengembalian, tanpa mengubah penulis data (`AssetLoanRecorder`, `AssetLoanReturner`, controller tulis, request, Policy tetap seperti 5.4a). SCR-F04 dan SCR-F06 diwujudkan sebagai DIALOG (`AssetLoanDialog`, `LoanReturnDialog`) dari `AssetLoanTrigger` di Detail Aset dan kartu scan; SCR-F05 = rute `loans.index` (`LoanController`, `LoanListQuery`, `movement.view`), hanya peminjaman terbuka dengan filter Terlambat; chip "Sedang Dipinjamkan" varian terlambat (`ConditionChip variant="overdue"`); filter kondisi `on_loan_overdue` di Daftar Aset; baris `type = loan` di SCR-F01; bagian Riwayat Peminjaman di tab Riwayat Pemindahan; menu Pemindahan beranak (Riwayat Pemindahan, Peminjaman Aktif). Seluruh butir rancangan layar di G-141 sampai G-151 semula berlabel "Default arsitek (belum dikonfirmasi pemilik)" kecuali G-135 (keputusan pemilik); **disetujui pemilik 12 Oktober 2026**. **Terlaksana:** `LoanState`, `LoanTiming` (satu-satunya rumus keterlambatan per baris) dan `AssetLoanBuilder::open()`/`overdue()` (satu-satunya rumus per kueri), `AssetLoanPayload`, `LoanListQuery`, `LoanController`, filter `condition=on_loan_overdue` (subkueri `whereIn`), union riwayat F01 (`MovementHistoryQuery`, `row_type`), menu beranak; komponen `AssetLoanTrigger`, `AssetLoanDialog`, `LoanReturnDialog`, `LoanDue`, `LoanTable`, `AssetLoanHistory`, halaman `loans/index`; `MovementRow` menjadi gabungan terdiskriminasi `TransferRow` | `LoanRow`; grup teks `asset_loan`, `loan_active`, tambahan `movement_history`, `asset_detail`, `condition_chip`; label kolom Peminjam di Master Peminjam menjadi "Peminjaman Berjalan" (G-138). Perbaikan review tengah: kolom `actual_return_date` ikut dimuat eager di Daftar Aset, komentar `can.return` setara `AssetPolicy::recordLoan`, test isolasi tenant subkueri filter terlambat (S-3), test teks keadaan macet tidak menyuruh mengembalikan (S-6). Matriks tetap 57/180, tanpa migrasi, tanpa dependensi baru. **Bukti:** SQLite 1585 test (1526 lulus, 59 dilewati: 58 grup `mysql` + 1 `DashboardDataSourceResolutionTest::test_production_configuration_resolves_to_the_domain_provider`, skip disengaja ADR-0004); grup `mysql` 58/58 hijau di `inventory_yakobus_test` (satu proses; termasuk `MovementHistoryUnionMySqlTest`, G-149); vitest 445 (54 berkas); PHPStan 0 galat; Pint, `npm run check`, `npm run types:check`, dan `npm run build` hijau; `migrate:fresh --seed` di `inventory_yakobus_test` menghasilkan 3 / 7 / 57 / 180. Layar tidak diverifikasi di peramban oleh agen (tidak ada sesi peramban): yang terbukti adalah vitest komponen/halaman dan test HTTP/Inertia, termasuk `component('loans/index')`. **Utang/catatan:** G-141 sampai G-151. Rencana awal: SEMUA layar (G-135): SCR-F04 (form pinjam), SCR-F05 (daftar peminjaman) dan SCR-F06 (form kembali); chip "Terlambat" dan "dipinjamkan" di kartu scan dan Daftar Aset, filter peminjaman, tipe `loan` di SCR-F01, dan dashboard peminjaman. Keterlambatan dihitung saat dibaca (hari ini WIB melewati rencana kembali, G-80, G-85). Tombol Kembalikan dibaca dari `openLoan`, BUKAN dari `is_on_loan` (G-140). Penamaan rute `loans.index` ditetapkan di sini (dasbor `DashboardController::DETAIL_ROUTES` memeriksa `Route::has`). Label kolom "Jml. Pemakaian" Peminjam (kini berarti peminjaman berjalan) ditinjau di sini (G-138). Notifikasi telat pinjam (BR-133, BR-158) tidak termasuk: menunggu kanal Fase 10 (10.8, pola C20) | SCR-F04, F05, F06 |
| 5.5-dok Keputusan Buku Antar Tenant | `[x]` | **Selesai 12 Oktober 2026 (issue #170).** Dokumen saja: tanpa kode, migrasi, atau test. Menulis [ADR-0012](adr/0012-hibah-antar-tenant-dan-buku-dua-sisi.md) (hibah = aset baru di tujuan; Buku tabel transaksi dua sisi), Klarifikasi di ADR-0001, menutup C30 dan mencatat C31 sampai C35 (`docs/CONTEXT_VALIDATION_CONFLICTS.md`), menjadikan G-88 sampai G-99 keputusan pemilik 12 Oktober 2026 dan menambah G-152 sampai G-166, serta menulis bentuk Buku (RENCANA 5.5a) di `database-schema.md` §5.6 dan `.mmd`. Pemecahan 5.5 menjadi 5.5a dan 5.5b (G-152) | -- |
| 5.5a Backend Buku Perpindahan Antar Tenant & Pinjam Antar Tenant | `[x]` | **Selesai 12 Oktober 2026 (issue #172; tahap 1 dan tahap 2).** C36 diputuskan pemilik 12 Okt 2026 ("setuju default"). Migrasi `borrowers.internal_tenant_id`, `inter_tenant_transfers`, `inter_tenant_transfer_steps`, `inter_tenant_transfer_counters`; model, enum, dan scope dua sisi `TransferLedgerSideScope`; `InterTenantTransferLedger` sebagai satu-satunya penulis Buku; sambungan ke `AssetLoanRecorder`/`AssetLoanReturner` (Peminjam Internal, G-158 sampai G-165); kolom Internal pada Peminjam; perintah backfill `transfers:backfill-inter-tenant-loans`; test SQLite dan MySQL M32 sampai M39. Tenant tujuan tidak membuka data aset (BR-145); tiap tenant hanya melihat sisinya sendiri (PRD-05 § Status Tertahan). **Risiko tinggi: review independen dua kali (tengah dan sebelum merge)** | -- |
| 5.5b Layar Buku Perpindahan Antar Tenant | `[x]` | **Selesai 12 Oktober 2026 (issue #176; tahap A backend, tahap B layar dan dokumen).** SCR-F11 = rute `transfer-ledger.index` (`TransferLedgerController`, `TransferLedgerListQuery`, `movement.view`); payload dibangun HANYA lewat `TransferLedgerRowPayload::forOrigin`/`forDestination` (daftar putih, G-159, G-168 butir 2; sisi tujuan tanpa `id`, ruangan asal, catatan, pelaku, tautan aset). Halaman `pages/transfer-ledger/index.tsx`, `LedgerTable`/`LedgerSteps` (baris = gabungan terdiskriminasi `OutgoingRow` | `IncomingRow`, kunci tujuan = `transfer_number`); penanda Tertahan dari `held_step` server; pita amber `WarningBanner` ke `?status=tertahan`. Penanda Peminjam Internal "Internal · {Kode}" lewat `InternalBorrowerTag` dan `BorrowerSummary` di SCR-F04 (opsi + panel penegas `bg-surface` beraria-live, G-163), F05, F01, panel peminjaman Detail Aset/kartu scan, Riwayat Peminjaman, dialog pengembalian; Master Peminjam (SCR-L11) mendapat isian tenant sasaran bagi pemegang `master.other.manage` (nilai terpasang selalu ada di pilihan). Pinjam ke Peminjam Internal bertenant sasaran nonaktif ditolak (G-168 butir 1); menu desktop "Buku Antar Tenant"; tautan header di F01 dan F05; tautan dashboard `transfer-ledger.index` (G-113). Teks `lang/id/ui.php` (`transfer_ledger.*`, `borrower_internal.*`, `asset_loan.internal_notice.*`). Blueprint SCR-F11/F04/F05/F01/L11 diselaraskan. **Utang:** laci menu ponsel hanya merender induk, jadi tautan header adalah satu-satunya akses ponsel (G-170); tidak diverifikasi di peramban. Butir G-169 dan G-170 berlabel default arsitek | SCR-F11, penanda di F04, F05, F01, L11 |
| 5.6 PR-1 (5.6a) Hibah Antar Tenant: sisi asal | `[x]` | **Selesai 13 Oktober 2026 (issue #178, PR-1; tahap A0 dokumen, A1 skema/enum/penjaga model, A2 penulis proses sisi asal, A3 backend HTTP, A4 layar React; review independen akhir dan merge oleh pemilik).** Terlaksana A4: halaman SCR-F08 (`assets/grants/create`, dari tombol Hibahkan di Detail Aset), SCR-F12 (`grants/show`, `grants/print`, blok unggah dan Batalkan hanya bagi yang berwenang dan selama Diajukan), chip kondisi Dalam Proses Hibah Antar Tenant (varian Tertahan) di Daftar Aset/Detail/kartu scan, filter kondisi `grant_in_process`, baris Hibah di SCR-F11 (sisi asal: blok BA; sisi tujuan: kunci putih saja), teks `grant_create.*`, `grant_document.*`, `transfer_ledger.grant.*`, dan Wayfinder. Penyimpangan sadar: F08 berupa halaman dari Detail Aset, bukan wizard empat langkah (sepola G-109). PR-2 (5.6b) belum dimulai. Rencana dua PR dengan empat review (G-171 butir 11): PR-1 = 5.6a sisi asal, PR-2 = 5.6b sisi tujuan dan kebijakan nilai. Keputusan pemilik 12 Okt 2026 dan rancangan: G-171 sampai G-173. Pengajuan hibah dan BA: SCR-F08 dan SCR-F12 (cetak BA tiga penandatangan, BR-154; unggah BA final oleh Admin dan Inventaris); status Dihibahkan lewat `AssetStatusChanger` dengan sumber baru `InterTenantGrant` (G-82); aset yang sedang dipinjam tidak boleh dihibahkan (G-76). Bentuk mengikuti keputusan C30 (G-88, ADR-0012); batal hibah boleh sebelum status Dihibahkan dipasang dan sesudahnya tidak (G-92), catatan batal berstatus akhir "Dibatalkan" dan kondisi Dalam Proses dilepas otomatis (G-168 butir 4); status dipasang saat BA final diunggah dan kondisi "Dalam Proses" berlaku sampai Selesai (G-93, G-168 butir 3); C33 dan C35 sudah Closed 12 Okt 2026 (tersisa sinkron PRD-02/UF-07/PRD-05 lewat catatan perubahan PRD, G-166). **Risiko tinggi: review independen dua kali** | SCR-F08, F12 |
| 5.6 PR-2 (5.6b) Hibah Antar Tenant: sisi tujuan | `[x]` | **Selesai 13 Oktober 2026 (issue #178, branch `feat/178-hibah-sisi-tujuan`; tahap B1-B3 backend, perbaikan review tengah, dan B4 layar + dokumen; review independen akhir dan merge oleh pemilik). Dengan ini checkpoint 5.6 (5.6a + 5.6b) `[x]` seluruhnya.** Terwujud di B4: layar SCR-F13 `grants/incoming` (tombol Terima, Lanjutkan Draft, keadaan kosong positif, panel penegas), blok baca-saja Data hibah + pratinjau nilai dari server di wizard SCR-C04 dan C09 (isian nilai/tanggal/umur/sumber dikunci dan tidak dikirim), penanda draft hibah di SCR-C02, sisi tujuan Hibah di SCR-F11 (tombol Terima, nomor aset baru tertaut), Edit Aset terkunci (sumber dan tanggal perolehan), nomor aset asal di Detail Aset, opsi filter Sumber perolehan. Default arsitek tahap ini: G-177 sampai G-182. Terima Hibah membuka Input Tunggal berisi data hibah (SCR-F13 menuju SCR-C04), menautkan nomor lama (`origin_asset_number`), nomor baru diterbitkan `AssetNumberIssuer` tenant tujuan, dan menutup catatan Buku (Terbit di Tujuan -> Selesai); migrasi `assets.acquisition_source` ENUM ke string(30) plus enum PHP `AcquisitionSource` (G-81). **Nilai aset hasil hibah (G-97, G-168 butir 5): sementara OPSI A (salin nilai perolehan, tanggal perolehan, dan umur ekonomis asli; umur sisa dihitung pada opsi B, rujukan rumus dan tanggal yang dipakai: lihat G-178; akuntansi DAN pajak), WAJIB lewat satu `GiftValuationResolver` + `GiftValuationPolicy` (env `GIFT_VALUATION_POLICY`, default `original_cost`) (nama = default arsitek) agar opsi B (`book_value`) dapat diaktifkan tanpa migrasi dan tanpa mengubah pemanggil; tidak memblokir lagi, konfirmasi akhir Bendahara tetap ditunggu.** **Risiko tinggi: review independen dua kali** | SCR-F13, C04 |
| 5.7 SCR-D02 & sisa utang Fase 5 | `[x]` | **Selesai 14 Oktober 2026 (issue #181; tahap backend G-183 dan tahap layar G-184; review independen akhir dan merge oleh pemilik).** Layar lapangan ruangan penuh menggantikan placeholder `qr.rooms.show` (keputusan pemilik G-98, G-99, G-183): `pages/qr/room.tsx` (header, bar aksi, karakteristik, daftar aset, arsip), `components/rooms/{move-here-panel,room-asset-list}.tsx`, tab Daftar Aset sungguhan di `locations/rooms/show.tsx`, tujuan terisi di SCR-F03 (`?to=`), Ruangan awal di wizard (`?location_id=`), kembali ke halaman setelah login. `rooms.assets_placeholder`, grup `qr_room_placeholder.*`, dan `pages/qr/room-placeholder.tsx` dihapus. Relasi `location()` `withTrashed()` pada karakteristik ruangan **tetap utang** karena Fase 5 tidak membuat rute buang Ruangan (G-64). **Sudah dimerge (PR #182).** `migrate:fresh --seed` dan grup `mysql` pada basis 5.7 TERVERIFIKASI di tahap 0 checkpoint 5.8a (14 Oktober 2026, G-186): 3 / 7 / 57 / 180 dan 89/89 lulus (satu proses, `inventory_yakobus_test`). **Belum diverifikasi:** perilaku di peramban sungguhan, CI | SCR-D02, E03 (tab) |
| 5.8a Integration Test Fase 5 -- SQLite | `[x]` | **Selesai 14 Oktober 2026 (issue #183, branch `test/183-integrasi-fase-5`; sudah dimerge, PR #184).** TANPA kode produksi: tidak ada perubahan di `app/`, `routes/`, `database/`, `lang/`, `resources/` (dibuktikan `git status`); temuan produksi dilaporkan, bukan diperbaiki. Pola 4.7a: login sungguhan -> SCR-A02 -> pintu HTTP, matriks seed sungguhan, `Carbon::setTestNow('2026-10-15 03:00:00')` (10:00 WIB), `gift_valuation_policy = original_cost`. **Terlaksana:** `tests/Feature/Integration/Fase5IntegrationTest.php` -- F5-T1 alur Inventaris SY (pindah -> koreksi -> koreksi ulang 409 -> massal dengan satu aset basi -> pinjam -> pindah/massal/hibah ditolak `on_loan` -> terlambat 2 hari -> kembali -> kembali ulang 409; di tiap langkah lokasi aset = tujuan riwayat terakhir dan riwayat lama adalah awalan riwayat baru), F5-T2 pinjam antar tenant (Buku dua sisi: 15 kunci baris asal, 10 kunci baris tujuan, penanda rahasia tampil di asal dan tidak bocor ke tujuan; scan nomor asing sama dengan nomor tak ada; tenant ketiga kosong), F5-T3 hibah penuh SY -> JP (Diajukan -> pindah -> BA final -> Dihibahkan -> Terima -> aset baru bernilai opsi A -> Selesai; isolasi dua sisi; Terima ulang 403), F5-T4 wewenang tujuh role (DataProvider; 19 pintu SY + 2 pintu JP, efek tulis nyata, `can` D02, menu Pemindahan), F5-T5 isolasi pintu tulis (data JP dibuktikan ada, tidak berubah), F5-T7 alur HTTP buang Peminjam/Alasan Pemindahan, F5-T8 matriks 57/180 dan kapabilitas pada rute, F5-T9 karakterisasi QR ruangan + wajib ganti kata sandi; `tests/Feature/Assets/AssetTransactionConditionsCallersTest.php` (F5-T6, pemanggil kontrak G-71 lewat tiruan berpenghitung panggilan); `UsageSourceCoverageTest` (F5-T7a: kunci asing Fase 5 ke master tepat empat); `RoomQrPageTest` T13b (F5-T10: jumlah query D02 dan E03 tidak tumbuh, termasuk baris arsip); trait `tests/Concerns/BuildsIntegrationFlow.php` (hanya dipakai `Fase5IntegrationTest`; `Fase4IntegrationTest` TIDAK direfaktor). Penjaga binding G-71 (GAGAL begitu `purchase_orders`/`stock_opname_periods` lahir) sudah ada sejak 5.1a (`AssetTransactionConditionsGuardTest`); 5.8a melengkapi pemanggilnya. Matriks tetap 57/180. **Bukti:** tahap 0 pada basis 5.7: `migrate:fresh --seed` MySQL `inventory_yakobus_test` 3 / 7 / 57 / 180 dan grup `mysql` 89/89 (satu proses); SQLite `--exclude-group=mysql --fail-on-warning` 2016 test (2015 lulus, 1 dilewati: `DashboardDataSourceResolutionTest`, ADR-0004); PHPStan 0 galat; Pint dan `npm run check` hijau; bukti merah lewat mutasi sementara per test (G-186). **Utang/catatan:** G-185, G-186 | -- |
| 5.8b Integration Test Fase 5 -- MySQL | `[x]` | **Selesai 14 Oktober 2026 (issue #185, branch `test/185-konkurensi-mysql-fase-5`; review independen akhir dan merge oleh pemilik).** TANPA kode produksi (hanya `tests/` dan `docs/`; temuan produksi dilaporkan, bukan diperbaiki; tidak ada bug produksi ditemukan). **Terlaksana:** K1 `waitUntilBlocked` hanya menghitung lock wait database uji (`RunsConcurrentWorker`); aksi `update_borrower` di `ConcurrencyActions`; M58 (penjaga kunci bersama baris Peminjam, DataProvider dua data set), M58c (observasi celah G-166 butir 6), M59 (observasi deadlock jalur cadangan penghitung pergantian tahun, G-166 butir 7), M60 ("M23 versi pinjam", G-140 butir 9) di `InterTenantLedgerConcurrencyTest` dan `AssetLoanConcurrencyTest`; M61 (pengikat rute `{grant}`, `{incoming}`, `{loan}` di MySQL dengan huruf berbeda) di `tests/Feature/Concurrency/TenantBindingMySqlTest.php`. **Bukti:** grup `mysql` penuh SATU proses 97/97 lulus (89 lama + 8 baru, 0 dilewati); SQLite 2016 test (2015 lulus, 1 dilewati); PHPStan 0 galat; Pint dan `npm run check` hijau; bukti merah lewat mutasi sementara, observasi tanpa mutasi, dan yang tidak diverifikasi (termasuk CI dan "tiga kali hijau" G-140 butir 10, menunggu dua Re-run pemilik): G-187. **Utang/catatan:** G-166 butir 6, 7, 9, G-140 butir 9, 10, dan §6 "Utang dari 5.8a/5.8b yang jatuh tempo di 5.9". Rencana awal: Pola 4.7b: grup `mysql`, `inventory_yakobus_test`, job CI `concurrency (MySQL)`. Skenario awal: (dua pemindah aset yang sama sudah di 5.1a sebagai M8, G-107; dua koreksi bersamaan, koreksi lawan pindah, UNIQUE sebagai penjaga terakhir, aset bertetangga, dan rollback migrasi sudah di 5.2 sebagai M11 sampai M15, G-124) pemindahan massal beririsan tanpa deadlock, dua pencatat pinjam aset yang sama (UNIQUE `open_asset_id`), dua pengembalian, dua penulis Buku (sudah di 5.5a), finalisasi Terima Hibah ganda, `migrate:fresh` bukti migrasi `acquisition_source`. Daftar final disusun saat checkpoint dikerjakan; klaim "bersamaan" hanya sah di sini (G-70). **Daftar ulang kandidat (disusun di 5.8a, G-185 butir 8, default arsitek):** sebagian skenario di atas SUDAH punya test MySQL bernomor dan tidak diulang: pindah/koreksi/massal (M8 sampai M23), pinjam/kembali (M24 sampai M31), dua penulis Buku (M32 sampai M39), hibah sisi asal (M40 sampai M49), Terima Hibah ganda dan migrasi `acquisition_source` (M50 sampai M57; G-107, G-124, G-133, G-139, G-165, G-175, G-181). Kandidat yang BELUM punya test: (1) G-166 butir 6 (S7): aturan `has_open_loans` di Master Peminjam dibaca tanpa kunci, berlomba dengan pencatatan pinjam bersamaan; (2) G-166 butir 7 (S9): pergantian tahun tengah malam WIB 31 Des, dua pencatat memakai jalur cadangan `prepare()` (INSERT IGNORE di dalam transaksi) dan dapat saling deadlock sekali; (3) G-166 butir 9: tenant sasaran Peminjam Internal dibaca TANPA kunci di `AssetLoanRecorder` (penonaktifan tenant bersamaan); (4) opsional: "M23 versi pinjam" dengan tiga proses sungguhan (G-139); (5) ulang klaim "tiga kali hijau berturut-turut" M24 sampai M31 di server sepi atau CI (G-140 butir 10); (6) tahap 0 seperti 5.8a: `migrate:fresh --seed` dan grup `mysql` penuh di basis checkpoint | -- |
| 5.8c Telaah SSR Inertia dan pembukti isolasi | `[x]` | **Selesai 15 Oktober 2026 (hasil: G-188; review independen akhir dan merge oleh pemilik).** **Issue #186; tingkat B; tanpa perubahan perilaku produksi selain konfigurasi.** **KEPUTUSAN PEMILIK 14 Okt 2026: pilihan SSR 1 (matikan SSR lewat env).** Cakupan: (1) SSR Inertia dimatikan eksplisit lewat env `INERTIA_SSR_ENABLED` (bawaan false; dicatat di `.env.example`; `config/inertia.php`); (2) test pembukti SQLite: S1 payload yang dikirim ke server SSR palsu sama dengan halaman permintaannya sendiri (dengan `forgetScopedInstances`); S3 berkas `hot` ada, bawaan konfigurasi mati, tidak ada panggilan SSR; S2 eksperimen tanpa reset hanya DICATAT (tidak menjadi test hijau); (3) komentar `TestCase` diperbarui (pengaman mematikan SSR di test dipertahankan); (4) komentar usang `routes/web.php` ±464-467 dirapikan (G-185 butir 9); (5) G-186 butir 2b ditutup dengan bukti. **Dugaan penyebab bocor HTML (G-186 butir 2b), dibuktikan oleh eksperimen 5.8c (G-188):** objek scoped `Inertia\Ssr\SsrState` menyimpan hasil render pertama dalam satu metode test (satu proses, beberapa permintaan tanpa reset kontainer), jadi permintaan berikutnya memakai HTML render pertama; bukan bug produksi (produksi memakai satu permintaan per siklus kontainer). Tulis hasilnya di test dan G-186 | -- |
| 5.9 Phase Gate Fase 5 | `[x]` | **TERTUTUP 21 Oktober 2026: Gate ditandatangani pemilik setelah uji asap peramban lulus (satu temuan bukan-penghalang, issue #194, §6 "Utang dari Gate Fase 5" butir 6); M4 Asset Operations Ready tercapai.** Bagian dokumen disiapkan 19 Oktober 2026 (issue #190, branch `docs/190-gate-fase-5`; tingkat A: bukti dan sign-off, perubahan hanya dokumen dan dua komentar usang). _(Teks sebelum penutupan: STATUS SIAP TANDA TANGAN, MENUNGGU UJI ASAP PEMILIK.)_ Pola 2.14/3.10/4.8: keempat butir Gate Fase 5 (§10) dikutip ke bukti nyata (tiga PASS, satu PASS DENGAN CATATAN (a) sampai (g)), verifikasi independen `arsitek-opus` dan sesi utama (angka di sign-off §10), rantai pemeriksaan di `main`. Keputusan pemilik 19 Oktober 2026: G-189. Uji asap peramban pemilik (daftar di `docs/handoff/2026-10-19-fase-6-kickoff.md` §2) dilakukan SEBELUM tanda tangan dan lulus 21 Oktober 2026; setelah itu hanya baris uji asap dan tanda status yang diganti ("Cara menutup Gate" di §10). Menutup M4 Asset Operations Ready | -- |

**Ringkasan teknis per checkpoint** (ukuran adalah perkiraan perencanaan, bukan janji):

| Checkpoint | Tabel / migrasi | Penulis tunggal | Kapabilitas | Test | Ukuran · Risiko | Bergantung pada |
| --- | --- | --- | --- | --- | --- | --- |
| 5.1a | `asset_transfers` | `AssetMover` | `asset.move` | SQLite: larangan G-72, kontrak G-71, hanya-tambah; MySQL (di 5.1a, G-107): M8 pemindah bersamaan, M9a/M9b status lawan pindah, M10 kunci bersama Ruangan | Sedang · Sedang | Fase 4 |
| 5.1b | -- | -- | `asset.move`, `movement.view` | SQLite + vitest untuk dialog dan tab | Sedang · Rendah | 5.1a |
| 5.2 | UNIQUE `cancels_transfer_id` | `AssetMover` | `asset.move` | SQLite: koreksi ganda ditolak, kesepakatan petunjuk F01 = penulis; MySQL (di 5.2, G-124): M11 dua koreksi bersamaan, M12a/M12b koreksi lawan pindah, M13/M13b UNIQUE sebagai penjaga terakhir, M14/M14c aset bertetangga, M15 rollback migrasi | Kecil-Sedang · Sedang | 5.1b, G-84 |
| 5.3 | -- (memakai `transfer_batch_id`) | `AssetMover` | `asset.move` | SQLite: penolakan per aset, batas 100, kesepakatan petunjuk F03 = penulis; MySQL (di 5.3, G-133): M16 batch beririsan urutan terbalik, M17 batch lawan pindah tunggal, M18a/M18b status lawan batch, M19 100 aset, M20 batas tunggu kunci, M21a/M21b status baru di tengah batch, M22 Admin edit status lawan batch, M23 siklus kunci bersama (pengamatan) | Sedang-Besar · Sedang | 5.1b |
| 5.4a | `asset_loans`, kolom generated `open_asset_id` | `AssetLoanRecorder`, `AssetLoanReturner` | `asset.loan.record` | SQLite: larangan, tanggal WIB, penjaga model/builder, HTTP 7 role; MySQL (di 5.4a, G-139): M24 dua pencatat, M25 dua pengembalian, M26a/b pinjam lawan pindah, M27a/b pinjam lawan ubah status, M28 Admin edit status lawan pencatat, M29/M29b/M29c UNIQUE sebagai penjaga terakhir dan UNIQUE kolom virtual bersama FK RESTRICT, M30a/b kembali lawan pinjam ulang, M31 rollback migrasi | Besar · Sedang | 5.1a, G-85 sampai G-87 |
| 5.4b | -- | -- | `asset.loan.record`, `movement.view` | Komponen React (vitest), lampiran HTTP layar | Sedang · Rendah | 5.4a |
| 5.5a | `inter_tenant_transfers`, `inter_tenant_transfer_steps`, `inter_tenant_transfer_counters`, `borrowers.internal_tenant_id` | `InterTenantTransferLedger` | `asset.loan.record` (pinjam); `movement.view` (F11, di 5.5b) | SQLite: isolasi dua sisi (tenant ketiga, tanpa tenant aktif, relasi ke aset sisi lain), langkah bersama, backfill; MySQL (di 5.5a, M32 sampai M39, G-165): dua penulis Buku, pinjam lawan kembali, penghitung nomor, UNIQUE sebagai penjaga terakhir | Besar · **Tinggi** | 5.4b, 5.5-dok |
| 5.5b | -- | -- | `movement.view` | Komponen React (vitest), lampiran HTTP layar | Sedang · Rendah | 5.5a |
| 5.6a | Kolom BA di Buku (G-94, dibuat di 5.6a) | `AssetStatusChanger` (sumber `InterTenantGrant`), `InterTenantTransferLedger` | `asset.grant.inter-tenant`, `asset.grant.sign`, `asset.grant.final.upload` | SQLite + MySQL (M40 sampai M49, sudah ada sejak 5.6a) | Besar · **Tinggi** | 5.5b |
| 5.6b | `assets.acquisition_source` ENUM -> string(30) | `AssetNumberIssuer` (tenant tujuan), `InterTenantTransferLedger` | `asset.manage` | SQLite + `migrate:fresh` + job CI `migrate · seed (MySQL)`; MySQL (M50 sampai M57, sudah ada sejak 5.6b) | Besar · **Tinggi** | 5.6a |
| 5.7 | -- (teks di `lang/id/ui.php`) | -- | `location.view`, `asset.move` | SQLite + vitest | Sedang · Rendah | 5.1b, G-98 |
| 5.8a | -- | -- | -- | SQLite | Sedang · Rendah | 5.1-5.7 |
| 5.8b | -- | -- | -- | MySQL (M58 sampai M61, tanpa kode produksi) | Sedang · Sedang | 5.8a |
| 5.8c | -- | -- | -- | SQLite | Kecil · Rendah | 5.8b |
| 5.9 | -- | -- | -- | seluruh rantai | Kecil · Rendah | 5.8c |

**Yang SENGAJA belum termasuk di Fase 5:** notifikasi telat pinjam dan email (BR-133, BR-158; Fase 10 bersama kanal notifikasi, pola C20); pemeriksaan sungguhan PO aktif (Fase 6) dan Periode Stock Opname berjalan (Fase 7) -- keduanya lewat kontrak G-71; `asset_disposals` dan BA Penghapusan (Fase 8; BA Hibah memakai tempat lain, keputusan G-94); dashboard sungguhan untuk peminjaman, Tertahan, dan antrian TTD BA (boleh dihubungkan ke data sungguhan, boleh ditunda, tidak memblokir; G-96, G-150); penyambungan `location_needs_verification` (C19, Fase 11).

**Keputusan baru, 9 Oktober 2026** (butir G lanjut dari G-68):

| No | Pertanyaan | Keputusan |
| -- | --- | --- |
| G-69 | Pemecahan Fase 5 dan urutan kerja (9 Okt 2026, checkpoint 5.0) | **DIPUTUSKAN pemilik.** Checkpoint 5.0 sampai 5.9 seperti tabel di atas: 5.1 dipecah backend (5.1a) dan layar (5.1b); 5.4 dipecah Peminjaman (5.4a) dan Pengembalian (5.4b); 5.6 dipecah sisi asal (5.6a) dan sisi tujuan (5.6b); 5.8 dipecah SQLite (5.8a) dan MySQL (5.8b). Urutan: 5.0 -> 5.1a -> 5.1b -> 5.2 -> 5.3 -> 5.4a -> 5.4b -> [C30 diputuskan] -> 5.5 -> 5.6a -> 5.6b -> 5.7 -> 5.8a -> 5.8b -> 5.9. Checkpoint berisiko tinggi (5.5, 5.6a, 5.6b) mendapat review independen `arsitek-opus` dua kali: di tengah dan sebelum merge. Masing-masing checkpoint punya issue, branch, dan PR sendiri. Relasi `location()` karakteristik ruangan `withTrashed()` tetap utang (G-64) karena Fase 5 tidak membuat rute buang Ruangan. **Koreksi atas handoff 8 Oktober 2026:** C30 diputuskan sebelum 5.5 (bukan sebelum 5.6), karena bentuk tabel Buku dibuat di 5.5 |
| G-70 | Pelajaran konkurensi Fase 4 berlaku sejak awal (9 Okt 2026) | **Bagian rencana A yang disetujui pemilik** (F-1/F-2/F-3, G-67). Setiap penulis Fase 5 mengikuti: (1) **urutan kunci baku** baris aset dahulu, lalu baris transaksi (pinjaman, Buku, pemindahan asal); finalisasi Terima Hibah: ~~draft -> Buku -> penghitung nomor~~ **[DIGANTIKAN 19 Okt 2026 oleh G-179 butir 2, keputusan pemilik (G-189 butir 3): Buku -> draft -> penghitung nomor; mutasi M52 membuktikan urutan lama deadlock 1213 karena buka draft dan buang draft mengunci Buku lebih dulu]**; (2) banyak aset dikunci terurut `id`; (3) baca ulang di baris yang sudah terkunci dan bandingkan dengan nilai "yang dilihat pengguna" (`expected_location_id` -> `stale_location`, pola `stale_period`/`stale_status`); (4) penjaga tepat-sekali ada di database (UNIQUE: `cancels_transfer_id`, `open_asset_id`), bukan hanya di aplikasi; (5) pengecualian domain bersifat renderable (409 untuk JSON, toast untuk Inertia) dan tidak dicatat sebagai galat (satu baris INFO lewat `report()` yang mengembalikan `true`, #156); (6) klaim "bersamaan" hanya sah bila dibuktikan di grup `mysql` (G-60, G-61); test SQLite membuktikan logika, bukan kunci _(Diperbarui 10 Okt 2026, 5.3: urutan kunci baku pemindahan dan koreksi dirinci ulang di G-128; setiap penulis banyak aset mengunci urut `id` huruf kecil dengan `SORT_STRING`, G-125.)_ |
| G-71 | Kontrak `AssetTransactionConditions` untuk BR-137 dan BR-142 (9 Okt 2026) | **DIPUTUSKAN pemilik.** Modul PO (Fase 6) dan Audit (Fase 7) belum ada, jadi `App\Support\Assets\AssetTransactionConditions` (namespace dikoreksi di G-102) menjawab dua pertanyaan -- "aset dalam PO aktif?" (BR-137) dan "Periode Stock Opname berjalan?" (BR-142) -- dengan jawaban "modul belum ada" (tidak melarang, tidak meminta konfirmasi). Kolom `during_audit_period` dan `stock_opname_period_id` di `asset_transfers` dibuat nullable tanpa kunci asing; kunci asing ditambah di Fase 7. Test penjaga yang GAGAL begitu tabel `purchase_orders` atau `stock_opname_periods` lahir sementara implementasi masih yang lama (pola G-64), supaya larangan tidak diam-diam tidak berlaku |
| G-72 | `AssetMover` penulis tunggal `assets.location_id` dan daftar larangan (9 Okt 2026) | **Bagian rencana A yang disetujui pemilik** (pelaksanaan G-21). `App\Support\Assets\AssetMover` satu-satunya yang memanggil `Asset::unlocking(['location_id'], ...)`; kunci baris aset, tulis baris `asset_transfers` hanya-tambah dalam transaksi yang sama (pola `AssetStatusChanger`); Divisi Pengelola dan nomor aset tidak berubah (BR-130, BR-140). Larangan (422 renderable, bukan 403; wewenang dan aturan bisnis dipisah, pola G-20): (1) status penanda `mengunci_transaksi` melarang pemindahan **walau bukan milik proses** (BR-138, BR-165) -- ini BEDA dari `MasterStatus::isOwnedByProcess()` yang hanya `is_system` dan `mengunci_transaksi`; status buatan Admin yang mengunci transaksi juga melarang; (2) aset sedang dipinjam (G-76); (3) tujuan bukan Ruangan aktif dan tidak dibuang di tenant yang sama (BR-139); (4) tujuan sama dengan lokasi sekarang; (5) tujuan ruangan placeholder (G-74); (6) kontrak PO/audit (G-71). Alasan wajib dari master (BR-141) |
| G-73 | Riwayat pemindahan tidak menahan buang master; peminjaman berjalan menahan (9 Okt 2026) | **DIPUTUSKAN pemilik**, sepola G-46. Kolom `asset_transfers.master_transfer_reason_id`, `from_location_id`, dan `to_location_id` masuk daftar pengecualian bernama beralasan di `UsageSourceCoverageTest` saat tabelnya lahir (5.1a); relasi riwayat memakai `withTrashed()`. Sebaliknya, **peminjaman yang MASIH BERJALAN menahan buang Peminjam** (peminjaman selesai tidak): `EloquentAssetUsageProvider::sources()` untuk `borrowers` diisi dengan syarat tambahan (peminjaman terbuka), melunasi G-49; jalurnya `onScreen: true` karena Peminjam master bertenant (G-65). Alasan Pemindahan (`master_transfer_reasons`) diisi sebagai nol eksplisit yang sah karena terpakai hanya oleh riwayat |
| G-74 | Ruangan placeholder "Tidak Diketahui" bukan tujuan (9 Okt 2026) | **DIPUTUSKAN pemilik.** Ruangan placeholder (DD-44) tidak menjadi pilihan tujuan pemindahan, dan penanda `location_needs_verification` tidak disentuh Fase 5; C19 (BR-159 lawan BR-19) tetap OPEN untuk Fase 11. **Diperbarui 19 Okt 2026 (G-189 butir 6):** ARAH C19 diputuskan pemilik, pilihan A (pelengkapan lokasi "Tidak Diketahui" lewat Pemindahan resmi dari ruangan placeholder ke ruangan yang benar; ini konsisten dengan G-74 karena placeholder tetap BUKAN tujuan); C19 tetap OPEN formal sampai catatan perubahan PRD-12/BR-159 dan perubahan `AssetMover` dikerjakan |
| G-75 | Status komponen Tipe B tidak memblokir (9 Okt 2026) | **DIPUTUSKAN pemilik.** `AssetMover`, `AssetLoanRecorder`, dan penulis hibah tidak memeriksa atau memblokir berdasarkan status komponen Tipe B; komponen tidak punya kolom lokasi dan ikut induk (BR-66, BR-149). C24 tetap OPEN sampai Fase 7 |
| G-76 | Aset dipinjam tidak boleh dipindah dan tidak boleh dihibahkan (9 Okt 2026) | **DIPUTUSKAN pemilik.** Aset dengan peminjaman terbuka (`is_on_loan`) ditolak oleh `AssetMover` dan oleh penulis hibah (5.6a). Hibah tetap boleh untuk aset berpenanda `mengunci_transaksi` (BR-165), kebalikan dari pemindahan (G-72 butir 1) |
| G-77 | Pemetaan layar ke kapabilitas, tanpa permission baru (9 Okt 2026) | **Bagian rencana A yang disetujui pemilik.** Matriks tetap 57/180. SCR-F01, F05, F11: `movement.view`. SCR-F02, F03, F09: `asset.move`. SCR-F04, F06: `asset.loan.record`. SCR-F08: `asset.grant.inter-tenant`. SCR-F12: baca `asset.grant.inter-tenant` atau `asset.grant.sign`, unggah `asset.grant.final.upload`. SCR-F13: `asset.manage`. Satu baris ditambahkan di PRD-10 (AC-08): layar Buku Perpindahan Antar Tenant (SCR-F11) di kolom "Layar yang dibukanya" baris `movement.view`, tanpa perubahan seed; `PermissionMatrixSeedTest` tidak berubah. Policy wajib memeriksa kapabilitasnya sendiri (ADR-0003, `Gate::after`) |
| G-78 | `asset_transfers.kind` dan `transfer_batch_id` (9 Okt 2026) | **Default -- berlaku bila tidak ada keberatan.** `kind` = `permanen` atau `massal`, dan `transfer_batch_id` mengelompokkan baris satu proses massal. Ini **menyimpang dari DD-28** (`transfer_type` permanen\|sementara): bentuk Sementara adalah Peminjaman dan hidup di `asset_loans` (BR-131, BR-132), bukan di tabel pemindahan. SCR-F01 menggabungkan tampilan pemindahan, peminjaman, dan Buku Perpindahan. `database-schema.md` §5.1 disamakan saat 5.1a dikerjakan |
| G-79 | Batas Pemindahan Massal (9 Okt 2026; diputuskan pemilik 10 Okt 2026) | **Keputusan pemilik (10 Okt 2026).** Maksimal 100 aset per proses. Sumber batas = G-79 ini, sepola BR-157 (BR-157 sendiri adalah batas Input Massal di PRD-03; PRD-05 tidak menyebut batas Pemindahan Massal) |
| G-80 | Tanggal peminjaman dan pengembalian (9 Okt 2026) | **Default -- berlaku bila tidak ada keberatan** (K-8). Tanggal kalender murni WIB, rentang 1 Januari 2000 sampai 31 Desember 2099 (pola G-32). Tanggal pinjam bawaan hari ini dan tidak di masa depan; rencana kembali tidak lebih awal dari tanggal pinjam; tanggal kembali tidak di masa depan dan tidak lebih awal dari tanggal pinjam; terlambat = hari ini (WIB) melewati rencana kembali. Format klien lewat `formatCalendarDate` dan `todayInWib` |
| G-81 | `assets.acquisition_source` (9 Okt 2026) | **Default -- berlaku bila tidak ada keberatan** (K-5). ENUM `pembelian\|donasi` (migrasi `2026_09_25_040002`) diubah menjadi string(30) dengan enum PHP `App\Enums\AcquisitionSource` (nilai baru `hibah_antar_tenant`), dikerjakan di 5.6b. Risiko `->change()` di SQLite wajib dibuktikan dengan `migrate:fresh` SQLite dan job CI `migrate · seed (MySQL)`. Daftar tetap yang mengikuti aturan, jadi enum PHP (keputusan 3.3a-G) |
| G-82 | Sumber perubahan status untuk hibah (9 Okt 2026) | **Default -- berlaku bila tidak ada keberatan** (K-6). Nilai baru `AssetStatusChangeSource::InterTenantGrant` dengan method publik khusus proses di `AssetStatusChanger` (bukan jalur `changeStatus` manual); status diambil dari kode bawaan `DIHIBAHKAN` (bukan nama); `source_id` = id catatan Buku. Dihibahkan adalah status milik proses (`isOwnedByProcess()`), jadi tidak dapat dipilih atau dilepas manual (G-20) |
| G-83 | Kalimat "tabel bersama" untuk Buku (9 Okt 2026) | **Default -- berlaku bila tidak ada keberatan** (K-2). Ikuti `docs/architecture/overview.md`: Buku Perpindahan adalah tabel **transaksi** yang sengaja tidak dipisah per tenant (baris 87), dan kalimat `database-schema.md` §5.6 yang menyebutnya kelas "Bersama" dirapikan saat 5.5. **Selisih yang perlu ditegaskan saat 5.5:** `overview.md` baris 93 menyatakan tabel data induk bersama hanya ditulis Admin, sedangkan Buku ditulis lewat tindakan pemindahan, peminjaman, dan hibah oleh pemegang `asset.*` (G-77), bukan hanya Admin. Dokumen tidak menyatakan eksplisit bahwa baris 93 tidak berlaku untuk Buku. **Ditegaskan 12 Okt 2026 (C32, ADR-0012 butir 6; dasarnya turunan ADR-0001 §Consequences dan butir persetujuan ADR yang dibaca dan disetujui pemilik 12 Okt 2026):** Buku adalah tabel transaksi dua sisi, pembatasan "hanya Admin" tidak berlaku; `overview.md` dan `database-schema.md` §5.6 sudah disamakan |
| G-84 | Aturan Koreksi Pemindahan (9 Okt 2026) | **Inti diputuskan pemilik (9 Okt 2026, sebelum 5.2); turunan dan default menunggu konfirmasi, rincian per butir di G-118.** Usulan semula (hanya pemindahan terakhir yang belum dibatalkan, lokasi kembali ke ruangan asal bila masih aktif) diterima dengan penambahan: pembatalan atas pembatalan dilarang, Ruangan asal placeholder ditolak, alasan dari Master Alasan Pemindahan. PRD-05 BR-143 hanya mengatakan "baris pembatalan"; ruang lingkupnya kini ditetapkan di G-118 |
| G-85 | `is_overdue` (9 Okt 2026; diputuskan 11 Okt 2026) | **DIPUTUSKAN pemilik (11 Oktober 2026).** `is_overdue` TIDAK disimpan: keterlambatan dihitung saat dibaca dari `planned_return_date` dan hari ini WIB (G-80), selama peminjaman terbuka. **Menyimpang dari DD-29** yang mendaftar `is_overdue` sebagai kolom; sepola `PieceCounter` (G-39) dan menghindari penanda basi atau penjadwal. Dicatat di `database-schema.md` §5.1 |
| G-86 | Larangan pinjam (9 Okt 2026; diputuskan 11 Okt 2026) | **DIPUTUSKAN pemilik (11 Oktober 2026).** Larangan pinjam = status berpenanda `mengunci_transaksi` (dibaca langsung dari baris status, termasuk status buatan Admin) ATAU aset dalam PO aktif (lewat G-71). Aset yang sedang dipinjam = konflik `already_on_loan` (409 JSON / toast info), bukan larangan 422. Pengembalian SELALU boleh: tanpa pemeriksaan status, PO, maupun keadaan Peminjam. **Larangan ketiga: Peminjam Internal dengan tenant sasaran nonaktif, lihat G-168 butir 1 (berlaku sejak 5.5b).** PRD-05 menyebut larangan hanya untuk pemindahan (BR-137, BR-138); untuk peminjaman dokumen diam, jadi aturan ini bersumber keputusan pemilik |
| G-87 | Isian peminjaman (9 Okt 2026; diputuskan 11 Okt 2026) | **DIPUTUSKAN pemilik (11 Oktober 2026).** Pinjam: `borrower_id`, `loan_date` (wajib), `planned_return_date` (wajib), `note` (opsional, maksimal 1000, dipangkas, kosong = null). Kembali: `actual_return_date` (wajib), `returned_by_name` (wajib, paling banyak 100 karakter, dipangkas), `return_condition_note` (opsional, maksimal 1000, dipangkas). Kolom tambahan `returned_by` dan `updated_at`, Peminjam "Internal -- Tenant X", tumpang-tindih tanggal, dan Periode Stock Opname: lihat daftar keputusan pemilik di G-135 dan G-140 (tidak diulang di sini) |
| G-88 | C30: hibah antar tenant (9 Okt 2026; diputuskan 12 Okt 2026) | **KEPUTUSAN PEMILIK (12 Okt 2026): opsi A.** Hibah = **aset baru di tenant tujuan** (nomor baru dari penomoran tenant tujuan, `origin_asset_number` tertaut); baris aset asal tidak pernah berganti `tenant_id` dan tetap sebagai arsip berstatus Dihibahkan. Opsi B (ubah `tenant_id` pada baris yang sama) ditolak. Dicatat di [ADR-0012](adr/0012-hibah-antar-tenant-dan-buku-dua-sisi.md) yang **menegaskan** ADR-0001 (bukan membuka ulang keputusan satu database) dan menggantikan satu butir Konsekuensinya. C30 Closed |
| G-89 | D-04: bentuk `inter_tenant_transfers` (9 Okt 2026; diputuskan 12 Okt 2026) | **KEPUTUSAN PEMILIK (12 Okt 2026).** Ruangan tetap **teks cuplikan saat kejadian** (`from_room_text`, `to_room_text`, DD-50 dan PRD-05) ditambah kolom id per sisi (`from_asset_id`, `to_asset_id`, `to_draft_id`) dan `item_description`; alasan teks berubah menjadi "jejak resmi yang tidak ikut berubah bila ruangan diganti nama atau dibuang". Anjuran D-04 (ganti teks jadi FK) ditolak. `to_draft_id` tanpa kunci asing (G-155). Dicatat di ADR-0012 butir 4; selisih dokumen ditutup di C30 |
| G-90 | Arti status "Tertahan" (9 Okt 2026; diputuskan 12 Okt 2026) | **KEPUTUSAN PEMILIK (12 Okt 2026).** Tertahan adalah tampilan **turunan**, bukan nilai status yang disimpan. Untuk Pinjam: Tertahan hanya bila Buku dan peminjaman tidak cocok (mis. Buku masih Berjalan padahal peminjaman sudah ditutup); **keterlambatan BUKAN Tertahan**. Rumus Hibah ditulis di 5.6a/5.6b. PRD-05 menyebutnya "status pemulihan" tanpa mendefinisikan kapan catatan menjadi Tertahan; ADR-0012 butir 7 |
| G-91 | Langkah Buku untuk pinjam (9 Okt 2026; diputuskan 12 Okt 2026) | **KEPUTUSAN PEMILIK (12 Okt 2026).** Diajukan dan Berjalan ditulis **bersama** saat peminjaman dicatat; Dikembalikan dan Selesai bersama saat pengembalian, dalam transaksi yang sama dengan peminjamannya. Jenis "Pengembalian Pinjam" (DD-50) tidak menjadi jenis tersendiri (G-154). ADR-0012 butir 8 |
| G-92 | Jalan batal hibah (9 Okt 2026; diputuskan 12 Okt 2026) | **KEPUTUSAN PEMILIK (12 Okt 2026).** Batal hibah boleh **sebelum** status Dihibahkan dipasang, dan **sesudahnya tidak**. **KEPUTUSAN PEMILIK 12 Okt 2026 (G-168 butir 4; menutup C35):** catatan Buku hibah yang dibatalkan mendapat status akhir **"Dibatalkan"** (string, tanpa migrasi); tetap terlihat di kedua tenant sebagai riwayat; kondisi "Dalam Proses Hibah Antar Tenant" dilepas otomatis; alasan dan pelaku wajib dicatat; batal hanya sebelum Dihibahkan terpasang |
| G-93 | Saat status Dihibahkan dipasang (9 Okt 2026; diputuskan 12 Okt 2026) | **KEPUTUSAN PEMILIK (12 Okt 2026).** Dipasang saat BA final diunggah (catatan Buku "Ditutup di Asal"), bukan saat pengajuan. **KEPUTUSAN PEMILIK 12 Okt 2026 (G-168 butir 3; menutup C33):** status Dihibahkan tetap dipasang saat BA final diunggah, dan kondisi "Dalam Proses Hibah Antar Tenant" berlaku **sampai Selesai** (bukan berhenti saat Dihibahkan terpasang): setelah BA final, aset asal berstatus Dihibahkan DAN masih berkondisi Dalam Proses sampai tujuan menerima (Terbit di Tujuan -> Selesai). PRD-02 §Kondisi (±baris 76) dan UI Blueprint UF-07 (±baris 713) hanya perlu disesuaikan pada WAKTU status Dihibahkan; utang sinkron dokumen di G-166 butir 2, isi PRD-02/Blueprint belum diubah |
| G-94 | Tempat BA Hibah (9 Okt 2026; diputuskan 12 Okt 2026) | **KEPUTUSAN PEMILIK (12 Okt 2026).** Kolom `ba_number`, `ba_status`, `document_path` di Buku, **dibuat di 5.6a** (bukan di 5.5a, G-165); `asset_disposals` tetap Fase 8 (BA Hibah Keluar, 8.3, berbeda dari hibah antar tenant) |
| G-95 | Komponen, Item Anak Tipe A, dan foto pada aset hasil hibah (9 Okt 2026; diputuskan 12 Okt 2026) | **KEPUTUSAN PEMILIK (12 Okt 2026).** Tidak disalin ke aset baru di tujuan (PRD-05: riwayat lama tetap di asal "tidak disalin"; BR-67 komponen); petugas tujuan melengkapi lewat Input Tunggal |
| G-96 | Dashboard peminjaman, Tertahan, dan antrian TTD BA (9 Okt 2026; diputuskan 12 Okt 2026) | **KEPUTUSAN PEMILIK (12 Okt 2026).** Blok dashboard peminjaman **boleh** dihubungkan ke data sungguhan; boleh ditunda; **tidak memblokir** checkpoint mana pun. _(Riwayat: G-150, 11 Okt 2026, blok peminjaman hanya TAUTAN ke `loans.index` dan isinya fixture, ADR-0004.)_ |
| G-97 | Nilai perolehan, tanggal perolehan, dan umur ekonomis aset hasil hibah (9 Okt 2026; sebagian diputuskan 12 Okt 2026) | **KEPUTUSAN PEMILIK (12 Okt 2026), dirinci 12 Okt 2026 (G-168 butir 5): DIPUTUSKAN SEMENTARA -- OPSI A, DAPAT DIGANTI KE OPSI B; konfirmasi akhir Bendahara dapat mengganti kebijakan tanpa kode baru.** Opsi A (berlaku sekarang): aset hasil hibah menyalin nilai perolehan asli, tanggal perolehan asli, dan umur ekonomis asli dari aset asal; umur sisa dihitung (**tanggal yang dipakai -- unggah BA final, Ditutup di Asal, atau tanggal terima -- tidak dijawab dokumen; ditentukan bersama pemilik/Bendahara di 5.6b**); berlaku untuk nilai buku akuntansi DAN pajak. **Default arsitek (belum dikonfirmasi pemilik):** nilai buku (akuntansi dan pajak) saat hibah disimpan sebagai catatan pembanding. Keputusan pemilik yang sah hanya: opsi A sementara (nilai perolehan, tanggal perolehan, umur ekonomis asli disalin) + dapat diganti ke B lewat satu kebijakan konfigurasi. Opsi B (dapat diaktifkan kemudian): nilai buku saat hibah menjadi nilai perolehan baru, tanggal perolehan = tanggal terima, umur ekonomis = sisa umur. **Persyaratan desain untuk 5.6b** (G-168 butir 5): satu kebijakan `GiftValuationPolicy` (enum `original_cost` \| `book_value`), satu kunci konfigurasi dibaca dari env `GIFT_VALUATION_POLICY` (default `original_cost`), dan satu kelas resolver tunggal `GiftValuationResolver` -- satu-satunya tempat menghitung nilai, tanggal, dan umur aset hibah; pemanggil tidak menulis rumus; beralih ke B = ubah konfigurasi saja, tanpa migrasi dan tanpa mengubah pemanggil ("tanpa kode baru" = kode pemanggil tidak berubah, BUKAN berlaku surut; lihat pertanyaan terbuka di G-168 butir 5). Nama kelas/kunci/berkas konfigurasi dan tempat penyimpanan catatan pembanding = **Default arsitek (belum dikonfirmasi pemilik)**, ditentukan di 5.6b. **TIDAK memblokir 5.6b lagi**, tetapi tetap tercatat sebagai konfirmasi yang ditunggu (rincian perlakuan akuntansi: Bendahara). Aturan uang: pelaksana tidak boleh mengarang rumus di luar `GiftValuationResolver`; `arsitek-opus` menilai bila ada opsi |
| G-98 | SCR-D02 penuh masuk Fase 5 (9 Okt 2026; diputuskan 12 Okt 2026) | **KEPUTUSAN PEMILIK (12 Okt 2026).** SCR-D02 penuh masuk Fase 5 (checkpoint 5.7) |
| G-99 | Arah tombol "Pindahkan Aset" di SCR-D02 (9 Okt 2026; diputuskan 12 Okt 2026) | **KEPUTUSAN PEMILIK (12 Okt 2026).** Ruangan ini menjadi **tujuan** pemindahan |
| G-100 | `AssetTransferException`: `render()` dan `report()` yang benar (9 Okt 2026, checkpoint 5.1a) | Pola #156 dipakai sejak awal: `report()` mencatat satu baris INFO lalu mengembalikan **`true`** (bukan `false`, yang justru meneruskan ke pencatatan galat), kecuali `reason` kosong (salah jalur kode) yang mengembalikan `false` supaya tetap tercatat sebagai galat. `render()`: `stale_location` = JSON 409 `{message, reason}` atau toast info + kembali ke Detail Aset (Inertia); larangan bisnis lain = galat validasi lewat handler (redirect kembali dengan galat, atau JSON 422) pada kolom `to_location_id`, `master_transfer_reason_id`, `audit_period_confirmed`, atau `asset`. Teks dari `validation.custom.asset_transfer.*`, kunci `ui.asset_transfer.flash.*` |
| G-101 | Kunci BERSAMA Ruangan tujuan dan Alasan (9 Okt 2026, 5.1a) | Urutan kunci baku `AssetMover`: aset (`lockForUpdate`) -> Ruangan tujuan (`sharedLock`) -> Alasan (`sharedLock`), supaya tujuan atau alasan tidak dinonaktifkan/dibuang di tengah pemindahan. Dibuktikan M10 (MySQL): tanpa `sharedLock` pada Ruangan, pemindahan tetap sukses ke Ruangan yang baru dinonaktifkan (test merah; anak tetap sempat tertahan oleh pemeriksaan kunci asing saat `INSERT`, tetapi hasilnya salah). Ini **bukan** utang G-66: G-66 (celah `isInUse()` lalu `discard()` di `DiscardMasterRecords`) tetap utang apa adanya dan tidak diperlebar _(Diperbarui 10 Okt 2026, 5.3: baris status aset disisipkan setelah aset, sebelum Ruangan tujuan, lihat G-128.)_ |
| G-102 | Kontrak G-71 berada di `App\Contracts\Assets` (9 Okt 2026, 5.1a) | **Klarifikasi nama atas G-71**, yang menulis `App\Support\Assets\AssetTransactionConditions`: antarmuka `AssetTransactionConditions` ada di `App\Contracts\Assets` (konvensi kontrak proyek: `Dashboard`, `Invoice`, `MasterData`, `Task`); implementasi sementara `App\Support\Assets\PendingModuleTransactionConditions` (selalu false/null), dipasang di `AppServiceProvider::register()`. `AssetTransactionConditionsGuardTest` memeriksa PER METHOD dan bergantung NAMA tabel (`purchase_orders`, `stock_opname_periods`): gagal bila tabel ada tetapi method masih sementara, dan gagal bila tabel belum ada tetapi sudah diganti. Batasnya: nama tabel lain tidak terjaring |
| G-103 | Definisi Ruangan placeholder (9 Okt 2026, 5.1a) | **DIPUTUSKAN pemilik.** Ruangan placeholder = Ruangan yang induknya Lokasi Utama berkode `99`, lewat `Location::isUnknownPlaceholderRoom()`. Ruangan biasa yang kebetulan berkode `99` di bawah Lokasi Utama lain BUKAN placeholder. Method lama `isUnknownPlaceholder()` (hanya melihat kode baris sendiri) tidak dipakai aturan ini |
| G-104 | Tanpa kolom `note` di `asset_transfers` (9 Okt 2026, 5.1a) | **DIPUTUSKAN pemilik.** Alasan pemindahan hanya dari master (BR-141); tidak ada catatan bebas. DD-28 tidak mendaftarkan kolom itu |
| G-105 | UNIQUE `cancels_transfer_id` dan FK periode (9 Okt 2026, 5.1a) | UNIQUE `cancels_transfer_id` (penjaga tepat-sekali koreksi, G-70) ditambahkan di 5.2, bukan di 5.1a; di 5.1a kolomnya sudah ada (nullable, kunci asing RESTRICT ke tabelnya sendiri). `stock_opname_period_id` tanpa kunci asing sampai tabel `stock_opname_periods` lahir di Fase 7 (G-71) |
| G-106 | Larangan dibaca dari penanda; sisa risiko praktis nol (9 Okt 2026, 5.1a) | `AssetMover` membaca `mengunci_transaksi` LANGSUNG, bukan `isOwnedByProcess()` (G-72 butir 1). **Dicatat sebagai sisa risiko praktis nol:** pemindahan membaca penanda status sekali dari nilai yang sudah commit, setara urutan sah "pindah dulu, penanda diubah kemudian"; baris status memang tidak dikunci. Hanya status buatan Admin yang penandanya bisa berubah (penanda status bawaan dikunci). Opsi menutup penuh: `sharedLock` pada baris `master_statuses` setelah aset dikunci (tidak menimbulkan siklus kunci) -- BELUM diterapkan, usulan menunggu keputusan pemilik **DITUTUP untuk status di 5.3 (10 Okt 2026, G-128):** opsi `sharedLock` pada baris `master_statuses` diterapkan di jalur berkunci dan dibuktikan M18a/M18b/M21a/M21b/M22; bagian yang tersisa hanyalah kueri `AssetTransactionConditions` kelak (Fase 6/7), yang harus pembacaan berkunci atau dibaca sekali sebelum loop. |
| G-107 | Test MySQL pemindahan masuk 5.1a (9 Okt 2026, 5.1a) | **DIPUTUSKAN pemilik.** `tests/Feature/Concurrency/AssetTransferConcurrencyTest.php` (grup `mysql`): M8 dua pemindah aset yang sama (tepat satu sukses, satu `stale_location`, satu baris), M9a status mengunci lalu pindah (ditolak `status_locked`), M9b pindah lalu ubah status (keduanya sukses, tanpa deadlock 1213), M10 bukti kunci bersama Ruangan tujuan. Pelajaran M2/M7 dipakai: tahan kunci pada baris yang dikunci PERTAMA oleh kode produksi, mulai anak satu per satu, tunggu tertahan, hitung baris di database. 5.8b tidak mengulang M8 |
| G-108 | Utang kecil dari 5.1a (9 Okt 2026) | Tetap utang: `RoomController` baris 59 (dan `LocationController`, `MainLocationController`) memakai `isUnknownPlaceholder()` lama untuk TAMPILAN `is_unknown_placeholder`; belum disamakan dengan `isUnknownPlaceholderRoom()` (aturan pemindahan). `RoomController` tidak diubah di 5.1a atas keputusan pemilik; ditinjau saat 5.7. **Sebagian lunas 14 Okt 2026 (5.7 backend, G-183 butir 6):** `RoomController::index` kini memakai `isUnknownPlaceholderRoom()`; `LocationController` dan `MainLocationController` (Lokasi Utama, bukan Ruangan) tetap memakai `isUnknownPlaceholder()` karena aturan pemindahan hanya berlaku untuk Ruangan |
| G-109 | Bentuk SCR-F02: dialog (9 Okt 2026, 5.1b) | **DIPUTUSKAN pemilik.** SCR-F02 diwujudkan sebagai DIALOG di Detail Aset dan kartu scan, bukan layar lima langkah (pilih aset, tujuan, alasan, pemeriksaan larangan, konfirmasi) seperti teks UI Blueprint. **Penyimpangan sadar:** aset dipilih lewat scan/Detail, bukan di dalam layar; pemeriksaan larangan dilakukan SEBELUM dialog terbuka (tombol nonaktif beralasan, S-01) dan diulang server saat simpan. Menu "Pemindahan" menuju SCR-F01 yang punya tombol Pindahkan Aset ke pemindai (`scan.index`). Setelah pindah (juga dari kartu scan) pengguna mendarat di Detail Aset (controller 5.1a tidak berubah). `expected_location_id` dibekukan saat dialog dibuka (`stale_location`, G-70) |
| G-110 | Bentuk payload SCR-F01 (9 Okt 2026, 5.1b) | `movements.index` mengirim baris `{id, type, kind, occurred_at, asset:{id,asset_number,name}, from_room, to_room, reason, actor, during_audit_period, is_cancellation}` dengan `type = transfer` (5.4 menambah `loan`, 5.5 `inter_tenant`, G-78), plus `has_any` (belum ada data vs hasil filter kosong, ST-P1), `filters` (`from`/`to`), `can.move_cta` (`asset.move` DAN `asset.scan-qr`) dan `can.view_asset`. Filter periode = rentang tanggal WIB (`from`/`to` Y-m-d, batas hari WIB diubah ke UTC), BUKAN Periode Stock Opname; nilai salah diabaikan. Urut `created_at` desc lalu `id` desc, 25 per halaman |
| G-111 | `AssetMover::blockingReason()` satu sumber larangan (9 Okt 2026, 5.1b) | Larangan pindah (`status_locked`, lalu `on_loan`, lalu `in_active_purchase_order`) hanya dibaca lewat `AssetMover::blockingReason(Asset): ?string`. `moveOne()` memanggilnya pada baris yang SUDAH terkunci (urutan tetap: `stale_location` -> larangan -> tujuan -> alasan -> periode audit); Detail Aset dan kartu scan memanggilnya TANPA kunci, hasilnya hanya petunjuk. Penanda `mengunci_transaksi` tetap dibaca langsung, bukan `isOwnedByProcess()` (G-72, G-106). Teks untuk layar: `AssetTransferException::messageFor()` = `validation.custom.asset_transfer.{reason}`, sama persis dengan pesan 422 |
| G-112 | `AssetTransferOptions` dan `AssetTransferPayload` (9 Okt 2026, 5.1b) | Pilihan dialog: Ruangan aktif, tidak dibuang, setenant, bukan placeholder (`isUnknownPlaceholderRoom()`, G-103), bukan lokasi aset sekarang; Alasan aktif dan tidak dibuang. Predikatnya SAMA dengan `AssetMover` (tidak lebih ketat; Lokasi Utama nonaktif tidak menyaring Ruangan), dibuktikan test kesepakatan. `AssetTransferPayload::for(User, Asset)` dipakai Detail Aset dan kartu scan: `location_id`, `can_move`, `move_blocked_reason` (hanya bila `can_move`), `transfer_options` (hanya bila `can_move` dan tidak terhalang) |
| G-113 | Tautan dashboard ke rute masa depan (9 Okt 2026, 5.1b) | **Default diterima pemilik.** `DashboardController::DETAIL_ROUTES`: `active_loans` -> `loans.index` dan `tertahan_banner` -> `transfer-ledger.index`, tetap tersembunyi lewat `Route::has()` sampai layarnya lahir (5.4 dan 5.5). Tanpa ini, lahirnya `movements.index` akan diam-diam menyambungkan keduanya ke Riwayat Pemindahan |
| G-114 | Nama grup kunci teks (9 Okt 2026, 5.1b) | `ui.asset_transfer.*` (dialog, sudah memuat `flash.*` dari 5.1a), `ui.movement_history.*` (SCR-F01 dan baris tab), `ui.asset_detail.movement_empty` dan `movement_empty_readonly` (dua varian keadaan kosong tab). `asset_detail.placeholder.movement_history` dibuang |
| G-115 | Tab Riwayat Pemindahan mengirim SEMUA baris (9 Okt 2026, 5.1b) | Berbeda dengan Riwayat Status (50 terbaru) dan penuntasan: pemindahan satu aset jarang banyak dan tabelnya hanya-tambah. Bila kelak satu aset punya ratusan baris, tambahkan batas seperti pola 4.5; belum ada dasar nyata |
| G-116 | `transfers` hanya bagi `movement.view` (9 Okt 2026, 5.1b) | Server mengirim `transfers: []` dan tidak menyertakan tab bagi yang tidak memegang `movement.view`, walau memegang `asset.view`. Role buatan tanpa `movement.view` diuji |
| G-117 | Ditunda dari 5.1b (9 Okt 2026) | Filter "bentuk" SCR-F01 -> 5.3 **LUNAS di 5.3 (issue #164, G-131)**; render `is_cancellation` -> 5.2 (koreksi) **LUNAS di 5.2**, render `during_audit_period` -> Fase 7; dialog konfirmasi periode audit (BR-142) -> Fase 7; tombol Pindahkan Massal -> 5.3 **LUNAS di 5.3 (issue #164)**; halaman ruangan `rooms.assets_placeholder` -> 5.7; tombol Koreksi per baris SCR-F01 dan SCR-F09 -> 5.2 **LUNAS di 5.2 (issue #162)**: aturan koreksi sudah diputuskan (G-84, G-118). Sisa utang bagian ini: render `during_audit_period` dan dialog konfirmasi periode audit di Fase 7 |
| G-118 | Aturan koreksi (G-84): keputusan pemilik dan turunannya (9-10 Okt 2026, 5.2) | **Keputusan pemilik (9-10 Oktober 2026):** (a) Hanya pemindahan TERBARU aset itu yang BUKAN baris pembatalan yang boleh dikoreksi. "Terbaru" memakai urutan `Asset::transfers()` (`created_at` desc, `id` desc) -- tidak ada urutan kedua. (b) Ruangan asal nonaktif atau dibuang -> `origin_unavailable`; Ruangan asal placeholder "Tidak Diketahui" -> `origin_placeholder` (keduanya 422, ditolak). (c) Alasan pembatalan dipilih dari Master Alasan Pemindahan dan disimpan di kolom `master_transfer_reason_id` yang sama. (d) Wewenang = `asset.move` (`AssetPolicy::move`). (e) Koreksi tunduk pada larangan pemindahan yang sama (`AssetMover::blockingReason()`: `status_locked`, `on_loan`, `in_active_purchase_order`). (g) Pembatalan atas pembatalan DILARANG (`cancellation_not_correctable`). Pemilik juga memutuskan SCR-F09 ditunda dari 5.1b ke 5.2. Butir (f) tidak ada dalam keputusan pemilik; tidak diisi. <br><br>**Turunan dari aturan yang sudah ada / default -- menunggu konfirmasi pemilik:** (h) periode audit seperti pemindahan (turunan BR-142): berjalan tanpa konfirmasi -> `audit_confirmation_required`; dengan konfirmasi baris pembatalan membawa `during_audit_period` dan `stock_opname_period_id` miliknya sendiri, penanda baris asal tidak disentuh (saat ini selalu kosong, dialog konfirmasi tidak dirender, G-71). (i) Divisi dan nomor aset tidak ditulis (turunan BR-140), komponen Tipe B tidak ditulis (turunan BR-149, G-75). Rincian (b) -- Ruangan asal dikunci BERSAMA, Lokasi Utama nonaktif tidak ikut menyaring (turunan G-112), `location_needs_verification` tidak disentuh (turunan G-74). Isi kolom baris pembatalan (`kind` disalin dari baris asal, `from` = lokasi aset sekarang, `to` = `from` baris asal, `transfer_batch_id` kosong) adalah turunan, bukan keputusan eksplisit. Default yang diterima: SCR-F09 berupa dialog dan tombol Koreksi hanya di SCR-F01 (G-119); pesan netral memakai panel penegas; tombol nonaktif disertai alasan; test MySQL dikerjakan di 5.2 (G-124) |
| G-119 | Bentuk layar SCR-F09 (9 Okt 2026, 5.2) | **Default diterima.** SCR-F09 = DIALOG `MovementCorrectionDialog` yang dibuka dari baris SCR-F01 (pola `AssetTransferDialog`, G-109); ringkasan baris dibekukan saat dibuka. Tombol Koreksi HANYA di SCR-F01 (FOUNDATION §8: tidak ada tombol di baris linimasa); tab Riwayat Pemindahan di Detail Aset hanya menampilkan penanda "Pembatalan"/"Dibatalkan" tanpa tombol. Baris yang bukan terbaru menampilkan tombol nonaktif beralasan (S-01, `aria-disabled` + alasan terlihat). Panel penegas memakai `bg-surface` (bukan amber); pesan larangan lama dipakai ulang. Penanda koreksi berupa teks (bukan hanya warna): label + rute dicoret |
| G-120 | Isi baris pembatalan (9 Okt 2026, 5.2) | `kind` = salin dari baris asal; `transfer_batch_id` kosong; `from_location_id` = lokasi aset sekarang (= `to` baris asal); `to_location_id` = `from` baris asal; `is_cancellation` = true; `cancels_transfer_id` = id baris asal; `created_by` = pengguna; `tenant_id` dari aset. `assets.updated_at` naik (form Edit yang terbuka menjadi basi, sama seperti pemindahan). Baris asal tidak pernah diubah (S-04) |
| G-121 | Perlakuan penolakan koreksi (9 Okt 2026, 5.2) | Kelompok konflik `{stale_location, transfer_not_latest, already_cancelled}`: JSON 409 `{message, reason}`; Inertia toast info (`stale_location` tetap ke Detail Aset; dua kunci baru kembali ke halaman asal, cadangan `movements.index`). Larangan lain 422: `reason_unavailable` -> kolom `master_transfer_reason_id`, `audit_confirmation_required` -> `audit_period_confirmed`, sisanya -> kolom `transfer`. `report()` pola G-100 (INFO, bukan galat). Teks: `validation.custom.asset_transfer.*` (lima kunci baru) dan `ui.movement_correction.flash.*` |
| G-122 | Aturan tunggal koreksi dan payload SCR-F01 (9 Okt 2026, 5.2) | `AssetMover::correctionBlockingReason(transfer, asset, latest)` satu sumber aturan; urutan: baris pembatalan, bukan terbaru (`already_cancelled` bila ada pembatalan atasnya, selain itu `transfer_not_latest`), lokasi aset bukan tujuan baris (penjaga), `blockingReason()`, Ruangan asal. Payload baris F01: `cancels {id, occurred_at}`, `cancelled_at`, `correction {blocked_reason}` -- `correction` null bagi pengguna tanpa `asset.move` (S-01, tidak dirender), baris pembatalan, atau baris yang sudah dibatalkan; "terbaru" dimuat sekali untuk semua baris (`asset.transfers` dibatasi satu baris per aset, urutan relasi yang sama), jadi jumlah kueri halaman tidak tumbuh per baris (dibuktikan test). Prop `correction_options` (alasan aktif setenant, predikat yang sama dengan `AssetTransferOptions`). Tab Detail Aset hanya mengirim `cancels` dan `cancelled_at`, tanpa `correction`. Test kesepakatan: `blocked_reason === null` jika dan hanya jika `cancelTransfer` berhasil |
| G-123 | Kunci koreksi dan bukti MySQL (9 Okt 2026, 5.2) | Urutan kunci: aset (eksklusif) -> baris pemindahan terbaru (eksklusif, lewat kunci utama) -> Ruangan asal (bersama) -> Alasan (bersama). **Penyimpangan sadar atas rencana awal** (`transfers()->lockForUpdate()->first()`): pembacaan rentang berkunci menahan kunci next-key pada indeks `(tenant_id, asset_id, created_at)` dan MENAHAN sisipan riwayat aset tetangga -- terbukti oleh kontrol M14c (anak benar-benar `LOCK WAIT` di INNODB_TRX). Maka "terbaru" dibaca tanpa kunci (kunci aset sudah menyerialkan semua penulis riwayat aset itu) lalu barisnya dikunci lewat kunci utama (hanya kunci rekaman). **Syarat tersembunyi:** keamanan pembacaan "terbaru" tanpa kunci dijamin karena kunci aset diambil PERTAMA dan snapshot REPEATABLE READ baru terbentuk setelahnya; maka `cancelTransfer()` TIDAK boleh dipanggil di dalam transaksi luar yang sudah melakukan pembacaan sebelum kunci aset (bila dilanggar, urutan T1 R1->R2, T2 R2->R3, T3 R3->R2 bisa lolos dari semua penjaga). Tidak ada penjaga `DB::transactionLevel()` karena merusak test `RefreshDatabase`; ini syarat pemanggil. M14 membuktikan kedelapan kombinasi aset bertetangga selesai tanpa menunggu penahan. UNIQUE `cancels_transfer_id` hanya lapis terakhir (M13: INSERT kedua tertahan lalu gagal 23000; M13b kontrol: bila yang pertama rollback, yang kedua berhasil). Rollback migrasi: MySQL galat 1553 terbukti terjadi bila UNIQUE dibuang langsung (indeks implisit kunci asing dibuang diam-diam saat UNIQUE dibuat); `down()` membuat indeks biasa lebih dulu, `up()` membuang sisanya, naik-turun berulang aman (M15 dan uji manual SQLite/MySQL) |
| G-124 | Test MySQL masuk 5.2 dan sisa risiko (9 Okt 2026, 5.2) | **Default diterima:** test MySQL koreksi dikerjakan di 5.2 (bukan menunggu 5.8b): `AssetTransferCancellationConcurrencyTest` M11, M12a, M12b, M13, M13b, M14 (8 kombinasi), M14c, M15. Sisa risiko yang diketahui: (1) `created_at` presisi detik (kolom `timestamp` tanpa pecahan); dua baris riwayat satu aset dalam detik yang sama dibedakan oleh `id` uuid7, yang urut waktu per milidetik, jadi urutan tetap benar selama dua penulisan satu aset tidak jatuh pada milidetik yang sama -- sangat tidak mungkin (keduanya diserialkan kunci aset dan memakan beberapa milidetik); bila terjadi, penolakannya aman (aturan 3: penjaga lokasi) dan UNIQUE menolak koreksi ganda; (2) petunjuk `correction.blocked_reason` di F01 bisa basi sampai halaman dimuat ulang -- penulis menilai ulang terhadap baris terkunci; (3) larangan per aset tidak di-memo karena `blockingReason()` tidak membuat kueri per baris (status dimuat sekali); bila `AssetTransactionConditions` kelak berbasis kueri (Fase 6/7), memo per aset perlu ditambahkan |
| G-125 | Semantik Pemindahan Massal (10 Okt 2026, 5.3) | **Rencana tahap A disetujui pemilik (sebelum 5.3).** `AssetMover::moveMany(items, user, auditPeriodConfirmed)` = satu transaksi untuk seluruh batch; tiap aset lewat `moveOne()` (`kind = massal`, satu `transfer_batch_id` uuid7, `null` bila tak ada yang pindah); `moveOne()` membuka transaksi bersarang yang menjadi savepoint, sehingga penolakan ber-alasan (`AssetTransferException` dengan `reason`) hanya membatalkan aset itu dan aset lain tetap diproses (ST-P6, S-03); pengecualian lain (kueri gagal, deadlock, batas tunggu kunci) TIDAK ditangkap dan membatalkan seluruh batch. Tujuan dan alasan per aset; id yang tak terlihat ditolak `asset_unavailable` (G-127); kunci aset terurut menurut id; urutan menulis riwayat = urutan id aset (bukan urut masukan pengguna); batas 100 item (`AssetMover::MAX_BULK_ASSETS`, G-79). **Rincian teknis: usulan/default arsitek** (pemilik pada 10 Okt 2026 hanya memutuskan: Q-1 ST-P6, Q-2 MySQL di 5.3, Q-3 baris terhalang tidak dikirim, Q-4 sampai Q-11 default diterima, P1 opsi B kunci bersama status, G-79 batas 100; butir-butir berikut bukan keputusan rinci satu per satu): lebih dari 100 item atau id ganda di penulis = `InvalidArgumentException` (FormRequest menolak 422 lebih dulu); **aturan bagi SETIAP penulis banyak aset di Fase 5+:** kunci aset terurut `id` huruf kecil dengan `ksort(..., SORT_STRING)`; urutan PHP yang sama di semua penulis aset mencegah deadlock ANTAR PENULIS ASET (bukan urutan indeks; bukan jaminan mutlak, lihat G-128 dan G-134 butir 9). Syarat pemanggil: jangan dipanggil di dalam transaksi luar yang sudah membaca sebelum kunci aset (snapshot REPEATABLE READ, lihat G-123) |
| G-126 | Bentuk permintaan, hasil, dan kegagalan proses (10 Okt 2026, 5.3) | `POST movements/bulk` (`movements.bulk.store`, `asset.move`) menerima `items[]` = `{asset_id, to_location_id, master_transfer_reason_id, expected_location_id}` (maksimal 100, uuid, tanpa ulangan, huruf kecil) dan `audit_period_confirmed` opsional (klien tidak mengirimnya sampai Fase 7). Form request hanya memeriksa bentuk; keberadaan aset, tenant, dan semua larangan bisnis ditegakkan `moveMany()` terhadap baris terkunci (tanpa aturan `exists` yang bisa basi atau membocorkan keberadaan aset). Hasil dikirim lewat `Inertia::flash('bulk_transfer_result')` = `{batch_id, moved[{asset_id, asset_number, name, to_room}], rejected[{asset_id, asset_number, name, reason, message}]}` ditambah toast; ±20 KB untuk 100 aset, aman dengan `SESSION_DRIVER=database` tetapi TIDAK dengan driver cookie (batas 4 KB). Kegagalan proses (deadlock atau batas tunggu kunci) = seluruh batch batal, tak ada yang berubah, toast galat, 303 kembali; satu baris WARNING di log. Pesan `items.max` dan `duplicate_asset` dipasang per request (pola `ChildItemRules::prohibitedMessages()`), bukan di blok `custom` global |
| G-127 | `asset_unavailable` (10 Okt 2026, 5.3) | Id yang tak terlihat di tenant aktif -- tidak ada ATAU milik tenant lain -- ditolak per aset dengan alasan `asset_unavailable` dan pesan yang identik (tidak ada petunjuk mana dari keduanya), dibaca tanpa kunci di luar transaksi, tak ada yang dikunci. Di `create`, id seperti itu masuk `unavailable_ids` (bukan `rows`) dan dibuang klien dari keranjang dengan panel penegas netral. Id bukan-UUID di query string diabaikan diam-diam (tidak dipantulkan ke layar dan tidak menggeser hitungan batas). **Sisa risiko:** aset yang terhapus atau pindah tenant di antara pembacaan awal dan kunci menghasilkan `ModelNotFoundException` (404) untuk SELURUH batch -- tinjau di 5.6a (hibah antar tenant memindahkan aset antar tenant); dicatat di G-134 |
| G-128 | Urutan kunci baku baru dan G-106 ditutup untuk status (10 Okt 2026, 5.3) | **Keputusan pemilik.** Di dalam batch, snapshot REPEATABLE READ terbentuk dari bacaan biasa pertama sesudah aset pertama dikunci, sehingga status yang dibuat atau diubah Admin sesudahnya tidak terlihat oleh bacaan biasa (terbukti M21a/M21b). Maka baris `master_statuses` aset dibaca dengan `sharedLock` di jalur berkunci (`blockingReason($asset, lockStatus: true)`, juga `correctionBlockingReason(..., lockStatus: true)`). **Urutan kunci baku (G-70) kini:** pemindahan = aset (eksklusif) -> status (bersama) -> Ruangan tujuan (bersama) -> Alasan (bersama); koreksi = aset -> pemindahan terbaru (eksklusif, lewat kunci utama) -> Ruangan asal (bersama) -> status (bersama) -> Alasan (bersama). Urutan terurut mencegah deadlock ANTAR PENULIS ASET (semua mengunci aset lebih dulu, terurut; `AssetStatusChanger` juga; M18b, M22). Ia TIDAK menjamin bebas siklus mutlak: kunci bersama pada status/Ruangan/Alasan yang diambil per aset dapat membentuk siklus bila dua batch beririsan berjalan bersamaan dengan edit Admin yang meminta kunci eksklusif pada baris status itu (antrean InnoDB: permintaan kunci bersama baru mengantre di belakang permintaan eksklusif yang menunggu). Akibatnya InnoDB mendeteksi siklus dan membatalkan satu korban (galat 1213) dan data tetap utuh. Terbukti nyata oleh M23: korbannya edit Admin (lihat G-134 butir 9). **Konsekuensi yang diterima:** Admin yang mengedit status (termasuk penanda `mengunci_transaksi`) menunggu batch selesai. **Catatan Fase 6/7:** kueri `AssetTransactionConditions` kelak harus pembacaan berkunci, atau dibaca sekali sebelum loop **Catatan siklus (M23, diperbaiki di 5.3):** kunci bersama status ini bersama dua batch beririsan dan edit Admin dapat membentuk siklus B1 -> B2 -> edit -> B1; korbannya edit Admin, kini ditangani terkendali (toast 'coba lagi' lewat `ConcurrencyFailure`, bukan 500), lihat G-134 butir 9. |
| G-129 | Keranjang Pemindahan Massal di klien (10 Okt 2026, 5.3) | **Keputusan pemilik.** Hanya daftar id aset, disimpan di `sessionStorage` kunci `inventaris.move-cart.v1:{tenantId}:{userId}` (per tab; TIDAK disinkronkan antar tab), nilai `{"v":1,"ids":[...]}`; saat dibaca divalidasi (array string berpola uuid huruf kecil, tanpa ulangan, dipotong 100). Satu-satunya jalur: hook `useMoveCart` (`add` mengembalikan `{added, alreadyIn, overflow}`, `remove`, `clear`, `has`, `persistent`); sinkron di tab yang sama lewat `useSyncExternalStore` dan event `inventaris:move-cart`; bila storage tidak dapat dipakai keranjang tetap jalan di memori (`persistent = false`) dan F03 memberi catatan. Dibuang (keputusan pemilik 10 Okt 2026): semua keranjang lewat `clearAllMoveCarts()` di keempat tombol Keluar (menu pengguna, drawer ponsel, pilih-tenant, profil) DAN saat ganti tenant berhasil (panel pengganti tenant `TenantSwitcherPanel` dan tombol Masuk di layar pilih tenant); `purgeForeignCarts` (kunci tenant/pengguna lain saat hook dipasang) tetap sebagai jaring pengaman. Keranjang hanya petunjuk -- server menilai ulang semua yang dikirim. Pilihan di Daftar Aset tetap per halaman; keranjang mengumpulkan lintas halaman. Tanpa lencana keranjang global dan tanpa anak menu baru. Menambah lewat scan memakai kartu D01 berulang (tombol Tambahkan ke Keranjang, G-50 lunas), bukan pemindai di dalam F03; tombol nonaktif beralasan bila aset terhalang (alasan = `move_blocked_reason`, satu sumber) |
| G-130 | Bentuk layar SCR-F03 (10 Okt 2026, 5.3) | **Keputusan pemilik.** SCR-F03 = HALAMAN `movements/bulk` (bukan dialog): `GET movements/bulk?ids[]=` memuat baris keranjang (`rows`, `unavailable_ids`, `truncated`, `options` Ruangan dan Alasan, `max_assets`, `can.scan`/`can.view_history`). Saat dibuka, bila keranjang memuat id yang belum dimuat server, halaman memanggil `router.get(..., {ids}, {replace, preserveState})` dengan skeleton sebanyak isi keranjang. Per baris: aset (nomor mono, nama, foto kecil), lokasi sekarang, Ruangan tujuan (lokasi sekarang disembunyikan dari pilihan baris itu; server tetap menolak `same_location`), Alasan, Keluarkan. Atas halaman: Ruangan tujuan untuk semua dan Alasan untuk semua dengan "Terapkan ke semua" (hanya ke baris tidak terhalang). Baris terhalang menurut server (`blocked_reason`, petunjuk tanpa kunci, S-01) tampil dengan pita amber "akan dilewati" (peringatan yang tidak memblokir), TIDAK dikirim, dihitung "dilewati"; server tetap menilai ulang semua yang diterima. Ringkasan "n akan dipindahkan, m dilewati"; Simpan terkunci sampai setiap baris tak terhalang punya tujuan dan alasan (atau dikeluarkan) dan ada minimal satu baris; `expected_location_id` = `location_id` yang tampil saat data dimuat. Panel hasil `bg-surface` (tanpa warna sukses): yang berhasil keluar dari keranjang, yang ditolak dan dilewati tetap; tautan ke SCR-F01 `?kind=massal` bila `movement.view`. Galat bentuk 422 tampil di kotak galat. Dialog Konfirmasi Periode Audit tidak dirender (Fase 7) |
| G-131 | Filter Bentuk SCR-F01 (10 Okt 2026, 5.3) | **Keputusan pemilik.** `MovementHistoryQuery::rules()` menerima `kind` (`AssetTransferKind`: permanen\|massal); nilai tak valid diabaikan (query string bukan formulir); `filters.kind` dipantulkan ke layar. Select "Bentuk" (Semua bentuk / Permanen / Massal) di formulir filter yang sudah ada; tombol header "Pemindahan Massal (n)" (n = isi keranjang) bagi pemegang `asset.move` (`can.move`). TIDAK ada filter, kolom, atau tautan per `transfer_batch_id`. Melunasi bagian filter bentuk dan tombol Pindahkan Massal di G-117 |
| G-132 | Penyimpangan ST-P6 yang diterima pemilik (10 Okt 2026, 5.3) | **Keputusan pemilik.** Pola ST-P6 (UI Blueprint) meminta progres jumlah baris selesai dan tombol unduh rincian. SCR-F03 menyimpang dengan sadar: (1) satu permintaan tanpa progres per baris -- saat memproses tombol terkunci dan tampil teks "Memproses n aset, jangan tutup halaman"; (2) tombol unduh rincian hasil ditunda ke Fase 10 (Ekspor), dicatat sebagai utang di G-134; panel hasil memuat rincian di layar. Keadaan Warning ST-P6 ("daftar baris yang akan dilewati sebelum proses jalan") dipenuhi pita per baris dan ringkasan sebelum simpan |
| G-133 | Test MySQL masuk 5.3 (10 Okt 2026) | **Keputusan pemilik:** test MySQL Pemindahan Massal dikerjakan di 5.3 (bukan menunggu 5.8b), `tests/Feature/Concurrency/BulkTransferConcurrencyTest.php`: M16 dua batch beririsan dengan urutan masukan berlawanan tidak deadlock (penahan mengunci aset tengah); M17 satu batch dan satu pemindahan tunggal atas aset yang sama = tepat satu pemenang; M18a perubahan ke status mengunci lebih dulu -> aset itu `status_locked` di batch; M18b batch lebih dulu lalu ubah status -> keduanya berhasil tanpa deadlock 1213; M19 100 aset dalam satu batch (0,55 detik, termasuk memulai proses anak), seratus baris satu `transfer_batch_id`; M20 batas tunggu kunci terlampaui -> seluruh batch gagal tanpa perubahan; M21a status baru mengunci di tengah batch -> hanya aset itu ditolak; M21b status baru tidak mengunci -> aset ikut pindah; M22 Admin mengubah penanda status yang dipakai batch -> menunggu tanpa deadlock; M23 (pengamatan) dua batch beririsan + edit status Admin -> siklus kunci bersama, korban edit Admin dengan 1213, data utuh (G-134 butir 9). Grup `mysql` kini 42 test |
| G-134 | Utang dari 5.3 (10 Okt 2026) | Tetap utang, bukan terlupa: (1) **unduh rincian hasil massal** -> Fase 10 (Ekspor), akibat G-132; (2) **lencana keranjang global** di App Shell -- opsional, ditolak pemilik untuk 5.3; (3) **sinkron keranjang antar tab** -- sessionStorage per tab; pindah ke `localStorage` bila perlu, dengan konsekuensi keamanan data bersama antar pengguna di satu peramban; (4) **aset terhapus atau pindah tenant di antara pembacaan awal dan kunci = 404 batch** (G-127) -- tinjau di 5.6a hibah antar tenant; (5) **Admin edit status menunggu batch** (G-128) -- konsekuensi sadar penutupan G-106; (6) keranjang dibuang saat ganti tenant dan Keluar (`clearAllMoveCarts`); `purgeForeignCarts` saat hook dipasang tetap jaring pengaman untuk jalur yang terlewat (mis. sesi berakhir tanpa Keluar; kunci memuat tenant dan pengguna, jadi tidak bocor); (7) SCR-F03 belum menawarkan "Kosongkan keranjang" -- Keluarkan per baris saja; (8) pesan alasan terhalang tampil dua kali di kartu scan (di tombol Pindahkan dan di tombol keranjang) -- disengaja agar masing-masing tombol punya `aria-describedby` sendiri; (9) **siklus kunci bersama (hasil M23) -- DIPERBAIKI di 5.3 atas keputusan pemilik**: dua batch beririsan terurut (B1 [A1,A2], B2 [A2,A3]) bersamaan dengan edit status Admin menghasilkan siklus B1 -> B2 -> edit -> B1; diamati tiga kali berturut-turut di MySQL 8, SELALU terbentuk dan korbannya edit Admin (galat 1213 pada `UPDATE master_statuses`), kedua batch selesai (B1 memindahkan A1 dan menolak A2 `stale_location`; B2 memindahkan A2 dan A3), data utuh. Identitas korban dipilih InnoDB menurut bobot transaksi, bukan janji aplikasi. Sebelum perbaikan `StatusController` tidak menangani `DeadlockException`/1213, jadi Admin yang jadi korban mendapat galat 500 dan edit tidak tersimpan. Kini `StatusController::store/update/destroy` (satu-satunya aksi tulis di controller itu) membungkus tulisan dengan `ConcurrencyFailure::attempt()` (`app/Support/Concurrency`, detektor yang sama dengan `BulkTransferController`): deadlock/batas tunggu kunci -> satu `Log::warning`, toast galat `ui.master_data.flash.concurrency_retry` ('coba lagi'), redirect 303 kembali, tanpa lempar ulang; `QueryException` non-konkurensi tetap dilempar (500). Edit dibatalkan seluruhnya oleh InnoDB (satu pernyataan, tanpa keadaan separuh jadi). M23 kini menegaskan tak ada pekerja yang mati dengan galat mentah (korban = `process_failure` terkendali, jalur sama dengan controller). **Utang/risiko serupa, TIDAK diubah:** controller master lain (Kategori, Sub-kategori, Ruangan, Jenis Barang, dst.) belum membungkus tulisannya, tetapi hanya master yang barisnya dibaca berkunci bersama oleh jalur batch (kini hanya `master_statuses`, G-128) yang dapat ikut siklus; bila kelak ada master lain yang dikunci bersama oleh penulis banyak aset, pasang `guardedWrite()` (trait `DiscardsMasterRows`) di controllernya; (10) `pages/assets/index.tsx` memakai toast sonner langsung (pola baru; halaman lain memakai flash server) -- seragamkan; (11) URL `movements/bulk?ids[]=` untuk 100 aset ±5 KB dan header `Referer` POST sesudahnya sebesar itu -- perhatikan batas 8 KB di reverse proxy/server web saat deploy |
| G-135 | Pemecahan ulang 5.4a dan 5.4b (11 Okt 2026) | **Keputusan pemilik.** 5.4a = SELURUH backend peminjaman dan pengembalian (skema, model, `AssetLoanRecorder`, `AssetLoanReturner`, Policy, rute, test SQLite dan MySQL), tanpa layar. 5.4b = SEMUA layar: SCR-F04, F05, F06, chip "Terlambat", filter, tipe `loan` di SCR-F01, dan dashboard peminjaman. Menggantikan pembagian awal G-69 (5.4a Peminjaman, 5.4b Pengembalian). **Daftar lengkap keputusan pemilik 11 Oktober 2026 untuk 5.4a (ditulis eksplisit, tanpa nomor pertanyaan sesi):** (a) pecah ulang: 5.4a backend, 5.4b layar (butir ini); (b) G-85: keterlambatan dihitung saat dibaca, tidak disimpan; (c) G-86: larangan pinjam = status `mengunci_transaksi` atau PO aktif, pengembalian selalu boleh; (d) G-87: isian pinjam dan kembali; (e) default yang diterima pemilik: test MySQL M24-M31 dikerjakan di 5.4a (G-139); kolom tambahan `returned_by` dan `updated_at`; Peminjam "Internal -- Tenant X" diperlakukan seperti Peminjam biasa sampai 5.5; tumpang-tindih tanggal pinjam mundur TIDAK diperiksa (dokumen tidak menjawab); Periode Stock Opname berjalan TIDAK diperiksa (masuk tinjau Fase 7). Semua yang tidak ada di daftar ini, termasuk butir G-136 sampai G-138 dan butir G-140 (3) sampai (11), adalah turunan atau rancangan implementasi |
| G-136 | Skema `asset_loans` dan `open_asset_id` (11 Okt 2026, 5.4a) | **Turunan dari keputusan G-85 dan G-87 (rancangan implementasi; berlaku bila tidak ada keberatan).** Migrasi `2026_10_11_010001`: kolom DD-29 TANPA `is_overdue` (G-85), ditambah `returned_by` dan `updated_at` (keputusan pemilik, daftar di G-135); `returned_by_name` string(100). `down()` menurunkan `assets.is_on_loan` lebih dulu sebelum `dropIfExists` (G-140 butir 5). `open_asset_id` = kolom turunan `virtualAs('case when actual_return_date is null then asset_id end')` dengan UNIQUE bernama `asset_loans_open_asset_id_unique`: NULL berulang diizinkan sehingga banyak baris tertutup per aset sah, dan peminjaman terbuka kedua ditolak database (G-70 butir 4). Kolom ini hanya-baca (tidak di `#[Fillable]`, tidak di pabrik; model menolak atribut itu sebelum sampai ke database). Indeks diberi nama eksplisit (`asset_loans_open_due_index`; nama otomatis 66 karakter melewati batas 64 MySQL). Seluruh kunci asing RESTRICT (ADR-0007 D-07). Penyimpangan DD-29: tanpa `is_overdue` (G-85) |
| G-137 | Aturan Recorder, Returner, dan urutan kunci (11 Okt 2026, 5.4a) | **Turunan dari G-86/G-87 dan G-70 (rancangan implementasi; berlaku bila tidak ada keberatan).** Satu transaksi tanpa retry. `AssetLoanRecorder::record()`: tanggal diperiksa SEBELUM mengunci (bentuk ketat, rentang 2000-2099, pinjam tidak melewati hari ini WIB, rencana tidak sebelum pinjam); lalu urutan kunci baku **aset (eksklusif) -> baris status aset (bersama) -> Peminjam (bersama)**; larangan berurutan `already_on_loan` -> `status_locked` -> `in_active_purchase_order` lewat `blockingReason()` (satu sumber aturan, dipakai juga 5.4b tanpa kunci); Peminjam harus aktif, belum dibuang, dan di tenant aset (satu pesan untuk semua penyebab, ADR-0001); INSERT; UNIQUE sebagai lapis terakhir (dipetakan ke `already_on_loan`, pelanggaran unik lain dilempar ulang; dikenali dari `asset_loans.asset_loans_open_asset_id_unique` MySQL atau `asset_loans.open_asset_id` SQLite); lalu `is_on_loan` dinyalakan di `Asset::unlocking()` dan `assets.updated_at` naik (form Edit yang terbuka menjadi basi, sama seperti pemindahan). `AssetLoanReturner::returnLoan()`: urutan kunci **aset (eksklusif) -> baris peminjaman (eksklusif, kunci utama)**; `already_returned` bila sudah ditutup; tanggal kembali tidak melewati hari ini WIB dan tidak sebelum tanggal pinjam; kolom pengembalian diisi SEKALI di `AssetLoan::unlocking()`; `is_on_loan` dimatikan. Status, lokasi (BR-132), Divisi, nomor aset, dan komponen Tipe B tidak disentuh (G-75). Konflik (`already_on_loan`, `already_returned`) = 409 JSON / toast info; sisanya 422 pada kolom terkait; semuanya dicatat INFO, bukan ERROR |
| G-138 | `UsageSource` `whereNull` dan G-49 lunas untuk Peminjam (11 Okt 2026, 5.4a) | **Pelaksanaan G-73 (rancangan implementasi).** `UsageSource::direct()` menerima `whereNull` (kolom yang harus kosong); jalur Peminjam = `AssetLoan.borrower_id` dengan `actual_return_date` kosong, sehingga hanya peminjaman berjalan menahan buang dan menambah angka layar. **G-49 LUNAS untuk Peminjam.** Konsekuensi tampilan: angka "Jml. Pemakaian" Peminjam kini berarti peminjaman yang sedang berjalan; label kolom ditinjau di 5.4b. Jalur Jenis Pekerjaan tetap nol eksplisit sampai Fase 6 |
| G-139 | Test MySQL masuk 5.4a (11 Okt 2026) | **Keputusan pemilik:** test konkurensi peminjaman dikerjakan di 5.4a (bukan menunggu 5.8b), `tests/Feature/Concurrency/AssetLoanConcurrencyTest.php` (grup `mysql`), aksi baru `record_loan`, `return_loan`, `insert_open_loan_raw` di `ConcurrencyActions`. M24 dua pencatat -> satu berhasil, satu `already_on_loan`, tepat satu baris terbuka; M25 dua pengembalian -> satu `already_returned`, nilai pertama tersimpan; M26a/M26b pinjam lawan pindah dua arah (pinjam dulu -> pindah `on_loan`; pindah dulu -> keduanya berhasil); M27a/M27b pinjam lawan ubah status ke status mengunci dua arah tanpa 1213; M28 Admin mengubah penanda status yang dikunci bersama pencatat -> menunggu tanpa deadlock; M29/M29b UNIQUE sebagai penjaga terakhir (INSERT mentah melewati kunci aset: tertahan lalu 23000 dengan nama indeks; kontrol rollback -> berhasil); M29c bukti di MySQL bahwa UNIQUE pada kolom turunan VIRTUAL bersama FK RESTRICT pada `asset_id` berlaku (kolom VIRTUAL, indeks unik, banyak baris tertutup sah, terbuka kedua 23000, aset dengan riwayat tidak dapat dihapus, galatnya menyebut `asset_loans`; bukti utama RESTRICT tetap kueri `REFERENTIAL_CONSTRAINTS`); M29d UNIQUE end-to-end lewat pencatat (penanda `is_on_loan` dipalsukan mati -> 23000 dipetakan ke `already_on_loan`); M30a/M30b kembali lawan pinjam ulang; M31 rollback migrasi (penanda diturunkan, ASET YANG SAMA dipakai ulang) lalu naik lagi dua kali |
| G-140 | Utang dan catatan dari 5.4a (11 Okt 2026) | Tetap utang atau catatan, bukan terlupa: (1) **Internal -- Tenant X** diperlakukan seperti Peminjam biasa sampai 5.5 (keputusan pemilik); (2) **tumpang-tindih tanggal pinjam mundur dan periode Stock Opname berjalan TIDAK diperiksa** (keputusan pemilik; dokumen tidak menjawab); (3) **celah G-66** (cek-lalu-buang): Peminjam yang dibuang setelah dikunci bersama tetap berlomba dengan `isInUse` lalu `discard`, tidak diperlebar; (4) **`AssetLoanBuilder::update`** mengecualikan update yang dijalankan simpan instans model (`performingUpdate`), dan sejak review tengah setiap kolom selain `updated_at` juga harus sedang dibuka `unlocking()`. Update massal kolom pengembalian di dalam closure `unlocking()` justru DITOLAK (penanda `performingUpdate` mati di luar simpan instans; dibuktikan `test_a_bulk_update_stays_rejected_even_inside_unlocking`). **Celah yang sebenarnya:** listener atau observer `updating`/`updated` milik `AssetLoan` yang berjalan selagi `save()` berada di dalam `unlocking()` (penanda menyala sejak SEBELUM `parent::performUpdate()`, jadi juga selama event `updating`); dari listener seperti itu `update([])` atau `update` yang hanya berisi `updated_at` lolos dan menyentuh `updated_at` SEMUA baris, karena pemeriksaan kolom melewati `updated_at`. Ditutup lewat review (tidak ada listener atau observer seperti itu); (5) **keadaan macet** `is_on_loan = true` tanpa baris terbuka (mis. baris dihapus lewat `DB::table()`) tidak punya jalan pemulihan di aplikasi, karena tidak ada jalur resmi yang menurunkan penanda tanpa Returner; tombol Kembalikan di 5.4b dibaca dari `openLoan`, bukan `is_on_loan`. **Rollback migrasi tidak lagi menimbulkan keadaan macet:** `down()` menjalankan `DB::table('assets')->update(['is_on_loan' => false])` sebelum `dropIfExists`; M31 membuktikannya dengan aset yang sama dan memakai ulang aset itu sesudah naik; (6) `insert()`/`insertOrIgnore()` builder melewati event `creating` (pemeriksaan tenant), ditutup lewat review seperti `saveQuietly`; (7) **bukti kolom VIRTUAL + UNIQUE + FK RESTRICT hanya pada MySQL 8.0 lokal**; MySQL 8.4 dibuktikan oleh job CI `concurrency (MySQL)` di PR; (8) pembagian label, satu label per butir: **keputusan pemilik** = G-85, G-86, G-87, G-135, G-139 dan butir (1), (2) di atas, dengan daftar eksplisit di G-135; **turunan atau rancangan implementasi** (berlaku bila tidak ada keberatan) = G-136, G-137, G-138 dan butir (3) sampai (11). Label lama "default Q5-Q9 diterima pemilik" DICABUT karena nomor Q hanya ada di pertanyaan sesi dan tidak dapat ditelusuri dari dokumen; (9) **siklus kunci pola M23 versi pinjam (sepola G-134 butir 9):** Pemindahan Massal B1 memegang aset A1 dan kunci bersama status S sambil menunggu A2; pencatat pinjam R memegang A2 dan meminta kunci bersama S yang antre di belakang permintaan eksklusif edit status Admin; Admin menunggu kunci bersama B1 -> siklus. Korban dipilih InnoDB (bukan janji aplikasi); data utuh. Bila korbannya R, `AssetLoanController::store` dan `AssetLoanReturnController::store` kini membungkus penulisan dengan `ConcurrencyFailure::attempt()`: satu `Log::warning`, toast galat `ui.asset_loan.flash.concurrency_retry` ("coba lagi"), redirect 303, tanpa lempar ulang; `QueryException` non-konkurensi tetap dilempar (500). Dibuktikan di SQLite lewat deadlock yang dipaksa (listener model) di `AssetLoanHttpTest`. **Utang rendah:** `BorrowerController` TIDAK memakai `guardedWrite()` -- tidak ada siklus karena hanya kunci eksklusif pada baris `borrowers`, risiko rendah. **Test pengamatan "M23 versi pinjam" (tiga proses sungguhan) DIKERJAKAN di 5.8b sebagai M60 (14 Okt 2026, DEFAULT ARSITEK, belum dikonfirmasi pemilik):** siklus terbentuk, tepat satu korban (teramati selalu edit Admin E), data utuh; bila korbannya R, `ok=false` dengan `40001` (G-187); (10) **`waitUntilBlocked` menghitung `LOCK WAIT` di SELURUH server MySQL**: agen atau proses lain di server yang sama dapat memenuhi hitungan sehingga penahan salah dinilai; klaim "tiga kali hijau berturut-turut" perlu diulang di server sepi atau CI; **5.8b (14 Okt 2026): `waitUntilBlocked` kini hanya menghitung `LOCK WAIT` dari sesi database uji (K1, G-187); klaim tiga kali hijau berturut-turut di CI: TERPENUHI (15 Oktober 2026; PR #187: run asli dan dua run ulang, attempt 1 sampai 3 semua success untuk tiga job);** (11) **asumsi yang tidak boleh dilanggar:** jangan pernah mengganti kunci asing `asset_id` ke CASCADE atau SET NULL -- UNIQUE pada kolom VIRTUAL `open_asset_id` dan jaminan "satu peminjaman terbuka per aset" bergantung pada RESTRICT (M29c); (12) **peminjaman terbuka yang dicatat sebelum 5.5 tidak punya baris Buku Perpindahan (BR-175)**: 5.4a tidak menulis Buku; 5.5 harus memutuskan apakah peminjaman terbuka yang sudah ada diisi mundur (backfill) atau tidak. **DIPUTUSKAN pemilik (12 Okt 2026): diisi mundur**, sehingga riwayatnya utuh; dijalankan lewat perintah artisan `transfers:backfill-inter-tenant-loans` di 5.5a (G-162, ADR-0012 butir 9) |
| G-141 | SCR-F04 dan SCR-F06 berupa dialog; mendarat di Detail Aset (11 Okt 2026, 5.4b) | **Disetujui pemilik 12 Okt 2026** (sebelumnya: default arsitek, belum dikonfirmasi; berlaku juga untuk G-142 sampai G-151). Satu-satunya keputusan pemilik di 5.4b semula adalah G-135 (semua layar masuk 5.4b); bentuk layarnya berikut. Pinjamkan (SCR-F04) dan Catat Pengembalian (SCR-F06) berupa DIALOG yang dibuka `AssetLoanTrigger` di Detail Aset dan kartu scan SCR-D01, bukan halaman penuh -- penyimpangan sadar atas Blueprint (langkah pilih aset diganti konteks aset yang sedang dibuka), sepola G-109 (pemindahan) dan G-119 (koreksi). Setelah simpan pengguna mendarat di Detail Aset (redirect `assets.show` yang sudah ada sejak 5.4a), termasuk saat pengembalian dilakukan dari Daftar Peminjaman Aktif. Nomor aset dan ringkasan peminjaman DIBEKUKAN saat dialog dibuka; `loan.id` yang dikirim adalah yang dibekukan itu |
| G-142 | SCR-F05 hanya peminjaman terbuka dan filter Terlambat (11 Okt 2026, 5.4b) | **Disetujui pemilik 12 Okt 2026.** Daftar Peminjaman Aktif (`loans.index`, `movement.view`) hanya memuat peminjaman TERBUKA; yang sudah dikembalikan hanya ada di Riwayat Peminjaman (Detail Aset) dan SCR-F01. Satu-satunya filter: keadaan "Terlambat" (`state=overdue`). Urutan: rencana kembali terlama lebih dulu (menaruh yang terlambat di depan), lalu tanggal pinjam, lalu id; 25 per halaman. Dua keadaan kosong ST-P1 (tidak ada peminjaman aktif; hasil filter kosong dengan Atur Ulang). Telepon dan alamat Peminjam tidak pernah dikirim di layar mana pun selain layar master SCR-L11 |
| G-143 | Catat Pengembalian juga di Detail Aset dan kartu scan; tombol dibaca dari `current_loan` (11 Okt 2026, 5.4b) | **Disetujui pemilik 12 Okt 2026.** Selain di SCR-F05, Catat Pengembalian ada di panel peminjaman berjalan Detail Aset dan kartu scan (G-140 butir 5: dibaca dari `openLoan`, BUKAN `is_on_loan`). Tombol Pinjamkan TIDAK dirender bila `current_loan` ada. Kapabilitas satu: `asset.loan.record` untuk pinjam dan kembali (G-137), jadi `can.lend` dan `can.return_loan` selalu sama |
| G-144 | Riwayat Peminjaman = bagian di tab Riwayat Pemindahan; siapa melihat peminjaman terbuka (11 Okt 2026, 5.4b) | **Disetujui pemilik 12 Okt 2026.** Bukan tab baru (daftar tab Blueprint SCR-C03 tidak berubah): bagian "Riwayat Peminjaman" di bawah linimasa pemindahan, SEMUA peminjaman aset itu (terbaru di atas), hanya bagi pemegang `movement.view` (G-116). `current_loan` dikirim bagi pemegang `movement.view` ATAU `asset.loan.record` (pemegang tombol harus melihat peminjaman yang akan ditutupnya); selain itu null |
| G-145 | Chip varian terlambat dan pita amber F05 (11 Okt 2026, 5.4b) | **Disetujui pemilik 12 Okt 2026.** Chip "Sedang Dipinjamkan" yang terlambat memakai kelas FOUNDATION §5 "Chip kondisi -- varian" (`border-accent-700 text-accent-700`, garis 1,5px; BUKAN amber, BUKAN destructive), ikon `ClockAlert` (beda dari induk `HandHelping` dan dari `DueMarker` `TriangleAlert`); label tampil tetap "Sedang Dipinjamkan", ditambah teks tersembunyi "terlambat dikembalikan" untuk pembaca layar. Pita `WarningBanner` amber di SCR-F05 bila ada yang terlambat adalah peringatan yang tidak memblokir. **U-100 dan C21 TIDAK diputuskan di sini** (tetap seperti statusnya di `CONTEXT_VALIDATION_CONFLICTS.md` dan Blueprint) |
| G-146 | SCR-F01: baris peminjaman (11 Okt 2026, 5.4b) | **Disetujui pemilik 12 Okt 2026.** Satu baris per PEMINJAMAN (bukan dua baris pinjam dan kembali), `type = loan`, `kind = peminjaman`; kolom: Peminjam dan instansi, tanggal pinjam, rencana kembali, tanggal kembali, keadaan sebagai teks; TANPA ruangan asal/tujuan dan TANPA tombol Koreksi (hanya `type = transfer`). Filter Bentuk mendapat opsi "Peminjaman"; filter tanggal memakai `created_at` (saat baris dicatat) untuk kedua jenis. Baris dibaca lewat union `UNION ALL` ringan (`row_type`, `id`, `created_at`) lalu di-hydrate per jenis; `MovementRow` di klien adalah gabungan terdiskriminasi `TransferRow` \| `LoanRow` |
| G-147 | Menu Pemindahan beranak; Internal belum ditandai (11 Okt 2026, 5.4b) | **Disetujui pemilik 12 Okt 2026.** Menu Pemindahan menjadi grup beranak (Riwayat Pemindahan, Peminjaman Aktif), keduanya `movement.view`; tautan "Peminjaman Aktif" juga di header SCR-F01 dan "Riwayat Pemindahan" di header SCR-F05. Entri Peminjam "Internal -- Tenant X" TIDAK ditandai khusus di layar mana pun sampai 5.5 (sepola G-140 butir 1): panel penegas tambahan Blueprint SCR-F04 untuk entri Internal ikut 5.5 |
| G-148 | Satu sumber keterlambatan (11 Okt 2026, 5.4b) | **Disetujui pemilik 12 Okt 2026; aturan kerja bagi penulis berikutnya.** Keterlambatan peminjaman HANYA dihitung di dua tempat: `LoanTiming::evaluate()` (per baris, memberi `state`, `days_overdue`, `days_remaining`) dan `AssetLoanBuilder::overdue($todayWib)` (per kueri). Jangan menulis rumus ketiga, juga TIDAK di klien (React hanya menampilkan angka server), dan jangan membandingkan cast `date` dengan `FiscalCalendar::today()` (instance Carbon waktu; tanggal sama bisa terbaca beda). Filter `on_loan_overdue` memakai subkueri `whereIn('assets.id', AssetLoan::query()->overdue(...)->select('asset_id'))` (menggantikan `whereHas`), ber-`TenantScope`, dibuktikan test isolasi (S-3) |
| G-149 | Test MySQL membaca union (11 Okt 2026, 5.4b) | **Disetujui pemilik 12 Okt 2026.** `MovementHistoryUnionMySqlTest` (grup `mysql`) membuktikan union, paginasi, filter, dan isolasi tenant pada MySQL, termasuk tata bahasa union yang berbeda (MySQL membungkus tiap bagian dengan kurung, SQLite tidak) dan perbandingan keterlambatan pada kolom `DATE` sungguhan |
| G-150 | Dashboard peminjaman: hanya tautan (11 Okt 2026, 5.4b) | **Disetujui pemilik 12 Okt 2026; pertanyaan terbukanya dijawab di G-96 (boleh dihubungkan ke data sungguhan, boleh ditunda, tidak memblokir).** `DashboardController::DETAIL_ROUTES` kini menemukan `loans.index`, jadi blok dashboard peminjaman hanya mendapat TAUTAN ke SCR-F05; isi blok tetap fixture (ADR-0004) -- 5.4b TIDAK membuat penyedia data dashboard sungguhan. **Dokumen tidak menjawab** apakah blok dashboard peminjaman aktif/terlambat harus dibaca dari data sungguhan sebelum Fase 10; G-96 sudah diputuskan pemilik 12 Okt 2026 (boleh dihubungkan, boleh ditunda, tidak memblokir) |
| G-151 | Utang dan catatan dari 5.4b (11 Okt 2026) | Tetap utang atau catatan, bukan terlupa: (1) **tidak ada indeks `asset_loans(tenant_id, created_at)`**: union SCR-F01 mengurutkan `asset_loans` menurut `created_at`; indeks yang ada (`asset_loans_tenant_asset_loan_date_index`, `asset_loans_open_due_index`) tidak melayaninya. Aman pada volume Paroki (ratusan baris); tambahkan lewat migrasi sendiri bila Riwayat Pemindahan terasa lambat. Migrasi tidak dibuat di 5.4b (di luar lingkup tanpa-migrasi); (2) **keadaan macet G-140 butir 5 kini TERLIHAT**, tetap tanpa jalan pemulihan: Pinjamkan tampil nonaktif dengan alasan "sudah tercatat sedang dipinjam", tidak ada tombol Kembalikan (tidak ada baris terbuka yang bisa ditutup), dan teks alasannya sengaja TIDAK menyuruh pengguna mengembalikan barang (dijaga test); (3) dashboard peminjaman hanya tautan (G-150); (4) test isolasi filter terlambat (S-3) sudah ada di `AssetListLoanOverdueTest`; (5) **peringatan untuk checkpoint berikutnya** _(dikoreksi 12 Okt 2026: G-88 sampai G-91, G-93 sampai G-96, G-98, G-99, dan G-140 butir 12 sudah diputuskan pemilik; yang tersisa: C33 dan C35 sebelum 5.6a, rincian G-97 sebelum 5.6b) (C33, C35 Closed dan G-97 diputuskan sementara 12 Okt 2026, G-168)_. **12 Okt 2026:** G-141 sampai G-151 disetujui pemilik; keadaan macet (butir 2) **diterima sebagai utang** |

**Keputusan baru, 12 Oktober 2026** (checkpoint 5.5-dok, issue #170; butir G lanjut dari G-151; G-152 sampai G-157 keputusan pemilik, G-158 sampai G-165 default arsitek, G-166 utang/catatan):

| No | Pertanyaan | Keputusan |
| -- | --- | --- |
| G-152 | Pemecahan 5.5 (12 Okt 2026) | **KEPUTUSAN PEMILIK.** 5.5 dipecah: **5.5-dok** (issue #170, dokumen saja, dikerjakan 12 Okt 2026), **5.5a** (backend: migrasi `borrowers.internal_tenant_id`, `inter_tenant_transfers`, `inter_tenant_transfer_steps`, `inter_tenant_transfer_counters`; model/enum/scope; `InterTenantTransferLedger` satu-satunya penulis; sambungan ke Recorder/Returner; kolom Internal Peminjam; perintah backfill; test SQLite dan MySQL -- daftar test M32 sampai M39 adalah default arsitek, G-165), **5.5b** (layar SCR-F11 Buku, penanda Internal di F04/F05/F01/L11, menu, tautan dashboard `transfer-ledger.index`, teks). Hibah sisi asal tetap 5.6a, Terima Hibah 5.6b |
| G-153 | Nomor perpindahan (12 Okt 2026) | **KEPUTUSAN PEMILIK (format dan penghitung).** Per tenant asal per tahun, mis. `SY-BP-2026-0001`, dengan penghitung. **Rincian teknis DISETUJUI pemilik 19 Okt 2026 (kelompok K1, Buku data; G-189 butir 5; semula default arsitek):** tabel `inter_tenant_transfer_counters`, UNIQUE (`tenant_id`, `year`), pola `AssetNumberIssuer` (`prepare()` di luar transaksi lebih dulu, lalu `lockForUpdate`; G-67, G-70, G-161). **Default tambahan, DISETUJUI pemilik 19 Okt 2026 (kelompok K1):** tahun nomor diambil dari **tanggal pencatatan** (WIB), BUKAN `loan_date`, sehingga pinjam mundur dan backfill tidak menghasilkan nomor di tahun lampau. ADR-0012 butir 10 |
| G-154 | Pengembalian Pinjam bukan jenis (12 Okt 2026) | **KEPUTUSAN PEMILIK.** Pengembalian adalah langkah (Dikembalikan, Selesai) pada catatan Pinjam yang sama; jenis `pengembalian` DD-50 tidak dibuat. Menutup C31. ADR-0012 butir 8 |
| G-155 | `to_draft_id` tanpa kunci asing (12 Okt 2026) | **KEPUTUSAN PEMILIK.** `AssetFinalizer` menghapus permanen baris draft saat finalisasi, sehingga kunci asing RESTRICT akan menggagalkannya. Kolom nullable tanpa FK. ADR-0012 butir 4 |
| G-156 | Tenant tujuan melihat baris Pinjam sebatas cuplikan (12 Okt 2026) | **KEPUTUSAN PEMILIK.** Nomor aset, uraian, dan kode tenant lawan, **tanpa tautan ke aset**; BR-145 tetap (tujuan tidak membuka data aset). Menutup C34. ADR-0012 butir 5. **Diperluas 12 Okt 2026 (G-168 butir 2):** tujuan juga boleh melihat status Buku, nomor perpindahan, dan tanggal langkah |
| G-157 | Tertahan untuk Pinjam (12 Okt 2026) | **KEPUTUSAN PEMILIK** (rincian G-90). Tampilan turunan: hanya bila Buku dan peminjaman tidak cocok; keterlambatan BUKAN Tertahan; tidak ada nilai `tertahan` yang disimpan |
| G-158 | Tabel langkah terpisah hanya-tambah (12 Okt 2026) | **DISETUJUI pemilik 19 Okt 2026 (kelompok K1, Buku data; G-189 butir 5; semula default arsitek).** `inter_tenant_transfer_steps` (hanya-tambah; UNIQUE (`inter_tenant_transfer_id`, `step`); `from_tenant_id` dan `to_tenant_id` disalin dari induknya agar scope dua sisi tidak perlu gabung); baris Buku tidak menyimpan tanggal/pelaku per langkah. Nama indeks UNIQUE pendek eksplisit `itt_steps_transfer_step_unique` (batas panjang nama indeks MySQL) |
| G-159 | Scope dua sisi tanpa bypass (12 Okt 2026) | **DISETUJUI pemilik 19 Okt 2026 (kelompok K1, Buku data; G-189 butir 5; semula default arsitek).** `TransferLedgerSideScope` seketat `TenantScope`: tenant aktif menjadi `from_tenant_id` ATAU `to_tenant_id`; tanpa tenant aktif melempar galat; menghormati `TenantContext::isBypassed()` seperti `TenantScope`; TIDAK memakai `TenantContext::runWithout()`; kondisi OR ditulis dalam kurung (`where(fn => from OR to)`) agar tidak bocor ke kondisi lain. Dasarnya turunan ADR-0001 §Consequences (query tanpa tenant wajib melempar galat) dan butir persetujuan ADR-0012 yang disetujui pemilik 12 Okt 2026. Wajib diuji: tenant ketiga tidak melihat apa pun, tanpa tenant aktif melempar galat, relasi ke aset sisi lain tidak terbaca. **Payload sisi tujuan Pinjam = daftar putih** (nomor aset, uraian, kode tenant lawan) di 5.5a/5.5b; JANGAN dikirim `from_room_text`, `note`, `from_asset_id`, `asset_loan_id`, maupun nama pelaku (`users` adalah tabel bersama). Tes memastikan kunci-kunci itu tidak ada di payload tujuan |
| G-160 | Isi kolom Buku (12 Okt 2026) | **DISETUJUI pemilik 19 Okt 2026 (kelompok K1, Buku data; G-189 butir 5; semula default arsitek).** `status` disimpan (`diajukan`, `berjalan`, `dikembalikan`, `ditutup_di_asal`, `terbit_di_tujuan`, `selesai`), Tertahan diturunkan (G-157); `to_room_text` kosong untuk pinjam; `backfilled_at` terisi hanya untuk baris hasil isi mundur. Isi `item_description` **bukan** "nama aset" (tabel `assets` tidak punya kolom `name`): ditentukan di 5.5a, default nama Jenis Barang + `name_note` bila ada (lihat G-165). `to_draft_id` diberi indeks biasa (tanpa FK, G-155) |
| G-161 | Sambungan ke Recorder/Returner dan urutan kunci (12 Okt 2026) | **DISETUJUI pemilik 19 Okt 2026 (kelompok K1, Buku data; G-189 butir 5; semula default arsitek).** `AssetLoanRecorder` dan `AssetLoanReturner` masing-masing menerima SATU panggilan Ledger baru (`assertBorrowerUsable()` mengembalikan `Borrower`), TANPA observer/listener. Jalur toleran di `AssetLoanReturner`: pengembalian peminjaman tanpa baris Buku tetap dibuatkan barisnya. Urutan kunci pinjam: aset (X) -> status (S) -> Peminjam (S) -> INSERT pinjam -> penghitung (X) -> INSERT Buku -> INSERT dua langkah -> `is_on_loan`. Urutan kunci kembali: aset -> baris pinjam -> baris Buku -> INSERT langkah. **Revisi (review independen, 12 Okt 2026):** (1) di Returner, baris Buku dibaca TANPA kunci rentang indeks (aset sudah terkunci lebih dulu); bila ada, dikunci lewat kunci utama (pelajaran G-123/M14c); UNIQUE `asset_loan_id` adalah penjaga terakhir dan pelanggarannya dipetakan menjadi hasil terkendali, bukan 500. (2) Kegagalan Buku di jalur kembali TIDAK boleh menggagalkan pengembalian (G-86: kembali SELALU boleh) -- atau dibuktikan tidak mungkin gagal; `prepare()` penghitung dipanggil SEBELUM `DB::transaction`. (3) `prepare()` di Recorder dipanggil tanpa syarat untuk tenant aktif + tahun berjalan sebelum transaksi (murah). (4) Penjaga penulis tunggal: kolom Buku hanya berubah di `InterTenantTransfer::unlocking()` (pola `AssetLoan::unlocking()`); test bahwa `status` selalu sama dengan langkah terakhir. (5) CHECK `from_tenant_id <> to_tenant_id` adalah **pola baru**: belum ada migrasi proyek yang memakai CHECK; buktikan dulu lewat test MySQL 5.5a, dan bila MySQL menolak dengan galat 3823 pada kolom yang dipakai FK, tegakkan di aplikasi; dibahas sebagai konvensi baru, hanya penjaga cadangan (penjaga utama: validasi, G-164) |
| G-162 | Backfill peminjaman Internal terbuka (12 Okt 2026) | Butir 12 G-140 **diputuskan pemilik** (isi mundur); caranya **DISETUJUI pemilik 19 Okt 2026 (kelompok K1, Buku data; G-189 butir 5; semula default arsitek)**: perintah artisan `transfers:backfill-inter-tenant-loans`. **Direvisi 12 Okt 2026 (C36):** backfill mengisi `borrowers.internal_tenant_id` lebih dulu dari pencocokan NAMA atau INSTANSI persis "Internal — Tenant {Kode}" (kedua bentuk ada di dokumen: MRD menaruhnya di Instansi, seeder di nama), LALU memilih peminjaman berdasarkan `internal_tenant_id`, bukan nama; entri yang tidak cocok dilaporkan agar Admin mengonfirmasi (C36 diputuskan pemilik 12 Okt 2026: default disetujui). Urutan kunci sama dengan pencatat (aset -> baris pinjam -> penghitung), **satu transaksi per peminjaman**, dan keadaan "masih terbuka" dibaca ulang sesudah aset terkunci |
| G-163 | Tampilan Internal di layar (12 Okt 2026) | **DISETUJUI pemilik 19 Okt 2026 (kelompok K2, layar Buku; G-189 butir 5; semula default arsitek).** Tanpa baris `inter_tenant` terpisah di SCR-F01 (peminjaman Internal tetap baris `loan`, ditandai); panel penegas Internal di dialog Pinjam memakai `bg-surface` (bukan warna di luar empat ramp fondasi) |
| G-164 | Peminjam Internal (12 Okt 2026) | **DISETUJUI pemilik 19 Okt 2026 (kelompok K1, Buku data; G-189 butir 5; semula default arsitek).** Kolom `borrowers.internal_tenant_id` (CHAR(36) nullable, FK `tenants` RESTRICT, berindeks); satu Peminjam Internal aktif per tenant sasaran dijaga aplikasi (bukan UNIQUE database). Validasi di Master Peminjam: `internal_tenant_id` TIDAK boleh sama dengan tenant aktif (peminjam internal ke diri sendiri tidak masuk akal; CHECK dasar data hanya penjaga cadangan, G-161). Perubahan `internal_tenant_id` pada Peminjam yang masih punya peminjaman terbuka: default DITOLAK (G-165) |
| G-165 | Lingkup 5.5a dan matriks (12 Okt 2026) | **DISETUJUI pemilik 19 Okt 2026 (kelompok K1, Buku data; G-189 butir 5; semula default arsitek).** Kolom BA (`ba_number`, `ba_status`, `document_path`, G-94) ditunda ke 5.6a; matriks kewenangan tetap 57/180; test MySQL M32 sampai M39 masuk 5.5a (pola G-107, G-124, G-133, G-139), bukan 5.8b (daftar ini default arsitek, bukan keputusan pemilik). **Pertanyaan/default eksplisit yang tidak dijawab dokumen** (ditentukan di 5.5a bila pemilik tidak keberatan): (a) tahun nomor perpindahan = tanggal pencatatan, bukan `loan_date` (G-153); (b) `item_description` default nama Jenis Barang + `name_note` bila ada; (c) perubahan `internal_tenant_id` Peminjam yang masih punya peminjaman terbuka: default ditolak; (d) pencocokan backfill: C36. **Tambahan 12 Okt 2026:** default "dibiarkan" untuk tenant sasaran nonaktif (disebut di G-166 butir 8) **digantikan** keputusan pemilik: pinjam ke Peminjam Internal yang tenant sasarannya NONAKTIF DITOLAK, pengembalian tetap selalu boleh (G-168 butir 1); butir (c) tidak berubah |
| G-166 | Utang dan catatan dari 5.5-dok (12 Okt 2026; diperbarui 12 Okt 2026) | Tetap terbuka, bukan terlupa: (1) rincian nilai/umur sisa aset hibah (G-97): **diputuskan sementara 12 Okt 2026 (G-168 butir 5; opsi A, dapat diganti ke B), tidak memblokir 5.6b lagi**, konfirmasi akhir Bendahara tetap ditunggu; (2) C33 dan C35 **Closed 12 Okt 2026 (G-168 butir 3 dan 4)** -- utang yang tersisa hanya **sinkron dokumen: PRD-02 §Kondisi (±baris 76) dan UI Blueprint UF-07 (±baris 713) disesuaikan pada WAKTU status Dihibahkan dipasang (saat BA final diunggah, bukan "Setelah Selesai"), dan kondisi "Dalam Proses Hibah Antar Tenant" berlaku sampai Selesai; PRD-05 menambah status "Dibatalkan"; **DISELARASKAN 13 Oktober 2026 (5.6 PR-1, tahap A0): PRD-02, PRD-05, UF-07**; **utang sinkron tambahan PRD-02 ±baris 70: kondisi "Dalam Proses Hibah Antar Tenant" aktif = catatan Buku hibah yang BUKAN `selesai` dan BUKAN `dibatalkan` (kini tertulis "belum Selesai")**; (3) ~~dokumen turunan yang masih memuat bunyi lama~~ **DISELARASKAN 12 Oktober 2026 (5.6, ADR-0012; PRD-05, PRD-02, PRD-10, overview, UI Blueprint UF-07 dan SCR-F12)**; bunyi lama yang diganti: `docs/prd/05-pemindahan-aset.md` (±baris 71 "Central DB", "bukan rujukan lintas DB", "Tertahan sebagai status pemulihan"; ±66 dan ±108 tujuan "tidak dapat melihat" tanpa catatan cuplikan, C34; daftar status Hibah tanpa "Dibatalkan", C35); `docs/prd/10-multi-tenant-user-akses.md` (±167 Buku "aturan data induk bersama" lawan ADR-0012 butir 6); `docs/architecture/overview.md` (±170 Peminjam Internal "tanpa tabel baru" tanpa `internal_tenant_id`); ~~`docs/design/UI_BLUEPRINT.md` SCR-F11 (±476 "nomor aset kedua sisi" untuk tujuan, "keduanya dapat berstatus Tertahan", "pelaku & waktu tiap langkah")~~ **DISELARASKAN 12 Okt 2026 (5.5b)**; (3b) C36 sudah diputuskan pemilik 12 Okt 2026 (G-165); (4) dokumen historis (`docs/design/DESIGN_HISTORY.md` baris 178, `docs/handoff/2026-10-08-fase-5-kickoff.md`) tetap memuat bunyi lama "update `tenant_id`" sebagai riwayat; (5) ~~**Utang 5.6a/5.6b**~~ **LUNAS 13 Oktober 2026 (G-172 butir 5)**: penjaga `creating` di `InvolvesTwoTenants` menolak `from_tenant_id` selain tenant aktif, padahal Terima Hibah (langkah `terbit_di_tujuan`) ditulis tenant TUJUAN; penjaga HARUS dirancang ulang secara tegas di 5.6b, jangan dilonggarkan diam-diam; (6) utang kecil S7: aturan `has_open_loans` di Master Peminjam dibaca tanpa kunci, jadi bisa berlomba dengan pencatatan pinjam bersamaan; **DIBUKTIKAN di 5.8b (M58c, 14 Okt 2026) dan DITERIMA sebagai utang -- keputusan pemilik 14 Okt 2026 (disampaikan lewat sesi utama): observasi, bukan perbaikan;** pencabutan penanda Internal lolos selagi peminjaman Internal sedang dicatat (kedua berhasil, satu baris Buku menuju JP, Peminjam tanpa penanda), dikunci sebagai observasi di M58c, dan bila kelak diperbaiki harapan test dibalik; M58 (penjaga) membuktikan bagian yang memang dikunci (baris Peminjam dibaca dengan kunci bersama, G-187); (7) utang kecil S9: pergantian tahun tengah malam WIB 31 Des bisa membuat dua pencatat memakai jalur cadangan `prepare()` (INSERT IGNORE di dalam transaksi) dan saling deadlock sekali; **DIBUKTIKAN di 5.8b (M59, 14 Okt 2026), observasi:** dua pencatat tanpa baris penghitung tahun baru membentuk siklus kunci celah; satu selamat dengan nomor 0001, satu jadi korban 1213 (jenis yang dikenali `ConcurrencyFailure`, toast "coba lagi"), data utuh (G-187); (8) ~~pertanyaan terbuka (G-165/G-166): bila tenant sasaran Peminjam Internal dinonaktifkan, apakah peminjaman baru tetap boleh dicatat?~~ **DIJAWAB pemilik 12 Okt 2026 (G-168 butir 1): DITOLAK** (pengembalian tetap selalu boleh, G-86); menggantikan default "dibiarkan" di G-165; diterapkan di 5.5b; (9) utang kecil 5.5b: tenant sasaran Peminjam Internal dibaca TANPA kunci di `AssetLoanRecorder` (penonaktifan tenant yang bersamaan bisa kalah tipis; setara "pinjam dulu baru nonaktif", diterima). **DITUTUP 14 Okt 2026 (5.8b), DEFAULT ARSITEK (belum dikonfirmasi pemilik): belum ada penulis `tenants.is_active` di aplikasi** (hanya `TenantSeeder`; tidak ada layar kelola tenant), jadi tidak ada lomba yang dapat diuji; dibuka lagi bila layar kelola tenant lahir. Yang diuji di 5.8b adalah baris Peminjam (M58), bukan baris tenant. |
| G-167 | Default 5.5a tahap 1 dan 2 (12 Okt 2026) | **DISETUJUI pemilik 19 Okt 2026 (kelompok K1, Buku data; G-189 butir 5; semula default arsitek)**, diterima sebagai default oleh koordinator: (1) `recordLoanOpened`/`recordLoanReturned`/`ensureForOpenLoan` menerima `(Asset, AssetLoan, Borrower[, User])` dan mengembalikan `?InterTenantTransfer` (`null` bila Peminjam bukan Internal); (2) `recordLoanReturned` toleran: berjalan di savepoint sendiri, kegagalan biasa dicatat `Log::warning` dan dijawab `null`, hanya deadlock/lock-wait dilempar ulang; (3) baris Buku hasil isi mundur atau jalur toleran: `backfilled_at` terisi, `created_by` = pembuat peminjaman asli, langkah Diajukan/Berjalan memakai waktu dan pelaku pencatatan peminjaman asli; (4) CHECK `from_tenant_id <> to_tenant_id` TIDAK dibuat (jalan di MySQL 8 walau kolom dipakai FK RESTRICT, tetapi SQLite tak bisa menambahkannya lewat ALTER dan Blueprint tak punya CHECK); ditegakkan di event `creating` trait `InvolvesTwoTenants`; (5) lebar kolom: ruangan 150, uraian 255, nomor aset 24, nomor perpindahan 30; nomor melebar ke lima digit di atas 9999 per tahun; `item_description` = nama Jenis Barang (+ "(name_note)" bila ada); (6) `prepare()` Ledger dipanggil tanpa syarat sebelum transaksi di Recorder dan Returner; panggilan Buku Recorder ada SESUDAH INSERT peminjaman dan SEBELUM `is_on_loan` (urutan kunci G-161); (7) Master Peminjam: `internal_tenant_id` opsional di `SaveBorrowerRequest`; ubah tanpa mengirim kolom = penanda lama dipertahankan; aturan di `App\Rules\InternalBorrowerTenant` (tenant ada dan aktif, bukan tenant aktif, satu Peminjam Internal aktif per sasaran, ubah/cabut ditolak selama ada peminjaman terbuka); tanpa permission baru (`master.other.manage`), matriks tetap 57/180; form React belum memuat kolom itu (UI = 5.5b); (8) `TenantMasterSeeder` mengisi `internal_tenant_id` untuk entri "Internal — Tenant {Kode}"; seed lama yang sudah ada tidak diubah (diisi perintah backfill langkah 1); (9) perintah `transfers:backfill-inter-tenant-loans [--dry-run]`: langkah 1 menandai NAMA atau INSTANSI yang persis "Internal — Tenant {Kode}" (kode tenant lain yang dikenal), sisanya (termasuk nama dan instansi yang menunjuk tenant berbeda, atau sasaran yang sudah punya Peminjam Internal aktif) hanya dilaporkan; `--dry-run` menyimpan pemetaan "akan ditandai" di memori sehingga jumlahnya sama dengan jalan sungguhan; langkah 2 per peminjaman terbuka menurut `internal_tenant_id`, satu transaksi per peminjaman, tenant diset per tenant lewat `TenantContext::set(remember:false)` lalu dipulihkan; (10) test MySQL M32 sampai M39 plus M34a/b dan M38b. (11) **Satu-satunya pembacaan `asset_loans` tanpa scope tenant** adalah rumus Tertahan (`TransferLedgerState::isRowHeld()` dan `InterTenantTransferBuilder::held()`), hanya menurunkan satu boolean "peminjaman masih terbuka"; jangan diperluas. `isRowHeld()` satu query per baris: tidak untuk daftar, 5.5b memakai `held()`; (12) ~~Pertanyaan untuk 5.5b: apakah sisi tujuan boleh melihat penanda Tertahan, status Buku, nomor perpindahan, dan tanggal langkah~~ **DIJAWAB pemilik 12 Okt 2026 (G-168 butir 2):** tujuan BOLEH melihat status Buku, nomor perpindahan, dan tanggal langkah pada baris Pinjam, selain cuplikan G-156 (nomor aset, uraian, kode tenant lawan); daftar putih G-159 tetap (TIDAK ada `from_room_text`, `note`, `from_asset_id`, `asset_loan_id`, nama pelaku). Penanda Tertahan untuk tujuan: **tidak dijawab dokumen, jangan diisi sendiri** (tanyakan bila 5.5b memerlukannya); (13) `from_room_text` = "{room_number} · {nama}", ruangan tanpa `room_number` hanya nama (tanpa " · " di depan); `prepare()` juga dipanggil di `AssetLoanReturner`; jalur toleran pengembalian membuat baris lengkap (4 langkah, `backfilled_at`) bila belum ada; (14) `ensureForOpenLoan(assetId, loanId)` hanya menerima id dan membaca semuanya sesudah aset terkunci (G-123); `backfillLoan(loanId)` memuat id di luar transaksi dan dipakai perintah serta worker test; "dibuat" vs "sudah ada" dibaca dari `wasRecentlyCreated`; (15) `steps()` diurutkan cap waktu, lalu peringkat langkah (`sequenceRank()`), lalu id; (16) Peminjam Internal yang nilainya TIDAK berubah dilewati aturan `unknown_tenant`/`own_tenant`/`already_taken` (edit biasa dan menonaktifkan tetap boleh walau tenant sasaran kemudian nonaktif); hanya aktivasi ulang (nonaktif ke aktif) memeriksa keunikan; (17) `TenantMasterSeeder` tidak membuat Peminjam Internal bila sudah ada Peminjam AKTIF (belum dibuang) yang menunjuk tenant itu, walau namanya diganti. |

**Keputusan pemilik, 12 Oktober 2026, tahap kedua** (setelah G-152..G-157; issue #174, dokumen saja; butir G lanjut dari G-167):

| No | Pertanyaan | Keputusan |
| -- | --- | --- |
| G-168 | Lima keputusan pemilik 12 Okt 2026 | **KEPUTUSAN PEMILIK (12 Okt 2026, tahap kedua, setelah G-152..G-157)**, kecuali yang berlabel default arsitek. (1) **Pinjam ke Peminjam Internal yang tenant sasarannya NONAKTIF: DITOLAK**; pengembalian tetap selalu boleh (G-86). Diterapkan di **5.5b** (perubahan kecil di jalur catat pinjam). Menjawab pertanyaan terbuka G-166 butir 8; menggantikan default "dibiarkan" di G-165. (2) **Tenant tujuan boleh melihat status Buku, nomor perpindahan, dan tanggal langkah** pada baris Pinjam, selain cuplikan G-156 (nomor aset, uraian, kode tenant lawan). Daftar putih G-159 tetap: TIDAK ada `from_room_text`, `note`, `from_asset_id`, `asset_loan_id`, nama pelaku. Menjawab pertanyaan 5.5b di G-167 butir 12; C34 disesuaikan. (3) **Hibah, kondisi "Dalam Proses Hibah Antar Tenant" berlaku sampai Selesai**; status Dihibahkan tetap dipasang saat BA final diunggah (G-93), sehingga setelah BA final aset asal berstatus Dihibahkan DAN masih berkondisi Dalam Proses sampai tujuan menerima (Terbit di Tujuan -> Selesai). **C33 Closed.** Catatan perubahan: PRD-02 ±baris 76 ("Setelah Selesai, aset asal berstatus Dihibahkan") hanya perlu disesuaikan pada WAKTU status Dihibahkan (dipasang saat BA final); utang sinkron PRD-02/UF-07 di G-166 butir 2, isi PRD-02 dan Blueprint BELUM diubah. (4) **Catatan hibah yang dibatalkan mendapat status akhir "Dibatalkan"** (string, tanpa migrasi; ditambahkan ke daftar status ADR-0012, `database-schema.md` §5.6, dan enum yang direncanakan); tetap terlihat di kedua tenant sebagai riwayat; kondisi "Dalam Proses" dilepas otomatis; alasan dan pelaku wajib dicatat; batal hanya sebelum Dihibahkan terpasang (G-92). **C35 Closed.** (5) **Nilai aset hasil hibah (G-97): sementara OPSI A** = salin nilai perolehan asli, tanggal perolehan asli, dan umur ekonomis asli dari aset asal; umur sisa dihitung (**tanggal yang dipakai -- unggah BA final, Ditutup di Asal, atau tanggal terima -- tidak dijawab dokumen; ditentukan bersama pemilik/Bendahara di 5.6b**); berlaku untuk nilai buku akuntansi DAN pajak. **Default arsitek (belum dikonfirmasi pemilik):** nilai buku (akuntansi dan pajak) saat hibah disimpan sebagai catatan pembanding, beserta tempat penyimpanannya (ditentukan di 5.6b). Keputusan pemilik yang sah hanya: opsi A sementara (nilai perolehan, tanggal perolehan, umur ekonomis asli disalin) + dapat diganti ke B lewat satu kebijakan konfigurasi. **Persyaratan desain 5.6b:** OPSI B (nilai buku saat hibah menjadi nilai perolehan baru, tanggal perolehan = tanggal terima, umur ekonomis = sisa umur) harus dapat diaktifkan kemudian TANPA migrasi dan tanpa mengubah pemanggil, lewat satu kebijakan `GiftValuationPolicy` (enum `original_cost` \| `book_value`), satu kunci konfigurasi dibaca dari env `GIFT_VALUATION_POLICY` (default `original_cost`), dan satu resolver tunggal `GiftValuationResolver` (satu-satunya tempat menghitung nilai/tanggal/umur aset hibah). **Default arsitek (belum dikonfirmasi pemilik):** nama kelas, nama kunci, dan berkas konfigurasi (`config/inventory.php` atau yang sesuai pola proyek). Keputusan pemilik: "A sementara + dapat diganti ke B". G-97 tidak ditutup penuh: konfirmasi akhir Bendahara tetap ditunggu, tidak memblokir. **Pertanyaan terbuka untuk 5.6b (jangan diisi sendiri):** apakah mengganti kebijakan nilai hibah berlaku surut atau hanya untuk penerimaan sesudah perubahan, dan apakah kebijakan yang dipakai dicatat per baris/aset. "Tanpa kode baru" berarti kode pemanggil tidak berubah, BUKAN berlaku surut. **Pertanyaan turunan untuk 5.5b (jangan diisi sendiri):** apakah perintah backfill `transfers:backfill-inter-tenant-loans` dan jalur toleran pengembalian tetap mengisi Buku untuk peminjaman terbuka yang tenant sasarannya kini nonaktif. Default arsitek (belum dikonfirmasi pemilik): ya, karena backfill dan pengembalian tidak menolak (penolakan butir 1 hanya untuk pencatatan pinjam baru). Tidak ada kode, migrasi, atau test yang diubah oleh keputusan ini |
| G-169 | Default 5.5b tahap A (12 Okt 2026) | **DISETUJUI pemilik 19 Okt 2026 (kelompok K2, layar Buku; G-189 butir 5; semula default arsitek) KECUALI butir 6, yang TETAP default arsitek (lihat labelnya):** (1) filter tanggal `from`/`to` di SCR-F11 = hari kalender WIB atas `created_at` (Blueprint hanya menyebut jenis/arah/status); (2) `PER_PAGE` 25; (3) pita `held_count` TIDAK ikut filter; (4) langkah sisi tujuan hanya TANGGAL WIB (tanpa jam, tanpa pelaku); (5) `id` baris TIDAK dikirim ke sisi tujuan (UUIDv7 membocorkan jam pembuatan; kunci baris klien tujuan = `transfer_number`, UNIQUE); (6) penanda Tertahan tampil di KEDUA sisi: **Default arsitek (disampaikan ke pemilik 12 Okt 2026, tidak ditolak; belum konfirmasi eksplisit)**; sisi tujuan dengan begitu dapat menyimpulkan SATU boolean tentang keadaan peminjaman sisi asal (diterima); (7) `held_step` (nilai enum langkah Buku yang belum selesai: Buku `berjalan` + peminjaman ditutup = `dikembalikan`; Buku `selesai` + peminjaman terbuka = `berjalan`) dihitung di `TransferLedgerState::heldStep()` dari konstanta rumus tunggal Tertahan, dikirim di kedua sisi, klien hanya memetakan ke teks `transfer_ledger.status.*`; (8) Peminjam Internal yang tenant sasarannya nonaktif disembunyikan dari pilihan dialog Pinjam (predikat sama dengan penolakan: `Borrower::scopeUsableAsLoanTarget()` + `hasUsableLoanTarget()`); (9) tenant terhapus lunak dianggap nonaktif; (10) bentuk `tenant_options` Master Peminjam: `{id, code, name, inactive}` hanya bagi `master.other.manage`, tenant aktif selain tenant aktif, nilai terpasang tetap ada dengan `inactive: true`; (11) tautan pita Tertahan di dashboard = `/transfer-ledger?status=tertahan`; (12) backfill dan jalur toleran pengembalian tetap mengisi Buku untuk tenant sasaran nonaktif (kode tidak berubah; menjawab pertanyaan turunan G-168 butir 5 dengan default "ya"); (13) ringkasan Peminjam satu bentuk `BorrowerSummary` `{name, institution, internal_tenant: {code}|null}`, menolak (LogicException) relasi `internalTenant` yang belum dimuat. 5.5b selesai bersama tahap B (G-170) |
| G-170 | Default 5.5b tahap B (12 Okt 2026) | **DISETUJUI pemilik 19 Okt 2026 (kelompok K2, layar Buku; G-189 butir 5; semula default arsitek)**: (1) kolom "Diajukan" SCR-F11 (bukan "Tanggal dicatat") = waktu LANGKAH PERTAMA (payload tidak membawa `created_at`, dan sisi tujuan tidak boleh menerimanya; sisi asal tanggal dan jam WIB, sisi tujuan tanggal saja); baris isi mundur bertanda "Diisi mundur" (sisi asal), sehingga urutan tabel (`created_at`) dan kolom tanggal dapat tampak tak berurutan pada baris isi mundur; (2) tautan "Buku Antar Tenant" di header SCR-F01 dan SCR-F05, dan tautan balik di header SCR-F11; **laci menu ponsel hanya merender induk "Pemindahan"**, jadi tautan header adalah satu-satunya akses ponsel ke Buku (utang, lihat butir 9); (3) penanda Peminjam Internal = teks sekunder "Internal · {Kode}" tanpa garis tepi, isian, atau warna tenant (chip bergaris tertukar dengan Kanal 2; warna tenant milik indikator tenant aktif), hanya lewat komponen `InternalBorrowerTag` dan `BorrowerSummary`; (4) status Buku berupa TEKS biasa, bukan `StatusBadge` (Kanal 1 milik status aset); penanda Tertahan memakai kelas varian chip kondisi (`border-accent-700 text-accent-700`, ikon `Hourglass`) beserta `held_hint`; (5) panel penegas Internal di dialog Pinjamkan `bg-surface`, diumumkan lewat `aria-live="polite"` pada wilayah yang selalu ada di DOM; (6) opsi Peminjam Internal di dialog memuat penanda di label (komponen `SearchableSelect` hanya menerima teks), `searchText` tetap instansi; (7) Master Peminjam: isian tenant sasaran berupa `select` bawaan, hanya bila `tenant_options` bukan null; nilai terpasang tetap ada di pilihan (label "nonaktif"), dengan opsi cadangan di klien bila server luput; (8) catatan (`note`) sisi asal tampil di bawah ruangan; (9) utang: tautan ponsel ke Buku menunggu keputusan menu ponsel (apakah anak menu perlu muncul di laci; dicatat di §6); tidak ada peramban dipakai untuk memverifikasi tampilan; (10) teks Tertahan = dua kunci per nilai `held_step` (`transfer_ledger.held.dikembalikan` "Tertahan: pengembalian belum tercatat di Buku", `transfer_ledger.held.berjalan` "Tertahan: Buku sudah Selesai, tetapi peminjaman masih berjalan"), nilai lain jatuh ke `transfer_ledger.held.generic` "Tertahan"; klien hanya memetakan, tanpa rumus; (11) dashboard: isi pita Tertahan tetap FIXTURE (ADR-0004, pola G-150) sementara tautannya ke `/transfer-ledger?status=tertahan` hidup, jadi angkanya bisa tidak sama dengan `held_count` SCR-F11 sampai penyedia data sungguhan ada (G-96); (12) Master Peminjam hanya menawarkan tenant nonaktif bila sama dengan nilai baris yang sedang diubah (opsi tidak diberi `disabled`, karena opsi disabled tidak terkirim); (13) TIDAK dikerjakan: status "Dibatalkan" ditambahkan di 5.6a (opsi filter Status dan test `pages/transfer-ledger/index.test.tsx` ikut diperbarui saat itu); (14) utang lama pola F01/F05 (dicatat di §6): hasil filter belum diumumkan lewat `aria-live`, isian tanggal filter <44px di ponsel |

**Keputusan pemilik dan rancangan, 12 Oktober 2026, tahap ketiga** (checkpoint 5.6, issue #178; butir G lanjut dari G-170). Diselaraskan 13 Oktober 2026 (keputusan pemilik 12 Oktober 2026, ADR-0012 Klarifikasi tahap ketiga):

| No | Pertanyaan | Keputusan |
| -- | --- | --- |
| G-171 | Keputusan pemilik 12 Okt 2026 untuk Hibah (tahap ketiga) | **KEPUTUSAN PEMILIK (12 Okt 2026).** (1) Hibah = aset BARU di tenant tujuan, aset asal menjadi arsip Dihibahkan (ADR-0012 butir 2). (2) Status Dihibahkan dipasang saat BA final diunggah (catatan Buku "Ditutup di Asal"). (3) Kondisi "Dalam Proses Hibah Antar Tenant" aktif = catatan hibah yang BUKAN `selesai` dan BUKAN `dibatalkan` (berlaku sampai Selesai). (4) Batal hanya selama Diajukan; status akhir `dibatalkan`, tetap terlihat di kedua tenant; alasan, pelaku, dan waktu dicatat. (5) Kolom BA ditampilkan di Buku. (6) **Rumus Tertahan Hibah** (diputuskan 12 Okt 2026; menutup konflik C37): Tertahan = status `ditutup_di_asal` DAN draf penerima terbuka (`to_draft_id` terisi) DAN belum `selesai`; tampilan turunan, tidak disimpan (G-157, ADR-0012 butir 7). Rumus ditulis sebagai kode di tahap berikutnya, bersama rumus Pinjam di `TransferLedgerState`/`InterTenantTransferBuilder::held()`. (7) Aset berstatus Dihapus, Nonaktif (Diganti), atau Dalam Proses Penghapusan TIDAK boleh dihibahkan (bersama G-76: aset yang sedang dipinjam juga tidak). (8) Selama Diajukan aset bebas dipindah dan diedit; larangan dicek ULANG dan ruangan serta uraian diperbarui saat BA final (karena itu `from_room_text` dan `item_description` boleh diubah sisi asal pada langkah BA final). (9) Hibah ke tenant tujuan NONAKTIF ditolak saat diajukan; bila tenant dinonaktifkan sesudah Ditutup di Asal, hibah menunggu. (10) Opsi nilai B (belum final): nilai buku akuntansi, tanggal terima = tanggal finalisasi WIB, sisa umur dibulatkan ke atas minimal 1 tahun; aset impor dengan tanggal perolehan tidak lengkap ditolak sampai dilengkapi. Nilai aset hibah sementara OPSI A (salin nilai/tanggal/umur asli), dapat diganti ke B lewat satu kebijakan (`GiftValuationPolicy` + `GiftValuationResolver` + konfigurasi, PR-2). (11) Dua PR dengan empat review (PR-1 sisi asal, PR-2 sisi tujuan dan kebijakan nilai). (12) **Penjaga dua sisi per jenis** (pemilik langkah per sisi): Pinjam seluruhnya sisi asal; Hibah: `diajukan`, `ditutup_di_asal`, `dibatalkan` ditulis tenant ASAL, `terbit_di_tujuan` dan `selesai` ditulis tenant TUJUAN. Peta transisi hibah: diajukan -> ditutup_di_asal \| dibatalkan; ditutup_di_asal -> selesai (langkah terbit_di_tujuan dan selesai ditulis berpasangan); terminal: selesai, dibatalkan. Menjawab utang G-166 butir 5 |
| G-172 | Rancangan skema dan penjaga 5.6 PR-1 tahap A1 (12 Okt 2026) | **Default arsitek (belum dikonfirmasi pemilik).** (1) Kolom baru `inter_tenant_transfers`: `ba_number` string(100), `ba_status` string(10) (`draft`\|`final`, enum `GrantBaStatus`), `document_path` string(255), `cancel_reason` text; tanpa kolom tanggal BA (tanggal BA = tanggal langkah Ditutup di Asal). (2) Kolom turunan `open_grant_asset_id` = `case when type = 'hibah' and status not in ('selesai','dibatalkan') then from_asset_id end` + UNIQUE `itt_open_grant_asset_unique` (satu aset paling banyak satu hibah aktif; pola `asset_loans.open_asset_id`; terbukti di SQLite dan MySQL 8); UNIQUE `itt_to_asset_id_unique` pada `to_asset_id` (down() membuat indeks biasa dulu, galat 1553). (3) Potret nilai: tabel `inter_tenant_grant_valuations` HANYA-TAMBAH (`AppendOnly` + `InvolvesTwoTenants`), ditulis tenant ASAL saat BA final, dibaca tenant tujuan lewat scope dua sisi (tujuan tidak membuka `assets` asal, BR-145); satu baris per catatan (UNIQUE); kolom nilai sebentuk `assets` (decimal 18,2; tanggal hari/bulan/tahun; umur tinyint; kelompok pajak string 3); umur sisa TIDAK disimpan; kebijakan nilai TIDAK dicatat per aset dan tidak berlaku surut (pertanyaan terbuka G-168 butir 5 tetap). (4) Enum: `InterTenantTransferStatus::Dibatalkan` (peringkat 7, `STEP_RANK_SQL` diperbarui), `InterTenantTransferStatus::writerSide(type)`, `allowedNext(type)`, `isTerminal(type)` (satu tempat), `InterTenantTransferSide`, sumber status aset `AssetStatusChangeSource::InterTenantGrant` (`inter_tenant_grant`, penulisnya `AssetStatusChanger::markGrantedInterTenant()`, tahap A2). (5) `InvolvesTwoTenants` dirancang ulang: INDUK dan potret nilai hanya dibuat tenant asal; LANGKAH dibuat tenant sisi pemilik langkahnya (`writerSide`) dan kolom salinan tenant wajib sama dengan induk; `updating` induk sadar sisi: sisi asal Hibah hanya `status`, kolom BA, `cancel_reason`, `from_room_text`, `item_description`; sisi tujuan hanya `status` (ke selesai), `to_asset_id`, `to_asset_number`, `to_draft_id`, `to_room_text`; sisi asal Pinjam hanya `status`; semua tetap di dalam `unlocking()`; peta transisi dan status akhir berlaku juga untuk Pinjam (hanya maju); satu-satunya pengecualian sisi: `TenantContext::isBypassed()`. Invarian hibah di model: kolom BA/ruangan/uraian hanya berubah selama Diajukan; BA diunggah sekali; Ditutup di Asal butuh BA final lengkap; Dibatalkan butuh alasan; Selesai butuh aset tujuan; hasil Terima Hibah hanya selama Ditutup di Asal. Utang S1 (G-166 butir 5) LUNAS. |
| G-173 | Default arsitek perilaku 5.6 (12 Okt 2026) | **Default arsitek (belum dikonfirmasi pemilik).** (1) Nomor BA diketik saat unggah; batas berkas dari konfigurasi; BA final hanya diunggah SEKALI. (2) Alasan batal teks bebas (maks 1000); batal oleh pemegang `asset.grant.inter-tenant`. (3) Tujuan TIDAK melihat BA, alasan batal, maupun ruangan asal, dan tidak menerima `id` baris (kunci klien = nomor perpindahan); asal melihat `to_asset_number` sebagai teks. (4) Status awal aset hibah di tujuan: Baik. (5) Sumber perolehan `hibah_antar_tenant` dan tanggal perolehan dikunci di Edit Aset. (6) Jenis Barang tidak dibawa ke tujuan. (7) PO aktif menolak hibah lewat kontrak kondisi (sekarang "tidak ada PO"); periode audit tidak diperiksa. (8) SCR-F08 dibuka dari halaman Detail Aset. (9) Test MySQL masuk checkpoint 5.6 (bukan 5.8b). (10) U-98 (pemulihan hibah yang macet) tetap terbuka. (11) Rencana tahap: A0 dokumen, A1 skema/enum/penjaga, A2 penulis proses sisi asal (ketiganya selesai), lalu kondisi/chip, rute, layar (tahap berikutnya, terpisah) |
| G-174 | Default arsitek tahap A2 (13 Okt 2026) | **Default arsitek (belum dikonfirmasi pemilik).** (1) `InterTenantGrantor` (`App\Support\Transfers`) satu-satunya pengatur proses sisi asal: `request`, `closeAtOrigin` (+ `closeAtOriginWithUpload`), `cancel`, `blockingReason` (satu sumber larangan); Ledger tetap satu-satunya penulis Buku/langkah/potret nilai (`recordGrantRequested`, `recordGrantClosedAtOrigin`, `recordGrantCancelled`). Urutan kunci: request = aset -> status (bersama) -> penghitung -> INSERT Buku -> langkah; closeAtOrigin = aset -> status -> Buku (kunci utama, status dibaca ulang) -> larangan DIULANG -> potret -> langkah -> UPDATE Buku -> `AssetStatusChanger::markGrantedInterTenant()`; cancel = aset -> Buku. (2) Nomor Hibah memakai penghitung dan format `{KODE}-BP-{tahun}-{4 digit}` yang sama dengan Pinjam. (3) Larangan: Dihapus / Nonaktif (Diganti) / Dalam Proses Penghapusan = `status_not_grantable`; Dihibahkan = `already_granted`; aset dipinjam (`is_on_loan` ATAU baris peminjaman terbuka) = `on_loan`; hibah aktif lain = `grant_already_open` (409, juga dari UNIQUE `open_grant_asset_id`); PO aktif lewat `AssetTransactionConditions`; tujuan nonaktif/terhapus lunak/tidak ada = `target_tenant_unavailable` dan tujuan = tenant aset = `same_tenant` (saat diajukan: keputusan pemilik, G-171 butir 9; JUGA saat BA final: default arsitek, belum dikonfirmasi pemilik -- lihat butir 10; sesudah Ditutup di Asal tidak ada penolakan di sisi asal, penerimaan menunggu tenant aktif); tanggal perolehan hari/bulan/tahun tidak lengkap = `acquisition_date_incomplete`. Status `mengunci_transaksi` TIDAK melarang (BR-165), periode audit TIDAK diperiksa, komponen Tipe B tidak memblokir. (4) Status Dihapus/Dihibahkan/Nonaktif memiliki ketiga penanda yang sama, jadi TIDAK dapat dibedakan lewat penanda; dikenali lewat KODE tetap status bawaan (`MasterStatus::CODE_*`, hanya baris `is_system`), bukan nama. (5) `GrantDocumentFiles`: disk privat `local`, jalur `grants/{from_tenant_id}/{transfer_id}-{uuid}.{ext}` (akhiran uuid menyimpang dari rencana supaya pengunggah yang kalah tidak menghapus berkas pemenang), batas dari `config/inventory.php` (`GRANT_DOCUMENT_MAX_KB` default 10240; pdf/jpg/jpeg/png); disimpan SEBELUM transaksi dan dibuang bila transaksi gagal; `closeAtOrigin` memeriksa BENTUK jalur (milik tenant asal) DAN keberadaan berkas (butir 13). (6) Rumus tunggal: `TransferLedgerState::GRANT_FINISHED` + `inGrantProcess()` + `InterTenantTransferBuilder::inGrantProcess()` (sama dengan literal kolom turunan, dijaga test), dan Tertahan Hibah di `isHeld()/isRowHeld()/heldStep()/held()` (Ditutup di Asal + `to_draft_id` terisi; langkah belum selesai = `terbit_di_tujuan`; Pinjam tidak berubah). (7) `InterTenantGrantException` renderable (konflik 409 / toast info: `grant_already_open`, `grant_already_closed`, `grant_already_cancelled`; sisanya 422 pada kolom `asset`/`to_tenant_id`/`ba_number`/`document`/`cancel_reason`); teks di `lang/id/validation.php` (`custom.inter_tenant_grant.*`) dan `ui.php` (`inter_tenant_grant.flash.*`). (8) Panjang `ba_number` (100) dan jalur berkas diperiksa layar/FormRequest (tahap rute); Grantor tidak memotong. (9) Test MySQL M40 sampai M49 (`InterTenantGrantConcurrencyTest`); M31 dan M39 diperbarui agar rollback melepas migrasi Hibah lebih dulu. (10) **Pertanyaan terbuka untuk pemilik (jangan diputuskan pelaksana):** tenant tujuan yang menjadi nonaktif ANTARA Diajukan dan BA final -- opsi A: BA final tetap lolos (hibah menunggu penerimaan); opsi B (default arsitek sekarang): BA final ditolak `target_tenant_unavailable`, karena Dihibahkan tidak dapat dibatalkan. (11) **Pertanyaan terbuka untuk pemilik:** (a) apakah aset berstatus Hilang boleh dihibahkan (kode mengizinkan sesuai BR-165 -- `mengunci_transaksi` tidak melarang; default arsitek, diuji); (b) larangan tanggal perolehan tidak lengkap juga berlaku pada opsi nilai A (default arsitek; aset impor hanya-tahun ditolak sampai dilengkapi); (c) potret nilai menyimpan nilai buku akuntansi dan pajak sebagai pembanding (default arsitek, G-97). (12) **Utang tercatat, bukan terlupa:** S1 -- invarian saat baris Buku dibuat (status awal, `ba_status`, kolom hasil kosong) belum dijaga di event `creating`; S2 -- di 5.6b `to_asset_id` harus aset milik `to_tenant_id` (belum ada penjaga); S8 -- di tahap rute bungkus `request`/`closeAtOriginWithUpload`/`cancel` dengan `ConcurrencyFailure::attempt()` (deadlock/lock-wait menjadi toast "coba lagi", bukan 500, pola G-134 butir 9). (13) `closeAtOrigin()` menolak jalur BA yang bukan `grants/{from_tenant_id}/{transfer_id}-...` atau berkasnya tidak ada; catatan riwayat status memakai teks `ui.inter_tenant_grant.history_note`. (14) Label `transfer_ledger.status.dibatalkan` dan opsi filter Status "Dibatalkan" ditambah di layar Buku (G-170 butir 13 lunas) |
| G-175 | Default arsitek tahap A3: backend HTTP (13 Okt 2026) | **Default arsitek (belum dikonfirmasi pemilik).** (1) Kapabilitas TANPA permission baru (matriks tetap 57/180; pemetaan seeder diverifikasi benar, tidak diubah): ajukan = `asset.grant.inter-tenant` (Admin, Inventaris); lihat/cetak BA dan sajian berkas = `asset.grant.inter-tenant` ATAU `asset.grant.sign` (Admin, Inventaris, Sie Sarpras, Romo); unggah BA final = `asset.grant.final.upload` (Admin, Inventaris); batal = `asset.grant.inter-tenant`. `AssetPolicy::grant` dan `InterTenantTransferPolicy` (`viewGrantDocument`, `uploadGrantDocument`, `cancelGrant`) memeriksa kapabilitasnya SENDIRI lalu sisi (hanya Hibah, hanya tenant asal). (2) Rute: `assets.grants.create/store`, `grants.show`, `grants.print`, `grants.document.store`, `grants.document.file`, `grants.cancellation.store`. Parameternya `{grant}` (BUKAN `{transfer}`: nama itu sudah dipakai rute `AssetTransfer`), diikat eksplisit ke Buku jenis Hibah milik tenant ASAL: tenant tujuan, tenant ketiga, baris Pinjam, dan id asing = 404; peran tanpa kapabilitas pada baris sisi asal = 403; tanpa tenant aktif pengikat mengalihkan ke pemilihan tenant. (3) Kolom galat alasan batal bernama `cancel_reason` (sama dengan Grantor), bukan `reason`. (4) Berkas BA SELALU diunduh (`Content-Disposition: attachment`, putusan 13 Okt 2026: sandbox CSP membuat Chrome tidak menampilkan PDF inline) lewat controller dari disk privat dengan `X-Content-Type-Options: nosniff`, `Cache-Control: private, no-store`, `Content-Security-Policy: default-src \'none\'; sandbox`; 404 bila tanpa berkas/bentuk jalur tidak cocok/berkas hilang. `document_path` tidak pernah dikirim ke prop. (5) Halaman: `assets/grants/create` (F08; `grant_blocked_reason` tanpa kunci dari `blockingReason`, `target_tenants` {id, code, name}, `defaults`), `grants/show` dan `grants/print` (F12; Buku daftar putih sisi asal, potret nilai, `signers` tiga kolom TTD dari lang, `can`, `max_kb`, `accepted_extensions`). Komponen React BELUM ada: test memakai `component(..., false)`; A4 WAJIB menghapus argumen `false` (tiga halaman). Cetak = halaman Inertia khusus tanpa dependensi baru. (6) Kondisi: `AssetGrantPayload` satu kueri per halaman (`inGrantProcess()` + `whereIn(from_asset_id)`; Detail/scan +1 eager tenant tujuan): Daftar Aset `conditions`, Detail `conditions`+`grant`+`can.grant`, kartu scan `conditions`; `transfer_id` dan `href` F12 hanya bagi pemegang `viewGrantDocument`. Filter `condition=grant_in_process` ditambah di `AssetListQuery` (opsi UI di A4). (7) F11: `TransferLedgerRowPayload::forOriginGrant/forDestinationGrant` literal terpisah, dipilih menurut `type`; sisi tujuan Hibah = kunci putih Pinjam tujuan persis (teruji dengan umpan); tautan terima / aset tujuan = PR-2. (8) S8 lunas untuk rute: `request`/`closeAtOriginWithUpload`/`cancel` dibungkus `ConcurrencyFailure::attempt()` (toast "coba lagi", 303; berkas dibuang). (9) `Route::bind('grant')` berlaku GLOBAL dan hanya mencari sisi ASAL: rute sisi tujuan (PR-2) WAJIB memakai nama parameter lain. |
| G-176 | Default arsitek tahap A4: layar React PR-1 (13 Okt 2026) | **Default arsitek (belum dikonfirmasi pemilik).** (1) SCR-F08 berupa HALAMAN dari tombol Hibahkan di Detail Aset (penyimpangan sadar dari wizard empat langkah, sepola G-109); langkah "Tinjau akibat" = panel penegas `bg-surface` pada halaman yang sama (bukan amber: penjelasan, bukan peringatan). (2) Tombol Hibahkan hanya bila `can.grant` dan tidak ada hibah berjalan; selama ada hibah, Detail Aset menampilkan panel hibah (tautan BA hanya bagi pemegang kapabilitas). Alasan terhalang tampil di F08 (bukan di Detail). (3) SCR-F12: Cetak membuka halaman cetak terpisah (`grants/print`) dengan CSS cetak `@media print` tanpa dependensi; blok unggah dan Batalkan dirender HANYA bagi yang berwenang DAN selama Diajukan (ST-P5: tidak dirender, bukan nonaktif). (4) Chip `grant_in_process` memakai ikon `FileSignature`, varian Tertahan `Hourglass` dengan kelas aksen yang sama dengan varian terlambat (FOUNDATION §5), teks pembaca layar `grant_in_process_held_sr`. (5) Tipe F11: `OutgoingGrantRow` (type hibah, kunci BA) ditambah ke gabungan `LedgerRow`; sisi tujuan Hibah memakai `IncomingRow` yang sama dengan Pinjam; petunjuk Tertahan Hibah `transfer_ledger.grant.held_hint`. (6) `conditions`, `grant`, dan `can.grant` opsional di tipe props Detail Aset/baris/kartu scan supaya test lama tidak berubah; server selalu mengirimnya. (7) Tidak ada anak menu baru; menu ponsel dan hasil filter tanpa aria-live tetap utang lama (G-170 butir 9 dan 14). (8) Tidak diverifikasi di peramban; yang terbukti: vitest komponen/halaman dan test HTTP/Inertia (`component()` kini memverifikasi berkas halaman). (9) **Utang tercatat (review akhir PR-1, 13 Okt 2026):** (a) tombol Hibahkan muncul juga untuk aset berstatus tak-dapat-dihibahkan; penolakan baru terlihat di F08 (pemilik mungkin lebih suka nonaktif beralasan seperti Pinjamkan); (b) `upload_max_filesize` dan `post_max_size` PHP server harus >= batas `config grant_document.max_kb` (catat untuk panduan pemasangan); (c) tautan berkas BA memakai string server (sepola `asset_href`); (d) berkas BA kini selalu diunduh, bukan ditampilkan inline (G-175 butir 4); (e) utang PR-2 tambahan ke G-166/G-174: wajib mengosongkan `to_draft_id` lewat Ledger saat draf penerima dibuang tanpa difinalkan (kalau tidak, baris Tertahan selamanya); menulis langkah `terbit_di_tujuan` + `selesai` dan menghapus draf dalam SATU transaksi; status `terbit_di_tujuan` tidak pernah disimpan (peta ditutup_di_asal -> selesai; teks `grant_document.state.terbit_di_tujuan` mungkin tak terpakai); `to_asset_id` harus aset milik `to_tenant_id`. |
| G-177 | Default arsitek PR-2 tahap B1: skema dan enum (13 Okt 2026) | **Default arsitek (belum dikonfirmasi pemilik).** (1) `assets.acquisition_source` ENUM -> string(30) NOT NULL lewat `->change()` (migrasi `2026_10_13_010001`); enum PHP `App\Enums\AcquisitionSource` (`pembelian`, `donasi`, `hibah_antar_tenant`) menggantikan konstanta `Asset::ACQUISITION_*` di SEMUA pemakai (wizard, Edit, impor, Daftar Aset, invoice, pabrik, test) dengan cast di model `Asset`; `AcquisitionSource::manual()` (hanya pembelian/donasi) untuk wizard/Edit/impor, `values()` untuk filter baca. (2) HASIL PERCOBAAN `->change()`: SQLite (`migrate:fresh` lewat seluruh test RefreshDatabase + `AcquisitionSourceMigrationTest`: nilai lama utuh, hibah diterima, down/up/down) TIDAK bermasalah; MySQL 8 (`inventory_yakobus_test`): `MODIFY` bersih, up/down/up DUA kali terbukti di M56 (nilai `pembelian`/`donasi` utuh, kolom kembali `enum` lalu `varchar(30)`); tidak perlu ALTER mentah per driver. (3) `down()` MENOLAK dengan RuntimeException berpesan jelas selama masih ada aset `hibah_antar_tenant` (tanpa itu MySQL strict hanya memberi galat 1265 samar dan SQLite menyimpan nilai tak sah; mutasi guard dicoba, M56 merah). (4) Kolom baru `asset_drafts.grant_transfer_id` (migrasi `2026_10_13_010002`): penanda draft penerima hibah, KOLOM bukan isi `payload` (payload ditimpa isian wizard tiap simpan; penanda tidak boleh dapat diubah petugas), CHAR(36) nullable TANPA kunci asing (sepola `to_draft_id`; kunci asing + UNIQUE membuat `down()` terbentur galat 1553), UNIQUE `asset_drafts_grant_transfer_unique` sebagai lapis terakhir "satu Buku paling banyak satu draft"; `down()` membuang draft penerima terbuka dan mengosongkan `to_draft_id` Buku. (5) `origin_asset_number` sudah ada (string 24): tanpa migrasi. **Tambahan 13 Okt 2026 (review tengah PR-2; tidak mengubah keputusan):** (S6) `down()` migrasi `2026_10_13_010002` membuang draft penerima yang masih terbuka tetapi MENINGGALKAN berkas foto yatim di `storage/app/public/asset-drafts/{id}` (menurut desain `down()` tidak menyentuh disk); dibersihkan manual bila `down()` sungguh dijalankan di lingkungan berdata. (S11) `->change()` kolom `assets.acquisition_source` di MySQL (`MODIFY`) menyalin seluruh tabel `assets`; catatan rilis: jalankan di luar jam sibuk dan pada tabel yang besar ukur lebih dulu. |
| G-178 | Default arsitek PR-2 tahap B2: kebijakan nilai aset hibah (13 Okt 2026) | **Default arsitek (belum dikonfirmasi pemilik); opsi B BELUM FINAL.** (1) `GiftValuationPolicy` (`original_cost`, `book_value`), `config('inventory.gift_valuation_policy')` dari env `GIFT_VALUATION_POLICY` (`.env.example` ditambah), `GiftValuationResolver::resolve(InterTenantGrantValuation, CarbonImmutable $receivedOn): GiftValuation` = SATU-SATUNYA tempat yang menghitung; objek nilai `GiftValuation` tak berubah. Kosong/tidak diisi = `original_cost`; nilai tak dikenal melempar `GiftValuationException` (galat keras, sepola `AssetUsageDataSourceException`); `openDraft` memanggil `policy()` supaya konfigurasi salah gagal SEBELUM petugas mengisi wizard. (2) OPSI A: salin apa adanya harga, biaya lain-lain, nilai perolehan, tanggal perolehan, umur ekonomis, kelompok pajak, DAN kedua nilai buku (null tetap null, tak pernah 0); umur sisa tidak disimpan (nilai buku saat ini selalu = nilai perolehan sampai penyusutan Fase 9). (3) OPSI B: nilai buku akuntansi menjadi harga dan nilai perolehan baru, biaya lain-lain NULL, nilai buku akuntansi baru = nilai perolehan baru, nilai buku pajak baru = nilai buku pajak asli, tanggal perolehan = tanggal finalisasi (hari kalender WIB), umur ekonomis = sisa umur dibulatkan KE ATAS dalam tahun kalender (kecil-nya n sehingga tanggal terima + n tahun tidak lebih awal dari tanggal perolehan asli + umur asli; bilangan bulat, tanpa pecahan; `addYearsNoOverflow` untuk 29 Feb), minimal 1; umur asli null memberi umur null; tanggal perolehan asli tak lengkap dengan umur terisi melempar galat (pengaju hibah sudah menolaknya). (4) Jawaban sebagian atas "tanggal yang dipakai" (G-97): untuk OPSI B tanggal terima = tanggal FINALISASI draft hibah (bukan unggah BA final maupun Ditutup di Asal); opsi A tidak memakai tanggal. (5) Tidak berlaku surut (hanya finalisasi sesudah konfigurasi diubah); kebijakan TIDAK dicatat per aset (pertanyaan terbuka G-168 butir 5 TETAP terbuka, tidak diisi diam-diam). (6) Nomor aset memuat tahun perolehan (`AssetNumberIssuer::numberYear`): opsi A membawa tahun perolehan ASAL (mis. `JP-070-000001-2024`), opsi B tahun terima; penomoran tidak diubah. Catatan tepi: tepat sekitar pergantian tahun, tanggal WIB bisa satu tahun di depan `now()` UTC yang dipakai penerbit nomor; penerbit lalu jatuh ke tahun pencatatan (BR-173), tanpa merusak. (7) Aset impor/tanpa tanggal lengkap tetap ditolak di pengajuan (G-174 butir 3). |
| G-179 | Default arsitek PR-2 tahap B3: proses terima (13 Okt 2026) | **Default arsitek (belum dikonfirmasi pemilik), KECUALI butir 2 yang DISETUJUI pemilik 19 Okt 2026 dan MENGGANTIKAN G-70 butir 1 untuk Terima Hibah (G-189 butir 3).** (1) `InterTenantGrantReceiver` (sisi tujuan; TenantContext = tujuan): `listIncoming()` (Hibah, tujuan = tenant aktif, status Ditutup di Asal; tertua di atas), `findIncoming()` (tanpa kunci), `openDraft()`, `discardDraft()`, `previewValuation()` (baca-saja untuk layar), `assertReceiverActive()`. Ledger tetap satu-satunya penulis Buku/langkah: `recordGrantDraftOpened`, `recordGrantDraftDiscarded`, `recordGrantReceived(locked, asetBaru, actorId)`; `assertAwaitingReceipt()` publik. (2) URUTAN KUNCI sisi tujuan MENYIMPANG dari rencana "draft -> Buku": Buku (X lewat kunci utama; id dari `transfer_number`/kolom draft, tanpa kunci rentang, G-123) -> draft (X) -> penghitung nomor tujuan (X) -> INSERT aset -> langkah -> UPDATE Buku -> DELETE draft; buka draft = Buku -> INSERT draft; buang draft = Buku -> draft. Alasan: buka draft harus mengunci Buku lebih dulu (draft belum ada), jadi urutan "draft -> Buku" di finalisasi berlawanan dengan buang draft dan terbukti deadlock 1213 pada mutasi M52. (3) `openDraft`: idempoten (draft ada -> draft SAMA, pointer `to_draft_id` diperbaiki bila basi; draft dibuang -> draft baru dan `to_draft_id` ditimpa); tolak bila Buku bukan Ditutup di Asal (`grant_not_awaiting_receipt` / `grant_already_received`, konflik 409/toast) atau tenant penerima nonaktif (`receiver_tenant_inactive`, 422; hibah menunggu, G-171 butir 9). Payload draft awal: `acquisition_source`, `origin_asset_number`, `origin_item_description` (rujukan baca-saja); TANPA Jenis Barang, Ruangan, Divisi. Simpan wizard untuk draft hibah membuang `acquired_*`, harga, biaya, umur, pajak, nota, Mitra, Donatur, `quantity`, `bulk_units` dan mempertahankan penanda. (4) `AssetFinalizer` (draft ber-`grant_transfer_id`): nilai, tanggal, umur, pajak, dan sumber DIABAIKAN dari wizard dan datang dari resolver; `origin_asset_number` = nomor asal; `acquisition_source = hibah_antar_tenant`; nota/Mitra/Donatur kosong; Input Massal ditolak (`quantity`/`bulk_units` prohibited); status awal Baik (BR-109); `AssetDraftRules::finalize($payload, grant: true)` hanya memeriksa Jenis Barang, Ruangan, Divisi, bentuk barang, Custom Field, dan foto wajib. Langkah `terbit_di_tujuan` + `selesai` berpasangan (pelaku = pengguna tujuan), Buku -> `selesai` dengan `to_asset_id`, `to_asset_number`, `to_room_text` (cuplikan "nomor · nama" ruangan aset baru) dan `to_draft_id` dikosongkan, DELETE draft: SATU transaksi; draft tiada -> `AssetDraftException::alreadyFinalized`. (5) Draft hibah dibuang HANYA lewat `discardDraft()` (rute `assets.drafts.destroy` memanggilnya dan dibungkus `ConcurrencyFailure::attempt()`); jalur lain yang menghapus draft (tidak ada saat ini) wajib ikut. (6) Penjaga model: `to_asset_id` harus aset milik `to_tenant_id` (S2 LUNAS; diuji di model dan di Ledger); penjaga sisi tujuan `InvolvesTwoTenants`/`guardUpdate` sudah mengizinkan kolom hasil dan TIDAK dilonggarkan (teruji ujung ke ujung). (7) UNIQUE `to_asset_id` dan UNIQUE langkah `terbit_di_tujuan` dipetakan ke `grant_already_received` (409), bukan 500 (M54a/M54b, M55). |
| G-180 | Default arsitek PR-2 tahap B3: Policy, rute, payload, menu (13 Okt 2026) | **Default arsitek (belum dikonfirmasi pemilik).** (1) `InterTenantTransferPolicy::receiveGrant`: `asset.manage` DAN `asset.bulk-draft`, hanya Hibah, hanya tenant TUJUAN, hanya status Ditutup di Asal (klik basi pada baris yang sudah Selesai = 403, bukan toast; keadaan balapan yang lolos Policy tetap dijawab konflik oleh penerima). Matriks tetap 57/180. (2) Rute: `GET grants/incoming` (`grants.incoming.index`, `can:asset.manage`) DAN `POST grants/incoming/{incoming}/receive` (`grants.incoming.receive`, `can:receiveGrant,incoming`), didaftarkan SEBELUM `grants/{grant}`. Parameter `{incoming}` (BUKAN `{grant}`) diikat lewat `Route::bind('incoming')` ke Buku Hibah yang MENUJU tenant aktif menurut `transfer_number` (id Buku tidak pernah dikirim ke tujuan); asal, tenant ketiga, Pinjam, dan nomor asing = 404; tanpa tenant aktif -> pemilihan tenant. Setelah Terima, redirect ke `assets.drafts.edit` (wizard Input Tunggal terisi). Halaman Inertia `grants/incoming` BELUM ada (B4). (3) Payload F13 (`IncomingGrantPayload`, literal): `transfer_number`, `asset_number` (nomor ASAL), `item_description`, `counterparty_code`, `status`, `closed_on` (tanggal WIB saja), `held`, `receive_href`, `draft_href`; tanpa id Buku, ruangan asal, catatan, kolom BA, alasan batal, pelaku, nilai. (4) Payload F11 sisi tujuan Hibah ditambah `receive_href`, `to_asset_number`, `to_asset_href` (dua terakhir terisi hanya sesudah Selesai; tautan ke aset MILIK SENDIRI bila `asset.view`); kunci Pinjam tujuan tidak berubah; test kunci persis + umpan diperbarui. (5) Menu: anak "Terima Hibah" (`incoming_grants`, `asset.manage`) di grup Pemindahan. (6) Edit Aset: untuk aset `hibah_antar_tenant`, kelompok sumber perolehan (+ nota/Mitra/Donatur) dan tanggal perolehan DIKUNCI: nilai sama lolos tanpa efek, nilai berbeda ditolak 422 dengan pesan `validation.custom.asset.restricted_by_grant` (aturan bentuk kelompok itu tidak dijalankan untuk aset hibah). |
| G-181 | PR-2 tahap B1-B3: hasil verifikasi, utang, dan yang belum diverifikasi (13 Okt 2026) | **Default arsitek (belum dikonfirmasi pemilik).** (1) Test baru: SQLite `GiftValuationResolverTest`, `AcquisitionSourceMigrationTest`, `IncomingGrantTest`; MySQL `GrantReceiverConcurrencyTest` M50 (dua penerima -> satu draft), M51 (dua finalisasi draft yang sama -> satu aset, satu pasang langkah), M52 (buang lawan finalisasi tanpa deadlock, dua arah), M53 (finalisasi hibah lawan biasa, nomor tanpa celah), M54a/M54b (UNIQUE `to_asset_id` dan langkah sebagai lapis terakhir + kontrol rollback), M55 (finalisasi gagal di tengah -> nomor mundur, Buku utuh, draft tetap), M56 (migrasi 5.6b up/down/up dua kali), M57 (finalisasi hibah lawan Admin ubah status). Aksi anak baru di `ConcurrencyActions`: `grant_open_draft`, `grant_discard_draft`, `raw_set_to_asset`, `raw_insert_receipt_step`. M31 dan M39 TIDAK perlu diubah (kedua migrasi baru tidak bergantung pada tabel Buku). (2) MUTASI (sementara, dikembalikan): M50 merah saat kunci Buku di `openDraft` dilepas (UNIQUE `grant_transfer_id` menjadi penahan terakhir); M52 merah (deadlock 1213) saat `discardDraft` mengunci draft sebelum Buku; M55 merah saat pemetaan UNIQUE dilepas; M54a/M54b merah (anak tidak tertahan) saat UNIQUE-nya dibuang dari migrasi; M56 merah saat penolakan `down()` dilepas. M51, M53, dan M57 menegaskan hasil akhir dan ketiadaan 1213 tetapi TIDAK punya mutasi yang bermakna (bukan klaim penjagaan tunggal). (3) Pertanyaan terbuka TETAP: kebijakan nilai per aset dan berlaku surut atau tidak (G-168 butir 5), konfirmasi Bendahara opsi A/B, tenant tujuan nonaktif antara Diajukan dan BA final (G-174 butir 10), aset Hilang boleh dihibahkan (G-174 butir 11). (4) Utang B4 (jangan dianggap selesai): halaman F13 `grants/incoming`, wizard draft hibah (bidang nilai/tanggal/umur/sumber dikunci atau disembunyikan, rujukan nomor/uraian asal, pratinjau nilai dari `previewValuation()` di C09), tampilan Edit Aset terkunci, teks `lang/id/ui.php` layar, tautan/rujukan ke aset di Detail Aset (`origin_asset_number`), dokumen akhir (PRD-05 §Terima Hibah, UI Blueprint SCR-F13/C04/C09, ROADMAP centang 5.6b, CLAUDE.md oleh sesi utama). (5) TIDAK diverifikasi: seluruh layar React (B4 belum dikerjakan; `npm run check` hanya membuktikan kode klien lama tidak rusak), perilaku di peramban, dan MySQL di luar `inventory_yakobus_test`. Daftar draft (`assets.drafts.index`) belum menandai draft hibah. **Pembaruan B4 (13 Okt 2026):** butir (4) dilunasi di B4 (lihat G-182) kecuali dokumen turunan PRD-05 §Terima Hibah, yang sudah diselaraskan di PR-1 tahap A0; CLAUDE.md diurus sesi utama. Butir (5): layar React kini ada dan diuji dengan vitest (bukan peramban). Butir baru: argumen `false` pada `assertInertia(..., false)` di `IncomingGrantTest` (menandai halaman `grants/incoming` belum ada) **sudah dihapus** di B4 dan diganti pemeriksaan komponen `grants/incoming`. |
| G-182 | PR-2 perbaikan review tengah dan tahap B4: layar, default, verifikasi (13 Okt 2026) | **Default arsitek (belum dikonfirmasi pemilik).** (1) **Perbaikan review tengah backend.** P1: `SaveAssetDraftRequest::prepareForValidation()` membuang `InterTenantGrantReceiver::IGNORED_PAYLOAD_KEYS` dan `acquisition_source` SEBELUM validasi untuk draft hibah, jadi wizard yang mengirim balik isian diabaikan (harga berformat salah, `acquisition_source=hibah_antar_tenant`) tidak lagi 422; penanda hibah dipertahankan dan nilai tak tersimpan (test HTTP). P2: test potret nilai hilang saat finalisasi (aset batal, nomor mundur, Buku dan draft utuh). S1: `openDraft()` memanggil `previewValuation()` sebelum menulis draft, jadi potret hilang, tanggal tidak lengkap, atau kelompok pajak tak dikenal gagal SEBELUM wizard diisi; `IncomingGrantController::receive` dan `AssetFinalizationController::store` menangkap `GiftValuationException` -> `report()` + toast galat `ui.inter_tenant_grant.flash.valuation_unavailable` (bukan 500; galat tetap tercatat). S2: jalur hibah `AssetFinalizationController::store` dibungkus `ConcurrencyFailure::attempt()` (toast "coba lagi"). S3: galat `receiver_tenant_inactive` (kunci `incoming`) tampil sebagai kotak `role="alert"` di bawah tombol Terima (F13 dan F11) dan sebagai daftar beralarm di C09. S5: **penjaga model** -- `AssetDraft` menolak `deleting` pada draft hibah (`LogicException`) kecuali di dalam `AssetDraft::discardingGrant()` yang hanya dipanggil `InterTenantGrantReceiver::discardDraft()`; finalisasi menghapus lewat kueri massal tanpa event sehingga tidak terganggu; **dipilih penjaga model (bukan hanya butir CLAUDE.md)** dan sesi utama disarankan menambah satu butir ke CLAUDE.md. S7: `GiftValuationResolver::taxGroup()` melempar `GiftValuationException::forUnknownTaxGroup` untuk kode tak dikenal (bukan `tryFrom` diam-diam). S10: `UniqueConstraintViolationException` pada INSERT draft di `openDraft` dipetakan ke draft yang sudah ada, atau 409 `grant_not_awaiting_receipt` bila tak terbaca (test dengan listener `creating`). (2) **Prop backend baru untuk B4** (daftar putih): `AssetDraftController` -> `draft.grant` (`GrantDraftSummary`: nomor perpindahan, nomor aset dan uraian asal, kode tenant asal, pratinjau nilai dari `previewValuation()`, `valuation_error`) dan `grant_from` per draft di SCR-C02; `AssetFinalizationController::show` -> `grant` dan `acquired_date` dari kebijakan nilai; `AssetEditController` -> `grant_locked`, `origin_asset_number`; Detail Aset -> `asset.origin_asset_number`; `TransferLedgerController` -> `can.receive_grant` (tautan balik ke F13). (3) **Layar:** `pages/grants/incoming.tsx` (SCR-F13), `components/grants/{receive-grant-button,grant-data-panel}.tsx`, perubahan MINIMAL `pages/assets/create.tsx` (blok Data hibah, isian terkunci disembunyikan dan dibuang di `transform`, langkah Nilai diganti pratinjau), `drafts/finalize.tsx`, `drafts/index.tsx`, `finalized.tsx` (tautan Buka Detail Aset), `edit.tsx` (sumber dan tanggal perolehan terkunci, nilai yang sama terkirim), `components/transfer-ledger/{ledger-table,types}.tsx|ts`, `pages/transfer-ledger/index.tsx`, `pages/assets/{show,index}.tsx`. Kunci teks baru: `grant_receive.*`, `grant_wizard.*`, `asset_edit.grant_locked*`, `asset_drafts.grant_badge`, `asset_finalize.result.open_detail`, `asset_detail.fields.origin_asset_number`, `transfer_ledger.receive_link`, `transfer_ledger.grant.{receive,receive_aria,receiving,open_to_asset}`, `inter_tenant_grant.flash.valuation_unavailable`. (4) **Default arsitek B4 (belum dikonfirmasi pemilik):** baris F13 berstatus Tertahan (draft sudah dibuka) menampilkan tautan "Lanjutkan Draft" (bukan tombol Terima) dan chip varian accent-700 (bukan amber); tombol Terima di SCR-F11 sisi tujuan adalah pengecualian atas "tanpa tombol" (ia membuat draft baru dan tidak mengubah baris Buku, S-04); label kebijakan nilai ("sementara, menunggu konfirmasi Bendahara" untuk opsi A, "belum final" untuk opsi B) tampil di pratinjau; pratinjau C04/C09 diberi catatan "nilai akhir dihitung ulang saat Finalkan" (penting untuk opsi B: tanggal = hari finalisasi); Finalkan dinonaktifkan bila nilai tak dapat dihitung; tautan "Terima Hibah" di header F11 hanya bagi pemegang `asset.manage`; filter Sumber perolehan Daftar Aset memuat Hibah antar tenant. (5) **Pertanyaan terbuka untuk pemilik (tidak diubah, default arsitek berlaku):** S4 klik basi pada baris Buku yang sudah Selesai dijawab 403 oleh Policy (default sekarang) atau sebaiknya konflik 409/toast info; S8 arti `useful_life_source`/`tax_group_source` untuk aset hibah (sekarang umur null -> default_kategori, dari potret -> label menurut kecocokan dengan default kategori tujuan); S9 opsi B mencampur dasar pajak dan akuntansi (nilai buku pajak asli disalin, harga = nilai buku akuntansi) -- tanyakan Bendahara sebelum opsi B diaktifkan. Semuanya tercatat di tabel "Keputusan yang masih ditunggu". (6) **Verifikasi (dilihat langsung):** `vendor/bin/pint --dirty` lulus; PHPStan 0 galat; `php artisan test --compact --exclude-group=mysql --fail-on-warning` 1939 tes (1938 lulus, 1 dilewati); grup `mysql` penuh SATU proses (`inventory_yakobus_test`) 89 tes lulus; `migrate:fresh --seed --force` di `inventory_yakobus_test` lalu 3 tenant / 7 role / 57 permission / 180 role_permissions; `npm run build`, `npm run check` (0 galat, 0 peringatan), `npm run types:check`, `npm run test` (67 berkas, 565 tes). **TIDAK diverifikasi:** perilaku di peramban (tidak ada peramban; tampilan, fokus, dan sentuhan 44px hanya diperiksa lewat vitest/DOM), basis data pengembangan `inventory_yakobus` (tidak disentuh), MySQL di luar `inventory_yakobus_test`, dan hasil CI. **Pembaruan review akhir PR-2 (13 Okt 2026):** (P1) `InterTenantGrantReceiver::discardDraft()` kini mengembalikan `bool` (true hanya bila benar-benar menghapus); `AssetDraftController::destroy` hanya menghapus folder foto `asset-drafts/{id}` dan memberi toast sukses bila true, bila false toast info `ui.asset_drafts.flash.already_gone` dan folder TIDAK disentuh (menutup balapan Buang lawan Finalkan yang bisa menghapus foto yang sudah dipindah ke aset). (S1) Baris F11 sisi tujuan yang Tertahan (draft sudah dibuka) tidak lagi menampilkan tombol Terima, melainkan tautan "Lanjutkan di Terima Hibah" ke F13 (dipilih karena paling sederhana, tanpa menambah `draft_href` ke daftar putih Buku). (P4) Teks pengantar nilai dipecah per kebijakan (`grant_wizard.value_intro.{original_cost,book_value}`), dipilih dari `valuation.policy` server. (S3) Chip Tertahan satu komponen (`HeldChip`, dipakai F11 dan F13). (S4) Kunci lang tak terpakai dihapus. (S6) Lencana draft hibah dengan kode kosong menampilkan "Hibah". (Pengamatan AssetInvoiceTest) Jalur hibah dan penjaga baru tidak menulis ke penyimpanan invoice: finalisasi hibah tidak menyalin invoice, `InvoiceFiles::releaseIfUnused` hanya membaca `asset_drafts.payload`. Dugaan kuat penyebab dua kegagalan sesaat: `Storage::fake('local')` memakai satu direktori bersama `storage/framework/testing/disks/local` yang DIHAPUS tiap `fake()`, sehingga dua proses test yang berjalan bersamaan (mis. run SQLite penuh tumpang tindih dengan run lain) saling menghapus berkas invoice; tidak direproduksi, tes tidak diubah. |
| G-183 | Checkpoint 5.7 TAHAP BACKEND: SCR-D02 layar lapangan, tab Daftar Aset E03, tujuan terisi, kembali setelah login (14 Okt 2026, issue #181) | **Keputusan pemilik (14 Okt 2026):** Q1 aset yang sudah keluar (`master_statuses.dihitung_aset_aktif = false`: Dihibahkan, Dihapus, Nonaktif (Diganti), dan status buatan Admin berpenanda sama; dasar PENANDA, bukan nama, BR-165) tampil TERPISAH: daftar utama hanya `dihitung_aset_aktif = true`, bagian "Sudah keluar (arsip)" dengan jumlahnya; Q2 tombol "Tambah Aset di Ruangan Ini" bagi pemegang `asset.manage` (`assets.create?location_id=`, divalidasi terhadap pilihan wizard); Q3 tamu yang membuka QR ruangan kembali ke URL itu setelah login dan memilih tenant (tingkat A). **Default arsitek, DISETUJUI pemilik 19 Okt 2026 (kelompok K5, 5.7; G-189 butir 5):** (1) `App\Support\Assets\AssetListRowPayload` memuat bentuk baris Daftar Aset (15 kunci termasuk `conditions`, dipindahkan apa adanya dari `AssetController::row()`), dipakai Daftar Aset, D02, dan E03; perilaku Daftar Aset tidak berubah. (2) `AssetTransferOptions::destinationBlockedReason(Location)` -> `destination_unavailable` / `destination_placeholder` / null: aturan kedua di kelas pilihan sepola G-112, predikat sama dengan `rooms(null)` dan `AssetMover` (AssetMover TIDAK diubah); Lokasi Utama nonaktif tidak menolak (sama dengan penulis). Teks layar `ui.room_qr.move_here.blocked_inactive`/`blocked_placeholder`. (3) `QrRoomController::show` merender `qr/room`; `{room}` menjadi string (bukan binding model) supaya middleware `tenant` mengalihkan tamu/tanpa tenant lebih dulu; 404 tetap untuk Lokasi Utama, ruangan dibuang, ruangan tenant lain (C27). Props daftar putih: `room` {id, room_number, name, main_location_name, photo_url, is_active, is_unknown_placeholder}, `characteristics`, `assets`, `archived`, `can` {view_assets, move_here, scan, add_asset}, `move_here_blocked_reason`; `assets`/`archived` null dan TANPA kueri aset bila tanpa `asset.view` (G-116). Daftar aktif 25 per halaman urut nomor aset; arsip satu halaman maksimum 50 baris + `count` + `truncated`. Tombol Mulai Audit nonaktif beralasan (BR-58, Fase 7). (4) E03 (`RoomController::show`): `assets` (halaman pertama saja, tautan paginasi null) + `archived` + `can.view_assets`; tab = 25 baris + tautan Daftar Aset; `AssetListQuery::paginateForRoom()` + `RoomAssetsPayload` satu-satunya perakit. (5) `BulkTransferController::create`: `?to=` -> `preset_destination` {id, label} hanya bila ada di `options.rooms`; selain itu null; baris keranjang yang sudah di ruangan tujuan tetap harus dikeluarkan (semantik F03 tak berubah); `store()` tidak berubah. (6) Wizard `assets.create`: `?location_id=` -> `preset_location_id` hanya bila ada di pilihan ruangan wizard, hanya Input Tunggal baru; selain itu null (`assets.create` juga mensyaratkan `asset.bulk-draft`; ketiga peran pemegang `asset.manage` memegangnya). (7) **Kembali setelah login:** BUKAN `url.intended` Laravel (Fortify mengonsumsinya saat login sebelum pemilihan tenant, `intended()` memercayai URL apa pun, dan nilainya bisa terisi dari halaman mana pun). `RequireTenantContext` memanggil `PendingRoomDestination::remember()` tepat sebelum mengalihkan ke pemilihan tenant: hanya GET biasa (bukan AJAX/JSON/Inertia) pada rute `qr.rooms.show` dengan UUID sah, yang disimpan hanya ID ruangan + waktu di session server (kedaluwarsa 30 menit; permintaan lain tidak menghapusnya). `TenantSelectionController::store` memanggil `pull()` setelah tenant ditetapkan: tujuan divalidasi ulang (UUID, belum kedaluwarsa, `location.view` di tenant baru, ruangan ada di tenant baru lewat TenantScope), alamat akhir dibangun dari `route('qr.rooms.show')`, kunci dihapus; gagal validasi -> dashboard (bukan 404); pindah tenant lewat switcher (tenant sudah aktif) selalu dashboard. (8) `RoomController::index` memakai `isUnknownPlaceholderRoom()` (G-108 sebagian lunas); hitungan "Jml. Aset" tidak berubah. (9) Kunci teks baru `room_qr.*` (digabung ke grup E07 yang sudah ada), `room_assets.*`, `movement_bulk.preset_notice`/`preset_back`; `rooms.assets_placeholder` dan grup `qr_room_placeholder.*` DIPERTAHANKAN sampai tahap layar menghapusnya bersama `pages/qr/room-placeholder.tsx` dan `rooms/show.tsx` yang memakainya. (10) Test lama: `RoomDetailTest` memeriksa `qr/room` dengan `component('qr/room', false)` (halaman React belum ada; tahap layar WAJIB menghapus argumen `false`). (11) Tidak ada migrasi, penulis, kunci, atau test MySQL baru. **Belum diverifikasi:** perilaku di peramban; tahap layar; CI. **KOREKSI review akhir 5.7 (14 Okt 2026), menggantikan butir (7) di atas soal jenis permintaan:** `PendingRoomDestination::remember()` TIDAK lagi menolak `ajax()` dan `X-Inertia`, karena login Inertia di peramban (`<Form>`: POST XHR berheader `X-Inertia` dan `X-Requested-With`) membuat Fortify mengalihkan ke tautan QR yang diikuti XHR berheader sama, sehingga tujuan tidak tersimpan; test T30 semula lulus palsu karena tanpa header itu. Yang tetap ditolak: bukan GET, `expectsJson()`, reload parsial Inertia (`X-Inertia-Partial-Data`/`-Component`), dan prefetch (`Purpose`/`Sec-Purpose`). Keamanan tetap: hanya UUID dari parameter rute `qr.rooms.show` yang disimpan, divalidasi ulang di `pull()`, dan alamat akhir kini RELATIF dari `route(..., absolute: false)`. Test baru T30b (alur XHR Inertia) dan T33 diperluas. **Alur peramban sungguhan masih perlu dicoba manual.** |
| G-184 | Checkpoint 5.7 TAHAP LAYAR: SCR-D02 `qr/room`, tab Daftar Aset E03, preset F03 dan wizard (14 Okt 2026, issue #181) | **Semua butir di bawah semula DEFAULT ARSITEK; DISETUJUI pemilik 19 Okt 2026 (kelompok K5, 5.7; G-189 butir 5) SELAIN butir 13 (aset baru di ruangan placeholder), yang TETAP PERTANYAAN TERBUKA; keputusan pemilik tetap Q1 sampai Q3 di G-183.** (1) Urutan ponsel: header (nomor bermono, nama, Lokasi Utama, foto lewat `ZoomablePhoto`, teks "Nonaktif") -> catatan placeholder (panel penegas `bg-surface`) -> bar aksi -> karakteristik (kartu di ponsel, tabel di desktop) -> daftar aset -> arsip. (2) Panel "Pindahkan Aset ke Ruangan Ini" (`MoveHerePanel`) hanya dirender bila `can.move_here` (wewenang: tidak dirender); keranjang dibaca lewat `useMoveCart`; keranjang kosong = tombol `aria-disabled` + `aria-describedby` ke petunjuk "scan aset lalu tambahkan ke keranjang, kemudian buka halaman ini lagi" + tautan Pindai bila `can.scan`; `move_here_blocked_reason` dari server = tombol nonaktif + alasan (tanpa tautan Pindai); keranjang berisi = tautan ke `movements.bulk.create` dengan `ids[]` dan `to=<ruangan>`. (3) Tambah Aset di Ruangan Ini (`can.add_asset`): tautan `assets.create?location_id=`; ruangan nonaktif = nonaktif beralasan (S-01), bukan disembunyikan; ruangan placeholder tetap aktif karena wizard memuatnya (butir 13). (4) Mulai Audit Ruangan Ini dirender tanpa bendera wewenang (seperti E03) dan SELALU nonaktif beralasan (BR-58, Fase 7). (5) Daftar aset: `AssetTable` tanpa pilih-banyak, `sortable=false`, `showRoom=false` (prop baru; bawaan true, perilaku SCR-C01 tidak berubah; `selectedIds`/`onToggle`/`onTogglePage`/`sort`/`dir`/`onSort` kini opsional); paginasi sebelumnya/berikutnya dari `prev_url`/`next_url` (tombol `aria-disabled` di ujung); keadaan kosong (ST-P1, S-02) menyebut tombol Tambah Aset hanya bagi pemegang `asset.manage`, selain itu menyebut bahwa aset muncul setelah dicatat atau dipindahkan. (6) Arsip "Sudah keluar (arsip) · n": tertutup bawaan (`aria-expanded=false`), tabelnya baru dirender saat dibuka, tidak dirender sama sekali bila `count` = 0, `truncated` = teks "ditampilkan n pertama". (7) Peran tanpa `asset.view` (`assets` null): seluruh blok aset dan arsip tidak dirender; D02 tetap menampilkan tautan "Detail Ruangan"; tab Daftar Aset E03 disembunyikan. (8) E03: tab memakai `RoomAssetList` (halaman pertama saja) dengan tautan "Lihat semua di Daftar Aset" (`assets.index?room=`) hanya bila total melebihi baris yang dimuat. (9) SCR-F03: `preset_destination` mengisi "tujuan semua"; pilihan awal baris yang bisa dipindah dan berlokasi berbeda DITURUNKAN saat render (bukan disalin ke state), jadi baris yang dimuat belakangan ikut terisi dan pilihan pengguna menang; baris yang sudah di ruangan tujuan tetap kosong; alasan tidak pernah bawaan (BR-141); muat ulang membawa `to`; pemberitahuan + tautan "Kembali ke halaman ruangan" (`qr.rooms.show`). (10) Wizard `assets.create`: `preset_location_id` mengisi Ruangan awal hanya untuk wizard baru Input Tunggal (draft apa pun mengabaikannya; Input Massal tidak punya field Ruangan tunggal). (11) Kunci teks: `room_qr.*` (sisa grup E07), `room_assets.*` (dipakai bersama D02 dan E03; kunci `room_qr.assets.*`/`room_qr.archived.*` dari tahap backend dibuang karena ganda), `movement_bulk.preset_*`; `rooms.assets_placeholder` dan `qr_room_placeholder.*` dihapus. (12) Test: vitest `qr/room.test.tsx` (V01-V07, V11, V12, paginasi), `components/rooms/move-here-panel.test.tsx` (V04), `locations/rooms/show.test.tsx` (V10), tambahan di `asset-table.test.tsx` (V08), `movements/bulk.test.tsx` (V09), `assets/create.test.tsx` (V13); PHP: argumen `false` pada `component('qr/room')` dihapus, asersi T28 dibalik (kunci lama kini tidak ada). (13) **PERTANYAAN TERBUKA untuk pemilik:** bolehkah aset baru dicatat di ruangan placeholder ("Tidak Diketahui")? Dokumen tidak menjawab (BR-159 hanya soal migrasi). Perilaku sekarang: `AssetWizardOptions` memuat ruangan placeholder dan `presetLocation()` menerima id-nya, jadi tombol Tambah Aset di D02 tetap aktif untuk placeholder. (14) Koreksi review akhir: tujuan setelah login tersimpan juga pada navigasi Inertia biasa (lihat KOREKSI di G-183); alur peramban sungguhan masih perlu dicoba manual. (15) Jalur `EnsurePasswordChanged` BELUM ditelaah terhadap Q3 (tujuan QR bila pengguna wajib ganti kata sandi dulu); tinjau di 5.8a (**DITELAAH di 5.8a, 14 Okt 2026: perilaku sekarang dikunci F5-T9, lihat G-185 butir 4**). (16) Urutan karakteristik ruangan kini `created_at` lalu `id` (stabil di MySQL). **Belum diverifikasi:** perilaku di peramban (tata letak ponsel nyata, kontras tema gelap), `migrate:fresh --seed`, test MySQL, CI. |
| G-185 | Checkpoint 5.8a: keputusan kerja, default, dan pertanyaan terbuka (14 Okt 2026, issue #183) | **Butir 4 (P2-a), 6 (P3), dan 7 (P4) adalah KEPUTUSAN PEMILIK 14 Okt 2026 ("setuju semua saran"); butir lainnya (1, 2, 3, 5, 8, 9) semula DEFAULT ARSITEK dan DISETUJUI pemilik 19 Okt 2026 (kelompok K5/K6, 5.8a; G-189 butir 5); butir 10 TETAP menunggu pemilik. Pertanyaan yang belum pernah diputuskan: apakah catatan pinjam dibawa ke kolom `note` Buku sisi asal (butir 10).** (1) Trait baru `Tests\Concerns\BuildsIntegrationFlow` (salinan perkakas `Fase4IntegrationTest`: login sungguhan, pilih tenant, aset lewat wizard, pengguna ber-role seed); hanya dipakai `Fase5IntegrationTest`, `Fase4IntegrationTest` TIDAK direfaktor. (2) Waktu dibekukan pada 2026-10-15 03:00 UTC (10:00 WIB); keterlambatan lewat `travelTo`; `gift_valuation_policy = original_cost` dan `Storage::fake('local')` dikunci di `setUp`. (3) Satu PR untuk seluruh 5.8a, termasuk test di luar berkas integrasi: `AssetTransactionConditionsCallersTest` (baru), `UsageSourceCoverageTest` (F5-T7a), `RoomQrPageTest` (F5-T10). (4) **P2-a, KEPUTUSAN PEMILIK 14 Okt 2026; perilaku sekarang dikunci (menutup G-184 butir 15):** pengguna `must_change_password` yang membuka QR ruangan sebagai tamu lalu login dialihkan ke Ubah Kata Sandi (`EnsurePasswordChanged` jalan di grup `web`, SEBELUM middleware `tenant`), jadi tujuan QR TIDAK diingat (session tidak memuat `pending_room_destination`); sesudah kata sandi diganti dan tenant dipilih, tujuannya dashboard. Berlaku untuk permintaan polos dan XHR Inertia (pelajaran T30b 5.7). Bila kelak pemilik ingin tujuan QR diingat (P2-b), ubah kode dan F5-T9 bersama. (5) Test mengunci default arsitek lain DENGAN komentar di tempatnya, bukan sebagai keputusan pemilik: Terima ulang pada baris Buku yang sudah Selesai dijawab 403 (S4, G-182 butir 5; F5-T3 langkah 7). (6) **P3, KEPUTUSAN PEMILIK 14 Okt 2026:** meminjamkan aset yang hibahnya masih Diajukan TIDAK diubah dan TIDAK dikunci test mana pun. (7) **P4, KEPUTUSAN PEMILIK 14 Okt 2026:** butir terbuka lama tetap pada defaultnya yang berlabel (tabel "Keputusan yang masih ditunggu" tidak berubah selain baris 5.8a). (8) Daftar ulang kandidat 5.8b (semua klaim "bersamaan"; G-166 butir 6, 7, 9) ada di baris 5.8b. (9) **K5 dicatat sebagai utang kecil, tidak disentuh:** komentar `routes/web.php` ±baris 464-467 masih menulis "Isinya sementara 'segera hadir'" padahal `qr.rooms.show` sudah halaman lapangan penuh sejak 5.7; rapikan di checkpoint yang boleh menyentuh kode (5.8a tanpa kode produksi). **DITUTUP di 5.8c (15 Oktober 2026, G-188): komentar diperbarui, hanya komentar.** (10) **MASIH MENUNGGU PEMILIK (default arsitek):** catatan pinjam dibawa ke kolom `note` Buku sisi asal atau tetap hanya di `asset_loans.note` (default: tetap hanya di peminjaman; F5-T2 mengunci `note` Buku null sebagai perilaku sekarang, bukan keputusan; bila diputuskan lain, test diubah secara sadar). |
| G-186 | Checkpoint 5.8a: hasil, temuan, bukti merah, dan yang tidak diverifikasi (14 Okt 2026, issue #183) | **Tafsir temuan DISETUJUI pemilik 19 Okt 2026 (kelompok K6, 5.8a; G-189 butir 5; semula default arsitek), KECUALI pertanyaan catatan pinjam ke Buku (butir 2a = G-185 butir 10) yang TETAP terbuka.** (1) **Tahap 0 (basis 5.7, sebelum menulis test):** `migrate:fresh --seed --force` di `inventory_yakobus_test` lalu 3 tenant / 7 role / 57 permission / 180 `role_permissions`; grup `mysql` penuh SATU proses 89/89 lulus (±486 detik). Ini menutup "belum diverifikasi" `migrate:fresh --seed` dan test MySQL milik 5.7. (2) **Temuan, bukan bug terbukti:** (a) kolom `note` baris Buku sisi asal (F11) TIDAK diisi pencatatan pinjam: catatan pinjam hanya tinggal di `asset_loans.note` (tampil di F05 dan Detail Aset), sehingga `note` F11 selalu null untuk baris dari `AssetLoanRecorder`; dokumen tidak menjawab apakah catatan harus dibawa ke Buku (BR-145 membatasi sisi tujuan saja); F5-T2 membuktikan penanda catatan tampil di F05 sisi asal dan tidak bocor ke tujuan, tanpa mengunci `note` F11. (b) Bahaya test: bila Vite dev server (SSR Inertia) menyala di mesin pengembang, badan HTML (`getContent()`) respons halaman Inertia dapat berasal dari render SSR lain (terbukti: badan HTML memuat tenant SY pada permintaan tenant JP) sedangkan objek halaman (`viewData('page')`) benar; test integrasi karena itu memeriksa kebocoran lewat objek halaman, bukan badan HTML. **UTANG TERBUKA, WAJIB ditelaah sebelum Gate 5.9 (bukan lagi "dugaan dev saja"):** (i) SSR dimatikan di test lewat `TestCase::setUp()` (`config(['inertia.ssr.enabled' => false])`, seluruh suite) supaya `public/hot` tidak memengaruhi test; (ii) `config/inertia.php` memakai `ssr.enabled => true` (bundle dikomentari) dan `package.json` punya `build:ssr`: BELUM DIKETAHUI apakah produksi memakai SSR; (iii) temuan: badan HTML memuat tenant SY pada permintaan tenant JP saat dev server menyala, padahal `viewData('page')` benar. Telaah: tentukan apakah produksi memakai SSR dan apakah badan HTML SSR bisa memuat data tenant lain (keadaan lintas permintaan di server SSR, cache, atau proses Node yang dibagi); buktikan tidak ada keadaan lintas permintaan, atau perbaiki SEBELUM SSR produksi dinyalakan. Belum ada bukti ke arah mana pun: bukan bug yang terbukti di produksi, bukan pula dinyatakan aman. **[DITUTUP di 5.8c, 15 Oktober 2026, G-188: penyebab di test dibuktikan (`SsrState` scoped menyimpan render pertama), dan SSR dimatikan lewat `INERTIA_SSR_ENABLED=false` (keputusan pemilik).]** (c) `where tenant_id` di `AssetLoanRecorder::assertBorrowerUsable` bukan penjaga tunggal: melepasnya saja TIDAK merahkan F5-T5 karena `TenantScope` menjadi lapis kedua (pertahanan berlapis, ADR-0001). (3) **Bukti merah lewat mutasi sementara (lokal, tidak di-commit, dikembalikan dan dibuktikan identik dengan `cmp`; `git status` tanpa perubahan di `app/`, `routes/`, `database/`):** F5-T1: `cancelTransfer` tanpa mengembalikan `location_id` -> merah di langkah 2; `blockingReason` melewati `is_on_loan` -> merah di langkah 6 (302, diharapkan 422). F5-T2: `forDestination` menambah `note` -> merah (himpunan 10 kunci). F5-T3: `GiftValuationResolver` selalu opsi B -> merah di langkah 4; `markGrantedInterTenant` dilewati -> merah di langkah 3 (DIHIBAHKAN diharapkan, BAIK). F5-T4: `asset.loan.record` dilepas dari Sie Sarpras -> merah hanya untuk data set `sarpras` (empat ketidakcocokan pintu pinjam dan kembali). F5-T5: kueri Peminjam tanpa `TenantScope` dan tanpa `where tenant_id` -> merah (penjaga model ADR-0001 melempar); hanya melepas `where tenant_id` -> tetap hijau (butir 2c). F5-T6: `isInActivePurchaseOrder` dilewati di `AssetLoanRecorder` -> kasus PO merah (302, diharapkan 422); kasus Pemindahan Massal pada Periode Stock Opname (ditambah di review akhir): `runningAuditPeriodId` diabaikan di `AssetMover::moveOne` (`$periodId = null`) -> kasus massal merah (alasan penolakan kosong, aset berpindah) dan kasus pindah tunggal ikut merah. F5-T3 (review akhir): pengajuan hibah kedua ditolak 409 `grant_already_open` dan baris Buku tetap satu; melepas `InterTenantGrantor::blockingReason` (cabang `otherOpenGrant`) SAJA tetap hijau karena UNIQUE `itt_open_grant_asset_unique` menjadi lapis terakhir (dipetakan ke alasan yang sama); melepas cabang itu DAN mengubah UNIQUE menjadi indeks biasa -> merah (302, diharapkan 409); keduanya dikembalikan dan `cmp` identik. F5-T7: `whereNull` jalur Peminjam dihapus -> alur HTTP merah setelah pengembalian (warning, diharapkan success) dan F5-T7a merah. F5-T8: `loans.index` memakai `can:movement.lihat` -> merah. F5-T9: `EnsurePasswordChanged` selalu meneruskan -> kedua data set merah (tujuan QR tersimpan, dialihkan ke pemilihan tenant). F5-T10: `photos` dan `openLoan` dibuang dari `AssetListQuery::baseQuery()` -> T13 (43 lawan 23 query) dan T13b (D02: 76 lawan 36) merah. **Tidak dimutasi:** hitungan "tepat empat" F5-T7a (butuh migrasi baru) dan jalur arsip secara terpisah dari baris aktif (satu mutasi mengenai keduanya). (4) **Bukti akhir:** SQLite `php artisan test --compact --exclude-group=mysql --fail-on-warning` 2016 test (2015 lulus, 1 dilewati: `DashboardDataSourceResolutionTest`, ADR-0004), 21 test baru; PHPStan 0 galat; Pint (hanya urutan impor di berkas baru) dan `npm run check` hijau. (5) **TIDAK diverifikasi:** perilaku di peramban sungguhan; CI; `npm run build`; seluruh test 5.8a berjalan di SQLite memori (klaim "bersamaan" dan kunci baris MySQL ada di 5.8b); jalur login-lalu-QR dengan header peramban hanya lewat client test (bukan Inertia sungguhan). (6) **Cakupan F5-T8 (review akhir):** test memindai KODE BERTITIK pada middleware `can:` di rute; sekitar 12 pemakaian `can:` lain adalah Policy (`recordLoan`, `move`, `grant`, `viewGrantDocument`, `uploadGrantDocument`, `cancelGrant`, `receiveGrant`, dst.) yang kode kapabilitas di dalamnya TIDAK dipindai statis; ditutup secara perilaku oleh F5-T4. **Utang (kandidat penjaga statis):** pindai literal `'x.y'` di `app/Policies` terhadap tabel `permissions`. (7) **Jangan menulis di Gate** bahwa `where tenant_id` "terbukti dijaga test": `TenantScope` adalah lapis kedua pada F5-T5 (butir 2c). Daftar `doorGroups()` di F5-T4 adalah TAFSIR dari kode dan seeder, bukan kutipan PRD-10 (kesesuaian seeder dengan PRD dijaga `PermissionMatrixSeedTest`). |
| G-187 | Checkpoint 5.8b: hasil, bukti merah, temuan, dan yang tidak diverifikasi (14 Okt 2026, issue #185) | **Label:** perbaikan `waitUntilBlocked` (K1), cakupan M58/M58c/M59, dan butir G-166 butir 6 (diterima sebagai utang) adalah ARAHAN/KEPUTUSAN yang disampaikan sesi utama dari pemilik 14 Okt 2026; M60 ("M23 versi pinjam") dan M61 (pengikat rute huruf besar/kecil) semula **default arsitek** dan DISETUJUI pemilik 19 Okt 2026 (kelompok K6, 5.8b; G-189 butir 5); butir 9 G-166 ditutup sebagai default arsitek dan TETAP berlabel itu (tidak termasuk kelompok yang disetujui). TANPA kode produksi: tidak ada perubahan di `app/`, `routes/`, `database/`, `lang/`, `resources/`, `config/`, `bootstrap/` (hanya `tests/` dan `docs/`, dibuktikan `git status`); TIDAK ada bug produksi yang ditemukan. (1) **Tahap 0 (basis 5.8a):** `migrate:fresh --seed --force` di `inventory_yakobus_test` lalu 3 tenant / 7 role / 57 permission / 180 `role_permissions`; MySQL lokal 8.0.30, akun `root` memegang hak PROCESS (`INNODB_TRX` terbaca), `innodb_deadlock_detect = 1`, isolasi REPEATABLE-READ; grup `mysql` penuh SATU proses 89/89 lulus, 0 dilewati, 8 menit 14 detik. (2) **K1:** `RunsConcurrentWorker::waitUntilBlocked` kini hanya menghitung `LOCK WAIT` dari sesi yang memakai database uji (`INNODB_TRX.trx_mysql_thread_id` digabung `PROCESSLIST.ID`, `PROCESSLIST.DB` = nama database uji), sehingga `LOCK WAIT` milik proses lain di server yang sama tidak lagi menipu hitungan (menutup G-140 butir 10 untuk bagian itu). Sesudah perubahan: grup `mysql` 89/89 lulus (8 menit 11 detik). **Tidak diuji langsung** bahwa lock wait di database LAIN memang tidak terhitung (tidak ada sesi di database kedua yang dicoba); yang terbukti hanya bahwa semua test lama tetap hijau. (3) **Test baru** (semua `#[Group('mysql')]`, pekerja dimulai satu per satu dan DITUNGGU tertahan; aksi baru `update_borrower` di `ConcurrencyActions` menjalankan `InternalBorrowerTenant` yang sama dengan `SaveBorrowerRequest` lalu `update()`): **M58** (`InterTenantLedgerConcurrencyTest`, DataProvider dua data set; PENJAGA): penahan mengubah baris Peminjam Internal (menuju JP) tanpa commit, pencatat pinjam ditunggu tertahan, lalu penahan commit; `cabut_internal` -> peminjaman biasa (1 peminjaman terbuka, 0 baris Buku, penghitung tetap 0, `is_on_loan` true), `nonaktif` -> `borrower_unavailable` (0 peminjaman, 0 baris Buku, `is_on_loan` false). **M58c** (OBSERVASI celah G-166 butir 6): `record_loan` Internal tertahan di penghitung sambil memegang kunci bersama Peminjam, `update_borrower` (cabut penanda) lolos aturan karena peminjaman belum commit tidak terlihat, lalu tertahan; sesudah commit KEDUANYA berhasil, satu peminjaman terbuka, satu baris Buku menuju JP, `borrowers.internal_tenant_id` = NULL (celah diamati); KONTROL: `update_borrower` berurutan (null -> AG) ditolak `has_open_loans`, membuktikan aksi menjalankan aturannya. Bila pemilik kelak menutup celah, harapan dibalik. **M59** (OBSERVASI jalur cadangan penghitung pergantian tahun, G-166 butir 7; skip bila tanpa hak PROCESS atau `innodb_deadlock_detect` bukan 1): dua pencatat `record_open_without_prepare` tertahan di kunci celah baris penghitung yang belum ada (penahan `FOR UPDATE` lewat `(tenant_id, year)`), lalu saling menunggu kunci sisip: tepat satu selamat dengan nomor `SY-BP-2026-0001`, satu jadi korban `40001` / 1213 (`INSERT IGNORE` penghitung; jenis yang dikenali `ConcurrencyFailure`), penghitung satu baris `last_number` 1, satu baris Buku. Identitas korban tidak ditegaskan (teramati W2). Deadlock TERBENTUK seperti diperkirakan; tidak ada harapan yang dilonggarkan. **M60** (`AssetLoanConcurrencyTest`, OBSERVASI "M23 versi pinjam", G-140 butir 9): penahan mengunci Ruangan tujuan; batch B1 [A1,A2], edit status E, pencatat pinjam R pada A2 dimulai berurutan dan masing-masing DITUNGGU tertahan; tepat satu korban, data utuh (baris riwayat = aset yang pindah, lokasi = tujuan riwayat terakhir, paling banyak satu peminjaman, `is_on_loan` A2 mengikuti, nama status mengikuti nasib E), dan bila R dan B1 sama-sama selamat A2 ditolak `on_loan` oleh B1. Teramati di 5 jalan berturut-turut (satu sendiri, tiga ulang, satu dalam grup penuh): korban SELALU E (edit Admin, `process_failure`), B1 memindahkan A1 dan menolak A2 `on_loan`, R berhasil; identitas korban tetap tidak ditegaskan (pilihan InnoDB). **M61** (`TenantBindingMySqlTest`, tiga test, default arsitek, pola M6, `withoutVite()`): (a) tenant JP dan AG membuka `{grant}` milik SY dengan UUID huruf BESAR, UUID asli, dan UUID acak = 404 yang sama (juga `print`); (b) tenant AG dan SY membuka `{incoming}` dengan nomor huruf kecil/asli milik baris SY -> JP = 404 dan tidak ada draft lahir; (c) `{loan}` milik aset lain dengan UUID huruf besar/asli/acak = 404 (`scopeBindings`) dan peminjamannya tidak tersentuh. KONTROL positif di MySQL (collation tidak membedakan huruf, beda dengan SQLite): SY membuka `{grant}` sendiri dengan UUID huruf besar = 200; JP mengirim Terima dengan nomor huruf kecil tidak 404 (alihan); pengembalian peminjaman milik aset di URL dengan UUID huruf besar berjalan. (4) **Bukti merah lewat mutasi sementara (lokal, tidak di-commit, dikembalikan dan dibuktikan identik dengan `cmp`; `git status` tanpa perubahan di `app/` dan `routes/`):** M58: `->sharedLock()` dibuang dari `AssetLoanRecorder::assertBorrowerUsable` -> kedua data set merah (BUKAN karena `waitUntilBlocked` habis waktu: INSERT peminjaman tetap menunggu kunci bersama kunci asing pada baris Peminjam, jadi tertahan tetap terlihat; merahnya karena pencatat membaca nilai LAMA: `cabut_internal` menulis 1 baris Buku padahal 0 diharapkan, `nonaktif` berhasil padahal harus `borrower_unavailable`). M61a: `where('from_tenant_id', ...)` dibuang dari `Route::bind('grant')` -> (a) merah (403 diterima, 404 diharapkan; Policy menjadi lapis kedua). Tambahan: `where('to_tenant_id', ...)` dibuang dari `InterTenantGrantReceiver::findIncoming` -> M61b merah (403 bukan 404); `scopeBindings()` dibuang dari rute `loans.return.store` -> M61c merah (302 bukan 404). **Tanpa mutasi (observasi, sengaja):** M58c, M59, M60. (5) **Bukti akhir:** grup `mysql` penuh SATU proses 97/97 lulus (871 assertion, 0 dilewati, 8 menit 52 detik; 89 lama + 8 baru: M58 x2, M58c, M59, M60, M61 x3); SQLite `php artisan test --compact --exclude-group=mysql --fail-on-warning` 2016 test (2015 lulus, 1 dilewati `DashboardDataSourceResolutionTest`, ADR-0004; angka sama dengan 5.8a karena semua test baru berada di grup `mysql`); PHPStan 0 galat; Pint hijau; `npm run check` hijau. (6) **TIDAK diverifikasi:** job CI `concurrency (MySQL)` (MySQL 8.4; yang dijalankan hanya MySQL 8.0.30 lokal di Windows), `innodb_deadlock_detect = 0`, MariaDB, `npm run build`, perilaku di peramban (toast "coba lagi" pada korban deadlock hanya dibuktikan di SQLite lewat deadlock yang dipaksa, G-140 butir 9), tidak ada mutasi untuk M58c/M59/M60 (observasi). **Sebelum Gate:** identitas korban M59/M60 (dicetak ke STDERR) harus dicatat dari run CI (MySQL 8.4); InnoDB 8.4 bisa menjadwalkan kunci berbeda, sehingga CI bisa merah meski data aman; bila terjadi, SELIDIKI, jangan longgarkan test. **TERCATAT (15 Oktober 2026, CI MySQL 8.4): M59 satu pekerja ok `SY-BP-2026-0001`, W2 SQLSTATE 40001/1213 pada insert ignore penghitung; M60 korban E (`edit_status`), B1 memindahkan satu aset dan menolak yang lain `on_loan`, R berhasil -- cocok dengan 8.0.30 lokal.** Residu: test konkurensi impor yang LAMA menulis ke `storage/app/private/asset-imports` sungguhan (ikut diabaikan git, tidak berasal dari test 5.8b; belum dibersihkan). (7) **G-166 butir 6 (S7) DITERIMA sebagai utang (keputusan pemilik 14 Okt 2026, lewat sesi utama):** celah M58c tidak diperbaiki dan dikunci hanya sebagai observasi. (8) **Utang ke 5.9:** jangan menulis di Gate bahwa `where tenant_id` "terbukti dijaga test" (G-186 butir 7); kandidat penjaga statis kapabilitas Policy (G-186 butir 6) dan PHPStan untuk `tests/` ada di §6 "Utang dari 5.8a/5.8b yang jatuh tempo di 5.9". |
| G-188 | Checkpoint 5.8c: SSR Inertia dimatikan eksplisit, hasil eksperimen, dan yang tidak diverifikasi (15 Okt 2026, issue #186) | **Label:** (1) **KEPUTUSAN PEMILIK 14 Okt 2026: pilihan SSR 1** -- SSR dimatikan lewat env, bawaan mati. Semua butir lain semula **DEFAULT ARSITEK** dan DISETUJUI pemilik 19 Okt 2026 (kelompok K6, 5.8c; G-189 butir 5). Tingkat risiko B; satu-satunya perubahan produksi adalah konfigurasi. (2) **Perubahan:** `config/inertia.php` `ssr.enabled` = `env('INERTIA_SSR_ENABLED', false)` (sebelumnya `true`, bundle dikomentari); `.env.example` memuat `INERTIA_SSR_ENABLED=false` dengan komentar; komentar `routes/web.php` ±464 dirapikan (hanya komentar; G-185 butir 9 ditutup); komentar `TestCase::setUp()` diperbarui, pengaman `config(['inertia.ssr.enabled' => false])` TETAP. `build:ssr` di `package.json` tidak disentuh. (3) **Mekanisme yang sebenarnya (dibaca dari `vendor/inertiajs/inertia-laravel`):** `Response` memanggil `SsrState::setPage()` lalu `SsrState::dispatch()`; `SsrState` terdaftar `scoped` dan menyimpan flag `dispatched` serta hasil render; `dispatch()` hanya memanggil `HttpGateway` SEKALI per objek, jadi permintaan kedua pada aplikasi yang sama memakai badan HTML render pertama walau halamannya lain. `HttpGateway` memanggil server SSR bila `ssr.enabled` dan (hot Vite ATAU bundle ada atau `ensure_bundle_exists` false). (4) **Eksperimen S2 (lokal, TIDAK di-commit, berkas dihapus):** dua `GET dashboard` berturut-turut dalam satu metode test, tenant SY lalu JP, TANPA `forgetScopedInstances`, server SSR palsu membalas `TENANT:{kode dari payload yang diterima}`: badan HTML 1 = `TENANT:SY`, badan HTML 2 = `TENANT:SY` (salah), `viewData('page')` kedua = JP (benar), permintaan SSR terkirim = 1. Ini mereproduksi temuan 5.8a dan MEMBUKTIKAN dugaan G-186 butir 2b (keadaan objek scoped dalam satu proses), bukan keadaan di server Node. (5) **Aman di produksi PHP-FPM karena tiap permintaan membuat aplikasi baru** (objek scoped baru); antrian Laravel mengosongkan objek scoped. TIDAK AMAN bila suatu saat memakai Octane/server berumur panjang tanpa pengosongan scoped. (6) **Test pembukti** `tests/Feature/Inertia/InertiaSsrTest.php` (3 test): S1 SSR dinyalakan sendiri (berkas hot sementara + `Http::fake` yang membaca payload yang diterima, `Http::preventStrayRequests()`), dengan `forgetScopedInstances` antar permintaan: badan HTML 1 `TENANT:SY`, badan HTML 2 `TENANT:JP`, tepat 2 permintaan SSR, payload tiap permintaan = `viewData('page')` miliknya; S3 bawaan berkas config false (dibaca dengan env dikosongkan lalu dikembalikan), `.env.example` memuat `INERTIA_SSR_ENABLED=false`, dan tanpa SSR: `Http::assertNothingSent()` serta badan HTML memuat `data-page`. Test S1 mengembalikan keadaan (berkas hot dihapus di `tearDown`; konfigurasi per-test). (7) **Bukti merah (mutasi):** S1 tanpa `forgetScopedInstances` -> MERAH (badan HTML kedua tetap SY); bawaan config diubah ke `true` -> dua test S3 MERAH; dikembalikan, hijau. (8) **TIDAK diverifikasi:** server SSR Node sungguhan (`build:ssr`, `inertia:start-ssr`) tidak pernah dijalankan; keadaan modul lintas permintaan di proses Node (singleton, store global) TIDAK diaudit; perilaku di peramban; Octane tidak dipakai. (9) **Menyalakan SSR kelak = keputusan terpisah:** butuh `npm run build:ssr`, proses Node, audit keadaan modul, dan uji isolasi tenant (termasuk pengosongan objek scoped bila server berumur panjang). (10) **Penutupan utang:** G-186 butir 2b ditutup; G-185 butir 9 ditutup; G-140 butir 10 TERPENUHI (PR #187: run asli dan dua run ulang, attempt 1 sampai 3 semua success untuk tiga job, 15 Okt 2026); G-187 butir 6 dicatat: CI MySQL 8.4 -- M59 satu pekerja ok `SY-BP-2026-0001`, W2 SQLSTATE 40001/1213 pada insert ignore penghitung; M60 korban E (`edit_status`), B1 memindahkan satu aset dan menolak yang lain `on_loan`, R berhasil, cocok dengan 8.0.30 lokal. **Efek nyata perubahan (catatan review 5.8c):** mode dev (`composer dev`, berkas `public/hot` ada) kini tanpa SSR; produksi sebelumnya sudah praktis tanpa SSR (tidak ada hot dan bundle tidak ditemukan, `ensure_bundle_exists` bawaan true) kecuali bila bundle dibangun atau berkas `hot` tertinggal ikut ter-deploy -- perubahan ini menutup kedua celah itu. Nilai env: `true`/`false` (nilai seperti `off`/`no` dibaca string biasa dan dianggap menyala). |
| G-189 | Checkpoint 5.9 Gate Fase 5: keputusan pemilik 19 Okt 2026 dan bentuk penutupan (19 Okt 2026, issue #190) | **Semua butir 1 sampai 6 adalah KEPUTUSAN PEMILIK 19 Okt 2026 ("setuju semua saran"), disampaikan sesi utama.** Tingkat A (bukti dan sign-off); perubahan hanya `docs/`, `CLAUDE.md` §Status Proyek, dan dua komentar usang (tanpa perubahan perilaku). (1) **Catatan butir 4 Gate** (a) `where tenant_id` bukan penjaga tunggal, (b) kapabilitas di Policy tidak dipindai statis, (c) PHPStan tidak menganalisis `tests/`, (f) SSR Node tidak diverifikasi, (g) celah M58c: **diterima sebagai catatan, bukan penghalang**. (d) (satu boolean Tertahan terlihat di sisi tujuan, G-169 butir 6) tidak termasuk daftar persetujuan ini dan dibawa apa adanya. (2) **Catatan (e):** nama petugas tenant tujuan terlihat di sisi asal pada langkah `terbit_di_tujuan`/`selesai` **DITERIMA** (G-182 butir 5a; sisi asal pemilik dan penanda tangan BA; jejak hibah). (3) **G-179 butir 2 MENGGANTIKAN G-70 butir 1** untuk Terima Hibah: urutan kunci Buku -> draft -> penghitung nomor (semula draft -> Buku -> penghitung); alasan: mutasi M52 membuktikan urutan lama deadlock. Catatan "digantikan" dipasang di G-70 dan G-179. (4) **Uji asap peramban oleh pemilik SEBELUM tanda tangan.** Sign-off ditulis dengan baris "Uji asap peramban pemilik: MENUNGGU HASIL"; Gate, Fase 5, dan M4 TIDAK ditandai `[x]` sebelum hasil uji dikonfirmasi pemilik. **Terpenuhi 21 Oktober 2026:** uji lulus, Gate ditandatangani, M4 `[x]` (sign-off §10). Daftar uji: `docs/handoff/2026-10-19-fase-6-kickoff.md` §2. (5) **Persetujuan kelompok default** (label diubah menjadi "DISETUJUI pemilik 19 Okt 2026 (kelompok ...)"): K1 Buku data = G-153 rincian teknis dan tahun nomor, G-158 sampai G-162, G-164, G-165, G-167; K2 layar Buku = G-163, G-169 (kecuali butir 6), G-170; K5 butir 2-3 = G-183 bagian default, G-184 (kecuali butir 13), G-185 butir 1, 2, 3, 5, 8, 9; K6 test/integrasi = G-185 butir yang sama, G-186 (kecuali butir 2a), G-187 M60 dan M61, G-188 (selain butir 1 yang sudah keputusan pemilik). **TETAP terbuka satu per satu:** aset Hilang boleh dihibahkan; tenant tujuan nonaktif antara Diajukan dan BA final; konfirmasi Bendahara opsi A/B + kebijakan per aset/berlaku surut + S9; label sumber umur/pajak aset hibah (S8); klik Terima basi 403 atau toast (S4); catatan pinjam dibawa ke Buku; aset baru di ruangan "Tidak Diketahui"; U-98; dashboard data sungguhan; dan butir yang tidak disebut di atas (G-169 butir 6, G-166 butir 9 sebagai default arsitek, G-172 sampai G-182 selain G-179 butir 2 dan G-182 butir 5a, G-187 selain M60/M61). (6) **C19, ARAH PILIHAN A:** pelengkapan lokasi "Tidak Diketahui" lewat Pemindahan resmi (petugas memindahkan barang dari "Tidak Diketahui" ke ruangan yang benar, riwayat utuh, penanda `location_needs_verification` dicabut otomatis); kata "edit manual" di MRD BR-159 perlu ditafsirkan ulang lewat catatan perubahan PRD/ADR kecil. Diterima sebagai ARAH; **C19 TETAP OPEN formal** sampai catatan perubahan PRD-12/BR-159 dan perubahan `AssetMover` dikerjakan (sebelum Fase 7 dan sebelum migrasi data Fase 11). Dicatat di `docs/CONTEXT_VALIDATION_CONFLICTS.md`, G-74, dan §6. **Arti "disetujui kelompok":** pemilik menyetujui seluruh kelompok dalam satu pernyataan, bukan meninjau butir demi butir; butir yang berlabel lain tidak berubah. |
| G-190 | Polesan Detail Aset di ponsel: menu Aksi dan menu pilihan status (20 Okt 2026, issue #192; tingkat B, tampilan saja, server/Policy/rute/penulis data tidak berubah) | **Diputuskan pemilik 20 Oktober 2026:** (1) Pindahkan tetap tombol terlihat; menu "Aksi" memuat Pinjamkan, Hibahkan, Edit, Cetak Stiker; **Kembalikan TETAP di panel peminjaman berjalan** (G-143 tidak berubah; bila `current_loan` ada, Pinjamkan tidak ada di menu); predikat pinjam hanya SATU, `loanActionState()` di `asset-loan-trigger.tsx`, dipakai kartu scan dan header Detail Aset. (2) ~~Ubah Status di ponsel = menu pilihan status di samping badge status (status tujuan terisi, prop `initialStatusId`)~~ **digantikan oleh revisi pemilik 20 Oktober 2026 di bawah**; kartu scan tidak berubah. (3) Chip kondisi berlabel penuh pindah ke baris di bawah tautan Kembali dan di atas foto. (4) Nomor aset `break-all`, tombol bukan saudara blok identitas (akar: nomor terpotong dan tertimpa tombol). (5) **Desktop tetap memakai tombol lebar** _(susunannya digantikan oleh G-191 butir 6, #196; tetap tanpa menu Aksi)_ (tanpa menu Aksi dan tanpa dropdown Ubah Status); namun SUSUNAN baris header (chip kondisi di atas foto, badge status + Ubah Status sebaris, tombol aksi satu baris, panel peminjaman/hibah di baris sendiri, nomor aset tidak terpotong) berlaku di SEMUA lebar _(**digantikan untuk desktop oleh G-191 butir 6 (#196)**; susunan kluster aksi sejajar nomor aset; untuk <1024px tidak berubah)_; pemilik menilai header desktop yang baru saat uji asap. Rotasi/perubahan lebar yang melintasi `lg` saat dialog terbuka menutup dialog itu dan isiannya hilang (data server aman; risiko rendah; diterima). SATU cabang dirender lewat `useIsMobileShell` (breakpoint `lg`, sama dengan shell), bukan dua set disembunyikan CSS. **Default arsitek (belum dikonfirmasi pemilik):** teks "Tidak ada status lain yang dapat dipilih." (`asset_status_change.none_available`) bila server tidak menyediakan status; label menu "Aksi"; nomor butir ini (G-190; G-189 dipakai keputusan Gate 5.9, PR #191, sudah dimerge). **Temuan teknis:** Radix Dialog mengembalikan fokus hanya ke `DialogTrigger`; dialog terkendali yang dibuka dari menu mengembalikan fokus ke `<body>` kecuali diberi `restoreFocusTo` (prop opsional baru di `AssetStatusChangeDialog` dan `AssetLoanDialog`; pemakai lama tidak berubah). Tafsir S-01/ST-P4 untuk butir nonaktif di menu (alasan terlihat saat menu dibuka): default arsitek, belum dikonfirmasi pemilik; amandemen UI_BLUEPRINT SCR-C03/SCR-C16 dan FOUNDATION §5/§6 bertanggal sama. **Revisi pemilik 20 Oktober 2026 (header ponsel; desktop TIDAK berubah):** (a) dropdown Ubah Status DIHAPUS; Ubah Status menjadi butir PERTAMA menu Aksi dan membuka dialog lama (`AssetStatusChangeDialog`, select tanpa preset + catatan wajib; payload/rute tak berubah) lewat `useDeferredMenuAction` + `restoreFocusTo`, dialog sebagai saudara menu. Tanpa wewenang butir tidak dirender; terhalang = `aria-disabled` dengan alasan terlihat; daftar status kosong tanpa halangan = nonaktif dengan `asset_status_change.none_available`; butir dihitung dalam kondisi "tanpa butir = tombol Aksi tidak dirender". (b) Susunan header ponsel: kolom identitas di kanan foto berupa grid (`minmax(0,1fr)` + `auto`): baris 1 nomor aset + Pindahkan, baris 2 nama selebar kolom, baris 3 badge status + tombol Aksi; panel peminjaman/hibah tetap di bawah. (c) Komponen `AssetStatusChangeMenu` (beserta test-nya), prop `initialStatusId` di `AssetStatusChangeDialog`, dan kunci `asset_status_change.menu_label` dihapus karena tak lagi dipakai. Keputusan awal "dropdown status terisi" (butir 2) digantikan. **Tidak dapat dibuktikan di jsdom (uji asap pemilik):** urutan buka-tertunda dialog (butir menu membuka dialog langsung juga lulus di jsdom), tata letak/pemotongan nomor di lebar sempit, tumpang tindih tombol, dan perilaku menu sentuh. |
| G-191 | Polesan #192 lanjutan: isian tanggal `DateField`, header Detail Aset ponsel/tablet, batas dialog (21 Okt 2026, issue #192 PR yang sama; tingkat B tahap 1 = tampilan saja; tahap 2 = daftar tertunda di server, TINGKAT A) | **Diputuskan pemilik 21 Oktober 2026 (amandemen G-190 dan FOUNDATION §5 menyertainya):** (1) **`DateField`** (`resources/js/components/ui/date-field.tsx`) adalah SATU-SATUNYA isian tanggal di aplikasi; semua `<input type="date">` diganti (Catat/Edit Aset lewat `TextField type="date"`, Dari Invoice, Custom Field bertipe tanggal di wizard dan tabel Input Massal, dialog Pinjamkan/Kembalikan/Item Anak/Tuntaskan, filter Riwayat Pemindahan dan Buku Antar Tenant). Kolom teks bermasker `dd/mm/yyyy` + kisi kalender sendiri di `Popover` yang ada, tanpa dependensi baru. Aturan tanggal ada SATU tempat: `isIsoDate`, `formatDisplayDate`, `parseDisplayDate` di `lib/format.ts`. Kontrak `onChange`: lengkap dan sah -> `YYYY-MM-DD`; kosong -> `''`; belum lengkap/tidak sah (mis. `31/02/2026`) -> TEKS MENTAH apa adanya (isian nullable tidak hilang diam-diam; server menolak lewat `date_format:Y-m-d` dan pesan tampil di `InputError`). Perbandingan string tanggal wajib didahului `isIsoDate`. Filter Pemindahan/Buku mengabaikan nilai tidak sah di server. Teks di `component.date_field.*`. (2) **Amandemen G-190 butir (4)/(5) (header ponsel):** nomor aset kini `truncate` (elipsis) dengan teks penuh di DOM dan `title`, menggantikan `break-all`/"tidak terpotong"; susunan grid `minmax(0,1fr)_auto`, urutan DOM nomor -> Pindahkan -> alasan terhalang (selebar grid) -> nama -> badge -> Aksi; badge status, Pindahkan, dan pemicu Aksi memakai satu `headerControlClass` (44px). **Tablet = `md` (>=768px) di dalam cabang ponsel:** kolom ketiga, Aksi pindah ke baris 1 di sebelah Pindahkan. Desktop, `loanActionState()`, isi/urutan menu, dan kartu scan tidak berubah. (3) **Batas dialog:** `DialogContent` dasar `w-[calc(100%-2rem)] max-h-[calc(100dvh-2rem)] overflow-y-auto grid-cols-[minmax(0,1fr)]`; pemanggil dilarang menimpa dengan `max-w-full`/`max-h-[90vh]`/`overflow-y-auto` (11 pemanggil dibersihkan; dijaga `dialog-callers.test.ts`). **Default arsitek (belum dikonfirmasi pemilik):** placeholder `dd/mm/yyyy`; minggu mulai Senin; kerangka muat pertama 5 baris; tablet = `md`; `rescue` menyala; satu grup `default` per layar (kerangka 5 baris, `rescue`, dan grup `default` berlaku di tahap 2, lihat butir (4)). Keterbatasan diterima: kursor loncat ke akhir saat menyunting di tengah teks. **Tidak dapat dibuktikan di jsdom (uji asap pemilik):** elipsis nomor, sebaris di tablet, tinggi sama badge dan Aksi, tanpa gulir mendatar dialog di ponsel, popover kalender di dalam dialog (fokus dan posisi), dan jaring Chrome ponsel (`dvh`). **(4) Daftar tertunda, tahap 2, TINGKAT A bagian server (Opus: review tengah dan akhir):** baris empat layar daftar (Daftar Aset `assets`, Riwayat Pemindahan `movements`, Buku Perpindahan `transfers`, Peminjaman Aktif `loans`) dikirim lewat `Inertia::defer(fn () => [...], rescue: true)`, SATU grup `default` per layar. SELURUH kerja baris berada DI DALAM closure (paginate, payload daftar putih, `heldIds`/kode tenant/nama pelaku/`can` per baris, `LoanTiming::evaluate`, petunjuk koreksi per baris); prop berkuery lain (`options`, `has_any*`, `draft_count`, `held_count`, `overdue_count`, `correction_options`) dibungkus `fn` supaya permintaan parsial tidak menjalankannya lagi. Tidak berubah: Policy, scope tenant (`TenantScope`, `TransferLedgerSideScope`), daftar putih payload, isi baris, `per_page` 25, semua penulis data. Isolasi dibuktikan pada respons TERTUNDA (test D4 per layar, dua sisi Buku dengan kontrol positif). **Halaman di luar jangkauan (pilihan A):** `total($filters)` di `MovementHistoryQuery` (`getCountForPagination()` atas union yang sama dengan `paginate()`), `TransferLedgerListQuery` (`filtered()` yang sama, termasuk `held()`), dan `LoanListQuery` (`filtered()` yang sama); dihitung HANYA bila `page > 1` (halaman 1 tanpa COUNT tambahan), pengalihan ke halaman terakhir tetap seperti sebelumnya. Daftar Aset tidak punya pengalihan dan tidak mendapat `total()` (`?page=99` tetap 200, data kosong). **Klien:** `<DeferredList>` (`components/deferred-list.tsx`) membungkus `<Deferred>`; kerangka berdenyut (`animate-pulse motion-reduce:animate-none`, `aria-busy`, teks `sr-only`) sebanyak baris terakhir yang pernah tampil di layar itu (5 pada muat pertama; `lib/list-skeleton-rows.ts`, ditulis dari efek, bukan saat render); galat = panel netral `bg-surface` + Coba Lagi (`router.reload({ only: [kunci] })`, filter di URL tetap); semua yang membaca baris (tabel, paginasi, dua status kosong, kotak pilih semua) berada di komponen anak. Halaman dengan data kosong padahal `total > 0` (balapan COUNT atau halaman di luar jangkauan Daftar Aset) menampilkan pemberitahuan netral + paginasi, BUKAN "belum ada"/"tidak ada hasil". Teks di `deferred_list.*` (`lang/id/ui.php`). Test: helper `tests/Concerns/LoadsDeferredInertiaProps.php` (permintaan awal + parsial, pengguna dan sesi diterapkan ulang eksplisit, menggagalkan test bila closure di-rescue) dan tiruan `resources/js/tests/inertia-deferred.tsx` (meniru keputusan `<Deferred>` asli). Konvensi test: setelah mengganti binding di tengah test panggil `Route::flushController()` (rute menyimpan instance controller); kode `LocationFactory` hanya 10 nilai unik, pakai satu Ruangan bersama bila butuh >25 baris; jumlah query diukur pada permintaan tertunda dengan jumlah baris diverifikasi. **Uji asap pemilik (tidak dapat dibuktikan di jsdom/test):** kedipan sesudah Kembalikan/Koreksi (POST lalu kembali ke URL yang sama: kerangka sempat tampil, tahan-baris-lama SENGAJA tidak dibuat), kerangka berdenyut di ponsel dan `prefers-reduced-motion`, fokus tombol Coba Lagi, dan waktu ke layar pertama. Total kerja server naik (permintaan kedua tetap menjalankan `HandleInertiaRequests::share()`); yang turun hanya waktu ke layar pertama (Daftar Aset, 25 baris, SQLite uji: 24 query / 22,0 ms menjadi 12 query / 13,9 ms awal + 16 query / 13,2 ms tertunda). **(5) App Shell satu kerangka (21 Oktober 2026, tingkat B, tampilan saja):** `AppSidebarLayout` kini merender SATU kerangka lewat `useIsMobileShell()`. Akar: sebelumnya kerangka desktop dan ponsel dirender berdampingan lalu ditukar CSS, jadi `{children}` (seluruh halaman, efek, dan dialognya) hidup dua kali di React; pemilik menemukannya lewat FPS yang turun saat membuka drawer di ponsel. Posisi `<main>` dijaga sama di kedua mode (anak baris isi di pembungkus yang sama; hanya kelasnya yang berbeda), jadi melewati 1024px (tablet diputar) TIDAK me-remount halaman dan state formulir/dialog bertahan. `MobileMenuDrawer` hanya dirender di ponsel dan `drawerOpen` direset saat berpindah ke desktop. Tata letak visual tidak berubah. Sheet drawer memakai durasi 200 ms tanpa bayangan (belum terbukti membantu FPS). **Uji asap pemilik:** rotasi tablet (halaman tidak reset, drawer tertutup), FPS membuka drawer di ponsel, bilah bawah tetap di dasar layar, breadcrumb di dalam konten. **(6) Revisi pemilik 21 Oktober 2026 (issue #196, tingkat B, tampilan saja): header Detail Aset cabang DESKTOP (>=1024px, `!useIsMobileShell()`).** Aksi kini SEJAJAR dengan nomor aset: dua kolom, kiri = foto + identitas (nomor, nama, badge status di bawah nama), kanan = SATU kluster aksi rata kanan (`justify-end`, `flex-wrap`) berisi Ubah Status, Pindahkan, Pinjamkan, Hibahkan, Edit, Cetak Stiker (yang diizinkan), semuanya SATU tinggi lewat `desktopActionClass` (`h-11`, tanpa lebar minimum, `components/assets/asset-menu.tsx`); badge tidak ikut kluster. Alasan terhalang (Ubah Status, Pindahkan, Pinjamkan) tidak menumpuk di kluster: dirender lewat portal ke wadah baris penuh rata kanan di bawah kluster (prop opsional `reasonContainer`, default tanpa prop = tampilan lama, kartu scan tidak berubah), tetap diacu `aria-describedby`. **Koreksi:** pernyataan "tablet" pada butir (2)/(5) hanya berlaku di bawah 1024px; tablet mendatar >=1024px (+-1168-1280px) memakai kerangka DESKTOP, jadi memperoleh susunan baru ini. Ponsel/tablet kecil (<1024px), `loanActionState()`, Kembalikan di panel peminjaman (G-143), dan kartu scan tidak berubah. **Tidak dapat dibuktikan di jsdom (uji asap pemilik):** rata kanan dan lipat kluster pada lebar 1024/1168/1280/1920, satu tinggi Hibahkan/Edit/Cetak Stiker, tampilan alasan terhalang, aset dipinjam, aset dalam hibah. |

**Keputusan yang masih ditunggu** (semuanya tertulis di butir G di atas; tabel ini hanya indeks untuk pemilik):

_(Diperbarui 12 Oktober 2026, issue #178: keputusan hibah tahap ketiga (G-171) dihapus dari tabel ini karena sudah diputuskan; tersisa enam butir (13 Oktober 2026: dua ditambah dari review akhir PR-1, G-174 butir 10 dan 11) dan tidak satu pun memblokir PR-2. **Diperbarui 13 Oktober 2026 (review akhir PR-2): tabel kini berisi 12 baris** (S4, S8, S9, kebijakan nilai per aset, dan dua pertanyaan baru ditambahkan); **tepat satu WAJIB dijawab sebelum 5.7** (aset Dihibahkan di halaman ruangan SCR-D02; DIJAWAB pemilik 14 Okt 2026, G-183: tampil terpisah di bagian arsip, kini tidak ada lagi yang memblokir 5.7), sisanya tidak memblokir. Sebelumnya 12 Oktober 2026: C33, C35, tenant sasaran nonaktif, dan keterlihatan tujuan sudah diputuskan pemilik (G-168); C30, D-04, G-88 sampai G-96, G-98, G-99, dan G-141 sampai G-151 sudah diputuskan/disetujui pemilik.)_ _(Diperbarui 19 Oktober 2026, Gate 5.9, G-189: kelompok default K1, K2, K5 butir 2-3, dan K6 DISETUJUI pemilik (butir 5) dan keluar dari baris "Konfirmasi default arsitek" di bawah; baris (a) nama petugas tujuan DITERIMA; yang TETAP terbuka satu per satu adalah baris-baris lain di tabel ini dan terdaftar juga di §6 "Utang dari Gate Fase 5" butir 7.)_

| Keputusan | Usul default | Sebelum checkpoint | Butir |
| --- | --- | --- | --- |
| Konfirmasi akhir **Bendahara** untuk perlakuan nilai aset hasil hibah (opsi A berlaku sementara; bila Bendahara memilih opsi B, cukup ubah konfigurasi `GIFT_VALUATION_POLICY`, tanpa kode pemanggil baru) | Opsi A (`original_cost`) | Tidak memblokir | G-97, G-168 butir 5, G-171 butir 10 |
| Dashboard peminjaman/Tertahan/TTD BA dibaca dari data sungguhan | Boleh ditunda; **tidak memblokir** | Tidak memblokir | G-96, G-150 |
| **U-98**: pemulihan hibah yang macet (tertahan lama) | Tetap terbuka | Tidak memblokir | G-173 butir 10 |
| Tenant tujuan dinonaktifkan di antara Diajukan dan BA final: BA final ditolak (default sekarang) atau tetap lolos | Ditolak (default arsitek B) | Sebelum produksi; tidak memblokir PR-2 | G-174 butir 10 |
| Aset berstatus Hilang boleh dihibahkan? Larangan tanggal perolehan tidak lengkap juga berlaku pada opsi A? Nilai buku pembanding di potret? | Default arsitek di G-174 | Tidak memblokir | G-174 butir 11 |
| **S4** Klik basi pada baris Buku yang sudah Selesai (mis. Terima ditekan dari F11/F13 yang basi): dijawab 403 oleh Policy (default sekarang) atau konflik 409/toast info | 403 (default arsitek sekarang) | Tidak memblokir | G-182 butir 5 |
| **S8** Arti `useful_life_source`/`tax_group_source` untuk aset hibah (sekarang umur null -> default_kategori; dari potret -> label menurut kecocokan dengan default kategori tujuan) | Default arsitek G-182 butir 5 | Tidak memblokir | G-182 butir 5, G-179 |
| **S9** Opsi B mencampur dasar pajak dan akuntansi (nilai buku pajak asli disalin, harga = nilai buku akuntansi): tanya Bendahara sebelum opsi B diaktifkan | Opsi A tetap berlaku | Sebelum opsi B diaktifkan | G-182 butir 5, G-97 |
| Kebijakan nilai hibah dicatat PER ASET dan berlaku surut atau tidak (sekarang: tidak dicatat per aset, tidak berlaku surut; berlaku sejak konfigurasi diubah) | Tidak dicatat, tidak surut (default arsitek) | Tidak memblokir; sebelum opsi B diaktifkan | G-168 butir 5, G-178 butir 5, G-181 butir 3 |
| (a) Nama petugas tenant tujuan terlihat di sisi ASAL pada langkah `terbit_di_tujuan`/`selesai` di Buku (dokumen tidak menjawab) | **DITERIMA pemilik 19 Okt 2026 (G-189 butir 2):** terlihat | Selesai | G-182 butir 5, G-169, G-189 |
| (b) ~~Aset berstatus Dihibahkan di halaman ruangan SCR-D02~~ **DIPUTUSKAN pemilik 14 Okt 2026 (G-183 Q1):** aset yang sudah keluar (penanda `dihitung_aset_aktif = false`) tampil TERPISAH di bagian "Sudah keluar (arsip)", bukan di daftar utama | Keputusan pemilik; tidak lagi menunggu | Selesai | G-183 |
| Boleh tidaknya aset baru dicatat di ruangan placeholder ("Tidak Diketahui"; BR-159 hanya soal migrasi, dokumen tidak menjawab) | Boleh (perilaku wizard sekarang; tombol Tambah Aset di SCR-D02 aktif untuk placeholder) | Tidak memblokir | G-184 butir 13 |
| Konfirmasi default arsitek 5.8a (14 Oktober 2026): catatan pinjam dibawa ke kolom `note` Buku sisi asal atau tetap hanya di peminjaman. Sudah diputuskan pemilik 14 Okt 2026 (bukan menunggu): P2-a (tujuan QR ruangan tidak diingat bagi pengguna wajib ganti kata sandi), P3 (pinjam selama hibah Diajukan tidak diubah), P4 (butir terbuka lama tetap default berlabel). Default 5.8a lain (trait baru, waktu dibekukan 10:00 WIB, satu PR, dst.; G-185 butir 1, 2, 3, 5, 8, 9) DISETUJUI pemilik 19 Okt 2026 (kelompok K5/K6, G-189 butir 5); yang tetap menunggu hanya butir 10 (catatan pinjam ke Buku), G-185 | Tetap hanya di peminjaman | Tidak memblokir | G-185 butir 10, G-186 butir 2a |
| Konfirmasi default arsitek 5.5 dan 5.6 (12 Oktober 2026). **Sebagian DISETUJUI 19 Okt 2026 (G-189 butir 5):** G-153 rincian, G-158 sampai G-165, G-167 (K1), G-163, G-169 selain butir 6, G-170 (K2) -- keluar dari baris ini. Yang masih berlabel default arsitek: G-169 butir 6 dan default hibah G-172, G-173, G-174 sampai G-176, G-177 sampai G-182 (selain G-179 butir 2 dan G-182 butir 5a yang sudah diputuskan) | Berlaku sampai pemilik keberatan | Tidak memblokir | G-169 butir 6, G-172, G-173, G-174 sampai G-176, G-177 sampai G-182 (nama `GiftValuationPolicy`/`GiftValuationResolver`/`GIFT_VALUATION_POLICY`, tempat potret nilai, layar B4) |
| Konfirmasi default arsitek polesan #192 (20 Oktober 2026, G-190): teks `asset_status_change.none_available` ("Tidak ada status lain yang dapat dipilih."), label menu "Aksi", dan tafsir S-01/ST-P4 untuk butir menu nonaktif (alasan terlihat saat menu dibuka). **Belum dikonfirmasi pemilik** | Berlaku sampai pemilik keberatan | Tidak memblokir | G-190 |
| Konfirmasi default arsitek polesan #192 lanjutan (21 Oktober 2026, G-191): placeholder `dd/mm/yyyy`, minggu kalender mulai Senin, kerangka 5 baris pada muat pertama, tablet = `md`, `rescue` menyala, satu grup `default` per layar, `DateField` mengirim teks mentah bila tidak sah. **Belum dikonfirmasi pemilik** | Berlaku sampai pemilik keberatan | Tidak memblokir | G-191 |
**Current next action: Gate Fase 5 DITANDATANGANI pemilik 21 Oktober 2026 (uji asap peramban lulus; satu temuan bukan-penghalang, issue #194, LUNAS 21 Oktober 2026 oleh PR #195); M4 Asset Operations Ready tercapai; FASE 5 SELESAI. Berikutnya: perencanaan Fase 6 bersama pemilik (pola G-69, baca §11 dan `docs/handoff/2026-10-19-fase-6-kickoff.md`; checkpoint kerja Fase 6 ditulis sebagai seksi baru sepola §20A/§20B/§20C; kerjakan dulu penjaga statis kapabilitas Policy, §6 "Utang dari Gate Fase 5" butir 2). KODE FASE 6 TIDAK DIMULAI sebelum perencanaan itu dibahas bersama pemilik dan rencananya disetujui.** Checkpoint 5.9 (Phase Gate Fase 5; issue #190, branch `docs/190-gate-fase-5`): bagian dokumen disiapkan 19 Oktober 2026 (sign-off di §10, G-189, utang di §6, handoff Fase 6) dan ditutup 21 Oktober 2026. 5.8c (SSR Inertia dimatikan eksplisit; issue #186, branch `test/186-matikan-ssr-eksplisit`) selesai 15 Oktober 2026 (G-188); 5.8b (Integration Test Fase 5 -- MySQL; issue #185, branch `test/185-konkurensi-mysql-fase-5`, tanpa kode produksi) selesai 14 Oktober 2026 (G-187; dimerge, PR #187); 5.8a (Integration Test Fase 5 -- SQLite; issue #183, branch `test/183-integrasi-fase-5`, tanpa kode produksi) selesai 14 Oktober 2026 (G-185, G-186; dimerge, PR #184); 5.7 (SCR-D02 penuh: layar lapangan ruangan menggantikan placeholder `qr.rooms.show`, dan tombol Pindahkan ruangan sebagai tujuan; issue #181, branch `feat/181-halaman-ruangan-lapangan`) selesai 14 Oktober 2026: backend (G-183) dan layar React (G-184: `qr/room.tsx`, tab Daftar Aset di `locations/rooms/show.tsx`, preset di `movements/bulk.tsx` dan `assets/create.tsx`; `pages/qr/room-placeholder.tsx`, `rooms.assets_placeholder`, dan `qr_room_placeholder.*` dihapus), sudah dimerge (PR #182); 5.6 PR-2 / 5.6b (sisi tujuan: Terima Hibah SCR-F13; issue #178, branch `feat/178-hibah-sisi-tujuan`) selesai 13 Oktober 2026 (tahap B1 sampai B4, G-177 sampai G-182) dan 5.6 PR-1 / 5.6a (sisi asal; branch `feat/178-hibah-sisi-asal`) selesai 13 Oktober 2026 (tahap A0 sampai A4, G-171 sampai G-176), checkpoint 5.6 `[x]` seluruhnya; keduanya sudah dimerge (PR #179 dan #180); 5.5b (layar SCR-F11, issue #176) dan 5.5a (backend, issue #172) selesai 12 Oktober 2026 (default 5.5b = G-169, G-170, berlaku sampai pemilik keberatan; PRD-05/PRD-10/overview/PRD-02/UF-07 sudah disinkronkan di 5.6 PR-1 tahap A0 (13 Oktober 2026), G-166 butir 3); C30/G-88 sampai G-91 sudah diputuskan pemilik 12 Oktober 2026 (ADR-0012); keputusan pemilik 12 Oktober 2026 (G-168) tercatat.** _(Diperbarui 12 Oktober 2026, issue #174: keputusan hibah dan Buku dicatat, dokumen saja.)_ _(Diperbarui 12 Oktober 2026, issue #170: 5.5-dok selesai.)_ _(Sebelumnya 11 Oktober 2026, issue #168: 5.4b selesai.)_ Checkpoint 5.0 (issue #154), 5.1a (issue #158), 5.1b (issue #160), dan 5.2 (issue #162) selesai 9 Oktober 2026; 5.3 (issue #164) selesai 10 Oktober 2026; 5.4a (issue #166, seluruh backend) dan 5.4b (issue #168, semua layar: SCR-F04, F05, F06, chip Terlambat, filter, tipe `loan` di SCR-F01; dashboard peminjaman hanya tautan, G-150) selesai 11 Oktober 2026. 5.5-dok (issue #170) selesai 12 Oktober 2026 (dokumen saja). 5.5a membuat tabel Buku dan Pinjam Antar Tenant; 5.5b layarnya; buat issue dan branch sendiri. Keputusan pemilik 12 Oktober 2026 (G-168, issue #174): pinjam ke Peminjam Internal dengan tenant sasaran nonaktif ditolak (diterapkan di 5.5b); tujuan boleh melihat status Buku, nomor, dan tanggal langkah; C33 dan C35 Closed; nilai aset hibah sementara opsi A, dapat diganti ke B (G-97, tidak memblokir). Tidak ada lagi keputusan yang menghalangi 5.5b, 5.6a, atau 5.6b. Utang yang lahir di 5.3: G-134; di 5.4a: G-140; di 5.4b: G-151; di 5.5-dok: G-166.

**Polesan UI #192 (20 Oktober 2026):** tindak lanjut uji asap Gate 5.9 (remah roti tautan semua butir, tombol Filter berpenanda jumlah, paginasi satu baris, chip kondisi kompak dengan popover, header Detail Aset: menu Aksi (memuat Ubah Status) di ponsel, G-190; U-100 ditutup untuk konteks popover). Lanjutan 21 Oktober 2026 (G-191): `DateField` dd/mm/yyyy menggantikan semua `type="date"`, header ponsel/tablet dirapikan, batas dialog diperbaiki; tahap 2: baris empat layar daftar dimuat tertunda (server, tingkat A); penulis data, Policy, dan scope tidak berubah. Bukan checkpoint Fase 6, tidak mengubah penulis data, dan tidak mengubah status Gate 5.9 (Gate ditandatangani pemilik 21 Oktober 2026; polesan tindak lanjut uji asap tidak mengubahnya).

---

# 20D. Checkpoint Fase 6 Saat Ini

Direncanakan 22 sampai 24 Oktober 2026 bersama pemilik proyek, setelah Gate Fase 5 ditandatangani (21 Oktober 2026, §20C checkpoint 5.9). Draf rencana disusun `arsitek-opus` (dibaca dari `main` 576de09); keputusan arah diambil pemilik langsung di percakapan 22 sampai 24 Oktober 2026 dan dicatat checkpoint 6.0 (issue #200, tingkat C, **dokumen saja**: tanpa kode, migrasi, seeder, test, atau perubahan tabel matriks PRD-10). Tiap butir G di bawah berlabel jujur: **KEPUTUSAN PEMILIK** (diputuskan pemilik), **DEFAULT, disetujui pemilik 24 Okt 2026** (default arsitek yang disetujui sebagai satu kelompok), atau **DEFAULT, belum dikonfirmasi pemilik** (berlaku sampai pemilik keberatan). Butir G lanjut dari G-191 (G-192 sampai G-213); konflik dokumen baru C38 sampai C41 dicatat dan langsung Closed di `docs/CONTEXT_VALIDATION_CONFLICTS.md`. Cakupan isi mengikuti §11 (6.1-6.12); tabel di bawah memakai **penomoran checkpoint kerja** Fase 6, sama seperti §20 untuk Fase 2, §20A untuk Fase 3, §20B untuk Fase 4, dan §20C untuk Fase 5 -- rujukan "Phase 6.x" dalam percakapan kerja berarti penomoran di seksi ini, bukan penomoran isi di §11. Serah-terima keadaan akhir Fase 5 dan konvensi yang diwarisi: `docs/handoff/2026-10-19-fase-6-kickoff.md`.

**Pemetaan penomoran isi (§11) ke penomoran kerja (§20D):**

| Isi §11 | Checkpoint kerja §20D |
| --- | --- |
| 6.1 Maintenance Schedule | 6.2 (bersama Master Jenis Pekerjaan, K-3/C14) |
| 6.2 Recommendation Engine | 6.4 |
| 6.3 Internal Maintenance | 6.3a (backend) dan 6.3b (layar) |
| 6.4 Routine PO, 6.5 Incident PO | 6.5a (backend) dan 6.5b (layar) |
| 6.6 PO Lifecycle | 6.5a (Draft, peta status), 6.6 (Terbit, Batalkan), 6.11 (Selesai, Ditutup) |
| 6.7 PO Documents | 6.6 (Cetak, Unggah ber-TTD), 6.11 (Draft Konfirmasi) |
| 6.8 Vendor Session | 6.7-dok (ADR-0013) dan 6.7 |
| 6.9 Vendor Work Execution | 6.8 |
| 6.10 Vendor Status Proposal | 6.9 |
| 6.11 Follow-Up Queue | 6.10 |
| 6.12 Invoice / Payment Status | 6.11 |
| -- (penjaga statis kapabilitas Policy; utang Fase 5) | 6.1 |
| -- (test integrasi dan Gate) | 6.12a, 6.12b, 6.13 |

Status memakai konvensi §23. Urutan pengerjaan: **6.0 -> 6.1 -> 6.2a -> 6.2b -> 6.2d -> 6.3a -> 6.3b -> 6.4 -> 6.5a -> 6.5b -> 6.6 -> 6.7-dok -> 6.7 -> 6.8 -> 6.9 -> 6.10 -> 6.11 -> 6.12a -> 6.12b -> 6.13**. 6.1 harus lebih dulu dari Policy pertama Fase 6. 6.7-dok (ADR-0013) harus lebih dulu dari kode sesi vendor 6.7.

| Checkpoint | Status | Isi | Layar (UI Blueprint Grup C, G, dan H) |
| --- | --- | --- | --- |
| 6.0 Penetapan keputusan | `[x]` | **Selesai 24 Oktober 2026 (issue #200, branch `docs/200-fase-6-penetapan`; dimerge PR #201, 592c940).** _(Teks sebelum merge: dikerjakan 24 Oktober 2026, menunggu review dan persetujuan pemilik sebelum commit/merge.)_ Dokumen saja. Menulis §20D ini (pemetaan, G-192 sampai G-213, bagian berisiko, pertanyaan terbuka), mencatat C38 sampai C41, dan memberi tanda amandemen pada PRD-07 (BR-153, FR-14, BR-41, BR-44, FR-13), PRD-10 (±baris 55 dan catatan `po.cancel`), UI Blueprint (§0.3, X-01, SCR-G09, SCR-G15, SCR-H07), dan `database-schema.md` §5.2 (subbagian "Rencana Fase 6"). TIDAK mengubah seeder, kode, migrasi, test, maupun tabel matriks PRD-10 yang dibaca `PermissionMatrixSeedTest`; TIDAK menulis ADR-0013; tidak mengubah status Gate Fase 5 | -- |
| 6.1 Penjaga statis kapabilitas Policy | `[x]` | **Selesai 25 Oktober 2026 (issue #202, branch `test/202-penjaga-kapabilitas-policy`, tingkat B, hanya test dan dokumen; G-214).** `PolicyCapabilityGuardTest` (6 test, T1 sampai T6) memindai literal kode kapabilitas dengan `PhpToken::tokenize()` (`tests/Support/CapabilityLiteralScanner.php`, tanpa dependensi baru) dan membandingkannya dengan tabel `permissions` hasil `PermissionSeeder`: di `app/Policies` 3 berkas, 14 pemanggilan, 11 kode berbeda (R1: setiap literal berpola kode ada di tabel; R2: kode di Policy wajib literal); di seluruh `app/` (288 berkas) 42 pemanggilan literal di luar Policy (30 `->has($x, '<lit>')` + 12 `allows`; R3); T6: setiap method publik Policy (12) memeriksa kapabilitas. Kontrol positif: fixture `tests/Fixtures/Policies/CapabilityGuardFixturePolicy.php` (7 pelanggaran terencana, 4 bentuk tak bersalah). Policy baru otomatis ikut terpindai; kapabilitas baru (mis. `po.cancel`) wajib masuk `PermissionSeeder` di PR yang sama. `phpstan.neon`: hanya dua berkas baru masuk `paths`; PHPStan untuk seluruh `tests/` tetap utang (§6). Utang lunas: §6 "Utang dari Gate Fase 5" butir 2 (sebagian butir 3). Tidak ada perubahan kode produksi, seeder, atau PRD-10 | -- |
| 6.2a Jadwal Pemeliharaan Aset: backend dan mesin interval bersama | `[x]` | **Selesai 25 Oktober 2026 (issue #204, branch `feat/204-jadwal-pemeliharaan-backend`, tingkat A, tanpa tampilan; G-215 sampai G-224; dimerge PR #205, dc373e7).** Tabel `asset_maintenance_schedules` (+`tenant_id`, UNIQUE `asset_id`, indeks `ams_tenant_active_next_due_idx`; TANPA Jenis Pekerjaan, B1); model `AssetMaintenanceSchedule` (`asset_id` dan `tenant_id` tak berubah, `next_due_at`/`last_maintained_at` hanya di `unlocking()`), `AssetMaintenanceScheduleBuilder`, `Asset::maintenanceSchedule()`; penulis tunggal `MaintenanceScheduleEditor::save()` (buat-atau-ubah, urutan kunci aset -> status dari baris terkunci -> jadwal, UNIQUE sebagai konflik); `PUT assets/{asset}/maintenance-schedule` (`AssetPolicy::manageMaintenanceSchedule` = `asset.manage`); payload `MaintenanceSchedulePayload` (daftar putih, tanpa `due_state`). Mesin interval Tipe A dan jadwal dipindah ke `App\Support\Scheduling\DueDateCalculator` (+`normalizeDefinition`, `rederiveAnchor`); hasil Tipe A terbukti identik: 427 test / 1615 assertion sebelum (`php artisan test --fail-on-warning tests/Unit/ChildItems tests/Feature/Assets/ChildItems`) dan sesudah (perintah yang SAMA ditambah `tests/Unit/Scheduling/DueDateCalculatorTest.php`, karena berkas itu sudah pindah dari `tests/Unit/ChildItems`; bila seluruh `tests/Unit/Scheduling` dijalankan, `DueDateCalculatorEdgeCaseTest` dan `IntervalDefinitionTest` ikut terhitung dan angkanya lebih besar). Test MySQL M62 (naik-turun migrasi dan UNIQUE) dan M63 (dua pembuat jadwal aset berbeda tidak saling menahan). _(Teks sebelum merge: dikerjakan 25 Oktober 2026, menunggu review akhir dan persetujuan pemilik sebelum commit/merge.)_ | -- |
| 6.2b Master Jenis Pekerjaan dan layar Jadwal Pemeliharaan | `[x]` | **Selesai 26 Oktober 2026 (issue #208, branch `feat/208-jadwal-pemeliharaan-ui`, tingkat B, tanpa migrasi dan tanpa kapabilitas baru; G-228 sampai G-230; dimerge PR #209, d431e3a).** Master Jenis Pekerjaan SCR-L16 (`WorkTypeController` + `SaveWorkTypeRequest`, salinan pola Divisi, rute `master-data/work-types` di grup `can:master.other.manage`, entri terakhir `MasterDataCatalog`); tab Jadwal Pemeliharaan di Detail Aset SCR-C15 (`MaintenanceScheduleTab` + dialog Buat/Ubah + dialog Nonaktifkan, komponen di `resources/js/components/assets/maintenance-schedule/`; menggantikan teks kerangka `ui.asset_detail.placeholder.schedule`, yang dihapus, K4 di G-215). Backend jadwal 6.2a tidak diubah; teks `validation.custom.maintenance_schedule.asset_locked` diganti. Pemakaian Jenis Pekerjaan di `EloquentAssetUsageProvider::sources()` TIDAK di sini: milik 6.3 (G-215 butir 1), jadi kolom "Jml. Pemakaian" bernilai 0 sampai 6.3. Test: `WorkTypeMasterTest` (P1 sampai P5), `MaintenanceScheduleTextTest` (P9), pembaruan `MasterDataControllerTest` (P6), `MenuBuilderTest` (P7), `MasterUsageQueryCountTest` (P8, lihat G-230), vitest tab/dialog/halaman (V1 sampai V18). _(Teks sebelum merge: dikerjakan 26 Oktober 2026, menunggu review akhir dan persetujuan pemilik sebelum commit/merge.)_ | SCR-C15, SCR-L16 |
| 6.2d Penonaktifan jadwal saat hibah | `[x]` | **Selesai 26 Oktober 2026 (issue #216, branch `feat/216-hibah-nonaktifkan-jadwal`, tingkat A, tanpa migrasi dan tanpa kapabilitas baru; seed tetap 57/180; dimerge PR #217, 18bf7c9; G-232 sampai G-240).** Saat aset berstatus Dihibahkan, jadwal pemeliharaannya dinonaktifkan di transaksi hibah yang sama (keputusan pemilik 25 Okt 2026, G-222, G-227): `InterTenantGrantor::closeAtOrigin()` memanggil `MaintenanceScheduleEditor::deactivateForGrant()` sesudah `markGrantedInterTenant()`; penulis jadwal tetap `MaintenanceScheduleEditor` (C44 = A). Urutan kunci aset -> status -> Buku -> jadwal (kunci utama). Test: `MaintenanceScheduleGrantTest` (S1-S11, SQLite) dan `MaintenanceScheduleGrantConcurrencyTest` (M64a, M64b, M65, M66a, M66b, MySQL), semuanya dibuktikan merah lewat mutasi lokal | -- |
| 6.3a Pemeliharaan internal: backend | `[x]` | **Selesai 26 Oktober 2026 (issue #220, branch `feat/220-pemeliharaan-internal-backend`, tingkat A, tanpa tampilan; G-241 sampai G-248; menunggu merge).** _(Teks sebelum merge: dikerjakan 26 Oktober 2026, dua commit lokal 4bd14bb dan 1a5314c, menunggu review akhir dan persetujuan pemilik sebelum push/merge; hash merge diisi PR dokumen berikutnya.)_ Tabel `asset_maintenances` (migrasi `2026_10_27_010001`; +`tenant_id`, hanya-tambah lewat `AppendOnly`, kolom baru `maintenance_date`, foto sebelum dan sesudah, TANPA kolom jalur vendor); model `AssetMaintenance` + factory + `Asset::maintenances()`; penulis tunggal `MaintenanceRecorder::record()` (tidak pernah menulis tabel `assets`); `MaintenanceScheduleEditor::applyMaintenance()` (kotak "Perbarui jadwal") dan `DueDateCalculator::nextAfter()` (pengejaran); `POST assets/{asset}/maintenances` dan `GET assets/{asset}/maintenances/{maintenance}/photo/{kind}` (foto disk privat dari `config('inventory.maintenance_photo_disk')`, dilayani controller); `AssetPolicy::recordMaintenance`; payload Detail Aset (`MaintenanceRecordPayload`); Jenis Pekerjaan terdaftar di `EloquentAssetUsageProvider::sources()` (menutup P4 bagian Jenis Pekerjaan dan C45). Tanpa kapabilitas baru (seed tetap 57 / 180). Test: SQLite R1-R29 (file baru di `tests/Feature/Maintenance/` dan `tests/Unit/Scheduling/DueDateCalculatorNextAfterTest.php`), penjaga statis `MaintenanceLockPatternGuardTest`, penjaga kapitalisasi `MaintenanceCapitalizationGuardTest`, MySQL M67 sampai M74; bukti dan batasnya jujur di G-247 | -- |
| 6.3b Pemeliharaan internal: layar | `[ ]` | **Berikutnya.** Tingkat B. Tab Riwayat Pemeliharaan di Detail Aset (terlihat pemegang `asset.view`, K9; biaya dan pencatat hanya bila `maintenance_records[].cost`/`created_by_name` terisi, G-243) dan dialog Catat Pemeliharaan (multipart, dua foto opsional, kotak "Perbarui jadwal" dengan `expected_next_due_at` dibekukan dari `maintenance_record_schedule`, nonaktif beralasan lewat `maintenance_record_locked_reason`); teks `lang/id/ui.php` (kunci `ui.maintenance_record.*` baru berisi dua kunci flash), helper Wayfinder, vitest; frame FigCraft (sumber desain, G-231). Tab placeholder `maintenance_history` diganti. Tidak mengubah backend 6.3a tanpa rencana | SCR-G02 |
| 6.4 Rekomendasi Pemeliharaan Rutin | `[ ]` | Baca saja. Kategori Upcoming = jatuh tempo bulan berjalan (G-204), Due, Overdue; SATU sumber rumus jatuh tempo/terlewat (pola `LoanTiming` + builder, G-148) | SCR-G01 |
| 6.5a Backend PO | `[ ]` | `purchase_orders`, `purchase_order_items`, `po_number_counters`; Draft Rutin/Insidental; satu tenant (G-208) dan satu vendor berperan Vendor; nomor PO G-194; Draft boleh diubah, Terbit membeku, satu aset satu PO aktif di database (G-195); **mengganti jawaban "modul belum ada" untuk PO aktif di tiga pemanggil kontrak G-71 (`AssetMover`, `AssetLoanRecorder`, `InterTenantGrantor`) dan memasang `AssetStatusChanger` ke kontrak yang sama dengan pengecualian usulan vendor (G-193)**; kapabilitas `po.cancel` (G-200: seed 58 permission / 183 `role_permissions`, PRD-10, `PermissionMatrixSeedTest`); pemakaian `partners` oleh PO di `EloquentAssetUsageProvider::sources()` (G-212; `UsageSourceCoverageTest`). Penulis: `PurchaseOrderWriter`, `PoNumberIssuer`, `PurchaseOrderLifecycle`, `ActivePurchaseOrderConditions`. Review `arsitek-opus` di tengah dan di akhir; test MySQL urutan kunci | -- |
| 6.5b Layar PO | `[ ]` | Kerangka tab Daftar PO/Buat PO Rutin/Buat PO Insidental/Detail PO; chip Kanal 2 "Dalam PO Aktif" di `ConditionKind`; filter di Daftar Aset; alasan nonaktif di SCR-C03 (ST-P4) | SCR-G03, G04, G05, G06 (kerangka tab), SCR-C03 |
| 6.6 Dokumen PO | `[ ]` | Cetak PO, Unggah PO ber-TTD (Draft -> Terbit), Batalkan PO dengan alasan (`po.cancel`; sesi kerja yang berjalan ditutup otomatis, G-200); penulis `PurchaseOrderLifecycle` + `PurchaseOrderFiles` (disk privat, pola `GrantDocumentFiles`, G-205) | SCR-G07, G08, G15 |
| 6.7-dok ADR-0013 Akses Vendor | `[ ]` | Dokumen saja: ADR-0013 sebagai penambahan atas ADR-0001 (bukan pembukaan ulang) sesuai G-198, bersama catatan perluasan ADR-0010 (G-201) dan keputusan yang menyertainya. Harus Accepted sebelum kode 6.7 | -- |
| 6.7 Sesi kerja vendor dan token | `[ ]` | Buka/tutup sesi, token tampil sekali, hash `utf8mb4_bin`, tukar token di URL menjadi cookie sesi di H01, rate limit, pencabutan, penutupan otomatis G-199 (dihitung saat dibaca, 60 hari sejak `first_work_at`, peringatan H-7); tabel `work_sessions` (+`tenant_id`, `first_work_at`, `closed_reason`); penulis `WorkSessionManager`. **Tingkat A tertinggi (auth produksi, isolasi tenant)** | SCR-G09, SCR-H01, SCR-H07 |
| 6.8 Portal Vendor: pengerjaan | `[ ]` | Scan dalam lingkup token, jam mulai/selesai per aset, foto sebelum/sesudah, URGENT, kirim -> crosscheck sistem -> Terbit -> Dalam Pengerjaan otomatis; penulis `VendorWorkRecorder`; teks Portal lewat `lang/id/` (G-201) | SCR-H02, H03, H04, H06 |
| 6.9 Usulan status vendor dan persetujuan | `[ ]` | Usulan H05 + persetujuan G10 -> `AssetStatusChanger` dengan sumber baru (dikecualikan dari larangan G-193); baris Tindak Lanjut lahir untuk usulan disetujui DAN ditolak (BR-45); tabel `vendor_status_proposals`, `follow_up_items`; penulis `VendorProposalDecider` | SCR-H05, SCR-G10 |
| 6.10 Daftar Tindak Lanjut | `[ ]` | Penulis `FollowUpCloser`; tombol Penghapusan dan Penggantian nonaktif beralasan sampai Fase 8 (G-206) | SCR-G11 |
| 6.11 Crosscheck, Draft Konfirmasi, Pembayaran | `[ ]` | Crosscheck -> Selesai; Draft Konfirmasi (Ditutup); Pembayaran PO (tabel hanya-tambah, `payment_status` dihitung, G-196) dan biaya pemeliharaan vendor (G-197); penulis `PurchaseOrderPaymentRecorder` | SCR-G14, G12, G13 |
| 6.12a Integration Test Fase 6: SQLite | `[ ]` | Pola 5.8a. Skema pembayaran/biaya boleh disesuaikan di sini (temuan fase testing, G-196/G-197) | -- |
| 6.12b Integration Test Fase 6: MySQL | `[ ]` | Pola 5.8b (urutan kunci, token, penutupan sesi). Boleh menyesuaikan skema pembayaran/biaya | -- |
| 6.13 Phase Gate Fase 6 | `[ ]` | Enam butir Gate §11 terkutip ke bukti + uji asap peramban pemilik; menutup M5 Maintenance Ready | -- |

**Ringkasan teknis per checkpoint** (ukuran adalah perkiraan perencanaan, bukan janji). Tingkat risiko menurut CLAUDE.md "Pembagian Subagent": A = menyentuh penulis data, urutan kunci, migrasi, isolasi tenant, atau auth produksi; B = kode produksi tanpa hal itu atau checkpoint test sebagai bukti Gate; C = dokumen atau teks saja.

| Checkpoint | Tingkat | Ukuran · Risiko | Tabel / migrasi | Penulis tunggal | Kapabilitas | Review Opus | Bergantung pada |
| --- | --- | --- | --- | --- | --- | --- | --- |
| 6.0 | C | Sedang · Rendah | -- | -- | -- | Tanpa (kecuali diminta) | Gate 5.9 |
| 6.1 | B | Kecil · Rendah | -- | -- | -- | Akhir | 6.0 |
| 6.2a | A | Sedang · Sedang | `asset_maintenance_schedules` | `MaintenanceScheduleEditor` | kapabilitas edit aset + `maintenance.view` (G-207, G-225) | Tengah + akhir | 6.1 |
| 6.2b | B | Sedang · Rendah | -- (tanpa migrasi) | -- (Master Jenis Pekerjaan memakai pola Divisi; tab jadwal memakai rute 6.2a) | `master.other.manage` (sudah ada; seed tetap 57 / 180) | Akhir | 6.2a |
| 6.2d | A | Kecil · Sedang | `asset_maintenance_schedules` | `MaintenanceScheduleEditor` (`deactivateForGrant()`); `InterTenantGrantor::closeAtOrigin()` hanya memanggil (C44 = A, G-232) | -- (tanpa pemeriksaan kapabilitas di jalur hibah, G-233) | Tengah + akhir | 6.2b |
| 6.3a | A | Sedang · Sedang | `asset_maintenances` | `MaintenanceRecorder` (+ `MaintenanceScheduleEditor::applyMaintenance()` untuk jadwal) | `maintenance.record-without-vendor` (sudah ada) DAN `maintenance.view` (G-243) | Tengah + akhir | 6.2d |
| 6.3b | B | Sedang · Rendah | -- | -- (layar memakai rute 6.3a) | -- | Akhir | 6.3a |
| 6.4 | B | Kecil · Rendah | -- | -- | `maintenance.view` | Akhir | 6.2 |
| 6.5a | A | **Besar · Tinggi** | `purchase_orders`, `purchase_order_items`, `po_number_counters` | `PurchaseOrderWriter`, `PoNumberIssuer`, `PurchaseOrderLifecycle`, `ActivePurchaseOrderConditions` | `po.create` (ada), `po.cancel` (baru) | Tengah + akhir; test MySQL | 6.1, 6.3 |
| 6.5b | B | Sedang · Sedang | -- | -- | `maintenance.view`, `po.create` | Akhir | 6.5a |
| 6.6 | A | Sedang · Tinggi | kolom berkas (disk privat) | `PurchaseOrderLifecycle`, `PurchaseOrderFiles` | `po.upload-signed`, `po.cancel` | Tengah + akhir | 6.5b |
| 6.7-dok | C | Kecil · Rendah | -- | -- | -- | Tanpa (kecuali diminta) | 6.6 |
| 6.7 | A | **Besar · Tinggi** | `work_sessions` | `WorkSessionManager` | `vendor.work-session.open` (sudah ada) | Tengah + akhir; test MySQL | 6.7-dok |
| 6.8 | A | **Besar · Tinggi** | kolom pengerjaan (jam, foto) | `VendorWorkRecorder` | -- (token, bukan pengguna) | Tengah + akhir | 6.7 |
| 6.9 | A | Sedang · Tinggi | `vendor_status_proposals`, `follow_up_items` | `VendorProposalDecider` | `vendor.status-proposal.approve` (sudah ada) | Tengah + akhir | 6.8 |
| 6.10 | A | Sedang · Sedang | -- | `FollowUpCloser` | `maintenance.followup.manage` (sudah ada) | Tengah + akhir | 6.9 |
| 6.11 | A | Sedang-Besar · Tinggi (uang) | tabel pembayaran | `PurchaseOrderPaymentRecorder` | `po.payment.record`, `po.payment.view`, `maintenance.confirmation.issue`, `maintenance.confirmation.upload` | Tengah + akhir | 6.10 |
| 6.12a | B | Sedang · Rendah | -- | -- | -- | Akhir | 6.1-6.11 |
| 6.12b | B | Sedang · Sedang | -- | -- | -- | Akhir | 6.12a |
| 6.13 | A (bukti) | Sedang · Sedang | -- | -- | -- | Phase Gate | 6.12b |

Nama kelas dan tabel adalah rencana arsitek dan boleh bergeser; satu-satunya penulis tiap tabel tetap prinsipnya (CLAUDE.md "Konvensi Coding"). Kode kapabilitas yang sudah ada dan yang baru diperiksa lagi di `database/seeders/PermissionSeeder.php` saat checkpoint dikerjakan.

**Prasyarat dari Fase 5** (P1 sampai P9; semuanya sudah tercatat di §6 "Utang dari Gate Fase 5", G-189, dan handoff Fase 6):

| No | Prasyarat | Tempat dikerjakan |
| --- | --- | --- |
| P1 | Penjaga statis kapabilitas Policy (pindai literal `'x.y'` di `app/Policies` terhadap tabel `permissions`); kerjakan SEBELUM Policy baru | 6.1 (SELESAI 25 Okt 2026, G-214) |
| P2 | Kontrak `AssetTransactionConditions` (G-71) menjawab "PO aktif" sungguhan di tiga pemanggil; `AssetTransactionConditionsGuardTest` merah begitu `purchase_orders` lahir | 6.5a |
| P3 | Chip Kanal 2 "Dalam PO Aktif" di `ConditionKind` dan filter Daftar Aset | 6.5b |
| P4 | `EloquentAssetUsageProvider::sources()` untuk Jenis Pekerjaan dan Mitra/`partners` (tanpa itu `LogicException`, `UsageSourceCoverageTest`) | Jenis Pekerjaan: 6.3a (pemakai pertamanya `asset_maintenances`; dikoreksi 25 Okt 2026, G-215 butir 1, karena jadwal tidak memuat Jenis Pekerjaan; **SELESAI 26 Okt 2026**, G-241 K1 = A, C45); Mitra: 6.5a |
| P5 | `AssetStatusChanger` tetap satu-satunya jalur status; sumber baru "usulan vendor" disetujui lewat jalur resmi | 6.5a (kontrak) dan 6.9 |
| P6 | ADR-0013 Akses Vendor ditulis dan Accepted sebelum kode sesi vendor | 6.7-dok |
| P7 | Konvensi `DateField`, daftar tertunda (`DeferredList`), dan batas `DialogContent` (G-191) dipakai layar baru | semua checkpoint layar |
| P8 | Celah pembaruan massal `assets` (`Asset::query()->update`, `DB::table('assets')`) DILARANG dipakai kode Fase 6; ditutup lewat review | semua penulis Fase 6 |
| P9 | PHPStan untuk `tests/` (opsional) | 6.1 (SEBAGIAN 25 Okt 2026, G-214: dua berkas baru masuk `paths`; sisanya ditunda, tetap utang §6) |

**Bagian paling berisiko** (review Opus tengah + akhir):

1. **Urutan kunci 6.5a.** Penulis PO mengunci ASET dulu (urut `id` huruf kecil `SORT_STRING`, G-125), baru baris PO (G-70 butir 1). Pemanggil kontrak G-71 membaca keanggotaan PO dengan kunci bersama sesudah aset terkunci (mekanisme sama dengan G-106; snapshot REPEATABLE READ di `moveMany`). Akibatnya kontrak berubah dari "tanpa kunci" menjadi "berkunci bersama di jalur berkunci, tanpa kunci di jalur petunjuk" dan memerlukan memo per aset di daftar supaya tidak N+1 (G-106/G-128). **Catatan keselarasan yang HARUS dikerjakan di 6.5a:** docblock `AssetTransactionConditions::isInActivePurchaseOrder()` ("baca-saja: tanpa kunci") bertentangan dengan komentar `AssetMover::moveMany()` dan dengan G-106/G-128; harus diselaraskan.
2. **Token vendor 6.7 dan 6.8.** Hash `utf8mb4_bin`, tampil sekali, lingkup hanya PO dari sesinya, rate limit, tanpa `TenantContext::runWithout()`, pelaku vendor tercatat sebagai `work_session_id` bukan `users`. Bukti Gate: token A tidak membuka PO B atau tenant lain; token salah huruf besar/kecil ditolak (kolasi); rate limit berfungsi.
3. **Aturan uang 6.11.** Pembayaran hanya-tambah, `payment_status` dihitung, biaya jalur vendor = `total_price` PO (G-196, G-197); kapitalisasi BR-150 TIDAK dikerjakan tetapi dijaga supaya tidak terlewat diam-diam.
4. **Status aset dari aktor non-pengguna 6.9.** Usulan vendor menjadi perubahan status lewat persetujuan pengguna Inventaris; `AssetStatusChanger` dengan sumber baru dikecualikan dari larangan PO aktif (G-193), jangan melonggarkan selain itu.
5. **Penutupan sesi dihitung saat dibaca (G-199).** `closed_at` bisa tertinggal kosong; laporan wajib membaca status dari perhitungan, bukan dari kolom.

**Di luar lingkup Fase 6:**

- Tombol Penghapusan dan Penggantian di Daftar Tindak Lanjut yang berfungsi (Fase 8; G-206).
- Kapitalisasi biaya pemeliharaan BR-150/DD-35 (>= 75% ke `asset_depreciations`): Fase 9, dengan penjaga sepola G-71 (G-197).
- Pengecualian BR-87 untuk scan audit dan Periode Stock Opname BR-142: Fase 7 (kontrak G-71 sisi audit tidak diubah).
- Dashboard data asli, laporan, notifikasi (termasuk notifikasi sesi mendekati batas atau pengingat jadwal): Fase 10; dashboard Fase 6 tetap fixture dengan tautan hidup (G-209, ADR-0004).
- Menyalakan SSR (G-188 butir 9) dan konfirmasi Bendahara untuk nilai hibah: tidak terkait Fase 6.

**Temuan untuk fase testing (6.12):** kolom/skema **pembayaran** (G-196) dan **biaya** pemeliharaan (G-197) ditetapkan sementara menurut keputusan 24 Oktober 2026 dan **boleh disesuaikan di checkpoint 6.12a/6.12b** bila uji menemukan bentuk yang lebih tepat (kelebihan bayar, satu atau banyak invoice, pemetaan biaya jalur vendor). Perubahan skema itu diperlakukan sebagai temuan fase testing (dicatat di sini dan di `database-schema.md` §5.2 "Rencana Fase 6"), bukan penyimpangan.

**Keputusan baru, 22 sampai 24 Oktober 2026** (checkpoint 6.0, issue #200; butir G lanjut dari G-191):

| No | Pertanyaan | Keputusan |
| --- | --- | --- |
| G-192 | Arti "PO aktif" (BR-137, BR-87, G-86, G-76) | **KEPUTUSAN PEMILIK 22-24 Okt 2026.** PO berstatus **Terbit, Dalam Pengerjaan, dan Selesai, sampai Ditutup** dihitung aktif; **Draft tidak**. Alasan: fisik aset dianggap di vendor sejak PO sah (BR-37) sampai PO diarsipkan. Bila salah: aset dipindah selagi di vendor, atau terkunci karena Draft terlupa. Definisi tercatat di PRD-07 FR-13 ("PO aktif"). Menutup pertanyaan lama "definisi rinci PO aktif" |
| G-193 | Larangan selama PO aktif, termasuk ubah status manual (BR-44) | **KEPUTUSAN PEMILIK 22-24 Okt 2026.** Selain pindah (BR-137), pinjam (G-86), dan hibah yang sudah ada, **ubah status MANUAL juga dilarang** selama PO aktif (BR-44); edit data aset tetap boleh. **Konsekuensi yang dicatat:** `AssetStatusChanger` ikut memanggil kontrak kondisi transaksi (G-71), dan jalur persetujuan usulan vendor (SCR-G10 -> `AssetStatusChanger` dengan sumber baru) **DIKECUALIKAN** dari larangan; tanpa pengecualian, persetujuan usulan akan ditolak PO-nya sendiri. Menyentuh penulis inti: **tingkat A**, dikerjakan di 6.5a (kontrak) dan 6.9 (jalur usulan) |
| G-194 | Nomor PO | **KEPUTUSAN PEMILIK 22-24 Okt 2026.** Nomor terbit saat **Draft disimpan**; tahun = tahun WIB dari tanggal pembuatan; **lubang nomor dibolehkan** (Draft dibatalkan); pola `AssetNumberIssuer` (`prepare()` di luar transaksi, G-67). Format dan counter per tenant/jenis/tahun mengikuti PRD-07 FR-13 dan PRD-01 FR-04 |
| G-195 | Aturan Draft dan keanggotaan aset | **KEPUTUSAN PEMILIK 22-24 Okt 2026.** Draft boleh diubah; setelah **Terbit PO beku**; satu aset paling banyak **satu PO aktif**, dijaga di database (G-70 butir 4: pola UNIQUE lapis terakhir) |
| G-196 | Pembayaran PO | **KEPUTUSAN PEMILIK 22-24 Okt 2026 (inti).** Tabel pembayaran hanya-tambah (tanggal, nominal, berkas); `payment_status` (Belum Dibayar, Dibayar Sebagian, Lunas; H-38) **dihitung** dari jumlah bayar dibanding total PO; dicatat Admin, Inventaris, Bendahara (H-39). Menutup C41. **Pemilik 24 Okt 2026: sementara ikut ini; kolom/skema pembayaran dan biaya boleh disesuaikan di checkpoint testing (6.12). CATAT SEBAGAI TEMUAN UNTUK FASE TESTING.** **Pertanyaan turunan BELUM dijawab** (kelebihan bayar, satu atau banyak invoice): lihat "Pertanyaan terbuka" di bawah; saran arsitek ditulis di sana sebagai usulan, **bukan keputusan**. Konfirmasi Bendahara ditunggu dan tidak memblokir |
| G-197 | Biaya pemeliharaan | **KEPUTUSAN PEMILIK 22-24 Okt 2026 (inti).** Jalur vendor: `asset_maintenances.cost` = `total_price` baris PO; jalur internal: isian. Kapitalisasi BR-150/DD-35 (>= 75% ke `asset_depreciations`) **ditunda ke Fase 9** dengan penjaga sepola G-71 supaya tidak terlewat diam-diam. Sama seperti G-196: boleh disesuaikan di checkpoint testing (**temuan untuk fase testing**) |
| G-198 | ADR-0013 Akses Vendor | **KEPUTUSAN PEMILIK 22-24 Okt 2026.** DIBUAT sebagai ADR sendiri di checkpoint dokumen terpisah **6.7-dok**, sebelum kode sesi vendor; penambahan atas ADR-0001, bukan pembukaan ulang. Isi yang ditetapkan: sumber konteks tenant dari sesi kerja; token acak disimpan sebagai hash `utf8mb4_bin` dan tampil sekali; tukar token di URL menjadi cookie sesi di H01; lingkup hanya PO dari sesinya; rate limit; pencabutan; daftar putih data yang dibaca vendor; pelaku vendor tercatat sebagai `work_session_id`, bukan `users`. **ADR-0013 BELUM ditulis di 6.0** |
| G-199 | Penutupan otomatis sesi kerja vendor (BR-153, DD-38, H-36) | **KEPUTUSAN PEMILIK 22-24 Okt 2026. AMANDEMEN atas keputusan 16 Sep 2026 (H-36, "tanpa aktivitas 60 hari berturut-turut"; teks lama ditandai digantikan di PRD-07 dan UI Blueprint, tidak dihapus diam-diam).** "Sesi" = **sesi kerja vendor** (`work_sessions`: dibuka Inventaris pada PO Terbit dengan nomor SPK, token untuk Portal Vendor), BUKAN sesi login pengguna internal. (1) Sesi ditutup otomatis **60 hari SETELAH HARI PERTAMA PENGERJAAN** (jam mulai pertama yang tercatat di sesi itu; kolom baru `first_work_at` pada `work_sessions`); hitungan **TIDAK mulai ulang oleh aktivitas**. (2) Sesi yang sudah dibuka tetapi belum ada pengerjaan: batas aman 60 hari sejak sesi dibuka (disetujui pemilik). (3) Pemilik menyatakan pekerjaan vendor yang melewati 60 hari itu **umum**. (4) **Mekanisme B = dihitung saat dibaca** (tanpa penjadwal, pola G-85): token ditolak dan penutupan ditulis saat token dipakai atau saat Inventaris membuka daftar sesi SCR-G09; konsekuensi: `closed_at` bisa tertinggal kosong untuk sesi yang tak pernah disentuh, jadi **laporan WAJIB membaca status dari perhitungan**. (5) Peringatan "menjelang batas": **H-7** (7 hari sebelum batas). (6) Penutup yang dibedakan di SCR-H07: "ditutup petugas" lawan "ditutup otomatis" (`closed_reason`; nilai ketiga `po_dibatalkan`, G-200). Amandemen tercatat di PRD-07 (BR-153, FR-14, ringkasan H-36), UI Blueprint SCR-G09 (umur sesi dihitung dari hari pertama pengerjaan, peringatan H-7), X-01, SCR-H07 |
| G-200 | PO dibatalkan saat sesi masih berjalan; wewenang Batal PO (menutup C38) | **KEPUTUSAN PEMILIK 22-24 Okt 2026.** (1) Sesi ditutup otomatis dengan penyebab "PO dibatalkan" (`closed_reason = po_dibatalkan`); riwayat dan pekerjaan yang tercatat tetap ada. (2) Pembatal = pemegang **kapabilitas baru `po.cancel`** (nama usulan, mengikuti pola kode `po.create`, `po.sign-physical`, `po.upload-signed`, `po.payment.record`): **Admin, Inventaris, dan Sarpras** (UI Blueprint SCR-G15). **Dampak yang dicatat, BELUM diterapkan di 6.0:** matriks seed 57 permission / 180 `role_permissions` menjadi **58 / 183**; baris matriks PRD-10, `PermissionSeeder`, `RolePermissionSeeder`, dan `PermissionMatrixSeedTest` diubah sekaligus di checkpoint **6.5a**. Di 6.0 PRD-10 hanya diberi catatan teks "rencana" di luar tabel yang dibaca test |
| G-201 | Sumber teks Portal Vendor (menutup C40) | **KEPUTUSAN PEMILIK 22-24 Okt 2026.** Opsi A: tetap `lang/id/` lewat prop portal sendiri (halaman portal tidak punya sesi pengguna yang membawa grup `ui` bersama). ADR-0010 diperluas lewat catatan di ADR-0013. Portal Vendor dibangun di Fase 6 (UI Blueprint §0.3 dikoreksi dari "Fase 7") |
| G-202 | Sesi vendor per PO | **KEPUTUSAN PEMILIK 22-24 Okt 2026.** Satu sesi terbuka per PO; aset yang belum selesai dilanjutkan pada baris pekerjaan yang sama di sesi berikutnya (BR-47) |
| G-203 | `tenant_id` pada semua tabel Fase 6 | **DEFAULT, disetujui pemilik 24 Okt 2026 (kelompok G-203 sampai G-212).** Semua tabel Fase 6 diberi `tenant_id` + `TenantScope` (ADR-0001). Skema `database-schema.md` §5.2 belum menuliskannya untuk `work_sessions`, `asset_maintenances`, `purchase_order_items`, `vendor_status_proposals`, `follow_up_items`, `asset_maintenance_schedules` (preseden 5.1a, `asset_transfers`); kunci asing ke tabel nyata `partners`, bukan `mitra` (nama ERD lama). Tercatat sebagai rencana di `database-schema.md` §5.2 |
| G-204 | Arti kategori "Upcoming" | **DEFAULT, disetujui pemilik 24 Okt 2026.** Upcoming (§11 6.2) = "jatuh tempo bulan berjalan" menurut SCR-G01; tanpa jendela waktu tambahan |
| G-205 | Berkas PO, Konfirmasi, invoice, foto vendor | **DEFAULT, disetujui pemilik 24 Okt 2026.** Di disk privat dan disajikan lewat controller (pola `GrantDocumentFiles`); foto vendor tidak menggantikan foto utama aset (BR-49) |
| G-206 | Penghapusan dan Penggantian di Daftar Tindak Lanjut (SCR-G11) | **DEFAULT, disetujui pemilik 24 Okt 2026.** Tombol Penghapusan dan Penggantian nonaktif beralasan sampai Fase 8; tindak lanjut ditutup manual dengan catatan atau lewat Pemindahan; Pemindahan TIDAK menutup baris otomatis (FR-15 tidak tegas) |
| G-207 | Kapabilitas Master Jenis Pekerjaan dan Jadwal | **DEFAULT, disetujui pemilik 24 Okt 2026.** Master Jenis Pekerjaan memakai `master.other.manage` (sepola Peminjam); Jadwal pemeliharaan: Admin/Inventaris/Sarpras memakai kapabilitas edit aset (UI Blueprint ±baris 872); tanpa kapabilitas lihat/edit jadwal tersendiri |
| G-208 | PO satu tenant | **DEFAULT, disetujui pemilik 24 Okt 2026.** FR-13 ditegakkan di penulis; tidak ada PO lintas tenant |
| G-209 | Dashboard Fase 6 | **DEFAULT, disetujui pemilik 24 Okt 2026.** Tetap fixture, hanya tautan hidup (G-96, G-150, ADR-0004) |
| G-210 | Mesin interval Jadwal Pemeliharaan | **DEFAULT, disetujui pemilik 24 Okt 2026.** Diangkat dari kode Tipe A (`ChildItemSettler::nextDueFor`) menjadi satu kalkulator bersama; wajib dibuktikan tidak mengubah hasil 4.5a (BR-169: pola, bukan entitas) |
| G-211 | Keterlihatan biaya dan nama pelaku di Riwayat Pemeliharaan (C23) | **DEFAULT, disetujui pemilik 24 Okt 2026.** C23 diperluas ke tab Riwayat Pemeliharaan; selama pemilik belum memutuskan C23, semua pemegang kapabilitas lihat aset/pemeliharaan melihat biaya |
| G-212 | Mitra nonaktif atau berganti peran selagi ada PO aktif | **DEFAULT, disetujui pemilik 24 Okt 2026.** Buang Mitra ditahan lewat `UsageSource`; ganti peran tidak memengaruhi PO lama |
| G-213 | Sesi lanjutan dan nomor SPK (akibat G-199 dan "umum") | **DEFAULT arsitek, BELUM DIKONFIRMASI pemilik.** BR-41 menulis "satu SPK = satu sesi, dipakai beberapa hari tetap satu sesi panjang", tetapi batas 60 hari sejak pengerjaan pertama membuat pekerjaan lebih panjang ditutup di tengah jalan. Default: sesi lanjutan boleh memakai **nomor SPK yang sama** (BR-47 "lanjut sesi berikutnya"; token baru, sesi baru, baris pekerjaan yang belum selesai dilanjutkan sesuai G-202); BR-41 diamandemen menjadi "satu SPK = satu sesi pada satu waktu" (tanda amandemen di PRD-07 BR-41 berlabel default). Berlaku sampai pemilik keberatan. Apakah SPK baru diwajibkan: pertanyaan terbuka |
| G-214 | Penjaga statis kapabilitas Policy (25 Okt 2026, 6.1, issue #202) | **KEPUTUSAN PEMILIK 25 Okt 2026 ("semua sesuai saran"):** (1) ruang lingkup B: seluruh `app/` (Policy, literal di controller dan kelas pendukung, `Gate::allows`, `UserAccessPolicy`), bukan hanya `app/Policies`; (2) PHPStan untuk `tests/` ditunda (tetap utang §6 butir 3: 799 galat di 101 berkas), tetapi dua berkas baru 6.1 masuk `paths`; (3) T6: setiap method publik Policy wajib memeriksa kapabilitas (ADR-0003, konvensi `Gate::after`). **Aturan (rancangan arsitek, diterapkan apa adanya):** R1 di `app/Policies` setiap literal string berpola kode (pola lebar, supaya `Asset.View` dan `asset.loan_record` tertangkap) wajib ada di `permissions`; R2 di Policy argumen kode `->has($x, ...)` dan argumen pertama `allows/denies/check/authorize/can/cannot` wajib TEPAT satu literal (enum kapabilitas atau penyambungan string di Policy ditolak); R3 di seluruh `app/` literal pada `->has($x, '<lit>')` (berdasarkan JUMLAH argumen, bukan nama variabel) dan pada `allows/denies/check/authorize/can/cannot('<lit bertitik>')` wajib ada di tabel. Pembandingan di PHP dengan kesamaan ketat (bukan query: kolasi MySQL tidak peka huruf). Pemindai memakai `PhpToken::tokenize()`; komentar tidak ikut. **TIDAK tercakup:** 34 literal `'capability' =>` di `MenuBuilder` dan `MasterDataCatalog` (utang baru, §6 butir 11) dan argumen dinamis di luar Policy (5 tempat: `AppServiceProvider:209`, `MasterDataCatalog:70,91`, `MenuBuilder:144,196`). **Risiko:** merah palsu bila kelak Policy memuat literal bertitik yang bukan kapabilitas (mis. kunci terjemahan); jalan keluarnya daftar `nonCapabilityLiterals()` di test, kosong, wajib beralasan per butir. **Kapabilitas baru Fase 6** (mis. `po.cancel` di 6.5a): tanpa perlakuan khusus; Policy + seed di PR yang sama = hijau, Policy tanpa seed = merah menunjuk berkas:baris. **Angka nyata:** `app/Policies` 3 berkas, 14 pemanggilan, 11 kode; `app/` 288 berkas, 56 pemanggilan literal, 42 di luar Policy, 21 kode berbeda |
| G-215 | Jadwal tanpa Jenis Pekerjaan, pengisian tenggat, dan pemecahan 6.2 (25 Okt 2026, 6.2a, issue #204) | **KEPUTUSAN PEMILIK 25 Okt 2026 ("semua sesuai saran").** (1) **B1:** jadwal TIDAK memuat Jenis Pekerjaan (MRD DD-47 dan skema); `sources()` untuk `master_work_types` tetap `[]` sampai 6.3 (`asset_maintenances` pemakai pertamanya); baris 6.2 dan P4 yang menaruh pendaftaran pemakaian di 6.2 dikoreksi (menutup C42). (2) **B2:** pengguna mengisi `next_due_at` pertama; `last_maintained_at` opsional. (3) **Pemecahan:** 6.2a backend + mesin bersama (ini), 6.2b layar + Master Jenis Pekerjaan SCR-L16 (menutup C43), 6.2c penawaran di wizard (G-224, usulan). (4) **K4 (catatan):** teks tab kosong `ui.asset_detail.placeholder.schedule` ("jadwal dapat diisi setelah fitur Pemeliharaan tersedia") TIDAK diubah di 6.2a; diganti di 6.2b |
| G-216 | Mesin interval bersama R2 (25 Okt 2026, 6.2a) | **KEPUTUSAN PEMILIK 25 Okt 2026 ("semua sesuai saran", pelaksanaan G-210).** `DueDateCalculator` pindah ke `App\Support\Scheduling` dan jadi SATU-SATUNYA mesin interval Tipe A dan jadwal: `next()`, `deriveAnchor()` (isi tidak berubah) + `normalizeDefinition()` dan `rederiveAnchor()` (aturan yang dulu tertulis di `ChildItemEditor`). `IntervalDefinitionException` netral; tiap penulis memetakan `reason` ke pengecualian domainnya (pesan dan kode alasan Tipe A tetap). Bukti: 427 test / 1615 assertion Tipe A sebelum dan sesudah; `DueDateCalculatorTest` dipindah (hanya `namespace`/`use` berubah); kasus karakterisasi yang bolong (basis tanggal bayar akhir bulan/tahun) ditutup di berkas BARU `DueDateCalculatorEdgeCaseTest`. **Koreksi spesifikasi oleh arsitek (review tengah):** tanda tangan `rederiveAnchor(IntervalType $newType, CarbonImmutable $periodDue, ?int $oldAnchorDay, bool $dueChanged)` tanpa parameter jenis lama (cabang "jenis lama null" tidak ada di kode lama dan mengubah hasil baris Tipe A dengan `interval_type` NULL tetapi `anchor_day` terisi; penulis jadwal saat membuat baris selalu mengirim `dueChanged = true`) |
| G-217 | Penulis jadwal dan penguncian (25 Okt 2026, 6.2a) | **DEFAULT, disetujui pemilik 25 Okt 2026 ("semua sesuai saran"), bagian S12 (status kustom Admin) = KEPUTUSAN PEMILIK 25 Okt 2026 (lihat di bawah).** `MaintenanceScheduleEditor::save()` satu-satunya penulis definisi jadwal (buat-atau-ubah, termasuk `is_active=false`; tanpa hapus; "tandai terpelihara" milik 6.3). Urutan kunci sama dengan `ChildItemEditor`: aset `lockForUpdate`, status dibaca dari baris terkunci (milik proses lewat `MasterStatus::isOwnedByProcess()` = penanda, bukan nama), lalu jadwal: id dicari TANPA kunci (`value('id')`) dan baris dikunci lewat KUNCI UTAMA hanya bila ada (`where('asset_id')->lockForUpdate()` pada baris yang belum ada memasang gap lock di UNIQUE `ams_asset_unique`, dan dua pembuat untuk aset BERBEDA bisa saling deadlock 1213; koreksi review akhir Opus, bukti M63, sekelas pelajaran M14c). Kunci aset menyerialkan dua pembuat untuk aset yang SAMA; UNIQUE `asset_id` lapis terakhir dan ditangkap DI LUAR transaksi sebagai alasan `conflict` (toast 303, bukan galat isian). `next_due_at`/`last_maintained_at` ditulis hanya di `unlocking()`, termasuk saat membuat. PO aktif dan peminjaman TIDAK menghalangi; jadwal tidak berubah otomatis saat status aset berubah (6.4 menyaring aset tidak aktif), KECUALI hibah: BA final menonaktifkan jadwal aset asal lewat `deactivateForGrant()` (G-227, G-232). Tanpa K-4 dan tanpa penguncian tenggat. Jangkar saat hanya jenis berganti: periode terakhir = `next_due_at` tersimpan. **Kontrak PUT (review akhir, A2; berlaku untuk 6.3 dan 6.2b):** kunci yang TIDAK dikirim = tidak berubah (`is_active`, `last_maintained_at`); `null` eksplisit pada `last_maintained_at` = dikosongkan; form 6.2b WAJIB mengirim `last_maintained_at` eksplisit. **S12 (KEPUTUSAN PEMILIK 25 Okt 2026: status kustom Admin yang mengunci transaksi tetap boleh punya jadwal yang diubah, sama dengan Item Anak; semula koreksi arsitek atas spesifikasi yang kontradiktif):** spesifikasi yang disetujui pemilik menulis status kustom Admin yang mengunci "tetap ditolak", sedangkan `MasterStatus::isOwnedByProcess()` (`is_system` + `mengunci_transaksi`) dan `ChildItemEditor::lockAsset` membiarkannya dapat dipilih manual; kode mengikuti penanda (status kustom Admin yang mengunci tetap boleh punya jadwal yang diubah), sejalan dengan G-224(d) |
| G-218 | Aturan isian jadwal (25 Okt 2026, 6.2a) | **DEFAULT, disetujui pemilik 25 Okt 2026.** Interval lewat mesin bersama ("sekali saja" tanpa nilai/basis; selain itu 1..100 dan basis wajib); `next_due_at` wajib, 2000-01-01 sampai 2099-12-31; `last_maintained_at` opsional, di rentang yang sama dan tidak melewati hari ini WIB (string `Y-m-d` lawan `FiscalCalendar::today()`, bukan cast `date`). Pesan galat di grup `validation.custom.maintenance_schedule` (reason) dan per request (tanggal); toast di `ui.maintenance_schedule.flash.*` |
| G-219 | Wewenang jadwal (25 Okt 2026, 6.2a) | **DEFAULT, disetujui pemilik 25 Okt 2026.** Simpan jadwal: `AssetPolicy::manageMaintenanceSchedule` = `asset.manage` (Admin, Inventaris, Sie Sarpras), literal langsung di badan method (penjaga 6.1); BUKAN `asset.child-item.manage` (test role kustom yang hanya memegang kapabilitas Item Anak). Lihat jadwal: `maintenance.view` (enam role, Auditor tidak). Rute `PUT assets/{asset}/maintenance-schedule` di dalam grup `asset.view` |
| G-220 | Payload Detail Aset untuk jadwal (25 Okt 2026, 6.2a) | **DEFAULT, disetujui pemilik 25 Okt 2026.** Daftar putih literal di `MaintenanceSchedulePayload`: `maintenance_schedule` = null atau TEPAT `{is_active, interval_type, interval_value, interval_basis, last_maintained_at, next_due_at}` (tanpa `id`, `tenant_id`, `anchor_*`, pelaku, `due_state`); `maintenance_schedule_hint` = TEPAT `{category_needs_schedule}` dibaca dari Sub-kategori Jenis Barang lewat `MasterCategory::effectiveValues()` (BR-174; BUKAN `assets.master_category_id`); `maintenance_schedule_locked_reason`; `can.manage_maintenance_schedule`. Tanpa `maintenance.view` ketiga prop = null. Keadaan jatuh tempo TIDAK dihitung di 6.2 (satu sumber di 6.4, pola G-148). Biaya query: payload itu sendiri TEPAT 3 query pada aset yang dimuat seperti di `show()` (jadwal `hasOne`, Sub-kategori Jenis Barang, induknya), dikunci `assertSame` di `AssetDetailMaintenanceScheduleTest`; penambahan pada seluruh `show()` diamati 31 -> 33 (tidak dikunci test), dan delta dengan/tanpa jadwal = 0 |
| G-221 | `tenant_id` tak berubah pada jadwal; jalur sisip pintas (25 Okt 2026, 6.2a, review tengah Opus) | **KEPUTUSAN arsitek.** `AssetMaintenanceSchedule::IMMUTABLE_COLUMNS = ['asset_id', 'tenant_id']` (builder ikut menolak). Jalur `insert`/`insertOrIgnore`/`insertGetId`/`insertUsing`/`updateOrInsert`, `DB::table()`, `truncate`, `saveQuietly` TIDAK ditutup dan diserahkan ke review. **Utang pola lama (JANGAN diubah di 6.2a):** `AssetChildItem` (`IMMUTABLE_COLUMNS = ['type','asset_id']`), `Asset`, dan builder lain membiarkan `tenant_id` dapat berubah dan sama-sama tidak menutup jalur `insert*`/`updateOrInsert`; dicatat di §6 |
| G-222 | Pertanyaan pemilik: hibah antar tenant dan jadwal (25 Okt 2026, 6.2a) | **TERJAWAB, KEPUTUSAN PEMILIK 25 Okt 2026:** (1) saat aset dihibahkan jadwalnya DINONAKTIFKAN (bukan disalin, bukan dibiarkan); (2) jadwal pada aset Dihapus/Hilang/Dihibahkan BOLEH dinonaktifkan ("oke dinonaktifkan"; diterapkan di 6.2a, G-226); (3) status kustom Admin yang mengunci transaksi tetap boleh punya jadwal yang diubah, sama dengan Item Anak (kode sudah benar); (4) menulis jadwal mensyaratkan `asset.manage` DAN `maintenance.view` (G-225). **Hook penonaktifan saat hibah TIDAK diimplementasikan di 6.2a:** ia menyentuh penulis hibah Fase 5 (`InterTenantGrantor`, `AssetStatusChanger::markGrantedInterTenant`; tingkat A) dan menjadi checkpoint BARU **6.2d** (G-227). _(Teks pertanyaan semula dipertahankan:)_ **PERTANYAAN TERBUKA untuk pemilik (dokumen tidak menjawab; tidak diisi sendiri).** Saat aset dihibahkan: (a) jadwal TIDAK disalin ke aset baru di tenant tujuan; (b) jadwal di aset asal (berstatus Dihibahkan) tetap aktif. Default perilaku sekarang: tidak ada perlakuan khusus; 6.4 menyaring aset yang tidak aktif. Perlu keputusan pemilik sebelum 6.4: (1) saat aset dihibahkan apakah jadwalnya disalin, dinonaktifkan, atau dibiarkan; (2) bolehkah jadwal pada aset Dihapus/Hilang/Dihibahkan dinonaktifkan (kini jadwal "aktif" yang menempel di aset milik proses tidak dapat dinonaktifkan siapa pun, karena penulis menolak aset milik proses); (3) status kustom Admin yang mengunci transaksi tetap boleh punya jadwal yang diubah (saran arsitek: ya, sama dengan Item Anak; lihat S12 di G-217); (4) apakah menulis jadwal juga mensyaratkan `maintenance.view` (role kustom dengan `asset.manage` tanpa `maintenance.view` bisa menulis tetapi tidak melihat; saran: Policy memeriksa kedua literal; dokumen tidak menjawab) |
| G-223 | Pertanyaan pemilik: urutan `next_due_at` dan `last_maintained_at` (25 Okt 2026, 6.2a) | **TERJAWAB, KEPUTUSAN PEMILIK 25 Okt 2026:** `next_due_at` harus SETELAH `last_maintained_at` (jawaban pemilik: "setelah"); penegasan "tanggal sama diperbolehkan atau tidak" BELUM diberikan, dan tafsir **STRICT lebih besar (tanggal sama DITOLAK)** adalah penafsiran arsitek yang dapat diubah pemilik. Diterapkan di 6.2a: alasan `due_not_after_last` (422, field `next_due_at`) pada pembuatan dan perubahan, dibandingkan sebagai string `Y-m-d` terhadap `last_maintained_at` efektif (yang dikirim, atau tersimpan bila tidak dikirim); `last_maintained_at` kosong tidak diperiksa. Basis `paid` = "dari tanggal pemeliharaan terakhir": **KEPUTUSAN PEMILIK 25 Okt 2026, benar.** _(Teks pertanyaan semula dipertahankan:)_ **PERTANYAAN TERBUKA untuk pemilik.** Apakah `next_due_at` harus >= `last_maintained_at`? Dokumen tidak menjawab; 6.2a TIDAK membuat aturan itu (hanya `last_maintained_at` <= hari ini WIB). Menunggu keputusan sebelum 6.3. Pertanyaan pemilik terkait (review akhir): apakah arti basis `paid` = "dari tanggal pemeliharaan terakhir" (teks `lang/id/validation.php`) benar; dokumen sumber tidak menjawab eksplisit |
| G-224 | Utang dan catatan 6.2a (25 Okt 2026) | (a) `ChildItemEditor::definition()`: `match` pemetaan alasan kini eksplisit per alasan dengan `default => $e` (pesan/kode Tipe A tidak berubah). (b) Celah karakterisasi `DueDateCalculatorTest` cabang basis tanggal bayar akhir bulan/tahun (ada sejak 4.5a) ditutup di `DueDateCalculatorEdgeCaseTest`; mutan `NoOverflow` di cabang basis tenggat dan tanggal tetap setara (berangkat dari tanggal 1) sehingga tidak bisa merah. (c) Penawaran jadwal di wizard Catat Aset dan impor (PRD-07 ±baris 49) tidak dikerjakan: 6.2c atau ditunda. (d) _(TERJAWAB 25 Okt 2026: keputusan pemilik, kode sudah benar; lihat G-217.)_ Penyimpangan spesifikasi S12: spesifikasi menulis status kustom Admin yang mengunci "tetap ditolak", tetapi `MasterStatus::isOwnedByProcess()` (`is_system` + `mengunci_transaksi`) membiarkan status kustom dapat dipilih manual; kode mengikuti penanda, test membuktikannya. (f) **Utang review akhir 6.2a (tidak dikerjakan):** A3 `render()` di `MaintenanceScheduleException` sepola `AssetLoanException` (JSON 409 bagi permintaan JSON, toast `info`; kini semua permintaan dijawab 303 + toast error); A4 `ConcurrencyFailure::attempt()` untuk 1205/1213 (Item Anak juga belum); jalur konflik di MySQL belum terbukti: S8 menangkap `UniqueConstraintViolationException` dengan pesan SQLite dan M62 tidak memanggil `isAssetUniqueViolation()` atas pesan asli MySQL; kontrol positif S19 (role kustom yang hanya memegang `asset.manage` mendapat 302) belum ada; kasus unit `normalizeDefinition(null|'')` belum ada; indeks `ams_tenant_active_next_due_idx` belum mencakup penyaringan status aset di 6.4 (butuh join `assets` dan `master_statuses`); 6.3 WAJIB mengunci aset dulu lalu jadwal lewat kunci utama (jangan kunci rentang), "sekali saja" mengisi `next_due_at` null, dan basis `paid` = tanggal pemeliharaan terakhir dikirim ke `next()` sebagai tanggal bayar; form 6.2b menyembunyikan tombol bila prop jadwal null. (e) S24: delta query dengan/tanpa jadwal = 0 (relasi `hasOne` dimuat sama), bukan +1 seperti perkiraan; yang dikunci: delta 0 |
| G-225 | Menulis jadwal mensyaratkan dua kapabilitas (25 Okt 2026, 6.2a) | **KEPUTUSAN PEMILIK 25 Okt 2026 (saran arsitek diikuti).** `AssetPolicy::manageMaintenanceSchedule` memeriksa `asset.manage` DAN `maintenance.view`, kedua literal langsung di badan method (penjaga 6.1); `can.manage_maintenance_schedule` mengikuti. Admin, Inventaris, dan Sie Sarpras memegang keduanya di matriks seed, jadi perilaku role bawaan tidak berubah; role kustom dengan `asset.manage` tanpa `maintenance.view` mendapat 403 dan tombol tidak dirender |
| G-226 | Penonaktifan jadwal pada aset milik proses (25 Okt 2026, 6.2a) | **Turunan keputusan pemilik poin 1 (G-222); tafsir arsitek.** `MaintenanceScheduleEditor`: pada aset berstatus milik proses (`isOwnedByProcess()` dari baris terkunci; kunci aset tetap lebih dulu, urutan kunci tidak berubah) permintaan yang membawa `is_active=false` untuk jadwal yang SUDAH ada hanya menerapkan `is_active=false` (field lain di permintaan diabaikan); mengaktifkan kembali, mengubah field lain, atau jadwal belum ada tetap ditolak 422 `asset_locked` |
| G-227 | Checkpoint baru 6.2d (25 Okt 2026) | **Turunan keputusan pemilik poin 1 (G-222).** Hook penonaktifan jadwal saat aset dihibahkan TIDAK dikerjakan di 6.2a karena menyentuh penulis hibah Fase 5 (tingkat A). Menjadi **6.2d** (tingkat A; Kecil · Sedang; urutan setelah 6.2b): saat aset berstatus Dihibahkan jadwalnya dinonaktifkan di transaksi hibah yang SAMA dengan urutan kunci aset -> jadwal (kunci utama, bukan kunci rentang, M63), test MySQL urutan kunci, review `arsitek-opus` di tengah dan di akhir |
| G-228 | Tab Jadwal Pemeliharaan SCR-C15 (26 Okt 2026, 6.2b, issue #208) | **KEPUTUSAN PEMILIK 26 Okt 2026 ("semua sesuai saran, D3 pilih B").** (1) **D1:** tombol Buat/Ubah/Nonaktifkan dirender hanya bila `can.manage_maintenance_schedule` DAN `maintenance_schedule_hint !== null` (S-01); `maintenance_schedule` null berarti BELUM ADA jadwal, bukan "sembunyikan". (2) **D2:** bila `maintenance_schedule_locked_reason` terisi: panel penegas `role="note"` berisi alasan server apa adanya; Buat/Ubah `aria-disabled` + `aria-describedby` ke panel; bila jadwal ada dan aktif, "Nonaktifkan Jadwal" tetap aktif (G-226) dan mengirim definisi tersimpan + `is_active=false` + `last_maintained_at` tersimpan; teks `asset_locked` diganti ("...jadwal pemeliharaannya tidak dapat diubah. Jadwal yang masih aktif tetap dapat dinonaktifkan."). (3) **D3 (pilihan B):** penanda "Perlu Jadwal Maintenance" dari `maintenance_schedule_hint.category_needs_schedule` SAJA: warning lunak amber (FOUNDATION §5) bila hint true dan jadwal belum ada atau nonaktif; panel netral `bg-surface` bila hint true dan jadwal aktif; tanpa penanda bila hint false. BUKAN badge padat atau pil merah (K-06, FOUNDATION §4: badge padat hanya Kanal 1). (4) **D4:** saklar Aktif hanya di mode Ubah. (5) **D5:** form SELALU mengirim `last_maintained_at` (ISO atau `null`) dan `next_due_at`; `interval_value`/`interval_basis` tidak dikirim bila jenis `once` (kontrak PUT G-217). (6) **D6/D7:** klien TIDAK memvalidasi urutan tanggal dan TIDAK menghitung atau menampilkan keadaan jatuh tempo (milik 6.4); galat `asset` masuk kotak galat form; konflik (303 + toast) menutup dialog. (7) **D8/D9/D10:** grup teks `ui.maintenance_schedule.*`; `ui.asset_detail.placeholder.schedule` dihapus dan `'schedule'` keluar dari `PLACEHOLDER_TABS`; memakai ulang `form-parts.tsx` dan tipe interval Item Anak; tanpa `useIsMobileShell`; `DateField`; penjaga kirim ganda `useRef`. (8) Label basis `paid` = "Tanggal pemeliharaan terakhir", basis `due` = "Tenggat sebelumnya" |
| G-229 | Master Jenis Pekerjaan SCR-L16 (26 Okt 2026, 6.2b) | **KEPUTUSAN PEMILIK 26 Okt 2026 (sama).** (1) **D11:** entri katalog `work_types` (`master.other.manage`, jangkauan `tenant`) di URUTAN TERAKHIR setelah `main_locations`; parameter rute `{workType}`. (2) **D14:** kolom "Jml. Pemakaian" tetap tampil (0 sampai 6.3) dengan keterangan bahwa Jenis Pekerjaan dipakai sebagai pilihan saat mencatat pemeliharaan (BR-06). (3) **D15:** halaman baru memakai `titleKey` di remah roti. (4) Tanpa migrasi, tanpa kapabilitas baru (seed tetap 57 / 180), `EloquentAssetUsageProvider::sources()` tidak disentuh (`master_work_types => []` milik 6.3). (5) **K5:** jejak SCR-L16 di UI Blueprint §9: FR "--", BR "BR-06". (6) **D16:** butir G baru mulai G-228. Menutup C43 secara fisik (layar SCR-L16 ada; Blueprint diselaraskan) |
| G-230 | Catatan, utang, dan penyimpangan 6.2b (26 Okt 2026) | (a) Props baru `show.tsx` (`maintenance_schedule`, `maintenance_schedule_hint`, `maintenance_schedule_locked_reason`, `can.manage_maintenance_schedule`) opsional di tipe TypeScript (preseden `conditions?`, `grant?`), selalu dikirim server; supaya enam berkas test `show.*` lain tidak perlu diubah. (b) **P8 tidak dapat dibuktikan merah lewat mutasi:** `master_work_types => []` di `sources()` membuat hitungan pemakaian tanpa kueri, dan test 4.5c tidak membuat baris Jenis Pekerjaan; test tetap sah sebagai penjaga regresi saat 6.3 mengisi `sources()`. (c) **Migrasi desain ke FigCraft** diputuskan pemilik, tetapi alur agen dan dokumen desain TIDAK diubah di PR ini; frame SCR-L16 TIDAK dibuat (utang, lihat §6 butir 13). (d) Frame Figma SCR-C15 yang ada memakai pil merah padat untuk "Perlu Jadwal Maintenance" dan label basis lama: bertentangan dengan K-06 dan keputusan D3; kode mengikuti FOUNDATION, bukan frame (utang desain, §6 butir 13). (e) Tombol Buat/Ubah/Nonaktifkan memakai `size="sm"` + `min-h-11` seperti tab Item Anak A |
| G-231 | Sumber desain pindah ke FigCraft (26 Okt 2026, issue #212) | **KEPUTUSAN PEMILIK 26 Okt 2026.** (1) Sumber desain visual adalah `docs/design/Sistem Inventaris St. Yakobus.figcraft` (FigCraft, dibuka lewat aplikasi, `figcraft-cli`, atau MCP `figcraft-app`); file Figma lama hanya cadangan dan tidak diubah lagi. (2) Rujukan Figma di checkpoint lama (mis. frame 34:12/34:74, 36:48) tetap sebagai sejarah; nomor node tidak berlaku di FigCraft, pakai nama bingkai `SCR-xNN`. (3) Tidak ada padanan Code Connect. (4) Frame 6.2b sudah dibuat di FigCraft: SCR-L16 (halaman 3), SCR-C15 revisi, dialog Buat/Ubah Jadwal (desktop dan ponsel), dan keadaan terkunci (halaman 4). Utang desain tersisa: ikon `TriangleAlert` di warning, dialog Nonaktifkan, tab jadwal ponsel, catatan "Jml. Pemakaian" di SCR-L16. (5) Definisi `pengembang-sonnet` dan CLAUDE.md diperbarui di PR yang sama. |
| G-232 | Penulis penonaktifan jadwal saat hibah (26 Okt 2026, 6.2d, issue #216) | **KEPUTUSAN PEMILIK 26 Okt 2026 (C44 = pilihan A).** `MaintenanceScheduleEditor::deactivateForGrant(Asset $lockedAsset, User $by): bool` adalah penulisnya; `InterTenantGrantor` menerima editor di konstruktor dan hanya memanggilnya (kata "hook" di G-227 = tempat memanggil, bukan penulis). `AssetStatusChanger` tidak disentuh. Kolom "Penulis tunggal" baris 6.2d (tabel ringkasan dan tabel utama) dikoreksi. Konflik: C44 (Closed) |
| G-233 | Waktu, kapabilitas, dan idempotensi (26 Okt 2026, 6.2d) | **[IKUT G-227 / ADR-0012 Klarifikasi b]** penonaktifan di dalam `closeAtOrigin()`, sesudah `markGrantedInterTenant()` dan sebelum return, transaksi yang sama; BUKAN saat pengajuan (batal hibah hanya saat Diajukan, G-92) dan bukan saat Selesai di tujuan. **[DEFAULT arsitek, belum dikonfirmasi pemilik]** tanpa pemeriksaan kapabilitas di jalur ini (G-222 butir 1 tidak bersyarat; unggah BA dijaga `asset.grant.final.upload`); `updated_by` = pengunggah BA; idempoten (tidak ada jadwal atau sudah nonaktif = `false`, tanpa UPDATE). `PolicyCapabilityGuardTest` tak terdampak |
| G-234 | Isi dan penjaga `deactivateForGrant` (26 Okt 2026, 6.2d) | **[DEFAULT arsitek]** wajib di dalam transaksi (`DB::transactionLevel() > 0`, bila tidak `LogicException`; tidak membuka transaksi sendiri); aset dikunci ulang (`lockForUpdate`, transaksi sama); status dibaca dari baris terkunci dan harus `is_system` dengan kode `DIHIBAHKAN`, bila tidak `LogicException`; id jadwal dicari TANPA kunci lalu dikunci lewat KUNCI UTAMA (bukan `where('asset_id')->lockForUpdate()`, gap lock, M63/M65); hanya `is_active=false` dan `updated_by` ditulis, TANPA `AssetMaintenanceSchedule::unlocking()` (kolom tanggal dan interval utuh) |
| G-235 | Urutan kunci baru `closeAtOrigin` (26 Okt 2026, 6.2d) | aset (X) -> status (S) -> Buku (X, kunci utama) -> [aset ulang (X), transaksi sama] -> jadwal (X, kunci utama). Pencarian id jadwal tanpa kunci aman karena pernyataan pertama transaksi adalah kunci aset dan tidak ada bacaan tanpa kunci sebelumnya (snapshot InnoDB dibentuk pada bacaan tanpa kunci pertama). **Jangan** menambah bacaan tanpa kunci sebelum kunci aset di `closeAtOrigin`, dan jangan memanggil `closeAtOrigin` di transaksi luar yang sudah membaca. M66b membuktikan larangan pertama (bacaan tanpa kunci sebelum kunci aset; mutasi = bacaan tanpa kunci di DALAM `closeAtOrigin` sebelum kunci aset); larangan kedua mengikuti mekanisme yang sama dan tidak diuji langsung |
| G-236 | Pembatalan dan jejak (26 Okt 2026, 6.2d) | **[IKUT G-92]** tidak ada pemulihan jadwal saat hibah batal: pembatalan hanya mungkin sebelum BA final, dan penonaktifan baru terjadi pada BA final. **[DEFAULT arsitek]** tidak ada kolom jejak "dinonaktifkan karena hibah" (butuh migrasi; K6); jejaknya `updated_by` dan `updated_at` jadwal serta Buku Hibah |
| G-237 | Aset yang sudah Dihibahkan sebelum 6.2d (26 Okt 2026, 6.2d) | **DISETUJUI pemilik 26 Okt 2026 (K7).** Tidak ada pengisian mundur lewat kode atau migrasi data. Aset yang sudah Dihibahkan sebelum 6.2d dan masih berjadwal aktif dinonaktifkan manual oleh pemilik lewat tab Jadwal (G-226). Untuk memeriksa (baca-saja): jadwal `is_active = 1` yang asetnya berstatus kode `DIHIBAHKAN` (join `assets` -> `master_statuses`) |
| G-238 | Peringatan amber aset arsip (26 Okt 2026, 6.2d) | **DISETUJUI pemilik 26 Okt 2026 (K8).** Peringatan amber "Perlu Jadwal Maintenance" pada aset arsip Dihibahkan/Dihapus tidak diubah (D3/G-228); dicatat sebagai catatan, bukan pekerjaan 6.2d |
| G-239 | Aset baru di tujuan (26 Okt 2026, 6.2d) | **Turunan G-222 butir 1 ("bukan disalin").** Aset baru hasil hibah di tenant tujuan tidak membawa jadwal; dijaga test regresi S9 (`MaintenanceScheduleGrantTest`) |
| G-240 | Catatan dan utang 6.2d (26 Okt 2026) | (a) Test: S1-S11 SQLite dan M64a, M64b, M65, M66a, M66b MySQL, semuanya merah lewat mutasi lokal. (b) M64a/M64b bergantung urutan antrean kunci aset antara dua anak (pola `raceBehindRowLock`; antrean InnoDB tidak dijamin FIFO): lulus dua run, risiko flaky tidak nol. (c) CLAUDE.md butir G-225 mendapat pengecualian jalur hibah. Mutasi lokal yang dipakai (tidak di-commit): M65 = ganti pencarian id jadwal menjadi `where('asset_id')->lockForUpdate()->value('id')` (gap lock) -> hanya M65 merah; M66b = sisipkan `InterTenantTransfer::query()->whereKey($transfer->id)->exists()` di dalam `closeAtOrigin` sebelum kunci aset -> hanya M66b merah; M64a/M64b/M66b = buang panggilan `deactivateForGrant` -> merah. **Jujur soal M66a:** ia PENJAGA REGRESI G-226 (penolakan `asset_locked` datang dari `save()` pada aset milik proses), BUKAN bukti 6.2d; mutasi yang membuatnya merah: buang cabang `isOwnedByProcess` di `save()` (juga M64a ikut merah) atau buang kunci aset di `save()`; membuang panggilan `deactivateForGrant` TIDAK membuatnya merah. S10a/S10b kini memeriksa pesan persis (mutasi: ganti pesan `LogicException` -> merah). (d) Tidak adanya pemeriksaan kapabilitas di jalur hibah adalah default arsitek (G-233) |
| G-241 | Keputusan pemilik atas rencana 6.3a (26 Okt 2026, issue #220) | **KEPUTUSAN PEMILIK 26 Okt 2026 (rencana 6.3a disetujui; jawaban atas K1 sampai K9).** **K1 = A:** Jenis Pekerjaan didaftarkan di `EloquentAssetUsageProvider::sources()` sekarang; catatan pemeliharaan menahan buang Jenis Pekerjaan (BR-08, BR-09) dan menambah angka layar SCR-L16; menutup **C45** (G-46/G-73 "riwayat tidak menahan buang" lawan G-49/G-215/P4). **K2 = b:** pembaruan jadwal lewat kotak "Perbarui jadwal" yang dicentang pengguna (tidak otomatis). **K3 = B':** jadwal "sekali saja" setelah dikerjakan: `last_maintained_at` = tanggal catat, `next_due_at` = null, `is_active` = false (tidak pernah ada jadwal aktif bertenggat null). **K4 = kejar:** tenggat berikutnya dikejar sampai setelah tanggal catat. **K5:** kolom baru `maintenance_date` (menyimpang dari DD-35, yang tidak memuat tanggal kerja). **K6:** kolom jalur vendor menyusul di 6.7/6.8 (bukan sekarang). **K7 (berubah dari saran arsitek):** FOTO SEBELUM DAN SESUDAH, disk privat. **K8:** dialog Catat dibuka dari tab Detail Aset; layarnya milik 6.3b. **K9 (berubah dari saran arsitek):** tab/riwayat dapat dilihat pemegang `asset.view`. Butir lain di G-242 sampai G-246 berlabel sendiri |
| G-242 | Penulis dan aturan pencatatan (26 Okt 2026, 6.3a) | **[IKUT G-215 butir 1, G-197, G-211 dan aturan lama]** `MaintenanceRecorder::record()` adalah satu-satunya pembuat baris `asset_maintenances`; tabel hanya-tambah (`AppendOnly`, BR-20, S-04), tanpa rute ubah/hapus. Recorder TIDAK menulis tabel `assets` sama sekali (status, nilai buku, `updated_at`, foto utama utuh; BR-54, BR-19, BR-49, MRD §7: status ortogonal). Kapitalisasi biaya (BR-150, DD-35) TIDAK dikerjakan (G-197; Fase 9), dijaga `MaintenanceCapitalizationGuardTest` (merah bila tabel `asset_depreciations` muncul). **[DEFAULT arsitek, belum dikonfirmasi pemilik]** A2: aset dalam PO aktif atau sedang dipinjam TIDAK ditolak (6.5a memutuskan ulang); A14: tanpa koreksi atau pembatalan catatan; tanpa persetujuan berjenjang (BR-23); biaya opsional (`0` tersimpan `0.00`, kosong = null, pola `ChildItemRules::COST_PATTERN`); `maintenance_date` `Y-m-d`, 2000..2099, tidak melewati hari ini WIB (perbandingan string dengan `FiscalCalendar::today()`); catatan kondisi paling banyak 2000 karakter; Jenis Pekerjaan "aktif di tenant aktif" = `tenant_id` sama dengan tenant aset, `is_active`, belum dibuang (tidak memeriksa status tenant); aset berstatus milik proses (`isOwnedByProcess()`) ditolak `asset_locked` (status kustom Admin yang mengunci transaksi TIDAK milik proses, jadi boleh) |
| G-243 | Kapabilitas dan payload (26 Okt 2026, 6.3a) | **[DEFAULT arsitek, belum dikonfirmasi pemilik]** `AssetPolicy::recordMaintenance` = `maintenance.record-without-vendor` DAN `maintenance.view` (kedua literal langsung di badan method; pola G-225); tanpa kapabilitas baru (seed tetap 57 / 180). **Kompromi K9 [DEFAULT arsitek, belum dikonfirmasi pemilik; C23 tetap OPEN]:** riwayat dikirim ke pemegang `asset.view`, tetapi `cost` dan `created_by_name` hanya bila pemegang `maintenance.view` (G-211 menjaga biaya dan pelaku); selain itu kunci itu bernilai null. Kunci baris payload TEPAT: `id`, `maintenance_date`, `work_type_name` (tetap tampil walau Jenis Pekerjaan dibuang), `cost`, `condition_note`, `photo_before_url`, `photo_after_url`, `created_by_name`, `created_at`; 50 terbaru (tanggal desc, waktu catat desc). Prop Detail Aset: `maintenance_records`, `maintenance_record_locked_reason`, `maintenance_record_options` (Jenis Pekerjaan aktif, urut nama), `maintenance_record_schedule` (`next_due_at` + `is_active` atau null bila tak ada jadwal aktif), `can.record_maintenance`. Eloquent melewati pemuatan relasi bila nol catatan, jadi jumlah query tetap dibandingkan dari 1 catatan ke banyak (bukan dari 0) |
| G-244 | Rumus jadwal `applyMaintenance` dan `nextAfter` (26 Okt 2026, 6.3a) | **[IKUT G-216, G-223, G-224 f]** aturan interval hanya di `DueDateCalculator` (satu mesin). `applyMaintenance` wajib di dalam transaksi (`LogicException` bila tidak; hanya terbukti di MySQL, M73); jadwal harus ada dan aktif (`no_active_schedule`); `expected_next_due_at` harus sama dengan `next_due_at` terkunci (`schedule_changed`: 303 + toast info, JSON 409, sebelum baris catatan dibuat); tanggal catat tidak boleh lebih awal dari `last_maintained_at` tersimpan (`older_than_last`). Basis `paid`: tanggal catat = tanggal bayar; basis `due`: periode = `next_due_at` tersimpan, jangkar tidak berubah dan tidak dirantai dari tanggal yang dijepit. `nextAfter()` mengejar periode demi periode sampai STRICT setelah tanggal catat (invarian `next_due_at > last_maintained_at`); batas `MAX_CATCH_UP_STEPS` = 40000 (> jumlah hari 2000..2099, jadi tak terjangkau data sah) dan hasil di luar 2000..2099 melempar `IntervalDefinitionException::dateUnreachable()`, dipetakan ke `schedule_unreachable`. Hanya `last_maintained_at`, `next_due_at`, `is_active`, `updated_by` yang berubah, di dalam `AssetMaintenanceSchedule::unlocking()`; interval, basis, jangkar utuh. Tanpa centang jadwal tidak disentuh sama sekali |
| G-245 | Urutan kunci pencatat (26 Okt 2026, 6.3a) | **[DEFAULT arsitek; tingkat A]** satu transaksi tanpa retry: (1) aset `lockForUpdate` sebagai PERNYATAAN PERTAMA transaksi; (2) status dari baris aset terkunci itu (tanpa kunci bersama); (3) Jenis Pekerjaan dengan `sharedLock`; (4) bila dicentang, `applyMaintenance`: aset dikunci ulang (transaksi sama), id jadwal dicari TANPA kunci lalu dikunci lewat KUNCI UTAMA; (5) INSERT catatan. **Larangan:** jangan ada bacaan tanpa kunci sebelum kunci aset (snapshot InnoDB terbentuk pada bacaan tanpa kunci pertama, pelajaran M66b/G-235), jangan memakai `where('asset_id')->lockForUpdate()` (gap lock di `ams_asset_unique`, M63/M65), dan jangan memanggil `record()` di dalam transaksi luar yang sudah membaca. Foto disimpan SEBELUM transaksi dan dibuang bila transaksi gagal; kegagalan tulis (`storeAs` false) melempar pengecualian alih-alih jalur kosong, dan foto yang sudah tersimpan dibuang |
| G-246 | Disk dan penyajian foto (26 Okt 2026, 6.3a) | **KEPUTUSAN PEMILIK 26 Okt 2026 (jawaban "2" dari sesi utama atas pertanyaan Google Drive; "2" di sini HANYA berarti: foto tetap di disk Laravel dan NAMA DISK dibaca dari konfigurasi -- BUKAN memilih opsi (2) "disk server + cadangan terjadwal" di §6 butir (a), dan BUKAN keputusan penyimpanan eksternal, yang tetap BELUM DIPUTUSKAN):** foto TETAP privat, nama disk TIDAK di-hardcode: `config('inventory.maintenance_photo_disk')` (env `MAINTENANCE_PHOTO_DISK`, bawaan `local`) dibaca HANYA di `MaintenancePhotoFiles::disk()`, sehingga penyimpanan eksternal kelak cukup mengganti konfigurasi; tanpa dependensi atau adapter baru. Jalur `maintenances/{tenant_id}/{asset_id}/{uuid}-{before\|after}.{ext}`. Berkas dilayani controller (grup rute `asset.view`; `scopeBindings`; cek jalur `belongsToAsset` sebagai lapis kedua), tidak pernah URL publik; payload hanya berisi tautan relatif ke controller, bukan jalur berkas. **[DEFAULT arsitek, belum dikonfirmasi pemilik]** batas ukuran 5 MB (`MAINTENANCE_PHOTO_MAX_KB` = 5120), ekstensi jpg/jpeg/png/webp; pesan batas memakai KB bila batas di bawah 1 MB |
| G-247 | Bukti test 6.3a, dengan batasnya (26 Okt 2026) | Hasil: SQLite penuh 2383 test / 2269 lulus / 15476 assertion / 114 skip; baseline Tipe A 427 test / 1615 assertion SEBELUM dan SESUDAH (perintah sama); grup `mysql` 113 lulus; M67/M68/M70/M71 dan seluruh test baru lulus empat run hijau berturut-turut (tiga run file test baru + satu run grup mysql penuh). Test inti dibuktikan merah lewat mutasi lokal (tidak di-commit; daftar mutasi ada di laporan tahap 1 dan 2 issue #220). TIDAK dimutasi: M67b, fungsi MySQL M69, test pabrik/model sederhana, dan test payload "tanpa catatan"; penjaga kapitalisasi dibuktikan merah lewat migrasi sementara yang membuat `asset_depreciations`. **Batas yang jujur:** (a) **M69:** bukti merahnya adalah PENJAGA STATIS `MaintenanceLockPatternGuardTest` (memindai `app/Support/Maintenance`, komentar dibuang lewat `token_get_all`; hanya mengenai satu pernyataan sampai `;`, rantai yang dipecah ke variabel lolos); fungsi MySQL-nya hanyalah UJI ASAP tanpa klaim bukti merah. (b) **M67:** bukti utama berjalan TANPA centang (mutasi: recorder membaca aset tanpa kunci -> merah); varian dengan centang (M67b) BUKAN bukti kunci karena penjaga status di `applyMaintenance` juga menolak. (c) **M70:** mutasi harus dua bagian (bacaan tanpa kunci DI DALAM transaksi recorder sebelum kunci aset, sama untuk M71; di luar transaksi bukan mutasi yang sah, DAN jadwal dibaca tanpa `lockForUpdate` di `applyMaintenance`); satu bagian saja tidak merahkan karena `lockForUpdate` adalah bacaan terkini. (d) **R21 (foto):** dua lapis pengaman yang berlebih; `scopeBindings` dan cek jalur masing-masing dibuktikan merah lewat data rekaan yang hanya lolos bila lapis itu dicabut. (e) **R2 (biaya):** tiga lapis (request, recorder, HTTP); bukti merah per lapis. (f) M67/M68/M70/M71 bergantung pada antrean kunci antar-proses (tidak dijamin FIFO): empat run hijau belum menjamin stabil. (g) Penjaga `transactionLevel` di `applyMaintenance` tidak dapat diuji di SQLite (RefreshDatabase membungkus transaksi): hanya M73. (h) M74 (opsional): Jenis Pekerjaan dinonaktifkan selagi pencatat menunggu kunci bersama |
| G-248 | Catatan dan utang 6.3a (26 Okt 2026) | (a) `LocationFactory` memakai `unique()->numerify('#0')` (10 kode per proses uji): test yang membuat banyak aset memakai ulang satu aset. (b) Helper Wayfinder dan seluruh frontend TIDAK dikerjakan (6.3b). (c) Utang dan risiko tercatat di §6 baris "Utang dari 6.3a". (d) PRD-07 (klarifikasi BR-51) dan PRD-08 (tanda G-197 pada BR-150) diberi catatan amandemen pendek; `database-schema.md` §5.2 dan CLAUDE.md diselaraskan |

**Konflik dokumen baru (semua Closed 24 Oktober 2026, rinci di `docs/CONTEXT_VALIDATION_CONFLICTS.md`):** C38 wewenang Batal PO (G-200); C39 token per sesi kerja, bukan per PO (PRD-10 ±baris 55 diperbaiki); C40 fase Portal Vendor (Fase 6, G-201); C41 skema pembayaran lawan SCR-G13 (G-196).

**Pertanyaan terbuka untuk pemilik** (dokumen dan keputusan di atas TIDAK menjawab; tidak diisi sendiri; tidak satu pun memblokir 6.1 sampai 6.4):

| Pertanyaan | Usulan | Sebelum checkpoint |
| --- | --- | --- |
| Kelebihan bayar: boleh mencatat pembayaran melebihi total PO? Dan satu atau banyak invoice per PO? (G-196) | Saran arsitek diminta dari `arsitek-opus` di rencana 6.11; belum tertulis di dokumen mana pun. Konfirmasi Bendahara ditunggu | 6.11 (tidak memblokir sebelum itu) |
| Apakah **SPK baru diwajibkan** untuk sesi lanjutan? (G-213) | Belum ada usulan; default G-213 hanya membolehkan SPK yang sama | 6.7 |
| Masa berlaku `token_expires_at` di luar aturan 60 hari (G-199) | Belum ada usulan | 6.7-dok |
| Nasib kolom `last_activity_at` pada `work_sessions` (tertulis di skema §5.2; bukan lagi dasar penutupan menurut G-199) | Belum ada usulan; putuskan di ADR-0013 | 6.7-dok |
| "Satu penawaran final" PRD-07 ±baris 56: berkas atau teks? Skema tidak punya kolomnya | Belum ada usulan | 6.5a |
| Penggantian berkas scan yang salah unggah (PO ber-TTD, Draft Konfirmasi) | Belum ada usulan | 6.6 |
| Status mana yang boleh diusulkan vendor | Usul arsitek: status pilihan manual, bukan status milik proses (`mengunci_transaksi`) | 6.9 |
| Penawaran jadwal di wizard Catat Aset dan impor (PRD-07 ±baris 49; fase tidak disebut) | Belum ada usulan; fase pengerjaannya belum ditetapkan. 6.2a TIDAK mengerjakannya (G-224); usul checkpoint 6.2c atau ditunda | 6.2c atau ditunda |

_(Sudah DIJAWAB dan tidak lagi terbuka: definisi rinci "PO aktif" (G-192); ambang peringatan menjelang batas sesi, H-7 (G-199); wewenang Batal PO (G-200, C38); nasib sesi saat PO dibatalkan (G-200).)_

**Current next action: checkpoint 6.0 (penetapan keputusan; issue #200, dimerge PR #201, 592c940) dan 6.1 (penjaga statis kapabilitas Policy; issue #202, branch `test/202-penjaga-kapabilitas-policy`, 25 Oktober 2026, G-214) dan 6.2a (Jadwal Pemeliharaan Aset: backend dan mesin interval bersama; issue #204, dimerge PR #205, dc373e7, G-215 sampai G-224) dan 6.2b (Master Jenis Pekerjaan SCR-L16 dan tab Jadwal Pemeliharaan SCR-C15; issue #208, dimerge PR #209, d431e3a, 26 Oktober 2026, G-228 sampai G-230; disusul PR #211, 6105a1f, perbaikan tata letak dialog, dan PR #213, 8eb49b8, FigCraft menjadi sumber desain, G-231) dan 6.2d (penonaktifan jadwal saat hibah; issue #216, 26 Oktober 2026, G-232 sampai G-240, C44 Closed; dimerge PR #217, 18bf7c9) dan 6.3a (pemeliharaan internal: backend; issue #220, 26 Oktober 2026, tingkat A, G-241 sampai G-248, C45 Closed; menunggu merge, hash merge diisi PR dokumen berikutnya) SELESAI. Berikutnya: 6.3b (pemeliharaan internal: layar), lalu 6.4. Pertanyaan pemilik 6.2a G-222 dan G-223 sudah dijawab pemilik 25 Okt 2026 (G-225 sampai G-227). 6.5a TIDAK dimulai sebelum rencana teknisnya (katalog test tingkat A, sepola G-69/G-70) ditulis `arsitek-opus` dan disetujui. ADR-0013 ditulis di 6.7-dok.**

---

# 21. Definition of Done untuk Setiap Sub-Pengembangan

Sebuah sub-pengembangan hanya dianggap selesai jika, sesuai relevansinya:

- requirement terkait telah dibaca
- konflik requirement sudah ditutup atau dicatat
- schema/migration tervalidasi
- authorization server-side diterapkan
- tenant isolation diterapkan
- UI responsive sesuai Design Foundation
- error/loading/empty state tersedia
- automated tests tersedia
- tests benar-benar dijalankan
- production build tetap berhasil
- lint/typecheck tetap hijau
- requirement traceability diperbarui
- Git commit jelas dan scoped

---

# 22. Change Control

Jika implementasi menemukan konflik dengan ADR/PRD/UI Blueprint:

```text
STOP
↓
Report exact conflict
↓
Do not silently invent rule
↓
Resolve / add ADR or PRD clarification
↓
Continue implementation
```

Keputusan yang sudah berstatus Accepted/Frozen tidak dibuka ulang hanya karena implementasi menjadi lebih mudah dengan pendekatan lain.

---

# 23. Roadmap Progress Convention

Status yang digunakan:

- `[ ]` Not Started
- `[~]` In Progress
- `[x]` Complete
- `[!]` Blocked
- `[-]` Deferred

Status milestone saat ini — **21 Oktober 2026**:

```text
[x] M0 / Governance baseline — TERTUTUP PENUH (Gate Fase 0)
[x] M1 / Platform Ready      — TERTUTUP 9 September 2026 (Gate Fase 1)
[x] M2 / Secure Shell Ready  — TERTUTUP 24 September 2026 (Gate Fase 2, checkpoint 2.14)
[x] M3 / Asset Registry Ready — TERTUTUP 8 Oktober 2026 (Gate Fase 4, checkpoint 4.8; Fase 3 tertutup 25 September 2026)
[x] M4 / Asset Operations Ready — TERTUTUP 21 Oktober 2026 (Gate Fase 5, checkpoint 5.9, issue #190; checkpoint 5.0 sampai 5.8c selesai 9-15 Oktober 2026; uji asap peramban pemilik lulus 21 Oktober 2026; rencana di §20C, sign-off di §10)
[ ] M5 / Maintenance Ready
[ ] M6 / Control Ready
[ ] M7 / Management Ready
[ ] M8 / Production Ready
```

Checkpoint 2.8 ditutup 23 September 2026 — SCR-A04 Profil & SCR-A05 Ubah Kata
Sandi. RequirePassword dicopot dari rute ganti sandi (keputusan user), perubahan nama/email
tercatat ke `user_identity_events` (append-only, pola sama dengan `user_tenant_role_events`),
dan `PasswordPolicy` jadi satu sumber kebijakan sandi supaya validasi server dan syarat yang
ditampilkan di UI tidak bisa berbeda (mock Figma sebelumnya menampilkan teks statis yang
tidak sesuai kebijakan produksi). SCR-A06/A07 (403/404) juga selesai di checkpoint ini:
halaman kustom lewat `bootstrap/app.php` + `ErrorPageContext`, indikator tenant hanya
tampil bila `TenantContext` benar-benar terisi lewat middleware `ResolveTenantContext`.

Checkpoint 2.9 ditutup 23 September 2026 — `MenuBuilder` (ADR-0003, lahir di
2.9 bukan 2.4 per Klarifikasi 9 September 2026) menyaring 13 grup menu UI Blueprint §3
lewat dua syarat sekaligus: kapabilitas lihat modul (`AbilityResolver`) DAN rute
targetnya sudah terdaftar (`Route::has()`, N-06 — menu tidak merender simpul yang
layarnya belum dibangun walau role berwenang). Desktop shell (bilah atas + menu
samping) dan mobile shell (header + navigasi bawah 5 slot + drawer "Menu Lainnya")
dibangun dari Figma frame 34:12/34:74 (halaman 2), bukan cuma teks Blueprint —
ketahuan dari situ header mobile Figma tidak punya slot profil sama sekali, jadi
Profil/Ubah Kata Sandi/Keluar dipindah ke drawer, bukan ikut di header seperti
percobaan pertama. Pencarian global dan lonceng notifikasi disembunyikan seluruhnya
(bukan tampil nonaktif) karena target keduanya (Grup C/N) belum boleh dikerjakan di
fase ini. Sisa layout starter-kit yang tidak lagi dipakai dibuang sekalian.

Checkpoint 2.10 ditutup 23 September 2026 -- kontrak `DashboardDataProvider`
(ADR-0004) 19 method, satu per blok isi dashboard (FR-18 + tujuh blok tambahan
`DASHBOARD_BLOCK_MAPPING.md`), bukan satu DTO besar, supaya 2.11 bisa memuat
tiap blok lewat Inertia deferred prop sendiri-sendiri. `FixtureDashboardProvider`
baca `database/fixtures/dashboard/{SY,JP,AG}.php` -- angka dibuat beda sengaja
per tenant sejak awal supaya test isolasi bermakna sebelum Group C berdiri.
Resolver di `AppServiceProvider` fail closed: `DASHBOARD_DATA_SOURCE` kosong,
tidak dikenal, atau `domain` yang implementasinya belum ada sama-sama throw,
tidak ada fallback diam-diam ke fixture. Flag `dashboard.usingFixtureData`
dikirim lewat `HandleInertiaRequests` untuk banner "data pengembangan" yang
dibangun 2.11. `TaskProvider` ditunda ke 2.12 (keputusan user -- ROADMAP §20
mengatasi ADR-0004 yang aslinya menyatukan Dashboard+Task provider). Test
guard produksi->domain ditulis tapi di-skip berdokumen (pola sama N-02),
karena domain provider memang belum ada sampai Group C.

Checkpoint 2.11 ditutup 24 September 2026 -- SCR-B01 lewat `DashboardComposer` (bukan controller gemuk): tiga-plus bentuk Level 1 per peran (queue/value/notifications/single_row/empty). Level 2/3 dikirim `Inertia::defer()` satu grup per kunci blok, bukan satu grup default bersama seperti draf awal -- grup bersama membuat blok cepat menunggu blok lambat, kebalikan ST-P1. Link "lihat semua" tiap blok graceful-degrade ke `null` lewat `Route::has()` sampai layarnya benar-benar terdaftar (N-06), bukan 404. Flag `dashboard.usingFixtureData` dari 2.10 direkomputasi di kontroler sendiri karena prop Inertia merge dangkal di level teratas -- tanpa itu, prop halaman `dashboard` menimpa kosong prop bersama dari `HandleInertiaRequests`. Romo sengaja tidak dapat link "lihat semua" (satu antrian, cap 3, bukan daftar panjang).

Checkpoint 2.12 ditutup 24 September 2026 -- SCR-B02 Tugas Saya lewat `TaskComposer` (bukan controller gemuk, mengikuti pola `DashboardComposer` 2.11): `TaskProvider`/`FixtureTaskProvider` 5 method, fixture `database/fixtures/tasks/{SY,JP,AG}.php`, resolver fail closed `TASK_DATA_SOURCE`. Kategori per peran (`ROLE_CATEGORIES`) statis di kode, bukan kapabilitas per item (modul terkait belum ada) -- keputusan user checkpoint ini. Berbeda dari Dashboard: daftar item di sini penuh, tidak dipotong 3, karena Tugas Saya sendiri adalah layar daftar lengkap. Rute `tasks.index` digerbangi `can:task.view` sehingga Bendahara/Sekretariat/Romo benar-benar ditolak 403 (AC-09/N-01), bukan cuma hilang dari menu -- dan `MenuBuilder`/`MobileBottomNav` sudah benar sejak sebelumnya, tanpa perubahan kode.

Checkpoint 2.13 ditutup 24 September 2026 -- bukan modul baru, audit test lintas komponen Group A+B (checkpoint 2.1-2.12). Sembilan dari sepuluh butir §7 2.11 sudah tertutup test isolasi tiap checkpoint (role sintetis `BuildsTenantRoles`); dua kesenjangan sungguhan ditutup di sini: `tests/Feature/Integration/GroupABIntegrationTest.php` menempuh satu alur HTTP nyata (login sungguhan, bukan `actingAs()`) memakai matriks kewenangan yang benar-benar di-seed (`RolePermissionSeeder`) -- login -> SCR-A02 -> dashboard -> Tugas Saya -> tenant switch ke tenant lain -> isolasi data terbukti beda, dan bendahara yang tidak pegang `task.view` terbukti hilang dari menu SEKALIGUS ditolak 403 langsung di url, bukan cuma salah satu. Kesenjangan kedua: `desktop-sidebar.test.tsx`/`mobile-bottom-nav.test.tsx` -- App Shell (2.9) belum punya satu test frontend pun sampai titik ini.

Checkpoint 2.14 ditutup 24 September 2026 -- Gate Fase 2, audit sign-off (bukan kode baru). Keenam butir §7 "Gate Fase 2" dikutip ke test/commit sungguhan (lihat blok kutipan di bawah tabel §7), dan rantai pemeriksaan penuh (`pint`/`phpstan`/`php artisan test`/`npm run test`/`npm run build`/`npm run check`) dijalankan ulang di `main` gabungan -- seluruhnya hijau. **Fase 2 (Group A+B) resmi selesai.**

Berikutnya: Fase 3 -- Master Data Foundation. Checkpoint kerja Fase 3 dipecah 24 September 2026 bersama pemilik proyek -- lihat §20A.

Checkpoint 3.0 ditutup 24 September 2026 -- persiapan Fase 3, tanpa kode aplikasi. `migrate:fresh --seed` terhadap MySQL sungguhan di Windows menghasilkan 3 tenant / 7 role / 57 permission / 180 `role_permissions`, sama dengan angka di CLAUDE.md; utang periksa Fase 2 lunas. Tiga keputusan dicatat ke dokumen asalnya sebelum ada kode yang bergantung padanya: K-4 (kata sandi sementara) ke PRD-10 baris 8 dan UI Blueprint SCR-M02, K-3 (`master_work_types` tanpa layar) sebagai konflik tertutup C14, dan K-8 (`shared_master_audit_logs`) sebagai keputusan D-05 di `database-schema.md` §9. Migration untuk kolom penanda wajib-ganti kata sandi baru ditulis di 3.8.

Checkpoint 3.1 ditutup 24 September 2026 -- pola dasar seluruh master, belum ada master konkret. Trait `IsMasterData` + interface `MasterRecord` memberi soft delete dua lapis (nonaktif dan dibuang, BR-08); buang baris yang masih dipakai dan hapus permanen ditolak di event model, bukan di controller, supaya jalur hapus mana pun tertahan (BR-09). Master bersama memakai `RecordsSharedMasterWrites`: setiap penulisan oleh pengguna mengisi `shared_master_audit_logs` (pelaku, tenant asal, waktu, tabel, id baris, jenis tindakan -- K-8 ditambah dua kolom atas keputusan pemilik proyek); penulisan tanpa pengguna (seeder) tidak dicatat, dan penulisan tanpa tenant aktif ditolak. Angka pemakaian aset lewat `AssetUsageProvider` satu kontrak umum per master + kunci alami (K-3 pilihan A), fixture per tenant di `database/fixtures/asset-usage/`, `ASSET_USAGE_DATA_SOURCE` fail closed (K-2, pola ADR-0004); master yang belum terdaftar di fixture melempar, bukan dibaca nol. Hapus massal membuang baris yang bebas dan melaporkan yang tertahan (keputusan pemilik proyek). Tabel master baku dibangun di atas `Table` shadcn + TanStack Table v9 sesuai FOUNDATION.md (keputusan pemilik proyek; paket baru `@tanstack/react-table`). Navigasi: anak menu Master Data di menu samping desktop dari `MasterDataCatalog` + halaman pintu masuk `master-data.index` (tujuan klik grup dan satu-satunya jalan dari drawer ponsel) -- keputusan pemilik proyek, dicatat di UI Blueprint §3 dan Figma halaman 2-3. Grup tersembunyi dan halaman pintu masuk 404 sampai layar master pertama lahir di 3.2. Test: 175 (172 lolos, 3 skip berdokumen), vitest 17.

Checkpoint 3.2 ditutup 24 September 2026 -- SCR-L06 Satuan Hitung, SCR-L07 Status Aset, SCR-L13 Kata Kunci Barang Habis Pakai di atas pola 3.1; SCR-L12 Referensi Kelompok Pajak pindah ke 3.3 (3.2-A1). `HasStableCode` memberi kode tetap dari nama saat dibuat (3.2-C1) sehingga nama boleh diubah (BR-09) tanpa memutus rujukan -- status awal aset dicari lewat `MasterStatus::INITIAL_CODE`. Delapan status bawaan di-seed persis matriks PRD-02 (test mengunci angkanya); penanda dan keadaan aktif status bawaan dikunci di model dan ditolak di validasi (3.2-D1), dan status bawaan dianggap "dipakai alur sistem" sehingga tidak pernah dibuang. Kata kunci jadi tabel bersama `master_consumable_keywords`, disimpan huruf kecil (3.2-B1). Seed satuan (Unit, Buah, Set, Pasang, Lembar, Meter) dan kata kunci adalah usulan yang perlu konfirmasi lapangan (K-7). Tinjauan pemilik proyek menghasilkan pola UI yang kini berlaku untuk semua tabel master: jalan ubah = isi kolom pertama bergaris bawah tipis + ikon pensil yang selalu tampil (pilihan F, bukan kolom tombol), bar aksi massal memakai token tema tanpa garis atas dengan tombol utama biasa, penunjuk tangan + sorotan hover global untuk semua yang bisa diklik, dan tombol utama tema gelap memakai accent-600 + teks terang (±4,2:1) -- seluruhnya dicatat di FOUNDATION.md. **Utang tercatat untuk Grup D:** tombol Scan navigasi bawah memakai `bg-accent`, yang di proyek ini berarti abu muda permukaan hover shadcn, bukan merah merek; ikon terangnya nyaris tak terlihat. Belum tampil karena rute `scan.index` belum ada -- perbaiki saat layar Scan dibangun. Test: 194 (191 lolos, 3 skip berdokumen), vitest 19.

Checkpoint 3.3a ditutup 24 September 2026 -- SCR-L01 pohon Master Kategori (dua level pertama), SCR-L02 form Kategori Induk, SCR-L03 form Sub-kategori, dan SCR-L12 Referensi Kelompok Pajak. Satu tabel bersama `master_categories` melayani kedua level; kolom yang diwariskan boleh kosong di Sub-kategori dan dibaca lewat satu-satunya aturan pewarisan `MasterCategory::effectiveValues()` (BR-174). Kode Kategori Induk tiga digit kelipatan sepuluh 010-990 (3.3-A1), unik termasuk kode yang sudah dibuang, dan terkunci begitu terpakai aset (BR-03) -- ditolak di validasi dan di event model. Kategori Induk yang masih punya Sub-kategori dan satuan yang masih dipilih kategori tidak dapat dibuang (BR-09). Kelompok Pajak I-IV jadi enum `App\Enums\TaxGroup` (3.2-A1, 3.3a-G); Penanda Review Kelompok Pajak per kategori tampil baca saja bagi selain Admin di SCR-L12 dan dicentang Admin di sana atau di form (AC-06, D-10). Seed 14 Kategori Induk / 25 Sub-kategori dengan umur ekonomis dan Kelompok Pajak PRD-08, Komputer & Peripheral Kelompok I; satuan Unit dan saklar mati adalah usulan yang perlu konfirmasi lapangan (3.3-E, K-7). Fixture pemakaian aset memakai kunci `{kode induk}/{nama Sub-kategori}`; mengganti nama Sub-kategori membuat angka fixture-nya terbaca nol sampai Fase 4 -- tabel aset sungguhan memakai `master_category_id`, jadi ini hanya keterbatasan data contoh. Figma halaman 3 dirapikan sebelum kode (K-1): L01 dibangun ulang sebagai pohon tanpa tanda urut, L03 dibangun ulang dengan panel nilai yang berlaku dan Penanda Review, L12 dipisah jadi tabel kelompok + tinjauan per kategori. Test: 207 (204 lolos, 3 skip berdokumen), vitest 19.

Checkpoint 3.3b ditutup 24 September 2026 -- SCR-L04 Jenis Barang, SCR-L05 Custom Field per Kategori, dan simpul Jenis Barang di pohon SCR-L01. `master_items` milik satu tenant (`BelongsToTenant`) dan hanya menempel pada Sub-kategori; tidak dapat pindah Sub-kategori (ditolak di model). Nama persis sama (huruf besar/kecil dan spasi diabaikan) di Sub-kategori yang sama ditolak; nama mirip (sama setelah dibersihkan, atau selisih huruf kecil) dan kata kunci habis pakai (BR-178) hanya memunculkan peringatan lunak di form -- pengiriman pertama tidak menyimpan, tombol berubah jadi "Tetap simpan", dan mengubah nama membatalkan konfirmasi (3.3b-B). Admin dan Inventaris boleh menambah dan mengganti nama lewat `master.item-type.create`; menonaktifkan dan menghapus Admin saja (3.3b-A); matriks tetap 57 / 180. `category_custom_fields` bersama seluruh tenant, lima tipe data (`App\Enums\CustomFieldType`), definisi Induk dan Sub-kategori digabung lewat `MasterCategory::effectiveCustomFields()` (Sub menimpa Induk yang bernama sama di posisi yang sama, 3.3-C1); field yang sudah dipakai aset tidak dapat dibuang dan tipenya terkunci (3.3b-C). Sub-kategori yang masih punya Jenis Barang (tenant mana pun) atau Custom Field tidak dapat dibuang (BR-09). Seed: contoh Custom Field PRD-01 sebagai usulan yang perlu konfirmasi lapangan (3.3b-D, K-7), Jenis Barang kosong (K-7). **Temuan infrastruktur:** binding model rute berjalan sebelum `ResolveTenantContext`, sehingga model bertenant di parameter rute melempar galat konteks; `bootstrap/app.php` kini mendahulukan `EnsureAccountIsActive` dan `ResolveTenantContext` dari `SubstituteBindings`, dan Jenis Barang milik tenant lain menghasilkan 404. Figma halaman 3 dirapikan sebelum kode (K-1): L04 (ubah + peringatan lunak), L05 (pratinjau form aset, keadaan kosong, dialog field), L01 (simpul Jenis Barang, "+ Jenis Barang", "Custom Field"). Test: 244 (241 lolos, 3 skip berdokumen), vitest 19.

Checkpoint 3.3c ditutup 24 September 2026 -- ramp peringatan (amber) ditambahkan ke fondasi desain atas keputusan pemilik proyek. Temuan: `WarningBanner` memakai `bg-accent-100 text-accent-800`, pasangan yang sama dengan kotak Error, sehingga warning tampil seperti error (S-03). Ramp `--color-warning-100..900` diturunkan dari ramp aksen pada lightness OKLCH yang sama dengan hue 78; tema terang memakai latar 200, teks 800, garis 600, tema gelap latar 900, teks 200, garis 500 (kontras 8,25:1, 11,53:1, 3,89:1, 5,63:1). `WarningBanner` dan kotak peringatan lunak dialog Jenis Barang memakai ramp itu dengan ikon `TriangleAlert` dan garis tebal atas-bawah. FOUNDATION.md dan CLAUDE.md diperbarui (empat ramp), Figma diberi variabel `warning/*` dan SCR-B01 serta SCR-L04 disesuaikan sebelum kode (K-1). Peringatan kecil di panel pindah tenant (SCR-A03) sengaja tidak diubah karena berupa catatan abu-abu, bukan kotak peringatan. Tanpa perubahan PHP; vitest 19.

Checkpoint 2.7 ditutup 23 September 2026 — SCR-A03 dari Figma frame 36:48, panel
switch tenant lewat AlertDialog dengan teks peringatan N-02, memakai ulang endpoint
`tenant.selection.store` dari 2.6 tanpa route baru. Trigger dipasang sementara di
header sidebar sampai Application Shell (2.9) berdiri.

Checkpoint 2.6 ditutup 23 September 2026 —
SCR-A02 selalu tampil setelah login termasuk bagi pengguna satu tenant, tanpa auto-select
(UI Blueprint v2.0 G-1/U-04), validasi `tenant_id` server-side (BR-167), dan `dashboard`
kini dijaga middleware `tenant` sebagai jaring pengaman.

Checkpoint 2.5 ditutup 10 September 2026 —
akun nonaktif ditolak di lapis autentikasi dengan pesan eksplisit, `EnsureAccountIsActive`
memutus sesi yang akunnya dimatikan di tengah jalan, regenerasi dan invalidasi sesi terbukti
lewat test, dan bahasa antarmuka pindah ke berkas `lang/id/` (ADR-0010). Rate limiting tetap
lima per menit per email + IP.

Checkpoint 2.4 ditutup 9 September 2026 — `AbilityResolver` dengan memoisasi satu request,
penyambungan ke Gate lewat `Gate::after`, `TenantRoleAssignment` sebagai satu-satunya penulis
`user_tenant_roles` dan `user_tenant_role_events`, serta test isolasi §8 no. 3, 4, dan 5
hijau. `MenuBuilder` dipindah ke 2.9.

---

# 24. Current Project Position

```text
Documentation / ADR / PRD          ✓  ADR-0001..0012, PRD 00-13
          ↓
Context Validation                 ✓  C1-C41 tercatat (C37 Closed 12 Oktober 2026; C38 sampai C41 Closed 24 Oktober 2026, checkpoint 6.0); OPEN: C19 (arah pilihan A diputuskan pemilik 19 Oktober 2026, tindak lanjut terjadwal, tetap OPEN formal), C21, C22, C23, C24, C25 (C18 Closed sementara; C27 Closed 8 Oktober 2026; C28, C29 tercatat dengan tafsir pemilik; C30 Closed 12 Oktober 2026, ADR-0012; C31, C32, C34, C36 Closed 12 Oktober 2026; C33, C35 Closed 12 Oktober 2026)
          ↓
Environment Validation             ✓  PHP 8.3, MySQL 8.4, Node
          ↓
Git Documentation Baseline         ✓  48fef71
          ↓
Framework Scaffold                 ✓  1cf03e7
          ↓
Database Schema Design             ✓  ce91f03 + ADR-0007
          ↓
Design Foundation Recovery         ✓  FOUNDATION.md + _source/
          ↓
Design Foundation di app.css       ✓  6b47eb6
          ↓
Gate Fase 1 / M1 Platform Ready    ✓  9 September 2026
          ↓
Infrastructure Schema (2.2)        ✓  9 September 2026
  7 tabel · database-schema.md §6 · ADR-0007
          ↓
TenantContext (2.3)                ✓  9 September 2026
  global scope · test isolasi §8 no. 1
          ↓
RBAC (2.4)                         ✓  9 September 2026
  AbilityResolver · Gate::after · test isolasi §8 no. 3, 4, 5
          ↓
Authentication (2.5)               ✓  10 September 2026
  akun nonaktif · session hardening · bahasa Indonesia (ADR-0008, ADR-0010)
          ↓
Tenant Selection (2.6)              ✓  23 September 2026
  SCR-A02 · tanpa auto-select (UI Blueprint v2.0 G-1/U-04)
          ↓
Tenant Switcher (2.7)                ✓  23 September 2026
  SCR-A03 · AlertDialog · reuse tenant.selection.store
          ↓
Profile / Password / Error Pages (2.8) ✓  23 September 2026
  SCR-A04/A05/A06/A07 · PasswordPolicy · user_identity_events · ST-P8
          ↓
Application Shell (2.9)              ✓  23 September 2026
  MenuBuilder (N-06) · desktop+mobile shell dari Figma 34:12/34:74
          ↓
Dashboard Provider (2.10)            ✓  23 September 2026
  19 method (ADR-0004) · fixture SY/JP/AG · TaskProvider ditunda ke 2.12
          ↓
Dashboard UI (2.11)                  ✓  24 September 2026
  SCR-B01 · 7/7 role · grup deferred per blok (ST-P1) · Route::has() graceful-degrade
          ↓
Tugas Saya (2.12)                    ✓  24 September 2026
  SCR-B02 · TaskComposer role→kategori statis · can:task.view (AC-09/N-01)
          ↓
Group A+B Integration Test (2.13)    ✓  24 September 2026
  GroupABIntegrationTest (login sungguhan + matriks seeded) · smoke test App Shell
          ↓
Phase Gate (2.14)                    ✓  24 September 2026
  6/6 butir Gate Fase 2 terkutip ke bukti · rantai pemeriksaan hijau di main
          ↓
=== FASE 2 SELESAI ===
          ↓
Fase 3 — Master Data Foundation ✓  25 September 2026
  11 checkpoint (3.0-3.10) selesai dan ditutup 25 September 2026 -- lihat §20A
  Persiapan (3.0)                      ✓  24 September 2026
  Pola Dasar Master (3.1)              ✓  24 September 2026
  Master Bersama Sederhana (3.2)       ✓  24 September 2026
  Checkpoint 3.3-3.10 (lihat §20A)     ✓  25 September 2026
          ↓
=== FASE 3 SELESAI ===
          ↓
Fase 4 — Asset Core & Acquisition ✓  8 Oktober 2026
  checkpoint kerja dipecah 25 September 2026 -- lihat §20B
  Fondasi Aset & Penomoran (4.1)       ✓  PR #106
  Wizard, Invoice & Gemini, Stiker QR (4.2a-c) ✓  PR #110, #112, #114
  Input Massal & Impor Excel (4.3a-b)  ✓  PR #116, #118
  Riwayat Status, Daftar, Detail (4.4a) ✓  PR #124, #126
  Edit Aset & pelunasan utang UI (4.4b) ✓  1 Oktober 2026, PR #128
  Item Anak Tipe A (4.5a)              ✓  3 Oktober 2026, issue #133, PR #135, #136
  Item Anak Tipe B (4.5b)              ✓  3 Oktober 2026, issue #138
  Pemakaian master sungguhan (4.5c)    ✓  7 Oktober 2026, issue #142
  QR Aset & Titik Masuk Scan (4.6)     ✓  7 Oktober 2026, issue #146, PR #147
  Integration Test Fase 4 (4.7a)       ✓  8 Oktober 2026, issue #149 (SQLite + penjaga)
  Integration Test Fase 4 (4.7b)       ✓  8 Oktober 2026, PR #151 (F-1/F-2/F-3 diperbaiki, G-67; job CI concurrency (MySQL) hijau)
  Phase Gate Fase 4 (4.8)              ✓  8 Oktober 2026, issue #152; menutup M3 Asset Registry Ready
          ↓
=== FASE 4 SELESAI ===
          ↓
Fase 5 — Movement & Loan (TERTUTUP 21 Oktober 2026)
  checkpoint kerja dipecah 9 Oktober 2026 -- lihat §20C
  Penetapan keputusan (5.0)                 ✓  9 Oktober 2026, issue #154 (dokumen saja)
  Pemindahan Permanen tunggal (5.1a-b)      ✓  9 Oktober 2026, issue #158 (backend) dan #160 (layar)
  Koreksi Pemindahan (5.2)                  ✓  9 Oktober 2026, issue #162
  Pemindahan Massal (5.3)                   ✓  10 Oktober 2026, issue #164
  Peminjaman & Pengembalian backend (5.4a)  ✓  11 Oktober 2026, issue #166
  Layar Peminjaman & Pengembalian (5.4b)    ✓  11 Oktober 2026, issue #168
  Keputusan Buku Antar Tenant (5.5-dok)     ✓  12 Oktober 2026, issue #170 (dokumen saja; C30 diputuskan, ADR-0012)
  Backend Buku & Pinjam Antar Tenant (5.5a) [x]  12 Oktober 2026, issue #172 (tahap 1 dan tahap 2)
  Layar Buku Perpindahan SCR-F11 (5.5b)     [x]  12 Oktober 2026, issue #176
  Hibah Antar Tenant (5.6a-b)               [x]  13 Oktober 2026, issue #178 (5.6a sisi asal, 5.6b sisi tujuan; sudah dimerge, PR #179 dan #180)
  SCR-D02 & sisa utang (5.7)                [x]  14 Oktober 2026, issue #181 (backend dan layar; dimerge, PR #182)
  Integration Test Fase 5 (5.8a SQLite, 5.8b MySQL) [x]  5.8a [x] 14 Oktober 2026, issue #183 (tanpa kode produksi; dimerge, PR #184); 5.8b [x] 14 Oktober 2026, issue #185 (tanpa kode produksi; dimerge, PR #187); 5.8c [x] 15 Oktober 2026, issue #186 (SSR dimatikan eksplisit, G-188); 5.9 disiapkan 19 Oktober 2026
  Phase Gate Fase 5 (5.9)                   ✓  21 Oktober 2026, issue #190: uji asap peramban pemilik lulus (satu temuan bukan-penghalang, issue #194); Gate ditandatangani; menutup M4 Asset Operations Ready
          ↓
=== FASE 5 SELESAI ===
          ↓
Fase 6 — Maintenance, PO & Vendor ← BERJALAN (lihat §20D)
  Penetapan keputusan (6.0)                 [x]  24 Oktober 2026, issue #200 (dokumen saja; dimerge PR #201)
  Penjaga statis kapabilitas Policy (6.1)   [x]  25 Oktober 2026, issue #202 (test dan dokumen; G-214)
  Jadwal Pemeliharaan: backend (6.2a)       [x]  25 Oktober 2026, issue #204 (tingkat A; G-215 sampai G-224; dimerge PR #205)
  Master Jenis Pekerjaan dan layar jadwal (6.2b) [x]  26 Oktober 2026, issue #208 (tingkat B; G-228 sampai G-230; dimerge PR #209, d431e3a)
  Penonaktifan jadwal saat hibah (6.2d)     [x]  26 Oktober 2026, issue #216 (tingkat A; G-232 sampai G-240; dimerge PR #217, 18bf7c9)
  Pemeliharaan internal: backend (6.3a)     [x]  26 Oktober 2026, issue #220 (tingkat A; G-241 sampai G-248; menunggu merge)
  Berikutnya: 6.3b (pemeliharaan internal: layar), lalu 6.4
```

Roadmap ini harus diperbarui pada **phase gate**, bukan setelah setiap perubahan kecil.

---

# 25. Riwayat Blocker

## B-Fortify — Laravel Fortify terpasang, ADR-0003 menolaknya

**Ditemukan:** 7 September 2026 · **Status:** `[x]` DITUTUP 7 September 2026 · **Menghambat:** checkpoint 2.5 Authentication

Scaffold `1cf03e7` membawa `laravel/fortify` dengan registrasi publik aktif, dan sebuah
route yang memungkinkan pengguna menghapus akunnya sendiri. Keduanya melanggar FR-21;
yang pertama juga bertentangan dengan ADR-0003 yang berstatus Accepted.

Diselesaikan lewat [ADR-0008](adr/0008-fortify-dengan-fitur-dibatasi.md): Fortify tetap
dipakai, tetapi registrasi publik, verifikasi email, dan hapus-akun-sendiri dihapus dari
kode; two-factor dan passkey dimatikan sebagai fitur yang **ditunda**, bukan dicabut.
Alasan penolakan pada ADR-0003 ditutup lewat konfigurasi, bukan lewat penggantian paket.

Konflik ini ditemukan dan dilaporkan sesuai §22 Change Control — tidak diselesaikan
sepihak, melainkan diputuskan pemilik proyek.
