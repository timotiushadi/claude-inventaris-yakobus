# 10 — Multi-Tenant, Pengguna & Hak Akses

[← Index](README.md) · Terkait: [00-overview.md](00-overview.md) (ruang lingkup tenant), semua modul lain (matriks kewenangan berlaku lintas modul)

## FR-21 — Pengelolaan Pengguna, Role & Akses

### Prinsip

Hak akses atas sebuah tenant lahir **hanya** dari baris pemberian role yang eksplisit (BR-167). Tidak ada pewarisan dari hierarki tenant, tidak ada role otomatis berlaku di tenant lain.

### Alur Pembuatan Pengguna

| Tahap                          | Keterangan                                                                                |
| ------------------------------ | ----------------------------------------------------------------------------------------- |
| 1. Admin buat akun             | Nama, email, status aktif. Akun baru **belum** punya akses tenant mana pun                |
| 2. Admin beri role per tenant  | 1 baris per pasangan pengguna–tenant–role. Butuh kerja di 3 tenant → 3 baris terpisah     |
| 3. Pengguna masuk              | Sistem tampilkan daftar tenant tempat ia punya role                                       |
| 4. Pengguna pilih tenant aktif | 1 sesi = 1 tenant aktif. Seluruh data & aksi mengikuti tenant tsb                         |
| 5. Pindah tenant               | Aksi **sadar** pengguna. Tidak pernah otomatis; tidak ada tampilan gabungan lintas tenant |

### Pencabutan

| Tindakan         | Akibat                                                                                            |
| ---------------- | ------------------------------------------------------------------------------------------------- |
| Cabut satu role  | Akses ke tenant tsb hilang. Tenant lain tidak terpengaruh                                         |
| Nonaktifkan akun | Seluruh akses hilang sekaligus. Akun **tidak dihapus** (jejak riwayat tetap terbaca)              |
| Hapus pengguna   | **Tidak tersedia** — pengguna yang pernah bertransaksi/menandatangani wajib tetap terbaca namanya |
| Ganti role _(baru 16 Sep 2026)_ | Tindakan tersendiri, bukan cabut lalu beri. Baris pengguna–tenant tetap satu; riwayat mencatat peristiwa "diganti" |

Pemberian role kepada pengguna yang **sudah** punya role di tenant yang sama ditolak dengan pesan **"Pengguna sudah punya role di tenant ini"**. Untuk mengubahnya, pakai tindakan Ganti role. Satu pengguna tetap memegang satu role per tenant ([ADR-0002](../adr/0002-one-role-per-tenant.md)). _(baru 16 Sep 2026)_

### Identitas Akun Sendiri _(baru 16 Sep 2026)_

- Pengguna **boleh** mengubah nama dan email akunnya sendiri dari layar Profil, **tanpa** konfirmasi kata sandi.
- Setiap perubahan nama atau email **dicatat riwayatnya**: nilai lama, nilai baru, pelaku, dan waktu. Riwayat ini hanya-tambah dan tampil di layar Detail Pengguna. Perubahan yang dilakukan Admin atas akun orang lain dicatat dengan cara yang sama.
- Email tetap unik di seluruh sistem, karena akun tidak bertenant.
- **Risiko yang diterima pemilik proyek:** sesi yang tertinggal terbuka memungkinkan orang lain mengganti email lalu mengambil alih akun lewat Lupa Kata Sandi. Riwayat perubahan adalah jejak untuk menelusurinya, bukan pencegahnya.

### Jangkauan Admin pada Layar Pengguna & Akses _(baru 16 Sep 2026)_

Layar Pengguna & Akses mendapat pengecualian tertulis dari batasan "satu sesi, satu tenant aktif" (BR-167). Pengecualian ini **hanya** berlaku di layar tersebut, dan tidak melahirkan hak akses baru di luar baris role eksplisit.

