# ADR-0001: Single Database, Isolasi Tenant via `tenant_id`

- **Status**: Accepted
- **Terkait**: AD-04, AD-05, AD-06, AD-07, AD-08 (MRD v9.5 — digantikan), BR-60, BR-175, BR-179, BR-180, BR-181, DD-50, K-01, K-02, FR-13, ADR-0012 (menggantikan satu butir Konsekuensi), [ADR-0013](0013-akses-vendor.md) (menambah sumber konteks tenant kedua khusus Portal Vendor)
- **Sumber**: Keputusan eksplisit user (28 Agustus 2026), mengonfirmasi rekonstruksi dari `docs/design/DESIGN_HISTORY.md` §6 (sesi design-tool sebelumnya) — menggantikan berkas lama yang menempati nomor ADR-0001 (arsip di [ADR-0005](0005-central-db-write-gateway.md))

## Context

MRD v9.5 AD-04 s.d. AD-08 mengasumsikan arsitektur **database terpisah per tenant**
(Paroki SY, Kapel JP, Stasi AG) plus satu **Central DB** untuk data induk bersama,
dijembatani lewat mount `postgres_fdw` untuk pembacaan lintas-DB dan gerbang
aplikasi khusus untuk penulisan (lihat [ADR-0005](0005-central-db-write-gateway.md)
untuk rumusan lengkapnya sebelum digantikan).

Rancangan arsitektur greenfield awal (Fase 1) mengikuti asumsi ini secara harfiah:
multi-database. Rancangan ini dikoreksi pada gate arsitektur berikutnya karena tiga
masalah konkret:

- Alur kerja lintas-tenant yang sudah ada di requirement sendiri — Pinjam/Hibah
  Antar Tenant (BR-175/DD-50) — jadi jauh lebih rumit di bawah pemisahan database
  fisik: setiap perpindahan aset lintas tenant berarti perpindahan lintas koneksi
  database, bukan sekadar perubahan baris.
- Laporan gabungan lintas tenant memaksa pemakaian `postgres_fdw` untuk setiap
  JOIN yang menyeberangi batas tenant — lapisan tambahan yang murni ada karena
  batas fisik, bukan karena kebutuhan bisnis.
- Tiga database berarti tiga migrasi yang harus berjalan berlangkah-sama
  (lockstep) di setiap perubahan skema — beban operasional yang bertambah linear
  dengan jumlah tenant, padahal jumlah tenant sudah ditetapkan tumbuh (Stasi/Kapel
  baru bisa ditambahkan).

## Decision

Sistem memakai **satu database tunggal**. Tabel yang datanya dimiliki tenant
(aset, transaksi, PO, audit, dst.) membawa kolom `tenant_id`. Isolasi tenant
adalah **query scope** — diterapkan di setiap query lewat scope Eloquent/`can:`
middleware — bukan batas koneksi database.

Tabel data induk yang sebelumnya disebut "Central" (master kategori, master
status, mitra, donatur, master unit, dst.) tetap ada sebagai tabel biasa tanpa
`tenant_id`, di database yang sama — tanpa mount, tanpa gerbang tulis lintas-DB.

Ini **menggantikan** AD-04 s.d. AD-08 secara utuh. [ADR-0005](0005-central-db-write-gateway.md)
(gerbang tulis Central DB) menjadi tidak relevan pada mekanismenya, meski
kebutuhan bisnis di baliknya (BR-179/180/181) tetap berlaku — lihat catatan
supersedence di berkas itu.

## Consequences

### Yang dilepas

Penjaga struktural yang sebelumnya dijamin oleh batas koneksi database
**dilepas sepenuhnya**. Tidak ada lagi jaminan level-infrastruktur bahwa query
tenant A tidak bisa membaca/menulis baris tenant B — itu sekarang murni
tanggung jawab kode aplikasi (query scope + Ability/Gate, lihat
[ADR-0003](0003-laravel-native-tenant-rbac.md)).

- **Isolasi kini harus diuji, bukan diasumsikan.** Query bertenant tanpa konteks
  tenant wajib **throw**, tidak boleh diam-diam mengembalikan seluruh baris lintas
  tenant. Ini adalah baris pertahanan tunggal — ditulis test untuk ini sejak awal
  Group A+B, sebelum modul lain dibangun di atasnya.
- BR-179/180/181 (wewenang tulis Central, gerbang tulis tunggal, jejak
  penulisan) tetap berlaku sebagai kebutuhan bisnis, tapi penegakannya pindah
  dari "gerbang aplikasi yang menjembatani dua koneksi DB" menjadi "Ability +
  Gate/Policy biasa" pada tabel data induk yang kini satu database dengan tabel
  tenant.
