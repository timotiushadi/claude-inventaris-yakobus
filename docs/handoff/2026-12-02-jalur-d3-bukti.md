# Bukti checkpoint D.3: deploy otomatis ke staging (jalur D)

2 Desember 2026, issue #326, branch `feat/326-staging-deploy-workflow` (dari `main` 165b63c, sesudah D.2 dimerge PR #327), tingkat A. Rencana: `docs/handoff/2026-12-02-jalur-d-rencana.md` (bagian D.3, P1-P12, W1-W11, S1-S15). Keputusan dan batas: ROADMAP G-357 (di atas G-355 dan G-356; ADR-0015 TIDAK diubah).

Tanpa migrasi, tanpa kapabilitas baru (seed tetap 58 / 183), tanpa perubahan klien. Satu-satunya perubahan dependensi: `symfony/yaml` ke require-dev (`^7.4`; `composer.lock` hanya berubah content-hash karena 7.4.17 sudah terkunci).

**Sesudah review akhir Opus (2 Desember 2026; 0 BLOCKER, 4 MAJOR M1-M4, minor, NIT):** semua MAJOR diperbaiki di branch yang sama (bagian 5, deviasi 14-21; mutasi baru di bagian 4, kelompok SD, BD, WD, GM-W16..18, GM-msg, DM, FM). Ringkas: (M1) `DEPLOY_PATH` dan `DOCROOT_PATH` jadi SECRET environment `Staging`, aturan baru W16 melarang `vars.*` untuk jalur server dan kredensial di workflow mana pun; (M2) langkah pertama job `deploy` (`freshness`) membandingkan `head_sha` dengan `git ls-remote ... refs/heads/main`, aturan baru W17, perilaku dijalankan sungguhan oleh `FreshnessStepTest`; (M3) nama pengguna hosting dihapus dari `docs/handoff/2026-12-02-jalur-d-rencana.md`, pemindai W10 meluas ke `docs/**`, `CLAUDE.md`, `README.md`; (M4) `/build/manifest.json` masuk pemeriksaan kesehatan dan berkas wajib paket (aturan baru W18), runbook bagian 3 menguji berkas statis berizin 640/750. Minor: docroot diperiksa di awal `prepare`, rollback gagal pada deploy pertama dijelaskan di runbook, `.my.cnf` dengan `read -r -s`, fixture memuat `# Diharapkan:` dan test mengasersinya, satu cara membuat `APP_KEY`.

## 1. Berkas

| Berkas | Isi |
|---|---|
| `.github/workflows/deploy.yml` | Workflow `deploy-staging`: `workflow_run` dari `tests`, job `build` (tanpa rahasia) dan `deploy` (environment `Staging`) |
| `.github/workflows/tests.yml` | Langkah `shellcheck scripts/deploy/*.sh` di job `ci` |
| `scripts/deploy/remote.sh` | Skrip server `prepare`, `activate`, `rollback`, `cleanup` |
| `scripts/deploy/build-package.sh` | `build` (daftar izin) dan `verify` paket rilis |
| `app/Console/Commands/DeployPreflight.php` | `deploy:preflight --expect-env --expect-url` |
| `app/Support/Deploy/{PreflightEvaluator,PreflightInput,PreflightCheck,PreflightStatus,DatabaseServerProbe,ServerFacts,PhpRuntime,SearchIndexing}.php` | Evaluator murni, pembaca server dan PHP yang dapat diganti di test, sumber tunggal `noindex` |
| `app/Http/Middleware/NoIndexOutsideProduction.php`, `app/Http/Controllers/RobotsController.php`, `bootstrap/app.php`, `public/robots.txt` (DIHAPUS) | Q9: header `X-Robots-Tag` global, `/robots.txt` dinamis tanpa sesi |
| `docs/deploy/env.staging.example`, `docs/deploy/runbook-staging.md` | Templat `.env` tanpa rahasia dan runbook (hPanel, server, symlink docroot, `known_hosts`, GitHub, seed, akun latihan, verifikasi, rollback, larangan) |
| `composer.json`, `composer.lock` | `symfony/yaml` `^7.4` ke require-dev (lock: hanya content-hash) |
| `tests/Feature/Portal/PortalResponseHeadersTest.php` | Satu test lama (B4) disesuaikan dengan header global `noindex` (lihat deviasi 12) |
| `vite.config.ts` | `fmt.ignorePatterns` + `tests/Fixtures/Workflows/**` (tanpa ini `npm run check` gagal pada fixture YAML; sama dengan `.github/**`) |
| `docs/handoff/2026-12-02-jalur-d-rencana.md` | Nama pengguna hosting diganti `/home/<PENGGUNA>` (M3); catatan jalur server sebagai secret |
| `tests/Feature/Deploy/DeployPreflightTest.php`, `DeployPreflightMySqlTest.php` | P1-P11 (+ P13-P19) dan P12 (grup `mysql`, juga job MariaDB) |
| `tests/Feature/Deploy/DeployWorkflowGuardTest.php`, `tests/Support/WorkflowGuard.php`, `tests/Fixtures/Workflows/invalid/*.yml` | W1-W13, W16-W18 (+ W14, W15), pemindai dokumen publik (W10d, W10e), tes W16c/W16d (konteks `vars`) dan W17b (penangan sesudah `||` pada `git ls-remote`), 45 fixture salah yang WAJIB tertangkap dengan potongan pesan dari baris `# Diharapkan:` |
| `tests/Feature/Deploy/FreshnessStepTest.php` | F1-F7: skrip langkah `freshness` dari `deploy.yml` dijalankan dengan bash sungguhan dan `git` palsu |
| `tests/Feature/Deploy/RemoteDeployScriptTest.php`, `BuildPackageScriptTest.php`, `tests/Support/DeploySandbox.php` | S1-S11, S13-S15 (+ e1-e8) dan S12 dengan bash sungguhan, `PHP_BIN` palsu, `mariadb-dump` palsu, pembungkus `ln`/`mv`/`rm` |
| `tests/Feature/Deploy/NoIndexTest.php` | N1-N10 |
| `tests/Concerns/RunsDeployPreflight.php`, `tests/Support/{FakeServerProbe,FakePhpRuntime}.php` | Perkakas test preflight |
| `docs/ROADMAP.md` (G-357, §6 utang D.3, catatan §17 12.5 dan 12.8), `CLAUDE.md` (konvensi, peta dokumen, status) | Keputusan, deviasi, utang, konvensi |

