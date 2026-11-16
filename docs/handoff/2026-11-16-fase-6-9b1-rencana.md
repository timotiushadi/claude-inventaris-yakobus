# Rencana checkpoint 6.9b-1: Batal PO menolak otomatis usulan menunggu (disetujui pemilik 15-16 November 2026)

**STATUS:** rencana final, disetujui pemilik ("A" untuk usulan basi; "setuju semua saran" atas Q-B1..Q-B4). Melengkapi dan mengoreksi `docs/handoff/2026-11-15-fase-6-9-rencana.md` (bila beda, berkas INI yang berlaku untuk 6.9b-1). Draf `arsitek-opus` dari `main` 3a851f3 (6.9a dimerge PR #290). Issue #291, branch `feat/291-cancel-rejects-proposals`. TINGKAT A: review Opus tengah + akhir.

## 0. Keputusan pemilik

| No | Keputusan |
|---|---|
| Usulan basi = A | Saat PO DIBATALKAN (kelak Ditutup, 6.11) semua usulan MENUNGGU milik PO itu otomatis DITOLAK; slot `pending_asset_id` selalu bersih; vendor PO lain tidak terhalang atau melihat usulan PO lain. |
| Q-B1 = A | Penolakan otomatis TETAP menerbitkan satu baris Tindak Lanjut (bunyi BR-45; invarian "setiap usulan yang diputuskan punya tepat satu Tindak Lanjut"; DA-6.9-6). Catatan tafsir PRD-07: "termasuk penolakan otomatis". |
| Q-B2 = A | 6.9b dipecah: 6.9b-1 (berkas ini) lalu 6.9b-2 (Portal H05 + rute petugas + payload tab + penyaji foto; §4 rencana 6.9). Total empat PR untuk 6.9. |
| Q-B3 = A | Dialog Batalkan (SCR-G15) memberi tahu "N usulan menunggu akan ditolak otomatis" (dikerjakan di 6.9c: satu kunci `ui` + satu angka di payload Detail PO; tanpa izin baru). |
| Q-B4 = A | `decided_by` = pembatal (Batal selalu oleh pengguna) walau ia tidak memegang kapabilitas setuju; ditandai `auto_rejection` dan dilabeli "otomatis". Skema dan hook tetap. |

Default arsitek [DA-6.9b-n]: lihat §7.

## 1. Ringkasan

1. Penolakan otomatis berjalan DI DALAM transaksi Batal yang sama (atomik). Usulan dikunci sesudah baris item PO dan sebelum sesi, sehingga sesi tetap dikunci PALING AKHIR (ADR-0013 butir 18).
2. Usulan ditemukan lewat SATU bacaan biasa tanpa kunci (`where('purchase_order_id')->where('decision','menunggu')`) sesudah semua aset terkunci; lalu tiap usulan dikunci lewat kunci utama terurut `SORT_STRING`. Tanpa kunci rentang (K8/K16).
3. Penulis tetap `VendorProposalDecider` lewat metode baru `rejectPendingForEndedOrder()`; Lifecycle memanggilnya lewat kontrak baru `PendingProposalRejector` (pola `WorkSessionTerminator`) dari `guardTransition()`, SEBELUM terminator.
4. `decided_by` = pembatal; `decision_note` = alasan pembatalan PO (wajib, <= 1000 = `NOTE_MAX`); penanda baru kolom `auto_rejection` (`po_dibatalkan`/`po_ditutup`) = SATU migrasi.
5. Skenario tiga langkah (PO1 usulan -> PO1 Batal -> aset A masuk PO2 -> usul di PO2) tertutup.
6. Backfill tidak perlu (belum ada rute penulis usulan; tidak ada seeder/perintah yang menyentuh `vendor_status_proposals`).
7. Antarmuka 6.11 (PO Ditutup) ditetapkan sekarang lewat enum alasan; 6.11 hanya menambah satu cabang di `guardTransition` (dan meninjau pelaku/catatan).

## 2. Temuan dan risiko

- **MAJOR-1 BR-45 tidak membahas penolakan otomatis** (`prd/07:127`, FR-15 butir 4 `:114`): dokumen tidak menjawab; keputusan pemilik Q-B1 = A. Invarian M-test `assertProposalInvariant` (`VendorProposalConcurrencyMySqlTest.php:216-218`) menuntut tepat satu Tindak Lanjut per usulan diputuskan.
- **MAJOR-2 perilaku lama yang dikunci test/dokumen menjadi merah; WAJIB ditulis ulang di PR yang sama dan dicatat:** `test_a9_after_the_order_is_cancelled_approve_is_refused_but_reject_still_works` (`VendorProposalDecideTest.php:239-256`: kini usulan `ditolak` otomatis dan Setujui = `already_decided`); M133 urutan Batal-dulu (`VendorProposalConcurrencyMySqlTest.php:313-319`: `po_not_active`/`menunggu` -> `already_decided`/`ditolak`, Tindak Lanjut 1); M134 urutan Usul-dulu (`:344-346`: usulan `ditolak`); docblock `reject()` di `VendorProposalDecider.php:61-62` ("juga sesudah PO dibatalkan, m-6"); rencana 6.9 §2 m-6, §9 U6.9 langkah (7); ROADMAP §6 utang (c).
- **MAJOR-3 layar tidak bisa membedakan "otomatis" tanpa penanda:** kolom `decision` hanya `menunggu|disetujui|ditolak` (`VendorStatusProposalDecision.php:12-14`) -> kolom `auto_rejection` (migrasi, tingkat A); juga dipakai 6.10 (FR-15 butir 4: daftar membedakan asal baris).
- **MAJOR-4 posisi pemanggilan menentukan aman tidaknya:** rejector WAJIB dipanggil sesudah baris PO terkunci (langkah 6) dan sebelum terminator (`PurchaseOrderLifecycle.php:363-365`). Sebelum kunci aset = snapshot basi (M66b) dan membalik urutan aset lalu usulan (risiko 1213); sesudah terminator = melanggar "sesi PALING AKHIR".
- MINOR-1: parameter konstruktor Lifecycle baru mematahkan subkelas anonim `tests/Feature/PurchaseOrders/PurchaseOrderDocumentHttpTest.php:402` (perbaiki test atau resolusi lewat container). MINOR-2: pemegang `po.cancel` (Admin, Sie Sarpras) tidak memegang `vendor.status-proposal.approve`: ditandai `auto_rejection` + label. MINOR-3: `PurchaseOrderLifecycleUnguardedProbe` menimpa seluruh `guardTransition`, jadi pembatalan lewat probe melewati penolakan otomatis (berguna untuk "data lama" A25; tulis di docblock probe). MINOR-4: `CANCEL_REASON_MAX = 1000` (`PurchaseOrderException.php:73`) terikat ke `VendorProposalDecider::NOTE_MAX = 1000` (test pengikat A26). MINOR-5: pelaku PO Ditutup (pengguna atau sistem) belum dijawab dokumen; kontrak mewajibkan `User` (hook `VendorStatusProposal.php:186-189` mewajibkan `decided_by`); 6.11 wajib meninjau. MINOR-6: usulan menunggu pada PO Selesai tetap dapat disetujui (Selesai masih aktif; keputusan di 6.11). MINOR-7: Batal kini selalu menambah satu SELECT `vendor_status_proposals` (juga Draft): test urutan pernyataan W16 (`WorkSessionCancellationTest.php:166-198`) tetap lulus; test `DB::listen` atas Batal di `PurchaseOrderIssueCancelTest.php` dijalankan ulang. MINOR-8: H05 (`PortalProposalPayload.pending`) tetap menyaring `purchase_order_id` = PO sesi sebagai lapis kedua (6.9b-2).

## 3. Rancangan teknis

### 3.1 Urutan kunci Batal (sesudah perubahan)

```
[luar trx]  baca id aset + id baris PO (tanpa kunci)                      (sudah ada)
BEGIN
 1 aset X  (SEMUA, terurut SORT_STRING, pernyataan pertama)
 2 PO X  (kunci utama)
 3 baris PO X  (kunci utama per id terurut)
 4 [BARU] bacaan BIASA: id+asset_id usulan menunggu milik PO   <- snapshot InnoDB pertama, SESUDAH semua kunci aset
 5 [BARU] usulan X  (kunci utama, terurut SORT_STRING)
     -> UPDATE usulan (S users lewat FK decided_by) -> INSERT follow_up_items (S tenants; aset dan usulan sudah X milik sendiri)
 6 bacaan biasa slot sesi -> sesi X (kunci utama) -> tutup + event               (terminator, tetap PALING AKHIR)
 7 klaim baris PO null -> penanda aset null -> status PO + revisi + event        (sudah ada)
```
Pembanding: Pemutus Setujui/Tolak = aset X -> usulan X -> [S status lewat FK riwayat] -> UPDATE usulan -> INSERT TL; Usul = aset X -> PO -> baris PO -> baris kerja -> sesi -> bacaan slot -> INSERT usulan; Mulai/Selesai = aset (semua) -> PO -> baris PO -> baris kerja -> sesi; Buka sesi = PO -> sesi lama; Tutup/Terbitkan Ulang = sesi; Admin edit status = master_statuses X.

Argumen tanpa siklus: Batal lawan pemutus: keduanya mengunci aset X sebelum usulan pada aset X (usulan milik PO ini selalu pada aset PO ini); pemegang X pertama menang, yang lain menunggu di X tanpa memegang usulan. Batal lawan Usul: Usul pada PO yang sama terserialisasi di aset X; Usul hanya memegang X lalu menunggu PO yang belum dipegang Batal; Usul pada PO lain tidak mungkin menyentuh aset X (aset dalam PO aktif tidak dapat diklaim PO lain); bacaan langkah 4 tanpa kunci jadi tidak ada gap lock yang menahan INSERT usulan PO lain. Batal lawan Mulai/Selesai: awalan identik; usulan tidak disentuh Mulai. Batal lawan Buka/Tutup sesi: usulan dikunci sebelum sesi; tak ada jalur sesi yang mengunci usulan. Batal lawan Admin edit status: UPDATE usulan tidak mengubah kolom FK status dan INSERT Tindak Lanjut tidak ber-FK ke status; tidak ada kontak baru dengan `master_statuses`. Antar usulan: hanya Batal mengunci banyak usulan dan terurut.

### 3.2 Kontrak

```php
namespace App\Contracts\PurchaseOrders;

interface PendingProposalRejector
{
    /** Tolak SEMUA usulan menunggu milik $lockedOrder (Batal; kelak Ditutup 6.11). Dipanggil SATU kali oleh
     *  PurchaseOrderLifecycle::guardTransition(), di dalam transaksi pemanggil, SESUDAH semua aset PO eksklusif, PO, dan baris PO
     *  terkunci, SEBELUM WorkSessionTerminator. Tidak mengunci aset/PO lagi; usulan dicari TANPA kunci lalu dikunci lewat kunci
     *  utama terurut. @param array<string, Asset> $lockedAssets kunci = id huruf kecil. @return int jumlah yang ditolak. */
    public function rejectPendingForEndedOrder(PurchaseOrder $lockedOrder, array $lockedAssets, VendorProposalAutoRejection $why, User $by, string $note): int;
}
```
Enum baru `App\Enums\VendorProposalAutoRejection`: `PoDibatalkan = 'po_dibatalkan'`, `PoDitutup = 'po_ditutup'` (yang kedua belum dipakai sampai 6.11). Binding `AppServiceProvider`: `PendingProposalRejector::class` -> `VendorProposalDecider::class`.

### 3.3 `VendorProposalDecider::rejectPendingForEndedOrder`

(1) Penjaga awal: `DB::transactionLevel() < 1` -> `LogicException`; TenantContext harus sama dengan tenant PO, kalau tidak `LogicException` (pola `markInProgressByWorkSession`, `PurchaseOrderLifecycle.php:563`); `$note = self::normalizeNote($note)`. (2) `pluck('asset_id','id')` dengan filter `purchase_order_id` dan `decision = menunggu` (bacaan biasa); kosong -> 0. (3) Per id terurut `SORT_STRING`: `lockForUpdate()->find($id)`; null atau sudah final: lewati; `purchase_order_id` tidak cocok atau aset tidak ada di `$lockedAssets`: `LogicException` (gagal keras; mengunci usulan yang asetnya tidak terkunci melanggar urutan kunci). (4) Penulisan keputusan diekstrak ke `private writeDecision()` dipakai bersama `decide()`: `decision = ditolak`, slot null, `decided_by` = `$by`, `decided_at` = sekarang, `decision_note` = `$note`, `auto_rejection` = `$why`; INSERT Tindak Lanjut (Q-B1 = A).

### 3.4 Migrasi dan model

Migrasi `2026_11_1x_010001_add_auto_rejection_to_vendor_status_proposals`: `auto_rejection` VARCHAR(20) NULL, tanpa indeks; `down()` = `dropColumn`. Konvensi: test migrasi yang menggulung `2026_11_15_*` ikut menggulung migrasi ini LEBIH DULU. Model `VendorStatusProposal`: `auto_rejection` masuk `GUARDED_COLUMNS` + cast enum; hook `creating`: kolom harus null; hook `updating`: kolom terisi hanya bila `decision` baru = `ditolak`; sesudah final tidak berubah (aturan isi-sekali). PHPDoc `@property` diperbarui.

### 3.5 Lifecycle

Cabang `Dibatalkan` di `guardTransition`: `$this->proposals->rejectPendingForEndedOrder($order, $assets, PoDibatalkan, $by, $note)` lalu terminator. `$note` (alasan) diteruskan ke `guardTransition` (signature `protected` berubah; `PurchaseOrderLifecycleUnguardedProbe:18` ikut menyesuaikan). Injeksi lewat konstruktor (eksplisit, setara terminator) dan perbaiki `PurchaseOrderDocumentHttpTest.php:402`; alternatif resolusi container di metode `protected proposalRejector()` (pola `AssetStatusChanger::conditions()`). Docblock kelas (`:44-67`) langkah 8, docblock `:330-344`, kontrak `WorkSessionTerminator` (teks "sesudah ... baris item PO"), docblock probe, dan docblock `reject()` di pemutus diperbarui.

### 3.6 Teks dan penjaga

`lang/id/ui.php`: `status_proposal.auto_rejected.po_dibatalkan` = "Ditolak otomatis: PO dibatalkan", `.po_ditutup` disiapkan (dipakai payload tab di 6.9b-2). `lang/id/portal.php` tidak berubah (vendor tidak melihat keputusan, DA-6.9-9). Penjaga **K17** (baru): `PurchaseOrderLifecycle` hanya menyebut `PendingProposalRejector`; dilarang `VendorProposalDecider`, `VendorStatusProposal`, `FollowUpItem`; `rejectPendingForEndedOrder(` hanya didefinisikan di pemutus dan hanya dipanggil di Lifecycle; fixture kontrol positif per pola. K14 tetap + fixture bahwa metode baru di pemutus tidak memicu pelanggaran. K16 tetap berlaku (bacaan langkah 2 bukan `lockForUpdate`; fixture `where('purchase_order_id')->lockForUpdate()` tetap merah).

### 3.7 Dampak ke 6.9b-2, H05, G10

G10: payload tab menambah `auto_rejection` (null atau kode) di samping `decision`, `decided_by_name` (= pembatal), `decided_at`, `decision_note` (= alasan batal); klien memakai label otomatis; `can.approve`/`can.reject` false karena sudah final. H05: usulan menunggu milik PO lain tidak pernah dimuat; vendor PO lain tidak mendapat `proposal_pending` karena usulan lama. Sesi ditutup (petugas atau 60 hari) dengan usulan menunggu: tetap menunggu dan dapat diputuskan (A12). PO Selesai: dapat diputuskan; keputusan di 6.11. PO Ditutup: 6.11 memakai kontrak yang sama dengan `PoDitutup`.

## 4. Katalog test

Konvensi: `--fail-on-warning`; tiap test dibuktikan merah lewat mutasi lokal (tidak di-commit; dicatat); PO aktif HANYA lewat inti Lifecycle; Batal lewat pintu publik `cancel()` dari container, BUKAN `UnguardedProbe` kecuali A25; test MySQL memakai `RequiresMySqlTestDatabase`, `waitUntilBlocked`, diulang 5x berturut-turut; test HTTP MySQL `withoutVite()`; jalankan juga dengan `-d zend.exception_string_param_max_len=0 -d zend.exception_ignore_args=1`; berkas milik pemilik tidak tersentuh dan jangan `git add` folder utuh.

**Pest SQLite** (`tests/Feature/VendorProposals/CancelRejectsProposalsTest.php`)

| No | Data awal | Hasil konkret | Lulus palsu / mutasi merah |
|---|---|---|---|
| A16 | PO Dalam Pengerjaan, 4 aset, 3 usulan menunggu (aset 1-3), sesi terbuka | Batal berhasil. Ketiga usulan: `ditolak`, `auto_rejection=po_dibatalkan`, slot NULL, `decided_by`=pembatal, `decision_note`=alasan di-trim; riwayat status 0 baris; `master_status_id` keempat aset tetap; Tindak Lanjut 3 baris `terbuka`; event PO baru tepat 1 (`dibatalkan`); revisi +1; sesi `po_dibatalkan` dengan `closed_by`=pembatal; penanda aset null | Mutasi: hapus panggilan di `guardTransition` -> merah |
| A17 | Usulan di PO yang sama yang SUDAH final manual; usulan menunggu PO2 aktif (aset lain); usulan tenant B | Hanya usulan menunggu PO ini yang berubah; `updated_at`, `decided_by`, `decision_note` baris lain identik (dibaca lewat `DB::table`; baris tenant B dipastikan ADA) | Mutasi: buang filter `purchase_order_id` -> merah |
| A18 | MAJOR-1: usulan aset A di PO1, Batal PO1, A masuk PO2 (lewat inti), vendor PO2 memulai A | `propose` di PO2 sukses (bukan `proposal_pending`) | Kontrol: binding no-op -> `proposal_pending` |
| A19 | Kegagalan sesudah penolakan (terminator dipaksa melempar, pola `failOn` W-test) dan rejector melempar | Semua rollback: usulan menunggu, slot terisi, Tindak Lanjut 0, PO tidak Dibatalkan, sesi terbuka | Mutasi: rejector membuka `DB::transaction` sendiri (savepoint ditelan) -> merah |
| A20 | `DB::listen` + `TransactionBeginning` (pola W16) | Dalam transaksi Batal: `assets` pertama; `purchase_orders` < `purchase_order_items` < SELECT `vendor_status_proposals` < UPDATE `vendor_status_proposals` < INSERT `follow_up_items` < `work_sessions`; tak ada `vendor_status_proposals` sebelum kunci aset terakhir | Mutasi: panggil rejector sebelum loop aset atau sesudah terminator -> merah |
| A21 | Hitungan pernyataan | PO tanpa usulan (Draft dan Dalam Pengerjaan): tepat 1 pernyataan pada `vendor_status_proposals`, 0 pada `follow_up_items`; N=3: 1 SELECT + 3 kunci + 3 UPDATE + 3 INSERT | Mutasi: kueri per aset |
| A22 | Batal dari Draft dan dari Terbit | Sukses, tanpa tulisan usulan (regresi `PurchaseOrderIssueCancelTest` hijau) | |
| A23 | Penjaga model `auto_rejection` | Ditolak bila: diisi di luar `unlocking`; diisi bersama `disetujui`; diisi saat `creating`; diubah sesudah final | Mutasi per aturan hook |
| A24 | Kontrak dipanggil langsung | Di luar transaksi: `LogicException`; tenant salah: `LogicException`; usulan yang asetnya tidak ada di `$lockedAssets` (dibuat lewat `DB::table`): `LogicException`, tanpa tulisan | |
| A25 | Ganti A9 lama | (a) Sesudah Batal sungguhan, Setujui = `already_decided`. (b) Data lama lewat `UnguardedProbe` (penanda lepas, usulan tetap menunggu): Setujui = `po_not_active`, Tolak manual lolos dengan 1 Tindak Lanjut (`po_not_active` tetap teruji sebagai lapis pertahanan) | |
| A26 | Ikatan batas | `CANCEL_REASON_MAX <= VendorProposalDecider::NOTE_MAX`; alasan 1000 karakter multibyte tersimpan utuh di `decision_note` | Mutasi: `NOTE_MAX = 999` |
| A27 | HTTP Batal (rute petugas, Inertia) | 303 + toast; usulan ditolak lewat controller dan container (ujung ke ujung) | |
| A28 | Keputusan review tengah (16 November 2026): `normalizeNote` PALING AWAL di `rejectPendingForEndedOrder` | Batal lewat probe `move(..., Dibatalkan)` TANPA catatan pada PO TANPA usulan melempar `note_required` (kontrak `string $note` tegas; lima test lama yang membatalkan tanpa catatan ditulis ulang agar memberi catatan, termasuk satu test MySQL) | Mutasi: kembalikan `normalizeNote` ke sesudah pemeriksaan kosong -> merah |
| D18a-c | Pola D17 (`PendingProposalRejectorGuardTest`) | a) container menghasilkan `VendorProposalDecider`; b) Batal lewat pintu publik TANPA penggantian binding menolak usulan; c) kontrol: binding no-op membuat (b) gagal | |
| K17 | Statis | §3.6, fixture tiap pola | |
| Regresi | Dijalankan ulang | `tests/Feature/WorkSessions`, `VendorWork`, `PurchaseOrders`, `VendorProposals` | |

