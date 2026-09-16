# Serah-Terima — Audit UI Blueprint, Sesi 5 dari 10

**Ditulis:** 15 September 2026 · **Sesi:** 5 (§5 Screen Inventory — Grup I, J, K, L · 40 layar)
**Branch:** `audit/uib-sesi-05-grup-i-l`, dicabang dari `main` di `baae058`

Catatan ini untuk sesi 6. Bacanya setelah `CLAUDE.md`, `docs/INDEX.md`,
`docs/handoff/2026-09-10-checkpoint-2.6.md`, `docs/handoff/2026-09-10-audit-uib-sesi-1.md`,
`docs/handoff/2026-09-13-audit-uib-sesi-2.md`, `docs/handoff/2026-09-15-audit-uib-sesi-3.md`,
dan `docs/handoff/2026-09-15-audit-uib-sesi-4.md` — bukan sebagai penggantinya.

Sesi ini **tidak menulis kode aplikasi** dan tidak menyentuh `app/`, `routes/`, `database/`,
`tests/`, `resources/js/pages/`, maupun `resources/js/components/`.

---

## 1. Yang selesai

| Berkas | Perubahan |
| --- | --- |
| `docs/design/AUDIT_UIB.md` | Empat belas temuan baru **U-56 s/d U-69**. Bukti tambahan pada U-05, U-13, U-16, U-26, U-27, U-30, U-35, U-40, U-43, dan U-44 tanpa nomor baru. Tujuh keputusan pemilik proyek D-6 s/d D-12 dicatat. Tabel kemajuan §5 baris sesi 5 jadi Selesai; rekapitulasi dan riwayat diperbarui. 2.211 → **3.011 baris** |
| `docs/handoff/2026-09-15-audit-uib-sesi-4.md` | Dua utang sesi 4 dilunasi: koreksi bertanggal atas angka baris yang salah, dan pelajaran form GitHub ditambahkan ke §6. 276 → 308 baris |
| `docs/handoff/2026-09-15-audit-uib-sesi-5.md` | Catatan ini |

Rekapitulasi register setelah sesi ini: **69 temuan** — 1 Blocking, 37 Major, 31 Minor.
67 `Terbuka`, 1 `Ditunda`, 1 `Ditutup`. Menurut Urgensi Fase: 20 `Sekarang`, 49 `Nanti`.

Tidak ada berkas lain yang disunting. Empat koreksi dokumen yang tampaknya perlu —
`docs/prd/04-traceability-siklus-hidup.md` (U-60), `docs/prd/08-penyusutan.md` (U-61),
`docs/ROADMAP.md` §5.2 (U-46), dan `docs/prd/07-mitra-po-pemeliharaan.md` (U-52) — sengaja
**tidak** dikerjakan: seluruhnya menyentuh requirement, dan itu di luar batas audit
(§0 Blueprint, ROADMAP §22).

---

## 2. Kesetiaan bahan — diuji sendiri, bukan diwarisi

Tiga pemeriksaan dijalankan sebelum satu baris pun dibaca sebagai bukti:

1. **Ekstraksi ulang** dengan `uib_extract.py` menghasilkan berkas ber-md5
   `4ee03b6f16c0e76c3e41087a802f5eb4`, dan `diff` terhadap salinan provenance di repo
   menghasilkan **nol perbedaan**. sha256 `.docx` sumber cocok dengan yang tercatat:
   `0ca540d22724a8f86a76952d1264059c36167b727b46eb5c4aa29ff924b06331`.
2. **Keadaan repositori** diperiksa sendiri: `main` di `baae058`, working tree bersih selain
   dua berkas tak terlacak yang memang bukan milik repo (`.claude/settings.local.json`,
   `Claude outputs/`), tidak ada gembok git tertinggal.
3. **Angka utang sesi 4 dihitung sendiri** dengan `wc -l`, tidak dipercaya dari prompt
   maupun dari catatan: 2.211, bukan 2.199.

`docs/requirement/extracted_requirement.txt` dipakai apa adanya. Nomor barisnya **tidak**
diwarisi — setiap pasal dicari ulang dengan `grep -n`. Lihat §6.

---

## 3. Keputusan pemilik proyek di sesi ini

Enam pertanyaan diajukan sebelum satu berkas pun disentuh, dan tujuh keputusan lagi
diambil saat peninjauan blok. Semuanya jawaban pemilik proyek, bukan kesimpulan sesi ini.

