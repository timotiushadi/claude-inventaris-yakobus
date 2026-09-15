# Serah-Terima — Audit UI Blueprint, Sesi 2 dari 10

**Ditulis:** 13 September 2026 · **Sesi:** 2 (§0 Batasan · §1 Persona · §2 Primary Task · §3 IA · §4 Global Navigation)
**Branch:** `audit/uib-sesi-02-seksi-0-4`, dicabang dari `main` di `9906abd`

Catatan ini untuk sesi 3. Bacanya setelah `CLAUDE.md`, `docs/INDEX.md`,
`docs/handoff/2026-09-10-checkpoint-2.6.md`, dan `docs/handoff/2026-09-10-audit-uib-sesi-1.md`
— bukan sebagai penggantinya.

Sesi ini **tidak menulis kode aplikasi** dan tidak menyentuh `app/`, `routes/`, `database/`,
`tests/`, `resources/js/pages/`, maupun `resources/js/components/`.

---

## 1. Yang selesai

| Berkas | Perubahan |
| --- | --- |
| `docs/design/AUDIT_UIB.md` | Empat belas temuan baru **U-04 s/d U-17**. Kolom `Urgensi Fase` dan `Lintas-seksi` ditambahkan ke tabel status §4, tiga baris lama ikut diisi. §3 memperoleh dua sub-bagian penjelas. §5 diisi pembagian sepuluh sesi. Rekapitulasi dan riwayat diperbarui |
| `docs/handoff/2026-09-10-audit-uib-sesi-1.md` | Koreksi bertanggal: §5 menyatakan push dan merge belum dilakukan, padahal keduanya sudah ter-merge. Teks asli dipertahankan |
| `docs/INDEX.md` | § UI / UX: dua rujukan `requirement/…` diberi awalan `docs/`, samakan dengan entri lain di berkas yang sama |
| `docs/handoff/2026-09-13-audit-uib-sesi-2.md` | Catatan ini |

Rekapitulasi register setelah sesi ini: **17 temuan** — 1 Blocking, 5 Major, 11 Minor, seluruhnya
`Terbuka`. Menurut Urgensi Fase: 10 `Sekarang`, 7 `Nanti`.

---

## 2. Kesetiaan bahan — diuji ulang, bukan diwarisi

Salinan provenance sesi 1 tidak dipercaya begitu saja. Tiga pemeriksaan dijalankan sendiri:

1. **sha256 `.docx` sumber** cocok dengan yang tercatat di `AUDIT_UIB.md`:
   `0ca540d22724a8f86a76952d1264059c36167b727b46eb5c4aa29ff924b06331`.
2. **Ekstraksi ulang** dengan `uib_extract.py` menghasilkan berkas ber-md5 identik dengan
   `docs/design/_source/UI_BLUEPRINT_v1_1_extracted.md` (`4ee03b6f16c0e76c3e41087a802f5eb4`).
   Alatnya memang idempoten seperti diklaim sesi 1.
3. **Pembandingan mandiri di luar alat sesi 1** — seluruh `<w:t>` di `word/document.xml`
   diadu dengan isi markdown setelah normalisasi: **67.547 karakter, sama persis**. Dokumen
   tidak memuat `w:drawing`, `w:hyperlink`, `w:txbxContent`, dan `footnotes.xml`-nya kosong,
   jadi tidak ada isi yang tertinggal di luar `document.xml`.

`docs/requirement/extracted_requirement.txt` (MRD v9.5) juga diadu dengan `.docx`-nya sendiri —
teksnya sama. Dua-duanya layak dipakai sesi berikutnya tanpa ekstraksi ulang.

---

## 3. Keputusan pemilik proyek di sesi ini

Empat pertanyaan diajukan sebelum satu baris pun ditulis. Semua jawaban di bawah adalah jawaban
pemilik proyek, bukan kesimpulan sesi ini.

1. **Q-B1 — Pembagian sepuluh sesi ditetapkan.** Menutup Q-A1 yang menggantung sejak sesi 1.
   Sesi 1 alat ukur · 2 §0–§4 · 3 Grup A–D (27 layar) · 4 Grup E–H (38) · 5 Grup I–L (40) ·
   6 Grup M–N (9) + lubang riwayat akun · 7 §6–§10 · 8 Blueprint v2.0 utuh + §11 untuk Figma ·
   9 Figma design system + 5 komponen bersama · 10 Figma Grup A, B, M + penutupan.
   Sesi 1–8 dokumen, sesi 9–10 Figma. Jumlah layar sesi 3–6 berjumlah tepat 114.

