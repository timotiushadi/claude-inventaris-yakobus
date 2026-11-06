# ADR-0008: Laravel Fortify Dipakai dengan Fitur Dibatasi

- **Status**: Accepted
- **Mengamandemen**: [ADR-0003](0003-laravel-native-tenant-rbac.md) — baris yang menolak Breeze/Jetstream/Fortify
- **Terkait**: FR-21, ROADMAP §7 2.2 (Authentication), ROADMAP §17 12.1 (Security), [ADR-0013](0013-akses-vendor.md) (Portal Vendor bukan fitur Fortify dan tidak memakai guard autentikasi; ADR ini tidak berubah)
- **Sumber**: Keputusan eksplisit user (7 September 2026), atas analisis konflik B-Fortify

## Context

Scaffold `1cf03e7` memakai starter kit Laravel yang membawa `laravel/fortify ^1.37.2`,
`@laravel/passkeys`, serta migration `create_passkeys_table` dan
`add_two_factor_columns_to_users_table`.

[ADR-0003](0003-laravel-native-tenant-rbac.md) menolaknya dengan **satu alasan**:

> _"Breeze / Jetstream / Fortify — Semuanya membawa alur registrasi publik, yang dilarang
> FR-21 (akun hanya dibuat Admin)."_

Penelusuran kode menemukan dua pelanggaran FR-21 yang aktif:

| #   | Pelanggaran                              | Wujud                                                                                     |
| --- | ---------------------------------------- | ----------------------------------------------------------------------------------------- |
| 1   | Registrasi publik hidup                  | `Features::registration()`, `Fortify::registerView`, `CreateNewUser`, `auth/register.tsx` |
| 2   | Pengguna dapat menghapus akunnya sendiri | `Route::delete('settings/profile')` → `ProfileController::destroy`                        |

Yang kedua tidak pernah disebut ADR-0003, dan justru lebih merusak: FR-21 menyatakan
_"Hapus pengguna TIDAK tersedia. Pengguna yang pernah melakukan transaksi atau
menandatangani dokumen wajib tetap terbaca namanya."_ Menghapus baris `users` memutus
nama penandatangan pada BA Penghapusan, BA Rekap Audit, dan PO.

Pertimbangan yang menentukan: alasan penolakan ADR-0003 menyasar **registrasi publik**,
dan itu satu baris konfigurasi — bukan sifat yang melekat pada paketnya. Sementara itu
Fortify sudah menyediakan hal yang justru diminta ROADMAP §7 2.2: rate limiting, session
regeneration, safe session invalidation, dan konfirmasi password. Menolak seluruh paket
demi satu baris berarti menulis ulang lima mekanisme keamanan yang sudah teruji.

## Decision

**Fortify tetap dipakai.** Alasan penolakan ADR-0003 ditutup lewat konfigurasi, bukan
lewat penggantian paket. Status tiap fitur ditetapkan eksplisit:

| Fitur                                        | Keputusan             | Dasar                                                                                                                     |
| -------------------------------------------- | --------------------- | ------------------------------------------------------------------------------------------------------------------------- |
| Login + rate limiting + session regeneration | **Pakai**             | Diminta ROADMAP §7 2.2                                                                                                    |
| Reset password                               | **Pakai**             | Berguna, tidak melanggar aturan mana pun                                                                                  |
| Konfirmasi password                          | **Pakai**             | Dipakai halaman keamanan                                                                                                  |
| **Registrasi publik**                        | **Dilarang permanen** | FR-21 — akun hanya dibuat Admin                                                                                           |
| **Hapus akun sendiri**                       | **Dilarang permanen** | FR-21 — hapus pengguna tidak tersedia                                                                                     |
| **Verifikasi email**                         | **Dilarang**          | Akun dibuat Admin, alamat email sudah diketahui. Verifikasi hanya menambah langkah tanpa manfaat                          |
| Two-factor authentication                    | **Ditunda**           | Tidak diminta requirement, tapi juga tidak melanggar. Dimatikan sekarang; diputuskan menjelang go-live (ROADMAP §17 12.1) |
| Passkeys                                     | **Ditunda**           | Alasan sama                                                                                                               |

Perbedaan **dilarang** dan **ditunda** bersifat mengikat:

- _Dilarang_ — mengaktifkannya kembali butuh ADR baru yang mencabut FR-21. Kode
  pendukungnya dihapus, bukan sekadar dimatikan.
- _Ditunda_ — cukup dinyalakan di `config/fortify.php` bila nanti diputuskan dipakai.
  Paket dan migration sengaja **dipertahankan**.

