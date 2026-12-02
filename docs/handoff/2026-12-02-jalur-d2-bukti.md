# Bukti checkpoint D.2: akun awal di server (jalur D)

2 Desember 2026, issue #325, branch `feat/325-staging-deploy` (dari `main` 4fcf072), tingkat A. Rencana: `docs/handoff/2026-12-02-jalur-d-rencana.md` (bagian D.2 dan katalog T1-T27). Keputusan dan batas: ROADMAP G-356 (di atas G-355 dan ADR-0015, yang TIDAK diubah).

Tanpa migrasi, tanpa kapabilitas baru (seed tetap 58 / 183), tanpa perubahan klien. D.3 (workflow deploy, skrip server, `deploy:preflight`, `noindex`) dan runbook `docs/deploy/*` MENYUSUL di PR berikutnya (issue #326).

## 1. Berkas

| Berkas | Isi |
|---|---|
| `app/Support/Users/InitialAccountProvisioner.php` | Penulis tunggal akun awal: `bootstrapAdmin()`, `provisionStagingAccounts()`, `demoAccountsAllowed()`. Role HANYA lewat `TenantRoleAssignment::grant()` |
| `app/Support/Console/SecretInput.php` | Pembaca kata sandi (prompt dua kali atau baris pertama STDIN), dapat diganti di test |
| `app/Console/Commands/BootstrapAdmin.php`, `StagingAccounts.php` | Perintah `users:bootstrap-admin` dan `users:staging-accounts` (hanya masukan dan keluaran) |
| `app/Exceptions/InitialAccountException.php`, `SecretInputException.php` | Penolakan berkode (`reason`), pesan tanpa sandi |
| `app/Support/PasswordPolicy.php` | `strongRule()` dan `strongRequirementLines()` ditambah; `rule()` dan `requirementLines()` tidak berubah perilakunya |
| `config/inventory.php`, `.env.example` | `inventory.demo_accounts.enabled` (`env('INVENTORY_DEMO_ACCOUNTS', false) === true`), `INVENTORY_DEMO_ACCOUNTS=false` |
| `tests/Feature/Users/BootstrapAdminCommandTest.php` | T1-T16 + T10b, T13c, T28a (27 test) |
| `tests/Feature/Users/StagingAccountsGateTest.php` | T18-T20 + T19e (8 test) |
| `tests/Feature/Users/StagingAccountsCommandTest.php` | T21-T26 + T24b, T28b (14 test) |
| `tests/Feature/Users/StrongPasswordRuleTest.php` | T27 (6 test) |
| `tests/Feature/Users/InitialAccountSingleWriterGuardTest.php` | Penjaga statis G1-G4 + kontrol positif (5 test) |
| `tests/Feature/Concurrency/BootstrapAdminConcurrencyTest.php` | T17 (grup `mysql`; juga di job MariaDB) |
| `tests/Concerns/BuildsInitialAccounts.php`, `tests/Concerns/GeneratesTestPasswords.php`, `tests/Support/ConcurrencyActions.php` | Perkakas bersama (`useEnvironment()`, `fakePwnedResponse()`, `stubStdin(.., terminal)`; sandi acak satu sumber); aksi worker `bootstrap_admin` |
| `docs/ROADMAP.md` (G-356), `CLAUDE.md` | Keputusan Q1-Q15, penyimpangan, deviasi, konvensi, status |

## 2. Angka pemeriksaan

| Perintah | Hasil |
|---|---|
| `vendor/bin/pint --test` | lulus |
| `vendor/bin/phpstan analyse` | 0 galat (sempat 3 galat tipe `list<string>` pada `array_values`, diperbaiki) |
| `php artisan test --compact --fail-on-warning` (seluruh suite, SQLite, SEKALI, sesudah perbaikan review akhir) | 3795 test: 3560 lulus, 235 dilewati (grup `mysql` termasuk T17), 0 gagal, 34077 assertion, 323,2 s. Putaran pertama sebelum perbaikan: 3789 test, 3554 lulus, 34001 assertion |
| `tests/Feature/Users` + `tests/Feature/Authorization` | 105 lulus, 655 assertion (60 test baru D.2 + test lama kedua folder) |
| T17 di MySQL 8.0.30 (`DB_CONNECTION=mysql DB_DATABASE=inventory_yakobus_test ... --group=mysql --filter=BootstrapAdminConcurrencyTest`) | 1 lulus, 11 assertion, 8 sampai 11 s; lulus di setiap putaran (awal, sesudah perbaikan PHPStan, akhir putaran pertama, akhir putaran kedua) |
| `migrate:fresh --seed`, `npm run check`, `npm run build` | tidak dijalankan: tanpa migrasi, tanpa seeder, tanpa berkas klien |

## 3. Bukti merah (mutasi lokal)

Tiap mutasi diterapkan pada kode produksi di worktree (pembantu di `storage/framework/testing/mutation/`, diabaikan git), test terkait dijalankan dengan `php -d opcache.enable_cli=0 vendor/bin/pest`, berkas dipulihkan otomatis dari salinan, dan `sha1sum -c` atas ketujuh berkas produksi yang dimutasi (`InitialAccountProvisioner`, `BootstrapAdmin`, `StagingAccounts`, `SecretInput`, `PasswordPolicy`, `TenantRoleAssignment`, `config/inventory.php`) mengembalikan OK sesudahnya. Untuk T17 (MySQL) env `PHP_INI_SCAN_DIR` menunjuk berkas berisi `opcache.enable_cli=0` supaya proses anak ikut.

| No | Kasus | Mutasi | Hasil |
|---|---|---|---|
| M1 | T16 | `TenantRoleAssignment::grant()` tanpa `flush()` | merah: flush 0, bukan 3 |
| M2 | T1 | Admin pertama `must_change_password = false` | merah |
| M3 | T2 | `--tenant` diabaikan (semua tenant aktif) | merah |
| M4 | T3 | pemeriksaan "Admin aktif ada" dihapus | merah |
| M5a | T4a | Admin nonaktif ikut menghalangi (filter `is_active` dibuang) | merah |
| M5b | T4b | Admin terhapus lunak ikut menghalangi | merah |
| M6 | T5 | `--allow-additional-admin` diabaikan | merah |
| M7 | T6a, T6b | pemeriksaan email ada dihapus | merah (2 ERROR: pelanggaran UNIQUE `users.email`) |
| M8 | T7 | dua sandi berbeda lolos (perbandingan dibuang, prompt tetap) | merah |
| M9 | T8 | aturan kuat diganti `Password::default()` | merah |
| M10 | T9, T27b | `->uncompromised()` dihapus dari `strongRule()` | merah (2) |
| M11a | T10 | penjaga "tanpa terminal" di perintah dihapus | HIJAU, disengaja: `SecretInput::obtain()` masih menolak dan tidak memunculkan prompt (pertahanan berlapis) |
| M11b | T10 | penjaga di perintah DAN di `SecretInput` dihapus | merah (prompt muncul) |
| M12a | T11a | akhiran `\n` tidak dibuang | merah |
| M12b | T11b | akhiran `\r\n` tidak dibuang | merah |
| M13 | T11c | `rtrim()` menggantikan satu pemotongan akhiran (spasi pinggir hilang) | merah |
| M14 | T12 | opsi `--password=` ditambahkan | merah |
| M15 | T13, T26 | `#[SensitiveParameter]` dihapus dari `assertPassword()` | merah (2): argumen sandi mentah muncul di `getTrace()` |
| M15b | T1, T13 | sandi dicetak di keluaran | merah (2) |
| M16 | T14 | transaksi bootstrap dilepas | merah (baris AG tertinggal) |
| M17a | T15a | kode tenant tak dikenal lolos | merah |
| M17b | T15b | tenant nonaktif ikut | merah |
| M17c | T2b | kode tenant tidak dinormalkan ke huruf besar | merah |
| M17d | T15c | `--tenant=` kosong berarti semua tenant | merah |
| M20, M22, M23a, M23b, M24 | T1 | catatan event, `is_active`, rapikan nama, huruf kecil email, pelaku pemberian bukan Admin sendiri | merah (masing-masing) |
| M30 | T18, T20a | flag konfigurasi diabaikan | merah (2) |
| M31 | T19a-d | lingkungan diabaikan | merah (4/4). Percobaan pertama T19a HIJAU palsu: sandi latihan lemah ditolak aturan produksi dan menyamarkan pintu yang jebol; test gerbang kini memakai sandi KUAT |
| M33 | T20a | flag dibaca `(bool)` longgar | merah |
| M34 | T20b | config memakai `(bool) env(...)` | merah |
| M50 | T18 | pintu di perintah dihapus (penulis masih menjaga) | merah: sandi sudah dibaca (`stdinReads` 1) |
| M54 | T19 | `production` ikut diizinkan | merah (3) |
| M35, M36, M48 | T21 | role romo salah, `must_change_password = true`, admin tanpa JP | merah (masing-masing) |
| M51 | T21b | perintah staging selalu non-interaktif | merah |
| M37 | T22 | akun yang ada dibuat lagi | merah (2 ERROR: UNIQUE) |
| M52 | T22b | bendahara tidak pernah dibuat | merah (ERROR di penyiapan) |
| M38 | T23a-d | `assertNoDemoConflicts()` dihapus | merah (4/4) |
| M39 | T23c | akun terhapus lunak tak dianggap konflik | merah SETELAH test diperkuat: semula HIJAU karena akun tanpa role sudah ditolak sebagai "tenant berbeda"; kini akun terhapus lunak diberi role yang PERSIS cocok |
| M40 | T24 | reset melebar ke semua pengguna | merah |
| M42 | T24 | reset tidak menormalkan `is_active` dan `must_change_password` | merah |
| M43 | T25a | batas sandi staging 6 | merah |
| M53 | T25b | batas bawah 9 karakter | merah |
| M55 | T11d | STDIN kosong lolos | merah (ERROR tipe) |
| M46a, M46b, M46c, M47 | T27 | `min(10)`, tanpa simbol, `rule()` produksi menyimpang dari `strongRule()`, teks syarat berubah | merah (masing-masing) |
| M60-M64 | G1-G4 | perintah menyentuh `User`, penulis menulis tabel role langsung / memakai `changeRole`, kunci lewat `where()`, berkas lain menyebut penulis | merah (masing-masing) |
| M19a | T17 (MySQL 8.0.30) | kunci eksklusif `roles` dihapus | merah |
| M19b | T17 (MySQL 8.0.30) | bacaan tanpa kunci SEBELUM kunci role (snapshot lama) | merah: "Tepat satu operator berhasil" gagal (keduanya lolos) |

Tambahan sesudah suite penuh:

| No | Kasus | Mutasi | Hasil |
|---|---|---|---|
| M15 (setelan CI) | T13, T26 | sama dengan M15, dijalankan dengan `-d zend.exception_string_param_max_len=0 -d zend.exception_ignore_args=1` | merah (2); tanpa mutasi pada setelan yang sama HIJAU (2) |
| M56 | T27d | `rule()` memakai `strongRule()` juga di luar produksi | merah |

Kelas test yang TIDAK punya mutasi pada kode proyek: `test_a_network_failure_in_the_leak_check_does_not_block_a_strong_password` (menjaga asumsi framework, lihat bagian 4). Semua nomor katalog lain (T1 sampai T27) punya sedikitnya satu mutasi merah di atas; T10 punya satu mutasi hijau yang disengaja (M11a) dan satu merah (M11b).

## 4. Catatan dan batas

- Test jejak pengecualian (T13, T26) memaksa `zend.exception_ignore_args=0` di dalam test, memeriksa argumen MENTAH lewat `getTrace()` (bukan `getTraceAsString()`), dan punya kontrol positif (argumen non-sensitif memang terekam), supaya hasilnya tidak bergantung pada setelan PHP. Mutasi M15 dijalankan pada setelan bawaan dan pada setelan CI (`-d zend.exception_string_param_max_len=0 -d zend.exception_ignore_args=1`).
- Job `concurrency (MariaDB 11.8)` untuk T17 tidak dapat dijalankan lokal (hanya MySQL 8.0.30 tersedia); pola kunci sama (kunci utama, bacaan sesudah kunci) dan init command koneksi (`innodb_snapshot_isolation` sesi mati) berlaku untuk proses anak.
- Tes `test_a_network_failure_in_the_leak_check_does_not_block_a_strong_password` menjaga ASUMSI framework (jawaban galat dari HIBP tidak menggagalkan sandi kuat); bukan test kode proyek. Jalur galat yang MELEMPAR (yang di-`report()` vendor) dijaga T13c (bagian 5).
- Kata sandi di seluruh test acak (`random_bytes`, satu sumber `GeneratesTestPasswords`), tidak ada sandi nyata di repo, test, log, atau laporan.

## 5. Putaran 2: perbaikan review akhir arsitek-opus

Semua butir WAJIB dikerjakan, juga butir DISARANKAN yang murah. Berkas produksi yang diubah: `InitialAccountProvisioner`, `BootstrapAdmin`, `StagingAccounts`, `SecretInput`, `SecretInputException`, `PasswordPolicy` (docblock), `config/inventory.php` dan `.env.example` (komentar), `CLAUDE.md`, ROADMAP G-356.

| Butir | Perbaikan | Test baru |
|---|---|---|
| M-1 (MAJOR) | `assertPassword()` memasang `zend.exception_ignore_args=1` selama validasi dan memulihkannya di `finally` (nilai `ini_get()` yang bukan string dipulihkan ke `'0'`); tiga teks yang salah dikoreksi (docblock `strongRule()`, konvensi CLAUDE.md, G-356 deviasi 6): vendor MELAPORKAN galat jaringan HIBP, bukan menelannya | `T13c` (BootstrapAdminCommandTest) |
| m-1 | pintu akun latihan juga memeriksa `in_array(config('app.env'), ['staging', 'local'], true)` selain `app()->environment()` (konstanta `DEMO_ENVIRONMENTS`); test yang menyetel lingkungan memakai `useEnvironment()` yang mengisi keduanya | `T19e` (StagingAccountsGateTest) |
| m-2 | `QueryException` non-konkurensi tidak dilempar ulang: pesan umum berisi SQLSTATE saja, exit 1, tanpa `report()` dan tanpa pesan asli (kedua perintah) | `T28a` (bootstrap), `T28b` (staging) |
| m-3/m-4 | `--reset-passwords` yang MEMBUAT akun latihan yang belum ada dicatat sebagai deviasi (8), docblock penulis dan perintah diperbaiki | `T24b` |
| m-5 | `SecretInput::obtain()` menolak jalur prompt bila `stream_isatty(STDIN)` salah (`hasTerminal()`, dapat diganti di test; pesan jelas menyebut `--password-stdin`); docblock perintah menyatakan runbook WAJIB memakai `--password-stdin` dengan pipa | `T10b` |
| n-1, n-2, n-3 | dicatat di docblock `SecretInput`/perintah dan deskripsi opsi: prompt memangkas spasi tepi sedangkan `--password-stdin` tidak (memakai `Question::setTrimmable(false)` tidak dipilih: jalur Windows `hiddeninput.exe` tidak membuang akhiran baris); di terminal tanpa pipa ketikan `--password-stdin` terlihat; `--reset-passwords` tidak mengosongkan `remember_token`/sesi | - |
| n-4 | komentar `config/inventory.php` dan `.env.example` diluruskan ("hasil `env()` yang `=== true`", `(true)` juga true); `strongPassword()` di `BootstrapAdminConcurrencyTest` diganti trait `GeneratesTestPasswords` | - |

### Bukti merah putaran 2 (mutasi lokal, `php -d opcache.enable_cli=0 vendor/bin/pest`, berkas dipulihkan dan sha1 diperiksa OK)

| No | Kasus | Mutasi | Hasil |
|---|---|---|---|
| N1 | T13c | `ini_set('zend.exception_ignore_args', '1')` di `assertPassword()` dihapus | merah (gagal pada assertion ke-5: teks log berformat `LineFormatter` memuat 15 karakter pertama sandi) |
| N1-CI | T13c | mutasi yang sama pada setelan CI `-d zend.exception_string_param_max_len=0 -d zend.exception_ignore_args=1`; tanpa mutasi setelan itu HIJAU | merah (gagal pada assertion ke-7, pemeriksaan argumen MENTAH `getTrace()`; assertion teks log lolos karena PHP memotong teks jejak menjadi kosong, jadi pemeriksaan mentah itulah yang menangkap di CI) |
| N2 | T13c | setelan `zend.exception_ignore_args` semula tidak dipulihkan sesudah validasi | merah (pemulihan diperiksa dalam test) |
| N3 | T19e | sumber `config('app.env')` dihapus dari pintu | merah (hanya T19e dari T19a-e) |
| N4 | T19e | sumber `app()->environment()` dihapus dari pintu | merah (hanya T19e) |
| N5a, N5b | T28a, T28b | pesan asli `QueryException` dicetak: (i) tanpa awalan SQLSTATE, (ii) `SQLSTATE x: <pesan asli>` | merah; varian (ii) lolos regex SQLSTATE dan gagal pada assertion hash bcrypt/email/`insert into` (5 assertion lulus) |
| N6a, N6b | T28a, T28b | `QueryException` dilempar ulang | merah (ERROR: pengecualian merambat ke test) |
| N8 | T24b | `--reset-passwords` tidak membuat akun latihan yang belum ada | merah |
| N9 | T10b | pemeriksaan `hasTerminal()` dihapus dari `obtain()` | merah (prompt muncul) |
| N10 | T10b | `hasTerminal()` sungguhan selalu true | HIJAU, TIDAK DITUTUP: test memakai stub yang menggantikan `hasTerminal()`; isi satu barisnya (`stream_isatty(STDIN)`) bergantung pada terminal yang menjalankan test sehingga tidak diuji deterministik, ditutup lewat review |
| M15 (ulang) | T13, T26 | `#[SensitiveParameter]` dihapus dari `assertPassword()` setelah perubahan M-1 | merah (2) pada setelan bawaan DAN setelan CI; T13c tetap hijau (tidak bergantung pada atribut itu) |

## 6. Deviasi dari rencana (delapan; sama dengan ROADMAP G-356)

1. T14: kegagalan `grant()` merambat sebagai pengecualian (di CLI nyata penangan konsol Laravel menjawab exit 1); test memeriksa nol tulisan, bukan kode keluar 1.
2. Catatan event "Admin tambahan, ..." bila Admin aktif sudah ada dan `--allow-additional-admin` dipakai ("Admin pertama, ..." bila tidak).
3. `--reset-passwords` tetap menjalankan pemeriksaan konflik (akun latihan yang role atau tenantnya menyimpang menghentikan perintah) dan akun latihan terhapus lunak dianggap konflik.
4. Kata sandi selalu diminta, juga pada jalan ulang yang tidak menulis.
5. Kode tenant dinormalkan ke huruf besar; `--tenant=` kosong ditolak (bukan berarti semua tenant).
6. Pemeriksaan `uncompromised` dijalankan sebelum transaksi, kegagalan jaringannya dianggap lolos, TETAPI vendor melaporkan galat itu ke log dengan jejak berargumen mentah: dilindungi `ini_set` di `assertPassword()` + T13c (koreksi temuan M-1; versi putaran pertama keliru menulis "galat ditelan").
7. Perintah memakai `ConcurrencyFailure::detects()` dengan pesan umum, tanpa `attempt()`, dan `QueryException` non-konkurensi tidak dilempar ulang (pesan umum + SQLSTATE, exit 1).
8. `--reset-passwords` juga membuat akun latihan yang belum ada, lengkap dengan role dan tenant (rencana hanya menyebut penggantian hash akun yang ada).

Penambahan di luar rencana yang bukan deviasi: pintu akun latihan memeriksa `config('app.env')` selain `app()->environment()` (m-1), penolakan prompt bila STDIN bukan terminal (m-5), dan bentuk test berupa kelas PHPUnit yang dijalankan lewat Pest (sama dengan mayoritas test di repo).
