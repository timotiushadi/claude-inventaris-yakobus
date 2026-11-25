# Rencana final checkpoint 6.11c (Pembayaran PO: server, tingkat A) dan 6.11d (layar Pembayaran, tingkat B)

Disusun `arsitek-opus` 19 November 2026, disetujui pemilik 19 November 2026 (rencana dan keempat saran Q-H1, Q-H3, Q-H4, Q-H4b). Pengerjaan ditunda ke sesi baru. Keputusan pemilik Q-G1..Q-G9 ada di `docs/handoff/2026-11-18-fase-6-11-rencana.md` §2 dan tetap berlaku.

Sumber yang dibaca penyusun: rencana 6.11 §2, §9, §10; bukti 6.11b; PRD-07 (FR-13); UI_BLUEPRINT (baris 159, 490, 500, 738, 910); ROADMAP (G-196, G-197, G-343, baris 2141, 2218, 2385); `docs/architecture/database-schema.md` §5.2 (baris 344, 438); `PermissionSeeder.php:60,95`; kode `PurchaseOrderRules`, `PurchaseOrderPolicy`, `PurchaseOrderFiles`, `PurchaseOrderLifecycle::issueConfirmation`, `PurchaseOrderException`, migrasi `vendor_work_items`.

## 0. Pemeriksaan bentrok dokumen

Tidak ada bentrok yang menghalangi. Empat catatan:

1. **Kapabilitas sudah ada di seed.** `po.payment.record` dan `po.payment.view` ada di `PermissionSeeder.php:60,95`. Admin, Inventaris, Bendahara: catat dan lihat. Sarpras, Sekretariat: hanya lihat. Romo, Auditor: tanpa akses (cocok `UI_BLUEPRINT.md:910`, SCR-G13). Semua peran yang lihat juga memegang `maintenance.view`. **Seed tetap 58 / 183**, tidak ada kapabilitas baru.
2. `database-schema.md:344` masih mencantumkan `payment_status` dan `invoice_path` di `purchase_orders`; sudah ditandai RENCANA dan digantikan G-196 (baris 371, 438). Tutup baris itu di PR ini.
3. `UI_BLUEPRINT.md:738` menempatkan Catat Pembayaran SESUDAH Ditutup; Q-G8 = A membolehkan sejak Terbit. Itu bunyi ilustrasi alur, cukup diamandemen di PR layar.
4. Filter status pembayaran di SCR-G03 (Blueprint :490) DITUNDA lagi (SUM DECIMAL di SQLite berupa float, bertentangan dengan aturan uang; rencana 6.11 §9). Dicatat sebagai utang.

## BAGIAN SERVER: 6.11c (tingkat A)

### C1. Branch dan issue
Issue baru "6.11c Pembayaran PO: server"; branch `feat/<issue>-po-payments-core`. PR #304, #306, #308 mungkin belum di-merge (CI tertahan penagihan akun): bertumpuk di atas `feat/307-po-closing-screens`; bila sudah masuk `main`, ambil dari `main`.

### C2. Migrasi `2026_11_19_010001_create_purchase_order_payments_table`

| Kolom | Tipe | Aturan |
|---|---|---|
| `id` | CHAR(36) PK | `HasUuids` |
| `tenant_id` | CHAR(36) | FK `tenants` RESTRICT |
| `purchase_order_id` | CHAR(36) | FK `purchase_orders` RESTRICT |
| `voids_payment_id` | CHAR(36) NULL | FK ke tabel sendiri RESTRICT; UNIQUE `pop_voids_unique` |
| `paid_on` | DATE NULL | wajib untuk baris pembayaran; NULL untuk baris pembatalan |
| `amount` | DECIMAL(18,2) NULL | wajib dan > 0 untuk pembayaran; NULL untuk pembatalan (nominal dibaca dari baris asal) |
| `invoice_path` | VARCHAR(255) NULL | hanya pembayaran; disk privat |
| `note` | TEXT NULL | pembayaran: opsional maks 1000; pembatalan: alasan wajib maks 1000 |
| `created_by` | CHAR(36) | FK `users` RESTRICT |
| `created_at` | TIMESTAMP | `UPDATED_AT = null` (`AppendOnly`) |

- Indeks: `pop_order_created_idx (purchase_order_id, created_at)`, `pop_tenant_idx (tenant_id)`, UNIQUE `voids_payment_id`.
- Nama FK eksplisit: `pop_tenant_foreign`, `pop_order_foreign`, `pop_voids_foreign`, `pop_created_by_foreign`.
- Tanpa CHECK constraint; bentuk dua jenis baris dijaga hook `creating` model dan penulis.
- `down()`: buang semua FK dulu, lalu `drop` tabel (hindari galat 1553 pada UNIQUE di kolom ber-FK; dibuktikan M158).
- Baris pembatalan tanpa `amount` supaya penjumlahan hanya memakai bilangan positif. Rumus "sudah dibayar" = jumlah `amount` baris pembayaran yang id-nya tidak dirujuk `voids_payment_id` baris lain.
- **Konvensi gulung migrasi (CLAUDE.md):** migrasi ini merujuk `purchase_orders`, wajib digulung PALING dulu di enam test: `PurchaseOrderSchemaTest`, `PurchaseOrderMigrationMySqlTest`, `WorkSessionSchemaTest`, `WorkSessionMigrationMySqlTest`, `VendorWorkSchemaTest`, `VendorWorkConcurrencyMySqlTest` (M126).

