# 07 — Mitra, Purchase Order & Pemeliharaan

[← Index](README.md) · Terkait: [06-item-anak-penanda-aset.md](06-item-anak-penanda-aset.md) (Jadwal Pemeliharaan reuse pola Tipe A), [02-master-status-aset.md](02-master-status-aset.md) (kondisi PO aktif)

## FR-11 — Master Mitra, Donatur & Peminjam

### Master Mitra (gabungan Vendor & Supplier)

Digabung karena satu badan usaha dapat menjual barang **sekaligus** melayani jasa pemeliharaan — pemisahan akan hasilkan dua record untuk pihak yang sama.

| Field               | Ketentuan                                                     |
| ------------------- | ------------------------------------------------------------- |
| Nama Perusahaan     | Wajib                                                         |
| Peran               | Supplier / Vendor / Keduanya                                  |
| Kategori Pengerjaan | Teks bebas + autocomplete (BR-04). Wajib bila berperan Vendor |
| Nomor Rekening      | Wajib                                                         |
| Kontak PIC & Alamat | Wajib                                                         |
| Telepon             | Opsional, teks bebas maks 30 karakter _(baru 5 Nov 2026, 6.6c, G-294)_ |

_(Catatan perubahan 5 Nov 2026, checkpoint 6.6c, G-294/G-296: kolom Telepon Mitra opsional ditambahkan untuk lembar PO, tercetak "Telp : ..." dan "Telp : —" bila kosong. Dikelola di Master Mitra oleh Admin tenant SY saja (BR-152, tidak berubah); dialog "Tambah Mitra" di wizard aset tidak memuat isian telepon.)_

Hanya Mitra berperan **VENDOR** yang memperoleh sesi kerja & token akses. Supplier saja tidak memiliki akses sistem. **Tidak ada** mekanisme rating/penilaian. Kelola: **Admin tenant SY saja** (BR-152).

_(Klarifikasi 6 Nov 2026, checkpoint 6.7-dok, keputusan pemilik Q9, [ADR-0013](../adr/0013-akses-vendor.md) butir 1; konsisten dengan G-212: ganti peran tidak memengaruhi PO lama. "Hanya Vendor" berlaku saat sesi BARU dibuka: Mitra yang kemudian tidak lagi berperan Vendor atau Keduanya, dinonaktifkan, atau dibuang menolak sesi baru, tetapi sesi yang sedang berjalan TIDAK ditutup oleh perubahan itu.)_

### Master Donatur

| Field         | Ketentuan |
| ------------- | --------- |
| Nama          | Wajib     |
| Nomor Telepon | Opsional  |
| Alamat        | Opsional  |

Boleh dikosongkan pada aset (donasi anonim lazim). Tujuan: keseragaman penamaan donatur berulang. Visibilitas: SY lihat semua, Stasi/Kapel hanya donaturnya sendiri (BR-151).

### Master Peminjam

| Field                | Ketentuan |
| -------------------- | --------- |
| Nama                 | Wajib     |
| Instansi/Paroki Asal | Wajib     |
| Nomor Telepon        | Wajib     |
| Alamat               | Wajib     |

Dipakai pada pemindahan sementara — lihat [05-pemindahan-aset.md](05-pemindahan-aset.md).

## FR-12 — Pemeliharaan: Jalur A (Rutin) & Jalur B (Insidental)

### Jalur A — Rutin

