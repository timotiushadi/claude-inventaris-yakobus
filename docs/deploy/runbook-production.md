# Runbook produksi: deploy manual ke `aset.parokisaya.com`

Jalur D, checkpoint D.4c (issue #343, ROADMAP G-365), [ADR-0015](../adr/0015-mariadb-produksi-hostinger.md). Berlaku HANYA untuk produksi. Pendamping
[runbook staging](runbook-staging.md): penjelasan mendalam (izin G-359, penanda rilis R2, penyetelan PHP web 2b) tidak diulang di sini, tetapi setiap perintah yang
memakai jalur produksi ditulis lengkap di bawah.

## 0. Pengantar dan batas

**Repo ini PUBLIK.** Jangan menulis kunci, kata sandi, alamat IP, atau nama pengguna hosting di berkas mana pun di repo, di issue, atau di komentar PR. Jalur server
ditulis sebagai placeholder `<HOME>`, nilai sebenarnya hanya ada di environment GitHub `Production` (sebagai **secret**) dan di server. Log GitHub Actions dapat
dibaca siapa saja; jalur server WAJIB secret (bukan variable) dan jangan pernah menambah perintah yang mencetaknya.

- Produksi dideploy lewat workflow `deploy-production` (`.github/workflows/deploy-production.yml`), **dipicu manual** oleh pemilik dari tab Actions. Tidak ada
  pemicu otomatis, dan tidak ada saklar variable: pengamannya adalah persetujuan penyetuju environment `Production`. Mematikan darurat: Actions > `deploy-production` >
  menu titik tiga > Disable workflow.
- Data nyata (aset asli, akun pengguna nyata) baru boleh masuk SESUDAH Gate Fase 6 (keputusan pemilik P3) dan setelah risiko R1 (satu akun Unix untuk staging dan
  produksi) diputuskan (butir 13). Sebelum itu produksi boleh dideploy tetapi tetap kosong.
- Produksi **tanpa cron dan tanpa pekerja antrean** (`QUEUE_CONNECTION=sync`; `routes/console.php` tidak punya jadwal). Tidak ada yang perlu dipasang di hPanel untuk itu.
- Produksi tetap `noindex` (keputusan pemilik P5): `SEARCH_INDEXING_ENABLED=false`.
- Larangan ringkas ada di bagian 12; risiko yang diketahui di bagian 13.

Cara kerja workflow, tiga job berurutan:

1. **`gate`**: masukan satu-satunya `sha` (commit lengkap, 40 heksadesimal huruf kecil). Hanya jalan dari cabang `main`. Lolos hanya bila (a) `sha` itu masih HEAD
   `main` dan (b) run TERAKHIR workflow `tests` (event push, cabang `main`, repo ini sendiri) untuk `sha` itu berkesimpulan `success`. Ringkasan run memuat `sha` dan tautan
   run `tests` sebagai bahan cek manual. Tanpa checkout, tanpa rahasia.
2. **`build`**: membangun paket dari `sha` hasil gerbang (bukan dari masukan mentah). Tanpa environment dan tanpa rahasia. Artefak hidup 3 hari.
3. **`deploy`**: environment `Production`; **persetujuan manual terjadi SEBELUM langkah mana pun di job ini**. Langkah pertama memeriksa lagi bahwa `main` belum bergerak sejak
   gerbang: bila sudah bergerak job MERAH ("main bergerak sejak gerbang; jalankan ulang"), produksi tidak berubah, dispatch ulang dengan SHA terbaru. Sesudahnya langkahnya
   sama dengan staging (unggah, `prepare`, `activate`, pemeriksaan kesehatan), dengan tiga beda: `EXPECT_ENV=production` (preflight butir 7, 10, dan 11-12 ketat;
   **butir 15 menolak jejak data contoh**), `shared/.my.cnf` WAJIB (cadangan basis data sebelum migrasi), dan pin nilai produksi di langkah validasi (jalur berakhir
   `aset-production`, `APP_URL` persis alamat produksi, host `DOCROOT_PATH` sama dengan host `APP_URL`).

Tata letak di server (`<DEPLOY_PATH>` = `<HOME>/apps/aset-production`): `current` (tautan), `releases/<id>` (5 terakhir), `shared/.env`, `shared/.my.cnf`,
`shared/storage`, `shared/previous_release`, `incoming/`, `backups/` (7 cadangan terakhir). Rollback hanya mengembalikan KODE; skema basis data tidak mundur.

## 1. Persiapan di hPanel (sekali, pemilik)

1. Domain `aset.parokisaya.com` aktif dengan SSL. **Catat tanggal kedaluwarsa SSL** (sertifikat berlaku sampai 1 Maret 2027) dan tandai satu pengecekan di Februari 2027:
   perpanjangan otomatis lewat docroot yang bertautan belum terbukti (H2). Bila perpanjangan gagal, HTTPS mati dan Portal Vendor menolak semua permintaan.
2. Versi PHP **web** untuk domain ini = 8.4 (PHP Configuration, setelan PER DOMAIN: tidak mewarisi staging). PHP **CLI** bawaan SSH adalah 8.2, jadi semua perintah artisan
   WAJIB memakai biner 8.4 eksplisit (`PHP_BIN`, bentuk `/opt/alt/php84/usr/bin/php`), tidak pernah `php` polos.
3. Di PHP Configuration domain ini setel `zend.exception_ignore_args = On`. Setelan ini WAJIB benar di PHP web: `/up` menjawab 500 bila salah (`deploy:preflight` butir 10 ketat
   di produksi), dan deploy akan di-rollback. Jangan menaruhnya di `.user.ini` atau `.htaccess` di docroot (lihat bagian 12 dan runbook staging 2b).

## 2. Basis data (sekali, pemilik)

Basis data produksi harus KOSONG dan berkredensial BARU. Basis data lama di domain ini pernah dipakai staging dan memuat akun latihan bersandi lemah yang sudah dianggap
dipublikasikan (R8). Cara yang diputuskan pemilik (Q1): hapus basis data lama lalu buat baru di hPanel.

1. Pastikan staging TIDAK memakai basis data yang akan dihapus. Di server:

```bash
grep '^DB_DATABASE=' ~/apps/aset-staging/shared/.env
```

   Bandingkan nama itu dengan nama basis data produksi di hPanel > Databases. **Bila SAMA, BERHENTI** dan lapor: jangan menghapus apa pun.
2. (Opsional, disarankan bila basis data lama memuat sesuatu yang mungkin dibutuhkan) simpan dulu salinannya di komputer Anda lewat phpMyAdmin (Export). Folder
   `backups/` produksi baru dibuat di bagian 4.
3. Di hPanel > Databases: hapus basis data produksi lama, lalu buat basis data BARU dan pengguna BARU dengan kata sandi BARU (nama basis data boleh sama dengan yang lama).
   Catat nama, pengguna, dan kata sandinya di pengelola kata sandi pribadi, bukan di repo. Nama basis data selanjutnya ditulis `<NAMA_DB>`.
4. Jangan memakai pengguna basis data staging untuk produksi.

## 3. Uji HTTPS di domain produksi SEBELUM docroot diubah (sekali, pemilik)

Portal Vendor menolak permintaan non-HTTPS bila `APP_ENV=production` (`PortalResponseHeaders::rejectsInsecure()` memakai `isSecure()` mentah, tanpa proxy tepercaya, G-317).
Staging tidak pernah menjalankan cabang itu, jadi hasil staging tidak membuktikan apa pun untuk produksi. Buktikan di domain produksi SEBELUM deploy pertama.

1. Folder `<HOME>/domains/aset.parokisaya.com/public_html` sekarang masih folder biasa bawaan hosting. Buat berkas sementara `cek-https.php` di dalamnya (lewat File Manager
   hPanel atau SSH) dengan isi yang hanya mencetak enam nilai ini (versi, sapi, ignore_args, https_terisi, port, forwarded_proto_terisi) dan tidak ada yang lain:

```bash
cat > ~/domains/aset.parokisaya.com/public_html/cek-https.php <<'PHP'
<?php
header('Content-Type: text/plain');
echo 'versi=', PHP_VERSION, "\n";
echo 'sapi=', php_sapi_name(), "\n";
echo 'ignore_args=', ini_get('zend.exception_ignore_args'), "\n";
echo 'https_terisi=', isset($_SERVER['HTTPS']) ? 'ya' : 'tidak', "\n";
echo 'port=', $_SERVER['SERVER_PORT'] ?? '', "\n";
echo 'forwarded_proto_terisi=', isset($_SERVER['HTTP_X_FORWARDED_PROTO']) ? 'ya' : 'tidak', "\n";
PHP
```

2. Buka `https://aset.parokisaya.com/cek-https.php` di peramban dan catat hasilnya, lalu **HAPUS berkas itu SEGERA** dan pastikan alamat itu menjawab 404:

```bash
rm ~/domains/aset.parokisaya.com/public_html/cek-https.php
curl -s -o /dev/null -w '%{http_code}\n' https://aset.parokisaya.com/cek-https.php
```

3. Syarat lanjut: `versi` 8.4.x, `ignore_args` bernilai `1` (atau On/yes/true), dan `https_terisi=ya`. Periksa juga bahwa alamat `http://` dialihkan ke `https://`:

```bash
curl -sI http://aset.parokisaya.com/ | head -3
```

   Baris pertama harus 301 atau 302 dengan `Location` berawalan `https://`.
4. **Bila `https_terisi=tidak`: BERHENTI.** Itu penghalang D.4d dan butuh keputusan G-317 (memasang pemeriksa HTTPS sesudah `TrustProxies`), bukan perbaikan di runbook. Jangan
   melanjutkan ke deploy. Lapor ke sesi pengembangan.
5. Jangan meninggalkan halaman info PHP apa pun di server.

## 4. Server: folder, `.env`, `.my.cnf` (sekali, pemilik)

Masuk lewat SSH, lalu:

```bash
export PHP_BIN=/opt/alt/php84/usr/bin/php
"$PHP_BIN" -v | head -1
mkdir -p ~/apps/aset-production/{shared,incoming,releases,backups}
touch ~/apps/aset-production/shared/.env
chmod 600 ~/apps/aset-production/shared/.env
chmod 711 ~/apps ~/apps/aset-production
```

Baris pertama harus PHP 8.4.x. `chmod 711` pada dua folder pembungkus memberi web server hak MENELUSURI tanpa melihat daftar isinya (alasannya ada di runbook staging bagian 2);
skrip deploy mengurus izin sisanya (G-359).

1. Buka `~/apps/aset-production/shared/.env` di editor server dan tempel isi templat `docs/deploy/env.production.example`. Isi `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` dari
   bagian 2. **`DB_CONNECTION` tetap `mysql`, jangan `mariadb`.** `APP_URL=https://aset.parokisaya.com`, sama persis dengan variable `APP_URL` di GitHub (bagian 7). Izin harus tetap 600.
   `INVENTORY_DEMO_ACCOUNTS` tetap `false`.
2. Bangkitkan `APP_KEY` **BARU** dengan biner 8.4 dan tempel ke baris `APP_KEY=`. **Jangan menyalin kunci staging atau mesin lain**:

```bash
"$PHP_BIN" -r 'echo "base64:".base64_encode(random_bytes(32)), PHP_EOL;'
```

3. Buat `shared/.my.cnf` (izin 600; di produksi WAJIB: `prepare` menolak tanpa berkas ini). Sandi dibaca dengan `read -r -s` (tidak tampil, tidak masuk riwayat), diberi
   tanda kutip, dan variabel dibuang sesudahnya:

```bash
umask 077
read -r -p 'Pengguna basis data: ' DB_USER_INPUT
read -r -s -p 'Kata sandi basis data: ' DB_PASS_INPUT; echo
printf '[client]\nuser="%s"\npassword="%s"\nhost=localhost\n' "$DB_USER_INPUT" "$DB_PASS_INPUT" > ~/apps/aset-production/shared/.my.cnf
unset DB_USER_INPUT DB_PASS_INPUT
stat -c %a ~/apps/aset-production/shared/.my.cnf
```

   Hasil `stat` harus `600`. Kata sandi yang memuat `"` atau `\` harus di-escape (`\"`, `\\`); paling mudah membuat sandi basis data tanpa kedua karakter itu.
4. **Uji `.my.cnf` MANUAL dulu, sebelum deploy.** Galat `mariadb-dump` diteruskan apa adanya ke log GitHub Actions yang PUBLIK dan dapat membuka nama pengguna basis data,
   jadi jangan mengujinya pertama kali lewat deploy. Ganti `<NAMA_DB>`:

```bash
"$(command -v mariadb-dump || command -v mysqldump)" --defaults-extra-file="$HOME/apps/aset-production/shared/.my.cnf" --no-data --no-tablespaces <NAMA_DB> | head -3
"$(command -v mariadb || command -v mysql)" --defaults-extra-file="$HOME/apps/aset-production/shared/.my.cnf" -N -e "select count(*) from information_schema.tables where table_schema='<NAMA_DB>'"
```

   Perintah pertama harus mencetak awal dump tanpa galat. Perintah kedua harus mencetak **`0`**: basis data benar-benar kosong. Angka selain 0 = basis data salah atau belum
   dikosongkan: BERHENTI dan kembali ke bagian 2.

## 5. Docroot menjadi tautan ke `current/public` (sekali, pemilik)

`prepare` (di AWAL, sebelum menyentuh apa pun) dan `activate` menolak berjalan bila `public_html` bukan tautan persis ke `<DEPLOY_PATH>/current/public`; docroot tidak pernah diubah otomatis.

1. Simpan folder asli hPanel (jangan dihapus; risiko H4):

```bash
cd ~/domains/aset.parokisaya.com
mv public_html public_html.hostinger-asli
```

2. Uji dulu bahwa LiteSpeed mau mengikuti tautan ke luar `domains/` DAN bahwa izin yang dipasang deploy dapat dilalui web server (penjelasan lengkap dua tahap uji dan
   artinya ada di runbook staging bagian 3 langkah 3; di produksi cukup tahap izin 755/644):

```bash
cd ~/domains/aset.parokisaya.com
mkdir -p ~/apps/uji-docroot
chmod 755 ~/apps/uji-docroot
printf '<!doctype html><p>uji docroot</p>\n' > ~/apps/uji-docroot/index.html
printf '<?php echo PHP_VERSION;\n' > ~/apps/uji-docroot/v.php
printf 'body{color:#000}\n' > ~/apps/uji-docroot/uji.css
chmod 644 ~/apps/uji-docroot/index.html ~/apps/uji-docroot/v.php ~/apps/uji-docroot/uji.css
ln -sfn ~/apps/uji-docroot public_html
namei -l ~/apps/uji-docroot/uji.css
```

   Buka `https://aset.parokisaya.com/` (harus "uji docroot"), `/v.php` (harus `8.4.x`, versi PHP **web**), dan `/uji.css` (isi CSS). Semuanya tampil = lanjut. 403 pada `/` atau
   `/uji.css`, atau 404 halaman statis hosting (kepala `server: hcdn`) = BERHENTI dan lapor (jangan menurunkan `umask` skrip; periksa `namei -l` dan `chmod 711 ~/apps ~/apps/aset-production`).
   Bila gagal: `cd ~/domains/aset.parokisaya.com && unlink public_html && mv public_html.hostinger-asli public_html`.
3. Pasang tautan yang sebenarnya (boleh menggantung sampai deploy pertama) dan hapus folder uji:

```bash
cd ~/domains/aset.parokisaya.com
unlink public_html
ln -sfn "$HOME/apps/aset-production/current/public" public_html
rm -r ~/apps/uji-docroot
readlink ~/domains/aset.parokisaya.com/public_html
```

   Keluaran `readlink` harus persis **isi secret `DEPLOY_PATH` (bagian 7) ditambah `/current/public`**, huruf per huruf: jalur mutlak (diawali `/home/`), tanpa garis miring di akhir,
   nama pengguna dan folder sama persis. Beda sekecil apa pun = deploy ditolak; buat ulang tautan dengan perintah `ln -sfn` di atas atau perbaiki secret.
4. **Jangan pernah** `rm -rf public_html/` (garis miring akhir mengikuti tautan dan menghapus isi tujuannya; risiko H3). Pembatalan:
   `cd ~/domains/aset.parokisaya.com && unlink public_html && mv public_html.hostinger-asli public_html`.

## 6. Kunci SSH untuk produksi (sekali, pemilik)

Di komputer Anda (bukan di server), tanpa frasa sandi. Kunci produksi BERBEDA dari kunci staging:

```bash
ssh-keygen -t ed25519 -C deploy-production -f ~/.ssh/deploy_production -N ""
```

1. Tambahkan **kunci publik** (`deploy_production.pub`) di hPanel > SSH Access. Kunci pribadi hanya akan masuk ke secret GitHub (bagian 7); hapus berkasnya dari komputer bila tidak perlu.
2. `known_hosts`: server SSH-nya sama dengan staging, jadi barisnya boleh sama, tetapi cocokkan ulang sidik jarinya dengan yang ditampilkan hPanel
   (`ssh-keygen -lf` atas berkas `known_hosts` yang Anda ambil, lihat runbook staging bagian 4). Runner tidak pernah mengambil kunci host dari jaringan.
3. R1: hosting bersama hanya punya satu akun SSH untuk staging dan produksi, jadi kunci mana pun dapat masuk ke area yang lain. Perlakukan kedua kunci sebagai rahasia produksi.

## 7. GitHub: environment `Production` (sekali, pemilik)

Settings > Environments > **New environment**, nama persis **`Production`** (P besar).

1. **Required reviewers**: pemilik. **"Prevent self-review" dibiarkan MATI**: pemilik memicu dan menyetujui sendiri; bila menyala, persetujuan mustahil.
2. **Deployment branches and tags**: hanya `main`.
   **"Allow administrators to bypass configured protection rules" DIMATIKAN**: bila menyala, administrator repo melewati persetujuan penyetuju dan persetujuan manual bukan lagi satu-satunya jalan.
3. **Secrets** di environment `Production` (semuanya tersamar `***` di log):

| Secret | Nilai |
| ------ | ----- |
| `SSH_HOST`, `SSH_PORT`, `SSH_USER` | alamat, port, dan pengguna SSH dari hPanel |
| `SSH_PRIVATE_KEY` | isi kunci pribadi dari bagian 6 (kunci PRODUKSI, bukan kunci staging) |
| `SSH_KNOWN_HOSTS` | satu baris `[<SSH_HOST>]:<SSH_PORT> ssh-ed25519 <kunci-publik-host>` |
| `DEPLOY_PATH` | `<HOME>/apps/aset-production` (mutlak; harus berakhir `aset-production`) |
| `DOCROOT_PATH` | `<HOME>/domains/aset.parokisaya.com/public_html` |

4. **Variables** di environment `Production`:

| Variable | Nilai |
| -------- | ----- |
| `APP_URL` | `https://aset.parokisaya.com` (tanpa garis miring akhir; sama persis dengan `APP_URL` di `shared/.env`) |
| `PHP_BIN` | `/opt/alt/php84/usr/bin/php` |

5. Daftar periksa sebelum bagian 8 (semuanya tercentang):
   - [ ] Tidak ada secret atau variable **tingkat repo** bernama sama dengan yang di atas (nilai tingkat repo dapat tampil di workflow lain). `DEPLOY_PATH` dan `DOCROOT_PATH` tidak boleh variable.
   - [ ] Kunci staging TIDAK ada di environment `Production` (dan sebaliknya). Langkah validasi workflow menolak jalur, `APP_URL`, atau host docroot staging yang salah pasang, tetapi kunci SSH
         tidak dapat diperiksa dari sana.
   - [ ] `readlink` bagian 5 sama huruf per huruf dengan `DEPLOY_PATH` + `/current/public`.
   - [ ] `shared/.env` izin 600 dan `shared/.my.cnf` izin 600 (diuji manual, bagian 4).

## 8. Deploy pertama (pemilik)

Prasyarat: bagian 1-7 tercentang, dan run `deploy-staging` untuk HEAD `main` hijau (keputusan P12: gerbang produksi memeriksa `tests`; cek staging dilakukan manual oleh pemilik
sebelum menyetujui).

1. Actions > **deploy-production** > **Run workflow**, cabang `main`, isi `sha` dengan SHA LENGKAP (40 karakter) HEAD `main`. Jalankan.
2. Job `gate` selesai: baca ringkasan (SHA dan tautan run `tests`). Bila gerbang menolak ("sha bukan HEAD main", "workflow tests ... berstatus ..."), perbaiki penyebabnya lalu jalankan ulang.
3. Job `deploy` menunggu persetujuan: **setujui dalam 3 hari** (artefak kedaluwarsa dan job merah bila lebih; dispatch ulang). Bila `main` bergerak selagi menunggu, job merah dengan sengaja:
   dispatch ulang dengan SHA terbaru.
4. Log `deploy` harus memuat, berurutan: semua butir preflight `OK` termasuk **butir 15** (butir 10-14 tanpa PERINGATAN), baris cadangan basis data `backups/<id>.sql.gz`,
   migrasi, "penanda rilis cocok (3 dari 3 ...)" untuk `/up/release`, lalu baris "sehat:" untuk `/up`, `/login`, `/build/manifest.json`, dan `/portal/masuk`.
5. **Bila gagal:** deploy pertama BELUM punya rilis sebelumnya, jadi rollback otomatis gagal dan domain dapat menampilkan 500 sampai diperbaiki. Pemulihannya ada di bagian 11
   (baca log dan `shared/storage/logs`, perbaiki lewat repo, dispatch ulang; atau kembalikan halaman bawaan hosting).

## 9. Sesudah deploy pertama (pemilik)

1. Seed data dasar (tenant, role, matriks kewenangan, master) **sekali**; TANPA `DevUserSeeder`. Lalu buktikan angkanya dan buktikan produksi bersih dari data contoh:

```bash
export PHP_BIN=/opt/alt/php84/usr/bin/php
cd ~/apps/aset-production/current
"$PHP_BIN" artisan db:seed --force
"$PHP_BIN" artisan tinker --execute 'echo App\Models\Tenant::count(), " tenant / ", App\Models\Role::count(), " role / ", App\Models\Permission::count(), " permission / ", DB::table("role_permissions")->count(), " role_permissions", PHP_EOL, "Mitra=", App\Models\Partner::withTrashed()->count(), " Donatur=", App\Models\Donor::withTrashed()->count(), PHP_EOL;'
```

   Harus `3 tenant / 7 role / 58 permission / 183 role_permissions` DAN `Mitra=0 Donatur=0` (Mitra dan Donatur contoh hanya dibuat seeder di staging; `PartnerSeeder` dan `DonorSeeder` menolak di produksi, P2).
2. Daftar periksa:
   - [ ] Header `X-Robots-Tag: noindex, nofollow` ada: `curl -sI https://aset.parokisaya.com/login | grep -i x-robots-tag`; dan `https://aset.parokisaya.com/robots.txt` memuat `Disallow: /`.
   - [ ] `https://aset.parokisaya.com/up/release` menjawab 200 berisi satu baris heksadesimal (penanda rilis).
   - [ ] Izin rilis sesuai G-359: `namei -l ~/apps/aset-production/current/public/build/manifest.json` menunjukkan "other" boleh menelusuri setiap folder; `app/`, `config/`, `vendor/`,
         `shared/.env`, `shared/.my.cnf`, dan `backups/` tetap tertutup bagi "other".
   - [ ] `https://aset.parokisaya.com/storage/` BUKAN daftar isi folder (404 atau 403 sama baiknya).
   - [ ] `https://aset.parokisaya.com/portal/masuk` menjawab 200 (membuktikan HTTPS terdeteksi di produksi, bukan hanya di probe bagian 3).
   - [ ] Tidak ada akun pengguna sama sekali sampai bagian 10.

## 10. Admin pertama (D.4d, pemilik)

Hanya Admin sungguhan, dengan sandi kuat; akun latihan TIDAK PERNAH dibuat di produksi. Sandi selalu lewat pipa dan `--password-stdin`, tidak pernah argumen:

```bash
read -r -s -p 'Sandi Admin: ' PW; echo
printf '%s\n' "$PW" | "$PHP_BIN" artisan users:bootstrap-admin --email=<email> --name='<Nama>' --password-stdin
unset PW
```

Masuk sekali di `https://aset.parokisaya.com/login`; sistem memaksa ganti sandi. Uji penolakan tanpa `--password-stdin` tidak diulang di produksi (sudah terbukti di staging, runbook staging bagian 6).

## 11. Gagal dan rollback

- **Deploy pertama gagal** (belum ada rilis sebelumnya, jadi rollback otomatis tidak mungkin): baca log run dan `~/apps/aset-production/shared/storage/logs`, perbaiki lewat repo,
  dispatch ulang (bagian 8). ATAU kembalikan halaman bawaan hosting agar domain tidak menampilkan galat:
  `cd ~/domains/aset.parokisaya.com && unlink public_html && mv public_html.hostinger-asli public_html`; sebelum dispatch berikutnya ulangi bagian 5 langkah 3.
- **Deploy berikutnya gagal pemeriksaan kesehatan**: runner me-rollback KODE otomatis (satu kali) dan job merah. Skema basis data tidak mundur: rancang migrasi "tambah dulu, hapus belakangan".
  Migrasi yang gagal di tengah dapat meninggalkan skema separuh jadi (DDL MariaDB tidak transaksional, R4): pulihkan dari cadangan terbaru di `~/apps/aset-production/backups/`.
- **Rollback manual** (kode saja), atomik, bila otomatis tidak cukup:

```bash
cd ~/apps/aset-production
cat shared/previous_release
ls -1 releases
ln -sfn "releases/<ID-RILIS-TUJUAN>" current.next
mv -Tf current.next current
```

  Jangan `rm` lalu `ln` (ada jeda tanpa `current`). Sesudahnya periksa `/up` dan `/up/release`. Konfigurasi di-cache pada setiap rilis; rilis lama membawa cache lamanya sendiri.
- **Pemulihan basis data dari `backups/`** memakai klien MariaDB (`<id>.sql.gz` di-`gunzip` lalu diumpankan ke `mariadb`); langkah ini BELUM pernah diuji (ROADMAP butir 12.5). Jangan
  mencobanya pertama kali di tengah insiden: uji di basis data lain lebih dulu.

## 12. Larangan

- `migrate:fresh`, `db:wipe`, dan perintah apa pun yang menghapus basis data produksi.
- `demo:seed` dan `users:staging-accounts` (data dan akun contoh hanya staging), dan `DevUserSeeder`.
- `INVENTORY_DEMO_ACCOUNTS=true` di `shared/.env` produksi (`deploy:preflight` butir 7 menolaknya).
- Menyalin `shared/.env` atau `APP_KEY` dari staging atau mesin lain; memakai pengguna atau kredensial basis data staging.
- `php` polos untuk perintah artisan (CLI bawaan SSH adalah 8.2): selalu `"$PHP_BIN"`.
- `.user.ini`, `.htaccess`, atau `php.ini` di docroot sebagai cara memenuhi syarat PHP: docroot adalah TAUTAN ke folder rilis, berkasnya hilang pada rilis berikutnya dan menimbulkan
  lingkaran deploy-rollback. Setelan PHP hanya lewat hPanel (bagian 1).
- Kunci atau secret staging di environment `Production`, dan `rm -rf public_html/`.
- Mencetak jalur server, kata sandi, atau `APP_KEY` ke log; pelacak xtrace di skrip mana pun; menaruh nilai rahasia di variable GitHub.
- Memasukkan data nyata sebelum Gate Fase 6 ditandatangani dan R1 diputuskan.

## 13. Risiko yang diketahui

1. **HTTPS di belakang CDN.** Bila PHP tidak melihat `HTTPS`, `/portal/masuk` menjawab 403 di produksi, pemeriksaan kesehatan gagal, dan deploy pertama berakhir merah tanpa rollback.
   Probe bagian 3 wajib lebih dulu; bila negatif, butuh keputusan G-317. Uji probe pada 12 Desember 2026 menunjukkan `HTTPS` terisi (risiko tidak terbukti), tetapi tetap periksa `/portal/masuk` pada deploy pertama.
2. **Deploy pertama tanpa rollback**: domain dapat menampilkan 500 sampai diperbaiki; tidak ada pengguna dan `noindex` berlaku. Pemulihan: bagian 11.
3. **Artefak dibangun dua kali** (staging dan produksi dari SHA sama): paket yang diuji di staging tidak byte-identik dengan yang dideploy. Diterima; berkas lock sama.
4. **Persetujuan lewat 3 hari** membuat artefak kedaluwarsa dan job merah; **`main` bergerak** selagi menunggu juga membuat job merah (sengaja). Dispatch ulang.
5. **R1 (P7): satu pengguna Unix untuk staging dan produksi.** Kunci staging dapat membaca `.env`, `.my.cnf`, dan `backups/` produksi. Begitu ada data nyata (P3) ini menjadi risiko data
   pribadi. WAJIB diputuskan sebelum Gate Fase 12.
6. **Perpanjangan SSL lewat docroot bertautan belum terbukti (H2).** Sertifikat berlaku sampai 1 Maret 2027; periksa Februari 2027.
7. **Log Actions publik** memuat keluaran preflight (versi PHP dan MariaDB, sumber data) dan nama migrasi: pengungkapan informasi kecil, setara staging. Galat `mariadb-dump` dapat membuka
   nama pengguna basis data, karena itu `.my.cnf` diuji manual lebih dulu (bagian 4).
8. **`.env` produksi yang salah menunjuk basis data staging** membuat produksi berjalan di atas data dan akun latihan staging. Bagian 2 menangkapnya manual; `deploy:preflight` butir 15
   menangkapnya otomatis (menolak akun latihan, aset `[CONTOH]`, atau Mitra dan Donatur contoh).
9. **Mitra atau Donatur sungguhan yang namanya persis sama dengan contoh seeder** (daftar `PartnerSeeder::samples()` dan `DonorSeeder::samples()`) membuat butir 15 `deploy:preflight` menolak deploy: ganti nama catatan itu sebelum deploy.
10. **Server MariaDB bersama staging dan produksi:** kenaikan versi oleh hosting (G-364) mengenai keduanya; staging biasanya merah lebih dulu sehingga menjadi peringatan dini.
11. **Kuota disk dan inode** (R10) menjadi dua kali lipat: 5 rilis staging, 5 rilis produksi, dan cadangan keduanya.
12. **Cache jalur PHP (R2)** di domain produksi belum pernah diamati; ambang 30 percobaan sama dengan staging. Catat berapa percobaan sampai penanda cocok pada deploy pertama.