### C3. Model `App\Models\PurchaseOrderPayment`
- Trait `HasUuids`, `BelongsToTenant`, `AppendOnly`; builder menolak update/hapus massal. PHPDoc `@property` lengkap, rujuk G-196, Q-G6, Q-G7.
- Hook `creating`: MEMBANDINGKAN `tenant_id` dengan tenant PO (tidak mengadopsi); memastikan bentuk baris: pembayaran = `amount` dan `paid_on` terisi, `voids_payment_id` null; pembatalan = `voids_payment_id` terisi, `amount`, `paid_on`, `invoice_path` null, `note` terisi. Pelanggaran = `PurchaseOrderPaymentException` tanpa `reason` (galat penjaga, tetap dilaporkan).
- Relasi: `purchaseOrder()`, `voids()`, `voidedBy()` (hasOne lewat `voids_payment_id`), `creator()`. Di `PurchaseOrder`: `payments()` (hasMany) BACA SAJA; menulis lewat relasi dilarang K28.

### C4. Aturan uang (`PurchaseOrderRules`, satu tempat)
- Baru `compareMoney(string $a, string $b): int`: input cocok `^\d+(\.\d{1,2})?$` atau `InvalidArgumentException`; bagian rupiah dan sen dipecah dan dibandingkan sebagai int TERPISAH (rupiah total PO maks sekitar 10^18, di bawah `PHP_INT_MAX`). Tanpa float, tanpa `bc*`, tanpa SUM SQL.
- Baru `subtractMoney(string $a, string $b): string` (untuk "sisa tagihan"): rupiah dan sen dikurangkan terpisah dengan pinjam 100; `a < b` = `LogicException`.
- Dipakai ulang: `sumTotals()` (total PO dan jumlah terbayar), `PRICE_PATTERN` (12 digit + 2 desimal).
- Baru `normalizeAmount(mixed): string`: hanya string (int ditolak agar `1e3`/float tidak lolos lewat JSON), cocok `PRICE_PATTERN` dan > 0 (`'0'`, `'0.00'` ditolak); hasil `fromCents(cents())` berbentuk "x.yy". Murni, di luar transaksi.

### C5. Status pembayaran: SATU sumber
- Enum `App\Enums\PurchaseOrderPaymentStatus`: `BelumDibayar = 'belum_dibayar'`, `DibayarSebagian = 'dibayar_sebagian'`, `Lunas = 'lunas'`.
- Rumus hanya di `App\Support\PurchaseOrders\Payments\PurchaseOrderPaymentState` (murni, tanpa kueri): `evaluate(PurchaseOrderStatus $po, string $total, string $paid, bool $hasEntries): ?PurchaseOrderPaymentStatus`: Draft = null; Dibatalkan tanpa baris pembayaran = null; total 0,00 = Lunas; terbayar 0,00 = Belum Dibayar; terbayar < total = Dibayar Sebagian; terbayar >= total = Lunas (lebih bayar tak dapat lahir lewat penulis; data rusak dibaca Lunas agar Detail PO tidak 500).
- `paidTotal(iterable $entries): string`: jumlah `amount` baris pembayaran yang tidak dibatalkan lewat `sumTotals`; SATU-SATUNYA rumus "terbayar".
- Tanpa kolom `payment_status` (G-196: dihitung, tidak disimpan).

### C6. Penulis tunggal `App\Support\PurchaseOrders\Payments\PurchaseOrderPaymentRecorder`

`record(PurchaseOrder $order, array $input, ?UploadedFile $invoice, int $expectedEntryCount, User $by): PurchaseOrderPayment`
1. DI LUAR transaksi, murni, nol kueri: `normalizeAmount`, `normalizePaidOn` (format `Y-m-d`, kalender sah, tahun 2000-2099, tidak melewati hari ini WIB; pembanding string dengan `FiscalCalendar::today()->toDateString()`, pola G-242), `normalizeNote` (trim, maks 1000, kosong jadi null).
2. DI LUAR transaksi: simpan invoice lewat `PurchaseOrderFiles::storePayment()` (baru): jalur `purchase-orders/{tenant}/{po}/payments/{uuid7}.{ext}`; `belongsToOrderKind()` mendapat jenis `'payment'`. PO yang tidak terlihat di tenant aktif ditolak SEBELUM berkas ditulis (pola `closeWithUpload`).
3. BEGIN. PO dikunci X lewat kunci utama sebagai PERNYATAAN PERTAMA: `PurchaseOrder::query()->lockForUpdate()->findOrFail($id)`. Tanpa bacaan apa pun sebelumnya (snapshot InnoDB, pelajaran M66b).
4. Status dibaca dari PO terkunci; hanya Terbit, Dalam Pengerjaan, Selesai, Ditutup lolos (Q-G8); selain itu `payment_not_allowed`.
5. Bacaan biasa SESUDAH kunci: semua baris pembayaran PO ini (`id`, `amount`, `voids_payment_id`), jumlahnya dibandingkan `expectedEntryCount` (beda = `stale_payments`); `total_price` baris PO (beku sejak Terbit, G-195).
6. `compareMoney(sumTotals([paid, amount]), total) > 0` = `overpayment` (Q-G6).
7. INSERT. Tanpa event PO; `revision` dan `updated_at` PO tidak berubah. Tidak menulis `assets`, `asset_maintenances`, atau nilai buku (BR-150 dan G-197 tetap ditunda ke Fase 9).
8. Pengecualian apa pun: berkas dibuang DI DALAM pintu sebelum `ConcurrencyFailure::attempt()` menelan galatnya (pola `issueWithUpload`).

