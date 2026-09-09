# Serah-Terima — menuju checkpoint 2.5 Authentication

**Ditulis:** 9 September 2026 · **Branch:** `feat/2.4-rbac` (dicabang dari `main` di `61cedb5`)
· **Working tree:** berisi perubahan 2.4 yang belum di-commit saat catatan ini ditulis

Catatan ini untuk sesi kerja berikutnya. Bacanya setelah `CLAUDE.md` dan `docs/INDEX.md`,
bukan sebagai penggantinya.

---

## 1. Posisi sekarang

**Checkpoint 2.4 RBAC selesai.** Kewajiban pengujian isolasi ADR-0001 **lunas** — kelima test
isolasi `docs/architecture/database-schema.md` §8 hijau.

**Rantai pemeriksaan, dan yang belum terbukti.** Tiga dari lima mata rantai dijalankan sendiri
di lingkungan agent:

```
vendor/bin/pint            lolos, 0 berkas
vendor/bin/phpstan analyse lolos, 0 error, level 7
php artisan test           60 test — 59 lulus, 1 todo (BR-152), 120 assertion
```

Dua sisanya — `php artisan migrate:fresh --seed` dan `npm run build` — **hanya dapat dijalankan
di Windows pemilik proyek** dan belum terbukti saat catatan ini ditulis. 2.4 tidak menyentuh
frontend sama sekali dan tidak menambah migration, jadi keduanya diperkirakan aman; tapi
"diperkirakan" bukan "terbukti". Jalankan dan lihat keluarannya sebelum merge.

**Berikutnya: checkpoint 2.5 Authentication.** Tidak terhalang — ADR-0008 menetapkan Fortify
dipakai dengan fitur dibatasi.

---

## 2. Yang dibuat di 2.4

| Berkas | Isi |
| --- | --- |
| `app/Support/Authorization/AbilityResolver.php` | Titik komputasi kapabilitas tunggal. Memoisasi satu request, `flush()`, `abilities()`, `has()`, `role()` |
| `app/Support/Authorization/TenantRoleAssignment.php` | Satu-satunya penulis `user_tenant_roles` + `user_tenant_role_events`. `grant`, `revoke`, `changeRole`, satu transaksi |
| `app/Exceptions/RoleAssignmentException.php` | Role kedua di tenant yang sama, dan pencabutan atas sesuatu yang tidak ada |
| `app/Providers/AppServiceProvider.php` | Binding `scoped` `AbilityResolver`, penyambungan ke Gate lewat `Gate::after` |
| `tests/Concerns/BuildsTenantRoles.php` | Perkakas bersama test RBAC: role + kapabilitasnya, pengguna + satu baris role per tenant |
| `tests/Feature/Authorization/AbilityResolverTest.php` | Bentuk jawaban resolver, termasuk perilaku memo dan `flush()` |
| `tests/Feature/Authorization/TenantRoleAssignmentTest.php` | Test isolasi §8 **no. 3** dan **no. 4** |
| `tests/Feature/Authorization/AbilityPerRequestTest.php` | Test isolasi §8 **no. 5**, plus middleware `can:` menolak 403 |
| `tests/Feature/Authorization/PartnerMasterRestrictionTest.php` | Test `todo` penanda lubang BR-152 |

Dokumen yang ikut berubah: `CLAUDE.md`, `docs/ROADMAP.md` (§20, §23, §24),
`docs/architecture/database-schema.md` §8, `docs/adr/0003-laravel-native-tenant-rbac.md`
(bagian Klarifikasi bertanggal — teks Decision tidak disentuh).

---

## 3. Empat keputusan yang dijawab pemilik proyek di awal 2.4

Semuanya jawaban pemilik, bukan kesimpulan sendiri.

1. **`MenuBuilder` ditunda ke 2.9.** Penegak wewenangnya — `Gate` dan middleware `can:` —
   sudah berdiri sejak 2.4 dan tidak bergantung pada menu. Pengiriman `abilities` lewat props
   Inertia ikut ditunda ke sana, satu paket tampilan. 2.4 karena itu nol UI, seperti 2.3.
2. **Memoisasi satu request diizinkan** untuk `AbilityResolver`, lewat binding `scoped`.
3. **Test isolasi no. 5 memakai route probe di dalam test**, pola yang sama dengan
   `TenantContextTest` di 2.3.
