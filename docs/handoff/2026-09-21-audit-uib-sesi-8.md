# Serah-Terima — Audit UI Blueprint, Sesi 8 dari 10

**Ditulis:** 21 September 2026 · **Sesi:** 8 (menulis ulang Blueprint utuh sebagai v2.0)
**Branch:** `docs/uib-v2-sesi-08`, dicabang dari `main` di `49dcc76` · **Issue:** `#35`

Catatan ini untuk sesi 9. Bacanya setelah `CLAUDE.md`, `docs/INDEX.md`,
`docs/design/UI_BLUEPRINT.md`, dan `docs/design/AUDIT_UIB.md` — bukan sebagai penggantinya.

Sesi ini **tidak menulis kode aplikasi** dan tidak menyentuh `app/`, `routes/`, `database/`,
`tests/`, `resources/js/`, PRD, ROADMAP, ADR, dokumen arsitektur, maupun `FOUNDATION.md`.

Kode rujukan di catatan ini selalu disertai penjelasannya, kecuali di dalam kutipan berkas.

---

## 1. Yang selesai

| Berkas | Perubahan |
| --- | --- |
| `docs/design/UI_BLUEPRINT.md` | **Baru.** UI Blueprint v2.0 utuh, 1.554 baris, 120 layar, §0 sampai §11 |
| `docs/design/UIB_COVERAGE.md` | Dibangkitkan ulang dari Blueprint v2.0. 120 layar, tidak ada sel kosong selain Grup H di tabel akses (memang dikecualikan) |
| `docs/design/_source/tools/uib_coverage.py` | Sumbernya diarahkan ke `docs/design/UI_BLUEPRINT.md`; tetap dapat membaca salinan provenance v1.1 |
| `docs/INDEX.md` | Bagian UI / UX menunjuk Blueprint v2.0; berkas `.docx` dinyatakan sebagai asal yang beku |
| `docs/design/AUDIT_UIB.md` | 85 temuan ditutup; tiga temuan baru U-96, U-97, U-98; rekapitulasi, aritmetika pembagian sesi, riwayat berkas, dan §8.5 diperbarui |
| `docs/handoff/2026-09-21-audit-uib-sesi-8.md` | Catatan ini |

Empat commit dipisah per bagian: kepala + §0–§4 (`f1c4b8d`), §5 (`0d1c4b2`), §6–§10 (`cedefd6`),
§11 + alat + register (`c0954f0`).

**Keadaan register setelah sesi ini:** 98 temuan — 90 `Ditutup`, 7 `Terbuka`, 1 `Ditunda`.
Yang masih terbuka: U-02 (prototipe hilang, ditutup di sesi 10), U-14 (tema gelap),
U-32 (dasar OCR), U-63 (angka pemakaian master per tenant), dan tiga temuan baru di bawah.

---

## 2. Prasyarat — diperiksa sendiri di awal sesi

1. **Keadaan repositori:** `main` di `49dcc76`, working tree bersih selain
   `.claude/settings.local.json` dan `Claude outputs/`.
2. **Sesi khusus benar-benar selesai.** Setiap baris pekerjaan §8.2 register punya jejak di
   dokumen tujuannya: tabel kapabilitas lihat per modul ada di PRD-10 dengan lima belas baris;
   seeder memuat kapabilitas lihat; `tests/Feature/Authorization/PermissionMatrixSeedTest.php`
   ada; `CLAUDE.md` menulis `3 tenant / 7 role / 57 permission / 180 role_permissions`.
3. **Kesetiaan salinan provenance dibuktikan ulang:** ekstraksi dengan `uib_extract.py`
   menghasilkan md5 `4ee03b6f16c0e76c3e41087a802f5eb4`, `diff` terhadap
   `docs/design/_source/UI_BLUEPRINT_v1_1_extracted.md` kosong, dan sha256 `.docx` cocok
   dengan `0ca540d22724a8f86a76952d1264059c36167b727b46eb5c4aa29ff924b06331`.

Rantai pemeriksaan kode tidak dijalankan: sesi ini tidak menyentuh kode.

---

## 3. Keputusan pemilik proyek di sesi ini

Seluruhnya jawaban pemilik proyek, dicatat juga di register §8.5.

1. **Pemecahan kerja dan bentuk berkas** — satu branch, empat commit per bagian; satu berkas
   Markdown utuh; tabel keadaan layar dipecah per grup; §11 berisi isi minimum untuk sesi 9.
