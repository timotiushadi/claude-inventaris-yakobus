# Rencana final checkpoint 6.9b-2: usulan status vendor, server Portal dan petugas

**STATUS:** rencana final, disetujui pemilik 17 November 2026 (Q-C1 = A, Q-C2 = A; 16 default arsitek DA-6.9b2-1..16 berlaku). Issue #293, branch `feat/293-vendor-proposal-routes`. Draf disusun `arsitek-opus` dari `main` @ 5cbf283 (6.9b-1 dimerge PR #292). Melengkapi `docs/handoff/2026-11-15-fase-6-9-rencana.md` §4; bila berbeda, berkas ini berlaku untuk 6.9b-2. Status resmi dibaca dari `docs/ROADMAP.md` §20D. **Tingkat A**, review Opus tengah dan akhir.

## 1. Ringkasan dan keputusan

1. **Portal (H05 server).** `GET` dan `POST portal/aset/{assetNumber}/usulan`. POST memanggil `VendorWorkRecorder::propose()` lewat `PortalWriteResponder` apa adanya. H04 mendapat `can.propose` dan `propose_blocked_reason`. Tidak ada alasan atau teks portal baru (keempat alasan usulan sudah ada sejak 6.9a).
2. **Petugas.** Rute Setujui dan Tolak, Policy `decideStatusProposal` (kapabilitas lama `vendor.status-proposal.approve` + `maintenance.view`, hanya Inventaris; seed tetap 58 / 183). Controller memanggil `VendorProposalDecider` apa adanya dalam `ConcurrencyFailure::attempt()`. `VendorProposalException` mendapat `render()` dan `report()`.
3. **Bagian baca.** Payload tab "Usulan Status" (`StatusProposalScreenPayload`, termasuk `auto_rejection`), angka "N usulan menunggu" untuk dialog Batalkan (Q-B3; dikerjakan di sini agar 6.9c murni klien), penyaji foto vendor untuk petugas.
4. **Satu sumber "usulan menunggu".** Scope builder `pendingForOrder()` (penolak otomatis 6.9b-1 + angka payload) dan `pendingForAsset()` (`propose()` + petunjuk H04/H05); penjaga baru K18.
5. **Urutan kunci tidak berubah.** Tanpa penulis data baru, migrasi, atau kapabilitas baru.

**Keputusan pemilik:** Q-C1 = A (satu PR, dua tahap dengan review di antaranya, bukan dua PR). Q-C2 = A (daftar status H05 membuat vendor dapat menebak status aset sekarang dari status yang tidak muncul; diterima dan ditulis eksplisit di catatan perubahan ADR-0013 butir 14).

## 2. Desain per pintu

### C1. Portal GET `portal/aset/{assetNumber}/usulan`
- Rute `->where('assetNumber','[^/]{1,64}')->middleware('throttle:portal-page')->name('portal.proposal.show')` di grup `portal.session` (K12 otomatis). Controller baru `App\Http\Controllers\Portal\PortalProposalController@show`; payload `App\Support\Portal\PortalProposalPayload::for(PortalVisit, $code)` (larik literal).
- Hasil `null` -> `PortalInertia::render($request, PortalErrorRenderer::COMPONENT, ['status'=>404], 404)`, identik dengan H04. Kode yang bukan nomor aset -> 404 tanpa kueri (`PortalAssetLookup`). Tanpa transaksi dan tanpa kunci.
- Kunci payload PERSIS: `{asset_number, name, brand, model, room, statuses:[{id,name}], pending:{status_name, note, created_at}|null, can:{propose}, propose_blocked_reason, limits:{note_max}}`.
  - `statuses` = `ProposableStatuses::listFor($asset)`, selalu dikirim (DA-12).
  - `pending` dari slot `pendingForAsset($assetId)` HANYA bila `purchase_order_id` = PO kunjungan (lapis kedua MINOR-8); nama status usulan dibaca `withTrashed`.
  - `can.propose`/`propose_blocked_reason` = `VendorWorkRecorder::proposeBlockingReason($item, $visit->session->id, $hasPendingSlot, $countForItem)` (kode, bukan teks). `$hasPendingSlot` = slot ada (PO mana pun, sama dengan penulis); `$countForItem` = hitungan usulan baris kerja (0 bila item null).
  - TANPA: status sekarang, `from_status`, keputusan lama, `decision_note`, `auto_rejection`, `decided_by`, nama petugas, id (PO/aset/baris/tenant/usulan/status lama), nama tenant, harga.
- Jumlah kueri tetap (±8-9), tidak bergantung pada jumlah status atau usulan.
- Halaman klien `portal/proposal` BELUM ada (6.9c): test membaca JSON halaman lewat pembantu `portalPage()` (`UsesPortalBrowser`), BUKAN `assertInertia` (`ensure_pages_exist = true` akan merah). Tidak ada tautan ke H05 sebelum 6.9c.

