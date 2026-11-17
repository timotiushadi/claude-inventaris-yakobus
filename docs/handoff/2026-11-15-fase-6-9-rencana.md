# Rencana checkpoint 6.9: usulan perubahan status oleh vendor (disetujui pemilik 15 November 2026)

**STATUS:** rencana final, disetujui pemilik ("setuju semua saran" atas Q1-Q8). Status resmi dibaca dari `docs/ROADMAP.md` §20D. Draf disusun `arsitek-opus` dari `main` 334d575 (seluruh 6.8 dimerge). 6.9a: issue #289, branch `feat/289-vendor-status-proposals-core`. Tingkat A untuk 6.9a dan 6.9b; B untuk 6.9c.

## 0. Keputusan pemilik (15 November 2026)

| No | Keputusan |
|---|---|
| Q1 = A | Tiga PR: 6.9a inti tulis (A), 6.9b server Portal + petugas (A), 6.9c layar (B). |
| Q2 = A | Status yang boleh diusulkan = sama dengan pilihan manual (`ChangeableStatuses`): aktif, belum dibuang, BUKAN status milik proses, bukan status sekarang. Menutup pertanyaan terbuka ROADMAP :2363. Tanpa kolom master baru. |
| Q3 = A | Vendor boleh mengusulkan bila baris kerja aset itu BERJALAN (sesi mana pun) ATAU SELESAI DI sesi ini. Selesai di sesi lama = `not_worked_in_session`; belum dimulai = `not_started`. |
| Q4 = A | Satu usulan MENUNGGU per aset (UNIQUE lewat slot) dan paling banyak 5 usulan per baris kerja (`inventory.vendor_proposal.max_per_item`). Usulan ulang sesudah ditolak boleh. |
| Q5 = A | SCR-G10 = tab "Usulan Status" di Detail PO saja. Menu IA 7.5 dan halaman daftar lintas PO ditunda (dicatat sebagai amandemen Blueprint dan utang; dipertimbangkan bersama menu G11 di 6.10). |
| Q6 = A | Tab "Usulan Status" HANYA bagi pemegang `vendor.status-proposal.approve` + `maintenance.view` (PRD-10 catatan :147, AC-11; pola tab G09 6.7c). Placeholder lama hilang bagi peran lain. |
| Q7 = A | Catatan perubahan ADR-0013 butir 14 (isi keputusan ADR tidak berubah): H05 memuat nama status yang dapat diusulkan (id + nama) dan usulan menunggu milik vendor itu (nama status, catatan vendor, waktu). Ditulis di PR dokumen 6.9 dan G-332 dst. |
| Q8 = A | Rute penyaji foto vendor sisi petugas `purchase-orders/{purchaseOrder}/vendor-photos/{photo}` lewat `VendorPhotoFiles::response()` (pencarian berlapis, 404 identik, tes isolasi). |
| DA-6.9-1..9 | Berlaku (§8). |
| **Tambahan 15-16 November 2026 (6.9b-1, ROADMAP G-334)** | **Usulan basi = A:** saat PO DIBATALKAN (kelak Ditutup, 6.11) semua usulan MENUNGGU milik PO itu otomatis DITOLAK di transaksi Batal yang sama; slot selalu bersih. **Q-B1 = A:** penolakan otomatis TETAP menerbitkan satu Tindak Lanjut. **Q-B2 = A:** 6.9b dipecah 6.9b-1 (penolakan otomatis, `docs/handoff/2026-11-16-fase-6-9b1-rencana.md`) lalu 6.9b-2 (Portal H05 + rute petugas + payload tab + penyaji foto); total empat PR. **Q-B3 = A:** dialog Batalkan memberi tahu "N usulan menunggu akan ditolak otomatis" (6.9c). **Q-B4 = A:** `decided_by` = pembatal, ditandai kolom `auto_rejection` dan dilabeli "otomatis". |

**Cakupan yang ditambahkan oleh rencana (tidak di brief awal):** tabel `follow_up_items` ada di 6.9 menurut ROADMAP :2128/:2165 (BR-45, FR-15, UF-10): Setujui DAN Tolak masing-masing menerbitkan satu baris Tindak Lanjut. Penutupan Tindak Lanjut + layar G11 = 6.10 (`FollowUpCloser`).

## 1. Ringkasan teknis

1. Vendor mengusulkan status baru untuk satu aset induk lewat SCR-H05; usulan disimpan di `vendor_status_proposals`; status aset TIDAK berubah (BR-43, ADR-0013 butir 17).
2. Petugas Inventaris memutuskan di tab Usulan Status. Setujui memanggil `AssetStatusChanger::applyVendorProposal()` dengan sumber baru `vendor_proposal` (teks sudah ada di `lang/id/ui.php:1308`). Itu satu-satunya pengecualian larangan "PO aktif" (G-193). Aturan lain tetap: tujuan aktif dan belum dibuang, bukan milik proses, berbeda dari status sekarang.
3. Dua penulis: `VendorWorkRecorder::propose()` (vendor) dan `VendorProposalDecider` (petugas; satu-satunya pembuat `follow_up_items`).
4. Urutan kunci: usul = urutan tulisan vendor terbukti (aset -> PO -> baris PO -> baris kerja -> sesi PALING AKHIR); putuskan = aset (pernyataan pertama) -> usulan (kunci utama); "masih PO aktif?" dibaca dari penanda `assets.active_purchase_order_id` pada aset terkunci (tanpa kunci PO, tanpa siklus).
5. Tanpa kapabilitas baru; seed tetap 58 / 183.
6. Foto bukti memakai foto H04; tidak ada unggahan baru di H05.

