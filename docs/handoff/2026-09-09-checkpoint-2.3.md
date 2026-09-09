# Serah-Terima — menuju checkpoint 2.3 TenantContext

**Ditulis:** 9 September 2026 · **HEAD saat ditulis:** `a109150` pada `feat/2.2-infrastructure-schema`
· **Working tree:** bersih

Catatan ini untuk sesi kerja berikutnya. Bacanya setelah `CLAUDE.md` dan `docs/INDEX.md`,
bukan sebagai penggantinya.

---

## 1. Posisi sekarang

**Checkpoint 2.2 Infrastructure Schema selesai**, tapi **belum di-merge ke `master`**.

Enam commit menunggu di branch `feat/2.2-infrastructure-schema`, sudah ter-push ke remote.
Hal pertama yang harus diperiksa sesi berikutnya adalah apakah merge itu sudah terjadi.
Bila `git log master` masih berhenti di `fa39e0c`, selesaikan merge-nya lebih dulu sebelum
menyentuh 2.3 — jangan menumpuk checkpoint kedua di atas branch yang belum masuk.

Seluruh rantai pemeriksaan hijau sebelum commit:

```
vendor/bin/pint · vendor/bin/phpstan analyse · php artisan test · php artisan migrate:fresh --seed · npm run build
```

Hasil seed terverifikasi: `3 tenant / 7 role / 36 permission / 88 role_permissions`.

**Berikutnya: checkpoint 2.3 TenantContext.**

---

## 2. Yang sudah selesai di sesi sebelumnya

| Commit | Isi |
| --- | --- |
| `f2e52fa` | Test constraint `UNIQUE(user_id, tenant_id)`, ditulis sebelum migration-nya ada |
| `d8c7d6b` | Collation MySQL disamakan dengan ADR-0007 §5 |
| `7eb9e16` | Tujuh tabel infrastruktur, lima model, tiga factory, `users`/`passkeys` menyesuaikan UUID |
| `9ad67f8` | Seeder tenant, role, permission, pemetaan kewenangan, plus `DevUserSeeder` |
| `7d9f675` | README proyek |
| `a109150` | ROADMAP: 2.2 ditutup, penunjuk pindah ke 2.3 |

Tiga keputusan diambil sepanjang jalan dan sudah tercatat di pesan commit masing-masing:
FK `passkeys` memakai RESTRICT bukan CASCADE (ADR-0007 §4), tabel `permissions`,
`role_permissions`, dan `user_tenant_roles` sengaja tanpa kolom waktu, dan akun "Test User"
bawaan scaffold dicabut dan digantikan `DevUserSeeder` yang menolak jalan di luar lokal.

---

## 3. Yang harus dibaca sebelum menyentuh 2.3

Urutan ini bukan saran, ini urutan ketergantungan:

| # | Berkas | Kenapa |
| --- | --- | --- |
| 1 | `docs/adr/0001-single-database-tenant-isolation.md` §Consequences | Sumber seluruh kewajiban 2.3. Menyebut global scope terikat `active_tenant_id`, dan larangan jalur query builder mentah yang melewatinya |
| 2 | `docs/architecture/database-schema.md` §8 | Lima test isolasi. No. 1 milik checkpoint ini |
| 3 | `docs/prd/10-multi-tenant-user-akses.md` | Alur pemilihan tenant, arti pencabutan role, dan larangan tampilan gabungan lintas tenant |
| 4 | `docs/ROADMAP.md` §7 2.3 dan §20 | Cakupan checkpoint dan Definition of Done |
| 5 | `docs/adr/0003-laravel-native-tenant-rbac.md` | Rantai yang akan dibangun 2.4 di atas hasil 2.3 |

---

## 4. Tiga hal yang perlu diputuskan di awal 2.3

Ketiganya sudah ditelusuri; yang belum ada hanyalah keputusan pemiliknya. Jangan
diputuskan sendiri.

### 4.1 Global scope dipasang pada apa, kalau tabel domain belum ada

ADR-0001 mewajibkan setiap query pada tabel bertenant melewati global scope. Tapi di akhir
2.2, satu-satunya tabel yang punya kolom `tenant_id` adalah `user_tenant_roles` dan
`user_tenant_role_events` — keduanya tabel infrastruktur, bukan tabel domain. `assets`,
`locations`, dan seluruh master masih dilarang sampai Group C.