**MySQL** (`VendorProposalConcurrencyMySqlTest`, tambahan; tiap balapan 5x berturut-turut)

| No | Skenario | Hasil | Bukti merah |
|---|---|---|---|
| M133' | (diperbarui) Setujui vs Batal | Batal-dulu: `already_decided`, usulan `ditolak` otomatis, Tindak Lanjut 1, riwayat 0 | |
| M134' | (diperbarui) Usul vs Batal | Usul-dulu: usulan tersimpan lalu `ditolak` otomatis | |
| M141 | Batal (3 usulan, 3 aset) vs Setujui usulan aset tengah, dua urutan | Setujui-dulu: 1 disetujui (riwayat 1) + 2 otomatis; Batal-dulu: 3 otomatis, `already_decided`, riwayat 0; tanpa 1213; invarian | Panggil rejector sebelum kunci aset: 1213 atau `waitUntilBlocked` gagal |
| M142 | Batal vs Usul (aset belum berusulan), dua urutan | Usul-dulu: 1 baris `ditolak` otomatis + Tindak Lanjut; Batal-dulu: `session_ended`, 0 baris | |
| M143 | Batal vs Tolak manual, dua urutan | Tolak-dulu: `auto_rejection` NULL, pelaku petugas; Batal-dulu: `already_decided`; tepat 1 Tindak Lanjut per usulan | Lewati cek `menunggu` di rejector: UNIQUE `fui_proposal_unique` menolak |
| M144 | Batal vs Mulai/Selesai vendor aset lain PO sama (ada usulan menunggu), dua urutan | Tanpa 1213, hasil sah | |
| M145 | Batal sementara penahan memegang X baris status tujuan usulan (`lock_wait_timeout` 2 detik) | Batal SUKSES (tidak menyentuh `master_statuses`) | Mutasi: rejector membaca status dengan `sharedLock` -> 1205 |
| M146 | Batal PO1 ditahan sesudah menolak usulan (penahan memegang baris `work_sessions` PO1), lalu Usul di PO2 (dibuat sesudah PO1; uuid7 lebih besar), `lock_wait_timeout` 2 detik | Usul PO2 SELESAI selagi Batal tertahan | Mutasi: `where('purchase_order_id')->lockForUpdate()` (gap/next-key di `vsp_po_created_idx`) -> Usul PO2 1205 (bukti larangan K16) |
| M147 | Batal ganda (klik ganda) dengan usulan | 1 sukses, 1 `stale_revision`; usulan ditolak sekali, Tindak Lanjut sekali | |

