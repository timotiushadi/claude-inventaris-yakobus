# Serah-Terima — Audit UI Blueprint, Sesi 3 dari 10

**Ditulis:** 15 September 2026 · **Sesi:** 3 (§5 Screen Inventory — Grup A, B, C, D · 27 layar)
**Branch:** `audit/uib-sesi-03-grup-a-d`, dicabang dari `main` di `2912a0a`

Catatan ini untuk sesi 4. Bacanya setelah `CLAUDE.md`, `docs/INDEX.md`,
`docs/handoff/2026-09-10-checkpoint-2.6.md`, `docs/handoff/2026-09-10-audit-uib-sesi-1.md`,
dan `docs/handoff/2026-09-13-audit-uib-sesi-2.md` — bukan sebagai penggantinya.

Sesi ini **tidak menulis kode aplikasi** dan tidak menyentuh `app/`, `routes/`, `database/`,
`tests/`, `resources/js/pages/`, maupun `resources/js/components/`.

---

## 1. Yang selesai

| Berkas | Perubahan |
| --- | --- |
| `docs/design/_source/tools/uib_coverage.py` | Pendeteksi baris diperbaiki — hanya sel tabel yang seluruhnya berisi daftar ID yang dihitung sebagai baris milik layar |
| `docs/design/UIB_COVERAGE.md` | Dibangkitkan ulang dengan alat itu. `SCR-A06` §7 `✓` → `R`, §9.2 `✓` → kosong; `SCR-F10` §9.2 `✓` → kosong. Sel kosong §9.2 naik dari 32 ke 34 |
| `docs/design/AUDIT_UIB.md` | Tujuh belas temuan baru **U-18 s/d U-34**, satu di antaranya (`U-21`) langsung `Ditutup`. Bukti tambahan pada U-04, U-06, U-13, U-14, U-15 tanpa nomor baru. Tabel kemajuan §5 baris sesi 3 jadi Selesai; rekapitulasi dan riwayat diperbarui |
| `docs/handoff/2026-09-13-audit-uib-sesi-2.md` | Koreksi bertanggal: empat nomor baris MRD di §6 salah sejak ditulis. Teks asli dipertahankan |
| `docs/handoff/2026-09-15-audit-uib-sesi-3.md` | Catatan ini |

Rekapitulasi register setelah sesi ini: **34 temuan** — 1 Blocking, 13 Major, 20 Minor.
33 `Terbuka`, 1 `Ditutup`. Menurut Urgensi Fase: 18 `Sekarang`, 16 `Nanti`.

---

## 2. Kesetiaan bahan — diuji sendiri, bukan diwarisi

Tiga pemeriksaan dijalankan sebelum satu baris pun dibaca sebagai bukti:

1. **sha256 `.docx` Blueprint** cocok dengan yang tercatat di `AUDIT_UIB.md`:
   `0ca540d22724a8f86a76952d1264059c36167b727b46eb5c4aa29ff924b06331`.
2. **Ekstraksi ulang** dengan `uib_extract.py` menghasilkan berkas ber-md5
   `4ee03b6f16c0e76c3e41087a802f5eb4` — identik dengan salinan provenance di repo.
3. **Keadaan repositori** diperiksa sendiri: `main` dan `origin/main` sama-sama di `2912a0a`,
   working tree bersih, tidak ada gembok git tertinggal.

`docs/requirement/extracted_requirement.txt` dipakai apa adanya sesuai catatan sesi 2 —
tetapi nomor barisnya tidak, lihat §5.

---

## 3. Keputusan pemilik proyek di sesi ini

Enam pertanyaan diajukan sebelum satu berkas pun disentuh. Semua jawaban di bawah adalah
jawaban pemilik proyek, bukan kesimpulan sesi ini.

