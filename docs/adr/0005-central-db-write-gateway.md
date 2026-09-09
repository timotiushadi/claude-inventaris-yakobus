# ADR-0005: Central DB Terbuka untuk Ditulis dari Konteks Tenant

- **Status**: **Superseded** oleh [ADR-0001](0001-single-database-tenant-isolation.md) (single database) — sebelumnya bernomor ADR-0001, diberi nomor ulang agar tidak bentrok dengan keputusan single-DB
- **Terkait**: AD-05, AD-08, BR-179, BR-180, BR-181, DD-52
- **Sumber**: Master Requirement Document v9.5, Section 6 & Ringkasan Perubahan v9.5

> **Catatan supersedence:** Dokumen ini ditulis dengan asumsi arsitektur **hybrid** —
> database terpisah per tenant + satu Central DB yang di-mount lewat `postgres_fdw`
> (lihat AD-04/AD-05/AD-08 di bawah). ADR-0001 menetapkan **single database**
> (satu database, isolasi via `tenant_id`), sehingga premis dasar dokumen ini —
> mount `postgres_fdw`, gerbang tulis lintas-DB, dan pembedaan "Central DB vs
> Tenant DB" — **tidak lagi berlaku**. Di bawah single-DB, tabel yang dulu disebut
> "Central" hanyalah tabel biasa tanpa `tenant_id` (data induk bersama), dan tidak
> ada batas koneksi database yang perlu "ditembus" untuk menulis ke sana.
>
> **Yang tetap berlaku** meski gerbang lintas-DB tidak relevan lagi: kebutuhan
> bisnis di balik BR-179/180/181 — wewenang tulis eksplisit per tabel data induk,
> jejak siapa-menulis-dari-tenant-mana, dan riwayat append-only pada tabel data
> induk. Di bawah single-DB, ini ditegakkan sebagai **Ability + Gate/Policy biasa**
> (lihat [ADR-0003](0003-laravel-native-tenant-rbac.md)), bukan sebagai gerbang
> aplikasi terpisah yang menjembatani dua koneksi database. Dipertahankan di sini
> untuk provenance keputusan v9.5 dan sebagai referensi bahwa BR-179/180/181
> sendiri belum dicabut oleh dokumen manapun.

## Context (arsip — asumsi hybrid multi-DB, sudah superseded)

Sistem ini memakai arsitektur **hybrid**: database terpisah per tenant (AD-04, isolasi kuat Paroki/Stasi/Kapel) plus satu **Central DB** untuk data yang wajib seragam lintas tenant — master kategori, master status, mitra, donatur, dsb (AD-05). Alasan pemusatan: mencegah masalah sinkronisasi antar salinan data — persis akar masalah sistem Excel lama yang digantikan sistem ini.

PostgreSQL tidak mendukung foreign key antar database (AD-07), sehingga referensi lintas-DB divalidasi di application layer.

**Rumusan awal (s/d v9.4)**: `postgres_fdw` mount Central DB secara **read-only** di tiap Tenant DB, dipakai untuk JOIN laporan gabungan. Penulisan ke Central DB dari konteks tenant **tidak dimungkinkan secara struktural** — satu-satunya pengecualian tercatat adalah Buku Perpindahan Antar Tenant (v9.4, BR-175/DD-50), dan itu pun dibatasi ketat.

Konsekuensinya: **sampai v9.4, tidak ada satu pun tenant yang secara teknis mampu mengubah data induk bersama** — dijamin oleh struktur database (mount read-only), bukan oleh kode aplikasi.

## Decision

**v9.5 mengubah rumusan ini secara mendasar**: Central DB **dibuka untuk ditulis** dari konteks tenant — bukan hanya untuk satu tabel (Buku Perpindahan), tapi berpotensi untuk tabel Central mana pun yang membutuhkannya.

- Mount `postgres_fdw` **tetap dipakai** untuk JOIN laporan (read path tidak berubah).
- Penulisan berjalan melalui **satu gerbang tunggal aplikasi** (BR-180) — bukan melalui mount `postgres_fdw`.
- Rumusan v9.4 yang membatasi penulisan hanya pada Buku Perpindahan **tidak berlaku lagi**.

## Consequences

### Yang dilepas

Penjaga struktural yang sebelumnya menjamin keseragaman Central DB (mount read-only) **dilepas**. Kemampuan menulis kini ada secara teknis untuk seluruh tabel Central, dan satu-satunya yang mencegah penyalahgunaan adalah tiga aturan aplikasi berikut — **bukan anjuran, wajib ditegakkan**:

| Aturan     | Isi                                                                                                                                                                                                                                                                                                                                                                                                                         |
| ---------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **BR-179** | Kewenangan MENULIS ke tiap tabel Central wajib ditetapkan **eksplisit per tabel**, tidak boleh diandaikan dari kewenangan membaca. Tabel tanpa daftar kewenangan tulis tertulis = **diperlakukan tidak dapat ditulis**. Ini menggantikan penjagaan yang dulu dijamin struktur database — misalnya BR-152 (Mitra terbatas Admin tenant SY) kini wajib ditegakkan sebagai aturan aplikasi, bukan lagi implisit dari struktur. |
| **BR-180** | Seluruh penulisan ke Central dari konteks tenant **wajib** melalui **satu gerbang tunggal**, dan setiap penulisan **wajib mencatat tenant asal serta pelakunya** (DD-52). Tidak ada jalur tulis samping.                                                                                                                                                                                                                    |
| **BR-181** | Tabel data induk Central **wajib** mengikuti pola riwayat append-only yang sama dengan tabel tenant (BR-18–22, NFR-08), agar penulisan keliru dari tenant mana pun dapat ditelusuri dan dikembalikan. Sebelum v9.5 pola ini tidak diperlukan karena tenant tidak mampu menulis ke Central.                                                                                                                                  |

### Implikasi implementasi

- Implementasi gerbang tulis (BR-180) adalah **satu titik kritis** — seluruh write path ke Central harus melewatinya, tidak ada shortcut lewat query builder/model langsung ke koneksi Central dari kode tenant-scoped.
- Setiap tabel Central baru yang ditambahkan di masa depan **harus** secara eksplisit didaftarkan kewenangan tulisnya (BR-179) — default aman adalah "tidak dapat ditulis".
- Tabel data induk Central (`master_categories`, `master_statuses`, `mitra`, `donors`, `master_units`, dst.) perlu tabel riwayat pendamping mengikuti pola append-only (BR-181) — bukan hanya `is_active`/`deleted_at` (BR-08/DD-05), tapi juga jejak perubahan isi.
- DD-52: jejak penulisan (tenant asal, pelaku, waktu, tabel sasaran) **terpisah** dari riwayat isi tabel (BR-181) — yang satu menjawab "siapa menulis dari mana", yang lain menjawab "apa yang berubah". Keduanya wajib ada berdampingan.

### Yang tetap

Alasan pemusatan data (AD-05) **tidak berubah** — data yang wajib seragam tetap dipusatkan untuk mencegah masalah sinkronisasi antar salinan. Yang berpindah hanyalah **letak penjaganya**: dari jaminan struktur database menjadi penegakan kode aplikasi.

## Referensi

- PRD: [docs/prd/10-multi-tenant-user-akses.md](../prd/10-multi-tenant-user-akses.md)
- Architecture overview: [docs/architecture/overview.md](../architecture/overview.md) §Multi-Tenancy, §Data Placement