- Sistem munculkan rekomendasi dari **Jadwal Pemeliharaan Aset** — entitas tersendiri, interval di **level aset** (BR-168, DD-47), **bukan** Item Anak Tipe A dan bukan kolom kategori.
- Inventaris/Sie Sarpras pilih aset yang dikerjakan.
- Aset terlewat jadwal → pengingat **di dashboard**, bukan notifikasi. _(diubah 16 Sep 2026)_
- _(Klarifikasi 25 Okt 2026, checkpoint 6.2a, G-215: pengguna mengisi `next_due_at` pertama dan `last_maintained_at` opsional; jadwal memuat interval, basis, jangkar, dan tanggal, **bukan** Jenis Pekerjaan -- Jenis Pekerjaan hanya ada di catatan pemeliharaan. Keputusan pemilik 25 Okt 2026: `next_due_at` harus setelah `last_maintained_at`; jadwal dinonaktifkan saat aset dihibahkan (6.2d); menulis jadwal mensyaratkan `asset.manage` dan `maintenance.view`.)_
- _(Klarifikasi 29 Nov 2026, checkpoint 6.11e, keputusan pemilik Q-G4 = C dan Q-I1..Q-I8, ROADMAP G-349: saat PO Ditutup, pengunggah Draft Konfirmasi boleh mencentang "Perbarui jadwal aset PO ini". Jadwal aktif aset PO maju dari tanggal selesai vendor (WIB); aset tanpa jadwal aktif, "tidak dapat diperbaiki", atau yang pemeliharaan terakhirnya lebih baru dilewati. Tidak ada jadwal baru dan tidak ada catatan pemeliharaan. Wewenangnya wewenang Unggah Konfirmasi, bukan `asset.manage`.)_
- Aset tanpa jadwal terisi **tidak pernah** muncul sebagai rekomendasi. Kategori bertanda "Perlu Jadwal Maintenance" hanya memaksa form input **menawarkan** pengisiannya.
- Aset terpilih → PO ke vendor terdaftar (detail aset, nominal per pcs, nominal total).

### Jalur B — Insidental

- Gereja identifikasi masalah → hubungi vendor → vendor kirim penawaran.
- Inventaris/Sie Sarpras buka PO insidental, isi data vendor & penawaran final.
- Sistem simpan **satu** penawaran final. Nominal per pcs diketik manual.

## FR-13 — Purchase Order

| Status           | Arti                                                     |
| ---------------- | -------------------------------------------------------- |
| Draft            | PO dibuat, belum dicetak/ditandatangani                  |
| Terbit           | Scan PO ber-TTD sudah diunggah, PO sah dikirim ke vendor |
| Dalam Pengerjaan | Vendor sudah memulai pengerjaan pertama _(diperjelas 6 Nov 2026, [ADR-0013](../adr/0013-akses-vendor.md) butir 19: pemicunya vendor menekan **Mulai pada aset pertama**, bukan membuka tautan sesi dan bukan Kirim Hasil Sesi)_ |
| Selesai          | Seluruh aset dalam PO dituntaskan & lolos crosscheck     |
| Ditutup          | Draft Konfirmasi ber-TTD sudah diunggah, PO diarsipkan   |
| Dibatalkan       | PO dibatalkan sebelum/selama pengerjaan                  |