1. **Q-C1 — Baris Sumber U-04 dibetulkan.** Kutipan "punya 1 tenant → langsung SCR-B01"
   ternyata berada di **§6 UF-01 baris 494**, bukan di §5. §5 Grup A tidak memuat alur
   percabangan apa pun. Kolom Bagian dan Lintas-seksi U-04 ikut berubah; pemeriksa sisi
   seberang berpindah dari sesi 3 ke **sesi 7**, yang memegang §6. Alasannya: preseden Q-B2 —
   audit boleh mengoreksi fakta yang dapat dibuktikan lewat perintah, dan ini terbukti dengan
   satu `grep`.

2. **Q-C2 — Dua layar hidup tanpa ID masuk sebagai bukti temuan lama, bukan nomor baru.**
   `confirm-password.tsx` ke U-15, `settings/appearance` ke U-14. Alasannya: keduanya
   pengulangan pola yang sudah punya nomor; membuka nomor baru berarti menulis temuan yang
   sama dengan kata lain.

3. **Q-C3 — Dashboard dicatat sebagai dua temuan terpisah.** U-22 untuk selisih isi blok,
   U-23 untuk lubang urutan precedence. Alasannya: keduanya butuh keputusan berbeda, dan satu
   baris status tidak dapat menutup dua keputusan sekaligus.

4. **Q-C4 — Alat ukur diperbaiki, bukan sekadar dicatat.** Perbaikan `uib_coverage.py` dibuat
   commit terpisah dari register temuan. Alasannya: sesi 4–6 membaca matriks itu; membiarkan
   `✓` palsu berarti mewariskan kesalahan yang sama ke tiga sesi berikutnya.

5. **Q-C5 — Sel kosong §9.2 dipecah menurut Urgensi Fase.** Empat layar Grup A jadi U-20
   (`Sekarang`), SCR-C10 jadi U-31 (`Nanti`). Alasannya: satu baris tidak dapat memikul dua
   Urgensi.

6. **Q-C6 — Nomor baris MRD dikoreksi di tempatnya**, di handoff sesi 2, dengan teks asli
   dipertahankan. Alasannya: sesi berikutnya biasanya membaca handoff terakhir saja.

---

## 4. Tujuh belas temuan — ringkas

Rincian lengkap dengan kutipan dan sumber ada di `docs/design/AUDIT_UIB.md` §6.

| No | Tingkat | Urgensi | Inti |
| --- | --- | --- | --- |
| U-18 | Major | Sekarang | SCR-A04 tidak menyatakan apakah pengguna boleh mengubah nama dan emailnya sendiri; `settings/profile` yang hidup justru menyediakannya lewat `PATCH` |
| U-19 | Minor | Sekarang | "Indikator tenant wajib di SEMUA screen" tidak punya pengecualian untuk layar pra-tenant; SCR-A06 memuat keterangan tenant, SCR-A07 tidak |
| U-20 | Major | Sekarang | SCR-A04, A05, A06, A07 tidak punya baris §9.2 — dan tidak satu pun dari tujuh pola cocok untuk layar pesan 403/404 |
| U-21 | Minor | Sekarang | Matriks cakupan menandai SCR-A06 dan SCR-F10 eksplisit padahal namanya hanya muncul di dalam baris layar lain. **Sudah ditutup** |
| U-22 | Major | Sekarang | `DASHBOARD_BLOCK_MAPPING.md` memuat tujuh isi dashboard yang tidak ada di FR-18 maupun SCR-B01 — termasuk satu-satunya Level 1 milik Romo dan Sekretariat |
| U-23 | Major | Sekarang | Urutan Source of Truth tidak menyebut `DASHBOARD_BLOCK_MAPPING.md`, jadi tidak ada dasar memilih saat ia bertentangan dengan Blueprint |
| U-24 | Minor | Sekarang | `DESIGN_HISTORY.md` §8 A dan B masih tertulis belum selesai; rujukannya satu arah |
| U-25 | Major | Sekarang | SCR-B02 kosong selamanya bagi Bendahara, Sekretariat, Romo — sementara §4.2 mengisi slot mereka dengan notifikasi milik SCR-N03 |
| U-26 | Major | Nanti | Basis interval (Basis Tenggat vs Basis Tanggal, BR-35) hilang dari SCR-C12 dan SCR-C15 |
| U-27 | Major | Nanti | Riwayat status Item Anak Tipe B wajib append-only (BR-65) tetapi tidak punya layar, tab, maupun baris S-04 |
| U-28 | Major | Nanti | SCR-C04 menulis satu field tanggal perolehan; BR-119 menuntut tiga kolom terpisah |
| U-29 | Minor | Nanti | Batas 100 unit Input Massal (BR-157) tidak punya wujud di layar maupun state |
| U-30 | Minor | Nanti | §5 SCR-C14 hanya melarang tombol hapus; S-04 melarang ubah dan hapus |
| U-31 | Minor | Nanti | SCR-C10 tidak punya baris §9.2 dan tidak menyebut BR-130 |
| U-32 | Minor | Nanti | Dasar OCR SCR-C07/C08 digantung keputusan tertunda ROADMAP §9 4.11, termasuk privasi data invoice |
| U-33 | Minor | Nanti | §4.2 menugaskan tombol SCAN memilah dua pola; §5 menulis SCR-D01 seolah hanya melayani nomor aset |
| U-34 | Minor | Nanti | Pemeriksaan tenant SCR-D02 hanya hidup di §9.2, tidak di elemennya |