| Tindakan Admin | Ketentuan |
| --- | --- |
| Melihat daftar pengguna | Seluruh akun terlihat (nama, email, status aktif), karena akun tidak bertenant |
| Melihat baris role pengguna | Hanya baris di tenant tempat Admin itu **sendiri memegang role Admin** |
| Memberi, mencabut, atau mengganti role | Boleh untuk tenant mana pun tempat Admin itu **sendiri memegang role Admin**, tanpa perlu memindah tenant aktif. Tenant tanpa baris role Admin miliknya tidak dapat disentuh |
| Menonaktifkan atau mengaktifkan kembali akun | Hanya bila Admin itu memegang role Admin di **seluruh** tenant tempat pengguna tersebut punya role, karena penonaktifan menghapus akses di semua tenant sekaligus |

Wewenang diperiksa terhadap tenant **sasaran**, bukan tenant aktif. Admin Stasi atau Kapel tidak dapat memberi dirinya sendiri akses ke tenant lain, karena tenant sasaran menuntut baris role Admin yang sudah ada.

### Batasan

- Role tersedia: 7 role (lihat matriks di bawah). Penambahan role baru **di luar lingkup**.
- Vendor tidak punya akun/role — akses via token per **sesi kerja** _(diubah 24 Okt 2026 oleh keputusan pemilik; semula "token per PO", menutup C39: satu PO bisa punya beberapa sesi kerja berurutan, BR-47)_ (lihat [07-mitra-po-pemeliharaan.md](07-mitra-po-pemeliharaan.md)). _(Diatur lengkap oleh [ADR-0013](../adr/0013-akses-vendor.md), 6 Nov 2026, checkpoint 6.7-dok: Vendor bukan subjek Gate/Policy dan tidak punya baris `users`; sumber konteks tenant Portal Vendor adalah tenant milik sesi kerja; token tampil sekali dan berlaku selama sesinya terbuka.)_
- _(Catatan 6 Nov 2026, checkpoint 6.7-dok, DA-13-4, [ADR-0013](../adr/0013-akses-vendor.md) butir 6 dan 7; **catatan teks di luar tabel matriks, tabel TIDAK diubah**)_ Baris matriks "Buka sesi kerja vendor" (`vendor.work-session.open`) tetap satu-satunya kapabilitas sesi kerja; **Tutup Sesi** dan **Terbitkan Ulang Tautan** memakai kapabilitas yang sama DAN `maintenance.view` (pola G-225; SCR-G09 adalah tab Detail PO). Tanpa kapabilitas baru: seed tetap 58 permission / 183 `role_permissions`.
- Kelola pengguna & role: wewenang **Admin**. Master Mitra: pembatasan tambahan BR-152 (Admin tenant SY saja).
- Tabel data induk bersama (tanpa `tenant_id`) **hanya ditulis Admin**, dengan pembatasan tambahan per tabel bila ada (contoh: Master Mitra). Setiap penulisan mencatat pelaku, tenant asal, dan waktu, dan ketiganya tampil di riwayat tabel tersebut (BR-179 s/d BR-181). _(baru 16 Sep 2026)_

## Matriks Kewenangan (Berlaku dalam Lingkup Satu Tenant Aktif)

> Seluruh baris di bawah ini berlaku **dalam lingkup satu tenant aktif** — tidak ada kewenangan yang menembus batas tenant secara otomatis (BR-167).
>
> Satu pengecualian tertulis: baris "Kelola user & role" diperiksa terhadap tenant sasaran, dengan syarat di bagian Jangkauan Admin di atas. _(baru 16 Sep 2026)_

