# Daftar Uji Asap Fase 6 (Maintenance, PO & Vendor): SATU kali di checkpoint 6.13

**Keputusan pemilik 10 November 2026 (ROADMAP G-319):** uji asap peramban/ponsel Fase 6 TIDAK lagi dijalankan per checkpoint. Semuanya digabung menjadi SATU uji di checkpoint terakhir, **6.13 Phase Gate Fase 6**. Test otomatis (Pest SQLite, MySQL, vitest) dan CI tetap menjadi bukti per checkpoint; uji asap ini hanya untuk hal yang tidak terjangkau test: tata letak ponsel, sentuhan, cetak, unduhan, kamera, pratinjau WhatsApp, dan perilaku peramban sungguhan.

**Status (30 November 2026): BELUM dijalankan.** Daftar ini sudah dirapikan untuk checkpoint 6.13 (Phase Gate): urutan satu sesi dan persiapan ada di bawah ini, rincian tiap langkah tetap di bagian 3. Nomor langkah tidak diubah dan tidak dihapus.

**Hasil** dicatat di tabel "Urutan satu sesi" (dan di kolom "Hasil" bagian 3 bila ada). Temuan yang bukan penghalang masuk `docs/ROADMAP.md` §6 "Utang dari Gate Fase 6"; temuan penghalang menunda tanda tangan Gate.

**Langkah yang tidak bisa dijalankan** (tidak punya iPhone, batas unggah PC tidak cocok, dan sebagainya) ditulis **"tidak diuji"** beserta alasannya, lalu menjadi utang UAT Fase 12 (keputusan pemilik 30 November 2026, G-354). Data uji dibuat lewat layar aplikasi; tidak ada seeder data uji.

---

## Persiapan sebelum mulai (sekali saja)

Jalankan di Git Bash, di folder proyek yang sudah memuat `main` terbaru.

| No | Yang dilakukan | Perintah / cara | Selesai? |
| --- | --- | --- | --- |
| S1 | Nyalakan MySQL | Lewat Laragon. | |
| S2 | Perbarui struktur database | `php artisan migrate` (JANGAN `migrate:fresh`: menghapus data) | |
| S3 | Isi data dasar bila perlu | `php artisan db:seed` untuk database baru. Cek jumlahnya: `php artisan tinker --execute "echo App\Models\Tenant::count(), ' tenant / ', App\Models\Role::count(), ' role / ', App\Models\Permission::count(), ' permission / ', DB::table('role_permissions')->count(), ' role_permissions';"` harus `3 tenant / 7 role / 58 permission / 183 role_permissions` | |
| S4 | Isi alamat dan logo lembar PO | `php artisan db:seed --class=TenantIdentitySeeder` | |
| S5 | Akun Admin pengembangan | `php artisan db:seed --class=DevUserSeeder` (`admin@paroki.test` / `password`, atau nilai `DEV_ADMIN_*` di `.env`) | |
| S6 | Tautan foto | `php artisan storage:link` (sekali per komputer) | |
| S7 | Bangun tampilan | `npm run build`. Matikan `npm run dev` / `composer dev` dan pastikan berkas `public/hot` tidak ada, lalu jalankan `php artisan serve` | |
| S8 | Catat batas unggah PHP | `php -r "echo ini_get('upload_max_filesize'), ' / ', ini_get('post_max_size'), PHP_EOL;"` (saat dokumen dirapikan, PC pengembangan menunjukkan `2G / 2G`) | |
| S9 | Buat akun peran lain | `DevUserSeeder` HANYA membuat Admin. Masuk sebagai Admin, buka **Pengguna & Akses**, buat akun (kata sandi sementara, wajib diganti saat masuk pertama), lalu beri peran di tenant SY. Dibutuhkan: **Inventaris**, **Sie Sarpras**, **Bendahara**, **Sekretariat**, **Romo**, **Auditor**. Pakai profil peramban atau jendela privat berbeda supaya bisa masuk dengan beberapa akun sekaligus | |
| S10 | HP lewat HTTPS | Ikuti bagian 4 (tunnel cloudflared). Kamera dan salin tautan butuh HTTPS | |

**PERINGATAN (S10):** baris `trustProxies` di `bootstrap/app.php` hanya SEMENTARA. Jangan pernah ikut commit, jangan menjalankan test selagi baris itu ada, dan hapus sesudah uji. Akun pengembangan lemah dan alamat tunnel bersifat publik: matikan tunnel sesudah uji.

---

## Urutan satu sesi

Kerjakan berurutan dari blok 1 sampai 9: hasil satu blok dipakai blok berikutnya. Menit hanya perkiraan (total sekitar 4,5 jam, boleh dipecah beberapa hari; sesi kerja vendor berlaku 60 hari). Rincian tiap nomor ada di bagian 3. **Semua langkah di tabel ini WAJIB** (atau ditulis "tidak diuji").

Isi kolom Hasil: `LULUS`, `GAGAL` (tulis nomor langkah dan apa yang terlihat), atau `TIDAK DIUJI` (tulis alasannya).

| Blok | Perangkat | Menit | Yang disiapkan / diperhatikan | Langkah wajib | Hasil (diisi pemilik) |
| --- | --- | --- | --- | --- | --- |
| 1 | Desktop | 10 | Master Jenis Pekerjaan dan tab Jadwal. Buat aset A8 lebih dulu untuk percobaan jadwal. | U6.2b.1-3 | |
| 2 | Desktop | 40 | Siapkan data, lihat "Data uji" di bawah tabel. | (persiapan, tanpa nomor) | |
| 3 | Desktop + HP | 40 | Sesi kerja di PO-1. U6.7c.8 memakai potongan tinker di bagian 4 dan membuat sesi tertutup otomatis, jadi buka sesi BARU sebelum U6.7c.11. | U6.7c.1-7, lalu U6.7b.1-5, U6.7c.9-10, U6.7c.8, U6.7c.11 | |
| 4 | HP | 60 | Buka sesi baru PO-1. Mulai dan selesaikan A1; selesaikan A3 dengan centang **Tidak dapat diperbaiki** (U6.8.9); biarkan A2 **sedang dikerjakan** (dipakai blok 7). Kirim SATU usulan status untuk masing-masing A1, A2, A3 (dipakai blok 5; tulis `<b>x</b>` di salah satu catatan usulan untuk U6.9.5). **Jangan tekan Kirim hasil di blok ini.** U6.8.12 menutup sesi: kerjakan paling akhir, lalu buka sesi baru untuk bagian "selesai di sesi lain" pada U6.9.3. | U6.8.1-2, 4-5, 8-10, 13-15, 17, 21, U6.9.1-4, lalu U6.8.18 dan U6.8.12 | |
| 5 | Desktop | 40 | Petugas memutuskan usulan PO-1: Setujui A1, Tolak A2, dua tab untuk A3. Baris "ditolak otomatis" (U6.10.2) dan angka di dialog Batalkan untuk Admin (U6.9.10) baru bisa dilihat di blok 6. | U6.9.5-8, 10-12, U6.10.1-7, 10-14 | |
| 6 | Desktop (+HP sebentar) | 25 | Di PO-2: catat satu pembayaran; buka sesi; vendor Mulai A4, foto sebelum dan sesudah, Selesai A4, usulkan status A4; Mulai A5 dan usulkan statusnya (jadi 2 usulan menunggu). Lalu SATU kali Batalkan PO-2 oleh Admin atau Sie Sarpras. Untuk "tanpa pembayaran" pada U6.11d.2, buka dialog Batalkan PO-3 lalu tutup tanpa membatalkan. | U6.9.9, U6.7c.12, U6.11d.2, U6.11c.8 | |
| 7 | HP + Desktop | 30 | PO-1: U6.8.11 (A2 masih berjalan, selesaikan, Kirim; PO-1 otomatis Selesai). Lalu PO-3: buka sesi, kerjakan A6 dan A7, kirim satu usulan pada A7 dan **biarkan menunggu**. Sebelum selesai, lihat tombol "Nyatakan Selesai" nonaktif (U6.11b.2). Sesudah A6 dan A7 selesai, JANGAN Kirim: petugas menutup sesi, lalu tekan "Nyatakan Selesai" (PO-3 Selesai). Bila terlanjur Kirim, PO-3 otomatis Selesai dan bagian "tombol aktif" ditulis tidak diuji. | U6.8.11, U6.11b.1-2 | |
| 8 | Desktop + HP | 35 | Pembayaran memakai PO-1 (total Rp 1.000.000). U6.11d.4 memakai A1 (pekerjaan terkirim) dan A4 (PO dibatalkan). | U6.11c.1-7, U6.11d.1, 3-5, U6.2b.4 | |
| 9 | Desktop + HP | 30 | PO-1 dan PO-3 sama-sama Selesai. Terbitkan Draft Konfirmasi pada keduanya (U6.11b.3) dan cetak (U6.11b.4). Dialog unggah dan menu Aksi di ponsel (U6.11b.7, U6.11e.6) diperiksa SEBELUM mengunggah. U6.11e.2 lalu U6.11e.5 pada PO-1 (akhir U6.11e.5 sekaligus membuktikan U6.11e.4). U6.11e.3 pada PO-3, sekaligus mengamati U6.11b.5 (usulan menunggu A7 ditolak otomatis), lalu U6.11b.6. | U6.11b.3-4, 7, U6.11e.2, 5, 4, 6, 3, U6.11b.5-6 | |