### Sebelum mulai

1. **E-1 — Lima belas sel kosong §9.2 dipecah dua, bukan satu atau tiga.** Tiga belas layar
   biasa menjadi U-67; SCR-I14 dan SCR-J03 menjadi U-68 tersendiri. Alasannya: keduanya
   layar dokumen ber-kolom tanda tangan fisik, dan kunci ST-P5 "tombol unggah terkunci
   selama dokumen belum dicetak" dipikul paruh unggahnya (SCR-J04) sementara paruh cetaknya
   tidak punya spesifikasi sama sekali. Digabung ke U-67, beratnya tenggelam. Setara dengan
   preseden D-1 di sesi 4 (U-38 dan U-39).

2. **E-2 — SCR-L11 Master Peminjam jadi bukti pada U-43**, bukan nomor baru. Alasannya:
   satu keputusan — apakah SCR-F07 memakai Master Peminjam sesuai BR-155 — menutup kedua
   sisi sekaligus. Preseden D-2 sesi 4.

3. **E-4 — §10.2 yang menghitung butir FR-18 keliru dicatat sebagai temuan sesi 5**
   (U-66) dengan Lintas-seksi ke sesi 7, bukan diserahkan tanpa nomor. Alasannya: aturan
   sesi ini menyuruh mencatat apa pun yang ditemukan di luar bagian sendiri; tanpa nomor,
   tidak ada berkas yang memegangnya.

4. **E-5 — Lingkup tenant master Grup L jadi satu temuan untuk keluarga L01–L07** (U-63),
   bukan dipecah antara "mencampur" dan "diam". Alasannya: satu kalimat perbaikan menutup
   seluruhnya.

5. **E-6 — Urgensi Fase dibedakan.** U-58 (§7 vs AC-04) berurgensi `Sekarang` karena yang
   diputuskan arti nilai `✓` itu sendiri, yang dipakai `MenuBuilder` dan penyaring tombol di
   checkpoint 2.9. U-63 (lingkup tenant master) tetap `Nanti` karena `TenantScope` sudah
   hidup sejak 2.3 dan tidak berubah oleh temuan ini.

### Saat peninjauan blok

6. **D-6 — Hibah keluar organisasi ditunda ke versi berikutnya.** Versi sekarang dikerjakan
   dari MRD v9.5 dan PRD apa adanya; hibah yang dikenal sistem hanya hibah antar tenant.
   U-60 karena itu turun dari **Blocking** ke **Major** dan berstatus **`Ditunda`** —
   Blocking berarti pekerjaan layar berhenti, dan bila layarnya memang tidak dibangun,
   tidak ada yang berhenti. Pertentangan dokumennya tetap tercatat utuh agar versi
   berikutnya tidak perlu menemukannya ulang.

   **Dua cacat Blueprint-nya tidak ikut ditunda**, keduanya dikerjakan sesi 8: judul Grup J
   yang berbunyi "Penghapusan, **Hibah** & Penggantian" tanpa satu pun layar hibah, dan
   klaim §10.2 bahwa FR-09 tercakup "Penuh" lewat daftar yang tidak memuat SCR-F08.

7. **D-7 — Barang fisik tidak terdaftar memperoleh layar sendiri di Grup I**, bukan tombol
   tambahan pada SCR-I05. Alasannya: SCR-I05 sudah layar ponsel paling padat di sistem
   (RP-02), dan pencatatannya menuntut form tersendiri. Urutan wajib skenario kelima —
   temuan dicatat dulu, status diubah sesudahnya — ditegakkan lewat kunci pada tombol Ubah
   Status, bukan sekadar panel penegas.

   **Jumlah layar naik lagi: 115 menjadi 116.** Lihat §4.

8. **D-8 — Nilai `✓` di §7 berarti "layar dirender, tombol disaring per kapabilitas".**
   Legenda §7 diperbaiki; S-01 tetap berlaku tanpa perubahan. Alasannya: itu memang cara
   kerja penyaringan yang sudah dibangun — kapabilitas disambungkan ke Gate lewat
   `Gate::after` (ADR-0003), mekanisme yang sama yang dipakai `MenuBuilder` di 2.9.
   Konsekuensi yang disengaja: §7 menjawab "layar ini dirender atau tidak", bukan "tombol
   mana yang tampil"; pertanyaan kedua dijawab matriks kewenangan Section 8.

