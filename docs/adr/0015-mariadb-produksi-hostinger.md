# ADR-0015: MariaDB 11.8 sebagai Server Basis Data Produksi (Hostinger), MySQL 8.4 Tetap Acuan

- **Status**: Accepted (disetujui pemilik proyek, 2 Desember 2026; ditambah butir 9, 3 Desember 2026, issue #329, G-358; diamandemen 10 Desember 2026: versi MariaDB yang didukung menjadi 12.3, issue #339, G-364)
- **Terkait**: [ADR-0006](0006-mysql-database-engine.md) (ditambah, tidak digantikan), [ADR-0007](0007-konvensi-skema-mysql.md) (§1 dan §5 diklarifikasi), CLAUDE.md "Test MySQL", ROADMAP §6, §17 (12.5, 12.6, 12.8), konflik C52 (usul)
- **Sumber**: Jalur D, issue #323, PR #324. Server tujuan yang dipilih pemilik: Hostinger Business, MariaDB 11.8.9 dengan `innodb_snapshot_isolation = ON` di tingkat global (tidak dapat diubah pelanggan; `SET SESSION` diverifikasi pemilik di server nyata: global 1, sesi 0).

## Context

ADR-0006 menetapkan MySQL (Server 8.4) sebagai mesin basis data. Seluruh bukti urutan kunci, isolasi transaksi, dan konkurensi (grup test `mysql`, CI `concurrency (MySQL)`) dibangun di atas InnoDB MySQL. Paket hosting yang dipilih untuk produksi hanya menyediakan MariaDB 11.8, yang berbeda dari MySQL dalam beberapa hal yang menyentuh proyek ini:

1. `innodb_snapshot_isolation = ON` (bawaan sejak 11.6.2): MariaDB menolak (galat 1020) penulisan atas baris yang berubah sejak snapshot transaksi. Pola sah di proyek ini (mis. "id dicari tanpa kunci lalu dikunci lewat kunci utama") memicunya; CI pertama di MariaDB: 24 test gagal.
2. Kolom virtual ber-indeks yang membaca kolom CHAR ditolak (galat 1901, ketergantungan `PAD_CHAR_TO_FULL_LENGTH`): `asset_loans.open_asset_id`, `inter_tenant_transfers.open_grant_asset_id`.
3. Pesan pelanggaran UNIQUE berbentuk `for key 'nama_indeks'` (MySQL 8: `'tabel.nama_indeks'`); pencocokan berawalan tabel menjadikan konflik yang dirancang 409 sebagai 500.
4. `utf8mb4_0900_ai_ci` adalah alias kolasi UCA 14.0.0 di MariaDB, bukan kolasi MySQL yang sama.
5. `performance_schema.data_locks` tidak ada.
6. Isolasi transaksi bawaan global server Hostinger adalah `READ-COMMITTED` (bukan `REPEATABLE-READ` seperti MySQL 8.4 dan seluruh CI). Ditemukan 3 Desember 2026 pada deploy staging pertama: `deploy:preflight` butir 5 menolak `REPEATABLE-READ (READ-COMMITTED)` sebelum migrasi. Celah ADR ini sebelumnya: hanya `innodb_snapshot_isolation` yang dipaku untuk sesi, sedangkan seluruh bukti kunci (gap lock, snapshot, grup test `mysql`) mengandaikan REPEATABLE-READ.

## Decision

| # | Hal | Keputusan |
| - | --- | --- |
| 1 | Server produksi | MariaDB **11.8.x** diizinkan sebagai server produksi. Versi lain (termasuk 11.4 LTS dan 12.x) TIDAK didukung sampai diuji lewat job CI versi itu dan dicatat di ADR ini. _(Diamandemen 10 Desember 2026: yang didukung kini 12.3.x, lihat Amandemen.)_ |
| 2 | Acuan | MySQL 8.4 TETAP mesin acuan pengembangan dan CI (ADR-0006 tidak berubah). Kode harus lulus di keduanya |
| 3 | Driver | `DB_CONNECTION=mysql` (driver `mysql`) juga di produksi MariaDB. Driver `mariadb` DILARANG: ia membuat kolom UUID native (melanggar ADR-0007 §1), melewati cabang `utf8mb4_bin` pada `work_sessions.token_hash` (melanggar ADR-0007 §5), tidak memuat init command, dan memakai kolasi bawaan berbeda |
| 4 | Snapshot isolation | Init command koneksi `mysql`: `SET @inventory_session = 1 /*M!110600 , SESSION innodb_snapshot_isolation = OFF */`. Di MySQL hanya variabel tanpa efek; di MariaDB >= 11.6 mematikan snapshot isolation untuk sesi aplikasi saja, sehingga semantik penguncian sama dengan MySQL dan bukti test MySQL berlaku. Variabel `@inventory_session` adalah pembawa komentar versi dan tidak boleh dihapus |
| 5 | Kolom virtual | Ekspresi kolom virtual ber-indeks yang membaca kolom CHAR memakai `rtrim(kolom)` HANYA bila `isMaria()`; MySQL dan SQLite memakai ekspresi asli. Migrasi baru atau `->change()` atas kolom sejenis wajib mengikuti pola ini |
| 6 | Pelanggaran UNIQUE | Pengenalan pelanggaran UNIQUE hanya lewat NAMA INDEKS (tanpa awalan tabel) atau bentuk SQLite `tabel.kolom`; dijaga `UniqueViolationMessageGuardTest`. Disarankan membaca pesan driver (`getPrevious()->getMessage()`), bukan pesan yang memuat SQL |
| 7 | Bukti CI | Job `concurrency (MariaDB 11.8)` (migrate, seed + matriks 58/183, seluruh grup `mysql`, pemeriksaan `version()` = 11.8 dan `@@global` = 1 / `@@session` = 0) WAJIB hijau sebelum merge, setara job MySQL. _(Diamandemen 10 Desember 2026: job `concurrency (MariaDB 12.3)`, `version()` = 12.3.)_ |
| 8 | Test khusus MySQL | Test yang membaca `performance_schema.data_locks` (FM3) dilewati di MariaDB; buktinya berlaku untuk MySQL saja |
| 9 | Isolasi transaksi | Sesi aplikasi dipaku `REPEATABLE READ` lewat kunci `'isolation_level' => 'REPEATABLE READ'` pada koneksi `mysql` (`config/database.php`; Laravel menjalankan `SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ;` pada setiap koneksi). Ditulis TETAP, bukan dari env, supaya tidak dapat salah setel; hanya sesi aplikasi, tanpa hak khusus, setelan global server tidak disentuh. Bukan pembalikan penolakan `READ COMMITTED` di bawah: justru menegakkannya pada server yang bawaannya lain. Preflight butir 5 membaca nilai SESI lewat koneksi aplikasi. Bukti: `SessionIsolationLevelTest` (statis) dan `SessionIsolationMySqlTest` (grup `mysql`: global diubah sementara ke `READ-COMMITTED` lalu dipulihkan, kontrol negatif tanpa kunci membaca `READ-COMMITTED`) |

## Syarat sebelum go-live (masuk daftar periksa 12.8)

_(Diamandemen 10 Desember 2026: pada butir 1 dan 4 di bawah, baca 12.3 untuk 11.8.)_

1. Server produksi: `version()` 11.8.x; `@@session.innodb_snapshot_isolation = 0` lewat koneksi aplikasi; `@@session.transaction_isolation` = REPEATABLE-READ lewat koneksi aplikasi (preflight butir 5; bawaan global server boleh READ-COMMITTED karena sesi dipaku, butir 9); `@@innodb_default_row_format` = DYNAMIC; PAD_ATTRIBUTE kolasi `utf8mb4_0900_ai_ci` dicatat.
2. `.env` produksi `DB_CONNECTION=mysql` (diperiksa, bukan diasumsikan); disarankan penjaga gagal-keras bila driver `mariadb` dipakai di luar `local`/`testing`.
3. Pemeriksaan kesehatan (12.6) membaca butir 1 secara berkala karena versi server dinaikkan oleh host, bukan proyek.
4. Suite test HTTP penuh pernah dijalankan terhadap MariaDB 11.8, atau UAT dilakukan di staging Hostinger.

## Amandemen 10 Desember 2026: MariaDB 12.3 (issue #339, G-364)

**Fakta.** Host menaikkan server dari MariaDB 11.8 ke 12.3.4. Deploy staging ditolak `deploy:preflight` butir 2, sesuai keputusan butir 1 (versi lain tidak didukung sampai diuji).

**Keputusan pemilik:**

1. Server produksi dan staging: MariaDB **12.3.x**. MySQL 8.4 tetap acuan (butir 2 tidak berubah).
2. MariaDB 11.8 **dilepas**: tidak lagi diuji, jadi `deploy:preflight` butir 2 menolaknya. Versi lain tetap tidak didukung.
3. Job CI MariaDB 11.8 **diganti** `concurrency (MariaDB 12.3)` (image `mariadb:12.3`, pemeriksaan `version()` = 12.3 dan `@@global` = 1 / `@@session` = 0), tetap wajib hijau sebelum merge.

**Bukti (dijalankan sesi utama):** seluruh grup test `mysql` atas `main` ca201aa pada MariaDB 12.3.4 lokal (Docker `mariadb:12.3`, global `innodb_snapshot_isolation = ON`, REPEATABLE-READ, row format dynamic): 240 test, 239 lulus, 1 dilewati (FM3, `performance_schema`), 0 gagal, sekitar 41 menit; migrasi dan seed berhasil. Di server asli `db:seed` menghasilkan 3 tenant / 7 role / 58 permission / 183 `role_permissions`.

**Tidak berubah:** butir 3 sampai 6, 8, dan 9. Tidak ada kode proyek yang bercabang menurut nomor versi 11.8: `isMaria()` hanya membedakan MariaDB dari MySQL, dan komentar versi `/*M!110600 ... */` pada init command berlaku untuk 11.6 ke atas, termasuk 12.3.

**Belum terbukti saat amandemen ditulis:** job CI 12.3 (berjalan pada PR issue #339); bukti lokal di atas diambil sebelum D.4b (`main` 7516fa6); suite HTTP penuh tetap belum pernah dijalankan di MariaDB (lihat Utang).

## Alternatif yang ditolak

| Alternatif | Alasan ditolak |
| --- | --- |
| VPS dengan MySQL 8.4 | Menghilangkan semua perbedaan, tetapi biaya dan beban administrasi server (pembaruan keamanan, cadangan) jatuh ke paroki; pemilik memilih hosting terkelola |
| Basis data MySQL eksternal terkelola | Biaya tambahan, latensi lintas jaringan pada setiap transaksi berkunci, dan satu pihak lagi untuk dicadangkan |
| Mengubah isolasi menjadi READ COMMITTED | Mengubah semantik yang dibuktikan seluruh test M (gap lock, snapshot); membuka ulang analisis urutan kunci semua penulis. Lebih besar dari masalahnya (saran awal dukungan Hostinger). Ditegaskan lagi 3 Desember 2026 saat server ternyata READ-COMMITTED bawaan: jawabannya memaku sesi ke REPEATABLE READ (butir 9), bukan melonggarkan preflight atau kode |
| Membiarkan snapshot isolation ON dan mengubah kode | Bertentangan dengan pola rumah "cari tanpa kunci lalu kunci lewat kunci utama" yang dipakai banyak penulis; 1020 hanya berubah menjadi "coba lagi" bagi pengguna |
| Driver `mariadb` Laravel | Lihat Keputusan butir 3 |

## Consequences

- Produksi dan pengembangan berjalan di dua mesin. Setiap perubahan penulis data, kunci, atau migrasi harus hijau di kedua job CI.
- Job CI tambahan memperpanjang waktu CI kira-kira satu job konkurensi.
- Cadangan produksi (`mariadb-dump`) dipulihkan ke MariaDB, bukan ke MySQL dev (nama kolasi dan ekspresi `rtrim` bisa berbeda); prosedur 12.5 menyebut ini.
- Bila kolasi alias ternyata PAD SPACE, kolom UNIQUE teks menganggap spasi di ujung sama (lebih ketat dari MySQL; TrimStrings sudah membuangnya).
- Sesi di luar koneksi aplikasi (konsol hPanel, klien `mariadb` CLI) memakai bawaan global server, yaitu READ-COMMITTED di Hostinger; hanya koneksi aplikasi yang dipaku dan diandalkan bukti kunci, jadi perintah manual yang butuh semantik sama harus menyetel isolasinya sendiri.
- Bila host menaikkan versi ke rilis yang menghapus atau membekukan variabel itu, setiap koneksi gagal (galat keras, bukan data rusak); pemeriksaan kesehatan harus menangkapnya lebih dulu.
- Bila init command tidak berlaku (versi < 11.6 dengan global ON), galat 1020 dikenali detektor konkurensi Laravel: pengguna melihat "coba lagi"; jalur tanpa `ConcurrencyFailure` (mis. `signIn` Portal, utang G-354) menjawab 500. Data tidak rusak.

## Klarifikasi atas ADR lain

- **ADR-0006**: keputusan "MySQL sebagai mesin" tetap berlaku sebagai mesin ACUAN; ADR ini MENAMBAH izin server produksi MariaDB 11.8 dengan syarat di atas _(sejak Amandemen 10 Desember 2026: 12.3)_. Tidak menggantikan.
- **ADR-0007 §1**: `CHAR(36)` tetap; di MariaDB dicapai lewat driver `mysql`.
- **ADR-0007 §5**: `utf8mb4_0900_ai_ci` di MariaDB adalah alias UCA 14.0.0; aturan `utf8mb4_bin` untuk token/hash tetap dan hanya tercapai lewat driver `mysql`.

## Utang yang dicatat (bukan terlupa)

- Test `m7` (`ImportConfirmConcurrencyTest`) gagal sekali secara acak di MariaDB (`SplFileInfo::getType(): Lstat failed ... result.json`): dua konfirmasi impor bersamaan sama-sama memanggil `deleteDirectory` pada folder sesi yang sama. Tidak terkait MariaDB; klik ganda Konfirmasi Impor dapat menjawab 500 kepada pihak yang kalah, data tetap utuh (UNIQUE `ImportBatch`). Dibawa ke Fase 12.1/12.3.
- FM3 hanya MySQL; seluruh suite HTTP belum pernah dijalankan di MariaDB (kueri baca, GROUP BY, `like ... escape`, kolom JSON).
- Fallback `str_contains($message, 'cancels_transfer_id')` di `AssetMover` cocok dengan teks SQL INSERT mana pun ke `asset_transfers` (bawaan lama; aman selama tabel itu hanya punya satu UNIQUE).
- Penjaga gagal-keras untuk driver `mariadb` belum ada; sementara hanya daftar periksa deploy.
- Penjaga `UniqueViolationMessageGuardTest` hanya menangkap literal berakhiran `_unique`.

## Do not reopen

Bila kelak muncul kebutuhan yang bertentangan (mis. pindah host atau versi baru), laporkan sebagai konflik dan tambah ADR baru; jangan mengubah butir di atas diam-diam.

## Referensi

Issue #323, PR #324; `config/database.php` (koneksi `mysql`); migrasi `2026_10_11_010001`, `2026_10_12_151510`; `tests/Feature/Concurrency/UniqueViolationMessageGuardTest.php`; `.github/workflows/tests.yml` job `mariadb`; MDEV-35124 dan catatan rilis MariaDB 11.6.2.