| Aksi                                           | Admin | Inventaris | Sarpras | Bendahara | Sekretariat | Romo | Auditor |
| ---------------------------------------------- | :---: | :--------: | :-----: | :-------: | :---------: | :--: | :-----: |
| Input & edit aset                              |   ✓   |     ✓      |    ✓    |     –     |      –      |  –   |    –    |
| Tambah & ganti nama master Jenis Barang        |   ✓   |     ✓      |    –    |     –     |      –      |  –   |    –    |
| Input massal / draft aset                      |   ✓   |     ✓      |    ✓    |     –     |      –      |  –   |    –    |
| Impor Excel                                    |   ✓   |     –      |    –    |     –     |      –      |  –   |    –    |
| Kelola master Mitra _(khusus Admin tenant SY)_ |   ✓   |     –      |    –    |     –     |      –      |  –   |    –    |
| Kelola master Donatur                          |   ✓   |     –      |    –    |     –     |      –      |  –   |    –    |
| Terapkan ulang klasifikasi finansial (BR-172)  |   ✓   |     –      |    –    |     –     |      –      |  –   |    –    |
| Jalankan penyusutan tahunan secara manual _(baru 16 Sep 2026)_ |   ✓   |     –      |    –    |     ✓     |      –      |  –   |    –    |
| Kelola karakteristik ruangan                   |   ✓   |     ✓      |    ✓    |     –     |      –      |  –   |    –    |
| Kelola Item Anak (Tipe A & B)                  |   ✓   |     ✓      |    ✓    |     –     |      –      |  –   |    –    |
| Pemindahan aset (permanen & massal)            |   ✓   |     ✓      |    ✓    |     –     |      –      |  –   |    –    |
| Catat peminjaman & pengembalian                |   ✓   |     ✓      |    ✓    |     –     |      –      |  –   |    –    |
| Hibah antar tenant                             |   ✓   |     ✓      |    –    |     –     |      –      |  –   |    –    |
| TTD BA Hibah Antar Tenant                      |   –   |     ✓      |    ✓    |     –     |      –      |  ✓   |    –    |
| Upload BA Hibah Antar Tenant final _(baru 16 Sep 2026)_ |   ✓   |     ✓      |    –    |     –     |      –      |  –   |    –    |
| Catat pemeliharaan tanpa vendor                |   ✓   |     ✓      |    ✓    |     –     |      –      |  –   |    –    |
| Buat PO (rutin & insidental)                   |   ✓   |     ✓      |    ✓    |     –     |      –      |  –   |    –    |
| Batalkan PO dengan alasan _(baru 28 Okt 2026, 6.5a, G-200)_ |   ✓   |     ✓      |    ✓    |     –     |      –      |  –   |    –    |
| TTD PO (fisik)                                 |   –   |     –      |    ✓    |     –     |      –      |  ✓   |    –    |
| Upload PO ber-TTD                              |   ✓   |     ✓      |    –    |     –     |      –      |  –   |    –    |
| Catat pembayaran PO & unggah invoice vendor _(baru 16 Sep 2026)_ |   ✓   |     ✓      |    –    |     ✓     |      –      |  –   |    –    |
| Buka sesi kerja vendor                         |   –   |     ✓      |    –    |     –     |      –      |  –   |    –    |
| Setujui usulan status vendor                   |   –   |     ✓      |    –    |     –     |      –      |  –   |    –    |
| Terbitkan Draft Konfirmasi dari hasil crosscheck _(baru 16 Sep 2026)_ |   ✓   |     ✓      |    –    |     –     |      –      |  –   |    –    |
| Upload Draft Konfirmasi Pemeliharaan final _(baru 16 Sep 2026)_ |   ✓   |     ✓      |    –    |     –     |      –      |  –   |    –    |
| Kelola Daftar Tindak Lanjut                    |   –   |     ✓      |    –    |     –     |      –      |  –   |    –    |
| Buka Periode Stock Opname                      |   ✓   |     ✓      |    –    |     –     |      –      |  –   |    –    |
| Jalankan sesi audit                            |   ✓   |     ✓      |    –    |     –     |      –      |  –   |    ✓    |
| Ubah status aset **saat** audit                |   ✓   |     ✓      |    –    |     –     |      –      |  –   |    ✓    |
| Ubah status aset **di luar** audit             |   ✓   |     ✓      |    ✓    |     –     |      –      |  –   |    –    |
| Tindak & tutup Temuan Audit                    |   –   |     ✓      |    –    |     –     |      –      |  –   |    –    |
| Tutup Periode Stock Opname                     |   ✓   |     ✓      |    –    |     –     |      –      |  –   |    –    |
| TTD BA Rekap Audit                             |   –   |     ✓      |    –    |     –     |      –      |  ✓   |    ✓    |
| Upload BA Rekap Audit final _(baru 16 Sep 2026)_ |   ✓   |     ✓      |    –    |     –     |      –      |  –   |    –    |
| Catat penghapusan (BA draft)                   |   ✓   |     ✓      |    –    |     –     |      –      |  –   |    –    |
| TTD BA Penghapusan                             |   –   |     ✓      |    ✓    |     –     |      –      |  ✓   |    –    |
| Upload BA final _(BA Penghapusan)_             |   ✓   |     ✓      |    –    |     –     |      –      |  –   |    –    |
| Penggantian aset                               |   ✓   |     ✓      |    ✓    |     –     |      –      |  –   |    –    |
| Scan QR (aksi operasional)                     |   ✓   |     ✓      |    ✓    |     –     |      –      |  –   |    ✓    |
| Lihat Dashboard                                |   ✓   |     ✓      |    ✓    |     ✓     |      ✓      |  ✓   |    ✓    |
| Export Laporan                                 |   ✓   |     ✓      |    ✓    |     ✓     |      ✓      |  ✓   |    ✓    |
| Kelola master lain                             |   ✓   |     –      |    –    |     –     |      –      |  –   |    –    |
| Kelola user & role                             |   ✓   |     –      |    –    |     –     |      –      |  –   |    –    |

