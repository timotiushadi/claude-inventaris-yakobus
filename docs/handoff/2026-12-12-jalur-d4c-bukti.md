# Jalur D, D.4c: bukti (workflow deploy produksi, runbook produksi, preflight butir 15)

Issue #343, tingkat A, branch `feat/343-production-workflow` dari `main` e261f1f; ROADMAP G-365. Rencana: `docs/handoff/2026-12-12-jalur-d4c-rencana.md`.
Dikerjakan 12 Desember 2026 di PC pemilik (Windows, PHP 8.3.4, Git Bash). Tanpa migrasi, tanpa kapabilitas baru (seed tetap 3 / 7 / 58 / 183), tanpa dependensi baru; `.github/workflows/deploy.yml` (staging) tidak diubah.

## Isi perubahan

- `.github/workflows/deploy-production.yml`: `workflow_dispatch` dengan masukan `sha`; job `gate`, `build`, `deploy` (environment `Production`).
- `tests/Support/ProductionWorkflowGuard.php` (PW0-PW21), `ProductionWorkflowGuardTest` (termasuk PD1 dan PD2 atas runbook), 67 fixture salah di `tests/Fixtures/Workflows/production-invalid/` (masing-masing bergaris `# Diharapkan:`), `ProductionWorkflowStepsTest` (PB1-PB6).
- Preflight butir 15: `SampleDataProbe`, `SampleDataFacts`, perubahan `PreflightEvaluator`, `PreflightFactsGatherer`, `PreflightInput`, `DeployPreflight`; test P40-P46 (`SampleDataPreflightTest`, `SampleDataProbeTest`, `FakeSampleDataProbe`).
- Sumber tunggal baru: `InitialAccountProvisioner::demoEmails()`, `PartnerSeeder::samples()/sampleNames()`, `DonorSeeder::samples()/sampleNames()` (perilaku `run()` tidak berubah).
- Penjaga yang diamandemen SADAR (probe baca-saja satu-satunya berkas tambahan): `DemoDataGuardTest` DS2 (daftar yang boleh menyebut penanda `[CONTOH]`, plus test baru `test_ds2_the_preflight_probe_only_reads`) dan `InitialAccountSingleWriterGuardTest` G4 (daftar yang boleh menyebut penyedia akun latihan).
- `docs/deploy/runbook-production.md`, komentar `env.production.example`, pesan `remote.sh` ("lihat runbook di docs/deploy/"), ROADMAP (baris D.4c, G-365, pelurusan 12.8, MariaDB 12.3 `[x]`), CLAUDE.md (butir deploy produksi).

## Hasil pemeriksaan

Dijalankan di PC pemilik (SQLite untuk test biasa; grup `mysql` dan `migrate:fresh` TIDAK dijalankan karena tidak ada perubahan penulis data, kunci, atau migrasi):

- `vendor/bin/pint --dirty --format agent`: passed.
- `vendor/bin/phpstan analyse`: passed, 0 galat.
- `php artisan test --compact tests/Feature/Deploy tests/Feature/DemoData tests/Feature/Users --fail-on-warning --fail-on-risky`: 765 test; satu merah (`test_w10d`, jalur HOME contoh di berkas bukti ini sendiri), diperbaiki; `DeployWorkflowGuardTest` diulang: 94 lulus.
- `php artisan test --compact --fail-on-warning --fail-on-risky` (seluruh suite, sesudah perbaikan): **4487 test, 4187 lulus, 300 dilewati, 0 gagal**, 39222 assertion. Dilewati 300 = grup `mysql` (SQLite), test izin POSIX, dan 20 test PB1 (tanpa `jq`).
- `ProductionWorkflowGuardTest` + `ProductionWorkflowStepsTest` saja: 148 test, 128 lulus, 20 dilewati (PB1), 0 gagal.
- `npm run check` dan `npm run build` tidak dijalankan: tidak ada perubahan berkas klien.

## Bukti merah (mutasi lokal, tidak di-commit, dipulihkan setelah tiap percobaan; `php -d opcache.enable_cli=0`)

Tiap baris: mutasi yang diterapkan lalu test yang menjadi merah. Berkas dipulihkan ke keadaan semula setelah tiap mutasi (diperiksa dengan menjalankan ulang seluruh test sesudahnya).

Gerbang, freshness, validasi, kesehatan, perintah jauh (mutasi pada `deploy-production.yml`):

