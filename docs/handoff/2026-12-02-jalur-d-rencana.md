# Jalur D: rencana D.2 (#325) dan D.3 (#326)

Disusun `arsitek-opus` 2 Desember 2026; keputusan pemilik Q1-Q15 = "semua saran" (2 Desember 2026), Q9 = `noindex` saja. Dasar: [ADR-0015](../adr/0015-mariadb-produksi-hostinger.md), ROADMAP G-355. Rincian keputusan dicatat di ROADMAP G-356 (dikerjakan di PR D.2/D.3).

## Keputusan pemilik

| No | Keputusan |
| -- | --------- |
| Q1 | Dua perintah: `users:bootstrap-admin` dan `users:staging-accounts`, satu penulis inti `InitialAccountProvisioner` |
| Q2 | Akun latihan `must_change_password=false` (pengecualian K-4, hanya staging) |
| Q3 | Flag `INVENTORY_DEMO_ACCOUNTS` (config `inventory.demo_accounts.enabled`, bawaan false, hanya boolean asli `true`) + `APP_ENV` staging/local |
| Q4 | `public_html` staging diganti symlink ke `<DEPLOY_PATH>/current/public`; cadangan `index.php` penyambung |
| Q5 | Id rilis `<YYYYmmddHHMMSS>-<sha12>` |
| Q6 | Staging atomik, tanpa mode pemeliharaan; produksi (D.4) bersyarat |
| Q7 | Cadangan DB sebelum migrate bila `shared/.my.cnf` ada (staging peringatan; produksi gagal) |
| Q8 | `symfony/yaml` ke require-dev (uji workflow) |
| Q9 | `noindex` (header `X-Robots-Tag: noindex, nofollow` + `robots.txt` Disallow) hanya bila `APP_ENV` bukan production; tanpa sandi direktori |
| Q10 | Saklar variable repo `STAGING_DEPLOY_ENABLED` |
| Q11 | Simpan 5 rilis |
| Q12 | Admin dibuat di semua tenant aktif (bawaan) |
| Q13 | Penjaga runtime driver `mariadb` nanti; sekarang preflight |
| Q14 | `APP_NAME="Inventaris Aset Yakobus"` |
| Q15 | Surel staging = `log` |

Fakta server: HOME `/home/<PENGGUNA>`, PHP 8.4 `/opt/alt/php84/usr/bin/php` (CLI default SSH 8.2!), `DEPLOY_PATH=/home/<PENGGUNA>/apps/aset-staging` (MUTLAK), `DOCROOT_PATH=/home/<PENGGUNA>/domains/staging-aset.parokisaya.com/public_html`, environment GitHub `Staging` (S besar).

## D.2 (tingkat A)

### `users:bootstrap-admin {--email=} {--name=} {--tenant=*} {--password-stdin} {--allow-additional-admin}`

