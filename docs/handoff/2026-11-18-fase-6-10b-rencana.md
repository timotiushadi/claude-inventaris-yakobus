# Rencana final checkpoint 6.10b: layar Daftar Tindak Lanjut (SCR-G11) dan Usulan Status Vendor (IA 7.5)

**STATUS:** rencana final, disetujui pemilik 18 November 2026 ("setuju semua saran": Q-F1 = B, DA-6.10b-1..14 berlaku). Issue #301, branch `feat/301-follow-up-list-screens`. Disusun `arsitek-opus` dari kode 6.10a (PR #300, dimerge 7f0390e). Melengkapi `docs/handoff/2026-11-18-fase-6-10-rencana.md`; bila berbeda, berkas ini berlaku untuk 6.10b. Status resmi dibaca dari `docs/ROADMAP.md` §20D. **Tingkat B**, satu review akhir Opus.

## 1. Ringkasan
1. Hampir semua server sudah ada dari 6.10a (penutup, kueri, payload, umur, Policy, rute Tutup). Yang belum: `FollowUpController::index` + rute `follow-ups.index`, controller dan rute 7.5 (`status-proposals.index`), dua anak menu, gerbang Tugas Saya (Q-E3 = A), dan alamat cadangan sesudah Tutup. Tanpa migrasi, kapabilitas baru, penulis baru, atau kunci baru; seed tetap 58 / 183.
2. Klien: halaman G11 (tabel desktop dan kartu ponsel lewat SATU cabang `useIsMobileShell`), dialog Tutup, halaman 7.5 baca-saja, `?tab=` masuk di `show.tsx`.
3. **Temuan desain (dibaca dari kode Inertia 3.7.0):** sesudah POST Tutup server mengalihkan kembali ke daftar; pada kunjungan hasil pengalihan itu prop tertunda `follow_ups` KOSONG (undefined) saat `onSuccess` (`mergeProps` hanya menggabungkan props lama pada permintaan parsial; `<Deferred>` kembali ke kerangka bila prop kosong). Maka pola 6.9c (putuskan tutup di `onSuccess`) TIDAK bisa disalin: aturan tutup dinilai dari prop `follow_ups` yang berlaku pada render, dan dialog wajib hidup di LUAR `<DeferredList>`.
4. Test lama yang berubah: `FollowUpCloseHttpTest::test_f22` (alamat cadangan), mock `show.test.tsx` (tambah `usePage`), daftar berkas K14/K22. Test menu P6 dan `TasksControllerTest` lama tetap hijau tanpa ubahan.
5. **Satu PR, tiga tahap, tingkat B** (server tipis + Pest; klien + vitest; dokumen). Bagian wewenang (middleware `can:`, Tugas Saya, menu) tidak menaikkan tingkat: Policy-nya diuji di 6.10a (F25-F27), di sini hanya penyambungan dan dibuktikan test tujuh role. Sonnet BERHENTI dan melapor bila perlu mengubah kelas 6.10a (`FollowUpListQuery`, `FollowUpRowPayload`, `FollowUpAge`, `PendingProposal*`), Policy, model, relasi, atau kunci: itu menaikkan ke tingkat A.

## 2. Keputusan pemilik
**Q-F1 = B:** alasan tombol nonaktif Penghapusan dan Penggantian memakai bahasa awam: "Belum tersedia. Fitur Penghapusan (atau Penggantian) Aset menyusul." (kunci `follow_up.row.unavailable_dispose` dan `follow_up.row.unavailable_replace`), bukan "Tersedia di Fase 8" (istilah internal; DA-6.10-12 diganti hanya untuk teksnya, perilaku nonaktif beralasan G-206 tetap).
Nama pengguna yang dihapus (utang 6.10a (l)): bukan pertanyaan; pencarian di `app/` tidak menemukan jalur yang menghapus pengguna; DA-6.10b-9 memakai "—" (sama dengan tab 6.9c).

## 3. Kontrak data (tipe TS persis, dibaca dari kode PHP)
```ts
// = AssetStatus di components/assets/status-badge.tsx (StatusBadgePayload::for)
type StatusBadgePayload = { name: string; dihitung_aset_aktif: boolean; wajib_diaudit: boolean; mengunci_transaksi: boolean };

export type FollowUpRow = {
  id: string; status: 'terbuka' | 'ditutup'; origin: 'disetujui' | 'ditolak';
  auto_rejection: 'po_dibatalkan' | 'po_ditutup' | null;
  created_at: string;            // toIso8601String(), UTC +00:00
  age_days: number | null;       // null bila ditutup; HANYA dari server (FollowUpAge)
  asset: { id: string; asset_number: string; name: string };
  current_status: StatusBadgePayload;
  proposal: { status_at_proposal: StatusBadgePayload; proposed_status: StatusBadgePayload; vendor_note: string | null;
              decision_note: string | null; decided_by_name: string | null; decided_at: string | null };
  purchase_order: { id: string; po_number: string };
  closed_by_name: string | null; closed_at: string | null; closed_note: string | null;
  can: { close: boolean };       // = canClose && status terbuka
};
export type Paginated<T> = { data: T[]; current_page: number; last_page: number; per_page: number; total: number;
  from: number | null; to: number | null; prev_url: string | null; next_url: string | null };
export type FollowUpFilters = Partial<{ status: 'terbuka' | 'ditutup' | 'semua'; origin: 'disetujui' | 'ditolak';
  asset: string; po: string; from: string; to: string }>;
type FollowUpsPageProps = {
  follow_ups?: Paginated<FollowUpRow>;   // Inertia::defer(..., rescue: true), grup default
  filters: FollowUpFilters | [];         // PHP array kosong terkirim sebagai JSON [] (pola PO index)
  has_any: boolean; open_count: number;
  can: { view_asset: boolean; move: boolean; view_purchase_order: boolean; close: boolean };
};
export type PendingProposalRow = { id: string; asset: { id: string; asset_number: string; name: string };
  current_status: StatusBadgePayload; proposed_status: StatusBadgePayload;
  purchase_order: { id: string; po_number: string }; created_at: string; session_label: string /* spk_number */ };
type PendingProposalsPageProps = {
  pending_proposals?: Paginated<PendingProposalRow>;   // nama BUKAN status_proposals (beda dari prop Detail PO)
  can: { view_asset: boolean; view_purchase_order: boolean };
};
```

