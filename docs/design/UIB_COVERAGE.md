# UIB_COVERAGE — Matriks Silang Cakupan Layar UI Blueprint

**Dibuat:** 10 September 2026 · **Sesi:** 1 dari 10 (penyiapan alat ukur) · **Status:** alat ukur, bukan hasil audit

**Pendeteksi baris dikoreksi 15 September 2026 (sesi 3).** Sebelumnya seluruh teks satu bagian
dipindai apa adanya, sehingga sebuah layar tertandai `✓` walau namanya hanya muncul di dalam
kalimat milik baris lain. Sekarang hanya sel yang **seluruhnya** berisi daftar ID yang dihitung.
Akibatnya `SCR-A06` berubah dari `✓` menjadi `R` di §7 dan menjadi kosong di §9.2 — lihat U-21
pada `docs/design/AUDIT_UIB.md`.

Sumber tunggal matriks ini: `docs/design/_source/UI_BLUEPRINT_v1_1_extracted.md`,
salinan verbatim `docs/requirement/UI_Blueprint_Inventaris_v9_5_UIB_v1_1.docx`
(sha256 `0ca540d22724a8f86a76952d1264059c36167b727b46eb5c4aa29ff924b06331`).
Matriks dibangkitkan secara mekanis dari berkas itu, bukan dibaca manual.

---

## Cara membaca

Matriks ini **hanya mencatat keberadaan**, bukan kebenaran. Sel terisi berarti layar itu
disebut di bagian tersebut — bukan berarti isinya benar, lengkap, atau konsisten.

| Tanda | Arti |
|---|---|
| `✓` | Disebut eksplisit dengan ID sendiri |
| `R` | Tercakup lewat rujukan rentang, mis. `SCR-A04–A07` — ID sendiri tidak muncul terpisah |
| `G` | Tercakup lewat rujukan kolektif, mis. "seluruh SCR-L" — ID sendiri tidak muncul terpisah |
| *(kosong)* | **Calon temuan.** Layar tidak ditemukan di bagian itu. Belum diverifikasi — bisa jadi memang lubang, bisa jadi disebut dengan cara lain yang tidak terbaca mesin |

> **Sel kosong bukan temuan.** Verifikasi menyusul di sesi 3–6 sesuai pembagian yang
> Anda setujui. Sampai diverifikasi, sel kosong tidak boleh dikutip sebagai lubang
> Blueprint di dokumen mana pun.

Tanda `R` dan `G` juga bukan temuan. Keduanya sah menurut dokumen; dicatat terpisah
semata agar sesi verifikasi tahu bahwa layar itu tidak punya baris sendiri.

---

## Matriks

### Grup A — Akses & Sesi

| ID | Nama Screen | §5 Inventory | §7 Akses Role | §8 Responsif | §9.2 State | §10.1 Traceability |
|---|---|:---:|:---:|:---:|:---:|:---:|
| `SCR-A01` | Login | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-A02` | Pemilihan Tenant | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-A03` | Tenant Switcher | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-A04` | Profil Pengguna | ✓ | R | ✓ |  | ✓ |
| `SCR-A05` | Ubah Kata Sandi | ✓ | R | ✓ |  | ✓ |
| `SCR-A06` | Tanpa Wewenang (403) | ✓ | R | ✓ |  | ✓ |
| `SCR-A07` | Tidak Ditemukan (404) | ✓ | R | ✓ |  | ✓ |

### Grup B — Dashboard

| ID | Nama Screen | §5 Inventory | §7 Akses Role | §8 Responsif | §9.2 State | §10.1 Traceability |
|---|---|:---:|:---:|:---:|:---:|:---:|
| `SCR-B01` | Dashboard Tenant Aktif | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-B02` | Tugas Saya | ✓ | ✓ | ✓ | ✓ | ✓ |

### Grup C — Aset

| ID | Nama Screen | §5 Inventory | §7 Akses Role | §8 Responsif | §9.2 State | §10.1 Traceability |
|---|---|:---:|:---:|:---:|:---:|:---:|
| `SCR-C01` | Daftar Aset | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-C02` | Daftar Draft Aset | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-C03` | Detail Aset | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-C04` | Catat Aset — Input Tunggal | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-C05` | Catat Aset — Input Massal | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-C06` | Impor Excel | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-C07` | Unggah Invoice & Hasil OCR | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-C08` | Pemilahan Item Invoice | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-C09` | Konfirmasi Finalisasi | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-C10` | Cetak Stiker QR | ✓ | ✓ | ✓ |  | ✓ |
| `SCR-C11` | Edit Aset | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-C12` | Item Anak Tipe A | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-C13` | Item Anak Tipe B | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-C14` | Riwayat Status Aset | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-C15` | Jadwal Pemeliharaan Aset | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-C16` | Ubah Status Aset | ✓ | ✓ | ✓ | ✓ | ✓ |