- Tenant bawaan semua tenant aktif; `--tenant` berulang; kode harus ada dan aktif, kalau tidak berhenti tanpa tulis.
- Sandi TIDAK PERNAH argumen/opsi CLI. Interaktif: `secret()` dua kali harus sama. `--password-stdin`: baris pertama STDIN, hanya buang `\n`/`\r\n`. Non-interaktif tanpa `--password-stdin` ditolak. Pembaca = kelas kecil `App\Support\Console\SecretInput` (bisa diganti di test).
- Sandi SELALU kuat apa pun `APP_ENV`: tambah `PasswordPolicy::strongRule()`; `rule()` = `isProduction() ? strongRule() : null`; `requirementLines()` tidak berubah. Pastikan di `vendor` bahwa kegagalan jaringan `uncompromised` dianggap lolos.
- Email trim + lowercase (maks 191), nama rapikan spasi (maks 150), aturan sama dengan `StoreUserRequest`. Email yang sudah ada (termasuk dihapus lunak) ditolak.
- Akun baru `is_active=true`, `must_change_password=true` (K-4).
- "Admin aktif ada" = `user_tenant_roles` role `admin` di tenant sasaran, pemilik `is_active=true`, belum dihapus lunak. Bila ada: exit 1 tanpa tulis, kecuali `--allow-additional-admin`.
- Satu `DB::transaction`; pernyataan pertama: baris `roles` kode `admin` dikunci eksklusif (id dibaca tanpa kunci, lalu `lockForUpdate()->find($id)` lewat kunci utama). Urutan: kunci role -> periksa Admin ada -> buat pengguna -> `TenantRoleAssignment::grant()` per tenant terurut kode. JANGAN menulis tabel role langsung (pola `DevUserSeeder` tidak boleh disalin; hanya preseden pengisian `granted_by`/`actor_id` = Admin itu sendiri). Catatan event: "Admin pertama, dibuat lewat users:bootstrap-admin."
- `grant()` sudah memanggil `AbilityResolver::flush()`; test membuktikannya.
- Tanpa `Log` berisi sandi; setiap parameter `password` diberi `#[SensitiveParameter]`; keluaran hanya email, kode tenant, role.

### `users:staging-accounts {--password-stdin} {--reset-passwords}`

- Gerbang ganda: `config('inventory.demo_accounts.enabled') === true` (env `INVENTORY_DEMO_ACCOUNTS`, bawaan false; `"1"`, `"yes"`, `"TRUE "` TIDAK dihitung; gunakan `filter_var` ketat atau `=== true` setelah cast `boolean` yang dijaga test T20) DAN `app()->environment(['staging','local'])` (`production` dan `testing` ditolak; test mengganti env ke `staging`).
- Sandi dari prompt/STDIN, divalidasi `Password::default()`.
- Domain `parokisaya.com` konstanta. Pemetaan (kode role dari `RoleSeeder`, tenant dari `TenantSeeder`):

| Email | Role | Tenant | Nama tampilan |
| ----- | ---- | ------ | ------------- |
| admin@ | admin | SY, JP, AG | Admin (Latihan) |
| inventaris@ | inventaris | SY | Petugas Inventaris (Latihan) |
| sarpras@ | sarpras | SY | Sie Sarpras (Latihan) |
| bendahara@ | bendahara | SY | Bendahara (Latihan) |
| sekretariat@ | sekretariat | SY | Sekretariat (Latihan) |
| romo@ | romo | SY | Romo (Latihan) |
| auditor@ | auditor | SY | Auditor (Latihan) |

- `must_change_password=false`, `is_active=true`. Pelaku semua `grant` = admin latihan (memberi dirinya sendiri).
- Dijalankan ulang: ketujuh ada dan cocok -> tanpa tulis, exit 0; sebagian belum ada -> yang kurang dibuat; ada tetapi role/tenant beda -> exit 1 tanpa tulis. `--reset-passwords`: hanya ganti hash ketujuh email, set `is_active=true`, `must_change_password=false`; role tidak disentuh.
- Satu transaksi, kunci role `admin` sebagai pernyataan pertama. Akun lain tak pernah disentuh.

### Katalog test D.2 (Pest, SQLite, `RefreshDatabase` + seed tenant/role/permission, kecuali T17)