4. **BR-152 ditahan**, dengan lubangnya ditandai satu test `todo`.

---

## 4. Keputusan implementasi yang perlu diketahui sebelum menambah apa pun

- **Gate disambungkan lewat `Gate::after`, bukan `before` atau `define` per kode.**
  `Gate::before` menang atas Policy, sehingga Policy pembatas seperti BR-152 tidak akan pernah
  dipanggil. `Gate::define` per kode menuntut daftar kode dibaca dari tabel `permissions` di
  setiap request hanya untuk mendaftarkan gate.
- **Karena itu Policy diputuskan lebih dulu daripada kepemilikan kapabilitas.** Setiap Policy
  yang ditulis kelak **wajib memeriksa sendiri** kepemilikan kapabilitasnya lalu menambahkan
  batasannya. Policy yang hanya memeriksa tenant akan membuka akses bagi role yang tidak
  memegang kapabilitas itu. Ini jebakan paling mudah dilanggar di seluruh 2.4.
- **Setiap penulis `user_tenant_roles` wajib memanggil `AbilityResolver::flush()`** di request
  yang sama. `TenantRoleAssignment` sudah melakukannya. Tanpa itu, pemanggil berikutnya di
  request yang sama membaca hasil basi.
- **Mencabut berarti barisnya dihapus.** `user_tenant_roles` tidak punya `revoked_at` dan tidak
  memakai soft delete; ia menyimpan keadaan sekarang saja. Seluruh riwayat hidup di
  `user_tenant_role_events`. Karena itu `grant()` mencatat `reactivated`, bukan `granted`, bila
  pasangan pengguna-tenant itu sudah punya riwayat.
- **`AbilityResolver` mengembalikan array kosong untuk keadaan tak berwenang** — tanpa tenant
  aktif, akun nonaktif, atau tanpa baris role di tenant aktif. Kosong tidak pernah berarti
  "semua boleh".
- **`TenantRoleAssignment` tidak memeriksa wewenang pemanggilnya.** Yang menjaga bahwa hanya
  Admin boleh memanggilnya adalah Gate `user-role.manage` di titik panggil, nanti di SCR-M04.

---

## 5. Utang terbuka — tercatat, bukan terlupa

| Hal | Keadaan |
| --- | --- |
| **Lima test isolasi §8** | **Lunas.** No. 1 di 2.3, no. 2 di 2.2, no. 3/4/5 di 2.4. Kewajiban ADR-0001 terpenuhi |
| **BR-152 Mitra khusus Admin SY** | Masih terbuka, sengaja. Admin Stasi dan Kapel lulus `master.partner.manage` sampai Policy-nya lahir di Group G. Penandanya test `todo` di `PartnerMasterRestrictionTest.php` |
| **`MenuBuilder` + `abilities` props Inertia** | Dipindah ke 2.9 Application Shell |
| **ADR-0009** palet tema gelap | Masih `Proposed`. Nilainya turunan dari palet terang, belum ditinjau di layar |
| **Komponen scaffold vs fondasi** | `resources/js/components/input-error.tsx` masih `text-red-600` alih-alih `text-destructive`. Kemungkinan ada yang lain |
| **AD-01 bundler** | `docs/architecture/overview.md` masih menulis bundler "sengaja belum diputuskan", padahal Vite dipakai sejak scaffold |
| **D-03, D-04, D-05** | Tiga isu skema ditunda ke Group K, F, dan L. Analisis lengkap di `database-schema.md` §7 |
| **§9 4.11 pembaca invoice** | Kemungkinan pindah dari OCR lokal ke Gemini. `GEMINI_API_KEY` sudah ada di `.env`, belum dipakai. Butuh revisi NFR-09 dan AD-10. Group C |
| **Issue #1** | Checkpoint 2.2 masih terbuka padahal sudah ter-merge sejak `2575e23` |

---

## 6. Hal teknis yang menghemat waktu

**Urutan `Gate` sudah diperiksa langsung di kode framework, bukan dari ingatan.**
`Gate::raw()` memanggil `before` dulu dan langsung mengembalikan nilainya bila bukan null;
`callAfterCallbacks()` memakai `$result ??= $afterResult`, sehingga `after` hanya mengisi
ketika belum ada yang memutuskan. Itulah yang membuat `after` menjadi lapis kapabilitas yang
benar dan `before` menjadi salah. Bila ragu lagi kelak, berkasnya
`vendor/laravel/framework/src/Illuminate/Auth/Access/Gate.php`.