### C2. Portal POST `portal/aset/{assetNumber}/usulan`
- Middleware `['throttle:portal-page','portal.json']`, nama `portal.proposal.store`.
- Controller (pola `finish()`): `PortalVisit::fromRequest()`; `PortalAssetLookup::assetNumber()` (null -> `PortalJsonError::response('not_in_po')` tanpa kueri); `array_intersect_key(PortalRequest::jsonObject($request) ?? [], array_flip(['status_id','note']))`; `$responder->run('portal.proposal.store', $visit, fn () => ..., 201)` yang memanggil `$recorder->propose($visit->session->id, $visit->presentedHash, $number, $data, $visit->now)`. TANPA `DB::transaction`, TANPA bacaan sesudah middleware, TANPA validasi kedua. Badan non-objek menjadi `[]` dan penulis menjawab `status_id:[required]`.
- Pemetaan (sudah ada, tanpa ubahan): sukses 201 `{result:'proposed'}`; `not_in_po` 404; `session_ended` 403 tanpa invalidate; `invalid` 422 `{reason:'invalid', errors:{status_id:[required|invalid_type|invalid], note:[invalid_type|too_long]}}`; `not_started`, `not_worked_in_session`, `proposal_pending`, `proposal_limit`, `status_changed`, `po_changed`, `concurrency_retry` 409 `{reason}`; bukan JSON 406; CSRF 419; batas laju 429; galat lain 500 `server_error`.
- Urutan kunci milik `propose()`, tidak diubah: [luar transaksi] isian murni -> baris PO sesi -> status tujuan; BEGIN -> aset X (pernyataan pertama) -> PO X -> baris PO X -> baris kerja X (kunci utama) -> sesi X PALING AKHIR -> periksa ulang sesi -> bacaan biasa slot + hitungan -> INSERT. UNIQUE `vsp_pending_asset_unique` ditangkap di luar transaksi sebagai `proposal_pending`.
- Isian salah dengan nomor aset sah selalu 422 sebelum `plan()`, baik aset ada di PO atau tidak (tidak ada oracle keberadaan).

### C3. H04 `PortalWorkItemPayload`
Tambah `can.propose` dan `propose_blocked_reason` lewat fungsi murni yang sama (M5) dan `pendingForAsset`. Kueri naik +2 (konstan). Test B1, B2, B21 diperbarui.

### C4. Petugas POST Setujui / Tolak
- Rute (grup `web`): `purchase-orders/{purchaseOrder}/status-proposals/{statusProposal}/approve` dan `/reject`, nama `purchase-orders.status-proposals.approve|reject`, `->whereUuid(['purchaseOrder','statusProposal'])->scopeBindings()->middleware(['tenant','can:decideStatusProposal,purchaseOrder'])`. Nama parameter `statusProposal` (BUKAN `grant`/`proposal`; `Route::bind('grant')` global).
- Relasi baru `PurchaseOrder::statusProposals(): HasMany` (hanya dibaca; docblock: ditulis hanya `VendorWorkRecorder`/`VendorProposalDecider`). K14 dan K16 diperluas.
- `PurchaseOrderPolicy`: `decideStatusProposal(User, PurchaseOrder)` dan `viewStatusProposals(User, PurchaseOrder)` = `has('vendor.status-proposal.approve') && has('maintenance.view')`, literal LANGSUNG di badan method.
- `App\Http\Controllers\PurchaseOrders\StatusProposalController`: `$note = is_string($v = $request->input('note')) ? $v : ''` (TANPA FormRequest; aturan catatan satu sumber di `VendorProposalDecider::normalizeNote()`); `ConcurrencyFailure::attempt('status_proposal.approve', ['purchase_order_id'=>..., 'status_proposal_id'=>..., 'user_id'=>...], fn () => $decider->approve(...))` (konteks hanya id); gagal -> toast `error` `ui.status_proposal.flash.concurrency_retry` + `back(303, fallback: route('purchase-orders.show', $purchaseOrder))`, klien JSON 409 `{message, reason:'concurrency_retry'}`; sukses -> toast success `approved|rejected`, `redirect()->route('purchase-orders.show', $purchaseOrder, 303)`.
- Urutan kunci milik pemutus, tidak diubah (aset pernyataan pertama -> usulan kunci utama -> [Setujui: savepoint `change()`] -> UPDATE usulan -> INSERT Tindak Lanjut). Tidak pernah mengunci PO, sesi, atau Mitra.
- Isolasi: PO tenant lain 404; usulan PO lain (tenant sama) 404 (`scopeBindings`); usulan tenant lain 404; uuid tak sah 404; tanpa kapabilitas 403. Binding mendahului `can`: bukan pemegang yang memakai id usulan PO lain mendapat 404, bukan 403 (diterima; uuid7 tidak dapat ditebak).