**Boleh dilewati** (kembar, teknis, atau butuh alat tertentu). Bila dilewati cukup tulis "tidak diuji":

| Langkah | Alasan |
| --- | --- |
| U6.7b.6, U6.7b.7 | Kembar U6.7c.7, U6.7c.11, U6.7c.12 |
| U6.7b.8, U6.7b.9 | Percobaan 11 token salah; butuh iPhone lama |
| U6.8b.1-3 | Teknis (curl / DevTools) |
| U6.8b.4 | Kembar U6.8.12 |
| U6.8.3, 6, 7 | Butuh iPhone atau foto sangat besar (kerjakan bila alatnya ada) |
| U6.8.16, 19, 20 | Putus jaringan, matikan JavaScript, memicu batas permintaan |
| U6.9.13, U6.10.8-9 | Batas permintaan, paginasi, dan filter tengah malam |
| U6.9b.1-5 | Teknis; yang tampak di layar sudah ada di U6.9 dan U6.8.12 |
| U6.11a.1-5 | Sudah tercakup layar: U6.8.11 (Kirim memicu Selesai), U6.11b.2-5. U6.11a.2 (aset terkunci) cepat dicoba di blok 7 bila sempat |
| U6.11e.1 | Itu persiapan; sudah dipenuhi blok 2, 4, dan 7 |

**Data uji (blok 2), semua dibuat lewat layar:**

1. Mitra berperan **Vendor**, aktif (Admin, Master Data).
2. Aset A1 sampai A8 di tenant SY (Catat Aset), cetak QR-nya dan QR satu ruangan. A1 dan A6 diberi Jadwal Pemeliharaan aktif dengan tenggat bulan ini; A2, A3, A7 TANPA jadwal.
3. **PO-1** (Rutin): A1, A2, A3, total tepat Rp 1.000.000 (mis. 400.000 + 300.000 + 300.000). Terbitkan.
4. **PO-2** (Insidental, butuh berkas penawaran dan uraian masalah): A4, A5. Terbitkan.
5. **PO-3** (Rutin): A6, A7. Terbitkan.
6. **PO-4** tetap **Draft** (berisi A8), untuk U6.11c.8.
7. Siapkan beberapa berkas PDF/JPG kecil untuk "scan bertanda tangan", penawaran, dan invoice.

---

## 1. Yang SUDAH diuji (tidak diulang)

Pemilik sudah menjalankan uji asap peramban dan melaporkan LULUS untuk: 6.3b (27 Oktober 2026), 6.4b (27 Oktober 2026), 6.5b, 6.6b, dan 6.6c (semuanya 5 November 2026). Perubahan sesudahnya pada layar-layar itu (bila ada) ditambahkan sebagai langkah baru di bagian 3, bukan mengulang seluruhnya.

---

## 2. Persiapan

| No | Persiapan | Cara | Catatan |
| --- | --- | --- | --- |
| P1 | Database pengembangan dimigrasi dan di-seed | `php artisan migrate`, lalu (bila belum) `php artisan db:seed` | Jangan `migrate:fresh` pada database berisi data uji penting. |
| P2 | Akun masuk | `php artisan db:seed --class=DevUserSeeder`; `admin@paroki.test` / `password` (atau `DEV_ADMIN_EMAIL` / `DEV_ADMIN_PASSWORD`) | Berperan Admin di tiga tenant, HANYA Admin. Akun peran lain dibuat lewat layar Pengguna & Akses (persiapan S9). Admin TIDAK memegang `vendor.work-session.open`; uji sisi petugas (SCR-G09) butuh akun berperan Inventaris di SY. |
| P3 | Data PO uji | Mitra berperan Vendor aktif; PO berstatus Terbit (dan satu Dalam Pengerjaan) dengan beberapa baris aset; Perihal terisi | Dibuat lewat layar PO (Buat, Terbitkan). |
| P4 | Perangkat | Desktop (lebar penuh) DAN ponsel Android (Chrome); bila ada iPhone Safari, termasuk yang lebih lama dari iOS 16.4 | Catat peramban dan perangkat. |
| P5 | Aplikasi di ponsel | Tunnel cloudflared, lihat `docs/handoff/2026-10-19-uji-asap-fase-5.md` bagian 3 dan prasyarat di bagian 4 di bawah | Akun dev lemah dan tunnel publik: matikan tunnel sesudah uji. |

---

## 3. Daftar uji

Kolom **D** = desktop, **HP** = ponsel. Isi: ✅ lulus, ❌ gagal (catat layar dan langkah), ➖ tidak diuji.

### U6.7b. Portal Vendor: gerbang masuk (checkpoint 6.7b, ROADMAP G-316 sampai G-318)

Pakai tautan dari layar Buka Sesi (U6.7c.2); potongan tinker di bagian 4 hanya cadangan (PO harus Terbit atau Dalam Pengerjaan).

