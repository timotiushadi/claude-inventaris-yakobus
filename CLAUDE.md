# Project Context — Sistem Inventaris Aset Paroki St. Yakobus

> File ini adalah **orientasi cepat** untuk Claude Code di awal sesi kerja. Requirement produk lengkap, arsitektur teknis, dan keputusan desain **tidak** disalin ke sini — tempatnya di dokumen-dokumen di bawah. File ini hanya index + hal-hal yang tidak tertulis di requirement (konvensi kerja, preferensi, status proyek berjalan).

## Apa Proyek Ini

Sistem digitalisasi inventaris aset untuk Paroki St. Yakobus (3 tenant: Paroki SY, Kapel JP, Stasi AG) — menggantikan pencatatan Excel manual dengan pencatatan berjenjang, traceability penuh, audit via QR, dan penyusutan otomatis. Backend Laravel 13 + MySQL ([ADR-0006](docs/adr/0006-mysql-database-engine.md), menggantikan PostgreSQL di MRD asli), frontend React + Inertia + shadcn/ui.

Ringkasan satu-halaman: [docs/prd/00-overview.md](docs/prd/00-overview.md).

## Peta Dokumentasi

| Butuh tahu...                                            | Baca                                                                         |
| -------------------------------------------------------- | ---------------------------------------------------------------------------- |
| Requirement produk (fitur, business rules, alur kerja)   | [docs/prd/](docs/prd/README.md) — dipecah per modul                          |
| Arsitektur teknis (stack, data placement, entity model)  | [docs/architecture/overview.md](docs/architecture/overview.md)               |
| Skema database + urutan migrasi + test isolasi           | [docs/architecture/database-schema.md](docs/architecture/database-schema.md) |
| Keputusan arsitektur signifikan & histori/konsekuensinya | [docs/adr/](docs/adr/)                                                       |
| Desain UI/UX                                             | [docs/design/](docs/design/); sumber visual: `docs/design/Sistem Inventaris St. Yakobus.figcraft` (FigCraft, sejak 26 Oktober 2026) |
| Dokumen sumber asli (docx/pdf)                           | [docs/requirement/](docs/requirement/)                                       |
| Catatan serah-terima sesi kerja sebelumnya               | [docs/handoff/](docs/handoff/)                                               |
| Jawaban pertanyaan terbuka lama (Q-01…Q-05)              | [docs/decisions-resolved.md](docs/decisions-resolved.md)                     |
| Konflik antar dokumen yang belum/sudah ditutup           | [docs/CONTEXT_VALIDATION_CONFLICTS.md](docs/CONTEXT_VALIDATION_CONFLICTS.md) |

**Aturan penting**: nomor `BR-xxx` / `FR-xxx` / `NFR-xxx` / `AD-xxx` / `DD-xxx` dipertahankan identik di seluruh dokumen turunan agar tertelusuri ke Master Requirement Document v9.5 (`docs/requirement/Master_Requirement_Sistem_Inventaris_Aset_St_Yakobus_v9_5.docx`). Bila ada perbedaan baca antara dokumen turunan dan dokumen sumber, **dokumen sumber v9.5 yang berlaku** — **kecuali** ada ADR berstatus Accepted di [docs/adr/](docs/adr/) yang secara eksplisit menggantikan bagian tersebut; dalam hal itu, **ADR yang berlaku**. Urutan precedence lengkap: [docs/INDEX.md](docs/INDEX.md) §Source of Truth Priority.

**Penomoran "Phase 2.x"**: `docs/ROADMAP.md` memakai dua penomoran berbeda. §7 memakai penomoran isi (2.2 = Authentication, 2.3 = Tenant Context, dst.), §20 memakai penomoran checkpoint kerja (2.2 = Infrastructure Schema, 2.3 = TenantContext, 2.5 = Authentication, dst.). **Rujukan "Phase 2.x" dalam percakapan kerja selalu berarti penomoran §20**, dan urutan pengerjaan mengikuti §20 — bukan urutan §7. Jangan menyimpulkan urutan kerja dari §7. Hal yang sama berlaku untuk Fase 3, 4, dan 5: **rujukan "Phase 3.x", "Phase 4.x", dan "Phase 5.x" berarti penomoran checkpoint kerja di §20A, §20B, dan §20C**, bukan penomoran isi di §8, §9, dan §10 (mis. Pemindahan Massal adalah 5.2 di §10 tetapi 5.3 di §20C). _(Ditambah 24 Oktober 2026, checkpoint 6.0:)_ **rujukan "Phase 6.x" berarti penomoran checkpoint kerja di §20D**, bukan penomoran isi di §11 (mis. Jadwal Pemeliharaan adalah 6.1 di §11 tetapi 6.2 di §20D).

> **Catatan (Claude Project):** bila sesi ini juga punya akses ke dokumen terlampir di Claude Project, abaikan salinan MRD/Change Set berlabel **v9.1** di sana — **usang**. Baseline yang berlaku adalah repo ini, v9.5 (`docs/requirement/`). MRD v9.5 sendiri menyatakan menggantikan seluruh versi v1.0–v9.4.

## Status Proyek

**Sudah mulai coding.** Fase dokumentasi/perencanaan (M0, M1) tertutup 9 September 2026. Laravel sudah di-init dari `laravel/react-starter-kit`, dan checkpoint **2.1 Framework Scaffold**, **2.2 Infrastructure Schema**, **2.3 TenantContext**, **2.4 RBAC**, **2.5 Authentication** serta **2.6 Tenant Selection** sudah selesai. Sampai 8 Oktober 2026 seluruh Fase 2 (hingga 2.14), seluruh Fase 3 (3.0-3.10), dan seluruh Fase 4 (4.1-4.8: Perolehan Aset, Detail, Edit, Riwayat Status, Item Anak Tipe A dan B, Pemakaian master sungguhan, Scan QR, Integration Test, dan Phase Gate) juga sudah selesai; **Fase 4 TERTUTUP 8 Oktober 2026 dengan sign-off Gate** (`docs/ROADMAP.md` §9, milestone M3 Asset Registry Ready).

Fondasi infrastruktur dari checkpoint 2.2-2.6 (daftar lengkap tabel, model, dan layar sesudahnya ada di `docs/ROADMAP.md` §20, §20A, §20B dan `docs/architecture/database-schema.md`): 7 tabel infrastruktur (`tenants`, `users`, `roles`, `permissions`, `role_permissions`, `user_tenant_roles`, `user_tenant_role_events`), 5 model + factory, seeder matriks kewenangan (3 tenant / 7 role / 58 permission / 183 `role_permissions` — sejak 28 Oktober 2026 (6.5a) termasuk `po.cancel` untuk Admin, Inventaris, Sie Sarpras; sejak 16 September 2026 57 / 180 dengan 15 kapabilitas lihat per modul dan 6 kapabilitas tindakan baru; sebelumnya 36 / 88), `DevUserSeeder`, mekanisme tenant (`TenantContext`, `TenantScope`, `BelongsToTenant`, dua middleware), RBAC (`AbilityResolver`, `TenantRoleAssignment`, penyambungan ke Gate lewat `Gate::after`), dan autentikasi (penolakan akun nonaktif di `FortifyServiceProvider`, middleware `EnsureAccountIsActive`, berkas bahasa `lang/id/`).

