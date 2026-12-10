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
   `optimize`, cadangan basis data bila ada `shared/.my.cnf`, `migrate --force`, `storage:link`, lalu izin yang dibaca web server: 711 pada rantai
   `releases`/rilis/`shared`, 755/644 pada `public/`, sisanya tetap tertutup; ROADMAP G-359) lalu `activate` (periksa docroot lagi, pasang izin yang sama
   sekali lagi, tukar tautan `current` secara atomik; `rollback` juga memasangnya pada rilis tujuan). Runner membangkitkan **penanda rilis** (nonce
   acak 32 heksadesimal per deploy, `openssl rand -hex 16`, bukan id rilis) dan meneruskannya ke `prepare`, yang menulisnya ke `releases/<id>/RELEASE_MARKER`
   (izin 640, di akar rilis, di luar `public/`; tidak pernah ikut paket). Sesudah `activate`, runner memanggil `/up/release?nc=<acak>` sampai isinya SAMA dengan
   penanda tiga kali BERTURUT-TURUT (jeda 10 detik, maksimum 30 percobaan, sekitar 5 menit): PHP menyimpan cache jalur beberapa menit sesudah `current`
   berganti, dan rilis lama menjawab `/up` dengan 200 yang sama, jadi hanya ISI jawaban yang membuktikan kode baru yang melayani (R2, ROADMAP G-362).
   Baru sesudah itu runner memeriksa `/up`, `/login`, `/build/manifest.json` (membuktikan berkas statis hasil build ikut paket dan dapat dibaca web server),
   dan `/portal/masuk` (rute Portal Vendor di luar grup web), masing-masing 200; gagal di mana pun, termasuk penanda yang tidak kunjung cocok =
   `rollback` kode ke rilis sebelumnya dan job merah. `/up` sendiri sejak D.4a memeriksa keadaan PHP web (bagian 2b).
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
chmod 711 ~/apps ~/apps/aset-staging
```

   `chmod 711` pada dua folder pembungkus itu memberi web server (grup lain, lihat bagian 3) hak MENELUSURI tanpa melihat daftar isinya. Skrip deploy
   memasang izin yang sama pada `releases`, rilis, `shared`, dan `public/` di setiap deploy (ROADMAP G-359) tetapi TIDAK menyentuh `~/apps` dan
   `~/apps/aset-staging`, jadi dua folder itu diurus di sini. Periksa seluruh rantai: `namei -l ~/apps/aset-staging/current/public/build/manifest.json`
   (setelah deploy pertama) menampilkan izin tiap folder; home sendiri memberi hak telusur kepada grup `apache`, dan setiap folder di bawahnya sampai `public/build` harus memberi
   "other" `x`.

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

## 2b. Penyetelan PHP web dan cadangan sebelum deploy D.4a (T0, sekali, pemilik)

Sejak D.4a `/up` bukan lagi sekadar "aplikasi hidup": pendengar `DiagnosingHealth` memakai aturan yang SAMA dengan `deploy:preflight` (satu sumber, butir 1, 3, 5,
8a, 10 mode ketat) atas proses PHP WEB yang melayani permintaan, dan `/up` menjawab 500 bila salah satu gagal. Pesan galat hanya memuat kunci butir (tidak pernah
pesan driver, pengguna atau host basis data, atau jalur). Tidak aktif di lingkungan `local` dan `testing`. Konsekuensinya: SEBELUM deploy pertama sesudah D.4a,
pastikan dua hal ini, kalau tidak staging akan merah dan di-rollback.

1. **`zend.exception_ignore_args` harus benar (1, On, yes, atau true) di PHP web.** PHP web (FPM atau LSAPI) dapat memakai `php.ini` yang berbeda dari CLI.
   Bila salah (kosong, 0, Off), 15 karakter awal sandi dapat bocor ke `storage/logs` lewat jejak pengecualian pemeriksaan sandi bocor (`uncompromised`) di
   layar web. Urutannya:
   1. **PERIKSA nilai SAAT INI lebih dulu**, jangan langsung mengubah apa pun: nilai bawaan hosting mungkin sudah benar. Buat berkas sementara
      `current/public/cek-php.php` (di folder rilis aktif) yang hanya mencetak `PHP_VERSION` dan `ini_get('zend.exception_ignore_args')` dan `php_sapi_name()`,
      buka lewat peramban, catat hasilnya (harus 8.4.x dan nilai benar), lalu HAPUS berkas itu SEGERA dan pastikan URL-nya menjawab 404. Jangan membiarkan halaman
      info PHP di server.
   2. **JANGAN menaruh `.user.ini`, `.htaccess`, atau `php.ini` di docroot sebagai cara memenuhi syarat ini.** `public_html` adalah TAUTAN ke
      `<DEPLOY_PATH>/current/public`, jadi berkas yang "ditaruh di docroot" sebenarnya tersimpan di `releases/<rilis-lama>/public/` dan HILANG pada rilis berikutnya
      (rilis baru dibuat dari paket yang tidak membawanya). Akibatnya jebakan "setiap deploy di-rollback": deploy pertama tampak berhasil memperbaiki, deploy
      kedua menghilangkan setelan, `/up` 500, runner me-rollback ke rilis lama (yang masih membawa berkas itu), dan lingkaran ini berulang.
   3. Bila nilai SAAT INI bukan benar, pasang setelannya di **hPanel, PHP Configuration** (setelan tingkat domain yang tersimpan di luar folder rilis), lalu
      ulangi langkah 1 untuk membuktikannya. Buktikan juga bahwa setelan itu **bertahan sesudah deploy berikutnya**: jalur penanda dan `/up` pada deploy itu
      memeriksanya otomatis (200 = bertahan; 500 pada butir `10` = hilang).
   4. Cadangan lain (menyetel `ini_set('zend.exception_ignore_args', '1')` paling awal di `public/index.php`) sengaja BELUM diimplementasikan: menunggu keputusan
      pemilik bila hPanel tidak menyediakan setelannya.
2. **`shared/.my.cnf` staging (mode 600)** supaya cadangan sebelum migrasi benar-benar berjalan (bagian 2 langkah 3). Bukti pertama `mariadb-dump` di server
   adalah log `prepare` yang tidak lagi mencetak PERINGATAN "TANPA cadangan basis data". **Uji `.my.cnf` MANUAL di server lebih dulu**, sebelum deploy:
   `"$(command -v mariadb-dump || command -v mysqldump)" --defaults-extra-file=~/apps/aset-staging/shared/.my.cnf --no-data --no-tablespaces <NAMA_DB> | head -3`
   harus mencetak awal dump tanpa galat. Alasannya: log GitHub Actions bersifat PUBLIK dan galat `mariadb-dump` (mis. "Access denied for user ...") diteruskan apa
   adanya ke log itu lewat SSH, sehingga dapat membuka nama pengguna basis data; jangan mengujinya pertama kali lewat deploy.
3. Sesudah deploy pertama D.4a: log `deploy-staging` memuat baris "penanda rilis cocok (3 dari 3, ...)" dan `/portal/masuk` 200. Bila log menunjukkan
   "penanda rilis belum cocok" selama beberapa percobaan lalu cocok, itu bukti cache jalur PHP (dugaan lama R2) dan mohon dicatat berapa percobaannya.
   Bila `/up` 500: lihat `storage/logs` (entri `WebHealthException` berisi butir yang gagal, mis. `10`) dan perbaiki konfigurasinya, bukan kodenya.

## 3. Docroot menjadi tautan ke `current/public` (sekali)

`prepare` (di AWAL, sebelum menyentuh apa pun) dan `activate` menolak berjalan bila `public_html` bukan tautan ke `<DEPLOY_PATH>/current/public`; docroot
tidak pernah diubah otomatis. Karena `prepare` ikut memeriksanya, tautan WAJIB sudah ada sebelum deploy pertama.

1. Pastikan SSL aktif (langkah 1.1).
2. Simpan folder asli hPanel (jangan dihapus; risiko H4):

```bash
cd ~/domains/staging-aset.parokisaya.com
mv public_html public_html.hostinger-asli
```

3. Uji dulu bahwa LiteSpeed mau mengikuti tautan ke luar `domains/` DAN bahwa izin yang dipakai deploy dapat dilalui web server. Web server hosting
   berjalan di grup `apache`, BUKAN di grup berkas Anda (home berizin `drwx--x--- <PENGGUNA> apache`), jadi bagi web server hanya bit izin "other" yang
   berlaku di bawah home. Skrip deploy berjalan dengan `umask 027` (hasil ekstrak 750/640, tertutup bagi "other") lalu **memasang sendiri** izin yang
   dibutuhkan web server (ROADMAP G-359, issue #331): `711` pada `releases`, `releases/<id>`, `shared`, `shared/storage`, `shared/storage/app` (hanya
   boleh dilalui, tanpa daftar isi); `755` pada `shared/storage/app/public`; `755` (folder) dan `644` (berkas) pada seluruh pohon `public/`. Yang lain
   (`app/`, `config/`, `vendor/`, `bootstrap/cache` yang memuat konfigurasi ter-cache, `shared/.env`, `shared/.my.cnf`, `backups/`) tetap tertutup.
   Uji berikut dilakukan DUA kali supaya perbedaannya terlihat. Pertama dengan izin yang dihasilkan `umask 027` TANPA perbaikan (folder 750, berkas 640),
   lalu dengan izin yang dipasang deploy (755/644):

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
   bukan CLI), dan `/uji.css` (harus menampilkan isi CSS; ini berkas **statis**). Hasil pada izin 750/640:
   - Pada hosting ini yang diharapkan: **ketiganya 404** dengan halaman statis bawaan hosting (kepala respons `server: hcdn`; periksa dengan
     `curl -sI https://staging-aset.parokisaya.com/v.php`). Itu BUKAN 404 aplikasi: permintaan tidak pernah sampai ke PHP karena web server (grup
     `apache`) tidak dapat menelusuri folder berizin 750. Inilah yang terjadi pada deploy staging kedua (3 Desember 2026). Lanjutkan ke pengujian kedua;
   - bila ketiganya tampil, web server membaca lewat grup pemilik; lanjut juga (izin 711/755/644 yang dipasang deploy tetap tidak merugikan).

   Lalu pasang izin yang akan dipasang deploy dan buka tiga alamat itu lagi:

```bash
chmod 755 ~/apps/uji-docroot
chmod 644 ~/apps/uji-docroot/index.html ~/apps/uji-docroot/v.php ~/apps/uji-docroot/uji.css
namei -l ~/apps/uji-docroot/uji.css
```

   Arti hasilnya (pada izin 755/644):
   - semuanya tampil = lanjut. `namei -l` mencetak izin setiap folder dari `/` sampai berkas: home memberi hak telusur kepada grup `apache`, dan `apps` dan
     `uji-docroot` harus memberi "other" hak telusur (`x`);
   - `/v.php` tampil tetapi `/` atau `/uji.css` **403** = web server menemukan jalurnya tetapi tidak boleh membaca berkas (atau menolak daftar isi folder).
     Jangan lanjut. Jangan menurunkan `umask` skrip menjadi `022` (itu melonggarkan semua berkas, termasuk cadangan). Berhenti dan lapor;
   - masih **404 `server: hcdn`** pada 755/644 = rantai di atas folder uji belum dapat ditelusuri: periksa `namei -l` dan pasang
     `chmod 711 ~/apps ~/apps/aset-staging` (skrip deploy tidak mengubah kedua folder itu; lihat langkah 2);
   - 403, 404 (bukan `hcdn`), 500, atau versi bukan 8.4 pada `/v.php`: tautan ke luar `domains/` tidak diikuti atau PHP web salah versi.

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

