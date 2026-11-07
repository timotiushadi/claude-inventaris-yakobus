# Architecture Overview — Sistem Inventaris Aset

[← docs/prd/README.md](../prd/README.md) · Sumber: Master Requirement v9.5 §6–7. Untuk keputusan yang berevolusi dengan histori/konsekuensi signifikan, lihat `docs/adr/`.

## Tech Stack

> **AD-01 direvisi 28 Agustus 2026** (keputusan eksplisit user, menggantikan rumusan
> MRD v9.5 "HTTP client Axios" secara sebagian — lihat `docs/CONTEXT_VALIDATION_CONFLICTS.md`
> C5). Baris asli MRD dipertahankan di riwayat di bawah untuk traceability.

| #                    | Keputusan                                                                                                                                                                    | Alasan                                                                                                                                                                                                                                                                                             |
| -------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| AD-01                | Backend **Laravel 13**                                                                                                                                                       | Ditetapkan pemilik proyek                                                                                                                                                                                                                                                                          |
| AD-01 _(revisi)_     | Frontend **React** + **TypeScript**, dijembatani ke backend lewat **Inertia** — bukan REST terpisah                                                                          | Inertia deferred props mencukupi kebutuhan pemuatan blok independen (dashboard, dll.) tanpa endpoint API terpisah; menghindari penegakan scope tenant dobel di dua jalur (Inertia + REST)                                                                                                          |
| AD-01 _(revisi)_     | **Axios opsional** — boleh dipakai untuk kebutuhan di luar navigasi halaman Inertia (mis. panggilan kecil yang tidak perlu render ulang halaman), tapi bukan mekanisme utama | Tidak dilarang penuh — user secara eksplisit melunakkan draf awal (`DESIGN_HISTORY` §7 sempat mencatatnya "ditolak") menjadi opsional                                                                                                                                                              |
| AD-01 _(revisi)_     | UI components **shadcn/ui**, CSS **Tailwind v4**                                                                                                                             | Konsisten dengan fondasi desain yang sudah frozen (`DESIGN_HISTORY` §4, §11)                                                                                                                                                                                                                       |
| AD-01 _(revisi)_     | Test backend **Pest**, test frontend **Vitest**                                                                                                                              | —                                                                                                                                                                                                                                                                                                  |
| AD-01 _(revisi)_     | Tooling **Laravel Boost**                                                                                                                                                    | Q-05, `docs/decisions-resolved.md`                                                                                                                                                                                                                                                                 |
| AD-01 _(revisi)_     | **Bundler/build tool: sengaja belum diputuskan**                                                                                                                             | Dibiarkan terbuka oleh user (28 Agustus 2026) — yang frozen hanya React sebagai framework frontend, bukan tooling bundlernya. Diputuskan saat scaffold Laravel benar-benar di-init                                                                                                                 |
| ~~AD-01 (MRD asli)~~ | ~~Frontend React + Shadcn, HTTP client Axios (sebagai mekanisme utama)~~                                                                                                     | **Digantikan sebagian** — Axios turun jadi opsional, Inertia jadi jalur utama; lihat baris revisi di atas                                                                                                                                                                                          |
| ~~AD-02 (MRD asli)~~ | ~~Database PostgreSQL~~                                                                                                                                                      | **Superseded** oleh [ADR-0006](../adr/0006-mysql-database-engine.md) (28 Agustus 2026)                                                                                                                                                                                                             |
| AD-02 _(revisi)_     | Database **MySQL** (MySQL Server 8.4)                                                                                                                                        | Alasan asli PostgreSQL cuma "dipilih saat desain teknis"; satu-satunya justifikasi konkret (dukungan `postgres_fdw`, AD-07/AD-08) sudah Superseded/Moot sejak ADR-0001. MySQL sudah tersedia di environment development, PostgreSQL tidak — lihat [ADR-0006](../adr/0006-mysql-database-engine.md) |
| AD-03                | **Primary key UUID** di seluruh tabel                                                                                                                                        | Aman untuk multi-tenant, ID tidak mudah ditebak                                                                                                                                                                                                                                                    |
| AD-09                | File storage: **path relatif via abstraksi filesystem Laravel**                                                                                                              | Local disk → object storage tanpa ubah skema (NFR-07)                                                                                                                                                                                                                                              |
| ~~AD-10 (MRD asli)~~ | ~~OCR: library open-source (kandidat Tesseract / PaddleOCR)~~ | **Superseded** oleh [ADR-0011](../adr/0011-pembacaan-invoice-gemini.md) (25 September 2026) |
| AD-10 _(revisi)_ | Pembacaan invoice (OCR): **Gemini API, tier gratis** — hanya membaca teks invoice; pemilahan item dan konfirmasi tetap manual | Tata letak nota beragam; Gemini langsung menghasilkan isian terstruktur. Pengecualian tertulis NFR-09 — lihat [ADR-0011](../adr/0011-pembacaan-invoice-gemini.md) |
| AD-11                | Notifikasi: **Email utama, WhatsApp cadangan**                                                                                                                               | API WhatsApp belum pasti dalam 1 tahun ke depan (NFR-10)                                                                                                                                                                                                                                           |
| AD-12                | Akses vendor **berbasis token per sesi kerja**                                                                                                                               | Hindari beban kelola akun menganggur (NFR-05)                                                                                                                                                                                                                                                      |
| AD-13                | **Periode Stock Opname** sebagai entitas induk audit                                                                                                                         | Tanpa ini progres audit tak terhitung, penutupan tak terkontrol                                                                                                                                                                                                                                    |

