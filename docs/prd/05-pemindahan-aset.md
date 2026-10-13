# 05 — Pemindahan Aset

[← Index](README.md) · Terkait: [02-master-status-aset.md](02-master-status-aset.md) (kondisi transaksi), [09-audit-stock-opname.md](09-audit-stock-opname.md), [10-multi-tenant-user-akses.md](10-multi-tenant-user-akses.md)

## FR-10 — Pemindahan Aset (4 Bentuk)

Dicatat langsung oleh petugas berwenang tanpa approval berjenjang, namun punya beberapa bentuk dengan ketentuan berbeda.

| Bentuk                     | Ketentuan                                                                                                                |
| -------------------------- | ------------------------------------------------------------------------------------------------------------------------ |
| **Permanen**               | Lokasi tercatat berubah. Nomor aset **tidak** berubah. Item Anak Tipe B ikut pindah. Divisi Pengelola tetap              |
| **Sementara (Peminjaman)** | Lokasi tercatat **tidak** berubah. Aset diberi penanda "sedang dipinjamkan", disertai Peminjam + tanggal rencana kembali |
| **Massal**                 | Banyak aset 1 proses. Tujuan ruangan **boleh** beda-beda antar aset                                                      |
| **Antar Tenant**           | Dua bentuk: Pinjam (data tetap di asal) dan Hibah (asal ditutup, tujuan catat aset baru)                                 |

### Alur Pemindahan Permanen

| Tahap                       | Kegiatan                                                                      |
| --------------------------- | ----------------------------------------------------------------------------- |
| 1. Mulai                    | Buka menu pemindahan, atau tombol "pindahkan aset" di halaman QR ruangan      |
| 2. Pilih aset               | Scan QR aset. Massal: kumpulkan beberapa aset sekaligus                       |
| 3. Pilih tujuan             | Ruangan tujuan dipilih. Ruangan nonaktif/dibuang tidak muncul sebagai pilihan |
| 4. Pilih alasan             | Dari Master Alasan Pemindahan                                                 |
| 5. Pemeriksaan larangan     | Ditolak bila aset dalam PO aktif atau status Dalam Proses Penghapusan         |
| 6. Konfirmasi periode audit | Bila Periode Stock Opname berjalan, minta konfirmasi & tandai pemindahan tsb  |
| 7. Simpan                   | Lokasi diperbarui, riwayat tercatat, Item Anak Tipe B ikut pindah             |

### Peminjaman (Pemindahan Sementara)

- Aset dibawa keluar kompleks Paroki dicatat sebagai peminjaman, bukan pemindahan permanen.
- Lokasi tercatat **tidak** diubah — aset tetap dikenali milik ruangan asal, hanya diberi penanda dipinjamkan.
- Wajib mencatat Peminjam (dari master) dan tanggal rencana pengembalian.
- Melewati tenggat → notifikasi, masuk daftar peringatan, penanda keterlambatan.
- Pengembalian dicatat via tombol khusus + data pihak pengembali, menutup catatan peminjaman.
- Saat audit: dikecualikan dari kewajiban scan, **wajib** ditandai auditor.

### Larangan Pemindahan

| Kondisi                         | Alasan                                                                    |
| ------------------------------- | ------------------------------------------------------------------------- |
| Aset dalam PO aktif             | Posisi fisik harus konsisten selama PO berjalan. Pindah tunggu PO selesai |
| Status Dalam Proses Penghapusan | BA yang telah dicetak memuat lokasi aset                                  |
| Ruangan tujuan nonaktif/dibuang | Ruangan tidak lagi dipakai                                                |

> Larangan digerakkan penanda `mengunci_transaksi` (BR-138, BR-165), **bukan** nama status — lihat [02-master-status-aset.md](02-master-status-aset.md). Ini adalah **kondisi transaksi**, dicek terpisah dari status, konsisten dengan BR-44.

### Pemindahan Saat Periode Audit Berjalan

Tanpa penanganan khusus, aset yang sah dipindah saat audit akan terbaca ganda (hilang di asal, muncul di tujuan). Mekanisme:

