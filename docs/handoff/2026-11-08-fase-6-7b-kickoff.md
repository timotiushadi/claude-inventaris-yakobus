# Handoff: checkpoint 6.7a selesai, berikutnya 6.7b (gerbang Portal), 8 November 2026

**STATUS: BAHAN SERAH-TERIMA.** Bukan rencana checkpoint. Baca dulu `CLAUDE.md` (aturan kerja tetap berlaku), lalu berkas ini, lalu `docs/adr/0013-akses-vendor.md`. Status resmi selalu dibaca dari `docs/ROADMAP.md` §20D dan §24, bukan dari berkas ini.

## 1. Keadaan git (periksa dulu: `git fetch`, `git status`, `git log origin/main -5`)

- 6.7a dimerge sebagai PR #264 (`640e78e`, issue #263): dua commit kode/dokumen ditambah satu perbaikan test token (`973d4f3`). Hash tercatat di ROADMAP §20D dan CLAUDE.md lewat PR dokumen berkas ini.
- PR yang dimerge sesi ini: #264. PR dokumen berkas ini: lihat issue #265.
- Checkout lokal pemilik: pastikan di `main` lalu `git pull`. `bootstrap/app.php` mungkin berisi perubahan SEMENTARA `trustProxies(at: '*')` (tunnel): JANGAN di-commit. Berkas untracked milik pemilik (BUKAN bagian PR): `database/seeders/DummyAssetSeeder.php`, `DummyMasterDataSeeder.php`, `database/seeders/data/`, `tests/Feature/Seeders/`, `.tmp-transfer/`, `Claude outputs/`, `Sistem Inventaris St. Yakobus.figcraft`. Commit selalu per path.
- Worktree sisa 6.7a: `.claude/worktrees/feat-263-work-sessions` (branch `feat/263-work-sessions-backend`, sudah dimerge). Boleh dibuang.
- PR terbuka lain: #188 (dependabot).

## 2. Apa yang dibangun 6.7a (rinci: ROADMAP G-311 sampai G-315, CLAUDE.md konvensi baru)

- Tabel `work_sessions` (16 kolom), `work_session_events` (hanya-tambah), FK `purchase_order_status_events.work_session_id`. `down()` migrasi 010003 MENOLAK bila kolom itu terisi.
- `WorkSessionManager` = satu-satunya penulis; juga implementasi `WorkSessionTerminator` (binding di `AppServiceProvider`; `PendingWorkSessionTerminator` dihapus). Metode: `open`, `close`, `reissueLink`, `closeIfExpired`, `recordFirstWork`, `terminateForCancellation`.
- `WorkSessionToken` (`generate`, `hash`, `reveal`, `parse` murni, `hashSecret`; satu `CODE_REGEX`), `WorkSessionTiming::evaluate()` + `anchorDate()`, `WorkSessionBuilder::open()/expired()`.
- Policy (`openWorkSession`, `closeWorkSession`, `reissueWorkSessionLink`) dan tiga rute JSON `purchase-orders.work-sessions.*`.
- Keputusan pemilik: Q-1 = A, Q-2 = ya, rute JSON di 6.7a; dikonfirmasi 8 Nov: `ip_hash` event `closed` `otomatis` = NULL, rollback 010003 ditolak, catatan perubahan ADR-0013 butir 18 (bukti merah diganti "sesi sebelum aset", G-314).

## 3. Mulai dari sini: rencana 6.7b (tingkat A tertinggi)

Baca ADR-0013 butir 8 sampai 12 dan DA-13-5, -6, -11, -13. Lingkup 6.7b: `routes/portal.php` (BUKAN grup `web`), cookie/sesi/CSRF portal sendiri (`Path=/portal`), penukaran token (POST, periksa `Origin`/`Sec-Fetch-Site`), halaman masuk yang membuang fragmen `#TOKEN`, SCR-H01 dan H07, rate limit (10/menit dan 50/jam per IP, `config/inventory.php`), header keamanan portal, middleware Inertia portal (hanya `locale` + `translations` grup `portal`), halaman galat portal, `lang/id/portal.php`, validasi ulang per request (sesi terbuka menurut rumus, sidik `token_hash` sama, status PO Terbit/Dalam Pengerjaan, tenant aktif), penutupan `otomatis` oleh middleware sebagai transaksi pendek sendiri, event `signed_in` (dengan IP VENDOR; aturan umum: `ip_hash` = IP pihak yang melakukan event), pembersihan baris `sessions` portal sesudah habis.

Keputusan yang jatuh di rencana 6.7b (ADR menyerahkannya): halaman `/portal/masuk` berupa Blade polos + skrip kecil ATAU fragmen dibaca dan dihapus sinkron sebelum `createInertiaApp`; driver sesi portal `cookie` atau `database` dengan pembersihan otomatis. Test wajib: sesudah masuk, `history.state` dan `location.href` tidak memuat rahasia.

