# Jalur D: rencana D.4b (preflight produksi, seeder, noindex produksi)

Disusun `arsitek-opus` 10 Desember 2026, issue #338. Isi di bawah adalah laporannya.

## Keputusan pemilik (10 Desember 2026, "setuju semua saran")

- Q1 = B: butir 10-12 GAGAL di production dan PERINGATAN di lingkungan lain; butir 13 dan 14 GAGAL di semua lingkungan.
- Q2 = A: hanya `debug` yang ditolak; templat produksi memakai `info`.
- Q3: aturan root disk lokal di dalam `public/` atau `storage/app/public` DITERIMA.
- Q5: flag `SEARCH_INDEXING_ENABLED` / `inventory.search_indexing.enabled`.
- Q6: data dummy hanya untuk `local`, `testing`, `staging` (daftar izin, dua sumber).
- Q4 tidak diperlukan: `zend.exception_ignore_args` PHP CLI di server sudah `1` (diperiksa 10 Desember 2026).
- Pemeriksaan sebelum merge (bagian (c)) sudah dilakukan di staging: empat sumber data benar, tanpa disk publik, `LOG_LEVEL=info`.

## Rencana D.4b (issue #338): preflight produksi, seeder, noindex produksi, templat `.env` produksi

Dasar: `docs/handoff/2026-12-06-jalur-d4-rencana.md` (P1, P2, P5 dan bagian "Pembagian checkpoint"), ROADMAP G-362, ADR-0015 "Syarat sebelum go-live". Saya hanya membaca berkas, tidak mengubah apa pun.

### Fakta yang mengubah cara membaca lingkup
1. **`ReferenceDataSeeder` dan `SampleMasterSeeder` belum ada.** Sekarang `database/seeders/DatabaseSeeder.php` memanggil 14 seeder langsung, termasuk `PartnerSeeder` dan `DonorSeeder`. Jadi D.4b membuat dua kelas baru, tidak mengganti nama kelas lama.
2. **Nomor butir 11 sampai 14 masih kosong.** Kunci yang sudah dipakai di `PreflightEvaluator`: 1-5, 6a-6d, 7, 8a, 8b, 9, 10, dan `pad`. Docblock evaluator dan `RunsDeployPreflight` perlu diperbarui.
3. **`db:seed` tidak dijalankan deploy otomatis.** `remote.sh` hanya menjalankan preflight, optimize, migrate, dan storage:link. Seed dijalankan manual lewat runbook (staging: `docs/deploy/runbook-staging.md` bagian 6 langkah 2). Runbook produksi baru dibuat di D.4c.
4. **Hanya Mitra dan Donatur yang benar-benar dummy.** Isinya orang fiktif, rekening "BCA 123-456-7890", dan nomor telepon. Seeder lain berisi data acuan "usulan K-7" (satuan, kategori, kata kunci, custom field, jenis pekerjaan, divisi, alasan pemindahan), data final (lokasi, status), atau data asli SY (`TenantIdentitySeeder`).
   - `DevUserSeeder` tidak dipanggil `DatabaseSeeder` dan sudah menolak jalan di luar `local`/`testing`.
   - Tidak ada akun yang dibuat seeder.
5. **Aturan disk privat sekarang tidak seragam.** `PurchaseOrderFiles::disk()` dan `VendorPhotoFiles::disk()` menolak disk publik (DA-8). `MaintenancePhotoFiles::disk()` tidak menolak apa pun. `GrantDocumentFiles` memakai konstanta `DISK = 'local'`.
6. **Satu jebakan `useEnvironment`.** Di test dan di server, `db:seed` di production meminta konfirmasi kecuali ada `--force`. Tanpa `--force`, seed berhenti diam-diam, dan test "0 Mitra" akan lulus palsu.

---

## (a) Berkas dan rancangan

