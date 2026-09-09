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

Hanya Mitra berperan **VENDOR** yang memperoleh sesi kerja & token akses. Supplier saja tidak memiliki akses sistem. **Tidak ada** mekanisme rating/penilaian. Kelola: **Admin tenant SY saja** (BR-152).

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
- Aset terlewat jadwal → pengingat terpisah.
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
| Dalam Pengerjaan | Vendor sudah memulai sesi kerja pertama                  |
| Selesai          | Seluruh aset dalam PO dituntaskan & lolos crosscheck     |
| Ditutup          | Draft Konfirmasi ber-TTD sudah diunggah, PO diarsipkan   |
| Dibatalkan       | PO dibatalkan sebelum/selama pengerjaan                  |

- Pembayaran: sistem lacak status pembayaran + simpan file invoice vendor.
- Satu PO memuat aset dari **satu tenant saja** (FR-13). _(Diperbarui 28 Agustus 2026)_ Semula ini konsekuensi paksa AD-04 (database terpisah per tenant). Sejak [ADR-0001](../adr/0001-single-database-tenant-isolation.md) menetapkan single database, batasan struktural itu hilang — aturan ini **tetap berlaku** tetapi kini wajib ditegakkan sebagai aturan validasi aplikasi saat Group G diimplementasikan, bukan lagi dijamin struktur database.
- Satu PO tetap **satu vendor** (dikonfirmasi, bukan multi-vendor).
- Nomor PO: counter tersendiri per tenant, per jenis (Rutin/Insidental), per tahun, **reset tiap tahun awal**. Format: lihat [01-master-data-kategori-lokasi.md](01-master-data-kategori-lokasi.md) FR-04.

## FR-14 — Sesi Kerja & Eksekusi Vendor

- Inventaris buka sesi kerja (catat nomor SPK dari vendor) → sistem terbitkan token akses terbatas.
- Vendor buka PO. Tampilan berbentuk keranjang — aset ditambahkan via scan QR.
- Vendor buka "Mulai Pengerjaan", scan QR aset, isi data, tekan mulai.
- Sistem catat jam mulai & selesai **per aset**.
- Vendor ambil foto **sebelum** dan **sesudah** (1 foto masing-masing per aset).
- Aset tak dapat diperbaiki tetap diselesaikan, disertai catatan **URGENT**.
- Vendor kirim data → sistem crosscheck → riwayat tersimpan.
- Jumlah aset sesuai PO → terbit Draft Konfirmasi yang dapat dicetak.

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
- Usulan ditolak tetap di daftar sampai ada tindakan nyata.

## Business Rules — Mitra, PO & Pemeliharaan (§3.9)

- **BR-36** — **Seluruh** nominal PO memerlukan persetujuan, tanpa batas minimum. Approval fisik: dicetak, TTD Sie Sarpras & Romo, di-scan, diunggah.
- **BR-37** — PO sah dikirim ke vendor **setelah** scan PO ber-TTD diunggah (status Terbit).
- **BR-38** — Nomor PO **reset tiap awal tahun**, dibedakan Rutin(R) dan Insidental(I).
- **BR-39/40** — Vendor **tidak** punya akun login. Akses hanya via token sesi kerja. Sesi kerja **hanya dapat dibuka Inventaris**.
- **BR-41** — Satu SPK = satu sesi kerja. Dipakai beberapa hari berturut scope sama → tetap **satu** sesi kerja panjang.
- **BR-153** _(baru v9.1)_ — Sesi kerja ditutup manual Inventaris. Jaring pengaman: tidak ada aktivitas 30 hari berturut → otomatis ditutup sistem, token dinonaktifkan.
- **BR-42** — SPK diterbitkan **VENDOR**, sistem hanya catat nomornya.
- **BR-43** — Vendor hanya dapat **MENGUSULKAN** perubahan status aset, hanya aset sedang dikerjakan pada sesi tsb. Berubah setelah disetujui Inventaris.
- **BR-44** — Aset yang tidak sedang dalam pemeliharaan dapat diubah statusnya **langsung** oleh petugas Paroki.
- **BR-45** — Usulan vendor ditolak tetap di Daftar Tindak Lanjut sampai ada tindakan nyata.
- **BR-46** — Crosscheck: aset yang discan terdaftar di PO, seluruh aset PO ditangani, tiap aset punya data+foto sebelum/sesudah. **Tidak** validasi nominal.
- **BR-47** — Vendor selesai sebagian → PO **tetap terbuka**, lanjut sesi kerja berikutnya.
- **BR-48** — Draft Konfirmasi Penyelesaian: **3 penandatangan** — Vendor, petugas M&E yang mengerjakan (cukup tertulis nama), Sie Sarpras.
- **BR-49** — Foto pemeliharaan (sebelum/sesudah) = lampiran riwayat, **tidak** mengganti foto utama aset.
- **BR-50** — Jam mulai/selesai dicatat **per aset**, bukan per sesi kerja.
- **BR-51** — Pemeliharaan mandiri petugas Paroki: dicatat langsung, tanpa PO.
- **BR-52** — PO hanya memuat **aset**, tidak memuat Karakteristik Ruangan. Perbaikan Item Anak Tipe B dicantumkan via aset induk (BR-70).
- **BR-168** _(baru v9.3)_ — Jadwal Pemeliharaan Aset = konsep **terpisah** dari Item Anak Tipe A. Interval disimpan di tingkat **aset**, bukan master kategori. Sumber rekomendasi PO Jalur A, pengingat dashboard, laporan jadwal bulanan. Item Anak Tipe A tetap tangani kewajiban/dokumen (STNK, KIR, oli) via mekanismenya sendiri — keduanya **tidak saling menggantikan**.
- **BR-169** _(baru v9.4)_ — Interval Jadwal Pemeliharaan Aset **memakai ulang pola** Item Anak Tipe A (BR-35): dua basis (Tenggat/Tanggal) + tipe interval yang sama. Menghindari dua mesin penanggalan berbeda. Yang dipakai ulang adalah **polanya**, bukan entitasnya — jadwal tetap melekat aset (DD-47), Item Anak Tipe A tetap catatan tersendiri.
