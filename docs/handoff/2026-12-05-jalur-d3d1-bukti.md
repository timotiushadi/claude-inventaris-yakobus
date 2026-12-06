# Bukti D.3d-1: perintah `demo:seed` dan data contoh staging, PR pertama (jalur D)

5 Desember 2026, issue #334, branch `feat/334-demo-data-seeder` (dari `main` 0e63747), tingkat A (menyentuh penulis data lewat banyak penulis resmi, isolasi tenant, dan pintu lingkungan). Keputusan: ROADMAP G-360 (pemilik menyetujui rencana beserta semua default Q1-Q12 pada 5 Desember 2026), bukti dan keputusan di luar instruksi: G-361. Tanpa migrasi, tanpa kapabilitas baru (seed tetap 58 / 183), tanpa dependensi baru, tanpa perubahan klien, tanpa perubahan penulis resmi, `PreflightEvaluator`, `DeployPreflight`, `DatabaseSeeder`, atau seeder matriks. PR kedua (Purchase Order, pekerjaan vendor, pembayaran, usulan status) BELUM dikerjakan; kerangka sudah menyiapkan tempatnya (`DemoDataSeeder::STEPS`).

## 1. Hasil

`php artisan demo:seed` pada database segar (SQLite, uji) selesai dengan kode keluar 0 dan menulis, per tenant (angka dari test dengan nilai literal):

| Tenant | Ruangan | Jenis Barang | Peminjam eksternal | Aset | Perubahan status | Pemindahan | Peminjaman terbuka / kembali | Jadwal | Catatan pemeliharaan |
|---|---|---|---|---|---|---|---|---|---|
| SY | 14 | 25 | 3 | 40 | 3 | 8 | 3 / 2 | 6 | 4 |
| JP | 3 | 8 | 1 | 8 | 1 | 1 | 1 / 0 | 1 | 1 |
| AG | 3 | 8 | 1 | 8 | 0 | 1 | 1 / 0 | 1 | 1 |

Tambahan: `asset_drafts` 0 dan `inter_tenant_transfers` 0 di semua tenant; total 56 aset; SY punya satu Input Massal 10 Kursi Umat (nomor berurutan) dan 8 baris `asset_transfers` (3 pemindahan tunggal, 1 dibatalkan lewat koreksi `cancelTransfer` sehingga menambah satu baris pembatalan, dan 4 pemindahan massal satu `transfer_batch_id`). Hari beku test: Kamis 10 Desember 2026 pukul 10.00 WIB. Pada hari itu: tepat satu peminjaman terlambat 5 hari (`LoanTiming`: `overdue`, `days_overdue` 5; `AssetLoanBuilder::overdue()` 1 di SY), dua peminjaman sudah kembali, dua peminjaman berjalan dengan sisa 9 dan 10 hari (margin presentasi, bagian 9 M1), jadwal pemeliharaan SY 2 terlambat, 2 jatuh tempo bulan ini (18 Desember = hari jalan + 8), 2 nanti (10 Maret 2027 dan 20 Mei 2027), JP 1 terlambat, AG 1 terlambat. Waktu satu jalan penuh di SQLite: sekitar 1 detik; jalan ulang: 0 tulisan.

## 2. Perubahan

| Berkas | Isi |
|---|---|
| `app/Console/Commands/DemoSeed.php` | Perintah `demo:seed`: cek `DemoGate`, panggil `DemoDataSeeder`, cetak ringkasan "dibuat N, sudah ada M" per tenant dan jenis; galat basis data hanya SQLSTATE, pengecualian tak terduga hanya nama kelas (+ `report()`), tanpa model/`::query`/`DB::`/penulisan (DS1) |
| `app/Exceptions/DemoDataException.php` | Penolakan terstruktur: `gateClosed`, `busy`, `checkFailed(daftar temuan)`, `stepFailed(tenant, tahap, subjek, alasan)` |
| `app/Support/DemoData/DemoDataSeeder.php` | Orkestrator: pintu, `Cache::lock('demo:seed')`, fase periksa atas SELURUH rencana (semua tenant) lalu tahap tulis per tenant (SY, JP, AG), konteks tenant dipasang `set($tenant, remember: false)` dan dipulihkan di `finally` (juga bila semula kosong) |
| `app/Support/DemoData/DemoPlanChecker.php` | Fase periksa tanpa menulis (lihat bagian 4, DM5 sampai DM8) |
| `app/Support/DemoData/DemoCatalog.php` | Data murni (tanpa kueri/waktu/penulis); harga string "x.yy"; tanggal relatif dalam hari (offset) |
| `app/Support/DemoData/DemoGate.php`, `DemoRun.php`, `DemoResult.php`, `DemoTenantRun.php`, `DemoLookup.php` | Pintu (membungkus `demoAccountsAllowed()`), hari beku (`date()`, `dateWithinMonth()`), penghitung, keadaan per tenant, pencari master bersama baca-saja |
| `app/Support/DemoData/Steps/` | `DemoMasterStep` (SATU-SATUNYA pembuat model langsung: `Location`, `MasterItem`, `Borrower`), `DemoAssetStep` (draft + `finalizeMany` + `changeManually`), `DemoMovementStep` (`move`, `moveMany`, `cancelTransfer`, peminjaman, pengembalian), `DemoMaintenanceStep` (jadwal, catatan) |
| `tests/Feature/DemoData/` | 7 berkas, 76 test (bagian 3; 59 sebelum putaran review akhir, bagian 9) |
| `tests/Concerns/BuildsDemoWorld.php`, `tests/Support/FailingAssetFinalizer.php`, `tests/Fixtures/DemoGuards/` | Perkakas dan fixture kontrol positif penjaga statis |
| `tests/Feature/Users/InitialAccountSingleWriterGuardTest.php` | G4: `Support/DemoData/DemoGate.php` ditambahkan SADAR ke daftar berkas yang boleh menyebut penyedia akun latihan (bagian 6, butir 1) |
| `docs/deploy/runbook-staging.md` | Bagian 6b "Data contoh" dan dua butir di bagian 9 |
| `docs/ROADMAP.md`, `CLAUDE.md` | G-360, G-361, baris checkpoint D.3d-1; satu butir konvensi |