> **Auditor** (sejak v6.0): dapat ubah status aset **saat** audit, scan QR operasional, TTD BA Rekap Audit. **Tetap tidak boleh**: edit field aset lain, ubah karakteristik ruangan, buka periode, tutup temuan.

> **Batal PO (diputuskan pemilik 24 Okt 2026, menutup C38; DITERAPKAN di seed dan matriks di checkpoint 6.5a, 28 Okt 2026).** Membatalkan PO (UI Blueprint SCR-G15) dipegang **Admin, Inventaris, dan Sarpras** lewat kapabilitas baru `po.cancel` (mengikuti pola kode `po.create`, `po.sign-physical`). Baris matriks, baris seed, dan jumlah seed (57 permission / 180 `role_permissions` menjadi 58 / 183) diubah sekaligus di checkpoint PO backend 6.5a bersama `PermissionSeeder`, `RolePermissionSeeder`, dan `PermissionMatrixSeedTest` (ROADMAP §20D, G-200).

## Kapabilitas Lihat per Modul _(baru 16 Sep 2026)_

Matriks di atas hanya memuat **tindakan**. Agar penyusun menu dapat membedakan layar baca-saja dari layar yang disembunyikan, setiap modul punya satu kapabilitas lihat. Nilainya mengikuti tabel akses UI Blueprint (✓ dan L = boleh lihat), kecuali yang diubah keputusan pemilik proyek (lihat Perubahan dari MRD v9.5).

Aturan bacanya:

1. **Layar baca** (daftar, detail, riwayat, ringkasan) dirender bila pengguna memegang kapabilitas lihat modulnya.
2. **Layar tindakan** (form, unggah, konfirmasi) dirender bila pengguna memegang kapabilitas tindakan yang dilayaninya.
3. **Tombol di dalam layar** disaring per kapabilitas tindakan. Pengguna yang hanya memegang kapabilitas lihat melihat layar tanpa tombol ubah.
4. Tidak memegang keduanya: layar dan menunya tidak dirender, akses URL langsung berakhir di halaman 403.

