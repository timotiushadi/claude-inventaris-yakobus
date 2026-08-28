# Project Context — Sistem Inventaris Aset Paroki St. Yakobus

> File ini adalah **orientasi cepat** untuk Claude Code di awal sesi kerja. Requirement produk lengkap, arsitektur teknis, dan keputusan desain **tidak** disalin ke sini — tempatnya di dokumen-dokumen di bawah. File ini hanya index + hal-hal yang tidak tertulis di requirement (konvensi kerja, preferensi, status proyek berjalan).

## Apa Proyek Ini

Sistem digitalisasi inventaris aset untuk Paroki St. Yakobus (3 tenant: Paroki SY, Kapel JP, Stasi AG) — menggantikan pencatatan Excel manual dengan pencatatan berjenjang, traceability penuh, audit via QR, dan penyusutan otomatis. Backend Laravel 13 + MySQL ([ADR-0006](docs/adr/0006-mysql-database-engine.md), menggantikan PostgreSQL di MRD asli), frontend React + Inertia + shadcn/ui.

Ringkasan satu-halaman: [docs/prd/00-overview.md](prd/00-overview.md).

## Peta Dokumentasi

| Butuh tahu... | Baca |
|---|---|
| Requirement produk (fitur, business rules, alur kerja) | [docs/prd/](prd/README.md) — dipecah per modul |
| Arsitektur teknis (stack, data placement, entity model) | [docs/architecture/overview.md](architecture/overview.md) |
| Keputusan arsitektur signifikan & histori/konsekuensinya | [docs/adr/](adr/) |
| Desain UI/UX | [docs/design/](design/) |
| Dokumen sumber asli (docx/pdf) | [docs/requirement/](requirement/) |
| Catatan serah-terima sesi kerja sebelumnya | [docs/handoff/](handoff/) |
| Jawaban pertanyaan terbuka lama (Q-01…Q-05) | [docs/decisions-resolved.md](docs/decisions-resolved.md) |
| Konflik antar dokumen yang belum/sudah ditutup | [docs/CONTEXT_VALIDATION_CONFLICTS.md](docs/CONTEXT_VALIDATION_CONFLICTS.md) |

**Aturan penting**: nomor `BR-xxx` / `FR-xxx` / `NFR-xxx` / `AD-xxx` / `DD-xxx` dipertahankan identik di seluruh dokumen turunan agar tertelusuri ke Master Requirement Document v9.5 (`docs/requirement/Master_Requirement_Sistem_Inventaris_Aset_St_Yakobus_v9_5.docx`). Bila ada perbedaan baca antara dokumen turunan dan dokumen sumber, **dokumen sumber v9.5 yang berlaku** — **kecuali** ada ADR berstatus Accepted di [docs/adr/](docs/adr/) yang secara eksplisit menggantikan bagian tersebut; dalam hal itu, **ADR yang berlaku**. Urutan precedence lengkap: [docs/INDEX.md](docs/INDEX.md) §Source of Truth Priority.

> **Catatan (Claude Project):** bila sesi ini juga punya akses ke dokumen terlampir di Claude Project, abaikan salinan MRD/Change Set berlabel **v9.1** di sana — **usang**. Baseline yang berlaku adalah repo ini, v9.5 (`docs/requirement/`). MRD v9.5 sendiri menyatakan menggantikan seluruh versi v1.0–v9.4.

## Status Proyek

**Belum mulai coding.** Saat ini masih tahap dokumentasi/perencanaan — Laravel project **belum di-init**. Struktur folder `app/`, `composer.json`, dsb belum ada; yang ada baru `docs/`.

**Arsitektur inti sudah frozen** — bukan "belum ditentukan". Empat keputusan di [docs/adr/](docs/adr/) (single database + `tenant_id`, satu role per user per tenant, RBAC native Laravel, fixture provider boundary) berstatus Accepted dan **tidak dibuka lagi** kecuali ada requirement baru yang benar-benar bertentangan — dan itu wajib dilaporkan sebagai konflik, bukan diputuskan ulang sepihak (lihat pola di `docs/CONTEXT_VALIDATION_CONFLICTS.md`).

## Konvensi Coding

Yang **masih fleksibel**: gaya kode sehari-hari — struktur folder di dalam layer (Repository/Service, dsb.), konvensi penamaan file/kelas, dan detail implementasi yang tidak disebutkan di ADR manapun. Ini beda dari arsitektur inti (lihat §Status Proyek) yang sudah frozen. Saat mulai coding, usulkan pola mengikuti best practice Laravel yang konsisten dengan ADR yang ada, dan diskusikan dengan user saat itu juga sebelum diterapkan luas. Begitu konvensi disepakati, catat di sini agar konsisten ke depannya.

## Cara Kerja (Workflow)

Alur wajib untuk perubahan non-trivial — **jangan lewati tahapan ini**:

1. **Rencanakan & review dulu** — sebelum eksekusi besar (migrasi DB, banyak file, fitur baru), susun rencana dan minta persetujuan user terlebih dahulu. Jangan langsung eksekusi.
2. **Setelah rencana disetujui** → buat **GitHub issue** untuk task tersebut.
3. **Buat branch baru** dari issue tsb, kerjakan perubahan **di branch itu** (bukan langsung di branch utama).
4. **Review kembali** hasil kerja di branch tsb bersama user.
5. Jika disetujui → **commit → push → merge branch**.

Tidak pernah commit/push/merge tanpa persetujuan eksplisit user di tiap tahap review di atas.

## Environment & Setup

Belum relevan — akan diisi begitu Laravel project di-init (versi PHP, cara jalankan `.env` per tenant/Central DB, seeder, dsb).
