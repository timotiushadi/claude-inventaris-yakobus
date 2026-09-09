# ADR-0006: MySQL sebagai Database Engine (menggantikan AD-02 PostgreSQL)

- **Status**: Accepted
- **Terkait**: AD-02 (MRD v9.5 — digantikan), AD-07, AD-08 ([ADR-0001](0001-single-database-tenant-isolation.md) — sudah Superseded/Moot sebelum keputusan ini)
- **Sumber**: Keputusan eksplisit user (28 Agustus 2026), muncul dari Environment Validation Gate — PostgreSQL tidak terpasang di environment development, `pdo_pgsql` tidak tersedia di PHP aktif

## Context

MRD v9.5 AD-02 menetapkan **PostgreSQL** sebagai database engine. Alasan yang
tercatat di sumber: _"Dipilih pada tahap desain teknis"_ — tidak ada
justifikasi teknis atau business rule konkret di baliknya.

Dua keputusan lain yang **secara spesifik** bergantung pada fitur PostgreSQL
sudah tidak berlaku sebelum ADR ini ditulis:

- **AD-07** (referensi lintas-DB divalidasi di application layer, "karena
  PostgreSQL tidak mendukung FK antar database") — **Superseded**, sebab
  batasannya sendiri (tidak ada FK lintas-DB) hilang begitu arsitektur pindah
  ke single database ([ADR-0001](0001-single-database-tenant-isolation.md)).
- **AD-08** (`postgres_fdw` untuk mount read-only + gerbang tulis Central) —
  **Superseded** oleh ADR-0001, diarsipkan di [ADR-0005](0005-central-db-write-gateway.md).

Dengan kata lain: **alasan konkret satu-satunya yang pernah tercatat untuk
memilih PostgreSQL spesifik (dukungan `postgres_fdw` untuk arsitektur
hybrid Central+Tenant DB) sudah tidak relevan** sejak ADR-0001. Tidak ada
Entity Decision (DD-01 s/d DD-52, `docs/architecture/overview.md`) yang
bergantung pada fitur eksklusif PostgreSQL (JSONB, array column, dst.) — seluruh
kolom yang dispesifikasikan adalah tipe relasional standar yang didukung kedua
engine.

Saat Environment Validation Gate dijalankan (28 Agustus 2026), ditemukan:
PostgreSQL **tidak terpasang** di environment development (tidak ada `psql`,
tidak ada service, tidak ada listener di port 5432), dan extension `pdo_pgsql`
**tidak ada** di PHP aktif (Laragon 8.3.4) — dua blocker sebelum Phase 2.1 bisa
mulai. Sebaliknya, **MySQL sudah tersedia** di environment yang sama:
`pdo_mysql`/`mysqli` sudah aktif di PHP, dan MySQL Server 8.4 sudah terpasang.

## Decision

Database engine proyek ini adalah **MySQL** (versi yang sudah terpasang di
environment: MySQL Server 8.4), **menggantikan** AD-02 (PostgreSQL) secara
penuh.

Seluruh keputusan lain yang sudah frozen **tidak berubah** — ini murni
penggantian engine RDBMS, bukan perubahan arsitektur tenancy:

- [ADR-0001](0001-single-database-tenant-isolation.md) (single database,
  isolasi via `tenant_id`) — **tetap berlaku**, DB-engine-agnostic.
- [ADR-0002](0002-one-role-per-tenant.md) (satu role per tenant),
  [ADR-0003](0003-laravel-native-tenant-rbac.md) (RBAC native Laravel),
  [ADR-0004](0004-fixture-provider-boundary.md) (fixture provider) — semuanya
  tidak menyentuh pilihan engine database, **tidak berubah**.

## Consequences

### Yang berubah

- `config/database.php` Laravel: koneksi default `mysql`, bukan `pgsql`.
- Driver PDO yang dipakai: `pdo_mysql` (sudah tersedia di environment saat ini,
  tidak perlu instalasi tambahan).
- Primary key **UUID** (AD-03, tidak berubah) — di MySQL disimpan sebagai
  `CHAR(36)` atau `BINARY(16)`; keputusan bentuk kolom spesifik menyusul saat
  migrasi pertama ditulis, bukan bagian dari ADR ini.
- `docs/architecture/overview.md` §AD-07 ("foreign key asli PostgreSQL bisa
  dipakai") digeneralisasi — FK asli tetap bisa dipakai untuk referensi ke
  tabel bersama, hanya bukan spesifik PostgreSQL lagi. Foreign key relasional
  standar tersedia di MySQL (InnoDB) sama seperti PostgreSQL untuk kasus ini.

### Yang tidak berubah

- Isolasi tenant tetap query scope via `tenant_id` (ADR-0001) — tidak
  bergantung pada engine.
- `AbilityResolver`, struktur `user_tenant_roles`, dan seluruh RBAC (ADR-0002/ 0003) tidak menyentuh lapisan database sama sekali.
- Seluruh Entity Decisions DD-01–DD-52 (`docs/architecture/overview.md`) tetap
  berlaku apa adanya — tidak ada satu pun yang mengasumsikan fitur eksklusif
  PostgreSQL.

### Implikasi implementasi

- Environment Validation Gate (28 Agustus 2026): dua blocker (PostgreSQL tidak
  terpasang, `pdo_pgsql` tidak ada) **selesai** dengan keputusan ini — tidak
  perlu instalasi tambahan, MySQL sudah tersedia di Laragon/environment aktif.
- Migrasi Laravel pertama nanti ditulis untuk MySQL 8.4 sejak awal (bukan
  ditulis untuk PostgreSQL lalu di-porting).
- Perhatikan perbedaan perilaku yang relevan untuk proyek ini saat implementasi
  nanti (bukan blocker keputusan, sekadar catatan teknis): collation
  case-sensitivity default MySQL berbeda dari PostgreSQL (relevan untuk
  pencarian/filter teks di FR-19 laporan), dan `ENUM`/`JSON` MySQL punya
  semantik sedikit berbeda dari PostgreSQL bila dipakai di migrasi mendatang.

## Referensi

- `docs/architecture/overview.md` §Tech Stack (AD-02)
- [ADR-0001](0001-single-database-tenant-isolation.md), [ADR-0005](0005-central-db-write-gateway.md)
- `docs/requirement/extracted_requirement.txt` baris 2425–2427 (AD-02 asli)