| Mutasi | Test yang merah |
| ------ | --------------- |
| M1 hapus pemeriksaan "sha harus HEAD main" | `test_pb2d_*` |
| M2 hapus pemeriksaan `VERDICT == success` | `test_pb2f_*` |
| M3 hapus regex 40 heksa | `test_pb2b_*` |
| M4 `gh api` tanpa penanganan galat | `test_pb2e_*` |
| M5 output `GITHUB_OUTPUT` ditambah satu baris | `test_pb2_a_green_*` |
| M6 `sha=` ditulis sebelum semua pemeriksaan | `test_pb2*` (24 test merah, termasuk b, c, d, e, f) |
| M7 freshness selalu `current=true` | `test_pb3b_*` |
| M8 hapus pin `DEPLOY_PATH` (`aset-production`) | `test_pb6b_*` |
| M9 hapus pin `APP_URL` | `test_pb6b_*` |
| M10 hapus pin host docroot | `test_pb6b_*` |
| M11 `EXPECT_ENV=staging` di perintah jauh | `test_pb5_*` |
| M12 `needed=1` (bukan tiga berturut-turut) | `test_pb4b_*`, `test_pb4f_*` |
| M13 tanpa reset hitungan berturut-turut | `test_pb4f_*` |

Penjaga statis (mutasi pada workflow dan runbook):

| Mutasi | Test yang merah |
| ------ | --------------- |
| G1 `retention-days: 7` | `test_pw0_*` |
| G2 pemicu `push` ditambahkan | `test_pw0_*` |
| G3 `environment: production` huruf kecil | `test_pw0_*` |
| G4 `node-version: '20'` (menyimpang dari staging, PW20) | `test_pw0_*` |
| G5 `permissions: {}` tingkat atas dihapus | `test_pw0_*` |
| G6 runbook: `migrate:fresh` di blok kode | `test_pd1_*` |
| G7 runbook: `php artisan` polos di blok kode | `test_pd1_*` |
| G8 runbook: nama pengguna hosting (`u` + 9 angka) | `test_pd2_*` |
| G9 runbook: `bootstrap-admin` tanpa `--password-stdin` | `test_pd1_*` |

Setiap aturan PW0-PW21 punya setidaknya satu fixture salah yang WAJIB menyalakan aturan itu dengan potongan pesan yang dinyatakan baris `# Diharapkan:` (`test_pw22`, dan `test_pw22` meta memastikan tidak ada aturan tanpa fixture); fixture salinan penuh hanya boleh menyalakan aturannya sendiri ditambah akibat langsung yang diizinkan (`test_pw22c`; PW16 dan PW19 menyisipkan kata staging sehingga PW21 ikut menyala).

Preflight butir 15 (mutasi pada kode produksi):

| Mutasi | Test yang merah |
| ------ | --------------- |
| E1 butir 15 menerima jejak (`total() < 1000`) | `test_p40_*` (3 data) |
| E2 butir 15 tidak dilewati di luar production | `test_p42_*` |
| E3 fakta null dianggap OK | `test_p44_*` |
| E4 probe tanpa `withTrashed()` pada akun | `test_p46_every_kind_*` |
| E5 probe menghitung semua aset (tanpa penanda) | `test_p46_real_data_*` |
| E6 probe tanpa pemulihan konteks tenant | `test_p46_the_tenant_context_*` |
| E7 probe tanpa penjaga `Schema::hasTable` pada tabel akun | `test_p43_*` |
| E8 gatherer membaca jejak juga di staging | `test_p42_*` |
| E9 gatherer memakai pesan galat sebagai kode | `test_p44_*` |
| E10 perintah tidak meminta jejak (`includeSampleData: false`) | `test_p42b_*` |
| E11 probe menulis (`Asset::query()->delete()`) | `DemoDataGuardTest::test_ds2_the_preflight_probe_only_reads` |

## Yang TIDAK terbukti merah secara lokal

- **PB1 (program `jq` gerbang, 19 kasus data + `pb1b`) DILEWATI di PC ini** karena `jq` tidak terpasang dan pengunduhan biner ditolak; keduapuluh test ini dijalankan di CI (`ubuntu-latest` membawa `jq`). Akibatnya KESALAHAN pada program `jq` (mis. sintaks atau pemilihan run terakhir) belum teramati di sini; aliran skrip di sekelilingnya (PB2) memakai `jq` palsu dan terbukti. Program dibaca ulang manual untuk sintaks jq 1.6 (`.workflow_runs[]?`, `split("@")[0]`, `sort_by`, `last`). Wajib dilihat hijau di run CI pertama sebelum merge.
- **PB4 atas program `check_url` (percobaan dan jeda halaman)**: kodenya byte-identik dengan staging dan bukti merahnya ada di `HealthStepTest` (D.4a); di sini PB4 menjalankan fungsi dari berkas produksi tetapi hanya mutasi `wait_for_marker` (M12, M13) yang dibuktikan merah.
- **PW fixture**: tiap fixture dibuktikan merah oleh `test_pw22` sendiri (ia gagal bila fixture lolos), bukan oleh mutasi terpisah.
- **PB6 kasus bentuk dasar (`test_pb6c`)** bergantung pada teks langkah validasi staging yang disalin; dijaga PW20 terhadap `deploy.yml`.
- Test yang membutuhkan izin berkas POSIX tidak ditambahkan di checkpoint ini.