- Sistem deteksi Periode Stock Opname berjalan → minta konfirmasi petugas.
- Pemindahan tetap dicatat, dengan **penanda** kejadian selama periode audit.
- Saat ruangan tujuan diaudit & aset ditemukan, dikenali sebagai pemindahan sah — **tidak** jadi temuan.

Berbeda dari penggabungan temuan bertentangan (BR-84, aset nyasar) — lihat [09-audit-stock-opname.md](09-audit-stock-opname.md).

### Pemindahan Antar Tenant

| Aspek                      | Pinjam Antar Tenant                                     | Hibah Antar Tenant                                  |
| -------------------------- | ------------------------------------------------------- | --------------------------------------------------- |
| Kepemilikan data           | Tetap di tenant asal                                    | Aset BARU di tenant tujuan; aset asal tetap di asal sebagai arsip _(Diselaraskan 13 Oktober 2026 (keputusan pemilik 12 Oktober 2026, ADR-0012).)_ |
| Nomor aset                 | Tidak berubah                                           | Tenant tujuan terbitkan nomor baru, tertaut ke lama |
| Riwayat lama               | Tetap di asal                                           | **Tetap** di asal sebagai arsip, tidak disalin      |
| Status aset asal           | Tetap aktif, bertanda dipinjamkan                       | "Dihibahkan"                                        |
| Dokumen                    | Tidak ada                                               | **Wajib** Berita Acara                              |
| Keterlihatan tenant tujuan | **Tidak** membuka data aset (BR-145); melihat baris Buku sebatas cuplikan (nomor aset, uraian, kode tenant lawan), status, nomor perpindahan, dan tanggal langkah, **tanpa** pelaku, ruangan asal, catatan, atau tautan aset; konfirmasi fisik di luar sistem _(Diselaraskan 13 Oktober 2026 (keputusan pemilik 12 Oktober 2026, ADR-0012).)_ | Melihat sebagai aset barunya sendiri (setelah diterima); di Buku sama dengan Pinjam, ditambah **tanpa** BA, alasan batal, dan ruangan asal (default arsitek G-173, belum dikonfirmasi pemilik) _(Diselaraskan 13 Oktober 2026 (keputusan pemilik 12 Oktober 2026, ADR-0012).)_ |
| Tempat pencatatan _(baru 16 Sep 2026)_      | Catat Peminjaman biasa, Peminjam "Internal — Tenant [Kode]" (BR-155) | Tenant asal: layar hibah. Tenant tujuan: **Terima Hibah** (lihat di bawah) |

Pendekatan hibah sengaja ringan — mengikuti pola penggantian aset (lama ditutup, baru tertaut). Menyalin seluruh riwayat ke aset baru berisiko gagal separuh jalan dan tidak dilakukan (riwayat lama tetap di asal).

**Buku Perpindahan Antar Tenant** (tabel transaksi dua sisi di database tunggal, ADR-0012; BR-175, DD-50): setiap perpindahan antar tenant (hibah/pinjam) **wajib** tercatat — tenant asal & tujuan, nomor aset kedua sisi, ruangan asal/tujuan (disalin sebagai teks cuplikan saat kejadian, agar jejak tidak ikut berubah bila ruangan diganti nama atau dibuang), dokumen penyerta (BA Hibah: nomor, status draft/final, berkas; hanya terlihat sisi asal, default arsitek G-173, belum dikonfirmasi pemilik), pelaku & waktu tiap langkah (pelaku hanya terlihat sisi asal). Status Hibah: Diajukan → Ditutup di Asal → Terbit di Tujuan → Selesai, atau **Dibatalkan** (hanya selama Diajukan; tetap terlihat di kedua tenant, dengan alasan, pelaku, dan waktu). Untuk pinjam: Diajukan → Berjalan → Dikembalikan → Selesai. **Tertahan** BUKAN status yang disimpan, melainkan tampilan turunan: untuk Pinjam bila Buku dan peminjaman tidak cocok (keterlambatan bukan Tertahan); untuk Hibah bila catatan sudah **Ditutup di Asal**, draf penerima sudah dibuka (`to_draft_id` terisi), dan belum **Selesai** (keputusan pemilik 12 Oktober 2026, C37). _(Diselaraskan 13 Oktober 2026 (keputusan pemilik 12 Oktober 2026, ADR-0012).)_