`void(PurchaseOrder $order, string $paymentId, string $reason, int $expectedEntryCount, User $by): PurchaseOrderPayment`
1. `normalizeVoidReason` murni (wajib, trim, maks 1000) di luar transaksi.
2. BEGIN. PO X lewat kunci utama sebagai pernyataan pertama. Status: semua kecuali Draft (Q-H1 = A). Lalu cek `expectedEntryCount`.
3. Baris asal dikunci X lewat kunci utama: `PurchaseOrderPayment::query()->lockForUpdate()->findOrFail($id)`. Milik PO lain = `LogicException` (di HTTP sudah 404 oleh `scopeBindings`).
4. Baris asal berupa baris pembatalan = `not_voidable`. Sudah dibatalkan (bacaan biasa `where voids_payment_id = id`) = `already_voided`.
5. INSERT baris pembatalan. Pelanggaran UNIQUE `pop_voids_unique` ditangkap DI LUAR transaksi sebagai `already_voided` (hanya itu yang dipetakan).

**Urutan kunci, bebas siklus:** penulis pembayaran hanya mengunci PO lalu baris pembayaran; tidak pernah mengunci aset dan tidak pernah menunggu aset (aturan CLAUDE.md "dilarang memegang PO lalu menunggu aset"). Lifecycle (Terbit, Batal, Selesai, Ditutup) dan penulis vendor mengunci aset lalu PO; keduanya bertemu di kunci PO sehingga salah satu menunggu tanpa siklus. INSERT ber-FK memasang kunci BERSAMA pada `purchase_orders` (sudah X), `tenants`, `users`, dan baris asal (sudah X); Admin yang mengedit `users` dapat membuat penulis menunggu; batas tunggu 1205 dijawab "coba lagi". Pintu dipanggil sebagai transaksi TERLUAR (syarat docblock, bukan penjaga kode, G-235).

### C7. Pengecualian `App\Exceptions\PurchaseOrderPaymentException` (pola `VendorProposalException`)
- `CONFLICT_REASONS`: `stale_payments`, `already_voided`, `payment_not_allowed` (Inertia 302 `back()` + toast info `ui.purchase_order_payment.flash.{reason}`; JSON 409 `{message, reason}`).
- `VALIDATION_REASONS`: `amount_invalid`, `overpayment` (pesan memuat sisa tagihan lewat `subtractMoney`) -> `errors.amount`; `paid_on_invalid` -> `errors.paid_on`; `note_too_long` -> `errors.note`; `void_reason_required`, `void_reason_too_long` -> `errors.reason`; `not_voidable` -> `errors.payment` (Inertia 302 dengan `errors.*`, JSON 422).
- Tanpa `reason` (penjaga model): `render` null, tetap tercatat galat. `report()` = satu `Log::info` berkonteks `{reason}` lalu `true`.

### C8. Policy (`PurchaseOrderPolicy`, literal LANGSUNG di badan method)
- `recordPayment` = `po.payment.record` DAN `maintenance.view` (catat DAN batalkan).
- `viewPayments` = `po.payment.view` DAN `maintenance.view` (tab, riwayat, unduh invoice).
- `PolicyCapabilityGuardTest` memeriksa keduanya otomatis.

### C9. Rute (`['tenant', 'can:...']`, `whereUuid`, parameter `{purchaseOrder}` dan `{payment}`, `scopeBindings()`)

| Metode | Jalur | Nama | Policy | Isian |
|---|---|---|---|---|
| POST | `purchase-orders/{purchaseOrder}/payments` | `purchase-orders.payments.store` | `recordPayment` | multipart `amount` (string), `paid_on`, `note`, `invoice` (opsional), `expected_entry_count` |
| POST | `purchase-orders/{purchaseOrder}/payments/{payment}/void` | `purchase-orders.payments.void` | `recordPayment` | `reason`, `expected_entry_count` |
| GET | `purchase-orders/{purchaseOrder}/payments/{payment}/invoice` | `purchase-orders.payments.invoice` | `viewPayments` | penyaji `PurchaseOrderDocumentController::paymentInvoice` |