## 4. Desain

### C2. Server (tahap 1)
**`FollowUpController::index`**: `Route::get('maintenance/follow-ups', [FollowUpController::class, 'index'])->name('follow-ups.index')->middleware(['tenant', 'can:viewAny,'.FollowUpItem::class])` (dekat rute close). Langkah: (1) `$filters = FollowUpListQuery::filtersFrom($request->query())`; (2) bila `page > 1`: `$total = $query->total($filters)`, bila `$total > 0` dan `page > lastPage` alihkan ke `fullUrlWithQuery(['page' => $lastPage])` (pola PO, tanpa COUNT di halaman 1); (3) `$today = FiscalCalendar::today()` dan `$canClose` dihitung SEKALI per permintaan; (4) `Inertia::render('follow-ups/index', [...])`: `follow_ups` = `Inertia::defer(fn () => ..., rescue: true)` dengan di DALAM closure `$query->paginate($filters)->withQueryString()` (kelas 6.10a tidak memanggil `withQueryString`; JANGAN mengubah kelas itu) lalu peta `FollowUpRowPayload::for($item, $today, $canClose)` + 9 kunci paginasi; `filters` = `array_filter(array_intersect_key($filters, array_flip(['status','origin','asset','po','from','to'])), filled)` (`page` dikecualikan); `has_any` = `fn () => $query->hasAny()` dan `open_count` = `fn () => $query->openCount()` (keduanya `fn`, BUKAN tertunda: FB2); `can`: `view_asset` = `abilities->has($user,'asset.view')`, `move` = `abilities->has($user,'asset.move')`, `view_purchase_order` = `$user->can('viewAny', PurchaseOrder::class)`, `close` = `$user->can('close', new FollowUpItem)` (Policy tidak membaca baris; DA-2). Ganti dua `back(303, fallback: route('dashboard'))` di `close()` (sukses dan konkurensi) menjadi `route('follow-ups.index')`; hapus komentar "Fallback dashboard di 6.10a".

**Controller 7.5** `App\Http\Controllers\Maintenance\StatusProposalListController::index`; rute `GET maintenance/status-proposals`, nama `status-proposals.index`, middleware `['tenant', 'can:viewAny,'.VendorStatusProposal::class]` (Policy ditemukan otomatis menurut nama; pastikan lewat FB12). `page` lewat `Validator::make($request->query(), ['page'=>['nullable','integer','min:1']])->valid()`; pengalihan halaman di luar jangkauan memakai `PendingProposalListQuery::total()` hanya bila `page > 1`; `pending_proposals` = `Inertia::defer(..., rescue: true)` dengan `paginate($page)->withQueryString()` + `PendingProposalRowPayload::for`; `can` = `{view_asset, view_purchase_order}`; tanpa rute tulis.

**Menu** (`MenuBuilder::MAINTENANCE_CHILDREN`, urutan persis): `recommendations` (`maintenance.recommendations.index`, `maintenance.view`), `purchase_orders` (`purchase-orders.index`, `maintenance.view`), `status_proposals` (`status-proposals.index`, `vendor.status-proposal.approve`), `follow_ups` (`follow-ups.index`, `maintenance.followup.manage`). `childGroup()` sudah bercabang eksplisit; tidak ada cabang baru. Anak memakai satu kapabilitas (DA-6.10-5) sedangkan Policy dua (`... DAN maintenance.view`): sama di seed untuk ketujuh role (FB10); batas jujur: role buatan yang memegang `followup.manage` tanpa `maintenance.view` melihat menu lalu 403. Teks: `shell.maintenance_menu.status_proposals` = "Usulan Status Vendor", `shell.maintenance_menu.follow_ups` = "Daftar Tindak Lanjut".

**Tugas Saya (Q-E3 = A):** `TasksController::hrefForCategory(string $category, User $user)` ditambah konstanta `CATEGORY_GATES = ['follow_up' => ['viewAny', FollowUpItem::class]]`; bila ada gerbang dan `! $user->can(...)`, hasilnya `null`. Memakai Policy (DA-6.10b-3), bukan kapabilitas tunggal. `TaskComposer` dan `DashboardComposer` TIDAK disentuh (G-209, C51 OPEN). `TasksControllerTest` lama tetap hijau (test 1 tidak memeriksa href `follow_up`; test "kategori tanpa rute" memakai Admin dan kategori `audit_*`).

