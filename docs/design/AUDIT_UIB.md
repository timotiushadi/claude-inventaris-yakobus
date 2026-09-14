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
| U-01 | Minor | `Nanti` | Label versi dokumen bertentangan dengan dirinya sendiri: `v1_1` vs "UIB v1.0" | Nama berkas · baris penutup | 1 | — | `Terbuka` | — |
| U-02 | Major | `Sekarang` | Prototipe Grup A+B hilang permanen; Blueprint kini satu-satunya pemegang spesifikasi layar | Seluruh dokumen | 1 | — | `Terbuka` | — |
| U-03 | Minor | `Nanti` | §11 masih tertuju ke Google Stitch, sasarannya sudah pindah ke Figma | §11 | 1 | — | `Terbuka` | — |
| U-04 | **Blocking** | `Sekarang` | Pemilihan Tenant simpul wajib di §3, dilompati di §5 bila pengguna punya satu tenant; MRD FR-21 tahap 3 tanpa syarat | §3 · §5 | 2 | sesi 3 | `Terbuka` | — |
| U-05 | Major | `Nanti` | Kolom "Yang TIDAK Boleh Muncul" menyembunyikan layar yang matriks berikan (Admin: sesi audit; Sarpras: penghapusan, master data) | §1 · §7 | 2 | sesi 5, sesi 7 | `Terbuka` | — |
| U-06 | Major | `Sekarang` | "Tugas Saya" tidak ada di §3 maupun shell desktop §4.1, padahal N-05 mengikat dan SCR-B02 in-scope | §3 · §4.1 · §4.2 | 2 | — | `Terbuka` | — |
| U-07 | Minor | `Sekarang` | Pencarian global hanya di Top Bar desktop; tidak ada di header ponsel maupun simpul §3 | §4.1 · §4.2 | 2 | — | `Terbuka` | — |
| U-08 | Minor | `Sekarang` | Notifikasi dan Profil muncul dua kali: simpul 13 di §3 dan Top Bar §4.1 | §3 · §4.1 | 2 | — | `Terbuka` | — |
| U-09 | Major | `Sekarang` | Bentuk tiga kanal hanya "disarankan"; kewajiban tiga komponen terpisah cuma ada di `FOUNDATION.md` yang berperingkat lebih rendah | §4.4 | 2 | — | `Terbuka` | — |
| U-10 | Minor | `Nanti` | Isi Kanal 2 berbeda di MRD, Blueprint, dan `FOUNDATION.md`; penanda BR-126 hilang dari Blueprint | §4.4 | 2 | — | `Terbuka` | — |
| U-11 | Minor | `Sekarang` | "Badge padat berwarna" mengundang warna di luar fondasi dan pemetaan berbasis nama status | §4.4 | 2 | — | `Terbuka` | — |
| U-12 | Minor | `Nanti` | Dasar K-03 (FR-21 tahap 4) dan K-04 (Section 8) tidak memuat kalimat batasannya | §0 | 2 | — | `Terbuka` | — |
| U-13 | Minor | `Sekarang` | §0 tidak punya batasan bahasa antarmuka; label Indonesia ditulis sebagai teks jadi, bukan kunci `lang/id/` (ADR-0010) | §0 · §1–§4 | 2 | sesi 8 | `Terbuka` | — |
| U-14 | Minor | `Nanti` | Shell tidak menyediakan tempat kendali tema; berlaku bila ADR-0009 naik ke Accepted | §4.1 · §4.2 | 2 | — | `Terbuka` | — |
| U-15 | Major | `Sekarang` | "Lupa Kata Sandi" ditautkan SCR-A01 tapi tidak punya ID layar; halamannya sudah hidup di repo | §5 Grup A | 2 | sesi 3 | `Terbuka` | — |
| U-16 | Minor | `Nanti` | Kewenangan Auditor v6.0 "TTD BA Rekap Audit" tidak tercermin di §1 maupun §2 | §1 · §2 | 2 | sesi 7 | `Terbuka` | — |
| U-17 | Minor | `Sekarang` | N-02 menambah kewajiban konfirmasi dan pendaratan di Dashboard, di luar FR-21 tahap 5 | §4.3 | 2 | — | `Terbuka` | — |