### Yang paling mendesak

**U-22 dan U-23 mengenai checkpoint 2.10 dan 2.11** yang menyusul setelah 2.6–2.9. Keduanya
saling terkait: U-23 menentukan dokumen mana yang menang, U-22 menentukan isi yang menang.
Menjawab U-22 tanpa U-23 berarti keputusan yang sama akan muncul lagi pada dokumen turunan
berikutnya.

**U-18, U-19, dan U-20 mengenai checkpoint 2.8**, yang membangun SCR-A04 s/d SCR-A07.
U-20 paling berat dari ketiganya: ROADMAP §21 menuntut state tersedia sebelum layar dianggap
selesai, sementara Blueprint tidak menyediakan satu pun untuk keempat layar itu.

**U-04 tetap satu-satunya Blocking** dan tetap menghalangi checkpoint 2.6 yang sedang
dikerjakan.

---

## 5. Yang diperiksa, ternyata BUKAN temuan

Dicatat supaya sesi berikutnya tidak memeriksanya ulang.

| Yang diperiksa | Hasil |
| --- | --- |
| **Sebelas butir FR-18 vs delapan blok SCR-B01** | Cocok, butir demi butir. Blueprint tidak kehilangan satu pun isi dashboard MRD. Yang tidak cocok adalah pemetaan per role — itu U-22 |
| **Tiga level visual dashboard (Level 1/2/3)** | Bukan pertentangan. §5 menyatakan sendiri kolom Elemen Fungsional "bukan tata letak", jadi pengelompokan visual bebas |
| **Sembilan tab SCR-C03 vs pohon §3 butir 2.3** | Sama persis, urutannya pun sama |
| **SCR-C09 "status awal Baik"** | Cocok BR-109 |
| **SCR-C10 "±2×2 cm"** | Cocok FR-06 |
| **SCR-C04 rentang 1950–hari ini** | Cocok BR-14, yang menyatakan dirinya satu-satunya definisi "tahun tidak masuk akal" |
| **SCR-C06 vs BR-125, BR-126, NFR-15** | Cocok — validasi penuh, hanya foto dilonggarkan, baris gagal tidak dipaksa masuk, hasil impor ditandai khusus |
| **SCR-C16 vs FR-20 dan BR-165** | Cocok — ketiga penanda perilaku disebut lengkap |
| **SCR-C13 vs BR-64, BR-68, BR-74** | Cocok pada status, penghitungan per biji, dan larangan pemisahan. Yang kurang hanya riwayatnya — itu U-27 |
| **SCR-A04/A05 vs ADR-0008** | Tidak ada elemen yang mengandaikan registrasi publik, verifikasi email, 2FA, passkey, maupun hapus akun sendiri |
| **SCR-A02/A03 vs BR-167 dan FR-21 tahap 3–5** | Cocok — satu sesi satu tenant, hanya tenant dengan baris role eksplisit yang tampil, tanpa tampilan gabungan |
| **Seluruh tautan dan tombol §5 Grup A–D** | Ditelusuri satu per satu; tabelnya ada di U-15. Selain tiga layar auth dan halaman tema, tidak ada tautan mati |
| **Sel kosong §7 di Grup A–D** | Tidak ada. Ketujuh sel kosong §7 tetap seluruhnya Grup H, seperti dicatat sesi 1 |