### C5. `VendorProposalException::render()` / `report()` (pola `PurchaseOrderException`, `WorkSessionException`)
- `render(Request)`: (1) `PortalPaths::matches($request)` -> null (MAJOR-1 opsi A); (2) `reason === null` -> null; (3) `VALIDATION_REASONS` -> render `ValidationException::withMessages(['note' => __("ui.status_proposal.errors.{$reason}", ['max'=>NOTE_MAX])])` (Inertia 302 back + `errors.note`, atau JSON 422); (4) `CONFLICT_REASONS` -> JSON (`expectsJson && !X-Inertia`): 409 `{message, reason}`, selain itu `Inertia::flash('toast',['type'=>'info','message'=>__("ui.status_proposal.flash.{$reason}")])` + `back()`.
- `report()`: reason null -> `false` (tetap galat); ada reason -> `Log::info($message, ['reason'=>$reason])` lalu `true`.
- `PortalWriteResponder` TIDAK diubah (DA-16): `VendorProposalException` tanpa reason (hook model) jatuh ke cabang `Throwable` -> ERROR + 500 `server_error`.

### C6. Penyaji foto vendor sisi petugas (Q8 = A)
- `Route::get('purchase-orders/{purchaseOrder}/vendor-photos/{photo}', [StatusProposalPhotoController::class,'show'])->name('purchase-orders.vendor-photos.show')->whereUuid(['purchaseOrder','photo'])->middleware(['tenant','can:viewStatusProposals,purchaseOrder'])`; `{photo}` string tanpa binding implisit.
- Pencarian berlapis, semua kegagalan `abort(404)` identik: foto (TenantScope; pastikan modelnya bertenant, bila tidak jaga tenant di langkah berikut) -> baris kerja dengan `purchase_order_id` = PO -> `VendorPhotoFiles::belongsToItem()` -> `exists()` -> `response()`.
- Header lewat `VendorPhotoFiles::response()` (`image/jpeg` inline, `nosniff`, `private, no-store`, CSP `PortalResponseHeaders::PHOTO_POLICY` persis); tanpa `temporaryUrl`/`Storage::url`; tanpa throttle (pola `PurchaseOrderDocumentController`, DA-9). Mencakup semua foto baris kerja PO.

### C7. Payload tab dan angka (Detail PO)
- `App\Support\VendorProposals\StatusProposalScreenPayload` (di direktori pemutus agar K16 memindainya), disuntik ke `PurchaseOrderDetailPayload`.
- Keluaran baru: `tabs.status_proposals` HANYA bila `can('viewStatusProposals')` (Q6; mengubah test lama `PurchaseOrderScreenTest:339,341`, `WorkSessionScreenTest:118`); `can.view_status_proposals`; `status_proposals` (list atau null; null = NOL kueri pada `vendor_status_proposals`); `pending_proposal_count` (int bila `viewStatusProposals` ATAU `canCancel()`, satu `count` lewat `pendingForOrder`; selain itu null tanpa kueri; Q-B3, DA-2).
- Kunci baris PERSIS: `id, asset{id, asset_number, name}, status_at_proposal, current_status, proposed_status` (masing-masing `StatusBadgePayload::for`), `vendor_note, work{work_note, is_unrepairable, urgent_note}, photos{before:[{id,url}], after:[{id,url}]}, session_label` (SPK), `created_at, decision, auto_rejection` (null atau kode), `decided_by_name` (otomatis = pembatal, Q-B4), `decided_at, decision_note, approve_blocked_reason, can{approve, reject}`. Tanpa `tenant_id`, `token_hash`, `ip_hash`, `pending_asset_id`, `purchase_order_item_id`, `vendor_work_item_id`, id pengguna.
- `approve_blocked_reason` = teks `__("ui.status_proposal.flash.{reason}")` dari `VendorProposalDecider::approveBlockingReason()` atas aset TANPA kunci (petunjuk), hanya usulan menunggu, selain itu null. `can.approve` = menunggu DAN alasan null; `can.reject` = menunggu; usulan final (termasuk otomatis) keduanya false.
- Kueri konstan (±11): usulan PO dengan `with([...])`, SATU kueri foto `whereIn('vendor_work_item_id')`, satu `count`. WAJIB menyertakan `active_purchase_order_id` di daftar kolom aset (kalau tidak `approveBlockingReason` diam-diam menjawab `po_not_active`; dijaga S13c). Urutan di PHP: menunggu dulu, lalu `created_at` menurun, lalu `id` menurun. Foto untuk semua baris (DA-10).

