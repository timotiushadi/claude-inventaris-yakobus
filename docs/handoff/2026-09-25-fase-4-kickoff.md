# Handoff — Kickoff Fase 4 (Asset Core & Acquisition)

**STATUS: FINAL — dieksekusi; Fase 4 tertutup 8 Oktober 2026 (lihat `docs/ROADMAP.md` §9).** Teks di bawah dipertahankan sebagai rencana awal 25 September 2026; kemajuan sebenarnya dicatat di `docs/ROADMAP.md` §20B. Koreksi nomor fase 8 Oktober 2026: Penyusutan = Fase 9 dan Ekspor = Fase 10 (draf awal menulis Fase 8 dan Fase 11).

Tanggal: 25 September 2026
Untuk: sesi Claude terpisah yang menjalankan Fase 4, checkpoint 4.1 sampai 4.8.
Ditulis oleh sesi yang baru menutup Fase 3 (checkpoint 3.0-3.10, `main` di commit `521e44a`).

## 1. Posisi repo saat handoff ditulis

- `main` di commit `521e44a` (merge PR #102, checkpoint 3.10). Fase 3 (Master Data Foundation) tertutup penuh — checkpoint 3.0-3.10 semua `[x]` di `docs/ROADMAP.md` §20A.
- Baseline test terverifikasi di container agent (PHP 8.4) sesaat sebelum handoff ini ditulis: `php artisan test` 315 (313 lolos, 2 skip berdokumen sejak checkpoint 2.2), `npm run test` (vitest) 19 lolos, `vendor/bin/pint`/`vendor/bin/phpstan analyse` bersih, `npm run check` bersih, `npm run build` sukses, `php artisan migrate:fresh --seed` terhadap MySQL sungguhan di Windows menghasilkan 3 tenant / 7 role / 57 permission / 180 `role_permissions`.
- **PAT lama sudah diminta dicabut** (Fase 3 selesai, itu alasan PAT itu diterbitkan). Sesi baru butuh PAT baru dari pemilik proyek di chat — jangan pakai yang lama.
- Belum ada apa pun untuk Fase 4 di repo: `docs/ROADMAP.md` §9 baru berisi rencana isi (4.1-4.11, penomoran **isi**, bukan checkpoint kerja — lihat §2 di bawah), belum ada §20B (tabel checkpoint kerja Fase 4, pola §20A).

## 2. Rencana checkpoint — 8 checkpoint, termasuk test dan gate

Diminta pemilik proyek: maksimal 8 checkpoint termasuk integration test dan phase gate. `docs/ROADMAP.md` §9 sudah punya 11 sub-bagian **isi** (4.1 Asset Data Model ... 4.11 Pembacaan Invoice) — bukan penomoran checkpoint kerja. Delapan checkpoint kerja di bawah ini adalah pengelompokan sub-bagian itu (pola sama seperti §20 vs §7 untuk Fase 2, dan §20A vs §8 untuk Fase 3 — "Phase 4.x" dalam percakapan kerja nanti berarti penomoran checkpoint di §20B, bukan §9).

| Checkpoint kerja | Mengelompokkan §9 | Isi | Layar (UI Blueprint Grup C) |
| --- | --- | --- | --- |
| 4.1 Fondasi Aset & Penomoran | 4.1, 4.2, 4.6 | Tabel inti `assets` (satu unit fisik = satu baris = satu nomor aset = satu QR); status Draft (belum bernomor, tidak masuk statistik/audit); penomoran aset aman dari tabrakan walau dua orang input bersamaan (row lock per tenant+kategori — pola sudah diputuskan di `database-schema.md` D-06); nomor yang sudah terbit lalu batal jadi kosong permanen, tidak dipakai ulang. Belum ada layar — murni skema + service + test konkurensi | — |
| 4.2 Draft & Input Tunggal | 4.3 (sebagian), 4.11, + alur draft | Wizard catat satu aset (unggah invoice opsional → baca otomatis pakai Gemini AI → data barang, nilai perolehan, foto, tinjau) → simpan draft atau finalisasi → nomor & QR terbit → cetak stiker. Termasuk daftar draft (lanjutkan/finalkan/buang), unggah invoice & hasil baca Gemini, serta layar pemilahan item invoice jadi baris aset. **Lihat §3A untuk detail keputusan Gemini** — bagian ini butuh dokumen NFR-09/AD-10 direvisi lebih dulu, lihat §3A poin terakhir | SCR-C02, C04, C07, C08, C09, C10 |
| 4.3 Input Massal & Impor Excel | 4.4, 4.5 | Catat banyak unit sejenis sekaligus (maks 100/submit); impor Excel (Admin saja, validasi penuh kecuali dua pelonggaran: foto dan tanggal boleh tahun saja) | SCR-C05, C06 |
| 4.4 Detail, Edit & Riwayat Status | 4.7 | Daftar Aset (cari/filter); Detail Aset (9 tab); Edit Aset; riwayat status (hanya tambah, tidak bisa diubah/dihapus); ubah status manual di luar audit | SCR-C01, C03, C11, C14, C16 |
| 4.5 Item Anak Tipe A & Tipe B | 4.8 | Tipe A = kewajiban berjadwal (STNK, pajak, ganti oli — ada tenggat & interval); Tipe B = komponen fisik (ban serep, kursi — ada jumlah & status sendiri, tidak bisa dipisah dari induk) | SCR-C12, C13 |
| 4.6 QR Aset & Titik Masuk Scan | 4.9, 4.10 | QR aset (nomor polos, beda dari QR ruangan yang berupa link); satu tombol Scan mobile yang otomatis tahu tujuan (scan aset → Detail Aset, scan ruangan → halaman ruangan yang sudah ada sejak Fase 3) | SCR-C10 (cetak, sudah di 4.2), navigasi Scan |
| 4.7 Integration Test Fase 4 | — (pola checkpoint 2.13/3.9) | Alur HTTP sungguhan ujung-ke-ujung: draft→finalisasi→nomor tidak pernah dobel (dites dengan dua permintaan bersamaan), isolasi tenant di daftar/detail aset, wewenang per peran, Item Anak A/B, impor Excel, scan aset vs scan ruangan | — |
| 4.8 Phase Gate Fase 4 | — (pola checkpoint 2.14/3.10) | Kutip 6 butir Gate Fase 4 (§9) ke bukti nyata, jalankan ulang rantai pemeriksaan penuh di `main` | — |

**Catatan istilah** (biar tidak perlu buka dokumen lain): *BR* = Business Rule (aturan bisnis bernomor dari dokumen requirement), *FR* = Functional Requirement (fitur bernomor), *SCR* = kode layar di UI Blueprint. Nomor-nomor ini dipakai supaya kode bisa ditelusuri balik ke dokumen aslinya — bukan istilah yang perlu dihafal, cukup tahu itu rujukan ke baris tertentu di `docs/prd/`.

## 3. Enam hal yang SENGAJA belum termasuk — mohon dikonfirmasi

Ini bukan kelalaian, tapi batas cakupan yang saya tentukan supaya 8 checkpoint tetap masuk akal. Tolong dicek — kalau ada yang keliru, saya perbaiki sebelum checkpoint 4.1 mulai.

> Catatan: usulan awal ada tujuh hal ditunda. Yang tadinya jadi poin 1 (baca invoice otomatis) **sudah diputuskan masuk cakupan Fase 4**, lewat Gemini AI — bukan lagi ditunda. Lihat §3A untuk detail keputusan itu dan satu prasyarat dokumen yang harus dibereskan dulu. Enam poin sisanya (dulu nomor 2-7) diberi nomor ulang 1-6 di bawah, isinya tidak berubah.

| # | Hal | Kenapa ditunda | Diusulkan masuk fase |
| - | --- | --- | --- |
| 1 | **Jadwal Pemeliharaan per-aset** (interval servis rutin di layar Detail Aset) | Menurut dokumen, pola jadwal ini dipakai bersama modul Pemeliharaan yang belum dibangun (tabel kerja `master_work_types` di Fase 3 sengaja juga belum punya layar, alasan sama) | Fase Pemeliharaan |
| 2 | **Hitung ulang nilai buku otomatis** saat Edit Aset mengubah nilai/umur ekonomis | Mesin penyusutan belum ada (itu Fase 9). Fase 4 cukup tampilkan nilai buku = nilai perolehan dulu | Fase 9 Penyusutan |
| 3 | **Kirim email pengingat jatuh tempo** Item Anak Tipe A (STNK dsb.) | Pengaturan kanal notifikasi baru diputuskan nanti (sudah dicatat di dokumen skema). Fase 4 cukup hitung & simpan tanggal jatuh tempo, belum kirim | Fase 10 |
| 4 | **Tombol "Pindahkan Massal" dan "Ekspor"** di Daftar Aset | Menuju layar yang belum ada (Pemindahan = Fase 5, Ekspor = Fase 10 Dashboard/Laporan) | Muncul aktif begitu fase tujuan lahir |
| 5 | **3 dari 9 tab Detail Aset**: Riwayat Pemindahan, Riwayat Pemeliharaan, Riwayat Penyusutan | Datanya belum ada — tabnya tetap dibuat tapi kosong dengan keterangan, bukan dihilangkan (pola yang sama dipakai di checkpoint 3.6/3.7 untuk tab yang datanya belum ada) | Terisi otomatis saat fase masing-masing lahir |
| 6 | **Tabel `asset_maintenance_schedules`** disebut di dokumen skema (`database-schema.md` §4) tapi bukan bagian daftar isi Fase 4 di ROADMAP §9 | Sama seperti poin 1 — bagian dari modul Pemeliharaan | Fase Pemeliharaan |

## 3A. Keputusan baru: baca invoice otomatis pakai Gemini AI (masuk cakupan Fase 4)

Draf handoff versi pertama menunda seluruh fitur baca-invoice-otomatis karena `docs/ROADMAP.md` §9 4.11 sendiri masih tertulis "belum diputuskan". Pemilik proyek sudah memutuskan lewat sesi tanya-jawab terpisah: **pakai Gemini (AI dari Google), bukan ditunda, dan bukan juga pustaka OCR gratis/lokal.**

Empat hal turunan yang ikut diputuskan sekaligus (semua memilih opsi yang saya rekomendasikan):

| Pertanyaan turunan | Keputusan |
| --- | --- |
| Data invoice (nama pemasok, nominal) dikirim ke Google — bagaimana soal privasi? | Boleh, **dengan syarat**: layar unggah invoice menampilkan pemberitahuan jelas ke petugas bahwa data invoice ini dikirim ke pihak ketiga (Google) untuk dibaca otomatis, sebelum invoice diunggah |
| Siapa yang memutuskan baris invoice mana jadi baris aset? | **Tetap petugas manusia** yang memilih. Gemini hanya membantu membaca teks (nama barang, nominal) dari gambar/PDF invoice — tidak memutuskan pemilahan sendiri |
| Kalau Gemini gagal, tidak terjangkau, atau kuota habis? | Perilakunya **sama seperti hari ini**: form kosong, petugas isi manual. Bukan dianggap error yang menghentikan alur |
| Hasil mentah bacaan Gemini disimpan? | **Tidak disimpan.** Yang disimpan hanya hasil yang sudah dikonfirmasi/disunting petugas — sama seperti aturan BR-117/BR-118 yang sudah ada |

**Satu hal wajib diselesaikan dulu, sebelum atau bersamaan dengan checkpoint 4.2 — bukan opsional:** keputusan pakai Gemini ini **bertentangan langsung** dengan dua dokumen yang saat ini berstatus Accepted/frozen:

- **NFR-09** (`docs/prd/13-non-functional-requirements.md`) — mensyaratkan OCR pakai pustaka open-source gratis, supaya tidak ada biaya API komersial.
- **AD-10** (`docs/architecture/overview.md`) — menyebut nama pustaka OCR spesifik (Tesseract/PaddleOCR), bukan layanan AI berbayar pihak ketiga.

Sesuai aturan proyek sendiri di CLAUDE.md ("arsitektur inti sudah frozen ... tidak dibuka lagi kecuali ada requirement baru yang benar-benar bertentangan — dan itu wajib dilaporkan sebagai konflik"), ini **bukan** sesuatu yang boleh langsung dikodekan mengikuti keputusan baru begitu saja. `docs/ROADMAP.md` §9 4.11 sendiri sudah mencantumkan tabel "Yang wajib diselesaikan lebih dulu" untuk kasus persis seperti ini — sesi Fase 4 wajib mengikuti proses §22 Change Control di sana: revisi NFR-09 dan AD-10 dulu (tertulis, bukan diam-diam), baru tulis ADR baru yang mencatat keputusan Gemini ini secara resmi. Checkpoint 4.2 (yang sekarang mencakup SCR-C07/C08) **tidak boleh mulai coding fitur Gemini sebelum revisi dokumen + ADR baru itu selesai** — laporkan ke pemilik proyek dulu kalau prasyarat ini belum beres saat checkpoint 4.2 mau dimulai, jangan dilewati.

## 3B. Keputusan baru: migrasi data lama terpisah dari Fase 4

Pertanyaan lain yang juga sudah diputuskan: kapan ±1.635 aset lama (dari Excel lama) dipindahkan ke sistem baru? **Keputusan: terpisah, sesudah Fase 4** — bukan bagian dari checkpoint kerja manapun di §2.

Artinya: checkpoint 4.3 (Impor Excel) tetap dibangun dan diuji penuh di Fase 4, tapi pakai data contoh/uji saja. Migrasi data ±1.635 aset yang sungguhan jadi kegiatan tersendiri nanti, kapan pun file Excel sumber yang sudah dibersihkan siap — **tidak** jadi syarat checkpoint 4.3 boleh mulai atau selesai.

## 4. Yang sudah siap dipakai (tidak perlu didesain ulang)

- **Skema database untuk seluruh Fase 4 sudah didesain** di `docs/architecture/database-schema.md` §4 "ERD — C. Aset & Turunannya": tabel `assets` (kolom lengkap ada di §4.1 dokumen itu), `asset_custom_field_values`, `asset_photos`, `asset_status_histories`, `asset_child_items` (satu tabel dua tipe, DD-07 — jangan dipecah tanpa ADR baru), `asset_child_item_histories`, `asset_number_counters`, `asset_drafts`. Checkpoint 4.1 tinggal menulis migration dari desain ini, bukan mendesain dari nol.
- **Isu desain MySQL yang relevan sudah diputuskan** di ADR-0007: UUID pakai UUIDv7 (D-01), counter nomor aset wajib `UNIQUE(tenant_id, master_category_id)` + `SELECT ... FOR UPDATE` (D-06 — ini bukan pilihan, koreksi wajib dari asumsi lama), FK ke master pakai `ON DELETE RESTRICT` bukan `CASCADE` (D-07). Partisi riwayat status per tahun (D-02) **ditunda** — isi kolom `fiscal_year` sejak baris pertama, tapi jangan partisi sekarang.
- **Pola provider fixture (ADR-0004)** sudah berjalan sejak 3.1 (`AssetUsageProvider`) — begitu aset sungguhan ada, provider itu diganti hitungan FK sungguhan tanpa mengubah skema master (sudah dicatat eksplisit di penutupan checkpoint 3.3a).
- **QR ruangan dan pola cetak dokumen sudah ada** dari checkpoint 3.6/3.7 — checkpoint 4.6 tinggal menambah QR aset di sisi yang belum ada, bukan membangun dari nol.
- **Utang tercatat dari checkpoint 3.2**: tombol Scan navigasi bawah sudah ada tapi pakai warna salah dan rutenya belum ada (`scan.index`) — checkpoint 4.6 melunasi ini.
- **Custom field per kategori** (`MasterCategory::effectiveCustomFields()`, checkpoint 3.3b) dan **matriks kewenangan 57/180** siap dipakai langsung di form aset.

## 5. Batasan lingkungan (sama seperti Fase 3, masih berlaku)

- Dua mesin: `device_bash` = VM jembatan Windows (folder repo di `$HOME/mnt/claude-inventory-yakobus`, **Node saja, tanpa PHP**, tidak ada `gh` CLI/kredensial GitHub). Container agent = PHP 8.4 + Node 22 + MySQL 8, tempat rantai pemeriksaan lengkap dijalankan.
- Cara memindahkan repo ke container: `tar` sumber + `vendor/` + `public/build/manifest.json` + cache font Bunny dari Windows → `device_stage_files` → ekstrak. `composer install` di container gagal (proxy memutus `api.github.com`).
- MySQL container: harus MySQL 8 (`mysql-server-8.0`), bukan MariaDB — `service mysql start` dulu sebelum `migrate:fresh --seed`.
- Issue/PR/merge lewat GitHub REST API (`python3`/`curl` dari `device_bash`) pakai PAT — **tidak pernah** ditulis ke file, selalu `| sed "s#${PAT}#REDACTED#g"`, cek `git config -l | grep -i github_pat` kosong sesudah tiap operasi jaringan. Push tanpa `-u`.
- Alur tiap checkpoint **tidak berubah**: rencana → persetujuan pemilik → issue → branch `feat/4.x-...` → kerja → rantai pemeriksaan (pint/phpstan/test/migrate:fresh --seed/build, ditambah vitest/check untuk Fase 4 karena ada layar baru) → commit → push → PR → **stop, minta persetujuan eksplisit sebelum merge** → sinkron `main` → hapus branch.
- Detail lengkap lain (konvensi kode, cara commit, dll) ada di `CLAUDE.md` — baca itu dulu sebelum mulai, jangan diulang di sini.

## 6. Preferensi pemilik proyek (berlaku sepanjang Fase 4 juga)

Bahasa Indonesia, bahasa awam; tanya dulu sebelum mengerjakan; jangan melebihi yang diminta; bandingkan pilihan dalam tabel plus/minus/saran; jangan memakai kode referensi dokumen (BR-/FR-/SCR-) tanpa menjelaskan artinya dalam percakapan; gaya respons ringkas.