- Pembayaran: sistem lacak status pembayaran + simpan file invoice vendor.
- Status pembayaran PO _(baru 16 Sep 2026)_: **Belum Dibayar · Dibayar Sebagian · Lunas**. Dicatat Admin, Inventaris, atau Bendahara (lihat [10-multi-tenant-user-akses.md](10-multi-tenant-user-akses.md)).
- _(Diperjelas 19 Nov 2026, checkpoint 6.11c, ROADMAP G-346; keputusan pemilik Q-G6, Q-G7, Q-G8 di G-343)_ Pembayaran adalah **baris hanya-tambah** (tanggal bayar, nominal, catatan opsional, satu berkas invoice opsional per baris; **banyak invoice** per PO). **Status pembayaran DIHITUNG** dari jumlah pembayaran dibanding total PO (jumlah `total_price` baris PO), tidak disimpan. **Kelebihan bayar DITOLAK** (jumlah terbayar tidak melebihi total PO; pesan menyebut sisa tagihan). **Koreksi = baris pembatalan** yang menunjuk satu baris pembayaran (alasan wajib); baris tidak pernah diubah atau dihapus, satu pembayaran paling banyak satu pembatalan, dan baris pembatalan tidak dapat dibatalkan _(butir "satu pembatalan per pembayaran" dan "pembatalan tidak dapat dibatalkan" = default arsitek DA-6.11c-1, G-346, menunggu konfirmasi pemilik)_. Pembayaran baru boleh dicatat pada PO **Terbit, Dalam Pengerjaan, Selesai, atau Ditutup** (tidak pada Draft maupun Dibatalkan); pembatalan pembayaran boleh pada semua status kecuali Draft (keputusan pemilik Q-H1). Tanggal bayar tidak boleh melewati hari ini (WIB) _(default arsitek DA-6.11c-3, G-346, menunggu konfirmasi pemilik)_. Pencatatan pembayaran tidak mengubah aset, Riwayat Pemeliharaan, maupun nilai buku (penyusutan: Fase 9).
- Satu PO memuat aset dari **satu tenant saja** (FR-13). _(Diperbarui 28 Agustus 2026)_ Semula ini konsekuensi paksa AD-04 (database terpisah per tenant). Sejak [ADR-0001](../adr/0001-single-database-tenant-isolation.md) menetapkan single database, batasan struktural itu hilang — aturan ini **tetap berlaku** tetapi kini wajib ditegakkan sebagai aturan validasi aplikasi saat Group G diimplementasikan, bukan lagi dijamin struktur database.
- Satu PO tetap **satu vendor** (dikonfirmasi, bukan multi-vendor).
- **PO aktif** _(baru 24 Okt 2026, keputusan pemilik, G-192)_: PO berstatus **Terbit, Dalam Pengerjaan, dan Selesai, sampai Ditutup** dihitung aktif; **Draft tidak**. Aset yang menjadi anggota PO aktif dikenai larangan pindah (BR-137), pinjam, hibah, dan ubah status manual (BR-44). Satu aset paling banyak satu PO aktif (G-195).
- **Klarifikasi 6.5a (backend PO, 28 Okt 2026, G-267 sampai G-274)**: Draft dibuat/diganti isinya lewat `PurchaseOrderWriter` (jenis dan nomor beku sejak Draft disimpan; `PUT` = penggantian penuh dengan `expected_revision`); Draft Insidental wajib punya deskripsi masalah dan SATU berkas penawaran final (keputusan pemilik K-5 a), Draft Rutin tidak. Draft menolak aset berstatus milik proses dan aset yang sudah dalam PO aktif; aset sedang dipinjam atau berhibah Diajukan boleh masuk Draft (DEFAULT, belum dikonfirmasi pemilik). Mitra layak = Vendor atau Keduanya, aktif, belum dibuang (DEFAULT). Status berpindah hanya lewat inti `PurchaseOrderLifecycle` (peta tujuh transisi; pintu Terbit dan Batal di 6.6); masuk status aktif mengklaim SEMUA aset sekaligus atau menolak SELURUH PO (tanpa klaim sebagian). Pembayaran dan berkas bertanda tangan belum ada (G-196, 6.6, 6.11).
- **Klarifikasi 6.6a (pintu Terbit dan Batal, 3 Nov 2026, G-283 sampai G-288)**: Terbit = unggah scan PO ber-TTD (`po.upload-signed` dan `maintenance.view`: Admin, Inventaris); Batal = alasan wajib, maksimal 1000 karakter, dicatat di event status (`po.cancel` dan `maintenance.view`: Admin, Inventaris, Sarpras). Saat Terbit sistem menolak (tanpa klaim sebagian) bila ada aset berstatus milik proses, sedang dipinjam (termasuk keadaan macet), punya hibah antar tenant yang masih berjalan, atau sudah dalam PO aktif lain, atau Mitra tidak lagi layak (peran Vendor/Keduanya, aktif, belum dibuang); pesan menyebut nomor aset penghalang pertama. Berkas ber-TTD TIDAK dapat diganti (keputusan pemilik Q4); koreksi = Batalkan PO lalu buat Draft baru (lubang nomor dibolehkan). Batal Terbit atau Dalam Pengerjaan melepas klaim aset dan menutup Sesi Kerja yang berjalan (G-200; penutup sesi baru terpasang di 6.7). Cetak PO = halaman cetak peramban ("Simpan sebagai PDF" bawaan peramban), tersedia di semua status bagi pemegang `maintenance.view` (6.6b).
- **Klarifikasi 6.6c (header lembar PO, 5 Nov 2026, G-294 sampai G-299)**: Draft PO memuat **Perihal** (wajib, maksimal 150 karakter) dan **Rencana Pengerjaan** (tanggal mulai dan selesai; opsional tetapi berpasangan, selesai tidak sebelum mulai, tanggal lampau boleh, tahun 2000-2099). Keduanya beku sejak Terbit (G-195) dan diperiksa tanpa query di luar transaksi penulis Draft. PO yang dibuat sebelum 6.6c boleh bernilai kosong (lembar menampilkan "—"); Draft lama baru dapat disimpan ulang setelah diberi Perihal, tetapi tetap boleh Terbit tanpa Perihal. Nomor PO TETAP format sistem (BR-38); lembar menampilkan identitas Penerbit (nama tenant, alamat, telepon, logo per tenant) yang hanya diisi lewat seeder identitas, bukan layar.
- Nomor PO: counter tersendiri per tenant, per jenis (Rutin/Insidental), per tahun, **reset tiap tahun awal**. Format: lihat [01-master-data-kategori-lokasi.md](01-master-data-kategori-lokasi.md) FR-04.