- Penyaji invoice: lampiran, `nosniff`, `private, no-store`, CSP `sandbox`; 404 bila jalur null, berkas hilang, atau jalur bukan milik PO (`belongsToOrderKind(..,'payment')`); tidak pernah `temporaryUrl`.
- FormRequest hanya untuk bentuk berkas: `PurchaseOrderFiles::invoiceUploadRules()` memakai ulang daftar `inventory.purchase_order_signed.*` (DA-6.11c-5); `expected_entry_count`: `required|integer|min:0`. Aturan uang dan tanggal TIDAK divalidasi di FormRequest (satu sumber di penulis).
- Controller tanpa transaksi; penulis dibungkus `ConcurrencyFailure::attempt()` dengan konteks log HANYA id. Sukses = 303 `back()` + toast, fallback Detail PO. 413 ditangani klien (6.11d).

### C10. Default arsitek 6.11c (berlaku sampai pemilik keberatan)
- DA-6.11c-1: pembatalan menunjuk baris asal lewat `voids_payment_id`; satu baris asal paling banyak satu pembatalan; baris pembatalan tidak dapat dibatalkan (Q-G7 = A, tanpa buka ulang).
- DA-6.11c-2: penjaga basi `expected_entry_count` mencegah pembayaran ganda dari dua tab atau klik ulang (`stale_payments` 409).
- DA-6.11c-3: `paid_on` tidak boleh melewati hari ini WIB dan tidak dibandingkan dengan tanggal Terbit.
- DA-6.11c-4: total 0,00 = Lunas.
- DA-6.11c-5: ekstensi dan ukuran invoice = konfigurasi scan ber-TTD; satu berkas opsional per baris (Q-G6).
- DA-6.11c-6: baris pembatalan tanpa nominal dan tanggal.
- DA-6.11c-7: status pembayaran null pada Draft dan pada Dibatalkan tanpa baris.

### C11. Katalog test 6.11c

Data awal umum (helper `BuildsPurchaseOrders`): tenant SY; pengguna seed Admin, Inventaris, Bendahara, Sarpras, Sekretariat, Romo, Auditor; PO Terbit lewat pintu sungguhan dengan 3 baris `total_price` `'0.10'`, `'0.20'`, `'999.70'` (total `'1000.00'`); `Storage::fake` disk PO; helper baru `recordPaymentForTest($order, $amount)` memakai penulis sungguhan.

Lulus palsu yang harus dihindari: membaca baris tanpa `fresh()`; membandingkan `'1000'` dengan `'1000.00'` secara longgar (`==`); berkas di disk berbeda dari yang diperiksa; "PO lain" di tenant yang sama dengan PO uji; menghitung lewat SUM SQL di test. Semua nominal dibandingkan `assertSame` dengan string.

**Unit `PurchaseOrderMoneyTest`:**

| No | Kasus | Hasil | Mutasi pembukti merah |
|---|---|---|---|
| PU1 | `compareMoney`: `('10.00','9.99')`, `('100','99.99')`, `('9.99','10')`, `('5.5','5.50')`, `('1000000000000000000.00','999999999999999999.99')` | 1, 1, -1, 0, 1 | bandingkan lewat `(float)` |
| PU2 | `compareMoney('1e3','1')`, `('-1','0')`, `('1.234','1')` | `InvalidArgumentException` | longgarkan regex |
| PU3 | `subtractMoney('10.00','0.01')`, `('1000.00','0.30')`, `('0.30','1.00')` | `'9.99'`, `'999.70'`, `LogicException` | tanpa pinjam sen |
| PU4 | `normalizeAmount`: `'100.5'` -> `'100.50'`; `'0'`, `'0.00'`, `'-1'`, `' 100'`, `'1.234'`, `'1e3'`, int `100`, 13 digit | sukses / `amount_invalid` x7 | terima int |
| PU5 | `PurchaseOrderPaymentState::evaluate`: `(Terbit,'1000.00','0.00',false)` belum; `'0.01'` sebagian; `'1000.00'` lunas; `('0.00','0.00')` lunas; Draft null; `(Dibatalkan,'1000.00','0.00',false)` null; `(Dibatalkan,'1000.00','300.00',true)` sebagian | persis | tukar `>=` jadi `>` |
| PU6 | `paidTotal`: baris `'0.10'`, `'0.20'` (dibatalkan), `'0.70'` | `'0.80'` | abaikan `voids_payment_id` |

**SQLite penulis `PurchaseOrderPaymentRecorderTest`:**

