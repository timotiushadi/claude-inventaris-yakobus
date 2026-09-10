<!--
  SALINAN PROVENANCE — JANGAN DISUNTING.
  Hasil ekstraksi mentah dari docs/requirement/UI_Blueprint_Inventaris_v9_5_UIB_v1_1.docx
  sha256 sumber : 0ca540d22724a8f86a76952d1264059c36167b727b46eb5c4aa29ff924b06331
  Isi di bawah baris penutup komentar ini adalah teks dokumen apa adanya:
  tanpa perbaikan ejaan, tanpa penataan ulang, tanpa penilaian, tanpa penambahan.
  Satu-satunya penyesuaian mekanis: tabel Word ditulis ulang sebagai tabel pipa
  Markdown (baris pertama menjadi header + baris pemisah), dan karakter "|" di
  dalam sel di-escape menjadi "\|". Urutan, kata, dan angka tidak diubah.
  Dokumen .docx asli tetap berada di docs/requirement/ dan tidak dihapus.
-->

UI/UX BLUEPRINT — UIB v1.0
Struktur UI Sebelum Desain Visual
Sistem Inventaris Aset — Paroki St. Yakobus
Paroki St. Yakobus (SY) · Kapel John Paul II (JP) · Stasi Agustinus (AG)
Turunan dari Master Requirement v9.5 — CONSOLIDATED CURRENT
Step 1 dari tahap UI/UX Design — bahan pembuatan screen di Google Stitch
Blueprint ini TIDAK mengubah Business Rule, Functional Requirement, Role, aturan Tenant, maupun lifecycle pada Master Requirement v9.5


# 0. Batasan Blueprint

Blueprint ini tidak menambah, mengubah, atau menafsirkan ulang Business Rule, Functional Requirement, Role, aturan Tenant, maupun lifecycle yang sudah ditetapkan pada MRD v9.5. Seluruh isi di bawah ini adalah penerjemahan struktural dari requirement yang sudah ada.

| No | Batasan yang Dipatuhi | Dasar di MRD v9.5 |
|---|---|---|
| K-01 | Satu sesi hanya memiliki SATU tenant aktif. Tidak ada tampilan gabungan lintas tenant | BR-167, FR-21 tahap 4–5 |
| K-02 | Tidak ada dashboard agregat lintas tenant | BR-167, FR-18 |
| K-03 | Tenant aktif wajib terlihat jelas dan permanen di layar | FR-21 tahap 4 |
| K-04 | Tidak ada screen atau tombol aksi yang role-nya tidak berwenang. Menu yang tidak berwenang disembunyikan, bukan sekadar dinonaktifkan | Section 8 |
| K-05 | QR Aset (nomor polos) dan QR Ruangan (URL halaman) adalah dua objek berbeda dengan alur berbeda | FR-06 |
| K-06 | Status Aset dan Kondisi Transaksi ("sedang dalam PO", "sedang dipinjamkan", "draft") tidak boleh ditampilkan sebagai satu jenis penanda visual | FR-20 — Batas Penanda, BR-170 |
| K-07 | Vendor bukan role sistem. Interface vendor terpisah total dari shell aplikasi utama, akses via token per PO/sesi kerja | FR-14, FR-21 Batasan, NFR-05 |
| K-08 | Draft aset wajib dapat dibedakan jelas dari aset final; draft tidak masuk statistik dan tidak masuk audit | FR-05 Mekanisme Draft, BR-122 |
| K-09 | Tanda tangan dilakukan fisik. Tidak ada screen "tanda tangan" di sistem — hanya cetak dan unggah hasil scan | Section 1.5 Out of Scope |
| K-10 | Tidak ada approval berjenjang di dalam sistem untuk pemindahan, pemeliharaan, dan penghapusan | Section 1.5 Out of Scope |


Catatan penomoran. Setiap screen diberi ID SCR-xNN. ID ini dipakai sebagai referensi di Section 7, 8, 9, dan 10, serta disarankan dipakai sebagai nama frame di Google Stitch.


# 1. User Personas

Tujuh role sistem menghasilkan tujuh persona. Vendor dicatat sebagai aktor eksternal, bukan persona pengguna sistem.

| Persona | Role | Konteks Kerja Sehari-hari | Perangkat Utama | Frekuensi Pakai | Kebutuhan UI Utama | Yang TIDAK Boleh Muncul |
|---|---|---|---|---|---|---|
| P-01 Admin Sistem | Admin | Duduk di sekretariat. Menyiapkan dan merawat seluruh master data, akun, dan role. Menjalankan impor Excel dan koreksi berskala besar | Laptop / desktop | Padat di awal, jarang setelah stabil | Tabel padat data, form panjang, wizard impor, umpan balik validasi yang rinci | Halaman kerja vendor; layar sesi audit sebagai pelaksana lapangan |
| P-02 Petugas Inventaris | Inventaris | Operator pelaksana harian. Mondar-mandir antar ruangan, mencatat aset baru, memindahkan, membuka sesi kerja vendor, menindak temuan | Ponsel (lapangan) + laptop (kantor) | Harian | Scan QR cepat, form ringkas satu tangan, daftar tugas yang jelas, dapat menggantung pekerjaan lalu dilanjutkan | Kelola user & role; kelola master Mitra/Donatur; impor Excel |
| P-03 Sie Sarpras | Sie Sarpras | Kepala fasilitas. Menugaskan Inventaris, menyusun PO, ikut mencatat aset dan pemindahan. Penandatangan fisik PO dan Draft Konfirmasi | Laptop + ponsel | Mingguan | Ringkasan pekerjaan, pembuatan PO, cetak dokumen | Sesi kerja vendor; persetujuan usulan vendor; periode audit; penghapusan; master data |
| P-04 Bendahara | Bendahara | Melihat sisi nilai: nilai perolehan, nilai buku, penyusutan, pengeluaran pemeliharaan | Laptop | Bulanan / tutup tahun | Dashboard angka, filter periode, ekspor .xlsx dan .pdf | Seluruh tombol aksi operasional (input, pindah, hapus, PO, audit) |
| P-05 Sekretariat | Sekretariat | Penerima notifikasi utama. Melihat dashboard dan laporan, mengarsipkan dokumen | Laptop | Harian (pasif) | Pusat notifikasi, daftar laporan, pencarian aset | Seluruh tombol aksi operasional |
| P-06 Romo (Kepala Paroki) | Romo | Penandatangan fisik BA Penghapusan, PO, dan BA Rekap Audit di seluruh tenant. Di dalam sistem hanya memantau | Ponsel / tablet | Sesekali | Ringkasan tingkat tinggi, dokumen siap cetak, tampilan besar dan sederhana | Seluruh tombol aksi operasional; tombol "tanda tangan" digital |
| P-07 Auditor | Auditor | Internal per tenant. Menjalankan stock opname keliling ruangan, scan aset satu per satu, mencatat temuan | Ponsel (dominan) | Musiman (periode audit) | Alur scan berulang yang cepat, penghitung progres, kemampuan menggantung sesi | Edit field aset; ubah karakteristik ruangan; buka/tutup periode; tutup temuan |



## Aktor eksternal (bukan persona sistem)


| Aktor | Sifat | Cara Masuk | Lingkup | Dasar |
|---|---|---|---|---|
| X-01 Vendor | Pihak ketiga, tidak punya akun dan tidak punya role | Tautan + token yang diterbitkan Inventaris saat membuka sesi kerja. Token berakhir bersama sesi | Hanya satu PO dan hanya aset yang terdaftar di PO tersebut | FR-14, NFR-05, FR-21 Batasan |



# 2. Primary Task Setiap Role

Kolom "Screen Masuk" menunjuk titik awal alur; ID lengkap ada di Section 5.

## P-01 Admin


| Prioritas | Tugas Utama | Screen Masuk |
|---|---|---|
| 1 | Menyiapkan & merawat master kategori tiga level | SCR-L01 |
| 2 | Menyiapkan master lokasi & ruangan | SCR-E01 |
| 3 | Membuat akun pengguna dan memberi role per tenant | SCR-M01 |
| 4 | Menjalankan impor Excel dan menindak baris gagal | SCR-C06 |
| 5 | Mengelola master Mitra (khusus Admin tenant SY), Donatur, Peminjam | SCR-L09 / L10 / L11 |
| 6 | Mengelola Master Status Aset & penanda perilakunya | SCR-L07 |
| 7 | Menjalankan Penerapan Ulang Klasifikasi Finansial | SCR-K04 |
| 8 | Membuka Periode Stock Opname | SCR-I02 |



## P-02 Inventaris


| Prioritas | Tugas Utama | Screen Masuk |
|---|---|---|
| 1 | Mencatat aset baru (tunggal & massal) sampai terbit nomor + QR | SCR-C04 / SCR-C05 |
| 2 | Memindahkan aset dan mencatat peminjaman/pengembalian | SCR-F02 / SCR-F04 / SCR-F06 |
| 3 | Membuka sesi kerja vendor dan menerbitkan token | SCR-G09 |
| 4 | Menyetujui / menolak usulan status dari vendor | SCR-G10 |
| 5 | Menindak & menutup Daftar Tindak Lanjut | SCR-G11 |
| 6 | Menindak & menutup Daftar Temuan Audit | SCR-I11 |
| 7 | Mencatat penghapusan sampai unggah BA final | SCR-J01 |
| 8 | Menutup Periode Stock Opname | SCR-I13 |



## P-03 Sie Sarpras


| Prioritas | Tugas Utama | Screen Masuk |
|---|---|---|
| 1 | Membuat PO rutin & insidental | SCR-G04 / SCR-G05 |
| 2 | Meninjau rekomendasi pemeliharaan bulan berjalan | SCR-G01 |
| 3 | Mencetak PO untuk ditandatangani | SCR-G07 |
| 4 | Mencatat & mengedit aset, memindahkan aset | SCR-C04 / SCR-F02 |
| 5 | Mengelola karakteristik ruangan | SCR-E05 |
| 6 | Mengubah status aset di luar audit | SCR-C03 |



## P-04 Bendahara


| Prioritas | Tugas Utama | Screen Masuk |
|---|---|---|
| 1 | Melihat total nilai perolehan vs nilai buku | SCR-B01 |
| 2 | Melihat ringkasan & riwayat penyusutan | SCR-K01 |
| 3 | Mengunduh laporan aset lengkap (.xlsx) | SCR-N01 |
| 4 | Mengunduh rekap & detail pengeluaran pemeliharaan | SCR-N01 |
| 5 | Menerima pemberitahuan Penerapan Ulang Klasifikasi Finansial | SCR-N03 |



## P-05 Sekretariat


| Prioritas | Tugas Utama | Screen Masuk |
|---|---|---|
| 1 | Memantau notifikasi sistem | SCR-N03 |
| 2 | Mencari & melihat data aset | SCR-C01 |
| 3 | Mengunduh laporan dan dokumen | SCR-N01 |
| 4 | Memantau progres periode stock opname | SCR-B01 |



## P-06 Romo


| Prioritas | Tugas Utama | Screen Masuk |
|---|---|---|
| 1 | Melihat ringkasan kondisi aset tenant aktif | SCR-B01 |
| 2 | Membuka & mencetak dokumen yang perlu ditandatangani (PO, BA Penghapusan, BA Rekap Audit, BA Hibah) | SCR-N01 |



## P-07 Auditor


| Prioritas | Tugas Utama | Screen Masuk |
|---|---|---|
| 1 | Memulai / melanjutkan sesi audit ruangan | SCR-I05 |
| 2 | Scan QR aset satu per satu | SCR-I05 |
| 3 | Menghitung Item Anak Tipe B & memeriksa Tipe A | SCR-I06 / SCR-I07 |
| 4 | Menandai manual aset tidak ditemukan | SCR-I09 |
| 5 | Mengubah status aset saat audit | SCR-I05 |
| 6 | Menutup sesi ruangan | SCR-I10 |



# 3. Information Architecture

Struktur ini berlaku di dalam satu tenant aktif. Tidak ada simpul di atas tenant selain Pemilihan Tenant.

| [LOGIN] └── [PEMILIHAN TENANT]  ← hanya tenant yang punya baris role eksplisit └── ═══ APLIKASI (satu tenant aktif) ═══ │ ├── 1. DASHBOARD │ ├── 2. ASET │     ├── 2.1 Daftar Aset (final) │     ├── 2.2 Draft Aset               ← segmen terpisah │     ├── 2.3 Detail Aset │     │       ├── Ringkasan & Custom Field │     │       ├── Item Anak Tipe A (kewajiban berjadwal) │     │       ├── Item Anak Tipe B (komponen fisik) │     │       ├── Jadwal Pemeliharaan │     │       ├── Riwayat Status │     │       ├── Riwayat Pemindahan │     │       ├── Riwayat Pemeliharaan │     │       ├── Riwayat Penyusutan │     │       └── Foto & Dokumen │     ├── 2.4 Catat Aset Baru │     │       ├── Input Tunggal │     │       ├── Input Massal │     │       └── Impor Excel          ← Admin saja │     └── 2.5 Cetak Stiker QR │ ├── 3. SCAN                            ← titik masuk lapangan │     ├── 3.1 Pemindai QR Aset │     └── 3.2 Halaman QR Ruangan │ ├── 4. LOKASI & RUANGAN │     ├── 4.1 Lokasi Utama │     ├── 4.2 Ruangan │     └── 4.3 Detail Ruangan (karakteristik · aset · QR · riwayat) │ ├── 5. PEMINDAHAN │     ├── 5.1 Riwayat Pemindahan │     ├── 5.2 Pemindahan Permanen │     ├── 5.3 Pemindahan Massal │     ├── 5.4 Peminjaman Aktif │     └── 5.5 Antar Tenant (Pinjam · Hibah) │ ├── 6. PEMELIHARAAN & PO │     ├── 6.1 Rekomendasi Rutin │     ├── 6.2 Pemeliharaan Tanpa Vendor │     ├── 6.3 Purchase Order │     ├── 6.4 Sesi Kerja Vendor │     ├── 6.5 Usulan Status Vendor │     └── 6.6 Daftar Tindak Lanjut     ← sumber: usulan vendor │ ├── 7. AUDIT & STOCK OPNAME │     ├── 7.1 Periode Stock Opname │     ├── 7.2 Sesi Audit Ruangan │     ├── 7.3 Daftar Temuan Audit      ← sumber: stock opname │     └── 7.4 BA Rekap Audit │ ├── 8. PENGHAPUSAN & PENGGANTIAN │     ├── 8.1 Proses Penghapusan │     ├── 8.2 Penggantian Aset │     └── 8.3 Pelepasan Komponen Tipe B │ ├── 9. PENYUSUTAN │     ├── 9.1 Ringkasan Penyusutan │     ├── 9.2 Eksekusi Tahunan │     └── 9.3 Penerapan Ulang Klasifikasi Finansial │ ├── 10. LAPORAN & DOKUMEN │ ├── 11. MASTER DATA                    ← Admin │     ├── Kategori (3 level) · Custom Field │     ├── Satuan Hitung │     ├── Status Aset │     ├── Alasan Pemindahan │     ├── Mitra · Donatur · Peminjam │     ├── Kelompok Pajak (referensi) │     ├── Kata Kunci Barang Habis Pakai │     └── Divisi Pengelola │ ├── 12. PENGGUNA & AKSES               ← Admin │ └── 13. NOTIFIKASI · PROFIL ═══ DI LUAR SHELL UTAMA ═══ [PORTAL VENDOR]  ← akses token per PO, tanpa akun, tanpa navigasi aplikasi |
|---|