| Kapabilitas lihat | Layar yang dibukanya | Admin | Inventaris | Sarpras | Bendahara | Sekretariat | Romo | Auditor |
| --- | --- | :-: | :-: | :-: | :-: | :-: | :-: | :-: |
| `asset.view` | Daftar Aset, Detail Aset, Item Anak Tipe A & B, Riwayat Status Aset | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| `location.view` | Lokasi Utama, Ruangan, Detail Ruangan, Riwayat Perubahan Ruangan, QR Ruangan, Halaman QR Ruangan | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| `movement.view` | Riwayat Pemindahan, Daftar Peminjaman Aktif, Buku Perpindahan Antar Tenant _(SCR-F11, baru 9 Okt 2026)_ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| `maintenance.view` | Jadwal Pemeliharaan Aset, Rekomendasi Rutin, Daftar PO, Detail PO, Cetak PO, Draft Konfirmasi Pemeliharaan | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | – |
| `po.payment.view` | Pembayaran & Invoice PO | ✓ | ✓ | ✓ | ✓ | ✓ | – | – |
| `vendor.crosscheck.view` | Hasil Crosscheck Sesi Vendor | ✓ | ✓ | ✓ | – | – | – | – |
| `audit.view` | Daftar Periode Stock Opname, Detail & Progres Periode, Daftar Temuan Audit, BA Rekap Audit | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| `audit.finding.view` | Detail Temuan Audit | ✓ | ✓ | – | – | – | – | ✓ |
| `disposal.view` | Daftar Proses Penghapusan | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | – |
| `depreciation.view` | Ringkasan Penyusutan, Riwayat Penyusutan Aset | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | – |
| `master.category.view` | Master Kategori (pohon) | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| `master.status.view` | Master Status Aset | ✓ | ✓ | ✓ | – | – | – | ✓ |
| `master.reference.view` | Master Mitra, Master Donatur, Referensi Kelompok Pajak | ✓ | ✓ | ✓ | ✓ | – | – | – |
| `master.borrower.view` | Master Peminjam | ✓ | ✓ | ✓ | – | – | – | – |
| `task.view` | Tugas Saya | ✓ | ✓ | ✓ | – | – | – | ✓ |

Catatan:

- Layar yang hanya melayani tindakan satu role (Kelola Sesi Kerja Vendor, Usulan Status Vendor, Daftar Tindak Lanjut) tidak punya kapabilitas lihat; ketiganya dirender bagi pemegang kapabilitas tindakannya.
- Kapabilitas lihat tidak mengubah penyaringan data: Master Donatur tetap tersaring per tenant (BR-151), Master Mitra tetap hanya dikelola Admin tenant SY (BR-152).
- Tugas Saya disembunyikan bagi Bendahara, Sekretariat, dan Romo; slot menu bawah ponsel ketiganya menjadi pintu ke Pusat Notifikasi.
- Dashboard (`dashboard.view`) dan Pusat Laporan (`report.export`) sudah punya baris di matriks tindakan dan berlaku bagi ketujuh role.
- _(Catatan amandemen 26 Okt 2026, checkpoint 6.3b, ROADMAP G-249; tabel di atas TIDAK diubah.)_ Tab **Riwayat Pemeliharaan** di Detail Aset dan foto catatannya terlihat pemegang `asset.view` (keputusan pemilik K9, 6.3a), bukan `maintenance.view`; biaya dan nama pencatat catatan itu ikut untuk semua pemegang `asset.view` (keputusan pemilik a = B, bunyi G-211; C23 tetap OPEN sebagai default G-211). Tab Jadwal Pemeliharaan tetap `maintenance.view`; mencatat pemeliharaan butuh `maintenance.record-without-vendor` DAN `maintenance.view`.

## Akses Vendor (Bukan Role Sistem)

| Vendor DAPAT                            | Vendor TIDAK DAPAT                     |
| --------------------------------------- | -------------------------------------- |
| Membuka PO terkait sesi kerjanya        | Membuka sesi kerja sendiri             |
| Scan QR aset yang terdaftar di PO       | Mengakses aset di luar PO terkait      |
| Mengisi data pemeliharaan & waktu       | Mengubah status aset secara langsung   |
| Mengunggah foto sebelum & sesudah       | Melihat data aset/tenant lain          |
| Mengusulkan perubahan status aset induk | Mengusulkan perubahan status Item Anak |

_(Catatan 6 Nov 2026, checkpoint 6.7-dok: mekanisme akses, daftar data yang dilihat vendor (termasuk Ruangan aset, tanpa nama atau kode tenant, nilai, maupun pelaku internal), dan jejak pelaku vendor (`work_session_id`, bukan `users`) diatur [ADR-0013](../adr/0013-akses-vendor.md). Isi tabel di atas tidak berubah.)_

## Business Rules — Multi-Tenant (§3.12)