| No | Langkah | Hasil yang diharapkan | D | HP | Hasil |
| --- | --- | --- | --- | --- | --- |
| U6.7b.1 | Kirim tautan lewat WhatsApp ke Android (Chrome) dan, bila ada, iPhone (Safari). | Pratinjau WhatsApp tidak menampilkan token. Log server hanya mencatat `GET /portal/masuk` tanpa fragmen. Jumlah baris tabel `sessions` tidak berubah. | | | |
| U6.7b.2 | Ketuk tautan (juga dari peramban bawaan WhatsApp). | SCR-H01 tampil (nama Mitra, nomor PO, tautan "Masuk ke Sesi" AKTIF yang membuka daftar pekerjaan). Bilah alamat `/portal` tanpa `#`. _(Diperbarui 30 November 2026: tombol nonaktif hanya berlaku sebelum 6.8b.)_ | | | |
| U6.7b.3 | Tekan tombol Kembali peramban. | Token tidak muncul di alamat, dan tidak terjebak. | | | |
| U6.7b.4 | Desktop, DevTools. | `history.state` dan `location.href` tanpa token. Tiga cookie `portal_session`, `portal_session_data`, `portal_xsrf` ber-`Path=/portal`. Console: nol pelanggaran CSP. Header respons lengkap (CSP, `Referrer-Policy: no-referrer`, `Cache-Control: no-store, private`). | | | |
| U6.7b.5 | Petugas yang sedang login di peramban yang sama membuka tautan. | Halaman portal tanpa menu dan tanpa indikator tenant. Aplikasi tetap login sesudahnya. | | | |
| U6.7b.6 | _(Kembar U6.7c.7, boleh dilewati.)_ Terbitkan Ulang tautan (rute JSON atau tinker `reissueLink`), muat ulang halaman di ponsel. | "Tautan tidak berlaku". Muat ulang lagi: "Buka kembali tautan dari petugas". | | | |
| U6.7b.7 | _(Kembar U6.7c.11 dan U6.7c.12, boleh dilewati.)_ Tutup sesi, buka tautan lama. Lalu Batalkan PO pada sesi lain, buka tautannya. | "Sesi ditutup petugas". Lalu "PO dibatalkan". | | | |
| U6.7b.8 | Sebelas percobaan token salah berturut-turut dari satu perangkat. | Halaman 429 (batas 10 per menit). | | | |
| U6.7b.9 | iPhone di bawah iOS 16.4 (tanpa `Sec-Fetch-Site`), bila ada. | Catat apakah halaman 403 muncul (keputusan pemilik Q4(a): ditolak dengan saran memperbarui peramban). | | | |

### U6.7c. Layar petugas Sesi Kerja (checkpoint 6.7c, ROADMAP G-320 sampai G-324)

Langkah FINAL sesuai layar yang jadi (menggantikan rancangan awal). Prasyarat: PO Terbit milik tenant SY dengan Mitra Vendor aktif, dan DUA akun: berperan **Inventaris** di SY (pemegang kapabilitas sesi; Admin TIDAK memegangnya, jadi tab tidak muncul untuknya) dan **Admin** atau **Sie Sarpras** (pemegang pembatalan). Bagian ponsel memakai tunnel (bagian 4) agar Clipboard API (butuh HTTPS) bekerja; tanpa HTTPS tombol Salin Tautan harus jatuh ke cadangan pilih-teks (langkah .9).

| No | Langkah | Hasil yang diharapkan | D | HP | Hasil |
| --- | --- | --- | --- | --- | --- |
| U6.7c.1 | Masuk sebagai Inventaris, Detail PO Terbit. Lalu masuk sebagai Admin dan Sie Sarpras pada PO yang sama. | Inventaris: tab "Sesi Kerja" ada (setelah Daftar Aset). Admin dan Sie Sarpras: tab TIDAK ada. | | | |
| U6.7c.2 | Inventaris: tab Sesi Kerja > Buka Sesi, isi Nomor SPK (opsional tanggal rencana), kirim. | Dialog berganti ke hasil: tautan dan token, peringatan "hanya tampil sekali". Klik di luar dialog dan tombol Esc TIDAK menutupnya; tidak ada tombol silang. Hanya "Selesai" menutup, fokus kembali ke tombol Buka Sesi. | | | |
| U6.7c.3 | Tekan Salin Tautan, tempel ke kolom catatan/WhatsApp. | Tautan tertempel utuh (berakhiran fragmen token), pesan "Tautan disalin". | | | |
| U6.7c.4 | Setelah Selesai: muat ulang halaman, tekan Kembali peramban, buka Buka Sesi lagi. | Token dan tautan TIDAK tampil di mana pun; dialog baru berisi isian kosong. Daftar menampilkan sesi baru (SPK, "Terbuka", batas waktu dan sisa hari). | | | |
| U6.7c.5 | Selama sesi terbuka, lihat tombol Buka Sesi. | Nonaktif beralasan (teks alasan terlihat di bawah tombol); mengkliknya tidak membuka dialog. | | | |
| U6.7c.6 | Salin tautan ke ponsel dan buka (alur U6.7b.1 sampai U6.7b.3). | SCR-H01 tampil dengan nama Mitra dan nomor PO; alamat tanpa token. | | | |
| U6.7c.7 | Terbitkan Ulang Tautan pada sesi itu; di ponsel muat ulang halaman H01. | Dialog menjelaskan tautan lama mati dan semua perangkat keluar; tautan baru tampil sekali. Ponsel: "Tautan tidak berlaku". Tautan baru berfungsi. | | | |
| U6.7c.8 | Pada sesi yang BELUM dipakai vendor, ubah umurnya lewat potongan tinker di bagian 4 agar sisa 7 hari (dibuat 53 hari lalu), muat ulang Detail PO. | Panel amber "Sesi menjelang batas waktu" menyebut SPK, tanggal batas, dan sisa hari; baris berlabel "Menjelang batas". Ubah ke 61 hari lalu muat ulang: baris berlabel "Ditutup otomatis karena melewati batas waktu" dan Buka Sesi aktif lagi. | | | |
| U6.7c.9 | Ponsel tanpa HTTPS atau peramban tanpa Clipboard API (mis. alamat LAN http): tekan Salin Tautan. | Teks tautan terpilih dan pesan cadangan "salin dengan Ctrl+C atau tahan lalu pilih Salin". | | | |
| U6.7c.10 | Ponsel 390 px: tab Sesi Kerja, dialog Buka, hasil token, Tutup, Terbitkan Ulang. | Tidak ada gulir mendatar; tombol setinggi sentuh; dialog muat di layar dengan papan ketik terbuka; token dapat dipilih. | | | |
| U6.7c.11 | Tutup Sesi pada sesi terbuka. | Dialog menyatakan penutupan akhir; sesudahnya baris "Ditutup oleh petugas" tanpa tombol aksi, fokus pindah ke judul tab. Tautan lama di ponsel: "Sesi ditutup petugas". Buka Sesi dengan SPK yang sama berhasil. | | | |
| U6.7c.12 | Buka sesi baru, lalu sebagai Admin atau Sie Sarpras: Batalkan PO. | Dialog Batalkan menyebut "SPK ..." pada baris sesi kerja berjalan dan catatan bahwa sesi ikut ditutup. Setelah batal, Inventaris melihat baris "Ditutup karena PO dibatalkan"; ponsel: "PO dibatalkan". | | | |

### U6.8b (server Portal Vendor; checkpoint 6.8b, issue #283)

Pemeriksaan sisi server (teknis; layar H02-H04/H06 sudah ada sejak 6.8c). Dijalankan di hosting/ponsel pada Gate 6.13. Tiap langkah memakai sesi kerja yang sudah dibuka dan tautan vendor yang sudah dibuka di peramban. U6.8b.1-3 boleh dilewati; U6.8b.4 kembar U6.8.12.

Sebelum U6.8b.1 cek batas PHP (persiapan S8): jawaban 413 pada berkas 9 MB hanya muncul bila `post_max_size` sekitar 8M (nilai hosting). Di PC dengan `2G / 2G` bagian 413 ditulis "tidak diuji".