### Grup D — Scan QR

| ID | Nama Screen | §5 Inventory | §7 Akses Role | §8 Responsif | §9.2 State | §10.1 Traceability |
|---|---|:---:|:---:|:---:|:---:|:---:|
| `SCR-D01` | Pemindai QR Aset | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-D02` | Halaman QR Ruangan | ✓ | ✓ | ✓ | ✓ | ✓ |

### Grup E — Lokasi & Ruangan

| ID | Nama Screen | §5 Inventory | §7 Akses Role | §8 Responsif | §9.2 State | §10.1 Traceability |
|---|---|:---:|:---:|:---:|:---:|:---:|
| `SCR-E01` | Daftar Lokasi Utama | ✓ | ✓ | ✓ |  | ✓ |
| `SCR-E02` | Daftar Ruangan | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-E03` | Detail Ruangan | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-E04` | Form Ruangan | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-E05` | Kelola Karakteristik Ruangan | ✓ | ✓ | ✓ |  | ✓ |
| `SCR-E06` | Riwayat Perubahan Ruangan | ✓ | ✓ | ✓ |  | ✓ |
| `SCR-E07` | QR Ruangan | ✓ | ✓ | ✓ |  | ✓ |

### Grup F — Pemindahan

| ID | Nama Screen | §5 Inventory | §7 Akses Role | §8 Responsif | §9.2 State | §10.1 Traceability |
|---|---|:---:|:---:|:---:|:---:|:---:|
| `SCR-F01` | Riwayat Pemindahan | ✓ | ✓ | ✓ |  | ✓ |
| `SCR-F02` | Pemindahan Permanen | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-F03` | Pemindahan Massal | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-F04` | Catat Peminjaman | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-F05` | Daftar Peminjaman Aktif | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-F06` | Catat Pengembalian | ✓ | ✓ | ✓ |  | ✓ |
| `SCR-F07` | Pinjam Antar Tenant | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-F08` | Hibah Antar Tenant | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-F09` | Koreksi Pemindahan | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-F10` | Konfirmasi Pemindahan saat Periode Audit | ✓ | ✓ | ✓ |  | ✓ |

### Grup G — Pemeliharaan & Purchase Order

| ID | Nama Screen | §5 Inventory | §7 Akses Role | §8 Responsif | §9.2 State | §10.1 Traceability |
|---|---|:---:|:---:|:---:|:---:|:---:|
| `SCR-G01` | Rekomendasi Pemeliharaan Rutin | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-G02` | Catat Pemeliharaan Tanpa Vendor | ✓ | ✓ | ✓ |  | ✓ |
| `SCR-G03` | Daftar PO | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-G04` | Buat PO Rutin | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-G05` | Buat PO Insidental | ✓ | ✓ | ✓ |  | ✓ |
| `SCR-G06` | Detail PO | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-G07` | Cetak Purchase Order | ✓ | ✓ | ✓ |  | ✓ |
| `SCR-G08` | Unggah PO ber-TTD | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-G09` | Kelola Sesi Kerja Vendor | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-G10` | Usulan Status Vendor | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-G11` | Daftar Tindak Lanjut | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-G12` | Draft Konfirmasi Pemeliharaan | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-G13` | Pembayaran & Invoice PO | ✓ | ✓ | ✓ |  | ✓ |
| `SCR-G14` | Hasil Crosscheck Sesi Vendor | ✓ | ✓ | ✓ | ✓ | ✓ |

### Grup H — Portal Vendor (di luar shell utama)

| ID | Nama Screen | §5 Inventory | §7 Akses Role | §8 Responsif | §9.2 State | §10.1 Traceability |
|---|---|:---:|:---:|:---:|:---:|:---:|
| `SCR-H01` | Masuk via Token | ✓ |  | ✓ | R | R |
| `SCR-H02` | Ringkasan PO Vendor | ✓ |  | ✓ | R | R |
| `SCR-H03` | Scan QR Aset (Vendor) | ✓ |  | ✓ | R | R |
| `SCR-H04` | Form Pengerjaan Aset | ✓ |  | ✓ | R | R |
| `SCR-H05` | Usulkan Perubahan Status | ✓ |  | ✓ | R | R |
| `SCR-H06` | Kirim Hasil Sesi | ✓ |  | ✓ | R | R |
| `SCR-H07` | Sesi Berakhir | ✓ |  | ✓ | R | R |

### Grup I — Audit & Stock Opname