- **BR-59** _(direvisi v9.3)_ — Pengguna Paroki (SY) **dapat diberi** role di tenant Stasi/Kapel untuk melihat & beraksi (input, edit, pemindahan, pemeliharaan, audit, approve BA). Hak ini **tidak otomatis** — wajib baris eksplisit `user_tenant_roles` (BR-167). Rumusan lama yang terbaca seolah hak melekat pada tenant induk **tidak berlaku**.
- **BR-60** — Stasi/Kapel **tidak** dapat melihat data tenant lain maupun tenant di atasnya.
- **BR-61** — Format penomoran & struktur kategori seragam lintas tenant; pembeda hanya kode tenant.
- **BR-62** — Divisi Pengelola: Paroki & Stasi set lengkap sama; Kapel hanya 2 divisi (Liturgi, Admin).
- **BR-151** _(baru v9.1)_ — Visibilitas Master Donatur ikut pola BR-59/60: SY lihat semua donatur lintas tenant; Stasi/Kapel hanya donatur yang tercatat pernah menyumbang ke tenant mereka sendiri.
- **BR-167** _(baru v9.3; pengecualian layar Pengguna & Akses diubah 16 Sep 2026)_ — Hak akses tenant lahir **hanya** dari baris eksplisit `user_tenant_roles`. **Tidak ada** pewarisan dari hierarki tenant — berlaku seragam untuk seluruh role tanpa kecuali. Satu sesi = satu tenant aktif; seluruh query di-scope ke tenant aktif; pindah tenant = aksi sadar. Konsekuensi: **tidak tersedia** dashboard/laporan agregat lintas tenant dalam satu tampilan — "laporan gabungan" berarti JOIN tabel tenant dengan Central, **bukan** agregasi antar tenant.
- **BR-152** _(baru v9.1)_ — Kelola Master Mitra terbatas pada **Admin tenant Paroki (SY)**. Admin Stasi/Kapel tidak dapat tambah/ubah/nonaktifkan Mitra; permintaan Mitra baru diajukan ke Admin Paroki.
- **BR-179–181** — Aturan data induk bersama (penulisan lintas tenant) — lihat `docs/architecture/overview.md` dan [docs/adr/0001-single-database-tenant-isolation.md](../adr/0001-single-database-tenant-isolation.md) (mekanisme gerbang tulis lama, superseded, diarsipkan di [docs/adr/0005-central-db-write-gateway.md](../adr/0005-central-db-write-gateway.md)).
- **BR-175** — Buku Perpindahan Antar Tenant BUKAN data induk bersama: ia tabel transaksi dua sisi yang hanya terlihat oleh tenant asal dan tujuannya dan ditulis satu pintu penulis (pembatasan "hanya Admin" tidak berlaku) — [docs/adr/0012-hibah-antar-tenant-dan-buku-dua-sisi.md](../adr/0012-hibah-antar-tenant-dan-buku-dua-sisi.md) butir 5 dan 6. _(Diselaraskan 13 Oktober 2026 (keputusan pemilik 12 Oktober 2026, ADR-0012).)_

## Perubahan dari MRD v9.5

Dicatat 16 September 2026 (baris 8 ditambahkan 24 September 2026, Fase 3; baris 9 ditambahkan 9 Oktober 2026, Fase 5). Keputusan diambil pemilik proyek sebelum sesi 8 audit UI Blueprint, dan tercatat lengkap di `docs/design/AUDIT_UIB.md` §8. Baris yang berubah diberi tanda _(baru/diubah 16 Sep 2026)_ di tempatnya.

