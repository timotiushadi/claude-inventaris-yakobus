# Rencana checkpoint 6.8 (disetujui pemilik 11 November 2026)

**STATUS:** rencana final, sudah disetujui pemilik. Status resmi tetap dibaca dari `docs/ROADMAP.md` §20D. Draf disusun `arsitek-opus` dari `main` 170031a. 6.8a: issue #279, branch `feat/279-vendor-work-core`; DIMERGE 12 November 2026 sebagai PR #280, fab28b8.

## 0. Keputusan pemilik (11 November 2026)

| No | Keputusan |
|---|---|
| Q-6.8-1 = A | Pekerjaan vendor disimpan di tabel BARU `vendor_work_items` (satu baris per baris PO; kolom isi-sekali lewat `unlocking()`) dan `vendor_work_photos` (hanya-tambah). `asset_maintenances` TIDAK disentuh dan AppendOnly-nya utuh. Menampilkan kerja vendor di Riwayat Pemeliharaan diputuskan di 6.11. |
| Q-6.8-2 = B | Foto: maksimal 10 foto sebelum + 10 sesudah per baris kerja. Selesai mensyaratkan minimal 1 + 1. Foto TIDAK dapat dihapus atau diganti. PRD-07 FR-14 (±:92) dan UI Blueprint SCR-H04 (±:513) diberi catatan perubahan di PR dokumen 6.8 (menutup bentrok "1 foto" lawan DA-13-14). |
| Q-6.8-3 = A | HEIC ditolak server dengan pesan jelas (`photo_heic`). Klien SELALU meng-encode ulang foto ke JPEG sebelum unggah (HEIC yang dapat diurai peramban otomatis ikut berubah). Tanpa Imagick/libheif. |
| Q-6.8-4 = A | Crosscheck di 6.8 hanya ringkasan baca-saja di respons Kirim (fungsi murni `VendorWorkCrosscheck`, tidak disimpan, tanpa transisi). Transisi Selesai, layar G14, Draft Konfirmasi, dan tampilan foto vendor untuk petugas tetap di 6.11. |
| Q-6.8-5 = A | Tiga PR: **6.8a** inti tulis vendor (tingkat A), **6.8b** server Portal (tingkat A), **6.8c** layar Portal (tingkat B). |
| Q-6.8-6 = default | Saat Selesai: `work_note` opsional (maks 2000), centang "Tidak dapat diperbaiki" (`is_unrepairable`), `urgent_note` WAJIB bila dicentang (maks 2000). Tanpa Jenis Pekerjaan dan tanpa biaya (biaya vendor = `total_price` baris PO, G-197, 6.11). Jam = waktu server. Kirim ditolak `nothing_to_submit` bila sesi itu belum menyelesaikan satu aset pun. |
| Q-6.8-7 = default | Tombol Mulai hanya di H04, dan H04 untuk aset yang belum mulai dicapai lewat H03 (pindai atau ketik nomor). H02 hanya menaut ke H04 untuk aset yang sudah berjalan atau selesai. |
| Q-6.8-8 = setuju | M111 ditulis ulang menjadi M116 dengan penulis sungguhan; `tests/Support/VendorStartOrderProbe.php` DIHAPUS. |
| DA-6.8-1..11 | Berlaku (daftar di §9). |
| Tafsiran ADR-0013 butir 18 | "Urutan lengkap `transitionLocked`" = POSISI kunci, bukan kewajiban mengunci semua. Tulisan vendor tidak mengunci Mitra (Q9) maupun status aset (tidak masuk himpunan aktif). Bila kelak dikunci, posisinya tetap: aset -> Mitra -> PO -> baris PO -> status aset -> sesi. |

Lingkup layar 6.8: SCR-H02, H03, H04 (Mulai DAN Selesai), H06. **SCR-H05 (usulan status) milik 6.9** (ROADMAP.md:2123).

**TIDAK TERMASUK:** H05/usulan status (6.9); Tindak Lanjut (6.10); transisi Selesai/Ditutup, G14, Draft Konfirmasi, pembayaran, biaya vendor (6.11); kapitalisasi BR-150; layar petugas untuk foto vendor; pustaka QR baru; tur/`data-tour` (ADR-0013 butir 12); notifikasi (DA-13-15). Seed tetap 58 / 183.

## 1. Ringkasan

1. Tulisan vendor (Mulai, Foto, Selesai) melewati satu penulis, `VendorWorkRecorder`, dengan urutan kunci aset -> PO -> baris PO -> baris kerja -> sesi (PALING AKHIR, lewat kunci utama). Sesudah sesi dikunci, tiga hal diperiksa ulang: sesi terbuka/belum habis, `token_hash` sama dengan cookie, dan status PO ∈ {Terbit, Dalam Pengerjaan}.
2. Mulai pertama pada PO Terbit memicu `PurchaseOrderLifecycle::markInProgressByWorkSession()`: tanpa User, tanpa revisi dari klien, event `actor_user_id` NULL + `work_session_id`, `updated_by` NULL. Lalu `WorkSessionManager::recordFirstWork()` dipanggil sekali.
3. Kode tulis transisi di Lifecycle diekstrak ke `persistTransition()` dan dipakai bersama. Karena itu M89-M101 WAJIB dijalankan ulang (T-4).
4. Kirim = jalur penutupan: hanya sesi yang dikunci, `closeLocked(dikirim)`, dan ringkasan crosscheck ikut di respons.
5. Foto di-encode ulang di server (GD, orientasi EXIF diterapkan dulu, keluaran JPEG mutu 85), sehingga EXIF/GPS hilang. Disk privat sendiri, disajikan lewat controller portal. Batas 16 MP. Tanpa job antrean.
6. Semua tulisan Portal lewat `fetch` JSON + `X-Portal-Xsrf`, dengan validasi manual. `ConcurrencyFailure` dijawab 409; 413/419/429/403 dijawab JSON.

## 2. Temuan dan risiko yang dibawa

- **Nilai hosting terukur (11 November 2026):** `memory_limit` 512M, `upload_max_filesize` 2M, `post_max_size` 8M, `max_execution_time` 30, `max_file_uploads` tidak diketahui, PHP 8.2 (BLOCKER DEPLOY: aplikasi menuntut ^8.3). Batas foto 10 MB (DA-13-14) tidak dapat tercapai; batas server 4096 KB (jaring pengaman; `post_max_size` harus > `upload_max_filesize` karena overhead multipart), klien selalu mengecilkan ke JPEG 1600 px. PHP produksi 8.4.27 dengan gd (JPEG/PNG/WebP), exif, fileinfo (dikonfirmasi pemilik).

