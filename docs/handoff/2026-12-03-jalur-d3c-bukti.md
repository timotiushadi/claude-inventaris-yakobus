# Bukti perbaikan D.3c: izin rilis dipasang eksplisit agar web server dapat membaca rilis (jalur D)

3 Desember 2026, issue #331, branch `fix/331-release-file-modes` (dari `main` b46bb82, sesudah #329 dimerge PR #330), tingkat A (perilaku skrip deploy). Keputusan: ROADMAP G-359 (keputusan arsitek, pemilik menyetujui perbaikan 3 Desember 2026). Tanpa migrasi, tanpa kapabilitas baru (seed tetap 58 / 183), tanpa perubahan klien atau dependensi, tanpa perubahan `deploy.yml`.

## 1. Temuan

Deploy staging kedua (run 47040257543, commit b46bb82) lulus `deploy:preflight` (butir 5 `REPEATABLE-READ`, G-358), menjalankan semua migrasi, dan mengaktifkan rilis, tetapi pemeriksaan kesehatan menerima 404 pada SETIAP jalur (juga `/robots.txt` dan `/build/manifest.json`): halaman statis bawaan hosting (`server: hcdn`), bukan 404 aplikasi.

Penyebab (pemeriksaan baca-saja di server, dari koordinator): web server berjalan di grup `apache` (home `drwx--x--- <PENGGUNA> apache`), bukan di grup berkas pemilik. `remote.sh` berjalan dengan `umask 027`, jadi `releases`, folder rilis, dan `public` lahir 750, semua berkas 640, dan `shared`, `shared/storage`, `shared/storage/app`, `shared/storage/app/public` 700/750. Baginya hanya bit "other" yang berlaku, sehingga rantai tidak dapat ditelusuri.

Ini temuan M4 review Opus D.3 yang terbukti nyata: uji docroot di runbook memakai izin bawaan (755/644) dan tidak mereproduksi kondisi deploy; risikonya tercatat sebagai keputusan pemilik (utang D.3 butir 12, R12) tanpa perbaikan skrip. Pemilik melakukan `chmod` manual satu kali (situs hidup); tanpa perbaikan kode setiap deploy membuat rilis 750 lagi.

Keadaan akhir yang terbukti berfungsi di server (dasar keputusan): `releases` dan folder rilis 711; `shared`, `shared/storage`, `shared/storage/app` 711; `shared/storage/app/public` 755; pohon `public/` folder 755 dan berkas 644 (find tanpa mengikuti tautan `public/storage`); `app/`, `config/`, `vendor/`, `bootstrap/cache` tetap 750/640; `shared/.env` 600; `.my.cnf` 600.

## 2. Perubahan

