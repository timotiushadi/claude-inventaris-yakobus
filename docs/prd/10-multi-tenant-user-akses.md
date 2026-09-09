# 10 — Multi-Tenant, Pengguna & Hak Akses

[← Index](README.md) · Terkait: [00-overview.md](00-overview.md) (ruang lingkup tenant), semua modul lain (matriks kewenangan berlaku lintas modul)

## FR-21 — Pengelolaan Pengguna, Role & Akses

### Prinsip

Hak akses atas sebuah tenant lahir **hanya** dari baris pemberian role yang eksplisit (BR-167). Tidak ada pewarisan dari hierarki tenant, tidak ada role otomatis berlaku di tenant lain.

### Alur Pembuatan Pengguna

| Tahap                          | Keterangan                                                                                |
| ------------------------------ | ----------------------------------------------------------------------------------------- |
| 1. Admin buat akun             | Nama, email, status aktif. Akun baru **belum** punya akses tenant mana pun                |
| 2. Admin beri role per tenant  | 1 baris per pasangan pengguna–tenant–role. Butuh kerja di 3 tenant → 3 baris terpisah     |
| 3. Pengguna masuk              | Sistem tampilkan daftar tenant tempat ia punya role                                       |
| 4. Pengguna pilih tenant aktif | 1 sesi = 1 tenant aktif. Seluruh data & aksi mengikuti tenant tsb                         |
| 5. Pindah tenant               | Aksi **sadar** pengguna. Tidak pernah otomatis; tidak ada tampilan gabungan lintas tenant |

### Pencabutan

| Tindakan         | Akibat                                                                                            |
| ---------------- | ------------------------------------------------------------------------------------------------- |
| Cabut satu role  | Akses ke tenant tsb hilang. Tenant lain tidak terpengaruh                                         |
| Nonaktifkan akun | Seluruh akses hilang sekaligus. Akun **tidak dihapus** (jejak riwayat tetap terbaca)              |
| Hapus pengguna   | **Tidak tersedia** — pengguna yang pernah bertransaksi/menandatangani wajib tetap terbaca namanya |

### Batasan

- Role tersedia: 7 role (lihat matriks di bawah). Penambahan role baru **di luar lingkup**.
- Vendor tidak punya akun/role — akses via token per PO (lihat [07-mitra-po-pemeliharaan.md](07-mitra-po-pemeliharaan.md)).
- Kelola pengguna & role: wewenang **Admin**. Master Mitra: pembatasan tambahan BR-152 (Admin tenant SY saja).

## Matriks Kewenangan (Berlaku dalam Lingkup Satu Tenant Aktif)

> Seluruh baris di bawah ini berlaku **dalam lingkup satu tenant aktif** — tidak ada kewenangan yang menembus batas tenant secara otomatis (BR-167).

| Aksi                                           | Admin | Inventaris | Sarpras | Bendahara | Sekretariat | Romo | Auditor |
| ---------------------------------------------- | :---: | :--------: | :-----: | :-------: | :---------: | :--: | :-----: |
| Input & edit aset                              |   ✓   |     ✓      |    ✓    |     –     |      –      |  –   |    –    |
| Tambah master Jenis Barang                     |   ✓   |     ✓      |    –    |     –     |      –      |  –   |    –    |
| Input massal / draft aset                      |   ✓   |     ✓      |    ✓    |     –     |      –      |  –   |    –    |
| Impor Excel                                    |   ✓   |     –      |    –    |     –     |      –      |  –   |    –    |
| Kelola master Mitra _(khusus Admin tenant SY)_ |   ✓   |     –      |    –    |     –     |      –      |  –   |    –    |
| Kelola master Donatur                          |   ✓   |     –      |    –    |     –     |      –      |  –   |    –    |
| Terapkan ulang klasifikasi finansial (BR-172)  |   ✓   |     –      |    –    |     –     |      –      |  –   |    –    |
| Kelola karakteristik ruangan                   |   ✓   |     ✓      |    ✓    |     –     |      –      |  –   |    –    |
| Kelola Item Anak (Tipe A & B)                  |   ✓   |     ✓      |    ✓    |     –     |      –      |  –   |    –    |
| Pemindahan aset (permanen & massal)            |   ✓   |     ✓      |    ✓    |     –     |      –      |  –   |    –    |
| Catat peminjaman & pengembalian                |   ✓   |     ✓      |    ✓    |     –     |      –      |  –   |    –    |
| Hibah antar tenant                             |   ✓   |     ✓      |    –    |     –     |      –      |  –   |    –    |
| TTD BA Hibah Antar Tenant                      |   –   |     ✓      |    ✓    |     –     |      –      |  ✓   |    –    |
| Catat pemeliharaan tanpa vendor                |   ✓   |     ✓      |    ✓    |     –     |      –      |  –   |    –    |
| Buat PO (rutin & insidental)                   |   ✓   |     ✓      |    ✓    |     –     |      –      |  –   |    –    |
| TTD PO (fisik)                                 |   –   |     –      |    ✓    |     –     |      –      |  ✓   |    –    |
| Upload PO ber-TTD                              |   ✓   |     ✓      |    –    |     –     |      –      |  –   |    –    |
| Buka sesi kerja vendor                         |   –   |     ✓      |    –    |     –     |      –      |  –   |    –    |
| Setujui usulan status vendor                   |   –   |     ✓      |    –    |     –     |      –      |  –   |    –    |
| Kelola Daftar Tindak Lanjut                    |   –   |     ✓      |    –    |     –     |      –      |  –   |    –    |
| Buka Periode Stock Opname                      |   ✓   |     ✓      |    –    |     –     |      –      |  –   |    –    |
| Jalankan sesi audit                            |   ✓   |     ✓      |    –    |     –     |      –      |  –   |    ✓    |
| Ubah status aset **saat** audit                |   ✓   |     ✓      |    –    |     –     |      –      |  –   |    ✓    |
| Ubah status aset **di luar** audit             |   ✓   |     ✓      |    ✓    |     –     |      –      |  –   |    –    |
| Tindak & tutup Temuan Audit                    |   –   |     ✓      |    –    |     –     |      –      |  –   |    –    |
| Tutup Periode Stock Opname                     |   ✓   |     ✓      |    –    |     –     |      –      |  –   |    –    |
| TTD BA Rekap Audit                             |   –   |     ✓      |    –    |     –     |      –      |  ✓   |    ✓    |
| Catat penghapusan (BA draft)                   |   ✓   |     ✓      |    –    |     –     |      –      |  –   |    –    |
| TTD BA Penghapusan                             |   –   |     ✓      |    ✓    |     –     |      –      |  ✓   |    –    |
| Upload BA final                                |   ✓   |     ✓      |    –    |     –     |      –      |  –   |    –    |
| Penggantian aset                               |   ✓   |     ✓      |    ✓    |     –     |      –      |  –   |    –    |
| Scan QR (aksi operasional)                     |   ✓   |     ✓      |    ✓    |     –     |      –      |  –   |    ✓    |
| Lihat Dashboard                                |   ✓   |     ✓      |    ✓    |     ✓     |      ✓      |  ✓   |    ✓    |
| Export Laporan                                 |   ✓   |     ✓      |    ✓    |     ✓     |      ✓      |  ✓   |    ✓    |
| Kelola master lain                             |   ✓   |     –      |    –    |     –     |      –      |  –   |    –    |
| Kelola user & role                             |   ✓   |     –      |    –    |     –     |      –      |  –   |    –    |

