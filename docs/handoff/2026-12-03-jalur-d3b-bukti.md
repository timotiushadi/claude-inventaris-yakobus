# Bukti perbaikan D.3b: isolasi transaksi sesi dipaku REPEATABLE READ (jalur D)

3 Desember 2026, issue #329, branch `fix/329-session-repeatable-read` (dari `main` cbc850e, sesudah D.3 dimerge PR #328), tingkat A kecil. Keputusan: ROADMAP G-358 (keputusan arsitek, pemilik menyetujui perbaikan 3 Desember 2026) dan ADR-0015 butir 9. Tanpa migrasi, tanpa kapabilitas baru (seed tetap 58 / 183), tanpa perubahan klien atau dependensi.

## 1. Temuan

Deploy staging pertama (workflow `deploy-staging` dari D.3) sampai ke `deploy:preflight` di server Hostinger (MariaDB 11.8.9) dan DITOLAK dengan benar pada butir 5: `transaction_isolation = REPEATABLE-READ (READ-COMMITTED)`. Bawaan global server READ-COMMITTED; seluruh bukti kunci proyek (urutan kunci, gap lock, snapshot InnoDB, grup test `mysql` di CI) dibangun di REPEATABLE-READ. ADR-0015 sudah menolak "mengubah isolasi menjadi READ COMMITTED", tetapi hanya memaku `innodb_snapshot_isolation` untuk sesi: celah, bukan pembalikan keputusan.

## 2. Perubahan

| Berkas | Isi |
|---|---|
| `config/database.php` | Koneksi `mysql`: `'isolation_level' => 'REPEATABLE READ'` (ditulis tetap, bukan env). Laravel `MySqlConnector::configureConnection` menjalankan `SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ;` pada setiap koneksi. Init command snapshot isolation TIDAK disentuh. Koneksi `mariadb` tidak disentuh (driver itu dilarang, ADR-0015 butir 3); cache, queue, dan session memakai koneksi bawaan yang sama (`mysql`), jadi tidak ada koneksi lain yang perlu |
| `tests/Feature/Deploy/SessionIsolationLevelTest.php` | I1-I3b, SQLite (suite biasa) |
| `tests/Feature/Deploy/SessionIsolationMySqlTest.php` | I4, grup `mysql` (job MySQL dan MariaDB CI) |
| `app/Support/Deploy/PreflightEvaluator.php` | Hanya komentar butir 5 (nilai sesi, dipaku kunci); kode dan label tidak berubah |
| `docs/adr/0015-mariadb-produksi-hostinger.md` | Konteks butir 6, keputusan butir 9, syarat go-live butir 1, alternatif yang ditolak, konsekuensi |
| `docs/ROADMAP.md` | G-358 baru; catatan di G-355 |
| `CLAUDE.md` | Konvensi "Kecocokan MariaDB 11.8" + klausa `isolation_level` |
| `docs/deploy/runbook-staging.md` | Diagnosis butir 5 (bagian 8) dan butir daftar periksa (bagian 7) |

## 3. Test

| ID | Jenis | Yang dibuktikan |
|---|---|---|
| I1 | statis | `config('database.connections.mysql.isolation_level')` persis `REPEATABLE READ` |
| I2 | statis | satu kunci `isolation_level` tetap di `config/database.php`, tanpa `env(` di barisnya |
| I3 | statis | `MySqlConnector::configureConnection` (PDO tiruan) menjalankan `SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ;` sebagai pernyataan PERTAMA; kontrol negatif: tanpa kunci tidak ada pernyataan berisi `ISOLATION` |
| I3b | statis | init command snapshot isolation tetap ada di `options` |
| I4 | grup `mysql` | `SET GLOBAL transaction_isolation = 'READ-COMMITTED'` sementara (global asli dipulihkan di `finally`, lalu dibaca ulang dan dibandingkan); kontrol negatif: `isolation_level` = null + `DB::purge` + sambung ulang, sesi HARUS `READ-COMMITTED`; asersi positif: konfigurasi aplikasi apa adanya + purge + sambung ulang, sesi HARUS `REPEATABLE-READ`; dilewati dengan alasan bila akun tanpa hak `SET GLOBAL` (galat 1227) |

P12 (`DeployPreflightMySqlTest`, butir 5): TIDAK diubah. Ia tetap benar karena preflight membaca `@@transaction_isolation` (nilai SESI) lewat koneksi aplikasi. Di CI global server sudah REPEATABLE-READ, jadi P12 sendiri tidak membuktikan perbaikan ini (itu tugas I4); di server READ-COMMITTED ia lulus karena sesi dipaku dan merah bila kunci terlepas (bagian 5).

## 4. Pemeriksaan (3 Desember 2026, PC pemilik, Windows, PHP 8.3.4)