> **Amandemen 9 September 2026 — lihat §Amandemen di bawah.** Rumusan asli juga
> mempertahankan komponen React dan test-nya. Itu terbukti tidak dapat dijalankan;
> keduanya sudah dicopot.

## Perubahan yang dilakukan

### Konfigurasi

`config/fortify.php` — hanya `Features::resetPasswords()` yang tersisa aktif. Fitur lain
dihapus dari array, disertai komentar yang menyebut status masing-masing beserta pasalnya,
supaya tidak dinyalakan ulang tanpa sadar.

### Berkas dihapus

| Berkas                                                | Alasan                                      |
| ----------------------------------------------------- | ------------------------------------------- |
| `app/Actions/Fortify/CreateNewUser.php`               | Jalur pembuatan akun oleh pendaftar sendiri |
| `app/Http/Requests/Settings/ProfileDeleteRequest.php` | Hapus akun sendiri                          |
| `resources/js/pages/auth/register.tsx`                | Halaman registrasi                          |
| `resources/js/pages/auth/verify-email.tsx`            | Halaman verifikasi email                    |
| `resources/js/components/delete-user.tsx`             | Blok "hapus akun" pada halaman profil       |
| `tests/Feature/Auth/RegistrationTest.php`             | Menguji fitur yang dilarang                 |
| `tests/Feature/Auth/EmailVerificationTest.php`        | Sama                                        |
| `tests/Feature/Auth/VerificationNotificationTest.php` | Sama                                        |

### Berkas diubah

| Berkas                                                | Perubahan                                                                                                                                                      |
| ----------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `app/Providers/FortifyServiceProvider.php`            | `createUsersUsing`, `registerView`, `verifyEmailView` dihapus. `confirmPasswordView` dipertahankan. `twoFactorChallengeView` dan rate limiter `two-factor`/`passkeys` ikut dihapus pada amandemen 9 September 2026 |
| `app/Http/Controllers/Settings/ProfileController.php` | Method `destroy()` dihapus, diganti komentar yang menyebut FR-21. Prop `mustVerifyEmail` dihapus                                                               |
| `routes/settings.php`                                 | Route `DELETE settings/profile` dihapus. Middleware `verified` dilepas                                                                                         |
| `routes/web.php`                                      | Middleware `verified` dilepas                                                                                                                                  |
| `resources/js/pages/auth/login.tsx`                   | Tautan "Sign up" dihapus                                                                                                                                       |
| `resources/js/pages/settings/profile.tsx`             | Blok verifikasi email dan komponen hapus-akun dihapus                                                                                                          |
| `tests/Feature/Settings/ProfileUpdateTest.php`        | Dua test hapus-akun dihapus; tiga test lain tetap                                                                                                              |

Test untuk fitur yang ditunda semula tidak disentuh, mengandalkan
`skipUnlessFortifyHas()` di `tests/TestCase.php`. Lihat amandemen di bawah.

## Consequences

- Checkpoint 2.5 Authentication tidak lagi terhalang.
- Penonaktifan akun nanti dilakukan lewat kolom `users.is_active` (lihat
  `docs/architecture/database-schema.md` §6.2), **bukan** penghapusan baris.
- Pembuatan akun oleh Admin dibangun di modul kelola pengguna (SCR-M01…M05, Group M),
  bukan lewat jalur Fortify.
- Middleware `verified` tidak lagi dipakai di mana pun. Model `User` memang tidak
  mengimplementasikan `MustVerifyEmail`, sehingga tidak ada perubahan perilaku.
- Berkas di `resources/js/actions/` dan `resources/js/routes/` dihasilkan Laravel
  Wayfinder dari daftar route. Setelah perubahan ini, keduanya perlu dibangkitkan ulang
  agar `register` dan `profile.destroy` hilang dari helper yang dihasilkan.
- Bila suatu saat 2FA atau passkey diputuskan dipakai, cukup tambahkan kembali barisnya
  di `config/fortify.php` — tidak perlu memasang ulang paket atau menulis ulang UI.

## Do not reopen

Registrasi publik, verifikasi email, dan hapus akun sendiri **tidak dibuka kembali** hanya
karena implementasi jadi lebih mudah. Ketiganya terikat FR-21. Bila requirement berubah,
yang diubah lebih dulu adalah PRD-nya, lalu ADR baru — bukan konfigurasinya.

## Referensi

- [ADR-0003](0003-laravel-native-tenant-rbac.md) — RBAC Laravel-native, memuat baris penolakan yang diamandemen di sini
- `docs/prd/10-multi-tenant-user-akses.md` — FR-21 Pengelolaan Pengguna, Role & Akses
- `docs/ROADMAP.md` §25 — pencatatan blocker B-Fortify

