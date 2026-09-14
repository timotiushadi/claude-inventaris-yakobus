# Serah-Terima — Audit UI Blueprint, Sesi 1 dari 10

**Ditulis:** 10 September 2026 · **Sesi:** 1 (penyiapan alat ukur)
**Branch:** belum dibuat — lihat §5

Catatan ini untuk sesi audit berikutnya. Bacanya setelah `CLAUDE.md`, `docs/INDEX.md`, dan
`docs/handoff/2026-09-10-checkpoint-2.6.md`, bukan sebagai penggantinya.

Sesi ini **tidak menulis kode aplikasi** dan tidak menyentuh `app/`, `routes/`, `database/`,
`tests/`, `resources/js/pages/`, maupun `resources/js/components/`.

---

## 1. Yang selesai

| Berkas | Isi |
| --- | --- |
| `docs/design/_source/UI_BLUEPRINT_v1_1_extracted.md` | Salinan provenance Blueprint, hasil ekstraksi mentah dari `.docx`. 1.111 baris |
| `docs/design/UIB_COVERAGE.md` | Matriks silang 114 layar × 5 bagian Blueprint |
| `docs/design/AUDIT_UIB.md` | Register temuan sepuluh sesi. Rangka + tiga temuan pertama |
| `docs/design/_source/tools/uib_extract.py` | Pembangkit salinan provenance |
| `docs/design/_source/tools/uib_coverage.py` | Pembangkit matriks |
| `docs/PARALLEL_SESSIONS.md` | Aturan serial-git untuk sesi paralel |

### Kesetiaan ekstraksi — diuji, bukan diasumsikan

Seluruh teks `.docx` dan seluruh teks markdown dinormalisasi lalu dibandingkan
karakter-per-karakter: **68.819 karakter, identik**. Dokumen tidak memuat footnote,
hyperlink, maupun gambar, jadi tidak ada isi yang tertinggal di luar `word/document.xml`.

sha256 dokumen sumber: `0ca540d22724a8f86a76952d1264059c36167b727b46eb5c4aa29ff924b06331`.

Satu-satunya penyesuaian mekanis: tabel Word ditulis ulang sebagai tabel pipa Markdown
(baris pertama jadi header + baris pemisah), dan `|` di dalam sel di-escape. Tercatat di
kepala berkas.

### Matriks — angka, bukan penilaian

| Bagian | Eksplisit | Rentang | Kolektif | Terisi | Kosong |
| --- | ---: | ---: | ---: | ---: | ---: |
| §5 Screen Inventory | 114 | 0 | 0 | 114 | 0 |
| §7 Akses Role | 99 | 8 | 0 | 107 | 7 |
| §8 Responsif | 94 | 0 | 20 | 114 | 0 |
| §9.2 State | 75 | 7 | 0 | 82 | 32 |
| §10.1 Traceability | 102 | 12 | 0 | 114 | 0 |

Ketujuh sel kosong §7 seluruhnya Grup H (Portal Vendor). Ke-32 sel kosong §9.2 tersebar di
sepuluh grup. **Keduanya belum diverifikasi dan bukan temuan.**

---

## 2. Kenapa `R` dan `G` ada di matriks

Tiga bagian Blueprint memakai rujukan ringkas yang tidak menyebut ID satu per satu:

- §7: `SCR-A04–A07`, `SCR-M01–M05`
- §8: "seluruh SCR-L", "seluruh SCR-M"
- §9.2 dan §10.1: `SCR-H01–H07`

Tanpa memekarkan rujukan itu, matriks akan melaporkan 20-an sel kosong palsu. Pemekaran
dilakukan mesin, dan hasilnya ditandai terpisah — `R` untuk rentang, `G` untuk kolektif —
supaya sesi verifikasi tahu layar mana yang **tidak punya baris sendiri** di bagian tersebut.

`R` dan `G` sah menurut dokumen. Bukan temuan.

---

## 3. Tiga temuan pertama

Ketiganya diberikan pemilik proyek sebagai hal yang sudah diketahui sebelum audit dimulai,
bukan hasil penilaian sesi ini. Rincian di `docs/design/AUDIT_UIB.md` §6.