- **M4 (wajib):** Terbitkan Ulang hanya mengunci sesi, jadi bisa terjadi di antara middleware dan kunci tulisan vendor. Karena itu tulisan vendor WAJIB memeriksa ulang `token_hash` sesudah sesi dikunci (M120).
- **M6 (risiko, tidak dikerjakan):** `resources/js/lib/qr-detector.ts` hanya `BarcodeDetector`; Safari iOS kemungkinan tanpa dukungan, sehingga vendor iPhone hanya bisa mengetik nomor. Dibuktikan di U6.8. Pustaka QR = dependensi baru dan butuh keputusan terpisah.
- **M7 (risiko):** batas unggah dan `memory_limit` hosting produksi belum diketahui (lokal 2G/2G/20 file). Mitigasi: kompresi klien 1600 px, batas piksel server, satu foto per permintaan. Diukur di U6.8.16.
- **m1:** `app/Http/Middleware/Portal/ValidatePortalSession.php:115` menulis daftar status sendiri. Diganti `WorkSessionManager::statusAllowsSessions()` di 6.8b (B14).
- **m2:** `PortalErrorRenderer` meneruskan `ValidationException`/JSON ke penangan bawaan (G-317 butir 11). Portal menangani validasi sendiri; ada penjaga statis.
- **m3:** `compressImage()` mengembalikan berkas asli (beserta EXIF) bila tidak lebih kecil. Pembuangan EXIF WAJIB di server; klien 6.8c memakai opsi `alwaysReencode`.
- **m4:** `ScanCodeResolver::resolve()` mencari aset di seluruh tenant. Portal hanya memakai pengenal pola murni yang dipisah (`classify()`), lalu mencari DI ANTARA baris PO sesi (ADR-0013 butir 3).
- **m5:** G-307 "job antrean membawa `tenant_id`" tidak berlaku karena tanpa antrean (DA-6.8-3).
- **m6:** catatan baris PO dan `problem_description` tidak dikirim ke vendor (DA-6.8-4).
- **m7:** Kirim terkunci selama ada aset berjalan, termasuk dari sesi sebelumnya (Blueprint :1249). Sesuai Q2/BR-47.
- Risiko diterima: foto ganda karena coba ulang di jaringan buruk (dibatasi kuota 10, DA-6.8-5); sidik token di log `QueryException` (G-313, tidak bertambah); antrean InnoDB tidak FIFO (test MySQL 5x).

## 3. Rencana 6.8a: inti tulis vendor (TINGKAT A; review Opus tengah + akhir; MySQL wajib)

### 3.1 Migrasi

**`2026_11_1x_010001_create_vendor_work_items_table`**

| Kolom | Tipe | Catatan |
|---|---|---|
| `id` | uuid PK | `HasUuids` |
| `tenant_id` | FK `tenants` RESTRICT | sama dengan tenant PO/aset/sesi |
| `purchase_order_id` | FK `purchase_orders` RESTRICT | salinan untuk pelingkupan |
| `purchase_order_item_id` | FK `purchase_order_items` RESTRICT | satu baris kerja per baris PO, lanjut lintas sesi (G-202) |
| `asset_id` | FK `assets` RESTRICT | salinan dari baris PO |
| `started_at` | TIMESTAMP NOT NULL | waktu server saat Mulai |
| `started_work_session_id` | FK `work_sessions` RESTRICT NOT NULL | pelaku Mulai |
| `finished_at` | TIMESTAMP NULL | isi-sekali |
| `finished_work_session_id` | FK `work_sessions` RESTRICT NULL | isi-sekali |
| `work_note` | TEXT NULL | isi-sekali saat Selesai |
| `is_unrepairable` | BOOLEAN default false | isi-sekali saat Selesai |
| `urgent_note` | TEXT NULL | wajib bila `is_unrepairable` |
| `created_at`, `updated_at` | TIMESTAMP | |

Indeks bernama eksplisit:
- `vwi_item_unique (purchase_order_item_id)` UNIQUE;
- `vwi_po_finished_idx (purchase_order_id, finished_at)`;
- `vwi_tenant_asset_idx (tenant_id, asset_id)`;
- `vwi_started_ws_idx (started_work_session_id)`, `vwi_finished_ws_idx (finished_work_session_id)`. Keduanya dibuat SEBELUM FK.
- DITAMBAH review tengah (11 November 2026): `vwi_asset_idx (asset_id)`, dibuat sebelum FK (agar MySQL tidak membuat indeks implisit `vendor_work_items_asset_id_foreign`).

`down()` = `dropIfExists`. Catat di `database-schema.md` bahwa `vwi_item_unique` dan `vwi_po_finished_idx` menjadi indeks FK. Bila kelak dibuang sendiri, wajib memakai pola `2026_10_09_020001` (galat 1553). FK `purchase_order_items.purchase_order_id` CASCADE tidak bentrok: baris kerja hanya ada pada PO Terbit+ yang barisnya beku, dan RESTRICT menahan penghapusan.

**`2026_11_1x_010002_create_vendor_work_photos_table`**

Kolom:
- `id` uuid7;
- `tenant_id` FK;
- `vendor_work_item_id` FK RESTRICT;
- `work_session_id` FK RESTRICT;
- `kind` VARCHAR(10) (`before`|`after`);
- `path` VARCHAR(255);
- `byte_size` INT UNSIGNED;
- `created_at` (tanpa `updated_at`).

Indeks `vwp_item_kind_idx (vendor_work_item_id, kind)`, `vwp_ws_idx (work_session_id)`, dan (ditambah review tengah) `vwp_tenant_idx (tenant_id)` sebelum FK. Hanya-tambah (`AppendOnly`); tanpa hapus/ganti (Q-6.8-2).

### 3.2 Kelas baru

- `App\Models\VendorWorkItem`:
  - `BelongsToTenant`, `HasUuids`, PHPDoc `@property` lengkap;
  - kolom definisi tak berubah; `finished_at`, `finished_work_session_id`, `work_note`, `is_unrepairable`, `urgent_note` hanya di dalam `VendorWorkItem::unlocking()` dan DIISI SEKALI;
  - hapus ditolak; builder `VendorWorkItemBuilder` menolak update/delete massal;
  - hook `creating` mencocokkan tenant dengan PO, aset, dan sesi (pola `AssetMaintenance`; membandingkan, tidak mengadopsi).
- `App\Models\VendorWorkPhoto`: `AppendOnly`, `BelongsToTenant`, `HasUuids` (uuid7).
- Factory untuk keduanya. Pembuatan data uji untuk jalur bisnis tetap lewat recorder.
- `App\Support\VendorWork\VendorWorkRecorder`: SATU-SATUNYA penulis kedua tabel. Pintu publik `start()`, `addPhoto()`, `finish()`, dipanggil sebagai transaksi TERLUAR (syarat docblock). Kegagalan konkurensi diserahkan ke pemanggil.
- `App\Support\VendorWork\VendorPhotoFiles`:
  - `disk()` dari `config('inventory.vendor_photo_disk')` (default `local`); menolak keras disk bernama `public` atau `visibility = public` (pola DA-8);
  - `reencode(UploadedFile): string` (berkas sementara JPEG). Langkahnya:
    - jenis menurut ISI berkas (JPEG/PNG/WebP); HEIC/HEIF -> `photo_heic`; lainnya -> `photo_type`; WebP animasi -> `photo_type`;
    - `getimagesize` dulu, lebar x tinggi > `max_pixels` (16 MP) -> `photo_pixels`;
    - JPEG: terapkan Orientation EXIF;
    - `imagejpeg` mutu 85 (semua metadata hilang).
  - `store()` ke jalur `vendor-work/{tenant}/{po}/{item}/{uuid7}-{kind}.jpg`; `belongsToItem()`; `exists()`; `delete()`.
