# Daftar Uji Asap Fase 5 (Movement & Loan) dan Cara Membuka Aplikasi Lokal di Ponsel

**Tujuan.** Uji manual oleh pemilik di peramban sungguhan sebelum Phase Gate Fase 5 (checkpoint 5.9) ditandatangani. Test otomatis (vitest, Pest, MySQL) sudah hijau, tetapi tidak pernah membuka layar di peramban: tata letak ponsel, sentuhan, cetak, unduhan berkas, dan kamera hanya bisa dinilai di sini.

**Hasil** dicatat di tabel di bawah (kolom "Hasil"), lalu dilaporkan ke sesi Claude. Temuan yang bukan penghalang masuk `docs/ROADMAP.md` §6 "Utang dari Gate Fase 5"; temuan penghalang menunda tanda tangan Gate.

**Status (21 Oktober 2026): SELESAI.** Pemilik menjalankan semua uji dan melaporkan lisan bahwa hasilnya sesuai ekspektasi, dengan satu temuan bukan-penghalang (roda mouse tidak menggulir dropdown Ruangan tujuan di dialog Pindahkan; issue #194). Kolom "Hasil" di tabel di bawah TIDAK diisi per baris; catatan hasil resmi ada di `docs/ROADMAP.md` §10 dan §6 "Utang dari Gate Fase 5" butir 6.

---

## 1. Persiapan data uji

| No | Persiapan | Cara | Catatan |
| --- | --- | --- | --- |
| P1 | Database pengembangan sudah dimigrasi dan di-seed | `php artisan migrate` lalu (bila belum) `php artisan db:seed` | Jangan menjalankan `migrate:fresh` pada database yang berisi data uji penting. |
| P2 | Akun masuk | `php artisan db:seed --class=DevUserSeeder`; masuk dengan `admin@paroki.test` / `password` (atau nilai `DEV_ADMIN_EMAIL` / `DEV_ADMIN_PASSWORD` di `.env`) | Akun ini berperan Admin di ketiga tenant (SY, JP, AG), jadi satu akun cukup untuk uji dua sisi lewat pengganti tenant. Uji per-role (Inventaris, Sarpras, Romo, Auditor, dll.) butuh akun lain atau penugasan peran pengguna (bila layarnya tersedia). |
| P3 | Aset uji di tenant SY | Catat 4 aset lewat Catat Aset (Input Tunggal): A, B, C, D, semuanya berstatus Baik, di Ruangan R1 (buat R1, R2, R3 di satu Lokasi Utama lewat menu Lokasi & Ruangan bila belum ada). Aset E: tanggal perolehan lengkap, untuk uji hibah. | Gunakan nama yang mudah dikenali, mis. "UJI-A". |
| P4 | Peminjam | Master Data > Peminjam: satu Peminjam luar (isian wajib lengkap) dan Peminjam Internal ke JP ("Internal — Tenant JP", sudah ada dari seed; bila belum bertanda, jalankan `php artisan transfers:backfill-inter-tenant-loans --dry-run`). | Untuk uji pinjam antar tenant. |
| P5 | Alasan Pemindahan | Master Data > Alasan Pemindahan: minimal satu alasan aktif. | |
| P6 | Tenant tujuan hibah | Tenant JP aktif; ada Lokasi Utama dan Ruangan di JP; ada Jenis Barang, kategori, divisi di JP (diperlukan wizard penerimaan). | Petugas tujuan memilih sendiri Jenis Barang, lokasi, dan divisi. |
| P7 | Perangkat | Desktop (lebar penuh) DAN ponsel (atau emulasi, bagian 3). | Catat peramban dan perangkat di kolom hasil. |

---

## 2. Daftar uji

Kolom **D** = desktop, **HP** = ponsel. Isi: ✅ lulus, ❌ gagal (catat layar dan langkah), ➖ tidak diuji.

### U1. Pindah tunggal dan koreksi

| No | Langkah | Hasil yang diharapkan | D | HP | Catatan |
| --- | --- | --- | --- | --- | --- |
| U1.1 | Buka Detail Aset A > Pindahkan. Pilih R2, pilih Alasan, simpan. | Aset berpindah ke R2. Dialog tertutup, toast berhasil. Tab Riwayat Pemindahan dan linimasa menampilkan baris baru. Nomor aset, nilai, dan divisi tidak berubah. | | | |
| U1.2 | Buka menu Pemindahan > Riwayat Pemindahan. | Baris pemindahan A tampil dengan asal, tujuan, alasan, pelaku, waktu. | | | |
| U1.3 | Koreksi baris itu. | Lokasi A kembali ke R1. Muncul baris pembatalan baru. Baris asal tidak berubah (ada penanda "Dibatalkan"). | | | |
| U1.4 | Koreksi baris yang sama sekali lagi (mis. dari tab lain yang masih terbuka). | Ditolak dengan pesan wajar, tanpa galat 500. | | | |
| U1.5 | Pindah A ke ruangan yang nonaktif atau ke ruangan "Tidak Diketahui" (bila ada). | Ditolak dengan alasan yang jelas. | | | |

### U2. Pindah massal lewat keranjang

| No | Langkah | Hasil yang diharapkan | D | HP | Catatan |
| --- | --- | --- | --- | --- | --- |
| U2.1 | Dari Daftar Aset (atau kartu scan), tambahkan A, B, C ke keranjang pemindahan. | Hitungan keranjang bertambah. Keranjang bertahan saat berpindah halaman di tab yang sama. | | | |
| U2.2 | Buka Pemindahan Massal. Pilih tujuan R3 dan Alasan untuk semua. | Baris terisi. Tombol Simpan aktif hanya bila setiap baris lengkap. | | | |
| U2.3 | Sebelum Simpan, pindahkan B ke ruangan lain lewat tab kedua, lalu Simpan di tab pertama. | B ditolak sendiri (lokasi sudah berubah), A dan C berhasil. Ringkasan berhasil/ditolak jelas. | | | |
| U2.4 | Setelah selesai, klik Keluar lalu masuk lagi. | Keranjang kosong. Ganti tenant juga mengosongkan keranjang. | | | |

### U3. Pinjam, terlambat, kembali

| No | Langkah | Hasil yang diharapkan | D | HP | Catatan |
| --- | --- | --- | --- | --- | --- |
| U3.1 | Detail Aset D > Pinjamkan. Pilih Peminjam luar, tanggal pinjam, rencana kembali. | Aset berstatus dipinjam. Chip "Sedang Dipinjamkan" tampil. Lokasi tidak berubah. | | | |
| U3.2 | Buka Pemindahan > Peminjaman Aktif. | Peminjaman D tampil, bisa difilter "Terlambat". | | | |
| U3.3 | Coba pindahkan D selagi dipinjam. | Ditolak dengan alasan "sedang dipinjam". | | | |
| U3.4 | Ubah rencana kembali ke tanggal lampau (atau buat pinjam baru dengan tanggal lewat). | Chip berubah ke varian terlambat (bukan hanya warna: ada ikon/teks). Filter "Terlambat" menampilkannya. | | | |
| U3.5 | Kembalikan dari Peminjaman Aktif; ulangi untuk satu pinjam lain dari Detail Aset. | Aset kembali normal. Baris peminjaman tetap ada di riwayat dengan tanggal kembali. Kembalikan ulang ditolak. | | | |

### U4. Pinjam antar tenant dan Buku Antar Tenant

| No | Langkah | Hasil yang diharapkan | D | HP | Catatan |
| --- | --- | --- | --- | --- | --- |
| U4.1 | Di SY, pinjamkan aset ke Peminjam Internal (JP). | Dialog menampilkan panel penegas (data tetap di asal, tenant tujuan hanya melihat cuplikan). Penanda "Internal · JP" tampil di pilihan dan di daftar. | | | |
| U4.2 | Buka Buku Antar Tenant di SY. | Satu baris "Keluar ke JP": nomor perpindahan, aset, ruangan asal, langkah dengan pelaku dan jam. | | | |
| U4.3 | Ganti tenant ke JP, buka Buku Antar Tenant. | Satu baris "Masuk dari SY": nomor aset, uraian, status, tanggal langkah saja. TIDAK ada ruangan asal, catatan, nama pelaku, atau tautan aset. | | | |
| U4.4 | Di JP buka alamat Detail Aset milik SY (tempel URL dari SY). | 404. | | | |
| U4.5 | Kembalikan pinjaman di SY, lalu lihat Buku di kedua sisi. | Status Selesai di kedua sisi. | | | |
| U4.6 | Di Master Peminjam (Admin), coba cabut penanda Internal saat masih ada pinjaman terbuka. | Ditolak. Pilihan tenant nonaktif tidak ditawarkan di dialog Tambah. | | | |

### U5. Hibah dua sisi

| No | Langkah | Hasil yang diharapkan | D | HP | Catatan |
| --- | --- | --- | --- | --- | --- |
| U5.1 | Di SY, Detail Aset E > Hibahkan. Pilih JP, terbitkan BA draft. | Masuk halaman BA (pratinjau, tiga kolom tanda tangan). Chip "Dalam Proses Hibah Antar Tenant" tampil di Daftar Aset dan Detail Aset. | | | |
| U5.2 | Cetak BA (tombol Cetak). | Hanya lembar BA yang tercetak (cek pratinjau cetak). | | | |
| U5.3 | Unggah BA final (nomor BA + PDF). | Status aset menjadi Dihibahkan. Buku "Ditutup di Asal". Tautan berkas BA mengunduh (bukan membuka di tab). | | | |
| U5.4 | Pindah ke JP, buka Pemindahan > Terima Hibah. | Satu baris hibah masuk. Tombol Terima aktif. | | | |
| U5.5 | Tekan Terima. | Wizard Input Tunggal terbuka dengan blok "Data hibah" baca-saja; isian nilai/tanggal/sumber tidak tampil. Isi Jenis Barang, lokasi, divisi. | | | |
| U5.6 | Finalkan. | Aset baru bernomor JP, status Baik, nilai dan tanggal perolehan sama dengan aset asal (kebijakan sementara). Sumber perolehan terkunci di Edit. | | | |
| U5.7 | Lihat Buku di kedua sisi. | Empat langkah, status Selesai. Sisi asal melihat nomor aset baru sebagai teks; sisi tujuan melihat tautan ke aset barunya. | | | |
| U5.8 | Di SY coba pinjam atau pindahkan E (sudah Dihibahkan). | Ditolak. | | | |
| U5.9 | Ajukan hibah baru lalu Batalkan (hanya selama Diajukan). | Status akhir Dibatalkan, terlihat di kedua sisi. Setelah BA final tidak ada tombol Batal. | | | |

### U6. QR ruangan sebelum login

| No | Langkah | Hasil yang diharapkan | D | HP | Catatan |
| --- | --- | --- | --- | --- | --- |
| U6.1 | Dalam keadaan keluar (logout), buka URL QR ruangan R1. | Diarahkan ke halaman masuk. | | | |
| U6.2 | Masuk, lalu pilih tenant SY. | Kembali ke halaman ruangan R1 (bukan Dashboard). | | | |
| U6.3 | Ulangi dengan URL ruangan milik tenant lain. | Tidak terbuka (404 atau Dashboard), tidak bocor. | | | |
| U6.4 | (Opsional, perangkat dengan kamera dan HTTPS) pindai stiker QR ruangan dan aset. | Aset/ruangan terbuka; nomor ngawur ditolak wajar. | | | |

### U7. Halaman ruangan (lapangan)

| No | Langkah | Hasil yang diharapkan | D | HP | Catatan |
| --- | --- | --- | --- | --- | --- |
| U7.1 | Buka halaman ruangan R1. | Header (nomor, nama, Lokasi Utama), foto bila ada, karakteristik, daftar aset aktif berhalaman. | | | |
| U7.2 | Buat satu aset berstatus keluar di R1 (mis. Dihibahkan). | Aset itu tidak ada di daftar utama; muncul di bagian "Sudah keluar (arsip)" yang tertutup bawaan. | | | |
| U7.3 | Keranjang kosong: lihat panel Pindahkan Aset ke Ruangan Ini. | Tombol nonaktif dengan petunjuk dan tautan Scan. | | | |
| U7.4 | Isi keranjang, kembali ke halaman ruangan, tekan tombol. | Pemindahan Massal terbuka dengan tujuan R1 terisi; baris yang sudah di R1 tetap kosong. | | | |
| U7.5 | Tambah Aset di Ruangan Ini. | Wizard terbuka dengan Ruangan terisi. | | | |
| U7.6 | Mulai Audit. | Nonaktif dengan alasan (audit ada di Fase 7). | | | |
| U7.7 | Tab Daftar Aset di Detail Ruangan (menu Lokasi & Ruangan). | Daftar sama, 25 baris + tautan "Lihat semua". | | | |

### U8. Tampilan ponsel dan aksesibilitas dasar

| No | Layar | Yang diperiksa | HP | Catatan |
| --- | --- | --- | --- | --- |
| U8.1 | Halaman ruangan (QR) | Urutan blok, tombol tidak terpotong, target sentuh nyaman (≥ 44px), foto bisa diperbesar, tabel/kartu terbaca tanpa geser horizontal halaman. | | |
| U8.2 | Buku Antar Tenant | Kartu ponsel berurutan (nomor aset, uraian, jenis/arah, status, nomor perpindahan, ruangan, langkah); filter bisa dipakai; paginasi. | | |
| U8.3 | Dialog Pindahkan / Pinjamkan / Kembalikan | Tidak melebihi layar, tombol terakhir terjangkau, kolom tanggal bisa diisi. | | |
| U8.4 | Wizard penerimaan hibah | Blok "Data hibah" terbaca; langkah wizard tidak patah. | | |
| U8.5 | Mode gelap (bila dipakai) | Kontras chip Tertahan, Dalam Proses Hibah, terlambat; tidak ada teks hilang. | | |
| U8.6 | Menu ponsel | Utang yang sudah dikenal: anak menu Pemindahan (Peminjaman Aktif, Buku Antar Tenant) tidak ada di laci menu ponsel; hanya lewat tautan header. Catat bila mengganggu. | | |

### U9. Tambahan cepat (bila waktu ada)

| No | Hal | Hasil yang diharapkan | D | HP | Catatan |
| --- | --- | --- | --- | --- | --- |
| U9.1 | Filter Daftar Aset "Sedang Dipinjamkan — Terlambat" dan "Dalam Proses Hibah" | Daftar tersaring benar, chip sesuai. | | | |
| U9.2 | Dashboard | Pita Tertahan/peminjaman berupa data contoh (sengaja, belum data sungguhan); tautannya membuka layar sungguhan. | | | |
| U9.3 | Peran terbatas (Auditor/Bendahara/Romo) | Tombol tulis (Pindahkan, Pinjamkan, Hibahkan) tidak tampil; layar baca tetap terbuka sesuai peran. | | | |

---

## 3. Cara membuka aplikasi lokal di ponsel

Ringkasan: aplikasi berjalan di PC (`http://127.0.0.1:8000`). Ponsel tidak bisa memakai `127.0.0.1` (itu ponsel itu sendiri), jadi pilih satu jalur di bawah. Untuk tampilan dan sentuhan cukup LAN; untuk **kamera pemindai QR** diperlukan HTTPS atau `localhost` (kebijakan peramban).

| Opsi | Cocok untuk | Kamera QR | Perlu internet | Kelebihan | Kekurangan |
| --- | --- | --- | --- | --- | --- |
| A. Jaringan Wi-Fi yang sama (HTTP) | Tata letak dan sentuhan | Tidak (HTTP) | Tidak | Paling sederhana, tanpa akun | Ponsel dan PC harus satu jaringan; firewall; beberapa Wi-Fi memblokir antar-perangkat |
| B. Cloudflare Quick Tunnel (HTTPS) | Uji lengkap termasuk kamera, ponsel di jaringan lain | Ya (Android Chrome) | Ya | Alamat HTTPS publik sementara, tanpa konfigurasi router | Perlu proxy tepercaya sementara (jangan di-commit); alamat publik: matikan setelah uji |
| C. Android via kabel USB (port forwarding) | Uji kamera tanpa tunnel | Ya (`localhost` dianggap aman) | Tidak | Tidak ada alamat publik, tanpa firewall | Hanya Android + Chrome; perlu mode pengembang |
| D. Emulasi di Chrome desktop | Pemeriksaan tata letak cepat | Tidak | Tidak | Tanpa ponsel | Bukan sentuhan/kamera sungguhan; tampilan font/safe-area bisa beda |

iPhone/iPad: pemindai kamera aplikasi belum didukung (hanya input manual; utang G-55). Untuk iPhone uji tata letak lewat Opsi A atau B.

### 3.1 Persiapan umum untuk semua opsi (kecuali D)

| No | Langkah | Perintah / cara | Catatan |
| --- | --- | --- | --- |
| 1 | Hentikan Vite dev server bila menyala | tutup `npm run dev` / `composer dev` | Server dev Vite memakai `public/hot` yang menunjuk alamat PC; HP tidak bisa mengaksesnya dan halaman tampil kosong. |
| 2 | Pastikan `public/hot` tidak ada | `Remove-Item public/hot` (PowerShell) bila tersisa | Berkas ini hanya ada saat `npm run dev` berjalan. |
| 3 | Bangun aset statis | `npm run build` | Ulangi tiap kali kode frontend berubah (tidak ada hot reload di HP). |
| 4 | Pastikan tautan penyimpanan ada | `php artisan storage:link` (sekali per lingkungan) | Tanpa itu foto dan QR tampil hitam. |
| 5 | Pastikan database dev sudah dimigrasi | `php artisan migrate` | Ada migrasi baru dari Fase 5. |

### 3.2 Opsi A: Wi-Fi yang sama

| No | Langkah | Perintah / cara | Catatan |
| --- | --- | --- | --- |
| A1 | Cari alamat IP PC | `ipconfig`, ambil IPv4 adapter Wi-Fi/LAN yang terhubung (mis. `10.10.30.47`) | Abaikan adapter virtual (VirtualBox, VMware). |
| A2 | Jalankan server di semua antarmuka | `php artisan serve --host=0.0.0.0 --port=8000` | Jangan memakai `composer dev` (ia mengikat ke 127.0.0.1 dan menyalakan Vite). |
| A3 | Izinkan port lewat Windows Firewall (jaringan Privat) | PowerShell admin: `New-NetFirewallRule -DisplayName "Laravel 8000 (uji)" -Direction Inbound -LocalPort 8000 -Protocol TCP -Action Allow -Profile Private` | Hapus setelah uji: `Remove-NetFirewallRule -DisplayName "Laravel 8000 (uji)"`. |
| A4 | Buka dari HP | `http://<IP-PC>:8000` di Chrome/Safari ponsel | `http://127.0.0.1` tanpa port milik Laragon/proyek lain, bukan proyek ini. |
| A5 | Masuk dengan akun uji | Lihat P2 | Kamera QR tidak jalan di HTTP; gunakan input manual nomor aset. |

### 3.3 Opsi B: Cloudflare Quick Tunnel (HTTPS)

`cloudflared` sudah terpasang di PC ini: `C:\Program Files (x86)\cloudflared\cloudflared.exe`.

| No | Langkah | Perintah / cara | Catatan |
| --- | --- | --- | --- |
| B1 | Persiapan umum (3.1) | | |
| B2 | Jalankan server lokal | `php artisan serve --host=127.0.0.1 --port=8000` | Biarkan jendela ini terbuka. |
| B3 | **Sementara** izinkan proxy tepercaya | Di `bootstrap/app.php`, dalam `->withMiddleware(function (Middleware $middleware): void {`, tambahkan `$middleware->trustProxies(at: '*');` | **Jangan di-commit.** Tanpa ini Laravel menyangka permintaan HTTP dan membuat tautan `http://` (peramban memblokir sebagai konten campuran, formulir dan pengalihan rusak). Hapus kembali setelah uji (B7). |
| B4 | Jalankan tunnel di jendela lain | `& "C:\Program Files (x86)\cloudflared\cloudflared.exe" tunnel --url http://127.0.0.1:8000` | Keluar alamat `https://<acak>.trycloudflare.com`. |
| B5 | Buka alamat itu dari HP (data seluler atau Wi-Fi mana pun) | | Kamera QR berfungsi di Android Chrome (izin kamera diminta). |
| B6 | Keamanan selama tunnel hidup | Siapa pun yang tahu alamatnya dapat membuka halaman masuk. Pakai data uji, kata sandi akun uji kuat bila perlu, dan matikan tunnel setelah selesai. | Jangan membuka tunnel pada database berisi data nyata. |
| B7 | Bersihkan | Tutup cloudflared (Ctrl+C), tutup server, HAPUS baris `trustProxies` dari `bootstrap/app.php`, `git status` harus bersih | Alamat tunnel mati otomatis saat cloudflared berhenti. |

### 3.4 Opsi C: Android lewat kabel USB

| No | Langkah | Perintah / cara | Catatan |
| --- | --- | --- | --- |
| C1 | Aktifkan mode pengembang di ponsel | Pengaturan > Tentang ponsel > ketuk Nomor build 7 kali; Opsi pengembang > Debugging USB | |
| C2 | Hubungkan ponsel ke PC dengan kabel data, izinkan debugging | | Windows mungkin perlu driver USB perangkat. |
| C3 | Jalankan server lokal | `php artisan serve --host=127.0.0.1 --port=8000` (setelah persiapan 3.1) | |
| C4 | Di Chrome desktop buka `chrome://inspect/#devices`, centang "Discover USB devices", klik "Port forwarding..." | Tambah aturan: port `8000` → `localhost:8000`, centang "Enable port forwarding" | |
| C5 | Di Chrome ponsel buka `http://localhost:8000` | Dianggap konteks aman: kamera QR berfungsi tanpa HTTPS | Sambungan putus bila kabel dicabut. |

### 3.5 Opsi D: emulasi di Chrome desktop

| No | Langkah | Cara | Catatan |
| --- | --- | --- | --- |
| D1 | Jalankan aplikasi seperti biasa (`composer dev`) | buka `http://127.0.0.1:8000` | Di sini Vite dev boleh menyala; hot reload berfungsi. |
| D2 | Buka DevTools dan mode perangkat | F12, lalu Ctrl+Shift+M | |
| D3 | Pilih ukuran | Responsive 360×640 (ponsel kecil), 390×844, 768×1024 (tablet) | Uji juga orientasi mendatar. |
| D4 | Aktifkan simulasi sentuh dan perlambat jaringan bila perlu | Throttling "Fast 3G" | Ini hanya pendekatan; selesaikan Gate dengan minimal satu uji di ponsel sungguhan. |

### 3.6 Masalah yang sering muncul

| Gejala | Penyebab umum | Perbaikan |
| --- | --- | --- |
| Halaman putih/kosong di HP, di PC normal | `public/hot` masih ada (Vite dev) atau aset belum dibangun | Hentikan `npm run dev`, hapus `public/hot`, jalankan `npm run build`. |
| HP tidak bisa menjangkau `http://<IP>:8000` | Firewall, jaringan berbeda, atau Wi-Fi memblokir antar-perangkat (isolasi klien) | Opsi A3, pastikan satu Wi-Fi, atau pindah ke Opsi B/C. |
| Formulir/login gagal atau tautan memakai `http://` lewat tunnel | Proxy tepercaya belum diizinkan | Langkah B3. |
| Sesi/cookie hilang saat berpindah alamat | Alamat berganti (IP vs localhost vs tunnel) | Gunakan satu alamat sepanjang uji, login ulang bila berganti. |
| Foto/QR hitam | Tautan penyimpanan belum dibuat | `php artisan storage:link`. |
| Kamera QR tidak meminta izin | Halaman HTTP selain `localhost` | Gunakan Opsi B atau C. |
| Perubahan kode tidak tampil di HP | Aset lama | `npm run build` ulang, muat ulang paksa di HP. |
| Layar Inertia menampilkan data tenant lama | Cache peramban/sesi | Muat ulang, atau keluar dan masuk lagi. |

---

## 4. Rekap hasil (diisi pemilik)

| Tanggal | Perangkat dan peramban | Opsi akses (A/B/C/D) | Uji yang selesai | Temuan penghalang | Temuan bukan penghalang | Keputusan |
| --- | --- | --- | --- | --- | --- | --- |
| | | | | | | |