9. **D-9 — Penyusutan tahunan jadi pekerjaan terjadwal, dengan tombol Jalankan manual
   sebagai cadangan.** Alasannya: FR-17 tahap 4 memang menuliskannya seperti pekerjaan
   berjadwal, dan menggantungkan perhitungan seluruh tenant pada seseorang yang ingat
   menekan tombol adalah titik gagal yang tidak perlu; tombol manual tetap ada karena
   pekerjaan terjadwal dapat gagal. SCR-K03 karena itu berubah sifat menjadi terutama layar
   pemantauan. Wewenang tombol manualnya **masih perlu ditulis di PRD-08** — keputusan ini
   mengecilkan kebutuhannya, tidak menghapusnya.

10. **D-10 — Peninjauan kelompok pajak tetap tindakan Admin**, atas permintaan Bendahara di
    luar sistem. Matriks kewenangan tidak berubah. Yang tetap dikerjakan: penandanya wajib
    tampil baca-saja pada SCR-L12 dan SCR-K01 sesuai bunyi AC-06 yang selama ini
    menjanjikannya. Konsekuensi yang disengaja dan diterima: tidak ada jejak siapa meninjau
    dan kapan. Diterima karena jumlah kategorinya kecil — empat belas Kategori Induk dan
    dua puluh lima Sub-kategori — dan peninjauannya peristiwa sekali di awal.

11. **D-11 — Layar master Grup L memperoleh panel penegas jangkauan tingkat layar, DAN
    pohon SCR-L01 memperoleh penanda jangkauan per simpul.** Keduanya, bukan salah satu.
    Alasannya: SCR-L01 memuat dua jangkauan sekaligus — Kategori Induk dan Sub-kategori
    berlaku bagi seluruh tenant, Jenis Barang hanya bagi tenant aktif — sehingga panel
    tingkat layar tidak cukup.

12. **D-12 — Angka pemakaian pada SCR-L01 dan SCR-L07 ditampilkan per tenant beserta
    gabungannya.** Bukan satu angka tenant aktif, bukan satu angka gabungan tanpa rincian.
    Alasannya: Admin yang hendak menonaktifkan status atau kategori perlu tahu tenant mana
    yang terdampak.

    **Ini menuntut pengecualian tertulis pada K-01**, yang berbunyi "Tidak ada tampilan
    gabungan lintas tenant". Angka per tenant beserta totalnya adalah tampilan gabungan
    lintas tenant. Tanpa pengecualian itu, D-12 dan K-01 saling meniadakan. Sesi 8 wajib
    memeriksa lebih dulu apakah rumusannya cukup sebagai kualifikasi di Blueprint atau
    perlu turun ke PRD-10 terlebih dahulu.

---

## 4. Jumlah layar kini 116, bukan 114 maupun 115

Dua keputusan menambahnya, dan keduanya jatuh ke sesi 8:

| Keputusan | Sesi | Layar yang ditambahkan |
| --- | --- | --- |
| D-5 | 4 | Buku Perpindahan Antar Tenant memperoleh ID layar sendiri di Grup F (U-42) |
| D-7 | 5 | Barang fisik tidak terdaftar memperoleh ID layar sendiri di Grup I (U-57) |

Sesi 8 wajib menyesuaikan **§5, §7, §8, §9.2, §10.1, §10.2, `docs/design/UIB_COVERAGE.md`,
dan aritmetika pembagian sesi di `AUDIT_UIB.md` §5** terhadap angka 116.

Sesi 6 cukup tahu angkanya saat menghitung. Jangan memakai 114 dari matriks cakupan — matriks
itu belum dibangkitkan ulang dan memang belum boleh, karena layarnya belum ada di Blueprint.

---

## 5. Empat belas temuan — ringkas

Rincian lengkap dengan kutipan dan sumber ada di `docs/design/AUDIT_UIB.md` §6.