- `App\Support\VendorWork\VendorWorkCrosscheck::summarize(...)`: murni. Hasilnya `items_total`, `finished_total`, `finished_in_session`, `in_progress`, `not_started`, `unrepairable_count`, `incomplete` (nomor aset tanpa minimal 1+1 foto), `matches_po`. Dipakai ulang 6.11.
- `App\Exceptions\VendorWorkException` dengan alasan `already_started`, `already_finished`, `not_started`, `photos_incomplete`, `photo_limit`, `work_in_progress`, `nothing_to_submit`, `session_ended`, `not_in_po`, `po_changed`, `photo_type`, `photo_heic`, `photo_pixels`.
- `App\Support\WorkSessions\WorkSessionSubmitResult` (hasil `submit()`).

### 3.3 Perubahan kelas lama

- `PurchaseOrderLifecycle`:
  - ekstrak `protected persistTransition(PurchaseOrder $order, PurchaseOrderStatus $from, PurchaseOrderStatus $to, ?User $by, ?string $note, ?string $workSessionId, ?string $signedPath)`, dipakai `transitionLocked()`. Perilakunya identik (langkah 9: status, revisi +1, `updated_by`, event).
  - Metode publik BARU `markInProgressByWorkSession(PurchaseOrder $lockedOrder, WorkSession $lockedSession): PurchaseOrder`. Syaratnya:
    - wajib di dalam transaksi;
    - `TenantContext` = tenant PO, selain itu `LogicException`;
    - PO dikunci ulang lewat kunci utama (tanpa efek bila sudah dipegang);
    - hanya Terbit -> Dalam Pengerjaan (selain itu `transition_not_allowed`);
    - klaim tidak disentuh (antar status aktif);
    - `updated_by` = NULL, revisi +1, SATU event `actor_user_id` NULL + `work_session_id`.
  - Satu-satunya pemanggil: `VendorWorkRecorder` (K10).
- `WorkSessionManager`: metode BARU `submit(WorkSession $session, #[SensitiveParameter] string $presentedHash, CarbonInterface $now): WorkSessionSubmitResult` (urutan di §3.4). Tanpa tipe event baru: `closed` + `dikirim` (DA-6.8-9).
- `ScanCodeResolver`: pengenal pola diekstrak ke `public static classify(string $code)` (murni, tanpa query, normalisasi sama); `resolve()` memakainya dan perilakunya sama.
- `config/inventory.php`: `vendor_photo_disk`, `vendor_photo.max_kb` = 4096 (env `VENDOR_PHOTO_MAX_KB`; hosting DomaiNesia diubah pemilik 11 November 2026: `upload_max_filesize` 4M, `post_max_size` 8M; semula 2M, `memory_limit` 512M, `max_execution_time` 30, PHP 8.2 terpasang tetapi aplikasi menuntut ^8.3), `vendor_photo.max_per_kind` = 10, `vendor_photo.min_per_kind_to_finish` = 1, `vendor_photo.max_pixels` = 16000000, `vendor_work.note_max` = 2000.
- `tests/Support/VendorStartOrderProbe.php`: DIHAPUS (Q-6.8-8), dan M111 diganti M116.

### 3.4 Urutan kunci (diagram)

Semua jalur: id dibaca TANPA kunci di luar transaksi; kunci per id terurut huruf kecil `SORT_STRING`; sesi dikunci TERAKHIR lewat kunci utama. Sebelum INSERT baris ber-FK ke `work_sessions`, sesi sudah dikunci EKSKLUSIF (aturan K-1).

```
MULAI  start(sessionId, presentedHash, assetNumber, now)
 [luar trx] id semua baris PO + aset PO; id baris PO sasaran (dicari lewat nomor aset DI ANTARA baris PO itu, kalau tidak not_in_po); id baris kerja sasaran
 BEGIN
  1 SEMUA aset PO        EKS, terurut   <- pernyataan pertama (DA-6.8-10)
  2 PO                   EKS kunci utama -> himpunan aset sama, kalau tidak po_changed
  3 SEMUA baris PO       EKS kunci utama, terurut
  4 baris kerja sasaran  EKS kunci utama, bila ada -> sudah mulai = already_started; sudah selesai = already_finished
  5 sesi                 EKS kunci utama -> milik PO ini, closed_at NULL, belum habis (WorkSessionTiming), hash_equals(token_hash), status PO ∈ {Terbit, DP}
                         gagal = session_ended, rollback tanpa tulis
  6 tulis: [PO Terbit] Lifecycle::markInProgressByWorkSession -> WorkSessionManager::recordFirstWork (sekali) -> INSERT baris kerja
 COMMIT;  UNIQUE vwi_item_unique dilanggar -> ditangkap DI LUAR trx = already_started

FOTO   addPhoto(sessionId, presentedHash, assetNumber, kind, UploadedFile, now)
 [luar trx] reencode + simpan berkas; id aset/baris PO/baris kerja sasaran
 BEGIN aset sasaran EKS -> PO EKS -> baris PO sasaran EKS -> baris kerja EKS -> sesi EKS
       -> periksa ulang sesi/hash/status PO; baris berjalan (belum mulai = not_started, selesai = already_finished)
       -> COUNT(kind) lewat bacaan biasa SESUDAH kunci baris kerja; >= 10 = photo_limit
       -> INSERT foto
 COMMIT; ditolak/gagal apa pun = berkas dibuang DI DALAM pintu (pola issueWithUpload)

SELESAI finish(sessionId, presentedHash, assetNumber, data, now)
 urutan sama dengan FOTO; syarat: baris berjalan, >= 1 foto before DAN >= 1 after (photos_incomplete),
 urgent_note wajib bila is_unrepairable; tulis kolom isi-sekali di unlocking()

KIRIM  WorkSessionManager::submit(session, presentedHash, now)
 BEGIN sesi EKS kunci utama (pernyataan pertama) -> hash_equals; tertutup = ended;
       lewat batas = closeLocked(otomatis), COMMIT, lalu ended (pola Q-2)
       -> status PO dibaca TANPA kunci (tidak diizinkan = ended)
       -> baris kerja PO dibaca dengan bacaan biasa SESUDAH kunci sesi (snapshot dibentuk sesudah kunci, pelajaran M66b)
       -> ada baris berjalan (sesi mana pun) = work_in_progress; nol baris selesai oleh sesi ini = nothing_to_submit
       -> closeLocked(Dikirim) -> ringkasan dari snapshot yang sama
 COMMIT
```