### C8. Scope bersama
- `VendorStatusProposalBuilder::pendingForOrder(string $orderId)` = `where('purchase_order_id')->where('decision', Menunggu)`; `pendingForAsset(string $assetId)` = `where('pending_asset_id')`; keduanya tanpa kunci.
- `VendorProposalDecider::rejectPendingForEndedOrder()` memakai `pendingForOrder(...)->pluck('asset_id','id')` (teks SQL tetap memuat kedua `where`, jadi detektor SQL `WorkSessionConcurrencyMySqlTest:373` tetap cocok; WAJIB dijalankan ulang). `VendorWorkRecorder::hasPendingProposal()` memakai `pendingForAsset(...)->exists()`.

### C9. Teks `lang/id/ui.php` (grup `status_proposal`)
`flash.{approved, rejected, already_decided, po_not_active, same_status, status_unavailable, asset_locked, concurrency_retry}`; `errors.{note_required, note_too_long}` (`:max`); `auto_rejected.*` sudah ada. `lang/id/portal.php` TIDAK berubah.

## 3. Katalog test

**Konvensi:** Pest `--fail-on-warning`; setiap test dibuktikan merah lewat mutasi lokal (tidak di-commit) dan DICATAT di berkas bukti; PO aktif hanya lewat inti Lifecycle (bukan `statusOnlyForMapTests()`), Batal lewat pintu publik `cancel()`; test portal memakai `UsesPortalBrowser`; test jejak pengecualian juga dijalankan dengan `-d zend.exception_string_param_max_len=0 -d zend.exception_ignore_args=1`; test MySQL: `RequiresMySqlTestDatabase`, `#[Group('mysql')]`, `withoutVite()`, `waitUntilBlocked`, 5x berturut-turut; `test_h7` dan `test_b2` merah lokal karena `public/hot` (dicatat, bukan diperbaiki).

### D1. Portal SQLite (`tests/Feature/Portal/PortalProposalRoutesTest.php`)
| No | Data awal | Hasil konkret | Dicegah / mutasi merah |
|---|---|---|---|
| S1 | PO Dalam Pengerjaan, aset A selesai di sesi S; 3 status dapat diusulkan + 1 milik proses + 1 nonaktif + 1 dibuang; usulan menunggu A dari sesi lain PO sama | GET 200 komponen `portal/proposal`; kunci rekursif PERSIS (C1); `statuses` = 3; respons TIDAK memuat nama tenant, `po_number`, harga, `decision_note` sentinel "RAHASIA-PETUGAS" (wajib ADA di DB sebelum GET), nama petugas, uuid PO/aset/tenant. Mutasi: tambah `from_status` | Kebocoran ke vendor |
| S1b | Usulan menunggu A milik PO LAIN (data lama via `DB::table`) | `pending` null; `can.propose` false; `propose_blocked_reason = proposal_pending`. Mutasi: buang filter `purchase_order_id` | Bocor usulan PO lain |
| S2 | Bukan nomor aset; aset PO lain; tenant lain; fiktif (ketiganya sungguh ada kecuali fiktif) | 404 `portal/error`, badan identik (nonce dinormalisasi); bukan nomor aset: NOL kueri | Oracle keberadaan |
| S3 | `DB::listen` | Kueri GET sama untuk 1 vs 20 status dan dengan/tanpa usulan menunggu | N+1 |
| S4 | H04 pada keadaan: belum mulai, berjalan, selesai di sesi ini, selesai di sesi lain, ada usulan menunggu, batas 5 | `can.propose`/`propose_blocked_reason` = `proposeBlockingReason()` per keadaan; kunci H04 bertambah dua; B1, B2, B21 diperbarui. Mutasi fungsi murni merahkan S4 dan A13 | Aturan kedua |
| S5 | POST sah | 201 `{result:'proposed'}`; 1 baris menunggu `work_session_id = S`; status aset dan riwayat tidak berubah. Mutasi: id sesi lain | |
| S6 | Tiap alasan: `not_in_po` (3 bentuk), `not_started`, `not_worked_in_session`, `proposal_pending`, `proposal_limit` (ke-6), `status_changed`, `invalid` | HTTP dan badan persis (C2); badan tanpa isi input (sentinel `note`); tiap kasus diawali asersi keadaan DB pemicunya | Pemetaan salah / 500 |
| S7 | Badan bukan JSON, larik `[1]`, objek tanpa `status_id`, `status_id: 5`, `"abc"`, uuid fiktif, uuid nonaktif, `note: []`, catatan 2001 karakter, kunci asing (`tenant_id`, `purchase_order_id`) | 422 `errors` persis; kunci asing dibuang (usulan lahir di PO sesi); `portal_session_data` tidak berubah. Mutasi: hapus `array_intersect_key` (spy recorder) | Pemantulan input, kunci asing |
| S8 | Sesi berakhir (ditutup, lewat 60 hari, token diganti, PO Selesai) + isian salah | POST 403 `session_ended` (bukan 422), tanpa invalidate; GET H05 sesudahnya = H07 yang tepat | Urutan sesi sebelum isian |
| S9 | B18: `DB::listen` + `TransactionBeginning` | Tepat 1 BEGIN; pernyataan pertama menyentuh `assets ... for update`. Mutasi: `DB::transaction` di controller | |
| S10 | UNIQUE lapis akhir lewat HTTP: bind subkelas recorder dengan `hasPendingProposal` = false; usulan menunggu sudah ada | 409 `proposal_pending` (bukan 500); baris tetap 1 | UNIQUE bocor 500 |
| S11 | Tanpa `X-Portal-Xsrf`; tanpa `Accept: application/json`; sesudah batas `portal-page` | 419; 406; 429 | |
| S12 | B22 diperluas | `TenantContext` kosong sesudah GET/POST rute baru | Bocor konteks |
| S13p | 500 dari `propose` (hook model dipaksa melempar `VendorProposalException` tanpa reason) | 500 `server_error`; log ERROR; jejak tanpa sidik/cookie (setelan dipaksa lalu dipulihkan). Mutasi: hapus `#[SensitiveParameter]` | |
| S14p | B19 diperluas: `VendorProposalException` (konflik, validasi, tanpa reason) dari `/portal/_t/throw` | JSON 500 `server_error` tanpa `Location`; halaman 500 portal; cookie sesi portal tidak bertambah; tanpa teks `ui.status_proposal.*`. Mutasi: hapus cabang `PortalPaths::matches` | |