---

## 6. Hal teknis yang menghemat waktu sesi 4

- **Nomor baris MRD di handoff sesi 2 salah.** Sudah dikoreksi di tempatnya dengan tabel
  nomor yang benar. Jangan memakai angka lama; `grep -n` pada
  `docs/requirement/extracted_requirement.txt` selalu lebih murah daripada percaya catatan.
- **`UIB_COVERAGE.md` sudah dapat dipercaya lagi, tetapi baru untuk hal ini.** Alatnya kini
  hanya menghitung sel yang seluruhnya berisi daftar ID. Batasan lain di §Batasan alat ini
  tetap berlaku — matriks mencatat keberadaan, bukan kebenaran.
- **SCR-F10 menunggu sesi 4.** Sel §9.2-nya terbukti kosong setelah alat diperbaiki. Yang
  ditutup di U-21 alatnya, bukan isi sel itu.
- **Izin hapus berkas diminta di awal sesi dan diberikan.** Dengan izin itu
  `rm -f .git/HEAD.lock` berjalan dari VM jembatan, jadi commit berturut-turut tidak perlu
  menunggu pemilik proyek membersihkan gembok dari Windows.
- **Gembok git — tabel di handoff sesi 2 tetap berlaku.** `git --no-optional-locks` untuk
  perintah baca, `git add` aman tanpa bendera, `git commit` meninggalkan `HEAD.lock`.
- **Sunting `AUDIT_UIB.md` lewat skrip berjangkar.** Berkasnya kini 1.370 baris dan akan
  tumbuh lima sesi lagi. Skrip sesi ini berhenti dengan galat bila jangkarnya tidak ditemukan
  tepat satu kali, dan tidak menulis apa pun sampai seluruh jangkar cocok — satu jangkar
  meleset berarti berkas tidak berubah sama sekali, bukan berubah separuh.
- **Bukti dari repositori berguna dan murah.** Tiga temuan sesi ini (U-14, U-15, U-18) lahir
  dari `ls resources/js/pages/` dan `routes/settings.php`, bukan dari membaca Blueprint lebih
  teliti. Dokumen menyebut layar yang tidak ada, dan repo memuat layar yang tidak disebut.
- **Jangan percaya klaim hijau dari catatan — termasuk catatan ini.** Dua klaim sesi
  sebelumnya terbukti salah di sesi ini: nomor baris MRD, dan tanda `✓` pada matriks cakupan.

---

## 7. Pertanyaan terbuka yang belum dijawab

Sesi berikutnya **tidak boleh** menjawabnya sendiri.

| No | Pertanyaan | Akibat bila belum dijawab |
| --- | --- | --- |
| U-04 | Pengguna bertenant tunggal: lewat SCR-A02 atau langsung ke Dashboard | **Menghalangi checkpoint 2.6.** Satu-satunya Blocking |
| U-18 | Boleh atau tidak pengguna mengubah nama dan emailnya sendiri | Menghalangi checkpoint 2.8 |
| U-19 | Rumusan pengecualian indikator tenant pada layar pra-tenant | Menghalangi checkpoint 2.8 dan 2.9 |
| U-20 | Pola state untuk SCR-A04/A05, dan pola untuk layar pesan 403/404 | Menghalangi checkpoint 2.8 |
| U-22 | Tujuh isi dashboard diangkat ke FR-18, atau pemetaan dipangkas | Menghalangi checkpoint 2.10 dan 2.11 |
| U-23 | Kelas `DASHBOARD_BLOCK_MAPPING.md` dalam urutan sumber kebenaran | Menghalangi U-22, dan akan terulang pada dokumen turunan berikutnya |
| U-25 | SCR-B02 ditutup bagi tiga role, atau slot ponselnya dialihkan ke SCR-N03 | Menghalangi checkpoint 2.12 |
| U-06 | Di mana Tugas Saya masuk pada shell desktop | Menghalangi checkpoint 2.9 dan 2.12 |
| U-08 | Sidebar memuat dua belas grup atau tiga belas | Menghalangi `MenuBuilder` di checkpoint 2.9 |
| U-09 | Bentuk tiga kanal diwajibkan di Blueprint, atau Blueprint menunjuk `FOUNDATION.md` | Menentukan dokumen mana yang dipegang saat komponen penanda dibangun |
| U-17 | "Selalu mendarat di Dashboard" diangkat ke PRD, atau dinyatakan keputusan UI | Menghalangi checkpoint 2.7 |
| U-24 | `DESIGN_HISTORY.md` §8 A dan B diberi catatan penutup atau dibiarkan | Tidak menghalangi apa pun; membingungkan pembaca baru |
| Q-A6 | Label versi Blueprint yang berlaku, `v1.0` atau `v1.1` | Isi temuan U-01. Jatuh tempo sesi 8 |