## FR-14 — Sesi Kerja & Eksekusi Vendor

- Inventaris buka sesi kerja (catat nomor SPK dari vendor) → sistem terbitkan token akses terbatas.
- _(Klarifikasi 6 Nov 2026, checkpoint 6.7-dok, keputusan pemilik Q3-Q6, [ADR-0013](../adr/0013-akses-vendor.md) butir 4 sampai 11)_ Token melekat pada **sesi kerja**, bukan PO, dan **tampil SEKALI** kepada petugas pembuka sesi (tidak pernah disimpan sebagai teks). Tautan berbentuk `/portal/masuk#TOKEN`: token ada di fragmen sehingga tidak terkirim ke server, log, maupun Referer. Banyak perangkat vendor boleh memakai satu tautan. Bila tautan hilang, petugas menekan **Terbitkan Ulang Tautan** pada sesi yang sama (token lama mati seketika, umur sesi dan SPK tidak berubah). Token berlaku selama sesinya terbuka (tanpa tanggal kedaluwarsa tersendiri dan tanpa pencatatan aktivitas terakhir). Portal Vendor adalah antarmuka **terpisah** dari aplikasi utama dengan cookie sendiri yang berlaku 12 jam sejak terakhir dipakai (cookie kedaluwarsa tidak menutup sesi kerja).
- Vendor buka PO. Tampilan berbentuk keranjang — aset ditambahkan via scan QR. _(Catatan perubahan 12 Nov 2026, checkpoint 6.8c, DA-6.8-1, UI Blueprint SCR-H02/H03: "keranjang" bukan struktur data atau layar terpisah; yang dimaksud adalah **daftar baris Mulai/Selesai** pada layar daftar pekerjaan (aset muncul sebagai sedang dikerjakan atau selesai sesudah dimulai).)_
- Vendor buka "Mulai Pengerjaan", scan QR aset, isi data, tekan mulai. _(Catatan perubahan 12 Nov 2026, 6.8c, Q-6.8-6, Q-6.8-7: **Mulai hanya dilakukan dari layar pengerjaan aset**, yang dicapai lewat pindai atau ketik nomor aset; "data pemeliharaan" yang diisi vendor saat Selesai = catatan pengerjaan opsional dan kotak "Tidak dapat diperbaiki" dengan catatan URGENT wajib; tanpa Jenis Pekerjaan dan tanpa biaya. Pada peramban tanpa pembaca QR (umumnya iPhone) nomor aset diketik.)_
- Sistem catat jam mulai & selesai **per aset**.
- Vendor ambil foto **sebelum** dan **sesudah** (1 foto masing-masing per aset). _(Diamandemen 11 Nov 2026, checkpoint 6.8a, keputusan pemilik Q-6.8-2, ROADMAP G-325: bentrok "1 foto" lawan DA-13-14 ditutup. **Maksimal 10 foto sebelum + 10 foto sesudah** per baris kerja; **Selesai mensyaratkan minimal 1 + 1**; foto **tidak dapat dihapus atau diganti**; server meng-encode ulang semua foto menjadi JPEG tanpa metadata (EXIF/GPS hilang), HEIC ditolak dengan pesan jelas.)_
- Aset tak dapat diperbaiki tetap diselesaikan, disertai catatan **URGENT**.
- Vendor kirim data → sistem crosscheck → riwayat tersimpan. _(Diamandemen 6 Nov 2026, checkpoint 6.7-dok, keputusan pemilik Q2, [ADR-0013](../adr/0013-akses-vendor.md) butir 6: tombol **Kirim Hasil Sesi** (SCR-H06) **menutup sesi** dengan penyebab `dikirim`; hasil kiriman beku dan sesi tidak dapat dibuka ulang. Sisa pekerjaan (BR-47) = **sesi baru** yang dibuka petugas, bukan melanjutkan sesi yang sudah dikirim. Ini melengkapi daftar penyebab penutupan di BR-153: petugas, otomatis, PO dibatalkan, dikirim.)_
- Jumlah aset sesuai PO → terbit Draft Konfirmasi yang dapat dicetak. Penerbitannya tindakan Admin atau Inventaris; unggah Draft Konfirmasi ber-TTD juga Admin atau Inventaris. _(baru 16 Sep 2026)_ _(Klarifikasi 18 Nov 2026, checkpoint 6.11a, keputusan pemilik Q-G1..Q-G3 dan default arsitek, ROADMAP G-343; BUKAN perubahan aturan, hanya menutup celah yang dokumen tidak jawab: **(1) pemicu Selesai:** PO menjadi Selesai otomatis oleh sistem sesudah vendor menekan Kirim Hasil Sesi dan crosscheck lolos (semua baris PO selesai dan setiap aset berfoto sebelum dan sesudah; aset "tidak dapat diperbaiki" tetap dihitung selesai), ditambah tombol cadangan "Nyatakan Selesai" bagi Admin atau Inventaris; keduanya ditolak bila masih ada sesi kerja vendor terbuka. **(2) Terbitkan Draft Konfirmasi** tercatat (waktu dan pelaku) dan nama petugas M&E diketik wajib (maksimal 100 karakter); hanya PO Selesai, hanya sekali. **(3) Ditutup** = unggah scan Draft Konfirmasi ber-TTD oleh Admin atau Inventaris; aset dilepas dari PO aktif, usulan status vendor yang masih menunggu ditolak otomatis (catatan sistem), tindak lanjut lama tidak ditutup. **(4) Scan Draft Konfirmasi ber-TTD tidak dapat diganti** (sama dengan PO ber-TTD).)_ _(Klarifikasi 29 Nov 2026, 6.11e, FR-14 butir (3) di atas: unggah itu dapat sekaligus memperbarui Jadwal Pemeliharaan aset PO bila kotaknya dicentang, tidak dicentang bawaan; bila jadwal berubah sejak dialog dibuka, PO TIDAK ditutup. Rinci di FR-12 Jalur A dan ROADMAP G-349.)_
- ~~Sesi kerja tanpa aktivitas **60 hari** berturut-turut ditutup otomatis dan tokennya dinonaktifkan.~~ _(digantikan 24 Okt 2026, G-199)_ Sesi kerja ditutup otomatis **60 hari setelah hari pertama pengerjaan** (jam mulai pertama yang tercatat di sesi itu) dan tokennya dinonaktifkan; aktivitas **tidak** memulai ulang hitungan. Sesi yang sudah dibuka tetapi belum ada pengerjaan: batas aman 60 hari sejak sesi dibuka. Layar pengelolaan sesi menampilkan umur sesi (dihitung dari hari pertama pengerjaan) dan peringatan menjelang batas pada **H-7**; Portal Vendor membedakan pesan "ditutup petugas" dari "ditutup otomatis". _(diubah 16 Sep 2026; aturan 60 hari diubah 24 Okt 2026 oleh keputusan pemilik, G-199)_