## 2. Temuan dan risiko

- **M-4 `AssetStatusChanger::change()`** (`app/Support/Assets/AssetStatusChanger.php:113-179`) menggabungkan pemeriksaan status-milik-proses dan PO-aktif lewat satu bendera `guardProcessStatuses` (pemeriksaan di `manualChangeBlockingReason()` `:76-89`). Tambah bendera `guardActivePurchaseOrder` (bawaan true) tanpa mengubah perilaku `changeManually`; `AssetStatusChangerTest` dan test G-193 WAJIB dijalankan ulang.
- **M-5 `PortalWriteResponder`** hanya menangkap tiga pengecualian domain; alasan baru WAJIB lewat `VendorWorkException` (masuk `CONFLICT_REASONS`), kalau tidak 500. B17 dan paritas klien merah otomatis bila terlewat.
- **M-6** belum ada penyaji foto vendor sisi petugas (6.8 mengecualikannya): permukaan berkas privat baru (Q8).
- m-3 ERD `vendor_status_proposals ||--o{ follow_up_items` -> `||--o|` (satu Tindak Lanjut per usulan). m-4 "catatan wajib" SCR-G10 = catatan keputusan petugas (wajib untuk Setujui dan Tolak); catatan vendor opsional. m-5 FR-15 tanpa pengecualian: usulan disetujui ke arah "Baik" pun masuk Tindak Lanjut. m-6 nasib usulan menunggu saat PO Dibatalkan (DIGANTI 16 November 2026, 6.9b-1): usulan menunggu otomatis DITOLAK di transaksi Batal (`auto_rejection = po_dibatalkan`, `decided_by` = pembatal, `decision_note` = alasan batal, satu Tindak Lanjut terbuka); Setujui/Tolak sesudahnya = `already_decided`; `po_not_active` hanya tersisa sebagai lapis pertahanan untuk data lama. PO Ditutup: dikerjakan 6.11 lewat kontrak `PendingProposalRejector` yang sama (`PoDitutup`). m-7 dashboard (PRD-11, FR-15) masih fixture (G-209): utang. m-8 URGENT di H04 tidak otomatis jadi usulan/Tindak Lanjut: dicatat untuk 6.10/6.11.
- Risiko teknis: saat Setujui, sisipan `asset_status_histories` memasang kunci bersama di `master_statuses` (FK); Setujui dapat menunggu kunci Admin yang mengedit status; batas tunggu (1205) dijawab 409/toast "coba lagi", bukan 500 (M137b, pola M20); siklus 1213 tidak terbentuk menurut analisis urutan kunci dan tidak berhasil dibangkitkan M137 [koreksi review akhir 6.9a, MINOR-2]. `change()` membuka savepoint: penolakan `AssetStatusException` dipetakan ulang di dalam transaksi luar lalu dilempar ulang, jangan ditelan.

## 3. Rencana 6.9a: inti tulis (TINGKAT A; review Opus tengah + akhir; MySQL wajib)

### 3.1 Migrasi

**`2026_11_1x_010001_create_vendor_status_proposals_table`**

| Kolom | Tipe |
|---|---|
| `id` | uuid |
| `tenant_id` | FK RESTRICT |
| `purchase_order_id` | FK RESTRICT |
| `purchase_order_item_id` | FK RESTRICT |
| `vendor_work_item_id` | FK RESTRICT |
| `asset_id` | FK RESTRICT |
| `work_session_id` | FK RESTRICT (pengusul) |
| `from_status_id` | FK `master_statuses` RESTRICT (status saat diusulkan, dari aset terkunci) [DA-6.9-7] |
| `proposed_status_id` | FK `master_statuses` RESTRICT |
| `vendor_note` | TEXT NULL |
| `decision` | VARCHAR(20): `menunggu` / `disetujui` / `ditolak` (enum `VendorStatusProposalDecision`) |
| `pending_asset_id` | CHAR(36) NULL, TANPA FK; = `asset_id` selama menunggu, NULL sesudahnya |
| `decided_by` | FK users NULL |
| `decided_at` | TIMESTAMP NULL |
| `decision_note` | TEXT NULL |
| `created_at`, `updated_at` | |

Indeks bernama, dibuat SEBELUM kunci asing: `vsp_pending_asset_unique (pending_asset_id)` UNIQUE; `vsp_tenant_decision_idx (tenant_id, decision, created_at)`; `vsp_po_created_idx (purchase_order_id, created_at)`; `vsp_item_idx`; `vsp_work_item_idx (vendor_work_item_id, created_at)`; `vsp_asset_idx`; `vsp_ws_idx`; `vsp_from_status_idx`; `vsp_proposed_status_idx`; `vsp_decided_by_idx`. `down()` = `dropIfExists`; catat jebakan 1553 untuk indeks yang menopang FK bila kelak dibuang sendiri.

