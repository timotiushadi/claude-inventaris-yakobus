# Serah-Terima — menuju checkpoint 2.2 Infrastructure Schema

**Ditulis:** 9 September 2026 · **HEAD saat ditulis:** `a9703be` · **Working tree:** bersih

Catatan ini untuk sesi kerja berikutnya. Bacanya setelah `CLAUDE.md` dan `docs/INDEX.md`,
bukan sebagai penggantinya.

---

## 1. Posisi sekarang

**Gate Fase 1 tertutup, M1 Platform Ready tercapai** (9 September 2026).

Seluruh rantai pemeriksaan hijau bersamaan untuk pertama kalinya:

```
npm run build · npm run test · composer ci:check · vendor/bin/phpstan analyse · tsc --noEmit
```

**Berikutnya: checkpoint 2.2 Infrastructure Schema** — tujuh tabel infrastruktur.
Tidak ada blocker terbuka.

---

## 2. Yang sudah selesai di sesi sebelumnya

| Commit | Isi |
| --- | --- |
| `48fef71` | Baseline dokumentasi |
| `1cf03e7` | Scaffold Laravel 13 |
| `ce91f03` | Skema database + ERD (`database-schema.md`, `database-schema.mmd`) |
| `f862533` | ADR-0007 konvensi skema MySQL · ADR-0008 keputusan Fortify · fondasi desain dipulihkan |
| `fbed5a9` | Fortify dibatasi ke fitur yang diizinkan FR-21 |
| `1dacc9d` | Format ulang markdown oleh `vp fmt` (dipisah sendiri, jangan dicampur) |
| `6b47eb6` | Token fondasi desain diterapkan ke `resources/css/app.css` |
| `bbdc86c` | UI two-factor dan passkey dicopot |
| `6612140` | Vitest disiapkan; sisa item Gate Fase 1 ditutup |
| `a9703be` | Gate Fase 1 ditutup di ROADMAP |

Seluruh 13 kontradiksi hasil Context Validation Gate (C1–C13) berstatus **Closed**.

---

## 3. Yang harus dibaca sebelum menyentuh 2.2

Urutan ini bukan saran, ini urutan ketergantungan:

| # | Berkas | Kenapa |
| --- | --- | --- |
| 1 | `docs/architecture/database-schema.md` §6 | Spesifikasi kolom, index, dan constraint ketujuh tabel — sudah lengkap, tinggal ditulis jadi migration |
| 2 | `docs/adr/0007-konvensi-skema-mysql.md` | UUIDv7 `CHAR(36)`, FK RESTRICT, collation, `tenant_id` pada tabel counter |
| 3 | `docs/adr/0002-one-role-per-tenant.md` | `UNIQUE(user_id, tenant_id)` — constraint inti |
| 4 | `docs/adr/0003-laravel-native-tenant-rbac.md` | Rantai `user_tenant_roles → roles → role_permissions → permissions → AbilityResolver` |
| 5 | `docs/adr/0001-single-database-tenant-isolation.md` | Bagian §Consequences — isolasi kini tanggung jawab kode |
| 6 | `docs/prd/10-multi-tenant-user-akses.md` | Matriks kewenangan, sumber isi seed `role_permissions` |
| 7 | `docs/ROADMAP.md` §7 dan §20 | Cakupan checkpoint dan Definition of Done |

---

## 4. Satu keputusan yang menunggu di awal 2.2

**Apakah test isolasi tenant ditulis sebelum migration.**

Dua dokumen dapat dibaca berbeda:

- `ADR-0001` §Consequences menutup dengan *"Isolasi kini harus diuji, bukan diasumsikan.
  Query bertenant tanpa konteks tenant wajib throw… ditulis test untuk ini sejak awal
  Group A+B, sebelum modul lain dibangun di atasnya."*
- `ROADMAP` §19 menaruh urutan `Schema → Domain/Model → Service → Authorization →
  Controller → UI → Tests`.

Keduanya tidak benar-benar bertentangan — ADR-0001 bicara soal *kapan dalam Group A+B*,
ROADMAP soal *urutan dalam satu sub-pengembangan*. Tapi tanyakan ke pemilik proyek
sebelum mulai; jangan diputuskan sendiri.

