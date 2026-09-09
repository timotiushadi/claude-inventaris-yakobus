# ADR-0007: Konvensi Skema MySQL & Koreksi Asumsi Single-Database

- **Status**: Accepted
- **Terkait**: AD-03 (UUID), BR-08, BR-09, BR-01, BR-02, DD-02, DD-04, DD-27, DD-48, NFR-06, NFR-08, FR-21
- **Menutup**: isu D-01, D-02, D-06, D-07, D-08 pada [docs/architecture/database-schema.md](../architecture/database-schema.md) §7
- **Sumber**: Keputusan eksplisit user (6 September 2026), atas analisis skema 28 Agustus 2026
- **Sebelumnya**: [ADR-0001](0001-single-database-tenant-isolation.md) (single database), [ADR-0006](0006-mysql-database-engine.md) (MySQL)

## Context

ADR-0001 dan ADR-0006 mengubah dua fondasi sekaligus: multi-database menjadi satu
database, dan PostgreSQL menjadi MySQL. Keduanya diputuskan pada tingkat arsitektur,
tanpa menurunkan konsekuensinya ke tingkat skema.

Penelusuran skema (28 Agustus 2026) menemukan delapan titik di mana konsekuensi itu
belum terjawab. Lima di antaranya diputuskan di sini; tiga sisanya (D-03, D-04, D-05)
sengaja ditunda karena baru relevan pada Group K, F, dan L.

Tiga dari lima keputusan di bawah memblokir migration Phase 2, karena menyentuh
bentuk primary key, perilaku foreign key, dan collation seluruh kolom teks — ketiganya
mahal diubah setelah ada data.

## Decision

### 1. Primary key: UUIDv7 disimpan sebagai `CHAR(36)` _(menutup D-01)_

AD-03 mewajibkan UUID di seluruh tabel. InnoDB menyimpan tabel berurutan menurut
primary key (clustered index), sehingga UUIDv4 yang acak menyebabkan setiap INSERT
jatuh di posisi acak: halaman terpecah, indeks membengkak, tulis melambat seiring
tabel membesar. PostgreSQL tidak punya masalah ini karena heap-nya tidak clustered —
jadi persoalan ini lahir langsung dari ADR-0006.

**UUIDv7** terurut menurut waktu, sehingga INSERT selalu jatuh di ujung tabel dan
page split hilang. Disimpan `CHAR(36)`, bukan `BINARY(16)`: 20 byte per baris yang
dihemat tidak sebanding dengan hilangnya keterbacaan saat membaca query manual,
pesan error, dan isi tabel — sistem ini akan dirawat orang yang tidak menyentuhnya
setiap hari.

`BINARY(16)` boleh ditinjau ulang **hanya** bila ruang atau ukuran indeks terbukti
jadi masalah nyata pada data produksi, bukan sebagai optimasi awal.

### 2. Kolom `fiscal_year` diisi sejak awal, partisi ditunda _(menutup D-02)_

DD-04 dan NFR-08 meminta riwayat status aset dipartisi per tahun. MySQL memberlakukan
dua batasan yang tidak ada di PostgreSQL:

1. Setiap unique atau primary key pada tabel terpartisi **wajib memuat kolom partisi** —
   PK `id` saja tidak cukup, harus menjadi komposit.
2. **Foreign key tidak didukung sama sekali** pada tabel InnoDB terpartisi.

Mempartisi sekarang berarti membuang seluruh foreign key pada tabel riwayat terbesar,
demi performa yang belum dibutuhkan: 1.635 aset dengan beberapa perubahan status per
tahun tidak akan menyentuh batas performa dalam beberapa tahun ke depan.

Karena itu: **partisi ditunda, tetapi kolom `fiscal_year` wajib ada dan terisi sejak
baris pertama** pada `asset_status_histories`. Menambahkan kolom itu belakangan berarti
backfill seluruh tabel; menyediakannya sekarang membuat partisi bisa ditambahkan kapan
saja tanpa migrasi data.

Konsekuensi yang diterima sadar: NFR-08 belum terpenuhi secara harfiah hari ini.

### 3. Tabel counter wajib membawa `tenant_id` _(menutup D-06)_

`asset_number_counters` dan `po_number_counters` sebelumnya berada di Tenant DB,
sehingga "counter per kategori" (DD-27) dan "counter per jenis dan tahun" (DD-48)
**otomatis** berarti per tenant — dijamin oleh batas database, bukan oleh kolom.

ADR-0001 menghapus batas itu tanpa menyebutkan tabel counter. Akibatnya asumsi lama
hilang diam-diam: tanpa `tenant_id`, tenant SY dan AG berebut counter kategori yang
sama, dan nomor urut aset SY melompat setiap kali AG mencatat aset.

| Tabel                   | Unique key                               |
| ----------------------- | ---------------------------------------- |
| `asset_number_counters` | `UNIQUE (tenant_id, master_category_id)` |
| `po_number_counters`    | `UNIQUE (tenant_id, po_type, year)`      |