## 2. Angka pemeriksaan

Dijalankan 2 Desember 2026 di PC pemilik (Windows, PHP 8.3, Node 22), sesudah branch dipindah ke atas `main` 165b63c; satu run test pada satu waktu.

| Pemeriksaan | Hasil |
|---|---|
| `vendor/bin/pint --test` | `{"tool":"pint","result":"passed"}` |
| `vendor/bin/phpstan analyse` | `{"tool":"phpstan","result":"passed","errors":0}` |
| `php -d opcache.enable_cli=0 artisan test --compact --fail-on-warning tests/Feature/Portal/PortalResponseHeadersTest.php tests/Feature/Deploy` | (sesudah tiga perbaikan kecil terakhir, 2 Desember 2026) 233 test: 212 lulus, 21 dilewati (izin POSIX di Windows dan P12), 1527 assertion, 174 detik; sesudah review MAJOR: 203 test, 182 lulus, 1475 assertion; putaran pertama: 160 test, 142 lulus, 18 dilewati, 1115 assertion |
| `php -d opcache.enable_cli=0 artisan test --compact --fail-on-warning` (seluruh suite) | (sesudah review MAJOR, SEBELUM tiga perbaikan kecil terakhir; sesudahnya hanya `tests/Feature/Deploy`, fixture, runbook, dan dokumen yang berubah, dan itu dijalankan terpisah di baris atas) `"tests":3982,"passed":3726,"assertions":35348,"skipped":256`, exit 0, 468 detik, 0 gagal; putaran pertama: `"tests":3939,"passed":3686,"assertions":34988,"skipped":253` |
| `npm run check` (sesudah review Opus; 41 fixture YAML diabaikan formatter lewat `vite.config.ts`) | 449 berkas terformat, 0 peringatan lint di 436 berkas |
| `DB_CONNECTION=mysql DB_DATABASE=inventory_yakobus_test php artisan test --compact --fail-on-warning --group=mysql --filter=DeployPreflightMySqlTest` (P12, MySQL 8.0.30 lokal) | 1 test lulus, 7 assertion |
| P12 terhadap MariaDB 11.8.10 (Docker) | lulus pada sesi sebelumnya (8 assertion); Docker tidak berjalan saat sesi lanjutan, jadi TIDAK dijalankan ulang; job `concurrency (MariaDB 11.8)` di CI adalah pemeriksa independen |
| `npm run check` | 449 berkas terformat, 0 peringatan lint di 436 berkas |
| `npm run types:check` (`tsc --noEmit`) | bersih |
| `npm run test` (vitest) | 144 berkas, 1461 test lulus |
| `npm run build` | exit 0, `built in 13.21s` |
| `php artisan migrate:fresh --seed` (SQLite `:memory:` lewat env, TIDAK menyentuh basis data pengembangan) | selesai tanpa galat (tanpa migrasi dan tanpa seeder baru; seed tetap 58 / 183) |
| `composer ci:check` | tidak dijalankan sebagai satu perintah; komponennya (`npm run check`, `types:check`, `config:clear`, `lint:check`, phpstan, test) dijalankan terpisah di atas |
| `shellcheck scripts/deploy/*.sh` | tidak terpasang di PC pemilik; dijalankan lewat Docker `koalaman/shellcheck` pada sesi sebelumnya (bersih, lihat bagian 3); CI menjalankannya di job `ci` |

## 3. Verifikasi tambahan di luar test

Workflow belum pernah berjalan di GitHub (environment, rahasia, dan saklar belum ada). Yang sudah dibuktikan di luar test PHP:

| Pemeriksaan | Hasil |
|---|---|
| `actionlint` (`rhysd/actionlint`, Docker) atas `deploy.yml` dan `tests.yml` | 0 galat |
| `shellcheck` 0.11.0 (`koalaman/shellcheck`, Docker) atas `remote.sh` dan `build-package.sh` | bersih (sempat SC2318 pada `local` ganda, diperbaiki) |
| `shellcheck` atas ke-13 blok `run:` `deploy.yml` (diekstrak, SC2154 dikecualikan karena variabel datang dari `env:`) | bersih (sempat SC2164 pada `cd dist`, diperbaiki dengan `|| exit 1`) |
| Uji ujung-ke-ujung langkah workflow `Upload, prepare, activate, and check health` di kontainer `php:8.4-cli`, dengan `ssh`, `scp`, `curl`, `sleep` PALSU yang menjalankan perintah lokal, paket sungguhan dari `build-package.sh`, dan `PHP_BIN` palsu | Jalur sukses: paket terunggah, `prepare` (urutan artisan benar di folder rilis), `activate`, kedua URL sehat, `current` benar, `cleanup` membuang paket dan menyisakan `remote.sh`. Jalur gagal: kesehatan 503 selama 12 percobaan -> `::error::`, `rollback` ke rilis pertama, `previous_release` dihapus, langkah exit 1 |
| Pemasangan `composer install --no-dev --optimize-autoloader` atas salinan paket + `artisan package:discover`, `optimize` (config, events, routes, views semua DONE), `route:list`, `deploy:preflight` di kontainer `php:8.4-cli` | Aplikasi boot tanpa paket dev; rute `robots.txt` (kontroler) ikut ter-cache; `view:cache` hanya jalan bila `storage/framework/views` sudah ada (karena itu `prepare` membuat `shared/storage/...` dan menautkannya SEBELUM `optimize`) |
| `php artisan route:cache` di PC pemilik | berhasil (tidak ada closure rute) |
| P12 terhadap MariaDB 11.8.10 di Docker (PHP 8.3 host) dan MySQL 8.0.30 lokal | lulus di keduanya (8 dan 7 assertion); di MariaDB butir 3 `sesi=0` terbaca lewat koneksi aplikasi |
| Seluruh `tests/Feature/Deploy` di kontainer Linux `php:8.4-cli` (izin POSIX nyata) | 142 lulus, 1 dilewati (P12), 969 assertion, 31 detik |
| Seluruh `tests/Feature/Deploy` di Windows (Git Bash) | 125 lulus, 18 dilewati (test izin POSIX dan P12), 872 assertion, 134 detik (putaran pertama; angka sesudah review di bagian 2) |
| Sesudah review Opus (2 Desember 2026): `actionlint` (`rhysd/actionlint`, Docker) atas `deploy.yml` dan `tests.yml` | exit 0, tanpa keluaran |
| Sesudah review Opus: `shellcheck` (`koalaman/shellcheck:stable`, Docker) atas `scripts/deploy/remote.sh` dan `build-package.sh` | exit 0, tanpa keluaran |
| Sesudah review Opus: seluruh `tests/Feature/Deploy` di kontainer Linux `php:8.4-cli` | 186 lulus, 1 dilewati (P12), 1362 assertion, 36 detik |
| Sesudah tiga perbaikan kecil terakhir: `tests/Feature/Deploy` di kontainer Linux `php:8.4-cli`; `actionlint`; `npm run check` | 216 lulus, 1 dilewati (P12), 1414 assertion, 41 detik; `actionlint` exit 0; 449 berkas terformat, 0 peringatan lint |

