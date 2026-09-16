# Serah-Terima — Audit UI Blueprint, Sesi 7 dari 10

**Ditulis:** 16 September 2026 · **Sesi:** 7 (§6 alur pengguna · §7 tabel akses · §8 prioritas perangkat · §9 state · §10 penelusuran)
**Branch:** `audit/uib-sesi-07-seksi-6-10`, dicabang dari `main` di `89810ba` · **Issue:** `#27`

Catatan ini untuk sesi 8. Bacanya setelah `CLAUDE.md`, `docs/INDEX.md`,
`docs/handoff/2026-09-10-checkpoint-2.6.md`, dan catatan audit sesi 1 sampai 6 — bukan sebagai
penggantinya.

Sesi ini **tidak menulis kode aplikasi** dan tidak menyentuh `app/`, `routes/`, `database/`,
`tests/`, `resources/js/pages/`, maupun `resources/js/components/`. Ini sesi audit terakhir;
sesi 8 menulis ulang Blueprint.

Kode referensi di catatan ini selalu disertai penjelasannya. Pemilik proyek menegur sesi ini
satu kali karena laporan review memakai kode telanjang dan ditulis dalam bahasa Inggris —
laporannya diulang. Aturan itu berlaku untuk pesan percakapan juga, bukan hanya berkas.

> **Tambahan 16 September 2026, setelah sesi ditutup.** Pemilik proyek memutuskan 51 pertanyaan
> terbuka sebelum sesi 8. Keputusannya bernomor H-1 s/d H-51 dan tercatat di
> `docs/design/AUDIT_UIB.md` §8, bersama daftar pekerjaan sesi khusus dan perkiraan jumlah layar
> baru (sekitar 120).
>
> Yang paling mengubah rencana di catatan ini:
>
> - **H-1:** perbaikan PRD, ROADMAP, ADR, dan dokumen arsitektur dikerjakan di **sesi khusus
>   sebelum sesi 8**. Sesi 8 yang menemukan dokumen-dokumen itu belum berubah wajib berhenti dan
>   melapor.
> - **§8 dan §9 catatan ini** harus dibaca bersama `AUDIT_UIB.md` §8. Banyak pertanyaan yang di
>   sini tertulis "belum dijawab" kini sudah punya keputusan.
>
> Teks asli di bawah dipertahankan sebagai jejak keadaan saat sesi 7 ditutup.

---

## 1. Yang selesai

| Berkas | Perubahan |
| --- | --- |
| `docs/design/AUDIT_UIB.md` | Sebelas temuan baru **U-85 s/d U-95**. Bukti tambahan pada keempat puluh dua temuan yang menunggu sesi ini, ditambah U-11 (nama warna di Blueprint) dan U-19 (indikator tenant tanpa pengecualian), tanpa nomor baru. Kolom Lintas-seksi keempat puluh dua temuan itu kini `sesi 7 selesai`. Sembilan keputusan pemilik proyek G-1 s/d G-9 dicatat. Tabel kemajuan §5 baris sesi 7 jadi Selesai; rekapitulasi dan riwayat diperbarui. 3.854 → **4.853 baris** |
| `docs/handoff/2026-09-16-audit-uib-sesi-7.md` | Catatan ini |

Rekapitulasi register setelah sesi ini: **95 temuan** — 1 Blocking, 54 Major, 40 Minor.
93 `Terbuka`, 1 `Ditunda`, 1 `Ditutup`. Menurut Urgensi Fase: 25 `Sekarang`, 70 `Nanti`.

Commit register: `ca12a52`. Tidak ada berkas lain yang disunting. `docs/design/UIB_COVERAGE.md`
sengaja tidak dibangkitkan ulang — masih menghitung 114 layar, dan itu jatah sesi 8.

---

## 2. Kesetiaan bahan — diuji sendiri, bukan diwarisi