Keduanya diambil dengan `SELECT … FOR UPDATE` di dalam satu transaksi (DD-02, NFR-06).

Ini dicatat sebagai **koreksi**, bukan pilihan desain: rumusan lama sudah tidak berlaku
sejak ADR-0001, dan tanpa koreksi ini nomor aset akan salah dengan cara yang baru
ketahuan setelah data produksi masuk.

### 4. Perilaku foreign key _(menutup D-07)_

Master data tidak pernah dihapus permanen (BR-08) — hanya `is_active = 0` atau
`deleted_at`. Foreign key karena itu tidak akan pernah putus. Yang perlu ditetapkan
adalah perilaku saat penghapusan tetap terjadi.

| Aturan                   | Berlaku pada                                                                                     | Alasan                                                                                                                                    |
| ------------------------ | ------------------------------------------------------------------------------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------- |
| `ON DELETE RESTRICT`     | Seluruh FK ke tabel master                                                                       | BR-09 mewajibkan sistem menolak hapus status yang sedang dipakai. RESTRICT membuat database ikut menegakkannya, bukan hanya kode aplikasi |
| `ON DELETE CASCADE`      | Hanya tabel anak sejati: `role_permissions`, `asset_custom_field_values`, `purchase_order_items` | Barisnya tidak punya arti tanpa induknya                                                                                                  |
| **Tidak pernah CASCADE** | Dari `tenants` dan dari `users`                                                                  | Menghapus tenant tidak boleh menghapus asetnya; menghapus pengguna tidak boleh menghapus jejak transaksi dan tanda tangannya (FR-21)      |

### 5. Collation _(menutup D-08)_

Default database: `utf8mb4` / `utf8mb4_0900_ai_ci` — **case-insensitive dan
accent-insensitive**. Ini perubahan perilaku dari PostgreSQL, di mana "Kursi Misdinar"
dan "kursi misdinar" adalah dua nilai berbeda.

Perubahan ini **menguntungkan** dan dipilih sadar: data lama memuat 686 varian penulisan
untuk 647 nama barang unik, dan BR-01/BR-02 justru bertujuan mencegah varian semacam itu.
Unique index yang case-insensitive pada `master_items.name` menegakkan tujuan tersebut di
tingkat database.

Pengecualian: kolom yang **harus** dibandingkan persis diberi `COLLATE utf8mb4_bin`.
Yang sudah teridentifikasi: `work_sessions.token_hash`. Token yang cocok tanpa peduli
huruf besar-kecil adalah lubang keamanan, bukan kemudahan.

Aturan umum: setiap kolom berisi token, hash, atau tanda tangan kriptografis wajib
`utf8mb4_bin`. Kolom yang dibaca manusia memakai default.

## Consequences

- Migration Phase 2 tidak lagi terhalang: bentuk PK, perilaku FK, dan collation sudah
  ditetapkan. Ketujuh tabel Phase 2 boleh ditulis.
- Setiap tabel baru wajib mengikuti kelima aturan di atas tanpa perlu keputusan ulang.
- `asset_status_histories` wajib punya kolom `fiscal_year` sejak migration pertamanya,
  meski partisinya belum dipasang.
- Tabel counter tidak boleh dibuat tanpa `tenant_id`. Bila ada kode yang mengambil
  counter tanpa menyertakan tenant aktif, itu bug — bukan penyederhanaan.
- Bila nanti muncul kebutuhan `BINARY(16)`, partisi tabel riwayat, atau collation
  case-sensitive yang lebih luas, ketiganya perubahan yang menyentuh seluruh skema —
  tulis ADR baru, jangan diubah setempat.

## Yang TIDAK diputuskan di sini

Tiga isu sisa sengaja ditunda sampai group masing-masing dikerjakan:

| Isu  | Pokok soal                                                                                                                      | Ditunggu saat |
| ---- | ------------------------------------------------------------------------------------------------------------------------------- | ------------- |
| D-03 | MySQL tidak punya partial unique index, sedangkan DD-19 membutuhkannya untuk keunikan baris penyusutan                          | Group K       |
| D-04 | DD-50 menyimpan ruangan sebagai teks demi ketahanan lintas database — keadaan yang tidak mungkin terjadi lagi di bawah ADR-0001 | Group F       |
| D-05 | DD-52 mencatat penulisan lintas database, sedangkan lintas database sudah tidak ada                                             | Group L       |

Analisis dan pilihan penyelesaian ketiganya sudah tertulis di
[docs/architecture/database-schema.md](../architecture/database-schema.md) §7 —
tinggal diputuskan, tidak perlu dianalisis ulang.

## Referensi

- [docs/architecture/database-schema.md](../architecture/database-schema.md) — analisis lengkap D-01 s.d. D-08
- [ADR-0001](0001-single-database-tenant-isolation.md) — single database
- [ADR-0006](0006-mysql-database-engine.md) — MySQL sebagai database engine
