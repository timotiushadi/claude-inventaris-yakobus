# Serah-Terima — menuju checkpoint 2.6 Tenant Selection

**Ditulis:** 10 September 2026 · **Branch:** `feat/2.5-authentication` (dicabang dari `main` di `b9972ae`)

Catatan ini untuk sesi kerja berikutnya. Bacanya setelah `CLAUDE.md` dan `docs/INDEX.md`,
bukan sebagai penggantinya.

---

## 1. Posisi sekarang

**Checkpoint 2.5 Authentication selesai.** Kelima mata rantai pemeriksaan dijalankan sendiri
di awal sesi pada baseline `b9972ae`, dan dijalankan lagi setelah seluruh perubahan:

```
vendor/bin/pint             lolos, 0 berkas
vendor/bin/phpstan analyse  lolos, 0 error, level 7
php artisan test            70 test — 69 lulus, 1 todo (BR-152), 149 assertion
php artisan migrate:fresh --seed  lolos, 11 migration, 4 seeder
npm run build               lolos
npm run check               lolos, 0 lint error, format bersih
```

Angka pemeriksa matriks cocok: 3 tenant / 7 role / 36 permission / 88 role_permissions.

**Berbeda dari sesi 2.4, kelimanya dijalankan di container agent, bukan di Windows.**
Alasannya di §6 — catatan handoff 2.4 tentang PHP sudah usang.

**Berikutnya: checkpoint 2.6 Tenant Selection.** Tidak terhalang.

---

## 2. Yang dibuat di 2.5

| Berkas | Isi |
| --- | --- |
| `app/Providers/FortifyServiceProvider.php` | `Fortify::authenticateUsing()` — verifikasi kredensial, lalu tolak `is_active` false dengan pesan eksplisit |
| `app/Http/Middleware/EnsureAccountIsActive.php` | Memutus sesi yang akunnya dinonaktifkan di tengah jalan: logout, invalidasi sesi, token CSRF dibangkitkan ulang |
| `bootstrap/app.php` | `EnsureAccountIsActive` di grup `web`, sebelum `ResolveTenantContext` |
| `lang/id/auth.php` · `validation.php` · `ui.php` | Berkas bahasa Indonesia. `validation.php` sengaja sebagian |
| `resources/js/lib/translations.ts` | Helper `useTranslation()`, ±45 baris, tanpa paket npm baru |
| `app/Http/Middleware/HandleInertiaRequests.php` | Prop bersama `locale` dan `translations` (grup `ui` saja) |
| `resources/js/pages/auth/login.tsx` | Teks lewat `useTranslation()`; panel status memakai pola "Panel penegas" fondasi |
| `resources/js/layouts/auth-layout.tsx` | Menerjemahkan `title`/`description` yang datang sebagai kunci |
| `resources/js/components/input-error.tsx` | `text-red-600` → `text-destructive` |
| `resources/js/types/ui.ts` · `global.d.ts` | Tipe `Translations`, ditambahkan ke `sharedPageProps` |
| `phpunit.xml` | `APP_LOCALE=id` dan `APP_FALLBACK_LOCALE=en` dipatok |
| `tests/Feature/Auth/InactiveAccountTest.php` | Lima test akun nonaktif |
| `tests/Feature/Auth/AuthenticationTest.php` | Tiga test tambahan: regenerasi sesi login, regenerasi sesi logout, layar berbahasa Indonesia |
| `tests/Feature/Tenancy/TenantContextTest.php` | Satu test disesuaikan, satu test baru — lihat §5 |

Dokumen yang ikut berubah: `CLAUDE.md`, `docs/ROADMAP.md` (§20, §23, §24),
`docs/adr/0008-fortify-dengan-fitur-dibatasi.md` (klarifikasi bertanggal — teks Decision
tidak disentuh), `docs/adr/0010-bahasa-antarmuka-dan-lokalisasi.md` (baru),
`docs/CONTEXT_VALIDATION_CONFLICTS.md`.

---

## 3. Tujuh keputusan yang dijawab pemilik proyek di awal 2.5

Semuanya jawaban pemilik, bukan kesimpulan sendiri.

1. **Tujuan setelah login tetap `/dashboard`.** Pengalihan yang sadar-tenant milik 2.6.
2. **Akun nonaktif ditolak di lapis autentikasi, pesannya eksplisit** — bukan "email atau
   kata sandi salah". Sistem ini tidak punya registrasi publik, jadi daftar emailnya bukan
   rahasia; kejelasan bagi petugas lebih berharga daripada perlindungan enumerasi.