### Paket & Pola Frontend yang Ditolak

_(28 Agustus 2026, dari `DESIGN_HISTORY` §7 — paket terkait tenancy/RBAC backend
seperti `stancl/tenancy`, `spatie/laravel-permission`, dan Breeze/Jetstream/Fortify
sudah dibahas di [ADR-0001](../adr/0001-single-database-tenant-isolation.md)/[ADR-0003](../adr/0003-laravel-native-tenant-rbac.md), tidak diulang di sini.)_

| Ditolak                        | Alasan                                                                                                                            |
| ------------------------------ | --------------------------------------------------------------------------------------------------------------------------------- |
| Redux / Zustand / react-query  | Tidak ada state global — tenant, menu, dan abilities dikirim ulang dari server tiap kunjungan halaman lewat Inertia               |
| Library chart (Chart.js, dsb.) | Distribusi dirender div + grid custom; library chart membawa radius/warna/tooltip sendiri yang bentrok fondasi desain zero-radius |
| Bootstrap / MUI / Ant / Chakra | Eksplisit dilarang — akan menabrak fondasi desain zero-radius (`DESIGN_HISTORY` §4)                                               |
| SPA + REST API terpisah        | Akan memaksa penegakan scope tenant dua kali (Inertia-side dan REST-side); Inertia menjaga itu di satu jalur                      |

## Multi-Tenancy

> **Bagian ini direvisi 28 Agustus 2026** mengikuti **[ADR-0001](../adr/0001-single-database-tenant-isolation.md)**
> (single database, Accepted) — lihat `docs/CONTEXT_VALIDATION_CONFLICTS.md` C2/C3.
> AD-04 s.d. AD-08 di bawah adalah rumusan asli MRD v9.5, dipertahankan untuk
> traceability dan ditandai statusnya masing-masing; **kolom Keputusan Berlaku**
> menyatakan apa yang sungguh dipakai sekarang.

