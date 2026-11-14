# Rencana checkpoint 6.8c: layar Portal Vendor (disetujui pemilik 12 November 2026)

**STATUS:** rencana final, disetujui pemilik. Status resmi dibaca dari `docs/ROADMAP.md` §20D. Draf disusun `arsitek-opus` dari `main` 894e809 (6.8a PR #280 dan 6.8b PR #284 sudah dimerge). Melengkapi `docs/handoff/2026-11-11-fase-6-8-rencana.md` (§5, §6.4, §11, §12) dan kontrak server `docs/handoff/2026-11-12-fase-6-8b-rencana.md`; bila beda, berkas INI yang berlaku untuk 6.8c. TINGKAT B: satu review akhir Opus. Issue #285, branch `feat/285-portal-vendor-screens`.

## 0. Keputusan pemilik (12 November 2026: "setuju semua saran")

| No | Keputusan |
|---|---|
| Tanpa pustaka QR baru | Kamera pindai memakai `@/lib/qr-detector` (BarcodeDetector) bila ada; selain itu vendor mengetik nomor aset (iPhone/Safari umumnya tanpa BarcodeDetector). Dependensi baru dilarang. |
| Q1 = B | Ekstrak `components/scan/qr-camera-view.tsx` (tanpa teks; label lewat prop). `QrCamera` aplikasi dan pembungkus portal menjadi pembungkus tipis. `qr-camera.test.tsx` lama WAJIB tetap hijau tanpa diubah. |
| Q2 = A | Dialog konfirmasi (Kirim, Selesai) = `<dialog>` bawaan peramban + `showModal()` (aman CSP; jsdom tidak punya `showModal`, di-stub di test). Tanpa Radix portal. |
| Q3 = B | Memindai aset yang sudah berjalan/selesai: tetap di H03 dengan pemberitahuan + tombol Buka (bukan langsung ke H04). |
| Q4 = B | Selesai memakai dialog konfirmasi "tidak dapat diubah sesudah Selesai". |
| Q5 = A | H06: daftar aset berjalan + jumlah yang belum dimulai + tautan ke H02; payload server TIDAK diubah. Blueprint `:515` diberi amandemen. |

Default arsitek [DA-6.8c-1..11] berlaku (§3). Keputusan induk tetap: foto selalu di-encode ulang ke JPEG di klien (`alwaysReencode`), `accept="image/jpeg,image/png,image/webp"` tanpa `capture`, maks 10+10 foto, minimal 1+1 untuk Selesai, tanpa hapus/ganti, batas server 4096 KB (hosting upload 4M, post 8M; klien mengecilkan ke ±1600 px), HEIC ditolak server, H05 milik 6.9, tanpa tur/Bantuan/tenant/menu, hasil crosscheck hanya di state lokal.

## 1. Temuan MAJOR yang menentukan klien

- **M-1 CSP portal** (`PortalResponseHeaders.php:79-100`): `style-src` hanya `'self'` + nonce; `img-src` jatuh ke `default-src 'self'`. Akibat: pratinjau `blob:`/`data:` diblokir (tanpa pratinjau sebelum unggah, tanpa `createObjectURL`); `react-remove-scroll` dan toast menyisipkan `<style>` tanpa nonce (kemungkinan diblokir; dibuktikan di U6.8); `style={{}}` React aman. Maka: TANPA komponen shadcn berbasis portal Radix dan TANPA toast; `ui/dialog.tsx` memakai teks `ui` (`component.close`). [DA-6.8c-1]
- **M-2 batas laju pindai** (`routes/portal.php:61-63`): kamera membaca ±5x/detik; POST pindai ikut `portal-page` 120/menit. Aturan: satu permintaan pindai berjalan pada satu waktu, pembacaan berhenti selama menunggu jawaban, kode yang sama tidak dikirim ulang dalam 3 detik. [DA-6.8c-2]
- **M-3 orientasi dan memori foto** (`compress-image.ts:147`): `createImageBitmap(file)` tanpa opsi; sesudah encode ulang di klien EXIF hilang, jadi perbaikan orientasi server (6.8a) tidak berlaku lagi. Wajib `{imageOrientation:'from-image'}`. Foto 48 MP iPhone berisiko memori tab (U6.8).
- **M-4 H8 hanya memeriksa kunci literal** (`PortalStaticGuardTest.php:352`, regex `\bt\(\s*'...'`): kunci dinamis lolos. Solusi: tabel `switch` berisi `t('reason.x')`/`t('field_error.x')` literal untuk setiap alasan; fungsi penerjemah wajib bernama `t`. [DA-6.8c-3]
- **M-5 daftar izin V5 hanya impor langsung** (`portal-static.test.ts:97-116`): perlu pemeriksaan transitif untuk alias `@/`.
- **M-6 `QrCamera` aplikasi memakai teks `ui.asset_scan.*`** (`components/scan/qr-camera.tsx:320,350,362`): selesai oleh Q1 = B.

Minor: NIT-5 6.8b (`lang/id/portal.php` `reason.photos_incomplete` "minimal satu foto" -> `:count`; `photo_limit` -> `:max`); jawaban unggah tanpa `url` (`PortalWorkItemController.php:138`) -> muat ulang sesudah tulis [DA-6.8c-4]; `note_max` tidak di `limits` -> tanpa `maxLength` klien, server menjawab `too_long` [DA-6.8c-5]; 403 HTML dari `rejectsInsecure` -> setiap 403/419 = muat ulang [DA-6.8c-6]; `can_enter=false` -> tombol tidak dirender tanpa teks alasan [DA-6.8c-7]; `PortalLayout` 360 px (`p-4` + `px-6` menyisakan ±280 px): di bawah `sm` buang pinggiran/bayangan kartu [DA-6.8c-8] (H01/H07 berubah tampil, frame ikut); `strictMode: true` (`portal/app.tsx:22`) menjalankan efek kamera dua kali di dev (tulis dipicu klik, aman). Dokumen usang: `ROADMAP.md:2125,2642` masih `[~]`, `CLAUDE.md:45` masih "menunggu review akhir" (6.8b sudah dimerge 894e809): dibetulkan di PR ini. Blueprint H03 "keranjang" (`:512,1246`), PRD-07 FR-14 `:89-90`, H04 "field data pemeliharaan" (`:513`), label H02 `:511`: amandemen mengacu DA-6.8-1/Q-6.8-6/Q-6.8-7.

## 2. Default arsitek [DA-6.8c-n]

1 tanpa Radix portal dan toast; 2 penahan pindai 3 detik; 3 tabel alasan literal + penerjemah bernama `t`; 4 muat ulang (`router.reload`) sesudah setiap tulisan; 5 tanpa `maxLength` klien; 6 setiap 403 dan 419 = muat ulang; 7 `can_enter=false` = tombol tidak dirender; 8 layout ponsel tanpa pinggiran kartu; 9 satu foto per pilihan (tanpa `multiple`); 10 label H02 mengikuti Blueprint "Mulai Pengerjaan" (bisa diubah saat review FigCraft); 11 `urgent_note` null bila kotak tidak dicentang. Dokumen tidak menjawab: konfirmasi Selesai (diputuskan Q4), batas memori decode 48 MP (U6.8), teks persis layar baru (diusulkan Sonnet, disetujui di review).

## 3. Rencana teknis

### 3.1 Berkas baru (`resources/js/portal/`)

- `portal-http.ts`: `portalPost(url, body: object | FormData, signal)` -> `{ok:true,status,data}` atau `{ok:false, kind:'reason', reason, errors?, status, retryAfter?}` | `'ended'` (403 apa pun / 419) | `'network'` | `'aborted'` | `'unknown'`. `readPortalXsrf()` membaca `portal_xsrf` lewat `decodeURIComponent` di SETIAP panggilan. Content-Type JSON hanya untuk objek; FormData tanpa Content-Type. Tanpa `X-Inertia`; `credentials:'same-origin'`; selalu `Accept: application/json`. `pageReloader.reload()` dapat diganti di test. SATU-SATUNYA tempat `fetch(`.
- `portal-urls.ts`: satu sumber jalur (`workList`, `scan`, `item(n)`, `start(n)`, `photo(n)`, `finish(n)`, `submit`) memakai `encodeURIComponent` atas nomor dari server.
- `portal-messages.ts`: `useReasonText()` dan `useFieldErrorText()`: tabel `switch` literal `t('reason.*')`/`t('field_error.*')` dengan `{count,max,size,seconds}`; `client_error.network/unknown` cadangan.
- `use-portal-action.ts`: penahan klik ganda (ref + state), `AbortController` dibatalkan saat dilepas. `ended` -> panel "sesi berakhir, memuat ulang" lalu `pageReloader.reload()`. Konflik usang (`already_*`, `not_started`, `photo_limit`, `po_changed`, `photos_incomplete`, `work_in_progress`, `nothing_to_submit`) -> teks + `router.reload({preserveScroll:true})`. `concurrency_retry`/`network` -> tombol Coba lagi (permintaan dan berkas sama). 429 -> teks `:seconds` dari `Retry-After`, Coba lagi nonaktif beralasan sampai lewat. 404 `not_in_po` -> teks + tautan ke H02.
- `confirm-dialog.tsx` (`<dialog>` bawaan; fokus awal tombol Batal; Esc menutup; fokus kembali ke pemicu).
- `portal-qr-camera.tsx` (pembungkus `qr-camera-view`), `portal-photo-field.tsx`.
- Halaman `pages/portal/{work-list,scan,work-item,submit}.tsx` + test `*.test.ts(x)`.

### 3.2 Berkas diubah

`pages/portal/entry.tsx` (`<Link href={urls.workList}>` 44 px bila `can_enter`; hapus pemakaian `entry.enter_unavailable`); `portal-layout.tsx` (DA-8); `lib/compress-image.ts` (parameter opsional kedua `{alwaysReencode?: boolean}`: decode dicoba walau `type` kosong, aturan "kembalikan asli bila tidak lebih kecil" dilewati, decode gagal = berkas asli dikirim dan server yang memutuskan, `imageOrientation:'from-image'` selalu; pemanggil aplikasi tidak berubah); `components/scan/qr-camera.tsx` diekstrak menjadi `qr-camera-view.tsx` (Q1-B); `portal-static.test.ts`; `pages.test.tsx` (V7 H01); `lang/id/portal.php` (grup baru `work_list.*`, `scan.*`, `work_item.*`, `photo.*`, `submit.*`, `state.*`, `client_error.*`, `common.*`; `reason.photos_incomplete` memakai `:count`, `photo_limit` memakai `:max`; hapus `entry.enter_unavailable`). Vite dan Blade tidak berubah (glob `pages/**` sudah eager).

### 3.3 Alur per layar

- **H01:** tombol berupa tautan ke H02.
- **H02:** kepala nomor PO (mono) + Perihal (bila tidak null); progres "x dari y selesai" dari `counts`; tombol utama ke H03, tautan sekunder "Kirim hasil" ke H06; baris: nomor aset (mono), nama, merek·model, Ruangan, label keadaan teks (bukan `StatusBadge`), penanda URGENT teks + ikon netral (bukan amber); tautan ke H04 HANYA untuk `in_progress`/`finished` (Q-6.8-7); kosong (`in_progress + finished = 0`): petunjuk "Pindai aset untuk mulai".
- **H03:** kamera bila `isQrDetectionSupported()`; tidak didukung/izin ditolak: teks + isian manual (`autoCapitalize="characters"`, `autoCorrect="off"`, `spellCheck={false}`, `enterKeyHint="go"`; kirim nonaktif beralasan bila kosong; kode dikirim MENTAH, server yang trim/normalisasi). Jawaban: `in_po` + `not_started` -> `router.visit(urls.item(asset_number))`; `in_po` + berjalan/selesai -> pemberitahuan + tombol Buka (Q3-B); `not_in_po` dan `not_asset_code` -> dua pesan berbeda, tetap di halaman (`aria-live="polite"`), kamera lanjut sesudah 3 detik. Tautan kembali ke H02.
- **H04:** identitas, keadaan, jam mulai/selesai lewat `formatDateTimeWib`. `not_started`: tombol Mulai (`can.start`). `in_progress`: dua bagian foto: penghitung `n/limits.max_per_kind`; gambar kecil `<img loading="lazy" src={url}>` membuka foto penuh lewat `<a target="_blank" rel="noopener">`; `onError` teks netral; tombol "Tambah foto" = `<label>` 44 px untuk `<input type="file" accept="image/jpeg,image/png,image/webp">` tanpa `capture`/`multiple`, nonaktif beralasan bila `can.upload_*` false (`photo_limit` + `:max`); keadaan unggah: mengecilkan -> mengunggah -> galat/sukses dengan panel netral `bg-surface`; form Selesai: `work_note`; centang "Tidak dapat diperbaiki" (native, area 44 px); `urgent_note` muncul + `aria-required` bila dicentang; badan JSON `is_unrepairable` bool, `urgent_note` null bila tidak dicentang; Selesai `aria-disabled` + alasan terlihat dari `finish_blocked_reason` (`:count` = `limits.min_per_kind_to_finish`), lalu dialog Q4-B; galat per isian dari `errors`. `finished`: baca-saja, catatan sebagai teks `whitespace-pre-wrap`, tanpa tombol. Tautan ke H02 dan H03.
- **H06:** ringkasan dari `counts` + daftar `in_progress` (bertaut ke H04), jumlah belum dimulai + tautan ke H02 (Q5-A); Kirim `aria-disabled` + `blocked_reason`; dialog "sesi akan ditutup; sisa pekerjaan dilanjutkan di sesi baru yang dibuka petugas". Sukses: `useState(crosscheck)`, halaman berganti ke hasil (total/selesai/selesai di sesi ini/belum dimulai/URGENT/`incomplete`/`matches_po`) TANPA tautan, tanpa `router.*`, tanpa storage.

### 3.4 Aksesibilitas

Nonaktif selalu `aria-disabled` + `aria-describedby` ke alasan terlihat (bukan `disabled`); semua aksi minimal 44x44 px; konten `min-w-0`, nomor `break-all`, tanpa gulir mendatar di 360 px; isian `scrollIntoView({block:'center'})` saat fokus; galat `role="alert"`, hasil pindai `aria-live`; warna hanya empat ramp; tanpa `data-tour`, Bantuan, menu, atau tenant. Teks hanya dari grup `portal` (`useTranslation()`), BUKAN `ui`.

## 4. Katalog test (vitest + penjaga statis)

Aturan: mock `usePage` memakai kantong teks dengan string unik yang BEDA dari kuncinya; badan server di semua test galat memuat `message:'TEKS SERVER'` dan test memeriksa teks itu tidak muncul; setiap test dibuktikan merah lewat mutasi lokal (tidak di-commit) dan dicatat di PR. Batas jsdom (tidak menguji kamera, multipart sungguhan, HEIC, CSP, tata letak) masuk U6.8; test server 6.8b sudah ada dan tidak diulang.

| No | Jenis / data awal | Hasil konkret | Mencegah | Lulus palsu / mutasi merah |
|---|---|---|---|---|
| C1a | unit `portal-http`; `fetch` di-stub, cookie `portal_xsrf=ab%3D` | header `X-Portal-Xsrf: ab=`, `Accept: application/json`, tanpa `X-Inertia`; JSON ber-Content-Type JSON; FormData tanpa Content-Type | 419/406 produksi | mutasi: hapus `decodeURIComponent` |
| C1b | cookie diganti di antara dua panggilan | header kedua = nilai baru | token basi | mutasi: simpan token di variabel modul |
| C1c | 403 JSON `session_ended`, 403 HTML, 419 | ketiganya `kind:'ended'`; `pageReloader.reload` 1x | H07 tidak tampil | spy pada `pageReloader`, bukan `window.location` |
| C1d | 409 `concurrency_retry`, 409 `po_changed`, 422 `{errors:{photo:['photo_heic']}}`, 413, 429 `Retry-After: 7`, 500, `fetch` melempar, badan non-JSON | pemetaan persis; `retryAfter=7`; `network`; `unknown` | salah klasifikasi | mutasi: baca `message` server |
| C1e | `abort()` | `aborted`, tanpa teks | pesan hantu | |
| C2a | H03 manual: `sy‑elk‑000001‑2026 ` (U+2011, spasi) | badan POST `code` PERSIS sama dengan yang diketik | klien mengurai | mutasi: `.trim().toUpperCase()` |
| C2b | jawaban `in_po` `asset_number:'X#1'`, `state:'not_started'` | `router.visit('/portal/aset/X%231')` | pakai ketikan / tanpa encode | nomor jawaban SENGAJA beda dari ketikan |
| C2c | `not_in_po` lalu `not_asset_code` | dua teks berbeda, tanpa `router.visit` | pesan sama | |
| C2d | `in_po` `in_progress` (Q3-B) | pemberitahuan + tombol Buka; tanpa navigasi otomatis | | |
| C2e | `BarcodeDetector` tidak ada / `getUserMedia` `NotAllowedError` | isian manual + teks alasan | layar buntu | |
| C2f | pembungkus kamera: detektor tiruan kode sama 10x | `fetch` 1x selama menunggu dan 3 detik sesudahnya (timer palsu) | 429 dari kamera (M-2) | mutasi: buang penahan |
| C3a | H04 `in_progress`, 1 foto sebelum, 0 sesudah, `limits.min_per_kind_to_finish=2`, `finish_blocked_reason='photos_incomplete'` | Selesai `aria-disabled`, deskripsi memuat "2" | NIT-5 | angka 2 bukan 1; mutasi: konstanta 1 |
| C3b | `can.upload_after=false`, `max_per_kind=7` | tombol nonaktif beralasan memuat "7" | kuota tetap di klien | angka 7 bukan 10 |
| C3c | centang URGENT | `urgent_note` tampil + `aria-required`; badan `{work_note, is_unrepairable:true, urgent_note}` dengan `is_unrepairable === true` | 422 tipe | |
| C3d | tidak dicentang padahal teks URGENT pernah diisi | `urgent_note: null` | catatan basi terkirim | |
| C3e | foto `url:'/x/foto-a'` | `img.src` persis itu, `loading="lazy"`; tombol di bagian foto = 1 (Tambah) | URL dirakit klien; ada hapus/ganti | |
| C3f | `finished` dengan `work_note='<img src=x onerror=alert(1)>'` | tanpa `img` dari catatan; teks apa adanya; tanpa tombol aksi | XSS | |
| C3g | Mulai 200 | `router.reload` 1x, `preserveScroll` | tampilan basi | |
| C3h | Mulai 409 `already_started`; 409 `concurrency_retry` | teks + reload; Coba lagi tanpa reload | | |
| C3i | Selesai -> dialog (Q4-B); Batal; Konfirmasi | `fetch` 0x; 0x; 1x | Selesai tanpa sadar | `showModal` di-stub dan diperiksa terpanggil |
| C4a | pilih berkas | `compressImage(file, {alwaysReencode:true})`; FormData `kind`, `photo` = hasil kompresi | foto asli terkirim | `compressImage` di-mock; isinya diuji C8 |
| C4b | atribut input | `accept` persis `image/jpeg,image/png,image/webp`, tanpa `capture`/`multiple` | | |
| C4c | promise kompresi/unggah ditahan | "mengecilkan" lalu "mengunggah"; tombol nonaktif | NFR-03 | |
| C4d | 422 `photo_heic` / 413 / 422 `photo_too_large` / 409 `photo_limit` | teks `field_error.photo_heic` / `reason.photo_too_large` / `field_error.photo_too_large` / `reason.photo_limit` | | |
| C5a | H06 `can_submit=false`, `blocked_reason='work_in_progress'`, `in_progress=['A','B']` | Kirim `aria-disabled` + alasan; dua tautan ke H04 | | |
| C5b | dialog Kirim | teks menyebut sesi ditutup; fokus awal Batal; Esc menutup tanpa `fetch` | | |
| C5c | sukses `crosscheck` 8 kunci | hasil tampil; `router.reload/visit` 0x; `Storage.prototype.setItem` 0x; `history.pushState/replaceState` 0x; `JSON.stringify(history.state)` tanpa nilai crosscheck | bocor ke riwayat/storage | spy dipasang SEBELUM render |
| C5d | 409 `nothing_to_submit` | teks + reload | | |
| C6a | statis: daftar izin transitif untuk alias `@/` | fixture `@/lib/x` yang mengimpor `@/routes` tertangkap (kontrol positif) | M-5 | |
| C6b | statis: di `resources/js/portal` hanya `portal-http.ts` memuat `fetch(`; tanpa `router.post/put/patch/delete`, `useForm`, `useHttp`, `localStorage`, `sessionStorage`, `createObjectURL`, `capture=`, `dangerouslySetInnerHTML`, `data-tour`, `useIsMobileShell`, `new Date('` | fixture memuat SETIAP pola | | |
| C6c | statis: berkas pindai tanpa `toUpperCase/toLowerCase/normalize(/split(/match(/RegExp/replace(` | kontrol positif | klien mengurai kode | |
| C6d | statis: setiap `reason` di daftar klien punya cabang `t('reason.<r>')` literal; penerjemah bernama `t` | daftar klien = salinan `PortalJsonError::reasons()` + `CONFLICT_REASONS` | M-4 | kontrol positif: alasan fiktif tanpa cabang -> merah |
| C6e | H8 PHP tetap hijau sesudah `enter_unavailable` dihapus | dijalankan | | |
| C7 | klik ganda Mulai / Selesai-konfirmasi / Kirim-konfirmasi / unggah | `act(() => { el.click(); el.click(); })`: `fetch` 1x | permintaan ganda | dua klik DALAM satu `act` |
| C8a | `compressImage` tanpa opsi, blob hasil lebih besar | berkas asli dikembalikan (perilaku lama) | regresi aplikasi | |
| C8b | `alwaysReencode`, blob lebih besar | JPEG baru dikembalikan | | |
| C8c | `createImageBitmap` di-stub | dipanggil dengan `{imageOrientation:'from-image'}` | M-3 | |
| C8d | `alwaysReencode`, decode melempar / `type` kosong | decode tetap dicoba; gagal -> berkas asli | | |
| C9 | H01 `can_enter` true/false | tautan ke `/portal/pekerjaan` 44 px / tidak dirender | | V7 diperbarui |
| C10 | H02 dua `in_progress`, satu `not_started`, satu `finished` URGENT | tautan hanya 3 baris; teks keadaan; penanda URGENT; tanpa nama tenant/harga di DOM | Q-6.8-7 | |
| C11 | (Q1-B) `qr-camera.test.tsx` lama TIDAK diubah dan tetap hijau; pembungkus portal merender label portal | | regresi 4.6 | |

## 5. Urutan, estimasi, pembagian

Urutan: (1) `portal-http`, `portal-urls`, `portal-messages`, `use-portal-action` + C1, C6, C7; (2) `compressImage` + C8; (3) ekstraksi kamera (Q1) + C11; (4) H01/H02 + C9, C10; (5) H03 + C2; (6) H04 + foto + dialog + C3, C4; (7) H06 + C5; (8) `lang`, dokumen, U6.8; (9) FigCraft (sesi utama); (10) rantai pemeriksaan (`npm run check`, `types:check`, vitest, build, Pint/PHPStan, test Portal PHP termasuk H8 dan B17); (11) review akhir Opus. Estimasi 2-2,5 hari Sonnet + 0,5 hari FigCraft. Pembagian: Sonnet menulis kode + test + mutasi + lang + dokumen teks; sesi utama menggambar frame FigCraft (buka berkas TERLACAK `docs/design/Sistem Inventaris St. Yakobus.figcraft` lewat `file.open`, bukan salinan di akar) dan commit/push/PR; Opus review akhir; Haiku hanya cari kode/`git status` (tidak menulis test).

## 6. Langkah U6.8 dan dokumen di PR yang sama

Diubah di `docs/handoff/2026-11-10-uji-asap-fase-6.md`: U6.8.1 (H01 tombol aktif ke H02); U6.8.2 (+pemberitahuan "sudah dimulai" Q3 dan "QR tetap di depan kamera 10 detik = tanpa 429"); U6.8.5 (foto potret/lanskap, orientasi benar sesudah encode ulang klien); U6.8.6 (catat apakah iOS sudah mengubah HEIC sendiri karena daftar `accept`); U6.8.7 (foto 12-48 MP harus SUKSES lewat kompresi: catat memori dan waktu; "terlalu besar" hanya bila kompresi gagal); U6.8.9 (+dialog Selesai Q4); U6.8.12 (digabung U6.8b.4 lewat UI). Baru: U6.8.17 (konsol DevTools tanpa pelanggaran CSP di H01-H07), U6.8.18 (gambar kecil lazy; sesudah sesi ditutup gambar rusak tanpa halaman putih), U6.8.19 (jaringan diputus saat unggah lalu Coba lagi), U6.8.20 (pesan 429 dengan detik), U6.8.21 (papan ketik Android/iOS tidak menutupi catatan).

Dokumen: ROADMAP (§20D baris 6.8b menjadi `[x]` dengan PR #284, 894e809 dan baris 6.8c; G-330 keputusan Q1-Q5 + DA-6.8c-n; G-331 bukti, mutasi, batas jsdom; §6 utang; §24); `CLAUDE.md` (baris status `:45` diperbarui, plus konvensi klien portal: `portal-http` satu-satunya `fetch`, `portal-urls`, tabel alasan literal, `<dialog>` bawaan, tanpa `blob:`, `alwaysReencode` + `imageOrientation`, daftar izin transitif, penahan pindai); `docs/design/UI_BLUEPRINT.md` H02/H03/H04/H06 (`:511-515`, tabel keadaan `:1245-1249`); PRD-07 FR-14 `:89-90`; `FOUNDATION.md` (baris "Pola Portal Vendor"); `DESIGN_HISTORY.md`; `lang/id/portal.php`. ADR-0013 TIDAK diubah.

## 7. Frame FigCraft (halaman "9 · Grup H", 390 px; sesi utama)

H01 aktif; H02: kosong, sebagian, semua selesai, ada URGENT; H03: kamera, tidak didukung/izin ditolak + manual, tidak terdaftar, bukan nomor aset, sudah dimulai (Q3); H04: belum mulai, berjalan 0/0, foto + mengecilkan/mengunggah, kuota penuh, URGENT, galat foto (tipe/HEIC/terlalu besar), dialog Selesai, selesai beku; H06: ringkasan + terkunci beralasan, dialog Kirim, hasil crosscheck; panel "sesi berakhir, memuat ulang", panel 429/jaringan + Coba lagi, H01/H07 dengan layout baru (DA-8).

## 8. Perintah untuk pengembang-sonnet 6.8c

Konteks: issue #285, branch `feat/285-portal-vendor-screens` (sudah aktif; JANGAN ganti; JANGAN commit/push; JANGAN `git add` folder utuh; berkas milik pemilik (`.tmp-transfer`, `Claude outputs`, `Dummy*Seeder`, `database/seeders/data`, `tests/Feature/Seeders`, `.figcraft` di akar) tidak boleh disentuh). Baca `CLAUDE.md` (bagian Portal Vendor dan konvensi 6.8a/6.8b), `docs/adr/0013-akses-vendor.md`, berkas ini §0-§6, kontrak server `docs/handoff/2026-11-12-fase-6-8b-rencana.md` (§4.2-§4.5), dan kode klien yang ada (`resources/js/portal/**`, `lib/{qr-detector,compress-image,format,translations}.ts`, `components/scan/qr-camera.tsx`, pola `work-session-http.ts` 6.7c). Kerjakan §5 urutan 1-8 dan 10 (FigCraft = sesi utama; review akhir = Opus). Bila ada bentrok dokumen atau keputusan desain baru: BERHENTI dan lapor. Bukti merah lewat mutasi untuk setiap test (tidak di-commit; pulihkan dan verifikasi identik) dan catat di G-331. Tidak ada dependensi baru. JANGAN menjalankan `migrate:fresh` pada `inventory_yakobus`. Vitest dijalankan lewat `npm run test` (vite-plus). Jangan jalankan dua run test sekaligus.