Catatan pemisahan yang disengaja:

| Pemisahan | Alasan | Dasar |
|---|---|---|
| Daftar Aset vs Draft Aset dipisah, bukan sekadar filter | Draft belum bernomor, tidak masuk statistik, tidak masuk audit | BR-122, FR-05 |
| Daftar Tindak Lanjut (6.6) vs Daftar Temuan Audit (7.3) | Sumbernya berbeda: usulan vendor vs stock opname | FR-16 Daftar Temuan Audit |
| Scan (3) berdiri sendiri, bukan anak menu Aset | Titik masuk lapangan yang dipakai lintas modul | FR-06 |
| Portal Vendor di luar pohon navigasi | Vendor bukan pengguna sistem | FR-21 Batasan |



# 4. Global Navigation


## 4.1 Struktur Shell — Desktop


| Zona | Isi | Perilaku |
|---|---|---|
| Top Bar kiri | Logo sistem + nama sistem | Tautan ke Dashboard |
| Top Bar tengah | Indikator Tenant Aktif — kode + nama tenant + warna pembeda per tenant. Wajib terlihat di SEMUA screen | Diklik → membuka Tenant Switcher (SCR-A03). Bila pengguna hanya punya satu tenant, indikator tetap tampil tetapi tidak dapat diklik |
| Top Bar kanan | Pencarian global (nomor aset / nama barang) · Lonceng notifikasi + jumlah · Menu profil | Pencarian hanya menjangkau tenant aktif |
| Sidebar kiri | 13 grup menu Section 3, hanya grup yang role-nya berwenang | Grup tanpa wewenang tidak dirender sama sekali |
| Area konten | Breadcrumb → Judul screen → Aksi utama kanan atas → Isi | — |
| Bar bawah kontekstual | Muncul hanya saat mode multi-pilih (pemindahan massal, cetak stiker massal) | Menampilkan jumlah terpilih + aksi |



## 4.2 Struktur Shell — Mobile


| Zona | Isi |
|---|---|
| Header | Tombol menu · Chip Tenant Aktif (selalu tampil) · Lonceng notifikasi |
| Bottom Navigation (5 slot) | Dashboard · Aset · SCAN (tombol tengah menonjol) · Tugas Saya · Menu Lainnya |
| Tombol SCAN | Membuka pemindai. Setelah membaca kode, sistem menentukan sendiri: pola nomor aset → SCR-D01; pola URL ruangan → SCR-D02 |
| Drawer "Menu Lainnya" | Seluruh grup Section 3 yang berwenang, dalam bentuk daftar |
| Slot "Tugas Saya" | Isi berbeda per role: Inventaris → tindak lanjut + temuan + draft menggantung; Auditor → sesi audit tergantung; Sarpras → PO menunggu; Bendahara/Sekretariat/Romo → notifikasi |



## 4.3 Aturan Navigasi yang Mengikat


| No | Aturan | Dasar |
|---|---|---|
| N-01 | Menu yang tidak berwenang disembunyikan, tidak ditampilkan dalam keadaan nonaktif | K-04, Section 8 |
| N-02 | Berpindah tenant adalah aksi sadar. Selalu meminta konfirmasi dan selalu mengembalikan pengguna ke Dashboard tenant baru — tidak pernah bertahan di screen yang sama | FR-21 tahap 5 |
| N-03 | Tidak ada satu pun elemen navigasi yang menampilkan angka gabungan lintas tenant | BR-167 |
| N-04 | Portal Vendor tidak memiliki sidebar, bottom navigation, tenant switcher, maupun pencarian global | NFR-05 |
| N-05 | Pekerjaan yang dapat digantung (draft aset, sesi audit) selalu punya jalan kembali dari "Tugas Saya" | FR-05, FR-16 tahap 2 |



## 4.4 Sistem Penanda Visual — Tiga Kanal Terpisah

Ini penerapan langsung batasan K-06. Ketiga kanal tidak boleh memakai bentuk yang sama.

| Kanal | Isi | Bentuk yang Disarankan | Contoh |
|---|---|---|---|
| Kanal 1 — Status Aset | Delapan status bawaan + status tambahan Admin. Satu aset hanya punya satu | Badge padat berwarna di sebelah nama aset | Baik · Rusak Ringan · Rusak Berat · Hilang · Dalam Proses Penghapusan · Dihapus · Dihibahkan · Nonaktif (Diganti) |
| Kanal 2 — Kondisi Transaksi | Bukan status. Dicek terpisah. Satu aset bisa punya lebih dari satu sekaligus | Chip bergaris tepi (outline) + ikon, diletakkan pada baris berbeda dari status | Dalam PO Aktif · Sedang Dipinjamkan · Terlambat Dikembalikan |
| Kanal 3 — Keadaan Pencatatan | Draft belum difinalkan | Pita/banner pada tingkat halaman & kartu, bukan badge kecil | DRAFT — Belum Bernomor |


Peringatan implementasi. Bila ketiga kanal digambar dengan bentuk yang sama, satu aset akan terlihat memiliki dua status sekaligus — persis pola kekacauan data sistem lama yang hendak dihapus (FR-20 — Batas Penanda).

## 4.5 Pembeda Draft vs Final


| Aspek | Aset Draft | Aset Final |
|---|---|---|
| Letak | Menu terpisah (2.2) | Daftar Aset (2.1) |
| Nomor aset | Tidak ada — ditampilkan sebagai "Belum bernomor" | Ada, ditampilkan menonjol |
| QR | Tidak ada — area QR menampilkan pesan "QR terbit setelah finalisasi" | Ada, dapat dicetak |
| Penanda halaman | Pita DRAFT di seluruh lebar halaman | Tidak ada pita |
| Aksi tersedia | Lanjutkan Isi · Finalkan · Buang Draft | Seluruh aksi operasional |
| Muncul di statistik/dashboard | Tidak | Ya |
| Muncul di sesi audit | Tidak | Ya (bila status berpenanda wajib_diaudit) |



# 5. Screen Inventory

Total 114 screen: 107 screen dalam 13 grup shell utama (A, B, C, D, E, F, G, I, J, K, L, M, N) ditambah 7 screen Portal Vendor (grup H) yang berada di luar shell utama. Kolom "Elemen Fungsional" mencantumkan komponen yang wajib ada — bukan tata letak, bukan gaya visual.

## Grup A — Akses & Sesi


| ID | Nama Screen | Tujuan | Elemen Fungsional |
|---|---|---|---|
| SCR-A01 | Login | Autentikasi pengguna | Field email; field kata sandi + tombol lihat/sembunyi; tombol Masuk; tautan Lupa Kata Sandi; area pesan galat; logo & nama sistem |
| SCR-A02 | Pemilihan Tenant | Memilih satu tenant aktif setelah login | Judul "Pilih Tenant"; kartu per tenant berisi kode, nama, jenis (Paroki/Kapel/Stasi), dan role yang dipegang pengguna di tenant tersebut; hanya tenant dengan baris role eksplisit yang tampil; tombol Masuk per kartu; nama pengguna + tombol Keluar |
| SCR-A03 | Tenant Switcher | Berpindah tenant di tengah sesi | Panel/overlay; tenant aktif ditandai jelas; daftar tenant lain yang berwenang; peringatan "Berpindah tenant akan menutup pekerjaan yang sedang berjalan dan membawa Anda ke Dashboard"; tombol Batal & Pindah |
| SCR-A04 | Profil Pengguna | Melihat identitas & role sendiri | Nama, email; daftar tenant + role per tenant (baca saja); tombol Ubah Kata Sandi; tombol Keluar |
| SCR-A05 | Ubah Kata Sandi | Mengganti kata sandi sendiri | Field kata sandi lama, baru, konfirmasi; indikator syarat; tombol Simpan |
| SCR-A06 | Tanpa Wewenang (403) | Menahan akses langsung ke URL yang tidak berwenang | Pesan; keterangan tenant aktif & role saat ini; tombol Kembali ke Dashboard |
| SCR-A07 | Tidak Ditemukan (404) | Menahan URL tidak dikenal | Pesan; tombol Kembali ke Dashboard |



## Grup B — Dashboard


| ID | Nama Screen | Tujuan | Elemen Fungsional |
|---|---|---|---|
| SCR-B01 | Dashboard Tenant Aktif | Ringkasan satu tenant | Blok nilai: total nilai perolehan vs total nilai buku (jalur pembukuan); penurunan nilai buku tahunan; jumlah aset tidak disusutkan. Blok jumlah: jumlah aset ditampilkan DUA ANGKA berdampingan — per set dan per biji. Blok pemeliharaan: aset harus dipelihara bulan berjalan; rekomendasi aset untuk PO rutin; aset melewati batas waktu pemeliharaan. Blok kewajiban: tenggat Item Anak Tipe A mendekati/lewat. Blok PO: daftar PO aktif per status; usulan status vendor menunggu persetujuan; Daftar Tindak Lanjut belum ditangani. Blok audit: progres periode berjalan (ruangan sudah/belum diaudit); Daftar Temuan Audit belum ditutup. Blok peminjaman: aset sedang dipinjamkan + peringatan lewat tenggat. Blok distribusi: jumlah aset per kategori, per Jenis Barang, per ruangan; distribusi status; aset bernilai buku 0; aset baru per bulan. Setiap blok punya tautan ke daftar rinciannya. Blok yang tidak berwenang bagi role tidak dirender |
| SCR-B02 | Tugas Saya | Kumpulan pekerjaan tergantung milik pengguna | Daftar draft aset menggantung >1 bulan; sesi audit tergantung; temuan belum ditutup; tindak lanjut belum ditangani; PO menunggu unggah TTD. Isi menyesuaikan role |



## Grup C — Aset


| ID | Nama Screen | Tujuan | Elemen Fungsional |
|---|---|---|---|
| SCR-C01 | Daftar Aset | Menelusuri aset final | Kolom: nomor aset, foto kecil, Jenis Barang, kategori, ruangan, divisi, status (Kanal 1), kondisi transaksi (Kanal 2), nilai buku; filter: kategori 3 level, ruangan, divisi, status, sumber perolehan, rentang tahun, penanda Benda Sendiri/Wadah-Set, kondisi transaksi; pencarian nomor & nama; urutan kolom; pilih-banyak dengan bar aksi bawah (pindahkan massal, cetak stiker); tombol Catat Aset Baru; tombol Ekspor; pagination |
| SCR-C02 | Daftar Draft Aset | Menampung pencatatan yang belum difinalkan | Pita DRAFT tingkat halaman; kolom: nama sementara, kategori, dibuat oleh, tanggal dibuat, umur draft; penanda "menggantung >1 bulan"; aksi per baris: Lanjutkan Isi · Finalkan · Buang; catatan tetap "Draft tidak dihitung pada statistik dan tidak masuk audit" |
| SCR-C03 | Detail Aset | Pusat informasi satu aset | Header: nomor aset, Jenis Barang, foto utama, badge status (Kanal 1), chip kondisi transaksi (Kanal 2); tombol aksi sesuai wewenang: Edit · Pindahkan · Pinjamkan · Ubah Status · Ganti · Hapus · Cetak Stiker; tab: Ringkasan & Custom Field · Item Anak Tipe A · Item Anak Tipe B · Jadwal Pemeliharaan · Riwayat Status · Riwayat Pemindahan · Riwayat Pemeliharaan · Riwayat Penyusutan · Foto & Dokumen; panel nilai: nilai perolehan, biaya lain-lain, nilai buku pembukuan, nilai buku pajak, umur ekonomis, kelompok pajak |
| SCR-C04 | Catat Aset — Input Tunggal | Mencatat satu aset | Wizard 5 langkah: (1) Unggah invoice — opsional, gambar/PDF; (2) Data barang — dropdown Kategori → Sub-kategori → Jenis Barang bertingkat, merek, nomor seri (boleh kosong), tanggal perolehan dengan validasi rentang, ruangan, divisi, penanda Benda Sendiri/Wadah-Set, custom field yang muncul otomatis mengikuti kategori; (3) Nilai — harga barang, biaya lain-lain, total terhitung otomatis, sumber perolehan (Pembelian → nomor nota + tanggal + Mitra peran Supplier; Donasi → Donatur, boleh kosong), umur ekonomis & kelompok pajak terisi otomatis dan dapat diubah; (4) Foto — mengikuti saklar Wajib Foto kategori; (5) Tinjau. Tombol Simpan sebagai Draft tersedia di setiap langkah; tombol Finalkan hanya di langkah akhir |
| SCR-C05 | Catat Aset — Input Massal | Mencatat beberapa unit sejenis sekaligus | Sama seperti SCR-C04 pada data induk, ditambah: field jumlah unit; tabel rincian per unit (nomor seri & ruangan boleh berbeda per unit); satu foto dapat dipakai seluruh unit; panel pratinjau pembagian biaya lain-lain per unit dengan penegasan sisa pembulatan dibebankan pada unit pertama; ringkasan "akan terbit N nomor aset" |
| SCR-C06 | Impor Excel | Menambah data massal / migrasi (Admin saja) | Wizard 4 langkah: (1) Unduh templat + unggah berkas; (2) Pemetaan kolom; (3) Hasil validasi — jumlah baris lolos vs gagal, tabel baris gagal beserta alasan per baris, tombol Unduh Baris Gagal; (4) Konfirmasi impor. Catatan tetap: "Hanya kewajiban foto yang dilonggarkan. Baris gagal tidak dipaksa masuk"; aset hasil impor diberi penanda khusus |
| SCR-C07 | Unggah Invoice & Hasil OCR | Membaca nama, deskripsi, nominal dari invoice | Area unggah berkas; pratinjau invoice berdampingan; hasil baca OCR dalam field yang dapat diedit; peringatan "Hasil OCR wajib dikonfirmasi sebelum disimpan"; keadaan gagal baca → form kosong siap isi manual |
| SCR-C08 | Pemilahan Item Invoice | Memilih baris invoice mana yang menjadi aset | Tabel baris invoice; pilihan per baris: Jadikan Aset / Catat sebagai Biaya Lain-lain; ringkasan total aset vs total biaya lain-lain; penjumlahan wajib sama dengan nilai invoice |
| SCR-C09 | Konfirmasi Finalisasi | Menerbitkan nomor & QR | Ringkasan aset; peringatan "Nomor aset terbit permanen dan tidak pernah dipakai ulang — pastikan jumlah barang sudah dihitung"; tombol Finalkan; hasil: nomor terbit, QR tampil, status awal Baik |
| SCR-C10 | Cetak Stiker QR | Menyiapkan stiker ±2×2 cm | Daftar aset terpilih; pratinjau lembar cetak; pengaturan jumlah per lembar; tombol Cetak; catatan "Penempelan stiker menjadi tanggung jawab Inventaris" |
| SCR-C11 | Edit Aset | Mengubah data aset final | Form sama dengan SCR-C04 langkah 2–4 dalam mode edit; nomor aset terkunci; peringatan bila mengubah nilai perolehan / umur ekonomis / kelompok pajak: "Nilai buku akan dihitung ulang seketika dan menghasilkan baris penyesuaian baru" |
| SCR-C12 | Item Anak Tipe A | Mengelola kewajiban berjadwal | Daftar kewajiban (STNK, KIR, pajak, ganti oli); per baris: nama, Tenggat Pembayaran, Tanggal Pembayaran, Tenggat Berikutnya (otomatis), pola interval (setiap N hari/minggu/bulan/tahun, tanggal tetap bulanan, tanggal tetap tahunan, sekali saja), biaya, penanda mendekati/lewat tenggat, pengaturan CC email; tombol Tambah; tombol Tuntaskan Periode; riwayat penuntasan |
| SCR-C13 | Item Anak Tipe B | Mengelola komponen fisik | Daftar komponen; per baris: nama, jumlah, satuan, status komponen (memakai master status yang sama); tombol Tambah; tombol Ubah Status; catatan "Komponen tidak memiliki nomor & QR sendiri dan tidak dapat dipisahkan dari induk"; panel penghitung per biji |
| SCR-C14 | Riwayat Status Aset | Menelusuri perubahan status | Linimasa append-only: tanggal, status lama → status baru, pelaku, sumber perubahan (manual / audit / usulan vendor disetujui), catatan; tanpa tombol hapus |
| SCR-C15 | Jadwal Pemeliharaan Aset | Mengatur interval pemeliharaan tingkat aset | Field interval; tanggal pemeliharaan terakhir; tanggal jatuh tempo berikutnya; keadaan kosong yang jelas ("Aset tanpa jadwal tidak akan muncul sebagai rekomendasi"); penanda bila kategori bertanda Perlu Jadwal Maintenance |
| SCR-C16 | Ubah Status Aset | Mengubah status di luar audit | Dropdown status dari master; field catatan wajib; pratinjau akibat tiga penanda perilaku status terpilih (dihitung_aset_aktif · wajib_diaudit · mengunci_transaksi); peringatan bila status baru mengunci transaksi |