## 3. Katalog test (semua dengan angka LITERAL, bukan konstanta katalog)

Perintah (versi POLOS; reporter ringkas lingkungan agent menyembunyikan peringatan PHPUnit, jadi kode keluar dan keluaran polos yang menentukan): `env -u CLAUDECODE -u CLAUDE_CODE_ENTRYPOINT -u AI_AGENT php -d opcache.enable_cli=0 vendor/bin/phpunit --fail-on-warning --fail-on-risky --fail-on-deprecation --fail-on-notice tests/Feature/DemoData tests/Feature/Users/InitialAccountSingleWriterGuardTest.php`: **81 test (76 DemoData + 5 G4/akun awal), 79 lulus, 2 dilewati (kedua test grup `mysql` di SQLite), 1633 assertion, kode keluar 0**. Grup `mysql` lokal: 2 test lulus, 30 assertion, kode keluar 0 (bagian 5). Katalog di bawah memuat tambahan putaran review akhir (bagian 9) yang ditandai "(putaran review)".

| ID | Berkas | Yang dibuktikan |
|---|---|---|
| DM1, DM2, DM3, DM3b, DM3c, DM3d | `DemoSeedGateTest` | Flag mati, `production`, `--env` yang hanya mengubah satu sumber lingkungan (dua arah), flag bukan boolean asli (`'true'`, `1`, `'1'`, `'yes'`), dan `testing`: exit 1, pesan pintu, dan NOL INSERT/UPDATE/DELETE (`DB::listen`) serta nol aset |
| DM4 | `DemoSeedGateTest` | Kontrol positif: data awal sama persis, pintu terbuka, exit 0, 56 aset |
| DM9 | `DemoSeedGateTest` | `Cache::lock('demo:seed')` dipegang: exit 1 "sedang berjalan", 0 tulisan; sesudah dilepas jalan normal dan kunci terlepas lagi |
| DM6 tenant keempat, DM6 tenant dihapus lunak, DM6 tenant keempat tanpa aset (putaran review, MINOR 1) | `DemoSeedCheckTest` | Aset nyata (tanpa penanda) di tenant di luar rencana menghentikan SEMUANYA: exit 1, 0 tulisan, aset itu tidak berubah, konteks tenant kembali kosong, pesan menyebut kode tenant ("Tenant ZY (dihapus lunak): ada 1 aset tanpa penanda [CONTOH]" untuk yang terhapus lunak); tenant keempat TANPA aset tidak menghalangi (kontrol, 56 aset). Tenant nonaktif lewat jalur kode yang sama (`check()` tidak menyaring `is_active` untuk pemeriksaan ini), tanpa test tersendiri |
| DM5 (3 test), DM6 (2 test), DM7, DM8, 4 test tambahan | `DemoSeedCheckTest` | Akun pelaku tidak ada, nonaktif, atau tanpa role di tenant; aset nyata di tenant yang diproses PALING AKHIR (AG) menghentikan SEMUANYA dan aset itu identik semua kolom; aset tanpa keterangan dihitung data nyata; sub-kategori rencana yang mewajibkan foto (lewat induk, BR-174); kode ruangan dipegang ruangan bernama lain; semua temuan dicetak sekaligus; tenant nonaktif; `APP_URL` kosong; `APP_URL` bukan https di staging; setiap penolakan = 0 tulisan |
| DM11 (2 test), DM12 (2 test), DM15, DM16 (4 data set), DM19, DM20 (2 test), DM23, DM24, DM25 | `DemoSeedDataTest` | Jumlah persis per tenant per tabel; tabel bersama tidak berubah; nomor aset `^(SY\|JP\|AG)-\d{3}-\d{6}-\d{4}$` dengan prefiks tenant, kode Kategori Induk, tahun perolehan, unik, urutan per (tenant, kategori) 1..n tanpa lubang, nomor aset tertentu dan 10 kursi berurutan; tepat satu peminjaman terlambat 5 hari, dua berjalan dengan sisa 9 dan 10 hari, dan dua kembali (DM15); rekomendasi pemeliharaan pada 10 Desember, 1 Desember, 24 Desember (pekan terakhir bulan, putaran review), dan 31 Desember (bulan ini tidak tergeser ke bulan depan, penilai per baris sepakat dengan scope per kueri); tanggal jatuh tempo persis (18 Desember untuk hari jalan 10 Desember) (DM16); **DM26 (putaran review)**: pada hari jalan + 7 (3 -> 10, 10 -> 17, dan 24 -> 31 Desember) hitungan terlambat tetap persis seperti hari jalan: 1 peminjaman dan 2 jadwal terlambat; riwayat status hanya pada aset rencana (sumber `manual`, catatan berpenanda); tenant setiap baris = tenant asetnya, Peminjam tenant yang sama dan eksternal, ruangan pemindahan milik tenant aset, konteks tenant kembali seperti sebelumnya (kosong dan terpasang); tanpa berkas di disk `public`/`local`; `qr_url` berawalan `https://staging.test/` dan `room_number` `SY-30-20`; `created_by`/`updated_by` SY = inventaris, JP dan AG = admin |
| DM14d, DM28 (putaran review) | `DemoSeedIdempotencyTest` | DM14d: draft berpenanda `[CONTOH]` milik pelaku yang tertinggal (proses mati) dibuang di awal jalan berikutnya; draft biasa pelaku yang sama, draft berpenanda milik orang lain, dan draft hibah tidak disentuh. DM28: perubahan status rencana tidak diulang bila petugas sudah mengembalikan aset ke Baik (catatan riwayat berpenanda yang sama sudah ada): 0 baris riwayat baru, status tetap Baik |
| DM13, DM14a, DM21, DM22 (2 data set) | `DemoSeedIdempotencyTest` | Jalan kedua: exit 0, 0 tulisan, SELURUH kolom sebelas tabel identik, keluaran "dibuat 0"; jalan yang putus pada finalisasi ke-5 (subkelas penulis): 4 aset utuh, 0 draft, konteks pulih, penghitung nomor = jumlah aset, jalan ulang dengan binding asli menghasilkan angka penuh; master buatan petugas (Jenis Barang "Kursi Lipat", ruangan "Aula Utama", peminjam "OMK Paroki") dipakai ulang tanpa berubah sekolom pun, tanpa ganda, dan tabel akun/mitra/donatur/kategori/status/role/audit bersama identik; galat basis data berbinding `RAHASIA-UJI` (SQLSTATE 23000 dan deadlock 40001): rahasia tidak ada di keluaran (dibandingkan tanpa spasi karena konsol membungkus baris) maupun di log, 0 draft |
| tiga test katalog (putaran review) | `DemoCatalogTest` | (1) `test_no_loan_return_or_maintenance_date_precedes_the_acquisition_of_its_asset`: tanggal peminjaman, pengembalian (tidak mendahului peminjamannya dan tidak di masa depan), catatan pemeliharaan, dan `last_maintained_at` tidak mendahului tanggal perolehan asetnya, diperiksa untuk SELURUH katalog pada tiga hari jalan (1, 10, dan 31 Desember); (2) `test_every_catalog_schedule_has_a_due_date_rule`: setiap jadwal katalog punya `due_offset` atau `due_this_month`; (3) `test_the_maintenance_step_rejects_a_schedule_without_a_due_date_rule_and_never_falls_back_to_this_month`: tahap pemeliharaan menghitung `due_this_month` = hari jalan + 8 (18 Desember), `due_offset` -4 = 6 Desember, dan melempar `LogicException` bila keduanya kosong (tidak jatuh diam-diam ke "bulan ini"). Margin "tepat waktu" (rencana kembali paling cepat hari jalan + 9) dijaga DM15 dan DM26, bukan test katalog |
| konsistensi katalog | `DemoCatalogTest` | Ukuran katalog persis; 40/8/8 aset dengan jumlah Input Massal; rujukan ruangan, jenis barang, peminjam, aset saling menemukan; kunci unik; harga "x.yy"; tanggal perolehan sebelum 1 Desember 2026; penanda di semua kunci idempoten; satu aset satu peminjaman dan satu jadwal; pelaku tiap tenant adalah akun di `InitialAccountProvisioner::DEMO_ACCOUNTS` yang memegang role di tenant itu; status di katalog = `['RUSAK_BERAT', 'RUSAK_RINGAN' x3]` |
| DS1 (2), DS2 (4), DS3 (4), DS4 | `DemoDataGuardTest` | Penjaga statis (bagian 4a); DS2 bertambah dua test pada putaran review (pemindai artefak deploy dan kontrol positif polanya) |
| DM-M1, DM-M1b (putaran review) | `DemoSeedMySqlTest` | Dua jalan berturut-turut di server sungguhan tanpa transaksi pembungkus; hanya driver `mysql` diterima (ADR-0015 melarang `mariadb`); DM-M1b: pada hari jalan + 7 di kolom DATE asli hitungan terlambat tetap 1 peminjaman dan 2 jadwal (bagian 5) |