1. **Ekstraksi ulang** Blueprint dengan `uib_extract.py` menghasilkan md5
   `4ee03b6f16c0e76c3e41087a802f5eb4`; `diff` terhadap salinan provenance kosong. sha256 `.docx`
   cocok: `0ca540d22724a8f86a76952d1264059c36167b727b46eb5c4aa29ff924b06331`.
2. **Keadaan repositori:** `main` di `89810ba`, working tree bersih selain
   `.claude/settings.local.json` dan `Claude outputs/`, tidak ada gembok git.
3. **`AUDIT_UIB.md` 3.854 baris** saat mulai — cocok dengan klaim handoff sesi 6.
4. **Pemeriksa mekanis dijalankan juga ke berkas lama** sebelum menyunting: lulus, 119 tabel —
   cocok dengan klaim sesi 6. Jadi pemeriksanya sendiri teruji sebelum dipakai menilai hasil baru.

---

## 3. Keputusan pemilik proyek di sesi ini

Delapan pertanyaan diajukan sebelum satu berkas pun disentuh; seluruhnya dijawab dengan saran.
Satu keputusan lagi (G-9) diambil saat review. Semuanya jawaban pemilik proyek.

1. **G-1 — Pengguna yang hanya punya satu tenant tetap melewati layar Pemilihan Tenant.**
   Menjawab U-04, satu-satunya temuan Blocking. Alasannya: pohon navigasi §3, alur pembuatan
   pengguna UF-14, alur resmi MRD (aturan pembuatan pengguna tahap 3), dan PRD-10 sudah
   memegang bacaan ini, sehingga tidak ada aturan yang ditambah dan PRD maupun ADR tidak perlu
   diubah. Konsekuensi yang diterima: satu klik lebih banyak bagi pengguna bertenant tunggal.
   **Checkpoint 2.6 Tenant Selection tidak lagi terhalang.** U-04 tetap Blocking dan `Terbuka`
   sampai alur masuk UF-01 ditulis ulang sesi 8.
2. **G-2 — Tindakan yang punya layar tetapi tanpa baris di matriks kewenangan dicatat sebagai
   satu nomor (U-85).** Alasannya: obatnya sama — baris wewenang ditulis di PRD-10 lebih dulu.
   Rencana awal menyebut empat tindakan; yang kelima (unggah konfirmasi selesai pemeliharaan)
   ditemukan saat menulis dan dimasukkan ke nomor yang sama, dicatat terbuka di bloknya.
3. **G-3 — Layar Pinjam Antar Tenant yang disembunyikan dari Sarpras jadi nomor baru (U-86)**,
   bukan bukti pada U-43. Alasannya: obatnya satu sel tabel akses, sedangkan U-43 soal bentuk
   layarnya.
4. **G-4 — Aturan "galat selalu memblokir" yang bertabrakan dengan galat sebagian jadi nomor
   baru Minor (U-87).** U-48 (baris hasil crosscheck vendor) tetap sendiri.
5. **G-5 — Warna kuning dan merah di baris state Item Anak Tipe A jadi bukti pada U-11**, karena
   satu keputusan ("Blueprint tidak menyebut nama warna, bentuk penanda merujuk `FOUNDATION.md`")
   menutup keduanya.
6. **G-6 — Ketidakcocokan tabel layar→kebutuhan (§10.1) dengan tabel kebalikannya (§10.2) jadi
   satu nomor dengan tabel lengkap (U-88).** Obatnya mekanis: §10.2 dibangkitkan dari §10.1.
7. **G-7 — Layar yang tidak disebut alur §6 mana pun bukan temuan**, karena §6 tidak mengklaim
   lengkap. Yang tidak punya jalan masuk dari mana pun jadi bukti temuan lama atau nomor baru —
   hasilnya U-91.
8. **G-8 — Urgensi Fase dinilai per temuan.** `Sekarang` bila aturannya dipakai layar Grup A/B
   atau penyusun menu checkpoint 2.9; selain itu `Nanti`.