## Grup D — Scan QR


| ID | Nama Screen | Tujuan | Elemen Fungsional |
|---|---|---|---|
| SCR-D01 | Pemindai QR Aset | Membuka aset dari stiker | Jendela kamera; kotak bidik; tombol ganti kamera & senter; field masukan manual nomor aset sebagai cadangan; hasil baca → kartu ringkas aset (nomor, nama, foto, status, kondisi transaksi) + pilihan aksi kontekstual: Lihat Detail · Pindahkan · Pinjamkan · Ubah Status · Tambahkan ke Sesi Audit · Tambahkan ke Keranjang Pemindahan Massal |
| SCR-D02 | Halaman QR Ruangan | Halaman tujuan dari QR ruangan | Memeriksa login terlebih dahulu; header ruangan: nomor ruangan, nama, lokasi utama, foto; blok karakteristik ruangan; daftar aset di ruangan tersebut dengan jumlah; tombol aksi: Tambah Aset di Ruangan Ini · Pindahkan Aset · Mulai Audit Ruangan Ini; tombol muncul hanya bila role berwenang |



## Grup E — Lokasi & Ruangan


| ID | Nama Screen | Tujuan | Elemen Fungsional |
|---|---|---|---|
| SCR-E01 | Daftar Lokasi Utama | Melihat pengelompokan lokasi | Tabel: kode 2 digit, nama, tenant pemilik, jumlah ruangan, jumlah aset; catatan bahwa Lokasi Utama tidak memiliki karakteristik, foto, maupun QR; penanda khusus untuk kode 99 "Tidak Diketahui" |
| SCR-E02 | Daftar Ruangan | Menelusuri ruangan | Tabel: nomor ruangan, nama, lokasi utama, jumlah aset, aktif/nonaktif; filter lokasi utama & status aktif; pencarian; tombol Tambah Ruangan; penanda khusus untuk Ruangan placeholder "Tidak Diketahui" |
| SCR-E03 | Detail Ruangan | Pusat informasi satu ruangan | Header: nomor, nama, lokasi utama, foto; tab: Karakteristik · Daftar Aset · QR Ruangan · Riwayat Perubahan; tombol: Edit · Kelola Karakteristik · Unduh QR · Mulai Audit |
| SCR-E04 | Form Ruangan | Menambah/mengubah ruangan | Field: lokasi utama induk (dropdown), nama ruangan, nomor resmi (terbit dari format tenant–lokasi–sub), foto, saklar aktif/nonaktif; peringatan saat menonaktifkan: "Ruangan nonaktif tidak akan muncul sebagai tujuan pemindahan" |
| SCR-E05 | Kelola Karakteristik Ruangan | Mencatat isi tetap ruangan | Tabel bebas: Nama · Jumlah · Satuan · Keterangan; tombol Tambah Baris; simpan menghasilkan baris riwayat |
| SCR-E06 | Riwayat Perubahan Ruangan | Menelusuri perubahan ruangan | Linimasa append-only termasuk perubahan nama; pelaku & tanggal |
| SCR-E07 | QR Ruangan | Mengunduh QR ruangan | Pratinjau QR; keterangan "QR ruangan berisi tautan halaman, tidak dicetak sebagai stiker"; tombol Unduh |



## Grup F — Pemindahan


| ID | Nama Screen | Tujuan | Elemen Fungsional |
|---|---|---|---|
| SCR-F01 | Riwayat Pemindahan | Menelusuri seluruh pemindahan | Tabel: tanggal, aset, ruangan asal → tujuan, alasan, pelaku, bentuk (permanen/massal/peminjaman/antar tenant), penanda "terjadi saat periode audit", penanda baris pembatalan; filter periode & bentuk |
| SCR-F02 | Pemindahan Permanen | Memindahkan aset antar ruangan | Langkah: (1) Pilih aset — scan QR atau cari; (2) Pilih ruangan tujuan — ruangan nonaktif/dibuang tidak muncul; (3) Pilih alasan dari Master Alasan Pemindahan; (4) Layar pemeriksaan larangan; (5) Konfirmasi. Panel informasi: "Nomor aset tidak berubah · Item Anak Tipe B ikut berpindah · Divisi pengelola tetap" |
| SCR-F03 | Pemindahan Massal | Memindahkan banyak aset sekaligus | Keranjang aset dengan penambahan via scan berulang; tabel keranjang; tujuan dapat diisi berbeda per aset; alasan dapat disamakan atau dibedakan; ringkasan sebelum simpan; daftar aset yang ditolak beserta alasannya |
| SCR-F04 | Catat Peminjaman | Mencatat aset dibawa keluar | Pilih aset; pilih Peminjam dari master; tanggal rencana kembali (wajib); catatan; panel penegas "Lokasi tercatat TIDAK berubah — aset hanya diberi penanda sedang dipinjamkan" |
| SCR-F05 | Daftar Peminjaman Aktif | Memantau aset yang dipinjamkan | Tabel: aset, peminjam, instansi, tanggal pinjam, rencana kembali, sisa hari / keterlambatan; penanda terlambat; tombol Catat Pengembalian per baris; filter terlambat |
| SCR-F06 | Catat Pengembalian | Menutup catatan peminjaman | Ringkasan peminjaman; field pihak pengembali; tanggal kembali; catatan kondisi; tombol Simpan |
| SCR-F07 | Pinjam Antar Tenant | Meminjamkan aset ke tenant lain | Pilih aset; pilih tenant tujuan; data peminjam; tanggal rencana kembali; panel penegas "Data tetap di tenant asal · Tenant tujuan TIDAK dapat melihat aset ini · Konfirmasi dilakukan di luar sistem" |
| SCR-F08 | Hibah Antar Tenant | Memindahkan kepemilikan aset | Wizard: (1) Pilih aset; (2) Pilih tenant tujuan; (3) Tinjau akibat — panel penegas "Aset asal menjadi berstatus Dihibahkan · Tenant tujuan menerbitkan nomor baru yang tertaut ke nomor lama · Riwayat lama tetap di tenant asal sebagai arsip"; (4) Terbitkan BA Hibah draft; (5) Cetak → unggah scan ber-TTD |
| SCR-F09 | Koreksi Pemindahan | Membatalkan pemindahan keliru | Pilih baris riwayat; field alasan pembatalan wajib; penegasan "Sistem membuat baris pembatalan — riwayat lama tidak dihapus" |
| SCR-F10 | Konfirmasi Pemindahan saat Periode Audit | Menahan pemindahan di tengah audit | Peringatan bahwa Periode Stock Opname sedang berjalan; penjelasan bahwa pemindahan akan diberi penanda khusus agar tidak terbaca sebagai temuan; tombol Batal & Lanjutkan |



## Grup G — Pemeliharaan & Purchase Order


| ID | Nama Screen | Tujuan | Elemen Fungsional |
|---|---|---|---|
| SCR-G01 | Rekomendasi Pemeliharaan Rutin | Menyusun daftar kerja jalur A | Tabel aset yang masuk jadwal bulan berjalan; bagian terpisah untuk aset terlewat jadwal; kolom: aset, ruangan, jadwal terakhir, jatuh tempo; pilih-banyak → tombol Buat PO Rutin; catatan "Aset tanpa jadwal terisi tidak pernah muncul di sini" |
| SCR-G02 | Catat Pemeliharaan Tanpa Vendor | Mencatat perbaikan sendiri | Pilih aset; tanggal; jenis pekerjaan; biaya; catatan; foto opsional; tombol Simpan |
| SCR-G03 | Daftar PO | Memantau seluruh PO | Tabel: nomor PO, jenis (Rutin/Insidental), vendor, jumlah aset, nilai, status (Draft · Terbit · Dalam Pengerjaan · Selesai · Ditutup · Dibatalkan), status pembayaran; filter status & periode; tombol Buat PO |
| SCR-G04 | Buat PO Rutin | Membuat PO dari rekomendasi | Vendor dipilih dari Master Mitra berperan Vendor; daftar aset terpilih; nominal per pcs & nominal total; catatan; panel penegas "Satu PO memuat aset dari satu tenant dan satu vendor saja"; tombol Simpan sebagai Draft |
| SCR-G05 | Buat PO Insidental | Membuat PO dari penawaran vendor | Vendor; deskripsi masalah; daftar aset; nominal per pcs diketik manual; satu penawaran final disimpan; tombol Simpan sebagai Draft |
| SCR-G06 | Detail PO | Pusat informasi satu PO | Header: nomor PO, vendor, status, nilai; tab: Daftar Aset · Sesi Kerja · Usulan Status · Dokumen · Pembayaran; tombol sesuai status: Cetak PO · Unggah PO ber-TTD · Buka Sesi Kerja · Batalkan PO · Terbitkan Draft Konfirmasi |
| SCR-G07 | Cetak Purchase Order | Menyiapkan PO untuk TTD fisik | Pratinjau dokumen dengan kolom tanda tangan Sarpras & Romo; tombol Cetak / Unduh PDF |
| SCR-G08 | Unggah PO ber-TTD | Mengesahkan PO | Area unggah scan; pratinjau; tombol Simpan; akibat: status PO menjadi Terbit |
| SCR-G09 | Kelola Sesi Kerja Vendor | Menerbitkan akses vendor | Field nomor SPK dari vendor; tanggal sesi; tombol Buka Sesi → menampilkan tautan + token; tombol Salin Tautan; daftar sesi berjalan & selesai; tombol Tutup Sesi; catatan "Token berakhir bersama sesi" |
| SCR-G10 | Usulan Status Vendor | Menyetujui/menolak usulan | Daftar usulan: aset, status sekarang → status diusulkan, catatan vendor, foto sebelum & sesudah; tombol Setujui & Tolak per baris; catatan wajib; penegasan "Data aset berubah hanya setelah persetujuan"; penegasan "Usulan ditolak tetap berada di Daftar Tindak Lanjut sampai ada tindakan nyata" |
| SCR-G11 | Daftar Tindak Lanjut | Menuntaskan aset bermasalah dari usulan vendor | Tabel: aset, sumber usulan, tanggal masuk, umur, status penanganan; tombol tindakan: Penghapusan · Pemindahan · Penggantian; tombol Tutup dengan catatan wajib; label sumber "Usulan Vendor" agar tidak tertukar dengan Temuan Audit |
| SCR-G12 | Draft Konfirmasi Pemeliharaan | Menutup PO | Pratinjau dokumen dengan kolom TTD Vendor, M&E, Sarpras; tombol Cetak; area unggah scan ber-TTD; akibat unggah: status PO menjadi Ditutup |
| SCR-G13 | Pembayaran & Invoice PO | Melacak sisi pembayaran | Status pembayaran; tanggal; nominal; area unggah invoice vendor; riwayat |
| SCR-G14 | Hasil Crosscheck Sesi Vendor | Memeriksa kiriman vendor | Perbandingan jumlah aset di PO vs aset yang dituntaskan vendor; daftar aset dengan catatan URGENT (tak dapat diperbaiki); jam mulai & jam selesai per aset; tombol Terbitkan Draft Konfirmasi (aktif hanya bila jumlah sesuai) |



## Grup H — Portal Vendor (di luar shell utama)


| ID | Nama Screen | Tujuan | Elemen Fungsional |
|---|---|---|---|
| SCR-H01 | Masuk via Token | Membuka sesi kerja vendor | Halaman polos tanpa navigasi aplikasi; nama vendor; nomor PO; tombol Masuk ke Sesi; pesan bila token kedaluwarsa atau sesi sudah ditutup |
| SCR-H02 | Ringkasan PO Vendor | Melihat lingkup pekerjaan | Nomor PO; daftar aset dalam PO beserta status pengerjaan (belum · sedang · selesai); penghitung progres; tombol Mulai Pengerjaan; tanpa akses ke aset lain dan tanpa data tenant |
| SCR-H03 | Scan QR Aset (Vendor) | Menambahkan aset ke keranjang kerja | Pemindai kamera; keranjang aset; penolakan jelas bila aset tidak terdaftar di PO ini |
| SCR-H04 | Form Pengerjaan Aset | Mencatat pekerjaan per aset | Identitas aset; tombol Mulai (mencatat jam mulai); field data pemeliharaan; unggah 1 foto SEBELUM dan 1 foto SESUDAH; tombol Selesai (mencatat jam selesai); kotak centang "Tidak dapat diperbaiki" + catatan URGENT |
| SCR-H05 | Usulkan Perubahan Status | Mengusulkan status aset induk | Dropdown status usulan; catatan; penegasan "Usulan ini perlu persetujuan Inventaris"; Item Anak tidak dapat diusulkan — bagian ini tidak dirender |
| SCR-H06 | Kirim Hasil Sesi | Menyerahkan pekerjaan | Ringkasan aset dikerjakan; daftar aset belum selesai; tombol Kirim; hasil crosscheck ditampilkan |
| SCR-H07 | Sesi Berakhir | Menutup akses | Pesan sesi selesai/token tidak berlaku; tanpa tautan masuk kembali |