Mengapa bebas siklus: semua tulisan vendor dan Batal PO bertemu lebih dulu di kunci aset. Sesi selalu dikunci terakhir. Penutupan (Tutup, Terbitkan Ulang, Kirim, otomatis) hanya memegang sesi. Sesi yang lewat batas saat tulisan vendor: ditolak tanpa menulis; penutupan `otomatis` ditulis middleware pada permintaan berikutnya.

## 4. Rencana 6.8b: server Portal (TINGKAT A; review Opus tengah + akhir)

### 4.1 Rute

Semua di `routes/portal.php`, grup `portal.session`, ber-`throttle:portal-page`. POST wajib `X-Portal-Xsrf` + `Accept: application/json`; tanpa `Accept` JSON -> 406 JSON (DA-6.8-11).

| Metode jalur | Nama | Jawaban |
|---|---|---|
| GET `portal` | `portal.entry` (H01) | `can_enter` true; tautan ke `portal/pekerjaan` |
| GET `portal/pekerjaan` | `portal.work.index` (H02) | Inertia `portal/work-list` |
| GET `portal/pindai` | `portal.scan` (H03) | Inertia `portal/scan` |
| POST `portal/pindai` | `portal.scan.resolve` | 200 `{result:'in_po', asset_number}` / `{result:'not_in_po'}` / `{result:'not_asset_code'}`. Satu status; `not_in_po` identik untuk aset PO lain, tenant lain, dan fiktif; kode tidak dipantulkan; `not_asset_code` tanpa query |
| GET `portal/aset/{assetNumber}` | `portal.work.show` (H04) | Inertia `portal/work-item`; di luar PO = halaman 404 portal yang sama |
| POST `portal/aset/{assetNumber}/mulai` | `portal.work.start` | 200 `{result:'started'}` |
| POST `portal/aset/{assetNumber}/foto` | `portal.work.photo` | multipart `{kind, photo}`; 201 `{result:'stored', photo:{id, kind}}` |
| POST `portal/aset/{assetNumber}/selesai` | `portal.work.finish` | `{work_note?, is_unrepairable, urgent_note?}`; 200 `{result:'finished'}` |
| GET `portal/aset/{assetNumber}/foto/{photo}` | `portal.work.photo.show` | JPEG `inline`, `nosniff`, `private, no-store`, CSP `sandbox`; 404 seragam |
| GET `portal/kirim` | `portal.submit.show` (H06) | Inertia `portal/submit` |
| POST `portal/kirim` | `portal.submit` | 200 `{result:'submitted', crosscheck:{...}}` |

Grup `portal.session` tanpa `SubstituteBindings`, jadi semua pencarian dikerjakan manual di dalam TenantScope DAN dibatasi `purchase_order_id` sesi.

### 4.2 Kontrak galat JSON

Bentuk badan `{reason, errors?}`. Klien memetakan `reason`/kode ke teks `portal.*` dan TIDAK memakai `message` server.

- 422 `invalid` + `errors:{field:[kode]}`. Kode: `required`, `too_long`, `photo_type`, `photo_heic`, `photo_too_large`, `photo_pixels`.
- 409: alasan bisnis §3.2 + `concurrency_retry`.
- 403 `session_ended`, tanpa varian. Ini jawaban cabang JSON baru di `ValidatePortalSession` dan penolakan sesudah kunci. Klien memuat ulang untuk melihat varian H07.
- 404 `not_in_po`.
- 406 non-JSON.
- 413 / 419 / 429 dalam JSON.

Validasi memakai `Validator::make` MANUAL; tanpa FormRequest, `validate(`, maupun `ValidationException`. `UPLOAD_ERR_INI_SIZE`/`FORM_SIZE` -> `photo_too_large`. Tulisan dibungkus `ConcurrencyFailure::attempt()` dengan konteks HANYA id (tanpa hash/token) -> 409 `concurrency_retry`.

### 4.3 Payload berdaftar putih

Array literal di `app/Support/Portal/`:
- `PortalWorkListPayload` (H02): `{po_number, subject, counts:{total, not_started, in_progress, finished}, items:[{asset_number, name, brand, model, room, state}]}`.
- `PortalWorkItemPayload` (H04): `{asset_number, name, brand, model, room, state, started_at, finished_at, work_note, is_unrepairable, urgent_note, can:{start, upload, finish}, photos:{before:[{id, url}], after:[{id, url}]}, limits:{max_per_kind, min_per_kind_to_finish, max_kb}}`.
- `PortalSubmitPayload` (H06): `{po_number, counts, in_progress:[asset_number], can_submit, blocked_reason}`.

Isi `room` = nomor + nama Ruangan saja. DILARANG ikut: id PO/aset/baris/tenant, nama/kode tenant, harga, catatan baris PO, `problem_description`, SPK, pelaku internal, `token_hash`, Mitra (Mitra hanya di H01). Jumlah kueri tetap, tidak tumbuh dengan jumlah baris.

### 4.4 Perubahan lain

- `ValidatePortalSession`: cabang 403 JSON untuk `expectsJson()`; daftar status diganti `WorkSessionManager::statusAllowsSessions()` (m1).
- `PortalEntryPayload`: `can_enter`.
- `lang/id/portal.php`: kunci galat dan teks H02-H06 (grup `portal` saja; paritas H8).

## 5. Rencana 6.8c: layar Portal (TINGKAT B; review akhir)

- Halaman `resources/js/portal/pages/portal/{work-list,scan,work-item,submit}.tsx`; tombol Masuk di `entry.tsx` aktif.
- `resources/js/portal/portal-http.ts`: `fetch` + `X-Portal-Xsrf` dari cookie `portal_xsrf` + `Accept: application/json` + `AbortController`. 403 -> muat ulang untuk H07. Pemetaan `reason` ke `portal.*`.
- `portal-qr-camera.tsx` memakai `@/lib/qr-detector`, teks dari grup `portal`. Izin ditolak -> isian manual.
- Komponen foto: `compressImage(file, { alwaysReencode: true })` (opsi baru; pemanggil aplikasi tidak berubah) sehingga SELALU JPEG. `accept="image/jpeg,image/png,image/webp"` tanpa `capture`. Indikator mengunggah. HEIC yang tak terbaca -> pesan `photo_heic`.
- H04: tombol Selesai nonaktif beralasan (`aria-disabled` + alasan terlihat) sampai Mulai + 1/1 foto. URGENT membuka isian wajib.
- H06: dialog konfirmasi "sesi akan ditutup"; hasil crosscheck hanya di state lokal (bukan `history.state`/storage).
- Daftar izin `portal-static.test.ts` ditambah `@/lib/qr-detector`, `@/lib/compress-image` (+ `lucide-react` bila dipakai; `@/lib/format` hanya bila terbukti tanpa impor aplikasi).
- Tanpa `dangerouslySetInnerHTML`; tanpa `new Date('YYYY-MM-DD')`.