Jebakan: data uji harus SUNGGUH punya usulan menunggu pada aset yang terkunci (bukan di PO lain); M146 tergantung urutan uuid7: asersi `strcmp` sebelum balapan; antrean InnoDB tidak FIFO: asersi "hasil sah"; proses anak me-resolve Lifecycle dari container sehingga binding sungguhan ikut teruji.

## 5. Urutan pengerjaan dan review

1. Migrasi, enum, penjaga model, kontrak, binding, metode pemutus, perubahan Lifecycle dan probe, K17; test A16, A19, A20, A23, A24, D18. **REVIEW TENGAH Opus** (posisi panggilan, snapshot, kunci).
2. A17, A18, A21, A22, A25-A27; tulis ulang A9, M133, M134; M141-M147 (5x); grup `mysql` PENUH dijalankan ulang (Batal disentuh di banyak test VendorWork/WorkSession); dokumen; rantai pemeriksaan. **REVIEW AKHIR Opus.**
3. 6.9b-2 sesuai §4 rencana 6.9: payload tab menambah `auto_rejection`.

## 6. Dokumen di PR ini

`docs/handoff/2026-11-15-fase-6-9-rencana.md`: §0 keputusan 15-16 November (usulan basi = A, Q-B1..Q-B4), §2 m-6 ditulis ulang (Batal menolak otomatis; Setujui sesudah Batal = `already_decided`; `po_not_active` hanya data lama; Ditutup di 6.11), §3.3 diagram Batal baru, §4 dipecah 6.9b-1/6.9b-2 (payload tab menambah `auto_rejection`), §6 katalog (A9/M133/M134 diperbarui), §9 U6.9 langkah (7) menjadi "Batalkan PO selagi ada usulan menunggu: tab menampilkan 'Ditolak otomatis: PO dibatalkan', tombol tidak ada, Tindak Lanjut lahir; aset itu di PO baru dapat diusulkan lagi". `docs/ROADMAP.md`: baris 6.9a menjadi `[x]` dengan PR #290 (3a851f3) dan CI hijau, baris 6.9b dipecah 6.9b-1/6.9b-2 + urutan pengerjaan, G-332 catatan keputusan, G baru untuk 6.9b-1 (keputusan, DA, bukti), §6 utang (c) ditutup sebagian (Dibatalkan selesai; Ditutup diwariskan ke 6.11), baris 6.11: wajib memanggil `PendingProposalRejector` dengan `PoDitutup` dan memutuskan nasib usulan di PO Selesai, §24 status. `CLAUDE.md`: butir Purchase Order/Terbit-Batal (urutan Batal "... baris PO -> usulan menunggu (bacaan biasa lalu kunci utama terurut) -> sesi"), butir pemutus 6.9a (metode baru, kontrak, binding, K17), butir `WorkSessionTerminator` tetap PALING AKHIR, baris status 6.9a selesai (PR #290, 3a851f3). `database-schema.md` §5.2 + `.mmd`: kolom `auto_rejection`. PRD-07: catatan tafsir FR-15/BR-45 ("termasuk penolakan otomatis"). ADR-0013: catatan perubahan butir 18 (jalur Batal kini juga mengunci usulan sebelum sesi; isi keputusan tidak berubah). Kode: docblock kontrak `WorkSessionTerminator`, docblock Lifecycle, `reject()`, `PurchaseOrderLifecycleUnguardedProbe`.