| No | Tingkat | Ringkasan |
| --- | --- | --- |
| U-01 | Minor | Label versi bertentangan: nama berkas `v1_1`, baris penutup dokumen "UIB v1.0". C12 berstatus Closed, tetapi yang ditutup hanya pencatatannya di `INDEX.md` — pertanyaannya tidak pernah dijawab |
| U-02 | Major | Prototipe Grup A+B hilang permanen (C9). Blueprint kini satu-satunya pemegang spesifikasi struktural layar; `FOUNDATION.md` hanya menjawab pertanyaan visual |
| U-03 | Minor | §11 "Catatan Penyerahan ke Google Stitch" usang; sasaran pindah ke Figma, dikerjakan sesi 9–10 |

Penomoran `U-NN` dipilih agar tidak bertabrakan dengan `C1`–`C13` di
`docs/CONTEXT_VALIDATION_CONFLICTS.md`. Nomor tidak pernah didaur ulang.

---

## 4. Keputusan pemilik proyek di sesi ini

1. **Sesi 1 menyiapkan alat ukur, tidak menilai isi Blueprint.** Verifikasi sel kosong
   ditunda ke sesi berikutnya.
2. **Sesi paralel: serial di tahap git.** Baca dan analisis boleh paralel; hanya satu sesi
   memegang giliran git. Alasannya: satu working tree, satu `HEAD`, satu index — bukan tiga
   salinan repositori. Ditulis di `docs/PARALLEL_SESSIONS.md`.
3. **Aturan itu ditulis sebagai berkas terpisah**, bukan disisipkan ke `CLAUDE.md`, dengan
   satu baris penunjuk dari `CLAUDE.md` §Cara Kerja. Alasannya: aturan koordinasi bukan
   konvensi coding, dan tidak layak menumpang commit audit.
4. **Q-A4 — branch audit dicabang setelah 2.5 masuk `main`** (opsi C), lewat PR, bukan merge
   lokal. Alasannya: `feat/2.5-authentication` belum pernah ada di GitHub sama sekali; jalur
   PR sekaligus membuat salinannya di luar disk Windows.
5. **Izin hapus berkas diberikan** untuk membersihkan `.git/index.lock` yang tertinggal dari
   sesi paralel.
6. **Blueprint hasil audit akan tinggal di `docs/design/UI_BLUEPRINT.md`** — nama tanpa nomor
   versi, versi dinyatakan di blok kepala berkas. Alasannya: satu rak dengan dokumen desain
   lain, `INDEX.md` § UI / UX sudah menunjuk rak itu, dan nama tanpa versi berarti rujukan
   silang tidak perlu diubah tiap revisi. Berkas `.docx` tetap di `docs/requirement/` sebagai
   asal yang beku. Jatuh tempo pembuatannya sesi 9 atau 10, bukan sekarang.
7. **Sesi ini berhenti setelah alat ukur selesai.** Verifikasi isi Blueprint tidak dimulai —
   itu milik sesi tersendiri.

---

## 5. Keadaan repositori saat sesi ditutup

Checkpoint 2.5 sudah masuk `main` lewat **PR #13**, di-merge 10 September 2026 setelah kedua
check CI hijau (`lint · typecheck · test` dan `migrate · seed (MySQL)`). `main` = `1fea45a`.
Issue #12 tertutup lewat `Closes #12`.

Kerja sesi ini dipecah jadi dua branch dengan maksud terpisah:

| Branch | Isi |
| --- | --- |
| `docs/parallel-session-protocol` | `docs/PARALLEL_SESSIONS.md` + penunjuknya di `CLAUDE.md` §Cara Kerja + koreksi §Batasan lingkungan agent |
| `audit/uib-sesi-01-instrumen` | Lima berkas alat ukur audit + catatan serah-terima ini |

Keduanya dicabang dari `main` dan isinya tidak beririsan.

> **Koreksi 13 September 2026 (sesi 2).** Paragraf di bawah sudah tidak berlaku. Kedua branch
> **sudah ter-push dan ter-merge** ke `main`: `docs/parallel-session-protocol` lewat PR #14
> (commit `ee875c0`), `audit/uib-sesi-01-instrumen` lewat PR #15 (commit `b915222`).
> `main` kini `9906abd`. Diperiksa dengan `git log --oneline` dan `git branch -a`, bukan dari
> catatan. Teks aslinya dipertahankan di bawah sebagai jejak keadaan saat sesi 1 ditutup.