**`..._010002_create_follow_up_items_table`**: `id`, `tenant_id` FK, `vendor_status_proposal_id` FK RESTRICT, `asset_id` FK RESTRICT, `status` (`terbuka`/`ditutup`, enum `FollowUpStatus`), `closed_by` FK users NULL, `closed_at` NULL, `closed_note` TEXT NULL, `created_at`, `updated_at`. Asal baris (disetujui/ditolak) DITURUNKAN dari `decision` usulan, tidak disalin [DA-6.9-6]. Indeks: `fui_proposal_unique (vendor_status_proposal_id)` UNIQUE (menopang FK: jebakan 1553), `fui_tenant_status_idx (tenant_id, status, created_at)`, `fui_asset_idx`, `fui_closed_by_idx`. Kolom penutupan dibuat sekarang tanpa penulis sampai 6.10.

### 3.2 Kelas

- `App\Models\VendorStatusProposal`: `BelongsToTenant`, `HasUuids`, PHPDoc lengkap; kolom definisi tak berubah; kolom keputusan (`decision`, `decided_by`, `decided_at`, `decision_note`, `pending_asset_id`) hanya di `unlocking()`, sekali, hanya `menunggu` -> `disetujui|ditolak`; invarian `menunggu` <=> `pending_asset_id = asset_id`; hook `creating` mencocokkan tenant, aset, PO sumber (membandingkan, TIDAK mengadopsi); builder menolak ubah/hapus massal; hapus ditolak.
- `App\Models\FollowUpItem`: pola sama; `creating` mensyaratkan usulan sudah diputuskan, aset dan tenant sama, status `terbuka`; kolom penutupan hanya di `unlocking()` (untuk 6.10).
- Factory untuk keduanya. Enum: `AssetStatusChangeSource::VendorProposal = 'vendor_proposal'`, `VendorStatusProposalDecision`, `FollowUpStatus`.
- `AssetStatusChanger`: `change()` mendapat `bool $guardActivePurchaseOrder = true` (pemeriksaan milik-proses dipisah dari PO-aktif; `manualChangeBlockingReason()` tidak berubah perilaku); metode publik baru `applyVendorProposal(Asset $asset, MasterStatus $target, User $by, string $proposalId, string $note): AssetStatusHistory` (wajib di dalam transaksi: `LogicException` bila tidak; memanggil `change(..., VendorProposal, $proposalId, $note, guardProcessStatuses: true, guardActivePurchaseOrder: false)`); docblock `:63-68` diperbarui.
- `ProposableStatuses` (pola `ChangeableStatuses`): `isProposable(?MasterStatus)` (aktif, belum dibuang, bukan `isOwnedByProcess()`), `listFor(Asset)` tanpa status sekarang.
- `VendorWorkRecorder::propose(string $sessionId, #[SensitiveParameter] string $presentedHash, string $assetNumber, array $data, CarbonInterface $now): VendorStatusProposal` [DA-6.9-1]. Urutan: (1) [luar trx] `normalizeProposal($data)` (murni: `status_id` string uuid wajib; `note` string|null di-trim, <= `vendor_proposal.note_max` 2000); `plan()` -> aset di antara baris PO sesi (`not_in_po`); status tujuan dibaca biasa: tidak ada/tidak dapat diusulkan -> `invalid {status_id:[invalid]}`. (2) BEGIN -> `lockTarget()` APA ADANYA (aset pernyataan pertama -> PO -> baris PO -> baris kerja -> sesi PALING AKHIR -> periksa ulang sesi: kepemilikan, tertutup, habis, `hash_equals`, `statusAllowsSessions`) -> `session_ended`. (3) bacaan biasa SESUDAH kunci: id usulan menunggu lewat slot (tanpa kunci rentang) dan jumlah usulan baris kerja. (4) `proposeBlockingReason(?VendorWorkItem, string $sessionId, bool $hasPending, int $count)` (murni) -> `not_started` / `not_worked_in_session` / `proposal_pending` / `proposal_limit`. (5) status sekarang dari aset terkunci; tujuan = sekarang -> `status_changed` (409). (6) INSERT. UNIQUE `vsp_pending_asset_unique` ditangkap DI LUAR transaksi sebagai `proposal_pending`. Tidak mengunci Mitra dan tidak mengunci baris status secara eksplisit; INSERT usulan memasang kunci BERSAMA pada baris induk lewat kunci asing (`master_statuses`, `tenants`, `users`) [koreksi review tengah 6.9a, MINOR-4]. Alasan baru WAJIB `VendorWorkException` masuk `CONFLICT_REASONS` (M-5).
- `VendorProposalDecider` (baru; `approve(VendorStatusProposal, User, string $note)` dan `reject(...)`): (1) [luar] catatan di-trim, wajib, <= 1000 (pola `ChangeAssetStatusRequest`); id aset usulan dibaca tanpa kunci. (2) BEGIN -> aset X lewat kunci utama (pernyataan pertama) -> usulan X lewat kunci utama -> periksa `decision = menunggu` (kalau tidak `already_decided`) dan `asset_id` cocok. (3) Setujui saja: `approveBlockingReason(proposal, lockedAsset, current, target)` (murni): `asset.active_purchase_order_id !== proposal.purchase_order_id` -> `po_not_active` (penanda pada aset terkunci, K-1); tujuan tidak aktif/dibuang -> `status_unavailable`; tujuan = sekarang -> `same_status`; status sekarang milik proses -> `asset_locked`. (4) Setujui -> `applyVendorProposal()` (savepoint; `AssetStatusException` dipetakan ke alasan yang sama lalu dilempar). (5) usulan diperbarui di `unlocking()` (keputusan, pelaku, waktu, catatan, slot dikosongkan). (6) INSERT `follow_up_items` (`terbuka`). Tolak: urutan sama tanpa langkah 3-4. Dipanggil sebagai transaksi terluar (syarat docblock); kegagalan konkurensi diserahkan ke pemanggil.
- Konfigurasi: `inventory.vendor_proposal.note_max = 2000`, `max_per_item = 5`.

