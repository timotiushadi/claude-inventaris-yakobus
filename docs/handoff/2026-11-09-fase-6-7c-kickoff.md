# Handoff: checkpoint 6.7b selesai, berikutnya 6.7c (layar petugas SCR-G09), 9 November 2026 (diperbarui 10 November 2026)

**STATUS: BAHAN SERAH-TERIMA.** Bukan rencana checkpoint. Baca dulu `CLAUDE.md` (aturan kerja tetap berlaku), lalu berkas ini, lalu `docs/adr/0013-akses-vendor.md`. Status resmi selalu dibaca dari `docs/ROADMAP.md` §20D dan §24, bukan dari berkas ini.

**Pembaruan 10 November 2026: checkpoint 6.7c SELESAI di branch `feat/275-sesi-kerja-layar-petugas` (issue #275; G-320 sampai G-324; hash PR diisi sesudah merge).** Bagian 3 di bawah adalah rencana awalnya; keputusan pemilik dan realisasinya ada di G-320 sampai G-324. Utang yang dibawa: frame FigCraft SCR-G09 dan dialog SUDAH digambar 11 November 2026 (semula tidak tersedia saat 6.7c; ROADMAP §6); uji asap di bagian U6.7c daftar gabungan. Berikutnya 6.8 (layar vendor H02 sampai H06).

## 1. Keadaan git (periksa dulu: `git fetch`, `git status`, `git log origin/main -5`)

- 6.7b dimerge sebagai PR #268 (`45d5907`, issue #267): dua commit kode/dokumen ditambah satu perbaikan test MySQL (`f78e673`). Hash tercatat di ROADMAP §20D dan CLAUDE.md lewat PR #270 (`8619da9`, issue #269).
- PR yang dimerge sesi ini: #264 (6.7a), #266, #268 (6.7b), #270. **PR dokumen terakhir (issue #271): uji asap Fase 6 digabung ke 6.13 (G-319), `docs/handoff/2026-11-10-uji-asap-fase-6.md`, dan pembaruan berkas ini**; pastikan sudah dimerge (periksa `git log origin/main -5`).
- Checkout lokal pemilik: pastikan di `main` lalu `git pull`. `bootstrap/app.php` mungkin berisi perubahan SEMENTARA `trustProxies(at: '*')` (tunnel): JANGAN di-commit dan JANGAN dipulihkan dengan `git checkout -- bootstrap/app.php` bila ada perubahan lain yang belum di-commit; hapus barisnya manual. Berkas untracked milik pemilik (BUKAN bagian PR): `database/seeders/DummyAssetSeeder.php`, `DummyMasterDataSeeder.php`, `database/seeders/data/`, `tests/Feature/Seeders/`, `.tmp-transfer/`, `Claude outputs/`, `Sistem Inventaris St. Yakobus.figcraft`. Commit selalu per path.
- Worktree lama `.claude/worktrees/feat-263-work-sessions` dan branch lokal yang sudah ter-merge dibersihkan sesi 10 November 2026 (bila masih ada, boleh dibuang; `vendor/` di dalamnya adalah SALINAN nyata).
- PR terbuka lain: #188 (dependabot, github-actions) belum disentuh.

## 2. Apa yang dibangun 6.7b (rinci: ROADMAP G-316 sampai G-318, CLAUDE.md konvensi portal)

- `routes/portal.php` di luar grup `web`; grup `portal.bare` dan `portal.session`; header keamanan oleh middleware global `PortalResponseHeaders` (juga untuk galat, OPTIONS, 404).
- Sesi portal driver `cookie` (tanpa baris `sessions`), tiga cookie `portal_session`, `portal_session_data`, `portal_xsrf` (`Path=/portal`), CSRF portal berdiri sendiri (`X-Portal-Xsrf`).
- Halaman `/portal/masuk` Blade polos + skrip yang membuang fragmen `#token`; POST penukaran (`PortalTokenExchange` -> `WorkSessionManager::signIn`), 303, respons seragam, `VerifyPortalOrigin`, limiter 10/menit dan 50/jam per IP, 120/menit per sesi portal.
- `ValidatePortalSession` memvalidasi ulang dari database tiap permintaan dan memanggil `closeIfExpired`; halaman SCR-H01 (tombol "Masuk ke Sesi" NONAKTIF beralasan sampai 6.8) dan SCR-H07 (semua varian, HTTP 403).
- Tanpa migrasi, tanpa kapabilitas baru; seed tetap 58 / 183.

## 3. Mulai dari sini: rencana 6.7c (tingkat B; review akhir)

Lingkup (ROADMAP §20D baris 6.7c): tab "Sesi Kerja" di Detail PO (SCR-G09; `vendor.work-session.open` + `maintenance.view`); dialog Buka (tautan + token tampil SEKALI, tombol Salin Tautan), Tutup, Terbitkan Ulang Tautan; umur sesi dan peringatan H-7; isian "sesi kerja berjalan" di dialog Batalkan PO SCR-G15 (G-293 (e)); Buka Sesi nonaktif selama ada sesi terbuka (G-307). Rute dan penulis sudah ada (6.7a): `purchase-orders.work-sessions.store`, `.closure.store`, `.link.store`; `WorkSessionManager`; `WorkSessionPayload`; `WorkSessionTiming`.

Kewajiban yang dibawa dari 6.7a/6.7b:
- Klien memanggil ketiga rute dengan `fetch`/`useHttp` + `Accept: application/json` + `X-XSRF-TOKEN`, BUKAN `router.post` Inertia (jawaban JSON polos merusak kunjungan Inertia; tanpa header `Accept` validasi menjawab redirect). Pola kerja: bandingkan `asset-loan-dialog.tsx`/pratinjau Tuntaskan (`fetch` + `AbortController`).
- Token tampil SEKALI: dibaca dari respons JSON, ditampilkan di dialog, dan TIDAK disimpan di state React sesudah dialog ditutup (bukan prop halaman, bukan `localStorage`, bukan `history.state`; DA-13-12). Salin Tautan lewat Clipboard API dengan cadangan pilih-teks.
- Keadaan sesi (terbuka, hampir habis H-7, habis, tertutup + alasan) HANYA dibaca dari payload server (`WorkSessionPayload`: `state`, `deadline_date`, `days_remaining`); klien tidak menghitung 60 hari. Tanggal kalender lewat `formatCalendarDate`.
- Nama kunci galat `reason` dari server: `po_status_not_allowed`, `session_already_open`, `session_closed` (409), `mitra_unavailable` (422); teks ada di `ui.work_session.errors.*`. Aksi nonaktif beralasan (`aria-disabled` + alasan terlihat), dialog dari menu lewat `useDeferredMenuAction` + `restoreFocusTo`, satu cabang `useIsMobileShell()` (CLAUDE.md).
- Tab terlihat bagi pemegang kapabilitas; Policy di server tetap penentu. Tambahkan `data-tour`/tur HANYA bila jalur H menuntut; teks tur tidak boleh masuk grup `ui`.
- Teks pengguna di `lang/id/ui.php` (grup `work_session` sudah ada untuk galat); jangan menulis teks Indonesia di komponen.
- Frame FigCraft untuk SCR-G09 dan dialog: sumber visual `docs/design/Sistem Inventaris St. Yakobus.figcraft`; MCP `figcraft-app` sering terputus (periksa `ToolSearch figcraft`).

**Uji asap TIDAK menunggu pemilik (G-319, keputusan 10 November 2026):** 6.7c menambahkan/menggantikan langkahnya di bagian `U6.7c` pada `docs/handoff/2026-11-10-uji-asap-fase-6.md` (bagian itu sudah berisi rancangan awal), menulis di ROADMAP "uji asap digabung ke 6.13 (G-319)", dan merge hanya menunggu CI hijau dan perintah eksplisit pemilik. Uji asap gabungan Fase 6 dijalankan SATU kali di 6.13.

Alur (CLAUDE.md): tingkat B = rencana ringkas dengan katalog test (arsitek-opus bila ada keputusan desain baru, selain itu rencana oleh sesi utama), persetujuan pemilik -> issue -> branch -> `pengembang-sonnet` (tanpa commit/push) -> verifikasi sendiri -> satu review akhir Opus -> commit per path -> push -> PR -> CI -> merge hanya atas perintah eksplisit.

## 4. Utang dan catatan terbuka

- **Uji asap ponsel 6.7b DIGABUNG ke uji tunggal di 6.13** (G-319): langkah (bagian U6.7b), prasyarat tunnel, dan potongan tinker ada di `docs/handoff/2026-11-10-uji-asap-fase-6.md`; G-318 hanya menunjuk ke sana. Peringatan untuk saat uji dijalankan: akun dev `admin@paroki.test` / `password` lemah dan tunnel publik; pasang `trustProxies(at: '*')` hanya sementara dan hapus manual.
- Frame FigCraft: SCR-H01 (revisi), SCR-H07 (tujuh varian), galat portal, dan halaman masuk SUDAH digambar 10 November 2026 (issue #273, halaman "9 · Grup H"). 6.5b, 6.6b, 6.6c, dan H.1 JUGA sudah digambar 10 November 2026 (issue #273); celah kecil yang tersisa ada di baris "Utang frame FigCraft" ROADMAP §6. SCR-G09 dan dialog 6.7c digambar di 6.7c (`figcraft-app` tersambung lagi lewat `/mcp`; muat alatnya dengan `ToolSearch figcraft`). **Jebakan:** dokumen yang terbuka di aplikasi FigCraft bisa berasal dari salinan lama (berkas `.figcraft` di akar repo, tidak terlacak, 26 Oktober) dan BUKAN dari `docs/design/Sistem Inventaris St. Yakobus.figcraft` (terlacak, sumber visual); jangan `save_file` dokumen itu ke jalur terlacak. Buka berkas terlacak lewat `file.open` (jalur worktree), gambar di sana, lalu `save_file`; bandingkan jumlah anak per halaman sebelum menimpa. Bukan penghalang merge.
- Risiko diterima (G-313 butir 5, G-317): sidik `token_hash` (bukan token) dapat muncul di log lewat pesan `QueryException`; nonce Vite singleton; `signIn` tanpa pemetaan `ConcurrencyFailure` (lock-wait jadi 500 portal); `ValidationException` di jalur portal jatuh ke penangan bawaan (6.8 wajib menangani validasi sendiri).
- Prasyarat penerapan: portal mengandalkan `isSecure()` mentah (hosting biasa tanpa proxy); bila kelak memakai proxy TLS, pemeriksa HTTPS harus dipindah sesudah `TrustProxies` (G-316).
- Bukti MySQL M111 (6.7a) dan M-P* memakai probe/penulis 6.7; ulangi dengan penulis vendor sungguhan di 6.8 (G-314).
- Flaky yang dicatat: `ImportConfirmConcurrencyTest m7` (lihat handoff 6.7a §4).
- Daftar utang lengkap: ROADMAP §6 "Utang yang masih terbuka".

## 5. Lingkungan dan jebakan

- **CI memakai `zend.exception_ignore_args=On`**; test yang memeriksa isi trace harus memaksa `ini_set('zend.exception_ignore_args', '0')`. **Job `concurrency (MySQL)` TIDAK membangun aset frontend** (tanpa `public/build/manifest.json`): test grup `mysql` yang merender halaman Inertia/Blade harus memakai `$this->withoutVite()` (pelajaran 6.7b, M-P4).
- **Worktree**: `vendor/` TIDAK boleh berupa junction/symlink ke repo induk (autoload memuat `app/` dan `tests/` repo induk); salin `vendor/`. Opcache CLI Windows dibagi antar proses: bila muncul "Cannot declare class ComposerAutoloaderInit...", jalankan `php -r "opcache_reset();"`.
- **Skrip lama di `%LOCALAPPDATA%\Temp` (mis. `mut.sh`) pernah menulis berkas nyasar ke checkout induk**; jangan menjalankan skrip lama, pakai nama baru dan jalur worktree.
- **Shell di sesi worktree**: perintah gabungan yang merakit program saat runtime (heredoc ke `gh`, `sleep` diikuti `gh`, `cd` ke checkout induk) bisa ditolak; tulis badan PR dengan alat Write lalu `gh pr create --body-file <jalur>`; tunggu CI dengan Monitor (loop `gh pr checks`).
- **MySQL lokal (Laragon 8.0.30) bisa mati sendiri**; gejala: semua halaman 500 `SQLSTATE[HY000] [2002]`. Test MySQL hanya `inventory_yakobus_test` (nama WAJIB berakhiran `_test`).
- **Tunnel uji ponsel**: lihat handoff 6.7a §5 dan G-318.
- `git push` butuh `http.sslBackend schannel` (sudah diset global). Commit/PR Inggris dengan trailer attribution; deskripsi PR diakhiri `🤖 Generated with [Claude Code](https://claude.com/claude-code)`.
- Opus tidak menjalankan test; angka test Sonnet diverifikasi ulang sendiri dan akhirnya oleh CI. Haiku tidak menulis test.
- Satu working tree untuk semua sesi (`docs/PARALLEL_SESSIONS.md`).

## 6. Prompt untuk sesi baru

> Lanjutkan proyek Sistem Inventaris Aset Paroki St. Yakobus. Baca `CLAUDE.md`, lalu `docs/handoff/2026-11-09-fase-6-7c-kickoff.md` (diperbarui 10 November 2026), lalu `docs/handoff/2026-11-10-uji-asap-fase-6.md` dan `docs/adr/0013-akses-vendor.md`. Periksa `git fetch`, `git status`, `git log origin/main -5` dan pastikan `main` memuat merge PR #268 (`45d5907`) dan PR dokumen uji asap gabungan (issue #271). Ingat keputusan G-319: uji asap Fase 6 digabung satu kali di 6.13; checkpoint ini hanya menambah langkahnya ke daftar dan tidak menunggu uji pemilik. Tugas: mulai rencana checkpoint 6.7c (layar petugas SCR-G09, tingkat B) lengkap dengan katalog test. Jangan membuat issue, branch, atau kode sebelum rencana saya setujui. Jangan commit/push/merge tanpa persetujuan eksplisit saya. Balas dalam bahasa Indonesia yang ringkas.