### Terima Hibah di Tenant Tujuan _(baru 16 Sep 2026)_

Tenant tujuan mencatat aset hasil hibah lewat layar **Terima Hibah**:

1. Layar menampilkan catatan Buku Perpindahan jenis Hibah yang menuju tenant aktif dan sudah **Ditutup di Asal**.
2. Petugas memilih satu catatan. Sistem membuka **Input Tunggal** alur Perolehan standar (BR-154) dengan data terisi dari hibah: nomor aset lama tertaut, sumber perolehan = Hibah Antar Tenant, uraian barang dari tenant asal. Petugas melengkapi lokasi, divisi, dan field lain seperti input biasa.
3. Saat aset difinalkan dan nomor baru terbit, catatan Buku berpindah ke **Terbit di Tujuan** lalu **Selesai**. Bila draf sudah dibuka tetapi finalisasi gagal atau belum dijalankan, catatan tetap tampil sebagai **Tertahan** (rumus di bagian Buku di atas). Hibah ke tenant tujuan yang nonaktif ditolak saat diajukan; bila tenant dinonaktifkan sesudah Ditutup di Asal, hibah menunggu. _(Diselaraskan 13 Oktober 2026 (keputusan pemilik 12 Oktober 2026, ADR-0012).)_

Yang boleh membuka layar ini: pemegang wewenang input aset di tenant tujuan. Tenant tujuan tetap **tidak** menjadi penandatangan BA Hibah (BR-154).

### Status Tertahan dan Batasan Satu Tenant Aktif _(baru 16 Sep 2026)_

BR-175 mewajibkan status Tertahan tampil di dashboard **kedua** tenant, sementara BR-167 melarang tampilan gabungan lintas tenant. Keduanya tidak bertentangan: satu catatan Buku Perpindahan menyangkut dua tenant, dan **tiap tenant hanya melihat sisinya sendiri** — tenant asal melihat aset yang keluar, tenant tujuan melihat aset yang akan masuk. Tidak ada angka atau daftar yang menjumlahkan beberapa tenant, dan pengguna tidak perlu memindah tenant aktif untuk melihat sisinya.

### Koreksi Pemindahan

Pemindahan keliru dikoreksi via **baris pembatalan** pada riwayat, **bukan** penghapusan data (BR-143, konsisten append-only BR-20).

### Master Alasan Pemindahan

Isi awal yang disarankan: Kebutuhan Acara · Penataan Ulang · Perbaikan · Peminjaman · Penambahan Fasilitas Ruangan · Realokasi Divisi · Pengembalian ke Lokasi Asal · Perubahan Fungsi Ruangan · Konsolidasi Penyimpanan · Lainnya.

## Business Rules — Pemindahan Aset (§3.6)