### 3.3 Diagram urutan kunci

```
Usul (vendor):    aset -> PO -> baris PO -> baris kerja -> SESI | bacaan slot -> INSERT
Setujui/Tolak:    aset -> usulan -> [status: bacaan biasa + S lewat FK saat INSERT riwayat] -> UPDATE usulan -> INSERT tindak lanjut
Batal PO (baru 6.9b-1): semua aset -> PO -> semua baris PO -> [bacaan biasa usulan menunggu -> usulan X terurut -> UPDATE usulan -> INSERT tindak lanjut] -> SESI
Batal PO (lama 6.9a):  semua aset -> PO -> semua baris PO -> SESI         (tidak menyentuh usulan)
Mulai (lama):     semua aset -> PO -> semua baris PO -> baris kerja -> SESI
Buka sesi (lama): PO -> sesi lama
Tutup/Terbitkan Ulang (lama): sesi
```
Tidak ada siklus: semua jalur yang menyentuh aset mengunci aset lebih dulu; pemutus tidak pernah mengunci PO maupun sesi; usulan hanya dikunci pemutus, sesudah aset.

### 3.4 Penjaga statis

K14 `VendorProposalSingleWriterGuardTest` (hanya `VendorWorkRecorder` membuat dan `VendorProposalDecider` memutuskan `vendor_status_proposals`; hanya pemutus membuat `follow_up_items`; fixture kontrol positif); K15 `applyVendorProposal(` hanya dipanggil pemutus; K16 `WorkSessionLockPatternGuardTest` diperluas ke direktori pemutus (dilarang `where('asset_id'|'pending_asset_id'|'purchase_order_id'|'vendor_work_item_id')->lockForUpdate()`); K13 berlaku untuk parameter baru; `VendorWorkSingleWriterGuardTest` diperbarui.

## 4. Rencana 6.9b: server (TINGKAT A; review Opus tengah + akhir)

> **RENCANA FINAL 6.9b-2 (17 November 2026, ROADMAP G-336):** bagian server Portal H05, rute petugas, payload tab, dan penyaji foto petugas diperinci dan dikoreksi di `docs/handoff/2026-11-17-fase-6-9b2-rencana.md` (bukti pelaksanaan: `docs/handoff/2026-11-17-fase-6-9b2-bukti.md`); bila berbeda, berkas itu berlaku untuk 6.9b-2.

> **DIPECAH 16 November 2026 (Q-B2 = A, ROADMAP G-334):** 6.9b-1 = penolakan otomatis saat Batal (rencana `docs/handoff/2026-11-16-fase-6-9b1-rencana.md`; kontrak `PendingProposalRejector`, kolom `auto_rejection`); 6.9b-2 = SEMUA isi bagian ini di bawah. Perubahan untuk 6.9b-2: payload tab Usulan Status menambah `auto_rejection` (null atau kode) di samping `decision`, `decided_by_name` (= pembatal), `decided_at`, `decision_note` (= alasan batal); klien memakai label `ui.status_proposal.auto_rejected.*`; `can.approve`/`can.reject` false karena sudah final.

**Portal** (grup `portal.session`, `throttle:portal-page`; POST + `portal.json`; K12 otomatis): GET `portal/aset/{assetNumber}/usulan` (`portal.proposal.show`; 200 `portal/proposal`; 404 halaman portal identik; H07 403) dan POST `portal/aset/{assetNumber}/usulan` (`portal.proposal.store`; 201 `{result:'proposed'}`). Pemetaan: `not_in_po` 404; `session_ended` 403 (tanpa invalidate); `invalid` + `errors.status_id:[required|invalid_type|invalid]`, `errors.note:[invalid_type|too_long]` 422; `not_started`, `not_worked_in_session`, `proposal_pending`, `proposal_limit`, `status_changed`, `po_changed` 409; `concurrency_retry` 409; `not_acceptable` 406; `csrf_mismatch` 419; `rate_limited` 429; `server_error` 500. Validasi manual PHP murni: badan objek JSON (`PortalRequest::jsonObject`), hanya `status_id` dan `note` diteruskan; `status_id` hilang = `required`, bukan string = `invalid_type`; bukan nomor aset = 404 tanpa kueri; teks tidak dipantulkan.