Temuan `Nanti` — U-26 s/d U-34 — jatuh tempo sebelum layar Grup C dan D dibangun, bukan
sekarang. Seluruhnya tercatat di `AUDIT_UIB.md` §6 pada bagian "Yang perlu diputuskan pemilik
proyek".

---

## 8. Cakupan sesi 4

Grup E, F, G, H — 38 layar. Dua hal dari sesi ini yang jatuh ke sana:

- **SCR-F10** — sel §9.2-nya kosong, terbukti setelah alat diperbaiki (U-21).
- **U-05** — kolom "Yang TIDAK Boleh Muncul" menyembunyikan layar yang matriks berikan;
  sisi Sarpras pada penghapusan dan master data diperiksa sesi 5, sisi lainnya sesi 7.

Sel kosong §9.2 yang jatuh di Grup E, F, G: `SCR-E01`, `SCR-E05`, `SCR-E06`, `SCR-E07`,
`SCR-F01`, `SCR-F06`, `SCR-F10`, `SCR-G02`, `SCR-G05`, `SCR-G07`, `SCR-G13`. Sesi 1 sudah
menyatakan sel kosong bukan temuan sampai diverifikasi — verifikasinya jatah sesi 4.

---

## 9. Keadaan repositori saat sesi ditutup

| Hal | Keadaan |
| --- | --- |
| Remote | `https://github.com/timotiushadi/claude-inventaris-yakobus.git` |
| Default branch | `main` di `2912a0a` saat sesi dimulai |
| Branch kerja | `audit/uib-sesi-03-grup-a-d` |
| Issue | `#19` |
| Commit | Empat, dipisah per maksud: perbaikan alat ukur · register temuan · koreksi handoff sesi 2 · catatan serah-terima |

`git add` dijalankan dengan path eksplisit, tidak pernah `-A` — `docs/PARALLEL_SESSIONS.md`
§Aturan no. 4.

Lingkungan agent tidak punya kredensial GitHub. `git push` dari Windows; issue, PR, dan merge
lewat panel browser yang sudah login.

---

## 10. Aturan kerja yang berlaku

Tidak berubah, dan terbukti berguna lagi:

- Kumpulkan pertanyaan terbuka **sebelum** mulai, sajikan untung-ruginya, tunggu jawaban.
  Enam pertanyaan sesi ini mengubah bentuk keluaran, bukan sekadar gayanya.
- Menemukan konflik antar dokumen: **STOP, laporkan, jangan mengarang aturan** (ROADMAP §22).
- Dokumen sumber tidak menjawab sesuatu: **katakan, jangan diisi sendiri.**
- Commit dipisah per maksud.
- ADR Accepted dan `FOUNDATION.md` tidak dibuka ulang.
- Temuan tidak pernah dihapus; yang berubah hanya statusnya, disertai tanggal dan alasan.
- Satu sesi memegang giliran git pada satu waktu (`docs/PARALLEL_SESSIONS.md`).
