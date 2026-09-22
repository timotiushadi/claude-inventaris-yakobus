# Serah-Terima — Audit UI Blueprint, Sesi 10 dari 10 (terakhir)

**Ditulis:** 22 September 2026 · **Sesi:** 10 (Figma kedua — Grup A/B/M + kerangka aplikasi + penutupan register)
**Branch:** belum dibuat — belum ada giliran git dijalankan sesi ini
**Berkas Figma:** [Sistem Inventaris Aset — Paroki St. Yakobus](https://www.figma.com/design/imqvNls3MUlzaPLksTmrua) (`imqvNls3MUlzaPLksTmrua`), tim **Squarefood**, halaman `2 · Kerangka Aplikasi + Grup A, B, M`

Catatan ini untuk siapa pun yang melanjutkan pekerjaan Figma (grup layar lain, di luar sepuluh sesi audit terjadwal). Bacanya setelah `CLAUDE.md`, `docs/INDEX.md`, `docs/design/FOUNDATION.md`, `docs/design/UI_BLUEPRINT.md` §4/§5/§8/§9/§11, `docs/design/AUDIT_UIB.md` §10, dan catatan sesi 9 (`docs/handoff/2026-09-22-audit-uib-sesi-9.md`) — bukan sebagai penggantinya.

Sesi ini **tidak menyentuh** `app/`, `routes/`, `database/`, `tests/`, `resources/js/`, PRD, ROADMAP, ADR, maupun dokumen arsitektur. Satu-satunya kode yang disentuh adalah JavaScript Figma Plugin API lewat `use_figma`.

---

## 1. Yang selesai

| Bagian | Keadaan |
|---|---|
| Kerangka aplikasi (desktop, ponsel) | Sudah ada dari awal sesi (dibangun sebelum sesi ini dilanjutkan) — `34:12` (1440×960) dan `34:74` (390×725) |
| Grup A — 10 layar | Selesai, diverifikasi tangkapan layar satu per satu. SCR-A01–A03 sudah ada sejak awal sesi; SCR-A04–A10 dibangun sesi ini |
| Grup B — 2 layar | Selesai: SCR-B01 Dashboard (14 blok isi per FR-18 + 7 tambahan, direpresentasikan sebagai kartu ringkas per blok, bukan angka sungguhan — lihat §3) dan SCR-B02 Tugas Saya |
| Grup M — 5 layar | Selesai: SCR-M01–M05, termasuk kedua riwayat hanya-tambah di SCR-M05 (S-04) |
| U-99 (kontras AA) | Ditutup — Opsi A (ukuran huruf naik ke ambang teks besar), diterapkan ke seluruh tombol utama Grup A/B/M dari awal (`teks/h4`, 20px) |
| U-02 (prototipe hilang) | Ditutup lewat H-20, sesuai jadwal keputusan 16 September 2026 |
| Bug pengikatan `lineHeight` pada gaya `Teks/Body` | Ditemukan dan diperbaiki (lihat §3) |
| ST-09 (§11.2 Blueprint) — state yang mengubah tata letak | Frame terpisah digambar untuk 3 layar: SCR-A04 (galat memblokir), SCR-M01 (kosong hasil filter), SCR-M04 (tombol nonaktif beralasan). 14 layar lain: Normal + catatan teks ringkas saja — lihat §4 |
| `docs/design/AUDIT_UIB.md` | U-02 ditutup; rekapitulasi diperbarui (93 Ditutup, 7 Terbuka, 1 Ditunda dari 101); §7 dan §5 dapat baris sesi 9 dan 10; §10 baru ditambahkan sebagai penutup register sepuluh sesi |
| `docs/design/UI_BLUEPRINT.md` §11.1 | Satu paragraf diperbarui: halaman 2 kini "terisi sesi 10", menunjuk catatan ini |
| Pemeriksaan sendiri | 19 frame di halaman 2 diinventarisasi terprogram (nama, posisi, ukuran); satu tumpang tindih kanvas ditemukan (SCR-B01/B02) dan diperbaiki. Seluruh 17 layar + 3 frame state tambahan diverifikasi lewat tangkapan layar individual |

Belum dijalankan: **giliran git** (branch, commit, push, PR). Menunggu peninjauan Anda atas hasil gambar terlebih dahulu, mengikuti pola yang sama seperti sesi 9.

---

## 2. Peta frame — halaman 2

| Layar | Node ID | Ukuran (px) |
|---|---|---|
| Kerangka Desktop — dasar | `34:12` | 1440×960 |
| Kerangka Ponsel — dasar | `34:74` | 390×725 |
| SCR-A01 Login | `35:17` | 420×423 |
| SCR-A02 Pemilihan Tenant | `36:17` | 560×398 |
| SCR-A03 Tenant Switcher | `36:48` | 380×315 |
| SCR-A04 Profil Pengguna | `39:17` | 640×744 |
| SCR-A05 Ubah Kata Sandi | `40:17` | 480×546 |
| SCR-A06 Tanpa Wewenang (403) | `42:45` | 420×341 |
| SCR-A07 Tidak Ditemukan (404) | `42:56` | 420×318 |
| SCR-A08 Lupa Kata Sandi | `44:28` | 420×363 |
| SCR-A09 Atur Ulang Kata Sandi | `44:39` | 420×563 |
| SCR-A10 Konfirmasi Kata Sandi | `44:64` | 400×371 |
| SCR-B01 Dashboard Tenant Aktif | `45:29` | 1180×764 |
| SCR-B02 Tugas Saya | `46:29` | 720×551 |
| SCR-M01 Daftar Pengguna | `47:29` | 900×358 |
| SCR-M02 Form Pengguna | `47:62` | 480×406 |
| SCR-M03 Pemberian Role per Tenant | `48:29` | 820×368 |
| SCR-M04 Pencabutan Akses | `48:54` | 820×335 |
| SCR-M05 Detail Pengguna | `49:29` | 880×743 |
| SCR-A04 — State Error (memblokir) | `50:29` | 640×425 |
| SCR-M01 — State Empty (hasil filter kosong) | `50:48` | 900×339 |
| SCR-M04 — State Disabled beralasan | `50:60` | 820×163 |

Nama variabel dan gaya teks dipakai persis seperti sesi 9 (lihat catatan sesi itu untuk daftar lengkap) — tidak ada variabel atau gaya baru dibuat sesi ini.

---

## 3. Bug Figma yang ditemukan dan diperbaiki

**Gaya teks `Teks/Body` — `lineHeight` PIXELS alih-alih PERCENT.** Sama seperti bug `Judul/H1`–`H5` yang dibetulkan sesi 9: mengikat variabel `tinggi-baris/body` (nilai mentah 155) ke properti `lineHeight` gaya teks membuat Figma membaca satuan itu sebagai PIXELS (155px per baris), bukan PERCENT (155%) yang dimaksud `FOUNDATION.md`. Akibatnya teks satu-dua baris yang memakai gaya `Teks/Body` merenggang menjadi ~155px tinggi. Diperbaiki dengan pola yang sama: `style.setBoundVariable('lineHeight', null)` lalu `style.lineHeight = {unit: 'PERCENT', value: 155}`, literal tanpa ikatan. Ini memperbaiki gaya di tingkat definisi — otomatis berlaku pada seluruh teks yang sudah memakai gaya `Teks/Body` di berkas, tidak hanya layar sesi 10.

**Pola gotcha lain yang ditemukan ulang sesi ini** (sudah tercatat sesi 9, dikonfirmasi berlaku juga di sini):
- `layoutSizingHorizontal`/`layoutSizingVertical` hanya bisa diset **setelah** `appendChild` ke induk auto-layout.
- Memanggil `node.resize(w, h)` **setelah** `primaryAxisSizingMode`/`counterAxisSizingMode` diset ke `'AUTO'` mengembalikannya paksa ke `'FIXED'` pada kedua sumbu — urutan amannya: `resize()` dulu, baru set mode sizing sesudahnya (atau set ulang mode sizing pasca-hoc bila resize tak terhindarkan lebih dulu).
- Teks yang perlu melipat ganda baris (bukan satu baris terus memanjang) perlu `textAutoResize = 'HEIGHT'` **dan** `layoutSizingHorizontal = 'FILL'` diset eksplisit — tidak otomatis mengikuti induk meski induknya sendiri `FILL`.

---

## 4. Keputusan pemilik proyek sesi ini

**Cakupan state ST-09.** Blueprint §11.2 ST-09 mewajibkan setiap layar menggambar, selain Normal, juga state §9.2 yang mengubah tata letak (kosong, galat memblokir, tombol nonaktif beralasan). Ditemukan sebagai kesenjangan pertengahan sesi — 17 layar tadinya hanya digambar Normal + catatan teks (mengikuti pola sesi 9). Ditanyakan ke pemilik proyek; dipilih: tambah frame state terpisah untuk **layar kunci saja** — SCR-A04 (galat memblokir penyimpanan email terpakai), SCR-M01 (kosong hasil filter, dengan tombol Reset Filter), SCR-M04 (Nonaktifkan Akun terkunci beserta alasannya). Empat belas layar lain **tetap** hanya Normal + catatan teks — **ini keterbatasan yang diketahui**, bukan kelalaian, dan menyusul di sesi kerja berikutnya bila diperlukan.

**U-99 dan U-02** — lihat Catatan Penutupan masing-masing di `docs/design/AUDIT_UIB.md` §6.

---

## 5. Yang belum / menyusul

- **Giliran git** — branch, commit, push, PR. Menunggu peninjauan Anda dulu.
- **State layout-changing penuh** untuk 14 dari 17 layar Grup A/B/M (lihat §4) — opsional, di luar cakupan audit sepuluh sesi yang sudah selesai.
- **Grup layar lain** (di luar A/B/M) — jatah halaman 3 (`Grup Layar Lain`), dikerjakan mengikuti urutan fase `docs/ROADMAP.md`, **di luar** sepuluh sesi audit terjadwal (audit sudah ditutup — lihat `docs/design/AUDIT_UIB.md` §10.3).
- Tujuh temuan `Terbuka` dan satu `Ditunda` yang masih ada di register (U-14, U-32, U-63, U-96, U-97, U-98, U-100, U-60) — tidak berhubungan dengan Figma, menunggu dokumen sumbernya masing-masing berubah.

---

## 6. Prasyarat — diperiksa sendiri di awal sesi

Sama seperti sesi 9: `docs/design/FOUNDATION.md` (beku, tidak dibuka ulang), `docs/design/UI_BLUEPRINT.md` §4/§5/§8/§9/§11 (dibaca ulang penuh sesi ini lewat kutipan baris bertarget, bukan seluruh berkas sekali baca), dan catatan serah-terima sesi 9 untuk konteks nama variabel/komponen.
