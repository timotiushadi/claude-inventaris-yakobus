# Rencana final checkpoint 6.9c: layar usulan status vendor (tingkat B)

**STATUS:** rencana final, disetujui pemilik 17 November 2026 ("setuju semua saran": Q-D1 = A, Q-D2 = B, DA-6.9c-1..16 berlaku). Issue #295, branch `feat/295-vendor-proposal-screens`. Disusun `arsitek-opus` dari `main` @ 9851f90 (6.9a PR #290, 6.9b-1 PR #292, 6.9b-2 PR #294 sudah dimerge). Melengkapi `docs/handoff/2026-11-15-fase-6-9-rencana.md` §5; bila berbeda, berkas ini berlaku untuk 6.9c. Status resmi dibaca dari `docs/ROADMAP.md` §20D. **Tingkat B**: satu review akhir Opus, tanpa review tengah.

## 1. Ringkasan

1. 6.9c hanya layar (klien). Server sudah menyediakan semua data sejak PR #294. Tidak ada migrasi, rute, payload, atau kode produksi PHP baru. Seed tetap 58 / 183. Bila Sonnet merasa perlu mengubah `PortalInertia`, middleware, CSP, rute, atau payload: BERHENTI dan lapor (menaikkan tingkat ke A).
2. Portal: halaman baru `resources/js/portal/pages/portal/proposal.tsx` (SCR-H05) dan tautan "Usulkan perubahan status" di H04. Semua teks alasan usulan sudah ada (`portal.reason.*`, tabel klien, `STALE_REASONS`). Yang baru: teks layar grup `portal.proposal.*` dan `portal.work_item.propose`.
3. Petugas: panel tab "Usulan Status" (placeholder dibuang), satu dialog Setujui/Tolak, dan pemberitahuan "N usulan menunggu akan ditolak otomatis" di dialog Batalkan (SCR-G15).
4. Tambahan sisi server hanya test: penjaga statis Pest K19 (setiap komponen yang dirender `PortalInertia::render` punya berkas halaman; celah itu membuat H05 sempat tanpa halaman di 6.9b-2).
5. Satu PR, dua tahap kerja (Portal dulu, lalu petugas), satu review akhir Opus. Perkiraan 1-1,5 hari.