2. **Tiga belas grup menu samping.** Keputusan H-12 (dua belas grup) dan H-10 (Tugas Saya jadi
   grup sendiri) tidak dapat berlaku sekaligus; angka dua belas dibaca sebagai hitungan
   sebelum Tugas Saya ditambahkan.
3. **Bahasa Portal Vendor** — batasan bahasa antarmuka mengikat aplikasi utama dan layar
   sebelum tenant dipilih. Sumber teks Portal Vendor dicatat terbuka di Blueprint §0.3.
4. **Angka pemakaian di layar master hanya untuk tenant aktif.** Rincian per tenant beserta
   totalnya (keputusan D-12) menunggu pengecualian tertulis di PRD-01 dan PRD-10; U-63 tetap
   terbuka. Panel penegas jangkauan dan penanda jangkauan per simpul tetap ditulis.
5. **Kunci "unggah setelah dicetak" hanya untuk BA Penghapusan.** Unggah PO ber-TTD terbuka
   selama PO berstatus Draft, tanpa penanda "sudah dicetak" yang tidak ada di PRD-07.
6. **Kedalaman kunci teks** — satu grup kunci per layar di `lang/id/ui.php`, ditambah kunci
   untuk judul layar dan tombol.
7. **Ganti Role dan Tambah Jenis Barang menjadi dialog**, bukan layar baru.
8. **Kapabilitas tiga layar baru** — Buku Perpindahan mengikuti kapabilitas lihat Pemindahan;
   Cetak BA Penghapusan mengikuti kapabilitas lihat Penghapusan; Batalkan PO mengikuti
   wewenang Buat PO. Dicatat sebagai U-96.
9. **Penutupan temuan** — temuan yang obatnya seluruhnya di Blueprint ditutup di sesi ini.

---

## 4. Tiga temuan baru

| No | Tingkat | Inti | Tempat perbaikan |
| --- | --- | --- | --- |
| U-96 | Major | Buku Perpindahan dan Cetak BA Penghapusan tidak tercantum pada kapabilitas lihat mana pun, dan Batalkan PO tidak punya baris kewenangan | PRD-10 dan seed |
| U-97 | Minor | Ambang peringatan menjelang batas 60 hari sesi vendor, dan nasib sesi kerja beserta token saat PO dibatalkan | PRD-07 |
| U-98 | Major | Langkah yang memindahkan catatan Buku Perpindahan ke "Ditutup di Asal" tidak tertulis, dan tindakan pemulihan catatan Tertahan tidak ditetapkan | PRD-05 |

Ketiganya ditulis di Blueprint sebagai catatan terbuka, bukan sebagai aturan karangan. Nilai
tabel akses yang bersangkutan diberi tanda † dan dijelaskan di catatan AC-08.

---

## 5. Pemeriksaan mekanis yang dijalankan

Seluruhnya dijalankan ulang setelah suntingan terakhir.

| Pemeriksaan | Hasil |
| --- | --- |
| Jumlah layar §5 | 120, tanpa nomor ganda. A 10 · B 2 · C 16 · D 2 · E 7 · F 11 · G 15 · H 7 · I 16 · J 6 · K 4 · L 15 · M 5 · N 4 |
| Kelengkapan per bagian | Setiap layar punya tepat satu baris di §8, §9.2, dan §10.1; §7 memuat 113 baris (Grup H dikecualikan) |
| Prioritas perangkat | 22 + 27 + 71 = 120; angka di kolom Jumlah cocok dengan isi daftarnya |
| Grup kunci `lang/id/` | 120 grup, tidak ada yang bertabrakan |
| Rujukan layar | Tidak ada nomor layar yang dipakai di §0–§11 tetapi tidak ada di §5, selain dua nomor pensiun yang memang disebut sebagai pensiun |
| Tabel Markdown | 69 tabel di Blueprint, jumlah kolom seragam; kutipan ber-`\|` di-escape |
| Nama warna | Tidak ada di Blueprint |
| Register | Baris status berurutan U-01…U-98, blok §6 sama urutannya, status di blok sama dengan status di tabel, rekapitulasi diadu sel demi sel dengan hitungan silang tingkat × status |
| Matriks cakupan | Dibangkitkan dua kali menghasilkan md5 sama; tidak ada sel kosong selain Grup H di kolom tabel akses |

---