| #     | Rumusan MRD asli                                                                                                                                     | Status                                                                               | Keputusan berlaku                                                                                                                                                                                                                                                                                                                                                                                                |
| ----- | ---------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| AD-04 | Multi-tenant dengan **database terpisah per tenant**                                                                                                 | **Superseded** oleh ADR-0001                                                         | Satu database; isolasi tenant via kolom `tenant_id` + query scope (lihat [ADR-0001](../adr/0001-single-database-tenant-isolation.md))                                                                                                                                                                                                                                                                            |
| AD-05 | **Hybrid**: Central DB + Tenant DB, agar data yang wajib seragam tidak mengalami masalah sinkronisasi antar salinan (akar masalah sistem Excel lama) | **Alasan tetap berlaku, mekanisme berubah**                                          | Data yang wajib seragam tetap satu baris di satu tabel — bukan lagi "Central DB terpisah", cukup tabel biasa **tanpa** `tenant_id` di database yang sama. Lihat §Data Ownership di bawah                                                                                                                                                                                                                         |
| AD-06 | Struktur Tenant DB **identik** untuk seluruh tenant                                                                                                  | **Moot** — tidak ada lagi banyak database untuk diselaraskan strukturnya             | Satu skema, satu migrasi — pertanyaan "identik antar tenant DB" tidak lagi berlaku secara harfiah                                                                                                                                                                                                                                                                                                                |
| AD-07 | Referensi lintas-DB: **validasi di application layer**, karena PostgreSQL tidak mendukung FK antar database                                          | **Superseded** — batasan yang melahirkan AD-07 (tidak ada FK lintas-DB) sudah hilang | Tabel bertenant dan tabel bersama kini satu database yang sama — **foreign key relasional biasa bisa dipakai** untuk referensi ke tabel bersama (mis. `assets.master_category_id → master_categories.id`), tidak perlu lagi validasi manual di application layer untuk kasus ini. Berlaku untuk MySQL/InnoDB ([ADR-0006](../adr/0006-mysql-database-engine.md)) sama seperti sebelumnya berlaku untuk PostgreSQL |
| AD-08 | `postgres_fdw` untuk mount read-only (JOIN laporan) + gerbang tulis tunggal ke Central                                                               | **Superseded** oleh [ADR-0001](../adr/0001-single-database-tenant-isolation.md)      | Tidak ada mount, tidak ada gerbang tulis lintas-DB — JOIN laporan lintas "Central/Tenant" jadi JOIN SQL biasa dalam satu database. Mekanisme lama diarsipkan di [ADR-0005](../adr/0005-central-db-write-gateway.md)                                                                                                                                                                                              |

## Data Ownership — Tabel Bersama vs Tabel Bertenant

> **Direvisi 28 Agustus 2026** mengikuti [ADR-0001](../adr/0001-single-database-tenant-isolation.md).
> Istilah "Central DB" dan "Tenant DB" di rumusan MRD asli merujuk ke **database
> fisik terpisah** — itu tidak lagi berlaku. Di bawah single database, pembedaannya
> murni **ada/tidaknya kolom `tenant_id`** pada tabel, bukan lokasi database.
> Daftar entitas per kelompok **tidak berubah** dari rumusan MRD — yang berubah
> hanya cara membacanya.

### Tabel Bersama (tanpa `tenant_id`)

Data yang wajib seragam lintas tenant. Alasan pemusatan AD-05 tetap berlaku
(mencegah masalah sinkronisasi antar salinan data — akar masalah sistem Excel
lama); bedanya, "terpusat" sekarang berarti **satu baris di satu tabel**, bukan
satu database terpisah yang di-mount.

