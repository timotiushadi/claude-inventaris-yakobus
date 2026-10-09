# Handoff — Kickoff Fase 5 (Movement & Loan)

**STATUS: FINAL — bahan sesi perencanaan Fase 5.** Dokumen ini BUKAN rencana checkpoint.

> **Pembaruan 9 Oktober 2026 (checkpoint 5.0, issue #154):** rencana checkpoint kerja **sudah dibuat** di `docs/ROADMAP.md` §20C (5.0 sampai 5.9; keputusan G-69 dst.). Dokumen ini tetap dipertahankan sebagai bahan asal; teks di bawahnya tidak diubah kecuali dua koreksi bertanda **(dikoreksi 9 Oktober 2026)**. **Koreksi utama: C30 harus diputuskan SEBELUM checkpoint 5.5 (bukan sebelum 5.6),** karena bentuk tabel Buku Perpindahan Antar Tenant dibuat di 5.5. Penomoran "5.x" di bawah ini adalah penomoran isi §10; urutan kerja memakai penomoran §20C.

Teks asli (8 Oktober 2026): Belum ada `docs/ROADMAP.md` §20C; langkah pertama Fase 5 adalah sesi perencanaan bersama pemilik proyek (pola §20A dan §20B), dengan `arsitek-opus` menyusun rencana dan C30 dibawa sebagai keputusan pertama.

Tanggal: 8 Oktober 2026
Untuk: sesi Claude yang merencanakan lalu menjalankan Fase 5 (Pemindahan Permanen, Pemindahan Massal, Peminjaman, Pengembalian, Pinjam dan Hibah Antar Tenant; `docs/ROADMAP.md` §10, PRD-05, UI Blueprint Grup F).
Ditulis oleh sesi yang menutup Fase 4 (checkpoint 4.8, issue #152).

## 1. Keadaan akhir Fase 4

- Fase 4 TERTUTUP 8 Oktober 2026; Gate ditandatangani di `docs/ROADMAP.md` §9 (4 butir PASS, 2 PASS DENGAN CATATAN: QR dapat dicetak/dibaca, Detail aset lengkap). Milestone M3 Asset Registry Ready tercapai. Checkpoint 4.1 sampai 4.8 `[x]` di §20B; keputusan G-1 sampai G-68.
- `main` di `d55ad0c` (merge PR #151) saat Gate dikerjakan; CI hijau di tiga job (`lint · typecheck · test`, `migrate · seed (MySQL)`, `concurrency (MySQL)`). Pekerjaan 4.8 ada di branch `docs/152-gate-fase-4`, belum di-commit pada saat dokumen ini ditulis.
- Seed: 3 tenant / 7 role / 57 permission / 180 `role_permissions` (tidak berubah sepanjang Fase 4).
- Konflik OPEN: C19, C21, C22, C23, C24, C25, **C30** (`docs/CONTEXT_VALIDATION_CONFLICTS.md`). C28 dan C29 tercatat dengan tafsir pemilik. C27 Closed.
- Daftar utang lengkap, dikelompokkan menurut fase jatuh tempo: `docs/ROADMAP.md` §6 "Utang yang masih terbuka" (baris "Utang dari Gate Fase 4").

## 2. Konvensi yang lahir di Fase 4 (ringkas; rujukan lengkap di `CLAUDE.md` §Konvensi Coding)

Sesi Fase 5 menyentuh aset, jadi tiga kelompok ini wajib diingat:

- **Kolom terkunci pada `Asset`** (BR-19, G-21): `master_status_id`, `location_id`, `book_value_accounting`, `book_value_tax` hanya berubah di dalam `Asset::unlocking()`, dan hanya dipanggil proses pemilik kolom. **`location_id` adalah milik proses Pemindahan** (Fase 5); jangan menulisnya dari kode lain, dan jangan menambahkan pengecualian di penjaga.
- **Status hanya lewat `App\Support\Assets\AssetStatusChanger`**; status milik proses dibaca lewat `MasterStatus::isOwnedByProcess()` (dari penanda `mengunci_transaksi` dan `is_system`, bukan nama, BR-165). Aset berstatus milik proses ditolak penulisnya dengan 422, bukan oleh Policy (G-20, G-24).
- **Tabel riwayat hanya-tambah memakai trait `AppendOnly`** (BR-20, S-04). Riwayat pemindahan dan peminjaman sepola; `ImportBatch` dan `AssetStickerPrint` belum memakainya (utang, §6).
- Master dipakai lewat `AssetUsageProvider` (`EloquentAssetUsageProvider::sources()`); penjaga cakupan G-64/G-65 membaca skema nyata dan akan GAGAL begitu tabel baru punya kunci asing ke master yang belum terdaftar (lihat §5).
- Peringatan lunak lewat `Inertia::flash()` + konfirmasi ulang (pola `confirm_name`, `confirm_paid_date`); tanggal kalender murni lewat `formatCalendarDate`/`todayInWib`; teks lewat `lang/id/` dan `useTranslation()`; warna hanya empat ramp fondasi.
- Objek milik tenant lain = **404**, juga untuk layar detail dan `qr.rooms.show` (G-68); pesan scan netral (G-53).
- Test konkurensi (`lockForUpdate`) hanya berarti di MySQL: grup `mysql`, database `inventory_yakobus_test`, penjaga nama `_test` (G-61, G-62). Fase 5 akan butuh itu untuk pemindahan bersamaan (dua orang memindahkan aset yang sama) — pola ada di `tests/Feature/Concurrency/`.

## 3. Ketergantungan Fase 5 ke Fase 4

| Hal di Fase 4 | Akibat untuk Fase 5 |
| --- | --- |
| `Asset::unlocking(['location_id'], ...)` | Satu-satunya jalan menulis `location_id`; Pemindahan adalah pemiliknya (G-21). Penulis pemindahan wajib mengikuti pola `AssetStatusChanger`: kunci baris aset, riwayat hanya-tambah dalam transaksi yang sama |
| `assets.is_on_loan` (boolean, sudah ada sejak skema awal, indeks `tenant_id,is_on_loan`) | Penanda "dipinjamkan" (chip kondisi) ditulis proses Peminjaman/Pengembalian; kartu scan (SCR-D01, G-50) sudah menyiapkan chip |
| Enum `AssetStatusChangeSource` hanya `manual` | Hibah menukar status ke "Dihibahkan" dan butuh sumber baru; "Dihibahkan" adalah status bawaan `is_system`, mengunci transaksi, jadi **milik proses** (tidak dapat dipilih atau dilepas manual, G-20). `asset_status_histories.source_type` + `source_id` sudah disiapkan |
| `assets.acquisition_source` ENUM MySQL `pembelian\|donasi` (migrasi `2026_09_25_040002`) | PRD-05 menyebut sumber perolehan **Hibah Antar Tenant** di tenant tujuan. Perlu migrasi yang mengubah ENUM; di SQLite ENUM menjadi `varchar` + `check`, jadi perilaku berbeda dan harus diuji di MySQL (job `migrate · seed (MySQL)`). Bagian dari keputusan C30 |
| `assets.origin_asset_number` (DD-32, sudah ada, varchar 24, boleh null) | Tempat menautkan nomor aset asal pada aset hasil hibah (bila C30 memilih "nomor baru") |
| Komponen Item Anak Tipe B tidak punya kolom lokasi dan ikut induk (BR-66, BR-149) | Pemindahan induk tidak menulis apa pun ke komponen. **Tetapi** `asset_child_items` punya `tenant_id` sendiri: bila C30 memilih "update `tenant_id`", komponen dan seluruh tabel anak ikut berpindah tenant; bila "aset baru", komponen tidak ikut (BR-67) |
| `ChangeableStatuses` dan `MasterStatus::isOwnedByProcess()` | Dipakai ulang oleh dialog Ubah Status di kartu scan dan Detail; aksi Pindahkan/Pinjamkan harus nonaktif beralasan bila status aset milik proses (S-01) |
| Penghitung nomor aset (ADR-0007 D-06, per tenant + Kategori Induk) | Nomor tidak berubah saat pindah (BR-130). Nomor di tenant tujuan hibah (bila C30 = nomor baru) diterbitkan `AssetNumberIssuer` tenant tujuan |

## 4. HARUS diputuskan sebelum atau di awal Fase 5

1. **C30 / Isu D-04 — hibah antar tenant**: ADR-0001 (hibah = update `tenant_id` pada baris yang sama) lawan PRD-05 FR-10 / Terima Hibah (tenant tujuan menerbitkan NOMOR BARU sebagai aset baru, baris asal diarsipkan "Dihibahkan"). **Wajib diputuskan sebelum checkpoint 5.6** _(dikoreksi 9 Oktober 2026: sebelum checkpoint kerja 5.5, `docs/ROADMAP.md` §20C G-88)_, idealnya di sesi perencanaan agar checkpoint 5.5/5.6 tidak dirancang di atas asumsi yang salah. Menyentuh penomoran aset dan isolasi tenant: `arsitek-opus` menilai, pemilik memutuskan. Jangan mengarang aturan.
2. **C24** (penanda `mengunci_transaksi`/`wajib_diaudit` pada komponen Tipe B): harus dijawab sebelum Fase 5 menyentuh komponen, mis. bila pemindahan atau peminjaman perlu memeriksa status komponen.
3. **Apakah riwayat pemindahan menahan buang Ruangan dan Alasan Pemindahan?** Sepola G-46 (riwayat tidak menahan), tetapi ini keputusan pemilik. Penjaga G-64 memaksa pilihan itu begitu FK `asset_transfers.*` ke master lahir: kolomnya harus didaftarkan di `sources()` ATAU masuk daftar pengecualian bernama beralasan.
4. Sumber kebenaran yang memenangkan BR-130 ("stiker sekali seumur hidup") bila pemindahan memicu pertanyaan cetak ulang stiker: C29 sudah mencatat tafsir pemilik (cetak ulang tidak diblokir).

## 5. Utang yang jatuh tempo di Fase 5 (rinci di ROADMAP §6)

- **G-49**: `EloquentAssetUsageProvider::sources()` Peminjam (`borrowers`) dan Alasan Pemindahan (`master_transfer_reasons`) masih daftar kosong (nol eksplisit); jalurnya WAJIB didaftarkan dan diuji saat tabel pemakainya lahir. Pengingat: jalur `onScreen: false` tidak boleh dipakai master bertenant (G-65).
- Relasi `location()` pada `LocationCharacteristic`/`LocationCharacteristicHistory` perlu `withTrashed()` bila rute buang Ruangan dibuat (G-64).
- Teks `rooms.assets_placeholder` (`lang/id/ui.php`) masih "modul Aset dibangun di fase berikutnya"; perbarui saat daftar aset per ruangan dibangun.
- Tombol **Pindahkan Massal** di Daftar Aset (sengaja belum dirender, §20B), tab **Riwayat Pemindahan** (kosong berketerangan, kunci `asset_detail.*.movement_history`), dan aksi **Pindahkan/Pinjamkan** di kartu scan (G-50: tidak dirender sampai modulnya ada).
- **SCR-D02 penuh** (layar lapangan ruangan) belum dijadwalkan; scan ruangan masih membuka halaman placeholder `qr.rooms.show`. Putuskan di sesi perencanaan apakah masuk Fase 5 (aksi Pindahkan ke ruangan ini) atau Fase 7 (audit).
- Wewenang: matriks 57/180 sudah memuat kapabilitas terkait (mis. `asset.loan.record`, `movement.view`; periksa `PermissionSeeder` untuk kapabilitas pemindahan); jangan menambah permission tanpa persetujuan dan tanpa memperbarui `PermissionMatrixSeedTest`.

## 6. Hal yang dokumen TIDAK jawab — jangan diisi sendiri

- **Urutan checkpoint kerja Fase 5**: ROADMAP §10 hanya memuat enam sub-bagian isi (5.1-5.6, penomoran isi). Penomoran kerja (§20C) belum ada dan harus disusun bersama pemilik.
- **Cara menegakkan BR-137 (aset dalam PO aktif dilarang dipindahkan) dan BR-142 (pindah saat Periode Audit berjalan: konfirmasi + penanda)** sebelum modul PO (Fase 6) dan Audit (Fase 7) ada. Tidak ada tabel PO/Audit untuk diperiksa; opsi (penjaga yang menunggu tabelnya, atau pemeriksa berbasis kontrak seperti `AssetUsageProvider`) harus diputuskan, bukan ditebak.
- **Notifikasi telat pinjam (BR-133, BR-158)** bergantung kanal notifikasi yang baru dibangun di Fase 10 (10.8). Fase 5 hanya dapat menghitung dan menampilkan penanda; pengiriman ditunda (pola C20).
- **Bentuk "Terima Hibah"** (SCR di Grup F) dan Buku Perpindahan Antar Tenant (`inter_tenant_transfers`, BR-175/DD-50): isinya tergantung C30.

## 7. Alur kerja (tidak berubah)

Rencana dan persetujuan dulu, lalu issue GitHub, lalu branch, lalu review, lalu commit/push/merge oleh pemilik. Batasan lingkungan agent dan aturan sesi paralel ada di `CLAUDE.md` dan `docs/PARALLEL_SESSIONS.md`. Rantai pemeriksaan: `vendor/bin/pint` · `vendor/bin/phpstan analyse` · `php artisan test` · `php artisan migrate:fresh --seed` (bukan pada database `inventory_yakobus` di sesi agent) · `npm run build`.