| Berkas | Rancangan | Tingkat |
|---|---|---|
| `app/Support/Deploy/PreflightInput.php` | Tambah fakta: `sessionSecure` (bool, `config('session.secure') === true`), `logLevels` (peta kanal => level), `dataSources` (peta label => `null` atau nama kelas pengecualian), `privateDisks` (peta kunci => nama, terdefinisi, driver, visibility, root), `publicPath`, `publicStorageRoot`. Tanpa nilai bawaan; `WebHealthCheckTest::input()` ikut diperbarui. | A |
| `app/Support/Deploy/PreflightFactsGatherer.php` | (1) Konstanta `DATA_SOURCE_CONTRACTS` berisi empat kontrak: `DashboardDataProvider`, `TaskProvider`, `AssetUsageProvider`, `DonorVisibilityProvider`. Tiap kontrak di-`app()->make()` dalam `try/catch Throwable`; yang disimpan hanya nama kelas pengecualian, tidak pernah pesannya. Aturan sumber data tetap satu sumber di `AppServiceProvider::resolve*Provider`, tidak disalin. (2) Konstanta `PRIVATE_DISKS`: `maintenance_photo` => `inventory.maintenance_photo_disk`, `purchase_order` => `inventory.purchase_order_disk`, `vendor_photo` => `inventory.vendor_photo_disk`, `grant_document` => `GrantDocumentFiles::DISK`. Root dibaca lewat `realpath`, dengan cadangan nilai mentah. (3) Level log: kanal `logging.default`; kanal `stack` diurai ke anggotanya; kanal tanpa kunci `level` dilewati. Pengumpul tidak boleh melempar apa pun, karena `/up` juga memakainya. | A |
| `app/Support/Deploy/PreflightEvaluator.php` | Tambah `targetsProduction()` = `appEnv === 'production' \|\| expectEnv === 'production'` (predikat butir 7 yang dipindah; perilaku sama). Butir baru: **10** GAGAL bila `targetsProduction()`, selain itu PERINGATAN (parameter `strict` di web tetap). **11** `session.secure`: GAGAL di production, PERINGATAN di lain. **12** level log: ada kanal ber-level `debug` (tanpa beda huruf besar-kecil) = GAGAL di production, PERINGATAN di lain; detail hanya nama kanal dan level. **13** sumber data: ada kontrak yang melempar = GAGAL; detail hanya label dan nama kelas. **14** disk privat: GAGAL bila disk tidak terdefinisi, bernama `public`, ber-`visibility` `public`, atau (driver `local`) root berada di dalam `public_path()` atau `storage_path('app/public')`. Detail hanya kunci konfigurasi dan alasan singkat, TIDAK PERNAH jalur root (jalur memuat HOME, dan log Actions repo publik). `evaluateWeb()` TIDAK berubah (subset 1, 3, 5, 8a, 10). | A |
| `app/Support/Files/PrivateDiskRule.php` (baru) | Fungsi murni `declaredPublic(string $name): bool` (nama `public` atau visibility `public`). Dipakai `PurchaseOrderFiles::disk()`, `VendorPhotoFiles::disk()` (perilaku identik), dan evaluator. Pemeriksaan root hanya di evaluator. | B |
| `app/Console/Commands/DeployPreflight.php` | Hanya docblock. | C |
| `database/seeders/ReferenceDataSeeder.php` (baru) | 12 seeder lama dengan urutan sama, tanpa Partner dan Donor. | A |
| `database/seeders/SampleMasterSeeder.php` (baru) | `allowed()` = `app()->environment(['local','testing','staging'])` DAN `in_array(config('app.env'), [...], true)`, pola dua sumber D.2 (T19e). Bila tidak diizinkan: cetak "dilewati" lalu kembali. Bila diizinkan: panggil `PartnerSeeder` dan `DonorSeeder`. | A |
| `PartnerSeeder`, `DonorSeeder` | Baris pertama `run()` memanggil `SampleMasterSeeder::allowed()` (pertahanan untuk `--class=` langsung). | A |
| `DatabaseSeeder.php` | `call([ReferenceDataSeeder::class, SampleMasterSeeder::class])`. Penjaga DS2 tetap berlaku: tidak menyebut DemoData atau DemoGate. | A |
| `app/Support/Deploy/SearchIndexing.php`, `config/inventory.php` | `allowed()` = `config('app.env') === 'production' && config('inventory.search_indexing.enabled') === true`. Konfigurasi `'search_indexing' => ['enabled' => env('SEARCH_INDEXING_ENABLED', false) === true]`, pola `demo_accounts`. Docblock `NoIndexOutsideProduction` dan `RobotsController` diperbarui; nama kelas tidak diganti. | B |
| `docs/deploy/env.production.example` (baru) | Lihat (b) E1. Tanpa rahasia, IP, nama pengguna hosting, atau jalur HOME. Komentar tidak boleh memuat angka bertitik empat, karena W10 akan menangkapnya sebagai IPv4. | B |
| `docs/deploy/env.staging.example` | Tambah `SEARCH_INDEXING_ENABLED=false`, supaya kunci kedua templat sama persis (E2). | C |
| Dokumen | Butir di CLAUDE.md untuk `SearchIndexing` ("hanya `APP_ENV` PERSIS production") dan butir 10 ("hanya PERINGATAN di CLI"); baris D.4b di ROADMAP + G-363; `docs/handoff/...-jalur-d4b-bukti.md`. | C |