### Kewenangan Vendor

| Vendor DAPAT                            | Vendor TIDAK DAPAT                     |
| --------------------------------------- | -------------------------------------- |
| Membuka PO terkait sesi kerjanya        | Membuka sesi kerja sendiri             |
| Scan QR aset yang terdaftar di PO       | Mengakses aset di luar PO terkait      |
| Mengisi data pemeliharaan & waktu       | Mengubah status aset secara langsung   |
| Mengunggah foto sebelum & sesudah       | Melihat data aset/tenant lain          |
| Mengusulkan perubahan status aset induk | Mengusulkan perubahan status Item Anak |

## FR-15 — Usulan Status Vendor & Daftar Tindak Lanjut

- Vendor usulkan perubahan status **hanya** untuk aset induk yang sedang dikerjakan pada sesi tsb.
- **Hanya Inventaris** dapat menyetujui. Data aset berubah setelah persetujuan.
- Aset dari usulan disetujui → masuk Daftar Tindak Lanjut, ditutup via penghapusan/pemindahan/penggantian.
- Usulan ditolak **juga menerbitkan baris** Daftar Tindak Lanjut, dan baris itu tetap di daftar sampai ada tindakan nyata. Daftar membedakan baris asal usulan disetujui dari baris asal usulan ditolak. _(diubah 16 Sep 2026)_
- Usulan yang menunggu persetujuan **tidak** menerbitkan notifikasi; cukup tampil di dashboard. _(baru 16 Sep 2026)_

## Business Rules — Mitra, PO & Pemeliharaan (§3.9)