3. **Penonaktifan di tengah sesi memutus sesinya**, lewat middleware, tidak menunggu
   `SESSION_LIFETIME` habis.
4. **Rate limiting tetap lima per menit** per email + IP.
5. **Bahasa antarmuka Indonesia lewat berkas `lang/id/`**, bukan teks langsung di komponen.
6. **Prototipe SCR-A01 yang hilang ditutup sebagai gap permanen**; layar dibangun dari
   `FOUNDATION.md`.
7. **"Remember me" dipertahankan.**

---

## 4. Keputusan implementasi yang perlu diketahui sebelum menambah apa pun

- **Rate limiter login menghitung setiap request, bukan setiap kegagalan.** Karena
  `config('fortify.limiters.login')` terisi, `EnsureLoginIsNotThrottled` tidak dipasang di
  pipeline Fortify, dan yang membatasi adalah middleware `throttle:login` di route.
  Akibatnya penolakan akun nonaktif memakan jatah yang sama dengan percobaan menebak.
  Rencana kerja sempat menyatakan sebaliknya dan itu **salah**; dikoreksi di ADR-0008.
- **`EnsureAccountIsActive` berjalan sebelum `ResolveTenantContext`.** Akibatnya akun
  nonaktif tidak pernah mencapai route bertenant sama sekali. Test 2.3 yang membuktikan
  "akun nonaktif kehilangan semua tenant" lewat route karena itu tidak lagi bisa
  membuktikan apa pun — sekarang menguji `TenantAccess` langsung. Lihat §5.
- **Middleware ini tidak melindungi data; ia memutus sesi.** Yang melindungi data tetap
  `TenantAccess` dan `AbilityResolver`, yang sudah mengosongkan hak untuk akun nonaktif
  sejak 2.3 dan 2.4. Jangan mencopot salah satunya dengan alasan yang lain sudah ada.
- **Teks Indonesia tidak boleh ditulis langsung di komponen React** (ADR-0010). Kunci yang
  tidak ditemukan dikembalikan apa adanya, jadi kunci yang bocor terlihat saat ditinjau.
- **Judul layar auth adalah kunci, bukan teks.** `Page.layout` statis tidak dapat memanggil
  hook; `AuthLayout` yang menerjemahkan.
- **`lang/id/validation.php` sengaja tidak lengkap.** Aturan yang belum diterjemahkan muncul
  dalam bahasa Inggris, bukan sebagai galat. Periksa ini saat meninjau layar baru.

---

## 5. Satu test lama yang berubah maknanya

`tests/Feature/Tenancy/TenantContextTest::test_a_deactivated_account_loses_every_tenant_at_once`
sebelumnya membuktikan lewat route probe bahwa akun nonaktif tidak memegang tenant apa pun.
Sejak `EnsureAccountIsActive` dipasang, request itu dialihkan sebelum probe berjalan, jadi
route tidak lagi dapat membuktikan lapis tersebut.

Yang dilakukan: test itu **tidak dihapus**, tetapi dipindahkan sasarannya ke `TenantAccess`
langsung, dan satu test baru ditambahkan untuk lapis yang baru
(`test_a_deactivated_account_never_reaches_a_tenant_scoped_route`). Jaminan 2.3 tetap
punya testnya sendiri, terlepas dari urutan middleware.

---

## 6. Hal teknis yang menghemat waktu

**Catatan handoff 2.4 §6 tentang PHP sudah usang.** Yang benar: **PHP 8.4 ada di container
agent**; yang tidak punya PHP adalah VM jembatan ke Windows. Kelima mata rantai dapat
dijalankan sendiri di container tanpa menunggu pemilik proyek.

**Cara memindahkan repo**: `tar` sumber + `vendor/` + `public/build/manifest.json` dari
Windows, ±52 MB terkompresi, lalu ekstrak di container. `composer install` di container
tetap gagal — unduhan ke `api.github.com` putus di proxy.