### C3. Halaman G11 `resources/js/pages/follow-ups/index.tsx` + `components/follow-ups/`
Berkas: `types.ts`, `follow-up-filters.tsx`, `follow-up-list.tsx` (anak `DeferredList`), `follow-up-table.tsx` (desktop), `follow-up-cards.tsx` (ponsel), `follow-up-row-parts.tsx`, `follow-up-close-dialog.tsx`, test masing-masing.

- **Kepala:** h1 `tabIndex={-1}` (cadangan fokus); teks "N Tindak Lanjut terbuka" (N = `open_count`, angka server); panel penegas netral `bg-surface` (sumber baris adalah usulan vendor; Pemindahan tidak menutup baris; penutupan tidak dapat dibuka ulang).
- **Filter** (`<form role="search">`, hanya bila `has_any`): `status` `<select>` Terbuka/Ditutup/Semua (nilai `filters.status ?? 'terbuka'`); `origin` Semua/Disetujui/Ditolak (otomatis termasuk ditolak); `asset` dan `po` teks `maxLength={100}`; `from`/`to` `DateField` dengan `min`/`max` silang (pola `movements/index.tsx`). Kirim `router.get(FollowUpController.index().url, params, {preserveState:true, preserveScroll:true, replace:true})`; `params`: kunci kosong dibuang, `status === 'terbuka'` dibuang, tanggal hanya bila `isIsoDate`, `page` tidak pernah dikirim. Reset = `router.get(url, {})`. "Ada filter" = salah satu kunci terisi selain `status === 'terbuka'`.
- **Daftar** `<DeferredList data="follow_ups">` (semua pembaca baris di anak); SATU cabang `useIsMobileShell()` (desktop `<table>`, ponsel `<ul>` kartu; tanpa menu titik tiga); urutan = urutan server (tanpa `.sort`). Kolom: **Aset** (nomor `Link` ke `AssetController.show(id)` bila `can.view_asset`, selain itu teks; nama); **Sumber** (teks tetap "Usulan Vendor" di setiap baris, Blueprint baris 1234, + label asal: `disetujui` = "Usulan disetujui", `ditolak` tanpa auto = "Usulan ditolak", auto = kunci `status_proposal.auto_rejected.{kode}`); **Usulan** (`StatusBadge status_at_proposal` -> `StatusBadge proposed_status` + "Status sekarang: {current_status.name}"); **PO** (`po_number` + tautan "Lihat usulan" ke `PurchaseOrderScreenController.show(id, {query:{tab:'status_proposals'}})` bila `can.view_purchase_order`); **Masuk** (`formatDateTimeWib(created_at)` + `t('follow_up.row.age', {count: age_days})` bila `age_days !== null`); **Penanganan** ("Terbuka" atau "Ditutup oleh {closed_by_name ?? '—'} · {formatDateTimeWib(closed_at)}", teks biasa, bukan `StatusBadge`); **Aksi** hanya pada baris terbuka. Tombol "Rincian" (`aria-expanded`, `aria-controls`) membuka baris lebar penuh: catatan vendor (atau "—"), "Diputuskan oleh {decided_by_name ?? '—'}" atau bila otomatis "Pembatal PO: ..." (Q-B4), waktu keputusan, "Catatan keputusan" atau bila otomatis "Alasan pembatalan", catatan penutupan; semua teks bebas `whitespace-pre-wrap break-words` sebagai teks React. Kartu ponsel menampilkan semuanya langsung (tanpa Rincian).
- **Aksi baris terbuka:** **Tutup** (bila `row.can.close`; id elemen `follow-up-close-{id}`; `min-h-11`); **Pindahkan** (`Link` ke Detail Aset, hanya bila `can.view_asset && can.move`); **Penghapusan** dan **Penggantian**: `aria-disabled="true"` + `aria-describedby` ke teks alasan terlihat (Q-F1 = B), BUKAN atribut `disabled`, tanpa `onClick`.
- **Empat keadaan kosong:** (1) `!has_any`: "Belum ada Tindak Lanjut. Baris terbit saat usulan status vendor disetujui atau ditolak."; (2) `has_any`, tanpa filter, `total === 0`: "Semua Tindak Lanjut sudah ditangani" dengan tautan ke `status=ditutup`; (3) ada filter dan `total === 0`: "Tidak ada yang cocok dengan filter" + Reset; (4) `total > 0` dan `data` kosong: `OutOfRangeNotice`. Paginasi `PaginationBar` dengan `prev_url`/`next_url` apa adanya; `useRememberListRows('follow_ups', n)`.
- **Dialog Tutup** (`follow-up-close-dialog.tsx`, pola `status-proposal-decision-dialog.tsx`, dirender di TINGKAT HALAMAN sebagai saudara `<DeferredList>`): state halaman `target: FrozenTarget | null` dibekukan saat tombol diklik `{id, assetNumber, assetName, originLabel, proposedStatusName}`; dialog terbuka bila `target !== null && !resolved`, dengan `row = follow_ups?.data.find(r => r.id === target.id)` dan `resolved = follow_ups !== undefined && (row === undefined || row.status !== 'terbuka')`. Aturan DITURUNKAN pada setiap render, tanpa efek (Tindak Lanjut tidak bisa dibuka ulang, jadi baris tertutup tidak akan membuka dialog lagi): konflik `already_closed` (302 + toast info) dan sukses -> baris hilang dari tampilan terbuka atau `ditutup` -> dialog tertutup; `concurrency_retry` (303 + toast galat) -> baris tetap terbuka -> dialog bertahan dengan catatan utuh; galat validasi -> baris tetap terbuka, `errors.note` tampil (`preserveErrors` saat pemuatan tertunda). Isi: judul memuat nomor aset; deskripsi menyebut asal dan status diusulkan; penegas netral "Penutupan tercatat dengan nama Anda dan tidak dapat dibuka ulang. Pemindahan atau tindakan lain tidak otomatis menutup baris."; `textarea maxLength={1000}` + penghitung; Kirim nonaktif bila `trim()===''` ATAU sedang memproses ATAU `follow_ups === undefined` (mencegah POST kedua selama daftar dimuat ulang). Kirim: `useForm({note:''}).post(FollowUpController.close({followUpItem: target.id}).url, {preserveScroll:true, preserveState:true, onStart, onFinish})`, badan persis `{note}` mentah. Penahan klik ganda: ref `submitting` + `processing`; selama memproses Esc, klik luar, tombol silang ditolak. Fokus `onCloseAutoFocus`: `document.getElementById('follow-up-close-'+id)` bila tersambung (tombol lama sudah dilepas saat kerangka, jadi yang dicari tombol baru), selain itu h1. Bila pemuatan tertunda gagal (rescue): `follow_ups` tetap undefined, dialog bertahan, Kirim nonaktif, Batal aktif.