- **BR-36** — **Seluruh** nominal PO memerlukan persetujuan, tanpa batas minimum. Approval fisik: dicetak, TTD Sie Sarpras & Romo, di-scan, diunggah.
- **BR-37** — PO sah dikirim ke vendor **setelah** scan PO ber-TTD diunggah (status Terbit).
- **BR-38** — Nomor PO **reset tiap awal tahun**, dibedakan Rutin(R) dan Insidental(I).
- **BR-39/40** — Vendor **tidak** punya akun login. Akses hanya via token sesi kerja. Sesi kerja **hanya dapat dibuka Inventaris**.
- **BR-41** — Satu SPK = satu sesi kerja. Dipakai beberapa hari berturut scope sama → tetap **satu** sesi kerja panjang. _(diamandemen 24 Okt 2026, **DEFAULT arsitek, belum dikonfirmasi pemilik**, G-213)_ Karena sesi ditutup otomatis 60 hari setelah hari pertama pengerjaan (BR-153), pekerjaan yang lebih panjang dilanjutkan di sesi berikutnya yang boleh memakai **nomor SPK yang sama** (token baru, sesi baru, baris pekerjaan yang belum selesai dilanjutkan, G-202; BR-47): bunyi baru "satu SPK = satu sesi kerja **pada satu waktu**". Apakah SPK baru diwajibkan untuk sesi lanjutan belum diputuskan. _(**DIKONFIRMASI keputusan pemilik 6 Nov 2026, checkpoint 6.7-dok, Q8 = A, [ADR-0013](../adr/0013-akses-vendor.md) butir 6; menutup label "default arsitek" G-213 dan pertanyaan terbuka SPK baru:** sesi lanjutan boleh memakai nomor SPK yang sama; SPK baru tidak diwajibkan. Bunyi "satu SPK = satu sesi kerja pada satu waktu" berlaku; dijaga database lewat satu sesi terbuka per PO.)_
- **BR-153** _(baru v9.1; batas waktu diubah 16 Sep 2026; aturan diubah 24 Okt 2026 oleh keputusan pemilik, G-199)_ — Sesi kerja ditutup manual Inventaris. Jaring pengaman: ~~tidak ada aktivitas **60 hari** berturut~~ _(digantikan)_ → otomatis ditutup sistem **60 hari setelah hari pertama pengerjaan**, token dinonaktifkan; hitungan tidak mulai ulang oleh aktivitas. Sesi yang belum ada pengerjaan: batas aman 60 hari sejak sesi dibuka. "Sesi" di sini = sesi kerja vendor (`work_sessions`), bukan sesi login pengguna internal. _(Diatur lengkap oleh [ADR-0013](../adr/0013-akses-vendor.md), 6 Nov 2026, checkpoint 6.7-dok; **menggantikan DD-38 dan mekanisme idle BR-153 MRD v9.5**: tanpa kolom `last_activity_at` (Q7) dan tanpa `token_expires_at` (Q6); batas 60 hari dihitung saat dibaca tanpa penjadwal, berbasis tanggal kalender WIB mulai pukul 00:00 WIB; penyebab penutupan: petugas, otomatis, PO dibatalkan, dikirim.)_
- **BR-42** — SPK diterbitkan **VENDOR**, sistem hanya catat nomornya.
- **BR-43** — Vendor hanya dapat **MENGUSULKAN** perubahan status aset, hanya aset sedang dikerjakan pada sesi tsb. Berubah setelah disetujui Inventaris.
  _(Catatan tafsir 17 November 2026, checkpoint 6.9b-2, ROADMAP G-336; bukan perubahan aturan.)_ "Sedang dikerjakan pada sesi tsb" dibaca: baris kerja aset itu **sedang berjalan** (di sesi mana pun) atau **selesai di sesi ini**; aset yang selesai di sesi lain tidak dapat diusulkan dari sesi ini. **Satu usulan menunggu per aset** dan paling banyak **5 usulan per baris kerja** (apa pun keputusannya). "Catatan wajib" pada keputusan petugas berarti **catatan keputusan** (Setujui maupun Tolak, termasuk penolakan otomatis yang memakai alasan pembatalan PO), bukan catatan vendor (opsional).
