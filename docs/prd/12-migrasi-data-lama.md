# 12 — Migrasi Data Lama

[← Index](README.md) · Terkait: [00-overview.md](00-overview.md) (out of scope: sistem lama), [01-master-data-kategori-lokasi.md](01-master-data-kategori-lokasi.md) (BR-163)

## Sumber Migrasi Resmi

Berkas rekap inventaris Excel **"Rekap Data Inventaris per 11 April 2026"** ditetapkan sebagai **satu-satunya** sumber migrasi. Sistem lama `si.parokisaya.com` berada di luar lingkup migrasi otomatis dan **bukan** dependency migrasi utama.

Berkas pendamping `pemetaan_jenis_barang.csv` memuat seluruh 647 nama barang beserta kategori dan sub-kategorinya — dipakai sebagai lembar kerja validasi sekaligus tabel pemetaan migrasi.

## Checklist Cleansing Wajib Sebelum Impor

- [ ] **Deduplikasi ID** — 99 ID terduplikasi di sheet utama, 218 di sheet salinan kerja.
- [ ] **Normalisasi nama barang** ke master Jenis Barang — 647 nama unik setelah normalisasi (686 varian mentah). Pekerjaan cleansing terbesar.
- [ ] **Pemilahan manual baris bernama terlalu umum** (BR-163) — kursi (27), meja (46), lampu (47), rak (23), almari (16), lemari (5), salib (12), patung (4), jam (3); total ±190 baris. Tidak dapat diotomatiskan — barang harus dilihat langsung.
- [ ] **Perbaikan Tahun Perolehan tidak valid** ("214", "13", "2908", "20010", "0").
- [ ] **Pemetaan status lama → status resmi**, termasuk aset bercatatan "dihibahkan" → status resmi "Dihibahkan".
- [ ] **Konsolidasi 456 nilai unik** kolom Deskripsi Lokasi menjadi daftar ruangan resmi.
- [ ] **Pemisahan data teknis** di kolom deskripsi (IT: alamat IP, merek, arah sorot) ke custom field.
- [ ] **Pemindahan item menempel bangunan** dari daftar aset ke Karakteristik Ruangan — 73 nama/222 baris (14% data), terbesar lampu (±80 baris).
- [ ] **Penetapan penanda "Benda Sendiri / Wadah-Set"** untuk tiap aset lama.
- [ ] **Identifikasi aset lama berbentuk set** untuk dipecah menjadi induk + Item Anak Tipe B.
- [ ] **Kelompok Pajak & umur ekonomis per kategori** — sudah tersedia sebagai nilai seed; yang tersisa hanya validasi Bendahara.
- [ ] **Aset lama tanpa nilai perolehan** (±90% data) → nilai buku = residu; riwayat penyusutan mulai tahun migrasi tanpa isi mundur (BR-107, BR-166).
- [ ] **Exclude barang kategori dikecualikan** (143 nama/355 baris — BR-15, BR-16).

> **BR-159** — Baris dengan Lokasi rusak/tidak dapat dipulihkan meski sudah dicleansing manual **tetap dimigrasikan**, bukan dikecualikan — memakai Lokasi placeholder "Tidak Diketahui" per tenant + penanda khusus untuk pelengkapan lokasi belakangan. Ini menghindari pengulangan masalah "pencatatan terlewat" (akar masalah data lama).

## Daftar Periksa Sistem Lama (Action Item, Non-Blocking)

Temuan dari data: 1.633 dari 1.635 baris memiliki tautan ke halaman detail sistem lama, dengan `idBarang` sama persis dengan kolom ID Excel — menunjukkan kedua sistem memakai identitas yang sama. Dua kolom "Update per Juni 2023" dan "Update per 8 Desember 2023" kosong seluruhnya — pemutakhiran berkala yang direncanakan tampaknya tidak pernah berjalan. **Kesimpulan sementara**: sistem lama kemungkinan besar tampilan web atas data yang sama, bukan sumber data terpisah.

Pemeriksaan berikut dilakukan tim Paroki dan **tidak menghambat** pekerjaan lain. Temuan yang membuktikan adanya data di luar Excel diangkat sebagai permintaan perubahan tersendiri:

- [ ] Apakah halaman detail barang menampilkan **foto**? Bila ya, dapat diunduh massal?
- [ ] Apakah tersimpan **riwayat perubahan** (pemindahan, perbaikan, penghapusan) yang tidak ada di Excel?
- [ ] Apakah ada barang ber-ID yang **tidak muncul** di Excel — menandakan Excel bukan salinan lengkap?
- [ ] Apakah tersimpan **nominal, tanggal pembelian, atau data pemasok** yang lebih lengkap dari Excel?
- [ ] Siapa yang masih memegang **akses administratif**, dan apakah basis datanya dapat diekspor?

## Business Rules — Migrasi Data Lama (§3.13)

- **BR-159** — Lihat di atas (placeholder "Tidak Diketahui" dua tingkat: Lokasi Utama kode 99 + 1 Ruangan placeholder per tenant).
- **BR-174** _(baru v9.4)_ — Satuan Hitung, Wajib Foto, Perlu Jadwal Maintenance, definisi Custom Field: tersedia di L1 **dan** L2, pewarisan sama seperti BR-161 — sistem hanya punya **satu** aturan pewarisan kolom kategori. **Tidak disalin** ke aset (beda dari BR-171 — bukan dasar hitung keuangan).
- **BR-163** _(baru v9.2)_ — Baris migrasi/impor bernama terlalu umum **tidak boleh** langsung jadi 1 Jenis Barang — wajib dipilah manual atau ditahan di daftar tertunda. Untuk input harian di luar migrasi tetap berlaku BR-02 (himbauan).

## Action Items Lapangan (Non-Blocking, Seluruhnya)

Tidak ada Open Question tersisa (OQ-01 s/d OQ-21 semua **CLOSED**). Sembilan item berikut berjalan paralel tanpa menghambat implementasi:

1. Pembacaan ulang daftar kategori bersama Sie Sarpras/Inventaris sebelum seeding.
2. Finalisasi daftar & kode 2 digit ruangan.
3. Validasi Kelompok Pajak oleh Bendahara.
4. Daftar periksa sistem lama (lihat di atas).
5. Penetapan set Divisi Pengelola konkret untuk Paroki & Stasi (Kapel sudah jelas: Liturgi, Admin).
6. Penetapan pola interval Jadwal Pemeliharaan Aset (disarankan pakai ulang pola BR-35).
7. Seed Jenis Pekerjaan Pemeliharaan (dropdown master) + konfirmasi daftar awal Master Alasan Pemindahan.
8. _(v9.5)_ Seed daftar tertutup Satuan Hitung (BR-177) — turunkan dari data inventaris riil.
9. _(v9.5)_ Seed daftar kata kunci barang habis pakai (BR-178) — mulai dari kelompok BR-16: blanko, ATK, alat kebersihan.
