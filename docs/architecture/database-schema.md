# Database Schema & Relasi — Sistem Inventaris Aset

**Status:** Draft untuk review · 28 Agustus 2026
**Fase:** Phase 2 — Group A+B (bagian §6 siap-migrasi; §7 dan setelahnya masih desain di atas kertas)

Dokumen ini **belum** menghasilkan migration untuk modul Group C ke atas. Bagian Group C+ ada di sini supaya keputusan Phase 2 tidak menyulitkan modul berikutnya — bukan izin untuk mengimplementasikannya.

## Sumber & Wewenang

| Sumber                                                      | Perannya di dokumen ini                                             |
| ----------------------------------------------------------- | ------------------------------------------------------------------- |
| [ADR-0001](../adr/0001-single-database-tenant-isolation.md) | Single database, isolasi via `tenant_id`                            |
| [ADR-0002](../adr/0002-one-role-per-tenant.md)              | `UNIQUE(user_id, tenant_id)` pada `user_tenant_roles`               |
| [ADR-0003](../adr/0003-laravel-native-tenant-rbac.md)       | Rantai `user_tenant_roles → roles → role_permissions → permissions` |
| [ADR-0006](../adr/0006-mysql-database-engine.md)            | MySQL 8.4 / InnoDB                                                  |
| MRD v9.5 §7.1–7.2 (DD-01…DD-52)                             | Keputusan entitas — **§7.3 skema v2.0 bukan rujukan**               |
| `docs/prd/01`…`13`                                          | Detail kolom, business rule, validasi                               |
| AD-03 (MRD v9.5)                                            | Primary key UUID di seluruh tabel                                   |

---

## 1. Prinsip Skema

### 1.1 Satu database, dua kelas tabel

ADR-0001 menghapus batas Central DB vs Tenant DB. Yang tersisa adalah pembedaan **logis**, bukan fisik:

| Kelas                                  | Ciri                                                        | Contoh                                                                                            |
| -------------------------------------- | ----------------------------------------------------------- | ------------------------------------------------------------------------------------------------- |
| **Tabel bersama** (dulu "Central")     | Tanpa kolom `tenant_id`. Isinya wajib seragam lintas tenant | `master_categories`, `master_statuses`, `master_units`, `mitra`, `donors`, `roles`, `permissions` |
| **Tabel bertenant** (dulu "Tenant DB") | Wajib kolom `tenant_id`, wajib lewat global scope           | `assets`, `locations`, `master_items`, `purchase_orders`, seluruh tabel transaksi/riwayat/audit   |

> **Konsekuensi paling mudah terlewat.** Tabel yang dulu hidup di Tenant DB mendapat isolasinya dari koneksi database. Sekarang isolasi itu hilang, jadi **setiap** tabel bertenant wajib punya `tenant_id` yang eksplisit — termasuk tabel yang dulu tidak perlu memikirkannya, seperti `asset_number_counters` dan `po_number_counters` (lihat §8, Isu D-06).

### 1.2 Primary key

AD-03: UUID di seluruh tabel. Di MySQL/InnoDB ini punya biaya yang tidak ada di PostgreSQL — lihat §8, Isu **D-01**. Rekomendasi: **UUIDv7** (terurut waktu), disimpan `CHAR(36)`.

### 1.3 Soft delete dua lapis (DD-05, BR-08)

Seluruh tabel **master** wajib punya keduanya, dan artinya berbeda:

| Kolom                         | Arti                                              | Akibat                                                   |
| ----------------------------- | ------------------------------------------------- | -------------------------------------------------------- |
| `is_active` (boolean)         | Dinonaktifkan — tidak muncul sebagai pilihan baru | Data lama tetap tampil normal                            |
| `deleted_at` (timestamp null) | Dibuang                                           | Baris tersembunyi dari daftar, relasi lama tetap terbaca |

Tabel **transaksi/riwayat** tidak punya keduanya — append-only (BR-20).

### 1.4 Append-only (BR-18…BR-22)

Tabel master menyimpan **kondisi terkini saja**. Setiap perubahan lokasi, status, atau nilai buku wajib lewat baris baru di tabel transaksi. Koreksi = **baris pembatalan/penyesuaian**, tidak pernah `UPDATE` atau `DELETE` (BR-143, BR-102, NFR-13).

Tabel append-only tidak boleh punya endpoint update/delete sama sekali (S-04 UI Blueprint).

### 1.5 Konvensi kolom

| Aspek        | Ketentuan                                                        |
| ------------ | ---------------------------------------------------------------- |
| Nama tabel   | `snake_case`, jamak, Inggris — mengikuti nama di MRD §7.1        |
| PK           | `id` CHAR(36) UUIDv7                                             |
| FK           | `<entitas>_id`                                                   |
| Uang         | `DECIMAL(18,2)` — **tidak pernah** FLOAT/DOUBLE                  |
| Path berkas  | `VARCHAR(512)`, path relatif (DD-06, NFR-07)                     |
| Boolean      | `TINYINT(1)`                                                     |
| Jejak pelaku | `created_by`, `updated_by` → `users.id`                          |
| Charset      | `utf8mb4` / `utf8mb4_0900_ai_ci`                                 |
| Timestamp    | `created_at`, `updated_at`; tabel append-only cukup `created_at` |

---

## 2. ERD — A. Identitas, Tenant & Akses (Phase 2)

```mermaid
erDiagram
    tenants ||--o{ user_tenant_roles : "diberikan pada"
    users ||--o{ user_tenant_roles : "memegang"
    roles ||--o{ user_tenant_roles : "dipakai"
    roles ||--o{ role_permissions : "punya"
    permissions ||--o{ role_permissions : "diberikan ke"
    users ||--o{ user_tenant_role_events : "subjek"
    tenants ||--o{ user_tenant_role_events : "lingkup"
    users ||--o{ user_tenant_role_events : "pelaku"

    tenants {
        char36 id PK
        varchar code UK "SY, JP, AG"
        varchar name
        enum type "paroki|kapel|stasi"
        varchar color_token "warna identitas K-03"
        tinyint is_active
        timestamp deleted_at
    }
    users {
        char36 id PK
        varchar name
        varchar email UK
        varchar password
        tinyint is_active "nonaktifkan akun, FR-21"
        timestamp deleted_at "hapus user TIDAK tersedia"
    }
    roles {
        char36 id PK
        varchar code UK "admin|inventaris|sarpras|bendahara|sekretariat|romo|auditor"
        varchar name
        tinyint is_system "7 role bawaan, tidak bisa dihapus"
    }
    permissions {
        char36 id PK
        varchar code UK "asset.view, audit.execute, po.upload-signed"
        varchar group_name
        varchar description
    }
    role_permissions {
        char36 role_id PK
        char36 permission_id PK
    }
    user_tenant_roles {
        char36 id PK
        char36 user_id FK "UNIQUE bersama tenant_id"
        char36 tenant_id FK
        char36 role_id FK
        timestamp granted_at
        char36 granted_by FK
    }
    user_tenant_role_events {
        char36 id PK
        char36 user_id FK
        char36 tenant_id FK
        char36 role_id FK
        enum event "granted|revoked|reactivated|role_changed"
        char36 actor_id FK
        timestamp created_at
    }
```

**Aturan yang mengikat di sini:**

| Aturan                                  | Wujud di skema                                                                                                                                     |
| --------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------- |
| ADR-0002 — satu role per tenant         | `UNIQUE(user_id, tenant_id)` pada `user_tenant_roles`                                                                                              |
| BR-167 — tidak ada pewarisan tenant     | Tidak ada FK `tenants.parent_id`. Hierarki Paroki→Stasi/Kapel **tidak** ada di skema akses                                                         |
| FR-21 — hapus pengguna tidak tersedia   | Tidak ada endpoint destroy; `deleted_at` hanya untuk keadaan luar biasa                                                                            |
| ADR-0003 — riwayat role                 | `user_tenant_role_events` append-only; re-grant mengaktifkan kembali baris `user_tenant_roles` yang sama, sehingga riwayat harus di tabel terpisah |
| ADR-0003 — ability domain, bukan screen | `permissions.code` berisi kapabilitas (`asset.view`), **bukan** ID screen (`SCR-C01`)                                                              |
| Kapabilitas lihat per modul _(baru 16 Sep 2026)_         | Lima belas baris `*.view` di `permissions` menjadi sumber nilai baca-saja dan tersembunyi di menu (PRD-10 § Kapabilitas Lihat per Modul)            |

---

## 3. ERD — B. Master Data

```mermaid
erDiagram
    master_categories ||--o{ master_categories : "L1 induk dari L2"
    master_categories ||--o{ category_custom_fields : "mendefinisikan"
    master_units ||--o{ master_categories : "satuan hitung"
    master_categories ||--o{ master_items : "L3 di bawah L2"
    tenants ||--o{ master_items : "milik"
    tenants ||--o{ locations : "milik"
    locations ||--o{ locations : "Lokasi Utama induk Ruangan"
    locations ||--o{ location_characteristics : "punya"
    locations ||--o{ location_characteristic_histories : "riwayat"
    tenants ||--o{ divisions : "milik"
    tenants ||--o{ borrowers : "milik"
    tenants ||--o{ master_transfer_reasons : "milik"
    tenants ||--o{ master_work_types : "milik"
```

| Tabel                               | Kelas                      | Kolom kunci                                                                                                                                                                                                  | Dasar                               |
| ----------------------------------- | -------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ----------------------------------- |
| `master_categories`                 | Bersama                    | `parent_id` (self, NULL=L1), `code` CHAR(3) hanya L1, `level` 1\|2, `master_unit_id`, `requires_photo`, `default_useful_life_years`, `default_tax_group`, `tax_group_reviewed`, `needs_maintenance_schedule` | BR-03, BR-162, BR-174, DD-17, DD-41 |
| `category_custom_fields`            | Bersama                    | `master_category_id`, `name`, `data_type`, `is_required`, `sort_order`                                                                                                                                       | FR-02, DD-03                        |
| `master_units`                      | Bersama                    | `code`, `name` — daftar tertutup                                                                                                                                                                             | BR-177, DD-51                       |
| `master_statuses`                   | Bersama                    | `name`, **`dihitung_aset_aktif`**, **`wajib_diaudit`**, **`mengunci_transaksi`** (3× NOT NULL), `is_system`                                                                                                  | BR-164, BR-165, DD-46               |
| `mitra`                             | Bersama                    | `name`, `role_flag` (supplier\|vendor\|keduanya), `work_category`, `bank_account`, `pic_*`, `phone` null _(6.6c; tabel nyata `partners`)_, `address`                                                                                                        | DD-20, BR-127, BR-152               |
| `donors`                            | Bersama                    | `name`, `phone` null, `address` null                                                                                                                                                                         | DD-21, BR-129                       |
| `notification_settings` _(diubah 16 Sep 2026)_         | **Bertenant**              | `tenant_id`, jenis notifikasi, `recipients` (utama, tembusan, pengingat). Konfigurasi kanal/provider (`channel`, `config`) dipisah dan tetap terpusat; bentuknya diputuskan Fase 10 | NFR-10, DD-43, PRD-10 |
| `master_items`                      | **Bertenant**              | `tenant_id`, `master_category_id` (L2), `name`                                                                                                                                                               | BR-10, L3                           |
| `locations`                         | **Bertenant**              | `tenant_id`, `parent_id` (self), `level` (utama\|ruangan), `code`, `room_number`, `photo_path`, `qr_url`                                                                                                     | FR-03, BR-162                       |
| `location_characteristics`          | **Bertenant**              | `location_id`, `name`, `quantity`, `unit`, `notes`                                                                                                                                                           | BR-15, DD-09                        |
| `location_characteristic_histories` | **Bertenant, append-only** | `location_id` (Ruangan, bukan `location_characteristic_id` -- koreksi 3.7, lihat catatan di bawah), `before_json`, `after_json`, `changed_by`, `created_at`                                                  | BR-22, DD-09                        |
| `divisions`                         | **Bertenant**              | `tenant_id`, `name`                                                                                                                                                                                          | BR-62                               |
| `borrowers`                         | **Bertenant**              | `tenant_id`, `name`, `institution`, `phone`, `address` (semua wajib); **Diwujudkan 5.5a:** `internal_tenant_id` (lihat §5.6)                                                                                                    | BR-148, DD-30, DD-40                |
| `master_transfer_reasons`           | **Bertenant**              | `tenant_id`, `name`                                                                                                                                                                                          | BR-141, DD-31                       |
| `master_work_types`                 | **Bertenant**              | `tenant_id`, `name`                                                                                                                                                                                          | BR-06                               |

> **Catatan pewarisan (BR-174, BR-161).** `master_unit_id`, `requires_photo`, `needs_maintenance_schedule`, `default_useful_life_years`, `default_tax_group` ada di baris L1 **dan** L2. Nilai L2 yang terisi mengungguli L1. Sistem hanya punya **satu** aturan pewarisan kolom kategori — jangan buat aturan kedua.

> **Catatan `locations.code`.** Deret kode Lokasi Utama bersifat **global lintas tenant** (10 Sekretariat SY, 60 Menganti AG, 70 Kapel JP, 99 placeholder untuk semua). Jadi `UNIQUE(code)` untuk baris level Utama — bukan `UNIQUE(tenant_id, code)`. Kode 99 dipakai bersama semua tenant, sehingga placeholder Ruangan di bawahnya tetap per tenant (DD-44).

> **Koreksi `location_characteristic_histories` (checkpoint 3.7).** Rancangan awal menempelkan riwayat ke satu baris `location_characteristic_id`. Itu tidak bisa menampung BR-22 ("...termasuk perubahan penamaan") — ganti nama Ruangan tidak punya baris karakteristik untuk ditempeli — dan tidak cocok dengan SCR-E05 (satu tombol Simpan menghasilkan satu baris riwayat untuk seluruh tabel karakteristik, bukan per baris). FK diganti ke `location_id` (Ruangan); `before_json`/`after_json` merekam potret lengkap (seluruh karakteristik + nama), bukan satu baris karakteristik saja. Dikonfirmasi ke pemilik proyek 25 September 2026.

---

## 4. ERD — C. Aset & Turunannya

```mermaid
erDiagram
    tenants ||--o{ assets : "milik"
    master_items ||--o{ assets : "jenis barang L3"
    master_categories ||--o{ assets : "kategori tersalin"
    locations ||--o{ assets : "ruangan saat ini"
    divisions ||--o{ assets : "divisi pengelola"
    master_statuses ||--o{ assets : "status terkini"
    mitra ||--o{ assets : "supplier pembelian"
    donors ||--o{ assets : "donatur"
    assets ||--o| assets : "penggantian / hibah antar tenant"

    assets ||--o{ asset_custom_field_values : "nilai custom field"
    category_custom_fields ||--o{ asset_custom_field_values : "definisi"
    assets ||--o{ asset_status_histories : "riwayat status"
    assets ||--o{ asset_child_items : "item anak A & B"
    asset_child_items ||--o{ asset_child_item_histories : "riwayat"
    assets ||--o| asset_maintenance_schedules : "jadwal pemeliharaan"
    assets ||--o{ asset_photos : "foto"
    assets ||--o{ asset_sticker_prints : "riwayat cetak stiker"

    asset_number_counters }o--|| master_categories : "counter per kategori"
    asset_drafts }o--|| tenants : "belum bernomor"
    import_batches }o--|| tenants : "riwayat impor"
```

### 4.1 `assets` — tabel inti