| Berkas | Isi |
|---|---|
| `scripts/deploy/remote.sh` | Fungsi `set_dir_mode` (folder biasa, bukan tautan, atau `die`; `chmod` gagal = `die`) dan `apply_release_modes <id>`: 711 `releases`, `releases/<id>`, `shared`, `shared/storage`, `shared/storage/app`; 755 `shared/storage/app/public` (folder itu saja); `find -P ... -type d -exec chmod 755` dan `-type f -exec chmod 644` pada `releases/<id>/public` (titik awal wajib folder biasa). Dipanggil: ujung `prepare` (sesudah semua artisan), `activate` (sesudah pemeriksaan docroot, sebelum catat `previous_release` dan menukar `current`), `rollback` (pada rilis TUJUAN, sebelum menukar). `tar --no-same-permissions`. `umask 027` tidak diubah |
| `tests/Feature/Deploy/ReleaseModesScriptTest.php` | Baru: kasus M1-M10b, termasuk M8b, M8c, dan M9a (bagian 3); penjaga statis M10/M10b diperkuat sesudah review Opus (MINOR-1, bagian 4a) |
| `tests/Support/DeploySandbox.php` | `makeRelease` ikut membuat `shared/storage/app/public` (`activate`/`rollback` memasang izin rantai yang menyentuhnya); `makeLegacyRelease` (rilis gaya skrip lama 750/640, rantai 750); `stageRelease` menerima `$fileModes`; `modes()` dan `otherAccessible()`; `installChmodGuard()` (`chmod` palsu gagal bila argumen memuat `FAKE_CHMOD_FAIL`, juga bagi `find -exec chmod`); `php` palsu menulis `bootstrap/cache/config.php` (optimize) dan `public/storage` + `public/dibuat-artisan.txt` (storage:link) bila `FAKE_LARAVEL_FILES=1` |
| `docs/deploy/runbook-staging.md` | Bagian 2: `chmod 711 ~/apps ~/apps/aset-staging`; bagian 3 langkah 3: uji DUA kali (750/640 dahulu, mengharapkan 404 `server: hcdn`; lalu 755/644), arti 404 lawan 403, `namei -l`; "Cara kerjanya"; bagian 7: daftar periksa izin rilis (termasuk `stat -L` pada `current`), foto aset "disk publik" dengan diagnosis gambar 403/404 (`namei -l`, `find -P ... ! -perm -001`), dan pemeriksaan `curl -sI .../storage/` (403/404, bukan daftar isi); bagian 8: diagnosis "404 pada semua jalur dengan `server: hcdn`" + perbaikan manual (tanpa `chmod -R`); R12 |
| `docs/ROADMAP.md` | G-359 baru; utang D.3 butir 12 dilunasi (kecuali folder pembungkus `~/apps`) |
| `CLAUDE.md` | Satu kalimat di konvensi "Deploy otomatis ke staging" |

Tidak ada test lama yang menegaskan izin lama (yang ada hanya pemeriksaan batas `.env`/`.my.cnf`, tidak berubah); satu-satunya penyesuaian test lama adalah `makeRelease` di perlengkapan (alasan: `activate` dan `rollback` kini memasang izin rantai `shared/storage/...`, yang dalam keadaan nyata selalu ada karena `prepare` membuatnya lebih dulu).

## 3. Test (`ReleaseModesScriptTest`)