9. **G-9 — Nilai "baca saja" dan "disembunyikan" di tabel akses memperoleh sumber berupa
   kapabilitas lihat per modul**, ditambahkan ke matriks PRD-10 lalu di-seed. Menjawab U-89.
   Alasannya: mekanismenya sudah ada, dan prinsip "kapabilitas bukan nomor layar" di ADR-0003
   tetap utuh tanpa klarifikasi. **Wajib selesai sebelum penyusun menu checkpoint 2.9 ditulis.**

---

## 4. Sebelas temuan — ringkas

Rincian lengkap dengan kutipan dan sumber ada di `docs/design/AUDIT_UIB.md` §6.

| No | Tingkat | Urgensi | Inti |
| --- | --- | --- | --- |
| U-85 | Major | Nanti | Lima tindakan punya layar tetapi tanpa baris wewenang maupun kapabilitas: unggah BA Hibah final, unggah konfirmasi selesai pemeliharaan, catat pembayaran PO (Bendahara hanya boleh baca), terbitkan konfirmasi dari hasil crosscheck vendor, unggah BA Rekap Audit |
| U-86 | Major | Nanti | Pinjam Antar Tenant disembunyikan dari Sarpras, padahal aturan pinjam antar tenant memakai mekanisme peminjaman biasa yang boleh dicatat Sarpras |
| U-87 | Minor | Nanti | Aturan "galat selalu memblokir" dan pola proses massal "tidak ada perubahan separuh jalan" bertabrakan dengan impor Excel, pemindahan massal, dan OCR invoice |
| U-88 | Minor | Nanti | Tabel layar→kebutuhan dan kebalikannya tidak cocok: 53 pasangan hanya di satu arah, 2 hanya di arah lain |
| U-89 | Major | **Sekarang** | Nilai "baca saja" dan "disembunyikan" tidak punya sumber kapabilitas; contoh `asset.view` di ADR-0003 tidak pernah dibuat. **G-9** |
| U-90 | Minor | Nanti | Empat alur punya langkah tanpa nomor layar; terberat: di layar mana tenant penerima hibah mencatat asetnya |
| U-91 | Major | Nanti | Koreksi Pemindahan tidak punya jalan masuk dari mana pun; Form Jenis Barang tidak dapat dicapai Inventaris walau berwenang |
| U-92 | Minor | Nanti | Dua peringatan memakai ambang yang tidak ditetapkan: "PO terlalu lama tanpa sesi kerja" dan "menjelang akhir periode" (periode stock opname tidak punya tanggal akhir) |
| U-93 | Minor | **Sekarang** | Aturan "keadaan kosong wajib menyebut langkah berikutnya" tidak dipenuhi empat pola dan lima baris "Empty positif", termasuk Tugas Saya |
| U-94 | Minor | **Sekarang** | Pemilihan Tenant dan Tenant Switcher memakai pola daftar yang keadaan berhasilnya bertentangan dengan aturan "pindah tenant selalu kembali ke Dashboard"; tidak ada pola untuk panel dan layar konfirmasi |
| U-95 | Minor | Nanti | Tabel aturan non-fungsional berdampak antarmuka (§10.3) tidak sejalan dengan §10.1 dan melewatkan layar yang jelas terdampak |

### Yang paling mendesak

- **Checkpoint 2.6 tidak lagi terhalang** (G-1). Yang dibutuhkan pembangunnya: pengguna selalu
  melewati Pemilihan Tenant; keadaan berhasil mengikuti aturan pindah tenant — kembali ke
  Dashboard (U-94); keadaan kosong mengikuti baris §9.2 layar itu sendiri.
- **Checkpoint 2.9 punya tiga prasyarat** di luar Blueprint: U-89 (kapabilitas lihat di PRD-10
  dan seed, G-9), U-78 (fase untuk layar Pengguna & Akses di ROADMAP), dan U-84 (tempat layar
  Pengaturan Notifikasi di pohon navigasi).
