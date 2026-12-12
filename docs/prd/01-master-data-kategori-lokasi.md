# 01 — Master Data: Kategori, Lokasi & Penomoran

[← Index](README.md) · Terkait: [02-master-status-aset.md](02-master-status-aset.md), architecture `docs/architecture/overview.md` (data placement Central/Tenant)

## FR-01 — Master Kategori (3 Level)

| Level               | Sifat                                                         |
| ------------------- | ------------------------------------------------------------- |
| L1 — Kategori Induk | Kode numerik 3 digit, kelipatan 10 (010, 020, …) — BR-162     |
| L2 — Sub-kategori   | Pengelompokan                                                 |
| L3 — Jenis Barang   | Dropdown saat input aset; wewenang tambah: Admin & Inventaris |

**Struktur final: 14 Kategori Induk, 25 Sub-kategori** (diturunkan dari 647 nama barang unik data riil, 100% terpetakan: 504 nama/1.180 baris jadi aset, 143 nama/355 baris dikecualikan, 0 tak terpetakan):

| Kode | Kategori Induk               | Sub-kategori                                                                                                 |
| ---- | ---------------------------- | ------------------------------------------------------------------------------------------------------------ |
| 010  | Furnitur                     | Kursi · Meja · Lemari/Rak & Penyimpanan · Tempat Tidur & Kasur                                               |
| 020  | Tekstil & Perlengkapan       | Tekstil Ruangan                                                                                              |
| 030  | Elektronik                   | Audio & Sound System · Visual & Proyeksi · Pendingin & Sirkulasi · Komputer & Peripheral · Telekomunikasi    |
| 040  | IT & Keamanan                | CCTV & Jaringan                                                                                              |
| 050  | Multimedia & Produksi        | Peralatan Produksi Konten                                                                                    |
| 060  | Alat Musik                   | Alat Musik Liturgi                                                                                           |
| 070  | Peralatan Liturgi            | Perlengkapan Altar & Ibadat · Dekorasi & Devosionalia · Buku Liturgi & Arsip Sakramen · Jubah & Kain Liturgi |
| 080  | Peralatan Kantor             | Perlengkapan Kantor & Ruang                                                                                  |
| 090  | Peralatan Dapur              | Peralatan Dapur & Rumah Tangga                                                                               |
| 100  | Alat Kesehatan & Keselamatan | Alat Keselamatan · Alat Kesehatan                                                                            |
| 110  | Alat Kerja & Taman           | Peralatan Kerja                                                                                              |
| 120  | Alat Olahraga                | Alat Olahraga                                                                                                |
| 130  | Kendaraan                    | Kendaraan & Alat Angkut                                                                                      |
| 140  | Bangunan & Instalasi         | Instalasi Listrik & Mekanikal                                                                                |

~~Slot kode di antara dua kode berurutan (mis. 011–019) dicadangkan untuk kategori baru tanpa merusak urutan (BR-162).~~ _(tidak berlaku sejak 24 Sep 2026 — kode wajib kelipatan 10 sesuai BR-162; kategori baru memakai kelipatan 10 berikutnya. Lihat Perubahan dari MRD v9.5 baris 1)_

> Daftar berstatus FINAL sebagai keputusan desain, namun wajib dibacakan ulang bersama Sie Sarpras/Inventaris sebelum seeding (action item lapangan, non-blocking — lihat [12-migrasi-data-lama.md](12-migrasi-data-lama.md)).

### Kolom Master Kategori

Tersedia di **L1 dan L2** (pewarisan: nilai Sub-kategori mengungguli Kategori Induk — BR-174):

