# 06 — Item Anak & Penanda Aset

[← Index](README.md) · Terkait: [02-master-status-aset.md](02-master-status-aset.md), [07-mitra-po-pemeliharaan.md](07-mitra-po-pemeliharaan.md)

## FR-07 — Item Anak (Dua Tipe)

Komponen anak dari aset induk. **Opsional**, didefinisikan bebas per aset (bukan template kategori). Satu aset dapat memiliki kedua tipe sekaligus (mis. Mobil: STNK = Tipe A, Ban Serep = Tipe B).

| Aspek               | Tipe A — Kewajiban Berjadwal                     | Tipe B — Komponen Fisik                                         |
| ------------------- | ------------------------------------------------ | --------------------------------------------------------------- |
| Contoh              | STNK, KIR, Pajak, Ganti Oli                      | 2 Kursi Bar, Ban Serep                                          |
| Sifat objek         | Kewajiban/pekerjaan berulang                     | Benda fisik bagian kesatuan                                     |
| Jadwal & tenggat    | Ada (3 field tanggal, interval, basis)           | Tidak ada                                                       |
| Jumlah & satuan     | Tidak ada                                        | Ada                                                             |
| Status sendiri      | Tidak ada                                        | Ada (memakai master status yang sama dengan aset)               |
| Riwayat             | Riwayat penuntasan                               | Riwayat perubahan status                                        |
| Nomor & QR sendiri  | Tidak ada                                        | Tidak ada                                                       |
| Nilai               | Biaya = pengeluaran, **tidak** tambah nilai buku | Nilai melekat pada aset induk                                   |
| Dapat dipisah       | —                                                | **Tidak** — wajib satu kesatuan                                 |
| Dapat jadi aset     | Tidak — bukan benda fisik                        | Tidak                                                           |
| Saat audit          | Cek dokumen fisik & status tenggat               | Dihitung manual di layar                                        |
| Bila rusak permanen | —                                                | Status "Dihapus" level komponen, jumlah berkurang, **tanpa BA** |
| Notifikasi          | Ada, CC email opsional                           | Tidak ada                                                       |

### Tipe A — Struktur Tanggal

| Field              | Arti                                      | Contoh (STNK) |
| ------------------ | ----------------------------------------- | ------------- |
| Tenggat Pembayaran | Batas waktu seharusnya dituntaskan        | 17 Maret 2026 |
| Tanggal Pembayaran | Kapan aktualnya dituntaskan               | 25 Maret 2026 |
| Tenggat Berikutnya | Jatuh tempo periode berikutnya (otomatis) | 17 Maret 2027 |

### Tipe A — Pola Interval (BR-35)

- **Basis Tenggat**: tenggat berikutnya = tenggat lama + interval (siklus tidak bergeser walau telat).
- **Basis Tanggal**: tenggat berikutnya = tanggal penuntasan aktual + interval.
- Tipe interval: setiap N hari / minggu / bulan (KIR 6bln, ganti oli 6bln, servis 3bln) / tahun (STNK 1th, plat nomor 5th) / tanggal tetap tiap bulan / tanggal tetap tiap tahun / sekali saja.

> Pola ini dipakai ulang oleh **Jadwal Pemeliharaan Aset** (BR-169) — lihat [07-mitra-po-pemeliharaan.md](07-mitra-po-pemeliharaan.md).

### Panduan Pemilihan: Item Anak atau Custom Field

| Gunakan Item Anak bila…         | Gunakan Custom Field bila…                     |
| ------------------------------- | ---------------------------------------------- |
| Objek dapat rusak sendiri       | Hanya berupa keterangan mati                   |
| Objek memerlukan status sendiri | Tidak memiliki kondisi yang berubah            |
| Contoh: 2 Kursi Bar, Ban Serep  | Contoh: Warna, Ukuran, Alamat IP, Nomor Rangka |

Tanpa panduan ini, objek yang sama dapat dicatat dengan dua cara berbeda oleh petugas berbeda — mengulang akar masalah kualitas data sistem lama.

## FR-08 — Penanda Aset & Perhitungan Statistik

| Penanda           | Arti                                                  | Perhitungan "per biji"                               |
| ----------------- | ----------------------------------------------------- | ---------------------------------------------------- |
| **Benda Sendiri** | Aset merupakan benda utuh berdiri sendiri             | 1 (aset induk) + jumlah Item Anak Tipe B             |
| **Wadah/Set**     | Aset merupakan wadah/kesatuan, bukan benda tersendiri | Hanya jumlah Item Anak Tipe B (induk tidak dihitung) |

Contoh: Mobil (Benda Sendiri) + 1 Ban Serep → per set = 1, per biji = 2. 1 Set Meja Makan (Wadah/Set) + 2 Kursi Bar + 1 Meja → per set = 1, per biji = 3.

Dashboard menampilkan kedua angka berdampingan — lihat [11-dashboard-laporan.md](11-dashboard-laporan.md).

## Business Rules — Item Anak (§3.7)

- **BR-30** — Item Anak = komponen anak aset induk. **Opsional**, didefinisikan bebas per aset, bukan template kategori.
- **BR-31** — Dua tipe: A (Kewajiban Berjadwal) & B (Komponen Fisik). Satu aset boleh punya keduanya.
- **BR-32** — Item Anak — kedua tipe — **tidak** punya nomor aset/QR sendiri. Identitas melekat pada aset induk.
- **BR-33** — Pendataan berdiri sendiri; tampilan mengikuti aset induk.
- **BR-34/35** — Tipe A: biaya = pengeluaran saja, **tidak** tambah nilai buku induk. Penuntasan langsung, **tidak** lewat PO. Dua basis hitung (lihat di atas).
- **BR-63** — Tipe B: **tidak** punya jadwal/tenggat. Punya jumlah, satuan, status sendiri, riwayat status.
- **BR-64/65** — Tipe B pakai daftar status **sama** dengan aset. Riwayat wajib append-only (sama BR-21).
- **BR-66** — Tipe B **wajib satu kesatuan** dengan induk — tidak dapat dipindahkan sendiri, tidak dapat jadi aset terpisah.
- **BR-67** — Nilai perolehan/buku Tipe B melekat di induk, tidak dipecah per komponen.
- **BR-68** — Tipe B rusak permanen → status "Dihapus" level komponen. Jumlah set berkurang, riwayat tercatat, **tanpa BA** (nilai buku melekat di induk, pelepasan tidak ubah angka pembukuan).
- **BR-69** — Tipe A **tidak** dapat naik jadi aset (bukan benda fisik — STNK adalah kewajiban, oli adalah pekerjaan).
- **BR-70** — Perbaikan Tipe B via vendor: cantumkan **aset induk** di PO, disertai catatan komponen yang dikerjakan.
- **BR-71** — Vendor hanya dapat mengusulkan perubahan status **aset induk**, tidak dapat mengusulkan Item Anak Tipe B.
- **BR-72** — Panduan pemilihan Item Anak vs Custom Field (lihat tabel di atas) — mencegah dua cara pencatatan berbeda untuk objek sama.

## Business Rules — Penanda Aset (§3.8)

- **BR-73** — Setiap aset punya penanda "Benda Sendiri" atau "Wadah/Set", menentukan perhitungan statistik.
- **BR-74** — Benda Sendiri = 1 unit + Item Anak Tipe B. Wadah/Set = hanya komponen di dalamnya (induk tidak dihitung).
- **BR-75** — Dashboard menampilkan **dua angka**: per set (jumlah record aset) dan per biji (BR-74).