**Ability yang tidak dikenal berakhir `false`, bukan error.** `resolveAuthCallback()`
mengembalikan closure kosong bila tidak ada Policy maupun ability terdaftar, jadi
`Gate::allows('kode-yang-tidak-ada')` menolak. Default-nya aman.

**Test `todo` ditulis gaya Pest, bukan kelas PHPUnit.** `it('...')->todo()` di dalam berkas
`tests/Feature/`. Hasilnya terhitung `skipped` di `php artisan test`, jadi pengingatnya muncul
setiap kali rantai dijalankan tanpa membuat suite merah.

**Session pada dua request berurutan harus dibuat identik lewat `withSession()`.** Itu yang
membuat test isolasi no. 5 membuktikan sesuatu: bila session dibiarkan berbeda, perubahan hasil
bisa saja datang dari session, bukan dari perhitungan ulang.

**Route probe untuk `can:` cukup `Route::middleware(['web', 'can:asset.manage'])` di `setUp()`.**
Alias `can` sudah terdaftar bawaan Laravel; tidak perlu ditambah di `bootstrap/app.php`.

**PHP tidak ada di lingkungan agent maupun di VM jembatan ke Windows.** Yang berhasil di sesi
ini: `git archive` sumber repo + `tar` direktori `vendor/` dari Windows, keduanya disalin ke
container agent, lalu `pint`/`phpstan`/`php artisan test` dijalankan di sana dengan
`composer.lock` yang sama persis. `composer install` di container **gagal** — unduhan ke
`api.github.com` putus di proxy. Menyalin `vendor/` jauh lebih cepat dan lebih setia.

**Satu berkas yang harus ikut disalin: `public/build/manifest.json`.** Tanpa itu, 7 test
scaffold gagal dengan `ViteManifestNotFoundException` dan terlihat seperti kerusakan padahal
bukan.

**PHP di container agent 8.4, di Windows 8.3.** Belum pernah menimbulkan beda hasil, tapi ini
alasan hasil dari container tidak menggantikan pemeriksaan di Windows.

**Izin hapus berkas diminta sekali per sesi**, lewat aplikasi Claude di Windows. Tanpa itu
`.git/index.lock` yang tertinggal tidak dapat dibersihkan dan perintah git berikutnya gagal
dengan `cannot lock ref`. Minta izinnya di awal, jangan menambal dengan `mv`.

---

## 7. Keadaan repositori

| Hal | Keadaan |
| --- | --- |
| Remote | `https://github.com/timotiushadi/claude-inventaris-yakobus.git` |
| Default branch | `main`, terakhir di `61cedb5` |
| Branch kerja | `feat/2.4-rbac` |
| Issue | `#1` Checkpoint 2.2 masih terbuka meski sudah ter-merge |
| Repositori lama | `v-Inventaris-Yakobus` masih memegang salinan kode. Jangan dihapus sampai yakin repo ini utuh |

---

## 8. Aturan kerja yang berlaku

Dari `CLAUDE.md` dan `ROADMAP` §22 — terbukti berguna empat sesi berturut-turut:

- Rencanakan dan minta persetujuan sebelum eksekusi besar. Jangan langsung eksekusi.
- Menemukan konflik antar dokumen: **STOP, laporkan, jangan mengarang aturan.**
- Sumber dokumen tidak menjawab sesuatu: **katakan, jangan diisi sendiri.** Empat pertanyaan
  terbuka di awal 2.4 diselesaikan begitu, dan itu yang membuat 2.4 tidak perlu dibongkar ulang.
- Commit dipisah per maksud. Jangan mencampur perubahan kode dengan format ulang.
- ADR berstatus Accepted tidak dibuka ulang hanya karena implementasi jadi lebih mudah.
  Yang tidak dijawab ADR boleh dilengkapi sebagai klarifikasi bertanggal, bukan sebagai
  perubahan bagian Decision.
- **Jangan percaya klaim hijau dari catatan** — termasuk catatan ini. Jalankan sendiri rantai
  pemeriksaan di awal sesi, sebelum menambah apa pun.