| No | Langkah | Hasil yang diharapkan | Lulus? | Catatan | Bukti |
| --- | --- | --- | --- | --- | --- |
| U6.8b.1 | Unggah berkas 5 MB lalu 9 MB ke `POST /portal/aset/{nomor}/foto` lewat curl atau DevTools (isi `kind=before`, header `Accept: application/json` dan `X-Portal-Xsrf` dari cookie `portal_xsrf`). | 5 MB: 422 `{"reason":"invalid","errors":{"photo":["photo_too_large"]}}` (batas `VENDOR_PHOTO_MAX_KB` 4096). 9 MB: 413 `{"reason":"photo_too_large"}` dengan header keamanan portal (CSP, `nosniff`, `no-store`). Tidak ada berkas tertulis di disk privat. | | | |
| U6.8b.2 | Buka foto yang sudah terunggah langsung di tab baru (`/portal/aset/{nomor}/foto/{id}`), lihat panel Network DevTools dan unduh gambar. | `Content-Type: image/jpeg`, `Content-Disposition: inline`, `Content-Security-Policy: sandbox; default-src 'none'`, `Cache-Control: no-store, private`, `X-Content-Type-Options: nosniff`. Gambar yang diunduh tidak memuat EXIF/GPS (periksa dengan penampil EXIF). | | | |
| U6.8b.3 | Buka halaman H04 aset yang punya 20 foto beberapa kali berturut-turut (muat ulang cepat). | Catat apakah muncul 429 (`rate_limited`); batas penyaji foto 300/menit per sesi portal (Q3). Halaman dan tulisan lain tetap bisa dipakai. | | | |
| U6.8b.4 | _(Kembar U6.8.12, boleh dilewati.)_ Petugas menutup sesi (Detail PO, tab Sesi Kerja) saat tab vendor masih terbuka; vendor menekan tombol tulis (Mulai/Foto/Selesai/Kirim). | Jawaban 403 JSON `session_ended` (tanpa menghapus sesi portal). Muat ulang halaman: SCR-H07 "Sesi ditutup petugas", BUKAN "Buka kembali tautan". Muat ulang sekali lagi: "Buka kembali tautan dari petugas". | | | |

### U6.8 (layar Portal Vendor; checkpoint 6.8c, issue #285)

Layar SCR-H01 sampai H04 dan H06 di ponsel sungguhan (kamera, unggah foto, HEIC iPhone, layar kecil). Dijalankan SEKALI di Gate 6.13 (G-319); merge 6.8c tidak menunggu hasil ini. Batas test otomatis 6.8c (jsdom tidak menguji kamera, multipart sungguhan, HEIC, CSP, dan tata letak) dicatat di ROADMAP G-331.

| No | Langkah | Hasil yang diharapkan | Lulus? | Catatan | Bukti |
| --- | --- | --- | --- | --- | --- |
| U6.8.1 | Ponsel: buka tautan sesi vendor (`/portal/masuk#TOKEN`) sampai SCR-H01. | Tombol "Masuk ke Sesi" berupa tautan aktif setinggi sentuh (bukan tombol nonaktif) dan membuka daftar pekerjaan (SCR-H02); tidak ada teks "belum tersedia". | | | |
| U6.8.2 | Ponsel: SCR-H03 pindai QR aset dalam PO; lalu aset PO lain, QR ruangan, dan aset yang sudah dimulai. Biarkan SATU QR tetap di depan kamera 10 detik (catat apakah bunyi/getar atau pengumuman layar berulang). | Aset belum dimulai membuka SCR-H04; aset di luar PO: "tidak ada dalam pekerjaan sesi ini"; QR ruangan: "bukan nomor aset" (dua pesan berbeda, tetap di layar); aset sudah dimulai/selesai: pemberitahuan + tombol Buka (Q3 = B). QR yang sama 10 detik di depan kamera TIDAK menghasilkan 429 (satu permintaan per kira-kira 3 detik). | | | |
| U6.8.3 | iPhone/Safari: buka SCR-H03. | Bila pembaca QR bawaan tidak ada atau izin kamera ditolak: teks penjelasan dan isian nomor aset tetap berfungsi (ketik nomor, huruf besar otomatis, tombol Periksa nomor). Catat peramban dan versinya. | | | |
| U6.8.4 | SCR-H04 aset belum dimulai: tekan "Mulai Pengerjaan". | Keadaan menjadi "Sedang dikerjakan", jam mulai tampil (WIB), bagian foto dan form Selesai muncul; tampilan menyusul tanpa pindah halaman. | | | |
| U6.8.5 | Unggah foto sebelum dari galeri/kamera: satu foto potret dan satu lanskap (catat versi peramban; Chrome < 112 / iOS < 16 memakai jalur decode cadangan); sesudah unggah lihat gambar kecil dan buka foto penuh. | "Mengecilkan foto" lalu "Mengunggah foto"; gambar kecil tampil dengan ORIENTASI BENAR untuk potret dan lanskap (klien meng-encode ulang ke JPEG; orientasi dibaca saat decode, M-3); foto penuh terbuka di tab baru. | | | |
| U6.8.6 | iPhone: pilih foto HEIC dari galeri pada bagian foto. | Catat apakah iOS sudah mengubahnya menjadi JPEG karena daftar `accept` (jpeg/png/webp). Bila tidak, pesan HEIC portal tampil dan tidak ada foto tersimpan. | | | |
| U6.8.7 | Pilih foto 12 MP lalu 48 MP (iPhone Pro) sebagai foto sebelum. Catat versi peramban (Chrome < 112, Firefox < 111, iOS < 16 memakai decode tanpa opsi orientasi) dan risiko memori: decode penuh 48 MP sekitar 190 MB. | Keduanya SUKSES lewat kompresi klien (JPEG sisi terpanjang 1600 px); catat waktu dan apakah tab/perangkat menahan memori. "Terlalu besar" hanya boleh muncul bila kompresi gagal. | | | |
| U6.8.8 | Unggah sampai 10 foto sebelum; cek bagian sesudah dengan 0 foto. | Penghitung "x dari 10" benar; pada 10 tombol Tambah foto nonaktif dengan alasan terlihat (batas 10); Selesai nonaktif dengan alasan yang memuat jumlah minimum (1) sampai ada minimal 1 + 1 foto. | | | |
| U6.8.9 | Selesai: centang "Tidak dapat diperbaiki" tanpa catatan URGENT, tekan Selesai dan konfirmasi; lalu isi catatan dan ulangi. Coba Batal dan tombol Esc pada dialog. | Dialog konfirmasi menyatakan catatan dan foto tidak dapat diubah sesudah Selesai (Q4 = B); tanpa catatan URGENT galat tampil di dekat isian (teks portal); dengan catatan: baris selesai beku tanpa tombol aksi. Batal/Esc menutup dialog tanpa mengirim dan fokus kembali ke tombol Selesai (catat Safari: fokus kembali ke pemicu; iOS < 15.4 tanpa `showModal`). | | | |
| U6.8.10 | SCR-H02 sesudah beberapa aset berjalan/selesai (satu URGENT). | Progres "x dari y aset selesai" benar; tautan ke SCR-H04 hanya pada baris sedang dikerjakan/selesai; penanda URGENT berupa teks + ikon; tidak ada nama tenant atau harga. | | | |
| U6.8.11 | SCR-H06: tekan Kirim hasil saat masih ada aset berjalan; selesaikan semuanya; Kirim dan konfirmasi. | Awalnya Kirim nonaktif beralasan, daftar aset berjalan bertaut ke SCR-H04; dialog menyatakan sesi ditutup dan sisa pekerjaan dilanjutkan di sesi baru; sesudah Kirim hasil crosscheck tampil tanpa tautan; muat ulang: "Hasil sudah dikirim" (SCR-H07). | | | |
| U6.8.12 | Petugas menutup sesi (Detail PO, tab Sesi Kerja) saat tab vendor terbuka; vendor menekan Mulai/Foto/Selesai/Kirim (digabung U6.8b.4 lewat UI). | Panel "Sesi kerja sudah berakhir. Memuat ulang halaman" lalu SCR-H07 "Sesi ditutup petugas" (bukan "Buka kembali tautan"); tidak ada halaman putih. | | | |
| U6.8.13 | Dua perangkat memakai satu tautan; tekan Mulai pada aset yang sama hampir bersamaan. | Satu berhasil; yang lain mendapat "sudah dimulai" dan tampilannya menyusul (muat ulang otomatis). | | | |
| U6.8.14 | Tulis catatan pengerjaan multibaris yang memuat `<b>` dan `<img>`; selesaikan; lihat baris selesai. | Teks tampil apa adanya (baris baru terjaga), tidak ada elemen HTML hidup. | | | |
| U6.8.15 | Layar 360 px (ponsel kecil atau DevTools): semua layar H01-H07. | Tanpa gulir mendatar; nomor aset panjang terpotong baris; tidak ada pinggiran/bayangan kartu di bawah `sm` (DA-8); semua aksi setinggi sentuh (44 px). | | | |
| U6.8.16 | Matikan JavaScript atau muat ulang di tengah unggah. | Tidak ada foto setengah tersimpan; tampilan sesudah muat ulang mencerminkan foto yang benar-benar tersimpan. | | | |
| U6.8.17 | Buka konsol DevTools di H01-H07 selama seluruh alur. | Tidak ada pelanggaran CSP (`style-src`, `img-src`, `script-src`); catat apakah `<dialog>` bawaan dan latar belakangnya (`::backdrop`) berfungsi di bawah CSP (M-1) dan apakah iOS < 15.4 (tanpa `showModal`) memakai cadangan atribut `open`. | | | |
| U6.8.18 | Aset dengan banyak foto: lihat panel Network saat menggulir; lalu petugas menutup sesi dan vendor menggulir. | Gambar kecil dimuat malas; sesudah sesi ditutup gambar yang belum dimuat tampil rusak sebagai teks "Foto tidak dapat ditampilkan" tanpa halaman putih. | | | |
| U6.8.19 | Putuskan jaringan (mode pesawat) saat mengunggah foto, lalu tekan Coba lagi sesudah jaringan kembali. | Pesan jaringan portal dan tombol Coba lagi; Coba lagi mengirim berkas yang sama dan berhasil; catat apakah muncul foto ganda (diterima, dibatasi kuota 10). | | | |
| U6.8.20 | Memicu 429: tekan "Periksa nomor" (atau Mulai/Foto) berulang cepat, atau muat ulang halaman cepat. CATATAN: muat ulang halaman sampai 429 menampilkan halaman galat HTML (bukan panel hitung mundur); panel hitung mundur HANYA muncul lewat aksi tulis atau pindai. | Pesan "Terlalu banyak permintaan" dengan hitung mundur detik; Coba lagi dan tombol aksi utama (Periksa nomor, Mulai, Selesai, Kirim) nonaktif beralasan sampai habis; sesudahnya berfungsi. | | | |
| U6.8.21 | Android dan iOS: fokus pada catatan pengerjaan, catatan URGENT, dan isian nomor aset dengan papan ketik terbuka. | Isian tidak tertutup papan ketik (digulir ke tengah saat fokus); tombol di bawahnya tetap terjangkau. | | | |