**Payload** `PortalProposalPayload` (larik literal; kunci persis): `{asset_number, name, brand, model, room, statuses:[{id, name}], pending:{status_name, note, created_at}|null, can:{propose}, propose_blocked_reason, limits:{note_max}}`. TANPA status sekarang, id PO/aset/baris/tenant, nama tenant, keputusan lama, pelaku; jumlah kueri tetap. H04 `PortalWorkItemPayload`: tambah `can.propose` + `propose_blocked_reason` dari fungsi murni yang sama (M5).

**Petugas** (grup `web`, `scopeBindings()`, parameter `{proposal}`, JANGAN `grant`): POST `purchase-orders/{purchaseOrder}/status-proposals/{proposal}/approve` (`purchase-orders.status-proposals.approve`) dan `.../reject`: sukses 303 ke `purchase-orders.show` + flash toast; `note` -> 422 `errors.note`; `already_decided`/`po_not_active`/`same_status`/`status_unavailable`/`asset_locked` -> 302 back + toast info; `ConcurrencyFailure` -> toast "coba lagi"; tenant/PO lain -> 404; tanpa wewenang -> 403. GET `purchase-orders/{purchaseOrder}/vendor-photos/{photo}` (`whereUuid`) lewat `VendorPhotoFiles::response()` (`nosniff`, `private, no-store`, CSP sandbox PERSIS konstanta); pencarian berlapis (foto -> baris kerja milik PO ini dalam TenantScope -> `belongsToItem` -> `exists`); semua gagal 404 identik.

**Policy** `PurchaseOrderPolicy`: `decideStatusProposal` dan `viewStatusProposals`, masing-masing literal `has($user,'vendor.status-proposal.approve') && has($user,'maintenance.view')`; Tolak memakai kapabilitas yang sama [DA-6.9-2]; seed tetap 58 / 183.

**Payload tab** `StatusProposalScreenPayload` (pola `WorkSessionScreenPayload`): hanya bagi `viewStatusProposals`; tab `status_proposals` hanya dikirim kepadanya (Q6); per baris (daftar putih): `id`, `asset{id, asset_number, name}`, `status_at_proposal`/`current_status`/`proposed_status` (`StatusBadgePayload`), `vendor_note`, `work{work_note, is_unrepairable, urgent_note}`, `photos{before:[{id,url}], after:[...]}`, `session_label` (SPK), `created_at`, `decision`, `decided_by_name`, `decided_at`, `decision_note`, `approve_blocked_reason`, `can{approve, reject}`; `pending_count` untuk label tab; urutan menunggu dulu lalu `created_at` menurun; jumlah kueri konstan; tanpa `token_hash` dan `ip_hash`. Lang: `lang/id/portal.php` (`proposal.*`, `reason.*` baru), `lang/id/ui.php` (`status_proposal.*`, `flash.*`).

## 5. Rencana 6.9c: layar (TINGKAT B; review akhir)

Portal: `resources/js/portal/pages/portal/proposal.tsx` (H05): pilihan status dari payload, catatan (`maxLength`), panel penegas "perlu persetujuan Inventaris"; kirim lewat `usePortalAction` + `portalPost(portalUrls.proposal(asset))` (JSON); sukses -> panel netral "Usulan terkirim, menunggu persetujuan Inventaris" lalu `router.reload()`; bila ada usulan menunggu, formulir tidak dirender; Item Anak tidak dirender (BR-71); H04: tombol/tautan "Usulkan perubahan status" (`aria-disabled` + alasan, 44 px); `portal-messages.ts` cabang literal alasan baru; `portal-urls.ts` jalur baru; tanpa Radix portal/toast/`fetch` di luar `portal-http.ts`. Petugas: `resources/js/components/purchase-orders/status-proposals/` (panel tab + dialog Setujui/Tolak: catatan wajib; penegas "data aset berubah hanya setelah persetujuan" dan "disetujui maupun ditolak menerbitkan baris Daftar Tindak Lanjut"; id usulan dibekukan saat dialog dibuka; dialog menutup HANYA bila `decision` di props berubah (pola 6.6b T2); `preserveState: true`; foto `<img loading="lazy" src>` dari payload; teks vendor sebagai teks; keadaan kosong positif ST-P1).

## 6. Katalog test

Konvensi: `--fail-on-warning`; tiap test dibuktikan merah lewat mutasi lokal (tidak di-commit, dicatat di PR); test jejak pengecualian memaksa `ini_set('zend.exception_ignore_args','0')` dan `zend.exception_string_param_max_len=64` lalu memulihkannya (CI memakai produksi: On/0; jalankan juga dengan `-d zend.exception_string_param_max_len=0 -d zend.exception_ignore_args=1`); test HTTP MySQL memakai `withoutVite()`; PO aktif HANYA lewat inti Lifecycle (bukan `statusOnlyForMapTests()`); berkas milik pemilik tidak boleh tersentuh dan JANGAN `git add` folder utuh.

### 6.1 6.9a Pest SQLite (`tests/Feature/VendorProposals/`)

