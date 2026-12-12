# Jalur D: rencana D.4c (workflow deploy produksi dan runbook produksi)

Disusun `arsitek-opus` 11 Desember 2026, issue #343. Isi di bawah adalah laporannya.

## Keputusan pemilik (12 Desember 2026, "setuju saran")

- Q1 = A: database produksi dihapus lalu dibuat lagi di hPanel (nama boleh sama, sandi baru), sesudah dipastikan staging tidak memakainya (staging sudah memakai database sendiri sejak 10 Desember 2026).
- Q2 = B: preflight butir 15 (tingkat A): GAGAL di production bila ada akun latihan staging, aset `[CONTOH]`, atau Mitra/Donatur contoh; tabel yang belum ada = OK; detail hanya jumlah. Katalog P40-P45.
- Q3 = A: hanya HEAD `main` yang boleh dideploy ke produksi.
- Q4 = A: langkah staging disalin, dijaga penjaga paritas PW20; `deploy.yml` tidak diubah.
- Bawaan arsitek disetujui: tanpa saklar variable produksi, retensi artefak 3 hari, freshness produksi = merah, ringkasan gerbang memuat tautan run `tests`.

## Hasil uji HTTPS di domain produksi (12 Desember 2026)

Halaman uji sementara di folder domain produksi (dihapus sesudahnya, 404): PHP 8.4.28 (litespeed), `zend.exception_ignore_args` = `1`, `isset($_SERVER['HTTPS'])` = true, port 443, `HTTP_X_FORWARDED_PROTO` terisi; `http://` dialihkan 301 ke `https://`. Risiko "Portal 403 di produksi" TIDAK terbukti; tetap diperiksa lagi lewat `/portal/masuk` pada deploy pertama. Folder domain masih folder biasa berisi satu berkas bawaan hosting.

