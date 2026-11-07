# Handoff: ADR-0013 Akses Vendor selesai (6.7-dok), berikutnya 6.7a, 7 November 2026

**STATUS: BAHAN SERAH-TERIMA.** Bukan rencana checkpoint. Ditulis oleh sesi 18 Oktober sampai 7 November 2026 untuk sesi baru. Baca dulu `CLAUDE.md` (aturan kerja tetap berlaku), lalu berkas ini. Status resmi selalu dibaca dari `docs/ROADMAP.md` §20D dan §24, bukan dari berkas ini.

## 1. Keadaan git (periksa dulu: `git fetch`, `git status`, `git log origin/main -5`)

- `origin/main` = `19e64f8` (merge PR #260, ADR-0013 6.7-dok) ditambah PR dokumen yang memuat berkas ini (issue #261, branch `docs/261-hash-260-handoff`) bila sudah dimerge.
- PR yang dimerge sesi ini, berurutan: #235 (6.5a), #237, #239 (6.5b), #241, #243 (6.6a), #247 (6.6b), #249, #252 (6.6c), #254, #256 (H.1), #258, #260 (6.7-dok). Hash tiap checkpoint ada di baris §20D ROADMAP.
- Checkout lokal pemilik: pastikan di `main` lalu `git pull`. `bootstrap/app.php` mungkin berisi perubahan SEMENTARA `trustProxies(at: '*')` (tunnel): JANGAN di-commit; pulihkan dengan `git checkout -- bootstrap/app.php`. Berkas untracked yang BUKAN bagian PR mana pun: `database/seeders/DummyAssetSeeder.php`, `DummyMasterDataSeeder.php`, `database/seeders/data/`, `tests/Feature/Seeders/`, `.tmp-transfer/`, `Claude outputs/`, `Sistem Inventaris St. Yakobus.figcraft`. Commit selalu per path, jangan `git add -A` atau `git add .`.
- PR terbuka lain: #188 (dependabot, github-actions) belum disentuh.

## 2. Status (rinci di ROADMAP §20D)

- **Fase 6 selesai sampai 6.7-dok**: 6.0 sampai 6.6c selesai dan dimerge; **6.7-dok** = ADR-0013 Akses Vendor (Accepted; issue #259; DOKUMEN SAJA; G-305 sampai G-310; C48 sampai C50 Closed; C46 tetap OPEN). Keputusan pemilik Q1 sampai Q10 tercatat di ADR-0013.
- 6.7 dipecah: **6.7a** backend sesi vendor (tingkat A), **6.7b** gerbang Portal (tingkat A tertinggi), **6.7c** layar petugas SCR-G09 (tingkat B). Lalu 6.8 dst. (layar Portal, foto vendor, dst.).
- **Jalur H** (tur panduan, ADR-0014): H.0 dan H.1 selesai. Berikutnya H.2 (panel tur uji + berkas tur uji 6.5b/6.6b), H.3 (Catatan Perubahan; kode layar butuh keputusan, C47), H.4 (tur pengenalan lanjutan). Berjalan sejajar Fase 6, tidak menghalangi 6.7.

## 3. Mulai dari sini: rencana 6.7a

Baca `docs/adr/0013-akses-vendor.md` utuh (19 baris keputusan, rencana skema, DA-13-1..15) lebih dulu. Ringkasan yang paling mengikat 6.7a:

- Tabel `work_sessions` dan `work_session_events`. Token `{KODE_TENANT_HURUF_BESAR}.{48 karakter}`, tampil sekali, disimpan SHA-256 di `CHAR(64)` `utf8mb4_bin` UNIQUE. Tanpa `token_expires_at` dan tanpa `last_activity_at` (ERD `docs/architecture/database-schema.mmd` ±baris 576-577 MASIH menyebut keduanya: koreksi di PR 6.7a).
- Tutup otomatis 60 hari sejak `first_work_at`, dihitung saat dibaca (tanpa penjadwal): `WorkSessionTiming`, scope builder `open()/expired()`. Alasan tutup: `petugas`, `otomatis`, `po_dibatalkan`, `dikirim`. Kirim (H06) menutup sesi; PO menjadi Dalam Pengerjaan saat vendor menekan Mulai pada aset pertama; tombol terbitkan ulang tautan; Mitra yang tak lagi Vendor hanya memblokir sesi BARU; PO Selesai/Ditutup dengan sesi terbuka menjawab "token tidak berlaku".
- Membuka/menutup/menerbitkan ulang butuh `vendor.work-session.open` DAN `maintenance.view`. Seed tetap 58 / 183.
- **WAJIB di 6.7a**: ganti binding sementara `PendingWorkSessionTerminator` (`AppServiceProvider`) dengan `WorkSessionTerminator` sungguhan yang mengunci sesi lewat KUNCI UTAMA sebagai anak PO di transaksi Batal, dan TULIS ULANG test D17 (ROADMAP G-288, G-307, G-309). `WorkSessionTerminatorGuardTest` memerah begitu tabel lahir. Urutan kunci Terbit/Batal ada di CLAUDE.md (aset X terurut -> Mitra S -> PO X -> baris PO X -> status S -> terminator/sesi TERAKHIR).
- Cookie/sesi/CSRF/middleware Portal (`routes/portal.php`, `Path=/portal`, tanpa grup `web`, fragmen `#TOKEN` dibuang sebelum `createInertiaApp`, pembatas 10/menit dan 50/jam per IP) adalah 6.7b, bukan 6.7a.
- Tanyakan ke pemilik hanya yang benar-benar terbuka: HEIC untuk foto vendor (6.8), konfirmasi Bendahara model pembayaran PO (G-196), opsi A/B nilai hibah (G-97, G-177).

Alur (CLAUDE.md): `arsitek-opus` menulis rencana + KATALOG TEST (tingkat A: review tengah + akhir) -> persetujuan pemilik -> issue -> branch -> `pengembang-sonnet` (tanpa commit/push) -> verifikasi sendiri (Pint, PHPStan, test terkait `--fail-on-warning`, test MySQL grup `mysql` karena ada penulis/kunci/migrasi) -> commit per path -> push -> PR -> CI -> merge hanya atas perintah eksplisit.

## 4. Utang dan catatan terbuka

- Flaky: `ImportConfirmConcurrencyTest m7` ("SplFileInfo::getType(): Lstat failed") gagal sekali di CI PR #258, lulus saat rerun; dicatat di ROADMAP.
- Frame FigCraft BELUM digambar untuk 6.5b, 6.6b, 6.6c, H.1 (MCP `figcraft-app` sering terputus; periksa dengan `ToolSearch figcraft`).
- Catatan Gate 5 (d): pembacaan `asset_loans` tanpa scope untuk "Tertahan" dibawa apa adanya. C19 tetap OPEN formal. Daftar utang lengkap: ROADMAP §6 "Utang yang masih terbuka".
- Aturan "hanya `TenantIdentitySeeder` yang menulis `tenants.address/phone/logo_path`" hanya dijaga lewat review.

## 5. Lingkungan dan jebakan

- **MySQL lokal (Laragon, 8.0.30) bisa mati sendiri**; gejala: semua halaman 500 `SQLSTATE[HY000] [2002]`. Nyalakan lewat Laragon, atau `C:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysqld.exe --defaults-file=...\my.ini`. Database pengembangan `inventory_yakobus`; test MySQL hanya `inventory_yakobus_test`.
- **Tunnel uji ponsel** (cloudflared Quick Tunnel): (1) `php artisan serve` hidup di 127.0.0.1:8000 dan MySQL hidup; (2) `npm run build`; (3) tambah sementara `$middleware->trustProxies(at: '*');` sesudah `encryptCookies` di `bootstrap/app.php`; (4) **pindahkan `public/hot` ke `public/hot.bak` DAN pastikan Vite dev (`npm run dev`/`composer dev`) tidak jalan**, karena Vite menulis ulang `hot` dan halaman lalu memuat aset dari `http://[::1]:5173` (kosong di ponsel); (5) `cloudflared tunnel --url http://127.0.0.1:8000 --no-autoupdate --logfile ...`; URL `*.trycloudflare.com` kadang tidak ter-resolve: matikan dan jalankan ulang untuk URL baru; periksa dengan PowerShell `Invoke-WebRequest` (curl Git Bash gagal SSL). Mati sendiri sekitar 2 jam. Pulihkan sesudah uji: `git checkout -- bootstrap/app.php`, `public/hot.bak` kembali ke `public/hot`, hentikan cloudflared. Akun dev `admin@paroki.test` / `password` lemah dan tunnel publik: peringatkan pemilik.
- `git push` butuh `http.sslBackend schannel` (sudah diset global). Commit/PR Inggris dengan trailer attribution; deskripsi PR diakhiri `🤖 Generated with [Claude Code](https://claude.com/claude-code)`.
- Opus tidak menjalankan test; angka test Sonnet diverifikasi ulang sendiri dan akhirnya oleh CI. Haiku tidak menulis test.
- Satu working tree untuk semua sesi (`docs/PARALLEL_SESSIONS.md`).

## 6. Prompt untuk sesi baru

> Lanjutkan proyek Sistem Inventaris Aset Paroki St. Yakobus. Baca `CLAUDE.md`, lalu `docs/handoff/2026-11-07-fase-6-7a-kickoff.md`, lalu `docs/adr/0013-akses-vendor.md`. Periksa `git fetch`, `git status`, `git log origin/main -5` dan pastikan `main` memuat merge PR #260 (`19e64f8`). Tugas: mulai rencana checkpoint 6.7a (backend sesi kerja vendor, tingkat A) dengan `arsitek-opus` lengkap dengan katalog test, termasuk penggantian `PendingWorkSessionTerminator` dan penulisan ulang test D17. Jangan membuat issue, branch, atau kode sebelum rencana saya setujui. Jangan commit/push/merge tanpa persetujuan eksplisit saya. Balas dalam bahasa Indonesia yang ringkas.