## 6b. Data contoh untuk presentasi (opsional, HANYA staging; jalur D, D.3d, G-360)

Perintah `demo:seed` mengisi data contoh supaya presentasi ke Romo dan staf memakai data yang tampak nyata: ruangan, jenis barang, peminjam eksternal,
56 aset (SY 40, JP 8, AG 8; satu Input Massal 10 Kursi Umat), perubahan status, pemindahan (termasuk satu koreksi dan satu pemindahan massal), peminjaman
(satu terlambat 5 hari, dua sudah kembali), jadwal dan catatan pemeliharaan. Tahap Purchase Order, pekerjaan vendor, dan pembayaran BELUM ada (PR kedua).
Semua aset dan catatan transaksi bertanda `[CONTOH]` di keterangannya.

**Syarat dan sifatnya:**

- Hanya jalan bila `APP_ENV` staging (atau local) DAN `INVENTORY_DEMO_ACCOUNTS=true`: pintu yang SAMA dengan `users:staging-accounts`, dibaca dari dua sumber
  lingkungan. Di produksi perintah ini ditolak (exit 1, tanpa menulis apa pun), dan `deploy:preflight` sudah menolak menyalakan flag itu di produksi.
  **JANGAN pernah menjalankannya di produksi atau di database berisi data nyata.**