## Grup I — Audit & Stock Opname


| ID | Nama Screen | Tujuan | Elemen Fungsional |
|---|---|---|---|
| SCR-I01 | Daftar Periode Stock Opname | Menelusuri periode | Tabel: nama periode, tanggal buka, status (Berjalan/Ditutup), jumlah ruangan wajib, progres, jumlah temuan terbuka; tombol Buka Periode Baru |
| SCR-I02 | Buka Periode Stock Opname | Memulai periode | Nama periode; tanggal; daftar seluruh ruangan tenant dengan kotak centang "wajib diaudit"; tombol Pilih Semua; catatan "Ruangan tertentu boleh dikecualikan"; ringkasan jumlah ruangan wajib; tombol Buka Periode |
| SCR-I03 | Detail & Progres Periode | Memantau jalannya audit | Kartu progres: ruangan selesai / total; daftar ruangan beserta status sesi (belum · berjalan · tergantung · selesai) dan petugasnya; tautan ke Daftar Temuan; tombol Tutup Periode |
| SCR-I04 | Daftar Sesi Audit Ruangan | Memilih ruangan untuk diaudit | Daftar ruangan wajib; penanda sesi tergantung; tombol Mulai / Lanjutkan per ruangan |
| SCR-I05 | Sesi Audit Ruangan | Layar kerja auditor | Header: nama ruangan + penghitung "N dari M aset ter-scan"; tombol Scan besar; daftar aset ruangan dengan tiga keadaan: ter-scan cocok · belum di-scan · ditandai tidak ditemukan; daftar pengecualian terpisah berisi aset berstatus keluar dan aset dalam PO aktif, dengan keterangan keberadaannya agar tidak disangka hilang; aset berpenanda sedang dipinjamkan muncul sebagai wajib ditandai; tombol Ubah Status Aset (khusus dalam audit); tombol Gantung Sesi; tombol Tutup Sesi |
| SCR-I06 | Verifikasi Item Anak Tipe B | Menghitung komponen | Daftar komponen aset yang sedang di-scan; jumlah tercatat vs field jumlah terhitung; selisih ditampilkan otomatis; catatan; selisih menghasilkan temuan |
| SCR-I07 | Verifikasi Item Anak Tipe A | Memeriksa kewajiban | Daftar kewajiban; pilihan "dokumen fisik ada / tidak ada"; penanda tenggat lewat; catatan; penyimpangan menghasilkan temuan |
| SCR-I08 | Verifikasi Karakteristik Ruangan | Memeriksa isi tetap ruangan | Daftar karakteristik tercatat; pilihan sesuai / tidak sesuai + catatan; tanpa tombol edit — auditor hanya mencatat temuan |
| SCR-I09 | Tandai Aset Tidak Ditemukan | Menandai manual | Daftar aset belum di-scan; kotak centang per aset; catatan wajib; penegasan "Penandaan dilakukan manual — sistem tidak menandai otomatis" |
| SCR-I10 | Tutup Sesi Ruangan | Menutup satu ruangan | Ringkasan: cocok, tidak ditemukan, salah ruangan, selisih komponen, kewajiban menyimpang, karakteristik tidak sesuai, barang tak terdaftar; tombol Tutup Sesi; sesi tertutup tidak dapat dibuka kembali |
| SCR-I11 | Daftar Temuan Audit | Menuntaskan temuan | Tabel: aset/objek, jenis temuan, ruangan, sesi asal, catatan auditor, status (Terbuka · Ditindaklanjuti — Proses Terpisah · Ditutup); label sumber "Stock Opname" agar tidak tertukar dengan Daftar Tindak Lanjut; filter status; tombol Tindak |
| SCR-I12 | Detail & Tindak Temuan | Menutup satu temuan | Rincian temuan; riwayat penanganan; catatan wajib; pilihan hasil: Ditutup / Ditindaklanjuti — Proses Terpisah; penegasan "Temuan tidak hilang otomatis walaupun aset terkait sudah diproses" |
| SCR-I13 | Tutup Periode Stock Opname | Menutup periode | Daftar prasyarat dengan tanda centang: seluruh ruangan selesai · seluruh temuan tertutup atau berstatus Ditindaklanjuti — Proses Terpisah; tombol Tutup Periode nonaktif selama prasyarat belum terpenuhi, disertai keterangan sisa penghalang |
| SCR-I14 | BA Rekap Audit | Dokumen penutup periode | Pratinjau BA satu periode dengan kolom TTD Auditor, Inventaris, Romo; catatan lintas tenant: pada periode tenant JP/AG, penandatangan Inventaris adalah Inventaris tenant tersebut sedangkan Romo Paroki tetap; tombol Cetak; area unggah scan ber-TTD |
| SCR-I15 | Aset Ditemukan di Ruangan Lain | Menangani skenario salah ruangan | Kartu konfirmasi: aset terdaftar di ruangan A, di-scan di ruangan B; penegasan "Lokasi tetap di ruangan lama sampai ada pemindahan resmi"; tombol Catat sebagai Temuan |



## Grup J — Penghapusan, Hibah & Penggantian


| ID | Nama Screen | Tujuan | Elemen Fungsional |
|---|---|---|---|
| SCR-J01 | Catat Penghapusan | Memulai proses penghapusan | Pilih aset (tunggal/banyak); alasan; catatan; tombol Simpan → status aset menjadi Dalam Proses Penghapusan; penegasan "Aset tetap disusutkan selama proses BA berjalan" |
| SCR-J02 | Daftar Proses Penghapusan | Memantau BA berjalan | Tabel: aset, tanggal mulai, status BA (Draft · Dicetak · BA Final Terunggah), nomor BA; tombol Cetak BA & Unggah BA Final |
| SCR-J03 | Cetak BA Penghapusan | Menyiapkan dokumen | Pratinjau BA dengan kolom TTD Pelaksana, Inventaris, Sarpras, Romo; memuat lokasi aset; tombol Cetak |
| SCR-J04 | Unggah BA Final | Menuntaskan penghapusan | Area unggah scan; nomor BA; tanggal; tombol Simpan → status aset menjadi Dihapus; terbit baris penghentian penyusutan |
| SCR-J05 | Penggantian Aset | Mengganti aset dengan unit baru | Pilih aset lama; form aset baru (memakai alur SCR-C04); penegasan "Aset lama menjadi Nonaktif (Diganti) dan tertaut ke aset baru"; ringkasan tautan dua nomor |
| SCR-J06 | Pelepasan Komponen Tipe B | Mengeluarkan komponen rusak permanen | Pilih komponen; catatan; penegasan "Status komponen menjadi Dihapus, jumlah per biji berkurang, TANPA Berita Acara"; tombol Simpan |



## Grup K — Penyusutan


| ID | Nama Screen | Tujuan | Elemen Fungsional |
|---|---|---|---|
| SCR-K01 | Ringkasan Penyusutan | Melihat posisi nilai | Dua kolom berdampingan: Jalur Pembukuan (residu Rp 1) dan Jalur Pajak (residu Rp 0); total nilai perolehan, akumulasi penyusutan, nilai buku; jumlah aset tidak disusutkan; filter kategori & tahun buku |
| SCR-K02 | Riwayat Penyusutan Aset | Menelusuri per aset | Tabel per tahun buku: nilai awal, jumlah penyusutan, nilai akhir, masa manfaat berlaku — dua baris (pembukuan & pajak); baris penyesuaian ditandai khusus; penegasan "Riwayat tidak pernah ditimpa"; baris penghentian bila aset dihapus |
| SCR-K03 | Eksekusi Penyusutan Tahunan | Menjalankan perhitungan | Pilih tahun buku yang baru berakhir; pratinjau jumlah aset terdampak; daftar aset yang dikecualikan (nilai perolehan 0/kosong); tombol Jalankan; laporan hasil |
| SCR-K04 | Penerapan Ulang Klasifikasi Finansial | Menyalin ulang default kategori ke aset | Pilih satu Sub-kategori (batas maksimal per pelaksanaan); pratinjau aset terdampak; penegasan "Aset dengan nilai yang sudah diubah manual akan dilewati"; penegasan "Bendahara akan diberi tahu"; tombol Jalankan |



## Grup L — Master Data


| ID | Nama Screen | Tujuan | Elemen Fungsional |
|---|---|---|---|
| SCR-L01 | Master Kategori (Pohon 3 Level) | Mengelola kategori | Tampilan pohon: Kategori Induk (kode 3 digit) → Sub-kategori → Jenis Barang; pencarian; tombol Tambah pada tiap level; penanda jumlah aset per simpul; kolom terlihat: Satuan Hitung, Wajib Foto, Default Umur Ekonomis, Default Kelompok Pajak, Penanda Review Kelompok Pajak, Perlu Jadwal Maintenance |
| SCR-L02 | Form Kategori Induk | Menambah/mengubah Level 1 | Kode 3 digit; nama; Satuan Hitung (dropdown tertutup); saklar Wajib Foto; Default Umur Ekonomis; Default Kelompok Pajak; Penanda Review Kelompok Pajak; saklar Perlu Jadwal Maintenance; penegasan "Kode kategori dipakai pada nomor aset dan tidak boleh diubah setelah terpakai" |
| SCR-L03 | Form Sub-kategori | Menambah/mengubah Level 2 | Induk; nama; seluruh kolom Level 1 kecuali kode, dengan keterangan "Kosongkan untuk mewarisi nilai Kategori Induk"; panel pratinjau nilai efektif (rantai: aset > sub-kategori > kategori induk) |
| SCR-L04 | Form Jenis Barang | Menambah/mengubah Level 3 | Sub-kategori induk; nama; pemeriksaan kemiripan nama untuk mencegah varian penulisan; peringatan lunak bila nama cocok dengan daftar kata kunci barang habis pakai; wewenang Admin & Inventaris |
| SCR-L05 | Custom Field per Kategori | Mendefinisikan field dinamis | Daftar field: nama, tipe data, wajib/opsional, urutan tampil; dapat didefinisikan di Level 1 dan Level 2; penegasan "Definisi Sub-kategori mengungguli definisi Kategori Induk"; pratinjau bentuk form aset |
| SCR-L06 | Master Satuan Hitung | Mengelola daftar tertutup satuan | Tabel: nama satuan, aktif/nonaktif, jumlah pemakaian; tombol Tambah; penegasan "Satuan Hitung dipilih dari daftar ini, tidak diketik bebas" |
| SCR-L07 | Master Status Aset | Mengelola status & penanda | Tabel: nama status, bawaan/tambahan, tiga kolom penanda perilaku (dihitung_aset_aktif · wajib_diaudit · mengunci_transaksi), jumlah aset memakai; tombol Tambah Status; status bawaan & status yang sedang dipakai tidak dapat dihapus; panel penjelasan arti tiap penanda; penegasan "Sedang dalam PO, sedang dipinjamkan, dan draft BUKAN status" |
| SCR-L08 | Master Alasan Pemindahan | Mengelola daftar alasan | Tabel nama alasan; aktif/nonaktif; tombol Tambah |
| SCR-L09 | Master Mitra | Mengelola vendor & supplier | Tabel: nama perusahaan, peran (Supplier/Vendor/Keduanya), kategori pengerjaan, nomor rekening, kontak PIC, alamat; form dengan autocomplete pada Kategori Pengerjaan; Kategori Pengerjaan wajib hanya bila berperan Vendor; hanya dapat diakses Admin tenant SY; catatan "Hanya Mitra berperan Vendor yang memperoleh sesi kerja dan token" |
| SCR-L10 | Master Donatur | Mengelola donatur | Tabel: nama (wajib), nomor telepon, alamat; tombol Tambah; catatan "Donasi anonim diperbolehkan — pengisian donatur pada aset boleh dikosongkan" |
| SCR-L11 | Master Peminjam | Mengelola peminjam | Tabel: nama, instansi/paroki asal, nomor telepon, alamat — seluruhnya wajib |
| SCR-L12 | Referensi Kelompok Pajak | Melihat acuan masa manfaat pajak | Tabel kelompok pajak dan masa manfaatnya; baca saja bagi selain Admin |
| SCR-L13 | Master Kata Kunci Barang Habis Pakai | Menyiapkan peringatan lunak | Tabel kata kunci; aktif/nonaktif; penegasan "Sistem memberi peringatan, bukan larangan" |
| SCR-L14 | Master Divisi Pengelola | Mengelola divisi per tenant | Tabel nama divisi; aktif/nonaktif; catatan bahwa tenant JP hanya memiliki dua divisi (Liturgi dan Admin) |
| SCR-L15 | Master Lokasi Utama | Mengelola pengelompokan lokasi | Tabel: kode 2 digit, nama, tenant pemilik; penegasan "Kode bersifat global lintas tenant, memakai kelipatan sepuluh" |



## Grup M — Pengguna & Akses


| ID | Nama Screen | Tujuan | Elemen Fungsional |
|---|---|---|---|
| SCR-M01 | Daftar Pengguna | Menelusuri akun | Tabel: nama, email, aktif/nonaktif, jumlah tenant yang diberi role, daftar ringkas role; filter aktif; pencarian; tombol Tambah Pengguna; tidak ada tombol Hapus |
| SCR-M02 | Form Pengguna | Membuat/mengubah akun | Field nama, email, saklar aktif; catatan "Akun baru belum memiliki akses ke tenant mana pun sampai diberi role" |
| SCR-M03 | Pemberian Role per Tenant | Memberi akses | Tabel baris pemberian: pengguna–tenant–role; tombol Tambah Baris; penegasan "Satu baris untuk satu pasangan pengguna–tenant–role. Tidak ada pewarisan antar tenant"; pilihan role terbatas pada tujuh role sistem |
| SCR-M04 | Pencabutan Akses | Mencabut role / menonaktifkan akun | Tombol Cabut Role per baris dengan konfirmasi "Akses ke tenant lain tidak terpengaruh"; tombol Nonaktifkan Akun dengan konfirmasi "Seluruh akses hilang. Akun tidak dihapus agar jejak riwayat tetap terbaca" |
| SCR-M05 | Detail Pengguna | Melihat riwayat akses satu akun | Identitas; daftar role per tenant; riwayat pemberian & pencabutan role |



## Grup N — Laporan, Dokumen & Notifikasi