### U6.9b (usulan status vendor: server Portal dan petugas; checkpoint 6.9b-2, issue #293, ROADMAP G-336, G-337)

_(Diperbarui 30 November 2026: layar H05 dan tab Usulan Status sudah ada sejak 6.9c.)_ Langkah di bawah bersifat teknis dan boleh dilewati: langkah 3 sama dengan U6.9.8, langkah 4 dengan U6.9.9, dan langkah 5 mirip U6.8.12; langkah 1 dan 2 memakai `curl`/devtools (id foto dari props halaman Detail PO). Uji asap digabung ke 6.13 (G-319).

1. **POST usulan Portal (curl).** Sesudah masuk lewat tautan (cookie `portal_*` + nilai cookie `portal_xsrf` sebagai header `X-Portal-Xsrf`): `POST /portal/aset/{nomor}/usulan` dengan `Accept: application/json` dan badan `{"status_id":"<uuid status>","note":"..."}` pada aset yang sedang dikerjakan: 201 `{"result":"proposed"}`. Isian salah (`{}`) = 422 `{"reason":"invalid","errors":{"status_id":["required"]}}`; tanpa `Accept: application/json` = 406. Periksa header keamanan portal pada ketiganya (`Cache-Control: no-store, private`, `Referrer-Policy: no-referrer`, CSP bernonce) dan bahwa status aset di aplikasi TIDAK berubah.
2. **Foto vendor sisi petugas.** Sebagai Inventaris buka `/purchase-orders/{po}/vendor-photos/{id foto}` di tab baru (id foto dari payload Detail PO): gambar tampil `inline`, header `Content-Security-Policy: sandbox; default-src 'none'` dan `Cache-Control: private, no-store`. Sebagai Admin: 403. Id foto PO lain: 404.
3. **Dua tab petugas Setujui usulan yang sama.** Buka Detail PO di dua tab sebagai Inventaris; Setujui di tab pertama (303, toast sukses, status aset berubah, satu Tindak Lanjut); Setujui di tab kedua: toast info 'usulan sudah diputuskan', status tidak berubah dua kali.
4. **Batal PO dengan usulan menunggu.** Catat `pending_proposal_count` Detail PO sebelum Batal; Batalkan PO; jumlah usulan yang berubah menjadi 'ditolak otomatis' (penanda `po_dibatalkan`, pelaku = pembatal, catatan = alasan batal) harus sama dengan angka itu, masing-masing satu Tindak Lanjut.
5. **Petugas menutup sesi lalu vendor POST usulan.** Tutup sesi dari Detail PO; vendor `POST .../usulan` pada tab Portal yang masih terbuka: 403 `{"reason":"session_ended"}` (sesi portal tidak dihapus); muat ulang halaman portal: SCR-H07 'ditutup petugas'.

### U6.9 (layar usulan status vendor; checkpoint 6.9c, issue #295, ROADMAP G-338, G-339)

Uji asap digabung ke 6.13 (G-319). Hal yang TIDAK dapat dibuktikan di jsdom ada di sini.