Dokumen di PR masing-masing:
- ROADMAP §20D (baris 6.8a/b/c, G-325 dst.) dan §6;
- CLAUDE.md (konvensi `VendorWorkRecorder`, urutan kunci vendor, `VendorPhotoFiles`, kontrak JSON portal, varian Lifecycle);
- `database-schema.md` §5.2 + ERD `docs/architecture/database-schema.mmd` (baris `work_sessions ||--o{ asset_maintenances : "record"` diganti `vendor_work_items` dan `vendor_work_photos`);
- UI Blueprint H02/H03/H04/H06 (amandemen; H04 = 10+10, minimal 1+1, tanpa hapus; H05 tetap 6.9);
- PRD-07 FR-14 (catatan perubahan Q-6.8-2);
- U6.8 di `docs/handoff/2026-11-10-uji-asap-fase-6.md`;
- frame FigCraft (sesi utama).

ADR-0013 TIDAK diubah.

## 6. Katalog test

Konvensi: setiap test dibuktikan merah lewat mutasi lokal (tidak di-commit, dicatat di PR). `--fail-on-warning`. Test MySQL memakai `#[Group('mysql')]` + `RequiresMySqlTestDatabase` + `withoutVite()`; test balapan dijalankan 5x berturut-turut.

### 6.1 6.8a: Pest SQLite (`tests/Feature/VendorWork/`)

| No | Data awal | Hasil konkret | Mencegah | Lulus palsu yang dihindari / mutasi |
|---|---|---|---|---|
| A1 skema | migrate | himpunan kolom PERSIS §3.1 untuk kedua tabel; nama indeks; naik-turun-naik | kolom hilang | bandingkan himpunan persis / buang satu kolom -> merah |
| A2 Mulai pertama | PO Terbit 3 aset, sesi terbuka | satu baris kerja (`started_work_session_id` = sesi); PO `dalam_pengerjaan`, revisi +1; SATU event `terbit->dalam_pengerjaan` dengan `actor_user_id` NULL dan `work_session_id` = sesi; `purchase_orders.updated_by` NULL; `first_work_at` = `$now` | transisi tanpa jejak vendor | baca dari DB, bukan model kembalian / actor diisi pengguna -> merah |
| A3 Mulai kedua (aset lain) | PO sudah DP | tanpa event baru, revisi tetap, `first_work_at` tetap | event/revisi ganda | nilai awal dibekukan di variabel |
| A4 Mulai ulang aset sama | baris berjalan | `already_started`; tetap satu baris | baris ganda | buang pemeriksaan -> A5 menangkap |
| A5 UNIQUE lapis akhir | subkelas test melompati pencarian baris kerja | `already_started` dari tangkapan UNIQUE DI LUAR trx | salah tangkap | pelanggaran UNIQUE lain tetap dilempar |
| A6 sesi ditutup sesudah middleware | `WorkSessionManager::close` sesudah visit | `session_ended`; nol baris; PO tetap Terbit | tulis pada sesi tertutup | tutup lewat manager, bukan `DB::table` |
| A7 token diterbitkan ulang | `reissueLink` sesudah visit | `session_ended`; nol tulisan | celah M4 | buang `hash_equals` sesudah kunci -> merah |
| A8 sesi lewat batas | jangkar hari 59 lawan 60 (WIB) | 59 sukses; 60 `session_ended`, rollback, tanpa `first_work_at` | tulis di luar batas | tanggal kalender nyata |
| A9 PO tidak diizinkan | Selesai/Dibatalkan lewat `PurchaseOrderLifecycleProbe`/pintu resmi | `session_ended` | menulis pada PO non-aktif | jangan `statusOnlyForMapTests()` |
| A10 aset di luar PO | aset PO lain (tenant sama), aset tenant lain, nomor fiktif | ketiganya `not_in_po` identik; nol tulisan | oracle | bandingkan seluruh isi pengecualian |
| A11 Selesai syarat foto | 0 foto; hanya before; 1+1 | `photos_incomplete`, `photos_incomplete`, sukses (`finished_work_session_id` = sesi) | Selesai tanpa foto | foto lewat recorder, bukan factory |
| A12 URGENT | centang tanpa catatan; centang + catatan; tanpa centang + catatan | `invalid/required`; sukses; `urgent_note` disimpan NULL | URGENT kosong | himpunan kunci galat persis |
| A13 isi-sekali | `finish` dua kali; ubah `finished_at` langsung; `update()` massal; `delete()` | `already_finished`; pengecualian model; pengecualian builder; ditolak | koreksi diam-diam | keempat jalur diuji |
| A14 kuota foto | 10 foto before | ke-11 `photo_limit`; berkas yatim 0 di disk; after tetap boleh 10 | disk penuh | `Storage::fake`, hitung berkas |
| A15 EXIF dibuang | JPEG fixture ber-APP1 GPS + Orientation=6, dirakit di test | KONTROL POSITIF: `exif_read_data(input)` memuat GPS; hasil tanpa EXIF/GPS, JPEG, lebar/tinggi tertukar | GPS bocor | tanpa kontrol positif, fixture tanpa EXIF lulus palsu |
| A16 tipe berkas | PNG, WebP, GIF, PDF bernama .jpg, HEIC, WebP animasi, > 16 MP | PNG/WebP -> .jpg tersimpan; GIF/PDF/animasi `photo_type`; HEIC `photo_heic`; besar `photo_pixels` | polyglot/bom | tipe dari ISI berkas |
| A17 disk publik | `vendor_photo_disk=public` | pengecualian keras sebelum menulis | URL publik | pola test DA-8 |
| A18 Kirim | 1 selesai, 0 berjalan | `closed_reason` `dikirim`, `closed_by` NULL, slot NULL, event `closed`/`dikirim`; ringkasan persis | slot tidak dikosongkan | assert slot NULL |
| A19 Kirim ditolak | baris berjalan dari SESI SEBELUMNYA; nol selesai di sesi ini | `work_in_progress`; `nothing_to_submit`; sesi tetap terbuka | Kirim prematur | baris dari sesi sebelumnya wajib ada |
| A20 sesi lanjutan | sesi 1 Mulai lalu ditutup petugas; sesi 2 dibuka | sesi 2: Mulai = `already_started`; foto + Selesai sukses dengan `finished_work_session_id` = sesi 2; `first_work_at` sesi 2 tetap NULL (DA-13-3) | baris kedua per item | |
| A21 varian Lifecycle | konteks tenant lain; di luar trx; PO DP; PO Draft | `LogicException`; `notInTransaction`; `transition_not_allowed` (dua kali) | transisi liar | |
| A22 revisi isi lembar | PO Terbit, lalu Mulai vendor | `PurchaseOrderPrintPayload::contentRevision()` sama sebelum dan sesudah | rusaknya invarian 1 transisi = +1 revisi + 1 event | lupa menulis event -> merah |
| A23 isolasi tenant | baris kerja/foto tenant B | tak terlihat di konteks A; `creating` dengan tenant tak cocok ditolak | kebocoran | kontrol positif: terlihat di konteks B |
| A24 crosscheck murni | 0, sebagian, semua selesai, URGENT, foto kurang | larik persis per kasus | salah hitung | data provider tanpa argumen berlebih |
| A25 Detail PO sesudah Mulai vendor | PO DP oleh vendor | halaman Detail PO 200, payload tanpa galat null-actor | regresi layar petugas | |

