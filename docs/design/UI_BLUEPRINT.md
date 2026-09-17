# UI/UX Blueprint — Sistem Inventaris Aset Paroki St. Yakobus

Struktur antarmuka sebelum desain visual. Paroki St. Yakobus (SY) · Kapel John Paul II (JP) · Stasi Agustinus (AG).

## Blok kepala

| Hal | Isi |
|---|---|
| Versi | **2.0** |
| Tanggal | 17 September 2026 — sesi 8 audit UI Blueprint (issue #35) |
| Dokumen asal | `docs/requirement/UI_Blueprint_Inventaris_v9_5_UIB_v1_1.docx` — beku, tidak disunting |
| sha256 dokumen asal | `0ca540d22724a8f86a76952d1264059c36167b727b46eb5c4aa29ff924b06331` |
| Salinan provenance | `docs/design/_source/UI_BLUEPRINT_v1_1_extracted.md` (md5 `4ee03b6f16c0e76c3e41087a802f5eb4`) |
| Label versi asal | Nama berkas menulis `v1_1`, teks dokumennya menulis "UIB v1.0". Keduanya dokumen yang sama; disebut **v1.1** mengikuti nama berkasnya (keputusan H-3, temuan U-01) |
| Turunan dari | MRD v9.5 dan PRD di `docs/prd/` sebagaimana berlaku 16 September 2026 |
| Register audit | `docs/design/AUDIT_UIB.md` — seluruh perubahan dari v1.1 menunjuk nomor temuan (`U-`) atau keputusan pemilik proyek (`D-`, `E-`, `F-`, `G-`, `H-`) di sana |
| Kedudukan | `docs/INDEX.md` § Source of Truth Priority: di bawah ADR Accepted, PRD, dan `docs/design/DASHBOARD_BLOCK_MAPPING.md`; di atas Architecture Overview dan `docs/design/FOUNDATION.md` |
| Sasaran desain | Figma, sesi 9 dan 10 audit (§11) |

### Riwayat versi

| Versi | Tanggal | Perubahan |
|---|---|---|
| 1.1 | — | Dokumen `.docx` asal, 114 layar, sasaran Google Stitch |
| 2.0 | 17 September 2026 | Ditulis ulang utuh dari hasil audit sepuluh sesi: 95 temuan, keputusan pemilik proyek D-, E-, F-, G-, dan H-1 s/d H-51, serta PRD yang diperbaiki 16 September 2026. Sasaran penyerahan pindah ke Figma |

### Cara membaca

- **Nomor rujukan dipertahankan identik**: `BR-`, `FR-`, `NFR-`, `DD-`, `K-`, `N-`, `S-`, `ST-`, `RP-`, `AC-`, `UF-`, `SCR-`. Nomor tidak pernah muncul di teks yang dibaca pengguna.
- **Label antarmuka ditulis sebagai kunci teks**, bukan teks jadi (K-11). Bentuknya `ui.<grup>.<kunci>`, merujuk `lang/id/ui.php`. Setiap layar di §5 punya satu grup kunci; Blueprint menetapkan kunci untuk judul layar dan tombol. Kalimat lain dijelaskan maksudnya, bunyinya ditetapkan di `lang/id/` saat layar dibangun.
- **Blueprint tidak menyebut nama warna** dan tidak menetapkan bentuk penanda. Bentuk dan token dipegang `docs/design/FOUNDATION.md` (keputusan H-8).
- **Angka jumlah dihitung dari dokumen sumber**, tidak disalin.
- Tanda _(v2.0)_ menandai isi yang berubah dari v1.1, diikuti nomor keputusan atau temuan yang menjadi dasarnya.

---

# 0. Batasan Blueprint

Blueprint ini tidak menambah, mengubah, atau menafsirkan ulang Business Rule, Functional Requirement, Role, aturan Tenant, maupun lifecycle yang ditetapkan MRD v9.5 dan PRD yang berlaku. Seluruh isinya penerjemahan struktural dari requirement yang sudah ada. Bila penerjemahan itu membutuhkan aturan baru, perubahannya naik ke PRD lebih dulu (`docs/ROADMAP.md` §22).

| No | Batasan yang Dipatuhi | Dasar |
|---|---|---|
| K-01 | Satu sesi hanya memiliki SATU tenant aktif. Tidak ada tampilan gabungan lintas tenant. Pengecualian tertulis hanya yang tercantum di §0.1 | BR-167, FR-21 tahap 4–5 |
| K-02 | Tidak ada dashboard agregat lintas tenant | BR-167, FR-18 |
| K-03 | Tenant aktif wajib terlihat jelas dan permanen di **setiap layar di dalam aplikasi**. Tidak berlaku di layar sebelum tenant dipilih dan di Portal Vendor (§0.2) _(v2.0 — H-17, U-19)_ | **Keputusan antarmuka.** Tidak ada kalimat MRD maupun PRD yang memuatnya; BR-167 dan FR-21 tahap 4 hanya menetapkan satu tenant aktif per sesi _(v2.0 — H-9, U-12)_ |
| K-04 | Tidak ada layar atau tombol aksi bagi role yang tidak berwenang. Menu yang tidak berwenang **tidak dirender**, bukan sekadar dinonaktifkan | PRD-10 § Kapabilitas Lihat per Modul, aturan baca 3 dan 4; matriks kewenangan PRD-10 (MRD Section 8) _(v2.0 — H-9, U-12)_ |
| K-05 | QR Aset (nomor polos) dan QR Ruangan (URL halaman) adalah dua objek berbeda dengan alur berbeda | FR-06 |
| K-06 | Status Aset, Kondisi Transaksi, dan Keadaan Pencatatan (draft) tidak boleh ditampilkan sebagai satu jenis penanda visual. Daftar kondisi transaksi tertutup (§4.4) | FR-20 — Batas Penanda, BR-170, PRD-02 § Kondisi Transaksi _(v2.0 — H-21, U-10)_ |
| K-07 | Vendor bukan role sistem. Antarmuka vendor terpisah total dari aplikasi utama, akses lewat token per PO/sesi kerja | FR-14, FR-21 Batasan, NFR-05 |
| K-08 | Draft aset wajib dapat dibedakan jelas dari aset final; draft tidak masuk statistik dan tidak masuk audit | FR-05 Mekanisme Draft, BR-122 |
| K-09 | Tanda tangan dilakukan fisik. Tidak ada layar "tanda tangan" di sistem — hanya cetak dan unggah hasil scan | Section 1.5 Out of Scope |
| K-10 | Tidak ada approval berjenjang di dalam sistem untuk pemindahan, pemeliharaan, dan penghapusan | Section 1.5 Out of Scope |
| K-11 | Teks antarmuka berbahasa Indonesia dan bersumber berkas bahasa `lang/id/`. Blueprint menulis label sebagai kunci teks. Berlaku untuk aplikasi utama dan layar sebelum tenant dipilih; Portal Vendor lihat §0.3 _(v2.0 — H-7, U-13)_ | ADR-0010 |

## 0.1 Pengecualian tertulis atas K-01

| Layar | Ketentuan | Dasar |
|---|---|---|
| Grup M — Pengguna & Akses | **Pengecualian.** Daftar Pengguna menampilkan seluruh akun (nama, email, status aktif), karena akun tidak bertenant. Baris role yang tampil hanya baris di tenant tempat Admin itu sendiri memegang role Admin. Memberi, mencabut, atau mengganti role boleh untuk tenant mana pun tempat Admin itu memegang role Admin, tanpa memindah tenant aktif; wewenang diperiksa terhadap tenant sasaran. Menonaktifkan atau mengaktifkan kembali akun hanya bila Admin itu memegang role Admin di seluruh tenant tempat pengguna tersebut punya role. Pengecualian ini tidak melahirkan hak akses di luar baris role eksplisit | PRD-10 § Jangkauan Admin pada Layar Pengguna & Akses; ADR-0003 § Klarifikasi 16 September 2026 _(v2.0 — H-46, U-75)_ |
| SCR-F11 Buku Perpindahan Antar Tenant dan butir Tertahan di Dashboard | **Bukan pengecualian.** Satu catatan Buku Perpindahan menyangkut dua tenant; tiap tenant hanya melihat sisinya sendiri. Tidak ada angka atau daftar yang menjumlahkan beberapa tenant, dan pengguna tidak perlu memindah tenant aktif untuk melihat sisinya | PRD-05 § Status Tertahan dan Batasan Satu Tenant Aktif; PRD-11 _(v2.0 — U-42)_ |
| Layar master data bersama (Grup L) | **Bukan pengecualian.** Layar menyatakan jangkauan datanya lewat panel penegas (§5 Grup L), tetapi angka pemakaian (jumlah aset per simpul kategori, jumlah aset memakai status) **hanya dihitung untuk tenant aktif**. Rincian per tenant beserta totalnya (keputusan D-12) **belum berlaku**: menunggu pengecualian tertulis di PRD-01 dan PRD-10. Catatan terbuka | BR-167; keputusan D-11 dan D-12; keputusan pemilik proyek 17 September 2026 _(v2.0 — U-63)_ |

## 0.2 Pengecualian atas K-03 (indikator tenant aktif)

| Layar | Indikator tenant |
|---|---|
| SCR-A01 Login, SCR-A02 Pemilihan Tenant, SCR-A08 Lupa Kata Sandi, SCR-A09 Atur Ulang Kata Sandi | Tidak tampil — tenant aktif belum ada |
| SCR-H01 s/d SCR-H07 Portal Vendor | Tidak tampil — vendor tidak punya akun maupun tenant aktif (N-04) |
| SCR-A06 Tanpa Wewenang (403), SCR-A07 Tidak Ditemukan (404) | Tampil bila halaman muncul di dalam sesi yang sudah bertenant; tidak tampil bila muncul sebelum tenant dipilih |
| Seluruh layar lain | Wajib tampil, termasuk saat memuat (S-05) dan di layar ponsel tersempit (RP-04) |

## 0.3 Bahasa Portal Vendor

Portal Vendor ditulis dalam bahasa Indonesia, dan labelnya di §5 Grup H ditulis sebagai kunci teks seperti layar lain. **Sumber teksnya belum diputuskan**: ADR-0010 mengatur teks yang dilihat pengguna sistem, sedangkan vendor bukan pengguna sistem, dan halaman Portal Vendor tidak punya sesi pengguna yang membawa grup teks bersama. Catatan terbuka, keputusan pemilik proyek 17 September 2026 (temuan U-13); dijawab sebelum Fase 7 membangun Portal Vendor.

**Catatan penomoran.** Setiap layar diberi ID `SCR-xNN`, dipakai sebagai rujukan di §7–§10 dan sebagai nama frame di Figma (§11). Layar baru memperoleh nomor lanjutan di akhir grupnya; nomor lama tidak pernah dipakai ulang (keputusan H-4). Nomor yang dipensiunkan di v2.0: **SCR-F07** (dilebur ke SCR-F04, keputusan H-31) dan **SCR-F10** (menjadi dialog di SCR-F02 dan SCR-F03, keputusan H-32).

---

# 1. User Personas

Tujuh role sistem menghasilkan tujuh persona. Vendor dicatat sebagai aktor eksternal, bukan persona pengguna sistem.

Kolom terakhir adalah **catatan kebutuhan persona dan tidak mengikat**. Layar dan tombol yang tampil bagi sebuah role ditentukan **hanya** oleh tabel akses §7, yang bersumber dari PRD-10 _(v2.0 — H-2, U-05)_.

| Persona | Role | Konteks Kerja Sehari-hari | Perangkat Utama | Frekuensi Pakai | Kebutuhan UI Utama | Jarang dibutuhkan (catatan, tidak mengikat) |
|---|---|---|---|---|---|---|
| P-01 Admin Sistem | Admin | Duduk di sekretariat. Menyiapkan dan merawat master data, akun, dan role. Menjalankan impor Excel, koreksi berskala besar, dan penyusutan manual bila pekerjaan terjadwal gagal | Laptop / desktop | Padat di awal, jarang setelah stabil | Tabel padat data, form panjang, wizard impor, umpan balik validasi yang rinci | Portal Vendor (bukan untuk pengguna sistem) |
| P-02 Petugas Inventaris | Inventaris | Operator pelaksana harian. Mondar-mandir antar ruangan, mencatat aset baru, memindahkan, membuka sesi kerja vendor, menindak temuan, mengunggah dokumen ber-TTD | Ponsel (lapangan) + laptop (kantor) | Harian | Scan QR cepat, form ringkas satu tangan, daftar tugas yang jelas, dapat menggantung pekerjaan lalu dilanjutkan | Kelola pengguna & role; kelola master Mitra/Donatur; impor Excel |
| P-03 Sie Sarpras | Sie Sarpras | Kepala fasilitas. Menugaskan Inventaris, menyusun PO, ikut mencatat aset dan pemindahan. Penandatangan fisik PO, Draft Konfirmasi, BA Penghapusan, dan BA Hibah Antar Tenant | Laptop + ponsel | Mingguan | Ringkasan pekerjaan, pembuatan PO, cetak dokumen | Sesi kerja vendor; persetujuan usulan vendor; buka/tutup periode audit; pencatatan penghapusan; kelola master data |
| P-04 Bendahara | Bendahara | Melihat sisi nilai: nilai perolehan, nilai buku, penyusutan, pengeluaran pemeliharaan. Mencatat pembayaran PO | Laptop | Bulanan / tutup tahun | Dashboard angka, filter periode, ekspor .xlsx dan .pdf | Tombol aksi operasional selain catat pembayaran PO dan jalankan penyusutan manual _(v2.0 — H-39, H-51)_ |
| P-05 Sekretariat | Sekretariat | Penerima notifikasi utama. Melihat dashboard dan laporan, mengarsipkan dokumen | Laptop | Harian (pasif) | Pusat notifikasi, daftar laporan, pencarian aset | Tombol aksi operasional |
| P-06 Romo (Kepala Paroki) | Romo | Penandatangan fisik BA Penghapusan, PO, BA Rekap Audit, dan BA Hibah Antar Tenant di seluruh tenant. Di dalam sistem hanya memantau | Ponsel / tablet | Sesekali | Ringkasan tingkat tinggi, dokumen siap cetak, tampilan besar dan sederhana | Tombol aksi operasional; tombol "tanda tangan" digital (K-09) |
| P-07 Auditor | Auditor | Internal per tenant. Menjalankan stock opname keliling ruangan, scan aset satu per satu, mencatat temuan. Penandatangan fisik BA Rekap Audit _(v2.0 — H-50, U-16)_ | Ponsel (dominan) | Musiman (periode audit) | Alur scan berulang yang cepat, penghitung progres, kemampuan menggantung sesi | Edit field aset; ubah karakteristik ruangan; buka/tutup periode; tutup temuan |

## Aktor eksternal (bukan persona sistem)

| Aktor | Sifat | Cara Masuk | Lingkup | Dasar |
|---|---|---|---|---|
| X-01 Vendor | Pihak ketiga, tidak punya akun dan tidak punya role | Tautan + token yang diterbitkan Inventaris saat membuka sesi kerja. Token berakhir bersama sesi; sesi tanpa aktivitas 60 hari berturut-turut ditutup otomatis _(v2.0 — H-36)_ | Hanya satu PO dan hanya aset yang terdaftar di PO tersebut | FR-14, BR-153 (PRD-07), NFR-05, FR-21 Batasan |

---

# 2. Primary Task Setiap Role

Kolom "Layar Masuk" menunjuk titik awal alur; ID lengkap ada di §5. Tugas yang ditulis tidak menambah wewenang — wewenangnya di §7.

## P-01 Admin

| Prioritas | Tugas Utama | Layar Masuk |
|---|---|---|
| 1 | Menyiapkan & merawat master kategori tiga level | SCR-L01 |
| 2 | Menyiapkan master lokasi & ruangan | SCR-E01 |
| 3 | Membuat akun pengguna dan memberi, mencabut, atau mengganti role per tenant | SCR-M01 |
| 4 | Menjalankan impor Excel dan menindak baris gagal | SCR-C06 |
| 5 | Mengelola master Mitra (khusus Admin tenant SY), Donatur, Peminjam | SCR-L09 / L10 / L11 |
| 6 | Mengelola Master Status Aset & penanda perilakunya | SCR-L07 |
| 7 | Menjalankan Penerapan Ulang Klasifikasi Finansial | SCR-K04 |
| 8 | Membuka Periode Stock Opname | SCR-I02 |
| 9 | Menjalankan penyusutan tahunan secara manual bila pekerjaan terjadwal gagal _(v2.0 — D-9, H-51)_ | SCR-K03 |
| 10 | Mengatur susunan penerima notifikasi tenant aktif _(v2.0 — H-12, H-49)_ | SCR-N04 |

## P-02 Inventaris

| Prioritas | Tugas Utama | Layar Masuk |
|---|---|---|
| 1 | Mencatat aset baru (tunggal & massal) sampai terbit nomor + QR | SCR-C04 / SCR-C05 |
| 2 | Memindahkan aset dan mencatat peminjaman/pengembalian, termasuk pinjam antar tenant _(v2.0 — H-31)_ | SCR-F02 / SCR-F04 / SCR-F06 |
| 3 | Membuka sesi kerja vendor dan menerbitkan token | SCR-G09 |
| 4 | Menyetujui / menolak usulan status dari vendor | SCR-G10 |
| 5 | Menindak & menutup Daftar Tindak Lanjut | SCR-G11 |
| 6 | Menindak & menutup Daftar Temuan Audit | SCR-I11 |
| 7 | Mencatat penghapusan sampai unggah BA final | SCR-J01 |
| 8 | Menutup Periode Stock Opname | SCR-I13 |
| 9 | Mengajukan hibah antar tenant sampai unggah BA Hibah final, dan mencatat aset hasil hibah di tenant penerima _(v2.0 — H-30, H-33)_ | SCR-F08 / SCR-F13 |
| 10 | Melanjutkan pekerjaan yang digantung _(v2.0 — H-10)_ | SCR-B02 |

## P-03 Sie Sarpras

| Prioritas | Tugas Utama | Layar Masuk |
|---|---|---|
| 1 | Membuat PO rutin & insidental | SCR-G04 / SCR-G05 |
| 2 | Meninjau rekomendasi pemeliharaan bulan berjalan | SCR-G01 |
| 3 | Mencetak PO untuk ditandatangani | SCR-G07 |
| 4 | Mencatat & mengedit aset, memindahkan aset | SCR-C04 / SCR-F02 |
| 5 | Mengelola karakteristik ruangan | SCR-E05 |
| 6 | Mengubah status aset di luar audit | SCR-C03 |
| 7 | Membuka dokumen yang perlu ditandatangani fisik (PO, Draft Konfirmasi, BA Penghapusan, BA Hibah) _(v2.0 — H-30, H-48)_ | SCR-N01 |

## P-04 Bendahara

| Prioritas | Tugas Utama | Layar Masuk |
|---|---|---|
| 1 | Melihat total nilai perolehan vs nilai buku | SCR-B01 |
| 2 | Melihat ringkasan & riwayat penyusutan, termasuk penanda Review Kelompok Pajak (baca saja) _(v2.0 — D-10)_ | SCR-K01 |
| 3 | Mengunduh laporan aset lengkap (.xlsx) | SCR-N01 |
| 4 | Mengunduh rekap & detail pengeluaran pemeliharaan | SCR-N01 |
| 5 | Menerima pemberitahuan Penerapan Ulang Klasifikasi Finansial | SCR-N03 |
| 6 | Mencatat pembayaran PO dan mengunggah invoice vendor _(v2.0 — H-39)_ | SCR-G13 |
| 7 | Menjalankan penyusutan tahunan secara manual bila pekerjaan terjadwal gagal _(v2.0 — D-9, H-51)_ | SCR-K03 |

## P-05 Sekretariat

| Prioritas | Tugas Utama | Layar Masuk |
|---|---|---|
| 1 | Memantau notifikasi sistem | SCR-N03 |
| 2 | Mencari & melihat data aset | SCR-C01 |
| 3 | Mengunduh laporan dan dokumen | SCR-N01 |
| 4 | Memantau progres periode stock opname | SCR-B01 |

## P-06 Romo

| Prioritas | Tugas Utama | Layar Masuk |
|---|---|---|
| 1 | Melihat ringkasan kondisi aset tenant aktif | SCR-B01 |
| 2 | Membuka & mencetak dokumen yang perlu ditandatangani (PO, BA Penghapusan, BA Rekap Audit, BA Hibah) | SCR-N01 |

## P-07 Auditor

| Prioritas | Tugas Utama | Layar Masuk |
|---|---|---|
| 1 | Memulai / melanjutkan sesi audit ruangan | SCR-I04 / SCR-B02 |
| 2 | Scan QR aset satu per satu | SCR-I05 |
| 3 | Menghitung Item Anak Tipe B & memeriksa Tipe A | SCR-I06 / SCR-I07 |
| 4 | Menandai manual aset tidak ditemukan | SCR-I09 |
| 5 | Mengubah status aset saat audit | SCR-I05 |
| 6 | Mencatat barang fisik yang tidak terdaftar _(v2.0 — D-7)_ | SCR-I16 |
| 7 | Menutup sesi ruangan | SCR-I10 |
| 8 | Membuka BA Rekap Audit untuk ditandatangani fisik _(v2.0 — H-50, U-16)_ | SCR-I14 |

---

# 3. Information Architecture

Struktur ini berlaku di dalam satu tenant aktif. Tidak ada simpul di atas tenant selain Pemilihan Tenant.

Menu samping berisi **tiga belas grup** _(v2.0 — H-10, H-12, keputusan pemilik proyek 17 September 2026)_: dua belas grup lama tanpa grup Notifikasi · Profil, ditambah Tugas Saya. Notifikasi dan Profil hanya ada di bilah atas. Nomor simpul di bawah dinomori ulang mengikuti urutan baru; nomor simpul bukan nomor rujukan.

Sebuah simpul dirender bila role memegang kapabilitas lihat atau kapabilitas tindakan layar di bawahnya (§7), **dan** layarnya sudah dibangun (N-06).

```
[LOGIN]                                       SCR-A01
 ├── Lupa Kata Sandi                          SCR-A08
 │    └── Atur Ulang Kata Sandi               SCR-A09   ← dibuka dari tautan email
 └── [PEMILIHAN TENANT]                       SCR-A02   ← hanya tenant dengan baris role eksplisit; selalu dilewati
      └── ═══ APLIKASI (satu tenant aktif) ═══

BILAH ATAS (bukan grup menu samping)
 ├── Indikator Tenant Aktif → Tenant Switcher SCR-A03
 ├── Pencarian global (tenant aktif)
 ├── Lonceng → Pusat Notifikasi               SCR-N03
 └── Menu profil → Profil SCR-A04 · Ubah Kata Sandi SCR-A05 · Keluar

MENU SAMPING
 1. DASHBOARD                                 SCR-B01
 2. TUGAS SAYA                                SCR-B02   ← Admin, Inventaris, Sarpras, Auditor
 3. ASET
     ├── 3.1 Daftar Aset (final)              SCR-C01
     ├── 3.2 Draft Aset                       SCR-C02   ← segmen terpisah
     ├── 3.3 Detail Aset                      SCR-C03
     │       ├── Ringkasan & Custom Field
     │       ├── Item Anak Tipe A             SCR-C12
     │       ├── Item Anak Tipe B             SCR-C13   ← tab Riwayat Status Komponen
     │       ├── Jadwal Pemeliharaan          SCR-C15
     │       ├── Riwayat Status               SCR-C14
     │       ├── Riwayat Pemindahan
     │       ├── Riwayat Pemeliharaan
     │       ├── Riwayat Penyusutan           SCR-K02
     │       └── Foto & Dokumen
     ├── 3.4 Catat Aset Baru
     │       ├── Input Tunggal                SCR-C04   ← dialog tambah Jenis Barang
     │       ├── Input Massal                 SCR-C05
     │       ├── Impor Excel                  SCR-C06   ← Admin saja
     │       └── Dari Invoice (OCR)           SCR-C07 → SCR-C08
     └── 3.5 Cetak Stiker QR                  SCR-C10
 4. SCAN                                      ← titik masuk lapangan
     ├── 4.1 Pemindai QR Aset                 SCR-D01   ← di komputer tanpa kamera: ketik nomor aset
     └── 4.2 Halaman QR Ruangan               SCR-D02   ← dibuka dari tautan QR ruangan, bukan item menu
 5. LOKASI & RUANGAN
     ├── 5.1 Lokasi Utama                     SCR-E01
     ├── 5.2 Ruangan                          SCR-E02
     └── 5.3 Detail Ruangan                   SCR-E03   (karakteristik · aset · QR · riwayat)
 6. PEMINDAHAN
     ├── 6.1 Riwayat Pemindahan               SCR-F01   ← tombol Koreksi per baris → SCR-F09
     ├── 6.2 Pemindahan Permanen              SCR-F02
     ├── 6.3 Pemindahan Massal                SCR-F03
     ├── 6.4 Peminjaman Aktif                 SCR-F05   ← termasuk pinjam antar tenant
     ├── 6.5 Hibah Antar Tenant               SCR-F08 → SCR-F12
     ├── 6.6 Terima Hibah                     SCR-F13   ← pintu masuk ke Input Tunggal
     └── 6.7 Buku Perpindahan Antar Tenant    SCR-F11
 7. PEMELIHARAAN & PO
     ├── 7.1 Rekomendasi Rutin                SCR-G01
     ├── 7.2 Pemeliharaan Tanpa Vendor        SCR-G02
     ├── 7.3 Purchase Order                   SCR-G03
     ├── 7.4 Sesi Kerja Vendor                SCR-G09
     ├── 7.5 Usulan Status Vendor             SCR-G10
     └── 7.6 Daftar Tindak Lanjut             SCR-G11   ← sumber: usulan vendor
 8. AUDIT & STOCK OPNAME
     ├── 8.1 Periode Stock Opname             SCR-I01
     ├── 8.2 Sesi Audit Ruangan               SCR-I04
     ├── 8.3 Daftar Temuan Audit              SCR-I11   ← sumber: stock opname
     └── 8.4 BA Rekap Audit                   SCR-I14
 9. PENGHAPUSAN & PENGGANTIAN
     ├── 9.1 Proses Penghapusan               SCR-J02
     ├── 9.2 Penggantian Aset                 SCR-J05
     └── 9.3 Pelepasan Komponen Tipe B        SCR-J06
10. PENYUSUTAN
     ├── 10.1 Ringkasan Penyusutan            SCR-K01
     ├── 10.2 Eksekusi Tahunan                SCR-K03
     └── 10.3 Penerapan Ulang Klasifikasi Finansial  SCR-K04
11. LAPORAN & DOKUMEN                         SCR-N01
12. MASTER DATA
     ├── Kategori (3 level) · Custom Field    SCR-L01, SCR-L05
     ├── Satuan Hitung                        SCR-L06
     ├── Status Aset                          SCR-L07
     ├── Alasan Pemindahan                    SCR-L08
     ├── Mitra · Donatur · Peminjam           SCR-L09, SCR-L10, SCR-L11
     ├── Kelompok Pajak (referensi)           SCR-L12
     ├── Kata Kunci Barang Habis Pakai        SCR-L13
     ├── Divisi Pengelola                     SCR-L14
     ├── Lokasi Utama (master)                SCR-L15
     └── Pengaturan Notifikasi                SCR-N04   ← Admin saja
13. PENGGUNA & AKSES                          SCR-M01   ← Admin
     └── Detail Pengguna                      SCR-M05   ← dibuka dengan klik baris

═══ DI LUAR APLIKASI UTAMA ═══
[PORTAL VENDOR]  SCR-H01 s/d SCR-H07  ← akses token per PO, tanpa akun, tanpa navigasi aplikasi
```

Catatan pemisahan yang disengaja:

| Pemisahan | Alasan | Dasar |
|---|---|---|
| Daftar Aset vs Draft Aset dipisah, bukan sekadar filter | Draft belum bernomor, tidak masuk statistik, tidak masuk audit | BR-122, FR-05 |
| Daftar Tindak Lanjut (7.6) vs Daftar Temuan Audit (8.3) | Sumbernya berbeda: usulan vendor vs stock opname | FR-16 Daftar Temuan Audit |
| Scan (4) berdiri sendiri, bukan anak menu Aset | Titik masuk lapangan yang dipakai lintas modul | FR-06 |
| Portal Vendor di luar pohon navigasi | Vendor bukan pengguna sistem | FR-21 Batasan |
| Tugas Saya grup sendiri tepat di bawah Dashboard _(v2.0)_ | Jalan kembali ke pekerjaan yang digantung wajib ada di komputer juga (N-05) | H-10, U-06 |
| Notifikasi dan Profil hanya di bilah atas _(v2.0)_ | Satu jalan ke satu tujuan | H-12, U-08 |
| Pengaturan Notifikasi anak menu Master Data _(v2.0)_ | Pengaturan tenant yang dikelola Admin; sebelumnya tidak punya simpul | H-12, H-49, U-84 |
| Terima Hibah simpul sendiri di Pemindahan _(v2.0)_ | Tenant penerima butuh titik masuk; layar ini membuka Input Tunggal alur perolehan standar, bukan layar pencatatan tersendiri | H-33, PRD-05 § Terima Hibah di Tenant Tujuan, U-90 |
| Koreksi Pemindahan bukan simpul menu _(v2.0)_ | Koreksi selalu atas satu baris riwayat; pintunya tombol Koreksi per baris di Riwayat Pemindahan | H-34, U-91 |
| Pinjam antar tenant tidak punya simpul sendiri _(v2.0)_ | Dicatat dengan Catat Peminjaman biasa, peminjam "Internal — Tenant [Kode]" | H-31, BR-155, U-43 |

---

# 4. Global Navigation

## 4.1 Struktur Shell — Desktop

| Zona | Isi | Perilaku |
|---|---|---|
| Bilah atas kiri | Logo sistem + nama sistem (`ui.shell.app_name`) | Tautan ke Dashboard |
| Bilah atas tengah | Indikator Tenant Aktif — kode + nama tenant + pembeda per tenant. Bentuk dan pembedanya dipegang `FOUNDATION.md` (§1 warna tenant, §5 kelas indikator) _(v2.0 — H-8)_ | Wajib di setiap layar aplikasi; pengecualian §0.2 _(v2.0 — H-17)_. Diklik → Tenant Switcher (SCR-A03). Bila pengguna hanya punya satu tenant, indikator tetap tampil tetapi tidak dapat diklik |
| Bilah atas kanan | Pencarian global (nomor aset / nama barang) · Lonceng notifikasi + jumlah · Menu profil | Pencarian hanya menjangkau tenant aktif. Lonceng → SCR-N03. Menu profil → SCR-A04, SCR-A05, Keluar (`ui.shell.profile_menu.*`) _(v2.0 — H-12)_ |
| Menu samping kiri | Tiga belas grup §3 | Hanya grup yang dirender bagi role (K-04, N-01) dan yang layarnya sudah dibangun (N-06) |
| Area konten | Breadcrumb → Judul layar → Aksi utama kanan atas → Isi | — |
| Bar bawah kontekstual | Muncul hanya saat mode multi-pilih (pemindahan massal, cetak stiker massal, pilih aset untuk PO) | Menampilkan jumlah terpilih + aksi |

## 4.2 Struktur Shell — Mobile

| Zona | Isi |
|---|---|
| Header | Tombol menu · Chip Tenant Aktif (pengecualian §0.2) · Ikon pencarian _(v2.0 — H-13, U-07)_ · Lonceng notifikasi |
| Ikon pencarian | Membuka pencarian global yang sama dengan desktop: nomor aset / nama barang, tenant aktif saja |
| Bottom Navigation (5 slot) | Dashboard · Aset · SCAN (tombol tengah menonjol) · Slot keempat · Menu Lainnya (`ui.shell.bottom_nav.*`) |
| Slot keempat _(v2.0 — H-11, U-25)_ | **Tugas Saya** (SCR-B02) bagi Admin, Inventaris, Sarpras, Auditor. **Notifikasi** (SCR-N03) bagi Bendahara, Sekretariat, Romo — ketiganya tidak memegang kapabilitas lihat Tugas Saya |
| Tombol SCAN _(v2.0 — H-26, U-33)_ | Membuka pemindai kamera. Tombol ini yang membedakan kode yang terbaca: pola nomor aset → SCR-D01 (hasil baca aset); pola URL ruangan → SCR-D02; kode lain → pesan "kode tidak dikenali" di pemindai, tanpa berpindah layar |
| Drawer "Menu Lainnya" | Seluruh grup §3 yang dirender bagi role, dalam bentuk daftar |
| Isi Tugas Saya | Per role, lihat §5 SCR-B02 |

## 4.3 Aturan Navigasi yang Mengikat

| No | Aturan | Dasar |
|---|---|---|
| N-01 | Menu yang tidak berwenang tidak dirender, tidak ditampilkan dalam keadaan nonaktif | K-04, PRD-10 § Kapabilitas Lihat per Modul |
| N-02 | Berpindah tenant adalah aksi sadar dan selalu lewat dialog konfirmasi. Setelah pindah, pengguna selalu dibawa ke Dashboard tenant baru — tidak pernah bertahan di layar yang sama. Draft aset tetap tersimpan dan tidak hilang; isian formulir yang belum disimpan ditinggalkan, dan dialog konfirmasi menyebutnya _(v2.0 — H-15, U-17)_ | FR-21 tahap 5 (aksi sadar). Konfirmasi dan pendaratan di Dashboard adalah **keputusan antarmuka**. Draft tersimpan: BR-122 |
| N-03 | Tidak ada satu pun elemen navigasi yang menampilkan angka gabungan lintas tenant | BR-167; pengecualian §0.1 |
| N-04 | Portal Vendor tidak memiliki menu samping, bottom navigation, indikator dan pemilih tenant, maupun pencarian global | NFR-05 |
| N-05 | Pekerjaan yang dapat digantung (draft aset, sesi audit) selalu punya jalan kembali dari Tugas Saya, di ponsel maupun komputer. Role yang tidak memegang Tugas Saya tidak punya pekerjaan yang dapat digantung _(v2.0 — H-10, H-11)_ | FR-05, FR-16 tahap 2 |
| N-06 | Penyusun menu tidak merender simpul yang layarnya belum dibangun, walau role berwenang _(v2.0 — H-14)_ | `docs/ROADMAP.md` §2.7 dan §20 baris 2.9 |

## 4.4 Sistem Penanda Visual — Tiga Kanal Terpisah

Penerapan langsung K-06. Blueprint **tidak menetapkan bentuk penanda dan tidak menyebut warna**: bentuk ketiga kanal dipegang `docs/design/FOUNDATION.md` §4, isi daftarnya dipegang PRD-02 _(v2.0 — H-8, U-09, U-11; keputusan pemilik proyek 16 September 2026)_.

| Kanal | Isi | Kardinalitas | Bentuk | Isi daftar |
|---|---|---|---|---|
| Kanal 1 — Status Aset | Delapan status bawaan + status tambahan Admin. Nama status berasal dari master data, bukan kunci teks | Tepat satu | `FOUNDATION.md` §4 — kelompok penanda dipilih dari tiga penanda perilaku, bukan dari nama status | PRD-02 § Status Bawaan |
| Kanal 2 — Kondisi Transaksi | Daftar tertutup: Dalam PO Aktif · Sedang Dipinjamkan (varian Terlambat Dikembalikan) · Hasil Impor — Foto Belum Lengkap · Dalam Proses Hibah Antar Tenant (varian Tertahan). Label: `ui.condition.*` _(v2.0 — H-21, U-10)_ | Nol atau banyak. Varian tampil sebagai bentuk lain dari penanda induknya, bukan penanda kedua | `FOUNDATION.md` §4 | PRD-02 § Kondisi Transaksi BUKAN Status — Daftar Tertutup |
| Kanal 3 — Keadaan Pencatatan | Draft belum difinalkan. Label: `ui.draft_banner.*` | Nol atau satu | `FOUNDATION.md` §4 | PRD-02, baris "Berupa draft belum difinalkan" |

Ketiga kanal diwujudkan sebagai **tiga komponen terpisah yang tidak berbagi kode** (`FOUNDATION.md` §4).

**Selisih yang diketahui.** `FOUNDATION.md` §4 masih mendaftar isi Kanal 2 versi lama (Terlambat Dikembalikan sebagai butir sendiri, tanpa Dalam Proses Hibah Antar Tenant). PRD berperingkat lebih tinggi, jadi **isi** mengikuti PRD-02; `FOUNDATION.md` tetap beku dan dipakai untuk **bentuk**. Pembaruan daftarnya ditimbang di sesi 9.

**Peringatan implementasi.** Bila ketiga kanal digambar dengan bentuk yang sama, satu aset akan terlihat memiliki dua status sekaligus — pola kekacauan data sistem lama yang hendak dihapus (FR-20 — Batas Penanda).

## 4.5 Pembeda Draft vs Final

| Aspek | Aset Draft | Aset Final |
|---|---|---|
| Letak | Menu terpisah (3.2) | Daftar Aset (3.1) |
| Nomor aset | Tidak ada — label "belum bernomor" (`ui.draft.no_number`) | Ada, ditampilkan menonjol |
| QR | Tidak ada — area QR menjelaskan bahwa QR terbit setelah finalisasi (`ui.draft.qr_pending`) | Ada, dapat dicetak |
| Penanda halaman | Pita draft di seluruh lebar halaman (Kanal 3) | Tidak ada pita |
| Aksi tersedia | Lanjutkan Isi · Finalkan · Buang Draft (`ui.draft.actions.continue` · `.finalize` · `.discard`) | Aksi operasional sesuai wewenang |
| Muncul di statistik/dashboard | Tidak | Ya |
| Muncul di sesi audit | Tidak | Ya (bila status berpenanda `wajib_diaudit`) |
| Muncul di Tugas Saya | Ya, sebagai draft menggantung | Tidak |

---

# 5. Screen Inventory

Total **120 layar**: 113 layar dalam tiga belas grup layar aplikasi utama (A, B, C, D, E, F, G, I, J, K, L, M, N) ditambah 7 layar Portal Vendor (Grup H) di luar aplikasi utama. Grup layar berbeda dari grup menu samping §3. Rinciannya dihitung dari tabel di bawah: A 10 · B 2 · C 16 · D 2 · E 7 · F 11 · G 15 · H 7 · I 16 · J 6 · K 4 · L 15 · M 5 · N 4.

Perubahan jumlah dari v1.1 (114 layar) _(v2.0)_:

| Perubahan | Layar | Dasar |
|---|---|---|
| +3 | SCR-A08 Lupa Kata Sandi · SCR-A09 Atur Ulang Kata Sandi · SCR-A10 Konfirmasi Kata Sandi | H-4, U-15 |
| +1 | SCR-F11 Buku Perpindahan Antar Tenant | D-5, U-42 |
| +1 | SCR-F12 Cetak & Unggah BA Hibah | H-30, U-40 |
| +1 | SCR-F13 Terima Hibah | H-33, U-90 |
| +1 | SCR-G15 Konfirmasi Batalkan PO | H-35, U-47 |
| +1 | SCR-I16 Barang Tak Terdaftar | D-7, U-57 |
| −1 | SCR-F07 Pinjam Antar Tenant — dilebur ke SCR-F04 | H-31, U-43, U-86 |
| −1 | SCR-F10 Konfirmasi Pemindahan saat Periode Audit — menjadi dialog di SCR-F02 dan SCR-F03 | H-32, U-45 |
| **114 + 8 − 2 = 120** | | |

Nomor SCR-F07 dan SCR-F10 dipensiunkan dan tidak dipakai ulang.

**Cara membaca kolom.**

- **Elemen Fungsional** mencantumkan komponen yang wajib ada — bukan tata letak, bukan gaya visual.
- **Grup kunci** adalah nama grup di `lang/id/ui.php` (K-11). Judul layar memakai `ui.<grup>.title`. Tombol ditulis dengan kunci relatif di belakangnya, misalnya Simpan (`save`), yang berarti `ui.<grup>.actions.save`. Kalimat penegas ditulis maksudnya; bunyinya ditetapkan di `lang/id/` saat layar dibangun, di bawah `ui.<grup>.notice.*`.
- **Tombol di dalam layar disaring per kapabilitas tindakan** (§7, keputusan D-8). Tombol yang terhalang aturan bisnis tampil nonaktif beserta alasannya; tombol yang terhalang wewenang tidak dirender (S-01).
- Label status aset berasal dari master data, bukan kunci teks.

## Grup A — Akses & Sesi

| ID | Nama Layar | Grup kunci | Tujuan | Elemen Fungsional |
|---|---|---|---|---|
| SCR-A01 | Login | `login` | Autentikasi pengguna | Logo & nama sistem; field email; field kata sandi + tombol lihat/sembunyi; opsi ingat saya (`remember`); tombol Masuk (`submit`); tautan Lupa Kata Sandi (`forgot_password`) → SCR-A08; area pesan galat, termasuk penolakan akun nonaktif dengan pesan tersendiri, bukan pesan kredensial salah (ADR-0008 § Klarifikasi 10 September 2026). Tanpa indikator tenant (§0.2) |
| SCR-A02 | Pemilihan Tenant | `tenant_select` | Memilih satu tenant aktif setelah login | Kartu per tenant berisi kode, nama, jenis (Paroki/Kapel/Stasi), dan role pengguna di tenant tersebut; hanya tenant dengan baris role eksplisit yang tampil; tombol Masuk per kartu (`enter`) → Dashboard tenant itu; nama pengguna + tombol Keluar (`logout`). **Selalu dilewati setelah login, termasuk bagi pengguna yang hanya punya satu tenant** _(v2.0 — G-1, U-04)_. Tanpa indikator tenant (§0.2) |
| SCR-A03 | Tenant Switcher | `tenant_switcher` | Berpindah tenant di tengah sesi | Panel dari indikator tenant; tenant aktif ditandai jelas; daftar tenant lain yang berwenang; dialog konfirmasi yang menyatakan pengguna akan dibawa ke Dashboard tenant baru, isian formulir yang belum disimpan ditinggalkan, dan draft aset tetap tersimpan (N-02) _(v2.0 — H-15, U-17)_; tombol Batal (`cancel`) & Pindah (`confirm`) |
| SCR-A04 | Profil Pengguna | `profile` | Melihat dan mengubah identitas sendiri | Field nama dan email yang dapat diubah sendiri **tanpa** konfirmasi kata sandi; tombol Simpan (`save`); penegas bahwa setiap perubahan nama atau email dicatat riwayatnya; email unik di seluruh sistem _(v2.0 — H-16, U-18; PRD-10 § Identitas Akun Sendiri)_; daftar tenant + role per tenant (baca saja); tombol Ubah Kata Sandi (`change_password`) → SCR-A05; tombol Keluar (`logout`) |
| SCR-A05 | Ubah Kata Sandi | `password_change` | Mengganti kata sandi sendiri | Field kata sandi lama, baru, konfirmasi; indikator syarat; tombol Simpan (`save`) |
| SCR-A06 | Tanpa Wewenang (403) | `forbidden` | Menahan akses langsung ke URL yang tidak berwenang | Pola Halaman Pesan (ST-P8); pesan; keterangan tenant aktif & role saat ini bila halaman muncul di dalam sesi bertenant (§0.2); tombol Kembali ke Dashboard (`back_to_dashboard`) — sebelum tenant dipilih, tombol yang sama membawa ke Pemilihan Tenant |
| SCR-A07 | Tidak Ditemukan (404) | `not_found` | Menahan URL tidak dikenal | Pola Halaman Pesan (ST-P8); pesan; indikator tenant bila halaman muncul di dalam sesi bertenant _(v2.0 — H-17, U-19)_; tombol Kembali ke Dashboard (`back_to_dashboard`), dengan perilaku sebelum tenant dipilih sama seperti SCR-A06 |
| SCR-A08 | Lupa Kata Sandi _(v2.0 — H-4, U-15)_ | `password_forgot` | Meminta tautan atur ulang kata sandi | Field email; tombol Kirim Tautan (`send_link`); panel penegas setelah permintaan dikirim; tautan Kembali ke Login (`back_to_login`). Tanpa indikator tenant (§0.2) |
| SCR-A09 | Atur Ulang Kata Sandi _(v2.0 — H-4, U-15)_ | `password_reset` | Menetapkan kata sandi baru dari tautan email | Dibuka dari tautan email; field email; field kata sandi baru + konfirmasi; indikator syarat; tombol Simpan (`save`); setelah berhasil → SCR-A01. Tanpa indikator tenant (§0.2) |
| SCR-A10 | Konfirmasi Kata Sandi _(v2.0 — H-4, U-15)_ | `password_confirm` | Menegaskan identitas sebelum tindakan yang dilindungi | Muncul sebelum tindakan yang dilindungi konfirmasi kata sandi Fortify (ADR-0008); penjelasan singkat alasan diminta; field kata sandi; tombol Konfirmasi (`confirm`); setelah berhasil, kembali ke tindakan semula. Di dalam aplikasi: indikator tenant tampil |

## Grup B — Dashboard

| ID | Nama Layar | Grup kunci | Tujuan | Elemen Fungsional |
|---|---|---|---|---|
| SCR-B01 | Dashboard Tenant Aktif | `dashboard` | Ringkasan satu tenant | Isi mengikuti FR-18 di PRD-11 (dua belas butir) dan Isi Dashboard Tambahan (tujuh butir) _(v2.0 — H-18, U-22)_; blok mana yang tampil bagi role mana, beserta urutannya, diatur `docs/design/DASHBOARD_BLOCK_MAPPING.md`. **Blok nilai:** total nilai perolehan vs total nilai buku (jalur pembukuan); penurunan nilai buku tahunan; jumlah aset tidak disusutkan; jalur penyusutan pajak berdampingan dengan jalur pembukuan, tidak pernah dijumlahkan; ringkasan pengeluaran pemeliharaan. **Blok jumlah:** jumlah aset DUA ANGKA berdampingan — per set dan per biji. **Blok pemeliharaan:** aset harus dipelihara bulan berjalan; rekomendasi aset untuk PO rutin; aset melewati batas waktu pemeliharaan (pengingatnya cukup di dashboard, tanpa notifikasi — H-41). **Blok kewajiban:** tenggat Item Anak Tipe A mendekati/lewat. **Blok PO:** PO aktif per status; usulan status vendor menunggu persetujuan (tanpa notifikasi — PRD-07 FR-15); Daftar Tindak Lanjut belum ditangani. **Blok audit:** progres periode berjalan; Daftar Temuan Audit belum ditutup. **Blok peminjaman:** aset sedang dipinjamkan + peringatan lewat tenggat. **Blok perpindahan antar tenant Tertahan:** jumlah catatan Tertahan yang menyangkut tenant aktif, hanya sisi tenant aktif, dengan tautan ke SCR-F11 _(v2.0 — D-5, U-42)_. **Blok distribusi:** jumlah aset per kategori, per Jenis Barang, per ruangan; distribusi status; aset bernilai buku 0; aset baru per bulan. **Antrian Perlu Tanda Tangan:** PO fisik, draft BA Hibah Antar Tenant, draft BA Rekap Audit, dan draft BA Penghapusan yang menunggu tanda tangan pengguna. **Antrian Butuh Tindakan:** draft aset menggantung. **Notifikasi terbaru** ringkas → SCR-N03. **Pintasan laporan** → SCR-N01. **Karakteristik ruangan yang perlu perhatian.** Setiap blok punya tautan ke daftar rinciannya. Seluruh angka hanya tenant aktif (K-02). Blok yang tidak berwenang bagi role tidak dirender |
| SCR-B02 | Tugas Saya | `tasks` | Kumpulan pekerjaan tergantung milik pengguna | Dirender bagi Admin, Inventaris, Sarpras, Auditor; **tidak dirender** bagi Bendahara, Sekretariat, Romo _(v2.0 — H-11, U-25)_. Grup menu samping sendiri dan slot keempat menu bawah ponsel _(v2.0 — H-10, U-06)_. Butir: draft aset menggantung >1 bulan; sesi audit tergantung; temuan audit belum ditutup; tindak lanjut belum ditangani; PO menunggu tanda tangan dan unggah. Setiap butir tampil hanya bagi pemegang kapabilitas tindakan yang menuntaskannya (§7). Setiap baris menaut ke layar tempat pekerjaan dilanjutkan |

## Grup C — Aset

| ID | Nama Layar | Grup kunci | Tujuan | Elemen Fungsional |
|---|---|---|---|---|
| SCR-C01 | Daftar Aset | `asset_list` | Menelusuri aset final | Kolom: nomor aset, foto kecil, Jenis Barang, kategori, ruangan, divisi, status (Kanal 1), kondisi transaksi (Kanal 2, daftar tertutup §4.4), nilai buku; filter: kategori 3 level, ruangan, divisi, status, sumber perolehan, rentang tahun, penanda Benda Sendiri/Wadah-Set, kondisi transaksi; pencarian nomor & nama; urutan kolom; pilih-banyak dengan bar aksi bawah: Pindahkan Massal (`move_bulk`) → SCR-F03, Cetak Stiker (`print_sticker`) → SCR-C10; tombol Catat Aset Baru (`create`); tombol Ekspor (`export`); pagination |
| SCR-C02 | Daftar Draft Aset | `asset_drafts` | Menampung pencatatan yang belum difinalkan | Pita draft tingkat halaman (Kanal 3); kolom: nama sementara, kategori, dibuat oleh, tanggal dibuat, umur draft; penanda "menggantung >1 bulan"; aksi per baris: Lanjutkan Isi (`continue`) · Finalkan (`finalize`) · Buang (`discard`); panel penegas: draft tidak dihitung pada statistik dan tidak masuk audit |
| SCR-C03 | Detail Aset | `asset_detail` | Pusat informasi satu aset | Header: nomor aset, Jenis Barang, foto utama, penanda status (Kanal 1), penanda kondisi transaksi (Kanal 2); tombol aksi sesuai wewenang: Edit (`edit`) · Pindahkan (`move`) · Pinjamkan (`lend`) · Ubah Status (`change_status`) · Ganti (`replace`) · Hapus (`dispose`) · Cetak Stiker (`print_sticker`). Tombol yang terhalang penanda `mengunci_transaksi` atau PO aktif tampil nonaktif beserta alasannya; **Hapus tidak pernah terhalang penanda `mengunci_transaksi`** (BR-165) _(v2.0 — U-44)_. Tab: Ringkasan & Custom Field · Item Anak Tipe A · Item Anak Tipe B · Jadwal Pemeliharaan · Riwayat Status · Riwayat Pemindahan · Riwayat Pemeliharaan · Riwayat Penyusutan · Foto & Dokumen. Panel nilai: nilai perolehan, biaya lain-lain, nilai buku pembukuan, nilai buku pajak, umur ekonomis, kelompok pajak |
| SCR-C04 | Catat Aset — Input Tunggal | `asset_create` | Mencatat satu aset | Wizard 5 langkah: (1) Unggah invoice — opsional, gambar/PDF, → SCR-C07; (2) Data barang — dropdown Kategori → Sub-kategori → Jenis Barang bertingkat, dengan tombol Tambah Jenis Barang (`add_item_type`) yang membuka dialog berisi isian SCR-L04, hanya bagi pemegang wewenang tambah master Jenis Barang _(v2.0 — H-34, U-91)_; merek; nomor seri (boleh kosong); **tanggal perolehan: tanggal, bulan, dan tahun wajib lengkap**, disimpan tiga kolom terpisah, dengan validasi rentang 1 Januari 1950 s/d hari ini (BR-14, BR-119, PRD-03) _(v2.0 — H-24, U-28)_; ruangan; divisi; penanda Benda Sendiri/Wadah-Set; custom field yang muncul otomatis mengikuti kategori; (3) Nilai — harga barang, biaya lain-lain, total terhitung otomatis, sumber perolehan (Pembelian → nomor nota + tanggal + Mitra peran Supplier; Donasi → Donatur, boleh kosong), umur ekonomis & kelompok pajak terisi otomatis dan dapat diubah; (4) Foto — mengikuti saklar Wajib Foto kategori; (5) Tinjau. Tombol Simpan sebagai Draft (`save_draft`) di setiap langkah; tombol Finalkan (`finalize`) hanya di langkah akhir → SCR-C09. **Bila dibuka dari SCR-F13 Terima Hibah:** data hibah terisi — nomor aset lama tertaut, sumber perolehan Hibah Antar Tenant, uraian barang dari tenant asal; petugas melengkapi lokasi, divisi, dan field lain seperti input biasa (PRD-05 § Terima Hibah di Tenant Tujuan) _(v2.0 — H-33)_ |
| SCR-C05 | Catat Aset — Input Massal | `asset_create_bulk` | Mencatat beberapa unit sejenis sekaligus | Sama seperti SCR-C04 pada data induk, ditambah: field jumlah unit, **maksimal 100 unit per penyimpanan**, dengan galat pemblokir bila melebihi (BR-157) _(v2.0 — U-29)_; tabel rincian per unit (nomor seri & ruangan boleh berbeda per unit); satu foto dapat dipakai seluruh unit; panel pratinjau pembagian biaya lain-lain per unit dengan penegasan sisa pembulatan dibebankan pada unit pertama; ringkasan jumlah nomor aset yang akan terbit |
| SCR-C06 | Impor Excel | `asset_import` | Menambah data massal / migrasi (Admin saja) | Wizard 4 langkah: (1) Unduh templat (`download_template`) + unggah berkas; (2) Pemetaan kolom; (3) Hasil validasi — jumlah baris lolos vs gagal, tabel baris gagal beserta alasan per baris, tombol Unduh Baris Gagal (`download_failed`); (4) Konfirmasi impor (`import`) — baris lolos masuk, baris gagal ditolak dan tidak dipaksa masuk (NFR-15) _(v2.0 — U-87)_. Panel penegas: pelonggaran hanya dua — kewajiban foto, dan kelengkapan tanggal perolehan (tahun saja diperbolehkan) _(v2.0 — H-24; PRD-03, PRD-13)_. Aset hasil impor tanpa foto menyandang kondisi "Hasil Impor — Foto Belum Lengkap" (Kanal 2, BR-126) |
| SCR-C07 | Unggah Invoice & Hasil OCR | `invoice_ocr` | Membaca nama, deskripsi, nominal dari invoice | Area unggah berkas; pratinjau invoice berdampingan; hasil baca OCR dalam field yang dapat diedit; penegas bahwa hasil OCR wajib dikonfirmasi sebelum disimpan; keadaan gagal baca → form kosong siap isi manual, bukan halaman galat. Pembacaan mengikuti aturan OCR pustaka sumber terbuka yang berlaku (NFR-09); dasarnya sedang menunggu keputusan tertunda `docs/ROADMAP.md` §9 butir 4.11 _(v2.0 — U-32)_ |
| SCR-C08 | Pemilahan Item Invoice | `invoice_split` | Memilih baris invoice mana yang menjadi aset | Tabel baris invoice; pilihan per baris: Jadikan Aset / Catat sebagai Biaya Lain-lain; ringkasan total aset vs total biaya lain-lain; penjumlahan wajib sama dengan nilai invoice. Mengikuti catatan NFR-09 di SCR-C07 |
| SCR-C09 | Konfirmasi Finalisasi | `asset_finalize` | Menerbitkan nomor & QR | Ringkasan aset; penegas bahwa nomor aset terbit permanen dan tidak pernah dipakai ulang, sehingga jumlah barang perlu dipastikan; tombol Finalkan (`finalize`); hasil: nomor terbit, QR tampil, status awal Baik |
| SCR-C10 | Cetak Stiker QR | `qr_sticker_print` | Menyiapkan stiker ±2×2 cm | Pola dokumen (ST-P5) _(v2.0 — H-25, U-31)_; daftar aset terpilih; pratinjau lembar cetak; pengaturan jumlah per lembar; tombol Cetak (`print`); penegas bahwa stiker cukup ditempel sekali seumur aset dan tidak perlu dicetak ulang saat aset dipindahkan (BR-130); penegas bahwa penempelan stiker menjadi tanggung jawab Inventaris |
| SCR-C11 | Edit Aset | `asset_edit` | Mengubah data aset final | Form sama dengan SCR-C04 langkah 2–4 dalam mode edit; nomor aset terkunci; isian tanggal perolehan mengikuti ketentuan PRD-03; peringatan bila mengubah nilai perolehan / umur ekonomis / kelompok pajak: nilai buku dihitung ulang seketika dan menghasilkan baris penyesuaian baru; tombol Simpan (`save`) |
| SCR-C12 | Item Anak Tipe A | `child_type_a` | Mengelola kewajiban berjadwal | Daftar kewajiban (STNK, KIR, pajak, ganti oli); per baris: nama, Tenggat Pembayaran, Tanggal Pembayaran, Tenggat Berikutnya (otomatis), **pilihan basis perhitungan: Basis Tenggat atau Basis Tanggal** (BR-35) _(v2.0 — H-22, U-26)_, pola interval (setiap N hari/minggu/bulan/tahun, tanggal tetap bulanan, tanggal tetap tahunan, sekali saja), biaya, penanda mendekati/lewat tenggat, pengaturan CC email; tombol Tambah (`add`); tombol Tuntaskan Periode (`settle_period`); riwayat penuntasan |
| SCR-C13 | Item Anak Tipe B | `child_type_b` | Mengelola komponen fisik | Daftar komponen; per baris: nama, jumlah, satuan, status komponen (memakai master status yang sama); tombol Tambah (`add`); tombol Ubah Status (`change_status`); penegas bahwa komponen tidak memiliki nomor & QR sendiri dan tidak dapat dipisahkan dari induk; panel penghitung per biji; **tab Riwayat Status Komponen** — linimasa hanya-tambah: tanggal, komponen, status lama → baru, pelaku, catatan; tanpa tombol ubah maupun hapus (BR-65, S-04) _(v2.0 — H-23, U-27)_ |
| SCR-C14 | Riwayat Status Aset | `asset_status_history` | Menelusuri perubahan status | Linimasa hanya-tambah: tanggal, status lama → status baru, pelaku, sumber perubahan (manual / audit / usulan vendor disetujui), catatan; **tanpa tombol ubah maupun hapus** (S-04) _(v2.0 — U-30)_ |
| SCR-C15 | Jadwal Pemeliharaan Aset | `maintenance_schedule` | Mengatur interval pemeliharaan tingkat aset | Field interval; **pilihan basis perhitungan: Basis Tenggat atau Basis Tanggal** (BR-35) _(v2.0 — H-22, U-26)_; tanggal pemeliharaan terakhir; tanggal jatuh tempo berikutnya; keadaan kosong yang menyatakan aset tanpa jadwal tidak akan muncul sebagai rekomendasi; penanda bila kategori bertanda Perlu Jadwal Maintenance; tombol Simpan (`save`) |
| SCR-C16 | Ubah Status Aset | `asset_status_change` | Mengubah status di luar audit | Dropdown status dari master; field catatan wajib; pratinjau akibat tiga penanda perilaku status terpilih (`dihitung_aset_aktif` · `wajib_diaudit` · `mengunci_transaksi`); peringatan bila status baru mengunci transaksi; tombol Simpan (`save`) |

## Grup D — Scan QR

| ID | Nama Layar | Grup kunci | Tujuan | Elemen Fungsional |
|---|---|---|---|---|
| SCR-D01 | Pemindai QR Aset | `asset_scan` | Membuka aset dari stiker | **Layar hasil baca aset** _(v2.0 — H-26, U-33)_: dibuka dari tombol SCAN setelah kode dikenali sebagai nomor aset (§4.2), atau dari menu Scan. Bila dibuka dari menu: jendela kamera, kotak bidik, tombol ganti kamera & senter, dan field ketik nomor aset — di komputer tanpa kamera hanya field ketik yang tampil. Kode yang dikenali sebagai URL ruangan dialihkan ke SCR-D02; kode lain menampilkan pesan tidak dikenali. Hasil baca → kartu ringkas aset (nomor, nama, foto, status, kondisi transaksi) + aksi kontekstual sesuai wewenang: Lihat Detail (`view`) · Pindahkan (`move`) · Pinjamkan (`lend`) · Ubah Status (`change_status`) · Tambahkan ke Sesi Audit (`add_to_audit`) · Tambahkan ke Keranjang Pemindahan Massal (`add_to_bulk_move`) |
| SCR-D02 | Halaman QR Ruangan | `room_qr_page` | Halaman tujuan dari QR ruangan — **layar lapangan** _(v2.0 — H-29, U-37)_ | Memeriksa login lebih dulu, **lalu memeriksa bahwa ruangan milik tenant aktif**; ruangan tenant lain tidak ditampilkan (BR-167) _(v2.0 — U-34)_; header ruangan: nomor ruangan, nama, lokasi utama, foto; blok karakteristik ruangan; daftar aset di ruangan tersebut dengan jumlah; tombol aksi lapangan: Tambah Aset di Ruangan Ini (`add_asset`) · Pindahkan Aset (`move`) · Mulai Audit Ruangan Ini (`start_audit`) — audit tidak pernah dimulai otomatis oleh scan (BR-58); tombol muncul hanya bila role berwenang. Pengelolaan ruangan ada di SCR-E03 |

## Grup E — Lokasi & Ruangan

| ID | Nama Layar | Grup kunci | Tujuan | Elemen Fungsional |
|---|---|---|---|---|
| SCR-E01 | Daftar Lokasi Utama | `location_list` | Melihat pengelompokan lokasi | Tabel **disaring ke tenant aktif**: kode 2 digit, nama, jumlah ruangan, jumlah aset; kolom tenant pemilik dihapus _(v2.0 — H-27, U-35)_; panel penegas bahwa Lokasi Utama tidak memiliki karakteristik, foto, maupun QR; penanda khusus untuk kode 99 "Tidak Diketahui" |
| SCR-E02 | Daftar Ruangan | `room_list` | Menelusuri ruangan | Tabel: nomor ruangan, nama, lokasi utama, jumlah aset, aktif/nonaktif; filter lokasi utama & status aktif; pencarian; tombol Tambah Ruangan (`create`); penanda khusus untuk Ruangan placeholder "Tidak Diketahui" |
| SCR-E03 | Detail Ruangan | `room_detail` | Pusat informasi satu ruangan — **layar pengelolaan** _(v2.0 — H-29, U-37)_ | Dibuka dari menu dan daftar ruangan. Header: nomor, nama, lokasi utama, foto; tab: Karakteristik · Daftar Aset · QR Ruangan · Riwayat Perubahan; tombol: Edit (`edit`) → SCR-E04 · Kelola Karakteristik (`manage_characteristics`) → SCR-E05 · Unduh QR (`download_qr`) → SCR-E07 · Mulai Audit (`start_audit`) — ditekan dengan sengaja (BR-58). Tindakan lapangan dari QR ada di SCR-D02 |
| SCR-E04 | Form Ruangan | `room_form` | Menambah/mengubah ruangan | Field: lokasi utama induk (dropdown); nama ruangan; **kode dua digit sub-lokasi — dibangkitkan sistem dengan kelipatan sepuluh dan boleh diubah petugas** (FR-04, BR-162) _(v2.0 — H-28, U-36)_; nomor resmi yang terbentuk dari format tenant–lokasi–sub; foto; saklar aktif/nonaktif; peringatan saat menonaktifkan bahwa ruangan nonaktif tidak akan muncul sebagai tujuan pemindahan; tombol Simpan (`save`) |
| SCR-E05 | Kelola Karakteristik Ruangan | `room_characteristics` | Mencatat isi tetap ruangan | Tabel bebas: Nama · Jumlah · Satuan · Keterangan; tombol Tambah Baris (`add_row`); tombol Simpan (`save`) yang menghasilkan baris riwayat berisi keadaan sebelum dan sesudah (BR-22) |
| SCR-E06 | Riwayat Perubahan Ruangan | `room_history` | Menelusuri perubahan ruangan | Linimasa hanya-tambah: perubahan karakteristik (sebelum dan sesudah, BR-22) dan perubahan nama; pelaku & tanggal; **tanpa tombol ubah maupun hapus** (S-04) _(v2.0 — U-30, U-39)_ |
| SCR-E07 | QR Ruangan | `room_qr` | Mengunduh QR ruangan | Pola dokumen (ST-P5); pratinjau QR; penegas bahwa QR ruangan berisi tautan halaman dan tidak dicetak sebagai stiker; tombol Unduh (`download`) |

## Grup F — Pemindahan

| ID | Nama Layar | Grup kunci | Tujuan | Elemen Fungsional |
|---|---|---|---|---|
| SCR-F01 | Riwayat Pemindahan | `movement_history` | Menelusuri seluruh pemindahan | Tabel hanya-tambah: tanggal, aset, ruangan asal → tujuan, alasan, pelaku, bentuk (permanen/massal/peminjaman/antar tenant), penanda "terjadi saat periode audit", penanda baris pembatalan; filter periode & bentuk; **tombol Koreksi per baris** (`correct`) → SCR-F09, sesuai wewenang pemindahan _(v2.0 — H-34, U-91)_. Tanpa tombol ubah maupun hapus. Tombol Koreksi adalah pengecualian tertulis atas aturan layar hanya-tambah (S-04): ia membuat baris pembatalan baru, tidak mengubah baris yang ada |
| SCR-F02 | Pemindahan Permanen | `move_permanent` | Memindahkan aset antar ruangan | Langkah: (1) Pilih aset — scan QR atau cari; (2) Pilih ruangan tujuan — ruangan nonaktif/dibuang tidak muncul; (3) Pilih alasan dari Master Alasan Pemindahan; (4) Layar pemeriksaan larangan — aset berpenanda `mengunci_transaksi` atau dalam PO aktif ditolak beserta alasannya (BR-137); (5) Konfirmasi (`confirm`). Panel penegas: nomor aset tidak berubah · Item Anak Tipe B ikut berpindah · divisi pengelola tetap. **Dialog Konfirmasi Pemindahan saat Periode Audit** _(v2.0 — H-32, U-45; menggantikan SCR-F10)_: muncul sebelum langkah (5) bila Periode Stock Opname sedang berjalan; menjelaskan bahwa pemindahan diberi penanda khusus agar tidak terbaca sebagai temuan; tombol Batal (`cancel`) & Lanjutkan (`continue`) |
| SCR-F03 | Pemindahan Massal | `move_bulk` | Memindahkan banyak aset sekaligus | Keranjang aset dengan penambahan via scan berulang; tabel keranjang; **tujuan boleh berbeda per aset** (BR-136); alasan dapat disamakan atau dibedakan; ringkasan sebelum simpan; daftar aset yang ditolak beserta alasannya — aset yang ditolak tidak menggagalkan aset lain (ST-P6) _(v2.0 — U-87)_; dialog Konfirmasi Pemindahan saat Periode Audit, sama seperti SCR-F02; tombol Simpan (`save`) |
| SCR-F04 | Catat Peminjaman | `loan_create` | Mencatat aset dibawa keluar, **termasuk pinjam antar tenant** _(v2.0 — H-31, U-43, U-86)_ | Pilih aset; pilih Peminjam dari master, termasuk entri "Internal — Tenant [Kode]" untuk pinjam antar tenant (BR-155); tanggal rencana kembali (wajib); catatan; panel penegas: lokasi tercatat TIDAK berubah — aset hanya diberi penanda sedang dipinjamkan. **Bila peminjamnya entri Internal:** panel penegas tambahan — data tetap di tenant asal, tenant tujuan tidak dapat melihat aset ini, konfirmasi dilakukan di luar sistem; catatan Buku Perpindahan Antar Tenant jenis Pinjam ikut terbit (BR-175). Tombol Simpan (`save`) |
| SCR-F05 | Daftar Peminjaman Aktif | `loan_active` | Memantau aset yang dipinjamkan | Melayani peminjaman biasa dan pinjam antar tenant _(v2.0 — H-31)_. Tabel: aset, peminjam (entri Internal tampil sebagai "Internal — Tenant [Kode]"), instansi, tanggal pinjam, rencana kembali, sisa hari / keterlambatan; penanda terlambat (varian kondisi Sedang Dipinjamkan, §4.4); tombol Catat Pengembalian (`return`) per baris → SCR-F06; filter terlambat |
| SCR-F06 | Catat Pengembalian | `loan_return` | Menutup catatan peminjaman | Melayani peminjaman biasa dan pinjam antar tenant _(v2.0 — H-31)_. Ringkasan peminjaman; field pihak pengembali; tanggal kembali; catatan kondisi; tombol Simpan (`save`). Untuk pinjam antar tenant, catatan Buku Perpindahan berlanjut ke Dikembalikan lalu Selesai |
| SCR-F08 | Hibah Antar Tenant | `grant_create` | Memindahkan kepemilikan aset ke tenant lain | Wizard: (1) Pilih aset — aset berpenanda `mengunci_transaksi` tetap boleh dipilih (BR-165) _(v2.0 — U-44)_; (2) Pilih tenant tujuan; (3) Tinjau akibat — panel penegas: aset asal menjadi berstatus Dihibahkan · tenant tujuan menerbitkan nomor baru yang tertaut ke nomor lama · riwayat lama tetap di tenant asal sebagai arsip; (4) Terbitkan BA Hibah draft (`issue_draft`) → dilanjutkan di SCR-F12 _(v2.0 — H-30)_. Panel penegas penandatangan BA Hibah: Inventaris dan Sie Sarpras tenant asal + Romo Kepala Paroki; **tenant tujuan bukan penandatangan** (BR-154) _(v2.0 — U-41)_. Sejak diajukan, aset menyandang kondisi "Dalam Proses Hibah Antar Tenant" (Kanal 2), dan catatan Buku Perpindahan jenis Hibah terbit berstatus Diajukan |
| SCR-F09 | Koreksi Pemindahan | `movement_correction` | Membatalkan pemindahan keliru | Dibuka dari tombol Koreksi di SCR-F01, dengan baris riwayat terpilih sudah terisi _(v2.0 — H-34, U-91)_; field alasan pembatalan wajib; panel penegas: sistem membuat baris pembatalan dan riwayat lama tidak dihapus; tombol Simpan (`save`) |
| SCR-F11 | Buku Perpindahan Antar Tenant _(v2.0 — D-5, U-42)_ | `transfer_ledger` | Memantau perpindahan antar tenant yang menyangkut tenant aktif | Tabel catatan yang tenant aktifnya menjadi asal atau tujuan — **tiap tenant hanya melihat sisinya sendiri** (§0.1): jenis (Hibah/Pinjam), arah (keluar/masuk), nomor aset kedua sisi, kode tenant lawan, ruangan asal/tujuan (teks), dokumen penyerta, status (Hibah: Diajukan · Ditutup di Asal · Terbit di Tujuan · Selesai; Pinjam: Diajukan · Berjalan · Dikembalikan · Selesai; keduanya dapat berstatus Tertahan), pelaku & waktu tiap langkah; filter jenis, arah, status. Baris **Tertahan** ditonjolkan, menyebut langkah yang belum selesai, dan menaut ke layar yang melanjutkannya: sisi asal → SCR-F12, sisi tujuan → SCR-F13. Tanpa angka gabungan kedua tenant. Tanpa tombol ubah maupun hapus pada baris (PRD-05, BR-175, DD-50). Tindakan pemulihan Tertahan di luar kedua layar itu belum ditetapkan PRD-05 — catatan terbuka |
| SCR-F12 | Cetak & Unggah BA Hibah _(v2.0 — H-30, U-40)_ | `grant_document` | Menyelesaikan BA Hibah Antar Tenant di tenant asal | Pola dokumen (ST-P5), mengikuti pola penghapusan. Pratinjau BA Hibah dengan kolom TTD Inventaris dan Sie Sarpras tenant asal + Romo Kepala Paroki (BR-154) _(v2.0 — U-41)_; tombol Cetak (`print`); area unggah scan ber-TTD (`upload`) — Admin dan Inventaris (H-39); nomor BA; tanggal; tombol Simpan (`save`). Akibat unggah: catatan Buku Perpindahan berpindah ke Ditutup di Asal, dan catatan itu tampil di SCR-F13 tenant tujuan |
| SCR-F13 | Terima Hibah _(v2.0 — H-33, U-90)_ | `grant_receive` | Pintu masuk pencatatan aset hasil hibah di tenant tujuan | Daftar catatan Buku Perpindahan jenis Hibah yang menuju tenant aktif dan sudah Ditutup di Asal: nomor aset lama, kode tenant asal, uraian barang, tanggal; tombol Terima (`receive`) per baris → membuka SCR-C04 dengan data hibah terisi. **Bukan layar pencatatan tersendiri.** Saat aset difinalkan, catatan berpindah ke Terbit di Tujuan lalu Selesai; catatan yang belum difinalkan tetap tampil sebagai Tertahan. Panel penegas: tenant tujuan tidak menjadi penandatangan BA Hibah (PRD-05 § Terima Hibah di Tenant Tujuan) |

Nomor SCR-F07 (Pinjam Antar Tenant) dan SCR-F10 (Konfirmasi Pemindahan saat Periode Audit) dipensiunkan di v2.0 dan tidak muncul di tabel ini.

## Grup G — Pemeliharaan & Purchase Order

| ID | Nama Layar | Grup kunci | Tujuan | Elemen Fungsional |
|---|---|---|---|---|
| SCR-G01 | Rekomendasi Pemeliharaan Rutin | `maintenance_recommendation` | Menyusun daftar kerja jalur A | Tabel aset yang masuk jadwal bulan berjalan; bagian terpisah untuk aset terlewat jadwal — pengingatnya tampil di sini dan di dashboard, tanpa notifikasi (PRD-07 FR-12) _(v2.0 — H-41, U-82)_; kolom: aset, ruangan, jadwal terakhir, jatuh tempo; pilih-banyak → tombol Buat PO Rutin (`create_po`) → SCR-G04; keadaan kosong yang menyatakan aset tanpa jadwal terisi tidak pernah muncul di sini |
| SCR-G02 | Catat Pemeliharaan Tanpa Vendor | `maintenance_manual` | Mencatat perbaikan sendiri | Pilih aset; tanggal; jenis pekerjaan; biaya; catatan; foto opsional; tombol Simpan (`save`) |
| SCR-G03 | Daftar PO | `po_list` | Memantau seluruh PO | Tabel: nomor PO, jenis (Rutin/Insidental), vendor, jumlah aset, nilai, status (Draft · Terbit · Dalam Pengerjaan · Selesai · Ditutup · Dibatalkan), **status pembayaran (Belum Dibayar · Dibayar Sebagian · Lunas)** _(v2.0 — H-38, U-53)_; filter status, status pembayaran & periode; tombol Buat PO (`create`) |
| SCR-G04 | Buat PO Rutin | `po_create_routine` | Membuat PO dari rekomendasi | Vendor dipilih dari Master Mitra berperan Vendor; daftar aset terpilih, **dengan catatan per baris aset** yang menyebut komponen yang dikerjakan bila pekerjaannya menyangkut Item Anak Tipe B (BR-70, BR-52) _(v2.0 — U-51)_; nominal per pcs & nominal total; catatan tingkat PO; panel penegas: satu PO memuat aset dari satu tenant dan satu vendor saja; tombol Simpan sebagai Draft (`save_draft`) |
| SCR-G05 | Buat PO Insidental | `po_create_incidental` | Membuat PO dari penawaran vendor | Vendor; deskripsi masalah; daftar aset dengan catatan per baris aset seperti SCR-G04 _(v2.0 — U-51)_; nominal per pcs diketik manual; satu penawaran final disimpan; tombol Simpan sebagai Draft (`save_draft`) |
| SCR-G06 | Detail PO | `po_detail` | Pusat informasi satu PO | Header: nomor PO, vendor, status, status pembayaran, nilai; tab: Daftar Aset · Sesi Kerja · Usulan Status · Dokumen · Pembayaran; tombol sesuai status dan wewenang: Cetak PO (`print`) → SCR-G07 · Unggah PO ber-TTD (`upload`) → SCR-G08 · Buka Sesi Kerja (`open_session`) → SCR-G09 · Batalkan PO (`cancel_po`) → SCR-G15 · Terbitkan Draft Konfirmasi (`issue_confirmation`) → SCR-G12. Panel penegas perpindahan status otomatis _(v2.0 — H-35, U-47)_: Terbit → Dalam Pengerjaan saat vendor memulai sesi kerja pertama; Dalam Pengerjaan → Selesai saat seluruh aset dalam PO dituntaskan dan lolos crosscheck |
| SCR-G07 | Cetak Purchase Order | `po_print` | Menyiapkan PO untuk TTD fisik | Pola dokumen (ST-P5); pratinjau dokumen dengan kolom tanda tangan Sarpras & Romo; tombol Cetak (`print`) / Unduh PDF (`download_pdf`) |
| SCR-G08 | Unggah PO ber-TTD | `po_upload` | Mengesahkan PO | Pola dokumen (ST-P5); area unggah scan; pratinjau; tombol Simpan (`save`); unggah tersedia selama PO berstatus Draft, **tanpa syarat sudah dicetak lewat sistem** (keputusan pemilik proyek 17 September 2026, U-68); akibat: status PO menjadi Terbit |
| SCR-G09 | Kelola Sesi Kerja Vendor | `vendor_session` | Menerbitkan akses vendor | Field nomor SPK dari vendor; tanggal sesi; tombol Buka Sesi (`open_session`) → menampilkan tautan + token; tombol Salin Tautan (`copy_link`); daftar sesi berjalan & selesai, **dengan umur sesi (hari sejak aktivitas terakhir) dan peringatan menjelang batas 60 hari** _(v2.0 — H-36, U-50)_; penutup tiap sesi selesai: petugas atau sistem; tombol Tutup Sesi (`close_session`); penegas bahwa token berakhir bersama sesi, dan sesi tanpa aktivitas 60 hari berturut-turut ditutup otomatis (PRD-07). Ambang "menjelang batas" belum ditetapkan PRD-07 — catatan terbuka |
| SCR-G10 | Usulan Status Vendor | `vendor_proposal` | Menyetujui/menolak usulan | Daftar usulan: aset, status sekarang → status diusulkan, catatan vendor, foto sebelum & sesudah; tombol Setujui (`approve`) & Tolak (`reject`) per baris; catatan wajib; penegas bahwa data aset berubah hanya setelah persetujuan; penegas bahwa **usulan disetujui maupun ditolak menerbitkan baris Daftar Tindak Lanjut** (PRD-07 FR-15, BR-45) _(v2.0 — H-37, U-52)_; usulan yang menunggu tidak menerbitkan notifikasi |
| SCR-G11 | Daftar Tindak Lanjut | `follow_up` | Menuntaskan aset bermasalah dari usulan vendor | Tabel: aset, sumber usulan, **asal baris (usulan disetujui / usulan ditolak)** _(v2.0 — H-37)_, tanggal masuk, umur, status penanganan; tombol tindakan: Penghapusan (`dispose`) · Pemindahan (`move`) · Penggantian (`replace`); tombol Tutup (`close`) dengan catatan wajib; label sumber "Usulan Vendor" agar tidak tertukar dengan Temuan Audit |
| SCR-G12 | Draft Konfirmasi Pemeliharaan | `maintenance_confirmation` | Menutup PO | Pola dokumen (ST-P5); pratinjau dokumen dengan kolom TTD Vendor, M&E, Sarpras; tombol Cetak (`print`); area unggah scan ber-TTD (`upload`) — Admin dan Inventaris (H-39) _(v2.0 — U-85)_; akibat unggah: status PO menjadi Ditutup |
| SCR-G13 | Pembayaran & Invoice PO | `po_payment` | Melacak sisi pembayaran | Status pembayaran (Belum Dibayar · Dibayar Sebagian · Lunas) _(v2.0 — H-38)_; tanggal; nominal; area unggah invoice vendor; tombol Catat Pembayaran (`record_payment`) — Admin, Inventaris, dan Bendahara (H-39) _(v2.0 — U-85)_; riwayat pembayaran |
| SCR-G14 | Hasil Crosscheck Sesi Vendor | `vendor_crosscheck` | Memeriksa kiriman vendor | Perbandingan jumlah aset di PO vs aset yang dituntaskan vendor; **per aset: kelengkapan data pemeliharaan, foto sebelum, dan foto sesudah** (BR-46) _(v2.0 — U-49)_; daftar aset dengan catatan URGENT (tak dapat diperbaiki); jam mulai & jam selesai per aset; jumlah yang belum sesuai adalah penyelesaian sebagian yang sah dan dilanjutkan dengan sesi kerja berikutnya (BR-47) _(v2.0 — U-48)_; tombol Terbitkan Draft Konfirmasi (`issue_confirmation`) → SCR-G12 — Admin dan Inventaris (H-39), aktif hanya bila jumlah sesuai |
| SCR-G15 | Konfirmasi Batalkan PO _(v2.0 — H-35, U-47)_ | `po_cancel` | Membatalkan PO dengan alasan tercatat | Pola Panel / Konfirmasi (ST-P9). Ringkasan PO: nomor, vendor, status, jumlah aset, sesi kerja yang sedang berjalan; field alasan pembatalan wajib; panel penegas akibat: status PO menjadi Dibatalkan; tombol Kembali (`back`) & Batalkan PO (`confirm`). Tersedia selama PO belum Selesai, Ditutup, atau Dibatalkan (PRD-07 FR-13: dibatalkan sebelum/selama pengerjaan). Nasib sesi kerja dan token yang masih berjalan saat PO dibatalkan belum ditetapkan PRD-07 — catatan terbuka |

## Grup H — Portal Vendor (di luar aplikasi utama)

Tanpa indikator tenant, menu, pemilih tenant, maupun pencarian (N-04, §0.2). Bahasa dan sumber teks: §0.3.

| ID | Nama Layar | Grup kunci | Tujuan | Elemen Fungsional |
|---|---|---|---|---|
| SCR-H01 | Masuk via Token | `vendor_entry` | Membuka sesi kerja vendor | Halaman polos tanpa navigasi aplikasi; nama vendor; nomor PO; tombol Masuk ke Sesi (`enter`); token yang sudah tidak berlaku diarahkan ke SCR-H07 |
| SCR-H02 | Ringkasan PO Vendor | `vendor_po` | Melihat lingkup pekerjaan | Nomor PO; daftar aset dalam PO beserta status pengerjaan (belum · sedang · selesai); penghitung progres; tombol Mulai Pengerjaan (`start_work`) → SCR-H03; tanpa akses ke aset lain dan tanpa data tenant |
| SCR-H03 | Scan QR Aset (Vendor) | `vendor_scan` | Menambahkan aset ke keranjang kerja | Pemindai kamera; keranjang aset; penolakan jelas bila aset tidak terdaftar di PO ini; **penolakan jelas bila kode yang terbaca bukan nomor aset** (misalnya QR ruangan), tanpa berpindah halaman (K-05) _(v2.0 — U-55)_ |
| SCR-H04 | Form Pengerjaan Aset | `vendor_work` | Mencatat pekerjaan per aset | Identitas aset; tombol Mulai (`start`, mencatat jam mulai); field data pemeliharaan; unggah 1 foto SEBELUM dan 1 foto SESUDAH; tombol Selesai (`finish`, mencatat jam selesai); kotak centang "Tidak dapat diperbaiki" + catatan URGENT |
| SCR-H05 | Usulkan Perubahan Status | `vendor_proposal_form` | Mengusulkan status aset induk | Dropdown status usulan; catatan; penegas bahwa usulan perlu persetujuan Inventaris; tombol Kirim Usulan (`submit`); Item Anak tidak dapat diusulkan — bagian ini tidak dirender |
| SCR-H06 | Kirim Hasil Sesi | `vendor_submit` | Menyerahkan pekerjaan | Ringkasan aset dikerjakan; daftar aset belum selesai; tombol Kirim (`submit`); hasil crosscheck ditampilkan — jumlah yang belum sesuai dilanjutkan di sesi kerja berikutnya (BR-47) |
| SCR-H07 | Sesi Berakhir | `vendor_session_ended` | Menutup akses | Pola Halaman Pesan (ST-P8) _(v2.0 — H-6, H-40)_; pesan dibedakan menurut penyebab: sesi ditutup petugas · sesi ditutup otomatis karena 60 hari tanpa aktivitas · token tidak berlaku _(v2.0 — H-36, U-50)_; tanpa tautan masuk kembali |

## Grup I — Audit & Stock Opname

| ID | Nama Layar | Grup kunci | Tujuan | Elemen Fungsional |
|---|---|---|---|---|
| SCR-I01 | Daftar Periode Stock Opname | `audit_periods` | Menelusuri periode | Tabel: nama periode, tanggal buka, status (Berjalan/Ditutup), jumlah ruangan wajib, progres, jumlah temuan terbuka; tombol Buka Periode Baru (`open_period`) → SCR-I02, hanya bagi pemegang wewenang buka periode _(v2.0 — D-8, U-58)_ |
| SCR-I02 | Buka Periode Stock Opname | `audit_period_open` | Memulai periode | Nama periode; tanggal; daftar seluruh ruangan tenant dengan kotak centang "wajib diaudit"; tombol Pilih Semua (`select_all`); penegas bahwa ruangan tertentu boleh dikecualikan; ringkasan jumlah ruangan wajib; tombol Buka Periode (`open_period`) |
| SCR-I03 | Detail & Progres Periode | `audit_period_detail` | Memantau jalannya audit | Kartu progres: ruangan selesai / total; daftar ruangan beserta status sesi (belum · berjalan · tergantung · selesai) dan petugasnya; tautan ke Daftar Temuan → SCR-I11; tombol Tutup Periode (`close_period`) → SCR-I13, hanya bagi pemegang wewenang tutup periode _(v2.0 — D-8, U-58)_ |
| SCR-I04 | Daftar Sesi Audit Ruangan | `audit_sessions` | Memilih ruangan untuk diaudit | Daftar ruangan wajib; penanda sesi tergantung; tombol Mulai (`start`) / Lanjutkan (`resume`) per ruangan → SCR-I05 |
| SCR-I05 | Sesi Audit Ruangan | `audit_session` | Layar kerja auditor | Header: nama ruangan + penghitung jumlah aset ter-scan dari total; tombol Scan besar (`scan`); daftar aset ruangan dengan tiga keadaan: ter-scan cocok · belum di-scan · ditandai tidak ditemukan; daftar pengecualian terpisah yang **hanya** berisi aset berstatus keluar (penanda `wajib_diaudit` tidak menyala) dan aset dalam PO aktif, dengan keterangan keberadaannya agar tidak disangka hilang; **aset sedang dipinjamkan bukan pengecualian — tampil di daftar utama dan wajib ditandai auditor** (BR-147) _(v2.0 — U-56)_; tombol Ubah Status Aset (`change_status`, khusus dalam audit) — **nonaktif beserta alasannya sampai temuan atas aset itu tercatat** (BR-85) _(v2.0 — D-7, U-57)_; tombol Catat Barang Tak Terdaftar (`record_unregistered`) → SCR-I16 _(v2.0 — D-7)_; aset yang di-scan tetapi terdaftar di ruangan lain → SCR-I15; tombol Tandai Tidak Ditemukan (`mark_missing`) → SCR-I09; tombol Gantung Sesi (`suspend`); tombol Tutup Sesi (`close_session`) → SCR-I10 |
| SCR-I06 | Verifikasi Item Anak Tipe B | `audit_child_type_b` | Menghitung komponen | Daftar komponen aset yang sedang di-scan; jumlah tercatat vs field jumlah terhitung; selisih ditampilkan otomatis; catatan; selisih menghasilkan temuan |
| SCR-I07 | Verifikasi Item Anak Tipe A | `audit_child_type_a` | Memeriksa kewajiban | Daftar kewajiban; pilihan "dokumen fisik ada / tidak ada"; penanda tenggat lewat; catatan; penyimpangan menghasilkan temuan |
| SCR-I08 | Verifikasi Karakteristik Ruangan | `audit_room_check` | Memeriksa isi tetap ruangan | Daftar karakteristik tercatat; pilihan sesuai / tidak sesuai + catatan; tanpa tombol edit — auditor hanya mencatat temuan |
| SCR-I09 | Tandai Aset Tidak Ditemukan | `audit_mark_missing` | Menandai manual | Daftar aset belum di-scan, termasuk aset sedang dipinjamkan; kotak centang per aset; catatan wajib; penegas bahwa penandaan dilakukan manual dan sistem tidak menandai otomatis; tombol Simpan (`save`) |
| SCR-I10 | Tutup Sesi Ruangan | `audit_session_close` | Menutup satu ruangan | Ringkasan: cocok, tidak ditemukan, salah ruangan, selisih komponen, kewajiban menyimpang, karakteristik tidak sesuai, barang tak terdaftar; tombol Tutup Sesi (`close_session`); sesi tertutup tidak dapat dibuka kembali |
| SCR-I11 | Daftar Temuan Audit | `audit_findings` | Menuntaskan temuan | Tabel: aset/objek, jenis temuan, ruangan, sesi asal, catatan auditor, status (Terbuka · Ditindaklanjuti — Proses Terpisah · Ditutup); **temuan hasil penggabungan otomatis** — dua temuan bertentangan atas satu aset (hilang di satu ruangan, ditemukan di ruangan lain) — tampil sebagai satu baris yang menyebut kedua sesi asal (BR-84, NFR-12) _(v2.0 — U-59)_; label sumber "Stock Opname" agar tidak tertukar dengan Daftar Tindak Lanjut; filter status; tombol Tindak (`act`) → SCR-I12 |
| SCR-I12 | Detail & Tindak Temuan | `audit_finding_detail` | Menutup satu temuan | Rincian temuan; untuk temuan gabungan, kedua catatan asal ditampilkan; riwayat penanganan; catatan wajib; pilihan hasil: Ditutup / Ditindaklanjuti — Proses Terpisah; tombol Simpan (`save`), hanya bagi pemegang wewenang tindak & tutup temuan; penegas bahwa temuan tidak hilang otomatis walaupun aset terkait sudah diproses |
| SCR-I13 | Tutup Periode Stock Opname | `audit_period_close` | Menutup periode | Daftar prasyarat dengan tanda centang: seluruh ruangan selesai · seluruh temuan tertutup atau berstatus Ditindaklanjuti — Proses Terpisah; tombol Tutup Periode (`close_period`) nonaktif selama prasyarat belum terpenuhi, disertai keterangan sisa penghalang |
| SCR-I14 | BA Rekap Audit | `audit_report` | Dokumen penutup periode | Pola dokumen (ST-P5). Pratinjau BA satu periode dengan kolom TTD Auditor, Inventaris, Romo; penegas lintas tenant: pada periode tenant JP/AG, penandatangan Inventaris adalah Inventaris tenant tersebut sedangkan Romo Paroki tetap; tombol Cetak (`print`); area unggah scan ber-TTD (`upload`) — Admin dan Inventaris (H-39) _(v2.0 — U-85)_ |
| SCR-I15 | Aset Ditemukan di Ruangan Lain | `audit_wrong_room` | Menangani skenario salah ruangan | Kartu konfirmasi: aset terdaftar di ruangan A, di-scan di ruangan B; penegas bahwa lokasi tetap di ruangan lama sampai ada pemindahan resmi; tombol Catat sebagai Temuan (`record_finding`) |
| SCR-I16 | Barang Tak Terdaftar _(v2.0 — D-7, U-57)_ | `audit_unregistered` | Mencatat barang fisik yang ada di ruangan tetapi tidak terdaftar | Dibuka dari SCR-I05. Field: nama barang, jumlah, foto, catatan; ruangan dan sesi asal terisi otomatis; tombol Catat sebagai Temuan (`record_finding`); penegas bahwa barang dicatat sebagai temuan dan **tidak** langsung didaftarkan sebagai aset (BR-86, FR-16 skenario keenam) |

## Grup J — Penghapusan & Penggantian

Judul grup di v1.1 menyebut "Hibah". Hibah keluar organisasi belum punya requirement dan ditunda (keputusan D-6, temuan U-60); hibah antar tenant ada di Grup F _(v2.0)_.

| ID | Nama Layar | Grup kunci | Tujuan | Elemen Fungsional |
|---|---|---|---|---|
| SCR-J01 | Catat Penghapusan | `disposal_create` | Memulai proses penghapusan | Pilih aset (tunggal/banyak) — aset berpenanda `mengunci_transaksi` tetap boleh dipilih (BR-165) _(v2.0 — U-44)_; alasan; catatan; tombol Simpan (`save`) → status aset menjadi Dalam Proses Penghapusan; penegas bahwa aset tetap disusutkan selama proses BA berjalan |
| SCR-J02 | Daftar Proses Penghapusan | `disposal_list` | Memantau BA berjalan | Tabel: aset, tanggal mulai, status BA (Draft · Dicetak · BA Final Terunggah), nomor BA; tombol Cetak BA (`print`) → SCR-J03 & Unggah BA Final (`upload`) → SCR-J04 sesuai wewenang |
| SCR-J03 | Cetak BA Penghapusan | `disposal_print` | Menyiapkan dokumen | Pola dokumen (ST-P5); pratinjau BA dengan kolom TTD Pelaksana, Inventaris, Sarpras, Romo; memuat lokasi aset; tombol Cetak (`print`) → status BA menjadi Dicetak |
| SCR-J04 | Unggah BA Final | `disposal_upload` | Menuntaskan penghapusan | Pola dokumen (ST-P5); area unggah scan; nomor BA; tanggal; tombol Simpan (`save`) → status aset menjadi Dihapus; terbit baris penghentian penyusutan |
| SCR-J05 | Penggantian Aset | `asset_replace` | Mengganti aset dengan unit baru | Pilih aset lama; form aset baru (memakai alur SCR-C04); penegas bahwa aset lama menjadi Nonaktif (Diganti) dan tertaut ke aset baru; ringkasan tautan dua nomor; tombol Simpan (`save`) |
| SCR-J06 | Pelepasan Komponen Tipe B | `component_release` | Mengeluarkan komponen rusak permanen | Pilih komponen; catatan; penegas bahwa status komponen menjadi Dihapus dan jumlah per biji berkurang, tanpa Berita Acara; tombol Simpan (`save`); perubahan tercatat di tab Riwayat Status Komponen SCR-C13 |

## Grup K — Penyusutan

| ID | Nama Layar | Grup kunci | Tujuan | Elemen Fungsional |
|---|---|---|---|---|
| SCR-K01 | Ringkasan Penyusutan | `depreciation_summary` | Melihat posisi nilai | Dua kolom berdampingan: Jalur Pembukuan (residu Rp 1) dan Jalur Pajak (residu Rp 0), tidak pernah dijumlahkan; total nilai perolehan, akumulasi penyusutan, nilai buku; jumlah aset tidak disusutkan; **penanda Review Kelompok Pajak per kategori, baca saja**, dengan kategori yang belum ditinjau ditandai _(v2.0 — D-10, U-62)_; filter kategori & tahun buku |
| SCR-K02 | Riwayat Penyusutan Aset | `depreciation_history` | Menelusuri per aset | Tabel hanya-tambah per tahun buku: nilai awal, jumlah penyusutan, nilai akhir, masa manfaat berlaku — dua baris (pembukuan & pajak); baris penyesuaian ditandai khusus; penegas bahwa riwayat tidak pernah ditimpa; baris penghentian bila aset dihapus; **tanpa tombol ubah maupun hapus** (S-04) _(v2.0 — U-30)_ |
| SCR-K03 | Eksekusi Penyusutan Tahunan | `depreciation_run` | Memantau dan, bila perlu, menjalankan perhitungan | Panel penegas: penyusutan tahunan berjalan sebagai **pekerjaan terjadwal** di awal tahun atas tahun buku yang baru berakhir (PRD-08) _(v2.0 — D-9, U-61)_; hasil pelaksanaan terjadwal terakhir; pilih tahun buku yang baru berakhir; pratinjau jumlah aset terdampak; daftar aset yang dikecualikan (nilai perolehan 0/kosong); tombol **Jalankan manual** (`run`) sebagai cadangan — Admin dan Bendahara (H-51); laporan hasil |
| SCR-K04 | Penerapan Ulang Klasifikasi Finansial | `financial_reapply` | Menyalin ulang default kategori ke aset | Pilih satu Sub-kategori (batas maksimal per pelaksanaan); pratinjau aset terdampak; penegas bahwa aset dengan nilai yang sudah diubah manual akan dilewati; **aset tanpa penanda asal nilai ditampilkan terpisah dan tidak diproses** (DD-49, PRD-08) _(v2.0 — U-65)_; penegas bahwa Bendahara akan diberi tahu; tombol Jalankan (`run`); **riwayat pelaksanaan**: pelaku, waktu, sub-kategori, jumlah aset diproses dan dilewati (BR-172) _(v2.0 — U-65)_ |

## Grup L — Master Data

Setiap layar master memuat **panel penegas jangkauan** _(v2.0 — D-11, U-63)_. Pembagiannya mengikuti `docs/architecture/overview.md` § Data Ownership:

| Berlaku bagi seluruh tenant | Hanya tenant aktif |
|---|---|
| SCR-L01/L02/L03 Kategori Induk & Sub-kategori · SCR-L05 Custom Field · SCR-L06 Satuan Hitung · SCR-L07 Status Aset · SCR-L09 Mitra · SCR-L10 Donatur | SCR-L04 Jenis Barang · SCR-L08 Alasan Pemindahan · SCR-L11 Peminjam · SCR-L14 Divisi Pengelola |

SCR-L12, SCR-L13, dan SCR-L15 tidak tercantum dalam keputusan pembagian itu; jangkauannya ditulis di baris masing-masing sejauh dokumen sumber menyatakannya. Angka pemakaian di seluruh layar master hanya dihitung untuk tenant aktif (§0.1).

| ID | Nama Layar | Grup kunci | Tujuan | Elemen Fungsional |
|---|---|---|---|---|
| SCR-L01 | Master Kategori (Pohon 3 Level) | `master_category` | Mengelola kategori | Panel penegas jangkauan; tampilan pohon: Kategori Induk (kode 3 digit) → Sub-kategori → Jenis Barang, **dengan penanda jangkauan per simpul** — Kategori Induk dan Sub-kategori berlaku bagi seluruh tenant, Jenis Barang hanya tenant aktif _(v2.0 — D-11)_; pencarian; tombol Tambah (`add`) pada tiap level; penanda jumlah aset per simpul, **tenant aktif saja** (§0.1); kolom terlihat: Satuan Hitung, Wajib Foto, Default Umur Ekonomis, Default Kelompok Pajak, Penanda Review Kelompok Pajak, Perlu Jadwal Maintenance |
| SCR-L02 | Form Kategori Induk | `master_category_form` | Menambah/mengubah Level 1 | Panel penegas jangkauan (seluruh tenant); kode 3 digit kelipatan sepuluh (BR-162); nama; Satuan Hitung (dropdown tertutup); saklar Wajib Foto; Default Umur Ekonomis; Default Kelompok Pajak; Penanda Review Kelompok Pajak; saklar Perlu Jadwal Maintenance; penegas bahwa kode kategori dipakai pada nomor aset dan tidak boleh diubah setelah terpakai; tombol Simpan (`save`) |
| SCR-L03 | Form Sub-kategori | `master_subcategory_form` | Menambah/mengubah Level 2 | Panel penegas jangkauan (seluruh tenant); induk; nama; seluruh kolom Level 1 kecuali kode, dengan keterangan bahwa kolom kosong mewarisi nilai Kategori Induk; panel pratinjau nilai efektif (rantai: aset > sub-kategori > kategori induk); tombol Simpan (`save`) |
| SCR-L04 | Form Jenis Barang | `master_item_type_form` | Menambah/mengubah Level 3 | Panel penegas jangkauan (tenant aktif); sub-kategori induk; nama; pemeriksaan kemiripan nama untuk mencegah varian penulisan; peringatan lunak bila nama cocok dengan daftar kata kunci barang habis pakai; tombol Simpan (`save`); wewenang Admin & Inventaris. **Isian yang sama dipakai dialog Tambah Jenis Barang di SCR-C04** _(v2.0 — H-34, U-91)_ |
| SCR-L05 | Custom Field per Kategori | `master_custom_field` | Mendefinisikan field dinamis | Panel penegas jangkauan (seluruh tenant); daftar field: nama, tipe data, wajib/opsional, urutan tampil; dapat didefinisikan di Level 1 dan Level 2; penegas bahwa definisi Sub-kategori mengungguli definisi Kategori Induk; pratinjau bentuk form aset; tombol Tambah (`add`) |
| SCR-L06 | Master Satuan Hitung | `master_unit` | Mengelola daftar tertutup satuan | Panel penegas jangkauan (seluruh tenant); tabel: nama satuan, aktif/nonaktif, jumlah pemakaian (tenant aktif saja); tombol Tambah (`add`); penegas bahwa Satuan Hitung dipilih dari daftar ini, tidak diketik bebas |
| SCR-L07 | Master Status Aset | `master_status` | Mengelola status & penanda | Panel penegas jangkauan (seluruh tenant); tabel: nama status, bawaan/tambahan, tiga kolom penanda perilaku (`dihitung_aset_aktif` · `wajib_diaudit` · `mengunci_transaksi`), jumlah aset memakai (**tenant aktif saja**, §0.1); tombol Tambah Status (`add`); status bawaan & status yang sedang dipakai tidak dapat dihapus; panel penjelasan arti tiap penanda; penegas bahwa kondisi transaksi dan draft **bukan** status, dan daftarnya tertutup (PRD-02) _(v2.0 — H-21)_ |
| SCR-L08 | Master Alasan Pemindahan | `master_transfer_reason` | Mengelola daftar alasan | Panel penegas jangkauan (tenant aktif); tabel nama alasan; aktif/nonaktif; tombol Tambah (`add`) |
| SCR-L09 | Master Mitra | `master_partner` | Mengelola vendor & supplier | Panel penegas jangkauan (seluruh tenant) dan pembatasan: hanya dapat dikelola Admin tenant SY (BR-152); tabel: nama perusahaan, peran (Supplier/Vendor/Keduanya), kategori pengerjaan, nomor rekening, kontak PIC, alamat; form dengan autocomplete pada Kategori Pengerjaan; Kategori Pengerjaan wajib hanya bila berperan Vendor; penegas bahwa hanya Mitra berperan Vendor yang memperoleh sesi kerja dan token; tombol Tambah (`add`) |
| SCR-L10 | Master Donatur | `master_donor` | Mengelola donatur | Panel penegas jangkauan (seluruh tenant); **penyaringan tampilan: tenant SY melihat seluruh donatur; Kapel dan Stasi hanya donatur yang pernah menyumbang ke tenant mereka, dengan keterangan bahwa daftarnya disaring** (BR-151) _(v2.0 — U-64)_; tabel: nama (wajib), nomor telepon, alamat; tombol Tambah (`add`); penegas bahwa donasi anonim diperbolehkan dan pengisian donatur pada aset boleh dikosongkan |
| SCR-L11 | Master Peminjam | `master_borrower` | Mengelola peminjam | Panel penegas jangkauan (tenant aktif); tabel: nama, instansi/paroki asal, nomor telepon, alamat — seluruhnya wajib; memuat entri "Internal — Tenant [Kode]" untuk pinjam antar tenant (BR-155) _(v2.0 — H-31)_; tombol Tambah (`add`) |
| SCR-L12 | Referensi Kelompok Pajak | `master_tax_group` | Melihat acuan masa manfaat pajak | Tabel kelompok pajak dan masa manfaatnya; **penanda Review Kelompok Pajak tampil baca saja** bagi selain Admin, dengan kategori yang belum ditinjau ditandai; yang menyalakan penanda tetap Admin _(v2.0 — D-10, U-62)_; baca saja bagi selain Admin |
| SCR-L13 | Master Kata Kunci Barang Habis Pakai | `master_consumable_keyword` | Menyiapkan peringatan lunak | Tabel kata kunci; aktif/nonaktif; tombol Tambah (`add`); penegas bahwa sistem memberi peringatan, bukan larangan |
| SCR-L14 | Master Divisi Pengelola | `master_division` | Mengelola divisi per tenant | Panel penegas jangkauan (tenant aktif); tabel nama divisi; aktif/nonaktif; tombol Tambah (`add`); keterangan bahwa tenant JP hanya memiliki dua divisi (Liturgi dan Admin) |
| SCR-L15 | Master Lokasi Utama | `master_location` | Mengelola pengelompokan lokasi | Tabel **tenant aktif saja**: kode 2 digit, nama (sejalan dengan SCR-E01, keputusan H-27); penegas bahwa kode bersifat global lintas tenant dan memakai kelipatan sepuluh (BR-162), sehingga kode yang sudah dipakai tenant lain ditolak saat disimpan; tombol Tambah (`add`) |

## Grup M — Pengguna & Akses

Seluruh grup ini memakai pengecualian tertulis atas K-01 (§0.1) _(v2.0 — H-46, U-75)_. Tabel bersama hanya ditulis Admin; pelaku, tenant asal, dan waktu tampil di riwayat (PRD-10 § Batasan) _(v2.0 — U-76)_.

| ID | Nama Layar | Grup kunci | Tujuan | Elemen Fungsional |
|---|---|---|---|---|
| SCR-M01 | Daftar Pengguna | `users` | Menelusuri akun | Tabel **seluruh akun**: nama, email, aktif/nonaktif; ringkasan role **hanya di tenant tempat Admin itu sendiri memegang role Admin**; filter aktif; pencarian; tombol Tambah Pengguna (`create`) → SCR-M02; tidak ada tombol Hapus; **klik baris → SCR-M05** _(v2.0 — H-43, U-72)_ |
| SCR-M02 | Form Pengguna | `user_form` | Membuat/mengubah akun | Field nama, email (unik di seluruh sistem), saklar aktif; penegas bahwa akun baru belum memiliki akses ke tenant mana pun sampai diberi role; penegas bahwa perubahan nama dan email dicatat riwayatnya (PRD-10) _(v2.0 — H-16)_; tombol Simpan (`save`) |
| SCR-M03 | Pemberian Role per Tenant | `user_role_grant` | Memberi akses | Tabel baris pemberian: pengguna–tenant–role; tombol Tambah Baris (`add_row`); **pilihan tenant terbatas pada tenant tempat Admin itu memegang role Admin**, tanpa memindah tenant aktif; pilihan role terbatas pada tujuh role sistem; penegas satu baris untuk satu pasangan pengguna–tenant, tanpa pewarisan antar tenant; galat "pengguna sudah punya role di tenant ini" disertai arahan ke tindakan Ganti Role di SCR-M05 _(v2.0 — H-45, U-74)_; tombol Simpan (`save`) |
| SCR-M04 | Pencabutan Akses | `user_access_revoke` | Mencabut role / menonaktifkan akun | Tombol Cabut Role (`revoke`) per baris, hanya pada tenant tempat Admin memegang role Admin, dengan konfirmasi bahwa akses ke tenant lain tidak terpengaruh; tombol Nonaktifkan Akun (`deactivate`) dengan konfirmasi bahwa seluruh akses hilang dan akun tidak dihapus agar jejak riwayat tetap terbaca; tombol Aktifkan Kembali (`reactivate`) bagi akun nonaktif _(v2.0 — H-44)_. Nonaktifkan dan Aktifkan Kembali tampil nonaktif beserta alasannya bila Admin tidak memegang role Admin di seluruh tenant pengguna itu (PRD-10 § Jangkauan Admin) |
| SCR-M05 | Detail Pengguna | `user_detail` | Melihat identitas dan riwayat akses satu akun | Dibuka dengan klik baris di SCR-M01 _(v2.0 — H-43, U-72)_. Identitas; daftar role per tenant (tenant tempat Admin memegang role Admin); **tombol Ganti Role (`change_role`) per baris membuka dialog**: role saat ini, pilihan role baru, penegas satu pengguna memegang satu role per tenant (ADR-0002) _(v2.0 — H-45; keputusan pemilik proyek 17 September 2026)_; **riwayat hak akses hanya-tambah** dengan label peristiwa: diberikan · dicabut · diaktifkan kembali · diganti — pelaku dan waktu tiap peristiwa _(v2.0 — H-44, U-71, U-73)_; **riwayat perubahan nama dan email**: nilai lama, nilai baru, pelaku, waktu (PRD-10 § Identitas Akun Sendiri) _(v2.0 — H-16)_; kedua riwayat tanpa tombol ubah maupun hapus (S-04) |

## Grup N — Laporan, Dokumen & Notifikasi

| ID | Nama Layar | Grup kunci | Tujuan | Elemen Fungsional |
|---|---|---|---|---|
| SCR-N01 | Pusat Laporan & Dokumen | `reports` | Titik masuk seluruh keluaran | Daftar **12 keluaran** FR-19 (PRD-11) dalam kartu, masing-masing dengan format _(v2.0 — U-79)_. **Kartu laporan** (.pdf / .xlsx): tombol Buat (`build`) → SCR-N02. **Kartu dokumen cetak dan unduhan** _(v2.0 — H-48, U-81)_: tombol Buka daftar (`open_list`) menuju layar modulnya — Purchase Order dan Draft Konfirmasi Pemeliharaan → SCR-G03; BA Penghapusan → SCR-J02; BA Rekap Audit → SCR-I01; BA Hibah Antar Tenant → SCR-F11; QR Code Ruangan → SCR-E02. Seluruh keluaran ter-scope pada tenant aktif |
| SCR-N02 | Penyusun Laporan | `report_builder` | Mengatur parameter sebelum membuat | Filter **disesuaikan per jenis laporan** _(v2.0 — H-48, U-81)_: pilihan periode; kategori/ruangan/divisi/jenis pekerjaan sesuai laporannya; Detail Pengeluaran tanpa filter tenant — hanya tenant aktif (PRD-11) _(v2.0 — H-47, U-80)_; kolom tambahan diperoleh lewat unduhan Excel; pratinjau jumlah baris; tombol Unduh (`download`) |
| SCR-N03 | Pusat Notifikasi | `notifications` | Membaca pemberitahuan | Dibuka dari lonceng bilah atas, dan dari slot keempat menu bawah ponsel bagi Bendahara, Sekretariat, Romo _(v2.0 — H-11, H-12)_. Daftar notifikasi berkelompok: tenggat Item Anak Tipe A, peminjaman lewat tenggat, draft menggantung >1 bulan, penerapan ulang klasifikasi finansial. Kelompok "usulan status vendor menunggu" **dicabut**, dan pengingat aset terlewat jadwal cukup di dashboard (PRD-07) _(v2.0 — H-41, U-82)_; penanda sudah/belum dibaca; tautan ke objek terkait |
| SCR-N04 | Pengaturan Notifikasi | `notification_settings` | Mengatur penerima notifikasi tenant aktif | Anak menu Master Data, khusus Admin _(v2.0 — H-12, U-84)_. **Susunan penerima per jenis notifikasi: utama, tembusan, dan pengingat — berlaku per tenant aktif** (BR-158, DD-43; `notification_settings` bertenant) _(v2.0 — H-49, U-83)_; pengaturan CC email untuk Item Anak Tipe A; kolom konfigurasi penyedia disediakan kosong dan sistem tetap berjalan dengan Email (NFR-10) — konfigurasi penyedia terpusat, bentuk penyimpanannya diputuskan Fase 10; tombol Simpan (`save`) |

---

# 6. User Flow Utama

_Ditulis pada tahap 3 sesi 8._

---

# 7. Role → Screen Access Mapping

_Ditulis pada tahap 3 sesi 8._

---

# 8. Responsive Priority per Screen

_Ditulis pada tahap 3 sesi 8._

---

# 9. State Penting Setiap Screen

_Ditulis pada tahap 3 sesi 8._

---

# 10. Requirement Traceability

_Ditulis pada tahap 3 sesi 8._

---

# 11. Catatan Penyerahan ke Figma

_Ditulis pada tahap 4 sesi 8._