| ID | Nama Screen | Tujuan | Elemen Fungsional |
|---|---|---|---|
| SCR-N01 | Pusat Laporan & Dokumen | Titik masuk seluruh keluaran | Daftar 13 keluaran FR-19 dalam kartu, masing-masing dengan format (.pdf / .xlsx / Cetak / Unduh); tombol Buat per kartu; seluruh laporan ter-scope pada tenant aktif |
| SCR-N02 | Penyusun Laporan | Mengatur parameter sebelum membuat | Pilihan periode; filter kategori/ruangan/divisi/jenis pekerjaan; pratinjau jumlah baris; tombol Unduh |
| SCR-N03 | Pusat Notifikasi | Membaca pemberitahuan | Daftar notifikasi berkelompok: tenggat Item Anak Tipe A, peminjaman lewat tenggat, draft menggantung >1 bulan, usulan status vendor menunggu, penerapan ulang klasifikasi finansial; penanda sudah/belum dibaca; tautan ke objek terkait |
| SCR-N04 | Pengaturan Notifikasi | Mengatur penerima | Kolom konfigurasi penyedia (disediakan kosong, sistem tetap berjalan dengan Email); pengaturan CC email untuk Item Anak Tipe A |



# 6. User Flow Utama

Empat belas alur berikut adalah alur yang menentukan bentuk screen. Setiap langkah menyebut ID screen.

## UF-01 — Masuk & Memilih Tenant


| SCR-A01 Login └─ berhasil ├─ punya 1 tenant  → langsung SCR-B01 Dashboard (tenant tersebut) └─ punya >1 tenant → SCR-A02 Pemilihan Tenant → SCR-B01 Dashboard Berpindah tenant di tengah sesi: Indikator tenant (top bar) → SCR-A03 → konfirmasi → SCR-B01 tenant baru |
|---|


Aturan mengikat: tidak ada layar gabungan; setelah berpindah, seluruh data dan seluruh menu mengikuti tenant baru.

## UF-02 — Mencatat Aset Tunggal sampai Terbit QR


| SCR-C01 → tombol Catat Aset Baru → SCR-C04 1. Unggah invoice (opsional) → SCR-C07 OCR → SCR-C08 Pemilahan item └─ OCR gagal → form kosong, isi manual 2. Data barang  (Kategori → Sub-kategori → Jenis Barang; custom field muncul otomatis) 3. Nilai        (harga + biaya lain-lain; umur ekonomis & kelompok pajak terisi otomatis) 4. Foto         (mengikuti saklar Wajib Foto kategori) 5. Tinjau ├─ Simpan sebagai Draft → SCR-C02  (belum bernomor, belum ber-QR) └─ Finalkan → SCR-C09 → nomor terbit + QR terbit + status awal "Baik" └─ SCR-C10 Cetak Stiker |
|---|



## UF-03 — Input Massal


| SCR-C05 → data induk sama seperti UF-02 → jumlah unit → tabel rincian per unit (nomor seri & ruangan boleh berbeda) → pratinjau pembagian biaya lain-lain (sisa pembulatan dibebankan pada unit pertama agar total sama persis dengan invoice) → Finalkan → N nomor aset terbit sekaligus → SCR-C10 |
|---|



## UF-04 — Impor Excel (Admin)


| SCR-C06 1. Unduh templat → unggah berkas 2. Pemetaan kolom 3. Hasil validasi → baris lolos \| baris gagal + alasan └─ baris gagal TIDAK dipaksa masuk; dapat diunduh untuk diperbaiki 4. Konfirmasi → aset masuk dengan penanda "hasil impor, foto belum lengkap" |
|---|



## UF-05 — Pemindahan Permanen


| Titik masuk: menu Pemindahan  ATAU  SCR-D02 Halaman QR Ruangan → tombol Pindahkan Aset → SCR-F02 1. Pilih aset (scan QR / cari) 2. Pilih ruangan tujuan  (ruangan nonaktif & dibuang tidak muncul) 3. Pilih alasan dari master 4. Pemeriksaan larangan ├─ aset dalam PO aktif            → DITOLAK └─ aset Dalam Proses Penghapusan  → DITOLAK 5. Periode audit sedang berjalan? → SCR-F10 konfirmasi → pemindahan diberi penanda 6. Simpan → lokasi diperbarui · riwayat tercatat · Item Anak Tipe B ikut pindah |
|---|



## UF-06 — Peminjaman & Pengembalian


| SCR-C03 tombol Pinjamkan  →  SCR-F04 (pilih Peminjam dari master + tanggal rencana kembali) → aset mendapat chip Kanal 2 "Sedang Dipinjamkan"; LOKASI TIDAK BERUBAH → lewat tenggat: notifikasi + masuk SCR-F05 sebagai terlambat SCR-F05 tombol Catat Pengembalian → SCR-F06 → catatan peminjaman ditutup |
|---|



## UF-07 — Hibah Antar Tenant


| SCR-F08 1. Pilih aset 2. Pilih tenant tujuan 3. Tinjau akibat 4. Terbit BA Hibah draft → cetak → TTD fisik (Inventaris, Sarpras, Romo) → scan 5. Unggah BA final → aset asal berstatus "Dihibahkan" → tenant tujuan mencatat aset baru bernomor baru yang tertaut ke nomor lama → riwayat lama tetap di tenant asal |
|---|



## UF-08 — Pemeliharaan Rutin dengan Vendor (Jalur A)


| SCR-G01 Rekomendasi → pilih aset → SCR-G04 Buat PO Rutin  (status: Draft) → SCR-G07 Cetak PO → TTD fisik Sarpras & Romo → scan → SCR-G08 Unggah → status: Terbit → SCR-G09 Buka Sesi Kerja (catat nomor SPK) → token terbit → tautan dikirim ke vendor → status PO: Dalam Pengerjaan (saat sesi pertama dimulai) → [Portal Vendor: UF-09] → SCR-G14 Crosscheck ├─ jumlah tidak sesuai → sesi lanjutan └─ jumlah sesuai → status: Selesai → SCR-G12 Draft Konfirmasi → cetak → TTD Vendor, M&E, Sarpras → scan → unggah → status: Ditutup |
|---|



## UF-09 — Sesi Kerja Vendor (Portal Vendor)


| Tautan + token → SCR-H01 → SCR-H02 Ringkasan PO → SCR-H03 Scan QR aset  (aset di luar PO ditolak) → SCR-H04 Mulai Pengerjaan → jam mulai tercatat → isi data → foto SEBELUM → foto SESUDAH → aset tak dapat diperbaiki: centang + catatan URGENT → Selesai → jam selesai tercatat → SCR-H05 Usulkan perubahan status aset induk (opsional; Item Anak tidak tersedia) → SCR-H06 Kirim → crosscheck → SCR-H07 Sesi Berakhir |
|---|



## UF-10 — Usulan Status Vendor → Tindak Lanjut


| SCR-G10 Usulan Status Vendor  (hanya Inventaris) ├─ Setujui → status aset berubah → aset masuk SCR-G11 Daftar Tindak Lanjut └─ Tolak   → status aset TIDAK berubah → aset TETAP di SCR-G11 SCR-G11 → tindakan nyata: Penghapusan (UF-12) / Pemindahan (UF-05) / Penggantian → tutup dengan catatan wajib |
|---|



## UF-11 — Stock Opname Satu Periode


| SCR-I02 Buka Periode (Admin/Inventaris) → pilih ruangan wajib → SCR-I04 → SCR-I05 Sesi Audit Ruangan (Auditor) ├─ scan aset cocok                 → tidak menghasilkan temuan ├─ scan aset milik ruangan lain    → SCR-I15 → temuan (lokasi TIDAK diubah) ├─ aset tidak ditemukan            → SCR-I09 penandaan MANUAL → temuan ├─ kondisi berbeda                 → temuan dicatat DULU, status diperbarui setelahnya ├─ SCR-I06 selisih komponen Tipe B → temuan ├─ SCR-I07 kewajiban Tipe A menyimpang → temuan ├─ SCR-I08 karakteristik ruangan tidak sesuai → temuan (auditor tidak mengubah data) └─ barang fisik tidak terdaftar    → temuan (tidak langsung didaftarkan sebagai aset) Dikecualikan dari kewajiban scan: aset berstatus keluar; aset dalam PO aktif (keberadaannya tetap ditampilkan agar tidak disangka hilang) Aset sedang dipinjamkan: dikecualikan dari scan namun WAJIB ditandai auditor → SCR-I10 Tutup Sesi (manual) → SCR-I11/I12 Inventaris menindak & menutup temuan → SCR-I13 Tutup Periode  (terkunci sampai seluruh prasyarat terpenuhi) → SCR-I14 BA Rekap → cetak → TTD Auditor, Inventaris, Romo → scan → unggah |
|---|


Penggabungan otomatis: bila satu aset menghasilkan dua temuan bertentangan (hilang di ruangan A, ditemukan di ruangan B), sistem menggabungkannya menjadi satu temuan tanpa campur tangan pengguna.

## UF-12 — Penghapusan Aset


| SCR-J01 Catat Penghapusan → status "Dalam Proses Penghapusan" (aset TETAP disusutkan; aset TIDAK dapat dipindahkan) → SCR-J03 Cetak BA draft → TTD Pelaksana, Inventaris, Sarpras, Romo → scan → SCR-J04 Unggah BA final → status "Dihapus" → terbit baris penghentian penyusutan: sisa nilai buku, tanggal, nomor BA |
|---|



## UF-13 — Scan QR di Lapangan


| Tombol SCAN (bottom nav) ├─ kode berpola NOMOR ASET  → SCR-D01 kartu aset + aksi kontekstual └─ kode berpola URL RUANGAN → periksa login → SCR-D02 Halaman QR Ruangan → Tambah Aset / Pindahkan Aset / Mulai Audit |
|---|



## UF-14 — Membuat Pengguna & Memberi Akses


| SCR-M01 → SCR-M02 buat akun (nama, email, aktif) → akun belum punya akses ke tenant mana pun → SCR-M03 tambah baris pengguna–tenant–role  (satu baris per tenant) → pengguna login → SCR-A02 melihat hanya tenant yang punya baris role Pencabutan: SCR-M04 → cabut satu role (tenant lain tidak terpengaruh) → atau nonaktifkan akun (seluruh akses hilang, akun tidak dihapus) |
|---|



# 7. Role → Screen Access Mapping

Cara membaca: ✓ = screen dirender lengkap dengan aksinya · L = dirender tetapi hanya baca (lihat saja) · — = tidak dirender sama sekali, termasuk menunya. Seluruh baris berlaku dalam lingkup satu tenant aktif. Tidak ada wewenang yang menembus batas tenant secara otomatis.