- **Checkpoint 2.12 Tugas Saya:** U-93 — baris keadaan kosong yang ada dapat dipakai apa adanya.

---

## 5. Empat puluh dua titipan — jawabannya

Semuanya diperiksa; tidak ada yang membuka nomor baru kecuali yang dicatat di §4. Yang paling
berbobot:

- **U-05 (kolom persona menyembunyikan layar yang tabel akses berikan):** sisi Admin pada sesi
  audit terbukti dari baris matriks "Jalankan sesi audit" dan isi seed. Keempat sisinya lengkap;
  yang tersisa hanya keputusan (a)/(b) di bloknya, jatuh tempo sesi 8.
- **U-40 (BA Hibah):** alur hibah UF-07 sendiri, tugas Romo di §2, dan seed (`asset.grant.sign`
  bagi Inventaris, Sarpras, Romo) memihak Sarpras dan Romo. Catatan AC-03 juga terbukti lemah:
  dasarnya baris "Export Laporan" yang seragam bagi ketujuh role, tetapi nilainya berbeda-beda.
- **U-44 (penghapusan tidak pernah terhalang penanda pengunci):** baris state Detail Aset ikut
  mematikan tombol Hapus pada aset terkunci.
- **U-45 (layar komputer yang hanya dicapai dari layar ponsel):** diperiksa di seluruh Grup C,
  E, G, J, K, L — tidak terulang. Tinggal satu kasus di seluruh 114 layar.
- **U-47, U-48 (status PO dan penyelesaian sebagian):** alur UF-08 menyebut dua perpindahan
  status otomatis tanpa layar, dan memperlakukan jumlah tidak sesuai sebagai cabang normal.
- **U-58 (arti ✓ di tabel akses):** catatan AC-04 memakai "—" dalam arti yang tidak dikenal
  legenda; Bendahara ✓ pada Ringkasan dan Riwayat Penyusutan tanpa satu pun baris tindakan.
- **U-69 (kolom aturan kosong di §10.1):** tiga baris lagi keliru — Detail Ruangan, Pemeliharaan
  Tanpa Vendor, Master Divisi — dan Halaman QR Ruangan kurang satu aturan. Tiga baris em-dash sah.
- **U-73 (daftar layar hanya-tambah):** daftar tabel hanya-tambah MRD Section 7.3 dipasangkan
  dengan layarnya; daftar itu tidak seragam, jadi sesi 8 butuh kriteria sendiri.
- **U-75 (tabel akses bertenant vs Grup M):** kalimat pembuka §7 disalin dari catatan MRD
  Section 8 — pertentangannya berasal dari MRD sendiri.
- **U-04:** alur UF-14 menuju Pemilihan Tenant tanpa syarat — §6 bertentangan dengan dirinya
  sendiri. Diputuskan G-1.
- **Angka §10.2:** dihitung dari tabel `.docx` MRD. FR-18 dashboard sebelas butir (U-66), FR-19
  laporan dua belas keluaran (U-79) — keduanya terbukti keliru di Blueprint. "Enam status PO",
  "enam skenario audit", "8 status, 3 penanda, 3 kondisi transaksi", "empat bentuk pemindahan"
  benar; yang keliru klaim "Penuh"-nya (U-47, U-57, U-60).

---

## 6. Yang diperiksa, ternyata BUKAN temuan