Penjaga statis 6.8a:
- **K7** `VendorWorkSingleWriterGuardTest`: hanya `VendorWorkRecorder` yang menulis `vendor_work_items`/`vendor_work_photos` (fixture kontrol positif).
- **K8** `WorkSessionLockPatternGuardTest` diperluas ke `app/Support/VendorWork`: tanpa `where(...)->lockForUpdate()` atas sesi/baris kerja/baris PO.
- **K9** tanpa `dispatch(`, `Bus::`, `temporaryUrl(`, `Storage::url(` di `app/Support/VendorWork`.
- **K10** `markInProgressByWorkSession` hanya dipanggil `VendorWorkRecorder`.
- **K11** `WorkSessionSingleWriterGuardTest` dan `PolicyCapabilityGuardTest` tetap hijau.

### 6.2 6.8a: MySQL (`tests/Feature/VendorWork/VendorWorkConcurrencyMySqlTest.php` + rerun)

| No | Balapan / isi | Hasil | Bukti merah (penjaga dilepas) |
|---|---|---|---|
| M89-M101 | RERUN sesudah ekstraksi `persistTransition` | hijau 5x | bukti regresi T-4 |
| M116 (ganti M111; DIKOREKSI review tengah 11 Nov 2026) | Mulai (penulis sungguhan) lawan Batal PO, dua urutan, `raceBehindRowLock` pada `purchase_orders`, DUA skenario: (i) PO Terbit, Mulai pertama; (ii) PO sudah DP (aset 1 dimulai sebelumnya, revisi Batal dibaca SESUDAHNYA), Mulai aset 2 | (i) Mulai dulu: Mulai sukses (baris, `first_work_at`, satu event Terbit->DP actor NULL), Batal `stale_revision` karena Mulai pertama menaikkan revisi +1, sesi TETAP terbuka, PO DP. (i) Batal dulu: Mulai `session_ended`, nol baris, `first_work_at` NULL, `po_dibatalkan`. (ii) Mulai dulu: baris kedua ada, lalu `po_dibatalkan`. (ii) Batal dulu: `session_ended`. `assertNoDeadlock` di semua ronde, 5x | kunci sesi + `recordFirstWork` dipindah SEBELUM kunci aset -> 1213 pada urutan Batal-dulu (bukti pengganti sah G-314) |
| M117 | dua perangkat Mulai aset BERBEDA pada PO Terbit | keduanya sukses; TEPAT satu event Terbit->DP; revisi +1 sekali | "Mulai pertama" diputuskan dari bacaan status di luar trx -> yang kedua `transition_not_allowed` |
| M118 | dua perangkat Mulai aset SAMA | satu sukses, satu `already_started`, satu baris | buang pemeriksaan baris DAN UNIQUE -> dua baris |
| M119 | Foto lawan Batal, dua urutan | tanpa 1213; Batal dulu -> foto ditolak, berkas dibuang | kunci sesi sebelum aset -> 1213 |
| M120 | Terbitkan Ulang lawan Selesai, dua urutan | Terbitkan Ulang dulu -> Selesai `session_ended` | buang `hash_equals` sesudah kunci -> Selesai sukses |
| M121 | 3 unggahan serentak dengan sisa kuota 1 | tepat 1 tersimpan, 2 `photo_limit`, berkas yatim 0 | hitung kuota sebelum kunci baris kerja -> 2-3 tersimpan |
| M122 | Kirim lawan Mulai perangkat lain, dua urutan | Kirim dulu -> Mulai `session_ended`; Mulai dulu -> Kirim `work_in_progress`; tanpa 1213 | baca baris kerja SEBELUM kunci sesi (snapshot basi) -> Kirim lolos |
| M123 | Kirim lawan Batal | tanpa 1213; alasan tutup sesuai pemenang | konsistensi |
| M124 | Tutup petugas lawan Selesai | tanpa 1213; Tutup dulu -> Selesai ditolak | kunci sesi sebelum aset di Selesai -> 1213 |
| M125 | urutan PERNYATAAN (pola M112) untuk start/addPhoto/finish/submit | pernyataan pertama `assets ... for update` (submit: `work_sessions ... id = ? for update`); `work_sessions` dikunci lewat `id = ?` SESUDAH `purchase_order_items`; tanpa `for update` dengan `purchase_order_id`/`open_purchase_order_id` | bacaan PO tanpa kunci sebelum kunci aset -> merah |
| M126 | migrasi naik-turun-naik dua kali, nama indeks, FK | sesuai §3.1 | buang indeks eksplisit -> nama tidak cocok |
| M127 | M-P1..M-P3 (signIn) RERUN | hijau | regresi |

Batas jujur: antrean InnoDB tidak FIFO (5x); SQLite tidak membuktikan urutan kunci.

### 6.3 6.8b: Pest SQLite HTTP (`tests/Feature/Portal/`)

| No | Hasil konkret | Lulus palsu yang dihindari |
|---|---|---|
| B1 | himpunan kunci PERSIS (rekursif) H02/H04/H06; tanpa id/tenant/harga/SPK/catatan PO; `assertDontSee` nama dan kode tenant di seluruh respons | data uji WAJIB berisi harga, catatan, SPK yang dicari |
| B2 | jumlah kueri H02 sama untuk 1 dan 20 baris | 20 baris dengan Ruangan berbeda (batas 10 kode `LocationFactory`) |
| B3 | isolasi: sesi PO A tidak bisa GET/POST aset PO B (tenant sama) atau tenant lain; foto PO B -> 404 identik dengan id fiktif | kontrol positif: sesi B bisa |
| B4 | pindai: tiga kasus `not_in_po` byte-identik; QR Ruangan dan teks acak -> `not_asset_code` dengan 0 query; huruf kecil/tanda pisah unik dikenali | hitung query |
| B5 | POST tanpa `X-Portal-Xsrf` -> 419 JSON; dengan `X-XSRF-TOKEN` aplikasi -> 419 | |
| B6 | 422 `{reason:'invalid', errors}`; tanpa pengalihan; cookie `portal_session_data` terdekripsi tidak memuat catatan 2000 karakter (ukuran sama) | periksa isi cookie |
| B7 | sesi berakhir saat POST JSON -> 403 `{reason:'session_ended'}` tanpa varian; GET HTML tetap H07 403 | |
| B8 | 413 (PostTooLarge) dan `UPLOAD_ERR_INI_SIZE` -> JSON `photo_too_large` | |
| B9 | 1213 tiruan -> 409 `concurrency_retry`; log tanpa hash/token | `zend.exception_ignore_args=0` saat memeriksa trace |
| B10 | foto: `Content-Type: image/jpeg`, `nosniff`, `private, no-store`, CSP `sandbox`; jalur bukan milik item -> 404 | |
| B11 | Kirim: `crosscheck` persis; GET `portal` sesudahnya -> H07 `submitted` 403 | |
| B12 | permintaan ke-121 per sesi portal -> 429 | |
| B13 | H01 `can_enter` true, tautan `portal/pekerjaan` | |
| B14 | middleware memakai `statusAllowsSessions` (daftar sendiri tanpa DP -> merah) | |
| B15 | POST tanpa `Accept` JSON -> 406 JSON, bukan pengalihan | |
| B16 | HEIC lewat HTTP -> 422 `photo_heic` dengan teks portal; kuota ke-11 -> 409 `photo_limit` | |