| No | Data awal | Hasil konkret | Lulus palsu / mutasi merah |
|---|---|---|---|
| A1 | Skema | Kolom persis, nama indeks persis, slot tanpa FK | Mutasi: ganti nama indeks |
| A2 | PO Dalam Pengerjaan, aset Baik, baris kerja selesai di sesi S | `propose(RUSAK_BERAT)` -> 1 baris: `decision=menunggu`, `pending_asset_id=asset_id`, `from_status=BAIK`, `work_session_id=S`; `assets.master_status_id` tetap; riwayat status 0 baris; revisi PO tetap | Mutasi: memanggil changer di `propose` -> merah |
| A3 | Penolakan berurutan | `not_in_po` byte-identik untuk aset PO lain/tenant lain/nomor fiktif; `not_started`; `not_worked_in_session` (selesai di sesi lama); `proposal_pending`; `proposal_limit` (ke-6); `status_changed`; `invalid status_id` untuk HILANG, DIHAPUS, nonaktif, dibuang, uuid fiktif | Status uji harus SUNGGUH berbeda dari status sekarang |
| A4 | Sesi berakhir + ada usulan menunggu | `session_ended` (bukan `proposal_pending`) untuk: tertutup, lewat 60 hari, token diterbitkan ulang, PO Selesai, sesi PO lain | Mutasi: periksa keadaan sebelum sesi -> merah |
| A5 | Catatan vendor | Opsional, di-trim, 2001 -> `too_long`, non-string -> `invalid_type`; disimpan mentah | |
| A6 | Setujui; aset dalam PO aktif via Lifecycle | Status berubah; tepat 1 riwayat (`source_type=vendor_proposal`, `source_id=proposal`, `changed_by=petugas`, `note=catatan keputusan`); usulan `disetujui` + slot NULL; 1 Tindak Lanjut `terbuka`; `active_purchase_order_id` tetap; `manualChangeBlockingReason` masih `in_active_po` (kontrol G-193) | Tanpa PO aktif sungguhan pengecualian tak teruji. Mutasi: `guardActivePurchaseOrder: true` -> merah |
| A7 | Batas pengecualian | `applyVendorProposal` tetap menolak: tujuan milik proses, tujuan nonaktif, sama, status sekarang milik proses (disiapkan lewat probe) | Mutasi: `guardProcessStatuses:false` -> merah |
| A8 | Tolak | Status tetap, riwayat 0, `ditolak`, 1 Tindak Lanjut | |
| A9 | Penolakan pemutus | `already_decided` (Setujui->Setujui, Setujui->Tolak); (DIPERBARUI 6.9b-1: sesudah Batal sungguhan Setujui/Tolak = `already_decided`, A25a; `po_not_active` + Tolak manual hanya untuk data lama lewat probe, A25b); `same_status`; `status_unavailable` (dibuang sesudah diusulkan); catatan kosong / 1001 | |
| A10 | Penjaga model | Ubah/hapus massal ditolak; kolom keputusan di luar `unlocking` ditolak; `disetujui->menunggu` ditolak; invarian slot; delete ditolak; tenant lain saat `creating` ditolak (tanpa adopsi); Tindak Lanjut: kolom tutup di luar `unlocking` ditolak | |
| A11 | Isolasi | Usulan dan Tindak Lanjut tenant B tidak terlihat di A | Pastikan barisnya ADA lewat `DB::table` |
| A12 | Sesi ditutup sesudah usulan | Usulan tetap menunggu dan dapat diputuskan | |
| A13 | Fungsi murni | `proposeBlockingReason`/`approveBlockingReason` sama dengan hasil penulis untuk setiap keadaan | Mutasi fungsi murni memerahkan A3 DAN A13 |
| A14 | `DB::listen` | `propose`/`approve`/`reject`: tepat 1 BEGIN dari pemanggil, pernyataan pertama menyentuh `assets`; Setujui 1 SAVEPOINT | Mutasi: bacaan usulan sebelum kunci aset -> merah |
| A15 | Rerun | `AssetStatusChangerTest`, test G-193, seluruh `tests/Feature/VendorWork` | |
| K14-K16 | Statis | Lihat §3.4; fixture memuat setiap pola | |

### 6.2 6.9a MySQL (`VendorProposalConcurrencyMySqlTest`, grup `mysql`, `RequiresMySqlTestDatabase`, `waitUntilBlocked`; tiap balapan 5x berturut-turut)

| No | Skenario | Hasil | Bukti merah |
|---|---|---|---|
| M130 | Dua usul serentak, aset sama | 1 menunggu, 1 `proposal_pending` | Lewati pemeriksaan slot -> UNIQUE menangkap; buang UNIQUE -> 2 baris |
| M131 | Dua Setujui serentak | 1 riwayat, 1 Tindak Lanjut, 1 `already_decided` | Lepas kunci aset + usulan -> 2 riwayat |
| M132 | Setujui vs Tolak | Tepat satu keputusan; `fui_proposal_unique` lapis akhir | Lewati cek `menunggu` -> UNIQUE menolak |
| M133' (diperbarui 6.9b-1) | Setujui vs Batal PO, dua urutan | (a) status berubah lalu PO batal; (b) `already_decided`, usulan ditolak otomatis, satu Tindak Lanjut, riwayat 0 | Penanda dibaca dari instans tanpa kunci -> (b) lolos |
| M134' (diperbarui 6.9b-1) | Usul vs Batal PO, dua urutan | Tanpa 1213; usul-dulu -> usulan ditolak otomatis + Tindak Lanjut; batal-dulu -> `session_ended` | Kunci sesi dipindah sebelum aset -> 1213 |
| M135 | Usul vs Setujui usulan lama, aset sama | Hasil sah menurut urutan, tanpa 1213 | |
| M136 | Setujui vs Mulai vendor (aset lain, PO sama), dua urutan | Tanpa 1213 | Pemutus mengunci PO eksklusif sebelum aset -> 1213 |
| M137 | Setujui dan Usul vs Admin mengedit `master_statuses` tujuan | Hasil sah: selesai, atau `process_failure`; tanpa 500 dan tanpa keadaan separuh jadi (penjaga regresi; 1213 tidak terbentuk menurut analisis urutan kunci) | |
| M137b | Setujui dengan `lock_wait_timeout` 2 detik, penahan memegang X baris status tujuan | 1205 dijawab "coba lagi" (`process_failure`); status, riwayat, usulan (menunggu, slot terisi), Tindak Lanjut tidak berubah | Buang `attempt` -> galat mentah; pemutus menelan galat -> commit separuh |
| M138 | Migrasi naik-turun-naik 2x | Nama indeks benar; membuang `fui_proposal_unique` sendirian -> galat 1553 | |