Tambahan di PR yang sama: baris ROADMAP MariaDB 12.3 (`[~]` menjadi `[x]`, PR #342), tabel Environment CLAUDE.md (MariaDB 12.3).

## Rencana D.4c (issue #343, tingkat A): workflow deploy produksi dan runbook produksi

Saya hanya membaca berkas. Tidak ada yang saya ubah, commit, picu, atau sentuh di server.

Dasar yang saya baca:
- P1-P14 (`docs/handoff/2026-12-06-jalur-d4-rencana.md`), rencana D.4b
- `.github/workflows/deploy.yml` dan `tests.yml`
- `scripts/deploy/remote.sh`
- `tests/Support/WorkflowGuard.php`, `DeployWorkflowGuardTest`, `HealthStepTest`
- `docs/deploy/runbook-staging.md` dan `env.production.example`
- `PortalResponseHeaders::rejectsInsecure()`
- ROADMAP G-355..G-364 dan §12.8

### Fakta yang menentukan bentuk rencana (TERBUKTI di kode)

1. **Staging belum membuktikan Portal untuk produksi.** `PortalResponseHeaders::rejectsInsecure()` = `app()->isProduction() && ! $request->isSecure()`. Di staging cabang ini tidak pernah aktif.
   - Jadi `/portal/masuk` 200 di staging, dan `isset($_SERVER['HTTPS'])` di domain staging, tidak membuktikan apa pun untuk domain produksi.
   - Tidak ada `forceScheme`/`trustProxies` di `app/`, `bootstrap/`, `config/`.
   - Probe HTTPS di domain produksi wajib dilakukan sebelum deploy pertama.
2. **`WorkflowGuard` terpaku ke staging.**
   - Aturan khusus staging: W1 (`workflow_run`), W4 (`IF_PARTS` staging), W5 (`Staging`), W7 (`workflow_run.head_sha`), W9 (`deploy-staging`), W17 (`current=false` = lewati hijau).
   - Aturan yang generik dan dapat dipakai ulang: W2, W3, W6, W8, W10, W11, W12, W13, W16, W18.
   - `test_w2` dan `test_w16` sudah menyapu semua `*.yml`, jadi berkas baru otomatis ikut. `test_w10` juga menyapu `docs/deploy/*`.
3. **`remote.sh` sudah siap untuk produksi.**
   - `EXPECT_ENV=production`: `.my.cnf` wajib, maksimal 600.
   - Tautan docroot yang menggantung diterima (`readlink` membandingkan teks).
   - `rollback` gagal bila `previous_release` tidak ada, jadi deploy pertama tidak bisa di-rollback.
   - Tidak ada perubahan skrip yang wajib. Satu teks kecil: pesan `shared/.env tidak ada (lihat docs/deploy/runbook-staging.md)` sebaiknya menjadi "lihat runbook deploy".
4. **Tidak ada scheduler.** `routes/console.php` hanya `inspire` dan `QUEUE_CONNECTION=sync`. Runbook produksi tanpa cron; butir "scheduler" di §12.8 cukup ditulis "tidak dipakai saat ini".
5. **Celah: retensi artefak 1 hari.** Di produksi, job `deploy` menunggu persetujuan setelah `build` selesai. Bila persetujuan lewat 1 hari, `download-artifact` gagal. W11 mengizinkan 1..3 hari.

---

## (a) Rancangan `.github/workflows/deploy-production.yml`

**Pemicu:** HANYA `workflow_dispatch`, dengan tepat satu input `sha` (`required: true`, `type: string`, tanpa `default`). Tanpa saklar variable: persetujuan reviewer `Production` adalah saklarnya (default arsitek). Mematikan darurat = Actions > Disable workflow.

**Tiga job.** `permissions: {}` di tingkat atas, `defaults.run.shell: bash`.

| Job | Isi |
|---|---|
| `gate` (10 menit, `permissions: {actions: read}`, tanpa environment, tanpa checkout) | `if: github.event_name == 'workflow_dispatch' && github.ref == 'refs/heads/main'` (AND saja). Satu langkah `id: gate`, `env: SHA: ${{ inputs.sha }}`, `REPO: ${{ github.repository }}`, `GH_TOKEN: ${{ github.token }}` (bukan `secrets.`), `GIT_TERMINAL_PROMPT: '0'`. Urutan: (1) regex 40 heksa untuk SHA dan regex REPO, SEBELUM panggilan jaringan apa pun; (2) `git ls-remote https://github.com/$REPO refs/heads/main` harus SAMA dengan SHA, bila beda maka `::error::` lalu exit 1 (pilihan Q3 = A); (3) `RUNS=$(gh api -X GET "repos/$REPO/actions/workflows/tests.yml/runs" -f head_sha="$SHA" -f event=push -f branch=main -f per_page=20) \|\| { ...; exit 1; }`; (4) program jq LITERAL di variabel `TESTS_FILTER`: saring `head_sha`, `event=="push"`, `head_branch=="main"`, `head_repository.full_name==$repo`, `path==".github/workflows/tests.yml"`, urutkan `run_number`/`run_attempt`, ambil yang `last`; hasil `none`/`pending`/konklusi. Selain `success` maka exit 1; (5) `echo "sha=$SHA" >> "$GITHUB_OUTPUT"` HANYA di baris terakhir; (6) ringkasan ke `$GITHUB_STEP_SUMMARY`: SHA dan `html_url` run tests, sebagai bahan cek manual staging oleh reviewer (P12). Output job: `sha: ${{ steps.gate.outputs.sha }}`. |
| `build` (30 menit, `contents: read`, `needs: gate`, tanpa environment/rahasia) | SALINAN langkah `build` deploy.yml, kecuali `ref:` checkout dan `HEAD_SHA` id rilis = `${{ needs.gate.outputs.sha }}`. `retention-days: 3` (bukan 1; lihat fakta 5). |
| `deploy` (45 menit, `permissions: {}`, `needs: [gate, build]`, `environment: {name: Production, url: ${{ vars.APP_URL }}}`, `concurrency: {group: deploy-production, cancel-in-progress: false}`) | Langkah PERTAMA `id: freshness`: ls-remote main dibandingkan `needs.gate.outputs.sha`, karena main bisa bergerak selama menunggu persetujuan. Cocok = `current=true`. Beda = `::error::main bergerak sejak gerbang; jalankan ulang` dan exit 1. Ini MERAH, bukan lewati hijau: produksi dijalankan manual, jadi beda harus terlihat. Langkah sesudahnya bersyarat `steps.freshness.outputs.current == 'true'`, sama dengan staging. Langkah lain SALINAN staging dengan tiga beda: (i) `remote_script` memakai `EXPECT_ENV=production`; (ii) langkah validasi = teks staging APA ADANYA, lalu ditambah pin `[[ ${DEPLOY_PATH##*/} == aset-production ]]`, `[[ $APP_URL == https://aset.parokisaya.com ]]`, dan host di `DOCROOT_PATH` sama dengan host `APP_URL`; pesan tanpa nilai; (iii) tidak ada lagi. |

**Yang dipakai ulang tanpa duplikasi berbahaya.**
- `remote.sh` dan `build-package.sh` tetap satu (P10).
- Fungsi `check_url`, `wait_for_marker`, `verify_release`, `remote`, dan `remote_script` DISALIN, lalu dipaku penjaga paritas PW20: identik byte demi byte dengan deploy.yml, kecuali satu literal `EXPECT_ENV`.
- Dengan begitu test perilaku `HealthStepTest` yang ada berlaku untuk keduanya; produksi cukup diberi uji asap ekstraksi.
- deploy.yml tidak disentuh, jadi risiko ke staging nol.

**Deploy pertama dan rollback.**
- `prepare` lolos dengan tautan docroot yang menggantung.
- Bila kesehatan gagal, `rollback` berhenti dengan "tidak ada rilis sebelumnya". Job merah dengan pesan "rollback gagal", dan `current` tetap menunjuk rilis baru. Pemulihannya manual (runbook bagian 11).
- Deploy berikutnya: rollback otomatis kode saja, skema tidak mundur.
- Turun versi lewat deploy tidak mungkin karena hanya HEAD main yang boleh. Turun versi hanya lewat `remote.sh rollback` manual.

---

## (b) Isi `docs/deploy/runbook-production.md`

Placeholder `<HOME>`, `<NAMA_DB>`, `<PENGGUNA>`; tanpa angka bertitik empat (W10). Penjelasan G-359, R2, dan 2b cukup dirujuk ke runbook staging, tetapi setiap perintah yang memakai jalur produksi ditulis lengkap di runbook ini.

| Bagian | Isi | Pelaku |
|---|---|---|
| 0 | Repo publik; kapan produksi boleh berisi data nyata (P3); tanpa cron atau antrean; larangan ringkas | sesi |
| 1 hPanel | Domain `aset.parokisaya.com`: PHP web 8.4, `zend.exception_ignore_args = On` (setelan PER DOMAIN, tidak mewarisi staging), SSL aktif dan tanggal kedaluwarsa dicatat (1 Maret 2027; tandai pengecekan perpanjangan di Februari 2027, H2) | pemilik |
| 2 Database (Q1) | (a) Pastikan staging TIDAK memakai DB lama: `grep '^DB_DATABASE=' ~/apps/aset-staging/shared/.env`, bandingkan dengan nama di hPanel; bila SAMA, BERHENTI. (b) Saran: buat DB dan pengguna BARU dengan sandi baru lewat hPanel, baru hapus DB lama. Kredensial lama pernah dipakai staging, dan DB lama memuat akun latihan bersandi lemah (R8). (c) Cadangan: Q1 = B (drop tabel) didahului dump ke `~/apps/aset-production/backups/sebelum-kosongkan-*.sql.gz`, izin 600 | pemilik |
| 3 Probe SEBELUM docroot diubah | Berkas sementara di `public_html` asli (folder biasa) yang hanya mencetak `PHP_VERSION`, `php_sapi_name()`, `ini_get('zend.exception_ignore_args')`, `isset($_SERVER['HTTPS'])`, `$_SERVER['SERVER_PORT']`, `isset($_SERVER['HTTP_X_FORWARDED_PROTO'])`. Buka lewat `https://aset.parokisaya.com/...`, catat, HAPUS, pastikan 404. Syarat lanjut: 8.4.x, nilai benar, `HTTPS` terisi. Bila `HTTPS` kosong: BERHENTI. Ini penghalang D.4d dan butuh keputusan G-317 (pemeriksa HTTPS sesudah TrustProxies), bukan perbaikan di runbook. Juga `curl -sI http://aset.parokisaya.com/` harus mengalihkan ke https | pemilik |
| 4 Server | `mkdir -p ~/apps/aset-production/{shared,incoming,releases,backups}`; `chmod 711 ~/apps ~/apps/aset-production`; `.env` 600 dari `env.production.example`; `APP_KEY` BARU dari biner 8.4 (jangan menyalin milik staging); `.my.cnf` 600 dengan `read -r -s` (WAJIB di produksi). Uji manual `.my.cnf`: `mariadb-dump --defaults-extra-file=... --no-data --no-tablespaces <NAMA_DB> \| head -3` dan `mariadb --defaults-extra-file=... -N -e "select count(*) from information_schema.tables where table_schema='<NAMA_DB>'"` harus `0`. Uji ini dulu karena galat dump yang muncul di log Actions publik bisa membuka nama pengguna basis data | pemilik |
| 5 Docroot | `mv public_html public_html.hostinger-asli`; uji tautan dengan folder uji 755/644 (`/`, `/v.php`, `/uji.css` tampil; `namei -l`); tautan menggantung `ln -sfn "$HOME/apps/aset-production/current/public" public_html`; `readlink` harus sama huruf per huruf dengan secret `DEPLOY_PATH` + `/current/public`. Larangan `rm -rf public_html/` | pemilik |
| 6 Kunci SSH | `ssh-keygen -t ed25519 -C deploy-production -f ~/.ssh/deploy_production -N ""` (P7); kunci publik ke hPanel; `known_hosts` boleh baris yang sama dengan staging (host sama) tetapi sidik jarinya dicocokkan ulang | pemilik |
| 7 GitHub | Environment `Production`: Required reviewers = pemilik. "Prevent self-review" MATI, karena pemilik memicu dan menyetujui sendiri; kalau menyala, persetujuan mustahil. Deployment branches hanya `main`. Secrets: `SSH_HOST`, `SSH_PORT`, `SSH_USER`, `SSH_PRIVATE_KEY` (kunci produksi), `SSH_KNOWN_HOSTS`, `DEPLOY_PATH`, `DOCROOT_PATH`. Variables: `APP_URL=https://aset.parokisaya.com`, `PHP_BIN`. Daftar periksa: TIDAK ADA secret tingkat repo bernama sama | pemilik |
| 8 Deploy pertama | Prasyarat: run `deploy-staging` untuk HEAD main hijau (P12, manual), dan bagian 1-7 tercentang. Actions > `deploy-production` > Run workflow di `main` dengan `sha` = SHA lengkap HEAD main. Baca ringkasan gerbang, setujui dalam 3 hari. Log harus memuat: preflight semua `OK` (10-14 tanpa PERINGATAN), baris cadangan `backups/<id>.sql.gz`, migrasi, "penanda rilis cocok (3 dari 3 …)", dan lima halaman 200 | pemilik |
| 9 Sesudah deploy pertama | `cd ~/apps/aset-production/current && "$PHP_BIN" artisan db:seed --force`, lalu tinker yang harus mencetak 3 / 7 / 58 / 183 DAN `Partner::withTrashed()->count()` = 0, `Donor::withTrashed()->count()` = 0 (P2). Daftar periksa: noindex (header dan `robots.txt` `Disallow: /`, P5), `/up/release`, izin G-359 (jalur produksi), `/storage/` bukan daftar isi, `/portal/masuk` 200 | pemilik |
| 10 Admin pertama (D.4d, P4) | `read -r -s` lalu `printf '%s\n' "$PW" \| "$PHP_BIN" artisan users:bootstrap-admin --email=<email> --name='<Nama>' --password-stdin`, lalu `unset PW`. Masuk sekali, wajib ganti sandi. Uji penolakan tanpa stdin TIDAK diulang di produksi (sudah terbukti di staging) | pemilik |
| 11 Gagal dan rollback | Deploy pertama gagal: baca log dan `shared/storage/logs`, perbaiki lewat repo, dispatch ulang; ATAU kembalikan halaman bawaan (`unlink public_html && mv public_html.hostinger-asli public_html`), lalu ulangi bagian 5 sebelum dispatch. Deploy berikutnya: rollback manual atomik (`ln -sfn` + `mv -Tf`). Pemulihan DB dari `backups/` dengan klien MariaDB (belum diuji, 12.5) | pemilik |
| 12 Larangan | `migrate:fresh`, `db:wipe`, `demo:seed`, `users:staging-accounts`, `DevUserSeeder`, `INVENTORY_DEMO_ACCOUNTS=true`, menyalin `.env` atau `APP_KEY` staging, `php` polos, `.user.ini`/`.htaccess` di docroot, kunci staging di environment Production | sesi |
| 13 Risiko | Lihat bagian (d) | sesi |

**Tugas sesi di PR yang sama:**
- workflow, `ProductionWorkflowGuard`, test, dan fixture;
- runbook;
- ROADMAP: baris D.4c, G-365, dan pelurusan §12.8 "workflow yang sama" (P10);
- CLAUDE.md: butir deploy produksi;
- bukti `docs/handoff/2026-12-1x-jalur-d4c-bukti.md`;
- opsional: teks pesan `remote.sh`.

---

## (c) Katalog test

Jenis: **S** = statis, **B** = sandbox bash (`DeploySandbox`, bash sungguhan, alat palsu di PATH), **D** = dokumen. Kelas baru `tests/Support/ProductionWorkflowGuard.php` memanggil fungsi generik `WorkflowGuard` dan menambah aturannya sendiri. Kelas test baru `ProductionWorkflowGuardTest`. Fixture salah di `tests/Fixtures/Workflows/production-invalid/pwNN-*.yml`, masing-masing dengan baris `# Diharapkan:` (pola yang sama dengan W). Test fixture W yang ada tidak berubah. Setiap test dibuktikan merah lewat mutasi lokal dan dicatat di bukti.

| No | J | Data awal | Hasil konkret | Dicegah | Hindari lulus palsu | Mutasi merah |
|---|---|---|---|---|---|---|
| PW0 | S | Berkas sungguhan | `array_keys(jobs) === ['gate','build','deploy']`; semua PW lulus | Berkas salah urai | Asersi kunci persis, bukan `assertNotEmpty` | Ganti nama job |
| PW1 | S | `pw01-push.yml`, `pw01-workflow-run.yml`, `pw01-sha-default.yml`, `pw01-extra-input.yml` | `on` == {workflow_dispatch}; input persis {sha: required true, type string, tanpa default} | Deploy otomatis ke produksi; SHA bawaan | Bandingkan kunci input persis | Tambah `push:` |
| PW2 | S | `test_w2` lama | Daftar berkas yang disapu memuat `deploy-production.yml` | Action tak terpaku | Asersi nama berkas ada di glob | Ganti satu `uses` ke `@v4` |
| PW3 | S | `pw03-gate-contents.yml`, `pw03-write.yml` | Atas `{}`; gate persis {actions: read}; build persis {contents: read}; deploy `{}` | Token gerbang terlalu luas | Bandingkan larik persis | Tambah `contents: read` di gate |
| PW4 | S | `pw04-or.yml`, `pw04-no-ref.yml`, `pw04-deploy-always.yml` | `if` gate memuat event dan `refs/heads/main` tanpa `\|\|`; build `needs: gate`; deploy `needs` = [gate, build]; tanpa `always()`/`cancelled()` di `if` job | Dispatch dari cabang lain | — | Hapus syarat ref |
| PW5 | S | `pw05-staging-env.yml`, `pw05-secret-in-gate.yml`, `pw05-env-on-build.yml` | Environment HANYA pada deploy, persis `Production`; `secrets.` tidak ada di gate/build; `github.token` hanya di env `GH_TOKEN` langkah gate | Rahasia produksi ke job tanpa persetujuan | Peka huruf (`production` kecil ditolak) | `environment: production` |
| PW6 | S | `pw06-input-in-run.yml` (`${{ inputs.sha }}` di `run`) | W6 = [] untuk berkas asli; fixture tertangkap | Injeksi lewat input | — | Pindahkan input ke `run` |
| PW7 | S | `pw07-checkout-input.yml`, `pw07-checkout-in-gate.yml` | Checkout HANYA di build, `ref == '${{ needs.gate.outputs.sha }}'`, `persist-credentials: false` | Membangun SHA yang belum digerbang | — | `ref: ${{ inputs.sha }}` |
| PW8 | S | — | W8 = [] | SSH longgar | — | `accept-new` |
| PW9 | S | `pw09-staging-group.yml`, `pw09-cancel.yml` | group `deploy-production`, cancel false | Migrasi produksi terpotong | — | group `deploy-staging` |
| PW10 | S | `test_w10` lama | Daftar yang dipindai memuat `deploy-production.yml` dan `runbook-production.md` | Rahasia di berkas baru | Asersi nama ada | Sisipkan `u`+9 angka |
| PW11 | S | — | W11 = []; retention persis 3 | Artefak kedaluwarsa saat menunggu persetujuan | — | `retention-days: 1` |
| PW12 | S | `pw12-echo-path.yml` | W12 = [] | Jalur bocor ke log | — | `echo "$DEPLOY_PATH"` |
| PW13 | S | `pw13-no-pin.yml`, `pw13-staging-url.yml`, `pw13-pin-after-ssh.yml` | W13 = []; langkah validasi memuat `aset-production`, literal `https://aset.parokisaya.com`, dan pemeriksaan host docroot, semuanya SEBELUM langkah ssh/scp pertama | Secret staging tertempel di Production; health mengecek host yang salah | Cocokkan literal utuh (`staging-aset.parokisaya.com` memuat `aset.parokisaya.com` sebagai potongan) | Hapus pin nama |
| PW14 | S | `pw14-tests-swallowed.yml`, `pw14-no-head-check.yml`, `pw14-wrong-workflow.yml` | Langkah gate: regex SHA sebelum `git`/`gh` pertama; ls-remote `refs/heads/main`; jalur API `actions/workflows/tests.yml/runs`; sesudah `\|\|` pada baris `git ls-remote`/`gh api` hanya blok `{ ...; exit 1; }` (logika W17b dipakai ulang); `TESTS_FILTER` literal ada | Gerbang yang menelan galat | — | `\|\| true` sesudah `gh api` |
| PW15 | S | `pw15-input-in-deploy.yml` | `inputs.`/`github.event.inputs` HANYA di env langkah gate; build dan deploy hanya membaca `needs.gate.outputs.sha`; `sha=$SHA` ditulis ke `GITHUB_OUTPUT` di baris terakhir skrip | Pemeriksaan dilewati lewat input mentah | Posisi baris, bukan hanya keberadaan | Pakai `inputs.sha` di freshness |
| PW16 | S | `pw16-switch.yml` (`vars.STAGING_DEPLOY_ENABLED`) | W16 = []; vars yang dipakai ⊆ {APP_URL, PHP_BIN} | Saklar staging mengendalikan produksi | — | Tambah `vars.STAGING_DEPLOY_ENABLED` |
| PW17 | S | `pw17-skip-green.yml` (`current=false` + exit 0), `pw17-not-first.yml`, `pw17-or.yml` | Freshness langkah pertama deploy; HEAD_SHA = `needs.gate.outputs.sha`; teks tanpa `current=false`; beda berakhir `exit 1`; langkah lain bersyarat output tanpa OR | Deploy SHA lama sesudah main bergerak | — | Salin freshness staging apa adanya |
| PW18 | S | — | W18 = [] | Kesehatan lemah | — | Hapus `/portal/masuk` |
| PW19 | S (silang) | Kedua berkas | `EXPECT_ENV=production` muncul TEPAT sekali di produksi dan tidak ada `EXPECT_ENV=staging`; kebalikannya di deploy.yml | Preflight untuk lingkungan salah | Hitung kemunculan | Tukar nilai di deploy.yml |
| PW20 | S (paritas) | Kedua berkas | (a) Langkah build identik sesudah `needs.gate.outputs.sha` dinormalkan ke `github.event.workflow_run.head_sha` dan `retention-days` diabaikan; (b) `run` langkah health identik sesudah SATU penggantian `EXPECT_ENV`; (c) langkah Download/Checksum/Configure SSH/Remote cleanup/Remove key identik; (d) `run` validasi produksi diawali teks staging persis; (e) `timeout-minutes` deploy sama | Penyimpangan diam-diam antara staging dan produksi | Pakai teks hasil YAML, bukan regex longgar; asersi jumlah penggantian = 1 | Ubah jeda `wait_for_marker` produksi menjadi 5 |
| PW21 | S (silang) | Semua workflow | `Production` dan `deploy-production` hanya ada di `deploy-production.yml`; deploy.yml dan tests.yml tanpa `https://aset.parokisaya.com` dan `aset-production`; tests.yml tanpa `environment` | Workflow PR menyentuh environment produksi | Batas kata untuk host | Tambah `environment: Production` ke tests.yml |
| PW22 | S | Semua fixture `production-invalid` | Setiap fixture tertangkap aturannya dengan potongan `# Diharapkan:` (≥ 8 karakter); setiap PW punya ≥ 1 fixture | Penjaga tidak bertaring | Fixture memuat SATU kesalahan saja (kontrol: fixture tidak melanggar aturan lain yang tidak terkait) | Kosongkan isi satu aturan |
| PB1 | B (butuh `jq`; dilewati bila tidak ada, wajib jalan di CI ubuntu) | `TESTS_FILTER` DIEKSTRAK dari workflow, dijalankan `jq` sungguhan atas JSON buatan | success terbaru → `success`; success lama + failure terbaru → `failure`; hanya `pull_request` → `none`; SHA lain → `none`; repo fork → `none`; `path` deploy.yml → `none`; `head_branch` lain → `none`; `in_progress` → `pending` | Gerbang lolos oleh run yang salah | Jalankan program jq dari berkas, bukan salinan; tiap kasus mengubah satu medan | Hapus syarat `event` atau `path` |
| PB2 | B | Skrip langkah gate dengan `git` dan `gh` palsu (gh mengembalikan JSON MENTAH) | (a) SHA salah bentuk → exit 1, nol panggilan git/gh; (b) ls-remote gagal → exit 1; (c) main ≠ SHA → exit 1, nol panggilan gh; (d) gh gagal → exit 1; (e) `none`/`pending`/`failure` → exit 1; (f) semua baik → exit 0 dan `GITHUB_OUTPUT` persis `sha=<40>`; pada (a)-(e) `GITHUB_OUTPUT` kosong | Output sha terisi sebelum lolos | gh palsu tidak memfilter, filter dijalankan jq sungguhan | Tulis `sha=` di awal skrip |
| PB3 | B | Freshness produksi dengan `git` palsu | Cocok → `current=true`, exit 0; beda → exit 1 tanpa `current=`; ls-remote gagal → exit 1; SHA salah bentuk → exit 1 tanpa panggilan git | Deploy sesudah main bergerak | Pola `FreshnessStepTest` | `exit 0` saat beda |
| PB4 | B | Langkah health produksi | `bash -n` seluruh langkah lulus; fungsi terekstrak; alur sukses (penanda baru 3x lalu 4 halaman, 0 rollback) dan satu halaman 503 (1 rollback, exit 1) | Ekstraksi atau paritas hanya di atas kertas | curl palsu dari `HealthStepTest` (200 untuk semua kecuali yang disetel) | Rusak sintaks satu baris |
| PB5 | B | `remote` + `remote_script` produksi yang diekstrak, dengan `ssh` palsu pencatat argumen | Argumen jauh memuat `EXPECT_ENV=production`, `RELEASE_MARKER=<32>`, `bash <DEPLOY_PATH>/incoming/remote.sh prepare <id>` (hasil `%q`); test yang sama atas deploy.yml memuat `EXPECT_ENV=staging` | Salah lingkungan di baris perintah sungguhan | Periksa argumen ssh, bukan teks YAML | Ubah urutan argumen `env` |
| PB6 | B | Langkah validasi produksi dengan env campuran | Jalur `aset-staging`, docroot `staging-aset...`, APP_URL staging → masing-masing exit 1; benar → exit 0; baris `::add-mask::` tercetak sebelum pemeriksaan; keluaran tidak memuat nilai jalur | Secret tertukar | Nilai uji memakai pengguna palsu tanpa pola `u`+9 angka | Pindahkan mask sesudah regex |
| PD1 | D | Blok kode bash di `runbook-production.md` | Tidak memuat `migrate:fresh`, `db:wipe`, `demo:seed`, `users:staging-accounts`, `DevUserSeeder`, `--password=`, `php artisan` polos; `aset-staging` hanya muncul di baris `grep` (pemeriksaan nama DB); setiap `bootstrap-admin` memakai `--password-stdin` | Salin-tempel perintah staging yang berbahaya | Hanya blok kode yang diperiksa (prosa Larangan boleh menyebutnya); asersi ≥ 5 blok terbaca | Sisipkan `"$PHP_BIN" artisan demo:seed` |
| PD2 | D | `test_w10d` lama | Runbook baru ikut dipindai | Jalur HOME nyata di dokumen | — | `/home/<PENGGUNA>/...` |

Regresi yang wajib tetap hijau: seluruh `DeployWorkflowGuardTest` (W tidak diubah), `HealthStepTest`, `FreshnessStepTest`, `RemoteDeployScriptTest`, `ReleaseModesScriptTest`, `BuildPackageScriptTest`, shellcheck. Tidak ada test grup `mysql` baru, kecuali bila Q2 = B dipilih.

**Bila Q2 = B** (butir preflight 15), test tambahan P40-P45 (F, pola `ProductionPreflightTest`):
- production dengan akun latihan atau aset ber-`[CONTOH]` atau Mitra/Donatur contoh → `failed=['15']`, detail hanya jumlah;
- tabel tidak ada (sebelum migrasi pertama) → `OK`;
- staging → butir tidak berlaku;
- keluaran tanpa surel atau nama.

---

## (d) Risiko

1. **HTTPS di belakang CDN (penghalang potensial).** Bila PHP tidak melihat `HTTPS`, `/portal/masuk` produksi 403, health gagal, dan pada deploy pertama job merah tanpa rollback. Probe di bagian 3 wajib lebih dulu. Bila negatif, keputusan G-317 dibutuhkan; D.4c sendiri tetap boleh di-merge karena workflow hanya jalan lewat dispatch.
2. **Deploy pertama tanpa rollback.** Domain menampilkan 500 atau halaman galat sampai diperbaiki. Tidak ada pengguna, dan noindex tetap berlaku. Pemulihan lewat bagian 11.
3. **Artefak dibangun dua kali** (staging dan produksi dari SHA sama, berkas lock sama). Paket yang diuji di staging tidak byte-identik dengan yang dideploy ke produksi. Diterima; mengambil artefak lintas workflow menambah izin dan kerumitan.
4. **Persetujuan lewat 3 hari** membuat artefak kedaluwarsa dan job merah; dispatch ulang. **main bergerak** selama menunggu: merah (sengaja).
5. **R1 / P7: satu pengguna Unix.** Kunci staging dapat membaca `.env`, `.my.cnf`, dan `backups/` produksi. Begitu ada data nyata (P3), ini menjadi risiko data pribadi. Wajib diputuskan sebelum Gate Fase 12.
6. **Perpanjangan SSL lewat docroot bertautan belum terbukti (H2).** Sertifikat berlaku sampai 1 Maret 2027.
7. **Log Actions publik produksi** memuat keluaran preflight (versi PHP/MariaDB, sumber data) dan nama migrasi. Itu pengungkapan informasi kecil, setara staging. Galat `mariadb-dump` bisa membuka nama pengguna DB, jadi `.my.cnf` diuji manual lebih dulu.
8. **Salah DB di `.env` produksi** (menunjuk DB staging) membuat produksi berjalan di atas data dan akun latihan staging. Runbook menangkapnya secara manual; Q2 = B menangkapnya otomatis.
9. **Server MariaDB bersama.** Kenaikan versi (G-364) mengenai keduanya; staging biasanya merah lebih dulu, jadi menjadi peringatan dini.
10. **Kuota disk dan inode** (R10) menjadi dua kali lipat: 5 rilis staging + 5 produksi + cadangan.
11. **Cache jalur PHP (R2)** di domain produksi belum diamati. Ambang 30 percobaan sama dengan staging.

**Bentrok dokumen:** tidak ada yang menghentikan pekerjaan. Yang wajib disinkronkan di PR ini:
- ROADMAP §12.8 masih berbunyi "memakai skrip dan workflow yang sama dengan staging" (P10 memerintahkan pelurusan);
- CLAUDE.md tabel Environment menulis "MariaDB 11.8.x" padahal G-364 / ADR-0015 yang diamandemen menyebut 12.3.

**Dokumen tidak menjawab:**
- apakah produksi hanya boleh HEAD main (Q3);
- cara mengosongkan DB (Q1);
- setelan "Prevent self-review";
- retensi artefak produksi (saya pakai 3 hari sebagai default arsitek).

---

## (e) Pertanyaan untuk pemilik

| No | Pertanyaan | Pilihan (untung / rugi) | Saran |
|---|---|---|---|
| Q1 | Cara mengosongkan DB produksi yang berisi data bekas staging | A: hapus DB lama dan buat DB + pengguna baru di hPanel (pasti kosong, kredensial lama yang pernah dipakai staging gugur / nama DB berganti). B: dump lalu `DROP TABLE` semua lewat SSH (nama tetap / kredensial lama tetap hidup, rawan salah DB). C: phpMyAdmin (mudah / paling rawan salah pilih DB) | **A**, didahului pemeriksaan bahwa staging tidak memakai DB itu |
| Q2 | Penjaga otomatis "tidak ada jejak data contoh di produksi" | A: hanya runbook (tanpa kode / bergantung ketelitian). B: preflight butir 15, GAGAL di production bila ada akun latihan staging, aset `[CONTOH]`, atau Mitra/Donatur contoh; tabel yang belum ada = OK (menangkap juga `.env` yang menunjuk DB staging / menambah kode tingkat A ke D.4c). C: tunda ke Fase 12 | **B**. Akibat kebobolan sangat mahal: akun bersandi lemah yang sudah dipublikasikan aktif di produksi |
| Q3 | SHA mana yang boleh dideploy ke produksi | A: hanya HEAD main; input `sha` wajib sama dengan HEAD dan dicek ulang sesudah persetujuan (selaras P12, sebab staging selalu men-deploy HEAD; tidak ada turun versi tak sengaja / main yang bergerak memaksa dispatch ulang). B: SHA apa pun di main yang tests-nya hijau (fleksibel / bisa turun versi diam-diam, kecocokan dengan staging tidak terjamin) | **A** |
| Q4 | Cara memakai ulang langkah staging | A: salin + penjaga paritas PW20 (deploy.yml tidak disentuh / dua salinan teks). B: pindahkan fungsi health ke `scripts/deploy/verify.sh` dan pakai di keduanya (satu sumber / mengubah staging, W18, HealthStepTest; tingkat A ke staging). C: reusable workflow (`workflow_call`) (satu sumber / environment dan rahasia lintas panggilan lebih rumit, W1 berubah) | **A** |

Default arsitek yang cukup dikonfirmasi:
- tanpa saklar variable produksi;
- retensi artefak 3 hari;
- freshness produksi = merah, bukan lewati;
- ringkasan gerbang memuat tautan run tests sebagai bahan cek manual staging.

---

**Berkas yang relevan:**
- .github\workflows\deploy.yml
- .github\workflows\tests.yml
- scripts\deploy\remote.sh
- tests\Support\WorkflowGuard.php
- tests\Feature\Deploy\DeployWorkflowGuardTest.php
- tests\Feature\Deploy\HealthStepTest.php
- tests\Feature\Deploy\FreshnessStepTest.php
- docs\deploy\runbook-staging.md
- docs\deploy\env.production.example
- app\Http\Middleware\Portal\PortalResponseHeaders.php (baris 53-56)
- docs\ROADMAP.md (§12.8 sekitar baris 1542-1553, G-362..G-364 sekitar baris 2442-2444)
- docs\handoff\2026-12-06-jalur-d4-rencana.md