| No | Data awal | Tindakan | Hasil konkret | Dicegah | Hindari lulus palsu |
| -- | --------- | -------- | ------------- | ------- | ------------------- |
| T1 | seed tanpa pengguna | bootstrap interaktif, sandi kuat 2x | exit 0; users=1 (`must_change_password=true`, `is_active=true`, `Hash::check` benar); `user_tenant_roles`=3 (SY,JP,AG, admin, `granted_by`=diri); events=3 `granted`, `actor_id`=diri; di konteks SY `can('user-role.manage')` true | role tak terpasang/izin tak terbaca | cek izin lewat Gate, bukan query manual |
| T2 | sama | `--tenant=SY` | tepat 1 baris role, SY | tenant tak diminta ikut | - |
| T3 | admin aktif di SY (lewat `grant`) | bootstrap tanpa flag | exit 1; jumlah users, role, events sama dengan sebelum; pesan menyebut "SY" | admin ganda diam-diam | hitung SEMUA tabel |
| T4 | admin SY nonaktif; varian: admin dihapus lunak | bootstrap | exit 0 | pemulihan terhalang admin mati | - |
| T5 | admin aktif | `--allow-additional-admin` | exit 0; 2 admin di SY | - | - |
| T6 | email ada (aktif; varian dihapus lunak) | bootstrap email itu | exit 1; hash akun lama TIDAK berubah | sandi orang tertimpa | bandingkan hash sebelum/sesudah |
| T7 | - | dua sandi berbeda | exit 1; 0 users | - | - |
| T8 | `APP_ENV=testing` | sandi lemah `password123` | exit 1; 0 users; keluaran memuat teks syarat, TIDAK memuat sandi | aturan kuat bergantung env | env WAJIB testing |
| T9 | `Http::fake` HIBP berisi akhiran sandi; `preventStrayRequests` | sandi kuat tetapi bocor | exit 1; tepat 1 permintaan ke `api.pwnedpasswords.com/range/XXXXX` (5 heksa); URL tanpa sandi/SHA penuh | - | - |
| T10 | - | `--no-interaction` tanpa `--password-stdin` | exit 1, tanpa prompt, 0 users | menggantung di CI/SSH | - |
| T11 | `SecretInput` palsu `"Kuat!Sandi-2026\n"`; varian `\r\n` | `--password-stdin` | exit 0; `Hash::check` dengan sandi TANPA akhiran baris | akhiran baris jadi bagian sandi | - |
| T12 | - | baca definisi perintah; jalankan `--password=x` | tak ada opsi/argumen berisi "pass" selain `password-stdin` (`VALUE_NONE`); `--password` = galat Symfony, 0 users | sandi lewat argumen CLI | - |
| T13 | `Log::spy`; sandi unik | jalur sukses DAN gagal validasi | sandi tak ada di keluaran, argumen log, `getMessage()`, kolom `note` | kebocoran ke log | sandi unik agar assert bermakna |
| T14 | `TenantRoleAssignment` subkelas yang melempar di JP | bootstrap | exit 1; users=0, role=0, events=0 | akun setengah jadi | - |
| T15 | kode tenant `XX`; varian tenant nonaktif | `--tenant=` | exit 1, tanpa tulis | - | - |
| T16 | `AbilityResolver` dibungkus spy | bootstrap | `flush()` terpanggil 3x | izin basi | - |
| T17 (grup `mysql`, juga job MariaDB) | tanpa admin | 2 pekerja `RunsConcurrentWorker`, email beda, tanpa flag | tepat 1 exit 0 dan 1 exit 1 ("Admin sudah ada"); admin=1 per tenant | balapan dua operator | penjaga dilepas = kunci role; bukti merah: keduanya lolos; pakai `waitUntilBlocked` |
| T18 | env staging, flag false | `users:staging-accounts` | exit 1, 0 users | akun latihan tanpa izin | - |
| T19 | flag true, env production; varian testing | sama | exit 1, 0 users | akun latihan di produksi | - |
| T20 | `INVENTORY_DEMO_ACCOUNTS="1"`,`"yes"`,`"TRUE "` | muat ulang config | config bukan `true`; perintah exit 1 | salah tafsir boolean | - |
| T21 | env staging + flag true | sandi 8+ karakter | exit 0; tepat 7 email (himpunan persis); role per tabel; `user_tenant_roles`=9; events=9; `must_change_password=false`; `can()` satu kapabilitas khas tiap role di SY | pemetaan salah | bandingkan himpunan |
| T22 | sesudah T21 | ulang | exit 0; jumlah semua tabel tetap | duplikasi | - |
| T23 | `romo@` ada role auditor | jalankan | exit 1; tanpa tulis | role ditimpa | - |
| T24 | 7 akun + 1 pengguna lain | `--reset-passwords` | hanya 7 hash berubah; hash lain tetap | reset melebar | - |
| T25 | env staging | sandi 7 karakter | exit 1 | - | - |
| T26 | - | seperti T13 untuk `staging-accounts` | sandi tak ada di keluaran/log | - | - |
| T27 | env production | `PasswordPolicy::rule()` lawan `strongRule()` | batasan sama (min 12, mixedCase, letters, numbers, symbols, uncompromised); `requirementLines()` tak berubah | refaktor menggeser aturan produksi | - |

