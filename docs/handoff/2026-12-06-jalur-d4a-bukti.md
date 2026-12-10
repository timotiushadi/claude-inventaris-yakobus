# Jalur D, D.4a: bukti (penanda rilis dan kesehatan sisi web)

Checkpoint D.4a, issue #336, tingkat A, branch `feat/336-release-marker-health` (dari `main` e4da4f7), ROADMAP G-362. Rencana dan katalog test: `docs/handoff/2026-12-06-jalur-d4-rencana.md`. Dikerjakan 6 Desember 2026 oleh `pengembang-sonnet`; BELUM di-commit (menunggu review akhir Opus dan persetujuan pemilik). Tanpa migrasi, tanpa kapabilitas baru (seed tetap 58 / 183), tanpa dependensi baru.

## 1. Perubahan

| Berkas | Isi |
|---|---|
| `app/Support/Deploy/ReleaseMarker.php` (baru) | Pembaca `RELEASE_MARKER`: bukan berkas biasa atau tautan simbolik = null; baca maksimum 65 byte; buang satu `\n` akhir; sah hanya `^[0-9a-f]{32}$` dengan modifier `D` |
| `app/Http/Controllers/ReleaseMarkerController.php` (baru) | 200 `text/plain` berisi penanda saja atau 404 berbadan kosong; selalu `Cache-Control: no-store, private` |
| `bootstrap/app.php` | `Route::get('up/release', ReleaseMarkerController::class)` di blok `then`, tanpa grup web |
| `app/Support/Deploy/PreflightFactsGatherer.php` (baru) | Pengumpul fakta dipindah dari `DeployPreflight` (dipakai bersama perintah dan pendengar) |
| `app/Support/Deploy/PreflightEvaluator.php` | `evaluateWeb()` = butir 1, 3, 5, 8a, 10; butir 10 gagal di web (`strict`) dan hanya peringatan di CLI |
| `app/Console/Commands/DeployPreflight.php` | Memakai `PreflightFactsGatherer` |
| `app/Support/Deploy/WebHealthCheck.php`, `app/Exceptions/WebHealthException.php` (baru), `app/Providers/AppServiceProvider.php` | Pendengar `DiagnosingHealth`; tidak jalan di `local` dan `testing`; galat hanya berisi kunci butir; tanpa `previous` |
| `scripts/deploy/remote.sh` | `require_release_marker` di awal `prepare`; menulis `releases/<id>/RELEASE_MARKER` (`rm -f` lalu `umask 027` di subshell = 640) |
| `scripts/deploy/build-package.sh` | `verify` menolak berkas bernama `RELEASE_MARKER` di mana pun di paket |
| `.github/workflows/deploy.yml` | Nonce dibangkitkan SESUDAH `freshness`; `wait_for_marker`, `check_url`, `verify_release`; urutan penanda, `/up`, `/login`, manifest, `/portal/masuk`; gagal = rollback dan merah |
| `tests/Support/WorkflowGuard.php` | W18 diperluas (nonce, `env`, polling sebelum `/up`, halaman wajib, rollback, `verify_release \|\| exit 1`) |
| Test dan fixture | Lihat bagian 2; tujuh fixture W18 baru di `tests/Fixtures/Workflows/invalid/` (masing-masing dengan baris `# Diharapkan:`); `tests/Support/DeploySandbox.php` menyuplai penanda bawaan; `tests/Support/FakeServerProbe.php` menghitung panggilan |
| Dokumen | `docs/deploy/runbook-staging.md` (cara kerja, bagian 2b T0, daftar periksa, risiko R2 dan R7), `docs/ROADMAP.md` (G-362, baris D.4a, utang D.3), `CLAUDE.md` (satu butir konvensi dan paragraf status) |

## 2. Hasil test per nomor katalog