- BR-175/DD-50 (Pinjam/Hibah Antar Tenant) **kini terpenuhi by construction** —
  memindahkan kepemilikan aset lintas tenant adalah update `tenant_id` pada baris
  yang sama, bukan lagi operasi lintas koneksi database.
  _(**Digantikan** [ADR-0012](0012-hibah-antar-tenant-dan-buku-dua-sisi.md), 12 Oktober
  2026: hibah = aset baru di tenant tujuan; lihat Klarifikasi di bawah.)_
- FR-13 ("satu PO, satu tenant") sebelumnya adalah **konsekuensi paksaan** dari
  AD-04 (PO tidak mungkin lintas database). Di bawah single-DB, ini bukan lagi
  otomatis benar secara struktur — harus ditegakkan sebagai **validation rule**
  eksplisit di modul PO (Group G).
- BR-60/K-01/K-02 (scoping tenant aktif, larangan agregasi lintas tenant di
  dashboard/laporan) sama-sama berpindah dari "tidak mungkin secara struktur"
  menjadi "wajib ditegakkan oleh scope query + UI" — lihat bagian "Yang TIDAK
  Bertentangan" di `docs/CONTEXT_VALIDATION_CONFLICTS.md` untuk requirement yang
  sudah konsisten mendukung ini.

### Yang tidak berubah

Kebutuhan data induk tetap terpusat secara konsep (alasan AD-05 tidak berubah:
mencegah masalah sinkronisasi antar salinan data, akar masalah sistem Excel lama
yang digantikan sistem ini) — hanya saja "terpusat" sekarang berarti "satu baris
di satu tabel", bukan "satu database terpisah yang di-mount".

### Implikasi implementasi

- `postgres_fdw`, mount read-only, dan gerbang tulis lintas-DB ([ADR-0005](0005-central-db-write-gateway.md))
  **tidak diimplementasikan**.
- Setiap query Eloquent pada tabel bertenant wajib melalui global scope yang
  mengikat ke `active_tenant_id` sesi; tidak ada jalur query builder mentah yang
  melewati scope ini.
- Skema migrasi adalah satu rangkaian migrasi Laravel biasa — tidak ada
  orkestrasi migrasi lockstep lintas database.

## Do not reopen

Keputusan ini eksplisit dan final untuk fase saat ini. Bila requirement lain
tampak bertentangan dengannya, **laporkan konfliknya** (lihat pola
`docs/CONTEXT_VALIDATION_CONFLICTS.md`) — jangan mengubah arsitektur secara diam-diam.

## Klarifikasi 12 Oktober 2026 (checkpoint 5.5-dok, C30)

Butir Konsekuensi di atas yang menyatakan BR-175/DD-50 "kini terpenuhi by construction"
karena hibah adalah update `tenant_id` pada baris yang sama **digantikan oleh
[ADR-0012](0012-hibah-antar-tenant-dan-buku-dua-sisi.md)**: hibah antar tenant adalah
aset baru di tenant tujuan (nomor baru, tertaut lewat `origin_asset_number`), dan baris
aset asal tidak pernah berganti `tenant_id`. Keputusan inti ADR ini (satu database,
isolasi lewat `tenant_id` dan query scope) **tidak berubah**; ADR-0012 menegaskannya.
Butir lain ADR ini tidak berubah.

## Klarifikasi (6.7-dok, 6 November 2026): penambahan ADR-0013

[ADR-0013](0013-akses-vendor.md) (Accepted) **menambah**, bukan membuka ulang, satu hal pada
ADR ini: bunyi "`active_tenant_id` sesi" di bagian Implikasi implementasi dibaca
"`active_tenant_id` sesi pengguna, atau tenant milik sesi kerja vendor (khusus Portal Vendor)".
Portal Vendor tidak punya sesi pengguna; setiap request portal memasang
`TenantContext::set(tenant sesi kerja, remember: false)`, sehingga tenant itu tidak pernah
ditulis ke session sebagai `active_tenant_id`. Portal **tidak pernah** memakai
`TenantContext::runWithout()` maupun `withoutGlobalScope(TenantScope)`: kode tenant di dalam
token hanya memilih tenant, lalu sesi kerja dicari DI DALAM `TenantScope`. Keputusan inti ADR
ini (satu database, isolasi lewat `tenant_id` dan query scope, query bertenant tanpa konteks
wajib throw) tidak berubah; kewajiban uji isolasinya bertambah satu jalur (Gate Fase 6, "vendor
token isolation tervalidasi").

## Referensi

- Arsip rumusan yang digantikan: [docs/adr/0005-central-db-write-gateway.md](0005-central-db-write-gateway.md)
- `docs/design/DESIGN_HISTORY.md` §6 (ADR-001), §7, §11
- Architecture overview: [docs/architecture/overview.md](../architecture/overview.md) — **belum diperbarui mengikuti keputusan ini**, lihat C3 di `docs/CONTEXT_VALIDATION_CONFLICTS.md`