### Rekapitulasi

| Tingkat | Terbuka | Dalam Tinjauan | Ditunda | Ditutup | Ditolak | Total |
|---|---:|---:|---:|---:|---:|---:|
| Blocking | 1 | 0 | 0 | 0 | 0 | 1 |
| Major | 5 | 0 | 0 | 0 | 0 | 5 |
| Minor | 11 | 0 | 0 | 0 | 0 | 11 |
| **Total** | **17** | **0** | **0** | **0** | **0** | **17** |

Menurut Urgensi Fase: `Sekarang` 10 · `Nanti` 7.

---

## 5. Kemajuan sepuluh sesi

Pembagian cakupan **disetujui pemilik proyek 13 September 2026**, menutup Q-A1 dari sesi 1.
Sesi 1–8 mengerjakan dokumen; sesi 9–10 mengerjakan Figma.

| Sesi | Cakupan | Status | Temuan yang lahir |
|---|---|---|---|
| 1 | Ekstraksi `.docx`, matriks silang 114 layar, rangka register temuan | Selesai | U-01, U-02, U-03 |
| 2 | §0–§4 — batasan K-01…K-10, persona, IA, navigasi global | Selesai | U-04 s/d U-17 |
| 3 | Grup A, B, C, D — 27 layar | Belum mulai | — |
| 4 | Grup E, F, G, H — 38 layar | Belum mulai | — |
| 5 | Grup I, J, K, L — 40 layar | Belum mulai | — |
| 6 | Grup M, N — 9 layar + lubang riwayat akun | Belum mulai | — |
| 7 | §6–§10 sebagai satu kesatuan | Belum mulai | — |
| 8 | Tulis Blueprint v2.0 utuh + §11 untuk Figma | Belum mulai | — |
| 9 | Figma: design system + 5 komponen bersama | Belum mulai | — |
| 10 | Figma: Grup A, B, M + penutupan | Belum mulai | — |

Jumlah layar per sesi 3–6: 27 + 38 + 40 + 9 = **114**, cocok dengan `docs/design/UIB_COVERAGE.md`.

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

### U-04 — Pemilihan Tenant: simpul wajib di §3, dilompati di §5

**Tingkat:** Blocking · **Urgensi Fase:** Sekarang · **Sesi:** 2 · **Status:** `Terbuka` · **Lintas-seksi:** §3 ↔ §5 (sesi 3)

**Sumber**

| Tempat | Yang tertulis |
|---|---|
| Blueprint §3, kalimat pembuka | "Tidak ada simpul di atas tenant selain Pemilihan Tenant" |
| Blueprint §3, pohon navigasi | `[LOGIN] └── [PEMILIHAN TENANT] └── ═══ APLIKASI (satu tenant aktif) ═══` — satu jalur, tanpa cabang |
| Blueprint §5, alur SCR-A01 | "punya 1 tenant → langsung SCR-B01 Dashboard (tenant tersebut)" |
| MRD v9.5 FR-21, tahap 3 | "Sistem menampilkan daftar tenant tempat ia memiliki role" — tanpa syarat jumlah |
| `docs/prd/10-multi-tenant-user-akses.md` FR-21, tahap 3 | "Pengguna masuk · Sistem tampilkan daftar tenant tempat ia punya role" |
| `docs/ROADMAP.md` §20 | Checkpoint 2.6 Tenant Selection — "**Berikutnya dikerjakan**" |

**Kutipan**

> SCR-A01 Login └─ berhasil ├─ punya 1 tenant → langsung SCR-B01 Dashboard (tenant tersebut) └─ punya >1 tenant → SCR-A02 Pemilihan Tenant → SCR-B01 Dashboard