| Entitas                                                                   | Alasan                                                                                                                                                                                          |
| ------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `tenants, users, roles, permissions, role_permissions, user_tenant_roles` | Satu akun lintas tenant (Romo memegang role di 3 tenant)                                                                                                                                        |
| `user_tenant_role_events`, `user_identity_events` _(baru 16 Sep 2026)_ | Riwayat hak akses dan riwayat perubahan nama/email. Membawa `tenant_id` sebagai **lingkup peristiwa** (riwayat hak akses), bukan sebagai penanda kepemilikan: keduanya dibaca lintas tenant oleh layar Detail Pengguna dan tidak memakai scope tenant aktif |
| `master_categories` (L1 & L2), `category_custom_fields`                   | Kode kategori dipakai di nomor aset, wajib seragam                                                                                                                                              |
| `master_statuses`                                                         | Perilaku sistem wajib seragam; 3 kolom penanda perilaku (DD-46)                                                                                                                                 |
| `mitra` (gabungan Vendor & Supplier)                                      | Satu badan usaha bisa layani beberapa tenant                                                                                                                                                    |
| `donors`                                                                  | Donatur bisa menyumbang ke >1 tenant                                                                                                                                                            |
| Konfigurasi kanal & provider notifikasi _(diubah 16 Sep 2026)_                                | Kolom konfigurasi provider (NFR-10) tetap terpusat. Susunan penerima **tidak lagi** di sini — pindah ke `notification_settings` bertenant (lihat di bawah). Bentuk penyimpanan konfigurasi provider (tabel bersama atau konfigurasi aplikasi) diputuskan di Fase 10 |
| `master_units` (Satuan Hitung) — _(v9.5)_                                 | Daftar tertutup, melekat pada master kategori (BR-177, DD-51)                                                                                                                                   |
| Jejak Penulisan tabel bersama — _(v9.5)_                                  | Tenant asal & pelaku tiap tulis (BR-180, DD-52) — ditegakkan lewat Ability/Gate ([ADR-0003](../adr/0003-laravel-native-tenant-rbac.md)), bukan lagi gerbang aplikasi lintas-DB                  |
| ~~Buku Perpindahan Antar Tenant — _(v9.4)_~~                              | ~~Tabel transaksi yang tidak dipisah per tenant; pemindahan lintas tenant = update `tenant_id` pada baris yang sama~~ **Digantikan [ADR-0012](../adr/0012-hibah-antar-tenant-dan-buku-dua-sisi.md) (12 Okt 2026):** Buku adalah tabel **transaksi dua sisi** (BR-175, DD-50) — satu catatan menyangkut tenant asal dan tujuan, terlihat hanya oleh keduanya lewat scope dua sisi; **bukan** tabel data induk bersama, jadi pembatasan penulis Admin di bawah tidak berlaku. Hibah antar tenant = aset baru di tenant tujuan; baris aset asal tidak pernah berganti `tenant_id` |

### Tabel Bertenant (dengan `tenant_id`)

`locations, location_characteristics, location_characteristic_histories`, `master_items` (Jenis Barang/L3), `divisions`, `master_work_types`, `borrowers`, `master_transfer_reasons`, `asset_number_counters`, `asset_maintenance_schedules`, `po_number_counters`, `notification_settings` _(pindah dari tabel bersama, 16 Sep 2026: susunan penerima utama, tembusan, dan pengingat per jenis notifikasi berlaku per tenant)_, `assets` + seluruh tabel transaksi/riwayat/audit — semuanya membawa kolom `tenant_id`, satu skema yang sama untuk seluruh tenant (bukan lagi "database identik per tenant", karena hanya ada satu database).

**Penulis tabel bersama** _(baru 16 Sep 2026; Buku Perpindahan dikecualikan, ADR-0012 butir 6 — ia ditulis satu pintu penulis sebagai akibat tindakan pemegang kapabilitas peminjaman/hibah)_: seluruh tabel data induk bersama **hanya ditulis Admin**, dengan pembatasan tambahan per tabel bila ada (Master Mitra: Admin tenant SY saja, BR-152). Setiap penulisan mencatat pelaku, tenant asal, dan waktu (BR-180), dan ketiganya tampil di riwayat tabel tersebut (BR-181). Tabel akses (`users`, `user_tenant_roles`) ditulis Admin lewat layar Pengguna & Akses, dengan wewenang diperiksa terhadap tenant sasaran — lihat [PRD-10](../prd/10-multi-tenant-user-akses.md) § Jangkauan Admin.

**Implikasi implementasi:** setiap query Eloquent pada tabel bertenant wajib
melalui global scope yang mengikat ke `active_tenant_id` sesi (lihat [ADR-0001](../adr/0001-single-database-tenant-isolation.md)
§Consequences). Referensi dari tabel bertenant ke tabel bersama (mis. `assets.master_category_id`)
sekarang bisa memakai **foreign key relasional biasa** (MySQL/InnoDB — [ADR-0006](../adr/0006-mysql-database-engine.md)),
karena keduanya satu database — tidak perlu lagi validasi manual
application-layer untuk itu (AD-07, superseded).

