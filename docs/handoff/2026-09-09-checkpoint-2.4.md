# Serah-Terima — menuju checkpoint 2.4 RBAC

**Ditulis:** 9 September 2026 · **HEAD saat ditulis:** `09033cd` pada `feat/2.3-tenant-context`
· **Working tree:** bersih

Catatan ini untuk sesi kerja berikutnya. Bacanya setelah `CLAUDE.md` dan `docs/INDEX.md`,
bukan sebagai penggantinya.

---

## 1. Posisi sekarang

**Checkpoint 2.3 TenantContext selesai.** Enam commit menunggu di `feat/2.3-tenant-context`,
sudah ter-push. Periksa dulu apakah merge-nya sudah terjadi: bila `git log main` masih
berhenti di `153b09c`, selesaikan merge itu sebelum menyentuh 2.4.

Seluruh rantai pemeriksaan hijau sebelum commit:

```
vendor/bin/pint · vendor/bin/phpstan analyse · php artisan test · php artisan migrate:fresh --seed · npm run build
```

**Berikutnya: checkpoint 2.4 RBAC.**

---

## 2. Yang sudah selesai di sesi sebelumnya

| Commit | Isi |
| --- | --- |
| `0c8f151` `153b09c` | Utang 2.2: `phpstan` yang ternyata merah di branch utama (issue #3, PR #4) |
| `a808496` | `TenantContext`, `TenantAccess`, `TenantContextMissingException`, binding `scoped` |
| `6865708` | `TenantScope` dan trait `BelongsToTenant` |
| `5040aec` | `ResolveTenantContext`, `RequireTenantContext`, pemasangan di `bootstrap/app.php` |
| `425e664` | 17 test (7 + 10) dan fixture `TenantedRecord`; `tests/Fixtures/` masuk `phpstan.neon` |
| `f7cb656` | `CLAUDE.md` disegarkan |
| `09033cd` | ROADMAP: 2.3 ditutup, penunjuk pindah ke 2.4 |

### Tiga keputusan yang diambil di awal 2.3

Ketiganya dijawab pemilik proyek, bukan diputuskan sendiri:

1. **Mekanisme isolasi dibangun penuh sekarang**, meski tabel domain baru lahir di Group C.
   Pemakainya sementara adalah model fixture di `tests/`.
2. **2.3 hanya sisi server, nol UI.** SCR-A02 Pemilihan Tenant tetap milik 2.6, mengikuti
   penomoran §20 yang berlaku untuk urutan kerja.
3. **Dibangun di atas autentikasi scaffold Fortify.** Pengerasannya tetap milik 2.5, tapi
   `users.is_active` sudah diperiksa sekarang supaya akun mati tidak sempat memegang tenant.

### Keputusan implementasi yang perlu diketahui sebelum menambah apa pun

- **Scope tidak dipasang pada `user_tenant_roles` dan `user_tenant_role_events`.** Keduanya
  tabel kewenangan, bukan tabel bertenant dalam arti ADR-0001, dan daftar tenant di layar
  pemilihan lahir dari sana. Memasang scope di situ membuat pemilihan tenant mematikan
  dirinya sendiri.
- **Pembacaan lintas tenant hanya lewat `TenantContext::runWithout()`**, dipanggil sadar.
  Bukan pintu belakang; pemakaian di luar layar pemilihan tenant, Buku Perpindahan
  (BR-175/DD-50), dan migrasi data lama adalah tanda scope dipasang di tempat yang salah.
- **`RequireTenantContext` menjawab 409, belum redirect.** Layar tujuannya baru ada di 2.6.
  Kelasnya sudah memeriksa `Route::has('tenant.selection')`, jadi begitu route itu
  didaftarkan, pengalihannya berlaku sendiri tanpa mengubah kelas ini.
- **Dua middleware, sengaja terpisah.** `ResolveTenantContext` selalu jalan di grup `web` dan
  tidak pernah mengalihkan; `RequireTenantContext` alias `tenant`, dipasang per route. Layar
  yang sah tanpa tenant aktif — pemilihan tenant, profil, halaman galat — tidak boleh ikut
  dipaksa.

---

## 3. Yang harus dibaca sebelum menyentuh 2.4

| # | Berkas | Kenapa |
| --- | --- | --- |
| 1 | `docs/adr/0003-laravel-native-tenant-rbac.md` | Sumber seluruh kewajiban 2.4. Rantai `AbilityResolver`, dua lapis otorisasi, matriks tiga-nilai, `user_tenant_role_events` append-only |
| 2 | `docs/architecture/database-schema.md` §8 | Lima test isolasi. No. 3, 4, 5 milik checkpoint ini |
| 3 | `docs/prd/10-multi-tenant-user-akses.md` §Matriks Kewenangan | Matriks yang sudah jadi `role_permissions`, plus arti pencabutan |
| 4 | `docs/ROADMAP.md` §7 2.5, §20, §21 | Cakupan dan Definition of Done |
| 5 | `app/Support/Tenancy/` dan `app/Models/Scopes/` | Yang dibangun 2.3; 2.4 menumpang di atasnya |

---

## 4. Empat hal yang perlu diputuskan di awal 2.4

Sudah ditelusuri; yang belum ada hanya keputusan pemiliknya. Jangan diputuskan sendiri.

### 4.1 `MenuBuilder` milik 2.4 atau 2.9

ADR-0003 menaruh `MenuBuilder` di dalam rantai RBAC, dan `ROADMAP` §7 2.5 mencantumkannya di
bagian Authorization/RBAC. Tapi §20 memisahkan **2.9 Application Shell**, yang isinya memuat
"server-authorized sidebar" — benda yang sama.

Perlu ditetapkan: `MenuBuilder` lahir di 2.4 sebagai layanan tanpa tampilan, dan 2.9 hanya
merendernya — atau keduanya ditunda ke 2.9. Pilihan pertama membuat test "menu tidak pernah
mengirim item tak berwenang" bisa ditulis lebih awal; pilihan kedua menghindari layanan yang
belum punya konsumen, persis pertimbangan yang muncul di 2.3 soal tabel domain.

### 4.2 Bentuk `AbilityResolver` dan sejauh mana boleh di-cache

ADR-0003 melarang menyimpan role dan ability di session, supaya pencabutan berlaku seketika.
Yang tidak dijawab: apakah hasilnya boleh disimpan **selama satu request** — misalnya di
binding `scoped` seperti `TenantContext` — atau harus dihitung ulang setiap pemanggilan
`Gate::allows()`.

Menyimpan per request tidak melanggar ADR-0003 karena request berikutnya tetap menghitung
ulang, dan menghindari puluhan query identik dalam satu halaman. Tapi ini perlu dinyatakan,
bukan disimpulkan.

### 4.3 Test isolasi no. 5 butuh route, dan 2.4 belum punya layar

"Abilities di-resolve tiap request, bukan dari session" hanya terbukti lewat dua request
berurutan dengan pencabutan di antaranya. Di 2.3 hal serupa diselesaikan dengan route probe
yang didaftarkan di dalam test, bukan di `routes/web.php`.

Perlu konfirmasi bahwa pola yang sama diterima untuk 2.4, atau apakah test itu justru
ditunda sampai ada route sungguhan di 2.9.

### 4.4 BR-152 diberikan sekarang atau ditahan

Matriks PRD-10 menulis "Kelola master Mitra _(khusus Admin tenant SY)_". `role_permissions`
tidak dapat menyatakan batas per tenant, jadi 2.2 memberikan permission itu ke `admin` di
seluruh tenant dan menitipkan pembatasannya ke Policy di Group G.

Artinya begitu Gate menyala di 2.4, Admin Stasi dan Kapel akan lulus pemeriksaan
`master.manage` — batasannya baru datang jauh kemudian. Perlu ditetapkan: tulis Policy
kecilnya sekarang meski modul Mitra belum ada, atau biarkan dan catat sebagai lubang yang
sudah diketahui.

---

## 5. Utang terbuka — tercatat, bukan terlupa

| Hal | Keadaan |
| --- | --- |
| **Tiga test isolasi §8** | No. 3, 4, 5 milik 2.4. No. 1 dan 2 sudah hijau. **ADR-0001 belum terpenuhi sampai ketiganya hijau** |
| **BR-152 Mitra khusus Admin SY** | Lihat 4.4 di atas |
| **ADR-0009** palet tema gelap | Masih `Proposed`. Nilainya turunan dari palet terang, belum ditinjau di layar |
| **Komponen scaffold vs fondasi** | `resources/js/components/input-error.tsx` masih `text-red-600` alih-alih `text-destructive`. Kemungkinan ada yang lain |
| **AD-01 bundler** | `docs/architecture/overview.md` masih menulis bundler "sengaja belum diputuskan", padahal Vite dipakai sejak scaffold |
| **D-03, D-04, D-05** | Tiga isu skema ditunda ke Group K, F, dan L. Analisis lengkap di `database-schema.md` §7 |
| **§9 4.11 pembaca invoice** | Kemungkinan pindah dari OCR lokal ke Gemini. Kunci API sudah ada di `.env` sebagai `GEMINI_API_KEY`, belum dipakai dan belum diverifikasi bentuknya. Butuh revisi NFR-09 dan AD-10. Group C |
| **Issue #1** | Checkpoint 2.2 masih terbuka padahal sudah ter-merge sejak `2575e23` |

---

## 6. Hal teknis yang menghemat waktu

Yang berikut ini lahir dari sesi 2.3 dan belum tertulis di mana pun. Yang sudah pindah ke
`CLAUDE.md` §Environment & Setup tidak diulang di sini.

**Global scope tidak berlaku pada `create()`.** Eloquent hanya menerapkan global scope saat
query dibaca — `get()`, `first()`, `count()`. `Model::query()->create()` tidak melewatinya.
Karena itu penjaga saat menulis baris adalah hook `creating` di trait `BelongsToTenant`,
bukan scope-nya. Kalau hook itu dihapus, baris tanpa `tenant_id` akan lolos diam-diam.

**PHPStan level 7 menuntut bentuk tertentu untuk global scope.** `implements Scope` saja
memicu `missingType.generics`, dan `@param Builder<Model>` memicu `method.childParameterType`
karena antarmukanya kontravarian. Yang lolos:

```php
/**
 * @implements Scope<Model>
 */
class TenantScope implements Scope
{
    /**
     * @param  Builder<covariant Model>  $builder
     */
    public function apply(Builder $builder, Model $model): void
```

**PHPStan melewati trait yang tidak punya pemakai** (`trait.unused`). Trait `BelongsToTenant`
tidak dianalisis sama sekali sampai `tests/Fixtures/` dimasukkan ke `paths` di
`phpstan.neon`. Ingat ini setiap kali membangun mekanisme sebelum konsumennya lahir.

**Route probe di dalam test.** Middleware dapat diuji tanpa menambah route aplikasi:
daftarkan route di `setUp()` lewat `Route::middleware('web')->get(...)`, lalu `actingAs()`
dan `withSession()`. Dipakai `TenantContextTest`; tidak ada jejaknya di `routes/`.

**`phpstan` ternyata sudah merah di branch utama sejak 2.2** meski handoff sebelumnya menyatakan
seluruh rantai hijau. Jangan percaya klaim hijau dari catatan — jalankan sendiri di awal
sesi, sebelum menambah apa pun, supaya kesalahan lama tidak terhitung sebagai kesalahan baru.

**Lingkungan agent kini dapat menghapus berkas.** Aplikasi Claude di Windows dapat memberi
izin hapus per folder. Tanpa itu, `.git/*.lock` yang tertinggal tidak dapat dibersihkan dan
setiap perintah git berikutnya gagal dengan `cannot lock ref`. Bila lock kembali muncul di
sesi baru, minta izin hapus lebih dulu daripada menambal dengan `mv`.

**`git stash` tidak dapat dipakai** di lingkungan ini — gagal pada lock dan tidak menyisakan
apa pun di `git stash list`. Untuk berpindah branch dengan pekerjaan yang belum di-commit,
salin dulu berkasnya ke luar repo, lalu commit per path (`git add <path>` satu per satu)
alih-alih `git add -A`.

**IDE tidak melihat perubahan yang ditulis lewat mount.** Perintah git dari lingkungan agent
mengubah `.git/HEAD` tanpa membangunkan file watcher IDE, jadi status bar menunjukkan branch
lama meski repo sudah benar. Bukan kerusakan; `Developer: Reload Window` cukup. Jangan
mendiagnosis ini sebagai kegagalan git.

---

## 7. Keadaan repositori

| Hal | Keadaan |
| --- | --- |
| Remote | `https://github.com/timotiushadi/claude-inventaris-yakobus.git` |
| Default branch | `main`. Diganti nama dari `master` pada 9 September 2026 |
| Issue | `#1` Checkpoint 2.2 masih terbuka meski sudah ter-merge. `#2` Checkpoint 2.3, tertutup lewat `Closes #2`. `#3` phpstan DevUserSeeder, tertutup lewat PR `#4` |
| Branch yang dapat dihapus | Tidak ada. Seluruh branch checkpoint sudah masuk `main` dan dihapus 9 September 2026 |
| Repositori lama | `v-Inventaris-Yakobus` masih memegang salinan kode. Jangan dihapus sampai yakin repo ini utuh |

---

## 8. Aturan kerja yang berlaku

Dari `CLAUDE.md` dan `ROADMAP` §22 — terbukti berguna tiga sesi berturut-turut:

- Rencanakan dan minta persetujuan sebelum eksekusi besar. Jangan langsung eksekusi.
- Menemukan konflik antar dokumen: **STOP, laporkan, jangan mengarang aturan.** Sesi 2.3
  menemukan tiga: `CLAUDE.md` yang menyatakan coding belum dimulai, lima belas tautan relatif
  yang menunjuk satu tingkat terlalu dangkal, dan `phpstan` yang sudah merah di branch utama.
- Sumber dokumen tidak menjawab sesuatu: **katakan, jangan diisi sendiri.**
- Commit dipisah per maksud. Jangan mencampur perubahan kode dengan format ulang.
- ADR berstatus Accepted tidak dibuka ulang hanya karena implementasi jadi lebih mudah.