2. **Q-B2 — Audit mencatat, dan boleh mengoreksi fakta yang terbukti lewat perintah.**
   Bukan mengoreksi isi requirement. Dua koreksi dijalankan (§1 tabel), keduanya dapat
   dibuktikan ulang dengan `git log` dan `ls`. Semua yang bersifat penafsiran tetap masuk
   register sebagai temuan.

3. **Q-B3 — Kolom `Urgensi Fase` ditambahkan**, alih-alih menurunkan Tingkat temuan yang
   layarnya di luar fase berjalan. Alasannya: Tingkat harus tetap objektif dan stabil saat fase
   maju, sementara mendesak-tidaknya tetap perlu terbaca sekali lihat. Definisi lengkap di
   `AUDIT_UIB.md` §3.

4. **Q-B4 — Membandingkan lintas bagian diizinkan**, dan temuannya ditandai `lintas-seksi`
   beserta sesi yang wajib memeriksa sisi seberangnya. Alasannya: tiga temuan terberat sesi ini
   (U-04, U-05, U-15) hanya terlihat saat §0–§4 diadu dengan §5 dan §7 — tanpa izin ini,
   pertentangan Blueprint dengan dirinya sendiri akan lolos sampai sesi 7.

**Satu penyimpangan kecil dari rencana yang disetujui**, dicatat terbuka: rencana menyebut tiga
temuan lama diisi `Nanti` semua. U-02 justru diisi `Sekarang` — prototipe Grup A+B yang hilang
mengenai layar Grup A+B yang sedang dibangun, jadi `Nanti` akan keliru. Bila pemilik proyek
tidak setuju, satu kata itu tinggal diubah.

---

## 4. Empat belas temuan — ringkas

Rincian lengkap dengan kutipan dan sumber ada di `docs/design/AUDIT_UIB.md` §6.

| No | Tingkat | Urgensi | Inti |
| --- | --- | --- | --- |
| U-04 | **Blocking** | Sekarang | §3 menaruh Pemilihan Tenant sebagai simpul wajib; §5 melompatinya bila pengguna punya satu tenant. MRD FR-21 tahap 3 tanpa syarat. Kena checkpoint 2.6 yang sedang dikerjakan |
| U-05 | Major | Nanti | Kolom "Yang TIDAK Boleh Muncul" menyembunyikan layar yang matriks berikan — Admin pada sesi audit, Sarpras pada penghapusan dan master data |
| U-06 | Major | Sekarang | "Tugas Saya" hanya ada di bottom nav ponsel. Tidak ada di §3 maupun shell desktop, padahal N-05 mengikat dan SCR-B02 in-scope |
| U-07 | Minor | Sekarang | Pencarian global hanya di Top Bar desktop; tidak ada jalan masuk di ponsel |
| U-08 | Minor | Sekarang | Notifikasi dan Profil muncul dua kali: simpul 13 di §3 dan Top Bar §4.1 |
| U-09 | Major | Sekarang | Bentuk tiga kanal hanya "disarankan". Kewajiban tiga komponen terpisah cuma ada di `FOUNDATION.md`, yang berperingkat di bawah Blueprint |
| U-10 | Minor | Nanti | Isi Kanal 2 berbeda di MRD, Blueprint, dan `FOUNDATION.md`. Penanda BR-126 hilang dari Blueprint |
| U-11 | Minor | Sekarang | "Badge padat berwarna" mengundang warna sukses dan pemetaan berbasis nama status |
| U-12 | Minor | Nanti | Dasar K-03 dan K-04 tidak memuat kalimat batasannya |
| U-13 | Minor | Sekarang | §0 tidak punya batasan bahasa antarmuka; label Indonesia ditulis sebagai teks jadi (ADR-0010) |
| U-14 | Minor | Nanti | Tidak ada tempat untuk kendali tema. Berlaku bila ADR-0009 naik ke Accepted |
| U-15 | Major | Sekarang | "Lupa Kata Sandi" ditautkan SCR-A01 tapi tidak punya ID layar — padahal halamannya sudah hidup di repo. Pengulangan pola C10 |
| U-16 | Minor | Nanti | Kewenangan Auditor v6.0 "TTD BA Rekap Audit" tidak tercermin di persona |
| U-17 | Minor | Sekarang | N-02 menambah kewajiban konfirmasi dan pendaratan di Dashboard, di luar FR-21 tahap 5 |

### Yang paling mendesak