### D2. Petugas SQLite (`tests/Feature/VendorProposals/StatusProposalHttpTest.php`)
| No | Data awal | Hasil konkret | Dicegah / mutasi |
|---|---|---|---|
| S15 | 7 peran x {approve, reject, foto, GET Detail PO} | Hanya Inventaris: approve/reject 303, foto 200, tab ada; peran lain 403 dan tab tidak ada; DB tidak berubah pada 403. Kontrol positif wajib | Wewenang bocor |
| S16 | Setujui sah; aset dalam PO aktif (inti Lifecycle) | 303 ke Detail PO; toast success `approved`; status berubah; 1 riwayat `source_type=vendor_proposal`; usulan `disetujui`; 1 Tindak Lanjut; `active_purchase_order_id` tetap | Asersi DB |
| S17 | Tolak sah | 303; status tetap; riwayat 0; `ditolak`; `auto_rejection` null; 1 Tindak Lanjut | |
| S18 | `already_decided` (ganda; sesudah Batal sungguhan), `same_status`, `status_unavailable`, `asset_locked` (probe), `po_not_active` (data lama via `UnguardedProbe`) | Inertia: 302 back + toast `info` teks `ui.status_proposal.flash.{reason}`; JSON 409 `{message, reason}`; tanpa 500; DB tidak berubah. Mutasi: hapus `render()` | Konflik jadi 500 |
| S19 | Catatan kosong, spasi, `note:[]`, 1001 karakter | Inertia 302 + `errors.note`; JSON 422; 0 kueri `assets ... for update`. Mutasi: hapus cast `note` | |
| S20 | Pemutus tiruan melempar `QueryException` 40001/1213 di closure | Inertia 303 back + toast `error` `concurrency_retry`; JSON 409; satu WARNING dengan konteks HANYA `action, purchase_order_id, status_proposal_id, user_id, exception, message`. Mutasi: hapus `attempt` | Deadlock jadi 500 |
| S21 | Usulan PO lain (tenant sama); usulan tenant lain; uuid fiktif; PO tenant lain | 404 semua (Inventaris); usulan target tetap menunggu (wajib ADA via `DB::table`). Mutasi: hapus `scopeBindings()` | Lintas PO/tenant |
| S22 | `report()` | Konflik dan validasi: 1 INFO, konteks `{reason}`, tanpa teks catatan; reason null dilaporkan sebagai galat | |
| S23 | B18 petugas | Approve: 1 BEGIN; pernyataan pertama `assets ... for update`, kedua `vendor_status_proposals ... for update`; 1 SAVEPOINT; tanpa kunci `purchase_orders`/`work_sessions`. Mutasi: `DB::transaction` di controller | |
| S24 | Detail Aset sesudah Setujui | Linimasa `source = vendor_proposal` | |