Penjaga statis 6.8b:
- **K1** diperluas: pola `FormRequest`, `ValidationException`, `dispatch(`, `temporaryUrl(`; direktori `app/Support/VendorWork` ikut dipindai; fixture kontrol positif.
- **K3** tetap.
- **K12**: setiap rute POST portal di grup `portal.session` dan ber-`throttle:portal-page`.

### 6.4 6.8c: vitest (`resources/js/portal/**`)

| No | Hasil |
|---|---|
| C1 | `portal-http`: header `X-Portal-Xsrf` dan `Accept`; 403 -> muat ulang; 409/422/413/419/429/jaringan dipetakan ke kunci `portal.*`; teks server tidak dipakai |
| C2 | H03: `not_in_po` dan `not_asset_code` beda pesan, tetap di halaman; izin kamera ditolak -> isian manual; penjaga statis: klien tidak mengurai kode |
| C3 | H04: Selesai nonaktif beralasan sebelum Mulai + 1/1 foto; URGENT membuka isian wajib; kuota dari server; tanpa tombol hapus foto |
| C4 | foto: `compressImage(..., {alwaysReencode: true})` selalu dipanggil; tanpa `capture`; indikator unggah; HEIC tak terbaca -> `photo_heic` |
| C5 | H06: Kirim nonaktif bila `can_submit` false; dialog menyebut sesi ditutup; hasil crosscheck hanya di state lokal (tidak di `history.state`/storage) |
| C6 | penjaga statis portal: daftar izin impor (dengan kontrol positif); tanpa `dangerouslySetInnerHTML`; tanpa `new Date('YYYY-MM-DD')`; paritas kunci terjemahan (H8) |
| C7 | klik ganda Mulai/Selesai/Kirim = satu permintaan |
| C8 | `compressImage` tanpa opsi tetap berperilaku lama (pemanggil aplikasi tidak berubah) |

Batas: jsdom tidak menguji kamera, multipart sungguhan, HEIC, maupun tata letak. Semua itu masuk U6.8.

## 7. Urutan pengerjaan dan estimasi

