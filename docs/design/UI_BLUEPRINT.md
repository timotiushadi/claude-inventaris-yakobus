# UI/UX Blueprint — Sistem Inventaris Aset Paroki St. Yakobus

Struktur antarmuka sebelum desain visual. Paroki St. Yakobus (SY) · Kapel John Paul II (JP) · Stasi Agustinus (AG).

## Blok kepala

| Hal | Isi |
|---|---|
| Versi | **2.0** |
| Tanggal | 21 September 2026 — sesi 8 audit UI Blueprint (issue #35), ditulis 17–21 September 2026 |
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
| 2.0 | 21 September 2026 | Ditulis ulang utuh dari hasil audit sepuluh sesi: 95 temuan, keputusan pemilik proyek D-, E-, F-, G-, dan H-1 s/d H-51, serta PRD yang diperbaiki 16 September 2026. Sasaran penyerahan pindah ke Figma |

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
| K-07 | Vendor bukan role sistem. Antarmuka vendor terpisah total dari aplikasi utama, akses lewat token per sesi kerja _(diselaraskan 6 Nov 2026, checkpoint 6.7-dok, menyelaraskan C39 yang sudah Closed 24 Okt 2026; semula "token per PO/sesi kerja"; mekanisme: [ADR-0013](../adr/0013-akses-vendor.md))_ | FR-14, FR-21 Batasan, NFR-05 |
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

Portal Vendor ditulis dalam bahasa Indonesia, dan labelnya di §5 Grup H ditulis sebagai kunci teks seperti layar lain. **Sumber teksnya belum diputuskan**: ADR-0010 mengatur teks yang dilihat pengguna sistem, sedangkan vendor bukan pengguna sistem, dan halaman Portal Vendor tidak punya sesi pengguna yang membawa grup teks bersama. Catatan terbuka, keputusan pemilik proyek 17 September 2026 (temuan U-13); ~~dijawab sebelum Fase 7 membangun Portal Vendor~~ _(diubah 24 Okt 2026 oleh keputusan pemilik, menutup C40: Portal Vendor dibangun di **Fase 6**, ROADMAP §11 dan §20D; sumber teks diputuskan **opsi A**, G-201: tetap `lang/id/` lewat prop portal sendiri, ADR-0010 diperluas lewat catatan di ADR-0013)_. _(**Diwujudkan 6 November 2026, checkpoint 6.7-dok:** [ADR-0013](../adr/0013-akses-vendor.md) butir 13 Accepted. Teks Portal Vendor di `lang/id/portal.php`, dikirim HANYA ke halaman portal sebagai prop `translations` (grup `portal`) oleh middleware Inertia portal yang terpisah; grup `ui` tidak dikirim ke portal dan grup `portal` tidak dikirim ke aplikasi. Portal juga tanpa prop `auth`, `shell`, `help`, dan `active_tenant`, serta tanpa tombol Bantuan (ADR-0014). Kunci grup H di §5 tetap ditulis sebagai kunci teks seperti layar lain.)_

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
| X-01 Vendor | Pihak ketiga, tidak punya akun dan tidak punya role | Tautan + token yang diterbitkan Inventaris saat membuka sesi kerja. Token berakhir bersama sesi; ~~sesi tanpa aktivitas 60 hari berturut-turut ditutup otomatis~~ _(digantikan)_ sesi ditutup otomatis **60 hari setelah hari pertama pengerjaan** (batas aman 60 hari sejak dibuka bila belum ada pengerjaan; aktivitas tidak memulai ulang hitungan) _(v2.0 — H-36; diubah 24 Okt 2026 oleh keputusan pemilik, G-199)_ | Hanya satu PO dan hanya aset yang terdaftar di PO tersebut | FR-14, BR-153 (PRD-07), NFR-05, FR-21 Batasan |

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
     ├── 7.1 Rekomendasi Rutin                SCR-G01   (diwujudkan 27 Okt 2026, 6.4b: menu "Rekomendasi Rutin" di grup Pemeliharaan, rute `maintenance.recommendations.index`)
     ├── 7.2 Pemeliharaan Tanpa Vendor        SCR-G02   (amandemen 27 Okt 2026, 6.4b, K-6 a: diwujudkan HANYA sebagai dialog dari tab SCR-C03 (6.3b); menu 7.2 dan layar berdiri sendiri TIDAK dibangun; SCR-G01 menaut ke tab Riwayat Pemeliharaan Detail Aset)
     ├── 7.3 Purchase Order                   SCR-G03
     ├── 7.4 Sesi Kerja Vendor                SCR-G09
     ├── 7.5 Usulan Status Vendor             SCR-G10   ← diwujudkan 6.10b: daftar baca-saja usulan menunggu lintas PO (tab di Detail PO tetap tempat Setujui/Tolak)
     └── 7.6 Daftar Tindak Lanjut             SCR-G11   ← sumber: usulan vendor   (diwujudkan 6.10b, rute follow-ups.index)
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
     ├── Jenis Pekerjaan (master)             SCR-L16
     └── Pengaturan Notifikasi                SCR-N04   ← Admin saja
13. PENGGUNA & AKSES                          SCR-M01   ← Admin
     └── Detail Pengguna                      SCR-M05   ← dibuka dengan klik baris

═══ DI LUAR APLIKASI UTAMA ═══
[PORTAL VENDOR]  SCR-H01 s/d SCR-H07  ← akses token per sesi kerja, tanpa akun, tanpa navigasi aplikasi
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
| Master Data: anak menu di desktop, halaman pintu masuk sebagai tujuan grup _(baru 24 Sep 2026)_ | Menu samping desktop memuat anak menu Master Data yang bisa dibuka dan dilipat; klik tulisan grup membuka **halaman pintu masuk Master Data** (kartu per layar master beserta penanda jangkauannya, tanpa nomor SCR). **[Diamandemen 19 Oktober 2026, lihat akhir baris]** ~~Drawer ponsel tetap datar dan menuju halaman pintu masuk.~~ Anak menu dan kartu hanya tampil untuk layar yang sudah dibangun dan boleh dilihat; tanpa satu pun, grup tidak dirender. Mitra, Donatur, dan Peminjam jadi tiga simpul karena kapabilitas lihatnya berbeda | Keputusan pemilik proyek 24 September 2026, checkpoint 3.1 (`docs/ROADMAP.md` §20A); Figma halaman 2 "Kerangka Desktop — anak menu (Master Data terbuka)" dan halaman 3 "Master Data · Halaman Pintu Masuk". **Amandemen 19 Oktober 2026 (keputusan pemilik, issue #192, menggantikan butir 24 September "drawer ponsel tetap datar"):** drawer ponsel bercabang seperti menu desktop (`MenuTree`, bersama dengan menu samping) untuk semua grup beranak (Aset, Pemindahan, Master Data): tulisan induk membuka halaman induk, panah 44px membuka/menutup anak, induk yang sedang aktif terbuka otomatis; drawer menutup setelah tulisan induk atau anak diketuk, TIDAK menutup saat panah diketuk. Figma belum diselaraskan. |
| Pinjam antar tenant tidak punya simpul sendiri _(v2.0)_ | Dicatat dengan Catat Peminjaman biasa, peminjam "Internal — Tenant [Kode]" | H-31, BR-155, U-43 |

---

# 4. Global Navigation

## 4.1 Struktur Shell — Desktop

| Zona | Isi | Perilaku |
|---|---|---|
| Bilah atas kiri | Logo sistem + nama sistem (`ui.shell.app_name`) | Tautan ke Dashboard |
| Bilah atas tengah | Indikator Tenant Aktif — kode + nama tenant + pembeda per tenant. Bentuk dan pembedanya dipegang `FOUNDATION.md` (§1 warna tenant, §5 kelas indikator) _(v2.0 — H-8)_ | Wajib di setiap layar aplikasi; pengecualian §0.2 _(v2.0 — H-17)_. Diklik → Tenant Switcher (SCR-A03). Bila pengguna hanya punya satu tenant, indikator tetap tampil tetapi tidak dapat diklik |
| Bilah atas kanan | Pencarian global (nomor aset / nama barang) · Lonceng notifikasi + jumlah · **Tombol Bantuan** · Menu profil | Pencarian hanya menjangkau tenant aktif. Lonceng → SCR-N03. Menu profil → SCR-A04, SCR-A05, Keluar (`ui.shell.profile_menu.*`) _(v2.0 — H-12)_. **Tombol Bantuan _(ADR-0014, 5 Nov 2026)_**: ikon + teks "Bantuan" tepat sebelum Menu profil; memulai tur pengenalan layar ini (satu tur = tombol langsung, lebih dari satu = menu pilihan). **Tidak dirender sama sekali di layar tanpa tur untuk pengguna itu**; tanpa pemicu otomatis. Indikator Tenant Aktif (K-03) tidak berubah |
| Menu samping kiri | Tiga belas grup §3 | Hanya grup yang dirender bagi role (K-04, N-01) dan yang layarnya sudah dibangun (N-06) |
| Area konten | Breadcrumb → Judul layar → Aksi utama kanan atas → Isi | — |
| Bar bawah kontekstual | Muncul hanya saat mode multi-pilih (pemindahan massal, cetak stiker massal, pilih aset untuk PO) | Menampilkan jumlah terpilih + aksi |

## 4.2 Struktur Shell — Mobile

| Zona | Isi |
|---|---|
| Header | Tombol menu · Chip Tenant Aktif (pengecualian §0.2) · Ikon pencarian _(v2.0 — H-13, U-07)_ · Lonceng notifikasi · **Ikon Bantuan** di kanan _(ADR-0014, 5 Nov 2026)_ (target sentuh 44 x 44; sama dengan desktop: tidak dirender di layar tanpa tur). Chip Tenant Aktif (K-03) tetap permanen |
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

**Selisih yang diketahui (diperbaiki 3 November 2026, 6.5b).** Catatan lama di sini menyatakan `FOUNDATION.md` §4 masih mendaftar isi Kanal 2 versi lama; itu sudah usang: `FOUNDATION.md` §4 diperbarui 22 September 2026 (sesi 9 Figma) dan kini memuat Dalam PO Aktif, Sedang Dipinjamkan (varian: Terlambat Dikembalikan), Hasil Impor, dan Dalam Proses Hibah Antar Tenant (varian: Tertahan) (`FOUNDATION.md` ±baris 176). Bila keduanya berbeda di masa depan, **isi** mengikuti PRD-02 dan `FOUNDATION.md` dipakai untuk **bentuk**. Chip "Dalam PO Aktif" diwujudkan di 6.5b (ikon `Wrench`, tanpa varian).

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

Total **121 layar**: 114 layar dalam tiga belas grup layar aplikasi utama (A, B, C, D, E, F, G, I, J, K, L, M, N) ditambah 7 layar Portal Vendor (Grup H) di luar aplikasi utama. Grup layar berbeda dari grup menu samping §3. Rinciannya dihitung dari tabel di bawah: A 10 · B 2 · C 16 · D 2 · E 7 · F 11 · G 15 · H 7 · I 16 · J 6 · K 4 · L 16 · M 5 · N 4.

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
| +1 | SCR-L16 Master Jenis Pekerjaan _(26 Oktober 2026, checkpoint 6.2b)_ | C43, ROADMAP G-215, G-229 |
| **114 + 9 − 2 = 121** | | |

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
| SCR-C01 | Daftar Aset | `asset_list` | Menelusuri aset final | Kolom: nomor aset, foto kecil, Jenis Barang, kategori, ruangan, divisi, status (Kanal 1), kondisi transaksi (Kanal 2, daftar tertutup §4.4), nilai buku; filter: kategori 3 level, ruangan, divisi, status, sumber perolehan, rentang tahun, penanda Benda Sendiri/Wadah-Set, kondisi transaksi; pencarian nomor & nama; urutan kolom; pilih-banyak dengan bar aksi bawah: Pindahkan Massal (`move_bulk`) → SCR-F03, Cetak Stiker (`print_sticker`) → SCR-C10; tombol Catat Aset Baru (`create`); tombol Ekspor (`export`); pagination _(Diwujudkan 10 Oktober 2026, checkpoint 5.3, G-129, G-130: Pindahkan Massal (`move_bulk`) dirender di bar aksi massal (`bg-surface`) hanya bagi pemegang `asset.move` (`can.move_bulk`); tidak ada di DOM bagi role lain (S-01). Pilih-banyak tetap per halaman; klik menambahkan pilihan ke keranjang (lintas halaman, batas 100; kelebihan diberitahukan lewat toast) lalu membuka SCR-F03 dengan seluruh isi keranjang. Role pemegang `asset.move` tanpa `asset.manage` melihat kotak centang dan hanya tombol Pindahkan Massal.)_ _(Diwujudkan 11 Oktober 2026, checkpoint 5.4b, G-145 -- default arsitek, belum dikonfirmasi pemilik: filter Kondisi transaksi mendapat opsi "Sedang Dipinjamkan — Terlambat" (`condition=on_loan_overdue`, dibaca dari peminjaman terbuka, bukan dari penanda); chip Sedang Dipinjamkan pada baris yang terlambat memakai VARIAN terlambat (FOUNDATION §5, garis `accent-700`, ikon `ClockAlert`, teks pembaca layar "terlambat dikembalikan"; field baris `loan_overdue`).)_ **Diwujudkan 5.6 PR-1:** chip kondisi Dalam Proses Hibah Antar Tenant (varian Tertahan) dan opsi filter kondisi `grant_in_process`. _(Amandemen 3 November 2026, 6.5b, issue #238: kondisi transaksi "Dalam PO Aktif" tampil sebagai chip Kanal 2 (ikon `Wrench`, tanpa varian; kompak di daftar dan kartu) dan menjadi nilai filter "kondisi transaksi" (`condition=in_active_purchase_order`); dibaca lewat kontrak `AssetTransactionConditions`, bukan kolom penanda langsung.)_ |
| SCR-C02 | Daftar Draft Aset | `asset_drafts` | Menampung pencatatan yang belum difinalkan | Pita draft tingkat halaman (Kanal 3); kolom: nama sementara, kategori, dibuat oleh, tanggal dibuat, umur draft; penanda "menggantung >1 bulan"; aksi per baris: Lanjutkan Isi (`continue`) · Finalkan (`finalize`) · Buang (`discard`); panel penegas: draft tidak dihitung pada statistik dan tidak masuk audit |
| SCR-C03 | Detail Aset | `asset_detail` | Pusat informasi satu aset | Header: nomor aset, Jenis Barang, foto utama, penanda status (Kanal 1), penanda kondisi transaksi (Kanal 2); tombol aksi sesuai wewenang: Edit (`edit`) · Pindahkan (`move`) · Pinjamkan (`lend`) · Ubah Status (`change_status`) · Ganti (`replace`) · Hapus (`dispose`) · Cetak Stiker (`print_sticker`). Tombol yang terhalang penanda `mengunci_transaksi` atau PO aktif tampil nonaktif beserta alasannya; **Hapus tidak pernah terhalang penanda `mengunci_transaksi`** (BR-165) _(v2.0 — U-44)_. Tab: Ringkasan & Custom Field · Item Anak Tipe A · Item Anak Tipe B · Jadwal Pemeliharaan · Riwayat Status · Riwayat Pemindahan · Riwayat Pemeliharaan · Riwayat Penyusutan · Foto & Dokumen. Panel nilai: nilai perolehan, biaya lain-lain, nilai buku pembukuan, nilai buku pajak, umur ekonomis, kelompok pajak  _(Tab Item Anak Tipe A diwujudkan di 4.5a; lihat SCR-C12. Tab Item Anak Tipe B diwujudkan di 4.5b; lihat SCR-C13.)_ _(Tab Jadwal Pemeliharaan diwujudkan 26 Oktober 2026, checkpoint 6.2b; lihat SCR-C15.)_ _(Tab Riwayat Pemeliharaan diwujudkan 26 Oktober 2026, checkpoint 6.3b, ROADMAP G-249 sampai G-251: terlihat SEMUA pemegang `asset.view` (bukan `maintenance.view`); biaya dan nama pencatat ikut untuk semua pemegang `asset.view` (keputusan pemilik a = B, bunyi G-211); daftar hanya-tambah tanpa tombol ubah/hapus (S-04), foto sebelum/sesudah dapat diperbesar, tombol Catat Pemeliharaan (`can.record_maintenance`) membuka dialog SCR-G02, nonaktif beralasan bila aset terkunci atau tanpa Jenis Pekerjaan aktif. Prop Detail Aset: `maintenance_records`, `maintenance_record_locked_reason`, `maintenance_record_options`, `maintenance_record_schedule`, `can.record_maintenance`.)_ _(Tab Riwayat Pemindahan diwujudkan 9 Oktober 2026, checkpoint 5.1b, G-115, G-116: linimasa hanya-tambah berisi SEMUA baris, hanya bagi pemegang `movement.view`; tombol Pindahkan (`can.move`) membuka dialog SCR-F02. Prop Detail Aset: `transfers`, `move_blocked_reason`, `transfer_options`, `asset.location_id`, `can.move`.)_ _(Diwujudkan 11 Oktober 2026, checkpoint 5.4b, G-141, G-143, G-144, G-145 -- semula default arsitek, DISETUJUI pemilik 12 Oktober 2026 (ROADMAP G-141 sampai G-151): tombol Pinjamkan (`lend`) membuka dialog SCR-F04; bila ada peminjaman berjalan, panel ringkas (Peminjam dan instansi, tanggal pinjam, rencana kembali, sisa/terlambat) menggantikan tombol Pinjamkan dan memuat Catat Pengembalian (dibaca dari `current_loan`, bukan `is_on_loan`). Keadaan macet: Pinjamkan nonaktif dengan alasan "sudah tercatat sedang dipinjam", tanpa Kembalikan. Chip varian terlambat di header. "Riwayat Peminjaman" adalah BAGIAN di tab Riwayat Pemindahan (bukan tab baru), semua peminjaman aset, hanya bagi `movement.view`. Prop tambahan: `current_loan`, `lend_blocked_reason`, `loan_options`, `loans`, `can.lend`, `can.return_loan`.)_ **Diwujudkan 5.6 PR-1:** tombol Hibahkan (`can.grant`, tautan ke SCR-F08), panel hibah berjalan (status, tenant tujuan, tautan BA hanya bagi pemegang kapabilitas), dan chip kondisi Dalam Proses Hibah Antar Tenant (varian Tertahan). **Diwujudkan 5.6 PR-2 (13 Okt 2026; G-182):** aset hasil hibah menampilkan "Nomor aset asal (hibah)" di bagian perolehan; opsi filter Sumber perolehan di Daftar Aset memuat Hibah antar tenant. _(Amandemen 20 Oktober 2026, issue #192, keputusan pemilik setelah uji di ponsel; tafsir S-01/ST-P4 (default arsitek, belum dikonfirmasi pemilik): butir nonaktif di dalam menu menampilkan alasannya terlihat saat menu dibuka, bukan hanya di tooltip. **Tata letak ponsel** (di bawah `lg`, sama dengan pergantian shell): chip kondisi (Kanal 2, berlabel penuh) pindah ke baris sendiri tepat di bawah tautan "Kembali ke Daftar Aset" dan di atas baris foto; **revisi pemilik 20 Oktober 2026 atas susunan header ponsel:** kolom identitas di sebelah kanan foto berupa grid dua kolom (kolom kiri `minmax(0,1fr)`, kolom kanan `auto`) dengan tiga baris: (1) nomor aset di kiri (boleh membungkus ke baris sendiri, tidak pernah terpotong atau tertimpa) dan tombol Pindahkan terlihat di kanan baris yang sama; (2) nama aset selebar kolom (boleh membungkus); (3) badge status (Kanal 1) di kiri dan tombol menu **Aksi** di kanan. Dropdown "Ubah Status" DIHAPUS dari header ponsel; **Ubah Status menjadi butir PERTAMA menu Aksi** (lihat SCR-C16). Menu **Aksi** memuat Ubah Status, Pinjamkan, Hibahkan, Edit, dan Cetak Stiker (tanpa butir bila tidak berwenang atau tidak berlaku; tanpa satu pun butir tombol Aksi tidak dirender); Kembalikan TETAP di panel peminjaman berjalan (G-143 tidak berubah, sehingga bila `current_loan` ada Pinjamkan tidak ada di menu); panel peminjaman berjalan dan panel hibah tetap terlihat tanpa membuka menu. **Desktop tetap tombol lebar** (Ubah Status, Pindahkan, Pinjamkan/panel, Hibahkan, Edit, Cetak Stiker; tanpa menu Aksi; susunan desktop tidak berubah oleh revisi 20 Oktober 2026) _(**susunan desktop DIGANTIKAN 22 Oktober 2026 oleh amandemen #196 di akhir sel ini**; tetap tanpa menu Aksi)_, tetapi **susunan baris header berlaku di semua lebar** _(**digantikan untuk desktop oleh amandemen #196**)_ (chip di atas foto, badge status + Ubah Status sebaris, tombol aksi satu baris, panel peminjaman/hibah di baris sendiri, nomor aset tidak terpotong); pemilik menilai header desktop saat uji asap. Perubahan lebar melintasi `lg` saat dialog terbuka menutup dialog itu (data server aman). Satu cabang saja yang dirender (`useIsMobileShell`), bukan dua set disembunyikan CSS. Badge status tetap bukan tombol (K-06).)_ _(Amandemen 21 Oktober 2026, issue #192, G-191, keputusan pemilik: **header ponsel** -- nomor aset kini `truncate` (elipsis; teks penuh di DOM dan `title`) menggantikan `break-all`; grid `minmax(0,1fr)_auto`, urutan DOM nomor, Pindahkan, alasan terhalang (selebar grid), nama, badge, Aksi; Pindahkan, pemicu Aksi, dan badge header satu ukuran 44px (`headerControlClass`, amandemen FOUNDATION §5). **Tablet** (`md`, >=768px, tetap di dalam cabang ponsel): kolom ketiga, Aksi pindah ke baris 1 di sebelah Pindahkan, baris terakhir tinggal badge. ~~Desktop dan~~ isi/urutan menu Aksi di ponsel tidak berubah _(klausa "Desktop ... tidak berubah" digantikan oleh amandemen #196 di bawah)_. Isian tanggal di dialog Pinjamkan, Kembalikan, dan Item Anak memakai `DateField` dd/mm/yyyy.)_ _(**Amandemen 22 Oktober 2026, PR #197 / issue #196, G-191 butir 6, revisi pemilik 21 Oktober 2026 (header sudah dinyatakan rapi oleh pemilik 21 Oktober 2026): header cabang DESKTOP (>=1024px)**: aksi SEJAJAR dengan nomor aset dalam satu kluster rata kanan, semua aksi satu tinggi; badge status di bawah nama; alasan terhalang rata kanan di bawah kluster. MENGGANTIKAN kalimat "Desktop tetap tombol lebar ... susunan desktop tidak berubah" dan "Desktop dan isi/urutan menu Aksi tidak berubah" di atas. Tetap berlaku: tanpa menu Aksi di desktop, isi/urutan menu Aksi di ponsel, Kembalikan di panel peminjaman (G-143), dan susunan ponsel/tablet kecil (<1024px).)_ _(Amandemen 25 November 2026, 6.11d, G-348, Q-G5 = A, Q-H4 = A, Q-H4b = A: tab Riwayat Pemeliharaan memuat JUGA baris pekerjaan vendor yang sudah selesai (`maintenance_history`: gabungan catatan internal dan vendor, satu urutan dari server menurut tanggal pekerjaan menurun, tanggal WIB). Baris vendor berlabel "Vendor · {nomor PO}" (tautan ke SCR-G06 hanya bagi pemegang `maintenance.view`; selain itu label "Vendor" polos), memuat biaya (= total harga baris PO, ikut ke semua pemegang `asset.view`), catatan pengerjaan, penanda "Tidak dapat diperbaiki", dan waktu selesai; TANPA foto, tanpa catatan URGENT, dan tanpa tombol. Baris dari PO Dibatalkan tampil TANPA biaya dengan label "PO dibatalkan". Sumber: `vendor_work_items` (baca-saja); tabel `asset_maintenances` tidak ditulis.)_ _(Amandemen 3 November 2026, 6.5b: chip "Dalam PO Aktif" di header untuk semua pemegang `asset.view`; panel penegas netral "Aset ini sedang dalam PO {nomor}" dengan tautan ke SCR-G06 HANYA bagi pemegang `maintenance.view` (Q8); tombol Hibahkan nonaktif beralasan untuk semua alasan `InterTenantGrantor::blockingReason()` termasuk PO aktif (Q6; menutup celah sejak 5.6a); alasan nonaktif Pindahkan, Pinjamkan, Ubah Status, dan Catat Pemeliharaan sudah ada sejak 6.5a.)_ |
| SCR-C04 | Catat Aset — Input Tunggal | `asset_create` | Mencatat satu aset | Wizard 5 langkah: (1) Unggah invoice — opsional, gambar/PDF, → SCR-C07; (2) Data barang — dropdown Kategori → Sub-kategori → Jenis Barang bertingkat, dengan tombol Tambah Jenis Barang (`add_item_type`) yang membuka dialog berisi isian SCR-L04, hanya bagi pemegang wewenang tambah master Jenis Barang _(v2.0 — H-34, U-91)_; merek; nomor seri (boleh kosong); **tanggal perolehan: tanggal, bulan, dan tahun wajib lengkap**, disimpan tiga kolom terpisah, dengan validasi rentang 1 Januari 1950 s/d hari ini (BR-14, BR-119, PRD-03) _(v2.0 — H-24, U-28)_; ruangan; divisi; penanda Benda Sendiri/Wadah-Set; custom field yang muncul otomatis mengikuti kategori; (3) Nilai — harga barang, biaya lain-lain, total terhitung otomatis, sumber perolehan (Pembelian → nomor nota + tanggal + Mitra peran Supplier; Donasi → Donatur, boleh kosong), umur ekonomis & kelompok pajak terisi otomatis dan dapat diubah; (4) Foto — mengikuti saklar Wajib Foto kategori; (5) Tinjau. Tombol Simpan sebagai Draft (`save_draft`) di setiap langkah; tombol Finalkan (`finalize`) hanya di langkah akhir → SCR-C09. **Bila dibuka dari SCR-F13 Terima Hibah:** data hibah terisi — nomor aset lama tertaut, sumber perolehan Hibah Antar Tenant, uraian barang dari tenant asal; petugas melengkapi lokasi, divisi, dan field lain seperti input biasa (PRD-05 § Terima Hibah di Tenant Tujuan) _(v2.0 — H-33)_ **Diwujudkan 5.6 PR-2 (13 Okt 2026; default arsitek, G-182):** untuk draft penerima hibah wizard menampilkan blok baca-saja "Data hibah" (nomor perpindahan, tenant asal, nomor aset asal, uraian asal) dan pratinjau nilai dari server berlabel kebijakan yang berlaku; isian tanggal perolehan, harga, biaya, umur, pajak, sumber, nota, Mitra/Donatur, dan Input Massal disembunyikan dan TIDAK dikirim; Jenis Barang, Ruangan, Divisi, foto, dan Custom Field diisi petugas tujuan seperti biasa. |
| SCR-C05 | Catat Aset — Input Massal | `asset_create_bulk` | Mencatat beberapa unit sejenis sekaligus | Sama seperti SCR-C04 pada data induk, ditambah: field jumlah unit, **maksimal 100 unit per penyimpanan**, dengan galat pemblokir bila melebihi (BR-157) _(v2.0 — U-29)_; tabel rincian per unit (nomor seri & ruangan boleh berbeda per unit); satu foto dapat dipakai seluruh unit; panel pratinjau pembagian biaya lain-lain per unit dengan penegasan sisa pembulatan dibebankan pada unit pertama; ringkasan jumlah nomor aset yang akan terbit |
| SCR-C06 | Impor Excel | `asset_import` | Menambah data massal / migrasi (Admin saja) | Wizard 4 langkah: (1) Unduh templat (`download_template`) + unggah berkas; (2) Pemetaan kolom; (3) Hasil validasi — jumlah baris lolos vs gagal, tabel baris gagal beserta alasan per baris, tombol Unduh Baris Gagal (`download_failed`); (4) Konfirmasi impor (`import`) — baris lolos masuk, baris gagal ditolak dan tidak dipaksa masuk (NFR-15) _(v2.0 — U-87)_. Panel penegas: pelonggaran hanya dua — kewajiban foto, dan kelengkapan tanggal perolehan (tahun saja diperbolehkan) _(v2.0 — H-24; PRD-03, PRD-13)_. Aset hasil impor tanpa foto menyandang kondisi "Hasil Impor — Foto Belum Lengkap" (Kanal 2, BR-126) |
| SCR-C07 | Unggah Invoice & Hasil OCR | `invoice_ocr` | Membaca nama, deskripsi, nominal dari invoice | Area unggah berkas; pratinjau invoice berdampingan; hasil baca OCR dalam field yang dapat diedit; penegas bahwa hasil OCR wajib dikonfirmasi sebelum disimpan; keadaan gagal baca → form kosong siap isi manual, bukan halaman galat. Pembacaan memakai Gemini API tier gratis ([ADR-0011](../adr/0011-pembacaan-invoice-gemini.md), NFR-09 _(diubah 25 Sep 2026)_). **Sebelum berkas diunggah**, layar menampilkan pemberitahuan bahwa isi invoice dikirim ke Google untuk dibaca otomatis dan, di tier gratis, dapat dipakai Google untuk memperbaiki produknya. Layanan tak terjangkau atau kuota habis diperlakukan sama seperti gagal baca _(v2.0 — U-32; diubah 25 Sep 2026)_ |
| SCR-C08 | Pemilahan Item Invoice | `invoice_split` | Memilih baris invoice mana yang menjadi aset | Tabel baris invoice; pilihan per baris: Jadikan Aset / Catat sebagai Biaya Lain-lain; ringkasan total aset vs total biaya lain-lain; penjumlahan wajib sama dengan nilai invoice. Pemilahan tetap dilakukan petugas; hasil baca Gemini hanya mengisi baris, tidak memutuskan pilihan ([ADR-0011](../adr/0011-pembacaan-invoice-gemini.md)) _(diubah 25 Sep 2026)_ |
| SCR-C09 | Konfirmasi Finalisasi | `asset_finalize` | Menerbitkan nomor & QR | Ringkasan aset; penegas bahwa nomor aset terbit permanen dan tidak pernah dipakai ulang, sehingga jumlah barang perlu dipastikan; tombol Finalkan (`finalize`); hasil: nomor terbit, QR tampil, status awal Baik **Diwujudkan 5.6 PR-2 (13 Okt 2026; default arsitek, G-182):** untuk draft hibah halaman memuat blok Data hibah dengan ringkasan nilai dari server, pratinjau nomor memakai tahun hasil kebijakan nilai, dan satu baris sumber "Hibah antar tenant" sebagai ganti baris harga/biaya/Mitra; Finalkan nonaktif bila nilai tak dapat dihitung; galat tingkat halaman (mis. tenant penerima nonaktif) tampil sebagai daftar beralarm; hasil sukses menautkan ke Detail Aset aset baru milik tenant tujuan. |
| SCR-C10 | Cetak Stiker QR | `qr_sticker_print` | Menyiapkan stiker ±2×2 cm | Pola dokumen (ST-P5) _(v2.0 — H-25, U-31)_; daftar aset terpilih; pratinjau lembar cetak; pengaturan jumlah per lembar; tombol Cetak (`print`); penegas bahwa stiker cukup ditempel sekali seumur aset dan tidak perlu dicetak ulang saat aset dipindahkan (BR-130); penegas bahwa penempelan stiker menjadi tanggung jawab Inventaris |
| SCR-C11 | Edit Aset | `asset_edit` | Mengubah data aset final | Form sama dengan SCR-C04 langkah 2–4 dalam mode edit; nomor aset terkunci; isian tanggal perolehan mengikuti ketentuan PRD-03; peringatan bila mengubah nilai perolehan / umur ekonomis / kelompok pajak: nilai buku dihitung ulang seketika dan menghasilkan baris penyesuaian baru; tombol Simpan (`save`) **Diwujudkan 5.6 PR-2 (13 Okt 2026; default arsitek, G-182):** untuk aset hasil Terima Hibah, sumber perolehan (terpilih "Hibah antar tenant", nonaktif) dan tanggal perolehan dikunci beserta penjelasan dan nomor aset asal; nilai yang sama tetap terkirim, server menolak nilai berbeda (422 `restricted_by_grant`). |
| SCR-C12 | Item Anak Tipe A | `child_type_a` | Mengelola kewajiban berjadwal | Daftar kewajiban (STNK, KIR, pajak, ganti oli); per baris: nama, Tenggat Pembayaran, Tanggal Pembayaran, Tenggat Berikutnya (otomatis), **pilihan basis perhitungan: Basis Tenggat atau Basis Tanggal** (BR-35) _(v2.0 — H-22, U-26)_, pola interval (setiap N hari/minggu/bulan/tahun, tanggal tetap bulanan, tanggal tetap tahunan, sekali saja), biaya, penanda mendekati/lewat tenggat, pengaturan CC email; tombol Tambah (`add`); tombol Tuntaskan Periode (`settle_period`); riwayat penuntasan  _(Diwujudkan 3 Oktober 2026, checkpoint 4.5a, G-34: bukan halaman terpisah, melainkan tab `child_a` di SCR-C03 dengan dua dialog, Tambah/Ubah dan Tuntaskan. Rute: `assets.child-items.store` (POST), `assets.child-items.update` (PATCH), `assets.child-items.settlements.store` (POST), dan `assets.child-items.settlements.preview` (GET, pratinjau Tenggat Berikutnya dari server, G-35). Prop Detail Aset: `child_items_a` (termasuk `last_cost`, G-36), `child_item_settlements` (50 terbaru), `child_items_locked_reason`, dan `can.manage_child_items`. Pengaturan CC email ditunda ke Fase 10, C20.)_ |
| SCR-C13 | Item Anak Tipe B | `child_type_b` | Mengelola komponen fisik | Daftar komponen; per baris: nama, jumlah, satuan, status komponen (memakai master status yang sama); tombol Tambah (`add`); tombol Ubah Status (`change_status`); penegas bahwa komponen tidak memiliki nomor & QR sendiri dan tidak dapat dipisahkan dari induk; panel penghitung per biji; **tab Riwayat Status Komponen** — linimasa hanya-tambah: tanggal, komponen, status lama → baru, pelaku, catatan; tanpa tombol ubah maupun hapus (BR-65, S-04) _(v2.0 — H-23, U-27)_ _(Diwujudkan 3 Oktober 2026, checkpoint 4.5b, G-45: bukan halaman terpisah, melainkan tab `child_b` di SCR-C03 dengan dua dialog, Tambah/Ubah dan Ubah Status. Rute: `assets.child-items.store` (POST), `assets.child-items.update` (PATCH), dan `assets.child-items.status.store` (POST). Prop Detail Aset: `child_items_b`, `child_item_status_history` (50 terbaru), `piece_count`, dan `child_item_b_options`, ditambah `child_items_locked_reason` dan `can.manage_child_items` dari 4.5a.)_ |
| SCR-C14 | Riwayat Status Aset | `asset_status_history` | Menelusuri perubahan status | Linimasa hanya-tambah: tanggal, status lama → status baru, pelaku, sumber perubahan (manual / audit / usulan vendor disetujui), catatan; **tanpa tombol ubah maupun hapus** (S-04) _(v2.0 — U-30)_ |
| SCR-C15 | Jadwal Pemeliharaan Aset | `maintenance_schedule` | Mengatur interval pemeliharaan tingkat aset | Field interval; **pilihan basis perhitungan: Basis Tenggat atau Basis Tanggal** (BR-35) _(v2.0 — H-22, U-26)_; tanggal pemeliharaan terakhir; tanggal jatuh tempo berikutnya; keadaan kosong yang menyatakan aset tanpa jadwal tidak akan muncul sebagai rekomendasi; penanda bila kategori bertanda Perlu Jadwal Maintenance; tombol Simpan (`save`) _(Diwujudkan 26 Oktober 2026, checkpoint 6.2b, ROADMAP G-228, keputusan pemilik: tab Jadwal Pemeliharaan di Detail Aset SCR-C03 dengan dialog Buat/Ubah dan dialog Nonaktifkan, bukan layar terpisah. Penanda kategori adalah warning lunak amber (bukan badge padat, K-06) bila jadwal belum ada atau nonaktif, panel netral bila aktif. Aset yang dipegang proses: Buat/Ubah nonaktif beralasan, Nonaktifkan Jadwal tetap aktif. Label basis: "Tenggat sebelumnya" dan "Tanggal pemeliharaan terakhir". Frame Figma SCR-C15 yang ada memakai pil merah padat dan label basis lama: usang, lihat ROADMAP §6 butir 13.)_ |
| SCR-C16 | Ubah Status Aset | `asset_status_change` | Mengubah status di luar audit | Dropdown status dari master; field catatan wajib; pratinjau akibat tiga penanda perilaku status terpilih (`dihitung_aset_aktif` · `wajib_diaudit` · `mengunci_transaksi`); peringatan bila status baru mengunci transaksi; tombol Simpan (`save`) _(Catatan 20 Oktober 2026, issue #192, direvisi pemilik pada hari yang sama: di tata letak ponsel Detail Aset, pemicunya adalah butir PERTAMA "Ubah Status" di menu Aksi (dropdown pilihan status di samping badge dihapus; keputusan awal "dropdown status terisi" digantikan). Butir membuka dialog yang SAMA tanpa status tujuan terisi: status dipilih di select dialog, catatan wajib, payload `status_id` + `note` dan rute tidak berubah. Tanpa wewenang `change_status` butir tidak dirender; terhalang (status milik proses) butir nonaktif dengan alasan terlihat; bila server tidak menyediakan status lain (dan tidak terhalang), butir nonaktif dengan keterangan "Tidak ada status lain yang dapat dipilih." (default arsitek). Pratinjau tiga penanda, peringatan mengunci transaksi, dan seluruh aturan server tidak berubah. Desktop dan kartu scan tidak berubah.)_ |

## Grup D — Scan QR

| ID | Nama Layar | Grup kunci | Tujuan | Elemen Fungsional |
|---|---|---|---|---|
| SCR-D01 | Pemindai QR Aset | `asset_scan` | Membuka aset dari stiker | **Layar hasil baca aset** _(v2.0 — H-26, U-33)_: dibuka dari tombol SCAN setelah kode dikenali sebagai nomor aset (§4.2), atau dari menu Scan. Bila dibuka dari menu: jendela kamera, kotak bidik, tombol ganti kamera & senter, dan field ketik nomor aset — di komputer tanpa kamera hanya field ketik yang tampil. Kode yang dikenali sebagai URL ruangan dialihkan ke SCR-D02; kode lain menampilkan pesan tidak dikenali. Hasil baca → kartu ringkas aset (nomor, nama, foto, status, kondisi transaksi) + aksi kontekstual sesuai wewenang: Lihat Detail (`view`) · Pindahkan (`move`) · Pinjamkan (`lend`) · Ubah Status (`change_status`) · Tambahkan ke Sesi Audit (`add_to_audit`) · Tambahkan ke Keranjang Pemindahan Massal (`add_to_bulk_move`) _(Diwujudkan 7 Oktober 2026, checkpoint 4.6, G-50 sampai G-59: kartu hanya merender Lihat Detail dan Ubah Status; Pindahkan, Pinjamkan, Sesi Audit, dan Keranjang belum dirender sampai modulnya ada. Rute: `scan.index` (GET), `scan.resolve` (POST `code`), `scan.assets.show` (GET). Pemindai memakai `BarcodeDetector` di balik `resources/js/lib/qr-detector.ts`; input manual selalu tampil, dan iPhone/iPad serta Chrome desktop Windows/Linux (tanpa `BarcodeDetector`) hanya lewat input manual. Scan ruangan membuka `qr.rooms.show`; objek tenant lain menghasilkan pesan "tidak ditemukan" di pemindai, lihat C27. Diperbarui 9 Oktober 2026, checkpoint 5.1b, G-109: aksi Pindahkan sekarang dirender di kartu (dialog yang sama dengan Detail Aset; nonaktif beralasan bila terhalang); setelah pindah pengguna mendarat di Detail Aset. Field kartu: `location_id`, `can.move`, `move_blocked_reason`, `transfer_options`. Diperbarui 10 Oktober 2026, checkpoint 5.3, G-50 lunas, G-129: tombol Tambahkan ke Keranjang (`add_to_bulk_move`) dirender bagi `can.move` -- nonaktif beralasan (`aria-disabled` + `aria-describedby`, alasan = `move_blocked_reason`) bila aset terhalang; sesudah ditambah tampil "Di keranjang (n/100)" dengan tautan Buka Pemindahan Massal dan Hapus dari Keranjang; aset yang sudah ada di keranjang tampil "Sudah di keranjang". Scan berulang = membuka kartu ini berulang kali, bukan pemindai di dalam SCR-F03. Diperbarui 11 Oktober 2026, checkpoint 5.4b, G-141, G-143, G-145 -- default arsitek, belum dikonfirmasi pemilik: aksi Pinjamkan (`lend`) dirender di kartu (dialog yang sama dengan Detail Aset; nonaktif beralasan bila terhalang) dan, bila ada peminjaman berjalan, panel ringkas dengan Catat Pengembalian; chip varian terlambat. Field kartu: `current_loan`, `lend_blocked_reason`, `loan_options`, `can.lend`, `can.return_loan`.)_ **Diwujudkan 5.6 PR-1:** chip kondisi Dalam Proses Hibah Antar Tenant pada kartu hasil baca aset. |
| SCR-D02 | Halaman QR Ruangan | `room_qr_page` | Halaman tujuan dari QR ruangan — **layar lapangan** _(v2.0 — H-29, U-37)_ | Memeriksa login lebih dulu, **lalu memeriksa bahwa ruangan milik tenant aktif**; ruangan tenant lain tidak ditampilkan (BR-167) _(v2.0 — U-34)_; header ruangan: nomor ruangan, nama, lokasi utama, foto; blok karakteristik ruangan; daftar aset di ruangan tersebut dengan jumlah; tombol aksi lapangan: Tambah Aset di Ruangan Ini (`add_asset`) · Pindahkan Aset (`move`) · Mulai Audit Ruangan Ini (`start_audit`) — audit tidak pernah dimulai otomatis oleh scan (BR-58); tombol muncul hanya bila role berwenang. Pengelolaan ruangan ada di SCR-E03 _(Diwujudkan 14 Oktober 2026, checkpoint 5.7, G-183 dan G-184; keputusan pemilik: aset keluar terpisah, tombol Tambah Aset, kembali setelah login; selebihnya semula default arsitek, DISETUJUI pemilik 19 Oktober 2026 (kelompok K5, ROADMAP G-189 butir 5) KECUALI G-184 butir 13 (aset baru di ruangan "Tidak Diketahui") yang tetap belum dikonfirmasi. Rute `qr.rooms.show` (tautan tetap QR, `location.view`), halaman `qr/room`. Urutan ponsel: header (nomor bermono, nama, Lokasi Utama, foto yang bisa diperbesar, teks "Nonaktif" bila nonaktif; catatan placeholder di panel penegas) -> bar aksi -> karakteristik (kartu di ponsel, tabel di desktop) -> daftar aset -> arsip. Daftar aset hanya aset yang masih dihitung (`dihitung_aset_aktif`), 25 per halaman urut nomor aset, tanpa pilih-banyak dan tanpa tombol urut; aset yang sudah keluar (Dihibahkan, Dihapus, Nonaktif (Diganti), dan status buatan Admin berpenanda sama) ada di bagian TERPISAH "Sudah keluar (arsip) · n", tertutup secara bawaan, maksimal 50 baris dengan keterangan bila terpotong. Bar aksi: "Pindahkan Aset ke Ruangan Ini" (`asset.move`) membuka SCR-F03 dengan isi keranjang dan Ruangan ini sebagai tujuan -- TIDAK ada pemindai di halaman ini, jadi tujuan terisi lewat keranjang: keranjang kosong = tombol nonaktif beralasan + petunjuk "scan aset, tambahkan ke keranjang, lalu buka halaman ini lagi" + tautan Pindai (`asset.scan-qr`); ruangan nonaktif atau placeholder = nonaktif beralasan. "Tambah Aset di Ruangan Ini" (`asset.manage`) membuka wizard Catat Aset dengan Ruangan terisi (`?location_id=`); nonaktif beralasan bila ruangan nonaktif (ruangan placeholder tetap aktif seperti pilihan wizard; pertanyaan terbuka G-184 butir 13). "Mulai Audit Ruangan Ini" selalu nonaktif beralasan (BR-58, modul Audit di Fase 7). Tanpa `asset.view`: seluruh blok aset dan arsip TIDAK dirender (S-01) dan tidak ada kueri aset (G-116). Belum login: diarahkan ke SCR-A01 dan, setelah memilih tenant (SCR-A02), kembali ke halaman ini lewat ID ruangan yang diingat server 30 menit (bukan `url.intended`); navigasi Inertia biasa (XHR berheader `X-Inertia`) ikut mengingat, reload parsial, prefetch, dan JSON tidak. Alur peramban sungguhan masih perlu dicoba manual. Ruangan tenant lain, Lokasi Utama, atau yang sudah dibuang = 404 (C27). Belum diverifikasi di peramban.)_ |

## Grup E — Lokasi & Ruangan

| ID | Nama Layar | Grup kunci | Tujuan | Elemen Fungsional |
|---|---|---|---|---|
| SCR-E01 | Daftar Lokasi Utama | `location_list` | Melihat pengelompokan lokasi | Tabel **disaring ke tenant aktif**: kode 2 digit, nama, jumlah ruangan, jumlah aset; kolom tenant pemilik dihapus _(v2.0 — H-27, U-35)_; panel penegas bahwa Lokasi Utama tidak memiliki karakteristik, foto, maupun QR; penanda khusus untuk kode 99 "Tidak Diketahui" |
| SCR-E02 | Daftar Ruangan | `room_list` | Menelusuri ruangan | Tabel: nomor ruangan, nama, lokasi utama, jumlah aset, aktif/nonaktif; filter lokasi utama & status aktif; pencarian; tombol Tambah Ruangan (`create`); penanda khusus untuk Ruangan placeholder "Tidak Diketahui" |
| SCR-E03 | Detail Ruangan | `room_detail` | Pusat informasi satu ruangan — **layar pengelolaan** _(v2.0 — H-29, U-37)_ | Dibuka dari menu dan daftar ruangan. Header: nomor, nama, lokasi utama, foto; tab: Karakteristik · Daftar Aset · QR Ruangan · Riwayat Perubahan; tombol: Edit (`edit`) → SCR-E04 · Kelola Karakteristik (`manage_characteristics`) → SCR-E05 · Unduh QR (`download_qr`) → SCR-E07 · Mulai Audit (`start_audit`) — ditekan dengan sengaja (BR-58). Tindakan lapangan dari QR ada di SCR-D02 _(Diwujudkan 14 Oktober 2026, checkpoint 5.7, G-183 dan G-184; default arsitek, belum dikonfirmasi pemilik: tab Daftar Aset kini sungguhan -- halaman pertama (25) aset yang masih dihitung ditambah bagian arsip "Sudah keluar" yang tertutup bawaan, memakai komponen yang sama dengan SCR-D02; tautan "Lihat semua di Daftar Aset" (`assets.index?room=`) hanya bila jumlahnya melebihi baris yang dimuat. Tab DISEMBUNYIKAN bagi peran tanpa `asset.view`. Mulai Audit tetap nonaktif beralasan (BR-58).)_ |
| SCR-E04 | Form Ruangan | `room_form` | Menambah/mengubah ruangan | Field: lokasi utama induk (dropdown); nama ruangan; **kode dua digit sub-lokasi — dibangkitkan sistem berurutan mulai 01 dan boleh diubah petugas** (FR-04, BR-162) _(v2.0 — H-28, U-36; pola urutan diganti dari kelipatan sepuluh 12 Desember 2026, issue #346)_; nomor resmi yang terbentuk dari format tenant–lokasi–sub; foto; saklar aktif/nonaktif; peringatan saat menonaktifkan bahwa ruangan nonaktif tidak akan muncul sebagai tujuan pemindahan; tombol Simpan (`save`) |
| SCR-E05 | Kelola Karakteristik Ruangan | `room_characteristics` | Mencatat isi tetap ruangan | Tabel bebas: Nama · Jumlah · Satuan · Keterangan; tombol Tambah Baris (`add_row`); tombol Simpan (`save`) yang menghasilkan baris riwayat berisi keadaan sebelum dan sesudah (BR-22) |
| SCR-E06 | Riwayat Perubahan Ruangan | `room_history` | Menelusuri perubahan ruangan | Linimasa hanya-tambah: perubahan karakteristik (sebelum dan sesudah, BR-22) dan perubahan nama; pelaku & tanggal; **tanpa tombol ubah maupun hapus** (S-04) _(v2.0 — U-30, U-39)_ |
| SCR-E07 | QR Ruangan | `room_qr` | Mengunduh QR ruangan | Pola dokumen (ST-P5); pratinjau QR; penegas bahwa QR ruangan berisi tautan halaman dan tidak dicetak sebagai stiker; tombol Unduh (`download`) |

## Grup F — Pemindahan

| ID | Nama Layar | Grup kunci | Tujuan | Elemen Fungsional |
|---|---|---|---|---|
| SCR-F01 | Riwayat Pemindahan | `movement_history` | Menelusuri seluruh pemindahan | Tabel hanya-tambah: tanggal, aset, ruangan asal → tujuan, alasan, pelaku, bentuk (permanen/massal/peminjaman/antar tenant), penanda "terjadi saat periode audit", penanda baris pembatalan; filter periode & bentuk; **tombol Koreksi per baris** (`correct`) → SCR-F09, sesuai wewenang pemindahan _(v2.0 — H-34, U-91)_. Tanpa tombol ubah maupun hapus. Tombol Koreksi adalah pengecualian tertulis atas aturan layar hanya-tambah (S-04): ia membuat baris pembatalan baru, tidak mengubah baris yang ada _(Diwujudkan 9 Oktober 2026, checkpoint 5.1b, G-110, G-117: rute `movements.index` (GET, `movement.view`) dengan tabel desktop dan kartu ponsel; kolom tanggal WIB, aset (tertaut ke Detail bila `asset.view`), asal → tujuan, alasan, pelaku, bentuk. Filter periode = rentang tanggal WIB, bukan Periode Stock Opname. Keadaan kosong dua jenis (ST-P1). Tombol Pindahkan Aset menuju pemindai. Baru memuat pemindahan permanen (`type = transfer`); menyusul per butir: filter bentuk di 5.3; penanda periode audit di Fase 7. Diperbarui 9 Oktober 2026, checkpoint 5.2, G-119 sampai G-122: tombol Koreksi per baris dirender (`correction` dari server; hanya bagi pemegang `asset.move`, S-01) -- tombol sekunder `min-h-11` di kolom Aksi (desktop) dan di kartu ponsel, NONAKTIF BERALASAN (`aria-disabled` + alasan terlihat) bila baris bukan pemindahan terbaru atau terhalang aturan, tidak ada bila baris sudah dibatalkan atau baris pembatalan. Penanda berupa teks: baris pembatalan berlabel "Pembatalan" + "Membatalkan pemindahan {tanggal}"; baris asal yang sudah dibatalkan berlabel "Dibatalkan" + waktunya dan rutenya dicoret. Prop halaman: `correction_options`; per baris: `cancels`, `cancelled_at`, `correction`. Tab Riwayat Pemindahan di Detail Aset (SCR-C03) hanya menampilkan penanda yang sama, TANPA tombol (FOUNDATION §8). Diperbarui 10 Oktober 2026, checkpoint 5.3, G-131: filter Bentuk (Semua bentuk / Permanen / Massal, `kind`) di formulir filter dan tombol header Pemindahan Massal (n) -- n = isi keranjang -- bagi pemegang `asset.move`; TIDAK ada filter, kolom, atau tautan per batch. Diperbarui 11 Oktober 2026, checkpoint 5.4b, G-146, G-147 -- default arsitek, belum dikonfirmasi pemilik: baris PEMINJAMAN (`type = loan`, satu per peminjaman) ikut tampil dengan Peminjam dan instansi, tanggal pinjam, rencana kembali, tanggal kembali, dan keadaan sebagai teks; TANPA ruangan dan TANPA tombol Koreksi. Filter Bentuk mendapat opsi "Peminjaman"; filter tanggal memakai `created_at` (saat dicatat) untuk semua jenis. Tautan header "Peminjaman Aktif" menuju SCR-F05.)_ _(Diwujudkan 12 Oktober 2026, checkpoint 5.5b, G-163, G-170 -- semula default arsitek, DISETUJUI pemilik 19 Oktober 2026 (kelompok K2, ROADMAP G-189 butir 5): peminjaman ke Peminjam Internal tetap baris `loan` (tanpa baris `inter_tenant` terpisah) dan ditandai "Internal · {Kode}" sebagai teks sekunder tanpa garis tepi di sebelah Peminjam. Tautan header "Buku Antar Tenant" menuju SCR-F11.)_ |
| SCR-F02 | Pemindahan Permanen | `move_permanent` | Memindahkan aset antar ruangan | Langkah: (1) Pilih aset — scan QR atau cari; (2) Pilih ruangan tujuan — ruangan nonaktif/dibuang tidak muncul; (3) Pilih alasan dari Master Alasan Pemindahan; (4) Layar pemeriksaan larangan — aset berpenanda `mengunci_transaksi` atau dalam PO aktif ditolak beserta alasannya (BR-137); (5) Konfirmasi (`confirm`). Panel penegas: nomor aset tidak berubah · Item Anak Tipe B ikut berpindah · divisi pengelola tetap. **Dialog Konfirmasi Pemindahan saat Periode Audit** _(v2.0 — H-32, U-45; menggantikan SCR-F10)_: muncul sebelum langkah (5) bila Periode Stock Opname sedang berjalan; menjelaskan bahwa pemindahan diberi penanda khusus agar tidak terbaca sebagai temuan; tombol Batal (`cancel`) & Lanjutkan (`continue`) _(Diwujudkan 9 Oktober 2026, checkpoint 5.1b, G-109: **penyimpangan sadar atas keputusan pemilik** -- bukan layar lima langkah, melainkan DIALOG `AssetTransferDialog` yang dibuka dari tombol Pindahkan di Detail Aset dan kartu scan SCR-D01. Aset dipilih lewat scan/Detail; larangan (status mengunci, sedang dipinjam, PO aktif) membuat tombol nonaktif beralasan sebelum dialog terbuka dan diulang server saat simpan. Isi: lokasi sekarang, Ruangan tujuan (cari), Alasan dari master, panel penegas. Dialog Konfirmasi Periode Audit belum dirender (Fase 7). Rute: `assets.transfers.store` (POST).)_ |
| SCR-F03 | Pemindahan Massal | `move_bulk` | Memindahkan banyak aset sekaligus | Keranjang aset dengan penambahan via scan berulang; tabel keranjang; **tujuan boleh berbeda per aset** (BR-136); alasan dapat disamakan atau dibedakan; ringkasan sebelum simpan; daftar aset yang ditolak beserta alasannya — aset yang ditolak tidak menggagalkan aset lain (ST-P6) _(v2.0 — U-87)_; dialog Konfirmasi Pemindahan saat Periode Audit, sama seperti SCR-F02; tombol Simpan (`save`) _(Diwujudkan 10 Oktober 2026, checkpoint 5.3, G-125 sampai G-133: HALAMAN `movements.bulk.create` (GET `?ids[]=`, maksimal 100) dan simpan `movements.bulk.store` (POST), bukan dialog. Keranjang di klien (`useMoveCart`, sessionStorage per tenant + pengguna); penambahan lewat kartu SCR-D01 berulang dan bar aksi SCR-C01. Tabel desktop / kartu ponsel dengan Ruangan tujuan dan Alasan PER ASET (BR-136) serta "Terapkan ke semua" (hanya baris tidak terhalang); baris terhalang menurut server tampil dengan pita amber "akan dilewati" beserta alasan, tidak dikirim, dihitung dilewati; ringkasan "n akan dipindahkan, m dilewati"; Simpan terkunci sampai lengkap. Hasil: panel `bg-surface` dengan jumlah berhasil / dilewati / ditolak, daftar ditolak beserta alasan, tautan Lihat di Riwayat Pemindahan; yang berhasil keluar dari keranjang. Dialog Konfirmasi Periode Audit belum dirender (Fase 7). Penyimpangan ST-P6: lihat catatan di pola ST-P6.)_ _(Diwujudkan 14 Oktober 2026, checkpoint 5.7, G-183 dan G-184 -- default arsitek, belum dikonfirmasi pemilik: dibuka dari tombol "Pindahkan ke Sini" di SCR-D02 dengan `?to=<ruangan>`. "Tujuan semua" terisi dengan Ruangan itu dan menjadi pilihan awal baris yang bisa dipindah dan berlokasi berbeda; baris yang sudah berada di Ruangan itu tetap kosong dan harus dikeluarkan dari keranjang (petunjuk "belum lengkap" yang ada); Alasan tetap WAJIB dipilih (BR-141), tanpa alasan bawaan. `?to=` hanya dipakai bila Ruangan itu ada di pilihan tujuan; selain itu diabaikan tanpa galat. Tersedia tautan "Kembali ke halaman ruangan".)_ |
| SCR-F04 | Catat Peminjaman | `loan_create` | Mencatat aset dibawa keluar, **termasuk pinjam antar tenant** _(v2.0 — H-31, U-43, U-86)_ | Pilih aset; pilih Peminjam dari master, termasuk entri "Internal — Tenant [Kode]" untuk pinjam antar tenant (BR-155); tanggal rencana kembali (wajib); catatan; panel penegas: lokasi tercatat TIDAK berubah — aset hanya diberi penanda sedang dipinjamkan. **Bila peminjamnya entri Internal:** panel penegas tambahan — data tetap di tenant asal, tenant tujuan tidak dapat melihat aset ini, konfirmasi dilakukan di luar sistem; catatan Buku Perpindahan Antar Tenant jenis Pinjam ikut terbit (BR-175). Tombol Simpan (`save`) _(Diwujudkan 11 Oktober 2026, checkpoint 5.4b, G-135, G-141 -- default arsitek, belum dikonfirmasi pemilik: bukan layar penuh, melainkan DIALOG `AssetLoanDialog` yang dibuka tombol Pinjamkan di Detail Aset dan kartu scan SCR-D01 (aset = konteks yang sedang dibuka, bukan langkah "Pilih aset"). Isi: lokasi tercatat, Peminjam (`SearchableSelect`, dicari menurut nama dan instansi), Tanggal Pinjam (bawaan hari ini WIB), Rencana Tanggal Kembali (wajib), catatan, panel penegas `bg-surface`: lokasi tercatat dan status aset tidak berubah. Atribut `min`/`max` tanggal hanya petunjuk; server memutuskan. Galat larangan (kolom `asset`) di kotak galat form; tanpa Peminjam aktif tampil keterangan dan tombol Tutup. Nonaktif beralasan (`aria-disabled` + alasan terlihat) bila ditolak aturan; tidak dirender sama sekali bila sudah ada peminjaman berjalan. Rute: `assets.loans.store` (POST).)_ _(Diwujudkan 12 Oktober 2026, checkpoint 5.5b, G-163, G-168 butir 1, G-169, G-170 -- default arsitek, belum dikonfirmasi pemilik kecuali yang tertulis G-168: bila Peminjam terpilih bertanda Internal, panel penegas TAMBAHAN `bg-surface` (bukan amber) diumumkan lewat `aria-live="polite"`: data aset tetap di tenant ini, tenant lawan tidak membuka data aset, penyerahan dikonfirmasi di luar sistem, catatan Buku jenis Pinjam ikut terbit. Peminjam Internal yang tenant sasarannya nonaktif disembunyikan dari pilihan dan, bila tetap terkirim, ditolak server dengan galat pada kolom Peminjam. Opsi Peminjam memuat penanda "Internal · {Kode}" (teks, tanpa garis tepi).)_ |
| SCR-F05 | Daftar Peminjaman Aktif | `loan_active` | Memantau aset yang dipinjamkan | Melayani peminjaman biasa dan pinjam antar tenant _(v2.0 — H-31)_. Tabel: aset, peminjam (entri Internal tampil sebagai "Internal — Tenant [Kode]"), instansi, tanggal pinjam, rencana kembali, sisa hari / keterlambatan; penanda terlambat (varian kondisi Sedang Dipinjamkan, §4.4); tombol Catat Pengembalian (`return`) per baris → SCR-F06; filter terlambat _(Diwujudkan 11 Oktober 2026, checkpoint 5.4b, G-135, G-142, G-145, G-147 -- G-135 keputusan pemilik; G-142, G-145, G-147 semula default arsitek, DISETUJUI pemilik 12 Oktober 2026: rute `loans.index` (GET, `movement.view`), tabel desktop dan kartu ponsel; HANYA peminjaman terbuka, rencana kembali terlama di atas, 25 per halaman; satu filter: Keadaan (Semua aktif / Terlambat) + Atur Ulang. Kolom: aset (tertaut ke Detail bila `asset.view`), Peminjam, instansi, tanggal pinjam, rencana kembali, sisa/terlambat (angka hari dari server; terlambat memakai chip varian kondisi). Pita amber `WarningBanner` bila ada yang terlambat = peringatan tidak memblokir (U-100 dan C21 tidak diputuskan). Tombol Catat Pengembalian bagi pemegang `asset.loan.record` membuka dialog SCR-F06 dengan peminjaman dibekukan; setelah simpan mendarat di Detail Aset. Dua keadaan kosong ST-P1.)_ _(Diwujudkan 12 Oktober 2026, checkpoint 5.5b, G-163, G-170 -- semula default arsitek, DISETUJUI pemilik 19 Oktober 2026 (kelompok K2, ROADMAP G-189 butir 5): Peminjam Internal ditandai "Internal · {Kode}" sebagai teks sekunder di tabel dan kartu ponsel -- sengaja bukan chip bergaris (akan tertukar dengan Kanal 2) dan bukan warna tenant (milik indikator tenant aktif). Tautan header "Buku Antar Tenant" menuju SCR-F11.)_ |
| SCR-F06 | Catat Pengembalian | `loan_return` | Menutup catatan peminjaman | Melayani peminjaman biasa dan pinjam antar tenant _(v2.0 — H-31)_. Ringkasan peminjaman; field pihak pengembali; tanggal kembali; catatan kondisi; tombol Simpan (`save`). Untuk pinjam antar tenant, catatan Buku Perpindahan berlanjut ke Dikembalikan lalu Selesai _(Diwujudkan 11 Oktober 2026, checkpoint 5.4b, G-135, G-141, G-143 -- default arsitek, belum dikonfirmasi pemilik: DIALOG `LoanReturnDialog` dari tombol Catat Pengembalian di Detail Aset, kartu scan, dan SCR-F05. Ringkasan peminjaman (Peminjam, instansi, tanggal pinjam, rencana kembali, catatan) DIBEKUKAN saat dibuka. Isian: Tanggal Kembali (bawaan hari ini WIB), Nama Pengembali (wajib, tidak diisi otomatis, maks. 100 karakter), Catatan Kondisi (opsional). Rute: `assets.loans.return.store` (POST). Catatan Buku untuk pinjam antar tenant diterbitkan backend 5.5a; ringkasan dialog menandai Peminjam Internal dengan penanda yang sama (5.5b).)_ |
| SCR-F08 | Hibah Antar Tenant | `grant_create` | Memindahkan kepemilikan aset ke tenant lain | Wizard: (1) Pilih aset — aset berpenanda `mengunci_transaksi` tetap boleh dipilih (BR-165) _(v2.0 — U-44)_; (2) Pilih tenant tujuan; (3) Tinjau akibat — panel penegas: aset asal menjadi berstatus Dihibahkan · tenant tujuan menerbitkan nomor baru yang tertaut ke nomor lama · riwayat lama tetap di tenant asal sebagai arsip; (4) Terbitkan BA Hibah draft (`issue_draft`) → dilanjutkan di SCR-F12 _(v2.0 — H-30)_. Panel penegas penandatangan BA Hibah: Inventaris dan Sie Sarpras tenant asal + Romo Kepala Paroki; **tenant tujuan bukan penandatangan** (BR-154) _(v2.0 — U-41)_. Sejak diajukan, aset menyandang kondisi "Dalam Proses Hibah Antar Tenant" (Kanal 2), dan catatan Buku Perpindahan jenis Hibah terbit berstatus Diajukan **Diwujudkan 5.6 PR-1 (13 Oktober 2026):** halaman `assets/grants/create` yang dibuka dari tombol Hibahkan di Detail Aset (penyimpangan sadar dari wizard empat langkah, sepola G-109): ringkasan aset baca-saja, panel penegas `bg-surface` berisi akibat hibah (langkah "Tinjau akibat" ada di halaman yang sama), satu pilihan tenant tujuan, dan tombol Terbitkan BA Hibah Draft yang nonaktif beralasan bila terhalang (alasan dari server, satu sumber aturan). Setelah sukses pengguna dialihkan ke SCR-F12. |
| SCR-F09 | Koreksi Pemindahan | `movement_correction` | Membatalkan pemindahan keliru | Dibuka dari tombol Koreksi di SCR-F01, dengan baris riwayat terpilih sudah terisi _(v2.0 — H-34, U-91)_; field alasan pembatalan wajib; panel penegas: sistem membuat baris pembatalan dan riwayat lama tidak dihapus; tombol Simpan (`save`) _(Diwujudkan 9 Oktober 2026, checkpoint 5.2, G-118 sampai G-123: bukan halaman, melainkan DIALOG `MovementCorrectionDialog` (pola `AssetTransferDialog`) yang dibuka dari baris SCR-F01; ringkasan baris (aset, asal → tujuan, alasan, pelaku, waktu) DIBEKUKAN saat dibuka; tertulis "Aset akan dikembalikan ke {Ruangan asal}"; Alasan wajib dari Master Alasan Pemindahan aktif; panel penegas `bg-surface` (bukan amber); galat kolom `transfer` dan lainnya di kotak galat; tombol terkunci saat mengirim. Rute: `assets.transfers.cancellation.store` (POST). Hanya pemindahan TERBARU aset yang bukan baris pembatalan yang dapat dikoreksi; konflik (sudah dikoreksi / bukan lagi terbaru) menjadi toast info. Dialog Konfirmasi Periode Audit belum dirender (Fase 7).)_ |
| SCR-F11 | Buku Perpindahan Antar Tenant _(v2.0 — D-5, U-42)_ | `transfer_ledger` | Memantau perpindahan antar tenant yang menyangkut tenant aktif | Tabel catatan yang tenant aktifnya menjadi asal atau tujuan — **tiap tenant hanya melihat sisinya sendiri** (§0.1): jenis (Hibah/Pinjam), arah (keluar/masuk), nomor perpindahan, nomor aset dan uraian, kode tenant lawan, status (Hibah: Diajukan · Ditutup di Asal · Terbit di Tujuan · Selesai · Dibatalkan; Pinjam: Diajukan · Berjalan · Dikembalikan · Selesai), langkah dengan tanggalnya, dan (sisi asal, Hibah) status BA serta nomor BA. **Sisi asal** juga melihat ruangan asal, catatan, pelaku dan jam tiap langkah, dan tautan ke Detail Aset. **Sisi tujuan** melihat cuplikan, status, nomor perpindahan, dan tanggal langkah — TANPA ruangan asal, catatan, pelaku, dan tautan aset (BR-145, ADR-0012 butir 5, G-168 butir 2). **Tertahan adalah tampilan turunan, bukan status** (G-157): baris diberi penanda yang menyebut langkah yang belum selesai; keduanya dapat melihat penandanya. Filter jenis, arah, status (termasuk Tertahan), dan rentang tanggal. Tanpa angka gabungan kedua tenant. Tanpa tombol ubah maupun hapus pada baris (PRD-05, BR-175, DD-50). Tombol pemulihan Tertahan dan tautan ke SCR-F12/F13 menunggu 5.6a/5.6b; tindakan pemulihan di luar kedua layar itu belum ditetapkan PRD-05 — catatan terbuka _(Diwujudkan 12 Oktober 2026, checkpoint 5.5b, G-169, G-170 -- semula default arsitek, DISETUJUI pemilik 19 Oktober 2026 (kelompok K2, ROADMAP G-189 butir 5) KECUALI G-169 butir 6 (Tertahan tampil di kedua sisi) yang tetap belum dikonfirmasi pemilik; butir yang tertulis G-168 adalah keputusan pemilik 12 Oktober 2026: rute `transfer-ledger.index` (GET, `movement.view`), tabel desktop dan kartu ponsel, terbaru di atas, 25 per halaman. Kolom: Diajukan (waktu langkah pertama; payload tidak membawa `created_at`), nomor perpindahan, jenis, arah (ikon panah dan teks "Keluar ke {Kode}"/"Masuk dari {Kode}"), aset (nomor mono + uraian), ruangan asal (sisi tujuan: strip dengan teks pembaca layar), status (teks biasa, BUKAN badge Kanal 1), langkah. Sisi asal: tanggal dan jam WIB + "oleh {nama}"; sisi tujuan: tanggal saja. Penanda Tertahan = teks + ikon dengan kelas varian chip kondisi (`border-accent-700 text-accent-700`), langkah dari `held_step` server (klien tidak menebak), tampil di kedua sisi (G-169 butir 6). Pita jumlah Tertahan memakai `WarningBanner` amber dengan tautan ke `?status=tertahan` dan TIDAK ikut filter. Dua keadaan kosong ST-P1 dengan langkah berikutnya. Tanpa kolom Aksi dan tanpa tombol (S-04). Tautan header ke Riwayat Pemindahan (SCR-F01) dan Peminjaman Aktif (SCR-F05), dan tautan "Buku Antar Tenant" di header keduanya; menu desktop beranak "Buku Antar Tenant". Laci menu ponsel hanya merender induk "Pemindahan", jadi tautan header adalah satu-satunya akses ponsel (utang, G-170). Dokumen penyerta, nomor BA, dan tautan pemulihan menunggu 5.6a.)_ **Diwujudkan 5.6 PR-1:** baris Hibah sisi asal memuat status dan nomor BA, alasan batal, nomor aset tujuan (teks tanpa tautan), dan tautan Buka BA Hibah; sisi tujuan hanya kunci putih Pinjam (tanpa BA, alasan batal, ruangan asal, tautan); Tertahan Hibah memakai `held_step` dari server. **Diwujudkan 5.6 PR-2 (13 Okt 2026; default arsitek, G-182):** baris Hibah SISI TUJUAN menampilkan tombol Terima selama Ditutup di Asal (hanya bila server mengirim `receive_href`; pengecualian atas "tanpa tombol" karena ia membuat draft baru dan tidak mengubah baris, S-04) dan, sesudah Selesai, nomor aset BARU milik tenant sendiri tertaut ke Detail-nya (`to_asset_href`, bila boleh melihat aset); tetap tanpa BA, alasan batal, ruangan asal, pelaku, dan tautan ke aset asal. Header memuat tautan balik "Terima Hibah" ke SCR-F13 bagi pemegang `asset.manage`; kunci baris tujuan tetap `transfer_number`. |
| SCR-F12 | Cetak & Unggah BA Hibah _(v2.0 — H-30, U-40)_ | `grant_document` | Menyelesaikan BA Hibah Antar Tenant di tenant asal | Pola dokumen (ST-P5), mengikuti pola penghapusan. Pratinjau BA Hibah dengan kolom TTD Inventaris dan Sie Sarpras tenant asal + Romo Kepala Paroki (BR-154) _(v2.0 — U-41)_; tombol Cetak (`print`); area unggah scan ber-TTD (`upload`) — Admin dan Inventaris (H-39); nomor BA (diketik saat unggah) dan tanpa isian tanggal terpisah (tanggal BA = tanggal langkah Ditutup di Asal) -- default arsitek G-173, belum dikonfirmasi pemilik; tombol Simpan (`save`). Akibat unggah: aset asal berstatus Dihibahkan, ruangan asal dan uraian diperbarui,  catatan Buku Perpindahan berpindah ke Ditutup di Asal, dan catatan itu tampil di SCR-F13 tenant tujuan **Diwujudkan 5.6 PR-1:** halaman `grants/show` dan `grants/print` (sisi asal saja). Nomor BA diketik saat unggah dan tidak ada isian tanggal (tanggal BA = tanggal langkah Ditutup di Asal) -- default arsitek G-173, belum dikonfirmasi pemilik. Blok unggah dan tombol Batalkan hanya dirender bagi yang berwenang dan selama Diajukan (ST-P5); berkas BA hanya lewat rute berkas privat; Cetak memakai `window.print` dengan CSS cetak tanpa dependensi. |
| SCR-F13 | Terima Hibah _(v2.0 — H-33, U-90)_ | `grant_receive` | Pintu masuk pencatatan aset hasil hibah di tenant tujuan | Daftar catatan Buku Perpindahan jenis Hibah yang menuju tenant aktif dan sudah Ditutup di Asal: nomor aset lama, kode tenant asal, uraian barang, tanggal; tombol Terima (`receive`) per baris → membuka SCR-C04 dengan data hibah terisi. **Bukan layar pencatatan tersendiri.** Saat aset difinalkan, catatan berpindah ke Terbit di Tujuan lalu Selesai; catatan yang belum difinalkan tetap tampil sebagai Tertahan. Panel penegas: tenant tujuan tidak menjadi penandatangan BA Hibah (PRD-05 § Terima Hibah di Tenant Tujuan) **Diwujudkan 5.6 PR-2 (13 Okt 2026; label default arsitek, belum dikonfirmasi pemilik, G-182):** rute `grants.incoming.index` (GET, `asset.manage`), halaman `grants/incoming`; daftar catatan Buku Hibah menuju tenant aktif berstatus Ditutup di Asal, tertua di atas: nomor aset asal (cuplikan), uraian, kode tenant asal, status, tanggal Ditutup di Asal (tanggal saja), nomor perpindahan. Tombol Terima per baris (POST `grants.incoming.receive`, hanya bagi pemegang `asset.manage` + `asset.bulk-draft`, tidak ada di DOM bagi yang lain) membuka draft Input Tunggal terisi (SCR-C04); idempoten. Baris yang draftnya sudah dibuka berpenanda Tertahan (chip varian accent-700, bukan amber) dengan tautan Lanjutkan Draft. Panel penegas: tenant ini bukan penandatangan BA, nomor baru terbit saat draft difinalkan. Keadaan kosong positif (ST-P1) dengan tautan ke Buku Antar Tenant. TANPA BA, ruangan asal, pelaku, dan id. Desktop tabel, ponsel kartu vertikal, 44px. Galat tenant penerima nonaktif sebagai kotak galat di bawah tombol; konflik dan kegagalan konkurensi sebagai toast. |

Nomor SCR-F07 (Pinjam Antar Tenant) dan SCR-F10 (Konfirmasi Pemindahan saat Periode Audit) dipensiunkan di v2.0 dan tidak muncul di tabel ini.

## Grup G — Pemeliharaan & Purchase Order

| ID | Nama Layar | Grup kunci | Tujuan | Elemen Fungsional |
|---|---|---|---|---|
| SCR-G01 | Rekomendasi Pemeliharaan Rutin | `maintenance_recommendation` | Menyusun daftar kerja jalur A | Tabel aset yang masuk jadwal bulan berjalan; bagian terpisah untuk aset terlewat jadwal — pengingatnya tampil di sini dan di dashboard, tanpa notifikasi (PRD-07 FR-12) _(v2.0 — H-41, U-82)_; kolom: aset, ruangan, jadwal terakhir, jatuh tempo; pilih-banyak → tombol Buat PO Rutin (`create_po`) → SCR-G04; keadaan kosong yang menyatakan aset tanpa jadwal terisi tidak pernah muncul di sini _(Amandemen 27 Oktober 2026, 6.4b, K-1 sampai K-9: diwujudkan sebagai dua bagian tertunda "Bulan Berjalan" lalu "Terlewat Jadwal", masing-masing berpaginasi 25 baris; kolom "jadwal terakhir" = Pemeliharaan Terakhir (`last_maintained_at`); jatuh tempo memakai `DueMarker`; aksi per baris = tautan "Buka aset" ke tab Riwayat Pemeliharaan; pilih-banyak dan tombol Buat PO Rutin BELUM ada, milik 6.5b)_ _(Amandemen 3 November 2026, 6.5b: pilih-banyak diwujudkan sebagai kotak centang per baris (hanya baris yang sedang dimuat, kedua bagian, maksimal 100, tanpa keranjang lintas halaman; hanya bagi pemegang `po.create` + `maintenance.view`) dan bar aksi "Buat PO Rutin" yang menaut ke SCR-G04 dengan `?ids[]=`; aset yang sudah dalam PO aktif tidak dapat dipilih (kotak nonaktif beralasan + chip kompak).)_ |
| SCR-G02 | Catat Pemeliharaan Tanpa Vendor | `maintenance_manual` | Mencatat perbaikan sendiri | Pilih aset; tanggal; jenis pekerjaan; biaya; catatan; foto opsional; tombol Simpan (`save`) _(Amandemen 26 Oktober 2026, checkpoint 6.3b, ROADMAP G-249 sampai G-251, keputusan pemilik b: layar ini TIDAK dibangun sebagai halaman berdiri sendiri di 6.3b. Pencatatan diwujudkan sebagai DIALOG yang dibuka dari tab Riwayat Pemeliharaan SCR-C03 untuk aset yang sedang dibuka, sehingga tanpa langkah "Pilih aset"; isian: tanggal (bawaan hari ini WIB), Jenis Pekerjaan, biaya opsional, catatan kondisi opsional, DUA foto opsional (sebelum dan sesudah, dikecilkan di peramban; catatan kompresi = panel netral, bukan amber), dan kotak "Perbarui jadwal pemeliharaan" bila aset punya jadwal aktif. Nasib layar berdiri sendiri dan menu 7.2 menunggu 6.4.)_ |
| SCR-G03 | Daftar PO | `po_list` | Memantau seluruh PO | Tabel: nomor PO, jenis (Rutin/Insidental), vendor, jumlah aset, nilai, status (Draft · Terbit · Dalam Pengerjaan · Selesai · Ditutup · Dibatalkan), **status pembayaran (Belum Dibayar · Dibayar Sebagian · Lunas)** _(v2.0 — H-38, U-53)_; filter status, status pembayaran & periode; tombol Buat PO (`create`) _(Amandemen 3 November 2026, 6.5b: kolom dan filter status pembayaran DITUNDA ke 6.11 (B2); "periode" = tahun nomor PO (`number_year`, Q7); status PO berupa teks biasa, bukan badge (DA-3); baris dimuat tertunda, 25 per halaman; tombol Buat PO Rutin dan Buat PO Insidental hanya bagi pemegang `po.create` + `maintenance.view`; daftar terbuka bagi pemegang `maintenance.view`.)_ _(Amandemen 5 November 2026, 6.6c, Q-10 default arsitek: Perihal tampil sebagai teks sekunder di bawah nomor PO (tabel dan kartu ponsel); PO lama tanpa Perihal tanpa teks tambahan.)_ _(Amandemen 25 November 2026, 6.11d, G-348: KOLOM status pembayaran diwujudkan sebagai teks biasa (bukan badge) hanya bagi pemegang `po.payment.view` + `maintenance.view`; "tidak berlaku" (—) untuk PO Draft dan Dibatalkan tanpa pembayaran; dimuat dengan SATU kueri untuk seluruh halaman. **FILTER status pembayaran tetap DITUNDA** (utang ROADMAP §6).)_ |
| SCR-G04 | Buat PO Rutin | `po_create_routine` | Membuat PO dari rekomendasi | Vendor dipilih dari Master Mitra berperan Vendor; daftar aset terpilih, **dengan catatan per baris aset** yang menyebut komponen yang dikerjakan bila pekerjaannya menyangkut Item Anak Tipe B (BR-70, BR-52) _(v2.0 — U-51)_; nominal per pcs & nominal total; catatan tingkat PO; panel penegas: satu PO memuat aset dari satu tenant dan satu vendor saja; tombol Simpan sebagai Draft (`save_draft`) _(Amandemen 3 November 2026, 6.5b: G04 dan G05 diwujudkan sebagai SATU halaman form (`purchase-orders/create/{rutin|insidental}`); form TANPA total (Q4; total hanya di SCR-G06); aset dipilih lewat `?ids[]=` dari SCR-G01, kotak cari aset, dan pindai QR (panel sebaris; hanya pemegang `asset.scan-qr` + `asset.view`; QR Ruangan ditolak); daftar Mitra mengikuti penulis (Vendor ATAU Keduanya, B1), bukan teks "berperan Vendor"; petunjuk per baris datang dari server sebelum simpan, penentu tetap penulis saat simpan; simpan berhasil menuju SCR-G06.)_ |
| SCR-G05 | Buat PO Insidental | `po_create_incidental` | Membuat PO dari penawaran vendor | Vendor; deskripsi masalah; daftar aset dengan catatan per baris aset seperti SCR-G04 _(v2.0 — U-51)_; nominal per pcs diketik manual; satu penawaran final disimpan; tombol Simpan sebagai Draft (`save_draft`) _(Amandemen 3 November 2026, 6.5b: lihat SCR-G04. Berkas penawaran final wajib saat membuat; saat Ubah Draft opsional (berkas tersimpan dipertahankan bila tidak diganti). Ubah Draft = `purchase-orders/{id}/edit`, hanya untuk PO berstatus Draft (selain itu dialihkan ke SCR-G06 dengan pesan).)_ _(Amandemen 5 November 2026, 6.6c, G-294 sampai G-299; keputusan pemilik: urutan isian form G04 dan G05 menjadi Mitra, **Perihal** (wajib, maks 150 karakter), **Rencana Pengerjaan** (Mulai dan Selesai, dua `DateField`; opsional tetapi berpasangan: keduanya diisi atau keduanya kosong), lalu Deskripsi masalah (Insidental), berkas penawaran, catatan, dan baris aset. Galat tampil per kunci di isiannya; form SELALU mengirim `subject` dan kedua tanggal (null bila kosong) sehingga Draft lama tanpa Perihal menampilkan isian kosong dengan galat di isian itu, bukan galat umum. Tanpa nilai bawaan Perihal (Q-5, default arsitek: contoh di teks petunjuk). Frame FigCraft belum digambar.)_ |
| SCR-G06 | Detail PO | `po_detail` | Pusat informasi satu PO | Header: nomor PO, vendor, status, status pembayaran, nilai; tab: Daftar Aset · Sesi Kerja · Usulan Status · Dokumen · Pembayaran; tombol sesuai status dan wewenang: Cetak PO (`print`) → SCR-G07 · Unggah PO ber-TTD (`upload`) → SCR-G08 · Buka Sesi Kerja (`open_session`) → SCR-G09 · Batalkan PO (`cancel_po`) → SCR-G15 · Terbitkan Draft Konfirmasi (`issue_confirmation`) → SCR-G12. Panel penegas perpindahan status otomatis _(v2.0 — H-35, U-47)_: Terbit → Dalam Pengerjaan saat vendor memulai sesi kerja pertama _(diperjelas 6 Nov 2026, Q1, ADR-0013 butir 19: tepatnya saat vendor menekan Mulai pada aset pertama)_; Dalam Pengerjaan → Selesai saat seluruh aset dalam PO dituntaskan dan lolos crosscheck _(Amandemen 3 November 2026, 6.5b: kerangka tab diwujudkan dengan lima tab: Daftar Aset (berisi) · Sesi Kerja · Usulan Status (placeholder) · Dokumen (sejak 6.6b memuat tautan unduh berkas penawaran dan PO bertanda tangan; semula hanya menandai ada-tidaknya berkas penawaran, tanpa unduh) · Pembayaran (placeholder; hanya bagi `po.payment.view`); status pembayaran di header ditunda ke 6.11; tombol Cetak PO, Unggah PO ber-TTD, dan Batalkan PO baru dirender sejak 6.6b (semula TIDAK dirender sampai 6.6, Q5); Ubah Draft aktif hanya untuk Draft bagi pemegang `po.create` + `maintenance.view`, selain itu nonaktif beralasan; panel penegas perpindahan status otomatis tampil (DA-10).)_ _(Diwujudkan 4 November 2026, 6.6b: header memuat Ubah Draft · Cetak PO · Unggah PO ber-TTD · Batalkan PO dalam SATU cabang menurut lebar (desktop: kluster tombol; ponsel di bawah `lg`: menu "Aksi" yang juga memuat Ubah Draft). Draft: keempatnya, Unggah nonaktif beralasan bila ada penghalang Terbit (teks menyebut nomor aset penghalang pertama menurut urutan penulis berkunci). Terbit dan Dalam Pengerjaan: Ubah Draft nonaktif beralasan, Cetak, Batalkan; Unggah tidak dirender. Selesai, Ditutup, Dibatalkan: Ubah Draft nonaktif beralasan dan Cetak saja. Pemegang lihat saja (Bendahara, Sekretariat, Romo) hanya Cetak. PO Dibatalkan menampilkan panel info pembatalan di atas tab (alasan dan waktu, tanpa nama pelaku, Q10). Tab Dokumen: tautan unduh penawaran dan PO bertanda tangan (tautan biasa, bukan navigasi Inertia), waktu unggah, Draft tanpa berkas menampilkan langkah berikutnya; tanpa tombol Ganti berkas.)_ _(Amandemen 5 November 2026, 6.6c, Q-10 default arsitek: header memuat Perihal dan Rencana Pengerjaan (rentang "8 Desember 2025 – 19 Desember 2025" lewat `formatCalendarDate`); nilai kosong tampil "—".)_ |
| SCR-G07 | Cetak Purchase Order | `po_print` | Menyiapkan PO untuk TTD fisik | Pola dokumen (ST-P5); pratinjau dokumen dengan kolom tanda tangan Sarpras & Romo; tombol Cetak (`print`, = `window.print()` dengan CSS cetak, tanpa pustaka PDF) dan "Simpan sebagai PDF" bawaan peramban (menggantikan tombol Unduh PDF, keputusan pemilik 3 Nov 2026 Q1 = A); lembar menampilkan status dan "Revisi N" (Q3); tersedia di semua status bagi pemegang `maintenance.view` (Q9); halaman `purchase-orders/{id}/print` (6.6b) _(Diwujudkan 4 November 2026, 6.6b: layar pratinjau di dalam kerangka aplikasi (indikator tenant tetap terlihat) dengan lembar A4; HASIL CETAK hanya lembar (CSS cetak pola Stiker: salinan di luar `#app`, kepala tabel berulang tiap halaman, baris dan blok tanda tangan tidak terbelah) sehingga PO sampai 100 baris dapat berhalaman banyak. Isi lembar (default arsitek, G-289): nama tenant, nomor, jenis, status, "Revisi N" = REVISI ISI (keputusan pemilik 4 November 2026 Q-A: `revision` dikurangi jumlah transisi status, supaya cetak ulang PO Terbit bernomor sama dengan kertas bertanda tangan), tanggal dibuat WIB, Mitra (nama, alamat, penanggung jawab), deskripsi masalah dan catatan, tabel baris (ruangan dibaca saat cetak), total, dua blok tanda tangan berlabel peran saja (Sie Sarpras, Romo; tanpa nama dan tanggal). Tanpa rekening bank dan "terbilang".)_ _(**Amandemen 5 November 2026, 6.6c, G-294 sampai G-299, header lembar mengikuti templat pemilik** (huruf TETAP Archivo, Design Foundation §2 tidak diamandemen; nomor PO tetap format sistem BR-38): baris atas dua kolom, kiri logo Penerbit (tinggi ±2,2 cm, `<img>` ber-`alt`, TANPA `loading="lazy"`; bila logo belum ada, nama tenant sebagai teks), kanan rata kanan "Purchase Order" besar tebal, "No. : {nomor}" tebal, dan baris kecil "Rutin · Draft · Revisi N" ("Revisi N" TETAP tampil, G-289). Meta tiga kolom (label tebal, ":", nilai): Tanggal (hari Draft dibuat menurut WIB), Diterbitkan oleh (nama tenant), Perihal, Rencana Pengerjaan ("mulai – selesai"); kosong "—". Dua kolom Penerbit (nama, alamat, "Telp : ...") dan Tujuan (nama Mitra, alamat, "PIC : ...", "Telp : ..."; "Telp : —" bila kosong) berjudul tebal dengan garis ganda `border-double` 3px. Header tidak terbelah (`break-inside: avoid`) dan hanya di halaman pertama; kepala tabel tetap berulang. Bagian bawah (deskripsi masalah, catatan, tabel, total, tanda tangan) tetap seperti 6.6b. Tombol Cetak menunggu `decode()` semua gambar lembar sebelum `window.print()`. Pratinjau (bukan hasil cetak) menampilkan panel penegas "Identitas penerbit belum diisi" bila alamat Penerbit kosong. Identitas Penerbit hanya dari `TenantLetterhead`; telepon dan identitas Mitra dibaca saat cetak. Frame FigCraft belum digambar.)_ |
| SCR-G08 | Unggah PO ber-TTD | `po_upload` | Mengesahkan PO | Pola dokumen (ST-P5); area unggah scan; pratinjau; tombol Simpan (`save`); unggah tersedia selama PO berstatus Draft, **tanpa syarat sudah dicetak lewat sistem** (keputusan pemilik proyek 17 September 2026, U-68); akibat: status PO menjadi Terbit. Dialog (bukan halaman) di Detail PO (DA-7); menampilkan revisi sekarang dan centang wajib "berkas ini cetakan Revisi N" (Q3, `expected_revision` dibekukan saat dibuka); berkas ber-TTD TIDAK dapat diganti sesudah Terbit (Q4, tanpa tombol Ganti berkas); penolakan bisnis (aset dipinjam, hibah berjalan, status milik proses, Mitra) dibaca dari kunci galat `issue`, berkas tidak sah dari `signed_scan` (6.6a); tombol nonaktif beralasan dengan nomor aset penghalang (Q8) _(Diwujudkan 4 November 2026, 6.6b: dialog dengan isian berkas (pratinjau gambar; PDF hanya nama dan ukuran), centang wajib, persen unggah, tidak dapat ditutup selama mengunggah; galat `issue` dan `expected_revision` di kotak galat form, `signed_scan` di bawah isian berkas; berkas terlalu besar (413 sebelum aplikasi) dijawab pesan ukuran dengan dialog tetap terbuka; konflik (revisi basi, PO berubah) tampil sebagai toast dan dialog tetap terbuka dengan berkas dan centang utuh.)_ |
| SCR-G09 | Kelola Sesi Kerja Vendor | `vendor_session` | Menerbitkan akses vendor | Field nomor SPK dari vendor; tanggal sesi; tombol Buka Sesi (`open_session`) → menampilkan tautan + token; tombol Salin Tautan (`copy_link`); daftar sesi berjalan & selesai, **dengan umur sesi dan peringatan menjelang batas 60 hari** _(v2.0 — H-36, U-50)_; penutup tiap sesi selesai: petugas atau sistem (otomatis, atau PO dibatalkan); tombol Tutup Sesi (`close_session`); penegas bahwa token berakhir bersama sesi, dan sesi ditutup otomatis 60 hari setelah hari pertama pengerjaan (PRD-07). _(Diubah 24 Okt 2026 oleh keputusan pemilik, G-199; menggantikan "umur sesi = hari sejak aktivitas terakhir" dan "tanpa aktivitas 60 hari berturut-turut".)_ **Umur sesi dihitung dari hari pertama pengerjaan** (jam mulai pertama di sesi itu; sesi tanpa pengerjaan: dari saat dibuka), tidak mulai ulang oleh aktivitas; **peringatan "menjelang batas" tampil pada H-7** (7 hari sebelum batas), menutup catatan terbuka ambang peringatan. Status sesi dihitung saat dibaca (daftar ini ikut menulis penutupan sesi yang sudah lewat batas) _(**Amandemen 6 November 2026, checkpoint 6.7-dok, keputusan pemilik Q1-Q10 dan default arsitek DA-13-1..12, [ADR-0013](../adr/0013-akses-vendor.md); frame FigCraft belum digambar:** (1) **Diwujudkan sebagai tab "Sesi Kerja" di Detail PO** (SCR-G06; rencana 6.7c, default arsitek DA-13-4; kode layar SCR-G09 dipertahankan) dengan dialog Buka Sesi (nomor SPK; "tanggal sesi" = rencana tanggal kerja, **informasi saja**, tidak dipakai rumus 60 hari, DA-13-9); Buka hanya untuk PO berstatus **Terbit atau Dalam Pengerjaan** (DA-13-1), Draft dan status akhir nonaktif beralasan. (2) **Tautan dan token tampil SEKALI** kepada pembuka sesi, dengan tombol Salin Tautan; bentuk tautan `/portal/masuk#TOKEN` (fragmen, Q3); token tidak pernah dapat ditampilkan lagi. (3) Tombol **Terbitkan Ulang Tautan** pada sesi yang SAMA (Q5): token lama mati seketika, semua perangkat vendor keluar, umur sesi dan SPK tidak berubah, token baru tampil sekali; banyak perangkat vendor boleh memakai satu tautan (Q4). (4) Tutup Sesi dan Terbitkan Ulang Tautan memerlukan `vendor.work-session.open` DAN `maintenance.view` (DA-13-4); tanpa kapabilitas baru. (5) Penutup sesi selesai: petugas, otomatis, **PO dibatalkan**, atau **dikirim** (vendor menekan Kirim Hasil Sesi, Q2). (6) Satu sesi terbuka per PO; Buka Sesi nonaktif beralasan selama ada sesi terbuka. (7) Panel penegas "token berakhir bersama sesi" tidak lagi menyebut tanggal kedaluwarsa tersendiri (Q6) maupun aktivitas terakhir (Q7). (8) Kotak "sesi kerja berjalan" di SCR-G15 diisi dari data sesi (G-293 (e)).)_ _(**Diwujudkan 10 November 2026, checkpoint 6.7c, G-320 sampai G-324; frame FigCraft belum digambar (alat `figcraft-app` tidak tersedia di sesi ini):** (1) tab "Sesi Kerja" di Detail PO TERLIHAT HANYA bagi pemegang `vendor.work-session.open` + `maintenance.view` (Inventaris; Admin tidak, keputusan pemilik); daftar = SEMUA sesi PO, terbaru dulu, tanpa paginasi; tiap baris: Nomor SPK (teks), keadaan (Terbuka, Menjelang batas, Habis menunggu penutupan otomatis, atau Ditutup dengan alasan petugas / otomatis / PO dibatalkan / dikirim), rencana tanggal kerja, waktu dibuka, mulai bekerja, batas waktu dan sisa hari (semuanya dari server; klien tidak menghitung umur atau batas), waktu tutup. (2) Sesi H-7 memunculkan panel amber (warning, bukan error). (3) Dialog Buka (SPK wajib maksimal 100 karakter, rencana tanggal opsional lewat `DateField`) berganti ke fase hasil: tautan dan token tampil SEKALI, tombol Salin Tautan (cadangan pilih-teks dan pesan bila Clipboard API tidak ada), klik luar, Esc, dan tombol silang dinonaktifkan, hanya "Selesai" menutup; token hanya di state dialog dan tidak masuk storage, `history.state`, atau prop halaman. (4) Tutup Sesi (konfirmasi, bersifat akhir) dan Terbitkan Ulang Tautan (menjelaskan tautan lama mati dan semua perangkat vendor keluar; hasil token seperti Buka). (5) Aksi nonaktif beralasan (`aria-disabled` + alasan terlihat): Buka Sesi selama ada sesi berjalan atau status PO bukan Terbit/Dalam Pengerjaan; Tutup dan Terbitkan Ulang pada sesi yang sudah lewat batas tetapi belum tertulis tertutup. (6) Membuka Detail PO menulis penutupan `otomatis` sesi yang lewat batas (hanya bagi yang berhak atas bagian ini). (7) Dialog Batalkan PO (SCR-G15) mengisi baris "Sesi kerja berjalan" dengan "SPK ..." dari data sesi dan menambah catatan bahwa sesi ikut ditutup.)_ |
| SCR-G10 | Usulan Status Vendor | `vendor_proposal` | Menyetujui/menolak usulan | Daftar usulan: aset, status sekarang → status diusulkan, catatan vendor, foto sebelum & sesudah; tombol Setujui (`approve`) & Tolak (`reject`) per baris; catatan wajib; penegas bahwa data aset berubah hanya setelah persetujuan; penegas bahwa **usulan disetujui maupun ditolak menerbitkan baris Daftar Tindak Lanjut** (PRD-07 FR-15, BR-45) _(v2.0 — H-37, U-52)_; usulan yang menunggu tidak menerbitkan notifikasi _(**Amandemen 17 November 2026, 6.9c, Q5 = A:** diwujudkan sebagai TAB "Usulan Status" di Detail PO (SCR-G06), tanpa menu atau daftar lintas PO (ditunda ke 6.10 bersama G11); tab hanya bagi pemegang `vendor.status-proposal.approve` + `maintenance.view`, label memuat jumlah menunggu dari server; baris menunggu = status sekarang -> diusulkan + 'saat diusulkan', foto sebelum/sesudah dimuat malas, Setujui nonaktif beralasan bila terhalang; baris final manual 'Diputuskan oleh', ditolak otomatis saat Batal PO 'Pembatal PO' + 'Alasan pembatalan'; satu dialog Setujui/Tolak dengan catatan wajib yang menyebut bahwa catatan ikut tercatat di Riwayat Status aset dan bahwa satu baris Tindak Lanjut terbit; dialog menutup hanya bila baris menjadi final)_ |
| SCR-G11 | Daftar Tindak Lanjut | `follow_up` | Menuntaskan aset bermasalah dari usulan vendor | Tabel: aset, sumber usulan, **asal baris (usulan disetujui / usulan ditolak)** _(v2.0 — H-37)_, tanggal masuk, umur, status penanganan; tombol tindakan: Penghapusan (`dispose`) · Pemindahan (`move`) · Penggantian (`replace`); tombol Tutup (`close`) dengan catatan wajib; label sumber "Usulan Vendor" agar tidak tertukar dengan Temuan Audit _(**Amandemen 18 November 2026, 6.10b, G-342, Q-F1 = B:** halaman G11 = daftar lintas PO dengan filter (status terbuka bawaan, asal, aset, PO, tanggal WIB), label sumber 'Usulan Vendor' pada setiap baris, asal (disetujui, ditolak, ditolak otomatis saat Batal/Tutup PO), status saat diusulkan -> diusulkan, umur dalam hari dari server, urutan paling lama di atas, 25 baris per halaman dimuat tertunda; aksi baris terbuka: Tutup (dialog dengan catatan wajib maks 1000, tercatat atas nama penutup, tidak dapat dibuka ulang), Pindahkan (tautan ke Detail Aset, tidak menutup baris), Penghapusan dan Penggantian nonaktif beralasan 'Belum tersedia. Fitur ... menyusul.'; keadaan kosong: belum ada, semua ditangani, tersaring tanpa hasil; rincian catatan lewat tombol Rincian (desktop) atau langsung (kartu ponsel). Tugas Saya (SCR-B02): baris `follow_up` menaut ke G11 hanya bagi pemegang kapabilitas, Admin tanpa tautan (C51 OPEN). SCR-G06: `?tab=` pada alamat Detail PO membuka tab itu bila ada.)_ |
| SCR-G12 | Draft Konfirmasi Pemeliharaan | `maintenance_confirmation` | Menutup PO | Pola dokumen (ST-P5); pratinjau dokumen dengan kolom TTD Vendor, M&E, Sarpras; tombol Cetak (`print`); area unggah scan ber-TTD (`upload`) — Admin dan Inventaris (H-39) _(v2.0 — U-85)_; akibat unggah: status PO menjadi Ditutup _(**Amandemen 19 November 2026, 6.11b, G-345:** halaman cetak A4 lewat Policy `print` (hak lihat semua peran bermatriks), 404 sebelum Draft Konfirmasi terbit; Terbitkan (nama petugas M&E wajib maks 100, tercatat waktu dan pelaku) dilakukan dari header Detail PO pada status Selesai; tiga blok tanda tangan (Vendor, Petugas M&E, Sie Sarpras); unggah scan ber-TTD tidak dapat diganti, dengan centang wajib dan pemberitahuan N usulan menunggu akan ditolak otomatis)_ _(**Amandemen 29 November 2026, 6.11e, G-349:** dialog Unggah memuat kotak "Perbarui jadwal aset PO ini" (tidak dicentang bawaan; hanya bila ada aset yang akan dimajukan) dengan ringkasan "N dimajukan, M dilewati", per aset tenggat SEKARANG atau alasan dilewati (tanpa tenggat baru); bila jadwal berubah sejak dibuka, PO tidak ditutup, dialog tetap terbuka, daftar diperbarui, centang dikosongkan, dan catatan singkat tampil)_ |
| SCR-G13 | Pembayaran & Invoice PO | `po_payment` | Melacak sisi pembayaran | Status pembayaran (Belum Dibayar · Dibayar Sebagian · Lunas) _(v2.0 — H-38)_; tanggal; nominal; area unggah invoice vendor; tombol Catat Pembayaran (`record_payment`) — Admin, Inventaris, dan Bendahara (H-39) _(v2.0 — U-85)_; riwayat pembayaran _(Amandemen 25 November 2026, 6.11d, ROADMAP G-346 dan G-348: layar ini TIDAK menjadi halaman berdiri sendiri; diwujudkan sebagai TAB "Pembayaran" di Detail PO SCR-G06 (terlihat bagi pemegang `po.payment.view` + `maintenance.view`: Admin, Inventaris, Bendahara, Sie Sarpras, Sekretariat; Romo dan Auditor tanpa tab). Isi: ringkasan teks (status pembayaran, Total PO, Terbayar, Sisa tagihan; semua dari server, klien tidak menghitung), riwayat hanya-tambah terbaru di atas (tabel di desktop, kartu di ponsel; satu cabang `useIsMobileShell`), tombol Catat Pembayaran (hanya bagi `po.payment.record` + `maintenance.view`; nonaktif beralasan pada PO Draft atau Dibatalkan) yang membuka dialog (nominal, tanggal bayar, catatan opsional, invoice opsional; nominal ditolak bila melebihi sisa tagihan), tombol Batalkan per baris pembayaran yang belum dibatalkan (dialog dengan alasan wajib; koreksi = baris pembatalan baru, baris asal ditandai "Dibatalkan" dan baris koreksi "Pembatalan"; tanpa tombol ubah atau hapus, S-04), dan tautan Unduh invoice per baris. Pembatalan pembayaran boleh pada semua status kecuali Draft (Q-H1). Pembayaran dapat dicatat sejak PO Terbit, Dalam Pengerjaan, Selesai, dan Ditutup (Q-G8). Status pembayaran berupa teks biasa, bukan badge. Header SCR-G06 memuat baris "Pembayaran: {status}" bagi pemegang yang sama. Dialog Batalkan PO SCR-G15 memuat pemberitahuan "PO ini sudah punya pembayaran Rp x" bila terbayar > 0; pembatalan PO tidak ditolak (Q-H3).)_ |
| SCR-G14 | Hasil Crosscheck Sesi Vendor | `vendor_crosscheck` | Memeriksa kiriman vendor | Perbandingan jumlah aset di PO vs aset yang dituntaskan vendor; **per aset: kelengkapan data pemeliharaan, foto sebelum, dan foto sesudah** (BR-46) _(v2.0 — U-49)_; daftar aset dengan catatan URGENT (tak dapat diperbaiki); jam mulai & jam selesai per aset; jumlah yang belum sesuai adalah penyelesaian sebagian yang sah dan dilanjutkan dengan sesi kerja berikutnya (BR-47) _(v2.0 — U-48)_; tombol Terbitkan Draft Konfirmasi (`issue_confirmation`) → SCR-G12 — Admin dan Inventaris (H-39), aktif hanya bila jumlah sesuai _(**Amandemen 19 November 2026, 6.11b, G-345:** tab Crosscheck pada Detail PO (PO Dalam Pengerjaan, Selesai, Ditutup) berisi angka silang, per aset jam mulai/selesai, jumlah foto sebelum/sesudah, catatan pengerjaan, tidak dapat diperbaiki dan URGENT, tanpa foto; tombol Nyatakan Selesai nonaktif beralasan sampai crosscheck lolos dan tanpa sesi terbuka)_ |
| SCR-G15 | Konfirmasi Batalkan PO _(v2.0 — H-35, U-47)_ | `po_cancel` | Membatalkan PO dengan alasan tercatat | Pola Panel / Konfirmasi (ST-P9). Ringkasan PO: nomor, vendor, status, jumlah aset, sesi kerja yang sedang berjalan; field alasan pembatalan wajib; panel penegas akibat: status PO menjadi Dibatalkan; tombol Kembali (`back`) & Batalkan PO (`confirm`). Tersedia selama PO belum Selesai, Ditutup, atau Dibatalkan (PRD-07 FR-13: dibatalkan sebelum/selama pengerjaan). Nasib sesi kerja dan token yang masih berjalan saat PO dibatalkan belum ditetapkan PRD-07 — ~~catatan terbuka~~ _(dijawab 24 Okt 2026 oleh keputusan pemilik, G-200: sesi ditutup otomatis dengan penyebab "PO dibatalkan"; riwayat dan pekerjaan yang tercatat tetap ada)_. **Wewenang (menutup C38; 6.6a, 3 Nov 2026):** Admin, Inventaris, dan Sarpras lewat kapabilitas `po.cancel` yang SUDAH ada di seed (58 permission) dan `maintenance.view` (`PurchaseOrderPolicy::cancel`); alasan wajib, maksimal 1000 karakter, dibaca dari kunci galat `reason`; dialog di Detail PO (DA-7) _(Diwujudkan 4 November 2026, 6.6b: ringkasan nomor, Mitra, status, jumlah aset, dan "sesi kerja berjalan" tampil "—" sampai modul sesi lahir di 6.7; alasan wajib dengan penghitung 1000 karakter; tombol Batalkan terkunci selama alasan kosong atau hanya spasi.)_ _(**Amandemen 17 November 2026, 6.9c, Q-B3:** bila ada usulan status vendor yang menunggu, dialog memuat catatan netral ":count usulan status vendor yang menunggu akan ditolak otomatis. Setiap penolakan menerbitkan baris Daftar Tindak Lanjut."; angka dari server dan dibekukan saat dialog dibuka; tidak tampil bila 0 atau tidak berhak)_ |

## Grup H — Portal Vendor (di luar aplikasi utama)

Tanpa indikator tenant, menu, pemilih tenant, maupun pencarian (N-04, §0.2). Bahasa dan sumber teks: §0.3.

| ID | Nama Layar | Grup kunci | Tujuan | Elemen Fungsional |
|---|---|---|---|---|
| SCR-H01 | Masuk via Token | `vendor_entry` | Membuka sesi kerja vendor | Halaman polos tanpa navigasi aplikasi; nama vendor; nomor PO; tombol Masuk ke Sesi (`enter`); token yang sudah tidak berlaku diarahkan ke SCR-H07 _(**Amandemen 6 November 2026, checkpoint 6.7-dok, Q3, Q4, Q10, [ADR-0013](../adr/0013-akses-vendor.md) butir 8-10; frame FigCraft belum digambar:** alur masuk lewat FRAGMEN: halaman `/portal/masuk` membaca token dari `#TOKEN`, langsung menghapusnya dari alamat (`history.replaceState`), lalu mengirimnya lewat POST; server memeriksa dan mengalihkan ke layar ini (nama Mitra, nomor PO, tombol Masuk ke Sesi) dengan cookie portal sendiri (berlaku 12 jam sejak terakhir dipakai). Banyak perangkat boleh memakai satu tautan. Token cacat, tidak dikenal, atau tenant nonaktif dijawab halaman "token tidak berlaku" YANG SAMA (tanpa oracle); batas laju terlampaui = 429. Layar ini tanpa tombol Bantuan dan tanpa data tenant. **Diterapkan 9 November 2026, checkpoint 6.7b, issue #267 (G-316):** di 6.7b tombol Masuk ke Sesi tampil NONAKTIF beralasan (`aria-disabled`, alasan terlihat) sampai pengerjaan vendor dibangun di 6.8, tanpa rute placeholder; seluruh hasil penukaran dijawab 303 (kirim lalu alihkan).)_ |
| SCR-H02 | Ringkasan PO Vendor | `vendor_po` | Melihat lingkup pekerjaan | Nomor PO; daftar aset dalam PO beserta status pengerjaan (belum · sedang · selesai); penghitung progres; tombol Mulai Pengerjaan (`start_work`) → SCR-H03; tanpa akses ke aset lain dan tanpa data tenant _(**Amandemen 12 November 2026, checkpoint 6.8c, DA-6.8-1, Q-6.8-7, DA-6.8c-10; frame FigCraft digambar sesi utama:** daftar memuat SEMUA aset PO dengan keadaan berupa teks (Belum dimulai, Sedang dikerjakan, Selesai) dan penanda URGENT berupa teks + ikon netral (bukan `StatusBadge`, bukan amber); progres "x dari y aset selesai"; tautan ke SCR-H04 HANYA untuk baris Sedang dikerjakan atau Selesai (Mulai hanya dari SCR-H04 yang dicapai lewat SCR-H03); tautan sekunder "Kirim hasil" ke SCR-H06; label tombol utama menuju SCR-H03 adalah "Pindai aset" (keputusan arsitek 12 November 2026, review akhir 6.8c: "Mulai Pengerjaan" kembar dengan tombol Mulai di SCR-H04; pemilik diberi tahu).)_ |
| SCR-H03 | Scan QR Aset (Vendor) | `vendor_scan` | Menambahkan aset ke keranjang kerja | Pemindai kamera; keranjang aset; penolakan jelas bila aset tidak terdaftar di PO ini; **penolakan jelas bila kode yang terbaca bukan nomor aset** (misalnya QR ruangan), tanpa berpindah halaman (K-05) _(v2.0 — U-55)_ _(**Amandemen 12 November 2026, 6.8c, DA-6.8-1, Q3 = B, keputusan pemilik "tanpa pustaka QR baru":** tidak ada "keranjang" terpisah; "keranjang" adalah daftar baris Mulai/Selesai di SCR-H02. Aset yang belum dimulai membuka SCR-H04; aset yang sudah berjalan atau selesai tetap di layar ini dengan pemberitahuan dan tombol Buka. Kamera memakai `BarcodeDetector` bila ada, selain itu (iPhone/Safari umumnya) nomor aset diketik; isian ketik selalu tersedia. Kode dikirim apa adanya ke server; kode yang sama tidak dikirim ulang dalam 3 detik.)_ |
| SCR-H04 | Form Pengerjaan Aset | `vendor_work` | Mencatat pekerjaan per aset | Identitas aset; tombol Mulai (`start`, mencatat jam mulai); field data pemeliharaan; unggah foto SEBELUM dan SESUDAH _(Diamandemen 11 Nov 2026, 6.8a, Q-6.8-2: maksimal 10 + 10 per aset, Selesai nonaktif beralasan sampai minimal 1 + 1, tanpa hapus/ganti foto; foto selalu di-encode ulang menjadi JPEG di klien dan server)_; tombol Selesai (`finish`, mencatat jam selesai); kotak centang "Tidak dapat diperbaiki" + catatan URGENT _(**Amandemen 12 November 2026, 6.8c, Q-6.8-6, Q-6.8-7, Q4 = B:** "field data pemeliharaan" = catatan pengerjaan (opsional, maksimal 2000 karakter) dan kotak "Tidak dapat diperbaiki" dengan catatan URGENT wajib bila dicentang; tanpa Jenis Pekerjaan dan tanpa biaya. Selesai memakai dialog konfirmasi bahwa catatan dan foto tidak dapat diubah sesudahnya. Baris selesai beku: tanpa tombol aksi.)_ _(**Amandemen 17 November 2026, 6.9c, Q-D1 = A:** kalimat "Baris selesai beku: tanpa tombol aksi" dibaca "tanpa tombol TULIS"; tautan "Usulkan perubahan status" ke SCR-H05 tampil di tiga keadaan (belum dimulai, berjalan, selesai) dan nonaktif beralasan bila server menjawab `can.propose` false; hanya pindah layar; bila alasannya `proposal_pending` tampil tautan "Lihat usulan" ke SCR-H05 di samping teks alasan, tanpa tombol Usulkan nonaktif, MINOR-1 = B)_ |
| SCR-H05 | Usulkan Perubahan Status | `vendor_proposal_form` | Mengusulkan status aset induk | Dropdown status usulan; catatan; penegas bahwa usulan perlu persetujuan Inventaris; tombol Kirim Usulan (`submit`); Item Anak tidak dapat diusulkan — bagian ini tidak dirender _(**Amandemen 17 November 2026, 6.9c, Q-D2 = B:** keadaan: formulir (pilihan status bawaan peramban, catatan dengan penghitung, penegas netral), dialog konfirmasi sebelum kirim ("Usulan tidak dapat ditarik kembali; petugas Inventaris akan memutuskannya"), terkirim (panel status, formulir hilang), usulan menunggu (nama status, catatan, waktu; tanpa formulir), terhalang (alasan dari tabel klien), tanpa status yang dapat diusulkan, galat isian, konkurensi/jaringan dengan Coba lagi, 429 dengan hitung mundur; catatan dikirim apa adanya)_ |
| SCR-H06 | Kirim Hasil Sesi | `vendor_submit` | Menyerahkan pekerjaan | Ringkasan aset dikerjakan; daftar aset belum selesai; tombol Kirim (`submit`); hasil crosscheck ditampilkan — jumlah yang belum sesuai dilanjutkan di sesi kerja berikutnya (BR-47) _(**Amandemen 6 November 2026, checkpoint 6.7-dok, keputusan pemilik Q2, [ADR-0013](../adr/0013-akses-vendor.md) butir 6; frame FigCraft belum digambar:** tombol Kirim **MENUTUP sesi** dengan penyebab `dikirim`; hasil kiriman beku dan sesi tidak dapat dibuka ulang. Sisa pekerjaan dilanjutkan di **sesi BARU** yang dibuka petugas (boleh nomor SPK yang sama, Q8), bukan di sesi yang sama. Dialog konfirmasi sebelum Kirim wajib menyatakan bahwa sesi akan ditutup. Ini mengamandemen G-199 butir 6 dan teks SCR-H07; menutup C48.)_ _(**Amandemen 12 November 2026, 6.8c, Q5 = A:** layar memuat daftar aset yang masih berjalan (bertaut ke SCR-H04) dan jumlah yang belum dimulai dengan tautan ke SCR-H02, bukan daftar per aset belum selesai; hasil crosscheck tampil hanya dari respons Kirim (state lokal halaman), tanpa tautan lain.)_ |
| SCR-H07 | Sesi Berakhir | `vendor_session_ended` | Menutup akses | Pola Halaman Pesan (ST-P8) _(v2.0 — H-6, H-40)_; pesan dibedakan menurut penyebab: sesi ditutup petugas · sesi ditutup otomatis karena melewati 60 hari sejak hari pertama pengerjaan (~~60 hari tanpa aktivitas~~ digantikan 24 Okt 2026, G-199) · sesi ditutup karena PO dibatalkan (G-200) · token tidak berlaku _(v2.0 — H-36, U-50)_; tanpa tautan masuk kembali _(**Amandemen 6 November 2026, checkpoint 6.7-dok, [ADR-0013](../adr/0013-akses-vendor.md) butir 5, 6, 10; frame FigCraft belum digambar:** varian ditambah dan dirapikan: (a) **sesi sudah dikirim** (`dikirim`, Q2): hasil sudah diterima, minta petugas membuka sesi baru bila masih ada pekerjaan; (b) **ditutup otomatis**: dua kalimat menurut keadaan, "60 hari sejak pengerjaan pertama" bila sudah ada pengerjaan, atau "60 hari sejak sesi dibuka" bila BELUM ada pengerjaan; (c) **ditutup petugas**; (d) **PO dibatalkan**; (e) **token tidak berlaku** (token diterbitkan ulang, cacat, tidak dikenal, atau tenant nonaktif): halaman SAMA persis tanpa membocorkan penyebab. Varian (a) sampai (d) hanya terlihat oleh pemegang token asli. **Diputuskan 6 Nov 2026 (default arsitek DA-13-13, belum dikonfirmasi pemilik):** pemegang cookie dari token lama sesudah Terbitkan Ulang melihat varian (e) "token tidak berlaku"; request tanpa cookie, cookie habis (12 jam, Q10), atau cookie rusak mendapat halaman netral SATU "Buka kembali tautan dari petugas", BUKAN varian (e). PO yang sudah Selesai/Ditutup selagi sesi terbuka juga menolak sesi dengan varian (e). **Diterapkan 9 November 2026, checkpoint 6.7b (G-316):** SEMUA varian SCR-H07, termasuk halaman netral, berstatus HTTP 403, tanpa tautan dan tanpa tombol; galat portal lain (400/403/404/405/413/419/429/500/503) memakai halaman galat portal, bukan SCR-A06/A07.)_ |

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
| SCR-L09 | Master Mitra | `master_partner` | Mengelola vendor & supplier | Panel penegas jangkauan (seluruh tenant) dan pembatasan: hanya dapat dikelola Admin tenant SY (BR-152); tabel: nama perusahaan, peran (Supplier/Vendor/Keduanya), kategori pengerjaan, nomor rekening, kontak PIC, alamat; form dengan autocomplete pada Kategori Pengerjaan; Kategori Pengerjaan wajib hanya bila berperan Vendor; penegas bahwa hanya Mitra berperan Vendor yang memperoleh sesi kerja dan token; tombol Tambah (`add`) _(Amandemen 5 November 2026, 6.6c, G-294: kolom tabel dan isian **Telepon** (opsional, maks 30 karakter) ditambahkan setelah Kontak PIC; dialog "Tambah Mitra" di wizard aset TIDAK memuat isian telepon. Frame FigCraft belum digambar.)_ |
| SCR-L10 | Master Donatur | `master_donor` | Mengelola donatur | Panel penegas jangkauan (seluruh tenant); **penyaringan tampilan: tenant SY melihat seluruh donatur; Kapel dan Stasi hanya donatur yang pernah menyumbang ke tenant mereka, dengan keterangan bahwa daftarnya disaring** (BR-151) _(v2.0 — U-64)_; tabel: nama (wajib), nomor telepon, alamat; tombol Tambah (`add`); penegas bahwa donasi anonim diperbolehkan dan pengisian donatur pada aset boleh dikosongkan |
| SCR-L11 | Master Peminjam | `master_borrower` | Mengelola peminjam | Panel penegas jangkauan (tenant aktif); tabel: nama, instansi/paroki asal, nomor telepon, alamat — seluruhnya wajib; memuat entri "Internal — Tenant [Kode]" untuk pinjam antar tenant (BR-155) _(v2.0 — H-31)_; tombol Tambah (`add`) _(Diperbarui 11 Oktober 2026, checkpoint 5.4b, G-138 -- default arsitek, belum dikonfirmasi pemilik: label kolom pemakaian "Jml. Pemakaian" menjadi "Peminjaman Berjalan", karena angkanya kini hanya peminjaman terbuka. Telepon dan alamat Peminjam hanya tampil di layar master ini, tidak di layar peminjaman mana pun.)_ _(Diwujudkan 12 Oktober 2026, checkpoint 5.5b, G-164, G-169 butir 10, G-170 -- default arsitek, belum dikonfirmasi pemilik: dialog Tambah/Ubah memuat isian "Tenant sasaran (Peminjam Internal)" (pilihan tenant aktif selain tenant aktif + "Bukan Internal") HANYA bagi pemegang `master.other.manage` (`tenant_options` null = tidak dirender). Nilai yang sedang terpasang SELALU ada di pilihan walau tenantnya nonaktif (berlabel "nonaktif"), karena form memakai `defaultValue`; tanpa itu penanda tercabut diam-diam. Galat aturan 5.5a tampil pada kolom itu. Tabel menandai Peminjam Internal dengan teks "Internal · {Kode}".)_ |
| SCR-L12 | Referensi Kelompok Pajak | `master_tax_group` | Melihat acuan masa manfaat pajak | Tabel kelompok pajak dan masa manfaatnya; **penanda Review Kelompok Pajak tampil baca saja** bagi selain Admin, dengan kategori yang belum ditinjau ditandai; yang menyalakan penanda tetap Admin _(v2.0 — D-10, U-62)_; baca saja bagi selain Admin |
| SCR-L13 | Master Kata Kunci Barang Habis Pakai | `master_consumable_keyword` | Menyiapkan peringatan lunak | Tabel kata kunci; aktif/nonaktif; tombol Tambah (`add`); penegas bahwa sistem memberi peringatan, bukan larangan |
| SCR-L14 | Master Divisi Pengelola | `master_division` | Mengelola divisi per tenant | Panel penegas jangkauan (tenant aktif); tabel nama divisi; aktif/nonaktif; tombol Tambah (`add`); keterangan bahwa tenant JP hanya memiliki dua divisi (Liturgi dan Admin) |
| SCR-L15 | Master Lokasi Utama | `master_location` | Mengelola pengelompokan lokasi | Tabel **tenant aktif saja**: kode 2 digit, nama (sejalan dengan SCR-E01, keputusan H-27); penegas bahwa kode bersifat global lintas tenant dan memakai kelipatan sepuluh (BR-162), sehingga kode yang sudah dipakai tenant lain ditolak saat disimpan; tombol Tambah (`add`) |
| SCR-L16 | Master Jenis Pekerjaan | `master_work_type` | Mengelola pilihan jenis pekerjaan pemeliharaan per tenant | Panel penegas jangkauan (tenant aktif); tabel: nama jenis pekerjaan, aktif/nonaktif, jumlah pemakaian (tenant aktif saja; bernilai 0 sampai pencatatan pemeliharaan 6.3 memakainya); tombol Tambah (`add`); keterangan bahwa jenis pekerjaan dipakai sebagai pilihan saat mencatat pemeliharaan (BR-06). Hanya Admin (`master.other.manage`). _(Ditambahkan 26 Oktober 2026, checkpoint 6.2b, C43, ROADMAP G-229; diwujudkan dengan pola Master Divisi SCR-L14, belum ada frame Figma.)_ |

## Grup M — Pengguna & Akses

Seluruh grup ini memakai pengecualian tertulis atas K-01 (§0.1) _(v2.0 — H-46, U-75)_. Tabel bersama hanya ditulis Admin; pelaku, tenant asal, dan waktu tampil di riwayat (PRD-10 § Batasan) _(v2.0 — U-76)_.

| ID | Nama Layar | Grup kunci | Tujuan | Elemen Fungsional |
|---|---|---|---|---|
| SCR-M01 | Daftar Pengguna | `users` | Menelusuri akun | Tabel **seluruh akun**: nama, email, aktif/nonaktif; ringkasan role **hanya di tenant tempat Admin itu sendiri memegang role Admin**; filter aktif; pencarian; tombol Tambah Pengguna (`create`) → SCR-M02; tidak ada tombol Hapus; **klik baris → SCR-M05** _(v2.0 — H-43, U-72)_ |
| SCR-M02 | Form Pengguna | `user_form` | Membuat/mengubah akun | Field nama, email (unik di seluruh sistem), kata sandi sementara (hanya saat membuat akun, diisi Admin) _(baru 24 Sep 2026 — K-4, PRD-10)_, saklar aktif; penegas bahwa akun baru belum memiliki akses ke tenant mana pun sampai diberi role; penegas bahwa pengguna wajib mengganti kata sandi sementara saat masuk pertama _(baru 24 Sep 2026 — K-4)_; penegas bahwa perubahan nama dan email dicatat riwayatnya (PRD-10) _(v2.0 — H-16)_; tombol Simpan (`save`) |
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

Empat belas alur berikut menentukan bentuk layar. **Setiap langkah di dalam sistem menyebut ID layar**; langkah yang terjadi di luar sistem (tanda tangan fisik, pengiriman tautan) ditandai "di luar sistem" _(v2.0 — U-90)_. §6 tidak mengklaim memuat setiap layar (keputusan G-7).

## UF-01 — Masuk & Memilih Tenant _(v2.0 — G-1, U-04)_

```
SCR-A01 Login
 ├─ lupa kata sandi → SCR-A08 → tautan email (di luar sistem) → SCR-A09 → SCR-A01
 └─ berhasil → SCR-A02 Pemilihan Tenant   ← selalu, termasuk pengguna yang hanya punya satu tenant
      ├─ tidak punya role di tenant mana pun → pesan hubungi Admin + Keluar
      └─ pilih tenant → SCR-B01 Dashboard (tenant tersebut)

Berpindah tenant di tengah sesi:
Indikator tenant (bilah atas) → SCR-A03 → dialog konfirmasi → SCR-B01 Dashboard tenant baru
```

Aturan mengikat: tidak ada layar gabungan; setelah berpindah, seluruh data dan seluruh menu mengikuti tenant baru; draft aset tetap tersimpan (N-02).

## UF-02 — Mencatat Aset Tunggal sampai Terbit QR

```
SCR-C01 → tombol Catat Aset Baru → SCR-C04
 1. Unggah invoice (opsional) → SCR-C07 OCR → SCR-C08 Pemilahan item
      └─ OCR gagal → form kosong, isi manual
 2. Data barang  (Kategori → Sub-kategori → Jenis Barang; dialog Tambah Jenis Barang bila berwenang;
                  tanggal perolehan lengkap; custom field muncul otomatis)
 3. Nilai        (harga + biaya lain-lain; umur ekonomis & kelompok pajak terisi otomatis)
 4. Foto         (mengikuti saklar Wajib Foto kategori)
 5. Tinjau
      ├─ Simpan sebagai Draft → SCR-C02  (belum bernomor, belum ber-QR; muncul di SCR-B02 bila menggantung)
      └─ Finalkan → SCR-C09 → nomor terbit + QR terbit + status awal "Baik"
                        └─ SCR-C10 Cetak Stiker
```

## UF-03 — Input Massal

```
SCR-C05 → data induk sama seperti UF-02 → jumlah unit (maks. 100 per penyimpanan)
 → tabel rincian per unit (nomor seri & ruangan boleh berbeda)
 → pratinjau pembagian biaya lain-lain (sisa pembulatan dibebankan pada unit pertama)
 → Finalkan → N nomor aset terbit sekaligus → SCR-C10
```

## UF-04 — Impor Excel (Admin)

```
SCR-C06
 1. Unduh templat → unggah berkas
 2. Pemetaan kolom
 3. Hasil validasi → baris lolos | baris gagal + alasan
      └─ baris gagal TIDAK dipaksa masuk; dapat diunduh untuk diperbaiki
 4. Konfirmasi → baris lolos masuk; aset tanpa foto menyandang kondisi "Hasil Impor — Foto Belum Lengkap";
                 tanggal perolehan boleh tahun saja
```

## UF-05 — Pemindahan Permanen

```
Titik masuk: menu Pemindahan  ATAU  SCR-C03 tombol Pindahkan  ATAU  SCR-D02 tombol Pindahkan Aset
 → SCR-F02
 1. Pilih aset (scan QR / cari)
 2. Pilih ruangan tujuan  (ruangan nonaktif & dibuang tidak muncul)
 3. Pilih alasan dari master
 4. Pemeriksaan larangan
      ├─ aset dalam PO aktif              → DITOLAK
      └─ aset berpenanda mengunci_transaksi → DITOLAK (misalnya Dalam Proses Penghapusan)
 5. Periode audit sedang berjalan? → dialog konfirmasi di SCR-F02 → pemindahan diberi penanda
 6. Simpan → lokasi diperbarui · riwayat tercatat di SCR-F01 · Item Anak Tipe B ikut pindah · divisi tetap

Koreksi: SCR-F01 tombol Koreksi pada baris → SCR-F09 → baris pembatalan terbit
```

## UF-06 — Peminjaman & Pengembalian _(v2.0 — H-31, U-43)_

```
SCR-C03 tombol Pinjamkan  →  SCR-F04
 → pilih Peminjam dari master (termasuk "Internal — Tenant [Kode]" untuk pinjam antar tenant)
 → tanggal rencana kembali
 → aset menyandang kondisi "Sedang Dipinjamkan"; LOKASI TIDAK BERUBAH
 → bila peminjam Internal: catatan Buku Perpindahan jenis Pinjam terbit (SCR-F11); konfirmasi ke tenant tujuan di luar sistem
 → lewat tenggat: notifikasi (SCR-N03) + tampil terlambat di SCR-F05 (varian terlambat)

SCR-F05 tombol Catat Pengembalian → SCR-F06 → catatan peminjaman ditutup
 └─ pinjam antar tenant: catatan Buku berlanjut Dikembalikan → Selesai
```

## UF-07 — Hibah Antar Tenant _(v2.0 — H-30, H-33, U-90)_

```
Tenant asal:
SCR-F08
 1. Pilih aset (penanda mengunci_transaksi tidak menghalangi)
 2. Pilih tenant tujuan
 3. Tinjau akibat
 4. Terbitkan BA Hibah draft → aset menyandang kondisi "Dalam Proses Hibah Antar Tenant";
    catatan Buku Perpindahan: Diajukan
 → SCR-F12 Cetak BA → TTD fisik Inventaris & Sarpras tenant asal + Romo (di luar sistem) → scan
 → SCR-F12 Unggah BA final → catatan Buku: Ditutup di Asal; aset asal berstatus "Dihibahkan" SAAT ITU (kondisi "Dalam Proses Hibah Antar Tenant" tetap sampai Selesai)
   (batal hanya selama Diajukan → catatan Dibatalkan, tetap terlihat di kedua tenant)

Tenant tujuan:
SCR-F13 Terima Hibah → pilih catatan → SCR-C04 (data hibah terisi; lengkapi lokasi, divisi, field lain)
 → SCR-C09 Finalkan → nomor baru terbit, tertaut ke nomor lama
 → catatan Buku: Terbit di Tujuan → Selesai; kondisi "Dalam Proses" aset asal hilang
 → riwayat lama tetap di tenant asal

Draf sudah dibuka tetapi belum difinalkan (Ditutup di Asal + draf terbuka + belum Selesai) → catatan Tertahan, tampil di SCR-F11 dan SCR-B01 kedua tenant (tiap tenant sisinya sendiri)
_(Diselaraskan 13 Oktober 2026 (keputusan pemilik 12 Oktober 2026, ADR-0012) dan keputusan pemilik G-168/G-171. Diwujudkan 5.6 PR-1 (13 Oktober 2026): lihat catatan pada SCR-F08, F12, F11, C03, C01, dan D01.)_
```

## UF-08 — Pemeliharaan Rutin dengan Vendor (Jalur A) _(v2.0 — H-35, U-47)_

```
SCR-G01 Rekomendasi → pilih aset → SCR-G04 Buat PO Rutin  (status: Draft)
 → SCR-G07 Cetak PO → TTD fisik Sarpras & Romo (di luar sistem) → scan
 → SCR-G08 Unggah → status: Terbit
 → SCR-G09 Buka Sesi Kerja (catat nomor SPK) → token terbit (tampil SEKALI) → tautan dikirim ke vendor (di luar sistem)
 → [Portal Vendor: UF-09] → vendor menekan Mulai pada aset pertama → status otomatis: Dalam Pengerjaan (tampil di SCR-G06) _(diamandemen 6 Nov 2026, Q1, ADR-0013 butir 19: semula "memulai sesi pertama"; membuka tautan atau Kirim bukan pemicu)_
 → vendor Kirim Hasil Sesi → sesi ditutup (penyebab "dikirim", Q2)
 → SCR-G14 Crosscheck
      ├─ jumlah belum sesuai → penyelesaian sebagian, PO tetap terbuka → sesi kerja BARU (SCR-G09; sesi yang sudah dikirim tidak dibuka ulang, SPK boleh sama)
      └─ jumlah sesuai & lolos → status otomatis: Selesai
 → SCR-G14 Terbitkan Draft Konfirmasi → SCR-G12 → cetak → TTD Vendor, M&E, Sarpras (di luar sistem) → scan
 → SCR-G12 Unggah → status: Ditutup
 → SCR-G13 Catat Pembayaran (Belum Dibayar → Dibayar Sebagian → Lunas)
   (amandemen 25 Nov 2026, 6.11d, Q-G8: Catat Pembayaran dapat dilakukan SEJAK PO Terbit (tab Pembayaran di SCR-G06), tidak menunggu Ditutup; koreksi lewat Batalkan Pembayaran pada semua status kecuali Draft)

Pembatalan: SCR-G06 tombol Batalkan PO → SCR-G15 (alasan wajib) → status: Dibatalkan
Sesi melewati 60 hari sejak hari pertama pengerjaan → ditutup otomatis, token nonaktif (SCR-G09 mencatat penutupnya) _(diubah 24 Okt 2026, G-199; semula "tanpa aktivitas 60 hari")_
```

## UF-09 — Sesi Kerja Vendor (Portal Vendor)

```
Tautan `/portal/masuk#TOKEN` → (token dibaca dari fragmen, dihapus dari alamat, dikirim lewat POST) → SCR-H01 → SCR-H02 Ringkasan PO _(diamandemen 6 Nov 2026, Q3, ADR-0013 butir 8)_
 → SCR-H03 Scan QR aset  (aset di luar PO ditolak; kode yang bukan nomor aset ditolak)
 → SCR-H04 Mulai Pengerjaan → jam mulai tercatat (Mulai pada aset pertama = hari pertama pengerjaan dan pemicu PO Dalam Pengerjaan, Q1) → isi data → foto SEBELUM → foto SESUDAH
      → aset tak dapat diperbaiki: centang + catatan URGENT
      → Selesai → jam selesai tercatat
 → SCR-H05 Usulkan perubahan status aset induk (opsional; Item Anak tidak tersedia)
 → SCR-H06 Kirim → sesi ditutup (penyebab "dikirim", Q2) → hasil crosscheck di respons Kirim itu sendiri (muat ulang = SCR-H07 "sudah dikirim")
 → SCR-H07 Sesi Berakhir (dikirim · ditutup petugas · ditutup otomatis · PO dibatalkan · token tidak berlaku)
```

## UF-10 — Usulan Status Vendor → Tindak Lanjut _(v2.0 — H-37, U-52)_

```
SCR-G10 Usulan Status Vendor  (hanya Inventaris)
 ├─ Setujui → status aset berubah     → baris terbit di SCR-G11 (asal: disetujui)
 └─ Tolak   → status aset TIDAK berubah → baris terbit di SCR-G11 (asal: ditolak)

SCR-G11 → tindakan nyata: Penghapusan (UF-12, SCR-J01) / Pemindahan (UF-05, SCR-F02) / Penggantian (SCR-J05)
 → Tutup dengan catatan wajib
```

## UF-11 — Stock Opname Satu Periode _(v2.0 — D-7, U-56, U-57, U-59)_

```
SCR-I01 → SCR-I02 Buka Periode (Admin/Inventaris) → pilih ruangan wajib
 → SCR-I04 → SCR-I05 Sesi Audit Ruangan (Auditor, Admin, Inventaris)
      ├─ scan aset cocok                          → tidak menghasilkan temuan
      ├─ scan aset milik ruangan lain             → SCR-I15 → temuan (lokasi TIDAK diubah)
      ├─ aset tidak ditemukan                     → SCR-I09 penandaan MANUAL → temuan
      ├─ kondisi berbeda                          → temuan dicatat DULU; tombol Ubah Status di SCR-I05 terbuka setelahnya
      ├─ SCR-I06 selisih komponen Tipe B          → temuan
      ├─ SCR-I07 kewajiban Tipe A menyimpang      → temuan
      ├─ SCR-I08 karakteristik ruangan tidak sesuai → temuan (auditor tidak mengubah data)
      └─ barang fisik tidak terdaftar             → SCR-I16 → temuan (tidak langsung didaftarkan sebagai aset)
    Pengecualian dari kewajiban scan: aset berstatus keluar; aset dalam PO aktif (keberadaannya tetap ditampilkan)
    Aset sedang dipinjamkan: BUKAN pengecualian — tampil di daftar utama dan WAJIB ditandai auditor
    Temuan bertentangan atas satu aset → digabung otomatis menjadi satu baris di SCR-I11
 → SCR-I10 Tutup Sesi (manual; boleh digantung dan dilanjutkan dari SCR-B02)
 → SCR-I11/I12 Inventaris menindak & menutup temuan
 → SCR-I13 Tutup Periode  (terkunci sampai seluruh prasyarat terpenuhi)
 → SCR-I14 BA Rekap → cetak → TTD Auditor, Inventaris, Romo (di luar sistem) → scan → unggah
```

## UF-12 — Penghapusan Aset

```
SCR-C03 tombol Hapus  ATAU  SCR-G11 tindakan Penghapusan
 → SCR-J01 Catat Penghapusan → status "Dalam Proses Penghapusan"
      (aset TETAP disusutkan; aset TIDAK dapat dipindahkan; penanda mengunci_transaksi tidak menghalangi pencatatan)
 → SCR-J02 → SCR-J03 Cetak BA draft → status BA: Dicetak
 → TTD Pelaksana, Inventaris, Sarpras, Romo (di luar sistem) → scan
 → SCR-J04 Unggah BA final → status "Dihapus" → terbit baris penghentian penyusutan: sisa nilai buku, tanggal, nomor BA
```

## UF-13 — Scan QR di Lapangan _(v2.0 — H-26, U-33)_

```
Tombol SCAN (menu bawah ponsel) → pemindai
 ├─ kode berpola NOMOR ASET  → SCR-D01 kartu aset + aksi kontekstual
 ├─ kode berpola URL RUANGAN → periksa login → periksa tenant → SCR-D02 Halaman QR Ruangan
 │                               → Tambah Aset / Pindahkan Aset / Mulai Audit (ditekan sengaja)
 └─ kode lain                → pesan "kode tidak dikenali" di pemindai

Komputer tanpa kamera: menu Scan → SCR-D01 → ketik nomor aset
```

## UF-14 — Membuat Pengguna & Memberi Akses _(v2.0 — H-43, H-45, H-46)_

```
SCR-M01 → SCR-M02 buat akun (nama, email, aktif) → akun belum punya akses ke tenant mana pun
 → SCR-M03 tambah baris pengguna–tenant–role
      (hanya tenant tempat Admin memegang role Admin; satu baris per tenant;
       pengguna yang sudah punya role di tenant itu → galat, arahkan ke Ganti Role)
 → pengguna login → SCR-A02 melihat hanya tenant yang punya baris role

Riwayat & perubahan: SCR-M01 klik baris → SCR-M05 Detail Pengguna
 → Ganti Role (dialog per baris) → riwayat mencatat "diganti"

Pencabutan: SCR-M04
 → cabut satu role (tenant lain tidak terpengaruh)            → riwayat "dicabut"
 → nonaktifkan akun (seluruh akses hilang, akun tidak dihapus) → hanya bila Admin di seluruh tenant pengguna
 → aktifkan kembali                                          → riwayat "diaktifkan kembali"
```

---

# 7. Role → Screen Access Mapping

Tabel ini **dibangkitkan dari PRD-10**: matriks kewenangan (tindakan) dan tabel Kapabilitas Lihat per Modul _(v2.0 — G-9, U-89)_. Setiap perubahan PRD-10 berarti tabel ini dibangkitkan ulang, bukan disunting tangan. Seluruh baris berlaku dalam lingkup satu tenant aktif; pengecualian hanya yang tertulis di §0.1. Grup H tidak tercantum (AC-01).

**Cara membaca** _(v2.0 — D-8, U-58)_:

| Nilai | Arti | Kapan diberikan |
|---|---|---|
| ✓ | Layar dirender. Tombol di dalamnya disaring per kapabilitas tindakan; tombol yang terhalang aturan bisnis tampil nonaktif beserta alasannya (S-01) | Role memegang minimal satu kapabilitas tindakan yang dilayani layar itu |
| L | Layar dirender tanpa tombol yang mengubah data | Role memegang kapabilitas lihat modulnya, atau wewenang tanda tangan fisik atas dokumen yang ditampilkan layar itu (AC-02) |
| — | Layar dan menunya tidak dirender; akses langsung lewat URL berakhir di SCR-A06 | Selain kedua keadaan di atas |

Tombol Cetak dan Unduh tidak membuat sebuah nilai menjadi ✓: keduanya tersedia bagi setiap role yang dapat melihat layar, karena baris "Export Laporan" berlaku bagi ketujuh role. Layar akses dasar (Grup A dan Pusat Notifikasi) berlaku bagi setiap pengguna yang masuk.

Tanda **†** menandai nilai yang menunggu penambahan di PRD-10 (AC-08).
| ID | Layar | Admin | Inventaris | Sarpras | Bendahara | Sekretariat | Romo | Auditor |
|---|---|---|---|---|---|---|---|---|
| SCR-A01 | Login | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| SCR-A02 | Pemilihan Tenant | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| SCR-A03 | Tenant Switcher | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| SCR-A04 | Profil Pengguna | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| SCR-A05 | Ubah Kata Sandi | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| SCR-A06 | Tanpa Wewenang (403) | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| SCR-A07 | Tidak Ditemukan (404) | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| SCR-A08 | Lupa Kata Sandi | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| SCR-A09 | Atur Ulang Kata Sandi | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| SCR-A10 | Konfirmasi Kata Sandi | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| SCR-B01 | Dashboard Tenant Aktif | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| SCR-B02 | Tugas Saya | ✓ | ✓ | ✓ | — | — | — | ✓ |
| SCR-C01 | Daftar Aset | ✓ | ✓ | ✓ | L | L | L | L |
| SCR-C02 | Daftar Draft Aset | ✓ | ✓ | ✓ | — | — | — | — |
| SCR-C03 | Detail Aset | ✓ | ✓ | ✓ | L | L | L | L |
| SCR-C04 | Catat Aset — Input Tunggal | ✓ | ✓ | ✓ | — | — | — | — |
| SCR-C05 | Catat Aset — Input Massal | ✓ | ✓ | ✓ | — | — | — | — |
| SCR-C06 | Impor Excel | ✓ | — | — | — | — | — | — |
| SCR-C07 | Unggah Invoice & Hasil OCR | ✓ | ✓ | ✓ | — | — | — | — |
| SCR-C08 | Pemilahan Item Invoice | ✓ | ✓ | ✓ | — | — | — | — |
| SCR-C09 | Konfirmasi Finalisasi | ✓ | ✓ | ✓ | — | — | — | — |
| SCR-C10 | Cetak Stiker QR | ✓ | ✓ | ✓ | — | — | — | — |
| SCR-C11 | Edit Aset | ✓ | ✓ | ✓ | — | — | — | — |
| SCR-C12 | Item Anak Tipe A | ✓ | ✓ | ✓ | L | L | L | L |
| SCR-C13 | Item Anak Tipe B | ✓ | ✓ | ✓ | L | L | L | L |
| SCR-C14 | Riwayat Status Aset | L | L | L | L | L | L | L |
| SCR-C15 | Jadwal Pemeliharaan Aset | ✓ | ✓ | ✓ | L | L | L | — |
| SCR-C16 | Ubah Status Aset (di luar audit) | ✓ | ✓ | ✓ | — | — | — | — |
| SCR-D01 | Pemindai QR Aset | ✓ | ✓ | ✓ | — | — | — | ✓ |
| SCR-D02 | Halaman QR Ruangan | ✓ | ✓ | ✓ | L | L | L | ✓ |
| SCR-E01 | Daftar Lokasi Utama | L | L | L | L | L | L | L |
| SCR-E02 | Daftar Ruangan | ✓ | L | L | L | L | L | L |
| SCR-E03 | Detail Ruangan | ✓ | ✓ | ✓ | L | L | L | ✓ |
| SCR-E04 | Form Ruangan | ✓ | — | — | — | — | — | — |
| SCR-E05 | Kelola Karakteristik Ruangan | ✓ | ✓ | ✓ | — | — | — | — |
| SCR-E06 | Riwayat Perubahan Ruangan | L | L | L | L | L | L | L |
| SCR-E07 | QR Ruangan | L | L | L | L | L | L | L |
| SCR-F01 | Riwayat Pemindahan | ✓ | ✓ | ✓ | L | L | L | L |
| SCR-F02 | Pemindahan Permanen | ✓ | ✓ | ✓ | — | — | — | — |
| SCR-F03 | Pemindahan Massal | ✓ | ✓ | ✓ | — | — | — | — |
| SCR-F04 | Catat Peminjaman | ✓ | ✓ | ✓ | — | — | — | — |
| SCR-F05 | Daftar Peminjaman Aktif | ✓ | ✓ | ✓ | L | L | L | L |
| SCR-F06 | Catat Pengembalian | ✓ | ✓ | ✓ | — | — | — | — |
| SCR-F08 | Hibah Antar Tenant | ✓ | ✓ | — | — | — | — | — |
| SCR-F09 | Koreksi Pemindahan | ✓ | ✓ | ✓ | — | — | — | — |
| SCR-F11 | Buku Perpindahan Antar Tenant † | L | L | L | L | L | L | L |
| SCR-F12 | Cetak & Unggah BA Hibah | ✓ | ✓ | L | — | — | L | — |
| SCR-F13 | Terima Hibah | ✓ | ✓ | ✓ | — | — | — | — |
| SCR-G01 | Rekomendasi Pemeliharaan Rutin | ✓ | ✓ | ✓ | L | L | L | — |
| SCR-G02 | Catat Pemeliharaan Tanpa Vendor | ✓ | ✓ | ✓ | — | — | — | — |
| SCR-G03 | Daftar PO | ✓ | ✓ | ✓ | L | L | L | — |
| SCR-G04 | Buat PO Rutin | ✓ | ✓ | ✓ | — | — | — | — |
| SCR-G05 | Buat PO Insidental | ✓ | ✓ | ✓ | — | — | — | — |
| SCR-G06 | Detail PO † | ✓ | ✓ | ✓ | L | L | L | — |
| SCR-G07 | Cetak Purchase Order | ✓ | ✓ | ✓ | L | L | L | — |
| SCR-G08 | Unggah PO ber-TTD | ✓ | ✓ | — | — | — | — | — |
| SCR-G09 | Kelola Sesi Kerja Vendor | — | ✓ | — | — | — | — | — |
| SCR-G10 | Usulan Status Vendor | — | ✓ | — | — | — | — | — |
| SCR-G11 | Daftar Tindak Lanjut | — | ✓ | — | — | — | — | — |
| SCR-G12 | Draft Konfirmasi Pemeliharaan | ✓ | ✓ | L | L | L | L | — |
| SCR-G13 | Pembayaran & Invoice PO | ✓ | ✓ | L | ✓ | L | — | — |
| SCR-G14 | Hasil Crosscheck Sesi Vendor | ✓ | ✓ | L | — | — | — | — |
| SCR-G15 | Konfirmasi Batalkan PO † | ✓ | ✓ | ✓ | — | — | — | — |
| SCR-I01 | Daftar Periode Stock Opname | ✓ | ✓ | L | L | L | L | L |
| SCR-I02 | Buka Periode Stock Opname | ✓ | ✓ | — | — | — | — | — |
| SCR-I03 | Detail & Progres Periode | ✓ | ✓ | L | L | L | L | L |
| SCR-I04 | Daftar Sesi Audit Ruangan | ✓ | ✓ | — | — | — | — | ✓ |
| SCR-I05 | Sesi Audit Ruangan | ✓ | ✓ | — | — | — | — | ✓ |
| SCR-I06 | Verifikasi Item Anak Tipe B | ✓ | ✓ | — | — | — | — | ✓ |
| SCR-I07 | Verifikasi Item Anak Tipe A | ✓ | ✓ | — | — | — | — | ✓ |
| SCR-I08 | Verifikasi Karakteristik Ruangan | ✓ | ✓ | — | — | — | — | ✓ |
| SCR-I09 | Tandai Aset Tidak Ditemukan | ✓ | ✓ | — | — | — | — | ✓ |
| SCR-I10 | Tutup Sesi Ruangan | ✓ | ✓ | — | — | — | — | ✓ |
| SCR-I11 | Daftar Temuan Audit | L | ✓ | L | L | L | L | L |
| SCR-I12 | Detail & Tindak Temuan | L | ✓ | — | — | — | — | L |
| SCR-I13 | Tutup Periode Stock Opname | ✓ | ✓ | — | — | — | — | — |
| SCR-I14 | BA Rekap Audit | ✓ | ✓ | L | L | L | L | L |
| SCR-I15 | Aset Ditemukan di Ruangan Lain | ✓ | ✓ | — | — | — | — | ✓ |
| SCR-I16 | Barang Tak Terdaftar | ✓ | ✓ | — | — | — | — | ✓ |
| SCR-J01 | Catat Penghapusan | ✓ | ✓ | — | — | — | — | — |
| SCR-J02 | Daftar Proses Penghapusan | ✓ | ✓ | L | L | L | L | — |
| SCR-J03 | Cetak BA Penghapusan † | ✓ | ✓ | L | L | L | L | — |
| SCR-J04 | Unggah BA Final | ✓ | ✓ | — | — | — | — | — |
| SCR-J05 | Penggantian Aset | ✓ | ✓ | ✓ | — | — | — | — |
| SCR-J06 | Pelepasan Komponen Tipe B | ✓ | ✓ | ✓ | — | — | — | — |
| SCR-K01 | Ringkasan Penyusutan | L | L | L | L | L | L | — |
| SCR-K02 | Riwayat Penyusutan Aset | L | L | L | L | L | L | — |
| SCR-K03 | Eksekusi Penyusutan Tahunan | ✓ | — | — | ✓ | — | — | — |
| SCR-K04 | Penerapan Ulang Klasifikasi Finansial | ✓ | — | — | — | — | — | — |
| SCR-L01 | Master Kategori (Pohon 3 Level) | ✓ | ✓ | L | L | L | L | L |
| SCR-L02 | Form Kategori Induk | ✓ | — | — | — | — | — | — |
| SCR-L03 | Form Sub-kategori | ✓ | — | — | — | — | — | — |
| SCR-L04 | Form Jenis Barang | ✓ | ✓ | — | — | — | — | — |
| SCR-L05 | Custom Field per Kategori | ✓ | — | — | — | — | — | — |
| SCR-L06 | Master Satuan Hitung | ✓ | — | — | — | — | — | — |
| SCR-L07 | Master Status Aset | ✓ | L | L | — | — | — | L |
| SCR-L08 | Master Alasan Pemindahan | ✓ | — | — | — | — | — | — |
| SCR-L09 | Master Mitra | ✓ (Admin tenant SY) · L (Admin JP/AG) | L | L | L | — | — | — |
| SCR-L10 | Master Donatur | ✓ | L | L | L | — | — | — |
| SCR-L11 | Master Peminjam | ✓ | L | L | — | — | — | — |
| SCR-L12 | Referensi Kelompok Pajak | ✓ | L | L | L | — | — | — |
| SCR-L13 | Master Kata Kunci Barang Habis Pakai | ✓ | — | — | — | — | — | — |
| SCR-L14 | Master Divisi Pengelola | ✓ | — | — | — | — | — | — |
| SCR-L15 | Master Lokasi Utama | ✓ | — | — | — | — | — | — |
| SCR-L16 | Master Jenis Pekerjaan | ✓ | — | — | — | — | — | — |
| SCR-M01 | Daftar Pengguna | ✓ | — | — | — | — | — | — |
| SCR-M02 | Form Pengguna | ✓ | — | — | — | — | — | — |
| SCR-M03 | Pemberian Role per Tenant | ✓ | — | — | — | — | — | — |
| SCR-M04 | Pencabutan Akses | ✓ | — | — | — | — | — | — |
| SCR-M05 | Detail Pengguna | ✓ | — | — | — | — | — | — |
| SCR-N01 | Pusat Laporan & Dokumen | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| SCR-N02 | Penyusun Laporan | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| SCR-N03 | Pusat Notifikasi | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| SCR-N04 | Pengaturan Notifikasi | ✓ | — | — | — | — | — | — |

## Catatan penting atas tabel akses

| No | Catatan | Dasar |
|---|---|---|
| AC-01 | Grup H (Portal Vendor) tidak muncul pada tabel ini karena Vendor bukan role sistem dan tidak memiliki akun | FR-21 Batasan |
| AC-02 | Baris "Tanda tangan …" pada matriks kewenangan adalah tanda tangan fisik, bukan aksi sistem. Tidak ada layar "tanda tangan"; baris itu membuka layar Cetak dokumen yang bersangkutan sebagai L | Section 1.5 Out of Scope; PRD-10 |
| AC-03 | Penanda tangan (Romo, Sarpras, Auditor, Inventaris) melihat dokumen yang mereka tanda tangani sebagai L dan dapat mencetaknya. ✓ pada layar dokumen hanya untuk pemilik proses dan pengunggah dokumen final _(v2.0 — ditulis ulang; U-40, U-58)_ | PRD-10 matriks baris TTD dan Upload; Export Laporan seluruh role |
| AC-04 | Auditor: ✓ pada layar sesi audit (SCR-I04 s/d SCR-I10, SCR-I15, SCR-I16), SCR-D01, SCR-D02, dan SCR-E03 (tombol Mulai Audit); L pada SCR-I01, SCR-I03, SCR-I11, SCR-I12, SCR-I14; — pada SCR-C11, SCR-E05, SCR-I02, SCR-I13. Tombol tutup temuan tidak dirender baginya _(v2.0 — ditulis ulang; D-8, U-58)_ | PRD-10 matriks dan catatan Auditor sejak v6.0 |
| AC-05 | SCR-L09 Master Mitra hanya dapat dikelola Admin tenant SY. Admin tenant JP dan AG melihatnya sebagai L (baca saja) | BR-152 |
| AC-06 | Penanda Review Kelompok Pajak pada SCR-L02/L03 dikelola Admin; Bendahara melihatnya melalui SCR-L12 dan SCR-K01 sebagai baca saja _(v2.0 — penanda kini tertulis di elemen kedua layar; D-10, U-62)_ | PRD-10 baris "Kelola master lain", DD-41 |
| AC-07 | Nilai L tetap berarti layar dirender. Nilai — berarti layar dan menunya tidak dirender; akses langsung lewat URL berakhir di SCR-A06 | K-04 |
| AC-08 | Nilai bertanda † menunggu penambahan di PRD-10 (keputusan pemilik proyek 17 September 2026): SCR-F11 memakai kapabilitas lihat Pemindahan; SCR-J03 memakai kapabilitas lihat Penghapusan; SCR-G15 dan tombol Batalkan PO di SCR-G06 memakai wewenang yang sama dengan Buat PO (Admin, Inventaris, Sarpras) dan memerlukan kapabilitas tindakan baru di seed _(v2.0)_ | Keputusan pemilik proyek 17 September 2026 |
| AC-09 | SCR-B02 Tugas Saya tidak dirender bagi Bendahara, Sekretariat, dan Romo; slot keempat menu bawah ponsel ketiganya menuju SCR-N03 _(v2.0 — H-11, U-25)_ | PRD-10 § Kapabilitas Lihat per Modul |
| AC-10 | Grup M memakai jangkauan Admin §0.1: ✓ berlaku pada tenant tempat Admin itu sendiri memegang role Admin _(v2.0 — H-46, U-75)_ | PRD-10 § Jangkauan Admin |
| AC-11 | SCR-G09, SCR-G10, SCR-G11 tidak punya kapabilitas lihat; ketiganya dirender bagi pemegang kapabilitas tindakannya | PRD-10 § Kapabilitas Lihat per Modul, catatan |

---

# 8. Responsive Priority per Screen

Definisi yang dipakai:

| Label | Arti | Konsekuensi Desain |
|---|---|---|
| Desktop-first | Dirancang untuk layar lebar dulu; versi ponsel cukup dapat dibaca | Tabel padat, form panjang, banyak kolom. Di ponsel boleh berbentuk daftar ringkas atau kartu |
| Mobile-first | Dirancang untuk satu tangan di lapangan dulu | Tombol besar, satu tugas per layar, kamera sebagai warga kelas satu, tahan koneksi lemah |
| Both | Dipakai serius di kedua perangkat | Dua tata letak yang sama matangnya, bukan satu yang diperkecil |

Setiap layar punya tepat satu label. Daftar ditulis per ID, tanpa rujukan borongan _(v2.0)_.

| Prioritas | Jumlah | Layar | Alasan |
|---|---:|---|---|
| Mobile-first | 22 | SCR-D01, SCR-D02, SCR-F02, SCR-F03, SCR-F04, SCR-F06, SCR-H01, SCR-H02, SCR-H03, SCR-H04, SCR-H05, SCR-H06, SCR-H07, SCR-I04, SCR-I05, SCR-I06, SCR-I07, SCR-I08, SCR-I09, SCR-I10, SCR-I15, SCR-I16 | Dikerjakan sambil berdiri di ruangan atau di depan barang |
| Both | 27 | SCR-A01, SCR-A02, SCR-A03, SCR-A08, SCR-A09, SCR-B01, SCR-B02, SCR-C01, SCR-C03, SCR-C04, SCR-C12, SCR-C13, SCR-C16, SCR-E02, SCR-E03, SCR-E05, SCR-F05, SCR-G01, SCR-G02, SCR-G11, SCR-I01, SCR-I03, SCR-I11, SCR-I12, SCR-J01, SCR-J06, SCR-N03 | Dipakai di kantor maupun di lapangan; Inventaris berpindah perangkat dalam satu hari kerja. Tautan atur ulang kata sandi sering dibuka dari ponsel |
| Desktop-first | 72 | SCR-A04, SCR-A05, SCR-A06, SCR-A07, SCR-A10, SCR-C02, SCR-C05, SCR-C06, SCR-C07, SCR-C08, SCR-C09, SCR-C10, SCR-C11, SCR-C14, SCR-C15, SCR-E01, SCR-E04, SCR-E06, SCR-E07, SCR-F01, SCR-F08, SCR-F09, SCR-F11, SCR-F12, SCR-F13, SCR-G03, SCR-G04, SCR-G05, SCR-G06, SCR-G07, SCR-G08, SCR-G09, SCR-G10, SCR-G12, SCR-G13, SCR-G14, SCR-G15, SCR-I02, SCR-I13, SCR-I14, SCR-J02, SCR-J03, SCR-J04, SCR-J05, SCR-K01, SCR-K02, SCR-K03, SCR-K04, SCR-L01, SCR-L02, SCR-L03, SCR-L04, SCR-L05, SCR-L06, SCR-L07, SCR-L08, SCR-L09, SCR-L10, SCR-L11, SCR-L12, SCR-L13, SCR-L14, SCR-L15, SCR-L16, SCR-M01, SCR-M02, SCR-M03, SCR-M04, SCR-M05, SCR-N01, SCR-N02, SCR-N04 | Pekerjaan meja: tabel lebar, form panjang, wizard bercabang, dokumen cetak |

Catatan khusus.

| No | Catatan |
|---|---|
| RP-01 | Portal Vendor (Grup H) wajib mobile-first tanpa kecuali — vendor bekerja di lokasi dengan ponsel pribadi |
| RP-02 | SCR-I05 adalah layar ponsel paling kritis di sistem. Auditor mengulang siklus scan puluhan kali per ruangan; setiap ketukan tambahan berlipat ganda |
| RP-03 | SCR-C05 (Input Massal) dan SCR-C06 (Impor Excel) tidak perlu dipaksakan nyaman di ponsel — keduanya pekerjaan meja |
| RP-04 | Indikator Tenant Aktif wajib tampil pada seluruh prioritas, termasuk di layar ponsel tersempit, kecuali layar yang dikecualikan §0.2 _(v2.0 — H-17, U-19)_ |
| RP-05 | Dialog Konfirmasi Pemindahan saat Periode Audit mengikuti prioritas layar induknya (SCR-F02, SCR-F03: Mobile-first), karena bukan layar sendiri _(v2.0 — H-32, U-45)_ |
| RP-06 | SCR-F13 Terima Hibah bertanda Desktop-first, tetapi membuka SCR-C04 yang bertanda Both; pencatatan lanjutannya mengikuti SCR-C04 _(v2.0)_ |

---

# 9. State Penting Setiap Screen

## 9.1 Pola State (dipakai berulang)

Tujuh keadaan wajib dipikirkan untuk setiap layar: Normal, Empty, Loading, Error, Warning, Disabled/Locked, Success. Agar tidak diulang 120 kali, di bawah ini didefinisikan **sembilan pola** _(v2.0 — dua pola baru, H-6, U-20, U-94)_; §9.2 memetakan setiap layar ke pola dan menambahkan keadaan khusus. Bentuk visual galat, peringatan, panel penegas, dan penanda mengikuti `docs/design/FOUNDATION.md`; Blueprint tidak menyebut warna.

**Empty positif** _(v2.0 — U-93)_: keadaan kosong karena tidak ada pekerjaan yang tertunda (misalnya tidak ada usulan menunggu). Layar cukup menyatakan bahwa tidak ada yang perlu dikerjakan; ini satu-satunya keadaan kosong yang dikecualikan dari kewajiban menyebut langkah berikutnya (S-02).

Pola ST-P1 — Layar Daftar / Tabel

| State | Isi |
|---|---|
| Normal | Tabel terisi, filter aktif terlihat, jumlah baris ditampilkan |
| Empty | Dibedakan dua macam: belum ada data sama sekali (ajakan membuat data pertama + tombol aksi bila berwenang, atau keterangan siapa yang dapat menambahkannya bila tidak) dan hasil filter kosong (ajakan melonggarkan filter + tombol Reset Filter) |
| Loading | Kerangka baris (skeleton) sejumlah baris terakhir, bukan pemutar di tengah layar |
| Error | Pesan gagal memuat + tombol Coba Lagi; filter tetap tersimpan |
| Warning | Pita di atas tabel untuk kondisi yang perlu perhatian, dengan jumlah baris terdampak |
| Disabled/Locked | Tombol aksi massal nonaktif selama belum ada baris terpilih; tombol yang tidak berwenang tidak dirender |
| Success | Notifikasi singkat setelah aksi + baris terkait disorot sesaat |

Pola ST-P2 — Layar Form / Wizard

| State | Isi |
|---|---|
| Normal | Field aktif, indikator langkah, tombol lanjut/simpan |
| Empty | Field kosong dengan contoh pengisian; dropdown bertingkat: level bawah nonaktif sampai level atas dipilih |
| Loading | Tombol simpan menjadi keadaan menunggu dan terkunci agar tidak tersimpan ganda |
| Error | Dua tingkat: galat per field di bawah field, dan ringkasan galat di atas form yang menautkan ke field bermasalah. Galat memblokir penyimpanan |
| Warning | Peringatan lunak yang tidak memblokir (mis. nama cocok daftar kata kunci habis pakai) |
| Disabled/Locked | Field yang tidak boleh diubah (nomor aset, kode kategori terpakai); tombol lanjut terkunci selama field wajib kosong |
| Success | Halaman hasil dengan ringkasan + tautan ke objek yang baru dibuat |

Pola ST-P3 — Layar Scan / Kamera

| State | Isi |
|---|---|
| Normal | Pratinjau kamera aktif, kotak bidik, penghitung progres |
| Empty | Belum ada aset ter-scan pada sesi ini + petunjuk mengarahkan kamera ke stiker QR |
| Loading | Sedang meminta izin kamera; sedang mencari data aset setelah kode terbaca |
| Error | Izin kamera ditolak (+ jalan keluar: masukan manual); kode tidak terbaca; nomor aset tidak dikenal; kode yang bukan nomor aset _(v2.0 — H-26, U-55)_; aset di luar lingkup (di luar PO bagi vendor, di luar ruangan bagi auditor) |
| Warning | Aset sudah pernah di-scan pada sesi ini; aset terdaftar di ruangan lain |
| Disabled/Locked | Sesi sudah ditutup; periode sudah ditutup; token tidak berlaku |
| Success | Kartu hasil scan muncul + umpan balik getar/suara + penghitung bertambah |

Pola ST-P4 — Layar Detail

| State | Isi |
|---|---|
| Normal | Seluruh tab terisi; penanda status (Kanal 1) dan penanda kondisi transaksi (Kanal 2) tampil terpisah |
| Empty | Per tab, dengan langkah berikutnya: tab tanpa isi menyebut tombol yang menambahkannya bila pengguna berwenang, atau menyatakan siapa yang dapat menambahkannya bila tidak _(v2.0 — U-93)_ |
| Loading | Kerangka header dulu, tab dimuat menyusul |
| Error | Objek tidak ditemukan → SCR-A07; objek milik tenant lain → SCR-A07 juga (404; akibat query scope ADR-0001 + konvensi 3.3b; keputusan C27/G-68, 8 Oktober 2026, berlaku untuk semua layar detail yang memakai ST-P4: SCR-C03, D02, E03, G06, M05) |
| Warning | Pita untuk kondisi yang membatasi, misalnya aset dalam PO aktif (pemindahan tidak tersedia) atau peminjaman melewati tenggat |
| Disabled/Locked | Tombol aksi yang terhalang penanda `mengunci_transaksi` ditampilkan nonaktif disertai alasannya, bukan disembunyikan. **Pengecualian mutlak: penanda `mengunci_transaksi` tidak pernah mengunci pencatatan penghapusan maupun hibah** (BR-165) _(v2.0 — U-44)_ |
| Success | Notifikasi setelah perubahan + riwayat bertambah satu baris |

Pola ST-P5 — Layar Dokumen (Cetak & Unggah)

| State | Isi |
|---|---|
| Normal | Pratinjau dokumen dengan kolom tanda tangan yang ditetapkan + tombol Cetak + area unggah (bagi yang berwenang) |
| Empty | Belum ada berkas final terunggah, dengan langkah berikutnya: cetak, tanda tangani fisik, lalu unggah hasil scan _(v2.0 — U-93)_ |
| Loading | Sedang menyiapkan dokumen; sedang mengunggah dengan indikator persen |
| Error | Gagal menyiapkan; format berkas tidak didukung; ukuran melebihi batas |
| Warning | Dokumen perlu tanda tangan fisik sebelum diunggah kembali |
| Disabled/Locked | Unggah terkunci selama syarat dokumennya belum terpenuhi — syaratnya ditulis per layar di §9.2 _(v2.0 — U-68)_; dokumen yang sudah final tidak dapat diganti |
| Success | Berkas tersimpan + status objek induk berubah + tautan lihat berkas |

Pola ST-P6 — Layar Proses Massal / Batch

| State | Isi |
|---|---|
| Normal | Ringkasan sebelum jalan + tombol Jalankan |
| Empty | Tidak ada baris yang memenuhi syarat untuk diproses, dengan keterangan syarat yang belum terpenuhi |
| Loading | Progres berjalan dengan jumlah baris selesai; peringatan agar tidak menutup halaman |
| Error | Dibedakan dua macam _(v2.0 — U-87)_: **penolakan per butir** — butir yang gagal ditolak beserta alasannya, butir lain tetap diproses; dan **kegagalan proses** — proses berhenti seluruhnya tanpa perubahan separuh jalan, beserta alasannya |
| Warning | Daftar baris yang akan dilewati beserta alasannya, ditampilkan sebelum proses dijalankan |
| Disabled/Locked | Tombol Jalankan terkunci selama pratinjau belum dibuka; terkunci bila proses lain sedang berjalan |
| Success | Laporan hasil: jumlah berhasil, jumlah dilewati, jumlah ditolak + tombol unduh rincian |

> **Penyimpangan yang diterima pemilik (10 Oktober 2026, checkpoint 5.3, G-132).** SCR-F03 menyimpang dari pola ini dengan sadar: (1) keadaan Loading tanpa progres per baris -- satu permintaan, tombol terkunci, teks "Memproses n aset, jangan tutup halaman"; (2) keadaan Success tanpa tombol unduh rincian -- ditunda ke Fase 10 (Ekspor), rincian tampil di layar. Layar ST-P6 lain (SCR-C05, C06, K03, K04, N02) tidak ikut menyimpang kecuali diputuskan sendiri.

Pola ST-P7 — Layar Portal Vendor

Dipakai bersama baris per layar di §9.2 _(v2.0 — H-40, U-54)_.

| State | Isi |
|---|---|
| Normal | Halaman polos tanpa navigasi aplikasi, hanya lingkup satu PO |
| Empty | Belum ada aset dikerjakan pada sesi ini + petunjuk memindai QR aset untuk memulai |
| Loading | Sedang memeriksa token; sedang mengunggah foto |
| Error | Aset di luar PO · foto gagal diunggah. Token tidak berlaku dan sesi yang sudah ditutup diarahkan ke SCR-H07 |
| Warning | Foto sesudah belum diunggah; masih ada aset belum dituntaskan |
| Disabled/Locked | Tombol Kirim terkunci selama masih ada aset berjalan tanpa jam selesai; seluruh field terkunci setelah sesi ditutup |
| Success | Konfirmasi kiriman + hasil crosscheck |

Pola ST-P8 — Halaman Pesan _(v2.0 — H-6, U-20)_

Untuk halaman yang isinya satu pesan dan satu jalan keluar: 403, 404, sesi vendor berakhir.

| State | Isi |
|---|---|
| Normal | Judul pesan, penjelasan singkat, satu tombol jalan keluar (bila layar mengizinkan); indikator tenant mengikuti §0.2 |
| Empty | Tidak berlaku |
| Loading | Tidak berlaku — halaman ditampilkan utuh tanpa memuat data |
| Error | Tidak berlaku — halaman ini sendiri adalah keadaan galat bagi layar lain |
| Warning | Tidak berlaku |
| Disabled/Locked | Tidak ada tombol aksi selain jalan keluar yang ditetapkan |
| Success | Tidak berlaku |

Pola ST-P9 — Panel / Konfirmasi _(v2.0 — H-6, U-94)_

Untuk panel dan layar konfirmasi satu tindakan: Tenant Switcher, Konfirmasi Batalkan PO, dan dialog di dalam layar lain.

| State | Isi |
|---|---|
| Normal | Ringkasan objek + akibat tindakan + tombol Batal dan tombol konfirmasi |
| Empty | Pilihan kosong (misalnya tidak ada tenant lain): keterangan mengapa, dengan tombol Tutup |
| Loading | Tombol konfirmasi menunggu dan terkunci agar tidak terkirim ganda |
| Error | Galat ditampilkan di dalam panel; panel tidak tertutup |
| Warning | Akibat tindakan yang tidak dapat dibatalkan dinyatakan sebelum tombol konfirmasi |
| Disabled/Locked | Tombol konfirmasi terkunci sampai isian wajib (misalnya alasan) terisi |
| Success | Panel tertutup; pengguna dibawa ke tujuan yang ditetapkan layar induknya, tanpa sorotan baris |

## 9.2 Pemetaan Layar → Pola + State Khusus

**Setiap layar punya baris sendiri** _(v2.0 — H-5, U-20, U-38, U-39, U-67, U-70)_. Kolom State Khusus hanya memuat yang tidak tercakup pola; "—" berarti pola berlaku apa adanya.

### Grup A

| Layar | Pola | State Khusus yang WAJIB Ada |
|---|---|---|
| SCR-A01 | ST-P2 | Error: kredensial salah · akun dinonaktifkan (pesan berbeda) · batas percobaan terlampaui. Disabled: tombol terkunci saat proses berjalan. Success: menuju SCR-A02 |
| SCR-A02 | ST-P1 | Empty kritis: pengguna tidak memiliki role di tenant mana pun → pesan untuk menghubungi Admin + tombol Keluar, bukan halaman kosong. Success _(v2.0 — U-94)_: tanpa notifikasi dan tanpa sorotan baris; pengguna langsung dibawa ke SCR-B01 tenant terpilih |
| SCR-A03 | ST-P9 _(v2.0 — H-6, U-94)_ | Warning: dialog konfirmasi menyebut isian yang belum disimpan ditinggalkan dan draft aset tetap tersimpan. Disabled: tenant aktif tidak dapat dipilih ulang. Empty: tidak ada tenant lain → keterangan, tanpa tombol Pindah. Success: SCR-B01 tenant baru (N-02) |
| SCR-A04 | ST-P2 | Error: email sudah dipakai akun lain. Success: identitas tersimpan, dengan penegasan bahwa perubahan tercatat riwayatnya _(v2.0 — H-16)_ |
| SCR-A05 | ST-P2 | Error: kata sandi lama salah · kata sandi baru tidak memenuhi syarat · konfirmasi tidak sama |
| SCR-A06 | ST-P8 | Normal: keterangan tenant aktif & role hanya bila sesi bertenant (§0.2) |
| SCR-A07 | ST-P8 | Normal: indikator tenant hanya bila sesi bertenant (§0.2) |
| SCR-A08 | ST-P2 | Success: panel penegas bahwa tautan dikirim bila email terdaftar. Disabled: tombol terkunci saat proses berjalan |
| SCR-A09 | ST-P2 | Error: tautan tidak berlaku atau kedaluwarsa → tautan ke SCR-A08. Success: menuju SCR-A01 |
| SCR-A10 | ST-P9 | Error: kata sandi salah, panel tetap terbuka. Success: kembali ke tindakan yang meminta konfirmasi |

### Grup B

| Layar | Pola | State Khusus yang WAJIB Ada |
|---|---|---|
| SCR-B01 | ST-P1 | Empty per blok, bukan satu empty untuk seluruh dashboard. Loading per blok agar blok cepat tidak menunggu blok lambat. Warning: pita periode audit sedang berjalan; pita catatan perpindahan antar tenant Tertahan |
| SCR-B02 | ST-P1 | Empty positif: tidak ada pekerjaan tergantung _(v2.0 — definisi di §9.1, U-93)_ |

### Grup C

| Layar | Pola | State Khusus yang WAJIB Ada |
|---|---|---|
| SCR-C01 | ST-P1 | Warning: pita jumlah draft menunggu finalisasi dengan tautan ke SCR-C02 |
| SCR-C02 | ST-P1 | Normal wajib memakai pita draft tingkat halaman. Warning: draft menggantung >1 bulan. Empty positif: tidak ada draft tertunda |
| SCR-C03 | ST-P4 | Disabled beralasan untuk aksi yang terhalang `mengunci_transaksi`, PO aktif, atau proses penghapusan — **kecuali tombol Hapus, yang tidak pernah terhalang `mengunci_transaksi`** (BR-165) _(v2.0 — U-44)_ |
| SCR-C04 | ST-P2 | Warning: nama cocok daftar kata kunci habis pakai (tidak memblokir). Error: tanggal perolehan tidak lengkap, atau di luar rentang 1 Januari 1950 s/d hari ini _(v2.0 — H-24, U-28)_. Disabled: Sub-kategori terkunci sebelum Kategori dipilih; Jenis Barang terkunci sebelum Sub-kategori dipilih. Bila dibuka dari SCR-F13: field data hibah terisi dan nomor lama tertaut tidak dapat diubah |
| SCR-C05 | ST-P2 + ST-P6 | Error pemblokir: jumlah unit melebihi 100 (BR-157) _(v2.0 — U-29)_. Warning wajib: pratinjau pembagian biaya lain-lain beserta penegasan sisa pembulatan. Success: daftar nomor aset yang terbit |
| SCR-C06 | ST-P6 | Error per baris wajib ditampilkan beserta alasannya; baris gagal ditolak dan baris lolos tetap diimpor (penolakan per butir) _(v2.0 — U-87)_. Warning: pelonggaran hanya kewajiban foto dan kelengkapan tanggal perolehan _(v2.0 — H-24)_ |
| SCR-C07 | ST-P2 | Keadaan OCR gagal → form kosong siap isi manual; **bukan galat**, tidak memblokir _(v2.0 — U-87)_. Warning tetap: hasil OCR wajib dikonfirmasi |
| SCR-C08 | ST-P2 | Error: total pilihan tidak sama dengan nilai invoice |
| SCR-C09 | ST-P2 | Warning wajib: nomor aset terbit permanen dan tidak dipakai ulang. Disabled: tombol Finalkan terkunci selama field wajib kosong dan selama proses berjalan (NFR-06) |
| SCR-C10 | ST-P5 _(v2.0 — H-25, U-31)_ | Normal: penegas bahwa stiker dicetak sekali seumur aset (BR-130). Empty: belum ada aset terpilih → arahkan memilih aset dari SCR-C01. Tidak ada area unggah |
| SCR-C11 | ST-P2 | Warning wajib saat mengubah nilai perolehan / umur ekonomis / kelompok pajak: nilai buku dihitung ulang seketika + baris penyesuaian baru. Disabled: nomor aset terkunci |
| SCR-C12 | ST-P1 | Warning: tenggat mendekati dan tenggat lewat dibedakan; bentuk penandanya mengikuti `FOUNDATION.md` _(v2.0 — H-8, G-5, U-11)_. Empty: belum ada kewajiban → tombol Tambah bila berwenang |
| SCR-C13 | ST-P1 | Success: jumlah per biji diperbarui otomatis setelah komponen dilepas. Tab Riwayat Status Komponen: disabled mutlak — tidak ada tombol ubah/hapus (S-04) _(v2.0 — H-23, U-27)_ |
| SCR-C14 | ST-P1 | Disabled mutlak: tidak ada tombol ubah/hapus sama sekali (S-04) |
| SCR-C15 | ST-P2 | Empty bermakna: aset tanpa jadwal tidak akan pernah muncul sebagai rekomendasi pemeliharaan, dengan tombol mengisi jadwal bila berwenang |
| SCR-C16 | ST-P2 | Warning: pratinjau akibat tiga penanda perilaku status yang dipilih; peringatan bila status baru mengunci transaksi |

### Grup D

| Layar | Pola | State Khusus yang WAJIB Ada |
|---|---|---|
| SCR-D01 | ST-P3 | Error: izin kamera ditolak → jalan keluar masukan manual; di komputer tanpa kamera hanya field ketik yang tampil _(v2.0 — H-26)_; nomor aset milik tenant lain → pesan tidak ditemukan. Warning: aset berpenanda mengunci transaksi → aksi terbatas, disertai alasan |
| SCR-D02 | ST-P4 | Error khusus: belum login → diarahkan ke SCR-A01, kembali ke halaman ini setelah masuk. Error: ruangan milik tenant lain → SCR-A07 (404; sebelumnya tertulis SCR-A06, disamakan dengan kode lewat C27/G-68, 8 Oktober 2026). Empty: ruangan tanpa aset → tombol Tambah Aset di Ruangan Ini bila berwenang _(Diwujudkan 14 Oktober 2026, checkpoint 5.7, G-184: keadaan kosong menyebut tombol itu hanya bagi pemegang `asset.manage`; kembali ke halaman ini setelah login diwujudkan lewat ID ruangan yang diingat server, bukan `url.intended` (alur peramban sungguhan masih perlu dicoba manual; jalur wajib ganti kata sandi belum ditelaah); default arsitek, belum dikonfirmasi pemilik kecuali keputusan Q3 G-183.)_ |

### Grup E

| Layar | Pola | State Khusus yang WAJIB Ada |
|---|---|---|
| SCR-E01 | ST-P1 | Normal: hanya Lokasi Utama tenant aktif _(v2.0 — H-27)_. Empty: belum ada Lokasi Utama → arahkan ke SCR-L15 (Admin) |
| SCR-E02 | ST-P1 | Warning: ruangan placeholder "Tidak Diketahui" masih berisi aset yang perlu diverifikasi, dengan jumlahnya |
| SCR-E03 | ST-P4 | Disabled beralasan: tombol Mulai Audit hanya aktif bila ada periode berjalan dan ruangan termasuk wajib diaudit _(Diwujudkan 14 Oktober 2026, checkpoint 5.7, G-184: tab Daftar Aset disembunyikan bila peran tanpa `asset.view`; Mulai Audit tetap nonaktif beralasan sampai Fase 7.)_ |
| SCR-E04 | ST-P2 | Warning wajib saat menonaktifkan ruangan: tidak akan muncul sebagai tujuan pemindahan; sebutkan jumlah aset yang masih ada di dalamnya. Error: kode sub-lokasi sudah dipakai _(v2.0 — H-28)_ |
| SCR-E05 | ST-P2 | Success: baris riwayat perubahan terbit di SCR-E06. Empty: belum ada karakteristik → tombol Tambah Baris |
| SCR-E06 | ST-P1 | Disabled mutlak: tidak ada tombol ubah/hapus (S-04) _(v2.0 — U-39)_. Empty: belum ada perubahan tercatat — riwayat terbit saat karakteristik atau nama ruangan diubah |
| SCR-E07 | ST-P5 | Tidak ada area unggah. Error: QR gagal dibuat → tombol Coba Lagi |

### Grup F

| Layar | Pola | State Khusus yang WAJIB Ada |
|---|---|---|
| SCR-F01 | ST-P1 | Disabled mutlak: tidak ada tombol ubah/hapus (S-04); tombol Koreksi adalah pengecualian tertulis karena membuat baris baru _(v2.0 — H-34, U-39)_ |
| SCR-F02 | ST-P2 + ST-P9 | Error pemblokir dengan alasan spesifik: aset dalam PO aktif · aset berpenanda mengunci transaksi · ruangan tujuan nonaktif. Dialog (ST-P9): periode audit berjalan → konfirmasi sebelum simpan _(v2.0 — H-32, U-45)_ |
| SCR-F03 | ST-P2 + ST-P6 + ST-P9 | Empty: keranjang kosong → petunjuk memindai aset. Error sebagian: daftar aset yang ditolak beserta alasannya, aset lain tetap diproses (penolakan per butir). Dialog (ST-P9): periode audit berjalan _(v2.0 — H-32)_ |
| SCR-F04 | ST-P2 | Warning tetap: lokasi tercatat tidak berubah. Warning tambahan bila peminjam entri Internal: tenant tujuan tidak dapat melihat aset ini _(v2.0 — H-31)_ |
| SCR-F05 | ST-P1 | Warning: baris terlambat ditandai sebagai varian kondisi Sedang Dipinjamkan dan diurutkan ke atas. Empty positif: tidak ada aset yang sedang dipinjamkan |
| SCR-F06 | ST-P2 | Error: tanggal kembali wajib diisi. Success: kondisi Sedang Dipinjamkan hilang dari aset; catatan Buku berlanjut bila pinjam antar tenant |
| SCR-F08 | ST-P2 | Warning wajib sebelum lanjut: aset asal menjadi Dihibahkan, riwayat lama tetap di tenant asal. Success: BA Hibah draft terbit → tautan ke SCR-F12. Penanda `mengunci_transaksi` tidak menghalangi pemilihan aset (BR-165) |
| SCR-F09 | ST-P2 | Warning tetap: riwayat lama tidak dihapus, sistem membuat baris pembatalan. Error: alasan pembatalan wajib |
| SCR-F11 | ST-P1 | Warning: pita jumlah catatan Tertahan yang menyangkut tenant aktif. Disabled mutlak: tidak ada tombol ubah/hapus pada baris. Empty positif: tidak ada perpindahan antar tenant yang menyangkut tenant aktif |
| SCR-F12 | ST-P5 | Disabled: area unggah terkunci bagi selain Admin dan Inventaris (tidak dirender); tersedia selama BA Hibah berstatus draft. Success: catatan Buku berpindah ke Ditutup di Asal |
| SCR-F13 | ST-P1 | Empty positif: tidak ada hibah yang menunggu diterima. Warning: catatan yang sudah dibuka tetapi belum difinalkan tampil sebagai Tertahan |

### Grup G

| Layar | Pola | State Khusus yang WAJIB Ada |
|---|---|---|
| SCR-G01 | ST-P1 | Empty bermakna: tidak ada aset berjadwal bulan ini, dan aset tanpa jadwal terisi tidak muncul di sini → tautan mengisi jadwal di SCR-C15 _(diwujudkan 27 Oktober 2026, 6.4b, K-8: keadaan kosong per bagian, tautan ke Daftar Aset karena SCR-C15 tidak punya halaman umum)_ |
| SCR-G02 | ST-P2 | Warning: foto dikompresi otomatis (NFR-03) _(v2.0 — U-38)_ _(Diwujudkan 26 Oktober 2026, 6.3b, keputusan pemilik c: panel netral `bg-surface`, bukan amber.)_ |
| SCR-G03 | ST-P1 | Normal: status PO dan status pembayaran tampil sebagai dua kolom terpisah _(v2.0 — H-38)_. Peringatan "PO terlalu lama tanpa sesi kerja" **dihapus** dari versi ini _(v2.0 — H-42, U-92)_ |
| SCR-G04 | ST-P2 | Error: aset dari tenant berbeda tidak dapat digabung. Disabled: pilihan vendor terbatas pada Mitra berperan Vendor |
| SCR-G05 | ST-P2 | Error: penawaran final belum diisi · aset dari tenant berbeda _(v2.0 — U-38)_. Disabled: pilihan vendor terbatas pada Mitra berperan Vendor |
| SCR-G06 | ST-P4 | Disabled bertahap: tombol aktif hanya sesuai status PO saat ini; Batalkan PO tidak tersedia pada PO Selesai, Ditutup, atau Dibatalkan _(Diwujudkan 6.6b, 4 November 2026: Unggah dirender hanya pada Draft (nonaktif beralasan bila terhalang), Batalkan hanya pada Draft, Terbit, dan Dalam Pengerjaan, Cetak di semua status; Warning: panel info pembatalan pada PO Dibatalkan)_ |
| SCR-G07 | ST-P5 _(v2.0 — U-38)_ | Tidak ada area unggah di layar ini; unggah di SCR-G08 _(Diwujudkan 6.6b, 4 November 2026: Loading tidak ada karena data kecil dimuat bersama halaman; salinan cetak disembunyikan dari pembaca layar)_ |
| SCR-G08 | ST-P5 | Disabled: unggah tersedia selama PO berstatus Draft, **tanpa syarat sudah dicetak** (keputusan pemilik proyek 17 September 2026, U-68); tombol nonaktif beralasan bila ada aset penghalang (Q8). Berkas ber-TTD tidak dapat diganti sesudah Terbit (Q4, 3 Nov 2026). Success: status PO menjadi Terbit _(Diwujudkan 6.6b, 4 November 2026: Loading = persen unggah dengan `role="progressbar"`, semua tombol terkunci dan dialog tidak dapat ditutup; Error = `issue`, `signed_scan`, dan 413 berupa pesan ukuran; Empty = Draft tanpa berkas menampilkan langkah berikutnya di tab Dokumen)_ |
| SCR-G09 | ST-P2 | Success wajib: tautan + token ditampilkan sekali dengan tombol salin. Warning: token berakhir bersama sesi; sesi mendekati batas 60 hari sejak hari pertama pengerjaan, peringatan pada H-7 _(v2.0 — H-36; diubah 24 Okt 2026, G-199, semula "tanpa aktivitas")_. Disabled: tidak dapat membuka sesi pada PO berstatus Draft _(diamandemen 6 Nov 2026, ADR-0013 butir 1, DA-13-1: Disabled juga mencakup PO berstatus Selesai, Ditutup, dan Dibatalkan, serta "selama ada sesi terbuka" pada PO itu; Buka Sesi, Tutup, dan Terbitkan Ulang memerlukan `vendor.work-session.open` DAN `maintenance.view`, DA-13-4)_ |
| SCR-G10 | ST-P1 | Empty positif: tidak ada usulan menunggu. Warning tetap: usulan disetujui maupun ditolak menerbitkan baris Daftar Tindak Lanjut _(v2.0 — H-37)_ |
| SCR-G11 | ST-P1 | Label sumber "Usulan Vendor" dan asal baris (disetujui/ditolak) wajib tampil pada setiap baris. Empty positif: tidak ada tindak lanjut tertunda |
| SCR-G12 | ST-P5 | Disabled: terkunci selama crosscheck belum lolos (status PO belum Selesai). Success: status PO menjadi Ditutup |
| SCR-G13 | ST-P2 _(v2.0 — U-38)_ | Error: nominal dan tanggal pembayaran wajib diisi. Empty: belum ada pembayaran tercatat → tombol Catat Pembayaran bila berwenang. Success: status pembayaran diperbarui (Belum Dibayar · Dibayar Sebagian · Lunas) |
| SCR-G14 | ST-P1 | Warning: daftar aset bercatatan URGENT; aset dengan data atau foto belum lengkap _(v2.0 — U-49)_; **jumlah aset belum sesuai PO → penyelesaian sebagian yang sah, dilanjutkan sesi berikutnya** (BR-47) — peringatan, bukan galat _(v2.0 — U-48)_. Disabled beralasan: tombol Terbitkan Draft Konfirmasi terkunci selama jumlah belum sesuai |
| SCR-G15 | ST-P9 | Disabled: tombol Batalkan PO terkunci sampai alasan terisi. Warning: pembatalan tidak dapat dikembalikan. Success: kembali ke SCR-G06 dengan status Dibatalkan _(Diwujudkan 6.6b, 4 November 2026)_ |

### Grup H — Portal Vendor _(v2.0 — H-40, U-54)_

| Layar | Pola | State Khusus yang WAJIB Ada |
|---|---|---|
| SCR-H01 | ST-P7 | Loading: sedang memeriksa token. Token tidak berlaku atau sesi sudah ditutup → SCR-H07 |
| SCR-H02 | ST-P7 | Empty: belum ada aset dikerjakan → tombol Pindai aset (sebelumnya "Mulai Pengerjaan") _(6.8c: Empty = belum ada aset berjalan atau selesai → petunjuk "Pindai aset untuk mulai".)_ |
| SCR-H03 | ST-P3 | Error: aset tidak terdaftar di PO ini · kode yang bukan nomor aset _(v2.0 — U-55)_ · izin kamera ditolak → masukan manual nomor aset. Warning: aset sudah ada di keranjang _(6.8c: "sudah ada di keranjang" menjadi pemberitahuan "sudah dimulai/selesai" dengan tombol Buka; kode bukan nomor aset dan aset tidak terdaftar memakai dua pesan berbeda; kamera tidak didukung atau izin ditolak → isian manual.)_ |
| SCR-H04 | ST-P7 | Warning: foto sesudah belum diunggah. Disabled: tombol Selesai terkunci sebelum foto sebelum & sesudah terunggah dan jam mulai tercatat _(6.8c: keadaan tambahan: mengecilkan foto, mengunggah foto, galat foto (tipe, HEIC, terlalu besar, kuota), kuota penuh, sesi berakhir (muat ulang), jaringan/429 dengan Coba lagi.)_ |
| SCR-H05 | ST-P7 | Normal: bagian Item Anak tidak dirender. Success: usulan terkirim, dengan penegasan menunggu persetujuan Inventaris |
| SCR-H06 | ST-P7 | Disabled: tombol Kirim terkunci selama masih ada aset berjalan tanpa jam selesai. Warning: masih ada aset belum dituntaskan → dilanjutkan sesi berikutnya _(diamandemen 6 Nov 2026, Q2: Kirim menutup sesi; sisa pekerjaan di sesi BARU; hasil crosscheck ada di RESPONS Kirim itu sendiri, dan memuat ulang halaman menampilkan SCR-H07 varian "sudah dikirim")_ _(6.8c: hasil crosscheck pasca-Kirim ditampilkan dari state lokal tanpa tautan.)_ |
| SCR-H07 | ST-P8 | Normal: pesan dibedakan — ditutup petugas · ditutup otomatis (60 hari sejak hari pertama pengerjaan, G-199) · ditutup karena PO dibatalkan (G-200) · token tidak berlaku _(v2.0 — H-36; diubah 24 Okt 2026)_; tanpa tombol jalan keluar _(diamandemen 6 Nov 2026, ADR-0013 butir 9-10, DA-13-13: ada DUA halaman netral yang berbeda: (1) **"token tidak berlaku"** untuk token cacat/tidak dikenal/tenant nonaktif, PO sudah Selesai/Ditutup selagi sesi terbuka, dan pemegang cookie dari token lama sesudah Terbitkan Ulang (tidak boleh diberi tahu sesi masih ada); (2) **"Buka kembali tautan dari petugas"** untuk request tanpa cookie, cookie habis 12 jam, atau cookie rusak (bukan varian 1, karena tautan mungkin masih sah). Varian penyebab (dikirim, ditutup petugas/otomatis, PO dibatalkan) hanya terlihat pemegang token asli. Menggantikan catatan "belum diputuskan" pada amandemen SCR-H07 di §5 Grup H.)_ |

### Grup I

| Layar | Pola | State Khusus yang WAJIB Ada |
|---|---|---|
| SCR-I01 | ST-P1 | Disabled: tombol Buka Periode Baru terkunci selama masih ada periode berjalan |
| SCR-I02 | ST-P2 | Error: tidak ada ruangan dipilih. Warning: ruangan yang dikecualikan didaftar ulang untuk dikonfirmasi |
| SCR-I03 | ST-P1 | Disabled beralasan: tombol Tutup Periode, dengan penghalang yang tersisa. Peringatan "ruangan belum diaudit menjelang akhir periode" **dihapus** — periode tidak punya tanggal akhir _(v2.0 — H-42, U-92)_ |
| SCR-I04 | ST-P1 _(v2.0 — U-67)_ | Warning: sesi tergantung ditandai. Empty: periode tidak memuat ruangan wajib → arahkan ke SCR-I03. Disabled: tidak ada periode berjalan → tombol Mulai terkunci beserta alasannya |
| SCR-I05 | ST-P3 | Empty: ruangan tanpa aset → tombol Catat Barang Tak Terdaftar. Warning: sesi tergantung dilanjutkan oleh petugas berbeda → konfirmasi. **Daftar pengecualian tampil terpisah dan hanya memuat aset berstatus keluar serta aset dalam PO aktif; aset dipinjamkan tampil di daftar utama sebagai wajib ditandai** (BR-147) _(v2.0 — U-56)_. Disabled beralasan: tombol Ubah Status Aset terkunci sampai temuan atas aset itu tercatat _(v2.0 — D-7)_; seluruh aksi terkunci bila periode sudah ditutup |
| SCR-I06 | ST-P2 | Warning: selisih jumlah komponen langsung ditampilkan sebelum disimpan |
| SCR-I07 | ST-P2 _(v2.0 — U-67)_ | Warning: tenggat lewat ditandai. Error: pilihan dokumen fisik belum diisi |
| SCR-I08 | ST-P2 | Disabled mutlak: tidak ada tombol edit karakteristik — auditor hanya mencatat |
| SCR-I09 | ST-P2 | Error: catatan wajib belum diisi. Warning tetap: penandaan bersifat manual |
| SCR-I10 | ST-P2 | Warning wajib: sesi tertutup tidak dapat dibuka kembali. Ringkasan temuan ditampilkan sebelum konfirmasi |
| SCR-I11 | ST-P1 | Label sumber "Stock Opname" wajib tampil pada setiap baris. Normal: temuan gabungan tampil sebagai satu baris dengan kedua sesi asal (BR-84, NFR-12) _(v2.0 — U-59)_. Empty positif: tidak ada temuan terbuka |
| SCR-I12 | ST-P2 | Error: catatan penutupan wajib. Warning tetap: temuan tidak hilang otomatis walaupun aset sudah diproses. Normal: temuan gabungan menampilkan kedua catatan asal |
| SCR-I13 | ST-P2 | Disabled beralasan wajib: daftar prasyarat yang belum terpenuhi ditampilkan satu per satu, bukan sekadar tombol mati (NFR-11) |
| SCR-I14 | ST-P5 _(v2.0 — U-68)_ | Disabled: BA belum dapat dicetak maupun diunggah selama periode belum ditutup → keterangan menuju SCR-I13. Success: BA final tersimpan pada periode |
| SCR-I15 | ST-P9 _(v2.0 — U-67)_ | Warning: lokasi tetap di ruangan lama. Success: temuan tercatat, kembali ke SCR-I05 |
| SCR-I16 | ST-P2 | Error: nama barang dan jumlah wajib. Warning tetap: barang tidak didaftarkan sebagai aset. Success: temuan tercatat, kembali ke SCR-I05 |

### Grup J

| Layar | Pola | State Khusus yang WAJIB Ada |
|---|---|---|
| SCR-J01 | ST-P2 | Warning wajib: aset tetap disusutkan selama proses BA berjalan dan tidak dapat dipindahkan. Penanda `mengunci_transaksi` tidak menghalangi pencatatan (BR-165) |
| SCR-J02 | ST-P1 _(v2.0 — U-67)_ | Normal: status BA per baris (Draft · Dicetak · BA Final Terunggah). Empty positif: tidak ada proses penghapusan berjalan |
| SCR-J03 | ST-P5 _(v2.0 — U-68)_ | Normal: sebelum dicetak status BA Draft; setelah dicetak menjadi Dicetak. Cetak ulang diperbolehkan dan tidak mengubah status. Tidak ada area unggah |
| SCR-J04 | ST-P5 | Disabled: terkunci sebelum BA draft dicetak (status Dicetak). Success: status menjadi Dihapus + baris penghentian penyusutan terbit |
| SCR-J05 | ST-P2 _(v2.0 — U-67)_ | Warning wajib: aset lama menjadi Nonaktif (Diganti) dan tertaut ke aset baru. Success: ringkasan tautan dua nomor |
| SCR-J06 | ST-P2 | Warning tetap: tanpa Berita Acara; jumlah per biji berkurang |

### Grup K

| Layar | Pola | State Khusus yang WAJIB Ada |
|---|---|---|
| SCR-K01 | ST-P1 | Normal wajib menampilkan dua jalur berdampingan, tidak pernah satu angka tunggal. Normal: penanda Review Kelompok Pajak baca saja _(v2.0 — D-10)_ |
| SCR-K02 | ST-P1 | Baris penyesuaian ditandai berbeda dari baris perhitungan biasa. Disabled mutlak: tidak ada tombol ubah/hapus (S-04) |
| SCR-K03 | ST-P6 | Warning: daftar aset dikecualikan (nilai perolehan 0/kosong) ditampilkan sebelum dijalankan. Normal: hasil pekerjaan terjadwal terakhir. Tombol Jalankan manual tersedia sebagai cadangan bila pekerjaan terjadwal gagal atau perlu diulang (PRD-08) _(v2.0 — D-9, H-51)_ |
| SCR-K04 | ST-P6 | Warning wajib: lingkup maksimal satu Sub-kategori · aset dengan nilai yang diubah manual akan dilewati · aset tanpa penanda asal nilai tidak diproses · Bendahara akan diberi tahu _(v2.0 — U-65)_ |

### Grup L

| Layar | Pola | State Khusus yang WAJIB Ada |
|---|---|---|
| SCR-L01 | ST-P1 | Empty per level. Warning: kategori tanpa Default Umur Ekonomis atau Default Kelompok Pajak. Normal: panel penegas jangkauan dan penanda jangkauan per simpul _(v2.0 — D-11)_ |
| SCR-L02 | ST-P2 | Disabled: kode kategori terkunci setelah dipakai pada nomor aset |
| SCR-L03 | ST-P2 | Normal wajib memuat panel nilai efektif (aset > sub-kategori > kategori induk) |
| SCR-L04 | ST-P2 | Warning: nama mirip dengan Jenis Barang yang sudah ada; nama cocok daftar kata kunci habis pakai. Dipakai juga sebagai dialog di SCR-C04 (ST-P9) |
| SCR-L05 | ST-P1 _(v2.0 — U-67)_ | Normal: pratinjau bentuk form aset. Empty: belum ada field → tombol Tambah |
| SCR-L06 | ST-P1 | Disabled: satuan yang sedang dipakai tidak dapat dihapus, hanya dinonaktifkan |
| SCR-L07 | ST-P1 | Disabled: delapan status bawaan dan status yang sedang dipakai tidak dapat dihapus. Normal wajib memuat penegasan bahwa kondisi transaksi dan draft bukan status |
| SCR-L08 | ST-P1 _(v2.0 — U-67)_ | Disabled: alasan yang sudah dipakai hanya dapat dinonaktifkan |
| SCR-L09 | ST-P1 | Disabled tingkat layar: Admin tenant JP/AG melihat baca saja disertai keterangan bahwa Master Mitra dikelola Admin tenant SY |
| SCR-L10 | ST-P1 _(v2.0 — U-64, U-67)_ | Normal bagi Kapel dan Stasi: keterangan bahwa daftar disaring ke donatur yang pernah menyumbang ke tenant ini, agar daftar pendek tidak disangka data hilang (BR-151) |
| SCR-L11 | ST-P1 _(v2.0 — U-67)_ | Error: salah satu dari empat field wajib kosong (BR-148). Normal: entri Internal — Tenant [Kode] ditandai |
| SCR-L12 | ST-P1 _(v2.0 — U-67)_ | Normal: penanda Review Kelompok Pajak baca saja bagi selain Admin, kategori belum ditinjau ditandai _(v2.0 — D-10)_ |
| SCR-L13 | ST-P1 _(v2.0 — U-67)_ | Warning tetap: sistem memberi peringatan, bukan larangan |
| SCR-L14 | ST-P1 _(v2.0 — U-67)_ | Normal bagi tenant JP: hanya dua divisi. Disabled: divisi yang dipakai aset hanya dapat dinonaktifkan |
| SCR-L15 | ST-P1 _(v2.0 — U-67)_ | Error: kode sudah dipakai tenant lain · kode bukan kelipatan sepuluh · kode 99 dicadangkan untuk placeholder |
| SCR-L16 | ST-P1 | Normal: daftar jenis pekerjaan tenant aktif. Error: nama sama persis dengan jenis pekerjaan lain di tenant ini. Disabled: jenis pekerjaan yang sudah dipakai hanya dapat dinonaktifkan _(diwujudkan 6.2b; angka pemakaian bernilai 0 sampai 6.3)_ |

### Grup M

| Layar | Pola | State Khusus yang WAJIB Ada |
|---|---|---|
| SCR-M01 | ST-P1 | Disabled mutlak: tidak ada tombol Hapus Pengguna. Normal: kolom role hanya untuk tenant tempat Admin memegang role Admin _(v2.0 — H-46)_ |
| SCR-M02 | ST-P2 _(v2.0 — U-70)_ | Error: email sudah dipakai. Disabled beralasan: saklar aktif terkunci bila Admin tidak memegang role Admin di seluruh tenant pengguna. Success: akun tersimpan → tautan ke SCR-M03 untuk memberi role |
| SCR-M03 | ST-P2 | Error: **pengguna sudah punya role di tenant ini**, dengan arahan ke Ganti Role di SCR-M05 _(v2.0 — H-45, U-74)_. Warning tetap: tidak ada pewarisan akses antar tenant. Disabled: tenant tanpa role Admin milik pengguna yang sedang masuk tidak dapat dipilih |
| SCR-M04 | ST-P2 + ST-P9 | Warning wajib berbeda untuk tiga tindakan: cabut role (tenant lain aman) · nonaktifkan akun (seluruh akses hilang) · aktifkan kembali. Disabled beralasan: nonaktifkan dan aktifkan kembali terkunci bila Admin tidak memegang role Admin di seluruh tenant pengguna |
| SCR-M05 | ST-P4 _(v2.0 — U-71, H-44)_ | Disabled mutlak pada kedua riwayat: tidak ada tombol ubah/hapus (S-04). Dialog Ganti Role (ST-P9): pilihan role saat ini tidak dapat dipilih ulang. Empty: belum ada perubahan identitas tercatat |

### Grup N

| Layar | Pola | State Khusus yang WAJIB Ada |
|---|---|---|
| SCR-N01 | ST-P1 | Warning tetap: seluruh keluaran hanya mencakup tenant aktif |
| SCR-N02 | ST-P6 | Empty: parameter menghasilkan nol baris → tawarkan melonggarkan filter sebelum mengunduh berkas kosong |
| SCR-N03 | ST-P1 | Empty positif: tidak ada notifikasi baru |
| SCR-N04 | ST-P2 _(v2.0 — U-70)_ | Normal: kolom konfigurasi penyedia kosong adalah keadaan bawaan yang sah, dengan keterangan bahwa sistem tetap berjalan dengan Email (NFR-10). Error: jenis notifikasi tanpa penerima utama. Normal: susunan penerima berlaku untuk tenant aktif saja _(v2.0 — H-49)_ |

## 9.3 Aturan State yang Mengikat

| No | Aturan | Alasan |
|---|---|---|
| S-01 | Tombol yang terkunci karena aturan bisnis ditampilkan nonaktif beserta alasannya; tombol yang terkunci karena wewenang tidak dirender sama sekali | Dua hal berbeda: yang pertama pengguna berhak tahu, yang kedua tidak perlu diketahui |
| S-02 | Setiap keadaan kosong menyebutkan langkah berikutnya, bukan sekadar "Tidak ada data". **Pengecualian: Empty positif** (§9.1) cukup menyatakan tidak ada pekerjaan tertunda _(v2.0 — U-93)_ | Sistem ini menggantikan Excel; pengguna baru perlu dituntun |
| S-03 | Peringatan tidak pernah memblokir. **Galat memblokir butir yang bersangkutan**: pada layar satu objek, galat memblokir penyimpanan; pada proses massal, galat menolak butir itu dan butir lain tetap diproses, kecuali kegagalan proses yang membatalkan seluruhnya (ST-P6). Kegagalan sistem yang dialihkan ke jalur manual (OCR gagal baca) bukan galat. Peringatan dan galat tidak boleh memakai bentuk visual yang sama _(v2.0 — U-87)_ | BR-178 menyebut peringatan lunak, bukan larangan; NFR-15 menolak baris gagal tanpa membatalkan impor |
| S-04 | **Layar hanya-tambah** tidak boleh memiliki tombol ubah maupun hapus dalam keadaan apa pun. Kriteria: layar yang isinya berasal dari riwayat yang diwajibkan hanya-tambah oleh aturan bisnis. Daftarnya: SCR-C14, tab Riwayat Status Komponen di SCR-C13, SCR-E06, SCR-F01, SCR-K02, dan kedua riwayat di SCR-M05. Pengecualian tertulis: tombol Koreksi di SCR-F01 membuat baris pembatalan baru dan tidak mengubah baris yang ada _(v2.0 — H-23, H-34, H-44, U-27, U-71, U-73, U-91)_ | BR-20, BR-65, BR-102, BR-181, NFR-13; PRD-10 § Identitas Akun Sendiri |
| S-05 | Loading tidak pernah menyembunyikan indikator tenant aktif, pada setiap layar yang menampilkannya (§0.2) | K-03 |

---

# 10. Requirement Traceability — Layar ke FR/BR

Ketiga tabel di bawah dibangkitkan dari satu sumber data sehingga tidak dapat saling bertentangan _(v2.0 — U-88, U-95)_: §10.1 memuat satu baris per layar; kolom NFR di §10.1 diambil dari §10.3; §10.2 dihitung dari kolom FR §10.1. Angka jumlah dihitung, tidak disalin _(v2.0 — U-66, U-79)_.

## 10.1 Layar → Requirement

Kolom BR/DD yang berisi "—" berarti tidak ada aturan bisnis yang mengikat layar itu secara khusus, diperiksa terhadap MRD v9.5 dan PRD _(v2.0 — U-69)_. Grup M ditelusuri ke FR-21 bagian Pencabutan, bukan ke kewajiban dua lapis pembuangan BR-08, karena lapis kedua itu sengaja tidak berlaku bagi pengguna _(v2.0 — U-77)_. Rujukan "Section" menunjuk bagian MRD v9.5.

| Layar | FR Terkait | BR / DD Terkait | NFR Terkait |
|---|---|---|---|
| SCR-A01 | FR-21 | BR-08, BR-18 | — |
| SCR-A02 | FR-21 tahap 3–4 | BR-59, BR-167 | — |
| SCR-A03 | FR-21 tahap 5 | BR-59, BR-167 | — |
| SCR-A04 | FR-21 Identitas Akun Sendiri | — | — |
| SCR-A05 | FR-21 | — | — |
| SCR-A06 | FR-21 Prinsip | BR-167 | — |
| SCR-A07 | FR-21 Prinsip | BR-167 | — |
| SCR-A08 | FR-21 | — | — |
| SCR-A09 | FR-21 | — | — |
| SCR-A10 | FR-21 | — | — |
| SCR-B01 | FR-18, FR-08 | BR-74, BR-75, BR-167, BR-170, BR-175 | — |
| SCR-B02 | FR-05, FR-13, FR-15, FR-16 | BR-122 | — |
| SCR-C01 | FR-05, FR-08, FR-20 | BR-74, BR-75, BR-170 | — |
| SCR-C02 | FR-05 Mekanisme Draft | BR-122 | NFR-06 |
| SCR-C03 | FR-05, FR-07, FR-08, FR-09, FR-17, FR-20 | BR-138, BR-165, BR-170 | NFR-13 |
| SCR-C04 | FR-01, FR-02, FR-04, FR-05, FR-08, FR-10 Terima Hibah | BR-03, BR-12, BR-14, BR-109, BR-119, BR-154, BR-161, BR-171, BR-173, BR-174, BR-177, BR-178 | NFR-01, NFR-02, NFR-03 |
| SCR-C05 | FR-05 Input Massal | BR-115, BR-157 | NFR-01, NFR-02, NFR-03, NFR-06, NFR-16 |
| SCR-C06 | FR-05 Impor Excel, Section 9 | BR-119, BR-125, BR-126 | NFR-02, NFR-15 |
| SCR-C07 | FR-05 tahap 2 & 4 | — | NFR-09 |
| SCR-C08 | FR-05 tahap 3 | BR-115 | NFR-09, NFR-16 |
| SCR-C09 | FR-04, FR-05 tahap 8 | BR-12, BR-14, BR-109 | NFR-06 |
| SCR-C10 | FR-06 QR Aset | BR-130 | NFR-04 |
| SCR-C11 | FR-05, FR-17 | BR-102, BR-105, BR-119 | NFR-01, NFR-02, NFR-13, NFR-14 |
| SCR-C12 | FR-07 Tipe A | BR-34, BR-35, BR-170 | — |
| SCR-C13 | FR-07 Tipe B, FR-08 | BR-64, BR-65, BR-68, BR-74 | — |
| SCR-C14 | FR-09, FR-20 | BR-20 | — |
| SCR-C15 | FR-12 Jalur A | BR-35, BR-168, BR-169 | — |
| SCR-C16 | FR-20 | BR-138, BR-164, BR-165 | — |
| SCR-D01 | FR-06 QR Aset | — | NFR-04 |
| SCR-D02 | FR-06 QR Ruangan, FR-03 | BR-58, BR-167 | — |
| SCR-E01 | FR-03 Kode Lokasi Utama | BR-159, BR-162, BR-167 | — |
| SCR-E02 | FR-03 Sub-lokasi, FR-04 | BR-159, BR-162 | — |
| SCR-E03 | FR-03, FR-06 | BR-22, BR-58 | — |
| SCR-E04 | FR-03 Sub-lokasi, FR-04 | BR-159, BR-162 | — |
| SCR-E05 | FR-03 Karakteristik Ruangan | BR-20, BR-22 | — |
| SCR-E06 | FR-03 Karakteristik Ruangan | BR-20, BR-22 | — |
| SCR-E07 | FR-03, FR-06 QR Ruangan, FR-19 | — | — |
| SCR-F01 | FR-10 Koreksi Pemindahan | BR-20 | — |
| SCR-F02 | FR-10 Alur Permanen & Larangan, Pemindahan saat Periode Audit | BR-84, BR-137, BR-138, BR-140 | — |
| SCR-F03 | FR-10 Massal | BR-84, BR-136, BR-137 | — |
| SCR-F04 | FR-10 Peminjaman, FR-11 Master Peminjam | BR-132, BR-147, BR-155, BR-170, BR-175 | — |
| SCR-F05 | FR-10 Peminjaman | BR-132, BR-134, BR-147, BR-155, BR-170 | — |
| SCR-F06 | FR-10 Peminjaman | BR-132, BR-155, BR-175 | — |
| SCR-F08 | FR-10 Antar Tenant (Hibah), FR-19 | BR-28, BR-145, BR-154, BR-165, BR-175, AD-08 | — |
| SCR-F09 | FR-10 Koreksi Pemindahan | BR-20 | — |
| SCR-F11 | FR-10 Buku Perpindahan Antar Tenant | BR-167, BR-175, BR-179, BR-180, DD-50 | — |
| SCR-F12 | FR-10 Antar Tenant (Hibah), FR-19 | BR-154, BR-175 | — |
| SCR-F13 | FR-10 Terima Hibah, FR-05 | BR-154, BR-175 | — |
| SCR-G01 | FR-12 Jalur A, FR-18 | BR-168, BR-169 | — |
| SCR-G02 | FR-12 | BR-51 | NFR-03 |
| SCR-G03 | FR-13 | BR-170 | — |
| SCR-G04 | FR-12 Jalur A, FR-13, FR-04 | BR-52, BR-70, DD-48 | — |
| SCR-G05 | FR-12 Jalur B, FR-13, FR-04 | BR-52, BR-70, DD-48 | — |
| SCR-G06 | FR-13, FR-14 | BR-47, BR-170 | — |
| SCR-G07 | FR-13, FR-19, Section 1.5 | BR-36 | — |
| SCR-G08 | FR-13, Section 1.5 | BR-36 | — |
| SCR-G09 | FR-14 | BR-39, BR-40, BR-41, BR-42, BR-153 | NFR-05 |
| SCR-G10 | FR-15 | BR-43, BR-45, BR-71 | — |
| SCR-G11 | FR-15 | BR-43, BR-45 | — |
| SCR-G12 | FR-14, FR-19, Section 1.5 | — | — |
| SCR-G13 | FR-13 Pembayaran | — | — |
| SCR-G14 | FR-14 | BR-44, BR-46, BR-47 | — |
| SCR-G15 | FR-13 | — | — |
| SCR-H01 | FR-14, Section 8.1 | BR-39, BR-40, BR-41, BR-42 | NFR-05 |
| SCR-H02 | FR-14, Section 8.1 | BR-39, BR-40, BR-41, BR-42 | NFR-05 |
| SCR-H03 | FR-14, Section 8.1 | BR-39, BR-40, BR-41, BR-42 | NFR-05 |
| SCR-H04 | FR-14, Section 8.1 | BR-39, BR-40, BR-41, BR-42 | NFR-03, NFR-05 |
| SCR-H05 | FR-14, FR-15, Section 8.1 | BR-71 | NFR-05 |
| SCR-H06 | FR-14, Section 8.1 | BR-46, BR-47 | NFR-05 |
| SCR-H07 | FR-14, Section 8.1 | BR-153 | NFR-05 |
| SCR-I01 | FR-16 Struktur Tiga Tingkat | BR-92, BR-160 | — |
| SCR-I02 | FR-16 tahap 1 | BR-57 | — |
| SCR-I03 | FR-16 Struktur Tiga Tingkat | BR-92, BR-160 | NFR-11 |
| SCR-I04 | FR-16 tahap 2 | BR-57, BR-78 | — |
| SCR-I05 | FR-16 tahap 2–3, Pengecualian Scan, Enam Skenario | BR-57, BR-82, BR-85, BR-87, BR-147, BR-170 | — |
| SCR-I06 | FR-16 tahap 4, FR-07 Tipe B | BR-64, BR-74 | — |
| SCR-I07 | FR-16 tahap 5, FR-07 Tipe A | BR-89 | — |
| SCR-I08 | FR-16 tahap 6, FR-03 | BR-22, BR-90 | — |
| SCR-I09 | FR-16 tahap 7 | BR-82 | — |
| SCR-I10 | FR-16 tahap 8 | BR-78 | — |
| SCR-I11 | FR-16 Daftar Temuan Audit, tahap 9 | BR-84, BR-92, BR-160 | NFR-12 |
| SCR-I12 | FR-16 Daftar Temuan Audit, tahap 9 | BR-84, BR-92, BR-160 | NFR-12 |
| SCR-I13 | FR-16 tahap 10 | BR-92, BR-160 | NFR-11 |
| SCR-I14 | FR-16 tahap 11, Audit Lintas Tenant, FR-19, Section 1.5 | — | — |
| SCR-I15 | FR-16 Enam Skenario | BR-84 | NFR-12 |
| SCR-I16 | FR-16 Enam Skenario | BR-86 | — |
| SCR-J01 | FR-09 Penghapusan, FR-20 | BR-24, BR-103, BR-138, BR-165 | — |
| SCR-J02 | FR-09, FR-19 | BR-25 | — |
| SCR-J03 | FR-09, FR-19 | BR-25 | — |
| SCR-J04 | FR-09 | BR-25 | — |
| SCR-J05 | FR-09 Penggantian | BR-29 | — |
| SCR-J06 | FR-09 Pelepasan Komponen, FR-07 Tipe B | BR-65, BR-68, BR-74 | — |
| SCR-K01 | FR-17 Dua Jalur Paralel, FR-18 | BR-166, DD-41 | — |
| SCR-K02 | FR-17 Penyimpanan & Kasus Khusus | BR-102 | NFR-13 |
| SCR-K03 | FR-17 Alur Perhitungan | BR-98, BR-103, BR-105, BR-166 | NFR-14 |
| SCR-K04 | FR-17, FR-21 Kewenangan Khusus | BR-171, BR-172, DD-49 | — |
| SCR-L01 | FR-01 Kolom Master Kategori | BR-03, BR-10, BR-161, BR-162, BR-171, BR-174, BR-177, DD-41 | NFR-01 |
| SCR-L02 | FR-01 Kolom Master Kategori | BR-03, BR-161, BR-162, BR-171, BR-174, BR-177, DD-41 | NFR-01 |
| SCR-L03 | FR-01 Kolom Master Kategori | BR-03, BR-161, BR-171, BR-174, BR-177, DD-41 | NFR-01 |
| SCR-L04 | FR-01 Level 3 | BR-10, BR-15, BR-16, BR-178 | NFR-01 |
| SCR-L05 | FR-02 | BR-174 | NFR-01 |
| SCR-L06 | FR-01 Satuan Hitung | BR-177, DD-51 | NFR-01 |
| SCR-L07 | FR-20 seluruhnya | BR-09, BR-57, BR-74, BR-75, BR-138, BR-164, BR-165, BR-170 | — |
| SCR-L08 | FR-10 Master Alasan Pemindahan | — | NFR-01 |
| SCR-L09 | FR-11 Master Mitra | BR-04, BR-152, BR-179 | NFR-01 |
| SCR-L10 | FR-11 Master Donatur | BR-151, BR-179 | — |
| SCR-L11 | FR-11 Master Peminjam | BR-148, BR-155 | — |
| SCR-L12 | FR-17 Referensi Kelompok Pajak | DD-41 | — |
| SCR-L13 | FR-01 Daftar Dikecualikan | BR-16, BR-178 | — |
| SCR-L14 | Section 1.3 | BR-62, BR-140 | — |
| SCR-L15 | FR-03 Kode Lokasi Utama | BR-159, BR-162 | — |
| SCR-L16 | — | BR-06 | — |
| SCR-M01 | FR-21 Jangkauan Admin | BR-167 | — |
| SCR-M02 | FR-21 tahap 1, Identitas Akun Sendiri | BR-179, BR-180, BR-181 | — |
| SCR-M03 | FR-21 tahap 2, Jangkauan Admin | BR-167, BR-179, BR-180, BR-181 | — |
| SCR-M04 | FR-21 Pencabutan, Jangkauan Admin | BR-179, BR-180, BR-181 | — |
| SCR-M05 | FR-21 Pencabutan, Identitas Akun Sendiri | BR-181 | — |
| SCR-N01 | FR-19 seluruhnya | BR-167 | — |
| SCR-N02 | FR-19 seluruhnya | BR-167 | — |
| SCR-N03 | FR-07 Notifikasi, FR-05 Draft, FR-10 Peminjaman, FR-17 | BR-134, BR-172 | NFR-10 |
| SCR-N04 | FR-07 Notifikasi, FR-10 Peminjaman, FR-21 | BR-158, DD-43 | NFR-10 |

## 10.2 Cakupan Terbalik — FR ke Layar

Klaim "Penuh" dari v1.1 tidak dipakai lagi. Kolom Catatan cakupan menyebut isi yang dihitung dan catatan yang masih terbuka _(v2.0 — U-47, U-57, U-60, U-66, U-79, U-88)_.

| FR | Layar Pembawa (dibangkitkan dari §10.1) | Jumlah | Catatan cakupan |
|---|---|---:|---|
| FR-01 Master Kategori 3 Level | SCR-C04, SCR-L01, SCR-L02, SCR-L03, SCR-L04, SCR-L06, SCR-L13 | 7 | Catatan terbuka: angka pemakaian per tenant beserta totalnya menunggu PRD (§0.1) |
| FR-02 Custom Field Dinamis | SCR-C04, SCR-L05 | 2 | — |
| FR-03 Master Lokasi & Ruangan | SCR-D02, SCR-E01, SCR-E02, SCR-E03, SCR-E04, SCR-E05, SCR-E06, SCR-E07, SCR-I08, SCR-L15 | 10 | — |
| FR-04 Penomoran | SCR-C04, SCR-C09, SCR-E02, SCR-E04, SCR-G04, SCR-G05 | 6 | — |
| FR-05 Perolehan Aset | SCR-B02, SCR-C01, SCR-C02, SCR-C03, SCR-C04, SCR-C05, SCR-C06, SCR-C07, SCR-C08, SCR-C09, SCR-C11, SCR-F13, SCR-N03 | 13 | — |
| FR-06 QR Code | SCR-C10, SCR-D01, SCR-D02, SCR-E03, SCR-E07 | 5 | — |
| FR-07 Item Anak Dua Tipe | SCR-C03, SCR-C12, SCR-C13, SCR-I06, SCR-I07, SCR-J06, SCR-N03, SCR-N04 | 8 | — |
| FR-08 Penanda Aset & Statistik | SCR-B01, SCR-C01, SCR-C03, SCR-C04, SCR-C13 | 5 | — |
| FR-09 Siklus Hidup Aset | SCR-C03, SCR-C14, SCR-J01, SCR-J02, SCR-J03, SCR-J04, SCR-J05, SCR-J06 | 8 | Penghapusan, penggantian, pelepasan komponen, dan riwayat. **Hibah keluar organisasi belum punya requirement dan ditunda** (D-6, U-60); hibah antar tenant ada di FR-10 |
| FR-10 Pemindahan Aset | SCR-C04, SCR-F01, SCR-F02, SCR-F03, SCR-F04, SCR-F05, SCR-F06, SCR-F08, SCR-F09, SCR-F11, SCR-F12, SCR-F13, SCR-L08, SCR-N03, SCR-N04 | 15 | Empat bentuk: permanen, massal, peminjaman (termasuk pinjam antar tenant), hibah antar tenant beserta Buku Perpindahan. Catatan terbuka: tindakan pemulihan Tertahan (SCR-F11) |
| FR-11 Master Mitra/Donatur/Peminjam | SCR-F04, SCR-L09, SCR-L10, SCR-L11 | 4 | — |
| FR-12 Pemeliharaan Jalur A & B | SCR-C15, SCR-G01, SCR-G02, SCR-G04, SCR-G05 | 5 | — |
| FR-13 Purchase Order | SCR-B02, SCR-G03, SCR-G04, SCR-G05, SCR-G06, SCR-G07, SCR-G08, SCR-G13, SCR-G15 | 9 | Enam status: Draft (SCR-G04/G05), Terbit (SCR-G08), Dalam Pengerjaan dan Selesai (otomatis, dinyatakan di SCR-G06), Ditutup (SCR-G12), Dibatalkan (SCR-G15). Tiga status pembayaran (SCR-G13). Catatan terbuka: nasib sesi kerja saat PO dibatalkan |
| FR-14 Sesi Kerja & Eksekusi Vendor | SCR-G06, SCR-G09, SCR-G12, SCR-G14, SCR-H01, SCR-H02, SCR-H03, SCR-H04, SCR-H05, SCR-H06, SCR-H07 | 11 | ~~Catatan terbuka: ambang peringatan menjelang batas 60 hari (SCR-G09)~~ _(dijawab 24 Okt 2026: H-7, G-199)_ |
| FR-15 Usulan Status & Tindak Lanjut | SCR-B02, SCR-G10, SCR-G11, SCR-H05 | 4 | — |
| FR-16 Audit & Stock Opname | SCR-B02, SCR-I01, SCR-I02, SCR-I03, SCR-I04, SCR-I05, SCR-I06, SCR-I07, SCR-I08, SCR-I09, SCR-I10, SCR-I11, SCR-I12, SCR-I13, SCR-I14, SCR-I15, SCR-I16 | 17 | Tiga tingkat; enam skenario: cocok (SCR-I05), ruangan lain (SCR-I15), tidak ditemukan (SCR-I09), temuan bertentangan digabung (SCR-I11/I12), kondisi berbeda dengan urutan temuan dulu (SCR-I05), barang tak terdaftar (SCR-I16); pengecualian scan (SCR-I05) |
| FR-17 Penyusutan | SCR-C03, SCR-C11, SCR-K01, SCR-K02, SCR-K03, SCR-K04, SCR-L12, SCR-N03 | 8 | — |
| FR-18 Dashboard | SCR-B01, SCR-G01, SCR-K01 | 3 | Dua belas butir FR-18 dan tujuh Isi Dashboard Tambahan di PRD-11 (SCR-B01) |
| FR-19 Laporan & Dokumen | SCR-E07, SCR-F08, SCR-F12, SCR-G07, SCR-G12, SCR-I14, SCR-J02, SCR-J03, SCR-N01, SCR-N02 | 10 | Dua belas keluaran (SCR-N01); dokumen cetak dibuka dari layar modulnya |
| FR-20 Master Status Aset | SCR-C01, SCR-C03, SCR-C14, SCR-C16, SCR-J01, SCR-L07 | 6 | Delapan status bawaan, tiga penanda perilaku, empat kondisi transaksi dalam daftar tertutup, dan draft sebagai pita |
| FR-21 Pengguna, Role & Akses | SCR-A01, SCR-A02, SCR-A03, SCR-A04, SCR-A05, SCR-A06, SCR-A07, SCR-A08, SCR-A09, SCR-A10, SCR-K04, SCR-M01, SCR-M02, SCR-M03, SCR-M04, SCR-M05, SCR-N04 | 17 | — |

## 10.3 NFR yang Berdampak Langsung ke UI

NFR-07 (portabilitas penyimpanan) dan NFR-08 (skalabilitas riwayat) adalah urusan infrastruktur dan tidak berdampak langsung ke antarmuka. Nama aturan mengikuti PRD-13 _(v2.0 — U-83, U-95)_.

| NFR | Dampak UI | Layar Terdampak |
|---|---|---|
| NFR-01 Kualitas Data | Field berisiko variasi penulisan memakai dropdown/master/autocomplete. Teks bebas hanya untuk field yang unik per unit (nomor seri, catatan, keterangan) | SCR-C04, SCR-C05, SCR-C11, SCR-L01, SCR-L02, SCR-L03, SCR-L04, SCR-L05, SCR-L06, SCR-L08, SCR-L09 |
| NFR-02 Validasi Input | Input aset baru: tanggal perolehan lengkap lewat date-picker, rentang 1 Januari 1950 s/d hari ini. Impor dan data lama: tahun dalam rentang, bulan dan tanggal boleh kosong | SCR-C04, SCR-C05, SCR-C06, SCR-C11 |
| NFR-03 Kompresi Gambar | Indikator kompresi saat unggah foto; tidak ada pilihan kualitas bagi pengguna | SCR-C04, SCR-C05, SCR-G02, SCR-H04 |
| NFR-04 Kompatibilitas QR | QR aset berisi nomor polos; wajib terbaca tanpa koneksi | SCR-C10, SCR-D01 |
| NFR-05 Keamanan Akses Vendor | Portal Vendor tanpa navigasi aplikasi; token berakhir bersama sesi; lingkup satu PO | SCR-G09, SCR-H01, SCR-H02, SCR-H03, SCR-H04, SCR-H05, SCR-H06, SCR-H07 |
| NFR-06 Konkurensi | Tombol Finalkan terkunci selama proses agar tidak terbit nomor ganda | SCR-C02, SCR-C05, SCR-C09 |
| NFR-09 Biaya Perangkat Lunak | _(diubah 25 Sep 2026)_ Pembacaan invoice memakai Gemini API tier gratis, pengecualian tertulis NFR-09 ([ADR-0011](../adr/0011-pembacaan-invoice-gemini.md)); pemberitahuan pengiriman data ke Google tampil sebelum unggah, hasil baca wajib dikonfirmasi, dan kegagalan baca atau kuota habis dialihkan ke isian manual | SCR-C07, SCR-C08 |
| NFR-10 Kesiapan Integrasi Notifikasi | Kolom konfigurasi penyedia disediakan kosong; sistem tetap berjalan dengan Email | SCR-N03, SCR-N04 |
| NFR-11 Integritas Penutupan Periode | Tombol Tutup Periode terkunci beralasan sampai seluruh prasyarat terpenuhi | SCR-I03, SCR-I13 |
| NFR-12 Konsistensi Temuan | Penggabungan temuan bertentangan berjalan otomatis dan ditampilkan sebagai satu baris yang menyebut kedua sesi asal | SCR-I11, SCR-I12, SCR-I15 |
| NFR-13 Ketertelusuran Penyusutan | Tidak ada tombol ubah/hapus pada riwayat penyusutan; koreksi tampil sebagai baris penyesuaian | SCR-C03, SCR-C11, SCR-K02 |
| NFR-14 Kesegaran Nilai Buku | Peringatan perhitungan ulang seketika saat mengubah nilai/masa manfaat/kelompok pajak | SCR-C11, SCR-K03 |
| NFR-15 Integritas Impor | Baris gagal ditampilkan beserta alasan dan tidak dipaksa masuk; pelonggaran hanya foto dan kelengkapan tanggal perolehan | SCR-C06 |
| NFR-16 Ketepatan Pembagian Biaya | Pratinjau pembagian biaya lain-lain dengan penegasan sisa pembulatan | SCR-C05, SCR-C08 |

---

# 11. Catatan Penyerahan ke Figma

Ditulis ulang untuk Figma; sasaran Google Stitch di v1.1 sudah tidak dipakai _(v2.0 — U-03, keputusan pemilik proyek 10 September 2026)_. Nomor `ST-` dipertahankan identik walau isinya berubah. Bagian ini memuat **isi minimum yang dibutuhkan sesi 9**; keputusan rinci design system diambil di sesi itu.

## 11.1 Pembagian pekerjaan Figma

| Sesi | Cakupan |
|---|---|
| 9 | Design system (token dari `docs/design/FOUNDATION.md`) + lima komponen bersama ST-04 |
| 10 | Grup A (10 layar), Grup B (2 layar), Grup M (5 layar) = 17 layar, beserta dua kerangka aplikasi, lalu penutupan register audit |
| 22 Sep 2026 (di luar sepuluh sesi audit) | Grup L — Master Data (15 layar, halaman 3), disertai pola tabel master baku: pencarian, pilih-banyak + pilih-semua, hapus kontekstual, sortir per kolom |

Grup lain menyusul di luar sepuluh sesi audit, mengikuti urutan fase `docs/ROADMAP.md`.

### Susunan berkas dan halaman _(v2.1, ditetapkan 22 September 2026 — menggantikan v2.0)_

**Satu berkas desain untuk seluruh sistem, satu halaman per grup layar** (menggantikan susunan v2.0 "satu halaman untuk seluruh grup sisa"; Grup L sempat berbagi halaman 3 dengan judul "Grup Layar Lain" sebelum keputusan ini):

| Halaman | Isi |
|---|---|
| 1 | Design system dan lima komponen bersama (ST-04) |
| 2 | Dua kerangka aplikasi beserta Grup A, B, dan M — jatah sesi 9 dan 10 |
| 3 | Grup L — Master Data (15 layar) |
| 4 | Grup C — Aset (16 layar) |
| 5 | Grup D — Scan QR (2 layar, lebar mobile) |
| 6 | Grup E — Lokasi & Ruangan (10 frame: SCR-E01, E02, E03 sebagai 4 frame tab penuh, E04, E05, E06, E07) |
| 7 | Grup F — Pemindahan (16 frame: SCR-F01, F02, F03 mobile, F04, F05, F06, F08, F09, F11, F12, F13) |
| 8 | Grup G — Pemeliharaan & Purchase Order (19 frame: SCR-G01, G02, G03, G04, G05, G06 sebagai 5 frame tab penuh, G07, G08, G09 mobile, G10 mobile, G11, G12, G13, G14, G15) |
| 9 | Grup H — Portal Vendor (7 frame mobile: SCR-H01–H07, satu baris urut alur) |
| 10 | Grup I — Audit & Stock Opname (16 frame: SCR-I01, I02, I03, I04 mobile, I05 mobile, I06 mobile, I07 mobile, I08 mobile, I09 mobile, I10 mobile, I11, I12, I13, I14, I15 mobile, I16 mobile) |
| 11 | Grup J — Penghapusan & Penggantian (6 frame: SCR-J01, J02, J03, J04, J05, J06) |
| 12 | Grup K — Penyusutan (4 frame: SCR-K01, K02, K03, K04) |
| 13 | Grup N — Laporan, Dokumen & Notifikasi (4 frame: SCR-N01, N02, N03, N04) — grup layar terakhir; seluruh Grup A–N kini lengkap di Figma |

Judul halaman mengikuti nama grup yang mengisinya, mis. `4 · Grup C — Aset`. Frame di dalam satu halaman tetap berjajar satu baris berjudul, sama seperti v2.0.

Alasan v2.0 (batas jumlah halaman per berkas di paket Figma proyek) diuji ulang 22 September 2026: membuat halaman ke-4 berhasil tanpa penolakan sistem, sehingga batas itu tidak (atau belum) tercapai pada paket yang sedang dipakai. Keputusan pemilik proyek 22 September 2026: pindah ke satu halaman per grup untuk navigasi yang lebih rapi; bila suatu saat pembuatan halaman baru ditolak karena batas paket, kembali ke pola v2.0 (gabung ke halaman bersama) untuk grup-grup berikutnya.

**Berkas sesi 9–10** _(ditetapkan 22 September 2026)_: [Sistem Inventaris Aset — Paroki St. Yakobus](https://www.figma.com/design/imqvNls3MUlzaPLksTmrua), tim Squarefood. Halaman: `1 · Design System & Komponen Bersama` (terisi sesi 9) · `2 · Kerangka Aplikasi + Grup A, B, M` (terisi sesi 10 — dua kerangka aplikasi, 17 layar) · `3 · Grup L — Master Data` (15 layar) · `4 · Grup C — Aset` (16 layar) · `5 · Grup D — Scan QR` (2 layar, lebar mobile) · `6 · Grup E — Lokasi & Ruangan` (10 frame, lebar desktop) · `7 · Grup F — Pemindahan` (16 frame, section Desktop/Mobile) · `8 · Grup G — Pemeliharaan & Purchase Order` (19 frame, section Desktop/Mobile) · `9 · Grup H — Portal Vendor` (7 frame, lebar mobile) · `10 · Grup I — Audit & Stock Opname` (16 frame, campuran desktop/mobile, struktur bertingkat 4 lapis) · `11 · Grup J — Penghapusan & Penggantian` (6 frame, lebar desktop) · `12 · Grup K — Penyusutan` (4 frame, lebar desktop, next-to) · `13 · Grup N — Laporan, Dokumen & Notifikasi` (4 frame, lebar desktop, next-to + below). Nama variabel Figma berjenjang mengikuti struktur `tailwind.config` (mis. `accent/700`, `tenant/sy` — `/` setara `.`/`-` di kode). Rincian nama variabel dan komponen ada di `docs/handoff/2026-09-22-audit-uib-sesi-9.md`; hasil sesi 10 ada di `docs/handoff/2026-09-22-audit-uib-sesi-10.md`; hasil Grup L ada di `docs/handoff/2026-09-22-uib-grup-l.md`; hasil Grup C ada di `docs/handoff/2026-09-22-uib-grup-c.md`; hasil Grup D ada di `docs/handoff/2026-09-22-uib-grup-d.md`; hasil Grup E ada di `docs/handoff/2026-09-22-uib-grup-e.md`; hasil Grup F ada di `docs/handoff/2026-09-23-uib-grup-f.md`; hasil Grup G ada di `docs/handoff/2026-09-23-uib-grup-g.md`; hasil Grup H ada di `docs/handoff/2026-09-23-uib-grup-h.md`; hasil Grup I ada di `docs/handoff/2026-09-23-uib-grup-i.md`; hasil Grup J ada di `docs/handoff/2026-09-23-uib-grup-j.md`; hasil Grup K ada di `docs/handoff/2026-09-23-uib-grup-k.md`; hasil Grup N ada di `docs/handoff/2026-09-23-uib-grup-n.md`.

## 11.2 Saran pemakaian

| No | Saran | Alasan |
|---|---|---|
| ST-01 | Pakai ID `SCR-xNN` beserta nama layarnya sebagai nama frame, misalnya `SCR-C03 Detail Aset`. Kelompokkan frame per grup layar dengan baris berjudul di dalam halaman, mengikuti susunan berkas §11.1 _(diubah 21 September 2026)_ | Menjaga jejak ke §7–§10 saat desain berkembang, dan membuat pencarian di panel layer langsung menemukan layarnya |
| ST-02 | Kerjakan Grup A, B, dan M lebih dulu, sesuai §11.1 | Ketiganya fase pengembangan yang sedang berjalan; Grup A dan B menentukan kerangka aplikasi yang dipakai ulang seluruh sistem |
| ST-03 | Rancang SCR-I05 dan Grup H sebagai mobile-first sungguhan, bukan hasil perkecilan | Keduanya layar dengan pengulangan tertinggi di lapangan (RP-01, RP-02) |
| ST-04 | Buat lima komponen bersama lebih dulu: **Penanda Status** (Kanal 1, empat kelompok dari tiga penanda perilaku), **Penanda Kondisi Transaksi** (Kanal 2, empat kondisi daftar tertutup beserta variannya), **Pita Draft** (Kanal 3), **Indikator Tenant Aktif** (tiga tenant, keadaan dapat diklik dan tidak dapat diklik), **Kartu Hasil Scan** | Kelima komponen muncul di puluhan layar; membuatnya belakangan berarti mengulang pekerjaan. Isi Kanal 2 mengikuti PRD-02, bentuknya mengikuti `FOUNDATION.md` (§4.4) |
| ST-05 | Jangan membuat satu frame untuk dua role dengan tombol yang disembunyikan bergantian | Perbedaan wewenang antar role terlalu besar; lebih aman satu frame satu susunan aksi |
| ST-06 | Jangan membuat frame apa pun untuk layar bernilai — pada §7 | Batasan K-04 |
| ST-07 | Ambil warna, huruf, radius, dan bayangan **hanya** dari token `FOUNDATION.md` §5; radius nol dipertahankan | Blueprint sengaja tidak menyebut warna (H-8); satu-satunya pemegang nilai visual adalah `FOUNDATION.md` |
| ST-08 | Beri nama layer teks dengan kunci `lang/id/` yang tertulis di §5 (`ui.<grup>.<kunci>`); isi frame dengan teks Indonesia sebagai contoh | Teks jadi tinggal di `lang/id/`, bukan di desain (K-11, ADR-0010) |
| ST-09 | Untuk setiap layar, gambar keadaan Normal ditambah keadaan §9.2 yang mengubah tata letak: kosong, galat yang memblokir, dan tombol nonaktif beserta alasannya | §9 mewajibkan keadaan itu ada; yang tidak digambar akan ditebak saat dibangun |
| ST-10 | Gambar dua kerangka aplikasi terpisah (komputer dan ponsel) beserta Halaman Pesan (ST-P8), bukan satu kerangka yang diperkecil | §4.1, §4.2, dan pola ST-P8 |
| ST-11 | Jangan menggambar tema gelap | Palet tema gelap masih berstatus Proposed (ADR-0009, temuan U-14) |
| ST-12 | Bila desain menuntut aturan yang belum ada, hentikan dan laporkan — jangan mengarang aturan di Figma | `docs/ROADMAP.md` §22; aturan yang perlu berubah naik ke PRD lebih dulu |

## 11.3 Yang wajib dibaca sesi 9 sebelum menggambar

- `docs/design/FOUNDATION.md` — token, tiga kanal penanda, peta ke shadcn/ui. Beku.
- Blueprint ini: §4 (kerangka aplikasi dan penanda), §5 (elemen per layar), §8 (prioritas perangkat), §9 (keadaan).
- `docs/design/AUDIT_UIB.md` — temuan yang masih terbuka, terutama daftar kondisi transaksi di `FOUNDATION.md` yang tertinggal dari PRD-02 (§4.4) dan ditimbang ulang di sesi 9.

---

Akhir UI Blueprint v2.0. Blueprint ini tidak mengubah satu pun Business Rule, Functional Requirement, Role, aturan Tenant, maupun lifecycle pada MRD v9.5 dan PRD yang berlaku.