| No | Berkas, test | Hasil |
|---|---|---|
| R1 | `ReleaseMarkerRouteTest::test_r1*` (isi persis, tanpa `Set-Cookie`, `no-store`, tanpa baris baru, query diabaikan) | lulus |
| R2 | `test_r2*` (berkas tidak ada: 404, tanpa cookie, tanpa cache) | lulus |
| R3 | `test_r3*` (provider: `../x`, 64 heksa, 33, 31, huruf besar, jalur HOME, kosong; folder; tautan simbolik) | lulus; tautan simbolik dilewati di Windows, lulus di Linux (Docker) |
| R4 | `test_r4*` (kontroler, bukan closure, tanpa middleware sesi; `route:cache` berhasil) | lulus |
| R5 | `RemoteDeployScriptTest::test_r5*` (12 penanda tidak sah dan hilang; docroot sengaja rusak supaya pemeriksaan pertama kelihatan; `releases/` dan `shared/` tak berubah; nilai tidak dicetak; activate/rollback/cleanup tidak memerlukan penanda) | lulus |
| R6 | `test_r6`, `r6b`, `r6c` (isi, mode 640, tidak di `public/`, penanda paket tertimpa, tautan simbolik dari paket diganti dan tidak diikuti, tetap 640 sesudah activate) | dilewati di Windows; lulus di Linux (Docker `php:8.4-cli`) |
| R6+ | `BuildPackageScriptTest` (tiga entri terlarang, `test_s12i`) | lulus |
| R7 | `DeployWorkflowGuardTest` (W18 nyata + tujuh fixture: no-marker, marker-after-up, no-portal, marker-not-passed, marker-from-context, no-polling-call, failure-swallowed; pesan dicocokkan dengan baris `# Diharapkan:`) | lulus (94 tes) |
| R8 | `HealthStepTest::test_r8*` (lima urutan lulus, buster cache, 30 percobaan lalu satu rollback, tiga baru lalu semua halaman, jawaban kosong atau HTML, penanda mirip) | lulus |
| H1 | `WebHealthCheckTest::test_h1`, `h1b` (probe benar-benar jalan; MySQL 8.4) | lulus |
| H2 | `test_h2`, `h2b` (nilai `0`, kosong, `Off`, `no`, `FALSE`, `00`, `-0`, `enabled`, `1a`, `1 1`: 500; varian JSON; hanya butir 10) dan `test_h2c` (nilai yang PHP baca sebagai benar lulus: `1`, `On`, `on`, `yes`, `TRUE`, ` true `, `2`, `-1`, `10`, `+1`), pembacaan boolean php.ini setelah review Opus; di CLI `DeployPreflightTest::test_p17b` | lulus |
| HS5 | `HealthStepTest::test_hs5` (`timeout-minutes` job deploy = 45 menyisakan 10 menit di atas hitungan terburuk polling 30 x 25 dtk + 4 halaman x 12 x 25 dtk + 60 dtk, dihitung ulang dari bawaan fungsi di YAML) | lulus |
| H3 | `test_h3` (PHP 8.3: butir 8a saja) | lulus |
| H4 | `test_h4`, `h4b` (driver `mariadb` dari konfigurasi, bukan koneksi nyata) | lulus |
| H5 | `test_h5`, `h5b`, `h5c` (isolasi, snapshot MariaDB, beberapa butir berurutan) | lulus |
| H6 | `test_h6`, `h6b` (`local` dan `testing` tidak menjalankan probe; lingkungan lain termasuk salah eja diperiksa) | lulus |
| H7 | `test_h7` (galat probe: butir 3 dan 5; pesan driver, pengguna dan host tidak bocor ke log atau jejak) | lulus |
| H8 | `WebHealthCheckMySqlTest` (grup `mysql`, probe sungguhan, `FakePhpRuntime`) | lulus di MySQL 8.4 dan MariaDB 11.8 (Docker) |
| H9 | `test_h9`, `h9b`, `h9c` (butir khusus CLI tidak membuat `/up` merah; himpunan persis 1, 3, 5, 8a, 10; satu aturan dua mode) | lulus |
| H10 | `test_h10` (pendengar tanpa aturan sendiri) | lulus |
| HS0 | `HealthStepTest::test_hs0` (`bash -n` atas skrip langkah penuh; fungsi diekstrak dari YAML) | lulus |
| HS1-HS4 | `test_hs1` sampai `hs4` (`/portal/masuk` ada di daftar; setiap halaman gagal satu per satu memicu satu rollback dan menghentikan sisanya; `curl` palsu 200 untuk semua halaman tidak dapat meloloskan penanda lama; rollback gagal dilaporkan) | lulus |

## 3. Mutasi merah (lokal, tidak di-commit, dikembalikan; `git diff` hanya perubahan sengaja)

Mutasi dijalankan lewat skrip sementara di luar repo (salin berkas, `sed`, jalankan test terkait, kembalikan, bandingkan). Tiap baris: mutasi, test yang merah.

