# Laporan Kontradiksi Dokumen — Context Validation Gate

**Proyek:** Sistem Inventaris Aset — Paroki St. Yakobus
**Tanggal validasi:** 28 Agustus 2026
**Fase yang divalidasi:** Phase 2 — Group A+B
**Hasil gate saat laporan ini ditulis:** BLOCKED
**Status saat ini (28 Agustus 2026, setelah tindak lanjut):** **C1–C13 seluruhnya ditutup** — lihat §Status Penyelesaian di bawah. Gate tidak lagi blocking.
**Pembaruan 8 Oktober 2026 (Phase Gate Fase 4):** register terus dipakai sejak Fase 3; sampai C30. Yang OPEN: C19, C21, C22, C23, C24, C25, **C30** (WAJIB diputuskan sebelum checkpoint 5.5 -- dikoreksi 9 Oktober 2026, sebelumnya "5.6"). C18 Closed sementara; C28 dan C29 tercatat dengan tafsir pemilik proyek (PRD/MRD belum diubah).
**Pembaruan 12 Oktober 2026 (checkpoint 5.5-dok, issue #170):** register sampai C36. **C30 Closed** (keputusan pemilik 12 Oktober 2026, opsi A, [ADR-0012](adr/0012-hibah-antar-tenant-dan-buku-dua-sisi.md)); C31, C32, C34 dicatat dan langsung Closed oleh keputusan yang sama. Yang OPEN pada tanggal itu: C19, C21, C22, C23, C24, C25, C33, dan C35 (C33 dan C35 ditutup 12 Oktober 2026, lihat pembaruan berikutnya).
**Pembaruan 13 Oktober 2026 (checkpoint 5.6 tahap A0, issue #178):** register sampai C37. C33 dan C35 sudah Closed sejak 12 Oktober 2026 dan utang sinkron dokumennya (PRD-02 ±70/±76, PRD-05, UF-07) DISELARASKAN pada tanggal ini; **C37 (rumus Tertahan Hibah) dicatat dan langsung Closed** (keputusan pemilik 12 Oktober 2026, ROADMAP G-171). Yang OPEN tetap: C19, C21, C22, C23, C24, C25.
**Pembaruan 12 Oktober 2026 (issue #174, dokumen saja):** **C33 dan C35 Closed** (keputusan pemilik 12 Oktober 2026, ROADMAP §20C G-168); C34 diperbarui (tenant tujuan juga boleh melihat status Buku, nomor perpindahan, dan tanggal langkah). Yang OPEN sekarang: C19, C21, C22, C23, C24, C25. Utang sinkron dokumen (PRD-02 ±76, UF-07 ±713, PRD-05 status Dibatalkan) tidak lagi berstatus konflik, tercatat di ROADMAP G-166 butir 2.
**Pembaruan 19 Oktober 2026 (checkpoint 5.9 Gate Fase 5, issue #190, dokumen saja):** **ARAH C19 diputuskan pemilik** (pilihan A, lihat §C19); **C19 TETAP OPEN formal** sampai catatan perubahan PRD-12/BR-159 dan perubahan `AssetMover` dikerjakan (sebelum Fase 7 dan sebelum migrasi data Fase 11). Status konflik lain tidak berubah: yang OPEN tetap C19, C21, C22, C23, C24, C25.
**Pembaruan 25 Oktober 2026 (checkpoint 6.2a, issue #204):** register sampai C43; **C42 dan C43 dicatat dan langsung Closed** oleh keputusan pemilik 25 Oktober 2026 (C42 jadwal tanpa Jenis Pekerjaan, C43 Master Jenis Pekerjaan tanpa ID layar SCR-L16; ROADMAP §20D, G-215). Yang OPEN tetap: C19, C21, C22, C23, C24, C25.

**Pembaruan 2 Desember 2026 (jalur D, issue #323):** register sampai C52; **C52 (ADR-0006 MySQL lawan server produksi Hostinger MariaDB) dicatat dan LANGSUNG DITUTUP oleh ADR-0015 (Accepted, ROADMAP G-355).**

**Pembaruan 30 November 2026 (checkpoint 6.13 Gate Fase 6, issue #321, dokumen saja):** register tetap sampai C51; tidak ada konflik yang ditutup. Yang OPEN dan **dibawa** melewati Gate Fase 6 (keputusan pemilik, ROADMAP G-354): C19, C21, C22, C23, C24, C25, C46, C47, C51. **C19 diberi tenggat: diselesaikan sebelum kode Fase 7 dimulai.** Gate Fase 6 sendiri belum ditandatangani (menunggu uji asap pemilik).

**Pembaruan 17 November 2026 (checkpoint 6.10a, issue #299):** register sampai C51; **C51 (Admin lawan Daftar Tindak Lanjut / usulan di Tugas Saya dan dashboard) dicatat OPEN** dengan keputusan sementara Q-E3 = A (ROADMAP G-340).

**Pembaruan 6 November 2026 (checkpoint 6.7-dok, issue #259, dokumen saja):** register sampai C50; **C48, C49, C50 dicatat dan langsung Closed** oleh keputusan pemilik 5-6 November 2026 ([ADR-0013](adr/0013-akses-vendor.md); C48 Kirim Hasil Sesi lawan BR-153/G-199, C49 pemicu Dalam Pengerjaan, C50 peran Mitra berubah lawan sesi berjalan). ADR-0013 (Accepted) menetralkan C46 **hanya untuk DD-38 dan BR-153** (idle-timeout MRD digantikan ADR yang Accepted); C46 tetap OPEN untuk soal prioritas dokumen lainnya (BR-150/G-197). Yang OPEN: C19, C21, C22, C23, C24, C25, C46, C47.

**Pembaruan 5 November 2026 (checkpoint H.1, issue #255):** register sampai C47; **C47 dicatat OPEN** (kode layar SCR-A10 bentrok antara Catatan Perubahan dan Konfirmasi Kata Sandi, lihat §C47; tidak diputuskan).

**Pembaruan 26 Oktober 2026 (checkpoint 6.3a, issue #220):** register sampai C46; **C46 dicatat OPEN** (urutan prioritas dokumen, lihat §C46; tidak diputuskan); **C45 dicatat dan langsung Closed** oleh keputusan pemilik 26 Oktober 2026 (K1 = A: catatan pemeliharaan menahan buang Jenis Pekerjaan; ROADMAP §20D, G-241). Yang OPEN: C19, C21, C22, C23, C24, C25, C46 (C23 kini juga menaungi kompromi K9: biaya dan pencatat catatan pemeliharaan hanya bagi `maintenance.view`, G-243) -- **kompromi itu DIBATALKAN 26 Oktober 2026 (checkpoint 6.3b, G-249, keputusan pemilik a = B): biaya dan pencatat catatan pemeliharaan kini terlihat semua pemegang `asset.view` (bunyi G-211); C23 tetap OPEN sebagai default G-211**.

**Pembaruan 26 Oktober 2026 (checkpoint 6.2d, issue #216):** register sampai C44; **C44 dicatat dan langsung Closed** oleh keputusan pemilik 26 Oktober 2026 (pilihan A; ROADMAP §20D, G-232). Yang OPEN tetap: C19, C21, C22, C23, C24, C25.

**Pembaruan 24 Oktober 2026 (checkpoint 6.0 Fase 6, issue #200, dokumen saja):** register sampai C41. **C38 sampai C41 dicatat dan langsung Closed** oleh keputusan pemilik 22-24 Oktober 2026 (C38 wewenang Batal PO, C39 token per sesi kerja, C40 fase Portal Vendor, C41 skema pembayaran PO; ROADMAP §20D). Yang OPEN pada saat itu: C19, C21, C22, C23, C24, C25.

Dokumen ini pada mulanya hanya melaporkan pertentangan antar dokumen, tanpa mengambil keputusan arsitektur atau mengubah dokumen lain. Sesuai `docs/INDEX.md`: bila dokumen bertentangan tanpa ADR penjelas, konflik dilaporkan lebih dulu — tidak dipilih salah satu secara diam-diam. Isi laporan asli di bawah ini **dipertahankan apa adanya** untuk provenance; §Status Penyelesaian mencatat apa yang terjadi setelahnya lewat keputusan eksplisit user, sesi demi sesi.

---

## Status Penyelesaian

| ID  | Tingkat  | Status                        | Ditutup lewat                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                              |
| --- | -------- | ----------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| C1  | BLOCKING | **Closed**                    | `docs/adr/0001-single-database-tenant-isolation.md`, `0002-one-role-per-tenant.md`, `0003-laravel-native-tenant-rbac.md`, `0004-fixture-provider-boundary.md` ditulis; berkas lama dipindah ke `0005-central-db-write-gateway.md` (Superseded)                                                                                                                                                                                                                                                                                                                                                             |
| C2  | BLOCKING | **Closed**                    | Konsekuensi C1 — nomor 0001 tidak lagi dipakai dua keputusan berlawanan; single-DB dikonfirmasi eksplisit oleh user                                                                                                                                                                                                                                                                                                                                                                                                                                                                                        |
| C3  | BLOCKING | **Closed**                    | `docs/architecture/overview.md` §Multi-Tenancy & §Data Ownership ditulis ulang mengikuti ADR-0001: AD-04/AD-06/AD-07/AD-08 ditandai Superseded/Moot dengan kolom "Keputusan berlaku"; "Central DB vs Tenant DB" diganti "Tabel Bersama vs Tabel Bertenant" (ada/tidaknya `tenant_id`, bukan lokasi database)                                                                                                                                                                                                                                                                                               |
| C4  | BLOCKING | **Closed**                    | Kardinalitas role eksplisit "satu" via ADR-0002. Item C (satu orang dua fungsi) ditutup 28 Agustus 2026: **dua akun terpisah per fungsi** — opsi membuka kembali revisi 1 (union-of-abilities) ditawarkan eksplisit dengan overview biaya/manfaat, ditolak lagi oleh user. Lihat ADR-0002 §Consequences & §Do not reopen                                                                                                                                                                                                                                                                                   |
| C5  | BLOCKING | **Closed**                    | AD-01 direvisi di `docs/architecture/overview.md`: Inertia jadi jalur utama, **Axios dijadikan opsional** (bukan dilarang — koreksi eksplisit user dari draf awal DESIGN_HISTORY §7), TypeScript/Tailwind v4/Pest/Vitest/Laravel Boost ditambahkan. **Bundler/Vite sengaja dibiarkan terbuka** (keputusan eksplisit user) — bukan gap, melainkan cakupan freeze yang disengaja: hanya React yang frozen sebagai framework, tooling build ditentukan saat scaffold di-init                                                                                                                                  |
| C6  | BLOCKING | **Closed**                    | `CLAUDE.md` & `docs/prd/README.md` diberi klausul "kecuali ADR Accepted eksplisit menggantikan" — urutan `docs/INDEX.md` jadi kanonik tanpa lagi bertentangan                                                                                                                                                                                                                                                                                                                                                                                                                                              |
| C7  | Major    | **Closed**                    | Komposisi dashboard Romo & Sekretariat diputuskan user, ditulis di `docs/design/DASHBOARD_BLOCK_MAPPING.md`                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                |
| C8  | Major    | **Closed — 7/7 role**         | Pemetaan blok-ke-role di `docs/design/DASHBOARD_BLOCK_MAPPING.md`, berstatus Ratified. Admin (sama seperti Inventaris) dan Sarpras (action-first, disaring wewenang) ditambahkan 28 Agustus 2026, menutup gap yang ditemukan saat C7/C8 pertama kali diproses                                                                                                                                                                                                                                                                                                                                              |
| C9  | Major    | **Closed — 6 September 2026** | `docs/decisions-resolved.md` ditulis dari ringkasan `DESIGN_HISTORY.md` §8 (disclaimer: dialog asli Q-01–Q-05 tidak dapat dipulihkan). **Sisa terakhirnya ditutup 6 September 2026**: berkas fondasi desain asli (`Fondasi Desain - Inventaris Aset.dc.html`, `_ds/modernist-…/styles.css`, `support.js`) diambil dari Claude Design dan disimpan di `docs/design/_source/`; nilai tokennya diekstrak ke `docs/design/FOUNDATION.md`. Prototipe Grup A+B dan berkas arsitektur `.dc.html` lain tetap tidak ada — tidak lagi memblokir, karena token dan aturan komponennya sudah lengkap di lembar fondasi |
| C10 | Minor    | **Closed**                    | SCR-A04 & SCR-A05 ditambahkan ke in-scope Phase 2 di `docs/INDEX.md`                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                       |
| C11 | Minor    | **Closed**                    | `CLAUDE.md` §Status Proyek & §Konvensi Coding dipisah eksplisit: arsitektur inti frozen (ADR), gaya kode masih fleksibel                                                                                                                                                                                                                                                                                                                                                                                                                                                                                   |
| C12 | Minor    | **Closed**                    | Typo pointer file `docs/claude.md` → `CLAUDE.md` diperbaiki di `docs/prd/README.md`; catatan versi UIB v1.0 vs v1_1 ditambahkan di `docs/INDEX.md`                                                                                                                                                                                                                                                                                                                                                                                                                                                         |
| C13 | Minor    | **Closed**                    | Catatan reminder ditambahkan di `CLAUDE.md`: abaikan lampiran Claude Project v9.1, baseline adalah repo v9.5                                                                                                                                                                                                                                                                                                                                                                                                                                                                                               |
| C14 | Minor    | **Closed — 24 September 2026** | Keputusan K-3 pemilik proyek (`docs/ROADMAP.md` §20A): tabel `master_work_types` dan seed dibuat di checkpoint 3.4 tanpa layar; layar kelola menyusul di fase Pemeliharaan (Grup G) |
| C15 | Minor    | **Closed — 24 September 2026** | Keputusan 3.2-A1, 3.2-B1, 3.2-C1 pemilik proyek (`docs/ROADMAP.md` §20A); skema diperbarui di `database-schema.md` §3 |
| C16 | Minor    | **Closed — 24 September 2026** | Keputusan 3.3-A1 pemilik proyek: kode Kategori Induk wajib kelipatan 10; kalimat slot 011-019 di PRD-01 dicoret |
| C17 | Minor    | **Closed — 29 September 2026** | Keputusan pemilik proyek (checkpoint 4.4a, G-20): badge status tetap tiga kelompok (aktif, terkunci, keluar); kelompok keempat "Aktif — perlu perhatian" di FOUNDATION §4 tidak dibangun. Jalur sah kelompok keempat: penanda perilaku baru + perubahan PRD-02 |
| C18 | Major    | **Closed sementara — 30 September 2026** | Keputusan pemilik proyek (checkpoint 4.4b, G-23): nilai uang baca-saja di Edit Aset sampai Fase 9 (Penyusutan); Fase 9 wajib membuka kembali. Dua butir terbuka dicatat di entri C18 |
| C19 | Major    | **OPEN** (arah diputuskan 19 Okt 2026) | BR-159 ("via edit manual") lawan BR-19 untuk pelengkapan lokasi "Tidak Diketahui"; Ruangan tetap terkunci di 4.4b; **arah pilihan A diputuskan pemilik 19 Oktober 2026 (lewat Pemindahan resmi)**, tetap OPEN formal sampai catatan perubahan PRD-12/BR-159 dan perubahan `AssetMover` dikerjakan, sebelum Fase 7 dan migrasi data |
| C20 | Minor    | **Closed — 3 Oktober 2026** | Keputusan pemilik proyek (checkpoint 4.5a): pengaturan CC email SCR-C12 / PRD-06 FR-07 tidak ada di Figma maupun skema; ditunda ke Fase 10 bersama email pengingat jatuh tempo Item Anak Tipe A |
| C21 | Minor    | **OPEN** | Bentuk berbingkai-ber-ikon DueMarker "Lewat" mirip chip Kanal 2 "terlambat" (FOUNDATION K-06); bentuk disetujui pemilik di Figma dan tidak diubah, pembeda dicatat di FOUNDATION §4 |
| C22 | Minor    | **OPEN** | BR-64/65/66 PRD-06 ada di bawah Tipe B, tetapi kode memakainya juga untuk Tipe A (asset_id/type tak berubah, riwayat penuntasan hanya-tambah); perlu penegasan pemilik/PRD |
| C23 | Minor    | **OPEN** | Siapa yang boleh melihat nama pelaku dan biaya penuntasan Item Anak (dan, sejak 4.5b, nama pelaku riwayat status komponen): PRD-10 memberi `asset.view` ke semua peran, dokumen diam soal pembatasan |
| C24 | Minor    | **OPEN** | Penanda `mengunci_transaksi`/`wajib_diaudit` pada status di tingkat komponen Tipe B: PRD-02 menyatakan berlaku, dokumen tidak menjawab transaksi apa yang dikunci komponen; kode hanya mengunci komponen berstatus milik proses |
| C25 | Minor    | **OPEN** | BR-68 (komponen rusak permanen -> status "Dihapus") lawan keputusan pemilik G-38 ("Dihapus" hanya lewat SCR-J06 yang belum dijadwalkan); celah sampai J06 ada |
| C26 | Minor    | **Closed — 5 Oktober 2026** | `docs/INDEX.md` §Current Development Phase diperbarui lewat issue #140: Phase 4 berjalan; gerbang "Semua Group C ... belum boleh" diganti aturan urutan kerja mengikuti ROADMAP §20-§20B |
| C27 | Minor    | **Closed — 8 Oktober 2026** | Blueprint SCR-D02/ST-P4 "tenant lain -> SCR-A06 (403)" lawan kode 404 sejak 3.3b. Jalur pemindai: pesan netral (G-53). Akses langsung `qr.rooms.show` tenant lain: **404**, keputusan pemilik 8 Oktober 2026 (G-68); Blueprint SCR-D02 dan ST-P4 disamakan |
| C28 | Minor    | **Tercatat — tafsir pemilik (G-14)** | PRD-03 FR-06 dan UI Blueprint SCR-C10 menulis stiker ±2×2 cm; kode memakai 3/4/5 cm (bawaan 4×4) atas keputusan pemilik 26 September 2026 (G-14). PRD/MRD dan Blueprint belum diubah. Ukuran cetak nyata di kertas belum tercatat sebagai uji lapangan (dicatat di Gate Fase 4) |
| C29 | Minor    | **Tercatat — tafsir pemilik (G-15)** | PRD-05 BR-130 "Stiker QR sekali seumur hidup, tidak dicetak ulang" lawan G-15: cetak ulang tidak diblokir dan setiap cetak dicatat di `asset_sticker_prints`. Tafsir pemilik: BR-130 hanya penegas, bukan larangan teknis. PRD/MRD belum diubah |
| C30 | Major    | **Closed — keputusan pemilik 12 Oktober 2026** | ADR-0001 ("hibah antar tenant = update `tenant_id` pada baris yang sama") lawan PRD-05 FR-10 / Terima Hibah (tenant tujuan menerbitkan NOMOR BARU sebagai aset baru; baris asal diarsipkan "Dihibahkan"). Diputuskan **opsi A**: hibah = aset baru di tenant tujuan, asal tetap arsip; dicatat di [ADR-0012](adr/0012-hibah-antar-tenant-dan-buku-dua-sisi.md) yang menegaskan ADR-0001 dan menggantikan satu butir Konsekuensinya. Selisih Isu D-04 (ruangan teks lawan FK) ikut ditutup: ruangan tetap teks cuplikan saat kejadian ditambah kolom id per sisi; anjuran FK ditolak |
| C31 | Minor    | **Closed — 12 Oktober 2026** | Jenis catatan Buku: DD-50 MRD dan `database-schema.md` §5.6 (`pengembalian`) mendaftar tiga jenis (hibah, pinjam, pengembalian), PRD-05 §Pemindahan Antar Tenant dan SCR-F11 hanya dua dengan "Dikembalikan" sebagai langkah. Keputusan pemilik: pengembalian adalah langkah pada catatan Pinjam yang sama, bukan jenis tersendiri (ADR-0012 butir 8) |
| C32 | Minor    | **Closed — 12 Oktober 2026** | `database-schema.md` §5.6 memberi Buku kelas "Bersama" yang hanya ditulis Admin, sedangkan `overview.md` baris 87 menyebutnya tabel transaksi dan baris 93 membatasi penulis tabel bersama pada Admin. Ditutup ADR-0012 butir 6: Buku tabel transaksi dua sisi, pembatasan "hanya Admin" tidak berlaku |
| C33 | Major    | **Closed — keputusan pemilik 12 Oktober 2026** | Saat status "Dihibahkan" dipasang pada aset asal: PRD-02 §Kondisi (baris ±76: "Setelah Selesai, aset asal berstatus Dihibahkan") dan UI Blueprint UF-07 (±baris 713: dipasang bersamaan Terbit di Tujuan -> Selesai) lawan keputusan pemilik 12 Oktober 2026 (dipasang saat BA final diunggah, G-93). Diputuskan: status tetap dipasang saat BA final diunggah, kondisi "Dalam Proses Hibah Antar Tenant" berlaku sampai Selesai (G-168 butir 3). PRD-02 ±76 hanya disesuaikan pada waktu status Dihibahkan; PRD-02, PRD-05, dan Blueprint BELUM diubah (utang sinkron di ROADMAP G-166 butir 2) |
| C34 | Minor    | **Closed — 12 Oktober 2026** | Keterlihatan tenant tujuan: BR-145/PRD-05 ("tenant tujuan tidak dapat melihat aset" pada Pinjam) lawan SCR-F11 (tenant tujuan melihat baris masuk dengan nomor aset kedua sisi). Keputusan pemilik: tujuan melihat baris Pinjam sebatas cuplikan (nomor aset, uraian, kode tenant lawan) tanpa tautan ke aset; BR-145 tetap (ADR-0012 butir 5). **Diperbarui 12 Oktober 2026:** tujuan juga boleh melihat status Buku, nomor perpindahan, dan tanggal langkah pada baris Pinjam (G-168 butir 2); daftar putih tetap tanpa `from_room_text`, `note`, `from_asset_id`, `asset_loan_id`, nama pelaku |
| C35 | Minor    | **Closed — keputusan pemilik 12 Oktober 2026** | Status akhir catatan hibah yang dibatalkan: "Dibatalkan" tidak ada di daftar status Hibah PRD-05 (Diajukan, Ditutup di Asal, Terbit di Tujuan, Selesai). Pertanyaan lanjutan P7 atas keputusan batal hibah (G-92). Diputuskan: status akhir "Dibatalkan" (string, tanpa migrasi), tetap terlihat di kedua tenant, kondisi Dalam Proses dilepas otomatis, alasan dan pelaku wajib dicatat (G-168 butir 4) |
| C36 | Minor    | **Closed** (keputusan pemilik 12 Oktober 2026, "setuju default": backfill memilih menurut `internal_tenant_id`) | Tempat dan penulisan Peminjam "Internal — Tenant [Kode]": MRD BR-155 dan DD-40 menaruhnya di kolom Instansi; keputusan 3.4-C (ROADMAP) dan `TenantMasterSeeder` (baris 74) menaruhnya di nama. Penulisan "—" lawan "--" campur; Admin boleh mengganti nama Peminjam. Default arsitek: backfill memakai `borrowers.internal_tenant_id`, bukan nama (G-162) |
| C37 | Minor    | **Closed — keputusan pemilik 12 Oktober 2026** | Rumus "Tertahan" untuk Hibah: ADR-0012 butir 7 dan G-90 menyerahkannya ke 5.6a/5.6b; PRD-05 menyebutnya "status pemulihan bila salah satu langkah gagal" tanpa kapan; PRD-02 dan Blueprint (F13) menyebut "catatan yang sudah dibuka tetapi belum difinalkan". Diputuskan: Ditutup di Asal + draf penerima terbuka (`to_draft_id` terisi) + belum Selesai |
| C38 | Minor    | **Closed — keputusan pemilik 24 Oktober 2026** | Wewenang Batal PO: UI Blueprint SCR-G15 dan AC-08 memberi Admin, Inventaris, dan Sarpras (wewenang sama dengan Buat PO, "kapabilitas tindakan baru di seed"), sedangkan PRD-10 tidak punya baris aksi pembatalan PO dan seed tidak punya kapabilitasnya. Diputuskan: tiga role itu, kapabilitas baru `po.cancel` (ROADMAP §20D G-200). Matriks seed 57 permission / 180 `role_permissions` menjadi 58 / 183 dan PRD-10 diubah di checkpoint PO backend 6.5a, bukan di 6.0 |
| C39 | Minor    | **Closed — keputusan pemilik 24 Oktober 2026** | Cakupan token vendor: PRD-10 (±baris 55) "akses via token per PO" lawan PRD-07 FR-14/BR-39–42, AD-12, DD-11, dan NFR-05 "token per sesi kerja" (satu PO dapat punya beberapa sesi kerja berurutan, BR-47). Diputuskan: token per **sesi kerja**; kata-kata PRD-10 diperbaiki |
| C40 | Minor    | **Closed — keputusan pemilik 24 Oktober 2026** | Fase Portal Vendor: UI Blueprint §0.3 "dijawab sebelum Fase 7 membangun Portal Vendor" lawan ROADMAP §11 yang menaruh Portal Vendor (Sesi Kerja, Eksekusi, Usulan Status) di Fase 6. Diputuskan: Fase 6; teks Blueprint dikoreksi; sumber teks Portal Vendor = opsi A, tetap `lang/id/` lewat prop portal sendiri (G-201) |
| C41 | Minor    | **Closed — keputusan pemilik 24 Oktober 2026** | Skema pembayaran PO lawan layar: skema `database-schema.md` §5.2 (`purchase_orders.payment_status`, `invoice_path`) tidak menampung "nominal, tanggal, riwayat pembayaran" yang diminta UI Blueprint SCR-G13. Diputuskan oleh G-196: tabel pembayaran hanya-tambah, `payment_status` dihitung; revisi skema boleh di checkpoint testing 6.12 (temuan untuk fase testing) |

**Seluruh C1–C17 Closed; C18 Closed sementara; C19 OPEN; C20 Closed; C21, C22, C23 OPEN (3 Oktober 2026, checkpoint 4.5a); C24, C25 OPEN (3 Oktober 2026, checkpoint 4.5b); C26 Closed (5 Oktober 2026, issue #140); C27 Closed (ditemukan 7 Oktober 2026, checkpoint 4.6; ditutup 8 Oktober 2026, checkpoint 4.7a); C28, C29 tercatat dengan tafsir pemilik; C30 dicatat 8 Oktober 2026 (checkpoint 4.8 Phase Gate Fase 4) dan Closed 12 Oktober 2026 (keputusan pemilik, ADR-0012); C31, C32, C34 dicatat dan Closed 12 Oktober 2026; C33 dan C35 dicatat 12 Oktober 2026 dan Closed 12 Oktober 2026 (keputusan pemilik, G-168); C36 Closed (12 Oktober 2026, keputusan pemilik "setuju default"); C37 dicatat dan Closed 13 Oktober 2026 (keputusan pemilik 12 Oktober 2026, rumus Tertahan Hibah); C38, C39, C40, C41 dicatat dan Closed 24 Oktober 2026 (keputusan pemilik 22-24 Oktober 2026, checkpoint 6.0); C42, C43 dicatat dan Closed 25 Oktober 2026 (keputusan pemilik, checkpoint 6.2a); C44 dicatat dan Closed 26 Oktober 2026 (checkpoint 6.2d); C45 dicatat dan Closed 26 Oktober 2026 (keputusan pemilik, checkpoint 6.3a); C46 dicatat OPEN 26 Oktober 2026 (checkpoint 6.3a, urutan prioritas dokumen); C47 dicatat OPEN 5 November 2026 (checkpoint H.1, kode layar SCR-A10); C48, C49, C50 dicatat dan Closed 6 November 2026 (keputusan pemilik 5-6 November 2026, checkpoint 6.7-dok, ADR-0013).** C3, C4, C5, C8 ditutup 28 Agustus 2026; C9 ditutup 6 September 2026.

> **Catatan 10 September 2026.** Paragraf ini sebelumnya masih menulis "sisa pekerjaan hanya C9", bertentangan dengan baris C9 di tabel di atas yang sudah berstatus Closed sejak 6 September. Teks lama berasal dari keadaan 28 Agustus dan tidak ikut diperbarui; diperbaiki di sini.
>
> Sisa C9 yang berupa **prototipe `Grup A+B - Shell, Login, Dashboard.dc.html`** dipastikan sebagai **gap permanen** pada awal checkpoint 2.5, atas keputusan eksplisit user. Berkas itu tidak ada di repo, tidak ditemukan di Claude Design, dan tidak dapat dipulihkan. Layar SCR-A01 karena itu dibangun dari `docs/design/FOUNDATION.md` — token warna, tipografi, densitas baris, target sentuh, dan aturan state semuanya terdokumentasi di sana — ditambah tata letak auth bawaan starter kit yang sudah memenuhinya. Bila berkas prototipe suatu saat ditemukan, perlakukan sebagai bahan tinjauan, bukan sebagai perintah membongkar layar yang sudah berjalan.

### Keputusan tambahan pasca-gate (di luar C1–C13)

Ditemukan lewat Environment Validation Gate (28 Agustus 2026), bukan bagian dari 13 konflik dokumen asli, tapi menyentuh area yang sama (Tech Stack/AD-02):

| Keputusan               | Ringkasan                                                                                                                                                                                                                                                                                                                                                              | Ditutup lewat                                       |
| ----------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------- |
| AD-02 (database engine) | PostgreSQL tidak terpasang di environment development, `pdo_pgsql` tidak tersedia. Alasan asli PostgreSQL di MRD ("dipilih saat desain teknis") tidak konkret, dan satu-satunya justifikasi teknis nyata (`postgres_fdw`, AD-07/AD-08) sudah Superseded/Moot sejak ADR-0001. User memutuskan ganti ke **MySQL** (sudah tersedia di environment, tidak perlu instalasi) | `docs/adr/0006-mysql-database-engine.md` — Accepted |

---

## Dokumen yang Dibaca

| Dokumen                                                       | Status                                           |
| ------------------------------------------------------------- | ------------------------------------------------ |
| `CLAUDE.md`                                                   | Ada                                              |
| `docs/INDEX.md`                                               | Ada                                              |
| `docs/adr/0001-central-db-write-gateway.md`                   | Ada — satu-satunya file di `docs/adr/`           |
| `docs/adr/0001-single-database-tenant-isolation.md`           | **TIDAK ADA**                                    |
| `docs/adr/0002-multiple-roles-per-tenant.md`                  | **TIDAK ADA**                                    |
| `docs/adr/0003-laravel-native-tenant-rbac.md`                 | **TIDAK ADA**                                    |
| `docs/adr/0004-fixture-provider-boundary.md`                  | **TIDAK ADA**                                    |
| `docs/architecture/overview.md`                               | Ada                                              |
| `docs/design/DESIGN_HISTORY.md`                               | Ada                                              |
| `docs/prd/README.md`, `00`, `10`, `11`                        | Ada                                              |
| `docs/requirement/UI_Blueprint_Inventaris_v9_5_UIB_v1_1.docx` | Ada                                              |
| `docs/requirement/extracted_requirement.txt` (MRD v9.5)       | Ada                                              |
| `docs/handoff/`                                               | Ada, **kosong**                                  |
| `docs/decisions-resolved.md`                                  | **TIDAK ADA** (dirujuk `DESIGN_HISTORY` §8, §10) |

---

## Ringkasan Kontradiksi

| ID  | Tingkat      | Ringkasan                                                                                                | Dampak ke Phase 2                                            |
| --- | ------------ | -------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------ |
| C1  | **BLOCKING** | Empat ADR yang dinyatakan sebagai sumber rujukan tertinggi tidak ada filenya                             | Seluruh rantai precedence putus di peringkat 1               |
| C2  | **BLOCKING** | Nomor ADR 0001 dipakai dua keputusan berlawanan (multi-DB vs single-DB)                                  | Skema migrasi tidak dapat ditentukan                         |
| C3  | **BLOCKING** | Architecture Overview masih mengajarkan arsitektur yang sudah ditolak                                    | Referensi teknis tidak dapat dipercaya                       |
| C4  | **BLOCKING** | Kardinalitas user–tenant–role punya dua jawaban berlawanan                                               | `user_tenant_roles` dan `AbilityResolver` tidak dapat dibuat |
| C5  | **BLOCKING** | Tech stack bertentangan (Axios vs Inertia; TypeScript/Vite/Pest tidak tercatat di Architecture Overview) | Scaffold repo tidak dapat ditentukan                         |
| C6  | **BLOCKING** | Urutan source-of-truth itu sendiri berbeda di tiga file                                                  | C2–C5 tidak dapat diselesaikan secara mekanis                |
| C7  | Major        | SCR-B01 masuk scope, tapi komposisi untuk Romo & Sekretariat belum ada                                   | Screen in-scope tidak dapat diselesaikan penuh               |
| C8  | Major        | Pemetaan blok dashboard ke role diakui sendiri sebagai hasil inferensi, bukan requirement                | Risiko membangun aturan bisnis yang tidak bersumber          |
| C9  | Major        | Seluruh artefak yang dirujuk `DESIGN_HISTORY` §10 tidak ada di repo                                      | Prototipe & token desain beku tidak tersedia                 |
| C10 | Minor        | SCR-A04 & SCR-A05 tidak masuk daftar in-scope, padahal shell punya "Menu profil"                         | Menu mengarah ke halaman kosong                              |
| C11 | Minor        | Konvensi kerja: "masih fleksibel" vs "frozen"                                                            | Ambigu saat mulai coding                                     |
| C12 | Minor        | Label versi UI Blueprint tidak konsisten; pointer file salah nama                                        | Kebingungan rujukan                                          |
| C13 | Minor        | Dokumen di Claude Project masih v9.1, baseline repo v9.5                                                 | Risiko membaca requirement usang                             |
| C14 | Minor        | Master Jenis Pekerjaan Pemeliharaan disebut requirement dan skema, tetapi UI Blueprint tidak punya layar kelolanya | Tabel harus ada di Fase 3, layarnya tidak |
| C15 | Minor        | Layar master Kata Kunci dan Referensi Kelompok Pajak tanpa tabel di skema; status tanpa kunci tetap padahal namanya boleh diubah | Tabel dan kolom harus diputuskan sebelum 3.2 |
| C16 | Minor        | PRD-01: kode Kategori Induk "kelipatan 10" (BR-162) bertentangan dengan "slot 011-019 dicadangkan" | Validasi kode kategori harus memilih salah satu |
| C17 | Minor        | FOUNDATION §4 menuntut kelompok badge keempat "Aktif — perlu perhatian" (Rusak Ringan/Berat), padahal kelompok wajib diturunkan dari tiga penanda perilaku dan Baik/Rusak Ringan/Rusak Berat berpenanda identik (PRD-02) | Jumlah kelompok `StatusBadge` |
| C18 | Major        | SCR-C11 menuntut nilai uang dapat diubah dengan hitung ulang nilai buku seketika, padahal hitung ulang baru ada di Fase 9 dan BR-19/BR-171/BR-172 melarang nilai buku berubah di luar proses resmi | Nilai uang di Edit Aset 4.4b |
| C19 | Major        | BR-159 MRD v9.5 (lokasi "Tidak Diketahui" dilengkapi via edit manual) lawan BR-19 (lokasi hanya lewat proses resmi; PRD-12 menulis ulang tanpa "via edit") | Siapa yang melengkapi lokasi sebelum migrasi data |

---

## C1 — ADR Rujukan Utama Tidak Ada

**Tingkat:** BLOCKING

| Dokumen                                    | Pernyataan                                                                                                                                                                                             |
| ------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `docs/INDEX.md` § Architecture             | "Read: `docs/adr/0001-single-database-tenant-isolation.md`, `docs/adr/0002-multiple-roles-per-tenant.md`, `docs/adr/0003-laravel-native-tenant-rbac.md`, `docs/adr/0004-fixture-provider-boundary.md`" |
| `docs/INDEX.md` § Source of Truth Priority | "1. Accepted ADR" — peringkat tertinggi                                                                                                                                                                |
| Isi folder `docs/adr/`                     | Hanya `0001-central-db-write-gateway.md`                                                                                                                                                               |

**Akibat:** dokumen berperingkat tertinggi dalam precedence tidak dapat dibaca. Seluruh keputusan yang seharusnya diadili oleh keempat ADR itu menggantung.

---

## C2 — Nomor ADR 0001 Dipakai Dua Keputusan Berlawanan

**Tingkat:** BLOCKING

| Sumber                                                                | Posisi arsitektur                | Kutipan                                                                                                                                                                                           |
| --------------------------------------------------------------------- | -------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `docs/adr/0001-central-db-write-gateway.md`, Status _Accepted (v9.5)_ | **Database terpisah per tenant** | "arsitektur **hybrid**: database terpisah per tenant (AD-04, isolasi kuat Paroki/Stasi/Kapel) plus satu **Central DB**"; "Mount `postgres_fdw` **tetap dipakai** untuk JOIN laporan"              |
| `DESIGN_HISTORY.md` §6                                                | **Satu database**                | "**ADR-001 — Single Database Tenant Isolation. Supersedes MRD AD-04 through AD-08.** One database; tenant-owned tables carry `tenant_id`; isolation is a query scope, not a connection boundary." |
| `DESIGN_HISTORY.md` §7                                                | Multi-DB ditolak                 | "**Database per tenant** (MRD AD-04) — _Rejected_. Project decision ADR-001."                                                                                                                     |
| `DESIGN_HISTORY.md` §11                                               | Tidak boleh dibuka lagi          | "**Do not reopen** ADR-001 (single database)"                                                                                                                                                     |

**Akibat tambahan:** bila single-DB yang berlaku, sebagian besar isi ADR-0001-central-db-write-gateway menjadi tidak relevan — mount `postgres_fdw`, gerbang tulis lintas-DB, dan Jejak Penulisan Central (DD-52) semuanya lahir dari asumsi database terpisah. BR-179/180/181 tetap perlu, tapi mekanismenya berubah total.

**Yang harus diputuskan:** single database atau database per tenant. Tidak ada jalan tengah — skema migrasi, tenancy layer, dan seluruh test isolasi bergantung padanya.

---

## C3 — Architecture Overview Masih Mengajarkan Arsitektur yang Ditolak

**Tingkat:** BLOCKING

| Sumber                                          | Pernyataan                                                                                                                                                                                            |
| ----------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `docs/architecture/overview.md` § Multi-Tenancy | "AD-04 Multi-tenant dengan **database terpisah per tenant**"                                                                                                                                          |
| `docs/architecture/overview.md` § Multi-Tenancy | "AD-08 `postgres_fdw` untuk mount read-only (JOIN laporan) + gerbang tulis tunggal ke Central"                                                                                                        |
| `DESIGN_HISTORY.md` §6                          | AD-04 sampai AD-08 dinyatakan **superseded**                                                                                                                                                          |
| `DESIGN_HISTORY.md` §8, Q-06                    | "Who updates the MRD, and at what version, so AD-04…AD-08, BR-179/180/181, BR-175/DD-50, and FR-13 stop reading as current architecture. **ADR-001 records the deviation but cannot amend the MRD.**" |

**Akibat:** Q-06 diakui terbuka oleh dokumen desain sendiri. Architecture Overview (precedence peringkat 4) dan MRD v9.5 keduanya masih membaca sebagai arsitektur berjalan.

---

## C4 — Kardinalitas User–Tenant–Role

**Tingkat:** BLOCKING

| Sumber                                   | Kardinalitas            | Kutipan                                                                                                                                                                                                         |
| ---------------------------------------- | ----------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| MRD v9.5 FR-21 tahap 2                   | Ambigu                  | "Satu baris per pasangan pengguna–tenant–role. Pengguna yang perlu bekerja di tiga tenant menerima tiga baris terpisah" — kalimat ini tidak melarang lebih dari satu baris untuk pasangan user+tenant yang sama |
| `docs/prd/10-multi-tenant-user-akses.md` | Ambigu (sama)           | "1 baris per pasangan pengguna–tenant–role"                                                                                                                                                                     |
| `docs/INDEX.md` (nama file ADR)          | **Banyak** role         | `0002-**multiple**-roles-per-tenant.md`                                                                                                                                                                         |
| `DESIGN_HISTORY.md` §6                   | **Satu** role           | "**ADR-002 — One Role Per User Per Tenant (revision 2)**. `UNIQUE(user_id, tenant_id)`. Abilities resolve from that one role."                                                                                  |
| `DESIGN_HISTORY.md` §6 (histori)         | Pernah dibalik          | "revision 1 permitted multiple roles with a union of abilities, and the user's freeze prompt had explicitly frozen it that way. The user then answered Q-01 with 'satu', reversing it."                         |
| `DESIGN_HISTORY.md` §11                  | Tidak boleh dibuka lagi | "Do not reopen … ADR-002 rev 2 … a third position would cost more than it buys"                                                                                                                                 |

**Yang tidak bertentangan** (aman dipakai): hak akses hanya lahir dari baris eksplisit `user_tenant_roles` (BR-167); tidak ada pewarisan dari hierarki tenant; cabut satu role hanya memutus akses ke tenant tersebut; hapus pengguna tidak tersedia.

**Argumen yang tercatat untuk "satu role"** (`DESIGN_HISTORY` §6): MRD Section 8 menulis "Cabut satu role → akses pengguna ke tenant tersebut hilang" — kalimat itu hanya benar secara harfiah bila satu tenant = satu role.

**Biaya yang harus diverifikasi** (`DESIGN_HISTORY` §8 item C): orang yang mencatat aset sekaligus mengaudit tidak bisa satu akun dengan dua role. Perlu role gabungan atau dua akun.

---

## C5 — Tech Stack

**Tingkat:** BLOCKING

| Komponen                 | Architecture Overview AD-01 (= MRD v9.5) | `DESIGN_HISTORY` §1 & §7                                                                   |
| ------------------------ | ---------------------------------------- | ------------------------------------------------------------------------------------------ |
| Backend                  | Laravel 13                               | Laravel 13                                                                                 |
| Database                 | PostgreSQL (AD-02)                       | PostgreSQL                                                                                 |
| Primary key              | UUID (AD-03)                             | — tidak disebut                                                                            |
| Frontend                 | React + Shadcn                           | React + shadcn/ui                                                                          |
| **HTTP client**          | **Axios**                                | **Axios DITOLAK** — "Inertia deferred props cover per-block loading; nothing left to call" |
| **Server–client bridge** | tidak disebut                            | **Inertia**                                                                                |
| Bahasa frontend          | tidak disebut                            | **TypeScript**                                                                             |
| CSS                      | tidak disebut                            | **Tailwind v4**                                                                            |
| Bundler                  | tidak disebut                            | **Vite**                                                                                   |
| Test backend             | tidak disebut                            | **Pest**                                                                                   |
| Test frontend            | tidak disebut                            | **Vitest**                                                                                 |
| Tooling                  | tidak disebut                            | **Laravel Boost**                                                                          |

**Kutipan sumber:** `docs/requirement/extracted_requirement.txt` baris 2422 — "AD-01 · Backend Laravel 13, Frontend React + Shadcn, HTTP client Axios".

**Paket yang ditolak** (`DESIGN_HISTORY` §7, tanpa ADR pendukung di repo): `stancl/tenancy`, `spatie/laravel-permission`, Breeze/Jetstream/Fortify (FR-21 melarang registrasi publik), Redux/Zustand/react-query, library chart, Bootstrap/MUI/Ant/Chakra, SPA + REST API terpisah.

**Akibat:** stack yang benar-benar disetujui tidak dapat ditentukan. Architecture Overview berperingkat 4, Design History berperingkat 6 — secara precedence Axios menang, tapi Design History menyatakannya ditolak dan tidak ada ADR yang mengadili.

---

## C6 — Urutan Source-of-Truth Bertentangan

**Tingkat:** BLOCKING

| Sumber                 | Urutan yang dinyatakan                                                                                                                                             |
| ---------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `docs/INDEX.md`        | 1 Accepted ADR · 2 Current PRD · 3 UI/UX Blueprint · 4 Architecture Overview · 5 Design Foundation · 6 Design History · **7 Archived MRD / extracted requirement** |
| `CLAUDE.md`            | "Bila ada perbedaan baca antara dokumen turunan dan dokumen sumber, **dokumen sumber v9.5 yang berlaku**" — MRD di posisi **tertinggi**                            |
| `docs/prd/README.md`   | "Sumber: **Master Requirement Document v9.5** … bila ada perbedaan baca, **dokumen sumber yang berlaku**"                                                          |
| `DESIGN_HISTORY.md` §2 | 1 **Keputusan eksplisit di prompt user** · 2 MRD v9.5 · 3 UI Blueprint v1.1 · 4 Fondasi Desain · 5 Prototipe Group A+B                                             |

**Akibat:** MRD v9.5 berada di peringkat **7** menurut satu file, dan peringkat **tertinggi** menurut dua file lain. Karena C2–C5 semuanya adalah pertentangan antara MRD/Architecture Overview di satu sisi dan Design History di sisi lain, urutan precedence yang dipakai menentukan jawabannya — dan urutan itu sendiri tidak disepakati.

**Yang disepakati semua sumber:** MRD Section 7.3 (skema database v2.0) **bukan** rujukan; Section 7.1–7.2 yang berlaku.

---

## C7 — SCR-B01 In-Scope, Dua Role Tanpa Komposisi

**Tingkat:** Major

| Sumber                     | Pernyataan                                                                                                                                                      |
| -------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `docs/INDEX.md` § In Scope | "SCR-B01 Dashboard Tenant Aktif"                                                                                                                                |
| UI Blueprint §7            | SCR-B01 bernilai **✓ untuk ketujuh role**                                                                                                                       |
| `DESIGN_HISTORY` §5        | Komposisi terdefinisi hanya untuk **Inventaris, Bendahara, Auditor**                                                                                            |
| `DESIGN_HISTORY` §8 item B | "**Romo and Sekretariat dashboard compositions — deferred**, but both roles can log in and reach SCR-B01. Needs at least a minimal composition before release." |

**Akibat:** screen yang masuk scope tidak dapat diselesaikan untuk 2 dari 7 role.

---

## C8 — Pemetaan Blok Dashboard ke Role Tidak Bersumber

**Tingkat:** Major

| Sumber                     | Pernyataan                                                                                                                                                                     |
| -------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| UI Blueprint §7            | SCR-B01 = ✓ untuk seluruh role                                                                                                                                                 |
| UI Blueprint §5, SCR-B01   | "Blok yang tidak berwenang bagi role tidak dirender" — tanpa menyebut blok mana untuk role mana                                                                                |
| PRD 11, FR-18              | 12 butir isi dashboard, **tanpa atribusi role**                                                                                                                                |
| `DESIGN_HISTORY` §8 item A | "Dashboard block visibility per role is _inferred_. … The compositions were derived from the Section 8 authority matrix and the ✓/L/— rule. **Not written anywhere as such.**" |
| `DESIGN_HISTORY` §11       | "When a source document doesn't answer something, say so. … **Flag rather than fill.**"                                                                                        |

**Preseden yang relevan:** dua aturan pernah "ditemukan sendiri" lalu ditarik — urutan kategori tugas tetap (`DESIGN_HISTORY` §7) dan pemetaan ini sendiri. Membangun SCR-B01 tanpa menutup C8 mengulang pola yang sama.

---

## C9 — Artefak Rujukan Tidak Ada di Repo

**Tingkat:** Major

`DESIGN_HISTORY` §10 mendaftar berkas berikut. Tidak satu pun ada di repositori ini.

| Berkas yang dirujuk                          | Perannya                                                                 |
| -------------------------------------------- | ------------------------------------------------------------------------ |
| `docs/adr/ADR-00{1,2,3,4}-*.md`              | Sumber rujukan peringkat 1 (lihat C1)                                    |
| `docs/decisions-resolved.md`                 | Jawaban Q-01…Q-05 beserta alasannya                                      |
| `Fondasi Desain - Inventaris Aset.dc.html`   | Fondasi desain, 9 seksi, termasuk konfigurasi Tailwind & pemetaan shadcn |
| `Grup A+B - Shell, Login, Dashboard.dc.html` | Prototipe yang disetujui — precedence peringkat 5 menurut §2             |
| `Arsitektur v1 - Grup A+B.dc.html`           | Arsitektur beku, 15 seksi + seksi deviasi MRD                            |
| `Fase 1 - Rencana Arsitektur v2.dc.html`     | Superseded, disimpan untuk provenance                                    |
| `extracted/*.txt`                            | Teks polos kedua dokumen Word                                            |
| `_ds/modernist-…/`                           | Design system terikat                                                    |
| `docs/handoff/` (dirujuk `CLAUDE.md`)        | Ada tapi **kosong**                                                      |

**Akibat:** token visual yang dinyatakan beku (§11 "The visual foundation is frozen") tidak dapat diambil dari mana pun. Yang tersisa hanya deskripsi naratif di `DESIGN_HISTORY` §4.

---

## C10 — SCR-A04 & SCR-A05 di Luar Daftar Scope

**Tingkat:** Minor

| Sumber                     | Pernyataan                                                                                                                      |
| -------------------------- | ------------------------------------------------------------------------------------------------------------------------------- |
| `docs/INDEX.md` § In Scope | SCR-A01, A02, A03, **A06, A07** — A04 dan A05 tidak disebut                                                                     |
| UI Blueprint §7            | Satu baris gabungan "SCR-A04–A07 · Profil · Kata Sandi · 403 · 404" — ✓ seluruh role                                            |
| UI Blueprint §4.1          | Top Bar kanan berisi "**Menu profil**"                                                                                          |
| `DESIGN_HISTORY` §7        | "**Route placeholders for future modules** — _Rejected_. A menu entry pointing at an empty page is worse than an absent entry." |

**Akibat:** shell wajib punya menu profil, tapi screen tujuannya (SCR-A04) di luar scope, sementara menu placeholder dilarang.

---

## C11 — Konvensi Kerja: Fleksibel vs Beku

**Tingkat:** Minor

| Sumber                        | Pernyataan                                                                                                                                                     |
| ----------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `CLAUDE.md` § Konvensi Coding | "**Belum ditentukan** — masih fleksibel. Saat mulai coding, usulkan struktur & pola … dan diskusikan dengan user saat itu juga sebelum diterapkan luas"        |
| `CLAUDE.md` § Status Proyek   | "**Belum mulai coding.** Saat ini masih tahap dokumentasi/perencanaan"                                                                                         |
| Project instructions          | "Accepted ADRs are frozen"                                                                                                                                     |
| `DESIGN_HISTORY` §6, ADR-003  | Struktur sudah ditetapkan rinci: `user_tenant_roles → role → role_permissions → permissions → AbilityResolver → Gate/Policy · MenuBuilder · Inertia abilities` |
| `DESIGN_HISTORY` §9           | "Architecture v1 is **approved and frozen**"                                                                                                                   |

---

## C12 — Label Versi & Pointer File

**Tingkat:** Minor

| Sumber                                 | Pernyataan                                       |
| -------------------------------------- | ------------------------------------------------ |
| Nama berkas                            | `UI_Blueprint_Inventaris_v9_5_UIB_v1_**1**.docx` |
| Header di dalam dokumen                | "UI/UX BLUEPRINT — **UIB v1.0**"                 |
| `docs/prd/README.md` § Dokumen Terkait | Menunjuk "`docs/claude.md`"                      |
| Berkas sebenarnya                      | `CLAUDE.md` di root repositori                   |

---

## C13 — Dokumen Claude Project Usang

**Tingkat:** Minor

| Lokasi                    | Versi                                                                             |
| ------------------------- | --------------------------------------------------------------------------------- |
| Claude Project docs       | `Master_Requirement_…v9.1.md`, `Change_Set_v9.1_Progress.md`                      |
| Baseline repositori       | **v9.5**                                                                          |
| MRD v9.5, kalimat pembuka | "Dokumen ini MENGGANTIKAN seluruh dokumen requirement sebelumnya (v1.0 s/d v9.4)" |

---

## C14 — Master Jenis Pekerjaan Pemeliharaan Tanpa Layar

**Tingkat:** Minor · **Ditemukan:** 24 September 2026, perencanaan Fase 3 · **Status:** Closed

| Sumber                                          | Pernyataan                                                                                       |
| ----------------------------------------------- | ------------------------------------------------------------------------------------------------ |
| `docs/prd/01-master-data-kategori-lokasi.md` BR-06 | Jenis Pekerjaan Pemeliharaan wajib dropdown master                                            |
| `docs/architecture/database-schema.md`          | Tabel `master_work_types`, bertenant (`tenant_id`, `name`), dirujuk `asset_maintenances`          |
| `docs/ROADMAP.md` §8                            | Daftar Master Referensi Lain memuat "Jenis Pekerjaan"                                            |
| `docs/prd/12-migrasi-data-lama.md`              | Langkah migrasi memuat seed Jenis Pekerjaan Pemeliharaan                                         |
| `docs/design/UI_BLUEPRINT.md` Grup L            | Tidak ada layar untuk mengelola master ini; SCR-G02 hanya memakainya sebagai isian               |

**Keputusan (K-3, pemilik proyek, 24 September 2026):** tabel dan seed dibuat di checkpoint 3.4 tanpa layar kelola. Layar kelola menyusul di fase Pemeliharaan (Grup G). Isian jenis pekerjaan pada layar pemeliharaan tetap membaca dari tabel ini, jadi BR-06 terpenuhi tanpa menambah layar di Fase 3.

---

## C15 — Master Bersama Tanpa Wujud di Skema

**Tingkat:** Minor · **Ditemukan:** 24 September 2026, perencanaan checkpoint 3.2 · **Status:** Closed

| Sumber | Pernyataan |
| ------ | ---------- |
| `docs/prd/01-master-data-kategori-lokasi.md` BR-178 | Daftar kata kunci habis pakai: seed awal, dapat ditambah Admin |
| `docs/design/UI_BLUEPRINT.md` SCR-L12, SCR-L13 | Layar Referensi Kelompok Pajak dan Master Kata Kunci |
| `docs/architecture/database-schema.md` §3 | Tidak ada tabel untuk keduanya; `master_statuses` hanya punya `name` |
| `docs/prd/01-master-data-kategori-lokasi.md` BR-09, `docs/prd/03-perolehan-aset.md` BR-109 | Nama status boleh diubah; aset baru otomatis berstatus "Baik" |

**Keputusan (pemilik proyek, 24 September 2026):** kata kunci jadi tabel bersama `master_consumable_keywords` (3.2-B1); Kelompok Pajak jadi daftar tetap di kode dan layarnya pindah ke 3.3 bersama kategori (3.2-A1); `master_statuses` mendapat kolom `code` tetap (3.2-C1).

---

## C16 — Kode Kategori Induk: Kelipatan 10 atau Slot Sisipan

**Tingkat:** Minor · **Ditemukan:** 24 September 2026, perencanaan checkpoint 3.3 · **Status:** Closed

| Sumber | Pernyataan |
| ------ | ---------- |
| `docs/prd/01-master-data-kategori-lokasi.md` FR-01, BR-162 | "Kode numerik 3 digit, kelipatan 10 (010, 020, …)" |
| `docs/prd/01-master-data-kategori-lokasi.md` FR-01 | "Slot kode di antara dua kode berurutan (mis. 011–019) dicadangkan untuk kategori baru" |
| `docs/design/UI_BLUEPRINT.md` SCR-L02 | "kode 3 digit kelipatan sepuluh (BR-162)" |

**Keputusan (3.3-A1, pemilik proyek, 24 September 2026):** kode wajib kelipatan 10 (010–990). Kalimat slot 011–019 dicoret di PRD-01.

---

## C17 — Kelompok Badge Keempat "Aktif — Perlu Perhatian"

**Tingkat:** Minor · **Ditemukan:** 29 September 2026, review independen checkpoint 4.4a · **Status:** Closed

| Sumber | Pernyataan |
| ------ | ---------- |
| `docs/design/FOUNDATION.md` §4 "Kelompok badge Kanal 1" | Empat kelompok: Aktif (Baik), **Aktif — perlu perhatian (Rusak Ringan, Rusak Berat)**, Terkunci, Keluar |
| `docs/prd/` BR-165, DD-46 | Kelompok badge diturunkan dari tiga penanda perilaku (`dihitung_aset_aktif`, `wajib_diaudit`, `mengunci_transaksi`), bukan dari nama status |
| `docs/prd/02-master-status-aset.md` "Matriks Nilai Seed" | Baik, Rusak Ringan, dan Rusak Berat berpenanda identik (ketiganya aktif, wajib diaudit, tidak mengunci) |

Ketiga penanda tidak dapat membedakan Baik dari Rusak Ringan/Berat, jadi kelompok keempat tidak dapat diturunkan dari penanda. Menurut `docs/INDEX.md` §Source of Truth Priority, PRD (peringkat 2) berada di atas FOUNDATION (peringkat 6).

**Keputusan (pemilik proyek, 29 September 2026):** tetap **tiga kelompok** (aktif, terkunci, keluar), seperti `StatusBadge` sekarang. Jalur sah untuk kelompok keempat hanya lewat penanda perilaku baru dan perubahan PRD-02. Rujukan: G-20 di `docs/ROADMAP.md`. Tabel di FOUNDATION §4 dan baris "Badge status — perhatian" di §5 tidak dipakai sampai ada perubahan itu.

---

## C18 — Nilai Baca-Saja di Edit Aset Lawan SCR-C11, ST-P2, NFR-14, dan ROADMAP

**Tingkat:** Major · **Ditemukan:** 30 September 2026, perencanaan dan review checkpoint 4.4b · **Status:** Closed (sementara sampai Fase 9; Fase 9 wajib membuka kembali)

| Sumber | Pernyataan |
| ------ | ---------- |
| `docs/design/UI_BLUEPRINT.md` SCR-C11 (baris 438) | Form Edit dapat mengubah nilai perolehan / umur ekonomis / kelompok pajak; peringatan lalu nilai buku dihitung ulang seketika |
| `docs/design/UI_BLUEPRINT.md` pola ST-P2, kaitan NFR-14 (baris 1367) | Layar form/wizard; SCR-C11 terkait NFR-01, NFR-02, NFR-13, NFR-14 |
| `docs/ROADMAP.md` §20B baris 4.4b (teks lama) | "peringatan wajib saat nilai perolehan/umur ekonomis/kelompok pajak berubah" |
| `docs/prd/04-traceability-siklus-hidup.md` BR-19 | Kolom lokasi, status, dan nilai buku hanya berubah lewat proses transaksi resmi |
| BR-105, BR-171, BR-172 | Nilai buku tidak boleh keliru; perubahan atas aset lama hanya lewat penerapan ulang klasifikasi |

Hitung ulang nilai buku baru ada di Fase 9 (Penyusutan). Sebelum itu, mengubah nilai uang di Edit Aset berarti nilai buku tersimpan menjadi tidak sesuai.

**Keputusan (pemilik proyek, 30 September 2026):** harga perolehan, biaya lain-lain, nilai perolehan, umur ekonomis, kelompok pajak, dan kedua nilai buku tampil **baca-saja** dengan keterangan sampai hitung ulang nilai buku ada. PRD tidak dilanggar (BR-19, BR-171/BR-172, BR-105/NFR-14 tetap terpenuhi karena nilai tidak dapat diubah). UI_BLUEPRINT tidak diubah. **Fase 9 wajib membuka kembali field ini.** Rujukan: G-23 di `docs/ROADMAP.md`. Dokumen yang perlu disinkronkan kelak: `docs/design/UI_BLUEPRINT.md` SCR-C11 (baris 438 dan kaitannya) dan bagian 4.4b di `docs/ROADMAP.md`.

**Butir terbuka (dokumen diam, tidak dijawab di sini):**

- (a) Koreksi nilai perolehan / umur ekonomis / kelompok pajak (mis. salah baca OCR, `docs/prd/08*.md` baris 72: "baris penyesuaian baru") nanti dilakukan di layar mana dan pada fase mana. SCR-C11 tidak lagi menampungnya.
- (b) Apakah koreksi tanggal perolehan (menggeser awal penyusutan pro-rata) perlu baris penyesuaian. Diputuskan pada fase Penyusutan.

---

## C19 — BR-159 ("via edit manual") Lawan BR-19 untuk Pelengkapan Lokasi "Tidak Diketahui"

**Tingkat:** Major · **Ditemukan:** 30 September 2026, perencanaan checkpoint 4.4b · **Status:** OPEN

| Sumber | Pernyataan |
| ------ | ---------- |
| MRD v9.5 BR-159 | Aset berlokasi "Tidak Diketahui" dilengkapi "via edit manual" |
| `docs/prd/12-migrasi-data-lama.md` BR-159 (baris 27) | Ditulis ulang tanpa "via edit": penanda khusus untuk pelengkapan lokasi belakangan |
| `docs/prd/04-traceability-siklus-hidup.md` BR-19 | Lokasi hanya berubah lewat proses transaksi resmi, tanpa edit manual |

**Keadaan sementara:** Ruangan tetap **terkunci** di Edit Aset 4.4b (G-25). Jawaban belum dipilih.

**Harus diputuskan sebelum migrasi data (Fase 11):** siapa yang melengkapi lokasi aset "Tidak Diketahui", lewat jalur apa, dan siapa yang melepas penanda `location_needs_verification`.

**ARAH diputuskan pemilik proyek, 19 Oktober 2026 (Gate Fase 5, checkpoint 5.9, ROADMAP G-189 butir 6): pilihan A.** Pelengkapan lokasi "Tidak Diketahui" lewat Pemindahan resmi: petugas memindahkan barang dari ruangan placeholder "Tidak Diketahui" ke ruangan yang benar, riwayat pemindahan utuh (BR-19, BR-20), dan penanda `location_needs_verification` dicabut otomatis oleh proses pemindahan itu. Kata "edit manual" di BR-159 MRD v9.5 perlu ditafsirkan ulang lewat catatan perubahan PRD/ADR kecil. Konsisten dengan G-74 (ruangan placeholder bukan TUJUAN pemindahan; di sini ia hanya ASAL). Alasan pilihan: klaim Gate Fase 5 "current location konsisten dengan movement history" hanya bertahan bila lokasi tidak pernah berubah tanpa baris riwayat.

**Status: tetap OPEN secara formal.** Tindak lanjut terjadwal, belum dikerjakan: (1) catatan perubahan PRD-12/BR-159 (tafsir "edit manual") dan, bila perlu, ADR kecil; (2) perubahan `AssetMover` (pencabutan otomatis penanda saat pemindahan dari ruangan placeholder; sekarang Fase 5 tidak menyentuh penanda, G-74); (3) Ruangan di Edit Aset tetap terkunci (G-25). Tenggat: sebelum Fase 7 dan sebelum migrasi data Fase 11.

---

## C20 — CC Email SCR-C12 Tanpa Wujud di Figma dan Skema

**Tingkat:** Minor · **Ditemukan:** 3 Oktober 2026, perencanaan checkpoint 4.5a · **Status:** Closed (3 Oktober 2026)

| Sumber | Pernyataan |
| ------ | ---------- |
| `docs/design/UI_BLUEPRINT.md` SCR-C12 | Per kewajiban ada "pengaturan CC email" |
| `docs/prd/06-item-anak-penanda-aset.md` FR-07 (baris 23) | Notifikasi Tipe A: "Ada, CC email opsional" |
| Figma 4.5a dan `database-schema.md` §4.2 | Tidak ada layar maupun kolom untuk CC email |

**Jawaban (pemilik proyek, 3 Oktober 2026):** CC email ditunda ke Fase 10 bersama email pengingat jatuh tempo Item Anak Tipe A (sudah termasuk hal yang sengaja belum dikerjakan di `docs/ROADMAP.md` §20B). 4.5a tidak membuat kolom maupun layar untuk CC.

---

## C21 — DueMarker "Lewat" Lawan Chip Kanal 2 "Terlambat"

**Tingkat:** Minor · **Ditemukan:** 3 Oktober 2026, tahap UI checkpoint 4.5a · **Status:** OPEN

| Sumber | Pernyataan |
| ------ | ---------- |
| `docs/design/FOUNDATION.md` §4 (K-06) | Tiga kanal penanda tidak boleh terbaca sebagai satu jenis hal; dibedakan lewat bentuk |
| `docs/design/FOUNDATION.md` §5 "Chip kondisi — terlambat" | Chip bergaris tepi `accent-700` + ikon, tanpa isian |
| Figma 276:169 (disetujui pemilik) | Penanda "Lewat" Item Anak: bergaris tepi 2px `accent-700`, ikon segitiga, tanpa latar |

**Keadaan sementara:** bentuk di Figma dipertahankan. Pembeda yang ditulis di FOUNDATION §4 (pola DueMarker): tempat (kolom Penanda tabel Item Anak, bukan kolom kondisi aset), teks "Lewat · N hari", dan garis 2px. **Perlu ditegaskan** oleh pemilik proyek apakah pembeda itu cukup, atau bentuk salah satu perlu diubah.

---

## C22 — BR-64/65/66 Ada di Bawah Tipe B, Kode Memakainya untuk Tipe A

**Tingkat:** Minor · **Ditemukan:** 3 Oktober 2026, perencanaan checkpoint 4.5a · **Status:** OPEN

| Sumber | Pernyataan |
| ------ | ---------- |
| `docs/prd/06-item-anak-penanda-aset.md` BR-64/65 | Tipe B memakai daftar status yang sama dengan aset; riwayat wajib append-only |
| `docs/prd/06-item-anak-penanda-aset.md` BR-66 | Tipe B satu kesatuan dengan induk: tidak dapat dipindahkan sendiri |
| Kode 4.5a (`AssetChildItem`, `AppendOnly`) | `asset_id`/`type` tidak berubah untuk **kedua** tipe; riwayat penuntasan Tipe A hanya-tambah (mengacu S-04) |

PRD diam soal apakah kedua aturan itu juga berlaku untuk Tipe A. Implementasi menerapkannya ke kedua tipe karena satu tabel (DD-07) dan riwayat keuangan wajar tak dapat diubah. **Perlu penegasan** pemilik proyek/PRD agar kode tidak melampaui requirement.

---

## C23 — Siapa Boleh Melihat Nama Pelaku dan Biaya Penuntasan

**Tingkat:** Minor · **Ditemukan:** 3 Oktober 2026, review checkpoint 4.5a · **Status:** OPEN

| Sumber | Pernyataan |
| ------ | ---------- |
| `docs/prd/10-multi-tenant-user-akses.md` | `asset.view` dimiliki ketujuh role; tab Item Anak mengikuti `asset.view` |
| UI Blueprint SCR-C12 | Riwayat penuntasan ditampilkan; tidak menyebut pembatasan pelaku/biaya |

**Keadaan sementara:** semua yang boleh membuka Detail Aset melihat daftar, nama pelaku, dan biaya riwayat penuntasan. Sejak checkpoint 4.5b (3 Oktober 2026) hal yang sama berlaku untuk nama pelaku Riwayat Status Komponen (SCR-C13): terlihat oleh semua peran yang boleh `asset.view`. Dokumen **diam** soal pembatasan lebih sempit (mis. biaya hanya untuk Bendahara). Perlu keputusan pemilik proyek bila ada role yang tidak boleh melihat biaya atau nama pelaku.

---

## C24 — Penanda Status pada Komponen: Transaksi Apa yang Dikunci?

**Tingkat:** Minor · **Ditemukan:** 3 Oktober 2026, checkpoint 4.5b · **Status:** OPEN

| Sumber | Pernyataan |
| ------ | ---------- |
| `docs/prd/02-master-status-aset.md` §Penerapan pada Item Anak Tipe B | Penanda status berlaku juga pada komponen |
| `docs/prd/06-item-anak-penanda-aset.md` BR-64 | Tipe B memakai daftar status yang sama dengan aset |
| Kode 4.5b (`ChildItemStatusChanger`, `ChildItemEditor`) | Hanya komponen berstatus milik proses (`isOwnedByProcess()`) yang dikunci dari ubah manual; `dihitung_aset_aktif` dipakai hitungan per biji |

Dokumen **diam** soal transaksi apa yang dikunci `mengunci_transaksi` pada komponen dan apa arti `wajib_diaudit` bagi komponen (audit Item Anak ada di Fase 7). Implementasi tidak menambah aturan sendiri. **Perlu penegasan** pemilik proyek/PRD sebelum Fase 5–8 menyentuh komponen.

---

## C25 — BR-68 Lawan Keputusan G-38: "Dihapus" Komponen Menunggu J06

**Tingkat:** Minor · **Ditemukan:** 3 Oktober 2026, checkpoint 4.5b · **Status:** OPEN

| Sumber | Pernyataan |
| ------ | ---------- |
| `docs/prd/06-item-anak-penanda-aset.md` BR-68 | Komponen rusak permanen -> status "Dihapus" level komponen, jumlah berkurang, tanpa BA |
| `docs/ROADMAP.md` G-38 (keputusan pemilik) | Status milik proses tidak dapat dipilih manual; "Dihapus" hanya lewat SCR-J06 Pelepasan Komponen |
| `docs/ROADMAP.md` §20 Fase 8.4 | J06 ada di Fase 8; belum dijadwalkan sebagai checkpoint |

**Keadaan sementara:** sampai J06 ada, komponen rusak permanen paling jauh "Rusak Berat", yang masih dihitung per biji. Ini keputusan pemilik, bukan teks BR-68. **Perlu** jadwal J06 atau penegasan bahwa celah itu dapat diterima sampai Fase 8.

---

## C26 — Teks Gerbang `docs/INDEX.md` Usang

**Tingkat:** Minor · **Ditemukan:** 3 Oktober 2026, checkpoint 4.5b · **Status:** Closed (5 Oktober 2026)

| Sumber | Pernyataan |
| ------ | ---------- |
| `docs/INDEX.md` ("Current Development Phase") | "Phase 2 — Group A+B" dan "Semua Group C dan setelahnya belum boleh diimplementasikan" |
| `docs/ROADMAP.md` §20B | Fase 2–3 selesai; Fase 4 (Group C) berjalan, checkpoint 4.5b selesai |

**Jawaban (5 Oktober 2026, issue #140):** `docs/INDEX.md` §Current Development Phase diperbarui: Phase 0–3 tertutup, Phase 4 berjalan (4.5b selesai; sisa 4.5c, 4.6, 4.7, 4.8 Gate). Kalimat gerbang lama diganti aturan bahwa urutan kerja mengikuti `docs/ROADMAP.md` §20–§20B dan Gate tiap fase; layar Group C dalam lingkup checkpoint yang berjalan boleh dibangun.

---

## C27 — Blueprint SCR-D02/ST-P4 "Tenant Lain -> SCR-A06 (403)" Lawan Kode (404 dan Pesan di Pemindai)

**Tingkat:** Minor · **Ditemukan:** 7 Oktober 2026, checkpoint 4.6 · **Status:** **Closed — 8 Oktober 2026** (checkpoint 4.7a, G-68)

| Sumber | Pernyataan |
| ------ | ---------- |
| `docs/design/UI_BLUEPRINT.md` SCR-D02 dan ST-P4 | Objek milik tenant lain tidak ditampilkan dan diarahkan ke SCR-A06 (403) |
| Kode sejak checkpoint 3.3b (`CLAUDE.md`, binding rute bertenant) | Baris tenant lain menghasilkan 404, bukan 403 atau galat konteks (akibat query scope ADR-0001 + konvensi 3.3b) |
| `docs/ROADMAP.md` G-53 (checkpoint 4.6) | Scan nomor aset atau ruangan tenant lain, ruangan terbuang, dan Lokasi Utama menghasilkan pesan "tidak ditemukan" di pemindai, identik dengan yang memang tidak ada |

**Keputusan pemilik (7 Oktober 2026), hanya untuk jalur pemindai:** ruangan tak sah (tenant lain, terbuang, atau Lokasi Utama) = pesan netral "tidak ditemukan" di pemindai (G-53), bukan SCR-A06/403.

**Ditutup 8 Oktober 2026 (checkpoint 4.7a, G-68):** keputusan pemilik -- akses langsung `qr.rooms.show` ke ruangan milik tenant lain menghasilkan **404** (akibat query scope ADR-0001 + konvensi 3.3b), bukan SCR-A06/403. Keputusan berlaku untuk SEMUA layar detail yang memakai ST-P4 (SCR-C03, D02, E03, G06, M05): objek milik tenant lain = 404/SCR-A07. Kode tidak berubah; UI Blueprint SCR-D02 dan pola ST-P4 disamakan dengan kode. Terbukti oleh `tests/Feature/Integration/Fase4IntegrationTest.php` (T3).

---

## C28 — Ukuran Stiker QR: PRD-03 dan Blueprint (±2×2 cm) Lawan Kode (3/4/5 cm)

**Tingkat:** Minor · **Ditemukan:** 26 September 2026, checkpoint 4.2c (dicatat resmi 8 Oktober 2026, Phase Gate Fase 4) · **Status:** Tercatat -- tafsir pemilik proyek (G-14)

| Sumber | Pernyataan |
| ------ | ---------- |
| `docs/prd/03-perolehan-aset.md` FR-06 | Bentuk fisik stiker cetak ±2×2 cm, ditempel di aset |
| `docs/design/UI_BLUEPRINT.md` SCR-C10 | "Menyiapkan stiker ±2×2 cm" |
| `docs/ROADMAP.md` G-14 (keputusan pemilik, 26 September 2026) | Ukuran dapat dipilih 3×3, 4×4 (bawaan), atau 5×5 cm, karena isi stiker (nomor aset, tanggal perolehan, divisi, lokasi, ruangan, nama) tidak muat terbaca di 2×2 cm |

**Keadaan sementara:** kode mengikuti G-14. PRD-03, MRD v9.5, dan UI Blueprint **belum diubah**. Ukuran cetak nyata di kertas (3/4/5 cm) belum tercatat sebagai uji fisik. Bila G-14 dianggap requirement resmi, PRD-03 FR-06 dan Blueprint SCR-C10 perlu disamakan (DoD §21 traceability).

---

## C29 — BR-130 "Stiker QR Sekali Seumur Hidup, Tidak Dicetak Ulang" Lawan Cetak Ulang yang Tidak Diblokir

**Tingkat:** Minor · **Ditemukan:** 26 September 2026, checkpoint 4.2c (dicatat resmi 8 Oktober 2026, Phase Gate Fase 4) · **Status:** Tercatat -- tafsir pemilik proyek (G-15)

| Sumber | Pernyataan |
| ------ | ---------- |
| `docs/prd/05-pemindahan-aset.md` BR-130 | Nomor aset tidak berubah saat pindah. Stiker QR sekali seumur hidup, tidak dicetak ulang |
| `docs/ROADMAP.md` G-15 (keputusan pemilik, 26 September 2026) | Setiap penekanan tombol Cetak dicatat di `asset_sticker_prints` (hanya-tambah); cetak ulang **tidak diblokir**; BR-130 hanya penegas. Bukan penanda "sudah ditempel" |

**Keadaan sementara:** kode mengikuti G-15 (stiker rusak atau hilang harus dapat dicetak ulang tanpa mengubah nomor). PRD-05 BR-130 **belum diubah**. Perlu penegasan di PRD bila G-15 dianggap requirement resmi.

---

## C30 — ADR-0001 (Hibah = Update `tenant_id`) Lawan PRD-05 FR-10 / Terima Hibah (Nomor Baru di Tenant Tujuan)

**Tingkat:** Major · **Ditemukan:** 8 Oktober 2026, Phase Gate Fase 4 (kaitan Isu D-04) · **Status:** **Closed -- keputusan pemilik 12 Oktober 2026 (opsi A, [ADR-0012](adr/0012-hibah-antar-tenant-dan-buku-dua-sisi.md))** _(riwayat: OPEN, sebelumnya WAJIB diputuskan sebelum checkpoint 5.5; dikoreksi 9 Oktober 2026, issue #154, dari "sebelum 5.6" karena bentuk tabel Buku dibuat di 5.5)_

| Sumber | Pernyataan |
| ------ | ---------- |
| `docs/adr/0001-single-database-tenant-isolation.md` (§Konsekuensi, ±baris 66-68) | BR-175/DD-50 "kini terpenuhi by construction": memindahkan kepemilikan aset lintas tenant adalah update `tenant_id` pada baris yang sama |
| `docs/prd/05-pemindahan-aset.md` FR-10, BR-144-146, BR-154, §Terima Hibah di Tenant Tujuan | Hibah: aset asal berstatus "Dihibahkan" dan riwayatnya tetap di asal sebagai arsip; tenant tujuan mencatat **aset baru** lewat Input Tunggal (nomor aset lama tertaut, sumber perolehan = Hibah Antar Tenant) dan menerbitkan nomor baru |
| `docs/architecture/database-schema.md` §7 Isu D-04 | Mempertahankan tabel buku perpindahan dengan status berjenjang (Diajukan -> Ditutup di Asal -> Terbit di Tujuan -> Selesai); tidak menyelesaikan pertanyaan di atas |

Dua bacaan itu tidak dapat sekaligus benar: satu baris yang berpindah tenant tidak dapat bernomor baru, dan baris asal tidak dapat menjadi arsip "Dihibahkan" di tenant asal. Pilihan menyentuh penomoran aset dan isolasi tenant (ADR-0001), jadi diputuskan pemilik proyek (dengan penilaian `arsitek-opus`), **bukan** diputuskan sepihak oleh pelaksana. Kode Fase 4 sudah memuat `assets.origin_asset_number` (DD-32) dan `assets.acquisition_source` bertipe ENUM `pembelian|donasi` yang perlu diubah bila jalur PRD-05 dipilih (lihat handoff `docs/handoff/2026-10-08-fase-5-kickoff.md`).

**Catatan 9 Oktober 2026 (checkpoint 5.0, `docs/ROADMAP.md` §20C):**

- **Belum diputuskan.** Usul `arsitek-opus` (G-88): opsi A -- hibah = aset baru di tenant tujuan (nomor baru, `origin_asset_number` tertaut), aset asal tetap sebagai arsip berstatus Dihibahkan; dicatat sebagai ADR-0012 yang **menegaskan** ADR-0001 (bukan membuka ulang keputusan satu database). Opsi B (ubah `tenant_id` pada baris yang sama) ditolak oleh usul karena bertentangan dengan BR-61, BR-12, BR-145, PRD-05, PRD-02, dan UI Blueprint SCR-F13. Keputusan ada di pemilik; bila ADR-0012 ditulis, ia menyentuh penomoran aset dan isolasi tenant. Butir turunan yang menunggu: G-89 sampai G-97 di `docs/ROADMAP.md` §20C (bentuk Buku, arti Tertahan, langkah Buku, jalan batal hibah, saat Dihibahkan dipasang, tempat BA Hibah, komponen/foto, dashboard, dan aturan uang aset hasil hibah).
- **Selisih terkait (Isu D-04), dicatat di sini, status OPEN.** `database-schema.md` §7 D-04 menyarankan kolom ruangan di Buku Perpindahan menjadi FK biasa ("sebaiknya jadi FK"), sedangkan `database-schema.md` §5.6, PRD-05 (§Pemindahan Antar Tenant: "ruangan asal/tujuan (disalin sebagai teks, bukan rujukan lintas DB)"), dan SCR-F11 menyatakan teks. Usul (G-89): ruangan tetap teks cuplikan saat kejadian ditambah kolom id per sisi; **belum diputuskan**. Terpisah dari itu, `docs/architecture/overview.md` baris 87 menyebut Buku "tabel transaksi yang sengaja tidak dipisah per tenant" sementara `database-schema.md` §5.6 memberinya kelas "Bersama" dan baris 93 membatasi penulis tabel bersama pada Admin; default G-83 mengikuti `overview.md` dan merapikan kalimat `database-schema.md` saat 5.5, tetapi dokumen tidak menyatakan eksplisit apakah pembatasan Admin berlaku untuk Buku.
- **Akibat bagi jadwal.** Checkpoint 5.1a sampai 5.4b tidak bergantung pada C30 dan dapat berjalan; 5.5, 5.6a, 5.6b tidak boleh dimulai sebelum C30 diputuskan (5.6b juga menunggu aturan nilai perolehan hibah, G-97).

**Penutupan 12 Oktober 2026 (checkpoint 5.5-dok, issue #170) -- KEPUTUSAN PEMILIK:**

- **Opsi A dipilih.** Hibah antar tenant = aset baru di tenant tujuan; nomor baru dari penomoran tenant tujuan, nomor lama tertaut lewat `assets.origin_asset_number`; baris aset asal tidak pernah berganti `tenant_id` dan tetap sebagai arsip berstatus Dihibahkan. Opsi B (ubah `tenant_id`) ditolak. Dicatat di [ADR-0012](adr/0012-hibah-antar-tenant-dan-buku-dua-sisi.md), yang menegaskan ADR-0001 dan menggantikan satu butir Konsekuensinya (Klarifikasi 12 Oktober 2026 di ADR-0001).
- **Selisih D-04 ikut ditutup.** Ruangan di Buku tetap TEKS cuplikan saat kejadian (`from_room_text`, `to_room_text`), ditambah kolom id per sisi; alasan teks berubah menjadi "jejak resmi yang tidak ikut berubah". Anjuran `database-schema.md` §7 D-04 ("ganti teks jadi FK") ditolak.
- **Selisih `overview.md` baris 87/93 lawan `database-schema.md` §5.6** ditutup di C32.
- Butir turunan (diperbarui 12 Oktober 2026): aturan nilai/tanggal perolehan/umur ekonomis aset hibah (G-97) diputuskan sementara opsi A, dapat diganti ke B, tidak memblokir (G-168 butir 5); C33 dan C35 Closed 12 Oktober 2026.

---

## C31 — Jenis "Pengembalian Pinjam" di DD-50 Lawan Pengembalian sebagai Langkah (PRD-05, SCR-F11)

**Tingkat:** Minor · **Ditemukan:** 12 Oktober 2026, perencanaan checkpoint 5.5 · **Status:** **Closed -- keputusan pemilik 12 Oktober 2026**

| Sumber | Pernyataan |
| ------ | ---------- |
| MRD v9.5 DD-50 dan `docs/architecture/database-schema.md` §5.6 (`type`: hibah\|pinjam\|`pengembalian`) | Tiga jenis catatan Buku, termasuk pengembalian |
| `docs/prd/05-pemindahan-aset.md` §Pemindahan Antar Tenant dan UI Blueprint SCR-F11 | Dua jenis (Hibah, Pinjam); untuk Pinjam: Diajukan -> Berjalan -> Dikembalikan -> Selesai, jadi Dikembalikan adalah langkah |

**Keputusan pemilik:** pengembalian adalah langkah pada catatan Pinjam yang sama; "Pengembalian Pinjam" TIDAK menjadi jenis tersendiri ([ADR-0012](adr/0012-hibah-antar-tenant-dan-buku-dua-sisi.md) butir 8). `database-schema.md` §5.6 disamakan (type hanya `pinjam|hibah`); `database-schema.mmd` ikut. DD-50 pada MRD tidak diubah (dokumen sumber beku); ADR berlaku (INDEX.md §Source of Truth Priority).

---

## C32 — Buku sebagai Tabel "Bersama" yang Hanya Ditulis Admin Lawan Tabel Transaksi

**Tingkat:** Minor · **Ditemukan:** 9 Oktober 2026 (dicatat sebagai selisih di C30; didaftarkan sendiri 12 Oktober 2026) · **Status:** **Closed -- ADR-0012 butir 6**

| Sumber | Pernyataan |
| ------ | ---------- |
| `docs/architecture/database-schema.md` §5.6 (sebelum 12 Okt 2026) | Kelas Buku = "Bersama"; seluruh tabel bersama hanya ditulis Admin |
| `docs/architecture/overview.md` baris 87 dan 93 | Baris 87: Buku tabel transaksi yang tidak dipisah per tenant; baris 93: penulis tabel data induk bersama hanya Admin |

**Keputusan:** Buku adalah tabel transaksi dua sisi, bukan data induk bersama. Pembatasan "hanya ditulis Admin" tidak berlaku; Buku ditulis hanya oleh satu pintu penulis sebagai akibat tindakan pemegang kapabilitas peminjaman/hibah. Isolasi lewat scope dua sisi (ADR-0012 butir 5), bukan "tanpa `tenant_id`".

---

## C33 — Saat Status "Dihibahkan" Dipasang: PRD-02 dan Blueprint UF-07 Lawan Keputusan Pemilik

**Tingkat:** Major · **Ditemukan:** 12 Oktober 2026, perencanaan checkpoint 5.5 · **Status:** **Closed -- keputusan pemilik 12 Oktober 2026** (utang sinkron dokumen tetap, ROADMAP G-166 butir 2)

| Sumber | Pernyataan |
| ------ | ---------- |
| `docs/prd/02-master-status-aset.md` §Kondisi (±baris 76) | "Setelah Selesai, aset asal berstatus 'Dihibahkan'"; status Dihibahkan = "Keluar via hibah, BA final ter-upload" (±baris 19) |
| `docs/design/UI_BLUEPRINT.md` UF-07 (±baris 713) | Aset asal berstatus Dihibahkan bersamaan catatan Buku Terbit di Tujuan -> Selesai |
| Keputusan pemilik 12 Oktober 2026 (G-93) | Status dipasang saat BA final diunggah (catatan Buku "Ditutup di Asal"), bukan saat Selesai |

Catatan: baris ±19 PRD-02 ("BA final ter-upload") sejalan dengan keputusan pemilik; yang bentrok adalah kalimat ±76 PRD-02 dan UF-07. Sampai disamakan, kode 5.6a mengikuti keputusan pemilik, bukan PRD-02 baris 76 maupun UF-07. 

**Keputusan pemilik 12 Oktober 2026 (G-168 butir 3):** status Dihibahkan tetap dipasang saat BA final diunggah (G-93); kondisi "Dalam Proses Hibah Antar Tenant" berlaku **sampai Selesai**, bukan berhenti di BA final. Setelah BA final, aset asal berstatus Dihibahkan DAN masih berkondisi Dalam Proses sampai tujuan menerima (Terbit di Tujuan -> Selesai). **Catatan perubahan (belum diterapkan ke dokumen):** PRD-02 ±baris 76 ("Setelah Selesai, aset asal berstatus Dihibahkan") disesuaikan hanya pada WAKTU status Dihibahkan (dipasang saat BA final diunggah); UF-07 ±baris 713 sejalan. Isi PRD-02 dan Blueprint sengaja BELUM diubah di perubahan ini.

---

## C34 — Keterlihatan Tenant Tujuan: BR-145 Lawan SCR-F11

**Tingkat:** Minor · **Ditemukan:** 12 Oktober 2026, perencanaan checkpoint 5.5 · **Status:** **Closed -- keputusan pemilik 12 Oktober 2026**

| Sumber | Pernyataan |
| ------ | ---------- |
| BR-145 dan `docs/prd/05-pemindahan-aset.md` (tabel Pemindahan Antar Tenant) | Pada Pinjam, tenant tujuan TIDAK dapat melihat aset |
| UI Blueprint SCR-F11 | Tenant tujuan melihat baris masuk dengan nomor aset kedua sisi dan kode tenant lawan |

**Keputusan pemilik:** tenant tujuan melihat baris Pinjam sebatas cuplikan (nomor aset, uraian, kode tenant lawan), TANPA tautan ke aset; BR-145 tetap berlaku (tujuan tidak membuka data aset). [ADR-0012](adr/0012-hibah-antar-tenant-dan-buku-dua-sisi.md) butir 5.

**Diperbarui 12 Oktober 2026 (G-168 butir 2):** selain cuplikan itu, tenant tujuan BOLEH melihat status Buku, nomor perpindahan, dan tanggal langkah pada baris Pinjam. Daftar putih tetap: TIDAK ada `from_room_text`, `note`, `from_asset_id`, `asset_loan_id`, nama pelaku. Penanda Tertahan untuk tujuan tidak disebut keputusan ini (dokumen tidak menjawab).

---

## C35 — Status Akhir Catatan Hibah yang Dibatalkan

**Tingkat:** Minor · **Ditemukan:** 12 Oktober 2026, perencanaan checkpoint 5.5 (pertanyaan lanjutan P7 atas G-92) · **Status:** **Closed -- keputusan pemilik 12 Oktober 2026**

Keputusan pemilik (G-92): batal hibah boleh sebelum status Dihibahkan dipasang dan sesudahnya tidak. PRD-05 hanya mendaftar status Hibah Diajukan, Ditutup di Asal, Terbit di Tujuan, Selesai (dan Tertahan sebagai tampilan); status "Dibatalkan" tidak ada. Belum jelas apa nilai status catatan yang dibatalkan, apakah ia tetap terlihat di kedua tenant, dan bagaimana kondisi "Dalam Proses Hibah Antar Tenant" dilepas. 

**Keputusan pemilik 12 Oktober 2026 (G-168 butir 4):** catatan hibah yang dibatalkan mendapat status akhir **"Dibatalkan"** (string, tanpa migrasi); tetap terlihat di kedua tenant sebagai riwayat; kondisi "Dalam Proses Hibah Antar Tenant" dilepas otomatis; alasan dan pelaku wajib dicatat; batal hanya sebelum status Dihibahkan terpasang (G-92). PRD-05 belum diubah (daftar status Hibah perlu menambah "Dibatalkan" lewat catatan perubahan PRD, ROADMAP G-166 butir 2). Berkaitan dengan C33.

---

## C36 — Tempat dan Penulisan Peminjam "Internal — Tenant [Kode]"

**Tingkat:** Minor · **Ditemukan:** 12 Oktober 2026, review independen checkpoint 5.5-dok · **Status:** **Closed** (keputusan pemilik 12 Oktober 2026, "setuju default"; diwujudkan di checkpoint 5.5a, issue #172)

| Sumber | Pernyataan |
| ------ | ---------- |
| MRD v9.5 BR-155 (extracted_requirement.txt ±baris 527) dan DD-40 (±baris 2679) | "Internal — Tenant [Kode]" ada di kolom **Instansi** |
| `docs/ROADMAP.md` keputusan 3.4-C (±baris 1655; sendiri berlabel "usulan yang perlu konfirmasi lapangan") dan `database/seeders/TenantMasterSeeder.php` baris 74 | Ditaruh di **nama** (instansi = nama tenant) |
| Penulisan | "—" (em dash) lawan "--" bercampur di dokumen; Admin boleh mengganti nama Peminjam (3.4-C) |

Dokumen tidak menjawab mana yang berlaku. **Diputuskan pemilik 12 Oktober 2026 ("setuju default"):** backfill (G-162) mengisi `borrowers.internal_tenant_id` lebih dulu dari pencocokan NAMA atau INSTANSI persis (kedua bentuk ada di dokumen), lalu memilih peminjaman menurut `internal_tenant_id`, bukan nama; entri yang tidak cocok dilaporkan agar Admin mengonfirmasi. Berkaitan dengan G-162, G-164.

---

## C37 — Rumus "Tertahan" untuk Hibah

**Tingkat:** Minor · **Ditemukan:** 13 Oktober 2026, perencanaan checkpoint 5.6 (tindak lanjut ADR-0012 butir 7 dan G-90) · **Status:** **Closed -- keputusan pemilik 12 Oktober 2026**

| Sumber | Pernyataan |
| ------ | ---------- |
| ADR-0012 butir 7, ROADMAP G-90 | Tertahan tampilan turunan; rumus Hibah "ditulis di 5.6a/5.6b" |
| PRD-05 (Buku, Terima Hibah) | Tertahan = "status pemulihan bila salah satu langkah gagal"; catatan "tetap Tertahan" bila finalisasi gagal atau belum dijalankan |
| UI Blueprint SCR-F13 | Catatan "yang sudah dibuka tetapi belum difinalkan" tampil sebagai Tertahan |

**Keputusan pemilik:** Tertahan Hibah = status `ditutup_di_asal` DAN draf penerima terbuka (`to_draft_id` terisi) DAN belum `selesai`. Tampilan turunan, tidak disimpan. Rumus ditulis sebagai kode satu tempat pada tahap berikutnya checkpoint 5.6 (bersama rumus Pinjam). ROADMAP G-171 butir 6; ADR-0012 Klarifikasi 12 Oktober 2026 (tahap ketiga) butir f; PRD-05 diselaraskan. _Diselaraskan 13 Oktober 2026 (keputusan pemilik 12 Oktober 2026, ADR-0012)._

---

## C38 — Wewenang Batal PO

**Tingkat:** Minor · **Ditemukan:** 24 Oktober 2026, perencanaan Fase 6 (checkpoint 6.0) · **Status:** **Closed -- keputusan pemilik 24 Oktober 2026**

| Sumber | Pernyataan |
| ------ | ---------- |
| `docs/design/UI_BLUEPRINT.md` SCR-G15 dan AC-08 | Batalkan PO memakai wewenang yang sama dengan Buat PO (Admin, Inventaris, Sarpras) dan "memerlukan kapabilitas tindakan baru di seed" |
| `docs/prd/10-multi-tenant-user-akses.md` (matriks tindakan) dan `database/seeders/PermissionSeeder.php` | Tidak ada baris aksi pembatalan PO; kapabilitasnya tidak ada di seed |

**Keputusan pemilik:** Admin, Inventaris, dan Sarpras memegang kapabilitas baru `po.cancel` (nama mengikuti pola `po.create`, `po.sign-physical`). Dampak yang dicatat, BELUM diterapkan di 6.0: matriks seed 57 permission / 180 `role_permissions` menjadi 58 / 183; baris matriks PRD-10 dan `PermissionMatrixSeedTest` ikut berubah. Dikerjakan sekaligus di checkpoint PO backend 6.5a. ROADMAP §20D G-200. PRD-10 hanya diberi catatan teks "rencana".

---

## C39 — Token Vendor: Per PO atau Per Sesi Kerja

**Tingkat:** Minor · **Ditemukan:** 24 Oktober 2026, perencanaan Fase 6 · **Status:** **Closed -- keputusan pemilik 24 Oktober 2026**

| Sumber | Pernyataan |
| ------ | ---------- |
| `docs/prd/10-multi-tenant-user-akses.md` ±baris 55 | "akses via token per PO" |
| `docs/prd/07-mitra-po-pemeliharaan.md` FR-14, BR-39–42, BR-47; AD-12, DD-11, NFR-05 | Token diterbitkan per sesi kerja; satu PO bisa punya beberapa sesi kerja berurutan (pekerjaan sebagian dilanjutkan) |

**Keputusan pemilik:** token per **sesi kerja**. Kata-kata PRD-10 ±baris 55 diperbaiki ("diubah 24 Okt 2026"). Lingkup token tetap hanya PO dari sesinya (X-01, NFR-05).

---

## C40 — Fase Pembangunan Portal Vendor

**Tingkat:** Minor · **Ditemukan:** 24 Oktober 2026, perencanaan Fase 6 · **Status:** **Closed -- keputusan pemilik 24 Oktober 2026**

| Sumber | Pernyataan |
| ------ | ---------- |
| `docs/design/UI_BLUEPRINT.md` §0.3 | Sumber teks Portal Vendor "dijawab sebelum Fase 7 membangun Portal Vendor" |
| `docs/ROADMAP.md` §11 (6.8 Vendor Session, 6.9 Vendor Work Execution, 6.10 Vendor Status Proposal) | Portal Vendor dibangun di Fase 6; Fase 7 adalah Audit & Stock Opname |

**Keputusan pemilik:** Portal Vendor di Fase 6. Teks Blueprint §0.3 dikoreksi. Sumber teks: **opsi A**, tetap `lang/id/` lewat prop portal sendiri; ADR-0010 diperluas lewat catatan di ADR-0013 (G-201; ADR-0013 ditulis di checkpoint 6.7-dok).

---

## C41 — Skema Pembayaran PO Lawan Layar SCR-G13

**Tingkat:** Minor · **Ditemukan:** 24 Oktober 2026, perencanaan Fase 6 · **Status:** **Closed -- keputusan pemilik 24 Oktober 2026**

| Sumber | Pernyataan |
| ------ | ---------- |
| `docs/architecture/database-schema.md` §5.2 | `purchase_orders` hanya menyimpan `payment_status` dan `invoice_path` |
| `docs/design/UI_BLUEPRINT.md` SCR-G13 dan `docs/prd/07-mitra-po-pemeliharaan.md` FR-13 (H-38) | Layar mencatat nominal, tanggal, dan riwayat pembayaran; status Belum Dibayar, Dibayar Sebagian, Lunas |

**Keputusan pemilik (G-196):** tabel pembayaran hanya-tambah (tanggal, nominal, berkas); `payment_status` dihitung dari jumlah bayar dibanding total PO. Pemilik 24 Oktober 2026: sementara ikut ini; kolom/skema pembayaran dan biaya boleh disesuaikan di checkpoint testing 6.12 (**temuan untuk fase testing**). Kelebihan bayar dan satu atau banyak invoice belum dijawab (pertanyaan terbuka ROADMAP §20D); konfirmasi Bendahara ditunggu dan tidak memblokir.

---

## C42 — Jadwal Pemeliharaan: Jenis Pekerjaan (ROADMAP Lawan MRD)

**Tingkat:** Minor · **Ditemukan:** 25 Oktober 2026, perencanaan 6.2a (issue #204) · **Status:** **Closed -- keputusan pemilik 25 Oktober 2026**

| Sumber | Pernyataan |
| ------ | ---------- |
| `docs/ROADMAP.md` §20D baris 6.2 dan P4 (sebelum koreksi) | Pendaftaran pemakaian Jenis Pekerjaan di `EloquentAssetUsageProvider::sources()` dikerjakan di 6.2, bersama Jadwal Pemeliharaan |
| MRD v9.5 DD-47 dan `docs/architecture/database-schema.md` | `asset_maintenance_schedules` hanya memuat interval, basis, `last_maintained_at`, `next_due_at`; tidak ada Jenis Pekerjaan |

**Keputusan pemilik (G-215 butir 1, "semua sesuai saran"):** jadwal TIDAK memuat Jenis Pekerjaan; pemakaian Jenis Pekerjaan didaftarkan di 6.3 (`asset_maintenances` pemakai pertamanya). Baris 6.2 dan P4 dikoreksi.

---

## C43 — Master Jenis Pekerjaan Tanpa ID Layar

**Tingkat:** Minor · **Ditemukan:** 25 Oktober 2026, perencanaan 6.2a (issue #204) · **Status:** **Closed -- keputusan pemilik 25 Oktober 2026**

| Sumber | Pernyataan |
| ------ | ---------- |
| `docs/ROADMAP.md` §20D 6.2 (K-3/C14) | Master Jenis Pekerjaan dikerjakan di 6.2 lewat `MasterDataCatalog` |
| `docs/design/UI_BLUEPRINT.md` | Tidak ada ID layar untuk Master Jenis Pekerjaan |

**Keputusan pemilik (G-215 butir 3):** layarnya diberi ID SCR-L16 dan dikerjakan di 6.2b (bukan 6.2a). Teks Blueprint diselaraskan di 6.2b. **Blueprint diselaraskan 26 Oktober 2026 (checkpoint 6.2b, issue #208, G-229):** SCR-L16 ditambahkan di pohon §3, tabel Grup L §5, matriks §7, prioritas §8, dan jejak §9 (FR "--", BR "BR-06").

---

## C44 — Penulis Penonaktifan Jadwal Saat Hibah (ROADMAP Lawan Penulis Tunggal)

**Tingkat:** Minor · **Ditemukan:** 26 Oktober 2026, perencanaan 6.2d (issue #216) · **Status:** **Closed -- keputusan pemilik 26 Oktober 2026**

| Sumber | Pernyataan |
| ------ | ---------- |
| `docs/ROADMAP.md` §20D baris 6.2d (tabel ringkasan kolom "Penulis tunggal" dan tabel utama, sebelum koreksi) | Penulisnya penulis hibah Fase 5 (`InterTenantGrantor`, `AssetStatusChanger::markGrantedInterTenant`) |
| `CLAUDE.md` dan ROADMAP G-217 | `MaintenanceScheduleEditor` adalah satu-satunya penulis definisi Jadwal Pemeliharaan; jadwal tidak berubah otomatis saat status aset berubah |

**Keputusan pemilik (C44 = pilihan A, G-232):** penulisnya `MaintenanceScheduleEditor::deactivateForGrant()`; `InterTenantGrantor::closeAtOrigin()` hanya memanggil ("hook" = tempat memanggil). Kolom "Penulis tunggal" baris 6.2d dikoreksi, dan kalimat G-217 serta docblock editor diberi pengecualian hibah (G-227).

---

## C45 — Catatan Pemeliharaan: Menahan Buang Jenis Pekerjaan? (Aturan "Riwayat Tidak Menahan Buang" Lawan Pendaftaran Pemakai)

**Tingkat:** Minor · **Ditemukan:** 26 Oktober 2026, perencanaan 6.3a (issue #220) · **Status:** **Closed -- keputusan pemilik 26 Oktober 2026**

| Sumber | Pernyataan |
| ------ | ---------- |
| `docs/ROADMAP.md` G-46 dan G-73 | Riwayat dan draf tidak menahan buang master (kunci asing ke master dikecualikan dari `sources()` bila sekadar riwayat; contoh `asset_transfers.master_transfer_reason_id`) |
| `docs/ROADMAP.md` G-49, G-215 butir 1, dan P4; `UsageSourceCoverageTest` | Pemakai pertama Jenis Pekerjaan adalah `asset_maintenances` dan wajib didaftarkan di `EloquentAssetUsageProvider::sources()`; tanpa itu `LogicException` / tes cakupan merah |

`asset_maintenances` adalah riwayat hanya-tambah (BR-20) sekaligus satu-satunya pemakai Jenis Pekerjaan, sehingga dua aturan itu menjawab berbeda: dikecualikan sebagai riwayat (G-46/G-73) atau didaftarkan sebagai pemakai (G-49/P4).

**Keputusan pemilik (K1 = A, G-241):** DAFTARKAN. Catatan pemeliharaan menahan buang Jenis Pekerjaan (BR-08, BR-09; yang bisa hanya dinonaktifkan) dan menambah angka "Jml. Pemakaian" SCR-L16; `UsageSourceCoverageTest` memeriksa himpunan kunci asing 6.3a ke master TEPAT satu (`asset_maintenances.master_work_type_id`) dan terdaftar. (Alasan rinci pemilik tidak tercatat selain pilihan A.) Aturan G-46/G-73 tetap berlaku untuk riwayat lain.

---

## C46 — Urutan Prioritas Dokumen: CLAUDE.md Lawan INDEX.md (dan Posisi Keputusan ROADMAP)

**Tingkat:** Minor · **Ditemukan:** 26 Oktober 2026, review checkpoint 6.3a (issue #220) · **Status:** **OPEN** (tidak diputuskan; menunggu pemilik)

| Sumber | Pernyataan |
| ------ | ---------- |
| `CLAUDE.md` "Peta Dokumentasi" (Aturan penting) | Bila dokumen turunan berbeda dengan dokumen sumber, **MRD v9.5 yang berlaku**, kecuali ada ADR berstatus Accepted yang secara eksplisit menggantikan bagian itu; urutan lengkap dirujuk ke `docs/INDEX.md` §Source of Truth Priority |
| `docs/INDEX.md` §Source of Truth Priority | Urutan: (1) Accepted ADR, (2) Current PRD, (3) Dashboard Block Mapping, (4) UI/UX Blueprint, (5) Architecture Overview, (6) Design Foundation, (7) Design History, (8) **Archived Master Requirement** (MRD) -- yaitu PRD di atas MRD |
| `docs/ROADMAP.md` (butir G berlabel KEPUTUSAN PEMILIK) | Keputusan pemilik tercatat di ROADMAP (mis. G-197 menunda kapitalisasi BR-150 yang tertulis di MRD dan PRD-08); **ROADMAP tidak disebut di kedua urutan di atas** |

Akibat nyata: BR-150/DD-35 (kapitalisasi biaya pemeliharaan) di MRD v9.5 dan PRD-08 berbeda dengan G-197 (ditunda ke Fase 9); menurut `CLAUDE.md` MRD yang menang, menurut `INDEX.md` PRD dan keputusan di atas MRD, dan tidak satu pun menyebut tempat keputusan ROADMAP. **TIDAK diputuskan di sini.** Bahan keputusan pemilik: apakah keputusan pemilik di ROADMAP berdiri sendiri di atas semuanya, dan apakah satu urutan saja (rujukan tunggal) dipakai di kedua berkas. Dirujuk dari ROADMAP §6 "Utang dari 6.3a" butir (f).

_(Catatan 6 November 2026, 6.7-dok: [ADR-0013](adr/0013-akses-vendor.md) berstatus Accepted dan secara eksplisit menggantikan DD-38 dan mekanisme idle-timeout BR-153 MRD v9.5, sehingga untuk DUA butir itu tidak ada lagi pertentangan prioritas (ADR menang menurut kedua urutan). C46 TETAP OPEN untuk soal prioritas dokumen secara umum, termasuk BR-150/G-197.)_

## C47 — Kode Layar SCR-A10: Catatan Perubahan Lawan Konfirmasi Kata Sandi

**Tingkat:** Minor · **Ditemukan:** 5 November 2026, checkpoint H.1 (issue #255) · **Status:** **OPEN** (tidak diputuskan; menunggu pemilik)

| Sumber | Pernyataan |
| ------ | ---------- |
| Keputusan pemilik 5 November 2026 (ROADMAP G-300) | Halaman Catatan Perubahan tur uji disebut **SCR-A10** |
| `docs/design/UI_BLUEPRINT.md` §5, §7, §9, §10 | **SCR-A10 = Konfirmasi Kata Sandi** (`password_confirm`, ADR-0008), sudah dipakai di inventaris layar, matriks akses, state, dan keterlacakan FR-21 |

Dua layar berbeda tidak boleh berbagi satu kode layar. H.1 TIDAK menambah baris layar baru di Blueprint dan TIDAK memutuskan kodenya; ADR-0014 butir 11 mencatat kode "belum ditetapkan". Bahan keputusan: pakai kode baru berikutnya yang bebas di Grup A (usul **SCR-A11**), ditetapkan bersama pemilik di H.3 sebelum layar digambar di FigCraft dan dibangun. Tidak memblokir H.1 (tidak ada layar yang dibangun).

## C48 — Kirim Hasil Sesi (SCR-H06): Menutup Sesi atau Tidak (Lawan BR-153, G-199, BR-47)

**Tingkat:** Minor · **Ditemukan:** 6 November 2026, perencanaan 6.7-dok (issue #259) · **Status:** **Closed -- keputusan pemilik 5-6 November 2026 (Q2 = B)**

| Sumber | Pernyataan |
| ------ | ---------- |
| `docs/prd/07-mitra-po-pemeliharaan.md` BR-153; ROADMAP G-199 butir 6; UI Blueprint SCR-H07 | Penyebab penutupan sesi hanya tiga: petugas, otomatis, PO dibatalkan; Kirim Hasil Sesi tidak disebut sebagai penutup |
| PRD-07 FR-14 dan BR-47; UI Blueprint SCR-H06 | Vendor "kirim data" lalu aset yang belum selesai "dilanjutkan di sesi kerja berikutnya"; tidak jelas apakah Kirim menutup sesi yang sama |

**Keputusan pemilik:** tombol Kirim Hasil Sesi **MENUTUP sesi** dengan penyebab baru `dikirim` (nilai keempat `closed_reason`); hasil kiriman beku, sesi tidak dapat dibuka ulang, sisa pekerjaan = sesi BARU ([ADR-0013](adr/0013-akses-vendor.md) butir 6). Mengamandemen G-199 butir 6 dan teks SCR-H07 (varian "sesi sudah dikirim"); BR-153 dan BR-47 diberi catatan di PRD-07, SCR-H06/H07/UF-08/UF-09 diamandemen di UI Blueprint.

## C49 — Pemicu Terbit -> Dalam Pengerjaan (FR-13/UF-08 Lawan Baris 6.8 ROADMAP)

**Tingkat:** Minor · **Ditemukan:** 6 November 2026, perencanaan 6.7-dok (issue #259) · **Status:** **Closed -- keputusan pemilik 5-6 November 2026 (Q1 = A)**

| Sumber | Pernyataan |
| ------ | ---------- |
| `docs/prd/07-mitra-po-pemeliharaan.md` FR-13; UI Blueprint UF-08 dan SCR-G06 | Dalam Pengerjaan = "vendor sudah memulai sesi kerja pertama" / "vendor memulai sesi pertama" |
| `docs/ROADMAP.md` §20D baris 6.8 | "kirim -> crosscheck sistem -> Terbit -> Dalam Pengerjaan otomatis" (pemicu = Kirim) |

Tiga pemicu yang mungkin: vendor masuk lewat tautan, vendor menekan Mulai pada aset pertama, atau vendor menekan Kirim.

**Keputusan pemilik:** PO menjadi Dalam Pengerjaan saat vendor menekan **Mulai pada aset pertama**, bukan saat masuk dan bukan saat Kirim ([ADR-0013](adr/0013-akses-vendor.md) butir 19); sama dengan hari pertama pengerjaan (`first_work_at`). FR-13, SCR-G06, dan UF-08 diperjelas; baris 6.8 ROADMAP dikoreksi. Transisinya berjalan di inti `PurchaseOrderLifecycle` dengan varian aktor sistem (T-4, dikerjakan di 6.8).

## C50 — Mitra Berubah Peran atau Nonaktif Selagi Sesi Kerja Berjalan (Lawan G-212 dan PRD-07 FR-11)

**Tingkat:** Minor · **Ditemukan:** 6 November 2026, perencanaan 6.7-dok (issue #259) · **Status:** **Closed -- keputusan pemilik 5-6 November 2026 (Q9 = A)**

| Sumber | Pernyataan |
| ------ | ---------- |
| `docs/prd/07-mitra-po-pemeliharaan.md` FR-11 (±baris 22) | "Hanya Mitra berperan VENDOR yang memperoleh sesi kerja & token akses" (tanpa menyebut sesi yang sudah berjalan) |
| ROADMAP G-212 | Buang Mitra ditahan lewat `UsageSource`; ganti peran tidak memengaruhi PO lama |

**Keputusan pemilik:** Mitra yang tidak lagi berperan Vendor atau Keduanya, dinonaktifkan, atau dibuang **menolak sesi BARU**, tetapi **sesi yang sedang berjalan tetap** (tidak ditutup otomatis) ([ADR-0013](adr/0013-akses-vendor.md) butir 1). PRD-07 baris ±22 diberi klarifikasi.

---

## C51 — Admin Lawan Daftar Tindak Lanjut dan Usulan Status di Tugas Saya dan Dashboard (Lawan PRD-10 baris ±90 dan ±93, Blueprint baris ±908)

**Tingkat:** Minor · **Ditemukan:** 17 November 2026, perencanaan 6.10 (issue #299) · **Status:** **OPEN -- keputusan sementara Q-E3 = A (pemilik, 17 November 2026); keputusan akhir Fase 10**

| Sumber | Pernyataan |
| ------ | ---------- |
| `docs/prd/10-*.md` baris ±90 dan ±93, UI Blueprint baris ±908 | Daftar Tindak Lanjut dan keputusan usulan status vendor: hanya Inventaris; Admin "–" (Admin tidak memegang `maintenance.followup.manage`) |
| `TaskComposer::ROLE_CATEGORIES` (keputusan 2.12) dan `DashboardComposer::level1()` | Memberi Admin kategori `follow_up` dan `vendor_proposal` (data fixture, G-209) |

**Keputusan sementara (Q-E3 = A):** `href` baris `follow_up` di Tugas Saya = null bila pengguna tidak memegang `maintenance.followup.manage` (baris fixture tetap tampil, tanpa tautan mati; **DITERAPKAN di 6.10b** lewat `TasksController::CATEGORY_GATES` dengan Policy `viewAny`, G-342; status tetap OPEN). **Saran B untuk Fase 10** (saat dashboard memakai data asli): buang `follow_up` dari kategori Admin. Opsi C (beri Admin kapabilitas, seed 58 / 184) tidak disarankan. Dicatat di ROADMAP G-340.

---

## C52 — ADR-0006 (MySQL 8.4) Lawan Server Produksi Hostinger (MariaDB 11.8)

**Tingkat:** Sedang · **Ditemukan:** 1 Desember 2026, perencanaan CI/CD (issue #323) · **Status:** **CLOSED -- ditutup ADR-0015 (Accepted 2 Desember 2026)**

| Sumber | Pernyataan |
| ------ | ---------- |
| ADR-0006 | Mesin basis data MySQL Server 8.4; seluruh bukti kunci dan konkurensi memakai MySQL |
| Hostinger Business (dukungan resmi, hasil cek pemilik 1 Desember 2026) | Hanya MariaDB 11.8.9, `innodb_snapshot_isolation = ON` global yang tidak dapat diubah pelanggan |

**Penyelesaian:** MariaDB 11.8.x diizinkan untuk produksi dengan syarat di ADR-0015; MySQL 8.4 tetap acuan. Dibuktikan lewat job CI `concurrency (MariaDB 11.8)`.

**Amandemen 10 Desember 2026 (issue #339, G-364):** host menaikkan server ke MariaDB 12.3.4; versi yang diizinkan kini 12.3.x (11.8 dilepas) dan job CI menjadi `concurrency (MariaDB 12.3)`. Status konflik tetap CLOSED; rinci di amandemen ADR-0015.

## Yang TIDAK Bertentangan

Bagian berikut konsisten di seluruh dokumen dan aman dipakai sebagai dasar begitu C1–C6 selesai.

| Topik                     | Isi                                                                                                                                                               | Dasar                                      |
| ------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------ |
| Tenant aktif              | Satu sesi = satu tenant aktif; seluruh query di-scope; pindah tenant = aksi sadar dengan konfirmasi, selalu mendarat di Dashboard tenant baru                     | BR-167, FR-21 tahap 4–5, K-01, N-02        |
| Agregasi lintas tenant    | Tidak pernah ada dashboard/laporan agregat lintas tenant                                                                                                          | BR-167, K-02, N-03                         |
| Indikator tenant          | Wajib tampil di semua screen, termasuk ponsel tersempit dan saat loading                                                                                          | K-03, RP-04, S-05                          |
| Sumber hak akses          | Hanya dari baris eksplisit `user_tenant_roles`; tanpa pewarisan hierarki                                                                                          | BR-59, BR-167                              |
| Semantik ✓ / L / —        | ✓ = screen + aksi dirender · L = dirender, aksi mutasi **tidak dirender** · — = screen & menu tidak dirender, URL langsung berakhir di SCR-A06                    | UIB §7, AC-07, K-04                        |
| Wewenang vs aturan bisnis | Terhalang wewenang = tidak dirender sama sekali. Terhalang aturan bisnis = dirender nonaktif **beserta alasannya**                                                | S-01, ST-P4                                |
| Warning vs error          | Warning tidak pernah memblokir; error selalu memblokir; bentuk visual wajib berbeda                                                                               | S-03, BR-178                               |
| Tiga kanal penanda        | Kanal 1 badge padat (tepat satu) · Kanal 2 chip outline + ikon (nol atau banyak) · Kanal 3 pita lebar halaman (nol atau satu) — bentuk berbeda, bukan hanya warna | K-06, FR-20, UIB §4.4                      |
| Warna badge status        | Dikelompokkan menurut 3 penanda perilaku (`dihitung_aset_aktif`, `wajib_diaudit`, `mengunci_transaksi`), bukan menurut nama status                                | BR-165, DD-46                              |
| Warna tenant              | Hanya untuk identitas tenant — indikator, kartu pemilih tenant, pita cetak. Tidak pernah untuk tombol, status, atau chart                                         | K-03                                       |
| Skema MRD Section 7.3     | Bukan rujukan (masih v2.0). Section 7.1–7.2 yang berlaku                                                                                                          | Architecture Overview, `DESIGN_HISTORY` §2 |
| Screen yang di-defer      | Seluruh Group C dan setelahnya                                                                                                                                    | `docs/INDEX.md`                            |

---

## Opsi Penyelesaian

| Opsi                                                                     | Kelebihan                                                                                                              | Kekurangan                                                                                                                                                                                                           | Saran                                                                                                                                                                  |
| ------------------------------------------------------------------------ | ---------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **A. Pulihkan keempat file ADR yang hilang, lalu jalankan ulang gate**   | Menutup C1, C2, C4, C5, C9 sekaligus — ADR adalah puncak precedence, sisanya mengikuti                                 | Perlu menemukan berkas aslinya; effort belum diketahui                                                                                                                                                               | **Lakukan lebih dulu.** Bila berkas masih ada di lingkungan design tool yang disebut `DESIGN_HISTORY` §9, menyalinnya ke `docs/adr/` menyelesaikan sebagian besar gate |
| **B. Tulis ulang keempat ADR dari `DESIGN_HISTORY` §6**                  | §6 mencatat setiap keputusan lengkap dengan alasan dan konsekuensinya — cukup untuk rekonstruksi; cepat membuka blokir | Dokumen peringkat 6 dipromosikan ke peringkat 1; detail bisa hilang; histori pembalikan ADR-002 wajib ikut dipertahankan                                                                                             | Cadangan yang wajar bila berkas asli hilang — tapi **perlu persetujuan eksplisit**, karena artinya meratifikasi ulang single-DB dan one-role-per-tenant                |
| **C. Ganti nama / nomor ADR yang ada sekarang**                          | Menghilangkan tabrakan nomor 0001 dengan murah                                                                         | Kosmetik saja — tidak menjawab single vs multi DB, dan C3/C5/C6 tetap terbuka                                                                                                                                        | Lakukan, tapi hanya **bersama** A atau B. Sekalian putuskan apakah isi central-db-write-gateway masih relevan di bawah single-DB (sebagian besar tidak)                |
| **D. Samakan urutan precedence di satu tempat (C6)**                     | Murah; mencegah sesi berikutnya sampai ke kesimpulan berbeda dari berkas yang sama                                     | Perlu keputusan: MRD v9.5 atau ADR yang menang                                                                                                                                                                       | Lakukan. Pilih satu urutan, lalu samakan bunyinya di `CLAUDE.md`, `docs/prd/README.md`, dan `docs/INDEX.md`                                                            |
| **E. Perbarui Architecture Overview (C3, Q-06)**                         | AD-04…AD-08 dan AD-01/Axios berhenti terbaca sebagai arsitektur berjalan                                               | Menyentuh konvensi traceability MRD — butuh catatan perubahan, bukan edit diam-diam                                                                                                                                  | Lakukan setelah A/B, dalam bentuk seksi deviasi bertanda v9.6, bukan dengan menghapus nomor AD                                                                         |
| **F. Lanjut Phase 2 apa adanya**                                         | Cepat mulai                                                                                                            | Memaksa pemilihan single vs multi DB dan satu vs banyak role — itu mengarang arsitektur, dilarang `DESIGN_HISTORY` §11 dan project instructions. Skema migrasi dan `AbilityResolver` besar kemungkinan dibuang ulang | **Jangan**                                                                                                                                                             |
| **G. Jawab C7 & C8 (dashboard Romo/Sekretariat, pemetaan blok ke role)** | Menutup celah terakhir SCR-B01 yang memang in-scope                                                                    | Butuh keputusan produk, bukan pencarian dokumen                                                                                                                                                                      | Perlu sebelum SCR-B01 dibangun, tapi bukan syarat membuka gate — A/B yang blocking                                                                                     |

---

## Keputusan yang Ditunggu

| #   | Pertanyaan                                                                                                                   | Menutup |
| --- | ---------------------------------------------------------------------------------------------------------------------------- | ------- |
| 1   | Single database dengan kolom `tenant_id`, atau database terpisah per tenant?                                                 | C2, C3  |
| 2   | Satu role per user per tenant (`UNIQUE(user_id, tenant_id)`), atau banyak role dengan union abilities?                       | C4      |
| 3   | Inertia (tanpa Axios) atau Axios? TypeScript, Tailwind v4, Vite, Pest, Vitest, Laravel Boost — masuk stack resmi atau tidak? | C5      |
| 4   | Urutan precedence mana yang berlaku: `INDEX.md` (ADR dulu, MRD terakhir) atau `CLAUDE.md` (MRD menang)?                      | C6      |
| 5   | Keempat ADR: dipulihkan dari berkas asli, atau ditulis ulang dari `DESIGN_HISTORY` §6?                                       | C1, C9  |
| 6   | Komposisi dashboard Romo & Sekretariat                                                                                       | C7      |
| 7   | Pemetaan blok FR-18 ke role — ditetapkan resmi atau tetap sebagai inferensi bertanda?                                        | C8      |
| 8   | SCR-A04 & SCR-A05: masuk Phase 2, atau menu profil ditiadakan sementara?                                                     | C10     |

---

_Dokumen ini dihasilkan oleh context validation gate 28 Agustus 2026. Tidak ada berkas lain yang dibuat, diubah, atau dihapus._