- Perintah MENOLAK berjalan (exit 1, tanpa satu tulisan pun) bila di tenant mana pun (termasuk tenant di luar rencana, nonaktif, atau dihapus lunak) ada aset tanpa penanda `[CONTOH]`, atau rencana bentrok dengan data yang sudah
  ada (ruangan berkode sama tetapi bernama lain, jenis barang atau peminjam nonaktif, akun pelaku tidak ada, kategori mewajibkan foto, `APP_URL` kosong atau bukan
  `https://`). Tidak ada opsi pintas. Semua temuan dicetak sekaligus; perbaiki lalu jalankan ulang.
- Akun pelaku: SY memakai `inventaris@parokisaya.com`; JP dan AG memakai `admin@parokisaya.com`. Jalankan `users:staging-accounts` (langkah 3) LEBIH DULU.
- Alamat QR ruangan dibekukan dari `APP_URL` saat ruangan dibuat; karena itu `APP_URL` wajib benar sebelum perintah dijalankan.
- Tanggal bisnis (pinjam, rencana kembali, jatuh tempo, pemeliharaan) dihitung relatif terhadap HARI perintah dijalankan, tanpa opsi menyegarkan. **Jalankan paling lama
  sekitar 7 hari sebelum presentasi**: peminjaman "tepat waktu" berencana kembali paling cepat hari jalan + 9 dan jadwal "bulan ini" jatuh hari jalan + 8, jadi
  keduanya masih tepat waktu pada hari jalan + 7 (dijaga test DM26). Yang sengaja terlambat tetap terlambat: 1 peminjaman (5 hari saat dijalankan) dan 2 jadwal
  (4 dan 12 hari). Batas yang tidak terhindarkan: (a) kelompok "jatuh tempo bulan ini" dibatasi hari terakhir bulan berjalan, jadi bila perintah dijalankan di pekan
  terakhir sebuah bulan jaraknya lebih pendek dari 8 hari; (b) bila presentasi jatuh di BULAN BERIKUTNYA dari hari jalan, kedua jadwal itu tampil "terlambat"
  (bukan "bulan ini"); jalankan di bulan yang sama dengan presentasi. Tanggal perolehan aset tetap. Lebih lama dari 7 hari, hitungan "terlambat" berubah (mis. pada hari
  jalan + 14 kelima peminjaman terbuka di ketiga tenant dan 4 dari 6 jadwal SY sudah terlambat).
- Idempoten: dijalankan ulang tidak menggandakan apa pun (yang sudah ada dilewati, yang setengah jalan diteruskan). **Batasnya:** kunci idempoten aset adalah teks
  keterangan (`name_note`) persis; bila petugas mengubah keterangan aset contoh, jalan ulang menganggap aset itu belum ada dan membuat yang baru. Jangan mengubah
  keterangan aset contoh bila perintah akan dijalankan lagi.
- Hanya satu proses pada satu waktu (kunci `demo:seed`, masa 1800 detik); proses kedua ditolak dengan pesan "sedang berjalan di proses lain". Di staging store cache
  adalah `database` (`CACHE_STORE=database`), jadi kunci itu satu baris di tabel `cache_locks` yang DITULIS fase periksa (sebelum data apa pun) dan dihapus di akhir;
  "nol tulisan" pada penolakan fase periksa berarti nol tulisan DATA, bukan nol baris kunci. **Bila proses mati keras** (SSH putus paksa, server restart) kuncinya
  bertahan sampai masanya habis, dan pesan "sedang berjalan" bisa menyesatkan: tunggu 30 menit lalu jalankan ulang. Melepas lebih awal HANYA bila yakin tidak ada proses
  `demo:seed` yang berjalan (`pgrep -af 'artisan demo:seed'` tidak mencetak apa pun), dengan perintah yang hanya menyentuh kunci itu:
  `"$PHP_BIN" artisan tinker --execute 'Cache::lock("demo:seed")->forceRelease();'`. JANGAN memakai `cache:clear` (menghapus seluruh cache aplikasi). Perilaku `forceRelease`
  pada store `database` belum diuji di server (tidak terbukti lokal); bila ragu, tunggu.

**Menjalankan** (sesudah deploy hijau, `db:seed`, dan akun latihan):

