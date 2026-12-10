# Jalur D: rencana D.4 (deploy produksi `aset.parokisaya.com`, tanpa data contoh)

Disusun `arsitek-opus` 6 Desember 2026 atas permintaan pemilik ("sistem tanpa demo aset bisa di-deploy ke prod: aset.parokisaya.com"). Dasar: [ADR-0015](../adr/0015-mariadb-produksi-hostinger.md), ROADMAP G-355 sampai G-361, `docs/handoff/2026-12-02-jalur-d-rencana.md`. Label **TERBUKTI** = dibaca di kode atau dokumen; **DUGAAN** = belum ada buktinya.

## Keputusan pemilik (6 Desember 2026, "setuju semua saran")

| No | Keputusan |
| -- | --------- |
| P1 | Dashboard dan Tugas Saya di produksi memakai sumber `fixture` dengan banner "data contoh" sampai Fase 10 (hanya `fixture` yang tidak melempar galat; `domain` sengaja melempar, ADR-0004). Visibilitas Donatur JP/AG juga masih fixture. Produksi TIDAK ditunda |
| P2 | `db:seed` di produksi melewati Mitra dan Donatur dummy (cabang lingkungan di seeder, D.4b); test, staging, dan `demo:seed` tidak berubah |
| P3 | Aset asli baru dimasukkan ke produksi sesudah Gate 6.13 ditandatangani dan `zend.exception_ignore_args` web terbukti; sebelum itu produksi = infrastruktur siap tanpa pengguna nyata (sesuai G-355) |
| P4 | Admin pertama di semua tenant aktif lewat `users:bootstrap-admin --password-stdin`; nama dan surel menyusul dari pemilik pada D.4d (sandi tidak pernah lewat obrolan atau repo) |
| P5 | Produksi tetap `noindex` (ubah keputusan Q9 lama: `SearchIndexing::allowed()` = production DAN flag config bawaan false); dikerjakan di D.4b |
| P6 | Jalur server `~/apps/aset-production`, environment GitHub `Production`, reviewer = pemilik sendiri |
| P7 | R1: kunci SSH produksi terpisah (`deploy_production`) hanya di environment `Production`; risiko "satu pengguna Unix untuk staging dan produksi" dicatat dan akun hosting terpisah diputuskan sebelum Gate Fase 12 |
| P8 | Surel produksi `log` sampai ada pengguna nyata, lalu SMTP; `GEMINI_API_KEY` kosong dulu |
| P9 | Tanpa mode pemeliharaan di D.4 (putuskan ulang di 12.8) |
| P10 | Workflow produksi = berkas terpisah `deploy-production.yml`, skrip `remote.sh`/`build-package.sh` sama; teks ROADMAP 12.8 ("workflow yang sama") diluruskan |
| P11 | Pemeriksaan kesehatan ketat sisi web (D.4a) berlaku juga di staging, sesudah pemilik menyetel `zend.exception_ignore_args=On` di PHP web staging |
| P12 | Gerbang otomatis "run `tests` hijau untuk SHA ini"; keberhasilan staging untuk SHA yang sama diperiksa reviewer manual |
| P13 | Penanda rilis = nonce acak per deploy (bukan id rilis) |
| P14 | Domain `aset.parokisaya.com` final sebelum ruangan dibuat dan QR dicetak (alamat QR ruangan dibekukan dari `APP_URL`) |

## Pembagian checkpoint

