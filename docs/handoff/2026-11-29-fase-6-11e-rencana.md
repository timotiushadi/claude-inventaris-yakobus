# Rencana final checkpoint 6.11e: "Perbarui jadwal aset PO ini" saat PO Ditutup

Disusun `arsitek-opus` 28 November 2026. Pemilik menjawab "semua saran" pada 29 November 2026: **Q-I1 = A, Q-I2 = A, Q-I3 = B, Q-I4 = A, Q-I5 = A, Q-I6 = A, Q-I7 = A, Q-I8 = A.** Pengerjaan menunggu perintah mulai dari pemilik.

Dasar: Q-G4 = C (G-343). Seed tetap 58 / 183, tanpa migrasi, tanpa kapabilitas baru.

## 1. Bentrok dan teks basi

- **B1.** Konvensi CLAUDE.md dan docblock `MaintenanceScheduleEditor::applyMaintenance()` menyebut satu jalan memajukan jadwal. 6.11e menambah jalan kedua yang sah (Q-G4 = C). Tulis ulang di PR yang sama.
- **B2.** G-197 dan `database-schema.md` §5.2 masih menulis biaya vendor = `asset_maintenances.cost`. Sudah digantikan Q-G5 = A. Beri tanda amandemen.
- **B3.** Wewenang menulis jadwal berbeda antar jalur (G-225 lawan G-243). Diputus Q-I6 = A.
- **B4.** UI Blueprint SCR-G12 belum memuat kotak jadwal. Beri amandemen.
- MRD v9.5, PRD-07, dan ADR-0013 tidak mengatur jalur vendor memajukan jadwal.

## 2. Keputusan pemilik

| No | Keputusan |
|---|---|
| Q-I1 = A | Tanggal pemeliharaan = `finished_at` tiap aset, dibaca menurut WIB |
| Q-I2 = A | Aset tanpa jadwal aktif dilewati; PO tetap Ditutup; dialog menyebut jumlah dan alasan. Jadwal tidak pernah dibuat dari sini |
| Q-I3 = B | Aset "Tidak dapat diperbaiki" tidak dimajukan |
| Q-I4 = A | Jadwal yang `last_maintained_at`-nya lebih baru dari tanggal vendor dilewati |
| Q-I5 = A | Dialog membekukan tenggat tiap aset; bila berbeda, seluruh Ditutup ditolak (`schedule_changed`), berkas dibuang, PO tetap Selesai |
| Q-I6 = A | Cukup wewenang Unggah Konfirmasi (`maintenance.confirmation.upload` + `maintenance.view`) |
| Q-I7 = A | Kotak tidak dicentang bawaan |
| Q-I8 = A | Tanpa jejak baru; hanya `updated_by` dan `last_maintained_at` |

Default arsitek (berlaku sampai pemilik keberatan):