| Pemeriksaan | Hasil |
|---|---|
| `vendor/bin/pint --test` | `{"tool":"pint","result":"passed"}` |
| `vendor/bin/phpstan analyse` | `{"tool":"phpstan","result":"passed","errors":0}` |
| `php -d opcache.enable_cli=0 artisan test --compact --fail-on-warning tests/Feature/Deploy tests/Feature/Portal/PortalResponseHeadersTest.php tests/Feature/Concurrency/UniqueViolationMessageGuardTest.php` | `"tests":244,"passed":222,"assertions":1544,"skipped":22` (I4 termasuk yang dilewati di SQLite) |
| Grup `mysql`, `SessionIsolationMySqlTest`, MySQL 8.0.30 lokal (`inventory_yakobus_test`) | 1 lulus, 5 assertion; global sesudahnya `REPEATABLE-READ` (dipulihkan) |
| Grup `mysql`, `SessionIsolationMySqlTest` + `DeployPreflightMySqlTest`, MariaDB 11.8.10 (Docker `mariadb:11.8`, port 3307) | 2 lulus, 13 assertion |
| Seluruh suite (SQLite): `php -d opcache.enable_cli=0 artisan test --compact --fail-on-warning` | `{"tool":"pest","result":"passed","tests":4017,"passed":3760,"assertions":35406,"duration_ms":485426,"skipped":257}`, exit 0 |
| Seluruh grup `mysql`, MySQL 8.0.30 lokal (`DB_CONNECTION=mysql DB_DATABASE=inventory_yakobus_test ... --group=mysql`) | `{"tool":"pest","result":"passed","tests":236,"passed":236,"assertions":3417,"duration_ms":1866392}`, exit 0 (31 menit); seluruh bukti kunci tetap lulus dengan sesi dipaku (di MySQL global sudah REPEATABLE-READ, jadi tidak ada perubahan perilaku); global sesudahnya `REPEATABLE-READ` |
| `npm run check` | tidak dijalankan: tidak ada berkas yang dicakupnya yang berubah (hanya PHP, Markdown, dan konfigurasi PHP) |

## 5. Bukti merah (mutasi lokal; penjalan sementara, berkas dipulihkan dan hash `sha1` dicek)

| ID | Mutasi | Hasil |
|---|---|---|
| S1 | kunci `isolation_level` dilepas | MERAH: I1, I2, I3 |
| S2 | `READ COMMITTED` | MERAH: I1, I2, I3 |
| S3 | `env('DB_ISOLATION', 'REPEATABLE READ')` | MERAH: I2 |
| S4 | `null` | MERAH: I1, I2, I3 |
| L0 | kontrol: mutasi tanpa perubahan teks (MySQL 8.0.30) | HIJAU (sengaja) |
| L1 | kunci dilepas (MySQL 8.0.30) | MERAH: I4, pada asersi positif: diharapkan `REPEATABLE-READ`, sesi `READ-COMMITTED` |
| L2 | `READ COMMITTED` (MySQL 8.0.30) | MERAH: I4 |
| L3 | test: `SET GLOBAL` diganti `REPEATABLE-READ` (kontrol negatif hampa) (MySQL 8.0.30) | MERAH: I4 (kontrol negatif) |
| M0 | kontrol tanpa mutasi (MariaDB 11.8.10) | HIJAU (sengaja) |
| M1 | kunci dilepas (MariaDB 11.8.10) | MERAH: I4 |
| M2 | `READ COMMITTED` (MariaDB 11.8.10) | MERAH: I4 |
| M3 | kontrol negatif hampa (MariaDB 11.8.10) | MERAH: I4 |
| M4 | pemulihan global dihapus dari `finally` (MariaDB 11.8.10) | MERAH: I4 (global tidak kembali); global container dikembalikan manual |
| P1 | kunci dilepas, P12 di MariaDB 11.8.10 dengan global `READ-COMMITTED` (keadaan staging pertama) | MERAH: P12 (butir 5 gagal); dengan kunci terpasang P12 LULUS pada global yang sama (8 assertion) |

Hasil lain: sesudah seluruh mutasi di MySQL lokal global kembali `REPEATABLE-READ` (dicek lewat query).

## 6. Deviasi dan catatan

1. I4 tidak memuat asersi "config = REPEATABLE READ" di awal (itu tugas I1): supaya mutasi "lepas kunci" merah tepat pada asersi sesi di server, bukan oleh pemeriksaan statis yang mendahuluinya.
2. I4 mengubah isolasi GLOBAL server sesaat. Dipulihkan di `finally` dan dibaca ulang; CI memakai kontainer khusus. Di MySQL lokal yang dipakai bersama pengembangan, sesi yang dibuka tepat di jendela itu (milidetik) mewarisi READ-COMMITTED; bila proses test dimatikan paksa di tengah, pulihkan manual (`SET GLOBAL transaction_isolation = 'REPEATABLE-READ'`).
3. Belum dibuktikan lokal: server Hostinger sungguhan (MariaDB 11.8.9) dan CI GitHub (job MySQL 8.4 dan MariaDB 11.8). Lokal hanya MySQL 8.0.30 dan MariaDB 11.8.10 (Docker). Deploy staging ulang oleh pemilik sesudah merge adalah bukti akhir (butir 5 harus `OK`).
4. Sesi di luar koneksi aplikasi (hPanel, klien `mariadb` CLI) tetap memakai bawaan server READ-COMMITTED; tercatat di ADR-0015 konsekuensi.