> ⚠️ **Skema Database (docx terpisah `docs/requirement/`, versi 2.0) BUKAN sumber rujukan** — belum memuat satu pun keputusan v3.0–v9.5 (Item Anak, PO, Vendor, Sesi Kerja, Jenis Barang L3, Karakteristik Ruangan, soft delete dua lapis, status dinamis, penanda aset, entitas audit, dua jalur penyusutan, Mitra, Donatur, draft, impor, entitas pemindahan/peminjaman, penanda perilaku status, jadwal pemeliharaan, counter PO). Format nomor aset di skema itu juga masih memuat kode lokasi yang sudah dihapus sejak v9.0. **Bagian ini (§Data Ownership + Entity Decisions di bawah) yang berlaku.**

## Entity Decisions (DD-01 s/d DD-52)

Ringkasan per area — nomor DD dipertahankan untuk traceability ke dokumen sumber (Section 7.2).

### Pola dasar (DD-01–DD-06)

- Tabel master aset menyimpan kondisi terkini; perubahan lewat tabel transaksi terpisah (DD-01).
- Nomor urut aset dari tabel counter terpisah dengan row locking dalam satu transaksi (DD-02).
- Custom field disimpan terpisah dari tabel aset utama (DD-03).
- Riwayat status aset dipartisi per tahun, tetap terbaca lintas tahun via tabel induk (DD-04).
- Seluruh master data punya `is_active` **dan** `deleted_at` (DD-05).
- Kolom file menyimpan path relatif, bukan URL absolut (DD-06).

### Item Anak & Karakteristik Ruangan (DD-07–DD-09)

- Item Anak: satu tabel dengan kolom penanda tipe A/B; kolom jadwal hanya terisi Tipe A, kolom jumlah&status hanya terisi Tipe B (DD-07).
- Item Anak Tipe B punya tabel riwayat status tersendiri, pola sama `asset_status_history` (DD-08).
- Karakteristik ruangan: tabel terpisah + tabel riwayat perubahan tersendiri (DD-09).

### Purchase Order & Vendor (DD-10–DD-11)

- PO: tabel header + tabel detail item (DD-10).
- Sesi kerja vendor: entitas tersendiri menjembatani PO ↔ record pemeliharaan; token melekat di sesi kerja (DD-11).

### Statistik & Audit (DD-12–DD-14)

- Aset punya kolom penanda "Benda Sendiri/Wadah-Set" (DD-12).
- Audit: 3 tingkat entitas — `stock_opname_periods → audit_sessions → asset_audit_logs` (DD-13).
- Temuan audit: tabel `audit_findings` terpisah, dengan kolom penaut untuk penggabungan temuan bertentangan (DD-14).

### Penyusutan (DD-15–DD-19)

- `asset_depreciations` punya kolom penanda **JALUR** (pembukuan/pajak) — 1 aset = 2 baris/tahun buku (DD-15).
- `asset_depreciations` punya kolom penanda **JENIS BARIS**: normal, penyesuaian (koreksi), penghentian — baris penghentian simpan sisa nilai buku, tanggal, no. BA (DD-16).
- Master kategori: `default_useful_life_years` + `default_tax_group`, tersedia L1 **dan** L2; tabel aset punya kolom override (DD-17).
- Tabel aset simpan nilai perolehan asli permanen, terpisah dari nilai buku berjalan (DD-18).
- Keunikan baris penyusutan: **bukan lagi** hanya aset+tahun buku — bisa ada baris pembukuan, pajak, **dan** penyesuaian di tahun yang sama (DD-19).

### Mitra, Donatur, Perolehan (DD-20–DD-27)

- `vendors` → `mitra` dengan kolom penanda peran (supplier/vendor/keduanya) (DD-20).
- `donors`: master baru di tabel bersama; tabel aset punya kolom penaut opsional (DD-21).
- Tabel aset: kolom pembelian (no. nota, tanggal, penaut ke Mitra Supplier) (DD-22).
- Tanggal Perolehan: **3 kolom terpisah** — bukan 1 kolom date (DD-23).
- Tabel aset: kolom terpisah harga barang & biaya lain-lain, plus kolom nilai perolehan hasil penjumlahan (DD-24).
- Draft aset: struktur terpisah dari tabel aset final — nomor baru diambil saat finalisasi (DD-25).
- Tabel aset: penanda "hasil impor tanpa foto" (DD-26).
- Counter nomor aset terikat **kategori saja** — kolom lokasi dihapus dari counter (DD-27).