| No | Data -> tindakan | Hasil konkret | Mutasi |
|---|---|---|---|
| PY1 | Terbit -> `record('600.00')` oleh Bendahara | 1 baris: `amount === '600.00'`, `paid_on`, `created_by`, `tenant_id`, `voids_payment_id` null; `revision`, `updated_at`, jumlah event PO tidak berubah; pernyataan pertama transaksi (DB::listen) menyentuh `purchase_orders` | baca baris pembayaran sebelum kunci |
| PY2 | `record` pada Draft dan Dibatalkan | `payment_not_allowed`, nol baris, berkas dibuang | tambah Draft ke daftar izin |
| PY3 | `record` pada Terbit, Dalam Pengerjaan, Selesai, Ditutup (pintu sungguhan: `makeActivePo`, `makeClosedPo`) | 4 sukses | hapus Ditutup dari daftar |
| PY4 | terbayar `'600.00'` -> `'400.01'` lalu `'400.00'` | `overpayment` (pesan memuat "Rp400,00"), lalu sukses Lunas | hapus cek |
| PY5 | presisi `'0.10'` + `'0.20'` + `'999.70'` | Lunas, `paidTotal === '1000.00'` | jumlah lewat float |
| PY6 | `paid_on`: `travelTo('2026-11-18 20:00 UTC')`, lalu `'2026-11-19'`, `'2026-11-20'`, `'1999-12-31'`, `'2026-02-30'` | sukses, `paid_on_invalid` x3 | hari ini UTC, bukan WIB |
| PY7 | invoice PDF palsu | jalur cocok `^purchase-orders/{t}/{o}/payments/[0-9a-f-]{36}\.pdf$`, berkas ada | simpan di jalur PO ber-TTD |
| PY8 | invoice + `overpayment`, `stale_payments`, `payment_not_allowed` | direktori fake kosong ketiganya | hapus `delete` di `catch` |
| PY9 | `expected_entry_count` basi | `stale_payments`, nol tulisan | lewati cek |
| PY10 | `void` baris `'600.00'` | baris pembatalan: `voids_payment_id` = asal, `amount`/`paid_on`/`invoice_path` null, `note` = alasan trim; baris asal identik (`getRawOriginal` sebelum/sesudah); status kembali Belum Dibayar | hitung pembatalan sebagai bayar |
| PY11 | `void` dua kali; `void` baris pembatalan | `already_voided`; `not_voidable` | hapus cek |
| PY12 | alasan `''`, `'   '`, 1001 karakter, 1000 karakter multibita | required x2, too_long, sukses; nol kueri pada yang gagal | `strlen` |
| PY13 | sesudah `void`, `record` sisa penuh `'1000.00'` | sukses, Lunas | rumus terbayar abaikan pembatalan |
| PY14 | `update()`, `delete()`, `forceDelete()` model/builder, `->payments()->update()` | `AppendOnlyRecordException` | lepas trait |
| PY15 | `TenantContext` tenant lain -> `record` | `ModelNotFoundException`, nol baris, disk kosong | simpan berkas sebelum cek tenant |
| PY16 | baris dibuat langsung dengan tenant beda / bentuk campuran (`amount` + `voids_payment_id`) | penjaga `creating` melempar | hook mengadopsi tenant |
| PY17 | BR-150: sesudah `record` dan `void` | `assets`, `asset_maintenances`, `purchase_order_items` tidak berubah (hash baris); tabel `asset_depreciations` tidak ada | panggil penulis lain |
| PY18 | `void` pada PO Dibatalkan (sesudah ada bayar) | sukses (Q-H1 = A) | hapus Dibatalkan dari daftar `void` |

**SQLite HTTP `PurchaseOrderPaymentHttpTest`:**
- PH1 `store` per peran: Admin, Inventaris, Bendahara 303; Sarpras, Sekretariat, Romo, Auditor 403; PO tenant lain 404.
- PH2 `void`: peran sama; `{payment}` milik PO lain di tenant sama = 404 (`scopeBindings`; binding mendahului `can`, 404 juga bagi bukan pemegang).
- PH3 Inertia `overpayment` -> 302 + `errors.amount`; JSON 422 `{reason:'overpayment'}`; `stale_payments` -> 302 + toast info / JSON 409.
- PH4 `amount` dikirim sebagai angka JSON (`600`) -> `amount_invalid`.
- PH5 invoice tipe salah atau melebihi `max_kb` -> `errors.invoice`, disk kosong.
- PH6 `invoice` GET: 200 dengan header persis (attachment, nosniff, `private`+`no-store`, CSP `sandbox`); Sarpras dan Sekretariat 200; Romo dan Auditor 403; baris tanpa berkas 404; jalur dirusak lewat `DB` mentah ke PO lain 404.
- PH7 1213 disimulasikan lewat subkelas penulis di container + `Route::flushController()`: toast "coba lagi" (bukan 500), berkas dibuang.
- PH8 peran buatan yang hanya memegang satu dari dua kapabilitas per method Policy: 403.

**MySQL (grup `mysql`, `RequiresMySqlTestDatabase`, masing-masing 5x berturut-turut) `PurchaseOrderPaymentConcurrencyMySqlTest`:**

| No | Balapan | Himpunan hasil sah | Penjaga yang dilepas agar merah |
|---|---|---|---|
| M154 | dua `record('600.00')` serentak, total `'1000.00'` (`ConcurrencyActions`, `waitUntilBlocked`) | tepat 1 sukses + 1 `overpayment`; terbayar `'600.00'`; tanpa 1213 | baca baris pembayaran SEBELUM kunci PO -> dua sukses, `'1200.00'` |
| M155 | dua `void` atas baris sama | 1 sukses + 1 `already_voided`; tepat 1 baris pembatalan | (a) hapus cek "sudah dibatalkan": tetap `already_voided` lewat pemetaan UNIQUE; (b) hapus cek DAN UNIQUE di migrasi -> 2 baris pembatalan |
| M156 | `record` lawan Batal PO (`cancel()`: aset -> PO) | {bayar dulu: PO Dibatalkan, 1 baris} atau {batal dulu: `payment_not_allowed`}; tanpa 1213 | status dibaca bacaan biasa sebelum kunci -> bayar tercatat pada PO Dibatalkan |
| M157 | `record` lawan `closeWithUpload` (aset -> PO -> usulan -> Tindak Lanjut) | keduanya sukses urutan apa pun; tanpa 1213 | penulis mengunci aset PO SESUDAH PO -> 1213 |
| M158 | migrasi naik-turun-naik dua kali | nama FK dan UNIQUE benar, `down()` bersih | `down()` tanpa membuang FK -> galat 1553 |

