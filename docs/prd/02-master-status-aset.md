# 02 — Master Status Aset

[← Index](README.md) · Terkait: [09-audit-stock-opname.md](09-audit-stock-opname.md), [05-pemindahan-aset.md](05-pemindahan-aset.md), [08-penyusutan.md](08-penyusutan.md)

## FR-20 — Master Status Aset

Bagian ini menuliskan keputusan yang sejak v4.0 dinyatakan FINAL namun isinya baru dijabarkan di v9.3. Tidak ada keputusan baru di sini selain enumerasi & pendefinisian penanda — seluruh perilaku diturunkan dari Business Rule yang sudah ada.

### 8 Status Bawaan

| #   | Status                   | Arti                                                                   | Dasar                         |
| --- | ------------------------ | ---------------------------------------------------------------------- | ----------------------------- |
| 1   | Baik                     | Berfungsi normal. Lecet ringan yang tidak mengganggu fungsi tetap Baik | BR-109 (status awal otomatis) |
| 2   | Rusak Ringan             | Masih berfungsi, perlu perbaikan                                       | BR-85, BR-43                  |
| 3   | Rusak Berat              | Tidak berfungsi, tidak dapat diperbaiki                                | FR-14 (catatan URGENT)        |
| 4   | Hilang                   | Tidak ditemukan, ditandai manual auditor                               | BR-82, BR-84                  |
| 5   | Dalam Proses Penghapusan | BA Penghapusan sedang berjalan                                         | BR-24                         |
| 6   | Dihapus                  | Keluar dari pembukuan, BA final ter-upload                             | BR-25                         |
| 7   | Dihibahkan               | Keluar via hibah, BA final ter-upload                                  | BR-28, BR-145                 |
| 8   | Nonaktif (Diganti)       | Digantikan unit baru, tertaut untuk histori                            | BR-29                         |

Admin tetap dapat menambah status baru (BR-164). Status yang sedang dipakai alur sistem/data aset tidak dapat dihapus (BR-09).

> **"Dalam Perbaikan" sengaja bukan status.** Keberadaan aset di vendor sudah terlacak via Purchase Order aktif, dan BR-44 menegaskan status aset ortogonal terhadap proses pemeliharaan. Menjadikannya status akan menciptakan dua sumber kebenaran untuk fakta yang sama.

### 3 Penanda Perilaku

**WAJIB terisi** pada setiap status — bawaan maupun tambahan buatan Admin (DD-46):

| Penanda               | Arti                                                   | Menggerakkan        |
| --------------------- | ------------------------------------------------------ | ------------------- |
| `dihitung_aset_aktif` | Aset/komponen ikut dihitung pada statistik & dashboard | BR-74, BR-75, FR-18 |
| `wajib_diaudit`       | Masuk kewajiban scan pada Periode Stock Opname         | BR-57               |
| `mengunci_transaksi`  | Tidak dapat dipindahkan, dipelihara, maupun diganti    | BR-138              |

### Matriks Nilai Seed

| Status                   | `dihitung_aset_aktif` | `wajib_diaudit` | `mengunci_transaksi` |
| ------------------------ | :-------------------: | :-------------: | :------------------: |
| Baik                     |           ✓           |        ✓        |          –           |
| Rusak Ringan             |           ✓           |        ✓        |          –           |
| Rusak Berat              |           ✓           |        ✓        |          –           |
| Hilang                   |           ✓           |        ✓        |          ✓           |
| Dalam Proses Penghapusan |           ✓           |        –        |          ✓           |
| Dihapus                  |           –           |        –        |          ✓           |
| Dihibahkan               |           –           |        –        |          ✓           |
| Nonaktif (Diganti)       |           –           |        –        |          ✓           |

Pemeriksaan silang: baris `wajib_diaudit = –` menghasilkan persis empat status keluar yang disebut BR-57, tanpa selisih.

Catatan pembacaan matriks:

- **Hilang** tetap wajib diaudit — aset hilang perlu dikonfirmasi ulang periode berikutnya (bisa muncul kembali). Yang terkunci hanya transaksinya.
- **Dalam Proses Penghapusan** tetap dihitung aktif, karena masih disusutkan selama BA berjalan (BR-103) sehingga masih punya nilai buku yang harus tampil di laporan.
- **Rusak Berat** tidak mengunci transaksi, agar aset tetap dapat dipindah ke gudang sambil menunggu proses penghapusan.