**Akibat**

Dua bagian Blueprint memberi jawaban berbeda untuk pertanyaan yang sama: apakah pengguna bertenant tunggal melihat SCR-A02. §3 menggambarkannya sebagai simpul yang selalu dilewati; §5 melompatinya. MRD dan PRD menulis tahap 3 tanpa syarat, jadi pelompatan itu bukan penerjemahan struktural melainkan aturan tambahan — persis yang dilarang Blueprint sendiri di §0.

Ini satu-satunya temuan sesi ini yang mengenai checkpoint yang sedang dikerjakan. Checkpoint 2.6 Tenant Selection membangun SCR-A02 dan pengalihan setelah login. Memilih salah satu bacaan tanpa keputusan berarti mengarang aturan (ROADMAP §22).

**Yang perlu diputuskan pemilik proyek**

Apakah pengguna yang hanya punya satu tenant tetap melewati SCR-A02, atau langsung mendarat di Dashboard. Bila jawabannya "langsung mendarat", PRD-10 tahap 3 yang diubah lebih dulu, lalu ADR baru — bukan Blueprint (§0).

**Catatan Penutupan:** —

---

### U-05 — Kolom "Yang TIDAK Boleh Muncul" bertentangan dengan matriks kewenangan

**Tingkat:** Major · **Urgensi Fase:** Nanti · **Sesi:** 2 · **Status:** `Terbuka` · **Lintas-seksi:** §1 ↔ §7 (sesi 7), Grup I/J/L (sesi 5)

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

**Yang perlu diputuskan pemilik proyek**

Apakah kolom "Yang TIDAK Boleh Muncul" diperlakukan sebagai (a) sumber aturan wewenang yang harus diselaraskan dengan matriks, atau (b) catatan kebutuhan persona yang tidak mengikat, dengan §7 sebagai satu-satunya sumber render. Penulisan ulangnya jatuh tempo sesi 8.

**Catatan Penutupan:** —

---

### U-06 — "Tugas Saya" tidak punya tempat di shell desktop

**Tingkat:** Major · **Urgensi Fase:** Sekarang · **Sesi:** 2 · **Status:** `Terbuka`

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

**Yang perlu diputuskan pemilik proyek**

Di mana Tugas Saya masuk pada shell desktop: grup sidebar tersendiri, blok tetap di Dashboard, kendali pada Top Bar, atau memang sengaja hanya ada di ponsel. Berlaku untuk checkpoint 2.9 Application Shell dan 2.12.

**Catatan Penutupan:** —

---

### U-07 — Pencarian global hanya ada di desktop

**Tingkat:** Minor · **Urgensi Fase:** Sekarang · **Sesi:** 2 · **Status:** `Terbuka`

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

**Catatan Penutupan:** —

---

### U-08 — Notifikasi dan Profil muncul di dua kanal sekaligus

**Tingkat:** Minor · **Urgensi Fase:** Sekarang · **Sesi:** 2 · **Status:** `Terbuka`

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

**Yang perlu diputuskan pemilik proyek**

Apakah sidebar desktop memuat dua belas grup (13 diangkat seluruhnya ke Top Bar), atau tiga belas grup dengan Top Bar sebagai jalan pintas. Berlaku untuk checkpoint 2.9 dan `MenuBuilder`.

**Catatan Penutupan:** —

---

### U-09 — Bentuk tiga kanal hanya "disarankan", bukan diwajibkan

**Tingkat:** Major · **Urgensi Fase:** Sekarang · **Sesi:** 2 · **Status:** `Terbuka`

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

**Catatan Penutupan:** —

---

### U-10 — Isi Kanal 2 berbeda di tiga dokumen

**Tingkat:** Minor · **Urgensi Fase:** Nanti · **Sesi:** 2 · **Status:** `Terbuka`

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