| ID | Screen | Admin | Inventaris | Sarpras | Bendahara | Sekretariat | Romo | Auditor |
|---|---|---|---|---|---|---|---|---|
| SCR-A01 | Login | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| SCR-A02 | Pemilihan Tenant | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| SCR-A03 | Tenant Switcher | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| SCR-A04–A07 | Profil · Kata Sandi · 403 · 404 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| SCR-B01 | Dashboard | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| SCR-B02 | Tugas Saya | ✓ | ✓ | ✓ | L | L | L | ✓ |
| SCR-C01 | Daftar Aset | ✓ | ✓ | ✓ | L | L | L | L |
| SCR-C02 | Daftar Draft Aset | ✓ | ✓ | ✓ | — | — | — | — |
| SCR-C03 | Detail Aset | ✓ | ✓ | ✓ | L | L | L | L |
| SCR-C04 | Input Tunggal | ✓ | ✓ | ✓ | — | — | — | — |
| SCR-C05 | Input Massal | ✓ | ✓ | ✓ | — | — | — | — |
| SCR-C06 | Impor Excel | ✓ | — | — | — | — | — | — |
| SCR-C07 | Unggah Invoice & OCR | ✓ | ✓ | ✓ | — | — | — | — |
| SCR-C08 | Pemilahan Item Invoice | ✓ | ✓ | ✓ | — | — | — | — |
| SCR-C09 | Konfirmasi Finalisasi | ✓ | ✓ | ✓ | — | — | — | — |
| SCR-C10 | Cetak Stiker QR | ✓ | ✓ | ✓ | — | — | — | — |
| SCR-C11 | Edit Aset | ✓ | ✓ | ✓ | — | — | — | — |
| SCR-C12 | Item Anak Tipe A | ✓ | ✓ | ✓ | L | L | L | L |
| SCR-C13 | Item Anak Tipe B | ✓ | ✓ | ✓ | L | L | L | L |
| SCR-C14 | Riwayat Status Aset | L | L | L | L | L | L | L |
| SCR-C15 | Jadwal Pemeliharaan Aset | ✓ | ✓ | ✓ | L | L | L | — |
| SCR-C16 | Ubah Status (di luar audit) | ✓ | ✓ | ✓ | — | — | — | — |
| SCR-D01 | Pemindai QR Aset | ✓ | ✓ | ✓ | — | — | — | ✓ |
| SCR-D02 | Halaman QR Ruangan | ✓ | ✓ | ✓ | L | L | L | ✓ |
| SCR-E01 | Daftar Lokasi Utama | ✓ | L | L | L | L | L | L |
| SCR-E02 | Daftar Ruangan | ✓ | ✓ | ✓ | L | L | L | L |
| SCR-E03 | Detail Ruangan | ✓ | ✓ | ✓ | L | L | L | L |
| SCR-E04 | Form Ruangan | ✓ | — | — | — | — | — | — |
| SCR-E05 | Kelola Karakteristik Ruangan | ✓ | ✓ | ✓ | — | — | — | — |
| SCR-E06 | Riwayat Perubahan Ruangan | L | L | L | L | L | L | L |
| SCR-E07 | QR Ruangan | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| SCR-F01 | Riwayat Pemindahan | L | L | L | L | L | L | L |
| SCR-F02 | Pemindahan Permanen | ✓ | ✓ | ✓ | — | — | — | — |
| SCR-F03 | Pemindahan Massal | ✓ | ✓ | ✓ | — | — | — | — |
| SCR-F04 | Catat Peminjaman | ✓ | ✓ | ✓ | — | — | — | — |
| SCR-F05 | Daftar Peminjaman Aktif | ✓ | ✓ | ✓ | L | L | L | L |
| SCR-F06 | Catat Pengembalian | ✓ | ✓ | ✓ | — | — | — | — |
| SCR-F07 | Pinjam Antar Tenant | ✓ | ✓ | — | — | — | — | — |
| SCR-F08 | Hibah Antar Tenant | ✓ | ✓ | — | — | — | — | — |
| SCR-F09 | Koreksi Pemindahan | ✓ | ✓ | ✓ | — | — | — | — |
| SCR-F10 | Konfirmasi Pemindahan saat Audit | ✓ | ✓ | ✓ | — | — | — | — |
| SCR-G01 | Rekomendasi Pemeliharaan Rutin | ✓ | ✓ | ✓ | L | L | L | — |
| SCR-G02 | Pemeliharaan Tanpa Vendor | ✓ | ✓ | ✓ | — | — | — | — |
| SCR-G03 | Daftar PO | ✓ | ✓ | ✓ | L | L | L | — |
| SCR-G04 | Buat PO Rutin | ✓ | ✓ | ✓ | — | — | — | — |
| SCR-G05 | Buat PO Insidental | ✓ | ✓ | ✓ | — | — | — | — |
| SCR-G06 | Detail PO | ✓ | ✓ | ✓ | L | L | L | — |
| SCR-G07 | Cetak PO | ✓ | ✓ | ✓ | L | L | ✓ | — |
| SCR-G08 | Unggah PO ber-TTD | ✓ | ✓ | — | — | — | — | — |
| SCR-G09 | Kelola Sesi Kerja Vendor | — | ✓ | — | — | — | — | — |
| SCR-G10 | Usulan Status Vendor | — | ✓ | — | — | — | — | — |
| SCR-G11 | Daftar Tindak Lanjut | — | ✓ | — | — | — | — | — |
| SCR-G12 | Draft Konfirmasi Pemeliharaan | ✓ | ✓ | ✓ | L | L | L | — |
| SCR-G13 | Pembayaran & Invoice PO | ✓ | ✓ | ✓ | L | L | — | — |
| SCR-G14 | Hasil Crosscheck Sesi Vendor | — | ✓ | L | — | — | — | — |
| SCR-I01 | Daftar Periode Stock Opname | ✓ | ✓ | L | L | L | L | ✓ |
| SCR-I02 | Buka Periode | ✓ | ✓ | — | — | — | — | — |
| SCR-I03 | Detail & Progres Periode | ✓ | ✓ | L | L | L | L | ✓ |
| SCR-I04 | Daftar Sesi Audit Ruangan | ✓ | ✓ | — | — | — | — | ✓ |
| SCR-I05 | Sesi Audit Ruangan | ✓ | ✓ | — | — | — | — | ✓ |
| SCR-I06 | Verifikasi Item Anak Tipe B | ✓ | ✓ | — | — | — | — | ✓ |
| SCR-I07 | Verifikasi Item Anak Tipe A | ✓ | ✓ | — | — | — | — | ✓ |
| SCR-I08 | Verifikasi Karakteristik Ruangan | ✓ | ✓ | — | — | — | — | ✓ |
| SCR-I09 | Tandai Aset Tidak Ditemukan | ✓ | ✓ | — | — | — | — | ✓ |
| SCR-I10 | Tutup Sesi Ruangan | ✓ | ✓ | — | — | — | — | ✓ |
| SCR-I11 | Daftar Temuan Audit | L | ✓ | L | L | L | L | L |
| SCR-I12 | Detail & Tindak Temuan | L | ✓ | — | — | — | — | L |
| SCR-I13 | Tutup Periode | ✓ | ✓ | — | — | — | — | — |
| SCR-I14 | BA Rekap Audit | ✓ | ✓ | L | L | L | ✓ | ✓ |
| SCR-I15 | Aset Ditemukan di Ruangan Lain | ✓ | ✓ | — | — | — | — | ✓ |
| SCR-J01 | Catat Penghapusan | ✓ | ✓ | — | — | — | — | — |
| SCR-J02 | Daftar Proses Penghapusan | ✓ | ✓ | L | L | L | L | — |
| SCR-J03 | Cetak BA Penghapusan | ✓ | ✓ | ✓ | L | L | ✓ | — |
| SCR-J04 | Unggah BA Final | ✓ | ✓ | — | — | — | — | — |
| SCR-J05 | Penggantian Aset | ✓ | ✓ | ✓ | — | — | — | — |
| SCR-J06 | Pelepasan Komponen Tipe B | ✓ | ✓ | ✓ | — | — | — | — |
| SCR-K01 | Ringkasan Penyusutan | ✓ | L | L | ✓ | L | L | — |
| SCR-K02 | Riwayat Penyusutan Aset | ✓ | L | L | ✓ | L | L | — |
| SCR-K03 | Eksekusi Penyusutan Tahunan | ✓ | — | — | L | — | — | — |
| SCR-K04 | Penerapan Ulang Klasifikasi Finansial | ✓ | — | — | — | — | — | — |
| SCR-L01 | Master Kategori (pohon) | ✓ | L | L | L | L | L | L |
| SCR-L02 | Form Kategori Induk | ✓ | — | — | — | — | — | — |
| SCR-L03 | Form Sub-kategori | ✓ | — | — | — | — | — | — |
| SCR-L04 | Form Jenis Barang | ✓ | ✓ | — | — | — | — | — |
| SCR-L05 | Custom Field per Kategori | ✓ | — | — | — | — | — | — |
| SCR-L06 | Master Satuan Hitung | ✓ | — | — | — | — | — | — |
| SCR-L07 | Master Status Aset | ✓ | L | L | — | — | — | L |
| SCR-L08 | Master Alasan Pemindahan | ✓ | — | — | — | — | — | — |
| SCR-L09 | Master Mitra | ✓ (Admin tenant SY saja) | L | L | L | — | — | — |
| SCR-L10 | Master Donatur | ✓ | L | L | L | — | — | — |
| SCR-L11 | Master Peminjam | ✓ | L | L | — | — | — | — |
| SCR-L12 | Referensi Kelompok Pajak | ✓ | L | L | L | — | — | — |
| SCR-L13 | Master Kata Kunci Habis Pakai | ✓ | — | — | — | — | — | — |
| SCR-L14 | Master Divisi Pengelola | ✓ | — | — | — | — | — | — |
| SCR-L15 | Master Lokasi Utama | ✓ | — | — | — | — | — | — |
| SCR-M01–M05 | Pengguna & Akses | ✓ | — | — | — | — | — | — |
| SCR-N01 | Pusat Laporan & Dokumen | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| SCR-N02 | Penyusun Laporan | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| SCR-N03 | Pusat Notifikasi | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| SCR-N04 | Pengaturan Notifikasi | ✓ | — | — | — | — | — | — |



## Catatan penting atas tabel akses


| No | Catatan | Dasar |
|---|---|---|
| AC-01 | Grup H (Portal Vendor) tidak muncul pada tabel ini karena Vendor bukan role sistem dan tidak memiliki akun | FR-21 Batasan |
| AC-02 | Baris "Tanda tangan …" pada matriks MRD Section 8 adalah tanda tangan fisik, bukan aksi sistem. Karena itu tidak ada screen "tanda tangan" — yang ada hanya screen Cetak dan screen Unggah scan | Section 1.5 Out of Scope |
| AC-03 | Kolom Romo pada SCR-G07, SCR-J03, dan SCR-I14 bernilai ✓ dalam arti "dapat membuka & mencetak dokumen untuk ditandatangani", bukan dalam arti dapat mengubah data | Section 8 (Export Laporan seluruh role) |
| AC-04 | Auditor mendapat ✓ pada seluruh screen sesi audit, tetapi tetap — pada SCR-C11 (edit aset), SCR-E05 (karakteristik ruangan), SCR-I02/I13 (buka & tutup periode), dan SCR-I12 dalam arti menutup temuan | Section 8, catatan perubahan v6.0 |
| AC-05 | SCR-L09 Master Mitra hanya dapat dikelola Admin tenant SY. Admin tenant JP dan AG melihatnya sebagai L (baca saja) | BR-152 |
| AC-06 | Penanda Review Kelompok Pajak pada SCR-L02/L03 dikelola Admin; Bendahara melihatnya melalui SCR-L12 dan SCR-K01 sebagai baca saja | Section 8 baris "Kelola master lain", DD-41 |
| AC-07 | Nilai L tetap berarti screen dirender. Nilai — berarti screen dan menunya tidak dirender; akses langsung lewat URL berakhir di SCR-A06 | K-04 |



# 8. Responsive Priority per Screen

Definisi yang dipakai:

| Label | Arti | Konsekuensi Desain |
|---|---|---|
| Desktop-first | Dirancang untuk layar lebar dulu; versi ponsel cukup dapat dibaca | Tabel padat, form panjang, banyak kolom. Di ponsel boleh berbentuk daftar ringkas atau kartu |
| Mobile-first | Dirancang untuk satu tangan di lapangan dulu | Tombol besar, satu tugas per layar, kamera sebagai warga kelas satu, tahan koneksi lemah |
| Both | Dipakai serius di kedua perangkat | Dua tata letak yang sama matangnya, bukan satu yang diperkecil |



| Prioritas | Screen | Alasan |
|---|---|---|
| Mobile-first | SCR-D01, SCR-D02, SCR-I04, SCR-I05, SCR-I06, SCR-I07, SCR-I08, SCR-I09, SCR-I10, SCR-I15, SCR-F02, SCR-F03, SCR-F04, SCR-F06, SCR-H01, SCR-H02, SCR-H03, SCR-H04, SCR-H05, SCR-H06, SCR-H07 | Seluruhnya dikerjakan sambil berdiri di ruangan atau di depan barang, dengan kamera aktif |
| Both | SCR-A01, SCR-A02, SCR-A03, SCR-B01, SCR-B02, SCR-C01, SCR-C03, SCR-C04, SCR-C12, SCR-C13, SCR-C16, SCR-E02, SCR-E03, SCR-E05, SCR-F05, SCR-G01, SCR-G02, SCR-G11, SCR-I01, SCR-I03, SCR-I11, SCR-I12, SCR-J01, SCR-J06, SCR-N03 | Dipakai di kantor maupun di lapangan; Inventaris berpindah perangkat dalam satu hari kerja |
| Desktop-first | SCR-A04, SCR-A05, SCR-A06, SCR-A07, SCR-C02, SCR-C05, SCR-C06, SCR-C07, SCR-C08, SCR-C09, SCR-C10, SCR-C11, SCR-C14, SCR-C15, SCR-E01, SCR-E04, SCR-E06, SCR-E07, SCR-F01, SCR-F07, SCR-F08, SCR-F09, SCR-F10, SCR-G03, SCR-G04, SCR-G05, SCR-G06, SCR-G07, SCR-G08, SCR-G09, SCR-G10, SCR-G12, SCR-G13, SCR-G14, SCR-I02, SCR-I13, SCR-I14, SCR-J02, SCR-J03, SCR-J04, SCR-J05, SCR-K01, SCR-K02, SCR-K03, SCR-K04, seluruh SCR-L, seluruh SCR-M, SCR-N01, SCR-N02, SCR-N04 | Pekerjaan meja: tabel lebar, form panjang, wizard bercabang, dokumen cetak |


Catatan khusus.

| No | Catatan |
|---|---|
| RP-01 | Portal Vendor (grup H) wajib mobile-first tanpa kecuali — vendor bekerja di lokasi dengan ponsel pribadi |
| RP-02 | SCR-I05 adalah screen mobile paling kritis di sistem. Auditor mengulang siklus scan puluhan kali per ruangan; setiap ketukan tambahan berlipat ganda |
| RP-03 | SCR-C05 (Input Massal) dan SCR-C06 (Impor Excel) tidak perlu dipaksakan nyaman di ponsel — keduanya pekerjaan meja |
| RP-04 | Indikator Tenant Aktif wajib tampil pada seluruh prioritas, termasuk di layar ponsel tersempit |



# 9. State Penting Setiap Screen


## 9.1 Pola State (dipakai berulang)

Tujuh state wajib dipikirkan untuk setiap screen. Agar tidak diulang 114 kali, di bawah ini didefinisikan tujuh pola; Section 9.2 memetakan setiap screen ke pola dan menambahkan state khusus yang tidak tercakup pola.
Pola ST-P1 — Screen Daftar / Tabel

| State | Isi |
|---|---|
| Normal | Tabel terisi, filter aktif terlihat, jumlah baris ditampilkan |
| Empty | Dibedakan dua macam: belum ada data sama sekali (ajakan membuat data pertama + tombol aksi) dan hasil filter kosong (ajakan melonggarkan filter + tombol Reset Filter) |
| Loading | Kerangka baris (skeleton) sejumlah baris terakhir, bukan pemutar di tengah layar |
| Error | Pesan gagal memuat + tombol Coba Lagi; filter tetap tersimpan |
| Warning | Pita di atas tabel untuk kondisi yang perlu perhatian (mis. "3 peminjaman melewati tenggat") |
| Disabled/Locked | Tombol aksi massal nonaktif selama belum ada baris terpilih; tombol yang tidak berwenang tidak dirender |
| Success | Notifikasi singkat setelah aksi + baris terkait disorot sesaat |


Pola ST-P2 — Screen Form / Wizard

| State | Isi |
|---|---|
| Normal | Field aktif, indikator langkah, tombol lanjut/simpan |
| Empty | Field kosong dengan contoh pengisian; dropdown bertingkat: level bawah nonaktif sampai level atas dipilih |
| Loading | Tombol simpan menjadi keadaan menunggu dan terkunci agar tidak tersimpan ganda |
| Error | Dua tingkat: galat per field di bawah field, dan ringkasan galat di atas form yang menautkan ke field bermasalah |
| Warning | Peringatan lunak yang tidak memblokir (mis. nama cocok daftar kata kunci habis pakai; nilai berbeda jauh dari rata-rata) |
| Disabled/Locked | Field yang tidak boleh diubah (nomor aset, kode kategori terpakai); tombol lanjut terkunci selama field wajib kosong |
| Success | Halaman hasil dengan ringkasan + tautan ke objek yang baru dibuat |


Pola ST-P3 — Screen Scan / Kamera

| State | Isi |
|---|---|
| Normal | Pratinjau kamera aktif, kotak bidik, penghitung progres |
| Empty | Belum ada aset ter-scan pada sesi ini + petunjuk singkat |
| Loading | Sedang meminta izin kamera; sedang mencari data aset setelah kode terbaca |
| Error | Izin kamera ditolak (+ jalan keluar: masukan manual); kode tidak terbaca; nomor aset tidak dikenal; aset di luar lingkup (di luar PO bagi vendor, di luar ruangan bagi auditor) |
| Warning | Aset sudah pernah di-scan pada sesi ini; aset terdaftar di ruangan lain |
| Disabled/Locked | Sesi sudah ditutup; periode sudah ditutup; token kedaluwarsa |
| Success | Kartu hasil scan muncul + umpan balik getar/suara + penghitung bertambah |


Pola ST-P4 — Screen Detail

| State | Isi |
|---|---|
| Normal | Seluruh tab terisi, badge status (Kanal 1) dan chip kondisi transaksi (Kanal 2) tampil terpisah |
| Empty | Per tab: "Belum ada Item Anak", "Belum ada riwayat pemeliharaan", "Jadwal pemeliharaan belum diisi" |
| Loading | Kerangka header dulu, tab dimuat menyusul |
| Error | Objek tidak ditemukan; objek milik tenant lain → SCR-A06 |
| Warning | Pita untuk kondisi yang membatasi: "Aset sedang dalam PO aktif — pemindahan tidak tersedia"; "Peminjaman melewati tenggat" |
| Disabled/Locked | Tombol aksi yang terhalang penanda mengunci_transaksi ditampilkan nonaktif disertai alasannya, bukan disembunyikan — pengguna berwenang perlu tahu mengapa |
| Success | Notifikasi setelah perubahan + riwayat bertambah satu baris |


Pola ST-P5 — Screen Dokumen (Cetak & Unggah)