Setiap test dibuktikan merah lewat mutasi lokal (tidak di-commit, dicatat di PR; `-d opcache.enable_cli=0`).

## D.3 (tingkat A; PR kedua, setelah D.2 merge)

### Berkas

`.github/workflows/deploy.yml`; `scripts/deploy/build-package.sh`; `scripts/deploy/remote.sh` (`prepare | activate | rollback | cleanup`); `app/Console/Commands/DeployPreflight.php` (`deploy:preflight`), `App\Support\Deploy\PreflightEvaluator` (murni), `DatabaseServerProbe` (bisa diganti di test); `docs/deploy/env.staging.example`, `docs/deploy/runbook-staging.md`; `tests/Feature/Deploy/{DeployWorkflowGuardTest,DeployPreflightTest,RemoteDeployScriptTest,BuildPackageScriptTest}.php` + `tests/Fixtures/Workflows/invalid/*.yml`; `tests.yml` tambah `shellcheck scripts/deploy/*.sh`; `composer.json` require-dev `symfony/yaml`; noindex (Q9).

### Workflow

`on: workflow_run (workflows: [tests], types: [completed], branches: [main])`; `permissions: {}`. Job `build` (tanpa environment/secrets, `contents: read`), `if`: `vars.STAGING_DEPLOY_ENABLED == 'true'` dan `conclusion == 'success'` dan `workflow_run.event == 'push'` dan `head_branch == 'main'` dan `head_repository.full_name == github.repository`. Checkout `workflow_run.head_sha` dengan `persist-credentials: false`; PHP 8.4 + Node 22 (action diikat SHA); `composer install --no-dev --optimize-autoloader`; `npm ci && npm run build`; `build-package.sh` -> tar + sha256; verifikasi isi tar (tanpa `.env*`, `tests/`, `node_modules/`, `.git`); upload-artifact `retention-days: 1`. Job `deploy` (`needs: build`, `environment: {name: Staging, url: ${{ vars.APP_URL }}}`, `concurrency: {group: deploy-staging, cancel-in-progress: false}`): unduh + cek sha256, kunci SSH `umask 077` dari env (BUKAN `${{ }}` di `run`), `ssh -o BatchMode=yes -o StrictHostKeyChecking=yes -o UserKnownHostsFile=... -o IdentitiesOnly=yes -p "$SSH_PORT"`, scp tar + `remote.sh` ke `$DEPLOY_PATH/incoming/`, `remote.sh prepare`, `activate`, cek kesehatan dari runner (`$APP_URL/up` dan `/login` = 200, 12 x 10 detik), gagal -> `rollback` dan job merah, `if: always()` -> `cleanup` + hapus kunci. Tidak ada `${{` di `run:`; tidak pernah `echo` DEPLOY_PATH.

### Skrip server

`set -euo pipefail`, `umask 027`, tanpa `set -x`. Regex: id rilis `^[0-9]{14}-[0-9a-f]{12}$`; `DEPLOY_PATH` `^/home/[a-z0-9]+/apps/[a-z0-9-]+$`, diawali `$HOME/` sesudah `realpath -m`, tanpa `..`; `PHP_BIN` executable dengan `PHP_VERSION_ID >= 80400`.