**Temuan dokumen usang (dibetulkan di PR ini):** `docs/ROADMAP.md` baris 6.9b-2 masih `[~]` (sudah dimerge PR #294, 9851f90); baris status `CLAUDE.md` masih "lalu 6.9b-2 ... lalu 6.9c"; utang 6.9a (g) "teks H05 di 6.9c" dan 6.9b-2 (a) "halaman H05 belum ada" selesai di 6.9c; IA 7.4 Sesi Kerja belum diberi catatan "diwujudkan sebagai tab" (opsional, ikut amandemen 7.5).

## 2. Keputusan pemilik
- **Q-D1 = A:** tautan "Usulkan perubahan status" tampil juga di H04 keadaan Selesai (tautan pindah layar, bukan aksi tulis; data kerja tetap beku). Amandemen Blueprint SCR-H04 (6.8c): "Baris selesai beku: tanpa tombol aksi" diperjelas menjadi "tanpa tombol TULIS". Test lama C3f ditulis ulang. Alasan: Q3 = A (G-332) membolehkan usulan untuk aset "selesai di sesi ini" dan H04 satu-satunya jalan ke H05.
- **Q-D2 = B:** dialog konfirmasi (`ConfirmDialog` yang sudah ada) sebelum "Kirim Usulan" di H05: "Usulkan status X? Usulan tidak dapat ditarik kembali; petugas Inventaris akan memutuskannya." Alasan: vendor tidak dapat menarik usulan dan tiap usulan yang diputuskan menerbitkan satu baris Tindak Lanjut (FR-15, Q-B1). Blueprint H05 diamandemen.

## 3. Kontrak data (dibaca dari kode, bukan dikira)

**H05 `portal/proposal`** (`app/Support/Portal/PortalProposalPayload.php`):
```ts
type Props = {
  asset_number: string; name: string; brand: string | null; model: string | null; room: string;
  statuses: { id: string; name: string }[];
  pending: { status_name: string | null; note: string | null; created_at: string } | null;
  can: { propose: boolean };
  propose_blocked_reason: 'not_started' | 'not_worked_in_session' | 'proposal_pending' | 'proposal_limit' | null;
  limits: { note_max: number };
};
```
`status_name` dapat null (dibaca `withTrashed()->find()`). POST ke URL yang sama dengan `{status_id, note}`: 201 `{result:'proposed'}`; 422 `{reason:'invalid', errors:{status_id:[required|invalid_type|invalid], note:[invalid_type|too_long]}}`; 409 `{reason}` (`not_started`, `not_worked_in_session`, `proposal_pending`, `proposal_limit`, `status_changed`, `po_changed`, `concurrency_retry`); 404 `not_in_po`; 403 `session_ended`; 406; 419; 429 (`Retry-After`); 500 `server_error`. Catatan diperiksa server dengan `mb_strlen` sesudah trim; `status_id` diubah ke huruf kecil server.

**H04** (`PortalWorkItemPayload`): `can.propose: boolean` dan `propose_blocked_reason` (kode yang sama). Tipe `Props` di `work-item.tsx` belum memuatnya.

**Detail PO** (`PurchaseOrderDetailPayload`): `tabs` memuat `'status_proposals'` hanya bagi `viewStatusProposals`; `can.view_status_proposals`; `status_proposals: Row[] | null`; `pending_proposal_count: number | null` (angka bagi `viewStatusProposals` ATAU `canCancel`, selain itu null).

**Baris tab** (`StatusProposalScreenPayload`):
```ts
type StatusBadge = { name: string; dihitung_aset_aktif: boolean; wajib_diaudit: boolean; mengunci_transaksi: boolean }; // = AssetStatus di status-badge.tsx
type StatusProposalRow = {
  id: string; asset: { id: string; asset_number: string; name: string };
  status_at_proposal: StatusBadge; current_status: StatusBadge; proposed_status: StatusBadge;
  vendor_note: string | null;
  work: { work_note: string | null; is_unrepairable: boolean; urgent_note: string | null };
  photos: { before: { id: string; url: string }[]; after: { id: string; url: string }[] };
  session_label: string; created_at: string;
  decision: 'menunggu' | 'disetujui' | 'ditolak'; auto_rejection: 'po_dibatalkan' | 'po_ditutup' | null;
  decided_by_name: string | null; decided_at: string | null; decision_note: string | null;
  approve_blocked_reason: string | null; // TEKS ui jadi dari server (bukan kode)
  can: { approve: boolean; reject: boolean };
};
```
Urutan baris dari server: menunggu dulu, lalu `created_at` menurun, lalu `id` menurun.

**Rute petugas** (Wayfinder `@/actions/App/Http/Controllers/PurchaseOrders/StatusProposalController`): `approve`/`reject` parameter `{purchaseOrder, statusProposal}`, badan `{note}`. Sukses 303 ke Detail PO + toast; catatan tidak sah 302 kembali + `errors.note`; konflik (`already_decided`, `po_not_active`, `same_status`, `status_unavailable`, `asset_locked`) 302 `back()` + toast info (bagi `useForm` tampak SUKSES); gagal konkurensi 303 `back()` + toast error (juga tampak sukses). Batas catatan petugas 1000 (`VendorProposalDecider::NOTE_MAX`) tidak ada di payload: klien memakai konstanta petunjuk 1000 (pola `po-cancel-dialog.tsx`).

## 4. Desain per layar

### C2. H05 `proposal.tsx` (Portal)
- Kepala: nomor aset (mono, `break-all`), nama, merek · model, ruangan. Tanpa status sekarang. Item Anak tidak pernah dirender.
- Ada `pending`: formulir TIDAK dirender; `Notice` netral: judul "Usulan menunggu keputusan petugas", nama status (`'—'` bila null), catatan vendor sebagai teks `whitespace-pre-wrap break-words`, waktu `formatDateTimeWib`, tautan kembali ke H04 (`portalUrls.item`).
- Tanpa `pending` dan `can.propose === false`: formulir tidak dirender; alasan lewat `useReasonText()(propose_blocked_reason)` (tabel literal yang ada; teks server tidak pernah dipakai) + tautan ke H04. Data lama slot PO lain = `proposal_pending` tanpa `pending`, tertangani.
- Formulir: `<select>` bawaan (bukan Radix; CSP portal) dengan opsi pertama `''` "Pilih status" lalu `statuses` dalam urutan server; `<textarea maxLength={limits.note_max}>` + penghitung `:count / :max` tanpa `aria-live`; `Notice` penegas (perlu persetujuan petugas Inventaris, status aset tidak berubah sampai disetujui); `ActionButton` "Kirim Usulan" `aria-disabled` + alasan terlihat selama status belum dipilih, sedang mengirim, atau hitung mundur 429.
- Kirim (Q-D2 = B): klik Kirim membuka `ConfirmDialog`; "Ya" memanggil `usePortalAction` + `portalPost(portalUrls.proposal(asset_number), {status_id, note}, signal)`. Badan berisi nilai MENTAH (catatan tidak di-trim klien).
- Sukses: state lokal `submitted = true` menyembunyikan formulir seketika; `Notice role="status"` "Usulan terkirim, menunggu persetujuan petugas Inventaris"; `router.reload()` bawaan hook; sesudah muat ulang server mengirim `pending`.
- Galat: `invalid` -> galat isian dekat `<select>`/`<textarea>` (`firstFieldError` + `useFieldErrorText`, `aria-invalid`, `aria-describedby`, `role="alert"`); bila `errors.status_id` memuat `invalid` daftar basi: `router.reload()` dan pilihan yang tak lagi ada di `statuses` dikosongkan; alasan usang (`STALE_REASONS`) = teks + muat ulang otomatis; `concurrency_retry`/jaringan = Coba lagi dengan permintaan yang sama; 403/419 = `pageReloader.reload()`; 404 `not_in_po` = `ActionFeedback` dengan tautan ke H02; 429 = hitung mundur; semua lewat `ActionFeedback`.
- `statuses` kosong dengan `can.propose` true: teks "Tidak ada status yang dapat diusulkan untuk aset ini", tanpa tombol kirim.
- Larangan: `fetch` di luar `portal-http.ts`, `router.post`/`useForm`/`useHttp`, storage, Radix/toast, gaya sisipan, `data-tour`/`useIsMobileShell`, `new Date('...')`. Aksi minimal 44 x 44 px; 360/390 px tanpa gulir mendatar.
- `portal-urls.ts`: `proposal(n) => /portal/aset/${encodeURIComponent(n)}/usulan`.

### C3. H04 tautan ke H05 (`work-item.tsx`)
Tambah `can.propose` dan `propose_blocked_reason` ke `Props`. Satu blok yang sama di keadaan `not_started`, `in_progress`, dan `finished` (Q-D1 = A): `can.propose` true -> `LinkButton variant="secondary"` ke `portalUrls.proposal(asset_number)`; false -> `ActionButton inactive` + `reasonId` ke paragraf alasan dari `useReasonText()`. Hanya navigasi, tanpa pemanggilan server.

### C4. Tab Usulan Status (`resources/js/components/purchase-orders/status-proposals/`)
Berkas: `po-status-proposals-panel.tsx`, `status-proposal-row.tsx`, `status-proposal-decision-dialog.tsx`, test. `types.ts`: `StatusProposalRow`, `PoDetailCan.view_status_proposals`, `PoDetailProps.status_proposals` dan `pending_proposal_count`.

`show.tsx`: `PLACEHOLDER_TABS = ['payments']`; panel dirender bila `tab === 'status_proposals' && status_proposals !== null`; label tab: bila `value === 'status_proposals'` dan `pending_proposal_count > 0` pakai kunci baru `purchase_order.detail.tab_with_count` (`:label (:count)`), angka SELALU dari `pending_proposal_count`; kunci `purchase_order.detail.placeholder.status_proposals` dihapus dari `lang/id/ui.php`.

Panel (satu set DOM; `<section>` dengan judul `tabIndex={-1}` sebagai cadangan fokus): (1) panel penegas netral `bg-surface` (data aset berubah hanya setelah persetujuan; disetujui maupun ditolak menerbitkan baris Daftar Tindak Lanjut; BUKAN amber); (2) bagian "Menunggu keputusan (N)" dengan N = `pending_proposal_count`, barisnya = baris `decision === 'menunggu'` dalam urutan server (menyaring, tidak mengurutkan); kosong positif "Tidak ada usulan yang menunggu keputusan"; (3) bagian "Riwayat usulan" (sisa baris, urutan server; tidak dirender bila kosong).

Baris (kartu `<li>`): nomor aset `Link` ke Detail Aset bila `can.view_asset` (selain itu teks) + nama; menunggu: `StatusBadge current_status` -> `StatusBadge proposed_status` + teks kecil "Saat diusulkan: {status_at_proposal.name}"; final: `status_at_proposal` -> `proposed_status` (status sekarang tidak ditampilkan, DA-6); catatan vendor (atau "—"), catatan pengerjaan, penanda "Tidak dapat diperbaiki" + catatan URGENT (teks + ikon netral, bukan amber), "SPK {session_label}", waktu diusulkan `formatDateTimeWib`. Foto sebelum/sesudah lewat `ZoomablePhoto` dengan prop opsional baru `loading?: 'lazy' | 'eager'` (bawaan tidak berubah), `src` = `url` server apa adanya, label "Foto sebelum {n} aset {nomor}". Semua teks bebas dirender sebagai teks React.

Aksi baris menunggu: tombol Setujui dan Tolak (`min-h-11`); `!can.approve` dan `approve_blocked_reason !== null` -> Setujui `aria-disabled` + `aria-describedby` ke teks alasan terlihat (teks `ui` dari server, tepercaya); Tolak aktif bila `can.reject`. Tanpa menu (tanpa `useDeferredMenuAction`), tanpa `useIsMobileShell`.

Baris final: manual: label `status_proposal.decision.{disetujui|ditolak}`, "Diputuskan oleh {decided_by_name}", waktu, "Catatan keputusan: ..."; otomatis (`auto_rejection !== null`): label `status_proposal.auto_rejected.{kode}` (sudah ada), "Pembatal PO: {decided_by_name}" (BUKAN "diputuskan oleh", Q-B4), "Alasan pembatalan: {decision_note}". Tanpa tombol.

Dialog Setujui/Tolak (satu komponen, `kind: 'approve' | 'reject'`, hidup di tingkat panel sebagai saudara daftar; pola 6.7c): saat dibuka beku di `useState` `{orderId, proposalId, kind, asset_number, asset_name, current_status.name, proposed_status.name}`. Penegas: Setujui = status aset menjadi {proposed}, catatan ini ikut tercatat di Riwayat Status aset (terlihat semua pemegang `asset.view`, DA-16), dan baris Tindak Lanjut terbit; Tolak = status aset tidak berubah + baris Tindak Lanjut terbit. Catatan wajib `textarea maxLength={1000}` + penghitung, tombol kirim nonaktif bila `trim() === ''`, `InputError` untuk `errors.note`, `FormErrorBox` untuk kunci lain. `useForm({note:''}).post(StatusProposalController.approve|reject({purchaseOrder, statusProposal}).url, {preserveScroll:true, preserveState:true, ...})`, badan persis `{note}` mentah. Penahan klik ganda: ref `submitting` + `processing`; selama memproses Esc, klik luar, dan tombol silang ditolak (pola `po-cancel-dialog.tsx`). **Tutup HANYA bila** di `page.props.status_proposals` baris dengan id beku hilang, atau `decision !== 'menunggu'`, atau `status_proposals === null` (pola G-290 T2); konflik (302 + toast) dan konkurensi (303 + toast) membiarkan dialog terbuka dengan catatan utuh. `already_decided` dari tab lain ikut MENUTUP dialog (baris sudah final; toast info menjelaskan); `po_not_active`/`status_unavailable`/`same_status`/`asset_locked` membiarkan dialog terbuka (petugas dapat Batal lalu Tolak). Fokus: `onCloseAutoFocus` -> pemicu bila masih ada di DOM, selain itu judul panel (jsdom tidak membuktikannya: U6.9).

Tab bertahan sesudah aksi (DA-2): `preserveState: true`; sukses 303 ke URL yang sama dan konflik `back()` kembali ke komponen yang sama sehingga `useState(tab)` di `show.tsx` bertahan. `?tab=` TIDAK dipakai (butuh ubahan server). Batas: F5 kembali ke tab pertama, dicatat utang untuk 6.10.

### C5. Dialog Batalkan (SCR-G15)
`PoHeaderActions` menerima `pendingProposalCount: number | null` dan meneruskannya ke `PoCancelDialog` di KEDUA cabang `useIsMobileShell()`. `order.pending_proposal_count` dibekukan bersama ringkasan (`seen`). Bila `seen.pending_proposal_count > 0`: `<p role="note">` netral `bg-surface` dengan kunci baru `purchase_order.cancel.proposals_note`: ":count usulan status vendor yang menunggu akan ditolak otomatis. Setiap penolakan menerbitkan baris Daftar Tindak Lanjut." `null` dan 0: tidak dirender. Klien tidak menghitung apa pun.

### C6. Yang TIDAK boleh dihitung klien
Jumlah usulan menunggu (hanya `pending_proposal_count`); boleh-tidaknya Setujui/Tolak/Usulkan (hanya `can.*` dan `*_blocked_reason`); urutan baris; daftar status yang dapat diusulkan; batas waktu sesi atau tanggal apa pun; URL foto (hanya `url` payload); teks alasan Portal (hanya tabel literal klien).

### C7. Default arsitek DA-6.9c-n
1 satu PR dua tahap, satu review akhir; 2 tab bertahan lewat `preserveState`, tanpa `?tab=`; 3 satu set DOM kartu, tanpa `useIsMobileShell`, tanpa menu; 4 satu dialog dua jenis, id beku, tutup hanya bila baris final/hilang; 5 foto lewat `ZoomablePhoto` + prop `loading` opsional; 6 tampilan status: menunggu = sekarang -> diusulkan + "saat diusulkan", final = saat diusulkan -> diusulkan; 7 angka hanya dari server, pengelompokan menurut `decision` tanpa mengurutkan ulang; 8 label otomatis = teks `auto_rejected.*` + "Pembatal PO" + "Alasan pembatalan"; 9 pemberitahuan Batalkan hanya bila angka > 0, dibekukan saat dibuka; 10 H05: formulir tidak dirender bila `pending` atau terhalang, `<select>` bawaan, `maxLength` dari `limits.note_max`, catatan mentah, `status_id: invalid` memuat ulang daftar dan mengosongkan pilihan yang hilang; 11 H05 sukses = panel lokal + muat ulang bawaan; 12 H04: tautan bila boleh, tombol nonaktif beralasan bila tidak (tiga keadaan); 13 penjaga Pest K19; 14 teks layar diusulkan Sonnet dan disetujui di review; 15 tanpa `Inertia::defer` untuk tab (butuh ubahan server; utang 6.9b-2 (f) tetap); 16 dialog Setujui menyebut catatan masuk Riwayat Status.

## 5. Katalog test

**Aturan umum:** mock `usePage`/`useTranslation` memakai string unik yang BEDA dari kuncinya (portal); pola mock `useForm` di `po-cancel-dialog.test.tsx` untuk dialog petugas; setiap badan galat server dalam test memuat `message:'TEKS SERVER'` dan test memeriksa teks itu TIDAK tampil; dua klik di DALAM satu `act`; setiap test dibuktikan merah lewat mutasi lokal yang tidak di-commit dan dicatat di berkas bukti.

### D1. Portal H05 (`resources/js/portal/proposal.test.tsx`)
| No | Data awal | Hasil konkret | Lulus palsu / mutasi |
|---|---|---|---|
| PH1 | `statuses=[{id:'s1',name:'Rusak Berat'},{id:'s2',name:'<b>X</b>'}]`, `limits.note_max=37`, `pending=null`, `can.propose=true` | satu `combobox` dengan 3 opsi (`''`, s1, s2) urut payload; `<b>X</b>` literal (tanpa elemen `b`); `textarea.maxLength===37`; teks penegas; tanpa `dialog` terbuka | angka 37 bukan 2000. Mutasi: `maxLength={2000}`; urutkan opsi |
| PH2 | `asset_number='SY/1#1'`, pilih s2, ketik `"  catatan  "`, cookie `portal_xsrf` | (sesudah konfirmasi) `fetch` 1x ke `/portal/aset/SY%2F1%231/usulan`, POST, `Accept: application/json`, `X-Portal-Xsrf`, badan PERSIS `{"status_id":"s2","note":"  catatan  "}` | `fetch` di-stub global, bukan `portalPost` di-mock. Mutasi: `.trim()`; buang `encodeURIComponent` |
| PH3 | belum memilih status; klik Kirim | `aria-disabled="true"` + `aria-describedby` ke teks alasan; `fetch` 0x; tanpa dialog | mutasi: hapus syarat pilihan |
| PH4 | 201 `{result:'proposed'}` | formulir HILANG seketika; `role="status"` teks terkirim; `router.reload` 1x | mutasi: tanpa state `submitted` |
| PH5 | `pending={status_name:'Rusak Berat', note:'<img src=x onerror=alert(1)>', created_at:'2026-11-17T02:00:00+00:00'}` | tanpa `combobox`/`textarea`/tombol Kirim; 0 `img`; teks catatan apa adanya; waktu = `formatDateTimeWib`; `status_name=null` -> "—" | mutasi: render formulir walau `pending` |
| PH6 | `can.propose=false`, `pending=null`, tiap kode dari 4 alasan + `'kode_fiktif'` | teks dari kantong `reason.*` (unik); kode fiktif -> `client_error.unknown`; formulir tidak dirender; tautan ke H04 | mutasi: tampilkan kode mentah |
| PH7a | 422 `{reason:'invalid',errors:{status_id:['invalid'],note:['too_long']},message:'TEKS SERVER'}` | galat di dekat select dan textarea (`aria-invalid`, `aria-describedby`); `TEKS SERVER` tidak ada; `router.reload` 1x | mutasi: buang reload pada `status_id:invalid` |
| PH7b | 409 `proposal_pending`; 409 `concurrency_retry`; 403; 429 `Retry-After: 5`; `fetch` melempar | teks + reload; Coba lagi mengirim badan IDENTIK tanpa reload; `pageReloader.reload` 1x; hitung mundur "5"; teks jaringan + Coba lagi | angka 5 bukan bawaan |
| PH8 | klik Kirim dua kali dalam satu `act` | `fetch` 1x | mutasi: buang penahan ref |
| PH9 | `statuses=[]`, `can.propose=true` | teks "tidak ada status"; tanpa tombol Kirim | |
| PH10 | pilih s2 lalu render ulang dengan `statuses` tanpa s2 | nilai select `''`; Kirim `aria-disabled` | mutasi: buang efek pengosong |
| PH11 (Q-D2 = B) | `showModal` di-stub | Kirim -> dialog (`showModal` terpanggil); Batal -> `fetch` 0x; Ya -> `fetch` 1x | stub diperiksa terpanggil |
| PH12 | nama aset/merek/ruangan bermuatan HTML | tampil sebagai teks; 0 `img` | |

### D2. H04 dan URL (`work-item.test.tsx`, `portal-urls`)
| No | Data awal | Hasil konkret | Mutasi |
|---|---|---|---|
| PW1 | `in_progress`, `can.propose=true`, `asset_number='X#1'` | `link` bernama kunci `work_item.propose`, `href='/portal/aset/X%231/usulan'`, `min-h-11` | buang encode |
| PW2 | `not_started`, `propose_blocked_reason='not_started'` | tombol `aria-disabled` + alasan `reason.not_started`; tanpa link usulan | render link walau terhalang |
| PW3 | `finished` + `can.propose=true` (Q-D1 = A) -> link; `finished` + `not_worked_in_session` -> tombol nonaktif beralasan | sesuai | C3f lama ditulis ulang menjadi "tanpa tombol TULIS (Mulai, Selesai, Tambah foto)"; dicatat |
| PW4 | `portalUrls.proposal('A/B#1')` | `'/portal/aset/A%2FB%231/usulan'` | |

### D3. Panel petugas (`status-proposals/po-status-proposals-panel.test.tsx`)
| No | Data awal | Hasil konkret | Lulus palsu / mutasi |
|---|---|---|---|
| SP1 | 3 baris menunggu dengan `created_at` SENGAJA tidak urut + 1 final | urutan DOM = urutan fixture | mutasi: `.sort` di klien |
| SP2 | baris menunggu; `can.view_asset` true/false | nomor aset `Link` ke `AssetController.show(id)` / teks; dua `StatusBadge` + "saat diusulkan" (nama ketiga BEDA dari keduanya); SPK; waktu; Setujui/Tolak `min-h-11` | tiga nama status berbeda agar tertukar terdeteksi |
| SP3 | `can.approve=false`, `approve_blocked_reason='ALASAN SERVER X'`, `can.reject=true` | Setujui `aria-disabled` + `aria-describedby` -> teks; klik tidak membuka dialog; Tolak membuka | mutasi: pakai `disabled`/abaikan alasan |
| SP4 | final manual `disetujui`; final otomatis `ditolak` + `po_dibatalkan`, `decided_by_name='Budi'`, `decision_note='Alasan batal'` | manual: `decision.disetujui`, "diputuskan oleh"; otomatis: `auto_rejected.po_dibatalkan`, label pembatal (BUKAN "diputuskan oleh"), alasan pembatalan; tanpa tombol | mutasi: abaikan `auto_rejection` |
| SP5 | baris TANPA foto; semua teks bebas = `<img src=x onerror=alert(1)>` | 0 `img`; teks literal ada | baris berfoto memalsukan hitungan `img`: baris uji WAJIB tanpa foto |
| SP6 | baris dengan 2 foto sebelum, 1 sesudah, url `/purchase-orders/po1/vendor-photos/f1` dst. | tepat 3 `img`, masing-masing `loading="lazy"` dan `src` PERSIS url payload | mutasi: buang prop `loading`; rakit URL |
| SP7 | hanya baris final; lalu `[]` | teks kosong positif + penegas Tindak Lanjut; `[]` -> tanpa judul riwayat | |
| SP8 | 2 baris menunggu, `pending_proposal_count=5` | judul bagian memuat 5 (bukan 2) | mutasi: `rows.filter(...).length` |
| SP9 | 2 baris menunggu | `getAllByRole('button',{name:approve}).length===2` (satu set DOM) | mutasi: render ganda |

### D4. Dialog (`status-proposal-decision-dialog.test.tsx`)
| No | Data awal | Hasil konkret | Mutasi |
|---|---|---|---|
| SD1 | buka Setujui / Tolak | judul memuat nomor aset; penegas Setujui menyebut status tujuan, Riwayat Status, Tindak Lanjut; Tolak menyebut status tidak berubah + Tindak Lanjut | |
| SD2 | catatan `''`, `'   '`, `'ok'` | Kirim nonaktif, nonaktif, aktif; `maxLength===1000`; penghitung | tanpa `trim` |
| SD3 | Kirim | URL = `StatusProposalController.approve({purchaseOrder:'po1',statusProposal:'p1'}).url` (Tolak -> `reject`); payload PERSIS `{note:'ok'}`; `preserveState:true`, `preserveScroll:true` | tukar URL; tambah kunci |
| SD4 | dialog p1 terbuka; panel dirender ulang dengan baris baru di depan | Kirim tetap ke URL p1 | mutasi: id dari prop terkini |
| SD5 | `onSuccess` dengan props: p1 `menunggu`; p1 `disetujui`; p1 hilang; `status_proposals:null` | tetap terbuka (catatan utuh); tutup; tutup; tutup | mutasi: tutup setiap `onSuccess` |
| SD6 | `errors.note='E1'`, `errors.other='E2'` | E1 di bawah textarea + `aria-invalid`; E2 di kotak form | |
| SD7 | `processing=true`; dua submit dalam satu `act` | Esc tidak menutup; Kembali `disabled`; `calls.length===1` | buang ref `submitting` |
| SD8 | dialog terbuka; `approve_blocked_reason` baris berubah | dialog tetap terpasang, isi beku | |

### D5. Detail PO dan dialog Batalkan
| No | Berkas | Hasil konkret | Catatan |
|---|---|---|---|
| SH1 | `pages/purchase-orders/show.test.tsx` | tab `status_proposals` merender panel, bukan placeholder; test lama "tab lain menampilkan placeholder" ditulis ulang untuk `payments` saja | mutasi: kembalikan ke `PLACEHOLDER_TABS` |
| SH2 | idem | `pending_proposal_count=4` -> label tab memuat 4; `0` dan `null` -> label polos | |
| SH3 | idem | pindah ke tab Usulan Status, render ulang dengan props baru -> tab tetap | batas: rerender React menjaga state; hanya membuktikan tidak ada efek yang mereset tab. Perilaku Inertia sungguhan = U6.9 |
| SC1 | `po-cancel-dialog.test.tsx` | `pending_proposal_count` 3 -> `role="note"` memuat 3; 0 dan `null` -> tidak ada (teks "null" tidak muncul); dibuka dengan 3 lalu props 5 -> tetap 3 | mutasi: tampil bila `!== null` |
| SC2 | `po-header-actions.test.tsx` | prop diteruskan di cabang desktop DAN ponsel (`useIsMobileShell` di-mock dua nilai) | mutasi: lupa satu cabang |

### D6. Server (Pest tipis, tanpa kode produksi)
**K19** `tests/Feature/Portal/PortalPageComponentGuardTest.php`: setiap literal komponen pada `PortalInertia::render(..., 'portal/x'` dan konstanta `COMPONENT` di `app/` punya `resources/js/portal/pages/portal/x.tsx`; fixture kontrol positif `'portal/tidak-ada'` merah; tidak lulus kosong (minimal 8 nama ditemukan, termasuk `portal/proposal`); mutasi merah: hapus `proposal.tsx` lokal. Rerun hijau tanpa ubahan: `PortalStaticGuardTest` (H8, H9), `PortalJsonContractTest` (B17), `PurchaseOrderScreenTest`, `StatusProposalScreenPayloadTest`, `WorkSessionScreenTest`.

## 6. Penjaga statis vitest
1. **SX1:** test statis baru di `status-proposals/` (pola `po-work-sessions-panel.test.tsx`): berkas komponen bebas dari `dangerouslySetInnerHTML`, `new Date`, `localStorage`, `sessionStorage`, `fetch(`, `useHttp`, `router.(post|put|patch|delete)` (`useForm` diizinkan untuk dialog), `useIsMobileShell`, `vendor-photos` (URL foto dirakit klien), `.sort(`, `data-tour`; fixture kontrol positif memuat setiap pola.
2. **SX2:** semua `t('status_proposal....')` dan `t('purchase_order....')` literal di berkas baru ada di `lang/id/ui.php`; kunci dinamis didaftar eksplisit (`decision.{disetujui,ditolak}`, `auto_rejected.{po_dibatalkan,po_ditutup}`).
3. **SX3:** `portal-static.test.ts` tanpa ubahan dan otomatis memindai `proposal.tsx`; daftar izin impor TIDAK boleh dilonggarkan tanpa alasan tertulis.
4. **K19 PHP** (D6).

## 7. FigCraft (digambar sesi utama)
Berkas yang ter-track: `docs/design/Sistem Inventaris St. Yakobus.figcraft`. JANGAN menyentuh salinan di akar repo (milik pemilik, untracked). **Halaman "9 · Grup H" (390 px):** di kanan frame 6.8c terakhir (periksa batas kanan dengan `inspect_document`): H05 normal (pilihan kosong, Kirim nonaktif beralasan), terisi, galat isian, terhalang (dua frame dengan alasan bergantian, atau empat), usulan menunggu (catatan multibaris), sukses, dialog konfirmasi (Q-D2 = B), jaringan/konkurensi + Coba lagi, 429, tidak ada status; H04 dengan tautan Usulkan aktif (berjalan dan selesai) dan nonaktif beralasan (belum dimulai). **Halaman "8 · Grup G":** lanjut di kanan x 13760, mulai sekitar x 14000: tab Usulan Status desktop (menunggu dapat disetujui; menunggu dengan Setujui nonaktif beralasan; riwayat disetujui; ditolak manual; ditolak otomatis), kosong positif, versi ponsel 390, dialog Setujui, dialog Tolak dengan galat catatan, label tab dengan angka, dialog Batalkan dengan pemberitahuan. Koordinat akhir dicatat di G-338.

## 8. Urutan kerja Sonnet dan bukti
**Aturan:** branch `feat/295-vendor-proposal-screens` sudah dibuat sesi utama; JANGAN ganti branch, commit, push, atau `git add` folder utuh. Berkas milik pemilik tidak boleh disentuh: `.tmp-transfer/`, `Claude outputs/`, `.figcraft` di akar, `database/seeders/Dummy*Seeder.php`, `database/seeders/data/`, `tests/Feature/Seeders/`, `public/hot` (jangan dipindah). Tingkat B: tanpa MySQL; JANGAN `migrate:fresh` pada `inventory_yakobus`. Bila ketemu bentrok dokumen atau keputusan desain baru: BERHENTI dan lapor.

**Tahap 1 (Portal):** `portal-urls.proposal`; teks `portal.proposal.*` + `portal.work_item.propose`; `proposal.tsx` + PH1-PH12; H04 + PW1-PW4 (tulis ulang C3f); K19.
**Tahap 2 (petugas):** `types.ts`; prop `loading` di `ZoomablePhoto` (test lama `photo-zoom-dialog` tetap hijau); panel, baris, dialog + SP1-SP9 dan SD1-SD8; `show.tsx` + SH1-SH3; dialog Batalkan + header actions + SC1-SC2; SX1-SX2; teks `ui.php`; hapus placeholder.
**Tahap 3 (dokumen, §9) lalu rantai pemeriksaan:** `npm run check`, `npm run types:check`, `npm run build`, `npm run test` penuh (vitest, LATAR DEPAN, bukan mode pantau); `vendor/bin/pint --dirty`, `vendor/bin/phpstan analyse`; `php artisan test --compact --fail-on-warning` untuk `tests/Feature/Portal`, `PurchaseOrders`, `VendorProposals`, lalu suite penuh (juga dengan `-d zend.exception_string_param_max_len=0 -d zend.exception_ignore_args=1`); `migrate:fresh --seed` di database uji. Jangan menjalankan dua run test sekaligus.

**Bukti (WAJIB di repo):** `docs/handoff/2026-11-17-fase-6-9c-bukti.md` ditulis SEPANJANG kerja: (1) tabel mutasi: No test | berkas:baris | bentuk mutasi persis | test merah + pesan asersi | dipulihkan dan hijau (sha1 sebelum dan sesudah); (2) perintah dan angka nyata; (3) test lama yang ditulis ulang + alasan (C3f; `show.test.tsx` placeholder; mungkin `po-header-actions.test.tsx`); (4) teks layar yang diusulkan untuk persetujuan di review; (5) temuan atau keputusan yang menunggu pemilik. **Lapor SATU kali** di akhir: jalur berkas bukti + ringkasan 10 baris lewat `SubagentHandback`. Sebelum melapor pastikan TIDAK ada proses latar belakang tertinggal (vitest pantau, `npm run dev`, `php artisan serve`, MySQL).

## 9. Dokumen di PR yang sama
- `docs/ROADMAP.md`: §20D 6.9b-2 `[x]` (PR #294, 9851f90, CI hijau); 6.9c `[~]` lalu `[x]`; **G-338** = Q-D1/Q-D2 + DA-6.9c-1..16 + koordinat FigCraft; **G-339** = bukti, mutasi, batas; §6: tutup 6.9a (g) dan 6.9b-2 (a), tandai 6.9b-2 (g) `?tab=` DIPUTUSKAN DA-2 dengan sisa F5, utang baru 6.9c (§10); §24.
- `CLAUDE.md`: baris status (6.9b-2 dimerge PR #294 9851f90; 6.9c); konvensi baru: klien H05 (formulir tidak dirender bila `pending`/terhalang, catatan mentah, `status_id: invalid` memuat ulang, konfirmasi sebelum kirim), panel/dialog `status-proposals/` (angka hanya `pending_proposal_count`, urutan server, dialog menutup hanya bila baris final/hilang, id beku, `preserveState` menjaga tab, foto `ZoomablePhoto loading="lazy"` dari `url` server), pemberitahuan Batalkan, K19.
- `docs/design/UI_BLUEPRINT.md`: amandemen SCR-G06 (tab diwujudkan, label dengan angka), SCR-G10 (tab di Detail PO, keadaan, label otomatis), SCR-H04 (tautan Usulkan; "tanpa tombol aksi" -> "tanpa tombol tulis", Q-D1 = A), SCR-H05 (menunggu, terhalang, sukses, konfirmasi Q-D2 = B), SCR-G15 (N usulan menunggu), tabel keadaan, IA 7.5 (Q5 = A: diwujudkan sebagai tab; menu dan daftar lintas PO ditunda ke 6.10). Opsional: catatan IA 7.4 SCR-G09 sebagai tab (6.7c).
- `docs/handoff/2026-11-10-uji-asap-fase-6.md` bagian **U6.9**: (1) ponsel: H04 aset berjalan -> Usulkan -> Rusak Berat + catatan -> konfirmasi -> sukses; buka H05 lagi: tampilan menunggu tanpa formulir; (2) aset belum dimulai: tombol nonaktif beralasan; aset selesai di sesi ini: tautan ada; (3) H05 di 360/390 px tanpa gulir mendatar, konsol tanpa pelanggaran CSP, `<select>` bawaan berfungsi di iOS/Android; (4) petugas: tab dengan angka, status sekarang -> diusulkan, foto dimuat malas (Network) dan bisa diperbesar, catatan `<b>x</b>` literal; (5) Setujui dengan catatan: toast, TAB TETAP Usulan Status, fokus ke judul panel (bukan body), Detail Aset menampilkan status baru dan Riwayat Status "Usulan vendor disetujui" dengan catatan petugas, Ubah Status manual tetap terkunci; (6) Tolak: status tetap, satu Tindak Lanjut; (7) dua tab Setujui bersamaan: tab kedua toast info dan dialog tertutup; `po_not_active` (data lama/probe): dialog tetap terbuka lalu Tolak bisa; (8) Batalkan PO dengan 2 usulan menunggu: dialog menyebut 2, sesudah Batal tab menampilkan "Ditolak otomatis: PO dibatalkan" + "Pembatal PO", aset di PO baru dapat diusulkan lagi; (9) Admin dan Sarpras: tab tidak ada, Admin melihat angka di dialog Batalkan; (10) F5 sesudah Setujui kembali ke tab pertama (batas DA-2); (11) Batal/Esc pada dialog Setujui mengembalikan fokus ke tombol pemicu.
- `lang/id/ui.php`: grup `status_proposal.{panel,row,decision,actions,dialog}.*`, `purchase_order.detail.tab_with_count`, `purchase_order.cancel.proposals_note`; hapus `purchase_order.detail.placeholder.status_proposals`. `lang/id/portal.php`: `proposal.*`, `work_item.propose`.
- Berkas ini dan `docs/handoff/2026-11-17-fase-6-9c-bukti.md`. **Tidak berubah:** PRD-07 dan ADR-0013 (catatan 6.9b-2 sudah ada), `database-schema.md`, seed (58 / 183).

## 10. Risiko dan batas jujur
1. Tidak dapat diuji di jsdom, masuk U6.9: pengembalian fokus Radix sesudah pemicu hilang; `preserveState` Inertia sungguhan pada 303 dan `back()`; CSP portal; pemuatan malas gambar; gambar 404 (berkas hilang: Sonnet memeriksa perilaku `ZoomablePhoto` saat galat muat, bila tak ada penanganan dicatat); tata letak 360 px. Mock `useForm` hanya membuktikan logika dialog.
2. Tab hilang saat F5 (tanpa `?tab=`); dicatat untuk 6.10.
3. Ukuran payload tab tidak ditunda (`Inertia::defer` = ubahan server): PO terbesar (100 baris x 5 usulan x hingga 20 foto) memuat semuanya bagi Inventaris; foto `private, no-store` diminta ulang tiap tab dibuka ulang. Bila U6.9 lambat: utang 6.9b-2 (f) diangkat menjadi checkpoint kecil.
4. Angka di dialog Batalkan dibekukan saat dibuka: vendor dapat mengusulkan lagi selagi dialog terbuka, jadi yang ditolak saat Batal bisa lebih banyak dari angka yang tampil; penolak server selalu memakai keadaan saat transaksi.
5. `maxLength` peramban menghitung unit UTF-16, server `mb_strlen`; emoji membuat batas klien lebih ketat (tidak berbahaya).
6. Vendor dapat menebak status sekarang dari daftar H05 (Q-C2, diterima).
7. Catatan keputusan petugas masuk Riwayat Status yang terlihat semua pemegang `asset.view` (perilaku 6.9a; dialog menyebutnya). Isi log `ConcurrencyFailure` yang memuat binding tetap utang 6.9b-2 (d).
8. Penjaga statis memindai teks (rantai dinamis tidak terjaring); K19 hanya menangkap nama komponen literal atau konstanta.
9. Dokumen tidak menjawab teks persis layar (diusulkan Sonnet, disetujui di review).

## 11. Tingkat risiko dan review
Tingkat B: kode produksi klien saja, satu test Pest statis (K19), tanpa penulis data, kunci, migrasi, isolasi tenant, atau auth. Satu review akhir Opus sesudah tahap 3 (membaca diff dan berkas bukti). CI (`lint · typecheck · test`, `migrate · seed (MySQL)`, `concurrency (MySQL)`) pemeriksa independen. Haiku tidak menulis test. FigCraft oleh sesi utama. Merge menunggu CI hijau dan perintah eksplisit pemilik. Uji asap ponsel digabung di 6.13 (G-319).