**Push dan merge belum dilakukan.** Lingkungan agent tidak punya kredensial GitHub —
`git push` gagal dengan `could not read Username for 'https://github.com'`. Push selalu dari
Windows. Sesudah ter-push, PR dapat dibuka lewat panel browser (pemilik proyek login lebih
dulu) atau lewat tautan `/compare/main...<branch>?expand=1&title=&body=`.

`git add` dijalankan dengan path eksplisit, tidak pernah `-A` — lihat
`docs/PARALLEL_SESSIONS.md` §Aturan no. 4.

---

## 6. Pertanyaan terbuka yang belum dijawab

Sesi berikutnya **tidak boleh** menjawabnya sendiri.

| No | Pertanyaan | Akibat bila belum dijawab |
| --- | --- | --- |
| Q-A1 | Pembagian sepuluh sesi audit. Usulan yang diajukan: sesi 1 §0+§1+§2, sesi 2 §3+§4, sesi 3–5 §5 per kelompok grup, sesi 6 §6, sesi 7 §7, sesi 8 §8+§9, sesi 9 §10, sesi 10 §11 + konsolidasi | Cakupan sesi 2 tidak dapat ditentukan. Tabel kemajuan di `AUDIT_UIB.md` §5 sengaja dikosongkan |
| Q-A2 | Cakupan audit: seluruh §0–§11 dan seluruh Grup A–N, atau hanya yang in-scope Phase 2 | Belum menghalangi — matriks sudah mencakup seluruhnya |
| Q-A3 | Apakah audit hanya mencatat temuan, atau juga memperbaiki dokumen turunan | Menentukan apakah sesi verifikasi boleh menyunting apa pun |
| Q-A6 | Label versi Blueprint yang berlaku, `v1.0` atau `v1.1` | Isi temuan U-01 |

Lokasi akhir Blueprint hasil audit **sudah diputuskan** — `docs/design/UI_BLUEPRINT.md`,
lihat §4 no. 6. Yang belum: `docs/INDEX.md` § UI / UX masih menunjuk ke `.docx` dan harus
ikut diperbarui saat berkas itu lahir.

---

## 7. Hal teknis yang menghemat waktu sesi berikutnya

- **Jangan bekerja dari dokumen turunan di `docs/design/` saja.** Turunan tidak memuat
  seluruh isi Blueprint, dan pernah membuat sesi sebelumnya menyimpulkan lubang yang tidak
  ada. Pakai `docs/design/_source/UI_BLUEPRINT_v1_1_extracted.md`.
- **Matriks dibangkitkan mesin, jangan disunting tangan.** Bangkitkan ulang:
  ```
  python3 docs/design/_source/tools/uib_extract.py \
      docs/requirement/UI_Blueprint_Inventaris_v9_5_UIB_v1_1.docx \
      docs/design/_source/UI_BLUEPRINT_v1_1_extracted.md
  python3 docs/design/_source/tools/uib_coverage.py
  ```
  Keduanya idempoten — dijalankan dua kali menghasilkan berkas dengan md5 sama persis.
- **VM jembatan ke Windows punya `python3`, `unzip`, dan `node`; tidak punya PHP dan tidak
  punya kredensial GitHub.** Ekstraksi `.docx` cukup memakai pustaka bawaan Python
  (`zipfile` + `xml.etree`); `python-docx` tidak diperlukan.
- **Temuan sesi sebelumnya tidak pernah dihapus dari `AUDIT_UIB.md`.** Yang berubah hanya
  statusnya, disertai tanggal dan alasan. Temuan yang ternyata salah tetap tinggal,
  berstatus `Ditolak`.
- **Jangan percaya klaim hijau dari catatan — termasuk catatan ini.** Periksa sendiri
  keadaan repositori di awal sesi. Klaim "sudah di-push" di sesi ini terbukti benar hanya
  setelah `git branch -r` diperiksa; klaim "sudah di-merge" terbukti belum.