| No | Tingkat | Urgensi | Inti |
| --- | --- | --- | --- |
| U-56 | Major | Nanti | SCR-I05 bertentangan dengan dirinya sendiri soal aset dipinjamkan: §5 menaruhnya di luar daftar pengecualian sebagai wajib ditandai, §9.2 memasukkannya ke dalam. §6 UF-11 dan BR-147 memihak §5 |
| U-57 | Major | Nanti | Skenario keenam FR-16 — barang fisik ada namun tidak terdaftar — tidak punya layar; urutan wajib skenario kelima juga tidak; §10.2 tetap mengklaim "Penuh — enam skenario". **D-7** |
| U-58 | Major | **Sekarang** | §7 memberi Auditor `✓` pada SCR-I01, I03, I14 yang elemennya memuat aksi terlarang; legenda `✓`, S-01, dan K-04 tidak dapat berlaku sekaligus. **D-8** |
| U-59 | Minor | Nanti | Penggabungan otomatis temuan bertentangan (BR-84, NFR-12) hanya hidup di §10.3, tidak di elemen §5 maupun §9.2 |
| U-60 | Major | Nanti | Hibah keluar organisasi tidak punya requirement, PRD, maupun layar. **D-6, `Ditunda`** |
| U-61 | Major | Nanti | Section 8 tidak punya baris wewenang untuk menjalankan penyusutan tahunan; §7 tetap menetapkan Admin `✓` dan Bendahara `L`. **D-9** |
| U-62 | Major | Nanti | AC-06 menunjuk SCR-L12 dan SCR-K01 sebagai tempat Bendahara melihat Penanda Review Kelompok Pajak; elemen kedua layar tidak memuatnya. **D-10** |
| U-63 | Major | Nanti | Layar master Grup L tidak menyatakan mana yang seragam lintas tenant; SCR-L01 mencampur dua jangkauan dalam satu pohon. **D-11, D-12** |
| U-64 | Major | Nanti | SCR-L10 tidak menyatakan penyaringan donatur BR-151, padahal §10.1 menelusurinya ke sana dan SCR-L09 menyatakan BR-152 di tiga tempat |
| U-65 | Minor | Nanti | SCR-K04 tidak punya tempat untuk jejak pelaku dan waktu tiap pelaksanaan (BR-172 e) maupun prasyarat penanda asal nilai (DD-49) |
| U-66 | Minor | Nanti | §10.2 menulis FR-18 "Penuh — seluruh 12 butir"; FR-18 hanya punya sebelas |
| U-67 | Major | Nanti | Tiga belas layar tanpa baris §9.2: I04, I07, I15, J02, J05, L05, L08, L10, L11, L12, L13, L14, L15 |
| U-68 | Major | Nanti | SCR-I14 dan SCR-J03 layar dokumen K-09 tanpa baris §9.2, sehingga kunci ST-P5 kehilangan sisi penerbitnya |
| U-69 | Minor | Nanti | §10.1 mengosongkan kolom BR/NFR pada SCR-I07, I08, I10, dan L11 padahal BR-89, BR-90, BR-22, BR-78, dan BR-148 mengikat keempatnya |

### Yang paling mendesak

**U-58 satu-satunya `Sekarang`.** Ia menyentuh checkpoint 2.9: yang diputuskan bukan layar
audit melainkan arti nilai `✓` di tabel akses, dan arti itu dipakai `MenuBuilder` serta
penyaring tombol berbasis kapabilitas. D-8 sudah menjawabnya; yang tersisa tinggal menulis
ulang kalimat legendanya di sesi 8.

**U-04 kini satu-satunya Blocking** setelah U-60 diturunkan, dan tetap menghalangi
checkpoint 2.6.

**U-56, U-57, U-62, dan U-64 berbentuk sama:** aturan MRD atau PRD yang punya nomor tetapi
tidak punya wujud di layar mana pun — atau punya wujud yang bertentangan dengan dirinya
sendiri. Keluarga yang sama dengan U-27, U-47, dan U-50.

---

## 6. Yang diperiksa, ternyata BUKAN temuan

Dicatat supaya sesi berikutnya tidak memeriksanya ulang.