1. **Ponsel, kirim usulan.** H04 aset yang sedang dikerjakan -> Usulkan perubahan status -> pilih status + catatan -> Kirim -> dialog konfirmasi -> Ya: panel 'Usulan terkirim' dan formulir hilang. Sesudah muat ulang H05 menampilkan 'usulan menunggu'. Sesudah itu H04 menampilkan tautan 'Lihat usulan' (MINOR-1 = B) dengan teks alasan 'sudah ada usulan menunggu'; tautan membuka H05 tampilan menunggu.
2. **Fokus dan pengumuman sesudah sukses.** Amati ke mana fokus jatuh (`document.activeElement`) dan apakah pembaca layar mengumumkan 'Usulan terkirim'.
3. **Keadaan tautan.** Aset belum dimulai: tombol nonaktif beralasan. Selesai di sesi ini: tautan ada. Selesai di sesi lain: tombol nonaktif (`not_worked_in_session`).
4. **Tampilan ponsel.** H05 di 360 dan 390 px tanpa gulir mendatar (nomor aset panjang, nama status panjang); konsol bebas pelanggaran CSP; `<select>` bawaan berfungsi di iOS dan Android; Esc menutup dialog konfirmasi.
5. **Petugas, tab.** Detail PO sebagai Inventaris: tab 'Usulan Status' dengan angka; status sekarang -> diusulkan + 'saat diusulkan'; foto dimuat malas (tab Network) dan dapat diperbesar; foto yang berkasnya hilang tampil sebagai gambar rusak (amati saja); catatan `<b>x</b>` tampil apa adanya.
6. **Setujui.** Dengan catatan: toast, TAB TETAP Usulan Status, angka tab berkurang, fokus ke judul panel (bukan body). Detail Aset menampilkan status baru; Riwayat Status mencatat 'Usulan vendor disetujui' dengan catatan petugas; Ubah Status manual tetap terkunci selama PO aktif.
7. **Tolak.** Status aset tidak berubah; satu Tindak Lanjut terbit (periksa lewat tinker).
8. **Dua tab bersamaan.** Setujui usulan yang sama: tab kedua mendapat toast info dan dialognya tertutup. Kasus `status_unavailable`/`po_not_active` (data uji): dialog tetap terbuka dengan catatan utuh; Batal lalu Tolak dapat dilakukan.
9. **Batalkan PO dengan 2 usulan menunggu.** Dialog menyebut 2. Sesudah Batal tab menampilkan 'Ditolak otomatis: PO dibatalkan' dan 'Pembatal PO' + alasan pembatalan; aset dapat diusulkan lagi di PO baru.
10. **Peran.** Admin dan Sarpras: tab tidak ada; Admin melihat angka di dialog Batalkan.
11. **F5.** Muat ulang sesudah Setujui kembali ke tab pertama (batas DA-6.9c-2, dicatat).
12. **Fokus dialog.** Batal atau Esc pada dialog Setujui mengembalikan fokus ke tombol pemicu.
13. **429 di H05.** Hitung mundur berjalan dan tombol Kirim nonaktif beralasan.

### U6.10 (layar Daftar Tindak Lanjut dan Usulan Status Vendor; checkpoint 6.10b, issue #301, ROADMAP G-342)

Uji asap digabung ke 6.13 (G-319). Hal yang TIDAK dapat dibuktikan di jsdom ada di sini.

1. **Menu.** Inventaris: grup Pemeliharaan memuat Usulan Status Vendor dan Daftar Tindak Lanjut (urutan: Rekomendasi, Purchase Order, Usulan Status Vendor, Daftar Tindak Lanjut). Admin dan Sarpras: tidak. Role lain tidak melihat keduanya dan mendapat 403 di `/maintenance/follow-ups` dan `/maintenance/status-proposals`.
2. **Baris dari tiga jalur.** Setujui, Tolak, dan Batal PO (usulan menunggu) menghasilkan baris dengan asal yang benar (disetujui, ditolak, ditolak otomatis) dan label 'Usulan Vendor'.
3. **Tutup.** Buka dialog (judul memuat nomor aset), isi catatan, Tutup: toast, baris hilang dari tampilan 'terbuka' dan muncul di 'ditutup' dengan nama penutup, waktu, dan catatan. Amati kerangka sekejap sesudah Tutup (daftar dimuat ulang) dan apakah isi dialog tampak kosong selama animasi menutup.
4. **Dua tab bersamaan.** Tutup baris yang sama: tab kedua mendapat toast info dan dialog tertutup.
5. **'Coba lagi'.** Bila terjadi deadlock (atau data uji), dialog bertahan dengan catatan utuh; galat validasi (catatan kosong dilewati lewat devtools) juga menahan dialog dengan `errors.note`.
6. **Klik ganda.** Kirim tidak dapat diklik dua kali selama daftar dimuat ulang; bila prop lama bertahan, klik kedua hanya berbuah toast 'sudah ditutup'.
7. **Fokus.** Sesudah dialog menutup, fokus ke tombol Tutup baris lain atau ke judul halaman; Esc dan Batal mengembalikan fokus ke tombol pemicu.
8. **Halaman di luar jangkauan.** Tutup baris terakhir di halaman 2: rantai pengalihan berakhir di halaman 1 tanpa galat.
9. **Filter.** Tanggal di sekitar tengah malam WIB; 'Reset'; `status=semua`; filter `asset` dengan `%` dan `_` dicari harfiah; URL memuat filter dan tetap saat pindah halaman.
10. **Aksi baris.** Pindahkan membuka Detail Aset (pemilik menilai labelnya); Penghapusan dan Penggantian nonaktif dengan alasan terbaca pembaca layar; kolom Aksi pada lebar 1024-1280 px tidak terlalu ramai; kartu ponsel 360/390 px tanpa gulir mendatar.
11. **Tautan PO.** 'Lihat usulan' membuka Detail PO dengan tab Usulan Status terpilih; berpindah tab tidak mengubah alamat; F5 sesudah berpindah tab kembali ke tab dari alamat.
12. **Menu terbuka.** Grup Pemeliharaan tidak otomatis terbuka di `/maintenance/follow-ups` dan `/maintenance/status-proposals` (perilaku lama `menu-tree.tsx`, sama seperti `/purchase-orders`).
13. **Tugas Saya.** Inventaris: baris Tindak Lanjut menaut ke daftar; Admin: baris ada tanpa tautan (C51).
14. **Halaman 7.5.** Hanya usulan menunggu, tanpa tombol Setujui/Tolak dan tanpa catatan vendor; tautan 'Lihat usulan' ke tab Usulan Status.

### U6.11a (Selesai, Draft Konfirmasi, Ditutup: server; checkpoint 6.11a, issue #305, ROADMAP G-343, G-344)

_(Diperbarui 30 November 2026: layar sudah ada sejak 6.11b.)_ Tidak perlu tinker atau curl: pakai tombol "Nyatakan Selesai", "Terbitkan Draft Konfirmasi", dan unggah scan di Detail PO. Alamat `POST ...` di bawah hanya keterangan teknis. Bagian ini boleh dilewati karena tercakup U6.8.11 (langkah 1) dan U6.11b.2-5 (langkah 3-5); langkah 2 (aset tetap terkunci) cepat dicoba di blok 7.

1. **Kirim memicu Selesai.** PO Terbit dengan satu atau dua aset, buka sesi, kerjakan SEMUA aset di ponsel (mulai, foto sebelum dan sesudah, Selesai), tekan Kirim Hasil Sesi. Detail PO (atau `purchase_orders.status`) harus `selesai`; jawaban Kirim di ponsel tidak berubah. Ulangi dengan satu aset yang belum dikerjakan: PO tetap Dalam Pengerjaan.
2. **Aset tetap terkunci sampai Ditutup.** Pada PO Selesai, ubah status aset manual atau pindahkan aset harus ditolak ("dalam PO aktif"); sesudah langkah 4 harus boleh lagi.
3. **Terbitkan Draft Konfirmasi.** `POST purchase-orders/{id}/confirmation` (Admin atau Inventaris) dengan `me_name` dan `expected_revision`: 200/303; kedua kali = konflik; nama kosong = galat isian `me_name`.
4. **Tutup PO.** `POST purchase-orders/{id}/confirmation/scan` multipart (`confirmation_scan` PDF/JPG/PNG): status `ditutup`, aset bebas, usulan status vendor yang menunggu menjadi ditolak otomatis dengan catatan sistem; unduh scan lewat `GET purchase-orders/{id}/confirmation/file`.
5. **Cadangan.** Tombol/rute `completion` pada PO yang crosscheck-nya belum lolos = galat `completion`.