### Pemindahan & Peminjaman (DD-28–DD-33)

- `asset_transfers` diperluas: jenis (permanen/massal, G-78) dan penaut kelompok, penanda periode audit + penaut, penanda baris pembatalan (DD-28).
- `asset_loans`: aset, peminjam, tanggal pinjam & rencana kembali, tanggal kembali aktual, pengembali, status keterlambatan (DD-29; dihitung saat dibaca, G-85).
- `borrowers` (tabel bertenant — peminjaman umumnya lokal) (DD-30).
- `master_transfer_reasons` (tabel bertenant) (DD-31).
- Tabel aset: kolom penaut opsional ke nomor aset asal tenant lain (hibah antar tenant) (DD-32).
- Aset punya penanda "sedang dipinjamkan" terpisah dari kolom status (DD-33).

### v9.1 — Refinement backlog (DD-34–DD-45)

- Kolom `code` pada `master_categories` & `locations`: skema blocked/spaced numbering (BR-162, bukan BR-12) (DD-34).
- `asset_maintenances` ≥75% nilai perolehan asli → baris penyesuaian di `asset_depreciations` (DD-35).
- Visibilitas `donors` di-scope via query layer per riwayat donasi tenant (DD-36).
- Permission layer batasi create/update/delete `mitra` ke Admin tenant SY (DD-37).
- ~~`work_sessions` dapat kolom `last_activity_at` untuk idle-timeout **60 hari** (DD-38; semula 30 hari, diubah 16 Sep 2026 mengikuti PRD-07).~~ _(Digantikan 6 Nov 2026, [ADR-0013](../adr/0013-akses-vendor.md): tanpa `last_activity_at` dan tanpa `token_expires_at`; sesi ditutup otomatis 60 hari sejak hari pertama pengerjaan, dihitung saat dibaca.)_
- `asset_disposals` (pola Hibah) simpan penandatangan eksplisit tenant asal (DD-39).
- `borrowers` dapat entry "internal tenant" format "Internal — Tenant [Kode]" — tanpa tabel baru, ditandai kolom `internal_tenant_id` (DD-40; diselaraskan 12 Oktober 2026, 5.5a/ADR-0012).
- `master_categories.default_tax_group` diisi seed value saat seeding (bukan NULL); kolom opsional `tax_group_reviewed` (DD-41).
- Endpoint Input Massal validasi maks 100 unit (DD-42).
- Notifikasi keterlambatan peminjaman multi-recipient via `notification_settings` (DD-43). _(diubah 16 Sep 2026)_ Tabelnya kini bertenant: susunan penerima berlaku per tenant.
- Placeholder "Tidak Diketahui" di-seed 2 tingkat + kolom penanda verifikasi lokasi migrasi di `assets` (DD-44).
- `audit_findings` dapat kolom status "Ditindaklanjuti — Proses Terpisah" + penaut ke transaksi terkait (DD-45).

### v9.3–v9.5 (DD-46–DD-52)

- `master_statuses` dapat **3 kolom boolean** penanda perilaku, wajib terisi tiap baris (DD-46).
- `asset_maintenance_schedules` (tabel bertenant): interval, basis, tanggal terakhir, tenggat berikutnya — terpisah dari `asset_child_items` (DD-47).
- `po_number_counters` (tabel bertenant): counter per jenis (Rutin/Insidental) & tahun, row locking, reset tiap tahun (DD-48).
- Aset simpan **penanda asal nilai** untuk umur ekonomis & Kelompok Pajak — "dari default kategori" vs "override manual" (DD-49).
- Tabel **Buku Perpindahan Antar Tenant** (tabel transaksi dua sisi, bukan tabel bersama — ADR-0012) — kolom lengkap: no. perpindahan, jenis (pinjam|hibah), tenant asal/tujuan, no. aset dan id aset kedua sisi, ruangan asal/tujuan (disalin sebagai teks cuplikan saat kejadian), status, langkah dan pelaku tiap langkah (tabel hanya-tambah terpisah), dokumen, catatan (DD-50). Bentuk akhir: `database-schema.md` §5.6.
- Master Satuan Hitung (tabel bersama) — daftar tertutup, soft delete dua lapis (DD-51).
- Jejak Penulisan tabel bersama: tenant asal, pelaku, waktu, tabel sasaran — terpisah dari riwayat isi tabel (DD-52).