1. Kotak tidak ditampilkan bila tidak ada aset yang akan dimajukan.
2. Klien tidak menampilkan tenggat baru; hanya jumlah aset dan tenggat sekarang.
3. Jadwal "sekali saja": `last_maintained_at` = tanggal, `next_due_at` = null, jadwal nonaktif (K3 = B').
4. Hasil rumus di luar tahun 2000-2099 = aset dilewati (`schedule_unreachable`).
5. Aset berstatus milik proses = dilewati (`asset_locked`), hanya pertahanan.
6. Aset tanpa baris kerja vendor selesai = `LogicException` (data rusak).
7. Toast sukses bila dicentang: "PO ditutup. Jadwal aset PO ini diperbarui."

Bila tenggat tersimpan masih di depan tanggal vendor, rumus memajukan satu periode dari tenggat tersimpan (`DueDateCalculator::nextAfter`, G-244).

## 3. Desain

### 3.1 Server

- **`MaintenanceScheduleEditor`** (tetap satu-satunya penulis tanggal jadwal):
  - Pisahkan inti rumus dan tulis `applyMaintenance` ke `protected advanceLocked(AssetMaintenanceSchedule $locked, string $date, User $by)`. Perilaku `applyMaintenance` tidak berubah.
  - Baru `applyVendorCompletion(Asset $lockedAsset, string $date, User $by): ?string`. Wajib di dalam transaksi. Mengunci ulang aset, membaca status tanpa kunci, mencari id jadwal tanpa kunci, mengunci jadwal lewat kunci utama. Hasil `null` (dimajukan) atau kode alasan.
  - Fungsi murni `vendorCompletionBlockingReason(?AssetMaintenanceSchedule, bool $unrepairable, MasterStatus, string $date): ?string`, satu sumber penulis dan payload. Kode: `no_active_schedule`, `unrepairable`, `older_than_last`, `schedule_unreachable`, `asset_locked`. Rumus hanya `DueDateCalculator::nextAfter()`.
- **Satu sumber tanggal vendor:** `VendorWorkItem::finishedOn()` (atau helper `FiscalCalendar`), `finished_at` WIB menjadi `Y-m-d`. `VendorMaintenancePayload` ikut memakainya.
- **Kontrak `App\Contracts\PurchaseOrders\ClosingScheduleAdvancer`**, implementasi `App\Support\Maintenance\VendorCompletionScheduleAdvancer` (binding di `AppServiceProvider`):
  - `normalizeExpected(mixed): array<string,string>`: murni; kunci UUID huruf kecil, nilai `Y-m-d` ketat, maks 100; selain itu `PurchaseOrderException` `schedules_invalid`.
  - `candidates(PurchaseOrder, aset)`: bacaan biasa, dipakai juga payload.
  - `advanceForClosedOrder(PurchaseOrder $locked, array $lockedAssets, array $expected, User $by): void`.
- **`PurchaseOrderLifecycle`:**
  - `close()` dan `closeWithUpload()` menerima `?array $expectedSchedules = null` (`null` = tidak dicentang). Peta dinormalkan **sebelum** berkas disimpan.
  - Parameter opsional di akhir untuk `transition()`/`transitionLocked()`; signatur `guardTransition` tidak berubah.
  - Kontrak diambil lewat container (`protected scheduleAdvancer()`), bukan konstruktor: subkelas anonim di test lama tanpa argumen.
  - Dipanggil di `transitionLocked()` sesudah `guardTransition()` dan sebelum langkah 9, hanya bila tujuan Ditutup dan peta tidak null.
- **Pengecualian:** `schedule_changed` masuk `CONFLICT_REASONS` (302 + toast info / JSON 409); `schedules_invalid` = galat isian `schedules` (422).
- **Request/controller:** `CloseWithConfirmationRequest` menambah `update_schedules` (boolean) dan `expected_schedules` (array, maks 100). Controller meneruskan peta hanya bila `update_schedules` benar.
- **Payload `closing_schedules`** di `PurchaseOrderDetailPayload`: hanya bila `can.upload_confirmation`; selain itu null tanpa kueri ke `asset_maintenance_schedules`/`vendor_work_items`. Bentuk `{items: [{asset_id, asset_number, name, next_due_at, outcome: 'advance'|'skip', skip_reason}], advance_count}`. Dua `whereIn`, jumlah kueri tetap.

### 3.2 Klien

`po-confirmation-close-dialog.tsx` dan `PoHeaderActions` (kedua cabang `useIsMobileShell`): prop `schedules` dibekukan di `useState` bersama `seen`; kotak "Perbarui jadwal aset PO ini" hanya bila `advance_count > 0`; dicentang = badan ditambah `update_schedules: '1'` dan `expected_schedules[asset_id]` dari nilai beku; tidak dicentang = badan tetap `{confirmation_scan, expected_revision}`. Ringkasan "N dimajukan, M dilewati" + alasan dari `lang/id/ui.php`. Tanpa `new Date` dan tanpa hitungan tanggal. Dialog tetap menutup hanya bila status berubah.

### 3.3 Urutan kunci Ditutup dengan centang

Di luar transaksi: PO ada, `normalizeExpected`, `storeConfirmation`, id aset dan id baris dibaca tanpa kunci.

Di dalam transaksi:

1. Aset EKSKLUSIF terurut `SORT_STRING` (pernyataan pertama).
2. PO EKSKLUSIF lewat kunci utama; revisi, peta, Draft Konfirmasi terbit.
3. Baris PO EKSKLUSIF per id.
4. `guardTransition`: penolak usulan, usulan EKSKLUSIF, INSERT Tindak Lanjut.
5. **Baru:** `vendor_work_items` (bacaan biasa), id jadwal `whereIn('asset_id')` (bacaan biasa, **tanpa kunci**), lalu per aset terurut `applyVendorCompletion` (jadwal lewat kunci utama). Himpunan `advance` hasil hitung ulang atas baris terkunci (aset + `next_due_at`) harus **sama persis** dengan peta; beda = `schedule_changed`.
6. Langkah 9 lama.

Deadlock: `MaintenanceRecorder`, `save()`, hibah, `VendorProposalDecider` semua mengunci aset lebih dulu; pembayaran hanya mengunci PO; status dibaca tanpa kunci bersama. Dilarang `where/whereIn('asset_id')->lockForUpdate()` (gap lock di UNIQUE, M63).

Atomisitas: semua tulisan jadwal ada di transaksi Ditutup. Idempoten: Ditutup sekali per PO. Jangan menambah bacaan biasa sebelum kunci aset (M66b).

### 3.4 Tidak termasuk

Tanpa baris `asset_maintenances`, biaya, atau kapitalisasi; tanpa jadwal baru; tanpa Item Anak; tanpa perubahan Selesai/Kirim, Portal, Rekomendasi, dashboard.

### 3.5 Risiko jujur

PUT jadwal yang menunggu kunci menimpa hasil Ditutup (utang lama, `save` tanpa revisi); unggah ulang scan saat `schedule_changed`; SQLite tidak membuktikan kunci (MySQL 5x dan seluruh grup mysql diulang); tenggat baru bisa langsung Terlewat.

## 4. Katalog test

**Data awal** (`BuildsPurchaseOrders`): PO Selesai + Draft Konfirmasi terbit lewat pintu sungguhan; A1 jadwal bulanan interval 1 basis tenggat (`next_due_at` 2026-12-10, `last_maintained_at` 2026-11-10); A2 tanpa jadwal; baris kerja vendor selesai via factory; `setTestNow('2026-11-28 10:00 WIB')`; `Storage::fake` disk PO.

**Hindari lulus palsu:** model tanpa `fresh()`; tanggal vendor yang UTC dan WIB-nya sama; "hari ini" sama dengan tanggal vendor; jadwal di aset bukan milik PO; peta sama dengan nilai bawaan factory; disk tidak diperiksa.

### SQLite inti `PurchaseOrderClosingScheduleTest`

| No | Kasus | Hasil | Mutasi pembukti |
|---|---|---|---|
| SA1 | A1 selesai 2026-11-20 03:00Z, peta `{A1:'2026-12-10'}` | Ditutup; `last` 2026-11-20, `next` 2027-01-10, `updated_by` pengunggah; interval/basis/jangkar utuh; A2 tanpa jadwal; `asset_maintenances` 0; revisi +1; 1 event | hapus panggilan advancer; pakai hari ini |
| SA2 | basis tanggal bayar 3 bulan, selesai 2026-11-19T17:30Z | `last` 2026-11-20, `next` 2027-02-20 | ambil tanggal UTC |
| SA3 | `null` | jadwal identik termasuk `updated_at`; Ditutup | `null` diperlakukan `[]` |
| SA4 | A1 "tidak dapat diperbaiki", peta tanpa A1 | utuh; Ditutup | hapus cek `unrepairable` |
| SA5 | "sekali saja" | `last` = tanggal vendor, `next` null, nonaktif | `is_active` tak diubah |
| SA6 | `last` 2026-11-25 > vendor 2026-11-20 | dilewati `older_than_last`; Ditutup | hapus cek |
| SA7 | peta basi `{A1:'2026-11-30'}` + 1 usulan menunggu | `schedule_changed`; PO Selesai; jalur scan null; disk kosong; usulan menunggu; Tindak Lanjut tetap; jadwal utuh | lewati perbandingan |
| SA8 | peta tanpa A1; peta + A2 | keduanya `schedule_changed` | bandingkan hanya kunci terkirim |
| SA9 | jadwal nonaktif, peta `{}` | sukses, utuh | abaikan `is_active` |
| SA10 | peta memuat aset PO/tenant lain | `schedule_changed`; utuh | maju menurut kunci peta |
| SA11 | kunci bukan UUID; `2026-02-30`; 101 entri | `schedules_invalid`; nol kueri; disk kosong | normalisasi sesudah `storeConfirmation` |
| SA12 | belum terbit + peta sah | `confirmation_not_issued`; utuh | advancer sebelum pemeriksaan |
| SA13 | `DB::listen` pada SA1 | pernyataan pertama kunci `assets`; kunci jadwal sesudah kunci baris PO dan bacaan usulan; kunci jadwal menurut `id`; tidak ada `asset_id ... for update` | kunci via `whereIn('asset_id')`; advancer sebelum aset |
| SA14 | tabel fungsi murni | tiap alasan (`schedule_unreachable`: tenggat 2099-12-15 tahunan) dan null | hapus satu cabang |
| SA15 | regresi `tests/Feature/Maintenance` sebelum/sesudah refaktor | jumlah test/assertion identik | -- |
| SA16 | PO 3 aset berjadwal | jumlah kueri = konstan + k per aset dimajukan (patok dari hasil nyata) | kueri baris kerja per aset |

### SQLite HTTP `PurchaseOrderClosingScheduleHttpTest`

- SH1: Admin dan Inventaris dengan `update_schedules=1`: 303 + toast `closed_with_schedules`; Sarpras 403.
- SH2: `schedule_changed` = Inertia 302 + toast info `ui.purchase_order.flash.schedule_changed`; JSON 409 `{reason}`; disk kosong.
- SH3: peta salah bentuk = `errors.schedules` / 422.
- SH4: `closing_schedules` kunci persis bagi pengunggah pada PO Selesai terbit; null dan nol kueri bagi Romo, Bendahara, Sarpras, dan PO Dalam Pengerjaan atau belum terbit.
- SH5: `expected_schedules` tanpa `update_schedules`: jadwal utuh.
- SH6: 1213 disimulasikan (subkelas lewat container + `Route::flushController()`): toast "coba lagi", berkas dibuang, utuh.

### Vitest

SV1 kotak tidak dirender bila prop null atau `advance_count` 0. SV2 tidak tercentang; badan persis `{confirmation_scan, expected_revision}`. SV3 dicentang: badan memuat `update_schedules` dan peta beku; render ulang tetap kirim nilai beku. SV4 ringkasan + alasan dari `lang`. SV5 konflik, dialog tetap terbuka. SV6 cabang ponsel dan desktop meneruskan prop sama. SV7 statis: tanpa `new Date(`, aritmetika tanggal, `router.post`; K23 ikut bila direktori baru.

### Penjaga statis (kontrol positif fixture `tests/Fixtures/`)

- **K33** `->applyVendorCompletion(` hanya di advancer; `->applyMaintenance(` hanya di `MaintenanceRecorder`; `->advanceForClosedOrder(` hanya di Lifecycle, tepat sekali; Lifecycle dilarang menyebut `MaintenanceScheduleEditor`, `AssetMaintenanceSchedule`, `VendorCompletionScheduleAdvancer`.
- **K34** `MaintenanceLockPatternGuardTest` diperluas ke `whereIn('asset_id'...)->lockForUpdate()`; kunci jadwal wajib langsung `whereKey`/`find`.
- **K35** advancer dan `applyVendorCompletion` tidak menyebut `AssetMaintenance`/`asset_maintenances` dan tidak memanggil `Asset::unlocking(`.

### MySQL `PurchaseOrderClosingScheduleConcurrencyMySqlTest` (grup `mysql`, tiap test 5x, `waitUntilBlocked`)

| No | Balapan | Hasil sah | Penjaga dilepas agar merah |
|---|---|---|---|
| M160 | Ditutup bercentang lawan `save()` jadwal A1, dua urutan | {save dulu: `schedule_changed`} atau {Ditutup dulu, save menimpa}; tanpa 1213; tak pernah maju dua kali | (a) banding `next_due_at` dari bacaan sebelum kunci aset; (b) kunci jadwal sebelum aset (1213) |
| M161 | Ditutup (A1, A2) ditahan sesudah kunci jadwal, lawan `save()` yang membuat jadwal aset lain B | pembuat B tidak tertahan; keduanya sukses | `whereIn('asset_id')->lockForUpdate()` (gap lock) |
| M162 | Ditutup lawan `MaintenanceRecorder::record` (centang jadwal) A1 | pencatat `schedule_changed`; 0 baris maintenance; maju tepat sekali | advancer dipindah ke transaksi kedua sesudah commit |
| M163 | dua `closeWithUpload` bercentang serentak | satu sukses, satu `stale_revision`; maju sekali; berkas kalah dibuang | advancer di transaksi sendiri sebelum cek revisi |

Sesudahnya seluruh grup `mysql` dijalankan ulang (inti Lifecycle berubah).

## 5. Urutan kerja

Tingkat: **A** editor, advancer, Lifecycle, request/controller, payload server, MySQL; **B** dialog klien dan vitest; **C** dokumen. Satu PR (issue baru, branch `feat/<n>-po-close-schedules`).

1. Catat baseline `tests/Feature/Maintenance` dan `tests/Unit/Scheduling`.
2. Helper tanggal vendor; `VendorMaintenancePayload` memakainya.
3. Editor: `advanceLocked`, fungsi murni, `applyVendorCompletion`; baseline identik.
4. Kontrak dan advancer; binding.
5. Lifecycle, alasan baru, `render()`, teks `lang/id/ui.php`.
6. Request, controller, payload `closing_schedules`.
7. **BERHENTI: review tengah Opus.**
8. SA, SH, K33-K35 dengan mutasi (sha1 sebelum/sesudah, dipulihkan); M160-M163 5x; seluruh grup mysql.
9. Klien + vitest SV1-SV7.
10. Dokumen.
11. Rantai: Pint, PHPStan, test `--fail-on-warning`, `migrate:fresh --seed` DB uji (58 / 183), build, `npm run check`, `types:check`, vitest. Satu run test pada satu waktu. MySQL Laragon dimatikan sesudahnya.
12. **Review akhir Opus.** Frame FigCraft oleh sesi utama. Merge menunggu CI (atau keputusan pemilik) dan perintah pemilik.

## 6. Dokumen yang diperbarui (PR yang sama)

- `docs/ROADMAP.md`: baris 6.11e; G-349 (Q-I1..Q-I8 + default); G-350 (bukti, batas); §6 utang 6.11e; amandemen G-197.
- `CLAUDE.md`: butir `MaintenanceScheduleEditor` (jalan kedua), butir Selesai/Ditutup (advancer, urutan kunci), K33-K35.
- `docs/prd/07-mitra-po-pemeliharaan.md`: klarifikasi FR-14 butir (3) dan FR-12 Jalur A.
- `docs/architecture/database-schema.md`: catatan penulis jadwal (tanpa migrasi) dan amandemen G-197.
- `docs/design/UI_BLUEPRINT.md`: amandemen SCR-G12.
- `docs/handoff/2026-11-10-uji-asap-fase-6.md`: U6.11e.
- `docs/handoff/<tanggal>-fase-6-11e-bukti.md`.
- Docblock `MaintenanceScheduleEditor` dan `PurchaseOrderLifecycle`.

Catatan lingkungan: worktree `.claude/worktrees/po-payments` memakai `vendor/` salinan nyata (junction membuat autoloader memuat kode repo induk).