### U6.11b (layar Crosscheck dan Draft Konfirmasi; checkpoint 6.11b, issue #307, ROADMAP G-345)

Uji asap digabung ke 6.13 (G-319). Hal yang TIDAK dapat dibuktikan di jsdom:

1. **Crosscheck.** Inventaris, Admin, dan Sarpras melihat tab Crosscheck pada PO Dalam Pengerjaan, Selesai, dan Ditutup; peran lain tidak. Aset berstatus URGENT atau tidak dapat diperbaiki tampil di daftar; teks catatan tampil apa adanya.
2. **Nyatakan Selesai.** Tombol nonaktif beralasan bila crosscheck belum lolos atau masih ada sesi kerja terbuka; aktif bila lolos; sesudah konfirmasi PO Selesai dan dialog menutup.
3. **Terbitkan Draft Konfirmasi** pada PO Selesai: nama petugas M&E wajib; dialog menutup begitu terbit (status PO tidak berubah); coba terbitkan dua kali dari dua tab: tab kedua mendapat toast info.
4. **Cetak A4.** Buka halaman cetak (juga sebagai Sie Sarpras, Bendahara, Sekretariat, Romo): logo tampil, tiga blok tanda tangan tidak terpotong, tata letak benar pada beberapa halaman; sebelum terbit halaman 404.
5. **Unggah ber-TTD.** Tanpa centang tombol nonaktif; pemberitahuan 'N usulan menunggu akan ditolak otomatis' benar; berkas terlalu besar (batas hosting 8 MB) = pesan 413 dalam dialog (cek dulu batas PHP, persiapan S8: bila `post_max_size` jauh di atas 8M, 413 tidak muncul dan berkas di atas 10 MB hanya mendapat pesan isian; tulis "tidak diuji" untuk 413); sukses = PO Ditutup, usulan menunggu menjadi 'Ditolak otomatis: PO ditutup' dengan 'Penutup PO' di tab Usulan Status dan Daftar Tindak Lanjut.
6. **Tab Dokumen.** Tautan unduh scan Konfirmasi hanya muncul bila sudah diunggah; berkas terunduh sebagai lampiran.
7. **Ponsel.** Aksi header lewat menu Aksi: fokus kembali ke pemicu sesudah dialog; dialog menutup saat lebar melewati 1024 px.

### U6.11c (Pembayaran PO; checkpoint 6.11c, issue #309, ROADMAP G-346, G-347; layar di checkpoint 6.11d, issue #311, G-348)

Prasyarat: PO Terbit (atau lebih) bertotal bulat kecil (mis. Rp 1.000.000) dengan sedikitnya dua baris aset; akun Bendahara, Sie Sarpras, dan Romo.

1. **Bayar sebagian lalu lunas (Bendahara).** Buka Detail PO, tab Pembayaran: status "Belum Dibayar", sisa tagihan = total. Catat Pembayaran Rp 400.000 (tanggal hari ini, catatan, invoice PDF kecil): dialog menutup, toast "Pembayaran dicatat", status "Dibayar Sebagian", terbayar Rp 400.000, sisa Rp 600.000; header PO ikut menampilkan "Pembayaran: Dibayar Sebagian". Catat Rp 600.000: status "Lunas", sisa Rp 0.
2. **Lebih bayar ditolak.** Pada PO yang belum lunas isi nominal melebihi sisa: pesan di bawah isian nominal menyebut sisa tagihan ("Rp ..."), dialog tetap terbuka dengan isian utuh, tidak ada baris baru.
3. **Batalkan lalu status turun.** Pada PO Lunas, Batalkan Pembayaran 600.000 dengan alasan: baris asal berpenanda "Dibatalkan" (alasan tampil), baris baru berpenanda "Pembatalan" memuat tanggal+nominal yang dibatalkan, status kembali "Dibayar Sebagian". Tidak ada tombol Batalkan pada baris pembatalan dan baris yang sudah dibatalkan; tidak ada tombol ubah atau hapus di mana pun.
4. **Dua tab.** Buka PO yang sama di dua tab. Catat pembayaran di tab pertama; di tab kedua (belum dimuat ulang) catat pembayaran: toast "Data pembayaran PO ini sudah berubah", tanpa baris ganda; setelah dimuat ulang riwayat benar.
5. **Unduh invoice.** Tautan "Unduh invoice" hanya pada baris yang punya invoice; berkas terunduh sebagai lampiran (bukan terbuka di tab). Coba invoice terlalu besar (batas hosting 8 MB) = pesan ukuran dalam dialog (hasilnya bergantung `upload_max_filesize` / `post_max_size`, persiapan S8: dengan batas PC `2G` yang berlaku hanya batas aplikasi); ekstensi tidak sah = pesan jenis berkas.
6. **Peran.** Bendahara bisa mencatat dan membatalkan; Sie Sarpras dan Sekretariat hanya melihat (tab ada, tanpa tombol Catat/Batalkan, tanpa isian); Romo tidak melihat tab Pembayaran maupun baris status di header; Auditor tidak masuk layar PO.
7. **Nominal bersen.** Catat nominal "250.000,50" (titik ribuan muncul sendiri saat mengetik; sen lewat KOMA): riwayat menampilkan Rp 250.000,50 dan terbayar/sisa ikut menyertakan sen. Mengetik "250000.50" (titik) menghasilkan 25.000.050 (titik dibaca pemisah ribuan), jadi petunjuk di bawah isian harus dibaca: periksa tampilan isian sebelum Simpan.
8. **PO Draft dan Dibatalkan.** Draft: tab Pembayaran ada tetapi Catat nonaktif beralasan (teks terlihat). PO Dibatalkan yang sudah punya pembayaran: Catat nonaktif beralasan, Batalkan Pembayaran masih ada (koreksi).

### U6.11d (layar Pembayaran dan riwayat vendor; checkpoint 6.11d, issue #311, ROADMAP G-348)

1. **Daftar PO.** Sebagai Bendahara kolom "Pembayaran" tampil (teks, bukan badge) dengan nilai yang cocok per PO; "—" untuk Draft; sebagai Romo kolom tidak ada. Tidak ada filter status pembayaran (ditunda).
2. **Dialog Batalkan PO.** Pada PO yang sudah punya pembayaran, dialog memuat pemberitahuan "PO ini sudah punya pembayaran Rp ..." dengan angka yang cocok; pada PO tanpa pembayaran tidak ada pemberitahuan; PO tetap dapat dibatalkan.
3. **Ponsel.** Tab Pembayaran di ponsel: riwayat sebagai kartu (tanggal, nominal, penanda, catatan, pelaku), tombol Catat dan Batalkan seukuran jari, dialog muat di layar tanpa terpotong, tombol Kembali/Esc menutup dialog, fokus kembali ke tombol pemicu.
4. **Riwayat vendor di Detail Aset.** Untuk aset yang pekerjaannya sudah dikirim vendor, tab Riwayat Pemeliharaan memuat baris "Vendor · {nomor PO}" (tautan ke PO bagi pemegang maintenance.view) dengan tanggal pekerjaan benar menurut WIB, biaya = total baris PO, catatan pengerjaan, dan tanpa tombol; baris tercampur berurutan dengan catatan internal menurut tanggal. Aset dengan PO Dibatalkan menampilkan baris tanpa biaya berlabel "PO dibatalkan". Pekerjaan yang belum selesai tidak muncul.
5. **Peran.** Sebagai pemegang asset.view tanpa maintenance.view (mis. Auditor) baris vendor terlihat dengan biaya tetapi tanpa nomor PO dan tautan.