| ID | Nama Screen | §5 Inventory | §7 Akses Role | §8 Responsif | §9.2 State | §10.1 Traceability |
|---|---|:---:|:---:|:---:|:---:|:---:|
| `SCR-I01` | Daftar Periode Stock Opname | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-I02` | Buka Periode Stock Opname | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-I03` | Detail & Progres Periode | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-I04` | Daftar Sesi Audit Ruangan | ✓ | ✓ | ✓ |  | ✓ |
| `SCR-I05` | Sesi Audit Ruangan | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-I06` | Verifikasi Item Anak Tipe B | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-I07` | Verifikasi Item Anak Tipe A | ✓ | ✓ | ✓ |  | ✓ |
| `SCR-I08` | Verifikasi Karakteristik Ruangan | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-I09` | Tandai Aset Tidak Ditemukan | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-I10` | Tutup Sesi Ruangan | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-I11` | Daftar Temuan Audit | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-I12` | Detail & Tindak Temuan | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-I13` | Tutup Periode Stock Opname | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-I14` | BA Rekap Audit | ✓ | ✓ | ✓ |  | ✓ |
| `SCR-I15` | Aset Ditemukan di Ruangan Lain | ✓ | ✓ | ✓ |  | ✓ |

### Grup J — Penghapusan, Hibah & Penggantian

| ID | Nama Screen | §5 Inventory | §7 Akses Role | §8 Responsif | §9.2 State | §10.1 Traceability |
|---|---|:---:|:---:|:---:|:---:|:---:|
| `SCR-J01` | Catat Penghapusan | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-J02` | Daftar Proses Penghapusan | ✓ | ✓ | ✓ |  | ✓ |
| `SCR-J03` | Cetak BA Penghapusan | ✓ | ✓ | ✓ |  | ✓ |
| `SCR-J04` | Unggah BA Final | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-J05` | Penggantian Aset | ✓ | ✓ | ✓ |  | ✓ |
| `SCR-J06` | Pelepasan Komponen Tipe B | ✓ | ✓ | ✓ | ✓ | ✓ |

### Grup K — Penyusutan

| ID | Nama Screen | §5 Inventory | §7 Akses Role | §8 Responsif | §9.2 State | §10.1 Traceability |
|---|---|:---:|:---:|:---:|:---:|:---:|
| `SCR-K01` | Ringkasan Penyusutan | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-K02` | Riwayat Penyusutan Aset | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-K03` | Eksekusi Penyusutan Tahunan | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-K04` | Penerapan Ulang Klasifikasi Finansial | ✓ | ✓ | ✓ | ✓ | ✓ |

### Grup L — Master Data

| ID | Nama Screen | §5 Inventory | §7 Akses Role | §8 Responsif | §9.2 State | §10.1 Traceability |
|---|---|:---:|:---:|:---:|:---:|:---:|
| `SCR-L01` | Master Kategori (Pohon 3 Level) | ✓ | ✓ | G | ✓ | ✓ |
| `SCR-L02` | Form Kategori Induk | ✓ | ✓ | G | ✓ | ✓ |
| `SCR-L03` | Form Sub-kategori | ✓ | ✓ | G | ✓ | ✓ |
| `SCR-L04` | Form Jenis Barang | ✓ | ✓ | G | ✓ | ✓ |
| `SCR-L05` | Custom Field per Kategori | ✓ | ✓ | G |  | ✓ |
| `SCR-L06` | Master Satuan Hitung | ✓ | ✓ | G | ✓ | ✓ |
| `SCR-L07` | Master Status Aset | ✓ | ✓ | G | ✓ | ✓ |
| `SCR-L08` | Master Alasan Pemindahan | ✓ | ✓ | G |  | ✓ |
| `SCR-L09` | Master Mitra | ✓ | ✓ | G | ✓ | ✓ |
| `SCR-L10` | Master Donatur | ✓ | ✓ | G |  | ✓ |
| `SCR-L11` | Master Peminjam | ✓ | ✓ | G |  | ✓ |
| `SCR-L12` | Referensi Kelompok Pajak | ✓ | ✓ | G |  | ✓ |
| `SCR-L13` | Master Kata Kunci Barang Habis Pakai | ✓ | ✓ | G |  | ✓ |
| `SCR-L14` | Master Divisi Pengelola | ✓ | ✓ | G |  | ✓ |
| `SCR-L15` | Master Lokasi Utama | ✓ | ✓ | G |  | ✓ |

### Grup M — Pengguna & Akses