**U-04 mengenai checkpoint 2.6 Tenant Selection — yang berikutnya dikerjakan.** Selama belum
diputuskan, pembangun 2.6 harus memilih antara dua bacaan Blueprint, dan memilih diam-diam
berarti mengarang aturan (ROADMAP §22). Ini satu-satunya temuan Blocking dari tujuh belas.

U-06, U-08, dan U-17 mengenai checkpoint 2.7 dan 2.9 yang menyusul.

---

## 5. Yang diperiksa, ternyata BUKAN temuan

Dicatat supaya sesi berikutnya tidak memeriksanya ulang.

| Yang diperiksa | Hasil |
| --- | --- |
| **C10 — Blueprint vs `INDEX.md` soal "Menu profil"** | Sudah sepakat. Blueprint §5 memuat SCR-A04 Profil Pengguna dan SCR-A05 Ubah Kata Sandi; `INDEX.md` § In Scope memuat keduanya; ROADMAP §20 checkpoint 2.8 juga. Tidak perlu dibuka lagi |
| **K-01 s/d K-10 setelah ADR-0006 s/d ADR-0010** | Kesepuluhnya tetap berlaku; tidak ada yang gugur. Tidak satu pun bagian §1–§4 mengandaikan registrasi publik, verifikasi email, 2FA, atau passkey. SCR-A04 tidak punya tombol hapus akun — sejalan ADR-0008. Yang kurang hanyalah batasan untuk bahasa antarmuka, dan itu U-13 |
| **§4.2 vs densitas baris 44/56px dan target sentuh 44px** | Tidak bertentangan. Blueprint diam soal ukuran; `FOUNDATION.md` §3 yang mengisinya, dan "tombol SCAN 56px, satu-satunya tombol berisi aksen di bar itu" cocok dengan "tombol tengah menonjol" di §4.2 |
| **Tujuh role §1 dan §2 vs matriks PRD-10 FR-21** | Jumlah dan nama sama persis. Kewenangan tambahan Auditor sejak v6.0: ubah status saat audit tercermin (§2 P-07 no. 5), scan QR tercermin (no. 2), TTD BA Rekap Audit **tidak** — itu U-16 |
| **§3 dan §4 vs BR-167 dan K-01 s/d K-03** | Cocok. Tidak ada simpul lintas tenant di pohon navigasi, N-03 melarang angka gabungan, indikator tenant wajib tampil di semua screen pada kedua shell |
| **`R` dan `G` di `UIB_COVERAGE.md`** | Tidak diperiksa ulang sesi ini — sesi 1 sudah menyatakannya sah menurut dokumen, dan bagian yang memakainya (§7–§10) jatah sesi 7 |

---

## 6. Hal teknis yang menghemat waktu sesi 3

- **Pakai salinan provenance, bukan dokumen turunan di `docs/design/`.** Peringatan sesi 1 masih
  berlaku dan terbukti lagi: tiga temuan sesi ini lahir dari membaca `_source/`, bukan turunan.
- **MRD v9.5 tidak perlu diekstrak ulang.** `docs/requirement/extracted_requirement.txt` sudah
  dibuktikan setia terhadap `.docx`-nya di sesi ini. Nomor barisnya berguna: Section 8 matriks
  kewenangan mulai baris 2077, FR-20 mulai 1606, FR-21 mulai 1729, Section 1.5 Out of Scope
  baris 96.

  > **Koreksi 15 September 2026 (sesi 3).** Keempat nomor baris di atas **salah** dan tidak
  > pernah cocok — berkasnya tidak berubah sejak 28 Agustus 2026 (md5 `5197af01768876167904bf244b25841a`).
  > Nomor yang benar, diperiksa dengan `grep -n` pada berkas yang sama:
  >
  > | Yang dicari | Baris |
  > | --- | --- |
  > | Section 1.5 Di Luar Lingkup (Out of Scope) | 125 |
  > | Section 8 Role & Hak Akses | 2783 |
  > | FR-18 Dashboard | 2098 |
  > | FR-20 Master Status Aset | 2151 |
  > | FR-21 Pengelolaan Pengguna, Role & Akses | 2301 |
  >
  > Teks aslinya dipertahankan di atas sebagai jejak. Kesimpulan sesi 2 yang bersandar pada
  > isi pasal-pasal itu tidak terpengaruh — yang keliru penunjuk barisnya, bukan bacaannya.
- **VM jembatan punya `python3`, `unzip`, dan `node`; tidak punya PHP dan tidak punya kredensial
  GitHub.** Ekstraksi `.docx` cukup pustaka bawaan (`zipfile` + `re`); `python-docx` tidak perlu.