Artinya scope-nya bisa dibangun, tapi belum ada yang benar-benar diamankan olehnya.
Pilihannya: bangun mekanismenya sekarang lengkap dengan trait/base model dan test yang
memakai model tiruan, atau tunda sebagian sampai tabel domain pertama lahir. Yang pertama
membuat modul berikutnya tinggal memakai; yang kedua menghindari abstraksi yang dirancang
tanpa satu pun pemakai nyata.

### 4.2 Batas antara checkpoint 2.3 dan 2.6

`ROADMAP` §7 menaruh **SCR-A02 Pemilihan Tenant** di dalam bagian "2.3 Tenant Context",
sedangkan tabel checkpoint §20 memisahkannya sebagai **2.6 Tenant Selection**. Catatan
penomoran di §20 sudah memperingatkan §7 dan §20 memakai penomoran berbeda, tapi tidak
menjawab yang mana yang memuat layarnya.

Perlu ditetapkan: 2.3 hanya mekanisme di sisi server (`active_tenant_id` di sesi, validasi
akses, penolakan tenant yang dicabut), dan layarnya menunggu 2.6 — atau keduanya sekalian.
Jawabannya menentukan apakah checkpoint ini menghasilkan UI atau tidak sama sekali.

### 4.3 Apakah 2.3 boleh berjalan sebelum 2.5 Authentication

TenantContext butuh tahu siapa yang masuk, sedangkan checkpoint Authentication baru nomor
2.5. Ini tidak sebuntal kelihatannya: Fortify sudah terpasang sejak scaffold dan jalur
login sudah berfungsi, jadi `auth()->user()` sudah ada isinya. Yang ditunda ke 2.5 adalah
pengerasannya — rate limiting, penanganan akun nonaktif, regenerasi sesi.

Perlu konfirmasi bahwa membangun 2.3 di atas autentikasi scaffold memang diterima, bukan
utang tersembunyi.

---

## 5. Utang terbuka — tercatat, bukan terlupa

| Hal | Keadaan |
| --- | --- |
| **Empat test isolasi §8** | No. 1 milik 2.3; no. 3, 4, 5 milik 2.4. Sudah ditempelkan ke checkpointnya di ROADMAP §20. **ADR-0001 belum terpenuhi sampai keempatnya hijau** — jangan anggap selesai lebih awal |
| **Batasan "Mitra khusus Admin tenant SY"** | Matriks PRD-10 memberi batas per tenant yang tidak dapat dinyatakan `role_permissions`. Permission diberikan ke `admin`; pembatasannya menunggu Policy di Group G. Catatan ada di `RolePermissionSeeder` |
| **ADR-0009** palet tema gelap | Masih `Proposed`. Nilainya turunan dari palet terang, belum ditinjau di layar |
| **Komponen scaffold vs fondasi** | `resources/js/components/input-error.tsx` masih `text-red-600` alih-alih `text-destructive`. Kemungkinan ada yang lain |
| **AD-01 bundler** | `docs/architecture/overview.md` masih menulis bundler "sengaja belum diputuskan", padahal Vite dipakai sejak scaffold |
| **D-03, D-04, D-05** | Tiga isu skema ditunda ke Group K, F, dan L. Analisis lengkapnya sudah ada di `database-schema.md` §7 |
| **§9 4.11 pembaca invoice** | Kemungkinan pindah dari OCR lokal ke Gemini. Butuh revisi NFR-09 dan AD-10. Group C |

---

## 6. Hal teknis yang menghemat waktu

Yang berikut ini lahir dari sesi 2.2 dan belum tertulis di mana pun.

**PHP tidak tersedia di lingkungan agent.** Migration, model, dan seeder dapat ditulis dari
sana, tapi `php artisan`, `pest`, `pint`, dan `phpstan` hanya jalan di Windows pemilik
proyek. Rencanakan verifikasi sebagai langkah bolak-balik: agent menulis, pemilik proyek
menjalankan dan menempelkan hasilnya. Jangan menyatakan sesuatu hijau tanpa melihat
outputnya.

**`db:seed` tidak mencetak jumlah baris.** "Success" tidak membuktikan pemetaan matriks
benar. Perintah pemeriksa yang dipakai di 2.2, dan angka yang harus keluar:

```
php artisan tinker --execute "echo App\Models\Tenant::count(), ' tenant / ', App\Models\Role::count(), ' role / ', App\Models\Permission::count(), ' permission / ', DB::table('role_permissions')->count(), ' role_permissions';"
```

```
3 tenant / 7 role / 36 permission / 88 role_permissions
```

**Akun untuk masuk tidak lahir dari `db:seed`.** Registrasi publik tidak ada (FR-21), jadi
database yang baru di-seed tidak punya siapa pun yang bisa login. Untuk pengembangan:

```
php artisan db:seed --class=DevUserSeeder
```

Kredensialnya dari `DEV_ADMIN_EMAIL` dan `DEV_ADMIN_PASSWORD` di `.env`.

**`HasUuids` bawaan Laravel 13 sudah memakai `Str::uuid7()`.** Tidak perlu trait sendiri.
Ikutannya: apa pun yang mematikan event Eloquent — `WithoutModelEvents` di seeder termasuk —
menghasilkan baris ber-`id` kosong, karena UUID dibuat di event `creating`.

**Mengubah bentuk primary key merembet ke type hint.** `users.id` menjadi CHAR(36)
mematahkan `ProfileValidationRules` yang menerima `?int`, dan gejalanya HTTP 500, bukan
pesan tipe yang jelas. Bila kelak ada model lain berpindah ke UUID, sisir dulu
`grep -rn "int \$id\|?int \$" app/`.

**`127.0.0.1` polos bukan proyek ini.** Port 80 disajikan layanan Laragon/Herd yang menyala
sendiri bersama Windows dan menunjuk proyek lain. Proyek ini di `127.0.0.1:8000` lewat
`composer dev`, yang sekaligus menyalakan Vite — tanpa Vite tampilan React tidak terbentuk.

**Lingkungan agent tidak dapat menghapus berkas di dalam `.git`.** Git meninggalkan
`HEAD.lock` dan `index.lock` yang tidak dapat di-`rm`, dan commit berikutnya gagal dengan
`cannot lock ref 'HEAD'`. Jalan keluarnya `mv` berkas itu ke nama lain sebelum tiap
perintah git. Sisanya dibersihkan dari Windows dengan `del /q .git\*.stale.*` lalu
`git gc --prune=now`.

**Tidak ada `gh` CLI dan tidak ada kredensial GitHub di lingkungan agent.** Push dan merge
selalu dari Windows. Issue dapat dibuat lewat tautan berisi `?title=&body=`, atau lewat
panel browser Claude yang sudah login GitHub.

**Test memakai SQLite in-memory**, bukan MySQL — `phpunit.xml` memaksa `DB_CONNECTION=sqlite`
dan `DB_DATABASE=:memory:`. Database `inventory_yakobus` tidak tersentuh saat test. Ingat
ini saat menulis test isolasi: perilaku foreign key SQLite tidak sama persis dengan InnoDB.

**Vitest jangan dipasang.** Sudah dibundel `vite-plus` dan dijalankan lewat `vp test`.

**`wayfinder:generate` lewat Vite, bukan artisan langsung.** `vite.config.ts` menyetel
`formVariants: true`; menjalankan `php artisan wayfinder:generate` sendirian menghasilkan
helper tanpa varian `.form`.

**Jangan jalankan `vp check --fix` tanpa melihat cakupannya.** Dulu ia menyentuh 62 berkas
termasuk seluruh PRD. Sekarang `**/*.md`, `docs/**`, dan direktori Wayfinder sudah
dikecualikan, tapi tetap periksa `git status` sesudahnya.

---

## 7. Keadaan repositori

| Hal | Keadaan |
| --- | --- |
| Remote | `https://github.com/timotiushadi/claude-inventaris-yakobus.git` |
| Default branch | `master`. Branch `main` bawaan GitHub sudah dihapus setelah isinya digantikan README sungguhan |
| Issue | `#1` Checkpoint 2.2 — Infrastructure Schema, masih terbuka sampai merge |
| Repositori lama | `v-Inventaris-Yakobus` masih memegang salinan kode. Jangan dihapus sampai yakin repo ini utuh |

---

## 8. Aturan kerja yang berlaku

Dari `CLAUDE.md` dan `ROADMAP` §22 — terbukti berguna dua sesi berturut-turut:

- Rencanakan dan minta persetujuan sebelum eksekusi besar. Jangan langsung eksekusi.
- Menemukan konflik antar dokumen: **STOP, laporkan, jangan mengarang aturan.** Sesi 2.2
  menemukan tiga: collation yang tidak sesuai ADR-0007, FK `passkeys` yang cascade dari
  `users`, dan `WithoutModelEvents` yang akan mengosongkan seluruh UUID. Ketiganya akan
  jadi bug diam kalau didiamkan.
- Sumber dokumen tidak menjawab sesuatu: **katakan, jangan diisi sendiri.**
- Commit dipisah per maksud. Jangan mencampur perubahan kode dengan format ulang.
- ADR berstatus Accepted tidak dibuka ulang hanya karena implementasi jadi lebih mudah.