### C4. Halaman 7.5 `resources/js/pages/status-proposals/index.tsx` + `components/status-proposals-list/`
Judul "Usulan Status Vendor"; penegas netral "Keputusan Setujui atau Tolak dilakukan di tab Usulan Status Detail PO."; `<DeferredList data="pending_proposals">`; satu cabang `useIsMobileShell` (DA-6); baris: nomor aset (tautan bila `can.view_asset`) + nama, `StatusBadge current_status` -> `StatusBadge proposed_status`, "SPK {session_label}", `formatDateTimeWib(created_at)`, PO + tautan "Lihat usulan" (`?tab=status_proposals`) bila `can.view_purchase_order`. TANPA tombol keputusan, catatan vendor/keputusan, atau foto. Kosong positif "Tidak ada usulan yang menunggu keputusan."; paginasi dan `OutOfRangeNotice` seperti G11.

### C5. `?tab=` masuk di `show.tsx`
Fungsi murni `resources/js/components/purchase-orders/initial-tab.ts`: `initialTab(url: string, tabs: string[]): string`: ambil `url.split('?')[1] ?? ''`, `new URLSearchParams(...).get('tab')`; kembalikan nilai itu bila `tabs.includes(value)`, selain itu `tabs[0] ?? 'assets'`; tanpa `new URL`, tanpa `window.location`. Di `show.tsx`: `const { url } = usePage()` lalu `useState(() => initialTab(url, tabs))` (hanya saat pasang). `setTab` tidak menyentuh URL, `router`, atau `history` (DA-6.10-15). Batas: F5 sesudah klik tab kembali ke tab dari URL.

### C6. Default arsitek DA-6.10b-n
1 satu PR tiga tahap, satu review akhir Opus; 2 `can.close` = `$user->can('close', new FollowUpItem)` dihitung sekali per permintaan, `can.view_purchase_order` = Policy `viewAny` PO; 3 Tugas Saya memakai Policy `viewAny` Tindak Lanjut (lebih ketat dari Q-E3; sama di seed); 4 `has_any`/`open_count` = `fn` (dua kueri ringan di permintaan awal); 5 `withQueryString()` di controller, kelas 6.10a tidak diubah; 6 7.5 satu cabang `useIsMobileShell`, prop `pending_proposals`, komponen `status-proposals/index`; 7 dialog Tutup di tingkat halaman, aturan tutup diturunkan dari prop `follow_ups` pada setiap render, Kirim nonaktif selama `follow_ups` undefined; 8 Pindahkan/Penghapusan/Penggantian hanya pada baris terbuka; 9 nama pengguna null tampil "—" (sama 6.9c), utang 6.10a (l) ditutup "tertangani"; 10 tanggal masuk `formatDateTimeWib`, umur dari `age_days` apa adanya; 11 catatan di desktop lewat tombol Rincian, di ponsel tampil penuh; 12 filter tanggal belum lengkap dan `status=terbuka` tidak dikirim; 13 tanpa angka di menu (MenuBuilder tidak mendukung lencana); 14 teks layar diusulkan Sonnet dan disetujui di review.

## 5. Katalog test
**Aturan umum:** Pest SQLite `--fail-on-warning`; data lewat `BuildsFollowUps` (jalur nyata pemutus dan Batal) dan seed role sungguhan (pola `FollowUpCloseHttpTest::ROLES`); keberadaan baris tenant lain WAJIB diasersi `DB::table(...)->count()` sebelum asersi "tidak tampil"; mock vitest `useTranslation` mengembalikan kunci; teks bebas fixture memakai `<img src=x onerror=alert(1)>`; dua klik dalam satu `act`; vitest daftar memakai `@/tests/inertia-deferred` (bukan tiruan yang selalu merender `children`); setiap test dibuktikan merah lewat mutasi lokal yang tidak di-commit.