### D3. Payload dan foto SQLite (`StatusProposalScreenPayloadTest.php`, `StatusProposalPhotoTest.php`)
| No | Data awal | Hasil konkret | Mutasi |
|---|---|---|---|
| S25 | PO dengan 4 usulan: menunggu (dapat disetujui), menunggu (aset milik proses), disetujui, ditolak otomatis sesudah Batal PO kedua | Kunci baris PERSIS (C7) tiap jenis; urutan menunggu dulu lalu `created_at` menurun; baris otomatis: `auto_rejection='po_dibatalkan'`, `decided_by_name` = pembatal, `decision_note` = alasan batal, `can` false/false, `approve_blocked_reason` null; baris milik proses: `can.approve` false, alasan teks `asset_locked`, `can.reject` true | Fixture memuat tiap jenis |
| S13c | Usulan menunggu pada PO aktif sungguhan | `approve_blocked_reason` null, `can.approve` true | Buang `active_purchase_order_id` dari `with('asset:...')` |
| S26 | `DB::listen` | Kueri sama untuk 1 vs 10 usulan (dengan foto); Auditor: 0 kueri `vendor_status_proposals`; Admin/Sarpras: tepat 1 (`count`); Inventaris: daftar + 1 count | Kueri foto per baris |
| S27 | Kebocoran | JSON tanpa `token_hash`, `ip_hash`, `tenant_id`, `pending_asset_id`, `vendor_work_item_id`, id pengguna; catatan vendor `<img src=x onerror=...>` terkirim apa adanya sebagai string | |
| S28 | `pending_proposal_count` | Inventaris = 2; Admin/Sarpras pada PO masih dapat dibatalkan = 2; Admin pada PO Dibatalkan = null (tanpa kueri); Auditor = null; sama dengan jumlah yang ditolak `rejectPendingForEndedOrder` saat Batal | Count tanpa filter `decision` |
| S29 | Foto sah | 200, header persis (`image/jpeg`, `inline`, `nosniff`, `private, no-store`, CSP = `PHOTO_POLICY`) | |
| S30 | Foto PO lain (tenant sama), tenant lain, uuid fiktif, path milik baris kerja lain, berkas hilang | 404 identik (badan dan header); foto PO lain dan tenant lain wajib ADA | Buang filter `purchase_order_id` |
| S31 | Test lama ditulis ulang | `PurchaseOrderScreenTest:339,341`; `WorkSessionScreenTest:118`; `PortalWorkRoutesTest` B1/B2/B21; `PortalStaticGuardTest` K12 (11 -> 13); dicatat di berkas bukti | |
| S32 | Regresi scope | `CancelRejectsProposalsTest` A17, A20, A21 dan `VendorProposalProposeTest` hijau tanpa ubahan; hitungan A21 tetap. Mutasi: `pendingForOrder` tanpa filter `decision` | |

### D4. MySQL (`StatusProposalHttpMySqlTest.php`; tiap test 5x berturut-turut)
| No | Skenario | Hasil | Penjaga dilepas |
|---|---|---|---|
| M139 | HTTP POST usulan selagi penahan memegang X baris aset (`innodb_lock_wait_timeout` 2 detik) | 409 `concurrency_retry`; 0 baris usulan; 1 WARNING tanpa sidik | Panggil `propose` tanpa `PortalWriteResponder` -> 500 |
| M140 | HTTP POST Setujui selagi penahan memegang X baris aset | Toast `error` `concurrency_retry` (303); 0 riwayat; usulan menunggu, slot terisi; 0 Tindak Lanjut | Hapus `ConcurrencyFailure::attempt` -> 500 |
| M148 | HTTP POST Setujui selagi penahan memegang X baris `master_statuses` tujuan (1205 di savepoint, pola M137b) | Toast `concurrency_retry`; status, riwayat, usulan, Tindak Lanjut tidak berubah; kontrol positif: Setujui ulang sesudah penahan lepas sukses | Sama dengan M140 |

Sesudah itu grup `mysql` PENUH dijalankan ulang (scope rejector disentuh); wajib hijau: `WorkSessionConcurrencyMySqlTest` (detektor SQL :373), `VendorProposalConcurrencyMySqlTest` M141-M147, `PortalWorkMySqlTest`.

## 4. Penjaga statis
| Kode | Berkas | Isi |
|---|---|---|
| K12 | `PortalStaticGuardTest` | angka 11 -> 13; rute baru wajib `portal.session` + `portal-page`; POST wajib `portal.json` |
| K1, K6, K13 | idem | otomatis memindai controller dan payload baru |
| K14+ | `VendorProposalSingleWriterGuardTest` | tambah pola `statusProposals\(\)\s*->\s*(create\|forceCreate\|createMany\|createQuietly\|save\|saveMany\|firstOrCreate\|updateOrCreate\|update\|delete)\s*\(` sebagai penulis terlarang di semua berkas; fixture per pola |
| K16+ | `WorkSessionLockPatternGuardTest` | tambah `statusProposals\(\)[^;]*?(?:lockForUpdate\|sharedLock)\s*\(` ke `FORBIDDEN_PATTERNS` dan pola direktori pemutus; fixture |
| K18 (baru) | `PendingProposalQueryGuardTest` | (a) `where(` kolom `decision` di `app/` HANYA di `VendorStatusProposalBuilder`; (b) `where('pending_asset_id'` HANYA di builder dan model; (c) `pendingForOrder(`/`pendingForAsset(` bertemu `lockForUpdate`/`sharedLock` dalam satu pernyataan dilarang; (d) badan scope tanpa kunci; (e) tidak lulus kosong: `pendingForOrder(` ada di pemutus DAN payload, `pendingForAsset(` di recorder DAN payload portal; fixture tiap pola |
| Policy | `PolicyCapabilityGuardTest` | otomatis atas dua method baru |
| B17/H9 | `PortalJsonContractTest`/`PortalStaticGuardTest` | tidak berubah, tetap dijalankan |