- **Sunting `AUDIT_UIB.md` lewat skrip berjangkar, bukan tulis ulang seluruh berkas.** Berkasnya
  kini 744 baris dan akan terus tumbuh delapan sesi lagi. Skrip yang dipakai sesi ini berhenti
  dengan pesan galat bila jangkarnya tidak ditemukan tepat satu kali — itu yang menjaga temuan
  sesi sebelumnya tidak terhapus diam-diam.
- **Pakai `git --no-optional-locks` untuk perintah baca yang sederhana.** Ini
  menyelesaikan masalah `.git/index.lock` yang menyumbat sesi ini berjam-jam, dan sesi 2.5
  sebelumnya. Sebabnya: VM jembatan tidak boleh menghapus berkas di folder ter-mount, sedangkan
  `git status` dan `git diff` membuat lock lalu berusaha meng-`unlink`-nya. Gagal unlink berarti
  lock tertinggal, dan perintah git berikutnya mati dengan `Unable to create '.git/index.lock':
  File exists`. Bendera `--no-optional-locks` membuat git melewati lock itu sama sekali.

  `git add` dan `git commit` **tidak** bermasalah walau tanpa bendera tersebut — keduanya
  me-*rename* `index.lock` menjadi `index`, dan rename diizinkan meski hapus tidak. Terbukti di
  sesi ini, exit 0, tanpa lock tertinggal.

  Yang masih tertinggal: berkas sementara `.git/objects/*/tmp_obj_*` yang juga gagal di-unlink.
  Tidak menyumbat apa pun; dibersihkan `git gc` dari Windows bila mengganggu.

- **Ada gembok kedua: `.git/HEAD.lock`, dan bendera tadi tidak menolongnya.** `git commit`
  meninggalkannya tiap kali dijalankan, karena commit memang wajib menulis ref sedangkan
  `--no-optional-locks` hanya berlaku untuk perintah baca. Commit berikutnya mati dengan
  `cannot lock ref 'HEAD'`. Selama izin hapus belum diberikan, **setiap commit butuh satu
  `rm -f .git/HEAD.lock` dari Windows sebelum commit berikutnya**. Sesi ini memerlukannya dua
  kali, untuk dua commit.

  Ringkasnya, tiga keadaan yang berbeda dan jangan tertukar:

  | Perintah | Gembok yang ditinggalkan | Obat |
  | --- | --- | --- |
  | `git status`, `git log`, `git diff` tanpa argumen commit | `index.lock` | Jalankan dengan `git --no-optional-locks` — gembok tidak pernah dibuat |
  | `git diff <commit>`, `git diff --cached <commit>` | `index.lock` — **tetap tertinggal meski memakai bendera** | Hindari bila bisa. Bendera itu hanya melewati penguncian opsional; perintah ini menyegarkan index, dan penyegaran itu wajib mengunci |
  | `git add` | tidak ada | Tidak perlu apa-apa; `add` me-rename lock jadi `index` |
  | `git commit` | `HEAD.lock` | `rm -f .git/HEAD.lock` dari Windows sebelum commit berikutnya |

  Koreksi 14 September 2026: rumusan pertama butir ini menulis bahwa bendera tersebut menolong
  "setiap perintah git yang hanya membaca". Itu terlalu luas, dan terbukti salah pada
  `git diff <commit>` di sesi yang sama. Tabel di atas sudah dibetulkan.

- **`git checkout` dan `git pull` bisa gagal separuh jalan di folder ter-mount, tanpa pesan galat
  yang jelas.** Keduanya perlu menulis ulang berkas kerja, dan tulis-ulang itu butuh hapus. Yang
  terjadi di sesi ini: `git checkout main` memindahkan `HEAD` tetapi tidak mengembalikan isi
  berkas, sehingga tiga berkas terbaca sebagai "modifikasi belum di-commit" padahal isinya justru
  versi yang benar. `git pull` sesudahnya berhasil di bagian `fetch` — `origin/main` turun ke
  `f5deae0` — tetapi menolak memindahkan `main` karena melihat modifikasi itu.

  **Obatnya `git reset --mixed origin/main` dari Windows.** Perintah itu memindahkan branch dan
  index tanpa menyentuh berkas kerja sama sekali; karena isi berkasnya memang sudah sama dengan
  tujuan, `git status` langsung bersih. **Jangan** memakai `git checkout .` atau
  `git reset --hard` — keduanya menulis ulang berkas, dan justru itu yang bermasalah di sini.

  Sebelum memakai obat itu, buktikan dulu isinya memang sudah benar:
  `git --no-optional-locks diff origin/main --stat`. Berkas yang belum terlacak akan terbaca
  seolah "terhapus" — itu wajar, bukan kehilangan.