Tidak ada perubahan `remote.sh`, `build-package.sh`, workflow, migrasi, kapabilitas, atau seed matriks (tetap 3 / 7 / 58 / 183). Karena itu tidak ada test B (sandbox bash), dan tidak ada test M baru.

---

## (b) Katalog test

Jenis: F = fitur SQLite, S = statis. Setiap test wajib dibuktikan merah lewat mutasi lokal. Regresi wajib tetap hijau: grup `mysql` `DeployPreflightMySqlTest::test_p12` (asersinya `failed` minus {2, 8a, 8b} harus kosong, jadi 13 dan 14 tidak boleh gagal di CI), DS1-DS3, StagingAccountsGate, PermissionMatrixSeedTest, seluruh test PO dan foto vendor (refaktor disk).

### Preflight (P20-P32, `DeployPreflightTest` atau `ProductionPreflightTest` baru)

| No | J | Data awal | Hasil konkret | Dicegah | Hindari lulus palsu | Mutasi merah |
|---|---|---|---|---|---|---|
| P20 | F | `configureDeployment('production')` diperluas: `session.secure=true`, `logging.default=daily`, level `info`, empat sumber `fixture`/`fixture`/`domain`/`fixture`, disk bawaan `local`; PHP palsu dengan ignore_args `'1'` | exit 0; status `10`..`14` semuanya `OK`; `failed=[]` | Butir hilang diam-diam | Periksa KUNCI `11`..`14` ADA di peta status (tidak cukup `failed` kosong). Test TANPA `RefreshDatabase`, supaya terbukti butir 13 tidak butuh tabel (preflight jalan sebelum migrasi pertama). | Hapus `$this->dataSources(...)` dari `evaluate()` |
| P21 | F (provider) | production; ignore_args `'0'`, `'Off'`, `'false'`, `''` / `'1'`, `'On'`, `'yes'`, `'2'` | `GAGAL` (exit 1, `failed=['10']`) / `OK` | Kebocoran argumen jejak di CLI produksi | Asersi `failed` persis `['10']` | Panggil `exceptionIgnoreArgs($input, false)` tanpa cabang production |
| P22 | F | (a) staging, `'0'`; (b) APP_ENV staging + `--expect-env=production`, `'0'` | (a) `PERINGATAN`, exit 0 (P17 lama tetap); (b) `10` berstatus `GAGAL` (bersama `6c`) | Staging ikut merah; predikat berbeda dari butir 7 | Test P10, P10b, dan P10c lama tetap hijau sesudah refaktor `targetsProduction` | Ganti predikat jadi `appEnv` saja: (b) merah |
| P23 | F | production `session.secure` = `null`, `false`; staging `null` | production: `failed=['11']`; staging: `PERINGATAN`, exit 0 | Cookie sesi lewat HTTP | Set `session.secure` lewat `config()` eksplisit (phpunit tidak menyetelnya) | `=== true` diganti `(bool)`: kasus string `'0'` yang diisi lewat config jadi lolos (tambah kasus ini) |
| P24 | F (provider) | production: kanal `daily` level `debug`, `DEBUG`; `stack` berisi `['single','daily']` dengan `daily=debug`; level `info`, `warning`, `error`; staging `debug` | `debug`, `DEBUG`, dan stack = `failed=['12']`, detail memuat `daily=debug`; tiga level lain `OK`; staging `PERINGATAN` | `LOG_LEVEL` kosong (bawaan `debug`) masuk produksi | Set `logging.default` eksplisit; kasus stack wajib ada | Baca `logging.channels.single.level` saja: kasus stack merah |
| P25 | F (provider) | Satu per kasus: dashboard `''`, `domain`, `bogus-sumber-q7`; task `domain`; asset_usage `fixture`; donor `domain`. Diulang di production DAN staging. Kontrol: konfigurasi benar | `failed=['13']`; detail memuat label (mis. `dashboard`) dan nama kelas pengecualian; keluaran TIDAK memuat `bogus-sumber-q7`. Kontrol: `OK` | Layar Dashboard/Tugas Saya 500 di produksi (P1) | `app()->forgetScopedInstances()` dan `forgetInstance(kontrak)` sebelum perintah dijalankan, kalau tidak instans lama yang sehat dipakai | Tangkap hanya `DashboardDataSourceException`: kasus donor membuat exit 2 (galat) |
| P26 | S | Refleksi `AppServiceProvider`: method `resolve*Provider` dan tipe kembaliannya | Himpunan tipe kembalian = himpunan `DATA_SOURCE_CONTRACTS`; jumlah ≥ 4 | Provider baru tanpa butir 13 | Asersi jumlah ≥ 4, supaya refleksi yang kosong tidak lulus | Hapus satu kontrak dari konstanta |
| P27 | F (provider) | Satu per kasus (production): `maintenance_photo_disk='public'`; `purchase_order_disk='tidak-ada'`; `vendor_photo_disk` = disk uji ber-`visibility public`; `maintenance_photo_disk` = disk uji `local` dengan root `public_path('unggah')`; root `storage_path('app/public/x')`. Kontrol: disk uji root `storage_path('app/private-uji')` | `failed=['14']` persis, detail memuat kunci (mis. `maintenance_photo`); kontrol `OK`; keluaran TIDAK memuat string root | Foto atau berkas PO terbuka lewat `/storage` | Root dirakit dengan pemisah campuran (`/` dan `\`) supaya jalan di Windows | Hapus pemeriksaan root; cetak root di detail |
| P28 | F | Pengumpul fakta | Kunci `privateDisks` persis `[maintenance_photo, purchase_order, vendor_photo, grant_document]` | BA hibah luput | - | Hapus `grant_document` |
| P29 | F | `PrivateDiskRule` vs `PurchaseOrderFiles::disk()` dan `VendorPhotoFiles::disk()` | `public` dan visibility `public`: keduanya melempar `LogicException` dan evaluator `GAGAL`; `local`: lolos | Dua aturan menyimpang | Test PO dan foto vendor lama tetap hijau | Kembalikan cek lama di salah satu kelas lalu ubah aturan bersama: merah |
| P30 | F | production dengan semua butir baru salah | `failed=['10','11','12','13','14']`, teks `Preflight GAGAL: 5 butir` | Berhenti di butir pertama | - | `return` dini |
| P31 | F | production; pengecualian sumber data berpesan `rahasia@host`; disk root `/home/<penguji-rahasia>/x` | Keluaran tidak memuat `rahasia@host` maupun `penguji-rahasia` | Kebocoran ke log publik | Jangan memakai pola `u`+9 angka di berkas test | Cetak `getMessage()` |
| H11 | F (`WebHealthCheckTest`) | `useEnvironment('production')`; probe dan PHP OK; butir 11-14 semuanya salah (sumber `bogus`, disk `public`, `debug`, secure false) | `/up` 200; probe terpanggil 1 kali | `/up` 500 lalu rollback karena butir khusus CLI; pengumpul melempar | Hitung panggilan probe (bukan dilewati) | Tambah `dataSources` ke `evaluateWeb()`; hapus `try/catch` di pengumpul |

### Seeder (SD1-SD8, `ProductionSeedTest` baru)

| No | J | Data awal | Hasil | Dicegah | Hindari lulus palsu | Mutasi |
|---|---|---|---|---|---|---|
| SD1 | F | testing; `seed(DatabaseSeeder)` | 3 / 7 / 58 / 183; nama Mitra (withTrashed) persis {CV Berkah Teknik, Toko Sumber Rejeki}; Donatur {Keluarga Santoso, Bapak Hartono} | Test lama dan demo:seed rusak | - | `allowed()` selalu false |
| SD2 | F | production di KEDUA sumber; `Artisan::call('db:seed', ['--force' => true])` | 3 / 7 / 58 / 183; Mitra 0 dan Donatur 0 (withTrashed); acuan tetap ada: Lokasi kode `99` per tenant (3), Alasan Pemindahan 10 per tenant, Peminjam internal 2 per tenant, status sebanyak seeder | Dummy masuk produksi | WAJIB `--force` dan asersi acuan, karena tanpa `--force` seed batal diam-diam dan "0 Mitra" lulus palsu | Hapus cabang di `SampleMasterSeeder` |
| SD3 | F | staging di kedua sumber | Mitra 2, Donatur 2 | Staging berubah (P2) | - | Allowlist tanpa `staging` |
| SD4 | F (provider) | `app()->environment` staging + `app.env` production; dan sebaliknya | Mitra 0 | `--env=staging` di server produksi | Isi kedua sumber lewat `useEnvironment` lalu timpa satu | Periksa satu sumber saja |
| SD5 | F (provider) | `prod`, `Production`, `''` (kedua sumber) | Mitra 0 | Salah ketik membuka dummy | - | Ganti dengan `! isProduction()` |
| SD6 | F | production; `db:seed --class=SampleMasterSeeder`, `--class=PartnerSeeder`, `--class=DonorSeeder`, semuanya `--force` | 0 / 0 | Jalan pintas `--class` | - | Penjaga hanya di `DatabaseSeeder` |
| SD7 | F | production; seed dua kali | Angka identik, Mitra 0 | Seed ulang tidak idempoten | - | - |
| SD8 | S | Teks berkas seeder | `ReferenceDataSeeder` = 12 kelas dengan urutan lama; `SampleMasterSeeder` = [Partner, Donor]; `DatabaseSeeder` = [Reference, SampleMaster] | Seeder acuan tertinggal | - | Hapus `MasterStatusSeeder` dari daftar |

### Noindex (ubah N2, N6, N10; tambah N11-N13, `NoIndexTest`)

| No | J | Data | Hasil | Mutasi |
|---|---|---|---|---|
| N2' | F | production, flag bawaan | Header `noindex, nofollow`; robots `Disallow: /` | Kembalikan aturan lama |
| N11 | F | production + `inventory.search_indexing.enabled=true` | Tanpa header; robots `Disallow:` kosong | `allowed()` selalu false |
| N12 | F | staging + flag true | Tetap noindex | `&&` diganti `\|\|` |
| N10' | F | Tabel env × flag (`production`/`Production`/staging × true/false) | Hanya (`production`, true) = true | - |
| N13 | F | env `SEARCH_INDEXING_ENABLED` = `true`, `(true)`, `1`, `yes`, `"TRUE "`, lalu konfigurasi dimuat ulang (pola `StagingAccountsGateTest`) | Hanya `true` dan `(true)` yang menghasilkan true | `=== true` dihapus |

N5 (portal) tetap seperti sekarang.

### Templat (E1-E3)

- **E1 (S).** `Dotenv::parse(env.production.example)` harus memuat persis:
  - `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://aset.parokisaya.com`
  - `APP_KEY=''`, `DB_PASSWORD=''`, `GEMINI_API_KEY=''`
  - `DB_CONNECTION=mysql`, `LOG_LEVEL=info`, `SESSION_SECURE_COOKIE=true`, `PORTAL_SECURE_COOKIE=true`
  - `INVENTORY_DEMO_ACCOUNTS=false`, `SEARCH_INDEXING_ENABLED=false`, `INERTIA_SSR_ENABLED=false`
  - `MAIL_MAILER=log` (P8); `DASHBOARD`/`TASK`/`DONOR_VISIBILITY_DATA_SOURCE=fixture`, `ASSET_USAGE_DATA_SOURCE=domain` (P1)
  - Tanpa kunci `*_DISK=public`.

  Mutasi: ubah satu nilai.
- **E2 (S).** Himpunan kunci templat produksi = himpunan kunci templat staging. Mutasi: hapus satu kunci.
- **E3 (S).** W10 dan W10d yang sudah ada otomatis memindai berkas baru. Tambah asersi bahwa `env.production.example` benar-benar ada di daftar pindaian. Mutasi: sisipkan nama pengguna hosting palsu (`u` diikuti 9 angka) di berkas lokal, harus merah.

---

## (c) Dampak ke deploy staging bila di-merge

- **Butir 10-12 di staging hanya PERINGATAN**, jadi tidak membuat staging merah.
- **Butir 13 dan 14 GAGAL di semua lingkungan** (saran saya, lihat Q1). Staging hanya merah bila `shared/.env` staging tidak memuat keempat `*_DATA_SOURCE` yang sah, atau menunjuk disk publik.
  - Kegagalan itu terjadi di `prepare`, sebelum `optimize`, `migrate`, dan `activate`. Rilis lama tetap melayani, tanpa gangguan; hanya job yang merah.
- `/up` tidak berubah, karena `evaluateWeb` tetap subset. Syaratnya, pengumpul fakta tidak boleh melempar (dijaga H11).
- Noindex staging tidak berubah. Seeder tidak dijalankan deploy.

**Tugas pemilik sebelum merge:**
1. Di server staging, periksa (nilainya bukan rahasia): `grep -E '^(DASHBOARD|TASK|ASSET_USAGE|DONOR_VISIBILITY)_DATA_SOURCE=|_DISK=' shared/.env`. Harus fixture/fixture/domain/fixture, dan tanpa disk `public`.
2. Buka log deploy staging terakhir dan baca baris `[...] 10 zend.exception_ignore_args ... CLI`.
   - Produksi memakai biner `PHP_BIN` CLI yang sama dan pengguna Unix yang sama (P7).
   - Bila di sana tertulis `PERINGATAN`, deploy produksi pertama (D.4d) akan GAGAL di butir 10 sesudah D.4b. Lihat Q4.
   - Catatan: yang sudah terbukti 10 Desember adalah PHP WEB staging, belum PHP CLI.

---

## (d) Pertanyaan untuk pemilik dan bentrok dokumen

Tidak ada bentrok yang menghentikan pekerjaan. Ada dua teks yang wajib disinkronkan di PR yang sama, bukan bentrok:
- CLAUDE.md butir "Penanda rilis dan kesehatan web" dan G-362 (a) berbunyi "butir 10 hanya PERINGATAN di CLI". D.4b (sesuai rencana D.4 yang sudah disetujui) mengubahnya menjadi GAGAL di CLI bila production.
- CLAUDE.md butir Deploy menulis `SearchIndexing::allowed()` "hanya `APP_ENV` PERSIS `production`". P5 menambah flag.

| No | Pertanyaan | Pilihan | Saran |
|---|---|---|---|
| Q1 | Rencana menyebut 11-14 sebagai "butir preflight produksi" tetapi tidak menyebut perilakunya di staging (dokumen tidak menjawab). | A: 11-14 GAGAL hanya di production. B: 10-12 GAGAL di production dan PERINGATAN di lain; 13-14 GAGAL di semua lingkungan. | **B.** Sumber data yang salah atau disk publik membuat aplikasi rusak di lingkungan mana pun. Risikonya ke staging hanya job merah tanpa gangguan layanan. |
| Q2 | Ambang `LOG_LEVEL` (dokumen tidak menjawab). | A: hanya `debug` ditolak. B: minimal `warning`. | **A**, dengan templat `info`. Aplikasi sengaja menulis `Log::info` untuk penolakan domain (pola `report()`), jadi B akan menghilangkan catatan itu. |
| Q3 | Butir 14: aturan tambahan "root disk lokal tidak boleh di dalam `public/` atau `storage/app/public`" melampaui DA-8, yang hanya memeriksa nama dan visibility. | Terima / tolak. | **Terima** sebagai default arsitek. Tanpa aturan ini, disk "privat" yang rootnya di `public/` lolos pemeriksaan. |
| Q4 | Bila `zend.exception_ignore_args` PHP CLI di Hostinger ternyata 0 dan tidak dapat diubah lewat hPanel. | A: `remote.sh` memanggil artisan produksi dengan `-d zend.exception_ignore_args=1` (perubahan tingkat A, masuk D.4c). B: butir 10 di CLI kembali PERINGATAN. | Periksa dulu (tugas c-2). Bila memang 0, pilih **A**. Perintah SSH manual sudah melindungi diri lewat `assertPassword`. |
| Q5 | Nama flag noindex. | `SEARCH_INDEXING_ENABLED` / `inventory.search_indexing.enabled` | Default arsitek; cukup dikonfirmasi. |
| Q6 | Siapa yang boleh mendapat data dummy. | Allowlist {local, testing, staging} di kedua sumber, atau "bukan production". | **Allowlist.** Salah ketik nama lingkungan tidak membuka data dummy. |

**Catatan risiko, bukan untuk membuka ulang keputusan:**
- **P1, visibilitas Donatur JP/AG lewat fixture.** Donatur yang dibuat Admin JP atau AG di produksi tidak akan tampil di Master Donatur tenant itu. `FixtureDonorVisibilityProvider` mencocokkan nama dengan `database/fixtures/donor-visibility/{JP,AG}.php`, yang hanya berisi nama fiktif. Ini akan terasa begitu aset asli mulai dimasukkan (P3).
- **Data acuan usulan K-7 tetap ikut ke produksi** (satuan, kategori, kata kunci, custom field, jenis pekerjaan, divisi). Divisi `Liturgi` dan `Admin` di-seed ke ketiga tenant, padahal docblock `TenantMasterSeeder` merujuk BR-62 hanya untuk Kapel JP. Ini di luar D.4b; Admin bisa membuang barisnya.
- **`MaintenancePhotoFiles::disk()` belum punya penjaga disk publik saat aplikasi berjalan.** Preflight butir 14 menutup celah ini di waktu deploy. Penjaga saat berjalan belum masuk lingkup.

**Berkas yang relevan** (relatif terhadap akar repo):
- Kode: `app\Support\Deploy\PreflightEvaluator.php`, `app\Support\Deploy\PreflightFactsGatherer.php`, `app\Support\Deploy\PreflightInput.php`, `app\Support\Deploy\SearchIndexing.php`, `app\Providers\AppServiceProvider.php` (sekitar baris 127-210), `config\inventory.php`
- Seeder: `database\seeders\DatabaseSeeder.php`, `database\seeders\PartnerSeeder.php`, `database\seeders\DonorSeeder.php`
- Kelas berkas: `app\Support\Maintenance\MaintenancePhotoFiles.php`, `app\Support\PurchaseOrders\PurchaseOrderFiles.php`, `app\Support\VendorWork\VendorPhotoFiles.php`, `app\Support\Transfers\GrantDocumentFiles.php`
- Test: `tests\Concerns\RunsDeployPreflight.php`, `tests\Feature\Deploy\DeployPreflightTest.php`, `tests\Feature\Deploy\WebHealthCheckTest.php`, `tests\Feature\Deploy\NoIndexTest.php`, `tests\Support\WorkflowGuard.php`
- Dokumen: `docs\deploy\env.staging.example`, `docs\deploy\runbook-staging.md`