- `prepare`: `shared/.env` wajib ada, izin tidak lebih longgar dari 640; `mkdir -p` `releases`, `incoming`, `backups`, `shared/storage/{app/public,app/private,framework/{cache/data,sessions,views},logs}`; ekstrak ke `releases/<id>.tmp` lalu `mv` (gagal bila sudah ada); tautan `.env` -> shared, `storage` -> shared (`bootstrap/cache` per rilis); `deploy:preflight --expect-env=staging --expect-url="$APP_URL"` (gagal = berhenti sebelum migrasi); `optimize`; cadangan `mariadb-dump`/`mysqldump` bila `shared/.my.cnf` (600) ada (`--single-transaction --quick --no-tablespaces`, gzip ke `backups/<id>.sql.gz` chmod 600, simpan 7); `migrate --force`; `storage:link`.
- `activate`: periksa `readlink "$DOCROOT_PATH"` == `$DEPLOY_PATH/current/public` (BERBEDA = gagal dengan pesan jelas SEBELUM `current` diganti; docroot tidak pernah diubah otomatis); `ln -s releases/<id> current.next && mv -Tf current.next current`; catat `shared/previous_release`.
- `rollback`: kembali ke `previous_release` atomik; tanpa itu exit 1. Migrasi tidak digulung balik.
- `cleanup`: simpan 5 rilis; jangan hapus target `current`/`previous_release`; hapus tar `incoming` dan `*.tmp`.

### `deploy:preflight` (gagal = exit 1)

1. `database.default` = `mysql` dan driver `mysql` (driver `mariadb` ditolak). 2. `version()`: MariaDB `^11\.8\.`, MySQL `^8\.4\.`. 3. MariaDB: `@@session.innodb_snapshot_isolation = 0` (global dicetak saja). 4. `@@innodb_default_row_format = dynamic`. 5. `@@transaction_isolation = REPEATABLE-READ`. 6. `APP_KEY` tidak kosong, `APP_DEBUG=false`, `APP_ENV` = `--expect-env`, `config('app.url')` = `--expect-url`. 7. `inventory.demo_accounts.enabled` harus false bila `APP_ENV=production`. 8. PHP CLI >= 8.4; ekstensi `pdo_mysql`, `exif`, `fileinfo`, `mbstring`, `gd` (JPEG/PNG/WebP). 9. `inertia.ssr.enabled` false. Hanya dicetak: PAD_ATTRIBUTE kolasi `utf8mb4_0900_ai_ci`. Keluaran hanya OK/GAGAL per butir, tak pernah sandi DB atau `APP_KEY`; tidak butuh tabel.

### Test

Preflight P1-P12: P1 driver `mariadb` GAGAL; P2 MariaDB 11.4.5 GAGAL; P3 MariaDB 11.8.9 sesi 0/dynamic/RR lulus; P4 sesi 1 GAGAL; P5 MySQL 8.4 lulus (butir 3 dilewati); P6 MySQL 8.0 GAGAL; P7 `compact` GAGAL; P8 READ-COMMITTED GAGAL; P9 `APP_DEBUG=true`/`APP_KEY` kosong/env beda/URL beda masing-masing GAGAL di butir tepat; P10 production + demo menyala GAGAL; P11 sandi DB dan `APP_KEY` unik tak ada di keluaran; P12 (grup `mysql`, probe sungguhan, job MySQL dan MariaDB) exit 0 di keduanya, bukti merah: mutasi hapus init command -> job MariaDB merah.