## 7. Default arsitek [DA-6.9b-n]

1 Penolakan otomatis di dalam transaksi Batal yang sama. 2 Posisi: sesudah baris PO terkunci, sebelum terminator. 3 Penemuan usulan lewat bacaan biasa filter `purchase_order_id` + `decision` (bukan slot per aset) supaya usulan PO lain pada aset yang sama tidak tersentuh. 4 Kontrak `PendingProposalRejector` dengan enum alasan; `decided_by` pembatal. 5 `decision_note` = alasan batal. 6 Injeksi via konstruktor Lifecycle. 7 Tanpa backfill.

## 8. Perintah untuk pengembang-sonnet 6.9b-1 (TAHAP 1: sampai titik review tengah)

Konteks: issue #291, branch `feat/291-cancel-rejects-proposals` (sudah aktif; JANGAN ganti; JANGAN commit/push; JANGAN `git add` folder utuh). Berkas milik pemilik (`.tmp-transfer`, `Claude outputs`, `Dummy*Seeder`, `database/seeders/data`, `tests/Feature/Seeders`, `.figcraft` di akar) dan `public/hot` tidak boleh disentuh/dipindah. JANGAN `migrate:fresh` pada `inventory_yakobus`; MySQL Laragon: nyalakan bila perlu lalu MATIKAN lagi dan laporkan. Baca `CLAUDE.md` (Purchase Order penulis tunggal, Terbit/Batal, WorkSessionTerminator, 6.9a), berkas ini, `docs/adr/0013-akses-vendor.md` butir 18, `PurchaseOrderLifecycle`, `WorkSessionTerminator` + implementasinya, `VendorProposalDecider`, `VendorStatusProposal`, test Batal/W16. Kerjakan §5 langkah 1: migrasi + enum + penjaga model + kontrak + binding + `rejectPendingForEndedOrder` + perubahan Lifecycle (`guardTransition` meneruskan alasan; konstruktor; perbaiki `PurchaseOrderDocumentHttpTest.php:402`; probe) + K17; test A16, A19, A20, A23, A24, D18; rerun `tests/Feature/PurchaseOrders`, `WorkSessions`, `VendorWork`, `VendorProposals`. Tulis ulang A9 menjadi A25 hanya bila test lama merah (catat). Lalu BERHENTI di titik review tengah dan lapor. Bukti merah (mutasi) untuk setiap test. Bila bentrok dokumen atau keputusan desain baru: BERHENTI dan lapor.
