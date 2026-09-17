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

_Ditulis pada tahap 2 sesi 8._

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