| Kelompok              | Kolom                                                                                                                               | Dasar                     |
| --------------------- | ----------------------------------------------------------------------------------------------------------------------------------- | ------------------------- |
| Identitas             | `id`, `tenant_id`, `asset_number` (`SY-070-000015-2026`), `master_item_id`, `master_category_id`, `name_note` (teks bebas terpisah), `brand` (merek), `model_type` (tipe/model, boleh kosong; G-13, 26 Sep 2026), `serial_number` (boleh kosong) | BR-01, BR-11, FR-04, BR-113 |
| Penempatan            | `location_id` (ruangan), `division_id` (wajib)                                                                                      | BR-19, BR-140             |
| Kondisi               | `master_status_id`, `is_on_loan` (penanda terpisah dari status)                                                                     | DD-33, BR-132             |
| Bentuk                | `unit_type` (benda_sendiri \| wadah_set)                                                                                            | BR-73, DD-12              |
| Tanggal perolehan     | **`acquired_day`, `acquired_month`, `acquired_year`** — tiga kolom, bukan satu DATE                                                 | **DD-23**, BR-119         |
| Nilai                 | `purchase_price`, `other_costs`, `acquisition_value` (jumlah), `book_value_accounting`, `book_value_tax`                            | DD-18, DD-24, BR-114/115  |
| Klasifikasi finansial | `useful_life_years`, `tax_group`, **`useful_life_source`**, **`tax_group_source`** (default_kategori \| override_manual)            | **DD-49**, BR-171, BR-172 |
| Pembelian             | `acquisition_source` (string(30): pembelian \| donasi \| hibah_antar_tenant; enum PHP `AcquisitionSource`, G-81, 5.6b), `invoice_number`, `invoice_path`, `purchase_date`, `mitra_id`, `donor_id`                               | DD-21, DD-22              |
| Penaut                | `replaced_by_asset_id`, `origin_asset_number` (teks, aset asal tenant lain)                                                         | BR-29, **DD-32**, BR-145  |
| Penanda migrasi       | `imported_without_photo`, `location_needs_verification`                                                                             | DD-26, **DD-44**          |
| Jejak                 | `created_by`, `updated_by`, `created_at`, `updated_at`                                                                              | —                         |

**Index yang wajib ada:**

```sql
UNIQUE (asset_number)
INDEX  (tenant_id, master_status_id)
INDEX  (tenant_id, location_id)
INDEX  (tenant_id, master_category_id)
INDEX  (tenant_id, is_on_loan)
```

> **`brand`, `serial_number`, dan `division_id` wajib (checkpoint 4.1).** Merek dan nomor seri adalah isian tetap wizard (PRD-03 langkah 5, SCR-C04), bukan custom field; dulu tertinggal dari daftar kolom ini. Divisi Pengelola wajib diisi. Keduanya diputuskan pemilik proyek 25 September 2026. `master_category_id` menunjuk Kategori Induk (level 1), keputusan G-4 di ROADMAP §20B.

> **`master_category_id` sengaja disalin ke `assets`** meski bisa diturunkan lewat `master_item_id → master_categories`. Alasannya nomor aset memuat kode kategori dan bersifat permanen (BR-12/BR-130) — kategori aset **tidak boleh** ikut berubah bila Jenis Barang dipetakan ulang di kemudian hari.

> **`useful_life_years` dan `tax_group` juga sengaja disalin** dari kategori, sekali saat aset dibuat (BR-171). Aset **tidak pernah** membaca ulang master kategori. Tanpa `*_source`, BR-172 (Penerapan Ulang Klasifikasi Finansial) mustahil dijalankan — sistem tidak bisa membedakan angka warisan default dari angka yang sengaja diketik petugas (DD-49).

### 4.2 Tabel pendukung aset

| Tabel                         | Kolom kunci                                                                                                                                                                                                         | Dasar                                                 |
| ----------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------- |
| `asset_custom_field_values`   | `tenant_id`, `asset_id`, `category_custom_field_id`, `value`                                                                                                                                                                     | DD-03                                                 |
| `asset_photos`                | `tenant_id`, `asset_id`, `path`, `is_primary`                                                                                                                                                                                    | NFR-03, DD-06                                         |
| `asset_sticker_prints`        | `tenant_id`, `asset_id`, `printed_by`, `size_cm` (3–5), `created_at` (tanpa `updated_at`)                                                                                                                                       | FR-06, BR-130, G-15                                   |
| `asset_status_histories`      | `tenant_id`, `asset_id`, `from_status_id`, `to_status_id`, `source_type`+`source_id` (transaksi pemicu), `note`, `fiscal_year`, `changed_by`, `created_at` (tanpa `updated_at`)                                       | BR-20, BR-21, **DD-04** (partisi per tahun — lihat Isu D-02) |
| `asset_child_items`           | `tenant_id`, `asset_id`, `type` (A\|B), `name`, `is_active`; **Tipe A**: `interval_type` (`day`\|`week`\|`month`\|`year`\|`fixed_monthly`\|`fixed_yearly`\|`once`), `interval_value` (1–100), `interval_basis` (`due`\|`paid`), `anchor_day`, `anchor_month`, `due_date`, `paid_date`, `next_due_date`; **Tipe B** (logika di 4.5b): `quantity`, `master_unit_id`, `master_status_id`; `created_by`, `updated_by`, timestamps | **DD-07**, BR-31, BR-35, BR-63, G-26 |
| `asset_child_item_histories`  | `tenant_id`, `asset_child_item_id`, `asset_id`, `type`; **Tipe A** (penuntasan): `period_due_date`, `paid_date`, `next_due_date`, `cost` (decimal(18,2)); **Tipe B** (perubahan status): `from_status_id`, `to_status_id`, `source_type`, `source_id` (CHAR(36) nullable, tanpa FK dan indeks; kosong untuk perubahan manual, disiapkan untuk SCR-J06); `note`, `fiscal_year`, `created_by`, `created_at` (tanpa `updated_at`) | **DD-08**, BR-65, G-31, G-43 |
| `asset_maintenance_schedules` | `tenant_id`, `asset_id` (UNIQUE `ams_asset_unique`), `interval_type` (7 jenis, sama dengan Tipe A), `interval_value` (1-100, kosong untuk `once`), `interval_basis` (`due`\|`paid`), `anchor_day`, `anchor_month` (jangkar, G-26), `last_maintained_at`, `next_due_at`, `is_active`, `created_by`, `updated_by`, timestamps; indeks `ams_tenant_active_next_due_idx (tenant_id, is_active, next_due_at)`. **NYATA sejak 6.2a** (migrasi `2026_10_25_010001`). Tanpa Jenis Pekerjaan (B1) | **DD-47**, BR-168, BR-169, G-215 |
| `asset_number_counters`       | `tenant_id`, `master_category_id`, `last_number` — **row lock**                                                                                                                                                     | BR-12/13, **DD-02**, DD-27, NFR-06                    |
| `asset_drafts`                | Struktur terpisah, tanpa `asset_number`/QR; `payload` + kolom terstruktur (`master_item_id`, `grant_transfer_id` sejak 5.6b), `created_by`, `created_at`                                                            | **DD-25**, BR-122/123                                 |
| `import_batches`              | `tenant_id`, `session_id`, `filename`, `executed_by`, `rows_ok`, `rows_failed`, `failure_report`                                                                                                                  | BR-124–126, NFR-15                                    |

> **`asset_drafts.payload` untuk Input Massal (checkpoint 4.3a, G-16).** Draft Input Massal membawa `quantity` (1–100, BR-157) dan `bulk_units` (daftar `{serial_number, location_id, custom_fields}` per unit; `custom_fields` menimpa nilai umum, G-17) di `payload`; tanpa kolom baru. Tanpa `quantity` berarti Input Tunggal. Finalisasi menerbitkan `quantity` aset berurutan dalam satu transaksi.

> **`assets.acquisition_source` dan `asset_drafts.grant_transfer_id` (checkpoint 5.6b, G-81, G-177).** Migrasi `2026_10_13_010001` mengubah `acquisition_source` dari ENUM(`pembelian`,`donasi`) menjadi string(30) NOT NULL tanpa nilai bawaan lewat `->change()` (MySQL: `MODIFY`; SQLite: tabel dibangun ulang); daftar nilai sah kini dijaga enum PHP `App\Enums\AcquisitionSource` (cast di model `Asset`, konstanta `Asset::ACQUISITION_*` dihapus). Nilai `hibah_antar_tenant` hanya lahir dari Terima Hibah; `down()` MENOLAK (RuntimeException) selama masih ada aset bersumber hibah, supaya data tidak hilang diam-diam. Migrasi `2026_10_13_010002` menambah `asset_drafts.grant_transfer_id` (CHAR(36) nullable, TANPA kunci asing, UNIQUE `asset_drafts_grant_transfer_unique`): penanda draft penerima hibah, ditulis hanya oleh `InterTenantGrantReceiver`; `down()` membuang draft penerima yang masih terbuka dan mengosongkan `to_draft_id` Buku. `origin_asset_number` (sudah ada sejak `2026_09_25_040002`) menyimpan nomor aset asal. Catatan lanjutan 13 Oktober 2026: `down()` migrasi `2026_10_13_010002` meninggalkan berkas foto yatim `asset-drafts/{id}` di disk `public` (desain: `down()` tidak menyentuh disk); `->change()` kolom `assets.acquisition_source` di MySQL (`MODIFY`) menyalin seluruh tabel `assets` -- catatan rilis (G-177). Draft ber-`grant_transfer_id` hanya boleh dihapus lewat `InterTenantGrantReceiver::discardDraft()` atau finalisasi: penjaga model `AssetDraft` menolak hapus langsung (G-182).

> **`asset_status_histories` (checkpoint 4.4a, G-19).** Riwayat status, hanya-tambah (BR-20, S-04) dengan perlindungan: trait `AppendOnly` (event `updating`/`deleting` model melempar pengecualian; builder khusus `AppendOnlyBuilder` menolak `update()`/`delete()`/`forceDelete()` massal, termasuk lewat relasi) dan tidak ada rute ubah/hapus. Kunci asing `RESTRICT` hanya melindungi induknya (aset, status, pengguna) dari terhapus, bukan baris riwayat. Tanpa trigger MySQL. Penulis satu-satunya `AssetStatusChanger`, dalam satu transaksi dengan `lockForUpdate` pada baris aset. `tenant_id`, `fiscal_year` (tahun WIB, dihitung eksplisit di zona `Asia/Jakarta` karena aplikasi berjalan UTC; partisi tetap ditunda, ADR-0007 D-02), dan `note` (wajib untuk perubahan manual, `NULL` diizinkan untuk sumber lain kelak) ditambahkan ke daftar kolom di atas. `source_type` disimpan sebagai teks dan dipetakan ke enum PHP `AssetStatusChangeSource` (di 4.4a hanya `manual`); `source_id` tanpa kunci asing karena menunjuk transaksi lintas tabel. Indeks `(tenant_id, asset_id, created_at)`. Aset baru (finalisasi, impor) **tidak** menulis baris awal: linimasa dimulai dari perubahan pertama. Yang tetap lolos: `saveQuietly`/`deleteQuietly`/`withoutEvents`, `DB::table()`, dan `truncate`; celah itu ditutup lewat review kode, bukan database.

> **`asset_sticker_prints` (checkpoint 4.2c, G-15).** Riwayat cetak stiker QR, hanya-tambah (pola S-04): satu baris per aset tiap tombol Cetak di SCR-C10 ditekan, tanpa `updated_at`, tanpa ubah/hapus. Bertenant dan lewat `TenantScope`. FK memakai `RESTRICT` (riwayat tidak ikut terhapus). Ini catatan pencetakan, **bukan** penanda "sudah ditempel" (PRD-03 tetap tidak menyediakannya). Tabel ini belum ada di PRD/MRD v9.5; ditambahkan atas keputusan pemilik proyek 26 September 2026.

> **`import_batches` (checkpoint 4.3b, G-18).** Riwayat impor Excel (SCR-C06), hanya-tambah (pola S-04 sama `asset_sticker_prints`): satu baris per sesi impor yang dikonfirmasi Admin, `failure_report` (JSON) menyimpan baris gagal + alasan pada saat konfirmasi, tanpa `updated_at`. Bertenant lewat `TenantScope`. FK `executed_by` ke `users` memakai `RESTRICT`. Baris lolos jadi `assets` final langsung (tidak lewat `asset_drafts`) — lihat G-18. Belum ada di PRD/MRD v9.5; ditambahkan atas keputusan pemilik proyek 28 September 2026. **`session_id`** (CHAR(36) nullable, migrasi `2026_10_08_010001`, checkpoint 4.7b temuan F-2) memuat id sesi impor dan unik per tenant (`import_batches_tenant_session_unique`): baris ini dibuat PERTAMA di transaksi konfirmasi sebagai klaim atomik, sehingga konfirmasi kedua atas sesi yang sama gagal di indeks unik dan ditolak (`AssetImportException`) tanpa membuat aset. Nullable karena baris lama tidak punya sesi; MySQL dan SQLite mengizinkan banyak NULL pada indeks unik.

> **`tenant_id` di `asset_photos` dan `asset_custom_field_values` (checkpoint 4.2a).** Keduanya tabel anak, tapi tetap membawa `tenant_id` sendiri dan lewat `TenantScope`, pola sama `location_characteristics` (ADR-0001: setiap tabel bertenant wajib punya `tenant_id` eksplisit). Nama unique index `asset_custom_field_values` ditulis pendek (`asset_cf_values_asset_field_unique`): nama bawaan Laravel melewati batas 64 karakter MySQL, sementara SQLite di test tidak menolaknya.

> **`asset_child_items` satu tabel dua tipe (DD-07).** Kolom jadwal hanya terisi Tipe A, kolom jumlah & status hanya terisi Tipe B. Ini keputusan sadar di MRD — jangan pecah jadi dua tabel tanpa ADR baru. Konsekuensinya: kolom-kolom itu semua `NULL`-able, dan validasi kelengkapan per tipe hidup di application layer, bukan di constraint.