- **BR-130** — Nomor aset **tidak berubah** saat pindah. Stiker QR sekali seumur hidup, tidak dicetak ulang.
- **BR-131/132** — Permanen (lokasi berubah) vs Sementara (lokasi tetap, penanda "sedang dipinjamkan").
- **BR-133–135** — Peminjaman: wajib Peminjam + tanggal rencana kembali; telat → notifikasi + penanda; kembali via tombol khusus.
- **BR-136** — Pemindahan Massal: tujuan boleh beda-beda per aset.
- **BR-137** _(diperjelas v9.3)_ — Aset dalam PO aktif **dilarang** dipindahkan; ini kondisi transaksi, dicek terpisah dari penanda status, konsisten BR-44 dan sejalan dengan BR-87 & BR-147 — ketiganya ortogonal terhadap status aset.
- **BR-138** _(direvisi v9.3)_ — Larangan dari status digerakkan `mengunci_transaksi` (BR-165), bukan nama status.
- **BR-139** — Ruangan nonaktif/dibuang **tidak** bisa jadi tujuan.
- **BR-140** — Divisi Pengelola **tidak** ikut berubah saat pindah.
- **BR-141** — Alasan pemindahan wajib dari **master**, tidak diketik bebas.
- **BR-142** — Pindah saat Periode Audit berjalan → konfirmasi + penanda khusus.
- **BR-143** — Koreksi pindah keliru = baris pembatalan.
- **BR-144–146** — Pinjam Antar Tenant: data tetap di asal, tenant peminjam **tidak** membuka data aset (hanya melihat cuplikan, status, nomor, dan tanggal langkah di Buku, ADR-0012 butir 5), konfirmasi fisik di luar sistem. Hibah Antar Tenant: status "Dihibahkan" di asal, riwayat tetap di asal sebagai arsip, tujuan catat aset baru tertaut, **wajib** BA.
- **BR-154** _(baru v9.1)_ — BA Hibah Antar Tenant: **3 penandatangan** — Inventaris & Sie Sarpras tenant asal + Romo Kepala Paroki. Tenant tujuan **tidak** jadi penandatangan (aset baru mengikuti alur Perolehan standar, dibuka dari layar Terima Hibah _(baru 16 Sep 2026)_). Unggah BA Hibah final: Admin dan Inventaris _(baru 16 Sep 2026)_.
- **BR-147** — Aset dipinjamkan: dikecualikan scan audit, **wajib ditandai** auditor.
- **BR-148** — Peminjam = master data (nama, instansi/paroki asal, telepon, alamat — semua wajib).
- **BR-149** — Item Anak Tipe B ikut pindah otomatis bersama induk (BR-66).
- **BR-155** _(baru v9.1)_ — Pinjam Antar Tenant dicatat via mekanisme Peminjaman Sementara (BR-131–135). Tenant tujuan = entry Master Peminjam format "Internal — Tenant [Kode]", ditandai kolom `borrowers.internal_tenant_id` (tanpa tabel baru; diselaraskan 12 Oktober 2026, 5.5a). Notifikasi keterlambatan berlaku sama (BR-134/158).
- **BR-158** _(baru v9.1)_ — Notifikasi telat pinjam: primer (actionable) Inventaris & Sie Sarpras, CC Sekretariat. Reminder tambahan opsional langsung ke kontak Peminjam via jalur notifikasi provider-agnostic (NFR-10).

## Perubahan dari MRD v9.5

Dicatat 16 September 2026. Keputusan diambil pemilik proyek sebelum sesi 8 audit UI Blueprint, dan tercatat lengkap di `docs/design/AUDIT_UIB.md` §8. Baris yang berubah diberi tanda _(baru 16 Sep 2026)_ di tempatnya.

| No | Bagian | Bunyi MRD v9.5 yang digantikan atau dilengkapi | Bunyi sekarang | Dasar keputusan |
| --- | --- | --- | --- | --- |
| 1 | FR-10 Hibah Antar Tenant dan BR-154 (pencatatan di tenant tujuan) | "pencatatan aset baru di tenant tujuan mengikuti alur Perolehan Aset standar", tanpa menyebut di mana nomor lama ditautkan dan kapan catatan Buku ditutup | Layar Terima Hibah membuka Input Tunggal berisi data hibah; finalisasi menautkan nomor lama dan menutup catatan Buku. Alur Perolehan standar tetap dipakai | H-33 (layar Terima Hibah), bentuk "pintu masuk ke Input Tunggal" dipilih pemilik proyek 16 September 2026; menjawab temuan U-90 |
| 2 | BR-175 dan BR-167 (Tertahan di dashboard kedua tenant) | BR-175: Tertahan "wajib tampil pada dashboard kedua tenant". BR-167: tidak ada tampilan agregat lintas tenant | Kalimat pendamai: tiap tenant hanya melihat sisinya sendiri dari satu catatan Buku | Keputusan 15 September 2026 atas temuan U-42 (Buku Perpindahan dan status Tertahan mendapat layar dan blok dashboard sendiri) |
| 3 | Wewenang unggah BA Hibah final | Section 8 tidak punya barisnya | Admin dan Inventaris | H-39 (pemegang wewenang lima tindakan), menjawab temuan U-85 |