### Pest server: `tests/Feature/FollowUps/FollowUpScreenTest.php`, `StatusProposalListScreenTest.php`, `MenuBuilderTest` (tambah), `TasksControllerTest` (tambah), `FollowUpCloseHttpTest` (ubah F22)
| No | Data awal | Hasil konkret | Mutasi / lulus palsu |
|---|---|---|---|
| FB1 | 7 role seed; GET `follow-ups.index` | Inventaris 200 komponen `follow-ups/index`; enam lainnya 403; pengguna buatan dengan `maintenance.followup.manage` saja juga 403 | middleware `can:maintenance.view` -> Admin 200 -> merah |
| FB2 | 3 baris A; `DB::listen` permintaan awal | props tanpa `follow_ups`; `deferredProps.default === ['follow_ups']`; tepat 2 kueri menyebut `follow_up_items` (exists, count); 0 kueri ke `vendor_status_proposals`, `master_statuses`, `purchase_orders` | `paginate` di luar closure -> merah; lulus palsu bila 0 baris: wajib 3 baris |
| FB3 | `Carbon::setTestNow('2026-11-18 03:00 UTC')`; R1 masuk 2026-11-15 WIB terbuka, R4 ditutup; parsial `status=semua` | kunci paginasi persis `[current_page,data,from,last_page,next_url,per_page,prev_url,to,total]`; `per_page` 25; `data[*]` kunci persis C3; urutan `created_at` naik; R1 `age_days` 3 dan `can.close` true; R4 `can.close` false dan `age_days` null | `can.close` dipaksa true -> merah |
| FB4 | query `status=semua&origin=ditolak&asset=%20&from=2026-13-01&po=PO1&page=1&foo=x` | `filters === {status:'semua', origin:'ditolak', po:'PO1'}`; tanpa query `filters === []`; `can` kunci persis `[close,move,view_asset,view_purchase_order]`, Inventaris semua true | `page` ikut `filters` -> merah |
| FB5 | 3 baris; `page=99&status=semua` | 302 ke URL dengan `page=1` dan `status=semua`; 30 baris `page=2` 200; 0 baris `page=5` 200 | buang syarat `$total > 0` atau pengalihan -> merah |
| FB6 | baris PO bernomor sama di tenant A dan B (asersi `DB::table`); Inventaris A | parsial hanya baris A; tenant C tanpa baris: `has_any` false, `open_count` 0 walau B punya baris | `hasAny()` lewat `DB::table` -> merah |
| FB7 | parsial dengan 1 baris lalu 25 baris | jumlah kueri SAMA (catat angka nyata) | peta controller memuat `$item->asset->location` -> merah |
| FB8 | `prev_url`/`next_url` dengan `status=semua`, 30 baris | `next_url` memuat `status=semua` dan `page=2` | buang `withQueryString()` -> merah |
| FB9 (ubah F22) | POST close tanpa Referer; varian gagal konkurensi (penutup tiruan 1213) | 303 ke `route('follow-ups.index')` pada keduanya | kembalikan `dashboard` di salah satu cabang -> merah |
| FB10 | 7 role seed, `MenuBuilder::build` | Inventaris anak persis `[recommendations, purchase_orders, status_proposals, follow_ups]` dengan href `/maintenance/recommendations`, `/purchase-orders`, `/maintenance/status-proposals`, `/maintenance/follow-ups` dan `label_key` `shell.maintenance_menu.*` (`Lang::has` keduanya); untuk tiap role: `in_array('follow_ups') === can('viewAny', FollowUpItem)` dan `in_array('status_proposals') === can('viewAny', VendorStatusProposal)`; Admin dan Sarpras persis 2 anak | kapabilitas anak `maintenance.view` -> Admin melihat -> merah; lulus palsu bila rute tak terdaftar: asersi positif Inventaris wajib |
| FB11 | seed Inventaris, seed Admin, pengguna buatan berkode `inventaris` dengan `task.view` + `maintenance.followup.manage` tanpa `maintenance.view` | Inventaris: baris `follow_up` href `/maintenance/follow-ups`; Admin: baris `follow_up` ADA dengan href null, `asset_draft` tetap bertautan; buatan: null | buang gerbang -> Admin bertautan -> merah; ganti Policy dengan kapabilitas tunggal -> buatan bertautan -> merah |
| FB12 | 7 role GET `status-proposals.index` | Inventaris 200 komponen `status-proposals/index`; lainnya 403 | Policy diganti `maintenance.view` -> merah |
| FB13 | menunggu: PO1 x2 dan PO2 x1; diputuskan 1; menunggu di tenant B 1 (asersi `DB::table`); `vendor_note` = `CATATAN-RAHASIA-VND` | parsial: id persis 3 baris A urut `created_at` naik; kunci baris persis C1; JSON respons TIDAK memuat `CATATAN-RAHASIA-VND`; `can` kunci persis; permintaan awal 0 kueri ke `vendor_status_proposals` | controller menambah `vendor_note`; kueri tanpa `pendingInTenant` -> merah |
| FB14 | 7.5 dengan 3 baris, `page=9` | 302 ke `page=1` | buang pengalihan -> merah |
| FB15 | rerun tanpa ubahan | `PolicyCapabilityGuardTest`, `PermissionMatrixSeedTest` (58 / 183), K14, K18, K20-K22 hijau; K22 dan K14 ditambah berkas controller 7.5 | berkas controller 7.5 memakai `DB::table` -> merah |