**Fase 5 (Movement & Loan) TERTUTUP 21 Oktober 2026: Gate 5.9 ditandatangani pemilik (issue #190, sign-off di `docs/ROADMAP.md` §10; milestone M4 Asset Operations Ready tercapai). Uji asap peramban pemilik lulus dengan satu temuan bukan-penghalang (issue #194, lunas 21 Oktober 2026 oleh PR #195); catatan Gate (d), pembacaan `asset_loans` tanpa scope untuk "Tertahan", dibawa apa adanya sebagai catatan terbuka. Fase berjalan: Fase 6 (Maintenance, PO & Vendor); 6.0 Penetapan keputusan selesai (24 Oktober 2026, issue #200, dimerge PR #201), checkpoint selesai terakhir 6.7-dok ADR-0013 Akses Vendor (6 November 2026, issue #259, tingkat C, DOKUMEN SAJA, tanpa kode/test/migrasi/seeder, seed tetap 58 / 183; G-305 sampai G-310; ADR-0013 Accepted menambah ADR-0001 dengan sumber konteks tenant kedua khusus Portal Vendor dan memperluas ADR-0010 dengan grup teks `portal`; keputusan pemilik Q1-Q10 dicatat; C48 sampai C50 Closed; 6.7 dipecah menjadi 6.7a backend sesi, 6.7b gerbang Portal, 6.7c layar petugas; dimerge PR #260, 19e64f8); sebelumnya 6.6c Header lembar PO (5 November 2026, issue #251, G-294 sampai G-299; tingkat A untuk migrasi + `PurchaseOrderWriter`, B untuk layar dan lembar; tiga migrasi kolom, seed tetap 58 / 183; Perihal wajib, Rencana Pengerjaan opsional berpasangan, identitas Penerbit per tenant lewat `TenantIdentitySeeder`, telepon Mitra, lembar cetak mengikuti templat pemilik; dimerge PR #252, c6f098a; uji asap peramban pemilik LULUS (5 November 2026); frame FigCraft BELUM digambar); sebelumnya 6.6b Dokumen PO: layar (4 November 2026, issue #246, G-289 sampai G-293; tingkat B, tanpa migrasi dan tanpa penulis data baru, seed tetap 58 / 183; rute dan halaman cetak SCR-G07, dialog Unggah ber-TTD SCR-G08 dan Batalkan SCR-G15, tab Dokumen, revisi isi lembar cetak keputusan pemilik Q-A; dimerge PR #247, 061e96d; uji asap peramban pemilik LULUS (5 November 2026); frame FigCraft BELUM digambar); sebelumnya 6.6a Dokumen PO: backend (3 November 2026, issue #242, G-283 sampai G-288; tingkat A, satu migrasi kolom `signed_scan_path`, pintu Terbit/Batal/unduh; dimerge PR #243, df9d299); sebelumnya 6.5b Layar PO (3 November 2026, issue #238, G-275 sampai G-282; tingkat B, tanpa migrasi, tanpa kapabilitas baru, seed tetap 58 / 183; layar Daftar, Detail, form Buat/Ubah Draft, pindai QR di form, pilih-banyak di Rekomendasi, chip Kanal 2 "Dalam PO Aktif" dan filternya; dimerge PR #239, a6c0c1a; uji asap peramban pemilik LULUS (5 November 2026); frame FigCraft BELUM digambar); sebelumnya 6.5a Backend Purchase Order (28 Oktober 2026, issue #234, G-267 sampai G-274; tingkat A, lima migrasi, `po.cancel` di seed 58 / 183, tanpa layar dan tanpa pintu Terbit/Batal; dimerge PR #235, a7d0198); sebelumnya 6.4b Rekomendasi pemeliharaan rutin: layar SCR-G01 (27 Oktober 2026, issue #230, G-261 sampai G-266; tingkat B, tanpa migrasi/indeks/kapabilitas baru; dimerge PR #231, 91975a0; uji asap peramban pemilik LULUS 27 Oktober 2026); sebelumnya 6.4a Rekomendasi pemeliharaan rutin: backend baca-saja (27 Oktober 2026, issue #228, G-255 sampai G-260; tingkat B, tanpa rute/migrasi/indeks/kapabilitas baru; dimerge PR #229, 0da7d0a); sebelumnya 6.3b Pemeliharaan internal: layar (26 Oktober 2026, issue #224, G-249 sampai G-254; tingkat B, tanpa migrasi, tanpa kapabilitas baru; dimerge PR #225, ef675cb; uji asap peramban pemilik LULUS 27 Oktober 2026); sebelumnya 6.3a Pemeliharaan internal: backend (26 Oktober 2026, issue #220, G-241 sampai G-248; tingkat A, tabel `asset_maintenances`, tanpa kapabilitas baru; C45 Closed; dimerge PR #221, 1b32c3c); sebelumnya 6.2d Penonaktifan jadwal saat hibah (26 Oktober 2026, issue #216, G-232 sampai G-240; tingkat A, tanpa migrasi, tanpa kapabilitas baru; C44 Closed; dimerge PR #217, 18bf7c9); sebelumnya 6.2b Master Jenis Pekerjaan SCR-L16 dan tab Jadwal Pemeliharaan SCR-C15 (26 Oktober 2026, issue #208, dimerge PR #209, d431e3a, G-228 sampai G-230; tingkat B, tanpa migrasi; disusul perbaikan tata letak dialog PR #211 dan pemindahan sumber desain ke FigCraft PR #213, G-231); sebelumnya 6.2a Jadwal Pemeliharaan Aset: backend dan mesin interval bersama (25 Oktober 2026, issue #204, G-215 sampai G-224; tingkat A); 6.1 Penjaga statis kapabilitas Policy (25 Oktober 2026, issue #202, G-214); berikutnya 6.7a (sesi kerja vendor: backend, tingkat A; wajib mengganti `WorkSessionTerminator` dan menulis ulang test D17, ROADMAP G-288, G-307, G-309), lalu 6.7b (gerbang Portal, tingkat A tertinggi) dan 6.7c (layar petugas, tingkat B); jalur H (tur panduan, ADR-0014; H.1 selesai 5 November 2026) berjalan sejajar dengan Fase 6, H.2 sampai H.4 belum dikerjakan.** Riwayat checkpoint Fase 5: checkpoint selesai terakhir sebelum Gate 5.8c SSR Inertia dimatikan eksplisit (15 Oktober 2026, issue #186: `INERTIA_SSR_ENABLED=false` bawaan, test pembukti isolasi); sebelumnya 5.8b Test konkurensi MySQL Fase 5 (14 Oktober 2026, issue #185: M58 sampai M61 dan perbaikan penghitung `waitUntilBlocked`, tanpa kode produksi, dimerge PR #187); sebelumnya 5.8a Test integrasi Fase 5 (14 Oktober 2026, issue #183: bukti Gate, SQLite, tanpa kode produksi, dimerge PR #184; pola kerja baru tingkat A/B/C di bagian Pembagian Subagent); sebelumnya 5.7 Halaman ruangan lapangan SCR-D02 penuh (14 Oktober 2026, issue #181: daftar aset aktif + bagian arsip terpisah, tombol Pindahkan ruangan sebagai tujuan lewat keranjang + `?to=`, tab Daftar Aset di Detail Ruangan, kembali ke halaman QR ruangan setelah login); sebelumnya 5.6 Hibah Antar Tenant lengkap (13 Oktober 2026, issue #178): PR-2 (5.6b) Terima Hibah di tenant tujuan -- aset baru bernomor tenant tujuan, nilai lewat `GiftValuationResolver` (opsi A sementara, dapat diganti ke B lewat konfigurasi), `acquisition_source` kini string + enum `AcquisitionSource`, F13 dan wizard draft hibah; sebelumnya PR-1 (5.6a) sisi asal (issue #178: skema, penjaga dua sisi, `InterTenantGrantor`, F08/F12, kondisi Dalam Proses Hibah; aset asal berstatus Dihibahkan saat BA final diunggah); sebelumnya 5.5b Layar Buku Perpindahan Antar Tenant (12 Oktober 2026, issue #176; sebelumnya 5.5a backend, issue #172, 5.5-dok, issue #170, dokumen saja, dan 5.4b Layar Peminjaman & Pengembalian, 11 Oktober 2026, issue #168). Serah-terima Fase 6: `docs/handoff/2026-10-19-fase-6-kickoff.md`. **Keputusan pemilik 19 Oktober 2026 (Gate 5.9, ROADMAP G-189):** catatan butir 4 Gate diterima sebagai catatan; G-179 butir 2 (urutan kunci Terima Hibah: Buku -> draft -> penghitung) menggantikan G-70 butir 1; kelompok default K1, K2, K5 butir 2-3, dan K6 disetujui (butir lain tetap berlabel default arsitek, daftar di G-189); arah C19 pilihan A (pelengkapan lokasi "Tidak Diketahui" lewat Pemindahan resmi; C19 tetap OPEN formal sampai catatan perubahan PRD-12/BR-159 dan perubahan `AssetMover` dikerjakan). C30 sudah diputuskan pemilik 12 Oktober 2026 dan dicatat di [ADR-0012](docs/adr/0012-hibah-antar-tenant-dan-buku-dua-sisi.md) (Accepted): hibah antar tenant = aset baru di tenant tujuan, baris aset asal tidak pernah berganti `tenant_id`; Buku Perpindahan adalah tabel transaksi dua sisi. Butir ADR-0001 yang menyatakan hibah = update `tenant_id` pada baris yang sama **digantikan** ADR-0012; keputusan inti ADR-0001 tidak berubah. Layar peminjaman 5.4b (G-141 sampai G-151) sudah disetujui pemilik 12 Oktober 2026. **Keputusan pemilik 12 Oktober 2026** (issue #174, ROADMAP §20C G-168): pinjam ke Peminjam Internal yang tenant sasarannya nonaktif ditolak (pengembalian tetap boleh; diterapkan di 5.5b, sudah); tenant tujuan boleh melihat status Buku, nomor perpindahan, dan tanggal langkah pada baris Pinjam (daftar putih tetap); hibah: kondisi "Dalam Proses" berlaku sampai Selesai (C33 Closed) dan catatan batal berstatus akhir "Dibatalkan" (C35 Closed); nilai aset hasil hibah sementara opsi A (salin nilai/tanggal/umur asli), dapat diganti ke opsi B lewat satu `GiftValuationResolver` + konfigurasi (nama = default arsitek) (G-97; konfirmasi akhir Bendahara ditunggu, tidak memblokir). Tidak ada lagi keputusan pemilik yang menghalangi 5.6a atau 5.6b (default 5.5b = G-169 dan G-170 berlaku sampai pemilik keberatan); utang sinkron PRD-02/UF-07/PRD-05 ada di G-166. Rencana dan keputusan Fase 5 (G-69 dst.; aturan koreksi G-84: inti diputuskan pemilik, turunan dan default menunggu konfirmasi, lihat G-118; default arsitek 5.5 di G-158 sampai G-165) ada di `docs/ROADMAP.md` §20C; serah-terima di `docs/handoff/2026-10-08-fase-5-kickoff.md`. Fase 4 tertutup, checkpoint terakhirnya 4.8 Phase Gate. _(Ditambah 4 November 2026:)_ checkpoint **6.6b** (layar dokumen PO: halaman cetak, dialog Unggah ber-TTD dan Batalkan, tab Dokumen; issue #246, G-289 sampai G-293, tingkat B; dimerge PR #247, 061e96d) selesai (didahului 6.6a, issue #242, G-283 sampai G-288, dimerge PR #243, df9d299; catatan ini sudah dilampaui: checkpoint selesai terakhir Fase 6 per 6 November 2026 adalah 6.7-dok, berikutnya 6.7a). Status terkini selalu dibaca dari `docs/ROADMAP.md` §20D dan §24 — bukan dari file ini.

_(Ditambah 7 November 2026:)_ checkpoint **6.7a** (sesi kerja vendor: backend, issue #263, tingkat A; tiga migrasi `2026_11_07_01000{1,2,3}`, `WorkSessionManager`, terminator sungguhan menggantikan implementasi sementara, tiga rute JSON; G-311 sampai G-315; seed tetap 58 / 183) SELESAI dan dimerge 8 November 2026 (PR #264, 640e78e; review Opus tengah dan akhir tanpa blokir, CI hijau); berikutnya 6.7b (gerbang Portal, tingkat A tertinggi) lalu 6.7c (layar petugas); serah-terima: `docs/handoff/2026-11-08-fase-6-7b-kickoff.md`.

**Jalur H (tur panduan dan tur uji; sejajar Fase 6, tidak mengganti penomoran 6.x; [ADR-0014](docs/adr/0014-tur-panduan-dan-tur-uji.md), `docs/ROADMAP.md` §20D dan G-300 dst.):** H.0 prototipe driver.js (issue #250, spike TIDAK dimerge, uji peramban pemilik lulus 5 November 2026) dan H.1 kerangka + tur pengenalan "Pindahkan aset" (issue #255, tingkat B, 5 November 2026; dimerge PR #256, 3b5e566; uji asap peramban pemilik LULUS 5 November 2026; frame FigCraft BELUM digambar) SELESAI. Berikutnya H.2 (panel tur uji + berkas tur uji 6.5b/6.6b), H.3 (Catatan Perubahan), H.4 (tur pengenalan lanjutan). Tur uji dan Catatan Perubahan baru DIPUTUSKAN di ADR-0014, belum dibangun.

**Arsitektur inti sudah frozen** — bukan "belum ditentukan". Keputusan di [docs/adr/](docs/adr/) berstatus Accepted (single database + `tenant_id`, satu role per user per tenant, RBAC native Laravel, fixture provider boundary, MySQL, konvensi skema, Fortify dengan fitur dibatasi, bahasa antarmuka Indonesia lewat `lang/`, hibah antar tenant sebagai aset baru dan Buku Perpindahan dua sisi -- [ADR-0012](docs/adr/0012-hibah-antar-tenant-dan-buku-dua-sisi.md)) dan **tidak dibuka lagi** kecuali ada requirement baru yang benar-benar bertentangan — dan itu wajib dilaporkan sebagai konflik, bukan diputuskan ulang sepihak (lihat pola di [docs/CONTEXT_VALIDATION_CONFLICTS.md](docs/CONTEXT_VALIDATION_CONFLICTS.md)).

**Utang yang tercatat, bukan terlupa**: kelima test isolasi `docs/architecture/database-schema.md` §8 sudah hijau sejak 2.4, jadi kewajiban pengujian isolasi ADR-0001 terpenuhi. Utang yang masih terbuka — ADR-0009, komponen scaffold, AD-01, dan utang yang dibawa dari Gate Fase 4 — dikelompokkan di `docs/ROADMAP.md` §6 "Utang yang masih terbuka"; konflik dokumen yang masih OPEN ada di `docs/CONTEXT_VALIDATION_CONFLICTS.md`. Utang Gate Fase 5 dan utang polesan #192/#194/#196 (bukan penghalang) juga tercatat di `docs/ROADMAP.md` §6.

## Konvensi Coding

Yang **masih fleksibel**: gaya kode sehari-hari — struktur folder di dalam layer (Repository/Service, dsb.), konvensi penamaan file/kelas, dan detail implementasi yang tidak disebutkan di ADR manapun. Ini beda dari arsitektur inti (lihat §Status Proyek) yang sudah frozen. Saat mulai memakai pola baru, usulkan mengikuti best practice Laravel yang konsisten dengan ADR yang ada, dan diskusikan dengan user saat itu juga sebelum diterapkan luas. Begitu konvensi disepakati, catat di sini agar konsisten ke depannya.

Yang **sudah disepakati** dan berlaku sekarang:

- **Primary key UUID** lewat trait `HasUuids` bawaan Laravel 13 (sudah `uuid7()`). Tidak perlu trait sendiri. Kolomnya `CHAR(36)`.
- **Apa pun yang mematikan event Eloquent menghasilkan `id` kosong** — UUID dibuat di event `creating`. Termasuk `WithoutModelEvents` di seeder. Jangan dipakai pada model ber-UUID.
- **Tabel murni pemetaan tanpa kolom waktu**: `permissions`, `role_permissions`, `user_tenant_roles` memakai `public $timestamps = false` (waktu pemberian dicatat `granted_at`).
- **Tanpa package permission pihak ketiga** — RBAC native, lihat [ADR-0003](docs/adr/0003-laravel-native-tenant-rbac.md).
- **Kapabilitas disambungkan ke Gate lewat `Gate::after`**, bukan `Gate::before` atau `Gate::define` per kode. Akibatnya Policy diputuskan lebih dulu, jadi **setiap Policy wajib memeriksa sendiri kepemilikan kapabilitasnya** lalu menambahkan batasannya. Alasan lengkap di ADR-0003 §Klarifikasi 9 September 2026.
- **Kode kapabilitas di `app/Policies` wajib literal dan diperiksa LANGSUNG di badan setiap method publik Policy** (method bantu tidak dihitung; delegasi ke method bantu akan merah); literal kode kapabilitas di seluruh `app/` dipindai `PolicyCapabilityGuardTest` (6.1, G-214): menambah Policy tidak perlu mendaftarkan berkas; kapabilitas baru wajib masuk `PermissionSeeder` di PR yang sama; jangan membandingkan kode lewat query (kolasi MySQL tidak peka huruf).
- **`MaintenanceScheduleEditor` adalah satu-satunya penulis definisi Jadwal Pemeliharaan** (checkpoint 6.2a, G-215 sampai G-224; 6.2d, G-232) dan `next_due_at`/`last_maintained_at` hanya berubah di dalam `AssetMaintenanceSchedule::unlocking()` (penulis resmi: editor di 6.2, pencatat pemeliharaan di 6.3); `asset_id` dan `tenant_id` tak berubah, hapus ditolak (nonaktif lewat `is_active`), `AssetMaintenanceScheduleBuilder` menolak update/hapus massal. Urutan kunci: aset, status dari baris terkunci, jadwal (id dicari TANPA kunci lalu dikunci lewat KUNCI UTAMA bila ada; `where('asset_id')->lockForUpdate()` memasang gap lock di UNIQUE dan membuat dua pembuat untuk aset berbeda saling deadlock, M63); UNIQUE `asset_id` ditangkap di luar transaksi sebagai `conflict`. `PUT`: kunci yang tidak dikirim = tidak berubah, `null` eksplisit mengosongkan. Menulis jadwal mensyaratkan `asset.manage` DAN `maintenance.view` (G-225); `next_due_at` harus strict setelah `last_maintained_at` (G-223); pada aset milik proses hanya penonaktifan (`is_active=false`) yang diterapkan (G-226). **Hibah (6.2d, G-227, G-232): `MaintenanceScheduleEditor::deactivateForGrant()` adalah satu-satunya jalur penonaktifan saat hibah**, dipanggil `InterTenantGrantor::closeAtOrigin()` SESUDAH `AssetStatusChanger::markGrantedInterTenant()` di transaksi yang sama; TANPA pemeriksaan kapabilitas (default arsitek, belum dikonfirmasi pemilik, G-233; pengecualian atas butir `asset.manage` DAN `maintenance.view` di atas, karena unggah BA final sudah dijaga `asset.grant.final.upload`), hanya `is_active` dan `updated_by` yang ditulis, idempoten, wajib di dalam transaksi dan pada aset berstatus Dihibahkan. Urutan kunci `closeAtOrigin`: aset -> status -> Buku -> [aset ulang] -> jadwal lewat kunci utama; jangan menambah bacaan tanpa kunci sebelum kunci aset di `closeAtOrigin` (snapshot InnoDB, M66b) dan jangan memanggilnya di transaksi luar yang sudah membaca. Jadwal TIDAK memuat Jenis Pekerjaan dan tidak menghitung keadaan jatuh tempo (6.4).
- **`App\Support\Scheduling\DueDateCalculator` adalah satu-satunya mesin interval Item Anak Tipe A dan Jadwal Pemeliharaan** (G-216): rumus tenggat (`next()`), jangkar (`deriveAnchor()`, `rederiveAnchor()`), dan normalisasi definisi (`normalizeDefinition()`). Jangan menulis aturan interval kedua di penulis mana pun; penulis memetakan `IntervalDefinitionException` ke pengecualian domainnya sendiri.
- **`MaintenanceRecorder` adalah satu-satunya pembuat baris `asset_maintenances`, dan `MaintenanceScheduleEditor::applyMaintenance()` satu-satunya jalur yang memajukan jadwal karena pemeliharaan dicatat** (checkpoint 6.3a, G-241 sampai G-248). Tabel hanya-tambah (`AppendOnly`); recorder tidak pernah menulis tabel `assets`. Urutan kunci: aset `lockForUpdate` sebagai PERNYATAAN PERTAMA transaksi (tanpa bacaan tanpa kunci sebelumnya: snapshot InnoDB, M66b), status dari baris terkunci, Jenis Pekerjaan `sharedLock`, jadwal (id dicari tanpa kunci lalu dikunci lewat kunci utama), INSERT; `applyMaintenance` menolak dipanggil di luar transaksi. Rumus tenggat hanya lewat `DueDateCalculator::nextAfter()`. Foto: nama disk HANYA dari `config('inventory.maintenance_photo_disk')` (`MaintenancePhotoFiles::disk()`), privat, dilayani controller (tenant + `asset.view`), tidak pernah URL publik. Tab riwayat terlihat pemegang `asset.view`; `cost` dan `created_by_name` dikirim ke SEMUA pemegang `asset.view` sejak 6.3b (keputusan pemilik a = B, bunyi G-211; kompromi 6.3a "hanya `maintenance.view`" DIBATALKAN, G-249; C23 OPEN sebagai default G-211); mencatat butuh `maintenance.record-without-vendor` DAN `maintenance.view`. Penjaga statis `MaintenanceLockPatternGuardTest` melarang `where('asset_id')->lockForUpdate()` di `app/Support/Maintenance`.
- **Keadaan jatuh tempo Jadwal Pemeliharaan hanya di `MaintenanceDueTiming::evaluate()` (per baris) dan scope `AssetMaintenanceScheduleBuilder` (`recommendable()`, `dueInMonth()`, `overdue()`; per kueri)** (checkpoint 6.4a, G-255 sampai G-259): jangan menulis rumus ketiga (payload, controller, klien). HANYA `>=` dan `<` pada string `Y-m-d`, BUKAN `<=`/`>`/`whereDate`: SQLite menyimpan `Y-m-d 00:00:00` dan tidak dapat membedakannya, jadi bukti batas tanggal ada di grup `mysql` (`MaintenanceRecommendationMySqlTest`). Tanggal dibandingkan sebagai string `Y-m-d` di kedua sisi (jangan cast `date` lawan `FiscalCalendar::today()`). "Hari ini" (WIB) dibekukan SATU kali per permintaan oleh pemanggil dan diteruskan ke `MaintenanceRecommendationQuery::dueThisMonth()/overdue()`. Aset yang dikecualikan = status milik proses (`MasterStatus::scopeOwnedByProcess()` / `isOwnedByProcess()`), bukan `dihitung_aset_aktif`.
- **SCR-G01 (Rekomendasi Pemeliharaan Rutin) hanya membaca lewat `MaintenanceRecommendationQuery` (himpunan) dan `MaintenanceDueTiming::evaluate()` (per baris)** (checkpoint 6.4b, G-261 sampai G-266): baris dibangun HANYA oleh `MaintenanceRecommendationRowPayload` (daftar putih literal, tanpa id jadwal, `tenant_id`, anchor, interval, pelaku; `can.view_asset` prop tingkat atas). `$now` dan "hari ini" dibekukan SEKALI per permintaan di `MaintenanceRecommendationController` dan diteruskan ke kueri DAN penilai (satu baris tidak boleh muncul di dua bagian di sekitar 00:00 WIB). Klien memetakan `due_state` server lewat satu fungsi (`scheduleMarkerProps()`) ke `DueMarker` apa adanya dan tidak menghitung tanggal.
- **`MenuBuilder::childGroup()` bercabang EKSPLISIT per grup (`asset`, `movement`, `maintenance`) dengan `default => throw LogicException`** (6.4b, K-5): grup berdaftar anak baru yang lupa didaftarkan gagal keras, bukan diam-diam memakai anak menu Aset.
- **Daftar tabel (`md` ke atas) dan kartu (di bawahnya) boleh dirender sebagai dua set DOM yang disembunyikan CSS selama baris TANPA dialog atau menu** (6.4b, pola `loan-table.tsx`, G-262 a); aksi yang berbeda antara ponsel dan desktop tetap wajib satu cabang lewat `useIsMobileShell()` (G-190).
- **Purchase Order punya penulis tunggal** (checkpoint 6.5a, G-267 sampai G-274): `PurchaseOrderWriter` satu-satunya pembuat `purchase_orders` dan penulis isi Draft (header + baris) + event pertama; `PurchaseOrderLifecycle` satu-satunya penulis `purchase_orders.status`, `purchase_order_items.active_asset_id`, `assets.active_purchase_order_id`, dan event transisi, dengan inti `protected` (transisi sistem 6.8/6.11 hanya di inti; diuji lewat subkelas test `Tests\Support\PurchaseOrderLifecycleProbe`; PO aktif di test larangan HANYA lewat inti ini, jangan `statusOnlyForMapTests()`; keadaan yang tak lagi bisa dicapai lewat pintu resmi, mis. aset dipinjam yang lalu diklaim, hanya lewat `PurchaseOrderLifecycleUnguardedProbe`); `PoNumberIssuer` satu-satunya penulis `po_number_counters` (panggil `prepare($type, $year)` DI LUAR transaksi dan hitung tahun SEKALI lewat `PoNumberIssuer::yearNow()`); `ActivePurchaseOrderConditions` satu-satunya pembaca "PO aktif" (BR-170). Model menolak ubah/hapus massal (`PurchaseOrderBuilder`, `PurchaseOrderItemBuilder`), PO tidak pernah dihapus (dibatalkan), baris PO hanya dihapus lewat `PurchaseOrderItem::deletingForDraft()` oleh writer, dan "Terbit membeku" (G-195). Pintu Terbit/Batal: lihat konvensi 6.6a di bawah.
- **Aturan kunci untuk tabel anak ber-FK** (6.5a, analisis deadlock K-1): MENYISIP atau MENG-UPDATE baris anak ber-FK ke `assets` atau `purchase_orders` memasang kunci BERSAMA pada baris induk. Penulis baru yang menyentuh aset WAJIB mengunci aset lebih dulu, terurut `id` huruf kecil `SORT_STRING` (`PurchaseOrderRules::sortedAssetIds()`), sebagai pernyataan pertama transaksi; DILARANG memegang baris PO atau penghitung lalu menunggu aset; penanda aset (`active_purchase_order_id`) TIDAK boleh ditulis sebelum PO terkunci (S->X). "Aset dalam PO aktif" TIDAK boleh dibaca dengan kueri keanggotaan PO berkunci bersama: ia dibaca dari penanda pada baris aset yang sudah dikunci pemanggil (nol kunci tambahan, tanpa gap lock).
- **Satu sumber petunjuk larangan** (6.5a): `AssetStatusChanger::manualChangeBlockingReason()` (milik proses + PO aktif; dipakai `changeManually` pada baris terkunci, Detail Aset, dan kartu scan) dan `MaintenanceRecorder::blockingReason()` (dipakai `record()` dan `locked_reason`); jangan menulis ulang aturannya di controller. `AssetStatusChanger` memanggil kontrak lewat container (`conditions()`), BUKAN konstruktor: subkelas anonim di test lama tidak punya argumen konstruktor, jadi jangan "memperbaikinya". `markGrantedInterTenant` dan sumber usulan vendor (6.9) tidak memeriksa PO (G-193). Pemuat `asset:...` berdaftar kolom (`with('asset:id,...')`) yang kodenya memanggil petunjuk ini WAJIB menyertakan `active_purchase_order_id`, kalau tidak `ActivePurchaseOrderConditions` melempar `LogicException` (gagal keras, D-5).
- **Berkas PO (penawaran dan scan ber-TTD) hanya lewat `PurchaseOrderFiles`** (6.5a, 6.6a, G-283 sampai G-288): nama disk HANYA dari `config('inventory.purchase_order_disk')` (`PurchaseOrderFiles::disk()`, privat; menolak keras disk bernama `public` atau ber-`visibility = public`, DA-8); disimpan sebelum transaksi dan dibuang bila gagal; satu-satunya penyaji adalah `PurchaseOrderDocumentController` (404 bila jalur bukan milik tenant/PO atau berkas hilang; attachment, `nosniff`, `private, no-store`, CSP `sandbox`) dan TIDAK PERNAH `temporaryUrl` atau URL publik. Berkas ber-TTD diisi SEKALI (`signed_scan_path`) dan tidak dapat diganti. `PUT purchase-orders/{purchaseOrder}` adalah PENGGANTIAN PENUH isi Draft (beda dari konvensi `PUT` Jadwal); `Route::bind('grant')` global, jadi rute PO memakai nama parameter `purchaseOrder`.
- **Terbit dan Batal PO hanya lewat pintu `PurchaseOrderLifecycle::issue()` / `issueWithUpload()` / `cancel()`** (checkpoint 6.6a, G-283 sampai G-288). Urutan kunci TERBIT: berkas disimpan dan id aset/baris/`mitra_id` dibaca tanpa kunci di luar transaksi -> aset EKSKLUSIF terurut -> Mitra BERSAMA -> PO EKSKLUSIF (kunci utama) -> revisi, peta, `mitra_id` -> baris PO EKSKLUSIF lewat `find(id)` per id terurut (BUKAN kunci rentang, BUKAN bacaan biasa) -> status aset BERSAMA -> validasi bisnis (`guardTransition`, di INTI) -> klaim, penanda aset, status + `signed_scan_path` di satu `save()`, event. BATAL sama tanpa berkas, Mitra, dan kunci status; memanggil `WorkSessionTerminator` satu kali. Pintu dipanggil sebagai transaksi TERLUAR (hanya dari controller; syarat docblock, bukan penjaga kode, G-235); berkas ber-TTD dibuang DI DALAM `issueWithUpload` sebelum `ConcurrencyFailure::attempt()` menelan galatnya; test MySQL memanggil `issue()` tanpa transaksi luar. Penolakan bisnis Terbit dijawab pada SATU kunci galat `issue` (dialog membaca `errors.issue`; berkas `signed_scan`; alasan batal `reason`); konflik tetap 409.
- **SATU aturan penghalang Terbit** (6.6a): `PurchaseOrderLifecycle::issueBlockingReason()` (murni: status milik proses, dipinjam, hibah berjalan), `mitraBlockingReason()`, dan petunjuk layar `issueBlockers()` (konstan 3 kueri; `asset_in_active_po` lebih dulu); jangan menulis aturan kedua di controller atau klien. "Dalam PO aktif" ditegakkan `assertClaimable` + UNIQUE, bukan fungsi itu.
- **`WorkSessionTerminator` dipasang `WorkSessionManager` sejak 6.7a** (G-200, G-288): binding di `AppServiceProvider` (implementasi sementara 6.6a sudah dihapus). `WorkSessionTerminatorGuardTest` (D17) membuktikan Batal PO lewat pintu publik dari container, TANPA penggantian binding, sungguh menutup sesi (`po_dibatalkan`, `closed_by` = pembatal). Berjalan di transaksi Batal dan mengunci Sesi Kerja PALING AKHIR lewat KUNCI UTAMA sebagai anak PO; aturan penulis sesi lengkap ada di butir `WorkSessionManager` di bawah.
- **"Dalam PO Aktif" hanya dibaca lewat kontrak kondisi** (checkpoint 6.5b, BR-170, G-278): per baris HANYA `AssetTransactionConditions::isInActivePurchaseOrder()`, per kueri HANYA `ActivePurchaseOrderConditions::constrainToActive()`; layar tidak membaca `assets.active_purchase_order_id` sendiri dan tidak menanyakan tabel PO. SATU pengecualian: `AssetPurchaseOrderPayload` boleh membaca `assets.active_purchase_order_id` HANYA untuk mengambil id/nomor PO sesudah kontrak menjawab aset berpenanda. Chip memakai `ConditionChip kind="in_active_purchase_order"` (ikon `Wrench`, tanpa varian) HANYA di tempat yang memuat aset PENUH (Daftar Aset, daftar per ruangan, Detail, kartu scan, Rekomendasi): pemuat aset berdaftar kolom (mis. daftar peminjaman) tidak menyertakan kolom penanda dan akan melempar `LogicException`. Nomor PO dan tautan Detail PO di Detail Aset hanya untuk pemegang `maintenance.view`; chip untuk semua pemegang `asset.view`.
- **Nilai PO hanya dari `PurchaseOrderRules::sumTotals()`** (6.5b, aturan uang): jumlah bagian rupiah dan bagian sen DIJUMLAH TERPISAH sebagai int lalu dibawa, hasil string `"x.yy"` (100 baris maksimum melebihi `PHP_INT_MAX` bila dijumlah dalam sen; `withSum` bukan pilihan). Klien tidak pernah menjumlah atau mengubah harga ke angka; form PO TIDAK memuat total (total hanya di Detail PO), dijaga vitest statis.
- **Form PO: Ubah Draft = `POST` multipart dengan `_method: 'put'`, isian PENUH, `expected_revision` dibekukan, `preserveState: true`** (6.5b, G-272, R5): PHP tidak mengurai multipart pada `PUT` asli; `note` dan `problem_description` dikirim `null` eksplisit, semua baris dikirim, revisi dibaca dari `useState` saat halaman dibuka (bukan prop sesudahnya); konflik (409/toast) tidak boleh mengosongkan isian. Simpan berhasil lewat Inertia = 303 ke Detail PO; cadangan "coba lagi" = Daftar PO.
- **Kelayakan Mitra dan aset untuk Draft PO hanya lewat satu sumber** (6.5b, Q2): `Partner::scopeEligibleForPurchaseOrder()` (kueri) dan `Partner::isEligibleForPurchaseOrder()` (per baris), serta `PurchaseOrderWriter::draftBlockingReason()` (murni, tanpa query) yang dipakai penulis ATAS baris terkunci dan layar sebagai petunjuk ATAS baris tanpa kunci; jangan menulis aturan kedua. Petunjuk hanya saran: aset terhalang tetap bisa ditambahkan ke form, penentu tetap penulis saat simpan.
- **Kandidat aset form PO hanya lewat `PurchaseOrderCandidatePayload`** (6.5b): SATU bentuk `{asset_id, asset_number, name, room, blocked_reason}` untuk baris `?ids[]=`, kotak cari (`asset_candidates`, prop `Inertia::optional`, maksimal 20) dan hasil scan; jangan membuat bentuk kedua. Kotak cari dan scan butuh `po.create` + `maintenance.view` (Policy `create`) + `asset.scan-qr` + `asset.view` (S2); endpoint scan (`purchase-orders.scan-candidate`) memakai `ScanCodeResolver` APA ADANYA, jawaban `not_found` identik untuk aset tenant lain dan nomor fiktif, QR Ruangan ditolak (`room_code`), pesan tidak memantulkan kode. Klien tidak mengurai kode (dijaga vitest statis).
- **Pilih-banyak Rekomendasi bersifat per halaman**: kotak centang hanya bagi `can.create_po` (`po.create` + `maintenance.view`), hanya baris yang sedang dimuat, maksimal 100 (= `PurchaseOrderRules::MAX_ITEMS`), aset dalam PO aktif nonaktif beralasan (`aria-disabled`); tanpa keranjang lintas halaman.
- **Tab Riwayat Pemeliharaan dan dialog Catat Pemeliharaan hanya MEMBACA payload 6.3a** (checkpoint 6.3b, G-249 sampai G-251; `resources/js/components/assets/maintenance-records/`). Klien tidak mengurutkan, tidak menebak izin, dan TIDAK menghitung atau menampilkan tenggat baru (rumus hanya di server, `DueDateCalculator`). `expected_next_due_at` dan URL aset DIBEKUKAN saat dialog dibuka (`useState`, jangan dibaca dari prop sesudahnya) dan `expected_next_due_at` dikirim hanya bila kotak "Perbarui jadwal" dicentang; kotak itu tidak dicentang bawaan dan tidak dirender bila jadwal aktif tidak ada atau `next_due_at` null. Foto dikecilkan lewat `compressImage()` tanpa atribut `capture`; catatan kompresi = panel netral `bg-surface` (bukan amber). Tanpa tombol ubah/hapus pada riwayat (S-04).
- **Setiap penulis `user_tenant_roles` wajib memanggil `AbilityResolver::flush()`** di request yang sama. `TenantRoleAssignment` sudah melakukannya; penulis lain harus ikut.
- **PHPDoc `@property` lengkap di setiap model**, plus komentar yang menyebut nomor requirement/ADR yang jadi alasannya. Ikuti model yang sudah ada di `app/Models/`.
- **Komentar dan pesan pengecualian ditulis bahasa Indonesia**; nama kelas, method, variabel, dan pesan commit bahasa Inggris.
- **Warna di React ambil dari token Design Foundation** (`text-destructive`, bukan `text-red-600`). `input-error.tsx` sudah ikut sejak 2.5; sisa scaffold yang belum ikut ada di daftar utang handoff.
- **Fondasi desain tidak punya warna sukses.** Pesan netral memakai pola "Panel penegas" `FOUNDATION.md` §5 (`bg-surface`), bukan hijau. Warna yang boleh dipakai hanya empat ramp fondasi: netral, aksen, aksen 2, dan peringatan (amber; ditambah 24 September 2026, 3.3c, khusus warning yang tidak memblokir — jangan dipakai untuk error atau sukses). Jangan menambahkan warna di luar keempat ramp itu.
- **Teks yang dilihat pengguna ditulis bahasa Indonesia, sumbernya `lang/id/`** ([ADR-0010](docs/adr/0010-bahasa-antarmuka-dan-lokalisasi.md)). Jangan menulis teks Indonesia langsung di komponen React. Komponen membacanya lewat `useTranslation()` di `resources/js/lib/translations.ts`; grup `ui` dikirim sebagai prop bersama dari `HandleInertiaRequests`. `lang/id/validation.php` sengaja tidak lengkap — tambahkan terjemahan saat aturannya mulai dipakai.
- **Judul dan deskripsi layar auth diberikan sebagai kunci teks, bukan teks jadi.** Objek `Page.layout` statis dievaluasi saat modul dimuat dan tidak dapat memanggil hook; `AuthLayout` yang menerjemahkan.
- **Setiap model master memakai trait `IsMasterData` dan memasang interface `MasterRecord`** (checkpoint 3.1). Kolom wajib `is_active` + `deleted_at`. "Hapus" di layar master = `discard()` (isi `deleted_at`); hapus permanen dan buang baris yang masih dipakai ditolak di event model (BR-08, BR-09). Pemakaian oleh aset dibaca lewat `AssetUsageProvider` (implementasi `EloquentAssetUsageProvider`); master baru wajib didaftarkan di `EloquentAssetUsageProvider::sources()` (atau dikosongkan dengan alasan tertulis), tanpa itu muncul `LogicException`. Pemakaian antar-master ditulis di `isUsedByOtherMasters()`.
- **Master bersama (tanpa `tenant_id`) juga memakai `RecordsSharedMasterWrites`** — jejak `shared_master_audit_logs` terisi otomatis (BR-180, K-8). Master bertenant memakai `BelongsToTenant` sebagai gantinya.
- **Model bertenant boleh dipakai sebagai parameter rute** (checkpoint 3.3b): `bootstrap/app.php` mendahulukan `EnsureAccountIsActive` dan `ResolveTenantContext` dari `SubstituteBindings`. Jangan membalik urutannya; baris tenant lain harus menghasilkan 404, bukan galat konteks.
- **Peringatan lunak yang tidak menggagalkan validasi dikirim lewat `Inertia::flash()`** dan dibaca form dari `page.flash` di `onSaved` `MasterEditDialog` (mengembalikan `false` menahan dialog terbuka). Contoh: peringatan nama Jenis Barang, dikonfirmasi ulang lewat `confirm_name`.
- **Layar master baru didaftarkan di `MasterDataCatalog`** (nama rute `master-data.{jamak}.index`); anak menu desktop dan halaman pintu masuk Master Data muncul sendiri. Tabelnya memakai `MasterTable` + `ScopeNotice` (`resources/js/components/master-data/`), dan pemakaiannya didaftarkan di `EloquentAssetUsageProvider::sources()` (lihat butir di atas).
- **Daftar tetap yang mengikuti aturan, bukan pilihan Admin, jadi enum PHP di `app/Enums`** (keputusan 3.3a-G), mis. `TaxGroup`. Bukan tabel master.
- **Kolom kategori yang diwariskan hanya dibaca lewat `MasterCategory::effectiveValues()`** (BR-174, checkpoint 3.3a). Kosong di Sub-kategori = ikuti Kategori Induk. Jangan menulis aturan pewarisan kedua.
- **`AssetEditor` adalah satu-satunya penulis kolom edit aset** (checkpoint 4.4b). Nilai uang, lokasi, status, dan nilai buku tidak pernah ditulisnya.
- **Tabel riwayat hanya-tambah memakai trait `App\Models\Concerns\AppendOnly`** (checkpoint 4.4a, BR-20, S-04): mengubah atau menghapus baris ditolak di event model, `update()`/`delete()`/`forceDelete()` massal (termasuk lewat relasi) ditolak `AppendOnlyBuilder`, `UPDATED_AT = null`, dan tanpa rute ubah/hapus. Kunci asing RESTRICT hanya melindungi induknya (aset/status/pengguna) dari terhapus, bukan baris riwayat. Yang tetap lolos: `saveQuietly`/`deleteQuietly`/`withoutEvents`, `DB::table()`, dan `truncate` -- ditutup lewat review, bukan database.
- **Status aset hanya berubah lewat `App\Support\Assets\AssetStatusChanger`** (satu-satunya penulis `assets.master_status_id` dan `asset_status_histories`). `Asset` menolak perubahan langsung pada `master_status_id`, `location_id`, `book_value_accounting`, `book_value_tax` (BR-19) kecuali di dalam `Asset::unlocking()`, yang hanya dipanggil proses resmi pemilik kolom. Status milik proses (bawaan yang `mengunci_transaksi`) ditentukan lewat `MasterStatus::isOwnedByProcess()` dari penanda, bukan nama.
- **`ChildItemEditor` dan `ChildItemSettler` adalah satu-satunya penulis Item Anak Tipe A** (checkpoint 4.5a, G-26 sampai G-37): definisi/jangkar dan penuntasan. Kolom `master_status_id`, `due_date`, `paid_date`, `next_due_date` hanya berubah di dalam `AssetChildItem::unlocking()`; hapus permanen ditolak (nonaktif lewat `is_active`); `AssetChildItemBuilder` menolak update/hapus massal. Aset berstatus milik proses ditolak penulisnya dengan 422, bukan oleh Policy.
- **Tenggat berikutnya hanya dihitung server** lewat `ChildItemSettler::nextDueFor()`, termasuk untuk pratinjau di dialog Tuntaskan (endpoint baca-saja). Jangan menulis rumus tenggat di klien. Pratinjau memakai `fetch` + `AbortController`, bukan `useHttp`, karena butuh header `Accept: application/json`/`X-Requested-With` dan pembatalan per permintaan.
- **Dialog Tuntaskan membekukan `period_due_date` saat dibuka** (penjaga permintaan ganda): jangan membacanya dari prop setelah itu.
- **Tanggal kalender murni ('YYYY-MM-DD') diformat lewat `formatCalendarDate`, "hari ini" lewat `todayInWib`** (`resources/js/lib/format.ts`); jangan `new Date('YYYY-MM-DD')`, yang menggeser zona waktu. Biaya Item Anak ditampilkan lewat `formatRupiahExact` (sampai dua desimal, tanpa `Number` untuk string desimal).
- **Foto aset dan ruangan yang bisa diperbesar memakai `ZoomablePhoto`/`PhotoZoomDialog`** (issue #134); jangan memasang `<img>` sendiri untuk itu.
- **Kunci teks Item Anak ada di grup `ui.child_item.*`** (`lang/id/ui.php`), satu grup untuk pesan backend dan layar tab.
- **`AssetMover` adalah satu-satunya penulis `assets.location_id` dan `asset_transfers`** (checkpoint 5.1a, G-72, G-100 sampai G-103): `location_id` hanya berubah di dalam `Asset::unlocking(['location_id'], ...)` bersama baris riwayatnya dalam satu transaksi. Urutan kunci: aset (`lockForUpdate`), lalu Ruangan tujuan (`sharedLock`), lalu Alasan (`sharedLock`); `expected_location_id` dibandingkan paling awal (`stale_location`). Larangan status dibaca dari penanda `mengunci_transaksi` langsung, bukan `isOwnedByProcess()`. Pengecualian renderable memakai `report()` yang `Log::info` lalu `return true` (bukan `false`, yang tetap masuk log galat). Kondisi PO/periode audit lewat kontrak `App\Contracts\Assets\AssetTransactionConditions`; Ruangan placeholder dikenali lewat `Location::isUnknownPlaceholderRoom()`.
- **Larangan memindahkan aset hanya dibaca lewat `AssetMover::blockingReason()`** (checkpoint 5.1b, G-111); jangan menulis ulang aturannya di controller atau klien. Teks alasan untuk layar: `AssetTransferException::messageFor()`.
- **Pilihan tujuan dialog Pindahkan lewat `App\Support\Assets\AssetTransferOptions`** (G-112), predikatnya sama dengan `AssetMover`; empat field aksi Pindahkan di Detail Aset dan kartu scan lewat `AssetTransferPayload`.
- **`expected_location_id` dibekukan saat dialog Pindahkan dibuka** (`useState`), jangan dibaca dari prop sesudahnya; kirim lewat `useForm` + `transform` (pola dialog Ubah Status Komponen).
- **`ChildItemStatusChanger` adalah satu-satunya penulis status dan riwayat status Item Anak Tipe B** (checkpoint 4.5b, G-38 sampai G-45): `master_status_id` hanya berubah di dalam `AssetChildItem::unlocking()`.
- **`PieceCounter` adalah satu-satunya rumus hitungan per set/per biji** (G-39). Klien hanya menampilkan `piece_count` dari server; jangan menghitung ulang.
- **Pesan `prohibited` khusus Item Anak dipasang per request** (`messages()` lewat `ChildItemRules::prohibitedMessages()`), jangan di blok `custom` global `lang/id/validation.php`: blok itu berlaku untuk semua request, termasuk Master Data.
- **Datetime ISO (mis. `created_at`) diformat lewat `formatDateTimeWib`** (`resources/js/lib/format.ts`), bukan `formatCalendarDate`.
- **`AssetLoanRecorder` dan `AssetLoanReturner` adalah satu-satunya penulis `asset_loans` dan `assets.is_on_loan`** (checkpoint 5.4a, G-85 sampai G-87, G-136, G-137): `is_on_loan` hanya berubah di dalam `Asset::unlocking()`, kolom pengembalian `asset_loans` hanya di dalam `AssetLoan::unlocking()` dan diisi sekali; `AssetLoanBuilder` menolak update/hapus massal. Satu kapabilitas `asset.loan.record` (`AssetPolicy::recordLoan`) untuk pinjam DAN kembali.
- **Keterlambatan peminjaman dihitung saat dibaca** (hari ini WIB melewati `planned_return_date`, peminjaman terbuka); TIDAK ada kolom `is_overdue` (menyimpang dari DD-29, G-85). Jangan menambah kolom atau penjadwal untuknya.
- **Pengembalian SELALU boleh** (G-86): tanpa pemeriksaan status aset, PO, maupun keadaan Peminjam. Larangan pinjam hanya status `mengunci_transaksi` atau PO aktif; sudah dipinjam = konflik `already_on_loan` (409).
- **`UsageSource::direct(..., whereNull: [...])`** untuk pemakaian yang hanya dihitung bila kolom tertentu kosong (G-138): Peminjam dihitung dari peminjaman TERBUKA saja.
- **Koreksi pemindahan hanya lewat `AssetMover::cancelTransfer()`** (checkpoint 5.2, G-118 sampai G-124): satu-satunya penulis baris pembatalan; baris asal tidak pernah diubah. Aturan penolakannya SATU: `AssetMover::correctionBlockingReason()`, dipakai terkunci oleh penulis dan tanpa kunci oleh SCR-F01 sebagai petunjuk; jangan menulis aturan kedua. "Pemindahan terbaru" selalu dibaca lewat `Asset::transfers()` (satu-satunya urutan) TANPA kunci rentang indeks lalu dikunci lewat kunci utama -- `transfers()->lockForUpdate()->first()` menahan sisipan aset tetangga (terbukti M14c).
- **Tombol Koreksi hanya di SCR-F01** (`MovementTable`), nonaktif beralasan bila terhalang; tab Riwayat Pemindahan dan linimasa Detail Aset hanya menampilkan penanda "Pembatalan"/"Dibatalkan", tidak pernah tombol (FOUNDATION §8, S-04).
- **Migrasi yang menambah UNIQUE pada kolom kunci asing di MySQL harus menyiapkan `down()`**: `dropUnique` langsung gagal galat 1553 karena indeks implisit kunci asing ikut dibuang saat UNIQUE dibuat; buat indeks biasa dulu (contoh: `2026_10_09_020001`).
- **Penomoran aset hanya lewat `AssetNumberIssuer`**; pemanggil yang menerbitkan nomor di dalam transaksi WAJIB memanggil `prepare()` di luar transaksi lebih dulu (impor: `prepare()` lalu `lockCounters()` terurut), supaya dua pencatat tidak saling deadlock di baris penghitung (G-67).
- **Pembeda kode scan hanya di server lewat `App\Support\Scan\ScanCodeResolver`** (checkpoint 4.6, G-52); klien tidak mengurai nomor aset maupun URL, dan tujuan redirect dibangun dari rute sendiri. Pembaca kamera hanya lewat `resources/js/lib/qr-detector.ts` (G-55).
- **`AssetMover::moveMany()` adalah satu-satunya jalur Pemindahan Massal** (checkpoint 5.3, G-125 sampai G-133): satu transaksi, penolakan per aset sebagai savepoint, `kind = massal` dengan satu `transfer_batch_id`.
- **Penulis yang mengunci banyak aset wajib mengunci urut `id` huruf kecil dengan `SORT_STRING`** (G-125): urutan PHP yang sama di semua penulis aset mencegah deadlock ANTAR PENULIS ASET, tetapi bukan jaminan mutlak: kunci bersama pada status/Ruangan/Alasan dapat membentuk siklus dengan edit Admin yang meminta kunci eksklusif; InnoDB membatalkan satu korban (1213), data utuh (G-128, G-134 butir 9, test M23).
- **Baris `master_statuses` aset dibaca dengan kunci bersama di jalur berkunci** (G-128, menutup G-106 untuk status); urutan baku pemindahan: aset -> status -> Ruangan tujuan -> Alasan. Admin yang mengedit status menunggu batch selesai.
- **Keranjang Pemindahan Massal hanya berpindah lewat `useMoveCart`** (`resources/js/hooks/use-move-cart.ts`, sessionStorage per tenant + pengguna, G-129); jangan membaca atau menulis sessionStorage-nya langsung, dan setiap tombol Keluar dan setiap ganti tenant berhasil memanggil `clearAllMoveCarts()`.
- **Penulis master yang bisa menunggu kunci milik transaksi massal menangani deadlock/lock-wait dengan toast 'coba lagi', bukan 500** (G-134 butir 9): bungkus tulisan dengan `ConcurrencyFailure::attempt()` (`app/Support/Concurrency`) lewat `guardedWrite()` di trait `DiscardsMasterRows`, seperti `StatusController`; `QueryException` non-konkurensi tetap dilempar.
- **`InterTenantTransferLedger` adalah satu-satunya penulis Buku Perpindahan Antar Tenant** (`inter_tenant_transfers`, langkah, penghitung nomor; checkpoint 5.5a, ADR-0012, G-153, G-158 sampai G-162). `AssetLoanRecorder`/`AssetLoanReturner` memanggilnya SATU kali masing-masing, tanpa observer/listener; kolom proses Buku hanya berubah di `InterTenantTransfer::unlocking()`. Pengembalian toleran: kegagalan Buku tidak menggagalkan pengembalian (G-86), ketidakcocokan tampil sebagai Tertahan. Panggil `prepare()` DI LUAR transaksi lebih dulu (pola `AssetNumberIssuer`).
- **Payload baris Buku dibangun HANYA lewat `TransferLedgerRowPayload::forOrigin`/`forDestination`** (checkpoint 5.5b, G-159, G-168 butir 2, G-169): daftar putih berupa array literal; sisi tujuan tanpa `id`, `from_room_text`, `note`, pelaku, dan tautan aset, kunci baris klien tujuan = `transfer_number`. Tipe React baris = gabungan terdiskriminasi `OutgoingRow | IncomingRow` menurut `direction`. Tertahan hanya dibaca dari `held`/`held_step` server; jangan menebak langkah di klien. Status Buku adalah teks biasa, bukan `StatusBadge`.
- **Penanda Peminjam Internal hanya lewat komponen `InternalBorrowerTag` (`resources/js/components/loans`) dan ringkasan `BorrowerSummary`** (5.5b, G-163): teks sekunder "Internal · {Kode}" tanpa garis tepi, isian, atau warna tenant; jangan membuat chip bergaris untuknya (tertukar dengan Kanal 2) dan jangan memuat relasi Peminjam tanpa `BorrowerSummary::with()`.
- **Penolakan tenant sasaran Peminjam Internal yang nonaktif punya SATU sumber aturan di `Borrower`** (`scopeUsableAsLoanTarget()` untuk daftar pilihan dan `hasUsableLoanTarget()` per baris, G-168 butir 1); pengembalian tetap selalu boleh. Form Master Peminjam wajib mempertahankan nilai terpasang di pilihan walau tenantnya nonaktif (`defaultValue`).
- **Buku dibaca lewat `TransferLedgerSideScope` (dua sisi, kurung OR) dan TIDAK PERNAH lewat `TenantContext::runWithout()`** (ADR-0012 butir 5, G-159). Payload sisi tujuan Pinjam = daftar putih (nomor aset, uraian, kode tenant lawan); jangan kirim `from_room_text`, `note`, `from_asset_id`, `asset_loan_id`, atau nama pelaku. Relasi `fromAsset`/`loan` bernilai null di sisi tujuan; jangan dipakai untuk payload.
- **"Tertahan" hanya dihitung di `TransferLedgerState::isHeld()` (per baris) dan `InterTenantTransferBuilder::held()` (per kueri)** (G-157): tidak disimpan sebagai status, keterlambatan bukan Tertahan; jangan menulis rumus ketiga. Itu juga SATU-SATUNYA pembacaan `asset_loans` tanpa scope tenant (hanya menurunkan boolean "peminjaman masih terbuka"); jangan diperluas. `isRowHeld()` satu query per baris, bukan untuk daftar.
- **Peminjam Internal dikenali lewat `borrowers.internal_tenant_id`**, bukan teks nama (C36, G-162, G-164); aturannya di `App\Rules\InternalBorrowerTenant`. Perintah `transfers:backfill-inter-tenant-loans [--dry-run]` mengisi penanda (nama atau instansi persis) lalu Buku untuk peminjaman terbuka.
- **Keterlambatan peminjaman HANYA dihitung di `LoanTiming::evaluate()` (per baris) dan `AssetLoanBuilder::overdue()` (per kueri)** (checkpoint 5.4b, G-148): jangan menulis rumus ketiga, juga tidak di klien (React hanya menampilkan `state`, `days_overdue`, `days_remaining` dari server), dan jangan membandingkan cast `date` dengan `FiscalCalendar::today()`.
- **Tombol Kembalikan dan panel peminjaman berjalan dibaca dari `current_loan` (relasi `openLoan`), BUKAN dari `is_on_loan`** (G-143, G-140 butir 5); tombol Pinjamkan tidak dirender bila `current_loan` ada. Keadaan macet (`is_on_loan` tanpa baris terbuka) tampil sebagai Pinjamkan nonaktif beralasan tanpa tombol Kembalikan, dan teksnya tidak menyuruh mengembalikan barang.
- **Baris SCR-F01 adalah gabungan terdiskriminasi menurut `type`** (`TransferRow` | `LoanRow` di `movement-table.tsx`, G-146): tombol Koreksi hanya untuk `transfer`. Di server tiap bagian union dibangun lewat `toBase()` dari model ber-`TenantScope` (`MovementHistoryQuery`); jangan membuat bagian union dari `DB::table()`, yang melewati scope tenant.
- **Chip "Sedang Dipinjamkan" yang terlambat memakai `<ConditionChip kind="on_loan" variant="overdue" />`** (FOUNDATION §5 "Chip kondisi -- varian", G-145); jangan menggandakan kelasnya di tempat lain. Dialog peminjaman dan pengembalian membekukan id aset, Ruangan, `loan.id`, dan ringkasan saat dibuka.
- **SSR Inertia mati secara bawaan (`INERTIA_SSR_ENABLED=false`, checkpoint 5.8c, G-188)**; menyalakannya adalah keputusan terpisah (proses Node, audit keadaan modul, uji isolasi tenant). `SsrState` bersifat scoped dan menyimpan render pertama, jadi test yang menyalakan SSR wajib `app()->forgetScopedInstances()` antar permintaan (contoh: `tests/Feature/Inertia/InertiaSsrTest.php`).
- **Buku Hibah ditulis hanya lewat `InterTenantGrantor` (sisi asal) dan `InterTenantTransferLedger`** (checkpoint 5.6 PR-1, G-171 sampai G-176); status `Dihibahkan` hanya lewat `AssetStatusChanger::markGrantedInterTenant`, berkas BA hanya lewat `GrantDocumentFiles` dan disajikan lewat controller (disk privat). Status yang tidak dapat dihibahkan dikenali lewat `MasterStatus::UNGRANTABLE_CODES` (kode tetap), bukan nama atau penanda.
- **Penjaga dua sisi mengikuti pemilik langkah (`InterTenantTransferStatus::writerSide`)**: tenant tujuan hanya boleh menulis langkah dan kolom sisinya sendiri; jangan dilonggarkan dan jangan memakai `runWithout()`. Peta transisi status Buku ada satu tempat di enum. `Route::bind('grant')` berlaku global dan hanya mencari sisi ASAL; rute sisi tujuan (PR-2) WAJIB memakai nama parameter lain.
- **Kondisi "Dalam Proses Hibah" dan Tertahan Hibah hanya dihitung di `TransferLedgerState` dan `InterTenantTransferBuilder` (`inGrantProcess()`, `held()`)**; payload Hibah per sisi hanya lewat `TransferLedgerRowPayload::forOriginGrant/forDestinationGrant` (daftar putih; sisi tujuan tanpa BA, alasan batal, ruangan asal, pelaku, tautan, id).
- **Nilai aset hasil hibah hanya dihitung di `GiftValuationResolver`** (checkpoint 5.6 PR-2, G-177..G-182): kebijakan `GiftValuationPolicy` dari `config('inventory.gift_valuation_policy')` (env `GIFT_VALUATION_POLICY`, default `original_cost`); `AssetFinalizer` hanya memetakan hasilnya, isian wizard untuk draft hibah diabaikan, tujuan membaca POTRET nilai, bukan aset asal. Aset hibah memakai `acquisition_source = hibah_antar_tenant` (enum `AcquisitionSource`, bukan konstanta `Asset`).
- **Draft hibah (`asset_drafts.grant_transfer_id`) hanya dibuang lewat `InterTenantGrantReceiver::discardDraft()`** (`AssetDraft::discardingGrant()`); `deleting` langsung ditolak. Sisi tujuan mengunci Buku dulu, baru draft, baru penghitung nomor (urutan terbukti lewat M52).
- **Baris Daftar Aset hanya dibangun `AssetListRowPayload`; daftar aset per ruangan (aktif + arsip) hanya `RoomAssetsPayload`** (checkpoint 5.7, G-183/G-184): aset keluar (`dihitung_aset_aktif = false`, dasar PENANDA bukan nama) tampil di bagian arsip, bukan daftar utama. Tujuan QR ruangan sebelum tenant dipilih hanya lewat `PendingRoomDestination` (ID ruangan di session server + kedaluwarsa, divalidasi ulang di tenant terpilih; jangan memakai `url.intended`). Pilihan tujuan tombol Pindahkan ruangan: alasan terhalang hanya lewat `AssetTransferOptions::destinationBlockedReason`.
- **Aksi yang berbeda antara ponsel dan desktop dirender SATU cabang lewat `useIsMobileShell()`** (`resources/js/hooks/use-mobile-shell.ts`, breakpoint `lg`, sama dengan shell; issue #192, G-190), BUKAN dua set elemen yang disembunyikan CSS (menggandakan dialog dan peran di DOM dan di test).
- **Dialog terkendali yang dibuka dari `DropdownMenu` WAJIB lewat `useDeferredMenuAction` dan `restoreFocusTo`** (issue #192, G-190): aksi dijalankan di `onCloseAutoFocus` setelah menu tertutup, dan dialog dirender sebagai saudara menu, bukan di dalam Content. Radix Dialog hanya mengembalikan fokus ke `DialogTrigger`; tanpa `restoreFocusTo` fokus jatuh ke body. Kesalahan ini TIDAK tertangkap jsdom, jadi masuk uji asap. Item menu nonaktif memakai `aria-disabled` + alasan terlihat (bukan prop `disabled` Radix). Kelas menu hanya lewat `components/assets/asset-menu.tsx`.
- **Predikat aksi peminjaman (pinjam/kembali/macet) hanya dari `loanActionState()`** di `asset-loan-trigger.tsx` (issue #192, G-190, G-143): Kembalikan dibaca dari `current_loan`, bukan `is_on_loan`; kartu scan dan header Detail Aset memakai predikat yang sama.
- **App Shell merender SATU kerangka lewat `useIsMobileShell()`** (issue #192, G-191 butir 5): jangan merender `{children}` di dua tempat atau menukar kerangka lewat CSS; posisi `<main>` di pohon React dijaga sama di desktop dan ponsel supaya halaman tidak remount saat melewati 1024px.
- **`DateField` (`resources/js/components/ui/date-field.tsx`) adalah satu-satunya isian tanggal** (issue #192, G-191); jangan memakai `<input type="date">`. Aturan tanggal ada SATU tempat di `lib/format.ts` (`isIsoDate`, `formatDisplayDate`, `parseDisplayDate`). `onChange` meneruskan ISO bila lengkap dan sah, `''` bila kosong, dan TEKS MENTAH bila belum lengkap/tidak sah (server menolak lewat `date_format:Y-m-d`); karena itu perbandingan string tanggal di klien wajib didahului `isIsoDate`.
- **Pola daftar tertunda** (issue #192, G-191, tahap 2, TINGKAT A bagian server): baris daftar dimuat lewat `Inertia::defer(fn () => [...], rescue: true)`, satu grup `default` per layar. SELURUH kerja baris (paginate, payload, `can` per baris) ada DI DALAM closure; memanggil `paginate()` di luar closure tidak mempercepat apa pun dan tidak tertangkap test bentuk prop. Prop berkuery lain dibungkus `fn`. Pengalihan "halaman di luar jangkauan" memakai `total($filters)` (pembangun kueri yang sama dengan `paginate()`) HANYA bila `page > 1`. Klien: `<DeferredList data="...">` (`components/deferred-list.tsx`) dengan semua yang membaca baris di komponen anak; kerangka dan galat sesuai FOUNDATION §5, jangan mengarang pola lain per layar. Konvensi test layar tertunda ada di docblock `tests/Concerns/LoadsDeferredInertiaProps.php`.
- **`DialogContent` jangan ditimpa dengan `max-w-full`, `max-h-[90vh]`, atau `overflow-y-auto`** (issue #192, G-191): `dialog.tsx` sudah membatasi lebar (`w-[calc(100%-2rem)]`), tinggi (`max-h-[calc(100dvh-2rem)]`), dan kolom grid; pemanggil hanya menambah `sm:max-w-*`. Dijaga `components/ui/dialog-callers.test.ts`.
- **Tur panduan (jalur H, ADR-0014): driver.js dimuat malas HANYA lewat `resources/js/lib/tour/load-driver.ts`** (satu-satunya `import('driver.js')`, `driver.js/dist/driver.css`, dan `resources/css/tour.css`); tidak ada impor statis (dijaga `lib/tour/tour-static.test.ts`). Judul dan isi di-escape (`escape-html.ts`).
- **Definisi tur hanya di `resources/tours/{intro,test}/{id}.php` (STRUKTUR) dan `lang/id/tours/{intro,test}/{id}.php` (TEKS, kunci turunan id `title`, `steps.{id}.title`, `steps.{id}.body`)**, skema versi 1 dijaga `App\Support\Help\TourSchema` dan `TourFilesGuardTest` (G1 skema, G2 kontrol positif lewat `tests/Fixtures/Tours/invalid/*.php`, G3 `data-tour`, G4 kunci `capability`, G6 kunci dua arah). **Teks tur TIDAK boleh masuk `lang/id/ui.php` atau prop `translations`** (grup `ui` dikirim ke semua peran); teks tur dikirim server lewat `GET help/tours/{tour}` setelah disaring kapabilitas oleh `App\Support\Help\TourGate` (satu-satunya gerbang; tanpa pemeriksaan peran di React). Katalog dibaca `TourCatalog` (berkas yang tidak berpasangan atau salah bentuk dilewati; berkas yang gagal dimuat, mis. galat sintaks, dilewati dan di-`report()`, bukan 500; semuanya merah di CI). Prop bersama `help.intro` hanya ada bila ada tur terlihat; tanpa query tambahan.
- **Sasaran tur hanya literal `data-tour="{area}.{layar}.{elemen}"`** (huruf kecil-kebab, `^[a-z0-9-]+(\.[a-z0-9-]+){1,3}$`), bukan kelas CSS atau `data-testid`, tidak pernah `data-tour={...}`; setiap sasaran tur aktif harus ada di sumber dan setiap atribut harus dirujuk tur (G3). Langkah tur TIDAK masuk ke dialog atau menu yang terbuka: sorot pemicunya, jelaskan isinya di teks (DA-8).
- **Tombol Bantuan (`components/help/help-button.tsx`) TIDAK dirender di layar tanpa tur** (kunci `help` tidak dikirim). Bila ada lebih dari satu tur, mulai dari `DropdownMenu` lewat `useDeferredMenuAction`. Navigasi: `useTour` mendengarkan `router.on('start')` DAN `router.on('navigate')` (tombol Kembali peramban hanya memicu `navigate`) dan menghentikan tur hanya bila komponen atau jalur URL berubah; kunjungan sebagian (reload, polling, prop tertunda, perubahan query) tidak mematikannya. Fokus kembali ke tombol Bantuan lewat `queueMicrotask` di `onDestroyed` (driver.js memulihkan fokus sesudahnya ke elemen yang sudah dilepas). Overlay memakai variabel eksplisit `--tour-overlay` di `app.css`.

- **Lembar cetak yang bisa berhalaman banyak = portal di luar `#app` + `#app { display: none }` saat cetak** (`PoSheet`/`PoPrintPortal`/`PO_PRINT_CSS` di `components/purchase-orders/po-sheet.tsx`, checkpoint 6.6b, G-289), BUKAN `visibility: hidden` + `position: absolute` (pola BA Hibah, dibuat untuk SATU halaman dan memotong isi di halaman kedua). Portal diberi `aria-hidden="true"`; kepala tabel berulang (`thead { display: table-header-group }`), baris dan blok tanda tangan `break-inside: avoid`, `@page { size: A4; margin: 1.5cm }`. Layar halaman cetak tetap di dalam AppLayout (indikator tenant); hanya hasil cetak tanpa kerangka.
- **Petunjuk penghalang Terbit hanya lewat `PurchaseOrderIssueHint::firstBlocker()`** (6.6b, G-290): urutannya meniru jalur berkunci (aset pertama menurut `sortedAssetIds` dengan klaim PO aktif lebih dulu, lalu aturan bisnis, lalu Mitra) dan teksnya dibangun `PurchaseOrderException::messageWithAsset()` ("alasan + Aset penghalang pertama: X"): satu pembangun untuk jalur 422 (`userMessage()` mendelegasi) dan petunjuk; jalur konflik (`render()`) memakai teks `ui.purchase_order.flash.*` + `asset_ref` sendiri (hari ini identik, dijaga E11 b; dua sumber teks dapat menyimpang). Dihitung hanya bagi `can.issue` (selain itu null tanpa kueri). Jangan menulis aturan penghalang kedua di layar.
- **Dialog PO (Unggah, Batalkan) menutup diri HANYA bila `purchase_order.status` di props berubah sesudah `onSuccess`, bukan setiap `onSuccess`** (6.6b, G-290 T2): konflik Inertia (`stale_revision`, `po_changed`, `transition_not_allowed`, `asset_in_active_po`) dijawab server `back()` 302 + toast info, jadi bagi `useForm` tampak SUKSES; pola dialog lama yang menutup di `onSuccess` (`grant-cancel-dialog.tsx`, `asset-transfer-dialog.tsx`) TIDAK boleh disalin untuk pintu yang punya konflik. Opsi `preserveState: true` ditulis eksplisit demi kejelasan dan konsistensi dengan `asset-loan-dialog.tsx` (bawaan `router.post` Inertia 3.7.0 sudah true, `@inertiajs/core/dist/index.js:3092`; BUKAN penyebab dialog bertahan); id, revisi, dan status dibekukan saat dialog dibuka. Dialog tetap TERPASANG selama terbuka walau `issue_blocked_reason` berubah pada render ulang (penolakan `errors.issue`), dan ditutup paksa HANYA bila aksinya hilang (`PoHeaderActions`).
- **413 di dialog Unggah ditangani `onHttpException`** (6.6b): `PostTooLargeException` dilempar `ValidatePostSize` sebelum sesi dan CSRF dan dirender HTML bawaan; `response.status === 413` memasang galat lokal (`issue.too_large`) lalu `return false` (Inertia v3 tidak membuka modal galat); status lain diteruskan. Ukuran berkas TIDAK dicek di klien.
- **Unduh berkas dokumen memakai `<a href>` biasa dengan URL Wayfinder, BUKAN `Link` Inertia** (6.6b): `Link` meminta berkas lewat XHR sementara server menjawab lampiran. Server tidak mengirim jalur berkas, hanya `has_offer`/`has_signed_scan`; URL dipakai hanya bila berkasnya ada. Berkas ber-TTD tidak dapat diganti: tanpa tombol Ganti di mana pun.
- **Revisi isi lembar cetak PO hanya lewat `PurchaseOrderPrintPayload::contentRevision()`** (6.6b, keputusan pemilik Q-A, G-289): `revision` dikurangi jumlah event transisi status (`from_status` tidak null), bergantung pada invarian "satu transisi = +1 revisi + 1 event" di `PurchaseOrderLifecycle`. Jangan menampilkan `revision` mentah di kertas; dialog Unggah (selalu Draft) boleh memakai `revision` apa adanya.
- **Aksi header Detail PO hanya lewat `PoHeaderActions`** (6.6b): SATU cabang `useIsMobileShell()` (kluster `h-11` / menu Aksi), keadaan tiap aksi dari `actionState()` (Ubah Draft nonaktif beralasan pada PO bukan Draft, Unggah hanya Draft dan nonaktif beralasan bila terhalang, Batalkan hanya status yang dapat dibatalkan, Cetak semua status); dialog hidup di dalam cabangnya (melintasi `lg` menutup dialog). `formatFileSize` (`lib/format.ts`) adalah satu-satunya format ukuran berkas.
- **Identitas Penerbit lembar PO hanya dibangun `App\Support\Tenancy\TenantLetterhead::for(Tenant)`** (checkpoint 6.6c, G-294 sampai G-299): tenant diberikan pemanggil (`TenantContext::tenant()`, jangan mencari tenant berdasarkan kode), `logo_url` hanya bila `logo_path` cocok `^images/tenant-logos/[a-z0-9-]+\.png$` DAN berkas ada di `public_path()`; jalur mentah tidak pernah ke klien dan `active_tenant` di props bersama tetap empat kunci. Kolom `tenants.address/phone/logo_path` HANYA ditulis `TenantIdentitySeeder` (menimpa kolom dengan nilai seeder non-null, nilai null tidak menghapus; `TenantSeeder` tidak boleh memuatnya). Aturan "hanya seeder yang menulis" ini HANYA dijaga lewat review (tidak ada penjaga model); bila kelak ada rute tulis, tambahkan penjaga. Test yang menguji logo memakai `usePublicPath` ke direktori sementara (dibuang di `tearDown`), bukan `public/` sungguhan.
- **Perihal (`subject`) dan Rencana Pengerjaan (`planned_start_date/_end_date`) PO beku sejak Terbit dan diperiksa murni di luar transaksi** (6.6c): `PurchaseOrderRules::normalizeSubject()`/`normalizePlan()` dipanggil `PurchaseOrderWriter` di samping `normalizeItems`; kolom ini TIDAK masuk `UNLOCKABLE_COLUMNS`; nilai bawaan Perihal tidak pernah dihitung di penulis (urutan kunci tidak berubah, S25/M103). Form SELALU mengirim `subject` dan kedua tanggal (null bila kosong). Migrasi yang membongkar tabel `purchase_orders` per `--path` di test wajib ikut menggulung `2026_11_05_010001`.
- **Logo lembar PO tanpa `loading="lazy"`** (6.6c): salinan cetak ada di portal `display: none` di layar dan gambar lazy tidak dimuat di sana, jadi logo hilang dari cetakan. Tombol Cetak menunggu `decode()` semua gambar `[data-po-print-root] img` (galat ditelan) sebelum `window.print()`. Huruf lembar TETAP Archivo (tanpa serif); header lembar `break-inside: avoid`.

- **`WorkSessionManager` adalah satu-satunya penulis `work_sessions` dan `work_session_events`, sekaligus implementasi `WorkSessionTerminator`** (checkpoint 6.7a, ADR-0013, G-311 sampai G-315): buka, tutup, terbitkan ulang, penutupan `otomatis`, `first_work_at` (sekali, atas permintaan penulis 6.8). Model `WorkSession` menjaga kolom definisi tak berubah, kolom terjaga hanya di `WorkSession::unlocking()`, penutupan akhir yang wajib mengosongkan slot `open_purchase_order_id`, dan `token_hash` 64 heksadesimal huruf kecil (`$hidden`); builder menolak update/hapus massal. Dijaga `WorkSessionSingleWriterGuardTest`. Setiap jalur penutupan lewat `closeLocked()` (satu-satunya); sesi yang sudah lewat batas selalu ditulis `otomatis` dengan `closed_at` = waktu batas; `closed_by` = petugas atau pembatal PO. Pola kunci: Buka = PO eksklusif lewat kunci utama sebagai pernyataan pertama, sesi lama dicari TANPA kunci lewat slot lalu dikunci lewat kunci utama; terminator Batal mengunci sesi PALING AKHIR (sesudah aset, PO, baris PO); DILARANG `where('purchase_order_id'|'open_purchase_order_id')->lockForUpdate()` (`WorkSessionLockPatternGuardTest`). Panggil pintu publik sebagai transaksi terluar (syarat docblock).
- **Batas 60 hari sesi kerja hanya di `WorkSessionTiming::evaluate()` (per baris) dan `WorkSessionBuilder::open()/expired()` (per kueri)** (6.7a): jangkar tanggal WIB `first_work_at` ?? `created_at`, habis bila hari ini >= jangkar + 60 (string `Y-m-d`), `expiring` bila sisa 1 sampai 7; `closed_at` bisa kosong pada sesi yang lewat batas, jadi pembaca memakai penilai/builder. Jangan menulis rumus ketiga; `oldestOpenAnchor()` dan `anchorDate()` satu sumber.
- **Token Sesi Kerja: `{KODE}.{48 alfanumerik}` lewat `WorkSessionToken`; hanya sidik SHA-256 yang disimpan, teks token TAMPIL SEKALI sebagai badan JSON `no-store, private`** (6.7a, ADR-0013 butir 4, DA-13-12): tidak pernah lewat `Inertia::flash()`, session, prop halaman, log, atau konteks `ConcurrencyFailure::attempt()` (hanya id). Rute `purchase-orders/{purchaseOrder}/work-sessions[...]` menjawab JSON untuk permintaan `Accept: application/json` (klien 6.7c WAJIB mengirimnya, lewat `fetch`/`useHttp` + `X-XSRF-TOKEN`, BUKAN `router.post` Inertia, dan tidak menyimpan token di state React sesudah dialog ditutup); jawaban sukses selalu JSON; wewenang `vendor.work-session.open` DAN `maintenance.view` (Policy `openWorkSession`/`closeWorkSession`/`reissueWorkSessionLink`); dua rute bawah memakai `scopeBindings()`. Kolasi `utf8mb4_bin` pada `token_hash` HANYA bila driver MySQL (migrasi mengecek driver; SQLite gagal "no such collation"). `010003 down()` menolak bila `purchase_order_status_events.work_session_id` terisi.

## Cara Kerja (Workflow)

Alur wajib untuk perubahan non-trivial — **jangan lewati tahapan ini**:

1. **Rencanakan & review dulu** — sebelum eksekusi besar (migrasi DB, banyak file, fitur baru), susun rencana dan minta persetujuan user terlebih dahulu. Jangan langsung eksekusi.
2. **Setelah rencana disetujui** → buat **GitHub issue** untuk task tersebut.
3. **Buat branch baru** dari issue tsb, kerjakan perubahan **di branch itu** (bukan langsung di branch utama).
4. **Review kembali** hasil kerja di branch tsb bersama user.
5. Jika disetujui → **commit → push → merge branch**.

Tidak pernah commit/push/merge tanpa persetujuan eksplisit user di tiap tahap review di atas.

**Menjalankan lebih dari satu sesi Claude bersamaan**: seluruh sesi memakai satu working tree, satu `HEAD`, dan satu index yang sama — bukan salinan masing-masing. Aturan giliran git ada di [docs/PARALLEL_SESSIONS.md](docs/PARALLEL_SESSIONS.md); baca sebelum perintah git pertama.

Menemukan konflik antar dokumen: **STOP, laporkan, jangan mengarang aturan** ([docs/ROADMAP.md](docs/ROADMAP.md) §22). Dokumen sumber tidak menjawab sesuatu: **katakan, jangan diisi sendiri.** Commit dipisah per maksud — jangan mencampur perubahan kode dengan format ulang.

## Pembagian Subagent

Definisi lengkap ada di `.claude/agents/`; jangan diulang di sini. Pola kerja (disetujui pemilik 14 Oktober 2026, menggantikan "delegasi wajib" lama):

- **Tingkat risiko per checkpoint**, ditetapkan di rencana: **A** = menyentuh penulis data, urutan kunci, migrasi, isolasi tenant, atau auth produksi; **B** = kode produksi tanpa hal-hal itu, atau checkpoint test yang menjadi bukti Gate; **C** = dokumen atau teks saja. Satu checkpoint boleh punya bagian bertingkat berbeda.
- **`arsitek-opus`** (Opus) menulis rencana beserta KATALOG TEST rinci: nomor, jenis, data awal, hasil konkret (himpunan kunci persis, kode HTTP, jumlah query), kegagalan yang dicegah, penyebab "lulus palsu" yang harus dihindari, dan untuk test MySQL penjaga yang dilepas untuk membuktikan merah. Review independen: tingkat A = tengah + akhir; tingkat B = satu review akhir; tingkat C = tanpa review Opus kecuali diminta. Juga cek bentrok dokumen, desain berisiko, riset, debug akar masalah, dan Phase Gate. Hanya melapor, tidak mengubah kode.
- **`pengembang-sonnet`** (Sonnet) menulis kode DAN test sesuai katalog, membuktikan tiap test bisa merah lewat mutasi lokal (tidak di-commit, dicatat di PR), dan memperbarui dokumen di PR yang sama dengan kodenya (juga ROADMAP/schema, teks `lang/id/ui.php`, pekerjaan desain di FigCraft). Opus dipanggil untuk desain hanya bila ada keputusan arah desain baru atau bentrok dengan MRD.
- **`asisten-haiku`** (Haiku) TIDAK menulis atau mengubah test (uji coba 5.7: menghasilkan test lulus palsu karena data uji tidak berada di tempat yang diuji). Tugasnya: cari kode, `git status`/`git diff --stat`, draf pesan commit, edit kecil satu berkas non-test, dan menjalankan serta meringkas pemeriksaan bila diminta.
- **CI adalah pemeriksa independen** (job `lint · typecheck · test`, `migrate · seed (MySQL)`, `concurrency (MySQL)`); tidak ada run Haiku ganda atas hal yang sama. Sebelum push, sesi utama/Sonnet menjalankan Pint, PHPStan, test terkait (`--fail-on-warning`: CI gagal pada peringatan PHPUnit, mis. data provider dengan argumen berlebih), build, `npm run check`, `types:check`, vitest; test MySQL hanya bila ada perubahan penulis data, kunci, atau migrasi. Jangan menjalankan dua run test sekaligus (satu direktori `Storage::fake` bersama).
- **PR dokumen digabung ke PR kode** checkpoint yang sama, kecuali keputusan besar (ADR).

Aturan git untuk semua agent: **tidak ada subagent yang push atau merge.** Commit dijalankan sesi utama setelah pemilik setuju. Agent berhenti dan melapor bila menemukan bentrok dokumen atau keputusan desain, bukan memutuskan sendiri. Subagent tidak melihat percakapan, jadi instruksi ke mereka harus lengkap.

## Environment & Setup

| Hal | Keadaan |
| --- | --- |
| PHP | 8.3 (`composer.json` menuntut `^8.3`) |
| Laravel | 13.x, starter kit `laravel/react-starter-kit` |
| Database pengembangan | MySQL, `inventory_yakobus` di `127.0.0.1:3306` |
| Node | 22.x |
| Frontend toolchain | `vite-plus`, dijalankan lewat `vp` (`npm run dev`, `npm run build`, `npm run check`, `npm run test`) |
| Auth | Fortify, fitur dibatasi ([ADR-0008](docs/adr/0008-fortify-dengan-fitur-dibatasi.md)) — tanpa registrasi publik (FR-21), tanpa verifikasi email |

**Menjalankan proyek:** `composer dev` (menyalakan `php artisan serve` + queue listener + Vite sekaligus), lalu buka **`127.0.0.1:8000`**. Tanpa Vite, tampilan React tidak terbentuk. Catatan: `127.0.0.1` polos di port 80 **bukan** proyek ini — itu Laragon/Herd yang menyala sendiri bersama Windows dan menunjuk proyek lain.

**Tautan `public/storage` dibuat sekali per lingkungan** dengan `php artisan storage:link`. Tautan ini tidak ikut git; tanpanya foto aset, foto ruangan, dan QR ruangan tampil hitam karena alamat `/storage/...` tidak dilayani.

**Rantai pemeriksaan sebelum commit** — seluruhnya harus hijau:

```
vendor/bin/pint · vendor/bin/phpstan analyse · php artisan test · php artisan migrate:fresh --seed · npm run check · npm run build
```

**Test MySQL (grup `mysql`, checkpoint 4.7b, G-61..G-63).** Uji konkurensi butuh kunci baris MySQL sungguhan, jadi dilewati (skip) di `php artisan test` biasa (SQLite) dan dijalankan terpisah:

```
DB_CONNECTION=mysql DB_DATABASE=inventory_yakobus_test php artisan test --compact --group=mysql
```

- Database lokal `inventory_yakobus_test` dibuat **sekali oleh pemilik** (`CREATE DATABASE inventory_yakobus_test CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;`); test membangunnya ulang sendiri (`migrate:fresh`) di tiap test.
- **Penjaga nama database**: nama WAJIB berakhiran `_test`; test GAGAL KERAS (bukan skip) bila `DB_DATABASE` adalah `inventory_yakobus` atau tidak berakhiran `_test`. Alasannya: `phpunit.xml` memakai `<env>` tanpa `force="true"`, jadi nilai dari shell menang dan `migrate:fresh` bisa tak sengaja menghapus database pengembangan. Penjaga dipasang trait `Tests\Concerns\RequiresMySqlTestDatabase`; test MySQL baru wajib memakainya dan memberi `#[Group('mysql')]`.
- Proses anak (`Tests\Concerns\RunsConcurrentWorker`) menerima env database eksplisit, bukan dari `.env`. Menunggu anak tertahan kunci dibaca dari `information_schema.INNODB_TRX` (butuh hak PROCESS; tanpa itu jatuh ke jeda tetap 6 detik, lebih rapuh).
- Job CI `concurrency (MySQL)` menjalankan perintah yang sama terhadap MySQL 8.4.

**Seed dan akun untuk masuk.** `db:seed` tidak mencetak jumlah baris, jadi "Success" belum membuktikan pemetaan matriks benar. Perintah pemeriksa dan angka yang harus keluar:

```
php artisan tinker --execute "echo App\Models\Tenant::count(), ' tenant / ', App\Models\Role::count(), ' role / ', App\Models\Permission::count(), ' permission / ', DB::table('role_permissions')->count(), ' role_permissions';"
```

```
3 tenant / 7 role / 58 permission / 183 role_permissions
```

Angka ini diuji juga oleh `tests/Feature/Authorization/PermissionMatrixSeedTest.php`, yang membaca tabel Kapabilitas Lihat per Modul langsung dari PRD-10.

Registrasi publik tidak ada, jadi database yang baru di-seed tidak punya siapa pun yang bisa login. Untuk pengembangan: `php artisan db:seed --class=DevUserSeeder` (kredensial dari `DEV_ADMIN_EMAIL` / `DEV_ADMIN_PASSWORD` di `.env`; tanpa itu jatuh ke `admin@paroki.test` / `password`). Seeder ini menolak jalan di luar `local`/`testing`.

**Test memakai SQLite in-memory**, bukan MySQL — `phpunit.xml` mengisi `DB_CONNECTION=sqlite` dan `DB_DATABASE=:memory:` lewat `<env>` TANPA `force="true"`, jadi nilai dari shell menang. Selama env shell tidak diubah, database `inventory_yakobus` tidak tersentuh saat test; test khusus MySQL (grup `mysql`, 4.7b) tidak boleh diarahkan ke `inventory_yakobus` (penjaga nama database wajib berakhiran `_test`, G-62). Perilaku foreign key SQLite tidak sama persis dengan InnoDB; ingat ini saat menulis test isolasi.

**`wayfinder:generate` dijalankan lewat Vite, bukan artisan langsung.** `vite.config.ts` menyetel `formVariants: true`; menjalankan `php artisan wayfinder:generate` sendirian menghasilkan helper tanpa varian `.form`.

**Vitest jangan dipasang** — sudah dibundel `vite-plus`, dijalankan lewat `vp test`.

**Jangan jalankan `npm run check:fix` tanpa melihat cakupannya.** Dulu ia menyentuh 62 berkas termasuk seluruh PRD. `**/*.md`, `docs/**`, dan direktori Wayfinder sudah dikecualikan, tapi tetap periksa `git status` sesudahnya.

### Batasan lingkungan agent

Berlaku bila sesi ini berjalan dari lingkungan agent, bukan langsung di Windows pemilik proyek:

- **PHP ada di container agent, tidak ada di VM jembatan.** Dikoreksi 10 September 2026; catatan lama yang menulis "PHP tidak tersedia di lingkungan agent" **usang**. Container agent membawa PHP 8.4 dan Node 22, jadi kelima mata rantai pemeriksaan dapat dijalankan di sana. VM jembatan ke Windows hanya punya Node.
- **Cara memindahkan repo ke container agent.** `tar` sumber + `vendor/` + `public/build/manifest.json` dari Windows (±52 MB terkompresi), ekstrak di container. `composer install` di container **gagal** — unduhan ke `api.github.com` putus di proxy. Menyalin `vendor/` jauh lebih cepat dan lebih setia. Tanpa `public/build/manifest.json`, 7 test scaffold gagal dengan `ViteManifestNotFoundException` dan terlihat seperti kerusakan padahal bukan.
- **`npm run build` di container butuh cache font.** `fonts.bunny.net` diblokir proxy dengan `403 Forbidden`, dan `laravel-vite-plugin` mengambil CSS font saat build. Salin `node_modules/.cache/laravel-vite-plugin/fonts/` (±250 KB, 14 berkas) dari Windows; plugin membaca cache itu dan tidak menyentuh jaringan.
- **MySQL di container harus MySQL 8, bukan MariaDB.** MariaDB 10.11 menolak `utf8mb4_0900_ai_ci` dengan `Unknown collation`. Pasang `mysql-server-8.0`, dan jalankan dengan `--defaults-file` berisi konfigurasi minimal — berkas `provider_*.cnf` sisa MariaDB di `/etc/mysql/mariadb.conf.d/` membuat `mysqld` gagal start dengan `unknown variable 'provider_bzip2'`.
- **PHP di container agent 8.4, di Windows 8.3.** Belum pernah menimbulkan beda hasil, tapi ini alasan hasil dari container tidak menggantikan pemeriksaan di Windows. **Jangan menyatakan sesuatu hijau tanpa melihat outputnya.**
- **Izin hapus berkas diminta sekali per sesi**, lewat aplikasi Claude di Windows. Tanpa itu `.git/index.lock` yang tertinggal tidak dapat dibersihkan dan perintah git berikutnya gagal dengan `cannot lock ref 'HEAD'`. Minta izinnya di awal; menambal dengan `mv` berkas lock ke nama lain hanya jalan keluar darurat.
- **Tidak ada `gh` CLI dan tidak ada kredensial GitHub di lingkungan agent.** `git push`, `git fetch`, dan `git pull` gagal dengan `could not read Username for 'https://github.com'` — semuanya selalu dari Windows.
- **Panel browser Claude belum tentu login GitHub.** Catatan lama yang menulis "panel browser Claude yang sudah login GitHub" **usang**; dikoreksi 10 September 2026 setelah panel ternyata membuka halaman `Sign in to GitHub`. Repo ini publik, jadi membaca daftar PR, halaman perbandingan, dan status CI tetap bisa tanpa login. Yang butuh login: membuat issue, membuat PR, dan merge. Agent tidak memasukkan kata sandi ke form mana pun — pemilik proyek yang login lebih dulu di panel itu, baru agent melanjutkan. Alternatif tanpa login: tautan berisi `?title=&body=` untuk issue, dan `/compare/<base>...<head>?expand=1&title=&body=` untuk PR.

Remote: `https://github.com/timotiushadi/claude-inventaris-yakobus.git`, default branch `main` (sebelumnya `master`, diganti nama 9 September 2026).

===

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

The Laravel Boost guidelines are specifically curated by Laravel maintainers for this application. These guidelines should be followed closely to ensure the best experience when building Laravel applications.

## Foundational Context

This application is a Laravel application running on PHP 8.3. You are an expert with the Laravel ecosystem. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:

- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain—don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If the user doesn't see a frontend change reflected in the UI, it could mean they need to run `npm run build`, `npm run dev`, or `composer run dev`. Ask them.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

## Replies

- Be concise in your explanations - focus on what's important rather than explaining obvious details.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists (settled decisions, non-obvious traps, standing constraints). Framework and package guidelines that only apply to specific paths (testing, frontend, components) also live there, under `.ai/rules/boost` — this is not just recorded decisions, it is load-bearing guidance you have not seen inline. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.
- Record durable rules with `record-rule` so the next agent or teammate inherits them instead of working them out again. Pass a `glob` (e.g. `app/Http/Controllers/**`), a short `title`, and a few-line `note`. Always use `record-rule`, never your native memory or notes tool — native memory is personal and session-scoped; only `.ai/rules` is shared with the team and persists in the repo.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
    - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.

=== tests rules ===

# Test Enforcement

- Test every code change by adding or updating a test.
- Run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== inertia-laravel/core rules ===

# Inertia

- Inertia creates fully client-side rendered SPAs without modern SPA complexity, leveraging existing server-side patterns.
- Components live in `resources/js/pages` (unless specified in `vite.config.js`). Use `Inertia::render()` for server-side routing instead of Blade views.
- ALWAYS use `search-docs` tool for version-specific Inertia documentation and updated code examples.
- IMPORTANT: Activate `inertia-react-development` when working with Inertia client-side patterns.

# Inertia v3

- Use all Inertia features from v1, v2, and v3. Check the documentation before making changes to ensure the correct approach.
- New v3 features: standalone HTTP requests (`useHttp` hook), optimistic updates with automatic rollback, layout props (`useLayoutProps` hook), instant visits, simplified SSR via `@inertiajs/vite` plugin, custom exception handling for error pages.
- Carried over from v2: deferred props, infinite scroll, merging props, polling, prefetching, once props, flash data.
- When using deferred props, add an empty state with a pulsing or animated skeleton.
- Axios has been removed. Use the built-in XHR client with interceptors, or install Axios separately if needed.
- `Inertia::lazy()` / `LazyProp` has been removed. Use `Inertia::optional()` instead.
- Prop types (`Inertia::optional()`, `Inertia::defer()`, `Inertia::merge()`) work inside nested arrays with dot-notation paths.
- SSR works automatically in Vite dev mode with `@inertiajs/vite` - no separate Node.js server needed during development.
- Event renames: `invalid` is now `httpException`, `exception` is now `networkError`.
- `router.cancel()` replaced by `router.cancelAll()`.
- The `future` configuration namespace has been removed - all v2 future options are now always enabled.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

## Vite Error

- If you receive an "Illuminate\Foundation\ViteException: Unable to locate file in Vite manifest" error, you can run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

=== wayfinder/core rules ===

# Laravel Wayfinder

Use Wayfinder to generate TypeScript functions for Laravel routes. Import from `@/actions/` (controllers) or `@/routes/` (named routes).

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== pest/core rules ===

# Pest

- This project uses Pest. Create tests with `php artisan make:test --pest {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.
- Do not delete tests or test files without approval. They are part of the application.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/pest` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.
- After the feature tests pass, ask the user to run the complete suite with `php artisan test --compact`.

=== inertia-react/core rules ===

# Inertia + React

- IMPORTANT: Activate `inertia-react-development` when working with Inertia React client-side patterns.

</laravel-boost-guidelines>
