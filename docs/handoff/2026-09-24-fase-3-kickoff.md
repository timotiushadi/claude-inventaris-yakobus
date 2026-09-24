# Handoff — Kickoff Fase 3 (Master Data Foundation)

Tanggal: 24 September 2026
Untuk: sesi Claude terpisah yang menjalankan Fase 3, checkpoint 3.0 sampai 3.10.
Rencana resmi: `docs/ROADMAP.md` §20A (tabel checkpoint + keputusan K-1 s/d K-8). Dokumen ini melengkapi §20A dengan hal yang tidak muat di sana: temuan Figma, konflik dokumen, batasan lingkungan, dan alur git.

## 1. Posisi repo saat handoff ditulis

- `main` di commit `f002a13` (merge PR #69, checkpoint 2.14). Fase 2 tertutup penuh; seluruh issue/PR Fase 2 closed.
- **Belum di-commit** di working tree `main`: `docs/ROADMAP.md` (§20A baru, pointer Current next action, pelacak §24, catatan di §8) dan berkas handoff ini. **Commit keduanya sebagai commit pertama di branch checkpoint 3.0**, bukan langsung ke `main`.
- Untracked yang **bukan** milik proyek dan jangan di-`git add`: `.claude/settings.local.json`, `Claude outputs/`.
- Baseline test: `php artisan test` 148 (146 lolos, 2 skip berdokumen sejak 2.2); `npm run test` (vitest) 10 lolos.

## 2. Keputusan pemilik proyek (ringkas + akibat teknis)

Teks keputusannya ada di ROADMAP §20A. Akibat teknis yang perlu diingat:

| No | Keputusan | Akibat teknis |
| -- | --------- | ------------- |
| K-1 | Kode ikut dokumen; Figma dirapikan per checkpoint sebelum layarnya dikerjakan | Tiap checkpoint yang punya layar: langkah pertama merapikan frame Figma terkait (skill `figma-use` wajib dimuat sebelum `use_figma`), baru coding |
| K-2 | Angka/fitur bergantung aset pakai provider fixture | Ikuti ADR-0004 persis seperti `DashboardDataProvider`/`TaskProvider`: interface + `Fixture...Provider` + env var **terpisah** (mis. `ASSET_USAGE_DATA_SOURCE`) + resolver fail closed di `AppServiceProvider` + banner "data pengembangan". Env var baru wajib masuk `.env.example`, `phpunit.xml`, **dan** `.env` Windows (gitignored — tambahkan manual) |
| K-3 | `master_work_types`: tabel + seed, tanpa layar | Catat di `CONTEXT_VALIDATION_CONFLICTS.md` sebagai konflik tertutup (Roadmap/skema menyebut, Blueprint tidak punya layar) |
| K-4 | Kata sandi sementara oleh Admin, wajib ganti saat masuk pertama | Kolom baru di `users` (mis. `must_change_password`) = migration baru atas tabel Fase 2 + middleware pengalih ke Ubah Kata Sandi. **Tulis keputusannya ke PRD-10** (PRD tidak mengatur) sebelum coding |
| K-5 | QR ruangan dibuat di 3.7, paket QR disetujui | Tautan QR harus stabil (mis. rute berbasis id ruangan) karena halaman tujuannya (Halaman QR Ruangan, Grup D) baru lahir nanti. Lihat §5 soal cara memasang paket |
| K-6 | Pengguna & Akses tetap di akhir (3.8) | — |
| K-7 | Seed usulan dari dokumen, tandai perlu konfirmasi; Jenis Barang kosong | Sumber seed: PRD-01 (14 induk/25 sub, kode Lokasi Utama), PRD-02 (8 status + matriks penanda), PRD-08 (umur ekonomis & Kelompok Pajak per kategori, I=4/II=8/III=16/IV=20 tahun), PRD-12 (daftar action item lapangan). Satuan, Divisi SY/AG, Alasan Pemindahan, kata kunci: usulan, beri komentar "perlu konfirmasi lapangan" di seeder |
| K-8 | Satu tabel `shared_master_audit_logs` | Perbarui `database-schema.md` §9 (isu D-05 dari "ditunda" ke "diputuskan"). Riwayat isi (BR-181) tetap kebutuhan terpisah |

Asumsi berlaku: "Hapus" di tabel master = dibuang (`deleted_at`), ditolak bila masih dipakai; nonaktif = saklar terpisah.

## 3. Temuan Figma vs dokumen (dirapikan per checkpoint, K-1)

Berkas: `https://www.figma.com/design/imqvNls3MUlzaPLksTmrua`. `get_metadata` tanpa `nodeId` hanya menampilkan halaman yang sedang termuat — panggil id halaman langsung:

| Halaman | Page id | Frame penting |
| ------- | ------- | ------------- |
| 1 · Design System | `0:1` | Penanda Status `5:10`, Kondisi Transaksi `7:29`, Pita Draft `9:159`, Indikator Tenant `14:35` |
| 2 · Kerangka + Grup A, B, M | `4:2` | M01 `47:29`, M02 `47:62`, M03 `48:29`, M04 `48:54`, M05 `49:29`, M01 kosong `50:48`, M04 terkunci `50:60` |
| 3 · Grup L — Master Data | `4:3` | L01 `85:7` (baris dipilih `85:51`, kosong `61:412`), L02 `73:7`, L03 `75:7`, L04 `76:7`, L05 `87:7`, L06 `87:43`, L07 `87:75` (disabled `80:49`), L08 `87:125`, L09 `87:153`, L10 `87:188`, L11 `87:220`, L12 `87:254`, L13 `87:276`, L14 `87:303`, L15 `87:332` |
| 6 · Grup E — Lokasi & Ruangan | `113:7` | E01 `113:9`, E02 `113:42`, E03 tab Karakteristik/Aset/QR/Riwayat `113:91`/`113:134`/`113:176`/`113:207`, E04 `113:246`, E05 `113:283`, E06 `113:310`, E07 `113:326` |

| # | Hal | Dokumen (dipakai) | Figma sekarang | Checkpoint |
| - | --- | ----------------- | -------------- | ---------- |
| 1 | Kode Lokasi Utama | 2 digit kelipatan 10: 10 Sekretariat, 20 Balai Paroki, 30 Gereja, 40 Pastoran, 50 Outdoor (SY), 60 Menganti (AG), 70 Kapel John Paul II (JP), 99 Tidak Diketahui | E01: 01/02/03; L15: 010/020; nama contoh lain | 3.6 |
| 2 | Nomor ruangan | `[TENANT]-[LOKASI]-[SUB]`, mis. `SY-30-10` | E02/E03: `R-014`; E04: `SY-01-30` | 3.6 |
| 3 | Kode sub-kategori | Hanya Kategori Induk punya kode 3 digit | L01: sub-kategori `011` | 3.3 |
| 4 | Kolom satuan/wajib foto/umur ekonomis | Di L1 dan L2, L3 mewarisi | L01: nilai di baris Jenis Barang; kolom Kelompok Pajak, Penanda Review, Perlu Jadwal Maintenance tidak tampil | 3.3 |
| 5 | Status Rusak Berat | dihitung ✓, wajib diaudit ✓, mengunci transaksi – | L07: dihitung Tidak, mengunci Ya | 3.2 |
| 6 | Contoh status tambahan | Dipinjamkan = kondisi transaksi, bukan status | L07: "Dipinjam Keluar Gereja" sebagai status | 3.2 |
| 7 | Penanda Review Kelompok Pajak | Per kategori (`tax_group_reviewed`) | L12: per kelompok pajak | 3.2 |
| 8 | Form Sub-kategori | Seluruh kolom L1 kecuali kode + panel nilai efektif | L03: hanya Satuan | 3.3 |
| 9 | Custom field | Ada pratinjau bentuk form aset; tipe data belum dienumerasi dokumen | L05: tanpa pratinjau | 3.3 (tanyakan daftar tipe data) |
| 10 | Form Ruangan | Ada foto | E04: tanpa foto | 3.6 |
| 11 | Ruangan "Tidak Diketahui" | Peringatan bila masih berisi aset | E02: tanpa peringatan, ditandai Nonaktif | 3.6 |
| 12 | Gaya | Pola tabel baku Grup L (cari, centang + pilih semua, urut per kolom, bar "N dipilih — Hapus"); teks layar untuk pengguna | Grup E dan M belum ikut pola; memuat catatan pengembang berkode aturan ("ℹ ... (BR-58)") | 3.6-3.8 |
| 13 | Form tambah master sederhana | Hanya "tombol Tambah" | Tidak digambar | 3.2/3.4 — usulkan dialog |
| 14 | Kolom Mitra | Nama, peran, kategori pengerjaan, rekening, PIC, alamat | L09: rekening & alamat tidak tampil | 3.5 |
| 15 | Kata sandi di Form Pengguna | K-4: kata sandi sementara | M02: tidak ada kolom kata sandi | 3.8 |

## 4. Fitur yang bergantung data aset (K-2 — lewat provider fixture)

Jumlah aset per simpul kategori / per status / per ruangan / per lokasi; jumlah pemakaian satuan; tab Daftar Aset dan tombol Mulai Audit di Detail Ruangan (Mulai Audit juga bergantung periode audit Grup I — graceful-degrade); kunci kode kategori setelah dipakai nomor aset; saringan donatur Kapel/Stasi (BR-151); penolakan buang karena dipakai aset. Pemakaian antar-master (mis. satuan dipakai kategori) diperiksa sungguhan karena datanya ada di Fase 3.

## 5. Batasan lingkungan (wajib dibaca)

- **Dua mesin.** `device_bash` = VM jembatan ke Windows (folder repo ter-mount di `$HOME/mnt/claude-inventory-yakobus`, **Node saja, tanpa PHP**). Container agent = PHP 8.4 + Node 22, tempat rantai pemeriksaan dijalankan. Repo git hidup di Windows; container hanya salinan kerja.
- **Jangan jalankan `npm run build`/`vp build`/`vp check` atau `rm` direktori Wayfinder (`resources/js/routes|actions|wayfinder`) lewat `device_bash`** — tanpa PHP, Wayfinder tidak bisa dibangkitkan ulang dan dev environment Windows rusak. Build/check hanya di container.
- **Menyalin repo ke container:** `tar` sumber + `vendor/` + `public/build/manifest.json` + `node_modules/.cache/laravel-vite-plugin/fonts/` dari Windows, stage, ekstrak. `composer install` di container gagal (proxy memutus `api.github.com`). Hasil kerja kembali ke Windows lewat `device_commit_files` (tulis ke `/mnt/user-data/outputs/...` dulu).
- **Paket QR (K-5).** `composer require` di container kemungkinan gagal karena alasan yang sama. Pilihan: (a) pemilik proyek menjalankan `composer require <paket>` di Windows lalu `vendor/` disalin ulang, atau (b) paket npm pembuat QR di sisi klien (registry npm terjangkau). Putuskan bersama pemilik proyek di awal 3.7.
- **MySQL tidak tersedia di container** (paket apt `mysql-server-8.0` 404). Test tetap SQLite in-memory. `php artisan migrate:fresh --seed` terhadap MySQL wajib dijalankan pemilik proyek di Windows — pertama kali di 3.0, lalu di setiap checkpoint yang menambah migration.
- `vendor/bin/pint --dirty` tidak jalan di container (tanpa `.git`) — jalankan pint pada berkas yang diubah secara eksplisit.
- Setelah merge, ingatkan pemilik proyek me-restart `composer dev` supaya Wayfinder membangkitkan rute baru di Windows.

## 6. Git, GitHub, dan PAT

- Tidak ada `gh` CLI. Issue, PR, dan merge dijalankan lewat **GitHub REST API dengan `curl` dari `device_bash`** memakai PAT (terbukti jalan di 2.13/2.14; repo **private**, catatan CLAUDE.md yang menyebut publik sudah usang).
- **PAT tidak pernah ditulis ke berkas apa pun, tidak pernah dicetak.** PAT diberikan pemilik proyek di chat sesi baru. Setiap perintah: `export GH_TOKEN=...`, semua keluaran di-pipe `| sed "s/${GH_TOKEN}/[REDACTED]/g"`, `unset GH_TOKEN` di akhir.
- **Push tanpa `-u`** dengan URL ber-token: `git push "https://${GH_TOKEN}@github.com/timotiushadi/claude-inventaris-yakobus.git" <branch>:<branch>`. `-u` menyimpan URL ber-token ke `.git/config` (kejadian di 2.12). Setelah setiap operasi jaringan: `git config -l | grep -i github_pat` harus kosong.
- Fetch: `git fetch "<url ber-token>" main` lalu `git merge --ff-only FETCH_HEAD`.
- Alur tiap checkpoint: rencana → persetujuan pemilik → issue → branch `feat/3.x-...` → kerja → rantai pemeriksaan → tinjau bersama pemilik → commit → push → PR (`Closes #N`) → merge (`merge_method: merge`) → hapus branch lokal + remote.
- **Commit penutupan ROADMAP (`docs(roadmap): tutup checkpoint 3.x ...`) masuk branch checkpoint yang sama sebelum merge** — di 2.11-2.13 sempat tertinggal dan harus dikejar di branch berikutnya.
- Commit dipisah per maksud; jangan `git add -A`. Ingatkan pemilik proyek mencabut PAT setelah Fase 3 selesai.

## 7. Jebakan yang sudah pernah kena

- PHPUnit 12.5: anotasi docblock `@dataProvider` tidak jalan; konvensi repo **tanpa** data provider — pakai `foreach` dalam satu method test.
- `phpstan analyse` dijalankan tanpa argumen path (pakai `phpstan.neon`); menjalankan per-direktori menghasilkan galat palsu.
- `Tenant::factory()->create(['code' => ...])` di dalam loop → pelanggaran UNIQUE `tenants.code`; buat tenant di luar loop.
- Fixture Dashboard/Tugas Saya butuh kode tenant sungguhan `SY`/`JP`/`AG`; kode acak factory = 500.
- Prop Inertia merge dangkal di level teratas — prop halaman bernama sama menimpa prop bersama `HandleInertiaRequests`.
- `MenuBuilder::GROUPS` memuat nama rute **perkiraan** (`master-data.index`, `locations.index`, `users.index`) — sesuaikan baris itu bila nama rute sungguhan berbeda; simpul menu muncul otomatis begitu rute terdaftar (`Route::has()`).
- Model ber-UUID: jangan pakai `WithoutModelEvents` di seeder (id kosong).
- Setiap penulis `user_tenant_roles` wajib memanggil `AbilityResolver::flush()`; pakai `TenantRoleAssignment` (grant/revoke/changeRole) di 3.8, jangan tulis tabelnya langsung.
- Kolom `locations.code` level Utama: `UNIQUE(code)` global, bukan per tenant (`database-schema.md` §3).

## 8. Yang sudah ada dan dipakai ulang

Matriks kewenangan sudah memuat kapabilitas master (`master.category.view`, `master.status.view`, `master.reference.view`, `master.borrower.view`, `master.item-type.create`, `master.partner.manage`, `master.donor.manage`, `master.room-characteristic.manage`, `master.other.manage`, `location.view`, `user-role.manage`). `PartnerMasterRestrictionTest` sudah menguji pembatasan Mitra. Tabel `user_tenant_role_events` dan `user_identity_events` sudah ada untuk riwayat di SCR-M05. Test integrasi pola 2.13 (`tests/Feature/Integration/GroupABIntegrationTest.php`) jadi contoh untuk 3.9.

## 9. Preferensi pemilik proyek

Bahasa Indonesia, bahasa awam; tanya dulu sebelum mengerjakan; jangan melebihi yang diminta; bandingkan pilihan dalam tabel plus/minus/saran; jangan memakai kode referensi dokumen (BR-/FR-/SCR-) tanpa menjelaskan artinya dalam percakapan. Gaya respons ringkas (caveman mode aktif).
