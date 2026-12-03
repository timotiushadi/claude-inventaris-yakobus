# Runbook staging: deploy otomatis ke `staging-aset.parokisaya.com`

Jalur D, checkpoint D.3 (issue #326, ROADMAP G-357), [ADR-0015](../adr/0015-mariadb-produksi-hostinger.md). Berlaku HANYA untuk staging;
produksi (D.4) punya runbook sendiri dan persetujuan manual.

**Repo ini PUBLIK.** Jangan menulis kunci, kata sandi, alamat IP, atau nama pengguna hosting di berkas mana pun di repo, di issue, atau di komentar
PR. Jalur server (`<HOME>`, `<DEPLOY_PATH>`) di bawah ditulis sebagai placeholder; nilai sebenarnya hanya ada di environment GitHub `Staging` (sebagai
**secret**) dan di server. Log GitHub Actions dapat dibaca siapa saja dan GitHub mencetak nilai `env:` yang bukan rahasia di kepala setiap langkah, jadi
jalur server WAJIB secret (bukan variable); workflow juga menyamarkannya (`::add-mask::`), tetapi jangan pernah menambah perintah yang mencetaknya.

## Cara kerjanya

1. Setiap push ke `main` menjalankan workflow `tests`. Bila hijau, workflow `deploy-staging` (`.github/workflows/deploy.yml`) jalan **hanya bila**
   variable repo `STAGING_DEPLOY_ENABLED` bernilai `true`.
2. Job `build` (tanpa rahasia) membuat paket rilis dari commit yang sama persis: `composer install --no-dev`, `npm run build`, lalu
   `scripts/deploy/build-package.sh` (daftar izin; `.env`, `tests/`, `node_modules/`, `storage/` tidak pernah ikut) dan memverifikasi isinya
   (termasuk `public/build/manifest.json`).
3. Job `deploy` (environment `Staging`, satu per satu, tidak pernah dibatalkan di tengah jalan) pertama-tama memeriksa bahwa commit-nya MASIH HEAD `main`
   (`git ls-remote`, tanpa token): bila sudah ada commit yang lebih baru, job berakhir hijau dengan catatan "Deploy dilewati" dan tidak menyentuh server
   (run lama yang dijalankan ulang tidak menimpa rilis baru); gagal membaca = job merah. Sesudahnya ia mengunggah paket lewat SSH, lalu menjalankan di
   server `scripts/deploy/remote.sh`: `prepare` (periksa tautan docroot LEBIH DULU, ekstrak, tautkan `.env` dan `storage`, `deploy:preflight`,
   `optimize`, cadangan basis data bila ada `shared/.my.cnf`, `migrate --force`, `storage:link`) lalu `activate` (periksa docroot lagi, tukar tautan
   `current` secara atomik). Runner memeriksa `/up`, `/login`, dan `/build/manifest.json` (masing-masing 200; yang terakhir membuktikan berkas statis hasil
   build ikut paket dan dapat dibaca web server); gagal = `rollback` kode ke rilis sebelumnya dan job merah.
4. Tata letak di server (`<DEPLOY_PATH>` = `<HOME>/apps/aset-staging`):

```text
<DEPLOY_PATH>/
  current -> releases/<id>          (tautan; diganti atomik)
  releases/<YYYYmmddHHMMSS>-<sha12>/ (5 terakhir disimpan; .env dan storage berupa tautan ke shared/)
  shared/.env  shared/.my.cnf  shared/storage/  shared/previous_release
  incoming/  backups/  (7 cadangan terakhir)
```

Staging atomik tanpa mode pemeliharaan. Rollback hanya mengembalikan KODE; skema basis data tidak mundur (rancang migrasi "tambah dulu, hapus belakangan").
Konfigurasi di-cache oleh `optimize` pada setiap rilis: perubahan di `shared/.env` baru berlaku pada deploy berikutnya (atau jalankan
`"$PHP_BIN" artisan optimize:clear` lalu `"$PHP_BIN" artisan optimize` di folder `current`; hanya berkas cache yang berubah, bukan kode).

## 1. Persiapan di hPanel (sekali)

1. Buat subdomain `staging-aset.parokisaya.com`, aktifkan SSL, dan **catat tanggal kedaluwarsa SSL** (lihat risiko H2).
2. Buat database dan pengguna basis data **khusus staging** (jangan dipakai ulang oleh produksi). Catat nama, pengguna, dan kata sandinya di pengelola
   kata sandi pribadi, bukan di repo.
3. Versi PHP **web** untuk domain ini = 8.4 (PHP Configuration). Catatan penting: PHP **CLI** bawaan SSH di server ini 8.2. Semua perintah artisan
   WAJIB memakai biner 8.4 eksplisit (`PHP_BIN=/opt/alt/php84/usr/bin/php`), bukan `php`. Di PHP Configuration (web) setel juga
   `zend.exception_ignore_args = On` (jejak galat tidak memuat argumen seperti kata sandi; utang D.2).
4. Buat kunci SSH khusus deploy **di komputer Anda** (bukan di server), tanpa frasa sandi:

```bash
ssh-keygen -t ed25519 -C "deploy-staging" -f ~/.ssh/deploy_staging -N ""
```

   Tambahkan **kunci publik** (`deploy_staging.pub`) di hPanel > SSH Access. Kunci pribadi hanya akan masuk ke secret GitHub (langkah 5).
   Catatan R1: hosting bersama hanya punya satu akun SSH untuk staging dan produksi, jadi kunci ini juga dapat masuk ke area produksi. Perlakukan
   sebagai rahasia produksi.

## 2. Server: folder, `.env`, `.my.cnf` (sekali)

Masuk lewat SSH, lalu:

```bash
export PHP_BIN=/opt/alt/php84/usr/bin/php
"$PHP_BIN" -v | head -1                       # harus PHP 8.4.x
mkdir -p ~/apps/aset-staging/{shared,incoming,releases,backups}
touch ~/apps/aset-staging/shared/.env
chmod 600 ~/apps/aset-staging/shared/.env
```

1. Buka `~/apps/aset-staging/shared/.env` di editor server (mis. `nano`), tempel isi templat `docs/deploy/env.staging.example`, lalu isi `DB_DATABASE`,
   `DB_USERNAME`, `DB_PASSWORD` dari langkah 1.2. **`DB_CONNECTION` tetap `mysql`, jangan `mariadb`** (ADR-0015 butir 3). `APP_URL` harus sama persis
   dengan variable `APP_URL` di GitHub (langkah 5). Izin berkas harus tetap 600 (`remote.sh` menolak izin lebih longgar dari 640).
2. Bangkitkan `APP_KEY` dengan biner 8.4 dan tempel ke baris `APP_KEY=` (satu cara ini saja, juga yang dirujuk `env.staging.example`; `artisan key:generate`
   tidak dapat dipakai sebelum deploy pertama karena aplikasinya belum ada di server):

```bash
"$PHP_BIN" -r 'echo "base64:".base64_encode(random_bytes(32)), PHP_EOL;'
```

3. (Disarankan) cadangan basis data otomatis sebelum migrasi. Buat `shared/.my.cnf` (izin 600) berisi kredensial basis data yang sama. Sandi dibaca dengan
   `read -r -s` (tidak tampil, tidak masuk riwayat perintah, tidak muncul di daftar proses), nilai diberi tanda kutip, dan variabel dibuang sesudahnya:

```bash
umask 077
read -r -p 'Pengguna basis data: ' DB_USER_INPUT
read -r -s -p 'Kata sandi basis data: ' DB_PASS_INPUT; echo
printf '[client]\nuser="%s"\npassword="%s"\nhost=localhost\n' "$DB_USER_INPUT" "$DB_PASS_INPUT" > ~/apps/aset-staging/shared/.my.cnf
unset DB_USER_INPUT DB_PASS_INPUT
stat -c %a ~/apps/aset-staging/shared/.my.cnf   # harus 600
```

   Kata sandi yang memuat `"` atau `\` harus di-escape di berkas ini (`\"`, `\\`); paling mudah membuat kata sandi basis data tanpa kedua karakter itu.
   Tanpa berkas ini staging tetap jalan tetapi `prepare` mencetak PERINGATAN "TANPA cadangan basis data" (di produksi berkas ini wajib).

## 3. Docroot menjadi tautan ke `current/public` (sekali)

`prepare` (di AWAL, sebelum menyentuh apa pun) dan `activate` menolak berjalan bila `public_html` bukan tautan ke `<DEPLOY_PATH>/current/public`; docroot
tidak pernah diubah otomatis. Karena `prepare` ikut memeriksanya, tautan WAJIB sudah ada sebelum deploy pertama.

1. Pastikan SSL aktif (langkah 1.1).
2. Simpan folder asli hPanel (jangan dihapus; risiko H4):

```bash
cd ~/domains/staging-aset.parokisaya.com
mv public_html public_html.hostinger-asli
```

3. Uji dulu bahwa LiteSpeed mau mengikuti tautan ke luar `domains/` DAN dapat membaca berkas dengan izin yang akan dipakai deploy. Skrip deploy berjalan
   dengan `umask 027`, jadi berkas hasil ekstrak berizin **640** dan folder **750**; bila web server membaca berkas statis sebagai pengguna/grup lain,
   halaman PHP tetap tampil tetapi CSS/JS/gambar `403` dan pemeriksaan `/up` dan `/login` tidak menangkapnya. Karena itu folder dan berkas uji dibuat
   dengan izin yang sama persis:

```bash
mkdir -p ~/apps/uji-docroot
chmod 750 ~/apps/uji-docroot
printf '<!doctype html><p>uji docroot</p>\n' > ~/apps/uji-docroot/index.html
printf '<?php echo PHP_VERSION;\n' > ~/apps/uji-docroot/v.php
printf 'body{color:#000}\n' > ~/apps/uji-docroot/uji.css
chmod 640 ~/apps/uji-docroot/index.html ~/apps/uji-docroot/v.php ~/apps/uji-docroot/uji.css
ln -sfn ~/apps/uji-docroot public_html
```

   Buka tiga alamat di peramban: `https://staging-aset.parokisaya.com/` (harus menampilkan "uji docroot"), `/v.php` (harus `8.4.x`: ini versi PHP **web**,
   bukan CLI), dan `/uji.css` (harus menampilkan isi CSS; ini berkas **statis**).
   Arti hasilnya:
   - semuanya tampil = lanjut;
   - `/v.php` tampil tetapi `/` atau `/uji.css` **403** = web server tidak dapat membaca berkas statis berizin 640/750. Deploy akan tampak sehat (PHP jalan) tetapi
     tampilan rusak. Jangan lanjut. Jangan menurunkan `umask` skrip menjadi `022` (itu melonggarkan semua berkas, termasuk cadangan). Berhenti dan lapor:
     perbaikannya adalah keputusan pemilik (mis. `chmod` 755/644 hanya pada `public/` sesudah ekstrak);
   - 403, 404, 500, atau versi bukan 8.4 pada `/v.php`: tautan ke luar `domains/` tidak diikuti atau PHP web salah versi.

   Bila gagal: `unlink public_html && mv public_html.hostinger-asli public_html`, lalu berhenti dan lapor (opsi B, `index.php` penyambung, belum didukung
   `remote.sh activate`; perlu keputusan dan perubahan skrip).
4. Pasang tautan yang sebenarnya (boleh menggantung sampai deploy pertama) dan hapus folder uji:

```bash
unlink public_html
ln -sfn "$HOME/apps/aset-staging/current/public" public_html
rm -r ~/apps/uji-docroot
```

   Lalu periksa tautannya. `prepare` dan `activate` membandingkan isinya HURUF PER HURUF dengan `<DEPLOY_PATH>/current/public`; salah satu karakter saja = deploy ditolak:

```bash
readlink ~/domains/staging-aset.parokisaya.com/public_html
```

   Keluarannya harus persis **isi secret `DEPLOY_PATH` (bagian 5) ditambah `/current/public`**, mis. bentuk `/home/<PENGGUNA>/apps/aset-staging/current/public`. Cocokkan dengan mata
   atau tempel keduanya berdampingan di editor:
   - jalur mutlak (diawali `/home/`), bukan relatif seperti `../../apps/aset-staging/current/public`;
   - tanpa garis miring di akhir;
   - nama folder dan pengguna sama persis dengan yang Anda isikan di secret `DEPLOY_PATH`.

   Tautan yang MENGGANTUNG (folder `current` belum ada karena belum pernah deploy) tidak masalah: `readlink` tetap mencetak isinya dan `prepare` tidak memerlukan targetnya. Bila ada beda sekecil apa pun,
   buat ulang tautannya dengan `ln -sfn "$HOME/apps/aset-staging/current/public" public_html` (jalur mutlak persis seperti di atas), jalankan `readlink` lagi sampai cocok, dan perbaiki
   secret `DEPLOY_PATH` bila justru secret yang salah. Selesaikan ini SEBELUM saklar di bagian 5 langkah 4.

   **Jangan pernah** `rm -rf public_html/` (garis miring akhir mengikuti tautan dan menghapus isi tujuannya; risiko H3). Pembatalan:
   `unlink public_html && mv public_html.hostinger-asli public_html`.

## 4. `known_hosts` untuk runner

Ambil kunci host server **dari komputer Anda**, bandingkan sidik jarinya dengan yang ditampilkan hPanel, baru jadikan secret:

```bash
ssh-keyscan -p <SSH_PORT> -t ed25519 <SSH_HOST> > known_hosts_staging
ssh-keygen -lf known_hosts_staging
```

Isi secret `SSH_KNOWN_HOSTS` berbentuk satu baris `[<SSH_HOST>]:<SSH_PORT> ssh-ed25519 <kunci-publik-host>` (untuk port selain 22 kurung siku wajib).
Runner tidak pernah mengambil kunci host dari jaringan; kunci host berubah = deploy gagal sampai secret diperbarui secara sadar.

## 5. GitHub: environment, secrets, variables (sekali)

1. Settings > Environments > **New environment**, nama persis **`Staging`** (S besar). Deployment branches: hanya `main`.
2. **Secrets** di environment `Staging` (semuanya tersamar `***` di log):

| Secret | Nilai |
| ------ | ----- |
| `SSH_HOST`, `SSH_PORT`, `SSH_USER` | alamat, port, dan pengguna SSH dari hPanel |
| `SSH_PRIVATE_KEY` | isi kunci pribadi dari langkah 1.4 (lalu **hapus berkasnya** dari komputer bila tidak perlu) |
| `SSH_KNOWN_HOSTS` | satu baris dari langkah 4 |
| `DEPLOY_PATH` | `<HOME>/apps/aset-staging` (mutlak, bentuk `/home/<pengguna>/apps/aset-staging`) |
| `DOCROOT_PATH` | `<HOME>/domains/staging-aset.parokisaya.com/public_html` |

   `DEPLOY_PATH` dan `DOCROOT_PATH` memuat nama pengguna hosting, jadi WAJIB secret, **bukan variable**: GitHub mencetak nilai variable di kepala log setiap
   langkah dan log repo publik terbuka bagi siapa saja. Dijaga `DeployWorkflowGuardTest` (W16: jalur server tidak boleh dibaca dari `vars.*`).
3. **Variables** di environment `Staging` (nilainya memang boleh terbaca publik):

| Variable | Nilai |
| -------- | ----- |
| `APP_URL` | `https://staging-aset.parokisaya.com` (tanpa garis miring akhir; sama persis dengan `APP_URL` di `shared/.env`) |
| `PHP_BIN` | `/opt/alt/php84/usr/bin/php` (jalur biner PHP 8.4 bersama; tanpa nama pengguna) |

   **Bila `DEPLOY_PATH` dan/atau `DOCROOT_PATH` sudah telanjur dibuat sebagai variable** (sesuai versi awal dokumen ini), pindahkan:
   1. Settings > Environments > `Staging` > Secrets > **Add environment secret**: nama persis `DEPLOY_PATH` lalu `DOCROOT_PATH`, isi dengan nilai yang sama.
   2. Pada daftar **Environment variables** di halaman yang sama, **hapus** variable `DEPLOY_PATH` dan `DOCROOT_PATH` (jangan dibiarkan berdampingan:
      workflow hanya membaca `secrets.*`, tetapi nilai lama tetap terbaca oleh siapa pun yang punya akses baca ke setelan).
   3. Workflow `deploy-staging` belum pernah berjalan sebelum saklar (langkah 4) menyala, jadi tidak ada log lama yang mencetak nilainya; bila ternyata
      pernah berjalan, buka log run itu dan periksa kepala langkah "Validate and mask the deployment settings" (nilai tidak boleh tampak di sana).
4. **PALING AKHIR**: variable **repo** (bukan environment) `STAGING_DEPLOY_ENABLED` = `true`. Selama belum `true`, workflow `deploy-staging`
   dilewati seluruhnya. Mematikan deploy darurat = ubah nilainya selain `true`. Daftar periksa sebelum menyalakan (semuanya harus tercentang):
   - [ ] Secret `DEPLOY_PATH` dan `DOCROOT_PATH` ada di environment `Staging` dan tidak ada variable bernama sama (langkah 3).
   - [ ] `readlink ~/domains/staging-aset.parokisaya.com/public_html` mencetak persis `<isi secret DEPLOY_PATH>/current/public`: mutlak, tanpa garis
         miring akhir, sama huruf per huruf (bagian 3 langkah 4; tautan menggantung boleh). Bila beda: `ln -sfn` ulang sebelum menyalakan saklar.
   - [ ] Uji docroot bagian 3 langkah 3 lulus untuk `/`, `/v.php` (8.4.x), dan `/uji.css`.

## 6. Deploy pertama, seed, akun latihan

1. Push ke `main` (atau jalankan ulang workflow `tests` pada commit terbaru di `main`) dan tunggu `deploy-staging` hijau.
2. Seed data dasar (tenant, role, matriks kewenangan, master) **sekali**. Jangan memakai `DevUserSeeder`:

```bash
export PHP_BIN=/opt/alt/php84/usr/bin/php
cd ~/apps/aset-staging/current
"$PHP_BIN" artisan db:seed --force
"$PHP_BIN" artisan tinker --execute 'echo App\Models\Tenant::count(), " tenant / ", App\Models\Role::count(), " role / ", App\Models\Permission::count(), " permission / ", DB::table("role_permissions")->count(), " role_permissions";'
```

   Harus `3 tenant / 7 role / 58 permission / 183 role_permissions`.
3. Akun latihan staging (7 akun, satu per role; sandi cukup 8 karakter, tidak wajib diganti; data staging WAJIB data contoh). Sandi **selalu lewat
   pipa dan `--password-stdin`**, tidak pernah argumen:

```bash
read -r -s -p 'Sandi akun latihan: ' PW; echo
printf '%s\n' "$PW" | "$PHP_BIN" artisan users:staging-accounts --password-stdin
unset PW
```

   Perintah ini hanya jalan bila `APP_ENV=staging` DAN `INVENTORY_DEMO_ACCOUNTS=true`. Menjalankan ulang aman (idempoten); `--reset-passwords`
   mengganti sandi ketujuh akun. Sandi latihan yang lemah dianggap sudah dipublikasikan (R8): jangan pernah mengisi data nyata.
4. (Hanya bila perlu Admin sungguhan, mis. gladi produksi) Admin pertama, kuat, wajib ganti sandi saat masuk pertama:

```bash
read -r -s -p 'Sandi Admin: ' PW; echo
printf '%s\n' "$PW" | "$PHP_BIN" artisan users:bootstrap-admin --email=<email> --name='<Nama>' --password-stdin
unset PW
```

   Uji manual satu kali bahwa jalur tanpa `--password-stdin` DITOLAK (di SSH tanpa terminal, tanpa `-n`): perintah berikut harus berakhir dengan pesan
   "STDIN bukan terminal ... Pakai --password-stdin" dan **tidak membuat akun**:

```bash
echo x | "$PHP_BIN" artisan users:bootstrap-admin --email=uji@parokisaya.com --name='Uji'
```

## 7. Daftar periksa verifikasi (setelah deploy pertama dan setelah perubahan besar)

- [ ] Log `deploy-staging` hijau; `deploy:preflight` mencetak semua butir `OK` (butir 3 `OK` dengan `sesi=0`; butir 5 `OK` = sesi aplikasi REPEATABLE-READ walau bawaan server READ-COMMITTED; butir 10 tanpa `PERINGATAN`).
- [ ] Kepala setiap langkah di log `deploy-staging` TIDAK menampilkan jalur server (`DEPLOY_PATH` dan `DOCROOT_PATH` tampil `***`); bila tampak, hentikan
      penggunaan, pindahkan ke secret (bagian 5), dan laporkan.
- [ ] Berkas statis dilayani publik: `/build/manifest.json` dan satu berkas di `/build/assets/` menjawab 200 di peramban (umask 027 membuat berkas 640/750;
      pemeriksaan otomatis hanya mencakup `manifest.json`, jadi lihat juga tampilan halaman: gaya dan gambar harus termuat).
- [ ] `https://staging-aset.parokisaya.com/robots.txt` berisi `Disallow: /`; respons halaman memuat header `X-Robots-Tag: noindex, nofollow`.
- [ ] Masuk sebagai tiap role (admin, inventaris, sarpras, bendahara, sekretariat, romo, auditor) dan menu sesuai kewenangan.
- [ ] Unggah foto aset dan lihat kembali (disk privat; `public/storage` tertaut).
- [ ] Portal Vendor di ponsel: buat PO, terbitkan, buka tautan sesi kerja di ponsel (HTTPS, kamera, unggah foto).
- [ ] Versi PHP web 8.4.x (bukan CLI) dan `zend.exception_ignore_args` aktif di php.ini web (R7: CLI dan web dapat berbeda).
- [ ] Tanggal kedaluwarsa SSL tercatat (H2).

## 8. Rollback manual (kode saja)

`deploy-staging` sudah melakukan rollback otomatis bila pemeriksaan kesehatan (`/up`, `/login`, `/build/manifest.json`) gagal; sesudah rollback berhasil
runner memeriksa `/up` satu kali lagi, hanya sebagai informasi (hasilnya tidak mengubah status job yang sudah merah). Manual (skema basis data tidak mundur):

```bash
cd ~/apps/aset-staging
cat shared/previous_release                         # id rilis sebelumnya
ln -sfn "releases/<id-sebelumnya>" current.next && mv -Tf current.next current
```

Dua perintah itu atomik (tautan sementara lalu rename); jangan `rm current` lebih dulu. Cadangan basis data terakhir ada di `backups/` bila `shared/.my.cnf`
ada (dipulihkan ke MariaDB, bukan ke MySQL lokal).

**Rollback otomatis GAGAL pada deploy pertama** (dan setiap kali `shared/previous_release` tidak ada atau menunjuk rilis yang sudah dibuang): `remote.sh
rollback` berhenti dengan "tidak ada rilis sebelumnya untuk rollback", job merah dengan pesan "rollback gagal", dan `current` tetap menunjuk rilis yang
baru diaktifkan. Yang dilakukan manual:

1. Baca log: penyebab gagal sehat (halaman galat, `storage/logs/` di `shared/`, `deploy:preflight`). Perbaiki di repo dan deploy lagi (rilis baru menimpa `current`).
2. Bila situs harus segera kembali ke halaman bawaan hPanel selama menunggu: `cd ~/domains/staging-aset.parokisaya.com && unlink public_html && mv
   public_html.hostinger-asli public_html`. Sesudah perbaikan, ulangi bagian 3 langkah 2 dan 4 sebelum deploy berikutnya (`prepare` menolak docroot yang bukan
   tautan).
3. Migrasi yang sudah berjalan TIDAK mundur; bila perlu, pulihkan dari `backups/` (uji pemulihan sungguhan masih utang: ROADMAP §17 butir 12.5).

**`deploy:preflight` menolak butir 5** (`transaction_isolation = REPEATABLE-READ (READ-COMMITTED)`; ditemukan pada deploy staging pertama, 3 Desember 2026):
bawaan global server Hostinger memang READ-COMMITTED dan itu normal; aplikasi memaku isolasi SESI-nya lewat `'isolation_level' => 'REPEATABLE READ'` di
`config/database.php` (ADR-0015 butir 9) dan preflight membaca nilai sesi itu lewat koneksi aplikasi. Bila butir 5 masih gagal pada rilis yang memuat kunci
tersebut (`grep isolation_level ~/apps/aset-staging/releases/<id>/config/database.php`), hentikan dan laporkan; jangan melonggarkan preflight atau mengubah setelan server.

**Berkas statis 403 sesudah deploy** (halaman PHP tampil, CSS/JS/gambar tidak; pemeriksaan `/build/manifest.json` otomatis gagal dan memicu rollback):
penyebabnya izin 640/750 hasil `umask 027` skrip. Perbaikan sementara untuk rilis aktif: `find ~/apps/aset-staging/current/public -type d -exec chmod 755 {} +` dan
`find ~/apps/aset-staging/current/public -type f -exec chmod 644 {} +` (rilis berikutnya kembali 640/750). Perbaikan tetap adalah keputusan pemilik (mis. skrip
mengatur izin hanya untuk `public/` sesudah ekstrak); JANGAN menurunkan `umask` skrip menjadi `022`.

## 9. Larangan

- `php artisan migrate:fresh` / `db:wipe` di server (menghapus semua data).
- Mengedit berkas di `releases/*` atau `current` langsung (rilis baru menimpanya; ubah lewat repo).
- `DevUserSeeder` (hanya `local`/`testing`), dan kata sandi di `.env` atau di argumen perintah.
- Menyalakan `INVENTORY_DEMO_ACCOUNTS` di produksi (`deploy:preflight` menolaknya).
- `rm -rf` pada `public_html` atau `current` dengan garis miring akhir; mengisi `STAGING_DEPLOY_ENABLED` sebelum langkah 1 sampai 5 selesai.
- Menjalankan `php` polos (CLI 8.2): selalu `"$PHP_BIN"`.

## Risiko yang diketahui

R1 satu akun SSH untuk staging dan produksi; R2 cache jalur PHP sekitar 2 menit sesudah `current` berganti (pemeriksaan kesehatan dapat lolos oleh rilis
lama; penanda rilis di respons adalah syarat SEBELUM D.4, belum dikerjakan); R3 rollback hanya kode; R4 DDL MariaDB tidak transaksional (migrasi gagal di
tengah dapat meninggalkan skema separuh: pulihkan dari cadangan); R7 PHP web dapat berbeda dari CLI; R8 sandi akun latihan lemah dan sudah dipublikasikan;
R9 `APP_ENV=staging` tidak menjalankan cabang khusus production; R10 kuota disk dan inode (5 rilis berisi `vendor/`); R11 menjalankan ulang run lama:
DIMITIGASI (job deploy hanya jalan bila commit-nya masih HEAD `main`; menjalankan ulang run commit yang masih HEAD tetap aman); R12 `umask 027` membuat
berkas statis 640/750 yang mungkin tidak terbaca web server (diuji di bagian 3 langkah 3, dipantau pemeriksaan `/build/manifest.json`); H1 hPanel dapat
membuat ulang `public_html`; H2 perpanjangan SSL lewat tautan belum terbukti; H3 `rm -rf` pada tautan; H4 folder `public_html.hostinger-asli` dibiarkan;
H5 LiteSpeed menolak tautan (opsi B belum didukung). Catatan: riwayat git repo publik lama memuat nama pengguna hosting dari dokumen rencana awal; itu
bukan kredensial (akses SSH hanya dengan kunci, tanpa sandi) dan diterima sebagai risiko (ROADMAP G-357).