### Vitest G11: `pages/follow-ups/index.test.tsx`, `components/follow-ups/*.test.tsx`
| No | Data awal | Hasil konkret | Mutasi |
|---|---|---|---|
| FV1 | 3 baris `created_at` sengaja tidak urut | urutan DOM = urutan fixture | `.sort` |
| FV2 | asal disetujui, ditolak, po_dibatalkan, po_ditutup | 4 label berbeda; "Usulan Vendor" muncul tepat 4 kali | abaikan `auto_rejection` |
| FV3 | `age_days` 0, 7, null | teks memuat count 0 dan 7; baris ditutup tanpa umur | umur dihitung dari `created_at` |
| FV4 | 4 kombinasi `view_asset` x `move`; baris ditutup | tautan Pindahkan `href` = `AssetController.show('a1').url` hanya bila keduanya true dan baris terbuka | syarat `\|\|` |
| FV5 | baris terbuka | Penghapusan dan Penggantian: `aria-disabled="true"`, `aria-describedby` ke teks alasan terlihat, tanpa atribut `disabled`, klik tidak memanggil router | atribut `disabled` |
| FV6 | `view_purchase_order` true/false | `href === '/purchase-orders/po1?tab=status_proposals'` / tanpa tautan | buang query |
| FV7 | `view_asset` true/false | nomor aset `Link` / teks | -- |
| FV8 | semua teks bebas bermuatan HTML, rincian dibuka | 0 `img`; teks literal ada | -- |
| FV9 | `useIsMobileShell` false/true | desktop: satu `table`, tanpa `list` kartu; ponsel sebaliknya; jumlah tombol Tutup = jumlah baris terbuka | render ganda |
| FV10 | empat keadaan kosong (termasuk `filters: []`) | teks keadaan masing-masing; Reset hanya di keadaan tersaring | `has_any` diabaikan |
| FV11 | isi filter `asset='A1'`, `from` lengkap, `to` tidak lengkap, `status='terbuka'` | `router.get` 1x dengan params persis `{asset:'A1', from:'2026-11-01'}` dan opsi `{preserveState, preserveScroll, replace}`; Reset -> `{}` | kirim `status` atau tanggal mentah |
| FV12 | `open_count=9`, 2 baris | kepala memuat 9 | `rows.length` |
| FV13 | `decided_by_name`/`closed_by_name` null | "—", tidak ada teks "null" | -- |
| FV14 | baris ditutup | penutup, `formatDateTimeWib(closed_at)`, catatan penutupan; tanpa Tutup, Pindahkan, Penghapusan | -- |
| FV15 | keputusan manual lawan otomatis | "Diputuskan oleh" lawan "Pembatal PO" dan "Alasan pembatalan" | tertukar |
| FV16 | `follow_ups` undefined; lalu `rescuedProps` | kerangka; panel galat dengan Coba lagi | -- |
| FV17 | Rincian | `aria-expanded` false -> true; region muncul | -- |

### Vitest dialog Tutup
| No | Data awal | Hasil konkret | Mutasi |
|---|---|---|---|
| FD1 | buka dari baris f1 | judul memuat nomor aset; penegas "tidak dapat dibuka ulang" | -- |
| FD2 | catatan `''`, `'   '`, `'ok'` | Kirim nonaktif, nonaktif, aktif; `maxLength===1000` | tanpa `trim` |
| FD3 | Kirim `'  ok  '` | URL = `FollowUpController.close({followUpItem:'f1'}).url`; data persis `{note:'  ok  '}`; `preserveState` dan `preserveScroll` true | `.trim()`, tambah kunci |
| FD4 | dialog f1 terbuka, props diganti dengan baris baru di depan | Kirim tetap ke f1 | id dibaca dari prop |
| FD5 | sesudah kirim, render ulang dengan: (a) `follow_ups` undefined; (b) f1 terbuka; (c) f1 ditutup; (d) f1 hilang | (a) tetap terbuka dan Kirim nonaktif; (b) terbuka dengan catatan utuh; (c) dan (d) tertutup | tutup di `onSuccess` -> (b) merah; buang syarat undefined -> (a) merah |
| FD6 | `errors.note='E1'`, `errors.other='E2'` | E1 di bawah textarea dengan `aria-invalid`; E2 di kotak form | -- |
| FD7 | `processing=true`; dua submit dalam satu `act` | Esc tidak menutup; Batal `disabled`; `post` 1x | buang ref |
| FD8 | dialog terbuka, lalu `follow_ups` -> undefined (kerangka) | dialog dan catatan tetap ada | dialog dipindah ke dalam `DeferredList` -> merah |
| FD9 | tutup dengan pemicu hilang | fokus ke h1 (jsdom terbatas; fokus sungguhan di U6.10) | -- |

### Vitest `?tab=` dan halaman 7.5
| No | Data awal | Hasil konkret | Mutasi |
|---|---|---|---|
| FT1 | `initialTab('/purchase-orders/po1?tab=status_proposals', tabs memuatnya)` | `'status_proposals'` | -- |
| FT2 | `?tab=status_proposals` tetapi tabs tanpa itu; `?tab=foo`; `?tab=`; `?tab=__proto__`; `?page=2&tab=documents`; tanpa query; tabs `[]` | tab pertama; tab pertama; tab pertama; tab pertama; `documents`; tab pertama; `'assets'` | lepas daftar putih |
| FT3 | `show.tsx` dengan `usePage().url` ber-`?tab=status_proposals` | tab itu `aria-selected` dan panel dirender | -- |
| FT4 | klik tab lain | `router.get`/`visit` dan `history.replaceState` (spy) tidak terpanggil | -- |
| FT5 | render ulang dengan `url` berbeda pada pemasangan yang sama | tab tidak berubah | -- |
| FP1 | 3 baris | urutan fixture; dua `StatusBadge`; "SPK"; waktu `formatDateTimeWib`; `href` "Lihat usulan" persis | -- |
| FP2 | baris diberi kunci asing `vendor_note:'RAHASIA'` | teks RAHASIA tidak tampil; tanpa tombol Setujui/Tolak | -- |
| FP3 | kosong / XSS / `view_asset` false / satu set DOM | sesuai | -- |