**Statis (kontrol positif fixture di `tests/Fixtures/`, membaca kode tanpa komentar):**
- K28 `PurchaseOrderPaymentSingleWriterGuardTest`: `PurchaseOrderPayment::create|forceCreate|query()->insert|::make(`, `new PurchaseOrderPayment`, dan `->save(` atas model itu hanya di penulis; `->payments()->create|save|update|delete` dilarang di semua berkas.
- K29 `MoneyArithmeticGuardTest` (`app/Support/PurchaseOrders/**`, payload pembayaran, Daftar PO): dilarang `(float)`, `floatval(`, `round(`, `number_format(`, `->sum(`, `withSum(`, `selectRaw('sum`, `SUM(`; literal `'lunas'`, `'dibayar_sebagian'`, `'belum_dibayar'` hanya di enum; `PurchaseOrderPaymentState::evaluate(` hanya dipanggil dari payload terdaftar.
- K30 `PaymentLockPatternGuardTest`: di `app/Support/PurchaseOrders/Payments` hanya `lockForUpdate()->findOrFail(`; `where(...)->lockForUpdate()` dan `sharedLock` dilarang; `lockForUpdate` pertama menyasar `PurchaseOrder::query()`.
- K31: `storePayment(` hanya dipanggil penulis.

### C12. Urutan kerja Sonnet 6.11c
1. Migrasi, model, enum. 2. Fungsi uang `PurchaseOrderRules`, `PurchaseOrderPaymentState`. 3. `PurchaseOrderFiles::storePayment`/`'payment'`. 4. Penulis + pengecualian + teks `lang/id/ui.php` (`purchase_order_payment.flash.*`, pesan galat). 5. Policy, rute, controller, FormRequest, penyaji. 6. **BERHENTI untuk review tengah Opus.** 7. Test PU/PY/PH/K, MySQL M154-M158 5x, penyesuaian gulung migrasi di enam test. 8. Dokumen. 9. Rantai pemeriksaan: Pint, PHPStan, test terkait dengan `--fail-on-warning`, `migrate:fresh --seed` di database uji (cek 58 / 183), grup mysql penuh, build, `npm run check`, `types:check`. 10. Review akhir Opus.

Bukti ditulis sepanjang kerja di `docs/handoff/2026-11-19-fase-6-11c-bukti.md`: tabel mutasi dengan sha1, hasil 5x tiap test MySQL. Aturan berkas milik pemilik dan larangan git sama dengan rencana 6.11 §7.

## BAGIAN LAYAR: 6.11d (tingkat B)

### D1. Payload
- `PurchaseOrderPaymentPayload` (`app/Support/PurchaseOrders/Payments`, disuntik ke `PurchaseOrderDetailPayload`), hanya bagi `viewPayments`; selain itu `null` TANPA kueri. Bentuk:
  ```
  payments: {
    status, total_value, paid_total, remaining,
    entries: [{ id, kind ('payment'|'void'), paid_on, amount, note, has_invoice,
                invoice_url, voided, voided_note, voids_entry_id, created_by_name,
                created_at, can_void }],
    expected_entry_count,
    can: { record, void },
    record_blocked_reason,
    limits: { note_max, invoice_max_kb, invoice_extensions }
  }
  ```
  Urutan entri di PHP: `created_at` menurun lalu `id` menurun. Nilai uang berupa string dari `sumTotals`/`subtractMoney`. `invoice_url` hanya bila berkas ada; tanpa jalur berkas. `record_blocked_reason` berupa TEKS (Draft dan Dibatalkan). `limits` hanya bila `can.record`. Kueri konstan.
- `tabs` mendapat `payments`. Header G06 memakai `purchase_order.payment_status`, juga hanya bagi `viewPayments`.
- Daftar PO G03: kolom status pembayaran hanya bagi `viewPayments`; SATU kueri `whereIn('purchase_order_id', idsHalaman)` di DALAM closure `Inertia::defer`, dijumlah di PHP. Filter status pembayaran DITUNDA (utang).
- **Q-G5 = A, `VendorMaintenancePayload`** (`app/Support/Maintenance`), digabung ke tab Riwayat Pemeliharaan Detail Aset. Sumber: `vendor_work_items` dengan `finished_at` terisi untuk aset itu. Baris: `{source:'vendor', finished_on (tanggal WIB), started_at, finished_at, cost (= total_price baris PO, string), po_number, po_url, is_unrepairable, work_note}`. Tanpa foto, tanpa catatan URGENT di luar penanda, tanpa id. Urutan gabungan di PHP menurut tanggal menurun. Kueri konstan. Visibilitas: Q-H4 = A (biaya ke semua pemegang `asset.view`, paritas G-211; nomor dan tautan PO hanya `maintenance.view`). Baris dari PO Dibatalkan tampil TANPA biaya berlabel "PO dibatalkan" (Q-H4b = A). DILARANG menulis `asset_maintenances` (dijaga K32: berkas payload tanpa pola tulis).