| Yang diperiksa | Hasil |
| --- | --- |
| **SCR-L09 vs BR-152, AC-05, dan AD-08** | Cocok, dan dinyatakan **tiga kali**: di elemen §5 ("hanya dapat diakses Admin tenant SY"), di AC-05, dan di §9.2 ("Disabled tingkat screen"). Sejak AD-08 terbuka pembatasan itu wajib ditegakkan aplikasi, dan Blueprint memang menyatakan sisi layarnya |
| **SCR-J03 empat kolom TTD vs BR-26** | Cocok kata demi kata: Pelaksana, Inventaris, Sarpras, Romo. §7 memberi `✓` kepada ketiga penandatangan yang punya role, sesuai Section 8, dan AC-03 menyebut J03 |
| **SCR-I14 tiga penandatangan vs BR-94 baris 813** | Cocok, termasuk ketentuan khusus tenant Stasi/Kapel: "penandatangan Inventaris adalah Inventaris tenant tersebut sedangkan Romo Paroki tetap". §7 memberi `✓` kepada ketiganya. **Pola U-40 dan U-41 tidak terulang** — SCR-F08 terbukti penyimpangan, bukan pola |
| **SCR-I13 vs NFR-11 dan BR-92** | Cocok. Daftar prasyarat bercentang, tombol nonaktif beralasan, keterangan sisa penghalang — §5 dan §9.2 sepakat |
| **SCR-I09 vs BR-82** | Cocok: "Penandaan dilakukan manual — sistem tidak menandai otomatis" |
| **SCR-I08 vs BR-90 dan AC-04** | Cocok. "tanpa tombol edit — auditor hanya mencatat", diulang di §9.2 sebagai "Disabled mutlak". Yang kurang hanya penelusurannya (U-69) |
| **SCR-I11 vs SCR-G11 — label sumber** | Cocok dan saling melengkapi: I11 wajib berlabel "Stock Opname", G11 wajib berlabel "Usulan Vendor". Pembeda FR-16 tercermin di kedua layar |
| **SCR-L13 vs BR-16, BR-178, dan S-03** | Cocok: "Sistem memberi peringatan, bukan larangan" |
| **SCR-L06 vs BR-177 dan DD-51** | Cocok. Daftar tertutup, tidak diketik bebas, satuan terpakai hanya dapat dinonaktifkan |
| **SCR-L07 vs FR-20** | Delapan status bawaan, tiga penanda perilaku, dan penegasan bahwa PO aktif, peminjaman, serta draft bukan status — seluruhnya disebut. Yang kurang hanya Batas Penanda, dan itu ditambahkan sebagai bukti pada U-44 |
| **SCR-K01 dua jalur vs BR-166** | Cocok. §9.2 menegaskan "tidak pernah satu angka tunggal" |
| **SCR-J05 vs BR-29** | Cocok: "Aset lama menjadi Nonaktif (Diganti) dan tertaut ke aset baru" |
| **SCR-J06 vs BR-68 dan BR-74** | Cocok pada status komponen, pengurangan per biji, dan tanpa Berita Acara. Yang kurang riwayatnya — bukti pada U-27 |
| **Pemberitahuan Bendahara atas SCR-K04** | **Punya wujud.** SCR-N03 Pusat Notifikasi mendaftar "penerapan ulang klasifikasi finansial" sebagai salah satu kelompoknya, dan §2 P-04 tugas 5 menunjuk ke sana. Yang kurang hanya penelusuran §10.1 SCR-N03/N04 yang tidak menyebut BR-172 |
| **Pola U-45 di Grup I–L** | **Tidak terulang.** Seluruh layar sesi audit lapangan Mobile-first, seluruh layar meja Desktop-first; tidak ada layar yang hanya dicapai dari layar Mobile-first tetapi ditandai Desktop-first |
| **Lima belas sel kosong §9.2** | **Kelimabelasnya nyata.** Satu-satunya rujukan kolektif di §9.2 adalah `SCR-H01–H07`, yang tidak menutupi satu pun. Diperiksa mesin, bukan mata |

---

## 7. Hal teknis yang menghemat waktu sesi 6

- **Gembok git: klaim handoff sesi 3 dan sesi 4 tentang `rm -f` SALAH.** Keduanya menulis
  bahwa dengan izin hapus berkas, `rm -f .git/HEAD.lock` berjalan dari VM jembatan. Di sesi
  ini izinnya diberikan dan `rm` tetap gagal:

  ```
  rm: cannot remove '.git/HEAD.lock': Operation not permitted
  ```

  **Yang berhasil `mv`, bukan `rm`.** Rename diizinkan di folder ter-mount, hapus tidak —
  sebab yang sama yang membuat `git add` aman sementara `git status` meninggalkan lock.
  Pola yang dipakai sesi ini, aman dijalankan walau locknya tidak ada:

  ```
  (rm -f .git/HEAD.lock 2>/dev/null || mv .git/HEAD.lock ".git/HEAD.lock.stale-$RANDOM" 2>/dev/null)
  ```

  Sisa tabel gembok di handoff sesi 2 tetap berlaku: `git --no-optional-locks` untuk perintah
  baca, `git add` aman tanpa bendera, `git commit` meninggalkan `HEAD.lock`.