## 4. Bukti merah (mutasi lokal)

Tiap mutasi diterapkan pada berkas produksi di worktree oleh penjalan sementara (`storage/framework/testing/mut/`, diabaikan git), test terkait dijalankan, berkas dipulihkan dan hash-nya diperiksa (`sha1`) sebelum mutasi berikutnya. Test skrip bash dijalankan di kontainer Linux `php:8.4-cli` (izin berkas POSIX ada), test PHP di PHP 8.3 PC pemilik dengan `php -d opcache.enable_cli=0`, P12 terhadap MariaDB 11.8.10 di Docker. "merah" = sedikitnya satu test gagal; daftar di kolom terakhir adalah nomor test yang gagal.

Total 200 mutasi (134 pada putaran pertama, 50 sesudah review Opus, 16 sesudah tiga perbaikan kecil terakhir; ringkasannya ada di bawah tabel); SEMUA merah kecuali satu mutan setara yang dicatat di bawah tabel (FM1a). Pada putaran pertama empat mutasi lolos hijau: SM32, SM33, PM1b, PM19 (test e6, e1b, P13 diperkuat dan P1c ditambah, lalu keempatnya merah); pada putaran kedua satu: GM-W16-comment (test w16b ditambah, lalu merah). Kelompok putaran kedua: SD = `remote.sh` (docroot di `prepare`), BD = `build-package.sh` (manifest), WD = `deploy.yml` (aturan W16, W17, W18), GM-W16/17/18 dan GM-msg-Wn = `WorkflowGuard` (aturan selalu lulus; pesan diganti tanpa mematikan aturan), DM = pemindai dokumen publik, FM = skrip langkah `freshness`. Kelompok putaran pertama: SM = `remote.sh`, BM = `build-package.sh`, PM = `PreflightEvaluator` dan `DeployPreflight`, NM = noindex, WM = `deploy.yml` (kolom test menyebut aturan W yang menyala), GM-Wn = fungsi aturan `WorkflowGuard` dibuat selalu lulus (fixture salah W-n harus tertangkap). Beberapa BM menggabungkan pelonggaran daftar izin dan verifikasi karena keduanya saling menjaga.