### 6.3 6.9b Pest SQLite HTTP

S1 GET H05 kunci rekursif PERSIS (§4); nama tenant/SPK/harga/status sekarang tidak ada; 404 identik tiga kasus not-in-PO; kueri sama 1 vs 20 status (data larangan WAJIB ada). S2 B1/B21 H04 diperbarui (`can.propose`, `propose_blocked_reason`). S3 POST: tiap alasan -> HTTP + badan persis; input tidak dipantulkan. S4 validasi (bukan JSON -> `required`; tipe salah -> `invalid_type`; kunci lain dibuang; isi `portal_session_data` tidak berubah). S5 B18 1 BEGIN, pernyataan pertama `assets` (mutasi: `DB::transaction` di controller). S6 419/406/429/K12. S7 sesi berakhir: 403 JSON tanpa invalidate; GET berikutnya H07 benar. S8 B17 + paritas klien lulus dengan alasan baru (kontrol positif kunci fiktif). S9 matriks 7 peran x (approve, reject, foto, tab): hanya Inventaris; Admin, Sarpras, Auditor 403; tab tidak ada bagi peran lain. S10 Setujui HTTP 303 + flash; status berubah. S11 konflik -> 302 + toast info (bukan 500); catatan -> 422; `ConcurrencyFailure` (tiruan 40001) -> toast coba lagi. S12 usulan PO/tenant lain -> 404. S13 payload tab kunci persis; `approve_blocked_reason` = fungsi murni; kueri sama 1 vs 10 usulan. S14 penyaji foto petugas: header persis; foto PO lain/tenant lain/fiktif = 404 identik; non-Inventaris 403 (mutasi: buang filter PO). S15 `TenantContext` kosong sesudah rute portal baru. S16 Detail Aset: `source` = `vendor_proposal` di linimasa. S17 500 `server_error` dari propose: jejak tanpa sidik/cookie (paksa setelan; mutasi: hapus `#[SensitiveParameter]`). MySQL: M139 HTTP propose saat kunci aset dipegang -> 409 `concurrency_retry`, 0 baris; M140 HTTP approve saat kunci dipegang -> toast retry, 0 riwayat.

### 6.4 6.9c vitest

V1 H05 mengirim JSON tepat ke `portalUrls.proposal`, hanya lewat `portalPost`. V2 setiap alasan baru punya teks (kontrol: alasan fiktif -> merah). V3 sukses -> panel netral; ada usulan menunggu -> formulir tidak dirender. V4 tombol H04 `aria-disabled` + alasan. V5 `<dialog>` bawaan. V6 tab: catatan `<img src=x onerror=...>` tampil literal; foto `loading=lazy`. V7 dialog: tombol nonaktif sampai catatan terisi; id beku; konflik tidak menutup dialog; tertutup saat `decision` berubah. V8 statis direktori `status-proposals/`: tanpa `dangerouslySetInnerHTML`, `new Date`, storage, `useHttp`. V9 `portal-static.test.ts` lulus dengan halaman baru.

## 7. Urutan kerja, review, estimasi

1. **6.9a:** migrasi + model + enum + `ProposableStatuses` + perubahan `AssetStatusChanger` -> A1, A6, A7, A10, A15, K14-K16. **REVIEW TENGAH Opus.** Lalu `propose` + pemutus -> A2-A5, A8, A9, A11-A14 -> M130-M138 (5x) -> dokumen -> rantai pemeriksaan -> **review akhir**. Sekitar 2 hari.
2. **6.9b:** kontrak dan rute Portal (S3-S8, S15, S17) -> **REVIEW TENGAH** -> petugas: Policy, payload, rute, foto (S9-S14, S16) -> M139, M140 -> **review akhir**. Sekitar 1,5 hari.
3. **6.9c:** layar + V1-V9 + amandemen Blueprint + U6.9 -> **review akhir**; FigCraft oleh sesi utama. Sekitar 1-1,5 hari.

## 8. Default arsitek [DA-6.9-n]