- **BR-44** — Aset yang tidak sedang dalam pemeliharaan dapat diubah statusnya **langsung** oleh petugas Paroki. _(ditegaskan 24 Okt 2026 oleh keputusan pemilik, G-193)_ Selama aset berada dalam **PO aktif** (definisi di FR-13), ubah status **manual** dilarang; edit data aset tetap boleh. Perubahan status lewat persetujuan usulan vendor (FR-15) dikecualikan dari larangan ini.
- **BR-45** _(diubah 16 Sep 2026)_ — Usulan vendor ditolak **menerbitkan baris** Daftar Tindak Lanjut dan tetap di sana sampai ada tindakan nyata.

  _(Catatan tafsir 17 November 2026, checkpoint 6.10a, ROADMAP G-340; bukan perubahan aturan.)_ "Tindakan nyata" dibaca: **Tutup dengan catatan wajib** oleh petugas Inventaris (G-206); Pemindahan aset TIDAK menutup baris otomatis; baris dari penolakan otomatis (Batal PO) ikut masuk daftar; tidak ada buka ulang (default arsitek DA-6.10-4 yang disetujui pemilik, ROADMAP G-340; bukan isi dokumen sumber); hanya Inventaris (`maintenance.followup.manage` DAN `maintenance.view`) yang melihat dan menutup. PRD-11 (dashboard) tidak berubah (G-209).
- **BR-46** — Crosscheck: aset yang discan terdaftar di PO, seluruh aset PO ditangani, tiap aset punya data+foto sebelum/sesudah. **Tidak** validasi nominal.
- **BR-47** — Vendor selesai sebagian → PO **tetap terbuka**, lanjut sesi kerja berikutnya. _(Diperjelas 6 Nov 2026, checkpoint 6.7-dok, Q2 dan Q8, [ADR-0013](../adr/0013-akses-vendor.md): "sesi kerja berikutnya" = sesi BARU yang dibuka petugas pada PO yang sama (Terbit atau Dalam Pengerjaan), boleh dengan nomor SPK yang sama; sesi yang sudah ditutup, termasuk karena Kirim Hasil Sesi, tidak dapat dibuka ulang.)_
- **BR-48** — Draft Konfirmasi Penyelesaian: **3 penandatangan** — Vendor, petugas M&E yang mengerjakan (cukup tertulis nama), Sie Sarpras.
- **BR-49** — Foto pemeliharaan (sebelum/sesudah) = lampiran riwayat, **tidak** mengganti foto utama aset.
- **BR-50** — Jam mulai/selesai dicatat **per aset**, bukan per sesi kerja.
- **BR-51** — Pemeliharaan mandiri petugas Paroki: dicatat langsung, tanpa PO. _(Klarifikasi 26 Okt 2026, checkpoint 6.3a, G-241 sampai G-246: "dicatat langsung" = `MaintenanceRecorder` menulis `asset_maintenances` (tanggal pemeliharaan `maintenance_date`, Jenis Pekerjaan wajib, biaya dan catatan kondisi opsional, foto sebelum dan sesudah opsional di disk privat) tanpa persetujuan berjenjang; wewenang mencatat = `maintenance.record-without-vendor` dan `maintenance.view`; riwayat terlihat pemegang `asset.view` (keputusan pemilik K9), dan biaya serta nama pencatat JUGA terlihat semua pemegang `asset.view` (keputusan pemilik a = B, bunyi G-211; **koreksi 27 Okt 2026: kompromi 6.3a "hanya `maintenance.view`" DIBATALKAN oleh G-249**; C23 tetap OPEN sebagai default G-211). Mencatat tidak mengubah status aset, nilai buku, maupun foto utama (BR-54, BR-49) dan boleh, bila dicentang, memajukan Jadwal Pemeliharaan aset. Pemeliharaan mandiri pada aset dalam PO aktif tidak ditolak di 6.3a (default arsitek); **diputuskan ulang di 6.5a, 28 Okt 2026 (keputusan pemilik K-2 A, G-267, G-271): pencatatan pemeliharaan internal DITOLAK selama aset berada dalam PO aktif** (`in_active_purchase_order`, 422), dibaca dari penanda pada baris aset yang sudah dikunci; edit data aset, Jadwal, dan Item Anak tetap boleh. Kolom jalur vendor (jam mulai/selesai per aset, BR-50) belum ada.)_
- **BR-52** — PO hanya memuat **aset**, tidak memuat Karakteristik Ruangan. Perbaikan Item Anak Tipe B dicantumkan via aset induk (BR-70).
- **BR-168** _(baru v9.3)_ — Jadwal Pemeliharaan Aset = konsep **terpisah** dari Item Anak Tipe A. Interval disimpan di tingkat **aset**, bukan master kategori. Sumber rekomendasi PO Jalur A, pengingat dashboard, laporan jadwal bulanan. Item Anak Tipe A tetap tangani kewajiban/dokumen (STNK, KIR, oli) via mekanismenya sendiri — keduanya **tidak saling menggantikan**.
- **BR-169** _(baru v9.4)_ — Interval Jadwal Pemeliharaan Aset **memakai ulang pola** Item Anak Tipe A (BR-35): dua basis (Tenggat/Tanggal) + tipe interval yang sama. Menghindari dua mesin penanggalan berbeda. Yang dipakai ulang adalah **polanya**, bukan entitasnya — jadwal tetap melekat aset (DD-47), Item Anak Tipe A tetap catatan tersendiri.

