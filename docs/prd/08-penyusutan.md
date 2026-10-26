# 08 — Penyusutan Nilai Aset

[← Index](README.md) · Terkait: [01-master-data-kategori-lokasi.md](01-master-data-kategori-lokasi.md) (default kategori), [02-master-status-aset.md](02-master-status-aset.md), [07-mitra-po-pemeliharaan.md](07-mitra-po-pemeliharaan.md) (kapitalisasi biaya)

## FR-17 — Penyusutan Nilai Aset

Melayani tiga kebutuhan: pelaporan nilai aset gereja (Bendahara), pelaporan ke Keuskupan, kesiapan pelaporan pajak.

### Dua Jalur Perhitungan Paralel

| Aspek              | Jalur Pembukuan                                     | Jalur Pajak                                          |
| ------------------ | --------------------------------------------------- | ---------------------------------------------------- |
| Tujuan             | Laporan nilai aset gereja & Keuskupan               | Kesiapan pelaporan pajak                             |
| Metode             | Garis Lurus                                         | Garis Lurus                                          |
| Dasar masa manfaat | Umur ekonomis (default kategori, override per aset) | Kelompok Pajak (default kategori, override per aset) |
| Nilai residu       | **Rp 1** (nilai memorandum)                         | **Rp 0**                                             |
| Frekuensi          | Tahunan                                             | Tahunan                                              |
| Tahun pertama      | Pro-rata bulanan                                    | Pro-rata bulanan                                     |

Kedua jalur dihitung atas aset yang sama, disimpan sebagai **baris terpisah** pada riwayat penyusutan.

### Nilai Seed per Kategori Induk

Mengisi `default_useful_life_years` (Pembukuan) & `default_tax_group` (Pajak) saat seeding (BR-156):

| Kode | Kategori Induk               | Umur Ekonomis | Kelompok Pajak | Dasar Pertimbangan             |
| ---- | ---------------------------- | ------------- | -------------- | ------------------------------ |
| 010  | Furnitur                     | 5 th          | I              | Furnitur non-permanen          |
| 020  | Tekstil & Perlengkapan       | 3 th          | I              | Masa pakai pendek              |
| 030  | Elektronik                   | 5 th          | II             | Elektronik besar & pendingin   |
| 040  | IT & Keamanan                | 5 th          | I              | Perangkat elektronik ringan    |
| 050  | Multimedia & Produksi        | 4 th          | I              | Elektronik ringan, cepat usang |
| 060  | Alat Musik                   | 8 th          | II             | Instrumen berumur panjang      |
| 070  | Peralatan Liturgi            | 10 th         | II             | Umumnya logam/bahan awet       |
| 080  | Peralatan Kantor             | 5 th          | I              | Perlengkapan kantor ringan     |
| 090  | Peralatan Dapur              | 5 th          | II             | Peralatan elektronik besar     |
| 100  | Alat Kesehatan & Keselamatan | 5 th          | I              | Peralatan ringan               |
| 110  | Alat Kerja & Taman           | 5 th          | I              | Peralatan ringan               |
| 120  | Alat Olahraga                | 5 th          | I              | Peralatan ringan               |
| 130  | Kendaraan                    | 8 th          | II             | Kendaraan bermotor             |
| 140  | Bangunan & Instalasi         | 16 th         | III            | Instalasi tetap berskala besar |

**Pengecualian sub-kategori**: **Komputer & Peripheral** (di bawah 030 Elektronik) → **Kelompok I** (bukan II) — masa manfaat 4 tahun, beda dari AC/elektronik besar induknya.

> Referensi umum Kelompok Pajak: I=4th, II=8th, III=16th, IV=20th.
>
> ⚠️ **Wajib divalidasi Bendahara.** Pemetaan disusun dari tabel referensi & sifat fisik barang, **bukan** oleh penasihat pajak. Ketentuan perpajakan dapat berubah. `tax_group_reviewed` (DD-41) menandai kategori yang telah ditinjau — nilai default tetap dipakai perhitungan walau belum direview (BR-156).

**Prioritas nilai berlaku**: Override per aset > Sub-kategori > Kategori Induk (BR-106, BR-161).

### Alur Perhitungan

| Tahap                  | Ketentuan                                                                                                                                                                         |
| ---------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1. Penentuan kelayakan | Nilai perolehan **0 atau kosong/tidak diketahui** → **sama**: tidak disusutkan, tidak ada baris penyusutan, nilai buku = residu per jalur langsung, tanpa riwayat mundur (BR-166) |
| 2. Penentuan dasar     | Jalur pembukuan: umur ekonomis. Jalur pajak: masa manfaat Kelompok Pajak                                                                                                          |
| 3. Tahun pertama       | Pro-rata bulanan sesuai bulan perolehan                                                                                                                                           |
| 4. Eksekusi            | **Awal tahun berikutnya**, atas tahun buku yang baru berakhir (kalender Jan–Des). Dijalankan sebagai **pekerjaan terjadwal**; lihat Pelaksanaan Penyusutan Tahunan _(diubah 16 Sep 2026)_ |
| 5. Penyimpanan         | Dua baris riwayat (pembukuan & pajak): tahun buku, nilai awal, jumlah penyusutan, nilai akhir, masa manfaat berlaku                                                               |
| 6. Pembaruan cache     | Nilai buku tabel aset diperbarui **seketika** saat nilai perolehan/masa manfaat/kelompok pajak berubah — tidak menunggu job tahunan                                               |