## 4. Bukti merah (mutasi lokal, tidak di-commit)

Semua dijalankan dengan `php -d opcache.enable_cli=0`, satu mutasi pada satu waktu, berkas dipulihkan lalu dibandingkan baris-per-baris dengan salinan sebelum mutasi (`diff -r`/`cmp`; berkas yang sudah ada di git diperiksa `git diff`): tidak ada sisa mutasi. Kolom kanan = test yang menjadi merah.

| Mutasi | Test merah |
|---|---|
| `DemoGate::allows()` selalu `true` | DM1, DM2, DM3, DM3b, DM3c, DM3d (DM4 dan DM9 tetap hijau) |
| Penyedia pintu: hapus pemeriksaan `config('app.env')` | DM3 |
| Penyedia pintu: hapus pemeriksaan `app()->environment()` | DM3b |
| Penyedia pintu: `== true` bukan `=== true` | DM3c |
| Penyedia pintu: hapus KEDUA pemeriksaan lingkungan | DM2, DM3, DM3b, DM3d |
| Lewati pemeriksaan akun pelaku | DM5 (3 test) dan "semua temuan sekaligus" |
| Lewati pemeriksaan aset tanpa penanda | DM6 (kedua test; SY dan JP ikut tertulis) |
| Pemeriksaan Wajib Foto dimatikan | DM7 (79 tulisan sebelum gagal di tengah) dan "semua temuan sekaligus" |
| Pemeriksaan nama ruangan dimatikan | DM8 |
| Pemeriksaan `APP_URL` kosong dimatikan / pemeriksaan https dimatikan / pemeriksaan tenant aktif dimatikan | masing-masing satu test yang bersangkutan |
| Hapus `Cache::lock` | DM9 |
| Hapus pencarian kunci idempoten aset | DM13, DM14a; DM-M1 di MySQL lokal (267 tulisan pada jalan ulang) |
| Hapus pembuangan draft yang gagal | DM14a dan DM22 (kedua data set) |
| Cetak `$e->getMessage()` di perintah | DM22 (kedua data set; percobaan pertama salah susun ternary dan tidak sah sebagai mutasi, diulang dengan baris terpisah) |
| `report($e)` pada `QueryException` | DM22 (kedua data set, lewat penegasan log) |
| Rencana kembali `mikrofon-b` = hari ini | DM15 |
| `dateWithinMonth()` tanpa `min()` | DM16, HANYA data set 31 Desember (satu test gagal) |
| Konteks tenant tidak dipulihkan di `finally` | DM20 (2 test) dan DM14a |
| `DB::table(...)` di perintah | DS1 |
| `DatabaseSeeder` memanggil `DemoDataSeeder` | DS2 |
| `DB::transaction` di `DemoAssetStep` | DS3 (penjaga pola terlarang) |
| `Asset::query()->create(...)` di `DemoAssetStep` | DS3 (penjaga tulisan model langsung) |
| Variabel `$token` di `DemoRun` | DS4 |
| `InitialAccountProvisioner::class` disebut di `DemoRun` | DS3 (hanya pintu yang menyebut) dan G4 lama |
| Jumlah Input Massal 9, bukan 10 | DM4, DM11, DM12 (2 test), DM13, DM14a, DM19, "total aset katalog" |
| Catatan status tanpa penanda | DM19 dan "status di katalog" |
| Jenis Barang tidak dipakai ulang | DM13 dan DM21 |
| Berkas ditulis ke disk `public` | DM23 |
| Skema URL tes dilepas (mutasi pada perkakas uji, bukan kode produksi) | DM24 |
| Pelaku SY diganti Admin | DM25, DM5 (2 test), "semua temuan sekaligus", test pelaku katalog |
| Rujukan ruangan katalog `99-99` | test rujukan katalog |
| Pembatalan pemindahan dibuang dari katalog | DM11 dan DM14a |