Penjaga workflow W1-W11 (`DeployWorkflowGuardTest`, parse YAML, tiap butir punya fixture salah di `tests/Fixtures/Workflows/invalid/` yang WAJIB tertangkap): W1 `on` hanya `workflow_run` (`workflows=[tests]`, `types=[completed]`, `branches=[main]`; tanpa `pull_request_target`/`pull_request`/`push`/`workflow_dispatch`; periksa cara Symfony Yaml membaca kunci `on`); W2 setiap `uses:` di SEMUA workflow = `pemilik/repo@<40 heksa>`; W3 `permissions` atas `{}` dan tak ada `write`; W4 `if` build memuat lima syarat; W5 hanya job `deploy` punya `environment: Staging` (literal persis) dan menyebut `secrets.*`; W6 tak ada `${{` di `run:`; W7 checkout `head_sha` + `persist-credentials: false`; W8 `StrictHostKeyChecking=yes`, tanpa `ssh-keyscan`/`StrictHostKeyChecking=no`; W9 `concurrency.group` + `cancel-in-progress: false`; W10 di workflow, `scripts/deploy/*`, `docs/deploy/*` tak ada `-----BEGIN`, `ssh-ed25519 AAAA`, `base64:` setelah `APP_KEY=`, alamat IP, `u[0-9]{9}`, `set -x`; W11 ada langkah verifikasi isi tar dan `retention-days` <= 3.

Skrip S1-S15 (bash, `HOME` sementara, `PHP_BIN` palsu mencatat argumen, `mariadb-dump` palsu): S1 urutan PHP persis `deploy:preflight`, `optimize`, `migrate --force`, `storage:link`; S2 tanpa `shared/.env` gagal, `migrate` tak terpanggil, tak ada `releases/<id>`; S3 `.env` 644 gagal sebelum preflight; S4 preflight gagal -> tanpa migrate, `current` tetap; S5 migrate gagal -> `current` tetap; S6 `activate` -> `current` baru, `previous_release` lama, `readlink` tak pernah kosong; S7 `rollback` (tanpa previous exit != 0); S8 `cleanup` 7 rilis -> 5, `current`/`previous` selalu ada; S9 id jahat (`../x`, `;rm`) ditolak; S10 `.my.cnf` ada -> `backups/<id>.sql.gz` chmod 600 SEBELUM `migrate`; S11 id rilis sudah ada exit != 0; S12 `build-package.sh` atas fixture berisi `.env`, `.env.production`, `tests/`, `node_modules/`, `storage/logs/x.log`, `bootstrap/cache/config.php` -> isi tar = daftar izin persis (`app bootstrap(app.php, providers.php, cache/.gitignore) config database lang public resources routes vendor artisan composer.json composer.lock`); S13 `DOCROOT_PATH` folder biasa -> `activate` gagal, `current` tak berubah; S14 tautan ke tempat lain -> sama; S15 tautan benar -> lulus. Bukti merah per butir lewat mutasi.

### Noindex (Q9)

Header `X-Robots-Tag: noindex, nofollow` dan `robots.txt` `Disallow: /` hanya bila `APP_ENV` bukan `production`; test: respons staging memuat header, production tidak.

### Templat `.env` dan runbook

`docs/deploy/env.staging.example` (tanpa rahasia): `APP_NAME="Inventaris Aset Yakobus"`, `APP_ENV=staging`, `APP_KEY=` (dibangkitkan di server), `APP_DEBUG=false`, `APP_URL`, locale `id`, `LOG_CHANNEL=daily`, `LOG_LEVEL=info`; blok DB dengan komentar "WAJIB mysql, bukan mariadb (ADR-0015)"; `SESSION_DRIVER=database`, `SESSION_SECURE_COOKIE=true`, `PORTAL_SECURE_COOKIE=true`, `CACHE_STORE=database`, `QUEUE_CONNECTION=sync`, `MAIL_MAILER=log`, sumber data seperti `.env.example`, `GEMINI_API_KEY=` kosong, `GIFT_VALUATION_POLICY=original_cost`, `INERTIA_SSR_ENABLED=false`, `INVENTORY_DEMO_ACCOUNTS=true`; tanpa `DEV_ADMIN_*`.