---

## Amandemen 9 September 2026 — komponen 2FA dan passkey dicopot

**Sumber:** keputusan eksplisit user, setelah `npm run build` gagal.

### Apa yang salah pada rumusan awal

ADR ini semula menyatakan two-factor dan passkey "ditunda, bukan dicabut": fiturnya
dimatikan di `config/fortify.php`, tetapi paket, migration, komponen React, dan
test-nya dipertahankan supaya menyalakannya kembali cukup satu baris.

Bagian **backend** memang berhasil begitu — `skipUnlessFortifyHas()` melewati test
selama fiturnya mati. Bagian **frontend tidak bisa**, dan ini baru terlihat setelah
`php artisan wayfinder:generate` dijalankan.

Laravel Wayfinder hanya membangkitkan helper untuk route yang **terdaftar**. Fitur
mati berarti route hilang, dan tujuh berkas yang mengimpornya gagal dikompilasi:

| Berkas | Impor yang hilang |
| --- | --- |
| `components/manage-two-factor.tsx` | `@/routes/two-factor` |
| `components/two-factor-recovery-codes.tsx` | `@/routes/two-factor` |
| `components/two-factor-setup-modal.tsx` | `@/routes/two-factor` |
| `hooks/use-two-factor-auth.ts` | `@/routes/two-factor` |
| `pages/auth/two-factor-challenge.tsx` | `@/routes/two-factor/login` |
| `components/manage-passkeys.tsx` | `Laravel/Passkeys/…` |
| `pages/auth/confirm-password.tsx` | `Laravel/Passkeys/…` |

Impor TypeScript bersifat statis — tidak ada padanan `skipUnlessFortifyHas()` di sisi
klien. Jadi "ditunda tapi komponennya dipertahankan" bukan keadaan yang bisa berdiri:
salah satu harus mengalah.

### Keputusan

Komponen frontend 2FA dan passkey **dicopot**. Fiturnya tetap berstatus *ditunda*, dan
itu kini berarti: mati di config, tanpa UI.

Alasan yang menentukan: **tidak ada yang hilang.** Seluruh berkas masih tersimpan di
riwayat git pada commit `fbed5a9^`. Bila 2FA nanti diputuskan dipakai, fiturnya
dinyalakan di config dan komponennya dipulihkan dari sana — bukan ditulis ulang.

### Dicopot

| Berkas | |
| --- | --- |
| `resources/js/components/manage-two-factor.tsx` | UI kelola 2FA |
| `resources/js/components/two-factor-recovery-codes.tsx` | kode pemulihan |
| `resources/js/components/two-factor-setup-modal.tsx` | modal pemasangan |
| `resources/js/components/manage-passkeys.tsx` | UI kelola passkey |
| `resources/js/components/passkey-item.tsx` · `passkey-register.tsx` · `passkey-verify.tsx` | pendukung passkey |
| `resources/js/hooks/use-two-factor-auth.ts` | hook 2FA |
| `resources/js/pages/auth/two-factor-challenge.tsx` | layar tantangan 2FA |
| `app/Http/Requests/Settings/TwoFactorAuthenticationRequest.php` | hanya dipakai halaman keamanan untuk 2FA |
| `tests/Feature/Auth/TwoFactorChallengeTest.php` | menguji layar yang sudah tidak ada |

### Diubah

| Berkas | Perubahan |
| --- | --- |
| `pages/settings/security.tsx` | Bagian 2FA dan passkey dibuang; ganti kata sandi tetap |
| `pages/auth/confirm-password.tsx` | Blok "Confirm with passkey" dibuang; konfirmasi kata sandi tetap |
| `pages/auth/login.tsx` | `PasskeyVerify` dibuang |
| `pages/welcome.tsx` | Tautan Register dibuang — terlewat pada commit `fbed5a9` |
| `SecurityController` | Prop `canManageTwoFactor`, `canManagePasskeys`, `passkeys`, `twoFactorEnabled`, `requiresConfirmation` dibuang. Kini hanya mengirim `passwordRules` |
| `FortifyServiceProvider` | `twoFactorChallengeView` dan rate limiter `two-factor` serta `passkeys` dibuang |
| `routes/settings.php` | Route `.well-known/passkey-endpoints` dibuang |
| `tests/Feature/Settings/SecurityTest.php` | Sisa dua tes kata sandi |
| `tests/Feature/Auth/AuthenticationTest.php` | Tes pengalihan ke layar 2FA dibuang |
| `resources/js/types/auth.ts` | Tipe `Passkey`, `TwoFactorSetupData`, `TwoFactorSecretKey`, dan field `two_factor_enabled` dibuang |