Yang TIDAK punya mutasi merah sendiri (dikatakan jujur): (a) bagian DM20 yang memeriksa tenant tiap baris, Peminjam, dan ruangan tujuan: yang menjaganya penulis resmi, bukan kode demo, jadi tidak ada baris di kode demo yang dapat dimutasi untuk membuatnya merah; yang terbukti merah hanya bagian pemulihan konteks; (b) bagian DM21 yang menegaskan tabel bersama/akun tidak berubah, dan DM11 `inter_tenant_transfers` 0: tidak ada kode demo yang menulisnya, jadi bagian ini menjaga regresi, bukan bukti merah; (c) DM12 sendiri (format nomor): tidak ada mutasi kode demo yang mengubah nomor tanpa menyentuh penulis nomor resmi; mutasi "jumlah massal 9" membuktikan penegasan urutan 1..n dan 10 kursi berurutan, dan mutasi "tulis model langsung" ditangkap DS3.

### 4a. Penjaga statis (`DemoDataGuardTest`)

Pemindai kode TANPA komentar (token PHP), nama berkas terkunci, kontrol positif dari `tests/Fixtures/DemoGuards/*.txt` (setiap baris fixture HARUS tertangkap dan gabungannya HARUS mencakup SETIAP pola, jadi pola yang berhenti menangkap membuat test merah):

