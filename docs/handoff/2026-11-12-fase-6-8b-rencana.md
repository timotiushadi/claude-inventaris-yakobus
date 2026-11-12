# Rencana checkpoint 6.8b: server Portal Vendor (disetujui pemilik 12 November 2026)

**STATUS:** rencana final, disetujui pemilik. Status resmi dibaca dari `docs/ROADMAP.md` §20D. Draf disusun `arsitek-opus` dari `main` fab28b8 (6.8a dimerge PR #280). Melengkapi dan mengoreksi §4 dan §6.3 `docs/handoff/2026-11-11-fase-6-8-rencana.md` (rencana 6.8 induk; bila ada beda, berkas INI yang berlaku untuk 6.8b). TINGKAT A: review Opus tengah + akhir.

## 0. Keputusan pemilik (12 November 2026: "setuju semua saran")

| No | Keputusan |
|---|---|
| Q1 = A | 6.8b TETAP satu PR dengan satu review tengah (sekitar 35 berkas). Tidak dipecah. |
| Q2 = A | ADR-0013 butir 14 "TIDAK kode tenant" ditafsirkan: dilarang sebagai isian/kunci tersendiri dan nama tenant dilarang; kode tenant BOLEH ada di dalam `po_number` dan `asset_number` (sudah begitu di H01 6.7b). Hanya test B1 yang berubah. |
| Q3 = B | Penyaji foto memakai limiter terpisah `portal-photo` (default 300/menit per sesi portal, `config/inventory.php` `portal.rate_limits.photo_per_minute`). Halaman dan tulisan lain tetap `portal-page` 120/menit. |
| Q4 = A | G-317 butir 10 (`signIn` tanpa pemetaan `ConcurrencyFailure`, 500 di jalur masuk) DITUNDA ke Gate 6.13 dan dicatat di ROADMAP §6. 6.8b tidak menyentuh jalur masuk. |

Default arsitek [DA-6.8b-1..9] berlaku (§3). Lingkup: server saja. Komponen React, teks layar H02-H06, FigCraft, dan amandemen Blueprint H02/H03 = 6.8c.

## 1. Temuan MAJOR yang mengoreksi rencana induk (wajib diterapkan)

- **M1. 403 JSON jangan menghapus sesi portal.** `ValidatePortalSession.php:59-62` memanggil `invalidate()` + `regenerateToken()` untuk semua hasil selain Reopen. Cabang JSON TIDAK boleh menghapus sesi; GET berikutnya yang merender varian H07 lalu menghapusnya. Aman: setiap permintaan tetap ditolak database; penutupan `otomatis` sudah ditulis `evaluateVisit()` (baris 103-110) di kedua cabang. Penolakan sesudah kunci (recorder `session_ended`) juga tidak menghapus sesi. [DA-6.8b-1]
- **M2. Pengecualian domain merender dirinya sendiri sebelum callback portal.** `$e->render()` jalan lebih dulu daripada callback `render` di `bootstrap/app.php:103-109`. `WorkSessionException.php:171-182` mengubah alasan non-konflik menjadi `ValidationException`, yang lalu dilepas `PortalErrorRenderer.php:32` ke penangan bawaan (JSON 422 berteks `ui`, atau `back()` dengan input lama masuk cookie sesi portal). `PortalWriteResponder` menangkap ketiga jenis pengecualian domain (`VendorWorkException`, `WorkSessionException`, `PurchaseOrderException`) secara eksplisit; `PortalErrorRenderer` menangani SEMUA pengecualian di jalur portal termasuk `ValidationException`: JSON 422 `{reason:'invalid'}` tanpa `errors`, HTML halaman 400; TIDAK PERNAH mengembalikan null untuk JSON.
- **M3. CSP `sandbox` foto ditimpa.** `PortalResponseHeaders.php:64` menulis CSP tanpa syarat. `apply()` mempertahankan CSP yang sudah ada HANYA bila nilainya diawali `sandbox` (penyaji foto memasang `sandbox; default-src 'none'`); yang lain tetap ditimpa. [DA-6.8b-2]
- **M4. `expectsJson()` salah.** Satu predikat `PortalRequest::wantsJson(Request)` = `wantsJson()` DAN header `X-Inertia` tidak ada. Dipakai di cabang 403 middleware, `PortalErrorRenderer`, dan `RequirePortalJson`. [DA-6.8b-3]
- **M5. Petunjuk layar satu sumber dengan penulis.** Ekstrak fungsi murni, dipakai penulis (atas baris terkunci) dan payload (tanpa kunci, hanya petunjuk): `VendorWorkRecorder::startBlockingReason(?VendorWorkItem)`, `uploadBlockingReason(?VendorWorkItem, int $countOfKind)`, `finishBlockingReason(?VendorWorkItem, int $before, int $after)`, `WorkSessionManager::submitBlockingReason(array $summary)`. Urutan lempar penulis TIDAK berubah (sesi dulu, baru keadaan baris). Menyentuh penulis tingkat A: seluruh `tests/Feature/VendorWork` dan M117-M125 wajib dijalankan ulang. [DA-6.8b-4]
- **M6. Test B1 versi lama mustahil hijau** (nomor PO dan nomor aset memuat kode tenant). Diganti: tidak ada kunci `tenant*`, tidak ada NAMA tenant; kode tenant hanya di dalam `po_number`/`asset_number` (buang kedua nilai dari JSON lalu kode tenant tidak tersisa). (Q2)

## 2. Temuan MINOR yang ikut dikerjakan

- m1 kode galat isian: recorder memakai `invalid_type` (`VendorWorkRecorder.php:429,434`); `kind` butuh `invalid`; tambah `photo_too_large`.
- m2 pindai = pencarian (200 + `result`); rute tulis memakai 404 `not_in_po`. Tulis eksplisit di CLAUDE.md.
- m3 `is_unrepairable` per baris di H02 (frame "ada URGENT"); m4 `state` di hasil pindai (`{result:'in_po', asset_number, state}`, biaya satu kueri).
- m5 JSON: baca `$request->json()->all()`; multipart: `$request->post()` + `$request->file()` (jangan `input()`, menggabung query string).
- m6 `is_unrepairable` WAJIB ada sebagai bool di lapisan HTTP (selain itu 422 `required`) [DA-6.8b-5].
- m7 `tests/Concerns/UsesPortalBrowser.php`: tambah `browseJson()` dan `browseUpload()` (test 6.7b tidak berubah). m8 perbarui `PortalSessionValidationTest::test_h1...` untuk `can_enter`. m9 JANGAN hapus kunci `portal.entry.enter_unavailable` (dipakai `entry.tsx` sampai 6.8c; H8). m10 `ConcurrencyFailure::attempt()` mencatat `$e->getMessage()` (binding UPDATE Selesai memuat catatan vendor; tanpa token): diterima, dicatat di G-329. m11 satu H04 bisa 20 foto: pemuatan malas = 6.8c. m12 baris `trustProxies('*')` sementara di `bootstrap/app.php` membuat K4 merah: jangan menjalankan suite selagi terpasang.
- Tidak dikerjakan: label pelaku di Detail PO petugas (tidak disentuh); nonce Vite singleton (risiko diterima G-317); header untuk 413/419/429 JSON sudah otomatis lewat `PortalResponseHeaders` global (cukup dibuktikan test).

## 3. Default arsitek [DA-6.8b-n]

1. Cabang JSON tidak menghapus sesi (M1). 2. CSP `sandbox` dipertahankan (M3). 3. `PortalRequest::wantsJson` (M4). 4. Fungsi murni petunjuk (M5). 5. `is_unrepairable` wajib bool. 6. Parameter rute `{assetNumber}` `where('assetNumber','[^/]{1,64}')`; normalisasi lewat `ScanCodeResolver::classify()`; bila bukan `asset_number` jawab 404 `not_in_po` tanpa kueri; `{photo}` `whereUuid`. 7. Validasi manual PHP murni (tanpa `Validator`/FormRequest/`validate(`/`ValidationException`; kode, bukan pesan). 8. Waktu payload ISO 8601; `url` foto relatif (`route(..., absolute: false)`). 9. Teks layar H02-H06 di 6.8c; 6.8b hanya menambah `portal.reason.{reason}` dan `portal.field_error.{kode}` (kontrak, dijaga B17).

## 4. Rencana teknis

### 4.1 Berkas

Baru: `app/Http/Controllers/Portal/PortalWorkListController.php` (H02), `PortalScanController.php` (H03 GET+POST), `PortalWorkItemController.php` (H04, mulai, foto, selesai), `PortalWorkPhotoController.php` (penyaji foto), `PortalSubmitController.php` (H06 GET+POST); `app/Http/Middleware/Portal/RequirePortalJson.php` (alias `portal.json`); `app/Support/Portal/PortalRequest.php`, `PortalWriteResponder.php`, `PortalJsonError.php`, `PortalWorkListPayload.php`, `PortalWorkItemPayload.php`, `PortalSubmitPayload.php`, `PortalScanPayload.php`; `app/Enums/VendorWorkState.php` (`not_started|in_progress|finished` + `of(?VendorWorkItem)`, satu sumber keadaan); test `tests/Feature/Portal/PortalWork*Test.php`.

Diubah: `routes/portal.php`; `bootstrap/app.php` (alias `portal.json`); `ValidatePortalSession.php` (cabang JSON tanpa invalidate; status lewat `WorkSessionManager::statusAllowsSessions()`; kirim `PortalVisit` dengan `presentedHash` + `now`); `PortalVisit.php` (`#[SensitiveParameter] string $presentedHash`, `CarbonImmutable $now` dibekukan sekali per permintaan); `PortalErrorRenderer.php`; `PortalResponseHeaders.php` (M3); `PortalEntryPayload.php` (`can_enter`); `VendorWorkRecorder.php` dan `WorkSessionManager.php` (fungsi murni M5, tanpa perubahan perilaku); `VendorPhotoFiles.php` (`response(string $path)`, satu-satunya penyaji berkas); `AppServiceProvider.php` (limiter `portal-photo`); `config/inventory.php` (`portal.rate_limits.photo_per_minute` = 300); `lang/id/portal.php`; `tests/Concerns/UsesPortalBrowser.php`; `PortalStaticGuardTest.php` (K1 diperluas, K12, K13).

### 4.2 Rute

Semua di grup `portal.session`. Urutan middleware: PortalEncryptCookies -> PortalStartSession -> VerifyPortalCsrfToken -> ValidatePortalSession -> HandlePortalInertiaRequests, lalu throttle, lalu `portal.json` (khusus POST).

| Metode jalur | Nama | Middleware rute | Sukses | Gagal |
|---|---|---|---|---|
| GET `portal` | `portal.entry` | throttle:portal-page | 200 Inertia `portal/entry` `{mitra_name, po_number, can_enter:true}` | H07 403 |
| GET `portal/pekerjaan` | `portal.work.index` | throttle:portal-page | 200 `portal/work-list` | H07 403 |
| GET `portal/pindai` | `portal.scan` | throttle:portal-page | 200 `portal/scan` `{po_number}` | H07 403 |
| POST `portal/pindai` | `portal.scan.resolve` | throttle:portal-page, portal.json | 200 `{result:'in_po', asset_number, state}` / `{result:'not_in_po'}` / `{result:'not_asset_code'}` | 422 `code`, 403, 406, 419, 429 |
| GET `portal/aset/{assetNumber}` | `portal.work.show` | throttle:portal-page | 200 `portal/work-item` | 404 halaman portal (identik) |
| POST `.../mulai` | `portal.work.start` | sama dengan pindai | 200 `{result:'started'}` | 404, 409, 403 |
| POST `.../foto` | `portal.work.photo` | sama | 201 `{result:'stored', photo:{id, kind}}` | 422, 404, 409, 413, 403 |
| POST `.../selesai` | `portal.work.finish` | sama | 200 `{result:'finished'}` | 422, 404, 409, 403 |
| GET `.../foto/{photo}` | `portal.work.photo.show` | throttle:portal-photo | 200 `image/jpeg` inline | 404 seragam |
| GET `portal/kirim` | `portal.submit.show` | throttle:portal-page | 200 `portal/submit` | H07 403 |
| POST `portal/kirim` | `portal.submit` | throttle:portal-page, portal.json | 200 `{result:'submitted', crosscheck:{8 kunci 6.8a}}` | 409, 403 |

### 4.3 Kontrak galat JSON

Badan selalu `{reason}` atau `{reason:'invalid', errors:{field:[kode]}}`. Klien tidak pernah memakai teks server.

| Sumber | HTTP | reason / errors |
|---|---|---|
| `VendorWorkException::REASON_NOT_IN_PO` | 404 | `not_in_po` |
| `REASON_SESSION_ENDED`; `WorkSessionException` `session_closed`; `ModelNotFoundException` dari `orderIdOfSession`/`findOrFail` | 403 | `session_ended` (tanpa invalidate) |
| `REASON_INVALID` | 422 | `invalid` + `errors` dari recorder (`invalid_type`, `required`, `too_long`) |
| `photo_type` / `photo_heic` / `photo_pixels` | 422 | `invalid` + `errors.photo:[kode]` |
| `CONFLICT_REASONS` (already_started, already_finished, not_started, photos_incomplete, photo_limit, work_in_progress, nothing_to_submit, po_changed) | 409 | reason apa adanya |
| `ConcurrencyFailure::attempt()` = false | 409 | `concurrency_retry` |
| `VendorWorkException` tanpa reason, `PurchaseOrderException` apa pun, `WorkSessionException` lain, UNIQUE selain `vwi_item_unique`, `UPLOAD_ERR_NO_TMP_DIR/CANT_WRITE/EXTENSION` | 500 | `server_error` (`report($e)` dulu) |
| `RequirePortalJson` | 406 | `not_acceptable` |
| Renderer: 404 tanpa rute / 405 / 413 / 419 / 429 / 503 / lainnya | sesuai status | `not_found` / `method_not_allowed` / `photo_too_large` / `csrf_mismatch` / `rate_limited` (+ `Retry-After`) / `unavailable` / `server_error` |
| Renderer: `ValidationException` (jaring pengaman) | 422 | `invalid` tanpa `errors` |

Validasi manual (PHP murni):
- **pindai:** `code` harus string, kalau tidak `required`. Lebih dari 256 karakter: langsung `not_asset_code` tanpa klasifikasi.
- **foto,** berurutan dan semuanya SEBELUM recorder: (1) `kind` ∈ {before, after}, kalau tidak `invalid`; (2) `photo` satu `UploadedFile` (tidak ada / `UPLOAD_ERR_NO_FILE` / `PARTIAL` = `required`; larik = `invalid_type`); (3) `UPLOAD_ERR_INI_SIZE`/`FORM_SIZE` = `photo_too_large`; (4) `getSize() > vendor_photo.max_kb * 1024` = `photo_too_large`.
- **selesai:** badan wajib objek JSON; hanya tiga kunci diteruskan (`array_intersect_key`); `is_unrepairable` wajib bool (m6); tipe dan panjang selebihnya tetap di `normalizeFinish()` (satu sumber).

`PortalWriteResponder::run(string $action, PortalVisit $visit, Closure $write): JsonResponse`: memanggil `ConcurrencyFailure::attempt($action, ['work_session_id' => ..., 'purchase_order_id' => ...], fn)` (hasil lewat referensi); konteks log hanya id; controller TIDAK membuka transaksi dan tidak membaca apa pun sesudah middleware; pemanggilan recorder/manager adalah transaksi terluar, pernyataan pertama di dalamnya milik penulis (aset; untuk Kirim, sesi).

### 4.4 Payload (array literal; jumlah kueri tetap)

- **H01:** `{mitra_name, po_number, can_enter}`.
- **H02** `PortalWorkListPayload`: `{po_number, subject, counts:{total, not_started, in_progress, finished}, items:[{asset_number, name, brand, model, room, state, is_unrepairable}]}`; `name` = `item->name`, `model` = `model_type`; `room` = `"{room_number} · {name}"` (pola `AssetListRowPayload.php:65`, `location` `withTrashed`); urut `asset_number`; target 5 kueri handler + 3 middleware.
- **H04** `PortalWorkItemPayload`: `{asset_number, name, brand, model, room, state, started_at, finished_at, work_note, is_unrepairable, urgent_note, can:{start, upload_before, upload_after, finish}, finish_blocked_reason, photos:{before:[{id, url}], after:[{id, url}]}, limits:{max_per_kind, min_per_kind_to_finish, max_kb}}`; waktu ISO 8601; foto urut `id` (uuid7); target sekitar 6 kueri handler.
- **H06** `PortalSubmitPayload`: `{po_number, counts:{total, not_started, in_progress, finished, finished_in_session}, in_progress:[asset_number], can_submit, blocked_reason}`; `blocked_reason` ∈ {null, `work_in_progress`, `nothing_to_submit`} dari `submitBlockingReason()`; data dari `VendorWorkCrosscheck::forOrder()` + satu kueri nomor aset yang sedang berjalan.
- **Dilarang ikut:** id PO/aset/baris/tenant, nama tenant, harga, catatan baris PO, `problem_description`, SPK, pelaku, `token_hash`, Mitra (selain H01).

### 4.5 Penyaji foto

(1) Aset sasaran dicari di antara baris PO sesi. (2) Baris kerja untuk baris PO itu. (3) Foto lewat `whereKey($photo)->where('vendor_work_item_id', $item->id)` di dalam `TenantScope`. (4) `VendorPhotoFiles::belongsToItem()` dan `exists()`. (5) `VendorPhotoFiles::response()`: `Content-Type: image/jpeg`, `Content-Disposition: inline; filename="foto.jpg"`, CSP `sandbox; default-src 'none'` (dipertahankan M3); `nosniff` dan `no-store, private` dari middleware global. Semua kegagalan = 404 yang sama. Tanpa `temporaryUrl`/`Storage::url`.

### 4.6 CSRF, cookie, multipart

POST multipart memakai header `X-Portal-Xsrf` berisi cookie `portal_xsrf` apa adanya. Badan > `post_max_size`: `ValidatePostSize` menjawab 413 sebelum sesi dibaca; renderer mengubahnya ke JSON dan header keamanan tetap ada. Sesi kedaluwarsa memberi 419 lebih dulu (CSRF); klien memuat ulang untuk melihat "Buka kembali".

## 5. Katalog test

Konvensi: `--fail-on-warning`; setiap test dibuktikan merah lewat mutasi lokal (tidak di-commit, dicatat di PR); test yang memeriksa jejak pengecualian WAJIB memaksa `ini_set('zend.exception_ignore_args','0')` DAN `zend.exception_string_param_max_len` ke 64 dan memulihkannya (CI memakai On/0, tanpa ini lulus palsu atau gagal); test HTTP MySQL memakai `withoutVite()`.

| No | Jenis / data awal | Hasil konkret | Mencegah | Lulus palsu yang dihindari / mutasi merah |
|---|---|---|---|---|
| B1 | HTTP; PO 3 aset dengan harga, catatan baris, `problem_description`, SPK, nama tenant unik "Paroki Zeta" | Kunci rekursif PERSIS H01/H02/H04/H06 (§4.4). Nama tenant, SPK, catatan, harga tidak ada di badan; setelah membuang nilai `po_number`/`asset_number`, kode tenant tidak tersisa | Kebocoran | Data larangan WAJIB ada. Mutasi: tambah `'note'` -> merah |
| B2 | 1 lawan 20 aset, Ruangan berbeda (batas 10 kode `LocationFactory`: pakai lebih dari satu gedung/tenant) | Jumlah kueri H02/H04/H06 sama; H02 <= 8 total | N+1 | Mutasi: lepas `with('location')` -> merah |
| B3 | Sesi PO A; PO B tenant sama; PO C tenant lain | GET H04, POST mulai/foto/selesai, GET foto untuk aset B/C = 404 dengan badan identik dengan nomor fiktif; H02 A tanpa aset B; kontrol positif: sesi B bisa | Lintas PO/tenant | Mutasi: cari aset tanpa batas baris PO -> merah |
| B4 | Pindai | Tiga kasus `not_in_po` byte-identik; QR Ruangan dan teks acak = `not_asset_code` TANPA kueri ke `assets`/`purchase_order_items` (`DB::listen`, cek nama tabel); huruf kecil + `U+2011` dikenali; `code` 300 karakter = `not_asset_code`; tanpa `code` = 422 `required`; input tidak dipantulkan | Oracle | Jangan hitung total kueri (middleware punya 3). Mutasi: `resolve()` menggantikan `classify()` -> merah |
| B5 | POST tanpa `X-Portal-Xsrf`; dengan `X-XSRF-TOKEN` aplikasi | 419 `{reason:'csrf_mismatch'}` + header keamanan | CSRF | Rute nyata, bukan probe |
| B6 | Selesai: catatan 2001 karakter; `is_unrepairable:"true"`; `work_note:123`; tanpa `is_unrepairable`; badan bukan JSON | 422 `invalid` dengan `errors` persis (`too_long` / `invalid_type` / `invalid_type` / `required` / `required`); bukan 302; isi `portal_session_data` terdekripsi sama sebelum dan sesudah | Input lama masuk cookie | Periksa isi cookie, bukan status saja |
| B7 | Sesi ditutup petugas / token diterbitkan ulang / PO Selesai; POST JSON | 403 `{reason:'session_ended'}`; cookie sesi TIDAK dihapus; GET berikutnya = H07 varian benar (`ditutup-petugas` / `invalid`) lalu dihapus | M1 | Mutasi: invalidate di cabang JSON -> GET kedua `reopen` -> merah |
| B7b | Sesi lewat batas (hari 60 WIB), POST mulai | 403 JSON; `closed_reason='otomatis'` di DB; nol baris kerja | Penutupan otomatis | Tanggal kalender nyata |
| B8 | (a) `CONTENT_LENGTH` > `post_max_size` ke rute foto; (b) JPEG SAH ber-error `UPLOAD_ERR_INI_SIZE`; (c) `max_kb=1` + JPEG 2 KB | (a) 413 `{reason:'photo_too_large'}` + header keamanan; (b)(c) 422 `errors.photo:['photo_too_large']`; berkas di disk 0 | Urutan pemeriksaan | Berkas WAJIB JPEG sah: bila pemeriksaan dipindah sesudah `reencode()`, foto tersimpan -> merah |
| B9 | Recorder tiruan melempar `QueryException` SQLSTATE 40001; lalu `QueryException` non-konkurensi | (a) 409 `concurrency_retry`, nol baris, nol berkas (foto), log WARNING konteks hanya `work_session_id`/`purchase_order_id`; (b) 500 `{reason:'server_error'}`, jejak yang dilaporkan tanpa awalan sidik maupun cookie | Bocor sidik | Paksa setelan ini (konvensi). Mutasi: hapus `#[SensitiveParameter]` di responder/`PortalVisit` -> merah |
| B10 | Foto sah; jalur foto milik baris lain di PO sama; id fiktif; foto tenant lain | 200 `image/jpeg`, `inline`, `nosniff`, `no-store, private`, CSP diawali `sandbox`; tiga lainnya 404 identik | M3 | Mutasi: hapus `belongsToItem` + baris DB jalur palsu -> merah |
| B11 | 1 selesai, 0 berjalan; POST kirim | 200 `{result, crosscheck}` dengan 8 kunci persis; GET `portal` = H07 `submitted` 403 | Sesi terbuka setelah Kirim | |
| B12 | `page_per_minute=3` | Permintaan ke-4 = 429 `{reason:'rate_limited'}` + `Retry-After`; GET = halaman 429; foto memakai `photo_per_minute` terpisah | Banjir | Config kecil, bukan 121 permintaan |
| B13 | H01 | `can_enter` true; kunci persis 3; kueri tetap | | Perbarui test H1 lama |
| B14 | PO Dalam Pengerjaan | Lolos middleware. Mutasi: daftar sendiri tanpa DP -> merah | m1 6.7b | |
| B15 | POST tanpa `Accept` JSON (CSRF sah); POST Inertia (`X-Inertia`) | 406 `{reason:'not_acceptable'}`, bukan 302; nol tulisan | DA-6.8-11 | |
| B16 | HEIC (header `ftyp heic`) via HTTP; foto ke-11 | 422 `errors.photo:['photo_heic']`; 409 `photo_limit`; berkas yatim 0 | | |
| B17 | Paritas statis | Setiap `reason`/kode isian yang dapat dihasilkan server punya `portal.reason.*`/`portal.field_error.*`; kontrol positif kunci fiktif | Teks hilang | |
| B18 | `DB::listen` + `TransactionBeginning` pada mulai/foto/selesai/kirim via HTTP | Tepat satu BEGIN per permintaan; pernyataan pertama sesudahnya menyentuh `assets` (kirim: `work_sessions`); tanpa SAVEPOINT | Controller membungkus transaksi / membaca dulu | Mutasi: `DB::transaction` di controller + satu bacaan -> merah |
| B19 | Pengecualian domain bocor | `WorkSessionException` `session_closed` dari recorder tiruan = 403 JSON; `PurchaseOrderException` = 500 JSON; keduanya bukan 302/422 `ui` | M2 | Mutasi: hapus tangkapan -> 422/302 |
| B20 | `ValidationException` dari rute probe portal (JSON dan HTML) | 422 `{reason:'invalid'}` tanpa `errors` / halaman 400; tanpa pengalihan; cookie data tidak bertambah | G-317 butir 11 | |
| B21 | Petunjuk H04/H06 | `can.*`/`finish_blocked_reason`/`blocked_reason` sama dengan fungsi murni untuk: belum mulai, berjalan 0/0, 1/0, 1/1, kuota penuh, selesai; H06: berjalan, nol selesai | M5 | Mutasi pada fungsi murni memerahkan B21 DAN test VendorWork |
| B22 | Konteks tenant | Sesudah tiap rute baru, `TenantContext` kosong (pola 6.7b) | Bocor konteks | |
| K1 | Statis diperluas | Direktori + `app/Support/VendorWork`; pola baru `FormRequest`, `ValidationException::`/`new ValidationException`, `Validator::`, `dispatch(`/`Bus::`, `temporaryUrl(`, `Storage::url(`; fixture memuat SETIAP pola baru | | `instanceof ValidationException` di renderer bukan temuan (fixture negatif) |
| K3 | Tetap | | | |
| K12 | Statis rute | Setiap rute `portal/*` selain `portal/masuk` dan `berakhir` ada di `portal.session` + throttle (`portal-page` atau `portal-photo`); setiap POST + `portal.json`; kontrol positif: rute uji tanpa throttle tertangkap | | |
| K13 | Statis | Parameter bernama `*hash*`/`*token*`/`*secret*` di `app/**/Portal/**` dan `app/Support/VendorWork` wajib `#[SensitiveParameter]`; fixture kontrol positif | Jejak bocor | |

**MySQL** (`tests/Feature/Portal/PortalWorkMySqlTest.php`, grup `mysql`, `RequiresMySqlTestDatabase`, `withoutVite()`):
- **M128:** koneksi kedua memegang `FOR UPDATE` pada aset; `SET SESSION innodb_lock_wait_timeout=1`; POST mulai lewat HTTP. Hasil: 409 `concurrency_retry`, nol baris kerja, PO tetap Terbit, `first_work_at` NULL. Bukti merah: responder tanpa `ConcurrencyFailure` -> 500.
- **M129:** sama untuk foto. Hasil: 409 dan berkas di disk 0. Bukti merah: buang `delete` di recorder -> 1 berkas.

Rerun wajib (M5 menyentuh penulis): `tests/Feature/VendorWork` lengkap (SQLite) dan M117-M125 sekali.

## 6. Urutan kerja dan review

1. Kontrak dulu: `PortalRequest`, `PortalJsonError`, `PortalErrorRenderer` (cabang JSON + `ValidationException`), `RequirePortalJson`, cabang JSON `ValidatePortalSession` (M1 + m1), `PortalVisit`, `PortalResponseHeaders` (M3), `PortalWriteResponder` (M2). Test: B5, B7, B7b, B8a, B12, B14, B15, B19, B20, K1, K13.
2. **REVIEW TENGAH Opus** di titik ini (sebelum langkah 3).
3. Fungsi murni M5 dan rerun VendorWork.
4. Rute + controller + payload + penyaji foto + lang. Test: B1-B4, B6, B8b-c, B9-B11, B13, B16-B18, B21, B22, K12.
5. MySQL M128, M129 (5x) + rerun M117-M125.
6. Dokumen.
7. Rantai pemeriksaan lengkap, lalu **review akhir Opus**.

## 7. Langkah U6.8 (bagian server) dan dokumen di PR yang sama

Tambahkan ke `docs/handoff/2026-11-10-uji-asap-fase-6.md`: **U6.8b.1** unggah berkas 5 MB lewat curl/devtools di hosting (harapan 422 `photo_too_large`; berkas 9 MB = 413 JSON dengan header keamanan); **U6.8b.2** DevTools pada foto (`image/jpeg`, CSP `sandbox`, `no-store`, unduhan tanpa EXIF); **U6.8b.3** buka H04 dengan 20 foto beberapa kali (catat apakah muncul 429; kaitan Q3); **U6.8b.4** petugas menutup sesi lalu vendor menekan tombol tulis (403 JSON, muat ulang = H07 "ditutup petugas", bukan "Buka kembali").

Dokumen: ROADMAP §20D baris 6.8b, G-328 (keputusan Q1-Q4 + DA-6.8b-1..9), G-329 (bukti, mutasi, batas, risiko m10/m11), §6 utang (Q4 ditunda, nonce Vite tetap); CLAUDE.md (kontrak JSON portal, `PortalWriteResponder`, `PortalRequest::wantsJson`, 403 JSON tanpa invalidate, satu sumber petunjuk M5, penyaji foto + pengecualian CSP, K12/K13); `lang/id/portal.php`. Tidak berubah: ADR-0013, database-schema, UI Blueprint (amandemen H02/H03 = 6.8c), FigCraft.

## 8. Perintah untuk pengembang-sonnet 6.8b

Konteks: issue #283 dan branch `feat/283-portal-vendor-server` dari `main` (JANGAN ganti branch, JANGAN commit/push). Baca `CLAUDE.md` (Portal Vendor, WorkSessionManager, VendorWorkRecorder/6.8a, PortalInertia, penjaga PortalStaticGuardTest), `docs/adr/0013-akses-vendor.md`, berkas ini, dan `docs/handoff/2026-11-11-fase-6-8-rencana.md` (§3.2, §3.4 untuk perilaku penulis). Bila ada bentrok dokumen atau keputusan desain baru: BERHENTI dan lapor. Kerjakan §6 langkah 1, lalu BERHENTI di titik review tengah dan lapor (jangan lanjut ke langkah 3 sebelum Opus menyatakan boleh). Bukti merah lewat mutasi untuk setiap test; test yang memeriksa jejak pengecualian wajib memaksa ini setting (lihat §5). JANGAN menjalankan `migrate:fresh` pada `inventory_yakobus`; test MySQL hanya `inventory_yakobus_test`. Jangan git add direktori utuh; berkas milik pemilik di luar lingkup (`.tmp-transfer`, `Claude outputs`, `Dummy*Seeder`, `database/seeders/data`, `tests/Feature/Seeders`, `.figcraft` di akar) tidak boleh disentuh.