| Mutasi | Test yang merah |
|---|---|
| Ganti `no-store, private` dengan `public, max-age=60` | R1, R2 |
| Rute di grup `web` | R1, R2, R4 |
| 404 diganti 200 berbadan kosong | R2, seluruh R3 |
| Lepas validasi regex penanda | R3 (semua kasus tidak sah) |
| Rute berupa closure | R1, R1b, R2, R3 (500), R4 |
| Lepas pemeriksaan tautan simbolik (di Linux) | R3c |
| Hapus `require_release_marker` | R5 |
| Pindahkan pemeriksaan penanda sesudah docroot | R5 |
| Tulis penanda ke `public/` | R6, R6b, R6c |
| Hapus `rm -f` sebelum menulis | R6, R6c |
| `umask 000` | R6, R6b, R6c |
| Aturan penolakan penanda di `build-package.sh` dibuang | BuildPackage (tiga entri terlarang dan `s12i`) |
| `verify_release`: polling diganti `true` | W18 nyata, R8c, R8d, HS2 |
| Syarat berturut-turut 3 menjadi 1 | R8 (tiga urutan) |
| Bandingkan "tidak kosong" alih-alih isi | R8 |
| Hitungan berturut-turut tidak direset | R8 (urutan dengan satu jawaban lama di tengah) |
| `check_url /portal/masuk` diganti `true` | R8d, HS1, HS2 portal |
| Rollback dibuang (`if true`) | R8c, HS2 |
| Butir 10 hanya menerima teks `1` | H2c (On, on, yes, ...), P17b |
| Hapus `on`/`yes`/`true` dari daftar | H2c, P17b |
| Tanpa `strtolower` | H2c (On, TRUE), P17b |
| Tanpa `trim` | H2c (` true `) |
| Nol, `00`, `-0` dianggap benar | H2 (nol, nol ganda, nol bertanda), P17b |
| Teks apa pun selain kosong, `0`, `off` dianggap benar | H2 (no, FALSE, 00, enabled, ...) |
| `timeout-minutes` 45 kembali ke 30 | HS5 |
| Percobaan polling penanda 30 menjadi 60 | HS5 |
| Label butir 8a kembali "PHP CLI >= 8.4" | P14 |
| Hapus butir 10 dari `evaluateWeb()` | H2, H9c |
| Butir 10 mode longgar | H2 |
| Hapus butir 8a, 1, 3, atau 5 dari `evaluateWeb()` | H3, H4 dan H4b, H5b, H5 (masing-masing bersama H5c dan H9b) |
| Lepas lewati `local` dan `testing` | H6 |
| Lewati diperluas ke `production` dan `staging` | H1, H1b |
| Kumpulkan semua butir tanpa memeriksa `Fail` | H1, H1b, H2 |
| Kumpulkan kunci palsu | H2 (urutan dan isi kunci) |
| Pesan driver masuk lewat `previous` pada `WebHealthException` | H7 |
| Gatherer tidak menangkap galat probe | H7 |
| Aturan sendiri di pendengar | H10 |
| Hapus init command koneksi (MariaDB 11.8) | H8, H8b |
| Hapus `isolation_level` (MariaDB 11.8, bawaan server READ-COMMITTED) | H8, H8b |
| Tujuh fixture W18 | masing-masing tertangkap `DeployWorkflowGuardTest` dengan potongan pesan yang dinyatakan |

Catatan mutasi: H8 di MySQL 8.4 tidak merah pada mutasi init command (MySQL tidak punya `innodb_snapshot_isolation`); bukti merahnya hanya di MariaDB, jadi job CI `concurrency (MariaDB 11.8)` yang membuktikannya di CI. Mutasi grup `mysql` dijalankan dengan `-d opcache.enable_cli=0`.

## 4. Hasil pemeriksaan (semua dengan perintah dan kode keluar yang dilihat)

| Pemeriksaan | Hasil |
|---|---|
| `vendor/bin/pint --dirty --format agent` | `passed`, exit 0 |
| `vendor/bin/phpstan analyse` | 0 galat, exit 0 |
| `tests/Feature/Deploy` (Windows, PHP 8.3.4, `--fail-on-warning --fail-on-risky --fail-on-deprecation --fail-on-notice`) | 358 tes, 2044 asersi, 43 dilewati (izin POSIX dan tautan), 1 notice lama (bagian 8), exit 0 |
| `tests/Feature/Deploy` (Docker `php:8.4-cli`, Linux) | 358 tes, 2247 asersi, 4 dilewati, 1 notice lama, 1 kegagalan artefak (lihat bagian 5), selebihnya lulus |
| `DemoDataGuardTest`, `InitialAccountSingleWriterGuardTest`, `PolicyCapabilityGuardTest`, `DeployWorkflowGuardTest` (pemindai dokumen publik W10d termasuk) | 117 tes, 803 asersi, exit 0 |
| `WebHealthCheckMySqlTest` (grup `mysql`) | MySQL 8.4 lokal: lulus; MariaDB 11.8 (Docker): lulus |
| `shellcheck` atas `remote.sh` dan `build-package.sh` (Docker `koalaman/shellcheck`) | exit 0 |
| `actionlint` atas semua workflow (Docker `rhysd/actionlint`) | exit 0 |
| `php artisan route:cache` lalu `route:list --name=up.release` lalu `route:clear` | berhasil (kontroler, bukan closure) |
| Suite penuh `php artisan test --compact --fail-on-warning --fail-on-risky` | 3925 lulus, 280 dilewati, exit 0 (bagian 7) |

