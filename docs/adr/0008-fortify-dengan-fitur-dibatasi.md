# ADR-0008: Laravel Fortify Dipakai dengan Fitur Dibatasi

- **Status**: Accepted
- **Mengamandemen**: [ADR-0003](0003-laravel-native-tenant-rbac.md) — baris yang menolak Breeze/Jetstream/Fortify
- **Terkait**: FR-21, ROADMAP §7 2.2 (Authentication), ROADMAP §17 12.1 (Security)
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
  Paket, migration, komponen, dan test-nya sengaja **dipertahankan**.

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
| `app/Providers/FortifyServiceProvider.php`            | `createUsersUsing`, `registerView`, `verifyEmailView` dihapus. `twoFactorChallengeView` dan `confirmPasswordView` dipertahankan (fitur ditunda, bukan dicabut) |
| `app/Http/Controllers/Settings/ProfileController.php` | Method `destroy()` dihapus, diganti komentar yang menyebut FR-21. Prop `mustVerifyEmail` dihapus                                                               |
| `routes/settings.php`                                 | Route `DELETE settings/profile` dihapus. Middleware `verified` dilepas                                                                                         |
| `routes/web.php`                                      | Middleware `verified` dilepas                                                                                                                                  |
| `resources/js/pages/auth/login.tsx`                   | Tautan "Sign up" dihapus                                                                                                                                       |
| `resources/js/pages/settings/profile.tsx`             | Blok verifikasi email dan komponen hapus-akun dihapus                                                                                                          |
| `tests/Feature/Settings/ProfileUpdateTest.php`        | Dua test hapus-akun dihapus; tiga test lain tetap                                                                                                              |

Test untuk fitur yang **ditunda** tidak disentuh: starter kit sudah menyediakan
`skipUnlessFortifyHas()` di `tests/TestCase.php`, sehingga test 2FA dan passkey otomatis
di-skip selama fiturnya mati, dan hidup kembali begitu dinyalakan.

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
