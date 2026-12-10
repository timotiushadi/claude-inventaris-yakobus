# Jalur D: dukung MariaDB 12.3, bukti (issue #339)

Branch `feat/339-mariadb-12-3` dari `main` 7516fa6. Keputusan: amandemen ADR-0015, ROADMAP G-364.

## 1. Pemicu

Host menaikkan server dari MariaDB 11.8 ke 12.3.4 (10 Desember 2026). Deploy staging ditolak `deploy:preflight` butir 2.

## 2. Bukti di MariaDB 12.3.4 (dijalankan sesi utama, bukan di branch ini)

- Grup `mysql` penuh atas `main` ca201aa, Docker `mariadb:12.3` (global `innodb_snapshot_isolation = ON`, REPEATABLE-READ, row format dynamic): 240 test, 239 lulus, 1 dilewati (FM3, `performance_schema`), 0 gagal, sekitar 41 menit.
- `migrate` dan seed berhasil. Di server asli `db:seed` menghasilkan 3 / 7 / 58 / 183.

## 3. Perubahan

- `PreflightEvaluator` butir 2: MariaDB `12.3.x`, MySQL `8.4.x`.
- `.github/workflows/tests.yml`: image `mariadb:12.3`, nama job `concurrency (MariaDB 12.3)`, pemeriksaan `^12\.3\.`.
- Test: `DeployPreflightTest` (daftar versi diterima dan ditolak), `DeployPreflightMySqlTest` (predikat versi didukung), `FakeServerProbe` (bawaan 12.3.4), docblock.

Tidak ada perilaku proyek yang bergantung pada nomor 11.8. `isMaria()` hanya membedakan MariaDB dari MySQL (dua migrasi `rtrim`, satu test FM3). Init command `/*M!110600 ... */` berlaku untuk 11.6 ke atas. Percabangan versi di Laravel hanya batas bawah.

## 4. Mutasi lokal

Butir 2 dimutasi satu per satu, dijalankan dengan `php -d opcache.enable_cli=0`, berkas pulih. Semua merah.

| Mutasi | Test merah |
| --- | --- |
| aturan lama (hanya 11.8) | P2, P2b, P3 |
| 11.8 dan 12.3 sama-sama diterima | P2 |
| semua 12.x diterima | P2 |
| titik sesudah `12.3` hilang | P2 |
| jangkar awal hilang | P2 |
| 12.3 atau lebih baru | P2 |
| semua MariaDB ditolak | P2b |
| MySQL 8.x apa pun diterima | P6 |
| MySQL menerima `12.3` | P6 |

## 5. Pemeriksaan

| Pemeriksaan | Hasil |
| --- | --- |
| `vendor/bin/pint --dirty --format agent` | passed |
| `vendor/bin/phpstan analyse` | 0 galat |
| Folder `tests/Feature/Deploy`, `--fail-on-warning --fail-on-risky` | 453 test: 410 lulus, 43 dilewati, 0 gagal, 2509 asersi |
| Seluruh suite (SQLite), flag sama | 4324 test: 4044 lulus, 280 dilewati, 0 gagal, 38238 asersi |

## 6. Belum terbukti

- Skema yang di-upgrade di tempat (dibuat di 11.8 lalu dinaikkan host) tidak diuji. Tidak berlaku saat ini: database staging dibuat baru dan dimigrasi di 12.3.4 pada 10 Desember 2026, dan database produksi akan dimigrasi dari kosong.
- Job CI `concurrency (MariaDB 12.3)`: baru berjalan sesudah branch didorong. Bukti bagian 2 diambil sebelum D.4b.
- Grup `mysql` tidak dijalankan di branch ini (instruksi).
- `deploy:preflight` seluruh butir di server asli 12.3.4: terbukti sesudah deploy staging berikutnya.
- Suite HTTP penuh belum pernah dijalankan di MariaDB.
