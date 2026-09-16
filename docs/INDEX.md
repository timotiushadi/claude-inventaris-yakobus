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

Phase 2 — Group A+B

## In Scope

- SCR-A01 Login
- SCR-A02 Pemilihan Tenant
- SCR-A03 Tenant Switcher
- SCR-A04 Profil _(ditambahkan — shell Phase 2 wajib punya Menu profil per UIB §4.1; menu tanpa tujuan bertentangan dengan larangan route placeholder, lihat C10 `docs/CONTEXT_VALIDATION_CONFLICTS.md`)_
- SCR-A05 Kata Sandi _(ditambahkan, alasan sama dengan SCR-A04)_
- SCR-A06 403
- SCR-A07 404
- Desktop Application Shell
- Mobile Application Shell
- SCR-B01 Dashboard Tenant Aktif
- SCR-B02 Tugas Saya

## Deferred

Semua Group C dan setelahnya belum boleh diimplementasikan.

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

---

# UI / UX

Read:

- `docs/design/DESIGN_HISTORY.md`
- `docs/design/DASHBOARD_BLOCK_MAPPING.md` — pemetaan blok dashboard (layar Dashboard Tenant Aktif) per role, ratified; berkedudukan di bawah PRD dan di atas Blueprint
- `docs/requirement/UI_Blueprint_Inventaris_v9_5_UIB_v1_1.docx`
- `docs/requirement/Fondasi Desain — Sistem Inventaris Aset.pdf`

Visual foundation is frozen unless explicitly approved otherwise.

> **Catatan label versi:** nama berkas UI Blueprint memakai `v1_1`, tapi header
> internal dokumen menulis "UIB v1.0". Belum diklarifikasi mana yang benar —
> perlakukan sebagai dokumen yang sama sampai ada koreksi dari pemilik dokumen.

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