| ID | Nama Screen | §5 Inventory | §7 Akses Role | §8 Responsif | §9.2 State | §10.1 Traceability |
|---|---|:---:|:---:|:---:|:---:|:---:|
| `SCR-M01` | Daftar Pengguna | ✓ | R | G | ✓ | R |
| `SCR-M02` | Form Pengguna | ✓ | R | G |  | R |
| `SCR-M03` | Pemberian Role per Tenant | ✓ | R | G | ✓ | R |
| `SCR-M04` | Pencabutan Akses | ✓ | R | G | ✓ | R |
| `SCR-M05` | Detail Pengguna | ✓ | R | G |  | R |

### Grup N — Laporan, Dokumen & Notifikasi

| ID | Nama Screen | §5 Inventory | §7 Akses Role | §8 Responsif | §9.2 State | §10.1 Traceability |
|---|---|:---:|:---:|:---:|:---:|:---:|
| `SCR-N01` | Pusat Laporan & Dokumen | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-N02` | Penyusun Laporan | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-N03` | Pusat Notifikasi | ✓ | ✓ | ✓ | ✓ | ✓ |
| `SCR-N04` | Pengaturan Notifikasi | ✓ | ✓ | ✓ |  | ✓ |

---

## Rekapitulasi

### Jumlah layar per bagian

| Bagian | Eksplisit `✓` | Rentang `R` | Kolektif `G` | Terisi | Kosong (calon temuan) |
|---|---:|---:|---:|---:|---:|
| §5 Screen Inventory | 114 | 0 | 0 | 114 | 0 |
| §7 Akses Role | 98 | 9 | 0 | 107 | 7 |
| §8 Responsif | 94 | 0 | 20 | 114 | 0 |
| §9.2 State | 73 | 7 | 0 | 80 | 34 |
| §10.1 Traceability | 102 | 12 | 0 | 114 | 0 |

Total layar di §5: **114**.

### Daftar sel kosong per bagian

Daftar mentah untuk dipakai sesi verifikasi. Urutan mengikuti §5.

**§5 Screen Inventory** — 0 calon temuan

_(tidak ada)_

**§7 Akses Role** — 7 calon temuan

`SCR-H01`, `SCR-H02`, `SCR-H03`, `SCR-H04`, `SCR-H05`, `SCR-H06`, `SCR-H07`

**§8 Responsif** — 0 calon temuan

_(tidak ada)_

**§9.2 State** — 34 calon temuan

`SCR-A04`, `SCR-A05`, `SCR-A06`, `SCR-A07`, `SCR-C10`, `SCR-E01`, `SCR-E05`, `SCR-E06`, `SCR-E07`, `SCR-F01`, `SCR-F06`, `SCR-F10`, `SCR-G02`, `SCR-G05`, `SCR-G07`, `SCR-G13`, `SCR-I04`, `SCR-I07`, `SCR-I14`, `SCR-I15`, `SCR-J02`, `SCR-J03`, `SCR-J05`, `SCR-L05`, `SCR-L08`, `SCR-L10`, `SCR-L11`, `SCR-L12`, `SCR-L13`, `SCR-L14`, `SCR-L15`, `SCR-M02`, `SCR-M05`, `SCR-N04`

**§10.1 Traceability** — 0 calon temuan

_(tidak ada)_

### Layar dengan lebih dari satu sel kosong

| ID | Nama Screen | Bagian yang kosong | Jumlah |
|---|---|---|---:|
| — | — | — | — |

---

## Batasan alat ini

Yang **tidak** diperiksa matriks ini, dan karena itu tidak boleh disimpulkan darinya:

- Apakah isi baris di tiap bagian benar dan sejalan dengan MRD v9.5 / PRD / ADR.
- Apakah nama layar konsisten antar bagian (§5 menulis "Ubah Status Aset", §7 menulis "Ubah Status (di luar audit)" — perbedaan semacam ini tidak terdeteksi di sini).
- Apakah ada layar yang disebut di §7/§8/§9.2/§10.1 tetapi **tidak ada** di §5.
- Apakah rujukan `R` dan `G` menutup layar yang benar-benar dimaksud penulis.
- Apakah §6 User Flow, §9.3, §10.2, dan §10.3 memuat layar yang tidak terdaftar.
- Penyebutan ID di dalam kalimat (catatan AC di §7, catatan RP di §8, kolom State Khusus di §9.2) — sengaja tidak dihitung sebagai baris milik layar itu.

Cara membangkitkan ulang, dari akar repo:

```
python3 docs/design/_source/tools/uib_extract.py \
    docs/requirement/UI_Blueprint_Inventaris_v9_5_UIB_v1_1.docx \
    docs/design/_source/UI_BLUEPRINT_v1_1_extracted.md
python3 docs/design/_source/tools/uib_coverage.py
```

Matriks harus dibangkitkan ulang, bukan disunting tangan, bila salinan provenance berubah.