### D2. Klien
- Tab "Pembayaran" di Detail PO (`components/purchase-orders/payments/`).
- Dialog **Catat Pembayaran**: nominal = input teks dikirim mentah (tanpa `Number`/`parseFloat`); `DateField`; catatan; berkas opsional tanpa `capture`; `expected_entry_count` dan id PO dibekukan di `useState` saat dibuka; menutup HANYA bila `payments.expected_entry_count` di props berubah (pola G-290 T2); 413 lewat `onHttpException`.
- Dialog **Batalkan Pembayaran**: alasan wajib maks 1000; ringkasan (tanggal, nominal) dibekukan; penanda baris "Dibatalkan" pada baris asal dan "Pembatalan" pada baris pembatalan (pola 5.2/S-04); tanpa tombol ubah atau hapus.
- Aksi nonaktif `aria-disabled` + alasan terlihat. Satu cabang `useIsMobileShell()`. Unduh invoice lewat `<a href>`. Uang `formatRupiahExact`. Status pembayaran berupa teks, bukan badge (pola DA-3).
- Riwayat Pemeliharaan: baris vendor berlabel "Vendor · {nomor PO}", tanpa tombol.
- Dialog Batalkan PO: pemberitahuan "PO ini sudah punya pembayaran Rp x" bila terbayar > 0 (Q-H3 = A: tidak ditolak; status pembayaran tetap tampil pada PO Dibatalkan).

### D3. Katalog test 6.11d
**Pest `PurchaseOrderPaymentScreenTest`:** PD1 kunci payload persis per peran (Bendahara lengkap; Sarpras `can` false/false tanpa `limits`; Romo dan Auditor `payments` null DAN nol kueri ke tabel pembayaran, dibuktikan DB::listen); PD2 urutan entri dan `remaining`; PD3 `record_blocked_reason` Draft dan Dibatalkan; PD4 `can_void` false pada baris pembatalan dan baris yang sudah dibatalkan; PD5 kueri konstan Daftar PO (1 lawan 25 PO, jumlah sama); PD6 kolom Daftar PO absen bagi Romo; PD7 tanpa `invoice_path` di JSON (cari substring `purchase-orders/`).

**Pest `VendorMaintenanceHistoryTest`:** VM1 baris kerja selesai muncul dengan `cost === total_price`, baris berjalan tidak muncul; VM2 aset tenant lain atau PO lain tidak bocor; VM3 urutan gabungan dengan catatan internal; VM4 visibilitas menurut Q-H4; VM5 jumlah `asset_maintenances` tetap; VM6 kueri konstan; (tambah) VM7 PO Dibatalkan tampil tanpa biaya berlabel.

**Penjaga K23 diperluas:** literal `t('...')` di direktori baru wajib ada di `lang/id/ui.php`.

**Vitest:** dialog membekukan `expected_entry_count`; menutup hanya bila hitungan berubah, tetap terbuka pada toast konflik dan `errors.amount`; badan berisi `amount` string mentah; 413 lokal; alasan Batalkan wajib; penanda Dibatalkan/Pembatalan; tombol Catat absen tanpa `can.record`; statis: tanpa `Number(`, `parseFloat`, `+amount`, `toFixed`, `dangerouslySetInnerHTML`, `router.post` tanpa `preserveState`; baris vendor tanpa tombol. Setiap test dibuktikan merah lewat mutasi lokal dan dicatat di bukti.

### D4. FigCraft (sesi utama) dan uji asap
- Frame: tab Pembayaran tiga keadaan (Belum Dibayar, Sebagian dengan satu pembatalan, Lunas); dialog Catat (normal, galat lebih bayar); dialog Batalkan Pembayaran; kolom status pembayaran di Daftar PO dan header G06; baris vendor di Riwayat Pemeliharaan; pemberitahuan pembayaran di dialog Batalkan PO.
- Uji asap di `docs/handoff/2026-11-10-uji-asap-fase-6.md`, menggantikan bagian "U6.11 (layar Pembayaran) dan seterusnya": **U6.11c**: bayar sebagian lalu lunas; lebih bayar ditolak dengan sisa tertulis; batalkan lalu status turun; dua tab -> tab kedua "data berubah"; unduh invoice; Bendahara bisa, Sarpras hanya lihat, Romo tanpa tab. **U6.11d**: tampilan ponsel; riwayat vendor di Detail Aset. Dijalankan pemilik di Gate 6.13 (G-319).