| Yang diperiksa | Hasil |
| --- | --- |
| **56 dari 114 layar tidak disebut alur §6 mana pun** | Bukan temuan (G-7). §6 tidak mengklaim lengkap. Hanya tiga layar tanpa jalan masuk sama sekali: Pengaturan Notifikasi (U-84), Detail Pengguna (U-72), Koreksi Pemindahan (U-91) |
| **Semua ID layar di keempat belas alur** | Ada di §5. Tidak ada ID yang dikarang |
| **Alur vs alur resmi MRD** | Pencatatan aset (UF-02), pemindahan permanen (UF-05), penghapusan (UF-12), dan pembuatan pengguna (UF-14) cocok tahap demi tahap |
| **Label prioritas perangkat §8** | Setiap layar tepat satu label: 21 Mobile-first, 25 Both, 68 Desktop-first = 114. Rujukan "seluruh SCR-L" dan "seluruh SCR-M" sejenis semua |
| **Kolom Alasan baris Mobile-first ("dengan kamera aktif")** | Tidak tepat untuk Catat Peminjaman dan Catat Pengembalian, tetapi kolomnya deskriptif; label tetap benar |
| **Catatan RP-01 s/d RP-03** | Cocok dengan shell §4.1 dan §4.2. RP-04 jadi bukti U-19 |
| **Catatan AC-01, AC-02, AC-05** | Benar |
| **Baris rentang tabel akses `SCR-A04–A07`** | Tidak menyembunyikan perbedaan. `SCR-M01–M05` sudah tercatat sesi 6 di U-54 |
| **Galat "ruangan tujuan nonaktif" di Pemindahan Permanen** padahal ruangan nonaktif tidak muncul sebagai pilihan | Cocok dengan tabel larangan pemindahan MRD, yang memuatnya sebagai larangan |
| **Aturan S-01 (terkunci karena aturan: tampil nonaktif; terkunci karena wewenang: tidak dirender) vs tujuh pola** | Tidak bertentangan |
| **Aturan non-fungsional portabilitas penyimpanan dan partisi riwayat** | Urusan infrastruktur; wajar tidak ada di §10.3 |
| **Nama aturan non-fungsional di §10.3** | Sama dengan nama resmi kecuali "Kesiapan Integrasi Notifikasi" (sudah U-83) |
| **Seed menggabungkan "Input massal" dan "Simpan & finalkan draft"** | Role keduanya sama; tidak mengubah wewenang |
| **Layar Login menelusuri ke aturan master tak pernah dihapus dan tabel kondisi terkini** | Benar — tabel pencabutan FR-21 sendiri merujuk keduanya untuk akun nonaktif |

---

## 7. Hal teknis yang menghemat waktu sesi 8

- **`extracted_requirement.txt` berakhiran baris CRLF.** `grep -n "^BR-155$"` tidak menemukan
  apa pun; yang benar `grep -n "^BR-155\s*$"`. Skrip Python yang memakai `strip()` aman.
- **Tabel `.docx` MRD dibaca sekali jadi.** `zipfile` + `xml.etree` pada `word/document.xml`,
  ambil setiap `w:tbl` beserta paragraf terakhir sebelumnya sebagai judul: 78 tabel. Yang
  terpakai sesi ini: matriks kewenangan (38 baris: 1 judul + 37 aksi), status PO (7), enam
  skenario audit (7), laporan FR-19 (13), status bawaan (9), tiga penanda (4), tiga kondisi (4),
  empat bentuk pemindahan (5), siklus hidup FR-09 (6), alur pembuatan pengguna (6), pencabutan
  (4), daftar tabel hanya-tambah 7.3 (21). **FR-18 bukan tabel** — daftar berpoin sebelas butir.
- **Jumlah baris Blueprint yang dipakai sesi 8:** §7 100 baris (rentang dihitung satu), §9.2 74
  baris, §10.1 84 baris, §10.2 21 baris, §10.3 13 baris. Seluruhnya belum memuat dua layar baru
  hasil keputusan D-5 dan D-7 (jumlah layar kini 116).
- **Rujukan borongan harus dimekarkan sebelum mencocokkan.** §10.2 menulis `SCR-L01, L02, L03`
  dan `SCR-E01–E07`; §10.1 menulis `SCR-A02, SCR-A03`. Skrip pemekar yang sama dipakai untuk
  §10.1, §10.2, dan §10.3 — tabel selisih U-88 dan U-95 lahir dari situ.