| ID | Mutasi | Test yang merah |
| -- | ------ | --------------- |
| SM1 | migrate sebelum optimize | s1, s10, s10c, s10d, s10e |
| SM10a | rollback tanpa pemeriksaan penanda ada | s7b, e8 |
| SM10b | rollback tanpa validasi id penanda | s7c |
| SM10c | rollback tidak menghapus penanda | s7 |
| SM10d | rollback ke rilis yang sama lolos | s7c |
| SM10e | rollback tanpa pemeriksaan target ada | s7c |
| SM11a | cleanup simpan 7 bukan 5 | s8 |
| SM11b | cleanup tidak melindungi current/previous | s8b |
| SM11c | cleanup tidak membuang paket incoming | s8c |
| SM11d | cleanup tidak membuang *.tmp | s8c |
| SM11e | cleanup membuang remote.sh juga | s8c |
| SM11f | cleanup menghitung folder non-rilis | s8 |
| SM12 | regex id rilis tanpa $ | s9 |
| SM13 | cadangan sesudah migrate | s10, s10c, s10d, s10e |
| SM14 | cadangan tidak 600 | s10 |
| SM15a | rilis sudah ada lolos | s11 |
| SM15b | rilis sudah ada ikut dibuang | s11 |
| SM16 | rilis gagal tidak dibuang | s4, s5, s5b, s10c, e5 |
| SM17a | DEPLOY_PATH di luar HOME lolos | e2 |
| SM17b | segmen titik-titik lolos | e2 |
| SM18 | pesan mencetak jalur absolut | e8 |
| SM19 | tanpa pemeriksaan versi PHP | e1 |
| SM2 | tanpa storage:link | s1 |
| SM3 | tanpa pemeriksaan .env ada | s2, e8 |
| SM4 | tanpa pemeriksaan izin .env | s3 |
| SM5 | preflight gagal diabaikan | s4 |
| SM6 | migrate gagal diabaikan | s5 |
| SM7 | tukar current tidak atomik (rm lalu ln) | s6, s6b, s7 |
| SM7b | mv tanpa -T | s6, s6b, s7 |
| SM8a | docroot folder biasa lolos | s13 |
| SM8b | docroot tautan ke mana pun lolos | s14 |
| SM8c | docroot tidak ada lolos | s13b |
| SM9 | previous_release tidak ditulis | s6, s6c |
| SM20 | .env paket menimpa tautan | e5 |
| SM21 | tautan storage dihapus | s1 |
| SM22 | php polos bukan PHP_BIN (optimize) | s1, s5b |
| SM23 | tanpa pemeriksaan izin .my.cnf | s10e |
| SM24 | produksi tanpa .my.cnf lolos | s10c |
| SM25 | gagal dump diabaikan | s10d |
| SM26 | simpan 99 cadangan | s10f |
| SM27 | EXPECT_ENV diabaikan | s1b |
| SM28 | activate tanpa cek rilis sudah disiapkan | s6d |
| SM29 | current berupa folder lolos | s6d |
| SM30 | APP_URL tidak diperiksa | e3 |
| SM31 | EXPECT_ENV tidak diperiksa | e4 |
| SM32 | paket hilang tidak diperiksa | e6 |
| SM33 | PHP_BIN tak-eksekutabel lolos | e1b |
| SM34 | perintah tak dikenal tidak ditolak | e7 |
| BM1 | .env ikut paket (daftar izin + verify dilonggarkan) | s12, s12b, s12c, s12d, s12f |
| BM2 | seluruh bootstrap ikut (verify dilonggarkan) | s12, s12f |
| BM3 | public/hot tidak dikecualikan (verify dilonggarkan) | s12, s12f |
| BM4 | verify tanpa cek .env | s12f |
| BM5 | verify tanpa cek .git | s12f |
| BM6 | verify tanpa berkas wajib | s12c, s12g, s12h |
| BM7 | paket gagal verifikasi tidak dibuang | s12c |
| BM8 | id rilis apa saja | s12d |
| BM9 | tanpa sha256 | s12b |
| BM10 | tanpa salinan remote.sh | s12b |
| BM11 | verify tanpa daftar izin tingkat atas | s12f |
| BM12 | verify tanpa batas isi bootstrap | s12f |
| BM13 | verify tanpa larangan public/hot|storage | s12f |
| BM14 | sumber tak lengkap tidak ditolak | s12c |
| BM15 | paket yang sudah ada ditimpa | s12d |
| PM1a | driver tidak dibandingkan | p1b |
| PM1b | nama koneksi tidak dibandingkan | p1c |
| PM2 | MariaDB 11.x lolos | p2, p2b |
| PM3 | MySQL 8.x lolos | p6 |
| PM4a | sesi snapshot apa saja lolos | p4, p18 |
| PM4b | MySQL tidak dilewati | p5, p6 |
| PM5 | row format apa saja lolos | p7, p18 |
| PM6 | isolasi apa saja lolos | p8 |
| PM7 | APP_KEY kosong lolos | p9b |
| PM8 | APP_DEBUG true lolos | p9a, p18 |
| PM9 | APP_ENV tidak dibandingkan | p9c, p10c |
| PM10 | APP_URL tidak dibandingkan | p9d, p9e |
| PM10b | APP_URL tanpa toleransi garis miring | p9e |
| PM11a | demo hanya cek APP_ENV, bukan expect | p10c |
| PM11b | demo menyala lolos di production | p10, p10c |
| PM12 | batas PHP 8.3 | p14, p14b |
| PM13 | format gambar tidak diperiksa | p15 |
| PM13b | ekstensi tidak diperiksa | p15 |
| PM14 | SSR menyala lolos | p16, p18 |
| PM15 | ignore_args menggagalkan | p17 |
| PM16 | pesan pengecualian dicetak | p11, p11b, p11c |
| PM17 | APP_KEY dicetak | p11 |
| PM18 | gagal tetap exit 0 | p1, p2, p4, p6, p10, p11b |
| PM19 | opsi expect tidak wajib | p13 |
| PM20 | PHP sungguhan bukan pembaca | p1, p1b, p2, p2b, p3, p4, ... (26) |
| PM21 | detail butir 2 memuat versi? (kode galat dibuang) | p11b |
| PM22 | init command dihapus (P12 di MariaDB) | p12 |
| NM1 | selalu boleh diindeks | n1, n3, n4, n6, n10 |
| NM2 | tidak pernah boleh diindeks | n2, n6, n10 |
| NM3 | middleware tidak memasang header | n1, n3, n4, n6 |
| NM4 | middleware tidak terdaftar | n1, n3, n4, n6 |
| NM5 | rute robots dihapus | n6, n9 |
| NM6a | robots selalu Disallow | n6 |
| NM6b | robots selalu boleh | n6 |
| NM7 | rute robots berupa closure | n9 |
| NM8 | lingkungan dibandingkan tanpa huruf besar-kecil | n3, n10 |
| NM9 | rute robots di grup web (sesi) | n7 |
| NM10 | berkas statis robots.txt kembali | n8 |
| WM1 | pemicu pull_request ditambah | aturan W1 |
| WM2 | action diikat ke tag | w2 |
| WM3 | permissions tingkat atas dihapus | aturan W3 |
| WM3b | izin write di job build | aturan W3 |
| WM4a | filter repo fork dihapus | aturan W4 |
| WM4b | saklar dihapus | aturan W4 |
| WM4c | deploy tanpa needs build | aturan W4 |
| WM5 | environment bukan Staging | aturan W5 |
| WM5b | environment di job build | aturan W5 |
| WM6 | ${{ di dalam run | aturan W6 |
| WM7a | checkout cabang bukan sha | aturan W7 |
| WM7b | persist-credentials dihapus | aturan W7 |
| WM8a | StrictHostKeyChecking=no | aturan W8 |
| WM8b | ssh-keyscan ditambah | aturan W8 |
| WM9 | cancel-in-progress true | aturan W9 |
| WM9b | concurrency dihapus | aturan W9 |
| WM10 | retensi 90 hari | aturan W11 |
| WM11 | verifikasi paket dihapus | aturan W11 |
| WM12 | DEPLOY_PATH dicetak | aturan W12 |
| WM13a | tanpa add-mask DEPLOY_PATH | aturan W13 |
| WM13b | tanpa cek bentuk DEPLOY_PATH | aturan W13 |
| GM-W1 | aturan selalu lulus | fixture W1 |
| GM-W2 | aturan selalu lulus | fixture W2 |
| GM-W3 | aturan selalu lulus | fixture W3 |
| GM-W4 | aturan selalu lulus | fixture W4 |
| GM-W5 | aturan selalu lulus | fixture W5 |
| GM-W6 | aturan selalu lulus | fixture W6 |
| GM-W7 | aturan selalu lulus | fixture W7 |
| GM-W8 | aturan selalu lulus | fixture W8 |
| GM-W9 | aturan selalu lulus | fixture W9 |
| GM-W11 | aturan selalu lulus | fixture W11 |
| GM-W12 | aturan selalu lulus | fixture W12 |
| GM-W13 | aturan selalu lulus | fixture W13 |
| SD1 | prepare tidak memeriksa docroot | s16, s16b, s16c |
| SD2 | docroot diperiksa sesudah migrate (bukan di awal prepare) | s16, s16b, s16c |
| SD3 | activate tidak memeriksa docroot | s13, s14, s13b |
| SD4 | docroot folder biasa lolos | s13, s16, s16b |
| SD5 | docroot tautan ke tempat lain lolos | s14, s16, s16b |
| SD6 | docroot tidak ada lolos | s13b, s16, s16b |
| SD7 | DOCROOT_PATH tidak divalidasi | s16c |
| BD1 | manifest.json bukan berkas wajib paket | s12c, s12g |
| WD1 | DEPLOY_PATH dari `vars.*` (langkah validasi) | w1_to_w18 (W16), w16 |
| WD2 | DOCROOT_PATH dari `vars.*` (langkah unggah) | w1_to_w18 (W16), w16 |
| WD3 | DEPLOY_PATH dari `vars.*` (langkah pembersihan) | w1_to_w18 (W16), w16 |
| WD4 | SSH_USER dari `vars.*` (dua tempat) | w1_to_w18 (W16), w16 |
| WD5 | langkah Download tanpa `if` freshness | w1_to_w18 (W17), w17 |
| WD6 | ls-remote membaca `refs/heads/dev` | w1_to_w18 (W17) |
| WD7 | kegagalan ls-remote ditelan (`|| true`) | w1_to_w18 (W17) |
| WD8 | `/build/manifest.json` tidak diperiksa | w1_to_w18 (W18) |
| WD9 | kegagalan kesehatan tidak memicu rollback (`if true`) | w1_to_w18 (W18) |
| WD9b | `/login` tidak diperiksa | w1_to_w18 (W18) |
| WD10 | cleanup `if: always()` tanpa syarat freshness | w1_to_w18 (W17), w17 |
| WD11 | langkah freshness `continue-on-error` | w1_to_w18 (W17) |
| WD12 | HEAD_SHA tidak lewat `env:` | w1_to_w18 (W17) |
| WD13 | langkah freshness tanpa `id` | w1_to_w18 (W17) (+ galat di w17) |
| WD14 | syarat output diberi `|| always()` | w1_to_w18 (W17) |
| WD15 | output `current=true` tidak ditulis (`current=maybe`) | w1_to_w18 (W17) |
| GM-W16 | aturan selalu lulus | fixture w16-literal-path, w16-vars-deploy-path, w16-vars-docroot-path, w16-vars-ssh-user |
| GM-W17 | aturan selalu lulus | fixture w17-* (8 fixture) |
| GM-W18 | aturan selalu lulus | fixture w18-no-manifest-check, w18-no-rollback |
| GM-msg-W9 | pesan W9 diganti, aturan tetap menyala | fixture w09-cancel-in-progress (asersi `# Diharapkan`) |
| GM-msg-W12 | pesan W12 diganti, aturan tetap menyala | fixture w12-echo-deploy-path (asersi `# Diharapkan`) |
| GM-msg-W17 | pesan W17 diganti, aturan tetap menyala | fixture w17-wrong-ref (asersi `# Diharapkan`) |
| GM-W16-layer1 | W16 lapis 1 (`vars.*` di luar daftar) dimatikan | fixture w16-vars-* (3) |
| GM-W16-layer2 | W16 lapis 2 (kunci env jalur harus `secrets.<KUNCI>`) dimatikan | fixture w16-literal-path |
| GM-W16-comment | baris komentar ikut dipindai sebagai kode | w16b (pertama kali HIJAU, lalu test w16b ditambah) |
| DM1 | `docs/` tidak ditelusuri pemindai dokumen | w10d, w10e |
| DM2 | `CLAUDE.md` tidak dipindai | w10e |
| DM3 | pola `u` + 9 angka rusak | w10e |
| DM4 | pola jalur HOME rusak | w10e |
| DM5 | berkas `.md` tidak dipindai | w10d, w10e |
| DM6 | nama pengguna hosting (palsu) dimasukkan kembali ke dokumen rencana | w10d |
| DM7 | jalur HOME nyata dimasukkan ke `CLAUDE.md` | w10d |
| FM1 | kegagalan ls-remote ditelan DAN HEAD kosong tidak diperiksa | f4, f5 (tanpa baris, bukan sha) |
| FM2 | HEAD main kosong atau bukan sha tidak diperiksa | f5 (2 data) |
| FM3 | perbandingan sha dibalik | f1, f2 |
| FM4 | HEAD_SHA tidak divalidasi | f6 (5 data) |
| FM5 | REPO tidak divalidasi | f7 (6 data) |
| FM6 | membaca cabang `dev` | f3 |
| FM7 | baris ls-remote tidak dipotong menjadi sha | f1, f2, f3 |
| FM8 | `current=false` tidak ditulis | f2 |
| FM9 | catatan "dilewati" tidak dicetak | f2 |
| FM10 | membaca dari alamat selain github.com | f3 |
| WD4b (kontrol) | mutasi tanpa perubahan teks | HIJAU (sengaja; membuktikan penjalan tidak merah dengan sendirinya) |

Putaran ketiga (16 mutasi; W16 diperkuat, W17 diperketat; penjalan sama, semua merah):

| ID | Mutasi | Test yang merah |
| -- | ------ | --------------- |
| GM-W16-ctx-off | pemeriksaan konteks `vars` tanpa nama dimatikan | w16c (6 data: indeks, indeks huruf lain, objek utuh, objek utuh dengan spasi, filter bintang, spasi sebelum titik), w16d, fixture w16-vars-bracket, w16-vars-whole-object, w16-vars-if-expression |
| GM-W16-no-if | nilai `if:` tidak dipindai | w16d, fixture w16-vars-if-expression |
| GM-W16-no-braces | badan `${{ }}` tidak dipindai | w16c (6 data), fixture w16-vars-bracket, w16-vars-whole-object |
| GM-W16-star | `vars.*` dan `vars . X` lolos | w16c (filter bintang) |
| GM-W16-case | lapis konteks peka huruf besar-kecil (`VARS['X']` lolos) | w16c (indeks, huruf lain) |
| GM-W16-name-case | lapis nama peka huruf besar-kecil (`VARS.Deploy_Path` lolos) | w16c (nama tidak diizinkan, huruf lain) |
| GM-W16-lookbehind | lookbehind dibuang (false positive: `steps.x.outputs.vars` ikut dilarang) | w16c (properti konteks lain bernama vars, kata lain berakhiran vars) |
| GM-W17-handler-off | penangan sesudah `\|\|` pada ls-remote tidak diperiksa | w17b (semua kasus yang menelan galat), fixture w17-lsremote-echo-continue |
| GM-W17-no-exit1 | blok tanpa `exit 1` dianggap sah | w17b (blok tanpa exit 1, blok exit 10) |
| GM-W17-exit10 | `exit 10` dianggap `exit 1` | w17b (blok exit 10) |
| GM-W17-exit0 | `exit 0` sesudah `exit 1` di blok lolos | w17b (blok exit 1 lalu exit 0) |
| GM-W17-nojoin | baris lanjutan (`\`) tidak digabung | w17b (baris lanjutan digabung) |
| GM-W17-first-or | hanya `\|\|` TERAKHIR yang diperiksa | w17b ("ditelan di dalam substitusi, penangan sah di luar"; pertama kali HIJAU, lalu kasus itu ditambah dan merah) |
| WD-vars-bracket | deploy.yml memakai `vars['PHP_BIN']` | w1_to_w18 (W16), w16 |
| WD-ls-echo | deploy.yml: `\|\| echo lanjut` pengganti blok exit 1 | w1_to_w18 (W17) |
| WD-ls-exit0 | deploy.yml: penangan ls-remote berakhir `exit 0` | w1_to_w18 (W17) |

Tidak ada false positive: `deploy.yml` asli, `tests.yml`, dan semua kasus sah di w16c, w16d, w17b tetap lulus (nama diizinkan dengan huruf apa pun, properti bernama `vars` milik konteks lain, komentar yang menyebut `toJSON(vars)`, `\|\| { exit 1; }` dan tanpa penangan).

Mutan setara: **FM1a** (hanya kegagalan ls-remote ditelan, pemeriksaan "HEAD main tidak terbaca" tetap ada) tetap HIJAU karena `|| true` membuat `REMOTE_REFS` kosong lalu pemeriksaan sha menghentikan langkah dengan exit 1 dan tanpa output; hasil akhirnya sama dengan kegagalan keras. Dua sabuk itu sengaja berlapis; FM1 (keduanya dilepas) merah. Aturan W17 sendiri melarang `|| true` pada baris ls-remote (WD7 merah).

## 5. Deviasi dari rencana (sama dengan ROADMAP G-357)

Default arsitek, belum dikonfirmasi pemilik:

1. `remote.sh` memeriksa `DEPLOY_PATH` sebagai PERSIS `<HOME>/apps/<nama>` (`[a-z0-9-]+`, tanpa segmen titik-titik, `realpath` langsung di bawah HOME fisik); bentuk literal `^/home/[a-z0-9]+/apps/[a-z0-9-]+$` diperiksa di workflow (runner). Alasan: test memakai HOME sementara yang bukan `/home/...`.
2. `remote.sh` menerima `EXPECT_ENV` (bawaan `staging`, nilai lain hanya `production`) supaya D.4 memakai skrip yang sama.
3. `prepare` yang gagal membuang rilis setengah jadi (menjalankan ulang dengan id yang sama dapat dilakukan) tetapi tidak pernah menyentuh rilis yang sudah ada sebelumnya (S11); `rollback` menghapus `previous_release` (sekali pakai).
4. Cadangan: nama basis data dibaca dari `DB_DATABASE` di `shared/.env`; `.my.cnf` wajib izin <= 600; staging tanpa berkas = PERINGATAN, produksi = gagal; dump gagal = berhenti sebelum migrasi tanpa berkas tersisa.
5. `build-package.sh` juga menyalin `remote.sh` ke folder keluaran dan membuang paket yang gagal verifikasi; job `deploy` tidak melakukan checkout (skrip datang dari artefak, jadi selalu commit yang sama).
6. Langkah SSH disatukan dalam satu langkah (`Upload, prepare, activate, and check health`); jalur server disamarkan (`::add-mask::` untuk `DEPLOY_PATH`, `DOCROOT_PATH`, nama pengguna) karena log repo publik; aturan tambahan W12 (jalur tidak dicetak) dan W13 (penyamaran dan bentuk `DEPLOY_PATH` diperiksa SEBELUM SSH).
7. `--expect-env` dan `--expect-url` wajib (kosong = exit 1); butir preflight dipecah 6a-6d dan 8a-8b; butir 10 (`zend.exception_ignore_args`) hanya PERINGATAN; seam baru `PhpRuntime` supaya test tidak bergantung pada PHP mesin penguji.
8. P12 tidak menuntut exit 0 di mesin yang PHP-nya < 8.4 atau versi server ujinya bukan yang didukung (PC pemilik: MySQL 8.0.30, PHP 8.3). Ia menuntut butir basis data (1, 4, 5, dan 3 di MariaDB dengan `sesi=0`) lulus, butir 2 gagal tepat bila versi tidak didukung, tidak ada kegagalan di luar {2, 8a, 8b}, dan exit 0 literal bila lingkungannya didukung penuh (job MariaDB: PHP 8.4).
9. Test skrip yang butuh izin berkas POSIX (hampir semua jalur `prepare`) dilewati di Windows (Git Bash di NTFS tidak punya izin POSIX dan `ln -s` hanya menyalin tanpa `MSYS=winsymlinks:nativestrict`) dan dijalankan di Linux (CI dan kontainer `php:8.4-cli`).
10. Pemindai rahasia W10 mengecualikan IPv4 loopback `127.0.0.1` dan `0.0.0.0` (dipakai layanan CI di `tests.yml`, bukan alamat server).
11. Runbook opsi B (`index.php` penyambung) TIDAK didukung `remote.sh activate` (hanya tautan); bila LiteSpeed menolak tautan, berhenti dan lapor.
12. SATU test lama diubah (ditemukan oleh suite penuh): `tests/Feature/Portal/PortalResponseHeadersTest.php::test_b4_application_responses_do_not_carry_portal_headers` menuntut halaman aplikasi tanpa `X-Robots-Tag`; sejak header global `noindex, nofollow` ada di luar production, pemeriksaan "tanpa header" dijalankan dengan `app.env` = production, dan di luar production nilainya harus `noindex, nofollow` (bukan `noindex` polos milik portal). Tujuan test (header portal tidak bocor ke halaman aplikasi) tetap terjaga; `PortalResponseHeaders` sendiri tidak diubah dan tetap menimpa header global dengan `noindex` di jalur portal (N5).
13. `vite.config.ts` diubah (satu entri `fmt.ignorePatterns`) agar `npm run check` tidak memformat fixture workflow salah.

Sesudah review akhir Opus (keputusan koordinator, belum dikonfirmasi pemilik):

14. **M1, jalur server jadi secret.** `DEPLOY_PATH` dan `DOCROOT_PATH` kini secret environment `Staging` (nama sama; bukan variable). Alasan: GitHub mencetak nilai `env:` yang bukan rahasia di kepala log setiap langkah, dan log repo publik terbuka bagi siapa saja; nilai itu memuat nama pengguna hosting. Pemilik wajib membuat kedua secret dan menghapus kedua variable lama (runbook bagian 5, langkah tertulis). Aturan baru **W16**: di workflow mana pun hanya `STAGING_DEPLOY_ENABLED`, `PHP_BIN`, dan `APP_URL` yang boleh `vars.*`; kunci env `DEPLOY_PATH` dan `DOCROOT_PATH` (tingkat workflow, job, atau langkah) harus persis `${{ secrets.<KUNCI> }}` (bukan nilai harfiah); kredensial SSH (`SSH_USER`, `SSH_PORT`, dan lain-lain) tercakup oleh daftar izin `vars.*`; baris komentar tidak dihitung kode (test w16b). `PHP_BIN` (`/opt/alt/...`) dan `APP_URL` boleh tercetak di log karena publik atau tidak sensitif.
15. **M2, penjaga HEAD main.** Langkah PERTAMA job `deploy` (`freshness`) membaca `git ls-remote https://github.com/$REPO refs/heads/main` tanpa token (`permissions: {}` tetap) dan membandingkannya dengan `head_sha`: beda = `::notice::` dan `current=false` (job hijau, tanpa menyentuh server); sama = `current=true`; gagal membaca atau jawaban bukan 40 heksa = job merah dan TANPA output. Setiap langkah sesudahnya bersyarat `steps.freshness.outputs.current == 'true'` (pembersihan dan penghapusan kunci: `always() && ...`, supaya kunci SSH yang sempat ditulis selalu dibuang tetapi tidak berjalan bila langkah freshness sendiri gagal). Aturan **W17** menjaga bentuk (langkah pertama, id, env, ref, tanpa `|| true` atau `continue-on-error`, syarat di tiap langkah); `FreshnessStepTest` (F1-F7) menjalankan skripnya. Ini juga menutup R11 (menjalankan ulang run lama).
16. **M3, nama pengguna hosting di dokumen.** Baris 25 `docs/handoff/2026-12-02-jalur-d-rencana.md` diganti `/home/<PENGGUNA>`; seluruh repo digrep (tidak ada kemunculan lain). Pemindai W10 meluas ke `docs/**`, `CLAUDE.md`, `README.md` dengan pola nama pengguna hosting (`u` + 9 angka), jalur `/home/<nama nyata>` (kecuali `runner`), dan bahan kunci NYATA (bukan nama polanya, karena dokumen boleh membahas pola). **Risiko diterima:** riwayat git repo publik yang sudah ada masih memuat nilai lama; itu bukan kredensial (akses SSH hanya dengan kunci) dan riwayat TIDAK ditulis ulang.
17. **M4, berkas statis dan umask.** `umask 027` skrip membuat berkas rilis 640 dan folder 750; bila web server (LiteSpeed) berjalan sebagai pengguna lain, berkas statis dapat 403 padahal halaman PHP tetap jalan. `public/build/manifest.json` kini berkas wajib paket (`REQUIRED_FILES`) dan pemeriksaan kesehatan runner memeriksa `/up`, `/login`, `/build/manifest.json` (aturan **W18**: ketiganya + rollback pada kegagalan). Runbook bagian 3 membuat folder 750 dan berkas 640 sebelum uji peramban dan menjelaskan hasil yang gagal; perbaikan bila statis 403 = `chmod` 755/644 pada `public/` (keputusan pemilik). **Umask TIDAK diturunkan ke 022.**
18. `prepare` memeriksa docroot DI AWAL (`require_docroot_link`, satu fungsi dengan `activate`; docroot kini wajib sudah tertaut ke `current/public` SEBELUM deploy pertama; tes s16, s16b, s16c). `rollback` pada deploy pertama (tanpa `previous_release`) gagal dan runbook menulis langkah manual; sesudah rollback berhasil runner memanggil `check_url "$APP_URL/up" 1` sekali lagi, hanya informatif (`::warning::` bila gagal).
19. Fixture W selalu memuat baris kedua `# Diharapkan: <potongan pesan>` dan test fixture mengasersi potongan itu pada pesan pelanggaran aturan yang bersangkutan (GM-msg-W9, W12, W17 membuktikan asersi menggigit).
20. Runbook: `.my.cnf` dibuat dengan `read -r -s`, nilai bertanda kutip (`user="..."`, `password="..."`) dan `unset`; SATU cara membuat `APP_KEY` (`"$PHP_BIN" -r 'echo "base64:"...'`) di runbook dan `env.staging.example`.
21. Ditunda atau ditutup: opsi B docroot (tetap tidak didukung); **penanda rilis di respons (R2) ditunda dan menjadi syarat SEBELUM D.4**; bit eksekusi ditutup (tidak diandalkan). Catatan MINOR 3, 6, 7, 8 dari review Opus hanya dicatat di sini dan tidak ditindaklanjuti di D.3.
22. **Tiga perbaikan kecil terakhir (review akhir Opus: SIAP COMMIT, tanpa BLOCKER/MAJOR).** (a) W16 diperkuat (MINOR-1): pemindai `vars.<NAMA>` dapat dilewati lewat `${{ toJSON(vars) }}` dan `${{ vars['DEPLOY_PATH'] }}`; kini konteks `vars` tanpa `.<nama>` (indeks, objek utuh, `vars.*`, spasi sebelum titik) ditolak di badan setiap `${{ }}` dan di nilai `if:` job/langkah, tanpa membedakan huruf besar-kecil (nama konteks dan nama variable tidak peka huruf di GitHub); `vars` sesudah titik atau huruf tidak dihitung, dan baris komentar tetap bukan pelanggaran. Tiga fixture baru (`w16-vars-bracket`, `w16-vars-whole-object`, `w16-vars-if-expression`, masing-masing dengan `# Diharapkan: konteks vars dipakai tanpa nama`; kunci env fixture bukan `DEPLOY_PATH` supaya hanya lapis baru yang menyala). (b) W17 diperketat (NIT): pada baris `git ls-remote` (baris lanjutan digabung), apa pun sesudah `||` pertama hanya sah berupa blok `{ ...; exit 1; }` (tanpa `exit 0`, `exit 10`, atau rantai `|| true`); `exit 1` di baris lain tidak lagi menyelamatkan `|| echo lanjut`. Tanpa false positive pada `deploy.yml` asli (penangan `{ echo ...; exit 1; }`) dan bentuk tanpa penangan (`set -e` yang menghentikan langkah). Satu fixture baru `w17-lsremote-echo-continue` (`# Diharapkan: sesudah || hanya blok`). (c) Runbook (MINOR-2): bagian 3 langkah 4 menambah `readlink` yang harus sama HURUF PER HURUF dengan `<isi secret DEPLOY_PATH>/current/public` (mutlak, tanpa garis miring akhir; tautan menggantung boleh; beda = `ln -sfn` ulang), dan bagian 5 langkah 4 memuat daftar periksa sebelum saklar yang merujuknya. MINOR-3 (nama pengguna hosting tetap ada di riwayat git, commit 165b63c) dicatat di ROADMAP §6 utang D.3 butir 11 dan di deviasi 16: risiko diterima.

## 6. Keputusan yang diminta dari pemilik

1. **Opsi B docroot** (`index.php` penyambung): bila uji tautan di runbook bagian 3 gagal di LiteSpeed, `activate` perlu diubah (bentuk docroot yang sah) dan butuh keputusan Anda; sekarang hanya tautan yang didukung.
2. **R11** (menjalankan ulang run `deploy-staging` lama mendeploy kode lama): DITUTUP oleh langkah `freshness` (deviasi 15), tanpa panggilan API dan tanpa token.
3. **Penanda rilis di respons** (R2: pemeriksaan kesehatan dapat lolos oleh rilis lama selama cache jalur PHP ~2 menit): DITUNDA dan menjadi SYARAT SEBELUM D.4 (mis. berkas `public/release.txt` berisi id rilis supaya runner memeriksa rilis baru benar-benar melayani).
4. **Saklar** `STAGING_DEPLOY_ENABLED`: TIDAK diisi sesi ini; nyalakan hanya sesudah runbook bagian 1 sampai 5 selesai. Workflow baru langsung aktif (tetapi dilewati) begitu merge.
5. **Nama dan sumber secret/variable** (diubah sesudah review): secret environment `Staging` = `SSH_HOST`, `SSH_PORT`, `SSH_USER`, `SSH_PRIVATE_KEY`, `SSH_KNOWN_HOSTS`, `DEPLOY_PATH`, `DOCROOT_PATH`; variable = `PHP_BIN`, `APP_URL`, dan `STAGING_DEPLOY_ENABLED` (tingkat repo). Pemilik yang sempat membuat `DEPLOY_PATH`/`DOCROOT_PATH` sebagai variable wajib membuat ulang sebagai secret dan menghapus variable lama; kunci `known_hosts` berbentuk `[host]:port ...`.
6. **Bit eksekusi** `scripts/deploy/*.sh` tidak diandalkan (workflow dan test memanggil `bash skrip`); tidak perlu `git update-index --chmod=+x` (ditutup).
7. **Fakta baru untuk Anda:** riwayat git repo publik masih memuat nama pengguna hosting dari dokumen rencana lama (sudah dihapus dari berkas); risiko DITERIMA (bukan kredensial), riwayat tidak ditulis ulang. Setuju?