## Perubahan dari MRD v9.5

Dicatat 16 September 2026. Keputusan diambil pemilik proyek sebelum sesi 8 audit UI Blueprint, dan tercatat lengkap di `docs/design/AUDIT_UIB.md` §8. Baris yang berubah diberi tanda _(baru/diubah 16 Sep 2026)_ di tempatnya.

| No | Bagian | Bunyi MRD v9.5 yang digantikan atau dilengkapi | Bunyi sekarang | Dasar keputusan |
| --- | --- | --- | --- | --- |
| 1 | FR-14 dan BR-153 (penutupan otomatis sesi kerja vendor) | "sesi yang tidak ada aktivitas selama 30 hari berturut-turut otomatis ditutup sistem, token dinonaktifkan" | 60 hari; umur sesi dan peringatan menjelang batas tampil di layar pengelolaan sesi; pesan Portal Vendor dibedakan menurut penutupnya | H-36 (batas 60 hari), menjawab temuan U-50 |
| 2 | FR-15 dan BR-45 (usulan ditolak) | FR-15 butir 3 hanya memasukkan usulan **disetujui** ke Daftar Tindak Lanjut, sementara butir 4 dan BR-45 menyatakan usulan **ditolak** "tetap" di daftar. MRD bertentangan dengan dirinya sendiri | Usulan ditolak juga menerbitkan baris Daftar Tindak Lanjut | H-37 (usulan ditolak menerbitkan baris), menjawab temuan U-52 |
| 3 | FR-13 (status pembayaran) | "sistem melacak status pembayaran", tanpa daftar nilainya | Belum Dibayar · Dibayar Sebagian · Lunas; dicatat Admin, Inventaris, atau Bendahara | H-38 (tiga status pembayaran), menjawab temuan U-53; H-39 (pemegang wewenang catat pembayaran), menjawab temuan U-85 |
| 4 | FR-15 (notifikasi usulan) | MRD tidak mewajibkan notifikasi usulan; UI Blueprint menambahkannya sebagai kelompok notifikasi | Usulan menunggu hanya tampil di dashboard, tanpa notifikasi | H-41 (kelompok notifikasi usulan dicabut), menjawab temuan U-82 |
| 5 | FR-12 Jalur A (aset terlewat jadwal) | "Aset terlewat jadwal memunculkan pengingat terpisah" | Pengingatnya di dashboard, bukan notifikasi | H-41 (pengingat jadwal cukup di dashboard), menjawab temuan U-82 |
| 6 | FR-14 (Draft Konfirmasi) | Tidak ada baris wewenang untuk menerbitkan Draft Konfirmasi dari crosscheck maupun mengunggah versi ber-TTD | Keduanya Admin dan Inventaris | H-39 (pemegang wewenang lima tindakan), menjawab temuan U-85 |
| 7 | FR-15 butir 4 dan BR-45 (penolakan otomatis) | MRD tidak membahas usulan yang masih menunggu ketika PO Dibatalkan atau Ditutup | Usulan menunggu milik PO yang Dibatalkan (kelak Ditutup) otomatis DITOLAK di transaksi yang sama; "usulan ditolak" di FR-15 dan BR-45 **termasuk penolakan otomatis**: tetap menerbitkan satu baris Daftar Tindak Lanjut; pelakunya pembatal PO dan baris ditandai "otomatis" | Keputusan pemilik 15-16 November 2026 (ROADMAP G-334, checkpoint 6.9b-1) |