- **Hitung jalan masuk layar dari empat sumber sekaligus:** tugas §2, simpul §3, tombol di elemen
  §5, rantai layar §6. §5 hampir tidak pernah menulis ID layar tujuan — tombolnya bernama
  ("Pindahkan", "Ubah Status"), jadi pencocokan tombol ke layar tetap perlu dibaca manusia.
- **Repositori terbukti alat uji lagi.** U-89 lahir dari `database/seeders/PermissionSeeder.php`
  (tidak ada kapabilitas lihat) dan `RolePermissionSeeder.php`; U-85 dan bukti U-40, U-61, U-83
  juga dari sana.
- **Nomor baris MRD yang diverifikasi benar sesi ini** (baris label; teks di baris berikutnya):
  BR-22 429 · BR-45 635 · BR-46 638 · BR-47 641 · BR-51 653 · BR-58 755 · BR-62 832 ·
  BR-140 493 · BR-147 517 · BR-155 526 · BR-165 881 · FR-13 1730 · FR-16 1790 · FR-18 2098 ·
  FR-19 2110 · Section 7.3 2717 · Section 8 baris aksi 2794–3118 · NFR-01 s/d NFR-16 2351–2411.
  Periksa ulang sebelum dipakai.
- **Satu skrip penyunting, dicoba ke salinan dulu.** Skrip memeriksa seluruh jangkar, menolak
  jalan dua kali, menulis ke berkas sementara; hasilnya diperiksa pemeriksa mekanis dan `diff`
  (baris terhapus dihitung: 88, seluruhnya pengganti yang disengaja) sebelum disalin ke repo.
- **Pemeriksa mekanis sesi ini juga memeriksa garis pemisah** antar blok dan penutup blok
  terakhir — pelajaran sesi 6. Jalankan pemeriksanya ke berkas lama lebih dulu untuk membuktikan
  pemeriksanya benar.
- **Gembok git:** pola `mv` dari handoff sesi 5 dijalankan sebelum commit; setelah commit tidak
  ada gembok tertinggal kali ini. Tetap jalankan polanya sebelum setiap commit.
- **Jangan percaya klaim hijau dari catatan — termasuk catatan ini.** Seluruh klaim handoff sesi 6
  yang diperiksa kali ini benar. Itu bukan alasan berhenti memeriksa.

---

## 8. Pertanyaan terbuka yang belum dijawab

Sesi berikutnya **tidak boleh** menjawabnya sendiri. Yang lama tetap berlaku; di bawah ini hanya
yang lahir atau berubah di sesi 7.

| No | Pertanyaan | Akibat bila belum dijawab |
| --- | --- | --- |
| U-89 | Sudah diputuskan (G-9). Yang tersisa: baris kapabilitas lihat per modul di PRD-10 dan seed-nya | **Menghalangi checkpoint 2.9.** Di luar batas audit; angka pemeriksa matriks di `CLAUDE.md` ikut berubah |
| U-85 | Siapa berwenang atas lima tindakan; apakah Bendahara boleh mencatat pembayaran PO | Menghalangi Fase 5, 6, dan 7. **Tempatnya PRD-10 lebih dulu** |
| U-90 | Di layar mana tenant penerima hibah mencatat aset hasil hibah | Sebaiknya dijawab bersama U-42 |
| U-91 | Pintu Koreksi Pemindahan (tombol di Riwayat Pemindahan dengan pengecualian aturan hanya-tambah, atau simpul sendiri); pintu Form Jenis Barang bagi Inventaris | Menghalangi Fase 5 dan Fase 3 |
| U-92 | Kedua peringatan dihapus, atau ambangnya naik ke PRD-07 dan PRD-09 | Tidak menghentikan layar; menambah aturan bila dibiarkan |

Temuan baru lain — U-86, U-87, U-88, U-93, U-94, U-95 — tidak menunggu keputusan; dikerjakan
sesi 8.