> **`asset_child_items` dan `asset_child_item_histories` (checkpoint 4.5a, G-26 sampai G-31).** Penjabaran atas DD-07/DD-08 dan BR-30 sampai BR-35; **sumber yang berlaku tetap MRD v9.5**, dokumen ini turunan dan mengikuti migrasi `2026_10_01_073435` dan `2026_10_01_073436`. Perbedaan dengan teks lama tabel di atas: `unit` (teks) diganti `master_unit_id` (FK ke `master_units`); `interval_basis` bernilai `due`\|`paid`; `anchor_day`/`anchor_month` ditambahkan (jangkar tanggal, G-26 -- bukan bagian BR-35); `is_active`, `tenant_id`, `created_by`/`updated_by`, dan timestamps ditambahkan.
>
> - **Satu tabel dua tipe, kolom Tipe B dipakai sejak 4.5b.** Semua kolom khusus satu tipe `NULL`-able; kelengkapan per tipe dijaga lapisan aplikasi (`ChildItemEditor`, `ChildItemRules`), bukan constraint (DD-07).
> - **Kunci asing dan indeks.** Semua FK `RESTRICT` (ADR-0007 D-07). `tenant_id` ada di tabel sendiri (ADR-0001) dan harus sama dengan tenant aset induknya. Indeks `asset_child_items`: `aci_tenant_asset_type_idx` `(tenant_id, asset_id, type)`, `aci_tenant_type_next_due_idx` `(tenant_id, type, next_due_date)`, `aci_tenant_type_due_idx` `(tenant_id, type, due_date)` (tenggat aktif = `due_date` bila belum dibayar, selain itu `next_due_date`, jadi keduanya diindeks). Indeks riwayat: `acih_tenant_asset_created_idx` `(tenant_id, asset_id, created_at)` dan `acih_tenant_item_created_idx` `(tenant_id, asset_child_item_id, created_at)`.
> - **Tipe A menyimpan periode terakhir pada barisnya**: `due_date` (tenggat periode berjalan, di jangkar), `paid_date` (tanggal bayar periode terakhir), `next_due_date` (otomatis; kosong untuk "sekali saja" yang sudah dituntaskan). Biaya hanya ada di riwayat dan tidak menyentuh nilai buku (BR-34).
> - **Aturan penjaga (model `AssetChildItem`).** `type` dan `asset_id` tidak pernah berubah (BR-66). Kolom `master_status_id`, `due_date`, `paid_date`, `next_due_date` hanya berubah di dalam `AssetChildItem::unlocking()`, yang hanya dipanggil penulis resminya (`ChildItemSettler`, `ChildItemEditor`, `ChildItemStatusChanger` untuk status Tipe B). Hapus permanen ditolak; nonaktif lewat `is_active`. `AssetChildItemBuilder` menolak `update()`/`delete()` massal dengan aturan kolom yang sama. Yang tetap lolos: `saveQuietly`/`withoutEvents`, `DB::table()`, dan `truncate` (ditutup lewat review).
> - **`asset_child_item_histories` hanya-tambah** (BR-65, S-04): trait `AppendOnly`, `AppendOnlyBuilder`, tanpa `updated_at` dan tanpa rute ubah/hapus; FK `RESTRICT` hanya menjaga induknya. `asset_id` disalin dari item (linimasa per aset tanpa join). `fiscal_year` wajib, dihitung menurut WIB. **Tipe B** (checkpoint 4.5b, G-38 sampai G-45): `source_id` (CHAR(36) nullable, tanpa FK dan indeks, pola `asset_status_histories.source_id`; migrasi `2026_10_03_062404`) menunjuk transaksi pemicu perubahan status; perubahan manual mengisinya null dan baru SCR-J06 (Fase 8) yang akan mengisinya. `ChildItemStatusChanger` adalah penulis tunggal `master_status_id` dan baris riwayat Tipe B (transaksi, kunci aset lalu item, `expected_status_id`, `fiscal_year` WIB); ia tidak menyentuh tabel `assets`. Komponen baru tidak menulis baris riwayat awal. `quantity` komponen 1..999 ditegakkan lapisan aplikasi (bukan constraint database). Hitungan per set/per biji tidak disimpan: selalu dihitung `PieceCounter` saat dibaca (G-39).

---

## 5. ERD — D. Transaksi, PO, Penyusutan, Audit

```mermaid
erDiagram
    assets ||--o{ asset_transfers : "pemindahan"
    assets ||--o{ asset_loans : "peminjaman"
    assets ||--o{ asset_maintenances : "pemeliharaan"
    assets ||--o{ asset_disposals : "penghapusan / hibah"
    assets ||--o{ asset_replacements : "penggantian"
    assets ||--o{ asset_depreciations : "penyusutan"
    locations ||--o{ asset_transfers : "asal / tujuan"
    master_transfer_reasons ||--o{ asset_transfers : "alasan"
    borrowers ||--o{ asset_loans : "peminjam"
    stock_opname_periods ||--o{ asset_transfers : "penanda pindah saat audit"

    mitra ||--o{ purchase_orders : "vendor"
    purchase_orders ||--o{ purchase_order_items : "detail"
    purchase_orders ||--o{ work_sessions : "sesi kerja"
    work_sessions ||--o{ asset_maintenances : "record"
    work_sessions ||--o{ vendor_status_proposals : "usulan status"
    vendor_status_proposals ||--o| follow_up_items : "tindak lanjut"
    master_work_types ||--o{ asset_maintenances : "jenis pekerjaan"
    po_number_counters }o--|| tenants : "counter"

    stock_opname_periods ||--o{ audit_sessions : "per ruangan"
    audit_sessions ||--o{ asset_audit_logs : "hasil scan"
    locations ||--o{ audit_sessions : "ruangan"
    stock_opname_periods ||--o{ audit_findings : "temuan"
    audit_findings ||--o| audit_findings : "penggabungan temuan bertentangan"
```

### 5.1 Pemindahan & peminjaman

| Tabel             | Kolom kunci                                                                                                                                                                                                                         | Dasar                     |
| ----------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------- |
| `asset_transfers` | `tenant_id`, `asset_id`, `from_location_id`, `to_location_id`, **`kind`** (permanen\|massal) + **`transfer_batch_id`** (G-78), `master_transfer_reason_id`, `during_audit_period` + `stock_opname_period_id` (tanpa FK sampai Fase 7), **`is_cancellation`** + `cancels_transfer_id` (UNIQUE `asset_transfers_cancels_transfer_id_unique`, migrasi 5.2), `created_by`, `created_at` (tanpa `updated_at`) | **DD-28**, BR-142, BR-143 |
| `asset_loans`     | `tenant_id`, `asset_id`, `borrower_id`, `loan_date`, `planned_return_date`, `note`, `actual_return_date`, `returned_by_name` (string 100), `return_condition_note`, `created_by`, **`returned_by`**, `created_at`, **`updated_at`**, **`open_asset_id`** (kolom turunan, UNIQUE). **Tanpa `is_overdue`** (G-85) | **DD-29**, BR-133–135, G-136 |

> Koreksi pemindahan keliru = **baris pembatalan baru** (`is_cancellation = 1` menunjuk baris asal), bukan `DELETE` (BR-143).