**`npm run build` di container butuh cache font.** `fonts.bunny.net` diblokir proxy dengan
`403 Forbidden`, dan `laravel-vite-plugin` mengambil CSS font saat build. Salin
`node_modules/.cache/laravel-vite-plugin/fonts/` — 14 berkas, ±250 KB — dari Windows;
plugin membaca cache itu dan tidak menyentuh jaringan. `npm ci` sendiri berjalan normal,
registry npm tidak diblokir.

**MySQL di container harus MySQL 8, bukan MariaDB.** MariaDB 10.11 menolak
`utf8mb4_0900_ai_ci` dengan `Unknown collation`. Setelah memasang `mysql-server-8.0`,
jalankan dengan `--defaults-file` berisi konfigurasi minimal: berkas `provider_*.cnf` sisa
MariaDB di `/etc/mysql/mariadb.conf.d/` membuat `mysqld` gagal start dengan
`unknown variable 'provider_bzip2'`. `root@localhost` memakai autentikasi socket, jadi buat
pengguna terpisah untuk koneksi TCP.

**Izin hapus berkas diminta di awal sesi.** Tanpa itu `.git/index.lock` yang tertinggal
tidak dapat dibersihkan dan perintah git berikutnya gagal dengan `cannot lock ref 'HEAD'`.

**Test session id memakai `startSession()` lalu bandingkan `session()->getId()`.** Itu yang
membuat test regenerasi membuktikan sesuatu; menguji lewat cookie tidak dapat diandalkan
karena driver session saat test adalah `array`.

---

## 7. Utang terbuka — tercatat, bukan terlupa

| Hal | Keadaan |
| --- | --- |
| **Lima test isolasi §8** | **Lunas** sejak 2.4 |
| **BR-152 Mitra khusus Admin SY** | Masih terbuka, sengaja. Penandanya test `todo` di `PartnerMasterRestrictionTest.php` |
| **Layar auth lain belum diterjemahkan** | Lupa kata sandi, atur ulang kata sandi, konfirmasi kata sandi masih berbahasa Inggris. Di luar cakupan 2.5; ikut checkpoint yang memilikinya |
| **`MenuBuilder` + `abilities` props Inertia** | Di 2.9 Application Shell |
| **ADR-0009** palet tema gelap | Masih `Proposed`. Belum ditinjau di layar |
| **Komponen scaffold vs fondasi** | `input-error.tsx` sudah ditutup di 2.5. Kemungkinan ada berkas lain yang belum ikut |
| **AD-01 bundler** | `docs/architecture/overview.md` masih menulis bundler "sengaja belum diputuskan", padahal Vite dipakai sejak scaffold |
| **D-03, D-04, D-05** | Tiga isu skema ditunda ke Group K, F, dan L |
| **§9 4.11 pembaca invoice** | Kemungkinan pindah ke Gemini. Group C |
| **Issue #1** | Checkpoint 2.2 masih terbuka padahal sudah ter-merge |
| **Prototipe Grup A+B** | Gap permanen, ditutup 10 September 2026 |

---

## 8. Keadaan repositori

| Hal | Keadaan |
| --- | --- |
| Remote | `https://github.com/timotiushadi/claude-inventaris-yakobus.git` |
| Default branch | `main`, terakhir di `b9972ae` |
| Branch kerja | `feat/2.5-authentication` |
| Issue | `#12` checkpoint 2.5; `#1` checkpoint 2.2 masih terbuka meski sudah ter-merge |

---

## 9. Aturan kerja yang berlaku

Dari `CLAUDE.md` dan `ROADMAP` §22 — terbukti berguna lima sesi berturut-turut:

- Rencanakan dan minta persetujuan sebelum eksekusi besar. Jangan langsung eksekusi.
- Menemukan konflik antar dokumen: **STOP, laporkan, jangan mengarang aturan.**
- Sumber dokumen tidak menjawab sesuatu: **katakan, jangan diisi sendiri.** Tujuh pertanyaan
  terbuka di awal 2.5 diselesaikan begitu.
- Commit dipisah per maksud. Jangan mencampur perubahan kode dengan format ulang.
- ADR berstatus Accepted tidak dibuka ulang hanya karena implementasi jadi lebih mudah.
- **Jangan percaya klaim hijau dari catatan** — termasuk catatan ini. Jalankan sendiri rantai
  pemeriksaan di awal sesi, sebelum menambah apa pun. Catatan 2.4 menyatakan PHP tidak ada di
  lingkungan agent; itu ternyata salah, dan hanya ketahuan karena diperiksa sendiri.