## 6. Hal teknis yang menghemat waktu sesi 9

- **Tabel akses dibangkitkan, bukan ditulis tangan.** Skrip penurunannya memakai dua masukan:
  matriks tindakan dan tabel kapabilitas lihat PRD-10. Aturannya: layar memperoleh `✓` bila
  role memegang salah satu kapabilitas tindakan yang dilayani layar itu, `L` bila hanya
  memegang kapabilitas lihat atau wewenang tanda tangan fisik, dan `—` bila keduanya tidak
  ada. Bila PRD-10 berubah, tabel §7 dibangkitkan ulang dengan aturan yang sama — jangan
  menyunting selnya satu per satu.
- **Tabel §10.1, §10.2, dan §10.3 berasal dari satu berkas data.** Kolom aturan non-fungsional
  di §10.1 diambil dari §10.3, dan §10.2 dihitung dari kolom kebutuhan fungsional §10.1.
  Menyunting salah satunya sendirian akan membuat ketiganya berselisih lagi — itu isi temuan
  U-88 dan U-95 yang baru ditutup.
- **Alat ukur cakupan kini membaca Blueprint v2.0.** `python3 docs/design/_source/tools/uib_coverage.py`
  dari akar repo. Idempoten: dijalankan dua kali menghasilkan berkas dengan md5 sama.
- **Menyunting berkas besar lewat skrip berjangkar** tetap terbukti: setiap skrip memeriksa
  jangkarnya muncul tepat sekali sebelum menulis, dan menolak jalan dua kali. Register kini
  5.094 baris dan Blueprint 1.554 baris; keduanya terlalu besar untuk disunting dengan tangan.
- **Periksa baris yang terhapus di `git diff`, bukan hanya yang ditambahkan.** Suntingan
  register sesi ini menghasilkan 261 baris terhapus, seluruhnya baris status dan blok temuan
  yang memang diganti karena statusnya berubah.
- **Gembok git:** pola memindahkan berkas gembok dengan `mv` sebelum dan sesudah setiap commit
  tetap dipakai. Izin hapus berkas tidak diminta di sesi ini karena pola `mv` sudah cukup;
  sisa `.git/objects/*/tmp_obj_*` dibersihkan pemilik proyek dari Git Bash bila mengganggu.
- **Jangan percaya klaim hijau dari catatan — termasuk catatan ini.** Seluruh klaim handoff
  sesi khusus yang diperiksa kali ini terbukti benar; itu bukan alasan berhenti memeriksa.

---

## 7. Catatan untuk sesi 9

### Jumlah layar final

**120 layar.** Rinciannya di Blueprint §5, beserta tabel perubahan dari 114 layar v1.1.
Nomor `SCR-F07` (Pinjam Antar Tenant) dan `SCR-F10` (Konfirmasi Pemindahan saat Periode Audit)
dipensiunkan dan tidak dipakai ulang.

Cakupan Figma sesi 9 dan 10 ada di Blueprint §11.1: sesi 9 mengerjakan design system dan lima
komponen bersama; sesi 10 mengerjakan Grup A (10 layar), Grup B (2 layar), dan Grup M (5 layar)
beserta dua kerangka aplikasi.

### Komponen bersama yang dibutuhkan Figma

Dari Blueprint §11.2 butir ST-04:

| Komponen | Varian yang wajib ada |
| --- | --- |
| Penanda Status (Kanal 1) | Empat kelompok yang dipilih dari tiga penanda perilaku status, bukan dari nama status |
| Penanda Kondisi Transaksi (Kanal 2) | Empat kondisi daftar tertutup PRD-02, beserta varian Terlambat Dikembalikan dan Tertahan |
| Pita Draft (Kanal 3) | Satu bentuk, selebar halaman dan selebar kartu |
| Indikator Tenant Aktif | Tiga tenant; keadaan dapat diklik dan tidak dapat diklik |
| Kartu Hasil Scan | Dipakai di layar hasil pindai aset dan di keranjang Portal Vendor |

Bentuk dan token seluruhnya dari `docs/design/FOUNDATION.md`; Blueprint sengaja tidak menyebut
warna.

### Keputusan yang masih terbuka