| Kolom                                                | Catatan                                                                                                   |
| ---------------------------------------------------- | --------------------------------------------------------------------------------------------------------- |
| Kode Kategori (3 digit)                              | Hanya L1 (BR-03)                                                                                          |
| **Satuan Hitung**                                    | Dari daftar tertutup, bukan teks bebas (BR-177, DD-51)                                                    |
| Wajib Foto                                           | Saklar per kategori                                                                                       |
| Default Umur Ekonomis (jalur Pembukuan)              | **Disalin** ke aset saat dibuat, tidak dibaca ulang (BR-171) — lihat [08-penyusutan.md](08-penyusutan.md) |
| Default Kelompok Pajak (jalur Pajak)                 | Sama, disalin sekali (BR-171)                                                                             |
| Penanda Review Kelompok Pajak (`tax_group_reviewed`) | Ditinjau Bendahara                                                                                        |
| Perlu Jadwal Maintenance                             | Hanya **pengingat** — interval tetap di level aset (BR-168)                                               |
| Custom Field per Kategori                            | Lihat FR-02 di bawah                                                                                      |

### Barang yang Dikecualikan dari Aset

| Alasan                                            | Nama/Baris                     | Contoh                                       |
| ------------------------------------------------- | ------------------------------ | -------------------------------------------- |
| Menempel bangunan → Karakteristik Ruangan (BR-15) | 73 nama / 222 baris (14% data) | Lampu, wastafel, kloset, exhaust fan, gorden |
| Kebersihan & perlengkapan murah (BR-16)           | 21 nama / 65 baris             | Tempat sampah, gayung, ember                 |
| ATK kecil & aksesori (BR-16)                      | 32 nama / 51 baris             | Kalkulator, stapler, mouse, kabel            |
| Percetakan & habis pakai (BR-16)                  | 17 nama / 17 baris             | Blanko, kertas HVS, flashdisk                |

> Gorden diperlakukan sebagai Karakteristik Ruangan (BR-15), **bukan** aset kategori 020. Batas kategori 140 (Bangunan & Instalasi) terhadap BR-15 ditetapkan di level Jenis Barang saat seeding, bukan aturan terpisah.

## FR-02 — Custom Field Dinamis per Kategori

Admin definisikan field tambahan per kategori: nama field, tipe data (**Teks, Angka, Tanggal, Ya/Tidak, Pilihan** — _baru 24 Sep 2026_), wajib/opsional, urutan tampil. Field Kategori Induk dan Sub-kategori **digabung**; bila namanya sama, versi Sub-kategori yang dipakai _(baru 24 Sep 2026)_. Form input aset otomatis menampilkan field sesuai kategori terpilih. Contoh: CCTV → Alamat IP, Arah Sorot; Kendaraan → Plat Nomor, Nomor Rangka; Jubah Liturgi → Warna, Bahan.

_(baru 24 Sep 2026)_ Custom Field yang sudah dipakai aset **tidak dapat dibuang dan tipe datanya terkunci**; nama, urutan, dan wajib/opsional tetap boleh diubah. Nama field unik per kategori (huruf besar/kecil diabaikan).

## FR-03 — Master Lokasi & Modul Ruangan