```bash
export PHP_BIN=/opt/alt/php84/usr/bin/php
cd ~/apps/aset-staging/current
"$PHP_BIN" artisan deploy:preflight --expect-env=staging --expect-url=https://staging-aset.parokisaya.com
"$PHP_BIN" artisan demo:seed
```

Keluarannya mencantumkan per tenant dan per jenis jumlah "dibuat N, sudah ada M" (jalan pertama: SY 14 ruangan, 25 jenis barang, 3 peminjam, 40 aset, 3 perubahan
status, 8 pemindahan, 5 peminjaman, 2 pengembalian, 6 jadwal, 4 catatan pemeliharaan; JP dan AG masing-masing 3 ruangan, 8 jenis barang, 1 peminjam, 8 aset, 1 pemindahan,
1 peminjaman, 1 jadwal, 1 catatan, JP ditambah 1 perubahan status). Bila gagal di tengah, yang sudah tertulis tetap utuh; perbaiki penyebabnya lalu jalankan ulang untuk meneruskan.
Pada galat basis data hanya SQLSTATE yang dicetak (pesan aslinya memuat nilai yang sedang ditulis).

**Mengulang dari awal (reset):** tidak ada opsi `--reset` (sengaja). `migrate:fresh` MENGHAPUS seluruh data staging (akun, data contoh, dan semua yang diketik petugas), jadi
dilakukan hanya bila staging memang belum berisi data nyata dan SESUDAH dua pemeriksaan di bawah. **Staging tanpa `shared/.my.cnf` tidak punya cadangan otomatis
sebelum migrasi** (`remote.sh` hanya memberi PERINGATAN): untuk reset, buat dulu `shared/.my.cnf` (bagian 2 langkah 3) atau jangan reset.

1. Pastikan ini staging dan buat cadangan manual dengan pola yang sama dengan `remote.sh` (`--defaults-extra-file` WAJIB argumen pertama; sandi hanya ada di `.my.cnf`,
   tidak di argumen; berkas 600; tujuan `backups/`, yang ikut dipangkas ke 7 cadangan terakhir pada deploy berikutnya). Seluruh blok berhenti dengan pesan bila ada
   syarat yang tidak terpenuhi, dan TIDAK mencetak kata sandi:

```bash
export PHP_BIN=/opt/alt/php84/usr/bin/php
(
  set -euo pipefail
  umask 077
  APP="$HOME/apps/aset-staging"
  [[ "$("$PHP_BIN" "$APP/current/artisan" env)" == *"[staging]"* ]] || { echo 'BUKAN staging: berhenti, jangan reset.'; exit 1; }
  [[ -f "$APP/shared/.my.cnf" ]] || { echo 'Tanpa shared/.my.cnf tidak ada cadangan: berhenti.'; exit 1; }
  DB_NAME="$(sed -n 's/^DB_DATABASE=//p' "$APP/shared/.env" | tr -d '"')"
  [[ "$DB_NAME" =~ ^[A-Za-z0-9_]+$ ]] || { echo 'DB_DATABASE di shared/.env kosong atau tidak sah: berhenti.'; exit 1; }
  OUT="$APP/backups/sebelum-reset-$(date +%Y%m%d%H%M%S).sql.gz"
  "$(command -v mariadb-dump || command -v mysqldump)" --defaults-extra-file="$APP/shared/.my.cnf" --single-transaction --quick --no-tablespaces "$DB_NAME" | gzip -c > "$OUT.tmp"
  mv "$OUT.tmp" "$OUT"
  gzip -t "$OUT" && stat -c '%a %s %n' "$OUT"   # izin harus 600, ukuran tidak nol
)
```

2. Hanya bila blok di atas selesai tanpa pesan galat (periksa kode keluarnya: `echo $?` mencetak 0 sesudah blok), lakukan reset:

```bash
cd ~/apps/aset-staging/current
"$PHP_BIN" artisan env                          # HARUS mencetak [staging]; selain itu BERHENTI
"$PHP_BIN" artisan migrate:fresh --seed --force
read -r -s -p 'Sandi akun latihan: ' PW; echo
printf '%s\n' "$PW" | "$PHP_BIN" artisan users:staging-accounts --password-stdin
unset PW
"$PHP_BIN" artisan demo:seed
```