### Pelaksanaan Penyusutan Tahunan _(baru 16 Sep 2026)_

- Penyusutan tahunan berjalan sebagai **pekerjaan terjadwal** di awal tahun, bukan menunggu seseorang menekan tombol.
- Tombol **Jalankan manual** tersedia sebagai cadangan, bila pekerjaan terjadwal gagal atau perlu diulang. Wewenang: **Admin dan Bendahara** (lihat [10-multi-tenant-user-akses.md](10-multi-tenant-user-akses.md)).
- Layar eksekusi terutama berfungsi sebagai **pemantauan**: kapan eksekusi terakhir berjalan, berapa aset terhitung, berapa dilewati, dan apa yang gagal.

### Perlakuan Kasus Khusus

| Kasus                                           | Perlakuan                                                                                      |
| ----------------------------------------------- | ---------------------------------------------------------------------------------------------- |
| Nilai perolehan dikoreksi (mis. salah baca OCR) | **Baris penyesuaian baru**. Riwayat lama tidak ditimpa                                         |
| Masa manfaat diubah di tengah pakai             | Sama — baris penyesuaian baru                                                                  |
| Status "Dalam Proses Penghapusan"               | **Tetap disusutkan** selama BA berjalan                                                        |
| Aset dihapus                                    | Baris penghentian: sisa nilai buku, tanggal, nomor BA                                          |
| Nilai buku capai residu                         | Muncul di laporan pasif. **Tidak** memicu proses otomatis apa pun                              |
| Migrasi tanpa nilai perolehan                   | Nilai buku = residu per jalur (BR-166); riwayat mulai tahun migrasi. Berlaku ±90% data migrasi |
| Bernilai tapi tanpa tahun                       | Disusutkan dari tahun pencatatan, bulan ikut BR-119 (BR-176)                                   |

### Penerapan Ulang Klasifikasi Finansial (BR-172)

Klasifikasi finansial (umur ekonomis + kelompok pajak) diselesaikan **sekali** saat aset dibuat, lalu **disalin** ke aset (BR-171) — mengubah default kategori **tidak** retroaktif ke aset lama. Perubahan hanya via tindakan ini:

- Wewenang: **Admin**.
- Lingkup: maks **1 sub-kategori** per pelaksanaan, dengan **preview** jumlah aset terdampak sebelum dijalankan.
- Aset ber-override manual **dilewati** — override selalu menang.
- Hasil = **baris penyesuaian** (via BR-102), tidak pernah menimpa riwayat.
- Tiap pelaksanaan dicatat pelaku & waktu; Bendahara diberi tahu (informatif, bukan approval).
- Hanya dapat dijalankan bila aset menyimpan **penanda asal nilai** (DD-49 — "dari default kategori" vs "override manual").

## Business Rules — Penyusutan (§3.10)