- **Varian keempat kegagalan git, ditambahkan 15 September 2026 (sesi 6).** Gejalanya berkas
  kerja mundur ke commit lama sementara `HEAD` tidak pindah, dan `git checkout main` gagal
  dengan `Unable to create '.git/HEAD.lock': File exists`.

  **Penyebabnya bukan gembok itu sendiri melainkan ref `main` lokal yang basi.** Checkout
  menuju commit lama, menarik berkas mundur, lalu gagal menulis `HEAD`. Gemboknya akibat,
  bukan sebab — membersihkannya saja tidak menyelesaikan apa pun.

  **Obatnya `git checkout -B main origin/main`**, yang memindahkan sekaligus menyetel ulang
  `main` ke `origin/main` dalam satu perintah. `git checkout main` biasa tidak cukup karena
  ia hanya berpindah ke ref yang justru sedang basi. `git reset --mixed` juga tidak cukup —
  ia membetulkan index, sedangkan yang salah di sini berkas kerjanya. `git fetch` wajib
  dijalankan lebih dulu, kalau tidak `origin/main` ikut basi. Bersihkan gembok sebelum
  mencoba, dengan pola `mv` di butir ini.

  Jangan tertukar dengan kegagalan yang dicatat handoff sesi 2 §6: di sana `HEAD` pindah
  tetapi isi berkas tidak, dan obatnya `git reset --mixed origin/main`. Di sini kebalikannya
  — isi berkas mundur tetapi `HEAD` tidak pindah — dan obat itu justru tidak menolong.

- **PRD memuat aturan yang tidak ada di `extracted_requirement.txt`, dan sebaliknya.**
  Empat temuan sesi ini lahir dari PRD, bukan MRD: U-57 (BR-85/BR-86 soal urutan temuan
  sebelum status, hanya lengkap di PRD-09), U-62 (peringatan "wajib divalidasi Bendahara"
  di PRD-08), U-69 (BR-78, BR-89, BR-90 yang hanya utuh di PRD-09), dan U-63 (§ Data
  Ownership di `docs/architecture/overview.md`, yang bukan MRD maupun PRD).

- **`docs/architecture/overview.md` § Data Ownership adalah alat uji yang belum pernah
  dipakai sesi audit sebelumnya.** Ia yang menyatakan tabel mana bersama dan mana bertenant,
  dan U-63 seluruhnya lahir dari sana. Sesi 6 memegang Grup M (Pengguna & Akses), yang
  seluruh tabelnya — `users`, `roles`, `permissions`, `role_permissions`,
  `user_tenant_roles` — juga tabel bersama tanpa `tenant_id`. Periksa apakah Grup M
  menyatakannya.

- **Nomor baris MRD dicari ulang tiap sesi.** Yang diverifikasi benar di sesi ini pada
  `docs/requirement/extracted_requirement.txt`, berguna untuk sesi 6:
  BR-16 19 · BR-20 423 · BR-22 429 · BR-24 440 · BR-25 443 · BR-28 452 · BR-29 455 ·
  BR-35 553 · BR-57 752 · BR-64 559 · BR-65 562 · BR-68 571 · BR-74 594 · BR-82 776 ·
  BR-84 782 · BR-87 791 · BR-92 806 · BR-93 810 · **BR-94 813** · BR-102 698 · BR-103 701 ·
  BR-105 707 · BR-144 505 · BR-145 508 · BR-147 517 · BR-148 520 · BR-151 835 · BR-152 853 ·
  BR-155 526 · BR-160 815 · BR-165 881 · BR-166 734 · BR-171 722 · BR-172 725 · BR-174 864 ·
  BR-177 294 · BR-178 332 · DD-41 2681 · DD-49 2705 · DD-51 2711 · NFR-11 2391 ·
  NFR-12 2395 · NFR-13 2399 · NFR-14 2403 · FR-01 886 · FR-09 1517 · FR-16 1790 ·
  FR-17 1888 · FR-18 2098 · FR-19 2110 · FR-20 2151 · FR-21 2301 · Section 8 2783.
  Periksa ulang sebelum dipakai sebagai bukti.