## 5. Urutan kerja Sonnet dan bukti

**Aturan umum:** branch `feat/293-vendor-proposal-routes` sudah dibuat sesi utama; JANGAN ganti branch, commit, push, atau `git add` folder utuh. Berkas milik pemilik tidak boleh disentuh: `.tmp-transfer/`, `Claude outputs/`, `.figcraft` di akar, `database/seeders/Dummy*Seeder.php`, `database/seeders/data/`, `tests/Feature/Seeders/`, `public/hot`. JANGAN `migrate:fresh` pada `inventory_yakobus`. MySQL Laragon dinyalakan bila perlu lalu DIMATIKAN dan dilaporkan. Bila menemukan bentrok dokumen atau butuh keputusan desain: BERHENTI dan lapor.

**TAHAP 1: semua pintu tulis**
1. Scope `pendingForOrder`/`pendingForAsset`; rejector dan recorder memakainya; K18.
2. `VendorProposalException::render()/report()` + teks `ui.status_proposal.flash/errors`.
3. Policy, relasi `PurchaseOrder::statusProposals()`, rute approve/reject, `StatusProposalController`, K14+ dan K16+.
4. Rute Portal GET/POST, `PortalProposalController`, `PortalProposalPayload`, H04 `can.propose`, K12 (13).
5. Test S1-S14p, S15-S24, S32; jalankan ulang `tests/Feature/Portal`, `VendorProposals`, `VendorWork`, `WorkSessions`, `PurchaseOrders` (juga dengan setelan jejak produksi).
6. BERHENTI untuk **review tengah Opus**.

**TAHAP 2: pintu baca, MySQL, dokumen**
1. `StatusProposalScreenPayload` + integrasi Detail PO. 2. Rute dan controller foto petugas. 3. Test S25-S31 (termasuk menulis ulang test lama). 4. M139, M140, M148 (5x), lalu grup `mysql` penuh. 5. Dokumen (§6) dan rantai pemeriksaan: Pint, PHPStan, `php artisan test --fail-on-warning`, `migrate:fresh --seed` di database uji, `npm run check`, `types:check`, `npm run build`, vitest `resources/js/portal` dan `pages/purchase-orders`. 6. **Review akhir Opus.**

**Bukti (laporan 6.9b-1 hilang, jadi bukti WAJIB tinggal di repo):** Sonnet menulis dan memperbarui `docs/handoff/2026-11-17-fase-6-9b2-bukti.md` SEPANJANG kerja: (1) tabel mutasi: No test | berkas:baris | bentuk mutasi persis | test merah + pesan asersi | dipulihkan dan hijau (ya/tidak); (2) ringkasan perintah dan angka (test, lulus, dilewati, gagal, asersi) per tahap; (3) hasil 5 run MySQL per test; (4) test lama yang ditulis ulang dan alasannya; (5) temuan atau keputusan yang menunggu pemilik. Di akhir SETIAP tahap kirim SATU `SendMessage` ke `main` berisi jalur berkas bukti + ringkasan 10 baris; berkas bukti tetap sumber kebenaran bila pengiriman gagal. Berkas bukti ikut PR (G-337).