### Batas Penanda

> **BR-165 — Pengecualian mutlak**: penanda `mengunci_transaksi` **TIDAK PERNAH** memblokir pencatatan penghapusan maupun hibah. Tanpa pengecualian ini, aset berstatus Hilang atau Rusak Berat akan terperangkap — tidak dapat dipindahkan sekaligus tidak dapat dikeluarkan dari pembukuan.

### Kondisi Transaksi BUKAN Status — Daftar Tertutup _(diubah 16 Sep 2026)_

Bukan status, bukan turunan penanda — masing-masing dicek terpisah dengan pemilik yang tegas (BR-170). Daftarnya **tertutup**: kondisi baru hanya lahir lewat perubahan dokumen ini, bukan lewat master data. Sebaliknya, Admin **tetap boleh menambah status aset** (BR-164).

| Kondisi                           | Varian                    | Pemilik                | Sumber                               | Aturan                                                | Tampil sebagai |
| --------------------------------- | ------------------------- | ---------------------- | ------------------------------------ | ----------------------------------------------------- | -------------- |
| Dalam PO Aktif                    | —                         | Proses Purchase Order  | Relasi ke PO                         | BR-137 (larangan pindah), BR-87 (kecuali scan audit)  | Chip kondisi   |
| Sedang Dipinjamkan                | Terlambat Dikembalikan    | Proses Peminjaman      | Penanda tersendiri pada aset (DD-33) | BR-132, BR-147 (kecuali scan, wajib ditandai auditor); varian dari BR-134 (penanda keterlambatan). Termasuk pinjam antar tenant (BR-155) | Chip kondisi |
| Hasil Impor — Foto Belum Lengkap _(baru 16 Sep 2026)_ | —                      | Proses Impor Excel     | Penanda pada aset hasil impor        | BR-126 (aset impor tanpa foto ditandai khusus)        | Chip kondisi   |
| Dalam Proses Hibah Antar Tenant _(baru 16 Sep 2026)_ | Tertahan               | Buku Perpindahan Antar Tenant | Catatan perpindahan jenis Hibah (DD-50) yang bukan `selesai` dan bukan `dibatalkan` _(diselaraskan 12 Oktober 2026)_ | BR-175 (Tertahan wajib tampil di dashboard kedua tenant) | Chip kondisi |
| Berupa draft belum difinalkan     | —                         | Proses Draft Perolehan | Tabel terpisah (DD-25)               | BR-122 (tidak masuk statistik/audit)                  | Pita draft, bukan chip |

Catatan pembacaan:

- **Varian** tampil sebagai bentuk lain dari chip induknya, bukan chip kedua. Aset yang terlambat dikembalikan menyandang satu chip "Sedang Dipinjamkan" dalam varian terlambat.
- **Dalam Proses Hibah Antar Tenant** berlaku sejak hibah diajukan sampai catatan Buku **Selesai** (aset terbit di tenant tujuan) atau **Dibatalkan** (batal hanya selama Diajukan). Status "Dihibahkan" dipasang pada aset asal saat **BA final diunggah** (langkah Ditutup di Asal), jadi setelah BA final aset asal berstatus Dihibahkan DAN masih berkondisi Dalam Proses sampai tujuan menerima; kondisinya hilang saat Selesai. Aset berstatus Dihapus, Nonaktif (Diganti), atau Dalam Proses Penghapusan tidak boleh dihibahkan. _(Diselaraskan 13 Oktober 2026 (keputusan pemilik 12 Oktober 2026, ADR-0012) Klarifikasi; keputusan pemilik G-168 butir 3 dan G-171.)_ Varian **Tertahan** mengikuti tampilan Tertahan di Buku Perpindahan (turunan, bukan status tersimpan; untuk Hibah: Ditutup di Asal + draf penerima terbuka + belum Selesai).
- **Dalam Proses Penghapusan tetap status**, bukan kondisi: ia status bawaan yang menggerakkan penanda perilaku dan tetap disusutkan selama BA berjalan (BR-103).
- Bentuk visual chip dan pita diatur `docs/design/FOUNDATION.md` §4.