Kewajiban yang dibawa dari 6.7a:
- Portal WAJIB memasang `TenantContext::set(tenant sesi, remember: false)` SEBELUM memakai `PurchaseOrder::workSessions()` atau model bertenant lain (scope gagal keras tanpa konteks).
- Pencarian sesi dari token: kode tenant (huruf besar) memilih tenant dari tabel `tenants` tanpa scope, lalu sesi dicari DI DALAM `TenantScope` lewat `token_hash`, lalu `hash_equals`. Gunakan `WorkSessionToken::parse`/`hashSecret`.
- Pemanggil `closeIfExpired` ada di 6.7b (middleware) dan 6.7c (SCR-G09); kegagalan menulis tidak membatalkan penolakan.
- Klien internal (6.7c) memanggil rute 6.7a dengan `fetch`/`useHttp` + `Accept: application/json` + `X-XSRF-TOKEN`, BUKAN `router.post` Inertia; token tidak disimpan di state React sesudah dialog ditutup (DA-13-12).
- Limiter: kunci memakai IP klien sungguhan; `trustProxies('*')` DILARANG di produksi; topologi produksi hosting biasa tanpa proxy.
- Tanyakan ke pemilik hanya yang benar-benar terbuka: HEIC untuk foto vendor (6.8), model pembayaran PO (G-196), opsi A/B nilai hibah (G-97, G-177).

Alur (CLAUDE.md): `arsitek-opus` menulis rencana + KATALOG TEST (tingkat A: review tengah + akhir) -> persetujuan pemilik -> issue -> branch -> `pengembang-sonnet` (tanpa commit/push) -> verifikasi sendiri -> commit per path -> push -> PR -> CI -> merge hanya atas perintah eksplisit.

## 4. Utang dan catatan terbuka

- Flaky yang dicatat: `ImportConfirmConcurrencyTest m7` ("SplFileInfo::getType(): Lstat failed") gagal sekali di CI PR #258, lulus saat rerun.
- Frame FigCraft BELUM digambar untuk 6.5b, 6.6b, 6.6c, H.1 (MCP `figcraft-app` sering terputus). 6.7a tidak punya layar.
- Utang jalur H: H.2 sampai H.4 belum dikerjakan; sejajar Fase 6.
- Risiko diterima yang tercatat (G-313 butir 5): sidik `token_hash` (bukan token) dapat muncul di log lewat pesan `QueryException` pada `ConcurrencyFailure::attempt()`.
- Bukti MySQL M111 memakai probe penulis vendor; WAJIB diulang dengan penulis sungguhan di 6.8 (G-314).
- Daftar utang lengkap: ROADMAP §6 "Utang yang masih terbuka".

## 5. Lingkungan dan jebakan

- **CI memakai `zend.exception_ignore_args=On`**; test yang memeriksa isi trace pengecualian harus memaksa `ini_set('zend.exception_ignore_args', '0')` (pelajaran 6.7a: CI merah pada `WorkSessionTokenTest` padahal lokal hijau).
- **Worktree**: `vendor/` TIDAK boleh berupa junction/symlink ke repo induk (autoload Composer memuat `app/` dan `tests/` repo induk, bukan worktree); salin `vendor/`. Opcache CLI Windows dibagi antar proses: bila muncul "Cannot declare class ComposerAutoloaderInit...", jalankan `php -r "opcache_reset();"`.
- **Shell di sesi worktree**: perintah gabungan yang merakit program saat runtime (heredoc ke `gh`, `sleep` diikuti `gh`) bisa ditolak; tulis badan PR dengan alat Write lalu `gh pr create --body-file <jalur>`.
- **MySQL lokal (Laragon 8.0.30) bisa mati sendiri**; gejala: semua halaman 500 `SQLSTATE[HY000] [2002]`. Database pengembangan `inventory_yakobus`; test MySQL hanya `inventory_yakobus_test` (nama WAJIB berakhiran `_test`). Jalankan `--group=mysql` penuh dan M109 sampai M111 berulang bila menyentuh kunci.
- **Tunnel uji ponsel** (cloudflared): lihat `docs/handoff/2026-11-07-fase-6-7a-kickoff.md` §5. Akun dev `admin@paroki.test` / `password` lemah dan tunnel publik: peringatkan pemilik.
- `git push` butuh `http.sslBackend schannel` (sudah diset global). Commit/PR Inggris dengan trailer attribution; deskripsi PR diakhiri `🤖 Generated with [Claude Code](https://claude.com/claude-code)`.
- Opus tidak menjalankan test; angka test Sonnet diverifikasi ulang sendiri dan akhirnya oleh CI. Haiku tidak menulis test.
- Satu working tree untuk semua sesi (`docs/PARALLEL_SESSIONS.md`).

## 6. Prompt untuk sesi baru

> Lanjutkan proyek Sistem Inventaris Aset Paroki St. Yakobus. Baca `CLAUDE.md`, lalu `docs/handoff/2026-11-08-fase-6-7b-kickoff.md`, lalu `docs/adr/0013-akses-vendor.md`. Periksa `git fetch`, `git status`, `git log origin/main -5` dan pastikan `main` memuat merge PR #264 (`640e78e`). Tugas: mulai rencana checkpoint 6.7b (gerbang Portal, tingkat A tertinggi) dengan `arsitek-opus` lengkap dengan katalog test. Jangan membuat issue, branch, atau kode sebelum rencana saya setujui. Jangan commit/push/merge tanpa persetujuan eksplisit saya. Balas dalam bahasa Indonesia yang ringkas.
