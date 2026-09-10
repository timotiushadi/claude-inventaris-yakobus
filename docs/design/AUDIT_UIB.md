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

| No | Tingkat | Ringkasan | Bagian | Sesi | Status | Catatan Penutupan |
|---|---|---|---|---|---|---|
| U-01 | Minor | Label versi dokumen bertentangan dengan dirinya sendiri: `v1_1` vs "UIB v1.0" | Nama berkas · baris penutup | 1 | `Terbuka` | — |
| U-02 | Major | Prototipe Grup A+B hilang permanen; Blueprint kini satu-satunya pemegang spesifikasi layar | Seluruh dokumen | 1 | `Terbuka` | — |
| U-03 | Minor | §11 masih tertuju ke Google Stitch, sasarannya sudah pindah ke Figma | §11 | 1 | `Terbuka` | — |

### Rekapitulasi

| Tingkat | Terbuka | Dalam Tinjauan | Ditunda | Ditutup | Ditolak | Total |
|---|---:|---:|---:|---:|---:|---:|
| Blocking | 0 | 0 | 0 | 0 | 0 | 0 |
| Major | 1 | 0 | 0 | 0 | 0 | 1 |
| Minor | 2 | 0 | 0 | 0 | 0 | 2 |
| **Total** | **3** | **0** | **0** | **0** | **0** | **3** |

---

## 5. Kemajuan sepuluh sesi

Pembagian cakupan per sesi **belum disetujui** — masih menunggu jawaban Q-A1.
Tabel ini sengaja tidak mengisi kolom Cakupan sampai keputusan itu turun.

| Sesi | Cakupan | Status | Temuan yang lahir |
|---|---|---|---|
| 1 | Penyiapan alat ukur — salinan provenance, matriks cakupan, rangka register | Selesai | U-01, U-02, U-03 |
| 2 | _(menunggu Q-A1)_ | Belum mulai | — |
| 3 | _(menunggu Q-A1)_ | Belum mulai | — |
| 4 | _(menunggu Q-A1)_ | Belum mulai | — |
| 5 | _(menunggu Q-A1)_ | Belum mulai | — |
| 6 | _(menunggu Q-A1)_ | Belum mulai | — |
| 7 | _(menunggu Q-A1)_ | Belum mulai | — |
| 8 | _(menunggu Q-A1)_ | Belum mulai | — |
| 9 | _(menunggu Q-A1)_ | Belum mulai | — |
| 10 | _(menunggu Q-A1)_ | Belum mulai | — |

---

## 6. Temuan

### U-01 — Label versi dokumen bertentangan dengan dirinya sendiri

**Tingkat:** Minor · **Sesi:** 1 · **Status:** `Terbuka`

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

**Catatan Penutupan:** —

---

### U-02 — Blueprint kini satu-satunya pemegang spesifikasi layar

**Tingkat:** Major · **Sesi:** 1 · **Status:** `Terbuka`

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

**Catatan Penutupan:** —

---

### U-03 — §11 masih tertuju ke Google Stitch

**Tingkat:** Minor · **Sesi:** 1 · **Status:** `Terbuka`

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

**Catatan Penutupan:** —

---

## 7. Riwayat berkas

| Tanggal | Sesi | Perubahan |
|---|---|---|
| 10 September 2026 | 1 | Berkas dibuka. Rangka register, penomoran, tabel status. Temuan U-01, U-02, U-03 dicatat sebagai hal yang sudah diketahui sebelum audit dimulai |