| ID | Jenis | Yang dibuktikan |
|---|---|---|
| M1 | sandbox | Setelah `prepare` (rantai awal 700): mode PERSIS 34 jalur: rantai 711/755, `public/` (folder 755; berkas 644 termasuk berkas berizin 750 di paket dan berkas buatan artisan), tertutup (`app`, `config`, `vendor`, `bootstrap`, `bootstrap/cache` 750; berkas 640; `bootstrap/cache/config.php` 640), `shared/.env` 600, `shared/.my.cnf` 600, `shared/storage/{framework,logs,app/private}` 750, `backups` 750, cadangan 600 |
| M2 | sandbox | Penjaga rahasia: di luar `public/` hanya folder rantai (711) yang punya bit "other" (`find ... ! -type l -perm /007`: persis `releases`, `releases/<id>` dan `shared`, `shared/storage`, `shared/storage/app`), `backups` kosong; tidak ada berkas terbaca-"other" yang memuat nilai rahasia (APP_KEY di `.env`, cache konfigurasi) |
| M3 | sandbox | Tautan tidak diikuti: `public/leak -> ../.env` (menuju `shared/.env`) dan `public/storage` (menuju `shared/storage/app/public`): `shared/.env` tetap 600; isi tujuan (berkas 640, folder 750) tidak berubah; folder tujuan itu sendiri 755; kedua tautan masih tautan |
| M4 | sandbox | Rilis lama (750/640) tidak disentuh `prepare` rilis lain |
| M5 | sandbox | Izin dipasang SESUDAH artisan: berkas yang ditulis `storage:link` di `public/` berakhir 644; cache konfigurasi 640 |
| M6 | sandbox | `activate` memasang ulang izin (rilis dirusak jadi 750/640 lalu diaktifkan), idempoten dua putaran, `current` bertukar |
| M7 | sandbox | `rollback` ke rilis buatan skrip lama (rantai 750): tujuan jadi 711/755/644, rilis yang ditinggalkan tidak disentuh |
| M8 x4 | sandbox | `chmod` gagal pada: `releases`, `shared/storage/app/public`, folder di `public/`, berkas di `public/` menghentikan `prepare`: pesan "GAGAL: chmod ... gagal" tanpa jalur absolut, rilis dibuang, `current` tetap |
| M8b, M8c | sandbox | `chmod` gagal menghentikan `activate` (tanpa `previous_release`, tanpa `current.next`) dan `rollback` (`current` dan `previous_release` tetap) |
| M9a x2 | sandbox | `public` rilis atau `shared/storage` berupa tautan ditolak ("bukan folder biasa") dan tujuan tautan (700) tidak di-chmod |
| M10, M10b | statis (jalan juga di Windows) | `remote.sh` tanpa `chmod -R`/`--recursive`; tanpa `find` yang memuat `-L`, `-H`, atau `-follow` di posisi mana pun (baris sambung `\` digabung lebih dulu); setiap baris kode `umask` persis `umask 027` atau `umask 077` (daftar izin); `umask 027`, `--no-same-permissions`, dan dua baris `find -P` hadir. Kontrol positif M10b: 20 contoh buruk tertangkap (termasuk `umask 0022`, `umask u=rwx,go=rx`, `find -P -L`, `find "$x" -L`, `find ... -H`, `find` dengan `-L` di baris sambung); kontrol negatif: komentar dan enam bentuk sah (`chmod 755 -- "$dir"`, dua baris `find -P ... || die` persis seperti di skrip, satu `find -P` baris sambung, `umask 027`, `umask 077` berindentasi) tidak ditandai |

## 4. Bukti merah (mutasi lokal, tidak di-commit)

Dijalankan di kontainer Linux `php:8.4-cli` sebagai `www-data` (meniru CI), kecuali MU10 (root). Berkas dipulihkan dan sha1 dicek sesudah tiap mutasi.

| Mutasi | Test yang menjadi merah |
|---|---|
| MU1a hapus chmod 711 `releases` | M1, M2, M6, M7, M8 (x4), M8b, M8c |
| MU1b hapus chmod 711 `shared` | M1, M6, M7 |
| MU1c hapus chmod 755 `shared/storage/app/public` | M1, M6, M7, M8 |
| MU1d hapus chmod 711 folder rilis | M1, M2, M6, M7 |
| MU1e folder rilis 755 bukan 711 | M1, M6, M7 |
| MU2 `chmod -R 755` seluruh rilis (ganti dua `find`) | M1, M2, M4, M5, M6, M7, M8, M10 |
| MU3 `find -L` | M3, M10 |
| MU4a / MU4b `find ... || true` (folder / berkas) | M8 |
| MU4c `set_dir_mode ... || true` | M8, M8b, M8c |
| MU5 `set_dir_mode` tanpa `! -L` | M9a (kedua kasus) |
| MU6 `chmod 644 "$release/.env"` (menembus tautan) | M1, M2, M3, M6, M7 |
| MU7 `chmod 644 shared/.my.cnf` | M1, M2, M6, M7 |
| MU8 izin dipasang sebelum artisan | M1, M5 |
| MU9a tanpa izin di `activate` | M6, M8b, M9a |
| MU9b tanpa izin di `rollback` | M7, M8c |
| MU9c tanpa izin di `prepare` | M1, M2, M4, M5, M8 |
| MU10 tanpa `--no-same-permissions` (root) | M1, M2, M6, M10 |
| MU11 `chmod -R 755 shared/storage` | M1, M2, M3, M6, M7, M10 |
| MU12 berkas `public` 755 | M1, M4, M5, M6, M7, M10 |
| MU13 folder `public` tidak diatur | M1, M6, M7, M8, M10 |
| MU14 `umask 022` | M1, M2, M5, M6, M10 |
| MU15 `chmod -R` pada `shared/storage/app/public` | M3, M10 |
| MU16 `shared/storage/app` 755 | M1, M6, M7 |

Catatan: sebagai root, tanpa `--no-same-permissions` tar mempertahankan izin arsip (755/644) sehingga `app/` terbuka (MU10); di CI (non-root) bendera itu setara, jadi buktinya hanya di kontainer root.

### 4a. Bukti merah penjaga statis yang diperkuat (review Opus, MINOR-1)

Celah regex lama: `umask` hanya ditolak untuk nilai 22/02/00/0 (jadi `umask 0022` lolos karena tidak ada batas kata sesudah `00`; `umask u=rwx,go=rx` tidak dikenal), dan `find` hanya ditolak bila `-L`/`-H` berada tepat di sesudah `find` (jadi `find -P -L ...` dan `find "$x" -L` lolos, padahal GNU find memakai opsi tautan TERAKHIR sehingga tautan tetap diikuti). Perbaikan: (a) daftar izin `umask`: setiap baris kode yang memuat `umask` harus persis `umask 027` atau `umask 077`; (b) `find` apa pun yang memuat `-L`, `-H`, atau `-follow` di posisi mana pun pada perintahnya ditolak, dengan baris sambung `\` digabung lebih dulu; (c) empat contoh celah (dan delapan lain) masuk daftar buruk M10b, bentuk sah yang benar-benar ada di skrip masuk daftar negatif.

Mutasi: fungsi `forbiddenModeCommands()` dikembalikan ke regex lama (berkas dipulihkan, sha1 dicek). Hasil:

| Contoh | Regex lama |
|---|---|
| `umask 0022` | LOLOS (tidak tertangkap) |
| `umask u=rwx,go=rx` | LOLOS |
| `find -P -L "$x" -type f` | LOLOS |
| `find "$x" -L` | LOLOS |

Dengan regex lama `ReleaseModesScriptTest` MERAH: `test_m10b_the_static_guard_catches_the_forbidden_commands_it_looks_for` gagal pada `find -P -L "$release/public" -type f -exec chmod 644 -- {} +` ("Failed asserting that two arrays are not identical"; 17 test, 1 gagal, 1 lulus, 15 dilewati di Windows). Dengan fungsi baru: hijau (2 lulus, 15 dilewati di Windows; 65 lulus di Linux).

## 5. Hasil pemeriksaan

- Pint `--test`: passed. PHPStan: 0 galat.
- `ReleaseModesScriptTest` + `RemoteDeployScriptTest` di kontainer Linux `php:8.4-cli`: 65 lulus, 0 dilewati, sebagai `www-data` (non-root, meniru CI) DAN sebagai root.
- `tests/Feature/Deploy` penuh di Windows (`--fail-on-warning`): 239 test, 202 lulus, 37 dilewati (test izin POSIX), 0 gagal (diulang sesudah putaran review). Di kontainer Linux (putaran pertama): 236 lulus, 2 dilewati, 1 gagal (temuan sampingan di bawah).
- Putaran review (MINOR-1 sampai MINOR-4, NIT): ulang `ReleaseModesScriptTest` + `RemoteDeployScriptTest` di kontainer Linux `php:8.4-cli` baru: 65 lulus (580 asersi) sebagai `www-data` dan 65 lulus sebagai root.
- shellcheck (`remote.sh`, `build-package.sh`) dan actionlint (semua workflow) lewat kontainer: keluar 0, tanpa temuan (putaran pertama; `remote.sh` dan `deploy.yml` tidak berubah pada putaran review, jadi tidak diulang).
- Suite penuh di Windows (`--fail-on-warning`, putaran pertama): 4034 test, 3762 lulus, 272 dilewati, 0 gagal. Tidak diulang pada putaran review: yang berubah hanya test penjaga statis dan dokumen.
- Belum dijalankan lokal: grup `mysql` (tidak ada perubahan penulis data, kunci, atau migrasi) dan CI GitHub; CI adalah pemeriksa independen (job `tests` menjalankan test izin POSIX di Ubuntu non-root).

Temuan sampingan: di kontainer `php:8.4-cli` TANPA ekstensi `pdo_mysql`, `SessionIsolationLevelTest::test_i3b_*` (dari #329) gagal karena `config('database.connections.mysql.options')` kosong tanpa ekstensi itu. Bukan akibat perubahan ini; CI dan Windows memuat `pdo_mysql`.

## 6. Keputusan di luar instruksi tertulis, dan yang tidak terbukti lokal

- `activate` ikut memasang izin (bukan hanya `prepare` dan `rollback`): satu jalur kode, idempoten; rilis yang akan aktif tidak pernah tak terbaca walau disiapkan oleh versi skrip lain.
- `rollback` memasang izin pada rilis tujuan: rilis buatan skrip lama berizin 750/640; tanpa ini rollback otomatis (pemeriksaan kesehatan gagal) justru memulihkan 404.
- `tar --no-same-permissions` supaya hasil ekstrak sebagai root pun mengikuti umask (ditambahkan agar test deterministik di kontainer root; tidak mengubah perilaku non-root).
- Skrip TIDAK mengubah izin `~/apps` dan `~/apps/aset-staging`; ditangani runbook bagian 2 (`chmod 711`, `namei -l`).
- `deploy.yml` tidak diubah: `/build/manifest.json` sudah membuktikan rantai dan izin `public/`; `/robots.txt` rute dinamis, tidak menambah bukti tentang izin.
- Tidak terbukti lokal: perilaku web server hosting (grup `apache`); izin berkas unggahan Laravel di `shared/storage/app/public` (Flysystem 0755/0644 untuk disk publik); bukti akhirnya adalah deploy staging berikutnya dan daftar periksa runbook bagian 7 (`stat` dan `find` pada rilis aktif). Bagian rantai rilis dan `public/` TERPENUHI di deploy sungguhan (bagian 7); yang tersisa hanya izin folder foto yang dibuat PHP web (MINOR-2).

Catatan putaran review Opus (tanpa BLOCKER dan MAJOR):

- MINOR-1: penjaga statis diperkuat (bagian 4a).
- MINOR-2 (DUGAAN, belum terbukti): foto aset dan ruangan memakai disk `public` (`AssetController`, `QrRoomController`), bukan disk privat seperti tertulis semula di runbook (sudah diperbaiki jadi "disk publik"). Folder baru di bawah `shared/storage/app/public` dibuat Flysystem dengan `mkdir 0755` tanpa `chmod` sesudahnya, jadi izin hasilnya mengikuti umask proses PHP web yang belum diketahui di Hostinger; bila umask itu 027 atau lebih ketat, folder foto baru tidak dapat ditelusuri web server dan gambar menjawab 403/404 walau rantai rilis benar. Harus diperiksa di uji asap staging: unggah foto aset lalu muat; diagnosis di runbook bagian 7 (`namei -l` pada berkas foto dan `find -P ~/apps/aset-staging/shared/storage/app/public -type d ! -perm -001`). Tidak ada perubahan skrip untuk ini.
- MINOR-3 (utang, tanpa perubahan kode): rantai pembungkus `~/apps` dan `<DEPLOY_PATH>` tidak diperiksa skrip. Gejala bila bit `o+x`-nya hilang: `prepare` dan `activate` hijau tetapi semua jalur menjawab 404 `server: hcdn`, dan rollback juga 404. Saran untuk checkpoint terpisah: periksa `o+x` di awal `prepare` dan `activate` lewat pola `require_mode_at_most` dengan pesan relatif (tanpa jalur absolut). Dicatat di ROADMAP G-359.
- MINOR-4: runbook bagian 7 memuat pemeriksaan `curl -sI https://staging-aset.parokisaya.com/storage/` yang harus menjawab 403 atau 404, bukan daftar isi: `public/.htaccess` hanya memuat `Options -Indexes` di dalam `<IfModule mod_negotiation.c>`, yang belum pasti berlaku di LiteSpeed. Bila yang tampil daftar isi, itu keputusan pemilik (jangan menurunkan `shared/storage/app/public` ke 711 tanpa pengujian; yang terbukti jalan di server adalah 755).
- NIT-1: penomoran docblock test diperbaiki (penjaga statis = M10 dan M10b; M9a menjalankan skrip); kasus lengkap M1-M10b (termasuk M8b, M8c, M9a) tertulis di ROADMAP G-359 dan bagian 2 di atas.
- NIT-2 (diterima): `apply_release_modes` di `prepare` berjalan sesudah migrasi; diterima karena `activate` memasang ulang izin yang sama sebelum menukar `current`, jadi rilis yang aktif tidak pernah tak terbaca.
- NIT-3: `stat -L -c '%a %n' ~/apps/aset-staging/current` ditambahkan ke daftar periksa runbook bagian 7 (harus `711`).
- MINOR-5 (`deploy.yml`, komentar usang) sengaja tidak diubah; NIT-4 tanpa tindakan.

## 7. Hasil di CI dan deploy staging sungguhan (3 Desember 2026)

Bukti akhir yang tidak dapat diperoleh lokal. Tanpa `chmod` manual pada rilis baru: izin rilis `20261203100724-78183f4384fb` seluruhnya dipasang `remote.sh`.

### 7.1 CI dan merge

| Langkah | Hasil |
|---|---|
| PR #332 (commit bbdd9d7), run `tests` 47074484208 | Keempat job hijau: `lint · typecheck · test`, `migrate · seed (MySQL)`, `concurrency (MySQL)`, `concurrency (MariaDB 11.8)` |
| Merge (squash) ke `main` | 78183f4, 09:37 UTC; disetujui pemilik sesudah CI hijau |
| Run `tests` atas `main` 78183f4 (47077941849) | Hijau |
| Run `deploy-staging` 47082864747 (78183f4, mulai 10:07 UTC) | Hijau: job `build package` dan `deploy to staging` sukses, termasuk langkah "Upload, prepare, activate, and check health" (pemeriksaan kesehatan dari runner untuk `/up`, `/login`, `/build/manifest.json`) |

Run `deploy-staging` sebelumnya tetap merah di riwayat GitHub dan tidak berubah sendiri: 47009459915 (cbc850e, preflight butir 5, diperbaiki #329/#330) dan 47040257543 (b46bb82, 404 pada semua jalur; diperbaiki #331/#332; rollback juga gagal karena itu deploy pertama tanpa rilis sebelumnya).

### 7.2 Pemeriksaan dari luar (koordinator, sesudah deploy)

| Alamat | Hasil |
|---|---|
| `/up` | 200 |
| `/login` | 200, header `X-Robots-Tag: noindex, nofollow` |
| `/build/manifest.json` | 200 `application/json` |
| `/robots.txt` | 200 `text/plain` |
| `/storage/` | 403 (bukan daftar isi folder; butir daftar periksa runbook bagian 7 terpenuhi) |

### 7.3 Pemeriksaan di server (baca-saja)

`current` menunjuk rilis `20261203100724-78183f4384fb`; `shared/previous_release` = `20261203050735-b46bb8268994` (rilis deploy kedua, dasar rollback); dua rilis ada di `releases/`.

| Jalur (relatif terhadap `~/apps/aset-staging`) | Mode |
|---|---|
| `current` (folder rilis, lewat tautan), `releases`, `shared`, `shared/storage`, `shared/storage/app` | 711 |
| `shared/storage/app/public`, `current/public` | 755 |
| `current/public/index.php`, `current/public/build/manifest.json` | 644 |
| `shared/.env` | 600 |
| `current/app`, `current/vendor`, `current/bootstrap/cache` | 750 |

`find -P current/public` mencari folder bukan 755 atau berkas bukan 644: tidak ada hasil. `find -P shared/storage/app/public -type d ! -perm -001` (folder tanpa hak telusur "other"): tidak ada hasil. Sama dengan keadaan yang dibuktikan berfungsi secara manual (bagian 1) dan dengan yang dijamin M1/M2.

### 7.4 Yang masih terbuka

- MINOR-2 (dugaan): foto aset yang diunggah lewat web belum diuji (folder baru buatan PHP web mengikuti umask web yang tidak diketahui). Diperiksa pemilik di uji asap staging: unggah foto aset lalu muat; diagnosis di runbook bagian 7.
- MINOR-3 (utang): izin `~/apps` dan `~/apps/aset-staging` tidak diperiksa skrip (diatur manual, runbook bagian 2).
- Bukti `rollback` pada server sungguhan belum ada (hanya test sandbox M7/M8c); rilis 20261203050735 masih tersedia sebagai tujuannya.