> **Auditor** (sejak v6.0): dapat ubah status aset **saat** audit, scan QR operasional, TTD BA Rekap Audit. **Tetap tidak boleh**: edit field aset lain, ubah karakteristik ruangan, buka periode, tutup temuan.

## Akses Vendor (Bukan Role Sistem)

| Vendor DAPAT                            | Vendor TIDAK DAPAT                     |
| --------------------------------------- | -------------------------------------- |
| Membuka PO terkait sesi kerjanya        | Membuka sesi kerja sendiri             |
| Scan QR aset yang terdaftar di PO       | Mengakses aset di luar PO terkait      |
| Mengisi data pemeliharaan & waktu       | Mengubah status aset secara langsung   |
| Mengunggah foto sebelum & sesudah       | Melihat data aset/tenant lain          |
| Mengusulkan perubahan status aset induk | Mengusulkan perubahan status Item Anak |

## Business Rules — Multi-Tenant (§3.12)

- **BR-59** _(direvisi v9.3)_ — Pengguna Paroki (SY) **dapat diberi** role di tenant Stasi/Kapel untuk melihat & beraksi (input, edit, pemindahan, pemeliharaan, audit, approve BA). Hak ini **tidak otomatis** — wajib baris eksplisit `user_tenant_roles` (BR-167). Rumusan lama yang terbaca seolah hak melekat pada tenant induk **tidak berlaku**.
- **BR-60** — Stasi/Kapel **tidak** dapat melihat data tenant lain maupun tenant di atasnya.
- **BR-61** — Format penomoran & struktur kategori seragam lintas tenant; pembeda hanya kode tenant.
- **BR-62** — Divisi Pengelola: Paroki & Stasi set lengkap sama; Kapel hanya 2 divisi (Liturgi, Admin).
- **BR-151** _(baru v9.1)_ — Visibilitas Master Donatur ikut pola BR-59/60: SY lihat semua donatur lintas tenant; Stasi/Kapel hanya donatur yang tercatat pernah menyumbang ke tenant mereka sendiri.
- **BR-167** _(baru v9.3)_ — Hak akses tenant lahir **hanya** dari baris eksplisit `user_tenant_roles`. **Tidak ada** pewarisan dari hierarki tenant — berlaku seragam untuk seluruh role tanpa kecuali. Satu sesi = satu tenant aktif; seluruh query di-scope ke tenant aktif; pindah tenant = aksi sadar. Konsekuensi: **tidak tersedia** dashboard/laporan agregat lintas tenant dalam satu tampilan — "laporan gabungan" berarti JOIN tabel tenant dengan Central, **bukan** agregasi antar tenant.
- **BR-152** _(baru v9.1)_ — Kelola Master Mitra terbatas pada **Admin tenant Paroki (SY)**. Admin Stasi/Kapel tidak dapat tambah/ubah/nonaktifkan Mitra; permintaan Mitra baru diajukan ke Admin Paroki.
- **BR-175, BR-179–181** — Aturan data induk bersama (penulisan lintas tenant, Buku Perpindahan) — lihat `docs/architecture/overview.md` dan [docs/adr/0001-single-database-tenant-isolation.md](../adr/0001-single-database-tenant-isolation.md) (mekanisme gerbang tulis lama, superseded, diarsipkan di [docs/adr/0005-central-db-write-gateway.md](../adr/0005-central-db-write-gateway.md)).