Lima test yang diminta ADR-0001 dan ADR-0003 sudah didaftar di
`docs/architecture/database-schema.md` §8.

---

## 5. Utang terbuka — tercatat, bukan terlupa

| Hal | Keadaan |
| --- | --- |
| **ADR-0009** palet tema gelap | Status `Proposed`. Nilainya turunan dari palet terang menurut lima aturan tetap, belum ditinjau di layar. Ratifikasi atau sesuaikan aturannya, jangan diamkan |
| **Komponen scaffold vs fondasi** | Sebagian belum memakai token fondasi. Contoh terverifikasi: `resources/js/components/input-error.tsx` memakai `text-red-600` alih-alih `text-destructive`. Kemungkinan ada yang lain — periksa saat Group A+B |
| **AD-01 bundler** | `docs/architecture/overview.md` masih menulis bundler "sengaja belum diputuskan", padahal Vite dipakai sejak scaffold. Tutup mengikuti kenyataan |
| **D-03, D-04, D-05** | Tiga isu skema sengaja ditunda ke Group K, F, dan L. Analisis lengkapnya sudah ada di `database-schema.md` §7 — tinggal diputuskan saat groupnya tiba, tidak perlu dianalisis ulang |
| **§9 4.11 pembaca invoice** | Kemungkinan pindah dari OCR lokal ke Gemini. Butuh revisi NFR-09 dan AD-10, plus keputusan privasi yang belum pernah dibahas dokumen mana pun. Group C |

---

## 6. Hal teknis yang menghemat waktu

**Vitest jangan dipasang.** Sudah dibundel `vite-plus` dan dijalankan lewat `vp test`.
Memasang salinan kedua menghasilkan dua versi Vitest dengan mock dan `expect` terpisah —
README paketnya memperingatkan ini secara khusus.

**`wayfinder:generate` lewat Vite, bukan artisan langsung.** `vite.config.ts` menyetel
`formVariants: true`; menjalankan `php artisan wayfinder:generate` sendirian menghasilkan
helper tanpa varian `.form`, dan TypeScript langsung merah di enam berkas.

**Mematikan fitur Fortify selalu menghapus route-nya.** Setiap berkas frontend yang
mengimpor route itu akan gagal build — impor TypeScript bersifat statis, tidak ada
padanan `skipUnlessFortifyHas()` di sisi klien. Ini pelajaran dari ADR-0008 §Amandemen.

**Jangan jalankan `vp check --fix` tanpa melihat cakupannya.** Dulu ia menyentuh 62
berkas termasuk seluruh PRD, dan merusak notasi wildcard `BR-*` jadi `BR-_` di
`DESIGN_HISTORY.md`. Sekarang `**/*.md`, `docs/**`, dan direktori hasil Wayfinder sudah
dikecualikan di `vite.config.ts`, tapi tetap periksa `git status` sesudahnya.

**Test memakai SQLite in-memory**, bukan MySQL — `phpunit.xml` memaksa
`DB_CONNECTION=sqlite` dan `DB_DATABASE=:memory:`. Database `inventory_yakobus` tidak
tersentuh saat test.

---

## 7. Aturan kerja yang berlaku

Dari `CLAUDE.md` dan `ROADMAP` §22 — keduanya sudah terbukti berguna di sesi sebelumnya:

- Rencanakan dan minta persetujuan sebelum eksekusi besar. Jangan langsung eksekusi.
- Menemukan konflik antar dokumen: **STOP, laporkan, jangan mengarang aturan.** Tiga
  konflik nyata ditemukan dengan cara ini (Fortify vs ADR-0003, `BR-*` rusak, tabel
  counter kehilangan `tenant_id`) — semuanya akan jadi bug diam kalau didiamkan.
- Sumber dokumen tidak menjawab sesuatu: **katakan, jangan diisi sendiri.** Dua aturan
  karangan sudah pernah ketahuan dan ditarik di proyek ini.
- Commit dipisah per maksud. Jangan mencampur perubahan kode dengan format ulang.
- ADR berstatus Accepted tidak dibuka ulang hanya karena implementasi jadi lebih mudah.