## Tabel Riwayat & Transaksi (Append-Only)

| Tabel                                      | Mencatat                                                                                                  |
| ------------------------------------------ | --------------------------------------------------------------------------------------------------------- |
| `asset_transfers`                          | Pemindahan: lokasi asal→tujuan, jenis, alasan master, penanda audit, penanda pembatalan                   |
| `asset_loans`                              | Peminjaman: peminjam, tanggal pinjam & rencana kembali, tanggal kembali aktual, pengembali, keterlambatan |
| `asset_maintenances`                       | Pemeliharaan: PO & sesi kerja, jam mulai/selesai per aset, jenis pekerjaan, biaya, kondisi & foto         |
| `asset_disposals`                          | Penghapusan/hibah: alasan, status BA, file BA scan, 4 penandatangan                                       |
| `asset_replacements`                       | Penggantian: aset lama ↔ baru, tanggal, alasan                                                            |
| `asset_depreciations`                      | Penyusutan tahunan: nilai buku per tahun, metode, masa manfaat                                            |
| `asset_status_history`                     | Perubahan status: lama→baru, pelaku, transaksi pemicu                                                     |
| `asset_child_items`                        | Definisi Item Anak Tipe A & B beserta atribut                                                             |
| `asset_child_item_histories`               | Riwayat penuntasan Tipe A dan riwayat status Tipe B                                                       |
| `location_characteristic_histories`        | Perubahan karakteristik ruangan: sebelum→sesudah                                                          |
| `purchase_orders` / `purchase_order_items` | PO rutin & insidental + detail aset & nominal                                                             |
| `work_sessions`                            | Sesi kerja vendor: SPK, PO terkait, sidik token, waktu, pembuka sesi                                      |
| `work_session_events`                      | Jejak sesi kerja vendor, hanya-tambah: dibuka, tautan diterbitkan ulang, masuk, ditutup (`ip_hash`, tanpa token) |
| `vendor_status_proposals`                  | Usulan status dari vendor & persetujuannya                                                                |
| `follow_up_items`                          | Daftar Tindak Lanjut (dari usulan vendor)                                                                 |
| `asset_drafts`                             | Aset belum difinalkan — belum ada nomor/QR                                                                |
| `import_batches`                           | Riwayat impor Excel: pelaksana, waktu, jumlah baris berhasil/gagal + alasan                               |
| `stock_opname_periods`                     | Periode audit: ruangan wajib diaudit, status periode, pembuka                                             |
| `audit_sessions`                           | Sesi audit per ruangan: auditor, waktu mulai/tutup, status                                                |
| `asset_audit_logs`                         | Hasil scan per aset dalam satu sesi                                                                       |
| `audit_findings`                           | Daftar Temuan: jenis, catatan, penaut penggabungan, status & penutupan                                    |
| `user_tenant_role_events` _(baru 16 Sep 2026)_              | Riwayat hak akses: diberikan, dicabut, diaktifkan kembali, diganti — tampil di layar Detail Pengguna      |
| `user_identity_events` _(baru 16 Sep 2026)_                 | Riwayat perubahan nama dan email akun: nilai lama & baru, pelaku, waktu — tampil di layar Detail Pengguna |

## Pointer ke PRD

Detail fungsional & business rules terkait tiap entitas ada di `docs/prd/` — lihat [PRD Index](../prd/README.md). Modul yang paling sering merujuk balik ke dokumen ini: `01-master-data-kategori-lokasi.md`, `08-penyusutan.md`, `10-multi-tenant-user-akses.md`.