- **Matriks kewenangan Section 8 lebih cepat dibaca mesin.** Bentuknya di
  `extracted_requirement.txt` bukan tabel pipa melainkan blok delapan baris — satu baris
  aksi lalu tujuh baris nilai. Skrip yang mengelompokkannya per delapan baris menghasilkan
  tiga puluh tujuh baris aksi yang terbaca sekali lihat, dan itulah yang membuktikan tidak
  ada baris untuk menjalankan penyusutan (U-61).

- **Sunting `AUDIT_UIB.md` lewat skrip berjangkar.** Berkasnya kini **3.011 baris**. Tiga
  skrip dipakai sesi ini, masing-masing memeriksa seluruh jangkarnya lebih dulu, menolak
  menulis bila ada satu saja yang tidak cocok tepat satu kali, dan menolak jalan dua kali.
  Yang terakhir memakai tujuh belas jangkar sekaligus.

- **Periksa hasilnya mesin, jangan mata.** Pemeriksa sesi ini menghitung: blok §6 berurutan
  1..69 menaik · baris tabel status 1..69 menaik · setiap baris status sepuluh pipa ·
  Catatan Penutupan 69 · setiap blok memuat enam penanda wajib · **sembilan puluh tabel
  Markdown seragam kolomnya** · rekapitulasi tertulis diadu sel demi sel dengan hitungan
  silang Tingkat × Status. Kutipan ber-`|` di-escape jadi `\|`; tanpa itu tabelnya pecah dan
  hanya penghitung kolom yang menangkapnya.

- **Periksa baris yang TERHAPUS di `git diff`, bukan hanya yang ditambahkan.** Suntingan
  sesi ini menghasilkan tiga belas baris terhapus, dan ketiga belasnya jangkar yang memang
  diganti. Itu bukti tidak ada temuan sesi sebelumnya yang hilang diam-diam — lebih murah
  dan lebih meyakinkan daripada membaca ulang berkas 3.011 baris.

- **Hitung ulang angka yang ditulis ke catatan setelah suntingan terakhir.** Handoff sesi 4
  meleset dua belas baris karena angkanya diambil sebelum suntingan terakhir masuk. Angka
  3.011 di catatan ini diambil sesudah commit register, bukan sebelumnya.

- **Form GitHub: lihat §6 handoff sesi 4**, yang sesi ini lengkapi. Setter native
  `HTMLTextAreaElement.prototype` lalu event `input` dan `change`. Terbukti lagi di sesi ini
  saat membuat issue #23 — isinya diverifikasi (panjang, awal, akhir) sebelum tombol ditekan.

- **Jangan percaya klaim hijau dari catatan — termasuk catatan ini.** Dua klaim sesi
  sebelumnya terbukti salah di sesi ini: angka baris `AUDIT_UIB.md`, dan `rm -f
  .git/HEAD.lock` yang katanya berjalan.

---

## 8. Pertanyaan terbuka yang belum dijawab

Sesi berikutnya **tidak boleh** menjawabnya sendiri. Yang lama masih berlaku seluruhnya;
di bawah ini hanya yang lahir atau berubah di sesi 5.

| No | Pertanyaan | Akibat bila belum dijawab |
| --- | --- | --- |
| U-61 | Siapa berwenang menjalankan ulang penyusutan bila pekerjaan terjadwal gagal | Menghalangi Fase 9. **Tempatnya PRD-08 lebih dulu**, bukan Blueprint |
| U-63 | Rumusan pengecualian K-01 untuk angka pemakaian lintas tenant pada layar master — cukup kualifikasi di Blueprint, atau turun ke PRD-10 | Menghalangi Fase 3 sub-fase 3.1 dan 3.6. D-12 tidak dapat dijalankan tanpa ini |
| U-60 | **`Ditunda`.** Dibuka lagi saat lingkup versi berikutnya disusun | Tidak menghalangi apa pun pada versi ini |
| U-57 | Nama, ID, dan kolom layar barang tak terdaftar | Menghalangi Fase 7 sub-fase 7.7. Bentuknya sudah diputuskan (D-7) |