Cadangan dipulihkan dengan `gunzip -c <berkas> | mysql --defaults-extra-file=...` (uji pemulihan sungguhan masih utang: ROADMAP §17 butir 12.5). Pastikan `mysql` di server adalah klien MariaDB (atau pakai `mariadb`): dump `mariadb-dump` modern diawali baris mode sandbox yang ditolak klien MySQL Oracle.

## 7. Daftar periksa verifikasi (setelah deploy pertama dan setelah perubahan besar)

- [ ] Log `deploy-staging` hijau; `deploy:preflight` mencetak semua butir `OK` (butir 3 `OK` dengan `sesi=0`; butir 5 `OK` = sesi aplikasi REPEATABLE-READ walau bawaan server READ-COMMITTED; butir 10 tanpa `PERINGATAN`).
- [ ] Kepala setiap langkah di log `deploy-staging` TIDAK menampilkan jalur server (`DEPLOY_PATH` dan `DOCROOT_PATH` tampil `***`); bila tampak, hentikan
      penggunaan, pindahkan ke secret (bagian 5), dan laporkan.
- [ ] Berkas statis dilayani publik: `/build/manifest.json` dan satu berkas di `/build/assets/` menjawab 200 di peramban (pemeriksaan otomatis hanya mencakup
      `manifest.json`, jadi lihat juga tampilan halaman: gaya dan gambar harus termuat).
- [ ] Izin rilis aktif sesuai G-359 (lakukan sesudah deploy pertama dan sesudah mengubah skrip deploy):
      `stat -c '%a %n' ~/apps/aset-staging/{releases,shared,shared/storage,shared/storage/app,shared/storage/app/public} ~/apps/aset-staging/current/public`
      mencetak `711`, `711`, `711`, `711`, `755`, `755`; `stat -L -c '%a %n' ~/apps/aset-staging/current` (tanda `-L` mengikuti tautan `current` ke folder rilis
      aktif; tanpanya `stat` melaporkan tautannya sendiri) mencetak `711`; `shared/.env` dan `shared/.my.cnf` tetap `600`; dan tidak ada folder rahasia yang terbuka:
      `find -P ~/apps/aset-staging/current/ -path ~/apps/aset-staging/current/public -prune -o ! -type l -perm /007 -print` hanya boleh mencetak folder rilis itu sendiri
      (mis. satu baris `.../current/`, bukan `app/`, `config/`, `vendor/`, atau `bootstrap/`).
- [ ] `https://staging-aset.parokisaya.com/robots.txt` berisi `Disallow: /`; respons halaman memuat header `X-Robots-Tag: noindex, nofollow`.
- [ ] Masuk sebagai tiap role (admin, inventaris, sarpras, bendahara, sekretariat, romo, auditor) dan menu sesuai kewenangan.
- [ ] Unggah foto aset dan lihat kembali (disk publik: foto aset dan ruangan disimpan di `shared/storage/app/public` dan dilayani lewat tautan `public/storage`;
      berkas privat PO, hibah, faktur, dan foto vendor memakai disk lain dan TIDAK lewat jalur ini). Bila gambar menjawab 403 atau 404, periksa rantai izinnya:
      `namei -l ~/apps/aset-staging/shared/storage/app/public/<jalur-foto-yang-diunggah>` (setiap folder di rantai harus punya bit `x` untuk "other"; folder
      foto baru dibuat Flysystem dengan `mkdir 0755` tanpa `chmod`, jadi hasilnya mengikuti umask proses PHP web yang BELUM diketahui di Hostinger: ini dugaan,
      bukan hasil terbukti) dan `find -P ~/apps/aset-staging/shared/storage/app/public -type d ! -perm -001` (folder yang tidak dapat ditelusuri web server;
      daftar kosong = benar). Hasil keduanya dicatat sesudah uji asap ini (ROADMAP G-359).
- [ ] Folder `storage` tidak boleh menampilkan daftar isi: `curl -sI https://staging-aset.parokisaya.com/storage/` HARUS menjawab 403 atau 404, BUKAN 200
      berisi daftar berkas. `public/.htaccess` hanya memuat `Options -Indexes` di dalam `<IfModule mod_negotiation.c>`, yang belum pasti berlaku di LiteSpeed.
      Bila yang tampil daftar isi, hentikan penggunaan dan serahkan ke pemilik sebagai keputusan (jangan menurunkan `shared/storage/app/public` ke `711` tanpa
      mengujinya: yang terbukti jalan di server adalah `755`).