| Tingkat              | Sifat                                                                           |
| -------------------- | ------------------------------------------------------------------------------- |
| Lokasi Utama         | Pengelompokan saja — **tanpa** karakteristik/foto/QR. Kode 2 digit kelipatan 10 |
| Sub-lokasi (Ruangan) | Entitas berdata: nomor resmi, karakteristik, foto, QR code, riwayat perubahan. Kode 2 digit dibangkitkan sistem berurutan mulai 01 (saran awal; boleh diubah petugas, unik per Lokasi Utama) _(diubah dari kelipatan 10 pada 12 Desember 2026, issue #346)_ |

**Kode Lokasi Utama final**:

| Kode | Lokasi Utama                                      | Tenant |
| ---- | ------------------------------------------------- | ------ |
| 10   | Sekretariat                                       | SY     |
| 20   | Balai Paroki                                      | SY     |
| 30   | Gereja                                            | SY     |
| 40   | Pastoran                                          | SY     |
| 50   | Outdoor                                           | SY     |
| 60   | Menganti                                          | AG     |
| 70   | Kapel John Paul II                                | JP     |
| 99   | **Tidak Diketahui** (placeholder migrasi, BR-159) | semua  |

Deret kode bersifat global lintas tenant — tiap tenant hanya memakai subset miliknya.

**Karakteristik Ruangan**: bebas per ruangan (Nama + Jumlah + Satuan + Keterangan). Contoh Ruang Podcast: 2 titik Lampu Downlight, Ukuran 4x3, 1 unit Pintu Sliding. Wewenang kelola: Admin, Inventaris, Sie Sarpras. Riwayat perubahan dicatat **lengkap** termasuk perubahan nama (BR-22).

> **Action item lapangan (non-blocking)**: finalisasi daftar & kode 2 digit ruangan — tidak menghambat implementasi karena kode ruangan tidak dipakai di nomor aset sejak v9.0.

## FR-04 — Penomoran

| Objek               | Format                                       | Contoh               |
| ------------------- | -------------------------------------------- | -------------------- |
| Nomor Aset          | `[TENANT]-[KATEGORI]-[URUT 6 digit]-[TAHUN]` | `SY-070-000015-2026` |
| Nomor Ruangan       | `[TENANT]-[LOKASI UTAMA]-[SUB-LOKASI]`       | `SY-30-10`           |
| Nomor PO Rutin      | `[TENANT]/PO/R/[URUT 4 digit]/[TAHUN]`       | `SY/PO/R/0001/2026`  |
| Nomor PO Insidental | `[TENANT]/PO/I/[URUT 4 digit]/[TAHUN]`       | `SY/PO/I/0001/2026`  |

(Detail format PO: lihat [07-mitra-po-pemeliharaan.md](07-mitra-po-pemeliharaan.md).)

- Kode lokasi **tidak** ada di nomor aset (dihapus v9.0 — lokasi bisa berubah, nomor tidak boleh; BR-130).
- Segmen **[TAHUN]** = tahun perolehan; jatuh ke tahun pencatatan bila kosong/tidak masuk akal (BR-173, definisi "tidak masuk akal" = BR-14). **Tidak pernah** dibaca ulang sebagai indikator tahun perolehan — laporan wajib baca kolom tanggal perolehan (BR-119), bukan uraikan dari nomor. Koreksi tahun perolehan **tidak** mengubah nomor (permanen — BR-12).
- Counter: per **kategori** saja, tidak reset, penguncian baris (BR-12, BR-13, DD-02, DD-27).

## Business Rules — Master Data & Penamaan (§3.1)

- **BR-01** — Nama aset **tidak boleh** teks bebas; wajib dari master Jenis Barang (L3). Keterangan tambahan boleh teks bebas terpisah.
- **BR-02** — Nama Jenis Barang sebaiknya spesifik (bukan "Kursi" saja). **Himbauan**, bukan validasi ketat. _(Pelengkap 24 Sep 2026: nama persis sama — abaikan huruf besar dan spasi — dalam tenant dan sub-kategori yang sama ditolak; nama mirip hanya peringatan.)_
- **BR-03** — Kode kategori 3 digit hanya di Kategori Induk (L1).
- **BR-04** — Kategori Pengerjaan Vendor: teks bebas + wajib autocomplete dari entri lama.
- **BR-05** — Nama Item Anak: teks bebas per aset (bukan master) — lihat [06-item-anak-penanda-aset.md](06-item-anak-penanda-aset.md).
- **BR-06** — Jenis Pekerjaan Pemeliharaan: wajib dropdown master.
- ~~**BR-07**~~ — **DICABUT v9.5**. Digantikan **BR-177**.
- **BR-177** _(baru v9.5)_ — Satuan Hitung **wajib dipilih dari daftar tertutup** dikelola Admin (DD-51), bukan diketik bebas. Melekat di L1/L2 dengan pewarisan BR-174. Menutup satu-satunya pertentangan lama antara BR-07 dan NFR-01.
- **BR-08** — Master data **tidak pernah** dihapus permanen: `is_active=false` (nonaktif) + `deleted_at` (dibuang, data lama tetap terbaca).
- **BR-09** — Sistem **menolak** hapus status yang sedang dipakai; ubah nama tetap boleh.
- **BR-10** — Jenis Barang per tenant, rekap tidak digabung lintas tenant.
- **BR-162** — Kategori Induk: kode 3 digit kelipatan 10. Lokasi Utama: kode 2 digit kelipatan 10. Kode **99** Lokasi Utama = placeholder "Tidak Diketahui" (BR-159).

## Business Rules — Aset & Penomoran (§3.2)

- **BR-11** — Nomor unik per **unit fisik**, bukan per batch (10 kursi = 10 nomor).
- **BR-12** — Nomor urut (**6 digit**) unik per **kategori**, tidak pernah reset, tidak lagi terikat lokasi (sejak v9.0).
- **BR-13** — Sumber: tabel counter terpisah (1 counter/kategori) dengan **row locking**.
- **BR-14** — Tanggal Perolehan: **1 Jan 1950 ≤ tanggal ≤ hari ini**. Ini **satu-satunya** definisi "tahun tidak masuk akal" di seluruh sistem, berlaku di validasi input **dan** penerbitan nomor aset (BR-173).
- **BR-15** — Barang menempel bangunan (wastafel, kloset, keran, lampu) **bukan** aset → Karakteristik Ruangan.
- **BR-16** — Percetakan/blanko/ATK kecil/alat kebersihan murah **tidak** dicatat sebagai aset. Ditegakkan via **BR-178**.
- **BR-178** _(baru v9.5)_ — Sistem beri **peringatan lunak** (bukan larangan) bila nama Jenis Barang cocok kata kunci habis pakai — berlaku di input tunggal & impor massal (dirangkum per file, tidak menghentikan proses). Keputusan akhir tetap manusia. Daftar kata kunci: seed awal, dapat ditambah Admin.
  _(klarifikasi 24 Sep 2026)_ Nama Jenis Barang yang **persis sama** (huruf besar/kecil dan spasi diabaikan) dalam satu Sub-kategori satu tenant **ditolak**; nama yang **mirip** (sama setelah dibersihkan, atau selisih huruf kecil) hanya diberi peringatan, dicek di seluruh Sub-kategori tenant itu. Rumus ambangnya di ROADMAP §20A keputusan 3.3b-B.
- **BR-17** — Field "Mobilitas" (Permanen/Mobile) dari sistem lama **tidak dipakai**.

## Perubahan dari MRD v9.5

Dicatat 24 September 2026 saat perencanaan checkpoint 3.3 (`docs/ROADMAP.md` §20A). Baris yang berubah diberi tanda _(baru/tidak berlaku 24 Sep 2026)_ di tempatnya.

| No | Bagian | Bunyi MRD v9.5 | Bunyi sekarang | Dasar keputusan |
| --- | --- | --- | --- | --- |
| 1 | FR-01 kode Kategori Induk | "Kelipatan 10 (BR-162)" sekaligus "slot 011–019 dicadangkan untuk kategori baru" | Wajib kelipatan 10 (010–990); kalimat slot tidak berlaku | 3.3-A1, konflik C16 |
| 2 | FR-02 tipe data custom field | Tidak dienumerasi | Teks, Angka, Tanggal, Ya/Tidak, Pilihan | 3.3-B |
| 3 | FR-02 / BR-174 custom field Induk dan Sub | "Definisi Sub-kategori mengungguli Induk" | Digabung; nama sama → versi Sub | 3.3-C1 |
| 4 | BR-02 / Blueprint SCR-L04 pemeriksaan kemiripan | Tidak menyebut cara | Nama persis sama ditolak, nama mirip peringatan | 3.3-D1 |

## Referensi Data Model

Peta letak entitas (Central vs Tenant DB) dan detail kolom (DD-01 dst) untuk `master_categories`, `locations`, `master_units`: lihat `docs/architecture/overview.md`.