## Penyimpangan dari rencana

1. Penjaga DS2 (`DemoDataGuardTest`) dan G4 (`InitialAccountSingleWriterGuardTest`) diamandemen sadar supaya `SampleDataProbe` (baca-saja) boleh menyebut `DemoCatalog::MARKER` dan `InitialAccountProvisioner`; tidak ada sumber netral untuk dua nilai itu tanpa menyalin rumus. Ditambah test kontrol DS2 baru.
2. `PartnerSeeder` dan `DonorSeeder` direfaktor ringan untuk menyingkap `samples()` dan `sampleNames()`; `InitialAccountProvisioner` mendapat `demoEmails()`.
3. Satu baris pada berkas rencana diubah (contoh jalur HOME diganti placeholder `<PENGGUNA>`) karena pemindai dokumen publik W10d menolak jalur HOME nyata.
4. Pesan galat kesehatan dan rollback di workflow produksi sengaja byte-identik dengan staging (menyebut "runbook bagian 8"), supaya paritas PW20 sederhana; runbook produksi bagian 8 memuat penunjuk "Bila gagal: bagian 11".
5. Total ukuran fixture salah sekitar 785 KB (67 berkas, banyak salinan penuh workflow).
6. `remote.sh`: satu pesan galat dibuat umum ("lihat runbook di docs/deploy/"); `RemoteDeployScriptTest` hanya memeriksa awalan pesan.

## Perbaikan sesudah review akhir Opus (12 Desember 2026; 0 BLOCKER, 0 MAJOR)

1. **MINOR-1, PB1 tanpa `jq` di CI.** Helper `requireJq()` di `ProductionWorkflowStepsTest`: tanpa `jq`, bila env `CI` terisi (bukan kosong, `0`, atau `false`) test GAGAL, selain itu dilewati. Bukti di PC ini (tanpa `jq`): `CI=1 ... --filter=pb1` = 21 test, 1 lulus, 20 GAGAL (pesan "jq tidak ada di runner CI"); tanpa `CI` = 20 dilewati, lulus. Skenario ini nyata (bukan mutasi) karena `jq` memang tidak ada di PATH PC ini. Jalur `jq` ada tidak dapat diamati lokal.
2. **MINOR-2, kontrol probe lebih ketat.** `test_ds2_the_preflight_probe_only_reads`: tidak ada `Schema::drop*/create/table/rename*`; tidak ada `InitialAccountProvisioner::` selain `demoEmails`; tidak ada `->bootstrapAdmin`/`->provisionStagingAccounts`; `SampleDataFacts` tidak menyebut penyedia akun, `DemoCatalog`, `DB::`, `Schema::`, atau `::query(`. Mutasi merah (semuanya `test_ds2_the_preflight_probe_only_reads`): R1 probe menyebut `InitialAccountProvisioner::DEMO_DOMAIN`; R2 `Schema::dropIfExists`; R3 `->provisionStagingAccounts()`; R4 `->bootstrapAdmin()`; R5 berkas fakta memuat `DB::table`.
3. **MINOR-3.** Runbook bagian 5: tiap blok yang memakai jalur relatif (`public_html`) diawali `cd ~/domains/aset.parokisaya.com`; dua kalimat pembatalan inline juga memuat `cd`.
4. **MINOR-4.** ROADMAP bagian 6: baris utang "`deploy.yml` tanpa pin balik terhadap produksi (issue #343)".
5. **MINOR-5.** CLAUDE.md: paragraf status "(Ditambah 12 Desember 2026, jalur D, D.4c)".
6. **MINOR-6.** Runbook bagian 7: "Allow administrators to bypass configured protection rules" DIMATIKAN.
7. **NIT.** Catatan "(diluruskan 12 Desember 2026, P10, G-365)" pada ROADMAP 12.8 (makna lama dipertahankan); penomoran "PW0-PW21 + PW22 (fixture)" disamakan di CLAUDE.md, komentar workflow baris 7, dan `ProductionWorkflowGuardTest`; runbook bagian 3 "enam nilai" (sama dengan skrip); runbook bagian 8.4 membedakan "penanda rilis cocok" (`/up/release`) dan "sehat:" (empat halaman lain); runbook bagian 13 butir baru: Mitra atau Donatur sungguhan yang namanya persis sama dengan contoh seeder membuat butir 15 menolak deploy, ganti nama dulu.

Rantai ulang sesudah perbaikan: pint passed; phpstan passed 0 galat; `tests/Feature/Deploy` + `tests/Feature/DemoData`: 692 test, 627 lulus, 65 dilewati, 0 gagal (5100 assertion). Angka suite penuh di bawah.
Suite penuh sesudah perbaikan review: **4487 test, 4187 lulus, 300 dilewati, 0 gagal**, 39226 assertion.
