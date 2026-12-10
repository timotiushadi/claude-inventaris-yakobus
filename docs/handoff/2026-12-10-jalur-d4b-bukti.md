# Jalur D, D.4b: bukti (issue #338)

Branch `feat/338-production-preflight` dari `main` ca201aa. Rencana: `2026-12-10-jalur-d4b-rencana.md`. Keputusan: ROADMAP G-363.

## 1. Mutasi lokal (semua merah)

Setiap mutasi diterapkan satu per satu, testnya dijalankan dengan `php -d opcache.enable_cli=0 vendor/bin/pest`, lalu berkas dipulihkan. Sidik berkas sesudah seluruh jalan sama dengan sebelumnya. Hasil: 49 mutasi, 49 merah.

| Id | Mutasi | Test |
| --- | --- | --- |
| P20 | `dataSources` dikeluarkan dari `evaluate()` | P20 |
| P21, H9c | butir 10 selalu `strict = false` | P21, H9c |
| P22 | predikat production hanya membaca `appEnv` | P22 |
| P23 | `(bool)` menggantikan `=== true` pada `session.secure` | P23 |
| P23b | `productionOnlyFailure` selalu GAGAL | P23b, P24c |
| P24-stack | channel `stack` tidak ditelusuri | P24 |
| P24-single | hanya channel `single` dibaca | P24 |
| P24-null | level bukan string dianggap kosong | P24 |
| P24-case | banding `debug` peka huruf | P24 |
| P24b | level apa pun yang tidak kosong ditolak | P24b |
| P25 | hanya `DashboardDataSourceException` yang ditangkap | P25 |
| P25b | butir 13 selalu GAGAL | P25b |
| P26 | satu kontrak dikeluarkan dari daftar | P26 |
| P27-noroot | pemeriksaan root dilepas | P27 |
| P27-printroot | root dicetak di detail | P27 |
| P27b | awalan jalur tanpa garis miring penutup | P27b |
| P27c-folder | folder publik tidak dikanonkan | P27c |
| P27c-ancestor | `realpath` saja untuk root disk | P27c |
| P28 | `grant_document` dikeluarkan | P28 |
| P29-name, P29-visibility | separuh aturan bersama dilepas | P29 |
| P29-diverge | `VendorPhotoFiles` memakai aturan sendiri | P29 |
| P30 | hanya kegagalan pertama dilaporkan | P30 |
| P31-message | pesan pengecualian dicetak | P31 |
| P31-root | root disk dicetak | P31 |
| H11-web | `dataSources` dimasukkan ke `evaluateWeb()` | H11 |
| H11-catch | try/catch pengumpul dilepas | H11 |
| SD1 | `allowed()` selalu salah | SD1 |
| SD2-branch | cabang di `SampleMasterSeeder` dilepas | SD2 |
| SD2-open | `allowed()` selalu benar | SD2 |
| SD3 | `staging` dikeluarkan dari daftar izin | SD3 |
| SD4-app, SD4-config | hanya satu sumber lingkungan dibaca | SD4 |
| SD5 | `! isProduction()` menggantikan daftar izin | SD5 |
| SD6-partner, SD6-donor | penjaga di seeder anak dilepas | SD6 |
| SD7 | penjaga "sudah ada" di `TenantMasterSeeder` dilepas | SD7 |
| SD8 | `MasterStatusSeeder` dikeluarkan dari data acuan | SD8 |
| N2, N10 | aturan lama (hanya `app.env`) | N2, N10 |
| N11, N6 | `allowed()` selalu salah | N11, N6 |
| N12 | `&&` menjadi `\|\|` | N12 |
| N13 | `(bool)` menggantikan `=== true` di config | N13 |
| E1 | `LOG_LEVEL=debug` di templat produksi | E1 |
| E2 | satu kunci dibuang dari templat produksi | E2 |
| E3 | nama pengguna hosting palsu disisipkan di templat | W10, W10d |

## 2. Pemeriksaan

| Pemeriksaan | Hasil |
| --- | --- |
| `vendor/bin/pint --dirty --format agent` | passed |
| `vendor/bin/phpstan analyse` | 0 galat |
| `ProductionPreflightTest` | 55 lulus |
| `ProductionSeedTest` | 13 lulus |
| `EnvTemplateTest` | 2 lulus |
| `NoIndexTest` | 13 lulus |
| `WebHealthCheckTest` | 41 lulus |
| `DeployPreflightTest` | 39 lulus |
| `DeployWorkflowGuardTest` | 94 lulus |
| Folder `tests/Feature/Deploy`, `--fail-on-warning --fail-on-risky` | 432 test: 389 lulus, 43 dilewati, 0 gagal, 2462 asersi |
| Seluruh suite (SQLite), `--fail-on-warning --fail-on-risky` | 4303 test: 4023 lulus, 280 dilewati, 0 gagal, 38191 asersi (jalan pertama 1 gagal: `PortalResponseHeadersTest` B4, yang masih mengandaikan aturan noindex lama; diperbaiki dengan menyalakan flag di testnya) |
| Grup `mysql` | TIDAK dapat dijalankan: tidak ada server MySQL di `127.0.0.1:3306` saat pemeriksaan (koneksi ditolak) |

## 3. Perbaikan review akhir (0 BLOCKER)

- **MAJOR-1, butir 12:** hanya persis `info`, `notice`, `warning`, `error`, `critical`, `alert`, `emergency` yang diterima (peka huruf). Detail `kanal=debug` atau `kanal=tidak sah`; nilai mentah tidak dicetak. Kasus P24 bertambah `''`, `INFO`, `verbose`; P24b memuat ketujuh level sah. Baris `P24-case` dan `P24b` di bagian 1 memakai aturan lama dan digantikan tabel di bawah.
- **MINOR-1:** `MaintenancePhotoFiles` tidak diubah; dicatat sebagai utang di ROADMAP §6.
- **MINOR-2:** komentar `MAIL_FROM_ADDRESS` di templat produksi.
- **NIT-1, NIT-2:** kalimat di dokumen rencana dan docblock `canonicalPath()`.

| Mutasi (semua merah, berkas pulih) | Test |
| --- | --- |
| aturan lama (`strtolower(...) === 'debug'`) | P24 |
| daftar level dibandingkan tidak peka huruf | P24 |
| level kosong diterima | P24 |
| nilai mentah dicetak di detail | P24 |
| detail selalu `debug` | P24 |
| channel `stack` tidak ditelusuri | P24 |
| `emergency` dikeluarkan dari daftar sah | P24b |

Pemeriksaan sesudah perbaikan (suite penuh dan grup `mysql` sengaja tidak dijalankan: mesin sedang dipakai test konkurensi lain; angka suite penuh di bagian 2 berasal dari sebelum perbaikan ini):

| Pemeriksaan | Hasil |
| --- | --- |
| `vendor/bin/pint --dirty --format agent` | passed |
| `vendor/bin/phpstan analyse` | 0 galat |
| Folder `tests/Feature/Deploy`, `--fail-on-warning --fail-on-risky` | 439 test: 396 lulus, 43 dilewati, 0 gagal, 2482 asersi |

## 4. Belum terbukti lokal

- `DeployPreflightMySqlTest` dan `WebHealthCheckMySqlTest` (MySQL 8.4 dan MariaDB 11.8): menunggu CI.
- Test yang butuh izin berkas POSIX dilewati di Windows: menunggu CI.
- Butir 13 dan 14 di server nyata (tautan `storage` ke `shared/storage`): P27c memakai junction Windows.