- [ ] Portal Vendor di ponsel: buat PO, terbitkan, buka tautan sesi kerja di ponsel (HTTPS, kamera, unggah foto).
- [ ] Versi PHP web 8.4.x (bukan CLI) dan `zend.exception_ignore_args` aktif di php.ini web (R7): sejak D.4a dijaga otomatis oleh `/up` (500 bila salah, bagian 2b);
      cukup pastikan `https://staging-aset.parokisaya.com/up` 200 dan log deploy memuat "penanda rilis cocok".
- [ ] `https://staging-aset.parokisaya.com/up/release` menjawab 32 karakter heksadesimal (200, tanpa cookie) pada rilis aktif; isinya TIDAK sama antar deploy dan
      tidak ada berkas `RELEASE_MARKER` di bawah `current/public/`.
- [ ] Tanggal kedaluwarsa SSL tercatat (H2).

## 8. Rollback manual (kode saja)

`deploy-staging` sudah melakukan rollback otomatis bila pemeriksaan kesehatan (penanda rilis, `/up`, `/login`, `/build/manifest.json`, `/portal/masuk`) gagal; sesudah rollback berhasil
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
3. Migrasi yang sudah berjalan TIDAK mundur; bila perlu, pulihkan dari `backups/` (uji pemulihan sungguhan masih utang: ROADMAP §17 butir 12.5). Pastikan `mysql` di server adalah klien MariaDB (atau pakai `mariadb`): dump `mariadb-dump` modern diawali baris mode sandbox yang ditolak klien MySQL Oracle.

**`deploy:preflight` menolak butir 5** (`transaction_isolation = REPEATABLE-READ (READ-COMMITTED)`; ditemukan pada deploy staging pertama, 3 Desember 2026):
bawaan global server Hostinger memang READ-COMMITTED dan itu normal; aplikasi memaku isolasi SESI-nya lewat `'isolation_level' => 'REPEATABLE READ'` di
`config/database.php` (ADR-0015 butir 9) dan preflight membaca nilai sesi itu lewat koneksi aplikasi. Bila butir 5 masih gagal pada rilis yang memuat kunci
tersebut (`grep isolation_level ~/apps/aset-staging/releases/<id>/config/database.php`), hentikan dan laporkan; jangan melonggarkan preflight atau mengubah setelan server.