Mock `show.test.tsx` lama ditambah `usePage: () => ({ url: '/purchase-orders/po1', props: {} })`; tanpa itu `usePage` undefined dan SEMUA test lama di berkas itu merah (test lama yang ditulis ulang, hanya mock; catat di bukti).

## 6. Penjaga statis
- **Vitest `follow-ups-static.test.ts`** memindai `components/follow-ups/**`, `components/status-proposals-list/**`, `pages/follow-ups/**`, `pages/status-proposals/**`. Dilarang: `dangerouslySetInnerHTML`, `new Date`, `Date.now`, `localStorage`, `sessionStorage`, `fetch(`, `useHttp`, `router.(post|put|patch|delete)`, `.sort(`, `data-tour`, `type="date"`, `diffIn`/`differenceIn`; `useForm` di luar `follow-up-close-dialog.tsx`; `disabled=` pada berkas aksi baris (pola alasan wajib `aria-disabled`). Fixture kontrol positif memuat setiap pola dan wajib merah.
- **Pest K23 (baru; menggantikan SX2 yang longgar, utang 6.9c (d)):** pindai berkas di atas dengan regex `t\('([a-z0-9_.]+)'`, lalu `Lang::has('ui.'.$key)` untuk semua. Kontrol positif: fixture berisi kunci fiktif -> merah. Penjaga kosong: minimal 25 kunci ditemukan. Kunci dinamis didaftar eksplisit (`status_proposal.auto_rejected.{po_dibatalkan,po_ditutup}`).
- **K14 dan K22** diperluas dengan controller 7.5. `PolicyCapabilityGuardTest` berjalan apa adanya.

## 7. FigCraft (digambar sesi utama)
Berkas yang ter-track `docs/design/Sistem Inventaris St. Yakobus.figcraft`, halaman "8 · Grup G" (salinan akar repo milik pemilik dan tidak disentuh). Ukur batas kanan sungguhan lewat `inspect_document` (absoluteBounds terbesar; frame 6.9c terakhir menurut G-338: bilah tab x 16000, dialog y 1400 sampai x 15400+), mulai di batas kanan + 400. Baris y 0: G11 desktop (tiga jenis asal, Rincian terbuka, Pindahkan, Penghapusan/Penggantian nonaktif beralasan, panel filter), G11 `status=ditutup`, G11 ponsel 390, 7.5 desktop, 7.5 ponsel. Baris y 1400 (label y 1365): dialog Tutup normal, dialog Tutup dengan galat catatan, kosong "belum ada", kosong "semua ditangani", kosong tersaring, kerangka dan galat + Coba lagi, menu Pemeliharaan dengan empat anak, Tugas Saya Admin tanpa tautan. Panel netral `bg-surface`, tanpa hijau. Koordinat dicatat di G-342.

## 8. Urutan kerja Sonnet dan bukti
**Aturan:** branch `feat/301-follow-up-list-screens` sudah dibuat sesi utama; JANGAN ganti branch, commit, push, atau `git add` folder utuh. Berkas milik pemilik jangan disentuh (`.tmp-transfer/`, `Claude outputs/`, `.figcraft` di akar, `database/seeders/Dummy*`, `database/seeders/data/`, `tests/Feature/Seeders/`, `public/hot`). Tanpa MySQL; JANGAN `migrate:fresh` pada `inventory_yakobus`. Bila ketemu bentrok dokumen atau perlu mengubah kelas 6.10a, Policy, model, atau kunci: BERHENTI dan lapor.

**Tahap 1 (server):** rute, `index` dengan alamat cadangan, controller 7.5, menu dan teks menu, Tugas Saya; FB1-FB15; F22 ditulis ulang. **Tahap 2 (klien):** `types.ts`; halaman G11 dan komponennya, dialog; halaman 7.5; `initial-tab.ts` dan `show.tsx` (mock `show.test.tsx`); teks `lang/id/ui.php` (`follow_up.{list,filters,row,empty,dialog}.*`, `status_proposal.list.*`, `shell.maintenance_menu.*`); FV, FD, FT, FP, penjaga statis vitest, K23. **Tahap 3:** rantai pemeriksaan di latar depan, satu run pada satu waktu: `vendor/bin/pint --dirty`, `phpstan analyse`; `php artisan test --compact --fail-on-warning` untuk `tests/Feature/FollowUps`, `VendorProposals`, `PurchaseOrders`, MenuBuilder test, `TasksControllerTest`, `Authorization`, lalu suite penuh (juga dengan `-d zend.exception_string_param_max_len=0 -d zend.exception_ignore_args=1`); `npm run check`, `types:check`, `build`, `npm run test` penuh (bukan mode pantau). Dokumen (UI_BLUEPRINT, U6.10, ROADMAP, CLAUDE.md, FigCraft) ditulis sesi utama: jangan sentuh.

