# 03 — Perolehan Aset & QR Code

[← Index](README.md) · Terkait: [01-master-data-kategori-lokasi.md](01-master-data-kategori-lokasi.md) (penomoran), [02-master-status-aset.md](02-master-status-aset.md) (status awal)

## FR-05 — Perolehan Aset (3 Jalur Pencatatan)

| Jalur         | Kapan Dipakai                        | Ketentuan                                                                                            |
| ------------- | ------------------------------------ | ---------------------------------------------------------------------------------------------------- |
| Input Tunggal | Aset satuan, dengan/tanpa invoice    | Satu form satu aset                                                                                  |
| Input Massal  | Pembelian beberapa unit sejenis      | Satu pengisian → banyak record. Boleh tersebar ke ruangan berbeda. Maks **100 unit**/submit (BR-157) |
| Impor Excel   | Migrasi data lama & penambahan batch | **Hanya Admin**. Validasi penuh, hanya foto dilonggarkan                                             |

### Alur Pencatatan

| Tahap                        | Ketentuan                                                                                                                                                                                                                               |
| ---------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1. Seleksi fisik             | Barang diperiksa **manual** di luar sistem terlebih dahulu. Hanya barang berfungsi baik yang dicatat                                                                                                                                    |
| 2. Unggah invoice (opsional) | Gambar/PDF. OCR baca nama, deskripsi, nominal. OCR gagal → form kosong, isi manual                                                                                                                                                      |
| 3. Pemilahan item invoice    | Petugas pilih baris mana jadi aset — ongkir/pajak/jasa pasang dicatat sebagai biaya lain-lain, bukan aset                                                                                                                               |
| 4. Konfirmasi manual         | Hasil OCR **wajib** dikonfirmasi/diedit sebelum tersimpan. Tidak ada penyimpanan otomatis                                                                                                                                               |
| 5. Pengisian data            | Jenis Barang (dropdown), lokasi, divisi, merek, no. seri (boleh kosong), tanggal perolehan (**wajib lengkap**: tanggal, bulan, tahun _(diubah 16 Sep 2026)_), sumber perolehan, penanda Benda Sendiri/Wadah-Set, custom field. Umur ekonomis & Kelompok Pajak terisi otomatis dari kategori, dapat diubah |
| 6. Foto                      | Ikut saklar Wajib Foto kategori. Input massal: 1 foto untuk semua unit                                                                                                                                                                  |
| 7. Simpan draft (opsional)   | Pencatatan dapat digantung. Draft belum punya nomor aset/QR                                                                                                                                                                             |
| 8. Finalisasi                | Nomor aset terbit dari counter (row locking), QR dibuat, stiker dicetak. Status awal otomatis **"Baik"**                                                                                                                                |

### Perhitungan Nilai Perolehan

**Nilai Perolehan = Harga Barang + Biaya Lain-lain.** Biaya lain (ongkir, pemasangan) dicatat terpisah, dijumlahkan otomatis saat submit.

| Kasus                           | Perlakuan                                                                              |
| ------------------------------- | -------------------------------------------------------------------------------------- |
| Satu barang, ada biaya lain     | Seluruh biaya lain dibebankan pada barang tersebut                                     |
| Beberapa barang, ada biaya lain | Biaya lain **dibagi rata** ke seluruh barang                                           |
| Pembagian menghasilkan pecahan  | Sisa pembulatan dibebankan ke aset **pertama**, total tetap sama persis dengan invoice |

> Contoh: 3 kursi @Rp500.000 + ongkir Rp100.000 → Rp33.333,33/unit → dibulatkan: kursi pertama Rp33.334, dua lainnya Rp33.333 (BR-115, NFR-16).

### Sumber Perolehan

| Sumber    | Data Pendukung                                                       |
| --------- | -------------------------------------------------------------------- |
| Pembelian | Nomor nota, tanggal pembelian, Mitra (peran Supplier) — dari master  |
| Donasi    | Donatur — dari master Donatur, **boleh dikosongkan** (donasi anonim) |

### Mekanisme Draft

- Dapat disimpan setengah jalan (mis. nomor seri belum diketahui).
- **Belum** memiliki nomor aset/QR — draft batal tidak membuang nomor.
- Ditampilkan terpisah, **tidak** dihitung statistik, **tidak** masuk audit.
- Notifikasi bila menggantung >1 bulan (BR-123).

### Impor Excel

| Aspek       | Ketentuan                                                                                            |
| ----------- | ---------------------------------------------------------------------------------------------------- |
| Sifat       | Fitur **permanen**, bukan hanya migrasi awal                                                         |
| Wewenang    | Admin saja                                                                                           |
| Validasi    | Sama seperti input manual — Jenis Barang wajib master, tanggal wajib valid, kategori wajib terdaftar |
| Pelonggaran | **Dua saja** _(diubah 16 Sep 2026)_: (1) kewajiban foto — aset tanpa foto ditandai khusus; (2) tanggal perolehan boleh **tahun saja**, bulan dan tanggal boleh kosong |
| Baris gagal | Ditampilkan ke Admin + alasan, **tidak dipaksa masuk**                                               |

> Tanpa pembatasan ini, impor bisa jadi jalan pintas yang melewati seluruh pertahanan kualitas data — mengulang pola kerja lama.

### Catatan Operasional

- Nomor aset yang terbit namun batal dipakai jadi nomor kosong **permanen** (BR-12: tidak dipakai ulang). Pencegahan bersifat prosedural — hitung jumlah barang dulu sebelum pencatatan.
- Penempelan stiker QR: tanggung jawab Inventaris. Sistem tidak menyediakan penanda "sudah ditempel".