1. **6.8a** (issue #279, `feat/279-vendor-work-core`): sekitar 2-3 commit kode + 1 dokumen. Review tengah (lihat §10), lalu review akhir, CI hijau, merge atas perintah pemilik.
2. **6.8b**: review tengah sesudah rute + validasi manual + cabang JSON middleware; lalu review akhir.
3. **6.8c**: kode, FigCraft, dan dokumen; review akhir.

Total 3 PR, ditambah PR hash merge bila perlu. Uji asap digabung ke 6.13 (G-319); merge hanya menunggu CI dan perintah pemilik.

## 8. Pembagian tugas

- **arsitek-opus:** review tengah + akhir 6.8a dan 6.8b, review akhir 6.8c; memperbarui katalog bila ada temuan. Tidak mengubah kode.
- **pengembang-sonnet:** kode, test, mutasi (dicatat di PR), dan dokumen di PR yang sama. Menjalankan Pint, PHPStan, test terkait `--fail-on-warning`, MySQL grup (6.8a, 6.8b), `npm run build`, `npm run check`, `types:check`, vitest. Satu run test pada satu waktu.
- **asisten-haiku:** cari kode, `git status`/`diff --stat`, draf pesan commit. TIDAK menulis test.
- **Sesi utama:** frame FigCraft, commit per path, push, PR.

## 9. Default arsitek yang berlaku (DA-6.8-n)

1. Tanpa tabel keranjang; memindai = membuka H04; "sudah di keranjang" = baris sudah Mulai/Selesai.
2. Tulisan vendor tidak mengunci Mitra/status aset (urutan = posisi).
3. Tanpa job antrean; foto diproses sinkron.
4. Catatan baris PO dan `problem_description` tidak dikirim ke vendor.
5. Foto ganda karena coba ulang diterima, dibatasi kuota.
6. Isian Selesai dan aturan Kirim kosong sesuai Q-6.8-6.
7. Mulai hanya dari H04 yang dicapai lewat H03.
8. `max_pixels` 16 MP (memory_limit hosting 512M); semua foto disimpan JPEG mutu 85.
9. Tanpa tipe event baru di `work_session_events`; jejak vendor di kolom `*_work_session_id` dan `vendor_work_photos.work_session_id`.
10. Mulai mengunci SEMUA aset PO; Foto/Selesai hanya aset sasaran.
11. Rute tulis portal hanya JSON (406 untuk yang lain).

Tambahan: sesi yang lewat batas saat tulisan vendor -> ditolak tanpa menulis; jam = waktu server dibekukan sekali per permintaan.

## 10. Perintah untuk pengembang-sonnet 6.8a

Konteks: issue #279, branch `feat/279-vendor-work-core` (sudah aktif, JANGAN diganti, JANGAN commit/push). Baca `CLAUDE.md` (terutama butir `WorkSessionManager`, Purchase Order penulis tunggal, aturan kunci anak ber-FK, `AppendOnly`), `docs/adr/0013-akses-vendor.md` butir 14-19, dan berkas ini §0, §3, §6.1-6.2. Bila menemukan bentrok dokumen atau keputusan desain baru: BERHENTI dan laporkan.

Urutan kerja:
1. **Migrasi** `2026_11_1x_010001` (`vendor_work_items`) dan `010002` (`vendor_work_photos`) persis §3.1, indeks bernama eksplisit, indeks FK dibuat sebelum FK. Jalankan `migrate:fresh --seed` HANYA terhadap database uji (jangan database pengembangan `inventory_yakobus` milik pemilik; seed harus tetap 58 / 183).
2. **Model/builder:** `VendorWorkItem` (+ `VendorWorkItemBuilder`, `unlocking()` isi-sekali, tolak hapus, hook `creating` tenant), `VendorWorkPhoto` (`AppendOnly`), factory, relasi (`PurchaseOrderItem::vendorWorkItem()`, `WorkSession` bila perlu), PHPDoc lengkap. Test A1, A13, A23.
3. **Recorder:** `VendorWorkException`, `VendorWorkRecorder::start()` dengan urutan kunci §3.4 (MULAI) dan pemeriksaan ulang sesi/hash/status sesudah kunci sesi; tangkap UNIQUE di luar trx. Test A2-A10 dan A20 (bagian Mulai).
4. **Varian Lifecycle:** ekstrak `persistTransition()` (tanpa perubahan perilaku); tambah `markInProgressByWorkSession()`; sambungkan ke `start()`. Test A2, A3, A21, A22, A25. Jalankan seluruh `tests/Feature/PurchaseOrders` SQLite.
5. **TITIK REVIEW TENGAH (arsitek-opus):** sesudah langkah 1-4 hijau di SQLite, SEBELUM foto, submit, dan test MySQL. Yang diserahkan: diff migrasi, model, `start()`, ekstraksi Lifecycle, hasil test, dan daftar mutasi. Lanjut hanya setelah review tanpa blokir.
6. **Submit:** `WorkSessionManager::submit()` + `WorkSessionSubmitResult` + `VendorWorkCrosscheck`. Test A18, A19, A24.
7. **Foto dan Selesai:** `VendorPhotoFiles` (re-encode GD, orientasi, batas piksel, tolak disk publik, HEIC -> `photo_heic`), konfigurasi `inventory.vendor_photo*`, `VendorWorkRecorder::addPhoto()` (berkas dibuang di dalam pintu) dan `finish()`. Pengenal pola `ScanCodeResolver::classify()` (perilaku `resolve()` sama). Test A11, A12, A14-A17, A20 (bagian Selesai).
8. **Penjaga statis:** K7, K8, K9, K10, K11 (fixture kontrol positif untuk K7).
9. **Test SQLite lengkap:** A1-A25, tiap test dibuktikan merah lewat mutasi lokal yang dicatat.
10. **Test MySQL:** M116-M126 + rerun M89-M101 dan M127, masing-masing test balapan 5x berturut-turut; hapus `tests/Support/VendorStartOrderProbe.php`; ganti M111 di `WorkSessionConcurrencyMySqlTest` dengan M116. Perintah: `DB_CONNECTION=mysql DB_DATABASE=inventory_yakobus_test php artisan test --compact --group=mysql`.
11. **Dokumen:**
    - ROADMAP §20D: baris 6.8 dipecah 6.8a/6.8b/6.8c; G-325 (keputusan pemilik §0), G-326 (default arsitek §9), G-327 (bukti dan batas 6.8a); §6 utang;
    - CLAUDE.md: konvensi `VendorWorkRecorder`, urutan kunci vendor, `VendorPhotoFiles`, varian Lifecycle;
    - `database-schema.md` §5.2 catatan 6.8a + jebakan 1553 + ERD `.mmd`;
    - PRD-07 FR-14 dan UI Blueprint H04: catatan perubahan Q-6.8-2.
12. **Rantai pemeriksaan:** Pint, PHPStan, `php artisan test --fail-on-warning` (terkait, lalu penuh), `npm run check`, `npm run build`. Laporkan output nyata; jangan menyatakan hijau tanpa melihatnya. Lalu serahkan ke review akhir Opus.

## 11. Langkah U6.8 (ditambahkan ke `docs/handoff/2026-11-10-uji-asap-fase-6.md` di 6.8c)

| No | Langkah | Hasil yang diharapkan |
|---|---|---|
| U6.8.1 | H01: tekan Masuk ke Sesi | H02 tampil: nomor PO, Perihal, Ruangan per aset; tanpa nama tenant/harga |
| U6.8.2 | H03 kamera: pindai QR aset dalam PO, QR Ruangan, aset di luar PO | ke H04; "bukan nomor aset"; "tidak terdaftar di PO ini". Catat apakah kamera tersedia di iPhone |
| U6.8.3 | Izin kamera ditolak; ketik nomor (huruf kecil, tanda pisah papan ketik ponsel) | isian manual berfungsi |
| U6.8.4 | Mulai aset pertama | SCR-G06: PO Dalam Pengerjaan; SCR-G09: hari pertama pengerjaan |
| U6.8.5 | Foto sebelum dari kamera; unduh di desktop | tanpa GPS/EXIF, orientasi benar |
| U6.8.6 | iPhone: foto HEIC dari galeri ("Efisiensi Tinggi") | diubah ke JPEG oleh klien, atau ditolak dengan pesan HEIC yang jelas (catat) |
| U6.8.7 | Foto > 10 MB / jaringan lambat | pesan "terlalu besar" / indikator unggah; tanpa halaman putih |
| U6.8.8 | Unggah foto ke-11 satu jenis | pesan batas 10 |
| U6.8.9 | Selesai tanpa foto sesudah; URGENT tanpa catatan | tombol nonaktif beralasan; galat isian |
| U6.8.10 | Dua ponsel, Mulai aset sama hampir bersamaan | satu sukses, satu "sudah dimulai" |
| U6.8.11 | Kirim saat ada aset berjalan; selesaikan; Kirim | terkunci beralasan; dialog "sesi akan ditutup"; hasil crosscheck tampil; muat ulang -> H07 "Hasil sudah dikirim"; G09 "dikirim" |
| U6.8.12 | Petugas Terbitkan Ulang saat vendor di H04; vendor tekan Selesai | pesan sesi berakhir lalu H07 "tidak berlaku" |
| U6.8.13 | Petugas Batalkan PO saat vendor di H04; vendor beraksi. Catatan: Mulai vendor pertama menaikkan revisi PO, jadi petugas yang membuka Detail PO sebelum Mulai lalu menekan Batal mendapat konflik "muat ulang" (toast), sesuai pola konflik PO | H07 "PO dibatalkan" bagi vendor; petugas dapat toast konflik lalu Batal berhasil sesudah muat ulang |
| U6.8.14 | Layar 360-390 px | tanpa gulir mendatar; tombol setinggi sentuh; papan ketik tidak menutupi isian |
| U6.8.15 | Tutup sesi dengan aset berjalan; buka sesi baru (SPK sama) | aset tampil "sedang"; lanjut sampai Selesai |
| U6.8.16 | Staging/hosting produksi (bila ada) | catat `upload_max_filesize`, `post_max_size`, `memory_limit`, `max_file_uploads` |

## 12. Frame FigCraft (6.8c; halaman "9 · Grup H", 390 px; digambar sesi utama)

- H01 tombol aktif.
- H02: kosong, sebagian, semua selesai, ada URGENT.
- H03: kamera aktif, izin ditolak/isian manual, hasil "tidak terdaftar", "bukan nomor aset", "sudah dimulai".
- H04: belum mulai, berjalan tanpa foto, berjalan dengan foto + indikator unggah, kuota penuh, URGENT tercentang, galat foto (tipe, HEIC, terlalu besar), selesai beku.
- H06: ringkasan + terkunci beralasan, dialog konfirmasi tutup, hasil crosscheck.
- Panel/toast "sesi berakhir" sebelum muat ulang.

Jebakan: buka berkas terlacak `docs/design/Sistem Inventaris St. Yakobus.figcraft` lewat `file.open`, bukan salinan di akar repo.