Koreksi dokumen yang menunggu **di luar Blueprint**, bukan jatah sesi 8:
`docs/ROADMAP.md` §5.2 (U-46) dan fase Grup M (U-78) · `docs/prd/04-traceability-siklus-hidup.md`
(U-60) · `docs/prd/07-mitra-po-pemeliharaan.md` (U-52, U-82) · `docs/prd/08-penyusutan.md` (U-61)
· `docs/prd/10-multi-tenant-user-akses.md` (U-75, U-76, **U-85, U-89**) ·
`docs/prd/11-dashboard-laporan.md` (U-80).

---

## 9. Cakupan sesi 8

Menulis Blueprint v2.0 utuh di `docs/design/UI_BLUEPRINT.md` dan §11 untuk Figma. Dari sesi ini:

- **116 layar**, bukan 114. §5, §7, §8, §9.2, §10.1, §10.2, `UIB_COVERAGE.md`, dan aritmetika
  pembagian sesi di `AUDIT_UIB.md` §5 disesuaikan.
- **§6:** alur masuk UF-01 tanpa cabang "punya 1 tenant" (G-1); langkah tanpa ID layar (U-90).
- **§7:** legenda ditulis ulang bersama kapan ✓ dan kapan `L` (U-58); catatan AC-03 dan AC-04;
  sel Sarpras Pinjam Antar Tenant (U-86); nilai `L`/`—` mengikuti kapabilitas lihat hasil G-9
  (U-89) — bila PRD-10 belum berubah saat sesi 8 berjalan, **berhenti dan laporkan**.
- **§9:** pola untuk halaman pesan, panel/konfirmasi, dan layar hanya-tambah (U-20, U-94, U-39,
  U-71); aturan galat (U-87) dan keadaan kosong (U-93); tiga puluh empat baris yang hilang.
- **§10:** §10.2 dibangkitkan dari §10.1 (U-88); §10.3 diselaraskan (U-95); baris em-dash yang
  keliru (U-69).

---

## 10. Keadaan repositori saat sesi ditutup

| Hal | Keadaan |
| --- | --- |
| Remote | `https://github.com/timotiushadi/claude-inventaris-yakobus.git` |
| Default branch | `main` di `89810ba` saat sesi dimulai |
| Branch kerja | `audit/uib-sesi-07-seksi-6-10` |
| Issue | `#27` |
| Commit | Dua, dipisah per maksud: register temuan (`ca12a52`) · catatan serah-terima |

`git add` dijalankan dengan path eksplisit, tidak pernah `-A` — `docs/PARALLEL_SESSIONS.md`
§Aturan no. 4. `git push` dari Windows; issue, PR, dan merge lewat panel browser yang sudah login.
Kata kunci penutup issue di GitHub hanya bahasa Inggris — `Closes #27`.

---

## 11. Aturan kerja yang berlaku

- Kumpulkan pertanyaan terbuka **sebelum** mulai, sajikan untung-ruginya dalam tabel beserta
  saran, tunggu jawaban.
- **Bahasa Indonesia, dan setiap kode referensi dijelaskan dengan kalimat biasa di sebelahnya** —
  termasuk di pesan percakapan dan laporan review.
- Menemukan konflik antar dokumen: **STOP, laporkan, jangan mengarang aturan** (ROADMAP §22).
  U-89 contohnya — ADR, PRD, seed, dan Blueprint menggambarkan sumber hak lihat yang berbeda;
  sesi ini melapor, pemilik proyek memutuskan.
- Blueprint tidak menambah, mengubah, atau menafsirkan ulang requirement. Yang perlu berubah naik
  ke PRD lebih dulu, lalu ADR baru bila perlu.
- Commit dipisah per maksud. ADR Accepted dan `FOUNDATION.md` tidak dibuka ulang.
- Temuan tidak pernah dihapus; yang berubah hanya statusnya, disertai tanggal dan alasan.
- Satu sesi memegang giliran git pada satu waktu (`docs/PARALLEL_SESSIONS.md`).