## 6. Dokumen di PR yang sama
- `docs/ROADMAP.md`: 6.9b-1 `[x]` (PR #292, 5cbf283, CI hijau); 6.9b-2 `[~]` lalu `[x]`; baris 6.9c: payload tab dan `pending_proposal_count` sudah di 6.9b-2 (6.9c = klien + Blueprint/IA 7.5 + U6.9 layar); **G-336** = Q-C1/Q-C2 + DA-6.9b2-1..16; **G-337** = bukti, mutasi, batas; §6 utang (teks H05 di 6.9c; risiko inferensi status; data lama slot PO lain); §24.
- `CLAUDE.md`: baris status; konvensi baru (kontrak H05, rute petugas, `VendorProposalException::render/report`, `StatusProposalScreenPayload` dengan kolom `active_purchase_order_id` wajib, `pending_proposal_count`, penyaji foto petugas, scope `pendingForOrder`/`pendingForAsset`, K18, K14+, K16+).
- `docs/architecture/database-schema.md`: tanpa perubahan skema; catatan relasi `statusProposals()` bila bagian relasi memuatnya.
- `docs/prd/07-mitra-po-pemeliharaan.md`: catatan tafsir FR-15/BR-43 ("sedang dikerjakan pada sesi tsb" = baris kerja berjalan atau selesai di sesi ini, Q3; satu usulan menunggu per aset, maks 5 per baris kerja, Q4; "catatan wajib" = catatan keputusan petugas, m-4). Blueprint dan IA 7.5 tetap di 6.9c.
- `docs/adr/0013-akses-vendor.md`: catatan perubahan butir 14 (Q7 = A): H05 memuat id + nama status yang dapat diusulkan dan usulan menunggu PO sesi (nama status, catatan vendor, waktu), tanpa keputusan, pelaku, atau usulan PO lain; ditambah kalimat Q-C2 (status sekarang dapat ditebak dari status yang tidak muncul; diterima). Isi keputusan tidak berubah.
- `docs/handoff/2026-11-15-fase-6-9-rencana.md` §4: penunjuk ke berkas ini.
- `docs/handoff/2026-11-10-uji-asap-fase-6.md`: bagian **U6.9b**: (1) curl POST usulan sah, isian salah, bukan JSON (201/422/406, header keamanan portal); (2) foto vendor sisi petugas di tab baru (CSP sandbox, `no-store`), Admin 403; (3) dua tab petugas Setujui usulan sama: tab kedua toast info; (4) Batal PO dengan usulan menunggu: `pending_proposal_count` sebelum Batal = jumlah yang ditolak otomatis; (5) petugas menutup sesi lalu vendor POST usulan: 403 `session_ended`, muat ulang menampilkan H07.
- `lang/id/ui.php`: C9.

**Default arsitek DA-6.9b2-n:** 1 tidak dipecah (Q-C1 = A); 2 angka N di payload Detail PO dikerjakan di 6.9b-2; 3 dua scope builder satu sumber; 4 `{statusProposal}` + relasi + `scopeBindings`; 5 tanpa FormRequest, nilai non-string = `''`; 6 bentuk `render`/`report` (C5); 7 sukses 303 ke Detail PO dengan toast, retry memakai back 303; 8 `can.approve`/`can.reject` dan `approve_blocked_reason` teks; 9 foto petugas memakai `viewStatusProposals`, semua foto PO, tanpa throttle; 10 foto untuk semua baris, urutan di PHP; 11 `pending` H05 disaring PO, aturan memakai slot saja; 12 `statuses` selalu dikirim, alasan berupa kode; 13 POST mengembalikan 201 `{result}` saja; 14 tanpa teks portal baru; 15 tafsir PRD-07 ditulis di 6.9b-2; 16 responder Portal tidak diubah.

## 7. Risiko dan batas jujur
- Status sekarang dapat ditebak dari daftar H05 (Q-C2, diterima). Data lama (slot berisi usulan PO lain, hanya dari data sebelum 6.9b-1 atau probe): vendor melihat "sudah ada usulan menunggu" tanpa rincian.
- Portal: token dan sidik hanya lewat `PortalVisit` (`#[SensitiveParameter]`, K13); CSP portal tidak berubah; foto petugas di luar `/portal` sehingga header dipasang `VendorPhotoFiles::response()` sendiri (tidak ada middleware CSP global di jalur `web`); penolakan sesi berakhir pada POST tidak menghapus sesi (DA-6.8b-1).
- Halaman `portal/proposal` belum ada sampai 6.9c; URL H05 langsung menimbulkan galat klien (tanpa tautan, diterima). Inventaris masih melihat placeholder tab sampai 6.9c; tab hilang bagi peran lain (Q6).
- Scope rejector menyentuh kode tingkat A yang terbukti; diamankan A17/A20/A21, M141-M147, detektor SQL W-test :373.
- Payload tab bisa besar pada PO terbesar (100 baris x 5 usulan x hingga 20 foto); kueri konstan; pemuatan tertunda = utang 6.9c bila uji asap lambat.
- `back()` bergantung pada Referer; fallback ke Detail PO. Penjaga statis memindai teks (rantai dinamis tidak terjaring). SQLite tidak menguji kunci; antrean InnoDB tidak FIFO, M139/M140/M148 menilai hasil sah, bukan urutan. Binding mendahului `can` (404, bukan 403, untuk id usulan PO lain). Dokumen tidak menjawab apakah layar kembali ke tab Usulan Status sesudah Setujui/Tolak (`?tab=`): diserahkan ke 6.9c.

## 8. Tingkat risiko dan review
Tingkat A untuk seluruh 6.9b-2 (gerbang publik Portal, isolasi tenant dan lintas PO, berkas privat, ubahan pembacaan penolak 6.9b-1). Review Opus tengah di akhir tahap 1 dan akhir di akhir tahap 2. CI (`lint · typecheck · test`, `migrate · seed (MySQL)`, `concurrency (MySQL)`) pemeriksa independen. Haiku tidak menulis test. FigCraft tidak disentuh (frame G10/H05 di 6.9c).