### Sengaja dipertahankan

- `laravel/fortify` di `composer.json` dan `@laravel/passkeys` di `package.json`
- Migration `create_passkeys_table` dan `add_two_factor_columns_to_users_table`
- Trait `PasskeyAuthenticatable` dan `TwoFactorAuthenticatable` beserta antarmuka
  `PasskeyUser` pada `app/Models/User.php`
- State factory `UserFactory::withTwoFactor()`

Alasannya satu: kolomnya masih ada di skema. Mencopot trait sambil membiarkan kolom
justru menciptakan ketidaksesuaian antara model dan tabel. Pembersihan penuh berarti
migration yang menghapus kolom — pekerjaan tersendiri, bukan bagian keputusan ini.

### Pelajaran yang perlu diingat

Untuk fitur Fortify mana pun sesudah ini: mematikannya di config **selalu** menghapus
route-nya, dan setiap berkas frontend yang mengimpor route itu akan gagal build.
Periksa sisi klien sebelum menyatakan sebuah fitur "ditunda tapi dipertahankan".

---

## Klarifikasi 10 September 2026 — penanganan akun nonaktif dan sesi

**Sumber:** keputusan eksplisit user pada awal checkpoint 2.5, atas empat pertanyaan yang
tidak dijawab dokumen sumber mana pun. Bagian **Decision** di atas tidak disentuh.

ADR ini menetapkan Fortify dipakai dengan fitur dibatasi, tetapi tidak mengatur bagaimana
akun nonaktif diperlakukan — padahal `users.is_active` sudah ada sejak checkpoint 2.2 dan
ROADMAP §7 2.2 menuntut "inactive user handling". Empat hal berikut mengisi celah itu.

### 1. Akun nonaktif ditolak di lapis autentikasi, bukan hanya otorisasi

`Fortify::authenticateUsing()` memverifikasi kredensial lebih dulu, lalu menolak akun
dengan `is_active` false. Menolaknya hanya di lapis otorisasi akan membuat akun mati tetap
memegang sesi yang seluruh tombolnya menolak.

### 2. Pesannya eksplisit, bukan generik

"Akun ini dinonaktifkan. Hubungi Admin paroki untuk mengaktifkannya kembali." — bukan
"Email atau kata sandi tidak cocok."

Alasan: sistem ini tidak punya registrasi publik (FR-21), jadi daftar emailnya bukan
rahasia, dan penebak sandi harus sudah mengetahui alamatnya lebih dulu. Kejelasan bagi
petugas sekretariat lebih berharga daripada perlindungan enumerasi yang di sini hampir
tidak bernilai.

### 3. Penonaktifan di tengah sesi memutus sesinya, tidak menunggu kedaluwarsa

Middleware `EnsureAccountIsActive` memaksa logout, menginvalidasi sesi, dan membangkitkan
ulang token CSRF pada request berikutnya. Dipasang sebelum `ResolveTenantContext` supaya
konteks tenant tidak pernah dihitung untuk akun yang sudah mati.

Ini yang dimaksud ROADMAP §7 2.2 dengan "safe session invalidation": tanpa itu, pencabutan
baru berlaku setelah `SESSION_LIFETIME` habis — dua jam pada setelan sekarang.

### 4. Rate limiting tetap lima per menit per email + IP

Tidak ada NFR yang menuntut angka lain. Kuncinya per email, bukan per IP saja, sehingga
satu orang yang salah ketik tidak ikut mengunci rekannya di komputer sekretariat yang sama.

> **Koreksi yang ditemukan saat implementasi.** Rencana kerja sempat menyatakan bahwa
> penolakan akun nonaktif tidak memakan jatah rate limit, karena kata sandinya benar dan
> itu bukan percobaan menebak. **Itu salah.** Karena `config('fortify.limiters.login')`
> terisi, `EnsureLoginIsNotThrottled` tidak dipasang di pipeline Fortify
> (`AuthenticatedSessionController::loginPipeline`), dan yang membatasi adalah middleware
> `throttle:login` di route — yang menghitung **setiap request** sebelum pipeline berjalan.
> Melempar pengecualian dari `authenticateUsing` tidak melewatkan hitungan itu. Perilaku
> sebenarnya dikunci oleh test `test_inactive_login_attempts_share_the_same_rate_limit`.

### Yang tidak berubah

"Remember me" **dipertahankan** apa adanya dari starter kit. Tujuan setelah login berhasil
tetap `/dashboard` (`config('fortify.home')`); pengalihan yang sadar-tenant adalah milik
checkpoint 2.6 Tenant Selection, bukan checkpoint ini.