- **D.4a (issue #336, tingkat A, mengubah staging):** penanda rilis R2 + pemeriksaan kesehatan sisi web. Dokumen ini.
- **D.4b (tingkat A untuk preflight dan seeder, B untuk sisanya):** butir preflight produksi (10 GAGAL di production, 11 `session.secure`, 12 `LOG_LEVEL`, 13 sumber data dapat di-resolve, 14 disk privat), `ReferenceDataSeeder` + `SampleMasterSeeder` (dilewati di production), `SearchIndexing` noindex produksi, `docs/deploy/env.production.example`.
- **D.4c (tingkat A):** `.github/workflows/deploy-production.yml` (`workflow_dispatch`, gerbang, environment `Production`), penjaga PW1-PW21, `docs/deploy/runbook-production.md`.
- **D.4d (operasional, tingkat C):** tugas pemilik di hPanel, GitHub, dan server; deploy pertama dengan persetujuan; Admin pertama.

## Fakta yang menjadi dasar D.4a (TERBUKTI)

- Preflight dan skrip server sudah mengenal production: `PreflightEvaluator` (butir 6c, 6d, 7), `remote.sh` (`EXPECT_ENV` staging atau production; cadangan wajib di production, `.my.cnf` maksimal 600).
- `deploy.yml` menganggap sehat bila `/up` menjawab 200 (sekitar baris 263); rilis lama juga menjawab 200.
- Cache jalur PHP sekitar 2 menit sesudah `current` berganti (DUGAAN: belum teramati di server; bawaan PHP `realpath_cache_ttl=120`).
- Rute `/up` Laravel memanggil event `DiagnosingHealth` (`vendor/laravel/framework/src/Illuminate/Foundation/Configuration/ApplicationBuilder.php`, sekitar baris 224-249); galat dari listener membuat `/up` menjawab 500 dan tampilan galat hanya membaca status.
- `RobotsController` (dan `NoIndexOutsideProduction`) adalah pola rute tanpa grup `web`, tanpa sesi, tanpa cookie.
- `build-package.sh` memakai daftar izin: berkas penanda tidak boleh ikut paket.

## D.4a: rancangan

### Penanda rilis (R2)

1. Job `deploy` (`deploy.yml`) membuat `RELEASE_MARKER=$(openssl rand -hex 16)` SESUDAH langkah kesegaran. Nilai diteruskan lewat `env` ke `remote.sh prepare` (TIDAK ada `${{` di dalam `run:`).
2. `remote.sh prepare` memeriksa pola `^[0-9a-f]{32}$` di AWAL (sebelum docroot dan ekstrak; gagal = exit tidak 0 tanpa menyentuh `releases/`). Sesudah ekstrak, skrip menulis `releases/<id>/RELEASE_MARKER` (isi = penanda + `\n`, mode 640, DI LUAR `public/`). Paket tidak boleh membawa berkas ini.
3. Rute `GET /up/release` lewat controller (bukan closure, supaya `route:cache` jalan), tanpa grup `web`, tanpa sesi atau cookie (pola `RobotsController`). Membaca `RELEASE_MARKER` lewat kelas kecil yang jalurnya dapat diganti di test (binding, JANGAN `base_path()` repo). Isi sah (32 heksa) = 200 `text/plain` berisi 32 heksa saja tanpa newline, `Cache-Control: no-store, private`. Berkas tidak ada atau isi tidak sah = 404; isi berkas TIDAK PERNAH dipantulkan.
4. Runner (sesudah `activate`) memanggil `/up/release?nc=<acak>` sampai isinya sama dengan nonce **tiga kali berturut-turut**, jeda 10 detik, maksimum 30 percobaan (sekitar 5 menit). Sesudah itu baru `/up`, `/login`, `/build/manifest.json`, dan `/portal/masuk`. Batas waktu habis atau pemeriksaan gagal = rollback kode (perilaku yang sudah ada) dan job merah.
5. Penjaga W18 diperluas: nonce dari `openssl rand -hex 16` di job deploy, diteruskan hanya lewat `env`, polling `/up/release` SEBELUM `/up`, gagal = rollback; fixture salah wajib tertangkap dengan potongan pesan yang dinyatakan baris `# Diharapkan:`.

### Pemeriksaan kesehatan sisi web (R7, utang HIBP, Q13)

Listener `DiagnosingHealth` yang MEMAKAI ULANG aturan `PreflightEvaluator`, `PhpRuntime`, dan `DatabaseServerProbe` (satu sumber, tanpa menyalin aturan). Hanya di lingkungan selain `local` dan `testing`. Memeriksa: PHP web 8.4 atau lebih; `zend.exception_ignore_args` = 1 di PHP web; driver `mysql` saat berjalan (bukan `mariadb`); isolasi sesi REPEATABLE-READ dan snapshot MariaDB = 0. Galat dari listener di-`report()` dan `/up` menjawab 500; pesan galat hanya memuat kunci butir, TIDAK PERNAH pesan driver, nama pengguna basis data, atau jalur.

Catatan keamanan: kebocoran 15 karakter awal sandi ke log lewat pemeriksaan `uncompromised` terjadi bila `zend.exception_ignore_args=0` di PHP web; `AssertPassword` hanya melindungi jalur perintah, bukan layar web.

## Katalog test D.4a

Jenis: **F** = fitur SQLite, **S** = statis workflow/berkas, **B** = sandbox bash (`DeploySandbox`, bash sungguhan, PHP palsu), **M** = grup `mysql` (MySQL dan MariaDB). Setiap test wajib dibuktikan merah lewat mutasi lokal yang tidak di-commit dan dicatat. Untuk mutasi grup `mysql`: `-d opcache.enable_cli=0` dan `PHP_INI_SCAN_DIR` (lihat CLAUDE.md, catatan lingkungan).

### R: penanda rilis

| No | Jenis | Data awal | Hasil konkret | Dicegah | Hindari lulus palsu | Mutasi merah |
|---|---|---|---|---|---|---|
| R1 | F | Berkas penanda di direktori sementara (jalur disuntik lewat binding) berisi 32 heksa + `\n` | `GET /up/release` 200; badan PERSIS 32 heksa tanpa newline; `Content-Type` text/plain; `Cache-Control` memuat `no-store`; tanpa `Set-Cookie` | Penanda tak terbaca atau ter-cache CDN | Jangan menulis berkas ke akar repo; assert `Set-Cookie` benar-benar tidak ada | Hapus `no-store`; pakai grup `web` |
| R2 | F | Berkas tidak ada | 404; tanpa `Set-Cookie` | Galat 500 di lokal | - | Kembalikan 200 kosong |
| R3 | F (provider) | Isi `../x`, 64 heksa, isi jalur `/home/...`, kosong | 404 untuk semua; badan tidak memuat isi berkas | Isi berkas dipantulkan (bocor jalur) | `assertDontSee` atas isi tiap kasus | Lepas validasi regex |
| R4 | S | Daftar rute | Rute `up/release` tanpa middleware `StartSession`/`web`; aksinya controller, bukan closure | `route:cache` gagal; cookie sesi | - | Ganti dengan closure |
| R5 | B | `RELEASE_MARKER` tidak ada, tidak sah (`abc`, 33 heksa, `;rm`) | `prepare` exit tidak 0, SEBELUM docroot dan ekstrak; `releases/` tidak berubah; `artisanCalls()` kosong | Rilis tanpa penanda | Bandingkan isi `releases/` sebelum dan sesudah | Pindahkan pemeriksaan ke sesudah ekstrak |
| R6 | B | Penanda sah | `releases/<id>/RELEASE_MARKER` = penanda + `\n`, mode 640, tidak ada di `public/`; `apply_release_modes` tidak membuatnya terbaca "other" | Penanda dapat dibaca langsung lewat web | `stat` mode (dilewati di Windows, jalan di Linux) | Tulis ke `public/` |
| R7 | S | `deploy.yml` | Nonce dari `openssl rand -hex 16` di job deploy; hanya lewat `env`; polling `/up/release` SEBELUM `/up`; gagal = rollback; fixture `w18-no-marker.yml` dan `w18-marker-after-up.yml` tertangkap beserta pesannya | Kesehatan lolos oleh rilis lama | Fixture menyatakan baris `# Diharapkan:` | Hapus langkah polling |
| R8 | B (`HealthStepTest`) | Fungsi bash diekstrak dari YAML; `curl` palsu di PATH: (a) lama 4x lalu baru; (b) baru, lama, baru, baru, baru; (c) lama terus; (d) baru 3x | (a) dan (b) lulus hanya sesudah 3 jawaban baru berturut-turut; (c) gagal sesudah batas percobaan dan `remote_script rollback` terpanggil satu kali (ssh palsu mencatat); (d) lulus | Rilis lama lawan rilis baru | Hitung panggilan `curl`; bandingkan isi, bukan kode HTTP | Ubah syarat menjadi 1 kali cocok; bandingkan kode 200 saja |

### H: kesehatan sisi web

| No | Jenis | Data awal | Hasil konkret | Dicegah | Hindari lulus palsu | Mutasi |
|---|---|---|---|---|---|---|
| H1 | F | `useEnvironment('production')`; PHP, probe, ini semuanya OK (palsu) | `/up` 200 | - | Probe palsu terpasang, bukan dilewati | - |
| H2 | F | `ignore_args='0'` | 500; badan tanpa kata `zend`; log memuat kunci butir saja | Kebocoran HIBP di web | Paksa `app.debug=false` (bila debug menyala, galat dilempar langsung) | Hapus butir |
| H3 | F | PHP 8.3 palsu | 500 | R7 | - | - |
| H4 | F | Driver `mariadb` | 500 | Q13 | Config, bukan koneksi sungguhan | - |
| H5 | F | Isolasi `READ-COMMITTED`; varian snapshot MariaDB = 1 | 500 | ADR-0015 syarat 3 | - | - |
| H6 | F | `local`/`testing` | Listener tidak menjalankan probe (jumlah kueri 0) | Dev rusak | Hitung panggilan probe | - |
| H7 | F | Galat probe dengan pesan berisi `user@host` | 500; log TIDAK memuat `user@host` | Kebocoran pesan driver | - | Laporkan `getMessage()` |
| H8 | M | Probe sungguhan | `/up` 200 di MySQL 8.4 dan MariaDB 11.8 | - | - | Hapus init command: MariaDB merah |

**HS1-HS4** (S dan B): `/portal/masuk` ada di daftar pemeriksaan kesehatan `deploy.yml`. Di sandbox, 403 pada `/portal/masuk` memicu rollback. Penyebab lulus palsu yang harus dihindari: `curl` palsu yang menjawab 200 untuk semua alamat.

## Tugas pemilik untuk D.4a (T0, sebelum merge)

1. Buat `shared/.my.cnf` staging (mode 600) supaya cadangan sebelum migrasi benar-benar berjalan (bukti pertama `mariadb-dump` di server).
2. Setel `zend.exception_ignore_args` = On di konfigurasi PHP web staging; bukti lewat halaman uji sementara (hapus sesudahnya). Tanpa ini staging akan merah dan di-rollback sesudah D.4a dideploy.
3. Sesudah merge: deploy staging harus hijau; log memuat polling penanda dan `/portal/masuk` = 200.

## Risiko dan batas

- Bukti rollback di server nyata belum ada (tidak pernah dijalankan).
- Perilaku cache jalur PHP sekitar 2 menit adalah DUGAAN; penanda membuktikannya bila log polling menunjukkan jawaban rilis lama sebelum yang baru.
- Pemeriksaan kesehatan ketat dapat membuat `/up` merah di staging bila konfigurasi PHP web berbeda dari CLI: itu tujuannya, tetapi pastikan T0 butir 2 lebih dulu.
- Repo publik: tanpa rahasia, jalur server, nama pengguna hosting, atau IP di berkas mana pun (penjaga W10, W16, pemindai dokumen publik).
- **Risiko D.4c (ditambah 6 Desember 2026, review Opus D.4a):** pemeriksaan `/portal/masuk` di produksi dapat menjawab 403 bila CDN `hcdn` Hostinger mengakhiri TLS sebelum PHP: `PortalResponseHeaders::rejectsInsecure()` memakai `isSecure()` MENTAH (tanpa proxy tepercaya, `trustProxies('*')` dilarang oleh K4), sehingga permintaan HTTPS dari luar dapat tampak sebagai HTTP bagi PHP. Buktikan LEBIH DULU, sebelum deploy produksi pertama: halaman uji sementara yang mencetak `isset($_SERVER['HTTPS'])` dan `$_SERVER['SERVER_PORT']` (hapus sesudahnya). Bila `HTTPS` tidak terisi, `/portal/masuk` produksi tidak dapat dipakai vendor dan butuh keputusan (pemeriksa HTTPS sesudah TrustProxies, G-317) SEBELUM D.4c; staging sudah terbukti lewat deploy sebelumnya hanya untuk `/up`, `/login`, dan manifest, belum untuk `/portal/masuk`.

## Pertanyaan yang tetap terbuka (D.4b sampai D.4d)

Nama dan surel Admin pertama (P4); tanggal kedaluwarsa SSL produksi dan perpanjangannya (H2); lokasi folder docroot subdomain di hPanel (DUGAAN: `~/domains/aset.parokisaya.com/public_html`, terlihat benar di server); fitur cadangan hPanel; cadangan berkas unggahan dan salinan di luar server (12.5).