### D5. Catatan penjaga K29/K30 untuk 6.11d (ditambah 24 November 2026, review akhir Opus 6.11c)
- Payload 6.11d (tab Pembayaran, kolom status Daftar PO, header G06) WAJIB memuat entri lewat pemuat di `PurchaseOrderPaymentState`, bukan lewat relasi `->payments`, `PurchaseOrderPayment::query()->get(...)`, maupun `SUM` SQL. Usulan: `entriesForOrders(array $orderIds)` (banyak PO, SATU kueri `whereIn`, kolom `ENTRY_COLUMNS` + `purchase_order_id`, dikelompokkan di PHP) untuk Daftar PO, dan `displayEntriesFor($orderId)` untuk tab (kolom tampilan `paid_on`, `note`, `invoice_path`, `created_by`, `created_at` selain `ENTRY_COLUMNS`; `invoice_path` TIDAK dikirim ke klien, hanya `has_invoice`/URL penyaji). `paidTotal()`/`evaluateEntries()` hanya menerima hasil pemuat itu (entri tanpa `ENTRY_COLUMNS` gagal keras).
- `PurchaseOrderPaymentGuardTest::EVALUATE_CALLERS` (K29) saat ini hanya `PurchaseOrderPaymentState`: 6.11d WAJIB menambahkan payload yang memanggil `evaluate()`/`evaluateEntries()` DI SANA (dan kontrol positifnya), bukan melonggarkan pola.
- Pola `paidTotalHits` melarang `->payments` di seluruh `app/`: bila payload memakai properti suntikan bernama `$payments` (mis. entri yang diberikan pemuat), ubah nama properti atau sesuaikan pola dengan fixture kontrol positif baru; DILARANG melonggarkan penjaga secara diam-diam (K29/K30 hanya diubah bersama fixture dan alasan tertulis di PR).

## Dokumen yang diperbarui (di PR yang sama dengan kodenya)
- `docs/ROADMAP.md`: §20D baris 6.11c dan 6.11d; **G-346** (DA-6.11c-1..7 + jawaban Q-H1, Q-H3, Q-H4, Q-H4b); **G-347** (bukti dan batas); §6 utang (filter status pembayaran, laporan Fase 10 membaca evaluator yang sama, kapabilitas tetap; G-196/G-197 tetap "boleh disesuaikan 6.12").
- `docs/architecture/database-schema.md`: §5.2 Catatan 6.11c; baris 344 `payment_status`/`invoice_path` ditandai digantikan.
- `docs/prd/07-mitra-po-pemeliharaan.md`: FR-13 klarifikasi (status dihitung, lebih bayar ditolak, banyak invoice, koreksi lewat pembatalan, status PO yang boleh).
- `docs/design/UI_BLUEPRINT.md`: SCR-G13 menjadi tab Detail PO; SCR-G03 kolom (filter ditunda); alur :738; Riwayat Pemeliharaan baris vendor.
- `CLAUDE.md`: konvensi penulis tunggal pembayaran, urutan kunci, aturan uang `compareMoney`/`subtractMoney`, `PurchaseOrderPaymentState`, K28-K32, gulung migrasi.
- Bukti 6.11c dan 6.11d; langkah uji asap.

## Risiko
1. Uang tanpa float: pertahanan = fungsi string, penjaga K29, test presisi PU1/PY5; SUM SQL tetap menggoda di laporan Fase 10.
2. Kunci PO dipakai bersama (antre dengan Lifecycle dan Portal vendor); jendela pendek; M157 membuktikan tanpa 1213; 1205 dijawab "coba lagi".
3. Snapshot InnoDB: bacaan biasa apa pun sebelum kunci PO meloloskan lebih bayar; dijaga urutan pernyataan di PY1, M154, K30.
4. Pembayaran pada PO yang kemudian Dibatalkan: uang tercatat keluar (Q-H3 = A, pemberitahuan di dialog).
5. Skema "boleh disesuaikan di 6.12" (G-196): skema sengaja minimal.
6. Isi log konkurensi memuat binding SQL (utang 6.9b-2 (d)): catatan pembayaran bisa masuk WARNING.
7. SQLite tidak membuktikan kunci: grup mysql penuh wajib, tiap balapan 5x.

## Keputusan pemilik (19 November 2026, "setuju dengan rencananya": rekomendasi Opus diterima semua)
- **Q-H1 = A:** pembatalan (koreksi) pembayaran boleh di semua status kecuali Draft (catat baru tetap hanya Terbit, Dalam Pengerjaan, Selesai, Ditutup).
- **Q-H3 = A:** Batal PO yang sudah punya pembayaran tidak ditolak; dialog Batalkan memuat pemberitahuan.
- **Q-H4 = A:** biaya baris vendor ke semua pemegang `asset.view`; nomor dan tautan PO hanya `maintenance.view`.
- **Q-H4b = A:** baris vendor dari PO Dibatalkan tampil tanpa biaya, berlabel "PO dibatalkan".

## Tingkat dan review
- 6.11c tingkat A: review Opus tengah (sesudah C12 langkah 6) dan akhir; MySQL M154-M158 5x.
- 6.11d tingkat B: satu review akhir Opus.
- CI sebagai pemeriksa independen; Haiku tidak menulis test; merge menunggu CI hijau dan perintah eksplisit pemilik.