- **BR-53** — Metode Garis Lurus, dihitung **tahunan**. Berlaku kedua jalur.
- **BR-54** — Biaya pemeliharaan/Item Anak **tidak** tambah nilai buku, **kecuali** memenuhi BR-150.
- **BR-95** — Dua perhitungan paralel atas aset sama: Pembukuan & Pajak, disimpan baris terpisah.
- **BR-96** — Residu Pembukuan **Rp 1** (memorandum, agar aset habis masa manfaat tetap tercatat). Residu Pajak **Rp 0**.
- **BR-97** — Tahun pertama pro-rata bulanan sesuai bulan perolehan.
- **BR-98** — Eksekusi di **awal tahun berikutnya**, menghitung tahun buku yang baru berakhir. Tahun buku: kalender **Januari–Desember**. Dijalankan terjadwal, dengan tombol manual Admin/Bendahara sebagai cadangan _(baru 16 Sep 2026)_.
- ~~**BR-99**~~ — DILEBUR ke **BR-166** (v9.3).
- **BR-100/BR-107** — Kini merujuk **BR-166** (aturan tunggal, v9.3).
- **BR-166** _(baru v9.3, aturan tunggal)_ — Nilai perolehan 0 **maupun** kosong/tidak diketahui: **sama** — nilai buku = residu per jalur, **tidak** hasilkan baris penyusutan, **tidak** diisi mundur. Nilai perolehan asli tetap tersimpan apa adanya (tidak diubah jadi 1). Konsekuensi disengaja: aset ini bernilai buku lebih besar dari nilai perolehannya (fungsi nilai memorandum, bukan kekeliruan). Tetap terbitkan baris penghentian saat dihapus.
- **BR-101** — Nilai perolehan asli tetap disimpan permanen walau nilai buku = residu.
- **BR-102** — Koreksi nilai/masa manfaat **tidak** menimpa riwayat — sistem buat **baris penyesuaian baru**, riwayat lama tetap.
- **BR-103/104** — "Dalam Proses Penghapusan" tetap disusutkan selama BA berjalan. Aset dihapus → baris penghentian (sisa nilai buku, tanggal, no. BA).
- **BR-105** — Cache nilai buku **wajib dihitung ulang seketika** saat nilai perolehan/masa manfaat/kelompok pajak berubah — tidak menunggu eksekusi tahunan.
- **BR-106** _(diperluas v9.2, diperjelas v9.4)_ — Kelompok Pajak: default per kategori, dapat di-override per aset. Prioritas: Override > Sub-kategori > Kategori Induk (BR-161). Diselesaikan **sekali** saat aset dibuat & disalin (BR-171) — sesudahnya aset tidak pernah baca ulang master kategori.
- **BR-108** — Nilai buku = residu → hanya laporan pasif, **tidak** memicu proses otomatis (tidak memicu usulan penghapusan/penilaian ulang).
- **BR-161** _(baru v9.2, diperjelas v9.4)_ — `default_tax_group` & `default_useful_life_years` tersedia di L1 **dan** L2. Nilai Sub-kategori (bila diisi) mengungguli Induk. Override per aset tetap mengungguli keduanya. Penyelesaian urutan **sekali jalan** saat aset dibuat (BR-171).
- **BR-171** _(baru v9.4)_ — Nilai umur ekonomis & Kelompok Pajak ditetapkan dengan menyelesaikan prioritas BR-106/BR-161 **satu kali** saat aset dibuat, lalu **disalin** ke aset. Nilai perolehan asli tetap tak tersentuh (BR-101). Konsekuensi disengaja: mengubah default master kategori **tidak** berpengaruh ke aset lama — hanya aset baru sesudahnya. Perubahan atas aset lama hanya via BR-172.
- **BR-172** _(baru v9.4)_ — Penerapan Ulang Klasifikasi Finansial (lihat detail di atas).
- **BR-176** _(baru v9.4)_ — Aset bernilai namun tanpa tahun perolehan → mulai disusutkan dari tahun pencatatan, bulan ikut BR-119.
- **BR-150** _(baru v9.1)_ — Biaya pemeliharaan **≥75% Nilai Perolehan asli** → dikapitalisasi sebagai baris penyesuaian nilai perolehan (mekanisme BR-102), bukan Pengeluaran murni. Di bawah threshold tetap BR-54 standar. _(Catatan 26 Okt 2026, checkpoint 6.3a, G-197, G-242: kapitalisasi ini TIDAK dikerjakan di Fase 6 -- biaya catatan pemeliharaan (`asset_maintenances.cost`) hanya disimpan; mekanisme penyesuaian nilai perolehan menunggu Fase 9. `MaintenanceCapitalizationGuardTest` gagal begitu tabel `asset_depreciations` ada, supaya BR-150/DD-35 diputuskan sengaja.)_
- **BR-156** _(baru v9.1, diperluas v9.2)_ — Seed/tambah kategori: sistem otomatis isi `default_tax_group` dari tabel nilai seed sebagai nilai sementara. Bendahara wajib review & koreksi; nilai default tetap dipakai perhitungan walau belum direview.

## Perubahan dari MRD v9.5

Dicatat 16 September 2026. Keputusan diambil pemilik proyek, dan tercatat lengkap di `docs/design/AUDIT_UIB.md` (blok temuan U-61 dan §8). Baris yang berubah diberi tanda _(baru/diubah 16 Sep 2026)_ di tempatnya.

| No | Bagian | Bunyi MRD v9.5 yang digantikan atau dilengkapi | Bunyi sekarang | Dasar keputusan |
| --- | --- | --- | --- | --- |
| 1 | FR-17 tahap 4 dan BR-98 (cara eksekusi) | "Eksekusi di awal tahun berikutnya", tanpa menyatakan terjadwal atau manual | Pekerjaan terjadwal, dengan tombol Jalankan manual sebagai cadangan dan layar eksekusi sebagai layar pemantauan | D-9 (penyusutan tahunan menjadi pekerjaan terjadwal, keputusan 15 September 2026), menjawab temuan U-61 |
| 2 | Wewenang tombol Jalankan manual | Section 8 tidak punya baris untuk menjalankan penyusutan | Admin dan Bendahara | H-51 (wewenang tombol Jalankan manual), menjawab temuan U-61 |