| No | Bagian | Bunyi MRD v9.5 yang digantikan atau dilengkapi | Bunyi sekarang | Dasar keputusan |
| --- | --- | --- | --- | --- |
| 1 | Kapabilitas Lihat per Modul | Section 8 hanya memuat baris tindakan; tidak ada sumber untuk nilai "boleh lihat" dan "tidak dirender" | Lima belas kapabilitas lihat per modul, nilainya mengikuti tabel akses UI Blueprint | G-9 (kapabilitas lihat per modul sebagai sumber nilai baca-saja dan tersembunyi), menjawab temuan U-89 |
| 2 | Matriks: lima baris unggah dan pembayaran | Section 8 tidak punya baris untuk unggah BA Hibah final, unggah Draft Konfirmasi final, catat pembayaran PO, terbitkan Draft Konfirmasi dari crosscheck, dan unggah BA Rekap Audit final | Unggah dan penerbitan: Admin dan Inventaris. Pembayaran PO: Admin, Inventaris, dan Bendahara | H-39 (pemegang wewenang lima tindakan), menjawab temuan U-85 |
| 3 | Matriks: jalankan penyusutan manual | Section 8 tidak punya baris untuk menjalankan penyusutan tahunan | Admin dan Bendahara. Penyusutan tetap pekerjaan terjadwal; tombol ini cadangan | H-51 (wewenang tombol Jalankan manual) dan D-9 (penyusutan menjadi pekerjaan terjadwal), menjawab temuan U-61 |
| 4 | Identitas Akun Sendiri | FR-21 tidak menyatakan apakah pengguna boleh mengubah nama dan emailnya sendiri | Boleh, tanpa konfirmasi kata sandi, dengan riwayat perubahan. Risiko pengambilalihan akun lewat sesi terbuka diterima | H-16 (ubah identitas sendiri), menjawab temuan U-18 |
| 5 | Ganti role dan galat role ganda | FR-21 tahap 2: "1 baris per pasangan pengguna–tenant–role", tanpa tindakan mengganti role | Pemberian kedua di tenant yang sama ditolak dengan "Pengguna sudah punya role di tenant ini"; Ganti role jadi tindakan tersendiri | H-45 (galat dan ganti role), menjawab temuan U-74 |
| 6 | Jangkauan Admin pada Layar Pengguna & Akses | BR-167: "Satu sesi pengguna memiliki SATU tenant aktif; seluruh query di-scope ke tenant aktif tersebut". Catatan Section 8: tidak ada kewenangan yang menembus batas tenant secara otomatis | Layar Pengguna & Akses dikecualikan: Admin melihat seluruh akun; mengelola role di tenant mana pun tempat ia sendiri memegang role Admin, diperiksa terhadap tenant sasaran; menonaktifkan akun hanya bila ia Admin di seluruh tenant pengguna itu. Prinsip "hak lahir hanya dari baris eksplisit" tidak berubah | H-46 (Admin melihat seluruh pengguna dan memberi role di tenant lain), dengan pembatasan yang dipilih pemilik proyek 16 September 2026; menjawab temuan U-75. Klarifikasi di ADR-0003 |
| 7 | Penulis tabel bersama | BR-179: kewenangan menulis tabel Central wajib ditetapkan per tabel | Seluruh tabel bersama hanya ditulis Admin, dengan pembatasan per tabel bila ada; pelaku, tenant asal, dan waktu tampil di riwayat | H-46 (penulis tabel bersama), menjawab temuan U-76 |
| 8 | Kata sandi awal akun buatan Admin | PRD-10 dan FR-21 tidak mengatur bagaimana akun yang dibuat Admin mendapat kata sandi pertamanya | _(baru 24 Sep 2026)_ Admin mengisi kata sandi sementara saat membuat akun di layar Form Pengguna. Pengguna wajib menggantinya saat masuk pertama; sebelum diganti, semua layar selain Ubah Kata Sandi dan Keluar dialihkan ke Ubah Kata Sandi. Penanda wajib-ganti dihapus begitu kata sandi berhasil diganti | K-4 (keputusan pemilik proyek 24 September 2026, `docs/ROADMAP.md` §20A); menutup celah yang ditemukan saat perencanaan Fase 3. Konsekuensi teknis: kolom penanda baru di tabel `users` lewat migration baru pada checkpoint 3.8 |
| 9 | Kapabilitas lihat: layar Buku Perpindahan Antar Tenant | Tabel kapabilitas lihat tidak menyebut SCR-F11; UI Blueprint §7 menandainya † (AC-08) menunggu penambahan di PRD-10 | _(baru 9 Okt 2026)_ SCR-F11 dibuka oleh `movement.view` (ketujuh role, baca saja), ditambahkan pada kolom "Layar yang dibukanya". Tanpa kapabilitas baru: matriks seed tetap 57 permission / 180 `role_permissions` | AC-08 (keputusan pemilik proyek 17 September 2026), pemetaan layar ke kapabilitas G-77 di `docs/ROADMAP.md` §20C |