- **DS1** perintah: tanpa `::query`, `DB::`, pemanggilan tulis, tulis statis, atau impor `App\Models\`; memanggil `DemoGate::allows()` SEBELUM `$seeder->run()`.
- **DS2** hanya `Console/Commands/DemoSeed.php` (dan isi `app/Support/DemoData`) yang menyebut penulis demo; tidak ada rujukan di seluruh `database/`, `routes/`, `bootstrap/`, `config/`. **Putaran review (MINOR 5):** string `demo:seed` (polanya `/demo\s*:\s*seed/i`, tahan spasi dan huruf besar) juga dipindai di `scripts/deploy/**`, `.github/workflows/**`, `composer.json`, `package.json`, dan `database/seeders/**`, dengan kontrol positif `tests/Fixtures/DemoGuards/deploy-references.txt` (6 baris, semuanya harus tertangkap).
- **DS3** `app/Support/DemoData`: pola terlarang (`DB::transaction`/`beginTransaction`/`commit`/`rollBack`, `DB::table`, `unlocking(`, `forceFill(`, `saveQuietly`/`deleteQuietly`, `withoutEvents(`, `runWithout(`, `withoutGlobalScope(s)`, `lockForUpdate`, `sharedLock`, `completeAfterSubmission`, `markInProgressByWorkSession`, `storeSigned/Confirmation/Payment`; **putaran review (NIT)**: `DB::connection(`, `DB::statement(`/`unprepared(`/`insert(`, panggilan dinamis `->$metode(` dan `->{'metode'}(`, `call_user_func`/`call_user_func_array`; kontrol positif di `writer-violations.txt` kini 26 baris); tulisan model langsung (`->create`, `::create`, `new <Model>`, `->save`, `->update`, `->delete`, dan sejenisnya) hanya potongan yang diizinkan per berkas (`Location`/`MasterItem`/`Borrower` di `DemoMasterStep`; `new AssetDraft`, `$draft->save()`, `$draft->delete()` di `DemoAssetStep`; `$this->schedules->save(` di `DemoMaintenanceStep`, yaitu penulis resmi `MaintenanceScheduleEditor::save`), dengan kontrol bahwa izin tidak bocor antarberkas dan nama mirip (`created(`, `new DemoRun(`) tidak salah tangkap; hanya `DemoGate` yang menyebut `InitialAccountProvisioner`.
- **DS4** dibuat sebagai larangan keras variabel bernama `*token*`/`*hash*`/`*secret*`/`*password*` di `app/Support/DemoData` (PR-1 tidak punya aliran rahasia; PR-2 yang memakai token vendor wajib menggantinya dengan penjaga `#[SensitiveParameter]` seperti K13).

## 5. Hasil pemeriksaan

| Pemeriksaan | Hasil |
|---|---|
| `vendor/bin/pint --dirty --format agent` | lulus |
| `vendor/bin/phpstan analyse --no-progress` | 0 kesalahan (level 7, tanpa komentar abaikan) |
| `tests/Feature/DemoData` + `InitialAccountSingleWriterGuardTest` (G4), phpunit POLOS dengan `--fail-on-warning --fail-on-risky --fail-on-deprecation --fail-on-notice` | **81 test: 79 lulus, 2 dilewati (kedua test grup `mysql` di SQLite), 1633 assertion, kode keluar 0** (76 DemoData + 5 G4) |
| Grup `mysql` lokal: `DB_CONNECTION=mysql DB_DATABASE=inventory_yakobus_test php -d opcache.enable_cli=0 vendor/bin/phpunit --fail-on-warning ... tests/Feature/DemoData/DemoSeedMySqlTest.php` | **lulus** (2 test, 30 assertion, sekitar 21 detik, kode keluar 0): driver `mysql`, `migrate:fresh` + seed + akun latihan, dua jalan berturut-turut tanpa transaksi pembungkus, angka sama dengan SQLite, tanpa nomor ganda, rekomendasi pemeliharaan dan keterlambatan pinjam pada kolom DATE asli memberi hitungan yang sama, jalan ulang 0 tulisan (DM-M1); DM-M1b: hari jalan + 7 memberi 1 peminjaman dan 2 jadwal terlambat pada kolom DATE asli. Merah bila pencarian kunci idempoten dilepas (DM-M1) atau offset lama dipakai (DM-M1b) |
| Penjaga lama terkait (Pest polos, flag `--fail-on-*` yang sama): `tests/Feature/VendorProposals`, `tests/Feature/WorkSessions`, `PolicyCapabilityGuardTest`, `tests/Feature/Users` (G1-G4 akun awal, perintah akun latihan), `UniqueViolationMessageGuardTest` | 295 test: 261 lulus, 34 dilewati (grup `mysql`), 2785 assertion, kode keluar 0 (catatan: `vendor/bin/phpunit` menolak berkas Pest, jadi penjaga lama dijalankan lewat `vendor/bin/pest`) |
| `tests/Feature/Deploy` (termasuk pemindai dokumen publik `scanPublicDocuments`), Pest polos | 239 test: 202 lulus, 37 dilewati (izin POSIX dan grup `mysql`; Windows), 1335 assertion, kode keluar 0, 183 detik |
| `vendor/bin/pint --dirty --format agent` dan `vendor/bin/phpstan analyse --no-progress` pada keadaan akhir kode | Pint lulus (kode keluar 0); PHPStan 0 kesalahan (kode keluar 0) |
| `migrate:fresh --seed` pada `inventory_yakobus_test` (BUKAN database pengembangan) lalu penghitung tinker | lihat bagian 5b |
| Seluruh suite polos (`vendor/bin/pest --fail-on-warning --fail-on-risky --fail-on-deprecation --fail-on-notice`) SESUDAH semua perubahan kode dan test | **4110 test: 3836 lulus, 274 dilewati (grup `mysql` dan izin POSIX), 37059 assertion, kode keluar 0, 568 detik.** Satu kalimat runbook diubah sesudahnya (docs saja); pemindai dokumen publik dijalankan ulang (bagian 5b) |

### 5b. Seed dan pemindai dokumen pada keadaan akhir

- `DB_CONNECTION=mysql DB_DATABASE=inventory_yakobus_test php artisan migrate:fresh --seed --force` lalu penghitung tinker: `3 tenant / 7 role / 58 permission / 183 role_permissions` (database pengembangan `inventory_yakobus` TIDAK disentuh; rantai CLAUDE.md dijalankan pada database `_test`).
- Putaran review: `migrate:fresh --seed` pada `inventory_yakobus_test` kode keluar 0, penghitung `3 tenant / 7 role / 58 permission / 183 role_permissions`.
- `DeployWorkflowGuardTest --filter=test_w10` (pemindai rahasia dan pemindai dokumen publik, dijalankan SESUDAH ROADMAP, runbook, CLAUDE.md, dan berkas bukti ini final): hasil dicatat di laporan akhir sesi.
- `vendor/bin/pint --dirty` dan `vendor/bin/phpstan analyse`: lulus, 0 kesalahan, pada keadaan akhir.
- `npm run check`, `types:check`, `npm run build`, vitest: TIDAK dijalankan (nol berkas klien dan nol berkas Wayfinder berubah).

## 6. Keputusan di luar instruksi dan penyimpangan

1. **Penjaga lama G4 diubah SADAR.** `InitialAccountSingleWriterGuardTest::test_g4...` membekukan daftar berkas `app/` yang menyebut `InitialAccountProvisioner`. Pintu data contoh memakai `demoAccountsAllowed()` (rencana: pintu SAMA dengan akun latihan), jadi `Support/DemoData/DemoGate.php` ditambahkan ke daftar itu (konstanta `DEMO_GATE` dengan komentar alasan), nama test disesuaikan. Longgar-nya terbatas: `DemoGate` hanya MEMBACA pintu dan tidak menulis akun, dan `DemoDataGuardTest::test_ds3_only_the_gate_mentions_the_account_writer_in_the_demo_directory` mengunci bahwa di `app/Support/DemoData` hanya berkas itu yang boleh menyebutnya. Ini keputusan yang perlu disetujui reviewer (aturan "jangan melonggarkan penjaga lama" dibaca: dilonggarkan hanya dengan entri sadar yang diantisipasi rencana).
2. **Runbook bagian 9 melarang `migrate:fresh` di server.** Rencana memakai `migrate:fresh --seed` sebagai cara reset; larangan itu diberi satu pengecualian tertulis (reset staging di bagian 6b sesudah cadangan; tidak pernah di produksi).
3. **`FailingAssetFinalizer`** (`tests/Support`) adalah subkelas `AssetFinalizer` uji (kelas aslinya bukan `final`) yang melempar pada panggilan ke-N sebelum menyentuh basis data; dipasang lewat `$app->bind` dan dilepas dengan `$app->bind(AssetFinalizer::class, AssetFinalizer::class)`. Dipakai DM14a dan DM22.
4. **`URL::forceScheme('https')` di perkakas uji** (`BuildsDemoWorld`): di test, permintaan aplikasi sudah dibuat sebelum `config('app.url')` diubah, jadi akar DAN skema dipaksa supaya alamat QR ruangan sama dengan yang terjadi di server (perintah konsol memakai `APP_URL` sebagai permintaan). Bukan perubahan kode produksi.
5. **DM-M1 dapat dijalankan lokal** (rencana menduga tidak); sudah dijalankan dan hijau (bagian 5).
6. **Cakupan `DemoPlanChecker`** melebihi daftar rencana pada beberapa butir kecil, semuanya hanya membaca: tenant tidak ada atau nonaktif, divisi/alasan pemindahan/jenis pekerjaan ada dan aktif, Mitra Supplier layak, donatur terlihat di tenant, sub-kategori punya umur ekonomis dan Kelompok Pajak bawaan, Jenis Barang atau Peminjam nonaktif/bentrok nama dengan Peminjam Internal. Semua dengan pesan Indonesia dan dicetak sekaligus.
7. **Penyaji `Cache::lock`**: di staging `CACHE_STORE=database` (templat `.env`), jadi kunci benar-benar bersama antarproses; dengan `array` (hanya test) ia tidak melindungi antarproses. Bila proses mati keras, kunci bertahan sampai masanya (1800 detik) habis; runbook 6b kini menulis ini (tunggu 30 menit, jangan `cache:clear`) dan bahwa fase periksa menulis satu baris `cache_locks` (nol tulisan DATA, bukan nol baris kunci).
8. **Status keputusan reviewer (review akhir Opus, putaran 1, 5 Desember 2026): butir 1 (entri G4 `DemoGate`), butir 2 (pengecualian `migrate:fresh`, kini dengan cadangan manual dan cek `artisan env` = `[staging]`), dan DS4 sebagai larangan SEMENTARA (PR-2 wajib menggantinya dengan penjaga `#[SensitiveParameter]`) DITERIMA reviewer.** Tidak ada BLOCKER; satu MAJOR (M1), tujuh MINOR, dan beberapa NIT, semuanya dikerjakan di bagian 9.

## 7. Yang tidak terbukti lokal

- **MariaDB 11.8**: job CI `concurrency (MariaDB 11.8)` menjalankan grup `mysql` termasuk `DemoSeedMySqlTest`; lokal hanya MySQL 8.4 (tidak ada MariaDB). Risiko dialek yang diwaspadai: pesan pelanggaran UNIQUE dan snapshot isolasi (sudah dipaku REPEATABLE READ, G-358).
- **Perilaku di server staging sungguhan**: `APP_URL` https, `CACHE_STORE=database` untuk kunci, PHP web 8.4, dan waktu jalan dengan data nyata. Langkah pembuktiannya: runbook bagian 6b dan satu kali jalankan `demo:seed` di staging sesudah merge.
- **Kunci waktu nyata**: tanggal relatif dihitung dari hari perintah dijalankan; test membekukan hari. "Jalankan paling lama 7 hari sebelum presentasi" kini punya penjaga test (DM26 dan DM-M1b: hitungan terlambat sama persis pada hari jalan + 7), tetapi tetap hanya batas yang dipegang pemilik; aturannya tidak dapat memaksa kapan perintah dijalankan.
- **Batas tanggal yang tidak terhindarkan**: kelompok "bulan ini" dibatasi `min(hari jalan + 8, akhir bulan WIB)`; bila perintah dijalankan di pekan terakhir bulan, jaraknya lebih pendek dari 8 hari, dan bila presentasi jatuh di bulan berikutnya kedua jadwal itu tampil "terlambat". Tertulis di runbook 6b.
- **Yang SENGAJA tidak diverifikasi reviewer dan belum terbukti lokal**: (1) MariaDB 11.8 di Hostinger (hanya job CI `concurrency (MariaDB 11.8)` yang menjalankannya); (2) `DatabaseLock` pada store cache `database` (test memakai store `array`/`file`; perilaku `forceRelease` dan masa kunci pada `cache_locks` belum terbukti, runbook menyebutnya); (3) tampilan Tugas Saya dan dashboard atas data contoh di peramban.
- **Tahap PO, vendor, pembayaran, usulan status** (DM14b/c, DM17, DM18): bagian PR kedua.

## 8. Jalankan ulang

```
php -d opcache.enable_cli=0 artisan test --compact --fail-on-warning tests/Feature/DemoData
DB_CONNECTION=mysql DB_DATABASE=inventory_yakobus_test php artisan test --compact tests/Feature/DemoData/DemoSeedMySqlTest.php
```

Catatan lingkungan (CLAUDE.md): untuk bukti mutasi grup `mysql` di PC dengan opcache CLI aktif, pakai `-d opcache.enable_cli=0` DAN env `PHP_INI_SCAN_DIR` yang menunjuk berkas berisi `opcache.enable_cli=0` (opcache tidak sampai ke proses anak); mutasi grup `mysql` di atas hanya memakai satu proses uji tanpa proses anak, jadi cukup `-d`.

## 9. Putaran review akhir Opus (5 Desember 2026): temuan dan perbaikannya

Hasil review akhir: tidak ada BLOCKER; satu MAJOR (M1), tujuh MINOR (1-7), dan NIT. Penyimpangan (a) entri G4 `DemoGate`, (b) pengecualian `migrate:fresh` di runbook, dan (c) DS4 sebagai larangan sementara DITERIMA reviewer (bagian 6 butir 8). Semua temuan di bawah sudah dikerjakan dan, bila berupa kode, punya bukti merah. Semua mutasi: `php -d opcache.enable_cli=0`, satu pada satu waktu, berkas dipulihkan dari salinan lalu dibandingkan (`diff -r`/`cmp`).

| Temuan | Perbaikan | Test | Mutasi (test merah) |
|---|---|---|---|
| **M1** tanggal katalog bertentangan dengan keputusan pemilik Q10 (jalankan paling lama sekitar 7 hari sebelum presentasi): peminjaman "tepat waktu" jatuh tempo dalam 1-4 hari | Rencana kembali "tepat waktu" +9/+10/+9/+9 (SY `proyektor-a`, `speaker-a`; JP `jp-proyektor`; AG `ag-speaker`); jadwal "bulan ini" = `min(hari jalan + 8, akhir bulan WIB)` lewat `DemoCatalog::THIS_MONTH_DAYS_AHEAD`; runbook menulis batasnya jujur | DM15 (sisa 9 dan 10 hari), DM16 (tenggat persis 18 Desember; data set 24 Desember baru), **DM26** (hari jalan + 7: 3 -> 10, 10 -> 17, 24 -> 31 Desember; 1 peminjaman dan 2 jadwal terlambat, sama seperti hari jalan), DM-M1b (MySQL, kolom DATE asli) | A: offset lama 4/5/1/3 -> DM15 dan DM26 (3 data set). B: `THIS_MONTH_DAYS_AHEAD` = 5 -> DM26 (3), DM16 tenggat persis, test tahap pemeliharaan. C: `min()` dibuang -> DM16 (pekan terakhir dan hari terakhir bulan), DM26 24 -> 31 Desember. A pada MySQL -> DM-M1b |
| **MINOR 1** pemeriksaan aset nyata (Q6) hanya tiga tenant rencana | `DemoDataSeeder::check()` membaca SEMUA tenant (`Tenant::withTrashed()`), tiap tenant dengan konteksnya sendiri lewat `DemoPlanChecker::checkForeignAssets()`; tanpa `withoutGlobalScope`/`runWithout` | tiga test DM6 di `DemoSeedCheckTest`: tenant keempat dan tenant dihapus lunak, masing-masing dengan aset tak berpenanda (exit 1, 0 tulisan), serta tenant keempat tanpa aset (tidak menghalangi) | E: pemeriksaan dibatasi tiga tenant -> test tenant keempat dan dihapus lunak. E2: `withTrashed` dibuang -> test dihapus lunak |
| **MINOR 2** draft `[CONTOH]` yatim (proses mati sesudah draft dibuat) | `DemoAssetStep::discardOrphanDrafts()` di awal `run()`: hanya draft milik pelaku, bukan draft hibah, bernama berpenanda `[CONTOH]` | **DM14d** | F1: panggilan dibuang. F2: filter penanda dibuang. F3: filter `created_by` dibuang -> DM14d merah pada ketiganya |
| **MINOR 3** runbook tidak menulis perilaku kunci bila proses mati keras | Runbook 6b: masa 1800 detik, store `database`, satu baris `cache_locks` ditulis fase periksa, tunggu 30 menit, `forceRelease` hanya bila yakin tidak ada proses, JANGAN `cache:clear`; perilakunya di server belum terbukti | dokumen; dijaga pemindai dokumen publik | tidak ada (dokumen) |
| **MINOR 4** reset memakai `migrate:fresh` tanpa cadangan konkret dan tanpa cek lingkungan | Runbook 6b dan bagian 9: blok cadangan (`mariadb-dump`/`mysqldump` dengan `--defaults-extra-file` ke `shared/.my.cnf`, tujuan `backups/`, umask 077, `gzip -t`, tanpa jalur HOME nyata), cek `artisan env` = `[staging]` dua kali, nama basis data divalidasi; staging tanpa `.my.cnf` tidak punya cadangan otomatis dan reset hanya bila staging belum berisi data nyata | dokumen; dijaga pemindai dokumen publik (`<PENGGUNA>`, tanpa jalur HOME nyata) | tidak ada (dokumen) |
| **MINOR 5** DS2 tidak memindai artefak deploy | `test_ds2_no_deploy_artifact_or_seeder_runs_the_demo_command` memindai `scripts/deploy/*`, workflow GitHub Actions, `composer.json`, `package.json`, `database/seeders/**` dengan pola `/demo\s*:\s*seed/i`; `test_ds2_the_command_reference_pattern_catches_known_forms` + fixture `deploy-references.txt` (6 baris) | dua test DS2 | H1: `demo:seed` ditambahkan ke `scripts/deploy/remote.sh`. H2: ke berkas workflow deploy. H3: ke skrip `composer.json`. H4: ke `DatabaseSeeder` -> test pemindai merah pada keempatnya. H5: pola dilemahkan ke `/demo:seed/` -> test kontrol positif merah (`Artisan::call("demo : seed")` lolos) |
| **MINOR 6** data tak masuk akal: APAR diperoleh 20 Januari 2026 tetapi pemeliharaan terakhir 360 hari sebelumnya | Tanggal perolehan APAR diganti 20 Januari 2025; invoice contoh disesuaikan | `test_no_loan_return_or_maintenance_date_precedes_the_acquisition_of_its_asset` (3 hari jalan), seluruh katalog | D: APAR kembali 2026-01-20 -> merah pada 3 hari jalan. D2: peminjaman `layar-proyektor` -3000 hari -> merah (cabang peminjaman). D3: catatan `kamera-cctv` -300 hari -> merah (cabang catatan) |
| **MINOR 7** CLAUDE.md dan docblock tidak jujur | CLAUDE.md: "layar hanya mencetak nama kelas; `report($e)` MENCATAT pesan lengkap di log"; docblock `DemoSeed` tidak lagi mengklaim "ditutup SEBELUM apa pun dibaca" (pintu dicek PERTAMA di `handle()`; hanya pembangunan dependensi oleh container mendahuluinya, dan konstruktor hanya menyimpan dependensi) | dokumen | tidak ada (dokumen) |
| NIT `DemoSeedMySqlTest` menerima driver apa saja | `assertSame('mysql', DB::getDriverName())` (ADR-0015 melarang driver `mariadb`) | DM-M1 | tidak dimutasi (satu penegasan) |
| NIT cabang `due_offset === null` tanpa `due_this_month` jatuh diam-diam | `DemoMaintenanceStep::dueDate()` melempar `LogicException` | `test_the_maintenance_step_rejects_a_schedule_without_a_due_date_rule_...`, `test_every_catalog_schedule_has_a_due_date_rule` | J1: `throw` diganti jatuh ke "bulan ini" -> test tahap pemeliharaan merah. J2: jadwal katalog tanpa aturan tenggat -> test aturan tenggat merah |
| NIT perubahan status rencana diulang setelah petugas mengembalikan aset ke Baik | `DemoAssetStep::ensureStatus()` melewati bila ada baris riwayat berpenanda yang sama | **DM28** | G: pemeriksaan dimatikan -> DM28 merah ("2 identik dengan 0": dua baris riwayat tambahan) |
| NIT penjaga DS3 mudah dilewati | Pola `DB::connection(`, `DB::statement(`/`unprepared(`/`affectingStatement(`/`insert(`/`update(`/`delete(`, `->$metode(`, `->{'metode'}(`, `call_user_func(_array)(`, masing-masing dengan baris fixture; keterbatasan (nama dirakit dari string, closure, refleksi) diakui di docblock dan CLAUDE.md | test DS3 pola dan kontrol positif | I1: `DB::statement(` disisipkan di `DemoRun` -> test DS3 merah. I2: `->$m(` disisipkan -> merah. I3: baris `call_user_func` dibuang dari fixture -> test kontrol positif merah ("setiap pola harus punya kontrol positif") |

Dua penyesuaian kecil lain di putaran ini: DM22 membandingkan keluaran tanpa spasi (konsol membungkus baris panjang), dan `DemoCatalogTest` memakai provider `tenantCodes` (perubahan sesi utama, dipertahankan).

M1 dalam angka (hari jalan 10 Desember 2026): peminjaman berjalan berencana kembali 19 dan 20 Desember (sisa 9 dan 10 hari), satu peminjaman terlambat (rencana kembali 5 Desember, terlambat 5 hari), jadwal "bulan ini" 18 Desember. Pada 17 Desember (hari jalan + 7): peminjaman berjalan sisa 2 dan 3 hari (masih tepat waktu), tetap 1 peminjaman terlambat (12 hari), jadwal "bulan ini" jatuh 18 Desember (belum terlambat), tetap 2 jadwal terlambat.