Temuan `Nanti` lain — U-56, U-59, U-62, U-64 s/d U-69 — tidak menunggu keputusan; seluruhnya
dikerjakan sesi 8. Daftarnya di `AUDIT_UIB.md` §6 pada bagian "Yang perlu diputuskan pemilik
proyek" masing-masing.

Dua koreksi dokumen yang menunggu di luar Blueprint dan bukan jatah sesi 6:
`docs/ROADMAP.md` §5.2 (U-46) dan `docs/prd/07-mitra-po-pemeliharaan.md` (U-52).

---

## 9. Cakupan sesi 6

Grup M dan N — 9 layar — ditambah lubang riwayat akun. Yang jatuh ke sana dari sesi ini dan
sebelumnya:

- **U-25** — SCR-B02 Tugas Saya kosong selamanya bagi Bendahara, Sekretariat, dan Romo,
  sementara §4.2 mengisi slot ponsel mereka dengan notifikasi milik SCR-N03. Sisi Grup N
  diperiksa di sesi 6.
- **U-42** — blok dashboard untuk status Tertahan; sisi SCR-N03 dan notifikasinya.
- **U-05** — sisi Admin pada sesi audit **tetap jatah sesi 7**, bukan sesi 6. Tiga sisi
  lainnya (Grup G, penghapusan, master data) sudah punya buktinya.
- **U-65** — §10.1 baris SCR-N03/N04 tidak menyebut BR-172, padahal SCR-N03 yang memikul
  pemberitahuan Penerapan Ulang Klasifikasi Finansial. Periksa dari sisi Grup N.
- **Sel kosong §9.2 di Grup M dan N**: `SCR-M02`, `SCR-M05`, `SCR-N04`. Belum diverifikasi.
  Pola U-67 dan U-68 tersedia sebagai preseden pemecahannya, begitu pula U-38 dan U-39.
- **Jumlah layar 116**, bukan 114. Lihat §4.

---

## 10. Keadaan repositori saat sesi ditutup

| Hal | Keadaan |
| --- | --- |
| Remote | `https://github.com/timotiushadi/claude-inventaris-yakobus.git` |
| Default branch | `main` di `baae058` saat sesi dimulai |
| Branch kerja | `audit/uib-sesi-05-grup-i-l` |
| Issue | `#23` |
| Commit | Empat, dipisah per maksud: koreksi angka baris handoff sesi 4 · pelajaran form GitHub · register temuan · catatan serah-terima |

`git add` dijalankan dengan path eksplisit, tidak pernah `-A` — `docs/PARALLEL_SESSIONS.md`
§Aturan no. 4.

Lingkungan agent tidak punya kredensial GitHub. `git push` dari Windows; issue, PR, dan merge
lewat panel browser yang sudah login. Kata kunci penutup issue di GitHub hanya bahasa
Inggris — pakai `Closes #23`, bukan "Menutup #23".

---

## 11. Aturan kerja yang berlaku

Tidak berubah, dan terbukti berguna lagi:

- Kumpulkan pertanyaan terbuka **sebelum** mulai, sajikan untung-ruginya dalam tabel beserta
  saran, tunggu jawaban. Enam pertanyaan sesi ini mengubah bentuk keluaran; tujuh keputusan
  berikutnya muncul saat peninjauan blok, dan itu tahap yang tidak boleh dilewati.
- Menemukan konflik antar dokumen: **STOP, laporkan, jangan mengarang aturan** (ROADMAP §22).
  U-60 contohnya — MRD memuat dua rumusan hibah dan tidak pernah menyatakan keduanya sama;
  sesi ini berhenti di pelaporan, dan pemilik proyek yang memutuskan.
- Dokumen sumber tidak menjawab sesuatu: **katakan, jangan diisi sendiri.** U-61 contohnya.
- Blueprint tidak menambah, mengubah, atau menafsirkan ulang requirement. Yang perlu berubah
  naik ke PRD lebih dulu, lalu ADR baru. Tiga temuan sesi ini berhenti di situ: U-60, U-61,
  dan sisi K-01 pada U-63.
- Commit dipisah per maksud.
- ADR Accepted dan `FOUNDATION.md` tidak dibuka ulang.
- Temuan tidak pernah dihapus; yang berubah hanya statusnya, disertai tanggal dan alasan di
  kolom Catatan Penutupan.
- Satu sesi memegang giliran git pada satu waktu (`docs/PARALLEL_SESSIONS.md`).
