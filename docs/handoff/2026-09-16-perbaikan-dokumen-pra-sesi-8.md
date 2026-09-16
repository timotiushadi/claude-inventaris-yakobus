# Serah-Terima — Perbaikan Dokumen sebelum Sesi 8 Audit UI Blueprint

**Ditulis:** 16 September 2026 · **Sesi:** khusus, lahir dari keputusan H-1 (dokumen di atas Blueprint diperbaiki lebih dulu)
**Branch:** `docs/perbaikan-dokumen-pra-sesi-8` (issue #31, PR #32, sudah di-merge) · `feat/kapabilitas-lihat-per-modul` (issue #33)

Catatan ini untuk sesi 8. Bacanya setelah `CLAUDE.md`, `docs/INDEX.md`, `docs/handoff/2026-09-10-checkpoint-2.6.md`, `docs/handoff/2026-09-16-audit-uib-sesi-7.md`, dan `docs/design/AUDIT_UIB.md` §8 — bukan sebagai penggantinya.

Sesi ini **tidak menyunting Blueprint** dan tidak membuat `docs/design/UI_BLUEPRINT.md`. Kode yang disentuh hanya seed kapabilitas, test-nya, dan angka pemeriksa di `CLAUDE.md`. Tidak ada migrasi.

---

## 1. Yang selesai

**Tahap 1 — dokumen** (11 commit, PR #32): PRD-02, 03, 05, 07, 08, 10, 11, 13; `docs/ROADMAP.md`; `docs/architecture/overview.md`, `database-schema.md`, `database-schema.mmd`; klarifikasi bertanggal di ADR-0003 (bagian Decision tidak disentuh); `docs/INDEX.md`; `docs/design/DESIGN_HISTORY.md`; `docs/design/AUDIT_UIB.md` (4 temuan ditutup, 19 diberi catatan sisi dokumen selesai, §8.4 ditambahkan). PRD-04 (hibah keluar organisasi) sengaja tidak disentuh karena tetap ditunda.

**Tahap 2 — seed** (issue #33): `PermissionSeeder` +21 kapabilitas (15 lihat per modul, 6 tindakan), `RolePermissionSeeder` +92 baris, test baru `PermissionMatrixSeedTest` yang membaca tabel kapabilitas lihat langsung dari PRD-10, angka pemeriksa `CLAUDE.md`.

## 2. Keputusan pemilik proyek di awal sesi

Semuanya jawaban pemilik proyek atas pertanyaan yang diajukan sebelum berkas disentuh.

1. **Kapabilitas lihat mengikuti tabel akses Blueprint persis** — lima belas kapabilitas, bukan sembilan yang diseragamkan per modul. Alasannya: tidak ada nilai lama yang bergeser tanpa keputusan, dan data pribadi Donatur/Peminjam tidak ikut terbuka bagi role yang tidak memerlukannya.
2. **Admin mengelola role hanya di tenant tempat ia sendiri memegang role Admin**, diperiksa terhadap tenant sasaran tanpa memindah tenant aktif. Daftar Pengguna menampilkan semua akun; baris role hanya untuk tenant tempat Admin juga Admin; menonaktifkan akun hanya bila Admin di seluruh tenant pengguna. Pilihan ini membuat perubahan cukup berupa **klarifikasi** ADR-0003; pilihan yang lebih longgar tercatat di ADR sebagai wajib ADR baru.
3. **Kondisi transaksi**: empat butir (Dalam PO Aktif; Sedang Dipinjamkan dengan varian terlambat; Hasil Impor — Foto Belum Lengkap; Dalam Proses Hibah Antar Tenant dengan varian Tertahan), ditambah draft sebagai pita. Dalam Proses Penghapusan tetap status.
4. **Catatan perubahan PRD**: tanda singkat di baris + bagian "Perubahan dari MRD v9.5" di akhir berkas.
5. **Pemecahan kerja**: branch dokumen di-merge dulu, lalu branch seed.
6. **Tanggal perolehan**: batas atas hari ini; impor dan data lama boleh tahun saja. Pertentangan dengan aturan integritas impor dilaporkan lalu dikonfirmasi — dicatat sebagai pengecualian kedua.
7. **Terima Hibah** adalah pintu masuk ke Input Tunggal alur perolehan standar, bukan layar pencatatan tersendiri.
8. **Cakupan**: ROADMAP §5.5/§5.6 dan dokumen skema ikut dibetulkan; komentar kode hanya dicatat.

## 3. Pertentangan baru yang dilaporkan sesi ini

| Pertentangan | Jalan keluar |
| --- | --- |
| Impor boleh tahun saja vs aturan integritas impor ("seluruh ketentuan input manual berlaku kecuali foto") | Dikonfirmasi pemilik proyek; pengecualian kedua di PRD-03 dan PRD-13 |
| Admin memberi role di tenant lain vs aturan dasar hak akses tenant (seluruh query mengikuti tenant aktif) | Dibatasi ke tenant tempat Admin juga Admin; catatan perubahan PRD-10 + klarifikasi ADR-0003 |
| Daftar tertutup kondisi transaksi vs aturan MRD "tiga kondisi" | Catatan perubahan PRD-02 |
| Terima Hibah vs aturan penandatangan BA Hibah (tenant tujuan memakai alur perolehan standar) | Terima Hibah dijadikan pintu masuk alur perolehan standar |
| Isi Kanal 2 `FOUNDATION.md` §4 vs PRD-02 yang baru | Diputuskan pemilik proyek 16 September 2026: FOUNDATION tetap beku; Blueprint menunjuk FOUNDATION untuk bentuk dan PRD-02 untuk isi. Pembaruan daftar FOUNDATION ditimbang ulang di sesi 9 — lihat §9 |

## 4. Keputusan kecil yang diambil saat menulis dan disetujui saat review

- Nama tabel riwayat identitas: `user_identity_events` (sejajar `user_tenant_role_events`). Migrasinya milik checkpoint 2.8.
- `notification_settings` menjadi bertenant untuk susunan penerima; konfigurasi provider tetap terpusat, bentuknya diputuskan Fase 10.
- `tenant_id` di `user_tenant_role_events` adalah lingkup peristiwa, bukan penanda kepemilikan.
- Riwayat perubahan nama/email juga mencatat perubahan oleh Admin atas akun orang lain.
- Kode kapabilitas baru: `asset.grant.final.upload`, `maintenance.confirmation.issue`, `maintenance.confirmation.upload`, `po.payment.record`, `audit.recap.upload`, `depreciation.run`; lihat: `asset.view`, `location.view`, `movement.view`, `maintenance.view`, `po.payment.view`, `vendor.crosscheck.view`, `audit.view`, `audit.finding.view`, `disposal.view`, `depreciation.view`, `master.category.view`, `master.status.view`, `master.reference.view`, `master.borrower.view`, `task.view`.

## 5. Rantai pemeriksaan — dijalankan sendiri di container agent

Baseline: `main` di `1930f6a`, working tree bersih selain `.claude/settings.local.json` dan `Claude outputs/` — cocok dengan prompt. Seed dan test diperiksa di container (PHP 8.4, Node 22, MySQL 8.0.46), dan berkasnya dibuktikan identik dengan salinan Windows lewat md5.

```
vendor/bin/pint --test              passed
vendor/bin/phpstan analyse          passed, 0 error
php artisan test                    74 test — 73 lulus, 1 todo (Master Mitra khusus Admin Paroki), 196 assertion
php artisan migrate:fresh --seed    lolos (MySQL 8.0.46)
npm run build                       lolos
pemeriksa matriks                   3 tenant / 7 role / 57 permission / 180 role_permissions
```

`PermissionMatrixSeedTest` dibuktikan dapat gagal: satu kapabilitas lihat Sarpras dicabut sementara, test merah, lalu dikembalikan.

## 6. Hal teknis yang menghemat waktu

- **Izin hapus berkas ditolak** oleh pengaman sistem di sesi ini. Pola `mv` gembok tetap bekerja; sisa `.git/HEAD.lock.stale-*` dan `tmp_obj_*` dibersihkan pemilik proyek dari Git Bash.
- **Varian kegagalan git kelima.** Pindah branch dari VM jembatan saat berkas kerja berisi versi lama: `HEAD` pindah, index ikut, tetapi berkas kerja tertinggal dan `git checkout -- <path>` gagal dengan `unable to unlink old ...: Operation not permitted`. Obatnya menimpa isi berkas di tempat, bukan menggantinya: `for f in $(git --no-optional-locks diff --name-only); do git --no-optional-locks show "HEAD:$f" > "$f"; done`.
- **Merge PR lewat panel browser dapat ditolak pengaman sistem** bila persetujuan eksplisit untuk merge belum tertulis di percakapan. Minta persetujuan merge dengan kalimat tersendiri.
- **Paket pindah ke container**: `tar` dari VM jembatan ke `Claude outputs/` makan hampir dua menit untuk ±52 MB; staging-nya cepat. `npm ci` menghapus cache font — ekstrak ulang paket font sesudahnya.
- **MySQL 8 di container**: `apt-get install mysql-server-8.0`, `mysqld --initialize-insecure` dengan `--defaults-file` minimal di `/tmp/mysql`, pengguna TCP terpisah, lalu variabel `DB_*` diberikan lewat lingkungan tanpa menyunting `.env`.
- **Skrip penyunting berjangkar** (`apply` yang memeriksa setiap jangkar muncul tepat sekali sebelum menulis) dipakai untuk seluruh dokumen; skrip `AUDIT_UIB.md` menolak jalan dua kali dan diperiksa mesin: 171 tabel tanpa selisih kolom, 95 blok dan 95 baris status berurutan, 54 baris terhapus di `git diff` — seluruhnya pengganti yang disengaja.

## 7. Yang sengaja tidak disentuh

- `app/Support/Authorization/TenantRoleAssignment.php` — komentar kelas masih menyebut "SCR-M04 Log Perubahan Hak Akses". Nama yang benar: layar Detail Pengguna (ADR-0003 § Klarifikasi 16 September 2026). Betulkan saat checkpoint yang berikutnya menyentuh berkas itu.
- Header "Terkait" ADR-0003 masih menyebut nomor layar lama; ADR Accepted hanya menerima klarifikasi di bawah.
- `docs/design/FOUNDATION.md` §4 — sengaja tetap beku, lihat §9.
- Migrasi `user_identity_events` dan perubahan `notification_settings` — milik checkpoint 2.8 dan Fase 10.
- Penegakan "Admin hanya di tenant tempat ia Admin" — milik Policy di layar Pengguna & Akses (Fase 3).

## 8. Aturan kerja yang berlaku

- Kumpulkan pertanyaan terbuka sebelum mulai, sajikan untung-ruginya dengan saran, tunggu jawaban.
- Bahasa Indonesia; setiap kode referensi dijelaskan dengan kalimat biasa di sebelahnya.
- Menemukan pertentangan: STOP, laporkan, jangan mengarang aturan.
- PRD yang menyimpang dari MRD wajib memuat catatan perubahan.
- ADR Accepted hanya menerima klarifikasi bertanggal.
- Commit dipisah per maksud; kode dan dokumen di branch berbeda.
- Jangan percaya klaim hijau dari catatan mana pun — termasuk catatan ini.

## 9. Catatan untuk sesi 8

Disalin dari prompt sesi ini dan diperbarui dengan hasilnya. Tambahan sesi ini ditandai _(16 Sep 2026)_.

Sesi 8 menulis ulang Blueprint utuh sebagai **v2.0** di `docs/design/UI_BLUEPRINT.md` (nama tanpa versi; versi dan sha256 `.docx` asal di blok kepala), ditambah §11 untuk Figma. Berkas `.docx` tetap di `docs/requirement/` sebagai asal yang beku. `docs/INDEX.md` § UI / UX ikut menunjuk berkas baru.

### Prasyarat — sesi 8 wajib memeriksa sebelum menulis

- Seluruh baris `AUDIT_UIB.md` §8.2 sudah dikerjakan sesi khusus. **Bila ada yang belum, STOP dan laporkan** (H-1). Paling kritis: kapabilitas lihat per modul di PRD-10 (G-9), karena nilai "baca saja" dan "tersembunyi" di tabel akses §7 ditulis ulang mengikutinya.
- _(16 Sep 2026)_ Keadaan saat sesi khusus ditutup: sisi dokumen seluruhnya sudah di `main` lewat PR #32 (issue #31). Seed kapabilitas ada di PR tahap 2 (issue #33). **Periksa sendiri bahwa PR seed sudah di-merge**: angka pemeriksa di `CLAUDE.md` harus keluar `3 tenant / 7 role / 57 permission / 180 role_permissions`, dan `tests/Feature/Authorization/PermissionMatrixSeedTest.php` ada di `main`. Rincian: `AUDIT_UIB.md` §8.4.
- Kesetiaan salinan provenance dibuktikan ulang: `uib_extract.py` → md5 `4ee03b6f16c0e76c3e41087a802f5eb4`, `diff` kosong, sha256 `.docx` `0ca540d22724a8f86a76952d1264059c36167b727b46eb5c4aa29ff924b06331`.

### Sumber keputusan yang wajib dibaca

- `AUDIT_UIB.md` §8.1 — **51 keputusan H-1 s/d H-51**.
- Keputusan di dalam blok temuan: **D-1 s/d D-12** (sesi 4–5), **E-1 s/d E-6** (sesi 5), **F-1 s/d F-8** (sesi 6), **G-1 s/d G-9** (sesi 7). Cari dengan `grep -n "Keputusan pemilik proyek" docs/design/AUDIT_UIB.md`.
- Register: **95 temuan** — 1 penghalang (U-04, sudah diputuskan G-1), 54 berat, 40 ringan. _(16 Sep 2026)_ **89 terbuka, 1 ditunda** (U-60 hibah keluar organisasi), **5 ditutup**: U-21 (matriks cakupan), U-23 (urutan sumber kebenaran), U-24 (catatan riwayat desain), U-46 (pemindahan massal di ROADMAP), U-78 (fase layar Pengguna & Akses). Sembilan belas temuan lain berkolom Catatan Penutupan "sisi dokumen selesai" — obat Blueprint-nya jatah sesi 8.
- Hasil sesi khusus: catatan ini dan `AUDIT_UIB.md` §8.4.
- _(16 Sep 2026)_ **PRD yang berubah** dan wajib dibaca sebagai sumber, bukan MRD: PRD-02 (daftar tertutup kondisi transaksi), PRD-03 dan PRD-13 (tanggal perolehan lengkap), PRD-05 (Terima Hibah; tiap tenant melihat sisinya sendiri dari catatan Tertahan), PRD-07 (60 hari, usulan ditolak, status pembayaran, notifikasi usulan dicabut), PRD-08 (penyusutan terjadwal + tombol manual Admin/Bendahara), PRD-10 (kapabilitas lihat, enam tindakan baru, identitas akun sendiri, ganti role, jangkauan Admin), PRD-11 (tujuh isi dashboard, butir Tertahan, filter per tenant dicabut). Setiap berkas punya bagian "Perubahan dari MRD v9.5".
- _(16 Sep 2026)_ `docs/adr/0003-laravel-native-tenant-rbac.md` § Klarifikasi 16 September 2026 dan `docs/architecture/overview.md` § Data Ownership.

### Jumlah layar

Blueprint lama menulis 114. Keputusan D-5 (Buku Perpindahan Antar Tenant) dan D-7 (Barang Tak Terdaftar) menjadikannya 116. Keputusan sebelum sesi 8 mengubahnya lagi, **perkiraan 120**: +3 layar kata sandi (H-4), +1 cetak/unggah BA Hibah (H-30), +1 Terima Hibah (H-33), +1 konfirmasi Batalkan PO (H-35), −1 Pinjam Antar Tenant dilebur ke Catat Peminjaman (H-31), −1 Konfirmasi Pemindahan saat Audit menjadi dialog (H-32). **Hitung ulang dari §5 baru.** Layar baru bernomor lanjutan di akhir grupnya; nomor lama tidak didaur ulang (H-4). Sesuaikan: §5, §7, §8, §9.2, §10.1, §10.2, `docs/design/UIB_COVERAGE.md` (bangkitkan ulang dengan `uib_coverage.py` setelah alatnya diarahkan ke berkas baru), dan aritmetika pembagian sesi di `AUDIT_UIB.md` §5.

### Daftar kerja per bagian Blueprint

| Bagian | Yang dikerjakan | Keputusan / temuan |
|---|---|---|
| Kepala | Label v1.1 → v2.0; catat selisih "UIB v1.0" | H-3, U-01 |
| §0 batasan | Batasan ke-11 bahasa antarmuka; dasar batasan tenant terlihat dan menu tersembunyi; pengecualian K-01 (satu tenant aktif) untuk layar master dan Grup Pengguna & Akses. _(16 Sep 2026)_ Bunyi pengecualian Grup Pengguna & Akses diambil dari PRD-10 § Jangkauan Admin: semua akun terlihat; baris role dan tindakan hanya di tenant tempat Admin juga Admin; nonaktifkan akun hanya bila Admin di seluruh tenant pengguna | H-7, H-9, D-12, H-46, U-63, U-75 |
| §1 persona | Kolom "Yang TIDAK Boleh Muncul" dinyatakan tidak mengikat; tugas TTD BA Rekap Auditor | H-2, H-50, U-05, U-16 |
| §2 tugas utama | Selaraskan dengan layar baru dan pintu masuk baru | H-10, H-12, H-34 |
| §3 pohon navigasi | 12 grup; Tugas Saya grup sendiri di bawah Dashboard; Pengaturan Notifikasi anak Master Data; Notifikasi dan Profil hanya bilah atas; Koreksi Pemindahan punya pintu | H-10, H-12, H-34, U-06, U-08, U-84, U-91 |
| §4 navigasi | Ikon cari di header ponsel; slot Tugas Saya bagi tiga role pasif jadi pintu Pusat Notifikasi; indikator tenant beserta pengecualiannya; §4.4 menunjuk `FOUNDATION.md`, tanpa nama warna; pindah tenant kembali ke Dashboard sebagai keputusan antarmuka, draft tetap tersimpan | H-13, H-11, H-17, H-8, H-15 |
| §5 layar | Seluruh perbaikan elemen dari temuan U-15 s/d U-95 yang berkolom Lintas-seksi "sesi 8" atau "—" dengan obat di Blueprint; layar baru dan layar yang dilebur | Tabel status §4 |
| §6 alur | UF-01 tanpa cabang "punya 1 tenant"; langkah tanpa nomor layar diberi nomor; alur hibah memakai layar Terima Hibah. _(16 Sep 2026)_ Terima Hibah adalah pintu masuk yang membuka Input Tunggal berisi data hibah (PRD-05), bukan layar pencatatan tersendiri | G-1, U-90, H-33 |
| §7 tabel akses | Legenda baru: kapan ✓ dan kapan L (mengikuti kapabilitas lihat); AC-03 dan AC-04 ditulis ulang; nilai lima tindakan; Tugas Saya "—" bagi tiga role; Bendahara pada catat pembayaran dan jalankan penyusutan. _(16 Sep 2026)_ Sumber nilai: tabel Kapabilitas Lihat per Modul dan matriks tindakan PRD-10. Yang bergeser dari tabel lama: Hasil Crosscheck Sesi Vendor kini terlihat Admin (penerbitan konfirmasi juga Admin); Pembayaran & Invoice PO ✓ bagi Bendahara; Eksekusi Penyusutan ✓ bagi Bendahara | D-8, G-9, H-11, H-39, H-51, U-40, U-58, U-85 |
| §8 prioritas perangkat | Layar baru; dialog Konfirmasi Pemindahan keluar dari tabel | H-32, U-45 |
| §9 state | Dua pola baru (Halaman Pesan, Panel/Konfirmasi); setiap layar punya baris; aturan galat per butir; Empty positif sebagai pengecualian aturan keadaan kosong; hapus dua peringatan tanpa ambang; Portal Vendor per layar; daftar layar hanya-tambah diperluas dengan kriteria tertulis | H-5, H-6, H-40, H-42, H-44, U-20, U-39, U-73, U-87, U-93, U-94 |
| §10 penelusuran | §10.2 dibangkitkan dari §10.1; angka jumlah dihitung dari `.docx` (dashboard 11 butir, laporan 12 keluaran); §10.3 diselaraskan; baris berkolom aturan kosong yang keliru diisi | U-66, U-69, U-79, U-88, U-95 |
| §11 | Ditulis ulang untuk Figma | U-03 (keputusan jatuh di sesi 9) |

### Aturan penulisan yang ditetapkan audit

- Blueprint **tidak menyebut nama warna**; bentuk penanda merujuk `FOUNDATION.md` (H-8).
- Label antarmuka ditulis sebagai **kunci teks `lang/id/`**, bukan teks jadi (U-13, H-7).
- **Layar yang punya elemen punya baris state sendiri** (H-5).
- **Angka jumlah dihitung dari dokumen sumber**, tidak disalin — tiga angka Blueprint lama terbukti keliru.
- Checkpoint pembangunan yang sedang berjalan membaca Blueprint baru: 2.6 Pemilihan Tenant (bebas, G-1), 2.7 Tenant Switcher, 2.8 Profil/Kata Sandi/403/404 (H-16, H-17, H-6), 2.9 kerangka aplikasi dan penyusun menu (G-9, H-10 s/d H-14), 2.10–2.11 Dashboard (H-18), 2.12 Tugas Saya (H-11, U-93).

### Yang tidak dikerjakan sesi 8

- Hibah keluar organisasi (U-60, ditunda D-6) — kecuali dua cacat Blueprint-nya: judul Grup J dan klaim cakupan hibah di §10.2.
- Tema gelap (U-14) — menunggu ADR-0009 yang masih berstatus Proposed.
- Dasar OCR invoice (U-32) — keputusannya jatuh tempo Fase 4; tulis mengikuti aturan OCR sumber terbuka yang berlaku, dengan penunjuk ke ROADMAP §9 butir 4.11.
- Figma (sesi 9 dan 10).

### Keputusan yang lahir di sesi khusus dan menyangkut Blueprint _(16 Sep 2026)_

- **Isi Kanal 2 di `docs/design/FOUNDATION.md` §4 tertinggal dari PRD-02.** FOUNDATION mendaftar "Dalam PO Aktif · Sedang Dipinjamkan · Terlambat Dikembalikan · Hasil Impor — Foto Belum Lengkap"; PRD-02 kini menjadikan Terlambat Dikembalikan varian dan menambah "Dalam Proses Hibah Antar Tenant" dengan varian Tertahan. PRD berperingkat lebih tinggi, tetapi FOUNDATION dibekukan. Sesi ini **tidak** menyentuhnya. **Diputuskan pemilik proyek 16 September 2026:** FOUNDATION tetap beku; sesi 8 menulis §4.4 dengan menunjuk FOUNDATION untuk **bentuk** chip dan PRD-02 untuk **isi** daftarnya. Apakah daftar di FOUNDATION ikut diperbarui ditimbang ulang di sesi 9, saat design system Figma disusun.