> **Catatan 5.1a (9 Oktober 2026, issue #158; G-78, G-104, G-105).** `asset_transfers` sudah ada (migrasi `2026_10_09_010001`), hanya-tambah (`AppendOnly`, S-04). Menyimpang dari DD-28: `kind` (permanen\|massal) menggantikan `transfer_type` (permanen\|sementara), karena bentuk sementara adalah Peminjaman dan hidup di `asset_loans`; `transfer_batch_id` mengelompokkan satu proses massal (5.3) dan sengaja tanpa FK/indeks; `tenant_id` ditambahkan (ADR-0001). Tanpa kolom `note`: alasan hanya dari master (BR-141). `stock_opname_period_id` TANPA kunci asing sampai `stock_opname_periods` lahir di Fase 7 (G-71). `cancels_transfer_id` nullable dengan FK RESTRICT ke tabelnya sendiri; UNIQUE-nya (penjaga tepat-sekali koreksi, G-70) ditambahkan di checkpoint 5.2. Seluruh kunci asing RESTRICT; kolom `from_location_id`, `to_location_id`, `master_transfer_reason_id` tidak menahan buang master (G-73). `assets.location_id` hanya ditulis `AssetMover` (G-72).

> **Catatan 5.2 (9 Oktober 2026, issue #162; G-70, G-105, G-118, G-123).** Migrasi `2026_10_09_020001` menambah UNIQUE `cancels_transfer_id` (`asset_transfers_cancels_transfer_id_unique`): satu baris asal paling banyak dibatalkan satu baris pembatalan; NULL berulang diizinkan, jadi baris biasa tidak terkena. Hanya lapis terakhir -- penjaga utama kunci aset di `AssetMover::cancelTransfer()` (satu-satunya penulis baris pembatalan). Baris pembatalan memakai kolom yang sudah ada (`is_cancellation`, `cancels_transfer_id`, `master_transfer_reason_id` untuk alasan koreksi); TANPA kolom baru. **Rollback MySQL:** membuat UNIQUE pada kolom kunci asing membuat MySQL membuang indeks implisit kunci asing itu diam-diam, sehingga `dropUnique` langsung gagal dengan galat 1553 (`needed in a foreign key constraint`; terbukti di MySQL 8.4). `down()` karena itu membuat indeks biasa `asset_transfers_cancels_transfer_id_index` lebih dulu (bila belum ada) baru membuang UNIQUE, dan `up()` membuang indeks biasa sisa itu; naik-turun berulang dibuktikan di SQLite dan MySQL (`inventory_yakobus_test`, test M15).

> **Catatan 5.4a (11 Oktober 2026, issue #166; G-85, G-86, G-87, G-136, G-137, G-140).** `asset_loans` sudah ada (migrasi `2026_10_11_010001`); satu baris per peminjaman, "terbuka" selama `actual_return_date` kosong, kolom pengembalian diisi SEKALI oleh `AssetLoanReturner`, tanpa hapus (BR-20). **Menyimpang dari DD-29: tanpa kolom `is_overdue`** -- keterlambatan dihitung saat dibaca dari `planned_return_date` dan hari ini WIB (keputusan pemilik 11 Oktober 2026, G-85); tidak ada penanda basi dan tidak ada penjadwal. Kolom tambahan: `tenant_id` (ADR-0001), `note` (opsional, saat pinjam), `return_condition_note` (opsional, saat kembali), `returned_by` (pengguna pencatat pengembalian, FK RESTRICT ke `users`), dan `updated_at`; `returned_by_name` string(100) dan wajib saat kembali (diterapkan form request dan Returner, bukan constraint NOT NULL karena baris terbuka masih kosong). **`open_asset_id`** = kolom turunan `virtualAs(case when actual_return_date is null then asset_id end)` dengan UNIQUE `asset_loans_open_asset_id_unique`: paling banyak satu peminjaman terbuka per aset, ditegakkan database (G-70 butir 4); NULL berulang diizinkan sehingga baris tertutup tak terbatas. Kolom ini hanya-baca: tidak di `#[Fillable]`, tidak di pabrik, dan INSERT/UPDATE ke kolom turunan ditolak MySQL maupun SQLite. Seluruh kunci asing RESTRICT (ADR-0007 D-07); indeks `asset_loans_tenant_asset_loan_date_index` dan `asset_loans_open_due_index` bernama eksplisit (nama otomatis melewati batas 64 karakter MySQL). `down()` menurunkan dulu `assets.is_on_loan` yang menyala (`update ... where is_on_loan = true`) lalu `dropIfExists` (koreksi 11 Oktober 2026, 5.4b: kalimat lama "`down()` = `dropIfExists`" kurang; tanpa penurunan penanda rollback meninggalkan aset macet, G-140 butir 5). **Tidak ada indeks `(tenant_id, created_at)`** (dicatat 11 Oktober 2026, 5.4b, G-151): union Riwayat Pemindahan (SCR-F01) mengurutkan `asset_loans` menurut `created_at` dan kedua indeks di atas tidak melayaninya; aman pada volume Paroki, tambahkan lewat migrasi sendiri bila perlu. `assets.is_on_loan` hanya ditulis `AssetLoanRecorder` (menyalakan) dan `AssetLoanReturner` (mematikan) lewat `Asset::unlocking()`. Bukti UNIQUE pada kolom VIRTUAL bersama FK RESTRICT: M29c di `AssetLoanConcurrencyTest` (MySQL 8.0 lokal; 8.4 lewat CI).

### 5.2 Purchase Order & pemeliharaan

| Tabel                     | Kolom kunci                                                                                                                                                                                          | Dasar                                  |
| ------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------- |
| `purchase_orders`         | `tenant_id`, `po_number`, `po_type` (rutin\|insidental), `mitra_id`, `status` (draft\|terbit\|dalam_pengerjaan\|selesai\|ditutup\|dibatalkan), `signed_scan_path` _(diwujudkan 6.6a)_, ~~`payment_status`, `invoice_path`~~ _(DIGANTIKAN tabel `purchase_order_payments`, 6.11c, G-346)_  | FR-13, BR-36–38                        |
| `purchase_order_items`    | `purchase_order_id`, `asset_id`, `unit_price`, `quantity`, `total_price`                                                                                                                             | **DD-10**                              |
| `po_number_counters`      | `tenant_id`, `po_type`, `year`, `last_number` — row lock, **reset tiap tahun**                                                                                                                       | **DD-48**, BR-38                       |
| `work_sessions`           | `purchase_order_id`, `spk_number`, `token_hash`, `token_expires_at`, **`last_activity_at`**, `opened_by`, `closed_at`                                                                                | **DD-11**, **DD-38**, BR-39–42, BR-153 |
| `asset_maintenances`      | `asset_id`, `work_session_id` (null bila mandiri), `master_work_type_id`, `started_at`, `finished_at` (**per aset**), `cost`, `condition_note`, `photo_before_path`, `photo_after_path`, `is_urgent` | BR-50, BR-49, BR-51, **DD-35**         |
| `vendor_status_proposals` | `tenant_id`, `purchase_order_id`, `purchase_order_item_id`, `vendor_work_item_id`, `work_session_id`, `asset_id`, `from_status_id`, `proposed_status_id`, `vendor_note`, `decision` (menunggu\|disetujui\|ditolak), `pending_asset_id` (slot), `decided_by`, `decided_at`, `decision_note`, `auto_rejection` (NULL\|po_dibatalkan\|po_ditutup; 6.9b-1) _(6.9a: lihat Catatan 6.9a; 6.9b-1: Catatan 6.9b-1)_                                                                                         | BR-43, BR-45, FR-15                    |
| `follow_up_items`         | `tenant_id`, `vendor_status_proposal_id`, `asset_id`, `status`, `closed_by`, `closed_at`, `closed_note` _(6.9a: lihat Catatan 6.9a)_                                                                                                                        | FR-15                                  |

> **Catatan 6.3a (26 Oktober 2026, issue #220; G-241 sampai G-248): `asset_maintenances` sudah ada** (migrasi `2026_10_27_010001_create_asset_maintenances_table`). Baris tabel di atas TIDAK diubah (itu rancangan awal lintas jalur); bentuk nyata yang dimigrasi 6.3a:
>
> | Kolom | Tipe | Catatan |
> | --- | --- | --- |
> | `id` | uuid PK | `HasUuids` |
> | `tenant_id` | FK `tenants` RESTRICT | ADR-0001, G-203; harus sama dengan tenant aset (dijaga event `creating` model) |
> | `asset_id` | FK `assets` RESTRICT | |
> | `master_work_type_id` | FK `master_work_types` RESTRICT, wajib | BR-06; terdaftar di `EloquentAssetUsageProvider::sources()` (K1) |
> | `maintenance_date` | `DATE` wajib | **Menyimpang dari DD-35** (rancangan memakai `started_at`/`finished_at` per aset, yang belum ada): keputusan pemilik K5, tanggal kerja pemeliharaan internal |
> | `cost` | `DECIMAL(18,2)` null | isian jalur internal (G-197); string, tidak pernah float |
> | `condition_note` | `TEXT` null | |
> | `photo_before_path`, `photo_after_path` | `VARCHAR(255)` null | foto sebelum dan sesudah (K7), disk privat dari `config('inventory.maintenance_photo_disk')`, jalur `maintenances/{tenant_id}/{asset_id}/...` |
> | `created_by` | FK `users` RESTRICT | |
> | `created_at` | `TIMESTAMP` default `CURRENT_TIMESTAMP` | tanpa `updated_at`: hanya-tambah (`AppendOnly`, BR-20, S-04) |
>
> Indeks bernama eksplisit (batas 64 karakter MySQL): `am_tenant_asset_date_idx (tenant_id, asset_id, maintenance_date)` dan `am_tenant_work_type_idx (tenant_id, master_work_type_id)`. Tanpa UNIQUE, tanpa `fiscal_year`. **Kolom yang di rancangan tetapi BELUM ada:** `work_session_id`, `started_at`/`finished_at`, `is_urgent` -- jalur vendor menyusul di 6.7/6.8 (K6), termasuk kolom jalur vendor dan penjaga `unlocking()` saat itu. Penulis tunggal `MaintenanceRecorder` (tidak menulis `assets`); `down()` = `dropIfExists`. Naik-turun-naik, nama indeks, DECIMAL, dan default `created_at` dibuktikan M72 (MySQL). Kapitalisasi BR-150/DD-35 tetap ditunda (G-197).

> **Catatan 6.5a (28 Oktober 2026, issue #234; G-267 sampai G-274): `purchase_orders`, `purchase_order_items`, `po_number_counters`, `purchase_order_status_events` dan kolom `assets.active_purchase_order_id` SUDAH ADA** (migrasi `2026_10_28_010001` sampai `010005`). Baris `purchase_orders` di tabel §5.2 di atas TIDAK diubah (rancangan awal); bentuk nyata:
>
> - `purchase_orders`: `tenant_id`, `po_number` (VARCHAR(30), `SY/PO/R/0001/2026`), `po_type`, `number_year` + `number_sequence` (pemecah nomor untuk UNIQUE), `mitra_id` (FK `partners` RESTRICT), `status`, `problem_description`, `note`, `offer_path` (berkas penawaran Insidental di disk privat), `revision` (default 1), `created_by`, `updated_by`, timestamps. **TANPA `payment_status`, `invoice_path`, `signed_scan_path`**: pembayaran digantikan rancangan G-196 (tabel pembayaran hanya-tambah, 6.11) dan berkas bertanda tangan milik 6.6. Indeks: `po_tenant_number_unique (tenant_id, po_number)`, `po_tenant_type_year_seq_unique (tenant_id, po_type, number_year, number_sequence)`, `po_tenant_status_idx (tenant_id, status)`.
> - **Tambahan 6.6c (5 November 2026, issue #251; G-296):** migrasi `2026_11_05_010001` menambah di `purchase_orders`: `subject` VARCHAR(150) NULL (setelah `po_type`), `planned_start_date` dan `planned_end_date` DATE NULL (Perihal dan Rencana Pengerjaan lembar PO). Nullable agar PO lama tetap sah; wajib di penulis dan form. Hanya `PurchaseOrderWriter` yang menulis; BEKU sejak Terbit karena tidak masuk `UNLOCKABLE_COLUMNS`. Migrasi `2026_11_05_010003` menambah `partners.phone` VARCHAR(30) NULL (setelah `contact_pic`). Ketiganya TANPA indeks/UNIQUE (galat 1553 tidak berlaku); `down()` = `dropColumn`. Migrasi `...010001` ikut digulung oleh test yang membongkar `create_purchase_orders` per `--path` (S1, M78).
> - `purchase_order_items`: FK `purchase_order_id` CASCADE (anak sejati, ADR-0007), FK `asset_id` RESTRICT, `unit_price`/`total_price` DECIMAL(18,2), `quantity`, `note`, `active_asset_id` CHAR(36) TANPA FK (salinan `asset_id` selama PO aktif; UNIQUE `poi_active_asset_unique` = satu aset satu PO aktif, G-195; NULL boleh berulang). Indeks lain: `poi_po_asset_unique (purchase_order_id, asset_id)`, `poi_tenant_asset_idx (tenant_id, asset_id)`.
> - `po_number_counters` (`pnc_tenant_type_year_unique`), `purchase_order_status_events` (hanya-tambah, `pose_po_created_idx`; `work_session_id` TANPA FK sampai tabel sesi kerja lahir di 6.7).
> - `assets.active_purchase_order_id` (FK RESTRICT ke `purchase_orders`, tidak melingkar): penanda "dalam PO aktif" (K-1), terjaga di `Asset::GUARDED_COLUMNS`; hanya `PurchaseOrderLifecycle` yang menulisnya. `assets.updated_at` naik saat klaim.
>
> **Jebakan 1553 untuk 6.12 (lima indeks menggantikan indeks FK implisit):** `poi_po_asset_unique` (diawali `purchase_order_id`), `po_tenant_number_unique` dan `pnc_tenant_type_year_unique` (diawali `tenant_id`), `poi_tenant_asset_idx` (diawali `tenant_id`), dan `pose_po_created_idx` (diawali `purchase_order_id`) dipakai MySQL sebagai indeks kunci asing masing-masing; membuangnya kelak WAJIB memakai pola migrasi `2026_10_09_020001` (buat indeks biasa dulu, baru buang; kalau tidak galat 1553). **Catatan rilis:** `ALTER TABLE assets ADD ... FOREIGN KEY` di MySQL memakai algoritma COPY (penulisan `assets` tertahan sebentar selama penyalinan): jadwalkan di luar jam kerja dan ukur lebih dulu di salinan data. `down()` migrasi kolom aset membuang kunci asing lalu kolom (tanpa UNIQUE, jadi tanpa galat 1553), dibuktikan naik-turun-naik dua kali di MySQL (M78).
>
> **Catatan 6.5b (3 November 2026, issue #238; G-275 dan seterusnya): TANPA migrasi, indeks, kolom, maupun kapabilitas baru.** Layar PO (SCR-G03 sampai G06, G04 dan G05 berbagi satu form) dan chip "Dalam PO Aktif" hanya MEMBACA tabel 6.5a lewat model bertenant (`TenantScope`); penulisnya tetap `PurchaseOrderWriter`. Bacaan "dalam PO aktif" per baris lewat `AssetTransactionConditions::isInActivePurchaseOrder()` dan per kueri lewat `ActivePurchaseOrderConditions::constrainToActive()` (`assets.active_purchase_order_id IS NOT NULL`, tanpa subkueri ke PO); nilai PO = `PurchaseOrderRules::sumTotals()` atas `purchase_order_items.total_price` (tidak disimpan). Seed tetap 58 permission / 183 `role_permissions`.

> **Catatan 6.6a (3 November 2026, issue #242; G-283 sampai G-288): SATU migrasi kecil `2026_10_28_010006_add_signed_scan_path_to_purchase_orders_table`** menambah `purchase_orders.signed_scan_path` VARCHAR(255) NULL (`after offer_path`), TANPA indeks dan TANPA UNIQUE (peringatan galat 1553 tidak berlaku; `down()` = `dropColumn`; `->after()` INSTANT hanya MySQL >= 8.0.29, CI memakai 8.4). Kolom terjaga: ada di `PurchaseOrder::GUARDED_COLUMNS` dan `UNLOCKABLE_COLUMNS`, hanya ditulis `PurchaseOrderLifecycle` di dalam `unlocking()` pada `save()` yang sama dengan status Terbit, dan DIISI SEKALI (perubahan atas nilai terisi ditolak, juga di dalam `unlocking()`; Q4 = A). Jalur `purchase-orders/{tenant_id}/{po_id}-{uuid7}-signed.{ext}` (tenant DAN PO terbaca dari jalur) di disk privat. TIDAK ada kolom `issued_at` (waktu Terbit = `created_at` event `draft -> terbit`) dan TIDAK ada kolom `cancel_reason` (alasan batal = `purchase_order_status_events.note`, DA-1). `purchase_order_status_events` tidak berubah (`work_session_id` tetap tanpa FK sampai 6.7). Seed tetap 58 permission / 183 `role_permissions`. Kolom `payment_status` dan `invoice_path` pada baris tabel di atas tetap RENCANA (6.11).

> **Catatan 6.7a (7 November 2026, issue #263; tingkat A; G-311 dst. di ROADMAP §20D): tiga migrasi bertanggal `2026_11_07_01000{1,2,3}` MEMBUAT `work_sessions` (16 kolom, urut seperti tabel di bawah, bentuk FINAL), `work_session_events`, dan FK pelaku vendor.** Penajaman atas rancangan 6.7-dok: (1) `closed_by` DIISI pelaku untuk `petugas` DAN `po_dibatalkan` (pembatal PO, Q-1 = A), kosong untuk `otomatis`/`dikirim`; sesi yang sudah lewat batas dan disentuh Tutup/Terbitkan Ulang/Batal/Buka ditulis `otomatis` dengan `closed_at` = waktu batas (00:00 WIB tanggal jangkar + 60 hari), bukan alasan jalur itu (Q-2). (2) Indeks: `ws_token_hash_unique`, `ws_open_po_unique`, `ws_po_created_idx (purchase_order_id, created_at)`, `wse_session_created_idx (work_session_id, created_at)`, dan `pose_work_session_idx (work_session_id)` pada `purchase_order_status_events` (dibuat eksplisit sebelum FK supaya `down()` aman dari galat 1553: kunci asing dibuang DULU, baru indeks). (3) Kolasi `utf8mb4_bin` pada `token_hash` HANYA bila driver MySQL (SQLite menolak nama kolasi itu dan sudah peka huruf); dibuktikan M106. (4) Tanpa CHECK constraint: invarian (`closed_at` NULL <=> slot terisi; slot = `purchase_order_id` selama terbuka) dijaga model `WorkSession`, penulis tunggal `WorkSessionManager`, dan test. (5) `010003 down()` MENOLAK (RuntimeException) bila ada `purchase_order_status_events.work_session_id` terisi, karena menggulung tabel sesi memutus jejak pelaku vendor; kolom tidak dikosongkan otomatis (default arsitek). (6) `work_session_events.type`: `opened`, `link_reissued`, `signed_in` (ditulis 6.7b), `closed`; `closed_reason` terisi hanya pada `closed`; `ip_hash` event `closed` beralasan `otomatis` = NULL (default arsitek). Seed tetap 58 / 183.
>
> **Catatan 6.7-dok (6 November 2026, issue #259; [ADR-0013](../adr/0013-akses-vendor.md); rancangan yang kini DIMIGRASI di 6.7a, lihat catatan di atas): bentuk FINAL `work_sessions` dan `work_session_events`.** Baris `work_sessions` di tabel §5.2 di atas TIDAK diubah (rancangan awal, masih memuat `token_expires_at` dan `last_activity_at`); keduanya TIDAK dibuat (Q6 = A, Q7 = A, keputusan pemilik 5-6 November 2026). Bentuk yang akan dimigrasi:
>
> | Kolom | Tipe | Catatan |
> | --- | --- | --- |
> | `id` | uuid PK | `HasUuids` |
> | `tenant_id` | FK `tenants` RESTRICT | ADR-0001, G-203; sama dengan tenant PO |
> | `purchase_order_id` | FK `purchase_orders` RESTRICT | |
> | `spk_number` | VARCHAR | nomor SPK dari vendor (BR-42); boleh sama antar sesi pada PO yang sama (Q8) |
> | `session_date` | `DATE` NULL | rencana tanggal kerja, INFORMASI SAJA (DA-13-9); tidak dipakai rumus 60 hari |
> | `token_hash` | `CHAR(64)` `COLLATE utf8mb4_bin`, UNIQUE | SHA-256 heksadesimal huruf kecil dari rahasia token (D-08); teks token tidak pernah disimpan |
> | `token_issued_at` | `TIMESTAMP` | diperbarui saat Terbitkan Ulang |
> | `token_issued_by` | FK `users` RESTRICT | pelaku penerbit token terakhir |
> | `opened_by` | FK `users` RESTRICT | |
> | `first_work_at` | `TIMESTAMP` NULL | jam mulai pertama di sesi itu; diisi SEKALI atas permintaan penulis pengerjaan 6.8; dasar hitungan 60 hari bila terisi |
> | `open_purchase_order_id` | `CHAR(36)` NULL, UNIQUE, **TANPA FK** | slot "satu sesi terbuka per PO" (G-202): berisi id PO selama sesi terbuka, NULL saat tertutup (pola `active_asset_id`; NULL boleh berulang) |
> | `closed_at` | `TIMESTAMP` NULL | bisa tertinggal kosong untuk sesi yang lewat batas; status dibaca dari `WorkSessionTiming`/builder, bukan kolom ini (G-199) |
> | `closed_reason` | VARCHAR NULL | `petugas` \| `otomatis` \| `po_dibatalkan` \| `dikirim` (Q2) |
> | `closed_by` | FK `users` RESTRICT NULL | terisi untuk penutupan `petugas`; untuk `po_dibatalkan` kontrak `WorkSessionTerminator` menerima pelaku, apakah diisi atau kosong **diputuskan di rencana 6.7a**; `otomatis` dan `dikirim` tanpa pengguna |
> | `created_at`, `updated_at` | `TIMESTAMP` | |
>
> `work_session_events`: tabel hanya-tambah (`AppendOnly`, BR-20, S-04) dengan `tenant_id`, `work_session_id` (FK RESTRICT), jenis peristiwa (dibuka, tautan diterbitkan ulang, masuk berhasil, ditutup), pelaku pengguna bila ada, `ip_hash` (HMAC-SHA256 kunci aplikasi; tanpa IP mentah) dan `created_at`; TANPA token dalam bentuk apa pun (DA-13-10). Kolom persis (6.7a): `id`, `tenant_id`, `work_session_id`, `type`, `closed_reason` (NULL), `actor_user_id` (NULL), `ip_hash` CHAR(64) NULL, `created_at`; tanpa `updated_at`.
>
> **`purchase_order_status_events.work_session_id`** (kini kolom tanpa FK, lihat catatan 6.5a) mendapat **FK RESTRICT** ke `work_sessions` di 6.7a. **Jebakan 1553:** MySQL memakai indeks yang ada sebagai indeks kunci asing; `down()` migrasi yang membuang indeks atau UNIQUE yang dipakai FK wajib memakai pola migrasi `2026_10_09_020001` (buat indeks biasa dulu, baru buang; lihat juga CLAUDE.md "Konvensi Coding"). Indeks pendukung kolom itu dan UNIQUE `token_hash` diperiksa terhadap peringatan ini saat 6.7a.
>
> **T-2 DIPUTUSKAN (pemilik 11 November 2026, Q-6.8-1 = A; ROADMAP G-325): pekerjaan vendor TIDAK memakai `asset_maintenances`.** Tabel itu hanya-tambah (`AppendOnly`) dan tetap utuh (`created_by` dan `master_work_type_id` NOT NULL tidak dilonggarkan). Pekerjaan vendor punya dua tabel BARU (checkpoint 6.8a, migrasi `2026_11_11_010001` dan `010002`); menampilkan kerja vendor di Riwayat Pemeliharaan diputuskan di 6.11. Baris `work_sessions ||--o{ asset_maintenances` pada ERD diganti (lihat `database-schema.mmd`). Kolom `is_urgent` pada rancangan di atas diwujudkan sebagai `is_unrepairable` ("tidak dapat diperbaiki") + `urgent_note`.
>
> **Catatan 6.8a (11 November 2026, issue #279; tingkat A; ROADMAP G-325 sampai G-327): `vendor_work_items` dan `vendor_work_photos` SUDAH ADA.**
>
> - `vendor_work_items` (satu baris per baris PO, lanjut lintas sesi): `id` (uuid), `tenant_id`, `purchase_order_id`, `purchase_order_item_id`, `asset_id` (salinan dari baris PO), `started_at` (waktu server) + `started_work_session_id`, `finished_at` + `finished_work_session_id` + `work_note` + `is_unrepairable` (bawaan false) + `urgent_note` (isi-sekali saat Selesai, hanya di dalam `VendorWorkItem::unlocking()`; URGENT wajib bercatatan), `created_at`, `updated_at`. Semua kunci asing RESTRICT. Tanpa kolom biaya dan Jenis Pekerjaan (biaya vendor = `total_price` baris PO, G-197, 6.11).
> - Indeks bernama eksplisit, dibuat SEBELUM kunci asing: `vwi_item_unique` (UNIQUE `purchase_order_item_id`, lapis terakhir Mulai-ganda), `vwi_po_finished_idx` (`purchase_order_id`, `finished_at`), `vwi_tenant_asset_idx` (`tenant_id`, `asset_id`), `vwi_asset_idx` (`asset_id`), `vwi_started_ws_idx`, `vwi_finished_ws_idx`. **Jebakan 1553:** `vwi_item_unique` dan `vwi_po_finished_idx` menjadi indeks yang menopang kunci asing `purchase_order_item_id` dan `purchase_order_id`; membuangnya sendiri gagal dengan galat 1553 (terbukti di MySQL, test M126). Bila kelak harus dibuang, pakai pola `2026_10_09_020001` (buat indeks biasa pengganti dulu). Kunci asing `purchase_order_items.purchase_order_id` CASCADE tidak bentrok: baris kerja hanya ada pada PO Terbit+ yang barisnya beku, dan RESTRICT menahan penghapusan.
> - `vendor_work_photos` (hanya-tambah, `AppendOnly`; tanpa `updated_at`; tanpa hapus atau ganti, Q-6.8-2): `id` (uuid7), `tenant_id`, `vendor_work_item_id`, `work_session_id` (pengunggah), `kind` (`before`|`after`), `path` (disk privat `inventory.vendor_photo_disk`, `vendor-work/{tenant}/{po}/{baris kerja}/{uuid7}-{kind}.jpg`), `byte_size`, `created_at`. Indeks: `vwp_item_kind_idx`, `vwp_ws_idx`, `vwp_tenant_idx`. Kuota 10 foto sebelum + 10 sesudah per baris kerja; Selesai mensyaratkan minimal 1 + 1.
> - Penulis tunggal `VendorWorkRecorder`; foto selalu di-encode ulang di server menjadi JPEG mutu 85 (EXIF/GPS hilang; GD, batas piksel 16 MP); target produksi PHP 8.4.27+ dengan ekstensi gd (JPEG/PNG/WebP), exif, fileinfo. Kerja vendor tidak mengubah tabel `assets`.

> **Catatan 6.10a (17 November 2026, issue #299; tingkat A; ROADMAP G-340, G-341): TANPA migrasi dan tanpa kolom baru.** Kolom penutupan `follow_up_items` (`status`, `closed_by`, `closed_at`, `closed_note`) sudah ada sejak 6.9a dan kini punya penulis: `App\Support\FollowUps\FollowUpCloser` (satu-satunya penutup; pembuat baris tetap hanya `VendorProposalDecider`). Penutup mengunci SATU baris lewat kunci utama (`lockForUpdate()->findOrFail($id)`, pernyataan pertama), tanpa mengunci aset, usulan, atau PO; UPDATE memasang kunci bersama pada baris `users` (`closed_by`) dan `tenants` (pemeriksaan kunci asing indeks `fui_tenant_status_idx`), terbukti `FollowUpConcurrencyMySqlTest` FM3. **`closed_note` wajib** (tidak kosong setelah trim, maks 1000 karakter) dan ditegakkan juga di event model (`ditutup` tanpa catatan ditolak); penutupan isi-sekali, tanpa buka ulang. Indeks yang dipakai daftar (SCR-G11): `fui_tenant_status_idx (tenant_id, status, created_at)` untuk status + urutan waktu, kunci utama `assets` (filter nomor/nama), `vsp_po_created_idx` dan `vsp_tenant_decision_idx` (filter asal dan PO); filter teks memakai `like ... escape` dan tidak memakai indeks.
>
> **Catatan 6.9b-1 (16 November 2026, issue #291; tingkat A; ROADMAP G-334, G-335): `vendor_status_proposals.auto_rejection`** (migrasi `2026_11_16_010001`): `varchar(20)` NULL, tanpa indeks dan tanpa kunci asing. Terisi (`po_dibatalkan`; `po_ditutup` untuk 6.11) hanya pada usulan yang DITOLAK OTOMATIS saat PO berakhir, bersama `decision = ditolak`, sekali, di dalam `VendorStatusProposal::unlocking()`; NULL = diputuskan petugas atau belum diputuskan. Baris lama tidak perlu diisi (belum ada penulis usulan sebelum 6.9a). `decided_by` pada baris otomatis = pembatal PO.

> **Catatan 6.9a (15 November 2026, issue #289; tingkat A; ROADMAP G-332, G-333): `vendor_status_proposals` dan `follow_up_items` SUDAH ADA** (dua migrasi `2026_11_15_010001` dan `010002`; baris di tabel §5.2 di atas diperkaya, bukan diganti).
>
> - `vendor_status_proposals` (satu usulan status oleh vendor untuk satu aset induk; status aset TIDAK berubah saat diusulkan, BR-43): `id` (uuid), `tenant_id`, `purchase_order_id`, `purchase_order_item_id`, `vendor_work_item_id`, `asset_id`, `work_session_id` (sesi pengusul), `from_status_id` (status aset saat diusulkan, dibaca dari baris aset terkunci; tidak dibandingkan lagi saat Setujui), `proposed_status_id`, `vendor_note` (TEXT NULL, opsional, maks 2000 karakter divalidasi penulis), `decision` (`menunggu` bawaan | `disetujui` | `ditolak`, VARCHAR(20)), `pending_asset_id` (CHAR(36) NULL, **SLOT** tanpa kunci asing), `decided_by`/`decided_at`/`decision_note` (diisi bersama saat diputuskan; catatan petugas wajib, maks 1000), `created_at`, `updated_at`. Semua kunci asing RESTRICT (sembilan).
> - **Slot `pending_asset_id`:** sama dengan `asset_id` selama `decision = menunggu`, NULL sesudahnya (invarian `menunggu` <=> slot = `asset_id`, dijaga model). UNIQUE `vsp_pending_asset_unique` menahan dua usulan menunggu untuk aset yang sama; NULL berulang diizinkan UNIQUE, jadi usulan ulang sesudah ditolak/disetujui boleh. Penulis menangkap pelanggarannya DI LUAR transaksi sebagai `proposal_pending` (lapis terakhir; pemeriksaan biasa sesudah kunci aset lebih dulu). Slot tanpa kunci asing, jadi indeksnya boleh dibuang sendiri.
> - Indeks bernama eksplisit, dibuat SEBELUM kunci asing: `vsp_pending_asset_unique`, `vsp_tenant_decision_idx (tenant_id, decision, created_at)`, `vsp_po_created_idx (purchase_order_id, created_at)`, `vsp_item_idx`, `vsp_work_item_idx (vendor_work_item_id, created_at)`, `vsp_asset_idx`, `vsp_ws_idx`, `vsp_from_status_idx`, `vsp_proposed_status_idx`, `vsp_decided_by_idx`. **Jebakan 1553:** `vsp_po_created_idx`, `vsp_work_item_idx`, dan indeks FK lain menopang kunci asing; membuangnya sendiri gagal di MySQL (pola `2026_10_09_020001`); `down()` memakai `dropIfExists` jadi aman. Dibuktikan M138.
> - `follow_up_items` (Daftar Tindak Lanjut, BR-45, FR-15): `id`, `tenant_id`, `vendor_status_proposal_id`, `asset_id`, `status` (`terbuka` bawaan | `ditutup`), `closed_by`, `closed_at`, `closed_note`, `created_at`, `updated_at`. Setujui DAN Tolak masing-masing menerbitkan SATU baris (UNIQUE `fui_proposal_unique`, relasi `||--o|`); asal baris (disetujui/ditolak) DITURUNKAN dari `decision` usulan, tidak disalin. Indeks: `fui_proposal_unique` (menopang kunci asing: jebakan 1553), `fui_tenant_status_idx (tenant_id, status, created_at)`, `fui_asset_idx`, `fui_closed_by_idx`. Kolom penutupan sudah ada tanpa penulis sampai `FollowUpCloser` (6.10).
> - Penulis: `VendorWorkRecorder::propose()` satu-satunya pembuat usulan; `VendorProposalDecider` satu-satunya pemutus usulan dan pembuat `follow_up_items`; `AssetStatusChanger::applyVendorProposal()` satu-satunya jalur status yang dikecualikan dari larangan PO aktif (G-193). Dijaga `VendorProposalSingleWriterGuardTest` (K14, K15) dan `WorkSessionLockPatternGuardTest` (K16). Seed tetap 58 / 183.
> - **Migrasi baru yang merujuk `vendor_work_items`, `work_sessions`, atau `purchase_orders` WAJIB ikut digulung lebih dulu di test migrasi** (MySQL: `WorkSessionMigrationMySqlTest`, `PurchaseOrderMigrationMySqlTest`, `VendorWorkConcurrencyMySqlTest` M126; SQLite: `PurchaseOrderSchemaTest`, `WorkSessionSchemaTest`, `VendorWorkSchemaTest`), kalau tidak MySQL menolak `drop table` (galat 3730).

#### Catatan Fase 6 (rancangan 24 Oktober 2026; tabelnya sudah dimigrasi)

> **Rancangan awal checkpoint 6.0** (24 Oktober 2026, issue #200; keputusan pemilik G-196, G-197, G-199, G-203 dan seterusnya di ROADMAP §20D), dipertahankan sebagai jejak keputusan. Tabel Fase 6 di bawah ini **sudah dimigrasi** (6.2a sampai 6.11c); bentuk nyatanya ada di catatan per checkpoint di atas dan di bawah, dan bila berbeda catatan itu yang berlaku (`asset_depreciations` tetap Fase 9). Tanda "boleh disesuaikan di 6.12" ditutup 29 November 2026 **tanpa perubahan skema** (Q-J1 = A, G-351).

- **`asset_maintenance_schedules` sudah nyata sejak 6.2a** (25 Oktober 2026, issue #204; kolom lengkap di §4.2): tabel ini dipindah dari rencana menjadi tabel nyata, lengkap dengan `tenant_id`, `is_active`, jangkar, dan pelaku; tanpa Jenis Pekerjaan (G-215). `tenant_id` dan `asset_id` tak berubah, `next_due_at`/`last_maintained_at` hanya berubah lewat penulis resmi (model). **Penonaktifan oleh hibah (6.2d, G-227, G-232):** BA final hibah (`InterTenantGrantor::closeAtOrigin()`) menonaktifkan jadwal aset asal lewat `MaintenanceScheduleEditor::deactivateForGrant()` (hanya `is_active` dan `updated_by`; kolom lain utuh); tanpa kolom jejak khusus (K6/G-236) dan tanpa migrasi. Bagian lain dari rencana di bawah tetap rencana.
- **`tenant_id` + `TenantScope` untuk semua tabel Fase 6** (G-203, ADR-0001; preseden `asset_transfers` 5.1a). Tabel §5.2 hanya menuliskan `tenant_id` pada `purchase_orders` dan `po_number_counters`; rencananya ditambahkan juga ke `work_sessions`, `asset_maintenances` _(sudah dikerjakan di 6.3a: catatan di atas)_, `purchase_order_items`, `vendor_status_proposals`, `follow_up_items`, dan ~~`asset_maintenance_schedules`~~ _(sudah dikerjakan di 6.2a: tabel nyata dengan `tenant_id`, lihat §4.2)_. Kunci asing ke tabel nyata **`partners`** (bukan `mitra`, nama yang masih tertulis di ERD §5).
- **`work_sessions`** (G-199, G-202): tambahan kolom `first_work_at` (jam mulai pertama yang tercatat di sesi itu; dasar hitungan 60 hari), `closed_at` (sudah ada), dan `closed_reason` (`petugas` | `otomatis` | `po_dibatalkan`). Penutupan otomatis **dihitung saat dibaca** tanpa penjadwal (pola G-85): `closed_at` bisa tertinggal kosong untuk sesi yang tak pernah disentuh, jadi status wajib dibaca dari perhitungan. `token_hash` memakai `COLLATE utf8mb4_bin` (D-08, ADR-0013 yang akan ditulis di 6.7-dok). Kolom `last_activity_at` bukan lagi dasar penutupan (digantikan G-199); ~~apakah kolom itu dipertahankan untuk keperluan lain **belum diputuskan**~~ _(DIPUTUSKAN 6 November 2026, 6.7-dok, Q7 = A: kolom TIDAK dibuat; `token_expires_at` juga tidak dibuat, Q6 = A; bentuk final di "Catatan 6.7-dok" di atas)_. Satu sesi terbuka per PO (G-202), dijaga database.
- **Pembayaran PO** (G-196): tabel baru hanya-tambah (tanggal, nominal, berkas invoice/bukti) menggantikan kolom tunggal `invoice_path`; `payment_status` (Belum Dibayar | Dibayar Sebagian | Lunas) **dihitung** dari jumlah pembayaran dibanding total PO, bukan diisi bebas. _(Diwujudkan 6.11c, 19 November 2026: tabel `purchase_order_payments`, lihat Catatan 6.11c di §5.2; kelebihan bayar ditolak, banyak invoice, koreksi lewat baris pembatalan.)_
- **`asset_maintenances.cost`** (G-197): jalur vendor = `total_price` baris PO; jalur internal = isian. Kapitalisasi BR-150/DD-35 ke `asset_depreciations` ditunda ke Fase 9 dengan penjaga yang mencegahnya terlewat diam-diam. _(Amandemen Q-G5 = A, G-343, dicatat di 6.11e: jalur vendor TIDAK membuat baris `asset_maintenances` dan biayanya tidak disalin; Riwayat Pemeliharaan membacanya dari baris PO.)_
- **Penulis `asset_maintenance_schedules` (6.11e, issue #315, G-349; TANPA migrasi):** tetap HANYA `MaintenanceScheduleEditor`. Tanggal maju lewat dua jalan: pencatatan pemeliharaan internal (`applyMaintenance`, 6.3a) dan PO Ditutup dengan "Perbarui jadwal aset PO ini" (`applyVendorCompletion`, dipanggil `VendorCompletionScheduleAdvancer` di transaksi Ditutup; `last_maintained_at` = tanggal selesai vendor menurut WIB, `updated_by` = pengunggah). Jadwal dikunci lewat kunci utama sesudah aset, PO, baris PO, dan usulan.
- **`purchase_orders.status`** mengikuti satu peta transisi di enum; "PO aktif" = Terbit, Dalam Pengerjaan, Selesai (G-192; Ditutup dan Dibatalkan tidak aktif). Satu aset paling banyak satu PO aktif, dijaga penanda di baris aset + UNIQUE database (G-195; DIWUJUDKAN di 6.5a, lihat catatan di atas).

> **Catatan 6.11a (18 November 2026, issue #305; tingkat A; ROADMAP G-343, G-344): Draft Konfirmasi di `purchase_orders`.** Migrasi `2026_11_18_010001` menambah empat kolom NULL (tanpa pengisian mundur: PO yang ada belum Selesai): `confirmation_issued_at` TIMESTAMP, `confirmation_issued_by` CHAR(36) dengan kunci asing RESTRICT ke `users` bernama eksplisit `po_confirmation_issued_by_foreign`, `confirmation_me_name` VARCHAR(100) (nama petugas M&E yang diketik, wajib), dan `confirmation_scan_path` VARCHAR(255) (scan Draft Konfirmasi ber-TTD, disk privat, jalur `purchase-orders/{tenant}/{po}/confirmation/{uuid}.{ext}`). Keempatnya ISI-SEKALI dan hanya ditulis `PurchaseOrderLifecycle` di dalam `PurchaseOrder::unlocking()` (penjaga K25); `issueConfirmation()` mengisi tiga yang pertama pada PO Selesai TANPA menaikkan `revision` dan tanpa event, `close()` mengisi jalur scan bersama transisi Ditutup. Tanpa indeks dan tanpa UNIQUE (galat MySQL 1553 tidak berlaku). `down()`: MySQL membuang kunci asing menurut nama, SQLite menurut kolom. Test migrasi yang menggulung `purchase_orders` per `--path` wajib menggulung migrasi ini PALING dulu. `vendor_status_proposals.auto_rejection` memakai nilai `po_ditutup` (kolom sudah ada sejak 6.9b-1). Tabel pembayaran: lihat Catatan 6.11c di bawah.

> **Catatan 6.11c (19 November 2026, issue #309; tingkat A, aturan uang; ROADMAP G-346, G-347): tabel `purchase_order_payments` (migrasi `2026_11_19_010001`).** HANYA-TAMBAH (`AppendOnly`, `UPDATED_AT = null`) dengan dua jenis baris. PEMBAYARAN: `paid_on` DATE dan `amount` DECIMAL(18,2) (> 0) terisi, `voids_payment_id` kosong, `invoice_path` VARCHAR(255) opsional (disk privat, jalur `purchase-orders/{tenant}/{po}/payments/{uuid7}.{ext}`), `note` TEXT opsional (maks 1000). PEMBATALAN: `voids_payment_id` menunjuk satu baris pembayaran asal PO yang sama, `note` (alasan, wajib, maks 1000), `paid_on`/`amount`/`invoice_path` NULL (nominal dibaca dari baris asal supaya penjumlahan hanya memakai bilangan positif). Kolom lain: `id` CHAR(36), `tenant_id`, `purchase_order_id`, `created_by`, `created_at`. Kunci asing RESTRICT bernama eksplisit `pop_tenant_foreign`, `pop_order_foreign`, `pop_voids_foreign` (ke tabel sendiri), `pop_created_by_foreign`. Indeks: UNIQUE `pop_voids_unique (voids_payment_id)` (satu pembatalan per baris asal), `pop_order_created_idx (purchase_order_id, created_at)`, `pop_tenant_idx (tenant_id)`. TANPA CHECK constraint (bentuk dua jenis baris dijaga hook `creating` model dan penulis) dan TANPA kolom `payment_status` (dihitung: `PurchaseOrderPaymentState`). `down()` di MySQL membuang keempat kunci asing menurut nama lebih dulu (UNIQUE menopang kunci asing; membuang indeks itu SENDIRIAN galat 1553, sedangkan pembuangan FK lebih dulu bersifat defensif karena `dropIfExists` tidak terkena 1553, G-347 b), SQLite langsung `dropIfExists`. Migrasi ini merujuk `purchase_orders`, jadi test migrasi yang menggulung `purchase_orders` per `--path` wajib menggulungnya PALING dulu (enam test: `PurchaseOrderSchemaTest`, `PurchaseOrderMigrationMySqlTest`, `WorkSessionSchemaTest`, `WorkSessionMigrationMySqlTest`, `VendorWorkSchemaTest`, `VendorWorkConcurrencyMySqlTest` M126). Nominal satu pembayaran paling banyak 12 digit bulat + 2 desimal; total PO tidak dibatasi selain `decimal(18,2)`. Tidak ada pengisian mundur dan tidak ada kapabilitas baru (`po.payment.record`/`po.payment.view` sudah di seed; seed tetap 58 / 183).

### 5.3 Penghapusan, hibah, penggantian

| Tabel                | Kolom kunci                                                                                                                                                                                                                              | Dasar                       |
| -------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------- |
| `asset_disposals`    | `asset_id`, `disposal_type` (penghapusan\|hibah), `reason`, `ba_status` (draft\|final), `ba_number`, `ba_scan_path`, **4 penandatangan** (pelaksana, inventaris, sarpras, romo) — hibah antar tenant memakai 3 penandatangan tenant asal | BR-24–28, **DD-39**, BR-154 |
| `asset_replacements` | `old_asset_id`, `new_asset_id`, `replaced_at`, `reason`                                                                                                                                                                                  | BR-29                       |

### 5.4 Penyusutan

| Kolom                                                                          | Isi                                             | Dasar                  |
| ------------------------------------------------------------------------------ | ----------------------------------------------- | ---------------------- |
| `asset_id`, `fiscal_year`                                                      | Aset + tahun buku (Jan–Des)                     | BR-98                  |
| **`track`**                                                                    | `pembukuan` \| `pajak` — 1 aset = 2 baris/tahun | **DD-15**, BR-95       |
| **`row_type`**                                                                 | `normal` \| `penyesuaian` \| `penghentian`      | **DD-16**, BR-102      |
| `opening_value`, `depreciation_amount`, `closing_value`, `useful_life_applied` | Angka per baris                                 | FR-17 tahap 5          |
| `residual_value`                                                               | Rp 1 (pembukuan) / Rp 0 (pajak)                 | BR-96                  |
| `ba_number`, `stopped_at`, `remaining_book_value`                              | Hanya baris `penghentian`                       | BR-104                 |
| `adjustment_reason`, `adjusts_depreciation_id`                                 | Hanya baris `penyesuaian`                       | BR-102, BR-150, BR-172 |

> **DD-19 — keunikan bukan lagi (aset + tahun buku).** Satu aset di satu tahun buku bisa punya baris pembukuan, baris pajak, **dan** beberapa baris penyesuaian. Constraint uniknya tidak sesederhana kelihatannya — lihat Isu **D-03**.

### 5.5 Audit tiga tingkat (DD-13)

| Tabel                       | Kolom kunci                                                                                                                                                                                                                                        | Dasar                                          |
| --------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------- |
| `stock_opname_periods`      | `tenant_id`, `name`, `status` (berjalan\|ditutup), `opened_by`, `closed_at`, `ba_scan_path`                                                                                                                                                        | BR-76, BR-92                                   |
| `stock_opname_period_rooms` | `stock_opname_period_id`, `location_id` — daftar ruangan wajib diaudit, dipilih **manual**                                                                                                                                                         | BR-76                                          |
| `audit_sessions`            | `stock_opname_period_id`, `location_id`, `auditor_id`, `started_at`, `closed_at`, `status` (berjalan\|tergantung\|ditutup)                                                                                                                         | BR-77–80                                       |
| `asset_audit_logs`          | `audit_session_id`, `asset_id`, `scanned_at`, `result`, `note`                                                                                                                                                                                     | BR-82                                          |
| `audit_findings`            | `stock_opname_period_id`, `asset_id` null, `finding_type`, `note`, **`merged_into_finding_id`**, `status` (terbuka\|ditutup\|**ditindaklanjuti_proses_terpisah**), `related_transaction_type`+`related_transaction_id`, `closed_by`, `closed_note` | **DD-14**, **DD-45**, BR-84, BR-160, NFR-11/12 |

### 5.6 Lintas tenant

> **Diperbarui 12 Oktober 2026 ([ADR-0012](../adr/0012-hibah-antar-tenant-dan-buku-dua-sisi.md), checkpoint 5.5-dok).** Buku Perpindahan bukan lagi "Bersama": ia **tabel transaksi dua sisi**. Seluruh bagian Buku di bawah ini **diwujudkan di checkpoint 5.5a (12 Oktober 2026, issue #172)**: tiga tabel dan kolom `borrowers.internal_tenant_id` sudah bermigrasi (`2026_10_12_091220` sampai `091223`). Penyimpangan dari rencana: CHECK `from_tenant_id <> to_tenant_id` TIDAK dibuat (di MySQL 8 berjalan walau kolom dipakai kunci asing RESTRICT, tetapi SQLite tak dapat menambahkannya lewat ALTER dan Blueprint tak punya CHECK; ditegakkan di event `creating` model); `from_asset_number`/`to_asset_number` string(24), `from_room_text`/`to_room_text` string(150), `item_description` string(255), `transfer_number` string(30); indeks bernama `itt_*`. 5.5a lengkap (tahap 2, 12 Oktober 2026): sambungan Recorder/Returner, validasi `internal_tenant_id` di Master Peminjam, seeder, perintah backfill `transfers:backfill-inter-tenant-loans`, dan test MySQL M32 sampai M39.

| Tabel                                       | Kelas                  | Kolom kunci                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                     | Dasar             |
| ------------------------------------------- | ---------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------- |
| `inter_tenant_transfers` (Buku Perpindahan) — **Diwujudkan 5.5a** | **Transaksi dua sisi** | `id`; `transfer_number` UNIQUE (per tenant asal per tahun, mis. `SY-BP-2026-0001`); `type` string(20) (`pinjam`\|`hibah`); `status` string(30) (`diajukan`\|`berjalan`\|`dikembalikan`\|`ditutup_di_asal`\|`terbit_di_tujuan`\|`selesai`\|`dibatalkan` _(ditambah keputusan pemilik 12 Okt 2026, G-168 butir 4: status akhir hibah yang dibatalkan, string tanpa migrasi; enum PHP `InterTenantTransferStatus` menambah kasus `Dibatalkan` saat 5.6a)_; **tanpa** "tertahan", yang tampilan turunan); `from_tenant_id`, `to_tenant_id` (FK `tenants` RESTRICT; CHECK keduanya berbeda **hanya penjaga cadangan dan pola baru** -- DIBATALKAN di 5.5a: berjalan di MySQL 8 tetapi tidak di SQLite (ALTER ADD CONSTRAINT tidak ada) dan Blueprint tak punya CHECK; ditegakkan di event `creating` model, G-161, G-167); `from_asset_id` (FK `assets` RESTRICT); `to_asset_id` (nullable, FK); `to_draft_id` (nullable, **tanpa FK**, dengan indeks biasa: `AssetFinalizer` menghapus permanen draft saat finalisasi); `asset_loan_id` (nullable, FK `asset_loans` RESTRICT, UNIQUE); `from_asset_number`, `to_asset_number`; **`from_room_text`, `to_room_text`** (teks cuplikan saat kejadian, bukan FK; `to_room_text` kosong untuk pinjam); `item_description` (untuk pinjam = nama Jenis Barang + "(name_note)" bila ada, G-160/G-167); `note`; `created_by`; `backfilled_at`; timestamps. Indeks: (`from_tenant_id`, `created_at`), (`to_tenant_id`, `created_at`), (`from_tenant_id`, `status`), (`to_tenant_id`, `status`), `from_asset_id` | **DD-50**, BR-175, ADR-0012 |
| `inter_tenant_transfer_steps` — **Diwujudkan 5.5a** | **Hanya-tambah**       | `id`; `inter_tenant_transfer_id` (FK RESTRICT); `from_tenant_id`, `to_tenant_id` (salinan dari induknya, untuk scope dua sisi); `step`; `actor_id`; `occurred_at`; `created_at` (tanpa `updated_at`). UNIQUE (`inter_tenant_transfer_id`, `step`) bernama pendek eksplisit `itt_steps_transfer_step_unique`                                                                                                                                                                                                                                                                                                                                                                  | ADR-0012 butir 8  |
| `inter_tenant_transfer_counters` — **Diwujudkan 5.5a** | **Bertenant**          | Penghitung nomor perpindahan; `tenant_id` + `year`; UNIQUE (`tenant_id`, `year`); pola `asset_number_counters`                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                | ADR-0012 butir 10 |
| `borrowers.internal_tenant_id` — **Diwujudkan 5.5a** | (kolom tambahan)       | CHAR(36) nullable, FK `tenants` RESTRICT, berindeks. Menandai Peminjam "Internal — Tenant [Kode]" (BR-155, DD-40); menggantikan `is_internal_tenant` pada sketsa `database-schema.mmd`                                                                                                                                                                                                                                                                                                                                                                                                                                                      | BR-155, DD-40     |
| `central_write_logs` (Jejak Penulisan)      | **Bersama**            | `tenant_id` asal, `actor_id`, `table_name`, `record_id`, `written_at`                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                              | **DD-52**, BR-180 |

> **Isolasi Buku (ADR-0012 butir 5).** Catatan Buku hanya terlihat oleh tenant aktif yang menjadi asal atau tujuannya, lewat global scope seketat `TenantScope` (melempar galat bila tidak ada tenant aktif; tanpa `TenantContext::runWithout()`). Tenant tujuan melihat baris Pinjam sebatas cuplikan tanpa tautan ke aset, ditambah (keputusan pemilik 12 Okt 2026, G-168 butir 2) status Buku, nomor perpindahan, dan tanggal langkah; daftar putih tetap tanpa `from_room_text`, `note`, `from_asset_id`, `asset_loan_id`, nama pelaku. Pembatasan "tabel bersama hanya ditulis Admin" tidak berlaku untuk Buku; Buku ditulis satu pintu penulis (`InterTenantTransferLedger`).
>
> **Status "Dibatalkan" (keputusan pemilik 12 Okt 2026, G-168 butir 4) -- Diwujudkan 5.6 tahap A1 (13 Okt 2026).** Catatan hibah yang dibatalkan (hanya selama Diajukan, G-92) berstatus akhir `dibatalkan` (kasus enum `InterTenantTransferStatus::Dibatalkan`, peringkat 7), tetap terlihat di kedua tenant sebagai riwayat; kondisi "Dalam Proses Hibah Antar Tenant" dilepas otomatis; alasan di `cancel_reason`, pelaku dan waktu di langkah `dibatalkan` (G-171). Kondisi "Dalam Proses" berlaku sampai `selesai`, bukan berhenti saat Dihibahkan terpasang (G-168 butir 3).
>
> **Kolom dan tabel Hibah (Diwujudkan 5.6 tahap A1, migrasi `2026_10_12_151510` dan `2026_10_12_151511`; G-172).** `inter_tenant_transfers` mendapat `ba_number` string(100), `ba_status` string(10) (`draft`\|`final`), `document_path` string(255), `cancel_reason` text (semua kosong untuk Pinjam; tanpa kolom tanggal BA, tanggalnya = tanggal langkah Ditutup di Asal); kolom turunan (virtual) `open_grant_asset_id` = `from_asset_id` hanya untuk hibah yang bukan `selesai`/`dibatalkan`, dengan UNIQUE `itt_open_grant_asset_unique` (satu aset paling banyak satu hibah aktif); UNIQUE `itt_to_asset_id_unique` pada `to_asset_id`. Tabel baru `inter_tenant_grant_valuations` (hanya-tambah, dua sisi): `id`; `inter_tenant_transfer_id` (FK RESTRICT, UNIQUE); `from_tenant_id`, `to_tenant_id` (salinan); `purchase_price`, `other_costs`, `acquisition_value` decimal(18,2); `acquired_day`/`acquired_month` tinyint, `acquired_year` smallint; `useful_life_years` tinyint; `tax_group` string(3); `book_value_accounting`, `book_value_tax` decimal(18,2); `created_at` (semua nilai boleh kosong). Ditulis tenant asal saat BA final, dibaca tujuan lewat scope dua sisi. Penjaga model: induk dan potret hanya dibuat tenant asal; langkah dibuat tenant sisi pemilik langkahnya (Hibah: `terbit_di_tujuan` dan `selesai` oleh tujuan); lihat ADR-0012 Klarifikasi tahap ketiga butir i.
>
> **Sisi tujuan Hibah (checkpoint 5.6b, G-177 sampai G-181).** Terima Hibah menulis lewat `InterTenantGrantReceiver` (buka dan buang draft) dan `AssetFinalizer` (finalisasi draft hibah) dengan Ledger sebagai satu-satunya penulis Buku: `recordGrantDraftOpened()` mengisi `to_draft_id` (baris menjadi Tertahan), `recordGrantDraftDiscarded()` mengosongkannya, dan `recordGrantReceived()` menulis langkah `terbit_di_tujuan` + `selesai` BERPASANGAN lalu induk -> `selesai` dengan `to_asset_id`, `to_asset_number`, `to_room_text`, dan `to_draft_id` dikosongkan, semuanya dalam SATU transaksi dengan INSERT aset baru dan DELETE draft. Status `terbit_di_tujuan` tidak pernah disimpan sebagai status induk (peta ditutup_di_asal -> selesai). Penjaga model menolak `to_asset_id` yang bukan aset milik `to_tenant_id` (S2); UNIQUE `to_asset_id` dan UNIQUE langkah menjadi lapis terakhir dan dipetakan ke `grant_already_received`. Nilai aset baru dihitung `GiftValuationResolver` dari potret `inter_tenant_grant_valuations` (tujuan tidak membaca `assets` asal); umur sisa tidak disimpan.
>
> **Langkah (ADR-0012 butir 8).** Pinjam: `diajukan` dan `berjalan` ditulis bersama saat peminjaman dicatat; `dikembalikan` dan `selesai` bersama saat pengembalian, dalam transaksi yang sama. "Pengembalian Pinjam" (DD-50) bukan jenis tersendiri.
>
> `central_write_logs` lahir dari asumsi multi-database yang dimaknai ulang di bawah ADR-0001 — lihat Isu **D-05**. Dasar Buku dijawab Isu **D-04** (diputuskan ADR-0012).
>
> **Penulis tabel bersama** _(baru 16 Sep 2026; Buku dikecualikan sejak 12 Okt 2026, ADR-0012 butir 6)_: seluruh tabel data induk bersama hanya ditulis Admin (pembatasan per tabel tetap berlaku, contoh Mitra). Pelaku, tenant asal, dan waktu tiap penulisan tampil di riwayat tabelnya. Lihat `docs/architecture/overview.md` § Data Ownership.

---

## 6. Phase 2 — Tabel yang Boleh Dibuat Sekarang

Tujuh tabel. Tidak ada tabel Group C+ dalam daftar ini.

### 6.1 `tenants`

| Kolom                       | Tipe           | Ketentuan                                               |
| --------------------------- | -------------- | ------------------------------------------------------- |
| `id`                        | CHAR(36)       | PK, UUIDv7                                              |
| `code`                      | VARCHAR(8)     | UNIQUE — `SY`, `JP`, `AG`                               |
| `name`                      | VARCHAR(150)   | NOT NULL                                                |
| `type`                      | ENUM           | `paroki`, `kapel`, `stasi`                              |
| `color_token`               | VARCHAR(32)    | Identitas warna tenant (K-03) — token, bukan hex mentah |
| `address`                   | VARCHAR(500) NULL | Alamat Penerbit lembar PO, boleh baris baru (6.6c); hanya `TenantIdentitySeeder` yang menulis |
| `phone`                     | VARCHAR(30) NULL  | Telepon Penerbit lembar PO (6.6c)                    |
| `logo_path`                 | VARCHAR(255) NULL | Relatif ke `public/`, pola `images/tenant-logos/{kode-huruf-kecil}.png`; diperiksa pola + keberadaan berkas saat dibaca `TenantLetterhead` (6.6c) |
| `is_active`                 | TINYINT(1)     | default 1                                               |
| `deleted_at`                | TIMESTAMP NULL | DD-05                                                   |
| `created_at` / `updated_at` | TIMESTAMP      |                                                         |

> **Catatan 6.6c (5 November 2026, issue #251; G-294, G-296):** migrasi `2026_11_05_010002` menambah `address`, `phone`, `logo_path` (semuanya NULL, TANPA indeks/UNIQUE). Penulisnya HANYA `TenantIdentitySeeder` (idempoten; hanya nilai non-null yang menimpa); `TenantSeeder` sengaja tidak memuatnya. Bentuk payload lembar hanya lewat `TenantLetterhead::for()`; `active_tenant` di props bersama tetap empat kunci. Data SY diberikan pemilik; JP dan AG masih kosong (diisi pemilik).

Seed: 3 baris. **Tanpa** kolom `parent_id` — BR-167 melarang pewarisan hak dari hierarki tenant, dan menaruh kolom itu di skema mengundang orang menulis query yang mewarisi.

### 6.2 `users`

| Kolom               | Tipe           | Ketentuan                                                   |
| ------------------- | -------------- | ----------------------------------------------------------- |
| `id`                | CHAR(36)       | PK                                                          |
| `name`              | VARCHAR(150)   | NOT NULL                                                    |
| `email`             | VARCHAR(191)   | UNIQUE                                                      |
| `email_verified_at` | TIMESTAMP NULL | bawaan Laravel                                              |
| `password`          | VARCHAR(255)   | Akun dibuat Admin — **tidak ada registrasi publik** (FR-21) |
| `is_active`         | TINYINT(1)     | Nonaktifkan akun = cabut seluruh akses sekaligus            |
| `remember_token`    | VARCHAR(100)   |                                                             |
| `deleted_at`        | TIMESTAMP NULL | Hapus pengguna **tidak tersedia** di UI                     |

Migration bawaan Laravel diubah: PK jadi UUID, tambah `is_active` dan `deleted_at`.

### 6.3 `roles`

| Kolom        | Tipe           | Ketentuan                                                                                |
| ------------ | -------------- | ---------------------------------------------------------------------------------------- |
| `id`         | CHAR(36)       | PK                                                                                       |
| `code`       | VARCHAR(50)    | UNIQUE — `admin`, `inventaris`, `sarpras`, `bendahara`, `sekretariat`, `romo`, `auditor` |
| `name`       | VARCHAR(100)   | Label bahasa Indonesia                                                                   |
| `is_system`  | TINYINT(1)     | 1 untuk ketujuh role bawaan — tidak dapat dihapus                                        |
| `deleted_at` | TIMESTAMP NULL |                                                                                          |

Tepat 7 baris seed. Penambahan role di luar lingkup sistem (FR-21 Batasan).

### 6.4 `permissions`

| Kolom         | Tipe         | Ketentuan                                                                      |
| ------------- | ------------ | ------------------------------------------------------------------------------ |
| `id`          | CHAR(36)     | PK                                                                             |
| `code`        | VARCHAR(80)  | UNIQUE — kapabilitas domain: `asset.view`, `audit.execute`, `po.upload-signed` |
| `group_name`  | VARCHAR(50)  | Pengelompokan untuk UI kelola role                                             |
| `description` | VARCHAR(255) |                                                                                |

~30 baris untuk mulai (angka awal Agustus 2026; **sejarah**, sudah dilampaui -- sejak 16 September 2026 target dan seed-nya 57 baris, lihat paragraf berikut). **Bukan ratusan, dan bukan ID screen** (ADR-0003).

_(baru 16 Sep 2026)_ Target setelah matriks PRD-10 diperluas: **57 baris** — 36 kapabilitas tindakan asal, 6 kapabilitas tindakan baru, dan 15 kapabilitas lihat per modul. Seed-nya dikerjakan terpisah dari perubahan dokumen ini.

### 6.5 `role_permissions`

| Kolom           | Tipe     | Ketentuan                             |
| --------------- | -------- | ------------------------------------- |
| `role_id`       | CHAR(36) | FK → `roles`, ON DELETE CASCADE       |
| `permission_id` | CHAR(36) | FK → `permissions`, ON DELETE CASCADE |

`PRIMARY KEY (role_id, permission_id)`. Tanpa kolom `id` sendiri.

### 6.6 `user_tenant_roles`

| Kolom        | Tipe      | Ketentuan      |
| ------------ | --------- | -------------- |
| `id`         | CHAR(36)  | PK             |
| `user_id`    | CHAR(36)  | FK → `users`   |
| `tenant_id`  | CHAR(36)  | FK → `tenants` |
| `role_id`    | CHAR(36)  | FK → `roles`   |
| `granted_at` | TIMESTAMP |                |
| `granted_by` | CHAR(36)  | FK → `users`   |

```sql
UNIQUE KEY uq_user_tenant (user_id, tenant_id)   -- ADR-0002
INDEX      idx_tenant_role (tenant_id, role_id)
```

Constraint `UNIQUE(user_id, tenant_id)` adalah wujud ADR-0002 di database. Ia yang membuat kalimat MRD Section 8 _"Cabut satu role → akses pengguna ke tenant tersebut hilang"_ benar secara harfiah.

### 6.7 `user_tenant_role_events`

| Kolom        | Tipe         | Ketentuan                                            |
| ------------ | ------------ | ---------------------------------------------------- |
| `id`         | CHAR(36)     | PK                                                   |
| `user_id`    | CHAR(36)     | FK → `users`                                         |
| `tenant_id`  | CHAR(36)     | FK → `tenants`                                       |
| `role_id`    | CHAR(36)     | FK → `roles` — role yang terlibat pada peristiwa itu |
| `event`      | ENUM         | `granted`, `revoked`, `reactivated`, `role_changed`  |
| `actor_id`   | CHAR(36)     | FK → `users` — pelaku                                |
| `note`       | VARCHAR(255) |                                                      |
| `created_at` | TIMESTAMP    | **Tanpa `updated_at`** — append-only                 |

Tanpa tabel ini, pemberian ulang role akan mengaktifkan kembali baris `user_tenant_roles` yang sama dan riwayat lama hilang — padahal layar **Detail Pengguna** (dibuka dari Daftar Pengguna) membutuhkannya (ADR-0003, klarifikasi 16 September 2026). _(diubah 16 Sep 2026)_

Label peristiwa di antarmuka: `granted` = diberikan, `revoked` = dicabut, `reactivated` = diaktifkan kembali, `role_changed` = diganti. `role_changed` ditulis oleh tindakan Ganti Role (PRD-10).

`tenant_id` di tabel ini adalah **lingkup peristiwa**, bukan penanda kepemilikan data: tabel ini tidak memakai scope tenant aktif, sama seperti `user_tenant_roles`.

### 6.9 `user_identity_events` _(baru 16 Sep 2026)_

Riwayat perubahan nama dan email akun (PRD-10 § Identitas Akun Sendiri). Hanya-tambah. **Dokumen saja** — migrasinya milik checkpoint 2.8 Profil/Kata Sandi/403/404, bukan sesi perbaikan dokumen.

| Kolom        | Tipe         | Ketentuan                                         |
| ------------ | ------------ | ------------------------------------------------- |
| `id`         | CHAR(36)     | PK                                                |
| `user_id`    | CHAR(36)     | FK → `users` — akun yang berubah                  |
| `field`      | ENUM         | `name`, `email`                                   |
| `old_value`  | VARCHAR(191) |                                                   |
| `new_value`  | VARCHAR(191) |                                                   |
| `actor_id`   | CHAR(36)     | FK → `users` — pelaku (pemilik akun atau Admin)   |
| `created_at` | TIMESTAMP    | **Tanpa `updated_at`** — append-only              |

Tanpa `tenant_id`: akun tidak bertenant, dan perubahan identitas berlaku di seluruh tenant. Dibaca layar Detail Pengguna bersama `user_tenant_role_events`.

### 6.8 Yang TIDAK dibuat di Phase 2

`assets`, `locations`, `master_categories`, `master_statuses`, dan seluruh tabel Group C ke atas. Dashboard dan Tugas Saya mengambil datanya dari **fixture provider** (ADR-0004), bukan dari tabel domain.

---

## 7. Isu Desain yang Perlu Keputusan

> **Status 6 September 2026.** Lima dari delapan isu sudah diputuskan dan diratifikasi di
> [ADR-0007](../adr/0007-konvensi-skema-mysql.md): **D-01, D-02, D-06, D-07, D-08**.
> Dua sisanya — **D-03, D-04** — sengaja ditunda sampai group masing-masing dikerjakan. **D-05** diputuskan 24 September 2026 (lihat §9). **D-04 diputuskan 12 Oktober 2026** lewat ADR-0012 (lihat §9); tinggal D-03.
> Analisis di bawah dipertahankan apa adanya sebagai jejak pertimbangan; keputusan final ada di ADR-0007.

Delapan hal di bawah ini akan menggigit kalau diputuskan asal. Enam di antaranya lahir langsung dari perpindahan PostgreSQL → MySQL dan multi-DB → single-DB.

### D-01 · Bentuk UUID pada InnoDB

AD-03 mewajibkan UUID, ADR-0006 memilih MySQL. InnoDB menyimpan tabel **berurutan menurut primary key** (clustered index). UUIDv4 yang acak berarti setiap INSERT jatuh di posisi acak — halaman terpecah, indeks membengkak, tulis melambat seiring tabel membesar. PostgreSQL tidak begini karena heap-nya tidak clustered.

| Opsi                  | Kelebihan                                                                                                      | Kekurangan                                                                                                         | Saran                                                                 |
| --------------------- | -------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------ | --------------------------------------------------------------------- |
| **UUIDv7 CHAR(36)**   | Terurut waktu → INSERT selalu di ujung, tidak ada page split. Terbaca mata saat debug. Didukung `Str::uuid7()` | 36 byte per PK, ikut ke setiap secondary index                                                                     | **Pakai ini.** Biaya ruang jauh lebih murah daripada biaya page split |
| UUIDv4 CHAR(36)       | Paling tidak dapat ditebak                                                                                     | Page split parah di `assets`, `asset_status_histories`, `asset_audit_logs` — tabel yang justru paling banyak baris | Hindari                                                               |
| UUIDv7 BINARY(16)     | Paling irit ruang & indeks                                                                                     | Tidak terbaca tanpa konversi; setiap query manual perlu `HEX()`; error message jadi sulit dilacak                  | Hanya bila nanti terbukti ruang jadi masalah                          |
| BIGINT auto-increment | Tercepat, terkecil                                                                                             | **Melanggar AD-03**, dan ID mudah ditebak — di sistem multi-tenant itu risiko nyata                                | Butuh ADR baru bila mau                                               |

### D-02 · Partisi riwayat status per tahun (DD-04, NFR-08)

MySQL punya dua batasan keras yang tidak ada di PostgreSQL:

1. **Setiap unique/primary key pada tabel terpartisi wajib memuat kolom partisi.** PK `id` saja tidak cukup — harus `(id, tahun)`.
2. **Foreign key tidak didukung sama sekali pada tabel InnoDB terpartisi.** `asset_status_histories.asset_id` tidak bisa jadi FK.

| Opsi                                | Kelebihan                                                                                                                        | Kekurangan                                                                                    | Saran                                                                                                                                                                       |
| ----------------------------------- | -------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Tunda partisi, siapkan kolomnya** | Tabel tetap punya FK dan PK normal. Kolom `fiscal_year` diisi sejak awal, jadi partisi bisa ditambahkan nanti tanpa migrasi data | NFR-08 belum benar-benar terpenuhi hari ini                                                   | **Pakai ini.** Volume 1.635 aset × beberapa perubahan status per tahun tidak akan menyentuh batas performa dalam beberapa tahun. Partisi sekarang membuang FK tanpa imbalan |
| Partisi sekarang                    | NFR-08 terpenuhi harfiah                                                                                                         | Kehilangan seluruh FK di tabel riwayat terbesar; PK jadi komposit; Eloquent perlu penyesuaian | Hanya bila ada target volume konkret                                                                                                                                        |
| Ganti dengan index + arsip tahunan  | Tanpa batasan MySQL apa pun                                                                                                      | Bukan partisi — perlu catatan deviasi terhadap NFR-08                                         | Alternatif jujur bila partisi ditolak permanen                                                                                                                              |

> Apa pun pilihannya, **isi `fiscal_year` sejak baris pertama**. Menambahkannya belakangan berarti backfill jutaan baris.

### D-03 · Keunikan baris penyusutan (DD-19)

Aturannya: satu aset per tahun buku boleh punya **satu** baris `normal` per jalur, tapi **banyak** baris `penyesuaian`, plus satu baris `penghentian`. PostgreSQL menyelesaikan ini dengan partial unique index (`WHERE row_type = 'normal'`). **MySQL tidak punya partial index.**

| Opsi                                | Kelebihan                                                                                                                                                         | Kekurangan                                                                                                                                          | Saran                                                            |
| ----------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------- |
| **Generated column + unique index** | Ditegakkan database. `uniq_key` = `CONCAT(asset_id,'-',fiscal_year,'-',track)` bila `row_type='normal'`, selain itu NULL — MySQL mengabaikan NULL di unique index | Kolom tambahan yang perlu dijelaskan ke pembaca skema berikutnya                                                                                    | **Pakai ini.** Satu-satunya cara menegakkannya di level database |
| Validasi di application layer saja  | Skema bersih                                                                                                                                                      | Baris ganda bisa lolos lewat seeder, impor, atau job tahunan yang jalan dua kali — dan penyusutan ganda adalah kesalahan yang mahal untuk ditemukan | Tidak cukup sendirian                                            |
| `sequence_no` di unique key         | Sederhana                                                                                                                                                         | Tidak mencegah dua baris `normal` — hanya membuatnya legal                                                                                          | Tidak menyelesaikan masalah                                      |

### D-04 · `inter_tenant_transfers` — dasar rancangannya berubah

> **DIPUTUSKAN pemilik proyek 12 Oktober 2026 — [ADR-0012](../adr/0012-hibah-antar-tenant-dan-buku-dua-sisi.md).** Tabel dipertahankan sebagai **tabel transaksi dua sisi** dengan alasan "jejak resmi yang tidak ikut berubah bila ruangan diganti nama atau dibuang". Ruangan **tetap teks** cuplikan saat kejadian (`from_room_text`, `to_room_text`) ditambah kolom id per sisi; anjuran "ganti teks jadi FK" di tabel di bawah **ditolak**. Klaim ADR-0001 "hibah = `UPDATE assets.tenant_id`" **digantikan**: hibah = aset baru di tenant tujuan. Bentuk akhir tabel: §5.6 (rencana 5.5a). Analisis asal di bawah dipertahankan sebagai riwayat.

DD-50 menyimpan ruangan asal/tujuan **sebagai teks** dengan alasan eksplisit: _"agar buku ini tetap terbaca meski salah satu tenant DB tidak terjangkau"_. Di bawah ADR-0001 hanya ada satu database — keadaan "tenant DB tidak terjangkau" tidak bisa terjadi lagi. ADR-0001 juga menyatakan BR-175/DD-50 **"kini terpenuhi by construction"**: hibah antar tenant tinggal `UPDATE assets.tenant_id`.

| Opsi                                                   | Kelebihan                                                                                                                                                                     | Kekurangan                                                                                           | Saran                                                                                                                                              |
| ------------------------------------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Pertahankan tabel, ubah alasannya jadi jejak audit** | Buku perpindahan tetap ada sebagai catatan resmi lintas tenant, dengan status berjenjang (Diajukan → Ditutup di Asal → Terbit di Tujuan → Selesai) yang memang diminta BR-175 | Kolom ruangan-sebagai-teks jadi tidak beralasan — sebaiknya jadi FK biasa                            | **Pakai ini**, tapi tulis ADR pendek: FK menggantikan teks, alasan tabel berubah dari "ketahanan lintas DB" jadi "jejak resmi + status berjenjang" |
| Hapus tabel, andalkan `assets.tenant_id` + riwayat     | Paling sederhana                                                                                                                                                              | Membuang status berjenjang & nomor dokumen yang diminta BR-175. Status "Tertahan" tidak punya tempat | Jangan — BR-175 belum dicabut                                                                                                                      |
| Biarkan apa adanya (teks)                              | Tanpa perubahan dokumen                                                                                                                                                       | Menyimpan salinan teks yang bisa basi, untuk mengantisipasi keadaan yang tidak mungkin terjadi lagi  | Hindari                                                                                                                                            |

### D-05 · `central_write_logs` — maknanya berubah (DD-52, BR-180)

DD-52 mencatat "siapa menulis ke Central DB dari tenant mana". Di bawah single-DB tidak ada lagi _penulisan lintas database_ — yang tersisa hanyalah "user dengan tenant aktif X mengubah baris master bersama". ADR-0001 menyatakan BR-179/180/181 tetap berlaku sebagai kebutuhan bisnis, penegakannya pindah ke Ability + Gate/Policy.

| Opsi                                  | Kelebihan                                                                                                            | Kekurangan                                                                                                                                       | Saran         |
| ------------------------------------- | -------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------ | ------------- |
| **Audit log umum atas tabel bersama** | Menjawab BR-180 (siapa, dari tenant mana, kapan, tabel apa) dengan satu tabel yang juga berguna untuk keperluan lain | Namanya menyesatkan — "central" sudah tidak ada. Ganti jadi `shared_master_audit_logs`                                                           | **Pakai ini** |
| Paket audit pihak ketiga              | Cepat                                                                                                                | ADR-0003 sudah menolak paket permission dengan alasan kosakata kedua; alasan yang sama berlaku di sini                                           | Hindari       |
| Andalkan `updated_by` saja            | Tanpa tabel baru                                                                                                     | `updated_by` hanya menyimpan pelaku terakhir, tidak menyimpan tenant asal, dan tertimpa tiap perubahan. BR-180 minta jejak, bukan status terkini | Tidak cukup   |

> BR-181 (riwayat isi tabel data induk, append-only) adalah **kebutuhan terpisah** dari BR-180. Yang satu menjawab "siapa menulis dari mana", yang lain "apa yang berubah". Keduanya masih dibutuhkan; jangan gabung jadi satu tabel.

### D-06 · Counter kehilangan isolasinya

`asset_number_counters` dan `po_number_counters` dulu berada di Tenant DB, jadi "counter per kategori" (DD-27) otomatis berarti per tenant. Di single database **asumsi itu hilang diam-diam** — tanpa `tenant_id`, tenant SY dan AG akan berebut counter kategori yang sama, dan nomor aset SY melompat setiap AG mencatat aset.

| Tabel                   | Unique key yang benar                    | Alasan                                                                            |
| ----------------------- | ---------------------------------------- | --------------------------------------------------------------------------------- |
| `asset_number_counters` | `UNIQUE (tenant_id, master_category_id)` | Nomor aset memuat kode tenant (`SY-070-…`) → deret urut milik tiap tenant sendiri |
| `po_number_counters`    | `UNIQUE (tenant_id, po_type, year)`      | Nomor PO memuat kode tenant dan reset tiap tahun (BR-38, DD-48)                   |

Keduanya wajib diambil dengan `SELECT … FOR UPDATE` di dalam transaksi (DD-02, NFR-06). Ini bukan pilihan — ini koreksi terhadap asumsi yang sudah tidak berlaku.

### D-07 · Foreign key ke master yang di-soft-delete

Tabel bertenant menunjuk ke master bersama (`assets.master_category_id`, `assets.master_status_id`). Master tidak pernah dihapus permanen (BR-08) — hanya `is_active=0` atau `deleted_at`. Artinya FK tidak akan pernah putus, tapi juga **tidak boleh** pakai `ON DELETE CASCADE`.

| Ketentuan                                         | Alasan                                                                                                          |
| ------------------------------------------------- | --------------------------------------------------------------------------------------------------------------- |
| `ON DELETE RESTRICT` untuk seluruh FK ke master   | BR-09 — sistem menolak hapus status yang sedang dipakai. RESTRICT membuat database ikut menjaganya              |
| `ON DELETE CASCADE` hanya untuk tabel anak sejati | `role_permissions`, `asset_custom_field_values`, `purchase_order_items`                                         |
| Tidak pernah CASCADE dari `tenants` atau `users`  | Menghapus tenant tidak boleh menghapus asetnya; menghapus user tidak boleh menghapus jejak transaksinya (FR-21) |

### D-08 · Collation MySQL berbeda dari PostgreSQL

`utf8mb4_0900_ai_ci` bersifat **case-insensitive dan accent-insensitive**. Konsekuensinya "Kursi Misdinar" dan "kursi misdinar" dianggap **sama** oleh unique index — di PostgreSQL keduanya berbeda.

| Dampak                                                                | Penilaian                                                                                                         |
| --------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------- |
| Unique nama Jenis Barang (`master_items`)                             | **Menguntungkan** — BR-01/BR-02 justru ingin mencegah varian penulisan. Data lama punya 686 varian untuk 647 nama |
| Unique `tenants.code`, `roles.code`, `permissions.code`               | Aman — semuanya konvensi satu bentuk                                                                              |
| Pencarian aset (`asset_number`, nama)                                 | Menguntungkan — pengguna mengetik apa adanya                                                                      |
| Jika nanti ada field yang **harus** case-sensitive (mis. token, hash) | Beri `COLLATE utf8mb4_bin` pada kolom itu saja. `work_sessions.token_hash` termasuk _(bentuk final: CHAR(64) heksadesimal huruf kecil, UNIQUE; [ADR-0013](../adr/0013-akses-vendor.md) butir 4, 6 Nov 2026)_ |

---

## 8. Urutan Migrasi Phase 2

Urutan wajib mengikuti arah FK:

```
1. tenants
2. users                    (ubah migration bawaan: PK UUID, is_active, deleted_at)
3. roles
4. permissions
5. role_permissions         (FK: roles, permissions)
6. user_tenant_roles        (FK: users, tenants, roles) + UNIQUE(user_id, tenant_id)
7. user_tenant_role_events  (FK: users, tenants, roles, users AS actor)
```

Seeder yang menyertainya: 3 tenant · 7 role · ~30 permission _(angka awal; sejarah -- seed sekarang 57 permission / 180 `role_permissions`, lihat §6.4)_ · pemetaan `role_permissions` dari matriks kewenangan `docs/prd/10-multi-tenant-user-akses.md`.

**Test yang ditulis lebih dulu** (ADR-0001: _"Isolasi kini harus diuji, bukan diasumsikan"_):

| Test                                                                        | Yang dibuktikan                                                             |
| --------------------------------------------------------------------------- | --------------------------------------------------------------------------- |
| Query bertenant tanpa konteks tenant → **throw**                            | Baris pertahanan tunggal; tidak boleh diam-diam mengembalikan seluruh baris |
| Insert dua `user_tenant_roles` untuk pasangan user+tenant yang sama → gagal | ADR-0002 ditegakkan database, bukan hanya validasi form                     |
| Cabut role di satu tenant → akses tenant lain tidak terpengaruh             | FR-21 Pencabutan                                                            |
| Cabut lalu beri lagi → `user_tenant_role_events` punya 2 baris, bukan 1     | Riwayat tidak hilang saat baris diaktifkan kembali                          |
| Abilities di-resolve tiap request, bukan dari session                       | ADR-0003 — pencabutan berlaku seketika                                      |

**Status 9 September 2026 — kelimanya hijau.** No. 2 ditutup di checkpoint 2.2,
no. 1 di 2.3, dan no. 3, 4, 5 di 2.4 RBAC. Berkasnya:
`tests/Feature/Schema/TenantRoleConstraintTest.php` (no. 2),
`tests/Feature/Tenancy/TenantContextTest.php` (no. 1),
`tests/Feature/Authorization/TenantRoleAssignmentTest.php` (no. 3 dan 4),
`tests/Feature/Authorization/AbilityPerRequestTest.php` (no. 5).
Dengan ini kewajiban pengujian isolasi ADR-0001 terpenuhi.

**Rencana 12 Oktober 2026 (ADR-0012, checkpoint 5.5a):** scope dua sisi Buku Perpindahan menambah jalur isolasi baru yang wajib punya test sendiri (belum ada, direncanakan di 5.5a): tenant ketiga tidak melihat apa pun; tanpa tenant aktif melempar galat; relasi ke aset sisi lain tidak terbaca; payload sisi tujuan Pinjam hanya daftar putih. Lihat §5.6 dan `docs/ROADMAP.md` G-159.

---

## 9. Status Keputusan

### Sudah diputuskan — [ADR-0007](../adr/0007-konvensi-skema-mysql.md), 6 September 2026

| #    | Pertanyaan                     | Keputusan                                                                                                                  |
| ---- | ------------------------------ | -------------------------------------------------------------------------------------------------------------------------- |
| D-01 | Bentuk UUID                    | **UUIDv7 `CHAR(36)`.** `BINARY(16)` hanya bila ruang terbukti jadi masalah pada data produksi                              |
| D-02 | Partisi riwayat status         | **Partisi ditunda, kolom `fiscal_year` wajib terisi sejak baris pertama.** NFR-08 belum terpenuhi harfiah — diterima sadar |
| D-06 | `tenant_id` pada tabel counter | **Wajib.** Dicatat sebagai koreksi asumsi yang sudah tidak berlaku, bukan pilihan desain                                   |
| D-07 | Perilaku FK ke master          | **RESTRICT** ke seluruh master; CASCADE hanya untuk tabel anak sejati; tidak pernah CASCADE dari `tenants` atau `users`    |
| D-08 | Collation                      | **`utf8mb4_0900_ai_ci`** sebagai default; `utf8mb4_bin` untuk kolom token, hash, dan tanda tangan kriptografis             |
| D-05 | Jejak penulisan master bersama | **Satu tabel `shared_master_audit_logs`** (ganti nama dari `central_write_logs`), berisi pelaku, tenant asal, waktu, dan tabel sasaran (BR-180). Riwayat isi tabel (BR-181, append-only) tetap kebutuhan terpisah dan bukan bagian tabel ini. Diputuskan pemilik proyek 24 September 2026 (K-8, `docs/ROADMAP.md` §20A), bukan lewat ADR-0007; tabel dibuat di checkpoint 3.1 |

Migration Phase 2 **tidak lagi terhalang**. Ketujuh tabel di §6 boleh ditulis.

### Ditunda sampai group masing-masing

| #    | Pertanyaan                     | Rekomendasi                                       | Ditunggu saat |
| ---- | ------------------------------ | ------------------------------------------------- | ------------- |
| D-03 | Unique baris penyusutan        | Generated column + unique index                   | Group K       |

D-03 sudah dianalisis penuh di §7 — saat groupnya dikerjakan, tinggal diputuskan.

**D-04 diputuskan 12 Oktober 2026 ([ADR-0012](../adr/0012-hibah-antar-tenant-dan-buku-dua-sisi.md))**: tabel dipertahankan sebagai tabel transaksi dua sisi; ruangan tetap teks cuplikan ditambah kolom id per sisi (anjuran "ganti teks jadi FK" ditolak). Migrasinya dikerjakan di checkpoint 5.5a (bentuk: §5.6).

---

_Disusun 28 Agustus 2026 dari MRD v9.5 §7.1–7.2, PRD 01–13, dan ADR-0001/0002/0003/0006. Status keputusan diperbarui 6 September 2026 mengikuti ADR-0007. Pada saat disusun belum menghasilkan migration apa pun di luar daftar §6. Diperbarui 8 Oktober 2026: dokumen ini sudah dipakai sejak Fase 2 dan kini mencakup migrasi sampai akhir Fase 4 (tabel aset, riwayat status, Item Anak, impor, stiker, penghitung nomor, dll.; rincian di §4 dan di `docs/ROADMAP.md` §20-§20B); daftar §6 hanya cakupan Phase 2._
