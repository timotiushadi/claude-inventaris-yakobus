# AUDIT_UIB — Register Temuan Audit UI/UX Blueprint

**Dokumen yang diaudit:** `docs/requirement/UI_Blueprint_Inventaris_v9_5_UIB_v1_1.docx`
**Salinan provenance:** `docs/design/_source/UI_BLUEPRINT_v1_1_extracted.md`
(sha256 sumber `0ca540d22724a8f86a76952d1264059c36167b727b46eb5c4aa29ff924b06331`)
**Alat ukur cakupan:** `docs/design/UIB_COVERAGE.md`
**Dibuka:** 10 September 2026 · **Sesi 1 dari 10**
**Format pelaporan:** mengikuti `docs/CONTEXT_VALIDATION_CONFLICTS.md`

---

## 1. Untuk apa berkas ini

Satu berkas untuk sepuluh sesi audit. Seluruh temuan dari sesi mana pun masuk ke sini.

**Tujuan akhir audit:** Blueprint hasil audit akan tinggal di `docs/design/UI_BLUEPRINT.md`
— nama berkas tanpa nomor versi, versi dinyatakan di blok kepala berkas bersama sha256
dokumen `.docx` asalnya. Keputusan pemilik proyek, 10 September 2026. Berkas `.docx` di
`docs/requirement/` tetap ada sebagai asal yang beku, dan `docs/INDEX.md` § UI / UX ikut
diperbarui saat berkas itu lahir (sesi 9 atau 10).

**Temuan sesi sebelumnya tidak pernah dihapus.** Yang berubah hanyalah statusnya, disertai
tanggal dan alasan di kolom Catatan Penutupan. Temuan yang ternyata salah pun tetap tinggal,
berstatus `Ditolak`, supaya alasan penolakannya ikut tercatat.

---

## 2. Batas kewenangan audit

Diambil dari batasan yang dinyatakan Blueprint sendiri di §0 dan dari `docs/ROADMAP.md` §22.

- Blueprint **tidak** menambah, mengubah, atau menafsirkan ulang Business Rule, Functional
  Requirement, Role, aturan Tenant, maupun lifecycle di MRD v9.5. Bila audit menemukan
  requirement yang memang perlu berubah, yang diubah lebih dulu adalah **PRD**-nya, lalu
  **ADR baru** — bukan Blueprint.
- ADR berstatus **Accepted** dan `docs/design/FOUNDATION.md` **tidak dibuka ulang**.
- Menemukan pertentangan antar dokumen: **STOP, laporkan, jangan mengarang aturan.**
- Nomor `BR-`, `FR-`, `NFR-`, `SCR-`, `K-`, `N-`, `S-`, `ST-` dipertahankan identik.
  Nomor tidak pernah muncul di teks yang dibaca pengguna.
- Teks antarmuka berbahasa Indonesia bersumber `lang/id/` (ADR-0010).
- Tidak menambah warna, ukuran huruf, atau radius di luar `FOUNDATION.md`. Fondasi tidak
  punya warna sukses; pesan netral memakai pola "Panel penegas" §5.

**Register ini mencatat, tidak memutuskan.** Setiap temuan membawa usulan tindakan;
eksekusinya menunggu keputusan pemilik proyek.

---

## 3. Penomoran

`U-NN` — berurutan, sekali pakai, tidak pernah didaur ulang lintas sesi.
Awalan `U` dipilih agar tidak bertabrakan dengan `C1`–`C13` di
`docs/CONTEXT_VALIDATION_CONFLICTS.md`.

Temuan yang membangkitkan kembali konflik lama dari berkas itu menyebut nomor lamanya
di kolom Sumber, dan **tidak** memakai ulang nomor `C`.

### Tingkat

| Tingkat | Arti | Akibat praktis |
|---|---|---|
| **Blocking** | Blueprint bertentangan dengan MRD v9.5 / PRD / ADR Accepted, atau bertentangan dengan dirinya sendiri, sedemikian rupa sehingga layar tidak dapat dibangun tanpa mengarang aturan | Pekerjaan pada layar terkait berhenti sampai ditutup |
| **Major** | Lubang atau ketidakcocokan nyata yang mengubah bentuk layar, tetapi masih ada jalan yang tidak mengarang aturan | Boleh jalan terus dengan catatan; wajib ditutup sebelum layar terkait dianggap selesai |
| **Minor** | Ketidakrapian yang tidak mengubah bentuk layar: label, penamaan, rujukan silang, sisa dokumen usang | Ditutup saat menyentuh bagian itu |

Tingkat dinilai dari beratnya pertentangan dokumen saja, **tidak** dari fase mana yang sedang dikerjakan.
Tingkat sebuah temuan karena itu tidak berubah saat fase pengembangan maju.

### Urgensi Fase

Ditambahkan 13 September 2026, keputusan pemilik proyek, agar kolom Tingkat tetap objektif
sementara mendesak-tidaknya tetap terbaca sekali lihat.

| Urgensi | Arti |
|---|---|
| `Sekarang` | Mengenai layar atau mekanisme di dalam fase pengembangan yang sedang berjalan (lihat `docs/INDEX.md` § Current Development Phase dan `docs/ROADMAP.md` §20) |
| `Nanti` | Mengenai layar atau mekanisme di luar fase berjalan. Tetap wajib ditutup sebelum layarnya dibangun |

Urgensi boleh berubah saat fase maju; Tingkat tidak.

### Penanda lintas-seksi

Sebagian pertentangan hanya terlihat saat satu bagian Blueprint diadu dengan bagian lain yang
menjadi jatah sesi berbeda. Temuan semacam itu **dicatat di sesi yang menemukannya**, dan kolom
Lintas-seksi menyebut sesi yang wajib memeriksa sisi seberangnya. Sesi tujuan tidak membuka nomor
baru untuk hal yang sama — ia menambah bukti pada temuan yang sudah ada.

### Status

| Status | Arti |
|---|---|
| `Terbuka` | Tercatat, belum ada keputusan |
| `Dalam Tinjauan` | Sedang dibahas bersama pemilik proyek |
| `Ditunda` | Sengaja ditahan; alasan dan sesi tujuannya wajib ditulis |
| `Ditutup` | Selesai; kolom Catatan Penutupan wajib menyebut lewat apa |
| `Ditolak` | Diperiksa, ternyata bukan temuan; alasannya wajib ditulis dan barisnya tetap tinggal |

---

## 4. Tabel status

Satu baris per temuan. Rincian lengkap ada di §6.

| No | Tingkat | Urgensi Fase | Ringkasan | Bagian | Sesi | Lintas-seksi | Status | Catatan Penutupan |
|---|---|---|---|---|---|---|---|---|
| U-01 | Minor | `Nanti` | Label versi dokumen bertentangan dengan dirinya sendiri: `v1_1` vs "UIB v1.0" | Nama berkas · baris penutup | 1 | — | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-3), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-02 | Major | `Sekarang` | Prototipe Grup A+B hilang permanen; Blueprint kini satu-satunya pemegang spesifikasi layar | Seluruh dokumen | 1 | — | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-20), lihat §8 · Ditutup 22 September 2026 (sesi 10): kondisi dipahami dan diterima, register tidak menunggu lagi |
| U-03 | Minor | `Nanti` | §11 masih tertuju ke Google Stitch, sasarannya sudah pindah ke Figma | §11 | 1 | — | `Ditutup` | Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-04 | **Blocking** | `Sekarang` | Pemilihan Tenant simpul wajib di §3, dilompati di §6 UF-01 bila pengguna punya satu tenant; MRD FR-21 tahap 3 tanpa syarat | §3 · §6 | 2 | sesi 7 selesai | `Ditutup` | Diputuskan 16 September 2026 (G-1): pengguna bertenant tunggal tetap melewati SCR-A02, sehingga checkpoint 2.6 tidak lagi terhalang. Belum ditutup: UF-01 ditulis ulang sesi 8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-05 | Major | `Nanti` | Kolom "Yang TIDAK Boleh Muncul" menyembunyikan layar yang matriks berikan (Admin: sesi audit; Sarpras: penghapusan, master data) | §1 · §7 | 2 | sesi 4 dan sesi 5 selesai, sesi 7 selesai | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-2), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-06 | Major | `Sekarang` | "Tugas Saya" tidak ada di §3 maupun shell desktop §4.1, padahal N-05 mengikat dan SCR-B02 in-scope | §3 · §4.1 · §4.2 | 2 | — | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-10), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-07 | Minor | `Sekarang` | Pencarian global hanya di Top Bar desktop; tidak ada di header ponsel maupun simpul §3 | §4.1 · §4.2 | 2 | — | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-13), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-08 | Minor | `Sekarang` | Notifikasi dan Profil muncul dua kali: simpul 13 di §3 dan Top Bar §4.1 | §3 · §4.1 | 2 | — | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-12), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-09 | Major | `Sekarang` | Bentuk tiga kanal hanya "disarankan"; kewajiban tiga komponen terpisah cuma ada di `FOUNDATION.md` yang berperingkat lebih rendah | §4.4 | 2 | — | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-8), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-10 | Minor | `Nanti` | Isi Kanal 2 berbeda di MRD, Blueprint, dan `FOUNDATION.md`; penanda BR-126 hilang dari Blueprint | §4.4 | 2 | — | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-21), lihat §8 · Sisi dokumen di luar Blueprint selesai 16 September 2026: `docs/prd/02-master-status-aset.md` (daftar tertutup kondisi transaksi). Tetap terbuka sampai Blueprint ditulis ulang sesi 8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-11 | Minor | `Sekarang` | "Badge padat berwarna" mengundang warna di luar fondasi dan pemetaan berbasis nama status | §4.4 | 2 | — | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-8), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-12 | Minor | `Nanti` | Dasar K-03 (FR-21 tahap 4) dan K-04 (Section 8) tidak memuat kalimat batasannya | §0 | 2 | — | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-9), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-13 | Minor | `Sekarang` | §0 tidak punya batasan bahasa antarmuka; label Indonesia ditulis sebagai teks jadi, bukan kunci `lang/id/` (ADR-0010) | §0 · §1–§4 | 2 | sesi 8 | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-7), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) · Sumber teks Portal Vendor belum diputuskan; dicatat di Blueprint §0.3 dan di handoff sesi 8 |
| U-14 | Minor | `Nanti` | Shell tidak menyediakan tempat kendali tema; berlaku bila ADR-0009 naik ke Accepted | §4.1 · §4.2 | 2 | — | `Terbuka` | — |
| U-15 | Major | `Sekarang` | "Lupa Kata Sandi" ditautkan SCR-A01 tapi tidak punya ID layar; halamannya sudah hidup di repo | §5 Grup A | 2 | sesi 3 selesai | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-4), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-16 | Minor | `Nanti` | Kewenangan Auditor v6.0 "TTD BA Rekap Audit" tidak tercermin di §1 maupun §2 | §1 · §2 | 2 | sesi 7 selesai | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-50), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-17 | Minor | `Sekarang` | N-02 menambah kewajiban konfirmasi dan pendaratan di Dashboard, di luar FR-21 tahap 5 | §4.3 | 2 | — | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-15), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-18 | Major | `Sekarang` | SCR-A04 tidak menyatakan apakah pengguna boleh mengubah nama dan email sendiri; halaman `settings/profile` yang hidup justru menyediakannya | §5 Grup A | 3 | — | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-16), lihat §8 · Sisi dokumen di luar Blueprint selesai 16 September 2026: `docs/prd/10-multi-tenant-user-akses.md` § Identitas Akun Sendiri; `docs/architecture/database-schema.md` §6.9 `user_identity_events`. Tetap terbuka sampai Blueprint ditulis ulang sesi 8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-19 | Minor | `Sekarang` | K-03 dan §4.1 mewajibkan indikator tenant di SEMUA screen tanpa pengecualian layar pra-tenant; §5 Grup A sendiri tidak konsisten | §0 · §4.1 · §5 Grup A | 3 | — | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-17), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-20 | Major | `Sekarang` | SCR-A04, A05, A06, A07 tidak punya baris §9.2; tidak satu pun dari tujuh pola cocok untuk layar pesan 403/404 | §9.2 · §9.1 | 3 | sesi 7 selesai | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-5, H-6), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-21 | Minor | `Sekarang` | Matriks cakupan menandai SCR-A06 (dan SCR-F10) eksplisit padahal namanya hanya muncul di dalam baris layar lain | `UIB_COVERAGE.md` | 3 | sesi 4 | `Ditutup` | Ditutup 15 September 2026 — pendeteksi baris diperbaiki di `uib_coverage.py`, commit `107e241`, matriks dibangkitkan ulang |
| U-22 | Major | `Sekarang` | `DASHBOARD_BLOCK_MAPPING.md` (Ratified) memuat tujuh isi dashboard yang tidak ada di FR-18 maupun di elemen SCR-B01 | §5 Grup B | 3 | — | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-18), lihat §8 · Sisi dokumen di luar Blueprint selesai 16 September 2026: `docs/prd/11-dashboard-laporan.md` § Isi Dashboard Tambahan. Tetap terbuka sampai Blueprint ditulis ulang sesi 8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-23 | Major | `Sekarang` | Urutan Source of Truth di `INDEX.md` tidak menyebut `DASHBOARD_BLOCK_MAPPING.md`, padahal Ratified dan jadi alat uji utama Grup B | `INDEX.md` | 3 | — | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-18), lihat §8 · Ditutup 16 September 2026 (H-18) — `docs/INDEX.md` menempatkan `DASHBOARD_BLOCK_MAPPING.md` di bawah PRD dan di atas Blueprint, sesi perbaikan dokumen pra-sesi 8 |
| U-24 | Minor | `Sekarang` | `DESIGN_HISTORY.md` §8 butir A dan B masih tertulis belum selesai padahal C7/C8 sudah Closed lewat pemetaan yang Ratified | `DESIGN_HISTORY.md` | 3 | — | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-19), lihat §8 · Ditutup 16 September 2026 (H-19) — `docs/design/DESIGN_HISTORY.md` §8 butir A dan B diberi catatan bertanggal, sesi perbaikan dokumen pra-sesi 8 |
| U-25 | Major | `Sekarang` | Isi SCR-B02 seluruhnya pekerjaan operasional; Bendahara, Sekretariat, dan Romo tetap dirender `L` dan slot ponselnya diisi notifikasi milik SCR-N03 | §5 Grup B · §4.2 · §7 | 3 | sesi 6 | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-11), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-26 | Major | `Nanti` | SCR-C12 dan SCR-C15 tidak memuat pilihan basis interval (Basis Tenggat vs Basis Tanggal, BR-35), padahal "Tenggat Berikutnya" dihitung darinya | §5 Grup C | 3 | — | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-22), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-27 | Major | `Nanti` | Riwayat status Item Anak Tipe B wajib append-only (BR-65) tetapi tidak punya layar, tab, maupun baris S-04 | §5 Grup C · §9.3 | 3 | sesi 7 selesai | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-23), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-28 | Major | `Nanti` | SCR-C04 menulis satu field tanggal perolehan; BR-119 menyimpannya sebagai tiga kolom terpisah agar data bertahun-saja tetap dapat dicatat | §5 Grup C | 3 | — | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-24), lihat §8 · Sisi dokumen di luar Blueprint selesai 16 September 2026: `docs/prd/03-perolehan-aset.md` dan `docs/prd/13-non-functional-requirements.md` (tanggal lengkap untuk input baru, impor boleh tahun saja). Tetap terbuka sampai Blueprint ditulis ulang sesi 8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-29 | Minor | `Nanti` | SCR-C05 tidak menyebut batas 100 unit per submit (BR-157) maupun galat pemblokirnya | §5 Grup C · §9.2 | 3 | — | `Ditutup` | Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-30 | Minor | `Nanti` | §5 SCR-C14 hanya menulis "tanpa tombol hapus"; §9.2, S-04, dan `FOUNDATION.md` mewajibkan tanpa ubah dan tanpa hapus | §5 Grup C | 3 | — | `Ditutup` | Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-31 | Minor | `Nanti` | SCR-C10 tidak punya baris §9.2 dan tidak menyebut BR-130 (stiker sekali seumur hidup, tidak dicetak ulang saat pindah) | §5 Grup C · §9.2 | 3 | — | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-25), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-32 | Minor | `Nanti` | Dasar OCR SCR-C07/C08 (NFR-09) sedang digantung keputusan tertunda ROADMAP §9 4.11, termasuk privasi data invoice yang belum punya aturan | §5 Grup C | 3 | — | `Ditutup` | Diputuskan 25 September 2026: Gemini API tier gratis, [ADR-0011](../adr/0011-pembacaan-invoice-gemini.md); NFR-09 dan AD-10 direvisi, SCR-C07/C08 diperbarui (issue #107) |
| U-33 | Minor | `Nanti` | §4.2 menugaskan tombol SCAN memilah pola nomor aset atau pola URL, tetapi §5 menulis SCR-D01 seolah hanya melayani nomor aset | §5 Grup D · §4.2 | 3 | — | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-26), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-34 | Minor | `Nanti` | Elemen SCR-D02 hanya menyebut pemeriksaan login; pemeriksaan tenant (BR-167) hanya hidup di §9.2 | §5 Grup D | 3 | — | `Ditutup` | Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-35 | Major | `Nanti` | SCR-E01 memuat kolom "tenant pemilik" tanpa menyatakan daftarnya disaring ke tenant aktif; deret kode Lokasi Utama global lintas tenant (K-01, K-02, N-03, BR-167) | §5 Grup E | 4 | sesi 5 selesai | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-27), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-36 | Major | `Nanti` | SCR-E04 tidak punya field kode dua digit sub-lokasi, padahal FR-04 memakainya pada Nomor Ruangan dan BR-162 menuntut penomoran berjarak | §5 Grup E | 4 | — | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-28), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-37 | Minor | `Nanti` | SCR-E03 dan SCR-D02 menampilkan ruangan beserta asetnya dengan susunan aksi berbeda, tanpa pembagian peran tertulis | §5 Grup E · §5 Grup D | 4 | — | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-29), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-38 | Major | `Nanti` | Sembilan layar tanpa baris §9.2: E01, E05, E07, F06, F10, G02, G05, G07, G13 | §9.2 | 4 | sesi 7 selesai | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-5), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-39 | Major | `Nanti` | SCR-E06 dan SCR-F01 layar append-only S-04 tanpa baris §9.2 sama sekali, sementara SCR-C14 dan SCR-K02 punya "Disabled mutlak" | §9.2 · §9.3 | 4 | sesi 7 selesai | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-5), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-40 | Major | `Nanti` | §7 memberi Sarpras dan Romo `—` pada SCR-F08, padahal Section 8 dan BR-154 menjadikan keduanya penandatangan BA Hibah; AC-03 tidak menyebut F08 | §7 · §5 Grup F | 4 | sesi 7 selesai | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-30), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-41 | Minor | `Nanti` | SCR-F08 tidak menyebut kolom tanda tangan BA Hibah (BR-154), padahal SCR-G07, SCR-G12, dan SCR-J03 menyebutkannya | §5 Grup F | 4 | — | `Ditutup` | Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-42 | Major | `Sekarang` | Buku Perpindahan Antar Tenant dan status Tertahan yang wajib tampil di dashboard kedua tenant (BR-175, DD-50) tidak punya layar maupun blok | §5 Grup F · §5 Grup B · §3 | 4 | sesi 3 selesai, sesi 6 | `Ditutup` | Bentuknya diputuskan 15 September 2026 — layar sendiri di Grup F + blok SCR-B01 sendiri. Belum ditutup: kalimat pendamai K-01/BR-175 di PRD-05, dan U-23 sebagai prasyarat · Sisi dokumen di luar Blueprint selesai 16 September 2026: `docs/prd/05-pemindahan-aset.md` § Status Tertahan dan Batasan Satu Tenant Aktif; `docs/prd/11-dashboard-laporan.md` butir Tertahan. Tetap terbuka sampai Blueprint ditulis ulang sesi 8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) · Layar SCR-F11 dan blok dashboard Tertahan ditulis; tindakan pemulihan Tertahan dicatat sebagai U-98 |
| U-43 | Major | `Nanti` | SCR-F07 memisahkan "tenant tujuan" dari Peminjam, bertentangan dengan BR-155; siklus pinjam antar tenant tidak ditutup SCR-F05 maupun SCR-F06 | §5 Grup F | 4 | sesi 5 selesai | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-31), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-44 | Major | `Nanti` | Pengecualian mutlak BR-165 — `mengunci_transaksi` tidak pernah memblokir penghapusan maupun hibah — tidak muncul di Grup F maupun pola ST-P4 | §5 Grup F · §9.1 | 4 | sesi 5 selesai, sesi 7 selesai | `Ditutup` | Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-45 | Major | `Nanti` | SCR-F10 ditandai Desktop-first, padahal satu-satunya jalan masuknya SCR-F02 dan SCR-F03 yang Mobile-first; barisnya di §9.2 juga kosong | §8 · §9.2 · §5 Grup F | 4 | sesi 7 selesai | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-32), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-46 | Minor | `Nanti` | `docs/ROADMAP.md` §5.2 menulis Pemindahan Massal "same destination", bertentangan dengan BR-136, FR-10, dan SCR-F03 | `ROADMAP.md` | 4 | — | `Ditutup` | Ditutup 16 September 2026 — `docs/ROADMAP.md` §5.2 kini menulis ruangan tujuan boleh berbeda per aset, sesi perbaikan dokumen pra-sesi 8 |
| U-47 | Major | `Nanti` | Tiga dari enam status PO tidak punya layar yang menyatakan perpindahannya: Dalam Pengerjaan, Selesai, Dibatalkan — sementara §10.2 mengklaim "Penuh" | §5 Grup G · §10.2 | 4 | sesi 7 selesai | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-35), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-48 | Major | `Nanti` | BR-47 menyatakan penyelesaian sebagian sah, tetapi §9.2 SCR-G14 menulis jumlah tidak sesuai sebagai Error yang memblokir (S-03) | §9.2 · §5 Grup G | 4 | sesi 7 selesai | `Ditutup` | Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-49 | Minor | `Nanti` | SCR-G14 hanya membandingkan jumlah aset; BR-46 menuntut crosscheck memeriksa data dan foto sebelum/sesudah tiap aset | §5 Grup G | 4 | — | `Ditutup` | Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-50 | Major | `Nanti` | BR-153 — sesi kerja tanpa aktivitas 30 hari ditutup otomatis dan token dinonaktifkan — tidak muncul di SCR-G09, SCR-H01, SCR-H07, maupun ST-P7 | §5 Grup G · §5 Grup H | 4 | sesi 7 selesai | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-36), lihat §8 · Sisi dokumen di luar Blueprint selesai 16 September 2026: `docs/prd/07-mitra-po-pemeliharaan.md` (tutup otomatis 60 hari); `docs/architecture/overview.md` DD-38. Tetap terbuka sampai Blueprint ditulis ulang sesi 8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) · Ambang peringatan "menjelang batas" belum ditetapkan PRD-07 — dicatat sebagai U-97 |
| U-51 | Minor | `Nanti` | BR-70 dan BR-52 menuntut catatan penyebut komponen pada PO; SCR-G04 dan SCR-G05 hanya punya catatan tingkat PO | §5 Grup G | 4 | — | `Ditutup` | Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-52 | Major | `Nanti` | MRD FR-15 bertentangan dengan dirinya sendiri soal usulan ditolak; Blueprint menyalin satu sisinya tanpa menyatakan asal baris Daftar Tindak Lanjut | §5 Grup G | 4 | sesi 7 selesai | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-37), lihat §8 · Sisi dokumen di luar Blueprint selesai 16 September 2026: `docs/prd/07-mitra-po-pemeliharaan.md` FR-15 dan BR-45 (usulan ditolak menerbitkan baris). Tetap terbuka sampai Blueprint ditulis ulang sesi 8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-53 | Minor | `Nanti` | Status pembayaran PO tidak pernah dienumerasi di MRD, PRD, maupun Blueprint, padahal dipakai sebagai kolom dan filter SCR-G03 | §5 Grup G · §9.2 | 4 | — | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-38), lihat §8 · Sisi dokumen di luar Blueprint selesai 16 September 2026: `docs/prd/07-mitra-po-pemeliharaan.md` FR-13 (tiga status pembayaran). Tetap terbuka sampai Blueprint ditulis ulang sesi 8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-54 | Major | `Nanti` | Satu baris kolektif ST-P7 untuk tujuh layar Grup H: tidak ada state kamera bagi SCR-H03, tidak ada bentuk halaman terminal bagi SCR-H07 | §9.2 · §9.1 | 4 | sesi 7 selesai | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-6, H-40), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-55 | Minor | `Nanti` | SCR-H03 tidak menyatakan perilaku bila yang terbaca bukan QR aset, padahal K-05 mengenal dua objek QR dan Portal Vendor tidak punya §4.2 | §5 Grup H | 4 | — | `Ditutup` | Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-56 | Major | `Nanti` | SCR-I05 bertentangan dengan dirinya sendiri: §5 menaruh aset dipinjamkan di luar daftar pengecualian sebagai wajib ditandai, §9.2 memasukkannya ke dalam (BR-147) | §5 Grup I · §9.2 · §6 | 5 | sesi 7 selesai | `Ditutup` | Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-57 | Major | `Nanti` | Skenario keenam FR-16 "barang fisik ada namun tidak terdaftar" tidak punya layar; urutan wajib skenario kelima juga tidak; §10.2 tetap mengklaim "Penuh — enam skenario" | §5 Grup I · §10.2 | 5 | sesi 7 selesai | `Ditutup` | Bentuknya diputuskan 15 September 2026 (D-7): layar sendiri di Grup I untuk barang tak terdaftar, dan tombol Ubah Status dikunci sampai temuan tercatat. Jumlah layar naik 115 → 116 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-58 | Major | `Sekarang` | §7 memberi Auditor `✓` pada SCR-I01, I03, dan I14 yang elemennya memuat Buka Periode Baru, Tutup Periode, dan area unggah — aksi yang AC-04 dan Section 8 tidak berikan; legenda ✓, S-01, dan K-04 tidak dapat berlaku sekaligus | §7 · §5 Grup I · §9.3 | 5 | sesi 7 selesai | `Ditutup` | Diputuskan 15 September 2026 (D-8): `✓` berarti layar dirender dengan tombol disaring per kapabilitas; legenda §7 diperbaiki, S-01 tetap berlaku · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-59 | Minor | `Nanti` | Penggabungan otomatis temuan bertentangan (BR-84, NFR-12) hanya hidup di §10.3; elemen §5 SCR-I11 dan SCR-I15 serta §9.2 tidak menyebutnya | §5 Grup I · §10.3 | 5 | sesi 7 selesai | `Ditutup` | Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-60 | Major | `Nanti` | Hibah keluar organisasi tidak punya requirement, PRD, maupun layar; MRD tidak pernah menyatakan FR-09 Hibah sama atau beda dengan FR-10 Hibah Antar Tenant; judul Grup J menjanjikannya dan §10.2 mengklaim FR-09 "Penuh" | §5 Grup J · §10.2 · `ROADMAP.md` | 5 | sesi 7 selesai | `Ditunda` | Ditunda 15 September 2026 (D-6): hibah keluar organisasi masuk versi berikutnya; versi sekarang dikerjakan dari MRD dan PRD apa adanya. Dua cacat Blueprint-nya tidak ikut ditunda — judul Grup J dan klaim cakupan §10.2 dibetulkan sesi 8 |
| U-61 | Major | `Nanti` | Section 8 tidak punya baris wewenang untuk menjalankan penyusutan tahunan; §7 tetap menetapkan SCR-K03 Admin `✓` dan Bendahara `L` tanpa dasar | §7 · §5 Grup K | 5 | sesi 7 selesai | `Ditutup` | Diputuskan 15 September 2026 (D-9): penyusutan tahunan jadi pekerjaan terjadwal, dengan tombol Jalankan manual sebagai cadangan. Wewenang tombolnya masih perlu ditulis di PRD-08 · Diputuskan 16 September 2026 sebelum sesi 8 (H-51), lihat §8 · Sisi dokumen di luar Blueprint selesai 16 September 2026: `docs/prd/08-penyusutan.md` § Pelaksanaan Penyusutan Tahunan; `docs/prd/10-multi-tenant-user-akses.md` baris Jalankan penyusutan manual. Seed kapabilitas menyusul di branch tersendiri. Tetap terbuka sampai Blueprint ditulis ulang sesi 8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-62 | Major | `Nanti` | AC-06 menunjuk SCR-L12 dan SCR-K01 sebagai tempat Bendahara melihat Penanda Review Kelompok Pajak; elemen kedua layar tidak memuatnya, dan kewajiban review BR-156 tidak punya layar mana pun | §5 Grup K · §5 Grup L · §7 | 5 | sesi 7 selesai | `Ditutup` | Diputuskan 15 September 2026 (D-10): penanda review tampil baca-saja pada SCR-L12 dan SCR-K01 sesuai bunyi AC-06; yang menyalakannya tetap Admin. Matriks kewenangan tidak berubah · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-63 | Major | `Nanti` | Layar master Grup L tidak menyatakan mana yang seragam lintas tenant; SCR-L01 menampilkan L1/L2 bersama dan L3 bertenant sebagai satu pohon (K-01, BR-10, DD-51) | §5 Grup L | 5 | — | `Terbuka` | Diputuskan 15 September 2026 (D-11 dan D-12): panel penegas di tiap layar master + penanda jangkauan per simpul pada pohon kategori; angka pemakaian tampil per tenant beserta gabungannya, dan K-01 memerlukan pengecualian tertulis |
| U-64 | Major | `Nanti` | SCR-L10 tidak menyatakan penyaringan donatur BR-151 (SY melihat seluruhnya, Stasi/Kapel hanya donaturnya), padahal §10.1 menelusurinya ke BR-151 dan SCR-L09 menyatakan BR-152 di tiga tempat | §5 Grup L | 5 | — | `Ditutup` | Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-65 | Minor | `Nanti` | SCR-K04 tidak punya tempat untuk jejak pelaku dan waktu tiap pelaksanaan (BR-172 e) maupun prasyarat penanda asal nilai; §10.1 tidak menyebut DD-49 | §5 Grup K · §10.1 | 5 | sesi 7 selesai | `Ditutup` | Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-66 | Minor | `Nanti` | §10.2 menulis FR-18 "Penuh — seluruh 12 butir"; FR-18 hanya punya sebelas butir | §10.2 | 5 | sesi 7 selesai, sesi 3 selesai | `Ditutup` | Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-67 | Major | `Nanti` | Tiga belas layar tanpa baris §9.2: I04, I07, I15, J02, J05, L05, L08, L10, L11, L12, L13, L14, L15 | §9.2 | 5 | sesi 7 selesai | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-5), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-68 | Major | `Nanti` | SCR-I14 dan SCR-J03 layar dokumen K-09 tanpa baris §9.2, sehingga kunci ST-P5 "unggah terkunci sebelum dicetak" kehilangan sisi penerbitnya | §9.2 · §9.1 | 5 | sesi 7 selesai | `Ditutup` | Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) · Kunci "unggah setelah dicetak" hanya berlaku pada BA Penghapusan; PO, BA Hibah, Draft Konfirmasi, dan BA Rekap Audit memakai syarat lain (keputusan pemilik proyek 17 September 2026) |
| U-69 | Minor | `Nanti` | §10.1 mengosongkan kolom BR/NFR pada SCR-I07, I08, I10, dan L11 padahal BR-89, BR-90, BR-22, BR-78, dan BR-148 mengikat keempatnya | §10.1 | 5 | sesi 7 selesai | `Ditutup` | Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-70 | Major | `Nanti` | SCR-M02 dan SCR-N04 tidak punya baris §9.2; keadaan bawaan "kolom penyedia kosong" yang diwajibkan NFR-10 pun tanpa spesifikasi | §9.2 | 6 | sesi 7 selesai | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-5), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-71 | Major | `Nanti` | SCR-M05 layar riwayat tanpa baris §9.2; ST-P4 dan S-04 memberi jawaban berlawanan soal tombol terkunci dan tidak ada baris yang memilih | §9.2 · §9.1 | 6 | sesi 7 selesai | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-44), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-72 | Major | `Nanti` | ADR-0003 dan skema database menyebut SCR-M04 "Log Perubahan Hak Akses" sebagai pemegang riwayat hak akses; Blueprint menaruhnya di SCR-M05 yang tidak punya jalan masuk | §5 Grup M · §6 | 6 | sesi 7 selesai | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-43), lihat §8 · Sisi dokumen di luar Blueprint selesai 16 September 2026: `docs/adr/0003-laravel-native-tenant-rbac.md` § Klarifikasi 16 September 2026; `docs/architecture/database-schema.md` §6.7. Tetap terbuka sampai Blueprint ditulis ulang sesi 8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-73 | Major | `Nanti` | S-04 tidak menyebut layar riwayat hak akses meski BR-181 mewajibkan pola hanya-tambah; dua dari empat jenis peristiwa tidak punya wujud di §5 | §9.3 · §5 Grup M | 6 | sesi 7 selesai | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-44), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-74 | Major | `Nanti` | Galat "baris pengguna–tenant–role ganda" membolehkan dua role dalam satu tenant, bertentangan dengan ADR-0002; tidak ada layar untuk mengganti role | §9.2 · §5 Grup M | 6 | sesi 7 selesai | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-45), lihat §8 · Sisi dokumen di luar Blueprint selesai 16 September 2026: `docs/prd/10-multi-tenant-user-akses.md` § Pencabutan (Ganti role dan galat role ganda). Tetap terbuka sampai Blueprint ditulis ulang sesi 8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-75 | Major | `Nanti` | SCR-M01, M03, dan M05 menampilkan gabungan lintas tenant tanpa pengecualian tertulis atas K-01; jangkauan Admin antar tenant tidak dinyatakan di mana pun | §5 Grup M · §0 · §7 | 6 | sesi 7 selesai | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-46), lihat §8 · Sisi dokumen di luar Blueprint selesai 16 September 2026: `docs/prd/10-multi-tenant-user-akses.md` § Jangkauan Admin; `docs/adr/0003-laravel-native-tenant-rbac.md` § Klarifikasi 16 September 2026. Tetap terbuka sampai Blueprint ditulis ulang sesi 8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-76 | Major | `Nanti` | BR-179, BR-180, dan BR-181 tidak punya wujud di Grup M; §10.1 hanya menelusurinya ke BR-08, BR-18, dan BR-167 | §5 Grup M · §10.1 | 6 | sesi 7 selesai | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-46), lihat §8 · Sisi dokumen di luar Blueprint selesai 16 September 2026: `docs/prd/10-multi-tenant-user-akses.md` § Batasan (penulis tabel bersama); `docs/architecture/overview.md` § Data Ownership. Tetap terbuka sampai Blueprint ditulis ulang sesi 8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-77 | Minor | `Nanti` | §10.1 menelusuri Grup M ke BR-08 yang mewajibkan dua lapis pembuangan, padahal FR-21 mencabut lapis keduanya bagi pengguna | §10.1 | 6 | sesi 7 selesai | `Ditutup` | Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-78 | Major | `Sekarang` | Tidak ada fase ROADMAP yang membangun SCR-M01–M05; penyusun menu checkpoint 2.9 akan merender simpul 12 yang layarnya belum dijadwalkan | `docs/ROADMAP.md` · §3 | 6 | sesi 7 selesai | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-14), lihat §8 · Ditutup 16 September 2026 (H-14) — `docs/ROADMAP.md` §3.8 Pengguna & Akses masuk Fase 3; §2.7 dan §20 baris 2.9 menyatakan menu tidak merender simpul yang layarnya belum dibangun. Sesi perbaikan dokumen pra-sesi 8 |
| U-79 | Minor | `Nanti` | SCR-N01 dan §10.2 menulis "13 keluaran"; FR-19 hanya punya dua belas, sejenis U-66 | §5 Grup N · §10.2 | 6 | sesi 7 selesai | `Ditutup` | Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-80 | Major | `Nanti` | FR-19 keluaran ke-12 menjanjikan filter per tenant; K-01, N-03, BR-167, dan kalimat SCR-N01 sendiri melarangnya | §5 Grup N · §0 | 6 | sesi 7 selesai | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-47), lihat §8 · Sisi dokumen di luar Blueprint selesai 16 September 2026: `docs/prd/11-dashboard-laporan.md` FR-19 keluaran ke-12 (filter per tenant dicabut). Tetap terbuka sampai Blueprint ditulis ulang sesi 8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-81 | Major | `Nanti` | Tombol Buat seragam SCR-N01 tidak cocok bagi lima dokumen cetak (K-09, AC-02); lima filter SCR-N02 tidak memenuhi "filterable seluruh field" | §5 Grup N · §10.2 | 6 | sesi 7 selesai | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-48), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-82 | Major | `Nanti` | SCR-N03 mendaftar kelompok "usulan status vendor" yang tidak diwajibkan aturan mana pun, dan melewatkan pengingat aset terlewat jadwal FR-12 | §5 Grup N · §0 | 6 | sesi 7 selesai | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-41), lihat §8 · Sisi dokumen di luar Blueprint selesai 16 September 2026: `docs/prd/07-mitra-po-pemeliharaan.md` FR-12 dan FR-15 (notifikasi usulan dicabut, pengingat jadwal di dashboard). Tetap terbuka sampai Blueprint ditulis ulang sesi 8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-83 | Major | `Nanti` | SCR-N04 bertujuan "Mengatur penerima" tetapi tidak memuat susunan penerima BR-158 dan DD-43; §7 memberinya kepada Admin tanpa baris di Section 8 | §5 Grup N · §7 · §10.3 | 6 | sesi 7 selesai | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-49), lihat §8 · Sisi dokumen di luar Blueprint selesai 16 September 2026: `docs/architecture/overview.md` dan `docs/architecture/database-schema.md` (`notification_settings` bertenant, susunan penerima per jenis notifikasi). Tetap terbuka sampai Blueprint ditulis ulang sesi 8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-84 | Major | `Sekarang` | SCR-N04 tidak punya simpul di §3 maupun jalan masuk mana pun, sementara penyusun menu checkpoint 2.9 menyusun sidebar dari simpul §3 | §3 · §4.1 · §5 Grup N | 6 | sesi 7 selesai | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-12), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-85 | Major | `Nanti` | Lima tindakan punya layar tetapi tidak punya baris di matriks kewenangan maupun kapabilitas di repositori: unggah BA Hibah final, unggah Draft Konfirmasi final, pembayaran PO, penerbitan Draft Konfirmasi dari crosscheck, unggah BA Rekap Audit final | §7 · §5 Grup F, G, I | 7 | sesi 8 | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-39), lihat §8 · Sisi dokumen di luar Blueprint selesai 16 September 2026: `docs/prd/10-multi-tenant-user-akses.md` (enam baris tindakan baru), `docs/prd/05-pemindahan-aset.md`, `docs/prd/07-mitra-po-pemeliharaan.md`. Seed kapabilitas menyusul di branch tersendiri. Tetap terbuka sampai Blueprint ditulis ulang sesi 8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) · Nilai tabel akses untuk SCR-G15 menunggu PRD-10 — dicatat sebagai U-96 |
| U-86 | Major | `Nanti` | §7 tidak merender layar Pinjam Antar Tenant bagi Sarpras, padahal aturan pinjam antar tenant (BR-155) menyatakan pencatatannya memakai mekanisme peminjaman biasa, dan baris matriks "Catat peminjaman & pengembalian" memberi Sarpras ✓ | §7 | 7 | sesi 8 | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-31), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-87 | Minor | `Nanti` | Aturan state "galat selalu memblokir" (S-03) dan pola proses massal "tidak ada perubahan separuh jalan" (ST-P6) bertentangan dengan galat sebagian di Impor Excel dan Pemindahan Massal, serta galat yang tidak memblokir di OCR invoice | §9.3 · §9.1 · §9.2 | 7 | sesi 8 | `Ditutup` | Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-88 | Minor | `Nanti` | §10.1 dan §10.2 tidak saling cocok: 53 pasangan layar–FR hanya ada di §10.1 dan 2 hanya di §10.2, sementara §10.2 menyebut dirinya cakupan terbalik | §10.1 · §10.2 | 7 | sesi 8 | `Ditutup` | Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-89 | Major | `Sekarang` | Nilai "baca saja" (`L`) dan "tidak dirender" (`—`) di tabel akses tidak punya sumber kapabilitas: matriks kewenangan dan isi seed hanya memuat aksi, contoh kapabilitas lihat `asset.view` di keputusan arsitektur hak akses (ADR-0003) tidak pernah dibuat, sehingga penyusun menu checkpoint 2.9 tidak punya dasar membedakan layar baca-saja dari layar yang disembunyikan | §7 · ADR-0003 · `PermissionSeeder` | 7 | — | `Ditutup` | Diputuskan 16 September 2026 (G-9): kapabilitas lihat per modul ditambahkan ke matriks PRD-10 lalu di-seed; wajib selesai sebelum checkpoint 2.9. Belum ditutup: PRD-10 dan seed belum diubah, §7 ditulis ulang sesi 8 · Sisi dokumen di luar Blueprint selesai 16 September 2026: `docs/prd/10-multi-tenant-user-akses.md` § Kapabilitas Lihat per Modul; `docs/adr/0003-laravel-native-tenant-rbac.md` § Klarifikasi 16 September 2026. **Seed kapabilitas menyusul di branch tersendiri; checkpoint 2.9 tetap menunggu seed itu**. Tetap terbuka sampai Blueprint ditulis ulang sesi 8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-90 | Minor | `Nanti` | Pembuka §6 menjanjikan setiap langkah menyebut ID layar, tetapi alur peminjaman (UF-06), hibah antar tenant (UF-07), usulan vendor (UF-10), dan stock opname (UF-11) memuat langkah tanpa ID layar, termasuk pencatatan aset di tenant tujuan hibah | §6 | 7 | sesi 8 | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-33), lihat §8 · Sisi dokumen di luar Blueprint selesai 16 September 2026: `docs/prd/05-pemindahan-aset.md` § Terima Hibah di Tenant Tujuan. Tetap terbuka sampai Blueprint ditulis ulang sesi 8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-91 | Major | `Nanti` | SCR-F09 Koreksi Pemindahan tidak punya jalan masuk dari mana pun, dan SCR-L04 Form Jenis Barang tidak punya jalan masuk bagi Inventaris yang berwenang | §3 · §5 Grup F, L · §7 · §9.3 | 7 | sesi 8 | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-34), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-92 | Minor | `Nanti` | §9.2 memakai ambang yang tidak ditetapkan dokumen mana pun: SCR-G03 "setelah sekian lama" dan SCR-I03 "menjelang akhir periode", padahal periode stock opname tidak punya tanggal akhir | §9.2 | 7 | sesi 8 | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-42), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-93 | Minor | `Sekarang` | Aturan state "setiap keadaan kosong menyebut langkah berikutnya" (S-02) tidak dipenuhi pola layar detail, dokumen, proses massal, dan Portal Vendor (ST-P4 s/d ST-P7), maupun lima baris "Empty positif" termasuk Tugas Saya | §9.3 · §9.1 · §9.2 | 7 | sesi 8 | `Ditutup` | Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-94 | Minor | `Sekarang` | Pemilihan Tenant dan Tenant Switcher dipetakan ke pola layar daftar (ST-P1) yang keadaan berhasil dan kosongnya bertentangan dengan aturan pindah tenant selalu kembali ke Dashboard (N-02) dan alur masuk (UF-01); §9.1 tidak punya pola untuk panel dan layar konfirmasi | §9.2 · §9.1 | 7 | sesi 8 | `Ditutup` | Diputuskan 16 September 2026 sebelum sesi 8 (H-6), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-95 | Minor | `Nanti` | Tabel aturan non-fungsional yang berdampak ke antarmuka (§10.3) tidak sejalan dengan §10.1 (5 pasangan layar–aturan hanya di §10.1, 11 hanya di §10.3) dan melewatkan layar yang jelas terdampak | §10.3 · §10.1 | 7 | sesi 8 | `Ditutup` | Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) |
| U-96 | Major | `Nanti` | Tiga layar baru Blueprint v2.0 tidak punya kapabilitas di PRD-10: SCR-F11 Buku Perpindahan dan SCR-J03 Cetak BA Penghapusan tidak tercantum pada kapabilitas lihat mana pun, dan tindakan Batalkan PO (SCR-G15, tombol di SCR-G06) tidak punya baris di matriks kewenangan | §7 · `docs/prd/10-multi-tenant-user-akses.md` | 8 | — | `Terbuka` | Nilainya sudah diputuskan pemilik proyek 17 September 2026 dan ditulis di §7 dengan tanda † beserta catatan AC-08: SCR-F11 mengikuti kapabilitas lihat Pemindahan, SCR-J03 mengikuti kapabilitas lihat Penghapusan, Batalkan PO mengikuti wewenang Buat PO. Perbaikan PRD-10 dan seed dikerjakan di sesi khusus sebelum Fase 5 dan Fase 6 |
| U-97 | Minor | `Nanti` | Dua hal pada PO dan sesi kerja vendor tidak ditetapkan PRD-07: ambang peringatan "menjelang batas" sebelum sesi ditutup otomatis pada hari ke-60, dan nasib sesi kerja beserta tokennya saat PO dibatalkan | §5 Grup G · `docs/prd/07-mitra-po-pemeliharaan.md` | 8 | — | `Terbuka` | Ditulis sebagai catatan terbuka di elemen SCR-G09 dan SCR-G15 Blueprint v2.0; Blueprint tidak mengarang ambang maupun akibatnya |
| U-98 | Major | `Nanti` | PRD-05 tidak menetapkan tindakan pemulihan bagi catatan Buku Perpindahan berstatus Tertahan selain melanjutkan lewat SCR-F12 dan SCR-F13, dan tidak menyebut langkah mana yang memindahkan catatan ke Ditutup di Asal | §5 Grup F · `docs/prd/05-pemindahan-aset.md` | 8 | — | `Terbuka` | Blueprint v2.0 menulis pemicu "Ditutup di Asal" sebagai akibat unggah BA Hibah final, dibaca dari urutan langkah PRD-05, dan mencatat tindakan pemulihan sebagai catatan terbuka di SCR-F11 |
| U-99 | Major | `Sekarang` | Kode dua huruf pada Indikator Tenant Aktif (`text-ground` di atas warna tenant) tidak memenuhi kontras AA: SY 3,76:1, JP 3,52:1, AG 3,35:1, seluruhnya di bawah 4,5:1 — akar yang sama juga mengenai kelas Tombol utama `bg-accent text-ground` (3,76:1) | `FOUNDATION.md` §5 · §9 | 9 | 10 | `Ditutup` | Diputuskan pemilik proyek 22 September 2026 (sesi 10), setelah mock visual dua opsi dibandingkan di Figma: ukuran huruf dinaikkan ke ambang teks besar AA (≥18,67px tebal) — kode tenant 13px→20px, Tombol utama text-sm→20px — bukan mengubah warna. Ketiga rasio di atas sudah lolos ambang 3:1 untuk teks besar tanpa perubahan warna apa pun. `FOUNDATION.md` §5 diperbarui, komponen Indikator Tenant Aktif (Figma) sudah diperbaiki |
| U-100 | Minor | `Nanti` | Label teks chip Kanal 2 untuk kedua varian (Terlambat Dikembalikan, Tertahan) tidak ditetapkan dokumen mana pun — Penanda Kondisi Transaksi digambar dengan label tetap nama kondisi induk, dibedakan hanya lewat bentuk (ikon + garis tepi accent-700), sehingga kata "Terlambat Dikembalikan" dan "Tertahan" tidak pernah muncul sebagai teks | PRD-02 · `lang/id/ui.condition.*` | 9 | — | `Ditutup` _(sebagian, 20 Oktober 2026)_ | Ditemukan saat menggambar varian Kanal 2 di Figma sesi 9; dibaca harfiah dari kalimat PRD-02 "menyandang satu chip ... dalam varian terlambat" sebagai pembenaran sementara, tapi tidak dinyatakan eksplisit |
| U-101 | Minor | `Nanti` | SCR-H03 tidak merinci isi Kartu Hasil Scan versi Portal Vendor; Blueprint hanya menulis "keranjang aset" tanpa menyatakan apakah Kanal 1 dan Kanal 2 ikut tampil ke vendor | §5 Grup H · `docs/prd/07-mitra-po-pemeliharaan.md` | 9 | — | `Ditutup` | Diputuskan pemilik proyek 22 September 2026: varian Portal Vendor digambar TANPA Kanal 1 dan Kanal 2 — hanya foto, nomor aset, nama, dan slot aksi, sejalan N-04/NFR-05. Digambar dengan saklar hidup-mati per elemen sehingga mudah diubah bila PRD-07 kelak memutuskan lain. Komponen Kartu Hasil Scan (Figma, sesi 9) sudah mengikuti ini |

### Rekapitulasi

_(Diperbarui 21 September 2026, sesi 8.)_

| Tingkat | Terbuka | Dalam Tinjauan | Ditunda | Ditutup | Ditolak | Total |
|---|---:|---:|---:|---:|---:|---:|
| Blocking | 0 | 0 | 0 | 1 | 0 | 1 |
| Major | 3 | 0 | 1 | 53 | 0 | 57 |
| Minor | 4 | 0 | 0 | 39 | 0 | 43 |
| **Total** | **7** | **0** | **1** | **93** | **0** | **101** |

Menurut Urgensi Fase: `Sekarang` 26 · `Nanti` 75.

_(Diperbarui 22 September 2026, sesi 9.)_ Tiga temuan baru lahir saat membangun design system dan lima komponen bersama di Figma: **U-99** (kontras AA kode tenant dan tombol utama, Terbuka), **U-100** (label teks varian Kanal 2 tidak ditetapkan, Terbuka), **U-101** (isi Kartu Hasil Scan Portal Vendor, Ditutup lewat keputusan pemilik proyek pada sesi yang sama).

_(Diperbarui 22 September 2026, sesi 10.)_ **U-99 ditutup**: pemilik proyek memilih menaikkan ukuran huruf (bukan menggelapkan warna aksen) setelah membandingkan mock visual dua opsi di Figma — lihat Catatan Penutupan U-99 di §6 dan §9 di bawah.

**U-02 ditutup** lewat H-20 (diputuskan sebelum sesi 8, dieksekusi resmi sesi 10 sesuai jadwal keputusan itu) — lihat Catatan Penutupan U-02 di §6. Tidak ada temuan baru lahir dari pekerjaan Figma sesi 10 (Grup A/B/M, 17 layar, dua kerangka aplikasi) — tidak ada pertentangan dokumen yang ditemukan (ST-12 tidak terpicu). Satu perbaikan teknis murni Figma dicatat di catatan serah-terima sesi 10, bukan di register ini: kesalahan pengikatan variabel `lineHeight` pada gaya teks `Teks/Body` (unit terpaksa PIXELS saat variabel diikat ulang, bukan PERCENT yang dimaksud) — bukan cacat isi `FOUNDATION.md`, murni perilaku API Figma, diperbaiki di tempat.

Yang masih `Terbuka` setelah sesi 8: **U-02** (prototipe Grup A+B hilang, ditutup di sesi 10 lewat H-20), **U-14** (tema gelap, menunggu ADR-0009), **U-32** (dasar OCR, menunggu keputusan tertunda ROADMAP §9 butir 4.11), **U-63** (angka pemakaian master per tenant, menunggu pengecualian tertulis di PRD-01 dan PRD-10), serta tiga temuan baru sesi 8: **U-96**, **U-97**, **U-98**. **U-60** tetap `Ditunda` (hibah keluar organisasi); kedua cacat Blueprint-nya — judul Grup J dan klaim cakupan §10.2 — sudah dibetulkan di v2.0.

---

## 5. Kemajuan sepuluh sesi

Pembagian cakupan **disetujui pemilik proyek 13 September 2026**, menutup Q-A1 dari sesi 1.
Sesi 1–8 mengerjakan dokumen; sesi 9–10 mengerjakan Figma.

| Sesi | Cakupan | Status | Temuan yang lahir |
|---|---|---|---|
| 1 | Ekstraksi `.docx`, matriks silang 114 layar, rangka register temuan | Selesai | U-01, U-02, U-03 |
| 2 | §0–§4 — batasan K-01…K-10, persona, IA, navigasi global | Selesai | U-04 s/d U-17 |
| 3 | Grup A, B, C, D — 27 layar | Selesai | U-18 s/d U-34 |
| 4 | Grup E, F, G, H — 38 layar | Selesai | U-35 s/d U-55 |
| 5 | Grup I, J, K, L — 40 layar | Selesai | U-56 s/d U-69 |
| 6 | Grup M, N — 9 layar + lubang riwayat akun | Selesai | U-70 s/d U-84 |
| 7 | §6–§10 sebagai satu kesatuan | Selesai | U-85 s/d U-95 |
| 8 | Tulis Blueprint v2.0 utuh + §11 untuk Figma | Selesai | U-96, U-97, U-98 |
| 9 | Figma: design system + 5 komponen bersama | Selesai | U-99, U-100, U-101 |
| 10 | Figma: Grup A, B, M + penutupan | Selesai | — (U-02 ditutup lewat H-20) |

Jumlah layar per sesi 3–6 saat audit berjalan: 27 + 38 + 40 + 9 = **114**.

_(Diperbarui 21 September 2026.)_ Blueprint v2.0 memuat **120 layar**: 114 ditambah delapan layar baru (SCR-A08, A09, A10, F11, F12, F13, G15, I16) dikurangi dua yang dilebur atau menjadi dialog (SCR-F07, SCR-F10). Angka 120 cocok dengan `docs/design/UIB_COVERAGE.md`, yang sejak tanggal itu dibangkitkan dari `docs/design/UI_BLUEPRINT.md`.

---

## 6. Temuan

### U-01 — Label versi dokumen bertentangan dengan dirinya sendiri

**Tingkat:** Minor · **Sesi:** 1 · **Status:** `Ditutup`

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Nama berkas | `UI_Blueprint_Inventaris_v9_5_UIB_v1_**1**.docx` |
| Header di dalam dokumen, baris 1 | "UI/UX BLUEPRINT — **UIB v1.0**" |
| Baris penutup dokumen | "Akhir UI Blueprint **UIB v1.0**." |
| `docs/INDEX.md` § UI / UX | "nama berkas UI Blueprint memakai `v1_1`, tapi header internal dokumen menulis 'UIB v1.0'. Belum diklarifikasi mana yang benar" |
| `docs/CONTEXT_VALIDATION_CONFLICTS.md` C12 | Berstatus **Closed** — tetapi yang ditutup hanyalah *pencatatan* konfliknya di `INDEX.md`, bukan pertanyaannya |

**Kutipan**

> Akhir UI Blueprint UIB v1.0. Blueprint ini tidak mengubah satu pun Business Rule,
> Functional Requirement, Role, aturan Tenant, maupun lifecycle pada Master Requirement v9.5.

**Akibat**

Dokumen tidak dapat dirujuk dengan satu nama. Sepanjang sepuluh sesi ini, setiap temuan
menyebut "Blueprint versi berapa" — dan jawabannya sekarang ada dua. Bila kelak lahir
revisi, tidak ada dasar untuk menentukan apakah revisi itu v1.1 atau v1.2.

**Yang perlu diputuskan pemilik proyek**

Label mana yang berlaku, `v1.0` atau `v1.1`, dan apakah label itu ditulis ulang di dokumen
hasil audit atau dibiarkan apa adanya sebagai jejak sejarah.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-3), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-02 — Blueprint kini satu-satunya pemegang spesifikasi layar

**Tingkat:** Major · **Sesi:** 1 · **Status:** `Ditutup`

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| `docs/CONTEXT_VALIDATION_CONFLICTS.md` C9 | `Grup A+B - Shell, Login, Dashboard.dc.html` — "Prototipe yang disetujui — precedence peringkat 5 menurut §2" — tercatat **tidak ada di repositori** |
| `docs/CONTEXT_VALIDATION_CONFLICTS.md`, Catatan 10 September 2026 | Prototipe itu dipastikan **gap permanen** atas keputusan eksplisit pemilik proyek |
| `docs/handoff/2026-09-10-checkpoint-2.6.md` §3 no. 6 | "Prototipe SCR-A01 yang hilang ditutup sebagai gap permanen; layar dibangun dari `FOUNDATION.md`" |
| `docs/INDEX.md` § Source of Truth Priority | UI/UX Blueprint berperingkat **3**, di atas Design Foundation (5) dan Design History (6) |

**Kutipan**

> Berkas itu tidak ada di repo, tidak ditemukan di Claude Design, dan tidak dapat dipulihkan.
> Layar SCR-A01 karena itu dibangun dari `docs/design/FOUNDATION.md` […] ditambah tata letak
> auth bawaan starter kit yang sudah memenuhinya.

**Akibat**

Ini bukan cacat pada Blueprint, melainkan **kondisi yang berlaku sepanjang audit** dan alasan
audit ini ada. Dengan prototipe hilang, tidak ada lagi dokumen kedua yang dapat dipakai untuk
memeriksa silang bentuk layar. `FOUNDATION.md` menjawab pertanyaan visual — token warna,
tipografi, densitas, target sentuh — tetapi **tidak** menjawab pertanyaan struktural: layar
apa saja yang ada, elemen fungsional apa yang wajib, state apa yang harus tersedia, role mana
yang melihat apa. Untuk seluruh pertanyaan itu, Blueprint berdiri sendiri tanpa pembanding.

Konsekuensi kerja untuk sembilan sesi berikutnya:

1. Setiap kesenjangan di Blueprint adalah kesenjangan yang **tidak tertutup di tempat lain**.
   Tidak ada gunanya menunda dengan alasan "mungkin ada di prototipe".
2. Alat uji satu-satunya adalah dokumen di luar jalur desain: MRD v9.5, PRD, ADR, ROADMAP.
   Itulah sebabnya sesi audit memeriksa Blueprint **terhadap** dokumen-dokumen itu.
3. Bila berkas prototipe suatu saat ditemukan, ia diperlakukan sebagai bahan tinjauan —
   bukan perintah membongkar layar yang sudah berjalan (keputusan 10 September 2026).

**Yang perlu diputuskan pemilik proyek**

Apakah temuan ini ditutup di sesi 10 sebagai kondisi yang sudah dipahami dan diterima, atau
dibiarkan `Terbuka` permanen sebagai pengingat tetap di kepala register.

**Catatan Penutupan:** Diputuskan pemilik proyek sebelum sesi 8 (H-20, 16 September 2026), ditutup resmi di register 22 September 2026 (sesi 10) sesuai jadwal keputusan itu. Kondisi diterima sebagaimana adanya: prototipe Grup A+B tetap hilang permanen, Blueprint (`docs/design/UI_BLUEPRINT.md` v2.0) tetap satu-satunya pemegang spesifikasi layar, diperiksa terhadap MRD/PRD/ADR/ROADMAP seperti sudah dijalankan sesi 2–10.

**Catatan Penutupan:** —

---

### U-03 — §11 masih tertuju ke Google Stitch

**Tingkat:** Minor · **Sesi:** 1 · **Status:** `Ditutup`

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §11, judul | "Catatan Penyerahan ke Google Stitch" |
| Blueprint, baris 6 header | "Step 1 dari tahap UI/UX Design — bahan pembuatan screen di Google Stitch" |
| Blueprint §11, ST-01 | "Pakai ID SCR-xNN sebagai nama frame" |
| Keputusan pemilik proyek, 10 September 2026 | Sasaran penyerahan pindah ke **Figma**; dikerjakan di sesi 9 dan 10 |

**Kutipan**

> ST-01 · Pakai ID SCR-xNN sebagai nama frame · Menjaga jejak ke Section 7–10 saat desain
> berkembang

**Akibat**

Enam butir ST-01…ST-06 adalah saran yang terikat pada satu alat tertentu. Sebagian isinya
tidak bergantung alat sama sekali — ST-04 (lima komponen bersama dibuat lebih dulu) dan
ST-05 (satu screen satu susunan aksi) berlaku di alat mana pun — sedangkan sebagian lagi
memang bicara Stitch. Selama §11 belum ditinjau, dokumen hasil audit akan mengarahkan
pembacanya ke alat yang tidak dipakai lagi.

Catatan cakupan: nomor `ST-` **dipertahankan identik** meski isinya kelak ditulis ulang,
sesuai aturan penomoran §2.

**Yang perlu diputuskan pemilik proyek**

Apakah §11 ditulis ulang untuk Figma, dipertahankan apa adanya sebagai jejak sejarah dengan
catatan "usang", atau dipecah — butir yang bebas alat dipertahankan, butir khas Stitch
dipindah ke lampiran. Keputusan ini jatuh tempo di sesi 9, bukan sekarang.

**Catatan Penutupan:** Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-04 — Pemilihan Tenant: simpul wajib di §3, dilompati di §6 UF-01

**Tingkat:** Blocking · **Urgensi Fase:** Sekarang · **Sesi:** 2 · **Status:** `Ditutup` · **Lintas-seksi:** §3 ↔ §6 (sesi 7 selesai)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §3, kalimat pembuka | "Tidak ada simpul di atas tenant selain Pemilihan Tenant" |
| Blueprint §3, pohon navigasi | `[LOGIN] └── [PEMILIHAN TENANT] └── ═══ APLIKASI (satu tenant aktif) ═══` — satu jalur, tanpa cabang |
| Blueprint §6 UF-01, baris 494 salinan provenance | "punya 1 tenant → langsung SCR-B01 Dashboard (tenant tersebut)" — **dikoreksi sesi 3**: kalimat ini berada di §6, bukan §5 |
| Blueprint §5, SCR-A02 | "Memilih satu tenant aktif setelah login" — tanpa syarat jumlah tenant |
| Blueprint §5, Grup A | Tidak memuat alur percabangan apa pun; seluruh grup hanya tabel elemen per layar |
| MRD v9.5 FR-21, tahap 3 | "Sistem menampilkan daftar tenant tempat ia memiliki role" — tanpa syarat jumlah |
| `docs/prd/10-multi-tenant-user-akses.md` FR-21, tahap 3 | "Pengguna masuk · Sistem tampilkan daftar tenant tempat ia punya role" |
| `docs/ROADMAP.md` §20 | Checkpoint 2.6 Tenant Selection — "**Berikutnya dikerjakan**" |

**Kutipan**

> SCR-A01 Login └─ berhasil ├─ punya 1 tenant → langsung SCR-B01 Dashboard (tenant tersebut) └─ punya >1 tenant → SCR-A02 Pemilihan Tenant → SCR-B01 Dashboard

**Akibat**

Dua bagian Blueprint memberi jawaban berbeda untuk pertanyaan yang sama: apakah pengguna bertenant tunggal melihat SCR-A02. §3 menggambarkannya sebagai simpul yang selalu dilewati; §6 UF-01 melompatinya. MRD dan PRD menulis tahap 3 tanpa syarat, jadi pelompatan itu bukan penerjemahan struktural melainkan aturan tambahan — persis yang dilarang Blueprint sendiri di §0.

Ini satu-satunya temuan sesi ini yang mengenai checkpoint yang sedang dikerjakan. Checkpoint 2.6 Tenant Selection membangun SCR-A02 dan pengalihan setelah login. Memilih salah satu bacaan tanpa keputusan berarti mengarang aturan (ROADMAP §22).

**Tambahan bukti — sesi 3, 15 September 2026**

Sisi §5 sudah diperiksa, dan hasilnya mengubah alamat temuan ini, bukan isinya. §5 Grup A **tidak memuat percabangan itu sama sekali** — tidak ada alur di sana, hanya tabel elemen per layar. Kalimat "punya 1 tenant → langsung SCR-B01" berada di §6 UF-01, baris 494 salinan provenance. Baris Sumber dan kolom Bagian sudah dibetulkan; pemeriksa sisi seberang berpindah dari sesi 3 ke sesi 7, yang memegang §6.

Pertentangannya tidak berkurang: §3 tetap menaruh Pemilihan Tenant sebagai simpul tunggal, MRD FR-21 tahap 3 tetap tanpa syarat, dan checkpoint 2.6 tetap terhalang.

**Tambahan bukti — sesi 7, 16 September 2026**

Sisi §6 sudah diperiksa. Pertentangannya ternyata juga ada **di dalam §6 sendiri**.

| Tempat | Yang tertulis |
|---|---|
| Blueprint §6 UF-01, baris 494 | "punya 1 tenant → langsung SCR-B01 Dashboard (tenant tersebut)" |
| Blueprint §6 UF-14, baris 600 | "pengguna login → SCR-A02 melihat hanya tenant yang punya baris role" — tanpa syarat jumlah tenant |
| MRD v9.5 FR-21, tabel Alur Pembuatan Pengguna di `.docx`, tahap 3 dan 4 | "Sistem menampilkan daftar tenant tempat ia memiliki role" · "Satu sesi memiliki satu tenant aktif" |
| Blueprint §4.1, Top Bar tengah | "Bila pengguna hanya punya satu tenant, indikator tetap tampil tetapi tidak dapat diklik" — mengatur Tenant Switcher, bukan Pemilihan Tenant |

UF-14 (alur membuat pengguna dan memberi akses) mengikuti alur resmi MRD tahap demi tahap. Alur itu membawa pengguna yang baru dibuat ke Pemilihan Tenant **tanpa syarat**. Jadi pohon navigasi §3, UF-14, MRD, dan PRD-10 sepakat, dan UF-01 satu-satunya tempat yang memuat pelompatan. Kalimat §4.1 tentang pengguna bertenant tunggal tidak memihak siapa pun: ia hanya mengatur indikator di bilah atas setelah pengguna sudah berada di dalam aplikasi.

**Keputusan pemilik proyek — 16 September 2026 (G-1)**

Pengguna yang hanya punya satu tenant **tetap melewati SCR-A02 Pemilihan Tenant**.

Alasannya: bacaan ini sudah dipegang §3, UF-14, MRD FR-21 tahap 3, dan PRD-10. Bacaan ini tidak menambah aturan, jadi PRD dan ADR tidak perlu diubah. Konsekuensi yang diterima: pengguna bertenant tunggal mengklik satu kali lebih banyak setelah masuk.

Akibatnya, **checkpoint 2.6 Tenant Selection tidak lagi terhalang**. Yang tersisa: sesi 8 menulis ulang UF-01 dan menghapus cabang "punya 1 tenant".

Tingkat tetap Blocking, karena Tingkat menilai beratnya pertentangan dokumen, bukan fase. Status tetap `Terbuka` sampai UF-01 ditulis ulang. Polanya sama dengan U-58, yang sudah diputuskan tetapi belum ditutup.

**Yang perlu diputuskan pemilik proyek**

Apakah pengguna yang hanya punya satu tenant tetap melewati SCR-A02, atau langsung mendarat di Dashboard. Bila jawabannya "langsung mendarat", PRD-10 tahap 3 yang diubah lebih dulu, lalu ADR baru — bukan Blueprint (§0).

**Catatan Penutupan:** Diputuskan 16 September 2026 (G-1): pengguna bertenant tunggal tetap melewati SCR-A02, sehingga checkpoint 2.6 tidak lagi terhalang. Belum ditutup: UF-01 ditulis ulang sesi 8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-05 — Kolom "Yang TIDAK Boleh Muncul" bertentangan dengan matriks kewenangan

**Tingkat:** Major · **Urgensi Fase:** Nanti · **Sesi:** 2 · **Status:** `Ditutup` · **Lintas-seksi:** §1 ↔ §7 (sesi 7 selesai), Grup G/I/J/L (sesi 4 dan sesi 5 selesai)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §1, P-01 Admin | Yang TIDAK Boleh Muncul: "Halaman kerja vendor; layar sesi audit sebagai pelaksana lapangan" |
| Blueprint §1, P-03 Sie Sarpras | Yang TIDAK Boleh Muncul: "Sesi kerja vendor; persetujuan usulan vendor; periode audit; penghapusan; master data" |
| MRD v9.5 Section 8 | "Jalankan sesi audit" — Admin ✓ |
| `docs/prd/10-multi-tenant-user-akses.md` | "Jalankan sesi audit" Admin ✓ · "TTD BA Penghapusan" Sarpras ✓ · "Penggantian aset" Sarpras ✓ |
| Blueprint §7 | SCR-I04 s/d SCR-I10 — Admin ✓ · SCR-J03 Cetak BA Penghapusan — Sarpras ✓ · SCR-J05, SCR-J06 — Sarpras ✓ · SCR-L01 Master Kategori — Sarpras `L` |
| Blueprint §7, AC-07 | "Nilai `L` tetap berarti screen dirender. Nilai `—` berarti screen dan menunya tidak dirender" |

**Kutipan**

> Tabel padat data, form panjang, wizard impor, umpan balik validasi yang rinci | Halaman kerja vendor; layar sesi audit sebagai pelaksana lapangan

**Akibat**

Kolom "Yang TIDAK Boleh Muncul" dibaca bersama K-04 dan N-01 sebagai perintah menyembunyikan. Untuk dua persona, perintah itu menyembunyikan layar yang matriks berikan:

- **Admin.** MRD Section 8 dan PRD-10 sama-sama memberi Admin "Jalankan sesi audit" ✓, dan §7 Blueprint sendiri merender SCR-I04 s/d SCR-I10 penuh untuk Admin. Kualifikasi "sebagai pelaksana lapangan" tidak punya padanan di matriks mana pun — matriks tidak mengenal peran lapangan versus meja.
- **Sie Sarpras.** "Penghapusan" disembunyikan, padahal Sarpras menandatangani BA Penghapusan dan §7 memberinya SCR-J03 ✓. "Master data" disembunyikan, padahal §7 memberi `L` yang menurut AC-07 tetap dirender.

Bacaan yang tidak mengarang aturan sudah tersedia: `docs/INDEX.md` § Source of Truth Priority menaruh PRD di peringkat 2 dan Blueprint di peringkat 3, jadi matriks menang. Yang belum ada adalah keputusan apakah kolom ini diperbaiki atau dinyatakan bukan perintah wewenang.

**Tambahan bukti — sesi 4, 15 September 2026**

Sisi Sarpras pada Grup G diperiksa. §1 P-03 melarang "sesi kerja vendor" dan "persetujuan usulan vendor" muncul bagi Sarpras. §7 mematuhinya pada tiga layar — SCR-G09, SCR-G10, dan SCR-G11 seluruhnya `—` bagi Sarpras — tetapi tidak pada yang keempat:

| Layar | Sarpras di §7 | Isinya |
|---|---|---|
| SCR-G09 Kelola Sesi Kerja Vendor | `—` | Cocok dengan §1 |
| SCR-G10 Usulan Status Vendor | `—` | Cocok dengan §1 |
| SCR-G11 Daftar Tindak Lanjut | `—` | Cocok dengan §1 |
| **SCR-G14 Hasil Crosscheck Sesi Vendor** | **`L`** | Hasil sesi kerja vendor: jam mulai & jam selesai per aset, daftar aset bercatatan URGENT |

Menurut AC-07, `L` tetap berarti layar dirender. Jadi layar yang isinya hasil sesi kerja vendor dirender bagi persona yang §1 nyatakan tidak boleh melihat sesi kerja vendor.

Pola yang sama dengan Admin pada sesi audit: kolom persona menyembunyikan, matriks merender. Sisi penghapusan dan master data tetap jatah sesi 5.

**Tambahan bukti — sesi 5, 15 September 2026**

Sisi penghapusan dan master data diperiksa. §1 P-03 melarang keduanya muncul bagi Sarpras; §7 merender keenam belasnya:

| Layar | Sarpras di §7 | Yang §1 larang |
|---|---|---|
| SCR-J03 Cetak BA Penghapusan | `✓` | "penghapusan" |
| SCR-J05 Penggantian Aset | `✓` | "penghapusan" |
| SCR-J06 Pelepasan Komponen Tipe B | `✓` | "penghapusan" |
| SCR-J02 Daftar Proses Penghapusan | `L` | "penghapusan" |
| SCR-L01, L07, L09, L10, L11, L12 | `L` | "master data" |
| SCR-I01, I03, I11, I14 | `L` | "periode audit" |

Yang menentukan: MRD Section 8 memihak §7, bukan §1. Dua barisnya memberi Sarpras `✓` — "Tanda tangan BA Penghapusan" dan "Penggantian aset" — dan BR-26 menjadikan Sie Sarpras salah satu dari empat penandatangan wajib BA Penghapusan. Jadi §1 melarang persona melihat dokumen yang ia sendiri wajib tandatangani.

Untuk master data, larangannya ditulis polos: "master data", tanpa kata "kelola". Bandingkan §1 P-02 Inventaris, yang menulis "kelola master Mitra/Donatur" — rumusan yang `L` masih dapat penuhi karena `L` hanya baca. Rumusan P-03 tidak menyediakan celah itu.

Dengan ini ketiga sisi U-05 sudah punya buktinya: Grup G (sesi 4), penghapusan dan master data (sesi 5). Sisi Admin pada sesi audit tetap jatah sesi 7.

**Tambahan bukti — sesi 7, 16 September 2026**

Sisi Admin pada sesi audit sudah diperiksa. Ini sisi keempat dan terakhir.

| Tempat | Yang tertulis |
|---|---|
| MRD v9.5 Section 8, baris 2992 | "Jalankan sesi audit" — Admin ✓, Inventaris ✓, Auditor ✓ |
| `docs/prd/10-multi-tenant-user-akses.md`, baris 62 | Sama |
| `database/seeders/RolePermissionSeeder.php` | Kapabilitas `audit.execute` diberikan kepada `admin`, `inventaris`, dan `auditor` |
| Blueprint §7 | SCR-I04 s/d SCR-I10 dan SCR-I15 — Admin ✓ |
| Blueprint §2, P-01 Admin | Delapan tugas. Satu-satunya tugas audit: "Membuka Periode Stock Opname — SCR-I02". Tidak ada tugas menjalankan sesi |
| Blueprint §6 UF-11 | "SCR-I05 Sesi Audit Ruangan (Auditor)" |

Matriks MRD, PRD-10, isi seed di repositori, dan §7 sama-sama memberi Admin wewenang menjalankan sesi audit. §2 dan UF-11 tidak menyebut Admin sebagai pelaksana, tetapi keduanya tidak melarang. §2 hanya memuat tugas utama, dan UF-11 menyebut pelaku yang lazim. Jadi hanya §1 yang menyembunyikan, dan kualifikasi "sebagai pelaksana lapangan" tetap tidak punya padanan di dokumen mana pun.

Dengan ini **keempat sisi U-05 sudah punya buktinya**: Grup G (sesi 4), penghapusan dan master data (sesi 5), dan sesi audit (sesi 7). Yang tersisa hanya keputusan (a) atau (b) di bawah, jatuh tempo sesi 8.

**Yang perlu diputuskan pemilik proyek**

Apakah kolom "Yang TIDAK Boleh Muncul" diperlakukan sebagai (a) sumber aturan wewenang yang harus diselaraskan dengan matriks, atau (b) catatan kebutuhan persona yang tidak mengikat, dengan §7 sebagai satu-satunya sumber render. Penulisan ulangnya jatuh tempo sesi 8.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-2), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-06 — "Tugas Saya" tidak punya tempat di shell desktop

**Tingkat:** Major · **Urgensi Fase:** Sekarang · **Sesi:** 2 · **Status:** `Ditutup`

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §4.3, N-05 | "Pekerjaan yang dapat digantung (draft aset, sesi audit) selalu punya jalan kembali dari 'Tugas Saya'" |
| Blueprint §4.2 | Bottom Navigation 5 slot: "Dashboard · Aset · SCAN · Tugas Saya · Menu Lainnya" |
| Blueprint §4.1 | Sidebar kiri: "13 grup menu Section 3, hanya grup yang role-nya berwenang" |
| Blueprint §3 | Tiga belas grup, tidak satu pun bernama Tugas Saya |
| Blueprint §5 | SCR-B02 Tugas Saya ada sebagai layar tersendiri |
| `docs/INDEX.md` § In Scope | SCR-B02 Tugas Saya masuk Phase 2 |
| `docs/ROADMAP.md` §7 2.7 Desktop | "system identity · persistent tenant indicator · server-authorized sidebar · global search shell · notification control · profile control" — tanpa Tugas Saya |
| `docs/ROADMAP.md` §20 | Checkpoint 2.12 Tugas Saya |

**Kutipan**

> N-05 · Pekerjaan yang dapat digantung (draft aset, sesi audit) selalu punya jalan kembali dari "Tugas Saya" · FR-05, FR-16 tahap 2

**Akibat**

N-05 mengikat seluruh 114 layar, tetapi jalan masuk yang diwajibkannya hanya ada di ponsel. Sidebar desktop berisi tiga belas grup Section 3, dan Tugas Saya bukan salah satunya. ROADMAP §7 2.7 mendaftar isi shell desktop dan juga tidak memuatnya, jadi ini bukan kekhilafan satu dokumen.

Akibat praktisnya jatuh pada persona yang justru paling butuh: P-01 Admin memakai laptop/desktop dan memegang draft impor; P-03 Sie Sarpras memegang PO menunggu unggah TTD. Keduanya tidak punya jalan ke SCR-B02 di perangkat utamanya.

Menambahkan tautan dari Dashboard atau membuat grup ke-14 sama-sama akan menjadi aturan karangan. Prototipe yang bisa menjawab bentuknya sudah hilang permanen (U-02).

**Tambahan bukti — sesi 3, 15 September 2026**

Kewajiban desktopnya dinyatakan Blueprint sendiri di dua tempat lain. §7 memberi SCR-B02 kepada tujuh role — `✓` bagi Admin, Inventaris, Sarpras, Auditor; `L` bagi Bendahara, Sekretariat, Romo. §8 menaruhnya pada prioritas **Both**, yang didefinisikan "Dipakai serius di kedua perangkat — dua tata letak yang sama matangnya, bukan satu yang diperkecil". Sebuah layar yang wajib matang di desktop tetap tidak punya satu pun jalan masuk di §3 maupun §4.1.

**Yang perlu diputuskan pemilik proyek**

Di mana Tugas Saya masuk pada shell desktop: grup sidebar tersendiri, blok tetap di Dashboard, kendali pada Top Bar, atau memang sengaja hanya ada di ponsel. Berlaku untuk checkpoint 2.9 Application Shell dan 2.12.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-10), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-07 — Pencarian global hanya ada di desktop

**Tingkat:** Minor · **Urgensi Fase:** Sekarang · **Sesi:** 2 · **Status:** `Ditutup`

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §4.1 | Top Bar kanan: "Pencarian global (nomor aset / nama barang) · Lonceng notifikasi + jumlah · Menu profil" |
| Blueprint §4.2 | Header: "Tombol menu · Chip Tenant Aktif (selalu tampil) · Lonceng notifikasi" |
| Blueprint §3 | Tidak ada simpul pencarian di tiga belas grup |
| Blueprint §1, P-05 Sekretariat | Kebutuhan UI Utama: "Pusat notifikasi, daftar laporan, pencarian aset" |
| `docs/ROADMAP.md` §7 2.7 | "global search shell" hanya di daftar Desktop |

**Kutipan**

> Header | Tombol menu · Chip Tenant Aktif (selalu tampil) · Lonceng notifikasi

**Akibat**

Pencarian global tidak punya rumah di ponsel dan tidak punya simpul di §3, jadi Drawer "Menu Lainnya" pun tidak dapat memuatnya. Di lapangan, pencarian berdasarkan nama barang berbeda maksud dari memindai QR: QR menuntut stiker yang terbaca, pencarian tidak.

Ini bukan pertentangan — Blueprint dan ROADMAP sepakat pencarian hanya desktop — melainkan lubang yang belum pernah dinyatakan sebagai keputusan.

**Yang perlu diputuskan pemilik proyek**

Apakah ketiadaan pencarian global di ponsel memang disengaja (SCAN dianggap cukup untuk lapangan), atau perlu ditambahkan ke header ponsel. Bila disengaja, sebaiknya dinyatakan agar sesi berikutnya tidak menemukan ulang.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-13), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-08 — Notifikasi dan Profil muncul di dua kanal sekaligus

**Tingkat:** Minor · **Urgensi Fase:** Sekarang · **Sesi:** 2 · **Status:** `Ditutup`

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §3, simpul 13 | "13. NOTIFIKASI · PROFIL" — satu dari tiga belas grup |
| Blueprint §4.1, Sidebar kiri | "13 grup menu Section 3, hanya grup yang role-nya berwenang" |
| Blueprint §4.1, Top Bar kanan | "Lonceng notifikasi + jumlah · Menu profil" |
| `docs/design/DESIGN_HISTORY.md` §5 | "the bell pointed at SCR-B02; it belongs to SCR-N03 — two different screens with different purposes" |

**Kutipan**

> Sidebar kiri | 13 grup menu Section 3, hanya grup yang role-nya berwenang | Grup tanpa wewenang tidak dirender sama sekali

**Akibat**

Dibaca harfiah, sidebar desktop memuat grup 13 NOTIFIKASI · PROFIL sekaligus Top Bar memuat lonceng dan menu profil — dua jalan ke tujuan yang sama, dan dua tempat yang harus dijaga konsisten. Blueprint tidak menyatakan mana yang berlaku.

Catatan sejarah menunjukkan area ini pernah salah tunjuk sekali: pada prototipe yang kini hilang, lonceng mengarah ke SCR-B02, bukan SCR-N03.

**Tambahan bukti — sesi 6, 15 September 2026**

Grup N menambah lapis ketiga pada penggandaan yang sama, kali ini di kulit ponsel. §4.2 memberi header ponsel sebuah lonceng notifikasi, dan pada saat yang sama mengisi slot "Tugas Saya" di bar bawah dengan notifikasi bagi Bendahara, Sekretariat, dan Romo. Bagi ketiga role itu bar bawah dan header menuju tempat yang sama — SCR-N03 Pusat Notifikasi — dari dua tombol yang berjauhan di satu layar yang sama. Sisi SCR-B02-nya tercatat di U-25.

Simpul 13 juga terbukti tidak lengkap, bukan sekadar berganda. SCR-N04 Pengaturan Notifikasi tidak punya simpul maupun anak simpul di §3, sementara simpul 11 Master Data dipecah lengkap menjadi delapan anak simpul — jadi ketiadaan pemecahan pada simpul 13 bukan gaya penulisan. Dicatat tersendiri sebagai U-84 karena mendesak lebih dulu: penyusun menu di checkpoint 2.9 menyusun sidebar dari simpul §3.

**Yang perlu diputuskan pemilik proyek**

Apakah sidebar desktop memuat dua belas grup (13 diangkat seluruhnya ke Top Bar), atau tiga belas grup dengan Top Bar sebagai jalan pintas. Berlaku untuk checkpoint 2.9 dan `MenuBuilder`.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-12), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-09 — Bentuk tiga kanal hanya "disarankan", bukan diwajibkan

**Tingkat:** Major · **Urgensi Fase:** Sekarang · **Sesi:** 2 · **Status:** `Ditutup`

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §4.4, judul kolom | "Bentuk yang **Disarankan**" |
| Blueprint §4.4, kalimat pembuka | "Ini penerapan langsung batasan K-06. Ketiga kanal tidak boleh memakai bentuk yang sama" |
| Blueprint §0, K-06 | "Status Aset dan Kondisi Transaksi … tidak boleh ditampilkan sebagai satu jenis penanda visual" |
| `docs/design/FOUNDATION.md` §4 | "`StatusBadge`, `ConditionChip`, dan `DraftBanner` adalah **tiga komponen terpisah** yang sengaja tidak berbagi kode" |
| `docs/design/FOUNDATION.md` §6 | Chip Kondisi: "Komponen terpisah bernama `ConditionChip` — jangan berbagi komponen dengan Kanal 1 (K-06)" |
| `docs/INDEX.md` § Source of Truth Priority | UI/UX Blueprint peringkat 3; Design Foundation peringkat 5 |

**Kutipan**

> Kanal | Isi | Bentuk yang Disarankan | Contoh

**Akibat**

K-06 mengikat, tetapi wujud yang menegakkannya ditulis sebagai saran. Kewajiban yang sebenarnya — badge padat, chip bergaris tepi berikon, pita selebar halaman, dan ketiganya sebagai komponen terpisah yang tidak berbagi kode — hanya dinyatakan di `FOUNDATION.md`, yang berperingkat **di bawah** Blueprint.

Akibatnya, pembaca yang taat pada urutan precedence dapat menyimpulkan bentuk boleh diganti, lalu menyatukan ketiganya jadi satu komponen dengan tiga warna. Blueprint sendiri memperingatkan hasilnya: "satu aset akan terlihat memiliki dua status sekaligus — persis pola kekacauan data sistem lama yang hendak dihapus".

**Yang perlu diputuskan pemilik proyek**

Apakah kolom §4.4 dinaikkan menjadi "Bentuk yang Diwajibkan" dan kewajiban tiga komponen terpisah ikut ditulis di Blueprint, atau §4.4 secara eksplisit menunjuk `FOUNDATION.md` §4 sebagai pemegang bentuk. Penulisan ulangnya sesi 8.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-8), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-10 — Isi Kanal 2 berbeda di tiga dokumen

**Tingkat:** Minor · **Urgensi Fase:** Nanti · **Sesi:** 2 · **Status:** `Ditutup`

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §4.4, Kanal 2 | "Dalam PO Aktif · Sedang Dipinjamkan · Terlambat Dikembalikan" |
| MRD v9.5 FR-20 § Batas Penanda | "Tiga kondisi berikut BUKAN status dan BUKAN turunan penanda": Sedang dalam Purchase Order aktif · Sedang dipinjamkan · Berupa draft belum difinalkan |
| `docs/design/FOUNDATION.md` §4 | "Isi yang mungkin: Dalam PO Aktif · Sedang Dipinjamkan · Terlambat Dikembalikan · Hasil Impor — Foto Belum Lengkap" |
| MRD v9.5 BR-126 | "Aset hasil impor yang belum berfoto ditandai khusus, agar dapat ditelusuri dan dilengkapi kemudian" |

**Kutipan**

> Kanal 2 — Kondisi Transaksi | Bukan status. Dicek terpisah. Satu aset bisa punya lebih dari satu sekaligus | Chip bergaris tepi (outline) + ikon, diletakkan pada baris berbeda dari status | Dalam PO Aktif · Sedang Dipinjamkan · Terlambat Dikembalikan

**Akibat**

Tiga daftar, tiga isi. Blueprint memindahkan draft ke Kanal 3 — itu benar dan sejalan K-08 — lalu menambahkan "Terlambat Dikembalikan", yang di MRD merupakan penanda keterlambatan pada peminjaman (BR-134, BR-158), bukan kondisi transaksi keempat. Sebaliknya penanda BR-126 "hasil impor tanpa foto" ada di `FOUNDATION.md` tetapi tidak di Blueprint.

Kolom Blueprint berjudul "Contoh", jadi ini belum tentu daftar tertutup. Tetapi karena Blueprint berperingkat di atas `FOUNDATION.md`, pembaca yang hanya membaca Blueprint akan melewatkan penanda BR-126.

**Yang perlu diputuskan pemilik proyek**

Apakah Kanal 2 punya daftar tertutup, dan bila ya, apakah isinya empat butir versi `FOUNDATION.md`. Keputusan ini juga menentukan status "Terlambat Dikembalikan": chip tersendiri, atau varian dari "Sedang Dipinjamkan".

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-21), lihat §8 · Sisi dokumen di luar Blueprint selesai 16 September 2026: `docs/prd/02-master-status-aset.md` (daftar tertutup kondisi transaksi). Tetap terbuka sampai Blueprint ditulis ulang sesi 8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-11 — "Badge padat berwarna" mengundang warna di luar fondasi

**Tingkat:** Minor · **Urgensi Fase:** Sekarang · **Sesi:** 2 · **Status:** `Ditutup`

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §4.4, Kanal 1 | "Badge padat **berwarna** di sebelah nama aset" |
| `docs/design/FOUNDATION.md` §4 | Empat kelompok badge — Aktif, Aktif — perlu perhatian, Terkunci, Keluar — diturunkan dari tiga penanda perilaku, "bukan dari daftar nama yang ditulis di kode (DD-46, BR-165)" |
| `docs/design/FOUNDATION.md` §5 | Badge aktif: `bg-neutral-900 text-ground` — netral, bukan hijau |
| `docs/design/DESIGN_HISTORY.md` §7 | "Yellow/green for warning and success — would add two colours outside the mono foundation" — _Rejected_ |
| `CLAUDE.md` § Konvensi Coding | "Fondasi desain tidak punya warna sukses" |

**Kutipan**

> Kanal 1 — Status Aset | Delapan status bawaan + status tambahan Admin. Satu aset hanya punya satu | Badge padat berwarna di sebelah nama aset

**Akibat**

Kata "berwarna" tanpa keterangan mudah dibaca sebagai satu warna per status — hijau untuk Baik, merah untuk Rusak Berat. Fondasi hanya punya tiga ramp dan tidak punya warna sukses, dan kelompok badge diturunkan dari penanda perilaku, bukan nama status. Delapan nama status yang Blueprint tulis di kolom "Contoh" memperkuat salah baca itu: yang menentukan rupa badge adalah `dihitung_aset_aktif`, `wajib_diaudit`, dan `mengunci_transaksi`, bukan nama.

Salah baca ini punya biaya nyata: status tambahan buatan Admin tidak punya nama yang dikenal kode, sehingga pemetaan berbasis nama akan gagal diam-diam pada status baru.

**Tambahan bukti — sesi 7, 16 September 2026**

Nama warna muncul lagi, kali ini di tabel state, dan menyebut warna yang tidak ada di fondasi.

| Tempat | Yang tertulis |
|---|---|
| Blueprint §9.2 SCR-C12, baris 877 | "Warning: tenggat mendekati (**kuning**) dan tenggat lewat (**merah**) dibedakan" |
| `docs/design/FOUNDATION.md`, bagian warna | Tiga ramp: netral, aksen, aksen 2. Tidak ada kuning |
| `docs/design/FOUNDATION.md` §5 | "Chip kondisi — terlambat: `border-accent-700 text-accent-700`". Keadaan lewat tenggat memakai ramp aksen, bukan merah bebas |
| `docs/design/DESIGN_HISTORY.md` §7 | Kuning dan hijau untuk warning dan sukses — _Rejected_ |

**Keputusan pemilik proyek — 16 September 2026 (G-5)**

Dicatat sebagai bukti di sini, bukan nomor baru. Alasannya: satu keputusan menutup §4.4 dan §9.2 sekaligus, yaitu "Blueprint tidak menyebut nama warna; bentuk penanda merujuk `FOUNDATION.md`".

Baris SCR-C12 milik Grup C, jadi urgensinya sendiri `Nanti`. Urgensi temuan ini tetap `Sekarang`, karena sisi §4.4-nya dipakai komponen penanda di fase berjalan.

**Yang perlu diputuskan pemilik proyek**

Apakah §4.4 Kanal 1 menyebut empat kelompok badge berbasis penanda perilaku secara eksplisit, menggantikan kata "berwarna". Penulisan ulangnya sesi 8.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-8), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-12 — Dasar K-03 dan K-04 tidak memuat kalimat batasannya

**Tingkat:** Minor · **Urgensi Fase:** Nanti · **Sesi:** 2 · **Status:** `Ditutup`

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §0, K-03 | "Tenant aktif wajib terlihat jelas dan permanen di layar" — dasar: FR-21 tahap 4 |
| MRD v9.5 FR-21, tahap 4 | "Satu sesi memiliki satu tenant aktif. Seluruh data yang ditampilkan dan seluruh aksi yang tersedia mengikuti tenant tersebut" |
| Blueprint §0, K-04 | "Menu yang tidak berwenang disembunyikan, bukan sekadar dinonaktifkan" — dasar: Section 8 |
| MRD v9.5 Section 8 | Matriks kewenangan tujuh role; tidak memuat aturan sembunyi maupun nonaktif |
| Blueprint §0, kalimat pembuka | "Seluruh isi di bawah ini adalah penerjemahan struktural dari requirement yang sudah ada" |

**Kutipan**

> K-04 | Tidak ada screen atau tombol aksi yang role-nya tidak berwenang. Menu yang tidak berwenang disembunyikan, bukan sekadar dinonaktifkan | Section 8

**Akibat**

Kedua batasan sendiri tidak dipersoalkan — keduanya sudah diadopsi hilir: K-04 lewat N-01, `FOUNDATION.md` S-01, dan ROADMAP Gate Fase 2 "unauthorized menu omission"; K-03 lewat `FOUNDATION.md` §1 Warna tenant dan S-05. Yang dipersoalkan adalah rantai rujukannya: dasar yang disebut tidak memuat kalimat yang dirujuk, sehingga §0 yang menjanjikan "penerjemahan struktural" tidak dapat diperiksa balik ke sumbernya.

Selama audit ini berjalan, setiap batasan akan diadu dengan dasarnya. Dua dari sepuluh tidak lolos pemeriksaan itu.

**Yang perlu diputuskan pemilik proyek**

Apakah K-03 dan K-04 diberi dasar yang benar-benar memuatnya (mis. BR-167 untuk K-03), dinyatakan sebagai keputusan UI dengan dasar kosong yang jujur, atau dibiarkan. Nomor K- dipertahankan identik dalam ketiga pilihan.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-9), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-13 — §0 tidak punya batasan bahasa antarmuka

**Tingkat:** Minor · **Urgensi Fase:** Sekarang · **Sesi:** 2 · **Status:** `Ditutup`

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §0 | Sepuluh batasan K-01 s/d K-10; tidak satu pun menyebut bahasa antarmuka atau sumber teksnya |
| `docs/adr/0010-bahasa-antarmuka-dan-lokalisasi.md` | Accepted — teks yang dilihat pengguna berbahasa Indonesia, sumbernya `lang/id/` |
| `CLAUDE.md` § Konvensi Coding | "Jangan menulis teks Indonesia langsung di komponen React" |
| Blueprint §4.2 | "Tugas Saya", "Menu Lainnya" — ditulis sebagai label jadi |
| Blueprint §4.4, Kanal 3 | "DRAFT — Belum Bernomor" |
| Blueprint §4.5 | "Belum bernomor", "QR terbit setelah finalisasi", "Lanjutkan Isi · Finalkan · Buang Draft" |

**Kutipan**

> Kanal 3 — Keadaan Pencatatan | Draft belum difinalkan | Pita/banner pada tingkat halaman & kartu, bukan badge kecil | DRAFT — Belum Bernomor

**Akibat**

Blueprint mendahului ADR-0010, jadi ketiadaan ini wajar. Akibatnya tetap nyata: puluhan label Indonesia tersebar di §1 sampai §4 dalam bentuk teks jadi, dan tidak ada satu baris pun yang menyatakan bahwa tempatnya di `lang/id/`. Pembangun layar yang menyalin langsung dari Blueprint melanggar ADR-0010 tanpa sadar.

Perbedaan bunyi antar dokumen sudah mulai muncul: Blueprint menulis pita draft "DRAFT — Belum Bernomor", `FOUNDATION.md` §4 menulis "DRAFT — Belum bernomor · QR terbit setelah finalisasi · Tidak dihitung pada statistik dan tidak masuk audit". Dengan teks tinggal di `lang/id/`, perbedaan semacam ini punya satu tempat penyelesaian.

**Tambahan bukti — sesi 3, 15 September 2026**

§5 Grup A–D memuat teks jadi yang sama sifatnya. Sebelas di antaranya, kata demi kata:

"Pilih Tenant" (SCR-A02) · "Berpindah tenant akan menutup pekerjaan yang sedang berjalan dan membawa Anda ke Dashboard" (SCR-A03) · "Hubungi Admin untuk mendapatkan akses" (§9.2 SCR-A02) · "Draft tidak dihitung pada statistik dan tidak masuk audit" (SCR-C02) · "menggantung >1 bulan" (SCR-C02) · "Hanya kewajiban foto yang dilonggarkan. Baris gagal tidak dipaksa masuk" (SCR-C06) · "Hasil OCR wajib dikonfirmasi sebelum disimpan" (SCR-C07) · "Nomor aset terbit permanen dan tidak pernah dipakai ulang — pastikan jumlah barang sudah dihitung" (SCR-C09) · "Penempelan stiker menjadi tanggung jawab Inventaris" (SCR-C10) · "Komponen tidak memiliki nomor & QR sendiri dan tidak dapat dipisahkan dari induk" (SCR-C13) · "Aset tanpa jadwal tidak akan muncul sebagai rekomendasi" (SCR-C15).

Seluruhnya kalimat yang dilihat pengguna, dan seluruhnya ditulis sebagai teks jadi, bukan kunci `lang/id/`. Jumlahnya akan bertambah di grup lain; sesi 4–6 tidak perlu membuka nomor baru untuk hal ini.

**Tambahan bukti — sesi 4, 15 September 2026**

§5 Grup E–H memuat teks jadi yang sama sifatnya. Sepuluh di antaranya, kata demi kata:

"Ruangan nonaktif tidak akan muncul sebagai tujuan pemindahan" (SCR-E04) · "QR ruangan berisi tautan halaman, tidak dicetak sebagai stiker" (SCR-E07) · "Nomor aset tidak berubah · Item Anak Tipe B ikut berpindah · Divisi pengelola tetap" (SCR-F02) · "Lokasi tercatat TIDAK berubah — aset hanya diberi penanda sedang dipinjamkan" (SCR-F04) · "Data tetap di tenant asal · Tenant tujuan TIDAK dapat melihat aset ini · Konfirmasi dilakukan di luar sistem" (SCR-F07) · "Sistem membuat baris pembatalan — riwayat lama tidak dihapus" (SCR-F09) · "Aset tanpa jadwal terisi tidak pernah muncul di sini" (SCR-G01) · "Satu PO memuat aset dari satu tenant dan satu vendor saja" (SCR-G04) · "Token berakhir bersama sesi" (SCR-G09) · "Usulan ini perlu persetujuan Inventaris" (SCR-H05).

Portal Vendor menambah satu pertanyaan yang belum pernah muncul di grup mana pun sebelumnya: vendor adalah pihak ketiga tanpa akun, sedangkan ADR-0010 menetapkan bahasa antarmuka Indonesia lewat `lang/id/` untuk pengguna sistem. Apakah Portal Vendor memakai berkas bahasa yang sama belum dinyatakan di dokumen mana pun — dan jawabannya menentukan apakah `lang/id/` perlu grup teks tersendiri yang dikirim ke halaman tanpa sesi pengguna.

**Tambahan bukti — sesi 5, 15 September 2026**

Grup I–L menambah dua puluh teks antarmuka berbahasa Indonesia yang ditulis sebagai teks jadi di §5, bukan sebagai kunci `lang/id/`:

| Layar | Teks |
|---|---|
| SCR-I02 | "Ruangan tertentu boleh dikecualikan" |
| SCR-I05 | "N dari M aset ter-scan" |
| SCR-I09 | "Penandaan dilakukan manual — sistem tidak menandai otomatis" |
| SCR-I11 | Label sumber "Stock Opname" |
| SCR-I12 | "Temuan tidak hilang otomatis walaupun aset terkait sudah diproses" |
| SCR-I15 | "Lokasi tetap di ruangan lama sampai ada pemindahan resmi" |
| SCR-J01 | "Aset tetap disusutkan selama proses BA berjalan" |
| SCR-J05 | "Aset lama menjadi Nonaktif (Diganti) dan tertaut ke aset baru" |
| SCR-J06 | "Status komponen menjadi Dihapus, jumlah per biji berkurang, TANPA Berita Acara" |
| SCR-K02 | "Riwayat tidak pernah ditimpa" |
| SCR-K04 | "Aset dengan nilai yang sudah diubah manual akan dilewati" · "Bendahara akan diberi tahu" |
| SCR-L02 | "Kode kategori dipakai pada nomor aset dan tidak boleh diubah setelah terpakai" |
| SCR-L03 | "Kosongkan untuk mewarisi nilai Kategori Induk" · rantai "aset > sub-kategori > kategori induk" |
| SCR-L05 | "Definisi Sub-kategori mengungguli definisi Kategori Induk" |
| SCR-L06 | "Satuan Hitung dipilih dari daftar ini, tidak diketik bebas" |
| SCR-L07 | "Sedang dalam PO, sedang dipinjamkan, dan draft BUKAN status" |
| SCR-L09 | "Hanya Mitra berperan Vendor yang memperoleh sesi kerja dan token" · "Master Mitra dikelola Admin tenant SY" |
| SCR-L10 | "Donasi anonim diperbolehkan — pengisian donatur pada aset boleh dikosongkan" |
| SCR-L13 | "Sistem memberi peringatan, bukan larangan" |
| SCR-L15 | "Kode bersifat global lintas tenant, memakai kelipatan sepuluh" |

Sebagian di antaranya panjang dan memuat nama status yang juga berasal dari master data — "Nonaktif (Diganti)", "Dihapus" — sehingga pertanyaan ADR-0010 bertambah satu lapis: nama status bawaan disemai ke basis data, sedangkan kalimat penegas yang menyebutnya tinggal di `lang/id/`. Keduanya wajib tetap sejalan.

**Tambahan bukti — sesi 6, 15 September 2026**

Grup M dan N menambah lima belas teks antarmuka berbahasa Indonesia yang ditulis sebagai teks jadi, bukan sebagai kunci `lang/id/`:

| Layar | Teks |
|---|---|
| SCR-M02 | "Akun baru belum memiliki akses ke tenant mana pun sampai diberi role" |
| SCR-M03 | "Satu baris untuk satu pasangan pengguna–tenant–role. Tidak ada pewarisan antar tenant" |
| SCR-M03 (§9.2) | "tidak ada pewarisan akses antar tenant" — peringatan tetap, bunyinya berbeda tipis dari kalimat §5 di atasnya |
| SCR-M04 | "Akses ke tenant lain tidak terpengaruh" |
| SCR-M04 | "Seluruh akses hilang. Akun tidak dihapus agar jejak riwayat tetap terbaca" |
| SCR-N01 | "seluruh laporan ter-scope pada tenant aktif" |
| SCR-N01 (§9.2) | "seluruh laporan hanya mencakup tenant aktif" — peringatan tetap, lagi-lagi berbunyi berbeda dari kalimat §5 |
| SCR-N03 (§9.2) | "tidak ada notifikasi baru" |
| SCR-N04 | "sistem tetap berjalan dengan Email" |

Label tombol dan menu yang ikut ditulis jadi: "Tambah Pengguna", "Tambah Baris", "Cabut Role", "Nonaktifkan Akun", "Buat", "Unduh".

Dua di antaranya menunjukkan mengapa teks perlu tinggal di satu tempat: kalimat lingkup laporan dan kalimat pewarisan akses masing-masing ditulis **dua kali dengan bunyi berbeda** — sekali di §5 sebagai kalimat penegas, sekali lagi di §9.2 sebagai peringatan tetap. Dengan teks tinggal di `lang/id/`, keduanya satu kunci, bukan dua kalimat yang dapat menyimpang sendiri-sendiri.

**Yang perlu diputuskan pemilik proyek**

Apakah dokumen hasil audit menambah satu batasan baru untuk bahasa antarmuka — nomor baru, K-01 s/d K-10 tetap identik — atau cukup satu catatan di §0 yang menunjuk ADR-0010. Penulisannya sesi 8.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-7), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) · Sumber teks Portal Vendor belum diputuskan; dicatat di Blueprint §0.3 dan di handoff sesi 8

---

### U-14 — Shell tidak menyediakan tempat untuk kendali tema

**Tingkat:** Minor · **Urgensi Fase:** Nanti · **Sesi:** 2 · **Status:** `Terbuka`

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §4.1 dan §4.2 | Tidak ada kendali tema di Top Bar, Sidebar, Header, maupun Drawer |
| `docs/design/FOUNDATION.md` §10 | "Fondasi asli **tidak** memuat palet gelap, dan UI Blueprint tidak menyebutnya sama sekali" |
| `docs/adr/0009-palet-tema-gelap-turunan.md` | Status **Proposed** — "menunggu ditinjau di layar" |
| `docs/handoff/2026-09-10-checkpoint-2.6.md` §7 | ADR-0009 tercatat sebagai utang terbuka |

**Kutipan**

> Blok `.dark` di `app.css` adalah **turunan** dari palet terang menurut lima aturan tetap — lihat ADR-0009, berstatus _Proposed_, menunggu ditinjau di layar.

**Akibat**

Palet gelap sudah ada di `app.css` tetapi tidak ada tempat di shell untuk menyalakannya, dan tidak ada dokumen yang menyatakan apakah tema mengikuti sistem operasi atau dipilih pengguna. Selama ADR-0009 masih Proposed, ini belum menghalangi apa pun.

Temuan dicatat agar sesi yang meninjau ADR-0009 tahu bahwa keputusan "dipakai" membawa serta pertanyaan shell yang belum dijawab Blueprint.

**Tambahan bukti — sesi 3, 15 September 2026**

Halamannya sudah hidup di repositori, jadi temuan ini tidak lagi sepenuhnya bersyarat ADR-0009. `routes/settings.php` baris 24 memuat `Route::inertia('settings/appearance', 'settings/appearance')->name('appearance.edit')`, dan `resources/js/pages/settings/appearance.tsx` ada. Layar itu tidak punya ID di §5 Grup A, dan karena itu tidak punya baris §7, §8, §9.2, maupun §10.1 — pola yang sama persis dengan U-15.

**Yang perlu diputuskan pemilik proyek**

Ditunda sampai ADR-0009 ditinjau. Bila naik ke Accepted: di mana kendali temanya, dan apakah pilihannya per pengguna atau mengikuti sistem.

**Catatan Penutupan:** —

---

### U-15 — "Lupa Kata Sandi" tidak punya layar di daftar screen

**Tingkat:** Major · **Urgensi Fase:** Sekarang · **Sesi:** 2 · **Status:** `Ditutup` · **Lintas-seksi:** §5 Grup A (sesi 3)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §5, SCR-A01 | Elemen kunci: "…tombol Masuk; **tautan Lupa Kata Sandi**; area pesan galat…" |
| Blueprint §5, Grup A | Hanya SCR-A01 s/d SCR-A07. Tidak ada layar Lupa Kata Sandi maupun Atur Ulang Kata Sandi |
| `docs/adr/0008-fortify-dengan-fitur-dibatasi.md` | "Reset password — **Pakai**"; "`config/fortify.php` — hanya `Features::resetPasswords()` yang tersisa aktif" |
| Repositori | `resources/js/pages/auth/forgot-password.tsx` dan `resources/js/pages/auth/reset-password.tsx` sudah ada |
| `docs/handoff/2026-09-10-checkpoint-2.6.md` §7 | "Lupa kata sandi, atur ulang kata sandi, konfirmasi kata sandi masih berbahasa Inggris" — utang terbuka |
| `docs/design/DESIGN_HISTORY.md` §7 | "Route placeholders for future modules — _Rejected_. A menu entry pointing at an empty page is worse than an absent entry" |
| `docs/CONTEXT_VALIDATION_CONFLICTS.md` C10 | Pola yang sama persis, untuk "Menu profil" dan SCR-A04/A05 |

**Kutipan**

> SCR-A01 | Login | Autentikasi pengguna | Field email; field kata sandi + tombol lihat/sembunyi; tombol Masuk; tautan Lupa Kata Sandi; area pesan galat; logo & nama sistem

**Akibat**

Ini pengulangan C10 pada tautan yang berbeda: shell mewajibkan sebuah jalan keluar, tujuannya tidak punya ID di daftar screen, dan tautan ke halaman kosong sudah ditolak secara eksplisit di `DESIGN_HISTORY` §7. Bedanya, kali ini halamannya justru **sudah ada di repositori** dan aktif — jadi yang bolong adalah dokumennya, bukan kodenya.

Akibat langsungnya pada audit: layar yang hidup tetapi tidak ber-ID tidak muncul di matriks cakupan 114 layar, tidak punya baris §7, tidak punya baris §8 responsif, dan tidak punya baris §9.2 state. Empat lubang sekaligus, semuanya tak terlihat karena layarnya tak pernah didaftar.

**Tambahan bukti — sesi 3, 15 September 2026**

Seluruh tautan dan tombol di §5 Grup A–D sudah ditelusuri satu per satu.

| Tautan / tombol | Tujuan | Keadaan |
|---|---|---|
| SCR-A01 "tautan Lupa Kata Sandi" | tidak ber-ID | Lubang — `resources/js/pages/auth/forgot-password.tsx` dan `reset-password.tsx` hidup |
| Layar Konfirmasi Kata Sandi | tidak ber-ID | Lubang — `confirm-password.tsx` hidup, dipakai middleware `RequirePassword` pada route `settings/security` |
| SCR-A04 "tombol Ubah Kata Sandi" | SCR-A05 | Utuh |
| SCR-A06 dan SCR-A07 "Kembali ke Dashboard" | SCR-B01 | Utuh |
| SCR-C01 "Catat Aset Baru" · "Cetak Stiker" | SCR-C04 · SCR-C10 | Utuh |
| SCR-C01 "tombol Ekspor" | SCR-N01 / SCR-N02 | Layarnya ada di Grup N, tetapi §5 tidak menautkannya. Bukan lubang layar; diserahkan ke sesi 6 |
| SCR-C02 "Lanjutkan Isi · Finalkan · Buang" | SCR-C04 · SCR-C09 | Utuh |
| SCR-C03 sembilan tab | pohon §3 butir 2.3 | Sama persis, urutannya pun sama |
| SCR-D02 "belum login" dan "ruangan tenant lain" | SCR-A01 · SCR-A06 | Utuh, tetapi hanya dinyatakan di §9.2 — lihat U-34 |
| Pengaturan tema `settings/appearance` | tidak ber-ID | Lubang — dicatat pada U-14, bukan di sini |

Jadi tiga layar auth bernasib sama, bukan dua: Lupa Kata Sandi, Atur Ulang Kata Sandi, dan Konfirmasi Kata Sandi.

**Yang perlu diputuskan pemilik proyek**

Apakah Lupa Kata Sandi dan Atur Ulang Kata Sandi diberi ID baru di Grup A — dan bila ya, nomor berapa, mengingat SCR-A01 s/d SCR-A07 sudah terpakai dan nomor tidak boleh didaur ulang. Konfirmasi Kata Sandi (`confirm-password.tsx`) menghadapi pertanyaan yang sama. Verifikasi rinci milik sesi 3.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-4), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-16 — Kewenangan Auditor sejak v6.0 tidak lengkap tercermin di persona

**Tingkat:** Minor · **Urgensi Fase:** Nanti · **Sesi:** 2 · **Status:** `Ditutup`

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| `docs/prd/10-multi-tenant-user-akses.md` | "**Auditor** (sejak v6.0): dapat ubah status aset **saat** audit, scan QR operasional, **TTD BA Rekap Audit**" |
| MRD v9.5 Section 8 | "TTD BA Rekap Audit" — Auditor ✓ |
| Blueprint §2, P-07 Auditor | Enam tugas utama; TTD BA Rekap Audit tidak termasuk |
| Blueprint §1, P-07 Auditor | Kebutuhan UI Utama: "Alur scan berulang yang cepat, penghitung progres, kemampuan menggantung sesi" — tanpa dokumen cetak |
| Blueprint §7 | SCR-I14 BA Rekap Audit — Auditor ✓ |

**Kutipan**

> P-07 Auditor | Auditor | Internal per tenant. Menjalankan stock opname keliling ruangan, scan aset satu per satu, mencatat temuan | Ponsel (dominan) | Musiman (periode audit) | Alur scan berulang yang cepat, penghitung progres, kemampuan menggantung sesi | Edit field aset; ubah karakteristik ruangan; buka/tutup periode; tutup temuan

**Akibat**

Dua dari tiga kewenangan tambahan v6.0 tercermin — ubah status saat audit ada di §2 P-07 no. 5, scan QR ada di no. 2. Yang ketiga tidak. §7 memberi Auditor SCR-I14 ✓, jadi Blueprint tidak salah soal wewenangnya; yang kurang adalah gambaran personanya.

Akibat praktisnya kecil tetapi searah dengan U-05: persona dipakai untuk menentukan apa yang muncul, dan persona Auditor tidak menyebut dokumen cetak sama sekali, padahal ia menandatangani satu. P-07 juga satu-satunya persona berperangkat "Ponsel (dominan)" yang punya kewajiban dokumen — dan §8 menaruh SCR-I14 di Desktop-first.

**Tambahan bukti — sesi 5, 15 September 2026**

Sisi layarnya diperiksa dan memihak MRD, bukan persona. §7 memberi Auditor `✓` pada SCR-I14 BA Rekap Audit, dan elemen §5 SCR-I14 memuat "kolom TTD Auditor, Inventaris, Romo" — jadi Blueprint memang membangun layar tempat Auditor menandatangani, persis seperti BR-94 baris 813 dan Section 8 baris "Tanda tangan BA Rekap Audit" (Inventaris ✓, Romo ✓, Auditor ✓).

Yang tetap tidak menyebutnya: §1 P-07, yang kolom Kebutuhan UI Utamanya hanya menulis "Alur scan berulang yang cepat, penghitung progres, kemampuan menggantung sesi"; dan §2 P-07, yang enam tugas utamanya berhenti di SCR-I10 Tutup Sesi. Dokumen siap cetak tidak muncul pada keduanya, padahal §2 P-06 Romo menuliskannya untuk persona lain dengan rumusan "Membuka & mencetak dokumen yang perlu ditandatangani (PO, BA Penghapusan, BA Rekap Audit, BA Hibah)".

Jadi kekurangannya bukan di layar maupun di matriks — hanya di persona dan daftar tugas. Bentuk pertanyaannya tidak berubah.

**Tambahan bukti — sesi 7, 16 September 2026**

| Tempat | Yang tertulis |
|---|---|
| MRD v9.5 Section 8, baris 3037 | "Tanda tangan BA Rekap Audit" — Inventaris ✓, Romo ✓, Auditor ✓ |
| Blueprint §7, SCR-I14 BA Rekap Audit | Auditor ✓ |
| Blueprint §6 UF-11 | "SCR-I14 BA Rekap → cetak → TTD Auditor, Inventaris, Romo → scan → unggah" |

§6 dan §7 sudah mencerminkan wewenang tanda tangan Auditor. Yang tertinggal hanya §1 dan §2. Jadi perbaikannya murni di dua bagian itu dan dikerjakan sesi 8.

**Yang perlu diputuskan pemilik proyek**

Apakah §2 P-07 menambah TTD BA Rekap Audit sebagai tugas, dan §1 menambah dokumen cetak ke kebutuhan UI Auditor. Penulisannya sesi 8.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-50), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-17 — N-02 menambah dua kewajiban di luar FR-21 tahap 5

**Tingkat:** Minor · **Urgensi Fase:** Sekarang · **Sesi:** 2 · **Status:** `Ditutup`

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §4.3, N-02 | "Berpindah tenant adalah aksi sadar. Selalu meminta konfirmasi dan selalu mengembalikan pengguna ke Dashboard tenant baru — tidak pernah bertahan di screen yang sama" — dasar: FR-21 tahap 5 |
| MRD v9.5 FR-21, tahap 5 | "Aksi sadar pengguna. Tidak pernah terjadi otomatis, dan tidak ada tampilan gabungan lintas tenant (BR-167)" |
| `docs/prd/10-multi-tenant-user-akses.md` | "Aksi **sadar** pengguna. Tidak pernah otomatis; tidak ada tampilan gabungan lintas tenant" |
| Blueprint §5, SCR-A03 | Peringatan: "Berpindah tenant akan menutup pekerjaan yang sedang berjalan dan membawa Anda ke Dashboard" |
| `docs/design/FOUNDATION.md` §6 | "Pindah tenant selalu lewat `AlertDialog` (N-02)" |
| `docs/ROADMAP.md` §20 | Checkpoint 2.7 Tenant Switcher |

**Kutipan**

> N-02 · Berpindah tenant adalah aksi sadar. Selalu meminta konfirmasi dan selalu mengembalikan pengguna ke Dashboard tenant baru — tidak pernah bertahan di screen yang sama · FR-21 tahap 5

**Akibat**

"Aksi sadar" di MRD berarti tidak pernah terjadi otomatis. N-02 menerjemahkannya jadi dua kewajiban yang lebih keras: dialog konfirmasi wajib, dan pendaratan wajib di Dashboard. Yang pertama masih terbaca sebagai penerjemahan struktural. Yang kedua membawa akibat pada data — SCR-A03 menyatakannya sebagai "menutup pekerjaan yang sedang berjalan" — dan tidak ada dasarnya di MRD maupun PRD.

`FOUNDATION.md` sudah mengadopsi N-02 apa adanya, jadi dua dokumen kini memegang aturan yang dasarnya belum jelas. Checkpoint 2.7 Tenant Switcher akan membangunnya.

**Yang perlu diputuskan pemilik proyek**

Apakah "selalu mendarat di Dashboard" ditegaskan sebagai keputusan UI dengan dasar yang jujur kosong, atau diangkat ke PRD-10 lebih dulu. Dan apa arti "menutup pekerjaan yang sedang berjalan" bagi draft aset, yang menurut BR-122 tersimpan dan tidak hilang.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-15), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-18 — SCR-A04 tidak menyatakan apakah pengguna boleh mengubah identitasnya sendiri

**Tingkat:** Major · **Urgensi Fase:** Sekarang · **Sesi:** 3 · **Status:** `Ditutup`

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §5, SCR-A04 | Tujuan "Melihat identitas & role sendiri". Elemen: "Nama, email; daftar tenant + role per tenant (baca saja); tombol Ubah Kata Sandi; tombol Keluar" |
| MRD v9.5 FR-21, Alur Pembuatan Pengguna tahap 1 | "Admin membuat akun — Nama, email, dan status aktif". Tidak ada tahap pengguna mengubah identitasnya sendiri |
| `docs/prd/10-multi-tenant-user-akses.md` | "1. Admin buat akun — Nama, email, status aktif" — sama, tanpa jalur swasunting |
| Repositori, `routes/settings.php` baris 11–12 | `Route::get('settings/profile', …)` dan `Route::patch('settings/profile', [ProfileController::class, 'update'])` |
| Repositori, `resources/js/pages/settings/profile.tsx` | Form berisi field Name dan Email address, deskripsi "Update your name and email address" |
| `docs/ROADMAP.md` §20 | Checkpoint 2.8 Profile / Password / Error Pages — "SCR-A04/A05 masuk scope sejak C10 ditutup" |

**Kutipan**

> SCR-A04 | Profil Pengguna | Melihat identitas & role sendiri | Nama, email; daftar tenant + role per tenant (baca saja); tombol Ubah Kata Sandi; tombol Keluar

**Akibat**

Keterangan "(baca saja)" hanya melekat pada daftar tenant dan role. Nama dan email tidak dinyatakan baca saja, tidak pula dinyatakan dapat diubah — sementara halaman bawaan starter kit yang sudah hidup di repositori justru mengubah keduanya lewat `PATCH`.

Checkpoint 2.8 karena itu harus memilih antara mencopot form itu atau mempertahankannya, dan dua-duanya tanpa dasar tertulis. Pilihan itu bukan soal selera: nama pengguna melekat pada dokumen yang ditandatangani, dan FR-21 mempertahankan akun yang tidak terpakai justru "agar jejak riwayat tetap terbaca" (BR-08, BR-18). Siapa yang boleh mengubah nama itu adalah pertanyaan requirement, bukan pertanyaan layar.

**Yang perlu diputuskan pemilik proyek**

Apakah pengguna boleh mengubah nama dan emailnya sendiri, atau keduanya hanya lewat Admin sesuai FR-21 tahap 1. Bila boleh, PRD-10 ditambah lebih dulu, lalu elemen SCR-A04 menyusul di sesi 8 (§0). Bila tidak boleh, form pada `settings/profile` dicopot di checkpoint 2.8, bukan sekadar disembunyikan.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-16), lihat §8 · Sisi dokumen di luar Blueprint selesai 16 September 2026: `docs/prd/10-multi-tenant-user-akses.md` § Identitas Akun Sendiri; `docs/architecture/database-schema.md` §6.9 `user_identity_events`. Tetap terbuka sampai Blueprint ditulis ulang sesi 8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-19 — Indikator tenant "wajib di semua screen" tidak punya pengecualian, dan Grup A tidak konsisten

**Tingkat:** Minor · **Urgensi Fase:** Sekarang · **Sesi:** 3 · **Status:** `Ditutup`

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §0, K-03 | "Tenant aktif wajib terlihat jelas dan permanen di layar" — dasar FR-21 tahap 4 |
| Blueprint §4.1, Top Bar tengah | "Indikator Tenant Aktif … Wajib terlihat di SEMUA screen" |
| Blueprint §9.3, S-05 | "Loading tidak pernah menyembunyikan indikator tenant aktif" |
| Blueprint §5, SCR-A06 | "Pesan; keterangan tenant aktif & role saat ini; tombol Kembali ke Dashboard" |
| Blueprint §5, SCR-A07 | "Pesan; tombol Kembali ke Dashboard" — tanpa keterangan tenant |
| Blueprint §5, SCR-A01 dan SCR-A02 | Tidak memuat indikator tenant; pada kedua layar itu belum ada tenant aktif |
| MRD v9.5 FR-21, tahap 4 | "Pengguna memilih tenant aktif" — indikator baru punya isi setelah tahap ini |

**Kutipan**

> Indikator Tenant Aktif — kode + nama tenant + warna pembeda per tenant. Wajib terlihat di SEMUA screen

**Akibat**

Dibaca harfiah, aturan itu mustahil dipenuhi pada SCR-A01 dan SCR-A02: tenant aktif belum ada. Blueprint tidak pernah menuliskan pengecualiannya, jadi pembangun shell harus menyimpulkannya sendiri — persis yang dilarang ROADMAP §22.

Ketidakkonsistenannya terlihat di dalam satu grup yang sama: SCR-A06 memuat keterangan tenant aktif, SCR-A07 tidak, padahal keduanya layar pesan yang sama-sama dapat muncul di dalam maupun di luar sesi bertenant. Keduanya dibangun di checkpoint 2.8.

**Tambahan bukti — sesi 7, 16 September 2026**

Dua aturan mutlak lagi ditemukan di bagian §8 dan §9, keduanya juga tanpa pengecualian.

| Tempat | Yang tertulis |
|---|---|
| Blueprint §8, RP-04 | "Indikator Tenant Aktif wajib tampil pada seluruh prioritas, termasuk di layar ponsel tersempit" |
| Blueprint §9.3, S-05 | "Loading tidak pernah menyembunyikan indikator tenant aktif" |
| Blueprint §8, baris Mobile-first | Memuat SCR-H01 s/d SCR-H07 |
| Blueprint §4.3, N-04 | "Portal Vendor tidak memiliki sidebar, bottom navigation, tenant switcher, maupun pencarian global" |
| Blueprint §9.1, ST-P7 | Tidak menyebut indikator tenant |

"Seluruh prioritas" pada RP-04 mencakup baris Mobile-first, dan baris itu memuat tujuh layar Portal Vendor. Vendor tidak punya akun dan tidak punya tenant aktif. Jadi daftar pengecualian yang perlu ditulis bertambah satu kelompok: selain layar sebelum tenant dipilih (SCR-A01, SCR-A02, SCR-A07), juga seluruh Portal Vendor. Rumusan pengecualian itu perlu berlaku seragam di §0 K-03, §4.1, §8 RP-04, dan §9.3 S-05.

**Yang perlu diputuskan pemilik proyek**

Rumusan pengecualiannya — misalnya "wajib pada seluruh screen di dalam shell aplikasi, tidak berlaku pada layar sebelum tenant dipilih" — dan apakah SCR-A07 ikut memuat keterangan tenant saat 404 terjadi di dalam sesi yang sudah bertenant.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-17), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-20 — Empat layar Grup A tidak punya baris state, dan dua di antaranya tidak punya pola yang cocok

**Tingkat:** Major · **Urgensi Fase:** Sekarang · **Sesi:** 3 · **Status:** `Ditutup` · **Lintas-seksi:** §9.1 ↔ §5 (sesi 7 selesai)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §9.2 | Baris Grup A berhenti pada SCR-A03, lalu langsung SCR-B01. SCR-A04, A05, A06, A07 tidak punya baris |
| `docs/design/UIB_COVERAGE.md` | Sel §9.2 kosong untuk keempatnya, setelah pendeteksi baris diperbaiki (lihat U-21) |
| Blueprint §9.1 | Tujuh pola: Daftar/Tabel, Form/Wizard, Scan/Kamera, Detail, Dokumen, Proses Massal, Portal Vendor |
| `docs/ROADMAP.md` §21 | Definition of Done: "error/loading/empty state tersedia" |
| `docs/ROADMAP.md` §20 | Checkpoint 2.8 Profile / Password / Error Pages |

**Kutipan**

> SCR-A03 | ST-P1 | Warning: konfirmasi kehilangan pekerjaan berjalan. Disabled: tenant aktif tidak dapat dipilih ulang

**Akibat**

SCR-A04 dan SCR-A05 masih dapat diperkirakan — keduanya form, ST-P2. SCR-A06 dan SCR-A07 tidak: keduanya halaman pesan, bukan daftar, bukan form, bukan detail, bukan dokumen, bukan proses massal. Tidak satu pun dari tujuh pola menggambarkannya, jadi §9.2 tidak dapat diisi tanpa menambah pola baru — dan menambah pola adalah keputusan, bukan penerjemahan.

Checkpoint 2.8 menuntut state tersedia sebelum layar dianggap selesai, sementara dokumennya tidak menetapkan satu pun. Ini lubang yang sama bentuknya dengan U-02: layar dibangun tanpa spesifikasi, hanya di tempat lain.

**Tambahan bukti — sesi 7, 16 September 2026**

§9.1 diperiksa ulang secara utuh. Ketujuh pola sama-sama mengandaikan data yang dimuat atau aksi yang dikerjakan. Tidak satu pun memuat halaman pesan statis, jadi SCR-A06 dan SCR-A07 tetap tanpa pola. Untuk SCR-A04 dan SCR-A05 pola yang cocok sebenarnya tersedia, yaitu ST-P4 (layar detail) dan ST-P2 (form), tetapi tidak dipetakan.

Satu hal baru di Grup A: baris §9.2 yang **ada** pun tidak cocok. SCR-A02 dan SCR-A03 dipetakan ke ST-P1, pola daftar yang keadaan Success-nya bertentangan dengan N-02. Hal itu dicatat terpisah sebagai **U-94**, karena obatnya berbeda: temuan ini soal baris yang hilang, U-94 soal baris yang salah.

**Yang perlu diputuskan pemilik proyek**

Pola untuk SCR-A04 dan SCR-A05 (usulan: ST-P2), dan apakah §9.1 menambah pola kedelapan untuk layar pesan 403/404 — atau kedua layar itu dinyatakan tidak punya state selain Normal. Penulisannya sesi 8; keputusannya dibutuhkan lebih awal karena checkpoint 2.8 menyusul.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-5, H-6), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-21 — Matriks cakupan menandai layar tanpa baris sendiri sebagai eksplisit

**Tingkat:** Minor · **Urgensi Fase:** Sekarang · **Sesi:** 3 · **Status:** `Ditutup` · **Lintas-seksi:** Grup F (sesi 4)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| `docs/design/UIB_COVERAGE.md` sebelum koreksi | `SCR-A06` bertanda `✓` pada §7 **dan** §9.2 |
| Blueprint §7 | Satu-satunya penyebutan `SCR-A06` ada di catatan AC-07, bukan di baris matriks. Barisnya sendiri adalah rentang `SCR-A04–A07` |
| Blueprint §9.2 | Satu-satunya penyebutan `SCR-A06` ada di dalam kolom State milik baris `SCR-D02` |
| Blueprint §9.2 | Hal yang sama menimpa `SCR-F10`, yang namanya hanya muncul di dalam baris `SCR-F02` |
| `docs/handoff/2026-09-10-audit-uib-sesi-1.md` §1 | "§9.2 State … Kosong 32" |

**Kutipan**

> AC-07 | Nilai L tetap berarti screen dirender. Nilai — berarti screen dan menunya tidak dirender; akses langsung lewat URL berakhir di SCR-A06 | K-04

**Akibat**

Alat ukur melaporkan cakupan yang lebih baik daripada kenyataan. Setiap sesi verifikasi yang mempercayai `✓` akan melewati layar yang sebenarnya tidak punya baris — dan itu hampir terjadi pada SCR-A06 di sesi ini. Angka sesi 1 kurang dua: sel kosong §9.2 sebenarnya 34, bukan 32.

**Tindakan**

Pendeteksi baris di `docs/design/_source/tools/uib_coverage.py` diperbaiki: hanya sel tabel yang **seluruhnya** berisi daftar ID, rentang, dan rujukan kolektif yang kini dihitung sebagai baris milik layar. Penyebutan di dalam kalimat tidak lagi terhitung. Matriks dibangkitkan ulang dengan alat itu, bukan disunting tangan, dan alatnya tetap idempoten.

SCR-F10 berada di Grup F, jatah sesi 4. Yang ditutup di sini alatnya; isi sel SCR-F10 diverifikasi sesi 4.

**Catatan Penutupan:** Ditutup 15 September 2026 lewat perbaikan `uib_coverage.py` pada commit `107e241` dan pembangkitan ulang `UIB_COVERAGE.md`. Keputusan pemilik proyek: alat diperbaiki, bukan sekadar dicatat.

---

### U-22 — Pemetaan blok dashboard memuat isi yang tidak ada di FR-18 maupun di SCR-B01

**Tingkat:** Major · **Urgensi Fase:** Sekarang · **Sesi:** 3 · **Status:** `Ditutup`

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §5, SCR-B01 | Delapan blok: nilai, jumlah, pemeliharaan, kewajiban, PO, audit, peminjaman, distribusi. Ditutup kalimat "Blok yang tidak berwenang bagi role tidak dirender" |
| MRD v9.5 FR-18 | Sebelas butir isi dashboard — seluruhnya tertutup delapan blok itu; diperiksa butir demi butir di sesi ini dan **cocok** |
| `docs/design/DASHBOARD_BLOCK_MAPPING.md` | Berstatus **Ratified** 28 Agustus 2026; memuat tujuh isi yang tidak ada di dua sumber di atas |
| Berkas yang sama, catatan pembuka | "Bila requirement lain di masa depan secara eksplisit mengatur ini, requirement itu yang berlaku — laporkan sebagai konflik, jangan menimpa diam-diam" |
| `docs/ROADMAP.md` §20 | Checkpoint 2.10 Dashboard Provider dan 2.11 Dashboard UI — "Komposisi 7/7 role sudah Ratified" |

**Blok demi blok**

| Isi pada pemetaan | Ada di FR-18? | Ada di elemen SCR-B01? |
|---|---|---|
| Antrian "Perlu Tanda Tangan" (Romo, Level 1) | Tidak | Tidak |
| Notifikasi ringkas + tautan ke SCR-N03 (Sekretariat, Level 1) | Tidak — notifikasi milik FR-19/SCR-N03 | Tidak |
| Draft aset menggantung di antrian Level 1 (Inventaris, Admin) | Tidak — draft ada di SCR-B02 | Tidak |
| Ringkasan pengeluaran pemeliharaan (Bendahara, Level 2) | Tidak — ada di FR-19 sebagai laporan | Tidak |
| Jalur penyusutan pajak berdampingan dengan pembukuan (Bendahara, Level 2) | Tidak — FR-18 menyebut "(jalur pembukuan)" saja | Tidak — §5 menyalin "(jalur pembukuan)" |
| Pintasan ke laporan FR-19 (Bendahara, Level 3) | Tidak | Tidak |
| Karakteristik ruangan yang perlu perhatian (Sarpras, Level 3) | Tidak | Tidak |

**Kutipan**

> Level 1 — Perlu Tanda Tangan: daftar dokumen yang menunggu TTD-nya, digabung dari keempat sumber di atas … sebagai satu antrian

**Akibat**

Dua dokumen yang sama-sama berlaku memberi isi dashboard yang berbeda. Yang **bukan** soal: tiga level visual — §5 menyatakan sendiri kolom Elemen Fungsional "mencantumkan komponen yang wajib ada — bukan tata letak", jadi pengelompokan Level 1/2/3 tidak bertentangan dengan apa pun. Yang jadi soal hanya isi blok.

Dua di antaranya berat. Antrian TTD Romo dan notifikasi Sekretariat adalah satu-satunya isi Level 1 bagi kedua role itu; tanpa keduanya, dashboard mereka kosong di tingkat teratas. Jadi memilih Blueprint apa adanya berarti dua role kehilangan komposisi yang sudah Ratified, sementara memilih pemetaan berarti dashboard memuat blok yang tidak ada dasarnya di FR-18.

**Yang perlu diputuskan pemilik proyek**

Apakah ketujuh isi itu diangkat ke FR-18 lewat `docs/prd/11-dashboard-laporan.md` lebih dulu — lalu elemen SCR-B01 menyusul di sesi 8 sesuai §0 — atau pemetaan dipangkas ke isi FR-18 dan dua role kehilangan Level 1-nya. Jatuh tempo sebelum checkpoint 2.10.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-18), lihat §8 · Sisi dokumen di luar Blueprint selesai 16 September 2026: `docs/prd/11-dashboard-laporan.md` § Isi Dashboard Tambahan. Tetap terbuka sampai Blueprint ditulis ulang sesi 8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-23 — Urutan sumber kebenaran tidak menyebut dokumen yang jadi alat uji Grup B

**Tingkat:** Major · **Urgensi Fase:** Sekarang · **Sesi:** 3 · **Status:** `Ditutup`

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| `docs/INDEX.md` §Source of Truth Priority | Tujuh baris: Accepted ADR · Current PRD · UI/UX Blueprint · Architecture Overview · Design Foundation · Design History · Archived Master Requirement. `DASHBOARD_BLOCK_MAPPING.md` tidak ada di daftar |
| `docs/INDEX.md` § UI / UX | Menyebut berkas itu — "pemetaan blok SCR-B01 per role, ratified" — tetapi di bagian bacaan, bukan di urutan precedence |
| `docs/design/DASHBOARD_BLOCK_MAPPING.md` | "**Status:** Ratified — keputusan eksplisit user (28 Agustus 2026)" |
| `docs/CONTEXT_VALIDATION_CONFLICTS.md` C7, C8 | Keduanya **Closed** dengan berkas itu sebagai penutupnya |
| `docs/design/FOUNDATION.md` §Referensi dan `docs/ROADMAP.md` §7 | Keduanya merujuk berkas itu sebagai rujukan berlaku |

**Kutipan**

> Gunakan urutan berikut ketika mengambil keputusan: 1. Accepted ADR 2. Current PRD 3. UI/UX Blueprint 4. Architecture Overview 5. Design Foundation 6. Design History 7. Archived Master Requirement / extracted requirement

**Akibat**

Sebuah dokumen berstatus Ratified yang menutup dua konflik dan mengikat checkpoint 2.10–2.11 tidak punya kelas dalam urutan yang dipakai untuk memutuskan. Saat ia bertentangan dengan Blueprint — dan itu sudah terjadi, lihat U-22 — tidak ada aturan yang menyatakan mana yang menang.

Jalan keluar daruratnya ada: `INDEX.md` menyuruh melaporkan konflik, bukan memilih diam-diam. Tetapi itu obat untuk kasus tunggal, bukan pengganti urutan.

**Yang perlu diputuskan pemilik proyek**

Di mana `DASHBOARD_BLOCK_MAPPING.md` berdiri dalam urutan — di bawah PRD dan di atas Blueprint, atau sejajar Design Foundation — dan apakah dokumen "keputusan produk turunan" lain yang lahir kelak mendapat kelas yang sama tanpa perlu pertanyaan ini diulang.

**Catatan Penutupan:** Ditutup 16 September 2026 (H-18) — `docs/INDEX.md` menempatkan `DASHBOARD_BLOCK_MAPPING.md` di bawah PRD dan di atas Blueprint, sesi perbaikan dokumen pra-sesi 8

---

### U-24 — `DESIGN_HISTORY.md` §8 masih menyatakan dua hal belum selesai padahal sudah ditutup

**Tingkat:** Minor · **Urgensi Fase:** Sekarang · **Sesi:** 3 · **Status:** `Ditutup`

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| `docs/design/DESIGN_HISTORY.md` §8 butir A | "Dashboard block visibility per role is _inferred_ … Not written anywhere as such" |
| `docs/design/DESIGN_HISTORY.md` §8 butir B | "**Romo and Sekretariat dashboard compositions** — deferred … Needs at least a minimal composition before release" |
| `docs/design/DASHBOARD_BLOCK_MAPPING.md` | "**Menggantikan:** status 'inferensi tak bersumber' yang diakui sendiri di `DESIGN_HISTORY.md` §8 item A"; komposisi Romo dan Sekretariat ditulis lengkap, Ratified 28 Agustus 2026 |
| `docs/CONTEXT_VALIDATION_CONFLICTS.md` C7 | "**Closed** — Komposisi dashboard Romo & Sekretariat diputuskan user" |
| `docs/CONTEXT_VALIDATION_CONFLICTS.md` C8 | "**Closed — 7/7 role**" |
| Pemeriksaan isi berkas | `DESIGN_HISTORY.md` tidak memuat satu pun rujukan ke `DASHBOARD_BLOCK_MAPPING.md` |

**Kutipan**

> **B** | **Romo and Sekretariat dashboard compositions** — deferred, but both roles can log in and reach SCR-B01. Needs at least a minimal composition before release.

**Akibat**

Rujukannya satu arah: pemetaan menyebut `DESIGN_HISTORY` §8, `DESIGN_HISTORY` tidak menyebut pemetaan. Pembaca yang mulai dari §8 menyimpulkan komposisi Romo dan Sekretariat masih tertunda, padahal sudah Ratified sejak 28 Agustus dan sudah menjadi dasar checkpoint 2.11.

Butir A tidak seluruhnya usang. Kalimatnya tetap benar dalam satu hal — pemetaan itu memang bukan requirement tertulis, dan berkasnya mengakui itu sendiri. Yang usang adalah statusnya sebagai hal yang belum diputuskan. Sisa pertanyaannya kini hidup di U-22.

**Yang perlu diputuskan pemilik proyek**

Apakah §8 butir A dan B diberi catatan bertanggal yang menunjuk `DASHBOARD_BLOCK_MAPPING.md` dan U-22, atau dibiarkan apa adanya sebagai jejak sejarah dengan risiko dibaca sebagai keadaan sekarang.

**Catatan Penutupan:** Ditutup 16 September 2026 (H-19) — `docs/design/DESIGN_HISTORY.md` §8 butir A dan B diberi catatan bertanggal, sesi perbaikan dokumen pra-sesi 8

---

### U-25 — SCR-B02 tidak punya isi bagi tiga role yang tetap dirender

**Tingkat:** Major · **Urgensi Fase:** Sekarang · **Sesi:** 3 · **Status:** `Ditutup` · **Lintas-seksi:** SCR-N03, Grup N (sesi 6)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §5, SCR-B02 | "Daftar draft aset menggantung >1 bulan; sesi audit tergantung; temuan belum ditutup; tindak lanjut belum ditangani; PO menunggu unggah TTD. Isi menyesuaikan role" |
| Blueprint §7 | SCR-B02 — Bendahara `L`, Sekretariat `L`, Romo `L` |
| Blueprint §7, AC-07 | "Nilai L tetap berarti screen dirender" |
| Blueprint §4.2, slot Tugas Saya | "Bendahara/Sekretariat/Romo → notifikasi" |
| Blueprint §9.2, SCR-B02 | "Empty positif: 'Tidak ada pekerjaan tergantung'" |
| Blueprint §1, P-04/P-05/P-06 | Kolom Yang TIDAK Boleh Muncul: "Seluruh tombol aksi operasional" bagi ketiganya |
| `docs/design/DESIGN_HISTORY.md` §5 | Temuan gate desain: lonceng sempat menunjuk SCR-B02, "it belongs to SCR-N03 — two different screens with different purposes" |

**Kutipan**

> Slot "Tugas Saya" | Isi berbeda per role: Inventaris → tindak lanjut + temuan + draft menggantung; Auditor → sesi audit tergantung; Sarpras → PO menunggu; Bendahara/Sekretariat/Romo → notifikasi

**Akibat**

Kelima jenis isi SCR-B02 seluruhnya pekerjaan operasional, dan ketiga role itu tidak punya wewenang operasional satu pun. Akibatnya dua-duanya buruk: layar yang dirender tetapi kosong selamanya — §9.2 bahkan sudah menyediakan kalimat "empty positif"-nya — atau layar yang diisi notifikasi, yang berarti SCR-B02 dan SCR-N03 menjadi satu. Penggabungan itu sudah pernah diperiksa dan ditolak di gate desain.

§4.2 sudah memilih jalan kedua untuk ponsel. §5 tidak mengikutinya, dan §7 tetap merender layarnya. Checkpoint 2.12 membangun layar ini.

**Tambahan bukti — sesi 6, 15 September 2026, sisi Grup N**

Pertanyaan yang diserahkan ke sesi ini: apakah SCR-N03 Pusat Notifikasi sanggup memikul slot bar bawah ponsel bagi Bendahara, Sekretariat, dan Romo. Jawabannya terbagi dua.

**Sanggup dari sisi perangkat.** SCR-N03 satu-satunya layar Grup N yang §8 tandai `Both` — dirancang matang di ponsel maupun desktop. SCR-N01, SCR-N02, dan SCR-N04 seluruhnya Desktop-first. Jadi bila slot itu memang dialihkan ke Pusat Notifikasi, tidak ada pertentangan dengan tabel prioritas perangkat, dan pola U-45 tidak terulang.

**Tidak sanggup tanpa menciptakan penggandaan.** §4.2 sudah menaruh lonceng notifikasi di header ponsel, dan lonceng itu menuju SCR-N03 juga. Mengisi slot bar bawah dengan notifikasi berarti dua tombol pada satu layar yang sama menuju satu tujuan yang sama, sementara tiga slot lain di bar itu — Dashboard, Aset, SCAN — masing-masing menuju tempat yang berbeda. Bagi Bendahara dan Romo, yang §1 nyatakan tidak boleh melihat tombol aksi operasional apa pun, slot Aset dan SCAN pun sudah dipertanyakan; menambah slot keempat yang menduplikasi header membuat bar bawah mereka praktis berisi dua tujuan untuk lima slot.

Satu hal lagi yang memperkuat sisi kedua: isi SCR-N03 tidak berbeda per role. Kelima kelompok notifikasinya sama bagi siapa pun yang membukanya, sedangkan slot "Tugas Saya" menurut §4.2 justru berisi hal yang berbeda per role. Mengalihkan slot itu ke SCR-N03 berarti tiga role memperoleh slot yang isinya tidak personal sama sekali, sementara nama slotnya tetap "Tugas Saya".

**Yang perlu diputuskan pemilik proyek**

Apakah SCR-B02 ditutup bagi Bendahara, Sekretariat, dan Romo — yang berarti baris §7 berubah dari `L` menjadi `—` — atau slot ponsel ketiganya dialihkan ke SCR-N03 dan rumusan §4.2 diperbaiki agar tidak terbaca sebagai isi SCR-B02. Terpisah dari U-06, yang menyoal jalan masuk desktop, bukan isi.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-11), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-26 — Pilihan basis interval hilang dari SCR-C12 dan SCR-C15

**Tingkat:** Major · **Urgensi Fase:** Nanti · **Sesi:** 3 · **Status:** `Ditutup`

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| MRD v9.5 FR-07, tabel dua tipe | Tipe A, baris Jadwal & tenggat: "Ada (3 field tanggal, interval, **basis**)" |
| `docs/prd/06-item-anak-penanda-aset.md`, Pola Interval (BR-35) | "**Basis Tenggat**: tenggat berikutnya = tenggat lama + interval (siklus tidak bergeser walau telat). **Basis Tanggal**: tenggat berikutnya = tanggal penuntasan aktual + interval" |
| Berkas yang sama | "Pola ini dipakai ulang oleh **Jadwal Pemeliharaan Aset** (BR-169)" |
| Blueprint §5, SCR-C12 | Mendaftar tipe interval, tidak menyebut basis |
| Blueprint §5, SCR-C15 | "Field interval; tanggal pemeliharaan terakhir; tanggal jatuh tempo berikutnya" — tidak menyebut basis |
| Blueprint §9.2, SCR-C12 | Hanya warning tenggat mendekati dan lewat |

**Kutipan**

> per baris: nama, Tenggat Pembayaran, Tanggal Pembayaran, Tenggat Berikutnya (otomatis), pola interval (setiap N hari/minggu/bulan/tahun, tanggal tetap bulanan, tanggal tetap tahunan, sekali saja), biaya, penanda mendekati/lewat tenggat, pengaturan CC email

**Akibat**

"Tenggat Berikutnya (otomatis)" tidak dapat dihitung tanpa basis, dan selisih kedua basis itu nyata: STNK yang jatuh tempo 17 Maret lalu dibayar 25 Maret menghasilkan tenggat berikutnya 17 Maret tahun depan pada basis tenggat, dan 25 Maret pada basis tanggal. Setahun kemudian selisihnya menumpuk.

Field wajib yang hilang di dua layar sekaligus, dan keduanya memakai pola yang sama — jadi satu keputusan menutup keduanya.

**Tambahan bukti — sesi 4, 15 September 2026**

SCR-G01 memakai sumber jadwal yang sama dengan SCR-C15 — Jadwal Pemeliharaan Aset (BR-168) — dan menampilkan kolom "jadwal terakhir, jatuh tempo". Angka "jatuh tempo" itu dihitung dari basis interval yang menurut BR-169 memakai ulang pola BR-35: Basis Tenggat atau Basis Tanggal.

Karena basisnya tidak punya tempat di SCR-C15, angka di SCR-G01 tidak dapat diterangkan kepada petugas yang mempertanyakannya. Dua aset dengan interval sama yang sama-sama terlambat dituntaskan akan menunjukkan tanggal jatuh tempo berbeda, dan tidak ada apa pun di layar yang menjelaskan mengapa.

SCR-G01 sendiri tidak memerlukan field basis — ia hanya membaca. Yang kurang tetap di SCR-C15. Dicatat di sini sebagai bukti bahwa akibat U-26 tidak berhenti di Grup C, dan bahwa satu keputusan yang sama menutup ketiganya.

**Tambahan bukti — sesi 5, 15 September 2026**

Akibatnya sampai ke layar yang memverifikasi. SCR-I07 Verifikasi Item Anak Tipe A menyediakan "penanda tenggat lewat" — penanda yang hanya dapat dihitung setelah tenggat berikutnya diketahui, dan tenggat berikutnya justru yang BR-35 tetapkan lewat dua basis: Basis Tenggat (tenggat lama + interval) atau Basis Tanggal (tanggal penuntasan aktual + interval).

Basis itu hilang dari SCR-C12 tempat ia seharusnya dipilih, jadi SCR-I07 memverifikasi angka yang tidak punya asal. §10.1 memperkuatnya: baris SCR-I07 mengisi kolom BR/NFR dengan `—`, sehingga BR-35 maupun BR-89 tidak tercatat mengikatnya (lihat U-69).

PRD-09 BR-89 menuntut dua hal diperiksa — "cek keberadaan dokumen fisik & status tenggat (lewat/tidak). Penyimpangan salah satunya = temuan". Elemen SCR-I07 memuat keduanya. Yang tidak ada hanyalah dasar perhitungan tenggatnya.

**Yang perlu diputuskan pemilik proyek**

Tidak ada yang perlu diputuskan soal aturannya — MRD dan PRD sudah menetapkannya. Yang perlu diputuskan hanya bentuknya di layar, dan penulisannya sesi 8: menambahkan field basis ke elemen SCR-C12 dan SCR-C15.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-22), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-27 — Riwayat status Item Anak Tipe B wajib ada, layarnya tidak

**Tingkat:** Major · **Urgensi Fase:** Nanti · **Sesi:** 3 · **Status:** `Ditutup` · **Lintas-seksi:** §9.3 S-04 (sesi 7 selesai)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| MRD v9.5 BR-65 | "Riwayat perubahan status Item Anak Tipe B mengikuti aturan yang sama dengan aset (BR-21) — wajib tercatat, append-only" |
| `docs/prd/06-item-anak-penanda-aset.md` | Tabel dua tipe, baris Riwayat: Tipe B "Riwayat perubahan status" |
| Blueprint §5, SCR-C13 | Elemen: daftar komponen, tombol Tambah, tombol Ubah Status, catatan kesatuan, panel penghitung per biji — tanpa riwayat |
| Blueprint §5, Grup C | Tidak ada layar riwayat komponen. SCR-C14 adalah Riwayat Status **Aset** |
| Blueprint §9.3, S-04 | "Screen append-only (SCR-C14, SCR-E06, SCR-F01, SCR-K02)" — SCR-C13 tidak termasuk |
| `docs/design/FOUNDATION.md` §8 | Daftar yang sama, empat layar |

**Kutipan**

> SCR-C13 | Item Anak Tipe B | Mengelola komponen fisik | Daftar komponen; per baris: nama, jumlah, satuan, status komponen (memakai master status yang sama); tombol Tambah; tombol Ubah Status; catatan "Komponen tidak memiliki nomor & QR sendiri dan tidak dapat dipisahkan dari induk"; panel penghitung per biji

**Akibat**

Tombol Ubah Status ada, kewajiban mencatat perubahannya ada, tempat membacanya tidak. Pola yang sama dengan U-15: sebuah aturan mewajibkan sesuatu yang tidak punya ID layar, sehingga ia tidak muncul di matriks cakupan, tidak punya baris §7, §8, §9.2, maupun §10.1.

Dampaknya bukan kosmetik. BR-68 menuntun komponen rusak permanen ke status "Dihapus", dan jumlah per biji berkurang karenanya — angka yang berubah tanpa jejak yang dapat dibaca petugas adalah persis keadaan sistem lama yang hendak ditinggalkan.

**Tambahan bukti — sesi 5, 15 September 2026**

Grup J menambah satu tempat lagi yang seharusnya menerbitkan riwayat itu. SCR-J06 Pelepasan Komponen Tipe B mengubah status komponen menjadi "Dihapus" — elemennya menulis "Status komponen menjadi Dihapus, jumlah per biji berkurang, TANPA Berita Acara" — dan BR-65 mewajibkan perubahan status Item Anak Tipe B tercatat append-only, mengikuti aturan yang sama dengan aset (BR-21).

§10.1 SCR-J06 menyebut BR-68 dan BR-74, tidak BR-65. Jadi dua layar kini mengubah status komponen — SCR-C13 dan SCR-J06 — dan tidak satu pun punya tempat untuk menampilkan riwayatnya, tidak ada tab pada SCR-C03, dan S-04 tetap tidak menyebutnya.

**Tambahan bukti — sesi 7, 16 September 2026**

Sisi §9.3 sudah diperiksa.

| Tempat | Yang tertulis |
|---|---|
| MRD v9.5 Section 7.3 "Daftar Tabel Riwayat & Transaksi (Append-Only)", baris 2717, tabel di `.docx` | Memuat `asset_child_item_histories` — "Riwayat penuntasan Tipe A dan riwayat perubahan status Tipe B" |
| Blueprint §9.3, S-04 | "Screen append-only (SCR-C14, SCR-E06, SCR-F01, SCR-K02)" |

MRD menyebut tabelnya secara eksplisit di daftar tabel yang hanya boleh bertambah. S-04 tidak punya layar untuk ditunjuk, karena layarnya memang tidak ada. Keluarganya sama dengan U-73: daftar S-04 lebih pendek daripada daftar tabel hanya-tambah di MRD.

**Yang perlu diputuskan pemilik proyek**

Apakah riwayat komponen menjadi tab di dalam SCR-C13, layar tersendiri ber-ID baru di Grup C, atau bagian dari SCR-C14 — dan apakah S-04 ikut menyebutnya sebagai layar append-only.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-23), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-28 — SCR-C04 menyederhanakan tanggal perolehan menjadi satu field

**Tingkat:** Major · **Urgensi Fase:** Nanti · **Sesi:** 3 · **Status:** `Ditutup`

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| MRD v9.5 BR-119 | "Tanggal Perolehan disimpan sebagai TIGA KOLOM TERPISAH (tanggal, bulan, tahun) agar data lama yang hanya diketahui tahunnya tetap dapat dicatat. Bila bulan kosong, perhitungan pro-rata (BR-97) menganggapnya Januari" |
| MRD v9.5 BR-173 | "Bila tahun perolehan kosong atau tidak masuk akal — **kondisi yang berlaku pada sebagian besar data migrasi** — dipakai tahun pencatatan" |
| MRD v9.5 NFR-02 | "Tahun Perolehan wajib date-picker/validasi rentang 1950–tahun berjalan" |
| `docs/prd/03-perolehan-aset.md` | "**BR-119** — Tanggal Perolehan = **3 kolom terpisah** (tanggal/bulan/tahun)" |
| Blueprint §5, SCR-C04 langkah 2 | "tanggal perolehan dengan validasi rentang" |
| Blueprint §9.2, SCR-C04 | "Error: tahun perolehan di luar rentang 1950–tahun berjalan" |
| Blueprint §5, SCR-C11 | "Form sama dengan SCR-C04 langkah 2–4 dalam mode edit" |

**Kutipan**

> (2) Data barang — dropdown Kategori → Sub-kategori → Jenis Barang bertingkat, merek, nomor seri (boleh kosong), tanggal perolehan dengan validasi rentang, ruangan, divisi, penanda Benda Sendiri/Wadah-Set, custom field yang muncul otomatis mengikuti kategori

**Akibat**

Satu date-picker tidak dapat menyatakan "hanya tahunnya yang diketahui" — persis keadaan yang BR-119 dibuat untuk menampungnya, dan menurut BR-173 itu keadaan sebagian besar data lama. NFR-02 dan BR-119 sama-sama berlaku dan menarik ke arah berbeda; Blueprint memilih satu tanpa menyatakannya.

Merembet ke tiga layar lain yang memakai form yang sama: SCR-C05 Input Massal, SCR-C11 Edit Aset, dan pemetaan kolom SCR-C06 Impor Excel — jalur masuk utama data migrasi.

**Yang perlu diputuskan pemilik proyek**

Bentuk masukan tanggal perolehan: tiga field terpisah, atau satu date-picker dengan tingkat ketelitian yang dapat dipilih (tahun saja / bulan-tahun / tanggal penuh). Bila yang dipilih menyimpang dari rumusan NFR-02, PRD-13 diperjelas lebih dulu.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-24), lihat §8 · Sisi dokumen di luar Blueprint selesai 16 September 2026: `docs/prd/03-perolehan-aset.md` dan `docs/prd/13-non-functional-requirements.md` (tanggal lengkap untuk input baru, impor boleh tahun saja). Tetap terbuka sampai Blueprint ditulis ulang sesi 8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-29 — Batas 100 unit Input Massal tidak punya wujud di layar

**Tingkat:** Minor · **Urgensi Fase:** Nanti · **Sesi:** 3 · **Status:** `Ditutup`

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| MRD v9.5 BR-157 | Batas Input Massal maksimal 100 unit per submit |
| `docs/prd/03-perolehan-aset.md` | "Satu pengisian → banyak record. Boleh tersebar ke ruangan berbeda. Maks **100 unit**/submit (BR-157)" |
| Blueprint §5, SCR-C05 | "field jumlah unit; tabel rincian per unit … ringkasan 'akan terbit N nomor aset'" |
| Blueprint §9.2, SCR-C05 | Hanya warning pembagian biaya lain-lain dan success daftar nomor terbit |
| Blueprint §9.3, S-03 | "Warning tidak pernah memblokir; error selalu memblokir" |

**Kutipan**

> Sama seperti SCR-C04 pada data induk, ditambah: field jumlah unit; tabel rincian per unit (nomor seri & ruangan boleh berbeda per unit)

**Akibat**

Batas yang memblokir tidak disebut di elemen maupun di state. Petugas baru mengetahuinya setelah submit ditolak server, dan bentuk penolakannya tidak ditetapkan — padahal S-03 mewajibkan error dan warning dibedakan secara visual.

**Yang perlu diputuskan pemilik proyek**

Tidak ada aturan baru yang perlu diputuskan; BR-157 sudah menetapkannya. Sesi 8 menambahkan batas itu ke elemen SCR-C05 beserta galat pemblokirnya di §9.2.

**Catatan Penutupan:** Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-30 — §5 SCR-C14 hanya melarang tombol hapus, bukan tombol ubah

**Tingkat:** Minor · **Urgensi Fase:** Nanti · **Sesi:** 3 · **Status:** `Ditutup`

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §5, SCR-C14 | "Linimasa append-only: tanggal, status lama → status baru, pelaku, sumber perubahan …, catatan; **tanpa tombol hapus**" |
| Blueprint §9.2, SCR-C14 | "Disabled mutlak: tidak ada tombol hapus/edit sama sekali (append-only)" |
| Blueprint §9.3, S-04 | "Screen append-only … tidak boleh memiliki tombol ubah maupun hapus dalam keadaan apa pun" |
| `docs/design/FOUNDATION.md` §8 | "Tidak ada tombol pada baris linimasa — tidak ada ikon pensil, tidak ada menu tiga titik. Koreksi selalu berupa **baris baru**" (BR-20, BR-102, BR-143) |
| MRD v9.5 BR-20, BR-102 | Riwayat append-only; koreksi berupa baris pembatalan, bukan penyuntingan |

**Kutipan**

> SCR-C14 | Riwayat Status Aset | Menelusuri perubahan status | Linimasa append-only: tanggal, status lama → status baru, pelaku, sumber perubahan (manual / audit / usulan vendor disetujui), catatan; tanpa tombol hapus

**Akibat**

Tiga dokumen melarang dua tombol, satu dokumen melarang satu tombol — dan yang melarang paling sedikit justru yang paling dekat dengan orang yang membangun layarnya. Pembangun yang membaca §5 saja akan meloloskan tombol ubah.

**Tambahan bukti — sesi 5, 15 September 2026**

Layar S-04 keempat, SCR-K02 Riwayat Penyusutan Aset, lebih longgar lagi daripada SCR-C14. Elemen §5-nya tidak menyebut tombol sama sekali — yang ada hanya penegasan isi, "Riwayat tidak pernah ditimpa" — sedangkan SCR-C14 setidaknya menulis "tanpa tombol hapus".

Tiga bagian lain menyatakannya lengkap:

| Tempat | Yang tertulis |
|---|---|
| §9.2 SCR-K02 | "Disabled mutlak: tidak ada tombol ubah/hapus" |
| §9.3 S-04 | "Screen append-only (SCR-C14, SCR-E06, SCR-F01, SCR-K02) tidak boleh memiliki tombol ubah maupun hapus dalam keadaan apa pun" |
| §10.3 NFR-13 | "Tidak ada tombol ubah/hapus pada riwayat penyusutan — SCR-K02" |

Dengan ini keempat layar S-04 sudah terperiksa: SCR-C14 (sesi 3), SCR-E06 dan SCR-F01 (sesi 4), SCR-K02 (sesi 5). Keempatnya kendur di §5 dengan derajat berbeda, dan satu keputusan — menyamakan bunyi §5 dengan S-04 — menutup keempatnya sekaligus.

**Yang perlu diputuskan pemilik proyek**

Tidak ada; S-04 sudah mengikat. Sesi 8 menyamakan rumusan §5 dengan §9.2 dan S-04.

**Catatan Penutupan:** Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-31 — SCR-C10 tidak punya baris state, dan tidak menyebut BR-130

**Tingkat:** Minor · **Urgensi Fase:** Nanti · **Sesi:** 3 · **Status:** `Ditutup`

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §9.2 | Tidak memuat baris SCR-C10 — satu-satunya sel kosong §9.2 di Grup C |
| Blueprint §5, SCR-C10 | "Daftar aset terpilih; pratinjau lembar cetak; pengaturan jumlah per lembar; tombol Cetak; catatan 'Penempelan stiker menjadi tanggung jawab Inventaris'" |
| MRD v9.5 BR-130 | "Nomor aset TIDAK BERUBAH saat aset dipindahkan. Stiker QR cukup ditempel sekali seumur hidup aset dan tidak perlu dicetak ulang" |
| MRD v9.5 FR-06 | QR Aset: "Stiker cetak ±2x2 cm, ditempel di aset" — cocok dengan elemen §5 |
| Blueprint §10.1 | SCR-C10 → FR-06 QR Aset, NFR-04 |
| Blueprint §8 | SCR-C10 Desktop-first |

**Kutipan**

> SCR-C10 | Cetak Stiker QR | Menyiapkan stiker ±2×2 cm | Daftar aset terpilih; pratinjau lembar cetak; pengaturan jumlah per lembar; tombol Cetak

**Akibat**

Layar cetak massal tanpa pola state berarti tidak ada ketentuan untuk keadaan sedang menyiapkan berkas, gagal menyiapkan, atau tidak ada aset terpilih. ST-P5 (Dokumen cetak & unggah) adalah kandidat yang jelas, tetapi Blueprint tidak menyatakannya.

BR-130 relevan justru di layar ini: cetak massal adalah tempat orang tergoda mencetak ulang stiker aset lama yang baru dipindahkan. Catatan yang ada di layar hanya menyebut tanggung jawab penempelan.

**Yang perlu diputuskan pemilik proyek**

Pola state SCR-C10 — usulan ST-P5 — dan apakah penegasan BR-130 masuk ke elemennya.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-25), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-32 — Dasar OCR SCR-C07 dan SCR-C08 sedang digantung keputusan yang belum turun

**Tingkat:** Minor · **Urgensi Fase:** Nanti · **Sesi:** 3 · **Status:** `Ditutup`

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| MRD v9.5 NFR-09 | "OCR memakai library open-source & gratis, menghindari biaya berlangganan API komersial" |
| Blueprint §10.1 | SCR-C07 → FR-05 tahap 2 & 4, NFR-09 |
| Blueprint §5, SCR-C07 | "hasil baca OCR dalam field yang dapat diedit; peringatan 'Hasil OCR wajib dikonfirmasi sebelum disimpan'; keadaan gagal baca → form kosong siap isi manual" |
| MRD v9.5 BR-117, BR-118 | Hasil mentah OCR tidak disimpan; gagal baca → form kosong, lanjut manual |
| `docs/ROADMAP.md` §9 4.11 | "Pembacaan Invoice — Keputusan Tertunda". Pemilik proyek menyampaikan modul ini "kemungkinan besar akan memakai Gemini"; enam hal wajib diselesaikan lebih dulu |
| Berkas yang sama, butir 3 | "**Privasi data invoice** — belum pernah dibahas dokumen mana pun … keputusan privasi, bukan sekadar keputusan teknis" |

**Kutipan**

> Perubahan ini menabrak dua aturan yang berstatus berlaku, jadi mengikuti §22 Change Control — PRD dan Architecture Overview direvisi lebih dulu, baru ADR baru ditulis

**Akibat**

Terhadap requirement yang berlaku hari ini, kedua layar itu benar dan tidak bertentangan dengan apa pun. Yang dicatat di sini keadaannya, bukan kesalahannya — keputusan tertunda bukan alasan menunda pencatatan.

Bila Gemini jadi dipakai, empat hal di layar ikut berubah: peringatan bahwa isi invoice dikirim ke pihak ketiga, perilaku saat layanan tak terjangkau atau kuota habis (sekarang aturannya "OCR gagal → form kosong"), apakah pemilahan item di SCR-C08 tetap manual, dan apakah hasil mentah tetap tidak disimpan (BR-117).

**Yang perlu diputuskan pemilik proyek**

Jatuh temponya Fase 4 sesuai ROADMAP, bukan sekarang. Yang perlu diketahui sesi 8: bila keputusan belum turun saat Blueprint ditulis ulang, kedua layar ditulis mengikuti NFR-09 yang masih berlaku, disertai penunjuk ke §9 4.11.

**Catatan Penutupan:** Ditutup 25 September 2026. Pemilik proyek memilih Gemini API tier gratis; keempat hal di bagian Akibat terjawab di [ADR-0011](../adr/0011-pembacaan-invoice-gemini.md): pemberitahuan pengiriman data ke Google (termasuk pemakaian data oleh Google di tier gratis), layanan gagal atau kuota habis sama dengan gagal baca, pemilahan SCR-C08 tetap manual, hasil mentah tidak disimpan. NFR-09 dan AD-10 direvisi, SCR-C07/C08 dan §10.3 Blueprint diperbarui (issue #107).

---

### U-33 — Satu pemindai melayani dua objek, tetapi §5 hanya menulis satu

**Tingkat:** Minor · **Urgensi Fase:** Nanti · **Sesi:** 3 · **Status:** `Ditutup`

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §0, K-05 | "QR Aset (nomor polos) dan QR Ruangan (URL halaman) adalah dua objek berbeda dengan alur berbeda" — dasar FR-06 |
| Blueprint §4.2, tombol SCAN | "Membuka pemindai. Setelah membaca kode, sistem menentukan sendiri: pola nomor aset → SCR-D01; pola URL ruangan → SCR-D02" |
| Blueprint §5, SCR-D01 | "Pemindai QR Aset … Jendela kamera; kotak bidik; tombol ganti kamera & senter; field masukan manual nomor aset sebagai cadangan; hasil baca → kartu ringkas aset" |
| Blueprint §3, simpul 3 | "SCAN ← titik masuk lapangan" dengan 3.1 Pemindai QR Aset dan 3.2 Halaman QR Ruangan |
| Blueprint §4.1 | Shell desktop tidak punya tombol SCAN |
| MRD v9.5 FR-06 | Dua baris terpisah: isi QR Aset "Nomor aset polos", QR Ruangan "Link/URL menuju halaman ruangan" |

**Kutipan**

> Tombol SCAN | Membuka pemindai. Setelah membaca kode, sistem menentukan sendiri: pola nomor aset → SCR-D01; pola URL ruangan → SCR-D02

**Akibat**

Jendela kameranya satu dan harus membaca dua pola, tetapi §5 menulis SCR-D01 seolah hanya melayani nomor aset. Pemilah polanya tidak punya tempat yang dinyatakan: bukan elemen SCR-D01, bukan layar tersendiri, dan §4.2 menaruhnya pada tombol — yang tidak ada di shell desktop.

Akibat praktisnya: pengguna desktop yang membuka simpul 3.1 dari sidebar mendapat pemindai yang, menurut §5, tidak tahu harus berbuat apa dengan QR ruangan.

**Yang perlu diputuskan pemilik proyek**

Apakah pemilah pola dinyatakan bagian dari SCR-D01 — yang membuat namanya perlu berubah — atau tetap milik tombol SCAN, dengan SCR-D01 dipersempit menjadi layar hasil baca. Dan apakah desktop punya jalan masuk pemindai sama sekali.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-26), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-34 — Pemeriksaan tenant SCR-D02 hanya hidup di §9.2

**Tingkat:** Minor · **Urgensi Fase:** Nanti · **Sesi:** 3 · **Status:** `Ditutup`

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §5, SCR-D02 | "Memeriksa login terlebih dahulu; header ruangan: nomor ruangan, nama, lokasi utama, foto; …; tombol muncul hanya bila role berwenang" |
| Blueprint §9.2, SCR-D02 | "Error: ruangan milik tenant lain → SCR-A06" |
| MRD v9.5 BR-167 | "Satu sesi pengguna memiliki SATU tenant aktif; seluruh query di-scope ke tenant aktif tersebut" |
| MRD v9.5 FR-06 | "halaman web memungkinkan pemeriksaan login lebih dulu" — menyebut login, tidak menyebut tenant |
| Blueprint §0, K-01 | "Satu sesi hanya memiliki SATU tenant aktif. Tidak ada tampilan gabungan lintas tenant" |

**Kutipan**

> SCR-D02 | Halaman QR Ruangan | Halaman tujuan dari QR ruangan | Memeriksa login terlebih dahulu; header ruangan: nomor ruangan, nama, lokasi utama, foto; blok karakteristik ruangan; daftar aset di ruangan tersebut dengan jumlah

**Akibat**

QR ruangan adalah URL yang dapat dibuka siapa pun yang memegang kameranya, termasuk pengguna tenant lain yang punya akun sah. Elemen §5 hanya menyebut pemeriksaan login; pemeriksaan tenantnya hanya ada di kolom state. Bila layar dibangun dari §5 saja — dan itu keadaan yang berlaku sejak prototipe hilang (U-02) — saringan tenantnya lolos.

Tidak ada aturan baru yang dibutuhkan: BR-167 dan K-01 sudah menetapkannya, dan §9.2 sudah menuliskan perilakunya. Yang kurang hanya tempatnya.

**Yang perlu diputuskan pemilik proyek**

Tidak ada. Sesi 8 menaikkan pemeriksaan tenant ke elemen SCR-D02, sejajar dengan pemeriksaan login.

**Catatan Penutupan:** Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-35 — SCR-E01 menampilkan pemilik tenant pada daftar yang lingkupnya tidak dinyatakan

**Tingkat:** Major · **Urgensi Fase:** Nanti · **Sesi:** 4 · **Status:** `Ditutup` · **Lintas-seksi:** SCR-L15 Master Lokasi Utama (sesi 5 selesai)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §5, SCR-E01 | "Tabel: kode 2 digit, nama, **tenant pemilik**, jumlah ruangan, jumlah aset" |
| MRD v9.5 FR-03 | "Deret kode Lokasi Utama bersifat global lintas tenant — tiap tenant hanya memakai subset yang menjadi miliknya" |
| MRD v9.5 FR-03, tabel kode | Kode 10–50 milik SY · 60 milik AG · 70 milik JP · 99 "Tidak Diketahui" milik **semua** |
| Blueprint §0, K-01 | "Satu sesi hanya memiliki SATU tenant aktif. Tidak ada tampilan gabungan lintas tenant" |
| Blueprint §0, K-02 | "Tidak ada dashboard agregat lintas tenant" |
| Blueprint §4.3, N-03 | "Tidak ada satu pun elemen navigasi yang menampilkan angka gabungan lintas tenant" |
| MRD v9.5 BR-167 | "seluruh query di-scope ke tenant aktif tersebut" |
| Blueprint §7 | SCR-E01 — Admin ✓, enam role lain `L` |

**Kutipan**

> SCR-E01 | Daftar Lokasi Utama | Melihat pengelompokan lokasi | Tabel: kode 2 digit, nama, tenant pemilik, jumlah ruangan, jumlah aset; catatan bahwa Lokasi Utama tidak memiliki karakteristik, foto, maupun QR; penanda khusus untuk kode 99 "Tidak Diketahui"

**Akibat**

Kolom "tenant pemilik" hanya punya arti bila daftarnya memuat lebih dari satu tenant. Dua bacaan tersedia, dan Blueprint tidak memilih:

- **Disaring ke tenant aktif**, seperti dituntut BR-167 dan K-01. Maka seluruh baris berisi nilai yang sama dan kolom itu tidak menerangkan apa pun.
- **Memuat deret global**, seperti bunyi FR-03. Maka SCR-E01 menjadi satu-satunya layar di sistem yang memperlihatkan milik tenant lain — dan "jumlah ruangan" serta "jumlah aset" di sampingnya menjadi angka gabungan lintas tenant, persis yang dilarang N-03.

Kode 99 memperumitnya. MRD memberinya pemilik "semua", jadi satu baris memang dimiliki tiga tenant sekaligus; Blueprint tidak menyatakan bagaimana jumlah ruangan dan jumlah aset pada baris itu dihitung.

Ini bukan soal gaya tabel. Tanpa keputusan, pembangun SCR-E01 harus memilih sendiri di antara dua bacaan, dan memilih diam-diam berarti mengarang aturan (`docs/ROADMAP.md` §22).

**Tambahan bukti — sesi 5, 15 September 2026**

Sisi Grup L diperiksa, dan pembagian peran kedua layar itu memang tidak pernah dinyatakan.

| Hal | SCR-E01 Daftar Lokasi Utama | SCR-L15 Master Lokasi Utama |
|---|---|---|
| Tujuan di §5 | "Menelusuri lokasi utama" | "Mengelola pengelompokan lokasi" |
| §7 | Admin `✓`, enam role lain `L` | Admin `✓`, enam role lain `—` |
| Lingkup daftar | Tidak dinyatakan | "Kode bersifat global lintas tenant, memakai kelipatan sepuluh" |
| Simpul §3 | 4.1 Lokasi Utama, di bawah LOKASI & RUANGAN | **Tidak ada** |
| §9.2 | Tidak punya baris (U-38) | Tidak punya baris (U-67) |

Tiga hal baru yang terbukti di sini:

1. **SCR-L15 tidak punya simpul navigasi.** Simpul 11 MASTER DATA di §3 mendaftar Kategori, Custom Field, Satuan Hitung, Status Aset, Alasan Pemindahan, Mitra, Donatur, Peminjam, Kelompok Pajak, Kata Kunci, dan Divisi Pengelola — tidak Lokasi Utama. Satu-satunya simpulnya, 4.1, adalah milik SCR-E01. Jadi layar kelola tidak punya jalan masuk, dan layar telusur yang punya.
2. **Keduanya memberi Admin `✓`.** Bila SCR-L15 layar kelola, SCR-E01 seharusnya `L` bagi Admin juga. Sebagaimana tertulis, Admin dapat mengelola di dua tempat.
3. **Yang menjawab pertanyaan U-35 justru SCR-L15, bukan SCR-E01.** Sifat global lintas tenant dinyatakan di layar yang tidak terlihat siapa pun kecuali Admin, dan tidak dinyatakan di layar yang enam role lain lihat.

**Yang perlu diputuskan pemilik proyek**

Apakah SCR-E01 disaring ke tenant aktif — kolom "tenant pemilik" dicopot, kode 99 tetap tampil sebagai wadah milik bersama — atau memang memuat deret global. Pilihan kedua menuntut pengecualian tertulis terhadap K-01, K-02, dan N-03, dan pengecualian itu jalannya lewat PRD lalu ADR baru, bukan lewat Blueprint (§0).

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-27), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-36 — SCR-E04 tidak punya tempat untuk kode dua digit sub-lokasi

**Tingkat:** Major · **Urgensi Fase:** Nanti · **Sesi:** 4 · **Status:** `Ditutup`

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §5, SCR-E04 | "Field: lokasi utama induk (dropdown), nama ruangan, nomor resmi (terbit dari format tenant–lokasi–sub), foto, saklar aktif/nonaktif" |
| MRD v9.5 FR-04 | Nomor Ruangan `[TENANT]-[LOKASI UTAMA]-[SUB-LOKASI]`, contoh `SY-30-10` |
| MRD v9.5 FR-03 | "Penetapan kode 2 digit per ruangan (10, 20, 30, …) baru dapat dilakukan setelah daftar ruangan difinalkan pengurus" |
| MRD v9.5 BR-162 | "Celah antar kode menyediakan ruang penambahan master baru tanpa merusak urutan" |
| `docs/prd/01-master-data-kategori-lokasi.md` FR-04 | Format nomor ruangan yang sama |
| Blueprint §5, Grup E | Tidak ada layar lain yang menyediakan kode itu |

**Kutipan**

> Field: lokasi utama induk (dropdown), nama ruangan, nomor resmi (terbit dari format tenant–lokasi–sub), foto, saklar aktif/nonaktif

**Akibat**

Segmen ketiga nomor ruangan adalah kode dua digit yang ditetapkan pengurus dengan pola berjarak — 10, 20, 30 — supaya ruangan baru dapat disisipkan di antaranya tanpa menomori ulang seluruh gedung. Blueprint menulis nomor resmi "terbit dari format", dan itu terbaca sebagai urut otomatis.

Dua hal yang berbeda: urut otomatis menghasilkan 1, 2, 3 dan menghapus celah yang justru menjadi alasan skemanya ada. Nomor ruangan juga tidak pernah berubah (FR-04), jadi kekeliruan di sini permanen.

Tidak ada field untuk kode itu di SCR-E04, dan tidak ada layar lain di Grup E yang menyediakannya. Bila dibangun apa adanya, kode ruangan tidak pernah dapat diisi manusia.

**Yang perlu diputuskan pemilik proyek**

Apakah kode dua digit sub-lokasi menjadi field tersendiri di SCR-E04 dengan validasi keunikan per Lokasi Utama, atau dibangkitkan sistem dengan pola kelipatan sepuluh dan tetap dapat ditimpa petugas.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-28), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-37 — SCR-E03 dan SCR-D02 menampilkan hal yang sama dengan aksi berbeda

**Tingkat:** Minor · **Urgensi Fase:** Nanti · **Sesi:** 4 · **Status:** `Ditutup`

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §5, SCR-E03 | "tab: Karakteristik · Daftar Aset · QR Ruangan · Riwayat Perubahan; tombol: Edit · Kelola Karakteristik · Unduh QR · Mulai Audit" |
| Blueprint §5, SCR-D02 | "blok karakteristik ruangan; daftar aset di ruangan tersebut dengan jumlah; tombol aksi: Tambah Aset di Ruangan Ini · Pindahkan Aset · Mulai Audit Ruangan Ini" |
| MRD v9.5 FR-06 | "Isi halaman QR ruangan: detail karakteristik, daftar aset, tombol aksi (tambah aset, pindahkan aset, mulai audit)" |
| Blueprint §3 | Dua simpul terpisah: 3.2 Halaman QR Ruangan · 4.3 Detail Ruangan |
| Blueprint §8 | SCR-D02 Mobile-first · SCR-E03 Both |
| Blueprint §11, ST-05 | "Jangan membuat satu screen untuk dua role dengan tombol yang disembunyikan bergantian" |

**Kutipan**

> tab: Karakteristik · Daftar Aset · QR Ruangan · Riwayat Perubahan; tombol: Edit · Kelola Karakteristik · Unduh QR · Mulai Audit

**Akibat**

Keduanya menampilkan header ruangan, karakteristik, dan daftar aset. Yang berbeda hanya susunan aksinya, dan perbedaannya tidak pernah dijelaskan: "Tambah Aset di Ruangan Ini" dan "Pindahkan Aset" hanya ada di SCR-D02; "Edit", "Kelola Karakteristik", dan "Unduh QR" hanya ada di SCR-E03. Tidak ada kalimat yang menerangkan mengapa petugas boleh menambah aset setelah memindai stiker ruangan tetapi tidak dari Detail Ruangan yang menampilkan ruangan yang sama.

SCR-D02 sendiri setia pada FR-06 — daftar aksinya persis yang disebut MRD. Yang tidak punya dasar adalah ketiadaan aksi itu di SCR-E03.

Risikonya bukan salah aturan, melainkan dua layar yang perlahan digabung pembangunnya karena isinya mirip, lalu ST-05 dilanggar tanpa sadar — satu layar dengan tombol yang muncul bergantian menurut jalan masuknya.

**Yang perlu diputuskan pemilik proyek**

Apakah SCR-E03 memperoleh aksi yang sama dengan SCR-D02 — keduanya menjadi satu layar dengan dua jalan masuk — atau pembagian perannya dinyatakan eksplisit: SCR-D02 titik masuk lapangan, SCR-E03 titik masuk pengelolaan.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-29), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-38 — Sembilan layar Grup E, F, dan G tidak punya baris §9.2

**Tingkat:** Major · **Urgensi Fase:** Nanti · **Sesi:** 4 · **Status:** `Ditutup` · **Lintas-seksi:** §9 (sesi 7 selesai)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §9.1 | "Tujuh state wajib dipikirkan untuk setiap screen" |
| Blueprint §9.2 | Judulnya "Pemetaan Screen → Pola + State Khusus"; sembilan layar tidak punya baris |
| Blueprint §5 | Kesembilan layar ada lengkap dengan elemen fungsionalnya |
| `docs/design/UIB_COVERAGE.md` | Sel §9.2 kosong untuk kesembilannya; tidak satu pun tertutup rujukan rentang |
| `docs/ROADMAP.md` §21 | "error/loading/empty state tersedia" — syarat sub-pengembangan dianggap selesai |

**Kutipan**

> Tujuh state wajib dipikirkan untuk setiap screen. Agar tidak diulang 114 kali, di bawah ini didefinisikan tujuh pola; Section 9.2 memetakan setiap screen ke pola dan menambahkan state khusus yang tidak tercakup pola.

**Akibat**

§9.2 menjanjikan pemetaan untuk setiap screen. Sembilan layar di bagian sesi ini tidak memperolehnya, dan pada sebagian di antaranya yang hilang bukan sekadar nama pola:

| Layar | Pola yang tampak jelas | Yang ikut hilang |
|---|---|---|
| SCR-E01 | ST-P1 | Penanda kode 99 tidak punya keadaan; lihat juga U-35 |
| SCR-E05 | ST-P1 + ST-P2 | "simpan menghasilkan baris riwayat" tanpa Success; AC-04 melarang Auditor tanpa bentuk Disabled |
| SCR-E07 | ST-P5 sebagian | K-05 melarang QR ruangan dicetak — tidak ada Disabled yang menyatakannya |
| SCR-F06 | ST-P2 | Pengembalian yang melewati tenggat (BR-134) tanpa Warning |
| SCR-F10 | — | Layar pemblokir tanpa satu pun state; lihat U-45 |
| SCR-G02 | ST-P2 | — |
| SCR-G05 | ST-P2 | "Sistem menyimpan SATU penawaran final" (FR-12 Jalur B) tanpa Disabled |
| SCR-G07 | ST-P5 | Kunci "unggah terkunci selama belum dicetak" hanya tercatat di SCR-G08 |
| SCR-G13 | ST-P1 + ST-P5 | Status pembayaran tidak dienumerasi; lihat U-53 |

Sel kosong ini sudah dicatat mesin sejak sesi 1, tetapi sesi 1 menyatakan sendiri bahwa sel kosong bukan temuan sampai diverifikasi. Verifikasinya dijalankan di sesi ini: kesembilannya benar-benar tidak punya baris, dan tidak satu pun tertutup rujukan rentang seperti `SCR-H01–H07`.

SCR-E06 dan SCR-F01 sengaja tidak dimasukkan ke sini — keduanya layar append-only dan dicatat terpisah di U-39, atas keputusan pemilik proyek 15 September 2026.

**Tambahan bukti — sesi 7, 16 September 2026**

Diperiksa ulang dari sisi §9. Kesembilan sel kosong tetap nyata. Satu-satunya rujukan borongan di §9.2 tetap `SCR-H01–H07`, dan rujukan itu tidak menutupi satu pun layar ini. SCR-F10 juga bermasalah di sisi §8, dan itu tercatat di U-45.

Tidak ada pekerjaan pemeriksaan yang tersisa. Perbaikannya adalah penulisan baris di sesi 8.

**Yang perlu diputuskan pemilik proyek**

Apakah sesi 8 menambahkan baris §9.2 untuk kesembilan layar, atau §9.2 diberi kalimat penutup bahwa layar tanpa baris memakai polanya saja tanpa state khusus. Pilihan kedua lebih murah tetapi menghapus tempat bagi state khusus yang memang ada pada sebagian layar di tabel atas.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-5), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-39 — SCR-E06 dan SCR-F01 layar append-only tanpa baris §9.2

**Tingkat:** Major · **Urgensi Fase:** Nanti · **Sesi:** 4 · **Status:** `Ditutup` · **Lintas-seksi:** §9.3 S-04 (sesi 7 selesai)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §9.3, S-04 | "Screen append-only (SCR-C14, SCR-E06, SCR-F01, SCR-K02) tidak boleh memiliki tombol ubah maupun hapus dalam keadaan apa pun" |
| Blueprint §9.2, SCR-C14 | "Disabled mutlak: tidak ada tombol hapus/edit sama sekali (append-only)" |
| Blueprint §9.2, SCR-K02 | "Disabled mutlak: tidak ada tombol ubah/hapus" |
| Blueprint §9.2, SCR-E06 dan SCR-F01 | Tidak ada baris sama sekali |
| `docs/design/FOUNDATION.md` §8 | "Tidak ada tombol pada baris linimasa — tidak ada ikon pensil, tidak ada menu tiga titik" |
| MRD v9.5 BR-20 | "Seluruh tabel riwayat bersifat APPEND-ONLY. Data lama tidak pernah ditimpa maupun dihapus" |
| MRD v9.5 BR-102 | "Sistem membuat BARIS PENYESUAIAN BARU; riwayat lama tetap tersimpan" |

**Kutipan**

> S-04 | Screen append-only (SCR-C14, SCR-E06, SCR-F01, SCR-K02) tidak boleh memiliki tombol ubah maupun hapus dalam keadaan apa pun | BR-20, BR-102, NFR-13

**Akibat**

S-04 menyebut empat layar. Dua di antaranya memperoleh baris §9.2 yang mengulang larangan itu sebagai "Disabled mutlak"; dua sisanya tidak punya baris sama sekali.

Larangannya tetap berlaku — S-04 mengikat tanpa bantuan §9.2 — tetapi pembangun bekerja per layar: ia membaca §5 lalu §9.2, dan pada SCR-E06 serta SCR-F01 tidak menemukan apa pun. Bedanya nyata. Pada SCR-C14, kelalaian memasang tombol hapus tertangkap dua kali; pada SCR-E06 dan SCR-F01 tidak tertangkap sekali pun di tingkat layar.

Rumusan §5 keduanya juga lebih longgar daripada S-04 — SCR-E06 menulis "Linimasa append-only" tanpa menyebut larangan tombol, SCR-F01 tidak menyebut append-only sama sekali. Itu dicatat sebagai bukti tambahan pada **U-30**, bukan nomor baru, atas keputusan pemilik proyek 15 September 2026.

**Tambahan bukti — sesi 7, 16 September 2026**

Sisi §9.1 dan §9.3 sudah diperiksa.

- **Tidak ada pola untuk layar hanya-tambah.** Dua layar S-04 yang punya baris, SCR-C14 dan SCR-K02, sama-sama dipetakan ke ST-P1 (pola daftar), lalu menambahkan "Disabled mutlak" di kolom state khusus. Blueprint sendiri memakai jalan itu. Karena itu, SCR-E06 dan SCR-F01 dapat mengikuti preseden yang sama tanpa pola baru.
- **MRD memang menyatakan kedua tabelnya hanya-tambah.** Section 7.3 memuat `location_characteristic_histories` dan `asset_transfers`.

Pilihan antara pola kedelapan atau baris ST-P1 ditambah "Disabled mutlak" jatuh ke sesi 8.

**Yang perlu diputuskan pemilik proyek**

Tidak ada keputusan terpisah. Nomor ini ditutup bersama U-38 bila §9.2 dilengkapi. Bila U-38 diselesaikan dengan kalimat penutup alih-alih baris baru, SCR-E06 dan SCR-F01 tetap memerlukan barisnya sendiri, karena S-04 menuntut keadaan Disabled yang tidak dibawa pola mana pun.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-5), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-40 — §7 tidak merender SCR-F08 bagi dua penandatangan BA Hibah

**Tingkat:** Major · **Urgensi Fase:** Nanti · **Sesi:** 4 · **Status:** `Ditutup` · **Lintas-seksi:** §7 (sesi 7 selesai)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §7 | SCR-F08 Hibah Antar Tenant — Admin ✓ · Inventaris ✓ · Sarpras — · Bendahara — · Sekretariat — · Romo — · Auditor — |
| MRD v9.5 Section 8 | Baris "Tanda tangan BA Hibah Antar Tenant": Admin — · Inventaris ✓ · Sarpras ✓ · Romo ✓ |
| `docs/prd/05-pemindahan-aset.md` BR-154 | "BA Hibah Antar Tenant: **3 penandatangan** — Inventaris & Sie Sarpras tenant asal + Romo Kepala Paroki" |
| MRD v9.5 FR-19 | "Cetak — Berita Acara Hibah Antar Tenant" |
| Blueprint §7, AC-03 | "Kolom Romo pada SCR-G07, SCR-J03, dan SCR-I14 bernilai ✓ dalam arti 'dapat membuka & mencetak dokumen untuk ditandatangani', bukan dalam arti dapat mengubah data" |
| Blueprint §7, AC-07 | "Nilai — berarti screen dan menunya tidak dirender; akses langsung lewat URL berakhir di SCR-A06" |

**Kutipan**

> AC-03 | Kolom Romo pada SCR-G07, SCR-J03, dan SCR-I14 bernilai ✓ dalam arti "dapat membuka & mencetak dokumen untuk ditandatangani", bukan dalam arti dapat mengubah data | Section 8 (Export Laporan seluruh role)

**Akibat**

AC-03 dibuat justru untuk keadaan ini: role yang menandatangani dokumen fisik tetap perlu jalan untuk membukanya. Tiga layar dokumen disebut di sana. SCR-F08 tidak — padahal BA Hibah punya tiga penandatangan, dan dua di antaranya, Sarpras dan Romo, memperoleh `—` di §7.

Menurut AC-07, `—` berarti layar dan menunya tidak dirender sama sekali, dan akses langsung lewat URL berakhir di SCR-A06. Jadi dua orang yang wajib menandatangani dokumen itu tidak punya cara membukanya di dalam sistem.

Bacaan yang tidak mengarang aturan sudah tersedia: `docs/INDEX.md` § Source of Truth Priority menaruh PRD di peringkat 2 dan Blueprint di peringkat 3, jadi BR-154 dan Section 8 menang. Yang belum ada adalah bentuk perbaikannya.

Satu hal yang memengaruhi bentuk itu: SCR-F08 memuat dua hal sekaligus. Langkah 1–3 adalah wizard pemindahan kepemilikan; langkah 4–5 adalah dokumen cetak dan unggah. Kewenangan keduanya tidak sama, dan Grup J sudah punya preseden pemisahannya — SCR-J01 mencatat penghapusan, SCR-J03 mencetak BA-nya sebagai layar tersendiri dengan kolom kewenangan berbeda.

**Tambahan bukti — sesi 5, 15 September 2026**

Grup J menyediakan pembanding yang menunjukkan SCR-F08 memang penyimpangan, bukan pola. SCR-J03 Cetak BA Penghapusan memikul kewajiban sejenis — BR-26 menuntut empat penandatangan: Pelaksana, Inventaris, Sie Sarpras, Romo — dan di sana §7 merender layarnya bagi seluruh penandatangan:

| Layar | Penandatangan menurut MRD | Nilai §7 bagi mereka | AC-03 menyebutnya? |
|---|---|---|---|
| SCR-J03 BA Penghapusan | Inventaris, Sarpras, Romo (Section 8) | Inventaris `✓`, Sarpras `✓`, Romo `✓` | Ya |
| SCR-I14 BA Rekap Audit | Inventaris, Romo, Auditor (Section 8, BR-94) | Inventaris `✓`, Romo `✓`, Auditor `✓` | Ya |
| **SCR-F08 BA Hibah** | **Inventaris, Sarpras, Romo (BR-154)** | **Inventaris `✓`, Sarpras `—`, Romo `—`** | **Tidak** |

Dua dari tiga dokumen BA memperlakukan penandatangannya secara konsisten, dan keduanya disebut AC-03. Hanya SCR-F08 yang tidak, pada kedua hal sekaligus. Itu memperkuat bacaan bahwa yang keliru §7 dan AC-03 pada baris F08, bukan aturan penandatangannya.

**Tambahan bukti — sesi 7, 16 September 2026**

Sisi §7 sudah diperiksa, dan tiga bagian lain Blueprint memihak Sarpras dan Romo.

| Tempat | Yang tertulis |
|---|---|
| Blueprint §6 UF-07, baris 543 | "Terbit BA Hibah draft → cetak → TTD fisik (Inventaris, **Sarpras, Romo**) → scan". Satu-satunya layar alur ini SCR-F08 |
| Blueprint §2, P-06 Romo | "Membuka & mencetak dokumen yang perlu ditandatangani (PO, BA Penghapusan, BA Rekap Audit, **BA Hibah**) — SCR-N01" |
| `database/seeders/RolePermissionSeeder.php` | Kapabilitas `asset.grant.sign` diberikan kepada `inventaris`, `sarpras`, dan `romo` |
| Blueprint §7, AC-03 | Dasar: "Section 8 (Export Laporan seluruh role)" |
| MRD v9.5 Section 8, baris 3100 | "Export Laporan" ✓ bagi ketujuh role |
| Blueprint §7 | SCR-G07 dan SCR-J03: Bendahara `L`, Sekretariat `L`, Auditor `—`. SCR-I14: Sarpras `L` |

UF-07 sendiri menyebut Sarpras dan Romo sebagai penandatangan, pada alur yang satu-satunya layarnya SCR-F08. §2 menugaskan Romo mencetak BA Hibah. Repositori juga sudah memberi keduanya kapabilitas tanda tangan hibah. Jadi §7 yang menyendiri. §2 menunjuk SCR-N01 sebagai pintu Romo, dan itu mungkin jalan keluar, tetapi U-81 sudah mencatat bahwa kartu dokumen cetak di SCR-N01 tidak cocok untuk dokumen yang hanya terbit dari transaksinya.

Dua kelemahan AC-03 ikut terbukti:

1. **Dasarnya tidak dapat menghasilkan nilai yang tertulis.** Baris "Export Laporan" berlaku sama bagi ketujuh role, tetapi §7 memberi nilai berbeda pada layar dokumen yang sama. Pada SCR-G07 hasilnya Romo ✓, Bendahara dan Sekretariat `L`, Auditor `—`. Satu dasar yang seragam tidak dapat menghasilkan tiga nilai.
2. **Catatannya hanya menjelaskan Romo.** Sarpras memperoleh ✓ pada SCR-J03 dengan alasan yang sama, yaitu sebagai penandatangan BA Penghapusan, tanpa catatan apa pun.

**Yang perlu diputuskan pemilik proyek**

Apakah AC-03 diperluas memuat SCR-F08 — kolom Sarpras dan Romo menjadi ✓ dalam arti "membuka & mencetak" — atau langkah dokumen SCR-F08 dipecah menjadi layar tersendiri mengikuti pola SCR-J01 dan SCR-J03.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-30), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-41 — SCR-F08 tidak menyebut kolom tanda tangan BA Hibah

**Tingkat:** Minor · **Urgensi Fase:** Nanti · **Sesi:** 4 · **Status:** `Ditutup`

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §5, SCR-F08 | "(4) Terbitkan BA Hibah draft; (5) Cetak → unggah scan ber-TTD" |
| Blueprint §5, SCR-G07 | "Pratinjau dokumen dengan kolom tanda tangan Sarpras & Romo" |
| Blueprint §5, SCR-G12 | "Pratinjau dokumen dengan kolom TTD Vendor, M&E, Sarpras" |
| `docs/prd/05-pemindahan-aset.md` BR-154 | Tiga penandatangan; "Tenant tujuan **tidak** jadi penandatangan (aset baru mengikuti alur Perolehan standar)" |
| Blueprint §0, K-09 | "Tanda tangan dilakukan fisik. Tidak ada screen 'tanda tangan' di sistem — hanya cetak dan unggah hasil scan" |

**Kutipan**

> Wizard: (1) Pilih aset; (2) Pilih tenant tujuan; (3) Tinjau akibat — panel penegas …; (4) Terbitkan BA Hibah draft; (5) Cetak → unggah scan ber-TTD

**Akibat**

Dua layar dokumen lain menyebut kolom tanda tangannya kata demi kata; SCR-F08 tidak menyebut satu pun. Dokumen cetak tanpa kolom yang ditetapkan berarti pembangun menebak jumlah dan namanya.

BR-154 kebetulan memuat jebakan yang persis akan ditebak keliru: tenant tujuan **bukan** penandatangan. Pada dokumen yang namanya "Antar Tenant", asumsi wajar justru sebaliknya.

K-09 sendiri dipatuhi SCR-F08 — tidak ada layar tanda tangan, hanya cetak dan unggah. Yang kurang hanya isi dokumennya.

**Yang perlu diputuskan pemilik proyek**

Tidak ada. Sesi 8 menyalin ketiga penandatangan BR-154 ke elemen SCR-F08, sejajar dengan SCR-G07 dan SCR-G12.

**Catatan Penutupan:** Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-42 — Buku Perpindahan Antar Tenant dan status Tertahan tidak punya tempat

**Tingkat:** Major · **Urgensi Fase:** Sekarang · **Sesi:** 4 · **Status:** `Ditutup` · **Lintas-seksi:** SCR-B01 (sesi 3, selesai — terkait U-22 dan U-23), SCR-N03 (sesi 6)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| MRD v9.5 BR-175 | "Status perpindahan memiliki nilai **Tertahan** yang wajib tampil pada dashboard **kedua tenant** bila salah satu langkah gagal atau belum dijalankan" |
| MRD v9.5 DD-50 | "Status perpindahan: Diajukan → Ditutup di Asal → Terbit di Tujuan → Selesai, dengan Tertahan sebagai status pemulihan. Untuk pinjam: Diajukan → Berjalan → Dikembalikan → Selesai" |
| `docs/prd/05-pemindahan-aset.md` | Buku Perpindahan Antar Tenant dengan kolom dan status lengkap |
| Blueprint §5, Grup F | Tidak ada layar buku perpindahan; SCR-F01 hanya riwayat pemindahan di dalam tenant |
| Blueprint §5, SCR-B01 | Sembilan blok dashboard; tidak satu pun memuat perpindahan antar tenant tertahan |
| Blueprint §3 | Simpul 5.5 "Antar Tenant (Pinjam · Hibah)" — dua layar, tanpa buku |
| Blueprint §0, K-01 dan K-02 | Tidak ada tampilan maupun dashboard agregat lintas tenant |
| `docs/ROADMAP.md` §20 | Checkpoint 2.10 Dashboard Provider dan 2.11 Dashboard UI — di dalam fase berjalan |

**Kutipan**

> Status perpindahan memiliki nilai Tertahan yang wajib tampil pada dashboard kedua tenant bila salah satu langkah gagal atau belum dijalankan. Tanpa buku ini, perpindahan yang gagal separuh jalan tidak terlihat oleh siapa pun sampai stock opname berikutnya, dan asetnya hilang dari kedua tenant sekaligus.

**Akibat**

BR-175 menuliskan alasannya sendiri, dan alasan itu adalah aset yang lenyap dari dua tenant sekaligus. Kewajibannya menyentuh dua tempat, dan keduanya kosong di Blueprint: layar untuk membaca bukunya, dan blok dashboard untuk status Tertahan.

Ada ketegangan yang wajib dinyatakan, bukan dipecahkan sendiri di sini: K-01 dan K-02 melarang tampilan dan dashboard lintas tenant, sementara BR-175 mewajibkan satu baris status muncul di dashboard kedua tenant. Keduanya dapat hidup berdampingan — yang tampil adalah perpindahan yang menyangkut tenant aktif, bukan agregat dua tenant — tetapi tidak ada satu dokumen pun yang menuliskannya, dan menuliskannya sendiri berarti mengarang aturan.

Urgensinya `Sekarang` atas keputusan pemilik proyek 15 September 2026, walau pemindahan antar tenant sendiri baru Fase 5. Alasannya: blok dashboard adalah milik checkpoint 2.10 dan 2.11 yang ada di dalam fase berjalan, dan komposisi dashboard 7/7 role di `docs/design/DASHBOARD_BLOCK_MAPPING.md` sudah berstatus Ratified. Keputusan yang turun belakangan berarti menyisipkan blok ke pemetaan yang sudah beku.

**Tambahan bukti — sesi 6, 15 September 2026, sisi notifikasi**

Pertanyaan yang diserahkan ke sesi ini: apakah status Tertahan menerbitkan notifikasi, dan apakah §5 menyebutnya.

**Tidak, dan tidak.** BR-175 baris 850 menyebut satu tempat saja: "Status perpindahan memiliki nilai Tertahan yang wajib tampil pada **dashboard** kedua tenant bila salah satu langkah gagal atau belum dijalankan." Kata notifikasi tidak muncul, tidak di BR-175, tidak di DD-50, dan tidak di `docs/prd/05-pemindahan-aset.md`. Daftar kelompok notifikasi pada SCR-N03 memang tidak menyebut Tertahan, dan itu **benar** terhadap requirement — bukan lubang.

Jadi bentuk yang diputuskan D-5 tetap utuh: blok SCR-B01 tersendiri, dan layar Buku Perpindahan Antar Tenant sendiri di Grup F. Tidak ada sisi Grup N yang perlu ditambahkan.

Satu akibat yang perlu dicatat justru muncul dari sini. BR-175 menuntut Tertahan tampil di dashboard **kedua** tenant, sementara satu sesi hanya memegang satu tenant aktif (K-01). Pengguna yang tidak punya baris role di tenant seberang tidak akan pernah melihatnya dari sisi sana. Bila perpindahan tertahan karena tenant seberang belum menjalankan langkahnya, dan tidak ada notifikasi yang menyeberang, satu-satunya cara tenant seberang mengetahuinya adalah seseorang di sana kebetulan membuka dashboardnya. Itu persis keadaan yang BR-175 hendak cegah dengan kalimat penutupnya — "perpindahan yang gagal separuh jalan tidak terlihat oleh siapa pun sampai stock opname berikutnya". Apakah itu berarti Tertahan **perlu** menerbitkan notifikasi adalah pertanyaan requirement, bukan pertanyaan Blueprint, dan tempatnya PRD-05.

**Yang perlu diputuskan pemilik proyek**

**Sudah diputuskan pemilik proyek, 15 September 2026.** Dua-duanya:

**(a) Buku Perpindahan Antar Tenant memperoleh ID layar sendiri di Grup F**, bukan tab di SCR-F01. Alasannya S-04: SCR-F01 layar append-only yang "tidak boleh memiliki tombol ubah maupun hapus dalam keadaan apa pun", sedangkan baris berstatus Tertahan justru wajib dapat ditindak — dilanjutkan langkah keduanya atau dipulihkan. Menaruhnya di dalam SCR-F01 berarti melanggar S-04, atau membuat Tertahan menjadi baris mati yang tidak dapat diapa-apakan — padahal menindaknya adalah alasan buku ini ada. Alasan kedua: penulisan ke Central DB tunduk BR-179 dan BR-180 (kewenangan tulis eksplisit per tabel, satu gerbang tunggal, wajib mencatat tenant asal), aturan yang tidak berlaku bagi riwayat pemindahan tenant biasa.

**(b) Status Tertahan menjadi blok SCR-B01 tersendiri**, bukan menumpang blok yang sudah ada. Alasannya: blok peminjaman hanya mengenal peminjaman, sehingga hibah yang tertahan tidak punya tempat di sana — dan hibah justru yang paling berbahaya bila macet, karena asetnya sudah ditutup di tenant asal tetapi belum terbit di tenant tujuan. Bloknya cukup berisi angka dan tautan ke layar (a).

**Yang masih terbuka, dan wajib diselesaikan sebelum layar dibangun**

1. **Kalimat yang mendamaikan K-01/K-02 dengan BR-175 belum ada di dokumen mana pun.** Blueprint tidak berwenang menuliskannya (§0), jadi tempatnya `docs/prd/05-pemindahan-aset.md` lebih dulu, lalu ADR baru bila perlu. Bunyi yang diusulkan sesi ini, sebagai bahan bukan keputusan: "Blok perpindahan antar tenant tertahan menampilkan hanya baris yang tenant aktifnya menjadi asal atau tujuan, tanpa angka gabungan kedua tenant. Ini bukan pengecualian terhadap BR-167 — setiap tenant melihat sisinya sendiri atas transaksi yang sama."
2. **U-23 tetap prasyarat.** `DASHBOARD_BLOCK_MAPPING.md` berstatus Ratified sementara kelasnya dalam urutan sumber kebenaran belum ditetapkan. Menambah blok ke pemetaan itu tanpa dasar tertulis berarti mengulang pertengkaran yang sama pada dokumen turunan berikutnya.

**Akibat yang wajib diurus sesi 8**

Keputusan (a) menambah satu layar. Jumlah screen naik dari 114 menjadi 115, dan itu menyentuh §5 (ID baru di Grup F), §7, §8, §9.2, §10.1, `docs/design/UIB_COVERAGE.md`, serta aritmetika pembagian sesi di §5 berkas ini yang sekarang berbunyi 27 + 38 + 40 + 9 = 114.

**Catatan Penutupan:** Bentuknya diputuskan 15 September 2026 — layar sendiri di Grup F + blok SCR-B01 sendiri. Belum ditutup: kalimat pendamai K-01/BR-175 di PRD-05, dan U-23 sebagai prasyarat · Sisi dokumen di luar Blueprint selesai 16 September 2026: `docs/prd/05-pemindahan-aset.md` § Status Tertahan dan Batasan Satu Tenant Aktif; `docs/prd/11-dashboard-laporan.md` butir Tertahan. Tetap terbuka sampai Blueprint ditulis ulang sesi 8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) · Layar SCR-F11 dan blok dashboard Tertahan ditulis; tindakan pemulihan Tertahan dicatat sebagai U-98

---

### U-43 — SCR-F07 memisahkan tenant tujuan dari Peminjam, dan siklus pinjamnya tidak punya penutup

**Tingkat:** Major · **Urgensi Fase:** Nanti · **Sesi:** 4 · **Status:** `Ditutup` · **Lintas-seksi:** SCR-L11 Master Peminjam (sesi 5 selesai)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §5, SCR-F07 | "Pilih aset; pilih tenant tujuan; data peminjam; tanggal rencana kembali; panel penegas …" |
| `docs/prd/05-pemindahan-aset.md` BR-155 | "Pinjam Antar Tenant dicatat via mekanisme Peminjaman Sementara (BR-131–135). Tenant tujuan = entry Master Peminjam format 'Internal — Tenant [Kode]'. **Tanpa tabel baru**; notifikasi keterlambatan berlaku sama (BR-134/158)" |
| MRD v9.5, BR-155 | "Tenant tujuan dicatat sebagai entry Master Peminjam dengan format Instansi 'Internal — Tenant [Kode]'. Tidak ada tabel data baru" |
| Blueprint §5, SCR-F04 | "pilih Peminjam dari master" |
| Blueprint §5, SCR-F05 | "Tabel: aset, peminjam, instansi, tanggal pinjam, rencana kembali, sisa hari / keterlambatan" — tanpa penyebutan antar tenant |
| Blueprint §5, SCR-F06 | "Ringkasan peminjaman; field pihak pengembali; tanggal kembali; catatan kondisi" — tanpa penyebutan antar tenant |
| MRD v9.5 DD-50 | Siklus pinjam antar tenant: Diajukan → Berjalan → Dikembalikan → Selesai |

**Kutipan**

> SCR-F07 | Pinjam Antar Tenant | Meminjamkan aset ke tenant lain | Pilih aset; pilih tenant tujuan; data peminjam; tanggal rencana kembali; panel penegas "Data tetap di tenant asal · Tenant tujuan TIDAK dapat melihat aset ini · Konfirmasi dilakukan di luar sistem"

**Akibat**

Dua hal, dan keduanya menyentuh bentuk layar.

**Pertama, isiannya.** BR-155 menetapkan tenant tujuan **adalah** entry Master Peminjam berformat "Internal — Tenant [Kode]" — justru supaya tidak lahir mekanisme kedua untuk hal yang sama. SCR-F07 menulisnya sebagai dua isian terpisah, "pilih tenant tujuan" dan "data peminjam", yang membaca seolah ada dropdown tenant berdiri sendiri di samping master Peminjam. Bila dibangun begitu, sistem punya dua cara mencatat peminjaman, persis yang dicegah BR-155.

**Kedua, penutupnya.** Tidak ada layar yang menutup pinjaman antar tenant. SCR-F05 dan SCR-F06 melayani peminjaman biasa dan tidak menyebut bentuk antar tenant sama sekali, padahal BR-155 menyatakan notifikasi keterlambatan berlaku sama dan DD-50 memberi siklusnya empat status. Blueprint berhenti di penerbitan.

Bila bacaan BR-155 diikuti, penutupnya sebenarnya gratis: peminjaman antar tenant adalah baris peminjaman biasa, jadi SCR-F05 dan SCR-F06 sudah melayaninya tanpa layar tambahan. Yang kurang hanya kalimat yang menyatakannya.

**Tambahan bukti — sesi 5, 15 September 2026**

Sisi Master Peminjam diperiksa. SCR-L11 menulis "Tabel: nama, instansi/paroki asal, nomor telepon, alamat — seluruhnya wajib", yang menyalin BR-148 baris 520 tepat. Yang tidak disalin: konvensi yang BR-155 baris 526 tetapkan — "Tenant tujuan dicatat sebagai entry Master Peminjam dengan format Instansi 'Internal — Tenant [Kode]'".

Jadi kedua ujung mekanisme BR-155 sama-sama diam. SCR-F07 memisahkan "tenant tujuan" dari Peminjam seolah dua hal berbeda, dan SCR-L11 tidak menyediakan bentuk entri yang mendamaikannya. Satu keputusan — apakah SCR-F07 memakai Master Peminjam sesuai BR-155 — menutup keduanya; dua nomor akan menulis temuan yang sama dengan kata lain.

§10.1 memperkuatnya sekali lagi: baris SCR-L11 mengisi kolom BR/NFR dengan `—`, sehingga BR-148 maupun BR-155 tidak tercatat mengikatnya (lihat U-69).

**Yang perlu diputuskan pemilik proyek**

Apakah elemen SCR-F07 diubah menjadi "pilih Peminjam dari master (entry Internal — Tenant [Kode])" mengikuti BR-155, dan apakah SCR-F05 serta SCR-F06 dinyatakan melayani kedua bentuk — atau pinjam antar tenant memperoleh layar pemantauan dan pengembaliannya sendiri.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-31), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-44 — Pengecualian mutlak BR-165 tidak muncul di Grup F

**Tingkat:** Major · **Urgensi Fase:** Nanti · **Sesi:** 4 · **Status:** `Ditutup` · **Lintas-seksi:** Grup J penghapusan (sesi 5 selesai), §5 Grup L SCR-L07 (sesi 5 selesai), §9.1 ST-P4 (sesi 7 selesai)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| MRD v9.5 BR-165 | "**PENGECUALIAN MUTLAK**: penanda mengunci_transaksi TIDAK PERNAH memblokir pencatatan penghapusan maupun hibah — tanpa pengecualian ini aset berstatus Hilang atau Rusak Berat akan terperangkap, tidak dapat dipindahkan sekaligus tidak dapat dikeluarkan dari pembukuan" |
| MRD v9.5 BR-138 | "Status Hilang, Dihapus, Dihibahkan, dan Nonaktif (Diganti) juga bernilai ya" |
| Blueprint §5, SCR-F02 | "(4) Layar pemeriksaan larangan" |
| Blueprint §9.2, SCR-F02 | "Error pemblokir wajib ditampilkan dengan alasan spesifik: aset dalam PO aktif · aset Dalam Proses Penghapusan · ruangan tujuan nonaktif" |
| Blueprint §5 dan §9.2, SCR-F08 | Tidak menyebut mengunci_transaksi sama sekali |
| Blueprint §9.1, ST-P4 | "Tombol aksi yang terhalang penanda mengunci_transaksi ditampilkan nonaktif disertai alasannya, bukan disembunyikan" |
| Blueprint §5, SCR-C16 | "peringatan bila status baru mengunci transaksi" |

**Kutipan**

> PENGECUALIAN MUTLAK: penanda mengunci_transaksi TIDAK PERNAH memblokir pencatatan penghapusan maupun hibah

**Akibat**

Blueprint menyebut `mengunci_transaksi` di beberapa tempat, dan selalu sebagai penghalang. Pengecualiannya tidak disebut satu kali pun.

Akibatnya paling berat di SCR-F08. Status "Dihibahkan" sendiri bernilai `mengunci_transaksi = ya`, dan status Hilang serta Rusak Berat adalah justru aset yang paling mungkin dihibahkan atau dihapus. Aturan yang dibaca apa adanya akan mengunci jalan keluarnya.

Pola ST-P4 memperkuat arah yang salah: ia menyuruh menonaktifkan tombol yang terhalang penanda, tanpa menyebut bahwa tombol Hapus dan tombol Hibah dikecualikan. Layar detail yang dibangun dari ST-P4 apa adanya akan mematikan dua tombol yang seharusnya tetap hidup — dan asetnya terperangkap persis seperti yang diperingatkan BR-165 dengan kalimatnya sendiri.

Tidak ada aturan baru yang dibutuhkan. BR-165 sudah menetapkannya dua kali di MRD; yang kurang hanya tempatnya di Blueprint. Sisi penghapusan jatuh di Grup J, jatah sesi 5; sisi hibah dicatat di sini.

**Tambahan bukti — sesi 5, 15 September 2026**

Sisi penghapusan diperiksa, dan pengecualian mutlak itu tidak muncul di tiga tempat yang memerlukannya.

**(a) SCR-J01, layar tempat penghapusan dicatat.** Elemennya hanya menyebut pemilihan aset, alasan, catatan, dan penegasan penyusutan; §9.2 SCR-J01 hanya menambah peringatan yang sama. §10.1 yang paling menentukan:

| Baris §10.1 | BR yang tercatat |
|---|---|
| SCR-J01 | BR-24, BR-103, BR-138 — **BR-165 tidak ada** |
| SCR-J02, SCR-J03, SCR-J04 | BR-25, **BR-165** |

BR-165 tercatat pada ketiga layar lanjutan — cetak, unggah, pantau — dan tidak pada satu-satunya layar yang pencatatannya memang tidak boleh diblokir. Justru terbalik dari yang aturan itu maksudkan.

**(b) SCR-C03, tempat tombolnya berada.** §9.2 SCR-C03 menulis "Disabled beralasan untuk aksi yang terhalang `mengunci_transaksi`, PO aktif, atau proses penghapusan", tanpa pengecualian; ST-P4 menulis hal yang sama pada tingkat pola. Dibangun apa adanya, aset berstatus Hilang atau Rusak Berat — keduanya bernilai `mengunci_transaksi` pada matriks seed FR-20 — menemukan tombol Catat Penghapusan dalam keadaan nonaktif. Itu persis jebakan yang BR-165 sebutkan: "tanpa pengecualian ini aset berstatus Hilang atau Rusak Berat akan terperangkap, tidak dapat dipindahkan sekaligus tidak dapat dikeluarkan dari pembukuan".

**(c) SCR-L07, tempat arti penanda dijelaskan.** Elemennya menyediakan "panel penjelasan arti tiap penanda", dan §10.1 menelusuri SCR-L07 ke "FR-20 seluruhnya" beserta BR-165. FR-20 memuat pengecualian itu sebagai bagian Batas Penanda, satu paragraf di bawah matriks seed. Panel penjelasannya tidak memuatnya, sehingga Admin yang membuat status baru tidak diberi tahu bahwa `mengunci_transaksi` punya satu batas yang tidak dapat ia ubah.

**Tambahan bukti — sesi 7, 16 September 2026**

Sisi §9.1 sudah diperiksa, dan satu baris §9.2 ikut terkena.

| Tempat | Yang tertulis |
|---|---|
| Blueprint §9.1, ST-P4 Disabled/Locked | "Tombol aksi yang terhalang penanda mengunci_transaksi ditampilkan nonaktif disertai alasannya" — tanpa pengecualian |
| Blueprint §9.2, SCR-C03, baris 869 | "Disabled beralasan untuk aksi yang terhalang mengunci_transaksi, PO aktif, atau proses penghapusan" |
| Blueprint §5, SCR-C03 | Tombol aksi: "Edit · Pindahkan · Pinjamkan · Ubah Status · Ganti · **Hapus** · Cetak Stiker" |

Baris SCR-C03 memberlakukan kunci penanda itu pada seluruh tombol Detail Aset, **termasuk Hapus**. Padahal pengecualian mutlak di aturan batas penanda justru menyatakan bahwa penanda pengunci transaksi tidak pernah memblokir penghapusan. Pembangun yang mengikuti baris ini akan mematikan tombol Hapus pada aset berstatus Rusak Berat atau Hilang, yaitu aset yang paling perlu dihapus. Sisi §9.1 selesai, dan perbaikannya menyangkut dua tempat: pola ST-P4 dan baris SCR-C03.

**Yang perlu diputuskan pemilik proyek**

Tidak ada. Sesi 8 menuliskan pengecualian BR-165 pada elemen SCR-F08, pada baris §9.2 SCR-F02, dan pada pola ST-P4.

**Catatan Penutupan:** Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-45 — SCR-F10 Desktop-first padahal hanya dicapai dari dua layar Mobile-first

**Tingkat:** Major · **Urgensi Fase:** Nanti · **Sesi:** 4 · **Status:** `Ditutup` · **Lintas-seksi:** §8 dan §9 (sesi 7 selesai)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §8, Desktop-first | "… SCR-F01, SCR-F07, SCR-F08, SCR-F09, **SCR-F10**, SCR-G03 …" |
| Blueprint §8, Mobile-first | "… **SCR-F02, SCR-F03**, SCR-F04, SCR-F06, SCR-H01 …" |
| Blueprint §8, definisi | Desktop-first: "versi ponsel cukup dapat dibaca" · Mobile-first: "Tombol besar, satu tugas per layar" |
| Blueprint §5, SCR-F10 | "Peringatan bahwa Periode Stock Opname sedang berjalan; penjelasan bahwa pemindahan akan diberi penanda khusus agar tidak terbaca sebagai temuan; tombol Batal & Lanjutkan" |
| Blueprint §9.2, SCR-F02 | "Warning: periode audit berjalan → SCR-F10" |
| MRD v9.5 FR-10, tahap 6 | "Konfirmasi periode audit — Bila Periode Stock Opname sedang berjalan, sistem meminta konfirmasi dan menandai pemindahan tersebut" |
| MRD v9.5 BR-84, NFR-12 | Penggabungan temuan bertentangan berjalan otomatis — mekanisme yang berbeda dari penandaan pemindahan sah |
| `docs/design/UIB_COVERAGE.md` | Sel §9.2 SCR-F10 kosong |

**Kutipan**

> Mobile-first | SCR-D01, SCR-D02, SCR-I04, … SCR-F02, SCR-F03, SCR-F04, SCR-F06, … | Seluruhnya dikerjakan sambil berdiri di ruangan atau di depan barang, dengan kamera aktif

**Akibat**

SCR-F10 bukan layar yang dituju sendiri. Ia muncul di tengah alur SCR-F02 tahap 6 dan di dalam SCR-F03, dan kedua layar itu Mobile-first karena dikerjakan sambil berdiri di depan barang. Menandainya Desktop-first berarti satu-satunya layar pemblokir dalam alur lapangan boleh "cukup dapat dibaca" di ponsel — padahal di ponsel itulah ia selalu muncul.

Kekosongan §9.2-nya memperberat. Layar yang menahan aksi dan menunggu keputusan justru tidak punya satu state pun: tidak ada Loading saat memeriksa apakah ada periode berjalan, tidak ada Error bila pemeriksaan itu gagal, dan tidak ada Disabled. Yang ada hanya dua tombol di §5.

Sel §9.2 SCR-F10 juga yang dipersoalkan **U-21** sebelum alat ukur diperbaiki. Yang ditutup di U-21 adalah alatnya; isi selnya diverifikasi di sesi ini dan terbukti benar-benar kosong — namanya hanya muncul di dalam baris SCR-F02, bukan sebagai baris sendiri.

**Tambahan bukti — sesi 7, 16 September 2026**

Pola ini diperiksa pada **seluruh layar Desktop-first di Grup C, E, G, J, K, dan L**, yaitu 48 layar. Pemeriksaannya memakai skrip yang mengumpulkan jalan masuk dari empat sumber: tugas di §2, simpul di §3, tombol di elemen §5, dan rantai layar di §6. Hasilnya: **tidak satu pun yang hanya dicapai dari layar Mobile-first**.

Kasus terdekat masih dicapai dari layar Both:

- SCR-C07 dari SCR-C04
- SCR-G04 dari SCR-G01
- SCR-J03 dari SCR-J01

Grup I sampai N sudah bersih sejak sesi 5 dan sesi 6. Grup A, B, D, F, dan H diperiksa sekalian. Jadi **SCR-F10 satu-satunya** di antara 114 layar yang punya baris §8.

Satu pemeriksaan mekanis lain di §8 ikut bersih. Setiap layar punya tepat satu label: 21 Mobile-first, 25 Both, dan 68 Desktop-first. Jumlahnya 114, tanpa label ganda dan tanpa ID yang tidak ada di §5. Dua rujukan borongan, "seluruh SCR-L" dan "seluruh SCR-M", juga diperiksa: seluruh anggotanya memang pekerjaan meja.

**Yang perlu diputuskan pemilik proyek**

Apakah SCR-F10 berpindah ke Mobile-first mengikuti alur induknya, atau dinyatakan sebagai dialog di dalam SCR-F02 dan SCR-F03 — bukan screen tersendiri — sehingga prioritas responsif dan state-nya ikut induk, dan barisnya di §8 serta §9.2 tidak lagi diperlukan. Pilihan kedua mengubah jumlah screen, jadi menyentuh §5 dan matriks cakupan.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-32), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-46 — ROADMAP §5.2 menulis tujuan pemindahan massal harus sama

**Tingkat:** Minor · **Urgensi Fase:** Nanti · **Sesi:** 4 · **Status:** `Ditutup`

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| `docs/ROADMAP.md` §5.2 | "Pemindahan Massal — multi-select · **same destination** · per-asset result tracking" |
| MRD v9.5 FR-10 | "Massal — Banyak aset dalam satu proses. Tujuan ruangan **BOLEH berbeda-beda** antar aset" |
| `docs/prd/05-pemindahan-aset.md` BR-136 | "Pemindahan Massal: tujuan boleh beda-beda per aset" |
| Blueprint §5, SCR-F03 | "tujuan dapat diisi berbeda per aset; alasan dapat disamakan atau dibedakan" |
| Blueprint §9.2, SCR-F03 | "Error sebagian: daftar aset yang ditolak beserta alasannya, aset lain tetap diproses" |

**Kutipan**

> 5.2 Pemindahan Massal — multi-select · same destination · per-asset result tracking

**Akibat**

Blueprint setia pada requirement; ROADMAP yang menyimpang. Satu frasa dua kata, tetapi ia menetapkan bentuk layar: "same destination" menghasilkan satu dropdown tujuan di atas keranjang, sedangkan aturan yang berlaku menuntut kolom tujuan per baris di dalam keranjang. Dua tata letak yang berbeda, dan yang salah baru ketahuan setelah layarnya jadi.

Dicatat di register ini, bukan di `docs/CONTEXT_VALIDATION_CONFLICTS.md`, atas keputusan pemilik proyek 15 September 2026 — satu berkas untuk sepuluh sesi, supaya tidak ada dua register hidup bersamaan.

**Yang perlu diputuskan pemilik proyek**

Tidak ada aturan yang perlu diputuskan; MRD, PRD, dan Blueprint sepakat. Yang diperlukan hanya koreksi `docs/ROADMAP.md` §5.2, dan itu di luar batas sesi ini.

**Catatan Penutupan:** Ditutup 16 September 2026 — `docs/ROADMAP.md` §5.2 kini menulis ruangan tujuan boleh berbeda per aset, sesi perbaikan dokumen pra-sesi 8

---

### U-47 — Tiga dari enam status PO tidak punya layar yang menyatakan perpindahannya

**Tingkat:** Major · **Urgensi Fase:** Nanti · **Sesi:** 4 · **Status:** `Ditutup` · **Lintas-seksi:** §10.2 (sesi 7 selesai)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| MRD v9.5 FR-13 | Enam status: Draft · Terbit · Dalam Pengerjaan · Selesai · Ditutup · Dibatalkan |
| MRD v9.5 FR-13 | "Dalam Pengerjaan — Vendor sudah memulai sesi kerja pertama"; "Selesai — Seluruh aset dalam PO dituntaskan & lolos crosscheck"; "Dibatalkan — PO dibatalkan sebelum/selama pengerjaan" |
| Blueprint §5, SCR-G03 | Keenam status disebut sebagai nilai kolom dan filter |
| Blueprint §5, SCR-G08 | "akibat: status PO menjadi **Terbit**" |
| Blueprint §5, SCR-G12 | "akibat unggah: status PO menjadi **Ditutup**" |
| Blueprint §5, SCR-G06 | "tombol sesuai status: Cetak PO · Unggah PO ber-TTD · Buka Sesi Kerja · **Batalkan PO** · Terbitkan Draft Konfirmasi" |
| Blueprint §5, SCR-G09, SCR-G14, SCR-H02 | Tidak satu pun menyebut perpindahan status PO |
| Blueprint §10.2 | "FR-13 Purchase Order — SCR-G03, G06, G07, G08, G13 — **Penuh — enam status**" |

**Kutipan**

> FR-13 Purchase Order | SCR-G03, G06, G07, G08, G13 | Penuh — enam status

**Akibat**

Dua dari enam perpindahan status ditulis eksplisit sebagai akibat sebuah aksi layar: SCR-G08 menerbitkan, SCR-G12 menutup. Tiga sisanya tidak punya layar yang menyatakannya:

- **Dalam Pengerjaan** dipicu vendor, di portal yang berada di luar shell utama. Tidak ada elemen di SCR-G09, SCR-G14, maupun SCR-H02 yang menyebutnya. Ini satu-satunya status PO yang berubah karena tindakan pihak yang bukan pengguna sistem — justru yang paling perlu dinyatakan.
- **Selesai** dipicu crosscheck yang lolos. SCR-G14 menyebut tombol Terbitkan Draft Konfirmasi tetapi tidak menyebut status PO berubah.
- **Dibatalkan** punya tombol di SCR-G06 dan tidak punya apa pun yang lain: tanpa layar konfirmasi, tanpa field alasan, tanpa batasan status mana yang masih boleh dibatalkan. FR-13 menulis "sebelum/selama pengerjaan", yang berarti ada batasnya — dan batas itu tidak pernah dituliskan.

§10.2 menyatakan cakupan FR-13 "Penuh — enam status". Klaim itu tidak tertahan: yang lengkap adalah daftar nilainya di SCR-G03, bukan mekanisme perpindahannya. Daftar kelima layar pembawa di baris itu juga tidak memuat SCR-G14 dan Grup H, dua tempat perpindahan status sebenarnya terjadi.

**Tambahan bukti — sesi 7, 16 September 2026**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §6 UF-08, baris 551 | "status PO: **Dalam Pengerjaan** (saat sesi pertama dimulai)" · "jumlah sesuai → status: **Selesai**". Dibatalkan tidak disebut |
| MRD v9.5 FR-13, tabel status di `.docx` | Tujuh baris: satu baris judul kolom, enam status |
| Blueprint §9.2 SCR-G09, baris 899 | "Disabled: tidak dapat membuka sesi pada PO berstatus Draft" |

§6 menyebut dua dari tiga perpindahan status yang hilang, sebagai akibat otomatis, tetapi tanpa layar yang memikulnya. Status Dibatalkan tidak muncul di alur mana pun. Angka "enam status" di §10.2 **benar**, karena dihitung dari `.docx`. Yang tidak benar hanya klaim "Penuh"-nya.

§9.2 SCR-G09 hanya mengunci pembukaan sesi pada PO berstatus Draft. Blueprint tidak menyatakan apakah sesi kerja boleh dibuka pada PO yang sudah Selesai, Ditutup, atau Dibatalkan. Ketiganya justru status yang perpindahannya tidak punya layar.

**Yang perlu diputuskan pemilik proyek**

Apakah ketiga perpindahan dituliskan sebagai akibat pada layar yang memicunya — SCR-H04 atau SCR-H06 untuk Dalam Pengerjaan, SCR-G14 untuk Selesai, SCR-G06 untuk Dibatalkan — dan apakah Batalkan PO memperoleh layar konfirmasi tersendiri dengan alasan wajib, mengikuti pola SCR-F09.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-35), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-48 — Penyelesaian sebagian sah menurut BR-47, tetapi §9.2 menulisnya sebagai Error

**Tingkat:** Major · **Urgensi Fase:** Nanti · **Sesi:** 4 · **Status:** `Ditutup` · **Lintas-seksi:** §9.3 S-03 (sesi 7 selesai)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| `docs/prd/07-mitra-po-pemeliharaan.md` BR-47 | "Vendor selesai sebagian → PO **tetap terbuka**, lanjut sesi kerja berikutnya" |
| Blueprint §9.2, SCR-G14 | "**Error**: jumlah aset tidak sesuai PO → Draft Konfirmasi tidak dapat diterbitkan" |
| Blueprint §5, SCR-G14 | "tombol Terbitkan Draft Konfirmasi (aktif hanya bila jumlah sesuai)" |
| Blueprint §9.3, S-03 | "Warning tidak pernah memblokir; error selalu memblokir. Keduanya tidak boleh memakai bentuk visual yang sama" |
| Blueprint §9.1, ST-P7 | "**Warning**: 'Foto sesudah belum diunggah'; 'Masih ada aset belum dituntaskan'" |
| Blueprint §5, SCR-H06 | "Ringkasan aset dikerjakan; daftar aset belum selesai; tombol Kirim" |
| MRD v9.5 FR-14 | "Bila jumlah aset sesuai PO, terbit Draft Konfirmasi yang dapat dicetak" |
| Blueprint §9.1, ST-P1 | Error: "Pesan gagal memuat + tombol Coba Lagi" |

**Kutipan**

> SCR-G14 | ST-P1 | Warning: daftar aset bercatatan URGENT. Error: jumlah aset tidak sesuai PO → Draft Konfirmasi tidak dapat diterbitkan

**Akibat**

Sisi vendor dan sisi Paroki memperlakukan keadaan yang sama dengan dua cara berbeda. Di Portal Vendor, aset yang belum tuntas adalah **Warning** — vendor tetap boleh mengirim, dan ST-P7 menamainya begitu. Di SCR-G14 keadaan yang sama menjadi **Error**.

Menurut S-03, error selalu memblokir. Padahal yang terjadi di sini bukan kekeliruan, melainkan keadaan normal yang diatur BR-47: pekerjaan berlanjut ke sesi kerja berikutnya, dan PO memang tetap terbuka. Yang benar-benar terkunci hanyalah penerbitan Draft Konfirmasi, dan itu sudah dinyatakan §5 sebagai tombol nonaktif — bentuk **Disabled**, bukan Error.

Perbedaannya bukan istilah. Error pada pola ST-P1 berbentuk pesan gagal memuat beserta tombol Coba Lagi; layar yang dibangun dari itu akan menampilkan sesi kerja yang sah sebagai kegagalan sistem, dan menawarkan "Coba Lagi" untuk sesuatu yang tidak perlu diulang.

**Tambahan bukti — sesi 7, 16 September 2026**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §6 UF-08, baris 551 | "SCR-G14 Crosscheck ├─ jumlah tidak sesuai → **sesi lanjutan** └─ jumlah sesuai → status: Selesai" |

§6 memperlakukan jumlah yang tidak sesuai sebagai cabang normal menuju sesi kerja berikutnya. Itu bacaan aturan penyelesaian sebagian. Jadi §6 memihak MRD, dan baris §9.2 SCR-G14 menyendiri.

Sisi S-03 ikut diperiksa. Aturan "galat selalu memblokir" ternyata juga bertabrakan dengan galat sebagian di tiga layar lain. Itu dicatat terpisah sebagai **U-87** (keputusan G-4), karena obatnya perumusan ulang aturan global, sedangkan obat temuan ini perumusan ulang satu baris SCR-G14.

**Yang perlu diputuskan pemilik proyek**

Tidak ada aturan baru. Sesi 8 memindahkan "jumlah aset tidak sesuai PO" dari Error ke Warning pada baris §9.2 SCR-G14, menyisakan Disabled beralasan pada tombol Terbitkan Draft Konfirmasi, dan menyebut BR-47 sebagai dasarnya.

**Catatan Penutupan:** Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-49 — Crosscheck SCR-G14 hanya membandingkan jumlah

**Tingkat:** Minor · **Urgensi Fase:** Nanti · **Sesi:** 4 · **Status:** `Ditutup`

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| `docs/prd/07-mitra-po-pemeliharaan.md` BR-46 | "Crosscheck: aset yang discan terdaftar di PO, seluruh aset PO ditangani, **tiap aset punya data+foto sebelum/sesudah**. Tidak validasi nominal" |
| Blueprint §5, SCR-G14 | "Perbandingan jumlah aset di PO vs aset yang dituntaskan vendor; daftar aset dengan catatan URGENT; jam mulai & jam selesai per aset" |
| Blueprint §9.2, SCR-G14 | "Error: jumlah aset tidak sesuai PO" |
| Blueprint §9.1, ST-P7 | "Warning: 'Foto sesudah belum diunggah'" |
| MRD v9.5 FR-14 | "Vendor mengambil foto SEBELUM dan SESUDAH (1 foto masing-masing per aset)" |
| `docs/prd/07-mitra-po-pemeliharaan.md` BR-49 | "Foto pemeliharaan (sebelum/sesudah) = lampiran riwayat, **tidak** mengganti foto utama aset" |

**Kutipan**

> Perbandingan jumlah aset di PO vs aset yang dituntaskan vendor; daftar aset dengan catatan URGENT (tak dapat diperbaiki); jam mulai & jam selesai per aset; tombol Terbitkan Draft Konfirmasi (aktif hanya bila jumlah sesuai)

**Akibat**

BR-46 menyebut tiga hal yang diperiksa; SCR-G14 menampilkan satu. Aset yang dituntaskan tanpa foto sesudah akan lolos hitungan jumlah dan tidak terlihat di layar crosscheck — padahal justru kelengkapan itu yang dijaga BR-46, karena foto sebelum-sesudah adalah satu-satunya bukti pekerjaan vendor benar dikerjakan.

ST-P7 sudah memperingatkan vendor soal foto yang kurang, tetapi peringatan itu tidak memblokir dan tidak pernah sampai ke sisi Paroki. Tidak perlu aturan baru — hanya kolom kelengkapan per aset di layar yang sudah ada.

**Yang perlu diputuskan pemilik proyek**

Tidak ada. Sesi 8 menambahkan kelengkapan data serta foto sebelum dan sesudah per aset pada elemen SCR-G14, dengan dasar BR-46.

**Catatan Penutupan:** Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-50 — Penutupan otomatis sesi kerja setelah 30 hari tidak punya wujud

**Tingkat:** Major · **Urgensi Fase:** Nanti · **Sesi:** 4 · **Status:** `Ditutup` · **Lintas-seksi:** §9.1 ST-P7 (sesi 7 selesai)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| `docs/prd/07-mitra-po-pemeliharaan.md` BR-153 | "Sesi kerja ditutup manual Inventaris. Jaring pengaman: **tidak ada aktivitas 30 hari berturut → otomatis ditutup sistem, token dinonaktifkan**" |
| Blueprint §5, SCR-G09 | "daftar sesi berjalan & selesai; tombol Tutup Sesi; catatan 'Token berakhir bersama sesi'" |
| Blueprint §9.2, SCR-G09 | "Warning: token berakhir bersama sesi. Disabled: tidak dapat membuka sesi pada PO berstatus Draft" |
| Blueprint §5, SCR-H01 | "pesan bila token kedaluwarsa atau sesi sudah ditutup" |
| Blueprint §5, SCR-H07 | "Pesan sesi selesai/token tidak berlaku; tanpa tautan masuk kembali" |
| Blueprint §9.1, ST-P7 | "Error: Token tidak berlaku · sesi sudah ditutup · aset di luar PO · foto gagal diunggah" |
| MRD v9.5 NFR-05 | "Akses dibatasi lingkup satu PO/sesi kerja. Token berakhir bersama sesi. Tanpa akun permanen" |
| MRD v9.5 BR-41 | "Satu SPK setara satu sesi kerja. Bila satu SPK dipakai beberapa hari berturut dengan scope sama, tetap dihitung SATU sesi kerja panjang" |

**Kutipan**

> Field nomor SPK dari vendor; tanggal sesi; tombol Buka Sesi → menampilkan tautan + token; tombol Salin Tautan; daftar sesi berjalan & selesai; tombol Tutup Sesi; catatan "Token berakhir bersama sesi"

**Akibat**

Blueprint mengenal dua sebab sesi berakhir: ditutup Inventaris, dan token kedaluwarsa. Sebab ketiga — ditutup sendiri oleh sistem setelah 30 hari tanpa aktivitas — tidak muncul di layar mana pun.

Akibatnya di dua sisi. Di **SCR-G09**, daftar "sesi berjalan" dapat memuat sesi yang sebenarnya sudah mati, tanpa penanda apa pun, dan Inventaris tidak punya cara melihat sisa umurnya. BR-41 memperbesar risikonya: satu SPK boleh berjalan berhari-hari sebagai satu sesi panjang, jadi sesi yang menganggur lama adalah keadaan yang wajar sampai tiba-tiba tidak lagi.

Di **Portal Vendor**, vendor yang kembali setelah jeda panjang menerima pesan yang tidak membedakan "ditutup petugas" dari "kedaluwarsa karena menganggur". Dua keadaan dengan jalan keluar berbeda: yang pertama berarti pekerjaan selesai, yang kedua berarti ia perlu menghubungi Inventaris agar sesinya dibuka kembali.

BR-153 adalah jaring pengaman keamanan, bukan kenyamanan — ia yang memastikan token tidak hidup selamanya pada PO yang terlupakan (NFR-05).

**Tambahan bukti — sesi 7, 16 September 2026**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §9.1, ST-P7 Error | "Token tidak berlaku · sesi sudah ditutup · aset di luar PO · foto gagal diunggah" |
| Blueprint §6 UF-08 dan UF-09 | Tidak ada cabang penutupan otomatis. UF-09 berakhir di "SCR-H07 Sesi Berakhir" |

ST-P7 memang punya galat "sesi sudah ditutup", tetapi tidak membedakan sesi yang ditutup Inventaris dari sesi yang ditutup sistem setelah 30 hari tanpa aktivitas. §6 juga tidak punya cabang untuk penutupan otomatis. Sisi §9.1 terbukti.

**Yang perlu diputuskan pemilik proyek**

Apakah SCR-G09 memperoleh penanda umur sesi beserta peringatan menjelang batas 30 hari, dan apakah pesan pada SCR-H01 dan SCR-H07 dibedakan menurut sebab berakhirnya sesi.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-36), lihat §8 · Sisi dokumen di luar Blueprint selesai 16 September 2026: `docs/prd/07-mitra-po-pemeliharaan.md` (tutup otomatis 60 hari); `docs/architecture/overview.md` DD-38. Tetap terbuka sampai Blueprint ditulis ulang sesi 8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) · Ambang peringatan "menjelang batas" belum ditetapkan PRD-07 — dicatat sebagai U-97

---

### U-51 — PO tidak punya tempat untuk catatan komponen Item Anak Tipe B

**Tingkat:** Minor · **Urgensi Fase:** Nanti · **Sesi:** 4 · **Status:** `Ditutup`

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| MRD v9.5 BR-70 | "Perbaikan Item Anak Tipe B melalui vendor dilakukan dengan mencantumkan ASET INDUK pada Purchase Order, **disertai catatan yang menyebut komponen yang dikerjakan**" |
| `docs/prd/07-mitra-po-pemeliharaan.md` BR-52 | "PO hanya memuat **aset**, tidak memuat Karakteristik Ruangan. Perbaikan Item Anak Tipe B dicantumkan via aset induk (BR-70)" |
| Blueprint §5, SCR-G04 | "Vendor dipilih dari Master Mitra berperan Vendor; daftar aset terpilih; nominal per pcs & nominal total; catatan" |
| Blueprint §5, SCR-G05 | "Vendor; deskripsi masalah; daftar aset; nominal per pcs diketik manual; satu penawaran final disimpan" |
| Blueprint §5, SCR-H05 | "Item Anak tidak dapat diusulkan — bagian ini tidak dirender" |
| MRD v9.5 BR-71 | "Vendor hanya dapat mengusulkan perubahan status ASET INDUK, tidak dapat mengusulkan perubahan status Item Anak Tipe B" |

**Kutipan**

> Perbaikan Item Anak Tipe B melalui vendor dilakukan dengan mencantumkan ASET INDUK pada Purchase Order, disertai catatan yang menyebut komponen yang dikerjakan

**Akibat**

BR-70 menuntut catatan **per aset** yang menyebut komponen yang dikerjakan. SCR-G04 punya satu field "catatan" di tingkat PO; SCR-G05 punya "deskripsi masalah", juga di tingkat PO. Keduanya tidak cukup untuk PO yang memuat beberapa aset dengan komponen berbeda — dan PO rutin memang dibuat dari pilih-banyak, jadi itu keadaan lazimnya.

Tanpa tempat itu, satu-satunya cara vendor tahu komponen mana yang dikerjakan adalah di luar sistem, dan crosscheck kehilangan dasar memeriksa pekerjaan yang benar dilakukan.

Sisi vendornya sudah benar: SCR-H05 tidak merender usulan status Item Anak, sesuai BR-71. Yang hilang hanya sisi penyusunan PO-nya.

**Yang perlu diputuskan pemilik proyek**

Tidak ada. Sesi 8 menambahkan catatan per baris aset pada SCR-G04 dan SCR-G05, dengan dasar BR-70 dan BR-52.

**Catatan Penutupan:** Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-52 — MRD bertentangan dengan dirinya sendiri soal usulan vendor yang ditolak

**Tingkat:** Major · **Urgensi Fase:** Nanti · **Sesi:** 4 · **Status:** `Ditutup` · **Lintas-seksi:** §10.1 (sesi 7 selesai)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| MRD v9.5 FR-15, butir 3 | "Aset dari usulan **disetujui** masuk Daftar Tindak Lanjut, ditutup melalui penghapusan/pemindahan/penggantian" |
| MRD v9.5 FR-15, butir 4 | "Usulan **ditolak** tetap berada di daftar sampai ada tindakan nyata" |
| MRD v9.5 BR-45 | "Usulan vendor ditolak tetap di Daftar Tindak Lanjut sampai ada tindakan nyata" |
| `docs/prd/07-mitra-po-pemeliharaan.md` FR-15 | Kedua butir disalin apa adanya |
| Blueprint §5, SCR-G10 | "penegasan 'Usulan ditolak tetap berada di Daftar Tindak Lanjut sampai ada tindakan nyata'" |
| Blueprint §5, SCR-G11 | "Tabel: aset, sumber usulan, tanggal masuk, umur, status penanganan" |
| Blueprint §9.2, SCR-G10 | "Warning tetap: usulan ditolak tetap berada di Daftar Tindak Lanjut" |

**Kutipan**

> ●  Aset dari usulan disetujui masuk Daftar Tindak Lanjut, ditutup melalui penghapusan/pemindahan/penggantian.
> ●  Usulan ditolak tetap berada di daftar sampai ada tindakan nyata.

**Akibat**

Bila hanya usulan **disetujui** yang masuk daftar, usulan yang ditolak tidak pernah punya baris di sana — jadi tidak ada yang bisa "tetap berada". Kedua kalimat itu tidak dapat sama-sama benar tanpa aturan ketiga yang tidak pernah ditulis: apakah penolakan juga menerbitkan baris, atau kalimat kedua sebenarnya berbicara tentang aset yang sudah punya baris dari usulan sebelumnya.

Blueprint tidak menambah apa pun — ia menyalin kalimat kedua apa adanya, dan itu memang batas kewenangannya (§0). Pertentangannya ada di MRD, jadi jalan perbaikannya wajib lewat PRD lalu ADR baru, bukan lewat Blueprint.

Bentuk layarnya ikut tergantung. Bila penolakan menerbitkan baris, SCR-G11 memerlukan kolom yang membedakan baris dari usulan disetujui dan dari usulan ditolak — keduanya bersumber "Usulan Vendor" tetapi menuntut penanganan berbeda — dan SCR-G10 memerlukan keadaan Success yang menyatakan baris baru terbit setelah menolak. Bila tidak, tombol Tolak hanya menutup usulan dan penegasan di SCR-G10 perlu ditulis ulang.

Dicatat di register ini, bukan di `docs/CONTEXT_VALIDATION_CONFLICTS.md`, atas keputusan pemilik proyek 15 September 2026.

**Tambahan bukti — sesi 7, 16 September 2026**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §6 UF-10, baris 567 | "Setujui → status aset berubah → aset **masuk** SCR-G11 · Tolak → status aset TIDAK berubah → aset **TETAP** di SCR-G11" |
| Blueprint §10.1 | "SCR-G10 — FR-15 — BR-43, BR-71" · "SCR-G11 — FR-15 — BR-43" |
| MRD v9.5 BR-45, baris 635 | "Usulan vendor yang DITOLAK tetap berada di Daftar Tindak Lanjut sampai ada tindakan nyata" |

UF-10 menyalin sisi yang sama dengan §5. Kata "TETAP" mengandaikan aset sudah ada di Daftar Tindak Lanjut sebelum usulannya ditolak, padahal yang memasukkannya ke sana justru cabang Setujui. §10.1 tidak menelusuri SCR-G10 maupun SCR-G11 ke aturan yang memuat kata "tetap" itu. Sisi §10.1 terbukti. Perbaikannya tetap di PRD-07 lebih dulu.

**Yang perlu diputuskan pemilik proyek**

Apakah usulan yang ditolak menerbitkan baris Daftar Tindak Lanjut. Perubahannya masuk `docs/prd/07-mitra-po-pemeliharaan.md` lebih dulu, baru Blueprint mengikutinya di sesi 8.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-37), lihat §8 · Sisi dokumen di luar Blueprint selesai 16 September 2026: `docs/prd/07-mitra-po-pemeliharaan.md` FR-15 dan BR-45 (usulan ditolak menerbitkan baris). Tetap terbuka sampai Blueprint ditulis ulang sesi 8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-53 — Status pembayaran PO tidak pernah dienumerasi

**Tingkat:** Minor · **Urgensi Fase:** Nanti · **Sesi:** 4 · **Status:** `Ditutup`

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| MRD v9.5 FR-13 | "Pembayaran: sistem melacak status pembayaran dan menyimpan file invoice vendor" |
| `docs/prd/07-mitra-po-pemeliharaan.md` FR-13 | "Pembayaran: sistem lacak status pembayaran + simpan file invoice vendor" |
| Blueprint §5, SCR-G03 | "status (Draft · Terbit · Dalam Pengerjaan · Selesai · Ditutup · Dibatalkan), **status pembayaran**; filter status & periode" |
| Blueprint §5, SCR-G13 | "Status pembayaran; tanggal; nominal; area unggah invoice vendor; riwayat" |
| Blueprint §10.1, SCR-G13 | "FR-13 Pembayaran" — kolom BR/NFR berisi "—" |
| `docs/ROADMAP.md` §6.12 | "Pencatatan administratif sesuai batas requirement, bukan sistem akuntansi penuh" |
| `docs/design/UIB_COVERAGE.md` | Sel §9.2 SCR-G13 kosong |

**Kutipan**

> SCR-G13 | Pembayaran & Invoice PO | Melacak sisi pembayaran | Status pembayaran; tanggal; nominal; area unggah invoice vendor; riwayat

**Akibat**

Enam status PO dienumerasi lengkap di FR-13 dan disalin utuh ke SCR-G03. Status pembayaran tidak dienumerasi di mana pun — tidak di MRD, tidak di PRD, tidak di Blueprint — padahal ia dipakai sebagai kolom tabel di SCR-G03, sebagai isi utama SCR-G13, dan SCR-G03 menawarkan filternya.

Ini bukan kelalaian Blueprint: dokumen sumber memang tidak menjawabnya, dan Blueprint tidak berwenang mengisinya sendiri (§0). Dicatat supaya tidak diisi diam-diam saat Fase 6 dikerjakan.

**Yang perlu diputuskan pemilik proyek**

Daftar nilai status pembayaran. `docs/ROADMAP.md` §6.12 memberi batasnya — pencatatan administratif, bukan sistem akuntansi penuh — sehingga daftar pendek sudah memenuhi, tetapi isinya tetap keputusan pemilik proyek dan tempatnya `docs/prd/07-mitra-po-pemeliharaan.md`, bukan Blueprint.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-38), lihat §8 · Sisi dokumen di luar Blueprint selesai 16 September 2026: `docs/prd/07-mitra-po-pemeliharaan.md` FR-13 (tiga status pembayaran). Tetap terbuka sampai Blueprint ditulis ulang sesi 8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-54 — Satu pola kolektif untuk tujuh layar Portal Vendor yang berbeda sifat

**Tingkat:** Major · **Urgensi Fase:** Nanti · **Sesi:** 4 · **Status:** `Ditutup` · **Lintas-seksi:** §9.1 (sesi 7 selesai)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §9.2 | Satu baris kolektif `SCR-H01–H07` → `ST-P7`, dengan state khusus "Error khusus wajib: token kedaluwarsa · sesi sudah ditutup · aset di luar PO. Disabled: seluruh field terkunci setelah sesi ditutup" |
| Blueprint §9.1, ST-P7 | Normal: "Halaman polos tanpa navigasi aplikasi, hanya lingkup satu PO"; Loading: "Sedang memeriksa token; sedang mengunggah foto" |
| Blueprint §9.1, ST-P3 | "Loading: Sedang meminta izin kamera"; "Error: Izin kamera ditolak (+ jalan keluar: masukan manual)"; "Success: … umpan balik getar/suara" |
| Blueprint §5, SCR-H03 | "Pemindai kamera; keranjang aset; penolakan jelas bila aset tidak terdaftar di PO ini" |
| Blueprint §5, SCR-D01 | "field masukan manual nomor aset sebagai cadangan" |
| Blueprint §5, SCR-H07 | "Pesan sesi selesai/token tidak berlaku; tanpa tautan masuk kembali" |
| Blueprint §8, RP-01 | "Portal Vendor (grup H) wajib mobile-first tanpa kecuali — vendor bekerja di lokasi dengan ponsel pribadi" |
| `docs/design/FOUNDATION.md` §8 | ST-P3: "Izin kamera ditolak selalu punya jalan keluar berupa masukan manual" |

**Kutipan**

> SCR-H01–H07 | ST-P7 | Error khusus wajib: token kedaluwarsa · sesi sudah ditutup · aset di luar PO. Disabled: seluruh field terkunci setelah sesi ditutup

**Akibat**

ST-P7 ditulis untuk halaman polos berlingkup satu PO. Dua dari tujuh layar tidak berbentuk itu.

**SCR-H03 adalah layar kamera.** Seluruh state kamera hidup di ST-P3, dan tidak satu pun dipinjamkan ke ST-P7: tidak ada Loading untuk permintaan izin kamera, tidak ada Error untuk izin ditolak, dan karena itu tidak ada jalan keluar berupa masukan manual. Pada shell utama jalan keluar itu ada — SCR-D01 menyediakan field nomor aset sebagai cadangan. Vendor tidak mendapatkannya, padahal ia bekerja dengan ponsel pribadi di lokasi (RP-01), dan izin kamera yang ditolak adalah kegagalan paling lazim di sana. Vendor yang tertahan di situ tidak punya siapa pun untuk dimintai bantuan di dalam sistem.

**SCR-H07 adalah halaman terminal.** Normal-nya ST-P7 berbunyi "hanya lingkup satu PO", padahal SCR-H07 justru halaman yang tidak lagi punya lingkup. Empat state lainnya — Empty, Warning, Disabled, Success — tidak punya arti di sana.

Ini pengulangan pola **U-20**: pola yang tersedia tidak ada yang cocok untuk layar yang isinya pesan.

Baris kolektif `SCR-H01–H07` sendiri sah menurut dokumen dan sudah dinyatakan begitu sejak sesi 1 — ia ditandai `R` di matriks cakupan, bukan sel kosong. Yang jadi temuan bukan bentuk rujukannya, melainkan bahwa satu pola dipakai untuk tujuh layar yang tidak sejenis.

**Tambahan bukti — sesi 6, 15 September 2026, Grup M**

Pola yang sama terulang di §7 untuk Grup M: satu baris rentang `SCR-M01–M05 — Pengguna & Akses — ✓ bagi Admin, — bagi enam role lain` memikul lima layar sekaligus. Bedanya dengan Grup H, kelima layar Grup M memang seragam kewenangannya, jadi nilainya tidak salah. Yang disembunyikan tetap ada:

| Yang disembunyikan | Keterangan |
|---|---|
| SCR-M05 tidak punya aksi sama sekali | Ia layar riwayat yang isinya tidak boleh diubah. Nilai `✓` berarti "dirender lengkap dengan aksinya" pada legenda lama, dan "dirender dengan tombol disaring per kapabilitas" setelah D-8 — keduanya mengandaikan ada aksi yang disaring. Bagi layar tanpa aksi, `L` (dirender, baca saja) lebih tepat |
| Jangkauan Admin antar tenant | Baris rentang tidak dapat menyatakan bahwa SCR-M03 memberikan role di tenant selain tenant aktif, sementara kalimat pembuka §7 justru menyatakan seluruh barisnya berlaku dalam lingkup satu tenant aktif. Dicatat tersendiri sebagai U-75 |
| Tidak ada tempat untuk pembatasan sejenis BR-152 | Master Mitra memperoleh catatan AC-05 karena kewenangannya berbeda antar tenant. Grup M tidak punya catatan setara, dan baris rentang tidak menyediakan tempat menuliskannya |

Jadi pemecahan baris rentang Grup M tidak sepenting Grup H — tetapi tetap perlu bila jawaban U-75 membedakan kewenangan antar tenant, karena satu baris tidak dapat memikul dua jangkauan.

**Tambahan bukti — sesi 7, 16 September 2026**

Rentang `SCR-H01–H07` ternyata dipakai di tiga bagian lagi, dan satu pola di §9.1 memang dirancang untuk salah satu layarnya.

| Tempat | Yang tertulis |
|---|---|
| Blueprint §10.1 | "SCR-H01–H07 — FR-14, Section 8.1 — BR-39–BR-42, BR-71, NFR-05" |
| Blueprint §10.3, NFR-05 | "SCR-H01–H07, SCR-G09" |
| Blueprint §8, baris Mobile-first | Ketujuh layar didaftar satu per satu, bukan lewat rentang |
| Blueprint §9.1, ST-P3 Error | "aset di luar lingkup (**di luar PO bagi vendor**, di luar ruangan bagi auditor)" |
| Blueprint §9.1, ST-P3 Disabled/Locked | "Sesi sudah ditutup; periode sudah ditutup; **token kedaluwarsa**" |

- **ST-P3, pola layar pemindai, jelas ditulis juga untuk SCR-H03.** Galatnya menyebut vendor, dan kuncinya menyebut token. Tetapi §9.2 hanya memetakan rentang Portal Vendor ke ST-P7. Jadi pola yang cocok tersedia, hanya tidak dipakai.
- **Rentang di §10.1 menyembunyikan perbedaan.** Aturan bahwa Item Anak tidak dapat diusulkan vendor hanya menyangkut SCR-H05. Pemindaian SCR-H03 tidak ditelusuri ke aturan kompatibilitas QR, padahal SCR-D01 yang sejenis ditelusuri ke sana.

Hanya §8 yang mendaftar ketujuh layar satu per satu. Sisi §9.1 selesai.

**Yang perlu diputuskan pemilik proyek**

Tiga hal yang saling terkait: apakah SCR-H03 dipetakan ke ST-P3 + ST-P7 seperti SCR-C05 dipetakan ke dua pola; apakah SCR-H07 memakai pola layar pesan yang sama dengan jawaban U-20 untuk SCR-A06 dan SCR-A07; dan apakah baris kolektif SCR-H01–H07 dipecah menjadi baris per layar.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-6, H-40), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-55 — SCR-H03 tidak menyatakan perilaku bila yang terbaca bukan QR aset

**Tingkat:** Minor · **Urgensi Fase:** Nanti · **Sesi:** 4 · **Status:** `Ditutup` · **Lintas-seksi:** U-33 (sisi shell utama)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §5, SCR-H03 | "Pemindai kamera; keranjang aset; penolakan jelas bila aset tidak terdaftar di PO ini" |
| Blueprint §0, K-05 | "QR Aset (nomor polos) dan QR Ruangan (URL halaman) adalah dua objek berbeda dengan alur berbeda" |
| Blueprint §4.2 | "Setelah membaca kode, sistem menentukan sendiri: pola nomor aset → SCR-D01; pola URL ruangan → SCR-D02" |
| Blueprint §9.1, ST-P3 | "Error: … kode tidak terbaca; nomor aset tidak dikenal; aset di luar lingkup (di luar PO bagi vendor, di luar ruangan bagi auditor)" |
| Blueprint §4.3, N-04 | "Portal Vendor tidak memiliki sidebar, bottom navigation, tenant switcher, maupun pencarian global" |
| MRD v9.5 FR-06 | "QR ruangan mengarah ke HALAMAN WEB, bukan endpoint API … halaman web memungkinkan pemeriksaan login lebih dulu" |

**Kutipan**

> SCR-H03 | Scan QR Aset (Vendor) | Menambahkan aset ke keranjang kerja | Pemindai kamera; keranjang aset; penolakan jelas bila aset tidak terdaftar di PO ini

**Akibat**

Stiker QR aset dan stiker QR ruangan menempel di tempat yang sama — ruangan tempat vendor bekerja. Vendor yang memindai QR ruangan menghasilkan URL, bukan nomor aset. SCR-H03 hanya menyebut satu penolakan: aset tidak terdaftar di PO. Kode yang sama sekali bukan nomor aset tidak punya jawaban.

Pada shell utama pemilahannya ditangani §4.2. Portal Vendor tidak punya §4.2 — ia berada di luar shell (N-04), dan tidak boleh mengantar vendor ke halaman ruangan, yang memang akan menolaknya di pemeriksaan login. Yang tersisa hanyalah kamera yang seperti tidak bereaksi.

Sisi shell utamanya sudah tercatat di **U-33**; ini sisi vendornya.

**Yang perlu diputuskan pemilik proyek**

Tidak ada. Sesi 8 menambahkan penolakan untuk kode non-aset pada elemen SCR-H03, dengan dasar K-05.

**Catatan Penutupan:** Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-56 — SCR-I05 bertentangan dengan dirinya sendiri soal aset yang sedang dipinjamkan

**Tingkat:** Major · **Urgensi Fase:** Nanti · **Sesi:** 5 · **Status:** `Ditutup` · **Lintas-seksi:** §9.2 dan §6 UF-11 (sesi 7 selesai)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §5, SCR-I05 | "daftar pengecualian terpisah berisi aset berstatus keluar dan aset dalam PO aktif, dengan keterangan keberadaannya agar tidak disangka hilang; aset berpenanda sedang dipinjamkan muncul sebagai wajib ditandai" |
| Blueprint §9.2, SCR-I05 | "Daftar pengecualian wajib tampil terpisah (aset berstatus keluar, aset dalam PO aktif, aset dipinjamkan)" |
| Blueprint §6, UF-11 | "Dikecualikan dari kewajiban scan: aset berstatus keluar; aset dalam PO aktif (keberadaannya tetap ditampilkan agar tidak disangka hilang) — Aset sedang dipinjamkan: dikecualikan dari scan namun WAJIB ditandai auditor" |
| MRD v9.5 BR-147, baris 517 | "Aset berpenanda 'sedang dipinjamkan' dikecualikan dari kewajiban scan saat audit, namun WAJIB DITANDAI oleh auditor" |
| MRD v9.5 FR-16, Pengecualian dari Kewajiban Scan | Dua butir saja: aset berstatus keluar, dan aset dalam Purchase Order aktif. Aset dipinjamkan tidak disebut di sini |
| MRD v9.5 FR-20, Batas Penanda | "Sedang dipinjamkan — Penanda tersendiri pada aset (DD-33) — BR-132, BR-147 (pengecualian scan, wajib ditandai auditor), BR-170" |
| Blueprint §8, RP-02 | "SCR-I05 adalah screen mobile paling kritis di sistem. Auditor mengulang siklus scan puluhan kali per ruangan; setiap ketukan tambahan berlipat ganda" |

**Kutipan**

> aset berpenanda sedang dipinjamkan muncul sebagai wajib ditandai

> Daftar pengecualian wajib tampil terpisah (aset berstatus keluar, aset dalam PO aktif, aset dipinjamkan)

**Akibat**

Kedua kalimat menempatkan aset yang sedang dipinjamkan di tempat yang berbeda pada layar yang sama. §5 menaruhnya di daftar kerja auditor sebagai baris yang **wajib ditandai**; §9.2 menaruhnya di daftar pengecualian, yang menurut §5 justru daftar "agar tidak disangka hilang" — daftar yang tidak menuntut tindakan apa pun.

BR-147 memuat keduanya sekaligus, dan itulah sumber kerancuannya: aset dipinjamkan **dikecualikan dari scan** namun **wajib ditandai**. Dua sifat itu jatuh ke dua daftar yang berbeda di layar. FR-16 sendiri tidak mendaftarnya sebagai pengecualian — pengecualiannya hanya dua butir — sedangkan FR-20 mendaftarnya sebagai kondisi transaksi yang membawa BR-147.

§6 UF-11 memihak §5: ia menulis kedua pengecualian sebagai satu baris, lalu menulis aset dipinjamkan sebagai baris terpisah dengan "WAJIB ditandai auditor" ditulis huruf besar. Jadi dua dari tiga bagian Blueprint sepakat, dan §9.2 yang menyendiri.

Akibat praktisnya bukan soal rapi-rapian. Bila §9.2 yang dibangun, aset yang sedang dipinjamkan masuk daftar pengecualian, auditor melewatinya, dan kewajiban menandai BR-147 tidak pernah dijalankan — tidak ada yang memberi tahu auditor bahwa ada yang tertinggal. Bila §5 yang dibangun, perilakunya benar. Pembangun tidak punya dasar memilih tanpa mengarang aturan, dan ini terjadi pada layar yang Blueprint sendiri sebut paling kritis.

**Tambahan bukti — sesi 7, 16 September 2026**

Diperiksa ulang. UF-11 memihak §5, seperti yang sudah dicatat sesi 5. Satu sumber tambahan dari `.docx` MRD, yaitu tabel "Tiga kondisi berikut BUKAN status" di FR-20, baris Sedang dipinjamkan, menulis: "BR-132, BR-147 (pengecualian scan, **wajib ditandai auditor**)".

Jadi MRD, §5, dan §6 sepakat, dan §9.2 menyendiri. Tidak ada keputusan tambahan yang dibutuhkan. Perbaikannya adalah baris §9.2 SCR-I05 di sesi 8.

**Yang perlu diputuskan pemilik proyek**

Tidak ada keputusan requirement — BR-147 sudah jelas. Yang perlu: sesi 8 membetulkan baris §9.2 SCR-I05 agar daftar pengecualiannya memuat dua butir saja, dan aset dipinjamkan dinyatakan sebagai golongan ketiga yang wajib ditandai.

**Catatan Penutupan:** Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-57 — Skenario keenam FR-16 tidak punya layar, dan §10.2 tetap mengklaim cakupan penuh

**Tingkat:** Major · **Urgensi Fase:** Nanti · **Sesi:** 5 · **Status:** `Ditutup` · **Lintas-seksi:** §10.2 (sesi 7 selesai)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| MRD v9.5 FR-16, Penanganan Enam Skenario | Skenario 6: "Barang fisik ada namun tidak terdaftar sama sekali — Dicatat sebagai temuan. Tidak langsung didaftarkan sebagai aset" |
| MRD v9.5 FR-16, Penanganan Enam Skenario | Skenario 5: "Kondisi aset berbeda dari catatan — Masuk temuan beserta catatan TERLEBIH DAHULU, baru status aset diperbarui" |
| `docs/prd/09-audit-stock-opname.md` | Sama kata demi kata, termasuk penegasan "dulu" pada skenario 5 |
| MRD v9.5 BR-85/BR-86 (PRD-09) | "Kondisi beda dari catatan → temuan+catatan dulu, baru status diperbarui. Barang tak terdaftar → temuan, tidak langsung jadi aset" |
| Blueprint §5, SCR-I10 | "Ringkasan: cocok, tidak ditemukan, salah ruangan, selisih komponen, kewajiban menyimpang, karakteristik tidak sesuai, barang tak terdaftar" |
| Blueprint §5, SCR-I05 | "tombol Ubah Status Aset (khusus dalam audit)" — tanpa urutan apa pun |
| Blueprint §10.2 | "FR-16 Audit & Stock Opname \| SCR-I01–I15 \| Penuh — tiga tingkat, enam skenario, pengecualian scan" |
| `docs/ROADMAP.md` §12 7.7 | "Cakupan scenario sesuai PRD, termasuk: … barang fisik belum terdaftar" |

**Kutipan**

> Ringkasan: cocok, tidak ditemukan, salah ruangan, selisih komponen, kewajiban menyimpang, karakteristik tidak sesuai, barang tak terdaftar

**Akibat**

Lima dari enam skenario FR-16 punya layarnya sendiri: cocok dan kondisi berbeda di SCR-I05, salah ruangan di SCR-I15, tidak ditemukan di SCR-I09, penggabungan temuan bertentangan berjalan otomatis. Skenario keenam tidak punya layar sama sekali.

"Barang tak terdaftar" muncul dua kali di Blueprint, keduanya sebagai **hasil**, bukan sebagai tempat mencatat: sebagai angka pada ringkasan penutupan SCR-I10, dan sebagai cabang terakhir bagan §6 UF-11. Tidak ada satu pun elemen fungsional di §5 Grup I yang menyediakan tombol, form, atau daftar untuk mencatat barang fisik yang tidak terdaftar. Angka pada ringkasan SCR-I10 karena itu selalu nol — tidak ada jalan menaikkannya.

Skenario kelima punya layarnya tetapi kehilangan aturannya. FR-16 dan BR-85/BR-86 menuntut urutan yang tegas: temuan beserta catatan dicatat **terlebih dahulu**, status aset diperbarui **sesudahnya**. SCR-I05 hanya menyediakan "tombol Ubah Status Aset (khusus dalam audit)" tanpa menyebut urutan itu, dan §9.2 SCR-I05 juga tidak. Dibangun apa adanya, auditor dapat mengubah status lebih dulu dan temuan yang menerangkan sebabnya tidak pernah terbit.

Yang membuatnya berat: §10.2 menyatakan FR-16 tercakup "Penuh — tiga tingkat, **enam skenario**, pengecualian scan". Klaim itu menyebut jumlahnya secara eksplisit, dan jumlahnya tidak benar. Pembaca §10.2 tidak punya alasan memeriksa ulang. Bentuknya sama dengan U-47, yang menemukan §10.2 mengklaim "Penuh" pada FR-13 sementara tiga perpindahan status PO tidak punya layar.

**Tambahan bukti — sesi 7, 16 September 2026**

| Tempat | Yang tertulis |
|---|---|
| MRD v9.5 FR-16, tabel "Penanganan Enam Skenario" di `.docx` | Tujuh baris: satu judul kolom, enam skenario. Yang keenam: "Barang fisik ada namun tidak terdaftar sama sekali" |
| Blueprint §6 UF-11, baris 575 | "barang fisik tidak terdaftar → temuan (tidak langsung didaftarkan sebagai aset)" · "kondisi berbeda → temuan dicatat DULU, status diperbarui setelahnya". Keduanya tanpa ID layar |

Angka "enam skenario" di §10.2 **benar**. Yang tidak benar hanya klaim "Penuh". §6 mencerminkan skenario kelima dan keenam, tetapi keduanya adalah cabang UF-11 yang tidak menunjuk layar. Langkah alur tanpa ID layar sebagai pola dicatat terpisah di **U-90**.

**Keputusan pemilik proyek — 15 September 2026 (D-7)**

(a) **Barang fisik tidak terdaftar memperoleh layar sendiri di Grup I**, bukan tombol tambahan pada SCR-I05. Alasannya: layar sesi audit sudah layar ponsel paling padat di sistem (RP-02), dan pencatatan barang tak terdaftar menuntut form tersendiri — nama barang, jumlah, foto, catatan — yang tidak muat sebagai sisipan.

**Akibatnya jumlah layar naik lagi: 115 menjadi 116.** Angka 115 sendiri berasal dari D-5 di sesi 4 (Buku Perpindahan Antar Tenant memperoleh ID layar sendiri di Grup F). Sesi 8 wajib menyesuaikan §5, §7, §8, §9.2, §10.1, §10.2, `UIB_COVERAGE.md`, dan aritmetika pembagian sesi di §5 berkas ini terhadap angka 116, bukan 114 maupun 115.

(b) **Urutan wajib skenario kelima ditegakkan lewat kunci, bukan sekadar panel penegas.** Tombol Ubah Status pada SCR-I05 terkunci sampai temuan atas aset itu tercatat, disertai alasan tertulis pada tombolnya — kunci karena aturan bisnis, jadi tampil nonaktif beserta alasannya sesuai S-01, bukan disembunyikan.

**Yang masih tersisa**

Nama, ID, dan kolom layar barunya — jatah sesi 8. Temuan tetap `Terbuka` sampai layar itu ada di Blueprint.

**Catatan Penutupan:** Bentuknya diputuskan 15 September 2026 (D-7): layar sendiri di Grup I untuk barang tak terdaftar, dan tombol Ubah Status dikunci sampai temuan tercatat. Jumlah layar naik 115 → 116 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-58 — §7 memberi Auditor `✓` pada tiga layar yang memuat aksi terlarang baginya

**Tingkat:** Major · **Urgensi Fase:** Sekarang · **Sesi:** 5 · **Status:** `Ditutup` · **Lintas-seksi:** §7 dan §9.3 (sesi 7 selesai)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §7, cara membaca | "✓ = screen dirender lengkap dengan aksinya · L = dirender tetapi hanya baca (lihat saja) · — = tidak dirender sama sekali, termasuk menunya" |
| Blueprint §7, AC-04 | "Auditor mendapat ✓ pada seluruh screen sesi audit, tetapi tetap — pada SCR-C11 (edit aset), SCR-E05 (karakteristik ruangan), SCR-I02/I13 (buka & tutup periode), dan SCR-I12 dalam arti menutup temuan" |
| Blueprint §9.3, S-01 | "Tombol yang terkunci karena aturan bisnis ditampilkan nonaktif beserta alasannya; tombol yang terkunci karena wewenang tidak dirender sama sekali" |
| Blueprint §0, K-04 | "Tidak ada screen atau tombol aksi yang role-nya tidak berwenang. Menu yang tidak berwenang disembunyikan, bukan sekadar dinonaktifkan" |
| Blueprint §7 | SCR-I01 Auditor ✓ · SCR-I03 Auditor ✓ · SCR-I14 Auditor ✓ |
| Blueprint §5, SCR-I01 | "…jumlah temuan terbuka; tombol Buka Periode Baru" |
| Blueprint §5, SCR-I03 | "…tautan ke Daftar Temuan; tombol Tutup Periode" |
| Blueprint §5, SCR-I14 | "…tombol Cetak; area unggah scan ber-TTD" |
| MRD v9.5 Section 8 | "Buka Periode Stock Opname" — Auditor `-` · "Tutup Periode Stock Opname" — Auditor `-` · "Upload BA final" — hanya Admin ✓ dan Inventaris ✓ |
| MRD v9.5 Section 8, catatan v6.0 | "Auditor TETAP tidak boleh mengedit field aset lain, mengubah karakteristik ruangan, membuka periode, maupun menutup temuan" |

**Kutipan**

> ✓ = screen dirender lengkap dengan aksinya

> Auditor mendapat ✓ pada seluruh screen sesi audit, tetapi tetap — pada SCR-C11 (edit aset), SCR-E05 (karakteristik ruangan), SCR-I02/I13 (buka & tutup periode), dan SCR-I12 dalam arti menutup temuan

**Akibat**

AC-04 menangani pembatasan pada tingkat **layar**: SCR-I02 dan SCR-I13 memang `—` bagi Auditor di §7, dan itu benar. Yang tidak ditangani: kedua aksi terlarang itu juga duduk sebagai tombol di layar lain yang Auditor terima penuh.

| Layar | Auditor di §7 | Tombol yang ikut terbawa | Wewenangnya di Section 8 |
|---|---|---|---|
| SCR-I01 Daftar Periode Stock Opname | `✓` | Buka Periode Baru | Auditor `-` |
| SCR-I03 Detail & Progres Periode | `✓` | Tutup Periode | Auditor `-` |
| SCR-I14 BA Rekap Audit | `✓` | Area unggah scan ber-TTD | Tidak ada baris yang memberi Auditor wewenang mengunggah |

Tiga aturan tidak dapat berlaku sekaligus. Legenda §7 menyatakan ✓ berarti layar dirender **lengkap dengan aksinya**. S-01 menyatakan tombol yang terkunci karena wewenang **tidak dirender sama sekali**. K-04 mengulanginya sebagai batasan. Salah satu dari ketiganya harus mengalah, dan Blueprint tidak menyatakan yang mana.

Mencetak BA Rekap memang hak Auditor — ia salah satu dari tiga penandatangan (BR-94), dan AC-03 menyebut SCR-I14 untuk kolom Romo dengan arti "dapat membuka & mencetak". Yang tidak punya dasar adalah area unggahnya: Section 8 hanya mengenal baris "Upload BA final" untuk Admin dan Inventaris, dan itu pun untuk BA Penghapusan.

Urgensinya `Sekarang` walaupun layarnya Fase 7. Yang diputuskan bukan layar audit, melainkan **arti nilai ✓ itu sendiri** — dan arti itu dipakai `MenuBuilder` serta perenderan berbasis kapabilitas yang dibangun pada checkpoint 2.9. Bila ✓ boleh berarti "layar penuh, sebagian tombol disembunyikan menurut kapabilitas", mekanismenya satu; bila tidak, §7 wajib memakai nilai ketiga. Keputusan yang turun belakangan berarti membongkar mekanisme yang sudah jalan. Keluarganya sama dengan U-08.

**Tambahan bukti — sesi 7, 16 September 2026**

Sisi §7 dan §9.3 sudah diperiksa. D-8 tetap berlaku, tetapi tiga hal perlu ikut masuk saat legenda ditulis ulang.

| Tempat | Yang tertulis |
|---|---|
| Blueprint §7, AC-04 | "tetap — pada … SCR-I12 **dalam arti menutup temuan**" |
| Blueprint §7, SCR-I12 | Auditor `L` |
| Blueprint §7, SCR-K01 dan SCR-K02 | Admin ✓, **Bendahara ✓**. Inventaris, Sarpras, Sekretariat, Romo `L` |
| MRD v9.5 Section 8 | Bendahara tidak punya satu pun ✓ selain "Lihat Dashboard" dan "Export Laporan" |
| `database/seeders/RolePermissionSeeder.php` | `bendahara`: `dashboard.view`, `report.export`, dan tidak ada yang lain |

1. **AC-04 memakai tanda "—" dalam arti yang tidak dikenal legenda.** Menurut legenda, "—" berarti layar tidak dirender. AC-04 memakainya untuk "tombol tertentu tidak ada", padahal tabelnya sendiri menulis `L`. Kalimat AC-04 perlu ditulis ulang bersama legenda.
2. **Nilai ✓ dan `L` tidak dapat dibedakan bagi role tanpa kapabilitas.** Pada SCR-K01 dan SCR-K02, Bendahara diberi ✓ sementara Inventaris diberi `L`, padahal kapabilitas keduanya di layar itu sama, yaitu hanya ekspor. Dengan bacaan D-8, keduanya menghasilkan layar yang sama persis.
3. **Nilai ✓ diberikan pada layar yang tidak punya aksi.** SCR-K02 layar hanya-tambah menurut S-04, jadi tidak ada tombol untuk disaring bagi siapa pun, tetapi Admin dan Bendahara tetap ✓.

Legenda yang ditulis ulang perlu menyatakan **kapan** sebuah sel diisi ✓ dan kapan `L`, bukan hanya apa artinya.

S-01 diadu dengan ketujuh pola dan tidak bertentangan dengan satu pun. ST-P1 tidak merender tombol yang tidak berwenang, dan ST-P4 menampilkan nonaktif tombol yang terhalang aturan. Keduanya bunyi S-01.

Lubang yang lebih dalam, yaitu dari mana nilai `L` dan `—` dihitung, dicatat terpisah di **U-89**.

**Keputusan pemilik proyek — 15 September 2026 (D-8)**

Opsi (a). **Nilai `✓` di §7 berarti "layar dirender, tombol disaring per kapabilitas".** Legenda §7 diperbaiki agar berbunyi demikian; S-01 tetap berlaku tanpa perubahan — tombol yang terkunci karena wewenang tetap tidak dirender sama sekali.

Alasannya: itu memang cara kerja penyaringan yang sudah dibangun di repositori. Kapabilitas disambungkan ke Gate lewat `Gate::after` (ADR-0003), dan perenderan tombol per kapabilitas adalah mekanisme yang sama yang dipakai `MenuBuilder` pada checkpoint 2.9. Nilai keempat pada §7 akan menuntut tabel akses menyimpan daftar pengecualian per sel — pengetahuan yang sudah ada di matriks kewenangan dan tidak perlu disalin.

Konsekuensi yang disengaja: §7 menjawab pertanyaan "layar ini dirender atau tidak", bukan "tombol mana yang tampil". Pertanyaan kedua dijawab matriks kewenangan MRD Section 8 lewat kapabilitas, bukan oleh Blueprint.

**Yang masih tersisa**

Sesi 8 menulis ulang kalimat legenda §7 dan memeriksa apakah ada sel lain yang mengandaikan bacaan lama. Temuan tetap `Terbuka` sampai legenda itu berubah.

**Catatan Penutupan:** Diputuskan 15 September 2026 (D-8): `✓` berarti layar dirender dengan tombol disaring per kapabilitas; legenda §7 diperbaiki, S-01 tetap berlaku · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-59 — Penggabungan otomatis temuan bertentangan hanya hidup di §10.3

**Tingkat:** Minor · **Urgensi Fase:** Nanti · **Sesi:** 5 · **Status:** `Ditutup` · **Lintas-seksi:** §10.3 (sesi 7 selesai)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| MRD v9.5 BR-84, baris 782 | "Bila satu aset menghasilkan dua temuan bertentangan — tercatat hilang di ruangan asal dan ditemukan di ruangan lain — sistem OTOMATIS MENGGABUNGKAN keduanya menjadi satu temuan" |
| MRD v9.5 NFR-12, baris 2395 | "Sistem wajib mendeteksi & menggabungkan temuan bertentangan atas aset yang sama secara otomatis (BR-84)" |
| Blueprint §10.3 | "NFR-12 Konsistensi Temuan \| Penggabungan temuan bertentangan berjalan otomatis, ditampilkan sebagai satu baris \| SCR-I11, SCR-I15" |
| Blueprint §5, SCR-I11 | "Tabel: aset/objek, jenis temuan, ruangan, sesi asal, catatan auditor, status … filter status; tombol Tindak" — tanpa penggabungan |
| Blueprint §5, SCR-I15 | "Kartu konfirmasi: aset terdaftar di ruangan A, di-scan di ruangan B; penegasan 'Lokasi tetap di ruangan lama sampai ada pemindahan resmi'; tombol Catat sebagai Temuan" — tanpa penggabungan |
| Blueprint §9.2, SCR-I11 | "Label sumber 'Stock Opname' wajib tampil pada setiap baris. Empty positif: tidak ada temuan terbuka" — tanpa penggabungan |
| Blueprint §10.1 | "SCR-I15 \| FR-16 Enam Skenario \| BR-84, NFR-12" |

**Kutipan**

> Penggabungan temuan bertentangan berjalan otomatis, ditampilkan sebagai satu baris

**Akibat**

Aturannya ada di Blueprint, tetapi hanya di §10.3 — tabel yang judulnya "NFR yang Berdampak Langsung ke UI", bukan tempat orang membaca spesifikasi layar. Elemen fungsional SCR-I11 dan SCR-I15 di §5 tidak menyebutnya, dan §9.2 SCR-I11 juga tidak.

Yang hilang bukan sekadar catatan. Satu baris temuan gabungan berbeda dari baris temuan biasa: ia lahir dari dua sesi audit yang berbeda, dua ruangan yang berbeda, dan dua catatan auditor yang berbeda. Kolom "sesi asal" dan "ruangan" pada tabel SCR-I11 masing-masing hanya menyediakan satu nilai. Inventaris yang menindak baris itu perlu melihat kedua sisinya untuk menutupnya dengan catatan yang masuk akal.

Bentuknya sama dengan U-34: aturan yang hidup di satu bagian Blueprint dan tidak pernah turun ke elemen layarnya.

**Tambahan bukti — sesi 7, 16 September 2026**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §6, kalimat setelah bagan UF-11 | "Penggabungan otomatis: bila satu aset menghasilkan dua temuan bertentangan (hilang di ruangan A, ditemukan di ruangan B), sistem menggabungkannya menjadi satu temuan tanpa campur tangan pengguna" |
| Blueprint §10.1 | SCR-I11, SCR-I12 — NFR-12 · SCR-I15 — NFR-12 |
| Blueprint §10.3, NFR-12 | Layar terdampak: SCR-I11, SCR-I15. SCR-I12 tidak |

Aturan itu hidup di dua tempat, yaitu kalimat penutup UF-11 dan §10.3, dan keduanya bukan spesifikasi layar. §10.1 dan §10.3 pun tidak sepakat tentang layar mana yang terdampak. Selisih itu masuk tabel **U-95**. Sisi §10.3 terbukti. Perbaikannya tetap menurunkan aturan ini ke elemen SCR-I11 dan ke §9.2.

**Yang perlu diputuskan pemilik proyek**

Tidak ada. Sesi 8 menurunkan rumusan §10.3 ke elemen SCR-I11 — bentuk baris temuan gabungan, dan bagaimana dua sesi asal ditampilkan pada satu baris.

**Catatan Penutupan:** Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-60 — Hibah keluar organisasi tidak punya requirement, tidak punya PRD, dan tidak punya layar

**Tingkat:** Major · **Urgensi Fase:** Nanti · **Sesi:** 5 · **Status:** `Ditunda` · **Lintas-seksi:** §10.2 (sesi 7 selesai)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| MRD v9.5 FR-09, baris 1531 | "Hibah — Alur sama dengan penghapusan, status akhir 'Dihibahkan'" — tanpa kata "antar tenant" |
| MRD v9.5 BR-28, baris 453 | "Aset yang keluar karena hibah memakai status 'Dihibahkan', tetap melalui proses BA yang sama" — tanpa kata "antar tenant" |
| MRD v9.5 FR-10, baris 1554 | "Antar Tenant — Dua bentuk: Pinjam (data tetap di tenant asal) dan Hibah (aset asal ditutup, tenant tujuan mencatat aset baru)" |
| MRD v9.5 BR-145, baris 508 | "HIBAH ANTAR TENANT: aset pada tenant asal diberi status 'Dihibahkan' … Tenant tujuan mencatat aset baru dengan nomor tenant tujuan" |
| MRD v9.5 FR-19, baris 2140 | Satu-satunya dokumen hibah yang didaftar: "Berita Acara Hibah Antar Tenant" |
| `docs/prd/04-traceability-siklus-hidup.md` | FR-09: "Hibah — Alur sama dengan penghapusan, status akhir 'Dihibahkan'" · BR-28 sama persis dengan MRD |
| `docs/prd/05-pemindahan-aset.md` | Seluruh pembahasan hibah berjudul "Hibah Antar Tenant" — BR-144–146, BR-154 |
| Blueprint §5, judul Grup J | "Grup J — Penghapusan, **Hibah** & Penggantian" — enam layar, tidak satu pun hibah |
| Blueprint §3, simpul 8 | "PENGHAPUSAN & PENGGANTIAN" — tanpa hibah; hibah ada di simpul 5.5 "Antar Tenant (Pinjam · Hibah)" |
| Blueprint §10.2 | "FR-09 Siklus Hidup Aset \| SCR-J01–J06, SCR-C14 \| Penuh" — SCR-F08 tidak didaftar |
| `docs/ROADMAP.md` §13 8.3 | "External Grant / Hibah Keluar — Jika aset keluar organisasi." Ditaruh di Fase 8 Disposal, bukan Fase 5 Movement |

**Kutipan**

> Hibah — Alur sama dengan penghapusan, status akhir "Dihibahkan"

> Aset yang keluar karena hibah memakai status "Dihibahkan", tetap melalui proses BA yang sama

**Akibat**

MRD memuat dua rumusan hibah dan tidak pernah menyatakan keduanya benda yang sama.

Yang pertama, FR-09 dan BR-28, ditulis generik: aset **keluar**, alurnya sama dengan penghapusan, status akhirnya Dihibahkan. Yang kedua, FR-10 dan BR-145, ditulis spesifik: perpindahan antar tenant, aset asal ditutup, tenant tujuan mencatat aset baru yang tertaut. Keduanya memakai status yang sama, dan di situlah keduanya kabur menjadi satu.

Dua bacaan sama-sama dapat dibela:

- **Sama.** Setiap sebutan hibah lain di MRD memang "antar tenant", dan FR-19 hanya mengenal satu dokumen hibah. Bila begitu, tidak ada layar yang hilang — yang salah tinggal judul Grup J dan klaim §10.2.
- **Berbeda.** BR-28 berbunyi "keluar", bukan "pindah tenant", dan pada perpindahan antar tenant aset tidak keluar dari organisasi — ia pindah rak. `docs/ROADMAP.md` menaruh "External Grant / Hibah Keluar" di **Fase 8 Disposal**, bukan Fase 5 Movement, jadi penulis ROADMAP membacanya sebagai proses tersendiri.

**Pemilik proyek menetapkan bacaan kedua pada 15 September 2026:** hibah keluar organisasi adalah proses tersendiri, dan requirement-nya memang belum ada. Aset yang dihibahkan ke pihak di luar paroki tidak punya tenant tujuan, jadi tidak ada aset baru yang tertaut — ia keluar dari pembukuan lewat Berita Acara, persis seperti penghapusan, dengan status akhir Dihibahkan.

Yang hilang karena itu bertingkat tiga, dan tidak satu pun dapat diisi Blueprint:

1. **Requirement.** Tidak ada BR yang mengatur penandatangan BA Hibah Keluar, tidak ada FR-19 yang mendaftarkan dokumennya, tidak ada ketentuan apakah donatur atau pihak penerima dicatat.
2. **PRD.** `docs/prd/04-traceability-siklus-hidup.md` menyalin FR-09 apa adanya, jadi ia membawa kekaburan yang sama.
3. **Layar.** Grup J berjudul "Penghapusan, **Hibah** & Penggantian" tetapi tidak memuat satu pun layar hibah, dan §10.2 mengklaim FR-09 tercakup "Penuh" lewat `SCR-J01–J06, SCR-C14` — daftar yang bahkan tidak memuat SCR-F08.

§0 Blueprint melarang Blueprint menambah atau menafsirkan ulang Business Rule maupun lifecycle. Perbaikannya karena itu **wajib turun lebih dulu di PRD, lalu ADR baru** — bukan di Blueprint (ROADMAP §22). Sampai itu terjadi, layar hibah keluar tidak dapat dibangun tanpa mengarang aturan, dan itulah sebabnya temuan ini Blocking. Urgensinya `Nanti` karena layarnya jatuh di Fase 8.

**Tambahan bukti — sesi 7, 16 September 2026**

| Tempat | Yang tertulis |
|---|---|
| MRD v9.5 FR-09, tabel Siklus Hidup di `.docx` | Enam baris: satu judul, lima proses. Yaitu Pemindahan, Penggantian, Penghapusan, **Hibah** ("Alur sama dengan penghapusan, status akhir Dihibahkan"), dan Pelepasan Komponen |
| Blueprint §10.2, FR-09 | "SCR-J01–J06, SCR-C14 — Penuh" |
| Blueprint §6 | Satu-satunya alur hibah adalah UF-07 Hibah Antar Tenant |

Dihitung dari `.docx`, empat dari lima proses FR-09 punya layar. Pemindahan dipikul Grup F lewat FR-10, sedangkan Hibah tidak punya layar. Status tetap `Ditunda` (D-6). Kedua cacat Blueprint-nya tetap dikerjakan sesi 8.

**Keputusan pemilik proyek — 15 September 2026 (D-6)**

**Hibah keluar organisasi ditunda ke versi berikutnya.** Versi sekarang dikerjakan dari MRD v9.5 dan PRD apa adanya — hibah yang dikenal sistem hanya hibah antar tenant, lewat SCR-F08. Tidak ada pasal requirement baru, tidak ada ADR baru, dan tidak ada layar baru untuk hibah keluar pada versi ini.

Tingkat diturunkan dari Blocking menjadi Major karena itu. Blocking berarti pekerjaan pada layar terkait berhenti sampai temuan ditutup; bila layarnya memang tidak dibangun pada versi ini, tidak ada yang berhenti. Pertentangan dokumennya sendiri tidak hilang — ia tetap tercatat utuh di atas agar versi berikutnya tidak perlu menemukannya ulang.

**Dua cacat Blueprint tidak ikut ditunda.** Keduanya nyata walau hibah keluar dibuang dari lingkup, dan keduanya dikerjakan sesi 8:

1. **Judul Grup J** berbunyi "Penghapusan, **Hibah** & Penggantian" sementara keenam layarnya tidak memuat hibah sama sekali. Diubah menjadi "Penghapusan & Penggantian", selaras dengan simpul 8 §3 yang memang sudah berbunyi "PENGHAPUSAN & PENGGANTIAN".
2. **Klaim cakupan §10.2** menyatakan FR-09 tercakup "Penuh" oleh `SCR-J01–J06, SCR-C14`. Daftar itu tidak memuat SCR-F08 Hibah Antar Tenant, padahal hibah adalah satu dari lima proses FR-09. SCR-F08 ditambahkan ke daftar.

**Yang masih tersisa — versi berikutnya**

Bila hibah keluar organisasi jadi dikerjakan: pasal Hibah Keluar di `docs/prd/04-traceability-siklus-hidup.md` (penandatangan Berita Acara, apakah pihak penerima dicatat sebagai master data, apakah dokumennya masuk daftar keluaran FR-19), ADR baru bila pasal itu menyimpang dari MRD v9.5, lalu layarnya di Grup J. Temuan berstatus `Ditunda`, bukan `Ditutup`, supaya tetap muncul saat lingkup versi berikutnya disusun.

**Catatan Penutupan:** —

---

### U-61 — Tidak ada baris wewenang untuk menjalankan penyusutan tahunan

**Tingkat:** Major · **Urgensi Fase:** Nanti · **Sesi:** 5 · **Status:** `Ditutup` · **Lintas-seksi:** §7 (sesi 7 selesai)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §7 | "SCR-K03 Eksekusi Penyusutan Tahunan — Admin ✓ · Inventaris — · Sarpras — · Bendahara `L` · Sekretariat — · Romo — · Auditor —" |
| MRD v9.5 Section 8 | Tiga puluh tujuh baris aksi. Tidak satu pun menyebut menjalankan perhitungan penyusutan. Yang paling dekat, "Terapkan ulang klasifikasi finansial (BR-172)", adalah tindakan lain |
| MRD v9.5 FR-17, Alur Perhitungan tahap 4 | "Eksekusi — Awal tahun berikutnya, atas tahun buku yang baru berakhir (kalender Jan–Des)" — waktunya, bukan pelakunya |
| `docs/prd/08-penyusutan.md` | Sama: tahap 4 hanya menyebut waktu. Wewenang hanya disebut untuk BR-172, dan itu Admin |
| Blueprint §0, K-04 | "Tidak ada screen atau tombol aksi yang role-nya tidak berwenang" — dasarnya Section 8 |
| Blueprint §7, AC-07 | "Nilai `L` tetap berarti screen dirender" |
| Blueprint §2, P-04 Bendahara | Lima tugas utama; tidak satu pun menjalankan penyusutan |
| Blueprint §1, P-04 Bendahara | Yang TIDAK Boleh Muncul: "Seluruh tombol aksi operasional (input, pindah, hapus, PO, audit)" |

**Kutipan**

> SCR-K03 | Eksekusi Penyusutan Tahunan | Menjalankan perhitungan | Pilih tahun buku yang baru berakhir; pratinjau jumlah aset terdampak; daftar aset yang dikecualikan (nilai perolehan 0/kosong); tombol Jalankan; laporan hasil

**Akibat**

SCR-K03 adalah satu-satunya layar yang mengubah angka pembukuan seluruh tenant dalam satu ketukan, dan wewenangnya tidak berasal dari mana pun. Section 8 adalah dasar K-04 dan dasar seluruh kolom §7; ia tidak punya baris untuk tindakan ini. FR-17 menyebut kapan eksekusi berjalan, tidak menyebut siapa yang menjalankannya. PRD-08 menyalin keadaan yang sama.

Blueprint karena itu menetapkan dua hal yang tidak dapat ditelusuri: Admin `✓` dan Bendahara `L`. Nilai Bendahara yang paling janggal — `L` berarti layar dirender, sehingga Bendahara melihat layar berisi tombol Jalankan yang tidak dapat ia tekan, sementara §1 P-04 menyatakan seluruh tombol aksi operasional tidak boleh muncul baginya. Bendahara juga pihak yang paling berkepentingan atas hasilnya, jadi merendernya masuk akal; yang tidak ada hanyalah dasarnya.

Pertanyaan yang lebih dalam: apakah eksekusi tahunan memang tindakan manusia. FR-17 menyebutnya berjalan "awal tahun berikutnya" seperti pekerjaan terjadwal, sementara SCR-K03 memberinya tombol. Bila ia pekerjaan terjadwal, layar ini bukan layar eksekusi melainkan layar pemantauan, dan polanya bukan ST-P6.

Bentuknya sama dengan U-47 dan U-50: aturan yang tidak pernah ditulis, bukan layar yang salah menuliskannya.

**Tambahan bukti — sesi 7, 16 September 2026**

Sisi §7 dibuktikan dengan hitungan mesin, bukan mata.

| Tempat | Yang tertulis |
|---|---|
| MRD v9.5 Section 8, tabel di `.docx` | 38 baris: satu judul kolom dan 37 baris aksi. Tidak satu pun menyebut penyusutan |
| `docs/prd/10-multi-tenant-user-akses.md`, baris 41–76 | 36 baris. "Input massal" dan "Simpan & finalkan draft" digabung menjadi satu, karena role-nya sama |
| `database/seeders/PermissionSeeder.php` | 36 kapabilitas, "satu baris per baris matriks kewenangan". Tidak ada kapabilitas penyusutan |

Tindakan lain yang senasib, yaitu punya layar tetapi tidak punya baris wewenang, dicatat di **U-85** (keputusan G-2). Temuan ini tetap sendiri karena sudah punya keputusan D-9.

**Keputusan pemilik proyek — 15 September 2026 (D-9)**

Opsi (b) dengan satu tambahan. **Penyusutan tahunan berjalan sebagai pekerjaan terjadwal, dan SCR-K03 tetap menyediakan tombol Jalankan manual sebagai cadangan.**

Alasannya: FR-17 tahap 4 memang menuliskannya seperti pekerjaan berjadwal — "awal tahun berikutnya, atas tahun buku yang baru berakhir" — dan menggantungkan perhitungan seluruh tenant pada seseorang yang ingat menekan tombol adalah titik gagal yang tidak perlu. Tombol manual tetap ada karena pekerjaan terjadwal dapat gagal, dan tanpa tombol tidak ada jalan mengulanginya tanpa masuk ke server.

Akibatnya SCR-K03 berubah sifat: ia terutama **layar pemantauan** — kapan eksekusi terakhir berjalan, berapa aset terhitung, berapa dilewati, apa yang gagal — dengan tombol Jalankan sebagai tindakan cadangan, bukan jalan utama. Polanya tetap ST-P6 untuk sisi eksekusinya, tetapi keadaan Normal-nya bukan lagi "ringkasan sebelum jalan" melainkan hasil eksekusi terakhir.

**Yang masih tersisa**

Wewenang tombol manualnya tetap perlu dasar: Section 8 masih tidak punya barisnya, dan keputusan ini tidak menghapus kebutuhan itu — ia hanya mengecilkannya dari "siapa yang menjalankan penyusutan" menjadi "siapa yang boleh mengulanginya bila gagal". Tempatnya `docs/prd/08-penyusutan.md` lebih dulu, bukan Blueprint. Nilai Bendahara `L` ikut terjawab D-8: layar dirender baginya, tombol Jalankan disaring per kapabilitas. Temuan tetap `Terbuka` sampai pasal wewenangnya turun.

**Catatan Penutupan:** Diputuskan 15 September 2026 (D-9): penyusutan tahunan jadi pekerjaan terjadwal, dengan tombol Jalankan manual sebagai cadangan. Wewenang tombolnya masih perlu ditulis di PRD-08 · Diputuskan 16 September 2026 sebelum sesi 8 (H-51), lihat §8 · Sisi dokumen di luar Blueprint selesai 16 September 2026: `docs/prd/08-penyusutan.md` § Pelaksanaan Penyusutan Tahunan; `docs/prd/10-multi-tenant-user-akses.md` baris Jalankan penyusutan manual. Seed kapabilitas menyusul di branch tersendiri. Tetap terbuka sampai Blueprint ditulis ulang sesi 8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-62 — Penanda Review Kelompok Pajak tidak ada di kedua layar yang AC-06 tunjuk

**Tingkat:** Major · **Urgensi Fase:** Nanti · **Sesi:** 5 · **Status:** `Ditutup` · **Lintas-seksi:** §7 dan §5 Grup K (sesi 7 selesai)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §7, AC-06 | "Penanda Review Kelompok Pajak pada SCR-L02/L03 dikelola Admin; Bendahara melihatnya melalui SCR-L12 dan SCR-K01 sebagai baca saja" |
| Blueprint §5, SCR-L12 | "Tabel kelompok pajak dan masa manfaatnya; baca saja bagi selain Admin" — tanpa penanda review |
| Blueprint §5, SCR-K01 | "Dua kolom berdampingan: Jalur Pembukuan (residu Rp 1) dan Jalur Pajak (residu Rp 0); total nilai perolehan, akumulasi penyusutan, nilai buku; jumlah aset tidak disusutkan; filter kategori & tahun buku" — tanpa penanda review |
| Blueprint §5, SCR-L01/L02/L03 | "Penanda Review Kelompok Pajak" disebut pada ketiganya |
| MRD v9.5 DD-41, baris 2681 | "kolom opsional tax_group_reviewed untuk tracking review Bendahara (BR-156, BR-161)" |
| `docs/prd/08-penyusutan.md` BR-156 | "Bendahara wajib review & koreksi; nilai default tetap dipakai perhitungan walau belum direview" |
| `docs/prd/08-penyusutan.md` | "⚠️ Wajib divalidasi Bendahara. Pemetaan disusun dari tabel referensi & sifat fisik barang, bukan oleh penasihat pajak" |
| MRD v9.5 Section 8 | "Kelola master lain" — hanya Admin ✓ |
| Blueprint §7 | SCR-L12 Bendahara `L` · SCR-L02, SCR-L03 Bendahara `—` |

**Kutipan**

> Penanda Review Kelompok Pajak pada SCR-L02/L03 dikelola Admin; Bendahara melihatnya melalui SCR-L12 dan SCR-K01 sebagai baca saja

**Akibat**

AC-06 menunjuk dua layar dengan nama, dan elemen fungsional kedua layar itu tidak memuat apa yang ditunjuk. SCR-L12 hanya menampilkan kelompok pajak dan masa manfaatnya; SCR-K01 hanya menampilkan angka penyusutan dua jalur. Tidak satu pun punya kolom, ikon, atau penanda yang menyatakan kategori mana sudah ditinjau Bendahara dan mana belum.

Akibatnya lebih besar dari sekadar catatan yang meleset. BR-156 dan PRD-08 menjadikan peninjauan Bendahara sebuah **kewajiban**, dengan peringatan eksplisit bahwa pemetaan kelompok pajak disusun bukan oleh penasihat pajak dan dapat salah. DD-41 menyediakan kolomnya. Tetapi:

- Bendahara `—` pada SCR-L02 dan SCR-L03, jadi ia tidak dapat menandai kategori sebagai sudah ditinjau;
- Section 8 memberi "Kelola master lain" hanya kepada Admin, jadi wewenangnya pun tidak ada;
- kedua layar yang AC-06 janjikan tidak menampilkan penandanya.

Kewajiban yang MRD bebankan kepada Bendahara karena itu tidak punya satu pun tempat di antarmuka — tidak untuk melihatnya, tidak untuk menjalankannya. Yang ada hanyalah Admin yang dapat menyalakan penandanya sendiri, tanpa Bendahara pernah melihat daftar mana yang menunggu.

**Tambahan bukti — sesi 7, 16 September 2026**

Diperiksa ulang dari sisi §7. AC-06 menyebut dasarnya "Section 8 baris Kelola master lain, DD-41". Baris itu memberi Admin ✓ dan Bendahara –, jadi sisi wewenangnya benar. Yang tidak benar hanya klaim tampilannya: elemen SCR-L12 dan SCR-K01 di §5, serta baris §9.2 SCR-K01, tidak memuat penanda itu. Baris §9.2 untuk SCR-L12 bahkan tidak ada (U-67). Keputusan D-10 tetap berlaku, dan sisi §7 selesai.

**Keputusan pemilik proyek — 15 September 2026 (D-10)**

Opsi (b). **Peninjauan kelompok pajak tetap tindakan Admin, atas permintaan Bendahara yang disampaikan di luar sistem.** Matriks kewenangan MRD Section 8 tidak berubah — "Kelola master lain" tetap hanya Admin, dan tidak ada baris baru.

Yang tetap dikerjakan: **penandanya wajib tampil baca-saja pada SCR-L12 dan SCR-K01**, sesuai bunyi AC-06 yang selama ini menjanjikannya. Tanpa itu AC-06 menunjuk ke dua layar kosong, dan Bendahara tidak punya cara melihat kategori mana yang masih memakai nilai bawaan yang belum ia periksa — padahal PRD-08 memperingatkan pemetaan itu disusun bukan oleh penasihat pajak.

Konsekuensi yang disengaja dan diterima: **tidak ada jejak siapa meninjau dan kapan.** Kolom `tax_group_reviewed` (DD-41) hanya mencatat sudah atau belum; yang menyalakannya Admin, bukan Bendahara. Peninjauan itu sendiri jadi percakapan, bukan transaksi sistem. Diterima karena jumlah kategorinya kecil — empat belas Kategori Induk dan dua puluh lima Sub-kategori — dan peninjauannya peristiwa sekali di awal, bukan pekerjaan berulang.

**Yang masih tersisa**

Sesi 8 menambahkan kolom penanda baca-saja pada elemen SCR-L12 dan SCR-K01, beserta bentuk tampilnya untuk kategori yang belum ditinjau. Temuan tetap `Terbuka` sampai kedua layar itu memuatnya.

**Catatan Penutupan:** Diputuskan 15 September 2026 (D-10): penanda review tampil baca-saja pada SCR-L12 dan SCR-K01 sesuai bunyi AC-06; yang menyalakannya tetap Admin. Matriks kewenangan tidak berubah · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-63 — Layar master Grup L tidak menyatakan mana yang seragam lintas tenant

**Tingkat:** Major · **Urgensi Fase:** Nanti · **Sesi:** 5 · **Status:** `Terbuka` · **Lintas-seksi:** —

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| `docs/architecture/overview.md` § Tabel Bersama (tanpa `tenant_id`) | `master_categories` (L1 & L2), `category_custom_fields`, `master_statuses`, `master_units`, `mitra`, `donors` |
| `docs/architecture/overview.md` § Tabel Bertenant (dengan `tenant_id`) | `master_items` (Jenis Barang/L3), `divisions`, `borrowers`, `master_transfer_reasons`, `locations` |
| `docs/architecture/overview.md` | "`master_categories` (L1 & L2) … Kode kategori dipakai di nomor aset, wajib seragam" |
| MRD v9.5 DD-51, baris 2711 | "Master Satuan Hitung pada Central DB … Diletakkan di Central karena melekat pada master kategori yang wajib seragam lintas tenant" |
| MRD v9.5 BR-10 | "Jenis Barang per tenant, rekap tidak digabung lintas tenant" |
| Blueprint §0, K-01 | "Satu sesi hanya memiliki SATU tenant aktif. Tidak ada tampilan gabungan lintas tenant" |
| Blueprint §5, SCR-L01 | "Tampilan pohon: Kategori Induk (kode 3 digit) → Sub-kategori → Jenis Barang" — satu pohon, tiga level |
| Blueprint §5, SCR-L02 | Satu-satunya penegasan: "Kode kategori dipakai pada nomor aset dan tidak boleh diubah setelah terpakai" |
| Blueprint §5, SCR-L09 | "hanya dapat diakses Admin tenant SY" — sifat lintas tenantnya dinyatakan |
| Blueprint §5, SCR-L15 | "Kode bersifat global lintas tenant, memakai kelipatan sepuluh" — dinyatakan juga |

**Kutipan**

> Tampilan pohon: Kategori Induk (kode 3 digit) → Sub-kategori → Jenis Barang; pencarian; tombol Tambah pada tiap level

**Akibat**

SCR-L01 menampilkan tiga level sebagai satu pohon. Dua level teratas adalah baris bersama tanpa `tenant_id`; level ketiga bertenant. Layar itu tidak mengatakannya di mana pun, dan tidak ada yang membedakan kedua jenis simpul secara visual.

Akibat langsungnya: Admin tenant JP yang menambah Sub-kategori mengubah pohon yang dilihat SY dan AG juga, sementara Jenis Barang yang ia tambahkan hanya milik JP. Dua tindakan yang tampak setara di layar yang sama punya jangkauan yang berbeda, dan satu-satunya penegasan yang Blueprint sediakan — SCR-L02 soal kode yang tidak boleh diubah setelah terpakai — tidak menyinggung jangkauan sama sekali.

Kelompok yang sama menimpa empat layar lain. SCR-L05 Custom Field, SCR-L06 Satuan Hitung, dan SCR-L07 Master Status Aset seluruhnya menulis ke tabel bersama, dan tidak satu pun menyatakannya; SCR-L04 Jenis Barang menulis ke tabel bertenant dan juga tidak menyatakannya. Untuk SCR-L07 akibatnya paling tajam: penanda perilaku status menggerakkan pengecualian audit, larangan transaksi, dan perhitungan statistik di **seluruh** tenant, dan layar itu hanya menyebut "jumlah aset memakai" tanpa mengatakan jumlah itu lintas tenant.

Blueprint terbukti bisa menyatakannya. SCR-L09 menulis pembatasan tenantnya, dan §7 serta §9.2 mengulanginya. SCR-L15 menulis "Kode bersifat global lintas tenant". Jadi yang hilang bukan kemampuan menuliskannya, melainkan konsistensinya — dan justru pada layar yang paling luas jangkauannya.

K-01 memperberatnya. "Tidak ada tampilan gabungan lintas tenant" dibaca bersama layar yang isinya memang lintas tenant menghasilkan pertanyaan yang belum dijawab: apakah "jumlah aset per simpul" pada SCR-L01 dan "jumlah aset memakai" pada SCR-L07 dihitung untuk tenant aktif saja, atau untuk seluruhnya. Angka pertama melanggar kegunaannya — Admin tidak dapat tahu apakah aman mengubah sesuatu; angka kedua melanggar K-01 dan N-03.

**Keputusan pemilik proyek — 15 September 2026 (D-11 dan D-12)**

**D-11 — keduanya, bukan salah satu.** Tiap layar master Grup L memperoleh panel penegas tingkat layar yang menyatakan jangkauannya, **dan** pohon SCR-L01 memperoleh penanda jangkauan per simpul. Alasannya: panel tingkat layar tidak cukup untuk SCR-L01, karena satu layar itu memuat dua jangkauan sekaligus — Kategori Induk dan Sub-kategori berlaku bagi seluruh tenant, Jenis Barang hanya bagi tenant aktif. Admin perlu tahu sebelum menekan tombol Tambah yang mana, bukan sesudahnya.

Pembagiannya, diambil dari § Data Ownership `docs/architecture/overview.md`:

| Berlaku bagi seluruh tenant | Hanya tenant aktif |
|---|---|
| SCR-L01/L02/L03 Kategori Induk & Sub-kategori · SCR-L05 Custom Field · SCR-L06 Satuan Hitung · SCR-L07 Status Aset · SCR-L09 Mitra · SCR-L10 Donatur | SCR-L04 Jenis Barang · SCR-L08 Alasan Pemindahan · SCR-L11 Peminjam · SCR-L14 Divisi Pengelola |

**D-12 — angka pemakaian tampil per tenant beserta gabungannya.** Pada SCR-L01 ("jumlah aset per simpul") dan SCR-L07 ("jumlah aset memakai"), angkanya dipecah per tenant lalu diberi totalnya — bukan satu angka tenant aktif, bukan satu angka gabungan tanpa rincian. Alasannya: Admin yang hendak menonaktifkan sebuah status atau kategori perlu tahu tenant mana yang akan terdampak, bukan sekadar bahwa ada yang terdampak.

**Akibat yang wajib ditulis, bukan didiamkan.** Angka per tenant beserta gabungannya adalah tampilan gabungan lintas tenant, dan K-01 melarangnya — "Tidak ada tampilan gabungan lintas tenant", dasarnya BR-167 dan FR-21 tahap 4–5. N-03 mengulanginya sebagai aturan navigasi. Keputusan ini karena itu **menuntut pengecualian tertulis pada K-01**: layar master data dikecualikan dari larangan tampilan gabungan, terbatas pada angka pemakaian, karena objek yang dikelola memang satu baris yang dipakai bersama. Tanpa pengecualian itu, keputusan ini dan K-01 saling meniadakan.

**Yang masih tersisa**

Sesi 8 menulis panel penegas, penanda per simpul, bentuk angka per tenant, dan pengecualian K-01 di §0. Pengecualian K-01 menyentuh batasan yang Blueprint nyatakan bersumber dari MRD, jadi sesi 8 wajib memeriksa lebih dulu apakah rumusannya cukup ditulis sebagai kualifikasi di Blueprint atau perlu turun ke PRD-10 terlebih dahulu. Temuan tetap `Terbuka`.

**Catatan Penutupan:** —

---

### U-64 — SCR-L10 tidak menyatakan penyaringan donatur yang BR-151 tuntut

**Tingkat:** Major · **Urgensi Fase:** Nanti · **Sesi:** 5 · **Status:** `Ditutup` · **Lintas-seksi:** —

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| MRD v9.5 BR-151, baris 835 | "Visibilitas Master Donatur mengikuti prinsip BR-59/BR-60: Paroki (SY) dapat melihat seluruh donatur lintas tenant; Stasi dan Kapel hanya dapat melihat donatur yang tercatat pernah menyumbang ke tenant mereka sendiri" |
| Blueprint §5, SCR-L10 | "Tabel: nama (wajib), nomor telepon, alamat; tombol Tambah; catatan 'Donasi anonim diperbolehkan — pengisian donatur pada aset boleh dikosongkan'" |
| Blueprint §10.1 | "SCR-L10 \| FR-11 Master Donatur \| BR-151" |
| Blueprint §7 | "SCR-L10 Master Donatur — Admin ✓ · Inventaris `L` · Sarpras `L` · Bendahara `L` · sisanya —" — satu nilai untuk seluruh tenant |
| Blueprint §9.2 | SCR-L10 tidak punya baris sama sekali |
| Blueprint §5, SCR-L09 | "hanya dapat diakses Admin tenant SY" |
| Blueprint §7, AC-05 | "SCR-L09 Master Mitra hanya dapat dikelola Admin tenant SY. Admin tenant JP dan AG melihatnya sebagai L (baca saja)" |
| Blueprint §9.2, SCR-L09 | "Disabled tingkat screen: Admin tenant JP/AG melihat baca saja disertai keterangan 'Master Mitra dikelola Admin tenant SY'" |
| `docs/architecture/overview.md` | `donors` — tabel bersama tanpa `tenant_id`: "Donatur bisa menyumbang ke >1 tenant" |

**Kutipan**

> Tabel: nama (wajib), nomor telepon, alamat; tombol Tambah; catatan "Donasi anonim diperbolehkan — pengisian donatur pada aset boleh dikosongkan"

**Akibat**

§10.1 menelusuri SCR-L10 ke BR-151, jadi Blueprint tahu aturan itu berlaku. Layarnya tidak menyebutnya. Tabel donatur ditulis seolah satu daftar yang sama bagi semua orang, padahal BR-151 menuntut isinya berbeda menurut tenant aktif: SY melihat seluruhnya, JP dan AG hanya donatur yang pernah menyumbang ke tenant mereka.

Ini penyaringan baris, bukan pembatasan tombol — jenis aturan yang tidak dapat ditebak pembangun dari tabel wewenang. §7 memberi satu nilai per role untuk seluruh tenant, jadi kolom Admin `✓` tidak dapat membedakan Admin SY dari Admin JP. §9.2 tidak punya baris SCR-L10 sama sekali (lihat U-67), jadi tidak ada state yang menerangkan daftar yang tampak pendek bagi tenant kecil.

Yang membuatnya tajam adalah tetangganya. SCR-L09 Master Mitra memikul pembatasan sejenis — BR-152 — dan Blueprint menyatakannya **tiga kali**: di elemen §5, di AC-05, dan di §9.2. Dua aturan bertetangga, satu nomor BR berurutan, satu dinyatakan menyeluruh dan satu tidak sama sekali.

Akibat praktis bila dibangun apa adanya: Admin JP melihat seluruh donatur Paroki, termasuk nama dan nomor telepon penyumbang yang tidak pernah berhubungan dengan Kapel. Sejak AD-08 terbuka dan `donors` menjadi tabel bersama tanpa `tenant_id`, tidak ada lagi penjaga struktural yang menghalanginya — penyaringan itu wajib ditegakkan aplikasi, persis seperti BR-152.

**Yang perlu diputuskan pemilik proyek**

Tidak ada keputusan requirement — BR-151 sudah jelas. Yang perlu: sesi 8 menuliskan penyaringan itu di elemen SCR-L10, di catatan atas tabel akses seperti AC-05, dan di baris §9.2 yang baru — yakni bentuk keterangan bagi Stasi/Kapel bahwa daftarnya disaring, agar daftar pendek tidak disangka data hilang.

**Catatan Penutupan:** Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-65 — SCR-K04 tidak punya tempat untuk jejak pelaksanaan maupun prasyaratnya

**Tingkat:** Minor · **Urgensi Fase:** Nanti · **Sesi:** 5 · **Status:** `Ditutup` · **Lintas-seksi:** §10.1 (sesi 7 selesai)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| MRD v9.5 BR-172(e), baris 725 | "setiap pelaksanaan dicatat pelaku dan waktunya, dan Bendahara diberi tahu. Pemberitahuan bersifat informatif, bukan persetujuan" |
| MRD v9.5 BR-172, penutup | "Ketentuan (c) hanya dapat dijalankan bila aset menyimpan penanda asal nilai" |
| MRD v9.5 DD-49, baris 2705 | "Aset menyimpan penanda asal nilai untuk umur ekonomis dan Kelompok Pajak — dua penanda terpisah … Tanpa penanda ini, ketentuan BR-172(c) mustahil dijalankan" |
| Blueprint §5, SCR-K04 | "Pilih satu Sub-kategori (batas maksimal per pelaksanaan); pratinjau aset terdampak; penegasan 'Aset dengan nilai yang sudah diubah manual akan dilewati'; penegasan 'Bendahara akan diberi tahu'; tombol Jalankan" |
| Blueprint §10.1 | "SCR-K04 \| FR-21 Kewenangan Khusus \| BR-171, BR-172" — DD-49 tidak disebut |
| Blueprint §9.2, SCR-K04 | "Warning wajib: lingkup maksimal satu Sub-kategori · aset dengan nilai yang diubah manual akan dilewati · Bendahara akan diberi tahu" |

**Kutipan**

> Pilih satu Sub-kategori (batas maksimal per pelaksanaan); pratinjau aset terdampak; penegasan "Aset dengan nilai yang sudah diubah manual akan dilewati"; penegasan "Bendahara akan diberi tahu"; tombol Jalankan

**Akibat**

Tiga dari lima ketentuan BR-172 tercermin di layar: wewenang Admin lewat §7, lingkup satu Sub-kategori, dan aset ber-override dilewati. Dua tidak.

Ketentuan (e) menuntut setiap pelaksanaan dicatat pelaku dan waktunya. SCR-K04 tidak punya daftar riwayat, tab, maupun tautan ke tempat catatan itu dapat dibaca. Tindakan ini mengubah angka pembukuan satu Sub-kategori sekaligus dan menerbitkan baris penyesuaian lewat BR-102 — jenis tindakan yang justru paling perlu jejaknya terbaca. Bentuknya sama dengan U-27 dan U-50: aturan yang punya nomor tetapi tidak punya wujud.

Prasyarat DD-49 juga tidak muncul. Ketentuan (c) — aset ber-override dilewati — hanya dapat dijalankan bila aset menyimpan penanda asal nilai. Layar menjanjikan "akan dilewati" tanpa menyediakan keadaan untuk aset lama yang tidak punya penanda itu, misalnya data hasil migrasi. §10.1 memperkuatnya dengan tidak menyebut DD-49 sama sekali.

Pemberitahuan kepada Bendahara sendiri **punya** wujud dan bukan bagian temuan ini: SCR-N03 Pusat Notifikasi mendaftar "penerapan ulang klasifikasi finansial" sebagai salah satu kelompoknya, dan §2 P-04 tugas 5 menunjuk ke sana. Yang kurang hanya penelusurannya — §10.1 SCR-N03/N04 tidak menyebut BR-172.

**Tambahan bukti — sesi 6, 15 September 2026, sisi Grup N**

Diperiksa dari sisi seberang dan **terbukti**. Baris §10.1 untuk Grup N berbunyi:

> SCR-N03, SCR-N04 | FR-07 Notifikasi, FR-05 Draft, FR-10 Peminjaman, FR-21 | NFR-10

BR-172 tidak disebut, padahal SCR-N03 sendiri mendaftar "penerapan ulang klasifikasi finansial" sebagai salah satu dari lima kelompok notifikasinya, dan BR-172 butir (e) — aturan yang menetapkan tiap pelaksanaan Penerapan Ulang Klasifikasi Finansial dicatat pelaku serta waktunya dan Bendahara diberi tahu — adalah satu-satunya aturan yang mewajibkan pemberitahuan itu. Sisi SCR-K04-nya sudah tercatat di temuan ini sejak sesi 5; sisi Grup N-nya sekarang lengkap.

Satu rujukan lain juga hilang dari baris yang sama: FR-15, yang memayungi usulan status vendor. SCR-N03 mendaftarnya sebagai kelompok notifikasi keempat, sementara §10.1 tidak menelusurinya ke FR-15 sama sekali. Perbedaannya dengan BR-172: FR-15 memang **tidak** mewajibkan notifikasi, sehingga yang bermasalah bukan penelusurannya melainkan keberadaan kelompoknya. Itu dicatat tersendiri sebagai U-82, dan sisi §10.1-nya sebagai bukti pada U-69.

**Tambahan bukti — sesi 7, 16 September 2026**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §10.1, SCR-N03 dan SCR-N04 | "FR-07 Notifikasi, FR-05 Draft, FR-10 Peminjaman, FR-21 — NFR-10" |
| Blueprint §10.1, SCR-K04 | "FR-21 Kewenangan Khusus — BR-171, BR-172". DD-49 tidak disebut |
| Blueprint §9.2, SCR-K04 | "Warning wajib: … Bendahara akan diberi tahu" |

Dari sisi §10, SCR-K04 menyebut aturan Penerapan Ulang Klasifikasi Finansial tetapi tidak menyebut keputusan penanda asal nilai. SCR-N03 dan SCR-N04 tidak menyebut aturan itu sama sekali, padahal §9.2 SCR-K04 sendiri menjanjikan Bendahara diberi tahu. Kedua sisi sudah lengkap. Perbaikannya di sesi 8.

**Yang perlu diputuskan pemilik proyek**

Tidak ada. Sesi 8 menambahkan daftar riwayat pelaksanaan pada SCR-K04 (atau tautan ke tempatnya), keadaan untuk aset tanpa penanda asal nilai, dan melengkapi §10.1 dengan DD-49.

**Catatan Penutupan:** Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-66 — §10.2 menghitung butir FR-18 keliru

**Tingkat:** Minor · **Urgensi Fase:** Nanti · **Sesi:** 5 · **Status:** `Ditutup` · **Lintas-seksi:** §10.2 (sesi 7 selesai), Grup B (sesi 3 selesai)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §10.2 | "FR-18 Dashboard \| SCR-B01 \| Penuh — seluruh 12 butir" |
| MRD v9.5 FR-18, baris 2098 | Sebelas butir, dihitung ulang dengan `grep`: total nilai aset · penurunan nilai buku tahunan · jumlah aset tidak disusutkan · jumlah aset dua angka · maintenance bulan berjalan · tenggat Item Anak Tipe A · PO aktif dan usulan vendor · progres Periode Stock Opname · Temuan Audit belum ditutup · aset dipinjamkan · statistik per kategori/jenis/ruangan |
| `docs/handoff/2026-09-15-audit-uib-sesi-3.md` §5 | "Sebelas butir FR-18 vs delapan blok SCR-B01 — Cocok, butir demi butir" |

**Kutipan**

> FR-18 Dashboard | SCR-B01 | Penuh — seluruh 12 butir

**Akibat**

FR-18 punya sebelas butir; §10.2 menulis dua belas. Dihitung sendiri pada `docs/requirement/extracted_requirement.txt` baris 2098, dan sesi 3 menghitung sebelas juga saat memeriksa Grup B.

Ringan sendirian — tidak ada isi dashboard yang hilang, dan sesi 3 sudah membuktikan kedelapan blok SCR-B01 mencakup kesebelas butir itu. Yang membuatnya layak dicatat adalah bentuknya: §10.2 menyebut angka untuk meyakinkan pembaca bahwa cakupannya diperiksa. Pada baris ini angkanya tidak pernah cocok, dan pada baris FR-16 angkanya menutupi layar yang benar-benar hilang (U-57). Klaim "Penuh" di §10.2 karena itu tidak dapat dipakai sebagai bukti tanpa dihitung ulang — tiga baris sudah terbukti demikian: FR-09 (U-60), FR-13 (U-47), FR-16 (U-57), dan sekarang FR-18.

Dicatat di sesi 5 walau §10.2 jatah sesi 7 dan Grup B jatah sesi 3 yang sudah selesai, mengikuti aturan sesi ini: yang ditemukan di luar bagian sendiri dicatat sebagai temuan, tidak dikerjakan.

**Tambahan bukti — sesi 7, 16 September 2026**

Dihitung ulang dari `.docx` MRD. FR-18 berbentuk **daftar berpoin, bukan tabel**, dengan sebelas butir (baris 2099–2109 di `extracted_requirement.txt`). Hasilnya cocok dengan hitungan sesi 3. Angka "12" di §10.2 keliru, dan sisi §10.2 terbukti.

**Yang perlu diputuskan pemilik proyek**

Tidak ada. Sesi 8 membetulkan angkanya menjadi sebelas, dan memeriksa ulang seluruh klaim "Penuh" di §10.2 dengan menghitung, bukan dengan membaca.

**Catatan Penutupan:** Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-67 — Tiga belas layar Grup I, J, dan L tidak punya baris §9.2

**Tingkat:** Major · **Urgensi Fase:** Nanti · **Sesi:** 5 · **Status:** `Ditutup` · **Lintas-seksi:** §9.2 (sesi 7 selesai)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §9.1 | "Tujuh state wajib dipikirkan untuk setiap screen. Agar tidak diulang 114 kali, di bawah ini didefinisikan tujuh pola; Section 9.2 memetakan setiap screen ke pola dan menambahkan state khusus yang tidak tercakup pola" |
| Blueprint §9.2 | Tujuh puluh empat baris. Satu-satunya rujukan kolektif: `SCR-H01–H07` |
| `docs/design/UIB_COVERAGE.md` | Kolom §9.2 kosong pada ketiga belas layar di bawah |
| `docs/ROADMAP.md` §21 | State wajib tersedia sebelum layar dianggap selesai |

**Kutipan**

> Section 9.2 memetakan setiap screen ke pola dan menambahkan state khusus yang tidak tercakup pola

**Akibat**

Tiga belas layar tidak punya baris di §9.2, jadi tidak punya pola dan tidak punya state khusus:

| Layar | Pola yang wajar | Yang hilang karenanya |
|---|---|---|
| SCR-I04 Daftar Sesi Audit Ruangan | ST-P1 | Keadaan saat tidak ada periode berjalan; bentuk penanda sesi tergantung |
| SCR-I07 Verifikasi Item Anak Tipe A | ST-P2 | Keadaan tenggat lewat; aset tanpa Item Anak Tipe A. Bandingkan SCR-I06 yang punya barisnya |
| SCR-I15 Aset Ditemukan di Ruangan Lain | ST-P2 | Keadaan aset milik tenant lain; aset yang sudah ditandai hilang di ruangan asal |
| SCR-J02 Daftar Proses Penghapusan | ST-P1 | Empty positif; peringatan BA yang menggantung lama |
| SCR-J05 Penggantian Aset | ST-P2 | Galat aset lama terkunci; keadaan saat aset baru belum tersimpan |
| SCR-L05 Custom Field per Kategori | ST-P2 | Keadaan field yang sudah terisi data aset; urutan tampil |
| SCR-L08 Master Alasan Pemindahan | ST-P1 | Alasan yang sedang dipakai tidak dapat dihapus |
| SCR-L10 Master Donatur | ST-P1 | Daftar tersaring bagi Stasi/Kapel — lihat U-64 |
| SCR-L11 Master Peminjam | ST-P1 | Peminjam dengan pinjaman berjalan tidak dapat dinonaktifkan |
| SCR-L12 Referensi Kelompok Pajak | ST-P1 | Bentuk baca-saja bagi selain Admin |
| SCR-L13 Master Kata Kunci Barang Habis Pakai | ST-P1 | — |
| SCR-L14 Master Divisi Pengelola | ST-P1 | Divisi yang masih memegang aset tidak dapat dinonaktifkan |
| SCR-L15 Master Lokasi Utama | ST-P1 | Kode terpakai terkunci; lingkup tenant — lihat U-35 |

Ketiga belasnya diperiksa satu per satu terhadap salinan provenance. Satu-satunya rujukan kolektif di §9.2 adalah `SCR-H01–H07`, yang tidak menutupi satu pun dari ketiga belas. Sel kosongnya nyata, bukan tertutup rujukan rentang.

Beberapa di antaranya tidak berat — SCR-L13 layar daftar sederhana yang ST-P1 sudah cukup melayaninya. Yang berat adalah layar yang punya keadaan tak terduga dan tidak punya tempat untuk menuliskannya: SCR-I07 memverifikasi tenggat tanpa menyatakan bentuk tenggat lewat, SCR-I15 menangani skenario audit tanpa menyatakan apa yang terjadi bila asetnya sudah ditandai hilang, SCR-L10 menyaring barisnya menurut tenant tanpa keterangan.

Dua layar dokumen dari kelompok yang sama — SCR-I14 dan SCR-J03 — dipisahkan menjadi **U-68** karena beratnya berbeda. Pemecahan dua ini disetujui pemilik proyek 15 September 2026, mengikuti preseden U-38 dan U-39 di sesi 4.

**Tambahan bukti — sesi 7, 16 September 2026**

Diperiksa ulang dari sisi §9. Ketiga belas sel kosong tetap nyata, karena satu-satunya rujukan borongan di §9.2 tetap `SCR-H01–H07`. Dua di antaranya memikul hal yang sudah tercatat di tempat lain: SCR-L15 (U-35, lingkup Lokasi Utama) dan SCR-I15 (U-59, penggabungan otomatis temuan). Baris SCR-I15 yang ditulis sesi 8 wajib memuat keduanya.

**Yang perlu diputuskan pemilik proyek**

Tidak ada. Sesi 8 menambahkan tiga belas baris ke §9.2, memetakan pola dan state khususnya. Tabel di atas menyediakan usulan pemetaannya.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-5), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-68 — SCR-I14 dan SCR-J03 layar dokumen tanpa baris §9.2, sehingga kuncinya kehilangan sisi penerbit

**Tingkat:** Major · **Urgensi Fase:** Nanti · **Sesi:** 5 · **Status:** `Ditutup` · **Lintas-seksi:** §9.2 dan §9.1 (sesi 7 selesai)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §9.1, ST-P5 Screen Dokumen | "Disabled/Locked: Tombol unggah terkunci selama dokumen belum dicetak; dokumen yang sudah final tidak dapat diganti" |
| Blueprint §9.2, SCR-J04 | "Disabled: terkunci sebelum BA draft dicetak. Success: status menjadi Dihapus + baris penghentian penyusutan terbit" |
| Blueprint §9.2 | SCR-I14 dan SCR-J03 tidak punya baris sama sekali |
| Blueprint §5, SCR-J03 | "Pratinjau BA dengan kolom TTD Pelaksana, Inventaris, Sarpras, Romo; memuat lokasi aset; tombol Cetak" |
| Blueprint §5, SCR-I14 | "Pratinjau BA satu periode dengan kolom TTD Auditor, Inventaris, Romo; catatan lintas tenant …; tombol Cetak; area unggah scan ber-TTD" |
| Blueprint §0, K-09 | "Tanda tangan dilakukan fisik. Tidak ada screen 'tanda tangan' di sistem — hanya cetak dan unggah hasil scan" |
| MRD v9.5 BR-25, baris 443 | "BA Penghapusan terbit otomatis berstatus DRAFT tanpa tanda tangan. Final hanya setelah scan ber-tanda tangan diunggah" |
| MRD v9.5 BR-93, baris 810 | "Berita Acara Rekap Audit terbit setelah periode ditutup … ditandatangani sekali" |
| Blueprint §9.2, SCR-F08 dan SCR-G08 | Keduanya layar dokumen dan keduanya punya barisnya |

**Kutipan**

> Disabled/Locked | Tombol unggah terkunci selama dokumen belum dicetak; dokumen yang sudah final tidak dapat diganti

**Akibat**

Kunci ST-P5 bergantung pada satu fakta: apakah dokumennya sudah dicetak. Fakta itu lahir di layar cetak. SCR-J04 memikul kuncinya — "terkunci sebelum BA draft dicetak" — sedangkan SCR-J03, layar yang menerbitkan fakta tersebut, tidak punya baris §9.2 sama sekali. Jadi separuh mekanisme punya spesifikasi dan separuhnya tidak: tidak ada yang menyatakan apa yang tercatat saat tombol Cetak ditekan, apa yang terjadi bila dicetak dua kali, dan bagaimana keadaan "sudah dicetak" ditampilkan.

SCR-I14 lebih berat lagi karena ia memegang **kedua** paruh dalam satu layar — pratinjau, tombol Cetak, dan area unggah scan ber-TTD sekaligus — dan tetap tidak punya baris. Akibatnya tidak ada yang menyatakan area unggahnya terkunci sebelum dicetak, tidak ada yang menyatakan BA final tidak dapat diganti, dan tidak ada yang menyatakan apa yang tampil bila periode belum ditutup padahal BR-93 mensyaratkan penutupan lebih dulu.

Perbandingannya yang menentukan: setiap layar dokumen lain punya barisnya. SCR-J04 punya, SCR-G08 punya, SCR-F08 punya kombinasi ST-P2 + ST-P5. Hanya dua layar cetak ini yang kosong, dan keduanya BA ber-tanda tangan fisik yang K-09 jadikan batas antara sistem dan dunia luar.

Dipisahkan dari **U-67** atas keputusan pemilik proyek 15 September 2026, mengikuti preseden U-38 dan U-39: layar biasa digabung, layar dengan berat tersendiri diberi nomor sendiri.

**Tambahan bukti — sesi 7, 16 September 2026**

Sisi §9.1 sudah diperiksa. ST-P5 mengandaikan **satu** layar yang memegang cetak sekaligus unggah: "tombol unggah terkunci selama dokumen belum dicetak".

| Dokumen | Layar cetak | Layar unggah |
|---|---|---|
| BA Rekap Audit | SCR-I14 (elemen: "tombol Cetak; area unggah scan ber-TTD") | SCR-I14 |
| BA Penghapusan | SCR-J03 | SCR-J04 |
| Purchase Order | SCR-G07 | SCR-G08 |
| Draft Konfirmasi | SCR-G12 | SCR-G12 |
| BA Hibah | SCR-F08 | SCR-F08 |

Pada penghapusan dan PO, kunci ST-P5 menyeberangi dua layar. Karena itu status "sudah dicetak" harus tersimpan di antara keduanya. SCR-J02 memang memuatnya ("status BA: Draft · Dicetak · BA Final Terunggah"). Untuk PO tidak ada padanannya: enam status PO tidak mengenal "Dicetak", padahal §9.2 SCR-G08 menulis "terkunci selama PO belum dicetak".

Jadi yang kurang bukan polanya, melainkan pemetaan dan tempat penyimpanan keadaan cetak.

**Yang perlu diputuskan pemilik proyek**

Tidak ada. Sesi 8 menambahkan dua baris ST-P5 ke §9.2: untuk SCR-J03, keadaan sebelum dan sesudah dicetak beserta perilaku cetak ulang; untuk SCR-I14, keduanya sekaligus ditambah keadaan periode belum ditutup.

**Catatan Penutupan:** Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) · Kunci "unggah setelah dicetak" hanya berlaku pada BA Penghapusan; PO, BA Hibah, Draft Konfirmasi, dan BA Rekap Audit memakai syarat lain (keputusan pemilik proyek 17 September 2026)

---

### U-69 — Empat baris §10.1 mengosongkan kolom BR/NFR padahal aturannya ada

**Tingkat:** Minor · **Urgensi Fase:** Nanti · **Sesi:** 5 · **Status:** `Ditutup` · **Lintas-seksi:** §10.1 (sesi 7 selesai)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §10.1 | "SCR-I07 \| FR-16 tahap 5, FR-07 Tipe A \| —" |
| Blueprint §10.1 | "SCR-I08 \| FR-16 tahap 6, FR-03 \| —" |
| Blueprint §10.1 | "SCR-I10 \| FR-16 tahap 8 \| —" |
| Blueprint §10.1 | "SCR-L11 \| FR-11 Master Peminjam \| —" |
| `docs/prd/09-audit-stock-opname.md` BR-89 | "Item Anak Tipe A: cek keberadaan dokumen fisik & status tenggat (lewat/tidak). Penyimpangan salah satunya = temuan" |
| `docs/prd/09-audit-stock-opname.md` BR-90 | "Karakteristik Ruangan diverifikasi; auditor hanya catat temuan, tidak boleh ubah data" |
| `docs/prd/09-audit-stock-opname.md` BR-78 | "Sesi audit ditutup manual oleh auditor, tidak otomatis. Boleh digantung & dilanjutkan hari lain" |
| MRD v9.5 BR-148, baris 520 | "Peminjam dicatat sebagai MASTER DATA: nama, instansi/paroki asal, nomor telepon, alamat" |
| MRD v9.5 BR-22, baris 429 | "Setiap perubahan karakteristik ruangan dicatat LENGKAP (sebelum → sesudah), termasuk perubahan penamaan" |

**Kutipan**

> SCR-I07 | FR-16 tahap 5, FR-07 Tipe A | —

**Akibat**

Empat layar diberi tanda `—` pada kolom BR/NFR, yang dibaca sebagai "tidak ada Business Rule yang mengikat layar ini". Untuk keempatnya itu tidak benar:

| Layar | BR yang seharusnya tercatat | Isinya |
|---|---|---|
| SCR-I07 | BR-89 | Kedua hal yang diperiksa — dokumen fisik dan status tenggat — dan bahwa penyimpangan salah satunya menghasilkan temuan |
| SCR-I08 | BR-90, BR-22 | Auditor hanya mencatat; dan bahwa perubahan karakteristik dicatat lengkap sebelum → sesudah |
| SCR-I10 | BR-78 | Sesi ditutup manual, boleh digantung dan dilanjutkan hari lain |
| SCR-L11 | BR-148 | Keempat field yang wajib, yang justru sudah disalin apa adanya ke elemen SCR-L11 |

SCR-L11 yang paling jelas keliru: elemennya menulis "nama, instansi/paroki asal, nomor telepon, alamat — seluruhnya wajib", empat field yang berasal langsung dari BR-148, dan kolom penelusurannya tetap kosong.

Ringan karena tidak ada layar yang bentuknya berubah. Layak dicatat karena §10.1 adalah tabel yang dipakai untuk memeriksa apakah sebuah aturan sudah punya layar — dan sesi audit ini sendiri berkali-kali memakainya begitu. Baris yang kosong padahal aturannya ada membuat alat pemeriksa itu melaporkan lubang palsu dan menyembunyikan lubang nyata. U-26 dan U-27 lahir dari pemeriksaan semacam itu.

**Tambahan bukti — sesi 6, 15 September 2026, Grup N**

Baris §10.1 untuk SCR-N03 dan SCR-N04 memuat cacat yang sejenis, walaupun kolomnya tidak kosong. Ia menyebut FR-07, FR-05, FR-10, dan FR-21 pada kolom FR, serta NFR-10 pada kolom NFR — sementara dua dari lima kelompok notifikasi di SCR-N03 tidak punya rujukannya:

| Kelompok di SCR-N03 | Rujukan yang seharusnya ada | Ada di §10.1 |
|---|---|---|
| Penerapan ulang klasifikasi finansial | BR-172 butir (e) | Tidak — lihat U-65 |
| Usulan status vendor menunggu | FR-15 | Tidak — dan aturannya sendiri dipertanyakan di U-82 |
| Peminjaman lewat tenggat | BR-134, BR-158 | Hanya FR-10 yang disebut; kedua BR-nya tidak |

BR-158 yang paling terasa: ia satu-satunya aturan yang menyebut susunan penerima notifikasi, dan SCR-N04 adalah layar yang seharusnya memikulnya. Kolom BR/NFR baris itu tidak menyebutnya sama sekali.

Berbeda dari empat layar Grup I dan L di atas, di sini kolomnya tidak kosong melainkan **tidak lengkap** — yang membuat lubangnya lebih sulit terlihat, karena baris yang terisi sebagian terbaca seperti baris yang sudah selesai.

**Tambahan bukti — sesi 7, 16 September 2026**

Tujuh baris §10.1 berkolom em-dash yang belum diperiksa kini sudah diperiksa terhadap `extracted_requirement.txt`. Aturannya dicari dengan skrip yang membaca seluruh 181 blok BR.

| Baris §10.1 | Kolom aturan | Hasil |
|---|---|---|
| SCR-A04, SCR-A05 | — | **Dapat dibela.** Tidak ada aturan MRD tentang kata sandi maupun profil sendiri |
| SCR-E03 | — | **Keliru.** BR-58 (scan QR ruangan tidak otomatis memulai audit; tombol "Mulai Audit" wajib ditekan dengan sengaja, baris 755) mengikat tombol Mulai Audit di layar ini. BR-22 (setiap perubahan karakteristik ruangan dicatat lengkap sebelum dan sesudah, baris 429) mengikat tab Riwayat Perubahan |
| SCR-E07 | — | **Dapat dibela.** QR Ruangan hanya diatur FR-06 dan batasan K-05 |
| SCR-G02 | — | **Keliru.** BR-51 (pemeliharaan yang dikerjakan sendiri oleh petugas Paroki dicatat langsung tanpa PO, baris 653) adalah dasar layar ini |
| SCR-G13 | — | **Dapat dibela.** Justru itu masalahnya: tidak ada satu pun aturan tentang pembayaran PO (U-53) |
| SCR-L14 | — | **Keliru.** BR-62 (Paroki dan Stasi memakai set divisi lengkap yang sama, Kapel hanya dua divisi, baris 832) dan BR-140 (divisi pengelola tidak ikut berubah saat aset dipindahkan, baris 493) |

Satu baris yang **tidak** berkolom em-dash ikut keliru. SCR-D02 menyebut BR-167 tetapi tidak BR-58, padahal elemennya memuat tombol "Mulai Audit Ruangan Ini".

Rekap seluruh temuan ini: tujuh baris mengosongkan aturan yang ada (SCR-I07, I08, I10, L11 dari sesi 5, ditambah SCR-E03, G02, L14), dan satu baris kurang satu aturan (SCR-D02). Tiga baris em-dash sah.

**Yang perlu diputuskan pemilik proyek**

Tidak ada. Sesi 8 mengisi keempat baris, dan memeriksa ulang seluruh baris §10.1 yang berkolom `—` — di luar Grup I–L masih ada SCR-E03, SCR-E07, SCR-G02, SCR-G13, SCR-L14, dan SCR-A04/A05.

**Catatan Penutupan:** Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-70 — Form Pengguna dan Pengaturan Notifikasi tidak punya baris §9.2

**Tingkat:** Major · **Urgensi Fase:** Nanti · **Sesi:** 6 · **Status:** `Ditutup` · **Lintas-seksi:** §9.2 (sesi 7 selesai)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §9.1 | "Tujuh state wajib dipikirkan untuk setiap screen. Agar tidak diulang 114 kali, di bawah ini didefinisikan tujuh pola; Section 9.2 memetakan setiap screen ke pola dan menambahkan state khusus yang tidak tercakup pola" |
| Blueprint §9.2 | Tujuh puluh empat baris. Satu-satunya rujukan kolektif: `SCR-H01–H07` |
| `docs/design/UIB_COVERAGE.md` | Kolom §9.2 kosong pada `SCR-M02` dan `SCR-N04` |
| `docs/ROADMAP.md` §21 | Daftar syarat sebuah sub-pengembangan boleh disebut selesai; salah satunya "error/loading/empty state tersedia" |
| Blueprint §5, SCR-M02 | "Field nama, email, saklar aktif; catatan 'Akun baru belum memiliki akses ke tenant mana pun sampai diberi role'" |
| Blueprint §5, SCR-N04 | "Kolom konfigurasi penyedia (disediakan kosong, sistem tetap berjalan dengan Email); pengaturan CC email untuk Item Anak Tipe A" |

**Kutipan**

> Section 9.2 memetakan setiap screen ke pola dan menambahkan state khusus yang tidak tercakup pola

**Akibat**

Dua layar isian tidak punya baris di §9.2, jadi tidak punya pola dan tidak punya state khusus:

| Layar | Pola yang wajar | Yang hilang karenanya |
|---|---|---|
| SCR-M02 Form Pengguna | ST-P2 (pola layar isian) | Galat email sudah terpakai — dan email adalah kolom unik di basis data; keadaan saat saklar aktif dimatikan pada akun yang masih memegang role di tenant lain; apakah email akun yang pernah bertransaksi terkunci |
| SCR-N04 Pengaturan Notifikasi | ST-P2 (pola layar isian) | Keadaan saat kolom penyedia memang dibiarkan kosong — keadaan yang justru diwajibkan NFR-10 (aturan kesiapan integrasi notifikasi: modul tidak terikat penyedia tertentu, kolom konfigurasi disediakan kosong, sistem tetap berjalan dengan Email); galat alamat CC tidak sah; tanda bahwa pengaturan sudah tersimpan |

Keduanya diperiksa mesin terhadap salinan provenance: satu-satunya rujukan kolektif di §9.2 adalah tujuh layar Portal Vendor, dan itu tidak menutupi satu pun dari keduanya. Sel kosongnya nyata, bukan tertutup rujukan borongan.

Yang paling berat pada SCR-N04: keadaan "kolom penyedia kosong" bukan keadaan luar biasa yang jarang muncul, melainkan keadaan **bawaan** sistem menurut NFR-10. Layar yang keadaan bawaannya tidak punya spesifikasi berarti pembangunnya menebak sendiri apakah kolom kosong itu perlu diberi keterangan, peringatan, atau dibiarkan polos.

Layar ketiga dari kelompok yang sama — SCR-M05 Detail Pengguna — dipisahkan menjadi **U-71** karena jenisnya berbeda: ia layar riwayat yang isinya tidak boleh diubah, bukan layar isian. Pemecahan dua ini disetujui pemilik proyek 15 September 2026, mengikuti preseden U-38 dan U-39 di sesi 4 serta U-67 dan U-68 di sesi 5.

**Tambahan bukti — sesi 7, 16 September 2026**

Diperiksa ulang dari sisi §9 dan §10.3. Kedua sel tetap kosong. Pola ST-P2 (form) cocok untuk SCR-M02. Untuk SCR-N04, §10.3 NFR-10 sudah menyebut keadaan bawaannya ("Kolom konfigurasi penyedia disediakan kosong; sistem tetap berjalan dengan Email"), jadi baris §9.2 yang ditulis sesi 8 cukup menurunkan kalimat itu. Tidak ada pekerjaan pemeriksaan yang tersisa.

**Yang perlu diputuskan pemilik proyek**

Tidak ada. Sesi 8 menambahkan dua baris ke §9.2, memetakan pola dan state khususnya. Tabel di atas menyediakan usulan pemetaannya.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-5), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-71 — SCR-M05 Detail Pengguna, satu-satunya layar riwayat tanpa baris §9.2

**Tingkat:** Major · **Urgensi Fase:** Nanti · **Sesi:** 6 · **Status:** `Ditutup` · **Lintas-seksi:** §9.2 dan §9.3 (sesi 7 selesai)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §5, SCR-M05 | "Detail Pengguna — Melihat riwayat akses satu akun — Identitas; daftar role per tenant; riwayat pemberian & pencabutan role" |
| Blueprint §9.2 | SCR-M05 tidak punya baris sama sekali |
| Blueprint §9.1, ST-P4 Screen Detail | "Disabled/Locked: Tombol aksi yang terhalang penanda mengunci_transaksi ditampilkan nonaktif disertai alasannya, bukan disembunyikan — pengguna berwenang perlu tahu mengapa" |
| Blueprint §9.3, S-04 | "Screen append-only (SCR-C14, SCR-E06, SCR-F01, SCR-K02) tidak boleh memiliki tombol ubah maupun hapus dalam keadaan apa pun" |
| `docs/design/UIB_COVERAGE.md` | Kolom §9.2 kosong pada `SCR-M05` |
| Repositori | Tabel `user_tenant_role_events` hidup sejak checkpoint 2.2, hanya punya `created_at` tanpa `updated_at` — isinya tidak pernah diubah |

**Kutipan**

> Screen append-only (SCR-C14, SCR-E06, SCR-F01, SCR-K02) tidak boleh memiliki tombol ubah maupun hapus dalam keadaan apa pun

**Akibat**

SCR-M05 adalah satu-satunya layar di Grup M yang menampilkan riwayat, dan satu-satunya yang datanya berasal dari tabel yang isinya tidak pernah boleh diubah. Ia tidak punya baris §9.2, sehingga tidak ada satu kalimat pun yang menyatakan:

| Keadaan | Yang tidak dinyatakan |
|---|---|
| Kosong | Akun yang belum pernah diberi role sama sekali — keadaan yang pasti terjadi, karena SCR-M02 sendiri menegaskan "Akun baru belum memiliki akses ke tenant mana pun" |
| Terkunci | Apakah baris riwayatnya benar-benar tanpa tombol ubah dan hapus. ST-P4 justru sebaliknya: pola itu menyuruh tombol terkunci **ditampilkan nonaktif disertai alasan** |
| Galat | Akun yang dicari tidak ada; akun yang sudah dinonaktifkan |
| Peringatan | Akun yang seluruh role-nya sudah dicabut tetapi akunnya masih aktif |

Beratnya bukan karena baris §9.2 itu hilang — tiga belas layar lain juga (U-67). Beratnya karena **ST-P4 dan S-04 memberi jawaban yang berlawanan** untuk layar ini, dan tidak ada baris yang memilih salah satunya. ST-P4 adalah pola yang paling wajar bagi layar bernama "Detail", dan ST-P4 menyuruh menampilkan tombol terkunci beserta alasannya. S-04 menyuruh layar riwayat tidak punya tombol itu sama sekali. Pembangun layar harus memilih tanpa dasar — persis yang dilarang ROADMAP §22.

Sisi keanggotaan SCR-M05 dalam daftar S-04 dicatat tersendiri sebagai **U-73**; yang di sini hanya ketiadaan barisnya di §9.2.

**Tambahan bukti — sesi 7, 16 September 2026**

§9.1 dan §9.3 diadu seluruhnya. Pertentangannya hanya terjadi **bila** layar riwayat dipetakan ke ST-P4. Dua layar hanya-tambah yang punya baris, SCR-C14 dan SCR-K02, dipetakan ke ST-P1, bukan ST-P4, lalu menambahkan "Disabled mutlak". Preseden Blueprint sendiri memberi jalan: SCR-M05 dipetakan dengan cara yang sama.

Satu hal membuat SCR-M05 berbeda dari keduanya. Namanya "Detail Pengguna", dan elemennya memuat identitas serta daftar role per tenant, bukan hanya riwayat (U-72). Tombol cabut role berada di SCR-M04. Jadi pilihan sesi 8 adalah: SCR-M05 murni layar riwayat dengan "Disabled mutlak", atau layar detail yang bagian riwayatnya saja hanya-tambah.

**Yang perlu diputuskan pemilik proyek**

Tidak ada di temuan ini. Sesi 8 menambahkan satu baris §9.2 untuk SCR-M05, dan bunyinya mengikuti apa pun yang diputuskan pada U-73.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-44), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-72 — ADR-0003 dan skema database menyebut layar riwayat hak akses yang tidak ada di Blueprint

**Tingkat:** Major · **Urgensi Fase:** Nanti · **Sesi:** 6 · **Status:** `Ditutup` · **Lintas-seksi:** §5 Grup M · §6 UF-14 (sesi 7 selesai)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| `docs/adr/0003-laravel-native-tenant-rbac.md` | Accepted. "`user_tenant_role_events` append-only (event: granted / revoked / reactivated / role_changed). Re-grant terhadap user yang pernah dicabut aksesnya me-reaktivasi baris current-state, bukan menimpanya — kalau ditimpa, riwayat yang dibutuhkan **SCR-M04 (Log Perubahan Hak Akses)** hilang" |
| `docs/architecture/database-schema.md` §6.7 | "Tanpa tabel ini, pemberian ulang role akan mengaktifkan kembali baris `user_tenant_roles` yang sama dan riwayat lama hilang — padahal **SCR-M04** membutuhkannya (ADR-0003)" |
| `database/migrations/2026_09_09_010006_create_user_tenant_role_events_table.php` | Komentar yang sama, menyebut **SCR-M04** |
| `app/Models/UserTenantRoleEvent.php` | Komentar yang sama, menyebut **SCR-M04** |
| Blueprint §5, SCR-M04 | "Pencabutan Akses — Mencabut role / menonaktifkan akun — Tombol Cabut Role per baris dengan konfirmasi …; tombol Nonaktifkan Akun dengan konfirmasi …". Tidak ada riwayat |
| Blueprint §5, SCR-M05 | "Detail Pengguna — Melihat riwayat akses satu akun — Identitas; daftar role per tenant; riwayat pemberian & pencabutan role" |
| Blueprint §6, UF-14 | "SCR-M01 → SCR-M02 buat akun … → SCR-M03 tambah baris pengguna–tenant–role … Pencabutan: SCR-M04 → cabut satu role … atau nonaktifkan akun". SCR-M05 tidak disebut |
| Blueprint §2, P-01 Admin | Delapan tugas utama beserta screen masuknya; tidak satu pun SCR-M05 |
| Blueprint §3 | Simpul 12 "PENGGUNA & AKSES ← Admin", tanpa anak simpul |

**Kutipan**

> kalau ditimpa, riwayat yang dibutuhkan SCR-M04 (Log Perubahan Hak Akses) hilang

**Akibat**

Empat berkas di repositori — satu di antaranya ADR berstatus Accepted — menunjuk **SCR-M04** sebagai layar pemegang riwayat hak akses, dan menyebutnya dengan nama **"Log Perubahan Hak Akses"**. Nama itu tidak ada di Blueprint mana pun. Blueprint memberi SCR-M04 nama "Pencabutan Akses" dengan isi dua tombol, dan menaruh riwayatnya di SCR-M05 "Detail Pengguna".

Ini bukan sekadar salah tunjuk nomor. Kedua bacaan menghasilkan layar yang berbeda:

| Bacaan | Bentuk layarnya |
|---|---|
| ADR-0003 dan skema database | Satu layar log berisi peristiwa lintas pengguna — "Log Perubahan Hak Akses" berbunyi seperti daftar peristiwa, bukan detail satu akun |
| Blueprint §5 | Riwayat melekat pada satu akun, dibuka dari detail akun itu — tidak ada tempat melihat seluruh peristiwa sekaligus |

Keduanya sah; yang tidak ada adalah dasar untuk memilih. Urutan sumber kebenaran di `docs/INDEX.md` menaruh ADR Accepted di atas UI Blueprint, jadi dibaca harfiah ADR-0003 yang menang — dan konsekuensinya Blueprint kehilangan satu layar sekaligus memperoleh satu layar baru bernama lain. Itu perubahan yang terlalu besar untuk diputuskan diam-diam.

Keadaan SCR-M05 memperberatnya: layar itu **tidak punya jalan masuk di mana pun**. Tidak disebut di daftar tugas Admin (§2), tidak punya simpul di pohon navigasi (§3), dan alur UF-14 "Membuat Pengguna & Memberi Akses" (§6) melompatinya sama sekali — alur itu berhenti di SCR-M04. SCR-M05 hanya hidup di daftar layar §5 dan di rujukan borongan `SCR-M01–M05` pada §7, §8, dan §10.1. Tidak ada satu baris pun yang menyatakan dari mana pengguna sampai ke sana.

Pertentangan ini dilaporkan, bukan diselesaikan sepihak — ADR-0003 berstatus Accepted dan tidak dibuka ulang oleh sesi audit (ROADMAP §22).

**Tambahan bukti — sesi 7, 16 September 2026**

| Tempat | Yang tertulis |
|---|---|
| MRD v9.5 FR-21, tabel Alur Pembuatan Pengguna dan tabel Pencabutan di `.docx` | Lima tahap dan tiga tindakan. Tidak ada langkah melihat riwayat |

UF-14 setia pada MRD, karena alur resminya pun tidak memuat langkah melihat riwayat. Jadi ketiadaan SCR-M05 di UF-14 bukan penyimpangan alur, melainkan akibat dari layar yang memang tidak punya pintu.

Hitungan dari sisi §6 dengan skrip: SCR-M05 tidak disebut di satu pun dari empat belas alur. Pertentangan nomor layar dengan ADR-0003 tetap.

**Yang perlu diputuskan pemilik proyek**

Tiga hal, dan ketiganya menentukan bentuk layar:

1. Layar mana yang memegang riwayat hak akses — SCR-M04 seperti ditulis ADR-0003, atau SCR-M05 seperti ditulis Blueprint.
2. Apakah namanya "Log Perubahan Hak Akses" (daftar peristiwa lintas pengguna) atau "Detail Pengguna" (riwayat satu akun), atau keduanya ada sebagai dua layar terpisah.
3. Dari mana layar itu dicapai: baris pada SCR-M01 yang dapat diklik, tombol pada SCR-M04, atau simpul tersendiri di bawah simpul 12 pohon navigasi.

Bila jawabannya mengubah rujukan di ADR-0003, perubahannya **bukan** pekerjaan sesi audit: ADR Accepted diubah lewat klarifikasi bertanggal seperti yang sudah dilakukan pada ADR-0008, bukan lewat penulisan ulang Blueprint.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-43), lihat §8 · Sisi dokumen di luar Blueprint selesai 16 September 2026: `docs/adr/0003-laravel-native-tenant-rbac.md` § Klarifikasi 16 September 2026; `docs/architecture/database-schema.md` §6.7. Tetap terbuka sampai Blueprint ditulis ulang sesi 8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-73 — Layar riwayat hak akses tidak masuk daftar layar hanya-tambah, dan hanya memuat separuh peristiwanya

**Tingkat:** Major · **Urgensi Fase:** Nanti · **Sesi:** 6 · **Status:** `Ditutup` · **Lintas-seksi:** §9.3 (sesi 7 selesai)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §9.3, S-04 | "Screen append-only (SCR-C14, SCR-E06, SCR-F01, SCR-K02) tidak boleh memiliki tombol ubah maupun hapus dalam keadaan apa pun" — dasarnya BR-20, BR-102, NFR-13 |
| Blueprint §5, SCR-M05 | "riwayat pemberian & pencabutan role" — dua jenis peristiwa |
| MRD v9.5 BR-181, baris 847 | "Tabel data induk pada Central DB WAJIB mengikuti pola riwayat append-only yang sama dengan tabel tenant (BR-18 s/d BR-22, NFR-08), agar penulisan yang keliru dari tenant mana pun dapat ditelusuri dan dikembalikan" |
| `docs/architecture/overview.md` § Data Ownership | `users`, `roles`, `permissions`, `role_permissions`, `user_tenant_roles` seluruhnya tabel bersama tanpa `tenant_id` |
| `database/migrations/2026_09_09_010006_…` | Kolom `event` bertipe daftar tertutup berisi **empat** nilai: `granted`, `revoked`, `reactivated`, `role_changed`. Tabel hanya punya `created_at`, tanpa `updated_at` |
| `docs/adr/0003-laravel-native-tenant-rbac.md` | "`user_tenant_role_events` append-only (event: granted / revoked / reactivated / role_changed)" |
| `app/Support/Authorization/TenantRoleAssignment.php` | Satu-satunya penulis tabel itu; punya `grant`, `revoke`, dan `changeRole` |

**Kutipan**

> Tabel data induk pada Central DB WAJIB mengikuti pola riwayat append-only yang sama dengan tabel tenant

**Akibat**

Dua lubang yang saling menguatkan.

**Pertama, daftar S-04 tidak menyebut layar ini.** Aturan S-04 mendaftar empat layar yang isinya hanya boleh bertambah dan karena itu dilarang punya tombol ubah maupun hapus: riwayat status aset (SCR-C14), riwayat karakteristik ruangan (SCR-E06), buku pemindahan (SCR-F01), dan riwayat penyusutan (SCR-K02). Riwayat hak akses memenuhi syarat yang sama persis — BR-181 (aturan bahwa tabel data induk bersama wajib memakai pola riwayat hanya-tambah, supaya penulisan keliru dari tenant mana pun dapat ditelusuri dan dikembalikan) mewajibkannya, dan tabelnya di repositori memang sudah dibangun begitu sejak checkpoint 2.2. Layarnya tidak ada di daftar.

Bentuknya sama persis dengan **U-27**, yang menemukan riwayat status komponen fisik wajib hanya-tambah tetapi tidak punya layar, tab, maupun baris S-04. Bedanya di sini layarnya ada — yang tidak ada hanya pernyataannya.

**Kedua, dua dari empat peristiwa tidak punya wujud di layar mana pun.** Tabelnya mencatat empat jenis peristiwa; §5 hanya menyebut dua:

| Peristiwa di basis data | Arti | Di Blueprint |
|---|---|---|
| `granted` | Role diberikan | Ada — "riwayat pemberian" |
| `revoked` | Role dicabut | Ada — "riwayat pencabutan" |
| `reactivated` | Role diberikan lagi kepada pengguna yang pernah dicabut; baris keadaan-kini diaktifkan kembali, bukan dibuat baru | **Tidak ada** |
| `role_changed` | Role seseorang di satu tenant diganti dengan role lain | **Tidak ada** |

Peristiwa `reactivated` bukan kehalusan teknis. ADR-0003 menyatakan pemberian ulang **mengaktifkan kembali** baris lama alih-alih membuat baris baru, justru supaya riwayatnya tidak hilang. Layar yang hanya mengenal "pemberian" dan "pencabutan" akan menampilkan pemberian ulang itu sebagai pemberian biasa, sehingga pembaca riwayat tidak dapat membedakan akun yang baru pertama kali diberi akses dari akun yang aksesnya pernah dicabut lalu dikembalikan. Itu justru pertanyaan yang paling sering diajukan orang kepada sebuah log hak akses.

Peristiwa `role_changed` menyentuh lubang yang lebih besar dan dicatat tersendiri di **U-74**: tidak ada satu layar pun untuk mengganti role.

**Tambahan bukti — sesi 7, 16 September 2026**

| Tempat | Yang tertulis |
|---|---|
| MRD v9.5 Section 7.3, tabel di `.docx` | Dua puluh tabel riwayat dan transaksi berlabel append-only |
| Blueprint §9.3, S-04 | Empat layar |

Sebagian isi daftar MRD, dipasangkan dengan layarnya:

| Tabel MRD 7.3 | Layar | Di S-04? |
|---|---|---|
| `asset_status_history` | SCR-C14 | Ya |
| `location_characteristic_histories` | SCR-E06 | Ya |
| `asset_transfers` | SCR-F01 | Ya |
| `asset_depreciations` | SCR-K02 | Ya |
| `asset_child_item_histories` | Tidak ada layar (U-27) | Tidak |
| `asset_maintenances` | Tab Riwayat Pemeliharaan SCR-C03 | Tidak |
| `import_batches` | Tidak ada layar riwayat impor | Tidak |
| `user_tenant_role_events` (tidak di 7.3; ADR-0003 dan repositori) | SCR-M05 | Tidak |

Daftar 7.3 tidak seragam. Beberapa tabelnya memuat status yang memang berubah, misalnya `audit_findings`, `purchase_orders`, dan `follow_up_items`. Jadi S-04 tidak cukup diperluas menjadi "seluruh tabel 7.3". Sesi 8 perlu kriteria layar mana yang termasuk hanya-tambah, dan kriteria itu belum ditulis di dokumen mana pun.

**Yang perlu diputuskan pemilik proyek**

Dua hal:

1. Apakah layar riwayat hak akses masuk daftar S-04 — dan bila ya, apakah kalimat S-04 diperluas dari "append-only" versi tabel tenant menjadi mencakup tabel bersama, dengan BR-181 ditambahkan sebagai dasarnya di samping BR-20, BR-102, dan NFR-13.
2. Apakah keempat jenis peristiwa ditampilkan apa adanya, atau `reactivated` dan `role_changed` diterjemahkan menjadi bentuk lain bagi pembaca — misalnya "diberikan kembali" dan "diganti dari X menjadi Y".

Penulisannya sesi 8. Yang mana layar pemegangnya menunggu U-72.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-44), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-74 — "Baris ganda" pada layar Pemberian Role bertentangan dengan satu-role-per-tenant, dan tidak ada layar untuk mengganti role

**Tingkat:** Major · **Urgensi Fase:** Nanti · **Sesi:** 6 · **Status:** `Ditutup` · **Lintas-seksi:** §9.2 (sesi 7 selesai)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §9.2, SCR-M03 | "ST-P2 — Error: baris pengguna–tenant–role ganda. Warning tetap: tidak ada pewarisan akses antar tenant" |
| Blueprint §5, SCR-M03 | "Tabel baris pemberian: pengguna–tenant–role; tombol Tambah Baris; penegasan 'Satu baris untuk satu pasangan pengguna–tenant–role. Tidak ada pewarisan antar tenant'; pilihan role terbatas pada tujuh role sistem" |
| `docs/adr/0002-one-role-per-tenant.md` | Accepted, revisi 2. "**Satu user hanya boleh punya satu role per tenant**: `UNIQUE(user_id, tenant_id)` pada tabel `user_tenant_roles`. Seluruh ability pengguna untuk tenant tersebut diturunkan dari role tunggal itu — tidak ada union dari beberapa role" |
| `docs/architecture/database-schema.md` §6.6 | "Constraint `UNIQUE(user_id, tenant_id)` adalah wujud ADR-0002 di database" |
| MRD v9.5 FR-21, baris 2301, tahap 2 | "Satu baris per pasangan pengguna–tenant–role. Pengguna yang perlu bekerja di tiga tenant menerima tiga baris terpisah" |
| MRD v9.5 FR-21, Pencabutan | "Cabut satu role — Akses pengguna ke tenant tersebut hilang" |
| `database/migrations/2026_09_09_010006_…` | Peristiwa `role_changed` ada di daftar tertutup kolom `event` |
| `app/Support/Authorization/TenantRoleAssignment.php` | Menyediakan `changeRole` |
| Blueprint §5 dan §6 | Tidak ada satu pun elemen atau langkah alur bernama ubah role, ganti role, atau sejenisnya |

**Kutipan**

> Error: baris pengguna–tenant–role ganda

**Akibat**

**Pertama, kalimat galatnya terlalu longgar.** Dibaca harfiah, yang dilarang hanya baris yang ketiga unsurnya sama persis — pengguna yang sama, tenant yang sama, role yang sama. Baris kedua dengan role berbeda untuk pengguna dan tenant yang sama tidak termasuk "ganda", jadi menurut Blueprint ia sah. ADR-0002 dan batasan keunikan di basis data melarangnya mentah-mentah.

Kalimat penegas di §5 mengulang kelonggaran yang sama: "Satu baris untuk satu pasangan pengguna–tenant–role" — "pasangan" di situ adalah tiga serangkai, bukan pasangan pengguna–tenant. Rumusan MRD FR-21 tahap 2 memang berbunyi begitu juga, dan ADR-0002 sendiri mencatat bahwa kalimat itulah yang membuat kardinalitasnya perlu diputuskan eksplisit. Blueprint menyalin rumusan yang ambigu tanpa menyalin keputusannya.

Akibat praktisnya bukan kosmetik. ADR-0002 mencatat harga yang sudah diverifikasi dan diterima: orang yang perlu mencatat aset sekaligus mengaudit di tenant yang sama **wajib punya dua akun terpisah**. Layar yang galatnya dibaca harfiah akan menerima baris kedua, lalu basis data menolaknya dengan galat batasan keunikan — galat teknis, bukan galat yang menjelaskan bahwa yang dibutuhkan adalah akun kedua.

**Kedua, tidak ada layar untuk mengganti role.** Di bawah satu-role-per-tenant, mengganti role adalah tindakan yang paling sering dibutuhkan setelah pemberian pertama — petugas naik jabatan, tugas berpindah. Blueprint menyediakan Tambah Baris (SCR-M03) dan Cabut Role (SCR-M04), tidak ada Ubah Role di mana pun. Sementara itu repositori sudah mengenal penggantian role sebagai peristiwa tersendiri dan menyediakan mekanismenya sejak checkpoint 2.5.

Tanpa layar itu, penggantian role dikerjakan sebagai cabut lalu beri lagi. Tiga akibat yang tidak dinyatakan dokumen mana pun: pengguna kehilangan akses seluruhnya di antara kedua langkah; riwayatnya mencatat pencabutan lalu pengaktifan kembali, bukan penggantian; dan bila langkah kedua gagal, akun tertinggal tanpa role tanpa ada yang tahu.

**Ketiga, peringatan tetapnya menjawab pertanyaan yang tidak ditanya.** Peringatan tetap pada SCR-M03 berbunyi "tidak ada pewarisan akses antar tenant" — benar, dan sesuai BR-167. Tetapi kesalahan yang paling mungkin dilakukan Admin pada layar ini bukan mengira akses menurun antar tenant, melainkan mengira satu orang boleh memegang dua role di satu tenant. Peringatan untuk itu tidak ada.

**Tambahan bukti — sesi 7, 16 September 2026**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §6 UF-14, baris 600 | "SCR-M03 tambah baris pengguna–tenant–role (**satu baris per tenant**)" |
| MRD v9.5 FR-21, tabel Alur Pembuatan tahap 2 | "Satu baris per **pasangan pengguna–tenant–role**" |

UF-14 menulis "satu baris per tenant", yaitu bacaan ADR-0002. MRD menulis "per pasangan pengguna–tenant–role", rumusan yang masih membiarkan dua role dalam satu tenant. Jadi §6 memihak ADR-0002, dan baris §9.2 SCR-M03 menyendiri. UF-14 juga tidak punya cabang untuk mengganti role. Perbaikan rumusan MRD tetap di PRD-10 lebih dulu.

**Yang perlu diputuskan pemilik proyek**

Tiga hal:

1. Rumusan galat yang benar pada SCR-M03: melarang baris kedua untuk pasangan pengguna–tenant yang sama, apa pun role-nya — dan bunyi pesannya, yang sebaiknya menyebut jalan keluar "buat akun terpisah" sesuai harga yang sudah diterima di ADR-0002.
2. Apakah penggantian role memperoleh layar atau tindakan sendiri, atau dinyatakan tegas sebagai cabut-lalu-beri-lagi. Bila yang kedua, peristiwa `role_changed` di basis data kehilangan penulisnya dan itu perlu dinyatakan.
3. Apakah peringatan tetap SCR-M03 ditambah satu kalimat tentang satu-role-per-tenant.

Perbaikan rumusan MRD FR-21 tahap 2 **bukan** pekerjaan Blueprint: bila kalimat "satu baris per pasangan pengguna–tenant–role" perlu dipertegas, tempatnya `docs/prd/10-multi-tenant-user-akses.md` lebih dulu.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-45), lihat §8 · Sisi dokumen di luar Blueprint selesai 16 September 2026: `docs/prd/10-multi-tenant-user-akses.md` § Pencabutan (Ganti role dan galat role ganda). Tetap terbuka sampai Blueprint ditulis ulang sesi 8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-75 — Daftar Pengguna dan Detail Pengguna menampilkan gabungan lintas tenant

**Tingkat:** Major · **Urgensi Fase:** Nanti · **Sesi:** 6 · **Status:** `Ditutup` · **Lintas-seksi:** §0 K-01 · §4.3 N-03 · §7 (sesi 7 selesai)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §5, SCR-M01 | "Tabel: nama, email, aktif/nonaktif, **jumlah tenant yang diberi role, daftar ringkas role**; filter aktif; pencarian; tombol Tambah Pengguna; tidak ada tombol Hapus" |
| Blueprint §5, SCR-M05 | "Identitas; **daftar role per tenant**; riwayat pemberian & pencabutan role" |
| Blueprint §5, SCR-M03 | "Tabel baris pemberian: pengguna–tenant–role" — baris untuk seluruh tenant, bukan tenant aktif saja |
| Blueprint §0, K-01 | "Satu sesi hanya memiliki SATU tenant aktif. Tidak ada tampilan gabungan lintas tenant" |
| Blueprint §0, K-02 | "Tidak ada dashboard agregat lintas tenant" |
| Blueprint §4.3, N-03 | "Tidak ada satu pun elemen navigasi yang menampilkan angka gabungan lintas tenant" |
| Blueprint §7, kalimat pembuka | "Seluruh baris berlaku dalam lingkup satu tenant aktif. Tidak ada wewenang yang menembus batas tenant secara otomatis" |
| MRD v9.5 BR-167, baris 838 | "Satu sesi pengguna memiliki SATU tenant aktif; seluruh query di-scope ke tenant aktif tersebut … Konsekuensi: tidak tersedia dashboard maupun laporan agregat lintas tenant dalam satu tampilan" |
| `docs/architecture/overview.md` § Data Ownership | "`tenants, users, roles, permissions, role_permissions, user_tenant_roles` — Satu akun lintas tenant (Romo memegang role di 3 tenant)". Kelimanya tabel bersama tanpa `tenant_id` |

**Kutipan**

> Tabel: nama, email, aktif/nonaktif, jumlah tenant yang diberi role, daftar ringkas role

**Akibat**

Tiga dari lima layar Grup M menampilkan data yang jangkauannya menembus tenant aktif:

| Layar | Yang ditampilkan lintas tenant |
|---|---|
| SCR-M01 Daftar Pengguna | "jumlah tenant yang diberi role" — sebuah angka gabungan lintas tenant, persis bentuk yang dilarang N-03. "daftar ringkas role" — role di tenant mana saja |
| SCR-M03 Pemberian Role per Tenant | Seluruh baris pengguna–tenant–role; kolom tenant tidak ada artinya bila daftarnya disaring ke tenant aktif |
| SCR-M05 Detail Pengguna | "daftar role per tenant" — dinyatakan sendiri sebagai tampilan per tenant dalam satu layar |

Empat aturan melarang bentuk itu: batasan K-01 dan K-02 di Blueprint sendiri, aturan navigasi N-03, dan BR-167 di MRD. §7 bahkan menyatakan dengan kalimatnya sendiri bahwa seluruh barisnya berlaku dalam lingkup satu tenant aktif — sementara baris `SCR-M01–M05` ada di tabel itu.

Ini bukan berarti layarnya salah. Pengelolaan pengguna memang **tidak bisa** bekerja di dalam satu tenant: kelima tabelnya tabel bersama tanpa kolom penanda tenant, justru supaya satu akun dapat memegang role di tiga tenant — alasan yang ditulis apa adanya di § Data Ownership. Admin yang hendak memberi role tidak mungkin memilih tenant tujuan kalau daftar tenantnya disaring ke tenant aktif.

Yang hilang adalah **pernyataannya**. Blueprint tidak menyatakan di mana pun bahwa Grup M adalah pengecualian terhadap K-01, dan tidak menyatakan sampai mana pengecualian itu berlaku. Akibatnya dua pertanyaan tidak punya jawaban:

1. Apakah Admin tenant Kapel JP melihat seluruh pengguna sistem, atau hanya pengguna yang punya baris role di tenant JP.
2. Apakah Admin tenant JP dapat memberikan role di tenant Paroki SY lewat SCR-M03.

Pertanyaan kedua berbahaya. Bila jawabannya ya, Admin tenant mana pun dapat memberi dirinya sendiri role Admin di tenant lain — dan seluruh pemisahan tenant runtuh dari satu layar. Tidak ada satu kalimat pun di Blueprint, MRD, maupun PRD yang menjawabnya. Pembatasan sejenis memang sudah ada preseden tertulisnya untuk master lain: BR-152 membatasi pengelolaan Master Mitra pada Admin tenant Paroki SY saja, dan catatan AC-05 menyatakan sisi layarnya. Untuk Grup M tidak ada yang setara.

Bentuknya sama dengan **U-63**, yang menemukan layar master Grup L tidak menyatakan mana yang seragam lintas tenant. Keputusan D-12 sudah membuka pengecualian tertulis pada K-01 untuk angka pemakaian di layar master; Grup M memerlukan pengecualian yang sejenis tetapi lebih luas, karena yang lintas tenant di sini bukan sekadar angka melainkan seluruh isi layarnya.

**Tambahan bukti — sesi 7, 16 September 2026**

| Tempat | Yang tertulis |
|---|---|
| MRD v9.5 Section 8, catatan penutup "(Ditambahkan v9.3)" | "Seluruh kewenangan pada matriks di atas berlaku DALAM LINGKUP SATU TENANT AKTIF … Tidak ada kewenangan yang menembus batas tenant secara otomatis" |
| Blueprint §7, kalimat pembuka, baris 607 | "Seluruh baris berlaku dalam lingkup satu tenant aktif. Tidak ada wewenang yang menembus batas tenant secara otomatis" |

Kalimat pembuka §7 disalin hampir kata demi kata dari catatan MRD. Jadi pertentangan dengan baris Grup M **berasal dari MRD sendiri**: matriks MRD memuat "Kelola user & role", yang menulis ke tabel bersama, di bawah catatan yang menyatakan semua barisnya bertenant. Ini menguatkan bahwa perbaikannya di PRD-10 lebih dulu, bukan di Blueprint.

**Yang perlu diputuskan pemilik proyek**

Tiga hal:

1. Rumusan pengecualian K-01 untuk Grup M — cukup kualifikasi di Blueprint seperti yang sedang ditimbang untuk U-63, atau turun ke `docs/prd/10-multi-tenant-user-akses.md` lebih dulu.
2. Apakah daftar pengguna di SCR-M01 memuat seluruh pengguna sistem atau hanya yang punya baris role di tenant aktif.
3. Apakah Admin satu tenant dapat memberikan role di tenant lain — dan bila tidak, di mana pembatasan itu ditulis, mengingat BR-152 sudah menjadi preseden untuk master lain.

Pertanyaan ketiga menyentuh aturan akses, bukan bentuk layar. Bila jawabannya membatasi, tempatnya PRD-10 lebih dulu, lalu ADR baru — bukan Blueprint.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-46), lihat §8 · Sisi dokumen di luar Blueprint selesai 16 September 2026: `docs/prd/10-multi-tenant-user-akses.md` § Jangkauan Admin; `docs/adr/0003-laravel-native-tenant-rbac.md` § Klarifikasi 16 September 2026. Tetap terbuka sampai Blueprint ditulis ulang sesi 8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-76 — Grup M tidak menyatakan kewenangan menulis, jejak penulisan, maupun pola riwayat tabel bersama

**Tingkat:** Major · **Urgensi Fase:** Nanti · **Sesi:** 6 · **Status:** `Ditutup` · **Lintas-seksi:** §10.1 (sesi 7 selesai)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| MRD v9.5 BR-179, baris 841 | "Kewenangan MENULIS ke setiap tabel Central DB wajib ditetapkan eksplisit per tabel, tidak boleh diandaikan dari kewenangan membaca … Tabel Central tanpa daftar kewenangan tulis yang tertulis diperlakukan sebagai tidak dapat ditulis" |
| MRD v9.5 BR-180, baris 844 | "Seluruh penulisan ke Central DB dari konteks tenant WAJIB melalui satu gerbang tunggal, dan setiap penulisan WAJIB mencatat tenant asal serta pelakunya. Tidak ada jalur tulis samping" |
| MRD v9.5 BR-181, baris 847 | "Tabel data induk pada Central DB WAJIB mengikuti pola riwayat append-only yang sama dengan tabel tenant" |
| MRD v9.5 DD-52, baris 2714 | "Mencatat tenant asal dan pelaku setiap penulisan ke Central DB (BR-180, DD-52)" |
| `docs/architecture/overview.md` § Data Ownership | "Jejak Penulisan tabel bersama — Tenant asal & pelaku tiap tulis (BR-180, DD-52) — ditegakkan lewat Ability/Gate (ADR-0003), bukan lagi gerbang aplikasi lintas-DB" |
| Blueprint §10.1 | "SCR-M01–M05 — FR-21 Alur Pembuatan, Pencabutan, Batasan — BR-08, BR-18, BR-167". BR-179, BR-180, dan BR-181 tidak disebut |
| Blueprint §5, Grup M | Tidak ada satu elemen pun yang menyebut pelaku, tenant asal, atau jejak penulisan |
| `database/migrations/2026_09_09_010006_…` | Tabel riwayatnya punya kolom `actor_id` (pelaku) dan `tenant_id` (lingkup), tetapi **tidak** punya kolom tenant asal penulisan |

**Kutipan**

> Tabel Central tanpa daftar kewenangan tulis yang tertulis diperlakukan sebagai tidak dapat ditulis

**Akibat**

Tiga aturan v9.5 mengikat setiap tabel yang dipakai bersama seluruh tenant. Kelima tabel Grup M adalah tabel semacam itu, dan SCR-M02, SCR-M03, serta SCR-M04 adalah penulis utamanya. Tidak satu pun dari ketiga aturan itu punya wujud di Grup M:

| Aturan | Isi ringkasnya | Wujudnya di Grup M |
|---|---|---|
| BR-179 | Kewenangan menulis tiap tabel bersama wajib ditulis eksplisit per tabel; yang tidak punya daftar dianggap tidak dapat ditulis | Tidak ada. §7 hanya menyatakan layarnya dirender bagi Admin — itu kewenangan membaca layar, bukan daftar kewenangan menulis per tabel, dan BR-179 melarang yang kedua diandaikan dari yang pertama |
| BR-180 | Tiap penulisan lewat satu pintu, wajib mencatat tenant asal dan pelakunya | Tidak ada. Tidak ada elemen yang menampilkan pelaku maupun tenant asal pada layar mana pun di Grup M |
| BR-181 | Tabel data induk bersama wajib memakai pola riwayat hanya-tambah | Tidak ada — dicatat tersendiri di U-73 dari sisi aturan state |

Dibaca harfiah, BR-179 membuat keadaan sekarang berbahaya: tanpa daftar kewenangan tulis yang tertulis untuk `users`, `roles`, dan `user_tenant_roles`, ketiganya **diperlakukan sebagai tidak dapat ditulis** — padahal seluruh Grup M pekerjaannya menulis ke sana.

Sisi repositorinya setengah jalan. Tabel riwayat hak akses sudah mencatat pelaku lewat kolom `actor_id`, jadi separuh BR-180 terpenuhi di lapisan data. Yang tidak ada: kolom tenant asal penulisan, dan tempat menampilkan keduanya di layar.

Ringan pada bentuk layar SCR-M02 dan SCR-M04 — keduanya cukup ditambah keterangan. Berat pada SCR-M05, karena jejak pelaku dan tenant asal itulah justru isi sebuah log hak akses.

**Tambahan bukti — sesi 7, 16 September 2026**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §10.2, FR-21 | "SCR-M01–M05, SCR-A02, A03, SCR-K04 — **Penuh**" |

Klaim "Penuh" berdiri di atas baris §10.1 yang melewatkan tiga aturan v9.5. Selain itu, §10.1 menelusuri FR-21 juga ke SCR-A01, A04–A07, N03, dan N04, dan tidak satu pun ada di daftar §10.2. Selisih itu masuk tabel **U-88**. Sisi §10.2 terbukti.

**Yang perlu diputuskan pemilik proyek**

Dua hal, dan yang pertama bukan pekerjaan Blueprint:

1. Daftar kewenangan menulis per tabel bersama untuk `users`, `roles`, `permissions`, `role_permissions`, dan `user_tenant_roles`, sesuai tuntutan BR-179. Tempatnya `docs/prd/10-multi-tenant-user-akses.md` atau `docs/architecture/overview.md`, bukan Blueprint. Ia juga menjawab pertanyaan ketiga pada U-75.
2. Apakah pelaku dan waktu ditampilkan pada layar riwayat hak akses — dan apakah tenant asal penulisan ikut ditampilkan, mengingat kolomnya belum ada di basis data sehingga jawaban "ya" menyentuh skema.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-46), lihat §8 · Sisi dokumen di luar Blueprint selesai 16 September 2026: `docs/prd/10-multi-tenant-user-akses.md` § Batasan (penulis tabel bersama); `docs/architecture/overview.md` § Data Ownership. Tetap terbuka sampai Blueprint ditulis ulang sesi 8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-77 — Pengguna tidak mengikuti pola master data dua lapis, tetapi §10.1 tetap menelusurinya ke aturan itu

**Tingkat:** Minor · **Urgensi Fase:** Nanti · **Sesi:** 6 · **Status:** `Ditutup` · **Lintas-seksi:** §10.1 (sesi 7 selesai)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| MRD v9.5 BR-08, baris 297 | "Master data TIDAK PERNAH dihapus permanen. Dua mekanisme: `is_active=false` (nonaktif sementara) dan `deleted_at` (dibuang, namun data lama tetap terbaca)" |
| MRD v9.5 DD-05, baris 2573 | "Seluruh master data punya `is_active` **dan** `deleted_at`" |
| MRD v9.5 FR-21, baris 2301, Pencabutan | "Hapus pengguna — TIDAK tersedia. Pengguna yang pernah melakukan transaksi atau menandatangani dokumen wajib tetap terbaca namanya" |
| Blueprint §10.1 | "SCR-M01–M05 — FR-21 Alur Pembuatan, Pencabutan, Batasan — **BR-08**, BR-18, BR-167" |
| Blueprint §5, SCR-M01 | "tidak ada tombol Hapus" |
| Blueprint §9.2, SCR-M01 | "Disabled mutlak: tidak ada tombol Hapus Pengguna" |
| Blueprint §5, SCR-M02 | "Field nama, email, saklar aktif" — hanya lapis pertama |
| `docs/architecture/database-schema.md` §6.2 | Kolom `deleted_at` ada pada tabel `users`, dengan keterangan "Hapus pengguna **tidak tersedia** di UI" |

**Kutipan**

> Master data TIDAK PERNAH dihapus permanen. Dua mekanisme: is_active=false (nonaktif sementara) dan deleted_at (dibuang, namun data lama tetap terbaca)

**Akibat**

Seluruh master data memakai dua lapis pembuangan: dinonaktifkan sementara, atau dibuang tetapi tetap terbaca. Pengguna hanya memakai lapis pertama — FR-21 menyatakan penghapusan pengguna tidak tersedia sama sekali, dengan alasan yang jelas: nama orang yang pernah bertransaksi atau menandatangani dokumen wajib tetap terbaca.

Blueprint mengikuti FR-21 dengan benar: SCR-M01 menyatakan tidak ada tombol Hapus, dan §9.2 menegaskannya sebagai keadaan terkunci mutlak. Yang keliru penelusurannya. Baris §10.1 untuk Grup M menyebut **BR-08** sebagai dasar — aturan yang justru mewajibkan **dua** mekanisme, termasuk yang sengaja tidak dipakai di sini. Pembaca yang menelusuri dari §10.1 ke BR-08 akan menyimpulkan layar pengguna seharusnya punya tindakan "buang", dan tidak menemukan alasannya tidak ada.

Sisi basis datanya menambah kebingungan: kolom `deleted_at` **ada** pada tabel pengguna, hanya tidak pernah dipakai dari antarmuka. Jadi bacaan BR-08 tidak sepenuhnya salah di lapisan data, dan itu justru membuat pengecualiannya perlu ditulis, bukan dianggap sudah jelas.

Ringan karena tidak ada layar yang bentuknya berubah — SCR-M01 dan SCR-M02 sudah benar apa adanya. Layak dicatat karena §10.1 adalah tabel yang dipakai untuk memeriksa apakah sebuah aturan sudah punya layar, dan baris yang menunjuk aturan yang sebagiannya sengaja tidak berlaku membuat alat pemeriksa itu melaporkan lubang palsu. Alasan yang sama melahirkan U-69 di sesi 5.

**Tambahan bukti — sesi 7, 16 September 2026**

§10.1 SCR-A01 juga menelusuri ke BR-08 dan BR-18. Di sana pemakaiannya **benar**, karena tabel Pencabutan FR-21 sendiri menulis "Akun tidak dihapus, agar jejak riwayat tetap terbaca (BR-08, BR-18)". Yang dipakai adalah mekanisme nonaktif, dan layar masuk memang menolak akun nonaktif. Jadi yang keliru hanya membaca BR-08 sebagai kewajiban dua lapis pembuangan bagi Grup M. Sisi §10.1 selesai.

**Yang perlu diputuskan pemilik proyek**

Tidak ada. Sesi 8 menambahkan satu kalimat pada baris §10.1 Grup M yang menyatakan lapis kedua BR-08 sengaja tidak berlaku bagi pengguna, dengan FR-21 sebagai dasarnya — atau mengganti rujukan BR-08 dengan rujukan langsung ke FR-21 bagian Pencabutan.

**Catatan Penutupan:** Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-78 — Tidak ada fase ROADMAP yang membangun kelima layar Pengguna & Akses

**Tingkat:** Major · **Urgensi Fase:** **Sekarang** · **Sesi:** 6 · **Status:** `Ditutup` · **Lintas-seksi:** §3 · §7 (sesi 7 selesai)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| `docs/ROADMAP.md` §4 | Dua belas fase pengembangan beserta sub-pengembangannya. Fase 2 "Access, Tenant & Shell — Auth, tenant, role, permission, profile, shell, dashboard fixture" |
| `docs/ROADMAP.md` §7, 2.1 Infrastructure Schema | Daftar tabel infrastruktur, termasuk `users`, `roles`, `permissions`, `role_permissions`, `user_tenant_roles` |
| `docs/ROADMAP.md` §7, 2.5 Authorization / RBAC | Rantai hak akses, semantik nilai tabel akses, `MenuBuilder`. Tidak ada layar |
| `docs/ROADMAP.md` §20 | Empat belas checkpoint Fase 2, dari 2.1 Framework Scaffold sampai 2.14 Phase Gate. Seluruhnya Grup A+B; tidak satu pun menyebut layar Grup M |
| `docs/ROADMAP.md` §8 s/d §17 | Fase 3 sampai 12. Tidak satu pun menyebut pengelolaan pengguna, role, atau akun sebagai sub-pengembangan |
| `docs/INDEX.md` § Current Development Phase | "Phase 2 — Group A+B". Deferred: "Semua Group C dan setelahnya belum boleh diimplementasikan" |
| Blueprint §3 | Simpul 12 "PENGGUNA & AKSES ← Admin", satu dari tiga belas grup menu |
| Blueprint §4.1 | "Sidebar kiri — 13 grup menu Section 3, hanya grup yang role-nya berwenang" |
| `docs/ROADMAP.md` §20, checkpoint 2.9 | "Application Shell — Termasuk `MenuBuilder` (ADR-0003), dipindah dari 2.4 pada 9 September 2026" |
| `docs/CONTEXT_VALIDATION_CONFLICTS.md`, C10 | Preseden: menu tanpa halaman tujuan bertentangan dengan larangan route placeholder; itu yang dulu memaksa dua layar profil masuk lingkup Fase 2 |

**Kutipan**

> Sidebar kiri | 13 grup menu Section 3, hanya grup yang role-nya berwenang | Grup tanpa wewenang tidak dirender sama sekali

**Akibat**

Setiap grup layar punya fase yang membangunnya: Grup A dan B di Fase 2, Grup L dan E di Fase 3, Grup C di Fase 4, Grup F di Fase 5, Grup G dan H di Fase 6, Grup I di Fase 7, Grup J di Fase 8, Grup K di Fase 9, Grup N di Fase 10. **Grup M tidak punya fase sama sekali.**

Fase 2 membangun tabelnya (checkpoint 2.1) dan mesin hak aksesnya (checkpoint 2.5 pada penomoran isi, 2.4 pada penomoran checkpoint kerja), tetapi tidak satu pun dari empat belas checkpoint Fase 2 membangun layarnya — seluruhnya Grup A dan B. Fase 3 sampai 12 tidak menyebutnya. Akibatnya kelima layar yang menjadi satu-satunya cara membuat akun dan memberi role tidak pernah dijadwalkan dibangun, sementara sistem ini sengaja tidak punya registrasi publik: tanpa layar itu, satu-satunya cara menambah pengguna adalah lewat seeder pengembangan.

Yang membuatnya mendesak sekarang, bukan nanti: **checkpoint 2.9 Application Shell membangun penyusun menu sidebar berisi tiga belas grup**, dan simpul 12 "Pengguna & Akses" salah satunya. Penyusun menu akan merender item menu bagi Admin yang tujuannya belum dijadwalkan dibangun sama sekali. Itu pengulangan persis masalah C10 — menu tanpa halaman tujuan — yang dulu diselesaikan dengan memasukkan dua layar profil ke dalam lingkup Fase 2 daripada membiarkan menunya menunjuk ke tempat kosong.

Masalah yang sama sebenarnya berlaku bagi sebelas simpul menu lain, yang layarnya dibangun di fase-fase berikutnya. Bedanya sebelas simpul itu punya fase; simpul 12 tidak punya. Jadi bagi sebelas simpul itu pertanyaannya "bagaimana menu berperilaku sampai fasenya tiba", sedangkan bagi simpul 12 pertanyaannya "fasenya kapan".

Pertentangan ini bukan salah Blueprint — Blueprint menuliskan kelima layarnya lengkap. Yang kurang ada di ROADMAP. Dicatat di sini mengikuti keputusan D-3 sesi 4, yang menetapkan pertentangan semacam itu tetap masuk register ini; preseden langsungnya U-46.

**Tambahan bukti — sesi 7, 16 September 2026**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §10.2, FR-21 | Cakupan "Penuh" lewat SCR-M01–M05 |
| Blueprint §8 | "seluruh SCR-M" Desktop-first |
| Blueprint §7 | "SCR-M01–M05 — Admin ✓" |

Layar yang tidak punya fase tetap diklaim tercakup penuh, diberi prioritas perangkat, dan diberi nilai akses. Nilai akses itulah yang dibaca penyusun menu, jadi simpul 12 akan dirender bagi Admin. Perbaikannya tetap di ROADMAP. Sesi ini hanya menambah bukti.

**Yang perlu diputuskan pemilik proyek**

Dua hal:

1. Fase mana yang membangun SCR-M01 s/d SCR-M05. Tiga kandidat yang masuk akal: ditarik ke Fase 2 seperti C10 dulu menarik layar profil, karena tanpa layar ini tidak ada cara sah membuat akun; ditaruh di Fase 3 bersama master data lain; atau fase tersendiri sebelum go-live di Fase 12.
2. Bagaimana penyusun menu di checkpoint 2.9 memperlakukan simpul menu yang layarnya belum dibangun — berlaku bagi kedua belas simpul, bukan hanya simpul 12.

Perbaikannya di `docs/ROADMAP.md`, bukan di Blueprint, dan karena itu **bukan pekerjaan sesi 8**.

**Catatan Penutupan:** Ditutup 16 September 2026 (H-14) — `docs/ROADMAP.md` §3.8 Pengguna & Akses masuk Fase 3; §2.7 dan §20 baris 2.9 menyatakan menu tidak merender simpul yang layarnya belum dibangun. Sesi perbaikan dokumen pra-sesi 8

---

### U-79 — Pusat Laporan dan §10.2 menghitung tiga belas keluaran; daftar resminya dua belas

**Tingkat:** Minor · **Urgensi Fase:** Nanti · **Sesi:** 6 · **Status:** `Ditutup` · **Lintas-seksi:** §10.2 (sesi 7 selesai)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §5, SCR-N01 | "Daftar **13 keluaran** FR-19 dalam kartu, masing-masing dengan format (.pdf / .xlsx / Cetak / Unduh); tombol Buat per kartu; seluruh laporan ter-scope pada tenant aktif" |
| Blueprint §10.2 | "FR-19 Laporan & Dokumen — SCR-N01, N02 + screen cetak terkait — Penuh — **13 keluaran**" |
| MRD v9.5 FR-19, baris 2110 | Tabel dua kolom Format dan Isi. **Tiga belas baris tabel: satu baris judul kolom dan dua belas baris keluaran.** Dihitung langsung dari `word/document.xml` dokumen sumber, bukan dari teks hasil ekstraksi |
| `docs/prd/11-dashboard-laporan.md` | Tabel yang sama, **dua belas** baris keluaran |

**Kutipan**

> Daftar 13 keluaran FR-19 dalam kartu, masing-masing dengan format (.pdf / .xlsx / Cetak / Unduh)

**Akibat**

Daftar keluaran resmi — pasal FR-19, yang mendaftar berkas apa saja yang wajib dapat dihasilkan sistem beserta formatnya — berisi dua belas keluaran:

| # | Format | Isi |
|---|---|---|
| 1 | .pdf | Jadwal maintenance bulanan |
| 2 | .pdf | Jumlah & total nominal aset baru per bulan |
| 3 | .xlsx | List data aset lengkap (kondisi, nilai buku) |
| 4 | .pdf | Aset dengan nilai buku sudah 0 |
| 5 | Cetak | Purchase Order |
| 6 | Cetak | Draft Konfirmasi Penyelesaian Pemeliharaan |
| 7 | Cetak | Berita Acara Penghapusan draft |
| 8 | Cetak | Berita Acara Rekap Audit per periode |
| 9 | Cetak | Berita Acara Hibah Antar Tenant |
| 10 | Unduh | QR Code Ruangan |
| 11 | .pdf | Rekap Pengeluaran Pemeliharaan & Item Anak Tipe A |
| 12 | .xlsx | Detail Pengeluaran Pemeliharaan & Item Anak Tipe A |

Angka tiga belas hampir pasti berasal dari menghitung baris tabel termasuk baris judul kolomnya. SCR-N01 memakai angka itu sebagai jumlah kartu yang wajib ada di layar, jadi pembangun yang menurutinya akan mencari kartu ketiga belas yang tidak pernah ada.

Bentuknya sama persis dengan **U-66**, yang menemukan §10.2 menulis isi dashboard "seluruh 12 butir" padahal daftarnya sebelas. Dua angka yang keliru dengan cara yang sama, di tabel yang sama, tidak pernah diperiksa selama lima sesi. Keduanya diberi nomor terpisah karena satu baris status tidak dapat ditutup untuk dua pasal yang berbeda.

**Tambahan bukti — sesi 7, 16 September 2026**

Dihitung ulang dari tabel FR-19 di `.docx` MRD: tiga belas baris, yaitu satu baris judul kolom ("Format / Isi") dan dua belas keluaran. Hasilnya cocok dengan hitungan sesi 6. Angka "13 keluaran" di §10.2 dan "Daftar 13 keluaran" di SCR-N01 keliru dengan cara yang sama. Sisi §10.2 terbukti.

**Yang perlu diputuskan pemilik proyek**

Tidak ada. Sesi 8 mengganti kedua angka menjadi dua belas, dan memeriksa ulang seluruh angka jumlah lain di §10.2 dengan cara yang sama — dihitung dari dokumen sumber, bukan disalin.

**Catatan Penutupan:** Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-80 — Keluaran laporan kedua belas menyaring per tenant, bertentangan dengan larangan tampilan gabungan

**Tingkat:** Major · **Urgensi Fase:** Nanti · **Sesi:** 6 · **Status:** `Ditutup` · **Lintas-seksi:** §0 K-01 · §4.3 N-03 (sesi 7 selesai)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| MRD v9.5 FR-19, baris 2110, keluaran ke-12 | ".xlsx (BARU v9.1) — Detail Pengeluaran Pemeliharaan & Item Anak Tipe A — filterable per periode/**tenant**/kategori/jenis pekerjaan. Sumber data gabungan `asset_maintenances` + `asset_child_item_histories`" |
| `docs/prd/11-dashboard-laporan.md` | Rumusan yang sama: "filterable per periode/tenant/kategori/jenis pekerjaan" |
| Blueprint §5, SCR-N01 | "seluruh laporan ter-scope pada tenant aktif" |
| Blueprint §9.2, SCR-N01 | "ST-P1 — Warning tetap: seluruh laporan hanya mencakup tenant aktif" |
| Blueprint §0, K-01 | "Satu sesi hanya memiliki SATU tenant aktif. Tidak ada tampilan gabungan lintas tenant" |
| Blueprint §4.3, N-03 | "Tidak ada satu pun elemen navigasi yang menampilkan angka gabungan lintas tenant" |
| MRD v9.5 BR-167, baris 838 | "Konsekuensi: tidak tersedia dashboard maupun laporan agregat lintas tenant dalam satu tampilan — 'laporan gabungan' pada AD-08 berarti JOIN tabel tenant dengan tabel central, bukan agregasi antar tenant" |
| Blueprint §10.1 | "SCR-N01, SCR-N02 — FR-19 seluruhnya — BR-167" |

**Kutipan**

> filterable per periode/tenant/kategori/jenis pekerjaan

**Akibat**

Sebuah filter per tenant hanya masuk akal bila laporannya memuat lebih dari satu tenant. Kalau laporan sudah dibatasi ke tenant aktif, filter itu hanya punya satu pilihan dan tidak ada gunanya. Jadi rumusan FR-19 pada keluaran kedua belas menjanjikan laporan lintas tenant.

Blueprint menyatakan sebaliknya, dua kali: di elemen SCR-N01 ("seluruh laporan ter-scope pada tenant aktif") dan sebagai peringatan tetap di §9.2 ("seluruh laporan hanya mencakup tenant aktif"). Batasan K-01 dan aturan navigasi N-03 berdiri di pihak Blueprint, begitu pula BR-167 yang menyatakan dengan huruf tegas bahwa laporan agregat lintas tenant tidak tersedia.

Yang membuatnya tidak dapat diselesaikan sendiri: §10.1 justru menelusuri SCR-N01 dan SCR-N02 ke **BR-167** — aturan yang melarang — sementara isi yang ditelusurinya, FR-19, memuat satu keluaran yang melanggarnya. Dua pasal MRD bertentangan, dan Blueprint memihak salah satunya tanpa menyatakan bahwa ia sedang memihak.

Keputusan D-12 pada sesi 5 sudah membuka pengecualian sejenis: angka pemakaian pada layar master ditampilkan per tenant beserta gabungannya, dan sesi 5 mencatat bahwa itu menuntut pengecualian tertulis pada K-01. Pertanyaannya sekarang apakah laporan kena pengecualian yang sama. Dua alasan mengapa jawabannya tidak otomatis ya:

| Angka pemakaian di layar master (D-12) | Laporan pengeluaran (keluaran ke-12) |
|---|---|
| Ditampilkan di layar, dibaca Admin yang memang mengelola master lintas tenant | Diunduh sebagai berkas, dapat beredar ke luar sistem |
| Isinya jumlah baris, bukan data operasional | Isinya nominal pengeluaran per tenant — data keuangan tenant lain |
| Dibutuhkan agar Admin tahu tenant mana terdampak sebelum menonaktifkan sesuatu | Kebutuhannya belum pernah dinyatakan di dokumen mana pun |

**Tambahan bukti — sesi 7, 16 September 2026**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §9.2, SCR-N01 | "Warning tetap: seluruh laporan hanya mencakup tenant aktif" |
| Blueprint §10.2, FR-19 | "Penuh — 13 keluaran" |

§9.2 menegaskan lagi larangan yang bertentangan dengan keluaran ke-12, sementara §10.2 tetap mengklaim cakupan penuh. Perbaikannya tetap di PRD-11 lebih dulu.

**Yang perlu diputuskan pemilik proyek**

Dua hal, dan yang pertama bukan pekerjaan Blueprint:

1. Mana yang berlaku — FR-19 keluaran ke-12 yang menjanjikan filter per tenant, atau BR-167 dan K-01 yang melarangnya. Bila filternya dipertahankan, rumusan pengecualiannya wajib naik ke `docs/prd/11-dashboard-laporan.md` lebih dulu, seperti yang berlaku pada U-63 dan D-12; bila dicabut, koreksinya di PRD-11 dan MRD, bukan di Blueprint.
2. Bila filter itu dipertahankan, siapa yang boleh memakainya. Bendahara tenant Kapel JP mengunduh nominal pengeluaran tenant Paroki SY adalah akibat langsungnya, dan §7 memberi seluruh tujuh role nilai penuh pada SCR-N01 dan SCR-N02.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-47), lihat §8 · Sisi dokumen di luar Blueprint selesai 16 September 2026: `docs/prd/11-dashboard-laporan.md` FR-19 keluaran ke-12 (filter per tenant dicabut). Tetap terbuka sampai Blueprint ditulis ulang sesi 8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-81 — Pusat Laporan dan Penyusun Laporan tidak sanggup memikul daftar keluaran resmi

**Tingkat:** Major · **Urgensi Fase:** Nanti · **Sesi:** 6 · **Status:** `Ditutup` · **Lintas-seksi:** §0 K-09 · §7 AC-02 · §10.2 (sesi 7 selesai)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §5, SCR-N01 | "Daftar 13 keluaran FR-19 dalam kartu, masing-masing dengan format (.pdf / .xlsx / Cetak / Unduh); **tombol Buat per kartu**" |
| Blueprint §5, SCR-N02 | "Pilihan periode; filter kategori/ruangan/divisi/jenis pekerjaan; pratinjau jumlah baris; tombol Unduh" |
| MRD v9.5 FR-19, baris 2110, keluaran ke-3 | ".xlsx — List data aset lengkap (kondisi, nilai buku) — **filterable seluruh field**" |
| MRD v9.5 FR-19, baris 2110 | Lima keluaran berformat Cetak: Purchase Order, Draft Konfirmasi Penyelesaian Pemeliharaan, Berita Acara Penghapusan draft, Berita Acara Rekap Audit per periode, Berita Acara Hibah Antar Tenant |
| Blueprint §0, K-09 | "Tanda tangan dilakukan fisik. Tidak ada screen 'tanda tangan' di sistem — hanya cetak dan unggah hasil scan" |
| Blueprint §7, AC-02 | "Baris 'Tanda tangan …' pada matriks MRD Section 8 adalah tanda tangan fisik, bukan aksi sistem. Karena itu tidak ada screen 'tanda tangan' — yang ada hanya screen Cetak dan screen Unggah scan" |
| Blueprint §10.2 | "FR-19 Laporan & Dokumen — SCR-N01, N02 **+ screen cetak terkait**" |
| Blueprint §5, SCR-G07 · SCR-G12 · SCR-I14 · SCR-J03 · SCR-F08 | Kelima layar cetak dokumen itu masing-masing punya tombol Cetak sendiri di modulnya |
| Blueprint §9.2, SCR-N02 | "ST-P6 — Empty: parameter menghasilkan nol baris → tawarkan melonggarkan filter sebelum mengunduh berkas kosong" |

**Kutipan**

> Daftar 13 keluaran FR-19 dalam kartu, masing-masing dengan format (.pdf / .xlsx / Cetak / Unduh); tombol Buat per kartu

**Akibat**

Dua hal yang tidak cocok antara kedua layar ini dan daftar keluaran resminya.

**Pertama, tombol Buat seragam pada lima kartu yang bukan laporan.** Lima dari dua belas keluaran berformat Cetak, dan kelimanya dokumen yang terbit dari transaksinya sendiri, bukan dari pusat laporan:

| Dokumen | Terbit dari | Prasyaratnya |
|---|---|---|
| Purchase Order | SCR-G07 | PO sudah ada dan berstatus tertentu |
| Draft Konfirmasi Penyelesaian Pemeliharaan | SCR-G12 | Sesi kerja vendor sudah selesai |
| Berita Acara Penghapusan draft | SCR-J03 | Proses penghapusan sudah berjalan |
| Berita Acara Rekap Audit per periode | SCR-I14 | Periode stock opname sudah ditutup |
| Berita Acara Hibah Antar Tenant | SCR-F08 | Hibah sudah dicatat |

"Buat" pada kartu semacam itu menyesatkan: pengguna akan mengira pusat laporan dapat menerbitkan sebuah Berita Acara Penghapusan, padahal berita acara itu hanya terbit setelah prosesnya berjalan. Batasan K-09 dan catatan AC-02 sama-sama menegaskan yang ada hanyalah layar cetak dan layar unggah hasil pindai, bukan layar penerbit dokumen. §10.2 sendiri mengakuinya dengan menulis "SCR-N01, N02 **+ screen cetak terkait**" — jadi sebagian keluaran memang dipikul layar lain, dan §5 tidak menyatakannya.

**Kedua, Penyusun Laporan hanya punya lima filter.** Keluaran ketiga menuntut daftar aset lengkap yang dapat disaring pada **seluruh field**. SCR-N02 menyediakan periode, kategori, ruangan, divisi, dan jenis pekerjaan. Tidak ada status aset, tidak ada rentang nilai buku, tidak ada tahun perolehan, tidak ada divisi pengelola versus penanda aset, tidak ada custom field per kategori — padahal custom field justru dapat berbeda per kategori sehingga "seluruh field" tidak dapat ditulis sebagai daftar tetap.

Selain itu tiga dari lima filter yang ada tidak berlaku bagi sebagian besar keluaran: "jenis pekerjaan" hanya bermakna bagi dua keluaran pengeluaran pemeliharaan, "ruangan" tidak bermakna bagi laporan aset bernilai buku nol. Blueprint tidak menyatakan apakah SCR-N02 menampilkan filter yang sama untuk setiap keluaran atau menyesuaikan diri.

**Tambahan bukti — sesi 7, 16 September 2026**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §10.2, FR-19 | "SCR-N01, N02 + **screen cetak terkait**" |
| Blueprint §10.1 | FR-19 juga ditelusuri dari SCR-E07, F08, G07, G08, G12, I14, J02, J03, J04 |

"Screen cetak terkait" tidak dinamai. §10.1 menamai sembilan layar, termasuk SCR-G08 dan SCR-J04 (layar unggah, bukan cetak) serta SCR-J02 (daftar). Kelima dokumen cetak memang punya pemikul di §10.1 (G07, G12, J03, I14, F08), dan unduhan QR Ruangan dipikul SCR-E07. Klaim "Penuh" hanya benar bila daftar itu dinyatakan. Selisihnya masuk tabel **U-88**.

**Yang perlu diputuskan pemilik proyek**

Dua hal:

1. Apakah kartu berformat Cetak pada SCR-N01 memakai tombol yang berbeda — misalnya "Buka daftar" yang membawa ke layar modulnya — atau kelima keluaran itu dikeluarkan dari SCR-N01 dan disebutkan hanya di §10.2 sebagai dipikul layar cetak masing-masing.
2. Apakah SCR-N02 menyesuaikan filternya per keluaran, dan bagaimana "filterable seluruh field" diwujudkan untuk daftar aset lengkap mengingat custom field berbeda per kategori.

Penulisannya sesi 8. Keduanya tidak menyentuh requirement, jadi tidak perlu turun ke PRD.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-48), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-82 — Pusat Notifikasi memuat satu kelompok tanpa aturan, dan melewatkan satu aturan tanpa kelompok

**Tingkat:** Major · **Urgensi Fase:** Nanti · **Sesi:** 6 · **Status:** `Ditutup` · **Lintas-seksi:** §0 · §10.1 (sesi 7 selesai)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §5, SCR-N03 | "Daftar notifikasi berkelompok: tenggat Item Anak Tipe A, peminjaman lewat tenggat, draft menggantung >1 bulan, **usulan status vendor menunggu**, penerapan ulang klasifikasi finansial; penanda sudah/belum dibaca; tautan ke objek terkait" |
| Blueprint §0 | "Blueprint ini tidak menambah, mengubah, atau menafsirkan ulang Business Rule, Functional Requirement, Role, aturan Tenant, maupun lifecycle yang sudah ditetapkan pada MRD v9.5" |
| MRD v9.5 FR-15, baris 1785 | Empat butir tentang usulan status vendor dan Daftar Tindak Lanjut. **Tidak satu pun menyebut notifikasi** |
| `docs/prd/07-mitra-po-pemeliharaan.md`, BR-43 dan BR-45 | Vendor hanya dapat mengusulkan; usulan ditolak tetap di daftar sampai ada tindakan nyata. Tidak menyebut notifikasi |
| MRD v9.5 FR-18, baris 2098 | "Daftar PO aktif per status; **usulan status vendor menunggu persetujuan**; Daftar Tindak Lanjut belum ditangani" — sebagai isi **dashboard**, bukan notifikasi |
| MRD v9.5 FR-12, baris 1719, Jalur A | "Aset terlewat jadwal memunculkan **pengingat terpisah**" |
| `docs/prd/07-mitra-po-pemeliharaan.md`, BR-168 | Jadwal Pemeliharaan Aset menjadi sumber rekomendasi PO Jalur A, **pengingat dashboard**, dan laporan jadwal bulanan |
| MRD v9.5 BR-123, baris 391 | "Draft yang tidak difinalkan lebih dari satu bulan memicu notifikasi" |
| MRD v9.5 BR-134, baris 475 | "Peminjaman yang melewati tanggal rencana pengembalian memicu notifikasi, masuk daftar peringatan, dan diberi penanda keterlambatan" |
| MRD v9.5 BR-172, baris 725, butir (e) | "setiap pelaksanaan dicatat pelaku dan waktunya, dan Bendahara diberi tahu" |
| `docs/prd/06-item-anak-penanda-aset.md` | Item Anak Tipe A: "Notifikasi — Ada, CC email opsional"; Tipe B: "Tidak ada" |

**Kutipan**

> Daftar notifikasi berkelompok: tenggat Item Anak Tipe A, peminjaman lewat tenggat, draft menggantung >1 bulan, usulan status vendor menunggu, penerapan ulang klasifikasi finansial

**Akibat**

Lima kelompok notifikasi didaftar. Empat punya aturan yang mewajibkannya; satu tidak:

| Kelompok di SCR-N03 | Aturan yang mewajibkan notifikasi |
|---|---|
| Tenggat Item Anak Tipe A | Ada — PRD-06 menyatakan Tipe A punya notifikasi dengan CC email opsional, Tipe B tidak punya |
| Peminjaman lewat tenggat | Ada — BR-134 (peminjaman lewat tanggal rencana kembali memicu notifikasi, masuk daftar peringatan, diberi penanda keterlambatan) |
| Draft menggantung lebih dari sebulan | Ada — BR-123 (draft yang tidak difinalkan lebih dari sebulan memicu notifikasi) |
| Penerapan ulang klasifikasi finansial | Ada — BR-172 butir (e), Bendahara diberi tahu tiap pelaksanaan |
| **Usulan status vendor menunggu** | **Tidak ada.** FR-15 tidak menyebut notifikasi sama sekali, begitu pula BR-43 dan BR-45 di PRD. Yang ada hanyalah butir FR-18 yang menaruhnya di **dashboard** |

Sebaliknya, satu aturan yang menyebut pengingat tidak punya kelompok: FR-12 Jalur A menyatakan "aset terlewat jadwal memunculkan pengingat terpisah". BR-168 di PRD memperjelas bahwa yang dimaksud pengingat dashboard — tetapi FR-18 sudah memuat butir dashboardnya sendiri untuk hal itu, sehingga kata "terpisah" pada FR-12 tidak punya penjelasan.

Dua akibatnya berlawanan arah dan sama beratnya. Yang pertama, Blueprint menambah kewajiban yang tidak ada di requirement — persis yang dilarang batasan §0 yang dinyatakan Blueprint sendiri. Bila kelompok usulan vendor dibangun sebagai notifikasi, sistem menerbitkan pemberitahuan yang tidak pernah diminta, dan tidak ada aturan yang menyatakan siapa penerimanya. Yang kedua, "pengingat terpisah" pada FR-12 jatuh di antara dua bacaan — dashboard atau notifikasi — tanpa ada yang memilih.

Pembatas antara dashboard dan notifikasi itu sendiri tidak pernah ditulis di dokumen mana pun. FR-18 mendaftar sebelas butir isi dashboard; tiga di antaranya juga muncul sebagai kelompok notifikasi di SCR-N03 (tenggat Item Anak Tipe A, peminjaman lewat tenggat, usulan status vendor menunggu). Tidak ada kalimat yang menyatakan apakah munculnya di dashboard berarti otomatis juga jadi notifikasi, atau sebaliknya.

**Tambahan bukti — sesi 7, 16 September 2026**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §10.2, FR-12 | "SCR-G01, G02, G04, G05, SCR-C15 — Penuh" |
| Blueprint §10.1, SCR-N03 dan SCR-N04 | "FR-07, FR-05, FR-10, FR-21". Tidak menyebut FR-12 maupun FR-15 |
| Blueprint §6 UF-06 | "lewat tenggat: notifikasi". Satu-satunya alur yang menyebut notifikasi |

§10.1 tidak menelusuri Pusat Notifikasi ke FR-15, asal kelompok "usulan status vendor" yang dipertanyakan, maupun ke FR-12, asal pengingat yang hilang. Perbaikannya tetap di PRD-07 lebih dulu.

**Yang perlu diputuskan pemilik proyek**

Tiga hal:

1. Apakah kelompok "usulan status vendor menunggu" dicabut dari SCR-N03 — mengembalikannya ke dashboard saja sesuai FR-18 — atau dipertahankan, dan bila dipertahankan, aturan yang mewajibkannya wajib naik ke `docs/prd/07-mitra-po-pemeliharaan.md` lebih dulu beserta penerimanya.
2. Apakah "pengingat terpisah" untuk aset terlewat jadwal berarti notifikasi atau butir dashboard. Bila notifikasi, SCR-N03 memerlukan kelompok keenam.
3. Apakah dokumen hasil audit memuat satu kalimat yang membedakan isi dashboard dari kelompok notifikasi. Tanpa itu pertanyaan yang sama akan muncul lagi pada tiap butir FR-18 berikutnya.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-41), lihat §8 · Sisi dokumen di luar Blueprint selesai 16 September 2026: `docs/prd/07-mitra-po-pemeliharaan.md` FR-12 dan FR-15 (notifikasi usulan dicabut, pengingat jadwal di dashboard). Tetap terbuka sampai Blueprint ditulis ulang sesi 8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-83 — Pengaturan Notifikasi bertujuan mengatur penerima, tetapi tidak punya satu pun elemen penerima

**Tingkat:** Major · **Urgensi Fase:** Nanti · **Sesi:** 6 · **Status:** `Ditutup` · **Lintas-seksi:** §7 · §10.1 · §10.3 (sesi 7 selesai)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §5, SCR-N04 | "Pengaturan Notifikasi — **Mengatur penerima** — Kolom konfigurasi penyedia (disediakan kosong, sistem tetap berjalan dengan Email); pengaturan CC email untuk Item Anak Tipe A" |
| MRD v9.5 BR-158, baris 529 | "Notifikasi keterlambatan peminjaman (BR-134) dikirim ke Inventaris & Sie Sarpras tenant terkait sebagai **penerima utama (actionable)**, dengan **CC ke Sekretariat**. Reminder tambahan opsional dikirim langsung ke kontak Peminjam (telepon/email dari BR-148) via jalur notifikasi provider-agnostic (NFR-10)" |
| MRD v9.5 DD-43, baris 2687 | "Notifikasi keterlambatan peminjaman multi-recipient (Inventaris, Sarpras, CC Sekretariat, opsional Peminjam) via `notification_settings` (Central, BR-158)" |
| `docs/architecture/overview.md` § Data Ownership | "`notification_settings` — Konfigurasi provider terpusat". Tabel bersama tanpa `tenant_id` |
| MRD v9.5 NFR-10, baris 2387 | "Kesiapan **Integrasi** Notifikasi — Modul notifikasi provider-agnostic. Kolom konfigurasi disediakan kosong; sistem tetap berjalan dengan Email" |
| Blueprint §10.3 | "NFR-10 **Kesiapan Notifikasi** — Kolom konfigurasi penyedia disediakan kosong; sistem tetap berjalan dengan Email — SCR-N04" |
| Blueprint §7 | "SCR-N04 Pengaturan Notifikasi — Admin ✓, enam role lain —" |
| MRD v9.5 Section 1 | Persona Sekretariat: "Lihat dashboard & laporan; **penerima notifikasi utama**" |
| Blueprint §1, P-05 Sekretariat | "**Penerima notifikasi utama.** Melihat dashboard dan laporan, mengarsipkan dokumen" |
| MRD v9.5 Section 8 | Tiga puluh tujuh baris aksi. Tidak ada baris untuk mengatur notifikasi |

**Kutipan**

> Notifikasi keterlambatan peminjaman (BR-134) dikirim ke Inventaris & Sie Sarpras tenant terkait sebagai penerima utama (actionable), dengan CC ke Sekretariat

**Akibat**

Tujuan layar ini dinyatakan sendiri: "Mengatur penerima". Dua elemennya tidak mengatur penerima apa pun — yang pertama mengatur penyedia pengiriman, yang kedua mengatur satu alamat CC untuk satu jenis notifikasi dari lima yang ada.

Satu-satunya aturan yang menyebut penerima notifikasi secara rinci adalah BR-158 (aturan penerima notifikasi keterlambatan peminjaman: Inventaris dan Sie Sarpras tenant terkait sebagai penerima utama yang perlu bertindak, Sekretariat sebagai CC, dan kontak Peminjam sebagai pengingat tambahan yang opsional). DD-43 menyatakan susunan itu disimpan di tabel `notification_settings` — tabel yang memang sudah tercatat sebagai tabel bersama di § Data Ownership. Tidak ada satu elemen pun di SCR-N04 yang mengaturnya. Layar yang menjadi satu-satunya tempat mengatur notifikasi tidak punya tempat untuk susunan penerima satu-satunya yang punya aturan.

Empat lubang yang mengikutinya:

| Lubang | Keterangan |
|---|---|
| Susunan penerima BR-158 | Tidak ada elemennya, padahal tabel penyimpannya sudah ditetapkan DD-43 |
| Penerima empat kelompok notifikasi lain | Tenggat Item Anak Tipe A hanya punya pengaturan CC; draft menggantung, usulan vendor, dan penerapan ulang klasifikasi finansial tidak punya pengaturan penerima sama sekali |
| Jangkauan tenant | `notification_settings` tabel bersama tanpa penanda tenant, sementara BR-158 menyebut "tenant terkait". Apakah susunan penerimanya satu untuk seluruh tenant atau satu per tenant tidak dinyatakan di mana pun — pertanyaan yang sama dengan U-75 pada Grup M |
| Dasar kewenangan | §7 memberi SCR-N04 hanya kepada Admin. Matriks kewenangan MRD Section 8 tidak punya baris untuk mengatur notifikasi, jadi nilai itu tidak punya dasar di sana. Bentuknya sama dengan U-61, yang menemukan §7 memberi nilai untuk menjalankan penyusutan padahal Section 8 tidak punya barisnya |

Sisi Sekretariat perlu dipisahkan supaya tidak salah dibaca. Baik MRD maupun Blueprint menyebut Sekretariat "penerima notifikasi utama", sementara BR-158 justru menaruhnya sebagai CC dan menaruh Inventaris serta Sarpras sebagai penerima utama. Itu pertentangan di dalam MRD sendiri, bukan salah Blueprint — Blueprint menyalin persona apa adanya. Yang **bukan** pertentangan: §7 memberi SCR-N04 hanya kepada Admin. Menerima notifikasi dan mengatur penerimanya adalah dua hal berbeda, dan Sekretariat tetap memperoleh SCR-N03 Pusat Notifikasi secara penuh.

Satu kekeliruan kecil ikut tercatat di sini: §10.3 menulis nama NFR-10 sebagai "Kesiapan Notifikasi"; nama resminya "Kesiapan Integrasi Notifikasi".

**Tambahan bukti — sesi 7, 16 September 2026**

| Tempat | Yang tertulis |
|---|---|
| MRD v9.5 Section 8, tabel di `.docx` | 37 baris aksi. Tidak ada pengaturan notifikasi |
| `database/seeders/PermissionSeeder.php` | 36 kapabilitas. Tidak ada kapabilitas notifikasi |
| MRD v9.5 NFR-10, baris 2387–2389 | Nama resmi: "Kesiapan Integrasi Notifikasi" |

Kedua sisi terbukti, termasuk nama NFR-10 yang keliru di §10.3. Pola "layar tanpa baris wewenang" ternyata lebih luas dari dua kasus. Lima tindakan lain dicatat di **U-85**.

**Yang perlu diputuskan pemilik proyek**

Tiga hal:

1. Apakah SCR-N04 memperoleh elemen susunan penerima per jenis notifikasi — penerima utama, CC, dan pengingat opsional — sesuai BR-158 dan DD-43.
2. Apakah susunan penerima berlaku satu untuk seluruh tenant atau satu per tenant. Jawabannya menyentuh skema `notification_settings` yang saat ini tidak punya penanda tenant, jadi tempatnya `docs/architecture/overview.md` lebih dulu bila jawabannya per tenant.
3. Apakah matriks kewenangan memperoleh baris "atur notifikasi". Tempatnya `docs/prd/10-multi-tenant-user-akses.md`, bukan Blueprint — sejalan dengan cara U-61 diperlakukan.

Pertentangan "penerima notifikasi utama" antara persona dan BR-158 dilaporkan, tidak diselesaikan di sini; perbaikannya di PRD, mengikuti ROADMAP §22.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-49), lihat §8 · Sisi dokumen di luar Blueprint selesai 16 September 2026: `docs/architecture/overview.md` dan `docs/architecture/database-schema.md` (`notification_settings` bertenant, susunan penerima per jenis notifikasi). Tetap terbuka sampai Blueprint ditulis ulang sesi 8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-84 — Pengaturan Notifikasi tidak punya simpul navigasi dan tidak punya jalan masuk

**Tingkat:** Major · **Urgensi Fase:** **Sekarang** · **Sesi:** 6 · **Status:** `Ditutup` · **Lintas-seksi:** §3 · §4.1 · §6 (sesi 7 selesai)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §3 | Tiga belas simpul. Simpul 10 "LAPORAN & DOKUMEN", simpul 11 "MASTER DATA ← Admin" dengan delapan anak simpul, simpul 12 "PENGGUNA & AKSES ← Admin", simpul 13 "NOTIFIKASI · PROFIL". Tidak ada simpul maupun anak simpul untuk pengaturan notifikasi |
| Blueprint §4.1 | "Sidebar kiri — **13 grup menu Section 3**, hanya grup yang role-nya berwenang"; "Top Bar kanan — Pencarian global · Lonceng notifikasi + jumlah · Menu profil" |
| Blueprint §4.2 | "Header — Tombol menu · Chip Tenant Aktif · Lonceng notifikasi"; "Drawer 'Menu Lainnya' — Seluruh grup Section 3 yang berwenang, dalam bentuk daftar" |
| Blueprint §2, P-01 Admin | Delapan tugas utama beserta screen masuknya: SCR-L01, SCR-E01, SCR-M01, SCR-C06, SCR-L09/L10/L11, SCR-L07, SCR-K04, SCR-I02. SCR-N04 tidak ada |
| Blueprint §6 | Empat belas alur pengguna, UF-01 s/d UF-14. SCR-N04 tidak disebut di satu pun |
| Blueprint §5, SCR-N03 | Elemennya tidak menyebut tautan ke pengaturan |
| Blueprint §7 | SCR-N04 punya barisnya sendiri: Admin ✓ |
| Blueprint §8 | SCR-N04 didaftar sendiri pada baris Desktop-first |
| `docs/ROADMAP.md` §20, checkpoint 2.9 | "Application Shell — Termasuk `MenuBuilder` (ADR-0003)" |

**Kutipan**

> Sidebar kiri | 13 grup menu Section 3, hanya grup yang role-nya berwenang | Grup tanpa wewenang tidak dirender sama sekali

**Akibat**

SCR-N04 punya baris sendiri di tabel akses §7, baris sendiri di tabel prioritas perangkat §8, baris penelusuran di §10.1 dan §10.3 — tetapi tidak punya satu pun tempat yang menyatakan bagaimana pengguna sampai ke sana.

Sidebar menyusun dirinya dari tiga belas simpul pohon navigasi, dan tidak satu pun dari ketiga belas simpul itu adalah pengaturan notifikasi. Kandidat yang paling dekat, simpul 13 "NOTIFIKASI · PROFIL", tidak pernah dipecah menjadi anak simpul, sehingga tidak dapat dipastikan apakah pengaturan notifikasi ada di dalamnya. Simpul 11 "MASTER DATA" justru dipecah lengkap menjadi delapan anak simpul — jadi ketiadaan pemecahan pada simpul 13 bukan gaya penulisan, melainkan lubang.

Jalan masuk lain juga tidak ada: bukan tugas utama Admin di §2, tidak disinggung satu pun dari empat belas alur pengguna di §6, dan Pusat Notifikasi sendiri tidak menyebut tautan ke pengaturannya. Lonceng notifikasi di bilah atas maupun di header ponsel menuju SCR-N03, bukan SCR-N04.

Mendesak sekarang, bukan nanti, karena **checkpoint 2.9 Application Shell membangun penyusun menu sidebar**. Penyusun menu itu perlu daftar simpul beserta layar tujuannya. SCR-N04 adalah layar yang wajib dapat dicapai Admin sementara tidak punya simpul — jadi ia jatuh ke luar daftar dan tidak akan pernah dirender, tanpa ada yang menyadarinya. Pertanyaannya perlu dijawab sebelum penyusun menu ditulis, bukan setelah Grup N dibangun di Fase 10.

Sisi lain simpul 13 sudah tercatat di **U-08**, yang menemukan Notifikasi dan Profil muncul dua kali — sebagai simpul 13 di pohon navigasi dan sebagai isi bilah atas di §4.1. Temuan ini menambah lapisnya: simpul yang sudah berganda itu ternyata juga tidak lengkap.

Layar kedua yang senasib, SCR-M05 Detail Pengguna, dicatat sebagai bukti pada **U-72** karena persoalannya di sana bagian dari pertentangan yang lebih besar.

**Tambahan bukti — sesi 7, 16 September 2026**

Dihitung dari sisi §6 dengan skrip. 56 dari 114 layar tidak disebut di alur mana pun, dan itu wajar karena §6 tidak mengklaim lengkap (keputusan G-7). Layar yang **tidak punya jalan masuk dari mana pun** hanya tiga. Jalan masuk yang diperiksa: simpul §3, tombol di elemen §5, rantai layar §6, dan tugas §2.

| Layar | Tercatat di |
|---|---|
| SCR-N04 Pengaturan Notifikasi | Temuan ini |
| SCR-M05 Detail Pengguna | U-72 |
| SCR-F09 Koreksi Pemindahan | U-91 |

Satu layar lagi hanya tidak punya pintu bagi satu role: SCR-L04 bagi Inventaris (U-91). SCR-L15 punya catatannya sendiri di U-35.

**Yang perlu diputuskan pemilik proyek**

Dua hal:

1. Di mana SCR-N04 tinggal — anak simpul di bawah simpul 13, tautan dari SCR-N03, atau anak simpul di bawah simpul 11 Master Data bersama pengaturan lain yang juga khusus Admin.
2. Apakah simpul 13 dipecah menjadi anak simpul seperti simpul 11, yang sekaligus menjawab U-08.

Jawabannya dibutuhkan checkpoint 2.9, jadi tidak dapat menunggu penulisan ulang Blueprint di sesi 8.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-12), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-85 — Lima tindakan punya layar tetapi tidak punya baris di matriks kewenangan

**Tingkat:** Major · **Urgensi Fase:** Nanti · **Sesi:** 7 · **Status:** `Ditutup` · **Lintas-seksi:** sesi 8, setelah PRD-10

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| MRD v9.5 Section 8, tabel di `.docx` | 38 baris: satu judul kolom dan 37 baris aksi. Hanya dua baris yang menyangkut unggah dokumen: "Upload PO ber-TTD" (baris 2947) dan "Upload BA final" (baris 3064, di kelompok penghapusan). Keduanya Admin ✓ dan Inventaris ✓ |
| `docs/prd/10-multi-tenant-user-akses.md`, baris 57 dan 70 | Sama |
| `database/seeders/PermissionSeeder.php` | 36 kapabilitas. Yang menyangkut unggah hanya `po.upload-signed` dan `disposal.final.upload`. Tidak ada kapabilitas untuk kelima tindakan di bawah |
| Blueprint §5, SCR-F08 | "(4) Terbitkan BA Hibah draft; (5) Cetak → unggah scan ber-TTD" |
| Blueprint §5, SCR-G12 | "area unggah scan ber-TTD; akibat unggah: status PO menjadi Ditutup" |
| Blueprint §5, SCR-G13 | "Status pembayaran; tanggal; nominal; area unggah invoice vendor; riwayat" |
| Blueprint §5, SCR-G14 | "tombol Terbitkan Draft Konfirmasi (aktif hanya bila jumlah sesuai)" |
| Blueprint §5, SCR-I14 | "tombol Cetak; area unggah scan ber-TTD" |
| Blueprint §1, P-04 Bendahara | "Melihat sisi nilai: nilai perolehan, nilai buku, penyusutan, pengeluaran pemeliharaan" |

**Kutipan**

> SCR-G13 | Pembayaran & Invoice PO | ✓ | ✓ | ✓ | L | L | — | —

**Akibat**

| Tindakan | Layar | Nilai §7 | Baris matriks terdekat | Selisih |
|---|---|---|---|---|
| Mengunggah BA Hibah final (status aset asal menjadi Dihibahkan) | SCR-F08 | Admin ✓, Inventaris ✓ | "Hibah antar tenant" (Admin, Inventaris), yaitu mencatat hibah, bukan mengunggah dokumennya | Nilainya kebetulan sama. Tidak ada dasar tertulis |
| Mengunggah Draft Konfirmasi final (status PO menjadi Ditutup) | SCR-G12 | Admin, Inventaris, Sarpras ✓ | "Upload PO ber-TTD" (Admin, Inventaris) | Bila baris PO yang dipakai, Sarpras ✓ tanpa dasar |
| Mencatat pembayaran dan mengunggah invoice vendor | SCR-G13 | Admin, Inventaris, Sarpras ✓. Bendahara, Sekretariat `L`. Romo `—` | Tidak ada | Bendahara, role yang §1 tugaskan mengurus sisi nilai, hanya dapat membaca |
| Menerbitkan Draft Konfirmasi dari hasil crosscheck | SCR-G14 | Inventaris ✓. Sarpras `L`. Admin `—` | "Buka sesi kerja vendor" (hanya Inventaris) | Admin `—` dan Sarpras `L` tidak dapat diturunkan dari baris mana pun |
| Mengunggah BA Rekap Audit final | SCR-I14 | Admin, Inventaris, Romo, Auditor ✓ | "Tutup Periode" (Admin, Inventaris), atau "Upload BA final" yang barisnya milik penghapusan | Romo dan Auditor ✓ berasal dari wewenang tanda tangan (AC-03), bukan unggah. Siapa yang boleh mengunggah tidak tertulis |

Kelima tindakan mengubah data: status aset menjadi Dihibahkan, status PO menjadi Ditutup, dokumen final tersimpan, dan catatan pembayaran bertambah. Tetapi tidak satu pun punya kapabilitas.

Menurut ADR-0003 dan keputusan D-8, tombol disaring per kapabilitas. Tanpa kapabilitas, tombol-tombol ini tidak punya pemilik. Akibatnya salah satu dari dua hal terjadi: layar dirender ✓ tetapi tak seorang pun dapat mengunggah, atau pembangun memilih sendiri kapabilitas mana yang dipakai. Pilihan kedua berarti mengarang aturan (ROADMAP §22).

Keluarganya sama dengan **U-61** (menjalankan penyusutan tahunan) dan **U-83** (mengatur notifikasi). Keduanya tetap sendiri karena masing-masing sudah punya bahasannya.

Ditemukan dengan mengadu 100 baris §7 (baris rentang dihitung satu) terhadap 37 baris aksi matriks. Ada dua ketidakcocokan lain dari pengaduan yang sama, dan keduanya bukan soal baris yang hilang. Pertama, satu sel yang bertentangan dengan barisnya, dicatat di **U-86**. Kedua, nilai ✓ bagi Bendahara pada SCR-K01 dan SCR-K02, yang tidak punya satu pun baris tindakan dan dicatat sebagai bukti pada **U-58**.

**Keputusan pemilik proyek — 16 September 2026 (G-2)**

Dicatat sebagai satu nomor, karena obatnya sama untuk seluruh tindakan: baris wewenang ditulis di PRD-10 lebih dulu, lalu kapabilitasnya di-seed. Rencana awal menyebut empat tindakan. Pengunggahan Draft Konfirmasi final (SCR-G12) ditemukan saat penulisan, dan dimasukkan ke sini karena bentuknya sama.

**Yang perlu diputuskan pemilik proyek**

Siapa berwenang atas kelima tindakan. Wewenang itu ditulis sebagai baris di `docs/prd/10-multi-tenant-user-akses.md` lebih dulu, lalu §7 diselaraskan di sesi 8. Khusus SCR-G13: apakah Bendahara memperoleh wewenang mencatat pembayaran.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-39), lihat §8 · Sisi dokumen di luar Blueprint selesai 16 September 2026: `docs/prd/10-multi-tenant-user-akses.md` (enam baris tindakan baru), `docs/prd/05-pemindahan-aset.md`, `docs/prd/07-mitra-po-pemeliharaan.md`. Seed kapabilitas menyusul di branch tersendiri. Tetap terbuka sampai Blueprint ditulis ulang sesi 8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35) · Nilai tabel akses untuk SCR-G15 menunggu PRD-10 — dicatat sebagai U-96

---

### U-86 — §7 tidak merender Pinjam Antar Tenant bagi Sarpras

**Tingkat:** Major · **Urgensi Fase:** Nanti · **Sesi:** 7 · **Status:** `Ditutup` · **Lintas-seksi:** sesi 8

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| MRD v9.5 BR-155, baris 526 | "Pinjam Antar Tenant (BR-144) dicatat melalui mekanisme Peminjaman Sementara (BR-131 s/d BR-135). Tenant tujuan dicatat sebagai entry Master Peminjam … Tidak ada tabel data baru" |
| MRD v9.5 Section 8, baris 2893 | "Catat peminjaman & pengembalian" — Admin ✓, Inventaris ✓, **Sarpras ✓** |
| MRD v9.5 Section 8, baris 2902 | "Hibah antar tenant" — Admin ✓, Inventaris ✓, Sarpras – |
| `database/seeders/RolePermissionSeeder.php` | `asset.loan.record` diberikan kepada `admin`, `inventaris`, `sarpras`. `asset.grant.inter-tenant` kepada `admin`, `inventaris` |
| Blueprint §7, baris 648 | "SCR-F07 Pinjam Antar Tenant — ✓ ✓ — — — — —" |
| Blueprint §7, SCR-F04 dan SCR-F06 | Sarpras ✓ |
| Blueprint §3, simpul 5.5 | "Antar Tenant (Pinjam · Hibah)" |
| Blueprint §7, AC-01 s/d AC-07 | Tidak ada catatan untuk sel ini |

**Kutipan**

> SCR-F07 | Pinjam Antar Tenant | ✓ | ✓ | — | — | — | — | —

**Akibat**

§7 memperlakukan pinjam antar tenant seperti hibah antar tenant, dengan Sarpras `—` pada keduanya. Matriks justru menaruh keduanya di baris yang berbeda, dan aturan pinjam antar tenant menyatakan pencatatannya memakai mekanisme peminjaman biasa. Akibatnya, Sarpras yang boleh meminjamkan aset ke Peminjam mana pun lewat SCR-F04 tidak dapat membuka layar untuk meminjamkan ke tenant lain.

Karena SCR-F08 juga `—` bagi Sarpras, penyusun menu yang membaca §7 akan menghapus seluruh simpul 5.5 dari sidebar Sarpras.

Temuan ini bersebelahan dengan **U-43**, yang mencatat bahwa SCR-F07 memisahkan tenant tujuan dari Peminjam. Bila U-43 diselesaikan dengan meleburkan SCR-F07 ke SCR-F04, sel ini ikut hilang. Keduanya dipisah (keputusan G-3) karena obat temuan ini hanya satu sel §7, sedangkan obat U-43 bentuk layarnya.

**Yang perlu diputuskan pemilik proyek**

Tidak ada keputusan requirement. Matriks dan aturan pinjam antar tenant sudah menjawab. Sesi 8 mengganti sel Sarpras pada SCR-F07 menjadi ✓, kecuali U-43 lebih dulu memutuskan SCR-F07 dilebur ke SCR-F04.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-31), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-87 — Aturan "galat selalu memblokir" bertentangan dengan galat sebagian

**Tingkat:** Minor · **Urgensi Fase:** Nanti · **Sesi:** 7 · **Status:** `Ditutup` · **Lintas-seksi:** sesi 8

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §9.3, S-03, baris 946 | "Warning tidak pernah memblokir; **error selalu memblokir**. Keduanya tidak boleh memakai bentuk visual yang sama" |
| Blueprint §9.1, ST-P6 Error | "Proses gagal seluruhnya + alasan; **tidak ada perubahan separuh jalan**" |
| Blueprint §9.2, SCR-C06, baris 872 | ST-P6. "Error per baris wajib ditampilkan beserta alasannya; baris gagal tidak dipaksa masuk" |
| Blueprint §6 UF-04 | "Hasil validasi → baris lolos \| baris gagal + alasan … Konfirmasi → aset masuk" |
| Blueprint §9.2, SCR-F03, baris 888 | ST-P2 + ST-P6. "**Error sebagian**: daftar aset yang ditolak beserta alasannya, aset lain tetap diproses" |
| Blueprint §9.2, SCR-C07, baris 873 | "Error khusus: OCR gagal → form kosong siap isi manual, **bukan halaman galat**" |
| MRD v9.5 NFR-15 | "baris gagal dilaporkan dan ditolak, tidak dipaksa masuk" |
| `docs/design/FOUNDATION.md` | Mengulang S-03, dan menyediakan bentuk "Error (memblokir)" serta "Warning (lunak)" |

**Kutipan**

> Error sebagian: daftar aset yang ditolak beserta alasannya, aset lain tetap diproses

**Akibat**

S-03 berbunyi mutlak, tetapi tiga baris §9.2 memuat galat yang tidak memblokir seluruh proses:

- **SCR-C06 Impor Excel dan SCR-F03 Pemindahan Massal.** Galat menolak butir yang bermasalah, sedangkan butir lain tetap jalan. Keduanya memakai ST-P6, dan ST-P6 menyatakan "tidak ada perubahan separuh jalan". Jadi kedua baris itu bertentangan dengan pola yang mereka pakai sendiri, kecuali bila "gagal seluruhnya" dibaca sebagai kegagalan teknis. Bacaan itu tidak ditulis.
- **SCR-C07 OCR.** Kegagalan sistem justru dialihkan ke jalur manual, dan layarnya tegas "bukan halaman galat". Label "Error" di sini menamai sesuatu yang tidak memblokir.

Bila S-03 dibaca harfiah, pembangun akan menghentikan seluruh impor karena satu baris gagal. Itu bertentangan dengan aturan integritas impor MRD, yang meminta baris gagal ditolak, bukan seluruh impor dibatalkan.

**U-48** (baris SCR-G14) tetap sendiri, karena di sana yang keliru adalah menyebut keadaan normal sebagai galat. Di sini yang keliru rumusan aturan dan polanya (keputusan G-4).

**Yang perlu diputuskan pemilik proyek**

Tidak ada keputusan requirement. Sesi 8 merumuskan dua hal:

- S-03 menjadi "galat memblokir butir yang bersangkutan".
- ST-P6 membedakan penolakan per butir dari kegagalan proses.

Bentuk visualnya tetap dari `FOUNDATION.md`, tanpa warna baru.

**Catatan Penutupan:** Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-88 — Penelusuran layar ke FR dan cakupan terbaliknya tidak saling cocok

**Tingkat:** Minor · **Urgensi Fase:** Nanti · **Sesi:** 7 · **Status:** `Ditutup` · **Lintas-seksi:** sesi 8

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §10.1 | 84 baris. Setelah rujukan rentang dan daftar dimekarkan: **163** pasangan layar–FR |
| Blueprint §10.2, judul | "Cakupan Terbalik — FR ke Screen" |
| Blueprint §10.2 | 21 baris. Setelah dimekarkan: **112** pasangan layar–FR |

**Kutipan**

> 10.2 Cakupan Terbalik — FR ke Screen

**Akibat**

Pasangan yang dicatat di satu arah tetapi tidak di arah lain. Dihitung dengan skrip yang memekarkan bentuk `SCR-E01–E07`, `SCR-L01, L02, L03`, dan sejenisnya.

| FR | Hanya di §10.1 | Hanya di §10.2 |
|---|---|---|
| FR-01 Master Kategori | C04, L13 | — |
| FR-03 Lokasi & Ruangan | D02, I08 | E07 |
| FR-04 Penomoran | C04, E02 | — |
| FR-05 Perolehan | B02, C01, C03, C11, N03, N04 | — |
| FR-06 QR Code | E03 | — |
| FR-07 Item Anak | C03, N03, N04 | — |
| FR-08 Penanda Aset | C01, C03 | C04 |
| FR-09 Siklus Hidup | C03 | — |
| FR-10 Pemindahan | L08, N03, N04 | — |
| FR-11 Mitra/Donatur/Peminjam | F04, F05, F06 | — |
| FR-13 Purchase Order | G04, G05 | — |
| FR-14 Sesi Kerja Vendor | G12 | — |
| FR-15 Usulan Status | B02 | — |
| FR-16 Audit | B02 | — |
| FR-17 Penyusutan | C11, L12 | — |
| FR-18 Dashboard | G01, K01 | — |
| FR-19 Laporan & Dokumen | E07, F08, G07, G08, G12, I14, J02, J03, J04 | — (ditulis "+ screen cetak terkait", tanpa nama; lihat U-81) |
| FR-20 Master Status | C01, C14, J01 | — |
| FR-21 Pengguna & Akses | A01, A04, A05, A06, A07, N03, N04 | — |

Totalnya **53** pasangan hanya di §10.1 dan **2** hanya di §10.2. FR-02 dan FR-12 cocok penuh.

Judul "Cakupan Terbalik" membuat pembaca menganggap §10.2 kebalikan §10.1. Ternyata §10.2 daftar pembawa utama tanpa aturan pemilihan yang tertulis. Klaim "Penuh" di kolom Cakupan berdiri di atas daftar yang tidak lengkap. Dua pasangan juga salah arah: SCR-C04 pada FR-08 dan SCR-E07 pada FR-03 hanya ada di §10.2, jadi baris §10.1 kedua layar itu kekurangan FR.

**Keputusan pemilik proyek — 16 September 2026 (G-6)**

Satu nomor dengan tabel lengkap. Obatnya satu dan mekanis.

**Yang perlu diputuskan pemilik proyek**

Tidak ada keputusan requirement. Sesi 8 mengerjakan tiga hal:

1. Membangkitkan §10.2 dari §10.1, bukan menulisnya terpisah.
2. Melengkapi baris §10.1 SCR-C04 dan SCR-E07.
3. Menilai ulang klaim "Penuh" per FR terhadap temuan yang sudah tercatat: U-47, U-57, U-60, U-66, U-76, U-79, U-81, dan U-82.

**Catatan Penutupan:** Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-89 — Nilai "baca saja" dan "tidak dirender" di §7 tidak punya sumber kapabilitas

**Tingkat:** Major · **Urgensi Fase:** **Sekarang** · **Sesi:** 7 · **Status:** `Ditutup` · **Lintas-seksi:** — (perbaikannya di luar Blueprint)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| `docs/adr/0003-laravel-native-tenant-rbac.md` (Accepted) | "Matriks akses tiga-nilai (UIB §7) dipetakan langsung ke perilaku: ✓ = screen + aksi mutasi dirender · L = screen dirender, aksi mutasi tidak dirender · — = screen dan entri menu tidak dirender sama sekali" |
| ADR-0003, butir yang sama | "Ability adalah domain capability, bukan screen ID — contoh: `asset.view`, `audit.execute`, `po.upload-signed`" |
| `docs/architecture/database-schema.md`, baris 110, 145, 412 | Contoh kode kapabilitas: `asset.view` |
| `database/seeders/PermissionSeeder.php` | "Kapabilitas domain, satu baris per baris matriks kewenangan". 36 kode. Satu-satunya kapabilitas lihat adalah `dashboard.view`. `asset.view` tidak ada |
| `database/seeders/RolePermissionSeeder.php` | `bendahara` dan `sekretariat`: hanya `dashboard.view` dan `report.export` |
| MRD v9.5 Section 8 dan PRD-10 | Seluruh baris adalah aksi. Satu-satunya baris lihat: "Lihat Dashboard" |
| `docs/ROADMAP.md` §20 | "2.9 Application Shell — Termasuk `MenuBuilder` (ADR-0003)" |
| Blueprint §7, hitungan per kolom (100 baris, rentang dihitung satu) | Bendahara: 11 ✓, 31 `L`, 58 `—`. Sekretariat: 9 ✓, 29 `L`, 62 `—`. Romo: 12 ✓, 25 `L`, 63 `—` |
| Blueprint §7, contoh | SCR-C01 Bendahara `L`, SCR-C02 Bendahara `—` · SCR-J02 Romo `L`, SCR-J01 Romo `—` · SCR-L07 Auditor `L`, SCR-L10 Auditor `—` |

**Kutipan**

> Ability adalah domain capability, bukan screen ID — contoh: `asset.view`, `audit.execute`, `po.upload-signed`

**Akibat**

Penyusun menu di checkpoint 2.9 harus memutuskan, per role dan per layar, apakah layar dirender (✓ atau `L`) atau tidak (`—`).

- **Bagi layar yang punya aksi**, kapabilitas menjawab pertanyaan ✓. Keputusan D-8 sudah menjelaskan penyaringannya.
- **Bagi role yang tidak punya kapabilitas mutasi di suatu layar**, satu-satunya pembeda `L` dari `—` adalah §7 itu sendiri. Ini berlaku bagi Bendahara, Sekretariat, dan Romo di hampir seluruh layar. Bendahara memegang dua kapabilitas, tetapi §7 merender 31 layar baca-saja baginya dan menyembunyikan 58 layar lain. Tidak ada satu pun kapabilitas di repositori yang membedakan kedua kelompok itu.

Tiga dokumen menarik ke arah yang berbeda:

1. **ADR-0003** memetakan ketiga nilai §7 langsung ke perilaku, dan contohnya (`asset.view`) mengandaikan kapabilitas lihat memang ada.
2. **Seed checkpoint 2.2** mengikuti matriks satu-lawan-satu, dan matriks tidak punya baris lihat. Jadi `asset.view` tidak pernah lahir.
3. **ADR-0003 juga menyatakan kapabilitas bukan ID layar.** Membaca §7 langsung sebagai tabel visibilitas per layar berarti memetakan role ke ID layar, dan itu yang ADR hendak hindari.

Ada juga pertanyaan dari sisi Blueprint. Nilai `L` dan `—` menetapkan siapa boleh **melihat** apa, sedangkan MRD tidak menetapkannya kecuali untuk dashboard. §0 Blueprint menyatakan dirinya tidak menambah aturan. Jadi `L` dan `—` hanya sah bila dianggap turunan wajar dari persona §1. Namun U-05 sudah membuktikan §1 tidak dapat dipegang sebagai sumber aturan wewenang.

Pertentangan ini **dilaporkan, tidak diselesaikan** (ROADMAP §22). ADR-0003 berstatus Accepted dan tidak dibuka ulang. Yang dibutuhkan adalah keputusan tentang sumber, bukan perubahan arsitektur.

**Keputusan pemilik proyek — 16 September 2026 (G-9)**

Pilihan (a): **kapabilitas lihat per modul ditambahkan ke matriks kewenangan di `docs/prd/10-multi-tenant-user-akses.md`, lalu di-seed**, sejalan dengan contoh `asset.view` di ADR-0003. Penyusun menu membedakan "baca saja" dari "disembunyikan" lewat kapabilitas itu, bukan dengan membaca tabel akses per nomor layar.

Alasannya: mekanismenya sudah ada (kapabilitas dihitung ulang setiap permintaan dan disambungkan ke Gate), dan prinsip "kapabilitas bukan nomor layar" di ADR-0003 tetap utuh, sehingga ADR tidak perlu diberi klarifikasi.

Konsekuensi yang disengaja:

- PRD-10 memperoleh baris lihat per modul.
- Seed kapabilitas dan pemetaan role ikut bertambah, jadi angka pemeriksa matriks di `CLAUDE.md` (36 kapabilitas, 88 pemetaan) akan berubah.
- Nilai `L` dan `—` di §7 ditulis ulang sesi 8 agar sesuai baris lihat itu.

Temuan tetap `Terbuka` dan berurgensi `Sekarang`, karena perubahan PRD-10 dan seed harus selesai **sebelum** penyusun menu checkpoint 2.9 ditulis. Perubahan itu di luar batas audit dan bukan jatah sesi 7.

**Yang perlu diputuskan pemilik proyek**

Sebelum penyusun menu checkpoint 2.9 ditulis:

1. Dari mana penyusun menu mengetahui `L` versus `—`. Pilihan yang terlihat:
   - (a) Kapabilitas lihat per modul ditambahkan ke matriks PRD-10 lalu di-seed, sejalan dengan contoh `asset.view` di ADR-0003.
   - (b) §7 dinyatakan sumber resmi visibilitas layar dan dibaca penyusun menu apa adanya. Pilihan ini membutuhkan klarifikasi bertanggal di ADR-0003, karena menyentuh kalimat "bukan screen ID".
   - (c) Pilihan lain dari pemilik proyek.
2. Apakah nilai `L` dan `—` di §7 perlu dasar tertulis di PRD-10, atau cukup dinyatakan keputusan antarmuka.

**Catatan Penutupan:** Diputuskan 16 September 2026 (G-9): kapabilitas lihat per modul ditambahkan ke matriks PRD-10 lalu di-seed; wajib selesai sebelum checkpoint 2.9. Belum ditutup: PRD-10 dan seed belum diubah, §7 ditulis ulang sesi 8 · Sisi dokumen di luar Blueprint selesai 16 September 2026: `docs/prd/10-multi-tenant-user-akses.md` § Kapabilitas Lihat per Modul; `docs/adr/0003-laravel-native-tenant-rbac.md` § Klarifikasi 16 September 2026. **Seed kapabilitas menyusul di branch tersendiri; checkpoint 2.9 tetap menunggu seed itu**. Tetap terbuka sampai Blueprint ditulis ulang sesi 8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-90 — Empat alur memuat langkah tanpa ID layar

**Tingkat:** Minor · **Urgensi Fase:** Nanti · **Sesi:** 7 · **Status:** `Ditutup` · **Lintas-seksi:** sesi 8

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §6, kalimat pembuka, baris 489 | "Empat belas alur berikut adalah alur yang menentukan bentuk screen. **Setiap langkah menyebut ID screen.**" |
| Blueprint §6 UF-06, baris 535 | "lewat tenggat: **notifikasi** + masuk SCR-F05 sebagai terlambat". SCR-N03 tidak disebut |
| Blueprint §6 UF-07, baris 543 | "→ **tenant tujuan mencatat aset baru** bernomor baru yang tertaut ke nomor lama" |
| Blueprint §6 UF-10, baris 567 | "tindakan nyata: Penghapusan (UF-12) / Pemindahan (UF-05) / **Penggantian**". Tidak ada SCR-J05 maupun nomor alur |
| Blueprint §6 UF-11, baris 575 | "**kondisi berbeda** → temuan dicatat DULU, status diperbarui setelahnya" · "**Aset sedang dipinjamkan**: dikecualikan dari scan namun WAJIB ditandai auditor" |
| MRD v9.5 BR-145 dan BR-175 | Hibah antar tenant: tenant tujuan menerbitkan nomor baru yang tertaut ke nomor lama, dan setiap perpindahan tercatat di Buku Perpindahan Antar Tenant |

**Kutipan**

> Empat belas alur berikut adalah alur yang menentukan bentuk screen. Setiap langkah menyebut ID screen.

**Akibat**

Janji pembuka §6 tidak ditepati di empat alur. Dua langkah paling berat:

- **UF-07, pencatatan di tenant tujuan.** Langkah ini menentukan tautan nomor lama ke nomor baru dan menutup entri Buku Perpindahan (U-42). Tidak ada yang menyatakan apakah langkah ini memakai SCR-C04 Input Tunggal biasa, dengan penaut nomor lama yang tidak ada di elemen SCR-C04, atau layar tersendiri.
- **UF-11, kondisi berbeda.** Urutan wajib skenario kelima (temuan dulu, status sesudahnya) sudah diputuskan lewat kunci pada tombol Ubah Status di SCR-I05 (D-7). Alurnya tetap tidak menunjuk layar itu.

Dua langkah tanpa ID lain sudah punya nomor, jadi tidak diulang di sini: barang fisik tidak terdaftar di UF-11 (U-57), dan perpindahan status PO di UF-08 (U-47).

**Yang perlu diputuskan pemilik proyek**

Satu hal: di layar mana tenant tujuan mencatat aset hasil hibah. Pertanyaan ini sebaiknya dijawab bersama U-42. Sisanya mekanis dan dikerjakan sesi 8.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-33), lihat §8 · Sisi dokumen di luar Blueprint selesai 16 September 2026: `docs/prd/05-pemindahan-aset.md` § Terima Hibah di Tenant Tujuan. Tetap terbuka sampai Blueprint ditulis ulang sesi 8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-91 — Dua layar tidak punya jalan masuk bagi role yang berwenang

**Tingkat:** Major · **Urgensi Fase:** Nanti · **Sesi:** 7 · **Status:** `Ditutup` · **Lintas-seksi:** sesi 8

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §5, SCR-F09, baris 348 | "Koreksi Pemindahan — Membatalkan pemindahan keliru — **Pilih baris riwayat**; field alasan pembatalan wajib; penegasan …" |
| Blueprint §5, SCR-F01, baris 340 | Tabel dan filter. Tidak ada tombol Koreksi |
| Blueprint §9.3, S-04 | "Screen append-only (… SCR-F01 …) tidak boleh memiliki tombol ubah maupun hapus dalam keadaan apa pun" |
| Blueprint §3, simpul 5 | 5.1 Riwayat · 5.2 Permanen · 5.3 Massal · 5.4 Peminjaman Aktif · 5.5 Antar Tenant. Tidak ada Koreksi |
| Blueprint §6 | SCR-F09 tidak disebut di alur mana pun |
| Blueprint §7, SCR-F09 | Admin, Inventaris, Sarpras ✓ |
| Blueprint §5, SCR-L04, baris 447 | "Form Jenis Barang … **wewenang Admin & Inventaris**" |
| Blueprint §5, SCR-L01, baris 444 | "**tombol Tambah pada tiap level**" |
| Blueprint §7 | SCR-L01: Inventaris `L`. SCR-L04: Inventaris ✓ |
| Blueprint §5, SCR-C04 | "dropdown Kategori → Sub-kategori → Jenis Barang bertingkat", tanpa tombol tambah Jenis Barang |
| Blueprint §2, P-02 Inventaris | Delapan tugas. SCR-L04 tidak ada |
| MRD v9.5 Section 8, baris 2803 | "Tambah master Jenis Barang" — Admin ✓, Inventaris ✓ |

**Kutipan**

> SCR-F09 | Koreksi Pemindahan | Membatalkan pemindahan keliru | Pilih baris riwayat; field alasan pembatalan wajib

**Akibat**

- **SCR-F09 tidak dapat dicapai siapa pun.** Ini satu-satunya jalan untuk membetulkan pemindahan yang keliru. Elemennya dimulai dengan "pilih baris riwayat", jadi pintu yang wajar adalah tombol pada baris SCR-F01. Tetapi S-04 melarang tombol ubah maupun hapus di SCR-F01 "dalam keadaan apa pun". Blueprint tidak menyatakan apakah tombol yang **membuat baris pembatalan** termasuk "ubah". Pohon navigasi tidak punya simpulnya, dan tidak ada alur yang menyebutnya.
- **SCR-L04 tidak dapat dicapai Inventaris.** Inventaris berwenang menambah Jenis Barang menurut matriks dan §7. Satu-satunya pintu yang tertulis adalah tombol Tambah di SCR-L01. Menurut D-8, nilai `L` pada SCR-L01 berarti tanpa tombol aksi. SCR-C04 tidak menyediakan tambah langsung dari dropdown. Hasilnya, Inventaris berwenang tetapi tidak dapat sampai ke layarnya.

Keluarganya sama dengan **U-84** (SCR-N04) dan **U-72** (SCR-M05). Ditemukan saat menghitung jalan masuk seluruh layar dari sisi §6 (keputusan G-7).

**Yang perlu diputuskan pemilik proyek**

1. **SCR-F09.** Pilihannya: tombol Koreksi per baris di SCR-F01, disertai pengecualian tertulis pada S-04 bahwa membuat baris pembatalan bukan tindakan ubah, atau anak simpul sendiri di bawah simpul 5.
2. **SCR-L04 bagi Inventaris.** Pilihannya: SCR-L01 bernilai ✓ bagi Inventaris khusus untuk tombol tambah di tingkat Jenis Barang, atau tombol tambah Jenis Barang di dropdown SCR-C04.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-34), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-92 — Dua keadaan peringatan memakai ambang yang tidak pernah ditetapkan

**Tingkat:** Minor · **Urgensi Fase:** Nanti · **Sesi:** 7 · **Status:** `Ditutup` · **Lintas-seksi:** sesi 8

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §9.2, SCR-G03, baris 895 | "Warning: PO berstatus Terbit yang belum ada sesi kerja **setelah sekian lama**" |
| Blueprint §9.2, SCR-I03, baris 906 | "Warning: ruangan belum diaudit **menjelang akhir periode**" |
| Blueprint §5, SCR-I01 | Kolom: "nama periode, tanggal buka, status (Berjalan/Ditutup), …". Tidak ada tanggal akhir |
| MRD v9.5 FR-16, tabel Alur Proses tahap 1 dan 10 | Periode dibuka dengan memilih ruangan wajib, dan ditutup setelah seluruh ruangan selesai **dan** seluruh temuan tertutup |
| `docs/prd/09-audit-stock-opname.md`, BR-76 dan BR-92 | Sama. Tidak ada tanggal akhir periode |
| MRD v9.5 dan `docs/prd/07-mitra-po-pemeliharaan.md` | Tidak ada batas waktu bagi PO Terbit yang belum punya sesi kerja. Dicari dengan `grep` |
| Pembanding, Blueprint §9.2 SCR-C02 | "Warning: draft menggantung >1 bulan", yang punya dasar di aturan draft menggantung MRD |

**Kutipan**

> SCR-I03 | ST-P1 | Warning: ruangan belum diaudit menjelang akhir periode

**Akibat**

- **"Sekian lama" tidak punya angka.** Pembangun harus menentukan sendiri berapa hari.
- **"Menjelang akhir periode" mengandaikan tanggal akhir yang tidak ada.** Periode stock opname ditutup karena prasyaratnya terpenuhi, bukan karena kalender. Layar daftar periode pun hanya memuat tanggal buka. Jadi peringatan ini tidak dapat dihitung tanpa menambah kolom yang tidak ada di MRD.

Keduanya berupa peringatan yang tidak memblokir, jadi pekerjaan layar tidak berhenti. Tetapi keduanya menambah aturan, dan itu dilarang §0 Blueprint.

**Yang perlu diputuskan pemilik proyek**

Kedua peringatan dihapus, atau ambangnya dinaikkan ke PRD lebih dulu. Untuk SCR-G03 tempatnya PRD-07. Untuk SCR-I03 tempatnya PRD-09, dan itu berarti periode memperoleh tanggal rencana selesai.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-42), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-93 — Aturan "empty state menyebut langkah berikutnya" tidak dipenuhi empat pola

**Tingkat:** Minor · **Urgensi Fase:** **Sekarang** · **Sesi:** 7 · **Status:** `Ditutup` · **Lintas-seksi:** sesi 8

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §9.3, S-02, baris 945 | "**Setiap** empty state menyebutkan langkah berikutnya, bukan sekadar 'Tidak ada data'" |
| Blueprint §9.1, ST-P4 Empty | "Per tab: 'Belum ada Item Anak', 'Belum ada riwayat pemeliharaan', 'Jadwal pemeliharaan belum diisi'" |
| Blueprint §9.1, ST-P5 Empty, baris 822 | "Belum ada berkas terunggah" |
| Blueprint §9.1, ST-P6 Empty | "Tidak ada baris yang memenuhi syarat untuk diproses" |
| Blueprint §9.1, ST-P7 Empty | "Belum ada aset dikerjakan pada sesi ini" |
| Blueprint §9.2, "Empty positif" | SCR-B02 "Tidak ada pekerjaan tergantung" · SCR-C02 "Tidak ada draft tertunda" · SCR-G10 "tidak ada usulan menunggu" · SCR-I11 "tidak ada temuan terbuka" · SCR-N03 "tidak ada notifikasi baru" |
| Pembanding yang memenuhi | ST-P1 (ajakan membuat data pertama + tombol aksi, atau Reset Filter) · ST-P3 ("petunjuk singkat") · SCR-A02 ("Hubungi Admin untuk mendapatkan akses") · SCR-C15 dan SCR-G01 ("Empty bermakna") |
| `docs/ROADMAP.md` §20 | "2.12 Tugas Saya" di fase berjalan |

**Kutipan**

> S-02 | Setiap empty state menyebutkan langkah berikutnya, bukan sekadar "Tidak ada data"

**Akibat**

S-02 berbunyi mutlak, tetapi empat dari tujuh pola memberi kalimat "belum ada" atau "tidak ada" polos, persis bentuk yang S-02 larang.

"Empty positif" muncul lima kali di §9.2, tetapi tidak didefinisikan di §9.1 dan tidak dikecualikan S-02. Padahal jenis ini sah: layar yang kosong karena pekerjaan sudah beres memang tidak punya langkah berikutnya.

Urgensinya `Sekarang`. SCR-B02 Tugas Saya dibangun di checkpoint 2.12, dan barisnya memakai Empty positif. Pembangunnya harus memilih antara S-02 dan baris §9.2-nya sendiri.

**Yang perlu diputuskan pemilik proyek**

Tidak ada keputusan requirement. Sesi 8 mengerjakan dua hal:

- Mendefinisikan "Empty positif" di §9.1 dan menyatakannya sebagai pengecualian S-02.
- Melengkapi keempat pola dengan langkah berikutnya.

Bagi checkpoint 2.12, baris §9.2 SCR-B02 yang ada dapat dipakai apa adanya.

**Catatan Penutupan:** Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-94 — Pemilihan Tenant dan Tenant Switcher memakai pola daftar yang tidak cocok

**Tingkat:** Minor · **Urgensi Fase:** **Sekarang** · **Sesi:** 7 · **Status:** `Ditutup` · **Lintas-seksi:** sesi 8

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §9.2, SCR-A02, baris 863 | Pola ST-P1. "Empty kritis: pengguna tidak memiliki role di tenant mana pun → pesan 'Hubungi Admin untuk mendapatkan akses'" |
| Blueprint §9.2, SCR-A03, baris 864 | Pola ST-P1. "Warning: konfirmasi kehilangan pekerjaan berjalan. Disabled: tenant aktif tidak dapat dipilih ulang" |
| Blueprint §9.1, ST-P1 Success, baris 775 | "Notifikasi singkat setelah aksi + baris terkait disorot sesaat" |
| Blueprint §9.1, ST-P1 Empty | "belum ada data sama sekali (ajakan membuat data pertama + tombol aksi) dan hasil filter kosong (ajakan melonggarkan filter + tombol Reset Filter)" |
| Blueprint §4.3, N-02 | "selalu mengembalikan pengguna ke Dashboard tenant baru — tidak pernah bertahan di screen yang sama" |
| Blueprint §6 UF-01 | "SCR-A02 Pemilihan Tenant → SCR-B01 Dashboard" · "SCR-A03 → konfirmasi → SCR-B01 tenant baru" |
| Blueprint §5, SCR-A03 | "**Panel/overlay**; tenant aktif ditandai jelas; … tombol Batal & Pindah" |
| Blueprint §4.1, Top Bar tengah | "Bila pengguna hanya punya satu tenant, indikator tetap tampil tetapi tidak dapat diklik" |
| Blueprint §9.2, layar konfirmasi lain | SCR-C09, SCR-I10, SCR-M04 dipetakan ke ST-P2 (form), yang Success-nya "halaman hasil dengan ringkasan". SCR-F10 tanpa baris (U-38, U-45) |
| `docs/ROADMAP.md` §20 | 2.6 Tenant Selection dan 2.7 Tenant Switcher, keduanya di fase berjalan |

**Kutipan**

> Success | Notifikasi singkat setelah aksi + baris terkait disorot sesaat

**Akibat**

Kedua layar selesai dengan **berpindah ke Dashboard**. Jadi keadaan Success ST-P1, yaitu tetap di layar dengan baris yang disorot, tidak pernah terjadi. Keadaan Empty ST-P1 juga tidak berlaku:

- SCR-A02 punya Empty kritisnya sendiri. Tidak ada data yang dapat dibuat pengguna, dan tidak ada filter.
- SCR-A03 tidak pernah kosong, karena pengguna bertenant tunggal tidak dapat membukanya.

SCR-A03 sebuah panel atau overlay yang berujung pada konfirmasi, dan §9.1 tidak punya pola untuk jenis layar itu. Layar konfirmasi lain dipetakan ke pola form, yang keadaan Success-nya juga kurang pas, dan SCR-F10 bahkan tidak punya baris. Inilah **jenis layar kedelapan** yang ditanyakan sesi ini: panel dan konfirmasi. Jenis lain yang tidak punya pola sudah tercatat, yaitu halaman pesan 403 dan 404 (U-20) serta layar hanya-tambah (U-39, U-68, U-71).

Urgensinya `Sekarang`, karena SCR-A02 dibangun di checkpoint 2.6 dan SCR-A03 di checkpoint 2.7.

**Yang perlu diputuskan pemilik proyek**

Tidak ada keputusan requirement. Sesi 8 memilih antara pola kedelapan "Panel / Konfirmasi", atau baris §9.2 SCR-A02 dan SCR-A03 yang menimpa keadaan Success dan Empty ST-P1.

Bagi checkpoint 2.6 dan 2.7, bacaan yang tidak mengarang aturan sudah tersedia: Success mengikuti N-02 dan UF-01 (pindah ke Dashboard), dan Empty SCR-A02 mengikuti baris §9.2-nya sendiri.

**Catatan Penutupan:** Diputuskan 16 September 2026 sebelum sesi 8 (H-6), lihat §8 · Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)

---

### U-95 — Tabel aturan non-fungsional berdampak antarmuka tidak sejalan dengan §10.1

**Tingkat:** Minor · **Urgensi Fase:** Nanti · **Sesi:** 7 · **Status:** `Ditutup` · **Lintas-seksi:** sesi 8

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| MRD v9.5 Section 5, tabel di `.docx` | Enam belas aturan non-fungsional, NFR-01 s/d NFR-16 (baris 2351–2413) |
| Blueprint §10.3 | Tiga belas baris. NFR-07, NFR-08, dan NFR-09 tidak ada |
| Blueprint §10.1, kolom BR/NFR | Menyebut NFR pada sejumlah layar |

**Kutipan**

> 10.3 NFR yang Berdampak Langsung ke UI

**Akibat**

**(a) Selisih §10.1 dan §10.3**, dihitung dengan skrip:

| Hanya di §10.1 | Hanya di §10.3 |
|---|---|
| SCR-C07 — NFR-09 · SCR-C11 — NFR-13 · SCR-I12 — NFR-12 · SCR-K03 — NFR-14 · SCR-N03 — NFR-10 | SCR-C05 — NFR-01, NFR-02 · SCR-C06 — NFR-02 · SCR-C08 — NFR-16 · SCR-C11 — NFR-01 · SCR-H04 — NFR-03 · SCR-L01, L02, L03, L05, L09 — NFR-01 |

**(b) Layar yang elemen §5-nya jelas terdampak, tetapi tidak disebut di kedua tabel**

| Aturan | Layar | Dasar di §5 |
|---|---|---|
| NFR-02 (tahun perolehan divalidasi rentang 1950 s/d tahun berjalan) | SCR-C11 | "Form sama dengan SCR-C04 langkah 2–4", dan langkah 2 memuat tanggal perolehan |
| NFR-03 (foto aset dan foto pemeliharaan dikompresi otomatis) | SCR-G02, SCR-C05 | "foto opsional" · "satu foto dapat dipakai seluruh unit" |
| NFR-06 (penomoran aman dari tabrakan) | SCR-C02, SCR-C05 | Tombol Finalkan per baris · "akan terbit N nomor aset" |
| NFR-11 (penutupan periode dicegah sampai prasyarat terpenuhi) | SCR-I03 | "tombol Tutup Periode", dan §9.2 "Disabled beralasan: tombol Tutup Periode" |
| NFR-13 (riwayat penyusutan tidak ditimpa) | SCR-C03 | Tab Riwayat Penyusutan |

**(c) Tiga aturan yang tidak punya baris di §10.3**

- NFR-07 (portabilitas penyimpanan) dan NFR-08 (partisi tabel riwayat per tahun) adalah urusan infrastruktur, dan ketiadaannya **bukan** temuan.
- NFR-09 (OCR memakai pustaka sumber terbuka) ditelusuri §10.1 ke SCR-C07, tetapi tidak dimuat §10.3. Dampaknya ke antarmuka tidak langsung: mutu OCR yang terbatas diimbangi peringatan tetap "Hasil OCR wajib dikonfirmasi". Ini dicatat sebagai selisih, bukan lubang.

**(d) Nama.** Ketiga belas nama sama dengan nama resmi MRD, kecuali NFR-10. Nama itu sudah tercatat di U-83.

**Yang perlu diputuskan pemilik proyek**

Tidak ada keputusan requirement. Sesi 8 menyelaraskan §10.3 dengan §10.1 dan elemen §5, bersamaan dengan pembangkitan ulang §10.2 (U-88).

**Catatan Penutupan:** Ditutup 21 September 2026 lewat penulisan ulang Blueprint v2.0 (`docs/design/UI_BLUEPRINT.md`, sesi 8, issue #35)


### U-96 — Tiga layar baru Blueprint v2.0 belum punya kapabilitas di PRD-10

**Tingkat:** Major · **Urgensi Fase:** `Nanti` · **Sesi:** 8 · **Status:** `Terbuka` · **Lintas-seksi:** —

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| `docs/prd/10-multi-tenant-user-akses.md` § Kapabilitas Lihat per Modul | Lima belas kapabilitas lihat, masing-masing menyebut nama layar yang dibukanya. SCR-F11 Buku Perpindahan Antar Tenant dan SCR-J03 Cetak BA Penghapusan tidak disebut pada satu pun di antaranya |
| `docs/prd/10-multi-tenant-user-akses.md` § Matriks Kewenangan | Tidak ada baris untuk membatalkan PO |
| `docs/prd/07-mitra-po-pemeliharaan.md` FR-13 | "Dibatalkan — PO dibatalkan sebelum/selama pengerjaan", tanpa menyebut siapa yang berwenang |
| Blueprint v2.0 §7 | Nilai bertanda † pada SCR-F11, SCR-J03, SCR-G15, dan SCR-G06 |

**Akibat**

Tabel akses §7 Blueprint v2.0 dibangkitkan dari PRD-10. Empat sel karena itu tidak punya sumber: dua layar baca tanpa kapabilitas lihat, dan satu tindakan tanpa baris kewenangan yang juga menyalakan tombol Batalkan PO di SCR-G06. Tanpa sumber itu, penyusun menu dan Policy tidak punya dasar memutuskan siapa melihat dan siapa boleh menekan.

SCR-J03 kasusnya paling ringan: nilai lama Blueprint v1.1 persis sama dengan kapabilitas lihat Penghapusan, jadi yang kurang hanya nama layarnya di daftar PRD-10.

**Keputusan pemilik proyek — 17 September 2026**

Ketiganya diputuskan agar sesi 8 dapat menulis §7 utuh: SCR-F11 mengikuti kapabilitas lihat Pemindahan (ketujuh role melihat, baca saja); SCR-J03 mengikuti kapabilitas lihat Penghapusan; SCR-G15 dan tombol Batalkan PO mengikuti wewenang Buat PO (Admin, Inventaris, Sarpras). Nilainya ditulis di §7 dengan tanda † dan dijelaskan di catatan AC-08.

**Yang masih tersisa**

Menambahkan ketiganya ke PRD-10 — dua nama layar pada kapabilitas lihat, satu baris tindakan baru — beserta kapabilitas barunya di seeder dan angka pemeriksa `CLAUDE.md`. Dikerjakan di sesi khusus sebelum Fase 5 (pemindahan) dan Fase 6 (pemeliharaan dan PO). Checkpoint 2.9 tidak terhalang, karena penyusun menu tidak merender layar yang belum dibangun (N-06).

**Catatan Penutupan:** —

---

### U-97 — Ambang peringatan sesi vendor dan akibat pembatalan PO tidak ditetapkan

**Tingkat:** Minor · **Urgensi Fase:** `Nanti` · **Sesi:** 8 · **Status:** `Terbuka` · **Lintas-seksi:** —

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| `docs/prd/07-mitra-po-pemeliharaan.md` FR-14 | "Sesi kerja tanpa aktivitas 60 hari berturut-turut ditutup otomatis … Layar pengelolaan sesi menampilkan umur sesi dan peringatan menjelang batas" |
| `docs/prd/07-mitra-po-pemeliharaan.md` FR-13 | Status Dibatalkan ada; akibatnya pada sesi kerja dan token yang sedang berjalan tidak disebut |
| Blueprint v2.0 §5 SCR-G09 dan SCR-G15 | Keduanya menulis keadaan ini sebagai catatan terbuka |

**Akibat**

"Menjelang batas" tidak punya angka, jadi pembangun layar harus memilih sendiri kapan peringatan muncul — persis bentuk masalah yang sudah dihapus dari dua peringatan lain lewat keputusan H-42. Untuk pembatalan PO, sesi kerja yang sedang berjalan beserta tokennya dapat tetap hidup setelah PO-nya dibatalkan bila tidak diatur, dan vendor masih dapat mengirim hasil ke PO yang sudah tidak berlaku.

**Yang perlu diputuskan pemilik proyek**

Ambang peringatan (misalnya tujuh hari sebelum hari ke-60) dan akibat pembatalan PO terhadap sesi kerja dan token. Tempatnya PRD-07 lebih dulu, bukan Blueprint.

**Catatan Penutupan:** —

---

### U-98 — Pemulihan catatan Tertahan dan pemicu "Ditutup di Asal" tidak ditetapkan

**Tingkat:** Major · **Urgensi Fase:** `Nanti` · **Sesi:** 8 · **Status:** `Terbuka` · **Lintas-seksi:** —

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| `docs/prd/05-pemindahan-aset.md` | "Status: Diajukan → Ditutup di Asal → Terbit di Tujuan → Selesai, dengan **Tertahan** sebagai status pemulihan bila salah satu langkah gagal" |
| `docs/prd/05-pemindahan-aset.md` § Terima Hibah di Tenant Tujuan | Layar Terima Hibah menampilkan catatan yang "sudah **Ditutup di Asal**" |
| Blueprint v2.0 §5 SCR-F11 dan SCR-F12 | Baris Tertahan menaut ke SCR-F12 dan SCR-F13; pemicu Ditutup di Asal ditulis sebagai akibat unggah BA Hibah final |

**Akibat**

Dua lubang kecil yang bersinggungan. Pertama, tidak ada dokumen yang menyebut langkah mana yang memindahkan catatan dari Diajukan ke Ditutup di Asal; Blueprint v2.0 membacanya dari urutan langkah — unggah BA Hibah final adalah satu-satunya langkah tenant asal setelah BA draft terbit — dan itu bacaan, bukan kutipan. Kedua, "status pemulihan" tidak menyatakan apa yang memulihkannya bila melanjutkan lewat SCR-F12 atau SCR-F13 tidak mungkin, misalnya karena hibah dibatalkan setelah aset ditutup di tenant asal.

Selama keduanya belum ditetapkan, aset dapat tertahan di antara dua tenant tanpa jalan keluar tertulis — keadaan yang justru menjadi alasan Buku Perpindahan ada.

**Yang perlu diputuskan pemilik proyek**

Pemicu perpindahan status, dan tindakan pemulihan bagi catatan Tertahan beserta wewenangnya. Tempatnya PRD-05 lebih dulu, lalu Blueprint menyusul.

**Catatan Penutupan:** —

### U-99 — Kode tenant dan tombol utama tidak memenuhi kontras AA

**Tingkat:** Major · **Urgensi Fase:** `Sekarang` · **Sesi:** 9 · **Status:** `Ditutup` · **Lintas-seksi:** —

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| `FOUNDATION.md` §5, kelas "Indikator tenant" | Kode: `flex items-center px-2.5 bg-tenant-sy text-ground font-mono font-bold text-[13px]` |
| `FOUNDATION.md` §5, kelas "Tombol utama" | `... bg-accent text-ground ...` |
| `FOUNDATION.md` §9 | "Diperiksa **saat komponen dibuat**, bukan setelah screen selesai" |

**Akibat**

Dihitung sendiri saat membangun komponen Indikator Tenant Aktif di Figma (sesi 9): teks `ground` (`#f3f2f2`) di atas warna tenant menghasilkan 3,76:1 (SY `#ec3013`), 3,52:1 (JP), dan 3,35:1 (AG) — ketiganya di bawah syarat AA 4,5:1 untuk teks 13px. Akar yang sama mengenai kelas Tombol utama (`bg-accent text-ground`, 14px, 3,76:1), yang bukan jatah sesi 9 tapi memakai kombinasi warna sama. `FOUNDATION.md` §9 sendiri mewajibkan pemeriksaan ini dilakukan saat komponen dibuat — ditemukan tepat sesuai prosedurnya sendiri.

Tidak ditambal sendiri di Figma (ST-12, `docs/ROADMAP.md` §22): warna adalah nilai token, bukan detail tata letak.

**Yang perlu diputuskan pemilik proyek**

Apakah kode tenant dan teks tombol utama pindah ke warna lain yang tetap dari ramp aksen (mis. lebih gelap dari `ground` polos), atau ukuran/bobot hurufnya dinaikkan sampai ambang teks besar (≥18px reguler atau ≥14px tebal, syarat AA turun ke 3:1) — keduanya mengubah `FOUNDATION.md` §5, dokumen beku.

**Catatan Penutupan:** Diputuskan pemilik proyek 22 September 2026 (sesi 10). Dua opsi dibandingkan lewat mock visual langsung di Figma (bukan cuma angka): (A) naikkan ukuran/bobot huruf sampai ambang teks besar AA, warna tetap; (B) gelapkan latar ke `accent-700`/`800`, ukuran tetap. Dipilih **A** — warna aksen merah cerah (identitas sistem) tidak diubah. `FOUNDATION.md` §5 diperbarui: kelas "Indikator tenant" `text-[13px]` → `text-[20px]`; kelas "Tombol utama" `text-sm` → `text-[20px]`. Rasio kontras numerik TIDAK berubah (SY 3,76:1, JP 3,52:1, AG 3,35:1) — yang berubah adalah ambang yang berlaku: pada ≥18,67px tebal, syarat AA turun ke 3:1, dan ketiganya sudah lolos itu. Komponen Indikator Tenant Aktif (Figma, enam varian) sudah diperbaiki dan diperiksa ulang lewat tangkapan layar. Tombol utama menyusul dipakai dengan ukuran baru ini saat layar Grup A/B/M digambar sesi 10.

### U-100 — Label teks varian Kanal 2 tidak ditetapkan

**Tingkat:** Minor · **Urgensi Fase:** `Nanti` · **Sesi:** 9 · **Status:** `Ditutup` _(sebagian untuk konteks popover, 20 Oktober 2026)_ · **Lintas-seksi:** —

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| `docs/prd/02-master-status-aset.md` § Kondisi Transaksi | "**Varian** tampil sebagai bentuk lain dari chip induknya, bukan chip kedua. Aset yang terlambat dikembalikan menyandang satu chip 'Sedang Dipinjamkan' dalam varian terlambat" |
| Blueprint v2.0 §4.4 | "Label: `ui.condition.*`" — tanpa merinci kunci per varian |

**Akibat**

Ditemukan saat menggambar Penanda Kondisi Transaksi di Figma sesi 9. Kalimat PRD-02 menetapkan bahwa varian adalah bentuk lain dari chip induknya, dan komponen digambar mengikuti itu secara harfiah: label kedua varian (Terlambat Dikembalikan, Tertahan) tetap nama kondisi induknya (Sedang Dipinjamkan / Dalam Proses Hibah Antar Tenant), dan yang membedakan hanya ikon serta garis tepi `accent-700`. Akibatnya kata "Terlambat Dikembalikan" dan "Tertahan" tidak pernah muncul sebagai teks pada chip — hanya sebagai nama variannya. Tidak ada dokumen yang menyatakan ini benar atau menuntut label berbeda untuk varian.

**Yang perlu diputuskan pemilik proyek**

Apakah label chip tetap nama kondisi induk (seperti digambar), atau varian butuh teks pembedanya sendiri di `ui.condition.*` — mempengaruhi jumlah kunci lang/id yang perlu ditulis nanti.

**Catatan Penutupan:** Diputuskan pemilik proyek 20 Oktober 2026 (issue #192, polesan uji asap Gate 5.9), **untuk konteks popover saja**: popover chip kondisi kompak (`ConditionChip compact`) BOLEH menampilkan teks varian "Terlambat Dikembalikan" / "Tertahan" di bawah nama kondisi induk, memakai kunci yang sudah ada `condition_chip.on_loan_overdue_sr` dan `condition_chip.grant_in_process_held_sr` (tanpa kunci baru). **Di luar popover** (chip penuh, badge, chip tanpa popover) aturan lama tetap: label tampil = nama kondisi induk, varian dibedakan lewat bentuk dan teks `sr-only`; bagian itu tidak diputuskan di sini. `FOUNDATION.md` §4 "Kanal 2" diperbarui.

### U-101 — Isi Kartu Hasil Scan versi Portal Vendor tidak dirinci

**Tingkat:** Minor · **Urgensi Fase:** `Nanti` · **Sesi:** 9 · **Status:** `Ditutup` · **Lintas-seksi:** —

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint v2.0 §5 SCR-H03 | "Pemindai kamera; keranjang aset; penolakan jelas bila aset tidak terdaftar di PO ini..." — isi keranjang tidak dirinci |
| Blueprint v2.0 §5 SCR-D01 | Kartu ringkas aset versi aplikasi utama dirinci lengkap: nomor, nama, foto, status, kondisi transaksi, aksi kontekstual |
| N-04, §0.2 | Portal Vendor tanpa indikator tenant, menu, pemilih tenant, pencarian |

**Akibat**

Ketika membangun komponen bersama Kartu Hasil Scan (ST-04) di Figma sesi 9, muncul pertanyaan apakah vendor ikut melihat Penanda Status (Kanal 1) dan Penanda Kondisi Transaksi (Kanal 2) aset di keranjangnya — Blueprint tidak melarang maupun mewajibkannya secara tertulis.

**Keputusan pemilik proyek 22 September 2026:** varian Portal Vendor digambar TANPA Kanal 1 dan Kanal 2 — kartu hanya memuat foto, nomor aset, nama, dan slot aksi. Dipilih karena paling setia pada yang tertulis, tidak membocorkan keadaan internal tenant ke pihak luar, dan sejalan semangat N-04/NFR-05.

**Catatan Penutupan:** Ditutup 22 September 2026. Komponen Kartu Hasil Scan (Figma, sesi 9) dibangun dengan dua varian — `Konteks=Aplikasi` (lengkap) dan `Konteks=Portal Vendor` (tanpa Kanal 1/2) — sebagai satu komponen dengan bagian yang bisa dihidup-matikan, bukan dua komponen terpisah, agar mudah diubah bila PRD-07 kelak merinci ini secara berbeda.

## 7. Riwayat berkas

| Tanggal | Sesi | Perubahan |
|---|---|---|
| 10 September 2026 | 1 | Berkas dibuka. Rangka register, penomoran, tabel status. Temuan U-01, U-02, U-03 dicatat sebagai hal yang sudah diketahui sebelum audit dimulai |
| 13 September 2026 | 2 | Audit §0–§4. Empat belas temuan baru U-04 s/d U-17. Kolom `Urgensi Fase` dan `Lintas-seksi` ditambahkan ke tabel status, tiga baris lama ikut diisi. §5 diisi pembagian sepuluh sesi yang disetujui pemilik proyek, menutup Q-A1 |
| 15 September 2026 | 3 | Audit §5 Screen Inventory Grup A–D, 27 layar. Tujuh belas temuan baru U-18 s/d U-34, satu di antaranya langsung `Ditutup`. Bukti tambahan pada U-04, U-06, U-13, U-14, U-15 tanpa nomor baru; kolom Lintas-seksi U-04 dialihkan ke sesi 7 setelah kutipannya terbukti berasal dari §6, bukan §5. Pendeteksi baris `uib_coverage.py` diperbaiki dan matriks dibangkitkan ulang |
| 15 September 2026 | 4 | Audit §5 Screen Inventory Grup E–H, 38 layar. Dua puluh satu temuan baru U-35 s/d U-55. Bukti tambahan pada U-05, U-13, dan U-26 tanpa nomor baru. Sebelas sel kosong §9.2 diverifikasi nyata lalu dipecah menjadi U-38 dan U-39; tujuh sel kosong §7 Grup H diverifikasi tertutup AC-01 dan dicatat sebagai bukan temuan |
| 15 September 2026 | 5 | Audit §5 Screen Inventory Grup I–L, 40 layar. Empat belas temuan baru U-56 s/d U-69. Bukti tambahan pada U-05, U-13, U-16, U-26, U-27, U-30, U-35, U-40, U-43, dan U-44 tanpa nomor baru. Lima belas sel kosong §9.2 diverifikasi nyata lalu dipecah menjadi U-67 dan U-68 mengikuti preseden U-38 dan U-39. Tujuh keputusan pemilik proyek D-6 s/d D-12 dicatat pada U-57, U-58, U-60, U-61, U-62, dan U-63; U-60 diturunkan ke Major dan berstatus `Ditunda`; jumlah layar naik 115 → 116 lewat D-7 |
| 15 September 2026 | 6 | Audit §5 Screen Inventory Grup M dan N, 9 layar, beserta lubang riwayat akun. Lima belas temuan baru U-70 s/d U-84. Bukti tambahan pada U-08, U-13, U-25, U-42, U-54, U-65, dan U-69 tanpa nomor baru. Tiga sel kosong §9.2 diverifikasi nyata lalu dipecah menjadi U-70 dan U-71, mengikuti preseden U-38/U-39 sesi 4 dan U-67/U-68 sesi 5. Delapan keputusan pemilik proyek F-1 s/d F-8 dicatat. Lubang riwayat akun terbukti bukan ketiadaan layar melainkan pertentangan nomor layar antara ADR-0003 dan Blueprint (U-72) |
| 16 September 2026 | 7 | Audit §6–§10 sebagai satu kesatuan: empat belas alur, tabel akses, prioritas perangkat, state, dan penelusuran. Sebelas temuan baru U-85 s/d U-95. Bukti tambahan pada empat puluh dua temuan yang menunggu sesi ini, ditambah U-11 dan U-19, tanpa nomor baru; kolom Lintas-seksi keempat puluh dua temuan itu menjadi `sesi 7 selesai`. Sembilan keputusan pemilik proyek G-1 s/d G-9 dicatat; G-1 menjawab U-04 (pengguna bertenant tunggal tetap melewati Pemilihan Tenant), sehingga checkpoint 2.6 tidak lagi terhalang; G-9 menjawab U-89 dengan kapabilitas lihat per modul di PRD-10 |
| 16 September 2026 | 7 (lanjutan) | Keputusan pemilik proyek sebelum sesi 8 dicatat di §8: 51 keputusan H-1 s/d H-51 atas 60 temuan, beserta daftar pekerjaan sesi khusus perbaikan PRD, ROADMAP, ADR, dan dokumen arsitektur. Kolom Catatan Penutupan temuan terkait menunjuk nomor keputusannya; seluruh status tetap sesuai sebelumnya |
| 16 September 2026 | Sesi khusus pra-sesi 8 | Pekerjaan §8.2 dikerjakan di luar Blueprint: PRD-02, 03, 05, 07, 08, 10, 11, 13, ROADMAP, dokumen arsitektur, klarifikasi ADR-0003, INDEX, DESIGN_HISTORY. Empat temuan ditutup karena perbaikannya seluruhnya di luar Blueprint: U-23 (urutan sumber kebenaran), U-24 (catatan riwayat desain), U-46 (pemindahan massal di ROADMAP), U-78 (fase layar Pengguna & Akses). Sembilan belas temuan lain memperoleh catatan "sisi dokumen selesai" dan tetap `Terbuka` sampai sesi 8. Hasil lengkap di §8.4 |
| 21 September 2026 | 8 | Blueprint ditulis ulang utuh sebagai **v2.0** di `docs/design/UI_BLUEPRINT.md` (issue #35): 120 layar, tabel akses dan ketiga tabel penelusuran dibangkitkan dari PRD-10 dan dari satu daftar layar, dua pola keadaan baru, §11 untuk Figma. `docs/design/UIB_COVERAGE.md` dibangkitkan ulang dari Blueprint baru dan `uib_coverage.py` diarahkan ke sana; `docs/INDEX.md` § UI / UX menunjuk berkas baru. **Delapan puluh lima temuan ditutup**; tiga temuan baru U-96, U-97, U-98 dicatat atas lubang PRD yang ditemukan saat menulis. Rekapitulasi, aritmetika pembagian sesi, dan §8.5 diperbarui |
| 22 September 2026 | 9 | Figma: design system (§5 token) + lima komponen bersama ST-04 dibangun di halaman 1 berkas Figma. Tiga temuan baru U-99, U-100, U-101; U-101 langsung `Ditutup` lewat keputusan pemilik proyek sesi yang sama |
| 22 September 2026 | 10 | Figma: 17 layar Grup A (10), B (2), M (5) beserta dua kerangka aplikasi (desktop, ponsel) dibangun di halaman 2, seluruhnya diverifikasi lewat tangkapan layar. **U-99 ditutup** (opsi ukuran huruf, lihat §6). **U-02 ditutup** lewat H-20 sesuai jadwal. Tidak ada temuan baru dari sesi ini. Cakupan keadaan tata letak ST-09 (§11.2 Blueprint) digambar penuh untuk tiga layar berdampak besar (SCR-A04 galat memblokir, SCR-M01 kosong, SCR-M04 nonaktif beralasan) atas persetujuan pemilik proyek 22 September 2026; empat belas layar lain cukup Normal + catatan teks, dicatat sebagai keterbatasan di catatan serah-terima sesi 10. **Audit sepuluh sesi (10–22 September 2026) selesai** |

---

## 8. Keputusan sebelum sesi 8

Diambil pemilik proyek pada 16 September 2026, setelah sesi 7 ditutup dan sebelum Blueprint ditulis ulang. Nomor `H-` sekali pakai dan tidak bertabrakan dengan keputusan `D-`, `E-`, `F-`, dan `G-` sesi sebelumnya. Kolom Temuan menunjuk nomor register; setiap nomor dijelaskan di tabel status §4 dan di bloknya di §6.

**Temuan tidak ditutup oleh keputusan.** Status tetap seperti tercatat di §4 sampai perbaikannya benar-benar masuk dokumen tujuan. Keputusan yang tempat perubahannya PRD, ROADMAP, ADR, atau dokumen arsitektur wajib dikerjakan di sesi khusus lebih dulu (H-1); sesi 8 yang menemukan dokumen itu belum berubah wajib berhenti dan melapor.

### 8.1 Daftar keputusan

| No | Temuan | Keputusan | Tempat perubahan |
|---|---|---|---|
| H-1 | — | Perbaikan dokumen kebutuhan (PRD), rencana kerja (ROADMAP), dan dokumen arsitektur dikerjakan di **sesi khusus sebelum sesi 8**. Blueprint tidak mendahului dokumen yang lebih tinggi. Daftar pekerjaannya di §8.2 | Rencana kerja audit |
| H-2 | U-05 | Kolom "Yang TIDAK Boleh Muncul" di tabel persona adalah **catatan kebutuhan persona yang tidak mengikat**. Tabel akses §7 satu-satunya penentu layar tampil atau tidak | Blueprint (sesi 8) |
| H-3 | U-01 | Blueprint lama disebut **v1.1** mengikuti nama berkasnya; hasil audit menjadi **v2.0**. Selisih label "UIB v1.0" di baris penutup dicatat di kepala berkas baru | Blueprint (sesi 8) |
| H-4 | U-15 | Layar baru memperoleh **nomor lanjutan di akhir grupnya**; nomor lama tidak pernah dipakai ulang. Lupa Kata Sandi, Atur Ulang Kata Sandi, dan Konfirmasi Kata Sandi masing-masing memperoleh nomor di Grup A karena ketiganya sudah hidup di aplikasi | Blueprint (sesi 8) |
| H-5 | U-20, U-38, U-39, U-67, U-70 | **Setiap layar memperoleh baris keadaan sendiri** di §9.2, bukan kalimat penutup "layar tanpa baris memakai polanya saja" | Blueprint (sesi 8) |
| H-6 | U-20, U-54, U-94 | §9.1 memperoleh **dua pola baru**: "Halaman Pesan" (403, 404, sesi vendor berakhir) dan "Panel / Konfirmasi" (Tenant Switcher dan layar konfirmasi) | Blueprint (sesi 8) |
| H-7 | U-13 | Batasan baru **nomor 11** di §0: teks antarmuka berbahasa Indonesia dan bersumber berkas bahasa `lang/id/` (ADR-0010). Nomor batasan 1 s/d 10 tetap identik | Blueprint (sesi 8) |
| H-8 | U-09, U-11 | Blueprint **tidak menetapkan bentuk penanda dan tidak menyebut nama warna**. §4.4 menunjuk `FOUNDATION.md` sebagai pemegang bentuk ketiga penanda; kata "kuning" dan "merah" di baris state Item Anak Tipe A dihapus | Blueprint (sesi 8) |
| H-9 | U-12 | Dasar kedua batasan (tenant aktif selalu terlihat; menu tanpa wewenang disembunyikan) **dicari yang benar-benar memuat kalimatnya**. Bila tidak ada, batasan dinyatakan sebagai keputusan antarmuka dengan dasar kosong yang jujur | Blueprint (sesi 8) |
| H-10 | U-06 | Tugas Saya menjadi **grup menu samping sendiri, tepat di bawah Dashboard** | Blueprint (sesi 8); checkpoint 2.9 |
| H-11 | U-25 | Tugas Saya **disembunyikan bagi Bendahara, Sekretariat, dan Romo** (nilai tabel akses menjadi "—"). Slot menu bawah ponsel ketiganya menjadi pintu ke Pusat Notifikasi | Blueprint (sesi 8); checkpoint 2.9 dan 2.12 |
| H-12 | U-08, U-84 | Menu samping berisi **dua belas grup**. Notifikasi dan Profil hanya di bilah atas. **Pengaturan Notifikasi menjadi anak menu Master Data**, khusus Admin | Blueprint (sesi 8); checkpoint 2.9 |
| H-13 | U-07 | **Ikon pencarian ditambahkan di header ponsel** | Blueprint (sesi 8); checkpoint 2.9 |
| H-14 | U-78 | Layar Pengguna & Akses dibangun di **Fase 3** bersama master data. Penyusun menu **tidak menampilkan** simpul yang layarnya belum dibangun | ROADMAP (sesi khusus); checkpoint 2.9 |
| H-15 | U-17 | "Pindah tenant selalu kembali ke Dashboard" ditegaskan sebagai **keputusan antarmuka**, disertai penegasan bahwa draft aset tetap tersimpan | Blueprint (sesi 8); checkpoint 2.7 |
| H-16 | U-18 | Pengguna **boleh mengubah nama dan email sendiri, tanpa konfirmasi kata sandi**; setiap perubahan dicatat riwayatnya. Risiko yang diterima pemilik proyek: sesi yang tertinggal terbuka memungkinkan orang lain mengganti email lalu mengambil alih akun lewat Lupa Kata Sandi | PRD-10 dan skema (sesi khusus), lalu Blueprint; checkpoint 2.8 |
| H-17 | U-19 | Indikator tenant **wajib di dalam aplikasi**; tidak berlaku di layar sebelum tenant dipilih dan di Portal Vendor. Halaman 404 di dalam sesi bertenant tetap menampilkan tenant | Blueprint (sesi 8); checkpoint 2.8 dan 2.9 |
| H-18 | U-22, U-23 | `DASHBOARD_BLOCK_MAPPING.md` berkedudukan **di bawah PRD dan di atas Blueprint** dalam urutan sumber kebenaran. **Ketujuh isi dashboard dinaikkan** ke kebutuhan dashboard lewat PRD-11 | `docs/INDEX.md` dan PRD-11 (sesi khusus), lalu Blueprint; checkpoint 2.10 dan 2.11 |
| H-19 | U-24 | `DESIGN_HISTORY.md` §8 butir A dan B diberi **catatan bertanggal** | `DESIGN_HISTORY.md` (sesi khusus) |
| H-20 | U-02 | Ditutup di sesi 10 sebagai **kondisi yang dipahami dan diterima** | Register (sesi 10) |
| H-21 | U-10 | Kondisi transaksi menjadi **daftar tertutup**, berisi empat butir `FOUNDATION.md` ditambah kondisi lain yang selama ini terpaksa ditulis sebagai status aset (contoh: tertahan di perpindahan antar tenant, sedang dalam proses hibah). "Terlambat Dikembalikan" menjadi varian "Sedang Dipinjamkan". Admin **tetap boleh menambah status aset**. Isi final daftar disusun di PRD-02 | PRD-02 (sesi khusus), lalu Blueprint |
| H-22 | U-26 | Dasar perhitungan tenggat menjadi **pilihan dua opsi** di layar Item Anak Tipe A dan Jadwal Pemeliharaan | Blueprint (sesi 8) |
| H-23 | U-27 | Riwayat status komponen fisik menjadi **tab di layar Item Anak Tipe B** dan masuk daftar layar hanya-tambah | Blueprint (sesi 8) |
| H-24 | U-28 | **Input aset baru wajib tanggal, bulan, dan tahun lengkap**, disimpan sebagai tiga kolom terpisah. Impor Excel dan data lama tetap boleh tahun saja | PRD-03 dan PRD-13 (sesi khusus), lalu Blueprint |
| H-25 | U-31 | Cetak Stiker QR memakai **pola dokumen**, ditambah penegasan "stiker cukup dicetak sekali seumur aset" | Blueprint (sesi 8) |
| H-26 | U-33 | **Tombol SCAN yang membedakan** QR aset dari QR ruangan; layar Pemindai QR Aset menjadi layar hasil baca. Komputer tanpa kamera cukup mengetik nomor aset | Blueprint (sesi 8) |
| H-27 | U-35 | Daftar Lokasi Utama **disaring ke tenant aktif**; kolom "tenant pemilik" dihapus | Blueprint (sesi 8) |
| H-28 | U-36 | Kode dua digit sub-lokasi **dibangkitkan sistem** dengan kelipatan sepuluh dan **boleh diubah petugas** | Blueprint (sesi 8) |
| H-29 | U-37 | Detail Ruangan dan Halaman QR Ruangan **tetap dua layar** dengan peran tertulis: pengelolaan dan lapangan | Blueprint (sesi 8) |
| H-30 | U-40 | Langkah **cetak dan unggah BA Hibah menjadi layar sendiri**, mengikuti pola penghapusan. Menambah satu layar | Blueprint (sesi 8) |
| H-31 | U-43, U-86 | **Pinjam Antar Tenant dilebur ke Catat Peminjaman**, dengan peminjam "Internal — Tenant [Kode]". Daftar Peminjaman Aktif dan Catat Pengembalian melayani keduanya. Mengurangi satu layar; sel Sarpras pada U-86 ikut hilang bersama layarnya | Blueprint (sesi 8) |
| H-32 | U-45 | Konfirmasi Pemindahan saat Audit menjadi **dialog di dalam layar pemindahan**, bukan layar sendiri. Mengurangi satu layar | Blueprint (sesi 8) |
| H-33 | U-90 | Layar baru **"Terima Hibah"** di tenant penerima: menautkan nomor lama dan menutup catatan Buku Perpindahan Antar Tenant. Menambah satu layar | PRD-05 (sesi khusus), lalu Blueprint |
| H-34 | U-91 | **Tombol Koreksi per baris** di Riwayat Pemindahan, dengan pengecualian tertulis pada aturan hanya-tambah: membuat baris pembatalan bukan tindakan ubah. **Tombol tambah Jenis Barang** langsung di pilihan saat Catat Aset | Blueprint (sesi 8) |
| H-35 | U-47 | Perpindahan status PO Dalam Pengerjaan dan Selesai ditulis sebagai **akibat otomatis** pada layar pemicunya. **Batalkan PO memperoleh layar konfirmasi** dengan alasan wajib. Menambah satu layar | Blueprint (sesi 8) |
| H-36 | U-50 | Sesi kerja vendor tanpa aktivitas **ditutup otomatis setelah 60 hari** (MRD menulis 30 hari). Layar Kelola Sesi Kerja Vendor menampilkan umur sesi dan peringatan menjelang batas; pesan di Portal Vendor dibedakan antara ditutup petugas dan ditutup otomatis | PRD-07 (sesi khusus), lalu Blueprint |
| H-37 | U-52 | Usulan vendor yang ditolak **menerbitkan baris Daftar Tindak Lanjut** | PRD-07 (sesi khusus), lalu Blueprint |
| H-38 | U-53 | Status pembayaran PO: **Belum Dibayar · Dibayar Sebagian · Lunas** | PRD-07 (sesi khusus), lalu Blueprint |
| H-39 | U-85 | Wewenang kelima tindakan: unggah BA Hibah final, unggah konfirmasi selesai pemeliharaan, dan unggah BA Rekap Audit — **Admin dan Inventaris**. Catat pembayaran PO — **Admin, Inventaris, dan Bendahara**. Terbitkan konfirmasi dari hasil crosscheck vendor — **Admin dan Inventaris** | PRD-10 dan seed (sesi khusus), lalu Blueprint |
| H-40 | U-54 | Portal Vendor memperoleh **baris keadaan per layar**; pemindai vendor memakai pola pemindai, Sesi Berakhir memakai pola Halaman Pesan (H-6) | Blueprint (sesi 8) |
| H-41 | U-82 | Kelompok notifikasi "usulan status vendor menunggu" **dicabut** (cukup di dashboard). Pengingat aset terlewat jadwal **cukup di dashboard** | PRD-07 (sesi khusus), lalu Blueprint |
| H-42 | U-92 | Peringatan "PO terlalu lama tanpa sesi kerja" dan "menjelang akhir periode" **dihapus** dari versi ini | Blueprint (sesi 8) |
| H-43 | U-72 | Riwayat hak akses dipegang **satu layar "Detail Pengguna"**, dibuka dengan klik baris di Daftar Pengguna. ADR-0003 memperoleh **klarifikasi bertanggal** yang membetulkan nomor dan nama layarnya | ADR-0003 (klarifikasi, sesi khusus), lalu Blueprint |
| H-44 | U-71, U-73 | Layar riwayat hak akses **masuk daftar layar hanya-tambah**. Keempat jenis peristiwa diberi label: diberikan, dicabut, diaktifkan kembali, diganti | Blueprint (sesi 8) |
| H-45 | U-74 | Galat berbunyi **"pengguna sudah punya role di tenant ini"**. **Ganti role menjadi tindakan sendiri** | PRD-10 (sesi khusus), lalu Blueprint |
| H-46 | U-75, U-76 | Admin **melihat seluruh pengguna** (dengan pengecualian tertulis atas batasan satu tenant aktif). Admin **boleh memberi role di tenant lain** — menyimpang dari saran, dan melonggarkan aturan "tidak ada kewenangan yang menembus batas tenant", jadi wajib ditulis di PRD-10 dan diberi klarifikasi di keputusan arsitektur hak akses. Tabel bersama **hanya ditulis Admin**; pelaku dan waktu tampil di riwayat | PRD-10, dokumen arsitektur, dan ADR (sesi khusus), lalu Blueprint |
| H-47 | U-80 | Filter per tenant pada laporan pengeluaran **dicabut** | PRD-11 (sesi khusus), lalu Blueprint |
| H-48 | U-81 | Kartu dokumen cetak di Pusat Laporan memakai **tombol "Buka daftar"** menuju layar modulnya. Filter disesuaikan per jenis laporan; kolom tambahan lewat unduhan Excel | Blueprint (sesi 8) |
| H-49 | U-83 | Pengaturan Notifikasi memuat **susunan penerima per jenis notifikasi** (utama, tembusan, pengingat), berlaku **per tenant** | Dokumen arsitektur dan skema (sesi khusus), lalu Blueprint |
| H-50 | U-16 | Tugas tanda tangan BA Rekap Audit **ditambahkan** ke persona dan tugas utama Auditor | Blueprint (sesi 8) |
| H-51 | U-61 | Tombol **Jalankan manual** penyusutan tahunan boleh ditekan **Admin dan Bendahara** | PRD-08 dan seed (sesi khusus), lalu Blueprint |

### 8.2 Pekerjaan sesi khusus sebelum sesi 8

Di luar batas audit. Dicatat di sini agar tidak tertinggal; dikerjakan lewat alur issue, branch, review, dan merge seperti biasa.

| Dokumen | Yang diubah |
|---|---|
| `docs/prd/10-multi-tenant-user-akses.md` dan seed kapabilitas | Kapabilitas lihat per modul (G-9); wewenang lima tindakan (H-39); ubah nama dan email sendiri beserta riwayatnya (H-16); galat dan ganti role (H-45); Admin melihat seluruh pengguna dan memberi role di tenant lain; penulis tabel bersama (H-46). Angka pemeriksa matriks di `CLAUDE.md` ikut diperbarui |
| `docs/prd/07-mitra-po-pemeliharaan.md` | Tutup otomatis 60 hari (H-36); usulan ditolak menerbitkan baris tindak lanjut (H-37); status pembayaran (H-38); notifikasi usulan dicabut dan pengingat jadwal cukup di dashboard (H-41) |
| `docs/prd/08-penyusutan.md` dan seed kapabilitas | Wewenang Jalankan manual: Admin dan Bendahara (H-51) |
| `docs/prd/11-dashboard-laporan.md` | Tujuh isi dashboard dinaikkan (H-18); filter per tenant dicabut (H-47) |
| `docs/prd/02-master-status-aset.md` | Daftar tertutup kondisi transaksi beserta tambahannya (H-21) |
| `docs/prd/03-perolehan-aset.md` dan `docs/prd/13-non-functional-requirements.md` | Tanggal perolehan lengkap untuk input baru, tiga kolom, impor boleh tahun saja (H-24) |
| `docs/prd/05-pemindahan-aset.md` | Layar Terima Hibah dan kalimat pendamai batasan satu tenant dengan status Tertahan (H-33, U-42) |
| `docs/prd/04-traceability-siklus-hidup.md` | Tetap ditunda (U-60, D-6) |
| `docs/ROADMAP.md` | Pemindahan massal boleh beda tujuan (U-46); layar Pengguna & Akses masuk Fase 3 (H-14) |
| `docs/architecture/overview.md` dan skema | Pengaturan notifikasi per tenant (H-49); `user_tenant_role_events` didaftarkan di Data Ownership; riwayat perubahan nama dan email (H-16); penulis tabel bersama (H-46) |
| `docs/adr/0003-laravel-native-tenant-rbac.md` | Klarifikasi bertanggal: nomor dan nama layar riwayat hak akses (H-43); Admin memberi role di tenant lain (H-46) |
| `docs/INDEX.md` dan `docs/design/DESIGN_HISTORY.md` | Kedudukan `DASHBOARD_BLOCK_MAPPING.md` (H-18); catatan bertanggal §8 (H-19) |

### 8.3 Akibat pada jumlah layar

Jumlah layar 116 (keputusan D-5 dan D-7) berubah lagi. Perkiraan, dihitung ulang sesi 8 dari §5 yang baru:

| Keputusan | Perubahan |
|---|---|
| H-4 | +3 — Lupa Kata Sandi, Atur Ulang Kata Sandi, Konfirmasi Kata Sandi |
| H-30 | +1 — cetak dan unggah BA Hibah |
| H-33 | +1 — Terima Hibah |
| H-35 | +1 — konfirmasi Batalkan PO |
| H-31 | −1 — Pinjam Antar Tenant dilebur ke Catat Peminjaman |
| H-32 | −1 — Konfirmasi Pemindahan saat Audit menjadi dialog |
| **Perkiraan** | **120 layar** |

### 8.4 Hasil sesi khusus

Dikerjakan 16 September 2026 di branch `docs/perbaikan-dokumen-pra-sesi-8` (issue #31). Keputusan tambahan pemilik proyek di awal sesi: kapabilitas lihat mengikuti tabel akses Blueprint persis (lima belas baris); Admin mengelola role hanya di tenant tempat ia sendiri memegang role Admin, dan menonaktifkan akun hanya bila Admin di seluruh tenant pengguna itu; daftar kondisi transaksi empat butir ditambah draft sebagai pita; batas atas tanggal perolehan hari ini; layar Terima Hibah sebagai pintu masuk Input Tunggal.

| Dokumen | Keadaan |
|---|---|
| `docs/prd/10-multi-tenant-user-akses.md` | Selesai. Seed kapabilitas dan angka pemeriksa `CLAUDE.md` dikerjakan di branch tersendiri setelah branch dokumen di-merge |
| `docs/prd/07-mitra-po-pemeliharaan.md` | Selesai |
| `docs/prd/08-penyusutan.md` | Selesai, termasuk pekerjaan terjadwal (D-9) yang belum tertulis sebelumnya |
| `docs/prd/11-dashboard-laporan.md` | Selesai |
| `docs/prd/02-master-status-aset.md` | Selesai |
| `docs/prd/03-perolehan-aset.md` dan `docs/prd/13-non-functional-requirements.md` | Selesai, termasuk pengecualian kedua pada aturan integritas impor |
| `docs/prd/05-pemindahan-aset.md` | Selesai |
| `docs/prd/04-traceability-siklus-hidup.md` | Tidak disentuh: hibah keluar organisasi tetap ditunda (U-60, keputusan D-6) |
| `docs/ROADMAP.md` | Selesai, termasuk §5.5 dan §5.6. Konfirmasi pemindahan saat audit tidak disebut ROADMAP, jadi tidak ada yang diubah untuk keputusan H-32 (konfirmasi itu menjadi dialog) |
| `docs/architecture/overview.md`, `database-schema.md`, `database-schema.mmd` | Selesai. Tanpa migrasi |
| `docs/adr/0003-laravel-native-tenant-rbac.md` | Klarifikasi bertanggal ditambahkan; bagian Decision tidak disentuh |
| `docs/INDEX.md` dan `docs/design/DESIGN_HISTORY.md` | Selesai |

Yang sengaja tidak disentuh: komentar kode `app/Support/Authorization/TenantRoleAssignment.php` yang masih menyebut "SCR-M04 Log Perubahan Hak Akses". Dicatat di handoff sesi ini untuk checkpoint yang berikutnya menyentuh berkas itu.


### 8.5 Hasil sesi 8

Dikerjakan 17–21 September 2026 di branch `docs/uib-v2-sesi-08` (issue #35), empat commit dipisah per bagian.

**Keputusan pemilik proyek di sesi 8**, di luar H-1 s/d H-51:

| Hal | Keputusan |
|---|---|
| Bentuk keluaran | Satu berkas Markdown utuh; tabel keadaan §9.2 dipecah per grup; §11 berisi isi minimum untuk sesi 9 |
| Jumlah grup menu samping | **Tiga belas**, yaitu dua belas grup lama tanpa grup Notifikasi · Profil, ditambah Tugas Saya. Angka "dua belas" pada H-12 dibaca sebagai hitungan sebelum Tugas Saya ditambahkan |
| Bahasa Portal Vendor | Batasan bahasa K-11 mengikat aplikasi utama dan layar sebelum tenant dipilih; sumber teks Portal Vendor dicatat terbuka di §0.3 Blueprint |
| Angka pemakaian layar master | Hanya tenant aktif. Rincian per tenant beserta totalnya (D-12) menunggu pengecualian tertulis di PRD-01 dan PRD-10 — temuan U-63 tetap terbuka |
| Kunci "unggah setelah dicetak" | Hanya berlaku pada BA Penghapusan, yang memang menyimpan keadaan cetak. Unggah PO ber-TTD terbuka selama PO berstatus Draft |
| Kedalaman kunci teks | Satu grup kunci per layar di `lang/id/ui.php`, ditambah kunci untuk judul layar dan tombol |
| Ganti Role dan Tambah Jenis Barang | Keduanya dialog di dalam layar yang ada, bukan layar baru |
| Kapabilitas tiga layar baru | SCR-F11 mengikuti kapabilitas lihat Pemindahan; SCR-J03 mengikuti kapabilitas lihat Penghapusan; Batalkan PO mengikuti wewenang Buat PO. Dicatat sebagai U-96 |
| Penutupan temuan | Temuan yang obatnya seluruhnya di Blueprint ditutup di sesi ini |

**Keadaan register setelah sesi 8:** 98 temuan — 90 `Ditutup`, 7 `Terbuka`, 1 `Ditunda`.

**Pekerjaan di luar Blueprint yang menyusul**, dikerjakan di sesi khusus sebelum fase yang membangun layarnya:

| Dokumen | Yang perlu ditambah | Temuan |
|---|---|---|
| `docs/prd/10-multi-tenant-user-akses.md` dan seed | SCR-F11 pada kapabilitas lihat Pemindahan; SCR-J03 pada kapabilitas lihat Penghapusan; baris tindakan Batalkan PO beserta kapabilitasnya | U-96 |
| `docs/prd/07-mitra-po-pemeliharaan.md` | Ambang peringatan menjelang batas 60 hari; akibat pembatalan PO pada sesi kerja dan token | U-97 |
| `docs/prd/05-pemindahan-aset.md` | Pemicu perpindahan ke Ditutup di Asal; tindakan pemulihan catatan Tertahan | U-98 |
| `docs/prd/01-master-data-kategori-lokasi.md` dan `docs/prd/10-multi-tenant-user-akses.md` | Pengecualian tertulis agar angka pemakaian master dapat dirinci per tenant | U-63 |
| `docs/adr/0010-bahasa-antarmuka-dan-lokalisasi.md` | Klarifikasi apakah Portal Vendor memakai berkas bahasa yang sama | U-13 |

## 9. Keputusan sebelum sesi 9

Jawaban empat pertanyaan wajib §4 Blueprint §11.3, dikumpulkan sebelum menggambar, dicatat juga di catatan serah-terima sesi 9.

| Pertanyaan | Keputusan |
|---|---|
| Daftar kondisi transaksi `FOUNDATION.md` §4 | Diperbarui agar sejalan PRD-02, lingkup sempit — hanya §4 dan satu baris kelas varian di §5, ditandai bertanggal. Tabel nilai token §1–§3 tidak disentuh |
| Berkas Figma | Dibuat sesi ini lewat sambungan Figma: "Sistem Inventaris Aset — Paroki St. Yakobus", tim Squarefood, tiga halaman sesuai §11.1 |
| Penamaan variabel Figma | Berjenjang mengikuti struktur `tailwind.config` (`accent/700`, `tenant/sy`, dst.) — `/` setara `.`/`-` di kode |
| Jejak di repositori | Catatan serah-terima sesi 9 + satu baris tautan berkas Figma dan nama halaman di Blueprint §11.1 |

Dua keputusan tambahan, muncul saat menggambar (dicatat juga sebagai U-99, U-101):

| Hal | Keputusan |
|---|---|
| Huruf monospace pengganti `ui-monospace` di Figma | **Roboto Mono** — penggantian khusus Figma, `FOUNDATION.md` tidak diubah karena `ui-monospace` tetap benar untuk kode |
| Isi Kartu Hasil Scan versi Portal Vendor | Tanpa Kanal 1 dan Kanal 2 — lihat U-101 |

**Keadaan register setelah sesi 9:** 101 temuan — 91 `Ditutup`, 9 `Terbuka`, 1 `Ditunda`.


---

## 10. Keputusan dan hasil sesi 10

Sesi terakhir dari sepuluh sesi audit terjadwal — mencakup jatah Figma Grup A/B/M (§11.1 Blueprint) sekaligus penutupan register.

### 10.1 Yang dikerjakan

- 17 layar digambar dan diverifikasi lewat tangkapan layar: Grup A (SCR-A01–A10, tiga di antaranya — A01–A03 — sudah ada sejak sesi 9), Grup B (SCR-B01, B02), Grup M (SCR-M01–M05).
- Dua kerangka aplikasi (desktop, ponsel) sudah dibangun di awal sesi bersama Halaman Pesan (ST-P8).
- U-99 (kontras AA) ditutup — lihat Catatan Penutupan di §6. U-02 (prototipe hilang) ditutup lewat H-20 sesuai jadwal keputusan.
- Satu bug murni teknis Figma ditemukan dan diperbaiki di tempat: gaya teks `Teks/Body` mengikat `lineHeight` ke variabel `tinggi-baris/body`, tapi pengikatan ulang variabel pada properti itu selalu memaksa unit PIXELS alih-alih PERCENT yang dimaksud (nilai mentah 155 terbaca sebagai 155px, bukan 155%) — pola kegagalan yang sama seperti yang sudah dibetulkan pada gaya `Judul/H1`–`H5` di sesi 9. Diperbaiki dengan melepas ikatan lalu menulis nilai literal PERCENT. Ini bukan cacat `FOUNDATION.md` (nilai 155% yang dimaksud sudah benar) sehingga tidak dicatat sebagai temuan register — murni perilaku Plugin API Figma saat membangun.

### 10.2 Keputusan pemilik proyek sesi 10

| Hal | Keputusan |
|---|---|
| U-99 (kontras AA) | Opsi A — naikkan ukuran/bobot huruf, warna aksen tetap. Rincian di Catatan Penutupan U-99, §6 |
| Cakupan state ST-09 (§11.2 Blueprint) | 17 layar digambar Normal + catatan teks ringkas untuk state lain. Frame terpisah untuk state yang mengubah tata letak (kosong, galat memblokir, tombol nonaktif beralasan) hanya digambar untuk tiga layar berdampak besar: SCR-A04 (galat memblokir penyimpanan), SCR-M01 (kosong hasil filter), SCR-M04 (tombol nonaktif beralasan). Empat belas layar lain menyusul di sesi kerja berikutnya bila diperlukan — dicatat sebagai keterbatasan yang diketahui, bukan kelalaian |

### 10.3 Keadaan register setelah sesi 10

**101 temuan — 93 `Ditutup`, 7 `Terbuka`, 1 `Ditunda`.**

Terbuka: U-14 (tema gelap, menunggu ADR-0009), U-32 (dasar OCR, menunggu ROADMAP §9 butir 4.11), U-63 (angka pemakaian master per tenant, menunggu PRD-01/PRD-10), U-96/U-97/U-98 (lubang PRD Fase 5/6, menunggu sesi khusus sebelum fase itu), U-100 (label teks varian Kanal 2 di luar popover; di dalam popover ditutup 20 Oktober 2026). Ditunda: U-60 (hibah keluar organisasi).

**Audit sepuluh sesi (10 September – 22 September 2026) selesai.** Register ini tetap dipakai sebagai catatan hidup sesuai §1 — temuan tidak pernah dihapus, hanya berganti status — tapi tidak lagi mengikuti jadwal sepuluh-sesi yang disetujui 13 September 2026. Ketujuh temuan `Terbuka` dan satu `Ditunda` di atas dibawa sebagai catatan terbuka, ditinjau ulang tiap kali dokumen sumbernya berubah (ADR-0009 naik status, ROADMAP §9 butir 4.11 diputuskan, PRD-01/07/10 diperbarui). Pekerjaan Figma untuk grup layar lain (di luar Grup A/B/M) menyusul mengikuti fase `docs/ROADMAP.md`, di luar cakupan audit terjadwal ini — lihat `docs/design/UI_BLUEPRINT.md` §11.1.