### U6.11e ("Perbarui jadwal aset PO ini"; checkpoint 6.11e, issue #315, ROADMAP G-349, G-350)

1. **Persiapan.** PO Selesai dengan Draft Konfirmasi terbit berisi tiga aset: satu berjadwal aktif, satu tanpa jadwal, satu ditandai "Tidak dapat diperbaiki" oleh vendor.
2. **Kotak.** Dialog Unggah Draft Konfirmasi memuat kotak "Perbarui jadwal aset PO ini" TIDAK tercentang, ringkasan "1 aset akan dimajukan jadwalnya, 2 dilewati", tenggat sekarang aset pertama, dan alasan dua aset lain. Pada PO tanpa satu pun aset berjadwal aktif kotak tidak tampil.
3. **Tanpa centang.** Unggah tanpa mencentang: PO Ditutup, tab Jadwal Pemeliharaan aset tidak berubah, toast "PO ditutup. Scan ... tersimpan."
4. **Dengan centang** (PO lain): PO Ditutup, toast "PO ditutup. Jadwal aset PO ini diperbarui.", tab Jadwal aset: pemeliharaan terakhir = tanggal vendor menyelesaikan (WIB) dan tenggat berikutnya maju; Riwayat Pemeliharaan tidak mendapat catatan internal baru.
5. **Jadwal berubah di tengah jalan.** Buka dialog, lalu di tab peramban lain ubah tenggat jadwal aset itu, kembali dan unggah dengan centang: PO tetap Selesai, toast "Jadwal aset PO ini berubah, jadi PO belum ditutup. Periksa daftar terbaru di dialog, lalu kirim ulang.", dialog tetap terbuka dengan berkas terpilih, daftar menampilkan tenggat baru, centang kosong, dan ada catatan. Centang ulang lalu unggah: berhasil. Bila yang diubah adalah menonaktifkan jadwal itu (tidak ada lagi aset yang dapat dimajukan), kotak hilang dan catatannya menyatakan PO dapat ditutup tanpa memperbarui jadwal.
6. **Ponsel.** Dari menu Aksi: daftar muat dan dapat digulir, kotak dan baris dapat disentuh, tombol Unggah terjangkau, Esc/Kembali menutup dan fokus kembali ke tombol Aksi.

### U6.2b (Master Jenis Pekerjaan dan layar Jadwal Pemeliharaan; checkpoint 6.2b, issue #208; ditambahkan 29 November 2026, Q-J3 = A)

1. **Jenis Pekerjaan (Admin).** Master Data > Jenis Pekerjaan: tambah satu jenis, ubah namanya, lalu buang yang belum pernah dipakai. Buang jenis yang sudah dipakai catatan pemeliharaan: ditolak dengan peringatan. Inventaris tidak melihat menu itu.
2. **Isi jadwal.** Detail Aset > tab Jadwal Pemeliharaan (Inventaris atau Sie Sarpras): buat jadwal (pola, jumlah, basis, tenggat berikutnya, pemeliharaan terakhir), simpan, ubah, dan pastikan isian tampil sesuai.
3. **Nonaktifkan.** Nonaktifkan jadwal: statusnya terbaca nonaktif dan aset tidak lagi muncul di Rekomendasi Pemeliharaan Rutin.
4. **Ponsel.** Ulangi langkah 2 dan 3 di ponsel: dialog muat dan dapat digulir, isian tanggal dapat diketik, tombol Simpan terjangkau, menutup dialog mengembalikan fokus ke pemicunya. Dialog Jenis Pekerjaan juga diperiksa di ponsel.

### U6.12 (test integrasi; checkpoint 6.12a dan 6.12b, ROADMAP G-351, G-352)

6.12 tanpa langkah: hanya test dan dokumen, tidak ada layar atau perilaku peramban baru.

### U6.13 dan seterusnya (diisi checkpoint masing-masing)

Checkpoint berikutnya menambahkan bagian `U6.n` di sini.

---

## 4. Prasyarat tunnel dan potongan tinker (dari G-318)

**Peringatan:** akun dev `admin@paroki.test` / `password` lemah dan tunnel cloudflared bersifat publik; matikan tunnel sesudah uji.

Prasyarat (rujuk `docs/handoff/2026-11-07-fase-6-7a-kickoff.md` §5):
1. `npm run build`.
2. `public/hot` dipindah ke `public/hot.bak` dan Vite dev (`npm run dev`/`composer dev`) MATI.
3. Pasang SEMENTARA `$middleware->trustProxies(at: '*');` di `bootstrap/app.php` (tanpanya `Location` 303 ber-http dan semua ponsel terbaca 127.0.0.1 sehingga berbagi limiter 10 per menit).
4. Jalankan `cloudflared tunnel --url http://127.0.0.1:8000 --no-autoupdate`.
5. Sesudah uji: HAPUS baris `trustProxies` secara manual. **JANGAN** `git checkout -- bootstrap/app.php` bila ada perubahan lain yang belum di-commit. Jangan menjalankan suite test selagi baris itu terpasang (penjaga K4 merah). Kembalikan `public/hot.bak` dan hentikan cloudflared.

Cetak tautan (jalankan di Git Bash; sesuaikan `PO_ID`, `EMAIL-INVENTARIS` = akun berperan Inventaris dari persiapan S9, dan `HOST-TUNNEL`). Jangan memakai akun Admin: Admin tidak berwenang membuka sesi.

```
php artisan tinker --execute '$o = App\Models\PurchaseOrder::query()->withoutGlobalScopes()->findOrFail("PO_ID"); app(App\Support\Tenancy\TenantContext::class)->set($o->tenant_id, remember: false); $u = App\Models\User::query()->where("email","EMAIL-INVENTARIS")->firstOrFail(); $l = app(App\Support\WorkSessions\WorkSessionManager::class)->open($o, "SPK/ASAP-001", null, $u, now()); echo "https://HOST-TUNNEL/portal/masuk#".$l->reveal(), PHP_EOL;'
```

Sejak 6.7c ada layar Buka Sesi; potongan ini hanya cadangan bila layar rusak.

**Untuk U6.7c.8 (hanya database pengembangan).** Aplikasi menolak mengubah tanggal buat sesi, jadi dipakai `DB::table`. Sesi harus masih terbuka dan belum dipakai vendor (`first_work_at` kosong).

1. Cari id sesi (baris teratas = terbaru):

```
php artisan tinker --execute 'print_r(DB::table("work_sessions")->orderByDesc("created_at")->limit(5)->get(["id","spk_number","created_at","first_work_at","closed_at"])->toArray());'
```

2. Jadikan sisa 7 hari, muat ulang Detail PO, periksa:

```
php artisan tinker --execute 'DB::table("work_sessions")->where("id", "SESSION_ID")->update(["created_at" => now()->subDays(53)]);'
```

3. Jadikan lewat batas, muat ulang Detail PO, periksa:

```
php artisan tinker --execute 'DB::table("work_sessions")->where("id", "SESSION_ID")->update(["created_at" => now()->subDays(61)]);'
```
