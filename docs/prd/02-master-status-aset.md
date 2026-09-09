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

### 3 Kondisi Transaksi BUKAN Status

Bukan status, bukan turunan penanda — masing-masing dicek terpisah dengan pemilik yang tegas (BR-170):

| Kondisi                           | Pemilik                | Sumber                               | Aturan                                                |
| --------------------------------- | ---------------------- | ------------------------------------ | ----------------------------------------------------- |
| Sedang dalam Purchase Order aktif | Proses Purchase Order  | Relasi ke PO                         | BR-137 (larangan pindah), BR-87 (kecuali scan audit)  |
| Sedang dipinjamkan                | Proses Peminjaman      | Penanda tersendiri pada aset (DD-33) | BR-132, BR-147 (kecuali scan, wajib ditandai auditor) |
| Berupa draft belum difinalkan     | Proses Draft Perolehan | Tabel terpisah (DD-25)               | BR-122 (tidak masuk statistik/audit)                  |

Pemisahan ini disengaja — menggabungkannya ke status akan membuat satu aset perlu dua status sekaligus (mis. "Baik" dan "Di Vendor"), mengulang pola kekacauan data sistem lama.

### Penerapan pada Item Anak Tipe B

Item Anak Tipe B memakai daftar status yang **sama** dengan aset (BR-64) — ketiga penanda berlaku juga di tingkat komponen. Komponen rusak permanen diberi status "Dihapus" (BR-68); karena status itu bernilai `dihitung_aset_aktif = –`, jumlah "per biji" pada set otomatis berkurang tanpa perhitungan tambahan (BR-74). Lihat [06-item-anak-penanda-aset.md](06-item-anak-penanda-aset.md).

### Wewenang

Perubahan status mengikuti matriks role (lihat [10-multi-tenant-user-akses.md](10-multi-tenant-user-akses.md)): Admin, Inventaris, Sie Sarpras di luar audit; Admin, Inventaris, Auditor saat audit. Vendor hanya dapat **mengusulkan** perubahan status aset induk (BR-43, BR-71).

## Business Rules — Master Status Aset (§3.14)

- **BR-164** _(baru v9.3)_ — 8 status bawaan (lihat tabel di atas). Admin tetap dapat menambah status baru. Setiap status wajib memiliki nilai untuk tiga penanda perilaku.
- **BR-165** _(baru v9.3)_ — Seluruh perilaku sistem yang bergantung pada status digerakkan oleh **penanda**, bukan daftar nama status: pengecualian audit dari `wajib_diaudit` (BR-57), larangan transaksi dari `mengunci_transaksi` (BR-138), statistik dari `dihitung_aset_aktif` (BR-74, BR-75). Status tambahan buatan Admin ikut berperilaku benar tanpa perubahan kode. **Pengecualian mutlak**: `mengunci_transaksi` tidak pernah memblokir penghapusan/hibah.
- **BR-170** _(baru v9.4)_ — Tiga kondisi transaksi bukan-status memiliki pemilik tegas (lihat tabel di atas); pihak lain wajib menanyakannya kepada pemilik tersebut, bukan membaca datanya sendiri.