| State | Isi |
|---|---|
| Normal | Pratinjau dokumen + tombol Cetak + area unggah |
| Empty | Belum ada berkas terunggah |
| Loading | Sedang menyiapkan dokumen; sedang mengunggah dengan indikator persen |
| Error | Gagal menyiapkan; format berkas tidak didukung; ukuran melebihi batas |
| Warning | "Dokumen ini perlu tanda tangan fisik sebelum diunggah kembali" |
| Disabled/Locked | Tombol unggah terkunci selama dokumen belum dicetak; dokumen yang sudah final tidak dapat diganti |
| Success | Berkas tersimpan + status objek induk berubah + tautan lihat berkas |


Pola ST-P6 — Screen Proses Massal / Batch

| State | Isi |
|---|---|
| Normal | Ringkasan sebelum jalan + tombol Jalankan |
| Empty | Tidak ada baris yang memenuhi syarat untuk diproses |
| Loading | Progres berjalan dengan jumlah baris selesai; peringatan agar tidak menutup halaman |
| Error | Proses gagal seluruhnya + alasan; tidak ada perubahan separuh jalan |
| Warning | Daftar baris yang akan dilewati beserta alasannya, ditampilkan sebelum proses dijalankan |
| Disabled/Locked | Tombol Jalankan terkunci selama pratinjau belum dibuka; terkunci bila proses lain sedang berjalan |
| Success | Laporan hasil: jumlah berhasil, jumlah dilewati, jumlah gagal + tombol unduh rincian |


Pola ST-P7 — Screen Portal Vendor

| State | Isi |
|---|---|
| Normal | Halaman polos tanpa navigasi aplikasi, hanya lingkup satu PO |
| Empty | Belum ada aset dikerjakan pada sesi ini |
| Loading | Sedang memeriksa token; sedang mengunggah foto |
| Error | Token tidak berlaku · sesi sudah ditutup · aset di luar PO · foto gagal diunggah |
| Warning | "Foto sesudah belum diunggah"; "Masih ada aset belum dituntaskan" |
| Disabled/Locked | Tombol Kirim terkunci selama masih ada aset berjalan tanpa jam selesai; seluruh field terkunci setelah sesi ditutup |
| Success | Konfirmasi kiriman + hasil crosscheck |



## 9.2 Pemetaan Screen → Pola + State Khusus


| Screen | Pola | State Khusus yang WAJIB Ada |
|---|---|---|
| SCR-A01 | ST-P2 | Error: kredensial salah · akun dinonaktifkan (pesan berbeda). Disabled: tombol terkunci saat proses berjalan |
| SCR-A02 | ST-P1 | Empty kritis: pengguna tidak memiliki role di tenant mana pun → pesan "Hubungi Admin untuk mendapatkan akses", bukan halaman kosong |
| SCR-A03 | ST-P1 | Warning: konfirmasi kehilangan pekerjaan berjalan. Disabled: tenant aktif tidak dapat dipilih ulang |
| SCR-B01 | ST-P1 | Empty per blok, bukan satu empty untuk seluruh dashboard. Loading per blok agar blok cepat tidak menunggu blok lambat. Warning: pita periode audit sedang berjalan |
| SCR-B02 | ST-P1 | Empty positif: "Tidak ada pekerjaan tergantung" |
| SCR-C01 | ST-P1 | Warning: pita "N draft menunggu finalisasi" dengan tautan ke SCR-C02 |
| SCR-C02 | ST-P1 | Normal wajib memakai pita DRAFT tingkat halaman. Warning: draft menggantung >1 bulan. Empty positif: "Tidak ada draft tertunda" |
| SCR-C03 | ST-P4 | Disabled beralasan untuk aksi yang terhalang mengunci_transaksi, PO aktif, atau proses penghapusan |
| SCR-C04 | ST-P2 | Warning: nama cocok daftar kata kunci habis pakai (tidak memblokir). Error: tahun perolehan di luar rentang 1950–tahun berjalan. Disabled: dropdown Sub-kategori terkunci sebelum Kategori dipilih; Jenis Barang terkunci sebelum Sub-kategori dipilih |
| SCR-C05 | ST-P2 + ST-P6 | Warning wajib: pratinjau pembagian biaya lain-lain beserta penegasan sisa pembulatan. Success: daftar N nomor aset yang terbit |
| SCR-C06 | ST-P6 | Error per baris wajib ditampilkan beserta alasannya; baris gagal tidak dipaksa masuk. Warning: "Hanya kewajiban foto yang dilonggarkan" |
| SCR-C07 | ST-P2 | Error khusus: OCR gagal → form kosong siap isi manual, bukan halaman galat. Warning tetap: "Hasil OCR wajib dikonfirmasi" |
| SCR-C08 | ST-P2 | Error: total pilihan tidak sama dengan nilai invoice |
| SCR-C09 | ST-P2 | Warning wajib: nomor aset terbit permanen dan tidak dipakai ulang. Disabled: tombol Finalkan terkunci selama field wajib kosong |
| SCR-C11 | ST-P2 | Warning wajib saat mengubah nilai perolehan / umur ekonomis / kelompok pajak: nilai buku dihitung ulang seketika + baris penyesuaian baru |
| SCR-C12 | ST-P1 | Warning: tenggat mendekati (kuning) dan tenggat lewat (merah) dibedakan |
| SCR-C13 | ST-P1 | Success: jumlah per biji diperbarui otomatis setelah komponen dilepas |
| SCR-C14 | ST-P1 | Disabled mutlak: tidak ada tombol hapus/edit sama sekali (append-only) |
| SCR-C15 | ST-P2 | Empty bermakna: "Aset tanpa jadwal tidak akan pernah muncul sebagai rekomendasi pemeliharaan" |
| SCR-C16 | ST-P2 | Warning: pratinjau akibat tiga penanda perilaku status yang dipilih |
| SCR-D01 | ST-P3 | Error: izin kamera ditolak → jalan keluar masukan manual. Warning: aset berstatus mengunci transaksi → aksi terbatas |
| SCR-D02 | ST-P4 | Error khusus: belum login → diarahkan ke SCR-A01, kembali ke halaman ini setelah masuk. Error: ruangan milik tenant lain → SCR-A06. Empty: ruangan tanpa aset |
| SCR-E02 | ST-P1 | Warning: ruangan placeholder "Tidak Diketahui" masih berisi N aset yang perlu diverifikasi |
| SCR-E03 | ST-P4 | Disabled: tombol Mulai Audit hanya aktif bila ada periode berjalan dan ruangan termasuk wajib diaudit |
| SCR-E04 | ST-P2 | Warning wajib saat menonaktifkan ruangan: tidak akan muncul sebagai tujuan pemindahan; sebutkan jumlah aset yang masih ada di dalamnya |
| SCR-F02 | ST-P2 | Error pemblokir wajib ditampilkan dengan alasan spesifik: aset dalam PO aktif · aset Dalam Proses Penghapusan · ruangan tujuan nonaktif. Warning: periode audit berjalan → SCR-F10 |
| SCR-F03 | ST-P2 + ST-P6 | Empty: keranjang kosong. Error sebagian: daftar aset yang ditolak beserta alasannya, aset lain tetap diproses |
| SCR-F04 | ST-P2 | Warning tetap: "Lokasi tercatat tidak berubah" |
| SCR-F05 | ST-P1 | Warning: baris terlambat ditandai berbeda dan diurutkan ke atas |
| SCR-F07 | ST-P2 | Warning tetap: tenant tujuan tidak dapat melihat aset ini |
| SCR-F08 | ST-P2 + ST-P5 | Warning wajib sebelum lanjut: aset asal menjadi Dihibahkan, riwayat lama tetap di tenant asal. Disabled: tombol Unggah BA terkunci sebelum BA dicetak |
| SCR-F09 | ST-P2 | Warning tetap: riwayat lama tidak dihapus, sistem membuat baris pembatalan |
| SCR-G01 | ST-P1 | Empty bermakna: "Tidak ada aset berjadwal bulan ini. Aset tanpa jadwal terisi tidak muncul di sini" |
| SCR-G03 | ST-P1 | Warning: PO berstatus Terbit yang belum ada sesi kerja setelah sekian lama |
| SCR-G04 | ST-P2 | Error: aset dari tenant berbeda tidak dapat digabung. Disabled: pilihan vendor terbatas pada Mitra berperan Vendor |
| SCR-G06 | ST-P4 | Disabled bertahap: tombol aktif hanya sesuai status PO saat ini |
| SCR-G08 | ST-P5 | Disabled: terkunci selama PO belum dicetak |
| SCR-G09 | ST-P2 | Success wajib: tautan + token ditampilkan sekali dengan tombol salin. Warning: token berakhir bersama sesi. Disabled: tidak dapat membuka sesi pada PO berstatus Draft |
| SCR-G10 | ST-P1 | Empty positif: tidak ada usulan menunggu. Warning tetap: usulan ditolak tetap berada di Daftar Tindak Lanjut |
| SCR-G11 | ST-P1 | Label sumber "Usulan Vendor" wajib tampil pada setiap baris agar tidak tertukar dengan Temuan Audit |
| SCR-G12 | ST-P5 | Disabled: terkunci selama crosscheck belum lolos |
| SCR-G14 | ST-P1 | Warning: daftar aset bercatatan URGENT. Error: jumlah aset tidak sesuai PO → Draft Konfirmasi tidak dapat diterbitkan |
| SCR-I01 | ST-P1 | Disabled: tombol Buka Periode Baru terkunci selama masih ada periode berjalan |
| SCR-I02 | ST-P2 | Error: tidak ada ruangan dipilih. Warning: ruangan yang dikecualikan didaftar ulang untuk dikonfirmasi |
| SCR-I03 | ST-P1 | Warning: ruangan belum diaudit menjelang akhir periode. Disabled beralasan: tombol Tutup Periode |
| SCR-I05 | ST-P3 | Empty: ruangan tanpa aset. Warning: sesi tergantung dilanjutkan oleh petugas berbeda → konfirmasi. Daftar pengecualian wajib tampil terpisah (aset berstatus keluar, aset dalam PO aktif, aset dipinjamkan). Disabled: seluruh aksi terkunci bila periode sudah ditutup |
| SCR-I06 | ST-P2 | Warning: selisih jumlah komponen langsung ditampilkan sebelum disimpan |
| SCR-I08 | ST-P2 | Disabled mutlak: tidak ada tombol edit karakteristik — auditor hanya mencatat |
| SCR-I09 | ST-P2 | Error: catatan wajib belum diisi. Warning tetap: penandaan bersifat manual |
| SCR-I10 | ST-P2 | Warning wajib: sesi tertutup tidak dapat dibuka kembali. Ringkasan temuan ditampilkan sebelum konfirmasi |
| SCR-I11 | ST-P1 | Label sumber "Stock Opname" wajib tampil pada setiap baris. Empty positif: tidak ada temuan terbuka |
| SCR-I12 | ST-P2 | Error: catatan penutupan wajib. Warning tetap: temuan tidak hilang otomatis walaupun aset sudah diproses |
| SCR-I13 | ST-P2 | Disabled beralasan wajib: daftar prasyarat yang belum terpenuhi ditampilkan satu per satu, bukan sekadar tombol mati |
| SCR-J01 | ST-P2 | Warning wajib: aset tetap disusutkan selama proses BA berjalan dan tidak dapat dipindahkan |
| SCR-J04 | ST-P5 | Disabled: terkunci sebelum BA draft dicetak. Success: status menjadi Dihapus + baris penghentian penyusutan terbit |
| SCR-J06 | ST-P2 | Warning tetap: tanpa Berita Acara; jumlah per biji berkurang |
| SCR-K01 | ST-P1 | Normal wajib menampilkan dua jalur berdampingan, tidak pernah satu angka tunggal |
| SCR-K02 | ST-P1 | Baris penyesuaian ditandai berbeda dari baris perhitungan biasa. Disabled mutlak: tidak ada tombol ubah/hapus |
| SCR-K03 | ST-P6 | Warning: daftar aset dikecualikan (nilai perolehan 0/kosong) ditampilkan sebelum dijalankan |
| SCR-K04 | ST-P6 | Warning wajib: lingkup maksimal satu Sub-kategori · aset dengan nilai yang diubah manual akan dilewati · Bendahara akan diberi tahu |
| SCR-L01 | ST-P1 | Empty per level. Warning: kategori tanpa Default Umur Ekonomis atau Default Kelompok Pajak |
| SCR-L02 | ST-P2 | Disabled: kode kategori terkunci setelah dipakai pada nomor aset |
| SCR-L03 | ST-P2 | Normal wajib memuat panel nilai efektif (aset > sub-kategori > kategori induk) |
| SCR-L04 | ST-P2 | Warning: nama mirip dengan Jenis Barang yang sudah ada; nama cocok daftar kata kunci habis pakai |
| SCR-L06 | ST-P1 | Disabled: satuan yang sedang dipakai tidak dapat dihapus, hanya dinonaktifkan |
| SCR-L07 | ST-P1 | Disabled: delapan status bawaan dan status yang sedang dipakai tidak dapat dihapus. Normal wajib memuat penegasan bahwa PO aktif, peminjaman, dan draft bukan status |
| SCR-L09 | ST-P1 | Disabled tingkat screen: Admin tenant JP/AG melihat baca saja disertai keterangan "Master Mitra dikelola Admin tenant SY" |
| SCR-M01 | ST-P1 | Disabled mutlak: tidak ada tombol Hapus Pengguna |
| SCR-M03 | ST-P2 | Error: baris pengguna–tenant–role ganda. Warning tetap: tidak ada pewarisan akses antar tenant |
| SCR-M04 | ST-P2 | Warning wajib berbeda untuk dua tindakan: cabut role (tenant lain aman) vs nonaktifkan akun (seluruh akses hilang) |
| SCR-N01 | ST-P1 | Warning tetap: seluruh laporan hanya mencakup tenant aktif |
| SCR-N02 | ST-P6 | Empty: parameter menghasilkan nol baris → tawarkan melonggarkan filter sebelum mengunduh berkas kosong |
| SCR-N03 | ST-P1 | Empty positif: tidak ada notifikasi baru |
| SCR-H01–H07 | ST-P7 | Error khusus wajib: token kedaluwarsa · sesi sudah ditutup · aset di luar PO. Disabled: seluruh field terkunci setelah sesi ditutup |



## 9.3 Aturan State yang Mengikat


| No | Aturan | Alasan |
|---|---|---|
| S-01 | Tombol yang terkunci karena aturan bisnis ditampilkan nonaktif beserta alasannya; tombol yang terkunci karena wewenang tidak dirender sama sekali | Dua hal berbeda: yang pertama pengguna berhak tahu, yang kedua tidak perlu diketahui |
| S-02 | Setiap empty state menyebutkan langkah berikutnya, bukan sekadar "Tidak ada data" | Sistem ini menggantikan Excel; pengguna baru perlu dituntun |
| S-03 | Warning tidak pernah memblokir; error selalu memblokir. Keduanya tidak boleh memakai bentuk visual yang sama | BR-178 secara tegas menyebut peringatan lunak, bukan larangan |
| S-04 | Screen append-only (SCR-C14, SCR-E06, SCR-F01, SCR-K02) tidak boleh memiliki tombol ubah maupun hapus dalam keadaan apa pun | BR-20, BR-102, NFR-13 |
| S-05 | Loading tidak pernah menyembunyikan indikator tenant aktif | K-03 |