Runbook `docs/deploy/runbook-staging.md`: (1) hPanel (subdomain + SSL, database + pengguna khusus staging, PHP web 8.4 terpisah dari CLI, kunci SSH deploy); (2) server (`shared`, `.env` chmod 600, `APP_KEY` dengan biner 8.4, `.my.cnf` opsional); (3) langkah symlink docroot: pastikan SSL aktif; `mv public_html public_html.hostinger-asli`; uji dengan halaman contoh `~/apps/uji-docroot` (HTML + `v.php` versi PHP web 8.4.x); `ln -sfn <DEPLOY_PATH>/current/public public_html` (tautan boleh menggantung sampai deploy pertama); `rm -r` folder uji; pembatalan dengan `unlink` (JANGAN `rm -rf public_html/`); bila LiteSpeed menolak symlink -> opsi B (`index.php` penyambung); (4) `known_hosts` bentuk `[host]:65002 ssh-ed25519 ...`; (5) GitHub: environment `Staging` (secrets `SSH_HOST`, `SSH_PORT`, `SSH_USER`, `SSH_PRIVATE_KEY`, `SSH_KNOWN_HOSTS`, `DEPLOY_PATH`, `DOCROOT_PATH`; variables `APP_URL`, `PHP_BIN`; cabang deploy `main`; DIUBAH 2 Desember 2026 sesudah review Opus (M1): `DEPLOY_PATH` dan `DOCROOT_PATH` semula variable, kini SECRET karena GitHub mencetak nilai variable di kepala log langkah dan log repo publik), variable repo `STAGING_DEPLOY_ENABLED=true` PALING AKHIR; (6) deploy pertama lalu `artisan db:seed --force` dan `read -s PW; printf '%s\n' "$PW" | "$PHP_BIN" artisan users:staging-accounts --password-stdin; unset PW`; (7) daftar periksa verifikasi (preflight, login tiap role, unggah foto, Portal Vendor di ponsel); (8) rollback manual (kode saja, skema tak mundur); (9) larangan: `migrate:fresh`, edit berkas di `current`, `DevUserSeeder`, sandi di `.env`.

## Dokumen yang diubah di PR yang sama

ROADMAP: G-356 (keputusan Q1-Q15, penyimpangan dari §17 dan K-4 khusus staging), catatan §17 butir 12.5/12.8 merujuk ADR-0015, utang §6 (R1, R2, R7, H1-H5, penjaga runtime driver `mariadb`). CLAUDE.md: konvensi (penulis tunggal akun awal, gerbang akun latihan, aturan workflow: tanpa `${{` di `run`, SHA, filter `workflow_run`, preflight) dan paragraf status. `docs/deploy/*`. ADR-0015 TIDAK diubah.

## Risiko

R1 satu akun SSH untuk staging dan produksi (tak bisa dipisah di hosting bersama); R2 cache jalur PHP ~2 menit sesudah pergantian; R3 rollback hanya kode (migrasi "tambah dulu, hapus belakangan"); R4 DDL MariaDB tidak transaksional (cadangan = pemulihan); R5 filter fork salah tulis = secrets bocor (W4 + fixture); R6 workflow baru hidup sesudah merge (saklar); R7 PHP web bisa beda dari CLI (verifikasi manual runbook); R8 sandi latihan lemah sudah dipublikasikan sementara staging terbuka (data staging harus selalu data contoh); R9 `APP_ENV=staging` tidak menjalankan cabang khusus produksi; R10 kuota inode/disk; R11 re-run run lama mendeploy kode lama di atas skema lebih baru; H1 hPanel membuat ulang `public_html`; H2 perpanjangan SSL lewat symlink belum pasti (catat tanggal kedaluwarsa); H3 `rm -rf` pada tautan; H4 folder `public_html.hostinger-asli` dibiarkan; H5 LiteSpeed menolak symlink -> opsi B.