**404 pada SEMUA jalur sesudah deploy, dengan kepala `server: hcdn`** (termasuk `/up`, `/login`, `/build/manifest.json`; ditemukan pada deploy staging kedua,
3 Desember 2026, ROADMAP G-359, issue #331): ini halaman statis bawaan hosting, bukan 404 aplikasi. Permintaan tidak pernah sampai ke PHP karena web
server (grup `apache`, bukan grup berkas Anda) tidak dapat menelusuri rantai folder rilis. Penyebabnya izin 750/640 hasil `umask 027` skrip. Sejak G-359 skrip
deploy memasang izin yang benar sendiri (`prepare`, `activate`, dan `rollback`), jadi bila ini terulang, dugaan pertama: skrip lama yang berjalan, `~/apps`
atau `~/apps/aset-staging` kehilangan izin telusur, atau seseorang mengubah izin di server. Diagnosis (hanya baca):

```bash
curl -sI https://staging-aset.parokisaya.com/up | head -5        # 404 dan "server: hcdn" pada semua jalur = rantai tidak dapat ditelusuri
namei -l ~/apps/aset-staging/current/public/build/manifest.json  # cari folder yang tidak memberi "other" hak x (kolom ketiga dari kanan)
```

Perbaikan sementara untuk rilis aktif (sama dengan yang dipasang skrip; aman diulang; TIDAK memakai `chmod -R` pada rilis atau `shared`, itu membuka
`.env`, `vendor/`, dan cache konfigurasi). Ganti `<id>` dengan nama folder `current` (`readlink ~/apps/aset-staging/current`):

```bash
cd ~/apps/aset-staging
chmod 711 releases "releases/<id>" shared shared/storage shared/storage/app
chmod 755 shared/storage/app/public
find -P "releases/<id>/public" -type d -exec chmod 755 {} +
find -P "releases/<id>/public" -type f -exec chmod 644 {} +
```

JANGAN menurunkan `umask` skrip menjadi `022` (itu melonggarkan semua berkas, termasuk cadangan). Bila hanya CSS/JS/gambar yang 403 sementara halaman PHP tampil,
penyebabnya izin berkas di `public/` (periksa `find -P releases/<id>/public -type f ! -perm -004`); perbaikannya dua perintah `find` yang sama.

## 9. Larangan

- `php artisan migrate:fresh` / `db:wipe` di server (menghapus semua data). Satu-satunya pengecualian: reset STAGING di bagian 6b, hanya sesudah cadangan manual berhasil (blok cadangan dan cek `artisan env` = `[staging]`), hanya bila staging belum berisi data nyata; tidak pernah di produksi.
- `php artisan demo:seed` di produksi atau di database berisi data nyata (perintah menolak sendiri, tetapi jangan mencobanya).
- Mengedit berkas di `releases/*` atau `current` langsung (rilis baru menimpanya; ubah lewat repo).
- `DevUserSeeder` (hanya `local`/`testing`), dan kata sandi di `.env` atau di argumen perintah.
- Menyalakan `INVENTORY_DEMO_ACCOUNTS` di produksi (`deploy:preflight` menolaknya).
- `rm -rf` pada `public_html` atau `current` dengan garis miring akhir; mengisi `STAGING_DEPLOY_ENABLED` sebelum langkah 1 sampai 5 selesai.
- Menjalankan `php` polos (CLI 8.2): selalu `"$PHP_BIN"`.

## Risiko yang diketahui

R1 satu akun SSH untuk staging dan produksi; R2 cache jalur PHP sekitar 2 menit sesudah `current` berganti: DIMITIGASI sejak D.4a (G-362; pemeriksaan kesehatan menunggu penanda rilis
tiga kali berturut-turut sebelum `/up`; lamanya cache di server nyata tetap dugaan sampai log deploy pertama menunjukkannya. CATATAN: tiga jawaban cocok berturut-turut hanya HEURISTIK, bukan
bukti: cache jalur dipegang per proses LSAPI/FPM, jadi proses lain dapat masih melayani rilis lama sesudah tiga jawaban cocok; dan bila `realpath_cache_ttl`
hosting lebih dari sekitar 300 detik, penanda tidak cocok dalam 30 percobaan (maksimum ~12,5 menit) dan deploy di-rollback walau rilis baru sehat. Catat jumlah
percobaan yang tercetak di log deploy pertama ("penanda rilis cocok (3 dari 3, percobaan N)") dan sesuaikan jumlah percobaan atau jeda di `deploy.yml` serta
`timeout-minutes` (W18 dan `HealthStepTest` menghitung ulang) bila perlu); R3 rollback hanya kode; R4 DDL MariaDB tidak transaksional (migrasi gagal di
tengah dapat meninggalkan skema separuh: pulihkan dari cadangan); R7 PHP web dapat berbeda dari CLI: DIMITIGASI sejak D.4a (`/up` 500 bila `zend.exception_ignore_args`, versi PHP, driver, atau isolasi salah di proses web); R8 sandi akun latihan lemah dan sudah dipublikasikan;
R9 `APP_ENV=staging` tidak menjalankan cabang khusus production; R10 kuota disk dan inode (5 rilis berisi `vendor/`); R11 menjalankan ulang run lama:
DIMITIGASI (job deploy hanya jalan bila commit-nya masih HEAD `main`; menjalankan ulang run commit yang masih HEAD tetap aman); R12 `umask 027` membuat
rilis 750/640 yang tidak dapat ditelusuri web server (terbukti pada deploy staging kedua; DIPERBAIKI di G-359: skrip memasang izin eksplisit; yang tersisa:
folder pembungkus `~/apps` dan `~/apps/aset-staging` diurus manual, bagian 2, dan dipantau pemeriksaan `/build/manifest.json`); H1 hPanel dapat
membuat ulang `public_html`; H2 perpanjangan SSL lewat tautan belum terbukti; H3 `rm -rf` pada tautan; H4 folder `public_html.hostinger-asli` dibiarkan;
H5 LiteSpeed menolak tautan (opsi B belum didukung). Catatan: riwayat git repo publik lama memuat nama pengguna hosting dari dokumen rencana awal; itu
bukan kredensial (akses SSH hanya dengan kunci, tanpa sandi) dan diterima sebagai risiko (ROADMAP G-357).