**Catatan Penutupan:** —

---

### U-11 — "Badge padat berwarna" mengundang warna di luar fondasi

**Tingkat:** Minor · **Urgensi Fase:** Sekarang · **Sesi:** 2 · **Status:** `Terbuka`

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

**Yang perlu diputuskan pemilik proyek**

Apakah §4.4 Kanal 1 menyebut empat kelompok badge berbasis penanda perilaku secara eksplisit, menggantikan kata "berwarna". Penulisan ulangnya sesi 8.

**Catatan Penutupan:** —

---

### U-12 — Dasar K-03 dan K-04 tidak memuat kalimat batasannya

**Tingkat:** Minor · **Urgensi Fase:** Nanti · **Sesi:** 2 · **Status:** `Terbuka`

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

**Catatan Penutupan:** —

---

### U-13 — §0 tidak punya batasan bahasa antarmuka

**Tingkat:** Minor · **Urgensi Fase:** Sekarang · **Sesi:** 2 · **Status:** `Terbuka`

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

**Yang perlu diputuskan pemilik proyek**

Apakah dokumen hasil audit menambah satu batasan baru untuk bahasa antarmuka — nomor baru, K-01 s/d K-10 tetap identik — atau cukup satu catatan di §0 yang menunjuk ADR-0010. Penulisannya sesi 8.

**Catatan Penutupan:** —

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

**Yang perlu diputuskan pemilik proyek**

Ditunda sampai ADR-0009 ditinjau. Bila naik ke Accepted: di mana kendali temanya, dan apakah pilihannya per pengguna atau mengikuti sistem.

**Catatan Penutupan:** —

---

### U-15 — "Lupa Kata Sandi" tidak punya layar di daftar screen

**Tingkat:** Major · **Urgensi Fase:** Sekarang · **Sesi:** 2 · **Status:** `Terbuka` · **Lintas-seksi:** §5 Grup A (sesi 3)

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

**Yang perlu diputuskan pemilik proyek**

Apakah Lupa Kata Sandi dan Atur Ulang Kata Sandi diberi ID baru di Grup A — dan bila ya, nomor berapa, mengingat SCR-A01 s/d SCR-A07 sudah terpakai dan nomor tidak boleh didaur ulang. Konfirmasi Kata Sandi (`confirm-password.tsx`) menghadapi pertanyaan yang sama. Verifikasi rinci milik sesi 3.

**Catatan Penutupan:** —

---

### U-16 — Kewenangan Auditor sejak v6.0 tidak lengkap tercermin di persona

**Tingkat:** Minor · **Urgensi Fase:** Nanti · **Sesi:** 2 · **Status:** `Terbuka`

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

**Yang perlu diputuskan pemilik proyek**

Apakah §2 P-07 menambah TTD BA Rekap Audit sebagai tugas, dan §1 menambah dokumen cetak ke kebutuhan UI Auditor. Penulisannya sesi 8.

**Catatan Penutupan:** —

---

### U-17 — N-02 menambah dua kewajiban di luar FR-21 tahap 5

**Tingkat:** Minor · **Urgensi Fase:** Sekarang · **Sesi:** 2 · **Status:** `Terbuka`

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

**Catatan Penutupan:** —

## 7. Riwayat berkas

| Tanggal | Sesi | Perubahan |
|---|---|---|
| 10 September 2026 | 1 | Berkas dibuka. Rangka register, penomoran, tabel status. Temuan U-01, U-02, U-03 dicatat sebagai hal yang sudah diketahui sebelum audit dimulai |
| 13 September 2026 | 2 | Audit §0–§4. Empat belas temuan baru U-04 s/d U-17. Kolom `Urgensi Fase` dan `Lintas-seksi` ditambahkan ke tabel status, tiga baris lama ikut diisi. §5 diisi pembagian sepuluh sesi yang disetujui pemilik proyek, menutup Q-A1 |