1 `propose()` di `VendorWorkRecorder`. 2 Tolak memakai kapabilitas yang sama dengan Setujui. 3 Catatan petugas wajib (<= 1000); catatan vendor opsional (<= 2000). 4 Tanpa tipe event `work_session_events` baru (baris usulan membawa sesi + waktu); tanpa notifikasi (FR-15, DA-13-15). 5 Setujui hanya selama aset masih berpenanda PO usulan; Tolak selalu boleh. 6 Satu Tindak Lanjut per usulan; asal baris diturunkan dari keputusan. 7 `from_status_id` disimpan; status sekarang tidak dibandingkan dengan `from_status` saat Setujui. 8 Status yang dibuang Admin TIDAK ditahan oleh usulan menunggu (tanpa `UsageSource`); Setujui lalu ditolak `status_unavailable`. 9 Vendor melihat usulan menunggu dari sesi mana pun pada PO yang sama, tetapi tidak keputusan lama.

## 9. Langkah U6.9 dan frame FigCraft

**U6.9** (ke `docs/handoff/2026-11-10-uji-asap-fase-6.md`, bagian U6.9; G-319): (1) Ponsel: H04 aset selesai -> Usulkan -> Rusak Berat + catatan -> panel sukses; buka H05 lagi: tampil "menunggu", formulir tidak ada. (2) Aset belum dimulai: tombol nonaktif beralasan. (3) Petugas membuka tab Usulan Status: status sekarang vs diusulkan, foto tampil, catatan `<b>x</b>` tampil literal. (4) Setujui dengan catatan: toast; Detail Aset menampilkan status baru; Riwayat Status bersumber "Usulan vendor disetujui"; Ubah Status manual tetap terkunci (PO aktif). (5) Tolak usulan lain: status tetap; satu baris Tindak Lanjut ada (tinker; layar G11 baru di 6.10). (6) Dua tab Setujui bersamaan: tab kedua mendapat toast info. (7) Batalkan PO selagi ada usulan menunggu (6.9b-1): tab menampilkan "Ditolak otomatis: PO dibatalkan", tombol Setujui/Tolak tidak ada, Tindak Lanjut lahir; aset itu di PO baru dapat diusulkan lagi. (8) Admin dan Sarpras tidak melihat tab. (9) 390 px: H05 tanpa geser horizontal.

**Frame FigCraft:** Grup H 390 px: H05 normal, galat isian, sukses, usulan menunggu, sesi berakhir; H04 dengan tombol Usulkan aktif dan nonaktif. Grup G: tab Usulan Status desktop dan ponsel (baris menunggu, baris diputuskan, kosong positif, nonaktif `po_not_active`), dialog Setujui dan Tolak.

## 10. Dokumen di PR masing-masing dan pembagian

ROADMAP §20D (baris 6.9a/b/c; G-332 dst. keputusan Q1-Q8 + DA; §6 utang: dashboard m-7, menu 7.5 Q5-A, m-6 untuk 6.11, m-8 untuk 6.10/6.11); CLAUDE.md (konvensi penulis usulan, pemutus, `applyVendorProposal`, kontrak H05, tab G10, penyaji foto petugas); `database-schema.md` §5.2 catatan 6.9a + `.mmd` (`||--o|`); UI Blueprint G06/G10/H04/H05 (amandemen) dan IA 7.5 (Q5-A); PRD-07 FR-15 catatan tafsir (Q3, Q4, m-4); ADR-0013 catatan perubahan butir 14 (Q7-A; isi keputusan tidak berubah); `lang/id/*`. PRD-10 dan seed tidak berubah. Pembagian: Opus rencana + review (tengah + akhir di 6.9a dan 6.9b, akhir di 6.9c); Sonnet kode + test + mutasi + dokumen; sesi utama issue, branch, FigCraft, commit/push/PR; Haiku tidak menulis test.

## 11. Perintah untuk pengembang-sonnet 6.9a (TAHAP 1: sampai titik review tengah)

Konteks: issue #289, branch `feat/289-vendor-status-proposals-core` (sudah aktif; JANGAN ganti; JANGAN commit/push; JANGAN `git add` folder utuh). Berkas milik pemilik (`.tmp-transfer`, `Claude outputs`, `Dummy*Seeder`, `database/seeders/data`, `tests/Feature/Seeders`, `.figcraft` di akar) tidak boleh disentuh. Baca `CLAUDE.md` (konvensi Portal Vendor, VendorWorkRecorder, AssetStatusChanger, AppendOnly, aturan kunci, penjaga statis), `docs/adr/0013-akses-vendor.md`, berkas ini §0-§3 dan §6.1-6.2, kode `AssetStatusChanger`, `ChangeableStatuses`, `VendorWorkRecorder`, `PortalWriteResponder`. Kerjakan §7 langkah 1 bagian pertama: migrasi, model/builder/factory/enum, `ProposableStatuses`, perubahan `AssetStatusChanger` (bendera `guardActivePurchaseOrder` + `applyVendorProposal`), test A1, A6 (versi changer), A7, A10, A15, dan penjaga K14-K16 (K14/K15 dengan fixture; pemanggil tulis belum ada). Lalu BERHENTI di titik review tengah dan lapor. Bila ada bentrok dokumen atau keputusan desain baru: BERHENTI dan lapor. Bukti merah (mutasi) untuk setiap test. JANGAN `migrate:fresh` pada `inventory_yakobus`.