# 10. Requirement Traceability — Screen ke FR/BR


## 10.1 Screen → Requirement


| Screen | FR Terkait | BR / NFR Terkait |
|---|---|---|
| SCR-A01 | FR-21 | BR-08, BR-18 |
| SCR-A02, SCR-A03 | FR-21 tahap 3–5 | BR-59, BR-167 |
| SCR-A04, SCR-A05 | FR-21 | — |
| SCR-A06, SCR-A07 | FR-21 Prinsip | BR-167 |
| SCR-B01 | FR-18, FR-08 | BR-74, BR-75, BR-167, BR-170 |
| SCR-B02 | FR-05, FR-15, FR-16 | BR-122 |
| SCR-C01 | FR-05, FR-08, FR-20 | BR-74, BR-75, BR-170 |
| SCR-C02 | FR-05 Mekanisme Draft | BR-122 |
| SCR-C03 | FR-05, FR-07, FR-08, FR-09, FR-17, FR-20 | BR-138, BR-165, BR-170 |
| SCR-C04 | FR-01, FR-02, FR-04, FR-05 | BR-03, BR-12, BR-14, BR-109, BR-161, BR-171, BR-173, BR-174, BR-177, BR-178, NFR-01, NFR-02, NFR-03 |
| SCR-C05 | FR-05 Input Massal | BR-115, NFR-16 |
| SCR-C06 | FR-05 Impor Excel, Section 9 | BR-125, BR-126, NFR-15 |
| SCR-C07 | FR-05 tahap 2 & 4 | NFR-09 |
| SCR-C08 | FR-05 tahap 3 | BR-115 |
| SCR-C09 | FR-04, FR-05 tahap 8 | BR-12, BR-14, BR-109, NFR-06 |
| SCR-C10 | FR-06 QR Aset | NFR-04 |
| SCR-C11 | FR-05, FR-17 | BR-102, BR-105, NFR-13, NFR-14 |
| SCR-C12 | FR-07 Tipe A | BR-170 |
| SCR-C13 | FR-07 Tipe B, FR-08 | BR-64, BR-68, BR-74 |
| SCR-C14 | FR-09, FR-20 | BR-20 |
| SCR-C15 | FR-12 Jalur A | BR-168, BR-169 |
| SCR-C16 | FR-20 | BR-138, BR-164, BR-165 |
| SCR-D01 | FR-06 QR Aset | NFR-04 |
| SCR-D02 | FR-06 QR Ruangan, FR-03 | BR-167 |
| SCR-E01, SCR-L15 | FR-03 Kode Lokasi Utama | BR-159, BR-162 |
| SCR-E02, SCR-E04 | FR-03 Sub-lokasi, FR-04 | BR-159, BR-162 |
| SCR-E03 | FR-03, FR-06 | — |
| SCR-E05, SCR-E06 | FR-03 Karakteristik Ruangan | BR-20 |
| SCR-E07 | FR-06 QR Ruangan, FR-19 | — |
| SCR-F01, SCR-F09 | FR-10 Koreksi Pemindahan | BR-20 |
| SCR-F02 | FR-10 Alur Permanen & Larangan | BR-137, BR-138 |
| SCR-F03 | FR-10 Massal | BR-137 |
| SCR-F04, SCR-F05, SCR-F06 | FR-10 Peminjaman, FR-11 Master Peminjam | BR-132, BR-147, BR-170 |
| SCR-F07 | FR-10 Antar Tenant (Pinjam) | BR-167 |
| SCR-F08 | FR-10 Antar Tenant (Hibah), FR-19 | BR-28, BR-145, AD-08 |
| SCR-F10 | FR-10 Pemindahan saat Periode Audit | BR-84 |
| SCR-G01 | FR-12 Jalur A, FR-18 | BR-168, BR-169 |
| SCR-G02 | FR-12 | — |
| SCR-G03, SCR-G06 | FR-13 | BR-170 |
| SCR-G04 | FR-12 Jalur A, FR-13, FR-04 | DD-48 |
| SCR-G05 | FR-12 Jalur B, FR-13, FR-04 | DD-48 |
| SCR-G07, SCR-G08 | FR-13, FR-19 | Section 1.5 |
| SCR-G09 | FR-14 | BR-39, BR-40, BR-41, BR-42, NFR-05 |
| SCR-G10 | FR-15 | BR-43, BR-71 |
| SCR-G11 | FR-15 | BR-43 |
| SCR-G12 | FR-14, FR-19 | Section 1.5 |
| SCR-G13 | FR-13 Pembayaran | — |
| SCR-G14 | FR-14 | BR-44 |
| SCR-H01–H07 | FR-14, Section 8.1 | BR-39–BR-42, BR-71, NFR-05 |
| SCR-I01, SCR-I03 | FR-16 Struktur Tiga Tingkat | BR-92, BR-160 |
| SCR-I02 | FR-16 tahap 1 | BR-57 |
| SCR-I04, SCR-I05 | FR-16 tahap 2–3, Pengecualian Scan | BR-57, BR-82, BR-87, BR-147, BR-170 |
| SCR-I06 | FR-16 tahap 4, FR-07 Tipe B | BR-64, BR-74 |
| SCR-I07 | FR-16 tahap 5, FR-07 Tipe A | — |
| SCR-I08 | FR-16 tahap 6, FR-03 | — |
| SCR-I09 | FR-16 tahap 7 | BR-82 |
| SCR-I10 | FR-16 tahap 8 | — |
| SCR-I11, SCR-I12 | FR-16 Daftar Temuan Audit, tahap 9 | BR-92, BR-160, NFR-12 |
| SCR-I13 | FR-16 tahap 10 | BR-92, BR-160, NFR-11 |
| SCR-I14 | FR-16 tahap 11, Audit Lintas Tenant, FR-19 | Section 1.5 |
| SCR-I15 | FR-16 Enam Skenario | BR-84, NFR-12 |
| SCR-J01 | FR-09 Penghapusan, FR-20 | BR-24, BR-103, BR-138 |
| SCR-J02, SCR-J03, SCR-J04 | FR-09, FR-19 | BR-25, BR-165 |
| SCR-J05 | FR-09 Penggantian | BR-29 |
| SCR-J06 | FR-09 Pelepasan Komponen, FR-07 Tipe B | BR-68, BR-74 |
| SCR-K01 | FR-17 Dua Jalur Paralel, FR-18 | BR-166 |
| SCR-K02 | FR-17 Penyimpanan & Kasus Khusus | BR-102, NFR-13 |
| SCR-K03 | FR-17 Alur Perhitungan | BR-103, BR-105, BR-166, NFR-14 |
| SCR-K04 | FR-21 Kewenangan Khusus | BR-171, BR-172 |
| SCR-L01, SCR-L02, SCR-L03 | FR-01 Kolom Master Kategori | BR-03, BR-161, BR-162, BR-171, BR-174, BR-177, DD-41 |
| SCR-L04 | FR-01 Level 3 | BR-15, BR-16, BR-178, NFR-01 |
| SCR-L05 | FR-02 | BR-174 |
| SCR-L06 | FR-01 Satuan Hitung | BR-177, DD-51, NFR-01 |
| SCR-L07 | FR-20 seluruhnya | BR-09, BR-57, BR-74, BR-75, BR-138, BR-164, BR-165, BR-170 |
| SCR-L08 | FR-10 Master Alasan Pemindahan | NFR-01 |
| SCR-L09 | FR-11 Master Mitra | BR-04, BR-152 |
| SCR-L10 | FR-11 Master Donatur | BR-151 |
| SCR-L11 | FR-11 Master Peminjam | — |
| SCR-L12 | FR-17 Referensi Kelompok Pajak | DD-41 |
| SCR-L13 | FR-01 Daftar Dikecualikan | BR-16, BR-178 |
| SCR-L14 | Section 1.3 | — |
| SCR-M01–M05 | FR-21 Alur Pembuatan, Pencabutan, Batasan | BR-08, BR-18, BR-167 |
| SCR-N01, SCR-N02 | FR-19 seluruhnya | BR-167 |
| SCR-N03, SCR-N04 | FR-07 Notifikasi, FR-05 Draft, FR-10 Peminjaman, FR-21 | NFR-10 |



## 10.2 Cakupan Terbalik — FR ke Screen


| FR | Screen Pembawa | Cakupan |
|---|---|---|
| FR-01 Master Kategori 3 Level | SCR-L01, L02, L03, L04, L06 | Penuh |
| FR-02 Custom Field Dinamis | SCR-L05, SCR-C04 | Penuh |
| FR-03 Master Lokasi & Ruangan | SCR-E01–E07, SCR-L15 | Penuh |
| FR-04 Penomoran | SCR-C09, SCR-E04, SCR-G04, SCR-G05 | Penuh |
| FR-05 Perolehan Aset | SCR-C04–C09, SCR-C02 | Penuh |
| FR-06 QR Code | SCR-C10, SCR-D01, SCR-D02, SCR-E07 | Penuh — QR Aset & QR Ruangan terpisah |
| FR-07 Item Anak Dua Tipe | SCR-C12, SCR-C13, SCR-I06, SCR-I07, SCR-J06 | Penuh |
| FR-08 Penanda Aset & Statistik | SCR-B01, SCR-C04, SCR-C13 | Penuh — dua angka berdampingan |
| FR-09 Siklus Hidup Aset | SCR-J01–J06, SCR-C14 | Penuh |
| FR-10 Pemindahan Aset | SCR-F01–F10 | Penuh — empat bentuk terpisah |
| FR-11 Master Mitra/Donatur/Peminjam | SCR-L09, L10, L11 | Penuh |
| FR-12 Pemeliharaan Jalur A & B | SCR-G01, G02, G04, G05, SCR-C15 | Penuh |
| FR-13 Purchase Order | SCR-G03, G06, G07, G08, G13 | Penuh — enam status |
| FR-14 Sesi Kerja & Eksekusi Vendor | SCR-G09, SCR-G14, SCR-H01–H07 | Penuh |
| FR-15 Usulan Status & Tindak Lanjut | SCR-G10, SCR-G11 | Penuh |
| FR-16 Audit & Stock Opname | SCR-I01–I15 | Penuh — tiga tingkat, enam skenario, pengecualian scan |
| FR-17 Penyusutan | SCR-K01, K02, K03, SCR-C03 tab | Penuh — dua jalur paralel |
| FR-18 Dashboard | SCR-B01 | Penuh — seluruh 12 butir |
| FR-19 Laporan & Dokumen | SCR-N01, N02 + screen cetak terkait | Penuh — 13 keluaran |
| FR-20 Master Status Aset | SCR-L07, SCR-C16, SCR-C03 | Penuh — 8 status, 3 penanda, 3 kondisi transaksi terpisah |
| FR-21 Pengguna, Role & Akses | SCR-M01–M05, SCR-A02, A03, SCR-K04 | Penuh |



## 10.3 NFR yang Berdampak Langsung ke UI


| NFR | Dampak UI | Screen Terdampak |
|---|---|---|
| NFR-01 Kualitas Data | Seluruh field berisiko variasi penulisan memakai dropdown/master/autocomplete. Teks bebas hanya untuk field yang unik per unit (nomor seri, catatan, keterangan) | SCR-C04, C05, C11, L01–L06, L08, L09 |
| NFR-02 Validasi Input | Tahun perolehan memakai date-picker dengan rentang 1950–tahun berjalan | SCR-C04, C05, C06 |
| NFR-03 Kompresi Gambar | Indikator kompresi saat unggah; tidak ada pilihan kualitas bagi pengguna | SCR-C04, SCR-H04 |
| NFR-04 Kompatibilitas QR | QR aset berisi nomor polos; wajib terbaca tanpa koneksi | SCR-C10, SCR-D01 |
| NFR-05 Keamanan Akses Vendor | Portal vendor tanpa navigasi aplikasi; token berakhir bersama sesi | SCR-H01–H07, SCR-G09 |
| NFR-06 Konkurensi | Tombol Finalkan terkunci selama proses agar tidak terbit nomor ganda | SCR-C09 |
| NFR-10 Kesiapan Notifikasi | Kolom konfigurasi penyedia disediakan kosong; sistem tetap berjalan dengan Email | SCR-N04 |
| NFR-11 Integritas Penutupan Periode | Tombol Tutup Periode terkunci beralasan sampai seluruh prasyarat terpenuhi | SCR-I13 |
| NFR-12 Konsistensi Temuan | Penggabungan temuan bertentangan berjalan otomatis, ditampilkan sebagai satu baris | SCR-I11, SCR-I15 |
| NFR-13 Ketertelusuran Penyusutan | Tidak ada tombol ubah/hapus pada riwayat penyusutan | SCR-K02 |
| NFR-14 Kesegaran Nilai Buku | Peringatan perhitungan ulang seketika saat mengubah nilai/masa manfaat/kelompok pajak | SCR-C11 |
| NFR-15 Integritas Impor | Baris gagal ditampilkan beserta alasan dan tidak dipaksa masuk | SCR-C06 |
| NFR-16 Ketepatan Pembagian Biaya | Pratinjau pembagian biaya lain-lain dengan penegasan sisa pembulatan | SCR-C05, SCR-C08 |



# 11. Catatan Penyerahan ke Google Stitch


| No | Saran Pemakaian | Alasan |
|---|---|---|
| ST-01 | Pakai ID SCR-xNN sebagai nama frame | Menjaga jejak ke Section 7–10 saat desain berkembang |
| ST-02 | Kerjakan grup A, B, C, D lebih dulu | Empat grup ini menentukan shell, sistem penanda tiga kanal, dan pembeda draft/final yang dipakai ulang di seluruh sistem |
| ST-03 | Rancang SCR-I05 dan grup H sebagai mobile-first sungguhan, bukan hasil perkecilan | Keduanya adalah screen dengan pengulangan tertinggi di lapangan |
| ST-04 | Buat komponen bersama lebih dulu: Badge Status (Kanal 1), Chip Kondisi Transaksi (Kanal 2), Pita Draft (Kanal 3), Indikator Tenant Aktif, Kartu Hasil Scan | Lima komponen ini muncul di puluhan screen; membuatnya belakangan berarti mengulang pekerjaan |
| ST-05 | Jangan membuat satu screen untuk dua role dengan tombol yang disembunyikan bergantian | Perbedaan wewenang antar role terlalu besar; lebih aman satu screen satu susunan aksi |
| ST-06 | Jangan membuat frame apa pun untuk aksi bertanda — pada Section 7 | Batasan K-04 |


Akhir UI Blueprint UIB v1.0. Blueprint ini tidak mengubah satu pun Business Rule, Functional Requirement, Role, aturan Tenant, maupun lifecycle pada Master Requirement v9.5.