**Bukti WAJIB** di `docs/handoff/2026-11-18-fase-6-10b-bukti.md`, ditulis SEPANJANG kerja: (1) tabel mutasi: No | berkas:baris | bentuk mutasi persis | test merah + pesan asersi | dipulihkan dan hijau (sha1 sebelum dan sesudah; jalankan mutasi dengan pemulihan otomatis dan batas waktu, jangan tinggalkan berkas termutasi); (2) perintah dan angka nyata (FB7 jumlah kueri); (3) test lama yang ditulis ulang + alasan (F22, mock `show.test.tsx`, K14, K22); (4) teks layar yang diusulkan; (5) temuan yang menunggu. **Lapor SATU kali** lewat `SubagentHandback` (jalur bukti + 10 baris); pastikan tidak ada proses latar belakang tertinggal (vitest pantau, `npm run dev`, `php artisan serve`).

## 9. Dokumen di PR yang sama (ditulis sesi utama)
`docs/ROADMAP.md`: §20D 6.10a `[x]` (PR #300, 7f0390e), 6.10b `[~]` lalu `[x]`; **G-342** (DA-6.10b-1..14, Q-F1, bukti, batas, koordinat FigCraft); §6: utang 6.10a (l) DITUTUP (DA-6.10b-9), 6.9b-2 (g) dan 6.9c (g) "`?tab=` masuk SELESAI 6.10b", 6.10a (e) "Pindahkan diwujudkan sebagai tautan", utang baru 6.10b dari §10; §24. `CLAUDE.md`: baris status; konvensi baru: G11 dan 7.5 hanya membaca `FollowUpRowPayload`/`PendingProposalRowPayload`; dialog Tutup di luar `DeferredList`, aturan tutup diturunkan dari prop tertunda; `initialTab` satu-satunya pembaca `?tab=`; Tugas Saya menggerbangi `follow_up` lewat Policy; menu Pemeliharaan empat anak; K23. `docs/design/UI_BLUEPRINT.md`: amandemen SCR-G11 (baris 498), IA 7.5 dan 7.6 (baris 256-257) "diwujudkan 6.10b", SCR-G06 (baris 493) `?tab=` masuk, SCR-B02 catatan Q-E3/C51, tabel keadaan baris 1234. `docs/CONTEXT_VALIDATION_CONFLICTS.md` C51: "keputusan sementara diterapkan 6.10b", tetap OPEN. `docs/handoff/2026-11-10-uji-asap-fase-6.md` **U6.10**: langkah rencana 6.10 §9 ditambah: kerangka sekejap sesudah Tutup, dialog bertahan saat "coba lagi", fokus kembali ke tombol baru atau judul, grup menu Pemeliharaan tidak otomatis terbuka di `/maintenance/follow-ups` (perilaku lama `menu-tree.tsx`, juga di `/purchase-orders`). Tidak berubah: ADR, PRD-10, seed, `database-schema.md`, `DASHBOARD_BLOCK_MAPPING.md`.

## 10. Risiko dan batas jujur
1. Kerangka sekejap sesudah Tutup (prop tertunda dibuang saat pengalihan, perilaku Inertia 3.7.0): bukan galat, daftar berkedip.
2. Pergeseran halaman: bila pengguna lain menutup baris sebelumnya selagi dialog terbuka, baris beku bisa pindah ke halaman sebelumnya; dialog lalu tertutup padahal yang terjadi "coba lagi" atau galat validasi dan catatan hilang. Jarang; menutup ulang aman (paling buruk toast `already_closed`).
3. Tugas Saya Inventaris menaut dari baris fixture (`tl-sy-1`) ke daftar sungguhan yang isinya bisa berbeda (G-209 diterima); Admin tetap melihat baris fixture tanpa tautan sampai Fase 10 (C51).
4. Menu satu kapabilitas lawan Policy dua kapabilitas: sama di seed, berbeda untuk role buatan (403).
5. Masukan filter: `asset`/`po` lebih dari 100 karakter diabaikan server tanpa pesan; klien membatasi lewat `maxLength`; tanggal tidak lengkap tidak dikirim.
6. Tidak terbukti di jsdom (masuk U6.10): pengembalian fokus Radix sesudah pemicu dilepas, `preserveState` sungguhan pada 303 lalu kerangka, tata letak 360/390 px, tabel lebar di 1024-1280 px, rantai pengalihan 303 -> 302 (halaman di luar jangkauan sesudah menutup baris terakhir halaman 2).
7. `?tab=` hanya untuk masuk; F5 sesudah klik tab kembali ke tab dari URL.
8. Penjaga statis memindai teks; K23 hanya menangkap kunci literal.
9. Performa daftar besar (`like '%..%'`) belum diukur (utang 6.10a (i)).
10. Teks layar persis tidak diatur dokumen; diusulkan Sonnet.

## 11. Tingkat risiko dan review
**Tingkat B:** kode produksi tanpa penulis data, kunci, migrasi, atau mekanisme isolasi baru. Bagian wewenang (rute `can:`, Tugas Saya, menu) hanya menyambungkan Policy 6.10a dan dibuktikan test tujuh role (FB1, FB10, FB11, FB12). Satu review akhir Opus membaca diff dan berkas bukti. CI (`lint · typecheck · test`, `migrate · seed (MySQL)`, `concurrency (MySQL)`) pemeriksa independen. Haiku tidak menulis test. FigCraft dan dokumen oleh sesi utama. Merge menunggu CI hijau dan perintah eksplisit pemilik. Uji asap digabung di 6.13 (G-319).