Pemisahan ini disengaja — menggabungkannya ke status akan membuat satu aset perlu dua status sekaligus (mis. "Baik" dan "Di Vendor"), mengulang pola kekacauan data sistem lama.

### Penerapan pada Item Anak Tipe B

Item Anak Tipe B memakai daftar status yang **sama** dengan aset (BR-64) — ketiga penanda berlaku juga di tingkat komponen. Komponen rusak permanen diberi status "Dihapus" (BR-68); karena status itu bernilai `dihitung_aset_aktif = –`, jumlah "per biji" pada set otomatis berkurang tanpa perhitungan tambahan (BR-74). Lihat [06-item-anak-penanda-aset.md](06-item-anak-penanda-aset.md).

### Wewenang

Perubahan status mengikuti matriks role (lihat [10-multi-tenant-user-akses.md](10-multi-tenant-user-akses.md)): Admin, Inventaris, Sie Sarpras di luar audit; Admin, Inventaris, Auditor saat audit. Vendor hanya dapat **mengusulkan** perubahan status aset induk (BR-43, BR-71).

## Business Rules — Master Status Aset (§3.14)

- **BR-164** _(baru v9.3)_ — 8 status bawaan (lihat tabel di atas). Admin tetap dapat menambah status baru. Setiap status wajib memiliki nilai untuk tiga penanda perilaku.
- **BR-165** _(baru v9.3)_ — Seluruh perilaku sistem yang bergantung pada status digerakkan oleh **penanda**, bukan daftar nama status: pengecualian audit dari `wajib_diaudit` (BR-57), larangan transaksi dari `mengunci_transaksi` (BR-138), statistik dari `dihitung_aset_aktif` (BR-74, BR-75). Status tambahan buatan Admin ikut berperilaku benar tanpa perubahan kode. **Pengecualian mutlak**: `mengunci_transaksi` tidak pernah memblokir penghapusan/hibah.
- **BR-170** _(baru v9.4; daftar diperluas diubah 16 Sep 2026)_ — Kondisi transaksi bukan-status memiliki pemilik tegas dan membentuk daftar tertutup (lihat tabel di atas); pihak lain wajib menanyakannya kepada pemilik tersebut, bukan membaca datanya sendiri.

## Perubahan dari MRD v9.5

Dicatat 16 September 2026 (baris 2 ditambahkan 24 September 2026). Keputusan diambil pemilik proyek sebelum sesi 8 audit UI Blueprint, dan tercatat lengkap di `docs/design/AUDIT_UIB.md` §8. Baris yang berubah diberi tanda _(baru/diubah 16 Sep 2026)_ di tempatnya.

| No | Bagian | Bunyi MRD v9.5 yang digantikan atau dilengkapi | Bunyi sekarang | Dasar keputusan |
| --- | --- | --- | --- | --- |
| 1 | FR-20 dan BR-170 (kondisi transaksi) | "Tiga kondisi transaksi yang bukan status": sedang dalam PO aktif, sedang dipinjamkan, draft belum difinalkan. Tidak dinyatakan tertutup | Daftar tertutup lima baris: tiga kondisi lama, ditambah "Hasil Impor — Foto Belum Lengkap" dan "Dalam Proses Hibah Antar Tenant" (varian Tertahan). "Terlambat Dikembalikan" menjadi varian "Sedang Dipinjamkan". Draft tetap kondisi tetapi tampil sebagai pita. Dalam Proses Penghapusan tetap status. Admin tetap boleh menambah status | H-21 (kondisi transaksi menjadi daftar tertutup), isi final dipilih pemilik proyek 16 September 2026; menjawab temuan U-10 |
| 2 | BR-164 dan BR-09 (status bawaan) | Status bawaan tidak dapat dihapus; namanya boleh diubah. Tidak dinyatakan apakah penandanya boleh diubah | _(baru 24 Sep 2026)_ Penanda ketiga status bawaan **dikunci** dan status bawaan selalu aktif; penanda status tambahan buatan Admin boleh diubah. Setiap status punya kode tetap yang tidak berubah walau namanya diganti | Keputusan pemilik proyek 24 September 2026, checkpoint 3.2 (3.2-C1, 3.2-D1, `docs/ROADMAP.md` §20A) |