## FR-06 — QR Code

| Aspek        | QR Aset                                                    | QR Ruangan                       |
| ------------ | ---------------------------------------------------------- | -------------------------------- |
| Isi          | Nomor aset polos                                           | Link/URL ke halaman ruangan      |
| Alasan       | Terbaca alat pemindai apa pun, offline                     | Sekali scan buka halaman + aksi  |
| Bentuk fisik | Stiker cetak ±2×2cm, ditempel di aset                      | **Tidak dicetak**, dapat diunduh |
| Kegunaan     | Pemeliharaan, pemindahan, audit, penghapusan, lihat detail | Membuka halaman ruangan          |

QR Ruangan sengaja mengarah ke **halaman web**, bukan endpoint API — kamera ponsel yang scan umumnya membuka browser; endpoint publik berisiko dipanggil pihak tak berkepentingan; halaman web memungkinkan cek login lebih dulu.

Isi halaman QR ruangan: detail karakteristik, daftar aset, tombol aksi (tambah aset, pindahkan aset, mulai audit).

## Business Rules — Perolehan Aset (§3.3)

- **BR-109** — Status awal otomatis "Baik"; seleksi kondisi fisik **manual** sebelum input (berlaku juga aset donasi).
- **BR-110/111** — Input Massal: 1 pengisian → banyak record, boleh sebar ruangan beda, nomor tetap **berurutan** (counter hanya terikat kategori, sejak v9.0).
- **BR-157** _(v9.1)_ — Input Massal maks **100 unit**/submit.
- **BR-112** — Input massal: 1 foto untuk semua unit hasil.
- **BR-113** — Nomor Seri boleh kosong (sebagian aset memang tidak punya).
- **BR-114/115** — Nilai Perolehan = harga + biaya lain (dibagi rata; sisa pembulatan ke aset pertama).
- **BR-116** — File invoice disalin ke tiap aset hasil invoice tsb.
- **BR-117/118** — Hasil OCR mentah **tidak disimpan**; OCR gagal → form kosong diisi manual.
- **BR-119** — Tanggal Perolehan = **3 kolom terpisah** (tanggal/bulan/tahun); bulan kosong → dianggap Januari untuk pro-rata (BR-97). _(diubah 16 Sep 2026)_ Input aset baru (tunggal, massal, dari invoice) **wajib mengisi ketiganya**. Kolom boleh kosong hanya untuk impor Excel dan data lama hasil migrasi.
- **BR-120 / BR-173** _(diperjelas v9.4/v9.5)_ — Nomor aset pakai **tahun perolehan** saja; kosong/tidak masuk akal (def. persis BR-14) → tahun pencatatan. Konsekuensi diterima sadar: nomor **tidak dapat dibaca** sebagai penanda tahun perolehan (dua sebab beda hasilkan tahun sama). Laporan **wajib** baca kolom tanggal perolehan, **dilarang** menguraikan dari nomor.
- **BR-121** — Kewajiban foto ikut saklar kategori; aktif → tanpa foto **ditolak**.
- **BR-122/123** — Draft: belum ada nomor/QR, tidak masuk statistik/audit; notifikasi bila >1 bulan menggantung.
- **BR-124–126** — Impor Excel: fitur permanen, hanya Admin, validasi penuh kecuali foto; hasil impor tanpa foto ditandai khusus untuk pelengkapan via edit.
- **BR-127/128** — Mitra = gabungan Vendor+Supplier; hanya peran Vendor dapat sesi kerja/token — lihat [07-mitra-po-pemeliharaan.md](07-mitra-po-pemeliharaan.md).
- **BR-129** — Donatur = master data (nama, telepon, alamat), boleh kosong (anonim).

## Perubahan dari MRD v9.5

Dicatat 16 September 2026. Keputusan diambil pemilik proyek sebelum sesi 8 audit UI Blueprint, dan tercatat lengkap di `docs/design/AUDIT_UIB.md` §8. Baris yang berubah diberi tanda _(diubah 16 Sep 2026)_ di tempatnya. Perubahan yang sama tercatat di PRD-03 dan PRD-13.

| No | Bagian | Bunyi MRD v9.5 yang digantikan atau dilengkapi | Bunyi sekarang | Dasar keputusan |
| --- | --- | --- | --- | --- |
| 1 | BR-119 dan FR-05 tahap 5 (tanggal perolehan) | Tanggal perolehan disimpan tiga kolom terpisah "agar data lama yang hanya diketahui tahunnya tetap dapat dicatat"; tidak ada kewajiban isian lengkap | Penyimpanan tiga kolom tetap. Input aset baru wajib mengisi tanggal, bulan, dan tahun | H-24 (tanggal perolehan lengkap untuk input baru), menjawab temuan U-28 |
| 2 | NFR-02 (validasi input) | "Tahun Perolehan wajib date-picker/validasi rentang 1950–tahun berjalan" | Input baru: date-picker lengkap, 1 Januari 1950 sampai hari ini. Impor dan data lama: tahun 1950–tahun berjalan, bulan dan tanggal boleh kosong | H-24, dengan batas atas "hari ini" dipilih pemilik proyek 16 September 2026 |
| 3 | NFR-15 dan pelonggaran impor | "Seluruh ketentuan input manual tetap berlaku kecuali kewajiban foto" | Pengecualian kedua: kelengkapan tanggal perolehan (impor boleh tahun saja) | H-24 (impor Excel boleh tahun saja); pertentangan dengan integritas impor dilaporkan dan dikonfirmasi pemilik proyek 16 September 2026 |
