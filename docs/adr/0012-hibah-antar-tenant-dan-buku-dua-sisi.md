# ADR-0012: Hibah Antar Tenant sebagai Aset Baru, dan Buku Perpindahan Dua Sisi

- **Status**: Accepted (disetujui pemilik proyek 12 Oktober 2026)
- **Terkait**: ADR-0001 (ditegaskan; satu butir Konsekuensinya digantikan), BR-144–146, BR-154, BR-155, BR-175, BR-167, DD-32, DD-50, C30, D-04, G-88–G-91
- **Sumber**: Keputusan pemilik proyek 12 Oktober 2026 atas C30 (`docs/CONTEXT_VALIDATION_CONFLICTS.md`), pada checkpoint 5.5-dok (issue #170)

## Context

[ADR-0001](0001-single-database-tenant-isolation.md) §Consequences menyatakan Pinjam/Hibah
Antar Tenant (BR-175/DD-50) "terpenuhi by construction", karena hibah cukup mengubah
`tenant_id` pada baris aset yang sama. PRD-05 (FR-10, BR-144–146, §Terima Hibah di
Tenant Tujuan) dan SCR-F13 menuntut hal lain: aset asal tetap di tenant asal sebagai
arsip berstatus "Dihibahkan", sedangkan tenant tujuan menerbitkan **nomor baru** yang
tertaut ke nomor lama. Keduanya tidak dapat sekaligus benar (C30): satu baris yang
berpindah tenant tidak dapat bernomor baru, dan tidak dapat sekaligus menjadi arsip di
tenant asal.

DD-50 menyimpan ruangan asal/tujuan Buku Perpindahan sebagai teks, dengan alasan
"agar buku tetap terbaca meski salah satu tenant DB tidak terjangkau". Alasan
multi-database itu tidak berlaku lagi di bawah ADR-0001 (Isu D-04,
`docs/architecture/database-schema.md` §7).

## Decision

| # | Hal | Keputusan |
| - | --- | --- |
| 1 | Arsitektur | Keputusan ADR-0001 **ditegaskan**: satu database, isolasi lewat `tenant_id` dan query scope |
| 2 | Hibah antar tenant | Hibah = **aset baru di tenant tujuan**. Nomor baru diterbitkan penomoran tenant tujuan; nomor lama ditautkan lewat `assets.origin_asset_number` (DD-32). Baris aset asal **tidak pernah berganti `tenant_id`**; ia tetap di tenant asal sebagai arsip berstatus Dihibahkan. Mengubah `tenant_id` pada baris aset yang sama (opsi B) **ditolak** |
| 3 | Penggantian butir ADR-0001 | Butir Konsekuensi ADR-0001 tentang BR-175/DD-50 ("update `tenant_id` pada baris yang sama") **digantikan** ADR ini. Butir lain ADR-0001 tidak berubah |
| 4 | Bentuk Buku | Buku Perpindahan Antar Tenant (`inter_tenant_transfers`) adalah **tabel transaksi dua sisi**: satu catatan menyangkut tenant asal dan tenant tujuan. Ruangan disimpan sebagai **teks cuplikan saat kejadian** (`from_room_text`, `to_room_text`), ditambah kolom id per sisi (`from_asset_id`, `to_asset_id`, `to_draft_id`) dan `item_description`. Alasan memakai teks berubah dari "ketahanan lintas database" menjadi "jejak resmi yang tidak ikut berubah bila ruangan diganti nama atau dibuang". Anjuran D-04 untuk mengganti teks dengan FK **ditolak**. `to_draft_id` **tanpa kunci asing**: `AssetFinalizer` menghapus permanen baris draft saat finalisasi, dan kunci asing RESTRICT akan menggagalkannya |
| 5 | Isolasi dua sisi | Catatan Buku hanya terlihat oleh tenant aktif yang menjadi asal atau tujuannya, lewat global scope **seketat `TenantScope`** (melempar galat bila tidak ada tenant aktif). Tidak memakai `TenantContext::runWithout()`. Tiap tenant melihat sisinya sendiri (PRD-05 §Status Tertahan); tidak ada angka gabungan lintas tenant (BR-167). Tenant tujuan boleh melihat baris Pinjam sebatas **cuplikan** (nomor aset, uraian, kode tenant lawan), **tanpa tautan ke aset**; BR-145 tetap berlaku: tenant tujuan tidak membuka data aset |
| 6 | Bukan data induk bersama | Buku bukan tabel data induk bersama. Pembatasan "hanya ditulis Admin" (`docs/architecture/overview.md` §Data Ownership) **tidak berlaku** untuk Buku. Buku ditulis hanya oleh **satu pintu penulis**, sebagai akibat tindakan pemegang kapabilitas peminjaman/hibah |
| 7 | "Tertahan" | Tampilan **turunan**, bukan nilai status yang disimpan. Untuk Pinjam: Tertahan hanya bila Buku dan peminjaman tidak cocok (mis. Buku masih Berjalan padahal peminjaman sudah ditutup); **keterlambatan bukan Tertahan**. Rumus untuk Hibah ditulis di checkpoint 5.6a/5.6b. Butir ini **menggantikan bunyi BR-175/DD-50** (MRD v9.5 baris ±851 dan ±2709) bahwa Tertahan adalah nilai status; untuk Pinjam, frasa "belum dijalankan" tidak berlaku bagi peminjaman yang masih berjalan. Sepola catatan "Menyimpang dari DD-29" di G-85 |
| 8 | Langkah Pinjam | Diajukan dan Berjalan ditulis **bersama** saat peminjaman dicatat; Dikembalikan dan Selesai ditulis **bersama** saat pengembalian, dalam **transaksi database yang sama** dengan pencatatan pinjam/pengembalian. Jenis "Pengembalian Pinjam" di DD-50 **tidak** menjadi jenis tersendiri: pengembalian adalah langkah pada catatan Pinjam yang sama |
| 9 | Peminjaman lama | Peminjaman Internal yang masih terbuka sebelum Buku lahir **diisi mundur**, sehingga riwayatnya utuh (G-140 butir 12) |
| 10 | Nomor perpindahan | Per tenant asal per tahun, mis. `SY-BP-2026-0001`, dengan penghitung. Format dan penghitung **disetujui pemilik 12 Oktober 2026**. Rincian teknis adalah **default arsitek** (G-153, G-161): nama tabel penghitung `inter_tenant_transfer_counters`, UNIQUE (`tenant_id`, `year`), pola `AssetNumberIssuer` (`prepare()` di luar transaksi, lalu `lockForUpdate`); tahun nomor diambil dari **tanggal pencatatan**, bukan `loan_date` (default arsitek baru; relevan untuk pinjam mundur dan backfill) |

**Dasar butir 5 dan 6.** Keduanya adalah turunan ADR-0001 §Consequences (query tanpa tenant wajib melempar galat) dan butir persetujuan ADR yang dibaca dan disetujui pemilik 12 Oktober 2026 (mekanisme isolasi dua sisi; status Buku sebagai transaksi dua sisi).

## Alternatif yang ditolak

| Alternatif | Alasan ditolak |
| --- | --- |
| Opsi B: hibah = ubah `tenant_id` pada baris aset yang sama (bunyi lama ADR-0001) | Melanggar PRD-05 (nomor baru di tujuan, asal sebagai arsip "Dihibahkan"), BR-61, BR-12, BR-145, PRD-02, dan SCR-F13; riwayat aset ikut berpindah padahal PRD-05 menyatakan riwayat tetap di asal |
| Ruangan Buku sebagai FK ke `locations` (anjuran D-04) | Ruangan dapat diganti nama atau dibuang; jejak resmi harus tetap terbaca seperti saat kejadian. Ruangan milik tenant lain juga tidak boleh terbaca lewat relasi |
| Buku sebagai tabel data induk bersama yang hanya ditulis Admin | Buku adalah akibat tindakan pemindahan/peminjaman/hibah oleh pemegang kapabilitasnya, bukan data master (butir 6) |
| "Pengembalian Pinjam" sebagai jenis catatan tersendiri (DD-50) | Memecah satu peminjaman menjadi dua catatan yang harus dicocokkan; langkah pada catatan yang sama lebih sederhana (butir 8) |
| Kunci asing `to_draft_id` | `AssetFinalizer` menghapus permanen baris draft; RESTRICT menggagalkan finalisasi (butir 4) |

## Consequences

- Riwayat aset asal **tidak disalin** ke aset baru. Komponen, Item Anak Tipe A, dan foto
  juga tidak ikut (G-95).
- `assets.acquisition_source` perlu nilai `hibah_antar_tenant` (checkpoint 5.6b, G-81).
- Tenant tujuan Pinjam tetap tidak membuka data aset (BR-145).
- Bertambah **satu jalur scope baru** yang wajib diuji isolasinya: tenant ketiga tidak
  melihat apa pun; tanpa tenant aktif melempar galat; relasi ke aset sisi lain tidak
  terbaca.
- **Nilai, tanggal perolehan, dan umur ekonomis aset hibah.** Pemilik memilih "salin dari
  asal dan lanjutkan umur sisa". **Rincian belum diputuskan**: apakah yang disalin nilai
  perolehan atau nilai buku, dan bagaimana umur sisa dihitung. Ini aturan uang dan wajib
  dijawab pemilik/Bendahara **sebelum checkpoint 5.6b** (G-97). Pelaksana tidak boleh
  mengisinya sendiri.
  _(Diputuskan sementara 12 Okt 2026, lihat Klarifikasi butir d.)_
- Bentrok dokumen yang tersisa sebelum 5.6a (saat status Dihibahkan dipasang dan status
  akhir catatan hibah yang dibatalkan) dicatat di
  `docs/CONTEXT_VALIDATION_CONFLICTS.md`, bukan diputuskan di ADR ini.
  _(Ditutup 12 Okt 2026: C33 dan C35 Closed, lihat Klarifikasi butir a dan b.)_

## Klarifikasi 12 Oktober 2026 (tahap kedua)

Keputusan pemilik proyek 12 Oktober 2026 (issue #174, ROADMAP §20C G-168). **Tidak mengubah
keputusan inti** (butir 1 sampai 10 di atas tetap berlaku, kecuali butir 5 yang diperluas
pemilik, lihat butir c); selebihnya hanya melengkapi hal yang semula terbuka.

| # | Hal | Klarifikasi |
| - | --- | --- |
| a | Status akhir "Dibatalkan" (menutup C35, G-92) | Catatan Buku hibah yang dibatalkan mendapat status akhir **"Dibatalkan"** (ditambahkan ke daftar status Buku bersama `diajukan`, `ditutup_di_asal`, `terbit_di_tujuan`, `selesai`; enum `InterTenantTransferStatus` sudah ada sejak 5.5a, kasus `Dibatalkan` ditambah di 5.6a; status disimpan sebagai string, tanpa migrasi). Tetap terlihat di **kedua** tenant sebagai riwayat; kondisi "Dalam Proses Hibah Antar Tenant" **dilepas otomatis**; alasan dan pelaku wajib dicatat. Batal hanya sebelum status Dihibahkan terpasang (G-92) |
| b | Masa kondisi "Dalam Proses" (menutup C33, G-93) | Berlaku **sampai Selesai**, bukan berhenti saat Dihibahkan terpasang. Status Dihibahkan tetap dipasang saat BA final diunggah, sehingga setelah BA final aset asal berstatus Dihibahkan DAN masih berkondisi Dalam Proses sampai tujuan menerima (Terbit di Tujuan -> Selesai). PRD-02 ±baris 76 dan UF-07 ±baris 713 hanya perlu disesuaikan pada waktu status Dihibahkan; isinya belum diubah (utang sinkron dokumen) |
| c | Keterlihatan tenant tujuan (menyesuaikan butir 5, C34) | Selain cuplikan (nomor aset, uraian, kode tenant lawan), tenant tujuan BOLEH melihat **status Buku, nomor perpindahan, dan tanggal langkah** pada baris Pinjam. Daftar putih tetap: TIDAK ada `from_room_text`, `note`, `from_asset_id`, `asset_loan_id`, nama pelaku; tanpa tautan ke aset (BR-145 tetap) |
| d | Kebijakan nilai aset hibah (G-97) | **Sementara opsi A**: salin nilai perolehan asli, tanggal perolehan asli, dan umur ekonomis asli dari aset asal; umur sisa dihitung (**tanggal yang dipakai -- unggah BA final, Ditutup di Asal, atau tanggal terima -- tidak dijawab dokumen; ditentukan bersama pemilik/Bendahara di 5.6b**); berlaku untuk nilai buku akuntansi DAN pajak. _Default arsitek (belum dikonfirmasi pemilik):_ nilai buku saat hibah disimpan sebagai catatan pembanding, dan tempat penyimpanannya. Keputusan pemilik yang sah hanya: opsi A sementara (nilai perolehan, tanggal perolehan, dan umur ekonomis asli disalin) + dapat diganti ke B lewat satu kebijakan konfigurasi. **Dapat diganti ke opsi B** (nilai buku saat hibah menjadi nilai perolehan baru, tanggal perolehan = tanggal terima, umur ekonomis = sisa umur) tanpa migrasi dan tanpa mengubah pemanggil, lewat satu `GiftValuationPolicy` (`original_cost` \| `book_value`), satu kunci konfigurasi (env `GIFT_VALUATION_POLICY`, default `original_cost`), dan satu resolver tunggal `GiftValuationResolver`. Nama kelas/kunci = default arsitek (belum dikonfirmasi pemilik), ditentukan di 5.6b. "Tanpa mengubah pemanggil" berarti kode pemanggil tidak berubah, BUKAN berlaku surut; apakah ganti kebijakan berlaku surut dan apakah kebijakan dicatat per aset belum dijawab (G-168 butir 5). Konfirmasi akhir Bendahara ditunggu, tidak memblokir |
| e | Pinjam ke Peminjam Internal dengan tenant sasaran nonaktif | **Ditolak**; pengembalian tetap selalu boleh (G-86). Diterapkan di 5.5b. Ini keputusan jalur catat pinjam, bukan perubahan bentuk Buku |

## Klarifikasi 12 Oktober 2026 (tahap ketiga)

Keputusan pemilik proyek 12 Oktober 2026 (checkpoint 5.6, issue #178; ROADMAP §20C G-171). Bagian yang berasal dari rancangan arsitek, bukan dari pemilik, diberi label "default arsitek, belum dikonfirmasi pemilik" dan dirinci di G-172 sampai G-174. **Tidak mengubah keputusan inti** (butir 1 sampai 10 dan Klarifikasi tahap kedua tetap berlaku); hanya melengkapi hal yang semula terbuka.

| # | Hal | Klarifikasi |
| - | --- | --- |
| f | Rumus "Tertahan" Hibah (melengkapi butir 7; menutup C37) | Tertahan Hibah = status `ditutup_di_asal` DAN draf penerima terbuka (`to_draft_id` terisi) DAN belum `selesai`. Tampilan turunan, tidak disimpan; rumus ditulis sebagai kode satu tempat di tahap berikutnya |
| g | Aset yang boleh dihibahkan | Aset berstatus Dihapus, Nonaktif (Diganti), atau Dalam Proses Penghapusan TIDAK boleh dihibahkan. Aset yang sedang dipinjam juga tidak (G-76). Aset dalam PO aktif ditolak lewat kontrak kondisi transaksi (default arsitek, belum dikonfirmasi pemilik, G-173). Hibah ke tenant tujuan nonaktif ditolak saat diajukan; bila tenant dinonaktifkan sesudah Ditutup di Asal, hibah menunggu (keduanya keputusan pemilik, G-171). Tenant tujuan yang menjadi nonaktif ANTARA Diajukan dan BA final: BA final ditolak (default arsitek, belum dikonfirmasi pemilik, G-174 butir 3; pertanyaan terbuka untuk pemilik) |
| h | Perilaku selama Diajukan | Aset bebas dipindah dan diedit selama Diajukan. Larangan dicek ULANG dan ruangan serta uraian diperbarui saat BA final diunggah (jadi `from_room_text` dan `item_description` boleh diubah sisi asal pada langkah itu). Batal hanya selama Diajukan (butir a Klarifikasi tahap kedua) |
| i | Penjaga dua sisi per jenis | Pemilik langkah per sisi: Pinjam seluruhnya sisi asal. Hibah: `diajukan`, `ditutup_di_asal`, `dibatalkan` ditulis tenant ASAL; `terbit_di_tujuan` dan `selesai` ditulis tenant TUJUAN. Induk dan potret nilai hanya dibuat tenant asal. Tenant tujuan mengubah induk hanya pada status (ke `selesai`) dan kolom hasil Terima Hibah (default arsitek, belum dikonfirmasi pemilik, G-172). Peta transisi Hibah: diajukan -> ditutup_di_asal \| dibatalkan; ditutup_di_asal -> selesai; terminal: selesai, dibatalkan. Ini MENGGANTIKAN penjaga lama "asal harus tenant aktif" yang berlaku seragam untuk semua tabel dua sisi (utang S1), tanpa melonggarkan isolasi: tenant ketiga tetap tidak melihat apa pun, tanpa tenant aktif tetap melempar galat |
| j | Potret nilai (default arsitek, belum dikonfirmasi pemilik, G-172) | Nilai yang dibutuhkan Terima Hibah dibawa lewat tabel hanya-tambah `inter_tenant_grant_valuations` yang ditulis tenant asal saat BA final dan dibaca tujuan lewat scope dua sisi (tujuan tidak membuka `assets` asal, BR-145). Kebijakan nilai (opsi A sementara, B dapat diaktifkan) tetap seperti butir d Klarifikasi tahap kedua |

## Do not reopen
Sama dengan ADR-0001: keputusan ini eksplisit dan final untuk fase saat ini. Bila
requirement lain tampak bertentangan dengannya, **laporkan sebagai konflik**
(lihat pola `docs/CONTEXT_VALIDATION_CONFLICTS.md`) — jangan mengubah arsitektur
secara diam-diam.

## Referensi

- [ADR-0001](0001-single-database-tenant-isolation.md) — ditegaskan; §Klarifikasi 12 Oktober 2026
- `docs/CONTEXT_VALIDATION_CONFLICTS.md` C30 dan C31–C34
- `docs/architecture/database-schema.md` §5.6 dan §7 D-04 — bentuk tabel (rencana 5.5a)
- `docs/prd/05-pemindahan-aset.md` §Pemindahan Antar Tenant, §Terima Hibah, §Status Tertahan
- `docs/ROADMAP.md` §20C G-88 sampai G-99 dan butir G-152 dst. (keputusan 5.5)