| Hal | Temuan | Menunggu |
| --- | --- | --- |
| Tema gelap | U-14 | ADR-0009 masih berstatus Proposed. Sesi 9 **tidak** menggambar tema gelap (ST-11) |
| Dasar pembacaan invoice | U-32 | Keputusan tertunda `docs/ROADMAP.md` §9 butir 4.11, jatuh tempo Fase 4 |
| Angka pemakaian master per tenant | U-63 | Pengecualian tertulis di PRD-01 dan PRD-10 |
| Kapabilitas tiga layar baru | U-96 | PRD-10 dan seed |
| Ambang peringatan sesi vendor, akibat pembatalan PO | U-97 | PRD-07 |
| Pemulihan catatan Tertahan, pemicu Ditutup di Asal | U-98 | PRD-05 |
| Sumber teks Portal Vendor | U-13 (ditutup, catatan terbuka) | Klarifikasi ADR-0010, sebelum Fase 7 |
| Prototipe Grup A+B yang hilang | U-02 | Ditutup di sesi 10 sebagai kondisi yang diterima (H-20) |

### Pertanyaan yang wajib dibawa ke pemilik proyek di sesi 9

**Daftar kondisi transaksi di `docs/design/FOUNDATION.md` §4 tertinggal dari PRD-02.**
FOUNDATION mendaftar empat butir dengan Terlambat Dikembalikan sebagai butir tersendiri dan
tanpa Dalam Proses Hibah Antar Tenant. PRD-02 kini menjadikan Terlambat Dikembalikan sebagai
varian dan menambah Dalam Proses Hibah Antar Tenant beserta varian Tertahan.

Keputusan pemilik proyek 16 September 2026: FOUNDATION tetap beku, Blueprint menunjuk FOUNDATION
untuk **bentuk** dan PRD-02 untuk **isi** — dan apakah daftar di FOUNDATION ikut diperbarui
**ditimbang ulang di sesi 9**, saat design system Figma disusun. Pertanyaannya: apakah
`FOUNDATION.md` §4 diperbarui agar sejalan dengan PRD-02, atau tetap beku dengan catatan
bertanggal yang menunjuk PRD-02. Pilihan pertama menyentuh dokumen yang selama ini dinyatakan
beku; pilihan kedua membiarkan dua dokumen berselisih isi, walaupun urutan sumber kebenaran
sudah menyelesaikannya.

---

## 8. Keadaan repositori saat sesi ditutup

| Hal | Keadaan |
| --- | --- |
| Remote | `https://github.com/timotiushadi/claude-inventaris-yakobus.git` |
| Default branch | `main` di `49dcc76` saat sesi dimulai |
| Branch kerja | `docs/uib-v2-sesi-08` |
| Issue | `#35` |
| Commit | Lima, dipisah per maksud: kepala + §0–§4 · §5 · §6–§10 · §11 + alat + register · catatan ini |

`git add` dijalankan dengan path eksplisit, tidak pernah `-A` (`docs/PARALLEL_SESSIONS.md`
§Aturan no. 4). `git push` dari Windows; issue, PR, dan merge lewat panel browser yang sudah
login. Kata kunci penutup issue di GitHub hanya bahasa Inggris — `Closes #35`.

---

## 9. Aturan kerja yang berlaku

- Kumpulkan pertanyaan terbuka **sebelum** mulai, sajikan untung-ruginya dalam tabel beserta
  saran, tunggu jawaban. Sembilan keputusan sesi ini mengubah bentuk keluaran, dan tiga di
  antaranya muncul di tengah pekerjaan, bukan di awal.
- **Bahasa Indonesia, dan setiap kode rujukan dijelaskan dengan kalimat biasa di sebelahnya** —
  termasuk di pesan percakapan dan laporan review.
- Menemukan pertentangan antar dokumen: **STOP, laporkan, jangan mengarang aturan**
  (`docs/ROADMAP.md` §22). Sesi ini berhenti tiga kali: angka pemakaian master, kapabilitas tiga
  layar baru, dan dua lubang PRD yang menjadi U-97 dan U-98.
- Blueprint tidak menambah, mengubah, atau menafsirkan ulang requirement. Yang perlu berubah
  naik ke PRD lebih dulu, lalu ADR baru bila perlu.
- Commit dipisah per maksud. ADR Accepted dan `FOUNDATION.md` tidak dibuka ulang.
- Temuan tidak pernah dihapus; yang berubah hanya statusnya, disertai tanggal dan alasan di
  kolom Catatan Penutupan.
- Satu sesi memegang giliran git pada satu waktu (`docs/PARALLEL_SESSIONS.md`).