- **Hapus lock dari Windows pakai perintah yang cocok dengan terminalnya.** Terminal VS Code di
  mesin ini Git Bash, jadi `rm -f .git/index.lock` — bukan `del`, yang milik cmd.exe dan
  menghasilkan `command not found` di Git Bash.

- **Temuan tidak pernah dihapus.** Yang berubah hanya Status, disertai tanggal dan alasan di
  kolom Catatan Penutupan. Temuan yang ternyata salah tetap tinggal, berstatus `Ditolak`.
- **Jangan percaya klaim hijau dari catatan — termasuk catatan ini.** Sesi ini menemukan klaim
  "push dan merge belum dilakukan" di handoff sesi 1 yang ternyata sudah usang. Periksa sendiri
  `git log --oneline` dan `git branch -a` di awal sesi.

---

## 7. Pertanyaan terbuka yang belum dijawab

Sesi berikutnya **tidak boleh** menjawabnya sendiri.

| No | Pertanyaan | Akibat bila belum dijawab |
| --- | --- | --- |
| Q-A2 | Cakupan audit: seluruh §0–§11 dan seluruh Grup A–N, atau hanya yang in-scope Phase 2 | Pembagian sesi 3–6 sudah mengandaikan seluruh 114 layar, jadi pertanyaan ini praktis terjawab oleh Q-B1 — tetapi belum pernah dinyatakan |
| Q-A6 | Label versi Blueprint yang berlaku, `v1.0` atau `v1.1` | Isi temuan U-01. Jatuh tempo sesi 8 |
| U-04 | Pengguna bertenant tunggal: lewat SCR-A02 atau langsung ke Dashboard | **Menghalangi checkpoint 2.6.** Jawaban wajib turun sebelum 2.6 dikerjakan |
| U-06 | Di mana Tugas Saya masuk pada shell desktop | Menghalangi checkpoint 2.9 dan 2.12 |
| U-08 | Sidebar memuat dua belas grup atau tiga belas | Menghalangi `MenuBuilder` di checkpoint 2.9 |
| U-09 | Bentuk tiga kanal diwajibkan di Blueprint, atau Blueprint menunjuk `FOUNDATION.md` | Menentukan dokumen mana yang dipegang saat komponen penanda dibangun |
| U-17 | "Selalu mendarat di Dashboard" diangkat ke PRD, atau dinyatakan keputusan UI | Menghalangi checkpoint 2.7 |

Sepuluh temuan lain menunggu keputusan yang jatuh tempo di sesi 8, bukan sekarang. Seluruhnya
tercatat di `AUDIT_UIB.md` §6 pada bagian "Yang perlu diputuskan pemilik proyek".

---

## 8. Keadaan repositori saat sesi ditutup

| Hal | Keadaan |
| --- | --- |
| Remote | `https://github.com/timotiushadi/claude-inventaris-yakobus.git` |
| Default branch | `main` di `9906abd` saat sesi dimulai |
| Branch kerja | `audit/uib-sesi-02-seksi-0-4` |
| Commit | Dua, dipisah per maksud: register temuan + catatan serah-terima; koreksi faktual dokumen |

`git add` dijalankan dengan path eksplisit, tidak pernah `-A` — `docs/PARALLEL_SESSIONS.md`
§Aturan no. 4.

Lingkungan agent tidak punya kredensial GitHub. Pembuatan issue, `git push`, pembukaan PR, dan
merge seluruhnya dari Windows.

---

## 9. Aturan kerja yang berlaku

Tidak berubah dari sesi sebelumnya, dan terbukti berguna lagi di sesi ini:

- Kumpulkan pertanyaan terbuka **sebelum** mulai, sajikan untung-ruginya, tunggu jawaban.
  Empat pertanyaan sesi ini mengubah bentuk berkas keluaran, bukan sekadar gayanya.
- Menemukan konflik antar dokumen: **STOP, laporkan, jangan mengarang aturan** (ROADMAP §22).
- Dokumen sumber tidak menjawab sesuatu: **katakan, jangan diisi sendiri.**
- Commit dipisah per maksud.
- ADR Accepted dan `FOUNDATION.md` tidak dibuka ulang.
- Satu sesi memegang giliran git pada satu waktu (`docs/PARALLEL_SESSIONS.md`).