## 5. Deviasi dan keputusan di luar instruksi

1. **Izin penanda lewat `umask 027` di subshell, bukan `chmod 640`.** Percobaan pertama memakai `chmod` dan merusak `ReleaseModesScriptTest::test_m8` (menyuntikkan kegagalan `chmod` per langkah) dan percobaan `umask 137` merusak penjaga M10 (hanya umask 027 dan 077 yang diizinkan). `rm -f` lebih dulu supaya berkas atau tautan simbolik bernama sama di paket tidak mempertahankan izinnya atau diikuti penulisan (test R6c).
2. **`WebHealthException` tidak merantai pengecualian pencetus** (mutasi pesan driver lewat `previous` merah di H7).
3. **Docker `php:8.4-cli` tidak punya `pdo_mysql`**, sehingga `SessionIsolationLevelTest::test_i3b` (membaca konstanta `PDO::MYSQL_ATTR_INIT_COMMAND`) merah di sana; di Windows dan CI (ekstensi ada) lulus. Bukan regresi D.4a (berkas itu tidak disentuh).
4. Pemeriksaan kesehatan sisi web berlaku di staging juga (P11): staging akan merah dan di-rollback bila T0 butir 1 belum dikerjakan.
5. **Perbaikan sesudah review Opus (6 Desember 2026):** (a) butir 10 membaca nilai seperti boolean PHP (`1`/`on`/`yes`/`true` tanpa beda huruf besar-kecil dengan trim, bilangan bulat bukan nol; kosong, `0`, `off`, `no`, `false`, dan lainnya ditolak); (b) `timeout-minutes` job deploy 30 menjadi 45 (hitungan di komentar `deploy.yml`, dijaga HS5); (c) label butir 8a netral "PHP >= 8.4"; (d) runbook bagian 2b ditulis ulang (periksa dulu, JANGAN `.user.ini`/`.htaccess` di docroot karena tersimpan di folder rilis lama dan hilang pada rilis berikutnya, setelan lewat hPanel dan dibuktikan bertahan, opsi `ini_set` di `public/index.php` MENUNGGU keputusan pemilik dan tidak diimplementasikan), risiko heuristik tiga cocok, uji `.my.cnf` manual sebelum deploy (galat `mariadb-dump` dapat tampil di log Actions publik); (e) risiko D.4c `/portal/masuk` di balik TLS CDN dicatat di rencana; (f) utang D.3 butir (8) ditandai sebagian dimitigasi (hanya pada `/up`). NIT review yang diabaikan: pembacaan `PAD_ATTRIBUTE` (kueri informatif) tidak diubah.

## 6. Yang tidak terbukti lokal

- Perilaku cache jalur PHP di server nyata (berapa percobaan penanda sebelum cocok) dan rollback di server nyata: baru terbukti oleh log deploy staging pertama sesudah merge.
- `/up` pada PHP web Hostinger sebelum dan sesudah T0 (`zend.exception_ignore_args`).
- Job CI `concurrency (MariaDB 11.8)` atas `WebHealthCheckMySqlTest` (lokal terbukti lewat Docker, tetapi CI GitHub belum dijalankan).
- Tes yang butuh izin POSIX hanya terbukti di Docker Linux, bukan di Windows.

## 8. Sumber "PHPUnit Notices: 1"

`vendor/bin/phpunit --display-phpunit-notices tests/Feature/Deploy`: satu test memicu dua notice yang sama, `SessionIsolationLevelTest::test_i3_laravel_executes_the_session_statement_first_and_without_the_key_it_executes_none` (baris 31): "No expectations were configured for the mock object for PDO ... #[AllowMockObjectsWithoutExpectations]". Berkas itu TIDAK diubah D.4a (tidak ada di daftar berkas berubah), jadi notice sudah ada di `main` sebelum perubahan ini (terlihat juga pada baseline 239 tes sebelum D.4a). Tidak menggagalkan exit code (`--fail-on-notice` tidak menghitung notice tingkat PHPUnit). Untuk menghilangkannya: atribut `#[AllowMockObjectsWithoutExpectations]` atau ganti mock dengan stub (di luar lingkup D.4a).

## 7. Suite penuh

`php artisan test --compact --fail-on-warning --fail-on-risky` (satu run, Windows, PHP 8.3.4, `-d opcache.enable_cli=0`), dijalankan SESUDAH semua perubahan dokumen: 3925 lulus, 280 dilewati (grup `mysql` dan test izin POSIX), 37672 asersi, 622 detik, exit 0 (run pertama). Diulang SESUDAH perbaikan review Opus (butir 5 di bagian 5): 3949 lulus, 280 dilewati, 37770 asersi, 621 detik, exit 0; Pint passed dan PHPStan 0 galat pada kode akhir.
